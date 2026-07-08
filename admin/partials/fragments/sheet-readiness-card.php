<?php
/**
 * Google Sheet readiness stepper — Connection tab.
 *
 * Expects: $sheetsync_sheet_ready (array from sheetsync_get_connection_sheet_readiness)
 * Optional: $sheetsync_readiness_compact (bool), $sheetsync_conn_id (int)
 */
defined( 'ABSPATH' ) || exit;

$sheetsync_ready = is_array( $sheetsync_sheet_ready ?? null ) ? $sheetsync_sheet_ready : array();
$sheetsync_ready_compact = ! empty( $sheetsync_readiness_compact );
$sheetsync_ready_steps   = is_array( $sheetsync_ready['steps'] ?? null ) ? $sheetsync_ready['steps'] : array();
$sheetsync_ready_ok      = ! empty( $sheetsync_ready['ok'] );
$sheetsync_ready_msg     = (string) ( $sheetsync_ready['message'] ?? '' );
$sheetsync_ready_fix     = (string) ( $sheetsync_ready['fix_url'] ?? '' );
$sheetsync_ready_preview = is_array( $sheetsync_ready['header_preview'] ?? null ) ? $sheetsync_ready['header_preview'] : array();
$sheetsync_ready_sheet_id = (string) ( $sheetsync_ready['spreadsheet_id'] ?? '' );
$sheetsync_conn_id       = isset( $sheetsync_conn_id ) ? (int) $sheetsync_conn_id : 0;

if ( empty( $sheetsync_ready_steps ) && $sheetsync_ready_msg === '' ) {
	return;
}

$sheetsync_open_sheet_url = $sheetsync_ready_sheet_id !== ''
	? 'https://docs.google.com/spreadsheets/d/' . rawurlencode( $sheetsync_ready_sheet_id ) . '/edit'
	: '';
