<?php
/**
 * Plugin Constants Definition
 *
 * Centralized management of all plugin constants including version, directories,
 * URLs, API endpoints, and encryption keys. Supports environment-based configuration.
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
 * Constants Class
 *
 * Provides static access to all plugin constants and configuration values.
 * Supports environment-based overrides via wp-config.php.
 *
 * Usage:
 *   Constants::get('VERSION');
 *   Constants::get_api_endpoint('products');
 *   Constants::is_environment('development');
 *
 * @since 1.0.0
 */
class Constants {

    /**
     * Plugin version.
     *
     * @since 1.0.0
     * @var string
     */
    const VERSION = '1.0.0';

    /**
     * Plugin database version.
     *
     * @since 1.0.0
     * @var string
     */
    const DB_VERSION = '1.0.0';

    /**
     * Minimum PHP version required.
     *
     * @since 1.0.0
     * @var string
     */
    const MIN_PHP_VERSION = '8.2';

    /**
     * Minimum WordPress version required.
     *
     * @since 1.0.0
     * @var string
     */
    const MIN_WP_VERSION = '6.2';

    /**
     * Minimum WooCommerce version required.
     *
     * @since 1.0.0
     * @var string
     */
    const MIN_WC_VERSION = '7.0';

    /**
     * Plugin text domain for translations.
     *
     * @since 1.0.0
     * @var string
     */
    const TEXT_DOMAIN = 'floynk-for-woocommerce';

    /**
     * Plugin option prefix.
     *
     * @since 1.0.0
     * @var string
     */
    const OPTION_PREFIX = 'floynk_';

    /**
     * REST API namespace.
     *
     * @since 1.0.0
     * @var string
     */
    const REST_NAMESPACE = 'floynk/v1';

    /**
     * Cron hook prefix.
     *
     * @since 1.0.0
     * @var string
     */
    const CRON_PREFIX = 'floynk_cron_';

    /**
     * Default API timeout in seconds.
     *
     * @since 1.0.0
     * @var int
     */
    const API_TIMEOUT = 30;

    /**
     * Default sync interval in seconds (1 hour).
     *
     * @since 1.0.0
     * @var int
     */
    const DEFAULT_SYNC_INTERVAL = 3600;

    /**
     * Maximum retry attempts for API requests.
     *
     * @since 1.0.0
     * @var int
     */
    const MAX_RETRY_ATTEMPTS = 3;

    /**
     * Environment types.
     *
     * @since 1.0.0
     * @var array
     */
    const ENVIRONMENTS = [
        'production'  => 'production',
        'staging'     => 'staging',
        'development' => 'development',
        'local'       => 'local',
    ];

    /**
     * API base URLs for different environments.
     *
     * @since 1.0.0
     * @var array
     */
    const API_BASE_URLS = [
        'production'  => 'https://app.floynk.com/api',
        'staging'     => 'https://staging.floynk.com/api',
        'development' => 'http://localhost:8000/api',
        'local'       => 'http://localhost:8000/api',
    ];

    /**
     * App URLs for different environments.
     *
     * @since 1.0.0
     * @var array
     */
    const APP_URLS = [
        'production'  => 'https://app.floynk.com',
        'staging'     => 'https://staging.floynk.com',
        'development' => 'http://localhost:3000',
        'local'       => 'http://localhost:3000',
    ];

    /**
     * API endpoints.
     *
     * @since 1.0.0
     * @var array
     */
    const API_ENDPOINTS = [
        // Authentication
        'auth_status'          => '/auth/status/',
        'register_plugin'      => '/woocommerce/register-plugin/',

        // Products
        'products'             => '/products/',
        'product'              => '/products/%s/',
        'products_bulk'        => '/products/bulk/',

        // Orders
        'orders'               => '/orders/',
        'order'                => '/orders/%s/',
        'order_status'         => '/orders/%s/status/',

        // Webhooks
        'webhooks'             => '/webhooks/',
        'webhook'              => '/webhooks/%s/',
        'webhooks_products'    => '/webhooks/woocommerce/products/',
        'webhooks_orders'      => '/webhooks/woocommerce/orders/',
        'webhooks_order_status' => '/webhooks/woocommerce/orders/status/',

        // Repricer
        'repricer_recommendations' => '/repricer/recommendations/',
        'repricer_apply'           => '/repricer/apply/',
        'repricer_settings'        => '/repricer/settings/',

        // Sync
        'sync_products'        => '/sync/products/',
        'sync_orders'          => '/sync/orders/',
        'sync_status'          => '/sync/status/',
    ];

