<?php
/**
 * Floynk for WooCommerce
 *
 * @package           Floynk
 * @author            Floynk
 * @copyright         2024 Floynk
 * @license           GPL-2.0-or-later
 *
 * @wordpress-plugin
 * Plugin Name:       Floynk for WooCommerce
 * Plugin URI:        https://www.floynk.com/bol-com-repricer-plugin
 * Description:       Bol.com repricer and seller accounts for WooCommerce — manage everything from wp-admin.
 * Version:           1.0.5
 * Requires at least: 6.2
 * Tested up to:      7.0
 * Requires PHP:      8.2
 * Author:            Floynk
 * Author URI:        https://www.floynk.com
 * Text Domain:       floynk-for-woocommerce
 * Domain Path:       /languages
 * License:           GPL v2 or later
 * License URI:       http://www.gnu.org/licenses/gpl-2.0.txt
 *
 * Requires Plugins:     woocommerce
 * WC requires at least: 5.0
 * WC tested up to:      10.0
 */

// If this file is called directly, abort.
if (!defined('WPINC')) {
    die;
}

/**
 * =============================================================================
 * PLUGIN CONSTANTS
 * =============================================================================
 *
 * Define all plugin constants in one place for easy management.
 * These constants can be overridden in wp-config.php if needed.
 *
 * For advanced configuration, see the Constants class:
 * @see \Floynk\Core\Constants
 */

// Plugin version - increment on each release
define('FLOYNK_VERSION', '1.0.5');

// Plugin database version - increment when database schema changes
define('FLOYNK_DB_VERSION', '1.0.0');

// Minimum requirements
define('FLOYNK_MIN_PHP_VERSION', '8.2');
define('FLOYNK_MIN_WP_VERSION', '6.2');
define('FLOYNK_MIN_WC_VERSION', '7.0');

