<?php
/**
 * Connection Test Service for Floynk Plugin.
 *
 * Provides comprehensive connection testing functionality to validate
 * API credentials and connectivity with detailed status indicators
 * and error messages for troubleshooting.
 *
 * @package Floynk\Services
 * @since   1.0.0
 */

namespace Floynk\Services;

use Floynk\Core\Api\ApiClient;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * ConnectionTestService Class
 *
 * Validates API credentials and connectivity with the Floynk backend.
 * Provides detailed diagnostics for troubleshooting connection issues.
 *
 * Features:
 * - Multi-step connection validation
 * - Detailed status indicators (success, warning, error)
 * - Comprehensive error messages with troubleshooting hints
 * - Credential validation
 * - Network connectivity checks
 * - SSL certificate validation
 *
 * @since 1.0.0
 */
class ConnectionTestService {

    /**
     * Connection status constants.
     */
    const STATUS_SUCCESS   = 'success';
    const STATUS_WARNING   = 'warning';
    const STATUS_ERROR     = 'error';
    const STATUS_UNKNOWN   = 'unknown';

    /**
     * Error code constants.
     */
    const ERROR_NO_CREDENTIALS      = 'no_credentials';
    const ERROR_INVALID_CREDENTIALS = 'invalid_credentials';
    const ERROR_NETWORK_ERROR       = 'network_error';
    const ERROR_SSL_ERROR           = 'ssl_error';
    const ERROR_TIMEOUT             = 'timeout';
    const ERROR_SERVER_ERROR        = 'server_error';
    const ERROR_API_ERROR           = 'api_error';
    const ERROR_RATE_LIMITED        = 'rate_limited';
    const ERROR_MAINTENANCE         = 'maintenance';

    /**
     * The API client instance.
     *
     * @var ApiClient
     */
    private $api_client;

    /**
     * Constructor.
     *
     * @param ApiClient|null $api_client Optional API client instance.
     */
    public function __construct( ?ApiClient $api_client = null ) {
        $this->api_client = $api_client ?? new ApiClient();
    }

    /**
     * Perform a comprehensive connection test.
     *
     * Validates all aspects of the connection including:
     * - Credential availability
     * - Network connectivity
     * - SSL certificate validation
     * - API authentication
     * - Account status
     *
     * @since 1.0.0
     *
     * @return array Connection test result with the following structure:
     *               [
     *                   'status'           => string, // 'success', 'warning', 'error', 'unknown'
     *                   'connected'        => bool,   // Whether connection is established
     *                   'message'          => string, // Human-readable status message
     *                   'error_code'       => string|null, // Error code if failed
     *                   'details'          => array,  // Detailed test results
     *                   'troubleshooting'  => array,  // Troubleshooting suggestions
     *                   'account_info'     => array|null, // Account details if connected
     *                   'timestamp'        => int,    // Unix timestamp of test
     *               ]
     */
    public function test_connection(): array {
        $result = [
            'status'          => self::STATUS_UNKNOWN,
            'connected'       => false,
            'message'         => '',
            'error_code'      => null,
            'details'         => [],
            'troubleshooting' => [],
            'account_info'    => null,
            'timestamp'       => time(),
        ];

        // Step 1: Check for credentials
        $credentials_check = $this->check_credentials();
        $result['details']['credentials'] = $credentials_check;

        if ( ! $credentials_check['valid'] ) {
            $result['status']          = self::STATUS_ERROR;
            $result['message']         = $credentials_check['message'];
            $result['error_code']      = self::ERROR_NO_CREDENTIALS;
            $result['troubleshooting'] = $this->get_troubleshooting_hints( self::ERROR_NO_CREDENTIALS );
            $this->store_connection_status( $result );
            return $result;
        }

        // Step 2: Test network connectivity
        $network_check = $this->check_network_connectivity();
        $result['details']['network'] = $network_check;

        if ( ! $network_check['reachable'] ) {
            $result['status']          = self::STATUS_ERROR;
            $result['message']         = $network_check['message'];
            $result['error_code']      = $network_check['error_code'];
            $result['troubleshooting'] = $this->get_troubleshooting_hints( $network_check['error_code'] );
            $this->store_connection_status( $result );
            return $result;
        }

        // Step 3: Test API authentication
        $auth_check = $this->check_api_authentication();
        $result['details']['authentication'] = $auth_check;

        if ( ! $auth_check['authenticated'] ) {
            $result['status']          = self::STATUS_ERROR;
            $result['message']         = $auth_check['message'];
            $result['error_code']      = $auth_check['error_code'];
            $result['troubleshooting'] = $this->get_troubleshooting_hints( $auth_check['error_code'] );
            $this->store_connection_status( $result );
            return $result;
        }

        // Step 4: Get account information
        $account_info = $auth_check['account_info'] ?? null;
        $result['account_info'] = $account_info;

        // Cache plan level for deactivation branching and delete-account UX.
        if ( is_array( $account_info ) && isset( $account_info['plan_level'] ) ) {
            AccountDeletionService::persist_plan_level( (int) $account_info['plan_level'] );
        }

        // Step 5: Check for service notices.
        $warnings = $this->check_for_warnings( $account_info );
        $result['details']['warnings'] = $warnings;

        if ( ! empty( $warnings ) ) {
            $result['status']  = self::STATUS_WARNING;
            $result['message'] = $this->get_success_message_with_warnings( $account_info, $warnings );
        } else {
            $result['status']  = self::STATUS_SUCCESS;
            $result['message'] = $this->get_success_message( $account_info );
        }

        $result['connected'] = true;
        $this->store_connection_status( $result );

        return $result;
    }