    /**
     * Plugin directory names.
     *
     * @since 1.0.0
     * @var array
     */
    const DIRECTORIES = [
        'admin'     => 'admin',
        'assets'    => 'assets',
        'css'       => 'assets/css',
        'js'        => 'assets/js',
        'images'    => 'assets/images',
        'includes'  => 'includes',
        'core'      => 'includes/Core',
        'services'  => 'includes/Services',
        'languages' => 'languages',
        'templates' => 'templates',
        'vendor'    => 'vendor',
        'logs'      => 'logs',
    ];

    /**
     * Cache keys.
     *
     * @since 1.0.0
     * @var array
     */
    const CACHE_KEYS = [
        'connection_status' => 'floynk_connection_status',
        'product_sync'      => 'floynk_product_sync',
        'order_sync'        => 'floynk_order_sync',
        'api_rate_limit'    => 'floynk_api_rate_limit',
    ];

    /**
     * Cache durations in seconds.
     *
     * @since 1.0.0
     * @var array
     */
    const CACHE_DURATIONS = [
        'connection_status' => 300,   // 5 minutes
        'product_sync'      => 3600,  // 1 hour
        'order_sync'        => 1800,  // 30 minutes
        'api_rate_limit'    => 60,    // 1 minute
    ];

    /**
     * Option names used by the plugin.
     *
     * @since 1.0.0
     * @var array
     */
    const OPTIONS = [
        'version'            => 'floynk_version',
        'db_version'         => 'floynk_db_version',
        'settings'           => 'floynk_settings',
        'site_credentials'   => 'floynk_site_credentials',
        'connection_status'  => 'floynk_connection_status',
        'site_token'         => 'floynk_site_token',
        'api_key'            => 'floynk_api_key',
        'plan_level'         => 'floynk_plan_level',
        'requirement_errors' => 'floynk_requirement_errors',
        'last_sync'          => 'floynk_last_sync',
    ];

    /**
     * Encryption cipher for sensitive data.
     *
     * @since 1.0.0
     * @var string
     */
    const ENCRYPTION_CIPHER = 'aes-256-cbc';

    /**
     * Whether class has been initialized.
     *
     * @since 1.0.0
     * @var bool
     */
    private static $initialized = false;

    /**
     * Cached environment value.
     *
     * @since 1.0.0
     * @var string|null
     */
    private static $environment = null;

    /**
     * Cached encryption key.
     *
     * @since 1.0.0
     * @var string|null
     */
    private static $encryption_key = null;

    /**
     * Cached plugin file path.
     *
     * @since 1.0.0
     * @var string|null
     */
    private static $plugin_file = null;

    /**
     * Initialize the constants.
     *
     * This method should be called once during plugin load to set up
     * runtime values that depend on WordPress being loaded.
     *
     * @since 1.0.0
     * @param string $plugin_file The main plugin file path.
     * @return void
     */
    public static function init($plugin_file = null) {
        if (self::$initialized) {
            return;
        }

        if ($plugin_file) {
            self::$plugin_file = $plugin_file;
        }

        self::$initialized = true;
    }

    /**
     * Get a constant value by name.
     *
     * @since 1.0.0
     * @param string $name    Constant name (without FLOYNK_ prefix).
     * @param mixed  $default Default value if constant not found.
     * @return mixed Constant value or default.
     */
    public static function get($name, $default = null) {
        $const_name = 'FLOYNK_' . strtoupper($name);

        // Check for WordPress defined constant first (allows wp-config.php overrides)
        if (defined($const_name)) {
            return constant($const_name);
        }

        // Check class constants
        $class_const = strtoupper($name);
        if (defined("self::{$class_const}")) {
            return constant("self::{$class_const}");
        }

        return $default;
    }

    /**
     * Get the plugin version.
     *
     * @since 1.0.0
     * @return string Plugin version.
     */
    public static function get_version() {
        return defined('FLOYNK_VERSION') ? FLOYNK_VERSION : self::VERSION;
    }

    /**
     * Get the database version.
     *
     * @since 1.0.0
     * @return string Database version.
     */
    public static function get_db_version() {
        return defined('FLOYNK_DB_VERSION') ? FLOYNK_DB_VERSION : self::DB_VERSION;
    }

    /**
     * Get the current environment.
     *
     * Priority:
     * 1. FLOYNK_ENVIRONMENT constant (wp-config.php)
     * 2. WP_ENVIRONMENT_TYPE constant
     * 3. Default to 'production'
     *
     * @since 1.0.0
     * @return string Environment name.
     */
    public static function get_environment() {
        if (self::$environment !== null) {
            return self::$environment;
        }

        // Check for plugin-specific environment constant
        if (defined('FLOYNK_ENVIRONMENT')) {
            $env = FLOYNK_ENVIRONMENT;
        }
        // Check WordPress environment type
        elseif (function_exists('wp_get_environment_type')) {
            $env = wp_get_environment_type();
        }
        // Check WP_ENVIRONMENT_TYPE constant directly
        elseif (defined('WP_ENVIRONMENT_TYPE')) {
            $env = WP_ENVIRONMENT_TYPE;
        }
        // Default to production
        else {
            $env = 'production';
        }

        // Validate and normalize environment
        if (!in_array($env, array_keys(self::ENVIRONMENTS), true)) {
            $env = 'production';
        }

        self::$environment = $env;

        return self::$environment;
    }

