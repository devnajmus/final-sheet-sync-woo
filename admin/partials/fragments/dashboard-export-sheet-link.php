<?php
/**
 * Store Reports export — connection picker + recent exports slot.
 *
 * Expects: $sheetsync_dash_export_prefix (sd|inv|boe), $sheetsync_dash_export_type (sales|inventory|orders).
 */
defined( 'ABSPATH' ) || exit;

$sheetsync_dash_export_prefix = sanitize_key( (string) ( $sheetsync_dash_export_prefix ?? 'sd' ) );
$sheetsync_dash_export_type   = sanitize_key( (string) ( $sheetsync_dash_export_type ?? 'sales' ) );
$sheetsync_dash_connections   = function_exists( 'sheetsync_get_connections_for_dashboard_export' )
	? sheetsync_get_connections_for_dashboard_export()
	: array();

$select_id = 'ss_' . $sheetsync_dash_export_prefix . '_connection_select';
$link_id   = 'ss_' . $sheetsync_dash_export_prefix . '_connection_link';
$recent_id = 'ss_' . $sheetsync_dash_export_prefix . '_recent_exports';
?>
<div class="ss-dash-export-conn-wrap">
	<div class="ss-wa-field ss-dash-export-conn-field">
		<label for="<?php echo esc_attr( $select_id ); ?>">
			<?php esc_html_e( 'Use connection', 'sheetsync-for-woocommerce' ); ?>
		</label>
		<select
			id="<?php echo esc_attr( $select_id ); ?>"
			class="ss-dash-connection-select regular-text"
			data-prefix="<?php echo esc_attr( $sheetsync_dash_export_prefix ); ?>"
			data-export-type="<?php echo esc_attr( $sheetsync_dash_export_type ); ?>"
		>
			<option value=""><?php esc_html_e( '— Enter spreadsheet manually —', 'sheetsync-for-woocommerce' ); ?></option>
			<?php foreach ( $sheetsync_dash_connections as $sheetsync_dash_conn ) : ?>
				<option
					value="<?php echo esc_attr( (string) $sheetsync_dash_conn['id'] ); ?>"
					data-spreadsheet-id="<?php echo esc_attr( $sheetsync_dash_conn['spreadsheet_id'] ); ?>"
					data-sheet-name="<?php echo esc_attr( $sheetsync_dash_conn['sheet_name'] ); ?>"
				>
					<?php echo esc_html( $sheetsync_dash_conn['label'] ); ?>
				</option>
			<?php endforeach; ?>
		</select>
		<p class="description ss-dash-export-conn-help">
			<?php esc_html_e( 'Pick a SheetSync connection to fill the spreadsheet ID and tab, or enter them manually below.', 'sheetsync-for-woocommerce' ); ?>
			<?php if ( empty( $sheetsync_dash_connections ) ) : ?>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=sheetsync&sheetsync_action=new' ) ); ?>">
					<?php esc_html_e( 'Create a connection', 'sheetsync-for-woocommerce' ); ?>
				</a>
			<?php endif; ?>
		</p>
	</div>
	<div class="ss-dash-export-conn-link" id="<?php echo esc_attr( $link_id ); ?>" hidden>
		<span class="ss-dash-conn-badge" aria-live="polite"></span>
	</div>
</div>
<div
	class="ss-dash-recent-exports"
	id="<?php echo esc_attr( $recent_id ); ?>"
	data-export-type="<?php echo esc_attr( $sheetsync_dash_export_type ); ?>"
	hidden
>
	<div class="ss-dash-recent-exports-head">
		<h4><?php esc_html_e( 'Recent exports', 'sheetsync-for-woocommerce' ); ?></h4>
		<button type="button" class="button-link ss-dash-recent-exports-all">
			<?php esc_html_e( 'View all history', 'sheetsync-for-woocommerce' ); ?>
		</button>
	</div>
	<ul class="ss-dash-recent-exports-list" aria-live="polite"></ul>
</div>
