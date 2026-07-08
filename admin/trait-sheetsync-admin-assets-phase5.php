<?php
/**
 * Phase 5.10–5.17 — slim admin asset bundles (shared trait).
 *
 * @package SheetSync_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

trait SheetSync_Admin_Assets_Phase5 {

    /**
     * Shared command palette script for palette-capable slim bundles.
     */
    private function enqueue_slim_admin_core_script(): void {
        wp_enqueue_script(
            'sheetsync-admin-core',
            SHEETSYNC_PRO_URL . 'admin/js/admin-core.js',
            array( 'jquery' ),
            filemtime( SHEETSYNC_PRO_DIR . 'admin/js/admin-core.js' ),
            true
        );
    }

    /**
     * Chart.js bundled locally with Subresource Integrity (Phase 5.4).
     */
    private function enqueue_chartjs(): void {
        $relative = 'admin/vendor/chart.js/chart.umd.min.js';
        $path     = SHEETSYNC_PRO_DIR . $relative;
        $url      = SHEETSYNC_PRO_URL . $relative;
        $version  = file_exists( $path ) ? (string) filemtime( $path ) : '4.4.1';

        wp_enqueue_script(
            'chartjs',
            $url,
            array(),
            $version,
            true
        );

        if ( file_exists( $path ) ) {
            $hash = hash_file( 'sha384', $path );
            if ( is_string( $hash ) && $hash !== '' ) {
                wp_script_add_data( 'chartjs', 'integrity', 'sha384-' . $hash );
                wp_script_add_data( 'chartjs', 'crossorigin', 'anonymous' );
            }
        }
    }

    /**
     * @return list<string>
     */
    private function get_slim_primary_script_deps(): array {
        return array( 'jquery', 'sheetsync-admin-core' );
    }

    /**
     * Full sheetsync localize payload (connection edit + legacy admin-script).
     *
     * @return array<string, mixed>
     */
    private function get_admin_script_localize_data( int $watch_connection_id ): array {
        $export_confirm_context = null;
        if ( $watch_connection_id > 0 && function_exists( 'sheetsync_get_export_confirm_context' ) ) {
            $export_confirm_context = sheetsync_get_export_confirm_context( $watch_connection_id );
        }

        $scheduler_degraded = false;
        if ( function_exists( 'sheetsync_get_action_scheduler_health' ) ) {
            $scheduler_degraded = ! ( sheetsync_get_action_scheduler_health()['ok'] ?? true );
        }

        return array(
            'ajax_url'    => admin_url( 'admin-ajax.php' ),
            'rest_url'    => esc_url_raw( rest_url( 'sheetsync/v1/' ) ),
            'rest_nonce'  => wp_create_nonce( 'wp_rest' ),
            'nonce'       => wp_create_nonce( 'sheetsync_nonce' ),
            'sync_poll_ms'  => class_exists( 'SheetSync_Host_Profile', false ) ? SheetSync_Host_Profile::admin_poll_interval_ms() : 2500,
            'sync_drain_ms' => class_exists( 'SheetSync_Host_Profile', false ) ? SheetSync_Host_Profile::admin_drain_interval_ms() : 3000,
            'sync_poll_ms_slow'  => (int) apply_filters( 'sheetsync_server_friendly_poll_ms', 4500 ),
            'sync_drain_ms_slow' => (int) apply_filters( 'sheetsync_server_friendly_drain_ms', 5500 ),
            'server_friendly'    => class_exists( 'SheetSync_Host_Profile', false ) && SheetSync_Host_Profile::is_server_friendly(),
            'is_pro'              => sheetsync_is_pro(),
            'upgrade_url'         => function_exists( 'sheetsync_upgrade_url' ) ? sheetsync_upgrade_url() : '#',
            'watch_connection_id' => $watch_connection_id,
            'logs_url'            => admin_url( 'admin.php?page=sheetsync-logs' ),
            'conflicts_url'       => admin_url( 'admin.php?page=sheetsync-conflicts' ),
            'automation_hub_url'  => admin_url( 'admin.php?page=sheetsync-automation' ),
            'scheduler_degraded'  => $scheduler_degraded,
            'export_confirm'      => $export_confirm_context,
            'sync_tab_ab_variant' => ( $watch_connection_id > 0 && function_exists( 'sheetsync_assign_sync_tab_ab_variant' ) )
                ? sheetsync_assign_sync_tab_ab_variant()
                : 'a',
            'nps'                 => function_exists( 'sheetsync_get_nps_eligibility' )
                ? sheetsync_get_nps_eligibility()
                : array( 'show' => false ),
            'i18n'                => array(
                'syncing'               => __( 'Syncing…', 'sheetsync-for-woocommerce' ),
                'sync_queued'           => __( 'Starting sync… keep this tab open.', 'sheetsync-for-woocommerce' ),
                'sync_in_progress'      => __( 'Sync in progress: %1$d / %2$d rows', 'sheetsync-for-woocommerce' ),
                'sync_export_progress'  => __( 'Export in progress: %1$d / %2$d rows', 'sheetsync-for-woocommerce' ),
                'sync_pull_progress'    => __( 'Reading sheet: %1$d / %2$d rows (%3$d updated)', 'sheetsync-for-woocommerce' ),
                'sync_pull_scanned'     => __( 'Scanned %1$d / %2$d rows · %3$d updated', 'sheetsync-for-woocommerce' ),
                'sync_unchanged_rows'   => __( '%d unchanged', 'sheetsync-for-woocommerce' ),
                'sync_smart_diff_hint'  => __( 'Only changed rows are written. The first sync always links all rows when needed.', 'sheetsync-for-woocommerce' ),
                'first_sync_label'      => __( 'First sync (full link)', 'sheetsync-for-woocommerce' ),
                'progress_full_relink'  => __( 'Full re-link', 'sheetsync-for-woocommerce' ),
                'progress_changes_only' => __( 'Changes only', 'sheetsync-for-woocommerce' ),
                'requires_tab_open_hint' => __( 'Background tasks are slow — keep this tab open until sync finishes, or set up Background Cron in Settings.', 'sheetsync-for-woocommerce' ),
                'sync_background_hint'  => __( 'Sync continues in the background. You can close this tab — optional Background Cron in Settings speeds up large catalogs.', 'sheetsync-for-woocommerce' ),
                'sync_pull_rows'        => __( 'Importing from sheet', 'sheetsync-for-woocommerce' ),
                'sync_partial_done'     => __( 'Export mostly complete — a few rows may need another sync. See Sync Logs.', 'sheetsync-for-woocommerce' ),
                'sync_draining_tab'     => __( 'Processing batch in this tab…', 'sheetsync-for-woocommerce' ),
                'scheduler_stalled'     => __( 'Background queue stalled — this tab will keep retrying. You can also open WooCommerce → Status → Scheduled Actions, filter Group “sheetsync”, and click Run.', 'sheetsync-for-woocommerce' ),
                'sync_complete'         => __( 'Sync Complete!', 'sheetsync-for-woocommerce' ),
                'sync_error'            => __( 'Sync failed. Check logs.', 'sheetsync-for-woocommerce' ),
                'view_logs'             => __( 'View sync logs', 'sheetsync-for-woocommerce' ),
                'view_conflicts'        => __( 'Review conflicts', 'sheetsync-for-woocommerce' ),
                'conflict_review'       => __( 'Review', 'sheetsync-for-woocommerce' ),
                'conflict_diff_title'   => __( 'Review sync conflict', 'sheetsync-for-woocommerce' ),
                'conflict_diff_loading' => __( 'Loading field differences…', 'sheetsync-for-woocommerce' ),
                'conflict_diff_failed'  => __( 'Could not load conflict details.', 'sheetsync-for-woocommerce' ),
                'conflict_field'        => __( 'Field', 'sheetsync-for-woocommerce' ),
                'conflict_sheet'        => __( 'Google Sheet', 'sheetsync-for-woocommerce' ),
                'conflict_wc'           => __( 'WooCommerce', 'sheetsync-for-woocommerce' ),
                'conflict_merge'        => __( 'Auto-merge preview', 'sheetsync-for-woocommerce' ),
                'conflict_policy'       => __( 'Policy', 'sheetsync-for-woocommerce' ),
                'conflict_merge_note'   => __( 'With “Merge fields” enabled, the preview column shows what would apply automatically per field policy.', 'sheetsync-for-woocommerce' ),
                'conflict_queue_note'   => __( 'Compare both versions below, then choose which side wins for this product.', 'sheetsync-for-woocommerce' ),
                'conflict_open_sheet'   => __( 'Open spreadsheet', 'sheetsync-for-woocommerce' ),
                'conflict_edit_product' => __( 'Edit product in WooCommerce', 'sheetsync-for-woocommerce' ),
                'sync_summary_done'     => __( 'Sync complete', 'sheetsync-for-woocommerce' ),
                'sync_summary_partial'  => __( 'Sync finished with issues', 'sheetsync-for-woocommerce' ),
                'sync_summary_failed'   => __( 'Sync did not finish', 'sheetsync-for-woocommerce' ),
                'sync_summary_updated'  => __( 'Updated', 'sheetsync-for-woocommerce' ),
                'sync_summary_skipped'  => __( 'Skipped', 'sheetsync-for-woocommerce' ),
                'sync_summary_failed_rows' => __( 'Failed rows', 'sheetsync-for-woocommerce' ),
                'sync_summary_close'    => __( 'Done', 'sheetsync-for-woocommerce' ),
                'nps_title'             => __( 'How likely are you to recommend SheetSync?', 'sheetsync-for-woocommerce' ),
                'nps_subtitle'          => __( 'You have been syncing successfully for a week — your feedback helps us improve.', 'sheetsync-for-woocommerce' ),
                'nps_comment_placeholder' => __( 'Optional: what could we do better?', 'sheetsync-for-woocommerce' ),
                'nps_submit'            => __( 'Send feedback', 'sheetsync-for-woocommerce' ),
                'nps_dismiss'           => __( 'Not now', 'sheetsync-for-woocommerce' ),
                'nps_thanks'            => __( 'Thank you for your feedback!', 'sheetsync-for-woocommerce' ),
                'sync_show_advanced'    => __( 'Show scheduling & advanced options', 'sheetsync-for-woocommerce' ),
                'sync_hide_advanced'    => __( 'Hide advanced options', 'sheetsync-for-woocommerce' ),
                'server_busy_hint'      => __( 'Your web server paused the request — usually temporary. Keep this tab open to retry, or set up Background Cron in Settings for large catalogs.', 'sheetsync-for-woocommerce' ),
                'testing'               => __( 'Testing…', 'sheetsync-for-woocommerce' ),
                'confirm_delete'        => __( 'Delete this connection and all its field maps?', 'sheetsync-for-woocommerce' ),
                'confirm_full_export'   => __( 'Full catalog export writes every WooCommerce product to the sheet and removes stale rows when it completes. Existing sheet rows may be cleared. Continue?', 'sheetsync-for-woocommerce' ),
                'confirm_full_export_detail' => __( 'Full export will write %1$d sheet rows (%2$d products + %3$d variations). Stale rows may be removed. Estimated time: ~%4$d min. Continue?', 'sheetsync-for-woocommerce' ),
                'confirm_pull_before_export' => __( 'Pull sheet changes into WooCommerce BEFORE overwriting the sheet? (Recommended for two-way sync)', 'sheetsync-for-woocommerce' ),
                'confirm_scheduler_degraded' => __( 'Background tasks are overdue. Sync may run slowly or stall. Start anyway in degraded mode?', 'sheetsync-for-woocommerce' ),
                'confirm_scheduler_degraded_large' => __( 'This catalog has ~%1$d rows and background tasks are overdue (~%2$d min when healthy, ~%3$d min in slow browser mode). Fix Scheduled Actions first (recommended), or run slow sync and keep this tab open until it finishes.', 'sheetsync-for-woocommerce' ),
                'direction_saving'    => __( 'Saving direction…', 'sheetsync-for-woocommerce' ),
                'direction_saved'     => __( 'Direction saved. Reloading…', 'sheetsync-for-woocommerce' ),
                'direction_pro_required' => __( 'Upgrade to Pro to use this sync direction.', 'sheetsync-for-woocommerce' ),
                'server_friendly_hint'  => __( 'Server-friendly mode: slower batches to reduce load while background tasks recover.', 'sheetsync-for-woocommerce' ),
                'sync_job_label'        => __( 'Job #%d', 'sheetsync-for-woocommerce' ),
                'sync_retry'            => __( 'Run Sync Again', 'sheetsync-for-woocommerce' ),
                'fix_connection'        => __( 'Fix connection', 'sheetsync-for-woocommerce' ),
                'sync_keep_tab_open'    => __( 'Keep this tab open while sync runs. SheetSync works in small automatic batches — no server setup required.', 'sheetsync-for-woocommerce' ),
                'sync_connection_timeout' => __( 'Brief connection pause — retrying automatically. Keep this tab open; sync will continue.', 'sheetsync-for-woocommerce' ),
                // H-5: Previously hardcoded in Bengali — now properly translatable.
                'field_map_required'    => __( 'Please enter a Sheet Column for at least one field (e.g. A, B, C).', 'sheetsync-for-woocommerce' ),
                'identity_column_required' => __( 'Map SKU (column A) or Product ID (column B) so each sheet row can match a WooCommerce product.', 'sheetsync-for-woocommerce' ),
                'key_field_empty_confirm' => __( 'A Key Field is checked but its Sheet Column is empty. Continue anyway?', 'sheetsync-for-woocommerce' ),
                'importing'             => __( 'Importing…', 'sheetsync-for-woocommerce' ),
                'fields_matched'        => __( 'field(s) matched!', 'sheetsync-for-woocommerce' ),
                'header_map_reading'    => __( 'Reading sheet headers…', 'sheetsync-for-woocommerce' ),
                'header_map_preview_ok' => __( 'Review matches below, then apply to save.', 'sheetsync-for-woocommerce' ),
                'header_map_applying'   => __( 'Saving mapping…', 'sheetsync-for-woocommerce' ),
                'header_map_applied'    => __( 'Mapping saved! You can run sync from the Sync tab.', 'sheetsync-for-woocommerce' ),
                'header_map_no_matches' => __( 'No columns could be matched. Try a preset layout or map fields manually.', 'sheetsync-for-woocommerce' ),
                'header_map_identity_warn'=> __( 'Map SKU (column A) or Product ID (column B) so rows can link to products.', 'sheetsync-for-woocommerce' ),
                'header_map_unmatched'  => __( 'Unmatched sheet columns:', 'sheetsync-for-woocommerce' ),
                'header_map_not_mapped' => __( '— not mapped —', 'sheetsync-for-woocommerce' ),
                'category_picker_search'  => __( 'Search categories…', 'sheetsync-for-woocommerce' ),
                'category_picker_clear'   => __( 'Clear all', 'sheetsync-for-woocommerce' ),
                'category_picker_remove'  => __( 'Remove', 'sheetsync-for-woocommerce' ),
                'category_picker_none'    => __( 'No categories match your search.', 'sheetsync-for-woocommerce' ),
                'readiness_checking'      => __( 'Checking sheet readiness…', 'sheetsync-for-woocommerce' ),
                'readiness_check_again'   => __( 'Check again', 'sheetsync-for-woocommerce' ),
                'readiness_column_titles' => __( 'Column titles found:', 'sheetsync-for-woocommerce' ),
                'cron_wizard_copied'      => __( 'Copied!', 'sheetsync-for-woocommerce' ),
                'cron_wizard_copy_fail'   => __( 'Could not copy — select the text manually.', 'sheetsync-for-woocommerce' ),
                'cron_wizard_enabled_ok'  => __( 'Cron URL is enabled.', 'sheetsync-for-woocommerce' ),
                'cron_wizard_enabled_warn'=> __( 'Not enabled yet — check the box above and save.', 'sheetsync-for-woocommerce' ),
                'cron_wizard_sched_ok'    => __( 'Scheduler looks healthy.', 'sheetsync-for-woocommerce' ),
                'palette_title'           => __( 'Search SheetSync', 'sheetsync-for-woocommerce' ),
                'palette_placeholder'     => __( 'Search connections, SKUs, orders, settings…', 'sheetsync-for-woocommerce' ),
                'palette_placeholder_sku' => __( 'Try a SKU, e.g. SHIRT-001', 'sheetsync-for-woocommerce' ),
                'palette_placeholder_order'=> __( 'Try order #1234', 'sheetsync-for-woocommerce' ),
                'palette_placeholder_conn' => __( 'Jump to a connection by name', 'sheetsync-for-woocommerce' ),
                'palette_no_results'      => __( 'No results — try a connection name, SKU, or order number.', 'sheetsync-for-woocommerce' ),
                'palette_recent'          => __( 'Recent', 'sheetsync-for-woocommerce' ),
                'palette_shortcut_hint'   => __( 'Open search', 'sheetsync-for-woocommerce' ),
                'unmatched'             => __( 'unmatched', 'sheetsync-for-woocommerce' ),
                'checking_sheet'        => __( 'Checking sheet…', 'sheetsync-for-woocommerce' ),
                'check_passed'          => __( 'Ready to sync', 'sheetsync-for-woocommerce' ),
                'check_failed'          => __( 'Fix issues before sync', 'sheetsync-for-woocommerce' ),
                'check_stats_simple'    => __( 'simple', 'sheetsync-for-woocommerce' ),
                'check_stats_parents'   => __( 'variable parents', 'sheetsync-for-woocommerce' ),
                'check_stats_variations'=> __( 'variations', 'sheetsync-for-woocommerce' ),
                'row_label'             => __( 'Row', 'sheetsync-for-woocommerce' ),
                'check_summary_products' => __( 'Products', 'sheetsync-for-woocommerce' ),
                'check_summary_errors'   => __( 'Errors', 'sheetsync-for-woocommerce' ),
                'check_summary_warnings' => __( 'Warnings', 'sheetsync-for-woocommerce' ),
                'check_total_rows'       => __( 'Total rows', 'sheetsync-for-woocommerce' ),
                'check_invalid_prices'   => __( 'Invalid prices', 'sheetsync-for-woocommerce' ),
                'check_duplicate_sku'    => __( 'Duplicate SKU', 'sheetsync-for-woocommerce' ),
                'check_missing_required' => __( 'Missing required fields', 'sheetsync-for-woocommerce' ),
                'check_missing_attributes' => __( 'Missing attributes', 'sheetsync-for-woocommerce' ),
                'check_missing_terms'    => __( 'Missing attribute values', 'sheetsync-for-woocommerce' ),
                'check_column'           => __( 'Column', 'sheetsync-for-woocommerce' ),
                'check_value'            => __( 'Value', 'sheetsync-for-woocommerce' ),
                'check_expected'         => __( 'Expected', 'sheetsync-for-woocommerce' ),
                'diag_running'          => __( 'Running diagnostics…', 'sheetsync-for-woocommerce' ),
                'diag_done'             => __( 'Diagnostics updated.', 'sheetsync-for-woocommerce' ),
                'diag_failed'           => __( 'Diagnostics failed.', 'sheetsync-for-woocommerce' ),
                'diag_no_issues'        => __( 'No issues found.', 'sheetsync-for-woocommerce' ),
                'diag_score_healthy'    => __( 'Matching looks healthy for this connection.', 'sheetsync-for-woocommerce' ),
                'diag_score_attention'  => __( 'Some matching issues need attention before large syncs.', 'sheetsync-for-woocommerce' ),
                'diag_score_critical'   => __( 'Critical matching issues — fix identity mapping before syncing.', 'sheetsync-for-woocommerce' ),
                'phase_label'           => __( 'Phase', 'sheetsync-for-woocommerce' ),
                'rows_label'            => __( 'rows', 'sheetsync-for-woocommerce' ),
                'failed_rows_label'     => __( 'rows failed', 'sheetsync-for-woocommerce' ),
                'sync_eta_remaining'    => __( '~%d min remaining (estimate)', 'sheetsync-for-woocommerce' ),
                'sync_eta_degraded'     => __( '~%d min remaining (background queue slow — keep this tab open)', 'sheetsync-for-woocommerce' ),
                'scheduler_blocked'     => __( 'Background queue is not running — fix Scheduled Actions before large syncs.', 'sheetsync-for-woocommerce' ),
                'enable_background_cron' => __( 'Enable Background Cron', 'sheetsync-for-woocommerce' ),
                'media_queue_notice'    => __( 'Product images download in the background after sync — refresh the product page in a minute if images are missing.', 'sheetsync-for-woocommerce' ),
                'two_way_race_warning'  => __( 'Avoid editing the same product in WooCommerce and the sheet while sync is running — use conflict settings below if both sides change.', 'sheetsync-for-woocommerce' ),
                'large_catalog_eta'     => __( 'Large catalog (~%1$d rows): background sync may take ~%2$d minutes. Keep this tab open or rely on Scheduled Actions.', 'sheetsync-for-woocommerce' ),
                'writing_headers'       => __( 'Writing headers…', 'sheetsync-for-woocommerce' ),
                'applying_formatting'   => __( 'Applying filters & styling…', 'sheetsync-for-woocommerce' ),
                'test_auth'             => __( 'Test Google Connection', 'sheetsync-for-woocommerce' ),
                'test_auth_success'     => __( 'Google authentication successful.', 'sheetsync-for-woocommerce' ),
                'test_auth_failed'      => __( 'Google authentication failed.', 'sheetsync-for-woocommerce' ),
                'copy_email'            => __( 'Copy email for sharing', 'sheetsync-for-woocommerce' ),
                'copied'                => __( 'Copied!', 'sheetsync-for-woocommerce' ),
                'reveal_secret'         => __( 'Reveal', 'sheetsync-for-woocommerce' ),
                'hide_secret'           => __( 'Hide', 'sheetsync-for-woocommerce' ),
                'secret_load_failed'    => __( 'Failed to load webhook secret.', 'sheetsync-for-woocommerce' ),
                'secret_rotated'        => __( 'The webhook secret was rotated for security. Update Google Apps Script with the new secret shown below.', 'sheetsync-for-woocommerce' ),
                'dataAsOf'              => __( 'Data as of', 'sheetsync-for-woocommerce' ),
                'cacheStale'            => __( 'Cached snapshot may be stale', 'sheetsync-for-woocommerce' ),
                'cacheFresh'            => __( 'Cached snapshot', 'sheetsync-for-woocommerce' ),
                'ordersTruncatedTitle'  => __( 'Order sample truncated at 200,000 order cap', 'sheetsync-for-woocommerce' ),
                'ordersTruncatedSub'    => __( 'KPIs and charts use the first {max} orders ({per_page} per page × {max_pages} pages). Export to Google Sheets for the full dataset or raise limits via filters.', 'sheetsync-for-woocommerce' ),
                'productsTruncatedTitle'=> __( 'Product catalog truncated', 'sheetsync-for-woocommerce' ),
                'loadedCount'           => __( 'Loaded', 'sheetsync-for-woocommerce' ),
                'open_in_sheets'        => __( 'Open in Google Sheets', 'sheetsync-for-woocommerce' ),
                'paste_url_or_id'       => __( 'Paste a full Google Sheets URL or spreadsheet ID.', 'sheetsync-for-woocommerce' ),
                'drop_json_here'        => __( 'Drop your JSON key file here, or click to browse', 'sheetsync-for-woocommerce' ),
                'invalid_json_file'     => __( 'Please upload a valid Service Account JSON key file.', 'sheetsync-for-woocommerce' ),
                'invalid_json_paste'    => __( 'Clipboard does not contain valid Service Account JSON. Copy the full downloaded .json file contents.', 'sheetsync-for-woocommerce' ),
                'json_loaded'           => __( 'JSON loaded — click Save Settings below.', 'sheetsync-for-woocommerce' ),
                'test_connection'       => __( 'Test Connection', 'sheetsync-for-woocommerce' ),
                'share_sheet_title'     => __( 'Share your sheet with this email', 'sheetsync-for-woocommerce' ),
                'bootstrap_title'       => __( 'Setting up your sheet…', 'sheetsync-for-woocommerce' ),
                'bootstrap_btn'         => __( 'Setup My Sheet Automatically', 'sheetsync-for-woocommerce' ),
                'bootstrap_done'        => __( 'Sheet setup complete!', 'sheetsync-for-woocommerce' ),
                'bootstrap_failed'      => __( 'Setup stopped — see details below.', 'sheetsync-for-woocommerce' ),
                'webhook_test'          => __( 'Test webhook from WordPress', 'sheetsync-for-woocommerce' ),
                'webhook_test_ok'       => __( 'Webhook endpoint is reachable and secret is valid.', 'sheetsync-for-woocommerce' ),
                'webhook_verified_label' => __( 'Active — webhook ready (run setupTrigger in Apps Script)', 'sheetsync-for-woocommerce' ),
                'webhook_test_fail'     => __( 'Webhook test failed.', 'sheetsync-for-woocommerce' ),
                'map_profile_simple'    => __( 'Simple (5 columns)', 'sheetsync-for-woocommerce' ),
                'map_profile_full'      => __( 'Full (recommended)', 'sheetsync-for-woocommerce' ),
                'map_profile_custom'    => __( 'Custom', 'sheetsync-for-woocommerce' ),
                'automatic_sync_saving' => __( 'Saving automatic sync…', 'sheetsync-for-woocommerce' ),
                'automatic_sync_error'  => __( 'Could not update automatic sync.', 'sheetsync-for-woocommerce' ),
                'off_peak_scheduling'   => __( 'Scheduling…', 'sheetsync-for-woocommerce' ),
                'off_peak_scheduled'    => __( 'Off-peak full publish scheduled.', 'sheetsync-for-woocommerce' ),
                'off_peak_error'        => __( 'Could not schedule off-peak publish.', 'sheetsync-for-woocommerce' ),
                'email_report_sending'  => __( 'Sending report…', 'sheetsync-for-woocommerce' ),
                'email_report_sent'     => __( 'Report emailed.', 'sheetsync-for-woocommerce' ),
                'email_report_error'    => __( 'Could not send report email.', 'sheetsync-for-woocommerce' ),
            ),
            'webhook_endpoint' => esc_url_raw( rest_url( 'sheetsync/v1/webhook' ) ),
            'recommended_map' => SheetSync_Field_Mapper::get_recommended_product_columns(),
            'minimal_map'     => SheetSync_Field_Mapper::get_minimal_product_columns(),
            'sample_csv_url'  => esc_url_raw( plugins_url( 'sample-import-10-products.csv', SHEETSYNC_PRO_FILE ) ),
            'simple_csv_url'  => esc_url_raw( plugins_url( 'sample-import-simple-5-columns.csv', SHEETSYNC_PRO_FILE ) ),
            'google_template_url' => esc_url_raw( (string) ( get_option( 'sheetsync_settings', array() )['google_template_url'] ?? '' ) ),
            'currency_symbol' => html_entity_decode( get_woocommerce_currency_symbol() ),
            'account_email'   => SheetSync_Google_Auth::get_account_email(),
            'share_steps'     => SheetSync_Google_Auth::get_share_instructions( SheetSync_Google_Auth::get_account_email() ),
        );
    }

    /**
     * Connections list — sync polling, delete confirm, palette + NPS.
     *
     * @return array<string, mixed>
     */
    private function get_connections_list_script_localize_data(): array {
        return $this->get_admin_script_localize_data( 0 );
    }

    /**
     * Connections list slim bundle.
     */
    private function enqueue_connections_list_assets(): void {
        wp_enqueue_style(
            'sheetsync-admin',
            SHEETSYNC_PRO_URL . 'admin/css/admin-style.css',
            array(),
            filemtime( SHEETSYNC_PRO_DIR . 'admin/css/admin-style.css' )
        );

        $this->enqueue_slim_admin_core_script();

        wp_enqueue_script(
            'sheetsync-connections-list',
            SHEETSYNC_PRO_URL . 'admin/js/connections-list.js',
            $this->get_slim_primary_script_deps(),
            filemtime( SHEETSYNC_PRO_DIR . 'admin/js/connections-list.js' ),
            true
        );

        wp_localize_script( 'sheetsync-connections-list', 'sheetsync', $this->get_connections_list_script_localize_data() );
        $this->enqueue_slim_nps_prompt_script( 'sheetsync-connections-list' );
    }

    /**
     * Sync Conflicts inbox slim bundle.
     *
     * @return array<string, mixed>
     */
    private function get_conflicts_script_localize_data(): array {
        $nps_fragment = $this->get_nps_localize_fragment();

        return array(
            'ajax_url' => admin_url( 'admin-ajax.php' ),
            'nonce'    => wp_create_nonce( 'sheetsync_nonce' ),
            'nps'      => $nps_fragment['nps'],
            'i18n'     => array_merge(
                array(
                    'palette_placeholder'       => __( 'Search connections, SKUs, orders, settings…', 'sheetsync-for-woocommerce' ),
                    'palette_placeholder_sku'   => __( 'Try a SKU, e.g. SHIRT-001', 'sheetsync-for-woocommerce' ),
                    'palette_placeholder_order' => __( 'Try order #1234', 'sheetsync-for-woocommerce' ),
                    'palette_placeholder_conn'  => __( 'Jump to a connection by name', 'sheetsync-for-woocommerce' ),
                    'palette_recent'            => __( 'Recent', 'sheetsync-for-woocommerce' ),
                    'conflict_review'           => __( 'Review', 'sheetsync-for-woocommerce' ),
                    'conflict_diff_title'       => __( 'Review sync conflict', 'sheetsync-for-woocommerce' ),
                    'conflict_diff_loading'     => __( 'Loading field differences…', 'sheetsync-for-woocommerce' ),
                    'conflict_diff_failed'      => __( 'Could not load conflict details.', 'sheetsync-for-woocommerce' ),
                    'conflict_field'            => __( 'Field', 'sheetsync-for-woocommerce' ),
                    'conflict_sheet'            => __( 'Google Sheet', 'sheetsync-for-woocommerce' ),
                    'conflict_wc'               => __( 'WooCommerce', 'sheetsync-for-woocommerce' ),
                    'conflict_merge'            => __( 'Auto-merge preview', 'sheetsync-for-woocommerce' ),
                    'conflict_policy'           => __( 'Policy', 'sheetsync-for-woocommerce' ),
                    'conflict_merge_note'       => __( 'With “Merge fields” enabled, the preview column shows what would apply automatically per field policy.', 'sheetsync-for-woocommerce' ),
                    'conflict_queue_note'       => __( 'Compare both versions below, then choose which side wins for this product.', 'sheetsync-for-woocommerce' ),
                    'conflict_open_sheet'       => __( 'Open spreadsheet', 'sheetsync-for-woocommerce' ),
                    'conflict_edit_product'     => __( 'Edit product in WooCommerce', 'sheetsync-for-woocommerce' ),
                    'conflict_bulk_none'        => __( 'Select at least one conflict.', 'sheetsync-for-woocommerce' ),
                    'conflict_bulk_pick'        => __( 'Choose a bulk action.', 'sheetsync-for-woocommerce' ),
                    'conflict_bulk_selected'    => __( '%d selected', 'sheetsync-for-woocommerce' ),
                    'conflict_bulk_confirm_all' => __( 'Resolve all %d conflicts using this action? This may take a few minutes.', 'sheetsync-for-woocommerce' ),
                    'conflict_bulk_progress'    => __( 'Resolved %1$d (%2$d failed). %3$d remaining…', 'sheetsync-for-woocommerce' ),
                    'conflict_bulk_done'        => __( 'Bulk resolve complete. %1$d resolved, %2$d failed.', 'sheetsync-for-woocommerce' ),
                    'conflict_bulk_failed'      => __( 'Bulk resolve failed.', 'sheetsync-for-woocommerce' ),
                ),
                $nps_fragment['i18n']
            ),
        );
    }

    private function enqueue_conflicts_assets(): void {
        wp_enqueue_style(
            'sheetsync-admin',
            SHEETSYNC_PRO_URL . 'admin/css/admin-style.css',
            array(),
            filemtime( SHEETSYNC_PRO_DIR . 'admin/css/admin-style.css' )
        );

        $this->enqueue_slim_admin_core_script();

        wp_enqueue_script(
            'sheetsync-conflicts',
            SHEETSYNC_PRO_URL . 'admin/js/conflicts.js',
            $this->get_slim_primary_script_deps(),
            filemtime( SHEETSYNC_PRO_DIR . 'admin/js/conflicts.js' ),
            true
        );

        wp_localize_script( 'sheetsync-conflicts', 'sheetsync', $this->get_conflicts_script_localize_data() );
        $this->enqueue_slim_nps_prompt_script( 'sheetsync-conflicts' );
    }

    /**
     * Connection edit / new — admin-core, connections-list (full localize), connection-edit, conflicts, NPS.
     */
    private function enqueue_connection_edit_assets( int $watch_connection_id ): void {
        wp_enqueue_style(
            'sheetsync-admin',
            SHEETSYNC_PRO_URL . 'admin/css/admin-style.css',
            array(),
            filemtime( SHEETSYNC_PRO_DIR . 'admin/css/admin-style.css' )
        );

        $this->enqueue_slim_admin_core_script();

        wp_enqueue_script(
            'sheetsync-connections-list',
            SHEETSYNC_PRO_URL . 'admin/js/connections-list.js',
            $this->get_slim_primary_script_deps(),
            filemtime( SHEETSYNC_PRO_DIR . 'admin/js/connections-list.js' ),
            true
        );

        wp_localize_script( 'sheetsync-connections-list', 'sheetsync', $this->get_admin_script_localize_data( $watch_connection_id ) );

        wp_enqueue_script(
            'sheetsync-connection-edit',
            SHEETSYNC_PRO_URL . 'admin/js/connection-edit.js',
            array( 'jquery', 'sheetsync-connections-list' ),
            filemtime( SHEETSYNC_PRO_DIR . 'admin/js/connection-edit.js' ),
            true
        );

        wp_enqueue_script(
            'sheetsync-conflicts',
            SHEETSYNC_PRO_URL . 'admin/js/conflicts.js',
            array( 'jquery', 'sheetsync-connections-list' ),
            filemtime( SHEETSYNC_PRO_DIR . 'admin/js/conflicts.js' ),
            true
        );

        $this->enqueue_slim_nps_prompt_script( 'sheetsync-connection-edit' );
    }

    /**
     * @return array<string, mixed>
     */
    private function get_import_export_script_localize_data(): array {
        $nps_fragment = $this->get_nps_localize_fragment();

        return array(
            'ajax_url' => admin_url( 'admin-ajax.php' ),
            'nonce'    => wp_create_nonce( 'sheetsync_nonce' ),
            'nps'      => $nps_fragment['nps'],
            'i18n'     => array_merge(
                array(
                    'palette_placeholder'       => __( 'Search connections, SKUs, orders, settings…', 'sheetsync-for-woocommerce' ),
                    'palette_placeholder_sku'   => __( 'Try a SKU, e.g. SHIRT-001', 'sheetsync-for-woocommerce' ),
                    'palette_placeholder_order' => __( 'Try order #1234', 'sheetsync-for-woocommerce' ),
                    'palette_placeholder_conn'  => __( 'Jump to a connection by name', 'sheetsync-for-woocommerce' ),
                    'palette_recent'            => __( 'Recent', 'sheetsync-for-woocommerce' ),
                    'importing'                 => __( 'Importing…', 'sheetsync-for-woocommerce' ),
                ),
                $nps_fragment['i18n']
            ),
        );
    }

    private function enqueue_import_export_assets(): void {
        wp_enqueue_style(
            'sheetsync-admin',
            SHEETSYNC_PRO_URL . 'admin/css/admin-style.css',
            array(),
            filemtime( SHEETSYNC_PRO_DIR . 'admin/css/admin-style.css' )
        );

        wp_enqueue_style(
            'sheetsync-import-export',
            SHEETSYNC_PRO_URL . 'admin/css/import-export.css',
            array( 'sheetsync-admin' ),
            filemtime( SHEETSYNC_PRO_DIR . 'admin/css/import-export.css' )
        );

        $this->enqueue_slim_admin_core_script();

        wp_enqueue_script(
            'sheetsync-import-export',
            SHEETSYNC_PRO_URL . 'admin/js/import-export.js',
            $this->get_slim_primary_script_deps(),
            filemtime( SHEETSYNC_PRO_DIR . 'admin/js/import-export.js' ),
            true
        );

        wp_localize_script( 'sheetsync-import-export', 'sheetsync', $this->get_import_export_script_localize_data() );
        $this->enqueue_slim_nps_prompt_script( 'sheetsync-import-export' );
    }

    private function enqueue_setup_wizard_slim_assets(): void {
        wp_enqueue_style(
            'sheetsync-admin',
            SHEETSYNC_PRO_URL . 'admin/css/admin-style.css',
            array(),
            filemtime( SHEETSYNC_PRO_DIR . 'admin/css/admin-style.css' )
        );

            wp_enqueue_style(
                'sheetsync-setup-wizard',
                SHEETSYNC_PRO_URL . 'admin/css/setup-wizard.css',
                array( 'sheetsync-admin' ),
                filemtime( SHEETSYNC_PRO_DIR . 'admin/css/setup-wizard.css' )
            );

        $this->enqueue_slim_admin_core_script();

        wp_enqueue_script(
            'sheetsync-connections-list',
            SHEETSYNC_PRO_URL . 'admin/js/connections-list.js',
            $this->get_slim_primary_script_deps(),
            filemtime( SHEETSYNC_PRO_DIR . 'admin/js/connections-list.js' ),
            true
        );

        wp_localize_script( 'sheetsync-connections-list', 'sheetsync', $this->get_connections_list_script_localize_data() );

        wp_enqueue_script(
            'sheetsync-setup-wizard',
            SHEETSYNC_PRO_URL . 'admin/js/setup-wizard.js',
            array( 'jquery', 'sheetsync-connections-list' ),
            filemtime( SHEETSYNC_PRO_DIR . 'admin/js/setup-wizard.js' ),
            true
        );

        $wizard_state = function_exists( 'sheetsync_get_wizard_state' ) ? sheetsync_get_wizard_state() : array();
        wp_localize_script( 'sheetsync-setup-wizard', 'sheetsyncWizard', array(
                'ajax_url'        => admin_url( 'admin-ajax.php' ),
                'nonce'           => wp_create_nonce( 'sheetsync_nonce' ),
                'connections_url' => admin_url( 'admin.php?page=sheetsync' ),
                'settings_url'    => admin_url( 'admin.php?page=sheetsync-settings' ),
                'upgrade_url'     => function_exists( 'sheetsync_upgrade_url' ) ? sheetsync_upgrade_url() : '#',
                'is_pro'          => sheetsync_is_pro(),
                'initial_step'    => (int) ( $wizard_state['step'] ?? 1 ),
                'connection_id'   => (int) ( $wizard_state['connection_id'] ?? 0 ),
                'spreadsheet_id'  => (string) ( $wizard_state['spreadsheet_id'] ?? '' ),
                'sheet_name'      => (string) ( $wizard_state['sheet_name'] ?? 'Sheet1' ),
                'sheet_tested'    => ! empty( $wizard_state['sheet_tested'] ),
                'sheet_setup_done'=> ! empty( $wizard_state['sheet_setup_done'] ),
                'account_email'   => SheetSync_Google_Auth::get_account_email(),
                'i18n'            => array(
                    'testing'           => __( 'Testing…', 'sheetsync-for-woocommerce' ),
                    'test_auth_success' => __( 'Google authentication successful.', 'sheetsync-for-woocommerce' ),
                    'test_auth_failed'  => __( 'Google authentication failed.', 'sheetsync-for-woocommerce' ),
                    'copy_email'        => __( 'Copy email', 'sheetsync-for-woocommerce' ),
                    'copied'            => __( 'Copied!', 'sheetsync-for-woocommerce' ),
                    'share_sheet_title' => __( 'Share your sheet with this email', 'sheetsync-for-woocommerce' ),
                    'paste_url_or_id'   => __( 'Paste a full Google Sheets URL or spreadsheet ID.', 'sheetsync-for-woocommerce' ),
                    'invalid_json'      => __( 'Please upload a valid .json Service Account key file.', 'sheetsync-for-woocommerce' ),
                    'creating'          => __( 'Creating connection…', 'sheetsync-for-woocommerce' ),
                    'bootstrap_title'   => __( 'Setting up your sheet…', 'sheetsync-for-woocommerce' ),
                    'syncing'           => __( 'Syncing…', 'sheetsync-for-woocommerce' ),
                    'sync_started'      => __( 'Sync started.', 'sheetsync-for-woocommerce' ),
                    'sync_complete'     => __( 'Sync complete!', 'sheetsync-for-woocommerce' ),
                    'sync_error'        => __( 'Sync failed. Check logs.', 'sheetsync-for-woocommerce' ),
                    'sync_background_hint' => __( 'You can continue setup. Open your connection → Sync tab to watch progress.', 'sheetsync-for-woocommerce' ),
                    'google_required'   => __( 'Connect Google first — click “Save & test Google” or use OAuth in Settings.', 'sheetsync-for-woocommerce' ),
                    'sheet_test_required' => __( 'Click “Test sheet access” to confirm SheetSync can reach your sheet.', 'sheetsync-for-woocommerce' ),
                    'pro_direction_required' => __( 'WooCommerce → Sheet and Both ways require SheetSync Pro. Choose Sheet → WooCommerce or upgrade.', 'sheetsync-for-woocommerce' ),
                    'pro_direction_confirm'  => __( 'WooCommerce → Sheet and Both ways require SheetSync Pro. Open the upgrade page?', 'sheetsync-for-woocommerce' ),
                    'skip_confirm'      => __( 'Skip the setup wizard? You can resume later from SheetSync → Setup Wizard.', 'sheetsync-for-woocommerce' ),
                    'cron_enabled_hint' => __( 'Background Cron enabled. Add this command to your server cron (cPanel, etc.):', 'sheetsync-for-woocommerce' ),
                    'creating_sheet'    => __( 'Creating spreadsheet…', 'sheetsync-for-woocommerce' ),
                    'default_sheet_title' => __( 'SheetSync Products', 'sheetsync-for-woocommerce' ),
                    'wizard_sync_started' => __( 'First sync is running — progress appears below. You can continue to the final step when it finishes.', 'sheetsync-for-woocommerce' ),
                    'wizard_sync_done'    => __( 'First sync finished. Continue to automatic updates (optional).', 'sheetsync-for-woocommerce' ),
                    'wizard_sync_failed'  => __( 'First sync had issues — you can retry or finish setup and fix from Sync Logs later.', 'sheetsync-for-woocommerce' ),
                    'wizard_finish_title' => __( 'You are ready to sync!', 'sheetsync-for-woocommerce' ),
                ),
            ) );
    }

    /**
     * @return array<string, mixed>
     */
    private function get_dashboards_slim_sheetsync_localize_data(): array {
        return array(
            'ajax_url'        => admin_url( 'admin-ajax.php' ),
            'nonce'           => wp_create_nonce( 'sheetsync_nonce' ),
            'currency_symbol' => html_entity_decode( get_woocommerce_currency_symbol() ),
            'i18n'            => array(
                'palette_placeholder'       => __( 'Search connections, SKUs, orders, settings…', 'sheetsync-for-woocommerce' ),
                'palette_placeholder_sku'   => __( 'Try a SKU, e.g. SHIRT-001', 'sheetsync-for-woocommerce' ),
                'palette_placeholder_order' => __( 'Try order #1234', 'sheetsync-for-woocommerce' ),
                'palette_placeholder_conn'  => __( 'Jump to a connection by name', 'sheetsync-for-woocommerce' ),
                'palette_recent'            => __( 'Recent', 'sheetsync-for-woocommerce' ),
            ),
        );
    }

    private function enqueue_dashboards_slim_assets(): void {
        wp_enqueue_style(
            'sheetsync-admin',
            SHEETSYNC_PRO_URL . 'admin/css/admin-style.css',
            array(),
            filemtime( SHEETSYNC_PRO_DIR . 'admin/css/admin-style.css' )
        );

        $this->enqueue_slim_admin_core_script();

        // FIX Best-Practice: 'null' left this stylesheet with no cache-busting version
        // string. Uses the plugin's own version so browsers/caches correctly treat it as a
        // new resource on plugin updates rather than serving a stale cached copy indefinitely.
        wp_enqueue_style(
                'sheetsync-wa-fonts',
                'https://fonts.googleapis.com/css2?family=Syne:wght@400;600;700;800&family=DM+Sans:wght@400;500;600&display=swap',
                array(),
                defined( 'SHEETSYNC_VERSION' ) ? SHEETSYNC_VERSION : false
            );

            wp_enqueue_style(
                'sheetsync-sales-analytics',
                SHEETSYNC_PRO_URL . 'admin/css/sales-analytics.css',
                array( 'sheetsync-admin', 'sheetsync-wa-fonts' ),
                filemtime( SHEETSYNC_PRO_DIR . 'admin/css/sales-analytics.css' )
            );

            $this->enqueue_chartjs();

            wp_enqueue_script(
                'sheetsync-sales-dashboard',
                SHEETSYNC_PRO_URL . 'admin/js/sales-dashboard.js',
                array( 'jquery', 'chartjs', 'sheetsync-admin-core' ),
                filemtime( SHEETSYNC_PRO_DIR . 'admin/js/sales-dashboard.js' ),
                true
            );

            wp_localize_script( 'sheetsync-sales-dashboard', 'ssSalesDashI18n', array(
                'loading'            => __( 'Loading sales analytics…', 'sheetsync-for-woocommerce' ),
                'analyticsTitle'     => __( 'Live Sales Analytics', 'sheetsync-for-woocommerce' ),
                'grossSales'         => __( 'Gross Sales', 'sheetsync-for-woocommerce' ),
                'revenueAnalytics'   => __( 'Revenue Analytics', 'sheetsync-for-woocommerce' ),
                'daily'              => __( 'Daily', 'sheetsync-for-woocommerce' ),
                'monthly'            => __( 'Monthly', 'sheetsync-for-woocommerce' ),
                'ordersVsRevenue'    => __( 'Orders vs Revenue', 'sheetsync-for-woocommerce' ),
                'dualAxis'           => __( 'Dual-axis comparison', 'sheetsync-for-woocommerce' ),
                'categoryShare'      => __( 'Revenue share per category', 'sheetsync-for-woocommerce' ),
                'customerAnalytics'  => __( 'Customer Analytics', 'sheetsync-for-woocommerce' ),
                'newVsReturning'     => __( 'New vs returning customers', 'sheetsync-for-woocommerce' ),
                'geoSales'           => __( 'Geographic Sales', 'sheetsync-for-woocommerce' ),
                'byCountry'          => __( 'Revenue by billing country', 'sheetsync-for-woocommerce' ),
                'country'            => __( 'Country', 'sheetsync-for-woocommerce' ),
                'smartInsights'      => __( 'Smart Insights', 'sheetsync-for-woocommerce' ),
                'ordersInPeriod'     => __( 'orders in period', 'sheetsync-for-woocommerce' ),
                'vsPrev'             => __( 'vs', 'sheetsync-for-woocommerce' ),
                'prevPeriod'         => __( 'prev period', 'sheetsync-for-woocommerce' ),
                'error'              => __( 'Could not load sales data.', 'sheetsync-for-woocommerce' ),
                'requestFailed'      => __( 'Request failed. Please try again.', 'sheetsync-for-woocommerce' ),
                'refresh'            => __( 'Refresh', 'sheetsync-for-woocommerce' ),
                'last7'              => __( 'Last 7 Days', 'sheetsync-for-woocommerce' ),
                'last30'             => __( 'Last 30 Days', 'sheetsync-for-woocommerce' ),
                'last6m'             => __( 'Last 6 Months', 'sheetsync-for-woocommerce' ),
                'last12m'            => __( 'Last 12 Months', 'sheetsync-for-woocommerce' ),
                'today'              => __( 'Today', 'sheetsync-for-woocommerce' ),
                'thisWeek'           => __( 'This Week', 'sheetsync-for-woocommerce' ),
                'thisMonth'          => __( 'This Month', 'sheetsync-for-woocommerce' ),
                'orders'             => __( 'orders', 'sheetsync-for-woocommerce' ),
                'netSales'           => __( 'Net Sales', 'sheetsync-for-woocommerce' ),
                'totalOrders'        => __( 'Total Orders', 'sheetsync-for-woocommerce' ),
                'avgOrder'           => __( 'Avg. Order Value', 'sheetsync-for-woocommerce' ),
                'itemsSold'          => __( 'Items Sold', 'sheetsync-for-woocommerce' ),
                'refunds'            => __( 'Refunds', 'sheetsync-for-woocommerce' ),
                'discounts'          => __( 'Discounts', 'sheetsync-for-woocommerce' ),
                'newCustomers'       => __( 'New Customers', 'sheetsync-for-woocommerce' ),
                'bestMonth'          => __( 'Best Month', 'sheetsync-for-woocommerce' ),
                'revenueTrend'       => __( 'Revenue Trend', 'sheetsync-for-woocommerce' ),
                'ordersTrend'        => __( 'Orders Trend', 'sheetsync-for-woocommerce' ),
                'topProducts'        => __( 'Top Products', 'sheetsync-for-woocommerce' ),
                'topCategories'      => __( 'Top Categories', 'sheetsync-for-woocommerce' ),
                'paymentMethods'     => __( 'Payment Methods', 'sheetsync-for-woocommerce' ),
                'orderStatus'        => __( 'Order Status', 'sheetsync-for-woocommerce' ),
                'recentOrders'       => __( 'Recent Orders', 'sheetsync-for-woocommerce' ),
                'category'           => __( 'Category', 'sheetsync-for-woocommerce' ),
                'qty'                => __( 'Qty', 'sheetsync-for-woocommerce' ),
                'revenue'            => __( 'Revenue', 'sheetsync-for-woocommerce' ),
                'order'              => __( 'Order', 'sheetsync-for-woocommerce' ),
                'date'               => __( 'Date', 'sheetsync-for-woocommerce' ),
                'customer'           => __( 'Customer', 'sheetsync-for-woocommerce' ),
                'products'           => __( 'Products', 'sheetsync-for-woocommerce' ),
                'status'             => __( 'Status', 'sheetsync-for-woocommerce' ),
                'total'              => __( 'Total', 'sheetsync-for-woocommerce' ),
                'noData'             => __( 'No data for this period.', 'sheetsync-for-woocommerce' ),
                'noOrders'           => __( 'No orders found for this period.', 'sheetsync-for-woocommerce' ),
                'exportTitle'        => __( 'Export to Google Sheets', 'sheetsync-for-woocommerce' ),
                'exportDesc'         => __( 'Send this dashboard data to a Google Sheet tab for reporting and sharing.', 'sheetsync-for-woocommerce' ),
                'spreadsheetId'      => __( 'Spreadsheet ID', 'sheetsync-for-woocommerce' ),
                'spreadsheetHelp'    => __( 'From the Google Sheets URL: /spreadsheets/d/[SPREADSHEET_ID]/edit', 'sheetsync-for-woocommerce' ),
                'sheetTab'           => __( 'Sheet Tab Name', 'sheetsync-for-woocommerce' ),
                'exportBtn'          => __( 'Export to Google Sheets', 'sheetsync-for-woocommerce' ),
                'exporting'          => __( 'Exporting…', 'sheetsync-for-woocommerce' ),
                'exportFailed'       => __( 'Export failed.', 'sheetsync-for-woocommerce' ),
                'demoExportBlocked'  => __( 'Turn off Demo Mode to export live store data.', 'sheetsync-for-woocommerce' ),
                'spreadsheetRequired'=> __( 'Please enter a Spreadsheet ID.', 'sheetsync-for-woocommerce' ),
                'openSheet'          => __( 'Open Google Sheet', 'sheetsync-for-woocommerce' ),
                'rowsWritten'        => __( 'rows written to sheet', 'sheetsync-for-woocommerce' ),
                'totalRevenue'       => __( 'Total Revenue', 'sheetsync-for-woocommerce' ),
                'netProfit'          => __( 'Net Profit', 'sheetsync-for-woocommerce' ),
                'totalCustomers'     => __( 'Total Customers', 'sheetsync-for-woocommerce' ),
                'calcLegend'         => __( 'How numbers are calculated', 'sheetsync-for-woocommerce' ),
                'calcLegendBody'     => __( 'Revenue from paid orders (Processing + Completed). Total Orders matches WooCommerce admin (includes Cancelled).', 'sheetsync-for-woocommerce' ),
                'paidOrders'         => __( 'paid', 'sheetsync-for-woocommerce' ),
                'pendingRevenue'     => __( 'pending', 'sheetsync-for-woocommerce' ),
                'returningCustomers' => __( 'Returning Customers', 'sheetsync-for-woocommerce' ),
                'conversionRate'     => __( 'Conversion Rate', 'sheetsync-for-woocommerce' ),
                'refundAmount'       => __( 'Refund Amount', 'sheetsync-for-woocommerce' ),
                'productsSold'       => __( 'Products Sold', 'sheetsync-for-woocommerce' ),
                'revenueGrowth'      => __( 'Revenue Growth', 'sheetsync-for-woocommerce' ),
                'profitGrowth'       => __( 'Profit Growth', 'sheetsync-for-woocommerce' ),
                'customerGrowth'     => __( 'Customer Growth', 'sheetsync-for-woocommerce' ),
                'weekly'             => __( 'Weekly', 'sheetsync-for-woocommerce' ),
                'yearly'             => __( 'Yearly', 'sheetsync-for-woocommerce' ),
                'profit'             => __( 'Profit', 'sheetsync-for-woocommerce' ),
                'expenses'           => __( 'Expenses', 'sheetsync-for-woocommerce' ),
                'salesForecast'      => __( 'AI-Powered Sales Forecast', 'sheetsync-for-woocommerce' ),
                'forecastSub'        => __( 'Historical revenue with predicted growth projections', 'sheetsync-for-woocommerce' ),
                'historical'         => __( 'Historical', 'sheetsync-for-woocommerce' ),
                'predicted'          => __( 'Predicted', 'sheetsync-for-woocommerce' ),
                'topSelling'         => __( 'Top Selling Products', 'sheetsync-for-woocommerce' ),
                'byRevenue'          => __( 'By revenue in selected period', 'sheetsync-for-woocommerce' ),
                'conversionFunnel'   => __( 'Conversion Funnel', 'sheetsync-for-woocommerce' ),
                'funnelSub'          => __( 'Order status journey in period', 'sheetsync-for-woocommerce' ),
                'avgClv'             => __( 'Avg. CLV', 'sheetsync-for-woocommerce' ),
                'repeatPurchase'     => __( 'Repeat Purchase', 'sheetsync-for-woocommerce' ),
                'geoDist'            => __( 'Revenue distribution by country', 'sheetsync-for-woocommerce' ),
                'geoDistAdvanced'    => __( 'Global revenue by country, city & order location', 'sheetsync-for-woocommerce' ),
                'topCountries'       => __( 'Top Countries', 'sheetsync-for-woocommerce' ),
                'topCities'          => __( 'Top Cities & Order Locations', 'sheetsync-for-woocommerce' ),
                'location'           => __( 'Location', 'sheetsync-for-woocommerce' ),
                'countriesCount'     => __( 'Countries', 'sheetsync-for-woocommerce' ),
                'citiesCount'        => __( 'Cities', 'sheetsync-for-woocommerce' ),
                'topLocation'        => __( 'Top Location', 'sheetsync-for-woocommerce' ),
                'share'              => __( 'Share', 'sheetsync-for-woocommerce' ),
                'orders'             => __( 'Orders', 'sheetsync-for-woocommerce' ),
                'revenue'            => __( 'Revenue', 'sheetsync-for-woocommerce' ),
                'paySub'             => __( 'Revenue & share by method', 'sheetsync-for-woocommerce' ),
                'searchOrders'       => __( 'Search orders, customers…', 'sheetsync-for-woocommerce' ),
                'inventoryIntel'     => __( 'Inventory Intelligence', 'sheetsync-for-woocommerce' ),
                'inventorySub'       => __( 'Stock levels and alerts', 'sheetsync-for-woocommerce' ),
                'lowStock'           => __( 'Low Stock', 'sheetsync-for-woocommerce' ),
                'outOfStock'         => __( 'Out of Stock', 'sheetsync-for-woocommerce' ),
                'totalProducts'      => __( 'Total Products', 'sheetsync-for-woocommerce' ),
                'stockAlerts'        => __( 'Critical Stock Alerts', 'sheetsync-for-woocommerce' ),
                'quickActions'       => __( 'Quick Actions', 'sheetsync-for-woocommerce' ),
                'revenueExpenses'    => __( 'Revenue, Profit & Expenses over time', 'sheetsync-for-woocommerce' ),
                'allCategories'      => __( 'All Categories', 'sheetsync-for-woocommerce' ),
                'allProducts'        => __( 'All Products', 'sheetsync-for-woocommerce' ),
                'allStatuses'        => __( 'All Statuses', 'sheetsync-for-woocommerce' ),
                'allCountries'       => __( 'All Countries', 'sheetsync-for-woocommerce' ),
                'allPayments'        => __( 'All Payments', 'sheetsync-for-woocommerce' ),
                'lightMode'          => __( 'Switch to light mode', 'sheetsync-for-woocommerce' ),
                'darkMode'           => __( 'Switch to dark mode', 'sheetsync-for-woocommerce' ),
                'goalProgress'       => __( 'Monthly Goal Progress', 'sheetsync-for-woocommerce' ),
                'goalRemaining'      => __( 'remaining', 'sheetsync-for-woocommerce' ),
                'pdfGenerating'      => __( 'Preparing PDF report…', 'sheetsync-for-woocommerce' ),
                'grossProfit'        => __( 'Gross Profit (COGS)', 'sheetsync-for-woocommerce' ),
                'totalCogs'          => __( 'Total COGS', 'sheetsync-for-woocommerce' ),
                'marginPct'          => __( 'Gross Margin', 'sheetsync-for-woocommerce' ),
                'missingCogs'        => __( 'Lines missing COGS', 'sheetsync-for-woocommerce' ),
                'missingCogsSub'     => __( 'Add cost on product edit screen', 'sheetsync-for-woocommerce' ),
                'profitByProduct'    => __( 'Profit by Product', 'sheetsync-for-woocommerce' ),
                'profitByProductSub' => __( 'Revenue, COGS and margin for top sellers', 'sheetsync-for-woocommerce' ),
                'product'            => __( 'Product', 'sheetsync-for-woocommerce' ),
                'multistoreRollup'   => __( 'Multi-store Rollup', 'sheetsync-for-woocommerce' ),
                'multistoreSub'      => __( 'Combined network store performance', 'sheetsync-for-woocommerce' ),
                'store'              => __( 'Store', 'sheetsync-for-woocommerce' ),
                'forecastConf'       => __( 'Model confidence', 'sheetsync-for-woocommerce' ),
                'confidence'         => __( 'confidence', 'sheetsync-for-woocommerce' ),
                'tableScrollHint'    => __( 'Showing {total} {unit} — scroll for more', 'sheetsync-for-woocommerce' ),
                'locations'          => __( 'locations', 'sheetsync-for-woocommerce' ),
            ) );

            if ( class_exists( 'SheetSync_Dashboard_Phase2', false ) ) {
                $kpi_help = SheetSync_Dashboard_Phase2::kpi_help_texts();
                if ( class_exists( 'SheetSync_Dashboard_Phase3', false ) ) {
                    $kpi_help = array_merge( $kpi_help, SheetSync_Dashboard_Phase3::kpi_help_texts() );
                }
                wp_localize_script( 'sheetsync-sales-dashboard', 'ssKpiHelp', $kpi_help );
            }

            wp_enqueue_script(
                'sheetsync-inventory-dashboard',
                SHEETSYNC_PRO_URL . 'admin/js/inventory-dashboard.js',
                array( 'jquery', 'chartjs', 'sheetsync-sales-dashboard' ),
                filemtime( SHEETSYNC_PRO_DIR . 'admin/js/inventory-dashboard.js' ),
                true
            );

            wp_localize_script( 'sheetsync-inventory-dashboard', 'ssInvDashI18n', array(
                'loading'              => __( 'Loading inventory analytics…', 'sheetsync-for-woocommerce' ),
                'error'                => __( 'Could not load inventory data.', 'sheetsync-for-woocommerce' ),
                'requestFailed'        => __( 'Request failed. Please try again.', 'sheetsync-for-woocommerce' ),
                'totalProducts'        => __( 'Total Products', 'sheetsync-for-woocommerce' ),
                'inStock'              => __( 'In Stock', 'sheetsync-for-woocommerce' ),
                'lowStock'             => __( 'Low Stock', 'sheetsync-for-woocommerce' ),
                'outOfStock'           => __( 'Out of Stock', 'sheetsync-for-woocommerce' ),
                'stockValue'           => __( 'Est. Stock Value', 'sheetsync-for-woocommerce' ),
                'stockValueFormula'    => __( 'Est. Stock Value = sum of (active price × stock qty); variable products include all variations.', 'sheetsync-for-woocommerce' ),
                'hoverForFullAmount'   => __( 'Hover for full amount', 'sheetsync-for-woocommerce' ),
                'stockStatus'          => __( 'Stock Status', 'sheetsync-for-woocommerce' ),
                'stockStatusSub'       => __( 'In stock vs low vs out of stock', 'sheetsync-for-woocommerce' ),
                'categoryBreakdown'    => __( 'Category Breakdown', 'sheetsync-for-woocommerce' ),
                'categoryBreakdownSub' => __( 'Products per category by stock status', 'sheetsync-for-woocommerce' ),
                'lowStockAlerts'       => __( 'Low Stock Alerts', 'sheetsync-for-woocommerce' ),
                'outOfStockItems'      => __( 'Out of Stock Items', 'sheetsync-for-woocommerce' ),
                'productsNeedAttention'=> __( 'products need attention', 'sheetsync-for-woocommerce' ),
                'productsUnavailable'  => __( 'products unavailable', 'sheetsync-for-woocommerce' ),
                'allProducts'          => __( 'All Products', 'sheetsync-for-woocommerce' ),
                'totalInCatalog'     => __( 'total in catalog', 'sheetsync-for-woocommerce' ),
                'noLowStock'           => __( 'No low stock products.', 'sheetsync-for-woocommerce' ),
                'noOutOfStock'         => __( 'No out-of-stock products.', 'sheetsync-for-woocommerce' ),
                'noData'               => __( 'No inventory data found.', 'sheetsync-for-woocommerce' ),
                'product'              => __( 'Product', 'sheetsync-for-woocommerce' ),
                'sku'                  => __( 'SKU', 'sheetsync-for-woocommerce' ),
                'category'             => __( 'Category', 'sheetsync-for-woocommerce' ),
                'price'                => __( 'Price', 'sheetsync-for-woocommerce' ),
                'qty'                  => __( 'Qty', 'sheetsync-for-woocommerce' ),
                'status'               => __( 'Status', 'sheetsync-for-woocommerce' ),
                'searchProducts'       => __( 'Search products, SKU, category…', 'sheetsync-for-woocommerce' ),
                'generatedAt'          => __( 'Generated', 'sheetsync-for-woocommerce' ),
                'dataAsOf'             => __( 'Data as of', 'sheetsync-for-woocommerce' ),
                'productsTruncatedTitle'=> __( 'Product catalog truncated', 'sheetsync-for-woocommerce' ),
                'thresholdNote'        => __( 'Low stock threshold', 'sheetsync-for-woocommerce' ),
                'spreadsheetRequired'  => __( 'Spreadsheet ID is required.', 'sheetsync-for-woocommerce' ),
                'exporting'            => __( 'Exporting to Google Sheets…', 'sheetsync-for-woocommerce' ),
                'exportFailed'         => __( 'Export failed.', 'sheetsync-for-woocommerce' ),
                'demoExportBlocked'    => __( 'Turn off Demo Mode to export live store data.', 'sheetsync-for-woocommerce' ),
                'reorderSuggestions'   => __( 'Reorder Suggestions', 'sheetsync-for-woocommerce' ),
                'reorderSub'           => __( 'Suggested qty based on 30-day sales velocity & stock level', 'sheetsync-for-woocommerce' ),
                'sold30d'              => __( 'Sold (30d)', 'sheetsync-for-woocommerce' ),
                'suggestedQty'         => __( 'Suggested reorder', 'sheetsync-for-woocommerce' ),
                'currentStock'         => __( 'Current stock', 'sheetsync-for-woocommerce' ),
                'noReorder'            => __( 'No reorder suggestions right now.', 'sheetsync-for-woocommerce' ),
                'variationInventory'   => __( 'Variation Inventory', 'sheetsync-for-woocommerce' ),
                'variationInventorySub'=> __( 'Per-variation stock levels for variable products', 'sheetsync-for-woocommerce' ),
                'noVariations'         => __( 'No product variations found.', 'sheetsync-for-woocommerce' ),
                'searchVariations'     => __( 'Search variation, SKU, parent…', 'sheetsync-for-woocommerce' ),
                'parentProduct'        => __( 'Parent', 'sheetsync-for-woocommerce' ),
                'attributes'           => __( 'Attributes', 'sheetsync-for-woocommerce' ),
                'cogs'                 => __( 'COGS', 'sheetsync-for-woocommerce' ),
            ) );

            wp_enqueue_script(
                'sheetsync-bulk-order-export',
                SHEETSYNC_PRO_URL . 'admin/js/bulk-order-export.js',
                array( 'jquery', 'chartjs', 'sheetsync-sales-dashboard' ),
                filemtime( SHEETSYNC_PRO_DIR . 'admin/js/bulk-order-export.js' ),
                true
            );

            wp_localize_script( 'sheetsync-bulk-order-export', 'ssBoeDashI18n', array(
                'loading'            => __( 'Loading order export preview…', 'sheetsync-for-woocommerce' ),
                'error'              => __( 'Could not load order data.', 'sheetsync-for-woocommerce' ),
                'requestFailed'      => __( 'Request failed. Please try again.', 'sheetsync-for-woocommerce' ),
                'matchingOrders'     => __( 'Matching Orders', 'sheetsync-for-woocommerce' ),
                'totalRevenue'       => __( 'Total Revenue', 'sheetsync-for-woocommerce' ),
                'avgOrder'           => __( 'Avg. Order', 'sheetsync-for-woocommerce' ),
                'exportFields'       => __( 'Export Fields', 'sheetsync-for-woocommerce' ),
                'columnsIncluded'    => __( 'columns included', 'sheetsync-for-woocommerce' ),
                'generatedAt'        => __( 'Generated', 'sheetsync-for-woocommerce' ),
                'previewNote'        => __( 'Apply filters above, then export to CSV or Google Sheets.', 'sheetsync-for-woocommerce' ),
                'statusBreakdown'    => __( 'Status Breakdown', 'sheetsync-for-woocommerce' ),
                'statusBreakdownSub' => __( 'Orders by status for current filters', 'sheetsync-for-woocommerce' ),
                'exportIncludes'     => __( 'Export Includes', 'sheetsync-for-woocommerce' ),
                'exportIncludesSub'  => __( 'Columns included in CSV and Google Sheets export', 'sheetsync-for-woocommerce' ),
                'orderPreview'       => __( 'Order Preview', 'sheetsync-for-woocommerce' ),
                'showingFirst'       => __( 'Showing first', 'sheetsync-for-woocommerce' ),
                'ofTotal'            => __( 'of', 'sheetsync-for-woocommerce' ),
                'order'              => __( 'Order', 'sheetsync-for-woocommerce' ),
                'customer'           => __( 'Customer', 'sheetsync-for-woocommerce' ),
                'products'           => __( 'Products', 'sheetsync-for-woocommerce' ),
                'total'              => __( 'Total', 'sheetsync-for-woocommerce' ),
                'payment'            => __( 'Payment', 'sheetsync-for-woocommerce' ),
                'status'             => __( 'Status', 'sheetsync-for-woocommerce' ),
                'date'               => __( 'Date', 'sheetsync-for-woocommerce' ),
                'searchOrders'       => __( 'Search orders, customers…', 'sheetsync-for-woocommerce' ),
                'noOrders'           => __( 'No orders match your filters.', 'sheetsync-for-woocommerce' ),
                'counting'           => __( 'Counting…', 'sheetsync-for-woocommerce' ),
                'ordersMatch'        => __( 'orders match your filters', 'sheetsync-for-woocommerce' ),
                'generatingCsv'      => __( 'Generating CSV…', 'sheetsync-for-woocommerce' ),
                'csvDownloaded'      => __( 'CSV downloaded!', 'sheetsync-for-woocommerce' ),
                'orders'             => __( 'orders', 'sheetsync-for-woocommerce' ),
                'spreadsheetRequired'=> __( 'Spreadsheet ID is required.', 'sheetsync-for-woocommerce' ),
                'exporting'          => __( 'Exporting to Google Sheets…', 'sheetsync-for-woocommerce' ),
                'exportFailed'       => __( 'Export failed.', 'sheetsync-for-woocommerce' ),
                'demoExportBlocked'  => __( 'Turn off Demo Mode to export live store data.', 'sheetsync-for-woocommerce' ),
            ) );

            wp_enqueue_script(
                'sheetsync-dashboard-enhancements',
                SHEETSYNC_PRO_URL . 'admin/js/dashboard-enhancements.js',
                array( 'jquery', 'sheetsync-sales-dashboard', 'sheetsync-inventory-dashboard', 'sheetsync-bulk-order-export' ),
                filemtime( SHEETSYNC_PRO_DIR . 'admin/js/dashboard-enhancements.js' ),
                true
            );

            wp_localize_script( 'sheetsync-dashboard-enhancements', 'ssDashEnhI18n', array(
                'onboardingTitle'    => __( 'Get started with SheetSync Dashboards', 'sheetsync-for-woocommerce' ),
                'stepSheet'          => __( 'Connect a Google Spreadsheet ID', 'sheetsync-for-woocommerce' ),
                'stepSales'          => __( 'Export Sales Dashboard once', 'sheetsync-for-woocommerce' ),
                'stepInventory'      => __( 'Open Inventory Dashboard', 'sheetsync-for-woocommerce' ),
                'stepOrders'         => __( 'Export orders to Google Sheets', 'sheetsync-for-woocommerce' ),
                'dismiss'            => __( 'Dismiss checklist', 'sheetsync-for-woocommerce' ),
                'automationTitle'    => __( 'Automation & Alerts', 'sheetsync-for-woocommerce' ),
                'scheduleSales'      => __( 'Auto-export Sales', 'sheetsync-for-woocommerce' ),
                'scheduleInventory'  => __( 'Auto-export Inventory', 'sheetsync-for-woocommerce' ),
                'scheduleOrders'     => __( 'Auto-export Orders', 'sheetsync-for-woocommerce' ),
                'notifyEmail'        => __( 'Notification email', 'sheetsync-for-woocommerce' ),
                'lowStockEmail'      => __( 'Email on low stock after inventory export', 'sheetsync-for-woocommerce' ),
                'monthlyGoal'        => __( 'Monthly revenue goal', 'sheetsync-for-woocommerce' ),
                'lastSyncSales'      => __( 'Last sales export', 'sheetsync-for-woocommerce' ),
                'lastSyncInv'        => __( 'Last inventory export', 'sheetsync-for-woocommerce' ),
                'lastSyncOrders'     => __( 'Last orders export', 'sheetsync-for-woocommerce' ),
                'never'              => __( 'Never', 'sheetsync-for-woocommerce' ),
                'exportLog'          => __( 'Export History', 'sheetsync-for-woocommerce' ),
                'noLog'              => __( 'No exports yet.', 'sheetsync-for-woocommerce' ),
                'openSheet'          => __( 'Open in Google Sheets', 'sheetsync-for-woocommerce' ),
                'presets'            => __( 'Saved Presets', 'sheetsync-for-woocommerce' ),
                'templates'          => __( 'Quick Templates', 'sheetsync-for-woocommerce' ),
                'savePreset'         => __( 'Save current filters', 'sheetsync-for-woocommerce' ),
                'deletePreset'       => __( 'Delete preset', 'sheetsync-for-woocommerce' ),
                'columns'            => __( 'Export Columns', 'sheetsync-for-woocommerce' ),
                'selectAll'          => __( 'Select all', 'sheetsync-for-woocommerce' ),
                'goalProgress'       => __( 'Monthly goal progress', 'sheetsync-for-woocommerce' ),
                'hourly'             => __( 'Hourly', 'sheetsync-for-woocommerce' ),
                'twicedaily'         => __( 'Twice daily', 'sheetsync-for-woocommerce' ),
                'daily'              => __( 'Daily', 'sheetsync-for-woocommerce' ),
                'weekly'             => __( 'Weekly', 'sheetsync-for-woocommerce' ),
                'searchPlaceholder'  => __( 'Search orders & products…', 'sheetsync-for-woocommerce' ),
                'searchEmpty'        => __( 'No results found.', 'sheetsync-for-woocommerce' ),
                'searchLoading'      => __( 'Searching…', 'sheetsync-for-woocommerce' ),
                'searchFailed'       => __( 'Search failed. Please try again.', 'sheetsync-for-woocommerce' ),
                'demoEnabled'        => __( 'Demo mode enabled', 'sheetsync-for-woocommerce' ),
                'downloadCsv'        => __( 'Download CSV', 'sheetsync-for-woocommerce' ),
                'logType'            => __( 'Type', 'sheetsync-for-woocommerce' ),
                'logStatus'          => __( 'Status', 'sheetsync-for-woocommerce' ),
                'logMessage'         => __( 'Message', 'sheetsync-for-woocommerce' ),
                'logSheet'           => __( 'Sheet', 'sheetsync-for-woocommerce' ),
                'logConnection'      => __( 'Connection', 'sheetsync-for-woocommerce' ),
                'logWhen'            => __( 'When', 'sheetsync-for-woocommerce' ),
                'logUser'            => __( 'User', 'sheetsync-for-woocommerce' ),
                'viewConnection'     => __( 'View connection', 'sheetsync-for-woocommerce' ),
                'linkedConnection'   => __( 'Linked to', 'sheetsync-for-woocommerce' ),
                'matchesConnections' => __( 'Matches', 'sheetsync-for-woocommerce' ),
            ) );

            wp_localize_script(
                'sheetsync-dashboard-enhancements',
                'ssDashConnOptions',
                function_exists( 'sheetsync_get_connections_for_dashboard_export' )
                    ? sheetsync_get_connections_for_dashboard_export()
                    : array()
            );
        

        wp_localize_script( 'sheetsync-sales-dashboard', 'sheetsync', $this->get_dashboards_slim_sheetsync_localize_data() );
    }
}
