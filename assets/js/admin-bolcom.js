(function($) {
    'use strict';

    $(function() {
        var cfg = window.floynkBolcom || {};
        var nonce = cfg.nonce || '';
        var i18n = cfg.i18n || {};
        var ajaxUrl = cfg.ajaxUrl || window.ajaxurl;

        // Abort when the wizard is not rendered on this page.
        if (
            !$('#floynk-bolcom-wizard').length
            && !$('.floynk-delete-bolcom').length
            && !$('#floynk-bolcom-refresh-import').length
        ) {
            return;
        }

        var verifiedData = {};

        // Show/hide focus country based on offering country.
        $('#bol-offering-country').on('change', function() {
            if ($(this).val() === 'ALL') {
                $('#bol-focus-country-row').show();
            } else {
                $('#bol-focus-country-row').hide();
            }
        });

        // Verify credentials.
        $('#floynk-verify-bolcom').on('click', function(e) {
            e.preventDefault();
            var $btn = $(this);
            var $result = $('#floynk-verify-result');
            var clientId = $('#bol-client-id').val().trim();
            var clientSecret = $('#bol-client-secret').val().trim();

            if (!clientId || !clientSecret) {
                $result.html('<span class="floynk-text-error">' + (i18n.enterBoth || 'Please enter both Client ID and Client Secret.') + '</span>');
                return;
            }

            $btn.prop('disabled', true).text(i18n.verifying || 'Verifying...');
            $result.html('');

            $.ajax({
                url: ajaxUrl,
                type: 'POST',
                data: {
                    action: 'floynk_verify_bolcom',
                    nonce: nonce,
                    client_id: clientId,
                    client_secret: clientSecret
                },
                success: function(response) {
                    if (response && response.success) {
                        verifiedData = response.data;
                        $result.html('<span class="floynk-text-success"><span class="dashicons dashicons-yes-alt"></span> ' + (i18n.verified || 'Credentials verified!') + '</span>');
                        $('#bol-account-name').val(verifiedData.seller_name || '');
                        $('#bol-seller-id').val(verifiedData.seller_id || '');
                        $('#bolcom-step-configure').slideDown();
                        $btn.prop('disabled', false).text(i18n.verify || 'Verify Credentials');
                    } else {
                        var msg = (response && response.data && response.data.message) || (i18n.verifyFailed || 'Verification failed.');
                        $result.html('<span class="floynk-text-error"></span>').find('span').text(msg);
                        $btn.prop('disabled', false).text(i18n.verify || 'Verify Credentials');
                    }
                },
                error: function() {
                    $result.html('<span class="floynk-text-error">' + (i18n.networkError || 'Network error. Please try again.') + '</span>');
                    $btn.prop('disabled', false).text(i18n.verify || 'Verify Credentials');
                }
            });
        });

        // Cancel adding account.
        $('#floynk-cancel-bolcom').on('click', function(e) {
            e.preventDefault();
            $('#bolcom-step-configure').slideUp();
            $('#floynk-verify-result').html('');
            $('#bol-client-id').val('');
            $('#bol-client-secret').val('');
            verifiedData = {};
        });

        // Save account.
        $('#floynk-save-bolcom').on('click', function(e) {
            e.preventDefault();
            var $btn = $(this);
            var $result = $('#floynk-save-result');
            var accountName = $('#bol-account-name').val().trim();
            var offeringCountry = $('#bol-offering-country').val();

            if (!accountName) {
                $result.html('<span class="floynk-text-error">' + (i18n.enterName || 'Please enter an account name.') + '</span>');
                return;
            }

            var data = {
                action: 'floynk_create_bolcom',
                nonce: nonce,
                client_id: $('#bol-client-id').val().trim(),
                client_secret: $('#bol-client-secret').val().trim(),
                name: accountName,
                seller_id: verifiedData.seller_id || '',
                offering_country: offeringCountry
            };

            if (offeringCountry === 'ALL') {
                data.repricer_focus_country = $('#bol-focus-country').val();
            }

            $btn.prop('disabled', true).text(i18n.saving || 'Saving...');
            $result.html('');

            $.ajax({
                url: ajaxUrl,
                type: 'POST',
                data: data,
                success: function(response) {
                    if (response && response.success) {
                        $result.html('<span class="floynk-text-success">' + (i18n.saved || 'Account saved successfully!') + '</span>');
                        setTimeout(function() { window.location.reload(); }, 1000);
                    } else {
                        var msg = (response && response.data && response.data.message) || (i18n.saveFailed || 'Failed to save account.');
                        $result.html('<span class="floynk-text-error"></span>').find('span').text(msg);
                        $btn.prop('disabled', false).text(i18n.save || 'Save Account');
                    }
                },
                error: function() {
                    $result.html('<span class="floynk-text-error">' + (i18n.networkError || 'Network error. Please try again.') + '</span>');
                    $btn.prop('disabled', false).text(i18n.save || 'Save Account');
                }
            });
        });

        // Manual offer refresh — triggers an ad-hoc Bol.com offer import on
        // the Floynk backend. The backend also runs this hourly; this button
        // is for merchants who just listed a new product on Bol.com and want
        // to see it in the plugin immediately.
        var refreshTaskIds = [];
        var refreshPollInterval = null;

        $('#floynk-bolcom-refresh-import').on('click', function(e) {
            e.preventDefault();
            var $btn = $(this);
            var $progress = $('.floynk-import-progress');
            var $done = $('.floynk-import-done');
            var $status = $('.floynk-import-status-text');

            $btn.prop('disabled', true).text(i18n.refreshing || 'Refreshing...');
            $done.hide();
            $('.floynk-import-result-text').removeAttr('style').text('');
            $('.floynk-progress-bar__fill').css('width', '0%');
            $status.text(i18n.refreshStarting || 'Starting refresh...');
            $progress.show();

            $.post(ajaxUrl, {
                action: 'floynk_bolcom_trigger_import',
                nonce: nonce
            }, function(response) {
                if (response && response.success && response.data) {
                    refreshTaskIds = response.data.task_ids || [];
                    if (refreshTaskIds.length === 0 && response.data.task_id) {
                        refreshTaskIds = [response.data.task_id];
                    }
                    if (refreshTaskIds.length > 0) {
                        pollRefreshStatus();
                    } else {
                        finishRefreshWithError(i18n.refreshFailed || 'Refresh failed. Please try again.');
                    }
                } else {
                    var msg = (response && response.data && response.data.message)
                        || (i18n.refreshFailed || 'Refresh failed. Please try again.');
                    finishRefreshWithError(msg);
                }
            }).fail(function() {
                finishRefreshWithError(i18n.networkError || 'Network error. Please try again.');
            });
        });

        function finishRefreshWithError(message) {
            if (refreshPollInterval) {
                clearInterval(refreshPollInterval);
                refreshPollInterval = null;
            }
            $('.floynk-import-progress').hide();
            $('.floynk-import-done').show();
            $('.floynk-import-result-text').text(message).css('color', '#d63638');
            $('#floynk-bolcom-refresh-import')
                .prop('disabled', false)
                .text(i18n.retryRefresh || 'Retry refresh');
        }

        function pollRefreshStatus() {
            var pollFailures = 0;
            var MAX_POLL_FAILURES = 3;
            var completedTasks = {};
            var taskResults = {};

            function firstIncomplete() {
                for (var i = 0; i < refreshTaskIds.length; i++) {
                    if (!completedTasks[refreshTaskIds[i]]) {
                        return refreshTaskIds[i];
                    }
                }
                return null;
            }

            function aggregate() {
                var processed = 0, total = 0, id, res;
                for (var i = 0; i < refreshTaskIds.length; i++) {
                    id = refreshTaskIds[i];
                    res = taskResults[id];
                    if (res) {
                        processed += res.items_processed || 0;
                        total += res.total_items || 0;
                    }
                }
                return { processed: processed, total: total };
            }

            function anyFailed() {
                for (var i = 0; i < refreshTaskIds.length; i++) {
                    var res = taskResults[refreshTaskIds[i]];
                    if (res && res.status === 'error') {
                        return true;
                    }
                }
                return false;
            }

            refreshPollInterval = setInterval(function() {
                var currentTaskId = firstIncomplete();
                if (!currentTaskId) {
                    clearInterval(refreshPollInterval);
                    refreshPollInterval = null;
                    return;
                }

                $.get(ajaxUrl, {
                    action: 'floynk_bolcom_import_status',
                    nonce: nonce,
                    task_id: currentTaskId
                }, function(response) {
                    if (!response || !response.success) {
                        pollFailures++;
                        if (pollFailures >= MAX_POLL_FAILURES) {
                            finishRefreshWithError(i18n.refreshFailed || 'Refresh failed. Please try again.');
                        }
                        return;
                    }

                    pollFailures = 0;
                    var data = response.data;
                    taskResults[currentTaskId] = data;

                    var agg = aggregate();
                    var pct = agg.total > 0 ? Math.round((agg.processed / agg.total) * 100) : 0;
                    $('.floynk-progress-bar__fill').css('width', pct + '%');
                    $('.floynk-import-status-text').text(
                        (i18n.refreshProgress || 'Imported {processed} of {total} offers...')
                            .replace('{processed}', agg.processed)
                            .replace('{total}', agg.total)
                    );

                    if (data.status === 'completed' || data.status === 'error') {
                        completedTasks[currentTaskId] = true;
                        if (!firstIncomplete()) {
                            clearInterval(refreshPollInterval);
                            refreshPollInterval = null;
                            $('.floynk-import-progress').hide();
                            $('.floynk-import-done').show();

                            if (anyFailed()) {
                                $('.floynk-import-result-text')
                                    .text(i18n.refreshFailed || 'Refresh failed. Please try again.')
                                    .css('color', '#d63638');
                                $('#floynk-bolcom-refresh-import')
                                    .prop('disabled', false)
                                    .text(i18n.retryRefresh || 'Retry refresh');
                            } else {
                                var finalAgg = aggregate();
                                $('.floynk-import-result-text')
                                    .text(
                                        (i18n.refreshComplete || 'Successfully refreshed {total} offers.')
                                            .replace('{total}', finalAgg.processed)
                                    )
                                    .css('color', '#00a32a');
                                $('#floynk-bolcom-refresh-import')
                                    .prop('disabled', false)
                                    .text(i18n.refreshNow || 'Refresh offers now');
                            }
                        }
                    }
                }).fail(function() {
                    pollFailures++;
                    if (pollFailures >= MAX_POLL_FAILURES) {
                        finishRefreshWithError(i18n.networkError || 'Network error. Please try again.');
                    }
                });
            }, 2000);
        }

        // Delete account.
        $(document).on('click', '.floynk-delete-bolcom', function(e) {
            e.preventDefault();
            var $btn = $(this);
            var uuid = $btn.data('uuid');
            var name = $btn.data('name');
            var confirmMsg = (i18n.confirmDelete || 'Are you sure you want to delete the Bol.com account') + ' "' + name + '"?';

            if (!window.confirm(confirmMsg)) {
                return;
            }

            $btn.prop('disabled', true).text(i18n.deleting || 'Deleting...');

            $.ajax({
                url: ajaxUrl,
                type: 'POST',
                data: {
                    action: 'floynk_delete_bolcom',
                    nonce: nonce,
                    uuid: uuid
                },
                success: function(response) {
                    if (response && response.success) {
                        window.location.reload();
                    } else {
                        var msg = (response && response.data && response.data.message) || (i18n.deleteFailed || 'Failed to delete account.');
                        window.alert(msg);
                        $btn.prop('disabled', false).text(i18n.del || 'Delete');
                    }
                },
                error: function() {
                    window.alert(i18n.networkError || 'Network error. Please try again.');
                    $btn.prop('disabled', false).text(i18n.del || 'Delete');
                }
            });
        });
    });

})(jQuery);
