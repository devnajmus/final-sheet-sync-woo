<?php
defined( 'ABSPATH' ) || exit;

$sheetsync_agency = function_exists( 'sheetsync_get_agency_hub_summary' )
	? sheetsync_get_agency_hub_summary()
	: array();
$sheetsync_brand    = is_array( $sheetsync_agency['branding'] ?? null ) ? $sheetsync_agency['branding'] : array();
$sheetsync_wizard   = is_array( $sheetsync_brand['wizard'] ?? null ) ? $sheetsync_brand['wizard'] : array();
$sheetsync_dash_br  = is_array( $sheetsync_brand['dashboard'] ?? null ) ? $sheetsync_brand['dashboard'] : array();
$sheetsync_roles    = is_array( $sheetsync_agency['roles'] ?? null ) ? $sheetsync_agency['roles'] : array();
$sheetsync_health   = is_array( $sheetsync_agency['health'] ?? null ) ? $sheetsync_agency['health'] : array();
$sheetsync_activity = is_array( $sheetsync_agency['activity'] ?? null ) ? $sheetsync_agency['activity'] : array();
$sheetsync_templates = is_array( $sheetsync_agency['templates'] ?? null ) ? $sheetsync_agency['templates'] : array();
$sheetsync_pwa      = is_array( $sheetsync_agency['pwa'] ?? null ) ? $sheetsync_agency['pwa'] : array();
$sheetsync_is_pro   = ! empty( $sheetsync_agency['is_pro'] );
$sheetsync_can_brand = ! empty( $sheetsync_agency['can_brand'] );
$sheetsync_role_rows = is_array( $sheetsync_roles['dashboards'] ?? null ) ? $sheetsync_roles['dashboards'] : array();
$sheetsync_role_cols = is_array( $sheetsync_roles['roles'] ?? null ) ? $sheetsync_roles['roles'] : array();
$sheetsync_health_rows = is_array( $sheetsync_health['connections'] ?? null ) ? $sheetsync_health['connections'] : array();
?>
<div class="sheetsync-wrap ss-agency-hub-wrap">
	<?php require __DIR__ . '/header.php'; ?>

	<div class="sheetsync-card ss-agency-hub-intro">
		<h2 class="ss-card-title-flush">
			<span class="dashicons dashicons-building" aria-hidden="true"></span>
			<?php esc_html_e( 'Agency Hub', 'sheetsync-for-woocommerce' ); ?>
		</h2>
		<p class="description">
			<?php esc_html_e( 'Branding, team permissions, connection health, and templates — everything agencies need in one place.', 'sheetsync-for-woocommerce' ); ?>
		</p>
		<nav class="ss-agency-hub-jump" aria-label="<?php esc_attr_e( 'Agency sections', 'sheetsync-for-woocommerce' ); ?>">
			<a href="#ss-agency-branding"><?php esc_html_e( 'Branding', 'sheetsync-for-woocommerce' ); ?></a>
			<a href="#ss-agency-roles"><?php esc_html_e( 'Permissions', 'sheetsync-for-woocommerce' ); ?></a>
			<a href="#ss-agency-health"><?php esc_html_e( 'Health', 'sheetsync-for-woocommerce' ); ?></a>
			<a href="#ss-agency-activity"><?php esc_html_e( 'Activity', 'sheetsync-for-woocommerce' ); ?></a>
			<a href="#ss-agency-templates"><?php esc_html_e( 'Templates', 'sheetsync-for-woocommerce' ); ?></a>
			<a href="#ss-agency-mobile"><?php esc_html_e( 'Mobile', 'sheetsync-for-woocommerce' ); ?></a>
		</nav>
	</div>

	<div class="sheetsync-card ss-agency-section" id="ss-agency-branding">
		<h3><?php esc_html_e( 'Unified branding', 'sheetsync-for-woocommerce' ); ?></h3>
		<p class="description"><?php esc_html_e( 'White-label the Setup Wizard and Store Reports with one preview. Wizard title/logo also appear in onboarding.', 'sheetsync-for-woocommerce' ); ?></p>

		<?php if ( ! $sheetsync_can_brand ) : ?>
		<p class="description"><?php esc_html_e( 'Only site administrators can edit branding.', 'sheetsync-for-woocommerce' ); ?></p>
		<?php endif; ?>

		<div class="ss-agency-branding-grid">
			<div class="ss-agency-branding-form">
				<h4><?php esc_html_e( 'Setup Wizard', 'sheetsync-for-woocommerce' ); ?></h4>
				<label for="ss_ag_wizard_title"><?php esc_html_e( 'Custom wizard title', 'sheetsync-for-woocommerce' ); ?></label>
				<input type="text" id="ss_ag_wizard_title" class="regular-text" value="<?php echo esc_attr( (string) ( $sheetsync_wizard['title'] ?? '' ) ); ?>" <?php disabled( ! $sheetsync_can_brand ); ?> />
				<label for="ss_ag_wizard_logo"><?php esc_html_e( 'Logo URL', 'sheetsync-for-woocommerce' ); ?></label>
				<input type="url" id="ss_ag_wizard_logo" class="large-text" value="<?php echo esc_attr( (string) ( $sheetsync_wizard['logo_url'] ?? '' ) ); ?>" <?php disabled( ! $sheetsync_can_brand ); ?> />
				<label class="ss-agency-check">
					<input type="checkbox" id="ss_ag_wizard_hide_support" <?php checked( ! empty( $sheetsync_wizard['hide_support'] ) ); ?> <?php disabled( ! $sheetsync_can_brand ); ?> />
					<?php esc_html_e( 'Hide support link in wizard', 'sheetsync-for-woocommerce' ); ?>
				</label>

				<?php if ( $sheetsync_is_pro ) : ?>
				<h4 class="ss-agency-subhead"><?php esc_html_e( 'Store Reports', 'sheetsync-for-woocommerce' ); ?></h4>
				<label for="ss_ag_wl_app_name"><?php esc_html_e( 'App name', 'sheetsync-for-woocommerce' ); ?></label>
				<input type="text" id="ss_ag_wl_app_name" class="regular-text" value="<?php echo esc_attr( (string) ( $sheetsync_dash_br['app_name'] ?? '' ) ); ?>" placeholder="SheetSync" <?php disabled( ! $sheetsync_can_brand ); ?> />
				<label for="ss_ag_wl_logo"><?php esc_html_e( 'Logo URL', 'sheetsync-for-woocommerce' ); ?></label>
				<input type="url" id="ss_ag_wl_logo" class="large-text" value="<?php echo esc_attr( (string) ( $sheetsync_dash_br['logo_url'] ?? '' ) ); ?>" <?php disabled( ! $sheetsync_can_brand ); ?> />
				<div class="ss-agency-color-row">
					<label for="ss_ag_wl_primary"><?php esc_html_e( 'Primary color', 'sheetsync-for-woocommerce' ); ?></label>
					<input type="color" id="ss_ag_wl_primary" value="<?php echo esc_attr( (string) ( $sheetsync_dash_br['primary_color'] ?? '#6c63ff' ) ); ?>" <?php disabled( ! $sheetsync_can_brand ); ?> />
					<label for="ss_ag_wl_accent"><?php esc_html_e( 'Accent color', 'sheetsync-for-woocommerce' ); ?></label>
					<input type="color" id="ss_ag_wl_accent" value="<?php echo esc_attr( (string) ( $sheetsync_dash_br['accent_color'] ?? '#22d3a5' ) ); ?>" <?php disabled( ! $sheetsync_can_brand ); ?> />
				</div>
				<label class="ss-agency-check">
					<input type="checkbox" id="ss_ag_wl_hide_pro" <?php checked( ! empty( $sheetsync_dash_br['hide_pro_badge'] ) ); ?> <?php disabled( ! $sheetsync_can_brand ); ?> />
					<?php esc_html_e( 'Hide PRO badge in Store Reports', 'sheetsync-for-woocommerce' ); ?>
				</label>
				<?php else : ?>
				<p class="description"><?php esc_html_e( 'Store Reports white-label requires SheetSync Pro.', 'sheetsync-for-woocommerce' ); ?></p>
				<?php endif; ?>

				<?php if ( $sheetsync_can_brand ) : ?>
				<p class="ss-agency-save-row">
					<button type="button" class="button button-primary" id="ss_ag_save_branding"><?php esc_html_e( 'Save branding', 'sheetsync-for-woocommerce' ); ?></button>
					<span id="ss_ag_branding_result" class="ss-agency-inline-result" aria-live="polite"></span>
				</p>
				<?php endif; ?>
			</div>

			<div class="ss-agency-branding-preview" id="ss_ag_branding_preview"
				style="--ss-wl-primary:<?php echo esc_attr( (string) ( $sheetsync_dash_br['primary_color'] ?? '#6c63ff' ) ); ?>;--ss-wl-accent:<?php echo esc_attr( (string) ( $sheetsync_dash_br['accent_color'] ?? '#22d3a5' ) ); ?>;">
				<span class="ss-agency-preview-label"><?php esc_html_e( 'Preview', 'sheetsync-for-woocommerce' ); ?></span>
				<div class="ss-agency-preview-card">
					<?php if ( ! empty( $sheetsync_brand['preview_logo'] ) ) : ?>
						<img src="<?php echo esc_url( (string) $sheetsync_brand['preview_logo'] ); ?>" alt="" class="ss-agency-preview-logo" id="ss_ag_preview_logo" />
					<?php endif; ?>
					<strong id="ss_ag_preview_title"><?php echo esc_html( (string) ( $sheetsync_brand['preview_title'] ?? 'SheetSync' ) ); ?></strong>
					<span class="ss-agency-preview-bar"></span>
					<span class="ss-agency-preview-pill"><?php esc_html_e( 'Store Reports', 'sheetsync-for-woocommerce' ); ?></span>
				</div>
			</div>
		</div>
	</div>

	<div class="sheetsync-card ss-agency-section" id="ss-agency-roles">
		<h3><?php esc_html_e( 'Role permission matrix', 'sheetsync-for-woocommerce' ); ?></h3>
		<p class="description"><?php esc_html_e( 'Control which WordPress roles can open each Store Reports tab. Administrators always have full access.', 'sheetsync-for-woocommerce' ); ?></p>

		<?php if ( ! $sheetsync_is_pro ) : ?>
		<p class="description"><?php esc_html_e( 'Store Reports role access requires SheetSync Pro.', 'sheetsync-for-woocommerce' ); ?></p>
		<?php elseif ( empty( $sheetsync_role_cols ) ) : ?>
		<p class="description"><?php esc_html_e( 'No roles found.', 'sheetsync-for-woocommerce' ); ?></p>
		<?php else : ?>
		<div class="ss-agency-matrix-wrap">
			<table class="widefat ss-agency-matrix" id="ss_ag_role_matrix">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Dashboard', 'sheetsync-for-woocommerce' ); ?></th>
						<?php foreach ( $sheetsync_role_cols as $sheetsync_role_col ) : ?>
						<th class="ss-agency-matrix-role" title="<?php echo esc_attr( (string) $sheetsync_role_col['slug'] ); ?>">
							<?php echo esc_html( (string) $sheetsync_role_col['label'] ); ?>
						</th>
						<?php endforeach; ?>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $sheetsync_role_rows as $sheetsync_dash_row ) : ?>
					<tr data-setting-key="<?php echo esc_attr( (string) $sheetsync_dash_row['setting_key'] ); ?>">
						<th scope="row"><?php echo esc_html( (string) $sheetsync_dash_row['label'] ); ?></th>
						<?php
						$sheetsync_cells = is_array( $sheetsync_dash_row['roles'] ?? null ) ? $sheetsync_dash_row['roles'] : array();
						foreach ( $sheetsync_role_cols as $sheetsync_role_col ) :
							$sheetsync_slug = (string) $sheetsync_role_col['slug'];
							$sheetsync_on   = ! empty( $sheetsync_cells[ $sheetsync_slug ] );
							?>
						<td class="ss-agency-matrix-cell">
							<input type="checkbox"
								class="ss-ag-role-cell"
								data-role="<?php echo esc_attr( $sheetsync_slug ); ?>"
								<?php checked( $sheetsync_on ); ?>
								<?php disabled( 'administrator' === $sheetsync_slug ); ?> />
						</td>
						<?php endforeach; ?>
					</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<p class="ss-agency-save-row">
			<button type="button" class="button button-primary" id="ss_ag_save_roles"><?php esc_html_e( 'Save permissions', 'sheetsync-for-woocommerce' ); ?></button>
			<span id="ss_ag_roles_result" class="ss-agency-inline-result" aria-live="polite"></span>
		</p>
		<?php endif; ?>
	</div>

	<div class="sheetsync-card ss-agency-section" id="ss-agency-health">
		<h3>
			<?php esc_html_e( 'Connection health', 'sheetsync-for-woocommerce' ); ?>
			<?php if ( ! empty( $sheetsync_health['total'] ) ) : ?>
			<span class="ss-status-badge ss-agency-health-badge">
				<?php
				printf(
					/* translators: 1: healthy count, 2: total */
					esc_html__( '%1$d / %2$d ready', 'sheetsync-for-woocommerce' ),
					(int) ( $sheetsync_health['healthy'] ?? 0 ),
					(int) ( $sheetsync_health['total'] ?? 0 )
				);
				?>
			</span>
			<?php endif; ?>
		</h3>
		<p class="description"><?php esc_html_e( 'Per-connection checklist — fix warnings before they become sync failures.', 'sheetsync-for-woocommerce' ); ?></p>

		<?php if ( empty( $sheetsync_health_rows ) ) : ?>
		<p class="description"><?php esc_html_e( 'No connections yet.', 'sheetsync-for-woocommerce' ); ?></p>
		<p><a href="<?php echo esc_url( admin_url( 'admin.php?page=sheetsync&sheetsync_action=new' ) ); ?>" class="button button-primary"><?php esc_html_e( 'Add connection', 'sheetsync-for-woocommerce' ); ?></a></p>
		<?php else : ?>
		<table class="widefat striped ss-agency-health-table">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Connection', 'sheetsync-for-woocommerce' ); ?></th>
					<th><?php esc_html_e( 'Health', 'sheetsync-for-woocommerce' ); ?></th>
					<th><?php esc_html_e( 'Last sync', 'sheetsync-for-woocommerce' ); ?></th>
					<th><?php esc_html_e( 'Actions', 'sheetsync-for-woocommerce' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $sheetsync_health_rows as $sheetsync_hrow ) : ?>
				<tr class="ss-agency-health-row ss-agency-severity-<?php echo esc_attr( (string) ( $sheetsync_hrow['severity'] ?? 'ok' ) ); ?>">
					<td>
						<strong><?php echo esc_html( $sheetsync_hrow['name'] ?: __( '(Unnamed)', 'sheetsync-for-woocommerce' ) ); ?></strong><br>
						<span class="description"><?php echo esc_html( (string) ( $sheetsync_hrow['type'] ?? '' ) ); ?></span>
					</td>
					<td>
						<?php if ( empty( $sheetsync_hrow['issues'] ) ) : ?>
							<span class="ss-agency-health-ok">✓ <?php esc_html_e( 'Ready', 'sheetsync-for-woocommerce' ); ?></span>
						<?php else : ?>
							<?php foreach ( (array) $sheetsync_hrow['issues'] as $sheetsync_issue ) : ?>
								<span class="ss-agency-health-issue ss-agency-issue-<?php echo esc_attr( (string) ( $sheetsync_issue['severity'] ?? 'info' ) ); ?>">
									<?php echo esc_html( (string) ( $sheetsync_issue['label'] ?? '' ) ); ?>
								</span>
							<?php endforeach; ?>
						<?php endif; ?>
					</td>
					<td><?php echo ! empty( $sheetsync_hrow['last_sync_at'] ) ? esc_html( (string) $sheetsync_hrow['last_sync_at'] ) : '—'; ?></td>
					<td class="ss-agency-actions-cell">
						<a href="<?php echo esc_url( (string) $sheetsync_hrow['sync_tab_url'] ); ?>" class="button button-small"><?php esc_html_e( 'Sync tab', 'sheetsync-for-woocommerce' ); ?></a>
						<?php if ( ! empty( $sheetsync_hrow['sheet_url'] ) ) : ?>
						<a href="<?php echo esc_url( (string) $sheetsync_hrow['sheet_url'] ); ?>" class="button button-small" target="_blank" rel="noopener"><?php esc_html_e( 'Open sheet', 'sheetsync-for-woocommerce' ); ?></a>
						<?php endif; ?>
					</td>
				</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<?php endif; ?>
	</div>

	<div class="sheetsync-card ss-agency-section" id="ss-agency-activity">
		<h3><?php esc_html_e( 'Activity feed', 'sheetsync-for-woocommerce' ); ?></h3>
		<p class="description"><?php esc_html_e( 'Recent sync activity across all connections — plain-language summaries.', 'sheetsync-for-woocommerce' ); ?></p>

		<?php if ( empty( $sheetsync_activity ) ) : ?>
		<div class="ss-empty-state ss-agency-activity-empty">
			<p><?php esc_html_e( 'After your first sync, you will see a plain-English activity feed here.', 'sheetsync-for-woocommerce' ); ?></p>
			<p><a href="<?php echo esc_url( admin_url( 'admin.php?page=sheetsync-logs' ) ); ?>" class="button"><?php esc_html_e( 'Open Sync Logs', 'sheetsync-for-woocommerce' ); ?></a></p>
		</div>
		<?php else : ?>
		<ul class="ss-agency-activity-feed">
			<?php foreach ( $sheetsync_activity as $sheetsync_act ) : ?>
			<li class="ss-agency-activity-item ss-agency-activity-<?php echo esc_attr( (string) ( $sheetsync_act['status'] ?? '' ) ); ?>">
				<div class="ss-agency-activity-meta">
					<span class="ss-agency-activity-time"><?php echo esc_html( (string) ( $sheetsync_act['time_ago'] ?? '' ) ); ?></span>
					<span class="ss-agency-activity-conn"><?php echo esc_html( (string) ( $sheetsync_act['connection_name'] ?? '' ) ); ?></span>
					<span class="ss-log-status ss-log-<?php echo esc_attr( (string) ( $sheetsync_act['status'] ?? '' ) ); ?>"><?php echo esc_html( (string) ( $sheetsync_act['status_label'] ?? '' ) ); ?></span>
				</div>
				<p class="ss-agency-activity-msg"><?php echo esc_html( (string) ( $sheetsync_act['message'] ?? '' ) ); ?></p>
				<p class="description ss-agency-activity-stats">
					<?php
					printf(
						/* translators: 1: category label, 2: updated count, 3: failed count */
						esc_html__( '%1$s · Updated: %2$d · Failed: %3$d', 'sheetsync-for-woocommerce' ),
						esc_html( (string) ( $sheetsync_act['category_label'] ?? '' ) ),
						(int) ( $sheetsync_act['rows_ok'] ?? 0 ),
						(int) ( $sheetsync_act['rows_errored'] ?? 0 )
					);
					?>
				</p>
				<?php if ( ! empty( $sheetsync_act['sync_tab_url'] ) ) : ?>
				<a href="<?php echo esc_url( (string) $sheetsync_act['sync_tab_url'] ); ?>" class="ss-agency-activity-link"><?php esc_html_e( 'Open connection', 'sheetsync-for-woocommerce' ); ?></a>
				<?php endif; ?>
			</li>
			<?php endforeach; ?>
		</ul>
		<p><a href="<?php echo esc_url( admin_url( 'admin.php?page=sheetsync-logs' ) ); ?>" class="button"><?php esc_html_e( 'View all logs', 'sheetsync-for-woocommerce' ); ?></a></p>
		<?php endif; ?>
	</div>

	<div class="sheetsync-card ss-agency-section" id="ss-agency-templates">
		<h3><?php esc_html_e( 'Template gallery', 'sheetsync-for-woocommerce' ); ?></h3>
		<p class="description"><?php esc_html_e( 'Recommended starting points for common sheet workflows.', 'sheetsync-for-woocommerce' ); ?></p>

		<div class="ss-agency-template-grid">
			<?php foreach ( $sheetsync_templates as $sheetsync_tpl ) : ?>
			<div class="ss-agency-template-card">
				<?php if ( ! empty( $sheetsync_tpl['badge'] ) ) : ?>
					<span class="ss-agency-template-badge"><?php echo esc_html( (string) $sheetsync_tpl['badge'] ); ?></span>
				<?php endif; ?>
				<span class="dashicons dashicons-<?php echo esc_attr( (string) ( $sheetsync_tpl['icon'] ?? 'admin-generic' ) ); ?>" aria-hidden="true"></span>
				<h4><?php echo esc_html( (string) ( $sheetsync_tpl['title'] ?? '' ) ); ?></h4>
				<p class="description"><?php echo esc_html( (string) ( $sheetsync_tpl['description'] ?? '' ) ); ?></p>
				<p class="ss-agency-template-actions">
					<a href="<?php echo esc_url( (string) ( $sheetsync_tpl['cta_url'] ?? '#' ) ); ?>" class="button button-primary"><?php echo esc_html( (string) ( $sheetsync_tpl['cta_label'] ?? '' ) ); ?></a>
					<?php if ( ! empty( $sheetsync_tpl['secondary_url'] ) ) : ?>
					<a href="<?php echo esc_url( (string) $sheetsync_tpl['secondary_url'] ); ?>" class="button"><?php echo esc_html( (string) ( $sheetsync_tpl['secondary_label'] ?? '' ) ); ?></a>
					<?php endif; ?>
				</p>
			</div>
			<?php endforeach; ?>
		</div>
	</div>

	<div class="sheetsync-card ss-agency-section" id="ss-agency-mobile">
		<h3><?php esc_html_e( 'Mobile & PWA', 'sheetsync-for-woocommerce' ); ?></h3>
		<?php if ( ! $sheetsync_is_pro ) : ?>
		<p class="description"><?php esc_html_e( 'The mobile Store Reports widget requires SheetSync Pro.', 'sheetsync-for-woocommerce' ); ?></p>
		<?php else : ?>
		<p class="description"><?php esc_html_e( 'Add Store Reports to your tablet home screen for quick sales and inventory snapshots on the shop floor.', 'sheetsync-for-woocommerce' ); ?></p>
		<div class="ss-agency-pwa-promo">
			<ol class="ss-agency-pwa-steps">
				<li><?php esc_html_e( 'Open Store Reports on your tablet or phone.', 'sheetsync-for-woocommerce' ); ?></li>
				<li><?php esc_html_e( 'Tap the browser menu → Add to Home Screen (or Install app).', 'sheetsync-for-woocommerce' ); ?></li>
				<li><?php esc_html_e( 'Launch the icon anytime for a full-screen dashboard.', 'sheetsync-for-woocommerce' ); ?></li>
			</ol>
			<p class="ss-agency-pwa-actions">
				<a href="<?php echo esc_url( (string) ( $sheetsync_pwa['pwa_url'] ?? home_url( '/sheetsync-pwa/' ) ) ); ?>" class="button button-primary" target="_blank" rel="noopener" <?php echo empty( $sheetsync_pwa['enabled'] ) ? 'aria-disabled="true"' : ''; ?>>
					<?php esc_html_e( 'Open Mobile Widget', 'sheetsync-for-woocommerce' ); ?>
				</a>
				<a href="<?php echo esc_url( (string) ( $sheetsync_pwa['dashboard_url'] ?? admin_url( 'admin.php?page=sheetsync-dashboards' ) ) ); ?>" class="button">
					<?php esc_html_e( 'Store Reports settings', 'sheetsync-for-woocommerce' ); ?>
				</a>
			</p>
			<label class="ss-agency-check">
				<input type="checkbox" id="ss_ag_pwa_enabled" <?php checked( ! empty( $sheetsync_pwa['enabled'] ) ); ?> <?php disabled( ! $sheetsync_can_brand ); ?> />
				<?php esc_html_e( 'Enable mobile PWA snapshot', 'sheetsync-for-woocommerce' ); ?>
			</label>
		</div>
		<p class="description ss-agency-mobile-hint">
			<?php esc_html_e( 'On connection pages, a sticky Sync bar appears on small screens when you open the Sync tab.', 'sheetsync-for-woocommerce' ); ?>
		</p>
		<?php endif; ?>
	</div>
</div>
