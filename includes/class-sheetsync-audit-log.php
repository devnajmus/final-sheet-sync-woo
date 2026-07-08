<?php
/**
 * Admin security audit trail (compliance).
 *
 * @package SheetSync_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'SheetSync_Audit_Log' ) ) :

class SheetSync_Audit_Log {

	/**
	 * @param array<string, mixed> $details
	 */
	public static function log( string $action, array $details = array(), ?int $object_id = null, string $object_type = '' ): void {
		global $wpdb;

		$action = sanitize_key( $action );
		if ( $action === '' ) {
			return;
		}

		$table = $wpdb->prefix . 'sheetsync_audit_log';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) !== $table ) {
			return;
		}

		$user_id = get_current_user_id();
		$ip      = self::client_ip();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->insert(
			$table,
			array(
				'user_id'      => $user_id > 0 ? $user_id : null,
				'action'       => $action,
				'object_type'  => $object_type !== '' ? sanitize_key( $object_type ) : null,
				'object_id'    => $object_id > 0 ? $object_id : null,
				'ip_address'   => $ip,
				'details_json' => wp_json_encode( self::sanitize_details( $details ) ),
				'created_at'   => current_time( 'mysql', true ),
			),
			array( '%d', '%s', '%s', '%d', '%s', '%s', '%s' )
		);
	}

	/**
	 * @param array<string, mixed> $details
	 * @return array<string, mixed>
	 */
	private static function sanitize_details( array $details ): array {
		$out = array();
		foreach ( $details as $key => $value ) {
			$key = sanitize_key( (string) $key );
			if ( $key === '' ) {
				continue;
			}
			if ( is_scalar( $value ) || null === $value ) {
				$out[ $key ] = is_string( $value ) ? sanitize_text_field( $value ) : $value;
			}
		}
		return $out;
	}

	private static function client_ip(): string {
		return sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ?? '' ) );
	}
}

endif;
