<?php
namespace Floynk\Core\Api;

use WP_REST_Controller;
use WP_Error;
use WP_REST_Server;
use WP_REST_Request;
use WP_REST_Response;
use Floynk\Core\Capabilities;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Base REST API Controller
 *
 * Provides common functionality for API routes including:
 * - Permission checking using WordPress capabilities
 * - Request validation with multiple field types
 * - Input sanitization
 * - Standardized response formatting
 * - Pagination helpers
 * - Rate limiting support
 * - Request logging for debugging
 *
 * @package    Floynk
 * @subpackage Floynk/Core/Api
 * @since      1.0.0
 */
abstract class BaseController extends WP_REST_Controller {
    /**
     * API Version
     *
     * @var string
     */
    protected $version = 'v1';

    /**
     * Namespace
     *
     * @var string
     */
    protected $namespace = 'floynk/v1';

    /**
     * Resource name
     *
     * @var string
     */
    protected $resource_name;

    /**
     * Required capability for this controller.
     * Child classes can override this to use different capabilities.
     *
     * @var string
     */
    protected $required_capability = Capabilities::MANAGE_SETTINGS;

    /**
     * Default items per page for pagination.
     *
     * @var int
     */
    protected $default_per_page = 10;

    /**
     * Maximum items per page for pagination.
     *
     * @var int
     */
    protected $max_per_page = 100;

    /**
     * Whether to log requests for debugging.
     *
     * @var bool
     */
    protected $enable_request_logging = false;

    /**
     * Constructor
     */
    public function __construct() {
        add_action('rest_api_init', [$this, 'register_routes']);
    }

    /**
     * Check if a given request has admin access.
     *
     * Uses the Capabilities class for centralized permission management.
     * Child controllers can override $required_capability or this method
     * for more specific permission requirements.
     *
     * @since 1.0.0
     * @param WP_REST_Request $request Full data about the request.
     * @return bool|WP_Error True if authorized, WP_Error otherwise.
     */
    public function check_admin_permissions($request = null) {
        return Capabilities::check_rest_permission(
            $this->required_capability,
            __('You do not have permissions to access this resource.', 'floynk-for-woocommerce')
        );
    }

    /**
     * Check if the current user can manage settings.
     *
     * @since 1.0.0
     * @param WP_REST_Request $request Full data about the request.
     * @return bool|WP_Error True if authorized, WP_Error otherwise.
     */
    public function check_settings_permissions($request = null) {
        return Capabilities::check_settings_permission();
    }

    /**
     * Check if the current user can manage products.
     *
     * @since 1.0.0
     * @param WP_REST_Request $request Full data about the request.
     * @return bool|WP_Error True if authorized, WP_Error otherwise.
     */
    public function check_products_permissions($request = null) {
        return Capabilities::check_products_permission();
    }

    /**
     * Check if the current user can manage orders.
     *
     * @since 1.0.0
     * @param WP_REST_Request $request Full data about the request.
     * @return bool|WP_Error True if authorized, WP_Error otherwise.
     */
    public function check_orders_permissions($request = null) {
        return Capabilities::check_orders_permission();
    }

    /**
     * Check permission for a specific capability.
     *
     * Flexible permission check that can be used for custom capabilities.
     *
     * @since 1.0.0
     * @param string          $capability The capability to check.
     * @param WP_REST_Request $request    Full data about the request.
     * @return bool|WP_Error True if authorized, WP_Error otherwise.
     */
    public function check_capability($capability, $request = null) {
        return Capabilities::check_rest_permission(
            $capability,
            __('You do not have permission to perform this action.', 'floynk-for-woocommerce')
        );
    }

