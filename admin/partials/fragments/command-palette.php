<?php
/**
 * Global command palette — all SheetSync admin pages.
 */
defined( 'ABSPATH' ) || exit;
?>
<div id="ss-command-palette" class="ss-command-palette" hidden aria-hidden="true">
	<div class="ss-command-palette-backdrop" data-ss-palette-close></div>
	<div class="ss-command-palette-dialog" role="dialog" aria-modal="true" aria-labelledby="ss-command-palette-label">
		<label id="ss-command-palette-label" class="screen-reader-text" for="ss-command-palette-input">
			<?php esc_html_e( 'Search SheetSync', 'sheetsync-for-woocommerce' ); ?>
		</label>
		<div class="ss-command-palette-input-row">
			<span class="dashicons dashicons-search" aria-hidden="true"></span>
			<input type="search"
				id="ss-command-palette-input"
				class="ss-command-palette-input"
				autocomplete="off"
				spellcheck="false"
				placeholder="<?php esc_attr_e( 'Search connections, SKUs, orders, settings…', 'sheetsync-for-woocommerce' ); ?>">
			<kbd class="ss-command-palette-esc" aria-hidden="true">Esc</kbd>
		</div>
		<div class="ss-command-palette-results-wrap">
			<p class="ss-command-palette-empty description" id="ss-command-palette-empty" hidden>
				<?php esc_html_e( 'No results — try a connection name, SKU, or order number.', 'sheetsync-for-woocommerce' ); ?>
			</p>
			<ul class="ss-command-palette-results" id="ss-command-palette-results" role="listbox"></ul>
		</div>
		<p class="ss-command-palette-foot description">
			<kbd>Ctrl</kbd>+<kbd>K</kbd>
			<?php esc_html_e( 'anywhere in SheetSync', 'sheetsync-for-woocommerce' ); ?>
			·
			↑↓ <?php esc_html_e( 'navigate', 'sheetsync-for-woocommerce' ); ?>
			·
			↵ <?php esc_html_e( 'open', 'sheetsync-for-woocommerce' ); ?>
		</p>
	</div>
</div>
