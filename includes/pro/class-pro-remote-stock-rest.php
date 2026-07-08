<?php
/**
 * Pro-only: registers REST routes that must not live in a duplicate `SheetSync_REST_API`
 * class (Free loads that class first).
 *
 * @package SheetSync_For_WooCommerce
 * @license GPL-2.0-or-later
 */

defined( 'ABSPATH' ) || exit;

/**
 * Registers `POST /sheetsync/v1/remote-stock` when Pro is licensed.
 */
class SheetSync_Pro_Remote_Stock_REST {

	/** Sentinel returned by apply_stock_delta_atomically() when the lock couldn't be acquired. Real stock quantities are always >= 0. */
	private const LOCK_BUSY = -1;

	public static function init(): void {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ), 20 );
	}

	public static function register_routes(): void {
		if ( ! function_exists( 'sheetsync_is_pro' ) || ! sheetsync_is_pro() ) {
			return;
		}

		register_rest_route(
			'sheetsync/v1',
			'/remote-stock',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'handle_remote_stock' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * Apply SKU stock quantity from a trusted remote site (HMAC-signed JSON body).
	 */
	public static function handle_remote_stock( WP_REST_Request $request ): WP_REST_Response {
		if ( ! function_exists( 'sheetsync_is_pro' ) || ! sheetsync_is_pro() ) {
			return new WP_REST_Response( array( 'error' => __( 'Pro license required.', 'sheetsync-for-woocommerce' ) ), 403 );
		}

		$incoming_secret = trim( (string) get_option( 'sheetsync_remote_stock_incoming_secret', '' ) );
		if ( '' === $incoming_secret ) {
			return new WP_REST_Response( array( 'error' => __( 'Remote stock receiver is not configured.', 'sheetsync-for-woocommerce' ) ), 503 );
		}

		$raw = $request->get_body();
		$sig = trim( (string) $request->get_header( 'X-SheetSync-Remote-Signature' ) );
		if ( '' === $sig || ! self::verify_signature( $raw, $sig, $incoming_secret, $request ) ) {
			return new WP_REST_Response( array( 'error' => __( 'Unauthorized.', 'sheetsync-for-woocommerce' ) ), 401 );
		}

		// FIX Security: the rate-limit bucket used to be consumed before signature
		// verification, so an unauthenticated caller could exhaust the shared per-IP bucket
		// and DoS a legitimate caller sharing that IP. Checking it only after a valid HMAC
		// signature means the budget is spent solely by authenticated traffic — exactly the
		// traffic it's meant to throttle.
		if ( ! self::check_rate_limit() ) {
			return new WP_REST_Response( array( 'error' => __( 'Rate limit exceeded.', 'sheetsync-for-woocommerce' ) ), 429 );
		}

		$data = json_decode( $raw, true );
		if ( ! is_array( $data ) || empty( $data['sku'] ) ) {
			return new WP_REST_Response( array( 'error' => __( 'Invalid payload.', 'sheetsync-for-woocommerce' ) ), 400 );
		}

		$sku = sanitize_text_field( (string) $data['sku'] );

		// FIX C-2: the sender now broadcasts a relative delta rather than an absolute
		// quantity — applying "set to N" from two peers' independently-stale views of a
		// shared pool is a last-write-wins race that can silently oversell. A delta is
		// commutative: applying "-1" from two concurrent sales always nets -2 relative to
		// whatever this site's stock is *at the moment each is applied*, regardless of
		// order. The legacy `quantity` (absolute) key is still accepted so a rolling
		// upgrade across multisite-stock peers doesn't break mid-rollout.
		$has_delta = isset( $data['delta'] ) && is_numeric( $data['delta'] );
		$has_qty   = isset( $data['quantity'] ) && is_numeric( $data['quantity'] );
		if ( ! $has_delta && ! $has_qty ) {
			return new WP_REST_Response( array( 'error' => __( 'Missing quantity or delta.', 'sheetsync-for-woocommerce' ) ), 400 );
		}

		$product_id = wc_get_product_id_by_sku( $sku );
		if ( ! $product_id ) {
			return new WP_REST_Response( array( 'result' => 'skipped', 'reason' => __( 'SKU not found.', 'sheetsync-for-woocommerce' ) ), 200 );
		}

		if ( ! defined( 'SHEETSYNC_DOING_REMOTE_STOCK' ) ) {
			define( 'SHEETSYNC_DOING_REMOTE_STOCK', true );
		}

		if ( $has_delta ) {
			$result = self::apply_stock_delta_atomically( $product_id, (int) $data['delta'] );
			if ( self::LOCK_BUSY === $result ) {
				// Another request is applying a delta for this exact product right now.
				// Signal the sender to retry rather than silently dropping the delta or
				// applying it unlocked (which would reopen the race this fix closes).
				return new WP_REST_Response( array( 'error' => __( 'Stock update in progress for this product — retry.', 'sheetsync-for-woocommerce' ) ), 503 );
			}
		} else {
			$result = self::apply_absolute_stock( $product_id, (int) $data['quantity'] );
		}

		if ( null === $result ) {
			return new WP_REST_Response( array( 'result' => 'skipped', 'reason' => __( 'Product not managing stock.', 'sheetsync-for-woocommerce' ) ), 200 );
		}

		set_transient( 'sheetsync_skip_stock_broadcast_' . $product_id, 1, 30 );

		return new WP_REST_Response(
			array(
				'result'     => 'updated',
				'product_id' => $product_id,
				'sku'        => $sku,
				'quantity'   => $result,
			),
			200
		);
	}

	/**
	 * Apply a relative stock delta atomically: a MySQL named lock (`GET_LOCK`) serializes
	 * concurrent requests for the *same product on this site* so the read-current →
	 * add-delta → write sequence can't lose an update to another near-simultaneous
	 * incoming webhook call. The actual mutation still goes through WooCommerce's own
	 * `wc_update_product_stock()` so hooks, cache invalidation, and HPOS lookup tables
	 * stay correctly in sync — only the read/apply step is bypassed for concurrency.
	 *
	 * @return int|null New stock quantity, or null if the product doesn't manage stock.
	 */
	private static function apply_stock_delta_atomically( int $product_id, int $delta ): ?int {
		global $wpdb;

		$lock_name = 'sheetsync_stock_' . $product_id;
		$got_lock  = (bool) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 5)', $lock_name ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

		if ( ! $got_lock ) {
			return self::LOCK_BUSY;
		}

		try {
			clean_post_cache( $product_id );
			wc_delete_product_transients( $product_id );
			$product = wc_get_product( $product_id );
			if ( ! $product || ! $product->managing_stock() ) {
				return null;
			}
			$new_qty = max( 0, (int) $product->get_stock_quantity() + $delta );
			wc_update_product_stock( $product, $new_qty, 'set' );
			return $new_qty;
		} finally {
			$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock_name ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
	}

	/**
	 * Legacy absolute-quantity path, kept only for a rolling upgrade where the sending
	 * peer hasn't updated yet. Not delta-safe against concurrent senders by design — it's
	 * exactly the pre-fix behavior — but only ever reached for a legacy sender payload.
	 */
	private static function apply_absolute_stock( int $product_id, int $qty ): ?int {
		$product = wc_get_product( $product_id );
		if ( ! $product || ! $product->managing_stock() ) {
			return null;
		}
		$qty = max( 0, $qty );
		wc_update_product_stock( $product, $qty, 'set' );
		return $qty;
	}

	private static function verify_signature( string $raw, string $sig, string $secret, WP_REST_Request $request ): bool {
		$timestamp = trim( (string) $request->get_header( 'X-SheetSync-Remote-Timestamp' ) );
		if ( $timestamp !== '' && ctype_digit( $timestamp ) ) {
			$ts_int = (int) $timestamp;
			$window = (int) apply_filters( 'sheetsync_remote_stock_replay_window_seconds', 300 );
			$window = max( 30, min( 900, $window ) );
			if ( abs( time() - $ts_int ) > $window ) {
				return false;
			}

			$expected = hash_hmac( 'sha256', $timestamp . "\n" . $raw, $secret );
			if ( ! hash_equals( $expected, $sig ) ) {
				return false;
			}

			$replay_key = 'sheetsync_rs_replay_' . hash( 'sha256', $sig );
			if ( get_transient( $replay_key ) ) {
				return false;
			}
			set_transient( $replay_key, 1, $window );

			return true;
		}

		if ( ! (bool) apply_filters( 'sheetsync_remote_stock_allow_legacy_signature', true ) ) {
			return false;
		}

		return hash_equals( hash_hmac( 'sha256', $raw, $secret ), $sig );
	}

	/**
	 * FIX Security/Minor: plain REMOTE_ADDR means every request behind a shared reverse
	 * proxy buckets together under the proxy's own IP, letting one caller's traffic exhaust
	 * the limit for every other caller sharing that proxy. Opt-in only via filter — trusting
	 * a client-supplied header by default would let an attacker forge X-Forwarded-For to
	 * reset their own bucket, which is worse than the problem being solved. HMAC signature
	 * verification remains the real auth boundary either way; this only affects rate-limit
	 * bucketing.
	 */
	private static function resolve_client_ip(): string {
		$remote_addr = sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0' ) );

		if ( ! apply_filters( 'sheetsync_remote_stock_trust_proxy_header', false ) ) {
			return $remote_addr;
		}

		$forwarded = sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_FORWARDED_FOR'] ?? '' ) );
		if ( '' === $forwarded ) {
			return $remote_addr;
		}
		$first = trim( explode( ',', $forwarded )[0] );
		return filter_var( $first, FILTER_VALIDATE_IP ) ? $first : $remote_addr;
	}

	private static function check_rate_limit(): bool {
		$ip  = self::resolve_client_ip();
		$key = 'sheetsync_rs_rl_' . md5( $ip );
		$data = get_transient( $key );
		if ( false === $data ) {
			set_transient( $key, array( 'count' => 1, 'start' => time() ), 60 );
			return true;
		}
		$count = isset( $data['count'] ) ? (int) $data['count'] : 0;
		if ( $count >= 120 ) {
			return false;
		}
		$start     = isset( $data['start'] ) ? (int) $data['start'] : time();
		$remaining = max( 1, 60 - ( time() - $start ) );
		set_transient( $key, array( 'count' => $count + 1, 'start' => $start ), $remaining );
		return true;
	}
}