// Plugin paths
define('FLOYNK_PLUGIN_FILE', __FILE__);
define('FLOYNK_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('FLOYNK_PLUGIN_URL', plugin_dir_url(__FILE__));
define('FLOYNK_PLUGIN_BASENAME', plugin_basename(__FILE__));

// REST API namespace
if (!defined('FLOYNK_REST_NAMESPACE')) {
    define('FLOYNK_REST_NAMESPACE', 'floynk/v1');
}

// Environment detection - defaults to production for the distributed plugin.
// Advanced users (Floynk developers running the plugin against a local Django
// backend) can override this by defining FLOYNK_ENVIRONMENT in wp-config.php.
// Valid values: 'production', 'staging', 'development', 'local'.
// We deliberately do NOT use wp_get_environment_type() — merchants who run
// their WP install with WP_ENVIRONMENT_TYPE=staging would otherwise silently
// get routed to a Floynk staging host that does not exist for them.
if (!defined('FLOYNK_ENVIRONMENT')) {
    define('FLOYNK_ENVIRONMENT', 'production');
}

// API configuration - environment-aware defaults, can be overridden in wp-config.php
if (!defined('FLOYNK_API_URL')) {
    $floynk_api_urls = [
        'production'  => 'https://app.floynk.com/api',
        'staging'     => 'https://staging.floynk.com/api',
        'development' => 'http://localhost:8000/api',
        'local'       => 'http://localhost:8000/api',
    ];
    $floynk_env = defined('FLOYNK_ENVIRONMENT') ? FLOYNK_ENVIRONMENT : 'production';
    define('FLOYNK_API_URL', $floynk_api_urls[$floynk_env] ?? $floynk_api_urls['production']);
    unset($floynk_api_urls, $floynk_env);
}

// App URL - for OAuth redirects and signup links
if (!defined('FLOYNK_APP_URL')) {
    $floynk_app_urls = [
        'production'  => 'https://app.floynk.com',
        'staging'     => 'https://staging.floynk.com',
        'development' => 'http://localhost:3000',
        'local'       => 'http://localhost:3000',
    ];
    $floynk_env = defined('FLOYNK_ENVIRONMENT') ? FLOYNK_ENVIRONMENT : 'production';
    define('FLOYNK_APP_URL', $floynk_app_urls[$floynk_env] ?? $floynk_app_urls['production']);
    unset($floynk_app_urls, $floynk_env);
}

// SSL verification setting - environment-aware defaults
if (!defined('FLOYNK_SSL_VERIFY')) {
    // Disable SSL verification in development/local environments
    $floynk_env = defined('FLOYNK_ENVIRONMENT') ? FLOYNK_ENVIRONMENT : 'production';
    define('FLOYNK_SSL_VERIFY', !in_array($floynk_env, ['development', 'local'], true));
    unset($floynk_env);
}

// API timeout in seconds
if (!defined('FLOYNK_API_TIMEOUT')) {
    define('FLOYNK_API_TIMEOUT', 30);
}

// Maximum retry attempts for API requests
if (!defined('FLOYNK_MAX_RETRY_ATTEMPTS')) {
    define('FLOYNK_MAX_RETRY_ATTEMPTS', 3);
}

// Default sync interval in seconds (1 hour)
if (!defined('FLOYNK_DEFAULT_SYNC_INTERVAL')) {
    define('FLOYNK_DEFAULT_SYNC_INTERVAL', 3600);
}

// Encryption key for storing sensitive data
if (!defined('FLOYNK_ENCRYPTION_KEY')) {
    // Generate key from WordPress salts for security
    $floynk_key_material = '';
    if (defined('AUTH_KEY')) {
        $floynk_key_material .= AUTH_KEY;
    }
    if (defined('SECURE_AUTH_KEY')) {
        $floynk_key_material .= SECURE_AUTH_KEY;
    }
    if (defined('LOGGED_IN_KEY')) {
        $floynk_key_material .= LOGGED_IN_KEY;
    }
    // Fallback if WordPress keys aren't properly set
    if (strlen($floynk_key_material) < 32) {
        $floynk_key_material .= 'floynk_default_key_' . (defined('DB_NAME') ? DB_NAME : 'wordpress');
    }
    define('FLOYNK_ENCRYPTION_KEY', hash('sha256', $floynk_key_material));
    unset($floynk_key_material);
}

// Debug mode - enables additional logging when true
if (!defined('FLOYNK_DEBUG')) {
    define('FLOYNK_DEBUG', defined('WP_DEBUG') && WP_DEBUG);
}

/**
 * =============================================================================
 * MINIMUM REQUIREMENTS CHECK
 * =============================================================================
 *
 * Verify the server environment meets minimum requirements before loading
 * the plugin to prevent fatal errors.
 */

/**
 * Check if the minimum requirements are met.
 *
 * @return bool True if requirements are met, false otherwise.
 */
function floynk_check_requirements() {
    $meets_requirements = true;
    $errors = [];

    // Check PHP version. Store raw data only — translation must happen at
    // display time (inside the admin_notices callback) so that translation
    // functions are never called before the `init` hook. WP 6.7+ emits a
    // "_load_textdomain_just_in_time was called incorrectly" notice otherwise.
    if (version_compare(PHP_VERSION, FLOYNK_MIN_PHP_VERSION, '<')) {
        $meets_requirements = false;
        $errors[] = [
            'type'     => 'php_version',
            'current'  => PHP_VERSION,
            'required' => FLOYNK_MIN_PHP_VERSION,
        ];
    }

    // Check WordPress version
    global $wp_version;
    if (version_compare($wp_version, FLOYNK_MIN_WP_VERSION, '<')) {
        $meets_requirements = false;
        $errors[] = [
            'type'     => 'wp_version',
            'current'  => $wp_version,
            'required' => FLOYNK_MIN_WP_VERSION,
        ];
    }

    // Store errors for display
    if (!empty($errors)) {
        update_option('floynk_requirement_errors', $errors);
    } else {
        delete_option('floynk_requirement_errors');
    }

    return $meets_requirements;
}

/**
 * Display admin notice if requirements are not met.
 */
function floynk_requirements_notice() {
    $errors = get_option('floynk_requirement_errors', []);
    if (empty($errors)) {
        return;
    }

    echo '<div class="notice notice-error">';
    echo '<p><strong>' . esc_html__('Floynk WooCommerce Integration cannot be activated:', 'floynk-for-woocommerce') . '</strong></p>';
    echo '<ul style="list-style-type: disc; margin-left: 20px;">';
    foreach ($errors as $error) {
        // Translate at display time (after init). Fall back to any legacy
        // pre-translated string stored by an older plugin version.
        if (is_array($error) && isset($error['type'])) {
            if ('php_version' === $error['type']) {
                $message = sprintf(
                    /* translators: 1: Current PHP version 2: Required PHP version */
                    __('Floynk requires PHP version %2$s or higher. You are running PHP %1$s.', 'floynk-for-woocommerce'),
                    $error['current'],
                    $error['required']
                );
            } elseif ('wp_version' === $error['type']) {
                $message = sprintf(
                    /* translators: 1: Current WordPress version 2: Required WordPress version */
                    __('Floynk requires WordPress version %2$s or higher. You are running WordPress %1$s.', 'floynk-for-woocommerce'),
                    $error['current'],
                    $error['required']
                );
            } else {
                $message = '';
            }
        } else {
            $message = (string) $error;
        }

        if ('' !== $message) {
            echo '<li>' . esc_html($message) . '</li>';
        }
    }
    echo '</ul>';
    echo '</div>';
}

// Check requirements on admin pages
if (is_admin()) {
    if (!floynk_check_requirements()) {
        add_action('admin_notices', 'floynk_requirements_notice');
        return; // Don't load the plugin if requirements aren't met
    }
}

/**
 * =============================================================================
 * WOOCOMMERCE COMPATIBILITY
 * =============================================================================
 *
 * Declare compatibility with WooCommerce features.
 */

// Declare HPOS (High-Performance Order Storage) compatibility
add_action('before_woocommerce_init', function() {
    if (class_exists(\Automattic\WooCommerce\Utilities\FeaturesUtil::class)) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', __FILE__, true);
    }
});

