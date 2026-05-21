<?php
/**
 * Plugin helper functions
 *
 * Global helper functions for the Floynk plugin. These functions provide
 * convenient access to common plugin functionality.
 *
 * @package    Floynk
 * @subpackage Floynk/Core
 * @since      1.0.0
 */

// Exit if accessed directly.
if (!defined('ABSPATH')) {
    exit;
}

use Floynk\Core\Constants;

if (!function_exists('floynk_get_plugin_path')) {
    /**
     * Get the plugin path.
     *
     * @since 1.0.0
     * @param string $path Optional path to append.
     * @return string Full plugin path.
     */
    function floynk_get_plugin_path($path = '') {
        return Constants::get_plugin_dir($path);
    }
}

if (!function_exists('floynk_get_plugin_url')) {
    /**
     * Get the plugin URL.
     *
     * @since 1.0.0
     * @param string $path Optional path to append.
     * @return string Full plugin URL.
     */
    function floynk_get_plugin_url($path = '') {
        return Constants::get_plugin_url($path);
    }
}

if (!function_exists('floynk_get_template_path')) {
    /**
     * Get the template path.
     *
     * @since 1.0.0
     * @param string $template Optional template file name.
     * @return string Full template path.
     */
    function floynk_get_template_path($template = '') {
        return Constants::get_directory('templates', $template);
    }
}

if (!function_exists('floynk_get_asset_url')) {
    /**
     * Get asset URL.
     *
     * @since 1.0.0
     * @param string $path Asset path relative to assets directory.
     * @return string Full asset URL.
     */
    function floynk_get_asset_url($path) {
        return Constants::get_asset_url($path);
    }
}

if (!function_exists('floynk_get_api_url')) {
    /**
     * Get the API URL.
     *
     * @since 1.0.0
     * @param string $endpoint Optional API endpoint to append.
     * @return string Full API URL.
     */
    function floynk_get_api_url($endpoint = '') {
        if (empty($endpoint)) {
            return Constants::get_api_url();
        }
        return Constants::get_api_url() . '/' . ltrim($endpoint, '/');
    }
}

if (!function_exists('floynk_get_api_endpoint')) {
    /**
     * Get a specific API endpoint URL.
     *
     * @since 1.0.0
     * @param string $endpoint Endpoint key from Constants::API_ENDPOINTS.
     * @param array  $params   Optional parameters for sprintf replacement.
     * @return string Full API endpoint URL.
     */
    function floynk_get_api_endpoint($endpoint, $params = []) {
        return Constants::get_api_endpoint($endpoint, $params);
    }
}

if (!function_exists('floynk_get_app_url')) {
    /**
     * Get the Floynk app URL.
     *
     * @since 1.0.0
     * @param string $path Optional path to append.
     * @return string Full app URL.
     */
    function floynk_get_app_url($path = '') {
        $url = Constants::get_app_url();
        if (!empty($path)) {
            $url .= '/' . ltrim($path, '/');
        }
        return $url;
    }
}

if (!function_exists('floynk_get_signup_url')) {
    /**
     * Get the signup URL with optional parameters.
     *
     * @since 1.0.0
     * @param array $params Query parameters to add.
     * @return string Signup URL.
     */
    function floynk_get_signup_url($params = []) {
        return Constants::get_signup_url($params);
    }
}

if (!function_exists('floynk_get_option')) {
    /**
     * Get a plugin option from the settings array.
     *
     * @since 1.0.0
     * @param string $key     Option key.
     * @param mixed  $default Default value if option not found.
     * @return mixed Option value or default.
     */
    function floynk_get_option($key, $default = null) {
        $option_name = Constants::get_option_name('settings');
        $settings = get_option($option_name, []);
        return isset($settings[$key]) ? $settings[$key] : $default;
    }
}

if (!function_exists('floynk_update_option')) {
    /**
     * Update a plugin option in the settings array.
     *
     * @since 1.0.0
     * @param string $key   Option key.
     * @param mixed  $value Option value.
     * @return bool True if updated, false otherwise.
     */
    function floynk_update_option($key, $value) {
        $option_name = Constants::get_option_name('settings');
        $settings = get_option($option_name, []);
        $settings[$key] = $value;
        return update_option($option_name, $settings);
    }
}

