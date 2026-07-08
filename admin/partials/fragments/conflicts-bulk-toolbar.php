<?php
/**
 * Bulk resolve toolbar for sync conflict tables.
 *
 * Expected vars: $sheetsync_conflict_total (int), optional $sheetsync_conn_id (int).
 */
defined( 'ABSPATH' ) || exit;

$sheetsync_conflict_total = max( 0, (int) ( $sheetsync_conflict_total ?? 0 ) );
$sheetsync_conn_id        = max( 0, (int) ( $sheetsync_conn_id ?? 0 ) );
?>
<div
    class="ss-conflicts-bulk-bar"
    id="ss-conflicts-bulk-bar"
    data-connection-id="<?php echo esc_attr( (string) $sheetsync_conn_id ); ?>"
    data-total="<?php echo esc_attr( (string) $sheetsync_conflict_total ); ?>"
>
    <label class="ss-conflicts-bulk-select-all-wrap">
        <input type="checkbox" id="ss-conflicts-select-all" class="ss-conflicts-select-all">
        <?php esc_html_e( 'Select all on page', 'sheetsync-for-woocommerce' ); ?>
    </label>
    <span class="ss-conflicts-selected-count" id="ss-conflicts-selected-count" aria-live="polite"></span>
    <select id="ss-conflicts-bulk-action" class="ss-conflicts-bulk-action">
        <option value=""><?php esc_html_e( 'Bulk action…', 'sheetsync-for-woocommerce' ); ?></option>
        <option value="apply_sheet"><?php esc_html_e( 'Use Google Sheet', 'sheetsync-for-woocommerce' ); ?></option>
        <option value="apply_wc"><?php esc_html_e( 'Use WooCommerce', 'sheetsync-for-woocommerce' ); ?></option>
        <option value="dismiss"><?php esc_html_e( 'Dismiss', 'sheetsync-for-woocommerce' ); ?></option>
    </select>
    <button type="button" class="button" id="ss-conflicts-bulk-apply">
        <?php esc_html_e( 'Apply to selected', 'sheetsync-for-woocommerce' ); ?>
    </button>
    <?php if ( $sheetsync_conflict_total > 1 ) : ?>
    <span class="ss-conflicts-bulk-divider" aria-hidden="true">|</span>
    <button type="button" class="button button-secondary ss-conflicts-resolve-all" data-resolution="apply_sheet">
        <?php esc_html_e( 'Resolve all — Use Sheet', 'sheetsync-for-woocommerce' ); ?>
    </button>
    <button type="button" class="button button-secondary ss-conflicts-resolve-all" data-resolution="apply_wc">
        <?php esc_html_e( 'Resolve all — Use WooCommerce', 'sheetsync-for-woocommerce' ); ?>
    </button>
    <button type="button" class="button button-link ss-conflicts-resolve-all" data-resolution="dismiss">
        <?php esc_html_e( 'Dismiss all', 'sheetsync-for-woocommerce' ); ?>
    </button>
    <?php endif; ?>
</div>
<div class="ss-conflicts-bulk-progress" id="ss-conflicts-bulk-progress" hidden>
    <span class="dashicons dashicons-update ss-spin" aria-hidden="true"></span>
    <span id="ss-conflicts-bulk-progress-text"></span>
</div>
