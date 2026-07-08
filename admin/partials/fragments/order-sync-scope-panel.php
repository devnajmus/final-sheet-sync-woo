<?php
/**
 * Explicit order sync scope — Sheet → WC is status-only (column C).
 *
 * Optional: $sheetsync_sync_direction (string) to highlight the active row.
 *
 * @package SheetSync_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

$sheetsync_scope_rows = function_exists( 'sheetsync_order_sync_scope_rows' )
	? sheetsync_order_sync_scope_rows()
	: array();
$sheetsync_active_direction = isset( $sheetsync_sync_direction )
	? (string) $sheetsync_sync_direction
	: '';
$sheetsync_direction_keys = array(
	'sheets_to_wc' => __( 'Google Sheets → WooCommerce', 'sheetsync-for-woocommerce' ),
	'wc_to_sheets' => __( 'WooCommerce → Google Sheets', 'sheetsync-for-woocommerce' ),
	'two_way'      => __( 'Two-Way Sync', 'sheetsync-for-woocommerce' ),
);
$sheetsync_active_label = $sheetsync_direction_keys[ $sheetsync_active_direction ] ?? '';
?>
<div class="ss-order-sync-scope-panel" id="ss-order-sync-scope-panel">
	<div class="ss-order-sync-scope-head">
		<span class="dashicons dashicons-info-outline" aria-hidden="true"></span>
		<div>
			<strong><?php esc_html_e( 'What syncs for orders', 'sheetsync-for-woocommerce' ); ?></strong>
			<?php echo function_exists( 'sheetsync_glossary_tip' ) ? wp_kses_post( sheetsync_glossary_tip( 'order_sync_scope' ) ) : ''; ?>
			<p class="description ss-order-sync-scope-lead">
				<?php
				echo esc_html(
					function_exists( 'sheetsync_order_sheet_pull_scope_summary' )
						? sheetsync_order_sheet_pull_scope_summary()
						: __( 'Sheet → WooCommerce updates order status only (column C).', 'sheetsync-for-woocommerce' )
				);
				?>
			</p>
		</div>
	</div>

	<table class="widefat striped ss-order-sync-scope-table">
		<thead>
			<tr>
				<th scope="col"><?php esc_html_e( 'Sync direction', 'sheetsync-for-woocommerce' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Sheet → WooCommerce', 'sheetsync-for-woocommerce' ); ?></th>
				<th scope="col"><?php esc_html_e( 'WooCommerce → Sheet', 'sheetsync-for-woocommerce' ); ?></th>
			</tr>
		</thead>
		<tbody>
			<?php foreach ( $sheetsync_scope_rows as $sheetsync_scope_row ) :
				$sheetsync_row_label = (string) ( $sheetsync_scope_row['direction'] ?? '' );
				$sheetsync_is_active = $sheetsync_active_label !== '' && $sheetsync_row_label === $sheetsync_active_label;
				?>
				<tr<?php echo $sheetsync_is_active ? ' class="ss-order-sync-scope-active"' : ''; ?>>
					<th scope="row">
						<?php echo esc_html( $sheetsync_row_label ); ?>
						<?php if ( $sheetsync_is_active ) : ?>
							<span class="ss-order-sync-scope-current"><?php esc_html_e( 'Current', 'sheetsync-for-woocommerce' ); ?></span>
						<?php endif; ?>
					</th>
					<td><?php echo esc_html( (string) ( $sheetsync_scope_row['sheet_to_wc'] ?? '' ) ); ?></td>
					<td><?php echo esc_html( (string) ( $sheetsync_scope_row['wc_to_sheet'] ?? '' ) ); ?></td>
				</tr>
			<?php endforeach; ?>
		</tbody>
	</table>

	<ul class="ss-order-sync-scope-notes">
		<li><?php esc_html_e( 'Column C has a dropdown of valid WooCommerce statuses — use it to mark processing, completed, etc.', 'sheetsync-for-woocommerce' ); ?></li>
		<li><?php esc_html_e( 'Editing customer name, email, total, or line items in the sheet does not update the order in WooCommerce.', 'sheetsync-for-woocommerce' ); ?></li>
		<li><?php esc_html_e( 'Order field mapping on the Field Mapping tab does not control order sync — columns A–L are fixed for orders.', 'sheetsync-for-woocommerce' ); ?></li>
	</ul>
</div>
