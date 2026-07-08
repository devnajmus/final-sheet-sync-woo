<?php
/**
 * PRO: Order sync — writes new orders and status changes to a Google Sheet.
 */

/**
 * @package SheetSync_For_WooCommerce
 * @license GPL-2.0-or-later
 * @copyright 2024 MD Najmus Shadat
 */

defined( 'ABSPATH' ) || exit;

class SheetSync_Order_Sync {

    /** First row containing order data (row 1 = headers, row 2 = filter info). */
    public const ORDER_DATA_START_ROW = 3;

    /** Last column read during sheet → WC order status pull. */
    public const ORDER_PULL_LAST_COL = 'L';

    /**
     * Rows read per API request during order status pull.
     */
    public static function order_pull_batch_size(): int {
        return max( 50, min( 1000, (int) apply_filters( 'sheetsync_order_pull_batch_size', 500 ) ) );
    }

    /**
     * Transient key storing row offset when a non-job pull stops before the sheet end.
     */
    private function order_pull_cursor_transient_key( int $connection_id ): string {
        return 'sheetsync_order_pull_offset_' . $connection_id;
    }

    /**
     * Rows per API read when scanning column A for order IDs / TOTAL row.
     */
    public static function order_row_lookup_batch_size(): int {
        $default = self::order_pull_batch_size();
        return max( 50, min( 1000, (int) apply_filters( 'sheetsync_order_row_lookup_batch_size', $default ) ) );
    }

    /**
     * Estimated data rows on the order sheet tab (grid size minus header/filter rows).
     *
     * @return int Row count, or -1 when the sheet cannot be estimated (API/tab failure).
     */
    public function estimate_order_sheet_data_rows( object $conn ): int {
        try {
            $client = new SheetSync_Sheets_Client();
            $client->ensure_sheet_exists( $conn->spreadsheet_id, $conn->sheet_name );
            $grid_rows = $this->get_order_sheet_grid_rows( $client, $conn );
            return max( 0, $grid_rows - self::ORDER_DATA_START_ROW + 1 );
        } catch ( Exception $e ) {
            return -1;
        }
    }

    /**
     * Conservative row estimate when live sheet sizing is unavailable (never use 1).
     */
    private function conservative_order_gate_estimate(): int {
        $cron_threshold = function_exists( 'sheetsync_large_catalog_external_cron_threshold' )
            ? sheetsync_large_catalog_external_cron_threshold()
            : 10000;

        return max(
            $cron_threshold,
            (int) apply_filters( 'sheetsync_order_gate_estimate_fallback', $cron_threshold )
        );
    }

    /**
     * Row estimate for scheduler gates — sheet rows for pull, WC orders for push, max for two-way.
     */
    public function estimate_order_sync_row_count( object $conn, string $job_direction = '' ): int {
        $wc_count   = $this->count_orders_for_connection( $conn );
        $sheet_rows = $this->estimate_order_sheet_data_rows( $conn );
        $fallback   = $this->conservative_order_gate_estimate();
        $direction  = $job_direction;

        if ( str_starts_with( $direction, 'order_' ) ) {
            $direction = substr( $direction, 6 );
        }
        if ( '' === $direction ) {
            $direction = (string) ( $conn->sync_direction ?? '' );
        }

        if ( $sheet_rows < 0 ) {
            $sheet_rows = $fallback;
        }

        if ( in_array( $direction, array( 'pull', 'sheets_to_wc' ), true ) ) {
            return max( 0, $sheet_rows );
        }
        if ( in_array( $direction, array( 'push', 'wc_to_sheets' ), true ) ) {
            return max( 0, $wc_count );
        }

        return max( 0, $wc_count, $sheet_rows );
    }

    /**
     * Cached grid row count for the connection order sheet tab.
     */
    private function get_order_sheet_grid_rows( SheetSync_Sheets_Client $client, object $conn, bool $force_refresh = false ): int {
        static $cache = array();
        $key = (int) $conn->id;
        if ( $force_refresh || ! isset( $cache[ $key ] ) ) {
            try {
                $grid          = $client->get_sheet_grid_size( $conn->spreadsheet_id, $conn->sheet_name );
                $cache[ $key ] = max( 1, (int) ( $grid['rows'] ?? 1000 ) );
            } catch ( Exception $e ) {
                $cache[ $key ] = max(
                    1000,
                    (int) apply_filters( 'sheetsync_order_sheet_grid_fallback_rows', 500000 )
                );
            }
        }

        return (int) $cache[ $key ];
    }

    /**
     * Whether the requested pull/scan window reaches or passes the sheet grid boundary.
     */
    private function order_pull_window_past_sheet_end( int $start_row, int $batch_size, int $grid_rows ): bool {
        $end_row = $start_row + max( 1, $batch_size ) - 1;
        return $end_row >= $grid_rows;
    }

    /**
     * Read a window of column A (inclusive 1-based row bounds).
     *
     * @return array<int, array<int, mixed>>
     */
    private function get_column_a_window(
        object $conn,
        SheetSync_Sheets_Client $client,
        int $start_row,
        int $end_row,
        ?SheetSync_Rate_Limiter $limiter = null
    ): array {
        if ( $start_row > $end_row || $start_row < 1 ) {
            return array();
        }

        if ( $limiter ) {
            $limiter->acquire_read();
        }

        return $client->get_rows(
            $conn->spreadsheet_id,
            "{$conn->sheet_name}!A{$start_row}:A{$end_row}"
        );
    }

    /**
     * Whether column A at $row_num contains the given order ID (single-cell read).
     *
     * @return bool|null True when verified, false when mismatch confirmed, null on API failure.
     */
    private function verify_order_at_sheet_row(
        object $conn,
        SheetSync_Sheets_Client $client,
        int $order_id,
        int $row_num
    ): ?bool {
        if ( $order_id < 1 || $row_num < self::ORDER_DATA_START_ROW ) {
            return false;
        }

        try {
            $limiter = class_exists( 'SheetSync_Rate_Limiter', false ) ? new SheetSync_Rate_Limiter( null, null, (int) $conn->id ) : null;
            $rows    = $this->get_column_a_window( $conn, $client, $row_num, $row_num, $limiter );
            $cell    = $rows[0][0] ?? '';
            if ( strtoupper( (string) $cell ) === 'TOTAL' ) {
                return false;
            }
            return absint( $cell ) === $order_id;
        } catch ( Exception $e ) {
            return null;
        }
    }

    /**
     * Clear stored sheet row meta for an order on one connection.
     */
    private function clear_order_sheet_row_meta( WC_Order $order, int $connection_id ): void {
        $order->delete_meta_data( '_sheetsync_row_num_' . $connection_id );
        if ( (int) $order->get_meta( '_sheetsync_conn_id', true ) === $connection_id ) {
            $order->delete_meta_data( '_sheetsync_row_num' );
        }
        $order->save_meta_data();
    }

    /**
     * Valid WooCommerce order status slugs for sheet column C.
     *
     * @return list<string>
     */
    public static function allowed_status_slugs(): array {
        return array(
            'pending',
            'processing',
            'on-hold',
            'completed',
            'cancelled',
            'refunded',
            'failed',
            'draft',
        );
    }

    public function __construct() {
        // BUG FIX: Use HPOS (Custom Order Tables) compatible hooks.
        // 'woocommerce_new_order' does not always fire in HPOS mode.
        // 'woocommerce_checkout_order_created' works in all modes.
        add_action( 'woocommerce_checkout_order_created',  array( $this, 'on_new_order_object' ), 10, 1 );
        add_action( 'woocommerce_store_api_checkout_order_processed', array( $this, 'on_new_order_object' ), 10, 1 );
        // Legacy fallback (non-HPOS)
        add_action( 'woocommerce_new_order',            array( $this, 'on_new_order' ),     10, 1 );
        add_action( 'woocommerce_order_status_changed', array( $this, 'on_status_change' ), 10, 3 );
        add_action( 'woocommerce_order_refunded',       array( $this, 'on_order_refunded' ), 10, 2 );
        add_action( 'woocommerce_refund_deleted',       array( $this, 'on_refund_deleted' ), 10, 2 );
        add_action( 'woocommerce_before_trash_order',   array( $this, 'on_order_trashed' ), 10, 2 );
        add_action( 'woocommerce_before_delete_order',  array( $this, 'on_order_deleted' ), 10, 2 );
    }

    /**
     * HPOS-compatible: fires with WC_Order object directly.
     * Duplicate guard to prevent the same order from syncing twice.
     */
    public function on_new_order_object( WC_Order $order ): void {
        // Prevent duplicate from legacy hook.
        if ( get_transient( 'sheetsync_order_synced_' . $order->get_id() ) ) return;
        set_transient( 'sheetsync_order_synced_' . $order->get_id(), 'hpos', 60 );

        $this->process_new_order( $order );
    }

    public function on_new_order( int $order_id ): void {
        // Duplicate guard: skip if HPOS hook already fired (transient value = 'hpos').
        $existing = get_transient( 'sheetsync_order_synced_' . $order_id );
        if ( $existing === 'hpos' ) return;
        if ( $existing ) return; // already synced by legacy hook too
        set_transient( 'sheetsync_order_synced_' . $order_id, 'legacy', 60 );

        $order = wc_get_order( $order_id );
        if ( ! $order ) return;

        $this->process_new_order( $order );
    }

    /**
     * Shared logic for both new-order hooks.
     */
    private function process_new_order( WC_Order $order ): void {

        if ( function_exists( 'sheetsync_should_defer_order_push' ) && sheetsync_should_defer_order_push() ) {
            if ( function_exists( 'sheetsync_mark_order_dirty' ) ) {
                sheetsync_mark_order_dirty( (int) $order->get_id() );
            }
            return;
        }

        $connections = SheetSync_Sync_Engine::get_active_connections( 'orders' );
        foreach ( $connections as $conn ) {
            if ( ! in_array( $conn->sync_direction, array( 'wc_to_sheets', 'two_way' ), true ) ) continue;

            // Status filter: if connection targets a specific status, only sync matching orders.
            $status_filter = SheetSync_Sync_Engine::get_order_status_filter( $conn->connection_type );
            if ( $status_filter !== null && $order->get_status() !== $status_filter ) continue;

            try {
                $this->append_order( $order, $conn );
                $this->update_total_row( $conn );
            } catch ( Exception $e ) {
                SheetSync_Logger::error( 'Order sync failed: ' . $e->getMessage(), $conn->id );
            }
        }
    }

    /**
     * Background flush for queued order hooks (checkout / status / refund).
     */
    public function sync_deferred_order( int $order_id ): bool {
        $order = wc_get_order( $order_id );
        if ( ! $order ) {
            return true;
        }

        $connections = SheetSync_Sync_Engine::get_active_connections( 'orders' );

        foreach ( $connections as $conn ) {
            if ( ! in_array( $conn->sync_direction, array( 'wc_to_sheets', 'two_way' ), true ) ) {
                continue;
            }

            $status_filter = SheetSync_Sync_Engine::get_order_status_filter( $conn->connection_type );
            if ( $status_filter !== null && $order->get_status() !== $status_filter ) {
                continue;
            }

            try {
                $this->append_order( $order, $conn );
                $this->update_total_row( $conn );
            } catch ( Exception $e ) {
                SheetSync_Logger::error( 'Deferred order sync failed: ' . $e->getMessage(), $conn->id );
            }
        }

        $this->sync_order_rows_for_status( $order_id, $order->get_status(), null );

        return true;
    }

    /**
     * Normalize WooCommerce status slugs (strip wc- prefix).
     */
    private function normalize_status( string $status ): string {
        return str_replace( 'wc-', '', strtolower( trim( $status ) ) );
    }

