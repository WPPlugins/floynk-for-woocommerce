<?php
namespace Floynk\Core;

use Floynk\Services\AccountDeletionService;

/**
 * Fired during plugin deactivation.
 *
 * @since 1.0.0
 */
class Deactivator {

    /**
     * Deactivate the plugin and clear local WordPress data.
     *
     * For free (Level 2) accounts, attempts DELETE /plugin/deregister/ first
     * so orphaned backend registrations do not block reinstall. Local data is
     * always cleared even when the API call fails.
     *
     * @since 1.0.0
     */
    public static function deactivate() {
        AccountDeletionService::attempt_level2_deregister_on_deactivation();
        AccountDeletionService::clear_local_data();

        $legacy_hook = 'floynk_hourly_product_sync';
        $timestamp = wp_next_scheduled($legacy_hook);
        if ($timestamp) {
            wp_unschedule_event($timestamp, $legacy_hook);
        }

        wp_cache_flush();
    }
}