    /**
     * Perform a quick connection test (less comprehensive).
     *
     * Only validates basic connectivity and authentication.
     * Suitable for frequent status checks.
     *
     * @since 1.0.0
     *
     * @return array Quick test result.
     */
    public function quick_test(): array {
        $result = [
            'status'    => self::STATUS_UNKNOWN,
            'connected' => false,
            'message'   => '',
            'timestamp' => time(),
        ];

        // Check for API key
        $settings = get_option( 'floynk_settings', [] );
        $api_key = isset( $settings['floynk_api_key'] ) ? $settings['floynk_api_key'] : '';
        if ( empty( $api_key ) ) {
            $result['status']  = self::STATUS_ERROR;
            $result['message'] = __( 'Not connected - no credentials configured.', 'floynk-for-woocommerce' );
            return $result;
        }

        // Make a quick API call
        $api_result = $this->api_client->test_connection();

        if ( $api_result['success'] ) {
            $result['status']    = self::STATUS_SUCCESS;
            $result['connected'] = true;
            $result['message']   = __( 'Connected to Floynk.', 'floynk-for-woocommerce' );
        } else {
            $result['status']  = self::STATUS_ERROR;
            $result['message'] = $api_result['error_message'] ?? __( 'Connection failed.', 'floynk-for-woocommerce' );
        }

        return $result;
    }

    /**
     * Check if credentials are configured.
     *
     * @since 1.0.0
     *
     * @return array Credentials check result.
     */
    private function check_credentials(): array {
        $result = [
            'valid'       => false,
            'has_api_key' => false,
            'message'     => '',
        ];

        // Check for API key
        $settings = get_option( 'floynk_settings', [] );
        $api_key = isset( $settings['floynk_api_key'] ) ? $settings['floynk_api_key'] : '';
        $result['has_api_key'] = ! empty( $api_key );

        if ( $result['has_api_key'] ) {
            $result['valid']   = true;
            $result['message'] = __( 'API key configured.', 'floynk-for-woocommerce' );
        } else {
            $result['valid']   = false;
            $result['message'] = __( 'No API key configured. Please enter your Floynk API key.', 'floynk-for-woocommerce' );
        }

        return $result;
    }