    /**
     * Idempotent push fingerprint: order_id + status + WooCommerce modified time.
     */
    public function order_push_fingerprint( WC_Order $order ): string {
        $modified   = $order->get_date_modified();
        $updated_at = $modified
            ? $modified->date( 'Y-m-d H:i:s' )
            : ( $order->get_date_created() ? $order->get_date_created()->date( 'Y-m-d H:i:s' ) : '' );

        return md5(
            (int) $order->get_id()
            . '|' . $this->normalize_status( $order->get_status() )
            . '|' . $updated_at
        );
    }

    private function order_sheet_pull_fp_meta_key( int $connection_id ): string {
        return '_sheetsync_sheet_pull_fp_' . max( 0, $connection_id );
    }

    /**
     * Fingerprint for sheet→WC order status pull (status + WooCommerce modified time).
     */
    public function order_sheet_pull_fingerprint( WC_Order $order, string $sheet_status ): string {
        $modified   = $order->get_date_modified();
        $updated_at = $modified
            ? $modified->date( 'Y-m-d H:i:s' )
            : ( $order->get_date_created() ? $order->get_date_created()->date( 'Y-m-d H:i:s' ) : '' );

        return md5( $this->normalize_status( $sheet_status ) . '|' . $updated_at );
    }

    private function get_order_pull_high_water_row( int $connection_id ): int {
        if ( ! class_exists( 'SheetSync_Sync_State_Repository', false ) ) {
            return 0;
        }
        $settings = ( new SheetSync_Sync_State_Repository() )->get_settings( $connection_id );
        return max( 0, (int) ( $settings['order_pull_high_water_row'] ?? 0 ) );
    }

    private function set_order_pull_high_water_row( int $connection_id, int $row_num ): void {
        if ( $connection_id < 1 || ! class_exists( 'SheetSync_Sync_State_Repository', false ) ) {
            return;
        }
        $repo     = new SheetSync_Sync_State_Repository();
        $settings = $repo->get_settings( $connection_id );
        $settings['order_pull_high_water_row'] = max( self::ORDER_DATA_START_ROW, $row_num );
        $repo->update_settings( $connection_id, $settings );
    }

    private function persist_order_sheet_pull_fingerprint( WC_Order $order, object $conn, string $sheet_status ): void {
        $order->update_meta_data(
            $this->order_sheet_pull_fp_meta_key( (int) $conn->id ),
            $this->order_sheet_pull_fingerprint( $order, $sheet_status )
        );
        $order->save_meta_data();
    }

    private function order_push_hash_meta_key( int $connection_id ): string {
        return '_sheetsync_push_hash_' . max( 0, $connection_id );
    }

    private function order_push_guard_transient_key( int $connection_id, int $order_id, string $fingerprint ): string {
        return 'sheetsync_opush_' . $connection_id . '_' . $order_id . '_' . $fingerprint;
    }

    private function order_push_lock_transient_key( int $connection_id, int $order_id ): string {
        return 'sheetsync_opush_lock_' . $connection_id . '_' . $order_id;
    }

    /**
     * Whether this order state still needs pushing to the sheet for one connection.
     */
    private function should_push_order_to_sheet( WC_Order $order, object $conn ): bool {
        $fingerprint = $this->order_push_fingerprint( $order );
        $conn_id     = (int) $conn->id;
        $order_id    = (int) $order->get_id();

        $stored = (string) $order->get_meta( $this->order_push_hash_meta_key( $conn_id ), true );
        if ( $stored === $fingerprint ) {
            return false;
        }

        if ( get_transient( $this->order_push_guard_transient_key( $conn_id, $order_id, $fingerprint ) ) ) {
            return false;
        }

        return (bool) apply_filters( 'sheetsync_should_push_order_to_sheet', true, $order, $conn, $fingerprint );
    }

    private function begin_order_push_lock( int $connection_id, int $order_id ): bool {
        $lock_key = $this->order_push_lock_transient_key( $connection_id, $order_id );
        if ( get_transient( $lock_key ) ) {
            return false;
        }
        set_transient( $lock_key, 1, 30 );
        return true;
    }

    private function release_order_push_lock( int $connection_id, int $order_id ): void {
        delete_transient( $this->order_push_lock_transient_key( $connection_id, $order_id ) );
    }

    private function mark_order_push_synced( WC_Order $order, object $conn ): void {
        $fingerprint = $this->order_push_fingerprint( $order );
        $conn_id     = (int) $conn->id;
        $order_id    = (int) $order->get_id();

        $order->update_meta_data( $this->order_push_hash_meta_key( $conn_id ), $fingerprint );
        $order->save_meta_data();

        $ttl = (int) apply_filters( 'sheetsync_order_push_guard_ttl', 120 );
        set_transient(
            $this->order_push_guard_transient_key( $conn_id, $order_id, $fingerprint ),
            1,
            max( 30, min( 600, $ttl ) )
        );
        $this->release_order_push_lock( $conn_id, $order_id );
    }

    private function clear_order_push_fingerprint( WC_Order $order, int $connection_id ): void {
        $order->delete_meta_data( $this->order_push_hash_meta_key( $connection_id ) );
        $order->save_meta_data();
    }

    public function on_status_change( int $order_id, string $old_status, string $new_status ): void {
        $old_status = $this->normalize_status( $old_status );
        $new_status = $this->normalize_status( $new_status );

        if ( $old_status === $new_status ) {
            return;
        }

        $guard = get_transient( 'sheetsync_status_changing_' . $order_id );

        /*
         * Transient values:
         * - 'sheet' : status was changed from Google Sheets (webhook / manual pull).
         *             Caller runs cross-sheet moves; skip here to avoid duplicate work.
         * - 'wc'    : status change already being synced from WooCommerce → Sheets.
         *             Skip to avoid duplicate API writes / loops.
         */
        if ( 'wc' === $guard ) {
            return;
        }

        if ( 'sheet' === $guard ) {
            return;
        }

        if ( ! $guard ) {
            set_transient( 'sheetsync_status_changing_' . $order_id, 'wc', 30 );
        }

        if ( function_exists( 'sheetsync_should_defer_order_push' ) && sheetsync_should_defer_order_push() ) {
            if ( function_exists( 'sheetsync_mark_order_dirty' ) ) {
                sheetsync_mark_order_dirty( $order_id );
            }
            delete_transient( 'sheetsync_status_changing_' . $order_id );
            return;
        }

        $this->sync_order_rows_for_status( $order_id, $new_status, null );

        delete_transient( 'sheetsync_status_changing_' . $order_id );
    }

    /**
     * Sync net order total to sheet column H after a refund is created.
     *
     * @param int $order_id  Parent order ID.
     * @param int $refund_id Refund ID (unused; required by hook signature).
     */
    public function on_order_refunded( int $order_id, int $refund_id ): void {
        unset( $refund_id );
        $this->sync_order_total_to_sheets( $order_id, 'refund' );
    }

    /**
     * Re-sync net total when an admin deletes a refund from an order.
     *
     * @param int $refund_id Deleted refund ID.
     * @param int $order_id  Parent order ID.
     */
    public function on_refund_deleted( int $refund_id, int $order_id ): void {
        unset( $refund_id );
        $this->sync_order_total_to_sheets( $order_id, 'refund_deleted' );
    }

    /**
     * Remove a trashed order from every WC→Sheets order connection.
     *
     * @param int           $order_id Order ID.
     * @param WC_Order|null $order    Order object when available (HPOS-compatible hooks).
     */
    public function on_order_trashed( int $order_id, $order = null ): void {
        $this->remove_order_from_all_sheets( $order_id, $order instanceof WC_Order ? $order : null, 'trashed' );
    }

    /**
     * Remove a permanently deleted order from every WC→Sheets order connection.
     *
     * @param int           $order_id Order ID.
     * @param WC_Order|null $order    Order object when available (HPOS-compatible hooks).
     */
    public function on_order_deleted( int $order_id, $order = null ): void {
        $this->remove_order_from_all_sheets( $order_id, $order instanceof WC_Order ? $order : null, 'deleted' );
    }

    /**
     * Delete sheet rows for an order across all active order connections.
     */
    private function remove_order_from_all_sheets( int $order_id, ?WC_Order $order, string $context ): void {
        if ( ! $order ) {
            $order = wc_get_order( $order_id );
        }

        $connections = SheetSync_Sync_Engine::get_active_connections( 'orders' );
        if ( empty( $connections ) ) {
            return;
        }

        $client = new SheetSync_Sheets_Client();

        foreach ( $connections as $conn ) {
            if ( ! in_array( $conn->sync_direction, array( 'wc_to_sheets', 'two_way' ), true ) ) {
                continue;
            }

            $row_num = $order
                ? $this->resolve_order_sheet_row( $order, $conn, $client )
                : $this->find_order_row_in_sheet( $conn, $order_id, $client );

            if ( ! $row_num ) {
                continue;
            }

            try {
                if ( $order ) {
                    $this->delete_order_row_from_connection( $order, $conn, $client, $row_num );
                } else {
                    $this->delete_order_row_by_id( $conn, $client, $row_num );
                }
                SheetSync_Logger::log(
                    $conn->id,
                    'order_delete',
                    'success',
                    1,
                    0,
                    sprintf(
                        /* translators: 1: order ID, 2: context slug e.g. trashed or deleted */
                        __( 'Order #%1$d removed from sheet (order %2$s).', 'sheetsync-for-woocommerce' ),
                        $order_id,
                        $context
                    )
                );
            } catch ( Exception $e ) {
                SheetSync_Logger::error(
                    sprintf( 'Order %s sheet removal failed: %s', $context, $e->getMessage() ),
                    $conn->id
                );
            }
        }
    }

    /**
     * Delete a sheet row when the WooCommerce order object is no longer available.
     */
    private function delete_order_row_by_id( object $conn, SheetSync_Sheets_Client $client, int $row_num ): void {
        $client->ensure_sheet_exists( $conn->spreadsheet_id, $conn->sheet_name );
        $client->delete_row( $conn->spreadsheet_id, $conn->sheet_name, $row_num );
        $this->rebuild_row_meta( $conn, $client, $row_num );
        $this->update_total_row( $conn, self::ORDER_DATA_START_ROW );
    }

    /**
     * Net order total for sheet column H (gross minus refunds).
     */
    private function format_order_net_total( WC_Order $order ): string {
        $net = max( 0.0, (float) $order->get_total() - (float) $order->get_total_refunded() );
        if ( function_exists( 'wc_format_decimal' ) ) {
            return wc_format_decimal( $net, wc_get_price_decimals() );
        }
        return (string) $net;
    }