/**
 * =============================================================================
 * AUTOLOADER
 * =============================================================================
 *
 * Load the Composer autoloader if available, or use the fallback PSR-4
 * autoloader for environments without Composer.
 *
 * The autoloader setup follows this priority:
 * 1. Composer autoloader (vendor/autoload.php) - preferred
 * 2. Fallback PSR-4 autoloader (includes/Core/Autoloader.php)
 * 3. Ultimate fallback - inline PSR-4 autoloader
 *
 * @see https://www.php-fig.org/psr/psr-4/
 */

// Define the autoloader paths
$floynk_composer_autoloader = FLOYNK_PLUGIN_DIR . 'vendor/autoload.php';
$floynk_fallback_autoloader = FLOYNK_PLUGIN_DIR . 'includes/Core/Autoloader.php';

// Track which autoloader is being used
if (!defined('FLOYNK_AUTOLOADER_TYPE')) {
    // Try Composer autoloader first (preferred)
    if (file_exists($floynk_composer_autoloader)) {
        require_once $floynk_composer_autoloader;
        define('FLOYNK_AUTOLOADER_TYPE', 'composer');
    }
    // Fall back to the dedicated PSR-4 autoloader class
    elseif (file_exists($floynk_fallback_autoloader)) {
        require_once $floynk_fallback_autoloader;
        \Floynk\Core\Autoloader::register();
        define('FLOYNK_AUTOLOADER_TYPE', 'fallback');

        // Also load functions.php manually since Composer won't handle it
        $floynk_functions_file = FLOYNK_PLUGIN_DIR . 'includes/Core/functions.php';
        if (file_exists($floynk_functions_file)) {
            require_once $floynk_functions_file;
        }
    }
    // Ultimate fallback - inline autoloader for minimal environments
    else {
        spl_autoload_register(function ($class) {
            // Project-specific namespace prefix
            $prefix = 'Floynk\\';

            // Base directory for the namespace prefix
            $base_dir = FLOYNK_PLUGIN_DIR . 'includes/';

            // Check if the class uses the namespace prefix
            $len = strlen($prefix);
            if (strncmp($prefix, $class, $len) !== 0) {
                return;
            }

            // Get the relative class name
            $relative_class = substr($class, $len);

            // Replace namespace separators with directory separators
            $file = $base_dir . str_replace('\\', DIRECTORY_SEPARATOR, $relative_class) . '.php';

            // If the file exists, require it
            if (file_exists($file)) {
                require_once $file;
            }
        });
        define('FLOYNK_AUTOLOADER_TYPE', 'inline');

        // Also load functions.php manually
        $floynk_functions_file = FLOYNK_PLUGIN_DIR . 'includes/Core/functions.php';
        if (file_exists($floynk_functions_file)) {
            require_once $floynk_functions_file;
        }
    }
}

