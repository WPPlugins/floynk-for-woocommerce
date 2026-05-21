<?php
/**
 * Handles authentication with Floynk API.
 *
 * This class provides authentication functionality for the Floynk plugin,
 * integrating with TokenManager for secure token storage and handling.
 * It validates tokens, manages authentication state, and provides
 * user-friendly error notices with comprehensive logging.
 *
 * @package    Floynk
 * @subpackage Floynk/Core/Auth
 * @since      1.0.0
 */
namespace Floynk\Core\Auth;

use Floynk\Core\Api\ApiClient;
use Floynk\Core\Auth\TokenManager;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Class Authentication
 *
 * Handles token-based authentication with the Floynk API, including
 * validation, error handling, and admin notices.
 *
 * @since 1.0.0
 */
class Authentication {

    /**
     * Error code for invalid or expired token.
     *
     * @since 1.0.0
     * @var string
     */
    public const ERROR_TOKEN_INVALID = 'token_invalid';

    /**
     * Error code for missing token.
     *
     * @since 1.0.0
     * @var string
     */
    public const ERROR_TOKEN_MISSING = 'token_missing';

    /**
     * Error code for token format validation failure.
     *
     * @since 1.0.0
     * @var string
     */
    public const ERROR_TOKEN_FORMAT = 'token_format_invalid';

    /**
     * Error code for insufficient permissions.
     *
     * @since 1.0.0
     * @var string
     */
    public const ERROR_PERMISSION_DENIED = 'permission_denied';

    /**
     * Error code for network/connection errors.
     *
     * @since 1.0.0
     * @var string
     */
    public const ERROR_NETWORK = 'network_error';

    /**
     * Error code for token expiration.
     *
     * @since 1.0.0
     * @var string
     */
    public const ERROR_TOKEN_EXPIRED = 'token_expired';

    /**
     * The TokenManager instance for secure token handling.
     *
     * @since 1.0.0
     * @var TokenManager
     */
    private TokenManager $token_manager;

    /**
     * The API client instance.
     *
     * @since 1.0.0
     * @var ApiClient|null
     */
    private ?ApiClient $api_client = null;

    /**
     * Cached authentication state.
     *
     * @since 1.0.0
     * @var array|null
     */
    private ?array $auth_state = null;

    /**
     * Option key for storing last authentication error.
     *
     * @since 1.0.0
     * @var string
     */
    private const LAST_ERROR_OPTION = 'floynk_last_auth_error';

    /**
     * Transient key prefix for rate limiting notices.
     *
     * @since 1.0.0
     * @var string
     */
    private const NOTICE_RATE_LIMIT_PREFIX = 'floynk_notice_shown_';

    /**
     * Initialize the class.
     *
     * @since 1.0.0
     *
     * @param TokenManager|null $token_manager Optional TokenManager instance for dependency injection.
     * @param ApiClient|null    $api_client    Optional ApiClient instance for dependency injection.
     */
    public function __construct(?TokenManager $token_manager = null, ?ApiClient $api_client = null) {
        $this->token_manager = $token_manager ?? new TokenManager();
        $this->api_client = $api_client;

        // Register hooks for displaying authentication notices
        add_action('admin_notices', [$this, 'display_auth_notices']);
    }

    /**
     * Get the API client instance (lazy loading).
     *
     * @since 1.0.0
     *
     * @return ApiClient The API client instance.
     */
    private function get_api_client(): ApiClient {
        if ($this->api_client === null) {
            $this->api_client = new ApiClient();
        }
        return $this->api_client;
    }