    /**
     * Validate request data against a set of rules.
     *
     * Supports validation rules:
     * - required: Field must be present and non-empty
     * - type: Data type (string, integer, boolean, array, email, url, number)
     * - min_length: Minimum string length
     * - max_length: Maximum string length
     * - min: Minimum numeric value
     * - max: Maximum numeric value
     * - pattern: Regular expression pattern
     * - enum: Array of allowed values
     * - sanitize: Sanitization callback name
     *
     * @since 1.0.0
     * @param array $data  Request data to validate.
     * @param array $rules Validation rules keyed by field name.
     * @return true|WP_Error True if valid, WP_Error otherwise.
     */
    protected function validate_request_data($data, $rules) {
        foreach ($rules as $field => $rule) {
            // Check required fields
            if (!empty($rule['required']) && (!isset($data[$field]) || $data[$field] === '' || $data[$field] === null)) {
                return new WP_Error(
                    'rest_missing_field',
                    // translators: %s is the name of the missing required field.
                    sprintf(__('Missing required field: %s', 'floynk-for-woocommerce'), $field),
                    ['status' => 400, 'field' => $field]
                );
            }

            // Skip further validation if field is not present and not required
            if (!isset($data[$field]) || $data[$field] === '' || $data[$field] === null) {
                continue;
            }

            $value = $data[$field];

            // Type validation
            if (!empty($rule['type'])) {
                $type_result = $this->validate_field_type($value, $rule['type']);
                if (is_wp_error($type_result)) {
                    return new WP_Error(
                        'rest_invalid_field_type',
                        // translators: %1$s is the field name, %2$s is the expected type.
                        sprintf(__('Invalid field type for %1$s: expected %2$s', 'floynk-for-woocommerce'), $field, $rule['type']),
                        ['status' => 400, 'field' => $field]
                    );
                }
                if (!$type_result) {
                    return new WP_Error(
                        'rest_invalid_field_type',
                        // translators: %1$s is the field name, %2$s is the expected type.
                        sprintf(__('Invalid field type for %1$s: expected %2$s', 'floynk-for-woocommerce'), $field, $rule['type']),
                        ['status' => 400, 'field' => $field]
                    );
                }
            }

            // String length validation
            if (is_string($value)) {
                if (!empty($rule['min_length']) && strlen($value) < $rule['min_length']) {
                    return new WP_Error(
                        'rest_field_too_short',
                        // translators: %1$s is the field name, %2$d is the minimum character count.
                        sprintf(__('Field %1$s must be at least %2$d characters', 'floynk-for-woocommerce'), $field, $rule['min_length']),
                        ['status' => 400, 'field' => $field]
                    );
                }

                if (!empty($rule['max_length']) && strlen($value) > $rule['max_length']) {
                    return new WP_Error(
                        'rest_field_too_long',
                        // translators: %1$s is the field name, %2$d is the maximum character count.
                        sprintf(__('Field %1$s must be at most %2$d characters', 'floynk-for-woocommerce'), $field, $rule['max_length']),
                        ['status' => 400, 'field' => $field]
                    );
                }
            }

            // Numeric range validation
            if (is_numeric($value)) {
                if (isset($rule['min']) && $value < $rule['min']) {
                    return new WP_Error(
                        'rest_field_too_small',
                        // translators: %1$s is the field name, %2$s is the minimum value.
                        sprintf(__('Field %1$s must be at least %2$s', 'floynk-for-woocommerce'), $field, $rule['min']),
                        ['status' => 400, 'field' => $field]
                    );
                }

                if (isset($rule['max']) && $value > $rule['max']) {
                    return new WP_Error(
                        'rest_field_too_large',
                        // translators: %1$s is the field name, %2$s is the maximum value.
                        sprintf(__('Field %1$s must be at most %2$s', 'floynk-for-woocommerce'), $field, $rule['max']),
                        ['status' => 400, 'field' => $field]
                    );
                }
            }

            // Pattern validation
            if (!empty($rule['pattern']) && is_string($value)) {
                if (!preg_match($rule['pattern'], $value)) {
                    $message = !empty($rule['pattern_message'])
                        ? $rule['pattern_message']
                        // translators: %s is the field name.
                        : sprintf(__('Field %s has an invalid format', 'floynk-for-woocommerce'), $field);
                    return new WP_Error(
                        'rest_invalid_field_format',
                        $message,
                        ['status' => 400, 'field' => $field]
                    );
                }
            }

            // Enum validation
            if (!empty($rule['enum']) && is_array($rule['enum'])) {
                if (!in_array($value, $rule['enum'], true)) {
                    return new WP_Error(
                        'rest_invalid_field_value',
                        sprintf(
                            // translators: %1$s is the field name, %2$s is the list of allowed values.
                            __('Field %1$s must be one of: %2$s', 'floynk-for-woocommerce'),
                            $field,
                            implode(', ', $rule['enum'])
                        ),
                        ['status' => 400, 'field' => $field, 'allowed_values' => $rule['enum']]
                    );
                }
            }

            // Custom validation callback
            if (!empty($rule['validate_callback']) && is_callable($rule['validate_callback'])) {
                $callback_result = call_user_func($rule['validate_callback'], $value, $field, $data);
                if (is_wp_error($callback_result)) {
                    return $callback_result;
                }
                if ($callback_result === false) {
                    return new WP_Error(
                        'rest_invalid_field',
                        // translators: %s is the field name.
                        sprintf(__('Validation failed for field: %s', 'floynk-for-woocommerce'), $field),
                        ['status' => 400, 'field' => $field]
                    );
                }
            }
        }

        return true;
    }

