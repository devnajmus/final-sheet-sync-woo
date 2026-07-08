<?php
/**
 * Optimistic concurrency guard for inventory writes from Google Sheets.
 *
 * @package SheetSync_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'SheetSync_Stock_Guard' ) ) :

class SheetSync_Stock_Guard {

	public const VERSION_META = '_sheetsync_stock_version';

	public const MAP_META_KEY = 'stock_version';

	/** @var bool */
	private static bool $hooks_registered = false;

	/** @var array<int, true> Product IDs already bumped during this request. */
	private static array $request_bumps = array();

	/**
	 * Register WooCommerce hooks for WC-side stock mutations (all sync tiers).
	 */
	public static function register_hooks(): void {
		if ( self::$hooks_registered ) {
			return;
		}

		self::$hooks_registered = true;

		// Quantity changes (checkout, admin, REST, other plugins).
		add_action( 'woocommerce_product_set_stock', array( __CLASS__, 'handle_wc_stock_quantity_change' ), 5, 1 );
		add_action( 'woocommerce_variation_set_stock', array( __CLASS__, 'handle_wc_stock_quantity_change' ), 5, 1 );

		// Order lifecycle adjustments (covers paths that may not always re-fire set_stock).
		// FIX Minor (dead code): these hooks fire with a WC_Order, never a WC_Product —
		// routing them to handle_wc_stock_quantity_change() meant its instanceof guard
		// returned immediately on every call, so the claimed order-level coverage never
		// existed. Route them to a dedicated handler that bumps the version for each
		// line item's product instead.
		add_action( 'woocommerce_reduce_order_stock', array( __CLASS__, 'handle_wc_order_stock_change' ), 5, 1 );
		add_action( 'woocommerce_restore_order_stock', array( __CLASS__, 'handle_wc_order_stock_change' ), 5, 1 );
	}

	/**
	 * Bump stock versions for every product on an order after order-level stock
	 * reduction/restoration (fires with a WC_Order).
	 *
	 * @param mixed $order
	 */
	public static function handle_wc_order_stock_change( $order ): void {
		if ( ! $order instanceof WC_Order ) {
			return;
		}
		foreach ( $order->get_items( 'line_item' ) as $item ) {
			if ( ! $item instanceof WC_Order_Item_Product ) {
				continue;
			}
			$product = $item->get_product();
			if ( $product instanceof WC_Product ) {
				self::handle_wc_stock_quantity_change( $product );
			}
		}
	}

	/**
	 * Bump stock version after a WooCommerce-side quantity change (never during sheet import).
	 *
	 * Hooked to the product-level hooks (woocommerce_product_set_stock,
	 * woocommerce_variation_set_stock — fire with a WC_Product) and called per line-item
	 * product by handle_wc_order_stock_change(). The param stays untyped defensively:
	 * third-party code has been observed firing these hooks with unexpected payloads, and
	 * a WC_Product type-hint would throw a TypeError before the instanceof check can run.
	 *
	 * @param mixed $product
	 */
	public static function handle_wc_stock_quantity_change( $product ): void {
		if ( ! $product instanceof WC_Product ) {
			return;
		}

		if ( class_exists( 'SheetSync_Product_Updater', false )
			&& SheetSync_Product_Updater::is_internal_update() ) {
			return;
		}

		if ( ! apply_filters( 'sheetsync_stock_guard_bump_on_wc_change', true, $product ) ) {
			return;
		}

		$product_id = (int) $product->get_id();
		if ( $product_id <= 0 ) {
			return;
		}

		// One bump per product per request (set_stock + reduce_order_stock can both fire).
		if ( isset( self::$request_bumps[ $product_id ] ) ) {
			return;
		}

		self::$request_bumps[ $product_id ] = true;
		self::bump_version( $product_id );
	}

	/**
	 * Monotonic stock version stored on the WooCommerce product.
	 */
	public static function get_version( WC_Product $product ): int {
		$version = (int) $product->get_meta( self::VERSION_META, true );
		return max( 0, $version );
	}

	/**
	 * Increment stock version after a WooCommerce-side stock mutation (checkout, admin, etc.).
	 */
	public static function bump_version( int $product_id ): int {
		if ( $product_id <= 0 ) {
			return 0;
		}

		$current = max( 0, (int) get_post_meta( $product_id, self::VERSION_META, true ) );
		$next    = $current + 1;
		update_post_meta( $product_id, self::VERSION_META, $next );

		return $next;
	}

	/**
	 * Last synced stock version from product_map.meta_json, or current product version when unset.
	 *
	 * @param object|null $map product_map row object.
	 */
	public static function baseline_version( WC_Product $product, ?object $map = null ): int {
		unset( $product );
		$stored = self::read_map_stock_version( $map );
		if ( null !== $stored ) {
			return $stored;
		}

		return 0;
	}

	/**
	 * Load map row and return baseline version for a product on a connection.
	 */
	public static function baseline_for_product( WC_Product $product, int $connection_id ): int {
		if ( $connection_id <= 0 || ! class_exists( 'SheetSync_Product_Map_Repository', false ) ) {
			return 0;
		}

		$map = ( new SheetSync_Product_Map_Repository() )->find_by_product_id(
			$connection_id,
			(int) $product->get_id()
		);

		return self::baseline_version( $product, $map );
	}

	/**
	 * Whether a sheet stock write should be rejected as stale (WC stock changed since last sync).
	 *
	 * @param string|int $sheet_qty Raw sheet cell value.
	 */
	public static function should_reject_sheet_stock(
		WC_Product $product,
		$sheet_qty,
		?int $baseline_version,
		int $connection_id = 0,
		int $sheet_row = 0,
		bool $bypass_guard = false
	): bool {
		if ( $bypass_guard || ! apply_filters( 'sheetsync_stock_guard_enabled', true, $connection_id, $product ) ) {
			return false;
		}

		if ( trim( (string) $sheet_qty ) === '' ) {
			return false;
		}

		$sheet_int = (int) $sheet_qty;
		$wc_int    = (int) $product->get_stock_quantity();
		if ( $sheet_int === $wc_int ) {
			return false;
		}

		$baseline = null !== $baseline_version
			? max( 0, $baseline_version )
			: 0;
		$current  = self::get_version( $product );

		if ( $current === $baseline ) {
			return false;
		}

		self::log_stale_stock_rejection(
			$connection_id,
			$product,
			$sheet_row,
			$sheet_int,
			$wc_int,
			$baseline,
			$current
		);

		return true;
	}

	/**
	 * FIX M-9: final, non-cached re-check immediately before save(). should_reject_sheet_stock()
	 * only compares against the in-memory $product object's cached version meta, captured once
	 * at the start of row processing (prime_stock_guard()) — a WC-side stock mutation (e.g. a
	 * customer checkout) landing between that check and the eventual save() several lines/field-
	 * applications later is not re-validated and could be silently overwritten by stale sheet
	 * stock. This reads VERSION_META fresh from the database (bypassing any cached product
	 * object) immediately before the write, closing the window down to the gap between this
	 * call and save() itself.
	 */
	public static function version_changed_since_baseline( int $product_id, ?int $baseline_version ): bool {
		if ( $product_id <= 0 ) {
			return false;
		}
		$live = max( 0, (int) get_post_meta( $product_id, self::VERSION_META, true ) );
		return $live !== max( 0, (int) $baseline_version );
	}

	/**
	 * Persist the current stock version baseline after a successful sheet pull/update.
	 */
	public static function persist_baseline(
		int $connection_id,
		WC_Product $product,
		?object $map = null,
		?SheetSync_Product_Map_Repository $map_repo = null
	): void {
		if ( $connection_id <= 0 || ! class_exists( 'SheetSync_Product_Map_Repository', false ) ) {
			return;
		}

		$repo = $map_repo ?? new SheetSync_Product_Map_Repository();
		if ( ! $map instanceof stdClass ) {
			$map = $repo->find_by_product_id( $connection_id, (int) $product->get_id() );
		}
		if ( ! $map || empty( $map->external_key ) ) {
			return;
		}

		$meta                     = self::decode_map_meta( $map );
		$meta[ self::MAP_META_KEY ] = self::get_version( $product );

		$repo->upsert(
			$connection_id,
			array(
				'external_key' => (string) $map->external_key,
				'product_id'   => (int) $product->get_id(),
				'meta_json'    => wp_json_encode( $meta ),
			)
		);
	}

	/**
	 * @param object|null $map
	 */
	private static function read_map_stock_version( ?object $map ): ?int {
		if ( ! $map || empty( $map->meta_json ) ) {
			return null;
		}

		$meta = self::decode_map_meta( $map );
		if ( ! array_key_exists( self::MAP_META_KEY, $meta ) ) {
			return null;
		}

		return max( 0, (int) $meta[ self::MAP_META_KEY ] );
	}

	/**
	 * @param object|null $map
	 * @return array<string, mixed>
	 */
	private static function decode_map_meta( ?object $map ): array {
		if ( ! $map || empty( $map->meta_json ) ) {
			return array();
		}

		$decoded = json_decode( (string) $map->meta_json, true );
		return is_array( $decoded ) ? $decoded : array();
	}

	private static function log_stale_stock_rejection(
		int $connection_id,
		WC_Product $product,
		int $sheet_row,
		int $sheet_qty,
		int $wc_qty,
		int $baseline_version,
		int $current_version
	): void {
		if ( class_exists( 'SheetSync_Conflict_Resolver', false ) ) {
			SheetSync_Conflict_Resolver::record_inventory_race(
				$connection_id,
				$product,
				$sheet_row,
				$sheet_qty,
				$wc_qty,
				$baseline_version,
				$current_version
			);
			return;
		}

		$sku = $product->get_sku() ?: '#' . $product->get_id();
		$msg = sprintf(
			/* translators: 1: sheet row, 2: SKU or product id, 3: sheet qty, 4: WC qty, 5: baseline version, 6: current version */
			__(
				'Stale sheet stock rejected (row %1$d, %2$s): sheet=%3$d, WooCommerce=%4$d (stock version %5$d→%6$d).',
				'sheetsync-for-woocommerce'
			),
			max( 0, $sheet_row ),
			$sku,
			$sheet_qty,
			$wc_qty,
			$baseline_version,
			$current_version
		);

		if ( class_exists( 'SheetSync_Logger', false ) ) {
			SheetSync_Logger::log(
				$connection_id > 0 ? $connection_id : null,
				'import',
				'partial',
				0,
				1,
				$msg,
				0
			);
		}
	}
}

endif;
