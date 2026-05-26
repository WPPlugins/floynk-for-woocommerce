/**
 * Shared Floynk account deletion flow (DELETE /plugin/deregister/).
 *
 * Used by Settings and onboarding recovery. Expects floynkAccountDeletion
 * localized by AccountDeletionI18n::get_script_localization().
 */
(function ($, window) {
    'use strict';

    var config = window.floynkAccountDeletion || {};

    /**
     * Run the delete-account AJAX flow.
     *
     * @param {Object} options
     * @param {Function} options.getApiKey Returns trimmed API key string.
     * @param {jQuery} options.$btn Button that triggered the action.
     * @param {jQuery} [options.$result] Optional inline result container.
     * @param {boolean} [options.reloadOnSuccess] Reload page after success.
     * @param {Function} [options.onSuccess] Called after successful delete.
     */
    function runDeleteAccount(options) {
        var i18n = config.i18n || {};
        var confirmMsg = i18n.confirmDeleteAccount || 'This permanently deletes your Floynk account. Continue?';

        if (!window.confirm(confirmMsg)) {
            return;
        }

        var apiKey = options.getApiKey ? options.getApiKey() : '';
        if (!apiKey) {
            if (options.$result && options.$result.length) {
                options.$result.html(
                    '<span style="color: #dc3232;">' +
                        (i18n.enterKeyToDelete || 'Please enter your API key.') +
                    '</span>'
                );
            }
            return;
        }

        var $btn = options.$btn;
        var originalText = $btn.text();
        $btn.prop('disabled', true).text(i18n.deletingAccount || 'Deleting account...');

        if (options.$result && options.$result.length) {
            options.$result.empty();
        }

        $.ajax({
            url: config.ajaxUrl || window.ajaxurl,
            type: 'POST',
            data: {
                action: 'floynk_delete_account',
                nonce: config.nonce || '',
                api_key: apiKey
            },
            success: function (response) {
                if (response && response.success) {
                    var message = (response.data && response.data.message) || i18n.deleteAccountSuccess || 'Deleted.';

                    if (options.$result && options.$result.length) {
                        options.$result.html('<span style="color: #46b450;">' + message + '</span>');
                    }

                    if (typeof options.onSuccess === 'function') {
                        options.onSuccess(response);
                    }

                    if (options.reloadOnSuccess) {
                        window.setTimeout(function () {
                            window.location.reload();
                        }, 800);
                    } else {
                        $btn.prop('disabled', false).text(originalText);
                    }
                } else {
                    $btn.prop('disabled', false).text(originalText);
                    var errorMessage = (response && response.data && response.data.message) || i18n.error || 'Error';
                    if (options.$result && options.$result.length) {
                        options.$result.html('<span style="color: #dc3232;">' + errorMessage + '</span>');
                    }
                }
            },
            error: function (xhr) {
                $btn.prop('disabled', false).text(originalText);
                var errorMessage =
                    (xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message) ||
                    i18n.error ||
                    'Error';
                if (options.$result && options.$result.length) {
                    options.$result.html('<span style="color: #dc3232;">' + errorMessage + '</span>');
                }
            }
        });
    }

    window.floynkRunAccountDeletion = runDeleteAccount;
})(jQuery, window);