    /**
     * Validate field type.
     *
     * @since 1.0.0
     * @param mixed  $value Field value.
     * @param string $type  Expected type.
     * @return bool|WP_Error True if valid, false or WP_Error otherwise.
     */
    protected function validate_field_type($value, $type) {
        switch ($type) {
            case 'string':
                return is_string($value);

            case 'integer':
            case 'int':
                return is_int($value) || (is_string($value) && ctype_digit($value));

            case 'number':
            case 'float':
                return is_numeric($value);

            case 'boolean':
            case 'bool':
                return is_bool($value) || $value === 'true' || $value === 'false' || $value === '1' || $value === '0' || $value === 1 || $value === 0;

            case 'array':
                return is_array($value);

            case 'object':
                return is_object($value) || (is_array($value) && (empty($value) || array_keys($value) !== range(0, count($value) - 1)));

            case 'email':
                return is_email($value);

            case 'url':
                return filter_var($value, FILTER_VALIDATE_URL) !== false;

            case 'date':
                return $this->is_valid_date($value);

            case 'datetime':
                return $this->is_valid_datetime($value);

            default:
                return true;
        }
    }

    /**
     * Validate a date string.
     *
     * @since 1.0.0
     * @param string $value Date string to validate.
     * @return bool True if valid date.
     */
    protected function is_valid_date($value) {
        if (!is_string($value)) {
            return false;
        }
        $date = \DateTime::createFromFormat('Y-m-d', $value);
        return $date && $date->format('Y-m-d') === $value;
    }

    /**
     * Validate a datetime string.
     *
     * @since 1.0.0
     * @param string $value Datetime string to validate.
     * @return bool True if valid datetime.
     */
    protected function is_valid_datetime($value) {
        if (!is_string($value)) {
            return false;
        }
        // Try ISO 8601 format first
        $date = \DateTime::createFromFormat(\DateTime::ATOM, $value);
        if ($date) {
            return true;
        }
        // Try MySQL datetime format
        $date = \DateTime::createFromFormat('Y-m-d H:i:s', $value);
        return $date && $date->format('Y-m-d H:i:s') === $value;
    }

    /**
     * Sanitize request data according to rules.
     *
     * Applies sanitization callbacks to input data.
     * Common sanitizers: sanitize_text_field, sanitize_email, absint, etc.
     *
     * @since 1.0.0
     * @param array $data  Request data to sanitize.
     * @param array $rules Sanitization rules keyed by field name.
     * @return array Sanitized data.
     */
    protected function sanitize_request_data($data, $rules) {
        $sanitized = [];

        foreach ($data as $field => $value) {
            if (isset($rules[$field])) {
                $sanitized[$field] = $this->sanitize_field($value, $rules[$field]);
            } else {
                // Default sanitization for unknown fields
                $sanitized[$field] = $this->sanitize_field($value, ['type' => 'string']);
            }
        }

        return $sanitized;
    }

