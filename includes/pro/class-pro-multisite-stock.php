<?php
/**
 * Pro-only: optional stock fan-out to other WordPress sites over REST.
 *
 * Configure targets in Settings → "Remote stock sync targets" (JSON array), e.g.:
 * [{"url":"https://othersite.com/wp-json/sheetsync/v1/remote-stock","secret":"shared-secret"}]
 *
 * Each target site must run SheetSync Pro and set option `sheetsync_remote_stock_incoming_secret`
 * to the same shared secret used to sign requests. Sign with HMAC-SHA256 over
 * `{unix_timestamp}\n{raw_json_body}` and send headers `X-SheetSync-Remote-Timestamp` and
 * `X-SheetSync-Remote-Signature`. Legacy body-only signatures remain accepted when filter
 * `sheetsync_remote_stock_allow_legacy_signature` is true (default).
 *
 * FIX C-2: the wire protocol sends a *delta* (the change this site just applied), not an
 * absolute quantity. Broadcasting an absolute "set to N" is a last-write-wins race: two
 * sites that each independently compute "set to 8" from their own stale view of a shared
 * pool of 9 both converge on 8 after one sale each, silently losing one of the two sales.
 * A relative delta is commutative — applying "-1" and "-1" (in either order, on either
 * side) always nets -2 relative to whatever the receiver's current value is when each is
 * applied, which is what a genuinely shared counter requires. Each site tracks the stock
 * value it last successfully computed a delta from (`_sheetsync_ms_stock_baseline` product
 * meta) so `delta = current - baseline` is well-defined regardless of who else changed it.
 *
 * FIX M-5: broadcast is dispatched via Action Scheduler (or, if unavailable, a fire-and-
 * forget non-blocking HTTP request) instead of a blocking `wp_remote_post()` on the same
 * hook that fires during checkout stock reduction — a slow/unreachable remote target used
 * to add up to ~36s to the customer's checkout request.
 *
 * @package SheetSync_For_WooCommerce
 * @license GPL-2.0-or-later
 */

defined( 'ABSPATH' ) || exit;

class SheetSync_Pro_Multisite_Stock {

	private const RETRY_ATTEMPTS = 3;

	private const RETRY_DELAY_MS = 500;

	private const BROADCAST_HOOK = 'sheetsync_ms_broadcast_stock';

	public function __construct() {
		add_action( 'woocommerce_product_set_stock', array( $this, 'broadcast' ), 99, 1 );
		add_action( self::BROADCAST_HOOK, array( $this, 'run_scheduled_broadcast' ), 10, 2 );
	}

	/**
	 * Queue (never block on) a stock-change broadcast. Runs on the checkout/admin request
	 * thread, so all it does is compute the delta and hand off to a background action.
	 */
	public function broadcast( WC_Product $product ): void {
		if ( ! function_exists( 'sheetsync_is_pro' ) || ! sheetsync_is_pro() ) {
			return;
		}

		if ( defined( 'SHEETSYNC_DOING_REMOTE_STOCK' ) && SHEETSYNC_DOING_REMOTE_STOCK ) {
			return;
		}

		// FIX Minor (inconsistent guard): unlike SheetSync_Two_Way_Sync and
		// SheetSync_Stock_Guard, this never checked is_internal_update() — a stock value
		// written during a Sheets→WC pull was broadcast to remote multisite peers as if
		// it were a genuine local sale/admin edit, inconsistent with how the rest of the
		// trigger layer treats pull-writes.
		if ( class_exists( 'SheetSync_Product_Updater', false ) && SheetSync_Product_Updater::is_internal_update() ) {
			return;
		}

		$pid = $product->get_id();
		if ( $pid && get_transient( 'sheetsync_skip_stock_broadcast_' . $pid ) ) {
			delete_transient( 'sheetsync_skip_stock_broadcast_' . $pid );
			return;
		}

		$sku = $product->get_sku();
		if ( '' === $sku || ! $product->managing_stock() ) {
			return;
		}

		$targets = $this->get_targets();
		if ( empty( $targets ) ) {
			return;
		}

		$new_qty = (int) $product->get_stock_quantity();
		$delta   = $this->compute_and_store_delta( $product, $new_qty );
		if ( 0 === $delta ) {
			return;
		}

		if ( function_exists( 'as_schedule_single_action' ) ) {
			as_schedule_single_action( time() + 1, self::BROADCAST_HOOK, array( $sku, $delta ), 'sheetsync' );
			return;
		}

		// No Action Scheduler available (shouldn't happen under WooCommerce, but don't
		// let that block checkout either) — fire-and-forget non-blocking request.
		$this->dispatch_non_blocking( $sku, $delta, $targets );
	}

