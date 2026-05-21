<?php
/**
 * Handles communication with the Floynk API.
 *
 * Provides a wrapper around WordPress HTTP functions for making API requests
 * with comprehensive error handling, request logging with sensitive data
 * redaction, and SSL verification control.
 *
 * @package Floynk\Core\Api
 * @since   1.0.0
 */

namespace Floynk\Core\Api;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Floynk API Client Class
 *
 * Wraps WordPress HTTP functions (wp_remote_request, wp_remote_get, etc.)
 * to provide a clean interface for making API requests to the Floynk backend.
 *
 * Features:
 * - GET, POST, PUT, PATCH, DELETE HTTP methods
 * - Comprehensive error handling (WP_Error, HTTP errors, JSON errors)
 * - Request logging with sensitive data redaction
 * - Configurable SSL verification
 * - Automatic header management (Authorization, Content-Type)
 *
 * @since 1.0.0
 */
class ApiClient {

    /**
     * Floynk API Base URL.
     *
     * @since 1.0.0
     * @var string
     */
    private $api_base_url;

    /**
     * Floynk API Key (from settings).
     *
     * @since 1.0.0
     * @var string
     */
    private $api_key;

    /**
     * Connection status details.
     *
     * @since 1.0.0
     * @var array
     */
    private $connection_status;

    /**
     * Request timeout in seconds.
     *
     * @since 1.0.0
     * @var int
     */
    private $timeout = 30;

    /**
     * Whether SSL verification is enabled.
     *
     * @since 1.0.0
     * @var bool|null Null means use default from constant.
     */
    private $ssl_verify = null;

    /**
     * Whether logging is enabled.
     *
     * @since 1.0.0
     * @var bool
     */
    private $logging_enabled = true;

    /**
     * Sensitive fields to redact from logs.
     *
     * @since 1.0.0
     * @var array
     */
    private static $sensitive_fields = [
        'password',
        'api_key',
        'apikey',
        'api-key',
        'secret',
        'token',
        'access_token',
        'refresh_token',
        'site_token',
        'authorization',
        'auth',
        'credentials',
        'credit_card',
        'card_number',
        'cvv',
        'ssn',
        'social_security',
    ];

    /**
     * Constructor.
     *
     * Initializes API properties from constants and options.
     * Can optionally accept configuration overrides for testing.
     *
     * @since 1.0.0
     *
     * @param array $config Optional configuration overrides:
     *                      - 'api_base_url' (string) Override the API base URL
     *                      - 'api_key' (string) Override the API key
     *                      - 'timeout' (int) Override the request timeout
     *                      - 'ssl_verify' (bool) Override SSL verification setting
     *                      - 'logging_enabled' (bool) Enable/disable request logging
     */
    public function __construct( array $config = [] ) {
        // Set API base URL
        if ( isset( $config['api_base_url'] ) ) {
            $this->api_base_url = $config['api_base_url'];
        } else {
            $this->api_base_url = defined( 'FLOYNK_API_URL' ) ? FLOYNK_API_URL : 'https://app.floynk.com/api/v1';
        }

        // Set API key
        if ( isset( $config['api_key'] ) ) {
            $this->api_key = $config['api_key'];
        } else {
            $settings = get_option( 'floynk_settings', [] );
            $this->api_key = isset( $settings['floynk_api_key'] ) ? $settings['floynk_api_key'] : '';
        }

        // Set timeout
        if ( isset( $config['timeout'] ) ) {
            $this->timeout = (int) $config['timeout'];
        }

        // Set SSL verification
        if ( isset( $config['ssl_verify'] ) ) {
            $this->ssl_verify = (bool) $config['ssl_verify'];
        }

        // Set logging
        if ( isset( $config['logging_enabled'] ) ) {
            $this->logging_enabled = (bool) $config['logging_enabled'];
        }

        $this->connection_status = get_option( 'floynk_connection_status', [ 'status' => 'unknown' ] );
    }

    /**
     * Perform a GET request.
     *
     * @param string $endpoint API endpoint path.
     * @param array  $params   Query parameters.
     * @return array Result array: ['success' => bool, 'data' => array|null, 'error_code' => string|null, 'error_message' => string|null, 'status_code' => int|null]
     */
    public function get($endpoint, $params = []) {
        $endpoint_with_query = $endpoint;
        if (!empty($params)) {
             $endpoint_with_query = add_query_arg($params, $endpoint);
        }
        return $this->request('GET', $endpoint_with_query);
    }

