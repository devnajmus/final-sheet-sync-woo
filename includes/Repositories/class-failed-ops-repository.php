<?php
/**
 * Persisted failed Google Sheets API operations for retry.
 *
 * @package SheetSync_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'SheetSync_Failed_Ops_Repository' ) ) :

class SheetSync_Failed_Ops_Repository {

	private function table(): string {
		return SheetSync_Schema::table( 'failed_ops' );
	}

	/**
	 * Insert or refresh a pending retry row (deduped per connection + dedupe_key).
	 *
	 * @param array<string, mixed> $row
	 */
	public function upsert( array $row ): int {
		global $wpdb;

		$connection_id = (int) ( $row['connection_id'] ?? 0 );
		$dedupe_key    = (string) ( $row['dedupe_key'] ?? '' );
		if ( $connection_id < 1 || $dedupe_key === '' ) {
			return 0;
		}

		$table = $this->table();
		$now   = current_time( 'mysql', true );
		$data  = array(
			'connection_id' => $connection_id,
			'job_id'        => isset( $row['job_id'] ) ? (int) $row['job_id'] : null,
			'op_type'       => sanitize_key( (string) ( $row['op_type'] ?? 'unknown' ) ),
			'dedupe_key'    => $dedupe_key,
			'payload_json'  => wp_json_encode( $row['payload'] ?? array() ),
			'last_error'    => isset( $row['last_error'] ) ? (string) $row['last_error'] : null,
			'max_attempts'  => max( 1, min( 20, (int) ( $row['max_attempts'] ?? 8 ) ) ),
			'status'        => 'pending',
			'next_retry_at' => $now,
			'updated_at'    => $now,
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$existing_id = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT id FROM {$table} WHERE connection_id = %d AND dedupe_key = %s LIMIT 1",
				$connection_id,
				$dedupe_key
			)
		);

		if ( $existing_id > 0 ) {
			unset( $data['attempts'] );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->update(
				$table,
				$data,
				array( 'id' => $existing_id ),
				array( '%d', '%d', '%s', '%s', '%s', '%s', '%d', '%s', '%s', '%s' ),
				array( '%d' )
			);
			return $existing_id;
		}

		$data['created_at'] = $now;
		$data['attempts']   = 0;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->insert(
			$table,
			$data,
			array( '%d', '%d', '%s', '%s', '%s', '%s', '%d', '%s', '%s', '%s', '%s', '%d' )
		);

		return (int) $wpdb->insert_id;
	}

	/**
	 * @return array<int, object>
	 */
	public function get_retryable( int $connection_id, int $limit = 20 ): array {
		global $wpdb;

		$limit = max( 1, min( 100, $limit ) );
		$table = $this->table();
		$now   = current_time( 'mysql', true );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$table}
				WHERE connection_id = %d
				AND status = 'pending'
				AND ( next_retry_at IS NULL OR next_retry_at <= %s )
				ORDER BY id ASC
				LIMIT %d",
				$connection_id,
				$now,
				$limit
			)
		);

		return is_array( $rows ) ? $rows : array();
	}

	public function mark_done( int $id ): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->update(
			$this->table(),
			array(
				'status'     => 'done',
				'updated_at' => current_time( 'mysql', true ),
			),
			array( 'id' => $id ),
			array( '%s', '%s' ),
			array( '%d' )
		);
	}

	/**
	 * Mark pending failed ops done when inline/job pull succeeds for the same window.
	 */
	public function mark_done_by_dedupe_key( int $connection_id, string $dedupe_key ): int {
		global $wpdb;

		if ( $connection_id < 1 || $dedupe_key === '' ) {
			return 0;
		}

		$table = $this->table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT id FROM {$table} WHERE connection_id = %d AND dedupe_key = %s AND status = 'pending'",
				$connection_id,
				$dedupe_key
			)
		);

		$marked = 0;
		foreach ( (array) $ids as $id ) {
			$this->mark_done( (int) $id );
			++$marked;
		}

		return $marked;
	}

	public function record_retry_failure( int $id, string $error ): void {
		global $wpdb;

		$table = $this->table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT connection_id, op_type, dedupe_key, attempts, max_attempts FROM {$table} WHERE id = %d", $id ) );
		if ( ! $row ) {
			return;
		}

		$attempts     = (int) $row->attempts + 1;
		$max_attempts = (int) $row->max_attempts;
		$delay        = min( 3600, max( 30, 30 * ( 2 ** min( 6, $attempts - 1 ) ) ) );
		$next         = gmdate( 'Y-m-d H:i:s', time() + $delay );
		$status       = $attempts >= $max_attempts ? 'failed' : 'pending';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->update(
			$table,
			array(
				'attempts'      => $attempts,
				'last_error'    => $error,
				'status'        => $status,
				'next_retry_at' => 'failed' === $status ? null : $next,
				'updated_at'    => current_time( 'mysql', true ),
			),
			array( 'id' => $id ),
			array( '%d', '%s', '%s', '%s', '%s' ),
			array( '%d' )
		);

		// FIX Major (silent data loss): dead-lettering used to happen with zero
		// admin-visible signal — the incremental-push watermark has already moved past
		// the affected product, so once its retry op is marked 'failed' nothing will
		// ever push that change again unless the product is edited. At minimum leave a
		// durable error log entry so the Logs page shows exactly which op was given up.
		if ( 'failed' === $status && class_exists( 'SheetSync_Logger', false ) ) {
			SheetSync_Logger::log(
				(int) $row->connection_id,
				'retry',
				'error',
				0,
				0,
				sprintf(
					/* translators: 1: operation type, 2: dedupe key identifying the row/product, 3: attempt count, 4: last error message */
					__( 'Retry queue gave up on %1$s op (%2$s) after %3$d attempts: %4$s. The affected row will not be retried automatically — run a manual sync for this product/connection.', 'sheetsync-for-woocommerce' ),
					(string) $row->op_type,
					(string) $row->dedupe_key,
					$attempts,
					$error
				),
				1
			);
		}
	}

	public function count_pending( int $connection_id = 0 ): int {
		global $wpdb;

		$table = $this->table();
		if ( $connection_id > 0 ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			return (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COUNT(*) FROM {$table} WHERE connection_id = %d AND status = 'pending'",
					$connection_id
				)
			);
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return (int) $wpdb->get_var(
			"SELECT COUNT(*) FROM {$table} WHERE status = 'pending'"
		);
	}

	public function count_failed( int $connection_id = 0 ): int {
		global $wpdb;

		$table = $this->table();
		if ( $connection_id > 0 ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			return (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COUNT(*) FROM {$table} WHERE connection_id = %d AND status = 'failed'",
					$connection_id
				)
			);
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return (int) $wpdb->get_var(
			"SELECT COUNT(*) FROM {$table} WHERE status = 'failed'"
		);
	}

	/**
	 * Delete rows in a terminal status older than $days.
	 */
	public function purge_older_than( string $status, int $days ): int {
		global $wpdb;

		$status = sanitize_key( $status );
		if ( ! in_array( $status, array( 'done', 'failed' ), true ) ) {
			return 0;
		}

		$days  = max( 1, $days );
		$table = $this->table();
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - ( $days * DAY_IN_SECONDS ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return (int) $wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$table} WHERE status = %s AND updated_at < %s LIMIT 1000",
				$status,
				$cutoff
			)
		);
	}
}

endif;
