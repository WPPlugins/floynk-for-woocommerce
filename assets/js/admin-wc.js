/**
 * Floynk WooCommerce Admin JavaScript
 *
 * Handles sync buttons for products and orders in both list views and detail views.
 * Provides visual feedback during sync operations and error recovery.
 */
jQuery(document).ready(function($) {

    /**
     * Handle order sync button clicks
     * Works in both order list view and order detail view
     * Displays detailed sync results and status updates
     */
    $(document).on('click', '.sync-with-floynk', function(e) {
        e.preventDefault();

        var button = $(this);
        var orderId = button.data('order-id');
        var container = button.closest('.floynk-list-actions, .floynk-actions, .floynk-order-details');
        var spinner = container.find('.spinner');
        var statusSpan = container.find('.sync-status');
        var statusBadge = container.closest('td, .floynk-order-details').find('.floynk-sync-status');
        var errorHint = container.find('.floynk-error-hint');

        // Disable button and show loading state
        button.prop('disabled', true).addClass('floynk-syncing');
        spinner.css('visibility', 'visible').addClass('is-active');
        statusSpan.text(floynkWC.i18n.syncing).css('color', '#004085').removeClass('floynk-sync-result-success floynk-sync-result-error');

        // Update status badge to syncing state if present
        if (statusBadge.length) {
            statusBadge
                .removeClass('status-pending status-failed status-error status-synced')
                .addClass('status-syncing')
                .text(floynkWC.i18n.syncing || 'Syncing...');
        }

        $.ajax({
            url: floynkWC.ajaxUrl,
            type: 'POST',
            data: {
                action: 'floynk_sync_order',
                order_id: orderId,
                nonce: floynkWC.nonce
            },
            success: function(response) {
                if (response.success) {
                    var data = response.data;
                    var successMessage = data.message || floynkWC.i18n.syncSuccess;

                    // Show success message with timestamp if available
                    if (data.last_sync) {
                        statusSpan.html('<span class="dashicons dashicons-yes-alt"></span> ' + successMessage)
                            .css('color', '#155724')
                            .addClass('floynk-sync-result-success');
                    } else {
                        statusSpan.text(successMessage).css('color', '#155724').addClass('floynk-sync-result-success');
                    }

                    // Update the status badge if present
                    if (statusBadge.length) {
                        statusBadge
                            .removeClass('status-pending status-failed status-error status-syncing')
                            .addClass('status-synced')
                            .text(floynkWC.i18n.synced || 'Synced');
                    }

                    // Hide error hint if present
                    errorHint.hide();

                    // Update Floynk Order ID display if available
                    if (data.floynk_order_id) {
                        var floynkIdCell = container.closest('tr').find('.column-floynk_order_id');
                        if (floynkIdCell.length) {
                            floynkIdCell.text(data.floynk_order_id);
                        }
                        // Also update in detail view if present
                        var floynkIdDisplay = container.closest('.floynk-order-details').find('.floynk-order-id-value');
                        if (floynkIdDisplay.length) {
                            floynkIdDisplay.text(data.floynk_order_id);
                        }
                    }

                    // Update last sync display if available in detail view
                    if (data.last_sync) {
                        var lastSyncDisplay = container.closest('.floynk-order-details').find('.floynk-last-sync-value');
                        if (lastSyncDisplay.length) {
                            lastSyncDisplay.text(data.last_sync);
                        }
                    }

                    // For detail view, reload to show all updated data after a delay
                    if (container.hasClass('floynk-order-details')) {
                        setTimeout(function() {
                            location.reload();
                        }, 1500);
                    }
                } else {
                    var errorData = response.data || {};
                    var errorMessage = errorData.message || floynkWC.i18n.syncError;

                    statusSpan.html('<span class="dashicons dashicons-warning"></span> ' + errorMessage)
                        .css('color', '#dc3232')
                        .addClass('floynk-sync-result-error');

                    // Update status badge to failed
                    if (statusBadge.length) {
                        statusBadge
                            .removeClass('status-pending status-synced status-syncing')
                            .addClass('status-failed')
                            .text(floynkWC.i18n.failed || 'Failed');
                    }

                    // Show error hint with details
                    if (errorData.error_details && errorHint.length) {
                        errorHint.attr('title', errorData.error_details).show();
                    }
                }
            },
            error: function(xhr, status, error) {
                var errorMessage = floynkWC.i18n.syncError;
                if (status === 'timeout') {
                    errorMessage = floynkWC.i18n.syncTimeout || 'Sync request timed out. Please try again.';
                }

                statusSpan.html('<span class="dashicons dashicons-warning"></span> ' + errorMessage)
                    .css('color', '#dc3232')
                    .addClass('floynk-sync-result-error');

                // Update status badge to failed
                if (statusBadge.length) {
                    statusBadge
                        .removeClass('status-pending status-synced status-syncing')
                        .addClass('status-failed')
                        .text(floynkWC.i18n.failed || 'Failed');
                }
            },
            complete: function() {
                button.prop('disabled', false).removeClass('floynk-syncing');
                spinner.css('visibility', 'hidden').removeClass('is-active');
            }
        });
    });

    /**
     * Handle product sync button clicks
     * Works in both product list view and product detail view (meta box)
     */
    $(document).on('click', '.floynk-sync-button', function(e) {
        e.preventDefault();
        
        var button = $(this);
        var productId = button.data('product-id');
        var container = button.closest('.floynk-list-actions, .floynk-actions, .floynk-product-details');
        var spinner = container.find('.spinner');
        var statusSpan = container.find('.sync-status');

        // Disable button and show loading state
        button.prop('disabled', true);
        spinner.css('visibility', 'visible').addClass('is-active');
        statusSpan.text(floynkWC.i18n.syncing).css('color', '');

        $.ajax({
            url: floynkWC.ajaxUrl,
            type: 'POST',
            data: {
                action: 'floynk_sync_product',
                product_id: productId,
                nonce: floynkWC.nonce
            },
            success: function(response) {
                if (response.success) {
                    var msg = (response.data && response.data.message) ? response.data.message : floynkWC.i18n.syncSuccess;
                    statusSpan.text(msg).css('color', '#155724');
                    // Update the status badge if present
                    container.closest('td, .floynk-product-details').find('.floynk-sync-status')
                        .removeClass('status-pending status-failed status-error')
                        .addClass('status-synced')
                        .text(floynkWC.i18n.synced || 'Synced');
                    // Hide error hint if present
                    container.find('.floynk-error-hint').hide();
                    if (response.data) {
                        if (response.data.product_id) {
                            $('.floynk-product-details .floynk-product-id').text(response.data.product_id);
                        }
                        // Update the repricer column with fresh HTML
                        if (response.data.repricer_html) {
                            var repricerCell = button.closest('tr').find('.column-floynk_repricer');
                            if (repricerCell.length) {
                                repricerCell.html(response.data.repricer_html);
                            }
                        }
                        // Update the last synced column
                        if (response.data.last_sync) {
                            var lastSyncCell = button.closest('tr').find('.column-floynk_last_sync');
                            if (lastSyncCell.length) {
                                lastSyncCell.text(response.data.last_sync);
                            }
                        }
                    }
                } else {
                    var errMsg = (response.data && response.data.message) ? response.data.message : floynkWC.i18n.syncError;
                    statusSpan.text(errMsg).css('color', '#dc3232');
                }
            },
            error: function() {
                statusSpan.text(floynkWC.i18n.syncError).css('color', '#dc3232');
            },
            complete: function() {
                button.prop('disabled', false);
                spinner.css('visibility', 'hidden').removeClass('is-active');
            }
        });
    });

    /**
     * Show tooltip for error hints on hover
     * Provides details about sync failures
     */
    $(document).on('mouseenter', '.floynk-error-hint', function() {
        var $this = $(this);
        var errorText = $this.attr('title');
        if (errorText && !$this.data('tooltip-initialized')) {
            // Simple tooltip - could be enhanced with a proper tooltip library
            $this.data('tooltip-initialized', true);
        }
    });

    /**
     * Clear status message after a delay for successful syncs
     * Keeps the UI clean after operations complete
     */
    $(document).on('click', '.floynk-sync-button, .sync-with-floynk', function() {
        var container = $(this).closest('.floynk-list-actions, .floynk-actions');
        var statusSpan = container.find('.sync-status');
        
        // Clear the status message after 5 seconds for list views
        if (container.hasClass('floynk-list-actions')) {
            setTimeout(function() {
                if (statusSpan.css('color') === 'rgb(21, 87, 36)') { // Success green
                    statusSpan.fadeOut(300, function() {
                        $(this).text('').show();
                    });
                }
            }, 5000);
        }
    });

    /**
     * Handle activate repricer button clicks (product list)
     */
    $(document).on('click', '.floynk-activate-repricer', function(e) {
        e.preventDefault();

        var $btn = $(this);
        var productId = $btn.data('product-id');

        if ($btn.prop('disabled')) return;

        $btn.prop('disabled', true).text(floynkWC.i18n.activating || 'Activating...');

        $.ajax({
            url: floynkWC.ajaxUrl,
            type: 'POST',
            data: {
                action: 'floynk_activate_repricer',
                product_id: productId,
                nonce: floynkWC.nonce
            },
            success: function(response) {
                if (response.success && response.data.repricer_html) {
                    var repricerCell = $btn.closest('td');
                    repricerCell.html(response.data.repricer_html);
                    updateRepricerCounter(1);
                } else {
                    var msg = (response.data && response.data.message) || 'Activation failed';
                    $btn.prop('disabled', false).text(msg);
                    setTimeout(function() {
                        $btn.text(floynkWC.i18n.activate || 'Activate');
                    }, 3000);
                }
            },
            error: function() {
                $btn.prop('disabled', false).text(floynkWC.i18n.activate || 'Activate');
            }
        });
    });

    /**
     * Handle repricer toggle button clicks (On/Off)
     */
    $(document).on('click', '.floynk-repricer-toggle-btn', function(e) {
        e.preventDefault();

        var $btn = $(this);
        var repricerId = $btn.data('repricer-id');
        var productId = $btn.data('product-id');

        if (!repricerId || $btn.prop('disabled')) return;

        $btn.prop('disabled', true);

        $.ajax({
            url: floynkWC.ajaxUrl,
            type: 'POST',
            data: {
                action: 'floynk_toggle_repricer',
                repricer_id: repricerId,
                product_id: productId,
                nonce: floynkWC.nonce
            },
            success: function(response) {
                if (response.success) {
                    var isNowActive = response.data.active;
                    $btn.prop('disabled', false)
                        .removeClass('floynk-toggle-on floynk-toggle-off')
                        .addClass(isNowActive ? 'floynk-toggle-on' : 'floynk-toggle-off')
                        .text(isNowActive ? (floynkWC.i18n.on || 'On') : (floynkWC.i18n.off || 'Off'))
                        .attr('title', isNowActive
                            ? (floynkWC.i18n.clickToPause || 'Click to pause repricer')
                            : (floynkWC.i18n.clickToActivate || 'Click to activate repricer'));
                    updateRepricerCounter(isNowActive ? 1 : -1);
                } else {
                    $btn.prop('disabled', false);
                    alert((response.data && response.data.message) || 'Toggle failed');
                }
            },
            error: function() {
                $btn.prop('disabled', false);
            }
        });
    });

    /**
     * Update the repricer counter display by adjusting the count locally.
     *
     * @param {number} delta Amount to adjust (+1 or -1).
     */
    function updateRepricerCounter(delta) {
        var $label = $('#floynk-repricer-counter .floynk-repricer-counter__label');
        if (!$label.length) return;

        var text = $label.text();
        var match = text.match(/(\d+)\s*\/\s*(\d+)/);
        if (!match) return;

        var count = parseInt(match[1], 10) + (delta || 0);
        var limit = parseInt(match[2], 10);
        if (count < 0) count = 0;
        if (count > limit) count = limit;

        $label.text(text.replace(/\d+\s*\//, count + ' /'));

        var pct = limit > 0 ? Math.round((count / limit) * 100) : 0;
        $('#floynk-repricer-counter .floynk-repricer-counter__fill').css('width', pct + '%');
    }
});