    /**
     * Check network connectivity to the Floynk API.
     *
     * @since 1.0.0
     *
     * @return array Network connectivity check result.
     */
    private function check_network_connectivity(): array {
        $result = [
            'reachable'      => false,
            'ssl_valid'      => null,
            'response_time'  => null,
            'error_code'     => null,
            'message'        => '',
        ];

        $api_url = $this->api_client->get_api_base_url();
        $start_time = microtime( true );

        // Make a simple HEAD request to check connectivity
        $response = wp_remote_head( $api_url, [
            'timeout'   => 10,
            'sslverify' => $this->api_client->get_ssl_verify(),
        ] );

        $result['response_time'] = round( ( microtime( true ) - $start_time ) * 1000 ); // ms

        if ( is_wp_error( $response ) ) {
            $error_code = $response->get_error_code();
            $error_message = $response->get_error_message();

            // Categorize the error
            if ( strpos( $error_message, 'SSL' ) !== false || strpos( $error_message, 'certificate' ) !== false ) {
                $result['error_code'] = self::ERROR_SSL_ERROR;
                $result['ssl_valid']  = false;
                $result['message']    = sprintf(
                    // translators: %s is the SSL error message.
                    __( 'SSL certificate error: %s', 'floynk-for-woocommerce' ),
                    $error_message
                );
            } elseif ( strpos( $error_code, 'timeout' ) !== false || strpos( $error_code, 'timed_out' ) !== false ) {
                $result['error_code'] = self::ERROR_TIMEOUT;
                $result['message']    = __( 'Connection timed out. The Floynk API server may be slow or unreachable.', 'floynk-for-woocommerce' );
            } elseif ( strpos( $error_code, 'http_request_failed' ) !== false ) {
                $result['error_code'] = self::ERROR_NETWORK_ERROR;
                $result['message']    = sprintf(
                    // translators: %s is the network error message.
                    __( 'Network error: %s', 'floynk-for-woocommerce' ),
                    $error_message
                );
            } else {
                $result['error_code'] = self::ERROR_NETWORK_ERROR;
                $result['message']    = sprintf(
                    // translators: %s is the connection error message.
                    __( 'Connection failed: %s', 'floynk-for-woocommerce' ),
                    $error_message
                );
            }

            return $result;
        }

        $status_code = wp_remote_retrieve_response_code( $response );

        // Check for maintenance mode
        if ( $status_code === 503 ) {
            $result['error_code'] = self::ERROR_MAINTENANCE;
            $result['message']    = __( 'The Floynk API is currently under maintenance. Please try again later.', 'floynk-for-woocommerce' );
            return $result;
        }

        // Any successful response indicates the server is reachable
        if ( $status_code >= 200 && $status_code < 500 ) {
            $result['reachable'] = true;
            $result['ssl_valid'] = true;
            $result['message']   = sprintf(
                // translators: %d is the API response time in milliseconds.
                __( 'API server reachable (response time: %dms).', 'floynk-for-woocommerce' ),
                $result['response_time']
            );
        } elseif ( $status_code >= 500 ) {
            $result['error_code'] = self::ERROR_SERVER_ERROR;
            $result['message']    = sprintf(
                // translators: %d is the HTTP status code.
                __( 'Server error (HTTP %d). The Floynk API may be experiencing issues.', 'floynk-for-woocommerce' ),
                $status_code
            );
        }

        return $result;
    }

    /**
     * Check API authentication with current credentials.
     *
     * @since 1.0.0
     *
     * @return array Authentication check result.
     */
    private function check_api_authentication(): array {
        $result = [
            'authenticated' => false,
            'error_code'    => null,
            'message'       => '',
            'account_info'  => null,
        ];

        $api_result = $this->api_client->test_connection();

        if ( $api_result['success'] ) {
            $result['authenticated'] = true;
            $result['message']       = __( 'Authentication successful.', 'floynk-for-woocommerce' );
            $result['account_info']  = $api_result['data'] ?? [];
            return $result;
        }

        // Handle specific error cases
        $status_code = $api_result['status_code'];
        $error_message = $api_result['error_message'] ?? __( 'Unknown error', 'floynk-for-woocommerce' );

        if ( $status_code === 401 || $status_code === 403 ) {
            $result['error_code'] = self::ERROR_INVALID_CREDENTIALS;
            $result['message']    = __( 'Invalid or expired API credentials. Please check your API key or reconnect your account.', 'floynk-for-woocommerce' );
        } elseif ( $status_code === 429 ) {
            $result['error_code'] = self::ERROR_RATE_LIMITED;
            $result['message']    = __( 'Rate limit exceeded. Please wait a moment before testing again.', 'floynk-for-woocommerce' );
        } elseif ( $status_code >= 500 ) {
            $result['error_code'] = self::ERROR_SERVER_ERROR;
            $result['message']    = sprintf(
                // translators: %1$d is the HTTP status code, %2$s is the error message.
                __( 'Server error (HTTP %1$d): %2$s', 'floynk-for-woocommerce' ),
                $status_code,
                $error_message
            );
        } elseif ( $status_code === null ) {
            // WP_Error case (network issue)
            $result['error_code'] = self::ERROR_NETWORK_ERROR;
            $result['message']    = $error_message;
        } else {
            $result['error_code'] = self::ERROR_API_ERROR;
            $result['message']    = sprintf(
                // translators: %1$d is the HTTP status code, %2$s is the error message.
                __( 'API error (HTTP %1$d): %2$s', 'floynk-for-woocommerce' ),
                $status_code,
                $error_message
            );
        }

        return $result;
    }