// Clean up temporary variables
unset($floynk_composer_autoloader, $floynk_fallback_autoloader, $floynk_functions_file);

// Initialize the Constants class with the plugin file
\Floynk\Core\Constants::init(__FILE__);

// Initialize Internationalization early for translations to be available
\Floynk\Core\I18n::instance();

/**
 * =============================================================================
 * PLUGIN INITIALIZATION
 * =============================================================================
 *
 * Main plugin initialization function and hooks.
 */

if (!function_exists('floynk_init')) {
    /**
     * Initialize the Floynk plugin.
     *
     * This function is called on the 'plugins_loaded' hook to ensure
     * all dependencies (like WooCommerce) are available.
     *
     * @since 1.0.0
     * @return void
     */
    function floynk_init() {
        // Check if WooCommerce is active (supports both single site and multisite)
        if (!floynk_is_woocommerce_active()) {
            add_action('admin_notices', 'floynk_woocommerce_notice');
            return;
        }

        // Check WooCommerce version
        if (!floynk_check_woocommerce_version()) {
            add_action('admin_notices', 'floynk_woocommerce_version_notice');
            return;
        }

        // Initialize Upgrader BEFORE running upgrade routines
        // The Upgrader registers hooks for 'floynk_upgrade' and 'floynk_db_upgrade' actions
        // which are fired by floynk_maybe_upgrade(), so it must be instantiated first
        new \Floynk\Core\Upgrader();

        // Run upgrade routines if needed (fires actions that Upgrader listens to)
        floynk_maybe_upgrade();

        // Fire action before plugin initialization
        do_action('floynk_before_init');

        // Initialize plugin components
        try {
            // Initialize the core plugin singleton
            $plugin = \Floynk\Core\Plugin::instance();

            // Initialize the API client (required by other components)
            new \Floynk\Core\Api\ApiClient();

            // Initialize authentication components
            new \Floynk\Core\Auth\Authentication();
            new \Floynk\Core\Auth\TokenManager();

            // Account deletion AJAX + local cleanup (Settings + onboarding).
            \Floynk\Services\AccountDeletionService::register_hooks();

            // Initialize REST API Controllers
            new \Floynk\Core\Api\ProductsController();
            new \Floynk\Core\Api\OrdersController();
            new \Floynk\Core\Api\RepricerController();

            // Initialize WooCommerce UI modifications
            new \Floynk\Core\Admin\WooCommerceUI();

            // Initialize admin components (admin only)
            if (is_admin()) {
                // Initialize admin notices (singleton - handles all notice display)
                \Floynk\Core\Admin\AdminNotices::instance();

                // Initialize admin menu (singleton - handles all menu registration)
                \Floynk\Core\Admin\AdminMenu::instance();

                // Initialize admin settings (handles settings registration and AJAX)
                new \Floynk\Core\Admin\Settings();

                // Initialize Bol.com page (handles AJAX for Bol.com tab)
                new \Floynk\Core\Admin\BolComPage();

                // Initialize the first-run onboarding wizard (singleton — handles
                // the hidden welcome page, activation redirect, and wizard AJAX)
                \Floynk\Core\Admin\OnboardingPage::instance();
            }

            // Register multisite hooks for handling new sites and site deletion
            \Floynk\Core\Multisite::register_hooks();

            // Note: Upgrader is instantiated earlier (before floynk_maybe_upgrade())
            // to ensure upgrade hooks are registered before actions are fired

            // Fire action after successful initialization
            do_action('floynk_loaded');

        } catch (\Throwable $e) {
            // Log error
            floynk_log('Plugin initialization error: ' . $e->getMessage(), 'error');

            // Show admin notice
            add_action('admin_notices', function() use ($e) {
                echo '<div class="notice notice-error">';
                echo '<p><strong>' . esc_html__('Floynk Plugin Error:', 'floynk-for-woocommerce') . '</strong> ';
                echo esc_html($e->getMessage()) . '</p>';
                echo '</div>';
            });
        }
    }
}