    /**
     * Perform a POST request.
     *
     * @param string $endpoint API endpoint path.
     * @param array  $body     Request body data.
     * @return array Result array: ['success' => bool, 'data' => array|null, 'error_code' => string|null, 'error_message' => string|null, 'status_code' => int|null]
     */
    public function post($endpoint, $body = []) {
        $args = [
            'body' => wp_json_encode($body)
        ];
        return $this->request('POST', $endpoint, $args);
    }

    /**
     * Perform a PUT request.
     *
     * @param string $endpoint API endpoint path.
     * @param array  $body     Request body data.
     * @return array Result array: ['success' => bool, 'data' => array|null, 'error_code' => string|null, 'error_message' => string|null, 'status_code' => int|null]
     */
    public function put($endpoint, $body = []) {
         $args = [
            'body' => wp_json_encode($body)
        ];
        return $this->request('PUT', $endpoint, $args);
    }

    /**
     * Perform a DELETE request.
     *
     * @param string $endpoint API endpoint path.
     * @param array  $body     Optional request body data.
     * @return array Result array: ['success' => bool, 'data' => array|null, 'error_code' => string|null, 'error_message' => string|null, 'status_code' => int|null]
     */
    public function delete($endpoint, $body = []) {
        $args = [];
         if (!empty($body)) {
             $args['body'] = wp_json_encode($body);
         }
        return $this->request('DELETE', $endpoint, $args);
    }

    /**
     * Perform a PATCH request.
     *
     * @param string $endpoint API endpoint path.
     * @param array  $body     Request body data.
     * @return array Result array.
     */
    public function patch($endpoint, $body = []) {
        $args = [
            'body' => wp_json_encode($body)
        ];
        return $this->request('PATCH', $endpoint, $args);
    }

