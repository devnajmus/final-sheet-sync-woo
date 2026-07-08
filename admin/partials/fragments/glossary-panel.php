<?php
/**
 * Plain-language glossary for technical SheetSync terms.
 */
defined( 'ABSPATH' ) || exit;

$sheetsync_glossary = function_exists( 'sheetsync_get_glossary_terms' ) ? sheetsync_get_glossary_terms() : array();
if ( empty( $sheetsync_glossary ) ) {
	return;
}
?>
<div class="ss-glossary-panel sheetsync-card">
	<h2 class="ss-card-title-flush"><?php esc_html_e( 'Glossary — plain language', 'sheetsync-for-woocommerce' ); ?></h2>
	<p class="description"><?php esc_html_e( 'Quick definitions for terms you will see in SheetSync. Hover (?) icons throughout the plugin for the same help.', 'sheetsync-for-woocommerce' ); ?></p>
	<dl class="ss-glossary-list">
		<?php foreach ( $sheetsync_glossary as $sheetsync_gloss_key => $sheetsync_gloss ) : ?>
			<div class="ss-glossary-item" id="ss-glossary-<?php echo esc_attr( $sheetsync_gloss_key ); ?>">
				<dt><?php echo esc_html( (string) ( $sheetsync_gloss['label'] ?? $sheetsync_gloss_key ) ); ?></dt>
				<dd><?php echo esc_html( (string) ( $sheetsync_gloss['tip'] ?? '' ) ); ?></dd>
			</div>
		<?php endforeach; ?>
	</dl>
</div>