/**
 * Check if WooCommerce is active.
 *
 * @since 1.0.0
 * @return bool True if WooCommerce is active.
 */
function floynk_is_woocommerce_active() {
    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress core filter.
    $active_plugins = apply_filters('active_plugins', get_option('active_plugins', []));
    $woocommerce_active = in_array('woocommerce/woocommerce.php', $active_plugins, true);

    // Check network-activated plugins on multisite
    if (!$woocommerce_active && is_multisite()) {
        $network_plugins = get_site_option('active_sitewide_plugins', []);
        $woocommerce_active = isset($network_plugins['woocommerce/woocommerce.php']);
    }

    return $woocommerce_active;
}

/**
 * Check if WooCommerce meets minimum version requirement.
 *
 * @since 1.0.0
 * @return bool True if WooCommerce version is sufficient.
 */
function floynk_check_woocommerce_version() {
    if (!defined('WC_VERSION')) {
        return false;
    }
    return version_compare(WC_VERSION, FLOYNK_MIN_WC_VERSION, '>=');
}

/**
 * Check if WooCommerce plugin is installed (but possibly not activated).
 *
 * @since 1.0.0
 * @return bool True if WooCommerce is installed.
 */
function floynk_is_woocommerce_installed() {
    $plugins = get_plugins();
    return isset($plugins['woocommerce/woocommerce.php']);
}

/**
 * Display WooCommerce not active notice.
 *
 * @since 1.0.0
 */
function floynk_woocommerce_notice() {
    // Check if WooCommerce is installed but not activated
    $is_installed = floynk_is_woocommerce_installed();

    echo '<div class="notice notice-error">';
    echo '<p><strong>' . esc_html__('Floynk WooCommerce Integration', 'floynk-for-woocommerce') . '</strong></p>';

    if ($is_installed) {
        // WooCommerce is installed but not activated
        $activate_url = wp_nonce_url(
            admin_url('plugins.php?action=activate&plugin=woocommerce/woocommerce.php'),
            'activate-plugin_woocommerce/woocommerce.php'
        );
        echo '<p>' . sprintf(
            /* translators: %1$s: Opening link tag, %2$s: Closing link tag */
            esc_html__('WooCommerce is installed but not activated. %1$sActivate WooCommerce%2$s to use Floynk.', 'floynk-for-woocommerce'),
            '<a href="' . esc_url($activate_url) . '">',
            '</a>'
        ) . '</p>';
    } else {
        // WooCommerce is not installed
        $install_url = admin_url('plugin-install.php?s=woocommerce&tab=search&type=term');
        echo '<p>' . sprintf(
            /* translators: %1$s: Opening link tag, %2$s: Closing link tag */
            esc_html__('Floynk requires WooCommerce to be installed and activated. %1$sInstall WooCommerce%2$s to get started.', 'floynk-for-woocommerce'),
            '<a href="' . esc_url($install_url) . '">',
            '</a>'
        ) . '</p>';
    }

    echo '</div>';
}

/**
 * Display WooCommerce version notice.
 *
 * @since 1.0.0
 */
function floynk_woocommerce_version_notice() {
    $current_version = defined('WC_VERSION') ? WC_VERSION : __('Unknown', 'floynk-for-woocommerce');
    $update_url = admin_url('plugins.php');

    echo '<div class="notice notice-error">';
    echo '<p><strong>' . esc_html__('Floynk WooCommerce Integration', 'floynk-for-woocommerce') . '</strong></p>';
    echo '<p>' . sprintf(
        /* translators: 1: Required WooCommerce version, 2: Current WooCommerce version */
        esc_html__('Floynk requires WooCommerce version %1$s or higher. You are running version %2$s.', 'floynk-for-woocommerce'),
        '<strong>' . esc_html(FLOYNK_MIN_WC_VERSION) . '</strong>',
        '<strong>' . esc_html($current_version) . '</strong>'
    ) . '</p>';
    echo '<p><a href="' . esc_url($update_url) . '" class="button button-primary">' .
        esc_html__('Update Plugins', 'floynk-for-woocommerce') . '</a></p>';
    echo '</div>';
}

