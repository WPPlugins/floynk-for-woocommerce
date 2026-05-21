<?php
/**
 * Comprehensive error logging utility with sensitive data redaction.
 *
 * Provides a centralized logging system for the Floynk plugin with support for
 * multiple log levels, context data, sensitive data redaction, and audit trails.
 *
 * @package    Floynk
 * @subpackage Floynk/Core
 * @since      1.0.0
 */

namespace Floynk\Core;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Error Logger Class
 *
 * Handles all logging operations for the Floynk plugin with comprehensive
 * sensitive data redaction to ensure security and privacy.
 *
 * Features:
 * - Multiple log levels (debug, info, notice, warning, error, critical)
 * - Automatic sensitive data redaction (passwords, tokens, API keys, etc.)
 * - Contextual logging with structured data
 * - Configurable log destinations (error_log, custom handlers)
 * - Audit trail support for tracking important operations
 * - Stack trace capture for errors
 * - Performance-conscious lazy evaluation
 *
 * @since 1.0.0
 */
class ErrorLogger {

    /**
     * Log level constants - following PSR-3 severity levels.
     *
     * @since 1.0.0
     */
    public const LEVEL_DEBUG    = 'debug';
    public const LEVEL_INFO     = 'info';
    public const LEVEL_NOTICE   = 'notice';
    public const LEVEL_WARNING  = 'warning';
    public const LEVEL_ERROR    = 'error';
    public const LEVEL_CRITICAL = 'critical';

    /**
     * Numeric priority for log levels (higher = more severe).
     *
     * @since 1.0.0
     * @var array<string, int>
     */
    private const LEVEL_PRIORITY = [
        self::LEVEL_DEBUG    => 100,
        self::LEVEL_INFO     => 200,
        self::LEVEL_NOTICE   => 300,
        self::LEVEL_WARNING  => 400,
        self::LEVEL_ERROR    => 500,
        self::LEVEL_CRITICAL => 600,
    ];

    /**
     * Singleton instance.
     *
     * @since 1.0.0
     * @var ErrorLogger|null
     */
    private static $instance = null;

    /**
     * Minimum log level to record.
     *
     * @since 1.0.0
     * @var string
     */
    private $minimum_level = self::LEVEL_DEBUG;

    /**
     * Whether logging is enabled.
     *
     * @since 1.0.0
     * @var bool
     */
    private $enabled = true;

    /**
     * Log prefix for all messages.
     *
     * @since 1.0.0
     * @var string
     */
    private $prefix = '[Floynk]';

    /**
     * Sensitive field patterns to redact.
     *
     * Keys are matched against field names (case-insensitive, substring match).
     *
     * @since 1.0.0
     * @var array<string>
     */
    private static $sensitive_fields = [
        // Authentication
        'password',
        'passwd',
        'pwd',
        'secret',
        'token',
        'access_token',
        'refresh_token',
        'site_token',
        'auth_token',
        'bearer',
        'jwt',
        // API keys
        'api_key',
        'apikey',
        'api-key',
        'api_secret',
        'client_secret',
        'private_key',
        'signing_key',
        // Authorization
        'authorization',
        'auth',
        'credentials',
        'session',
        'cookie',
        // Financial
        'credit_card',
        'card_number',
        'card_num',
        'cvv',
        'cvc',
        'ccv',
        'expiry',
        'exp_date',
        'account_number',
        'routing_number',
        'iban',
        'swift',
        'bank_account',
        // Personal identifiable information (PII)
        'ssn',
        'social_security',
        'national_id',
        'tax_id',
        'sin', // Social Insurance Number
        'nino', // National Insurance Number
        // Encryption
        'encryption_key',
        'enc_key',
        'decrypt',
        'cipher',
        'salt',
        'nonce',
        'iv', // Initialization Vector
        // Database
        'db_password',
        'db_pass',
        'database_password',
        'mysql_password',
    ];

