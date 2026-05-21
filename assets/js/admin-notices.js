/**
 * Floynk Admin Notices JavaScript
 *
 * Handles AJAX dismissal of persistent admin notices.
 *
 * @package Floynk
 * @since 1.0.0
 */

(function($) {
    'use strict';

    /**
     * FloynkNotices object for handling admin notices.
     */
    var FloynkNotices = {

        /**
         * Initialize the notices handler.
         */
        init: function() {
            this.bindEvents();
        },

        /**
         * Bind event handlers.
         */
        bindEvents: function() {
            // Handle dismiss button click on Floynk notices
            $(document).on('click', '.floynk-notice.is-dismissible .notice-dismiss', this.handleDismiss);
        },

        /**
         * Handle dismiss button click.
         *
         * @param {Event} e Click event.
         */
        handleDismiss: function(e) {
            var $notice = $(this).closest('.floynk-notice');
            var noticeId = $notice.data('notice-id');
            var nonce = $notice.data('nonce');

            // If no notice ID, let WordPress handle the standard dismiss
            if (!noticeId) {
                return;
            }

            // Send AJAX request to remember the dismissal
            $.ajax({
                url: floynkNotices.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'floynk_dismiss_notice',
                    notice_id: noticeId,
                    nonce: nonce
                },
                success: function(response) {
                    if (floynkNotices.debug && response.success) {
                        console.log('Floynk: Notice dismissed:', noticeId);
                    }
                },
                error: function(xhr, status, error) {
                    if (floynkNotices.debug) {
                        console.error('Floynk: Failed to dismiss notice:', error);
                    }
                }
            });
        }
    };

    // Initialize when document is ready
    $(document).ready(function() {
        // Check if the localization object exists
        if (typeof floynkNotices !== 'undefined') {
            FloynkNotices.init();
        }
    });

})(jQuery);