$sheetsync_ready_card_id = $sheetsync_ready_compact ? 'ss-sheet-readiness-card-sync' : 'ss-sheet-readiness-card';
?>
<div class="sheetsync-card ss-sheet-readiness-card ss-sheet-readiness-<?php echo $sheetsync_ready_ok ? 'ok' : 'warn'; ?><?php echo $sheetsync_ready_compact ? ' ss-sheet-readiness-card--compact' : ''; ?>"
	id="<?php echo esc_attr( $sheetsync_ready_card_id ); ?>"
	data-connection-id="<?php echo esc_attr( (string) $sheetsync_conn_id ); ?>"
	<?php if ( $sheetsync_ready_sheet_id !== '' ) : ?>
	data-spreadsheet-id="<?php echo esc_attr( $sheetsync_ready_sheet_id ); ?>"
	<?php endif; ?>>

	<h2 class="ss-sheet-readiness-title">
		<span class="dashicons dashicons-<?php echo $sheetsync_ready_ok ? 'yes-alt' : 'warning'; ?>" aria-hidden="true"></span>
		<?php esc_html_e( 'Sheet readiness', 'sheetsync-for-woocommerce' ); ?>
	</h2>

	<?php if ( ! $sheetsync_ready_compact ) : ?>
	<ol class="ss-sheet-readiness-steps" aria-label="<?php esc_attr_e( 'Sheet setup checks', 'sheetsync-for-woocommerce' ); ?>">
		<?php
		$sheetsync_step_num = 0;
		foreach ( $sheetsync_ready_steps as $sheetsync_step ) :
			++$sheetsync_step_num;
			$sheetsync_step_ok = ! empty( $sheetsync_step['ok'] );
			$sheetsync_step_state = $sheetsync_step_ok ? 'is-done' : 'is-pending';
			?>
		<li class="ss-sheet-readiness-step <?php echo esc_attr( $sheetsync_step_state ); ?>"
			data-step="<?php echo esc_attr( (string) ( $sheetsync_step['key'] ?? '' ) ); ?>">
			<span class="ss-sheet-readiness-step-num" aria-hidden="true"><?php echo (int) $sheetsync_step_num; ?></span>
			<div class="ss-sheet-readiness-step-body">
				<strong class="ss-sheet-readiness-step-label"><?php echo esc_html( (string) ( $sheetsync_step['label'] ?? '' ) ); ?></strong>
				<span class="ss-sheet-readiness-step-hint description"><?php echo esc_html( (string) ( $sheetsync_step['hint'] ?? '' ) ); ?></span>
				<?php if ( ! $sheetsync_step_ok && ! empty( $sheetsync_step['fix_url'] ) ) : ?>
				<a class="ss-sheet-readiness-step-fix" href="<?php echo esc_url( (string) $sheetsync_step['fix_url'] ); ?>">
					<?php echo esc_html( (string) ( $sheetsync_step['fix_label'] ?? __( 'Fix', 'sheetsync-for-woocommerce' ) ) ); ?>
				</a>
				<?php endif; ?>
			</div>
			<span class="ss-sheet-readiness-step-status" aria-hidden="true"><?php echo $sheetsync_step_ok ? '✓' : '!'; ?></span>
		</li>
		<?php endforeach; ?>
	</ol>
	<?php else : ?>
	<p class="ss-sheet-readiness-message" id="ss-sheet-readiness-sync-message"><?php echo esc_html( $sheetsync_ready_msg ); ?></p>
	<?php if ( ! $sheetsync_ready_ok && $sheetsync_ready_fix !== '' ) : ?>
	<p class="ss-sheet-readiness-actions">
		<a class="button button-primary" href="<?php echo esc_url( $sheetsync_ready_fix ); ?>">
			<?php esc_html_e( 'Fix on Connection tab', 'sheetsync-for-woocommerce' ); ?>
		</a>
	</p>
	<?php endif; ?>
	<?php endif; ?>

	<?php if ( ! $sheetsync_ready_compact ) : ?>
	<p class="ss-sheet-readiness-summary description" id="ss-sheet-readiness-summary"><?php echo esc_html( $sheetsync_ready_msg ); ?></p>

	<div class="ss-sheet-readiness-header-preview" id="ss-sheet-readiness-header-preview" <?php echo empty( $sheetsync_ready_preview ) ? 'hidden' : ''; ?>>
		<strong><?php esc_html_e( 'Column titles found:', 'sheetsync-for-woocommerce' ); ?></strong>
		<span id="ss-sheet-readiness-header-list"><?php echo esc_html( implode( ', ', $sheetsync_ready_preview ) ); ?></span>
		<?php if ( (int) ( $sheetsync_ready['header_count'] ?? 0 ) > count( $sheetsync_ready_preview ) ) : ?>
		<span class="ss-sheet-readiness-header-more">
			<?php
			printf(
				/* translators: %d: additional column count */
				esc_html__( '(+%d more)', 'sheetsync-for-woocommerce' ),
				(int) ( $sheetsync_ready['header_count'] ?? 0 ) - count( $sheetsync_ready_preview )
			);
			?>
		</span>
		<?php endif; ?>
	</div>

	<div class="ss-sheet-readiness-actions">
		<button type="button" class="button ss-sheet-readiness-refresh" id="ss-sheet-readiness-refresh">
			<span class="dashicons dashicons-update" aria-hidden="true"></span>
			<?php esc_html_e( 'Check again', 'sheetsync-for-woocommerce' ); ?>
		</button>
		<?php if ( $sheetsync_open_sheet_url !== '' ) : ?>
		<a class="button" href="<?php echo esc_url( $sheetsync_open_sheet_url ); ?>" target="_blank" rel="noopener noreferrer" id="ss-sheet-readiness-open">
			<?php esc_html_e( 'Open in Google Sheets', 'sheetsync-for-woocommerce' ); ?>
		</a>
		<?php endif; ?>
		<?php if ( ! $sheetsync_ready_ok && $sheetsync_conn_id > 0 && function_exists( 'sheetsync_verify_sheet_tab' ) ) : ?>
		<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=sheetsync-match-diagnostics&connection_id=' . $sheetsync_conn_id ) ); ?>">
			<?php esc_html_e( 'Match diagnostics', 'sheetsync-for-woocommerce' ); ?>
		</a>
		<?php endif; ?>
	</div>
	<?php endif; ?>
</div>
