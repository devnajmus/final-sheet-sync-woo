<?php
/**
 * Connections home — single recommended next step.
 *
 * Expects: $sheetsync_home (array from sheetsync_get_home_dashboard_summary).
 */
defined( 'ABSPATH' ) || exit;

$sheetsync_action = is_array( $sheetsync_home ?? null ) ? ( $sheetsync_home['next_action'] ?? null ) : null;
if ( empty( $sheetsync_action ) || empty( $sheetsync_action['url'] ) ) {
	return;
}

$sheetsync_setup_pct = (int) ( $sheetsync_home['setup_percent'] ?? 0 );
$sheetsync_action_type = (string) ( $sheetsync_action['type'] ?? '' );
?>
<div class="sheetsync-card ss-home-next-action ss-home-next-action--<?php echo esc_attr( $sheetsync_action_type ); ?>">
	<div class="ss-home-next-action-inner">
		<div class="ss-home-next-action-copy">
			<p class="ss-home-next-action-eyebrow"><?php esc_html_e( 'Recommended next step', 'sheetsync-for-woocommerce' ); ?></p>
			<h2 class="ss-home-next-action-title"><?php echo esc_html( (string) ( $sheetsync_action['title'] ?? '' ) ); ?></h2>
			<?php if ( ! empty( $sheetsync_action['description'] ) ) : ?>
				<p class="description ss-home-next-action-desc"><?php echo esc_html( (string) $sheetsync_action['description'] ); ?></p>
			<?php endif; ?>
			<?php if ( 'setup' === $sheetsync_action_type && $sheetsync_setup_pct < 100 ) : ?>
				<div class="ss-setup-progress-bar ss-home-next-action-progress" role="progressbar"
					aria-valuenow="<?php echo esc_attr( (string) $sheetsync_setup_pct ); ?>"
					aria-valuemin="0" aria-valuemax="100">
					<div class="ss-setup-progress-fill" style="width:<?php echo esc_attr( (string) $sheetsync_setup_pct ); ?>%;"></div>
				</div>
			<?php endif; ?>
		</div>
		<p class="ss-home-next-action-cta">
			<a href="<?php echo esc_url( (string) $sheetsync_action['url'] ); ?>" class="button button-primary button-hero">
				<?php echo esc_html( (string) ( $sheetsync_action['cta'] ?? __( 'Continue', 'sheetsync-for-woocommerce' ) ) ); ?> →
			</a>
		</p>
	</div>
</div>
