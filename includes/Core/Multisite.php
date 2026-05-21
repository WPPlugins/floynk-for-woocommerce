<?php
namespace Floynk\Core;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Multisite Support Handler
 *
 * This class provides functionality for WordPress Multisite environments,
 * including proper site switching, network-wide activation/deactivation,
 * and handling of new/deleted sites.
 *
 * @since      1.0.0
 * @package    Floynk
 * @subpackage Floynk/Core
 */
class Multisite {

    /**
     * Check if the current WordPress installation is a multisite.
     *
     * @since 1.0.0
     * @return bool True if multisite, false otherwise.
     */
    public static function is_multisite(): bool {
        return \is_multisite();
    }

    /**
     * Check if the plugin is network activated.
     *
     * @since 1.0.0
     * @return bool True if network activated, false otherwise.
     */
    public static function is_network_activated(): bool {
        if (!self::is_multisite()) {
            return false;
        }

        if (!\function_exists('is_plugin_active_for_network')) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }

        return \is_plugin_active_for_network(FLOYNK_PLUGIN_BASENAME);
    }

    /**
     * Get all site IDs in the network.
     *
     * @since 1.0.0
     * @return array Array of site IDs.
     */
    public static function get_all_site_ids(): array {
        if (!self::is_multisite()) {
            return [\get_current_blog_id()];
        }

        $sites = \get_sites([
            'fields'   => 'ids',
            'number'   => 0, // No limit
            'archived' => 0,
            'spam'     => 0,
            'deleted'  => 0,
        ]);

        return $sites;
    }

    /**
     * Run a callback on all sites in the network.
     *
     * This method handles proper site switching and restores the original
     * site context after execution.
     *
     * @since 1.0.0
     * @param callable $callback The callback to run on each site.
     * @param array    $args     Optional arguments to pass to the callback.
     * @return array Array of results keyed by site ID.
     */
    public static function run_on_all_sites(callable $callback, array $args = []): array {
        $results = [];

        if (!self::is_multisite()) {
            // Single site - just run the callback
            $results[\get_current_blog_id()] = \call_user_func_array($callback, $args);
            return $results;
        }

        $original_blog_id = \get_current_blog_id();
        $site_ids = self::get_all_site_ids();

        foreach ($site_ids as $site_id) {
            \switch_to_blog($site_id);

            try {
                $results[$site_id] = \call_user_func_array($callback, $args);
            } catch (\Exception $e) {
                $results[$site_id] = new \WP_Error(
                    'floynk_multisite_error',
                    \sprintf(
                        /* translators: 1: Site ID 2: Error message */
                        \__('Error on site %1$d: %2$s', 'floynk-for-woocommerce'),
                        $site_id,
                        $e->getMessage()
                    )
                );
                \floynk_log(\sprintf('Multisite error on site %d: %s', $site_id, $e->getMessage()), 'error');
            }
        }

        // Restore original blog context
        \switch_to_blog($original_blog_id);
        \restore_current_blog();

        return $results;
    }

    /**
     * Run a callback on a specific site.
     *
     * This method handles proper site switching and restores the original
     * site context after execution.
     *
     * @since 1.0.0
     * @param int      $site_id  The site ID to run the callback on.
     * @param callable $callback The callback to run.
     * @param array    $args     Optional arguments to pass to the callback.
     * @return mixed The result of the callback.
     */
    public static function run_on_site(int $site_id, callable $callback, array $args = []) {
        if (!self::is_multisite()) {
            return \call_user_func_array($callback, $args);
        }

        $original_blog_id = \get_current_blog_id();

        // Only switch if we're not already on the target site
        if ($original_blog_id !== $site_id) {
            \switch_to_blog($site_id);
        }

        try {
            $result = \call_user_func_array($callback, $args);
        } catch (\Exception $e) {
            $result = new \WP_Error(
                'floynk_multisite_error',
                $e->getMessage()
            );
            \floynk_log(\sprintf('Multisite error on site %d: %s', $site_id, $e->getMessage()), 'error');
        }

        // Restore original blog context if we switched
        if ($original_blog_id !== $site_id) {
            \restore_current_blog();
        }

        return $result;
    }

    /**
     * Handle activation for a single site during network activation.
     *
     * @since 1.0.0
     * @return bool True on success.
     */
    public static function activate_for_site(): bool {
        try {
            Activator::activate();
            return true;
        } catch (\Exception $e) {
            \floynk_log(\sprintf('Activation error on site %d: %s', \get_current_blog_id(), $e->getMessage()), 'error');
            return false;
        }
    }

    /**
     * Handle deactivation for a single site during network deactivation.
     *
     * @since 1.0.0
     * @return bool True on success.
     */
    public static function deactivate_for_site(): bool {
        try {
            Deactivator::deactivate();
            return true;
        } catch (\Exception $e) {
            \floynk_log(\sprintf('Deactivation error on site %d: %s', \get_current_blog_id(), $e->getMessage()), 'error');
            return false;
        }
    }

    /**
     * Perform cleanup for a single site during uninstallation.
     *
     * @since 1.0.0
     * @return bool True on success.
     */
    public static function uninstall_for_site(): bool {
        global $wpdb;

        try {
            // Delete options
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
            ];

            foreach ($options as $option) {
                \delete_option($option);
            }

            // Delete post meta
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->postmeta} WHERE meta_key LIKE %s", $wpdb->esc_like('_floynk_') . '%'));
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->postmeta} WHERE meta_key LIKE %s", $wpdb->esc_like('floynk_') . '%'));

            // Delete user meta
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->usermeta} WHERE meta_key LIKE %s", $wpdb->esc_like('_floynk_') . '%'));
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->usermeta} WHERE meta_key LIKE %s", $wpdb->esc_like('floynk_') . '%'));

            // Delete database tables
            $tables = [
                $wpdb->prefix . 'floynk_sync_log',
                $wpdb->prefix . 'floynk_product_map',
            ];

            foreach ($tables as $table) {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                $wpdb->query("DROP TABLE IF EXISTS {$table}");
            }

            // Delete transients
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $wpdb->query(
                $wpdb->prepare(
                    "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
                    $wpdb->esc_like('_transient_floynk_') . '%',
                    $wpdb->esc_like('_transient_timeout_floynk_') . '%'
                )
            );

            // Clear scheduled cron jobs
            $cron_hooks = [
                'floynk_hourly_product_sync',
            ];

            foreach ($cron_hooks as $hook) {
                \wp_clear_scheduled_hook($hook);
            }

            // Clear cache
            \wp_cache_flush();

            return true;
        } catch (\Exception $e) {
            \floynk_log(\sprintf('Uninstall error on site %d: %s', \get_current_blog_id(), $e->getMessage()), 'error');
            return false;
        }
    }

    /**
     * Handle new site creation in multisite network.
     *
     * When a new site is created and the plugin is network activated,
     * this will set up the plugin for the new site.
     *
     * @since 1.0.0
     * @param int $blog_id The new site ID.
     * @return void
     */
    public static function on_new_site_created(int $blog_id): void {
        if (!self::is_network_activated()) {
            return;
        }

        self::run_on_site($blog_id, [self::class, 'activate_for_site']);

        \floynk_log(\sprintf('Plugin activated for new site: %d', $blog_id), 'info');
    }

    /**
     * Handle site deletion in multisite network.
     *
     * When a site is being deleted, this will clean up plugin data
     * before the site is removed.
     *
     * @since 1.0.0
     * @param int $blog_id The site ID being deleted.
     * @return void
     */
    public static function on_site_deleted(int $blog_id): void {
        // WordPress will handle table deletion automatically when dropping tables
        // with the site prefix, but we should clean up any options and transients
        self::run_on_site($blog_id, function() {
            // Delete options
            $options = [
                'floynk_version',
                'floynk_db_version',
                'floynk_settings',
                'floynk_connection_status',
                'floynk_site_id',
                'floynk_site_token',
                'floynk_requirement_errors',
            ];

            foreach ($options as $option) {
                \delete_option($option);
            }

            return true;
        });

        \floynk_log(\sprintf('Plugin data cleaned up for deleted site: %d', $blog_id), 'info');
    }

    /**
     * Register multisite-specific hooks.
     *
     * @since 1.0.0
     * @return void
     */
    public static function register_hooks(): void {
        if (!self::is_multisite()) {
            return;
        }

        // Handle new site creation (WordPress 5.1+)
        \add_action('wp_initialize_site', function($new_site) {
            self::on_new_site_created($new_site->blog_id);
        }, 999);

        // Handle site deletion (WordPress 5.1+)
        \add_action('wp_uninitialize_site', function($old_site) {
            self::on_site_deleted($old_site->blog_id);
        }, 10);

        // Legacy hooks for older WordPress versions
        \add_action('wpmu_new_blog', [self::class, 'on_new_site_created'], 999);
        \add_action('delete_blog', [self::class, 'on_site_deleted'], 10);
    }
}