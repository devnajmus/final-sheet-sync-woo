<?php
/**
 * Sticky sync actions on mobile when the Sync tab is open.
 *
 * Expects: $sheetsync_conn_id, $connection (with spreadsheet_id).
 *
 * @package SheetSync_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

$sheetsync_sheet_id = function_exists( 'sheetsync_parse_spreadsheet_id' )
	? sheetsync_parse_spreadsheet_id( (string) ( $connection->spreadsheet_id ?? '' ) )
	: (string) ( $connection->spreadsheet_id ?? '' );
$sheetsync_sheet_url = $sheetsync_sheet_id !== ''
	? 'https://docs.google.com/spreadsheets/d/' . rawurlencode( $sheetsync_sheet_id ) . '/edit'
	: '';
?>
<div class="ss-mobile-sync-bar" id="ss-mobile-sync-bar" hidden aria-hidden="true">
	<button type="button" class="button button-primary ss-mobile-sync-run" id="ss-mobile-sync-run">
		<span class="dashicons dashicons-update" aria-hidden="true"></span>
		<?php esc_html_e( 'Sync now', 'sheetsync-for-woocommerce' ); ?>
	</button>
	<?php if ( $sheetsync_sheet_url ) : ?>
	<a href="<?php echo esc_url( $sheetsync_sheet_url ); ?>" class="button ss-mobile-sync-sheet" target="_blank" rel="noopener">
		<span class="dashicons dashicons-media-spreadsheet" aria-hidden="true"></span>
		<?php esc_html_e( 'Open sheet', 'sheetsync-for-woocommerce' ); ?>
	</a>
	<?php endif; ?>
</div>