    /**
     * Validate the current token.
     *
     * Performs comprehensive token validation including:
     * - Checking if a token exists
     * - Validating token format
     * - Checking local expiration
     * - Validating against the API (if not recently validated)
     *
     * @since 1.0.0
     *
     * @param bool $force_api_check Whether to force an API validation check.
     *
     * @return array{valid: bool, error_code: string|null, error_message: string|null}
     */
    public function validate_token(bool $force_api_check = false): array {
        // Check if we have a token at all
        if (!$this->token_manager->has_token()) {
            $this->log_debug('Token validation failed: no token stored');
            return $this->create_validation_result(
                false,
                self::ERROR_TOKEN_MISSING,
                __('No authentication token found. Please configure your Floynk API key.', 'floynk-for-woocommerce')
            );
        }

        // Get the token
        $token = $this->token_manager->get_token();
        if ($token === null) {
            $this->log_error('Token validation failed: token decryption failed');
            return $this->create_validation_result(
                false,
                self::ERROR_TOKEN_INVALID,
                __('Failed to decrypt authentication token. Please re-enter your API key.', 'floynk-for-woocommerce')
            );
        }

        // Validate token format
        if (!$this->token_manager->validate_token_format($token)) {
            $this->log_warning('Token validation failed: invalid token format');
            return $this->create_validation_result(
                false,
                self::ERROR_TOKEN_FORMAT,
                __('Invalid token format. Please enter a valid Floynk API token.', 'floynk-for-woocommerce')
            );
        }

        // Check local expiration
        if ($this->token_manager->is_expired()) {
            $this->log_info('Token is locally expired, attempting refresh');

            // Try to refresh the token
            if ($this->token_manager->has_refresh_token()) {
                $refreshed = $this->token_manager->refresh_token();
                if (!$refreshed) {
                    $this->log_error('Token refresh failed');
                    $this->store_last_error(self::ERROR_TOKEN_EXPIRED, __('Your session has expired. Please re-authenticate.', 'floynk-for-woocommerce'));
                    return $this->create_validation_result(
                        false,
                        self::ERROR_TOKEN_EXPIRED,
                        __('Your session has expired. Please re-authenticate.', 'floynk-for-woocommerce')
                    );
                }
                $this->log_info('Token refreshed successfully');
            } else {
                $this->log_warning('Token expired and no refresh token available');
                $this->store_last_error(self::ERROR_TOKEN_EXPIRED, __('Your authentication has expired. Please update your API key.', 'floynk-for-woocommerce'));
                return $this->create_validation_result(
                    false,
                    self::ERROR_TOKEN_EXPIRED,
                    __('Your authentication has expired. Please update your API key.', 'floynk-for-woocommerce')
                );
            }
        }

        // Check if we should skip API validation (recent validation exists)
        if (!$force_api_check && $this->was_recently_validated()) {
            $this->log_debug('Skipping API validation - recently validated');
            return $this->create_validation_result(true);
        }

        // Validate against the API
        return $this->validate_token_with_api($token);
    }

    /**
     * Validate the token against the Floynk API.
     *
     * @since 1.0.0
     *
     * @param string $token The token to validate.
     *
     * @return array{valid: bool, error_code: string|null, error_message: string|null}
     */
    private function validate_token_with_api(string $token): array {
        $this->log_debug('Validating token against API');

        try {
            $api_client = $this->get_api_client();
            $response = $api_client->get('/auth/status/');

            if ($response['success']) {
                $this->log_info('Token validated successfully via API');
                $this->clear_last_error();
                return $this->create_validation_result(true, null, null, $response['data'] ?? []);
            }

            // Handle specific error codes
            return $this->handle_api_validation_error($response);

        } catch (\Exception $e) {
            $this->log_error('Exception during token validation: ' . $e->getMessage());
            return $this->create_validation_result(
                false,
                self::ERROR_NETWORK,
                __('Unable to verify authentication. Please check your internet connection.', 'floynk-for-woocommerce')
            );
        }
    }