    /**
     * Check if current environment matches the given environment.
     *
     * @since 1.0.0
     * @param string $environment Environment to check against.
     * @return bool True if current environment matches.
     */
    public static function is_environment($environment) {
        return self::get_environment() === $environment;
    }

    /**
     * Check if running in production environment.
     *
     * @since 1.0.0
     * @return bool True if production.
     */
    public static function is_production() {
        return self::is_environment('production');
    }

    /**
     * Check if running in development environment (local or development).
     *
     * @since 1.0.0
     * @return bool True if development.
     */
    public static function is_development() {
        return in_array(self::get_environment(), ['development', 'local'], true);
    }

    /**
     * Get the API base URL for the current environment.
     *
     * @since 1.0.0
     * @return string API base URL.
     */
    public static function get_api_url() {
        // Allow wp-config.php override
        if (defined('FLOYNK_API_URL')) {
            return rtrim(FLOYNK_API_URL, '/');
        }

        $environment = self::get_environment();
        return rtrim(self::API_BASE_URLS[$environment] ?? self::API_BASE_URLS['production'], '/');
    }

    /**
     * Get a specific API endpoint URL.
     *
     * @since 1.0.0
     * @param string $endpoint Endpoint key from API_ENDPOINTS.
     * @param array  $params   Optional parameters for sprintf replacement.
     * @return string Full API endpoint URL.
     */
    public static function get_api_endpoint($endpoint, $params = []) {
        $base_url = self::get_api_url();
        $path = self::API_ENDPOINTS[$endpoint] ?? $endpoint;

        if (!empty($params)) {
            $path = vsprintf($path, array_map('rawurlencode', $params));
        }

        return $base_url . '/' . ltrim($path, '/');
    }

    /**
     * Get the app URL for the current environment.
     *
     * @since 1.0.0
     * @return string App URL.
     */
    public static function get_app_url() {
        // Allow wp-config.php override
        if (defined('FLOYNK_APP_URL')) {
            return rtrim(FLOYNK_APP_URL, '/');
        }

        $environment = self::get_environment();
        return rtrim(self::APP_URLS[$environment] ?? self::APP_URLS['production'], '/');
    }

    /**
     * Get the signup URL with optional parameters.
     *
     * @since 1.0.0
     * @param array $params Query parameters to add.
     * @return string Signup URL.
     */
    public static function get_signup_url($params = []) {
        $url = self::get_app_url() . '/account/signup';

        if (!empty($params)) {
            $url = add_query_arg($params, $url);
        }

        return $url;
    }

    /**
     * Get whether SSL verification should be enabled.
     *
     * @since 1.0.0
     * @return bool True if SSL should be verified.
     */
    public static function get_ssl_verify() {
        if (defined('FLOYNK_SSL_VERIFY')) {
            return (bool) FLOYNK_SSL_VERIFY;
        }

        // Disable SSL verification in development by default
        return !self::is_development();
    }

    /**
     * Get whether debug mode is enabled.
     *
     * @since 1.0.0
     * @return bool True if debug mode is enabled.
     */
    public static function is_debug() {
        if (defined('FLOYNK_DEBUG')) {
            return (bool) FLOYNK_DEBUG;
        }

        return defined('WP_DEBUG') && WP_DEBUG;
    }

    /**
     * Get the encryption key for sensitive data.
     *
     * The encryption key is derived from WordPress authentication keys
     * to ensure it's unique per site and secure.
     *
     * @since 1.0.0
     * @return string Encryption key (32 bytes for AES-256).
     */
    public static function get_encryption_key() {
        if (self::$encryption_key !== null) {
            return self::$encryption_key;
        }

        // Allow custom encryption key via wp-config.php
        if (defined('FLOYNK_ENCRYPTION_KEY') && strlen(FLOYNK_ENCRYPTION_KEY) >= 32) {
            self::$encryption_key = substr(FLOYNK_ENCRYPTION_KEY, 0, 32);
            return self::$encryption_key;
        }

        // Derive key from WordPress authentication constants
        $key_material = '';

        if (defined('AUTH_KEY')) {
            $key_material .= AUTH_KEY;
        }
        if (defined('SECURE_AUTH_KEY')) {
            $key_material .= SECURE_AUTH_KEY;
        }
        if (defined('LOGGED_IN_KEY')) {
            $key_material .= LOGGED_IN_KEY;
        }

        // Fallback if WordPress keys aren't properly set
        if (strlen($key_material) < 32) {
            $key_material .= 'floynk_default_key_' . (defined('DB_NAME') ? DB_NAME : 'wordpress');
        }

        // Generate a 32-byte key using SHA-256
        self::$encryption_key = hash('sha256', $key_material, true);

        return self::$encryption_key;
    }