    /**
     * Generic request handler. Processes the request and handles the response.
     *
     * Handles all HTTP communication with the Floynk API, including:
     * - Building the request URL and headers
     * - Logging requests with sensitive data redaction
     * - Making the actual HTTP request via WordPress HTTP API
     * - Processing and normalizing the response
     * - Error handling for WP_Error, HTTP errors, and JSON errors
     *
     * @since 1.0.0
     *
     * @param string $method   HTTP method (GET, POST, PUT, PATCH, DELETE).
     * @param string $endpoint API endpoint path (can include query string).
     * @param array  $args     Arguments for wp_remote_request (body should be pre-encoded if needed).
     * @return array           Structured response: [
     *                           'success' => bool,
     *                           'data' => array|null,
     *                           'error_code' => string|null,
     *                           'error_message' => string|null,
     *                           'status_code' => int|null
     *                         ]
     */
    private function request( $method, $endpoint, $args = [] ) {
        $url = $this->api_base_url . '/' . ltrim( $endpoint, '/' ); // Ensure single slash

        $default_args = [
            'method'    => strtoupper( $method ),
            'timeout'   => $this->timeout,
            'headers'   => $this->get_headers(),
            'sslverify' => $this->get_ssl_verify(),
        ];

        $request_args = wp_parse_args( $args, $default_args );

        if ( in_array( $request_args['method'], [ 'POST', 'PUT', 'PATCH' ], true ) && ! empty( $request_args['body'] ) && ! isset( $request_args['headers']['Content-Type'] ) ) {
            $request_args['headers']['Content-Type'] = 'application/json; charset=utf-8';
        }

        // Log the request with sensitive data redaction
        $this->log_request( $request_args['method'], $url, $request_args['headers'], $request_args['body'] ?? null );

        // Make the request
        $response = wp_remote_request( $url, $request_args );

        // --- Response Handling ---

        // Check for WP_Error (e.g., connection timeout, DNS error)
        if ( is_wp_error( $response ) ) {
            $error_code = $response->get_error_code();
            $error_message = $response->get_error_message();
            $this->log_error( "WP_Error: [{$error_code}] {$error_message} for {$method} {$endpoint}" );
            return [
                'success'       => false,
                'data'          => null,
                'error_code'    => $error_code,
                'error_message' => $error_message,
                'status_code'   => null, // No HTTP status code available
            ];
        }

        // Get response details
        $status_code = wp_remote_retrieve_response_code( $response );
        $body = wp_remote_retrieve_body( $response );

        // Decode JSON response body
        $decoded_body = null;
        if ( ! empty( $body ) ) {
            $decoded_body = json_decode( $body, true );
            $json_error = json_last_error();

            // Check for JSON decoding errors (only if body wasn't empty)
            if ( JSON_ERROR_NONE !== $json_error ) {
                $this->log_error( "JSON Decode Error: Error code {$json_error} for {$method} {$endpoint}. Body: " . substr( $body, 0, 200 ) );
                return [
                    'success'       => false,
                    'data'          => null,
                    'error_code'    => 'json_decode_error',
                    'error_message' => 'Failed to decode JSON response: ' . json_last_error_msg(),
                    'status_code'   => $status_code,
                ];
            }
        }

        // Check for HTTP errors (4xx or 5xx)
        if ( $status_code >= 400 ) {
            $error_message = __( 'Unknown API error occurred.', 'floynk-for-woocommerce' );
            $api_error_code = 'api_error_' . $status_code;

            // Try to extract a more specific message/code from the decoded response body
            if ( is_array( $decoded_body ) ) {
                if ( isset( $decoded_body['message'] ) ) {
                    $error_message = sanitize_text_field( $decoded_body['message'] );
                } elseif ( isset( $decoded_body['detail'] ) ) {
                    $error_message = sanitize_text_field( $decoded_body['detail'] );
                } elseif ( isset( $decoded_body['error'] ) ) {
                    $error_message = sanitize_text_field( $decoded_body['error'] );
                }
                // Optionally get a specific code if provided by the API
                if ( isset( $decoded_body['code'] ) ) {
                    $api_error_code = sanitize_key( $decoded_body['code'] );
                }
            } elseif ( ! empty( $body ) ) {
                // If JSON decode failed but body exists, use raw body for error context (truncated)
                $error_message = sprintf( 'API Error (Status %d, Non-JSON Response)', $status_code );
                $this->log_error( 'Non-JSON Error Body: ' . substr( $body, 0, 500 ) );
            }

            $this->log_error( "HTTP Error: Status {$status_code} [{$api_error_code}] for {$method} {$endpoint}. Message: {$error_message}" );
            return [
                'success'       => false,
                'data'          => $decoded_body, // Return error body for potential details
                'error_code'    => $api_error_code,
                'error_message' => $error_message,
                'status_code'   => $status_code,
            ];
        }

        // Success (2xx status code)
        $this->log_info( "Success: [{$method}] {$endpoint} - Status {$status_code}" );
        return [
            'success'       => true,
            'data'          => $decoded_body,
            'error_code'    => null,
            'error_message' => null,
            'status_code'   => $status_code,
        ];
    }

    /**
     * Get common request headers.
     *
     * Builds the headers array for API requests including:
     * - Accept header (application/json)
     * - Authorization header (Token)
     * - User-Agent header
     *
     * @since 1.0.0
     *
     * @return array Headers array.
     */
    private function get_headers() {
        $headers = [
            'Accept' => 'application/json',
            // Content-Type added in request() method if needed for POST/PUT/PATCH
        ];

        // Add Authorization header using simple Token auth
        if ( ! empty( $this->api_key ) ) {
            $headers['Authorization'] = 'Token ' . $this->api_key;
        }

        // Add User-Agent
        $plugin_version = defined( 'FLOYNK_VERSION' ) ? FLOYNK_VERSION : '1.0.0';
        $wp_version = function_exists( 'get_bloginfo' ) ? get_bloginfo( 'version' ) : 'unknown';
        $site_url = function_exists( 'home_url' ) ? home_url() : 'unknown';
        $headers['User-Agent'] = "FloynkWordPressPlugin/{$plugin_version} WordPress/{$wp_version}; {$site_url}";

        return $headers;
    }

    // =========================================================================
    // SSL Verification Control
    // =========================================================================

    /**
     * Get the SSL verification setting.
     *
     * Priority:
     * 1. Instance-level setting (set via constructor or set_ssl_verify)
     * 2. FLOYNK_SSL_VERIFY constant
     * 3. Default to true (always verify SSL in production)
     *
     * @since 1.0.0
     *
     * @return bool Whether SSL verification is enabled.
     */
    public function get_ssl_verify() {
        if ( null !== $this->ssl_verify ) {
            return $this->ssl_verify;
        }

        if ( defined( 'FLOYNK_SSL_VERIFY' ) ) {
            return (bool) FLOYNK_SSL_VERIFY;
        }

        // Default to true for security
        return true;
    }