if (!function_exists('floynk_is_connected')) {
    /**
     * Check if the plugin is connected to Floynk.
     *
     * @since 1.0.0
     * @return bool True if connected.
     */
    function floynk_is_connected() {
        $option_name = Constants::get_option_name('connection_status');
        $status = get_option($option_name, []);
        return isset($status['status']) && $status['status'] === 'active';
    }
}

if (!function_exists('floynk_get_version')) {
    /**
     * Get the plugin version.
     *
     * @since 1.0.0
     * @return string Plugin version.
     */
    function floynk_get_version() {
        return Constants::get_version();
    }
}

if (!function_exists('floynk_is_debug')) {
    /**
     * Check if debug mode is enabled.
     *
     * @since 1.0.0
     * @return bool True if debug mode is enabled.
     */
    function floynk_is_debug() {
        return Constants::is_debug();
    }
}

if (!function_exists('floynk_get_environment')) {
    /**
     * Get the current environment.
     *
     * @since 1.0.0
     * @return string Environment name (production, staging, development, local).
     */
    function floynk_get_environment() {
        return Constants::get_environment();
    }
}

if (!function_exists('floynk_is_production')) {
    /**
     * Check if running in production environment.
     *
     * @since 1.0.0
     * @return bool True if production.
     */
    function floynk_is_production() {
        return Constants::is_production();
    }
}

if (!function_exists('floynk_is_development')) {
    /**
     * Check if running in development environment.
     *
     * @since 1.0.0
     * @return bool True if development or local.
     */
    function floynk_is_development() {
        return Constants::is_development();
    }
}

if (!function_exists('floynk_get_encryption_key')) {
    /**
     * Get the encryption key for sensitive data.
     *
     * @since 1.0.0
     * @return string Encryption key (32 bytes for AES-256).
     */
    function floynk_get_encryption_key() {
        return Constants::get_encryption_key();
    }
}

if (!function_exists('floynk_ssl_verify')) {
    /**
     * Check if SSL verification is enabled.
     *
     * @since 1.0.0
     * @return bool True if SSL verification is enabled.
     */
    function floynk_ssl_verify() {
        return Constants::get_ssl_verify();
    }
}

if (!function_exists('floynk_get_cache_key')) {
    /**
     * Get a cache key.
     *
     * @since 1.0.0
     * @param string $key Cache key identifier.
     * @return string Full cache key.
     */
    function floynk_get_cache_key($key) {
        return Constants::get_cache_key($key);
    }
}

if (!function_exists('floynk_get_cache_duration')) {
    /**
     * Get cache duration for a specific cache type.
     *
     * @since 1.0.0
     * @param string $key Cache key identifier.
     * @return int Cache duration in seconds.
     */
    function floynk_get_cache_duration($key) {
        return Constants::get_cache_duration($key);
    }
}

if (!function_exists('floynk_get_constants')) {
    /**
     * Get all plugin constants as an array.
     *
     * Useful for debugging or displaying plugin information.
     *
     * @since 1.0.0
     * @return array Array of constant names and values.
     */
    function floynk_get_constants() {
        return Constants::get_all();
    }
}

if (!function_exists('floynk_encrypt')) {
    /**
     * Encrypt sensitive data.
     *
     * Uses AES-256-GCM encryption (or CBC as fallback) with a key derived
     * from WordPress AUTH_KEY and SECURE_AUTH_KEY constants.
     *
     * @since 1.0.0
     * @param string      $data    The data to encrypt.
     * @param string|null $context Optional context for domain separation.
     * @return string|false The encrypted data as base64, or false on failure.
     */
    function floynk_encrypt($data, $context = null) {
        $encryption = \Floynk\Core\Security\Encryption::instance();
        return $encryption->encrypt($data, $context);
    }
}

if (!function_exists('floynk_decrypt')) {
    /**
     * Decrypt data that was encrypted with floynk_encrypt().
     *
     * @since 1.0.0
     * @param string      $encrypted The encrypted data (base64 encoded).
     * @param string|null $context   Optional context used during encryption.
     * @return string|false The decrypted data, or false on failure.
     */
    function floynk_decrypt($encrypted, $context = null) {
        $encryption = \Floynk\Core\Security\Encryption::instance();
        return $encryption->decrypt($encrypted, $context);
    }
}