    /**
     * Get the plugin file path.
     *
     * @since 1.0.0
     * @return string Plugin file path.
     */
    public static function get_plugin_file() {
        if (self::$plugin_file !== null) {
            return self::$plugin_file;
        }

        if (defined('FLOYNK_PLUGIN_FILE')) {
            return FLOYNK_PLUGIN_FILE;
        }

        // Fallback - calculate from this file's location
        return dirname(dirname(dirname(__FILE__))) . '/floynk.php';
    }

    /**
     * Get the plugin directory path.
     *
     * @since 1.0.0
     * @param string $path Optional path to append.
     * @return string Plugin directory path.
     */
    public static function get_plugin_dir($path = '') {
        if (defined('FLOYNK_PLUGIN_DIR')) {
            $dir = FLOYNK_PLUGIN_DIR;
        } else {
            $dir = plugin_dir_path(self::get_plugin_file());
        }

        return rtrim($dir, '/\\') . '/' . ltrim($path, '/\\');
    }

    /**
     * Get the plugin URL.
     *
     * @since 1.0.0
     * @param string $path Optional path to append.
     * @return string Plugin URL.
     */
    public static function get_plugin_url($path = '') {
        if (defined('FLOYNK_PLUGIN_URL')) {
            $url = FLOYNK_PLUGIN_URL;
        } else {
            $url = plugin_dir_url(self::get_plugin_file());
        }

        return rtrim($url, '/') . '/' . ltrim($path, '/');
    }

    /**
     * Get a directory path.
     *
     * @since 1.0.0
     * @param string $directory Directory key from DIRECTORIES constant.
     * @param string $file      Optional file path within directory.
     * @return string Full directory path.
     */
    public static function get_directory($directory, $file = '') {
        $dir = self::DIRECTORIES[$directory] ?? $directory;
        return self::get_plugin_dir($dir . '/' . ltrim($file, '/'));
    }

    /**
     * Get an asset URL.
     *
     * @since 1.0.0
     * @param string $path Asset path relative to assets directory.
     * @return string Full asset URL.
     */
    public static function get_asset_url($path) {
        return self::get_plugin_url('assets/' . ltrim($path, '/'));
    }

    /**
     * Get an option name.
     *
     * @since 1.0.0
     * @param string $option Option key from OPTIONS constant.
     * @return string Option name.
     */
    public static function get_option_name($option) {
        return self::OPTIONS[$option] ?? self::OPTION_PREFIX . $option;
    }

    /**
     * Get a cache key.
     *
     * @since 1.0.0
     * @param string $key Cache key from CACHE_KEYS constant.
     * @return string Cache key.
     */
    public static function get_cache_key($key) {
        return self::CACHE_KEYS[$key] ?? self::OPTION_PREFIX . 'cache_' . $key;
    }

    /**
     * Get cache duration for a specific cache type.
     *
     * @since 1.0.0
     * @param string $key Cache key.
     * @return int Cache duration in seconds.
     */
    public static function get_cache_duration($key) {
        return self::CACHE_DURATIONS[$key] ?? 3600;
    }

    /**
     * Get the API timeout value.
     *
     * @since 1.0.0
     * @return int Timeout in seconds.
     */
    public static function get_api_timeout() {
        if (defined('FLOYNK_API_TIMEOUT')) {
            return (int) FLOYNK_API_TIMEOUT;
        }

        return self::API_TIMEOUT;
    }

    /**
     * Get all defined constants as an array.
     *
     * Useful for debugging or displaying plugin information.
     *
     * @since 1.0.0
     * @return array Array of constant names and values.
     */
    public static function get_all() {
        return [
            'version'         => self::get_version(),
            'db_version'      => self::get_db_version(),
            'min_php_version' => self::MIN_PHP_VERSION,
            'min_wp_version'  => self::MIN_WP_VERSION,
            'min_wc_version'  => self::MIN_WC_VERSION,
            'text_domain'     => self::TEXT_DOMAIN,
            'rest_namespace'  => self::REST_NAMESPACE,
            'environment'     => self::get_environment(),
            'api_url'         => self::get_api_url(),
            'app_url'         => self::get_app_url(),
            'ssl_verify'      => self::get_ssl_verify(),
            'debug'           => self::is_debug(),
            'plugin_dir'      => self::get_plugin_dir(),
            'plugin_url'      => self::get_plugin_url(),
            'api_timeout'     => self::get_api_timeout(),
        ];
    }
}
