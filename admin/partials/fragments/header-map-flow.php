<?php
/**
 * Header auto-map one-flow — Field Mapping tab.
 *
 * Expects: $sheetsync_conn_id, $sheetsync_is_orders_conn, $sheetsync_is_pro (optional).
 */
defined( 'ABSPATH' ) || exit;

$sheetsync_is_orders_conn = ! empty( $sheetsync_is_orders_conn );
if ( $sheetsync_is_orders_conn ) {
	return;
}

$sheetsync_sync_tab_url = admin_url(
	'admin.php?page=sheetsync&sheetsync_action=edit&connection_id=' . (int) $sheetsync_conn_id . '#tab-sync'
);
?>
<div class="ss-header-map-flow sheetsync-card ss-import-header-box"
	id="ss-header-map-flow"
	data-connection-id="<?php echo esc_attr( (string) (int) $sheetsync_conn_id ); ?>"
	data-nonce="<?php echo esc_attr( wp_create_nonce( 'sheetsync_nonce' ) ); ?>"
	data-sync-tab-url="<?php echo esc_url( $sheetsync_sync_tab_url ); ?>">

	<h3 class="ss-header-map-flow-title">
		<span class="dashicons dashicons-randomize" aria-hidden="true"></span>
		<?php esc_html_e( 'Auto-map from sheet headers', 'sheetsync-for-woocommerce' ); ?>
	</h3>
	<p class="description">
		<?php esc_html_e( 'One flow: read your sheet’s header row, review matches, then save — no page reload.', 'sheetsync-for-woocommerce' ); ?>
	</p>

	<ol class="ss-header-map-steps" aria-label="<?php esc_attr_e( 'Auto-map steps', 'sheetsync-for-woocommerce' ); ?>">
		<li class="ss-header-map-step" data-step="read">
			<span class="ss-header-map-step-num">1</span>
			<?php esc_html_e( 'Read headers', 'sheetsync-for-woocommerce' ); ?>
		</li>
		<li class="ss-header-map-step" data-step="review">
			<span class="ss-header-map-step-num">2</span>
			<?php esc_html_e( 'Review matches', 'sheetsync-for-woocommerce' ); ?>
		</li>
		<li class="ss-header-map-step" data-step="save">
			<span class="ss-header-map-step-num">3</span>
			<?php esc_html_e( 'Save mapping', 'sheetsync-for-woocommerce' ); ?>
		</li>
	</ol>

	<div class="ss-header-map-actions">
		<button type="button" class="button button-primary ss-import-headers-btn ss-header-map-start-btn">
			<span class="dashicons dashicons-visibility"></span>
			<?php esc_html_e( 'Read & preview matches', 'sheetsync-for-woocommerce' ); ?>
		</button>
		<span class="ss-import-result ss-header-map-status" aria-live="polite"></span>
	</div>

	<div id="ss-header-map-review" class="ss-header-map-review" hidden>
		<p class="ss-header-map-review-intro description"></p>
		<div class="ss-header-map-table-wrap">
			<table class="widefat striped ss-header-map-table">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Column', 'sheetsync-for-woocommerce' ); ?></th>
						<th><?php esc_html_e( 'Sheet header', 'sheetsync-for-woocommerce' ); ?></th>
						<th><?php esc_html_e( 'Maps to', 'sheetsync-for-woocommerce' ); ?></th>
					</tr>
				</thead>
				<tbody id="ss-header-map-tbody"></tbody>
			</table>
		</div>
		<p id="ss-header-map-unmatched" class="description ss-header-map-unmatched" hidden></p>
		<p id="ss-header-map-identity-warn" class="ss-header-map-warn" hidden></p>
		<div class="ss-header-map-apply-row">
			<button type="button" class="button button-primary ss-header-map-apply-btn" disabled>
				<?php esc_html_e( 'Apply & save mapping', 'sheetsync-for-woocommerce' ); ?>
			</button>
			<a href="<?php echo esc_url( $sheetsync_sync_tab_url ); ?>" class="button ss-header-map-sync-cta" id="ss-header-map-sync-cta" hidden>
				<?php esc_html_e( 'Go to Sync tab →', 'sheetsync-for-woocommerce' ); ?>
			</a>
		</div>
	</div>

	<details class="ss-header-map-advanced">
		<summary><?php esc_html_e( 'Preset layouts (manual)', 'sheetsync-for-woocommerce' ); ?></summary>
		<p class="description"><?php esc_html_e( 'Use these if you prefer a fixed column layout without reading the sheet.', 'sheetsync-for-woocommerce' ); ?></p>
		<p class="ss-header-map-preset-actions">
			<button type="button" class="button ss-apply-recommended-map-btn" data-map-preset="full">
				<?php esc_html_e( 'Recommended (A–W + Color/Size)', 'sheetsync-for-woocommerce' ); ?>
			</button>
			<button type="button" class="button ss-apply-recommended-map-btn" data-map-preset="minimal">
				<?php esc_html_e( 'Minimal (6 columns)', 'sheetsync-for-woocommerce' ); ?>
			</button>
		</p>
	</details>
</div>