/**
 * Run upgrade routines if plugin version has changed.
 *
 * @since 1.0.0
 */
function floynk_maybe_upgrade() {
    $installed_version = get_option('floynk_version', '0.0.0');

    if (version_compare($installed_version, FLOYNK_VERSION, '<')) {
        // Fire upgrade action for version-specific migrations
        do_action('floynk_upgrade', $installed_version, FLOYNK_VERSION);

        // Update stored version
        update_option('floynk_version', FLOYNK_VERSION);

        // Log upgrade
        floynk_log(sprintf('Plugin upgraded from %s to %s', $installed_version, FLOYNK_VERSION), 'info');
    }

    // Check database version separately
    $installed_db_version = get_option('floynk_db_version', '0.0.0');

    if (version_compare($installed_db_version, FLOYNK_DB_VERSION, '<')) {
        // Fire database upgrade action
        do_action('floynk_db_upgrade', $installed_db_version, FLOYNK_DB_VERSION);

        // Update stored database version
        update_option('floynk_db_version', FLOYNK_DB_VERSION);
    }
}

/**
 * Log a message using the ErrorLogger with sensitive data redaction.
 *
 * This function provides a simple interface to the comprehensive ErrorLogger.
 * For advanced logging features (context data, exception logging, audit trails),
 * use the ErrorLogger class directly or the specialized helper functions.
 *
 * @since 1.0.0
 * @see \Floynk\Core\ErrorLogger
 * @see floynk_log_debug()
 * @see floynk_log_info()
 * @see floynk_log_warning()
 * @see floynk_log_error()
 * @see floynk_log_exception()
 * @see floynk_audit_log()
 *
 * @param string $message The message to log.
 * @param string $level   Log level (debug, info, notice, warning, error, critical).
 * @param array  $context Optional context data to include with the log entry.
 */
function floynk_log($message, $level = 'info', $context = []) {
    // Map legacy levels to ErrorLogger levels
    $level_map = [
        'debug'    => \Floynk\Core\ErrorLogger::LEVEL_DEBUG,
        'info'     => \Floynk\Core\ErrorLogger::LEVEL_INFO,
        'notice'   => \Floynk\Core\ErrorLogger::LEVEL_NOTICE,
        'warning'  => \Floynk\Core\ErrorLogger::LEVEL_WARNING,
        'error'    => \Floynk\Core\ErrorLogger::LEVEL_ERROR,
        'critical' => \Floynk\Core\ErrorLogger::LEVEL_CRITICAL,
    ];

    $normalized_level = strtolower($level);
    $log_level = isset($level_map[$normalized_level]) ? $level_map[$normalized_level] : \Floynk\Core\ErrorLogger::LEVEL_INFO;

    \Floynk\Core\ErrorLogger::instance()->log($log_level, $message, $context);
}

// Hook into WordPress plugins_loaded
add_action('plugins_loaded', 'floynk_init', 10);

/**
 * =============================================================================
 * ACTIVATION / DEACTIVATION / UNINSTALL HOOKS
 * =============================================================================
 */

/**
 * Check WooCommerce requirements for plugin activation.
 *
 * @since 1.0.0
 * @return array Array with 'met' boolean and 'message' string.
 */