    /**
     * Handle API validation error response.
     *
     * @since 1.0.0
     *
     * @param array $response The API response.
     *
     * @return array{valid: bool, error_code: string|null, error_message: string|null}
     */
    private function handle_api_validation_error(array $response): array {
        $status_code = $response['status_code'] ?? 0;
        $error_message = $response['error_message'] ?? __('Unknown authentication error occurred.', 'floynk-for-woocommerce');

        $this->log_warning("API validation failed with status: {$status_code}");

        switch ($status_code) {
            case 401:
                // Token is invalid or expired
                $user_message = __('Your Floynk API token is invalid or has expired. Please update your token in the settings.', 'floynk-for-woocommerce');
                $this->store_last_error(self::ERROR_TOKEN_INVALID, $user_message);
                $this->handle_invalid_token();
                return $this->create_validation_result(false, self::ERROR_TOKEN_INVALID, $user_message);

            case 403:
                // Token doesn't have required permissions
                $user_message = __('Your Floynk API token doesn\'t have the required permissions. Please check your account settings.', 'floynk-for-woocommerce');
                $this->store_last_error(self::ERROR_PERMISSION_DENIED, $user_message);
                return $this->create_validation_result(false, self::ERROR_PERMISSION_DENIED, $user_message);

            case 0:
            case null:
                // Network error
                $user_message = __('Unable to connect to Floynk. Please check your internet connection and try again.', 'floynk-for-woocommerce');
                return $this->create_validation_result(false, self::ERROR_NETWORK, $user_message);

            default:
                // Other API errors
                $user_message = sprintf(
                    /* translators: %s: error message from API */
                    __('Authentication error: %s', 'floynk-for-woocommerce'),
                    $error_message
                );
                $this->store_last_error($response['error_code'] ?? 'unknown', $user_message);
                return $this->create_validation_result(false, $response['error_code'] ?? 'api_error', $user_message);
        }
    }

    /**
     * Handle invalid token by clearing credentials and updating connection status.
     *
     * @since 1.0.0
     */
    private function handle_invalid_token(): void {
        $this->log_warning('Handling invalid token - clearing credentials');

        // Clear the invalid token
        $this->token_manager->delete_token();

        // Update connection status
        update_option('floynk_connection_status', [
            'status' => 'invalid',
            'message' => __('Token has been invalidated', 'floynk-for-woocommerce'),
            'timestamp' => time(),
        ]);

        // Schedule a dismissible admin notice
        $this->schedule_admin_notice(
            __('Your Floynk API token is no longer valid. Please update your token in the Floynk settings.', 'floynk-for-woocommerce'),
            'error',
            'token_invalid'
        );
    }

    /**
     * Get the authentication token.
     *
     * Retrieves a valid token for API requests. Will attempt to refresh
     * if the token is expired or expiring soon.
     *
     * @since 1.0.0
     *
     * @return string|null The authentication token, or null if unavailable.
     */
    public function get_token(): ?string {
        return $this->token_manager->get_valid_token(true);
    }

    /**
     * Set the authentication token.
     *
     * @since 1.0.0
     *
     * @param string      $token         The token to set.
     * @param int|null    $expires_in    Optional token lifetime in seconds.
     * @param string|null $refresh_token Optional refresh token.
     *
     * @return bool True if the token was stored successfully, false otherwise.
     */
    public function set_token(string $token, ?int $expires_in = null, ?string $refresh_token = null): bool {
        if (empty($token)) {
            $this->log_warning('Attempted to set empty token');
            return false;
        }

        // Sanitize the token
        $token = sanitize_text_field($token);

        // Store via TokenManager
        $result = $this->token_manager->store_token($token, $expires_in, $refresh_token);

        if ($result) {
            $this->log_info('Token stored successfully');
            $this->clear_last_error();
            $this->auth_state = null; // Clear cached state
        } else {
            $this->log_error('Failed to store token');
        }

        return $result;
    }

    /**
     * Clear the authentication token.
     *
     * @since 1.0.0
     *
     * @return bool True if the token was cleared successfully, false otherwise.
     */
    public function clear_token(): bool {
        $this->log_info('Clearing authentication token');
        $result = $this->token_manager->delete_token();
        $this->auth_state = null;
        $this->clear_last_error();
        return $result;
    }

    /**
     * Check if the user is currently authenticated.
     *
     * This is a quick check that doesn't validate against the API.
     * Use validate_token() for a full validation.
     *
     * @since 1.0.0
     *
     * @return bool True if a valid token exists, false otherwise.
     */
    public function is_authenticated(): bool {
        if (!$this->token_manager->has_token()) {
            return false;
        }

        // Check if token is expired locally
        if ($this->token_manager->is_expired()) {
            return false;
        }

        return true;
    }