if (!function_exists('floynk_verify_encryption_config')) {
    /**
     * Verify that the encryption system is properly configured.
     *
     * Checks for OpenSSL extension, required cipher methods, and
     * properly configured WordPress security keys.
     *
     * @since 1.0.0
     * @return array{valid: bool, errors: array<string>} Validation result with any errors.
     */
    function floynk_verify_encryption_config() {
        $encryption = \Floynk\Core\Security\Encryption::instance();
        return $encryption->verify_configuration();
    }
}

// ============================================================================
// API Client Helper Functions
// ============================================================================

if (!function_exists('floynk_get_api_client')) {
    /**
     * Get a new instance of the API client.
     *
     * Creates a new ApiClient instance configured with the current
     * plugin settings and credentials.
     *
     * @since 1.0.0
     * @return \Floynk\Core\Api\ApiClient The API client instance.
     */
    function floynk_get_api_client() {
        return new \Floynk\Core\Api\ApiClient();
    }
}

if (!function_exists('floynk_api_get')) {
    /**
     * Perform a GET request to the Floynk API.
     *
     * Convenience wrapper around the ApiClient for simple GET requests.
     *
     * @since 1.0.0
     * @param string $endpoint API endpoint path.
     * @param array  $params   Optional query parameters.
     * @return array Result array with success, data, error_code, error_message, status_code.
     */
    function floynk_api_get($endpoint, $params = []) {
        $client = floynk_get_api_client();
        return $client->get($endpoint, $params);
    }
}

if (!function_exists('floynk_api_post')) {
    /**
     * Perform a POST request to the Floynk API.
     *
     * Convenience wrapper around the ApiClient for simple POST requests.
     *
     * @since 1.0.0
     * @param string $endpoint API endpoint path.
     * @param array  $body     Request body data.
     * @return array Result array with success, data, error_code, error_message, status_code.
     */
    function floynk_api_post($endpoint, $body = []) {
        $client = floynk_get_api_client();
        return $client->post($endpoint, $body);
    }
}

// ============================================================================
// Authentication Helper Functions
// ============================================================================

if (!function_exists('floynk_get_authentication')) {
    /**
     * Get a new instance of the Authentication handler.
     *
     * @since 1.0.0
     * @return \Floynk\Core\Auth\Authentication The authentication instance.
     */
    function floynk_get_authentication() {
        return new \Floynk\Core\Auth\Authentication();
    }
}

if (!function_exists('floynk_is_authenticated')) {
    /**
     * Check if the plugin is currently authenticated with Floynk.
     *
     * This is a quick check that doesn't validate against the API.
     * Use floynk_validate_authentication() for a full validation.
     *
     * @since 1.0.0
     * @return bool True if authenticated, false otherwise.
     */
    function floynk_is_authenticated() {
        $auth = floynk_get_authentication();
        return $auth->is_authenticated();
    }
}

if (!function_exists('floynk_validate_authentication')) {
    /**
     * Validate the current authentication token.
     *
     * Performs comprehensive token validation including:
     * - Checking if a token exists
     * - Validating token format
     * - Checking local expiration
     * - Validating against the API (if not recently validated)
     *
     * @since 1.0.0
     * @param bool $force_api_check Whether to force an API validation check.
     * @return array{valid: bool, error_code: string|null, error_message: string|null}
     */
    function floynk_validate_authentication($force_api_check = false) {
        $auth = floynk_get_authentication();
        return $auth->validate_token($force_api_check);
    }
}

if (!function_exists('floynk_get_auth_status')) {
    /**
     * Get the current authentication status for display.
     *
     * Returns a structured array with authentication state information
     * suitable for displaying in admin interfaces.
     *
     * @since 1.0.0
     * @return array{authenticated: bool, status: string, message: string}
     */
    function floynk_get_auth_status() {
        $auth = floynk_get_authentication();
        return $auth->get_auth_status();
    }
}

if (!function_exists('floynk_get_auth_token')) {
    /**
     * Get the current authentication token.
     *
     * Returns the current valid token for API requests.
     * Will attempt to refresh if the token is expired or expiring soon.
     *
     * @since 1.0.0
     * @return string|null The authentication token, or null if unavailable.
     */
    function floynk_get_auth_token() {
        $auth = floynk_get_authentication();
        return $auth->get_token();
    }
}

if (!function_exists('floynk_get_auth_headers')) {
    /**
     * Get authorization headers for API requests.
     *
     * Returns an array of headers suitable for use with wp_remote_request().
     *
     * @since 1.0.0
     * @return array The authorization headers, or empty array if no token.
     */
    function floynk_get_auth_headers() {
        $auth = floynk_get_authentication();
        return $auth->get_auth_headers();
    }
}