    /**
     * Update column H and TOTAL row for every WC→Sheets order connection that has this order.
     */
    private function sync_order_total_to_sheets( int $order_id, string $context ): void {
        if ( function_exists( 'sheetsync_should_defer_order_push' ) && sheetsync_should_defer_order_push() ) {
            if ( function_exists( 'sheetsync_mark_order_dirty' ) ) {
                sheetsync_mark_order_dirty( $order_id );
            }
            return;
        }

        $order = wc_get_order( $order_id );
        if ( ! $order ) {
            return;
        }

        $connections = SheetSync_Sync_Engine::get_active_connections( 'orders' );
        if ( empty( $connections ) ) {
            return;
        }

        $client    = new SheetSync_Sheets_Client();
        $net_total = $this->format_order_net_total( $order );

        foreach ( $connections as $conn ) {
            if ( ! in_array( $conn->sync_direction, array( 'wc_to_sheets', 'two_way' ), true ) ) {
                continue;
            }

            $row_num = $this->resolve_order_sheet_row( $order, $conn, $client );
            if ( ! $row_num ) {
                continue;
            }

            try {
                if ( ! $this->should_push_order_to_sheet( $order, $conn ) ) {
                    continue;
                }
                if ( ! $this->begin_order_push_lock( (int) $conn->id, (int) $order->get_id() ) ) {
                    continue;
                }
                $client->ensure_sheet_exists( $conn->spreadsheet_id, $conn->sheet_name );
                $client->update_cell( $conn->spreadsheet_id, $conn->sheet_name, $row_num, 'H', $net_total );
                $this->update_total_row( $conn );
                $this->mark_order_push_synced( $order, $conn );
                SheetSync_Logger::log(
                    $conn->id,
                    'order_refund',
                    'success',
                    1,
                    0,
                    sprintf(
                        /* translators: 1: order ID, 2: net total, 3: context slug */
                        __( 'Order #%1$d total updated to %2$s (%3$s).', 'sheetsync-for-woocommerce' ),
                        $order_id,
                        $net_total,
                        $context
                    )
                );
            } catch ( Exception $e ) {
                $this->release_order_push_lock( (int) $conn->id, (int) $order->get_id() );
                SheetSync_Logger::error( 'Order refund total sync failed: ' . $e->getMessage(), $conn->id );
            }
        }
    }

    /**
     * Move order rows between status sheets after a status change (WooCommerce or Google Sheet).
     *
     * @param int      $order_id             WooCommerce order ID.
     * @param string   $new_status           Target status slug (e.g. failed, completed).
     * @param int|null $source_connection_id Connection for the sheet tab where the user edited (webhook).
     */
    public function sync_order_rows_for_status( int $order_id, string $new_status, ?int $source_connection_id = null ): void {
        $new_status = $this->normalize_status( $new_status );

        $order = wc_get_order( $order_id );
        if ( ! $order ) {
            return;
        }

        $all_connections = SheetSync_Sync_Engine::get_active_connections( 'orders' );
        if ( empty( $all_connections ) ) {
            return;
        }

        $client = new SheetSync_Sheets_Client();

        foreach ( $all_connections as $conn ) {
            if ( ! in_array( $conn->sync_direction, array( 'wc_to_sheets', 'two_way', 'sheets_to_wc' ), true ) ) {
                continue;
            }

            $status_filter = SheetSync_Sync_Engine::get_order_status_filter( $conn->connection_type );

            // ── "Orders (All)" connection: update status cell only ──
            if ( $status_filter === null ) {
                $row_num = $this->resolve_order_sheet_row( $order, $conn, $client );
                if ( ! $row_num ) {
                    continue;
                }

                try {
                    if ( ! $this->should_push_order_to_sheet( $order, $conn ) ) {
                        continue;
                    }
                    if ( ! $this->begin_order_push_lock( (int) $conn->id, (int) $order->get_id() ) ) {
                        continue;
                    }
                    $client->ensure_sheet_exists( $conn->spreadsheet_id, $conn->sheet_name );
                    $client->update_cell( $conn->spreadsheet_id, $conn->sheet_name, $row_num, 'C', $new_status );
                    $this->mark_order_push_synced( $order, $conn );
                    SheetSync_Logger::log( $conn->id, 'order_status', 'success', 1, 0, "Order #{$order_id} status → {$new_status}" );
                } catch ( Exception $e ) {
                    $this->release_order_push_lock( (int) $conn->id, (int) $order->get_id() );
                    SheetSync_Logger::error( 'Order status update failed: ' . $e->getMessage(), $conn->id );
                }
                continue;
            }

            $row_on_tab = $this->resolve_order_sheet_row( $order, $conn, $client );

            if ( $new_status === $status_filter ) {
                if ( ! $row_on_tab ) {
                    try {
                        $this->append_order( $order, $conn );
                        $this->update_total_row( $conn, self::ORDER_DATA_START_ROW );
                        SheetSync_Logger::log( $conn->id, 'order_status', 'success', 1, 0,
                            "Order #{$order_id} added to {$conn->connection_type} sheet." );
                    } catch ( Exception $e ) {
                        SheetSync_Logger::error( 'Order status move-in failed: ' . $e->getMessage(), $conn->id );
                    }
                } else {
                    try {
                        if ( ! $this->should_push_order_to_sheet( $order, $conn ) ) {
                            continue;
                        }
                        if ( ! $this->begin_order_push_lock( (int) $conn->id, (int) $order->get_id() ) ) {
                            continue;
                        }
                        $client->ensure_sheet_exists( $conn->spreadsheet_id, $conn->sheet_name );
                        $client->update_cell( $conn->spreadsheet_id, $conn->sheet_name, $row_on_tab, 'C', $new_status );
                        $order->update_meta_data( '_sheetsync_row_num_' . $conn->id, $row_on_tab );
                        $order->save_meta_data();
                        $this->mark_order_push_synced( $order, $conn );
                    } catch ( Exception $e ) {
                        $this->release_order_push_lock( (int) $conn->id, (int) $order->get_id() );
                        SheetSync_Logger::error( 'Order status cell update failed: ' . $e->getMessage(), $conn->id );
                    }
                }
                continue;
            }

            if ( $row_on_tab ) {
                try {
                    $this->delete_order_row_from_connection( $order, $conn, $client, $row_on_tab );
                    SheetSync_Logger::log( $conn->id, 'order_status', 'success', 1, 0,
                        "Order #{$order_id} removed from {$conn->connection_type} sheet (now {$new_status})." );
                } catch ( Exception $e ) {
                    SheetSync_Logger::error( 'Order row delete failed: ' . $e->getMessage(), $conn->id );
                }
            }
        }
    }

    /**
     * Read status edits from every sheet→WC / two-way order connection.
     *
     * @return array{processed:int,skipped:int,errors:int}
     */
    public function pull_all_order_statuses_from_sheets(): array {
        $totals = array(
            'processed' => 0,
            'skipped'   => 0,
            'errors'    => 0,
            'done'      => true,
            'partial'   => false,
            'timed_out' => false,
        );

        foreach ( SheetSync_Sync_Engine::get_active_connections( 'orders' ) as $conn ) {
            if ( ! in_array( $conn->sync_direction, array( 'sheets_to_wc', 'two_way' ), true ) ) {
                continue;
            }
            if ( ! self::connection_passes_scheduler_gate( $conn ) ) {
                continue;
            }
            $result = $this->sync_order_statuses_from_sheet( $conn );
            $totals['processed'] += (int) ( $result['processed'] ?? 0 );
            $totals['skipped']   += (int) ( $result['skipped'] ?? 0 );
            $totals['errors']    += (int) ( $result['errors'] ?? 0 );
            if ( empty( $result['done'] ) ) {
                $totals['done'] = false;
            }
            if ( ! empty( $result['partial'] ) ) {
                $totals['partial'] = true;
            }
            if ( ! empty( $result['timed_out'] ) ) {
                $totals['timed_out'] = true;
            }
        }

        return $totals;
    }

    /**
     * Pull status edits only from connections with real-time (auto-sync) enabled.
     *
     * @return array{processed:int,skipped:int,errors:int}
     */
    public function pull_realtime_order_statuses_from_sheets(): array {
        $totals = array(
            'processed' => 0,
            'skipped'   => 0,
            'errors'    => 0,
            'done'      => true,
            'partial'   => false,
            'timed_out' => false,
        );

        if ( ! class_exists( 'SheetSync_Order_Sheet_Poller', false ) ) {
            return $this->pull_all_order_statuses_from_sheets();
        }

        $state_repo = class_exists( 'SheetSync_Sync_State_Repository', false )
            ? new SheetSync_Sync_State_Repository()
            : null;

        foreach ( SheetSync_Order_Sheet_Poller::order_realtime_connections() as $conn ) {
            if ( $state_repo && $state_repo->is_locked( (int) $conn->id ) ) {
                continue;
            }

            if ( ! self::connection_passes_scheduler_gate( $conn ) ) {
                continue;
            }

            $result = $this->sync_order_statuses_from_sheet( $conn, false );
            $totals['processed'] += (int) ( $result['processed'] ?? 0 );
            $totals['skipped']   += (int) ( $result['skipped'] ?? 0 );
            $totals['errors']    += (int) ( $result['errors'] ?? 0 );
            if ( empty( $result['done'] ) ) {
                $totals['done'] = false;
            }
            if ( ! empty( $result['partial'] ) ) {
                $totals['partial'] = true;
            }
            if ( ! empty( $result['timed_out'] ) ) {
                $totals['timed_out'] = true;
            }
        }

        return $totals;
    }

    /**
     * Whether an order connection may run inline/poller pull (same gates as Sync Coordinator).
     */
    public static function connection_passes_scheduler_gate( object $conn ): bool {
        if ( ! function_exists( 'sheetsync_block_sync_if_scheduler_gate_fails' ) ) {
            return true;
        }

        $connection_id  = (int) ( $conn->id ?? 0 );
        if ( $connection_id < 1 ) {
            return false;
        }

        $sync_direction = (string) ( $conn->sync_direction ?? 'sheets_to_wc' );
        $gate_direction = 'sheets_to_wc';
        if ( 'two_way' === $sync_direction ) {
            $gate_direction = 'two_way';
        } elseif ( 'wc_to_sheets' === $sync_direction ) {
            $gate_direction = 'wc_to_sheets';
        }

        $block = sheetsync_block_sync_if_scheduler_gate_fails(
            $connection_id,
            $conn,
            $gate_direction,
            array( 'triggered_by' => 'order_poll' )
        );

        return null === $block;
    }

    /**
     * Find a 1-based row number for an order ID in column A (windowed reads; skips header / filter / TOTAL).
     */
    private function find_order_row_in_sheet( object $conn, int $order_id, SheetSync_Sheets_Client $client ): int {
        if ( $order_id < 1 ) {
            return 0;
        }

        $batch_size = self::order_row_lookup_batch_size();
        $start_row  = self::ORDER_DATA_START_ROW;
        $max_scan   = max( $batch_size, (int) apply_filters( 'sheetsync_order_row_lookup_max_rows', 500000 ) );
        $scanned    = 0;
        $limiter    = class_exists( 'SheetSync_Rate_Limiter', false ) ? new SheetSync_Rate_Limiter( null, null, (int) $conn->id ) : null;
        $grid_rows  = $this->get_order_sheet_grid_rows( $client, $conn );

        while ( $scanned < $max_scan ) {
            $end_row = $start_row + $batch_size - 1;

            try {
                $rows = $this->get_column_a_window( $conn, $client, $start_row, $end_row, $limiter );
            } catch ( SheetSync_Rate_Limit_Exception $e ) {
                return 0;
            } catch ( Exception $e ) {
                return 0;
            }

            if ( empty( $rows ) ) {
                if ( $this->order_pull_window_past_sheet_end( $start_row, $batch_size, $grid_rows ) ) {
                    return 0;
                }
                $start_row += $batch_size;
                $scanned   += $batch_size;
                continue;
            }

            foreach ( $rows as $i => $r ) {
                $row_1based = $start_row + (int) $i;
                $cell       = $r[0] ?? '';
                if ( strtoupper( (string) $cell ) === 'TOTAL' ) {
                    continue;
                }
                if ( absint( $cell ) === $order_id ) {
                    return $row_1based;
                }
            }

            if ( $this->order_pull_window_past_sheet_end( $start_row, $batch_size, $grid_rows ) ) {
                return 0;
            }

            $start_row += $batch_size;
            $scanned   += $batch_size;
        }

        return 0;
    }

