<?php
/**
 * Floynk Uninstall Handler
 *
 * This file runs when the plugin is uninstalled (deleted) from WordPress.
 * It cleans up all plugin data including options, database tables, and meta.
 * Supports both single site and multisite installations.
 *
 * @package Floynk
 * @since   1.0.0
 */

// If uninstall not called from WordPress, exit
if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

// Verify user has permission to uninstall plugins
// Uses WordPress core manage_options capability (full admin access)
if (!current_user_can('manage_options')) {
    exit;
}

/**
 * Clean up plugin data for a single site.
 *
 * This removes:
 * - All plugin options from wp_options
 * - All plugin-specific post meta
 * - All plugin database tables
 * - All transients created by the plugin
 * - All user meta created by the plugin
 *
 * @return void
 */
function floynk_uninstall_single_site() {
    global $wpdb;

    /**
     * Delete all plugin options.
     *
     * This includes individual options and the main settings array.
     */
    $options = [
        'floynk_version',
        'floynk_db_version',
        'floynk_settings',
        'floynk_connection_status',
        'floynk_site_id',
        'floynk_site_token',
        'floynk_encrypted_token',
        'floynk_token_salt',
        'floynk_requirement_errors',
        'floynk_onboarding_state',
        'floynk_plan_level',
        'floynk_api_key',
        'floynk_store_name',
    ];

    foreach ($options as $option) {
        delete_option($option);
    }

    /**
     * Delete all plugin post meta.
     *
     * This removes meta data attached to posts/products.
     */
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Uninstall cleanup.
    $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->postmeta} WHERE meta_key LIKE %s", $wpdb->esc_like('_floynk_') . '%'));
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Uninstall cleanup.
    $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->postmeta} WHERE meta_key LIKE %s", $wpdb->esc_like('floynk_') . '%'));

    /**
     * Delete all plugin user meta.
     *
     * This removes any user-specific settings.
     */
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Uninstall cleanup.
    $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->usermeta} WHERE meta_key LIKE %s", $wpdb->esc_like('_floynk_') . '%'));
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Uninstall cleanup.
    $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->usermeta} WHERE meta_key LIKE %s", $wpdb->esc_like('floynk_') . '%'));

    /**
     * Delete all plugin database tables.
     *
     * These tables are created during plugin activation.
     */
    $tables = [
        $wpdb->prefix . 'floynk_sync_log',
        $wpdb->prefix . 'floynk_product_map',
    ];

    foreach ($tables as $table) {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Uninstall cleanup, table name from trusted source.
        $wpdb->query("DROP TABLE IF EXISTS {$table}");
    }

    /**
     * Delete all plugin transients.
     *
     * Transients are used for caching API responses and other temporary data.
     */
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Uninstall cleanup.
    $wpdb->query(
        $wpdb->prepare(
            "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
            $wpdb->esc_like('_transient_floynk_') . '%',
            $wpdb->esc_like('_transient_timeout_floynk_') . '%'
        )
    );

    /**
     * Clear scheduled cron jobs.
     *
     * Remove any scheduled events that the plugin created.
     */
    $cron_hooks = [
        'floynk_hourly_product_sync',
    ];

    foreach ($cron_hooks as $hook) {
        $timestamp = wp_next_scheduled($hook);
        if ($timestamp) {
            wp_unschedule_event($timestamp, $hook);
        }
        // Also clear all events with this hook
        wp_clear_scheduled_hook($hook);
    }

    /**
     * Clear object cache.
     *
     * Flush the WordPress object cache to remove any cached data.
     */
    wp_cache_flush();
}

/**
 * Handle multisite uninstallation.
 *
 * If this is a multisite installation, clean up data for all sites.
 * Otherwise, just clean up the current site.
 */
if (is_multisite()) {
    // Get all site IDs in the network
    $floynk_sites = get_sites([
        'fields'   => 'ids',
        'number'   => 0, // No limit
        'archived' => 0,
        'spam'     => 0,
        'deleted'  => 0,
    ]);

    $floynk_original_blog_id = get_current_blog_id();

    // Run uninstall on each site
    foreach ($floynk_sites as $floynk_site_id) {
        switch_to_blog($floynk_site_id);
        floynk_uninstall_single_site();
    }

    // Restore original site context
    switch_to_blog($floynk_original_blog_id);
    restore_current_blog();

    // Also delete network-wide options (if any)
    delete_site_option('floynk_network_version');
    delete_site_option('floynk_network_settings');
} else {
    // Single site uninstall
    floynk_uninstall_single_site();
}

/**
 * Fire action for additional cleanup.
 *
 * Allow other code to hook into the uninstall process.
 */
do_action('floynk_uninstalled');
