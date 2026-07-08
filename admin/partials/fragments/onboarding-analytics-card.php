<?php
defined( 'ABSPATH' ) || exit;

$sheetsync_wizard_analytics = function_exists( 'sheetsync_get_wizard_analytics_summary' )
    ? sheetsync_get_wizard_analytics_summary()
    : array( 'steps' => array(), 'wizard_complete' => 0, 'wizard_skip' => 0 );
$sheetsync_wizard_ab        = function_exists( 'sheetsync_get_wizard_ab_stats' )
    ? sheetsync_get_wizard_ab_stats()
    : array( 'a' => 0, 'b' => 0 );
$sheetsync_sync_tab_ab      = function_exists( 'sheetsync_get_sync_tab_ab_stats' )
    ? sheetsync_get_sync_tab_ab_stats()
    : array( 'a' => 0, 'b' => 0, 'sync_starts' => array( 'a' => 0, 'b' => 0 ) );
$sheetsync_nps_summary      = function_exists( 'sheetsync_get_nps_summary' )
    ? sheetsync_get_nps_summary()
    : array( 'count' => 0, 'average' => 0, 'nps_score' => 0 );
$sheetsync_wizard_labels    = array(
    1 => __( 'Google', 'sheetsync-for-woocommerce' ),
    2 => __( 'Sheet', 'sheetsync-for-woocommerce' ),
    3 => __( 'Direction', 'sheetsync-for-woocommerce' ),
    4 => __( 'Connection', 'sheetsync-for-woocommerce' ),
    5 => __( 'Mapping', 'sheetsync-for-woocommerce' ),
    6 => __( 'First sync', 'sheetsync-for-woocommerce' ),
    7 => __( 'Finish', 'sheetsync-for-woocommerce' ),
);
?>
<div class="sheetsync-card ss-onboarding-analytics-card" id="ss-onboarding-analytics">
    <h2><?php esc_html_e( 'Onboarding analytics', 'sheetsync-for-woocommerce' ); ?></h2>
    <p class="description"><?php esc_html_e( 'Wizard funnel drop-off, A/B tests, and in-app NPS — aggregated per site.', 'sheetsync-for-woocommerce' ); ?></p>

    <h3><?php esc_html_e( 'Setup wizard funnel', 'sheetsync-for-woocommerce' ); ?></h3>
    <table class="widefat striped ss-wizard-funnel-table" style="max-width:720px;">
        <thead>
            <tr>
                <th><?php esc_html_e( 'Step', 'sheetsync-for-woocommerce' ); ?></th>
                <th><?php esc_html_e( 'Views', 'sheetsync-for-woocommerce' ); ?></th>
                <th><?php esc_html_e( 'Completed', 'sheetsync-for-woocommerce' ); ?></th>
                <th><?php esc_html_e( 'Drop-off', 'sheetsync-for-woocommerce' ); ?></th>
                <th><?php esc_html_e( 'Rate', 'sheetsync-for-woocommerce' ); ?></th>
            </tr>
        </thead>
        <tbody>
            <?php for ( $sheetsync_i = 1; $sheetsync_i <= 7; ++$sheetsync_i ) :
                $sheetsync_step_data = is_array( $sheetsync_wizard_analytics['steps'][ $sheetsync_i ] ?? null )
                    ? $sheetsync_wizard_analytics['steps'][ $sheetsync_i ]
                    : array( 'views' => 0, 'completions' => 0, 'drop_off' => 0, 'completion_rate' => 0 );
                ?>
            <tr>
                <td><?php echo esc_html( (string) ( $sheetsync_wizard_labels[ $sheetsync_i ] ?? $sheetsync_i ) ); ?></td>
                <td><?php echo esc_html( (string) (int) ( $sheetsync_step_data['views'] ?? 0 ) ); ?></td>
                <td><?php echo esc_html( (string) (int) ( $sheetsync_step_data['completions'] ?? 0 ) ); ?></td>
                <td><?php echo esc_html( (string) (int) ( $sheetsync_step_data['drop_off'] ?? 0 ) ); ?></td>
                <td><?php echo esc_html( (string) (int) ( $sheetsync_step_data['completion_rate'] ?? 0 ) ); ?>%</td>
            </tr>
            <?php endfor; ?>
        </tbody>
    </table>
    <p class="description">
        <strong><?php esc_html_e( 'Completions:', 'sheetsync-for-woocommerce' ); ?></strong>
        <?php echo esc_html( (string) (int) ( $sheetsync_wizard_analytics['wizard_complete'] ?? 0 ) ); ?>
        &nbsp;|&nbsp;
        <strong><?php esc_html_e( 'Skipped:', 'sheetsync-for-woocommerce' ); ?></strong>
        <?php echo esc_html( (string) (int) ( $sheetsync_wizard_analytics['wizard_skip'] ?? 0 ) ); ?>
    </p>

    <h3><?php esc_html_e( 'Wizard A/B (layout)', 'sheetsync-for-woocommerce' ); ?></h3>
    <p>
        <strong>A:</strong> <?php echo esc_html( (string) (int) $sheetsync_wizard_ab['a'] ); ?>
        &nbsp;|&nbsp;
        <strong>B:</strong> <?php echo esc_html( (string) (int) $sheetsync_wizard_ab['b'] ); ?>
    </p>

    <h3><?php esc_html_e( 'Sync tab A/B (simplified vs full)', 'sheetsync-for-woocommerce' ); ?></h3>
    <p>
        <strong><?php esc_html_e( 'Assigned A (full):', 'sheetsync-for-woocommerce' ); ?></strong>
        <?php echo esc_html( (string) (int) $sheetsync_sync_tab_ab['a'] ); ?>
        — <?php esc_html_e( 'sync starts:', 'sheetsync-for-woocommerce' ); ?>
        <?php echo esc_html( (string) (int) ( $sheetsync_sync_tab_ab['sync_starts']['a'] ?? 0 ) ); ?>
    </p>
    <p>
        <strong><?php esc_html_e( 'Assigned B (simplified):', 'sheetsync-for-woocommerce' ); ?></strong>
        <?php echo esc_html( (string) (int) $sheetsync_sync_tab_ab['b'] ); ?>
        — <?php esc_html_e( 'sync starts:', 'sheetsync-for-woocommerce' ); ?>
        <?php echo esc_html( (string) (int) ( $sheetsync_sync_tab_ab['sync_starts']['b'] ?? 0 ) ); ?>
    </p>

    <h3><?php esc_html_e( 'In-app NPS (7-day prompt)', 'sheetsync-for-woocommerce' ); ?></h3>
    <p>
        <strong><?php esc_html_e( 'Responses:', 'sheetsync-for-woocommerce' ); ?></strong>
        <?php echo esc_html( (string) (int) ( $sheetsync_nps_summary['count'] ?? 0 ) ); ?>
        &nbsp;|&nbsp;
        <strong><?php esc_html_e( 'Average:', 'sheetsync-for-woocommerce' ); ?></strong>
        <?php echo esc_html( (string) ( $sheetsync_nps_summary['average'] ?? 0 ) ); ?>
        &nbsp;|&nbsp;
        <strong><?php esc_html_e( 'NPS:', 'sheetsync-for-woocommerce' ); ?></strong>
        <?php echo esc_html( (string) (int) ( $sheetsync_nps_summary['nps_score'] ?? 0 ) ); ?>
    </p>
</div>