// ============================================================================
// Settings Helper Functions
// ============================================================================

if (!function_exists('floynk_get_settings')) {
    /**
     * Get all plugin settings.
     *
     * @since 1.0.0
     * @return array All plugin settings.
     */
    function floynk_get_settings() {
        $option_name = Constants::get_option_name('settings');
        return get_option($option_name, []);
    }
}

if (!function_exists('floynk_update_settings')) {
    /**
     * Update multiple plugin settings at once.
     *
     * @since 1.0.0
     * @param array $settings Array of settings to update (key => value pairs).
     * @return bool True if updated, false otherwise.
     */
    function floynk_update_settings($settings) {
        if (!is_array($settings)) {
            return false;
        }

        $option_name = Constants::get_option_name('settings');
        $current_settings = get_option($option_name, []);
        $updated_settings = array_merge($current_settings, $settings);
        return update_option($option_name, $updated_settings);
    }
}

if (!function_exists('floynk_delete_option')) {
    /**
     * Delete a plugin option from the settings array.
     *
     * @since 1.0.0
     * @param string $key Option key to delete.
     * @return bool True if deleted, false otherwise.
     */
    function floynk_delete_option($key) {
        $option_name = Constants::get_option_name('settings');
        $settings = get_option($option_name, []);

        if (!isset($settings[$key])) {
            return true; // Already doesn't exist
        }

        unset($settings[$key]);
        return update_option($option_name, $settings);
    }
}

if (!function_exists('floynk_get_site_credentials')) {
    /**
     * Get the site credentials (site_id, etc.).
     *
     * @since 1.0.0
     * @param string|null $key Optional specific key to retrieve.
     * @return mixed The credentials array, or specific value if key provided.
     */
    function floynk_get_site_credentials($key = null) {
        $credentials = get_option('floynk_site_credentials', []);

        if ($key !== null) {
            return isset($credentials[$key]) ? $credentials[$key] : null;
        }

        return $credentials;
    }
}

if (!function_exists('floynk_get_connection_status')) {
    /**
     * Get the current connection status.
     *
     * @since 1.0.0
     * @return array Connection status array with status and message details.
     */
    function floynk_get_connection_status() {
        return get_option('floynk_connection_status', ['status' => 'unknown']);
    }
}

// ============================================================================
// Data Formatting Helper Functions
// ============================================================================

if (!function_exists('floynk_format_price')) {
    /**
     * Format a price value for display.
     *
     * Uses WooCommerce formatting if available, otherwise falls back to
     * basic number formatting.
     *
     * @since 1.0.0
     * @param float|string $price     The price to format.
     * @param array        $options   Optional formatting options:
     *                                - 'currency' (string): Currency code (default: store currency)
     *                                - 'decimals' (int): Number of decimal places (default: 2)
     * @return string The formatted price.
     */
    function floynk_format_price($price, $options = []) {
        $price = floatval($price);

        // Use WooCommerce formatting if available
        if (function_exists('wc_price')) {
            $args = [];
            if (isset($options['currency'])) {
                $args['currency'] = $options['currency'];
            }
            return wc_price($price, $args);
        }

        // Fallback to basic formatting
        $decimals = isset($options['decimals']) ? intval($options['decimals']) : 2;
        $currency = isset($options['currency']) ? $options['currency'] : '$';

        return $currency . number_format($price, $decimals);
    }
}

if (!function_exists('floynk_format_date')) {
    /**
     * Format a date/time for display.
     *
     * Uses WordPress date/time settings for formatting.
     *
     * @since 1.0.0
     * @param string|int $date    The date to format (timestamp or date string).
     * @param string     $format  Optional format string (default: WordPress date format).
     * @param bool       $gmt     Whether the input is in GMT (default: false).
     * @return string The formatted date.
     */
    function floynk_format_date($date, $format = '', $gmt = false) {
        // Convert to timestamp if needed
        if (is_string($date)) {
            $timestamp = strtotime($date);
        } else {
            $timestamp = intval($date);
        }

        if ($timestamp === false || $timestamp === 0) {
            return '';
        }

        // Use WordPress date format if not specified
        if (empty($format)) {
            $format = get_option('date_format', 'Y-m-d');
        }

        if ($gmt) {
            return gmdate($format, $timestamp);
        }

        return date_i18n($format, $timestamp);
    }
}

