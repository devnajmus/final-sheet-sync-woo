<?php
/**
 * Enqueue and retry persisted failed Google Sheets API operations.
 *
 * @package SheetSync_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'SheetSync_Failed_Ops_Service' ) ) :

class SheetSync_Failed_Ops_Service {

	private SheetSync_Failed_Ops_Repository $repo;

	public function __construct( ?SheetSync_Failed_Ops_Repository $repo = null ) {
		$this->repo = $repo ?? new SheetSync_Failed_Ops_Repository();
	}

	/**
	 * @param array<int, array<string, mixed>> $items Push pending items (may include WC_Product).
	 */
	public function enqueue_push_items( int $connection_id, int $job_id, array $items, string $error ): int {
		if ( ! function_exists( 'sheetsync_failed_ops_enabled' ) || ! sheetsync_failed_ops_enabled() ) {
			return 0;
		}

		$queued = 0;
		foreach ( $items as $item ) {
			$product_id = (int) ( $item['product_id'] ?? 0 );
			if ( $product_id < 1 ) {
				continue;
			}

			$sheet_row = (int) ( $item['sheet_row'] ?? 0 );
			$op_type   = $sheet_row > 0 ? 'push_update' : 'push_append';
			$payload   = array(
				'product_id'      => $product_id,
				'external_key'    => (string) ( $item['external_key'] ?? '' ),
				'sheet_row'       => $sheet_row,
				'row_data'        => (array) ( $item['row_data'] ?? array() ),
				'new_hash'        => (string) ( $item['new_hash'] ?? '' ),
				'row_hash'        => (string) ( $item['row_hash'] ?? '' ),
				'wc_modified_gmt' => (string) ( $item['wc_modified_gmt'] ?? '' ),
			);

			$id = $this->repo->upsert(
				array(
					'connection_id' => $connection_id,
					'job_id'        => $job_id,
					'op_type'       => $op_type,
					'dedupe_key'    => 'push:' . $product_id,
					'payload'       => $payload,
					'last_error'    => $error,
				)
			);
			if ( $id > 0 ) {
				++$queued;
			}
		}

		return $queued;
	}

	public function enqueue_pull_read(
		int $connection_id,
		int $job_id,
		int $offset,
		int $start_row,
		int $end_row,
		string $error
	): int {
		if ( ! function_exists( 'sheetsync_failed_ops_enabled' ) || ! sheetsync_failed_ops_enabled() ) {
			return 0;
		}

		return $this->repo->upsert(
			array(
				'connection_id' => $connection_id,
				'job_id'        => $job_id,
				'op_type'       => 'pull_read',
				'dedupe_key'    => 'pull:' . $offset,
				'payload'       => array(
					'offset'    => $offset,
					'start_row' => $start_row,
					'end_row'   => $end_row,
				),
				'last_error'    => $error,
			)
		);
	}

	public function enqueue_order_pull_read(
		int $connection_id,
		int $job_id,
		int $offset,
		int $start_row,
		int $end_row,
		string $error
	): int {
		if ( ! function_exists( 'sheetsync_failed_ops_enabled' ) || ! sheetsync_failed_ops_enabled() ) {
			return 0;
		}

		return $this->repo->upsert(
			array(
				'connection_id' => $connection_id,
				'job_id'        => $job_id,
				'op_type'       => 'order_pull_read',
				'dedupe_key'    => 'order_pull:' . $offset,
				'payload'       => array(
					'offset'    => $offset,
					'start_row' => $start_row,
					'end_row'   => $end_row,
				),
				'last_error'    => $error,
			)
		);
	}

	/**
	 * @param array<int, array<int, string>> $rows
	 */
	public function enqueue_order_push(
		int $connection_id,
		int $job_id,
		int $sheet_row,
		array $rows,
		string $error
	): int {
		if ( ! function_exists( 'sheetsync_failed_ops_enabled' ) || ! sheetsync_failed_ops_enabled() ) {
			return 0;
		}

		if ( $sheet_row < 1 || empty( $rows ) ) {
			return 0;
		}

		$first_order_id = (int) ( $rows[0][0] ?? 0 );

		return $this->repo->upsert(
			array(
				'connection_id' => $connection_id,
				'job_id'        => $job_id,
				'op_type'       => 'order_push',
				'dedupe_key'    => 'order_push:' . $sheet_row . ':' . $first_order_id,
				'payload'       => array(
					'sheet_row' => $sheet_row,
					'rows'      => $rows,
				),
				'last_error'    => $error,
			)
		);
	}

	/**
	 * FIX Major (data-staleness): queue a blank-out of a single sheet row — used when a
	 * WooCommerce product/variation is deleted or trashed so the row doesn't linger with
	 * stale data forever (previously nothing ever cleared it; see
	 * sheetsync_handle_product_delete_for_maps()). Deduped per (connection_id, sheet_row)
	 * so repeated deletes of the same row collapse into one retry entry.
	 */
	public function enqueue_clear_row( int $connection_id, int $sheet_row, string $reason ): int {
		if ( ! function_exists( 'sheetsync_failed_ops_enabled' ) || ! sheetsync_failed_ops_enabled() ) {
			return 0;
		}
		if ( $connection_id < 1 || $sheet_row < 1 ) {
			return 0;
		}

		return $this->repo->upsert(
			array(
				'connection_id' => $connection_id,
				'op_type'       => 'clear_row',
				'dedupe_key'    => 'clear_row:' . $sheet_row,
				'payload'       => array( 'sheet_row' => $sheet_row ),
				'last_error'    => $reason,
			)
		);
	}

	/**
	 * Clear a pending product pull read retry after inline/job success at the same offset.
	 */
	public function resolve_pull_read( int $connection_id, int $offset ): void {
		if ( ! function_exists( 'sheetsync_failed_ops_enabled' ) || ! sheetsync_failed_ops_enabled() || $offset < 0 ) {
			return;
		}
		$this->repo->mark_done_by_dedupe_key( $connection_id, 'pull:' . $offset );
	}

	/**
	 * Clear a pending order pull read retry after inline/job success at the same offset.
	 */
	public function resolve_order_pull_read( int $connection_id, int $offset ): void {
		if ( ! function_exists( 'sheetsync_failed_ops_enabled' ) || ! sheetsync_failed_ops_enabled() || $offset < 0 ) {
			return;
		}
		$this->repo->mark_done_by_dedupe_key( $connection_id, 'order_pull:' . $offset );
	}

	/**
	 * Retry pending failed ops for a connection until deadline.
	 *
	 * @return array{processed: int, errors: int, remaining: int}
	 */
	public function drain_for_connection( int $connection_id, object $conn, int $deadline, int $job_id = 0 ): array {
		if ( ! function_exists( 'sheetsync_failed_ops_enabled' ) || ! sheetsync_failed_ops_enabled() ) {
			return array(
				'processed' => 0,
				'errors'    => 0,
				'remaining' => 0,
			);
		}

		$batch_size = max( 1, min( 50, (int) apply_filters( 'sheetsync_failed_ops_batch_size', 20 ) ) );
		$processed  = 0;
		$errors     = 0;

		while ( time() < $deadline ) {
			$ops = $this->repo->get_retryable( $connection_id, $batch_size );
			if ( empty( $ops ) ) {
				break;
			}

			foreach ( $ops as $op ) {
				if ( time() >= $deadline ) {
					break 2;
				}

				$op_id   = (int) $op->id;
				$payload = json_decode( (string) ( $op->payload_json ?? '' ), true );
				if ( ! is_array( $payload ) ) {
					$this->repo->record_retry_failure( $op_id, __( 'Invalid retry payload.', 'sheetsync-for-woocommerce' ) );
					++$errors;
					continue;
				}

				try {
					$job_id = (int) ( $op->job_id ?? 0 );
					$ok = match ( (string) ( $op->op_type ?? '' ) ) {
						'push_update', 'push_append' => $this->retry_push_op( $conn, $connection_id, $payload, $deadline ),
						'pull_read'                  => $this->retry_pull_read_op( $conn, $connection_id, $payload, $deadline, $job_id ),
						'order_pull_read'            => $this->retry_order_pull_read_op( $conn, $payload, $deadline, $job_id ),
						'order_push'                 => $this->retry_order_push_op( $conn, $payload, $deadline, $job_id ),
						'clear_row'                  => $this->retry_clear_row_op( $conn, $connection_id, $payload ),
						default                      => false,
					};

					if ( $ok ) {
						$this->repo->mark_done( $op_id );
						++$processed;
					} else {
						$this->repo->record_retry_failure( $op_id, __( 'Retry returned no result.', 'sheetsync-for-woocommerce' ) );
						++$errors;
					}
				} catch ( SheetSync_Rate_Limit_Exception $e ) {
					$this->repo->record_retry_failure( $op_id, $e->getMessage() );
					++$errors;
					break 2;
				} catch ( Throwable $e ) {
					$this->repo->record_retry_failure( $op_id, $e->getMessage() );
					++$errors;
				}
			}
		}

		return array(
			'processed' => $processed,
			'errors'    => $errors,
			'remaining' => $this->repo->count_pending( $connection_id ),
		);
	}

	/**
	 * @return array{processed: int, errors: int, remaining: int}
	 */
	public function drain_for_job( object $job, object $conn, int $deadline ): array {
		return $this->drain_for_connection( (int) $job->connection_id, $conn, $deadline, (int) $job->id );
	}

	/**
	 * Drain pending ops across all active connections (external cron).
	 *
	 * @return array{processed: int, errors: int, connections: int}
	 */
	public function drain_all_connections( int $deadline ): array {
		global $wpdb;

		$table = SheetSync_Schema::table( 'failed_ops' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$connection_ids = $wpdb->get_col(
			"SELECT DISTINCT connection_id FROM {$table} WHERE status = 'pending' LIMIT 20"
		);

		$processed    = 0;
		$errors       = 0;
		$connections  = 0;

		foreach ( (array) $connection_ids as $connection_id ) {
			if ( time() >= $deadline ) {
				break;
			}
			$conn = SheetSync_Sync_Engine::get_connection( (int) $connection_id );
			if ( ! $conn || 'active' !== ( $conn->status ?? '' ) ) {
				continue;
			}
			$result = $this->drain_for_connection( (int) $connection_id, $conn, $deadline );
			$processed += (int) ( $result['processed'] ?? 0 );
			$errors    += (int) ( $result['errors'] ?? 0 );
			++$connections;
		}

		return array(
			'processed'   => $processed,
			'errors'      => $errors,
			'connections' => $connections,
		);
	}

	/**
	 * @param array<string, mixed> $payload
	 */
	private function retry_push_op( object $conn, int $connection_id, array $payload, int $deadline ): bool {
		if ( time() >= $deadline ) {
			return false;
		}

		$product_id = (int) ( $payload['product_id'] ?? 0 );
		$product    = $product_id > 0 ? wc_get_product( $product_id ) : null;
		if ( ! $product ) {
			throw new RuntimeException(
				sprintf(
					/* translators: %d: WooCommerce product ID */
					__( 'Product #%d no longer exists.', 'sheetsync-for-woocommerce' ),
					$product_id
				)
			);
		}

		$item = array_merge(
			$payload,
			array( 'product' => $product )
		);

		if ( ! class_exists( 'SheetSync_Push_To_Sheet_Service', false ) ) {
			return false;
		}

		$result = ( new SheetSync_Push_To_Sheet_Service() )->flush_serialized_push_items(
			$conn,
			$connection_id,
			array( $item ),
			$deadline
		);

		return ( (int) ( $result['processed'] ?? 0 ) ) > 0 && empty( $result['failed_ids'] );
	}

	/**
	 * Blank a single sheet row (product deleted/trashed in WooCommerce). Mirrors the
	 * trailing-range clear in SheetSync_Bulk_Processor::finalize_catalog_export(), but
	 * targets one arbitrary row instead of a trailing block.
	 *
	 * @param array<string, mixed> $payload
	 */
	private function retry_clear_row_op( object $conn, int $connection_id, array $payload ): bool {
		$sheet_row = (int) ( $payload['sheet_row'] ?? 0 );
		if ( $sheet_row < 1 || empty( $conn->spreadsheet_id ) || empty( $conn->sheet_name )
			|| ! class_exists( 'SheetSync_Field_Mapper', false ) || ! class_exists( 'SheetSync_Sheets_Client', false ) ) {
			return false;
		}

		$maps = SheetSync_Field_Mapper::get_maps_for_sync( $connection_id, $conn );
		if ( empty( $maps ) ) {
			return false;
		}

		$end_col = SheetSync_Field_Mapper::max_column_letter( $maps );
		$range   = SheetSync_Sheets_Client::tab_range(
			$conn->sheet_name,
			'A' . $sheet_row . ':' . $end_col . $sheet_row
		);

		( new SheetSync_Sheets_Client() )->clear_range( $conn->spreadsheet_id, $range );

		return true;
	}

	/**
	 * @param array<string, mixed> $payload
	 */
	private function retry_pull_read_op( object $conn, int $connection_id, array $payload, int $deadline, int $job_id = 0 ): bool {
		if ( time() >= $deadline || ! class_exists( 'SheetSync_Pull_From_Sheet_Service', false ) ) {
			return false;
		}

		$start_row = (int) ( $payload['start_row'] ?? 0 );
		$end_row   = (int) ( $payload['end_row'] ?? 0 );
		$offset    = (int) ( $payload['offset'] ?? 0 );
		if ( $start_row < 1 || $end_row < $start_row ) {
			return false;
		}

		$batch_size = ( $end_row - $start_row ) + 1;
		$job        = (object) array(
			'id'              => $job_id,
			'connection_id'   => $connection_id,
			'cursor_offset'   => $offset,
			'mode'            => 'incremental',
		);

		try {
			$result = ( new SheetSync_Pull_From_Sheet_Service() )->process_batch( $job, $conn, $batch_size, $deadline );
		} catch ( SheetSync_Rate_Limit_Exception $e ) {
			throw $e;
		} catch ( Throwable $e ) {
			return false;
		}

		if ( ! empty( $result['timed_out'] ) ) {
			return false;
		}

		$processed = (int) ( $result['processed'] ?? 0 );
		$skipped   = (int) ( $result['skipped'] ?? 0 );
		$errors    = (int) ( $result['errors'] ?? 0 );
		if ( $errors > 0 && 0 === $processed && 0 === $skipped ) {
			return false;
		}

		if ( $job_id > 0 && class_exists( 'SheetSync_Job_Repository', false ) ) {
			$advance = (int) ( $result['advance'] ?? 0 );
			if ( $advance > 0 ) {
				( new SheetSync_Job_Repository() )->advance_cursor_offset( $job_id, $offset + $advance );
			}
		}

		return true;
	}

	/**
	 * @param array<string, mixed> $payload
	 */
	private function retry_order_pull_read_op( object $conn, array $payload, int $deadline, int $job_id = 0 ): bool {
		if ( time() >= $deadline || ! class_exists( 'SheetSync_Order_Sync', false ) ) {
			return false;
		}

		$start_row = (int) ( $payload['start_row'] ?? 0 );
		$end_row   = (int) ( $payload['end_row'] ?? 0 );
		$offset    = (int) ( $payload['offset'] ?? 0 );
		if ( $start_row < 1 || $end_row < $start_row ) {
			return false;
		}

		$batch_size = ( $end_row - $start_row ) + 1;

		try {
			$result = ( new SheetSync_Order_Sync() )->retry_failed_pull_rows( $conn, $offset, $batch_size, $deadline, $job_id );
		} catch ( SheetSync_Rate_Limit_Exception $e ) {
			throw $e;
		}

		if ( ! empty( $result['timed_out'] ) ) {
			return false;
		}

		$processed = (int) ( $result['processed'] ?? 0 );
		$skipped   = (int) ( $result['skipped'] ?? 0 );
		$errors    = (int) ( $result['errors'] ?? 0 );
		if ( $errors > 0 && 0 === $processed && 0 === $skipped && empty( $result['advance'] ) ) {
			return false;
		}

		if ( $job_id > 0 && class_exists( 'SheetSync_Job_Repository', false ) ) {
			$advance = (int) ( $result['advance'] ?? 0 );
			if ( $advance > 0 ) {
				( new SheetSync_Job_Repository() )->advance_cursor_offset( $job_id, $offset + $advance );
			}
		}

		return true;
	}

	/**
	 * @param array<string, mixed> $payload
	 */
	private function retry_order_push_op( object $conn, array $payload, int $deadline, int $job_id = 0 ): bool {
		if ( time() >= $deadline || ! class_exists( 'SheetSync_Order_Sync', false ) ) {
			return false;
		}

		$sheet_row = (int) ( $payload['sheet_row'] ?? 0 );
		$rows      = (array) ( $payload['rows'] ?? array() );
		if ( $sheet_row < 1 || empty( $rows ) ) {
			return false;
		}

		$order_sync = new SheetSync_Order_Sync();
		$ok         = $order_sync->retry_failed_push_rows( $conn, $sheet_row, $rows );
		if ( $ok && $job_id > 0 ) {
			$order_sync->advance_order_push_job_after_retry( $job_id, $sheet_row, $rows );
		}

		return $ok;
	}

	/**
	 * Remove old completed/failed retry rows so the table does not grow without bound.
	 */
	public function purge_stale_records(): array {
		if ( ! function_exists( 'sheetsync_failed_ops_enabled' ) || ! sheetsync_failed_ops_enabled() ) {
			return array(
				'done'   => 0,
				'failed' => 0,
			);
		}

		$done_days   = max( 1, (int) apply_filters( 'sheetsync_failed_ops_done_retention_days', 30 ) );
		$failed_days = max( 7, (int) apply_filters( 'sheetsync_failed_ops_failed_retention_days', 90 ) );

		return array(
			'done'   => $this->repo->purge_older_than( 'done', $done_days ),
			'failed' => $this->repo->purge_older_than( 'failed', $failed_days ),
		);
	}
}

endif;