    /**
     * Check for warnings based on account information.
     *
     * @since 1.0.0
     *
     * @param array|null $account_info Account information from API.
     * @return array Array of warning messages.
     */
    private function check_for_warnings( ?array $account_info ): array {
        $warnings = [];

        unset( $account_info );

        return $warnings;
    }

    /**
     * Get troubleshooting hints for a specific error code.
     *
     * @since 1.0.0
     *
     * @param string $error_code Error code.
     * @return array Array of troubleshooting hints.
     */
    private function get_troubleshooting_hints( string $error_code ): array {
        $hints = [];

        switch ( $error_code ) {
            case self::ERROR_NO_CREDENTIALS:
                $hints = [
                    __( 'Enter your Floynk API key in the settings page.', 'floynk-for-woocommerce' ),
                    __( 'Sign up at https://www.floynk.com/wordpress-plugin?utm_source=wordpress-plugin&utm_medium=referral&utm_campaign=connection-signup to create a free account and copy your API key from the dashboard.', 'floynk-for-woocommerce' ),
                ];
                break;

            case self::ERROR_INVALID_CREDENTIALS:
                $hints = [
                    __( 'Verify that your API key is correct and has not been revoked.', 'floynk-for-woocommerce' ),
                    __( 'Try re-entering your API key and saving the settings.', 'floynk-for-woocommerce' ),
                    __( 'Log in to your Floynk account to generate a new API key if needed.', 'floynk-for-woocommerce' ),
                    __( 'If using a free account, try creating a new one.', 'floynk-for-woocommerce' ),
                ];
                break;

            case self::ERROR_NETWORK_ERROR:
                $hints = [
                    __( 'Check your server\'s internet connection.', 'floynk-for-woocommerce' ),
                    __( 'Verify that your server can make outbound HTTPS requests.', 'floynk-for-woocommerce' ),
                    __( 'Check if a firewall is blocking connections to app.floynk.com.', 'floynk-for-woocommerce' ),
                    __( 'Contact your hosting provider if the issue persists.', 'floynk-for-woocommerce' ),
                ];
                break;

            case self::ERROR_SSL_ERROR:
                $hints = [
                    __( 'Ensure your server\'s SSL certificates are up to date.', 'floynk-for-woocommerce' ),
                    __( 'Update the CA certificate bundle on your server.', 'floynk-for-woocommerce' ),
                    __( 'Contact your hosting provider about SSL configuration.', 'floynk-for-woocommerce' ),
                    __( 'If in development, you may need to disable SSL verification (not recommended for production).', 'floynk-for-woocommerce' ),
                ];
                break;

            case self::ERROR_TIMEOUT:
                $hints = [
                    __( 'The Floynk API server may be temporarily slow.', 'floynk-for-woocommerce' ),
                    __( 'Try again in a few minutes.', 'floynk-for-woocommerce' ),
                    __( 'Check if your server has network latency issues.', 'floynk-for-woocommerce' ),
                    __( 'Consider increasing the API timeout in wp-config.php (FLOYNK_API_TIMEOUT).', 'floynk-for-woocommerce' ),
                ];
                break;

            case self::ERROR_SERVER_ERROR:
                $hints = [
                    __( 'The Floynk API is experiencing issues.', 'floynk-for-woocommerce' ),
                    __( 'Try again in a few minutes.', 'floynk-for-woocommerce' ),
                    __( 'Check status.floynk.com for any ongoing incidents.', 'floynk-for-woocommerce' ),
                    __( 'Contact Floynk support if the issue persists.', 'floynk-for-woocommerce' ),
                ];
                break;

            case self::ERROR_RATE_LIMITED:
                $hints = [
                    __( 'Wait a few minutes before testing again.', 'floynk-for-woocommerce' ),
                    __( 'Reduce the frequency of API requests.', 'floynk-for-woocommerce' ),
                    __( 'Contact Floynk support if the connection remains unavailable.', 'floynk-for-woocommerce' ),
                ];
                break;

            case self::ERROR_MAINTENANCE:
                $hints = [
                    __( 'The Floynk API is currently under scheduled maintenance.', 'floynk-for-woocommerce' ),
                    __( 'Please try again in a few minutes.', 'floynk-for-woocommerce' ),
                    __( 'Check status.floynk.com for maintenance updates.', 'floynk-for-woocommerce' ),
                ];
                break;

            default:
                $hints = [
                    __( 'Try again in a few minutes.', 'floynk-for-woocommerce' ),
                    __( 'Check your plugin settings.', 'floynk-for-woocommerce' ),
                    __( 'Contact Floynk support if the issue persists.', 'floynk-for-woocommerce' ),
                ];
        }

        return $hints;
    }