    /**
     * Sanitize a single field value.
     *
     * @since 1.0.0
     * @param mixed $value Field value.
     * @param array $rule  Sanitization rule.
     * @return mixed Sanitized value.
     */
    protected function sanitize_field($value, $rule) {
        // Apply custom sanitize callback if provided
        if (!empty($rule['sanitize']) && is_callable($rule['sanitize'])) {
            return call_user_func($rule['sanitize'], $value);
        }

        // Apply sanitize_callback if provided (WordPress REST API style)
        if (!empty($rule['sanitize_callback']) && is_callable($rule['sanitize_callback'])) {
            return call_user_func($rule['sanitize_callback'], $value);
        }

        // Default sanitization based on type
        $type = $rule['type'] ?? 'string';

        switch ($type) {
            case 'string':
                return is_string($value) ? sanitize_text_field($value) : $value;

            case 'integer':
            case 'int':
                return absint($value);

            case 'number':
            case 'float':
                return floatval($value);

            case 'boolean':
            case 'bool':
                return filter_var($value, FILTER_VALIDATE_BOOLEAN);

            case 'email':
                return sanitize_email($value);

            case 'url':
                return esc_url_raw($value);

            case 'textarea':
                return sanitize_textarea_field($value);

            case 'html':
                return wp_kses_post($value);

            case 'array':
                return is_array($value) ? array_map(function($v) {
                    return is_string($v) ? sanitize_text_field($v) : $v;
                }, $value) : [];

            default:
                return $value;
        }
    }

    /**
     * Get pagination parameters from request.
     *
     * @since 1.0.0
     * @param WP_REST_Request $request REST request object.
     * @return array Pagination parameters with 'page', 'per_page', and 'offset'.
     */
    protected function get_pagination_params($request) {
        $page = max(1, (int) $request->get_param('page') ?: 1);
        $per_page = (int) $request->get_param('per_page') ?: $this->default_per_page;
        $per_page = min($per_page, $this->max_per_page);
        $per_page = max(1, $per_page);
        $offset = ($page - 1) * $per_page;

        return [
            'page' => $page,
            'per_page' => $per_page,
            'offset' => $offset,
        ];
    }

    /**
     * Format paginated response with headers.
     *
     * @since 1.0.0
     * @param array $items       Items for current page.
     * @param int   $total_items Total number of items.
     * @param int   $page        Current page number.
     * @param int   $per_page    Items per page.
     * @return WP_REST_Response Response with pagination headers.
     */
    protected function format_paginated_response($items, $total_items, $page, $per_page) {
        $total_pages = ceil($total_items / $per_page);

        $response = $this->format_response([
            'items' => $items,
            'pagination' => [
                'page' => $page,
                'per_page' => $per_page,
                'total_items' => $total_items,
                'total_pages' => $total_pages,
            ],
        ]);

        // Add pagination headers
        $response->header('X-WP-Total', $total_items);
        $response->header('X-WP-TotalPages', $total_pages);

        return $response;
    }

    /**
     * Get common collection parameters for route registration.
     *
     * Returns standard parameters for paginated endpoints.
     *
     * @since 1.0.0
     * @return array Collection parameters schema.
     */
    public function get_collection_params() {
        return [
            'page' => [
                'description' => __('Current page of the collection.', 'floynk-for-woocommerce'),
                'type' => 'integer',
                'default' => 1,
                'minimum' => 1,
                'sanitize_callback' => 'absint',
                'validate_callback' => 'rest_validate_request_arg',
            ],
            'per_page' => [
                'description' => __('Maximum number of items to be returned in result set.', 'floynk-for-woocommerce'),
                'type' => 'integer',
                'default' => $this->default_per_page,
                'minimum' => 1,
                'maximum' => $this->max_per_page,
                'sanitize_callback' => 'absint',
                'validate_callback' => 'rest_validate_request_arg',
            ],
            'search' => [
                'description' => __('Limit results to those matching a string.', 'floynk-for-woocommerce'),
                'type' => 'string',
                'sanitize_callback' => 'sanitize_text_field',
                'validate_callback' => 'rest_validate_request_arg',
            ],
            'order' => [
                'description' => __('Order sort attribute ascending or descending.', 'floynk-for-woocommerce'),
                'type' => 'string',
                'default' => 'desc',
                'enum' => ['asc', 'desc'],
                'validate_callback' => 'rest_validate_request_arg',
            ],
            'orderby' => [
                'description' => __('Sort collection by object attribute.', 'floynk-for-woocommerce'),
                'type' => 'string',
                'default' => 'date',
                'sanitize_callback' => 'sanitize_text_field',
                'validate_callback' => 'rest_validate_request_arg',
            ],
        ];
    }

