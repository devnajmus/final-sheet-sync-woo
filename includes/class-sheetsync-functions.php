<?php
/**
 * Global helpers for SheetSync enterprise sync.
 *
 * @package SheetSync_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'sheetsync_perf_log_enabled' ) ) {
	/**
	 * Opt-in sync tick profiling (add define( 'SHEETSYNC_PERF_LOG', true ); to wp-config.php while debugging).
	 */
	function sheetsync_perf_log_enabled(): bool {
		return defined( 'SHEETSYNC_PERF_LOG' ) && SHEETSYNC_PERF_LOG;
	}
}

if ( ! function_exists( 'sheetsync_debug_log' ) ) {
	/**
	 * Write to debug.log only when WP_DEBUG_LOG is enabled (safe for production).
	 */
	function sheetsync_debug_log( string $message ): void {
		if ( ! defined( 'WP_DEBUG_LOG' ) || ! WP_DEBUG_LOG ) {
			return;
		}
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
		error_log( '[SheetSync] ' . $message );
	}
}

if ( ! function_exists( 'sheetsync_wpdb_prepare' ) ) {
	/**
	 * Safe wrapper for $wpdb->prepare() — accepts either variadic args or a single values array.
	 *
	 * Prevents "Unsupported value type (array)" when legacy call sites pass $params without spread.
	 *
	 * @param string        $sql  SQL with placeholders.
	 * @param mixed         ...$args Placeholders or one array of placeholders.
	 * @return string|void Prepared SQL (same return type as wpdb::prepare).
	 */
	function sheetsync_wpdb_prepare( string $sql, ...$args ) {
		global $wpdb;

		if ( empty( $args ) ) {
			return $sql;
		}
		if ( 1 === count( $args ) && is_array( $args[0] ) ) {
			$args = $args[0];
		}

		$normalized = array();
		foreach ( $args as $arg ) {
			if ( is_array( $arg ) ) {
				foreach ( $arg as $item ) {
					if ( is_array( $item ) || is_object( $item ) ) {
						continue;
					}
					$normalized[] = $item;
				}
				continue;
			}
			if ( is_object( $arg ) ) {
				continue;
			}
			$normalized[] = $arg;
		}

		if ( empty( $normalized ) ) {
			return $sql;
		}

		return $wpdb->prepare( $sql, ...$normalized );
	}
}

if ( ! function_exists( 'sheetsync_should_run_init_maintenance' ) ) {
	/**
	 * Throttle expensive init-time schedule housekeeping on public page views.
	 *
	 * Cron, AJAX, REST, and WP-CLI always run immediately. Callers must bypass
	 * this helper when schedule changes or teardown is required (see pollers).
	 *
	 * @param string   $key          Stable maintenance bucket id (e.g. product_poll_schedule).
	 * @param int|null $ttl_override Optional per-call TTL in seconds (overrides filter default).
	 */
	function sheetsync_should_run_init_maintenance( string $key, ?int $ttl_override = null ): bool {
		static $request_cache = array();

		$cache_key = $key . ':' . ( null === $ttl_override ? 'd' : (string) $ttl_override );
		if ( isset( $request_cache[ $cache_key ] ) ) {
			return $request_cache[ $cache_key ];
		}

		if ( wp_doing_cron() || wp_doing_ajax() || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
			return $request_cache[ $cache_key ] = true;
		}
		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			return $request_cache[ $cache_key ] = true;
		}

		$ttl = null !== $ttl_override
			? $ttl_override
			: (int) apply_filters( 'sheetsync_init_maintenance_ttl', 300, $key );
		if ( $ttl <= 0 ) {
			return $request_cache[ $cache_key ] = true;
		}

		$transient_key = 'sheetsync_init_maint_' . md5( $key . ':' . $ttl );
		if ( get_transient( $transient_key ) ) {
			return $request_cache[ $cache_key ] = false;
		}

		set_transient( $transient_key, (string) time(), max( $ttl, 60 ) );
		return $request_cache[ $cache_key ] = true;
	}
}

if ( ! function_exists( 'sheetsync_use_job_engine' ) ) {
	function sheetsync_use_job_engine(): bool {
		return (bool) get_option( 'sheetsync_use_job_engine', true );
	}
}

if ( ! function_exists( 'sheetsync_order_job_engine' ) ) {
	/**
	 * Background job queue for order connections.
	 *
	 * Default is enabled for new installs. Existing stores with active order connections
	 * are pinned to inline sync until they opt in (see Schema 2.0.9 migration).
	 */
	function sheetsync_order_job_engine(): bool {
		$stored = get_option( 'sheetsync_order_job_engine', null );
		if ( null === $stored ) {
			return true;
		}
		return (bool) $stored;
	}
}

if ( ! function_exists( 'sheetsync_set_order_job_engine' ) ) {
	/**
	 * Persist order job-engine preference (Settings / WP-CLI).
	 */
	function sheetsync_set_order_job_engine( bool $enabled ): void {
		update_option( 'sheetsync_order_job_engine', $enabled ? 1 : 0, false );
	}
}

if ( ! function_exists( 'sheetsync_is_inline_job_drain' ) ) {
	function sheetsync_is_inline_job_drain(): bool {
		return (bool) apply_filters( 'sheetsync_inline_job_drain', false );
	}
}

if ( ! function_exists( 'sheetsync_dashboard_products_per_page' ) ) {
	/**
	 * Products loaded per dashboard pagination batch (inventory + sales filters).
	 */
	function sheetsync_dashboard_products_per_page(): int {
		return max( 100, min( 1000, (int) apply_filters( 'sheetsync_dashboard_products_per_page', 500 ) ) );
	}
}

if ( ! function_exists( 'sheetsync_dashboard_products_max_pages' ) ) {
	/**
	 * Max product pages for dashboard queries (default cap: 100k products at 500/page).
	 */
	function sheetsync_dashboard_products_max_pages(): int {
		return max( 1, (int) apply_filters( 'sheetsync_dashboard_products_max_pages', 200 ) );
	}
}

if ( ! function_exists( 'sheetsync_dashboard_orders_per_page' ) ) {
	function sheetsync_dashboard_orders_per_page(): int {
		return max( 100, min( 1000, (int) apply_filters( 'sheetsync_dashboard_orders_per_page', 500 ) ) );
	}
}

if ( ! function_exists( 'sheetsync_dashboard_orders_max_pages' ) ) {
	/**
	 * Max order pages for sales dashboard (default cap: 200k orders at 500/page).
	 */
	function sheetsync_dashboard_orders_max_pages(): int {
		return max( 1, (int) apply_filters( 'sheetsync_dashboard_orders_max_pages', 400 ) );
	}
}

if ( ! function_exists( 'sheetsync_inventory_streaming_export_threshold' ) ) {
	/**
	 * Product count at which inventory sheet export streams rows instead of loading all SKUs in memory.
	 */
	function sheetsync_inventory_streaming_export_threshold(): int {
		return max( 10000, (int) apply_filters( 'sheetsync_inventory_streaming_export_threshold', 50000 ) );
	}
}

if ( ! function_exists( 'sheetsync_prefers_background_queue' ) ) {
	/**
	 * Whether manual AJAX sync may return immediately and rely on background runners only.
	 *
	 * Action Scheduler can look "healthy" on a new site while WP-Cron never fires (no traffic).
	 * Only skip browser tab drain when External Cron is enabled — otherwise the admin UI polls drain_job.
	 */
	function sheetsync_prefers_background_queue(): bool {
		return class_exists( 'SheetSync_External_Cron', false ) && SheetSync_External_Cron::is_enabled();
	}
}

if ( ! function_exists( 'sheetsync_admin_request_budget_seconds' ) ) {
	/**
	 * Max seconds of inline job work per admin AJAX request (stay under gateway ~10–30s limits).
	 */
	function sheetsync_admin_request_budget_seconds(): int {
		if ( class_exists( 'SheetSync_Host_Profile', false ) ) {
			return SheetSync_Host_Profile::admin_request_budget_seconds();
		}
		return 4;
	}
}

if ( ! function_exists( 'sheetsync_record_host_timeout' ) ) {
	/**
	 * Learn from gateway timeouts and auto-tighten future request budgets.
	 */
	function sheetsync_record_host_timeout(): void {
		if ( class_exists( 'SheetSync_Host_Profile', false ) ) {
			SheetSync_Host_Profile::record_timeout();
		}
	}
}

if ( ! function_exists( 'sheetsync_job_tick_deadline_seconds' ) ) {
	/**
	 * Max seconds per Action Scheduler job tick (stay under PHP/host limits).
	 */
	function sheetsync_job_tick_deadline_seconds(): int {
		$seconds = (int) apply_filters( 'sheetsync_job_tick_deadline_seconds', 25 );
		if ( apply_filters( 'sheetsync_inline_job_drain', false ) ) {
			$seconds = min( $seconds, 22 );
		}
		return max( 12, min( 28, $seconds ) );
	}
}

if ( ! function_exists( 'sheetsync_job_tick_deadline' ) ) {
	/**
	 * Unix timestamp when the current job tick should stop processing rows.
	 */
	function sheetsync_job_tick_deadline(): int {
		return time() + sheetsync_job_tick_deadline_seconds();
	}
}

if ( ! function_exists( 'sheetsync_lock_ttl_for_estimate' ) ) {
	/**
	 * Connection lock TTL scaled to catalog size (prevents expiry mid 100k+ sync).
	 */
	function sheetsync_lock_ttl_for_estimate( int $total_estimate ): int {
		$total = max( 0, $total_estimate );
		if ( $total >= 100000 ) {
			$ttl = 1800;
		} elseif ( $total >= 50000 ) {
			$ttl = 1200;
		} elseif ( $total >= 10000 ) {
			$ttl = 900;
		} elseif ( $total >= 1000 ) {
			$ttl = 600;
		} else {
			$ttl = 300;
		}
		return max( 300, min( 3600, (int) apply_filters( 'sheetsync_lock_ttl_seconds', $ttl, $total ) ) );
	}
}

if ( ! function_exists( 'sheetsync_lock_ttl_for_job' ) ) {
	/**
	 * Lock TTL for an active sync job row.
	 */
	function sheetsync_lock_ttl_for_job( object $job ): int {
		$total = (int) ( $job->total_estimate ?? 0 );
		if ( $total <= 0 && (int) ( $job->cursor_offset ?? 0 ) > 0 ) {
			$total = (int) $job->cursor_offset;
		}
		return sheetsync_lock_ttl_for_estimate( $total );
	}
}

if ( ! function_exists( 'sheetsync_resolve_batch_sizes' ) ) {
	/**
	 * Adaptive pull/push batch sizes for large catalogs (smaller batches = more reliable ticks).
	 *
	 * @param array<string, mixed> $settings Connection sync_state settings.
	 * @return array{pull: int, push: int}
	 */
	function sheetsync_resolve_batch_sizes( object $job, array $settings ): array {
		$pull = max( 25, (int) ( $settings['pull_batch_size'] ?? 200 ) );
		$push = max( 10, (int) ( $settings['push_batch_size'] ?? 100 ) );

		$global_settings = get_option( 'sheetsync_settings', array() );
		$default_batch   = class_exists( 'SheetSync_Host_Profile', false )
			? SheetSync_Host_Profile::default_batch_size()
			: 25;
		$user_batch      = max( 5, min( 100, (int) ( $global_settings['batch_size'] ?? $default_batch ) ) );
		$push            = min( $push, $user_batch );
		$pull            = min( $pull, class_exists( 'SheetSync_Host_Profile', false ) ? SheetSync_Host_Profile::max_pull_batch() : 60 );

		$job_direction = (string) ( $job->direction ?? '' );
		$job_mode      = (string) ( $job->mode ?? '' );
		$host_push_cap = class_exists( 'SheetSync_Host_Profile', false )
			? SheetSync_Host_Profile::max_push_batch( $job_direction )
			: 15;
		if ( in_array( $job_direction, array( 'bootstrap', 'push' ), true ) ) {
			$push = min( $push, $host_push_cap );
		}
		if ( 'full' === $job_mode && in_array( $job_direction, array( 'bootstrap', 'push', 'two_way' ), true ) ) {
			$push = min( $push, max( 5, $user_batch ) );
		}
		if ( in_array( $job_direction, array( 'pull', 'two_way' ), true ) ) {
			$pull = min( $pull, max( 10, $user_batch ) );
		}
		if ( class_exists( 'SheetSync_Host_Profile', false ) && SheetSync_Host_Profile::is_tight() ) {
			$pull = min( $pull, 20 );
		}

		$total = max(
			(int) ( $job->total_estimate ?? 0 ),
			(int) ( $job->cursor_offset ?? 0 ),
			(int) ( $job->processed_count ?? 0 )
		);

		if ( $total >= 100000 ) {
			$pull = min( $pull, 75 );
			$push = min( $push, 40 );
		} elseif ( $total >= 50000 ) {
			$pull = min( $pull, 100 );
			$push = min( $push, 50 );
		} elseif ( $total >= 10000 ) {
			$pull = min( $pull, 150 );
			$push = min( $push, 75 );
		} elseif ( $total >= 5000 ) {
			$pull = min( $pull, 175 );
			$push = min( $push, 90 );
		} elseif ( $total >= 500 ) {
			$pull = min( $pull, 200 );
			$push = min( $push, 100 );
		}

		$min_pull = ( class_exists( 'SheetSync_Host_Profile', false ) && SheetSync_Host_Profile::is_tight() ) ? 10 : 15;

		return array(
			'pull' => max( $min_pull, min( 300, (int) apply_filters( 'sheetsync_pull_batch_size', $pull, $job ) ) ),
			'push' => max( 10, min( 150, (int) apply_filters( 'sheetsync_push_batch_size', max( 10, min( 100, $push ) ), $job ) ) ),
		);
	}
}

if ( ! function_exists( 'sheetsync_sheet_grid_row_count' ) ) {
	/**
	 * Google Sheet tab grid row count (includes empty trailing rows). Not for pull estimates.
	 */
	function sheetsync_sheet_grid_row_count( object $conn, bool $allow_api = true ): int {
		$cache_key = 'sheetsync_sheet_grid_rows_' . md5(
			(string) ( $conn->spreadsheet_id ?? '' ) . '|' . (string) ( $conn->sheet_name ?? '' )
		);
		$cached    = get_transient( $cache_key );
		if ( is_numeric( $cached ) && (int) $cached > 0 ) {
			return (int) $cached;
		}

		if ( ! $allow_api || ! class_exists( 'SheetSync_Sheets_Client', false ) ) {
			return 0;
		}

		try {
			$client = new SheetSync_Sheets_Client();
			$grid   = $client->get_sheet_grid_size(
				(string) $conn->spreadsheet_id,
				(string) $conn->sheet_name
			);
			$rows   = max( 1, (int) ( $grid['rows'] ?? 1 ) );
			set_transient( $cache_key, $rows, HOUR_IN_SECONDS );
			return $rows;
		} catch ( Throwable $e ) {
			return 0;
		}
	}
}

if ( ! function_exists( 'sheetsync_estimate_sheet_data_rows' ) ) {
	/**
	 * Estimate data rows on a Google Sheet tab (for pull progress / total_estimate).
	 *
	 * Uses the last row with SKU data — never the sheet grid size.
	 */
	function sheetsync_estimate_sheet_data_rows( object $conn, bool $allow_api = true ): int {
		$header_row = max( 1, (int) ( $conn->header_row ?? 1 ) );
		if ( function_exists( 'sheetsync_product_sheet_last_data_row' ) ) {
			$last_row = sheetsync_product_sheet_last_data_row( $conn, $allow_api );
			return max( 0, $last_row - $header_row );
		}
		return 0;
	}
}

if ( ! function_exists( 'sheetsync_stale_job_close_seconds' ) ) {
	/**
	 * How long before a stale job is auto-closed (scales with catalog size).
	 */
	function sheetsync_stale_job_close_seconds( object $job ): int {
		$total  = max( (int) ( $job->total_estimate ?? 0 ), (int) ( $job->cursor_offset ?? 0 ) );
		$scaled = max( 600, min( 7200, (int) ceil( $total / 40 ) ) );
		return max( 600, min( 7200, (int) apply_filters( 'sheetsync_stale_job_close_seconds', $scaled, $job ) ) );
	}
}

if ( ! function_exists( 'sheetsync_job_progress_numbers' ) ) {
	/**
	 * Display-safe export progress (map-backed done count, capped at total).
	 *
	 * @return array{done: int, total: int, pct: int|null}
	 */
	function sheetsync_job_progress_numbers( object $job ): array {
		$connection_id = (int) ( $job->connection_id ?? 0 );
		$direction     = (string) ( $job->direction ?? '' );
		$phase         = (string) ( $job->phase ?? '' );
		$done          = (int) ( $job->processed_count ?? 0 );
		$total         = (int) ( $job->total_estimate ?? 0 );

		// Sheet → WooCommerce pull: show rows scanned, not export map count.
		if ( 'pull' === $direction || ( 'two_way' === $direction && 'pull' === $phase ) ) {
			$scanned = max(
				(int) ( $job->cursor_offset ?? 0 ),
				(int) ( $job->processed_count ?? 0 ) + (int) ( $job->skipped_count ?? 0 )
			);
			if ( $scanned > 0 ) {
				$done = $scanned;
			}
			if ( $total <= 0 && $connection_id > 0 ) {
				if ( function_exists( 'sheetsync_connection_row_breakdown' ) ) {
					$breakdown = sheetsync_connection_row_breakdown( $connection_id, 'import' );
					$total     = (int) ( $breakdown['sheet_rows'] ?? 0 );
				}
				if ( $total <= 0 && class_exists( 'SheetSync_Sync_Engine', false ) && function_exists( 'sheetsync_estimate_sheet_data_rows' ) ) {
					$conn = SheetSync_Sync_Engine::get_connection( $connection_id );
					if ( $conn ) {
						$total = sheetsync_estimate_sheet_data_rows( $conn, false );
					}
				}
				if ( $total <= 0 && class_exists( 'SheetSync_Product_Map_Repository', false ) ) {
					$total = ( new SheetSync_Product_Map_Repository() )->count_for_connection( $connection_id );
				}
			}
		}

		if ( $total > 0 ) {
			$total = max( $total, $done );
			$done  = min( $done, $total );
			$pct   = min( 100, (int) round( ( $done / $total ) * 100 ) );
		} else {
			$pct = null;
		}

		return array(
			'done'  => $done,
			'total' => $total,
			'pct'   => $pct,
		);
	}
}

if ( ! function_exists( 'sheetsync_estimate_job_eta_minutes' ) ) {
	/**
	 * Rough ETA for large background sync jobs (conservative — API quota may add delay).
	 */
	function sheetsync_estimate_job_eta_minutes( object $job ): ?int {
		if ( ! function_exists( 'sheetsync_job_progress_numbers' ) ) {
			return null;
		}

		$progress  = sheetsync_job_progress_numbers( $job );
		$total     = (int) ( $progress['total'] ?? 0 );
		$done      = (int) ( $progress['done'] ?? 0 );
		$remaining = max( 0, $total - $done );

		if ( $remaining <= 0 ) {
			return null;
		}

		$direction = (string) ( $job->direction ?? '' );
		$phase     = (string) ( $job->phase ?? '' );

		if ( in_array( $direction, array( 'bootstrap', 'push' ), true )
			|| ( 'two_way' === $direction && 'push' === $phase ) ) {
			$rows_per_min = (int) apply_filters( 'sheetsync_eta_export_rows_per_minute', 55, $job );
		} elseif ( 'pull' === $direction || ( 'two_way' === $direction && 'pull' === $phase ) ) {
			$rows_per_min = (int) apply_filters( 'sheetsync_eta_pull_rows_per_minute', 130, $job );
		} elseif ( 'two_way' === $direction ) {
			$rows_per_min = (int) apply_filters( 'sheetsync_eta_two_way_rows_per_minute', 45, $job );
		} else {
			$rows_per_min = (int) apply_filters( 'sheetsync_eta_default_rows_per_minute', 90, $job );
		}

		$rows_per_min = max( 10, $rows_per_min );

		return max( 1, (int) ceil( $remaining / $rows_per_min ) );
	}
}

if ( ! function_exists( 'sheetsync_human_phase_label' ) ) {
	/**
	 * Merchant-friendly label for the current job phase.
	 */
	function sheetsync_human_phase_label( object $job ): string {
		$phase     = (string) ( $job->phase ?? '' );
		$direction = (string) ( $job->direction ?? '' );

		if ( 'finalize' === $phase ) {
			return __( 'Finishing up (headers & styling)', 'sheetsync-for-woocommerce' );
		}
		if ( 'pull' === $phase || 'pull' === $direction ) {
			return __( 'Updating WooCommerce from sheet', 'sheetsync-for-woocommerce' );
		}
		if ( 'push' === $phase || in_array( $direction, array( 'push', 'bootstrap' ), true ) ) {
			return __( 'Writing products to sheet', 'sheetsync-for-woocommerce' );
		}
		if ( str_starts_with( $phase, 'order_' ) || str_starts_with( $direction, 'order_' ) ) {
			return __( 'Syncing orders', 'sheetsync-for-woocommerce' );
		}
		if ( 'init' === $phase || '' === $phase ) {
			return __( 'Starting sync', 'sheetsync-for-woocommerce' );
		}

		return __( 'Processing', 'sheetsync-for-woocommerce' );
	}
}

if ( ! function_exists( 'sheetsync_job_rest_payload' ) ) {
	/**
	 * Normalized job payload for REST polling (progress + ETA).
	 *
	 * @return array<string, mixed>
	 */
	function sheetsync_job_rest_payload( object $job ): array {
		$progress = function_exists( 'sheetsync_job_progress_numbers' )
			? sheetsync_job_progress_numbers( $job )
			: array(
				'done'  => (int) ( $job->processed_count ?? 0 ),
				'total' => (int) ( $job->total_estimate ?? 0 ),
				'pct'   => null,
			);

		$pct = $progress['pct'];
		if ( in_array( (string) ( $job->status ?? '' ), array( 'completed', 'failed' ), true ) ) {
			$pct = 100;
		} elseif ( 'running' === ( $job->status ?? '' ) && null === $pct ) {
			$pct = 0;
		}

		$eta = function_exists( 'sheetsync_estimate_job_eta_minutes' )
			? sheetsync_estimate_job_eta_minutes( $job )
			: null;

		$scheduler_degraded = false;
		if ( function_exists( 'sheetsync_get_action_scheduler_health' ) ) {
			$scheduler_degraded = ! ( sheetsync_get_action_scheduler_health()['ok'] ?? true );
		}
		if ( $scheduler_degraded && null !== $eta && $eta > 0 ) {
			$eta = max( $eta, (int) ceil( $eta * 2.2 ) );
		}

		return array(
			'id'              => (int) ( $job->id ?? 0 ),
			'connection_id'   => (int) ( $job->connection_id ?? 0 ),
			'status'          => (string) ( $job->status ?? '' ),
			'phase'           => (string) ( $job->phase ?? '' ),
			'phase_label'     => function_exists( 'sheetsync_human_phase_label' )
				? sheetsync_human_phase_label( $job )
				: (string) ( $job->phase ?? '' ),
			'direction'       => (string) ( $job->direction ?? '' ),
			'mode'            => (string) ( $job->mode ?? '' ),
			'cursor_offset'   => (int) ( $job->cursor_offset ?? 0 ),
			'processed_count' => (int) ( $progress['done'] ?? 0 ),
			'skipped_count'   => (int) ( $job->skipped_count ?? 0 ),
			'error_count'     => (int) ( $job->error_count ?? 0 ),
			'last_error'      => $job->last_error ?? null,
			'total_estimate'  => (int) ( $progress['total'] ?? 0 ),
			'progress_pct'    => $pct,
			'eta_minutes'     => $eta,
			'updated_count'   => (int) ( $job->processed_count ?? 0 ),
			'scheduler_degraded' => $scheduler_degraded,
			'requires_tab_open'  => $scheduler_degraded
				&& in_array( (string) ( $job->status ?? '' ), array( 'pending', 'running' ), true ),
		);
	}
}

if ( ! function_exists( 'sheetsync_connection_sync_status_html' ) ) {
	/**
	 * Human-readable sync status for connection cards (list / health).
	 */
	function sheetsync_connection_sync_status_html( int $connection_id, ?string $last_sync_at ): string {
		if ( class_exists( 'SheetSync_Job_Repository', false ) ) {
			$running = ( new SheetSync_Job_Repository() )->get_running_for_connection( $connection_id );
			if ( $running ) {
				$progress = sheetsync_job_progress_numbers( $running );
				$done     = (int) $progress['done'];
				$total    = (int) $progress['total'];
				if ( $total > 0 ) {
					return sprintf(
						/* translators: 1: rows done, 2: total rows */
						esc_html__( 'Sync in progress: %1$d / %2$d rows', 'sheetsync-for-woocommerce' ),
						$done,
						$total
					);
				}
				return esc_html__( 'Sync in progress…', 'sheetsync-for-woocommerce' );
			}
		}

		if ( $last_sync_at ) {
			return esc_html( human_time_diff( strtotime( $last_sync_at ), time() ) . ' ' . __( 'ago', 'sheetsync-for-woocommerce' ) );
		}

		return '<em>' . esc_html__( 'Never synced', 'sheetsync-for-woocommerce' ) . '</em>';
	}
}

if ( ! function_exists( 'sheetsync_count_all_conflicts' ) ) {
	/**
	 * Total queued two-way conflicts across all product connections.
	 */
	function sheetsync_count_all_conflicts(): int {
		if ( ! class_exists( 'SheetSync_Product_Map_Repository', false ) ) {
			return 0;
		}
		global $wpdb;
		$table = SheetSync_Schema::table( 'product_map' );
		return (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			"SELECT COUNT(*) FROM {$table} WHERE sync_status = 'conflict'"
		);
	}
}

if ( ! function_exists( 'sheetsync_list_all_conflicts' ) ) {
	/**
	 * @return object[]
	 */
	function sheetsync_list_all_conflicts( int $limit = 50, int $offset = 0 ): array {
		if ( ! class_exists( 'SheetSync_Product_Map_Repository', false ) ) {
			return array();
		}
		global $wpdb;
		$limit   = max( 1, min( 250, $limit ) );
		$offset  = max( 0, $offset );
		$map_tbl = SheetSync_Schema::table( 'product_map' );
		$conn_tbl = $wpdb->prefix . 'sheetsync_connections';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT pm.*, c.name AS connection_name
				FROM {$map_tbl} pm
				INNER JOIN {$conn_tbl} c ON c.id = pm.connection_id
				WHERE pm.sync_status = 'conflict'
				ORDER BY pm.id DESC
				LIMIT %d OFFSET %d",
				$limit,
				$offset
			)
		) ?: array();
	}
}

if ( ! function_exists( 'sheetsync_orchestrator_rest_url' ) ) {
	function sheetsync_orchestrator_rest_url( int $connection_id ): string {
		return rest_url( 'sheetsync/v1/connections/' . $connection_id . '/sync' );
	}
}

if ( ! function_exists( 'sheetsync_job_action_hooks' ) ) {
	/**
	 * Action Scheduler hooks used for sync jobs.
	 *
	 * @return string[]
	 */
	function sheetsync_job_action_hooks(): array {
		return array( 'sheetsync_run_job', 'sheetsync_batch_push', 'sheetsync_batch_pull' );
	}
}

if ( ! function_exists( 'sheetsync_job_has_scheduled_action' ) ) {
	/**
	 * True when an Action Scheduler task for this job is already queued.
	 */
	function sheetsync_job_has_scheduled_action( int $job_id ): bool {
		if ( ! function_exists( 'as_next_scheduled_action' ) ) {
			return false;
		}
		foreach ( sheetsync_job_action_hooks() as $hook ) {
			if ( as_next_scheduled_action( $hook, array( 'job_id' => $job_id ), 'sheetsync' ) ) {
				return true;
			}
		}
		return false;
	}
}

if ( ! function_exists( 'sheetsync_reschedule_stuck_job' ) ) {
	/**
	 * Re-queue a job when sync_jobs is pending but Action Scheduler never picked it up.
	 */
	function sheetsync_reschedule_stuck_job( int $job_id, int $delay = 0 ): bool {
		if ( $job_id < 1 || ! function_exists( 'sheetsync_schedule_job_action' ) ) {
			return false;
		}
		if ( sheetsync_job_has_scheduled_action( $job_id ) ) {
			return false;
		}
		sheetsync_schedule_job_action( $job_id, 'sheetsync_run_job', max( 0, $delay ) );
		return true;
	}
}

if ( ! function_exists( 'sheetsync_kick_background_queue' ) ) {
	/**
	 * Run pending SheetSync Action Scheduler tasks immediately (manual sync / admin).
	 */
	function sheetsync_kick_background_queue( int $max_seconds = 12 ): void {
		if ( ! function_exists( 'as_get_scheduled_actions' ) ) {
			return;
		}

		$pending = as_get_scheduled_actions(
			array(
				'hook'     => sheetsync_job_action_hooks(),
				'status'   => 'pending',
				'group'    => 'sheetsync',
				'per_page' => 5,
			),
			'ids'
		);

		if ( empty( $pending ) ) {
			return;
		}

		if ( class_exists( 'ActionScheduler_QueueRunner', false ) ) {
			try {
				ActionScheduler_QueueRunner::instance()->run( max( 3, $max_seconds ) );
			} catch ( Throwable $e ) {
				// Non-fatal — WP-Cron may pick up later.
			}
		}
	}
}

if ( ! function_exists( 'sheetsync_acquire_job_mutex' ) ) {
	/**
	 * Prevent concurrent Action Scheduler ticks for the same job_id.
	 */
	function sheetsync_acquire_job_mutex( int $job_id, int $ttl_seconds = 120 ): bool {
		if ( $job_id < 1 ) {
			return false;
		}
		$key = 'sheetsync_job_mutex_' . $job_id;
		$ttl = max( 30, $ttl_seconds );

		// FIX Major: wp_cache_add() against WordPress's default non-persistent object
		// cache is just a per-process PHP array — it "succeeds" for every new process, so
		// on any site without a persistent cache backend (Redis/Memcached/APCu) this
		// fast path returned true for virtually every concurrent Action Scheduler tick,
		// and the real atomic add_option() guard below was never reached, i.e. no real
		// mutual exclusion. Only trust it once a persistent cache is actually in use.
		//
		// FIX Major (follow-up): the cache path may only be used as a fast *rejection* —
		// treating a successful wp_cache_add() as the acquired lock let a second process
		// whose cache add failed fall through to the option path, claim the (never
		// written) option, and hold the "mutex" alongside the cache winner. The option
		// below is the single source of truth; the cache entry just short-circuits the
		// common contended case without a DB round-trip.
		$cache_claimed = false;
		if ( wp_using_ext_object_cache() ) {
			if ( ! wp_cache_add( $key, 1, 'sheetsync', $ttl ) ) {
				return false;
			}
			$cache_claimed = true;
		}

		$opt_key = '_sheetsync_jm_' . $job_id;
		$now     = time();
		$held    = get_option( $opt_key );
		if ( is_string( $held ) && $held !== '' && ( $now - (int) $held ) < $ttl ) {
			if ( $cache_claimed ) {
				wp_cache_delete( $key, 'sheetsync' );
			}
			return false;
		}
		if ( false !== $held ) {
			delete_option( $opt_key );
		}
		if ( add_option( $opt_key, (string) $now, '', 'no' ) ) {
			return true;
		}

		if ( $cache_claimed ) {
			wp_cache_delete( $key, 'sheetsync' );
		}
		return false;
	}
}

if ( ! function_exists( 'sheetsync_acquire_token_refresh_lock' ) ) {
	/**
	 * FIX Minor: neither Google_Auth nor Google_OAuth's get_access_token() had any
	 * locking around the actual token-refresh network call — two concurrent requests
	 * that both see an expired/missing cached token both hit Google's token endpoint at
	 * once. Short-lived mutex so the loser waits briefly for the winner's freshly-cached
	 * token instead of also making its own redundant refresh call. Same
	 * wp_using_ext_object_cache()-gated pattern as sheetsync_acquire_job_mutex() (a bare
	 * wp_cache_add() on the default non-persistent cache "succeeds" for every new
	 * process and provides no real exclusion).
	 */
	function sheetsync_acquire_token_refresh_lock( string $key, int $ttl_seconds = 15 ): bool {
		$ttl = max( 5, $ttl_seconds );
		// Same two-layer pattern as sheetsync_acquire_job_mutex(): the cache entry is
		// only a fast rejection for the contended case — a successful wp_cache_add()
		// must still claim the authoritative option below, otherwise the cache winner
		// and an option claimant can hold the lock simultaneously.
		$cache_claimed = false;
		if ( wp_using_ext_object_cache() ) {
			if ( ! wp_cache_add( $key, 1, 'sheetsync', $ttl ) ) {
				return false;
			}
			$cache_claimed = true;
		}

		$opt_key = '_sheetsync_trl_' . md5( $key );
		$now     = time();
		$held    = get_option( $opt_key );
		if ( is_string( $held ) && $held !== '' && ( $now - (int) $held ) < $ttl ) {
			if ( $cache_claimed ) {
				wp_cache_delete( $key, 'sheetsync' );
			}
			return false;
		}
		if ( false !== $held ) {
			delete_option( $opt_key );
		}
		if ( add_option( $opt_key, (string) $now, '', 'no' ) ) {
			return true;
		}
		if ( $cache_claimed ) {
			wp_cache_delete( $key, 'sheetsync' );
		}
		return false;
	}
}

if ( ! function_exists( 'sheetsync_release_token_refresh_lock' ) ) {
	function sheetsync_release_token_refresh_lock( string $key ): void {
		if ( wp_using_ext_object_cache() ) {
			wp_cache_delete( $key, 'sheetsync' );
		}
		delete_option( '_sheetsync_trl_' . md5( $key ) );
	}
}

if ( ! function_exists( 'sheetsync_release_job_mutex' ) ) {
	function sheetsync_release_job_mutex( int $job_id ): void {
		if ( $job_id < 1 ) {
			return;
		}
		$key = 'sheetsync_job_mutex_' . $job_id;
		wp_cache_delete( $key, 'sheetsync' );
		delete_transient( $key );
		delete_option( '_sheetsync_jm_' . $job_id );
	}
}

if ( ! function_exists( 'sheetsync_bulk_import_lock_key' ) ) {
	function sheetsync_bulk_import_lock_key( int $connection_id ): string {
		return 'sheetsync_bulk_import_' . max( 0, $connection_id );
	}
}

if ( ! function_exists( 'sheetsync_acquire_bulk_import_session' ) ) {
	/**
	 * Prevent concurrent multi-batch AJAX imports for the same connection.
	 *
	 * @return array{ok: bool, session_id: string}
	 */
	function sheetsync_acquire_bulk_import_session( int $connection_id, string $session_id, bool $is_first_batch ): array {
		if ( $connection_id < 1 ) {
			return array(
				'ok'         => false,
				'session_id' => '',
			);
		}
		$key = sheetsync_bulk_import_lock_key( $connection_id );
		if ( $is_first_batch ) {
			$opt_key    = '_sheetsync_bi_' . $connection_id;
			$session_id = $session_id !== '' ? $session_id : wp_generate_uuid4();
			if ( ! add_option( $opt_key, $session_id, '', 'no' ) ) {
				$existing = get_option( $opt_key );
				if ( is_string( $existing ) && $existing !== '' ) {
					return array(
						'ok'         => false,
						'session_id' => '',
					);
				}
				delete_option( $opt_key );
				if ( ! add_option( $opt_key, $session_id, '', 'no' ) ) {
					return array(
						'ok'         => false,
						'session_id' => '',
					);
				}
			}
			set_transient( $key, $session_id, HOUR_IN_SECONDS );
			return array(
				'ok'         => true,
				'session_id' => $session_id,
			);
		}
		if ( $session_id === '' ) {
			return array(
				'ok'         => false,
				'session_id' => '',
			);
		}
		$stored = get_transient( $key );
		if ( ! is_string( $stored ) || ! hash_equals( $stored, $session_id ) ) {
			return array(
				'ok'         => false,
				'session_id' => $session_id,
			);
		}
		set_transient( $key, $session_id, HOUR_IN_SECONDS );
		return array(
			'ok'         => true,
			'session_id' => $session_id,
		);
	}
}

if ( ! function_exists( 'sheetsync_release_bulk_import_session' ) ) {
	function sheetsync_release_bulk_import_session( int $connection_id ): void {
		if ( $connection_id < 1 ) {
			return;
		}
		delete_transient( sheetsync_bulk_import_lock_key( $connection_id ) );
		delete_option( '_sheetsync_bi_' . $connection_id );
	}
}

if ( ! function_exists( 'sheetsync_is_bulk_import_active' ) ) {
	/**
	 * True when a multi-batch AJAX import holds the connection.
	 */
	function sheetsync_is_bulk_import_active( int $connection_id ): bool {
		if ( $connection_id < 1 ) {
			return false;
		}
		$stored = get_transient( sheetsync_bulk_import_lock_key( $connection_id ) );
		return is_string( $stored ) && $stored !== '';
	}
}

if ( ! function_exists( 'sheetsync_bulk_export_lock_key' ) ) {
	function sheetsync_bulk_export_lock_key( int $connection_id ): string {
		return 'sheetsync_bulk_export_' . max( 0, $connection_id );
	}
}

if ( ! function_exists( 'sheetsync_acquire_bulk_export_session' ) ) {
	/**
	 * FIX Major: bulk import already guarded concurrent multi-batch AJAX runs for the
	 * same connection (sheetsync_acquire_bulk_import_session(), atomic add_option() claim
	 * on the first batch). Bulk export had no equivalent — two concurrent export requests
	 * for the same connection (double-click, two admin tabs, a retried AJAX call racing
	 * the original) could both resolve the same stale resume cursor and write overlapping
	 * sheet ranges / race on product_map upserts. Mirrors the import lock's atomicity
	 * without needing a client-supplied session id, since export batches are already
	 * self-identifying via $init_batch (empty cursor + start_row <= 0).
	 */
	function sheetsync_acquire_bulk_export_session( int $connection_id, bool $is_first_batch ): bool {
		if ( $connection_id < 1 ) {
			return false;
		}
		$key = sheetsync_bulk_export_lock_key( $connection_id );

		if ( $is_first_batch ) {
			$opt_key = '_sheetsync_be_' . $connection_id;
			$now     = time();
			if ( ! add_option( $opt_key, (string) $now, '', 'no' ) ) {
				$held = get_option( $opt_key );
				if ( is_string( $held ) && $held !== '' && ( $now - (int) $held ) < HOUR_IN_SECONDS ) {
					return false;
				}
				delete_option( $opt_key );
				if ( ! add_option( $opt_key, (string) $now, '', 'no' ) ) {
					return false;
				}
			}
			set_transient( $key, 1, HOUR_IN_SECONDS );
			return true;
		}

		// Continuing batch: only proceed if a session is still actually held (extend TTL).
		if ( false === get_transient( $key ) ) {
			return false;
		}
		set_transient( $key, 1, HOUR_IN_SECONDS );
		return true;
	}
}

if ( ! function_exists( 'sheetsync_release_bulk_export_session' ) ) {
	function sheetsync_release_bulk_export_session( int $connection_id ): void {
		if ( $connection_id < 1 ) {
			return;
		}
		delete_transient( sheetsync_bulk_export_lock_key( $connection_id ) );
		delete_option( '_sheetsync_be_' . $connection_id );
	}
}

if ( ! function_exists( 'sheetsync_schedule_job_action' ) ) {
	/**
	 * Schedule an Action Scheduler job (inline immediately when draining manual sync).
	 */
	function sheetsync_schedule_job_action( int $job_id, string $hook, int $delay = 0 ): void {
		$args = array( 'job_id' => $job_id );

		if ( sheetsync_is_inline_job_drain() ) {
			do_action( $hook, $job_id );
			return;
		}

		if ( function_exists( 'as_schedule_single_action' ) ) {
			if ( in_array( $hook, sheetsync_job_action_hooks(), true )
				&& function_exists( 'sheetsync_job_has_scheduled_action' )
				&& sheetsync_job_has_scheduled_action( $job_id ) ) {
				return;
			}
			if ( as_next_scheduled_action( $hook, $args, 'sheetsync' ) ) {
				return;
			}
			$delay = max( $delay, (int) apply_filters( 'sheetsync_job_schedule_delay_seconds', 0 ) );
			as_schedule_single_action( time() + $delay, $hook, $args, 'sheetsync' );
			return;
		}
		if ( function_exists( 'as_enqueue_async_action' ) ) {
			if ( in_array( $hook, sheetsync_job_action_hooks(), true )
				&& function_exists( 'sheetsync_job_has_scheduled_action' )
				&& sheetsync_job_has_scheduled_action( $job_id ) ) {
				return;
			}
			as_enqueue_async_action( $hook, $args, 'sheetsync' );
			return;
		}
		do_action( $hook, $job_id );
	}
}

if ( ! function_exists( 'sheetsync_process_job_inline' ) ) {
	/**
	 * Run job phases in the current request (manual sync) so push runs without waiting for cron.
	 */
	function sheetsync_process_job_inline( int $job_id, int $max_seconds = 28 ): void {
		if ( ! class_exists( 'SheetSync_Job_Runner', false ) ) {
			return;
		}

		add_filter( 'sheetsync_inline_job_drain', '__return_true', 99 );
		add_filter( 'sheetsync_skip_per_batch_cell_clip', '__return_true', 99 );

		$runner   = new SheetSync_Job_Runner();
		$repo     = new SheetSync_Job_Repository();
		$deadline = time() + $max_seconds;
		$loops    = 0;
		$default_loops = class_exists( 'SheetSync_Host_Profile', false )
			? SheetSync_Host_Profile::inline_drain_max_loops()
			: 10;
		$max_loops = max( 1, (int) apply_filters( 'sheetsync_inline_job_max_loops', $default_loops ) );

		while ( time() < $deadline && $loops < $max_loops ) {
			++$loops;
			$job = $repo->get( $job_id );
			if ( ! $job || in_array( $job->status, array( 'completed', 'failed', 'cancelled' ), true ) ) {
				break;
			}
			$runner->tick( $job_id );
		}

		remove_filter( 'sheetsync_skip_per_batch_cell_clip', '__return_true', 99 );
		remove_filter( 'sheetsync_inline_job_drain', '__return_true', 99 );
	}
}

if ( ! function_exists( 'sheetsync_deferred_push_coalesce_seconds' ) ) {
	/**
	 * Minimum wait before flushing auto-on-save product pushes (coalesces rapid edits).
	 */
	function sheetsync_deferred_push_coalesce_seconds(): int {
		return max( 5, (int) apply_filters( 'sheetsync_deferred_push_coalesce_seconds', 30 ) );
	}
}

if ( ! function_exists( 'sheetsync_schedule_deferred_push' ) ) {
	/**
	 * Schedule or extend debounced product push for a connection.
	 *
	 * @param bool $coalesce When true, reset the timer (auto-on-save). When false, schedule only if none pending.
	 */
	function sheetsync_schedule_deferred_push( int $connection_id, int $delay_seconds, bool $coalesce = false ): void {
		if ( $connection_id < 1 || ! function_exists( 'as_schedule_single_action' ) ) {
			return;
		}

		$delay  = max( 1, $delay_seconds );
		$run_at = time() + $delay;

		if ( $coalesce && function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( 'sheetsync_deferred_push', array( $connection_id ), 'sheetsync' );
		} elseif ( function_exists( 'as_next_scheduled_action' )
			&& as_next_scheduled_action( 'sheetsync_deferred_push', array( $connection_id ), 'sheetsync' ) ) {
			return;
		}

		as_schedule_single_action(
			$run_at,
			'sheetsync_deferred_push',
			array( $connection_id ),
			'sheetsync'
		);
	}
}

if ( ! function_exists( 'sheetsync_mark_product_dirty' ) ) {
	/**
	 * FIX Major (lost updates under concurrency): previously a get_transient() /
	 * set_transient() read-modify-write on a shared per-connection blob — two concurrent
	 * callers marking different products could race and one write would silently clobber
	 * the other. INSERT...ON DUPLICATE KEY UPDATE against the PRIMARY KEY
	 * (connection_id, product_id) is atomic at the DB engine level regardless of
	 * concurrent callers, matching the pattern already used for sheetsync_rate_limits.
	 */
	function sheetsync_mark_product_dirty( int $connection_id, int $product_id ): void {
		if ( $product_id < 1 || $connection_id < 1 ) {
			return;
		}
		global $wpdb;
		$table = SheetSync_Schema::table( 'dirty_products' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
		$wpdb->query(
			$wpdb->prepare(
				"INSERT INTO {$table} (connection_id, product_id, marked_at) VALUES (%d, %d, %s)
				ON DUPLICATE KEY UPDATE marked_at = VALUES(marked_at)",
				$connection_id,
				$product_id,
				current_time( 'mysql', true )
			)
		);

		sheetsync_schedule_deferred_push(
			$connection_id,
			sheetsync_deferred_push_coalesce_seconds(),
			true
		);
	}
}

if ( ! function_exists( 'sheetsync_mark_products_dirty_bulk' ) ) {
	/**
	 * Bulk variant of sheetsync_mark_product_dirty() — one multi-row upsert per 500
	 * products instead of one query per product, and one deferred-push schedule call
	 * for the whole batch. Used when many products need re-pushing at once (e.g. every
	 * product in a renamed category — see sheetsync_handle_product_term_changed()).
	 *
	 * @param int[] $product_ids
	 */
	function sheetsync_mark_products_dirty_bulk( int $connection_id, array $product_ids ): void {
		$product_ids = array_values( array_unique( array_filter( array_map( 'intval', $product_ids ) ) ) );
		if ( $connection_id < 1 || empty( $product_ids ) ) {
			return;
		}
		global $wpdb;
		$table = SheetSync_Schema::table( 'dirty_products' );
		$now   = current_time( 'mysql', true );

		foreach ( array_chunk( $product_ids, 500 ) as $chunk ) {
			$values = array();
			$args   = array();
			foreach ( $chunk as $pid ) {
				$values[] = '(%d, %d, %s)';
				$args[]   = $connection_id;
				$args[]   = $pid;
				$args[]   = $now;
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
			$wpdb->query(
				$wpdb->prepare(
					"INSERT INTO {$table} (connection_id, product_id, marked_at) VALUES " . implode( ',', $values ) . '
					ON DUPLICATE KEY UPDATE marked_at = VALUES(marked_at)',
					$args
				)
			);
		}

		sheetsync_schedule_deferred_push(
			$connection_id,
			sheetsync_deferred_push_coalesce_seconds(),
			true
		);
	}
}

if ( ! function_exists( 'sheetsync_handle_product_term_changed' ) ) {
	/**
	 * FIX Major (missed trigger): renaming or deleting a product_cat/product_tag term
	 * doesn't touch any product's post_modified_gmt, so the incremental push scan
	 * (SheetSync_Push_To_Sheet_Service::get_modified_product_ids()) never picked up
	 * already-synced products whose category/tag name changed — the sheet kept showing
	 * the stale term name indefinitely. Mark every product currently in the term dirty
	 * so the next deferred push re-exports its current category/tag list.
	 *
	 * @param int[] $object_ids Pre-resolved post IDs — pass these on delete (the term
	 *                          relationships are gone by the time delete_term fires, so
	 *                          get_objects_in_term() would return nothing); omit to look
	 *                          them up via get_objects_in_term() (the rename case).
	 */
	function sheetsync_handle_product_term_changed( int $term_id, string $taxonomy, array $object_ids = array() ): void {
		if ( ! in_array( $taxonomy, array( 'product_cat', 'product_tag' ), true ) ) {
			return;
		}
		if ( empty( $object_ids ) ) {
			$found      = get_objects_in_term( $term_id, $taxonomy );
			$object_ids = is_array( $found ) ? $found : array();
		}
		$product_ids = array_values( array_unique( array_filter( array_map( 'intval', $object_ids ) ) ) );
		if ( empty( $product_ids )
			|| ! class_exists( 'SheetSync_Sync_Engine', false )
			|| ! function_exists( 'sheetsync_mark_products_dirty_bulk' )
			|| ! function_exists( 'sheetsync_connection_allows_push' )
		) {
			return;
		}

		// Cap per event so one admin request can't enqueue an unbounded number of rows
		// for a catalog-spanning category; a full/bootstrap export always re-exports
		// every term regardless, so this is a realtime-freshness bound, not a ceiling on
		// correctness.
		$product_ids = array_slice( $product_ids, 0, 2000 );

		foreach ( SheetSync_Sync_Engine::get_active_connections( 'products' ) as $conn ) {
			if ( sheetsync_connection_allows_push( $conn ) ) {
				sheetsync_mark_products_dirty_bulk( (int) $conn->id, $product_ids );
			}
		}
	}
}

if ( ! function_exists( 'sheetsync_handle_product_term_edited' ) ) {
	function sheetsync_handle_product_term_edited( int $term_id, int $tt_id, string $taxonomy ): void {
		sheetsync_handle_product_term_changed( $term_id, $taxonomy );
	}
}

if ( ! function_exists( 'sheetsync_handle_product_term_deleted' ) ) {
	/**
	 * @param mixed $deleted_term
	 * @param int[] $object_ids
	 */
	function sheetsync_handle_product_term_deleted( int $term_id, int $tt_id, string $taxonomy, $deleted_term, array $object_ids ): void {
		sheetsync_handle_product_term_changed( $term_id, $taxonomy, $object_ids );
	}
}

if ( ! function_exists( 'sheetsync_get_dirty_product_ids' ) ) {
	/**
	 * @return int[] Oldest-marked first, so a busy connection processes in FIFO order.
	 */
	function sheetsync_get_dirty_product_ids( int $connection_id, int $limit = 0 ): array {
		if ( $connection_id < 1 ) {
			return array();
		}
		global $wpdb;
		$table = SheetSync_Schema::table( 'dirty_products' );
		$sql   = "SELECT product_id FROM {$table} WHERE connection_id = %d ORDER BY marked_at ASC";
		$args  = array( $connection_id );
		if ( $limit > 0 ) {
			$sql   .= ' LIMIT %d';
			$args[] = $limit;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
		return array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( $sql, $args ) ) );
	}
}

if ( ! function_exists( 'sheetsync_count_dirty_products' ) ) {
	function sheetsync_count_dirty_products( int $connection_id ): int {
		if ( $connection_id < 1 ) {
			return 0;
		}
		global $wpdb;
		$table = SheetSync_Schema::table( 'dirty_products' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE connection_id = %d", $connection_id ) );
	}
}

if ( ! function_exists( 'sheetsync_clear_dirty_products' ) ) {
	/**
	 * Remove specific product IDs from the dirty queue once successfully pushed. Only
	 * ever deletes rows this call explicitly names — never a blind "clear everything I
	 * saw a moment ago", so a product marked dirty by a concurrent caller mid-batch is
	 * left untouched and picked up on the next tick instead of being silently lost.
	 *
	 * @param int[] $product_ids
	 */
	function sheetsync_clear_dirty_products( int $connection_id, array $product_ids ): void {
		$product_ids = array_values( array_unique( array_filter( array_map( 'intval', $product_ids ) ) ) );
		if ( $connection_id < 1 || empty( $product_ids ) ) {
			return;
		}
		global $wpdb;
		$table        = SheetSync_Schema::table( 'dirty_products' );
		$placeholders = implode( ',', array_fill( 0, count( $product_ids ), '%d' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$table} WHERE connection_id = %d AND product_id IN ({$placeholders})",
				array_merge( array( $connection_id ), $product_ids )
			)
		);
	}
}

if ( ! function_exists( 'sheetsync_clear_all_dirty_products' ) ) {
	function sheetsync_clear_all_dirty_products( int $connection_id ): void {
		if ( $connection_id < 1 ) {
			return;
		}
		global $wpdb;
		$table = SheetSync_Schema::table( 'dirty_products' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE connection_id = %d", $connection_id ) );
	}
}

if ( ! function_exists( 'sheetsync_deferred_order_push_coalesce_seconds' ) ) {
	function sheetsync_deferred_order_push_coalesce_seconds(): int {
		return max( 5, (int) apply_filters( 'sheetsync_deferred_order_push_coalesce_seconds', 15 ) );
	}
}

if ( ! function_exists( 'sheetsync_should_defer_order_push' ) ) {
	/**
	 * Whether WC→Sheet order hooks should queue instead of calling Google inline (checkout latency).
	 */
	function sheetsync_should_defer_order_push(): bool {
		if ( defined( 'SHEETSYNC_BG_SYNC' ) && SHEETSYNC_BG_SYNC ) {
			return false;
		}
		if ( defined( 'SHEETSYNC_ORDER_PUSH_INLINE' ) && SHEETSYNC_ORDER_PUSH_INLINE ) {
			return false;
		}
		return (bool) apply_filters( 'sheetsync_defer_order_push', true );
	}
}

if ( ! function_exists( 'sheetsync_schedule_deferred_order_push' ) ) {
	function sheetsync_schedule_deferred_order_push( int $delay_seconds, bool $coalesce = false ): void {
		if ( ! function_exists( 'as_schedule_single_action' ) ) {
			return;
		}

		$delay  = max( 1, $delay_seconds );
		$run_at = time() + $delay;

		if ( $coalesce && function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( 'sheetsync_deferred_order_push', array(), 'sheetsync' );
		} elseif ( function_exists( 'as_next_scheduled_action' )
			&& as_next_scheduled_action( 'sheetsync_deferred_order_push', array(), 'sheetsync' ) ) {
			return;
		}

		as_schedule_single_action( $run_at, 'sheetsync_deferred_order_push', array(), 'sheetsync' );
	}
}

if ( ! function_exists( 'sheetsync_mark_order_dirty' ) ) {
	function sheetsync_mark_order_dirty( int $order_id ): void {
		if ( $order_id < 1 ) {
			return;
		}
		$key   = 'sheetsync_dirty_orders';
		$dirty = get_transient( $key );
		if ( ! is_array( $dirty ) ) {
			$dirty = array();
		}
		$dirty[ $order_id ] = time();
		set_transient( $key, $dirty, 15 * MINUTE_IN_SECONDS );

		sheetsync_schedule_deferred_order_push(
			sheetsync_deferred_order_push_coalesce_seconds(),
			true
		);
	}
}

if ( ! function_exists( 'sheetsync_external_cron_product_map_threshold' ) ) {
	/**
	 * product_map row count at which Background Cron is recommended (medium stores).
	 */
	function sheetsync_external_cron_product_map_threshold(): int {
		return max( 100, (int) apply_filters( 'sheetsync_external_cron_product_map_threshold', 500 ) );
	}
}

if ( ! function_exists( 'sheetsync_connection_product_map_count' ) ) {
	function sheetsync_connection_product_map_count( int $connection_id ): int {
		if ( $connection_id < 1 || ! class_exists( 'SheetSync_Product_Map_Repository', false ) ) {
			return 0;
		}
		return ( new SheetSync_Product_Map_Repository() )->count_for_connection( $connection_id );
	}
}

if ( ! function_exists( 'sheetsync_media_queue_always_threshold' ) ) {
	function sheetsync_media_queue_always_threshold(): int {
		return max( 1, (int) apply_filters( 'sheetsync_media_queue_always_threshold', 50 ) );
	}
}

if ( ! function_exists( 'sheetsync_google_spreadsheet_cell_hard_limit' ) ) {
	function sheetsync_google_spreadsheet_cell_hard_limit(): int {
		return max( 1000000, (int) apply_filters( 'sheetsync_google_spreadsheet_cell_hard_limit', 10000000 ) );
	}
}

if ( ! function_exists( 'sheetsync_connection_mapped_column_count' ) ) {
	function sheetsync_connection_mapped_column_count( int $connection_id ): int {
		if ( $connection_id < 1 || ! class_exists( 'SheetSync_Field_Mapper', false ) ) {
			return 0;
		}
		$maps  = SheetSync_Field_Mapper::get_maps( $connection_id );
		$count = 0;
		foreach ( (array) $maps as $map ) {
			if ( ! empty( $map['sheet_column'] ) ) {
				++$count;
			}
		}
		return max( 1, $count );
	}
}

if ( ! function_exists( 'sheetsync_estimate_connection_cell_count' ) ) {
	function sheetsync_estimate_connection_cell_count( int $connection_id, int $row_count = 0 ): int {
		if ( $row_count <= 0 && function_exists( 'sheetsync_connection_row_breakdown' ) ) {
			$breakdown = sheetsync_connection_row_breakdown( $connection_id, 'export' );
			$row_count = (int) ( $breakdown['sheet_rows'] ?? 0 );
		}
		return max( 0, $row_count ) * sheetsync_connection_mapped_column_count( $connection_id );
	}
}

if ( ! function_exists( 'sheetsync_recommended_connection_row_limit' ) ) {
	function sheetsync_recommended_connection_row_limit(): int {
		return max( 5000, (int) apply_filters( 'sheetsync_recommended_connection_row_limit', 25000 ) );
	}
}

if ( ! function_exists( 'sheetsync_connection_scale_warnings' ) ) {
	/**
	 * Scalability warnings for admin UI and sync gates.
	 *
	 * @return list<array{level: string, code: string, message: string}>
	 */
	function sheetsync_connection_scale_warnings( int $connection_id, bool $is_orders = false ): array {
		if ( $connection_id < 1 ) {
			return array();
		}

		$warnings   = array();
		$row_count  = 0;
		$col_count  = 0;
		$cell_count = 0;

		if ( $is_orders && class_exists( 'SheetSync_Order_Sync', false ) && class_exists( 'SheetSync_Sync_Engine', false ) ) {
			$conn = SheetSync_Sync_Engine::get_connection( $connection_id );
			if ( $conn ) {
				$row_count = ( new SheetSync_Order_Sync() )->estimate_order_sync_row_count( $conn, 'order_pull' );
				$col_count = 12;
				$cell_count = $row_count * $col_count;
			}
		} else {
			$breakdown  = function_exists( 'sheetsync_connection_row_breakdown' )
				? sheetsync_connection_row_breakdown( $connection_id, 'export' )
				: array();
			$row_count  = (int) ( $breakdown['sheet_rows'] ?? 0 );
			$col_count  = sheetsync_connection_mapped_column_count( $connection_id );
			$cell_count = sheetsync_estimate_connection_cell_count( $connection_id, $row_count );
		}

		$hard_cells   = sheetsync_google_spreadsheet_cell_hard_limit();
		$split_limit  = sheetsync_recommended_connection_row_limit();
		$warn_rows    = (int) apply_filters( 'sheetsync_scale_warn_product_rows', 50000 );
		$warn_cols    = (int) apply_filters( 'sheetsync_scale_warn_mapped_columns', 30 );

		if ( ! $is_orders && $row_count >= $warn_rows && $col_count >= $warn_cols ) {
			$warnings[] = array(
				'level'   => 'warn',
				'code'    => 'large_cell_footprint',
				'message' => sprintf(
					/* translators: 1: product rows, 2: mapped columns, 3: estimated cells, 4: Google hard limit */
					__( '~%1$s rows × %2$d mapped columns ≈ %3$s cells. Google Sheets hard limit is %4$s cells — split into multiple connections before you approach the cap.', 'sheetsync-for-woocommerce' ),
					number_format_i18n( $row_count ),
					$col_count,
					number_format_i18n( $cell_count ),
					number_format_i18n( $hard_cells )
				),
			);
		}

		if ( $cell_count >= (int) ( $hard_cells * 0.85 ) ) {
			$warnings[] = array(
				'level'   => 'critical',
				'code'    => 'spreadsheet_cell_limit',
				'message' => sprintf(
					/* translators: 1: estimated cells, 2: Google hard limit */
					__( 'Estimated %1$s spreadsheet cells (limit %2$s). Create additional connections and map fewer columns per tab.', 'sheetsync-for-woocommerce' ),
					number_format_i18n( $cell_count ),
					number_format_i18n( $hard_cells )
				),
			);
		} elseif ( $cell_count >= (int) ( $hard_cells * 0.5 ) ) {
			$warnings[] = array(
				'level'   => 'warn',
				'code'    => 'spreadsheet_cell_limit',
				'message' => sprintf(
					/* translators: 1: estimated cells, 2: Google hard limit */
					__( 'Estimated %1$s cells used (Google limit %2$s). Plan to split this catalog across multiple sheet tabs/connections.', 'sheetsync-for-woocommerce' ),
					number_format_i18n( $cell_count ),
					number_format_i18n( $hard_cells )
				),
			);
		}

		if ( $row_count >= 100000 ) {
			$warnings[] = array(
				'level'   => 'warn',
				'code'    => 'catalog_100k',
				'message' => __( '100k+ rows: split across 2–4 connections by category and reduce mapped columns to stay within API quota and PHP memory.', 'sheetsync-for-woocommerce' ),
			);
		} elseif ( $row_count >= 50000 ) {
			$warnings[] = array(
				'level'   => 'warn',
				'code'    => 'catalog_50k',
				'message' => __( '50k+ rows: use Background Cron, keep image imports on the media queue, and prefer one connection per ~25k products.', 'sheetsync-for-woocommerce' ),
			);
		} elseif ( $row_count >= $split_limit ) {
			$warnings[] = array(
				'level'   => 'info',
				'code'    => 'catalog_25k',
				'message' => sprintf(
					/* translators: %d: recommended max rows per connection */
					__( '%d+ rows: consider splitting into multiple connections for faster bootstrap export and easier recovery.', 'sheetsync-for-woocommerce' ),
					number_format_i18n( $split_limit )
				),
			);
		}

		if ( $is_orders && $row_count >= (int) apply_filters( 'sheetsync_scale_warn_order_rows', 50000 ) ) {
			$warnings[] = array(
				'level'   => 'warn',
				'code'    => 'orders_large',
				'message' => __( 'Large order volume: use separate sheet tabs per status (already supported), Background Cron, and windowed pull — never load the full tab in one request.', 'sheetsync-for-woocommerce' ),
			);
		}

		return (array) apply_filters( 'sheetsync_connection_scale_warnings', $warnings, $connection_id, $is_orders, $row_count, $cell_count );
	}
}

if ( ! function_exists( 'sheetsync_log_retention_days' ) ) {
	function sheetsync_log_retention_days(): int {
		$settings = get_option( 'sheetsync_settings', array() );
		$days     = absint( $settings['log_retention_days'] ?? 90 );
		return max( 1, min( 365, $days ) );
	}
}

if ( ! function_exists( 'sheetsync_archive_old_logs' ) ) {
	/**
	 * Delete sync logs older than the configured retention period (daily cron).
	 *
	 * @return int Rows deleted.
	 */
	function sheetsync_archive_old_logs(): int {
		if ( ! class_exists( 'SheetSync_Logger', false ) ) {
			return 0;
		}
		return SheetSync_Logger::archive_old_logs();
	}
}

if ( ! function_exists( 'sheetsync_purge_old_sync_jobs' ) ) {
	/**
	 * FIX Performance: retention pass for sheetsync_sync_jobs — see
	 * SheetSync_Job_Repository::purge_finished_jobs() for why this exists.
	 *
	 * @return int Rows deleted.
	 */
	function sheetsync_purge_old_sync_jobs(): int {
		if ( ! class_exists( 'SheetSync_Job_Repository', false ) ) {
			return 0;
		}
		$days = max( 1, (int) apply_filters( 'sheetsync_sync_jobs_retention_days', 90 ) );
		return ( new SheetSync_Job_Repository() )->purge_finished_jobs( $days );
	}
}

if ( ! function_exists( 'sheetsync_sanitize_spreadsheet_cell' ) ) {
	/**
	 * FIX Security: neutralize a leading formula-trigger character before writing a value
	 * into a Google Sheets cell or a CSV export (CWE-1236 — CSV/spreadsheet formula
	 * injection). A customer can set billing name/address/note to e.g.
	 * `=HYPERLINK("http://evil.com","x")` at checkout; when the store owner opens the
	 * export in Excel or Google Sheets, the formula would otherwise execute. Prefixing with
	 * a single quote is the standard mitigation — both Excel and Sheets treat a leading `'`
	 * as "force this cell to plain text" and strip it from the displayed value.
	 *
	 * @param mixed $value
	 * @return mixed
	 */
	function sheetsync_sanitize_spreadsheet_cell( $value ) {
		if ( ! is_string( $value ) || '' === $value ) {
			return $value;
		}
		if ( in_array( $value[0], array( '=', '+', '-', '@', "\t", "\r" ), true ) ) {
			return "'" . $value;
		}
		return $value;
	}
}

if ( ! function_exists( 'sheetsync_format_money_for_sheet' ) ) {
	/**
	 * FIX Code-smell: identical logic was duplicated across three Pro dashboard classes
	 * (sales-dashboard, inventory-dashboard, bulk-order-export), each with their own private
	 * sheet_money() method. Consolidated here; each class's method now delegates to this.
	 */
	function sheetsync_format_money_for_sheet( float $amount ): string {
		$symbol = html_entity_decode( get_woocommerce_currency_symbol() );
		return $symbol . number_format( $amount, 2 );
	}
}

if ( ! function_exists( 'sheetsync_legacy_two_way_full_push' ) ) {
	function sheetsync_legacy_two_way_full_push(): bool {
		return (bool) get_option( 'sheetsync_legacy_two_way_full_push', false );
	}
}

if ( ! function_exists( 'sheetsync_connection_allows_push' ) ) {
	function sheetsync_connection_allows_push( object $conn ): bool {
		return in_array( (string) ( $conn->sync_direction ?? '' ), array( 'two_way', 'wc_to_sheets' ), true );
	}
}

if ( ! function_exists( 'sheetsync_connection_allows_pull' ) ) {
	function sheetsync_connection_allows_pull( object $conn ): bool {
		return in_array( (string) ( $conn->sync_direction ?? '' ), array( 'two_way', 'sheets_to_wc' ), true );
	}
}

if ( ! function_exists( 'sheetsync_is_sync_locked' ) ) {
	function sheetsync_is_sync_locked( int $connection_id ): bool {
		if ( ! class_exists( 'SheetSync_Sync_State_Repository', false ) ) {
			return false;
		}
		return ( new SheetSync_Sync_State_Repository() )->is_locked( $connection_id );
	}
}

if ( ! function_exists( 'sheetsync_realtime_sync_enabled' ) ) {
	function sheetsync_realtime_sync_enabled( int $connection_id ): bool {
		$auto_sync = get_option( 'sheetsync_auto_sync_settings', array() );
		return is_array( $auto_sync ) && ! empty( $auto_sync[ $connection_id ] );
	}
}

if ( ! function_exists( 'sheetsync_automatic_sync_option_key' ) ) {
	function sheetsync_automatic_sync_option_key( int $connection_id ): string {
		return 'sheetsync_automatic_sync_' . max( 0, $connection_id );
	}
}

if ( ! function_exists( 'sheetsync_automatic_sync_prefs_key' ) ) {
	function sheetsync_automatic_sync_prefs_key( int $connection_id ): string {
		return 'sheetsync_automatic_sync_prefs_' . max( 0, $connection_id );
	}
}

if ( ! function_exists( 'sheetsync_connection_pulls_from_sheet' ) ) {
	function sheetsync_connection_pulls_from_sheet( $connection ): bool {
		$direction = is_object( $connection ) ? (string) ( $connection->sync_direction ?? 'sheets_to_wc' ) : '';
		return in_array( $direction, array( 'sheets_to_wc', 'two_way' ), true );
	}
}

if ( ! function_exists( 'sheetsync_connection_pushes_to_sheet' ) ) {
	function sheetsync_connection_pushes_to_sheet( $connection ): bool {
		$direction = is_object( $connection ) ? (string) ( $connection->sync_direction ?? 'sheets_to_wc' ) : '';
		return in_array( $direction, array( 'wc_to_sheets', 'two_way' ), true );
	}
}

if ( ! function_exists( 'sheetsync_schedule_interval_label' ) ) {
	function sheetsync_schedule_interval_label( string $interval ): string {
		$labels = array(
			'sheetsync_15min' => __( 'Every 15 min', 'sheetsync-for-woocommerce' ),
			'sheetsync_30min' => __( 'Every 30 min', 'sheetsync-for-woocommerce' ),
			'sheetsync_1hour' => __( 'Every hour', 'sheetsync-for-woocommerce' ),
			'twicedaily'      => __( 'Twice daily', 'sheetsync-for-woocommerce' ),
			'daily'           => __( 'Once daily', 'sheetsync-for-woocommerce' ),
		);
		return $labels[ $interval ] ?? $interval;
	}
}

if ( ! function_exists( 'sheetsync_is_automatic_sync_enabled' ) ) {
	/**
	 * Merchant-facing master flag for automatic sync (poll + schedule + on-save).
	 */
	function sheetsync_is_automatic_sync_enabled( int $connection_id ): bool {
		$master = get_option( sheetsync_automatic_sync_option_key( $connection_id ), null );
		if ( null !== $master ) {
			return (bool) $master;
		}
		if ( sheetsync_realtime_sync_enabled( $connection_id ) ) {
			return true;
		}
		if ( get_option( 'sheetsync_auto_on_save_' . $connection_id, false ) ) {
			return true;
		}
		return ! empty( get_option( 'sheetsync_schedule_' . $connection_id, '' ) );
	}
}

if ( ! function_exists( 'sheetsync_set_realtime_sync' ) ) {
	function sheetsync_set_realtime_sync( int $connection_id, bool $enabled ): void {
		$auto_sync_settings = get_option( 'sheetsync_auto_sync_settings', array() );
		if ( ! is_array( $auto_sync_settings ) ) {
			$auto_sync_settings = array();
		}
		$auto_sync_settings[ $connection_id ] = $enabled;
		update_option( 'sheetsync_auto_sync_settings', $auto_sync_settings );

		if ( class_exists( 'SheetSync_Order_Sheet_Poller', false ) ) {
			SheetSync_Order_Sheet_Poller::sync_schedule();
		}
		if ( class_exists( 'SheetSync_Product_Sheet_Poller', false ) ) {
			SheetSync_Product_Sheet_Poller::sync_schedule();
		}
		if ( ! $enabled && class_exists( 'SheetSync_Product_Sheet_Poller', false ) ) {
			SheetSync_Product_Sheet_Poller::reset_connection_cursor( $connection_id );
		}
		if ( $enabled ) {
			delete_option( 'sheetsync_webhook_verified_' . $connection_id );
		}
	}
}

if ( ! function_exists( 'sheetsync_automatic_sync_status_lines' ) ) {
	/**
	 * Human-readable status for the unified automatic sync control.
	 *
	 * @return string[]
	 */
	function sheetsync_automatic_sync_status_lines( int $connection_id, $connection = null ): array {
		if ( ! sheetsync_is_automatic_sync_enabled( $connection_id ) ) {
			return array();
		}

		if ( null === $connection && class_exists( 'SheetSync_Sync_Engine', false ) ) {
			$connection = SheetSync_Sync_Engine::get_connection( $connection_id );
		}
		if ( ! $connection ) {
			return array();
		}

		$lines     = array();
		$is_orders = class_exists( 'SheetSync_Sync_Engine', false )
			&& SheetSync_Sync_Engine::is_orders_type( (string) ( $connection->connection_type ?? 'products' ) );
		$pulls     = sheetsync_connection_pulls_from_sheet( $connection );
		$pushes    = sheetsync_connection_pushes_to_sheet( $connection );

		if ( $pulls && sheetsync_realtime_sync_enabled( $connection_id ) ) {
			$rt_status = class_exists( 'SheetSync_Webhook_Handler', false )
				? SheetSync_Webhook_Handler::get_realtime_status( $connection_id )
				: array();
			if ( ! empty( $rt_status['verified'] ) ) {
				$lines[] = __( 'Sheet edits: instant webhook (verified)', 'sheetsync-for-woocommerce' );
			} else {
				if ( $is_orders && class_exists( 'SheetSync_Order_Sheet_Poller', false ) ) {
					$poll = SheetSync_Order_Sheet_Poller::get_interval_label();
				} elseif ( class_exists( 'SheetSync_Product_Sheet_Poller', false ) ) {
					$poll = SheetSync_Product_Sheet_Poller::get_interval_label();
				} else {
					$poll = __( 'every few minutes', 'sheetsync-for-woocommerce' );
				}
				$lines[] = sprintf(
					/* translators: %s: poll frequency e.g. every 3 minutes */
					__( 'Sheet edits: Smart Poll %s', 'sheetsync-for-woocommerce' ),
					$poll
				);
				if ( $is_orders && class_exists( 'SheetSync_Order_Sheet_Poller', false ) ) {
					$last_poll = SheetSync_Order_Sheet_Poller::get_last_run_label();
					if ( $last_poll ) {
						$lines[] = $last_poll;
					}
					$next_poll = SheetSync_Order_Sheet_Poller::get_next_run_label();
					if ( $next_poll ) {
						$lines[] = sprintf(
							/* translators: %s: next scheduled poll datetime */
							__( 'Next sheet check: %s', 'sheetsync-for-woocommerce' ),
							$next_poll
						);
					}
				}
			}
		}

		if ( $pushes && ! $is_orders && get_option( 'sheetsync_auto_on_save_' . $connection_id, false ) ) {
			$lines[] = __( 'WooCommerce saves: push to sheet', 'sheetsync-for-woocommerce' );
		}

		$schedule = (string) get_option( 'sheetsync_schedule_' . $connection_id, '' );
		if ( $schedule ) {
			$label = sheetsync_schedule_interval_label( $schedule );
			$next  = class_exists( 'SheetSync_Cron_Manager', false )
				? SheetSync_Cron_Manager::get_next_run( $connection_id )
				: '';
			if ( $next ) {
				$lines[] = sprintf(
					/* translators: 1: schedule label, 2: next run datetime */
					__( 'Scheduled sync: %1$s (next: %2$s)', 'sheetsync-for-woocommerce' ),
					$label,
					$next
				);
			} else {
				$lines[] = sprintf(
					/* translators: %s: schedule label */
					__( 'Scheduled sync: %s', 'sheetsync-for-woocommerce' ),
					$label
				);
			}
		}

		return $lines;
	}
}

if ( ! function_exists( 'sheetsync_order_has_companion_connection' ) ) {
	/**
	 * Whether another order tab connection exists for row moves (e.g. Processing + Completed).
	 */
	function sheetsync_order_has_companion_connection( string $connection_type ): bool {
		$companions = array(
			'orders_pending'    => array( 'orders_processing', 'orders_completed', 'orders_on-hold' ),
			'orders_processing' => array( 'orders_completed', 'orders_pending' ),
			'orders_on-hold'    => array( 'orders_processing', 'orders_completed' ),
			'orders_completed'  => array( 'orders_processing' ),
			'orders_cancelled'  => array( 'orders_processing', 'orders_completed' ),
			'orders_refunded'   => array( 'orders_completed' ),
			'orders_failed'     => array( 'orders_processing' ),
		);

		$targets = $companions[ $connection_type ] ?? array();
		if ( empty( $targets ) ) {
			return true;
		}

		if ( ! class_exists( 'SheetSync_Sync_Engine', false ) ) {
			return false;
		}

		foreach ( SheetSync_Sync_Engine::get_active_connections( 'orders' ) as $conn ) {
			if ( in_array( (string) ( $conn->connection_type ?? '' ), $targets, true ) ) {
				return true;
			}
		}

		return false;
	}
}

if ( ! function_exists( 'sheetsync_order_connection_type_label' ) ) {
	/**
	 * Merchant-friendly label for an order connection type slug.
	 */
	function sheetsync_order_connection_type_label( string $connection_type ): string {
		$labels = array(
			'orders'            => __( 'All orders', 'sheetsync-for-woocommerce' ),
			'orders_pending'    => __( 'Pending', 'sheetsync-for-woocommerce' ),
			'orders_processing' => __( 'Processing', 'sheetsync-for-woocommerce' ),
			'orders_on-hold'    => __( 'On hold', 'sheetsync-for-woocommerce' ),
			'orders_completed'  => __( 'Completed', 'sheetsync-for-woocommerce' ),
			'orders_cancelled'    => __( 'Cancelled', 'sheetsync-for-woocommerce' ),
			'orders_refunded'   => __( 'Refunded', 'sheetsync-for-woocommerce' ),
			'orders_failed'     => __( 'Failed', 'sheetsync-for-woocommerce' ),
		);

		return $labels[ $connection_type ] ?? $connection_type;
	}
}

if ( ! function_exists( 'sheetsync_order_sync_scope_rows' ) ) {
	/**
	 * What each sync direction does for order connections (UI / support docs).
	 *
	 * @return array<int, array{direction:string, sheet_to_wc:string, wc_to_sheet:string}>
	 */
	function sheetsync_order_sync_scope_rows(): array {
		return array(
			array(
				'direction'    => __( 'Google Sheets → WooCommerce', 'sheetsync-for-woocommerce' ),
				'sheet_to_wc'  => __( 'Order status only — column C (Status dropdown). Other columns are ignored on pull.', 'sheetsync-for-woocommerce' ),
				'wc_to_sheet'  => __( 'Not used', 'sheetsync-for-woocommerce' ),
			),
			array(
				'direction'    => __( 'WooCommerce → Google Sheets', 'sheetsync-for-woocommerce' ),
				'sheet_to_wc'  => __( 'Not used', 'sheetsync-for-woocommerce' ),
				'wc_to_sheet'  => __( 'Full order row (A–L): ID, date, status, customer, totals, items, etc.', 'sheetsync-for-woocommerce' ),
			),
			array(
				'direction'    => __( 'Two-Way Sync', 'sheetsync-for-woocommerce' ),
				'sheet_to_wc'  => __( 'Status only — column C. Editing name, total, or address in the sheet does not change WooCommerce.', 'sheetsync-for-woocommerce' ),
				'wc_to_sheet'  => __( 'Full order row export + row moves when status changes (refunds update column H).', 'sheetsync-for-woocommerce' ),
			),
		);
	}
}

if ( ! function_exists( 'sheetsync_order_sheet_pull_scope_summary' ) ) {
	/**
	 * One-line summary for order sheet → WooCommerce scope.
	 */
	function sheetsync_order_sheet_pull_scope_summary(): string {
		return __( 'Sheet → WooCommerce updates order status only (column C). All other sheet columns are read-only for WooCommerce.', 'sheetsync-for-woocommerce' );
	}
}

if ( ! function_exists( 'sheetsync_default_order_sheet_tab_name' ) ) {
	/**
	 * Default Google Sheet tab label for an order connection type.
	 */
	function sheetsync_default_order_sheet_tab_name( string $connection_type ): string {
		$labels = array(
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

		return $labels[ $connection_type ] ?? __( 'Orders', 'sheetsync-for-woocommerce' );
	}
}

if ( ! function_exists( 'sheetsync_get_order_workflow_presets' ) ) {
	/**
	 * Recommended order workflow connection sets.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	function sheetsync_get_order_workflow_presets(): array {
		return array(
			'fulfill_from_sheet' => array(
				'label'       => __( 'Fulfill orders from a sheet', 'sheetsync-for-woocommerce' ),
				'description' => __( 'Creates Processing + Completed tabs with Two-Way sync — change status in column C only; rows move between tabs automatically.', 'sheetsync-for-woocommerce' ),
				'badge'       => __( 'Recommended', 'sheetsync-for-woocommerce' ),
				'connections' => array(
					array(
						'type'      => 'orders_processing',
						'direction' => 'two_way',
						'auto_sync' => true,
					),
					array(
						'type'      => 'orders_completed',
						'direction' => 'two_way',
						'auto_sync' => true,
					),
				),
			),
			'export_all_orders' => array(
				'label'       => __( 'Export all orders to one tab', 'sheetsync-for-woocommerce' ),
				'description' => __( 'One connection that pushes every order status to a single sheet tab — good for reporting.', 'sheetsync-for-woocommerce' ),
				'connections' => array(
					array(
						'type'      => 'orders',
						'direction' => 'wc_to_sheets',
						'auto_sync' => true,
					),
				),
			),
		);
	}
}

if ( ! function_exists( 'sheetsync_find_order_connection_on_spreadsheet' ) ) {
	/**
	 * Find an existing order connection on a spreadsheet by type.
	 */
	function sheetsync_find_order_connection_on_spreadsheet( string $spreadsheet_id, string $connection_type ): ?object {
		$spreadsheet_id = sheetsync_parse_spreadsheet_id( $spreadsheet_id );
		if ( $spreadsheet_id === '' || ! class_exists( 'SheetSync_Sync_Engine', false ) ) {
			return null;
		}

		foreach ( SheetSync_Sync_Engine::get_active_connections( 'orders' ) as $conn ) {
			if ( sheetsync_parse_spreadsheet_id( (string) ( $conn->spreadsheet_id ?? '' ) ) !== $spreadsheet_id ) {
				continue;
			}
			if ( (string) ( $conn->connection_type ?? '' ) === $connection_type ) {
				return $conn;
			}
		}

		return null;
	}
}

if ( ! function_exists( 'sheetsync_get_order_workflow_tab_map' ) ) {
	/**
	 * Visual tab-flow nodes for the order workflow assistant.
	 *
	 * @return array<int, array<string, string>>
	 */
	function sheetsync_get_order_workflow_tab_map(): array {
		return array(
			array(
				'from'  => 'orders_processing',
				'to'    => 'orders_completed',
				'label' => __( 'Mark completed in sheet (column C)', 'sheetsync-for-woocommerce' ),
			),
			array(
				'from'  => 'orders_pending',
				'to'    => 'orders_processing',
				'label' => __( 'Move to processing', 'sheetsync-for-woocommerce' ),
			),
			array(
				'from'  => 'orders_on-hold',
				'to'    => 'orders_processing',
				'label' => __( 'Release hold → processing', 'sheetsync-for-woocommerce' ),
			),
		);
	}
}

if ( ! function_exists( 'sheetsync_get_order_workflow_summary' ) ) {
	/**
	 * Health + inventory for the Order Workflow assistant page.
	 *
	 * @return array<string, mixed>
	 */
	function sheetsync_get_order_workflow_summary(): array {
		$connections = class_exists( 'SheetSync_Sync_Engine', false )
			? SheetSync_Sync_Engine::get_active_connections( 'orders' )
			: array();

		$items           = array();
		$spreadsheet_ids = array();
		$issues          = array();

		foreach ( $connections as $conn ) {
			$conn_id = (int) ( $conn->id ?? 0 );
			if ( $conn_id < 1 ) {
				continue;
			}

			$type       = (string) ( $conn->connection_type ?? 'orders' );
			$sheet_id   = sheetsync_parse_spreadsheet_id( (string) ( $conn->spreadsheet_id ?? '' ) );
			$direction  = (string) ( $conn->sync_direction ?? 'sheets_to_wc' );
			$auto_on    = function_exists( 'sheetsync_is_automatic_sync_enabled' )
				&& sheetsync_is_automatic_sync_enabled( $conn_id );
			$has_comp   = sheetsync_order_has_companion_connection( $type );
			$pulls      = in_array( $direction, array( 'sheets_to_wc', 'two_way' ), true );

			if ( $sheet_id !== '' ) {
				$spreadsheet_ids[ $sheet_id ] = true;
			}

			$health = array();
			if ( $pulls && 'two_way' !== $direction ) {
				$health[] = 'two_way_recommended';
			}
			if ( ! $auto_on ) {
				$health[] = 'auto_sync_off';
			}
			if ( ! $has_comp ) {
				$health[] = 'missing_companion';
			}
			if ( $sheet_id === '' ) {
				$health[] = 'no_spreadsheet';
			}

			$items[] = array(
				'id'              => $conn_id,
				'name'            => (string) ( $conn->name ?? '' ),
				'type'            => $type,
				'type_label'      => sheetsync_order_connection_type_label( $type ),
				'sheet_name'      => (string) ( $conn->sheet_name ?? '' ),
				'spreadsheet_id'  => $sheet_id,
				'sheet_url'       => $sheet_id !== '' ? sheetsync_dashboard_export_sheet_url( $sheet_id ) : '',
				'direction'       => $direction,
				'auto_sync'       => $auto_on,
				'has_companion'   => $has_comp,
				'health'          => $health,
				'edit_url'        => admin_url( 'admin.php?page=sheetsync&sheetsync_action=edit&connection_id=' . $conn_id ),
				'sync_tab_url'    => admin_url( 'admin.php?page=sheetsync&sheetsync_action=edit&connection_id=' . $conn_id . '#tab-sync' ),
			);
		}

		if ( empty( $items ) ) {
			$issues[] = array(
				'code'    => 'no_order_connections',
				'message' => __( 'No order connections yet — use a preset below to get started.', 'sheetsync-for-woocommerce' ),
			);
		}

		$default_spreadsheet = '';
		if ( ! empty( $items ) ) {
			$default_spreadsheet = (string) ( $items[0]['spreadsheet_id'] ?? '' );
		}

		return array(
			'connections'         => $items,
			'count'               => count( $items ),
			'spreadsheet_count'   => count( $spreadsheet_ids ),
			'default_spreadsheet' => $default_spreadsheet,
			'presets'             => sheetsync_get_order_workflow_presets(),
			'tab_map'             => sheetsync_get_order_workflow_tab_map(),
			'issues'              => $issues,
			'poll_label'          => class_exists( 'SheetSync_Order_Sheet_Poller', false )
				? SheetSync_Order_Sheet_Poller::get_interval_label()
				: __( 'every minute', 'sheetsync-for-woocommerce' ),
		);
	}
}

if ( ! function_exists( 'sheetsync_create_order_workflow_preset' ) ) {
	/**
	 * Create (or reuse) connections for an order workflow preset.
	 *
	 * @return array{success: bool, message?: string, created?: int[], skipped?: int[], connections?: array<int, array<string, mixed>>}
	 */
	function sheetsync_create_order_workflow_preset( string $preset_id, string $spreadsheet_id ): array {
		if ( ! function_exists( 'sheetsync_is_pro' ) || ! sheetsync_is_pro() ) {
			return array(
				'success' => false,
				'message' => __( 'Order workflows require SheetSync Pro.', 'sheetsync-for-woocommerce' ),
			);
		}

		$presets = sheetsync_get_order_workflow_presets();
		if ( ! isset( $presets[ $preset_id ] ) ) {
			return array(
				'success' => false,
				'message' => __( 'Unknown workflow preset.', 'sheetsync-for-woocommerce' ),
			);
		}

		$spreadsheet_id = sheetsync_parse_spreadsheet_id( $spreadsheet_id );
		if ( $spreadsheet_id === '' ) {
			return array(
				'success' => false,
				'message' => __( 'Spreadsheet ID is required.', 'sheetsync-for-woocommerce' ),
			);
		}

		if ( ! class_exists( 'SheetSync_Sync_Engine', false ) ) {
			return array(
				'success' => false,
				'message' => __( 'Sync engine unavailable.', 'sheetsync-for-woocommerce' ),
			);
		}

		$preset   = $presets[ $preset_id ];
		$created  = array();
		$skipped  = array();
		$results  = array();

		foreach ( (array) ( $preset['connections'] ?? array() ) as $spec ) {
			$type      = (string) ( $spec['type'] ?? '' );
			$direction = (string) ( $spec['direction'] ?? 'two_way' );
			$auto_sync = ! empty( $spec['auto_sync'] );

			if ( ! SheetSync_Sync_Engine::is_valid_connection_type( $type ) || ! SheetSync_Sync_Engine::is_orders_type( $type ) ) {
				continue;
			}

			$existing = sheetsync_find_order_connection_on_spreadsheet( $spreadsheet_id, $type );
			if ( $existing ) {
				$conn_id = (int) $existing->id;
				$skipped[] = $conn_id;
				$results[] = array(
					'id'       => $conn_id,
					'name'     => (string) ( $existing->name ?? '' ),
					'status'   => 'skipped',
					'edit_url' => admin_url( 'admin.php?page=sheetsync&sheetsync_action=edit&connection_id=' . $conn_id ),
				);
				continue;
			}

			$type_label = sheetsync_order_connection_type_label( $type );
			$data       = array(
				'name'            => sprintf(
					/* translators: %s order status label */
					__( 'Orders — %s', 'sheetsync-for-woocommerce' ),
					$type_label
				),
				'spreadsheet_id'  => $spreadsheet_id,
				'sheet_name'      => sheetsync_default_order_sheet_tab_name( $type ),
				'header_row'      => 1,
				'status'          => 'active',
				'connection_type' => $type,
				'sync_direction'  => in_array( $direction, array( 'sheets_to_wc', 'wc_to_sheets', 'two_way' ), true )
					? $direction
					: 'two_way',
			);

			$conn_id = SheetSync_Sync_Engine::save_connection( $data, null );
			if ( $conn_id < 1 ) {
				continue;
			}

			if ( function_exists( 'sheetsync_ensure_connection_webhook_secret' ) ) {
				sheetsync_ensure_connection_webhook_secret( $conn_id );
			}

			try {
				$conn_obj = SheetSync_Sync_Engine::get_connection( $conn_id );
				if ( $conn_obj && class_exists( 'SheetSync_Order_Sync', false ) ) {
					( new SheetSync_Order_Sync() )->bootstrap_order_sheet( $conn_obj );
				}
				if ( class_exists( 'SheetSync_Sheets_Client', false ) ) {
					( new SheetSync_Sheets_Client() )->invalidate_sheet_grid_cache( $spreadsheet_id );
				}
			} catch ( Throwable $e ) {
				SheetSync_Logger::info(
					'Order workflow preset: sheet bootstrap warning — ' . $e->getMessage(),
					$conn_id,
					0
				);
			}

			if ( $auto_sync && function_exists( 'sheetsync_apply_automatic_sync' ) ) {
				sheetsync_apply_automatic_sync( $conn_id, true );
			}

			$created[] = $conn_id;
			$results[] = array(
				'id'       => $conn_id,
				'name'     => $data['name'],
				'status'   => 'created',
				'edit_url' => admin_url( 'admin.php?page=sheetsync&sheetsync_action=edit&connection_id=' . $conn_id . '#tab-sync' ),
			);
		}

		if ( empty( $created ) && empty( $skipped ) ) {
			return array(
				'success' => false,
				'message' => __( 'No connections could be created.', 'sheetsync-for-woocommerce' ),
			);
		}

		wp_cache_delete( 'sheetsync_all_connections', 'sheetsync' );

		return array(
			'success'     => true,
			'message'     => empty( $created )
				? __( 'Connections already exist for this spreadsheet — opened existing setup.', 'sheetsync-for-woocommerce' )
				: sprintf(
					/* translators: %d: number of connections created */
					_n(
						'%d order connection created.',
						'%d order connections created.',
						count( $created ),
						'sheetsync-for-woocommerce'
					),
					count( $created )
				),
			'created'     => $created,
			'skipped'     => $skipped,
			'connections' => $results,
		);
	}
}

if ( ! function_exists( 'sheetsync_apply_automatic_sync' ) ) {
	/**
	 * Enable or disable all automatic sync transports for a connection.
	 *
	 * @return array{success:bool,enabled?:bool,status?:string[],message?:string}
	 */
	function sheetsync_apply_automatic_sync( int $connection_id, bool $enabled ): array {
		if ( $enabled && ! sheetsync_is_pro() ) {
			return array(
				'success' => false,
				'message' => __( 'Pro required for automatic sync.', 'sheetsync-for-woocommerce' ),
			);
		}

		if ( ! class_exists( 'SheetSync_Sync_Engine', false ) ) {
			return array(
				'success' => false,
				'message' => __( 'Sync engine unavailable.', 'sheetsync-for-woocommerce' ),
			);
		}

		$connection = SheetSync_Sync_Engine::get_connection( $connection_id );
		if ( ! $connection ) {
			return array(
				'success' => false,
				'message' => __( 'Connection not found.', 'sheetsync-for-woocommerce' ),
			);
		}

		$is_orders = SheetSync_Sync_Engine::is_orders_type( (string) ( $connection->connection_type ?? 'products' ) );
		$pulls     = sheetsync_connection_pulls_from_sheet( $connection );
		$pushes    = sheetsync_connection_pushes_to_sheet( $connection );

		update_option( sheetsync_automatic_sync_option_key( $connection_id ), $enabled ? 1 : 0, false );

		if ( $enabled ) {
			$prefs = get_option( sheetsync_automatic_sync_prefs_key( $connection_id ), array() );
			if ( ! is_array( $prefs ) ) {
				$prefs = array();
			}

			if ( $pulls ) {
				sheetsync_set_realtime_sync( $connection_id, true );
				if ( $is_orders && class_exists( 'SheetSync_Order_Sheet_Poller', false ) ) {
					if ( class_exists( 'SheetSync_Order_Sync', false ) ) {
						( new SheetSync_Order_Sync() )->ensure_sheet_user_experience( $connection );
					}
					( new SheetSync_Order_Sheet_Poller() )->run();
				}
			}

			if ( $pushes && ! $is_orders ) {
				update_option( 'sheetsync_auto_on_save_' . $connection_id, 1, false );
			}

			$schedule = (string) get_option( 'sheetsync_schedule_' . $connection_id, '' );
			if ( '' === $schedule ) {
				$schedule = ! empty( $prefs['schedule'] ) ? (string) $prefs['schedule'] : 'daily';
				update_option( 'sheetsync_schedule_' . $connection_id, $schedule, false );
				if ( class_exists( 'SheetSync_Cron_Manager', false ) ) {
					SheetSync_Cron_Manager::schedule( $connection_id, $schedule );
				}
			}
		} else {
			$schedule = (string) get_option( 'sheetsync_schedule_' . $connection_id, '' );
			if ( $schedule ) {
				$prefs = get_option( sheetsync_automatic_sync_prefs_key( $connection_id ), array() );
				if ( ! is_array( $prefs ) ) {
					$prefs = array();
				}
				$prefs['schedule'] = $schedule;
				update_option( sheetsync_automatic_sync_prefs_key( $connection_id ), $prefs, false );
			}

			sheetsync_set_realtime_sync( $connection_id, false );
			update_option( 'sheetsync_auto_on_save_' . $connection_id, 0, false );
			update_option( 'sheetsync_schedule_' . $connection_id, '', false );
			if ( class_exists( 'SheetSync_Cron_Manager', false ) ) {
				SheetSync_Cron_Manager::schedule( $connection_id, '' );
			}
		}

		return array(
			'success' => true,
			'enabled' => $enabled,
			'status'  => sheetsync_automatic_sync_status_lines( $connection_id, $connection ),
			'message' => $enabled
				? __( 'Automatic sync enabled.', 'sheetsync-for-woocommerce' )
				: __( 'Automatic sync disabled.', 'sheetsync-for-woocommerce' ),
		);
	}
}

if ( ! function_exists( 'sheetsync_webhook_secret_option_key' ) ) {
	/**
	 * Option name for a per-connection webhook secret.
	 */
	function sheetsync_webhook_secret_option_key( int $connection_id ): string {
		return 'sheetsync_webhook_secret_' . max( 0, $connection_id );
	}
}

if ( ! function_exists( 'sheetsync_decrypt_webhook_secret_compat' ) ) {
	/**
	 * FIX Minor: webhook secrets were the one live bearer credential stored in plaintext
	 * in wp_options, inconsistent with OAuth client secret/access/refresh tokens, which
	 * are all consistently SheetSync_Encryptor-encrypted at rest. Decrypts a
	 * newly-encrypted secret; falls back to the raw stored value for secrets written by
	 * pre-fix installs (SheetSync_Encryptor::decrypt() can't make sense of a plaintext
	 * wp_generate_password() string, so it returns '' and we use the stored value
	 * as-is — safe either way: a genuine ciphertext with a rotated/mismatched key also
	 * decrypts to '' and falls back to comparing against the still-encrypted bytes, which
	 * simply won't match any real incoming header, i.e. fails closed).
	 */
	function sheetsync_decrypt_webhook_secret_compat( string $stored ): string {
		if ( '' === $stored ) {
			return '';
		}
		if ( class_exists( 'SheetSync_Encryptor', false ) ) {
			$decrypted = SheetSync_Encryptor::decrypt( $stored );
			if ( '' !== $decrypted ) {
				return $decrypted;
			}
		}
		return $stored;
	}
}

if ( ! function_exists( 'sheetsync_ensure_connection_webhook_secret' ) ) {
	/**
	 * Ensure every connection has its own webhook secret (generated on first use).
	 */
	function sheetsync_ensure_connection_webhook_secret( int $connection_id ): string {
		if ( $connection_id < 1 ) {
			return '';
		}

		$key    = sheetsync_webhook_secret_option_key( $connection_id );
		$stored = (string) get_option( $key, '' );
		if ( $stored !== '' ) {
			return sheetsync_decrypt_webhook_secret_compat( $stored );
		}

		$secret = wp_generate_password( 32, false );
		update_option(
			$key,
			class_exists( 'SheetSync_Encryptor', false ) ? SheetSync_Encryptor::encrypt( $secret ) : $secret,
			false
		);

		return $secret;
	}
}

if ( ! function_exists( 'sheetsync_migrate_connection_webhook_secrets' ) ) {
	/**
	 * Backfill per-connection webhook secrets for existing installs.
	 */
	function sheetsync_migrate_connection_webhook_secrets(): void {
		global $wpdb;

		$table = $wpdb->prefix . 'sheetsync_connections';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$ids = $wpdb->get_col( "SELECT id FROM {$table}" );
		if ( ! is_array( $ids ) ) {
			return;
		}

		foreach ( $ids as $id ) {
			sheetsync_ensure_connection_webhook_secret( (int) $id );
		}
	}
}

if ( ! function_exists( 'sheetsync_resolve_webhook_secret' ) ) {
	/**
	 * Effective webhook secret for a connection (always per-connection when ID is set).
	 */
	function sheetsync_resolve_webhook_secret( int $connection_id ): string {
		if ( $connection_id > 0 ) {
			return sheetsync_ensure_connection_webhook_secret( $connection_id );
		}

		return sheetsync_decrypt_webhook_secret_compat( (string) get_option( 'sheetsync_webhook_secret', '' ) );
	}
}

if ( ! function_exists( 'sheetsync_verify_webhook_secret' ) ) {
	/**
	 * Verify X-SheetSync-Secret against the connection secret (no cross-connection global fallback).
	 */
	function sheetsync_verify_webhook_secret( string $header, int $connection_id = 0 ): bool {
		if ( $header === '' ) {
			return false;
		}

		if ( $connection_id > 0 ) {
			$per_conn = sheetsync_decrypt_webhook_secret_compat( (string) get_option( sheetsync_webhook_secret_option_key( $connection_id ), '' ) );
			return $per_conn !== '' && hash_equals( $per_conn, $header );
		}

		$global = sheetsync_decrypt_webhook_secret_compat( (string) get_option( 'sheetsync_webhook_secret', '' ) );
		return $global !== '' && hash_equals( $global, $header );
	}
}

if ( ! function_exists( 'sheetsync_set_connection_webhook_secret' ) ) {
	/**
	 * Store a per-connection webhook secret (optional hardening).
	 */
	function sheetsync_set_connection_webhook_secret( int $connection_id, string $secret ): void {
		if ( $connection_id < 1 || $secret === '' ) {
			return;
		}
		update_option(
			sheetsync_webhook_secret_option_key( $connection_id ),
			class_exists( 'SheetSync_Encryptor', false ) ? SheetSync_Encryptor::encrypt( $secret ) : $secret,
			false
		);
	}
}

if ( ! function_exists( 'sheetsync_delete_connection_webhook_secret' ) ) {
	function sheetsync_delete_connection_webhook_secret( int $connection_id ): void {
		if ( $connection_id < 1 ) {
			return;
		}
		delete_option( sheetsync_webhook_secret_option_key( $connection_id ) );
	}
}

if ( ! function_exists( 'sheetsync_webhook_secret_admin_capability' ) ) {
	/**
	 * Capability required to reveal or rotate webhook secrets (stricter than shop manager).
	 */
	function sheetsync_webhook_secret_admin_capability(): string {
		$cap = apply_filters( 'sheetsync_webhook_secret_admin_capability', 'manage_options' );
		return is_string( $cap ) && $cap !== '' ? $cap : 'manage_options';
	}
}

if ( ! function_exists( 'sheetsync_mask_secret' ) ) {
	/**
	 * Mask a secret for display (last four characters only).
	 */
	function sheetsync_mask_secret( string $secret ): string {
		if ( $secret === '' ) {
			return '';
		}
		$len = strlen( $secret );
		if ( $len <= 4 ) {
			return str_repeat( '•', $len );
		}
		return str_repeat( '•', min( 12, $len - 4 ) ) . substr( $secret, -4 );
	}
}

if ( ! function_exists( 'sheetsync_rotate_webhook_secret' ) ) {
	/**
	 * Generate and persist a new webhook secret (global or per-connection).
	 */
	function sheetsync_rotate_webhook_secret( int $connection_id = 0 ): string {
		$secret = wp_generate_password( 32, false );
		if ( $connection_id > 0 ) {
			sheetsync_set_connection_webhook_secret( $connection_id, $secret );
		} else {
			update_option(
				'sheetsync_webhook_secret',
				class_exists( 'SheetSync_Encryptor', false ) ? SheetSync_Encryptor::encrypt( $secret ) : $secret,
				false
			);
		}
		return $secret;
	}
}

if ( ! function_exists( 'sheetsync_audit_log' ) ) {
	/**
	 * @param array<string, mixed> $details
	 */
	function sheetsync_audit_log( string $action, array $details = array(), ?int $object_id = null, string $object_type = '' ): void {
		if ( class_exists( 'SheetSync_Audit_Log', false ) ) {
			SheetSync_Audit_Log::log( $action, $details, $object_id, $object_type );
		}
	}
}

if ( ! function_exists( 'sheetsync_rest_api_capability' ) ) {
	/**
	 * REST permission check — aligned with admin menu access (see sheetsync_admin_menu_capability).
	 */
	function sheetsync_rest_api_capability(): string {
		return function_exists( 'sheetsync_admin_menu_capability' )
			? sheetsync_admin_menu_capability()
			: 'manage_woocommerce';
	}
}

if ( ! function_exists( 'sheetsync_order_in_webhook_scope' ) ) {
	/**
	 * Whether a WooCommerce order may be updated via webhook for this connection.
	 */
	function sheetsync_order_in_webhook_scope( WC_Order $order, object $conn ): bool {
		if ( ! $order instanceof WC_Order || ! isset( $conn->id ) ) {
			return false;
		}

		$connection_id = (int) $conn->id;
		$date_type     = (string) get_option( 'sheetsync_date_filter_type_' . $connection_id, 'all' );
		$created       = $order->get_date_created();

		if ( $date_type !== 'all' && $created ) {
			$ts = $created->getTimestamp();

			if ( 'single' === $date_type ) {
				$single = (string) get_option( 'sheetsync_date_filter_single_' . $connection_id, '' );
				if ( $single !== '' && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $single ) ) {
					$start = strtotime( $single . ' 00:00:00' );
					$end   = strtotime( $single . ' 23:59:59' );
					if ( $ts < $start || $ts > $end ) {
						return false;
					}
				}
			} elseif ( 'range' === $date_type ) {
				$from = (string) get_option( 'sheetsync_date_filter_from_' . $connection_id, '' );
				$to   = (string) get_option( 'sheetsync_date_filter_to_' . $connection_id, '' );
				if ( $from !== '' && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $from ) ) {
					if ( $ts < strtotime( $from . ' 00:00:00' ) ) {
						return false;
					}
				}
				if ( $to !== '' && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $to ) ) {
					if ( $ts > strtotime( $to . ' 23:59:59' ) ) {
						return false;
					}
				}
			}
		}

		return true;
	}
}

if ( ! function_exists( 'sheetsync_is_safe_remote_url' ) ) {
	/**
	 * Block SSRF to private/reserved networks (image probe + sideload).
	 */
	function sheetsync_is_safe_remote_url( string $url ): bool {
		$url = esc_url_raw( trim( $url ) );
		if ( $url === '' || ! filter_var( $url, FILTER_VALIDATE_URL ) ) {
			return false;
		}

		$scheme = strtolower( (string) wp_parse_url( $url, PHP_URL_SCHEME ) );
		if ( ! in_array( $scheme, array( 'http', 'https' ), true ) ) {
			return false;
		}

		$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		if ( $host === '' ) {
			return false;
		}

		$blocked_hosts = array( 'localhost', '127.0.0.1', '::1', '0.0.0.0' );
		if ( in_array( $host, $blocked_hosts, true ) ) {
			return false;
		}
		if ( str_ends_with( $host, '.local' ) || str_ends_with( $host, '.internal' ) ) {
			return false;
		}

		$ips = array();
		if ( filter_var( $host, FILTER_VALIDATE_IP ) ) {
			$ips[] = $host;
		} else {
			$resolved = gethostbyname( $host );
			if ( is_string( $resolved ) && $resolved !== $host && filter_var( $resolved, FILTER_VALIDATE_IP ) ) {
				$ips[] = $resolved;
			}
		}

		if ( empty( $ips ) ) {
			return false;
		}

		foreach ( $ips as $ip ) {
			if ( ! filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ) {
				return false;
			}
		}

		return true;
	}
}

if ( ! function_exists( 'sheetsync_webhook_is_duplicate' ) ) {
	/**
	 * Skip rapid duplicate webhook payloads for the same sheet row.
	 */
	function sheetsync_webhook_is_duplicate( int $connection_id, string $dedupe_key, ?int $ttl_seconds = null ): bool {
		return ! sheetsync_webhook_claim_dedupe( $connection_id, $dedupe_key, $ttl_seconds );
	}
}

if ( ! function_exists( 'sheetsync_webhook_claim_dedupe' ) ) {
	/**
	 * Atomically claim a webhook dedupe key (true = first delivery, process it).
	 */
	function sheetsync_webhook_claim_dedupe( int $connection_id, string $dedupe_key, ?int $ttl_seconds = null ): bool {
		if ( $connection_id < 1 || $dedupe_key === '' ) {
			return true;
		}
		if ( null === $ttl_seconds && class_exists( 'SheetSync_Sync_State_Repository', false ) ) {
			$settings    = ( new SheetSync_Sync_State_Repository() )->get_settings( $connection_id );
			$ttl_seconds = max( 1, (int) ( $settings['webhook_dedup_seconds'] ?? 3 ) );
		}
		$ttl_seconds = max( 1, (int) ( $ttl_seconds ?? 3 ) );
		$cache_key   = 'sheetsync_wh_dedup_' . $connection_id . '_' . md5( $dedupe_key );
		if ( wp_cache_add( $cache_key, 1, 'sheetsync', $ttl_seconds ) ) {
			set_transient( $cache_key, 1, $ttl_seconds );
			return true;
		}
		$opt_key = '_sheetsync_wh_' . md5( $cache_key );
		if ( add_option( $opt_key, '1', '', 'no' ) ) {
			set_transient( $cache_key, 1, $ttl_seconds );
			return true;
		}
		return false;
	}
}

if ( ! function_exists( 'sheetsync_get_product_modified_gmt' ) ) {
	/**
	 * Product last-modified time in GMT (works on all WC versions and product types).
	 *
	 * WC_Product does not provide get_date_modified_gmt(); use post_modified_gmt or get_date_modified().
	 */
	function sheetsync_get_product_modified_gmt( WC_Product $product ): ?string {
		$product_id = $product->get_id();
		if ( ! $product_id ) {
			return null;
		}

		$post = get_post( $product_id );
		if ( $post && ! empty( $post->post_modified_gmt ) && '0000-00-00 00:00:00' !== $post->post_modified_gmt ) {
			return $post->post_modified_gmt;
		}

		if ( method_exists( $product, 'get_date_modified' ) ) {
			$date = $product->get_date_modified();
			if ( $date && is_object( $date ) && is_callable( array( $date, 'getTimestamp' ) ) ) {
				return gmdate( 'Y-m-d H:i:s', $date->getTimestamp() );
			}
		}

		return null;
	}
}

if ( ! function_exists( 'sheetsync_normalize_sheet_title' ) ) {
	/**
	 * Trim and sanitize a product title from sheet data.
	 */
	function sheetsync_normalize_sheet_title( string $title ): string {
		$title = wp_strip_all_tags( $title );
		$title = preg_replace( '/[\x00-\x1F\x7F]/u', '', $title ) ?? $title;
		$title = preg_replace( '/\s+/u', ' ', $title ) ?? $title;
		return trim( $title );
	}
}

if ( ! function_exists( 'sheetsync_title_match_key' ) ) {
	/**
	 * Case-insensitive fingerprint for title duplicate detection and external keys.
	 */
	function sheetsync_title_match_key( string $title ): string {
		$title = sheetsync_normalize_sheet_title( $title );
		if ( $title === '' ) {
			return '';
		}
		return function_exists( 'mb_strtolower' ) ? mb_strtolower( $title, 'UTF-8' ) : strtolower( $title );
	}
}

if ( ! function_exists( 'sheetsync_normalize_sheet_sku' ) ) {
	/**
	 * Trim and sanitize a SKU from sheet data without stripping common punctuation.
	 */
	function sheetsync_normalize_sheet_sku( string $sku ): string {
		$sku = wp_strip_all_tags( $sku );
		$sku = preg_replace( '/[\x00-\x1F\x7F]/u', '', $sku ) ?? $sku;
		$sku = preg_replace( '/\s+/u', ' ', $sku ) ?? $sku;
		return trim( $sku );
	}
}

if ( ! function_exists( 'sheetsync_sku_format_skip_reason' ) ) {
	/**
	 * Reject only unsafe or unusable SKUs — allow spaces, slashes, unicode, and typical retail formats.
	 *
	 * @return string|null Error message, or null when the SKU may be imported.
	 */
	function sheetsync_sku_format_skip_reason( string $sku ): ?string {
		$sku = sheetsync_normalize_sheet_sku( $sku );
		if ( $sku === '' ) {
			return null;
		}

		$max_len = max( 32, (int) apply_filters( 'sheetsync_sku_max_length', 191 ) );
		if ( function_exists( 'mb_strlen' ) ? mb_strlen( $sku ) > $max_len : strlen( $sku ) > $max_len ) {
			return sprintf(
				/* translators: 1: SKU value, 2: maximum length */
				__( 'SKU "%1$s" is too long (maximum %2$d characters).', 'sheetsync-for-woocommerce' ),
				$sku,
				$max_len
			);
		}

		if ( preg_match( '/[\x00-\x1F\x7F]/u', $sku ) ) {
			return sprintf(
				/* translators: %s: SKU value from the sheet */
				__( 'SKU "%s" contains invalid control characters.', 'sheetsync-for-woocommerce' ),
				$sku
			);
		}

		if ( preg_match( '/^[=+@]/u', $sku ) ) {
			return sprintf(
				/* translators: %s: SKU value from the sheet */
				__( 'SKU "%s" cannot start with a spreadsheet formula character (=, +, @).', 'sheetsync-for-woocommerce' ),
				$sku
			);
		}

		/**
		 * Last-chance SKU validation before import. Return a string to reject the row.
		 *
		 * @param string|null $reject  Null to allow, or an error message.
		 * @param string      $sku     Normalized SKU.
		 */
		$custom = apply_filters( 'sheetsync_sku_format_skip_reason', null, $sku );
		if ( is_string( $custom ) && $custom !== '' ) {
			return $custom;
		}

		return null;
	}
}

if ( ! function_exists( 'sheetsync_sheet_validation_max_rows' ) ) {
	/**
	 * Max product rows to scan during pre-sync sheet validation.
	 */
	function sheetsync_sheet_validation_max_rows(): int {
		$is_pro = ( function_exists( 'sheetsync_is_pro' ) && sheetsync_is_pro() )
			|| ( defined( 'SHEETSYNC_IS_PRO' ) && SHEETSYNC_IS_PRO );
		$default = $is_pro ? 10000 : 500;
		return max( 100, (int) apply_filters( 'sheetsync_sheet_validation_max_rows', $default, $is_pro ) );
	}
}

if ( ! function_exists( 'sheetsync_product_row_has_price' ) ) {
	/**
	 * Whether a mapped import row or product has a usable price.
	 *
	 * @param array<string, string>|null $data Mapped row data (optional).
	 */
	function sheetsync_product_row_has_price( WC_Product $product, ?array $data = null ): bool {
		if ( $product->is_type( 'external' ) || $product->is_type( 'grouped' ) ) {
			return true;
		}
		if ( is_array( $data ) ) {
			$regular = trim( (string) ( $data['_regular_price'] ?? '' ) );
			$sale    = trim( (string) ( $data['_sale_price'] ?? '' ) );
			if ( $regular !== '' || $sale !== '' ) {
				return true;
			}
		}
		$regular = trim( (string) $product->get_regular_price( 'edit' ) );
		$sale    = trim( (string) $product->get_sale_price( 'edit' ) );
		return $regular !== '' || $sale !== '';
	}
}

if ( ! function_exists( 'sheetsync_normalize_sheet_price' ) ) {
	/**
	 * Normalize a price cell from Google Sheets (currency symbols, spaces, comma decimals).
	 */
	function sheetsync_normalize_sheet_price( string $raw ): string {
		$raw = trim( $raw );
		if ( $raw === '' ) {
			return '';
		}

		$clean = preg_replace( '/[^\d.,\-]/', '', $raw );
		if ( ! is_string( $clean ) || $clean === '' || $clean === '-' ) {
			return '';
		}

		// European-style 1.234,56 → 1234.56 when comma is the last separator.
		if ( str_contains( $clean, ',' ) && str_contains( $clean, '.' ) ) {
			if ( strrpos( $clean, ',' ) > strrpos( $clean, '.' ) ) {
				$clean = str_replace( '.', '', $clean );
				$clean = str_replace( ',', '.', $clean );
			} else {
				$clean = str_replace( ',', '', $clean );
			}
		} elseif ( str_contains( $clean, ',' ) && ! str_contains( $clean, '.' ) ) {
			$clean = str_replace( ',', '.', $clean );
		}

		if ( ! is_numeric( $clean ) ) {
			return '';
		}

		return function_exists( 'wc_format_decimal' ) ? wc_format_decimal( $clean ) : (string) $clean;
	}
}

if ( ! function_exists( 'sheetsync_apply_import_price_policy' ) ) {
	/**
	 * Prevent publishing catalog products with no price (sheet import safety).
	 *
	 * @param array<string, string> $data Mapped row values.
	 * @return bool True when status was downgraded to draft.
	 */
	function sheetsync_apply_import_price_policy( WC_Product $product, array $data, bool $is_new = false ): bool {
		unset( $is_new );
		if ( ! empty( $data['parent_sku'] ) || $product->is_type( 'variation' ) ) {
			return false;
		}
		if ( ! apply_filters( 'sheetsync_enforce_price_before_publish', true, $product, $data ) ) {
			return false;
		}
		if ( 'publish' !== $product->get_status( 'edit' ) ) {
			return false;
		}
		if ( sheetsync_product_row_has_price( $product, $data ) ) {
			return false;
		}
		$product->set_status( 'draft' );
		return true;
	}
}

if ( ! function_exists( 'sheetsync_connection_requires_sku' ) ) {
	/**
	 * Whether sheet import rows must include a SKU (recommended for production).
	 */
	function sheetsync_connection_requires_sku( int $connection_id ): bool {
		if ( $connection_id <= 0 || ! class_exists( 'SheetSync_Sync_State_Repository', false ) ) {
			return (bool) apply_filters( 'sheetsync_require_sku_default', true, $connection_id );
		}
		$settings = ( new SheetSync_Sync_State_Repository() )->get_settings( $connection_id );
		if ( array_key_exists( 'require_sku', $settings ) ) {
			return ! empty( $settings['require_sku'] );
		}
		return (bool) apply_filters( 'sheetsync_require_sku_default', true, $connection_id );
	}
}

if ( ! function_exists( 'sheetsync_google_api_ready' ) ) {
	/**
	 * Whether Google service account credentials are configured.
	 */
	function sheetsync_google_api_ready(): bool {
		$encrypted = get_option( 'sheetsync_service_account', '' );
		if ( is_string( $encrypted ) && $encrypted !== '' ) {
			return true;
		}
		$progress = function_exists( 'sheetsync_get_setup_progress' )
			? sheetsync_get_setup_progress()
			: array();
		return ! empty( $progress['google_connected'] );
	}
}

if ( ! function_exists( 'sheetsync_validate_sheet_import_sync' ) ) {
	/**
	 * Pre-flight checks before Sheet → WooCommerce or Two-Way pull starts.
	 *
	 * @return array{ok: bool, errors: string[], message: string}
	 */
	function sheetsync_validate_sheet_import_sync(
		int $connection_id,
		object $conn,
		string $job_direction,
		string $mode = 'incremental',
		string $pull_mode = 'default'
	): array {
		$errors = array();

		if ( ! in_array( $job_direction, array( 'pull', 'two_way' ), true ) ) {
			return array(
				'ok'      => true,
				'errors'  => array(),
				'message' => '',
			);
		}

		if ( function_exists( 'sheetsync_connection_allows_pull' ) && ! sheetsync_connection_allows_pull( $conn ) ) {
			$errors[] = __(
				'This connection is export-only (WooCommerce → Sheets). Change Direction to Sheets → WooCommerce or Two-Way before importing sheet edits.',
				'sheetsync-for-woocommerce'
			);
		}

		if ( ! sheetsync_google_api_ready() ) {
			$errors[] = __(
				'Google API credentials are missing. Connect Google under SheetSync Settings before syncing.',
				'sheetsync-for-woocommerce'
			);
		}

		if ( function_exists( 'sheetsync_ensure_product_sheet_headers' ) ) {
			$header_check = sheetsync_ensure_product_sheet_headers( $connection_id, true );
			if ( ! ( $header_check['ok'] ?? false ) ) {
				$errors[] = (string) ( $header_check['message'] ?? __( 'Sheet headers are missing or invalid.', 'sheetsync-for-woocommerce' ) );
			}
		}

		$maps = class_exists( 'SheetSync_Field_Mapper', false )
			? SheetSync_Field_Mapper::get_maps_for_sync( $connection_id, $conn )
			: array();
		if ( empty( $maps ) ) {
			$errors[] = __(
				'Field mapping is required. Map at least SKU or Product ID and the columns you edit in the sheet.',
				'sheetsync-for-woocommerce'
			);
		} elseif ( empty( $maps['_sku']['sheet_column'] ?? '' )
			&& empty( $maps['product_id']['sheet_column'] ?? '' ) ) {
			$errors[] = SheetSync_Field_Mapper::identity_requirement_message( $maps );
		} elseif ( sheetsync_google_api_ready()
			&& ! empty( $conn->spreadsheet_id )
			&& ! empty( $conn->sheet_name )
			&& class_exists( 'SheetSync_Sheets_Client', false ) ) {
			try {
				$client         = new SheetSync_Sheets_Client();
				$header_row_num = max( 1, (int) ( $conn->header_row ?? 1 ) );
				$last_col       = SheetSync_Field_Mapper::max_column_letter( $maps );
				$range          = "{$conn->sheet_name}!A{$header_row_num}:{$last_col}{$header_row_num}";
				$rows           = $client->get_rows( $conn->spreadsheet_id, $range );
				$actual         = $rows[0] ?? array();
				$headers_trimmed  = array_map( 'trim', array_map( 'strval', $actual ) );
				if ( array() !== $headers_trimmed
					&& array_filter( $headers_trimmed, static fn( $cell ) => $cell !== '' ) ) {
					$check = SheetSync_Field_Mapper::verify_header_row_matches_maps( $maps, $actual );
					if ( ! $check['ok'] ) {
						$max_show = 5;
						foreach ( array_slice( $check['mismatches'], 0, $max_show ) as $mm ) {
							$detected_hint = ( $mm['detected'] ?? '' ) !== ''
								? sprintf(
									/* translators: %s: detected column label */
									__( ' (looks like "%s")', 'sheetsync-for-woocommerce' ),
									$mm['detected']
								)
								: '';
							$errors[] = sprintf(
								/* translators: 1: column letter, 2: expected header, 3: actual header, 4: detected hint */
								__( 'Column %1$s is mapped to "%2$s" but the sheet header is "%3$s"%4$s. Open Field Mapping → Import Headers and realign columns.', 'sheetsync-for-woocommerce' ),
								$mm['column'],
								$mm['expected'],
								$mm['actual'],
								$detected_hint
							);
						}
						$extra = count( $check['mismatches'] ) - $max_show;
						if ( $extra > 0 ) {
							$errors[] = sprintf(
								/* translators: %d: additional mismatch count */
								__( '…and %d more column header mismatches.', 'sheetsync-for-woocommerce' ),
								$extra
							);
						}
					}
				}
			} catch ( Exception $e ) {
				if ( class_exists( 'SheetSync_Logger', false ) ) {
					SheetSync_Logger::error( 'SheetSync: header verification failed — ' . $e->getMessage() );
				}
			}
		}

		if ( 'incremental' === $mode
			&& class_exists( 'SheetSync_Product_Map_Repository', false ) ) {
			$mapped = ( new SheetSync_Product_Map_Repository() )->count_for_connection( $connection_id );
			if ( $mapped < 1 && 'update_only' === $pull_mode ) {
				$errors[] = __(
					'No products are linked yet — update-only sync needs at least one prior import. Run Import from Google Sheet first, or use Add new products only.',
					'sheetsync-for-woocommerce'
				);
			}
		}

		$errors = array_values( array_filter( array_map( 'strval', $errors ) ) );

		return array(
			'ok'      => empty( $errors ),
			'errors'  => $errors,
			'message' => implode( ' ', $errors ),
		);
	}
}

if ( ! function_exists( 'sheetsync_empty_cell_policy' ) ) {
	/**
	 * How blank sheet cells affect WooCommerce on import.
	 *
	 * @return string ignore|clear
	 */
	function sheetsync_empty_cell_policy(): string {
		$settings = get_option( 'sheetsync_settings', array() );
		if ( ! is_array( $settings ) ) {
			$settings = array();
		}
		$policy = (string) ( $settings['empty_cell_policy'] ?? 'ignore' );
		$policy = (string) apply_filters( 'sheetsync_empty_cell_policy', $policy );
		return in_array( $policy, array( 'ignore', 'clear' ), true ) ? $policy : 'ignore';
	}
}

if ( ! function_exists( 'sheetsync_is_sheet_tab_error' ) ) {
	/**
	 * True when Google Sheets could not resolve the configured workbook tab.
	 */
	function sheetsync_is_sheet_tab_error( string $message ): bool {
		$message = strtolower( $message );
		return str_contains( $message, 'not found in spreadsheet' )
			|| str_contains( $message, 'sheet tab' );
	}
}

if ( ! function_exists( 'sheetsync_verify_sheet_tab' ) ) {
	/**
	 * Fresh workbook + tab check (same data path as Test Connection, not stale cache).
	 *
	 * @return array{
	 *   ok: bool,
	 *   spreadsheet_title: string,
	 *   sheet_name: string,
	 *   tab_found: bool,
	 *   tabs: string[],
	 *   message: string,
	 *   errors: string[],
	 *   fix_url: string
	 * }
	 */
	function sheetsync_verify_sheet_tab( int $connection_id, ?object $conn = null, bool $create_if_missing = true ): array {
		$connection_id = absint( $connection_id );
		$empty         = array(
			'ok'                => false,
			'spreadsheet_title' => '',
			'sheet_name'        => '',
			'tab_found'         => false,
			'tabs'              => array(),
			'message'           => '',
			'errors'            => array(),
			'fix_url'           => '',
		);

		if ( ! $conn && class_exists( 'SheetSync_Sync_Engine', false ) ) {
			$conn = SheetSync_Sync_Engine::get_connection( $connection_id );
		}
		if ( ! $conn ) {
			$empty['errors'][] = __( 'Connection not found.', 'sheetsync-for-woocommerce' );
			$empty['message']  = $empty['errors'][0];
			return $empty;
		}

		$spreadsheet_id = trim( (string) ( $conn->spreadsheet_id ?? '' ) );
		$sheet_name     = trim( (string) ( $conn->sheet_name ?? '' ) );
		$fix_url        = admin_url(
			'admin.php?page=sheetsync&sheetsync_action=edit&connection_id=' . $connection_id . '#tab-connection'
		);

		if ( $spreadsheet_id === '' || $sheet_name === '' ) {
			$msg = __( 'Add your Google Sheet URL and tab name on the Connection tab, then save.', 'sheetsync-for-woocommerce' );
			return array_merge(
				$empty,
				array(
					'sheet_name' => $sheet_name,
					'errors'     => array( $msg ),
					'message'    => $msg,
					'fix_url'    => $fix_url,
				)
			);
		}

		if ( ! sheetsync_google_api_ready() ) {
			$msg = __( 'Connect Google under SheetSync → Settings before syncing.', 'sheetsync-for-woocommerce' );
			return array_merge(
				$empty,
				array(
					'sheet_name' => $sheet_name,
					'errors'     => array( $msg ),
					'message'    => $msg,
					'fix_url'    => admin_url( 'admin.php?page=sheetsync-settings' ),
				)
			);
		}

		if ( class_exists( 'SheetSync_Sheets_Client', false ) ) {
			( new SheetSync_Sheets_Client() )->invalidate_sheet_grid_cache( $spreadsheet_id );
		}

		$title = '';
		$tabs  = array();
		if ( class_exists( 'SheetSync_Google_Auth', false ) ) {
			$meta = SheetSync_Google_Auth::test_connection( $spreadsheet_id );
			if ( empty( $meta['success'] ) ) {
				$msg = (string) ( $meta['message'] ?? __( 'Could not reach Google Sheets.', 'sheetsync-for-woocommerce' ) );
				return array_merge(
					$empty,
					array(
						'sheet_name' => $sheet_name,
						'errors'     => array( $msg ),
						'message'    => $msg,
						'fix_url'    => $fix_url,
					)
				);
			}
			$title = (string) ( $meta['title'] ?? '' );
			$tabs  = array_values( array_filter( array_map( 'strval', (array) ( $meta['sheets'] ?? array() ) ) ) );
		}

		$tab_found = in_array( $sheet_name, $tabs, true );

		if ( ! $tab_found && $create_if_missing && class_exists( 'SheetSync_Sheets_Client', false ) ) {
			try {
				( new SheetSync_Sheets_Client() )->ensure_sheet_exists( $spreadsheet_id, $sheet_name );
				( new SheetSync_Sheets_Client() )->invalidate_sheet_grid_cache( $spreadsheet_id );
				if ( class_exists( 'SheetSync_Google_Auth', false ) ) {
					$meta = SheetSync_Google_Auth::test_connection( $spreadsheet_id );
					if ( ! empty( $meta['success'] ) ) {
						$title = (string) ( $meta['title'] ?? $title );
						$tabs  = array_values( array_filter( array_map( 'strval', (array) ( $meta['sheets'] ?? array() ) ) ) );
						$tab_found = in_array( $sheet_name, $tabs, true );
					}
				}
			} catch ( Exception $e ) {
				// Fall through to merchant message below.
			}
		}

		if ( $tab_found ) {
			$workbook = $title !== '' ? $title : __( 'your spreadsheet', 'sheetsync-for-woocommerce' );
			$message  = sprintf(
				/* translators: 1: sheet tab name, 2: workbook title */
				__( 'Ready to sync — tab “%1$s” in workbook “%2$s”.', 'sheetsync-for-woocommerce' ),
				$sheet_name,
				$workbook
			);
			return array(
				'ok'                => true,
				'spreadsheet_title' => $title,
				'sheet_name'        => $sheet_name,
				'tab_found'         => true,
				'tabs'              => $tabs,
				'message'           => $message,
				'errors'            => array(),
				'fix_url'           => $fix_url,
			);
		}

		$tab_hint = empty( $tabs )
			? __( '(no tabs found)', 'sheetsync-for-woocommerce' )
			: implode(
				__( '”, “', 'sheetsync-for-woocommerce' ),
				array_slice( $tabs, 0, 8 )
			) . ( count( $tabs ) > 8 ? '…' : '' );

		$workbook = $title !== '' ? $title : __( 'this spreadsheet', 'sheetsync-for-woocommerce' );
		$message  = sprintf(
			/* translators: 1: configured tab, 2: workbook title, 3: comma-separated tab names in workbook */
			__( 'We could not write to tab “%1$s” in “%2$s”. Tabs in this workbook: “%3$s”. Open the Connection tab, pick the correct tab (or fix the name), then Save Connection.', 'sheetsync-for-woocommerce' ),
			$sheet_name,
			$workbook,
			$tab_hint
		);

		return array(
			'ok'                => false,
			'spreadsheet_title' => $title,
			'sheet_name'        => $sheet_name,
			'tab_found'         => false,
			'tabs'              => $tabs,
			'message'           => $message,
			'errors'            => array( $message ),
			'fix_url'           => $fix_url,
		);
	}
}

if ( ! function_exists( 'sheetsync_bust_sheet_row_cache' ) ) {
	/**
	 * Clear cached sheet row counts after append or header changes.
	 */
	function sheetsync_bust_sheet_row_cache( object $conn ): void {
		$connection_id = (int) ( $conn->id ?? 0 );
		if ( $connection_id > 0 ) {
			delete_transient( 'sheetsync_sheet_row_stats_' . $connection_id );
			delete_transient( 'sheetsync_last_data_row_' . $connection_id );
		}
		$legacy_key = 'sheetsync_sheet_rows_' . md5(
			(string) ( $conn->spreadsheet_id ?? '' ) . '|' . (string) ( $conn->sheet_name ?? '' )
		);
		delete_transient( $legacy_key );
		$grid_key = 'sheetsync_sheet_grid_rows_' . md5(
			(string) ( $conn->spreadsheet_id ?? '' ) . '|' . (string) ( $conn->sheet_name ?? '' )
		);
		delete_transient( $grid_key );
	}
}

if ( ! function_exists( 'sheetsync_ensure_product_sheet_headers' ) ) {
	/**
	 * Ensure the configured header row has column titles before append or import.
	 *
	 * Blank header rows are auto-written. Rows that already contain product data are rejected.
	 *
	 * @return array{ok: bool, message: string, created: bool, needs_headers?: bool, header_corrupted?: bool}
	 */
	function sheetsync_ensure_product_sheet_headers( int $connection_id, bool $auto_write = true ): array {
		if ( ! class_exists( 'SheetSync_Sync_Engine', false ) ) {
			return array(
				'ok'      => false,
				'message' => __( 'Sync engine unavailable.', 'sheetsync-for-woocommerce' ),
				'created' => false,
			);
		}

		$conn = SheetSync_Sync_Engine::get_connection( $connection_id );
		if ( ! $conn ) {
			return array(
				'ok'      => false,
				'message' => __( 'Connection not found.', 'sheetsync-for-woocommerce' ),
				'created' => false,
			);
		}

		$maps = class_exists( 'SheetSync_Field_Mapper', false )
			? SheetSync_Field_Mapper::get_maps_for_sync( $connection_id, $conn )
			: array();
		if ( empty( $maps ) ) {
			return array(
				'ok'      => false,
				'message' => __( 'Field mapping is required before writing to the sheet.', 'sheetsync-for-woocommerce' ),
				'created' => false,
			);
		}

		if ( empty( $conn->spreadsheet_id ) || empty( $conn->sheet_name )
			|| ! class_exists( 'SheetSync_Sheets_Client', false ) ) {
			return array(
				'ok'      => false,
				'message' => __( 'Spreadsheet ID and tab name are required.', 'sheetsync-for-woocommerce' ),
				'created' => false,
			);
		}

		$client     = new SheetSync_Sheets_Client();
		$header_row = max( 1, (int) ( $conn->header_row ?? 1 ) );
		$last_col   = SheetSync_Field_Mapper::max_column_letter( $maps );
		$range      = SheetSync_Sheets_Client::tab_range( (string) $conn->sheet_name, "A{$header_row}:{$last_col}{$header_row}" );

		try {
			$rows   = $client->get_rows( (string) $conn->spreadsheet_id, $range );
			$actual = $rows[0] ?? array();
		} catch ( Throwable $e ) {
			return array(
				'ok'      => false,
				'message' => $e->getMessage(),
				'created' => false,
			);
		}

		$non_empty = array_filter(
			array_map( static fn( $v ) => trim( (string) $v ), $actual ),
			static fn( $v ) => $v !== ''
		);

		if ( empty( $non_empty ) ) {
			if ( ! $auto_write ) {
				return array(
					'ok'            => false,
					'message'       => sprintf(
						/* translators: %d: header row number */
						__( 'Row %d has no column headers. Run “Write styled headers” on Field Mapping or start sync to create them automatically.', 'sheetsync-for-woocommerce' ),
						$header_row
					),
					'created'       => false,
					'needs_headers' => true,
				);
			}
			if ( ! class_exists( 'SheetSync_Bulk_Processor', false ) ) {
				return array(
					'ok'      => false,
					'message' => __( 'Could not write sheet headers — bulk processor unavailable.', 'sheetsync-for-woocommerce' ),
					'created' => false,
				);
			}
			SheetSync_Bulk_Processor::prepare_export_sheet_headers( $connection_id, $maps, true );
			sheetsync_bust_sheet_row_cache( $conn );
			return array(
				'ok'      => true,
				'message' => '',
				'created' => true,
			);
		}

		$check = SheetSync_Field_Mapper::verify_header_row_matches_maps( $maps, $actual );
		if ( $check['ok'] ) {
			return array(
				'ok'      => true,
				'message' => '',
				'created' => false,
			);
		}

		return array(
			'ok'               => false,
			'message'          => sprintf(
				/* translators: %d: header row number */
				__(
					'Row %d must contain column headers (SKU, Product Title, Price…), not product data. Use Field Mapping → Write styled headers, then add products on the rows below.',
					'sheetsync-for-woocommerce'
				),
				$header_row
			),
			'created'          => false,
			'header_corrupted' => true,
		);
	}
}

if ( ! function_exists( 'sheetsync_append_product_sheet_rows' ) ) {
	/**
	 * Append product rows below the header row — never on row 1 when headers are missing.
	 *
	 * @param array<int, array<int, string>> $data
	 * @return int 1-based row number of the first appended row.
	 */
	function sheetsync_append_product_sheet_rows( int $connection_id, array $data ): int {
		if ( empty( $data ) ) {
			return 0;
		}

		$ensured = sheetsync_ensure_product_sheet_headers( $connection_id, true );
		if ( ! $ensured['ok'] ) {
			throw new RuntimeException( (string) $ensured['message'] );
		}

		$conn = SheetSync_Sync_Engine::get_connection( $connection_id );
		if ( ! $conn ) {
			throw new RuntimeException( __( 'Connection not found.', 'sheetsync-for-woocommerce' ) );
		}

		$maps     = SheetSync_Field_Mapper::get_maps_for_sync( $connection_id, $conn );
		$last_col = SheetSync_Field_Mapper::max_column_letter( $maps );
		$client   = new SheetSync_Sheets_Client();
		$append   = $client->append_rows(
			(string) $conn->spreadsheet_id,
			SheetSync_Sheets_Client::tab_range( (string) $conn->sheet_name, "A:{$last_col}" ),
			$data
		);

		sheetsync_bust_sheet_row_cache( $conn );

		if ( class_exists( 'SheetSync_Job_Repository', false ) ) {
			$running = ( new SheetSync_Job_Repository() )->get_running_for_connection( $connection_id );
			if ( $running && function_exists( 'sheetsync_register_pending_pull_for_job' ) ) {
				sheetsync_register_pending_pull_for_job( (int) $running->id, $conn );
			}
		}

		return $append;
	}
}

if ( ! function_exists( 'sheetsync_trusted_product_map_max_sheet_row' ) ) {
	/**
	 * Max sheet_row from product_map when the value is within grid bounds (not poisoned).
	 */
	function sheetsync_trusted_product_map_max_sheet_row( object $conn, int $map_max, int $grid_cap ): int {
		if ( $map_max <= max( 1, (int) ( $conn->header_row ?? 1 ) ) ) {
			return 0;
		}
		if ( $grid_cap > 0 && $map_max > $grid_cap ) {
			return 0;
		}
		// Ignore synthetic QA / import-test rows far beyond typical catalog layout.
		$soft_cap = (int) apply_filters( 'sheetsync_product_map_max_sheet_row_soft_cap', 50000 );
		if ( $soft_cap > 0 && $map_max > $soft_cap ) {
			return 0;
		}
		return $map_max;
	}
}

if ( ! function_exists( 'sheetsync_product_sheet_last_data_row' ) ) {
	/**
	 * 1-based last sheet row that contains product data (SKU column scan).
	 *
	 * Scans the SKU column in batches from the first data row through the sheet grid
	 * limit. Does not stop early on empty gaps — sparse / non-contiguous sheets are
	 * supported.
	 */
	function sheetsync_product_sheet_last_data_row( object $conn, bool $allow_api = true, bool $force_refresh = false ): int {
		$header_row    = max( 1, (int) ( $conn->header_row ?? 1 ) );
		$connection_id = (int) ( $conn->id ?? 0 );
		$data_start    = $header_row + 1;
		$map_max       = 0;

		if ( $connection_id > 0 && class_exists( 'SheetSync_Product_Map_Repository', false ) ) {
			$map_max = ( new SheetSync_Product_Map_Repository() )->get_max_sheet_row( $connection_id );
		}

		$grid_cap = function_exists( 'sheetsync_sheet_grid_row_count' )
			? sheetsync_sheet_grid_row_count( $conn, $allow_api )
			: 0;
		$trusted_map_max = function_exists( 'sheetsync_trusted_product_map_max_sheet_row' )
			? sheetsync_trusted_product_map_max_sheet_row( $conn, $map_max, $grid_cap )
			: ( $grid_cap > 0 && $map_max > $grid_cap ? 0 : $map_max );

		if ( ! $allow_api || ! class_exists( 'SheetSync_Sheets_Client', false )
			|| empty( $conn->spreadsheet_id ) || empty( $conn->sheet_name ) ) {
			$fallback = max( $header_row, $trusted_map_max );
			return $grid_cap > 0 ? min( $fallback, $grid_cap ) : $fallback;
		}

		$cache_key  = 'sheetsync_last_data_row_' . $connection_id;
		$batch_size = max( 100, min( 2000, (int) apply_filters( 'sheetsync_product_row_lookup_batch', 500 ) ) );
		if ( $grid_cap > 10000 ) {
			$batch_size = max( $batch_size, min( 2000, (int) apply_filters( 'sheetsync_product_row_lookup_batch_large', 2000 ) ) );
		}
		$scan_end   = $grid_cap > 0
			? $grid_cap
			: $data_start + max( 500, (int) apply_filters( 'sheetsync_product_row_lookup_max_rows', 5000 ) ) - 1;

		if ( ! $force_refresh ) {
			$cached = get_transient( $cache_key );
			if ( is_numeric( $cached ) ) {
				$cached_int = (int) $cached;
				if ( $grid_cap > 0 && $cached_int > $grid_cap ) {
					delete_transient( $cache_key );
				} elseif ( $cached_int >= $header_row && $cached_int <= $scan_end ) {
					return $cached_int;
				} else {
					delete_transient( $cache_key );
				}
			}
		}

		$maps = class_exists( 'SheetSync_Field_Mapper', false )
			? SheetSync_Field_Mapper::get_maps_for_sync( $connection_id, $conn )
			: array();
		$sku_col = strtoupper( trim( (string) ( $maps['_sku']['sheet_column'] ?? 'A' ) ) );
		if ( $sku_col === '' ) {
			$sku_col = 'A';
		}

		$client    = new SheetSync_Sheets_Client();
		$last_data = $header_row;
		$end_row   = $scan_end;

		// Scan from grid bottom upward — finds the true last SKU row in O(batches from end)
		// without stopping early on empty gaps (sparse / non-contiguous sheets).
		while ( $end_row >= $data_start ) {
			$start_row = max( $data_start, $end_row - $batch_size + 1 );
			$range     = SheetSync_Sheets_Client::tab_range(
				(string) $conn->sheet_name,
				"{$sku_col}{$start_row}:{$sku_col}{$end_row}"
			);

			try {
				$rows = $client->get_rows( (string) $conn->spreadsheet_id, $range );
			} catch ( Throwable $e ) {
				break;
			}

			$batch_max = $header_row;
			if ( ! empty( $rows ) ) {
				foreach ( $rows as $i => $row ) {
					$row_1based = $start_row + (int) $i;
					$cell       = trim( (string) ( $row[0] ?? '' ) );
					if ( $cell !== '' ) {
						$batch_max = max( $batch_max, $row_1based );
					}
				}
			}

			if ( $batch_max > $header_row ) {
				$last_data = $batch_max;
				break;
			}

			$end_row = $start_row - 1;
		}

		$last_data = max( $last_data, $header_row );
		if ( $grid_cap > 0 ) {
			$last_data = min( $last_data, $grid_cap );
		}
		set_transient( $cache_key, $last_data, 5 * MINUTE_IN_SECONDS );

		return $last_data;
	}
}

if ( ! function_exists( 'sheetsync_register_pending_pull_for_job' ) ) {
	/**
	 * Extend a running pull job (or queue follow-up) when new sheet rows arrive during sync.
	 */
	function sheetsync_register_pending_pull_for_job( int $job_id, object $conn, string $pull_mode = 'default' ): void {
		if ( $job_id < 1 || ! class_exists( 'SheetSync_Job_Repository', false ) ) {
			return;
		}

		$repo = new SheetSync_Job_Repository();
		$job  = $repo->get( $job_id );
		if ( ! $job || ! in_array( (string) ( $job->status ?? '' ), array( 'pending', 'running' ), true ) ) {
			set_transient(
				'sheetsync_pending_pull_' . (int) $conn->id,
				array(
					'pull_mode' => $pull_mode,
					'queued_at' => time(),
				),
				15 * MINUTE_IN_SECONDS
			);
			return;
		}

		$direction = (string) ( $job->direction ?? '' );
		if ( ! in_array( $direction, array( 'pull', 'two_way' ), true ) ) {
			return;
		}

		$meta = $repo->get_cursor_meta( $job );
		if ( 'default' !== $pull_mode ) {
			$meta['pull_mode'] = $pull_mode;
		}

		$last_row = function_exists( 'sheetsync_product_sheet_last_data_row' )
			? sheetsync_product_sheet_last_data_row( $conn, true )
			: max( (int) ( $conn->header_row ?? 1 ), 0 );

		$meta['pull_target_sheet_row']  = max( (int) ( $meta['pull_target_sheet_row'] ?? 0 ), $last_row );
		$meta['pending_pull_requests']  = (int) ( $meta['pending_pull_requests'] ?? 0 ) + 1;
		$phase                          = (string) ( $job->phase ?? '' );

		if ( ! in_array( $phase, array( 'pull', 'init' ), true ) ) {
			$meta['pending_followup_pull'] = true;
		}

		$repo->update_cursor( $job_id, (int) $job->cursor_offset, $meta );

		$header_row   = max( 1, (int) ( $conn->header_row ?? 1 ) );
		$data_rows    = max( 0, $last_row - $header_row );
		if ( $data_rows > 0 ) {
			$repo->set_total_estimate( $job_id, $data_rows );
		}

		sheetsync_bust_sheet_row_cache( $conn );

		if ( function_exists( 'sheetsync_schedule_job_action' ) ) {
			sheetsync_schedule_job_action( $job_id, 'sheetsync_run_job', 1 );
		}
	}
}

if ( ! function_exists( 'sheetsync_maybe_start_pending_pull' ) ) {
	/**
	 * Start a follow-up pull when rows were queued while no job was active.
	 */
	function sheetsync_maybe_start_pending_pull( int $connection_id ): void {
		$key = 'sheetsync_pending_pull_' . $connection_id;
		$pending = get_transient( $key );
		if ( ! is_array( $pending ) ) {
			return;
		}
		delete_transient( $key );

		if ( ! class_exists( 'SheetSync_Sync_Coordinator', false ) ) {
			return;
		}

		$repo = class_exists( 'SheetSync_Job_Repository', false ) ? new SheetSync_Job_Repository() : null;
		if ( $repo && $repo->get_running_for_connection( $connection_id ) ) {
			set_transient( $key, $pending, 15 * MINUTE_IN_SECONDS );
			return;
		}

		$coord = new SheetSync_Sync_Coordinator();
		$coord->start(
			$connection_id,
			array(
				'direction'    => 'pull',
				'mode'         => 'incremental',
				'pull_mode'    => (string) ( $pending['pull_mode'] ?? 'default' ),
				'triggered_by' => 'followup',
			)
		);
	}
}

if ( ! function_exists( 'sheetsync_probe_sheet_header_row' ) ) {
	/**
	 * Read configured header row and return non-empty column titles.
	 *
	 * @return array{ok: bool, headers: string[], count: int}
	 */
	function sheetsync_probe_sheet_header_row( string $spreadsheet_id, string $sheet_name, int $header_row = 1 ): array {
		$empty = array(
			'ok'      => false,
			'headers' => array(),
			'count'   => 0,
		);
		$spreadsheet_id = trim( $spreadsheet_id );
		$sheet_name     = trim( $sheet_name );
		$header_row     = max( 1, min( 10, $header_row ) );
		if ( $spreadsheet_id === '' || $sheet_name === '' || ! class_exists( 'SheetSync_Sheets_Client', false ) ) {
			return $empty;
		}

		try {
			$client = new SheetSync_Sheets_Client();
			$range  = "{$sheet_name}!A{$header_row}:Z{$header_row}";
			$rows   = $client->get_rows( $spreadsheet_id, $range );
			$raw    = is_array( $rows[0] ?? null ) ? $rows[0] : array();
			$headers = array();
			foreach ( $raw as $cell ) {
				$label = trim( (string) $cell );
				if ( $label !== '' ) {
					$headers[] = $label;
				}
			}
			return array(
				'ok'      => ! empty( $headers ),
				'headers' => array_slice( $headers, 0, 5 ),
				'count'   => count( $headers ),
			);
		} catch ( Exception $e ) {
			return $empty;
		}
	}
}

if ( ! function_exists( 'sheetsync_get_connection_sheet_readiness' ) ) {
	/**
	 * Connection-tab sheet readiness stepper (shared → tab → headers).
	 *
	 * Backward-compatible with sheetsync_verify_sheet_tab consumers (ok, message, fix_url, tabs).
	 *
	 * @param array<string, mixed> $overrides spreadsheet_id, sheet_name, header_row for unsaved form state.
	 * @return array<string, mixed>
	 */
	function sheetsync_get_connection_sheet_readiness( int $connection_id = 0, ?object $conn = null, array $overrides = array() ): array {
		$connection_id = absint( $connection_id );

		if ( ! $conn && $connection_id > 0 && class_exists( 'SheetSync_Sync_Engine', false ) ) {
			$conn = SheetSync_Sync_Engine::get_connection( $connection_id );
		}

		$spreadsheet_id = trim( (string) ( $overrides['spreadsheet_id'] ?? ( $conn->spreadsheet_id ?? '' ) ) );
		$sheet_name     = trim( (string) ( $overrides['sheet_name'] ?? ( $conn->sheet_name ?? '' ) ) );
		$header_row     = isset( $overrides['header_row'] )
			? max( 1, min( 10, absint( $overrides['header_row'] ) ) )
			: max( 1, min( 10, absint( $conn->header_row ?? 1 ) ) );

		$fix_url = $connection_id > 0
			? admin_url( 'admin.php?page=sheetsync&sheetsync_action=edit&connection_id=' . $connection_id . '#tab-connection' )
			: admin_url( 'admin.php?page=sheetsync&sheetsync_action=new#tab-connection' );

		$settings_url = admin_url( 'admin.php?page=sheetsync-settings' );
		$map_url      = $connection_id > 0
			? admin_url( 'admin.php?page=sheetsync&sheetsync_action=edit&connection_id=' . $connection_id . '#tab-field-mapping' )
			: $fix_url;

		$steps = array(
			'shared'  => array(
				'key'       => 'shared',
				'label'     => __( 'Sheet shared with Google', 'sheetsync-for-woocommerce' ),
				'ok'        => false,
				'hint'      => __( 'Share your workbook with the service account as Editor, then test the connection.', 'sheetsync-for-woocommerce' ),
				'fix_url'   => $settings_url,
				'fix_label' => __( 'Connect Google', 'sheetsync-for-woocommerce' ),
			),
			'tab'     => array(
				'key'       => 'tab',
				'label'     => __( 'Sheet tab exists', 'sheetsync-for-woocommerce' ),
				'ok'        => false,
				'hint'      => __( 'Pick the tab name that matches the bottom of your Google Sheet exactly.', 'sheetsync-for-woocommerce' ),
				'fix_url'   => $fix_url,
				'fix_label' => __( 'Fix tab name', 'sheetsync-for-woocommerce' ),
			),
			'headers' => array(
				'key'       => 'headers',
				'label'     => __( 'Column titles detected', 'sheetsync-for-woocommerce' ),
				'ok'        => false,
				'hint'      => __( 'Add column titles on your header row (e.g. SKU, Name, Price) or auto-map from Field Mapping.', 'sheetsync-for-woocommerce' ),
				'fix_url'   => $map_url,
				'fix_label' => __( 'Map fields', 'sheetsync-for-woocommerce' ),
			),
		);

		$empty = array(
			'ok'                => false,
			'message'           => __( 'Add your Google Sheet URL and tab name, then click Test Connection.', 'sheetsync-for-woocommerce' ),
			'fix_url'           => $fix_url,
			'tabs'              => array(),
			'spreadsheet_title' => '',
			'sheet_name'        => $sheet_name,
			'steps'             => array_values( $steps ),
			'header_preview'    => array(),
			'header_count'      => 0,
			'spreadsheet_id'    => $spreadsheet_id,
		);

		if ( $spreadsheet_id === '' || $sheet_name === '' ) {
			return $empty;
		}

		if ( ! sheetsync_google_api_ready() ) {
			$msg = __( 'Connect Google under SheetSync → Settings before testing your sheet.', 'sheetsync-for-woocommerce' );
			$empty['message'] = $msg;
			$steps['shared']['hint'] = $msg;
			$empty['steps'] = array_values( $steps );
			return $empty;
		}

		$base_conn   = is_object( $conn ) ? (array) $conn : array();
		$check_conn  = (object) array_merge(
			$base_conn,
			array(
				'spreadsheet_id' => $spreadsheet_id,
				'sheet_name'     => $sheet_name,
				'header_row'     => $header_row,
			)
		);
		$verify = sheetsync_verify_sheet_tab( $connection_id, $check_conn, false );
		$tabs   = is_array( $verify['tabs'] ?? null ) ? $verify['tabs'] : array();
		$title  = (string) ( $verify['spreadsheet_title'] ?? '' );

		$api_reached = $title !== '' || ! empty( $tabs ) || ! empty( $verify['tab_found'] );
		if ( ! $api_reached && ! empty( $verify['errors'] ) ) {
			$msg = (string) ( $verify['message'] ?? $verify['errors'][0] ?? '' );
			if ( $msg !== '' ) {
				$steps['shared']['hint'] = $msg;
				$empty['message']        = $msg;
				$empty['fix_url']          = (string) ( $verify['fix_url'] ?? $settings_url );
				$empty['steps']            = array_values( $steps );
				return $empty;
			}
		}

		$steps['shared']['ok']   = $api_reached;
		$steps['shared']['hint'] = $api_reached
			? __( 'SheetSync can read this workbook.', 'sheetsync-for-woocommerce' )
			: $steps['shared']['hint'];

		$tab_ok = ! empty( $verify['tab_found'] );
		$steps['tab']['ok'] = $tab_ok;
		if ( $tab_ok ) {
			$steps['tab']['hint'] = sprintf(
				/* translators: %s: sheet tab name */
				__( 'Tab “%s” is available.', 'sheetsync-for-woocommerce' ),
				$sheet_name
			);
		} elseif ( ! empty( $tabs ) ) {
			$tab_list = implode( ', ', array_slice( $tabs, 0, 6 ) );
			$steps['tab']['hint'] = sprintf(
				/* translators: 1: configured tab name, 2: comma-separated tab names */
				__( 'Tab “%1$s” was not found. Tabs in this workbook: %2$s', 'sheetsync-for-woocommerce' ),
				$sheet_name,
				$tab_list
			);
		}

		$header_preview = array();
		$header_count   = 0;
		if ( $tab_ok ) {
			$probe = sheetsync_probe_sheet_header_row( $spreadsheet_id, $sheet_name, $header_row );
			$header_preview = (array) ( $probe['headers'] ?? array() );
			$header_count   = (int) ( $probe['count'] ?? 0 );
			$steps['headers']['ok'] = ! empty( $probe['ok'] );
			if ( ! empty( $probe['ok'] ) ) {
				$steps['headers']['hint'] = sprintf(
					_n(
						'Row %1$d has %2$d column title.',
						'Row %1$d has %2$d column titles.',
						$header_count,
						'sheetsync-for-woocommerce'
					),
					$header_row,
					$header_count
				);
			}
		} else {
			$steps['headers']['hint'] = __( 'Fix the tab name first, then we can read column titles.', 'sheetsync-for-woocommerce' );
		}

		$all_ok = $steps['shared']['ok'] && $steps['tab']['ok'] && $steps['headers']['ok'];

		if ( $all_ok ) {
			$workbook = $title !== '' ? $title : __( 'your spreadsheet', 'sheetsync-for-woocommerce' );
			$message  = sprintf(
				/* translators: 1: sheet tab name, 2: workbook title */
				__( 'Ready to sync — tab “%1$s” in “%2$s” with column titles on row %3$d.', 'sheetsync-for-woocommerce' ),
				$sheet_name,
				$workbook,
				$header_row
			);
		} elseif ( ! $steps['shared']['ok'] ) {
			$message = (string) ( $verify['message'] ?? __( 'Share your sheet with the service account, then test again.', 'sheetsync-for-woocommerce' ) );
		} elseif ( ! $steps['tab']['ok'] ) {
			$message = (string) ( $verify['message'] ?? $steps['tab']['hint'] );
		} else {
			$message = __( 'Tab is ready — add column titles on your header row or use auto-map on Field Mapping.', 'sheetsync-for-woocommerce' );
		}

		return array(
			'ok'                => $all_ok,
			'message'           => $message,
			'fix_url'           => (string) ( $verify['fix_url'] ?? $fix_url ),
			'tabs'              => $tabs,
			'spreadsheet_title' => $title,
			'sheet_name'        => $sheet_name,
			'steps'             => array_values( $steps ),
			'header_preview'    => $header_preview,
			'header_count'      => $header_count,
			'spreadsheet_id'    => $spreadsheet_id,
		);
	}
}

if ( ! function_exists( 'sheetsync_format_sheet_error_for_connection' ) ) {
	function sheetsync_format_sheet_error_for_connection( Throwable $e, int $connection_id ): string {
		if ( ! sheetsync_is_sheet_tab_error( $e->getMessage() ) ) {
			return $e->getMessage();
		}
		$verify = sheetsync_verify_sheet_tab( $connection_id, null, false );
		return (string) ( $verify['message'] ?? $e->getMessage() );
	}
}

if ( ! function_exists( 'sheetsync_validate_sheet_export_sync' ) ) {
	/**
	 * Pre-flight checks before WooCommerce → Google Sheets export starts.
	 *
	 * @return array{ok: bool, errors: string[], message: string, sheet_verify?: array<string, mixed>}
	 */
	function sheetsync_validate_sheet_export_sync( int $connection_id, object $conn ): array {
		$errors = array();

		$maps = class_exists( 'SheetSync_Field_Mapper', false )
			? SheetSync_Field_Mapper::get_maps( $connection_id )
			: array();
		if ( empty( $maps ) ) {
			$errors[] = __(
				'Field mapping is required before export. Map your columns on the Field Mapping tab.',
				'sheetsync-for-woocommerce'
			);
		}

		$verify = sheetsync_verify_sheet_tab( $connection_id, $conn, true );
		if ( ! $verify['ok'] ) {
			$errors = array_merge( $errors, (array) ( $verify['errors'] ?? array() ) );
		}

		$errors = array_values( array_filter( array_map( 'strval', $errors ) ) );

		return array(
			'ok'           => empty( $errors ),
			'errors'       => $errors,
			'message'      => implode( ' ', $errors ),
			'sheet_verify' => $verify,
		);
	}
}

if ( ! function_exists( 'sheetsync_resume_active_sync_jobs' ) ) {
	/**
	 * Kick Action Scheduler and optionally inline-drain stuck jobs (shared hosting safety net).
	 */
	function sheetsync_resume_active_sync_jobs( int $inline_seconds = 0, int $max_jobs = 3 ): void {
		if ( ! sheetsync_use_job_engine() || ! class_exists( 'SheetSync_Job_Repository', false ) ) {
			return;
		}

		$repo = new SheetSync_Job_Repository();
		$jobs = $repo->get_all_active( max( 1, min( 8, $max_jobs ) ) );
		if ( empty( $jobs ) ) {
			return;
		}

		if ( function_exists( 'sheetsync_kick_background_queue' ) ) {
			sheetsync_kick_background_queue( 12 );
		}

		if ( $inline_seconds < 1 || ! function_exists( 'sheetsync_process_job_inline' ) ) {
			return;
		}

		$drained = 0;
		foreach ( $jobs as $job ) {
			if ( $drained >= $max_jobs ) {
				break;
			}
			$job_id = (int) ( $job->id ?? 0 );
			if ( $job_id < 1 ) {
				continue;
			}
			if ( function_exists( 'sheetsync_reschedule_stuck_job' ) ) {
				sheetsync_reschedule_stuck_job( $job_id, 0 );
			}
			sheetsync_process_job_inline( $job_id, $inline_seconds );
			++$drained;
		}

		if ( function_exists( 'sheetsync_kick_background_queue' ) ) {
			sheetsync_kick_background_queue( 6 );
		}
	}
}

if ( ! function_exists( 'sheetsync_get_export_confirm_context' ) ) {
	/**
	 * Context for full-export confirmation dialogs (admin UI).
	 *
	 * @return array<string, mixed>
	 */
	function sheetsync_get_export_confirm_context( int $connection_id ): array {
		$conn = class_exists( 'SheetSync_Sync_Engine', false )
			? SheetSync_Sync_Engine::get_connection( $connection_id )
			: null;
		$direction = $conn ? (string) ( $conn->sync_direction ?? 'sheets_to_wc' ) : 'sheets_to_wc';
		$row_context = in_array( $direction, array( 'wc_to_sheets' ), true ) ? 'export' : 'import';
		$breakdown = function_exists( 'sheetsync_connection_row_breakdown' )
			? sheetsync_connection_row_breakdown( $connection_id, $row_context )
			: ( function_exists( 'sheetsync_count_exportable_breakdown' )
				? sheetsync_count_exportable_breakdown( $connection_id )
				: array() );
		$parents   = (int) ( $breakdown['parent_products'] ?? 0 );
		$vars      = (int) ( $breakdown['variations'] ?? 0 );
		$total     = (int) ( $breakdown['sheet_rows'] ?? ( $parents + $vars ) );
		$eta       = null;
		if ( $total > 0 && function_exists( 'sheetsync_estimate_job_eta_minutes' ) ) {
			$eta = sheetsync_estimate_job_eta_minutes(
				(object) array(
					'connection_id'   => $connection_id,
					'total_estimate'  => $total,
					'processed_count' => 0,
					'cursor_offset'   => 0,
					'direction'       => 'bootstrap',
					'phase'           => 'push',
					'status'          => 'pending',
				)
			);
		}
		return array(
			'sheet_rows'      => $total,
			'parent_products' => $parents,
			'variations'      => $vars,
			'is_two_way'      => 'two_way' === $direction,
			'sync_direction'  => $direction,
			'eta_minutes'     => $eta,
			'gate_threshold'  => function_exists( 'sheetsync_large_sync_gate_threshold' )
				? sheetsync_large_sync_gate_threshold()
				: 200,
			'scheduler_ok'    => function_exists( 'sheetsync_get_action_scheduler_health' )
				? (bool) ( sheetsync_get_action_scheduler_health()['ok'] ?? true )
				: true,
			'needs_soft_gate'   => $total >= ( function_exists( 'sheetsync_large_sync_gate_threshold' )
				? sheetsync_large_sync_gate_threshold()
				: 200 )
				&& function_exists( 'sheetsync_allow_degraded_large_sync_without_queue' )
				&& sheetsync_allow_degraded_large_sync_without_queue()
				&& ! sheetsync_background_queue_can_run_large_sync( $total, $connection_id ),
			'needs_hard_block'  => function_exists( 'sheetsync_should_hard_block_large_sync' )
				? sheetsync_should_hard_block_large_sync( $total )
				: false,
			'needs_external_cron' => function_exists( 'sheetsync_should_hard_block_without_external_cron' )
				? sheetsync_should_hard_block_without_external_cron( $total, $connection_id )
				: false,
			'external_cron_threshold' => function_exists( 'sheetsync_large_catalog_external_cron_threshold' )
				? sheetsync_large_catalog_external_cron_threshold()
				: 10000,
			'external_cron_enabled' => function_exists( 'sheetsync_external_cron_enabled' )
				? sheetsync_external_cron_enabled()
				: false,
			'queue_can_run'     => function_exists( 'sheetsync_background_queue_can_run_large_sync' )
				? sheetsync_background_queue_can_run_large_sync( $total, $connection_id )
				: true,
		);
	}
}

if ( ! function_exists( 'sheetsync_large_sync_gate_threshold' ) ) {
	/**
	 * Row count at which unhealthy Action Scheduler triggers an explicit slow-sync choice.
	 */
	function sheetsync_large_sync_gate_threshold(): int {
		return max( 50, (int) apply_filters( 'sheetsync_large_sync_gate_threshold', 200 ) );
	}
}

if ( ! function_exists( 'sheetsync_large_sync_scheduler_threshold' ) ) {
	/**
	 * Row count for “large catalog” ETA hints in the UI (defaults higher than soft gate).
	 */
	function sheetsync_large_sync_scheduler_threshold(): int {
		return max( 100, (int) apply_filters( 'sheetsync_large_sync_scheduler_threshold', 500 ) );
	}
}

if ( ! function_exists( 'sheetsync_large_catalog_external_cron_threshold' ) ) {
	/**
	 * Row count at which Background Cron is mandatory (Action Scheduler alone is not enough).
	 */
	function sheetsync_large_catalog_external_cron_threshold(): int {
		return max( 1000, (int) apply_filters( 'sheetsync_large_catalog_external_cron_threshold', 10000 ) );
	}
}

if ( ! function_exists( 'sheetsync_sync_requires_external_cron' ) ) {
	/**
	 * Whether this sync size must use SheetSync Background Cron (server cron URL).
	 */
	function sheetsync_sync_requires_external_cron( int $total_estimate, int $connection_id = 0 ): bool {
		$row_threshold = sheetsync_large_catalog_external_cron_threshold();
		$map_threshold = sheetsync_external_cron_product_map_threshold();

		$needs_by_rows = $total_estimate >= $row_threshold;
		$needs_by_map  = $connection_id > 0
			&& sheetsync_connection_product_map_count( $connection_id ) >= $map_threshold;

		if ( ! $needs_by_rows && ! $needs_by_map ) {
			return false;
		}
		/**
		 * Filter whether catalogs above the external-cron threshold require Background Cron.
		 *
		 * @param bool $require Default true.
		 * @param int  $total_estimate Row estimate for the sync.
		 * @param int  $connection_id Connection ID when product_map count triggered the gate.
		 */
		return (bool) apply_filters( 'sheetsync_require_external_cron_for_large_catalog', true, $total_estimate, $connection_id );
	}
}

if ( ! function_exists( 'sheetsync_should_hard_block_without_external_cron' ) ) {
	/**
	 * Hard-block when catalog size requires Background Cron but it is not enabled.
	 */
	function sheetsync_should_hard_block_without_external_cron( int $total_estimate, int $connection_id = 0 ): bool {
		if ( ! sheetsync_sync_requires_external_cron( $total_estimate, $connection_id ) ) {
			return false;
		}
		if ( sheetsync_external_cron_enabled() ) {
			return false;
		}
		/**
		 * Filter hard block for large catalogs without Background Cron.
		 *
		 * @param bool $hard_block Default true.
		 * @param int  $total_estimate Row estimate for the sync.
		 */
		return (bool) apply_filters( 'sheetsync_hard_block_large_catalog_without_external_cron', true, $total_estimate );
	}
}

if ( ! function_exists( 'sheetsync_max_active_connection_row_estimate' ) ) {
	/**
	 * Largest estimated row count among active product and order connections.
	 */
	function sheetsync_max_active_connection_row_estimate(): int {
		global $wpdb;

		$max = 0;

		$table = $wpdb->prefix . 'sheetsync_connections';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$product_ids = $wpdb->get_col(
			"SELECT id FROM {$table} WHERE status = 'active' AND connection_type NOT LIKE 'orders%'"
		);
		foreach ( (array) $product_ids as $connection_id ) {
			$connection_id = (int) $connection_id;
			if ( $connection_id < 1 ) {
				continue;
			}
			$conn = class_exists( 'SheetSync_Sync_Engine', false )
				? SheetSync_Sync_Engine::get_connection( $connection_id )
				: null;
			$direction = $conn ? (string) ( $conn->sync_direction ?? 'sheets_to_wc' ) : 'sheets_to_wc';
			$context   = 'wc_to_sheets' === $direction ? 'export' : 'import';
			$breakdown = function_exists( 'sheetsync_connection_row_breakdown' )
				? sheetsync_connection_row_breakdown( $connection_id, $context )
				: array();
			$rows      = (int) ( $breakdown['sheet_rows'] ?? 0 );
			if ( $rows > $max ) {
				$max = $rows;
			}
		}

		if ( class_exists( 'SheetSync_Order_Sync', false ) && class_exists( 'SheetSync_Sync_Engine', false ) ) {
			$order_sync = new SheetSync_Order_Sync();
			foreach ( SheetSync_Sync_Engine::get_active_connections( 'orders' ) as $conn ) {
				$sync_direction = (string) ( $conn->sync_direction ?? 'sheets_to_wc' );
				$job_direction  = 'order_pull';
				if ( 'two_way' === $sync_direction ) {
					$job_direction = 'order_two_way';
				} elseif ( 'wc_to_sheets' === $sync_direction ) {
					$job_direction = 'order_push';
				}
				$rows = $order_sync->estimate_order_sync_row_count( $conn, $job_direction );
				if ( $rows > $max ) {
					$max = $rows;
				}
			}
		}

		return $max;
	}
}

if ( ! function_exists( 'sheetsync_external_cron_enabled' ) ) {
	/**
	 * Whether SheetSync external cron URL is enabled in settings.
	 */
	function sheetsync_external_cron_enabled(): bool {
		return class_exists( 'SheetSync_External_Cron', false ) && SheetSync_External_Cron::is_enabled();
	}
}

if ( ! function_exists( 'sheetsync_background_queue_can_run_large_sync' ) ) {
	/**
	 * Whether large sync jobs can rely on a background runner (healthy AS or external cron).
	 */
	function sheetsync_background_queue_can_run_large_sync( int $total_estimate = 0, int $connection_id = 0 ): bool {
		if ( function_exists( 'sheetsync_sync_requires_external_cron' )
			&& sheetsync_sync_requires_external_cron( $total_estimate, $connection_id ) ) {
			return sheetsync_external_cron_enabled();
		}
		if ( ! function_exists( 'sheetsync_get_action_scheduler_health' ) ) {
			return true;
		}
		if ( sheetsync_get_action_scheduler_health()['ok'] ?? true ) {
			return true;
		}
		return sheetsync_external_cron_enabled();
	}
}

if ( ! function_exists( 'sheetsync_large_sync_external_cron_settings_url' ) ) {
	function sheetsync_large_sync_external_cron_settings_url(): string {
		return admin_url( 'admin.php?page=sheetsync-settings#tab-settings-cron' );
	}
}

if ( ! function_exists( 'sheetsync_large_sync_eta_hint' ) ) {
	/**
	 * Optional ETA sentence appended to scheduler gate messages.
	 */
	function sheetsync_large_sync_eta_hint( int $connection_id, int $total_estimate, string $direction ): string {
		if ( ! function_exists( 'sheetsync_estimate_job_eta_minutes' ) || $total_estimate <= 0 ) {
			return '';
		}
		$phase = 'pull';
		if ( 'bootstrap' === $direction ) {
			$phase = 'push';
		} elseif ( str_starts_with( $direction, 'order_' ) ) {
			$phase = str_replace( 'order_', '', $direction );
			if ( 'two_way' === $phase ) {
				$phase = 'order_pull';
			}
		} elseif ( 'push' === $direction || 'bootstrap' === $direction ) {
			$phase = 'push';
		}
		$eta_mins = sheetsync_estimate_job_eta_minutes(
			(object) array(
				'connection_id'   => $connection_id,
				'total_estimate'  => $total_estimate,
				'processed_count' => 0,
				'cursor_offset'   => 0,
				'direction'       => $direction,
				'phase'           => $phase,
				'status'          => 'pending',
			)
		);
		if ( null === $eta_mins || $eta_mins <= 0 ) {
			return '';
		}
		$degraded_eta = max( $eta_mins, (int) ceil( $eta_mins * 2.2 ) );
		return ' ' . sprintf(
			/* translators: 1: row count, 2: healthy ETA minutes, 3: slow-mode ETA minutes */
			__( 'This catalog has ~%1$d rows (~%2$d min when the queue is healthy, ~%3$d min in slow browser mode).', 'sheetsync-for-woocommerce' ),
			$total_estimate,
			$eta_mins,
			$degraded_eta
		);
	}
}

if ( ! function_exists( 'sheetsync_should_hard_block_large_sync' ) ) {
	/**
	 * Hard-block large manual sync when neither Action Scheduler nor external cron can run jobs.
	 */
	function sheetsync_should_hard_block_large_sync( int $total_estimate, bool $is_off_peak = false ): bool {
		if ( $is_off_peak || $total_estimate < sheetsync_large_sync_gate_threshold() ) {
			return false;
		}
		if ( sheetsync_background_queue_can_run_large_sync( $total_estimate ) ) {
			return false;
		}
		/**
		 * Filter whether large syncs are hard-blocked when no background runner is available.
		 *
		 * @param bool $hard_block Default true.
		 */
		return (bool) apply_filters( 'sheetsync_hard_block_large_sync_without_queue', true );
	}
}

if ( ! function_exists( 'sheetsync_allow_degraded_large_sync_without_queue' ) ) {
	/**
	 * Legacy escape hatch: allow slow browser sync when queue is unhealthy and external cron is off.
	 */
	function sheetsync_allow_degraded_large_sync_without_queue(): bool {
		$legacy_soft = ! (bool) apply_filters( 'sheetsync_block_sync_on_unhealthy_scheduler', true );
		/**
		 * Filter whether admins may opt into slow browser sync without a background runner.
		 *
		 * @param bool $allow Default false.
		 */
		return (bool) apply_filters( 'sheetsync_allow_degraded_large_sync_without_queue', $legacy_soft );
	}
}

if ( ! function_exists( 'sheetsync_evaluate_large_sync_scheduler_gate' ) ) {
	/**
	 * Decide whether a large sync start should proceed, warn, soft-gate, or hard-block.
	 *
	 * @param array<string, mixed> $args Sync start args (triggered_by, force_degraded_sync, …).
	 * @return array{action: string, scheduler_message?: string, scheduler_tools_url?: string, external_cron_url?: string, eta_hint?: string, total_estimate?: int}
	 */
	function sheetsync_evaluate_large_sync_scheduler_gate( int $connection_id, int $total_estimate, array $args, string $direction ): array {
		$is_off_peak      = (string) ( $args['triggered_by'] ?? '' ) === 'off_peak';
		$gate_threshold   = sheetsync_large_sync_gate_threshold();
		$external_cron_url = sheetsync_large_sync_external_cron_settings_url();
		$eta_hint         = sheetsync_large_sync_eta_hint( $connection_id, $total_estimate, $direction );

		$context = array(
			'action'              => 'allow',
			'scheduler_message'   => '',
			'scheduler_tools_url' => '',
			'external_cron_url'   => $external_cron_url,
			'eta_hint'            => $eta_hint,
			'total_estimate'      => $total_estimate,
			'gate_reason'         => '',
		);

		if ( function_exists( 'sheetsync_should_hard_block_without_external_cron' )
			&& sheetsync_should_hard_block_without_external_cron( $total_estimate, $connection_id ) ) {
			$cron_threshold = sheetsync_large_catalog_external_cron_threshold();
			$map_threshold  = sheetsync_external_cron_product_map_threshold();
			$map_count      = sheetsync_connection_product_map_count( $connection_id );
			$context['scheduler_message'] = sprintf(
				/* translators: 1: estimated row count, 2: sheet row threshold, 3: product_map threshold, 4: current product_map count */
				__( 'This catalog has ~%1$d rows (or %4$d mapped products). Enable Background Cron in SheetSync settings — catalogs with %2$s+ sheet rows or %3$s+ mapped products require a server cron job so sync finishes without relying on WP-Cron or store traffic.', 'sheetsync-for-woocommerce' ),
				$total_estimate,
				number_format_i18n( $cron_threshold ),
				number_format_i18n( $map_threshold ),
				$map_count
			);
			$context['action']      = 'hard_block';
			$context['gate_reason'] = 'external_cron_required';
			return $context;
		}

		if ( $is_off_peak || $total_estimate < $gate_threshold ) {
			return $context;
		}

		if ( ! function_exists( 'sheetsync_get_action_scheduler_health' ) ) {
			return $context;
		}

		$health = sheetsync_get_action_scheduler_health();
		if ( $health['ok'] ?? true ) {
			if ( function_exists( 'sheetsync_sync_requires_external_cron' )
				&& sheetsync_sync_requires_external_cron( $total_estimate, $connection_id )
				&& sheetsync_external_cron_enabled()
				&& class_exists( 'SheetSync_External_Cron', false )
				&& ! SheetSync_External_Cron::is_operational() ) {
				$context['action']            = 'warn_allow';
				$context['scheduler_message']   = __( 'Background Cron is enabled but has not completed successfully in the last hour. Confirm your server cron job is running before starting a very large sync.', 'sheetsync-for-woocommerce' );
				$context['external_cron_url']   = $external_cron_url;
			}
			return $context;
		}

		$context['scheduler_message']   = (string) ( $health['message'] ?? '' );
		$context['scheduler_tools_url'] = (string) ( $health['tools_url'] ?? '' );

		if ( sheetsync_external_cron_enabled() ) {
			$context['action'] = 'warn_allow';
			return $context;
		}

		$force_degraded = ! empty( $args['force_degraded_sync'] );
		if ( sheetsync_should_hard_block_large_sync( $total_estimate, $is_off_peak ) ) {
			if ( sheetsync_allow_degraded_large_sync_without_queue() ) {
				$context['action'] = $force_degraded ? 'degraded_allow' : 'soft_gate';
				return $context;
			}
			$context['action']      = 'hard_block';
			$context['gate_reason'] = 'scheduler_unhealthy';
			return $context;
		}

		return $context;
	}
}

if ( ! function_exists( 'sheetsync_large_sync_scheduler_gate_response' ) ) {
	/**
	 * @param array<string, mixed> $gate Result from sheetsync_evaluate_large_sync_scheduler_gate().
	 * @return array<string, mixed>
	 */
	function sheetsync_large_sync_scheduler_gate_response( array $gate ): array {
		$scheduler_message   = (string) ( $gate['scheduler_message'] ?? '' );
		$scheduler_tools_url = (string) ( $gate['scheduler_tools_url'] ?? '' );
		$external_cron_url   = (string) ( $gate['external_cron_url'] ?? '' );
		$eta_hint            = (string) ( $gate['eta_hint'] ?? '' );
		$total_estimate      = (int) ( $gate['total_estimate'] ?? 0 );
		$action              = (string) ( $gate['action'] ?? 'allow' );
		$gate_reason         = (string) ( $gate['gate_reason'] ?? '' );

		if ( 'soft_gate' === $action ) {
			return array(
				'success'             => false,
				'message'             => trim(
					$scheduler_message . ' '
					. __( 'Fix background tasks first for the fastest sync, or choose slow sync and keep this browser tab open.', 'sheetsync-for-woocommerce' )
					. $eta_hint
				),
				'scheduler_warning'   => true,
				'scheduler_blocked'   => true,
				'scheduler_soft_gate' => true,
				'scheduler_message'   => $scheduler_message,
				'scheduler_tools_url' => $scheduler_tools_url,
				'external_cron_url'   => $external_cron_url,
				'total_estimate'      => $total_estimate,
			);
		}

		$hard_message = 'external_cron_required' === $gate_reason
			? trim( $scheduler_message . $eta_hint )
			: trim(
				$scheduler_message . ' '
				. __( 'Large syncs cannot start until WooCommerce Scheduled Actions is running or Background Cron is enabled in SheetSync settings.', 'sheetsync-for-woocommerce' )
				. $eta_hint
			);

		return array(
			'success'              => false,
			'message'              => $hard_message,
			'scheduler_warning'    => true,
			'scheduler_blocked'    => true,
			'scheduler_hard_block' => true,
			'scheduler_message'    => $scheduler_message,
			'scheduler_tools_url'  => $scheduler_tools_url,
			'external_cron_url'    => $external_cron_url,
			'total_estimate'       => $total_estimate,
			'gate_reason'          => $gate_reason,
		);
	}
}

if ( ! function_exists( 'sheetsync_estimate_connection_sync_row_count' ) ) {
	/**
	 * Row estimate for scheduler gates (products or orders).
	 */
	function sheetsync_estimate_connection_sync_row_count( int $connection_id, ?object $conn = null, string $direction = '' ): int {
		if ( ! $conn && class_exists( 'SheetSync_Sync_Engine', false ) ) {
			$conn = SheetSync_Sync_Engine::get_connection( $connection_id );
		}
		if ( ! $conn ) {
			return 0;
		}

		$connection_type = (string) ( $conn->connection_type ?? 'products' );
		if ( class_exists( 'SheetSync_Sync_Engine', false )
			&& SheetSync_Sync_Engine::is_orders_type( $connection_type ) ) {
			if ( ! class_exists( 'SheetSync_Order_Sync', false ) ) {
				return 0;
			}
			$sync_direction = '' !== $direction ? $direction : (string) ( $conn->sync_direction ?? 'sheets_to_wc' );
			$job_direction  = 'order_pull';
			if ( 'two_way' === $sync_direction ) {
				$job_direction = 'order_two_way';
			} elseif ( 'wc_to_sheets' === $sync_direction ) {
				$job_direction = 'order_push';
			}
			return ( new SheetSync_Order_Sync() )->estimate_order_sync_row_count( $conn, $job_direction );
		}

		$sync_direction = '' !== $direction ? $direction : (string) ( $conn->sync_direction ?? 'sheets_to_wc' );
		$row_context    = 'wc_to_sheets' === $sync_direction ? 'export' : 'import';
		$breakdown      = function_exists( 'sheetsync_connection_row_breakdown' )
			? sheetsync_connection_row_breakdown( $connection_id, $row_context )
			: array();
		$rows           = (int) ( $breakdown['sheet_rows'] ?? 0 );
		if ( $rows > 0 ) {
			return $rows;
		}

		if ( class_exists( 'SheetSync_Product_Map_Repository', false ) ) {
			return max( 0, ( new SheetSync_Product_Map_Repository() )->count_for_connection( $connection_id ) );
		}

		return 0;
	}
}

if ( ! function_exists( 'sheetsync_block_sync_if_scheduler_gate_fails' ) ) {
	/**
	 * Block legacy/poller sync when Phase 1.4/1.6 gates fail (hard_block or soft_gate).
	 *
	 * @param array<string, mixed> $args triggered_by, force_degraded_sync, …
	 * @return array<string, mixed>|null Gate block response, or null when allowed.
	 */
	function sheetsync_block_sync_if_scheduler_gate_fails( int $connection_id, ?object $conn, string $direction, array $args = array() ): ?array {
		if ( ! function_exists( 'sheetsync_evaluate_large_sync_scheduler_gate' ) ) {
			return null;
		}

		$triggered_by = (string) ( $args['triggered_by'] ?? 'legacy' );
		if ( 'off_peak' === $triggered_by ) {
			return null;
		}

		if ( ! $conn && class_exists( 'SheetSync_Sync_Engine', false ) ) {
			$conn = SheetSync_Sync_Engine::get_connection( $connection_id );
		}
		if ( ! $conn ) {
			return null;
		}

		$total_estimate = sheetsync_estimate_connection_sync_row_count( $connection_id, $conn, $direction );
		if ( $total_estimate <= 0 ) {
			return null;
		}

		$gate   = sheetsync_evaluate_large_sync_scheduler_gate( $connection_id, $total_estimate, $args, $direction );
		$action = (string) ( $gate['action'] ?? 'allow' );
		if ( ! in_array( $action, array( 'hard_block', 'soft_gate' ), true ) ) {
			return null;
		}

		return function_exists( 'sheetsync_large_sync_scheduler_gate_response' )
			? sheetsync_large_sync_scheduler_gate_response( $gate )
			: array(
				'success' => false,
				'message' => (string) ( $gate['scheduler_message'] ?? __( 'Sync blocked by scheduler gate.', 'sheetsync-for-woocommerce' ) ),
			);
	}
}

if ( ! function_exists( 'sheetsync_connection_needs_scheduler_gate' ) ) {
	/**
	 * Whether a manual sync should prompt fix-first vs slow-sync for this connection.
	 *
	 * @return array{needs_gate: bool, needs_hard_block: bool, needs_external_cron: bool, sheet_rows: int, scheduler_ok: bool, external_cron_enabled: bool, external_cron_threshold: int, gate_threshold: int}
	 */
	function sheetsync_connection_needs_scheduler_gate( int $connection_id ): array {
		$conn = class_exists( 'SheetSync_Sync_Engine', false )
			? SheetSync_Sync_Engine::get_connection( $connection_id )
			: null;
		$direction   = $conn ? (string) ( $conn->sync_direction ?? 'sheets_to_wc' ) : 'sheets_to_wc';
		$row_context = 'wc_to_sheets' === $direction ? 'export' : 'import';
		$breakdown   = function_exists( 'sheetsync_connection_row_breakdown' )
			? sheetsync_connection_row_breakdown( $connection_id, $row_context )
			: ( function_exists( 'sheetsync_count_exportable_breakdown' )
				? sheetsync_count_exportable_breakdown( $connection_id )
				: array() );
		$rows      = (int) ( $breakdown['sheet_rows'] ?? 0 );
		$health    = function_exists( 'sheetsync_get_action_scheduler_health' )
			? sheetsync_get_action_scheduler_health()
			: array( 'ok' => true );
		$threshold = sheetsync_large_sync_gate_threshold();
		$ok        = (bool) ( $health['ok'] ?? true );

		$queue_can_run = function_exists( 'sheetsync_background_queue_can_run_large_sync' )
			? sheetsync_background_queue_can_run_large_sync( $rows )
			: $ok;
		$needs_hard    = $rows >= $threshold && ! $queue_can_run
			&& function_exists( 'sheetsync_should_hard_block_large_sync' )
			&& sheetsync_should_hard_block_large_sync( $rows );
		$needs_cron    = function_exists( 'sheetsync_should_hard_block_without_external_cron' )
			&& sheetsync_should_hard_block_without_external_cron( $rows );

		return array(
			'needs_gate'              => $rows >= $threshold && ! $queue_can_run,
			'needs_hard_block'        => $needs_hard,
			'needs_external_cron'     => $needs_cron,
			'sheet_rows'              => $rows,
			'scheduler_ok'            => $ok,
			'external_cron_enabled'   => function_exists( 'sheetsync_external_cron_enabled' ) && sheetsync_external_cron_enabled(),
			'external_cron_threshold' => function_exists( 'sheetsync_large_catalog_external_cron_threshold' )
				? sheetsync_large_catalog_external_cron_threshold()
				: 10000,
			'gate_threshold'          => $threshold,
		);
	}
}

if ( ! function_exists( 'sheetsync_sheet_row_deletion_policy_labels' ) ) {
	/**
	 * Human-readable labels for sheet row deletion policies.
	 *
	 * @return array<string, string>
	 */
	function sheetsync_sheet_row_deletion_policy_labels(): array {
		return array(
			'ignore' => __( 'Ignore — keep WooCommerce product unchanged', 'sheetsync-for-woocommerce' ),
			'draft'  => __( 'Move to draft', 'sheetsync-for-woocommerce' ),
			'trash'  => __( 'Move to trash', 'sheetsync-for-woocommerce' ),
			'delete' => __( 'Delete permanently', 'sheetsync-for-woocommerce' ),
		);
	}
}

if ( ! function_exists( 'sheetsync_sheet_row_deletion_policy' ) ) {
	/**
	 * What to do with mapped WooCommerce products when their sheet row is removed.
	 */
	function sheetsync_sheet_row_deletion_policy( int $connection_id ): string {
		if ( ! class_exists( 'SheetSync_Sync_State_Repository', false ) ) {
			return 'ignore';
		}
		$settings = ( new SheetSync_Sync_State_Repository() )->get_settings( $connection_id );
		$policy   = sanitize_key( (string) ( $settings['sheet_row_deletion_policy'] ?? 'ignore' ) );
		if ( ! in_array( $policy, array( 'ignore', 'draft', 'trash', 'delete' ), true ) ) {
			$policy = 'ignore';
		}
		return (string) apply_filters( 'sheetsync_sheet_row_deletion_policy', $policy, $connection_id );
	}
}

if ( ! function_exists( 'sheetsync_importable_product_row_skip_reason' ) ) {
	/**
	 * Why a mapped sheet row is not importable, or null when it may be imported.
	 *
	 * @param array<string, string> $data Mapped row from extract_data().
	 */
	function sheetsync_importable_product_row_skip_reason( array $data ): ?string {
		$sku    = sheetsync_normalize_sheet_sku( (string) ( $data['_sku'] ?? '' ) );
		$parent = sheetsync_normalize_sheet_sku( (string) ( $data['parent_sku'] ?? '' ) );
		$title  = sanitize_text_field( $data['post_title'] ?? '' );

		$is_pro = ( function_exists( 'sheetsync_is_pro' ) && sheetsync_is_pro() )
			|| ( defined( 'SHEETSYNC_IS_PRO' ) && SHEETSYNC_IS_PRO );

		if ( ! $is_pro ) {
			if ( class_exists( 'SheetSync_Variation_Sync', false ) ) {
				if ( SheetSync_Variation_Sync::is_variation_row( $data ) || SheetSync_Variation_Sync::is_variable_parent_row( $data ) ) {
					return __( 'Variable products require SheetSync Pro (parent + variation rows). Upgrade or remove Product Type / Parent SKU columns from the sheet.', 'sheetsync-for-woocommerce' );
				}
			}
			$type = strtolower( trim( (string) ( $data['_product_type'] ?? '' ) ) );
			if ( in_array( $type, array( 'variable', 'grouped', 'external' ), true ) ) {
				return sprintf(
					/* translators: %s: product type slug */
					__( 'Product type “%s” requires SheetSync Pro. Free tier imports simple products only.', 'sheetsync-for-woocommerce' ),
					$type
				);
			}
		}

		if ( $parent === '' && $sku !== '' && class_exists( 'SheetSync_Product_Map_Repository', false )
			&& SheetSync_Product_Map_Repository::sku_is_ambiguous_in_catalog( $sku )
			&& empty( $data['product_id'] ) ) {
			if ( class_exists( 'SheetSync_Import_Row_Service', false ) ) {
				$ambiguous = SheetSync_Import_Row_Service::ambiguous_sku_import_message( $data );
				if ( is_string( $ambiguous ) && $ambiguous !== '' ) {
					return $ambiguous;
				}
			}
		}

		if ( $parent !== '' ) {
			if ( $sku === '' && $title === '' ) {
				return __( 'Variation row is missing SKU and title.', 'sheetsync-for-woocommerce' );
			}
			$parent_sku_reason = sheetsync_sku_format_skip_reason( $parent );
			if ( is_string( $parent_sku_reason ) && $parent_sku_reason !== '' ) {
				return $parent_sku_reason;
			}
			if ( $sku !== '' ) {
				$sku_reason = sheetsync_sku_format_skip_reason( $sku );
				if ( is_string( $sku_reason ) && $sku_reason !== '' ) {
					return $sku_reason;
				}
			}
			return null;
		}

		$connection_id = 0;
		if ( class_exists( 'SheetSync_Import_Row_Service', false ) ) {
			$connection_id = SheetSync_Import_Row_Service::get_current_connection_id();
		}
		if ( $connection_id > 0 && sheetsync_connection_requires_sku( $connection_id ) && $sku === '' ) {
			return __( 'SKU is required for this connection — add a unique SKU or disable “Require SKU” in Sync options.', 'sheetsync-for-woocommerce' );
		}

		if ( $sku === '' && $title === '' ) {
			return __( 'Row is empty or missing both SKU and title.', 'sheetsync-for-woocommerce' );
		}

		if ( $sku !== '' ) {
			$sku_reason = sheetsync_sku_format_skip_reason( $sku );
			if ( is_string( $sku_reason ) && $sku_reason !== '' ) {
				return $sku_reason;
			}
		}

		if ( $parent === '' && isset( $data['_stock'] ) && $data['_stock'] !== '' ) {
			$stock_raw = trim( (string) $data['_stock'] );
			if ( $stock_raw !== '' && ! is_numeric( $stock_raw ) ) {
				return __( 'Invalid stock quantity — must be a number.', 'sheetsync-for-woocommerce' );
			}
		}

		$is_var_row = class_exists( 'SheetSync_Variation_Sync', false ) && SheetSync_Variation_Sync::is_variation_row( $data );
		$is_var_parent = class_exists( 'SheetSync_Variation_Sync', false ) && SheetSync_Variation_Sync::is_variable_parent_row( $data );
		if ( ! $is_var_row && ! $is_var_parent ) {
			$regular = trim( (string) ( $data['_regular_price'] ?? '' ) );
			$sale    = trim( (string) ( $data['_sale_price'] ?? '' ) );
			$status  = strtolower( trim( (string) ( $data['post_status'] ?? 'publish' ) ) );
			if ( 'publish' === $status && $regular === '' && $sale === '' ) {
				return __( 'Published product row is missing a price.', 'sheetsync-for-woocommerce' );
			}
		}

		return null;
	}
}

if ( ! function_exists( 'sheetsync_is_importable_product_row' ) ) {
	/**
	 * Skip instruction/banner rows (e.g. guide text accidentally placed in the SKU column).
	 *
	 * @param array<string, string> $data Mapped row from extract_data().
	 */
	function sheetsync_is_importable_product_row( array $data ): bool {
		return null === sheetsync_importable_product_row_skip_reason( $data );
	}
}

if ( ! function_exists( 'sheetsync_get_sheet_rows_with_retry' ) ) {
	/**
	 * Read a bounded sheet range with transient-aware retries (AJAX + background).
	 *
	 * @return array<int, array<int, string>>
	 */
	function sheetsync_get_sheet_rows_with_retry(
		SheetSync_Sheets_Client $client,
		string $spreadsheet_id,
		string $range,
		?object $limiter = null
	): array {
		$is_ajax    = ( defined( 'DOING_AJAX' ) && DOING_AJAX );
		$default    = $is_ajax ? 4 : 3;
		$attempts   = max( 1, min( 5, (int) apply_filters( 'sheetsync_sheet_read_attempts', $default ) ) );
		$last_error = null;

		for ( $try = 0; $try < $attempts; ++$try ) {
			try {
				if ( $limiter && method_exists( $limiter, 'acquire_read' ) ) {
					$limiter->acquire_read();
				}
				return $client->get_rows( $spreadsheet_id, $range );
			} catch ( Exception $e ) {
				$last_error = $e;
				if ( $try < $attempts - 1 ) {
					$delay = min( 8, 2 * ( $try + 1 ) );
					sleep( $delay );
				}
			}
		}

		if ( $last_error instanceof Exception ) {
			throw $last_error;
		}

		throw new RuntimeException( __( 'Could not read Google Sheet.', 'sheetsync-for-woocommerce' ) );
	}
}

if ( ! function_exists( 'sheetsync_failed_ops_enabled' ) ) {
	/**
	 * Whether failed Google API operations are persisted for automatic retry.
	 */
	function sheetsync_failed_ops_enabled(): bool {
		return (bool) apply_filters( 'sheetsync_failed_ops_enabled', true );
	}
}

if ( ! function_exists( 'sheetsync_enqueue_failed_push_ops' ) ) {
	/**
	 * @param array<int, array<string, mixed>> $items
	 */
	function sheetsync_enqueue_failed_push_ops( int $connection_id, int $job_id, array $items, string $error ): int {
		if ( ! class_exists( 'SheetSync_Failed_Ops_Service', false ) || empty( $items ) ) {
			return 0;
		}
		return ( new SheetSync_Failed_Ops_Service() )->enqueue_push_items( $connection_id, $job_id, $items, $error );
	}
}

if ( ! function_exists( 'sheetsync_enqueue_clear_row_op' ) ) {
	function sheetsync_enqueue_clear_row_op( int $connection_id, int $sheet_row, string $reason ): int {
		if ( ! class_exists( 'SheetSync_Failed_Ops_Service', false ) ) {
			return 0;
		}
		return ( new SheetSync_Failed_Ops_Service() )->enqueue_clear_row( $connection_id, $sheet_row, $reason );
	}
}

if ( ! function_exists( 'sheetsync_enqueue_failed_pull_read' ) ) {
	function sheetsync_enqueue_failed_pull_read(
		int $connection_id,
		int $job_id,
		int $offset,
		int $start_row,
		int $end_row,
		string $error
	): int {
		if ( ! class_exists( 'SheetSync_Failed_Ops_Service', false ) ) {
			return 0;
		}
		return ( new SheetSync_Failed_Ops_Service() )->enqueue_pull_read(
			$connection_id,
			$job_id,
			$offset,
			$start_row,
			$end_row,
			$error
		);
	}
}

if ( ! function_exists( 'sheetsync_resolve_failed_pull_read' ) ) {
	function sheetsync_resolve_failed_pull_read( int $connection_id, int $offset ): void {
		if ( ! class_exists( 'SheetSync_Failed_Ops_Service', false ) ) {
			return;
		}
		( new SheetSync_Failed_Ops_Service() )->resolve_pull_read( $connection_id, $offset );
	}
}

if ( ! function_exists( 'sheetsync_enqueue_failed_order_pull_read' ) ) {
	function sheetsync_enqueue_failed_order_pull_read(
		int $connection_id,
		int $job_id,
		int $offset,
		int $start_row,
		int $end_row,
		string $error
	): int {
		if ( ! class_exists( 'SheetSync_Failed_Ops_Service', false ) ) {
			return 0;
		}
		return ( new SheetSync_Failed_Ops_Service() )->enqueue_order_pull_read(
			$connection_id,
			$job_id,
			$offset,
			$start_row,
			$end_row,
			$error
		);
	}
}

if ( ! function_exists( 'sheetsync_resolve_failed_order_pull_read' ) ) {
	function sheetsync_resolve_failed_order_pull_read( int $connection_id, int $offset ): void {
		if ( ! class_exists( 'SheetSync_Failed_Ops_Service', false ) ) {
			return;
		}
		( new SheetSync_Failed_Ops_Service() )->resolve_order_pull_read( $connection_id, $offset );
	}
}

if ( ! function_exists( 'sheetsync_enqueue_failed_order_push' ) ) {
	/**
	 * @param array<int, array<int, string>> $rows
	 */
	function sheetsync_enqueue_failed_order_push(
		int $connection_id,
		int $job_id,
		int $sheet_row,
		array $rows,
		string $error
	): int {
		if ( ! class_exists( 'SheetSync_Failed_Ops_Service', false ) || empty( $rows ) ) {
			return 0;
		}
		return ( new SheetSync_Failed_Ops_Service() )->enqueue_order_push(
			$connection_id,
			$job_id,
			$sheet_row,
			$rows,
			$error
		);
	}
}

if ( ! function_exists( 'sheetsync_count_pending_failed_ops' ) ) {
	function sheetsync_count_pending_failed_ops( int $connection_id = 0 ): int {
		if ( ! class_exists( 'SheetSync_Failed_Ops_Repository', false ) ) {
			return 0;
		}
		return ( new SheetSync_Failed_Ops_Repository() )->count_pending( $connection_id );
	}
}

if ( ! function_exists( 'sheetsync_count_dead_failed_ops' ) ) {
	/**
	 * Ops the retry queue has permanently given up on (status = 'failed').
	 * FIX Major (visibility): these used to sit invisibly until the 90-day purge —
	 * a permanently failed row write is exactly the thing a merchant needs to see.
	 */
	function sheetsync_count_dead_failed_ops( int $connection_id = 0 ): int {
		if ( ! class_exists( 'SheetSync_Failed_Ops_Repository', false ) ) {
			return 0;
		}
		return ( new SheetSync_Failed_Ops_Repository() )->count_failed( $connection_id );
	}
}

if ( ! function_exists( 'sheetsync_api_error_is_retryable' ) ) {
	/**
	 * Transient Google/network failures worth retrying in AJAX import batches.
	 */
	function sheetsync_api_error_is_retryable( string $message ): bool {
		if ( function_exists( 'sheetsync_api_error_is_quota' ) && sheetsync_api_error_is_quota( $message ) ) {
			return true;
		}
		$message = strtolower( $message );
		// '500'/'backend error'/'internal error': Google returns transient 5xx
		// backendError/internalError responses that its docs recommend retrying —
		// classifying them as non-retryable turned a server hiccup into a permanent
		// per-row failure.
		foreach ( array( 'timeout', 'timed out', 'connection', 'curl', '500', '502', '503', '504', 'backend error', 'internal error', 'could not read google sheet' ) as $needle ) {
			if ( str_contains( $message, $needle ) ) {
				return true;
			}
		}
		return false;
	}
}

if ( ! function_exists( 'sheetsync_resolve_product_ids_from_sheet_list' ) ) {
	/**
	 * Resolve comma-separated SKUs or id:123 tokens to WooCommerce product IDs.
	 *
	 * @return int[]
	 */
	function sheetsync_resolve_product_ids_from_sheet_list( string $raw ): array {
		return sheetsync_analyze_grouped_child_list( $raw )['ids'];
	}
}

if ( ! function_exists( 'sheetsync_analyze_grouped_child_list' ) ) {
	/**
	 * Resolve grouped-child SKUs / id: tokens; report unresolved tokens for retry passes.
	 *
	 * @return array{ids: int[], total_tokens: int, resolved_count: int, pending: bool}
	 */
	function sheetsync_analyze_grouped_child_list( string $raw ): array {
		$tokens = array_filter( array_map( 'trim', explode( ',', $raw ) ) );
		$ids    = array();

		foreach ( $tokens as $token ) {
			if ( preg_match( '/^id:(\d+)$/i', $token, $m ) ) {
				$pid = absint( $m[1] );
				if ( $pid > 0 && wc_get_product( $pid ) ) {
					$ids[] = $pid;
				}
				continue;
			}

			$sku = function_exists( 'sheetsync_normalize_sheet_sku' )
				? sheetsync_normalize_sheet_sku( $token )
				: sanitize_text_field( $token );
			if ( $sku === '' ) {
				continue;
			}
			$pid = (int) wc_get_product_id_by_sku( $sku );
			if ( $pid > 0 ) {
				$ids[] = $pid;
			}
		}

		$ids = array_values( array_unique( array_filter( $ids ) ) );

		return array(
			'ids'             => $ids,
			'total_tokens'    => count( $tokens ),
			'resolved_count'  => count( $ids ),
			'pending'         => count( $tokens ) > count( $ids ),
		);
	}
}

if ( ! function_exists( 'sheetsync_probe_remote_image_url' ) ) {
	/**
	 * Check whether the server can download an image URL (HEAD, then GET if needed).
	 *
	 * Many CDNs (e.g. picsum.photos) return HTTP 405 for HEAD but allow GET — sync uses GET.
	 *
	 * @return array{ok: bool, message: string, content_type?: string, method?: string}
	 */
	function sheetsync_probe_remote_image_url( string $url ): array {
		$raw = trim( $url );
		if ( class_exists( 'SheetSync_Sheet_Image_Resolver', false ) ) {
			if ( preg_match( '/^\d+$/', $raw ) ) {
				$att_id = (int) $raw;
				if ( 'attachment' === get_post_type( $att_id ) ) {
					return array(
						'ok'           => true,
						'message'      => __( 'Media Library attachment found. Sync will use this image directly.', 'sheetsync-for-woocommerce' ),
						'content_type' => (string) get_post_mime_type( $att_id ),
						'method'       => 'attachment',
					);
				}
				return array(
					'ok'      => false,
					'message' => __( 'That ID is not a Media Library image.', 'sheetsync-for-woocommerce' ),
				);
			}
			$url = SheetSync_Sheet_Image_Resolver::normalize_image_url( $raw );
		} else {
			$url = esc_url_raw( $raw );
		}

		if ( $url === '' || ! filter_var( $url, FILTER_VALIDATE_URL ) ) {
			return array(
				'ok'      => false,
				'message' => __( 'Enter a valid image URL, Media Library link, or attachment ID.', 'sheetsync-for-woocommerce' ),
			);
		}

		if ( class_exists( 'SheetSync_Sheet_Image_Resolver', false ) ) {
			$att_id = SheetSync_Sheet_Image_Resolver::resolve_attachment_id( $url );
			if ( $att_id > 0 ) {
				return array(
					'ok'           => true,
					'message'      => __( 'Media Library image found. Sync will reuse it (no duplicate upload).', 'sheetsync-for-woocommerce' ),
					'content_type' => (string) get_post_mime_type( $att_id ),
					'method'       => 'library',
				);
			}
		}

		$scheme = strtolower( (string) wp_parse_url( $url, PHP_URL_SCHEME ) );
		if ( ! in_array( $scheme, array( 'http', 'https' ), true ) ) {
			return array(
				'ok'      => false,
				'message' => __( 'Only http:// and https:// image URLs are allowed.', 'sheetsync-for-woocommerce' ),
			);
		}

		if ( ! sheetsync_is_safe_remote_url( $url ) ) {
			return array(
				'ok'      => false,
				'message' => __( 'This URL points to a private or reserved network address and cannot be fetched.', 'sheetsync-for-woocommerce' ),
			);
		}

		// FIX Security: sheetsync_is_safe_remote_url() resolves the hostname once and
		// rejects private/reserved IPs, but wp_remote_head()/wp_remote_get() re-resolve DNS
		// independently — a narrow DNS-rebinding gap where an attacker who controls DNS for
		// the image-URL domain could pass this check on a public IP and have the actual
		// request land on a private address. 'reject_unsafe_urls' activates WordPress core's
		// own SSRF guard (WP_Http::block_request()) at the moment of the real connection,
		// closing the window down to core's own request-time check instead of our
		// long-since-separate pre-check.
		$args = array(
			'timeout'            => 15,
			'redirection'        => 5,
			'reject_unsafe_urls' => true,
		);

		$head = wp_remote_head( $url, $args );
		if ( ! is_wp_error( $head ) ) {
			$code = (int) wp_remote_retrieve_response_code( $head );
			if ( $code >= 200 && $code < 400 ) {
				$type = (string) wp_remote_retrieve_header( $head, 'content-type' );
				return array(
					'ok'           => true,
					'message'      => __( 'URL reachable. Sync can download this image.', 'sheetsync-for-woocommerce' ),
					'content_type' => $type,
					'method'       => 'HEAD',
				);
			}
		}

		$get = wp_remote_get(
			$url,
			array_merge(
				$args,
				array(
					'headers' => array( 'Range' => 'bytes=0-8191' ),
				)
			)
		);

		if ( is_wp_error( $get ) ) {
			return array(
				'ok'      => false,
				'message' => $get->get_error_message(),
			);
		}

		$code = (int) wp_remote_retrieve_response_code( $get );
		$type = (string) wp_remote_retrieve_header( $get, 'content-type' );

		if ( $code >= 200 && $code < 400 ) {
			$head_code = is_wp_error( $head ) ? 0 : (int) wp_remote_retrieve_response_code( $head );
			$note      = ( 405 === $head_code )
				? ' ' . __( '(HEAD returned 405; GET works — normal for picsum.photos.)', 'sheetsync-for-woocommerce' )
				: '';
			return array(
				'ok'           => true,
				'message'      => __( 'URL reachable via GET. Sync can download this image.', 'sheetsync-for-woocommerce' ) . $note,
				'content_type' => $type,
				'method'       => 'GET',
			);
		}

		return array(
			'ok'      => false,
			'message' => sprintf(
				/* translators: %d: HTTP status code */
				__( 'HTTP %d — server cannot download this image. Try another URL or upload images in WooCommerce.', 'sheetsync-for-woocommerce' ),
				$code
			),
		);
	}
}

if ( ! function_exists( 'sheetsync_decode_sheet_text' ) ) {
	/**
	 * Plain text for Google Sheets (fixes &amp; &lt; etc. from WooCommerce/HTML storage).
	 */
	function sheetsync_decode_sheet_text( string $text ): string {
		if ( $text === '' ) {
			return '';
		}
		return html_entity_decode( wp_strip_all_tags( $text ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	}
}

if ( ! function_exists( 'sheetsync_format_term_names_for_sheet' ) ) {
	/**
	 * Comma-separated taxonomy term names safe for sheet cells and filter dropdowns.
	 *
	 * @param array<int, WP_Term>|WP_Term[] $terms
	 */
	function sheetsync_format_term_names_for_sheet( array $terms ): string {
		$names = array();
		foreach ( $terms as $term ) {
			if ( $term instanceof WP_Term && $term->name !== '' ) {
				$names[] = sheetsync_decode_sheet_text( $term->name );
			}
		}
		return implode( ', ', $names );
	}
}

if ( ! function_exists( 'sheetsync_resolve_term_by_name' ) ) {
	/**
	 * Match a taxonomy term from sheet text (handles &amp; vs & in stored names).
	 */
	function sheetsync_resolve_term_by_name( string $name, string $taxonomy ): ?WP_Term {
		$name = trim( $name );
		if ( $name === '' ) {
			return null;
		}
		$decoded = sheetsync_decode_sheet_text( $name );
		$term    = get_term_by( 'name', $decoded, $taxonomy );
		if ( $term instanceof WP_Term ) {
			return $term;
		}
		if ( $decoded !== $name ) {
			$term = get_term_by( 'name', $name, $taxonomy );
			if ( $term instanceof WP_Term ) {
				return $term;
			}
		}
		return null;
	}
}

if ( ! function_exists( 'sheetsync_classify_sync_row' ) ) {
	/**
	 * @param array<string, string> $data Mapped row.
	 * @return string simple|parent|variation
	 */
	function sheetsync_classify_sync_row( array $data ): string {
		if ( ! class_exists( 'SheetSync_Variation_Sync', false ) ) {
			return 'simple';
		}
		if ( SheetSync_Variation_Sync::is_variation_row( $data ) ) {
			return 'variation';
		}
		if ( SheetSync_Variation_Sync::is_variable_parent_row( $data ) ) {
			return 'parent';
		}
		return 'simple';
	}
}

if ( ! function_exists( 'sheetsync_format_sync_result_message' ) ) {
	/**
	 * Human-readable sync summary (sheet rows, not “product families”).
	 *
	 * @param array{simple?: int, parent?: int, variation?: int} $row_stats
	 */
	function sheetsync_format_sync_result_message(
		int $processed,
		int $skipped,
		int $errors,
		array $row_stats,
		string $pull_mode = 'default',
		array $partial = array()
	): string {
		$parts = array();

		if ( $processed > 0 ) {
			$breakdown = array();
			if ( ! empty( $row_stats['simple'] ) ) {
				$breakdown[] = sprintf(
					/* translators: %d: count */
					_n( '%d simple row', '%d simple rows', (int) $row_stats['simple'], 'sheetsync-for-woocommerce' ),
					(int) $row_stats['simple']
				);
			}
			if ( ! empty( $row_stats['parent'] ) ) {
				$breakdown[] = sprintf(
					/* translators: %d: count */
					_n( '%d variable parent', '%d variable parents', (int) $row_stats['parent'], 'sheetsync-for-woocommerce' ),
					(int) $row_stats['parent']
				);
			}
			if ( ! empty( $row_stats['variation'] ) ) {
				$breakdown[] = sprintf(
					/* translators: %d: count */
					_n( '%d variation row', '%d variation rows', (int) $row_stats['variation'], 'sheetsync-for-woocommerce' ),
					(int) $row_stats['variation']
				);
			}
			$line = sprintf(
				/* translators: %d: number of sheet rows updated */
				_n( '%d sheet row updated', '%d sheet rows updated', $processed, 'sheetsync-for-woocommerce' ),
				$processed
			);
			if ( ! empty( $breakdown ) ) {
				$line .= ' (' . implode( ', ', $breakdown ) . ')';
			}
			$parts[] = $line;
		}

		if ( $skipped > 0 ) {
			$parts[] = sprintf(
				/* translators: %d: count */
				_n( '%d row unchanged (skipped)', '%d rows unchanged (skipped)', $skipped, 'sheetsync-for-woocommerce' ),
				$skipped
			);
		}

		if ( $errors > 0 ) {
			$parts[] = sprintf(
				/* translators: %d: count */
				_n( '%d error', '%d errors', $errors, 'sheetsync-for-woocommerce' ),
				$errors
			);
		}

		if ( empty( $parts ) ) {
			return __( 'Sync finished — no rows needed changes.', 'sheetsync-for-woocommerce' );
		}

		$hint = '';
		if ( 'update_only' === $pull_mode && $processed > 1 ) {
			$hint = ' ' . __( 'Tip: Each sheet row counts separately (a variable product often uses 2+ rows).', 'sheetsync-for-woocommerce' );
		}

		if ( ! empty( $partial['timed_out'] ) ) {
			$next_row = (int) ( $partial['next_row'] ?? 0 );
			if ( $next_row > 0 ) {
				$hint .= ' ' . sprintf(
					/* translators: 1: next sheet row number, 2: rows already processed in this run */
					__( 'Partial sync — stopped at time limit after %2$d row(s). Run Sync again to continue from sheet row ~%1$d.', 'sheetsync-for-woocommerce' ),
					$next_row,
					$processed
				);
			} else {
				$hint .= ' ' . __( 'Partial sync — stopped at time limit. Run Sync again to continue.', 'sheetsync-for-woocommerce' );
			}
		}

		return implode( '. ', $parts ) . '.' . $hint;
	}
}

if ( ! function_exists( 'sheetsync_flush_dirty_products_after_sync' ) ) {
	/**
	 * Push WooCommerce edits that were queued while a background sync held the connection lock.
	 */
	function sheetsync_flush_dirty_products_after_sync( int $connection_id ): void {
		if ( $connection_id <= 0 ) {
			return;
		}
		if ( ! function_exists( 'sheetsync_count_dirty_products' ) || sheetsync_count_dirty_products( $connection_id ) < 1 ) {
			return;
		}
		if ( function_exists( 'sheetsync_schedule_deferred_push' ) ) {
			sheetsync_schedule_deferred_push( $connection_id, 2, false );
		}
	}
}

if ( ! function_exists( 'sheetsync_google_sheets_cell_char_limit' ) ) {
	function sheetsync_google_sheets_cell_char_limit(): int {
		return (int) apply_filters( 'sheetsync_google_sheets_cell_char_limit', 50000 );
	}
}

if ( ! function_exists( 'sheetsync_sanitize_import_cell_text' ) ) {
	/**
	 * Trim sheet text to Google cell limits (import path — full text stays in WooCommerce when truncated).
	 */
	function sheetsync_sanitize_import_cell_text( string $text, string $field = '' ): string {
		$text = trim( $text );
		if ( $text === '' ) {
			return '';
		}
		$max = sheetsync_google_sheets_cell_char_limit();
		if ( function_exists( 'mb_strlen' ) && mb_strlen( $text ) > $max ) {
			return mb_substr( $text, 0, max( 1, $max - 3 ) ) . '...';
		}
		if ( strlen( $text ) > $max ) {
			return substr( $text, 0, max( 1, $max - 3 ) ) . '...';
		}
		return $text;
	}
}

add_filter(
	'sheetsync_row_mapped_data',
	static function ( array $data, array $row, array $maps ): array {
		unset( $row, $maps );
		$long_fields = array( 'post_content', 'post_excerpt', '_gallery_images' );
		foreach ( $long_fields as $field ) {
			if ( empty( $data[ $field ] ) ) {
				continue;
			}
			$original = (string) $data[ $field ];
			$trimmed  = sheetsync_sanitize_import_cell_text( $original, $field );
			if ( $trimmed !== $original ) {
				$data[ $field ] = $trimmed;
			}
		}
		return $data;
	},
	5,
	3
);

if ( ! function_exists( 'sheetsync_guess_sideload_filename' ) ) {
	/**
	 * Build a filename with extension for CDN URLs that omit one (e.g. picsum.photos).
	 */
	function sheetsync_guess_sideload_filename( string $url, string $tmp_path ): string {
		$mime = function_exists( 'wp_get_image_mime' ) ? wp_get_image_mime( $tmp_path ) : '';
		if ( ! is_string( $mime ) || $mime === '' ) {
			$mime = (string) wp_check_filetype( $tmp_path )['type'];
		}
		$ext_map = array(
			'image/jpeg' => 'jpg',
			'image/png'  => 'png',
			'image/gif'  => 'gif',
			'image/webp' => 'webp',
		);
		$ext     = $ext_map[ strtolower( $mime ) ] ?? 'jpg';
		$path    = (string) wp_parse_url( $url, PHP_URL_PATH );
		$base    = basename( $path );
		if ( $base !== '' && preg_match( '/\.(jpe?g|png|gif|webp)$/i', $base ) ) {
			return sanitize_file_name( $base );
		}
		if ( preg_match( '#/id/(\d+)#', $url, $matches ) ) {
			return sanitize_file_name( 'image-' . $matches[1] . '.' . $ext );
		}
		return sanitize_file_name( 'sheetsync-' . substr( md5( $url ), 0, 12 ) . '.' . $ext );
	}
}

if ( ! function_exists( 'sheetsync_force_reject_unsafe_urls' ) ) {
	/**
	 * FIX Security: WP core's media_sideload_image()/download_url() don't accept a
	 * 'reject_unsafe_urls' arg directly — inject it via the http_request_args filter for the
	 * duration of the callback. sheetsync_is_safe_remote_url() resolves the hostname once
	 * and rejects private/reserved IPs, but the actual download re-resolves DNS
	 * independently; this activates WordPress core's own SSRF guard at the moment of the
	 * real connection, closing most of that DNS-rebinding gap.
	 *
	 * @param callable $callback
	 * @return mixed
	 */
	function sheetsync_force_reject_unsafe_urls( callable $callback ) {
		$filter = static function ( array $args ) {
			$args['reject_unsafe_urls'] = true;
			return $args;
		};
		add_filter( 'http_request_args', $filter, 999 );
		try {
			return $callback();
		} finally {
			remove_filter( 'http_request_args', $filter, 999 );
		}
	}
}

if ( ! function_exists( 'sheetsync_sideload_image_from_url' ) ) {
	/**
	 * Sideload a remote image; fallback for URLs without file extensions (picsum.photos, etc.).
	 *
	 * @return int|\WP_Error Attachment ID or error.
	 */
	function sheetsync_sideload_image_from_url( string $url, int $parent_post_id = 0 ) {
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		$url = trim( $url );
		if ( $url === '' || ! filter_var( $url, FILTER_VALIDATE_URL ) ) {
			return new WP_Error( 'invalid_url', __( 'Invalid image URL.', 'sheetsync-for-woocommerce' ) );
		}

		if ( function_exists( 'sheetsync_is_safe_remote_url' ) && ! sheetsync_is_safe_remote_url( $url ) ) {
			return new WP_Error( 'unsafe_url', __( 'Image URL blocked (private/reserved host).', 'sheetsync-for-woocommerce' ) );
		}

		$max_attempts = max( 1, min( 4, (int) apply_filters( 'sheetsync_sideload_attempts', 2 ) ) );
		$allow_sleep  = ( defined( 'SHEETSYNC_BG_SYNC' ) && SHEETSYNC_BG_SYNC )
			|| ( function_exists( 'wp_doing_cron' ) && wp_doing_cron() );
		$last_error   = null;

		for ( $try = 0; $try < $max_attempts; ++$try ) {
			$attachment_id = sheetsync_force_reject_unsafe_urls(
				static fn() => media_sideload_image( $url, $parent_post_id, null, 'id' )
			);
			if ( ! is_wp_error( $attachment_id ) ) {
				return (int) $attachment_id;
			}

			$last_error    = $attachment_id;
			$error_message = strtolower( (string) $attachment_id->get_error_message() );
			if ( ! str_contains( $error_message, 'invalid image url' ) ) {
				if ( $try < $max_attempts - 1 && $allow_sleep ) {
					sleep( min( 3, $try + 1 ) );
					continue;
				}
				return $attachment_id;
			}

			$tmp = sheetsync_force_reject_unsafe_urls( static fn() => download_url( $url, 20 ) );
			if ( is_wp_error( $tmp ) ) {
				$last_error = $tmp;
				if ( $try < $max_attempts - 1 && $allow_sleep ) {
					sleep( min( 3, $try + 1 ) );
					continue;
				}
				return $tmp;
			}

			$file_array = array(
				'name'     => sheetsync_guess_sideload_filename( $url, $tmp ),
				'tmp_name' => $tmp,
			);

			$sideload_id = media_handle_sideload( $file_array, $parent_post_id );
			if ( is_wp_error( $sideload_id ) ) {
				if ( file_exists( $tmp ) ) {
					wp_delete_file( $tmp );
				}
				$last_error = $sideload_id;
				if ( $try < $max_attempts - 1 && $allow_sleep ) {
					sleep( min( 3, $try + 1 ) );
					continue;
				}
				return $sideload_id;
			}

			return (int) $sideload_id;
		}

		return $last_error instanceof WP_Error
			? $last_error
			: new WP_Error( 'sideload_failed', __( 'Image download failed.', 'sheetsync-for-woocommerce' ) );
	}
}

if ( ! function_exists( 'sheetsync_should_defer_image_sideload' ) ) {
	/**
	 * Whether product image sideload should be deferred to the background queue during import.
	 */
	function sheetsync_should_defer_image_sideload( int $connection_id = 0 ): bool {
		$threshold = sheetsync_media_queue_always_threshold();
		if ( $connection_id > 0 ) {
			if ( sheetsync_connection_product_map_count( $connection_id ) >= $threshold ) {
				return true;
			}
			if ( class_exists( 'SheetSync_Job_Repository', false ) ) {
				$job = ( new SheetSync_Job_Repository() )->get_running_for_connection( $connection_id );
				if ( $job && (int) ( $job->total_estimate ?? 0 ) >= $threshold ) {
					return true;
				}
			}
		}
		return (bool) apply_filters( 'sheetsync_defer_image_sideload', true, $connection_id );
	}
}

if ( ! function_exists( 'sheetsync_media_queue_maybe_process_inline' ) ) {
	/**
	 * Drain a few queued images inline when Action Scheduler is unavailable.
	 */
	function sheetsync_media_queue_maybe_process_inline( int $connection_id = 0 ): void {
		// Never download images during admin AJAX — avoids gateway timeouts on shared hosting.
		if ( defined( 'DOING_AJAX' ) && DOING_AJAX ) {
			return;
		}
		if ( ! class_exists( 'SheetSync_Media_Queue', false ) ) {
			return;
		}
		SheetSync_Media_Queue::maybe_process_inline( $connection_id );
	}
}

if ( ! function_exists( 'sheetsync_row_needs_media_sync' ) ) {
	/**
	 * Re-sync when the sheet has image URLs but WooCommerce has no featured/gallery images yet.
	 *
	 * @param array<string, string> $data Mapped row.
	 * @param array<string, array{sheet_column: string, is_key_field: bool}> $maps Field maps.
	 */
	function sheetsync_row_needs_media_sync( array $data, WC_Product $product, array $maps ): bool {
		if ( ! empty( $maps['_product_image']['sheet_column'] ) ) {
			$url = trim( (string) ( $data['_product_image'] ?? '' ) );
			if ( $url !== '' && filter_var( $url, FILTER_VALIDATE_URL ) && ! $product->get_image_id() ) {
				return true;
			}
		}
		if ( ! empty( $maps['_gallery_images']['sheet_column'] ) && ! $product instanceof WC_Product_Variation ) {
			$gallery = trim( (string) ( $data['_gallery_images'] ?? '' ) );
			if ( $gallery !== '' && empty( $product->get_gallery_image_ids() ) ) {
				return true;
			}
		}
		return false;
	}
}

if ( ! function_exists( 'sheetsync_log_skipped_export_products' ) ) {
	/**
	 * Log products that were queued for export but no longer exist in WooCommerce.
	 *
	 * @param int[] $missing_ids Product IDs.
	 */
	function sheetsync_log_skipped_export_products( int $connection_id, array $missing_ids ): void {
		$missing_ids = array_values( array_unique( array_filter( array_map( 'intval', $missing_ids ) ) ) );
		if ( empty( $missing_ids ) || ! class_exists( 'SheetSync_Logger', false ) ) {
			return;
		}

		$preview = array_slice( $missing_ids, 0, 10 );
		$labels  = array_map(
			static fn( int $id ): string => '#' . $id,
			$preview
		);
		$more    = count( $missing_ids ) > 10
			? sprintf( ' (+%d more)', count( $missing_ids ) - 10 )
			: '';

		SheetSync_Logger::log(
			$connection_id,
			'export',
			'partial',
			0,
			count( $missing_ids ),
			sprintf(
				/* translators: 1: count, 2: product id list, 3: optional “(+N more)” */
				__( 'Skipped %1$d product(s) not found in WooCommerce (may have been deleted): %2$s%3$s', 'sheetsync-for-woocommerce' ),
				count( $missing_ids ),
				implode( ', ', $labels ),
				$more
			),
			0
		);
	}
}

if ( ! function_exists( 'sheetsync_log_stale_product_maps' ) ) {
	/**
	 * Warn when product_map rows point at deleted WooCommerce products; optionally purge them.
	 */
	function sheetsync_log_stale_product_maps( int $connection_id ): void {
		if ( ! class_exists( 'SheetSync_Product_Map_Repository', false ) || ! class_exists( 'SheetSync_Logger', false ) ) {
			return;
		}

		$repo  = new SheetSync_Product_Map_Repository();
		$total = $repo->count_orphaned_maps( $connection_id );
		if ( $total < 1 ) {
			return;
		}

		$purged = 0;
		if ( apply_filters( 'sheetsync_auto_purge_orphaned_product_maps', true ) ) {
			$batch  = (int) apply_filters( 'sheetsync_orphaned_product_map_purge_batch', 200 );
			$purged = $repo->delete_orphaned_maps( $connection_id, $batch );
			$total  = $repo->count_orphaned_maps( $connection_id );
		}

		$stale  = $repo->get_orphaned_map_product_ids( $connection_id, 15 );
		$labels = array_map( static fn( int $id ): string => '#' . $id, $stale );
		$more   = $total > count( $stale )
			? sprintf( ' (+%d more)', $total - count( $stale ) )
			: '';

		$message = $purged > 0
			? sprintf(
				/* translators: 1: purged count, 2: remaining count, 3: product id list, 4: optional “(+N more)” */
				__( 'Removed %1$d stale product map row(s); %2$d still point at deleted products (%3$s%4$s). Run Full Sync to refresh the sheet.', 'sheetsync-for-woocommerce' ),
				$purged,
				$total,
				implode( ', ', $labels ),
				$more
			)
			: sprintf(
				/* translators: 1: count, 2: product id list, 3: optional “(+N more)” */
				__( '%1$d mapped product(s) no longer exist in WooCommerce (%2$s%3$s). Run Full Sync to refresh the sheet.', 'sheetsync-for-woocommerce' ),
				$total,
				implode( ', ', $labels ),
				$more
			);

		SheetSync_Logger::log(
			$connection_id,
			'export',
			$total > 0 ? 'partial' : 'success',
			$purged,
			$total,
			$message,
			0
		);
	}
}

if ( ! function_exists( 'sheetsync_reconcile_orphaned_product_maps' ) ) {
	/**
	 * Scan all connections for orphaned product_map rows and purge them in batches.
	 *
	 * @return array{connections:int,purged:int,remaining:int}
	 */
	function sheetsync_reconcile_orphaned_product_maps(): array {
		$summary = array(
			'connections' => 0,
			'purged'      => 0,
			'remaining'   => 0,
		);

		if ( ! class_exists( 'SheetSync_Product_Map_Repository', false ) ) {
			return $summary;
		}

		$repo           = new SheetSync_Product_Map_Repository();
		$connection_ids = $repo->list_connection_ids_with_orphaned_maps(
			(int) apply_filters( 'sheetsync_product_map_reconciliation_connection_batch', 25 )
		);

		if ( empty( $connection_ids ) ) {
			return $summary;
		}

		$auto_purge = (bool) apply_filters( 'sheetsync_auto_purge_orphaned_product_maps', true );
		$batch      = (int) apply_filters( 'sheetsync_orphaned_product_map_purge_batch', 200 );

		foreach ( $connection_ids as $connection_id ) {
			$connection_id = (int) $connection_id;
			if ( $connection_id < 1 ) {
				continue;
			}

			if ( function_exists( 'sheetsync_is_sync_locked' ) && sheetsync_is_sync_locked( $connection_id ) ) {
				$summary['remaining'] += $repo->count_orphaned_maps( $connection_id );
				continue;
			}

			$before = $repo->count_orphaned_maps( $connection_id );
			if ( $before < 1 ) {
				continue;
			}

			++$summary['connections'];

			if ( function_exists( 'sheetsync_log_stale_product_maps' ) ) {
				sheetsync_log_stale_product_maps( $connection_id );
			} elseif ( $auto_purge ) {
				$result = $repo->reconcile_orphaned_maps( $connection_id, $batch );
				$summary['purged']    += (int) ( $result['purged'] ?? 0 );
				$summary['remaining'] += (int) ( $result['remaining'] ?? 0 );
				continue;
			}

			$after = $repo->count_orphaned_maps( $connection_id );
			$summary['purged']    += max( 0, $before - $after );
			$summary['remaining'] += $after;
		}

		return $summary;
	}
}

if ( ! function_exists( 'sheetsync_queue_sheet_row_clears_for_product' ) ) {
	/**
	 * FIX Major (data-staleness): previously nothing ever told Google Sheets a WC
	 * product/variation was gone — the sheet row kept showing stale price/stock/status
	 * forever. Queue a blank-out of every sheet row this product is mapped to (across all
	 * connections whose direction actually writes to the sheet) via the failed-ops retry
	 * queue, so it happens asynchronously/resiliently rather than blocking the WP request
	 * that's deleting/trashing the product with a live Google API call.
	 */
	function sheetsync_queue_sheet_row_clears_for_product( int $product_id, string $reason ): void {
		if ( $product_id < 1
			|| ! class_exists( 'SheetSync_Product_Map_Repository', false )
			|| ! function_exists( 'sheetsync_enqueue_clear_row_op' )
			|| ! function_exists( 'sheetsync_connection_allows_push' )
		) {
			return;
		}

		$maps = ( new SheetSync_Product_Map_Repository() )->find_all_by_product_id( $product_id );
		foreach ( $maps as $map ) {
			$connection_id = (int) ( $map->connection_id ?? 0 );
			$sheet_row     = (int) ( $map->sheet_row ?? 0 );
			if ( $connection_id < 1 || $sheet_row < 1 ) {
				continue;
			}
			$conn = class_exists( 'SheetSync_Sync_Engine', false )
				? SheetSync_Sync_Engine::get_connection( $connection_id )
				: null;
			if ( ! $conn || ! sheetsync_connection_allows_push( $conn ) ) {
				continue;
			}
			sheetsync_enqueue_clear_row_op( $connection_id, $sheet_row, $reason );
		}
	}
}

if ( ! function_exists( 'sheetsync_handle_product_delete_for_maps' ) ) {
	/**
	 * Queue sheet-row cleanup, then drop product_map rows, when a product or variation is
	 * permanently deleted (fires on "Delete Permanently" / "Empty Trash", not on Trash —
	 * see sheetsync_handle_product_trash_for_maps() for the trash case).
	 */
	function sheetsync_handle_product_delete_for_maps( int $post_id, $post ): void {
		if ( ! $post instanceof WP_Post ) {
			$post = get_post( $post_id );
		}
		if ( ! $post || ! in_array( $post->post_type, array( 'product', 'product_variation' ), true ) ) {
			return;
		}
		if ( ! class_exists( 'SheetSync_Product_Map_Repository', false ) ) {
			return;
		}

		if ( function_exists( 'sheetsync_queue_sheet_row_clears_for_product' ) ) {
			sheetsync_queue_sheet_row_clears_for_product( $post_id, 'Product deleted in WooCommerce.' );
		}

		( new SheetSync_Product_Map_Repository() )->delete_by_product_id( $post_id );
	}
}

if ( ! function_exists( 'sheetsync_handle_product_trash_for_maps' ) ) {
	/**
	 * FIX Major (missed trigger): trashing a product goes through wp_trash_post(), which
	 * updates post_status directly without calling WC_Product::save() — so
	 * woocommerce_update_product never fires and the sheet was never told the product left
	 * the store. Queue a row clear but keep the product_map row (unlike permanent delete)
	 * so untrash can restore data into the same known row instead of appending a new one.
	 */
	function sheetsync_handle_product_trash_for_maps( int $post_id ): void {
		$post = get_post( $post_id );
		if ( ! $post || ! in_array( $post->post_type, array( 'product', 'product_variation' ), true ) ) {
			return;
		}
		if ( function_exists( 'sheetsync_queue_sheet_row_clears_for_product' ) ) {
			sheetsync_queue_sheet_row_clears_for_product( $post_id, 'Product moved to trash in WooCommerce.' );
		}
	}
}

if ( ! function_exists( 'sheetsync_handle_product_untrash_for_maps' ) ) {
	/**
	 * Restoring a trashed product doesn't fire woocommerce_update_product either, so
	 * without this it silently stays absent from the sheet. Mark it dirty on every active
	 * push-capable connection so the next deferred push re-populates its (still-mapped)
	 * row with current data.
	 */
	function sheetsync_handle_product_untrash_for_maps( int $post_id ): void {
		$post = get_post( $post_id );
		if ( ! $post || ! in_array( $post->post_type, array( 'product', 'product_variation' ), true ) ) {
			return;
		}
		if ( ! class_exists( 'SheetSync_Sync_Engine', false ) || ! function_exists( 'sheetsync_mark_product_dirty' ) ) {
			return;
		}
		foreach ( SheetSync_Sync_Engine::get_active_connections( 'products' ) as $conn ) {
			if ( function_exists( 'sheetsync_connection_allows_push' ) && sheetsync_connection_allows_push( $conn ) ) {
				sheetsync_mark_product_dirty( (int) $conn->id, $post_id );
			}
		}
	}
}

if ( ! function_exists( 'sheetsync_sanitize_multisite_stock_targets' ) ) {
	/**
	 * Validate and normalize multisite stock target JSON from settings.
	 */
	function sheetsync_sanitize_multisite_stock_targets( string $raw ): string {
		$raw = trim( $raw );
		if ( $raw === '' ) {
			return '';
		}

		$decoded = json_decode( $raw, true );
		if ( ! is_array( $decoded ) ) {
			return '';
		}

		$clean = array();
		foreach ( $decoded as $row ) {
			if ( ! is_array( $row ) || empty( $row['url'] ) || empty( $row['secret'] ) ) {
				continue;
			}
			$url = esc_url_raw( (string) $row['url'] );
			if ( $url === '' ) {
				continue;
			}
			$clean[] = array(
				'url'    => $url,
				'secret' => trim( sanitize_text_field( (string) $row['secret'] ) ),
			);
		}

		return empty( $clean ) ? '' : wp_json_encode( $clean );
	}
}

if ( ! function_exists( 'sheetsync_cleanup_legacy_rate_limit_options' ) ) {
	/**
	 * Remove legacy per-minute rate limit rows from wp_options (pre-2.0.6).
	 */
	function sheetsync_cleanup_legacy_rate_limit_options(): void {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->query(
			"DELETE FROM {$wpdb->options} WHERE option_name LIKE '_sheetsync_rl_%'"
		);
	}
}

if ( ! function_exists( 'sheetsync_parse_category_id_list' ) ) {
	/**
	 * @return int[]
	 */
	function sheetsync_parse_category_id_list( string $raw ): array {
		if ( '' === trim( $raw ) ) {
			return array();
		}
		$ids = array_filter( array_map( 'absint', explode( ',', str_replace( ' ', '', $raw ) ) ) );
		return array_values( array_unique( $ids ) );
	}
}

if ( ! function_exists( 'sheetsync_sanitize_category_id_list' ) ) {
	/**
	 * Normalize and validate WooCommerce product_cat term IDs for storage.
	 */
	function sheetsync_sanitize_category_id_list( string $raw ): string {
		$ids   = sheetsync_parse_category_id_list( $raw );
		$valid = array();
		foreach ( $ids as $term_id ) {
			$term = get_term( $term_id, 'product_cat' );
			if ( $term && ! is_wp_error( $term ) ) {
				$valid[] = (int) $term->term_id;
			}
		}
		return implode( ',', $valid );
	}
}

if ( ! function_exists( 'sheetsync_get_product_category_picker_options' ) ) {
	/**
	 * Product categories for admin picker UI (hierarchical labels).
	 *
	 * @return array<int, array{id: int, name: string, label: string, count: int, parent: int}>
	 */
	function sheetsync_get_product_category_picker_options(): array {
		if ( ! taxonomy_exists( 'product_cat' ) ) {
			return array();
		}

		$terms = get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'hide_empty' => false,
				'orderby'    => 'name',
				'order'      => 'ASC',
			)
		);
		if ( is_wp_error( $terms ) || empty( $terms ) ) {
			return array();
		}

		$by_id = array();
		foreach ( $terms as $term ) {
			$by_id[ (int) $term->term_id ] = $term;
		}

		$build_label = static function ( WP_Term $term ) use ( $by_id ): string {
			$parts  = array( $term->name );
			$parent = (int) $term->parent;
			$guard  = 0;
			while ( $parent > 0 && isset( $by_id[ $parent ] ) && $guard < 25 ) {
				$parts[] = $by_id[ $parent ]->name;
				$parent  = (int) $by_id[ $parent ]->parent;
				++$guard;
			}
			return implode( ' › ', array_reverse( $parts ) );
		};

		$options = array();
		foreach ( $terms as $term ) {
			$options[] = array(
				'id'     => (int) $term->term_id,
				'name'   => (string) $term->name,
				'label'  => $build_label( $term ),
				'count'  => (int) $term->count,
				'parent' => (int) $term->parent,
			);
		}

		usort(
			$options,
			static function ( array $a, array $b ): int {
				return strcasecmp( (string) $a['label'], (string) $b['label'] );
			}
		);

		return $options;
	}
}

if ( ! function_exists( 'sheetsync_product_category_filter_join_sql' ) ) {
	/**
	 * Category filter join for product + variation queries.
	 * Variations inherit their parent product's categories (matches full export).
	 *
	 * @param array<int|string> $params Populated for prepare().
	 * @return string SQL join fragment (leading space) or empty.
	 */
	function sheetsync_product_category_filter_join_sql( int $connection_id, array &$params, string $alias = 'p' ): string {
		$cat_raw = (string) get_option( 'sheetsync_sync_category_ids_' . $connection_id, '' );
		if ( '' === trim( $cat_raw ) ) {
			return '';
		}
        $term_ids = function_exists( 'sheetsync_parse_category_id_list' )
			? sheetsync_parse_category_id_list( $cat_raw )
			: array_filter( array_map( 'absint', explode( ',', str_replace( ' ', '', $cat_raw ) ) ) );
		if ( empty( $term_ids ) ) {
			return '';
		}
		global $wpdb;
		$cat_ph = implode( ',', array_fill( 0, count( $term_ids ), '%d' ) );
		foreach ( $term_ids as $tid ) {
			$params[] = $tid;
		}
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $alias is a fixed posts-table alias from the caller.
		return " INNER JOIN {$wpdb->term_relationships} tr ON tr.object_id = IF( {$alias}.post_type = 'product_variation', {$alias}.post_parent, {$alias}.ID )
			INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id
				AND tt.taxonomy = 'product_cat' AND tt.term_id IN ({$cat_ph})";
	}
}

if ( ! function_exists( 'sheetsync_count_query_join_for_connection' ) ) {
	/**
	 * Optional category filter join (parents only).
	 *
	 * @param array<int|string> $params Populated for prepare().
	 * @return string SQL join fragment (leading space) or empty.
	 */
	function sheetsync_count_query_join_for_connection( int $connection_id, array &$params ): string {
		$cat_raw = (string) get_option( 'sheetsync_sync_category_ids_' . $connection_id, '' );
		if ( '' === trim( $cat_raw ) ) {
			return '';
		}
		$term_ids = function_exists( 'sheetsync_parse_category_id_list' )
			? sheetsync_parse_category_id_list( $cat_raw )
			: array_filter( array_map( 'absint', explode( ',', str_replace( ' ', '', $cat_raw ) ) ) );
		if ( empty( $term_ids ) ) {
			return '';
		}
		global $wpdb;
		$cat_ph = implode( ',', array_fill( 0, count( $term_ids ), '%d' ) );
		foreach ( $term_ids as $tid ) {
			$params[] = $tid;
		}
		return " INNER JOIN {$wpdb->term_relationships} tr ON tr.object_id = p.ID
			INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id
				AND tt.taxonomy = 'product_cat' AND tt.term_id IN ({$cat_ph})";
	}
}

if ( ! function_exists( 'sheetsync_api_error_is_grid_limits' ) ) {
	/**
	 * Google Sheets rejected a range outside the tab grid (default tabs are often 1000×26).
	 */
	function sheetsync_api_error_is_grid_limits( string $message ): bool {
		$message = strtolower( $message );
		return str_contains( $message, 'exceeds grid limits' )
			|| str_contains( $message, 'max rows' )
			|| str_contains( $message, 'max columns' );
	}
}

if ( ! function_exists( 'sheetsync_api_error_is_quota' ) ) {
	/**
	 * Google Sheets API write/read quota (HTTP 429 or quota message in body).
	 */
	function sheetsync_api_error_is_quota( string $message ): bool {
		$message = strtolower( $message );
		return str_contains( $message, 'quota exceeded' )
			|| str_contains( $message, 'rate limit' )
			|| str_contains( $message, '429' );
	}
}

if ( ! function_exists( 'sheetsync_pause_for_sheets_quota' ) ) {
	/**
	 * Back off before retrying writes (background jobs only).
	 */
	function sheetsync_pause_for_sheets_quota(): void {
		if ( defined( 'SHEETSYNC_BG_SYNC' ) && SHEETSYNC_BG_SYNC ) {
			sleep( (int) apply_filters( 'sheetsync_quota_pause_seconds', 60 ) );
		}
	}
}

if ( ! function_exists( 'sheetsync_export_batch_delay_seconds' ) ) {
	/**
	 * Delay before the next export batch (Action Scheduler) — longer after quota/errors.
	 */
	function sheetsync_export_batch_delay_seconds( int $errors = 0, string $direction = '', ?object $job = null ): int {
		if ( $errors > 0 ) {
			return (int) apply_filters( 'sheetsync_export_batch_delay_on_error', 60 );
		}
		if ( 'bootstrap' !== $direction ) {
			return (int) apply_filters( 'sheetsync_export_batch_delay_default', 10 );
		}

		$total = $job ? max( 0, (int) ( $job->total_estimate ?? 0 ) ) : 0;
		if ( $total > 0 && $total <= 200 ) {
			return (int) apply_filters( 'sheetsync_export_batch_delay_bootstrap_small', 2 );
		}
		if ( $total > 500 ) {
			return (int) apply_filters( 'sheetsync_export_batch_delay_bootstrap_large', 15 );
		}

		return (int) apply_filters( 'sheetsync_export_batch_delay_bootstrap', 5 );
	}
}

if ( ! function_exists( 'sheetsync_count_exportable_products' ) ) {
	/**
	 * Count sheet rows for export (parent products + variation rows).
	 */
	function sheetsync_count_exportable_products( int $connection_id ): int {
		$breakdown = sheetsync_count_exportable_breakdown( $connection_id );
		return (int) ( $breakdown['sheet_rows'] ?? 0 );
	}
}

if ( ! function_exists( 'sheetsync_load_products_batch' ) ) {
	/**
	 * Batch-load WooCommerce products (single query instead of N× wc_get_product).
	 *
	 * @param int[] $product_ids
	 * @return array<int, WC_Product>
	 */
	function sheetsync_load_products_batch( array $product_ids ): array {
		$ids = array_values(
			array_unique(
				array_filter( array_map( 'absint', $product_ids ) )
			)
		);
		if ( empty( $ids ) ) {
			return array();
		}

		$by_id = array();
		if ( ! function_exists( 'wc_get_products' ) ) {
			return $by_id;
		}

		$statuses = class_exists( 'SheetSync_Export_Order', false )
			? SheetSync_Export_Order::export_post_statuses()
			: array( 'publish', 'draft', 'private', 'pending', 'future' );

		$products = wc_get_products(
			array(
				'include' => $ids,
				'limit'   => count( $ids ),
				'status'  => $statuses,
				'return'  => 'objects',
			)
		);
		if ( is_array( $products ) ) {
			foreach ( $products as $product ) {
				if ( $product instanceof WC_Product ) {
					$by_id[ (int) $product->get_id() ] = $product;
				}
			}
		}

		return $by_id;
	}
}

if ( ! function_exists( 'sheetsync_export_catalog_revision' ) ) {
	/**
	 * Lightweight fingerprint for exportable catalog size (invalidates breakdown cache on change).
	 */
	function sheetsync_export_catalog_revision( int $connection_id ): string {
		global $wpdb;

		$statuses = class_exists( 'SheetSync_Export_Order', false )
			? SheetSync_Export_Order::export_post_statuses()
			: array( 'publish', 'draft', 'private', 'pending', 'future' );
		$status_ph = implode( ',', array_fill( 0, count( $statuses ), '%s' ) );
		$params    = $statuses;

		$join = function_exists( 'sheetsync_count_query_join_for_connection' )
			? sheetsync_count_query_join_for_connection( $connection_id, $params )
			: '';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$sql = "SELECT MAX(p.post_modified_gmt), COUNT(DISTINCT p.ID) FROM {$wpdb->posts} p {$join}
			WHERE p.post_type IN ('product','product_variation') AND p.post_status IN ({$status_ph})";

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
		$row = $wpdb->get_row( sheetsync_wpdb_prepare( $sql, $params ), ARRAY_N );
		$cat = (string) get_option( 'sheetsync_sync_category_ids_' . $connection_id, '' );

		return md5(
			implode(
				'|',
				array(
					(string) ( $row[0] ?? '' ),
					(string) ( $row[1] ?? '0' ),
					$cat,
					implode( ',', $statuses ),
				)
			)
		);
	}
}

if ( ! function_exists( 'sheetsync_invalidate_export_breakdown_cache' ) ) {
	/**
	 * Clear cached export row counts after catalog changes.
	 */
	function sheetsync_invalidate_export_breakdown_cache( int $connection_id ): void {
		delete_transient( 'sheetsync_export_breakdown_' . max( 0, $connection_id ) );
		delete_transient( 'sheetsync_export_dup_audit_' . max( 0, $connection_id ) );
	}
}

if ( ! function_exists( 'sheetsync_count_exportable_breakdown' ) ) {
	/**
	 * Sheet row count = parents + variations (variable products export multiple rows).
	 *
	 * @return array{sheet_rows: int, parent_products: int, variations: int, trashed_parents: int}
	 */
	function sheetsync_count_exportable_breakdown( int $connection_id ): array {
		$revision  = function_exists( 'sheetsync_export_catalog_revision' )
			? sheetsync_export_catalog_revision( $connection_id )
			: '';
		$cache_key = 'sheetsync_export_breakdown_' . $connection_id;
		$cached    = get_transient( $cache_key );
		if ( is_array( $cached )
			&& isset( $cached['data'] )
			&& is_array( $cached['data'] )
			&& (string) ( $cached['revision'] ?? '' ) === $revision
			&& $revision !== '' ) {
			return $cached['data'];
		}

		global $wpdb;

		$active_statuses = class_exists( 'SheetSync_Export_Order', false )
			? SheetSync_Export_Order::export_post_statuses()
			: array( 'publish', 'draft', 'private', 'pending', 'future' );
		$active_ph       = implode( ',', array_fill( 0, count( $active_statuses ), '%s' ) );

		$count_type = static function ( string $post_type, string $status_sql, array $statuses, int $connection_id ) use ( $wpdb ): int {
			$params = array_merge( array( $post_type ), $statuses );
			$join   = sheetsync_count_query_join_for_connection( $connection_id, $params );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$sql = "SELECT COUNT(DISTINCT p.ID) FROM {$wpdb->posts} p {$join}
				WHERE p.post_type = %s AND p.post_status IN ({$status_sql})";
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
			return (int) $wpdb->get_var( sheetsync_wpdb_prepare( $sql, $params ) );
		};

		$parents = $count_type( 'product', $active_ph, $active_statuses, $connection_id );

		// Variations: only those with a valid parent product (same rule as export).
		$var_params  = array_merge( array( 'product' ), $active_statuses );
		$parent_join = sheetsync_count_query_join_for_connection( $connection_id, $var_params );
		$parent_join = str_replace( 'tr.object_id = p.ID', 'tr.object_id = parent.ID', $parent_join );
		$var_params  = array_merge( $var_params, array( 'product_variation' ), $active_statuses );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$var_sql = "SELECT COUNT(DISTINCT v.ID) FROM {$wpdb->posts} v
			INNER JOIN {$wpdb->posts} parent ON parent.ID = v.post_parent
				AND parent.post_type = %s AND parent.post_status IN ({$active_ph})
			{$parent_join}
			WHERE v.post_type = %s AND v.post_status IN ({$active_ph})";
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
		$variations = (int) $wpdb->get_var( sheetsync_wpdb_prepare( $var_sql, $var_params ) );

		$trashed = $count_type( 'product', '%s', array( 'trash' ), $connection_id );

		// Orphan variations (no valid parent) — not exported; shown for diagnostics only.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$orphan_sql = "SELECT COUNT(*) FROM {$wpdb->posts} v
			LEFT JOIN {$wpdb->posts} parent ON parent.ID = v.post_parent AND parent.post_type = 'product'
				AND parent.post_status IN ({$active_ph})
			WHERE v.post_type = 'product_variation' AND v.post_status IN ({$active_ph})
			AND parent.ID IS NULL";
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
		$orphan_variations = (int) $wpdb->get_var(
			sheetsync_wpdb_prepare( $orphan_sql, array_merge( $active_statuses, $active_statuses ) )
		);

		$audit = array( 'total' => 0, 'unique' => 0, 'duplicate_ids' => 0 );
		if ( class_exists( 'SheetSync_Export_Order', false ) ) {
			$sheet_rows = $parents + $variations;
			$audit_threshold = (int) apply_filters( 'sheetsync_export_dup_audit_max_rows', 3000 );
			if ( $sheet_rows <= $audit_threshold ) {
				$audit_cache_key = 'sheetsync_export_dup_audit_' . $connection_id;
				$cached_audit    = get_transient( $audit_cache_key );
				if ( is_array( $cached_audit ) ) {
					$audit = $cached_audit;
				} else {
					$audit = SheetSync_Export_Order::audit_export_id_uniqueness( $connection_id );
					set_transient( $audit_cache_key, $audit, 15 * MINUTE_IN_SECONDS );
				}
			}
		}

		$result = array(
			'sheet_rows'          => $parents + $variations,
			'parent_products'     => $parents,
			'variations'          => $variations,
			'trashed_parents'     => $trashed,
			'orphan_variations'   => $orphan_variations,
			'export_duplicate_ids' => (int) ( $audit['duplicate_ids'] ?? 0 ),
		);

		if ( $revision !== '' ) {
			set_transient(
				$cache_key,
				array(
					'revision' => $revision,
					'data'     => $result,
				),
				(int) apply_filters( 'sheetsync_export_breakdown_cache_ttl', HOUR_IN_SECONDS )
			);
		}

		return $result;
	}
}

if ( ! function_exists( 'sheetsync_cache_sheet_row_stats' ) ) {
	/**
	 * Cache sheet row breakdown from the latest "Check sheet" validation run.
	 *
	 * @param array{simple?: int, variable_parents?: int, variations?: int, total_rows?: int, rows_checked?: int} $stats
	 */
	function sheetsync_cache_sheet_row_stats( int $connection_id, array $stats ): void {
		if ( $connection_id <= 0 ) {
			return;
		}
		$simple   = max( 0, (int) ( $stats['simple'] ?? 0 ) );
		$parents  = max( 0, (int) ( $stats['variable_parents'] ?? 0 ) );
		$vars     = max( 0, (int) ( $stats['variations'] ?? 0 ) );
		$total    = max( 0, (int) ( $stats['total_rows'] ?? ( $simple + $parents + $vars ) ) );
		if ( $total <= 0 ) {
			return;
		}
		set_transient(
			'sheetsync_sheet_row_stats_' . $connection_id,
			array(
				'simple'            => $simple,
				'variable_parents'  => $parents,
				'variations'        => $vars,
				'total_rows'        => $total,
				'rows_checked'      => max( 0, (int) ( $stats['rows_checked'] ?? 0 ) ),
				'cached_at'         => time(),
			),
			(int) apply_filters( 'sheetsync_sheet_row_stats_cache_ttl', DAY_IN_SECONDS )
		);
	}
}

if ( ! function_exists( 'sheetsync_get_cached_sheet_row_stats' ) ) {
	/**
	 * @return array{simple: int, variable_parents: int, variations: int, total_rows: int, rows_checked?: int, cached_at?: int}|null
	 */
	function sheetsync_get_cached_sheet_row_stats( int $connection_id ): ?array {
		if ( $connection_id <= 0 ) {
			return null;
		}
		$cached = get_transient( 'sheetsync_sheet_row_stats_' . $connection_id );
		return is_array( $cached ) && (int) ( $cached['total_rows'] ?? 0 ) > 0 ? $cached : null;
	}
}

if ( ! function_exists( 'sheetsync_connection_row_breakdown' ) ) {
	/**
	 * Row counts for UI and import estimates — sheet-first for import/display, WC catalog for export.
	 *
	 * @param string $context export|import|display|pull
	 * @return array{
	 *   sheet_rows: int,
	 *   parent_products: int,
	 *   variations: int,
	 *   simple?: int,
	 *   variable_parents?: int,
	 *   source: string,
	 *   trashed_parents?: int,
	 *   orphan_variations?: int,
	 *   export_duplicate_ids?: int
	 * }
	 */
	function sheetsync_connection_row_breakdown( int $connection_id, string $context = 'display' ): array {
		$context = strtolower( trim( $context ) );
		if ( 'export' === $context || 'bootstrap' === $context || 'push' === $context ) {
			$wc = sheetsync_count_exportable_breakdown( $connection_id );
			return array_merge(
				$wc,
				array( 'source' => 'wc_catalog' )
			);
		}

		$empty = array(
			'sheet_rows'      => 0,
			'parent_products' => 0,
			'variations'      => 0,
			'simple'          => 0,
			'variable_parents'=> 0,
			'source'          => 'unknown',
		);

		if ( $connection_id <= 0 ) {
			return $empty;
		}

		$from_stats = static function ( array $stats, string $source ): array {
			$simple  = max( 0, (int) ( $stats['simple'] ?? 0 ) );
			$parents = max( 0, (int) ( $stats['variable_parents'] ?? 0 ) );
			$vars    = max( 0, (int) ( $stats['variations'] ?? 0 ) );
			$total   = max( 0, (int) ( $stats['total_rows'] ?? ( $simple + $parents + $vars ) ) );
			return array(
				'sheet_rows'       => $total,
				'parent_products'  => $simple + $parents,
				'variations'       => $vars,
				'simple'           => $simple,
				'variable_parents' => $parents,
				'source'           => $source,
			);
		};

		$cached = sheetsync_get_cached_sheet_row_stats( $connection_id );
		if ( is_array( $cached ) ) {
			return $from_stats( $cached, 'validation' );
		}

		if ( class_exists( 'SheetSync_Product_Map_Repository', false ) ) {
			$mapped = ( new SheetSync_Product_Map_Repository() )->count_for_connection( $connection_id );
			if ( $mapped > 0 ) {
				return array(
					'sheet_rows'      => $mapped,
					'parent_products' => $mapped,
					'variations'      => 0,
					'simple'          => 0,
					'variable_parents'=> 0,
					'source'          => 'product_map',
				);
			}
		}

		if ( class_exists( 'SheetSync_Sync_Engine', false ) ) {
			$conn = SheetSync_Sync_Engine::get_connection( $connection_id );
			if ( $conn && function_exists( 'sheetsync_product_sheet_last_data_row' ) ) {
				$header_row = max( 1, (int) ( $conn->header_row ?? 1 ) );
				$last_row   = sheetsync_product_sheet_last_data_row( $conn, false );
				$estimate   = max( 0, $last_row - $header_row );
				if ( $estimate > 0 ) {
					return array(
						'sheet_rows'      => $estimate,
						'parent_products' => $estimate,
						'variations'      => 0,
						'simple'          => 0,
						'variable_parents'=> 0,
						'source'          => 'sheet_sku_scan',
					);
				}
			}
		}

		$wc = sheetsync_count_exportable_breakdown( $connection_id );
		return array_merge(
			$wc,
			array(
				'source' => 'wc_catalog',
			)
		);
	}
}

if ( ! function_exists( 'sheetsync_count_importable_sheet_rows' ) ) {
	/**
	 * Sheet row estimate for Sheet → WooCommerce sync UI and job totals.
	 */
	function sheetsync_count_importable_sheet_rows( int $connection_id ): int {
		$breakdown = sheetsync_connection_row_breakdown( $connection_id, 'import' );
		return (int) ( $breakdown['sheet_rows'] ?? 0 );
	}
}

if ( ! function_exists( 'sheetsync_get_setup_progress_defaults' ) ) {
	/**
	 * Default setup wizard / checklist step flags.
	 *
	 * @return array<string, bool>
	 */
	function sheetsync_get_setup_progress_defaults(): array {
		return array(
			'google_connected'   => false,
			'sheet_shared'       => false,
			'connection_created' => false,
			'template_written'   => false,
			'first_sync_done'    => false,
			'realtime_enabled'   => false,
		);
	}
}

if ( ! function_exists( 'sheetsync_parse_spreadsheet_id' ) ) {
	/**
	 * Extract spreadsheet ID from a full Google Sheets URL or return the input if already an ID.
	 */
	function sheetsync_parse_spreadsheet_id( string $input ): string {
		$input = trim( $input );
		if ( $input === '' ) {
			return '';
		}
		if ( preg_match( '#spreadsheets/d/([a-zA-Z0-9_-]+)#', $input, $matches ) ) {
			return $matches[1];
		}
		return sanitize_text_field( $input );
	}
}

if ( ! function_exists( 'sheetsync_get_connections_for_dashboard_export' ) ) {
	/**
	 * Sheet connections that can populate Store Reports export targets.
	 *
	 * @return array<int, array{id: int, name: string, spreadsheet_id: string, sheet_name: string, edit_url: string, label: string}>
	 */
	function sheetsync_get_connections_for_dashboard_export(): array {
		global $wpdb;

		$connections = wp_cache_get( 'sheetsync_all_connections', 'sheetsync' );
		if ( false === $connections ) {
			$connections = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
				"SELECT * FROM {$wpdb->prefix}sheetsync_connections ORDER BY name ASC"
			);
			wp_cache_set( 'sheetsync_all_connections', $connections, 'sheetsync', MINUTE_IN_SECONDS * 5 );
		}

		$items = array();
		foreach ( (array) $connections as $conn ) {
			$conn_id = (int) ( $conn->id ?? 0 );
			if ( $conn_id < 1 ) {
				continue;
			}

			$spreadsheet_id = sheetsync_parse_spreadsheet_id( (string) ( $conn->spreadsheet_id ?? '' ) );
			if ( $spreadsheet_id === '' ) {
				continue;
			}

			$sheet_name = trim( (string) ( $conn->sheet_name ?? '' ) );
			$name       = trim( (string) ( $conn->name ?? '' ) );
			if ( $name === '' ) {
				$name = sprintf(
					/* translators: %d: connection ID */
					__( 'Connection #%d', 'sheetsync-for-woocommerce' ),
					$conn_id
				);
			}

			$label = $sheet_name !== ''
				? $name . ' · ' . $sheet_name
				: $name;

			$items[] = array(
				'id'             => $conn_id,
				'name'           => $name,
				'spreadsheet_id' => $spreadsheet_id,
				'sheet_name'     => $sheet_name,
				'edit_url'       => admin_url( 'admin.php?page=sheetsync&sheetsync_action=edit&connection_id=' . $conn_id ),
				'label'          => $label,
			);
		}

		return $items;
	}
}

if ( ! function_exists( 'sheetsync_find_connections_by_spreadsheet_id' ) ) {
	/**
	 * Connections that share a spreadsheet ID (optionally prioritize an exact tab name).
	 *
	 * @return array<int, array{id: int, name: string, spreadsheet_id: string, sheet_name: string, edit_url: string, label: string}>
	 */
	function sheetsync_find_connections_by_spreadsheet_id( string $spreadsheet_id, string $sheet_name = '' ): array {
		$spreadsheet_id = sheetsync_parse_spreadsheet_id( $spreadsheet_id );
		if ( $spreadsheet_id === '' ) {
			return array();
		}

		$sheet_name = trim( $sheet_name );
		$matches    = array();
		foreach ( sheetsync_get_connections_for_dashboard_export() as $conn ) {
			if ( $conn['spreadsheet_id'] !== $spreadsheet_id ) {
				continue;
			}
			$matches[] = $conn;
		}

		if ( $sheet_name !== '' && count( $matches ) > 1 ) {
			usort(
				$matches,
				static function ( array $a, array $b ) use ( $sheet_name ): int {
					$a_exact = strcasecmp( $a['sheet_name'], $sheet_name ) === 0 ? 0 : 1;
					$b_exact = strcasecmp( $b['sheet_name'], $sheet_name ) === 0 ? 0 : 1;
					if ( $a_exact !== $b_exact ) {
						return $a_exact <=> $b_exact;
					}
					return strcasecmp( $a['name'], $b['name'] );
				}
			);
		}

		return $matches;
	}
}

if ( ! function_exists( 'sheetsync_resolve_dashboard_export_connection' ) ) {
	/**
	 * Best matching connection for a dashboard export target.
	 *
	 * @return array{id: int, name: string, spreadsheet_id: string, sheet_name: string, edit_url: string, label: string}|null
	 */
	function sheetsync_resolve_dashboard_export_connection( string $spreadsheet_id, string $sheet_name = '' ): ?array {
		$matches = sheetsync_find_connections_by_spreadsheet_id( $spreadsheet_id, $sheet_name );
		if ( empty( $matches ) ) {
			return null;
		}

		$sheet_name = trim( $sheet_name );
		if ( $sheet_name !== '' ) {
			foreach ( $matches as $conn ) {
				if ( strcasecmp( $conn['sheet_name'], $sheet_name ) === 0 ) {
					return $conn;
				}
			}
		}

		return $matches[0];
	}
}

if ( ! function_exists( 'sheetsync_dashboard_export_sheet_url' ) ) {
	function sheetsync_dashboard_export_sheet_url( string $spreadsheet_id, string $sheet_name = '' ): string {
		$spreadsheet_id = sheetsync_parse_spreadsheet_id( $spreadsheet_id );
		if ( $spreadsheet_id === '' ) {
			return '';
		}

		unset( $sheet_name );

		return 'https://docs.google.com/spreadsheets/d/' . rawurlencode( $spreadsheet_id ) . '/edit';
	}
}

if ( ! function_exists( 'sheetsync_prepare_dashboard_export_response' ) ) {
	/**
	 * Attach spreadsheet + connection context to a dashboard export API/log payload.
	 *
	 * @param array<string, mixed> $result
	 * @return array<string, mixed>
	 */
	function sheetsync_prepare_dashboard_export_response( array $result, string $spreadsheet_id, string $sheet_name ): array {
		$spreadsheet_id = sheetsync_parse_spreadsheet_id( $spreadsheet_id );
		$sheet_name     = trim( $sheet_name );

		$result['spreadsheet_id'] = $spreadsheet_id;
		if ( $sheet_name !== '' ) {
			$result['sheet_name'] = $sheet_name;
		}
		if ( empty( $result['sheet_url'] ) && $spreadsheet_id !== '' ) {
			$result['sheet_url'] = sheetsync_dashboard_export_sheet_url( $spreadsheet_id, $sheet_name );
		}

		$conn = sheetsync_resolve_dashboard_export_connection( $spreadsheet_id, $sheet_name );
		if ( $conn ) {
			$result['connection_id']      = $conn['id'];
			$result['connection_name']    = $conn['name'];
			$result['connection_url']     = $conn['edit_url'];
			$result['connections_count']  = count( sheetsync_find_connections_by_spreadsheet_id( $spreadsheet_id ) );
		}

		return $result;
	}
}

if ( ! function_exists( 'sheetsync_enrich_dashboard_export_log_meta' ) ) {
	/**
	 * @param array<string, mixed> $meta
	 * @return array<string, mixed>
	 */
	function sheetsync_enrich_dashboard_export_log_meta( array $meta ): array {
		return sheetsync_prepare_dashboard_export_response( $meta, (string) ( $meta['spreadsheet_id'] ?? '' ), (string) ( $meta['sheet_name'] ?? '' ) );
	}
}

if ( ! function_exists( 'sheetsync_format_dashboard_export_log_entry' ) ) {
	/**
	 * @param array<string, mixed> $entry
	 * @return array<string, mixed>
	 */
	function sheetsync_format_dashboard_export_log_entry( array $entry ): array {
		$meta  = is_array( $entry['meta'] ?? null ) ? $entry['meta'] : array();
		$meta  = sheetsync_enrich_dashboard_export_log_meta( $meta );
		$entry['meta']            = $meta;
		$entry['spreadsheet_id']  = (string) ( $meta['spreadsheet_id'] ?? '' );
		$entry['sheet_name']      = (string) ( $meta['sheet_name'] ?? '' );
		$entry['sheet_url']       = (string) ( $meta['sheet_url'] ?? '' );
		$entry['connection_id']   = (int) ( $meta['connection_id'] ?? 0 );
		$entry['connection_name'] = (string) ( $meta['connection_name'] ?? '' );
		$entry['connection_url']  = (string) ( $meta['connection_url'] ?? '' );
		$entry['rows_written']      = (int) ( $meta['rows_written'] ?? 0 );

		return $entry;
	}
}

if ( ! function_exists( 'sheetsync_has_verified_realtime_sync' ) ) {
	/**
	 * True when Apps Script / webhook has successfully reached the site for an enabled connection.
	 */
	function sheetsync_has_verified_realtime_sync(): bool {
		$auto_sync = get_option( 'sheetsync_auto_sync_settings', array() );
		if ( ! is_array( $auto_sync ) ) {
			return false;
		}
		foreach ( $auto_sync as $conn_id => $enabled ) {
			if ( ! $enabled || (int) $conn_id < 1 ) {
				continue;
			}
			if ( (int) get_option( 'sheetsync_webhook_verified_' . (int) $conn_id, 0 ) > 0 ) {
				return true;
			}
		}
		return false;
	}
}

if ( ! function_exists( 'sheetsync_refresh_setup_progress' ) ) {
	/**
	 * Merge stored flags with detectable state from the database and options.
	 *
	 * @return array<string, bool>
	 */
	function sheetsync_refresh_setup_progress(): array {
		global $wpdb;

		$stored   = get_option( 'sheetsync_setup_progress', array() );
		$progress = array_merge(
			sheetsync_get_setup_progress_defaults(),
			is_array( $stored ) ? $stored : array()
		);

		if ( class_exists( 'SheetSync_Google_Auth', false ) && SheetSync_Google_Auth::get_account_email() !== '' ) {
			$progress['google_connected'] = true;
		}

		$conn_count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}sheetsync_connections" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		if ( $conn_count > 0 ) {
			$progress['connection_created'] = true;
		}

		$synced_count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}sheetsync_connections WHERE last_sync_at IS NOT NULL" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		if ( $synced_count > 0 ) {
			$progress['first_sync_done'] = true;
		}

		$progress['realtime_enabled'] = function_exists( 'sheetsync_has_verified_realtime_sync' )
			? sheetsync_has_verified_realtime_sync()
			: false;

		$template_written = get_option( 'sheetsync_template_written_connections', array() );
		if ( is_array( $template_written ) && ! empty( $template_written ) ) {
			$progress['template_written'] = true;
		}

		update_option( 'sheetsync_setup_progress', $progress, false );

		return $progress;
	}
}

if ( ! function_exists( 'sheetsync_get_setup_progress' ) ) {
	/**
	 * Central setup progress for wizard, checklist, and progress bar.
	 *
	 * @return array<string, bool>
	 */
	function sheetsync_get_setup_progress(): array {
		return sheetsync_refresh_setup_progress();
	}
}

if ( ! function_exists( 'sheetsync_update_setup_progress' ) ) {
	/**
	 * Update a single setup step flag.
	 */
	function sheetsync_update_setup_progress( string $step, bool $value = true ): void {
		$allowed = array_keys( sheetsync_get_setup_progress_defaults() );
		if ( ! in_array( $step, $allowed, true ) ) {
			return;
		}

		$progress         = sheetsync_get_setup_progress();
		$progress[ $step ] = $value;
		update_option( 'sheetsync_setup_progress', $progress, false );
	}
}

if ( ! function_exists( 'sheetsync_get_setup_progress_percent' ) ) {
	function sheetsync_get_setup_progress_percent( ?array $progress = null ): int {
		$progress = $progress ?? sheetsync_get_setup_progress();
		$steps    = sheetsync_get_setup_progress_defaults();
		$done     = 0;
		foreach ( array_keys( $steps ) as $key ) {
			if ( ! empty( $progress[ $key ] ) ) {
				++$done;
			}
		}
		return (int) round( ( $done / max( 1, count( $steps ) ) ) * 100 );
	}
}

if ( ! function_exists( 'sheetsync_get_setup_steps_config' ) ) {
	/**
	 * Ordered setup steps with labels and admin URLs for the progress UI.
	 *
	 * @return array<int, array{key: string, label: string, url: string, optional?: bool}>
	 */
	function sheetsync_get_setup_steps_config(): array {
		$first_conn_id = 0;
		global $wpdb;
		$first_conn_id = (int) $wpdb->get_var( "SELECT id FROM {$wpdb->prefix}sheetsync_connections ORDER BY id ASC LIMIT 1" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

		$edit_url = $first_conn_id
			? admin_url( "admin.php?page=sheetsync&sheetsync_action=edit&connection_id={$first_conn_id}" )
			: admin_url( 'admin.php?page=sheetsync&sheetsync_action=new' );

		return array(
			array(
				'key'   => 'google_connected',
				'label' => __( 'Connect Google', 'sheetsync-for-woocommerce' ),
				'url'   => admin_url( 'admin.php?page=sheetsync-settings' ),
			),
			array(
				'key'   => 'sheet_shared',
				'label' => __( 'Share your sheet', 'sheetsync-for-woocommerce' ),
				'url'   => $edit_url . '#tab-connection',
			),
			array(
				'key'   => 'connection_created',
				'label' => __( 'Create connection', 'sheetsync-for-woocommerce' ),
				'url'   => admin_url( 'admin.php?page=sheetsync&sheetsync_action=new' ),
			),
			array(
				'key'   => 'template_written',
				'label' => __( 'Set up sheet template', 'sheetsync-for-woocommerce' ),
				'url'   => $edit_url . '#tab-sync',
			),
			array(
				'key'   => 'first_sync_done',
				'label' => __( 'Run Sync now once', 'sheetsync-for-woocommerce' ),
				'url'   => $edit_url . '#tab-sync',
			),
			array(
				'key'      => 'realtime_enabled',
				'label'    => __( 'Optional: automatic sheet updates', 'sheetsync-for-woocommerce' ),
				'url'      => $edit_url . '#tab-sync',
				'optional' => true,
			),
		);
	}
}

if ( ! function_exists( 'sheetsync_get_next_setup_step' ) ) {
	/**
	 * First incomplete required step (skips optional realtime until required steps are done).
	 *
	 * @return array{key: string, label: string, url: string}|null
	 */
	function sheetsync_get_next_setup_step( ?array $progress = null ): ?array {
		$progress = $progress ?? sheetsync_get_setup_progress();

		foreach ( sheetsync_get_setup_steps_config() as $step ) {
			if ( ! empty( $step['optional'] ) ) {
				continue;
			}
			if ( empty( $progress[ $step['key'] ] ) ) {
				return $step;
			}
		}

		foreach ( sheetsync_get_setup_steps_config() as $step ) {
			if ( ! empty( $step['optional'] ) && empty( $progress[ $step['key'] ] ) ) {
				return $step;
			}
		}

		return null;
	}
}

if ( ! function_exists( 'sheetsync_mark_template_written' ) ) {
	function sheetsync_mark_template_written( int $connection_id ): void {
		$written = get_option( 'sheetsync_template_written_connections', array() );
		if ( ! is_array( $written ) ) {
			$written = array();
		}
		$written[ $connection_id ] = true;
		update_option( 'sheetsync_template_written_connections', $written, false );
		sheetsync_update_setup_progress( 'template_written', true );
	}
}

if ( ! function_exists( 'sheetsync_get_wizard_state' ) ) {
	/**
	 * @return array<string, mixed>
	 */
	function sheetsync_get_wizard_state( ?int $user_id = null ): array {
		$user_id = $user_id ?? get_current_user_id();
		$stored  = get_user_meta( $user_id, 'sheetsync_wizard_state', true );
		$defaults = array(
			'step'            => 1,
			'skipped'         => false,
			'completed'       => false,
			'sync_direction'  => 'sheets_to_wc',
			'connection_id'   => 0,
			'spreadsheet_id'  => '',
			'sheet_name'      => 'Sheet1',
			'connection_name' => '',
			'sheet_mode'      => 'new',
			'sheet_setup_done'=> false,
			'first_sync_done' => false,
			'sheet_tested'    => false,
		);
		return array_merge( $defaults, is_array( $stored ) ? $stored : array() );
	}
}

if ( ! function_exists( 'sheetsync_save_wizard_state' ) ) {
	/**
	 * @param array<string, mixed> $patch
	 */
	function sheetsync_save_wizard_state( array $patch, ?int $user_id = null ): array {
		$user_id = $user_id ?? get_current_user_id();
		$state   = array_merge( sheetsync_get_wizard_state( $user_id ), $patch );
		update_user_meta( $user_id, 'sheetsync_wizard_state', $state );
		return $state;
	}
}

if ( ! function_exists( 'sheetsync_wizard_is_complete' ) ) {
	function sheetsync_wizard_is_complete( ?int $user_id = null ): bool {
		$state = sheetsync_get_wizard_state( $user_id );
		if ( ! empty( $state['skipped'] ) || ! empty( $state['completed'] ) ) {
			return true;
		}
		$progress = sheetsync_get_setup_progress();
		return ! empty( $progress['first_sync_done'] );
	}
}

if ( ! function_exists( 'sheetsync_user_can_access_admin' ) ) {
	/**
	 * Whether the current user may access SheetSync admin screens.
	 */
	function sheetsync_user_can_access_admin(): bool {
		foreach ( array( 'manage_woocommerce', 'manage_options', 'edit_shop_orders' ) as $cap ) {
			if ( current_user_can( $cap ) ) {
				return true;
			}
		}
		return false;
	}
}

if ( ! function_exists( 'sheetsync_should_redirect_to_wizard' ) ) {
	function sheetsync_should_redirect_to_wizard(): bool {
		if ( ! is_admin() || wp_doing_ajax() || wp_doing_cron() ) {
			return false;
		}
		if ( ! sheetsync_user_can_access_admin() ) {
			return false;
		}
		if ( sheetsync_wizard_is_complete() ) {
			return false;
		}
		return (bool) get_option( 'sheetsync_redirect_to_wizard', false );
	}
}

if ( ! function_exists( 'sheetsync_get_action_scheduler_health' ) ) {
	/**
	 * Detect Action Scheduler backlog (past-due pending actions).
	 *
	 * @return array{ok: bool, past_due: int, message: string, tools_url: string}
	 */
	function sheetsync_get_action_scheduler_health(): array {
		$tools_url = admin_url( 'admin.php?page=wc-status&tab=action-scheduler' );
		$past_due  = 0;

		if ( function_exists( 'as_get_scheduled_actions' ) && function_exists( 'as_get_datetime_object' ) ) {
			$now = as_get_datetime_object();
			// Site-wide past-due (matches WooCommerce → Status warning).
			$all_past = as_get_scheduled_actions(
				array(
					'status'       => 'pending',
					'date'         => $now,
					'date_compare' => '<',
					'per_page'     => 100,
				),
				'ids'
			);
			$past_due = is_array( $all_past ) ? count( $all_past ) : 0;
		} elseif ( class_exists( 'ActionScheduler', false ) && method_exists( ActionScheduler::store(), 'extra_action_counts' ) ) {
			$extra    = ActionScheduler::store()->extra_action_counts();
			$past_due = (int) ( $extra['past-due'] ?? 0 );
		}

		$ok = $past_due < 5;

		if ( $past_due >= 5 ) {
			$message = sprintf(
				/* translators: 1: number of past-due actions */
				__( '%1$d background tasks are overdue. Large exports may stall until Action Scheduler runs. Open WooCommerce → Status → Scheduled Actions and run pending actions, or fix WP-Cron.', 'sheetsync-for-woocommerce' ),
				$past_due
			);
		} else {
			$message = __( 'Background task queue looks healthy.', 'sheetsync-for-woocommerce' );
		}

		return array(
			'ok'        => $ok,
			'past_due'  => $past_due,
			'message'   => $message,
			'tools_url' => $tools_url,
		);
	}
}

if ( ! function_exists( 'sheetsync_get_automation_hub_summary' ) ) {
	/**
	 * Aggregated automation state for the Automation Hub admin page.
	 *
	 * @return array<string, mixed>
	 */
	function sheetsync_get_automation_hub_summary(): array {
		global $wpdb;

		$settings = get_option( 'sheetsync_settings', array() );
		if ( ! is_array( $settings ) ) {
			$settings = array();
		}

		$scheduler = function_exists( 'sheetsync_get_action_scheduler_health' )
			? sheetsync_get_action_scheduler_health()
			: array( 'ok' => true, 'past_due' => 0 );

		$cron_enabled      = class_exists( 'SheetSync_External_Cron', false ) && SheetSync_External_Cron::is_enabled();
		$cron_operational  = class_exists( 'SheetSync_External_Cron', false ) && SheetSync_External_Cron::is_operational();
		$email_notifications = ! empty( $settings['email_notifications'] );
		$email_interval    = (string) ( $settings['email_report_interval'] ?? '' );

		$site = array(
			'cron_enabled'        => $cron_enabled,
			'cron_operational'    => $cron_operational,
			'scheduler_ok'        => ! empty( $scheduler['ok'] ),
			'scheduler_past_due'  => (int) ( $scheduler['past_due'] ?? 0 ),
			'email_notifications' => $email_notifications,
			'email_interval'      => $email_interval,
			'cron_settings_url'   => admin_url( 'admin.php?page=sheetsync-settings#tab-settings-cron' ),
			'scheduler_tools_url' => (string) ( $scheduler['tools_url'] ?? admin_url( 'admin.php?page=wc-status&tab=action-scheduler' ) ),
			'email_settings_url'  => admin_url( 'admin.php?page=sheetsync-settings#tab-settings-general' ),
		);

		$connections = wp_cache_get( 'sheetsync_all_connections', 'sheetsync' );
		if ( false === $connections ) {
			$connections = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
				"SELECT * FROM {$wpdb->prefix}sheetsync_connections ORDER BY name ASC"
			);
			wp_cache_set( 'sheetsync_all_connections', $connections, 'sheetsync', MINUTE_IN_SECONDS * 5 );
		}

		$items        = array();
		$automatic_on = 0;

		foreach ( (array) $connections as $conn ) {
			$conn_id = (int) ( $conn->id ?? 0 );
			if ( $conn_id < 1 ) {
				continue;
			}

			$auto_on = function_exists( 'sheetsync_is_automatic_sync_enabled' )
				&& sheetsync_is_automatic_sync_enabled( $conn_id );
			if ( $auto_on ) {
				++$automatic_on;
			}

			$off_peak = array(
				'enabled'   => false,
				'next_run'  => '',
				'time_label'=> '',
				'supported' => false,
			);
			if ( class_exists( 'SheetSync_Off_Peak_Publish', false )
				&& SheetSync_Off_Peak_Publish::connection_supports_off_peak( $conn ) ) {
				$off_peak['supported'] = true;
				$op_settings           = SheetSync_Off_Peak_Publish::get_settings( $conn_id );
				$off_peak['enabled']   = ! empty( $op_settings['enabled'] );
				$off_peak['next_run']  = (string) ( SheetSync_Off_Peak_Publish::get_next_run_label( $conn_id ) ?? '' );
				$off_peak['time_label'] = SheetSync_Off_Peak_Publish::format_time_label(
					(int) ( $op_settings['hour'] ?? 2 ),
					(int) ( $op_settings['minute'] ?? 0 )
				);
			}

			$webhook_verified = false;
			if ( class_exists( 'SheetSync_Webhook_Handler', false ) ) {
				$rt = SheetSync_Webhook_Handler::get_realtime_status( $conn_id );
				$webhook_verified = ! empty( $rt['verified'] );
			}

			$items[] = array(
				'connection_id'          => $conn_id,
				'name'                   => (string) ( $conn->name ?? '' ),
				'type'                   => (string) ( $conn->connection_type ?? 'products' ),
				'status'                 => (string) ( $conn->status ?? 'active' ),
				'automatic_sync_enabled' => $auto_on,
				'automatic_sync_lines'   => function_exists( 'sheetsync_automatic_sync_status_lines' )
					? sheetsync_automatic_sync_status_lines( $conn_id, $conn )
					: array(),
				'off_peak'               => $off_peak,
				'webhook_verified'       => $webhook_verified,
				'edit_url'               => admin_url( 'admin.php?page=sheetsync&sheetsync_action=edit&connection_id=' . $conn_id ),
				'sync_tab_url'           => admin_url( 'admin.php?page=sheetsync&sheetsync_action=edit&connection_id=' . $conn_id . '#tab-sync' ),
			);
		}

		return array(
			'site'        => $site,
			'connections' => $items,
			'counts'      => array(
				'total'        => count( $items ),
				'automatic_on' => $automatic_on,
			),
		);
	}
}

if ( ! function_exists( 'sheetsync_get_command_palette_nav_items' ) ) {
	/**
	 * Static navigation targets for the command palette.
	 *
	 * @return array<int, array{type: string, group: string, label: string, meta: string, url: string, keywords: string}>
	 */
	function sheetsync_get_command_palette_nav_items(): array {
		$items = array(
			array(
				'type'     => 'nav',
				'group'    => __( 'Navigation', 'sheetsync-for-woocommerce' ),
				'label'    => __( 'Connections', 'sheetsync-for-woocommerce' ),
				'meta'     => __( 'Home — all sheet connections', 'sheetsync-for-woocommerce' ),
				'url'      => admin_url( 'admin.php?page=sheetsync' ),
				'keywords' => 'connections home list',
			),
			array(
				'type'     => 'nav',
				'group'    => __( 'Navigation', 'sheetsync-for-woocommerce' ),
				'label'    => __( 'New connection', 'sheetsync-for-woocommerce' ),
				'meta'     => __( 'Link a Google Sheet', 'sheetsync-for-woocommerce' ),
				'url'      => admin_url( 'admin.php?page=sheetsync&sheetsync_action=new' ),
				'keywords' => 'create add new connection',
			),
			array(
				'type'     => 'nav',
				'group'    => __( 'Navigation', 'sheetsync-for-woocommerce' ),
				'label'    => __( 'Setup Wizard', 'sheetsync-for-woocommerce' ),
				'meta'     => __( 'Guided first-time setup', 'sheetsync-for-woocommerce' ),
				'url'      => admin_url( 'admin.php?page=sheetsync-setup' ),
				'keywords' => 'wizard onboarding setup guide',
			),
			array(
				'type'     => 'nav',
				'group'    => __( 'Navigation', 'sheetsync-for-woocommerce' ),
				'label'    => __( 'Automation Hub', 'sheetsync-for-woocommerce' ),
				'meta'     => __( 'Automatic sync & cron schedules', 'sheetsync-for-woocommerce' ),
				'url'      => admin_url( 'admin.php?page=sheetsync-automation' ),
				'keywords' => 'automation cron schedule automatic sync',
			),
			array(
				'type'     => 'nav',
				'group'    => __( 'Navigation', 'sheetsync-for-woocommerce' ),
				'label'    => __( 'Agency Hub', 'sheetsync-for-woocommerce' ),
				'meta'     => __( 'Branding, permissions, health & templates', 'sheetsync-for-woocommerce' ),
				'url'      => admin_url( 'admin.php?page=sheetsync-agency' ),
				'keywords' => 'agency branding white label permissions health templates enterprise',
			),
			array(
				'type'     => 'nav',
				'group'    => __( 'Navigation', 'sheetsync-for-woocommerce' ),
				'label'    => __( 'Settings', 'sheetsync-for-woocommerce' ),
				'meta'     => __( 'Google account, cron, email reports', 'sheetsync-for-woocommerce' ),
				'url'      => admin_url( 'admin.php?page=sheetsync-settings' ),
				'keywords' => 'settings google service account cron email',
			),
			array(
				'type'     => 'nav',
				'group'    => __( 'Navigation', 'sheetsync-for-woocommerce' ),
				'label'    => __( 'Sync Logs', 'sheetsync-for-woocommerce' ),
				'meta'     => __( 'History and error details', 'sheetsync-for-woocommerce' ),
				'url'      => admin_url( 'admin.php?page=sheetsync-logs' ),
				'keywords' => 'logs history errors debug',
			),
			array(
				'type'     => 'nav',
				'group'    => __( 'Navigation', 'sheetsync-for-woocommerce' ),
				'label'    => __( 'Sync Reports', 'sheetsync-for-woocommerce' ),
				'meta'     => __( 'Sync health overview', 'sheetsync-for-woocommerce' ),
				'url'      => admin_url( 'admin.php?page=sheetsync-reports' ),
				'keywords' => 'reports health status',
			),
			array(
				'type'     => 'nav',
				'group'    => __( 'Navigation', 'sheetsync-for-woocommerce' ),
				'label'    => __( 'Sync Conflicts', 'sheetsync-for-woocommerce' ),
				'meta'     => __( 'Review sheet vs store conflicts', 'sheetsync-for-woocommerce' ),
				'url'      => admin_url( 'admin.php?page=sheetsync-conflicts' ),
				'keywords' => 'conflicts merge review queue',
			),
			array(
				'type'     => 'nav',
				'group'    => __( 'Navigation', 'sheetsync-for-woocommerce' ),
				'label'    => __( 'Match Diagnostics', 'sheetsync-for-woocommerce' ),
				'meta'     => __( 'SKU and row matching health', 'sheetsync-for-woocommerce' ),
				'url'      => admin_url( 'admin.php?page=sheetsync-match-diagnostics' ),
				'keywords' => 'match diagnostics sku identity',
			),
			array(
				'type'     => 'nav',
				'group'    => __( 'Navigation', 'sheetsync-for-woocommerce' ),
				'label'    => __( 'Setup Health', 'sheetsync-for-woocommerce' ),
				'meta'     => __( 'Google, cron, and queue checks', 'sheetsync-for-woocommerce' ),
				'url'      => admin_url( 'admin.php?page=sheetsync-setup-health' ),
				'keywords' => 'health setup checklist',
			),
		);

		if ( function_exists( 'sheetsync_is_pro' ) && sheetsync_is_pro() ) {
			$items[] = array(
				'type'     => 'nav',
				'group'    => __( 'Navigation', 'sheetsync-for-woocommerce' ),
				'label'    => __( 'Store Reports', 'sheetsync-for-woocommerce' ),
				'meta'     => __( 'Sales & inventory dashboards', 'sheetsync-for-woocommerce' ),
				'url'      => admin_url( 'admin.php?page=sheetsync-dashboards' ),
				'keywords' => 'dashboard sales inventory reports analytics',
			);
			$items[] = array(
				'type'     => 'nav',
				'group'    => __( 'Navigation', 'sheetsync-for-woocommerce' ),
				'label'    => __( 'Order Workflow', 'sheetsync-for-woocommerce' ),
				'meta'     => __( 'Fulfill orders from a sheet — presets & health', 'sheetsync-for-woocommerce' ),
				'url'      => admin_url( 'admin.php?page=sheetsync-order-workflow' ),
				'keywords' => 'orders workflow fulfill processing completed tabs preset',
			);
		}

		return $items;
	}
}

if ( ! function_exists( 'sheetsync_command_palette_matches_query' ) ) {
	function sheetsync_command_palette_matches_query( string $haystack, string $query ): bool {
		$query = trim( strtolower( $query ) );
		if ( $query === '' ) {
			return true;
		}
		return str_contains( strtolower( $haystack ), $query );
	}
}

if ( ! function_exists( 'sheetsync_command_palette_search' ) ) {
	/**
	 * Command palette search across navigation, connections, products, and orders.
	 *
	 * @return array<int, array{type: string, group: string, label: string, meta: string, url: string}>
	 */
	function sheetsync_command_palette_search( string $query ): array {
		global $wpdb;

		$query = trim( $query );
		$results = array();

		foreach ( sheetsync_get_command_palette_nav_items() as $item ) {
			$blob = $item['label'] . ' ' . ( $item['meta'] ?? '' ) . ' ' . ( $item['keywords'] ?? '' );
			if ( sheetsync_command_palette_matches_query( $blob, $query ) ) {
				unset( $item['keywords'] );
				$results[] = $item;
			}
		}

		if ( $query !== '' ) {
			$like = '%' . $wpdb->esc_like( $query ) . '%';
			$conn_sql = "SELECT id, name, connection_type, status FROM {$wpdb->prefix}sheetsync_connections WHERE name LIKE %s";
			$conn_params = array( $like );
			if ( ctype_digit( $query ) ) {
				$conn_sql .= ' OR id = %d';
				$conn_params[] = absint( $query );
			}
			$conn_sql .= ' ORDER BY name ASC LIMIT 6';
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			$connections = $wpdb->get_results( $wpdb->prepare( $conn_sql, $conn_params ) );

			foreach ( (array) $connections as $conn ) {
				$conn_id = (int) ( $conn->id ?? 0 );
				if ( $conn_id < 1 ) {
					continue;
				}
				$results[] = array(
					'type'  => 'connection',
					'group' => __( 'Connections', 'sheetsync-for-woocommerce' ),
					'label' => (string) ( $conn->name ?? '' ),
					'meta'  => sprintf(
						/* translators: 1: connection type, 2: status */
						__( '%1$s · %2$s', 'sheetsync-for-woocommerce' ),
						(string) ( $conn->connection_type ?? 'products' ),
						(string) ( $conn->status ?? 'active' )
					),
					'url'   => admin_url( 'admin.php?page=sheetsync&sheetsync_action=edit&connection_id=' . $conn_id ),
				);
			}
		}

		if ( strlen( $query ) >= 2 && function_exists( 'wc_get_products' ) ) {
			$sku_id = function_exists( 'wc_get_product_id_by_sku' ) ? wc_get_product_id_by_sku( $query ) : 0;
			if ( $sku_id > 0 ) {
				$product = wc_get_product( $sku_id );
				if ( $product ) {
					array_unshift(
						$results,
						array(
							'type'  => 'product',
							'group' => __( 'Products', 'sheetsync-for-woocommerce' ),
							'label' => $product->get_name(),
							'meta'  => sprintf(
								/* translators: %s: SKU */
								__( 'SKU %s — exact match', 'sheetsync-for-woocommerce' ),
								$query
							),
							'url'   => get_edit_post_link( $product->get_id(), 'raw' ) ?: '',
						)
					);
				}
			}

			$products = wc_get_products(
				array(
					'limit'  => 5,
					'status' => array( 'publish', 'draft', 'private' ),
					'search' => $query,
				)
			);
			foreach ( $products as $product ) {
				$edit_url = get_edit_post_link( $product->get_id(), 'raw' ) ?: '';
				$sku      = $product->get_sku();
				$dup      = false;
				foreach ( $results as $existing ) {
					if ( ( $existing['url'] ?? '' ) === $edit_url ) {
						$dup = true;
						break;
					}
				}
				if ( $dup ) {
					continue;
				}
				$results[] = array(
					'type'  => 'product',
					'group' => __( 'Products', 'sheetsync-for-woocommerce' ),
					'label' => $product->get_name(),
					'meta'  => ( $sku ? 'SKU ' . $sku : __( 'No SKU', 'sheetsync-for-woocommerce' ) )
						. ' · ' . (string) $product->get_status(),
					'url'   => $edit_url,
				);
			}
		}

		if ( strlen( $query ) >= 2 && function_exists( 'wc_get_orders' ) ) {
			$order_args = array(
				'limit'   => 5,
				'orderby' => 'date',
				'order'   => 'DESC',
				'return'  => 'objects',
			);
			if ( ctype_digit( $query ) ) {
				$order_args['include'] = array( absint( $query ) );
			} elseif ( str_contains( $query, '@' ) ) {
				$order_args['billing_email'] = $query;
			} else {
				$order_args['search'] = $query;
			}

			$orders = wc_get_orders( $order_args );
			foreach ( $orders as $order ) {
				if ( ! $order instanceof WC_Order ) {
					continue;
				}
				$results[] = array(
					'type'  => 'order',
					'group' => __( 'Orders', 'sheetsync-for-woocommerce' ),
					'label' => sprintf(
						/* translators: 1: order number, 2: customer name */
						__( 'Order #%1$s — %2$s', 'sheetsync-for-woocommerce' ),
						$order->get_order_number(),
						trim( $order->get_formatted_billing_full_name() ) ?: __( 'Guest', 'sheetsync-for-woocommerce' )
					),
					'meta'  => wc_get_order_status_name( $order->get_status() ) . ' · ' . wp_strip_all_tags( wc_price( $order->get_total() ) ),
					'url'   => $order->get_edit_order_url(),
				);
			}
		}

		if ( $query === '' ) {
			return array_slice( $results, 0, 8 );
		}

		return array_slice( $results, 0, 15 );
	}
}

if ( ! function_exists( 'sheetsync_get_cron_setup_wizard_recipes' ) ) {
	/**
	 * Host-specific cron setup recipes for the Settings wizard UI.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	function sheetsync_get_cron_setup_wizard_recipes(): array {
		if ( ! class_exists( 'SheetSync_External_Cron', false ) ) {
			return array();
		}

		$url         = SheetSync_External_Cron::get_rest_endpoint_url();
		$token       = SheetSync_External_Cron::get_token();
		$header      = SheetSync_External_Cron::HTTP_HEADER;
		$curl        = SheetSync_External_Cron::get_example_curl( false );
		$crontab     = '*/5 * * * * ' . $curl . ' >/dev/null 2>&1';
		$abspath     = str_replace( '\\', '/', ABSPATH );
		$wp_cli      = '*/5 * * * * cd ' . $abspath . ' && wp sheetsync run-queue --seconds=45';

		return array(
			array(
				'key'          => 'cpanel',
				'label'        => __( 'cPanel', 'sheetsync-for-woocommerce' ),
				'tagline'      => __( 'Shared hosting — Cron Jobs panel', 'sheetsync-for-woocommerce' ),
				'instructions' => array(
					__( 'Log in to cPanel for your hosting account.', 'sheetsync-for-woocommerce' ),
					__( 'Open Advanced → Cron Jobs.', 'sheetsync-for-woocommerce' ),
					__( 'Under “Add New Cron Job”, choose Common Settings → Every 5 minutes.', 'sheetsync-for-woocommerce' ),
					__( 'Paste the command below into the Command field and click Add New Cron Job.', 'sheetsync-for-woocommerce' ),
				),
				'command'       => $crontab,
				'command_label' => __( 'Cron command', 'sheetsync-for-woocommerce' ),
				'command_note'  => __( 'Runs every 5 minutes. The secret token is sent in the HTTP header, not the URL.', 'sheetsync-for-woocommerce' ),
			),
			array(
				'key'          => 'cloudways',
				'label'        => __( 'Cloudways', 'sheetsync-for-woocommerce' ),
				'tagline'      => __( 'Managed cloud — Application cron', 'sheetsync-for-woocommerce' ),
				'instructions' => array(
					__( 'Log in to Cloudways → select your server and application.', 'sheetsync-for-woocommerce' ),
					__( 'Go to Application Management → Cron Job Management.', 'sheetsync-for-woocommerce' ),
					__( 'Add New Cron Job — schedule every 5 minutes.', 'sheetsync-for-woocommerce' ),
					__( 'Paste the command below (cURL) and save.', 'sheetsync-for-woocommerce' ),
				),
				'command'       => $crontab,
				'command_label' => __( 'Cron command', 'sheetsync-for-woocommerce' ),
				'command_note'  => __( 'If your plan only allows URL crons, use the cron-job.org recipe instead.', 'sheetsync-for-woocommerce' ),
			),
			array(
				'key'          => 'plesk',
				'label'        => __( 'Plesk', 'sheetsync-for-woocommerce' ),
				'tagline'      => __( 'Scheduled Tasks (cron)', 'sheetsync-for-woocommerce' ),
				'instructions' => array(
					__( 'Log in to Plesk → Websites & Domains → your site.', 'sheetsync-for-woocommerce' ),
					__( 'Open Scheduled Tasks → Add Task.', 'sheetsync-for-woocommerce' ),
					__( 'Set schedule to every 5 minutes.', 'sheetsync-for-woocommerce' ),
					__( 'Paste the command below and save.', 'sheetsync-for-woocommerce' ),
				),
				'command'       => $crontab,
				'command_label' => __( 'Task command', 'sheetsync-for-woocommerce' ),
			),
			array(
				'key'          => 'cronjob_org',
				'label'        => __( 'cron-job.org', 'sheetsync-for-woocommerce' ),
				'tagline'      => __( 'Free external cron service', 'sheetsync-for-woocommerce' ),
				'instructions' => array(
					__( 'Create a free account at cron-job.org.', 'sheetsync-for-woocommerce' ),
					__( 'Create cronjob → set URL to the endpoint below.', 'sheetsync-for-woocommerce' ),
					sprintf(
						/* translators: 1: HTTP header name, 2: token value */
						__( 'Add custom HTTP header: %1$s: %2$s', 'sheetsync-for-woocommerce' ),
						$header,
						$token
					),
					__( 'Set schedule to every 5 minutes and enable the job.', 'sheetsync-for-woocommerce' ),
				),
				'command'       => $url,
				'command_label' => __( 'Endpoint URL', 'sheetsync-for-woocommerce' ),
				'command_note'  => __( 'Do not put the token in the URL — use the custom header field in cron-job.org.', 'sheetsync-for-woocommerce' ),
				'extra_fields'  => array(
					array(
						'label' => __( 'HTTP header name', 'sheetsync-for-woocommerce' ),
						'value' => $header,
					),
					array(
						'label' => __( 'HTTP header value (token)', 'sheetsync-for-woocommerce' ),
						'value' => $token,
					),
				),
			),
			array(
				'key'          => 'wp_cli',
				'label'        => __( 'WP-CLI (VPS)', 'sheetsync-for-woocommerce' ),
				'tagline'      => __( 'SSH crontab — no HTTP call', 'sheetsync-for-woocommerce' ),
				'instructions' => array(
					__( 'SSH into your server as the site user.', 'sheetsync-for-woocommerce' ),
					__( 'Run crontab -e to edit the crontab.', 'sheetsync-for-woocommerce' ),
					__( 'Add the line below (adjust path if needed).', 'sheetsync-for-woocommerce' ),
					__( 'Save — WP-CLI must be on PATH for that user.', 'sheetsync-for-woocommerce' ),
				),
				'command'       => $wp_cli,
				'command_label' => __( 'Crontab line', 'sheetsync-for-woocommerce' ),
				'command_note'  => __( 'Still enable “Allow background cron URL” above if you want to test from WordPress admin.', 'sheetsync-for-woocommerce' ),
			),
			array(
				'key'          => 'generic',
				'label'        => __( 'Other host', 'sheetsync-for-woocommerce' ),
				'tagline'      => __( 'Generic crontab / cURL', 'sheetsync-for-woocommerce' ),
				'instructions' => array(
					__( 'Open your host’s cron or scheduled task panel.', 'sheetsync-for-woocommerce' ),
					__( 'Create a job that runs every 5 minutes.', 'sheetsync-for-woocommerce' ),
					__( 'Paste the command below.', 'sheetsync-for-woocommerce' ),
					__( 'EasyCron and similar services work like cron-job.org (URL + header).', 'sheetsync-for-woocommerce' ),
				),
				'command'       => $crontab,
				'command_label' => __( 'Cron command', 'sheetsync-for-woocommerce' ),
			),
		);
	}
}

if ( ! function_exists( 'sheetsync_get_home_dashboard_summary' ) ) {
	/**
	 * Aggregated status for the Connections home page (status strip + recommended action).
	 *
	 * @param array<int, object> $connections Connection rows for the current list.
	 * @return array<string, mixed>
	 */
	function sheetsync_get_home_dashboard_summary( array $connections = array() ): array {
		$account_email = class_exists( 'SheetSync_Google_Auth', false )
			? (string) SheetSync_Google_Auth::get_account_email()
			: '';
		$google_ok     = $account_email !== '';

		$conn_count   = count( $connections );
		$active_count = 0;
		$last_sync_ts = 0;
		$never_synced_conn_id = 0;

		foreach ( $connections as $conn ) {
			if ( 'active' === (string) ( $conn->status ?? '' ) ) {
				++$active_count;
			}
			if ( ! empty( $conn->last_sync_at ) ) {
				$ts = strtotime( (string) $conn->last_sync_at );
				if ( $ts && $ts > $last_sync_ts ) {
					$last_sync_ts = $ts;
				}
			} elseif ( $never_synced_conn_id < 1 && ! empty( $conn->id ) ) {
				$never_synced_conn_id = (int) $conn->id;
			}
		}

		$conflict_count = function_exists( 'sheetsync_count_all_conflicts' )
			? sheetsync_count_all_conflicts()
			: 0;

		$as_health    = sheetsync_get_action_scheduler_health();
		$scheduler_ok = (bool) ( $as_health['ok'] ?? true );
		$past_due     = (int) ( $as_health['past_due'] ?? 0 );

		$progress = function_exists( 'sheetsync_get_setup_progress' ) ? sheetsync_get_setup_progress() : array();
		$percent  = function_exists( 'sheetsync_get_setup_progress_percent' )
			? sheetsync_get_setup_progress_percent( $progress )
			: 100;
		$next     = function_exists( 'sheetsync_get_next_setup_step' )
			? sheetsync_get_next_setup_step( $progress )
			: null;

		$last_sync_label = '';
		if ( $last_sync_ts > 0 ) {
			$last_sync_label = human_time_diff( $last_sync_ts, (int) current_time( 'timestamp' ) )
				. ' ' . __( 'ago', 'sheetsync-for-woocommerce' );
		}

		$action = null;
		if ( ! $google_ok ) {
			$action = array(
				'type'        => 'google',
				'title'       => __( 'Connect Google', 'sheetsync-for-woocommerce' ),
				'description' => __( 'Add your Service Account key so SheetSync can read and write your spreadsheet.', 'sheetsync-for-woocommerce' ),
				'url'         => admin_url( 'admin.php?page=sheetsync-setup' ),
				'cta'         => __( 'Start Setup Wizard', 'sheetsync-for-woocommerce' ),
			);
		} elseif ( $conn_count < 1 ) {
			$wizard_done = function_exists( 'sheetsync_wizard_is_complete' ) && sheetsync_wizard_is_complete();
			$action      = array(
				'type'        => 'connection',
				'title'       => __( 'Add your first sheet connection', 'sheetsync-for-woocommerce' ),
				'description' => __( 'Link a Google Sheet to WooCommerce products or orders.', 'sheetsync-for-woocommerce' ),
				'url'         => $wizard_done
					? admin_url( 'admin.php?page=sheetsync&sheetsync_action=new' )
					: admin_url( 'admin.php?page=sheetsync-setup' ),
				'cta'         => $wizard_done
					? __( 'Add Connection', 'sheetsync-for-woocommerce' )
					: __( 'Start Setup Wizard', 'sheetsync-for-woocommerce' ),
			);
		} elseif ( is_array( $next ) && ! empty( $next['url'] ) && $percent < 100 ) {
			$action = array(
				'type'        => 'setup',
				'title'       => sprintf(
					/* translators: %s: setup step label */
					__( 'Continue setup: %s', 'sheetsync-for-woocommerce' ),
					(string) ( $next['label'] ?? '' )
				),
				'description' => sprintf(
					/* translators: %d: setup percent complete */
					__( 'You are %d%% through getting SheetSync ready.', 'sheetsync-for-woocommerce' ),
					(int) $percent
				),
				'url'         => (string) $next['url'],
				'cta'         => __( 'Continue setup', 'sheetsync-for-woocommerce' ),
			);
		} elseif ( $conflict_count > 0 ) {
			$action = array(
				'type'        => 'conflicts',
				'title'       => sprintf(
					/* translators: %d: conflict count */
					_n( '%d sync conflict needs review', '%d sync conflicts need review', $conflict_count, 'sheetsync-for-woocommerce' ),
					$conflict_count
				),
				'description' => __( 'The same product was edited in Google Sheets and WooCommerce. Choose which version to keep.', 'sheetsync-for-woocommerce' ),
				'url'         => admin_url( 'admin.php?page=sheetsync-conflicts' ),
				'cta'         => __( 'Review conflicts', 'sheetsync-for-woocommerce' ),
			);
		} elseif ( ! $scheduler_ok ) {
			$action = array(
				'type'        => 'scheduler',
				'title'       => __( 'Background jobs need attention', 'sheetsync-for-woocommerce' ),
				'description' => sprintf(
					/* translators: %d: overdue task count */
					__( '%d scheduled tasks are overdue. Set up Background Cron so sync keeps running without keeping a browser tab open.', 'sheetsync-for-woocommerce' ),
					$past_due
				),
				'url'         => admin_url( 'admin.php?page=sheetsync-settings#tab-settings-cron' ),
				'cta'         => __( 'Set up Background Cron', 'sheetsync-for-woocommerce' ),
			);
		} elseif ( $never_synced_conn_id > 0 ) {
			$action = array(
				'type'        => 'first_sync',
				'title'       => __( 'Run your first sync', 'sheetsync-for-woocommerce' ),
				'description' => __( 'Your connection is saved but has not synced yet. Open the Sync tab and run sync with your chosen options.', 'sheetsync-for-woocommerce' ),
				'url'         => admin_url( 'admin.php?page=sheetsync&sheetsync_action=edit&connection_id=' . $never_synced_conn_id . '#tab-sync' ),
				'cta'         => __( 'Open Sync tab', 'sheetsync-for-woocommerce' ),
			);
		}

		return array(
			'google_ok'          => $google_ok,
			'account_email'      => $account_email,
			'connection_count'   => $conn_count,
			'active_count'       => $active_count,
			'conflict_count'     => $conflict_count,
			'scheduler_ok'       => $scheduler_ok,
			'scheduler_past_due' => $past_due,
			'last_sync_ts'       => $last_sync_ts,
			'last_sync_label'    => $last_sync_label,
			'setup_percent'      => (int) $percent,
			'next_action'        => $action,
		);
	}
}

if ( ! function_exists( 'sheetsync_get_setup_health_summary' ) ) {
	/**
	 * Site-wide setup health for agencies / multi-connection stores.
	 *
	 * @return array{connections: int, setup_percent: int, scheduler_ok: bool, google_connected: bool}
	 */
	function sheetsync_get_setup_health_summary(): array {
		global $wpdb;

		$conn_count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}sheetsync_connections" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$progress   = function_exists( 'sheetsync_get_setup_progress' ) ? sheetsync_get_setup_progress() : array();
		$percent    = function_exists( 'sheetsync_get_setup_progress_percent' )
			? sheetsync_get_setup_progress_percent( $progress )
			: 0;
		$as         = sheetsync_get_action_scheduler_health();
		$failed_ops = function_exists( 'sheetsync_count_pending_failed_ops' )
			? sheetsync_count_pending_failed_ops()
			: 0;
		$max_catalog_rows = function_exists( 'sheetsync_max_active_connection_row_estimate' )
			? sheetsync_max_active_connection_row_estimate()
			: 0;
		$cron_catalog_threshold = function_exists( 'sheetsync_large_catalog_external_cron_threshold' )
			? sheetsync_large_catalog_external_cron_threshold()
			: 10000;
		$external_cron  = function_exists( 'sheetsync_external_cron_enabled' ) && sheetsync_external_cron_enabled();

		return array(
			'connections'                 => $conn_count,
			'setup_percent'               => (int) $percent,
			'scheduler_ok'                => (bool) ( $as['ok'] ?? true ),
			'google_connected'            => ! empty( $progress['google_connected'] ),
			'failed_ops_pending'          => $failed_ops,
			'max_catalog_rows'            => $max_catalog_rows,
			'needs_external_cron_catalog' => $max_catalog_rows >= $cron_catalog_threshold && ! $external_cron,
			'external_cron_threshold'     => $cron_catalog_threshold,
		);
	}
}

if ( ! function_exists( 'sheetsync_get_setup_health_traffic_lights' ) ) {
	/**
	 * Traffic-light checks for wizard completion, connections list, and settings.
	 *
	 * @return array<int, array{key: string, label: string, ok: bool, fix_url: string, fix_label: string}>
	 */
	function sheetsync_get_setup_health_traffic_lights(): array {
		$progress   = function_exists( 'sheetsync_get_setup_progress' ) ? sheetsync_get_setup_progress() : array();
		$google_ok  = ! empty( $progress['google_connected'] )
			|| ( class_exists( 'SheetSync_Google_Auth', false ) && SheetSync_Google_Auth::get_account_email() );
		$sheet_ok   = ! empty( $progress['sheet_shared'] ) || ! empty( $progress['connection_created'] );
		$sync_ok    = ! empty( $progress['first_sync_done'] );
		$as              = sheetsync_get_action_scheduler_health();
		$external_cron   = function_exists( 'sheetsync_external_cron_enabled' ) && sheetsync_external_cron_enabled();
		$cron_ok         = (bool) ( $as['ok'] ?? true ) || $external_cron;
		$failed_ops      = function_exists( 'sheetsync_count_pending_failed_ops' )
			? sheetsync_count_pending_failed_ops()
			: 0;
		$max_catalog     = function_exists( 'sheetsync_max_active_connection_row_estimate' )
			? sheetsync_max_active_connection_row_estimate()
			: 0;
		$cron_catalog_threshold = function_exists( 'sheetsync_large_catalog_external_cron_threshold' )
			? sheetsync_large_catalog_external_cron_threshold()
			: 10000;

		global $wpdb;
		$first_conn_id = (int) $wpdb->get_var( "SELECT id FROM {$wpdb->prefix}sheetsync_connections ORDER BY id ASC LIMIT 1" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$conn_edit     = $first_conn_id
			? admin_url( "admin.php?page=sheetsync&sheetsync_action=edit&connection_id={$first_conn_id}" )
			: admin_url( 'admin.php?page=sheetsync&sheetsync_action=new' );

		$lights = array(
			array(
				'key'       => 'google',
				'label'     => __( 'Google connected', 'sheetsync-for-woocommerce' ),
				'ok'        => $google_ok,
				'fix_url'   => admin_url( 'admin.php?page=sheetsync-settings#tab-settings-google' ),
				'fix_label' => __( 'Connect Google', 'sheetsync-for-woocommerce' ),
			),
			array(
				'key'       => 'sheet',
				'label'     => __( 'Sheet shared', 'sheetsync-for-woocommerce' ),
				'ok'        => $sheet_ok,
				'fix_url'   => $conn_edit . '#tab-connection',
				'fix_label' => __( 'Share sheet', 'sheetsync-for-woocommerce' ),
			),
			array(
				'key'       => 'sync',
				'label'     => __( 'First sync done', 'sheetsync-for-woocommerce' ),
				'ok'        => $sync_ok,
				'fix_url'   => $conn_edit . '#tab-sync',
				'fix_label' => __( 'Run sync', 'sheetsync-for-woocommerce' ),
			),
			array(
				'key'       => 'cron',
				'label'     => $external_cron && ! ( $as['ok'] ?? true )
					? __( 'Background Cron enabled (Action Scheduler backlog)', 'sheetsync-for-woocommerce' )
					: __( 'Background tasks healthy', 'sheetsync-for-woocommerce' ),
				'ok'        => $cron_ok,
				'fix_url'   => admin_url( 'admin.php?page=sheetsync-settings#tab-settings-cron' ),
				'fix_label' => $external_cron
					? __( 'Review Background Cron', 'sheetsync-for-woocommerce' )
					: __( 'Set up Background Cron', 'sheetsync-for-woocommerce' ),
			),
		);

		if ( $failed_ops > 0 ) {
			$lights[] = array(
				'key'       => 'failed_ops',
				'label'     => sprintf(
					/* translators: %d: pending failed API operation count */
					_n(
						'%d failed sheet API operation queued for retry',
						'%d failed sheet API operations queued for retry',
						$failed_ops,
						'sheetsync-for-woocommerce'
					),
					$failed_ops
				),
				'ok'        => false,
				'fix_url'   => admin_url( 'admin.php?page=sheetsync-settings#tab-settings-cron' ),
				'fix_label' => __( 'Run Background Cron', 'sheetsync-for-woocommerce' ),
			);
		}

		$dead_ops = function_exists( 'sheetsync_count_dead_failed_ops' )
			? sheetsync_count_dead_failed_ops()
			: 0;
		if ( $dead_ops > 0 ) {
			$lights[] = array(
				'key'       => 'dead_failed_ops',
				'label'     => sprintf(
					/* translators: %d: permanently failed API operation count */
					_n(
						'%d sheet operation permanently failed after all retries — the affected row is out of date',
						'%d sheet operations permanently failed after all retries — the affected rows are out of date',
						$dead_ops,
						'sheetsync-for-woocommerce'
					),
					$dead_ops
				),
				'ok'        => false,
				'fix_url'   => admin_url( 'admin.php?page=sheetsync-logs' ),
				'fix_label' => __( 'Review Logs & re-sync', 'sheetsync-for-woocommerce' ),
			);
		}

		if ( $max_catalog >= $cron_catalog_threshold && ! $external_cron ) {
			$lights[] = array(
				'key'       => 'large_catalog_cron',
				'label'     => sprintf(
					/* translators: 1: largest catalog row estimate, 2: minimum rows requiring Background Cron */
					__( 'Large catalog (~%1$s rows) — Background Cron required for %2$s+ row syncs', 'sheetsync-for-woocommerce' ),
					number_format_i18n( $max_catalog ),
					number_format_i18n( $cron_catalog_threshold )
				),
				'ok'        => false,
				'fix_url'   => admin_url( 'admin.php?page=sheetsync-settings#tab-settings-cron' ),
				'fix_label' => __( 'Set up Background Cron', 'sheetsync-for-woocommerce' ),
			);
		}

		return $lights;
	}
}

if ( ! function_exists( 'sheetsync_setup_health_all_ok' ) ) {
	function sheetsync_setup_health_all_ok(): bool {
		foreach ( sheetsync_get_setup_health_traffic_lights() as $light ) {
			if ( empty( $light['ok'] ) ) {
				return false;
			}
		}
		return true;
	}
}

if ( ! function_exists( 'sheetsync_get_plugin_health' ) ) {
	/**
	 * Operational health snapshot for monitoring / REST health endpoint.
	 *
	 * @return array<string, mixed>
	 */
	function sheetsync_get_plugin_health(): array {
		$as    = sheetsync_get_action_scheduler_health();
		$setup = sheetsync_get_setup_health_summary();
		$jobs  = array();

		if ( class_exists( 'SheetSync_Job_Repository', false ) ) {
			$jobs = ( new SheetSync_Job_Repository() )->count_by_status();
		}

		$settings     = get_option( 'sheetsync_settings', array() );
		$failed_jobs  = (int) ( $jobs['failed'] ?? 0 );
		$scheduler_ok = (bool) ( $as['ok'] ?? true );
		$failed_ops   = function_exists( 'sheetsync_count_pending_failed_ops' )
			? sheetsync_count_pending_failed_ops()
			: 0;

		return array(
			'ok'             => $scheduler_ok && $failed_jobs < 10 && $failed_ops < 500,
			'plugin_version' => defined( 'SHEETSYNC_VERSION' ) ? SHEETSYNC_VERSION : '',
			'schema_version' => (string) get_option( 'sheetsync_schema_version', '' ),
			'log_level'      => (string) ( $settings['log_level'] ?? 'info' ),
			'connections'    => (int) ( $setup['connections'] ?? 0 ),
			'action_scheduler' => $as,
			'setup'          => $setup,
			'jobs'           => $jobs,
			'failed_ops'     => array(
				'pending' => $failed_ops,
				'failed'  => function_exists( 'sheetsync_count_dead_failed_ops' )
					? sheetsync_count_dead_failed_ops()
					: 0,
			),
			'flags'          => array(
				'job_engine'       => sheetsync_use_job_engine(),
				'order_job_engine' => sheetsync_order_job_engine(),
			),
		);
	}
}

if ( ! function_exists( 'sheetsync_get_glossary_terms' ) ) {
	/**
	 * Plain-language definitions for technical SheetSync terms (admin tooltips).
	 *
	 * @return array<string, array{label: string, tip: string}>
	 */
	function sheetsync_get_glossary_terms(): array {
		return array(
			'service_account' => array(
				'label' => __( 'Service Account', 'sheetsync-for-woocommerce' ),
				'tip'   => __( 'A Google robot user that reads and writes your spreadsheet. You download a JSON key once, paste it in Settings, then share your sheet with the service account email.', 'sheetsync-for-woocommerce' ),
			),
			'smart_diff'      => array(
				'label' => __( 'Smart Diff', 'sheetsync-for-woocommerce' ),
				'tip'   => __( 'Only rows that actually changed are updated. Best for day-to-day edits — faster and safer than rewriting every row.', 'sheetsync-for-woocommerce' ),
			),
			'smart_poll'      => array(
				'label' => __( 'Smart Poll', 'sheetsync-for-woocommerce' ),
				'tip'   => __( 'SheetSync checks your Google Sheet every few minutes for edits when Automatic sync is on. No extra setup required.', 'sheetsync-for-woocommerce' ),
			),
			'background_cron' => array(
				'label' => __( 'Background Cron', 'sheetsync-for-woocommerce' ),
				'tip'   => __( 'A scheduled server task that keeps large syncs running when you close your browser. Recommended for catalogs with hundreds of products.', 'sheetsync-for-woocommerce' ),
			),
			'automatic_sync'  => array(
				'label' => __( 'Automatic sync', 'sheetsync-for-woocommerce' ),
				'tip'   => __( 'One switch turns on background updates for this connection — sheet polling, scheduled sync, and push on product save where applicable.', 'sheetsync-for-woocommerce' ),
			),
			'two_way_sync'    => array(
				'label' => __( 'Two-way sync', 'sheetsync-for-woocommerce' ),
				'tip'   => __( 'Changes in WooCommerce and in Google Sheets both apply. Use when your team edits products in both places.', 'sheetsync-for-woocommerce' ),
			),
			'field_mapping'   => array(
				'label' => __( 'Field mapping', 'sheetsync-for-woocommerce' ),
				'tip'   => __( 'Tells SheetSync which sheet column (A, B, C…) matches each WooCommerce field like SKU, price, or stock.', 'sheetsync-for-woocommerce' ),
			),
			'apps_script'     => array(
				'label' => __( 'Apps Script webhook', 'sheetsync-for-woocommerce' ),
				'tip'   => __( 'Optional Google Sheets script for instant sync when someone edits a cell. Most stores do fine with Smart Poll alone.', 'sheetsync-for-woocommerce' ),
			),
			'header_row'      => array(
				'label' => __( 'Header row', 'sheetsync-for-woocommerce' ),
				'tip'   => __( 'The row that contains column titles (SKU, Title, Price…). Product data starts on the next row.', 'sheetsync-for-woocommerce' ),
			),
			'conflict_queue'  => array(
				'label' => __( 'Conflict queue', 'sheetsync-for-woocommerce' ),
				'tip'   => __( 'When the same product was edited in the sheet and WooCommerce since the last sync, you choose which version to keep in Sync Conflicts.', 'sheetsync-for-woocommerce' ),
			),
			'order_sync_scope' => array(
				'label' => __( 'Order sync scope', 'sheetsync-for-woocommerce' ),
				'tip'   => function_exists( 'sheetsync_order_sheet_pull_scope_summary' )
					? sheetsync_order_sheet_pull_scope_summary()
					: __( 'Sheet → WooCommerce for orders applies status changes from column C only.', 'sheetsync-for-woocommerce' ),
			),
			'store_reports'   => array(
				'label' => __( 'Store Reports', 'sheetsync-for-woocommerce' ),
				'tip'   => __( 'Sales and inventory charts exported from WooCommerce data. This is separate from product sheet sync under Connections.', 'sheetsync-for-woocommerce' ),
			),
		);
	}
}

if ( ! function_exists( 'sheetsync_glossary_tip' ) ) {
	/**
	 * Help tooltip for a glossary term key.
	 */
	function sheetsync_glossary_tip( string $key ): string {
		$terms = sheetsync_get_glossary_terms();
		if ( ! isset( $terms[ $key ]['tip'] ) ) {
			return '';
		}
		return sheetsync_help_tip( (string) $terms[ $key ]['tip'] );
	}
}

if ( ! function_exists( 'sheetsync_help_tip' ) ) {
	/**
	 * Render a small (?) help tooltip for admin fields.
	 */
	function sheetsync_help_tip( string $text ): string {
		return '<span class="ss-help-tip" tabindex="0" role="button" '
			. 'aria-label="' . esc_attr__( 'Help', 'sheetsync-for-woocommerce' ) . '" '
			. 'data-tip="' . esc_attr( $text ) . '">?</span>';
	}
}

if ( ! function_exists( 'sheetsync_get_wizard_step_videos' ) ) {
	/**
	 * @return array<int, string> step => embed URL
	 */
	function sheetsync_get_wizard_step_videos(): array {
		$defaults = array(
			1 => 'https://www.youtube.com/embed/8qA5bJ0rA0M',
			2 => '',
			3 => '',
			4 => '',
			5 => '',
			6 => '',
			7 => '',
		);
		$custom = get_option( 'sheetsync_wizard_video_urls', array() );
		if ( ! is_array( $custom ) ) {
			$custom = array();
		}
		$settings = get_option( 'sheetsync_settings', array() );
		if ( ! empty( $settings['setup_video_url'] ) ) {
			$defaults[1] = (string) $settings['setup_video_url'];
		}
		return array_merge( $defaults, $custom );
	}
}

if ( ! function_exists( 'sheetsync_get_wizard_branding' ) ) {
	/**
	 * @return array{title: string, logo_url: string, hide_support: bool}
	 */
	function sheetsync_get_wizard_branding(): array {
		$stored = get_option( 'sheetsync_wizard_branding', array() );
		return wp_parse_args(
			is_array( $stored ) ? $stored : array(),
			array(
				'title'        => '',
				'logo_url'     => '',
				'hide_support' => false,
			)
		);
	}
}

if ( ! function_exists( 'sheetsync_assign_wizard_ab_variant' ) ) {
	function sheetsync_assign_wizard_ab_variant( ?int $user_id = null ): string {
		$user_id = $user_id ?? get_current_user_id();
		$existing = get_user_meta( $user_id, 'sheetsync_wizard_ab_variant', true );
		if ( $existing === 'a' || $existing === 'b' ) {
			return (string) $existing;
		}
		$variant = wp_rand( 0, 1 ) === 0 ? 'a' : 'b';
		update_user_meta( $user_id, 'sheetsync_wizard_ab_variant', $variant );
		$counts = get_option( 'sheetsync_wizard_ab_counts', array( 'a' => 0, 'b' => 0 ) );
		if ( ! is_array( $counts ) ) {
			$counts = array( 'a' => 0, 'b' => 0 );
		}
		$counts[ $variant ] = (int) ( $counts[ $variant ] ?? 0 ) + 1;
		update_option( 'sheetsync_wizard_ab_counts', $counts, false );
		return $variant;
	}
}

if ( ! function_exists( 'sheetsync_get_wizard_ab_stats' ) ) {
	/**
	 * @return array{a: int, b: int}
	 */
	function sheetsync_get_wizard_ab_stats(): array {
		$counts = get_option( 'sheetsync_wizard_ab_counts', array( 'a' => 0, 'b' => 0 ) );
		if ( ! is_array( $counts ) ) {
			$counts = array( 'a' => 0, 'b' => 0 );
		}
		return array(
			'a' => (int) ( $counts['a'] ?? 0 ),
			'b' => (int) ( $counts['b'] ?? 0 ),
		);
	}
}

if ( ! function_exists( 'sheetsync_record_wizard_analytics_event' ) ) {
	/**
	 * Track setup wizard funnel events (step views, completions, skip).
	 *
	 * @param string $event step_view|step_complete|wizard_complete|wizard_skip
	 */
	function sheetsync_record_wizard_analytics_event( string $event, int $step = 0 ): void {
		$allowed = array( 'step_view', 'step_complete', 'wizard_complete', 'wizard_skip' );
		if ( ! in_array( $event, $allowed, true ) ) {
			return;
		}

		$data = get_option( 'sheetsync_wizard_analytics', array() );
		if ( ! is_array( $data ) ) {
			$data = array();
		}
		if ( empty( $data['funnel'] ) || ! is_array( $data['funnel'] ) ) {
			$data['funnel'] = array();
		}
		if ( empty( $data['totals'] ) || ! is_array( $data['totals'] ) ) {
			$data['totals'] = array(
				'wizard_complete' => 0,
				'wizard_skip'     => 0,
			);
		}

		if ( in_array( $event, array( 'step_view', 'step_complete' ), true ) ) {
			$step = max( 1, min( 7, $step ) );
			$key  = 'step_' . $step;
			if ( empty( $data['funnel'][ $key ] ) || ! is_array( $data['funnel'][ $key ] ) ) {
				$data['funnel'][ $key ] = array(
					'views'       => 0,
					'completions' => 0,
				);
			}
			if ( 'step_view' === $event ) {
				++$data['funnel'][ $key ]['views'];
			} else {
				++$data['funnel'][ $key ]['completions'];
			}
		} elseif ( isset( $data['totals'][ $event ] ) ) {
			++$data['totals'][ $event ];
		}

		$data['last_event'] = array(
			'event' => $event,
			'step'  => $step,
			'at'    => current_time( 'mysql', true ),
			'user'  => get_current_user_id(),
		);
		update_option( 'sheetsync_wizard_analytics', $data, false );
	}
}

if ( ! function_exists( 'sheetsync_get_wizard_analytics_summary' ) ) {
	/**
	 * @return array<string, mixed>
	 */
	function sheetsync_get_wizard_analytics_summary(): array {
		$data = get_option( 'sheetsync_wizard_analytics', array() );
		if ( ! is_array( $data ) ) {
			$data = array();
		}
		$funnel = is_array( $data['funnel'] ?? null ) ? $data['funnel'] : array();
		$totals = is_array( $data['totals'] ?? null ) ? $data['totals'] : array();

		$steps = array();
		for ( $i = 1; $i <= 7; ++$i ) {
			$key    = 'step_' . $i;
			$views  = (int) ( $funnel[ $key ]['views'] ?? 0 );
			$done   = (int) ( $funnel[ $key ]['completions'] ?? 0 );
			$drop   = max( 0, $views - $done );
			$rate   = $views > 0 ? (int) round( ( $done / $views ) * 100 ) : 0;
			$steps[ $i ] = array(
				'views'       => $views,
				'completions' => $done,
				'drop_off'    => $drop,
				'completion_rate' => $rate,
			);
		}

		return array(
			'steps'           => $steps,
			'wizard_complete' => (int) ( $totals['wizard_complete'] ?? 0 ),
			'wizard_skip'     => (int) ( $totals['wizard_skip'] ?? 0 ),
			'last_event'      => is_array( $data['last_event'] ?? null ) ? $data['last_event'] : array(),
		);
	}
}

if ( ! function_exists( 'sheetsync_assign_sync_tab_ab_variant' ) ) {
	function sheetsync_assign_sync_tab_ab_variant( ?int $user_id = null ): string {
		$user_id  = $user_id ?? get_current_user_id();
		$existing = get_user_meta( $user_id, 'sheetsync_sync_tab_ab_variant', true );
		if ( $existing === 'a' || $existing === 'b' ) {
			return (string) $existing;
		}
		$variant = wp_rand( 0, 1 ) === 0 ? 'a' : 'b';
		update_user_meta( $user_id, 'sheetsync_sync_tab_ab_variant', $variant );
		$counts = get_option( 'sheetsync_sync_tab_ab_counts', array( 'a' => 0, 'b' => 0 ) );
		if ( ! is_array( $counts ) ) {
			$counts = array( 'a' => 0, 'b' => 0 );
		}
		$counts[ $variant ] = (int) ( $counts[ $variant ] ?? 0 ) + 1;
		update_option( 'sheetsync_sync_tab_ab_counts', $counts, false );
		return $variant;
	}
}

if ( ! function_exists( 'sheetsync_get_sync_tab_ab_variant' ) ) {
	function sheetsync_get_sync_tab_ab_variant( ?int $user_id = null ): string {
		$user_id  = $user_id ?? get_current_user_id();
		$existing = get_user_meta( $user_id, 'sheetsync_sync_tab_ab_variant', true );
		return ( $existing === 'a' || $existing === 'b' ) ? (string) $existing : 'a';
	}
}

if ( ! function_exists( 'sheetsync_get_sync_tab_ab_stats' ) ) {
	/**
	 * @return array{a: int, b: int, sync_starts: array{a: int, b: int}}
	 */
	function sheetsync_get_sync_tab_ab_stats(): array {
		$counts = get_option( 'sheetsync_sync_tab_ab_counts', array( 'a' => 0, 'b' => 0 ) );
		if ( ! is_array( $counts ) ) {
			$counts = array( 'a' => 0, 'b' => 0 );
		}
		$starts = get_option( 'sheetsync_sync_tab_ab_sync_starts', array( 'a' => 0, 'b' => 0 ) );
		if ( ! is_array( $starts ) ) {
			$starts = array( 'a' => 0, 'b' => 0 );
		}
		return array(
			'a'           => (int) ( $counts['a'] ?? 0 ),
			'b'           => (int) ( $counts['b'] ?? 0 ),
			'sync_starts' => array(
				'a' => (int) ( $starts['a'] ?? 0 ),
				'b' => (int) ( $starts['b'] ?? 0 ),
			),
		);
	}
}

if ( ! function_exists( 'sheetsync_record_sync_tab_ab_event' ) ) {
	function sheetsync_record_sync_tab_ab_event( string $event, ?string $variant = null ): void {
		if ( 'sync_start' !== $event ) {
			return;
		}
		$variant = $variant ?? sheetsync_get_sync_tab_ab_variant();
		if ( $variant !== 'a' && $variant !== 'b' ) {
			return;
		}
		$starts = get_option( 'sheetsync_sync_tab_ab_sync_starts', array( 'a' => 0, 'b' => 0 ) );
		if ( ! is_array( $starts ) ) {
			$starts = array( 'a' => 0, 'b' => 0 );
		}
		++$starts[ $variant ];
		update_option( 'sheetsync_sync_tab_ab_sync_starts', $starts, false );
	}
}

if ( ! function_exists( 'sheetsync_record_first_successful_sync' ) ) {
	function sheetsync_record_first_successful_sync(): void {
		if ( get_option( 'sheetsync_first_successful_sync_at', '' ) ) {
			return;
		}
		update_option( 'sheetsync_first_successful_sync_at', current_time( 'mysql', true ), false );
	}
}

if ( ! function_exists( 'sheetsync_get_nps_eligibility' ) ) {
	/**
	 * @return array{show: bool, days_since: int, first_sync_at: string}
	 */
	function sheetsync_get_nps_eligibility( ?int $user_id = null ): array {
		$user_id = $user_id ?? get_current_user_id();
		if ( $user_id < 1 || ! current_user_can( 'manage_woocommerce' ) ) {
			return array(
				'show'          => false,
				'days_since'    => 0,
				'first_sync_at' => '',
			);
		}
		if ( get_user_meta( $user_id, 'sheetsync_nps_submitted', true ) ) {
			return array(
				'show'          => false,
				'days_since'    => 0,
				'first_sync_at' => (string) get_option( 'sheetsync_first_successful_sync_at', '' ),
			);
		}
		if ( get_user_meta( $user_id, 'sheetsync_nps_dismissed', true ) ) {
			return array(
				'show'          => false,
				'days_since'    => 0,
				'first_sync_at' => (string) get_option( 'sheetsync_first_successful_sync_at', '' ),
			);
		}

		$first = (string) get_option( 'sheetsync_first_successful_sync_at', '' );
		if ( '' === $first ) {
			return array(
				'show'          => false,
				'days_since'    => 0,
				'first_sync_at' => '',
			);
		}

		$first_ts = strtotime( $first . ' UTC' );
		if ( ! $first_ts ) {
			return array(
				'show'          => false,
				'days_since'    => 0,
				'first_sync_at' => $first,
			);
		}

		$days = (int) floor( ( time() - $first_ts ) / DAY_IN_SECONDS );
		return array(
			'show'          => $days >= 7,
			'days_since'    => $days,
			'first_sync_at' => $first,
		);
	}
}

if ( ! function_exists( 'sheetsync_record_nps_response' ) ) {
	function sheetsync_record_nps_response( int $score, string $comment = '', ?int $user_id = null ): bool {
		$user_id = $user_id ?? get_current_user_id();
		if ( $user_id < 1 || ! current_user_can( 'manage_woocommerce' ) ) {
			return false;
		}
		$score = max( 0, min( 10, $score ) );
		$rows  = get_option( 'sheetsync_nps_responses', array() );
		if ( ! is_array( $rows ) ) {
			$rows = array();
		}
		$rows[] = array(
			'score'   => $score,
			'comment' => sanitize_textarea_field( $comment ),
			'user_id' => $user_id,
			'at'      => current_time( 'mysql', true ),
		);
		if ( count( $rows ) > 200 ) {
			$rows = array_slice( $rows, -200 );
		}
		update_option( 'sheetsync_nps_responses', $rows, false );
		update_user_meta( $user_id, 'sheetsync_nps_submitted', current_time( 'mysql', true ) );
		return true;
	}
}

if ( ! function_exists( 'sheetsync_dismiss_nps_prompt' ) ) {
	function sheetsync_dismiss_nps_prompt( ?int $user_id = null ): void {
		$user_id = $user_id ?? get_current_user_id();
		if ( $user_id > 0 ) {
			update_user_meta( $user_id, 'sheetsync_nps_dismissed', current_time( 'mysql', true ) );
		}
	}
}

if ( ! function_exists( 'sheetsync_get_nps_summary' ) ) {
	/**
	 * @return array{count: int, average: float, promoters: int, detractors: int}
	 */
	function sheetsync_get_nps_summary(): array {
		$rows = get_option( 'sheetsync_nps_responses', array() );
		if ( ! is_array( $rows ) || empty( $rows ) ) {
			return array(
				'count'      => 0,
				'average'    => 0.0,
				'promoters'  => 0,
				'detractors' => 0,
				'nps_score'  => 0,
			);
		}
		$sum = 0;
		$promoters  = 0;
		$detractors = 0;
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$score = (int) ( $row['score'] ?? -1 );
			if ( $score < 0 || $score > 10 ) {
				continue;
			}
			$sum += $score;
			if ( $score >= 9 ) {
				++$promoters;
			} elseif ( $score <= 6 ) {
				++$detractors;
			}
		}
		$count = count( $rows );
		$nps   = $count > 0 ? (int) round( ( ( $promoters - $detractors ) / $count ) * 100 ) : 0;
		return array(
			'count'      => $count,
			'average'    => $count > 0 ? round( $sum / $count, 1 ) : 0.0,
			'promoters'  => $promoters,
			'detractors' => $detractors,
			'nps_score'  => $nps,
		);
	}
}

if ( ! function_exists( 'sheetsync_get_contextual_docs' ) ) {
	/**
	 * Contextual documentation links for in-app help.
	 *
	 * @return array<string, array{label: string, url: string, tip: string}>
	 */
	function sheetsync_get_contextual_docs(): array {
		$settings = admin_url( 'admin.php?page=sheetsync-settings' );
		$docs     = apply_filters(
			'sheetsync_contextual_docs_base_url',
			'https://devnajmus.com/sheetsync'
		);
		return array(
			'wizard_google' => array(
				'label' => __( 'Connect Google', 'sheetsync-for-woocommerce' ),
				'url'   => $settings . '#tab-settings-google',
				'tip'   => __( 'Service account or OAuth — share your sheet with the service email.', 'sheetsync-for-woocommerce' ),
			),
			'wizard_sheet' => array(
				'label' => __( 'Sheet URL & tab name', 'sheetsync-for-woocommerce' ),
				'url'   => $docs . '/getting-started',
				'tip'   => __( 'Paste the full Google Sheets URL and confirm the tab name matches your data.', 'sheetsync-for-woocommerce' ),
			),
			'wizard_direction' => array(
				'label' => __( 'Sync direction', 'sheetsync-for-woocommerce' ),
				'url'   => $docs . '/sync-directions',
				'tip'   => __( 'Import from sheet, export to sheet, or two-way — pick what matches your workflow.', 'sheetsync-for-woocommerce' ),
			),
			'sync_tab' => array(
				'label' => __( 'Running sync', 'sheetsync-for-woocommerce' ),
				'url'   => $docs . '/background-sync',
				'tip'   => __( 'Use Sync now for manual runs. Enable automatic sync or cron for hands-off updates.', 'sheetsync-for-woocommerce' ),
			),
			'field_mapping' => array(
				'label' => __( 'Field mapping', 'sheetsync-for-woocommerce' ),
				'url'   => $docs . '/field-mapping',
				'tip'   => __( 'Map sheet columns to WooCommerce fields — SKU and Product ID link rows to products.', 'sheetsync-for-woocommerce' ),
			),
			'cron' => array(
				'label' => __( 'Background cron', 'sheetsync-for-woocommerce' ),
				'url'   => $settings . '#ss-external-cron-card',
				'tip'   => __( 'External cron URL keeps large catalogs syncing when wp-cron is slow.', 'sheetsync-for-woocommerce' ),
			),
			'conflicts' => array(
				'label' => __( 'Sync conflicts', 'sheetsync-for-woocommerce' ),
				'url'   => admin_url( 'admin.php?page=sheetsync-conflicts' ),
				'tip'   => __( 'When the same product changes in WooCommerce and the sheet, review conflicts here.', 'sheetsync-for-woocommerce' ),
			),
		);
	}
}

if ( ! function_exists( 'sheetsync_contextual_doc_link' ) ) {
	/**
	 * Inline contextual help link with tooltip.
	 */
	function sheetsync_contextual_doc_link( string $context, string $label = '' ): string {
		$docs = sheetsync_get_contextual_docs();
		if ( ! isset( $docs[ $context ] ) ) {
			return '';
		}
		$entry = $docs[ $context ];
		$text  = $label !== '' ? $label : (string) $entry['label'];
		$tip   = function_exists( 'sheetsync_help_tip' ) ? sheetsync_help_tip( (string) $entry['tip'] ) : '';
		return '<span class="ss-contextual-doc">'
			. '<a href="' . esc_url( (string) $entry['url'] ) . '" target="_blank" rel="noopener" class="ss-contextual-doc-link">'
			. '<span class="dashicons dashicons-book-alt" aria-hidden="true"></span> '
			. esc_html( $text )
			. '</a>'
			. $tip
			. '</span>';
	}
}

if ( ! function_exists( 'sheetsync_get_unified_branding' ) ) {
	/**
	 * Wizard + Store Reports branding in one payload for the Agency Hub.
	 *
	 * @return array<string, mixed>
	 */
	function sheetsync_get_unified_branding(): array {
		$wizard = sheetsync_get_wizard_branding();
		$dash   = class_exists( 'SheetSync_Dashboard_Phase3', false )
			? SheetSync_Dashboard_Phase3::get_branding_for_ui()
			: array(
				'app_name'       => '',
				'logo_url'       => '',
				'primary_color'  => '#6c63ff',
				'accent_color'   => '#22d3a5',
				'hide_pro_badge' => false,
			);

		$settings = class_exists( 'SheetSync_Dashboard_Enhancements', false )
			? SheetSync_Dashboard_Enhancements::get_settings()
			: array();

		return array(
			'wizard'        => $wizard,
			'dashboard'     => array(
				'app_name'       => (string) ( $dash['app_name'] ?? '' ),
				'logo_url'       => (string) ( $dash['logo_url'] ?? '' ),
				'primary_color'  => (string) ( $dash['primary_color'] ?? '#6c63ff' ),
				'accent_color'   => (string) ( $dash['accent_color'] ?? '#22d3a5' ),
				'hide_pro_badge' => ! empty( $dash['hide_pro_badge'] ),
				'pwa_enabled'    => ! isset( $settings['pwa_enabled'] ) || $settings['pwa_enabled'] === '1',
			),
			'preview_title' => (string) ( $wizard['title'] !== '' ? $wizard['title'] : ( ( $dash['app_name'] ?? '' ) !== '' ? $dash['app_name'] : __( 'SheetSync', 'sheetsync-for-woocommerce' ) ) ),
			'preview_logo'  => (string) ( $wizard['logo_url'] !== '' ? $wizard['logo_url'] : ( $dash['logo_url'] ?? '' ) ),
		);
	}
}

if ( ! function_exists( 'sheetsync_get_role_permission_matrix' ) ) {
	/**
	 * Store Reports role access matrix for agency UI.
	 *
	 * @return array<string, mixed>
	 */
	function sheetsync_get_role_permission_matrix(): array {
		$settings = class_exists( 'SheetSync_Dashboard_Enhancements', false )
			? SheetSync_Dashboard_Enhancements::get_settings()
			: array();

		$dashboards = array(
			array(
				'key'         => 'sales',
				'label'       => __( 'Sales Store Reports', 'sheetsync-for-woocommerce' ),
				'setting_key' => 'access_sales_roles',
			),
			array(
				'key'         => 'inventory',
				'label'       => __( 'Inventory Store Reports', 'sheetsync-for-woocommerce' ),
				'setting_key' => 'access_inventory_roles',
			),
			array(
				'key'         => 'orders',
				'label'       => __( 'Orders export panel', 'sheetsync-for-woocommerce' ),
				'setting_key' => 'access_orders_roles',
			),
		);

		$priority = array( 'administrator', 'shop_manager', 'editor', 'author', 'contributor', 'subscriber', 'customer' );
		$wp_roles = wp_roles();
		$roles    = array();

		foreach ( $priority as $slug ) {
			if ( isset( $wp_roles->roles[ $slug ] ) ) {
				$roles[] = array(
					'slug'  => $slug,
					'label' => translate_user_role( $wp_roles->roles[ $slug ]['name'] ),
				);
			}
		}
		foreach ( $wp_roles->roles as $slug => $role ) {
			if ( in_array( $slug, $priority, true ) ) {
				continue;
			}
			$roles[] = array(
				'slug'  => $slug,
				'label' => translate_user_role( $role['name'] ),
			);
		}

		$rows = array();
		foreach ( $dashboards as $dash ) {
			$raw     = (string) ( $settings[ $dash['setting_key'] ] ?? 'administrator,shop_manager' );
			$allowed = array_map( 'trim', explode( ',', $raw ) );
			$cells   = array();
			foreach ( $roles as $role ) {
				$cells[ $role['slug'] ] = in_array( $role['slug'], $allowed, true );
			}
			$rows[] = array(
				'key'         => $dash['key'],
				'label'       => $dash['label'],
				'setting_key' => $dash['setting_key'],
				'roles'       => $cells,
			);
		}

		return array(
			'roles'      => $roles,
			'dashboards' => $rows,
			'is_pro'     => function_exists( 'sheetsync_is_pro' ) && sheetsync_is_pro(),
		);
	}
}

if ( ! function_exists( 'sheetsync_get_connection_health_issues' ) ) {
	/**
	 * Per-connection health flags for agency dashboards.
	 *
	 * @param object $conn Connection row.
	 * @return array<int, array{code: string, label: string, severity: string}>
	 */
	function sheetsync_get_connection_health_issues( object $conn ): array {
		$conn_id = (int) ( $conn->id ?? 0 );
		if ( $conn_id < 1 ) {
			return array();
		}

		$issues = array();
		$type   = (string) ( $conn->connection_type ?? 'products' );
		$sheet  = sheetsync_parse_spreadsheet_id( (string) ( $conn->spreadsheet_id ?? '' ) );

		if ( 'active' !== (string) ( $conn->status ?? '' ) ) {
			$issues[] = array(
				'code'     => 'inactive',
				'label'    => __( 'Connection paused', 'sheetsync-for-woocommerce' ),
				'severity' => 'warn',
			);
		}
		if ( $sheet === '' ) {
			$issues[] = array(
				'code'     => 'no_spreadsheet',
				'label'    => __( 'Spreadsheet ID missing', 'sheetsync-for-woocommerce' ),
				'severity' => 'warn',
			);
		}
		if ( empty( $conn->last_sync_at ) ) {
			$issues[] = array(
				'code'     => 'never_synced',
				'label'    => __( 'Never synced', 'sheetsync-for-woocommerce' ),
				'severity' => 'info',
			);
		}
		if ( function_exists( 'sheetsync_is_automatic_sync_enabled' ) && ! sheetsync_is_automatic_sync_enabled( $conn_id ) ) {
			$issues[] = array(
				'code'     => 'auto_sync_off',
				'label'    => __( 'Automatic sync off', 'sheetsync-for-woocommerce' ),
				'severity' => 'info',
			);
		}

		if ( class_exists( 'SheetSync_Sync_Engine', false ) && SheetSync_Sync_Engine::is_orders_type( $type ) ) {
			$direction = (string) ( $conn->sync_direction ?? 'sheets_to_wc' );
			$pulls     = in_array( $direction, array( 'sheets_to_wc', 'two_way' ), true );
			if ( $pulls && 'two_way' !== $direction ) {
				$issues[] = array(
					'code'     => 'two_way_recommended',
					'label'    => __( 'Enable Two-Way sync', 'sheetsync-for-woocommerce' ),
					'severity' => 'warn',
				);
			}
			if ( function_exists( 'sheetsync_order_has_companion_connection' ) && ! sheetsync_order_has_companion_connection( $type ) ) {
				$issues[] = array(
					'code'     => 'missing_companion',
					'label'    => __( 'Add destination tab', 'sheetsync-for-woocommerce' ),
					'severity' => 'warn',
				);
			}
		} elseif ( class_exists( 'SheetSync_Field_Mapper', false ) && empty( SheetSync_Field_Mapper::get_maps( $conn_id ) ) ) {
			$issues[] = array(
				'code'     => 'no_field_maps',
				'label'    => __( 'Field mapping not set', 'sheetsync-for-woocommerce' ),
				'severity' => 'warn',
			);
		}

		if ( class_exists( 'SheetSync_Product_Map_Repository', false ) && class_exists( 'SheetSync_Sync_Engine', false )
			&& ! SheetSync_Sync_Engine::is_orders_type( $type ) ) {
			$conflicts = ( new SheetSync_Product_Map_Repository() )->count_conflicts( $conn_id );
			if ( $conflicts > 0 ) {
				$issues[] = array(
					'code'     => 'conflicts',
					'label'    => sprintf(
						/* translators: %d: conflict count */
						_n( '%d conflict', '%d conflicts', $conflicts, 'sheetsync-for-woocommerce' ),
						$conflicts
					),
					'severity' => 'warn',
				);
			}

			if ( class_exists( 'SheetSync_Import_Row_Service', false ) ) {
				$deferred = SheetSync_Import_Row_Service::get_deferred_import_status( $conn_id );
				$pending  = (int) ( $deferred['pending'] ?? 0 );
				$exhaust  = (int) ( $deferred['exhausted'] ?? 0 );
				if ( $pending > 0 ) {
					$issues[] = array(
						'code'     => 'deferred_imports',
						'label'    => sprintf(
							/* translators: 1: pending count, 2: max retry attempts */
							_n(
								'%1$d variation/grouped row waiting for parent/child (retries up to %2$d)',
								'%1$d variation/grouped rows waiting for parent/child (retries up to %2$d)',
								$pending,
								'sheetsync-for-woocommerce'
							),
							$pending,
							(int) ( $deferred['max_attempts'] ?? SheetSync_Import_Row_Service::deferred_max_attempts() )
						),
						'severity' => 'warn',
					);
				}
				if ( $exhaust > 0 ) {
					$issues[] = array(
						'code'     => 'deferred_exhausted',
						'label'    => sprintf(
							/* translators: %d: exhausted row count */
							_n(
								'%d deferred import row gave up after max retries',
								'%d deferred import rows gave up after max retries',
								$exhaust,
								'sheetsync-for-woocommerce'
							),
							$exhaust
						),
						'severity' => 'warn',
					);
				}
			}
		}

		return $issues;
	}
}

if ( ! function_exists( 'sheetsync_get_connections_health_dashboard' ) ) {
	/**
	 * Multi-connection health overview for agencies.
	 *
	 * @return array<string, mixed>
	 */
	function sheetsync_get_connections_health_dashboard(): array {
		global $wpdb;

		$connections = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			"SELECT * FROM {$wpdb->prefix}sheetsync_connections ORDER BY name ASC"
		);

		$rows         = array();
		$healthy      = 0;
		$needs_action = 0;

		foreach ( (array) $connections as $conn ) {
			$conn_id = (int) ( $conn->id ?? 0 );
			if ( $conn_id < 1 ) {
				continue;
			}

			$issues   = sheetsync_get_connection_health_issues( $conn );
			$severity = 'ok';
			foreach ( $issues as $issue ) {
				if ( ( $issue['severity'] ?? '' ) === 'warn' ) {
					$severity = 'warn';
					break;
				}
				if ( 'warn' !== $severity && ( $issue['severity'] ?? '' ) === 'info' ) {
					$severity = 'info';
				}
			}

			if ( empty( $issues ) ) {
				++$healthy;
			} else {
				++$needs_action;
			}

			$sheet_id = sheetsync_parse_spreadsheet_id( (string) ( $conn->spreadsheet_id ?? '' ) );
			$rows[]   = array(
				'id'           => $conn_id,
				'name'         => (string) ( $conn->name ?? '' ),
				'type'         => (string) ( $conn->connection_type ?? 'products' ),
				'status'       => (string) ( $conn->status ?? '' ),
				'last_sync_at' => (string) ( $conn->last_sync_at ?? '' ),
				'issues'       => $issues,
				'severity'     => $severity,
				'edit_url'     => admin_url( 'admin.php?page=sheetsync&sheetsync_action=edit&connection_id=' . $conn_id ),
				'sync_tab_url' => admin_url( 'admin.php?page=sheetsync&sheetsync_action=edit&connection_id=' . $conn_id . '#tab-sync' ),
				'sheet_url'    => $sheet_id !== '' ? sheetsync_dashboard_export_sheet_url( $sheet_id ) : '',
			);
		}

		return array(
			'connections'  => $rows,
			'total'        => count( $rows ),
			'healthy'      => $healthy,
			'needs_action' => $needs_action,
		);
	}
}

if ( ! function_exists( 'sheetsync_get_activity_feed' ) ) {
	/**
	 * Site-wide recent sync activity (plain-language).
	 *
	 * @return array<int, array<string, mixed>>
	 */
	function sheetsync_get_activity_feed( int $limit = 20 ): array {
		if ( ! class_exists( 'SheetSync_Logger', false ) ) {
			return array();
		}

		$limit = max( 1, min( 50, $limit ) );
		$logs  = SheetSync_Logger::get_logs( $limit );
		$now   = (int) current_time( 'timestamp' );
		$items = array();

		foreach ( (array) $logs as $log ) {
			if ( ! is_array( $log ) ) {
				continue;
			}
			$ts      = ! empty( $log['created_at'] ) ? strtotime( (string) $log['created_at'] ) : 0;
			$status  = (string) ( $log['status'] ?? '' );
			$conn    = (int) ( $log['connection_id'] ?? 0 );
			$items[] = array(
				'id'              => (int) ( $log['id'] ?? 0 ),
				'connection_id'   => $conn,
				'connection_name' => (string) ( $log['connection_name'] ?? __( '(Unnamed)', 'sheetsync-for-woocommerce' ) ),
				'status'          => $status,
				'status_label'    => SheetSync_Logger::human_status_label( $status ),
				'category_label'  => SheetSync_Logger::human_category_label( $log ),
				'message'         => SheetSync_Logger::display_message( (string) ( $log['message'] ?? '' ) ),
				'time_ago'        => $ts > 0 ? human_time_diff( $ts, $now ) . ' ' . __( 'ago', 'sheetsync-for-woocommerce' ) : '—',
				'rows_ok'         => (int) ( $log['rows_ok'] ?? 0 ),
				'rows_errored'    => (int) ( $log['rows_errored'] ?? 0 ),
				'log_url'         => admin_url( 'admin.php?page=sheetsync-logs' . ( $conn > 0 ? '&connection_id=' . $conn : '' ) ),
				'sync_tab_url'    => $conn > 0
					? admin_url( 'admin.php?page=sheetsync&sheetsync_action=edit&connection_id=' . $conn . '#tab-sync' )
					: '',
			);
		}

		return $items;
	}
}

if ( ! function_exists( 'sheetsync_get_sheet_template_gallery' ) ) {
	/**
	 * Recommended sheet / connection templates for agencies.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	function sheetsync_get_sheet_template_gallery(): array {
		$is_pro = function_exists( 'sheetsync_is_pro' ) && sheetsync_is_pro();

		$items = array(
			array(
				'id'          => 'product_catalog',
				'title'       => __( 'Product catalog sync', 'sheetsync-for-woocommerce' ),
				'description' => __( 'Two-way or one-way sync between WooCommerce products and a Google Sheet — ideal for daily price and stock updates.', 'sheetsync-for-woocommerce' ),
				'badge'       => __( 'Most popular', 'sheetsync-for-woocommerce' ),
				'icon'        => 'archive',
				'cta_label'   => __( 'New product connection', 'sheetsync-for-woocommerce' ),
				'cta_url'     => admin_url( 'admin.php?page=sheetsync&sheetsync_action=new' ),
			),
			array(
				'id'              => 'variable_products',
				'title'           => __( 'Variable products', 'sheetsync-for-woocommerce' ),
				'description'     => __( 'Sync sizes, colors, and variation SKUs from a structured sheet layout.', 'sheetsync-for-woocommerce' ),
				'icon'            => 'tag',
				'cta_label'       => __( 'Read variable products guide', 'sheetsync-for-woocommerce' ),
				'cta_url'         => admin_url( 'admin.php?page=sheetsync-settings#tab-settings-help' ),
				'secondary_label' => __( 'New connection', 'sheetsync-for-woocommerce' ),
				'secondary_url'   => admin_url( 'admin.php?page=sheetsync&sheetsync_action=new' ),
			),
		);

		if ( $is_pro ) {
			$items[] = array(
				'id'          => 'order_fulfill',
				'title'       => __( 'Fulfill orders from sheet', 'sheetsync-for-woocommerce' ),
				'description' => __( 'Processing + Completed tabs with two-way sync — change status in column C and rows move automatically.', 'sheetsync-for-woocommerce' ),
				'badge'       => __( 'Pro', 'sheetsync-for-woocommerce' ),
				'icon'        => 'cart',
				'cta_label'   => __( 'Order Workflow Assistant', 'sheetsync-for-woocommerce' ),
				'cta_url'     => admin_url( 'admin.php?page=sheetsync-order-workflow' ),
			);
			$items[] = array(
				'id'          => 'store_reports',
				'title'       => __( 'Sales & inventory reports', 'sheetsync-for-woocommerce' ),
				'description' => __( 'Periodic exports to Google Sheets — separate from live sync connections.', 'sheetsync-for-woocommerce' ),
				'icon'        => 'chart-bar',
				'cta_label'   => __( 'Open Store Reports', 'sheetsync-for-woocommerce' ),
				'cta_url'     => admin_url( 'admin.php?page=sheetsync-dashboards' ),
			);
		}

		return $items;
	}
}

if ( ! function_exists( 'sheetsync_get_pwa_promo_summary' ) ) {
	/**
	 * Mobile PWA widget promotion for store owners on tablet/phone.
	 *
	 * @return array<string, mixed>
	 */
	function sheetsync_get_pwa_promo_summary(): array {
		$enabled = true;
		if ( class_exists( 'SheetSync_Dashboard_Enhancements', false ) ) {
			$settings = SheetSync_Dashboard_Enhancements::get_settings();
			$enabled  = ! isset( $settings['pwa_enabled'] ) || $settings['pwa_enabled'] === '1';
		}

		return array(
			'enabled'       => $enabled,
			'is_pro'        => function_exists( 'sheetsync_is_pro' ) && sheetsync_is_pro(),
			'pwa_url'       => home_url( '/sheetsync-pwa/' ),
			'dashboard_url' => admin_url( 'admin.php?page=sheetsync-dashboards' ),
		);
	}
}

if ( ! function_exists( 'sheetsync_get_agency_hub_summary' ) ) {
	/**
	 * Aggregated agency / enterprise hub data (Phase 4).
	 *
	 * @return array<string, mixed>
	 */
	function sheetsync_get_agency_hub_summary(): array {
		return array(
			'branding'  => sheetsync_get_unified_branding(),
			'roles'     => sheetsync_get_role_permission_matrix(),
			'health'    => sheetsync_get_connections_health_dashboard(),
			'activity'  => sheetsync_get_activity_feed( 20 ),
			'templates' => sheetsync_get_sheet_template_gallery(),
			'pwa'       => sheetsync_get_pwa_promo_summary(),
			'is_pro'    => function_exists( 'sheetsync_is_pro' ) && sheetsync_is_pro(),
			'can_brand' => current_user_can( 'manage_options' ),
		);
	}
}

if ( ! function_exists( 'sheetsync_admin_menu_capability' ) ) {
	/**
	 * Capability for SheetSync admin menus and permission checks.
	 */
	function sheetsync_admin_menu_capability(): string {
		$allowed_caps = array( 'manage_woocommerce', 'manage_options', 'edit_shop_orders' );
		$preferred    = apply_filters( 'sheetsync_admin_capability', 'manage_woocommerce' );
		if ( ! in_array( $preferred, $allowed_caps, true ) ) {
			$preferred = 'manage_woocommerce';
		}

		foreach ( array_unique( array_merge( array( $preferred ), $allowed_caps ) ) as $cap ) {
			if ( current_user_can( $cap ) ) {
				return $cap;
			}
		}

		return 'manage_woocommerce';
	}
}
