<?php
namespace Floynk\Core;

/**
 * Fired during plugin activation.
 *
 * @since      1.0.0
 * @package    Floynk
 * @subpackage Floynk/Core
 */
class Activator {
    /**
     * Plugin activation handler.
     *
     * @since 1.0.0
     */
    public static function activate() {
        // Create necessary database tables
        self::create_tables();

        // Set default options
        self::set_default_options();

        // Clear any existing cache
        wp_cache_flush();

        // Decide whether to show the first-run onboarding wizard. Existing
        // users with a working API key are treated as "already onboarded" so
        // we never yank them away from whatever they were doing, and never
        // nag them with an incomplete-setup banner.
        //
        // Onboarding state lives in its OWN option (floynk_onboarding_state),
        // not inside floynk_settings, because the Settings API sanitize
        // callback would strip unknown fields on every save. See
        // \Floynk\Core\Admin\OnboardingPage::STATE_OPTION for details.
        $settings          = get_option('floynk_settings', []);
        $existing_state    = get_option('floynk_onboarding_state', null);
        $already_onboarded = ! empty($settings['floynk_api_key'])
            || (is_array($existing_state) && isset($existing_state['step']) && $existing_state['step'] === 'done');

        if ($already_onboarded) {
            // Mark the wizard as done for users who pre-date the wizard so
            // the persistent "setup incomplete" banner never appears.
            if (! is_array($existing_state) || ($existing_state['step'] ?? '') !== 'done') {
                update_option('floynk_onboarding_state', [
                    'step'     => 'done',
                    'strategy' => null,
                    'skipped'  => false,
                ]);
            }
        } else {
            // Fresh install: flag a one-time redirect and initialise the
            // wizard at step 1.
            set_transient('floynk_show_welcome', 1, 60);
            if (! is_array($existing_state)) {
                update_option('floynk_onboarding_state', [
                    'step'     => 'api_key',
                    'strategy' => null,
                    'skipped'  => false,
                ]);
            }
        }
    }

    /**
     * Create necessary database tables.
     */
    private static function create_tables() {
        global $wpdb;
        
        $charset_collate = $wpdb->get_charset_collate();
        
        // Use unique table names
        $sync_log_table = $wpdb->prefix . 'floynk_sync_log';
        $product_map_table = $wpdb->prefix . 'floynk_product_map';

        $sql = [
            "CREATE TABLE IF NOT EXISTS {$sync_log_table} (
                id bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
                sync_type varchar(50) NOT NULL,
                status varchar(20) NOT NULL,
                message longtext,
                items_processed int(11) UNSIGNED DEFAULT 0,
                items_failed int(11) UNSIGNED DEFAULT 0,
                started_at datetime DEFAULT NULL,
                finished_at datetime DEFAULT NULL,
                PRIMARY KEY  (id),
                KEY sync_type (sync_type),
                KEY status (status),
                KEY started_at (started_at)
            ) $charset_collate;",
            
            "CREATE TABLE IF NOT EXISTS {$product_map_table} (
                id bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
                wc_product_id bigint(20) UNSIGNED NOT NULL,
                floynk_product_id varchar(100) NOT NULL,
                sync_status varchar(20) DEFAULT 'pending' NOT NULL, 
                last_synced datetime DEFAULT NULL,
                last_sync_error text,
                PRIMARY KEY  (id),
                UNIQUE KEY uk_wc_product_id (wc_product_id),
                KEY idx_floynk_product_id (floynk_product_id),
                KEY idx_sync_status (sync_status)
            ) $charset_collate;"
            // Add more tables if needed (e.g., order map)
        ];
        
        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        
        foreach ($sql as $query) {
            dbDelta($query);
            $last_error = $wpdb->last_error;
            if (!empty($last_error)) {
                if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
                    // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
                    error_log("Floynk dbDelta Error for table creation: {$last_error} Query: {$query}");
                }
            }
        }
    }

    /**
     * Set default plugin options if they don't exist.
     */
    private static function set_default_options() {
        $default_settings = [
             'floynk_api_key' => '',
        ];
        $current_settings = get_option('floynk_settings', null);
        if ($current_settings === null) {
             // Option doesn't exist at all, add it with defaults
             add_option('floynk_settings', $default_settings);
        } else {
            // Option exists, check if individual keys need defaults (optional, depends on desired behavior)
            $updated_settings = $current_settings;
            $changed = false;
            foreach ($default_settings as $key => $value) {
                if (!isset($updated_settings[$key])) {
                     $updated_settings[$key] = $value;
                     $changed = true;
                }
            }
            if ($changed) {
                update_option('floynk_settings', $updated_settings);
            }
        }

        // Other distinct options (can keep individual adds if preferred)
         if (get_option('floynk_connection_status') === false) {
            add_option('floynk_connection_status', ['status' => 'unknown']);
         }
    }
}