    /**
     * Format API response.
     *
     * @since 1.0.0
     * @param mixed $response Response data.
     * @param int   $status   HTTP status code.
     * @return WP_REST_Response
     */
    protected function format_response($response, $status = 200) {
        return new WP_REST_Response([
            'success' => $status >= 200 && $status < 300,
            'data' => $response
        ], $status);
    }

    /**
     * Format success response with message.
     *
     * @since 1.0.0
     * @param string $message Success message.
     * @param mixed  $data    Optional response data.
     * @param int    $status  HTTP status code.
     * @return WP_REST_Response
     */
    protected function format_success($message, $data = null, $status = 200) {
        $response_data = [
            'message' => $message,
        ];

        if ($data !== null) {
            $response_data['data'] = $data;
        }

        return new WP_REST_Response([
            'success' => true,
            'data' => $response_data
        ], $status);
    }

    /**
     * Format error response.
     *
     * @since 1.0.0
     * @param string $message    Error message.
     * @param int    $status     HTTP status code.
     * @param array  $data       Additional error data.
     * @param string $error_code Optional specific error code.
     * @return WP_Error
     */
    protected function format_error($message, $status = 400, $data = [], $error_code = 'floynk_api_error') {
        return new WP_Error(
            $error_code,
            $message,
            array_merge(['status' => $status], $data)
        );
    }

    /**
     * Format not found error.
     *
     * @since 1.0.0
     * @param string $resource_type Type of resource not found.
     * @return WP_Error
     */
    protected function format_not_found($resource_type = '') {
        $message = $resource_type
            // translators: %s is the resource type (e.g. "Product", "Order").
            ? sprintf(__('%s not found', 'floynk-for-woocommerce'), $resource_type)
            : __('Resource not found', 'floynk-for-woocommerce');

        return $this->format_error($message, 404, [], 'floynk_not_found');
    }

    /**
     * Format validation error from WP_Error.
     *
     * @since 1.0.0
     * @param WP_Error $error Validation error.
     * @return WP_Error Formatted error.
     */
    protected function format_validation_error($error) {
        if (!is_wp_error($error)) {
            return $this->format_error(__('Validation failed', 'floynk-for-woocommerce'), 400);
        }

        return new WP_Error(
            $error->get_error_code(),
            $error->get_error_message(),
            array_merge(
                ['status' => 400],
                $error->get_error_data() ?: []
            )
        );
    }

    /**
     * Log a REST API request for debugging.
     *
     * @since 1.0.0
     * @param WP_REST_Request $request Request object.
     * @param string          $context Optional context for the log.
     * @return void
     */
    protected function log_request($request, $context = '') {
        if (!$this->enable_request_logging) {
            return;
        }

        if (!defined('FLOYNK_DEBUG') || !FLOYNK_DEBUG) {
            return;
        }

        $log_data = [
            'context' => $context ?: static::class,
            'method' => $request->get_method(),
            'route' => $request->get_route(),
            'params' => $this->redact_sensitive_params($request->get_params()),
            'user_id' => get_current_user_id(),
            'time' => current_time('mysql'),
        ];

        // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
        error_log('[Floynk API] ' . wp_json_encode($log_data));
    }

    /**
     * Redact sensitive parameters from log data.
     *
     * @since 1.0.0
     * @param array $params Request parameters.
     * @return array Parameters with sensitive data redacted.
     */
    protected function redact_sensitive_params($params) {
        $sensitive_keys = [
            'password',
            'api_key',
            'token',
            'secret',
            'authorization',
            'credit_card',
            'card_number',
            'cvv',
            'cvc',
        ];

        foreach ($params as $key => $value) {
            $key_lower = strtolower($key);
            foreach ($sensitive_keys as $sensitive) {
                if (strpos($key_lower, $sensitive) !== false) {
                    $params[$key] = '[REDACTED]';
                    break;
                }
            }

            // Recursively redact nested arrays
            if (is_array($value)) {
                $params[$key] = $this->redact_sensitive_params($value);
            }
        }

        return $params;
    }