    /**
     * Set the SSL verification setting.
     *
     * WARNING: Disabling SSL verification is a security risk and should only
     * be done in development/testing environments.
     *
     * @since 1.0.0
     *
     * @param bool $verify Whether to verify SSL certificates.
     * @return self For method chaining.
     */
    public function set_ssl_verify( $verify ) {
        $this->ssl_verify = (bool) $verify;
        return $this;
    }

    // =========================================================================
    // Logging Methods
    // =========================================================================

    /**
     * Enable or disable request logging.
     *
     * @since 1.0.0
     *
     * @param bool $enabled Whether logging is enabled.
     * @return self For method chaining.
     */
    public function set_logging_enabled( $enabled ) {
        $this->logging_enabled = (bool) $enabled;
        return $this;
    }

    /**
     * Check if logging is enabled.
     *
     * @since 1.0.0
     *
     * @return bool Whether logging is enabled.
     */
    public function is_logging_enabled() {
        return $this->logging_enabled;
    }

    /**
     * Log a request with sensitive data redaction.
     *
     * @since 1.0.0
     *
     * @param string      $method  HTTP method.
     * @param string      $url     Request URL.
     * @param array       $headers Request headers.
     * @param string|null $body    Request body (JSON string).
     */
    private function log_request( $method, $url, $headers, $body = null ) {
        if ( ! $this->logging_enabled ) {
            return;
        }

        // Redact URL parameters
        $log_url = $this->redact_url( $url );

        // Redact headers
        $log_headers = $this->redact_headers( $headers );

        // Build log message
        $log_message = "Floynk API Request: [{$method}] {$log_url}";
        $log_message .= ' Headers: ' . wp_json_encode( $log_headers );

        // Log body for POST/PUT/PATCH (redacted)
        if ( $body && in_array( $method, [ 'POST', 'PUT', 'PATCH' ], true ) ) {
            $log_body = $this->redact_body( $body );
            $log_message .= ' Body: ' . $log_body;
        }

        $this->log_info( $log_message );
    }

    /**
     * Log an info message.
     *
     * @since 1.0.0
     *
     * @param string $message Message to log.
     */
    private function log_info( $message ) {
        if ( ! $this->logging_enabled ) {
            return;
        }

        // Only log in debug mode to avoid cluttering production logs
        if ( defined( 'FLOYNK_DEBUG' ) && FLOYNK_DEBUG ) {
            // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
            error_log( 'Floynk API: ' . $message );
        }
    }

    /**
     * Log an error message.
     *
     * @since 1.0.0
     *
     * @param string $message Error message to log.
     */
    private function log_error( $message ) {
        if ( ! $this->logging_enabled ) {
            return;
        }

        // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
        error_log( 'Floynk API Error: ' . $message );
    }

    /**
     * Redact sensitive data from URL.
     *
     * @since 1.0.0
     *
     * @param string $url URL to redact.
     * @return string Redacted URL.
     */
    private function redact_url( $url ) {
        // Redact token values in URL
        $redacted = preg_replace( '/(Token|SiteToken)\s+\S+/i', '$1 [REDACTED]', $url );

        // Redact query parameters with sensitive names
        foreach ( self::$sensitive_fields as $field ) {
            $redacted = preg_replace( '/([?&])' . preg_quote( $field, '/' ) . '=[^&]*/i', '$1' . $field . '=[REDACTED]', $redacted );
        }

        return $redacted;
    }

    /**
     * Redact sensitive data from headers.
     *
     * @since 1.0.0
     *
     * @param array $headers Headers array.
     * @return array Redacted headers.
     */
    private function redact_headers( $headers ) {
        $redacted = [];

        foreach ( $headers as $name => $value ) {
            $lower_name = strtolower( $name );

            // Check if header name matches sensitive fields
            if ( 'authorization' === $lower_name ) {
                // Redact the token value but keep the auth type
                $redacted[ $name ] = preg_replace( '/(Token|SiteToken|Bearer)\s+\S+/i', '$1 [REDACTED]', $value );
            } elseif ( in_array( $lower_name, self::$sensitive_fields, true ) ) {
                $redacted[ $name ] = '[REDACTED]';
            } else {
                $redacted[ $name ] = $value;
            }
        }

        return $redacted;
    }