    /**
     * Find the first TOTAL row in column A using windowed reads.
     */
    private function find_total_row_in_sheet( object $conn, SheetSync_Sheets_Client $client ): int {
        $batch_size = self::order_row_lookup_batch_size();
        $start_row  = self::ORDER_DATA_START_ROW;
        $max_scan   = max( $batch_size, (int) apply_filters( 'sheetsync_order_row_lookup_max_rows', 500000 ) );
        $scanned    = 0;
        $limiter    = class_exists( 'SheetSync_Rate_Limiter', false ) ? new SheetSync_Rate_Limiter( null, null, (int) $conn->id ) : null;
        $grid_rows  = $this->get_order_sheet_grid_rows( $client, $conn );

        while ( $scanned < $max_scan ) {
            $end_row = $start_row + $batch_size - 1;

            try {
                $rows = $this->get_column_a_window( $conn, $client, $start_row, $end_row, $limiter );
            } catch ( Exception $e ) {
                return 0;
            }

            if ( empty( $rows ) ) {
                if ( $this->order_pull_window_past_sheet_end( $start_row, $batch_size, $grid_rows ) ) {
                    return 0;
                }
                $start_row += $batch_size;
                $scanned   += $batch_size;
                continue;
            }

            foreach ( $rows as $i => $r ) {
                if ( ( $r[0] ?? '' ) === 'TOTAL' ) {
                    return $start_row + (int) $i;
                }
            }

            if ( $this->order_pull_window_past_sheet_end( $start_row, $batch_size, $grid_rows ) ) {
                return 0;
            }

            $start_row += $batch_size;
            $scanned   += $batch_size;
        }

        return 0;
    }

    /**
     * Find all TOTAL row numbers in column A (windowed scan).
     *
     * @return list<int> 1-based row numbers, descending order not guaranteed.
     */
    private function find_all_total_rows_in_sheet( object $conn, SheetSync_Sheets_Client $client ): array {
        $batch_size = self::order_row_lookup_batch_size();
        $start_row  = self::ORDER_DATA_START_ROW;
        $max_scan   = max( $batch_size, (int) apply_filters( 'sheetsync_order_row_lookup_max_rows', 500000 ) );
        $scanned    = 0;
        $limiter    = class_exists( 'SheetSync_Rate_Limiter', false ) ? new SheetSync_Rate_Limiter( null, null, (int) $conn->id ) : null;
        $grid_rows  = $this->get_order_sheet_grid_rows( $client, $conn );
        $found      = array();

        while ( $scanned < $max_scan ) {
            $end_row = $start_row + $batch_size - 1;

            try {
                $rows = $this->get_column_a_window( $conn, $client, $start_row, $end_row, $limiter );
            } catch ( Exception $e ) {
                break;
            }

            if ( empty( $rows ) ) {
                if ( $this->order_pull_window_past_sheet_end( $start_row, $batch_size, $grid_rows ) ) {
                    break;
                }
                $start_row += $batch_size;
                $scanned   += $batch_size;
                continue;
            }

            foreach ( $rows as $i => $r ) {
                if ( ( $r[0] ?? '' ) === 'TOTAL' ) {
                    $found[] = $start_row + (int) $i;
                }
            }

            if ( $this->order_pull_window_past_sheet_end( $start_row, $batch_size, $grid_rows ) ) {
                break;
            }

            $start_row += $batch_size;
            $scanned   += $batch_size;
        }

        rsort( $found );
        return $found;
    }

    /**
     * Last 1-based row in column A that holds order data (not header/info/TOTAL).
     */
    private function find_last_order_data_row(
        object $conn,
        SheetSync_Sheets_Client $client,
        int $data_start_row = self::ORDER_DATA_START_ROW
    ): int {
        $batch_size  = self::order_row_lookup_batch_size();
        $start_row   = $data_start_row;
        $max_scan    = max( $batch_size, (int) apply_filters( 'sheetsync_order_row_lookup_max_rows', 500000 ) );
        $scanned     = 0;
        $last_data   = $data_start_row - 1;
        $limiter     = class_exists( 'SheetSync_Rate_Limiter', false ) ? new SheetSync_Rate_Limiter( null, null, (int) $conn->id ) : null;
        $grid_rows   = $this->get_order_sheet_grid_rows( $client, $conn );

        while ( $scanned < $max_scan ) {
            $end_row = $start_row + $batch_size - 1;

            try {
                $rows = $this->get_column_a_window( $conn, $client, $start_row, $end_row, $limiter );
            } catch ( Exception $e ) {
                break;
            }

            if ( empty( $rows ) ) {
                if ( $this->order_pull_window_past_sheet_end( $start_row, $batch_size, $grid_rows ) ) {
                    break;
                }
                $start_row += $batch_size;
                $scanned   += $batch_size;
                continue;
            }

            foreach ( $rows as $i => $r ) {
                $row_1based = $start_row + (int) $i;
                if ( $row_1based < $data_start_row ) {
                    continue;
                }
                $cell = $r[0] ?? '';
                if ( $cell !== '' && $cell !== 'TOTAL' ) {
                    $last_data = $row_1based;
                }
            }

            if ( $this->order_pull_window_past_sheet_end( $start_row, $batch_size, $grid_rows ) ) {
                break;
            }

            $start_row += $batch_size;
            $scanned   += $batch_size;
        }

        return $last_data;
    }

    /**
     * Resolve 1-based sheet row for an order — order meta first, column scan only as fallback.
     */
    public function resolve_order_sheet_row( WC_Order $order, object $conn, SheetSync_Sheets_Client $client ): int {
        $order_id = (int) $order->get_id();
        $conn_id  = (int) $conn->id;

        $row_num = (int) $order->get_meta( '_sheetsync_row_num_' . $conn_id, true );
        if ( $row_num > 0 ) {
            $verified = $this->verify_order_at_sheet_row( $conn, $client, $order_id, $row_num );
            if ( true === $verified ) {
                return $row_num;
            }
            if ( false === $verified ) {
                $this->clear_order_sheet_row_meta( $order, $conn_id );
            } else {
                return $row_num;
            }
        }

        $legacy_conn = (int) $order->get_meta( '_sheetsync_conn_id', true );
        if ( $legacy_conn === $conn_id ) {
            $row_num = (int) $order->get_meta( '_sheetsync_row_num', true );
            if ( $row_num > 0 ) {
                $verified = $this->verify_order_at_sheet_row( $conn, $client, $order_id, $row_num );
                if ( true === $verified ) {
                    $order->update_meta_data( '_sheetsync_row_num_' . $conn_id, $row_num );
                    $order->save_meta_data();
                    return $row_num;
                }
                if ( null === $verified ) {
                    return $row_num;
                }
            }
        }

        $row_num = $this->find_order_row_in_sheet( $conn, $order_id, $client );
        if ( $row_num > 0 ) {
            $order->update_meta_data( '_sheetsync_row_num_' . $conn_id, $row_num );
            $order->update_meta_data( '_sheetsync_row_num', $row_num );
            $order->update_meta_data( '_sheetsync_conn_id', $conn_id );
            $order->save_meta_data();
        }

        return $row_num;
    }

    /**
     * Delete one order row from a connection sheet and fix row meta for remaining orders.
     */
    private function delete_order_row_from_connection(
        WC_Order $order,
        object $conn,
        SheetSync_Sheets_Client $client,
        int $row_num
    ): void {
        $client->ensure_sheet_exists( $conn->spreadsheet_id, $conn->sheet_name );
        $client->delete_row( $conn->spreadsheet_id, $conn->sheet_name, $row_num );

        $order->delete_meta_data( '_sheetsync_row_num_' . $conn->id );
        $order->delete_meta_data( '_sheetsync_row_num' );
        $this->clear_order_push_fingerprint( $order, (int) $conn->id );
        $order->save_meta_data();

        $this->rebuild_row_meta( $conn, $client, $row_num );
        $this->update_total_row( $conn, self::ORDER_DATA_START_ROW );
    }

    /**
     * Ensure the Google Sheet tab exists and has order headers (used on save + sync).
     */
    public function bootstrap_order_sheet( object $conn ): void {
        $client = new SheetSync_Sheets_Client();
        $this->prepare_order_sheet( $conn, $client );
        $this->ensure_sheet_user_experience( $conn, $client );
    }

    /**
     * Dropdown on column C + helpful info row (safe to run repeatedly).
     */
    public function ensure_sheet_user_experience( object $conn, ?SheetSync_Sheets_Client $client = null ): void {
        if ( empty( $conn->spreadsheet_id ) || empty( $conn->sheet_name ) ) {
            return;
        }

        $client = $client ?? new SheetSync_Sheets_Client();
        try {
            $client->ensure_sheet_exists( $conn->spreadsheet_id, $conn->sheet_name );
            $this->refresh_sheet_info_row( $conn, $client );
            $client->apply_order_status_dropdown(
                $conn->spreadsheet_id,
                $conn->sheet_name,
                self::allowed_status_slugs(),
                self::ORDER_DATA_START_ROW,
                500
            );
        } catch ( Exception $e ) {
            SheetSync_Logger::log(
                (int) ( $conn->id ?? 0 ),
                'order',
                'partial',
                0,
                0,
                'Order sheet UX setup: ' . $e->getMessage()
            );
        }
    }

    /**
     * Ensure the Google Sheet tab exists and has order headers before read/write.
     */
    private function prepare_order_sheet( object $conn, SheetSync_Sheets_Client $client ): void {
        $client->ensure_sheet_exists( $conn->spreadsheet_id, $conn->sheet_name );
        $this->ensure_headers( $conn, $client );
    }

    private function append_order( WC_Order $order, object $conn ): void {
        if ( ! $this->should_push_order_to_sheet( $order, $conn ) ) {
            return;
        }
        if ( ! $this->begin_order_push_lock( (int) $conn->id, (int) $order->get_id() ) ) {
            return;
        }

        try {
            $this->append_order_to_sheet( $order, $conn );
            $this->mark_order_push_synced( $order, $conn );
        } catch ( \Throwable $e ) {
            // \Throwable so a TypeError still releases the lock before propagating,
            // instead of leaving the order's push lock stuck.
            $this->release_order_push_lock( (int) $conn->id, (int) $order->get_id() );
            throw $e;
        }
    }

    /**
     * Write a new order row or update an existing mapped row on the sheet tab.
     */
    private function append_order_to_sheet( WC_Order $order, object $conn ): void {
        $client = new SheetSync_Sheets_Client();
        $this->prepare_order_sheet( $conn, $client );

        $existing_row = $this->resolve_order_sheet_row( $order, $conn, $client );
        if ( $existing_row > 0 ) {
            $this->update_order_row_on_sheet( $order, $conn, $client, $existing_row );
            return;
        }

        $row = $this->order_to_sheet_row( $order );

        $total_row_num = $this->find_total_row_in_sheet( $conn, $client );

        if ( $total_row_num ) {
            // Insert the new order row just ABOVE the TOTAL row.
            // Use insertDimension to push TOTAL down, then write the new row.
            $sheet_id = $client->get_sheet_id( $conn->spreadsheet_id, $conn->sheet_name );

            $insert_url  = 'https://sheets.googleapis.com/v4/spreadsheets/' . rawurlencode( $conn->spreadsheet_id ) . ':batchUpdate';
            $insert_body = array(
                'requests' => array(
                    array(
                        'insertDimension' => array(
                            'range' => array(
                                'sheetId'    => $sheet_id,
                                'dimension'  => 'ROWS',
                                'startIndex' => $total_row_num - 1, // 0-based, insert before TOTAL
                                'endIndex'   => $total_row_num,
                            ),
                            'inheritFromBefore' => false,
                        ),
                    ),
                ),
            );
            SheetSync_Google_Auth::api_post( $insert_url, $insert_body );

            // Write data into the newly inserted row.
            $client->set_rows(
                $conn->spreadsheet_id,
                "{$conn->sheet_name}!A{$total_row_num}:L{$total_row_num}",
                array( $row )
            );

            $new_row_num = $total_row_num; // The inserted row IS the new data row.
        } else {
            // No TOTAL row yet — append and use API response for row number.
            $new_row_num = $client->append_rows( $conn->spreadsheet_id, "{$conn->sheet_name}!A:L", array( $row ) );
            if ( $new_row_num < 1 ) {
                $new_row_num = $this->find_last_order_data_row( $conn, $client );
            }
        }

        $order->update_meta_data( '_sheetsync_row_num_' . $conn->id, $new_row_num );
        $order->update_meta_data( '_sheetsync_row_num', $new_row_num );
        $order->update_meta_data( '_sheetsync_conn_id', $conn->id );
        $order->save_meta_data();

        SheetSync_Logger::log( $conn->id, 'order', 'success', 1, 0,
            "Order #{$order->get_id()} synced to row {$new_row_num}" );
    }

