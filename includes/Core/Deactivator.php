<?php
namespace Floynk\Core;

/**
 * Fired during plugin deactivation.
 *
 * @since 1.0.0
 */
class Deactivator {

    /**
     * Deactivate the plugin and clear local WordPress data.
     *
     * Only local WP options, product meta, and transients are removed.
     * The merchant's Floynk account itself is not touched — account
     * deletion is done from the Floynk dashboard, not on plugin deactivation.
     *
     * @since 1.0.0
     */
    public static function deactivate() {
        self::clear_local_data();

        // Clear any legacy cron jobs scheduled by earlier versions.
        $legacy_hook = 'floynk_hourly_product_sync';
        $timestamp = wp_next_scheduled($legacy_hook);
        if ($timestamp) {
            wp_unschedule_event($timestamp, $legacy_hook);
        }

        wp_cache_flush();
    }

    /**
     * Clear all plugin data from WordPress.
     */
    private static function clear_local_data() {
        // Delete plugin options
        delete_option('floynk_settings');
        delete_option('floynk_api_key');
        delete_option('floynk_store_name');
        delete_option('floynk_connection_status');
        delete_option('floynk_onboarding_state');

        // Delete product meta
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Deactivation cleanup.
        $wpdb->query(
            "DELETE FROM {$wpdb->postmeta} WHERE meta_key LIKE '_floynk_%'"
        );

        // Clear transients
        self::clear_transients();
    }

    /**
     * Clear all Floynk transients.
     */
    private static function clear_transients() {
        global $wpdb;
        $transient_prefix = '_transient_floynk_';
        $transient_timeout_prefix = '_transient_timeout_floynk_';
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Deactivation cleanup.
        $wpdb->query($wpdb->prepare(
            "DELETE FROM $wpdb->options WHERE option_name LIKE %s OR option_name LIKE %s",
            $wpdb->esc_like($transient_prefix) . '%',
            $wpdb->esc_like($transient_timeout_prefix) . '%'
        ));
    }
}