    /**
     * Get authorization headers for API requests.
     *
     * @since 1.0.0
     *
     * @return array The authorization headers, or empty array if no token.
     */
    public function get_auth_headers(): array {
        $token = $this->get_token();

        if (empty($token)) {
            return [];
        }

        return [
            'Authorization' => 'SiteToken ' . $token,
            'Content-Type' => 'application/json',
        ];
    }

    /**
     * Get the last authentication error.
     *
     * @since 1.0.0
     *
     * @return array|null The last error with 'code' and 'message' keys, or null if none.
     */
    public function get_last_error(): ?array {
        $error = get_option(self::LAST_ERROR_OPTION);
        return is_array($error) ? $error : null;
    }

    /**
     * Store the last authentication error.
     *
     * @since 1.0.0
     *
     * @param string $code    The error code.
     * @param string $message The error message.
     */
    private function store_last_error(string $code, string $message): void {
        update_option(self::LAST_ERROR_OPTION, [
            'code' => $code,
            'message' => $message,
            'timestamp' => time(),
        ], false);
    }

    /**
     * Clear the last authentication error.
     *
     * @since 1.0.0
     */
    private function clear_last_error(): void {
        delete_option(self::LAST_ERROR_OPTION);
    }

    /**
     * Check if the token was recently validated.
     *
     * @since 1.0.0
     *
     * @param int $threshold_seconds The number of seconds to consider "recent" (default: 300 = 5 minutes).
     *
     * @return bool True if the token was validated within the threshold.
     */
    private function was_recently_validated(int $threshold_seconds = 300): bool {
        $metadata = $this->token_manager->get_metadata();

        if ($metadata === null || !isset($metadata['last_validated'])) {
            return false;
        }

        return (time() - $metadata['last_validated']) < $threshold_seconds;
    }

    /**
     * Create a standardized validation result.
     *
     * @since 1.0.0
     *
     * @param bool        $valid         Whether validation succeeded.
     * @param string|null $error_code    The error code if validation failed.
     * @param string|null $error_message The error message if validation failed.
     * @param array       $data          Optional additional data from the API.
     *
     * @return array{valid: bool, error_code: string|null, error_message: string|null, data: array}
     */
    private function create_validation_result(
        bool $valid,
        ?string $error_code = null,
        ?string $error_message = null,
        array $data = []
    ): array {
        return [
            'valid' => $valid,
            'error_code' => $error_code,
            'error_message' => $error_message,
            'data' => $data,
        ];
    }

    /**
     * Schedule an admin notice to be displayed.
     *
     * Uses transients to prevent duplicate notices within a time period.
     *
     * @since 1.0.0
     *
     * @param string $message   The notice message.
     * @param string $type      The notice type (error, warning, success, info).
     * @param string $notice_id A unique identifier for this notice type.
     */
    private function schedule_admin_notice(string $message, string $type = 'error', string $notice_id = ''): void {
        $transient_key = self::NOTICE_RATE_LIMIT_PREFIX . ($notice_id ?: md5($message));

        // Check if this notice was shown recently (within 1 hour)
        if (get_transient($transient_key)) {
            $this->log_debug("Notice rate-limited: {$notice_id}");
            return;
        }

        // Store the notice to be displayed
        $notices = get_option('floynk_auth_notices', []);
        $notices[] = [
            'message' => $message,
            'type' => $type,
            'id' => $notice_id,
            'timestamp' => time(),
        ];
        update_option('floynk_auth_notices', $notices, false);

        // Set rate limit transient
        set_transient($transient_key, true, HOUR_IN_SECONDS);
    }

