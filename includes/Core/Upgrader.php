<?php
/**
 * Plugin Upgrader Class
 *
 * Handles version-specific migrations and database upgrades when the plugin
 * is updated to a new version.
 *
 * @package    Floynk
 * @subpackage Floynk/Core
 * @since      1.0.0
 */

namespace Floynk\Core;

// Exit if accessed directly.
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Upgrader Class
 *
 * This class is responsible for running upgrade routines when the plugin
 * version changes. It hooks into the upgrade actions fired by the main
 * plugin file.
 *
 * @since 1.0.0
 */
class Upgrader {

    /**
     * Constructor.
     *
     * Hooks into the upgrade actions.
     *
     * @since 1.0.0
     */
    public function __construct() {
        add_action('floynk_upgrade', [$this, 'run_upgrade'], 10, 2);
        add_action('floynk_db_upgrade', [$this, 'run_db_upgrade'], 10, 2);
    }

    /**
     * Run upgrade routines based on version changes.
     *
     * @since 1.0.0
     * @param string $from_version Version upgrading from.
     * @param string $to_version   Version upgrading to.
     */
    public function run_upgrade($from_version, $to_version) {
        // Log upgrade start
        if (function_exists('floynk_log')) {
            floynk_log(sprintf('Running upgrade from %s to %s', $from_version, $to_version), 'info');
        }

        // Run version-specific upgrades
        // Add new upgrade methods here as versions are released
        // Example:
        // if (version_compare($from_version, '1.1.0', '<')) {
        //     $this->upgrade_to_110();
        // }
        // if (version_compare($from_version, '1.2.0', '<')) {
        //     $this->upgrade_to_120();
        // }

        // First-time installation (from 0.0.0) - no migration needed
        if ($from_version === '0.0.0') {
            $this->first_install();
            return;
        }

        // Fire action for custom upgrade hooks
        do_action('floynk_after_upgrade', $from_version, $to_version);

        // Log upgrade complete
        if (function_exists('floynk_log')) {
            floynk_log('Upgrade completed successfully', 'info');
        }
    }

    /**
     * Run database upgrade routines.
     *
     * @since 1.0.0
     * @param string $from_version Database version upgrading from.
     * @param string $to_version   Database version upgrading to.
     */
    public function run_db_upgrade($from_version, $to_version) {
        // Log database upgrade start
        if (function_exists('floynk_log')) {
            floynk_log(sprintf('Running database upgrade from %s to %s', $from_version, $to_version), 'info');
        }

        // Run version-specific database upgrades
        // Add new upgrade methods here as database schema changes
        // Example:
        // if (version_compare($from_version, '1.1.0', '<')) {
        //     $this->db_upgrade_to_110();
        // }

        // Fire action for custom database upgrade hooks
        do_action('floynk_after_db_upgrade', $from_version, $to_version);

        // Log database upgrade complete
        if (function_exists('floynk_log')) {
            floynk_log('Database upgrade completed successfully', 'info');
        }
    }

    /**
     * Handle first-time installation.
     *
     * Run any setup that should only happen on initial installation.
     *
     * @since 1.0.0
     */
    private function first_install() {
        // Log first installation
        if (function_exists('floynk_log')) {
            floynk_log('First-time installation detected', 'info');
        }

        // Track installation date
        add_option('floynk_installed_date', current_time('mysql'));

        // Fire action for first install hooks
        do_action('floynk_first_install');
    }

    /**
     * Example upgrade method for version 1.1.0.
     *
     * This is a template showing how to structure version-specific upgrades.
     * Uncomment and modify when releasing version 1.1.0.
     *
     * @since 1.1.0
     */
    // private function upgrade_to_110() {
    //     // Migrate old option format to new format
    //     $old_value = get_option('floynk_old_option');
    //     if ($old_value !== false) {
    //         update_option('floynk_new_option', $old_value);
    //         delete_option('floynk_old_option');
    //     }
    //
    //     // Update default settings
    //     $settings = get_option('floynk_settings', []);
    //     if (!isset($settings['new_feature_enabled'])) {
    //         $settings['new_feature_enabled'] = true;
    //         update_option('floynk_settings', $settings);
    //     }
    // }

    /**
     * Example database upgrade method for version 1.1.0.
     *
     * This is a template showing how to structure database upgrades.
     * Uncomment and modify when schema changes are needed.
     *
     * @since 1.1.0
     */
    // private function db_upgrade_to_110() {
    //     global $wpdb;
    //
    //     // Add new column to existing table
    //     $table_name = $wpdb->prefix . 'floynk_product_map';
    //     $column_exists = $wpdb->get_results(
    //         $wpdb->prepare(
    //             "SHOW COLUMNS FROM {$table_name} LIKE %s",
    //             'new_column'
    //         )
    //     );
    //
    //     if (empty($column_exists)) {
    //         $wpdb->query(
    //             "ALTER TABLE {$table_name} ADD COLUMN new_column VARCHAR(255) DEFAULT NULL AFTER existing_column"
    //         );
    //     }
    // }

    /**
     * Check if a specific upgrade has been run.
     *
     * Useful for preventing duplicate upgrades.
     *
     * @since 1.0.0
     * @param string $upgrade_key Unique key for the upgrade.
     * @return bool True if upgrade has been run.
     */
    public static function has_upgrade_run($upgrade_key) {
        $completed_upgrades = get_option('floynk_completed_upgrades', []);
        return in_array($upgrade_key, $completed_upgrades, true);
    }

    /**
     * Mark an upgrade as completed.
     *
     * @since 1.0.0
     * @param string $upgrade_key Unique key for the upgrade.
     */
    public static function mark_upgrade_complete($upgrade_key) {
        $completed_upgrades = get_option('floynk_completed_upgrades', []);
        if (!in_array($upgrade_key, $completed_upgrades, true)) {
            $completed_upgrades[] = $upgrade_key;
            update_option('floynk_completed_upgrades', $completed_upgrades);
        }
    }
}
