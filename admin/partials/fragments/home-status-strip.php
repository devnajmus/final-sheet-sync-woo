<?php
/**
 * Connections home — at-a-glance status strip.
 *
 * Expects: $sheetsync_home (array from sheetsync_get_home_dashboard_summary).
 */
defined( 'ABSPATH' ) || exit;

if ( empty( $sheetsync_home ) || ! is_array( $sheetsync_home ) ) {
	return;
}

$sheetsync_google_ok    = ! empty( $sheetsync_home['google_ok'] );
$sheetsync_conflicts    = (int) ( $sheetsync_home['conflict_count'] ?? 0 );
$sheetsync_scheduler_ok = ! empty( $sheetsync_home['scheduler_ok'] );
$sheetsync_past_due     = (int) ( $sheetsync_home['scheduler_past_due'] ?? 0 );
$sheetsync_conn_count   = (int) ( $sheetsync_home['connection_count'] ?? 0 );
$sheetsync_last_sync    = (string) ( $sheetsync_home['last_sync_label'] ?? '' );
$sheetsync_setup_pct    = (int) ( $sheetsync_home['setup_percent'] ?? 0 );
?>
<div class="ss-settings-status-strip ss-home-status-strip" role="status" aria-label="<?php esc_attr_e( 'SheetSync status overview', 'sheetsync-for-woocommerce' ); ?>">
	<div class="ss-settings-status-item <?php echo $sheetsync_google_ok ? 'is-ok' : 'is-warn'; ?>">
		<span class="ss-settings-status-icon dashicons <?php echo $sheetsync_google_ok ? 'dashicons-yes-alt' : 'dashicons-warning'; ?>" aria-hidden="true"></span>
		<div class="ss-settings-status-text">
			<span class="ss-settings-status-label"><?php esc_html_e( 'Google', 'sheetsync-for-woocommerce' ); ?></span>
			<span class="ss-settings-status-value">
				<?php
				if ( $sheetsync_google_ok ) {
					echo esc_html( (string) ( $sheetsync_home['account_email'] ?? '' ) );
				} else {
					esc_html_e( 'Not connected', 'sheetsync-for-woocommerce' );
				}
				?>
			</span>
		</div>
	</div>

	<div class="ss-settings-status-item is-ok">
		<span class="ss-settings-status-icon dashicons dashicons-admin-links" aria-hidden="true"></span>
		<div class="ss-settings-status-text">
			<span class="ss-settings-status-label"><?php esc_html_e( 'Connections', 'sheetsync-for-woocommerce' ); ?></span>
			<span class="ss-settings-status-value">
				<?php
				echo esc_html(
					sprintf(
						/* translators: %d: connection count */
						_n( '%d connection', '%d connections', $sheetsync_conn_count, 'sheetsync-for-woocommerce' ),
						$sheetsync_conn_count
					)
				);
				?>
			</span>
		</div>
	</div>

	<div class="ss-settings-status-item <?php echo $sheetsync_last_sync !== '' ? 'is-ok' : 'is-warn'; ?>">
		<span class="ss-settings-status-icon dashicons dashicons-update" aria-hidden="true"></span>
		<div class="ss-settings-status-text">
			<span class="ss-settings-status-label"><?php esc_html_e( 'Last sync', 'sheetsync-for-woocommerce' ); ?></span>
			<span class="ss-settings-status-value">
				<?php
				echo $sheetsync_last_sync !== ''
					? esc_html( $sheetsync_last_sync )
					: esc_html__( 'Never', 'sheetsync-for-woocommerce' );
				?>
			</span>
		</div>
	</div>

	<?php if ( $sheetsync_conflicts > 0 ) : ?>
	<a href="<?php echo esc_url( admin_url( 'admin.php?page=sheetsync-conflicts' ) ); ?>" class="ss-settings-status-item ss-settings-status-link is-warn">
		<span class="ss-settings-status-icon dashicons dashicons-flag" aria-hidden="true"></span>
		<div class="ss-settings-status-text">
			<span class="ss-settings-status-label"><?php esc_html_e( 'Conflicts', 'sheetsync-for-woocommerce' ); ?></span>
			<span class="ss-settings-status-value">
				<?php
				echo esc_html(
					sprintf(
						/* translators: %d: conflict count */
						_n( '%d needs review', '%d need review', $sheetsync_conflicts, 'sheetsync-for-woocommerce' ),
						$sheetsync_conflicts
					)
				);
				?>
			</span>
		</div>
	</a>
	<?php else : ?>
	<div class="ss-settings-status-item is-ok">
		<span class="ss-settings-status-icon dashicons dashicons-yes-alt" aria-hidden="true"></span>
		<div class="ss-settings-status-text">
			<span class="ss-settings-status-label"><?php esc_html_e( 'Conflicts', 'sheetsync-for-woocommerce' ); ?></span>
			<span class="ss-settings-status-value"><?php esc_html_e( 'None', 'sheetsync-for-woocommerce' ); ?></span>
		</div>
	</div>
	<?php endif; ?>

	<?php if ( ! $sheetsync_scheduler_ok ) : ?>
	<a href="<?php echo esc_url( admin_url( 'admin.php?page=sheetsync-settings#tab-settings-cron' ) ); ?>" class="ss-settings-status-item ss-settings-status-link is-warn">
		<span class="ss-settings-status-icon dashicons dashicons-clock" aria-hidden="true"></span>
		<div class="ss-settings-status-text">
			<span class="ss-settings-status-label"><?php esc_html_e( 'Background jobs', 'sheetsync-for-woocommerce' ); ?></span>
			<span class="ss-settings-status-value">
				<?php
				echo esc_html(
					sprintf(
						/* translators: %d: overdue task count */
						__( '%d overdue', 'sheetsync-for-woocommerce' ),
						$sheetsync_past_due
					)
				);
				?>
			</span>
		</div>
	</a>
	<?php else : ?>
	<div class="ss-settings-status-item is-ok">
		<span class="ss-settings-status-icon dashicons dashicons-yes-alt" aria-hidden="true"></span>
		<div class="ss-settings-status-text">
			<span class="ss-settings-status-label"><?php esc_html_e( 'Background jobs', 'sheetsync-for-woocommerce' ); ?></span>
			<span class="ss-settings-status-value"><?php esc_html_e( 'Healthy', 'sheetsync-for-woocommerce' ); ?></span>
		</div>
	</div>
	<?php endif; ?>

	<?php if ( $sheetsync_setup_pct < 100 ) : ?>
	<div class="ss-settings-status-item <?php echo $sheetsync_setup_pct >= 60 ? 'is-ok' : 'is-warn'; ?>">
		<span class="ss-settings-status-icon dashicons dashicons-chart-bar" aria-hidden="true"></span>
		<div class="ss-settings-status-text">
			<span class="ss-settings-status-label"><?php esc_html_e( 'Setup', 'sheetsync-for-woocommerce' ); ?></span>
			<span class="ss-settings-status-value">
				<?php
				echo esc_html(
					sprintf(
						/* translators: %d: setup percent */
						__( '%d%% complete', 'sheetsync-for-woocommerce' ),
						$sheetsync_setup_pct
					)
				);
				?>
			</span>
		</div>
	</div>
	<?php endif; ?>
</div>