    /**
     * Redact sensitive data from request body.
     *
     * @since 1.0.0
     *
     * @param string $body JSON-encoded body string.
     * @return string Redacted body string.
     */
    private function redact_body( $body ) {
        if ( empty( $body ) ) {
            return $body;
        }

        // Decode JSON
        $data = json_decode( $body, true );
        if ( JSON_ERROR_NONE !== json_last_error() ) {
            // If not valid JSON, just truncate
            return substr( $body, 0, 200 ) . ( strlen( $body ) > 200 ? '...' : '' );
        }

        // Redact sensitive fields
        $redacted = $this->redact_array( $data );

        return wp_json_encode( $redacted );
    }

    /**
     * Recursively redact sensitive fields from an array.
     *
     * @since 1.0.0
     *
     * @param array $data Data array to redact.
     * @return array Redacted data.
     */
    private function redact_array( $data ) {
        if ( ! is_array( $data ) ) {
            return $data;
        }

        $redacted = [];

        foreach ( $data as $key => $value ) {
            $lower_key = strtolower( $key );

            // Check if key matches sensitive fields
            $is_sensitive = false;
            foreach ( self::$sensitive_fields as $field ) {
                if ( false !== strpos( $lower_key, $field ) ) {
                    $is_sensitive = true;
                    break;
                }
            }

            if ( $is_sensitive ) {
                $redacted[ $key ] = '[REDACTED]';
            } elseif ( is_array( $value ) ) {
                $redacted[ $key ] = $this->redact_array( $value );
            } else {
                $redacted[ $key ] = $value;
            }
        }

        return $redacted;
    }

    /**
     * Get the list of sensitive field names.
     *
     * @since 1.0.0
     *
     * @return array List of sensitive field names.
     */
    public static function get_sensitive_fields() {
        return self::$sensitive_fields;
    }

    /**
     * Add a custom sensitive field to redact.
     *
     * @since 1.0.0
     *
     * @param string $field Field name to add.
     */
    public static function add_sensitive_field( $field ) {
        $field = strtolower( trim( $field ) );
        if ( ! empty( $field ) && ! in_array( $field, self::$sensitive_fields, true ) ) {
            self::$sensitive_fields[] = $field;
        }
    }

    // =========================================================================
    // Configuration Getters
    // =========================================================================

    /**
     * Get the API base URL.
     *
     * @since 1.0.0
     *
     * @return string API base URL.
     */
    public function get_api_base_url() {
        return $this->api_base_url;
    }

    /**
     * Get the request timeout.
     *
     * @since 1.0.0
     *
     * @return int Timeout in seconds.
     */
    public function get_timeout() {
        return $this->timeout;
    }

    /**
     * Set the request timeout.
     *
     * @since 1.0.0
     *
     * @param int $timeout Timeout in seconds.
     * @return self For method chaining.
     */
    public function set_timeout( $timeout ) {
        $this->timeout = max( 1, (int) $timeout );
        return $this;
    }

    /**
     * Test the connection to the Floynk API using current credentials.
     *
     * Performs a lightweight request to a status endpoint.
     *
     * @since 1.0.0
     *
     * @return array Result array from the request method:
     *               ['success' => bool, 'data' => array|null, 'error_code' => string|null, 'error_message' => string|null, 'status_code' => int|null]
     */
    /**
     * Register a new free plugin account with the Floynk backend.
     *
     * Unauthenticated call — the backend validates the request based on
     * the payload contents. Returns the generated API key on success.
     *
     * @since 1.1.0
     * @return array Standard result array.
     */
    public function register_site() {
        $body = [
            'site_url'            => home_url(),
            'site_name'           => get_bloginfo( 'name' ) ?: wp_parse_url( home_url(), PHP_URL_HOST ),
            'plugin_version'      => defined( 'FLOYNK_VERSION' ) ? FLOYNK_VERSION : '1.0.0',
            'platform_version'    => get_bloginfo( 'version' ),
            'woocommerce_version' => defined( 'WC_VERSION' ) ? WC_VERSION : '',
        ];

        // Registration is unauthenticated — temporarily clear the API key
        // so the Authorization header is not sent.
        $original_key  = $this->api_key;
        $this->api_key = '';

        $result = $this->post( '/plugin/register/', $body );

        $this->api_key = $original_key;

        return $result;
    }

