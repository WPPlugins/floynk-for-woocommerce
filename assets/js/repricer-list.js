/**
 * Floynk Repricer List Actions
 *
 * Handles quick row actions (hunt, toggle) and bulk actions
 * for repricers on the WooCommerce product list page.
 *
 * @package Floynk
 * @since 1.3.0
 */
jQuery(document).ready(function($) {
    'use strict';

    /**
     * Handle "Hunt now" quick action
     */
    $(document).on('click', '.floynk-action-hunt', function(e) {
        e.preventDefault();

        var $link = $(this);
        var repricerId = $link.data('repricer-id');

        if (!repricerId || $link.hasClass('floynk-row-action--processing')) {
            return;
        }

        $link.addClass('floynk-row-action--processing');
        var originalText = $link.text();
        $link.text(floynkRepricer.i18n.hunting || 'Hunting...');

        wp.apiFetch({
            path: '/floynk/v1/repricers/' + repricerId + '/hunt',
            method: 'POST',
        }).then(function() {
            $link.text(floynkRepricer.i18n.huntScheduled || 'Hunt scheduled');
            setTimeout(function() {
                $link.text(originalText).removeClass('floynk-row-action--processing');
            }, 3000);
        }).catch(function(error) {
            $link.text(originalText).removeClass('floynk-row-action--processing');
            alert(error.message || floynkRepricer.i18n.error || 'An error occurred');
        });
    });

    /**
     * Handle "Toggle repricer" quick action
     */
    $(document).on('click', '.floynk-action-toggle', function(e) {
        e.preventDefault();

        var $link = $(this);
        var repricerId = $link.data('repricer-id');

        if (!repricerId || $link.hasClass('floynk-row-action--processing')) {
            return;
        }

        $link.addClass('floynk-row-action--processing');
        var originalText = $link.text();
        $link.text(floynkRepricer.i18n.toggling || 'Toggling...');

        wp.apiFetch({
            path: '/floynk/v1/repricers/' + repricerId + '/activate',
            method: 'POST',
        }).then(function() {
            // Reload to show updated status
            location.reload();
        }).catch(function(error) {
            $link.text(originalText).removeClass('floynk-row-action--processing');
            alert(error.message || floynkRepricer.i18n.error || 'An error occurred');
        });
    });

    /**
     * Handle bulk actions
     * Intercepts the form submit when our bulk actions are selected
     */
    $(document).on('submit', '#posts-filter', function(e) {
        var action = $('select[name="action"]').val();
        var action2 = $('select[name="action2"]').val();
        var selectedAction = (action !== '-1') ? action : action2;

        var floynkActions = [
            'floynk_activate_repricer',
            'floynk_deactivate_repricer',
            'floynk_restore_prices'
        ];

        if (floynkActions.indexOf(selectedAction) === -1) {
            return; // Not a Floynk action, let WP handle normally
        }

        e.preventDefault();

        var $checkedBoxes = $('input[name="post[]"]:checked');
        if ($checkedBoxes.length === 0) {
            alert(floynkRepricer.i18n.noProductsSelected || 'Please select products first.');
            return;
        }

        var productIds = [];
        $checkedBoxes.each(function() {
            productIds.push($(this).val());
        });

        var confirmMsg = floynkRepricer.i18n.confirmBulk || 'Are you sure you want to perform this action on the selected products?';
        if (!confirm(confirmMsg)) {
            return;
        }

        // Collect unique repricer IDs from selected rows
        var repricerIdSet = {};
        productIds.forEach(function(productId) {
            var $row = $('#post-' + productId);
            $row.find('[data-repricer-id]').each(function() {
                var repricerId = $(this).data('repricer-id');
                if (repricerId) {
                    repricerIdSet[repricerId] = true;
                }
            });
        });
        var repricerIds = Object.keys(repricerIdSet).map(Number);

        if (repricerIds.length === 0) {
            alert(floynkRepricer.i18n.noRepricersFound || 'No repricers found for the selected products.');
            return;
        }

        if (selectedAction === 'floynk_restore_prices') {
            // Restore: call restore endpoint per repricer
            var completed = 0;
            var errors = 0;
            repricerIds.forEach(function(id) {
                wp.apiFetch({
                    path: '/floynk/v1/repricers/' + id + '/restore',
                    method: 'POST',
                }).then(function() {
                    completed++;
                    if (completed + errors === repricerIds.length) { location.reload(); }
                }).catch(function() {
                    errors++;
                    if (completed + errors === repricerIds.length) { location.reload(); }
                });
            });
        } else {
            // Activate/Deactivate: use bulk-update with explicit active value
            var targetActive = (selectedAction === 'floynk_activate_repricer');
            var updates = repricerIds.map(function(id) {
                return { id: id, changes: { active: targetActive } };
            });

            wp.apiFetch({
                path: '/floynk/v1/repricers/bulk-update',
                method: 'POST',
                data: { updates: updates },
            }).then(function() {
                location.reload();
            }).catch(function(error) {
                alert(error.message || floynkRepricer.i18n.error || 'An error occurred');
                location.reload();
            });
        }
    });
});