    /**
     * Display queued authentication notices.
     *
     * This is hooked to 'admin_notices' action.
     *
     * @since 1.0.0
     */
    public function display_auth_notices(): void {
        $notices = get_option('floynk_auth_notices', []);

        if (empty($notices)) {
            return;
        }

        // Only show on Floynk or WooCommerce admin pages
        $screen = get_current_screen();
        if ($screen && !$this->should_show_notices_on_screen($screen)) {
            return;
        }

        foreach ($notices as $notice) {
            $type = sanitize_key($notice['type'] ?? 'info');
            $message = $notice['message'] ?? '';
            $notice_id = $notice['id'] ?? '';

            if (empty($message)) {
                continue;
            }

            ?>
            <div class="notice notice-<?php echo esc_attr($type); ?> is-dismissible floynk-auth-notice" data-notice-id="<?php echo esc_attr($notice_id); ?>">
                <p>
                    <strong><?php esc_html_e('Floynk', 'floynk-for-woocommerce'); ?>:</strong>
                    <?php echo esc_html($message); ?>
                </p>
                <?php if ($notice_id === 'token_invalid'): ?>
                <p>
                    <a href="<?php echo esc_url(admin_url('admin.php?page=floynk&tab=settings')); ?>" class="button button-primary">
                        <?php esc_html_e('Update Settings', 'floynk-for-woocommerce'); ?>
                    </a>
                </p>
                <?php endif; ?>
            </div>
            <?php
        }

        // Clear displayed notices
        delete_option('floynk_auth_notices');
    }

    /**
     * Check if notices should be shown on the current admin screen.
     *
     * @since 1.0.0
     *
     * @param \WP_Screen $screen The current admin screen.
     *
     * @return bool True if notices should be shown.
     */
    private function should_show_notices_on_screen(\WP_Screen $screen): bool {
        // Always show on Floynk pages
        if (strpos($screen->id, 'floynk') !== false) {
            return true;
        }

        // Show on main WooCommerce pages
        $wc_screens = [
            'woocommerce_page_wc-settings',
            'woocommerce_page_wc-admin',
            'edit-product',
            'product',
        ];

        return in_array($screen->id, $wc_screens, true);
    }

    /**
     * Log a debug message.
     *
     * @since 1.0.0
     *
     * @param string $message The message to log.
     */
    private function log_debug(string $message): void {
        if (defined('FLOYNK_DEBUG') && FLOYNK_DEBUG) {
            // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Intentional debug logging behind FLOYNK_DEBUG flag.
            error_log('[Floynk Auth DEBUG] ' . $message);
        }
    }

    /**
     * Log an info message.
     *
     * @since 1.0.0
     *
     * @param string $message The message to log.
     */
    private function log_info(string $message): void {
        if (defined('FLOYNK_DEBUG') && FLOYNK_DEBUG) {
            // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Intentional debug logging behind FLOYNK_DEBUG flag.
            error_log('[Floynk Auth INFO] ' . $message);
        }
    }

    /**
     * Log a warning message.
     *
     * @since 1.0.0
     *
     * @param string $message The message to log.
     */
    private function log_warning(string $message): void {
        if (defined('FLOYNK_DEBUG') && FLOYNK_DEBUG) {
            // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Intentional debug logging behind FLOYNK_DEBUG flag.
            error_log('[Floynk Auth WARNING] ' . $message);
        }
    }

    /**
     * Log an error message.
     *
     * @since 1.0.0
     *
     * @param string $message The message to log.
     */
    private function log_error(string $message): void {
        // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Error logging is intentional for debugging auth failures.
        error_log('[Floynk Auth ERROR] ' . $message);
    }

    /**
     * Get authentication status for display.
     *
     * @since 1.0.0
     *
     * @return array{authenticated: bool, status: string, message: string}
     */
    public function get_auth_status(): array {
        $connection_status = get_option('floynk_connection_status', ['status' => 'unknown']);
        $credentials = get_option('floynk_site_credentials', []);
        $last_error = $this->get_last_error();

        $is_authenticated = $this->is_authenticated();
        $has_site_id = !empty($credentials['site_id']);

        if ($is_authenticated && $has_site_id) {
            return [
                'authenticated' => true,
                'status' => 'connected',
                'message' => __('Connected to Floynk', 'floynk-for-woocommerce'),
                'site_id' => $credentials['site_id'],
            ];
        }

        if ($last_error) {
            return [
                'authenticated' => false,
                'status' => 'error',
                'message' => $last_error['message'],
            ];
        }

        return [
            'authenticated' => false,
            'status' => $connection_status['status'] ?? 'unknown',
            'message' => $connection_status['message'] ?? __('Not connected', 'floynk-for-woocommerce'),
        ];
    }
}