    public function test_connection() {
        // Plugin auth status endpoint
        $endpoint = '/plugin/auth/status/';

        $this->log_info( "Testing connection via {$endpoint}" );

        // Use the existing get method, which calls the request method with error handling
        $result = $this->get( $endpoint );

        // The result is already in the standardized format returned by request()
        return $result;
    }

    // --- Settings Sync Methods ---

    /**
     * Get plugin-relevant settings from the Floynk API.
     *
     * @since 1.1.0
     *
     * @return array Result array from the request method.
     */
    public function get_plugin_settings() {
        return $this->get('/plugin/settings/');
    }

    /**
     * Update plugin-relevant settings on the Floynk API.
     *
     * @since 1.1.0
     *
     * @param array $settings Partial settings to update.
     * @return array Result array from the request method.
     */
    public function update_plugin_settings($settings) {
        return $this->put('/plugin/settings/', $settings);
    }

    // --- Product Sync Methods ---

    /**
     * Get a list of products from Floynk API.
     *
     * @param array $params Optional query parameters for filtering, pagination, etc.
     * @return array Result array from the request method.
     */
    public function get_products($params = []) {
        $endpoint = '/products/'; // Assuming standard REST endpoint
        return $this->get($endpoint, $params);
    }

    /**
     * Get a single product from Floynk API by ID.
     *
     * @param string|int $product_id Floynk product ID.
     * @return array Result array from the request method.
     */
    public function get_product($product_id) {
        // Ensure product ID is properly encoded for the URL path segment
        $endpoint = sprintf('/products/%s/', rawurlencode($product_id)); // Use rawurlencode for path segments
        return $this->get($endpoint);
    }

     /**
     * Create a new product via Floynk API.
     *
     * @param array $product_data Data for the new product.
     * @return array Result array from the request method.
     */
    public function create_product($product_data) {
        $endpoint = '/products/'; // Assuming standard REST endpoint
        // TODO: Add input validation for required fields?
        return $this->post($endpoint, $product_data);
    }

    /**
     * Update an existing product via Floynk API.
     *
     * @param string|int $product_id   Floynk product ID to update.
     * @param array      $product_data Data to update.
     * @return array Result array from the request method.
     */
    public function update_product($product_id, $product_data) {
        $endpoint = sprintf('/products/%s/', rawurlencode($product_id)); // Assuming standard REST endpoint
         // TODO: Add input validation?
        return $this->put($endpoint, $product_data);
    }

     /**
     * Delete a product via Floynk API.
     *
     * @param string|int $product_id Floynk product ID to delete.
     * @return array Result array from the request method.
     */
    public function delete_product($product_id) {
        $endpoint = sprintf('/products/%s/', rawurlencode($product_id)); // Assuming standard REST endpoint
        return $this->delete($endpoint);
    }

    // TODO: Consider a bulk sync_products method if the API supports it.

    // --- Order Sync Methods ---

    /**
     * Get a list of orders from Floynk API.
     *
     * @param array $params Optional query parameters for filtering, pagination, etc.
     * @return array Result array from the request method.
     */
    public function get_orders($params = []) {
        $endpoint = '/orders/'; // Assuming standard REST endpoint
        return $this->get($endpoint, $params);
    }

    /**
     * Update the status of an order via Floynk API.
     *
     * @param string|int $order_id    Floynk order ID.
     * @param array      $status_data Data containing the new status and any relevant info.
     *                                Example: ['status' => 'shipped', 'tracking_number' => '12345']
     * @return array Result array from the request method.
     */
    public function update_order_status($order_id, $status_data) {
         // Assuming status update is a PUT/PATCH on a specific sub-resource or the main resource
         // Let's assume PUT on a status sub-resource for this example
        $endpoint = sprintf('/orders/%s/status/', rawurlencode($order_id));
        return $this->put($endpoint, $status_data);
    }

    // TODO: Consider a bulk sync_orders method if the API supports it.

    // --- Bol.com Methods ---

    /**
     * Verify Bol.com API credentials.
     *
     * Sends client ID and secret to the Floynk API for validation
     * against the Bol.com Retailer API.
     *
     * @since 1.2.0
     *
     * @param string $client_id     Bol.com API Client ID.
     * @param string $client_secret Bol.com API Client Secret.
     * @return array Result array from the request method.
     */
    public function verify_bolcom( $client_id, $client_secret ) {
        return $this->post( '/plugin/bolcom/verify/', [
            'client_id'     => $client_id,
            'client_secret' => $client_secret,
        ] );
    }

