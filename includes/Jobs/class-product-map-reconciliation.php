<?php
/**
 * Periodic orphan product_map reconciliation (self-healing after manual WC deletes).
 *
 * @package SheetSync_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'SheetSync_Product_Map_Reconciliation' ) ) :

class SheetSync_Product_Map_Reconciliation {

	public const HOOK = 'sheetsync_reconcile_product_maps';

	private const DEFAULT_INTERVAL = 21600; // 6 hours.

	public function __construct() {
		add_action( self::HOOK, array( $this, 'run' ) );
		add_action( 'init', array( $this, 'ensure_scheduled' ), 35 );
	}

	public function ensure_scheduled(): void {
		if ( ! class_exists( 'WooCommerce', false )
			|| ! class_exists( 'SheetSync_Product_Map_Repository', false )
			|| ! function_exists( 'as_next_scheduled_action' ) ) {
			return;
		}

		if ( ! apply_filters( 'sheetsync_product_map_reconciliation_enabled', true ) ) {
			if ( function_exists( 'as_unschedule_all_actions' ) ) {
				as_unschedule_all_actions( self::HOOK, array(), 'sheetsync' );
			}
			return;
		}

		if ( as_next_scheduled_action( self::HOOK, array(), 'sheetsync' ) ) {
			return;
		}

		if ( function_exists( 'as_schedule_recurring_action' ) ) {
			as_schedule_recurring_action(
				time() + 120,
				$this->get_interval(),
				self::HOOK,
				array(),
				'sheetsync'
			);
		}
	}

	public function run(): void {
		if ( ! apply_filters( 'sheetsync_product_map_reconciliation_enabled', true ) ) {
			return;
		}

		if ( function_exists( 'sheetsync_reconcile_orphaned_product_maps' ) ) {
			$result = sheetsync_reconcile_orphaned_product_maps();
			if ( (int) ( $result['remaining'] ?? 0 ) > 0 ) {
				$this->schedule_follow_up();
			}
		}
	}

	private function get_interval(): int {
		return max(
			300,
			(int) apply_filters( 'sheetsync_product_map_reconciliation_interval', self::DEFAULT_INTERVAL )
		);
	}

	/**
	 * FIX M-3: this used to guard with `as_next_scheduled_action( self::HOOK, ... )`, but
	 * that check always matched the currently-executing invocation of run() itself — Action
	 * Scheduler marks an action's row as in-progress *before* firing its callback, and
	 * run() is what calls this method. The guard could therefore never see a genuine
	 * "nothing follow-up scheduled yet" state, so the fast 120s retry never actually fired
	 * and reconciliation silently fell back to the full interval every time. A transient
	 * marker isn't fooled by our own in-flight action.
	 */
	private function schedule_follow_up(): void {
		if ( ! function_exists( 'as_schedule_single_action' ) ) {
			return;
		}
		$delay = max( 30, (int) apply_filters( 'sheetsync_product_map_reconciliation_follow_up_delay', 120 ) );

		$marker = 'sheetsync_reconcile_followup_scheduled';
		if ( get_transient( $marker ) ) {
			return;
		}
		set_transient( $marker, 1, $delay );

		as_schedule_single_action(
			time() + $delay,
			self::HOOK,
			array(),
			'sheetsync'
		);
	}
}

endif;