if (!function_exists('floynk_format_datetime')) {
    /**
     * Format a date and time for display.
     *
     * Uses WordPress date/time settings for formatting.
     *
     * @since 1.0.0
     * @param string|int $datetime The datetime to format (timestamp or date string).
     * @param bool       $gmt      Whether the input is in GMT (default: false).
     * @return string The formatted datetime.
     */
    function floynk_format_datetime($datetime, $gmt = false) {
        $date_format = get_option('date_format', 'Y-m-d');
        $time_format = get_option('time_format', 'H:i');
        $format = $date_format . ' ' . $time_format;

        return floynk_format_date($datetime, $format, $gmt);
    }
}

if (!function_exists('floynk_format_percentage')) {
    /**
     * Format a percentage value for display.
     *
     * @since 1.0.0
     * @param float|string $value    The percentage value to format.
     * @param int          $decimals Number of decimal places (default: 1).
     * @return string The formatted percentage with % symbol.
     */
    function floynk_format_percentage($value, $decimals = 1) {
        $value = floatval($value);
        return number_format($value, $decimals) . '%';
    }
}

if (!function_exists('floynk_format_sync_status')) {
    /**
     * Format a sync status for display.
     *
     * Converts internal status codes to human-readable labels.
     *
     * @since 1.0.0
     * @param string $status The sync status code.
     * @return array{label: string, class: string} The formatted label and CSS class.
     */
    function floynk_format_sync_status($status) {
        $statuses = [
            'synced' => [
                'label' => __('Synced', 'floynk-for-woocommerce'),
                'class' => 'floynk-status-synced',
            ],
            'pending' => [
                'label' => __('Pending', 'floynk-for-woocommerce'),
                'class' => 'floynk-status-pending',
            ],
            'syncing' => [
                'label' => __('Syncing...', 'floynk-for-woocommerce'),
                'class' => 'floynk-status-syncing',
            ],
            'error' => [
                'label' => __('Error', 'floynk-for-woocommerce'),
                'class' => 'floynk-status-error',
            ],
            'not_synced' => [
                'label' => __('Not Synced', 'floynk-for-woocommerce'),
                'class' => 'floynk-status-not-synced',
            ],
        ];

        if (isset($statuses[$status])) {
            return $statuses[$status];
        }

        // Default for unknown status
        return [
            'label' => ucfirst(str_replace('_', ' ', $status)),
            'class' => 'floynk-status-unknown',
        ];
    }
}

if (!function_exists('floynk_format_product_data')) {
    /**
     * Format WooCommerce product data for Floynk API.
     *
     * Transforms a WC_Product object into the data structure expected
     * by the Floynk API.
     *
     * @since 1.0.0
     * @param \WC_Product $product The WooCommerce product.
     * @return array The formatted product data.
     */
    function floynk_format_product_data($product) {
        if (!$product instanceof \WC_Product) {
            return [];
        }

        $data = [
            'wc_product_id' => $product->get_id(),
            'sku' => $product->get_sku(),
            'name' => $product->get_name(),
            'description' => $product->get_description(),
            'short_description' => $product->get_short_description(),
            'price' => $product->get_price(),
            'regular_price' => $product->get_regular_price(),
            'sale_price' => $product->get_sale_price(),
            'stock_quantity' => $product->get_stock_quantity(),
            'stock_status' => $product->get_stock_status(),
            'manage_stock' => $product->get_manage_stock(),
            'weight' => $product->get_weight(),
            'length' => $product->get_length(),
            'width' => $product->get_width(),
            'height' => $product->get_height(),
            'type' => $product->get_type(),
            'status' => $product->get_status(),
            'permalink' => $product->get_permalink(),
            'date_created' => $product->get_date_created() ? $product->get_date_created()->format('c') : null,
            'date_modified' => $product->get_date_modified() ? $product->get_date_modified()->format('c') : null,
        ];

        // Add category IDs
        $data['category_ids'] = $product->get_category_ids();

        // Add image URL
        $image_id = $product->get_image_id();
        if ($image_id) {
            $data['image_url'] = wp_get_attachment_url($image_id);
        }

        // Allow filtering the product data
        return apply_filters('floynk_format_product_data', $data, $product);
    }
}

