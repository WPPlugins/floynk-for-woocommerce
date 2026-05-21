<?php
/**
 * Manages secure token storage and handling.
 *
 * This class provides secure storage for API tokens using the Encryption
 * utility class. Tokens are encrypted before being stored in the WordPress
 * options table. Includes token expiration tracking and refresh mechanisms.
 *
 * @package    Floynk
 * @subpackage Floynk/Core/Auth
 * @since      1.0.0
 */

namespace Floynk\Core\Auth;

use Floynk\Core\Security\Encryption;

/**
 * Class TokenManager
 *
 * Handles secure storage, retrieval, validation, expiration tracking,
 * and refresh of API tokens.
 *
 * @since 1.0.0
 */
class TokenManager {

    /**
     * Option name for storing the encrypted token.
     *
     * @since 1.0.0
     * @var string
     */
    private const TOKEN_OPTION = 'floynk_encrypted_token';

    /**
     * Option name for storing token metadata (expiration, etc.).
     *
     * @since 1.0.0
     * @var string
     */
    private const TOKEN_METADATA_OPTION = 'floynk_token_metadata';

    /**
     * Option name for storing the encrypted refresh token.
     *
     * @since 1.0.0
     * @var string
     */
    private const REFRESH_TOKEN_OPTION = 'floynk_encrypted_refresh_token';

    /**
     * Context string for token encryption (provides domain separation).
     *
     * @since 1.0.0
     * @var string
     */
    private const ENCRYPTION_CONTEXT = 'floynk-api-token';

    /**
     * Context string for refresh token encryption (provides domain separation).
     *
     * @since 1.0.0
     * @var string
     */
    private const REFRESH_ENCRYPTION_CONTEXT = 'floynk-refresh-token';

    /**
     * Default token expiration time in seconds (24 hours).
     *
     * @since 1.0.0
     * @var int
     */
    private const DEFAULT_TOKEN_EXPIRY = 86400;

    /**
     * Buffer time in seconds before expiration when token should be refreshed (5 minutes).
     *
     * @since 1.0.0
     * @var int
     */
    private const REFRESH_BUFFER_TIME = 300;

    /**
     * Encryption utility instance.
     *
     * @since 1.0.0
     * @var Encryption
     */
    private $encryption;

    /**
     * Cached token metadata.
     *
     * @since 1.0.0
     * @var array|null
     */
    private $metadata_cache = null;

    /**
     * Constructor.
     *
     * @since 1.0.0
     *
     * @param Encryption|null $encryption Optional encryption instance for dependency injection.
     */
    public function __construct(?Encryption $encryption = null) {
        $this->encryption = $encryption ?? Encryption::instance();
    }

    /**
     * Store a token securely with optional metadata.
     *
     * Encrypts the token using AES-256 encryption and stores it in the
     * WordPress options table. The encryption key is derived from
     * WordPress security constants (AUTH_KEY and SECURE_AUTH_KEY).
     *
     * @since 1.0.0
     *
     * @param string      $token         The token to store.
     * @param int|null    $expires_in    Optional token lifetime in seconds.
     * @param string|null $refresh_token Optional refresh token for token renewal.
     *
     * @return bool True if the token was stored successfully, false otherwise.
     */
    public function store_token(string $token, ?int $expires_in = null, ?string $refresh_token = null): bool {
        if (empty($token)) {
            return false;
        }

        // Encrypt the token with context for domain separation
        $encrypted = $this->encryption->encrypt($token, self::ENCRYPTION_CONTEXT);

        if ($encrypted === false) {
            $this->log_error('Failed to encrypt token');
            return false;
        }

        // Store the encrypted token (don't autoload for security)
        $result = update_option(self::TOKEN_OPTION, $encrypted, false);

        if (!$result) {
            return false;
        }

        // Store token metadata
        $now = time();
        $metadata = [
            'created_at' => $now,
            'expires_at' => $expires_in !== null ? $now + $expires_in : $now + self::DEFAULT_TOKEN_EXPIRY,
            'last_validated' => null,
            'last_refreshed' => null,
        ];

        update_option(self::TOKEN_METADATA_OPTION, $metadata, false);
        $this->metadata_cache = $metadata;

        // Store refresh token if provided
        if ($refresh_token !== null) {
            $this->store_refresh_token($refresh_token);
        }

        $this->log_info('Token stored successfully');

        return true;
    }

    /**
     * Retrieve the stored token.
     *
     * Retrieves and decrypts the stored API token.
     *
     * @since 1.0.0
     *
     * @return string|null The decrypted token, or null if not found or decryption fails.
     */
    public function get_token(): ?string {
        $encrypted = get_option(self::TOKEN_OPTION);

        if (empty($encrypted)) {
            return null;
        }

        $token = $this->encryption->decrypt($encrypted, self::ENCRYPTION_CONTEXT);

        if ($token === false) {
            $this->log_error('Failed to decrypt token');
            return null;
        }

        return $token;
    }