function floynk_check_woocommerce_requirements() {
    $result = [
        'met' => true,
        'message' => '',
    ];

    // Check if WooCommerce is installed
    if (!function_exists('get_plugins')) {
        require_once ABSPATH . 'wp-admin/includes/plugin.php';
    }

    $plugins = get_plugins();
    $wc_installed = isset($plugins['woocommerce/woocommerce.php']);

    if (!$wc_installed) {
        $result['met'] = false;
        $result['message'] = sprintf(
            /* translators: %s: WooCommerce plugin page URL */
            __('Floynk requires WooCommerce to be installed. Please <a href="%s">install WooCommerce</a> first.', 'floynk-for-woocommerce'),
            esc_url(admin_url('plugin-install.php?s=woocommerce&tab=search&type=term'))
        );
        return $result;
    }

    // Check if WooCommerce is active
    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress core filter.
    $active_plugins = apply_filters('active_plugins', get_option('active_plugins', []));
    $wc_active = in_array('woocommerce/woocommerce.php', $active_plugins, true);

    // Check network-activated plugins on multisite
    if (!$wc_active && is_multisite()) {
        $network_plugins = get_site_option('active_sitewide_plugins', []);
        $wc_active = isset($network_plugins['woocommerce/woocommerce.php']);
    }

    if (!$wc_active) {
        $result['met'] = false;
        $activate_url = wp_nonce_url(
            admin_url('plugins.php?action=activate&plugin=woocommerce/woocommerce.php'),
            'activate-plugin_woocommerce/woocommerce.php'
        );
        $result['message'] = sprintf(
            /* translators: %s: WooCommerce activation URL */
            __('Floynk requires WooCommerce to be activated. Please <a href="%s">activate WooCommerce</a> first.', 'floynk-for-woocommerce'),
            esc_url($activate_url)
        );
        return $result;
    }

    // WooCommerce is active, now check version
    // We need to load WooCommerce to get the version
    if (!defined('WC_VERSION')) {
        // Try to get version from plugin file header
        $wc_plugin_data = get_plugin_data(WP_PLUGIN_DIR . '/woocommerce/woocommerce.php');
        $wc_version = $wc_plugin_data['Version'] ?? '0.0.0';
    } else {
        $wc_version = WC_VERSION;
    }

    if (version_compare($wc_version, FLOYNK_MIN_WC_VERSION, '<')) {
        $result['met'] = false;
        $result['message'] = sprintf(
            /* translators: 1: Required WooCommerce version 2: Current WooCommerce version */
            __('Floynk requires WooCommerce version %1$s or higher. You are running version %2$s. Please update WooCommerce.', 'floynk-for-woocommerce'),
            FLOYNK_MIN_WC_VERSION,
            $wc_version
        );
        return $result;
    }

    return $result;
}

/**
 * Plugin activation handler.
 *
 * Handles both single site and network-wide activation.
 *
 * @since 1.0.0
 * @param bool $network_wide Whether the plugin is being activated network-wide.
 */
function floynk_activate($network_wide = false) {
    // Ensure PHP/WP requirements are met
    if (!floynk_check_requirements()) {
        wp_die(
            esc_html__('Floynk cannot be activated. Please ensure your server meets the minimum requirements.', 'floynk-for-woocommerce'),
            esc_html__('Plugin Activation Error', 'floynk-for-woocommerce'),
            ['back_link' => true]
        );
    }

    // Check WooCommerce requirements
    $wc_check = floynk_check_woocommerce_requirements();
    if (!$wc_check['met']) {
        wp_die(
            wp_kses(
                $wc_check['message'],
                [
                    'a' => [
                        'href' => [],
                    ],
                ]
            ),
            esc_html__('Plugin Activation Error', 'floynk-for-woocommerce'),
            ['back_link' => true]
        );
    }

    // Ensure required classes are loaded
    require_once FLOYNK_PLUGIN_DIR . 'includes/Core/Activator.php';
    require_once FLOYNK_PLUGIN_DIR . 'includes/Core/Multisite.php';

    // Handle network-wide activation
    if ($network_wide && is_multisite()) {
        // Run activation on all sites in the network
        \Floynk\Core\Multisite::run_on_all_sites(function() {
            Floynk\Core\Activator::activate();
            update_option('floynk_version', FLOYNK_VERSION);
            update_option('floynk_db_version', FLOYNK_DB_VERSION);
        });

        // Log network activation
        floynk_log('Plugin network activated across all sites', 'info');
    } else {
        // Single site activation
        Floynk\Core\Activator::activate();

        // Store current version
        update_option('floynk_version', FLOYNK_VERSION);
        update_option('floynk_db_version', FLOYNK_DB_VERSION);

        // Log activation
        floynk_log('Plugin activated', 'info');
    }

    // Fire activation action
    do_action('floynk_activated', $network_wide);
}
register_activation_hook(__FILE__, 'floynk_activate');

