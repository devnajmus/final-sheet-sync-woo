<?php
defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'sheetsync_is_pro' ) || ! sheetsync_is_pro() ) :
	?>
<div class="sheetsync-wrap">
	<?php require __DIR__ . '/header.php'; ?>
	<div class="sheetsync-card">
		<h2><?php esc_html_e( 'Order Workflow Assistant', 'sheetsync-for-woocommerce' ); ?></h2>
		<p><?php esc_html_e( 'Order sync workflows are available on SheetSync Pro.', 'sheetsync-for-woocommerce' ); ?></p>
		<p><a href="<?php echo esc_url( function_exists( 'sheetsync_upgrade_url' ) ? sheetsync_upgrade_url() : '#' ); ?>" class="button button-primary"><?php esc_html_e( 'Upgrade to Pro', 'sheetsync-for-woocommerce' ); ?></a></p>
	</div>
</div>
	<?php
	return;
endif;

$sheetsync_ow = function_exists( 'sheetsync_get_order_workflow_summary' )
	? sheetsync_get_order_workflow_summary()
	: array();
$sheetsync_ow_connections = is_array( $sheetsync_ow['connections'] ?? null ) ? $sheetsync_ow['connections'] : array();
$sheetsync_ow_presets     = is_array( $sheetsync_ow['presets'] ?? null ) ? $sheetsync_ow['presets'] : array();
$sheetsync_ow_tab_map     = is_array( $sheetsync_ow['tab_map'] ?? null ) ? $sheetsync_ow['tab_map'] : array();
$sheetsync_default_sheet  = (string) ( $sheetsync_ow['default_spreadsheet'] ?? '' );
$sheetsync_poll_label     = (string) ( $sheetsync_ow['poll_label'] ?? '' );
?>
<div class="sheetsync-wrap ss-order-workflow-wrap">
	<?php require __DIR__ . '/header.php'; ?>

	<div class="sheetsync-card ss-order-workflow-intro">
		<h2 class="ss-card-title-flush">
			<span class="dashicons dashicons-cart" aria-hidden="true"></span>
			<?php esc_html_e( 'Order Workflow Assistant', 'sheetsync-for-woocommerce' ); ?>
		</h2>
		<p class="description">
			<?php esc_html_e( 'Set up order fulfillment from Google Sheets — one preset creates the right tabs, two-way sync, and automatic sheet polling. Sheet → WooCommerce applies order status from column C only.', 'sheetsync-for-woocommerce' ); ?>
		</p>
		<?php if ( $sheetsync_poll_label !== '' ) : ?>
		<p class="description ss-order-workflow-poll-note">
			<?php
			printf(
				/* translators: %s: poll interval e.g. every 1 minute */
				esc_html__( 'When automatic sync is on, SheetSync checks your sheet %s.', 'sheetsync-for-woocommerce' ),
				esc_html( $sheetsync_poll_label )
			);
			?>
		</p>
		<?php endif; ?>
	</div>

	<?php require __DIR__ . '/fragments/order-sync-scope-panel.php'; ?>

	<div class="sheetsync-card ss-order-workflow-presets-card">
		<h3><?php esc_html_e( 'Quick setup presets', 'sheetsync-for-woocommerce' ); ?></h3>
		<p class="description"><?php esc_html_e( 'Enter your Google Spreadsheet ID once, then apply a preset. Existing connections on the same spreadsheet are reused.', 'sheetsync-for-woocommerce' ); ?></p>

		<div class="ss-order-workflow-sheet-field">
			<label for="ss_ow_spreadsheet_id"><?php esc_html_e( 'Spreadsheet ID', 'sheetsync-for-woocommerce' ); ?></label>
			<input type="text" id="ss_ow_spreadsheet_id" class="regular-text" value="<?php echo esc_attr( $sheetsync_default_sheet ); ?>" placeholder="1BxiMVs0XRA5nFMdKvBdBZjgmUUqptlbs74OgVE2upms" />
			<p class="description"><?php esc_html_e( 'From the Google Sheets URL: /spreadsheets/d/[ID]/edit', 'sheetsync-for-woocommerce' ); ?></p>
		</div>

		<div class="ss-order-workflow-preset-grid">
			<?php foreach ( $sheetsync_ow_presets as $sheetsync_preset_id => $sheetsync_preset ) : ?>
			<div class="ss-order-workflow-preset-card">
				<?php if ( ! empty( $sheetsync_preset['badge'] ) ) : ?>
					<span class="ss-order-workflow-preset-badge"><?php echo esc_html( (string) $sheetsync_preset['badge'] ); ?></span>
				<?php endif; ?>
				<h4><?php echo esc_html( (string) ( $sheetsync_preset['label'] ?? $sheetsync_preset_id ) ); ?></h4>
				<p class="description"><?php echo esc_html( (string) ( $sheetsync_preset['description'] ?? '' ) ); ?></p>
				<button type="button" class="button button-primary ss-ow-apply-preset" data-preset="<?php echo esc_attr( $sheetsync_preset_id ); ?>">
					<?php esc_html_e( 'Create connections', 'sheetsync-for-woocommerce' ); ?>
				</button>
			</div>
			<?php endforeach; ?>
		</div>
		<div id="ss_ow_preset_result" class="ss-order-workflow-result" hidden></div>
	</div>

	<div class="sheetsync-card ss-order-workflow-map-card">
		<h3><?php esc_html_e( 'How rows move between tabs', 'sheetsync-for-woocommerce' ); ?></h3>
		<p class="description"><?php esc_html_e( 'Each order status gets its own sheet tab. Change status in column C — after sync, the row leaves this tab and appears on the destination tab.', 'sheetsync-for-woocommerce' ); ?></p>

		<div class="ss-order-workflow-timeline" aria-hidden="true">
			<div class="ss-ow-timeline-step">
				<span class="ss-ow-timeline-icon">1</span>
				<strong><?php esc_html_e( 'Edit status in sheet', 'sheetsync-for-woocommerce' ); ?></strong>
				<span><?php esc_html_e( 'Column C dropdown', 'sheetsync-for-woocommerce' ); ?></span>
			</div>
			<div class="ss-ow-timeline-arrow">→</div>
			<div class="ss-ow-timeline-step">
				<span class="ss-ow-timeline-icon">2</span>
				<strong><?php esc_html_e( 'SheetSync syncs', 'sheetsync-for-woocommerce' ); ?></strong>
				<span><?php echo esc_html( $sheetsync_poll_label ?: __( 'Automatic or manual', 'sheetsync-for-woocommerce' ) ); ?></span>
			</div>
			<div class="ss-ow-timeline-arrow">→</div>
			<div class="ss-ow-timeline-step">
				<span class="ss-ow-timeline-icon">3</span>
				<strong><?php esc_html_e( 'Row moves tab', 'sheetsync-for-woocommerce' ); ?></strong>
				<span><?php esc_html_e( 'WooCommerce + sheet updated', 'sheetsync-for-woocommerce' ); ?></span>
			</div>
		</div>

		<?php if ( ! empty( $sheetsync_ow_tab_map ) ) : ?>
		<ul class="ss-order-workflow-flow-list">
			<?php foreach ( $sheetsync_ow_tab_map as $sheetsync_flow ) : ?>
			<li>
				<span class="ss-ow-flow-from"><?php echo esc_html( sheetsync_order_connection_type_label( (string) ( $sheetsync_flow['from'] ?? '' ) ) ); ?></span>
				<span class="ss-ow-flow-arrow" aria-hidden="true">→</span>
				<span class="ss-ow-flow-to"><?php echo esc_html( sheetsync_order_connection_type_label( (string) ( $sheetsync_flow['to'] ?? '' ) ) ); ?></span>
				<span class="ss-ow-flow-label"><?php echo esc_html( (string) ( $sheetsync_flow['label'] ?? '' ) ); ?></span>
			</li>
			<?php endforeach; ?>
		</ul>
		<?php endif; ?>
	</div>

	<div class="sheetsync-card ss-order-workflow-connections-card">
		<h3>
			<?php esc_html_e( 'Your order connections', 'sheetsync-for-woocommerce' ); ?>
			<?php if ( ! empty( $sheetsync_ow_connections ) ) : ?>
				<span class="ss-status-badge"><?php echo esc_html( number_format_i18n( count( $sheetsync_ow_connections ) ) ); ?></span>
			<?php endif; ?>
		</h3>

		<?php if ( empty( $sheetsync_ow_connections ) ) : ?>
		<p class="description"><?php esc_html_e( 'No order connections yet. Use a preset above or add one manually from Connections.', 'sheetsync-for-woocommerce' ); ?></p>
		<p>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=sheetsync&sheetsync_action=new' ) ); ?>" class="button"><?php esc_html_e( 'Add connection manually', 'sheetsync-for-woocommerce' ); ?></a>
		</p>
		<?php else : ?>
		<table class="widefat striped ss-order-workflow-table">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Connection', 'sheetsync-for-woocommerce' ); ?></th>
					<th><?php esc_html_e( 'Tab', 'sheetsync-for-woocommerce' ); ?></th>
					<th><?php esc_html_e( 'Health', 'sheetsync-for-woocommerce' ); ?></th>
					<th><?php esc_html_e( 'Actions', 'sheetsync-for-woocommerce' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $sheetsync_ow_connections as $sheetsync_ow_conn ) : ?>
				<tr>
					<td>
						<strong><?php echo esc_html( $sheetsync_ow_conn['name'] ?: $sheetsync_ow_conn['type_label'] ); ?></strong><br>
						<span class="description"><?php echo esc_html( $sheetsync_ow_conn['type_label'] ); ?></span>
					</td>
					<td><?php echo esc_html( $sheetsync_ow_conn['sheet_name'] ?: '—' ); ?></td>
					<td class="ss-ow-health-cell">
						<?php
						$sheetsync_health = (array) ( $sheetsync_ow_conn['health'] ?? array() );
						if ( empty( $sheetsync_health ) ) {
							echo '<span class="ss-ow-health-ok">✓ ' . esc_html__( 'Ready', 'sheetsync-for-woocommerce' ) . '</span>';
						} else {
							foreach ( $sheetsync_health as $sheetsync_h ) {
								if ( 'missing_companion' === $sheetsync_h ) {
									echo '<span class="ss-ow-health-warn">⚠ ' . esc_html__( 'Add destination tab connection', 'sheetsync-for-woocommerce' ) . '</span> ';
								} elseif ( 'two_way_recommended' === $sheetsync_h ) {
									echo '<span class="ss-ow-health-warn">⚠ ' . esc_html__( 'Enable Two-Way sync', 'sheetsync-for-woocommerce' ) . '</span> ';
								} elseif ( 'auto_sync_off' === $sheetsync_h ) {
									echo '<span class="ss-ow-health-info">○ ' . esc_html__( 'Automatic sync off', 'sheetsync-for-woocommerce' ) . '</span> ';
								} elseif ( 'no_spreadsheet' === $sheetsync_h ) {
									echo '<span class="ss-ow-health-warn">⚠ ' . esc_html__( 'Spreadsheet ID missing', 'sheetsync-for-woocommerce' ) . '</span> ';
								}
							}
						}
						?>
					</td>
					<td class="ss-ow-actions-cell">
						<a href="<?php echo esc_url( (string) $sheetsync_ow_conn['sync_tab_url'] ); ?>" class="button button-small"><?php esc_html_e( 'Sync tab', 'sheetsync-for-woocommerce' ); ?></a>
						<?php if ( ! empty( $sheetsync_ow_conn['sheet_url'] ) ) : ?>
						<a href="<?php echo esc_url( (string) $sheetsync_ow_conn['sheet_url'] ); ?>" class="button button-primary button-small" target="_blank" rel="noopener"><?php esc_html_e( 'Open sheet', 'sheetsync-for-woocommerce' ); ?></a>
						<?php endif; ?>
					</td>
				</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<?php endif; ?>
	</div>
</div>