    /**
     * Check rate limit for the current request.
     *
     * Uses WordPress transients for simple rate limiting.
     * Returns true if request is allowed, WP_Error if rate limited.
     *
     * @since 1.0.0
     * @param string $action      Action identifier.
     * @param int    $limit       Maximum requests allowed.
     * @param int    $window      Time window in seconds.
     * @param string $identifier  Optional custom identifier (defaults to user ID or IP).
     * @return true|WP_Error True if allowed, WP_Error if rate limited.
     */
    protected function check_rate_limit($action, $limit = 60, $window = 60, $identifier = '') {
        if (empty($identifier)) {
            $identifier = is_user_logged_in()
                ? 'user_' . get_current_user_id()
                : 'ip_' . $this->get_client_ip();
        }

        $transient_key = 'floynk_rate_' . md5($action . '_' . $identifier);
        $current = get_transient($transient_key);

        if ($current === false) {
            set_transient($transient_key, 1, $window);
            return true;
        }

        if ((int) $current >= $limit) {
            return new WP_Error(
                'rest_rate_limit_exceeded',
                __('Rate limit exceeded. Please try again later.', 'floynk-for-woocommerce'),
                [
                    'status' => 429,
                    'retry_after' => $window,
                ]
            );
        }

        set_transient($transient_key, (int) $current + 1, $window);
        return true;
    }

    /**
     * Get the client IP address.
     *
     * @since 1.0.0
     * @return string Client IP address.
     */
    protected function get_client_ip() {
        $ip_headers = [
            'HTTP_CF_CONNECTING_IP', // Cloudflare
            'HTTP_X_FORWARDED_FOR',  // Proxy
            'HTTP_X_REAL_IP',        // Nginx
            'REMOTE_ADDR',           // Standard
        ];

        foreach ($ip_headers as $header) {
            if (!empty($_SERVER[$header])) {
                $ip = sanitize_text_field( wp_unslash( $_SERVER[$header] ) );
                // Handle comma-separated IPs (X-Forwarded-For)
                if (strpos($ip, ',') !== false) {
                    $ip = trim(explode(',', $ip)[0]);
                }
                if (filter_var($ip, FILTER_VALIDATE_IP)) {
                    return $ip;
                }
            }
        }

        return '0.0.0.0';
    }

    /**
     * Wrap an exception or error in a standardized WP_Error response.
     *
     * @since 1.0.0
     * @param \Throwable $exception The exception to wrap.
     * @param int        $status    HTTP status code.
     * @return WP_Error
     */
    protected function handle_exception($exception, $status = 500) {
        $message = defined('FLOYNK_DEBUG') && FLOYNK_DEBUG
            ? $exception->getMessage()
            : __('An unexpected error occurred. Please try again.', 'floynk-for-woocommerce');

        // Log the full exception for debugging
        if (defined('FLOYNK_DEBUG') && FLOYNK_DEBUG) {
            // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
            error_log('[Floynk API Exception] ' . $exception->getMessage() . "\n" . $exception->getTraceAsString());
        }

        return $this->format_error($message, $status, [], 'floynk_exception');
    }

    /**
     * Get the REST URL for a resource.
     *
     * @since 1.0.0
     * @param int|string $id Optional resource ID.
     * @return string Full REST URL.
     */
    protected function get_rest_url($id = null) {
        $url = rest_url($this->namespace . '/' . $this->resource_name);
        if ($id !== null) {
            $url .= '/' . $id;
        }
        return $url;
    }

    /**
     * Add Link headers for pagination.
     *
     * @since 1.0.0
     * @param WP_REST_Response $response Response object.
     * @param int              $page     Current page.
     * @param int              $total_pages Total pages.
     * @return WP_REST_Response Response with Link headers.
     */
    protected function add_pagination_links($response, $page, $total_pages) {
        $base_url = $this->get_rest_url();
        $links = [];

        if ($page > 1) {
            $links[] = '<' . add_query_arg('page', $page - 1, $base_url) . '>; rel="prev"';
        }
        if ($page < $total_pages) {
            $links[] = '<' . add_query_arg('page', $page + 1, $base_url) . '>; rel="next"';
        }
        if ($total_pages > 1) {
            $links[] = '<' . add_query_arg('page', 1, $base_url) . '>; rel="first"';
            $links[] = '<' . add_query_arg('page', $total_pages, $base_url) . '>; rel="last"';
        }

        if (!empty($links)) {
            $response->header('Link', implode(', ', $links));
        }

        return $response;
    }
}