    /**
     * Check if a token is stored.
     *
     * @since 1.0.0
     *
     * @return bool True if a token is stored, false otherwise.
     */
    public function has_token(): bool {
        return !empty(get_option(self::TOKEN_OPTION));
    }

    /**
     * Delete the stored token.
     *
     * Removes the encrypted token, refresh token, and metadata from the
     * WordPress options table.
     *
     * @since 1.0.0
     *
     * @return bool True if the token was deleted successfully, false otherwise.
     */
    public function delete_token(): bool {
        $result = delete_option(self::TOKEN_OPTION);

        // Also delete metadata and refresh token
        delete_option(self::TOKEN_METADATA_OPTION);
        delete_option(self::REFRESH_TOKEN_OPTION);
        $this->metadata_cache = null;

        if ($result) {
            $this->log_info('Token deleted successfully');
        }

        return $result;
    }

    /**
     * Rotate the token encryption.
     *
     * Re-encrypts the stored token. This should be called if the WordPress
     * security keys are changed or if you want to rotate the encryption.
     *
     * @since 1.0.0
     *
     * @return bool True if rotation was successful, false otherwise.
     */
    public function rotate_encryption(): bool {
        // Get the current token
        $token = $this->get_token();

        if ($token === null) {
            return false;
        }

        // Clear the encryption key cache to force re-derivation
        $this->encryption->clear_key_cache();

        // Re-encrypt and store
        return $this->store_token($token);
    }

    /**
     * Validate a token format.
     *
     * Checks if the token matches the expected format (64 character hex string).
     *
     * @since 1.0.0
     *
     * @param string $token The token to validate.
     *
     * @return bool True if the token format is valid, false otherwise.
     */
    public function validate_token_format(string $token): bool {
        // Check if token matches expected format (e.g., 64 characters hexadecimal)
        return (bool) preg_match('/^[a-f0-9]{64}$/i', $token);
    }

    /**
     * Verify the encryption system is properly configured.
     *
     * @since 1.0.0
     *
     * @return array{valid: bool, errors: array<string>} Validation result with errors if any.
     */
    public function verify_encryption(): array {
        return $this->encryption->verify_configuration();
    }

    /**
     * Get token metadata.
     *
     * @since 1.0.0
     *
     * @return array|null Token metadata or null if not found.
     */
    public function get_metadata(): ?array {
        if ($this->metadata_cache !== null) {
            return $this->metadata_cache;
        }

        $metadata = get_option(self::TOKEN_METADATA_OPTION);

        if (empty($metadata) || !is_array($metadata)) {
            return null;
        }

        $this->metadata_cache = $metadata;
        return $metadata;
    }

    /**
     * Check if the token is expired.
     *
     * @since 1.0.0
     *
     * @return bool True if the token is expired, false otherwise.
     */
    public function is_expired(): bool {
        $metadata = $this->get_metadata();

        if ($metadata === null) {
            // No metadata means we can't determine expiration, treat as potentially valid
            return false;
        }

        $expires_at = $metadata['expires_at'] ?? 0;
        return time() >= $expires_at;
    }

    /**
     * Check if the token will expire soon (within the refresh buffer).
     *
     * @since 1.0.0
     *
     * @return bool True if the token will expire soon, false otherwise.
     */
    public function is_expiring_soon(): bool {
        $metadata = $this->get_metadata();

        if ($metadata === null) {
            return false;
        }

        $expires_at = $metadata['expires_at'] ?? 0;
        return time() >= ($expires_at - self::REFRESH_BUFFER_TIME);
    }

    /**
     * Get the number of seconds until the token expires.
     *
     * @since 1.0.0
     *
     * @return int|null Seconds until expiration, or null if no expiration set.
     *                  Returns 0 or negative if already expired.
     */
    public function get_expiry_time(): ?int {
        $metadata = $this->get_metadata();

        if ($metadata === null || !isset($metadata['expires_at'])) {
            return null;
        }

        return $metadata['expires_at'] - time();
    }

    /**
     * Store a refresh token securely.
     *
     * @since 1.0.0
     *
     * @param string $refresh_token The refresh token to store.
     *
     * @return bool True if the refresh token was stored successfully, false otherwise.
     */
    public function store_refresh_token(string $refresh_token): bool {
        if (empty($refresh_token)) {
            return false;
        }

        $encrypted = $this->encryption->encrypt($refresh_token, self::REFRESH_ENCRYPTION_CONTEXT);

        if ($encrypted === false) {
            $this->log_error('Failed to encrypt refresh token');
            return false;
        }

        return update_option(self::REFRESH_TOKEN_OPTION, $encrypted, false);
    }