/**
 * Plugin deactivation handler.
 *
 * Handles both single site and network-wide deactivation.
 *
 * @since 1.0.0
 * @param bool $network_wide Whether the plugin is being deactivated network-wide.
 */
function floynk_deactivate($network_wide = false) {
    // Ensure required classes are loaded
    require_once FLOYNK_PLUGIN_DIR . 'includes/Core/Deactivator.php';
    require_once FLOYNK_PLUGIN_DIR . 'includes/Core/Multisite.php';

    // Handle network-wide deactivation
    if ($network_wide && is_multisite()) {
        // Run deactivation on all sites in the network
        \Floynk\Core\Multisite::run_on_all_sites(function() {
            Floynk\Core\Deactivator::deactivate();
        });

        // Log network deactivation
        floynk_log('Plugin network deactivated across all sites', 'info');
    } else {
        // Single site deactivation
        Floynk\Core\Deactivator::deactivate();

        // Log deactivation
        floynk_log('Plugin deactivated', 'info');
    }

    // Fire deactivation action
    do_action('floynk_deactivated', $network_wide);
}
register_deactivation_hook(__FILE__, 'floynk_deactivate');

/**
 * =============================================================================
 * PLUGIN ACTION LINKS
 * =============================================================================
 *
 * Add useful links to the plugins page.
 */

/**
 * Add settings link to plugin action links.
 *
 * @since 1.0.0
 * @param array $links Existing plugin action links.
 * @return array Modified plugin action links.
 */
function floynk_plugin_action_links($links) {
    // Settings is rendered as a tab on the main Floynk page
    // (AdminMenu only registers the `floynk` slug). Linking to the
    // non-existent `floynk-settings` slug triggers WordPress's
    // "not allowed to access this page" error.
    $settings_link = sprintf(
        '<a href="%s">%s</a>',
        admin_url('admin.php?page=floynk&tab=settings'),
        esc_html__('Settings', 'floynk-for-woocommerce')
    );

    array_unshift($links, $settings_link);

    return $links;
}
add_filter('plugin_action_links_' . FLOYNK_PLUGIN_BASENAME, 'floynk_plugin_action_links');

/**
 * Add additional links to plugin row meta.
 *
 * @since 1.0.0
 * @param array  $links Plugin row meta links.
 * @param string $file  Plugin file path.
 * @return array Modified plugin row meta links.
 */
function floynk_plugin_row_meta($links, $file) {
    if (FLOYNK_PLUGIN_BASENAME === $file) {
        $row_meta = [
            'docs' => sprintf(
                '<a href="%s" target="_blank">%s</a>',
                'https://docs.floynk.com/wordpress?utm_source=wordpress-plugin&utm_medium=referral&utm_campaign=plugin-docs',
                esc_html__('Documentation', 'floynk-for-woocommerce')
            ),
            'support' => sprintf(
                '<a href="%s" target="_blank">%s</a>',
                'https://floynk.com/support?utm_source=wordpress-plugin&utm_medium=referral&utm_campaign=plugin-support',
                esc_html__('Support', 'floynk-for-woocommerce')
            ),
        ];

        return array_merge($links, $row_meta);
    }

    return $links;
}
add_filter('plugin_row_meta', 'floynk_plugin_row_meta', 10, 2);

/**
 * =============================================================================
 * ADMIN ASSETS
 * =============================================================================
 *
 * Admin asset management is now handled by the AdminAssets class which provides:
 * - Centralized registration and enqueuing of CSS and JavaScript files
 * - Proper dependency management
 * - Version-based cache busting (file modification time in debug mode)
 * - Script localization with AJAX endpoints and REST API URLs
 * - Page-specific asset loading
 *
 * @see \Floynk\Core\Admin\AdminAssets
 */

/**
 * Initialize admin assets manager.
 *
 * @since 1.0.0
 */
function floynk_init_admin_assets() {
    if ( is_admin() ) {
        \Floynk\Core\Admin\AdminAssets::instance();
    }
}
add_action( 'plugins_loaded', 'floynk_init_admin_assets', 15 );
