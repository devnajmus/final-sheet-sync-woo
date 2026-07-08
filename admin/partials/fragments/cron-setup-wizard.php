<?php
/**
 * Background Cron setup wizard — Settings → Background Cron tab.
 *
 * Expects: $sheetsync_external_cron_enabled, $sheetsync_sched_ok (optional), $sheetsync_past_due (optional).
 */
defined( 'ABSPATH' ) || exit;

$sheetsync_cron_recipes = function_exists( 'sheetsync_get_cron_setup_wizard_recipes' )
	? sheetsync_get_cron_setup_wizard_recipes()
	: array();

if ( empty( $sheetsync_cron_recipes ) ) {
	return;
}

$sheetsync_cron_enabled = ! empty( $sheetsync_external_cron_enabled );
$sheetsync_cron_sched_ok = ! empty( $sheetsync_sched_ok );
$sheetsync_cron_past_due = (int) ( $sheetsync_past_due ?? 0 );
?>
<div class="ss-cron-setup-wizard sheetsync-card ss-tab-panel-external" id="ss-cron-setup-wizard"
	data-ss-settings-panel="tab-settings-cron"
	data-sched-ok="<?php echo $sheetsync_cron_sched_ok ? '1' : '0'; ?>"
	style="display:none;">

	<h2 class="ss-cron-setup-wizard-title">
		<span class="dashicons dashicons-clock" aria-hidden="true"></span>
		<?php esc_html_e( 'Background Cron setup wizard', 'sheetsync-for-woocommerce' ); ?>
	</h2>
	<p class="description ss-cron-setup-wizard-intro">
		<?php esc_html_e( 'Large syncs and image downloads keep running when nobody has WordPress open. Follow these steps for your hosting provider.', 'sheetsync-for-woocommerce' ); ?>
	</p>

	<ol class="ss-cron-setup-steps" aria-label="<?php esc_attr_e( 'Cron setup steps', 'sheetsync-for-woocommerce' ); ?>">
		<li class="ss-cron-setup-step" data-step="enable">
			<span class="ss-cron-setup-step-num">1</span>
			<?php esc_html_e( 'Enable cron URL', 'sheetsync-for-woocommerce' ); ?>
		</li>
		<li class="ss-cron-setup-step" data-step="host">
			<span class="ss-cron-setup-step-num">2</span>
			<?php esc_html_e( 'Choose your host', 'sheetsync-for-woocommerce' ); ?>
		</li>
		<li class="ss-cron-setup-step" data-step="install">
			<span class="ss-cron-setup-step-num">3</span>
			<?php esc_html_e( 'Add scheduled task', 'sheetsync-for-woocommerce' ); ?>
		</li>
		<li class="ss-cron-setup-step" data-step="verify">
			<span class="ss-cron-setup-step-num">4</span>
			<?php esc_html_e( 'Verify it works', 'sheetsync-for-woocommerce' ); ?>
		</li>
	</ol>

	<div class="ss-cron-setup-panel ss-cron-setup-panel-enable" data-panel="enable">
		<h3><?php esc_html_e( 'Step 1 — Enable the cron endpoint', 'sheetsync-for-woocommerce' ); ?></h3>
		<p class="description">
			<?php esc_html_e( 'In the panel above, check “Allow background cron URL”, then click Save Settings. This lets your server call SheetSync securely.', 'sheetsync-for-woocommerce' ); ?>
		</p>
		<p class="ss-cron-setup-enable-status" id="ss-cron-setup-enable-status" aria-live="polite">
			<?php if ( $sheetsync_cron_enabled ) : ?>
				<span class="ss-cron-setup-status-ok">✓ <?php esc_html_e( 'Cron URL is enabled.', 'sheetsync-for-woocommerce' ); ?></span>
			<?php else : ?>
				<span class="ss-cron-setup-status-warn">! <?php esc_html_e( 'Not enabled yet — check the box above and save.', 'sheetsync-for-woocommerce' ); ?></span>
			<?php endif; ?>
		</p>
	</div>

	<div class="ss-cron-setup-panel ss-cron-setup-panel-host" data-panel="host" <?php echo $sheetsync_cron_enabled ? '' : 'hidden'; ?>>
		<h3><?php esc_html_e( 'Step 2 — Where will the cron run?', 'sheetsync-for-woocommerce' ); ?></h3>
		<div class="ss-cron-host-grid" role="radiogroup" aria-label="<?php esc_attr_e( 'Hosting method', 'sheetsync-for-woocommerce' ); ?>">
			<?php foreach ( $sheetsync_cron_recipes as $sheetsync_cron_recipe ) : ?>
				<label class="ss-cron-host-card">
					<input type="radio" name="ss_cron_host" value="<?php echo esc_attr( (string) ( $sheetsync_cron_recipe['key'] ?? '' ) ); ?>">
					<span class="ss-cron-host-card-body">
						<strong><?php echo esc_html( (string) ( $sheetsync_cron_recipe['label'] ?? '' ) ); ?></strong>
						<span class="description"><?php echo esc_html( (string) ( $sheetsync_cron_recipe['tagline'] ?? '' ) ); ?></span>
					</span>
				</label>
			<?php endforeach; ?>
		</div>
	</div>

	<?php foreach ( $sheetsync_cron_recipes as $sheetsync_cron_recipe ) :
		$sheetsync_recipe_key = (string) ( $sheetsync_cron_recipe['key'] ?? '' );
		?>
	<div class="ss-cron-setup-panel ss-cron-setup-panel-install" data-panel="install" data-host="<?php echo esc_attr( $sheetsync_recipe_key ); ?>" hidden>
		<h3>
			<?php
			printf(
				/* translators: %s: host label */
				esc_html__( 'Step 3 — Install on %s', 'sheetsync-for-woocommerce' ),
				esc_html( (string) ( $sheetsync_cron_recipe['label'] ?? '' ) )
			);
			?>
		</h3>
		<ol class="ss-cron-recipe-instructions">
			<?php foreach ( (array) ( $sheetsync_cron_recipe['instructions'] ?? array() ) as $sheetsync_cron_step ) : ?>
				<li><?php echo esc_html( (string) $sheetsync_cron_step ); ?></li>
			<?php endforeach; ?>
		</ol>

		<?php if ( ! empty( $sheetsync_cron_recipe['extra_fields'] ) ) : ?>
			<?php foreach ( (array) $sheetsync_cron_recipe['extra_fields'] as $sheetsync_extra ) : ?>
			<div class="ss-cron-recipe-field">
				<label class="ss-settings-field-label"><?php echo esc_html( (string) ( $sheetsync_extra['label'] ?? '' ) ); ?></label>
				<div class="ss-settings-url-row">
					<code class="ss-settings-url-code ss-cron-recipe-extra-value"><?php echo esc_html( (string) ( $sheetsync_extra['value'] ?? '' ) ); ?></code>
					<button type="button" class="button ss-cron-copy-value" data-copy="<?php echo esc_attr( (string) ( $sheetsync_extra['value'] ?? '' ) ); ?>">
						<?php esc_html_e( 'Copy', 'sheetsync-for-woocommerce' ); ?>
					</button>
				</div>
			</div>
			<?php endforeach; ?>
		<?php endif; ?>

		<div class="ss-cron-recipe-command">
			<label class="ss-settings-field-label">
				<?php echo esc_html( (string) ( $sheetsync_cron_recipe['command_label'] ?? __( 'Command', 'sheetsync-for-woocommerce' ) ) ); ?>
			</label>
			<pre class="ss-cron-example"><code class="ss-cron-wizard-command"><?php echo esc_html( (string) ( $sheetsync_cron_recipe['command'] ?? '' ) ); ?></code></pre>
			<p class="ss-cron-setup-copy-row">
				<button type="button" class="button button-primary ss-cron-copy-command"
					data-copy="<?php echo esc_attr( (string) ( $sheetsync_cron_recipe['command'] ?? '' ) ); ?>">
					<?php esc_html_e( 'Copy command', 'sheetsync-for-woocommerce' ); ?>
				</button>
			</p>
			<?php if ( ! empty( $sheetsync_cron_recipe['command_note'] ) ) : ?>
			<p class="description"><?php echo esc_html( (string) $sheetsync_cron_recipe['command_note'] ); ?></p>
			<?php endif; ?>
		</div>
	</div>
	<?php endforeach; ?>

	<div class="ss-cron-setup-panel ss-cron-setup-panel-verify" data-panel="verify" hidden>
		<h3><?php esc_html_e( 'Step 4 — Verify background queue', 'sheetsync-for-woocommerce' ); ?></h3>
		<p class="description">
			<?php esc_html_e( 'After your host runs the job (or right now for a manual test), run the queue from WordPress:', 'sheetsync-for-woocommerce' ); ?>
		</p>
		<p class="ss-settings-inline-actions">
			<button type="button" class="button button-primary" id="ss-cron-wizard-test">
				<?php esc_html_e( 'Run queue now (test)', 'sheetsync-for-woocommerce' ); ?>
			</button>
			<span id="ss-cron-wizard-test-result" class="ss-inline-test-result" aria-live="polite"></span>
		</p>
		<p class="ss-cron-setup-scheduler-status description" id="ss-cron-setup-scheduler-status">
			<?php if ( $sheetsync_cron_sched_ok ) : ?>
				<span class="ss-cron-setup-status-ok">✓ <?php esc_html_e( 'Scheduler looks healthy.', 'sheetsync-for-woocommerce' ); ?></span>
			<?php else : ?>
				<span class="ss-cron-setup-status-warn">
					<?php
					echo esc_html(
						sprintf(
							/* translators: %d: overdue task count */
							__( '%d overdue background tasks — cron should reduce this within a few runs.', 'sheetsync-for-woocommerce' ),
							$sheetsync_cron_past_due
						)
					);
					?>
				</span>
			<?php endif; ?>
		</p>
	</div>
</div>
