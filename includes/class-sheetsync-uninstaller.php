<?php
/**
 * Plugin uninstall cleanup — runs on Freemius after_uninstall hook.
 *
 * @package SheetSync_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'SheetSync_Uninstaller' ) ) :

class SheetSync_Uninstaller {

	public static function uninstall(): void {
		global $wpdb;

		$tables = array(
			$wpdb->prefix . 'sheetsync_connections',
			$wpdb->prefix . 'sheetsync_field_maps',
			$wpdb->prefix . 'sheetsync_logs',
			$wpdb->prefix . 'sheetsync_sync_jobs',
			$wpdb->prefix . 'sheetsync_sync_state',
			$wpdb->prefix . 'sheetsync_product_map',
			$wpdb->prefix . 'sheetsync_conflicts',
			$wpdb->prefix . 'sheetsync_variation_retry',
			$wpdb->prefix . 'sheetsync_media_queue',
			$wpdb->prefix . 'sheetsync_failed_ops',
			$wpdb->prefix . 'sheetsync_audit_log',
			$wpdb->prefix . 'sheetsync_rate_limits',
			$wpdb->prefix . 'sheetsync_dirty_products',
		);

		// FIX C-4: stop the recurring Action Scheduler jobs before dropping the tables
		// they read from — otherwise they keep firing as no-ops forever (AS reschedules
		// purely from its own stored schedule, regardless of whether the hook still exists).
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( 'sheetsync_job_watchdog', array(), 'sheetsync' );
			as_unschedule_all_actions( 'sheetsync_reconcile_product_maps', array(), 'sheetsync' );
			as_unschedule_all_actions( 'sheetsync_archive_logs', array(), 'sheetsync' );
		}

		foreach ( $tables as $table ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( "DROP TABLE IF EXISTS `{$table}`" );
		}

		$options = array(
			'sheetsync_settings',
			'sheetsync_webhook_secret',
			'sheetsync_pro_test_mode',
			'sheetsync_auto_sync_settings',
			'sheetsync_db_version',
			'sheetsync_service_account',
			'sheetsync_google_token_cache',
			'sheetsync_allowed_product_meta_keys',
			'sheetsync_multisite_stock_targets',
			'sheetsync_remote_stock_incoming_secret',
			'sheetsync_order_job_engine',
			'sheetsync_order_job_engine_migrated_v209',
			'sheetsync_external_cron_enabled',
			'sheetsync_external_cron_token',
			'sheetsync_external_cron_last_result',
			'sheetsync_use_job_engine',
			'sheetsync_oauth_connected_at',
			'sheetsync_oauth_last_refresh_at',
			'sheetsync_schema_version',
		);

		foreach ( $options as $option ) {
			delete_option( $option );
		}

		wp_clear_scheduled_hook( 'sheetsync_scheduled_sync' );

		$transients = array(
			'sheetsync_admin_notices',
			'sheetsync_all_connections',
			'sheetsync_active_product_connections',
			'sheetsync_google_token',
		);

		foreach ( $transients as $transient ) {
			delete_transient( $transient );
		}

		$wpdb->query(  // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s
				 OR option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s
				 OR option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s
				 OR option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s
				 OR option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s",
				$wpdb->esc_like( '_transient_sheetsync_' ) . '%',
				$wpdb->esc_like( '_transient_timeout_sheetsync_' ) . '%',
				$wpdb->esc_like( 'sheetsync_dismissed_' ) . '%',
				$wpdb->esc_like( '_transient_sheetsync_rl_' ) . '%',
				$wpdb->esc_like( 'sheetsync_date_filter_type_' ) . '%',
				$wpdb->esc_like( 'sheetsync_date_filter_single_' ) . '%',
				$wpdb->esc_like( 'sheetsync_date_filter_from_' ) . '%',
				$wpdb->esc_like( 'sheetsync_date_filter_to_' ) . '%',
				$wpdb->esc_like( 'sheetsync_schedule_' ) . '%',
				$wpdb->esc_like( 'sheetsync_sync_category_ids_' ) . '%',
				$wpdb->esc_like( 'sheetsync_hidden_sheet_columns_' ) . '%',
				$wpdb->esc_like( 'sheetsync_category_block_unknown_' ) . '%',
				$wpdb->esc_like( 'sheetsync_product_sheet_mode_' ) . '%',
				$wpdb->esc_like( 'sheetsync_webhook_verified_' ) . '%',
				$wpdb->esc_like( 'sheetsync_webhook_secret_' ) . '%',
				$wpdb->esc_like( 'sheetsync_auto_sync_' ) . '%',
				$wpdb->esc_like( 'sheetsync_dashboard_' ) . '%',
				// FIX Minor-10: legacy per-connection hash options weren't covered by any
				// prior pattern here and were left permanently orphaned after uninstall.
				$wpdb->esc_like( 'sheetsync_row_hashes_' ) . '%',
				$wpdb->esc_like( 'sheetsync_legacy_hashes_migrated_' ) . '%'
			)
		);

		$wpdb->query(  // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->prepare(
				"DELETE FROM {$wpdb->usermeta} WHERE meta_key LIKE %s",
				$wpdb->esc_like( 'sheetsync_dismissed_' ) . '%'
			)
		);
	}
}

endif;
