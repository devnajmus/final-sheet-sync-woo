<?php
defined( 'ABSPATH' ) || exit;

$sheetsync_hub = function_exists( 'sheetsync_get_automation_hub_summary' )
	? sheetsync_get_automation_hub_summary()
	: array( 'site' => array(), 'connections' => array(), 'counts' => array() );
$sheetsync_hub_site  = is_array( $sheetsync_hub['site'] ?? null ) ? $sheetsync_hub['site'] : array();
$sheetsync_hub_items = is_array( $sheetsync_hub['connections'] ?? null ) ? $sheetsync_hub['connections'] : array();
$sheetsync_hub_counts = is_array( $sheetsync_hub['counts'] ?? null ) ? $sheetsync_hub['counts'] : array();
$sheetsync_is_pro    = function_exists( 'sheetsync_is_pro' ) && sheetsync_is_pro();
?>
<div class="sheetsync-wrap ss-automation-hub-wrap">
	<?php require __DIR__ . '/header.php'; ?>

	<div class="sheetsync-card ss-automation-hub-intro">
		<h2 class="ss-card-title-flush">
			<span class="dashicons dashicons-controls-repeat" aria-hidden="true"></span>
			<?php esc_html_e( 'Automation Hub', 'sheetsync-for-woocommerce' ); ?>
		</h2>
		<p class="description">
			<?php esc_html_e( 'All background schedules and sync toggles in one place — no need to open each connection separately.', 'sheetsync-for-woocommerce' ); ?>
		</p>
		<p class="ss-automation-hub-summary-stats description">
			<?php
			printf(
				/* translators: 1: connections with automatic sync on, 2: total connections */
				esc_html__( '%1$d of %2$d connections have automatic sync on.', 'sheetsync-for-woocommerce' ),
				(int) ( $sheetsync_hub_counts['automatic_on'] ?? 0 ),
				(int) ( $sheetsync_hub_counts['total'] ?? 0 )
			);
			?>
		</p>
	</div>

	<div class="sheetsync-card ss-automation-hub-site">
		<h3><?php esc_html_e( 'Site-wide automation', 'sheetsync-for-woocommerce' ); ?></h3>
		<ul class="ss-automation-hub-site-list">
			<li class="ss-automation-hub-site-item <?php echo ! empty( $sheetsync_hub_site['scheduler_ok'] ) ? 'is-ok' : 'is-warn'; ?>">
				<span class="ss-automation-hub-site-icon" aria-hidden="true"><?php echo ! empty( $sheetsync_hub_site['scheduler_ok'] ) ? '✓' : '!'; ?></span>
				<div class="ss-automation-hub-site-body">
					<strong><?php esc_html_e( 'Background task queue', 'sheetsync-for-woocommerce' ); ?></strong>
					<span class="description">
						<?php if ( ! empty( $sheetsync_hub_site['scheduler_ok'] ) ) : ?>
							<?php esc_html_e( 'Healthy', 'sheetsync-for-woocommerce' ); ?>
						<?php else : ?>
							<?php
							echo esc_html(
								sprintf(
									/* translators: %d: overdue task count */
									__( '%d overdue tasks', 'sheetsync-for-woocommerce' ),
									(int) ( $sheetsync_hub_site['scheduler_past_due'] ?? 0 )
								)
							);
							?>
						<?php endif; ?>
					</span>
					<a href="<?php echo esc_url( (string) ( $sheetsync_hub_site['scheduler_tools_url'] ?? '' ) ); ?>" target="_blank" rel="noopener">
						<?php esc_html_e( 'Scheduled Actions', 'sheetsync-for-woocommerce' ); ?>
					</a>
				</div>
			</li>
			<?php if ( class_exists( 'SheetSync_External_Cron', false ) ) : ?>
			<li class="ss-automation-hub-site-item <?php echo ! empty( $sheetsync_hub_site['cron_enabled'] ) && ! empty( $sheetsync_hub_site['cron_operational'] ) ? 'is-ok' : 'is-warn'; ?>">
				<span class="ss-automation-hub-site-icon" aria-hidden="true">
					<?php echo ( ! empty( $sheetsync_hub_site['cron_enabled'] ) && ! empty( $sheetsync_hub_site['cron_operational'] ) ) ? '✓' : '!'; ?>
				</span>
				<div class="ss-automation-hub-site-body">
					<strong><?php esc_html_e( 'Background Cron URL', 'sheetsync-for-woocommerce' ); ?></strong>
					<span class="description">
						<?php if ( empty( $sheetsync_hub_site['cron_enabled'] ) ) : ?>
							<?php esc_html_e( 'Not enabled', 'sheetsync-for-woocommerce' ); ?>
						<?php elseif ( ! empty( $sheetsync_hub_site['cron_operational'] ) ) : ?>
							<?php esc_html_e( 'Running — last hit within the past hour', 'sheetsync-for-woocommerce' ); ?>
						<?php else : ?>
							<?php esc_html_e( 'Enabled — waiting for first server cron hit', 'sheetsync-for-woocommerce' ); ?>
						<?php endif; ?>
					</span>
					<a href="<?php echo esc_url( (string) ( $sheetsync_hub_site['cron_settings_url'] ?? '' ) ); ?>">
						<?php esc_html_e( 'Cron setup wizard', 'sheetsync-for-woocommerce' ); ?>
					</a>
				</div>
			</li>
			<?php endif; ?>
			<li class="ss-automation-hub-site-item <?php echo ! empty( $sheetsync_hub_site['email_notifications'] ) ? 'is-ok' : ''; ?>">
				<span class="ss-automation-hub-site-icon" aria-hidden="true"><?php echo ! empty( $sheetsync_hub_site['email_notifications'] ) ? '✓' : '·'; ?></span>
				<div class="ss-automation-hub-site-body">
					<strong><?php esc_html_e( 'Email reports', 'sheetsync-for-woocommerce' ); ?></strong>
					<span class="description">
						<?php if ( ! empty( $sheetsync_hub_site['email_notifications'] ) && (string) ( $sheetsync_hub_site['email_interval'] ?? '' ) !== '' ) : ?>
							<?php
							echo esc_html(
								sprintf(
									/* translators: %s: report interval label */
									__( 'On — %s', 'sheetsync-for-woocommerce' ),
									(string) ( $sheetsync_hub_site['email_interval'] ?? '' )
								)
							);
							?>
						<?php elseif ( ! empty( $sheetsync_hub_site['email_notifications'] ) ) : ?>
							<?php esc_html_e( 'On — per-sync summaries', 'sheetsync-for-woocommerce' ); ?>
						<?php else : ?>
							<?php esc_html_e( 'Off', 'sheetsync-for-woocommerce' ); ?>
						<?php endif; ?>
					</span>
					<a href="<?php echo esc_url( (string) ( $sheetsync_hub_site['email_settings_url'] ?? '' ) ); ?>">
						<?php esc_html_e( 'Settings', 'sheetsync-for-woocommerce' ); ?>
					</a>
				</div>
			</li>
		</ul>
	</div>

	<h3 class="ss-automation-hub-connections-title"><?php esc_html_e( 'Per connection', 'sheetsync-for-woocommerce' ); ?></h3>

	<?php if ( empty( $sheetsync_hub_items ) ) : ?>
	<div class="sheetsync-card ss-empty-state">
		<p><?php esc_html_e( 'No connections yet. Create a connection to configure automatic sync.', 'sheetsync-for-woocommerce' ); ?></p>
		<p>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=sheetsync&sheetsync_action=new' ) ); ?>" class="button button-primary">
				<?php esc_html_e( 'New connection', 'sheetsync-for-woocommerce' ); ?>
			</a>
		</p>
	</div>
	<?php else : ?>
		<?php foreach ( $sheetsync_hub_items as $sheetsync_hub_item ) :
			$sheetsync_hub_conn_id = (int) ( $sheetsync_hub_item['connection_id'] ?? 0 );
			$sheetsync_hub_auto_on = ! empty( $sheetsync_hub_item['automatic_sync_enabled'] );
			$sheetsync_hub_lines   = is_array( $sheetsync_hub_item['automatic_sync_lines'] ?? null )
				? $sheetsync_hub_item['automatic_sync_lines']
				: array();
			$sheetsync_hub_off     = is_array( $sheetsync_hub_item['off_peak'] ?? null ) ? $sheetsync_hub_item['off_peak'] : array();
			$sheetsync_hub_inactive = (string) ( $sheetsync_hub_item['status'] ?? '' ) === 'inactive';
			?>
	<div class="sheetsync-card ss-automation-hub-connection<?php echo $sheetsync_hub_inactive ? ' is-inactive' : ''; ?><?php echo $sheetsync_hub_auto_on ? ' is-auto-on' : ''; ?>">
		<div class="ss-automation-hub-connection-head">
			<div>
				<h4 class="ss-automation-hub-connection-name">
					<a href="<?php echo esc_url( (string) ( $sheetsync_hub_item['edit_url'] ?? '' ) ); ?>">
						<?php echo esc_html( (string) ( $sheetsync_hub_item['name'] ?? '' ) ); ?>
					</a>
					<?php if ( $sheetsync_hub_inactive ) : ?>
						<span class="ss-status-badge ss-status-inactive"><?php esc_html_e( 'Inactive', 'sheetsync-for-woocommerce' ); ?></span>
					<?php endif; ?>
				</h4>
				<p class="description ss-automation-hub-connection-type">
					<?php echo esc_html( (string) ( $sheetsync_hub_item['type'] ?? 'products' ) ); ?>
				</p>
			</div>
			<a class="button button-small" href="<?php echo esc_url( (string) ( $sheetsync_hub_item['sync_tab_url'] ?? '' ) ); ?>">
				<?php esc_html_e( 'Sync tab', 'sheetsync-for-woocommerce' ); ?>
			</a>
		</div>

		<div class="ss-automatic-sync-unified-card ss-automation-hub-auto-card">
			<?php if ( $sheetsync_is_pro ) : ?>
			<div class="ss-automatic-sync-unified-control">
				<label class="ss-toggle-label ss-automatic-sync-toggle-label">
					<input type="checkbox"
						class="ss-automatic-sync-toggle"
						data-connection-id="<?php echo esc_attr( (string) $sheetsync_hub_conn_id ); ?>"
						<?php checked( $sheetsync_hub_auto_on ); ?>
						<?php disabled( $sheetsync_hub_inactive ); ?>>
					<span class="ss-toggle-switch" aria-hidden="true"></span>
					<span class="ss-automatic-sync-toggle-text">
						<strong><?php esc_html_e( 'Automatic sync', 'sheetsync-for-woocommerce' ); ?></strong>
					</span>
				</label>
				<span class="ss-automatic-sync-saving" aria-live="polite" hidden><?php esc_html_e( 'Saving…', 'sheetsync-for-woocommerce' ); ?></span>
			</div>
			<ul class="ss-automatic-sync-status ss-automation-hub-status"<?php echo empty( $sheetsync_hub_lines ) ? ' hidden' : ''; ?>>
				<?php foreach ( $sheetsync_hub_lines as $sheetsync_hub_line ) : ?>
					<li><?php echo esc_html( (string) $sheetsync_hub_line ); ?></li>
				<?php endforeach; ?>
			</ul>
			<p class="description ss-automatic-sync-off-hint"<?php echo $sheetsync_hub_auto_on ? ' hidden' : ''; ?>>
				<?php esc_html_e( 'Manual sync only — turn on for Smart Poll, schedules, and save-to-sheet push.', 'sheetsync-for-woocommerce' ); ?>
			</p>
			<?php else : ?>
				<p class="description"><?php esc_html_e( 'Automatic sync requires SheetSync Pro.', 'sheetsync-for-woocommerce' ); ?></p>
			<?php endif; ?>
		</div>

		<ul class="ss-automation-hub-meta">
			<?php if ( ! empty( $sheetsync_hub_item['webhook_verified'] ) ) : ?>
			<li class="ss-automation-hub-meta-item is-ok">
				<?php esc_html_e( 'Sheet webhook verified', 'sheetsync-for-woocommerce' ); ?>
			</li>
			<?php endif; ?>
			<?php if ( ! empty( $sheetsync_hub_off['supported'] ) ) : ?>
			<li class="ss-automation-hub-meta-item <?php echo ! empty( $sheetsync_hub_off['enabled'] ) ? 'is-ok' : ''; ?>">
				<?php if ( ! empty( $sheetsync_hub_off['enabled'] ) ) : ?>
					<?php
					printf(
						/* translators: 1: time of day, 2: next run datetime */
						esc_html__( 'Off-peak publish: %1$s%2$s', 'sheetsync-for-woocommerce' ),
						esc_html( (string) ( $sheetsync_hub_off['time_label'] ?? '' ) ),
						! empty( $sheetsync_hub_off['next_run'] )
							? ' — ' . esc_html( (string) $sheetsync_hub_off['next_run'] )
							: ''
					);
					?>
				<?php else : ?>
					<?php esc_html_e( 'Off-peak publish: off', 'sheetsync-for-woocommerce' ); ?>
				<?php endif; ?>
			</li>
			<?php endif; ?>
		</ul>
	</div>
		<?php endforeach; ?>
	<?php endif; ?>
</div>
