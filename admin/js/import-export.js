/* global sheetsync, jQuery */
( function( $ ) {
    'use strict';
    const wc_fields = {
        ''                  : '— Skip —',
        '_sku'              : 'SKU (Product Key) ⭐',
        'product_id'        : 'Product ID (WooCommerce)',
        'post_title'        : 'Product Title',
        '_regular_price'    : 'Regular Price',
        '_sale_price'       : 'Sale Price',
        '_stock'            : 'Stock Quantity',
        'post_status'       : 'Product Status (publish/draft)',
        'menu_order'        : 'Product Order',
        'post_excerpt'      : 'Short Description',
        '_stock_status'     : 'Stock Status',
        '_weight'           : 'Weight',
        '_length'           : 'Length',
        '_width'            : 'Width',
        '_height'           : 'Height',
        'post_content'      : 'Long Description',
        '_product_image'    : 'Main Image (URL)',
        '_gallery_images'   : 'Gallery Images',
        '_product_type'     : 'Product Type',
        '_product_cats'     : 'Categories',
        '_product_tags'     : 'Tags',
        'parent_sku'        : 'Parent SKU (variable)',
        'variation_attrs'   : 'Variation Attributes',
        'sheet_color'       : 'Color (easy)',
        'sheet_size'        : 'Size (easy)',
        'sheet_row_role'    : 'Row Type',
    };

    // Auto-detect — order matters (specific headers before generic ones).
    function autoDetect(header) {
        const h = header.toLowerCase().trim();
        if (h.includes('parent') && h.includes('sku'))           return 'parent_sku';
        if (h.includes('variation') && h.includes('attr'))       return 'variation_attrs';
        if (h === 'color' || h.startsWith('color '))             return 'sheet_color';
        if (h === 'size' || h.startsWith('size '))               return 'sheet_size';
        if (h.includes('row') && h.includes('type'))             return 'sheet_row_role';
        if (h.includes('product') && h.includes('group'))          return 'sheet_product_group';
        if (h.includes('belong'))                                  return 'sheet_belongs_to';
        if (h.includes('primary') && h.includes('categor'))        return 'primary_category';
        if (h === 'sku (product key)' || (h.includes('sku') && !h.includes('parent'))) return '_sku';
        if (h.includes('product id') || h === 'woocommerce product id') return 'product_id';
        if (h.includes('product type') || h === 'type')          return '_product_type';
        if (h.includes('gallery'))                               return '_gallery_images';
        if (h.includes('main image') || (h.includes('image') && !h.includes('gallery'))) return '_product_image';
        if (h.includes('long') && h.includes('desc'))            return 'post_content';
        if (h.includes('short') && h.includes('desc'))             return 'post_excerpt';
        if (h.includes('stock') && h.includes('status'))         return '_stock_status';
        if (h.includes('product status') || (h.includes('status') && !h.includes('stock'))) return 'post_status';
        if (h.includes('menu') && h.includes('order'))           return 'menu_order';
        if (h.includes('product order') || h === 'order')        return 'menu_order';
        if (h.includes('title') || h === 'name')                 return 'post_title';
        if (h.includes('regular') && h.includes('price'))        return '_regular_price';
        if (h.includes('sale') && h.includes('price'))           return '_sale_price';
        if (h.includes('stock') || h.includes('quantity'))       return '_stock';
        if (h.includes('weight'))                                return '_weight';
        if (h.includes('length'))                                return '_length';
        if (h.includes('width') && !h.includes('length'))        return '_width';
        if (h.includes('height'))                                return '_height';
        if (h.includes('categor'))                               return '_product_cats';
        if (h.includes('tag') && !h.includes('stock'))           return '_product_tags';
        if (h.includes('order id') || h.includes('customer') || h.includes('billing')) return '';
        return '';
    }

    // Column index to letter
    function colLetter(idx) {
        let letter = '';
        let n = idx + 1;
        while (n > 0) {
            n--;
            letter = String.fromCharCode(65 + (n % 26)) + letter;
            n = Math.floor(n / 26);
        }
        return letter;
    }

    let sheetHeaders = [];
    let connData = {};

    let savedFieldMap = {};

    $('#ss-import-conn').on('change', function() {
        const connId = $(this).val();
        $('#ss-use-saved-maps').prop('disabled', !connId);
        $('#ss-saved-maps-hint').hide();
        $('#ss-open-sync-tab').hide();
        savedFieldMap = {};
        if (!connId) return;
        $.post(sheetsync.ajax_url, {
            action: 'sheetsync_get_connection_maps',
            nonce: sheetsync.nonce,
            connection_id: connId
        }).done(function(res) {
            if (res.success && res.data) {
                savedFieldMap = res.data.field_map || {};
                if (res.data.has_maps) {
                    $('#ss-saved-maps-hint').html('💡 This connection has saved mapping (' + Object.keys(savedFieldMap).length + ' fields). Click <strong>Use saved connection mapping</strong> after loading headers.').show();
                }
                if (res.data.sync_url) {
                    $('#ss-open-sync-tab').attr('href', res.data.sync_url).show();
                }
            }
        });
    });

    $('#ss-use-saved-maps').on('click', function() {
        if (!sheetHeaders.length) {
            alert('Load headers first (View Import Headers).');
            return;
        }
        buildMappingTable(sheetHeaders);
        $('.ss-field-select').each(function() {
            const $sel = $(this);
            const col  = $sel.data('col');
            Object.keys(savedFieldMap).forEach(function(field) {
                if ( savedFieldMap[ field ] === col ) {
                    $sel.val( field );
                }
            });
        });
        alert('Applied saved mapping from connection. Review dropdowns, then Start Import.');
    });

    // Load headers
    $('#ss-load-headers').on('click', function() {
        const $sel = $('#ss-import-conn');
        const connId = $sel.val();
        if (!connId) {
            // FIX L-2: inline notice instead of alert()
            $('#ss-step-1').find('.ss-inline-err').remove();
            $('#ss-import-conn').after('<p class="ss-inline-err" style="color:#dc2626;margin:4px 0 0;">Please select a connection first.</p>');
            return;
        }

        const opt = $sel.find('option:selected');
        connData = {
            id: connId,
            spreadsheet: opt.data('spreadsheet'),
            sheet: opt.data('sheet'),
            header: opt.data('header')
        };

        $('#ss-header-loader').show();
        $(this).prop('disabled', true);

        $.post(sheetsync.ajax_url, {
            action       : 'sheetsync_get_headers',
            nonce        : sheetsync.nonce,
            connection_id: connId,
        })
        .done(function(res) {
            if (res.success && res.data.headers) {
                sheetHeaders = res.data.headers;
                buildMappingTable(sheetHeaders);
                $('#ss-step-1').hide();
                $('#ss-step-2').show();
            } else {
                // FIX L-2: inline notice
                $('#ss-step-1').find('.ss-inline-err').remove();
                $('#ss-import-conn').after('<p class="ss-inline-err" style="color:#dc2626;margin:4px 0 0;">Failed to load headers: ' + $('<span>').text(res.data?.message || 'Unknown error').html() + '</p>');
            }
        })
        .fail(function() { $('#ss-progress-text').text('Request failed.'); })
        .always(function() {
            $('#ss-header-loader').hide();
            $('#ss-load-headers').prop('disabled', false);
        });
    });

    function buildMappingTable(headers) {
        const $tbody = $('#ss-header-rows').empty();
        headers.forEach(function(header, idx) {
            const col    = colLetter(idx);
            const auto   = autoDetect(header);
            let options  = '';
            $.each(wc_fields, function(val, label) {
                const sel = val === auto ? ' selected' : '';
                options += `<option value="${val}"${sel}>${label}</option>`;
            });
            $tbody.append(`
                <tr>
                    <td><strong>${col}</strong></td>
                    <td>${header || '<em style="color:#9ca3af">empty</em>'}</td>
                    <td><select class="ss-field-select" data-col="${col}" data-idx="${idx}">${options}</select></td>
                </tr>
            `);
        });
    }

    // Back button
    $('#ss-back-step1').on('click', function() {
        $('#ss-step-2').hide();
        $('#ss-step-1').show();
    });

    // Start import (chunked Google reads + SheetSync_Product_Updater for full Pro field parity)
    $('#ss-start-import').on('click', async function() {
        const fieldMap = {};
        let hasSku = false;
        $('.ss-field-select').each(function() {
            const val = $(this).val();
            if (!val) return;
            const col = $(this).data('col');
            fieldMap[val] = col;
            if (val === '_sku') hasSku = true;
        });

        if (!hasSku) {
            $('#ss-step-2 .ss-sku-warning').remove();
            $('#ss-start-import').before('<p class="ss-sku-warning" style="color:#dc2626;font-weight:600;">&#9888; Please map the SKU column — otherwise duplicate products will be created!</p>');
            return;
        }

        let hasProductType = false, hasParentSku = false, hasVariationAttrs = false;
        Object.keys(fieldMap).forEach(function(k) {
            if (k === '_product_type') hasProductType = true;
            if (k === 'parent_sku') hasParentSku = true;
            if (k === 'variation_attrs') hasVariationAttrs = true;
        });
        $('#ss-step-2 .ss-var-warning').remove();
        const hasColor = Object.prototype.hasOwnProperty.call(fieldMap, 'sheet_color');
        const hasSize  = Object.prototype.hasOwnProperty.call(fieldMap, 'sheet_size');
        if (!hasProductType || !hasParentSku || (!hasVariationAttrs && !(hasColor && hasSize))) {
            $('#ss-start-import').before(
                '<p class="ss-var-warning" style="color:#b45309;font-weight:600;">&#9888; Variable products: map <strong>Product Type</strong>, <strong>Parent SKU</strong>, and either <strong>Variation Attributes</strong> (U) or <strong>Color + Size</strong> (V, W).</p>'
            );
        }

        $('#ss-step-2').hide();
        $('#ss-step-3').show();
        $('#ss-progress-bar').css('width', '5%');
        $('#ss-progress-text').text('Starting import...');

        const batchSize = 35;
        let offset = 0;
        let totalCreated = 0, totalUpdated = 0, totalSkipped = 0;
        const $log = $('#ss-import-log').empty();

        async function postImportBatch(payload, attempt) {
            attempt = attempt || 0;
            function isRetryable(msg, data) {
                if (data && data.retryable) {
                    return true;
                }
                if (!msg) {
                    return false;
                }
                msg = String(msg).toLowerCase();
                return /timeout|timed out|connection|503|502|504|could not read google sheet|quota|curl/.test(msg);
            }
            try {
                const res = await $.post(sheetsync.ajax_url, payload);
                if (!res.success && attempt < 2) {
                    const msg = res.data && res.data.message ? res.data.message : '';
                    if (isRetryable(msg, res.data)) {
                        await new Promise(function(r) { setTimeout(r, 1500 * (attempt + 1)); });
                        return postImportBatch(payload, attempt + 1);
                    }
                }
                return res;
            } catch (err) {
                if (attempt < 2) {
                    await new Promise(function(r) { setTimeout(r, 1500 * (attempt + 1)); });
                    return postImportBatch(payload, attempt + 1);
                }
                throw err;
            }
        }

        try {
            let importSessionId = '';
            while (true) {
                const payload = {
                    action         : 'sheetsync_import_from_sheet',
                    nonce          : sheetsync.nonce,
                    connection_id  : connData.id,
                    field_map      : JSON.stringify(fieldMap),
                    skip_existing  : $('#ss-skip-existing').is(':checked') ? 1 : 0,
                    create_new     : $('#ss-create-new').is(':checked') ? 1 : 0,
                    batch_offset   : offset,
                    batch_size     : batchSize
                };
                if (importSessionId) {
                    payload.import_session_id = importSessionId;
                }
                const res = await postImportBatch(payload);

                if (!res.success) {
                    $('#ss-progress-text').text('❌ Error: ' + (res.data && res.data.message ? res.data.message : 'Import failed'));
                    return;
                }

                const d = res.data;
                if (d.import_session_id) {
                    importSessionId = d.import_session_id;
                }
                totalCreated += d.created || 0;
                totalUpdated += d.updated || 0;
                totalSkipped += d.skipped || 0;

                if (d.log && d.log.length) {
                    d.log.forEach(function(line) {
                        const cls = line.type === 'created' ? 'log-ok' : line.type === 'skipped' ? 'log-skip' : 'log-err';
                        // FIX Security: line.msg often embeds the product title/SKU read
                        // directly from the Google Sheet, which is attacker-influenced if
                        // the sheet is shared with an untrusted collaborator. Every other
                        // HTML-building helper in this file escapes; this was the one that
                        // didn't.
                        $log.append('<div class="' + cls + '">' + $('<span>').text(line.msg).html() + '</div>');
                    });
                }

                offset = typeof d.next_offset === 'number' ? d.next_offset : offset + batchSize;
                const pct = d.done ? 100 : Math.min(95, 5 + (offset / Math.max(offset, 1)) * 90);
                $('#ss-progress-bar').css('width', pct + '%');
                $('#ss-progress-text').text('Importing… rows processed: ' + offset);

                if (d.done) break;
            }

            $('#ss-progress-bar').css('width', '100%');
            $('#ss-progress-text').text('Done.');
            setTimeout(function() {
                $('#ss-step-3').hide();
                $('#ss-import-summary').html(
                    '✅ <strong>' + totalCreated + '</strong> new product(s) created | ' +
                    '🔄 <strong>' + totalUpdated + '</strong> updated | ' +
                    '⏭️ <strong>' + totalSkipped + '</strong> skipped'
                );
                $('#ss-step-4').show();
            }, 400);
        } catch (e) {
            $('#ss-progress-text').text('❌ Request failed.');
        }
    });

    // Import again
    $('#ss-import-again').on('click', function() {
        $('#ss-step-4').hide();
        $('#ss-step-1').show();
        $('#ss-import-log').empty();
        $('#ss-progress-bar').css('width', '0%');
    });
}( jQuery ) );
