<?php
/**
 * Product category filter picker — Connection General tab.
 *
 * Expects: $sheetsync_category_filter, $sheetsync_category_block_unknown (optional).
 */
defined( 'ABSPATH' ) || exit;

$sheetsync_selected_category_ids = function_exists( 'sheetsync_parse_category_id_list' )
	? sheetsync_parse_category_id_list( (string) ( $sheetsync_category_filter ?? '' ) )
	: array();

$sheetsync_category_picker_options = function_exists( 'sheetsync_get_product_category_picker_options' )
	? sheetsync_get_product_category_picker_options()
	: array();

$sheetsync_category_options_by_id = array();
foreach ( $sheetsync_category_picker_options as $sheetsync_cat_opt ) {
	$sheetsync_category_options_by_id[ (int) $sheetsync_cat_opt['id'] ] = $sheetsync_cat_opt;
}
?>
<div class="ss-category-filter-picker" id="ss-category-filter-picker">
	<input type="hidden"
		name="sheetsync_sync_category_ids"
		id="sheetsync_sync_category_ids"
		value="<?php echo esc_attr( (string) ( $sheetsync_category_filter ?? '' ) ); ?>">

	<div class="ss-category-picker-selected" id="ss-category-picker-selected" <?php echo empty( $sheetsync_selected_category_ids ) ? 'hidden' : ''; ?>>
		<p class="ss-category-picker-selected-label">
			<?php esc_html_e( 'Selected categories', 'sheetsync-for-woocommerce' ); ?>
			<button type="button" class="button-link ss-category-picker-clear" id="ss-category-picker-clear">
				<?php esc_html_e( 'Clear all', 'sheetsync-for-woocommerce' ); ?>
			</button>
		</p>
		<div class="ss-category-picker-chips" id="ss-category-picker-chips" aria-live="polite">
			<?php foreach ( $sheetsync_selected_category_ids as $sheetsync_sel_id ) : ?>
				<?php
				if ( ! isset( $sheetsync_category_options_by_id[ $sheetsync_sel_id ] ) ) {
					continue;
				}
				$sheetsync_sel = $sheetsync_category_options_by_id[ $sheetsync_sel_id ];
				?>
				<span class="ss-category-chip" data-id="<?php echo esc_attr( (string) $sheetsync_sel_id ); ?>">
					<span class="ss-category-chip-label"><?php echo esc_html( $sheetsync_sel['label'] ); ?></span>
					<button type="button" class="ss-category-chip-remove" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: category name */ __( 'Remove %s', 'sheetsync-for-woocommerce' ), $sheetsync_sel['name'] ) ); ?>">&times;</button>
				</span>
			<?php endforeach; ?>
		</div>
	</div>

	<?php if ( empty( $sheetsync_category_picker_options ) ) : ?>
		<p class="description ss-category-picker-empty">
			<?php esc_html_e( 'No product categories found. Create categories in Products → Categories first.', 'sheetsync-for-woocommerce' ); ?>
		</p>
	<?php else : ?>
		<label class="screen-reader-text" for="ss-category-picker-search">
			<?php esc_html_e( 'Search categories', 'sheetsync-for-woocommerce' ); ?>
		</label>
		<input type="search"
			id="ss-category-picker-search"
			class="regular-text ss-category-picker-search"
			placeholder="<?php esc_attr_e( 'Search categories…', 'sheetsync-for-woocommerce' ); ?>"
			autocomplete="off">

		<div class="ss-category-picker-list-wrap">
			<ul class="ss-category-picker-list" id="ss-category-picker-list" role="listbox" aria-multiselectable="true">
				<?php foreach ( $sheetsync_category_picker_options as $sheetsync_cat_opt ) : ?>
					<?php
					$sheetsync_cat_id       = (int) $sheetsync_cat_opt['id'];
					$sheetsync_is_selected  = in_array( $sheetsync_cat_id, $sheetsync_selected_category_ids, true );
					$sheetsync_product_cnt  = (int) $sheetsync_cat_opt['count'];
					?>
					<li class="ss-category-picker-item<?php echo $sheetsync_is_selected ? ' is-selected' : ''; ?>"
						role="option"
						aria-selected="<?php echo $sheetsync_is_selected ? 'true' : 'false'; ?>"
						data-id="<?php echo esc_attr( (string) $sheetsync_cat_id ); ?>"
						data-label="<?php echo esc_attr( $sheetsync_cat_opt['label'] ); ?>"
						data-name="<?php echo esc_attr( $sheetsync_cat_opt['name'] ); ?>"
						data-search="<?php echo esc_attr( strtolower( $sheetsync_cat_opt['label'] . ' ' . $sheetsync_cat_opt['name'] ) ); ?>">
						<button type="button" class="ss-category-picker-toggle">
							<span class="ss-category-picker-check" aria-hidden="true"></span>
							<span class="ss-category-picker-item-label"><?php echo esc_html( $sheetsync_cat_opt['label'] ); ?></span>
							<span class="ss-category-picker-count">
								<?php
								echo esc_html(
									sprintf(
										/* translators: %d: product count */
										_n( '%d product', '%d products', $sheetsync_product_cnt, 'sheetsync-for-woocommerce' ),
										$sheetsync_product_cnt
									)
								);
								?>
							</span>
						</button>
					</li>
				<?php endforeach; ?>
			</ul>
			<p class="description ss-category-picker-no-results" id="ss-category-picker-no-results" hidden>
				<?php esc_html_e( 'No categories match your search.', 'sheetsync-for-woocommerce' ); ?>
			</p>
		</div>
	<?php endif; ?>

	<p class="description">
		<?php esc_html_e( 'When set, sheet rows apply only to products in at least one of these categories. Leave empty to sync all products.', 'sheetsync-for-woocommerce' ); ?>
	</p>

	<label class="ss-category-block-unknown">
		<input type="checkbox" name="sheetsync_category_block_unknown" value="1" <?php checked( ! empty( $sheetsync_category_block_unknown ) ); ?>>
		<?php esc_html_e( 'When category filter is set, skip rows for unknown SKUs/titles (do not create new products outside the filter).', 'sheetsync-for-woocommerce' ); ?>
	</label>
</div>
