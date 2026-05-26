(function($) {
    'use strict';

    /**
     * Connection Test Status Colors
     */
    var statusColors = {
        success: '#46b450',
        warning: '#ffb900',
        error: '#dc3232',
        unknown: '#757575'
    };

    /**
     * Connection Test Status Icons
     */
    var statusIcons = {
        success: 'dashicons-yes-alt',
        warning: 'dashicons-warning',
        error: 'dashicons-dismiss',
        unknown: 'dashicons-marker'
    };

    /**
     * Status indicator CSS classes mapping
     */
    var statusIndicatorClasses = {
        success: 'indicator-green',
        warning: 'indicator-yellow',
        error: 'indicator-red',
        unknown: 'indicator-gray'
    };

    /**
     * Status labels
     */
    var statusLabels = {
        success: floynkSettings && floynkSettings.i18n ? (floynkSettings.i18n.connected || 'Connected') : 'Connected',
        warning: floynkSettings && floynkSettings.i18n ? (floynkSettings.i18n.connectedWithWarnings || 'Connected (with warnings)') : 'Connected (with warnings)',
        error: floynkSettings && floynkSettings.i18n ? (floynkSettings.i18n.disconnected || 'Disconnected') : 'Disconnected',
        unknown: floynkSettings && floynkSettings.i18n ? (floynkSettings.i18n.unknown || 'Unknown') : 'Unknown'
    };

    /**
     * Build status indicator HTML
     */
    function buildStatusIndicator(status, message) {
        var color = statusColors[status] || statusColors.unknown;
        var icon = statusIcons[status] || statusIcons.unknown;
        return '<span style="color: ' + color + ';"><span class="dashicons ' + icon + '"></span> ' + message + '</span>';
    }

    /**
     * Build troubleshooting hints HTML
     */
    function buildTroubleshootingHints(hints) {
        if (!hints || hints.length === 0) {
            return '';
        }

        var html = '<div class="floynk-troubleshooting" style="margin-top: 10px; padding: 10px; background: #fff3cd; border-left: 4px solid #ffb900; border-radius: 3px;">';
        html += '<strong style="display: block; margin-bottom: 5px;">' + (floynkSettings.i18n.troubleshooting || 'Troubleshooting:') + '</strong>';
        html += '<ul style="margin: 0; padding-left: 20px;">';

        for (var i = 0; i < hints.length; i++) {
            html += '<li style="margin: 3px 0;">' + hints[i] + '</li>';
        }

        html += '</ul></div>';
        return html;
    }

    /**
     * Build warnings HTML
     */
    function buildWarningsHtml(warnings) {
        if (!warnings || warnings.length === 0) {
            return '';
        }

        var html = '<div class="floynk-warnings" style="margin-top: 10px; padding: 10px; background: #fff3cd; border-left: 4px solid #ffb900; border-radius: 3px;">';
        html += '<strong style="display: block; margin-bottom: 5px;"><span class="dashicons dashicons-warning" style="color: #ffb900;"></span> ' + (floynkSettings.i18n.warnings || 'Warnings:') + '</strong>';
        html += '<ul style="margin: 0; padding-left: 20px;">';

        for (var i = 0; i < warnings.length; i++) {
            html += '<li style="margin: 3px 0;">' + warnings[i] + '</li>';
        }

        html += '</ul></div>';
        return html;
    }

    /**
     * Build connection details HTML
     */
    function buildDetailsHtml(details, accountInfo) {
        if (!details) {
            return '';
        }

        var html = '<div class="floynk-connection-details" style="margin-top: 10px; padding: 10px; background: #f0f0f0; border-radius: 3px;">';
        html += '<strong style="display: block; margin-bottom: 8px;">' + (floynkSettings.i18n.connectionDetails || 'Connection Details:') + '</strong>';
        html += '<table style="width: 100%; border-collapse: collapse; font-size: 12px;">';

        // Network info
        if (details.network) {
            html += '<tr><td style="padding: 3px 10px 3px 0; color: #666;">Response Time:</td><td>' + (details.network.response_time || '-') + 'ms</td></tr>';
            html += '<tr><td style="padding: 3px 10px 3px 0; color: #666;">SSL Valid:</td><td>' + (details.network.ssl_valid ? '<span style="color: #46b450;">Yes</span>' : '<span style="color: #dc3232;">No</span>') + '</td></tr>';
        }

        html += '</table></div>';
        return html;
    }

    $(document).ready(function() {
        var $testButton = $('#floynk-test-connection');
        var $apiKeyField = $('#floynk_api_key');
        var $resultContainer = $('#floynk-test-result');

        // Enable/disable test button based on API key field
        $apiKeyField.on('input', function() {
            $testButton.prop('disabled', $(this).val().trim() === '');
        });

        // Test connection button click
        $testButton.on('click', function(e) {
            e.preventDefault();

            var apiKey = $apiKeyField.val().trim();
            if (!apiKey) {
                $resultContainer.html(buildStatusIndicator('error', floynkSettings.i18n.enterKey));
                return;
            }

            // Disable button and show loading
            $testButton.prop('disabled', true);
            $resultContainer.html('<span style="color: #666;"><span class="spinner is-active" style="float: none; margin: 0;"></span> ' + floynkSettings.i18n.testing + '</span>');

            $.ajax({
                url: floynkSettings.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'floynk_test_connection',
                    nonce: floynkSettings.nonce,
                    test_type: 'full'
                },
                success: function(response) {
                    $testButton.prop('disabled', false);

                    var html = '';

                    if (response.success) {
                        var status = response.data.status || 'success';
                        html = buildStatusIndicator(status, response.data.message);

                        // Add warnings if present
                        if (response.data.warnings && response.data.warnings.length > 0) {
                            html += buildWarningsHtml(response.data.warnings);
                        }

                        // Add connection details (collapsible)
                        if (response.data.details || response.data.account_info) {
                            html += buildDetailsHtml(response.data.details, response.data.account_info);
                        }

                        // Trigger event to update the status widget
                        $(document).trigger('floynk:connectionTestComplete', [response.data]);
                    } else {
                        var status = response.data.status || 'error';
                        html = buildStatusIndicator(status, response.data.message || floynkSettings.i18n.error);

                        // Add troubleshooting hints
                        if (response.data.troubleshooting && response.data.troubleshooting.length > 0) {
                            html += buildTroubleshootingHints(response.data.troubleshooting);
                        }

                        // Show error code if available
                        if (response.data.error_code) {
                            html += '<p style="margin-top: 5px; font-size: 11px; color: #666;">Error code: ' + response.data.error_code + '</p>';
                        }

                        // Trigger event to update the status widget even on failure
                        $(document).trigger('floynk:connectionTestComplete', [response.data]);
                    }

                    $resultContainer.html(html);
                },
                error: function(xhr, status, error) {
                    $testButton.prop('disabled', false);
                    var html = buildStatusIndicator('error', floynkSettings.i18n.error + ': ' + error);
                    html += buildTroubleshootingHints([
                        floynkSettings.i18n.checkConnection || 'Check your internet connection.',
                        floynkSettings.i18n.tryAgain || 'Try again in a few moments.'
                    ]);
                    $resultContainer.html(html);
                }
            });
        });

        // Check for success message on page load (after callback redirect)
        var urlParams = new URLSearchParams(window.location.search);
        if (urlParams.get('floynk_connected') === '1') {
            // Remove the parameter from URL without reload. Must match
            // the actual registered page (`floynk` with `tab=settings`)
            // — `floynk-settings` is not a registered WP page and would
            // 403 on refresh.
            var newUrl = window.location.pathname + '?page=floynk&tab=settings';
            window.history.replaceState({}, document.title, newUrl);
        }

        // =====================================================================
        // Connection Status Widget - Real-time Updates
        // =====================================================================

        var $statusWidget = $('.floynk-connection-status-widget');
        var $refreshButton = $statusWidget.find('.floynk-refresh-status');
        var autoRefreshInterval = null;

        /**
         * Update the connection status widget UI
         */
        function updateStatusWidget(statusData) {
            var $widget = $('.floynk-connection-status-widget');
            var $indicator = $widget.find('.floynk-status-indicator');
            var $statusText = $widget.find('.floynk-status-text');
            var $timestamp = $widget.find('.floynk-status-timestamp');
            var $details = $widget.find('.floynk-status-details');
            var $message = $details.find('.floynk-status-message');
            var $errorCode = $details.find('.floynk-status-error-code');

            // Update status indicator class
            var status = statusData.status || 'unknown';
            var newIndicatorClass = statusIndicatorClasses[status] || 'indicator-gray';

            // Remove all indicator classes and add the new one
            $indicator
                .removeClass('indicator-green indicator-yellow indicator-red indicator-gray')
                .addClass(newIndicatorClass);

            // Update widget data attribute
            $widget.attr('data-status', status);

            // Update status text
            var label = statusData.statusLabel || statusLabels[status] || 'Unknown';
            $statusText.text(label);

            // Update timestamp
            if (statusData.timestampFormatted && $timestamp.length) {
                $timestamp.find('.dashicons').siblings().remove();
                $timestamp.append(' ' + statusData.timestampFormatted);
            } else if (statusData.timestamp) {
                // Format the timestamp client-side if no formatted version
                var timestampText = formatTimestamp(statusData.timestamp);
                $timestamp.html('<span class="dashicons dashicons-clock"></span> ' + timestampText);
            }

            // Update details section
            if ($details.length) {
                // Update message
                if (statusData.message && $message.length) {
                    var iconClass = statusIcons[status] || 'dashicons-marker';
                    $message.html('<span class="dashicons ' + iconClass + '"></span> ' + statusData.message);
                }

                // Update error code
                if (statusData.errorCode && $errorCode.length) {
                    $errorCode.html((floynkSettings.i18n.errorCode || 'Error Code:') + ' <code>' + statusData.errorCode + '</code>');
                    $errorCode.show();
                } else if ($errorCode.length) {
                    $errorCode.hide();
                }
            }
        }

        /**
         * Format a Unix timestamp to a relative time string
         */
        function formatTimestamp(timestamp) {
            var now = Math.floor(Date.now() / 1000);
            var diff = now - timestamp;

            if (diff < 60) {
                return floynkSettings.i18n.justNow || 'Just now';
            } else if (diff < 3600) {
                var minutes = Math.floor(diff / 60);
                return minutes + ' ' + (minutes === 1 ?
                    (floynkSettings.i18n.minuteAgo || 'minute ago') :
                    (floynkSettings.i18n.minutesAgo || 'minutes ago'));
            } else if (diff < 86400) {
                var hours = Math.floor(diff / 3600);
                return hours + ' ' + (hours === 1 ?
                    (floynkSettings.i18n.hourAgo || 'hour ago') :
                    (floynkSettings.i18n.hoursAgo || 'hours ago'));
            } else {
                // For older timestamps, just show the date
                var date = new Date(timestamp * 1000);
                return (floynkSettings.i18n.lastChecked || 'Last checked:') + ' ' + date.toLocaleDateString();
            }
        }

        /**
         * Refresh connection status via AJAX
         */
        function refreshConnectionStatus(showLoading) {
            var $button = $('.floynk-refresh-status');

            if (showLoading !== false) {
                $button.addClass('is-refreshing').prop('disabled', true);
            }

            $.ajax({
                url: floynkSettings.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'floynk_get_connection_status',
                    nonce: floynkSettings.nonce
                },
                success: function(response) {
                    $button.removeClass('is-refreshing').prop('disabled', false);

                    if (response.success && response.data) {
                        updateStatusWidget(response.data);
                    }
                },
                error: function() {
                    $button.removeClass('is-refreshing').prop('disabled', false);
                    // On error, show unknown status
                    updateStatusWidget({ status: 'unknown', message: floynkSettings.i18n.connectionCheckFailed || 'Failed to check connection status' });
                }
            });
        }

        /**
         * Initialize auto-refresh if enabled
         */
        function initAutoRefresh() {
            var $widget = $('.floynk-connection-status-widget[data-auto-refresh="true"]');

            if ($widget.length) {
                var interval = parseInt($widget.data('refresh-interval'), 10) || 60;

                // Convert to milliseconds
                autoRefreshInterval = setInterval(function() {
                    refreshConnectionStatus(false); // Silent refresh (no loading indicator)
                }, interval * 1000);
            }
        }

        // Refresh status button click handler
        $refreshButton.on('click', function(e) {
            e.preventDefault();
            refreshConnectionStatus(true);
        });

        // Initialize auto-refresh if configured
        initAutoRefresh();

        // Also update the widget when the main "Test Connection" completes successfully
        $(document).on('floynk:connectionTestComplete', function(e, result) {
            if (result && result.status) {
                updateStatusWidget({
                    status: result.status,
                    statusLabel: statusLabels[result.status],
                    message: result.message,
                    errorCode: result.error_code,
                    timestamp: Math.floor(Date.now() / 1000)
                });
            }
        });
    });

    /**
     * Disconnect button handler — POSTs to wp-admin-ajax, reloads on success.
     * Local-only: does not call DELETE /plugin/deregister/.
     */
    $(function() {
        $(document).on('click', '#floynk-disconnect', function(e) {
            e.preventDefault();

            var i18n = (floynkSettings && floynkSettings.i18n) || {};
            var confirmMsg = i18n.confirmDisconnect || 'Are you sure you want to disconnect?';
            if (!window.confirm(confirmMsg)) {
                return;
            }

            var $btn = $(this);
            var originalText = i18n.disconnect || 'Disconnect';
            $btn.prop('disabled', true).text(i18n.disconnecting || 'Disconnecting...');

            $.ajax({
                url: (floynkSettings && floynkSettings.ajaxUrl) || window.ajaxurl,
                type: 'POST',
                data: {
                    action: 'floynk_disconnect',
                    nonce: floynkSettings ? floynkSettings.nonce : ''
                },
                success: function(response) {
                    if (response && response.success) {
                        window.location.reload();
                    } else {
                        $btn.prop('disabled', false).text(originalText);
                    }
                },
                error: function() {
                    $btn.prop('disabled', false).text(originalText);
                }
            });
        });
    });

    /**
     * Delete Floynk account — uses shared admin-account-deletion.js.
     */
    $(function() {
        $(document).on('click', '#floynk-delete-account', function(e) {
            e.preventDefault();

            if (typeof window.floynkRunAccountDeletion !== 'function') {
                return;
            }

            window.floynkRunAccountDeletion({
                getApiKey: function() {
                    return $('#floynk_api_key').val() ? $('#floynk_api_key').val().trim() : '';
                },
                $btn: $(this),
                $result: $('#floynk-delete-account-result'),
                reloadOnSuccess: true
            });
        });
    });

    /**
     * Repricer tab: show/hide the custom meta-key input based on the
     * purchase-price source select value.
     */
    $(function() {
        var $source = $('#floynk_purchase_price_source');
        if (!$source.length) {
            return;
        }
        var $customRow = $('#floynk_purchase_price_custom_meta_key').closest('tr');

        function toggleCustomMeta() {
            if ($source.val() === 'custom') {
                $customRow.show();
            } else {
                $customRow.hide();
            }
        }

        toggleCustomMeta();
        $source.on('change', toggleCustomMeta);
    });

})(jQuery);