    /**
     * List Bol.com accounts for the current store.
     *
     * @since 1.2.0
     *
     * @return array Result array from the request method.
     */
    public function list_bolcom_accounts() {
        return $this->get( '/plugin/bolcom/' );
    }

    /**
     * Create a new Bol.com account.
     *
     * @since 1.2.0
     *
     * @param array $data Account data (client_id, client_secret, name, seller_id,
     *                     offering_country, repricer_focus_country).
     * @return array Result array from the request method.
     */
    public function create_bolcom_account( $data ) {
        return $this->post( '/plugin/bolcom/', $data );
    }

    /**
     * Delete a Bol.com account by UUID.
     *
     * @since 1.2.0
     *
     * @param string $uuid The Bol.com account UUID.
     * @return array Result array from the request method.
     */
    public function delete_bolcom_account( $uuid ) {
        return $this->delete( '/plugin/bolcom/' . rawurlencode( $uuid ) . '/' );
    }

    // --- Repricer Methods ---

    /**
     * List repricers for the store.
     *
     * @since 1.3.0
     *
     * @param array $params Query parameters (page, page_size, active, search, has_buy_block).
     * @return array Result array from the request method.
     */
    /**
     * Trigger a Bol.com offer import.
     *
     * @since 1.4.0
     *
     * @return array Result with task_id for progress tracking.
     */
    public function trigger_offer_import() {
        return $this->post( '/plugin/bolcom/import/' );
    }

    /**
     * Get offer import status.
     *
     * @since 1.4.0
     *
     * @param string $task_id Optional task ID for specific import.
     * @return array Result with status, total_items, items_processed.
     */
    public function get_import_status( string $task_id = '' ) {
        $url = '/plugin/bolcom/import/';
        if ( $task_id ) {
            $url .= '?task_id=' . urlencode( $task_id );
        }
        return $this->get( $url );
    }

    public function get_repricers(array $params = []) {
        $query = http_build_query($params);
        $url = '/plugin/repricers/' . ($query ? '?' . $query : '');
        return $this->get($url);
    }

    /**
     * Get a single repricer by ID.
     *
     * @since 1.3.0
     *
     * @param int $repricer_id Repricer ID.
     * @return array Result array from the request method.
     */
    public function get_repricer(int $repricer_id) {
        return $this->get("/plugin/repricers/{$repricer_id}/");
    }

    /**
     * Update a repricer (prices, active, etc.).
     *
     * @since 1.3.0
     *
     * @param int   $repricer_id Repricer ID.
     * @param array $data        Fields to update.
     * @return array Result array from the request method.
     */
    public function update_repricer(int $repricer_id, array $data) {
        return $this->patch("/plugin/repricers/{$repricer_id}/", $data);
    }

    /**
     * Toggle repricer active state.
     *
     * @since 1.3.0
     *
     * @param int $repricer_id Repricer ID.
     * @return array Result array from the request method.
     */
    public function toggle_repricer(int $repricer_id) {
        return $this->post("/plugin/repricers/{$repricer_id}/activate/");
    }

    /**
     * Trigger manual hunt for a repricer.
     *
     * @since 1.3.0
     *
     * @param int $repricer_id Repricer ID.
     * @return array Result array from the request method.
     */
    public function hunt_repricer(int $repricer_id) {
        return $this->post("/plugin/repricers/{$repricer_id}/hunt/");
    }

    /**
     * Restore original price for a repricer.
     *
     * @since 1.3.0
     *
     * @param int $repricer_id Repricer ID.
     * @return array Result array from the request method.
     */
    public function restore_repricer(int $repricer_id) {
        return $this->post("/plugin/repricers/{$repricer_id}/restore/");
    }

    /**
     * Bulk update multiple repricers.
     *
     * @since 1.3.0
     *
     * @param array $updates Array of {id, changes} objects.
     * @return array Result array from the request method.
     */
    public function bulk_update_repricers(array $updates) {
        return $this->post('/plugin/repricers/bulk-update/', ['updates' => $updates]);
    }

    /**
     * Deregister (hard delete) the plugin account.
     * Only for Level 2 users.
     *
     * @since 1.3.0
     *
     * @return array Result array from the request method.
     */
    public function deregister() {
        return $this->delete('/plugin/deregister/');
    }

}
