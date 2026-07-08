<?php
/**
 * Google API rate limiter (token bucket per minute, scoped per connection).
 *
 * @package SheetSync_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'SheetSync_Rate_Limit_Exception' ) ) :
class SheetSync_Rate_Limit_Exception extends Exception {}
endif;

if ( ! class_exists( 'SheetSync_Rate_Limiter' ) ) :

class SheetSync_Rate_Limiter {

	private int $read_limit;
	private int $write_limit;
	private ?int $connection_id;

	public function __construct( ?int $read_limit = null, ?int $write_limit = null, ?int $connection_id = null ) {
		$this->read_limit     = $read_limit ?? (int) apply_filters( 'sheetsync_google_read_limit_per_minute', 45 );
		$this->write_limit    = $write_limit ?? (int) apply_filters( 'sheetsync_google_write_limit_per_minute', 35 );
		$this->connection_id  = $connection_id;
	}

	public function acquire_read( int $cost = 1 ): void {
		$this->acquire( 'read', $this->read_limit, $cost );
	}

	public function acquire_write( int $cost = 1 ): void {
		$this->acquire( 'write', $this->write_limit, $cost );
	}

	private function acquire( string $bucket, int $limit, int $cost ): void {
		$scope = null !== $this->connection_id ? (string) (int) $this->connection_id : 'global';
		$key   = 'google_' . $bucket . '_' . $scope;

		$count = $this->atomic_increment( $key, $cost, 60 );

		if ( $count > $limit ) {
			throw new SheetSync_Rate_Limit_Exception(
				__( 'Google Sheets API rate limit reached. Retrying shortly.', 'sheetsync-for-woocommerce' )
			);
		}

		// FIX Minor: every connection authenticates with exactly one shared Google
		// credential plugin-wide (a single service-account/OAuth identity — see
		// class-google-auth.php, which stores it under one global option unkeyed by
		// connection). Google enforces its real quota per that one credential, not per
		// SheetSync connection, so N connections each independently staying under their
		// own per-connection limit can still jointly exceed the one real shared quota.
		// Enforce a second, global ceiling in addition to the per-connection one above —
		// a no-op in the common single-active-connection case, since the two counts are
		// then identical.
		if ( null !== $this->connection_id ) {
			$global_limit = max( 1, (int) apply_filters( 'sheetsync_google_' . $bucket . '_limit_per_minute_global', $limit ) );
			$global_count = $this->atomic_increment( 'google_' . $bucket . '_global', $cost, 60 );
			if ( $global_count > $global_limit ) {
				throw new SheetSync_Rate_Limit_Exception(
					__( 'Google Sheets API rate limit reached. Retrying shortly.', 'sheetsync-for-woocommerce' )
				);
			}
		}
	}

	/**
	 * FIX Security/Minor: the previous implementation read a cache/transient count, added
	 * $cost in PHP, then wrote it back — a read-then-write race where two concurrent
	 * requests could both read the same starting count and lose one increment, letting
	 * combined usage slip past the intended per-minute limit under concurrency. Reuses the
	 * same atomic INSERT...ON DUPLICATE KEY UPDATE + LAST_INSERT_ID() pattern already used
	 * for the REST API's own rate limiting (SheetSync_REST_API::check_rate_limit_bucket()),
	 * against the same sheetsync_rate_limits table — no new table/migration needed.
	 */
	private function atomic_increment( string $key, int $cost, int $window_seconds ): int {
		global $wpdb;

		if ( ! class_exists( 'SheetSync_Schema', false ) ) {
			return 0; // Fail open rather than block sync if the schema helper is unavailable.
		}

		$table     = SheetSync_Schema::table( 'rate_limits' );
		$window_id = (int) floor( time() / $window_seconds );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
		$result = $wpdb->query( $wpdb->prepare(
			"INSERT INTO {$table} (rl_key, window_id, hit_count)
				VALUES (%s, %d, %d)
				ON DUPLICATE KEY UPDATE
					hit_count = IF( window_id = VALUES(window_id), LAST_INSERT_ID(hit_count + VALUES(hit_count)), LAST_INSERT_ID(VALUES(hit_count)) ),
					window_id = VALUES(window_id)",
			$key,
			$window_id,
			$cost
		) );

		if ( false === $result ) {
			// Fail open on a DB/table problem rather than blocking all sync traffic —
			// matches the REST API rate limiter's own fallback behavior.
			return 0;
		}

		return (int) $wpdb->get_var( 'SELECT LAST_INSERT_ID()' );
	}
}

endif;
