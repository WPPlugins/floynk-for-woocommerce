/**
 * Floynk onboarding wizard — client-side step controller.
 *
 * Loaded only on the hidden `floynk-welcome` admin page via
 * OnboardingPage::enqueue_assets(). Handles step navigation, AJAX calls
 * to the wizard-specific endpoints, Bol.com credential verification (via
 * the existing BolComPage AJAX actions), and the "copy API key to
 * clipboard" flow.
 *
 * Depends on the `floynkOnboarding` object localized by OnboardingPage:
 *   - ajaxUrl, nonce, bolcomNonce
 *   - dashboardUrl, settingsUrl
 *   - currentStep (the step to show on first render)
 *   - i18n.*  (translated strings)
 */
(function ($) {
    'use strict';

    if (typeof floynkOnboarding === 'undefined') {
        return;
    }

    var STEPS = ['api_key', 'bolcom', 'import', 'strategy', 'done'];

    var i18n = floynkOnboarding.i18n || {};
    var verifiedBolcom = {};

    /**
     * Show the requested step and hide the others. Also updates the
     * stepper indicator classes so the header matches the current state.
     */
    function showStep(step) {
        if (STEPS.indexOf(step) === -1) {
            return;
        }

        $('.floynk-onboarding__step').removeClass('is-active');
        $('.floynk-onboarding__step[data-step="' + step + '"]').addClass('is-active');

        var currentIndex = STEPS.indexOf(step);
        $('.floynk-onboarding__stepper-item').each(function () {
            var $item = $(this);
            var itemStep = $item.data('step');
            var itemIndex = STEPS.indexOf(itemStep);
            $item.removeClass('is-current is-done');
            if (itemIndex < currentIndex) {
                $item.addClass('is-done');
            } else if (itemIndex === currentIndex) {
                $item.addClass('is-current');
            }
        });

        // Smoothly scroll back to the top of the wizard body so long forms
        // don't leave the user mid-page after transitioning.
        var $body = $('.floynk-onboarding__body');
        if ($body.length) {
            $('html, body').animate({ scrollTop: $body.offset().top - 40 }, 200);
        }
    }

    /**
     * Render a coloured inline result message into the given element.
     */
    function renderResult($target, message, type) {
        var color = type === 'error' ? '#d63638' : '#00a32a';
        var icon = type === 'error' ? 'dashicons-dismiss' : 'dashicons-yes-alt';
        $target.html(
            '<span style="color:' + color + ';">' +
                '<span class="dashicons ' + icon + '" style="vertical-align: middle;"></span> ' +
                $('<div>').text(message).html() +
            '</span>'
        );
    }

    /**
     * Disable a button and set its text to a loading label for the
     * duration of an AJAX request. Returns a function that restores the
     * original state, meant to be called in the always() callback.
     */
    function setBusy($btn, loadingText) {
        var originalText = $btn.text();
        $btn.prop('disabled', true).text(loadingText);
        return function () {
            $btn.prop('disabled', false).text(originalText);
        };
    }

    /**
     * Copy a string to the user's clipboard using the async Clipboard API
     * when available, falling back to a hidden-input selection trick for
     * older browsers or non-secure contexts.
     */
    function copyToClipboard(text) {
        if (navigator.clipboard && window.isSecureContext) {
            return navigator.clipboard.writeText(text);
        }
        var $temp = $('<input>');
        $('body').append($temp);
        $temp.val(text).select();
        try {
            document.execCommand('copy');
            $temp.remove();
            return $.Deferred().resolve().promise();
        } catch (err) {
            $temp.remove();
            return $.Deferred().reject(err).promise();
        }
    }

    // ------------------------------------------------------------------
    // Step 1: API key
    // ------------------------------------------------------------------

    // One-click free account creation (left box).
    $(document).on('click', '#floynk-onboarding-create-account', function (e) {
        e.preventDefault();
        var $btn = $(this);
        var $result = $('#floynk-onboarding-create-result');

        $result.empty();

        var restore = setBusy($btn, i18n.creating || 'Creating account...');

        $.post(floynkOnboarding.ajaxUrl, {
            action: 'floynk_onboarding_create_account',
            nonce: floynkOnboarding.nonce
        }).done(function (response) {
            restore();
            if (response && response.success) {
                renderResult($result, response.data.message || (i18n.saved || 'Connected!'), 'success');
                setTimeout(function () { showStep('bolcom'); }, 600);
            } else {
                var message = (response && response.data && response.data.message) || '';
                var code = (response && response.data && response.data.code) || '';
                renderResult($result, message || (i18n.networkError || 'Network error.'), 'error');

                if (code === 'site_already_registered') {
                    $('#floynk-onboarding-recovery').slideDown(200);
                }
            }
        }).fail(function () {
            restore();
            renderResult($result, i18n.networkError || 'Network error.', 'error');
        });
    });

    // 409 recovery: delete orphaned Level 2 account with pasted API key.
    $(document).on('click', '#floynk-onboarding-delete-account', function (e) {
        e.preventDefault();

        if (typeof window.floynkRunAccountDeletion !== 'function') {
            return;
        }

        window.floynkRunAccountDeletion({
            getApiKey: function () {
                return $('#floynk-onboarding-recovery-key').val().trim();
            },
            $btn: $(this),
            $result: $('#floynk-onboarding-recovery-result'),
            reloadOnSuccess: false,
            onSuccess: function () {
                $('#floynk-onboarding-recovery').slideUp(200);
                $('#floynk-onboarding-create-result').empty();
            }
        });
    });

    // Manual API key entry (right box).
    $(document).on('click', '#floynk-onboarding-save-key', function (e) {
        e.preventDefault();
        var $btn = $(this);
        var $result = $('#floynk-onboarding-save-key-result');
        var apiKey = $('#floynk-onboarding-existing-key').val().trim();

        $result.empty();

        if (!apiKey) {
            renderResult($result, 'Please enter an API key.', 'error');
            return;
        }

        var restore = setBusy($btn, i18n.verifying || 'Verifying...');

        $.post(floynkOnboarding.ajaxUrl, {
            action: 'floynk_onboarding_set_api_key',
            nonce: floynkOnboarding.nonce,
            api_key: apiKey
        }).done(function (response) {
            restore();
            if (response && response.success) {
                renderResult($result, i18n.saved || 'Connected!', 'success');
                setTimeout(function () { showStep('bolcom'); }, 600);
            } else {
                var message = (response && response.data && response.data.message) || '';
                renderResult($result, message || (i18n.networkError || 'Network error.'), 'error');
            }
        }).fail(function () {
            restore();
            renderResult($result, i18n.networkError || 'Network error.', 'error');
        });
    });

    $(document).on('click', '#floynk-onboarding-copy-key', function (e) {
        e.preventDefault();
        var key = $('#floynk-onboarding-key-value').text();
        copyToClipboard(key).then(function () {
            var $btn = $('#floynk-onboarding-copy-key');
            var original = $btn.text();
            $btn.text(i18n.copied || 'Copied!');
            setTimeout(function () { $btn.text(original); }, 1500);
        }, function () {
            window.alert(i18n.copyFailed || 'Could not copy — please select manually.');
        });
    });

    // "Continue" buttons that just advance the wizard step (no server work
    // beyond persisting the step) go through the advance AJAX endpoint so
    // a refresh lands the user in the right place.
    $(document).on('click', '[data-onboarding-next]', function (e) {
        e.preventDefault();
        var step = $(this).data('onboarding-next');
        if (STEPS.indexOf(step) === -1) {
            return;
        }

        $.post(floynkOnboarding.ajaxUrl, {
            action: 'floynk_onboarding_advance',
            nonce: floynkOnboarding.nonce,
            step: step
        }).always(function () {
            showStep(step);
        });
    });

    // ------------------------------------------------------------------
    // Step 2: Bol.com
    // ------------------------------------------------------------------

    $(document).on('change', '#floynk-onb-bol-country', function () {
        if ($(this).val() === 'ALL') {
            $('#floynk-onb-bol-focus-row').slideDown(150);
        } else {
            $('#floynk-onb-bol-focus-row').slideUp(150);
        }
    });

    $(document).on('click', '#floynk-onb-verify-bolcom', function (e) {
        e.preventDefault();
        var $btn = $(this);
        var $result = $('#floynk-onb-verify-result');
        var clientId = $('#floynk-onb-bol-client-id').val().trim();
        var clientSecret = $('#floynk-onb-bol-client-secret').val().trim();

        $result.empty();

        if (!clientId || !clientSecret) {
            renderResult($result, i18n.missingCreds || 'Please enter both Client ID and Client Secret.', 'error');
            return;
        }

        var restore = setBusy($btn, i18n.verifying || 'Verifying...');

        $.post(floynkOnboarding.ajaxUrl, {
            action: 'floynk_verify_bolcom',
            nonce: floynkOnboarding.bolcomNonce,
            client_id: clientId,
            client_secret: clientSecret
        }).done(function (response) {
            restore();
            if (response && response.success) {
                verifiedBolcom = response.data || {};
                renderResult($result, 'Credentials verified!', 'success');
                $('#floynk-onb-bol-name').val(verifiedBolcom.seller_name || '');
                $('#floynk-onb-bolcom-configure').slideDown(200);
            } else {
                var message = (response && response.data && response.data.message) || '';
                renderResult($result, message || (i18n.networkError || 'Network error.'), 'error');
            }
        }).fail(function () {
            restore();
            renderResult($result, i18n.networkError || 'Network error.', 'error');
        });
    });

    $(document).on('click', '#floynk-onb-save-bolcom', function (e) {
        e.preventDefault();
        var $btn = $(this);
        var $result = $('#floynk-onb-save-result');
        var accountName = $('#floynk-onb-bol-name').val().trim();
        var offeringCountry = $('#floynk-onb-bol-country').val();

        $result.empty();

        if (!accountName) {
            renderResult($result, i18n.missingName || 'Please enter an account name.', 'error');
            return;
        }

        var payload = {
            action: 'floynk_create_bolcom',
            nonce: floynkOnboarding.bolcomNonce,
            client_id: $('#floynk-onb-bol-client-id').val().trim(),
            client_secret: $('#floynk-onb-bol-client-secret').val().trim(),
            name: accountName,
            seller_id: verifiedBolcom.seller_id || '',
            offering_country: offeringCountry
        };
        if (offeringCountry === 'ALL') {
            payload.repricer_focus_country = $('#floynk-onb-bol-focus').val();
        }

        var restore = setBusy($btn, i18n.saving || 'Saving...');

        $.post(floynkOnboarding.ajaxUrl, payload).done(function (response) {
            if (response && response.success) {
                renderResult($result, 'Saved!', 'success');

                // Persist the advance server-side so a refresh lands on
                // the import step, then transition client-side.
                $.post(floynkOnboarding.ajaxUrl, {
                    action: 'floynk_onboarding_advance',
                    nonce: floynkOnboarding.nonce,
                    step: 'import'
                }).always(function () {
                    setTimeout(function () { showStep('import'); }, 500);
                });
            } else {
                restore();
                var message = (response && response.data && response.data.message) || '';
                renderResult($result, message || (i18n.networkError || 'Network error.'), 'error');
            }
        }).fail(function () {
            restore();
            renderResult($result, i18n.networkError || 'Network error.', 'error');
        });
    });

    // ------------------------------------------------------------------
    // Step 3: Import offers
    // ------------------------------------------------------------------

    var importTaskIds = [];
    var importPollInterval = null;

    $('#floynk-start-import').on('click', function () {
        var $btn = $(this);
        $btn.prop('disabled', true).text(i18n.importing || 'Importing...');
        $('.floynk-import-progress').show();
        $('.floynk-import-status-text').text(i18n.importStarting || 'Starting import...');

        $.post(floynkOnboarding.ajaxUrl, {
            action: 'floynk_trigger_import',
            nonce: floynkOnboarding.nonce,
        }, function (response) {
            if (response.success && response.data) {
                // Backend returns task_ids array; fall back to single task_id
                importTaskIds = response.data.task_ids || [];
                if (importTaskIds.length === 0 && response.data.task_id) {
                    importTaskIds = [response.data.task_id];
                }
                if (importTaskIds.length > 0) {
                    pollImportStatus();
                }
            } else {
                $btn.prop('disabled', false).text(i18n.startImport || 'Start Import');
                $('.floynk-import-status-text').text(
                    (response.data && response.data.message) || 'Import failed.'
                );
            }
        }).fail(function () {
            $btn.prop('disabled', false).text(i18n.startImport || 'Start Import');
            $('.floynk-import-status-text').text(i18n.networkError || 'Network error.');
        });
    });

    function pollImportStatus() {
        var importPollFailures = 0;
        var MAX_POLL_FAILURES = 3;
        var completedTasks = {};
        var taskResults = {};

        function stopPollingWithError(message) {
            if (importPollInterval) {
                clearInterval(importPollInterval);
                importPollInterval = null;
            }
            $('.floynk-import-progress').hide();
            $('.floynk-import-done').show();
            $('.floynk-import-result-text')
                .text(message)
                .css('color', '#dc3232');
            $('#floynk-start-import').prop('disabled', false)
                .text(i18n.retryImport || 'Retry Import');
        }

        function getAggregatedProgress() {
            var totalProcessed = 0;
            var totalItems = 0;
            var i, taskId;
            for (i = 0; i < importTaskIds.length; i++) {
                taskId = importTaskIds[i];
                if (taskResults[taskId]) {
                    totalProcessed += taskResults[taskId].items_processed || 0;
                    totalItems += taskResults[taskId].total_items || 0;
                }
            }
            return { processed: totalProcessed, total: totalItems };
        }

        function areAllTasksDone() {
            var i;
            for (i = 0; i < importTaskIds.length; i++) {
                if (!completedTasks[importTaskIds[i]]) {
                    return false;
                }
            }
            return true;
        }

        function getFirstIncompleteTaskId() {
            var i;
            for (i = 0; i < importTaskIds.length; i++) {
                if (!completedTasks[importTaskIds[i]]) {
                    return importTaskIds[i];
                }
            }
            return null;
        }

        function hasAnyFailed() {
            var i, taskId;
            for (i = 0; i < importTaskIds.length; i++) {
                taskId = importTaskIds[i];
                if (taskResults[taskId] && taskResults[taskId].status === 'error') {
                    return true;
                }
            }
            return false;
        }

        importPollInterval = setInterval(function () {
            var currentTaskId = getFirstIncompleteTaskId();
            if (!currentTaskId) {
                clearInterval(importPollInterval);
                importPollInterval = null;
                return;
            }

            $.get(floynkOnboarding.ajaxUrl, {
                action: 'floynk_import_status',
                nonce: floynkOnboarding.nonce,
                task_id: currentTaskId,
            }, function (response) {
                if (!response.success) {
                    importPollFailures++;
                    if (importPollFailures >= MAX_POLL_FAILURES) {
                        stopPollingWithError(i18n.importFailed || 'Import failed. Please try again.');
                    }
                    return;
                }

                // Reset failure counter on successful response.
                importPollFailures = 0;

                var data = response.data;
                taskResults[currentTaskId] = data;

                // Update progress bar with aggregated totals.
                var agg = getAggregatedProgress();
                var pct = agg.total > 0 ? Math.round((agg.processed / agg.total) * 100) : 0;

                $('.floynk-progress-bar__fill').css('width', pct + '%');
                $('.floynk-import-status-text').text(
                    (i18n.importProgress || 'Imported {processed} of {total} offers...')
                        .replace('{processed}', agg.processed)
                        .replace('{total}', agg.total)
                );

                if (data.status === 'completed' || data.status === 'error') {
                    completedTasks[currentTaskId] = true;

                    if (areAllTasksDone()) {
                        clearInterval(importPollInterval);
                        importPollInterval = null;
                        $('.floynk-import-progress').hide();
                        $('.floynk-import-done').show();

                        if (hasAnyFailed()) {
                            $('.floynk-import-result-text').text(
                                i18n.importFailed || 'Import failed. Please try again.'
                            ).css('color', '#dc3232');
                            $('#floynk-start-import').prop('disabled', false)
                                .text(i18n.retryImport || 'Retry Import');
                        } else {
                            var finalAgg = getAggregatedProgress();
                            $('.floynk-import-result-text').text(
                                (i18n.importComplete || 'Successfully imported {total} offers.')
                                    .replace('{total}', finalAgg.processed)
                            );
                            // Enable continue button.
                            $('.floynk-onboarding__step[data-step="import"] .floynk-onboarding__next')
                                .prop('disabled', false);
                            // Advance onboarding state server-side.
                            $.post(floynkOnboarding.ajaxUrl, {
                                action: 'floynk_onboarding_advance',
                                nonce: floynkOnboarding.nonce,
                                step: 'strategy'
                            });
                        }
                    }
                }
            }).fail(function () {
                importPollFailures++;
                if (importPollFailures >= MAX_POLL_FAILURES) {
                    stopPollingWithError(i18n.networkError || 'Network error. Please try again.');
                }
            });
        }, 2000);
    }

    // Continue button on the import step navigates to strategy.
    $(document).on('click', '.floynk-onboarding__step[data-step="import"] .floynk-onboarding__next', function (e) {
        e.preventDefault();
        showStep('strategy');
    });

    // ------------------------------------------------------------------
    // Step 4: Strategy
    // ------------------------------------------------------------------

    $(document).on('click', '.floynk-onboarding__strategy', function (e) {
        e.preventDefault();
        var $btn = $(this);
        var strategy = $btn.data('strategy');
        var $result = $('#floynk-onb-strategy-result');
        $result.empty();

        // Visually mark this card as the active choice while the AJAX call
        // runs so the click feels responsive even on slow backends.
        $('.floynk-onboarding__strategy').removeClass('is-chosen');
        $btn.addClass('is-chosen');

        $('.floynk-onboarding__strategy').prop('disabled', true);
        renderResult($result, i18n.applying || 'Applying...', 'success');

        $.post(floynkOnboarding.ajaxUrl, {
            action: 'floynk_onboarding_apply_strategy',
            nonce: floynkOnboarding.nonce,
            strategy: strategy
        }).done(function (response) {
            $('.floynk-onboarding__strategy').prop('disabled', false);
            if (response && response.success) {
                setTimeout(function () { showStep('done'); }, 400);
            } else {
                $btn.removeClass('is-chosen');
                var message = (response && response.data && response.data.message) || '';
                renderResult($result, message || (i18n.networkError || 'Network error.'), 'error');
            }
        }).fail(function () {
            $('.floynk-onboarding__strategy').prop('disabled', false);
            $btn.removeClass('is-chosen');
            renderResult($result, i18n.networkError || 'Network error.', 'error');
        });
    });

    // ------------------------------------------------------------------
    // Skip link
    // ------------------------------------------------------------------

    $(document).on('click', '[data-onboarding-skip]', function (e) {
        e.preventDefault();
        $.post(floynkOnboarding.ajaxUrl, {
            action: 'floynk_onboarding_skip',
            nonce: floynkOnboarding.nonce
        }).done(function (response) {
            var target = (response && response.data && response.data.redirect) || floynkOnboarding.dashboardUrl;
            window.location.href = target;
        }).fail(function () {
            window.location.href = floynkOnboarding.dashboardUrl;
        });
    });

})(jQuery);