    /**
     * Get success message for connection status.
     *
     * @since 1.0.0
     *
     * @param array|null $account_info Account information.
     * @return string Success message.
     */
    private function get_success_message( ?array $account_info ): string {
        if ( empty( $account_info ) ) {
            return __( 'Connected to Floynk successfully!', 'floynk-for-woocommerce' );
        }

        $account_name = isset( $account_info['account_name'] ) ? $account_info['account_name'] : '';

        if ( $account_name ) {
            return sprintf(
                // translators: %s is the account name.
                __( 'Connected to %s.', 'floynk-for-woocommerce' ),
                $account_name
            );
        }

        return __( 'Connected to Floynk.', 'floynk-for-woocommerce' );
    }

    /**
     * Get success message with warnings.
     *
     * @since 1.0.0
     *
     * @param array|null $account_info Account information.
     * @param array      $warnings     Warning messages.
     * @return string Success message with warning count.
     */
    private function get_success_message_with_warnings( ?array $account_info, array $warnings ): string {
        $base_message = $this->get_success_message( $account_info );
        $warning_count = count( $warnings );

        return sprintf(
            /* translators: 1: Base success message, 2: Number of warnings */
            __( '%1$s (%2$d warning(s))', 'floynk-for-woocommerce' ),
            $base_message,
            $warning_count
        );
    }

    /**
     * Store connection status in the database.
     *
     * @since 1.0.0
     *
     * @param array $result Connection test result.
     */
    private function store_connection_status( array $result ): void {
        $status_data = [
            'status'      => $result['status'],
            'connected'   => $result['connected'],
            'message'     => $result['message'],
            'error_code'  => $result['error_code'],
            'timestamp'   => $result['timestamp'],
        ];

        update_option( 'floynk_connection_status', $status_data );
    }

    /**
     * Get the last connection test result from the database.
     *
     * @since 1.0.0
     *
     * @return array|null Last connection status or null if never tested.
     */
    public function get_last_status(): ?array {
        $status = get_option( 'floynk_connection_status', null );
        return is_array( $status ) ? $status : null;
    }

    /**
     * Check if the connection is currently active (based on last test).
     *
     * @since 1.0.0
     *
     * @return bool True if connected, false otherwise.
     */
    public function is_connected(): bool {
        $status = $this->get_last_status();
        return $status && isset( $status['connected'] ) && $status['connected'] === true;
    }

    /**
     * Get human-readable status indicator class.
     *
     * @since 1.0.0
     *
     * @param string $status Status code.
     * @return string CSS class name for the status indicator.
     */
    public static function get_status_class( string $status ): string {
        $classes = [
            self::STATUS_SUCCESS => 'floynk-status-success',
            self::STATUS_WARNING => 'floynk-status-warning',
            self::STATUS_ERROR   => 'floynk-status-error',
            self::STATUS_UNKNOWN => 'floynk-status-unknown',
        ];

        return $classes[ $status ] ?? $classes[ self::STATUS_UNKNOWN ];
    }

    /**
     * Get dashicon class for status.
     *
     * @since 1.0.0
     *
     * @param string $status Status code.
     * @return string Dashicon class.
     */
    public static function get_status_icon( string $status ): string {
        $icons = [
            self::STATUS_SUCCESS => 'dashicons-yes-alt',
            self::STATUS_WARNING => 'dashicons-warning',
            self::STATUS_ERROR   => 'dashicons-dismiss',
            self::STATUS_UNKNOWN => 'dashicons-marker',
        ];

        return $icons[ $status ] ?? $icons[ self::STATUS_UNKNOWN ];
    }
}