    /**
     * Sheet API write for an existing mapped order row (caller handles dedupe).
     */
    private function update_order_row_on_sheet(
        WC_Order $order,
        object $conn,
        SheetSync_Sheets_Client $client,
        int $row_num
    ): void {
        $client->set_rows(
            $conn->spreadsheet_id,
            "{$conn->sheet_name}!A{$row_num}:L{$row_num}",
            array( $this->order_to_sheet_row( $order ) )
        );

        $order->update_meta_data( '_sheetsync_row_num_' . $conn->id, $row_num );
        $order->update_meta_data( '_sheetsync_row_num', $row_num );
        $order->update_meta_data( '_sheetsync_conn_id', $conn->id );
        $order->save_meta_data();

        SheetSync_Logger::log(
            $conn->id,
            'order',
            'success',
            1,
            0,
            sprintf(
                /* translators: 1: order ID, 2: sheet row number */
                __( 'Order #%1$d updated at row %2$d.', 'sheetsync-for-woocommerce' ),
                $order->get_id(),
                $row_num
            )
        );
    }

    /**
     * Write or update the TOTAL row at the bottom of an order sheet.
     * Deletes any existing TOTAL row first, then appends a fresh one.
     * SUM covers only actual data rows (row 2 to last data row).
     */
    public function update_total_row( object $conn, int $data_start_row = self::ORDER_DATA_START_ROW ): void {
        try {
            $client = new SheetSync_Sheets_Client();
            $client->ensure_sheet_exists( $conn->spreadsheet_id, $conn->sheet_name );

            foreach ( $this->find_all_total_rows_in_sheet( $conn, $client ) as $del_row ) {
                $client->delete_row( $conn->spreadsheet_id, $conn->sheet_name, $del_row );
            }

            $data_end_row = $this->find_last_order_data_row( $conn, $client, $data_start_row );

            // SUM covers only actual data rows.
            $sum_formula = $data_end_row >= $data_start_row
                ? "=SUM(H{$data_start_row}:H{$data_end_row})"
                : '0';

            $total_row_num = $data_end_row + 1;
            $total_row     = array( 'TOTAL', '', '', '', '', '', '', $sum_formula, '', '', '', '' );

            $client->set_rows(
                $conn->spreadsheet_id,
                "{$conn->sheet_name}!A{$total_row_num}:L{$total_row_num}",
                array( $total_row )
            );
        } catch ( Exception $e ) {
            SheetSync_Logger::error( 'Total row update failed: ' . $e->getMessage(), $conn->id );
        }
    }

    /**
     * @return array{date_type: string, date_single: string, date_from: string, date_to: string}
     */
    private function get_order_date_filters( object $conn ): array {
        return array(
            'date_type'   => (string) get_option( 'sheetsync_date_filter_type_' . $conn->id, 'all' ),
            'date_single' => (string) get_option( 'sheetsync_date_filter_single_' . $conn->id, '' ),
            'date_from'   => (string) get_option( 'sheetsync_date_filter_from_' . $conn->id, '' ),
            'date_to'     => (string) get_option( 'sheetsync_date_filter_to_' . $conn->id, '' ),
        );
    }

    /**
     * WooCommerce order query for a connection's filters.
     *
     * @param array{date_type?: string, date_single?: string, date_from?: string, date_to?: string} $filters
     * @return array<string, mixed>
     */
    public function build_wc_order_query_args( object $conn, array $filters = array() ): array {
        if ( empty( $filters ) ) {
            $filters = $this->get_order_date_filters( $conn );
        }

        $date_type   = (string) ( $filters['date_type'] ?? 'all' );
        $date_single = (string) ( $filters['date_single'] ?? '' );
        $date_from   = (string) ( $filters['date_from'] ?? '' );
        $date_to     = (string) ( $filters['date_to'] ?? '' );

        // Restrict to real orders only. Without this, wc_get_orders() (under HPOS) also
        // returns shop_order_refund/OrderRefund objects whenever a refund exists in the
        // matched date/status range — those aren't WC_Order instances and fatal-error
        // order_to_sheet_row()'s strict type hint (confirmed live: refunded orders broke
        // every WC->Sheet order export).
        $base_args = array( 'orderby' => 'date', 'order' => 'DESC', 'type' => 'shop_order' );

        $status_filter = SheetSync_Sync_Engine::get_order_status_filter( $conn->connection_type );
        if ( $status_filter !== null ) {
            $base_args['status'] = array( 'wc-' . $status_filter, $status_filter );
        } else {
            $base_args['status'] = array_keys( wc_get_order_statuses() );
        }

        if ( 'single' === $date_type && $date_single !== '' ) {
            $base_args['date_created'] = $date_single . '...' . $date_single;
            $base_args['date_after']   = $date_single . 'T00:00:00';
            $base_args['date_before']  = $date_single . 'T23:59:59';
        } elseif ( 'range' === $date_type && ( $date_from !== '' || $date_to !== '' ) ) {
            $range_start               = $date_from !== '' ? $date_from : '2000-01-01';
            $range_end                 = $date_to !== '' ? $date_to : gmdate( 'Y-m-d' );
            $base_args['date_created'] = $range_start . '...' . $range_end;
            $base_args['date_after']   = $range_start . 'T00:00:00';
            $base_args['date_before']  = $range_end . 'T23:59:59';
        }

        return $base_args;
    }

    /**
     * Count orders matching connection filters (for job estimates).
     */
    public function count_orders_for_connection( object $conn ): int {
        $result = wc_get_orders(
            array_merge(
                $this->build_wc_order_query_args( $conn ),
                array(
                    'limit'    => 1,
                    'paginate' => true,
                    'return'   => 'ids',
                )
            )
        );

        if ( is_array( $result ) && isset( $result['total'] ) ) {
            return (int) $result['total'];
        }

        return 0;
    }