if (!function_exists('floynk_format_order_data')) {
    /**
     * Format WooCommerce order data for Floynk API.
     *
     * Transforms a WC_Order object into the data structure expected
     * by the Floynk API.
     *
     * @since 1.0.0
     * @param \WC_Order $order The WooCommerce order.
     * @return array The formatted order data.
     */
    function floynk_format_order_data($order) {
        if (!$order instanceof \WC_Order) {
            return [];
        }

        $data = [
            'wc_order_id' => $order->get_id(),
            'order_number' => $order->get_order_number(),
            'status' => $order->get_status(),
            'currency' => $order->get_currency(),
            'total' => $order->get_total(),
            'subtotal' => $order->get_subtotal(),
            'total_tax' => $order->get_total_tax(),
            'shipping_total' => $order->get_shipping_total(),
            'discount_total' => $order->get_discount_total(),
            'payment_method' => $order->get_payment_method(),
            'customer_id' => $order->get_customer_id(),
            'billing_email' => $order->get_billing_email(),
            'date_created' => $order->get_date_created() ? $order->get_date_created()->format('c') : null,
            'date_modified' => $order->get_date_modified() ? $order->get_date_modified()->format('c') : null,
            'date_paid' => $order->get_date_paid() ? $order->get_date_paid()->format('c') : null,
        ];

        // Add line items
        $data['line_items'] = [];
        foreach ($order->get_items() as $item) {
            $product = $item->get_product();
            $data['line_items'][] = [
                'product_id' => $item->get_product_id(),
                'variation_id' => $item->get_variation_id(),
                'name' => $item->get_name(),
                'quantity' => $item->get_quantity(),
                'total' => $item->get_total(),
                'sku' => $product ? $product->get_sku() : '',
            ];
        }

        // Allow filtering the order data
        return apply_filters('floynk_format_order_data', $data, $order);
    }
}

// ============================================================================
// Utility Helper Functions
// ============================================================================

if (!function_exists('floynk_sanitize_api_key')) {
    /**
     * Sanitize an API key.
     *
     * Removes any whitespace and validates the format.
     *
     * @since 1.0.0
     * @param string $api_key The API key to sanitize.
     * @return string The sanitized API key.
     */
    function floynk_sanitize_api_key($api_key) {
        // Remove whitespace
        $api_key = trim($api_key);

        // Remove any non-alphanumeric characters except dashes and underscores
        $api_key = preg_replace('/[^a-zA-Z0-9_\-]/', '', $api_key);

        return $api_key;
    }
}

if (!function_exists('floynk_validate_api_key_format')) {
    /**
     * Validate an API key format.
     *
     * Checks if the API key meets the expected format requirements.
     *
     * @since 1.0.0
     * @param string $api_key The API key to validate.
     * @return bool True if the format is valid.
     */
    function floynk_validate_api_key_format($api_key) {
        if (empty($api_key)) {
            return false;
        }

        // Basic format validation - at least 20 characters, alphanumeric with dashes/underscores
        return strlen($api_key) >= 20 && preg_match('/^[a-zA-Z0-9_\-]+$/', $api_key);
    }
}

if (!function_exists('floynk_get_product_sync_status')) {
    /**
     * Get the sync status for a product.
     *
     * @since 1.0.0
     * @param int $product_id The WooCommerce product ID.
     * @return array{status: string, last_sync: string|null, error: string|null}
     */
    function floynk_get_product_sync_status($product_id) {
        return [
            'status' => get_post_meta($product_id, '_floynk_sync_status', true) ?: 'not_synced',
            'last_sync' => get_post_meta($product_id, '_floynk_last_sync', true) ?: null,
            'error' => get_post_meta($product_id, '_floynk_sync_error', true) ?: null,
        ];
    }
}

if (!function_exists('floynk_update_product_sync_status')) {
    /**
     * Update the sync status for a product.
     *
     * @since 1.0.0
     * @param int         $product_id    The WooCommerce product ID.
     * @param string      $status        The sync status (synced, pending, error, etc.).
     * @param string|null $error_message Optional error message if status is 'error'.
     * @return bool True if updated successfully.
     */
    function floynk_update_product_sync_status($product_id, $status, $error_message = null) {
        update_post_meta($product_id, '_floynk_sync_status', sanitize_key($status));
        update_post_meta($product_id, '_floynk_last_sync', current_time('mysql', true));

        if ($error_message !== null) {
            update_post_meta($product_id, '_floynk_sync_error', wp_strip_all_tags($error_message));
        } else {
            delete_post_meta($product_id, '_floynk_sync_error');
        }

        return true;
    }
}