    /**
     * Retrieve the stored refresh token.
     *
     * @since 1.0.0
     *
     * @return string|null The decrypted refresh token, or null if not found.
     */
    public function get_refresh_token(): ?string {
        $encrypted = get_option(self::REFRESH_TOKEN_OPTION);

        if (empty($encrypted)) {
            return null;
        }

        $token = $this->encryption->decrypt($encrypted, self::REFRESH_ENCRYPTION_CONTEXT);

        if ($token === false) {
            $this->log_error('Failed to decrypt refresh token');
            return null;
        }

        return $token;
    }

    /**
     * Check if a refresh token is stored.
     *
     * @since 1.0.0
     *
     * @return bool True if a refresh token is stored, false otherwise.
     */
    public function has_refresh_token(): bool {
        return !empty(get_option(self::REFRESH_TOKEN_OPTION));
    }

    /**
     * Delete the stored refresh token.
     *
     * @since 1.0.0
     *
     * @return bool True if the refresh token was deleted successfully, false otherwise.
     */
    public function delete_refresh_token(): bool {
        return delete_option(self::REFRESH_TOKEN_OPTION);
    }

    /**
     * Refresh the access token using the stored refresh token.
     *
     * Makes an API call to obtain a new access token using the refresh token.
     * On success, stores the new tokens and updates metadata.
     *
     * @since 1.0.0
     *
     * @param callable|null $api_refresh_callback Optional callback to perform the API refresh.
     *                                            Should accept refresh_token and return array with
     *                                            'access_token', 'expires_in', and optional 'refresh_token'.
     *
     * @return bool True if refresh was successful, false otherwise.
     */
    public function refresh_token(?callable $api_refresh_callback = null): bool {
        $refresh_token = $this->get_refresh_token();

        if ($refresh_token === null) {
            $this->log_error('No refresh token available for token refresh');
            return false;
        }

        // Use provided callback or default to internal implementation
        if ($api_refresh_callback !== null) {
            try {
                $result = $api_refresh_callback($refresh_token);
            } catch (\Exception $e) {
                $this->log_error('Token refresh callback failed: ' . $e->getMessage());
                return false;
            }
        } else {
            // Default implementation using ApiClient
            $result = $this->perform_api_refresh($refresh_token);
        }

        if (!is_array($result) || empty($result['access_token'])) {
            $this->log_error('Token refresh failed: invalid response');
            return false;
        }

        // Store the new access token
        $expires_in = $result['expires_in'] ?? self::DEFAULT_TOKEN_EXPIRY;
        $new_refresh_token = $result['refresh_token'] ?? null;

        $stored = $this->store_token($result['access_token'], $expires_in, $new_refresh_token);

        if ($stored) {
            // Update the last_refreshed timestamp
            $metadata = $this->get_metadata();
            if ($metadata !== null) {
                $metadata['last_refreshed'] = time();
                update_option(self::TOKEN_METADATA_OPTION, $metadata, false);
                $this->metadata_cache = $metadata;
            }
            $this->log_info('Token refreshed successfully');
        }

        return $stored;
    }

    /**
     * Perform the API call to refresh the token.
     *
     * @since 1.0.0
     *
     * @param string $refresh_token The refresh token to use.
     *
     * @return array|null Response array with 'access_token', 'expires_in', 'refresh_token', or null on failure.
     */
    private function perform_api_refresh(string $refresh_token): ?array {
        // Avoid circular dependency by using wp_remote_post directly
        $api_url = defined('FLOYNK_API_URL') ? FLOYNK_API_URL : 'https://app.floynk.com/api/v1';

        $response = wp_remote_post($api_url . '/auth/refresh/', [
            'headers' => [
                'Content-Type' => 'application/json',
                'Accept' => 'application/json',
            ],
            'body' => wp_json_encode([
                'refresh_token' => $refresh_token,
            ]),
            'timeout' => 30,
            'sslverify' => defined('FLOYNK_SSL_VERIFY') ? FLOYNK_SSL_VERIFY : true,
        ]);

        if (is_wp_error($response)) {
            $this->log_error('API refresh request failed: ' . $response->get_error_message());
            return null;
        }

        $status_code = wp_remote_retrieve_response_code($response);
        if ($status_code !== 200) {
            $this->log_error('API refresh returned status: ' . $status_code);
            return null;
        }

        $body = wp_remote_retrieve_body($response);
        $data = json_decode($body, true);

        if (json_last_error() !== JSON_ERROR_NONE || !is_array($data)) {
            $this->log_error('Failed to parse API refresh response');
            return null;
        }

        return $data;
    }