    /**
     * @return array<int, string>
     */
    public function order_to_sheet_row( WC_Order $order ): array {
        $items_summary = implode(
            ', ',
            array_map(
                static fn( $item ) => $item->get_name() . ' ×' . $item->get_quantity(),
                $order->get_items()
            )
        );
        $billing_address = wp_strip_all_tags(
            str_replace( array( '<br/>', '<br />', '<br>' ), ', ', $order->get_formatted_billing_address() )
        );

        // FIX Security: every customer-controlled field here (name, address, items,
        // shipping method, note) is written to a sheet cell with USER_ENTERED — a
        // formula-injection payload set at checkout would otherwise execute when the store
        // owner opens the sheet. See sheetsync_sanitize_spreadsheet_cell().
        return array_map(
            'sheetsync_sanitize_spreadsheet_cell',
            array(
                (string) $order->get_id(),
                $order->get_date_created() ? $order->get_date_created()->date( 'Y-m-d H:i:s' ) : '',
                $order->get_status(),
                trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() ),
                $order->get_billing_email(),
                $order->get_billing_phone(),
                $billing_address,
                $this->format_order_net_total( $order ),
                $order->get_payment_method_title(),
                $items_summary,
                $order->get_shipping_method(),
                $order->get_customer_note(),
            )
        );
    }

    /**
     * Clear tab and write header + filter info rows for a full order export.
     *
     * @param array{date_type?: string, date_single?: string, date_from?: string, date_to?: string} $filters
     */
    public function reset_order_sheet_for_export( object $conn, SheetSync_Sheets_Client $client, array $filters = array() ): void {
        if ( empty( $filters ) ) {
            $filters = $this->get_order_date_filters( $conn );
        }

        $client->ensure_sheet_exists( $conn->spreadsheet_id, $conn->sheet_name );
        $client->clear_sheet( $conn->spreadsheet_id, $conn->sheet_name );

        $header_labels = array(
            'Order ID', 'Date', 'Status', 'Customer Name', 'Email', 'Phone',
            'Billing Address', 'Total', 'Payment Method', 'Items', 'Shipping', 'Note',
        );
        $client->write_styled_headers( $conn->spreadsheet_id, $conn->sheet_name, 1, $header_labels );

        $filter_label = $this->build_filter_label(
            (string) $conn->connection_type,
            (string) ( $filters['date_type'] ?? 'all' ),
            (string) ( $filters['date_single'] ?? '' ),
            (string) ( $filters['date_from'] ?? '' ),
            (string) ( $filters['date_to'] ?? '' )
        );
        $info_row    = array_fill( 0, 12, '' );
        $info_row[0] = $filter_label;
        $client->set_rows( $conn->spreadsheet_id, "{$conn->sheet_name}!A2:L2", array( $info_row ) );

        try {
            $sheet_id = $client->get_sheet_id( $conn->spreadsheet_id, $conn->sheet_name );
            SheetSync_Google_Auth::api_post(
                'https://sheets.googleapis.com/v4/spreadsheets/' . rawurlencode( $conn->spreadsheet_id ) . ':batchUpdate',
                array(
                    'requests' => array(
                        array(
                            'mergeCells' => array(
                                'range'     => array(
                                    'sheetId'          => $sheet_id,
                                    'startRowIndex'    => 1,
                                    'endRowIndex'      => 2,
                                    'startColumnIndex' => 0,
                                    'endColumnIndex'   => 12,
                                ),
                                'mergeType' => 'MERGE_ALL',
                            ),
                        ),
                        array(
                            'repeatCell' => array(
                                'range'  => array(
                                    'sheetId'          => $sheet_id,
                                    'startRowIndex'    => 1,
                                    'endRowIndex'      => 2,
                                    'startColumnIndex' => 0,
                                    'endColumnIndex'   => 12,
                                ),
                                'cell'   => array(
                                    'userEnteredFormat' => array(
                                        'backgroundColor'     => array( 'red' => 0.851, 'green' => 0.918, 'blue' => 0.965 ),
                                        'textFormat'          => array(
                                            'bold'            => true,
                                            'italic'          => true,
                                            'fontSize'        => 10,
                                            'foregroundColor' => array( 'red' => 0.063, 'green' => 0.329, 'blue' => 0.529 ),
                                        ),
                                        'horizontalAlignment' => 'CENTER',
                                        'verticalAlignment'   => 'MIDDLE',
                                        'wrapStrategy'        => 'CLIP',
                                    ),
                                ),
                                'fields' => 'userEnteredFormat(backgroundColor,textFormat,horizontalAlignment,verticalAlignment,wrapStrategy)',
                            ),
                        ),
                    ),
                )
            );
        } catch ( Exception $e ) {
            SheetSync_Logger::error( 'Info row styling failed: ' . $e->getMessage(), $conn->id );
        }
    }

    /**
     * Retry a persisted order push batch (failed_ops drain).
     *
     * @param array<int, array<int, string>> $rows
     */
    public function retry_failed_push_rows( object $conn, int $start_row, array $rows ): bool {
        if ( $start_row < self::ORDER_DATA_START_ROW || empty( $rows ) ) {
            return false;
        }

        try {
            $client       = new SheetSync_Sheets_Client();
            $first_id     = (int) ( $rows[0][0] ?? 0 );
            $existing_row = $client->get_rows(
                $conn->spreadsheet_id,
                "{$conn->sheet_name}!A{$start_row}:A{$start_row}"
            );
            $existing_id  = absint( $existing_row[0][0] ?? 0 );
            if ( $first_id > 0 && $existing_id === $first_id ) {
                $this->persist_order_rows_meta( $conn, $rows, $start_row );
                return true;
            }

            $end_row = $start_row + count( $rows ) - 1;
            $client->set_rows(
                $conn->spreadsheet_id,
                "{$conn->sheet_name}!A{$start_row}:L{$end_row}",
                $rows
            );
            $this->persist_order_rows_meta( $conn, $rows, $start_row );
            return true;
        } catch ( Exception $e ) {
            SheetSync_Logger::error( 'Order push retry failed: ' . $e->getMessage(), (int) $conn->id );
            return false;
        }
    }

    /**
     * Advance order push job cursor after a successful failed-op retry (prevents duplicate rows).
     *
     * @param array<int, array<int, string>> $rows
     */
    public function advance_order_push_job_after_retry( int $job_id, int $sheet_row, array $rows ): void {
        if ( $job_id < 1 || $sheet_row < self::ORDER_DATA_START_ROW || empty( $rows ) ) {
            return;
        }

        if ( ! class_exists( 'SheetSync_Job_Repository', false ) ) {
            return;
        }

        $job_repo = new SheetSync_Job_Repository();
        $job      = $job_repo->get( $job_id );
        if ( ! $job ) {
            return;
        }

        $meta            = $job_repo->get_cursor_meta( $job );
        $meta_sheet_row  = (int) ( $meta['order_sheet_row'] ?? 0 );
        if ( $meta_sheet_row !== $sheet_row ) {
            return;
        }

        $row_count                      = count( $rows );
        $meta['order_sheet_row']        = $sheet_row + $row_count;
        $meta['order_wc_page']          = max( 1, (int) ( $meta['order_wc_page'] ?? 1 ) ) + 1;
        $meta['order_rows_written']     = (int) ( $meta['order_rows_written'] ?? 0 ) + $row_count;
        $job_repo->update_cursor( $job_id, (int) $job->cursor_offset, $meta );
    }

    /**
     * Retry a failed order pull window (read + apply status updates).
     *
     * @return array{processed:int,skipped:int,errors:int,advance:int,timed_out?:bool}
     */
    public function retry_failed_pull_rows( object $conn, int $row_offset, int $batch_size, int $deadline, int $job_id = 0 ): array {
        return $this->pull_batch_at_offset( $conn, $row_offset, $batch_size, $deadline, $job_id );
    }

    /**
     * @param array<int, array<int, string>> $rows
     */
    private function persist_order_rows_meta( object $conn, array $rows, int $start_row ): void {
        foreach ( $rows as $i => $row_data ) {
            $order_id = (int) ( $row_data[0] ?? 0 );
            if ( $order_id <= 0 ) {
                continue;
            }
            $meta_order = wc_get_order( $order_id );
            if ( ! $meta_order ) {
                continue;
            }
            $row_num = $start_row + $i;
            $meta_order->update_meta_data( '_sheetsync_row_num_' . $conn->id, $row_num );
            $meta_order->update_meta_data( '_sheetsync_row_num', $row_num );
            $meta_order->update_meta_data( '_sheetsync_conn_id', $conn->id );
            $meta_order->update_meta_data(
                $this->order_push_hash_meta_key( (int) $conn->id ),
                $this->order_push_fingerprint( $meta_order )
            );
            $meta_order->save_meta_data();
        }
    }

    /**
     * Finish order sheet export styling after all rows are written.
     */
    public function finalize_order_sheet_export( object $conn, int $processed_rows ): void {
        $this->update_total_row( $conn, self::ORDER_DATA_START_ROW );
        try {
            $client = new SheetSync_Sheets_Client();
            $this->ensure_sheet_user_experience( $conn, $client );
            if ( $processed_rows > 0 ) {
                $client->apply_row_colors(
                    $conn->spreadsheet_id,
                    $conn->sheet_name,
                    self::ORDER_DATA_START_ROW,
                    $processed_rows,
                    12
                );
            }
        } catch ( Exception $e ) {
            // Non-fatal.
        }
    }

    /**
     * Background job batch: push orders to sheet without loading the full catalog into memory.
     *
     * @return array{done: bool, processed: int, skipped: int, errors: int}
     */
    public function process_push_batch( object $job, object $conn, int $batch_size, int $deadline ): array {
        $job_repo = new SheetSync_Job_Repository();
        $meta     = $job_repo->get_cursor_meta( $job );
        $client   = new SheetSync_Sheets_Client();

        $wc_page     = max( 1, (int) ( $meta['order_wc_page'] ?? 1 ) );
        $sheet_row   = max( self::ORDER_DATA_START_ROW, (int) ( $meta['order_sheet_row'] ?? self::ORDER_DATA_START_ROW ) );
        $initialized = ! empty( $meta['order_sheet_initialized'] );
        $per_page    = max( 10, min( 100, $batch_size ) );
        $processed   = 0;
        $errors      = 0;
        $done        = false;

        if ( ! $initialized ) {
            try {
                $this->reset_order_sheet_for_export( $conn, $client );
                $meta['order_sheet_initialized'] = true;
                $meta['order_sheet_row']         = self::ORDER_DATA_START_ROW;
                $meta['order_wc_page']           = 1;
                $sheet_row                       = self::ORDER_DATA_START_ROW;
                $wc_page                         = 1;
                $job_repo->update_cursor( (int) $job->id, (int) $job->cursor_offset, $meta );
            } catch ( Exception $e ) {
                SheetSync_Logger::error( 'Order sheet reset failed: ' . $e->getMessage(), $conn->id );
                return array(
                    'done'      => false,
                    'processed' => 0,
                    'skipped'   => 0,
                    'errors'    => 1,
                );
            }
        }

        $base_args = $this->build_wc_order_query_args( $conn );

        while ( time() < $deadline ) {
            $orders = wc_get_orders(
                array_merge(
                    $base_args,
                    array(
                        'limit' => $per_page,
                        'page'  => $wc_page,
                    )
                )
            );

            if ( empty( $orders ) ) {
                $done = true;
                break;
            }

            $rows = array();
            foreach ( $orders as $order ) {
                try {
                    $rows[] = $this->order_to_sheet_row( $order );
                } catch ( \Throwable $e ) {
                    // \Throwable, not just Exception — catches a TypeError from a
                    // non-WC_Order object (e.g. a refund) reaching this call.
                    ++$errors;
                    SheetSync_Logger::error( "Order #{$order->get_id()} row build failed: " . $e->getMessage(), $conn->id );
                }
            }

            if ( ! empty( $rows ) ) {
                $end_row = $sheet_row + count( $rows ) - 1;
                try {
                    $client->set_rows(
                        $conn->spreadsheet_id,
                        "{$conn->sheet_name}!A{$sheet_row}:L{$end_row}",
                        $rows
                    );
                    $this->persist_order_rows_meta( $conn, $rows, $sheet_row );
                    $processed += count( $rows );
                    $sheet_row  = $end_row + 1;
                } catch ( Exception $e ) {
                    $errors += count( $rows );
                    SheetSync_Logger::error( 'Order batch write failed: ' . $e->getMessage(), $conn->id );
                    if ( function_exists( 'sheetsync_enqueue_failed_order_push' ) ) {
                        sheetsync_enqueue_failed_order_push(
                            (int) $conn->id,
                            (int) $job->id,
                            $sheet_row,
                            $rows,
                            $e->getMessage()
                        );
                    }
                    $meta['order_wc_page']       = $wc_page;
                    $meta['order_sheet_row']     = $sheet_row;
                    $meta['order_rows_written']  = (int) ( $meta['order_rows_written'] ?? 0 ) + $processed;
                    $job_repo->update_cursor( (int) $job->id, (int) $job->cursor_offset, $meta );
                    return array(
                        'done'      => false,
                        'processed' => $processed,
                        'skipped'   => 0,
                        'errors'    => $errors,
                    );
                }
            }

            if ( count( $orders ) < $per_page ) {
                $done = true;
                break;
            }

            ++$wc_page;
        }

        $meta['order_wc_page']     = $wc_page;
        $meta['order_sheet_row']   = $sheet_row;
        $meta['order_rows_written'] = (int) ( $meta['order_rows_written'] ?? 0 ) + $processed;
        $job_repo->update_cursor( (int) $job->id, (int) $job->cursor_offset, $meta );

        if ( $done ) {
            $total_written = (int) ( $meta['order_rows_written'] ?? $processed );
            $this->finalize_order_sheet_export( $conn, $total_written );
        }

        return array(
            'done'      => $done,
            'processed' => $processed,
            'skipped'   => 0,
            'errors'    => $errors,
        );
    }

    /**
     * WooCommerce → Sheet: Push all orders to Sheet (Manual Sync).
     * Filters by connection type (e.g. orders_processing → only processing orders).
     */
    public function sync_orders_to_sheet( object $conn ): array {
        $filters     = $this->get_order_date_filters( $conn );
        $cursor_key  = 'sheetsync_order_push_cursor_' . (int) $conn->id;
        $cursor      = get_transient( $cursor_key );
        $client      = new SheetSync_Sheets_Client();
        $per_page    = (int) apply_filters( 'sheetsync_order_push_batch_size', 100 );
        $per_page    = max( 10, min( 100, $per_page ) );
        $deadline    = time() + (int) apply_filters( 'sheetsync_order_push_deadline_seconds', 240 );
        $timed_out   = false;

        if ( ! is_array( $cursor ) ) {
            $cursor = array(
                'wc_page'     => 1,
                'sheet_row'   => self::ORDER_DATA_START_ROW,
                'initialized' => false,
                'processed'   => 0,
                'errors'      => 0,
            );
        }

        try {
            $client->ensure_sheet_exists( $conn->spreadsheet_id, $conn->sheet_name );
        } catch ( Exception $e ) {
            SheetSync_Logger::error( 'ensure_sheet_exists failed: ' . $e->getMessage(), $conn->id );
            return array(
                'processed'       => 0,
                'skipped'         => 0,
                'errors'          => 1,
                'connection_type' => $conn->connection_type,
                'date_type'       => $filters['date_type'],
                'date_single'     => $filters['date_single'],
                'date_from'       => $filters['date_from'],
                'date_to'         => $filters['date_to'],
            );
        }

        if ( empty( $cursor['initialized'] ) ) {
            try {
                $this->reset_order_sheet_for_export( $conn, $client, $filters );
                $cursor['initialized'] = true;
            } catch ( Exception $e ) {
                SheetSync_Logger::error( 'Order sheet reset failed: ' . $e->getMessage(), $conn->id );
                return array(
                    'processed'       => 0,
                    'skipped'         => 0,
                    'errors'          => 1,
                    'connection_type' => $conn->connection_type,
                    'date_type'       => $filters['date_type'],
                    'date_single'     => $filters['date_single'],
                    'date_from'       => $filters['date_from'],
                    'date_to'         => $filters['date_to'],
                );
            }
        }

        $base_args = $this->build_wc_order_query_args( $conn, $filters );
        $done      = false;

        while ( time() < $deadline ) {
            $orders = wc_get_orders(
                array_merge(
                    $base_args,
                    array(
                        'limit' => $per_page,
                        'page'  => (int) $cursor['wc_page'],
                    )
                )
            );

            if ( empty( $orders ) ) {
                $done = true;
                break;
            }

            $rows = array();
            foreach ( $orders as $order ) {
                try {
                    $rows[] = $this->order_to_sheet_row( $order );
                } catch ( \Throwable $e ) {
                    // \Throwable (not just Exception) so a TypeError — e.g. from a
                    // shop_order_refund object slipping through — is caught and logged
                    // per-row instead of fatal-erroring the entire export batch.
                    ++$cursor['errors'];
                    SheetSync_Logger::error( "Order #{$order->get_id()} row build failed: " . $e->getMessage(), $conn->id );
                }
            }

            if ( ! empty( $rows ) ) {
                $start_row = (int) $cursor['sheet_row'];
                $end_row   = $start_row + count( $rows ) - 1;
                try {
                    $client->set_rows(
                        $conn->spreadsheet_id,
                        "{$conn->sheet_name}!A{$start_row}:L{$end_row}",
                        $rows
                    );
                    $this->persist_order_rows_meta( $conn, $rows, $start_row );
                    $cursor['processed'] += count( $rows );
                    $cursor['sheet_row']  = $end_row + 1;
                } catch ( Exception $e ) {
                    $cursor['errors'] += count( $rows );
                    SheetSync_Logger::error( 'Order batch write failed: ' . $e->getMessage(), $conn->id );
                    if ( function_exists( 'sheetsync_enqueue_failed_order_push' ) ) {
                        sheetsync_enqueue_failed_order_push(
                            (int) $conn->id,
                            0,
                            $start_row,
                            $rows,
                            $e->getMessage()
                        );
                    }
                    $done = false;
                    set_transient( $cursor_key, $cursor, HOUR_IN_SECONDS );
                    break;
                }
            }

            if ( count( $orders ) < $per_page ) {
                $done = true;
                break;
            }

            ++$cursor['wc_page'];
        }

        if ( ! $done ) {
            $timed_out = true;
            set_transient( $cursor_key, $cursor, HOUR_IN_SECONDS );
        } else {
            delete_transient( $cursor_key );
            $this->finalize_order_sheet_export( $conn, (int) $cursor['processed'] );
        }

        return array(
            'processed'       => (int) $cursor['processed'],
            'skipped'         => 0,
            'errors'          => (int) $cursor['errors'],
            'partial'         => $timed_out,
            'timed_out'       => $timed_out,
            'connection_type' => $conn->connection_type,
            'date_type'       => $filters['date_type'],
            'date_single'     => $filters['date_single'],
            'date_from'       => $filters['date_from'],
            'date_to'         => $filters['date_to'],
        );
    }

    /**
     * Background job batch: pull order status edits from a windowed sheet range.
     *
     * Uses job cursor_offset as a 0-based offset from ORDER_DATA_START_ROW.
     *
     * @return array{done: bool, processed: int, skipped: int, errors: int, advance?: int, timed_out?: bool, partial?: bool}
     */
    public function process_pull_batch( object $job, object $conn, int $batch_size, int $deadline ): array {
        $job_repo = new SheetSync_Job_Repository();
        $fresh    = $job_repo->get( (int) $job->id );
        if ( $fresh ) {
            $job = $fresh;
        }
        $offset = max( 0, (int) $job->cursor_offset );

        try {
            $result = $this->pull_batch_at_offset( $conn, $offset, $batch_size, $deadline, (int) $job->id );
        } catch ( SheetSync_Rate_Limit_Exception $e ) {
            throw $e;
        }

        if ( array_key_exists( 'advance', $result ) && (int) $result['advance'] > 0 ) {
            $job_repo->advance_cursor_offset( (int) $job->id, $offset + (int) $result['advance'] );
        }

        return $result;
    }

    /**
     * Pull order statuses from sheet → WooCommerce using windowed reads.
     *
     * Sheet layout for orders:
     *   Row 1 = Headers (Order ID, Date, Status, ...)
     *   Row 2 = Filter info row (merged, non-data)
     *   Row 3+ = Actual order data
     *
     * @param bool $reset_cursor When true, start from row 3; when false, resume saved offset (poller).
     * @return array{processed:int,skipped:int,errors:int,done?:bool,partial?:bool,timed_out?:bool}
     */
    public function sync_order_statuses_from_sheet( object $conn, bool $reset_cursor = true ): array {
        $connection_id = (int) $conn->id;
        $cursor_key    = $this->order_pull_cursor_transient_key( $connection_id );

        if ( $reset_cursor ) {
            delete_transient( $cursor_key );
        }

        $offset = 0;
        if ( ! $reset_cursor ) {
            $high_water = $this->get_order_pull_high_water_row( $connection_id );
            $tail_rows  = max( 50, (int) apply_filters( 'sheetsync_order_pull_incremental_tail_rows', 250 ) );
            if ( $high_water >= self::ORDER_DATA_START_ROW ) {
                $start_row = max( self::ORDER_DATA_START_ROW, $high_water - $tail_rows + 1 );
                $offset    = $start_row - self::ORDER_DATA_START_ROW;
            } else {
                $offset = max( 0, (int) get_transient( $cursor_key ) );
            }
        }
        $batch_size       = self::order_pull_batch_size();
        $deadline_seconds = max( 12, min( 120, (int) apply_filters( 'sheetsync_order_pull_deadline_seconds', 25 ) ) );
        $deadline         = time() + $deadline_seconds;

        $totals = array(
            'processed' => 0,
            'skipped'   => 0,
            'errors'    => 0,
            'done'      => true,
            'partial'   => false,
            'timed_out' => false,
        );

        while ( time() < $deadline ) {
            if ( ( $deadline - time() ) < 2 ) {
                break;
            }

            try {
                $result = $this->pull_batch_at_offset( $conn, $offset, $batch_size, $deadline );
            } catch ( SheetSync_Rate_Limit_Exception $e ) {
                $totals['done']    = false;
                $totals['partial'] = true;
                if ( $offset > 0 ) {
                    set_transient( $cursor_key, $offset, HOUR_IN_SECONDS );
                }
                SheetSync_Logger::log(
                    $connection_id,
                    'order_status',
                    'partial',
                    $totals['processed'],
                    $totals['skipped'],
                    $e->getMessage(),
                    $totals['errors']
                );
                break;
            }

            $totals['processed'] += (int) ( $result['processed'] ?? 0 );
            $totals['skipped']   += (int) ( $result['skipped'] ?? 0 );
            $totals['errors']    += (int) ( $result['errors'] ?? 0 );
            $offset              += (int) ( $result['advance'] ?? 0 );

            if ( ! empty( $result['done'] ) ) {
                delete_transient( $cursor_key );
                try {
                    $client    = new SheetSync_Sheets_Client();
                    $last_row  = $this->find_last_order_data_row( $conn, $client );
                    if ( $last_row >= self::ORDER_DATA_START_ROW ) {
                        $this->set_order_pull_high_water_row( $connection_id, $last_row );
                    }
                } catch ( Exception $e ) {
                    unset( $e );
                }
                break;
            }

            $totals['done']    = false;
            $totals['partial'] = true;

            if ( (int) ( $result['advance'] ?? 0 ) === 0 && (int) ( $result['errors'] ?? 0 ) > 0 ) {
                if ( $offset > 0 ) {
                    set_transient( $cursor_key, $offset, HOUR_IN_SECONDS );
                }
                break;
            }

            if ( ! empty( $result['timed_out'] ) ) {
                $totals['timed_out'] = true;
                set_transient( $cursor_key, $offset, HOUR_IN_SECONDS );
                break;
            }

            set_transient( $cursor_key, $offset, HOUR_IN_SECONDS );
        }

        if ( ! $totals['done'] && $offset > 0 ) {
            set_transient( $cursor_key, $offset, HOUR_IN_SECONDS );
            $totals['partial'] = true;
        }

        return array(
            'processed' => $totals['processed'],
            'skipped'   => $totals['skipped'],
            'errors'    => $totals['errors'],
            'done'      => $totals['done'],
            'partial'   => $totals['partial'],
            'timed_out' => $totals['timed_out'],
        );
    }

    /**
     * Read and apply one window of order rows from the sheet.
     *
     * @return array{done: bool, processed: int, skipped: int, errors: int, advance: int, timed_out?: bool, partial?: bool}
     */
    private function pull_batch_at_offset( object $conn, int $row_offset, int $batch_size, int $deadline, int $job_id = 0 ): array {
        $client = new SheetSync_Sheets_Client();

        try {
            $client->ensure_sheet_exists( $conn->spreadsheet_id, $conn->sheet_name );
        } catch ( Exception $e ) {
            SheetSync_Logger::error( 'ensure_sheet_exists failed: ' . $e->getMessage(), (int) $conn->id );
            return array(
                'done'      => false,
                'processed' => 0,
                'skipped'   => 0,
                'errors'    => 1,
                'advance'   => 0,
                'partial'   => true,
            );
        }

        $grid_rows = $this->get_order_sheet_grid_rows( $client, $conn, true );
        $start_row = self::ORDER_DATA_START_ROW + max( 0, $row_offset );
        $end_row   = $start_row + max( 1, $batch_size ) - 1;
        $range     = "{$conn->sheet_name}!A{$start_row}:" . self::ORDER_PULL_LAST_COL . "{$end_row}";

        $limiter       = class_exists( 'SheetSync_Rate_Limiter', false ) ? new SheetSync_Rate_Limiter( null, null, (int) $conn->id ) : null;
        $rows          = null;
        $read_error    = null;
        $read_attempts = max( 1, min( 5, (int) apply_filters( 'sheetsync_sheet_read_attempts', 3 ) ) );

        for ( $read_try = 0; $read_try < $read_attempts; ++$read_try ) {
            try {
                if ( $limiter ) {
                    $limiter->acquire_read();
                }
                $rows       = $client->get_rows( $conn->spreadsheet_id, $range );
                $read_error = null;
                break;
            } catch ( SheetSync_Rate_Limit_Exception $e ) {
                throw $e;
            } catch ( Exception $e ) {
                $read_error = $e;
                if ( $read_try < $read_attempts - 1 ) {
                    $allow_sleep = ( defined( 'SHEETSYNC_BG_SYNC' ) && SHEETSYNC_BG_SYNC )
                        || ( function_exists( 'wp_doing_cron' ) && wp_doing_cron() );
                    if ( $allow_sleep ) {
                        sleep( min( 8, 2 * ( $read_try + 1 ) ) );
                    }
                }
            }
        }

        if ( null === $rows ) {
            $detail = $read_error instanceof Exception ? $read_error->getMessage() : __( 'Could not read Google Sheet.', 'sheetsync-for-woocommerce' );
            SheetSync_Logger::error(
                sprintf(
                    'Order sheet pull failed (rows %1$d–%2$d): %3$s',
                    $start_row,
                    $end_row,
                    $detail
                ),
                (int) $conn->id
            );

            if ( function_exists( 'sheetsync_enqueue_failed_order_pull_read' ) ) {
                sheetsync_enqueue_failed_order_pull_read(
                    (int) $conn->id,
                    $job_id,
                    $row_offset,
                    $start_row,
                    $end_row,
                    $detail
                );
            }

            return array(
                'done'      => false,
                'processed' => 0,
                'skipped'   => 0,
                'errors'    => 1,
                'advance'   => 0,
                'partial'   => true,
            );
        }

        if ( function_exists( 'sheetsync_resolve_failed_order_pull_read' ) ) {
            sheetsync_resolve_failed_order_pull_read( (int) $conn->id, $row_offset );
        }

        if ( empty( $rows ) ) {
            if ( $this->order_pull_window_past_sheet_end( $start_row, $batch_size, $grid_rows ) ) {
                $fresh_grid = $this->get_order_sheet_grid_rows( $client, $conn, true );
                if ( $fresh_grid > $grid_rows
                    && ! $this->order_pull_window_past_sheet_end( $start_row, $batch_size, $fresh_grid ) ) {
                    return array(
                        'done'      => false,
                        'processed' => 0,
                        'skipped'   => 0,
                        'errors'    => 0,
                        'advance'   => $batch_size,
                        'partial'   => true,
                    );
                }

                $last_data_row = $this->find_last_order_data_row( $conn, $client );
                if ( $last_data_row >= $start_row ) {
                    return array(
                        'done'      => false,
                        'processed' => 0,
                        'skipped'   => 0,
                        'errors'    => 0,
                        'advance'   => $batch_size,
                        'partial'   => true,
                    );
                }

                return array(
                    'done'      => true,
                    'processed' => 0,
                    'skipped'   => 0,
                    'errors'    => 0,
                    'advance'   => 0,
                );
            }

            return array(
                'done'      => false,
                'processed' => 0,
                'skipped'   => 0,
                'errors'    => 0,
                'advance'   => $batch_size,
                'partial'   => true,
            );
        }

        $processed           = 0;
        $skipped             = 0;
        $errors              = 0;
        $timed_out           = false;
        $last_processed_row  = $start_row - 1;

        foreach ( $rows as $i => $row ) {
            if ( time() >= $deadline ) {
                $timed_out = true;
                break;
            }

            $physical_row = $start_row + (int) $i;
            $outcome      = $this->apply_order_status_row( $conn, $row );

            if ( 'processed' === $outcome ) {
                ++$processed;
            } elseif ( 'error' === $outcome ) {
                ++$errors;
            } else {
                ++$skipped;
            }

            $last_processed_row = $physical_row;
        }

        if ( $timed_out ) {
            $advance = max( 0, $last_processed_row - $start_row + 1 );

            return array(
                'done'      => false,
                'processed' => $processed,
                'skipped'   => $skipped,
                'errors'    => $errors,
                'advance'   => $advance,
                'timed_out' => true,
                'partial'   => true,
            );
        }

        $window_done = $this->order_pull_window_past_sheet_end( $start_row, $batch_size, $grid_rows );
        if ( $window_done ) {
            $fresh_grid = $this->get_order_sheet_grid_rows( $client, $conn, true );
            if ( $fresh_grid > $grid_rows
                && ! $this->order_pull_window_past_sheet_end( $start_row, $batch_size, $fresh_grid ) ) {
                $window_done = false;
            } else {
                $last_data_row = $this->find_last_order_data_row( $conn, $client );
                if ( $last_data_row >= $start_row ) {
                    $window_done = false;
                }
            }
        }
        $advance = $batch_size;

        return array(
            'done'      => $window_done,
            'processed' => $processed,
            'skipped'   => $skipped,
            'errors'    => $errors,
            'advance'   => $advance,
            'partial'   => ! $window_done,
        );
    }

    /**
     * Apply one sheet row to WooCommerce order status (column A = ID, column C = status).
     *
     * @param array<int, mixed> $row
     * @return 'processed'|'skipped'|'error'
     */
    private function apply_order_status_row( object $conn, array $row ): string {
        $allowed_statuses = self::allowed_status_slugs();
        $order_id         = absint( $row[0] ?? 0 );
        $status           = $this->normalize_status( (string) ( $row[2] ?? '' ) );

        if ( ! $order_id || empty( $status ) ) {
            return 'skipped';
        }

        if ( strtoupper( (string) ( $row[0] ?? '' ) ) === 'TOTAL' ) {
            return 'skipped';
        }

        if ( ! in_array( $status, $allowed_statuses, true ) ) {
            return 'skipped';
        }

        $order = wc_get_order( $order_id );
        if ( ! $order ) {
            return 'skipped';
        }

        $fingerprint = $this->order_sheet_pull_fingerprint( $order, $status );
        $stored_fp   = (string) $order->get_meta( $this->order_sheet_pull_fp_meta_key( (int) $conn->id ), true );
        if ( $stored_fp === $fingerprint && $order->get_status() === $status ) {
            return 'skipped';
        }

        if ( $order->get_status() === $status ) {
            try {
                $this->sync_order_rows_for_status( $order_id, $status, (int) $conn->id );
                $this->persist_order_sheet_pull_fingerprint( $order, $conn, $status );
                return 'processed';
            } catch ( Exception $e ) {
                SheetSync_Logger::error( "Order #{$order_id} reconcile failed: " . $e->getMessage(), (int) $conn->id );
                return 'error';
            }
        }

        try {
            set_transient( 'sheetsync_status_changing_' . $order_id, 'sheet', 30 );

            $order->update_status( $status, 'Updated by SheetSync.', true );
            $this->sync_order_rows_for_status( $order_id, $status, (int) $conn->id );
            $this->persist_order_sheet_pull_fingerprint( $order, $conn, $status );
            delete_transient( 'sheetsync_status_changing_' . $order_id );

            SheetSync_Logger::log(
                (int) $conn->id,
                'order_status',
                'success',
                1,
                0,
                "Order #{$order_id} status → {$status}"
            );
            return 'processed';
        } catch ( Exception $e ) {
            delete_transient( 'sheetsync_status_changing_' . $order_id );
            SheetSync_Logger::error( "Order #{$order_id} update failed: " . $e->getMessage(), (int) $conn->id );
            return 'error';
        }
    }

    /**
     * After a row is deleted from the sheet, all orders that were below
     * the deleted row have shifted up by 1. Re-read the sheet and
     * update _sheetsync_row_num_{conn_id} for each affected order.
     *
     * @param object                    $conn       Connection object.
     * @param SheetSync_Sheets_Client   $client     Sheets client.
     * @param int                       $deleted_row 1-based row number that was just deleted.
     */
    private function rebuild_row_meta( object $conn, SheetSync_Sheets_Client $client, int $deleted_row ): void {
        unset( $client );
        $this->shift_order_row_meta_after_delete( (int) $conn->id, $deleted_row );
    }

    /**
     * After a sheet row delete, orders below the gap shift up by one — adjust stored row meta.
     */
    private function shift_order_row_meta_after_delete( int $connection_id, int $deleted_row ): void {
        if ( $connection_id < 1 || $deleted_row < 1 || ! function_exists( 'wc_get_orders' ) ) {
            return;
        }

        $page     = 1;
        $per_page = max( 25, min( 200, (int) apply_filters( 'sheetsync_order_row_meta_shift_batch', 100 ) ) );

        do {
            $orders = wc_get_orders(
                array(
                    'limit'      => $per_page,
                    'page'       => $page,
                    'paginate'   => false,
                    'return'     => 'objects',
                    'meta_query' => array(
                        array(
                            'key'     => '_sheetsync_row_num_' . $connection_id,
                            'value'   => $deleted_row,
                            'compare' => '>',
                            'type'    => 'NUMERIC',
                        ),
                    ),
                )
            );

            if ( empty( $orders ) ) {
                break;
            }

            foreach ( $orders as $order ) {
                if ( ! $order instanceof WC_Order ) {
                    continue;
                }

                $row_num = (int) $order->get_meta( '_sheetsync_row_num_' . $connection_id, true );
                if ( $row_num <= $deleted_row ) {
                    continue;
                }

                $new_row = $row_num - 1;
                $order->update_meta_data( '_sheetsync_row_num_' . $connection_id, $new_row );
                if ( (int) $order->get_meta( '_sheetsync_conn_id', true ) === $connection_id ) {
                    $order->update_meta_data( '_sheetsync_row_num', $new_row );
                }
                $order->save_meta_data();
            }

            if ( count( $orders ) < $per_page ) {
                break;
            }

            ++$page;
        } while ( true );
    }

    /**
     * Build a human-readable label for the info row in the sheet.
     * Shows exactly what connection type + date filter is active.
     * e.g. "⚙️ Processing Orders — 📅 Date: 2026-03-11 | Last synced: 11 Mar 2026, 15:30"
     */
    private function build_filter_label(
        string $connection_type,
        string $date_type,
        string $date_single,
        string $date_from,
        string $date_to
    ): string {
        $type_labels = array(
            'orders'            => '📋 All Orders',
            'orders_pending'    => '⏳ Pending Payment Orders',
            'orders_processing' => '⚙️ Processing Orders',
            'orders_on-hold'    => '🔔 On Hold Orders',
            'orders_completed'  => '✅ Completed Orders',
            'orders_cancelled'  => '❌ Cancelled Orders',
            'orders_refunded'   => '↩️ Refunded Orders',
            'orders_failed'     => '🚫 Failed Orders',
            'orders_draft'      => '📝 Draft Orders',
        );

        $type_label = $type_labels[ $connection_type ] ?? ucwords( str_replace( '_', ' ', $connection_type ) );

        if ( $date_type === 'single' && $date_single ) {
            $date_label = ' — 📅 Date: ' . $date_single;
        } elseif ( $date_type === 'range' ) {
            $from       = $date_from ?: '(start)';
            $to         = $date_to   ?: '(today)';
            $date_label = ' — 📅 Date Range: ' . $from . ' → ' . $to;
        } else {
            $date_label = ' — All Dates';
        }

        return $type_label . $date_label . ' | Last synced: ' . current_time( 'd M Y, H:i' );
    }

    private function ensure_headers( object $conn, SheetSync_Sheets_Client $client ): void {
        $existing   = $client->get_rows( $conn->spreadsheet_id, "{$conn->sheet_name}!1:2" );
        $first_cell = $existing[0][0] ?? '';

        // Header already in place — nothing to do.
        if ( $first_cell === 'Order ID' ) return;

        // Sheet has unexpected content — warn and bail.
        if ( ! empty( $first_cell ) ) {
            SheetSync_Logger::log(
                $conn->id, 'order', 'error', 0, 0,
                'Sheet tab "' . $conn->sheet_name . '" has unexpected data in row 1. Use a dedicated tab for order sync.'
            );
            throw new Exception( 'Wrong sheet tab — row 1 already contains data. Please use a dedicated Sheet tab for order sync.' );
        }

        $header_labels = array(
            'Order ID', 'Date', 'Status', 'Customer Name', 'Email', 'Phone',
            'Billing Address', 'Total', 'Payment Method', 'Items', 'Shipping', 'Note',
        );

        // Use styled headers (dark green bg, bold white text, frozen row)
        $client->write_styled_headers(
            $conn->spreadsheet_id,
            $conn->sheet_name,
            1,
            $header_labels
        );

        $this->refresh_sheet_info_row( $conn, $client );
    }

    /**
     * Row 2: connection filter summary + short how-to for column C.
     */
    private function refresh_sheet_info_row( object $conn, SheetSync_Sheets_Client $client ): void {
        $date_type   = (string) ( $conn->order_date_type ?? 'all' );
        $date_single = (string) ( $conn->order_date_single ?? '' );
        $date_from   = (string) ( $conn->order_date_from ?? '' );
        $date_to     = (string) ( $conn->order_date_to ?? '' );

        $filter_label = $this->build_filter_label(
            (string) ( $conn->connection_type ?? 'orders' ),
            $date_type,
            $date_single,
            $date_from,
            $date_to
        );
        $hint = __( 'Edit column C (Status) — choose completed from the dropdown to update WooCommerce.', 'sheetsync-for-woocommerce' );

        $info_row    = array_fill( 0, 12, '' );
        $info_row[0] = $filter_label . ' | ' . $hint;
        $client->set_rows( $conn->spreadsheet_id, "{$conn->sheet_name}!A2:L2", array( $info_row ) );
    }
}
