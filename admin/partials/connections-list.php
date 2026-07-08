<?php
defined( 'ABSPATH' ) || exit;

$sheetsync_conn_count   = count( $connections );
$sheetsync_can_add_more = true;
$sheetsync_home         = function_exists( 'sheetsync_get_home_dashboard_summary' )
    ? sheetsync_get_home_dashboard_summary( $connections )
    : array();
$sheetsync_home_action  = is_array( $sheetsync_home['next_action'] ?? null ) ? $sheetsync_home['next_action'] : null;
$sheetsync_show_setup_checklist = isset( $percent ) && (int) $percent < 100
    && ( empty( $sheetsync_home_action ) || 'setup' !== ( $sheetsync_home_action['type'] ?? '' ) );
?>

<div class="sheetsync-wrap">

    <?php require __DIR__ . '/header.php'; ?>

    <?php
    $sheetsync_wizard_done_id = isset( $_GET['wizard_done'] ) ? absint( wp_unslash( $_GET['wizard_done'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    $sheetsync_wizard_done_conn = isset( $_GET['connection_id'] ) ? absint( wp_unslash( $_GET['connection_id'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    if ( $sheetsync_wizard_done_id ) :
        ?>
        <div class="notice notice-success is-dismissible sheetsync-card ss-wizard-done-notice">
            <p>
                <strong><?php esc_html_e( 'Setup wizard complete!', 'sheetsync-for-woocommerce' ); ?></strong>
                <?php esc_html_e( 'Your connection is ready. Use Run saved sync on the card below — open Connection settings only when you need mapping or advanced options.', 'sheetsync-for-woocommerce' ); ?>
                <?php if ( $sheetsync_wizard_done_conn ) : ?>
                    <a href="<?php echo esc_url( admin_url( 'admin.php?page=sheetsync-logs&connection_id=' . $sheetsync_wizard_done_conn ) ); ?>">
                        <?php esc_html_e( 'View sync logs', 'sheetsync-for-woocommerce' ); ?>
                    </a>
                <?php endif; ?>
            </p>
        </div>
    <?php endif; ?>

    <?php require __DIR__ . '/fragments/home-status-strip.php'; ?>

    <?php require __DIR__ . '/fragments/home-next-action.php'; ?>

    <?php if ( $sheetsync_show_setup_checklist ) : ?>
    <div class="sheetsync-card ss-setup-progress-card">
        <div class="ss-setup-progress-header">
            <h2 class="ss-card-title-flush"><?php esc_html_e( 'Setup checklist', 'sheetsync-for-woocommerce' ); ?></h2>
            <span class="ss-setup-progress-pct"><?php echo esc_html( (string) (int) $percent ); ?>%</span>
        </div>
        <div class="ss-setup-progress-bar" role="progressbar"
             aria-valuenow="<?php echo esc_attr( (string) (int) $percent ); ?>"
             aria-valuemin="0" aria-valuemax="100">
            <div class="ss-setup-progress-fill" style="width:<?php echo esc_attr( (string) (int) $percent ); ?>%;"></div>
        </div>
        <?php if ( ! empty( $steps ) && ! empty( $progress ) ) : ?>
        <ul class="ss-setup-steps-list">
            <?php foreach ( $steps as $sheetsync_step ) :
                $sheetsync_step_done = ! empty( $progress[ $sheetsync_step['key'] ] );
                ?>
                <li class="ss-setup-step <?php echo $sheetsync_step_done ? 'is-done' : 'is-pending'; ?><?php echo ! empty( $sheetsync_step['optional'] ) ? ' is-optional' : ''; ?>">
                    <span class="ss-setup-step-icon" aria-hidden="true"><?php echo $sheetsync_step_done ? '✓' : '○'; ?></span>
                    <?php echo esc_html( $sheetsync_step['label'] ); ?>
                    <?php if ( ! empty( $sheetsync_step['optional'] ) ) : ?>
                        <em class="ss-setup-optional-tag"><?php esc_html_e( 'optional', 'sheetsync-for-woocommerce' ); ?></em>
                    <?php endif; ?>
                </li>
            <?php endforeach; ?>
        </ul>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <?php
    if ( function_exists( 'sheetsync_setup_health_all_ok' ) && ! sheetsync_setup_health_all_ok() ) :
        ?>
    <details class="sheetsync-card ss-health-lights-card ss-home-health-details">
        <summary class="ss-home-health-summary">
            <span class="dashicons dashicons-heart" aria-hidden="true"></span>
            <?php esc_html_e( 'Setup health details', 'sheetsync-for-woocommerce' ); ?>
        </summary>
        <?php
        $sheetsync_lights_title   = __( 'Setup health', 'sheetsync-for-woocommerce' );
        $sheetsync_lights_compact = true;
        require __DIR__ . '/fragments/setup-health-lights.php';
        ?>
    </details>
    <?php endif; ?>

    <div class="sheetsync-card">
        <div class="ss-card-header-row">
            <h2 class="ss-card-title-inline"><?php esc_html_e( 'Sheet Connections', 'sheetsync-for-woocommerce' ); ?></h2>

            <?php if ( $sheetsync_can_add_more ) : ?>
                <a href="<?php echo esc_url( admin_url( 'admin.php?page=sheetsync&sheetsync_action=new' ) ); ?>"
                   class="button button-primary">
                    + <?php esc_html_e( 'Add Connection', 'sheetsync-for-woocommerce' ); ?>
                </a>
                <?php if ( function_exists( 'sheetsync_is_pro' ) && sheetsync_is_pro() ) : ?>
                <a href="<?php echo esc_url( admin_url( 'admin.php?page=sheetsync-order-workflow' ) ); ?>"
                   class="button">
                    <?php esc_html_e( 'Order Workflow', 'sheetsync-for-woocommerce' ); ?>
                </a>
                <?php endif; ?>
            <?php else : ?>
                
            <?php endif; ?>
        </div>

        
    </div>

    <?php
    $sheetsync_as_health = function_exists( 'sheetsync_get_action_scheduler_health' )
        ? sheetsync_get_action_scheduler_health()
        : array( 'ok' => true );
    $sheetsync_gate_threshold = function_exists( 'sheetsync_large_sync_gate_threshold' )
        ? sheetsync_large_sync_gate_threshold()
        : 200;
    $sheetsync_external_cron_threshold = function_exists( 'sheetsync_large_catalog_external_cron_threshold' )
        ? sheetsync_large_catalog_external_cron_threshold()
        : 10000;
    $sheetsync_max_catalog_rows = function_exists( 'sheetsync_max_active_connection_row_estimate' )
        ? sheetsync_max_active_connection_row_estimate()
        : 0;
    $sheetsync_external_cron_enabled = function_exists( 'sheetsync_external_cron_enabled' )
        && sheetsync_external_cron_enabled();
    if ( $sheetsync_max_catalog_rows >= $sheetsync_external_cron_threshold && ! $sheetsync_external_cron_enabled ) : ?>
    <div class="notice notice-error inline sheetsync-card ss-notice-error ss-large-catalog-cron-hint">
        <p>
            <span class="dashicons dashicons-warning"></span>
            <?php
            printf(
                /* translators: 1: largest catalog row estimate, 2: minimum rows requiring Background Cron */
                esc_html__( 'Your largest connection has ~%1$s rows. Background Cron is required before syncing catalogs with %2$s+ rows.', 'sheetsync-for-woocommerce' ),
                number_format_i18n( (int) $sheetsync_max_catalog_rows ),
                number_format_i18n( (int) $sheetsync_external_cron_threshold )
            );
            ?>
            <a class="button button-primary" style="margin-left:8px;"
               href="<?php echo esc_url( admin_url( 'admin.php?page=sheetsync-settings#tab-settings-cron' ) ); ?>">
                <?php esc_html_e( 'Set up Background Cron', 'sheetsync-for-woocommerce' ); ?>
            </a>
        </p>
    </div>
    <?php endif;
    if ( ! ( function_exists( 'sheetsync_background_queue_can_run_large_sync' )
        ? sheetsync_background_queue_can_run_large_sync( $sheetsync_max_catalog_rows )
        : ( $sheetsync_as_health['ok'] ?? true ) ) ) : ?>
    <div class="notice notice-warning inline sheetsync-card ss-notice-warning ss-large-catalog-site-hint">
        <p>
            <span class="dashicons dashicons-warning"></span>
            <?php echo esc_html( (string) ( $sheetsync_as_health['message'] ?? '' ) ); ?>
            <?php
            printf(
                ' %s',
                esc_html(
                    function_exists( 'sheetsync_allow_degraded_large_sync_without_queue' )
                    && sheetsync_allow_degraded_large_sync_without_queue()
                        ? sprintf(
                            /* translators: %d: minimum row count for soft gate */
                            __( 'Catalogs with %d+ rows: fix Scheduled Actions or enable Background Cron first, or use Slow sync on the connection page and keep your browser tab open.', 'sheetsync-for-woocommerce' ),
                            (int) $sheetsync_gate_threshold
                        )
                        : sprintf(
                            /* translators: %d: minimum row count for hard gate */
                            __( 'Catalogs with %d+ rows cannot sync until Scheduled Actions is healthy or Background Cron is enabled.', 'sheetsync-for-woocommerce' ),
                            (int) $sheetsync_gate_threshold
                        )
                )
            );
            ?>
            <a href="<?php echo esc_url( (string) ( $sheetsync_as_health['tools_url'] ?? admin_url( 'admin.php?page=wc-status&tab=action-scheduler' ) ) ); ?>">
                <?php esc_html_e( 'Fix scheduled actions', 'sheetsync-for-woocommerce' ); ?>
            </a>
            ·
            <a href="<?php echo esc_url( admin_url( 'admin.php?page=sheetsync-settings#tab-settings-cron' ) ); ?>">
                <?php esc_html_e( 'Background Cron', 'sheetsync-for-woocommerce' ); ?>
            </a>
        </p>
    </div>
    <?php endif; ?>

    <?php
    $sheetsync_wizard_done = function_exists( 'sheetsync_wizard_is_complete' ) && sheetsync_wizard_is_complete();
    if ( ! $sheetsync_wizard_done ) :
        ?>
    <div class="sheetsync-card ss-welcome-wizard ss-accent-card">
        <h2 class="ss-card-title-flush"><?php esc_html_e( 'New to SheetSync?', 'sheetsync-for-woocommerce' ); ?></h2>
        <p><?php esc_html_e( 'Follow our guided setup wizard to connect Google, share your sheet, and run your first sync in about 5–10 minutes.', 'sheetsync-for-woocommerce' ); ?></p>
        <p>
            <a href="<?php echo esc_url( admin_url( 'admin.php?page=sheetsync-setup' ) ); ?>" class="button button-primary button-hero">
                <?php esc_html_e( 'Start Setup Wizard', 'sheetsync-for-woocommerce' ); ?> →
            </a>
            <a href="<?php echo esc_url( admin_url( 'admin.php?page=sheetsync&sheetsync_action=new' ) ); ?>" class="button ss-btn-spaced">
                <?php esc_html_e( 'Manual setup', 'sheetsync-for-woocommerce' ); ?>
            </a>
        </p>
    </div>
    <?php else : ?>
    <details class="sheetsync-card ss-welcome-wizard ss-accent-card ss-workflow-details">
        <summary class="ss-workflow-details-summary">
            <h2 class="ss-card-title-flush"><?php esc_html_e( 'How SheetSync works', 'sheetsync-for-woocommerce' ); ?></h2>
            <span class="description"><?php esc_html_e( 'Quick reference for sync directions', 'sheetsync-for-woocommerce' ); ?></span>
        </summary>
        <div class="ss-workflow-grid">
            <div>
                <h3><?php esc_html_e( 'Sheet → WooCommerce', 'sheetsync-for-woocommerce' ); ?></h3>
                <ol class="ss-workflow-steps">
                    <li><?php esc_html_e( 'Set direction: Sheet → WooCommerce', 'sheetsync-for-woocommerce' ); ?></li>
                    <li><?php esc_html_e( 'Set up sheet template → Check sheet → Sync now', 'sheetsync-for-woocommerce' ); ?></li>
                    <li><?php esc_html_e( 'Daily: Apply changes from Google Sheet', 'sheetsync-for-woocommerce' ); ?></li>
                </ol>
            </div>
            <div>
                <h3><?php esc_html_e( 'WooCommerce → Sheet', 'sheetsync-for-woocommerce' ); ?></h3>
                <ol class="ss-workflow-steps">
                    <li><?php esc_html_e( 'Set direction: WooCommerce → Sheet', 'sheetsync-for-woocommerce' ); ?></li>
                    <li><?php esc_html_e( 'Field mapping → Sync now (first run publishes catalog)', 'sheetsync-for-woocommerce' ); ?></li>
                    <li><?php esc_html_e( 'Large stores: watch the progress bar on the Sync tab', 'sheetsync-for-woocommerce' ); ?></li>
                </ol>
            </div>
            <div>
                <h3><?php esc_html_e( 'Both ways', 'sheetsync-for-woocommerce' ); ?></h3>
                <ol class="ss-workflow-steps">
                    <li><?php esc_html_e( 'First: Publish catalog to sheet (links each row)', 'sheetsync-for-woocommerce' ); ?></li>
                    <li><?php esc_html_e( 'Edit sheet or store → Sync now', 'sheetsync-for-woocommerce' ); ?></li>
                    <li><?php esc_html_e( 'Optional: turn on Automatic sync on the Sync tab', 'sheetsync-for-woocommerce' ); ?></li>
                </ol>
            </div>
        </div>
        <p class="description ss-workflow-reports-note">
            <?php esc_html_e( 'Manage automatic sync, off-peak publish, and cron in one place.', 'sheetsync-for-woocommerce' ); ?>
            <a href="<?php echo esc_url( admin_url( 'admin.php?page=sheetsync-automation' ) ); ?>"><?php esc_html_e( 'Automation Hub', 'sheetsync-for-woocommerce' ); ?></a>
            <?php if ( function_exists( 'sheetsync_is_pro' ) && sheetsync_is_pro() ) : ?>
            ·
            <a href="<?php echo esc_url( admin_url( 'admin.php?page=sheetsync-order-workflow' ) ); ?>"><?php esc_html_e( 'Order Workflow Assistant', 'sheetsync-for-woocommerce' ); ?></a>
            ·
            <?php esc_html_e( 'Store Reports are separate from sheet sync.', 'sheetsync-for-woocommerce' ); ?>
            <a href="<?php echo esc_url( admin_url( 'admin.php?page=sheetsync-dashboards' ) ); ?>"><?php esc_html_e( 'Open Store Reports', 'sheetsync-for-woocommerce' ); ?></a>
            <?php endif; ?>
        </p>
    </details>
    <?php endif; ?>

    <?php if ( empty( $connections ) ) : ?>
        <div class="sheetsync-card ss-empty-state">
            <span class="dashicons dashicons-table-col-after"></span>
            <h3><?php esc_html_e( 'No connections yet', 'sheetsync-for-woocommerce' ); ?></h3>
            <p><?php esc_html_e( 'Connect a Google Sheet to start syncing your WooCommerce products.', 'sheetsync-for-woocommerce' ); ?></p>
            <?php if ( ! $sheetsync_wizard_done ) : ?>
            <a href="<?php echo esc_url( admin_url( 'admin.php?page=sheetsync-setup' ) ); ?>"
               class="button button-primary button-hero">
                <?php esc_html_e( 'Start Setup Wizard', 'sheetsync-for-woocommerce' ); ?>
            </a>
            <?php else : ?>
            <a href="<?php echo esc_url( admin_url( 'admin.php?page=sheetsync&sheetsync_action=new' ) ); ?>"
               class="button button-primary button-hero">
                <?php esc_html_e( 'Add Your First Connection', 'sheetsync-for-woocommerce' ); ?>
            </a>
            <?php endif; ?>
        </div>
    <?php else : ?>
        <div class="sheetsync-connections-grid">
            <?php foreach ( $connections as $sheetsync_conn ) :
                $sheetsync_list_is_orders = SheetSync_Sync_Engine::is_orders_type( $sheetsync_conn->connection_type ?? 'products' );
                $sheetsync_list_mapped    = ( ! $sheetsync_list_is_orders && class_exists( 'SheetSync_Product_Map_Repository', false ) )
                    ? ( new SheetSync_Product_Map_Repository() )->count_for_connection( (int) $sheetsync_conn->id )
                    : 0;
                $sheetsync_sync_tab_url   = admin_url(
                    'admin.php?page=sheetsync&sheetsync_action=edit&connection_id=' . (int) $sheetsync_conn->id
                ) . '#tab-sync';
                $sheetsync_list_auto_on   = function_exists( 'sheetsync_is_automatic_sync_enabled' )
                    && sheetsync_is_automatic_sync_enabled( (int) $sheetsync_conn->id );
                $sheetsync_list_sheet_url = ! empty( $sheetsync_conn->spreadsheet_id )
                    ? 'https://docs.google.com/spreadsheets/d/' . rawurlencode( (string) $sheetsync_conn->spreadsheet_id ) . '/edit'
                    : '';
                ?>
                <div class="sheetsync-connection-card">
                    <p class="ss-conn-name">
                        <?php echo esc_html( $sheetsync_conn->name ?: __( '(Unnamed Connection)', 'sheetsync-for-woocommerce' ) ); ?>
                        <span class="ss-status-badge ss-status-<?php echo esc_attr( $sheetsync_conn->status ); ?>">
                            <?php echo esc_html( $sheetsync_conn->status ); ?>
                        </span>
                        <?php if ( function_exists( 'sheetsync_is_pro' ) && sheetsync_is_pro() ) : ?>
                        <span class="ss-conn-chip <?php echo $sheetsync_list_auto_on ? 'is-on' : 'is-off'; ?>"
                              title="<?php echo esc_attr( $sheetsync_list_auto_on ? __( 'Automatic sync is on', 'sheetsync-for-woocommerce' ) : __( 'Automatic sync is off', 'sheetsync-for-woocommerce' ) ); ?>">
                            <?php echo $sheetsync_list_auto_on
                                ? esc_html__( 'Auto-sync on', 'sheetsync-for-woocommerce' )
                                : esc_html__( 'Manual sync', 'sheetsync-for-woocommerce' ); ?>
                        </span>
                        <?php endif; ?>
                    </p>
                    <div class="ss-conn-meta">
                        <strong><?php esc_html_e( 'Sheet:', 'sheetsync-for-woocommerce' ); ?></strong>
                        <?php echo esc_html( $sheetsync_conn->sheet_name ); ?><br>

                        <strong><?php esc_html_e( 'Type:', 'sheetsync-for-woocommerce' ); ?></strong>
                        <?php
                        $sheetsync_type_labels = array(
                            'products'          => __( 'Products', 'sheetsync-for-woocommerce' ),
                            'orders'            => __( 'Orders (All)', 'sheetsync-for-woocommerce' ),
                            'orders_pending'    => __( 'Orders: Pending Payment', 'sheetsync-for-woocommerce' ),
                            'orders_processing' => __( 'Orders: Processing', 'sheetsync-for-woocommerce' ),
                            'orders_on-hold'    => __( 'Orders: On Hold', 'sheetsync-for-woocommerce' ),
                            'orders_completed'  => __( 'Orders: Completed', 'sheetsync-for-woocommerce' ),
                            'orders_cancelled'  => __( 'Orders: Cancelled', 'sheetsync-for-woocommerce' ),
                            'orders_refunded'   => __( 'Orders: Refunded', 'sheetsync-for-woocommerce' ),
                            'orders_failed'     => __( 'Orders: Failed', 'sheetsync-for-woocommerce' ),
                            'orders_draft'      => __( 'Orders: Draft', 'sheetsync-for-woocommerce' ),
                        );
                        echo esc_html( $sheetsync_type_labels[ $sheetsync_conn->connection_type ] ?? ucfirst( str_replace( '_', ' ', $sheetsync_conn->connection_type ) ) );
                        ?><br>

                        <strong><?php esc_html_e( 'Direction:', 'sheetsync-for-woocommerce' ); ?></strong>
                        <?php
                        $sheetsync_directions = array(
                            'sheets_to_wc' => 'Sheets → WooCommerce',
                            'wc_to_sheets' => 'WooCommerce → Sheets',
                            'two_way'      => 'Two-Way',
                        );
                        echo esc_html( $sheetsync_directions[ $sheetsync_conn->sync_direction ] ?? $sheetsync_conn->sync_direction );
                        ?><br>

                        <strong><?php esc_html_e( 'Sync Status:', 'sheetsync-for-woocommerce' ); ?></strong>
                        <span class="ss-conn-sync-status" data-conn-id="<?php echo esc_attr( (string) $sheetsync_conn->id ); ?>">
                        <?php
                        echo wp_kses_post(
                            function_exists( 'sheetsync_connection_sync_status_html' )
                                ? sheetsync_connection_sync_status_html( (int) $sheetsync_conn->id, $sheetsync_conn->last_sync_at ?? null )
                                : ( $sheetsync_conn->last_sync_at
                                    ? esc_html( human_time_diff( strtotime( $sheetsync_conn->last_sync_at ), time() ) . ' ago' )
                                    : '<em>' . esc_html__( 'Never synced', 'sheetsync-for-woocommerce' ) . '</em>' )
                        );
                        ?>
                        </span>
                        <?php if ( ! $sheetsync_list_is_orders && $sheetsync_list_mapped > 0 ) : ?>
                        <br>
                        <strong><?php esc_html_e( 'Linked:', 'sheetsync-for-woocommerce' ); ?></strong>
                        <?php
                        printf(
                            /* translators: %s: product count */
                            esc_html__( '%s products', 'sheetsync-for-woocommerce' ),
                            esc_html( number_format_i18n( $sheetsync_list_mapped ) )
                        );
                        ?>
                        <?php endif; ?>
                        <br>
                    </div>

                    <div class="ss-conn-actions">
                        <?php if ( $sheetsync_list_sheet_url ) : ?>
                        <a href="<?php echo esc_url( $sheetsync_list_sheet_url ); ?>"
                           class="button"
                           target="_blank" rel="noopener"
                           title="<?php esc_attr_e( 'Open this connection’s Google Sheet', 'sheetsync-for-woocommerce' ); ?>">
                            <span class="dashicons dashicons-media-spreadsheet"></span>
                            <?php esc_html_e( 'Open sheet', 'sheetsync-for-woocommerce' ); ?>
                        </a>
                        <?php endif; ?>

                        <button type="button" class="button button-primary ss-sync-btn ss-list-sync-btn"
                                data-connection-id="<?php echo esc_attr( $sheetsync_conn->id ); ?>"
                                title="<?php esc_attr_e( 'Runs sync using your saved intent and options on the Sync tab', 'sheetsync-for-woocommerce' ); ?>">
                            <span class="dashicons dashicons-update"></span>
                            <?php esc_html_e( 'Run saved sync', 'sheetsync-for-woocommerce' ); ?>
                        </button>

                        <a href="<?php echo esc_url( $sheetsync_sync_tab_url ); ?>"
                           class="button"
                           title="<?php esc_attr_e( 'Open sync options and intents', 'sheetsync-for-woocommerce' ); ?>">
                            <?php esc_html_e( 'Sync options', 'sheetsync-for-woocommerce' ); ?>
                        </a>

                        <a href="<?php echo esc_url( admin_url( "admin.php?page=sheetsync&sheetsync_action=edit&connection_id={$sheetsync_conn->id}" ) ); ?>"
                           class="button">
                            <?php esc_html_e( 'Edit', 'sheetsync-for-woocommerce' ); ?>
                        </a>

                        <a href="<?php echo esc_url( admin_url( "admin.php?page=sheetsync-logs&connection_id={$sheetsync_conn->id}" ) ); ?>"
                           class="button">
                            <?php esc_html_e( 'Logs', 'sheetsync-for-woocommerce' ); ?>
                        </a>

                        <?php if ( ! $sheetsync_list_is_orders ) : ?>
                        <a href="<?php echo esc_url( admin_url( 'admin.php?page=sheetsync-match-diagnostics&connection_id=' . (int) $sheetsync_conn->id ) ); ?>"
                           class="button"
                           title="<?php esc_attr_e( 'Check how sheet rows link to WooCommerce products', 'sheetsync-for-woocommerce' ); ?>">
                            <?php esc_html_e( 'Match diagnostics', 'sheetsync-for-woocommerce' ); ?>
                        </a>
                        <?php endif; ?>

                        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"
                              class="ss-delete-form ss-delete-form-inline">
                            <?php wp_nonce_field( 'sheetsync_delete_connection' ); ?>
                            <input type="hidden" name="action" value="sheetsync_delete_connection">
                            <input type="hidden" name="connection_id" value="<?php echo esc_attr( $sheetsync_conn->id ); ?>">
                            <button type="submit" class="button ss-btn-danger">
                                <?php esc_html_e( 'Delete', 'sheetsync-for-woocommerce' ); ?>
                            </button>
                        </form>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>