    /**
     * Validate the stored token against the API.
     *
     * Makes an API call to verify the token is still valid on the server side.
     *
     * @since 1.0.0
     *
     * @param callable|null $api_validate_callback Optional callback to perform the API validation.
     *                                             Should accept the token and return bool.
     *
     * @return bool True if the token is valid, false otherwise.
     */
    public function validate_token(?callable $api_validate_callback = null): bool {
        $token = $this->get_token();

        if ($token === null) {
            return false;
        }

        // Check if token is expired locally first
        if ($this->is_expired()) {
            $this->log_info('Token is expired locally');
            return false;
        }

        // Use provided callback or default to internal implementation
        if ($api_validate_callback !== null) {
            try {
                $is_valid = $api_validate_callback($token);
            } catch (\Exception $e) {
                $this->log_error('Token validation callback failed: ' . $e->getMessage());
                return false;
            }
        } else {
            // Default implementation using ApiClient
            $is_valid = $this->perform_api_validation($token);
        }

        // Update last_validated timestamp on successful validation
        if ($is_valid) {
            $metadata = $this->get_metadata();
            if ($metadata !== null) {
                $metadata['last_validated'] = time();
                update_option(self::TOKEN_METADATA_OPTION, $metadata, false);
                $this->metadata_cache = $metadata;
            }
        }

        return $is_valid;
    }

    /**
     * Perform the API call to validate the token.
     *
     * @since 1.0.0
     *
     * @param string $token The token to validate.
     *
     * @return bool True if the token is valid, false otherwise.
     */
    private function perform_api_validation(string $token): bool {
        // Avoid circular dependency by using wp_remote_get directly
        $api_url = defined('FLOYNK_API_URL') ? FLOYNK_API_URL : 'https://app.floynk.com/api/v1';

        $response = wp_remote_get($api_url . '/auth/status/', [
            'headers' => [
                'Authorization' => 'SiteToken ' . $token,
                'Accept' => 'application/json',
            ],
            'timeout' => 30,
            'sslverify' => defined('FLOYNK_SSL_VERIFY') ? FLOYNK_SSL_VERIFY : true,
        ]);

        if (is_wp_error($response)) {
            $this->log_error('API validation request failed: ' . $response->get_error_message());
            return false;
        }

        $status_code = wp_remote_retrieve_response_code($response);

        // Consider 2xx status codes as valid
        return $status_code >= 200 && $status_code < 300;
    }

    /**
     * Get a valid token, refreshing if necessary.
     *
     * This is the recommended method to get a token for API calls.
     * It automatically refreshes the token if it's expired or expiring soon.
     *
     * @since 1.0.0
     *
     * @param bool          $auto_refresh            Whether to automatically refresh expiring tokens.
     * @param callable|null $api_refresh_callback    Optional callback for token refresh.
     *
     * @return string|null The valid token, or null if unavailable and refresh failed.
     */
    public function get_valid_token(bool $auto_refresh = true, ?callable $api_refresh_callback = null): ?string {
        // Check if we have a token at all
        if (!$this->has_token()) {
            return null;
        }

        // Check if token is expired or expiring soon
        if ($auto_refresh && ($this->is_expired() || $this->is_expiring_soon())) {
            $this->log_info('Token is expired or expiring soon, attempting refresh');

            if ($this->has_refresh_token()) {
                $refreshed = $this->refresh_token($api_refresh_callback);

                if (!$refreshed && $this->is_expired()) {
                    // Refresh failed and token is actually expired
                    $this->log_error('Token refresh failed and token is expired');
                    return null;
                }
            } elseif ($this->is_expired()) {
                // No refresh token and token is expired
                $this->log_error('Token is expired and no refresh token available');
                return null;
            }
        }

        return $this->get_token();
    }

    /**
     * Clear the metadata cache.
     *
     * @since 1.0.0
     */
    public function clear_metadata_cache(): void {
        $this->metadata_cache = null;
    }

    /**
     * Log an error message.
     *
     * @since 1.0.0
     *
     * @param string $message The error message.
     */
    private function log_error(string $message): void {
        if (defined('FLOYNK_DEBUG') && FLOYNK_DEBUG) {
            // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
            error_log('[Floynk TokenManager ERROR] ' . $message);
        }
    }

    /**
     * Log an info message.
     *
     * @since 1.0.0
     *
     * @param string $message The info message.
     */
    private function log_info(string $message): void {
        if (defined('FLOYNK_DEBUG') && FLOYNK_DEBUG) {
            // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
            error_log('[Floynk TokenManager INFO] ' . $message);
        }
    }
}
