<?php
/**
 * Side-by-side conflict diff modal — opened from Sync Conflicts inbox or connection Sync tab.
 */
defined( 'ABSPATH' ) || exit;
?>
<div id="ss-conflict-diff-modal" class="ss-conflict-diff-modal" hidden aria-hidden="true">
	<div class="ss-conflict-diff-backdrop" data-ss-conflict-diff-close></div>
	<div class="ss-conflict-diff-dialog" role="dialog" aria-modal="true" aria-labelledby="ss-conflict-diff-title">
		<div class="ss-conflict-diff-header">
			<div>
				<h2 id="ss-conflict-diff-title"><?php esc_html_e( 'Review sync conflict', 'sheetsync-for-woocommerce' ); ?></h2>
				<p class="ss-conflict-diff-subtitle" id="ss-conflict-diff-subtitle"></p>
			</div>
			<button type="button" class="ss-conflict-diff-close" data-ss-conflict-diff-close aria-label="<?php esc_attr_e( 'Close', 'sheetsync-for-woocommerce' ); ?>">&times;</button>
		</div>
		<div class="ss-conflict-diff-body" id="ss-conflict-diff-body">
			<div class="ss-conflict-diff-loading" id="ss-conflict-diff-loading">
				<span class="dashicons dashicons-update ss-spin" aria-hidden="true"></span>
				<?php esc_html_e( 'Loading field differences…', 'sheetsync-for-woocommerce' ); ?>
			</div>
			<div class="ss-conflict-diff-content" id="ss-conflict-diff-content" hidden></div>
			<div class="ss-conflict-diff-error" id="ss-conflict-diff-error" hidden></div>
		</div>
		<div class="ss-conflict-diff-footer" id="ss-conflict-diff-footer" hidden>
			<div class="ss-conflict-diff-footer-note" id="ss-conflict-diff-footer-note"></div>
			<div class="ss-conflict-diff-footer-actions">
				<button type="button" class="button ss-resolve-conflict" data-resolution="dismiss">
					<?php esc_html_e( 'Dismiss', 'sheetsync-for-woocommerce' ); ?>
				</button>
				<button type="button" class="button ss-resolve-conflict" data-resolution="apply_wc">
					<?php esc_html_e( 'Use WooCommerce', 'sheetsync-for-woocommerce' ); ?>
				</button>
				<button type="button" class="button button-primary ss-resolve-conflict" data-resolution="apply_sheet">
					<?php esc_html_e( 'Use Google Sheet', 'sheetsync-for-woocommerce' ); ?>
				</button>
			</div>
		</div>
	</div>
</div>