    /**
     * Sensitive URL parameter patterns to redact.
     *
     * @since 1.0.0
     * @var array<string>
     */
    private static $sensitive_url_params = [
        'token',
        'key',
        'api_key',
        'apikey',
        'secret',
        'password',
        'auth',
        'access_token',
        'refresh_token',
        'code', // OAuth authorization code
        'state', // OAuth state (may contain sensitive info)
    ];

    /**
     * Custom log handlers.
     *
     * @since 1.0.0
     * @var array<callable>
     */
    private $handlers = [];

    /**
     * Get the singleton instance.
     *
     * @since 1.0.0
     * @return ErrorLogger The singleton instance.
     */
    public static function instance(): ErrorLogger {
        if ( self::$instance === null ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Constructor.
     *
     * Initializes the logger with default settings based on environment.
     *
     * @since 1.0.0
     */
    public function __construct() {
        // Set minimum level based on debug mode
        if ( defined( 'FLOYNK_DEBUG' ) && FLOYNK_DEBUG ) {
            $this->minimum_level = self::LEVEL_DEBUG;
        } else {
            // In production, only log warnings and above by default
            $this->minimum_level = self::LEVEL_WARNING;
        }

        // Check if logging is explicitly disabled
        if ( defined( 'FLOYNK_DISABLE_LOGGING' ) && FLOYNK_DISABLE_LOGGING ) {
            $this->enabled = false;
        }
    }

    // =========================================================================
    // Public Logging Methods
    // =========================================================================

    /**
     * Log a debug message.
     *
     * Use for detailed debugging information during development.
     *
     * @since 1.0.0
     *
     * @param string               $message The log message.
     * @param array<string, mixed> $context Optional context data.
     */
    public function debug( string $message, array $context = [] ): void {
        $this->log( self::LEVEL_DEBUG, $message, $context );
    }

    /**
     * Log an informational message.
     *
     * Use for general operational information (e.g., "Sync started").
     *
     * @since 1.0.0
     *
     * @param string               $message The log message.
     * @param array<string, mixed> $context Optional context data.
     */
    public function info( string $message, array $context = [] ): void {
        $this->log( self::LEVEL_INFO, $message, $context );
    }

    /**
     * Log a notice message.
     *
     * Use for normal but significant events.
     *
     * @since 1.0.0
     *
     * @param string               $message The log message.
     * @param array<string, mixed> $context Optional context data.
     */
    public function notice( string $message, array $context = [] ): void {
        $this->log( self::LEVEL_NOTICE, $message, $context );
    }

    /**
     * Log a warning message.
     *
     * Use for exceptional occurrences that are not errors (e.g., deprecated API usage).
     *
     * @since 1.0.0
     *
     * @param string               $message The log message.
     * @param array<string, mixed> $context Optional context data.
     */
    public function warning( string $message, array $context = [] ): void {
        $this->log( self::LEVEL_WARNING, $message, $context );
    }

    /**
     * Log an error message.
     *
     * Use for runtime errors that do not require immediate action but should be logged.
     *
     * @since 1.0.0
     *
     * @param string               $message The log message.
     * @param array<string, mixed> $context Optional context data.
     */
    public function error( string $message, array $context = [] ): void {
        $this->log( self::LEVEL_ERROR, $message, $context );
    }

    /**
     * Log a critical message.
     *
     * Use for critical conditions requiring immediate attention.
     *
     * @since 1.0.0
     *
     * @param string               $message The log message.
     * @param array<string, mixed> $context Optional context data.
     */
    public function critical( string $message, array $context = [] ): void {
        $this->log( self::LEVEL_CRITICAL, $message, $context );
    }

    /**
     * Log an exception with full context.
     *
     * Automatically extracts exception details and includes stack trace.
     *
     * @since 1.0.0
     *
     * @param \Throwable           $exception The exception to log.
     * @param string               $message   Optional additional message.
     * @param array<string, mixed> $context   Optional additional context.
     */
    public function exception( \Throwable $exception, string $message = '', array $context = [] ): void {
        $exception_context = [
            'exception_class'   => get_class( $exception ),
            'exception_code'    => $exception->getCode(),
            'exception_file'    => $exception->getFile(),
            'exception_line'    => $exception->getLine(),
            'exception_trace'   => $this->format_trace( $exception->getTrace() ),
        ];

        // Include previous exception if exists
        $previous = $exception->getPrevious();
        if ( $previous !== null ) {
            $exception_context['previous_exception'] = [
                'class'   => get_class( $previous ),
                'message' => $previous->getMessage(),
                'code'    => $previous->getCode(),
            ];
        }

        $merged_context = array_merge( $exception_context, $context );

        $log_message = $message !== '' ? $message . ': ' : '';
        $log_message .= $exception->getMessage();

        $this->log( self::LEVEL_ERROR, $log_message, $merged_context );
    }

    /**
     * Log an audit trail entry.
     *
     * Use for tracking important operations like authentication,
     * configuration changes, or data modifications.
     *
     * @since 1.0.0
     *
     * @param string               $action      The action being performed (e.g., 'login', 'settings_update').
     * @param string               $description Description of the action.
     * @param array<string, mixed> $context     Optional context data.
     */
    public function audit( string $action, string $description, array $context = [] ): void {
        $audit_context = array_merge(
            [
                'audit_action'    => $action,
                'audit_timestamp' => current_time( 'mysql', true ),
                'audit_user_id'   => get_current_user_id(),
                'audit_ip'        => $this->get_client_ip(),
            ],
            $context
        );

        $this->log( self::LEVEL_INFO, '[AUDIT] ' . $description, $audit_context );
    }

    /**
     * Log an API request/response for debugging.
     *
     * @since 1.0.0
     *
     * @param string               $method   HTTP method.
     * @param string               $endpoint API endpoint.
     * @param array<string, mixed> $context  Request/response details.
     */
    public function api_call( string $method, string $endpoint, array $context = [] ): void {
        $api_context = array_merge(
            [
                'http_method' => strtoupper( $method ),
                'endpoint'    => $this->redact_url( $endpoint ),
            ],
            $context
        );

        $this->log(
            self::LEVEL_DEBUG,
            sprintf( 'API Call: [%s] %s', strtoupper( $method ), $this->redact_url( $endpoint ) ),
            $api_context
        );
    }

    // =========================================================================
    // Core Logging Method
    // =========================================================================

    /**
     * Log a message with the specified level.
     *
     * @since 1.0.0
     *
     * @param string               $level   Log level (use class constants).
     * @param string               $message The log message.
     * @param array<string, mixed> $context Optional context data.
     */
    public function log( string $level, string $message, array $context = [] ): void {
        // Check if logging is enabled
        if ( ! $this->enabled ) {
            return;
        }

        // Validate log level
        if ( ! isset( self::LEVEL_PRIORITY[ $level ] ) ) {
            $level = self::LEVEL_INFO;
        }

        // Check minimum level
        if ( self::LEVEL_PRIORITY[ $level ] < self::LEVEL_PRIORITY[ $this->minimum_level ] ) {
            return;
        }

        // Redact sensitive data in message
        $safe_message = $this->redact_string( $message );

        // Redact sensitive data in context
        $safe_context = $this->redact_array( $context );

        // Build the formatted log entry
        $formatted_message = $this->format_message( $level, $safe_message, $safe_context );

        // Write to error_log
        // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
        error_log( $formatted_message );

        // Call custom handlers
        foreach ( $this->handlers as $handler ) {
            try {
                call_user_func( $handler, $level, $safe_message, $safe_context, $formatted_message );
            } catch ( \Throwable $e ) {
                // Silently ignore handler errors to prevent infinite loops
                // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
                error_log( $this->prefix . ' [ERROR] Log handler failed: ' . $e->getMessage() );
            }
        }

        /**
         * Fires after a log entry is recorded.
         *
         * @since 1.0.0
         *
         * @param string               $level      Log level.
         * @param string               $message    The redacted log message.
         * @param array<string, mixed> $context    The redacted context data.
         * @param string               $formatted  The fully formatted log entry.
         */
        do_action( 'floynk_log_recorded', $level, $safe_message, $safe_context, $formatted_message );
    }

    // =========================================================================
    // Configuration Methods
    // =========================================================================

    /**
     * Set the minimum log level.
     *
     * @since 1.0.0
     *
     * @param string $level Minimum log level.
     * @return self For method chaining.
     */
    public function set_minimum_level( string $level ): self {
        if ( isset( self::LEVEL_PRIORITY[ $level ] ) ) {
            $this->minimum_level = $level;
        }
        return $this;
    }

    /**
     * Get the current minimum log level.
     *
     * @since 1.0.0
     *
     * @return string Current minimum level.
     */
    public function get_minimum_level(): string {
        return $this->minimum_level;
    }

    /**
     * Enable or disable logging.
     *
     * @since 1.0.0
     *
     * @param bool $enabled Whether logging should be enabled.
     * @return self For method chaining.
     */
    public function set_enabled( bool $enabled ): self {
        $this->enabled = $enabled;
        return $this;
    }

    /**
     * Check if logging is enabled.
     *
     * @since 1.0.0
     *
     * @return bool Whether logging is enabled.
     */
    public function is_enabled(): bool {
        return $this->enabled;
    }

    /**
     * Set the log prefix.
     *
     * @since 1.0.0
     *
     * @param string $prefix Log prefix.
     * @return self For method chaining.
     */
    public function set_prefix( string $prefix ): self {
        $this->prefix = $prefix;
        return $this;
    }

    /**
     * Get the log prefix.
     *
     * @since 1.0.0
     *
     * @return string Log prefix.
     */
    public function get_prefix(): string {
        return $this->prefix;
    }

    /**
     * Add a custom log handler.
     *
     * Handlers receive: (string $level, string $message, array $context, string $formatted)
     *
     * @since 1.0.0
     *
     * @param callable $handler The handler callback.
     * @return self For method chaining.
     */
    public function add_handler( callable $handler ): self {
        $this->handlers[] = $handler;
        return $this;
    }

    /**
     * Clear all custom handlers.
     *
     * @since 1.0.0
     *
     * @return self For method chaining.
     */
    public function clear_handlers(): self {
        $this->handlers = [];
        return $this;
    }

    // =========================================================================
    // Sensitive Data Management
    // =========================================================================

    /**
     * Get the list of sensitive field patterns.
     *
     * @since 1.0.0
     *
     * @return array<string> List of sensitive field patterns.
     */
    public static function get_sensitive_fields(): array {
        return self::$sensitive_fields;
    }

    /**
     * Add a custom sensitive field pattern.
     *
     * @since 1.0.0
     *
     * @param string $field Field pattern to add.
     */
    public static function add_sensitive_field( string $field ): void {
        $field = strtolower( trim( $field ) );
        if ( ! empty( $field ) && ! in_array( $field, self::$sensitive_fields, true ) ) {
            self::$sensitive_fields[] = $field;
        }
    }

    /**
     * Add multiple sensitive field patterns.
     *
     * @since 1.0.0
     *
     * @param array<string> $fields Array of field patterns to add.
     */
    public static function add_sensitive_fields( array $fields ): void {
        foreach ( $fields as $field ) {
            self::add_sensitive_field( $field );
        }
    }

    /**
     * Get the list of sensitive URL parameter patterns.
     *
     * @since 1.0.0
     *
     * @return array<string> List of sensitive URL parameter patterns.
     */
    public static function get_sensitive_url_params(): array {
        return self::$sensitive_url_params;
    }

    /**
     * Add a custom sensitive URL parameter pattern.
     *
     * @since 1.0.0
     *
     * @param string $param Parameter pattern to add.
     */
    public static function add_sensitive_url_param( string $param ): void {
        $param = strtolower( trim( $param ) );
        if ( ! empty( $param ) && ! in_array( $param, self::$sensitive_url_params, true ) ) {
            self::$sensitive_url_params[] = $param;
        }
    }

    // =========================================================================
    // Redaction Methods
    // =========================================================================

    /**
     * Redact sensitive data from an array recursively.
     *
     * @since 1.0.0
     *
     * @param mixed $data Data to redact.
     * @return mixed Redacted data.
     */
    public function redact_array( $data ) {
        if ( ! is_array( $data ) ) {
            if ( is_string( $data ) ) {
                return $this->redact_string( $data );
            }
            return $data;
        }

        $redacted = [];

        foreach ( $data as $key => $value ) {
            $lower_key = strtolower( (string) $key );

            // Check if key matches any sensitive field pattern
            if ( $this->is_sensitive_key( $lower_key ) ) {
                $redacted[ $key ] = '[REDACTED]';
            } elseif ( is_array( $value ) ) {
                $redacted[ $key ] = $this->redact_array( $value );
            } elseif ( is_string( $value ) ) {
                $redacted[ $key ] = $this->redact_string( $value );
            } else {
                $redacted[ $key ] = $value;
            }
        }

        return $redacted;
    }

    /**
     * Redact sensitive patterns from a string.
     *
     * @since 1.0.0
     *
     * @param string $string String to redact.
     * @return string Redacted string.
     */
    public function redact_string( string $string ): string {
        // Redact URLs with sensitive parameters
        $string = $this->redact_url( $string );

        // Redact email-like patterns (replace local part)
        $string = $this->redact_emails( $string );

        // Redact authorization headers embedded in strings
        $string = $this->redact_auth_tokens( $string );

        // Redact potential API keys (long alphanumeric strings)
        $string = $this->redact_api_keys( $string );

        // Redact credit card-like patterns
        $string = $this->redact_credit_cards( $string );

        return $string;
    }

    /**
     * Redact sensitive parameters from a URL.
     *
     * @since 1.0.0
     *
     * @param string $url URL to redact.
     * @return string Redacted URL.
     */
    public function redact_url( string $url ): string {
        // Redact token values in URL path/query
        $redacted = preg_replace(
            '/(Token|SiteToken|Bearer)\s+[A-Za-z0-9_\-\.]+/i',
            '$1 [REDACTED]',
            $url
        );

        // Redact query parameters with sensitive names
        foreach ( self::$sensitive_url_params as $param ) {
            $redacted = preg_replace(
                '/([?&])' . preg_quote( $param, '/' ) . '=[^&]*/i',
                '$1' . $param . '=[REDACTED]',
                $redacted
            );
        }

        return $redacted;
    }

    /**
     * Redact headers array.
     *
     * @since 1.0.0
     *
     * @param array<string, string> $headers Headers to redact.
     * @return array<string, string> Redacted headers.
     */
    public function redact_headers( array $headers ): array {
        $redacted = [];

        foreach ( $headers as $name => $value ) {
            $lower_name = strtolower( $name );

            if ( 'authorization' === $lower_name ) {
                // Keep auth type but redact the token value
                $redacted[ $name ] = preg_replace(
                    '/(Token|SiteToken|Bearer|Basic)\s+\S+/i',
                    '$1 [REDACTED]',
                    $value
                );
            } elseif ( $this->is_sensitive_key( $lower_name ) ) {
                $redacted[ $name ] = '[REDACTED]';
            } else {
                $redacted[ $name ] = $value;
            }
        }

        return $redacted;
    }

    /**
     * Redact JSON body string.
     *
     * @since 1.0.0
     *
     * @param string $body JSON body string.
     * @return string Redacted JSON string.
     */
    public function redact_json_body( string $body ): string {
        if ( empty( $body ) ) {
            return $body;
        }

        $data = json_decode( $body, true );

        if ( json_last_error() !== JSON_ERROR_NONE ) {
            // Not valid JSON, truncate for safety
            $max_length = 200;
            if ( strlen( $body ) > $max_length ) {
                return substr( $body, 0, $max_length ) . '...';
            }
            return $body;
        }

        $redacted = $this->redact_array( $data );

        return wp_json_encode( $redacted );
    }

    // =========================================================================
    // Private Helper Methods
    // =========================================================================

    /**
     * Check if a key matches any sensitive field pattern.
     *
     * @since 1.0.0
     *
     * @param string $key Key to check.
     * @return bool True if sensitive.
     */
    private function is_sensitive_key( string $key ): bool {
        foreach ( self::$sensitive_fields as $pattern ) {
            if ( strpos( $key, $pattern ) !== false ) {
                return true;
            }
        }
        return false;
    }

    /**
     * Redact email addresses in a string.
     *
     * Preserves domain but redacts local part.
     *
     * @since 1.0.0
     *
     * @param string $string String containing emails.
     * @return string String with redacted emails.
     */
    private function redact_emails( string $string ): string {
        return preg_replace(
            '/([a-zA-Z0-9._%+-]+)@([a-zA-Z0-9.-]+\.[a-zA-Z]{2,})/i',
            '[EMAIL]@$2',
            $string
        );
    }

    /**
     * Redact authorization tokens in a string.
     *
     * @since 1.0.0
     *
     * @param string $string String containing tokens.
     * @return string String with redacted tokens.
     */
    private function redact_auth_tokens( string $string ): string {
        // Bearer tokens
        $string = preg_replace(
            '/Bearer\s+[A-Za-z0-9_\-\.]+/i',
            'Bearer [REDACTED]',
            $string
        );

        // Token/SiteToken auth
        $string = preg_replace(
            '/(Token|SiteToken)\s+[A-Za-z0-9_\-\.]+/i',
            '$1 [REDACTED]',
            $string
        );

        // Basic auth (base64)
        $string = preg_replace(
            '/Basic\s+[A-Za-z0-9+\/=]+/i',
            'Basic [REDACTED]',
            $string
        );

        return $string;
    }

    /**
     * Redact potential API keys in a string.
     *
     * Looks for long alphanumeric strings that might be API keys.
     *
     * @since 1.0.0
     *
     * @param string $string String containing potential API keys.
     * @return string String with redacted API keys.
     */
    private function redact_api_keys( string $string ): string {
        // Look for patterns like key=XXXXXXX or api_key: XXXXXXX
        return preg_replace(
            '/(["\']?(?:api[_-]?key|api[_-]?secret|secret[_-]?key)["\']?\s*[:=]\s*["\']?)([A-Za-z0-9_\-\.]{20,})(["\']?)/i',
            '$1[REDACTED]$3',
            $string
        );
    }

    /**
     * Redact credit card-like patterns.
     *
     * @since 1.0.0
     *
     * @param string $string String containing potential card numbers.
     * @return string String with redacted card numbers.
     */
    private function redact_credit_cards( string $string ): string {
        // Match common credit card patterns (groups of 4 digits)
        return preg_replace(
            '/\b(\d{4}[\s\-]?\d{4}[\s\-]?\d{4}[\s\-]?\d{4})\b/',
            '[CARD-REDACTED]',
            $string
        );
    }

    /**
     * Format a log message with level and context.
     *
     * @since 1.0.0
     *
     * @param string               $level   Log level.
     * @param string               $message Log message.
     * @param array<string, mixed> $context Context data.
     * @return string Formatted log message.
     */
    private function format_message( string $level, string $message, array $context ): string {
        $formatted = sprintf(
            '%s [%s] %s',
            $this->prefix,
            strtoupper( $level ),
            $message
        );

        // Add context if not empty (excluding internal keys)
        $display_context = array_filter(
            $context,
            function ( $key ) {
                return strpos( $key, '_internal_' ) !== 0;
            },
            ARRAY_FILTER_USE_KEY
        );

        if ( ! empty( $display_context ) ) {
            $formatted .= ' | Context: ' . wp_json_encode( $display_context, JSON_UNESCAPED_SLASHES );
        }

        return $formatted;
    }

    /**
     * Format an exception trace for logging.
     *
     * @since 1.0.0
     *
     * @param array $trace Exception trace array.
     * @return string Formatted trace.
     */
    private function format_trace( array $trace ): string {
        $formatted = [];
        $limit = 10; // Limit trace depth

        foreach ( array_slice( $trace, 0, $limit ) as $index => $frame ) {
            $file = isset( $frame['file'] ) ? basename( $frame['file'] ) : 'unknown';
            $line = $frame['line'] ?? 0;
            $class = $frame['class'] ?? '';
            $type = $frame['type'] ?? '';
            $function = $frame['function'] ?? 'unknown';

            // Redact any arguments
            $args_count = isset( $frame['args'] ) ? count( $frame['args'] ) : 0;

            $formatted[] = sprintf(
                '#%d %s:%d %s%s%s(%d args)',
                $index,
                $file,
                $line,
                $class,
                $type,
                $function,
                $args_count
            );
        }

        if ( count( $trace ) > $limit ) {
            $formatted[] = sprintf( '... and %d more frames', count( $trace ) - $limit );
        }

        return implode( "\n", $formatted );
    }

    /**
     * Get the client IP address.
     *
     * @since 1.0.0
     *
     * @return string Client IP or 'unknown'.
     */
    private function get_client_ip(): string {
        $ip_keys = [
            'HTTP_CLIENT_IP',
            'HTTP_X_FORWARDED_FOR',
            'HTTP_X_FORWARDED',
            'HTTP_FORWARDED_FOR',
            'HTTP_FORWARDED',
            'REMOTE_ADDR',
        ];

        foreach ( $ip_keys as $key ) {
            if ( ! empty( $_SERVER[ $key ] ) ) {
                // Get the first IP if multiple (X-Forwarded-For can have comma-separated list)
                $ip = explode( ',', sanitize_text_field( wp_unslash( $_SERVER[ $key ] ) ) )[0];
                $ip = trim( $ip );

                if ( filter_var( $ip, FILTER_VALIDATE_IP ) ) {
                    return $ip;
                }
            }
        }

        return 'unknown';
    }

    // =========================================================================
    // Static Convenience Methods
    // =========================================================================

    /**
     * Static method to log a debug message.
     *
     * @since 1.0.0
     *
     * @param string               $message Log message.
     * @param array<string, mixed> $context Optional context.
     */
    public static function log_debug( string $message, array $context = [] ): void {
        self::instance()->debug( $message, $context );
    }

    /**
     * Static method to log an info message.
     *
     * @since 1.0.0
     *
     * @param string               $message Log message.
     * @param array<string, mixed> $context Optional context.
     */
    public static function log_info( string $message, array $context = [] ): void {
        self::instance()->info( $message, $context );
    }

    /**
     * Static method to log a warning message.
     *
     * @since 1.0.0
     *
     * @param string               $message Log message.
     * @param array<string, mixed> $context Optional context.
     */
    public static function log_warning( string $message, array $context = [] ): void {
        self::instance()->warning( $message, $context );
    }

    /**
     * Static method to log an error message.
     *
     * @since 1.0.0
     *
     * @param string               $message Log message.
     * @param array<string, mixed> $context Optional context.
     */
    public static function log_error( string $message, array $context = [] ): void {
        self::instance()->error( $message, $context );
    }

    /**
     * Static method to log a critical message.
     *
     * @since 1.0.0
     *
     * @param string               $message Log message.
     * @param array<string, mixed> $context Optional context.
     */
    public static function log_critical( string $message, array $context = [] ): void {
        self::instance()->critical( $message, $context );
    }

    /**
     * Static method to log an exception.
     *
     * @since 1.0.0
     *
     * @param \Throwable           $exception The exception.
     * @param string               $message   Optional message.
     * @param array<string, mixed> $context   Optional context.
     */
    public static function log_exception( \Throwable $exception, string $message = '', array $context = [] ): void {
        self::instance()->exception( $exception, $message, $context );
    }
}
