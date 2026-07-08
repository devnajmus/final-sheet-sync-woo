<?php defined( 'ABSPATH' ) || exit; ?>

<div class="sheetsync-wrap">
    <?php require __DIR__ . '/header.php'; ?>

    <!-- Import from Sheet -->
    <div class="sheetsync-card">
        <h2>📥 <?php esc_html_e( 'Import from Google Sheet', 'sheetsync-for-woocommerce' ); ?></h2>
        <div class="notice notice-info inline" style="margin:0 0 16px;">
            <p>
                <strong><?php esc_html_e( 'Easier way:', 'sheetsync-for-woocommerce' ); ?></strong>
                <?php esc_html_e( 'Use Connections → your product connection → Sync tab: map fields, check the sheet, then Sync now. This page is for advanced one-off imports.', 'sheetsync-for-woocommerce' ); ?>
            </p>
        </div>
        <?php if ( ! function_exists( 'sheetsync_is_pro' ) || ! sheetsync_is_pro() ) : ?>
        <div class="notice notice-warning inline" style="margin:0 0 16px;">
            <p>
                <strong><?php esc_html_e( 'Free tier:', 'sheetsync-for-woocommerce' ); ?></strong>
                <?php esc_html_e( 'You can import simple products here (SKU, title, price, stock, status). Variable, grouped, and external rows are skipped until you upgrade to Pro.', 'sheetsync-for-woocommerce' ); ?>
            </p>
        </div>
        <?php endif; ?>
        <div class="notice notice-info inline" style="margin:0 0 16px;">
            <p>
                <span class="dashicons dashicons-format-image"></span>
                <?php esc_html_e( 'If you map Featured Image or Gallery columns, product data imports first and images download in a background queue afterward. Refresh the product page if images appear a minute later.', 'sheetsync-for-woocommerce' ); ?>
            </p>
        </div>
        <p><?php esc_html_e( 'Click Import Headers to see your Sheet headers. Then map each column to a WooCommerce field and click Import to add products.', 'sheetsync-for-woocommerce' ); ?></p>

        <!-- Step 1: Connection select -->
        <div class="ss-import-step" id="ss-step-1">
            <h3>Step 1 — Select a Connection</h3>
            <?php
            global $wpdb;
            // FIX M-2: Use $wpdb->prepare() and wp_cache to satisfy PHPCS and WP.org reviewers.
            $cache_key_ie          = 'sheetsync_active_product_connections';
            $sheetsync_connections = wp_cache_get( $cache_key_ie, 'sheetsync' );
            if ( false === $sheetsync_connections ) {
                $sheetsync_connections = $wpdb->get_results(  // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
                    $wpdb->prepare(
                        "SELECT * FROM {$wpdb->prefix}sheetsync_connections WHERE status = %s AND connection_type = %s ORDER BY name ASC",
                        'active',
                        'products'
                    )
                );
                wp_cache_set( $cache_key_ie, $sheetsync_connections, 'sheetsync', MINUTE_IN_SECONDS * 5 );
            }
            ?>
            <?php if ( empty( $sheetsync_connections ) ) : ?>
                <div class="notice notice-warning inline">
                    <p>No active Products connection found. <a href="<?php echo esc_url( admin_url( 'admin.php?page=sheetsync&sheetsync_action=new' ) ); ?>">Create a Connection</a> first.</p>
                </div>
            <?php else : ?>
                <select id="ss-import-conn" class="regular-text">
                    <option value="">— Select a Connection —</option>
                    <?php foreach ( $sheetsync_connections as $sheetsync_conn ) : ?>
                        <option value="<?php echo esc_attr( $sheetsync_conn->id ); ?>"
                                data-spreadsheet="<?php echo esc_attr( $sheetsync_conn->spreadsheet_id ); ?>"
                                data-sheet="<?php echo esc_attr( $sheetsync_conn->sheet_name ); ?>"
                                data-header="<?php echo esc_attr( $sheetsync_conn->header_row ); ?>">
                            <?php echo esc_html( $sheetsync_conn->name ); ?> — <?php echo esc_html( $sheetsync_conn->sheet_name ); ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <button id="ss-load-headers" class="button button-primary" style="margin-left:10px;">
                    📋 View Import Headers
                </button>
                <button type="button" id="ss-use-saved-maps" class="button" style="margin-left:8px;" disabled>
                    ✅ Use saved connection mapping
                </button>
                <a id="ss-open-sync-tab" href="#" class="button button-secondary" style="margin-left:8px; display:none;" target="_blank">→ Sync tab (recommended)</a>
                <span id="ss-header-loader" style="display:none; margin-left:10px;">⏳ Loading...</span>
                <p id="ss-saved-maps-hint" class="description" style="margin-top:8px; display:none;"></p>
            <?php endif; ?>
        </div>

        <!-- Step 2: Column Mapping -->
        <div class="ss-import-step" id="ss-step-2" style="display:none; margin-top:24px;">
            <h3>Step 2 — View Sheet Headers and Map Fields</h3>
            <p class="description">Specify which WooCommerce field each Sheet column maps to. <strong>SKU must be mapped.</strong></p>

            <table class="sheetsync-mapping-table" id="ss-header-mapping-table">
                <thead>
                    <tr>
                        <th>Sheet Column</th>
                        <th>Sheet Header</th>
                        <th>WooCommerce Field</th>
                    </tr>
                </thead>
                <tbody id="ss-header-rows">
                    <!-- Generated by JS -->
                </tbody>
            </table>

            <div style="margin-top:16px;">
                <label style="display:flex; align-items:center; gap:8px; margin-bottom:12px;">
                    <input type="checkbox" id="ss-skip-existing" checked>
                    <span>If a product with the same SKU already exists, <strong>skip</strong> it (do not update)</span>
                </label>
                <label style="display:flex; align-items:center; gap:8px;">
                    <input type="checkbox" id="ss-create-new" checked>
                    <span><strong>Create</strong> new products (those in Sheet but not in WooCommerce)</span>
                </label>
            </div>

            <div style="margin-top:20px;">
                <button id="ss-start-import" class="button button-primary button-large">
                    🚀 Start Import
                </button>
                <button id="ss-back-step1" class="button" style="margin-left:10px;">← Go Back</button>
            </div>
        </div>

        <!-- Step 3: Progress -->
        <div class="ss-import-step" id="ss-step-3" style="display:none; margin-top:24px;">
            <h3>Step 3 — Importing...</h3>
            <div class="ss-progress-bar-wrap">
                <div class="ss-progress-bar" id="ss-progress-bar" style="width:0%"></div>
            </div>
            <p id="ss-progress-text">Preparing...</p>
            <div id="ss-import-log" class="ss-import-log"></div>
        </div>

        <!-- Step 4: Done -->
        <div class="ss-import-step" id="ss-step-4" style="display:none; margin-top:24px;">
            <div class="notice notice-success inline">
                <h3>✅ Import Complete!</h3>
                <p id="ss-import-summary"></p>
            </div>
            <a href="<?php echo esc_url( admin_url( 'edit.php?post_type=product' ) ); ?>" class="button button-primary">
                View WooCommerce Products →
            </a>
            <button id="ss-import-again" class="button" style="margin-left:10px;">Import Again</button>
        </div>
    </div>

    <!-- Export to Sheet -->
    <div class="sheetsync-card">
        <h2>📤 WooCommerce → Google Sheet Export</h2>
        <p>Export all WooCommerce products to Google Sheet. Go to the Connection, set <strong>Sync Direction: WooCommerce → Google Sheets</strong>, then click <strong>Sync Now</strong>.</p>
        <a href="<?php echo esc_url( admin_url( 'admin.php?page=sheetsync' ) ); ?>" class="button button-primary">
            Go to Connections →
        </a>
    </div>
</div>