	/**
	 * `delta = current - last_known_baseline`, then the baseline is advanced to `current`
	 * regardless of whether the broadcast ends up succeeding — this site's own local stock
	 * value is always the correct baseline for *this site's next* delta calculation.
	 */
	private function compute_and_store_delta( WC_Product $product, int $new_qty ): int {
		$product_id   = $product->get_id();
		$baseline_raw = get_post_meta( $product_id, '_sheetsync_ms_stock_baseline', true );
		update_post_meta( $product_id, '_sheetsync_ms_stock_baseline', $new_qty );

		if ( '' === $baseline_raw || null === $baseline_raw ) {
			// First time we've tracked this product — nothing to diff against yet.
			// Broadcasting the full absolute value as a "delta" would double-count on a
			// peer that already independently knows about this stock level.
			return 0;
		}

		return $new_qty - (int) $baseline_raw;
	}

	/**
	 * Background handler: Action Scheduler (or WP-Cron as its fallback runner) calls this
	 * off the request thread, so it's safe to retry with blocking requests here.
	 */
	public function run_scheduled_broadcast( string $sku, int $delta ): void {
		if ( ! function_exists( 'sheetsync_is_pro' ) || ! sheetsync_is_pro() || 0 === $delta ) {
			return;
		}
		$targets = $this->get_targets();
		if ( empty( $targets ) ) {
			return;
		}
		$this->send_to_targets( $sku, $delta, $targets, true );
	}

	/**
	 * @param list<array{url:string, secret:string}> $targets
	 */
	private function dispatch_non_blocking( string $sku, int $delta, array $targets ): void {
		$this->send_to_targets( $sku, $delta, $targets, false );
	}

	/**
	 * @param list<array{url:string, secret:string}> $targets
	 */
	private function send_to_targets( string $sku, int $delta, array $targets, bool $blocking ): void {
		$body = wp_json_encode(
			array(
				'sku'   => $sku,
				'delta' => $delta,
			)
		);

		foreach ( $targets as $t ) {
			$url    = isset( $t['url'] ) ? esc_url_raw( (string) $t['url'] ) : '';
			$secret = isset( $t['secret'] ) ? (string) $t['secret'] : '';
			if ( '' === $url || '' === $secret ) {
				continue;
			}

			$timestamp = (string) time();
			$args      = array(
				'timeout'  => $blocking ? 12 : 0.01,
				'blocking' => $blocking,
				'headers'  => array(
					'Content-Type'                 => 'application/json',
					'X-SheetSync-Remote-Timestamp' => $timestamp,
					'X-SheetSync-Remote-Signature'  => hash_hmac( 'sha256', $timestamp . "\n" . (string) $body, $secret ),
				),
				'body'     => $body,
			);

			if ( $blocking ) {
				$this->post_with_retries( $url, $args );
			} else {
				wp_remote_post( $url, $args );
			}
		}
	}

	/**
	 * POST with small retry/backoff for transport errors and 5xx.
	 *
	 * @param string               $url  Full URL.
	 * @param array<string, mixed> $args wp_remote_post args.
	 */
	private function post_with_retries( string $url, array $args ): void {
		$attempts = (int) apply_filters( 'sheetsync_remote_stock_retry_attempts', self::RETRY_ATTEMPTS );
		$attempts = max( 1, min( 6, $attempts ) );

		for ( $i = 0; $i < $attempts; $i++ ) {
			$response = wp_remote_post( $url, $args );
			if ( is_wp_error( $response ) ) {
				if ( $i + 1 >= $attempts ) {
					return;
				}
				$this->sleep_ms( (int) apply_filters( 'sheetsync_remote_stock_retry_delay_ms', self::RETRY_DELAY_MS ) * ( $i + 1 ) );
				continue;
			}
			$code = (int) wp_remote_retrieve_response_code( $response );
			if ( $code >= 500 && $code <= 599 ) {
				if ( $i + 1 >= $attempts ) {
					return;
				}
				$this->sleep_ms( (int) apply_filters( 'sheetsync_remote_stock_retry_delay_ms', self::RETRY_DELAY_MS ) * ( $i + 1 ) );
				continue;
			}
			return;
		}
	}

	private function sleep_ms( int $ms ): void {
		if ( $ms <= 0 ) {
			return;
		}
		usleep( $ms * 1000 );
	}

	/**
	 * @return list<array{url:string, secret:string}>
	 */
	private function get_targets(): array {
		$raw = get_option( 'sheetsync_multisite_stock_targets', '' );
		if ( ! is_string( $raw ) || '' === trim( $raw ) ) {
			return array();
		}
		$decoded = json_decode( $raw, true );
		if ( ! is_array( $decoded ) ) {
			return array();
		}
		$out = array();
		foreach ( $decoded as $row ) {
			if ( is_array( $row ) && ! empty( $row['url'] ) && ! empty( $row['secret'] ) ) {
				$out[] = array(
					'url'    => (string) $row['url'],
					'secret' => trim( (string) $row['secret'] ),
				);
			}
		}
		return $out;
	}
}
