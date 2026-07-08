<?php
/**
 * Registers Action Scheduler hooks for SheetSync jobs.
 *
 * @package SheetSync_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'SheetSync_Action_Scheduler_Registration' ) ) :

class SheetSync_Action_Scheduler_Registration {

	private const DEFERRED_PUSH_BATCH = 50;
	private const DEFERRED_ORDER_PUSH_BATCH = 10;

	public function __construct() {
		add_action( 'sheetsync_run_job', array( $this, 'run_job' ), 10, 1 );
		add_action( 'sheetsync_batch_pull', array( $this, 'run_job' ), 10, 1 );
		add_action( 'sheetsync_batch_push', array( $this, 'run_job' ), 10, 1 );
		add_action( 'sheetsync_deferred_push', array( $this, 'deferred_push' ), 10, 1 );
		add_action( 'sheetsync_deferred_order_push', array( $this, 'deferred_order_push' ), 10 );
		add_action( 'sheetsync_deferred_import_retry', array( $this, 'deferred_import_retry' ), 10, 1 );
		add_action( 'sheetsync_process_media_queue', array( $this, 'process_media_queue' ), 10, 1 );
		add_action( 'sheetsync_archive_logs', array( $this, 'archive_logs' ), 10 );
		$this->maybe_schedule_log_archive();
	}

	private function maybe_schedule_log_archive(): void {
		if ( ! function_exists( 'as_schedule_recurring_action' ) || ! function_exists( 'as_next_scheduled_action' ) ) {
			return;
		}
		if ( as_next_scheduled_action( 'sheetsync_archive_logs', array(), 'sheetsync' ) ) {
			return;
		}
		as_schedule_recurring_action(
			time() + HOUR_IN_SECONDS,
			DAY_IN_SECONDS,
			'sheetsync_archive_logs',
			array(),
			'sheetsync'
		);
	}

	public function archive_logs(): void {
		if ( function_exists( 'sheetsync_archive_old_logs' ) ) {
			sheetsync_archive_old_logs();
		}
		// FIX Performance: piggyback the sync_jobs retention pass on the same daily cron —
		// sheetsync_sync_jobs had no purge mechanism at all before this.
		if ( function_exists( 'sheetsync_purge_old_sync_jobs' ) ) {
			sheetsync_purge_old_sync_jobs();
		}
	}

	public function run_job( int $job_id ): void {
		if ( ! defined( 'SHEETSYNC_BG_SYNC' ) ) {
			define( 'SHEETSYNC_BG_SYNC', true );
		}
		if ( function_exists( 'set_time_limit' ) ) {
			set_time_limit( max( 30, (int) apply_filters( 'sheetsync_as_job_time_limit', 45 ) ) ); // phpcs:ignore WordPress.PHP.DiscouragedFunctions.discouraged
		}
		wp_raise_memory_limit( 'admin' );
		( new SheetSync_Job_Runner() )->tick( $job_id );
	}

	public function deferred_push( int $connection_id ): void {
		if ( ! defined( 'SHEETSYNC_BG_SYNC' ) ) {
			define( 'SHEETSYNC_BG_SYNC', true );
		}

		if ( ! function_exists( 'sheetsync_get_dirty_product_ids' ) ) {
			return;
		}
		$product_ids = sheetsync_get_dirty_product_ids( $connection_id, self::DEFERRED_PUSH_BATCH );
		if ( empty( $product_ids ) ) {
			return;
		}

		$conn = SheetSync_Sync_Engine::get_connection( $connection_id );
		// FIX Major: also require an active connection, not just a push-capable
		// direction — previously a connection paused after a product was marked dirty
		// but before this deferred job ran would still receive the push.
		if ( ! $conn || 'active' !== (string) ( $conn->status ?? '' ) || ! sheetsync_connection_allows_push( $conn ) ) {
			if ( function_exists( 'sheetsync_clear_all_dirty_products' ) ) {
				sheetsync_clear_all_dirty_products( $connection_id );
			}
			return;
		}

		if ( function_exists( 'sheetsync_is_sync_locked' ) && sheetsync_is_sync_locked( $connection_id ) ) {
			$this->reschedule_deferred_push( $connection_id, 30 );
			return;
		}

		$state_repo = class_exists( 'SheetSync_Sync_State_Repository', false )
			? new SheetSync_Sync_State_Repository()
			: null;
		if ( $state_repo && ! $state_repo->try_realtime_slot( $connection_id, 120 ) ) {
			$this->reschedule_deferred_push( $connection_id, 15 );
			return;
		}

		$map_repo = class_exists( 'SheetSync_Product_Map_Repository', false )
			? new SheetSync_Product_Map_Repository()
			: null;

		try {
			$pusher = new SheetSync_Push_To_Sheet_Service();

			if ( $map_repo ) {
				$map_repo->prefetch_by_product_ids( $connection_id, $product_ids );
			}

			$products_by_id = function_exists( 'sheetsync_load_products_batch' )
				? sheetsync_load_products_batch( $product_ids )
				: array();

			// FIX Major (lost updates under concurrency): only ever delete the specific
			// product_ids this run actually finished with — never a blind "whatever the
			// queue looked like a moment ago" overwrite. A product marked dirty by a
			// concurrent request while this loop is running (which can take several
			// seconds across up to 50 API pushes) simply isn't in $product_ids, so it's
			// left untouched here and picked up on the very next tick instead of being
			// silently dropped.
			$done = array();
			foreach ( $product_ids as $product_id ) {
				$product = $products_by_id[ $product_id ] ?? wc_get_product( $product_id );
				if ( ! $product ) {
					$done[] = $product_id;
					continue;
				}
				if ( $pusher->push_single_product_unlocked( $product, $conn ) ) {
					$done[] = $product_id;
				}
			}

			if ( $map_repo && method_exists( $map_repo, 'clear_prefetch_cache' ) ) {
				$map_repo->clear_prefetch_cache();
			}

			if ( ! empty( $done ) && function_exists( 'sheetsync_clear_dirty_products' ) ) {
				sheetsync_clear_dirty_products( $connection_id, $done );
			}

			if ( function_exists( 'sheetsync_count_dirty_products' ) && sheetsync_count_dirty_products( $connection_id ) > 0 ) {
				$this->reschedule_deferred_push( $connection_id, 5 );
			}
		} finally {
			if ( $state_repo ) {
				$state_repo->release_realtime_slot( $connection_id );
			}
		}
	}

	public function deferred_order_push(): void {
		if ( ! defined( 'SHEETSYNC_BG_SYNC' ) ) {
			define( 'SHEETSYNC_BG_SYNC', true );
		}

		$key   = 'sheetsync_dirty_orders';
		$dirty = get_transient( $key );
		if ( ! is_array( $dirty ) || empty( $dirty ) ) {
			return;
		}

		if ( ! class_exists( 'SheetSync_Order_Sync', false ) ) {
			return;
		}

		$deadline = time() + (int) apply_filters( 'sheetsync_deferred_order_push_deadline_seconds', 20 );
		$sync     = new SheetSync_Order_Sync();
		$order_ids = array_slice( array_map( 'intval', array_keys( $dirty ) ), 0, self::DEFERRED_ORDER_PUSH_BATCH );

		foreach ( $order_ids as $order_id ) {
			if ( time() >= $deadline ) {
				break;
			}
			try {
				if ( $sync->sync_deferred_order( $order_id ) ) {
					unset( $dirty[ $order_id ] );
				}
			} catch ( Throwable $e ) {
				SheetSync_Logger::error(
					sprintf( 'Deferred order push failed for #%d: %s', $order_id, $e->getMessage() )
				);
			}
		}

		if ( ! empty( $dirty ) ) {
			set_transient( $key, $dirty, 15 * MINUTE_IN_SECONDS );
			if ( function_exists( 'sheetsync_schedule_deferred_order_push' ) ) {
				sheetsync_schedule_deferred_order_push( 5, false );
			}
		} else {
			delete_transient( $key );
		}
	}

	private function reschedule_deferred_push( int $connection_id, int $delay_seconds ): void {
		if ( function_exists( 'sheetsync_schedule_deferred_push' ) ) {
			sheetsync_schedule_deferred_push( $connection_id, $delay_seconds, false );
			return;
		}
		if ( ! function_exists( 'as_schedule_single_action' ) ) {
			return;
		}
		if ( as_next_scheduled_action( 'sheetsync_deferred_push', array( $connection_id ), 'sheetsync' ) ) {
			return;
		}
		as_schedule_single_action(
			time() + max( 1, $delay_seconds ),
			'sheetsync_deferred_push',
			array( $connection_id ),
			'sheetsync'
		);
	}

	public function deferred_import_retry( int $connection_id ): void {
		if ( $connection_id < 1 || ! class_exists( 'SheetSync_Import_Row_Service', false ) ) {
			return;
		}
		if ( ! SheetSync_Import_Row_Service::has_pending_deferred_imports( $connection_id ) ) {
			return;
		}
		if ( function_exists( 'sheetsync_is_sync_locked' ) && sheetsync_is_sync_locked( $connection_id ) ) {
			SheetSync_Import_Row_Service::schedule_deferred_import_retry( $connection_id );
			return;
		}

		$conn = SheetSync_Sync_Engine::get_connection( $connection_id );
		if ( ! $conn || ! class_exists( 'SheetSync_Field_Mapper', false ) ) {
			return;
		}

		if ( function_exists( 'set_time_limit' ) ) {
			set_time_limit( max( 30, (int) apply_filters( 'sheetsync_deferred_import_retry_time_limit', 45 ) ) ); // phpcs:ignore WordPress.PHP.DiscouragedFunctions.discouraged
		}
		wp_raise_memory_limit( 'admin' );

		$maps  = SheetSync_Field_Mapper::get_maps_for_sync( $connection_id, $conn );
		$retry = SheetSync_Import_Row_Service::retry_deferred_import_passes( $connection_id, $maps, false );
		if ( (int) ( $retry['processed'] ?? 0 ) + (int) ( $retry['errors'] ?? 0 ) > 0
			&& class_exists( 'SheetSync_Logger', false ) ) {
			SheetSync_Logger::log(
				$connection_id,
				'import',
				( (int) ( $retry['errors'] ?? 0 ) ) > 0 ? 'partial' : 'success',
				(int) ( $retry['processed'] ?? 0 ),
				(int) ( $retry['skipped'] ?? 0 ),
				sprintf(
					/* translators: 1: processed, 2: errors, 3: pending count */
					__( 'Background deferred import retry: %1$d processed, %2$d errors (%3$d still queued).', 'sheetsync-for-woocommerce' ),
					(int) ( $retry['processed'] ?? 0 ),
					(int) ( $retry['errors'] ?? 0 ),
					(int) ( SheetSync_Import_Row_Service::get_deferred_import_status( $connection_id )['pending'] ?? 0 )
				),
				(int) ( $retry['errors'] ?? 0 )
			);
		}

		if ( SheetSync_Import_Row_Service::has_pending_deferred_imports( $connection_id ) ) {
			SheetSync_Import_Row_Service::schedule_deferred_import_retry( $connection_id );
		}
	}

	public function process_media_queue( int $connection_id = 0 ): void {
		if ( ! class_exists( 'SheetSync_Media_Queue', false ) ) {
			return;
		}
		if ( function_exists( 'set_time_limit' ) ) {
			set_time_limit( max( 30, (int) apply_filters( 'sheetsync_media_queue_time_limit', 45 ) ) ); // phpcs:ignore WordPress.PHP.DiscouragedFunctions.discouraged
		}
		wp_raise_memory_limit( 'admin' );
		$deadline = time() + (int) apply_filters( 'sheetsync_media_queue_deadline_seconds', 40 );
		SheetSync_Media_Queue::process_batch( $connection_id, 0, $deadline );
	}
}

endif;
