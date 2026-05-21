/**
 * Floynk Repricer Metabox
 *
 * Handles repricer metabox interactions on the product detail page:
 * - Save repricer settings per account
 * - Hunt now / restore actions
 * - Active toggle
 * - Markup <-> markup percentage recalculation
 *
 * @package Floynk
 * @since 1.3.0
 */
(function($) {
    'use strict';

    var FloynkRepricerMetabox = {
        init: function() {
            this.bindEvents();
        },

        bindEvents: function() {
            $(document).on('click', '.floynk-repricer-save', this.handleSave.bind(this));
            $(document).on('click', '.floynk-repricer-hunt', this.handleHunt.bind(this));
            $(document).on('click', '.floynk-repricer-restore', this.handleRestore.bind(this));
            $(document).on('change', '.floynk-repricer-active', this.handleToggle.bind(this));
            $(document).on('change', '.floynk-repricer-markup', this.recalcMarkupPercentage.bind(this));
            $(document).on('change', '.floynk-repricer-markup-pct', this.recalcMarkup.bind(this));
            $(document).on('click', '.floynk-repricer-metabox .floynk-activate-repricer', this.handleActivate.bind(this));
        },

        handleActivate: function(e) {
            e.preventDefault();
            var $btn = $(e.currentTarget);
            if ($btn.prop('disabled')) return;

            var productId = $btn.data('product-id');
            var i18n = floynkRepricer.i18n || {};
            var originalLabel = $btn.text();

            $btn.prop('disabled', true).text(i18n.activating || 'Activating...');

            $.ajax({
                url: floynkRepricer.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'floynk_activate_repricer',
                    product_id: productId,
                    nonce: floynkRepricer.nonce
                }
            }).done(function(response) {
                if (response && response.success) {
                    // Reload so the metabox re-renders with full repricer details.
                    location.reload();
                } else {
                    var msg = (response && response.data && response.data.message)
                        || i18n.activationFailed
                        || 'Activation failed. Please try again.';
                    alert(msg);
                    $btn.prop('disabled', false).text(originalLabel);
                }
            }).fail(function() {
                alert(i18n.activationFailed || 'Activation failed. Please try again.');
                $btn.prop('disabled', false).text(originalLabel);
            });
        },

        handleSave: function(e) {
            e.preventDefault();
            var $btn = $(e.currentTarget);
            var repricerId = $btn.data('repricer-id');
            var $section = $btn.closest('.floynk-repricer-account');

            var prefix = 'floynk_repricer[' + repricerId + ']';
            var minPriceVal = $section.find('[name="' + prefix + '[min_price_override]"]').val() || null;
            var data = {
                min_price_override: minPriceVal,
                max_price: $section.find('[name="' + prefix + '[max_price]"]').val() || null,
                allow_min_price_override: minPriceVal !== null && parseFloat(minPriceVal) > 0,
            };

            // Only include Level 3+ fields if they exist in the DOM
            var $shipping = $section.find('[name="' + prefix + '[shipping_cost]"]');
            var $markup = $section.find('[name="' + prefix + '[markup]"]');
            var $markupPct = $section.find('[name="' + prefix + '[markup_percentage]"]');
            if ($shipping.length) { data.shipping_cost = $shipping.val() || null; }
            if ($markup.length) { data.markup = $markup.val() || null; }
            if ($markupPct.length) { data.markup_percentage = $markupPct.val() || null; }

            $btn.prop('disabled', true).text(floynkRepricer.i18n.saving);

            wp.apiFetch({
                path: '/floynk/v1/repricers/' + repricerId,
                method: 'PATCH',
                data: data,
            }).then(function() {
                $btn.text(floynkRepricer.i18n.saved);
                setTimeout(function() {
                    $btn.prop('disabled', false).text(floynkRepricer.i18n.save);
                }, 2000);
            }).catch(function(error) {
                $btn.prop('disabled', false).text(floynkRepricer.i18n.save);
                alert(error.message || floynkRepricer.i18n.error);
            });
        },

        handleHunt: function(e) {
            e.preventDefault();
            var $btn = $(e.currentTarget);
            var repricerId = $btn.data('repricer-id');

            wp.apiFetch({
                path: '/floynk/v1/repricers/' + repricerId + '/hunt',
                method: 'POST',
            }).then(function() {
                $btn.text(floynkRepricer.i18n.huntScheduled);
                setTimeout(function() {
                    $btn.text(floynkRepricer.i18n.huntNow);
                }, 3000);
            }).catch(function(error) {
                alert(error.message || floynkRepricer.i18n.error);
            });
        },

        handleRestore: function(e) {
            e.preventDefault();
            if (!confirm(floynkRepricer.i18n.confirmRestore)) {
                return;
            }

            var repricerId = $(e.currentTarget).data('repricer-id');

            wp.apiFetch({
                path: '/floynk/v1/repricers/' + repricerId + '/restore',
                method: 'POST',
            }).then(function() {
                location.reload();
            }).catch(function(error) {
                alert(error.message || floynkRepricer.i18n.error);
            });
        },

        handleToggle: function(e) {
            var $checkbox = $(e.currentTarget);
            var repricerId = $checkbox.data('repricer-id');

            wp.apiFetch({
                path: '/floynk/v1/repricers/' + repricerId + '/activate',
                method: 'POST',
            }).catch(function(error) {
                // Revert the checkbox on failure
                $checkbox.prop('checked', !$checkbox.is(':checked'));
                alert(error.message || floynkRepricer.i18n.error);
            });
        },

        recalcMarkupPercentage: function(e) {
            var $section = $(e.currentTarget).closest('.floynk-repricer-account');
            var markup = parseFloat($(e.currentTarget).val()) || 0;
            var price = parseFloat($section.data('repricer-price'));
            if (!price || price <= 0) return;
            $section.find('.floynk-repricer-markup-pct').val(((markup / price) * 100).toFixed(2));
        },

        recalcMarkup: function(e) {
            var $section = $(e.currentTarget).closest('.floynk-repricer-account');
            var pct = parseFloat($(e.currentTarget).val()) || 0;
            var price = parseFloat($section.data('repricer-price'));
            if (!price || price <= 0) return;
            $section.find('.floynk-repricer-markup').val(((pct / 100) * price).toFixed(2));
        },
    };

    $(document).ready(function() {
        FloynkRepricerMetabox.init();
    });
})(jQuery);