// ============================================================================
// Error Logging Helper Functions
// ============================================================================

if (!function_exists('floynk_get_logger')) {
    /**
     * Get the ErrorLogger singleton instance.
     *
     * @since 1.0.0
     * @return \Floynk\Core\ErrorLogger The error logger instance.
     */
    function floynk_get_logger() {
        return \Floynk\Core\ErrorLogger::instance();
    }
}

if (!function_exists('floynk_log_debug')) {
    /**
     * Log a debug message.
     *
     * Use for detailed debugging information during development.
     *
     * @since 1.0.0
     * @param string $message The log message.
     * @param array  $context Optional context data.
     */
    function floynk_log_debug($message, $context = []) {
        \Floynk\Core\ErrorLogger::log_debug($message, $context);
    }
}

if (!function_exists('floynk_log_info')) {
    /**
     * Log an informational message.
     *
     * Use for general operational information.
     *
     * @since 1.0.0
     * @param string $message The log message.
     * @param array  $context Optional context data.
     */
    function floynk_log_info($message, $context = []) {
        \Floynk\Core\ErrorLogger::log_info($message, $context);
    }
}

if (!function_exists('floynk_log_warning')) {
    /**
     * Log a warning message.
     *
     * Use for exceptional occurrences that are not errors.
     *
     * @since 1.0.0
     * @param string $message The log message.
     * @param array  $context Optional context data.
     */
    function floynk_log_warning($message, $context = []) {
        \Floynk\Core\ErrorLogger::log_warning($message, $context);
    }
}

if (!function_exists('floynk_log_error')) {
    /**
     * Log an error message.
     *
     * Use for runtime errors that should be logged and monitored.
     *
     * @since 1.0.0
     * @param string $message The log message.
     * @param array  $context Optional context data.
     */
    function floynk_log_error($message, $context = []) {
        \Floynk\Core\ErrorLogger::log_error($message, $context);
    }
}

if (!function_exists('floynk_log_critical')) {
    /**
     * Log a critical message.
     *
     * Use for critical conditions requiring immediate attention.
     *
     * @since 1.0.0
     * @param string $message The log message.
     * @param array  $context Optional context data.
     */
    function floynk_log_critical($message, $context = []) {
        \Floynk\Core\ErrorLogger::log_critical($message, $context);
    }
}

if (!function_exists('floynk_log_exception')) {
    /**
     * Log an exception with full context.
     *
     * Automatically extracts exception details and includes stack trace.
     *
     * @since 1.0.0
     * @param \Throwable $exception The exception to log.
     * @param string     $message   Optional additional message.
     * @param array      $context   Optional additional context.
     */
    function floynk_log_exception($exception, $message = '', $context = []) {
        \Floynk\Core\ErrorLogger::log_exception($exception, $message, $context);
    }
}

if (!function_exists('floynk_audit_log')) {
    /**
     * Log an audit trail entry.
     *
     * Use for tracking important operations like authentication,
     * configuration changes, or data modifications.
     *
     * @since 1.0.0
     * @param string $action      The action being performed (e.g., 'login', 'settings_update').
     * @param string $description Description of the action.
     * @param array  $context     Optional context data.
     */
    function floynk_audit_log($action, $description, $context = []) {
        floynk_get_logger()->audit($action, $description, $context);
    }
}

if (!function_exists('floynk_redact_sensitive_data')) {
    /**
     * Redact sensitive data from an array or string.
     *
     * Useful for sanitizing data before displaying or storing.
     *
     * @since 1.0.0
     * @param mixed $data Data to redact (array or string).
     * @return mixed Redacted data.
     */
    function floynk_redact_sensitive_data($data) {
        $logger = floynk_get_logger();

        if (is_array($data)) {
            return $logger->redact_array($data);
        }

        if (is_string($data)) {
            return $logger->redact_string($data);
        }

        return $data;
    }
}

if (!function_exists('floynk_add_sensitive_field')) {
    /**
     * Add a custom sensitive field pattern for redaction.
     *
     * @since 1.0.0
     * @param string $field Field pattern to add (case-insensitive, substring match).
     */
    function floynk_add_sensitive_field($field) {
        \Floynk\Core\ErrorLogger::add_sensitive_field($field);
    }
}
