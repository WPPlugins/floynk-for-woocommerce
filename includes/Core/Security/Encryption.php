<?php
/**
 * Encryption utility class for secure data encryption/decryption.
 *
 * Uses AES-256-GCM encryption with WordPress AUTH_KEY and SECURE_AUTH_KEY
 * constants for key derivation. Provides authenticated encryption to ensure
 * both confidentiality and integrity of encrypted data.
 *
 * @package    Floynk
 * @subpackage Floynk/Core/Security
 * @since      1.0.0
 */

namespace Floynk\Core\Security;

/**
 * Handles encryption and decryption of sensitive data.
 *
 * This class provides a secure way to encrypt and decrypt data using
 * AES-256-GCM with proper key derivation from WordPress salts.
 *
 * Features:
 * - AES-256-GCM authenticated encryption
 * - Key derivation using HKDF from WordPress AUTH_KEY and SECURE_AUTH_KEY
 * - Automatic IV (nonce) generation
 * - Authentication tag verification
 * - Base64 encoding for safe storage
 *
 * @since 1.0.0
 */
class Encryption {

    /**
     * Cipher method for OpenSSL.
     *
     * AES-256-GCM provides authenticated encryption, ensuring both
     * confidentiality and integrity.
     *
     * @since 1.0.0
     * @var string
     */
    private const CIPHER_METHOD = 'aes-256-gcm';

    /**
     * Fallback cipher method if GCM is not available.
     *
     * AES-256-CBC is widely supported but requires separate HMAC.
     *
     * @since 1.0.0
     * @var string
     */
    private const CIPHER_METHOD_FALLBACK = 'aes-256-cbc';

    /**
     * Key length in bytes (256 bits = 32 bytes).
     *
     * @since 1.0.0
     * @var int
     */
    private const KEY_LENGTH = 32;

    /**
     * Authentication tag length in bytes for GCM mode.
     *
     * @since 1.0.0
     * @var int
     */
    private const TAG_LENGTH = 16;

    /**
     * HKDF info string for key derivation.
     *
     * @since 1.0.0
     * @var string
     */
    private const HKDF_INFO = 'floynk-encryption-key-v1';

    /**
     * Version byte for encrypted data format.
     *
     * @since 1.0.0
     * @var int
     */
    private const FORMAT_VERSION = 1;

    /**
     * Singleton instance.
     *
     * @since 1.0.0
     * @var Encryption|null
     */
    private static $instance = null;

    /**
     * Cached encryption key.
     *
     * @since 1.0.0
     * @var string|null
     */
    private $encryption_key = null;

    /**
     * Whether to use GCM mode.
     *
     * @since 1.0.0
     * @var bool
     */
    private $use_gcm = true;

    /**
     * Get the singleton instance.
     *
     * @since 1.0.0
     * @return Encryption The singleton instance.
     */
    public static function instance(): Encryption {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Constructor.
     *
     * @since 1.0.0
     */
    public function __construct() {
        // Check if GCM mode is available
        $this->use_gcm = in_array(self::CIPHER_METHOD, openssl_get_cipher_methods(), true);
    }

    /**
     * Encrypt data.
     *
     * Encrypts the given plaintext using AES-256-GCM (or CBC as fallback)
     * and returns a base64-encoded string containing the IV, tag (for GCM),
     * and ciphertext.
     *
     * @since 1.0.0
     *
     * @param string      $plaintext The data to encrypt.
     * @param string|null $context   Optional context for key derivation (adds domain separation).
     *
     * @return string|false The encrypted data as a base64 string, or false on failure.
     */
    public function encrypt(string $plaintext, ?string $context = null) {
        if (empty($plaintext)) {
            return false;
        }

        try {
            $key = $this->derive_key($context);

            if ($this->use_gcm) {
                return $this->encrypt_gcm($plaintext, $key);
            } else {
                return $this->encrypt_cbc($plaintext, $key);
            }
        } catch (\Exception $e) {
            $this->log_error('Encryption failed: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Decrypt data.
     *
     * Decrypts data that was encrypted with the encrypt() method.
     *
     * @since 1.0.0
     *
     * @param string      $encrypted The base64-encoded encrypted data.
     * @param string|null $context   Optional context used during encryption.
     *
     * @return string|false The decrypted plaintext, or false on failure.
     */
    public function decrypt(string $encrypted, ?string $context = null) {
        if (empty($encrypted)) {
            return false;
        }

        try {
            $key = $this->derive_key($context);
            $data = base64_decode($encrypted, true);

            if ($data === false) {
                $this->log_error('Decryption failed: Invalid base64 encoding');
                return false;
            }

            // Check minimum length and version
            if (strlen($data) < 2) {
                $this->log_error('Decryption failed: Data too short');
                return false;
            }

            // Extract version byte
            $version = ord($data[0]);
            $mode = ord($data[1]);
            $data = substr($data, 2);

            if ($version !== self::FORMAT_VERSION) {
                $this->log_error('Decryption failed: Unsupported format version');
                return false;
            }

            if ($mode === 1) { // GCM mode
                return $this->decrypt_gcm($data, $key);
            } elseif ($mode === 2) { // CBC mode
                return $this->decrypt_cbc($data, $key);
            } else {
                $this->log_error('Decryption failed: Unknown encryption mode');
                return false;
            }
        } catch (\Exception $e) {
            $this->log_error('Decryption failed: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Encrypt using AES-256-GCM.
     *
     * @since 1.0.0
     *
     * @param string $plaintext The data to encrypt.
     * @param string $key       The encryption key.
     *
     * @return string|false The encrypted data or false on failure.
     */
    private function encrypt_gcm(string $plaintext, string $key) {
        $iv_length = openssl_cipher_iv_length(self::CIPHER_METHOD);
        $iv = openssl_random_pseudo_bytes($iv_length);

        if ($iv === false) {
            throw new \RuntimeException('Failed to generate IV');
        }

        $tag = '';
        $ciphertext = openssl_encrypt(
            $plaintext,
            self::CIPHER_METHOD,
            $key,
            OPENSSL_RAW_DATA,
            $iv,
            $tag,
            '',
            self::TAG_LENGTH
        );

        if ($ciphertext === false) {
            throw new \RuntimeException('OpenSSL encryption failed');
        }

        // Format: version(1) + mode(1) + iv + tag + ciphertext
        $packed = chr(self::FORMAT_VERSION) . chr(1) . $iv . $tag . $ciphertext;

        return base64_encode($packed);
    }

    /**
     * Decrypt using AES-256-GCM.
     *
     * @since 1.0.0
     *
     * @param string $data The encrypted data (without version/mode bytes).
     * @param string $key  The encryption key.
     *
     * @return string|false The decrypted data or false on failure.
     */
    private function decrypt_gcm(string $data, string $key) {
        $iv_length = openssl_cipher_iv_length(self::CIPHER_METHOD);

        // Validate minimum data length
        $min_length = $iv_length + self::TAG_LENGTH + 1;
        if (strlen($data) < $min_length) {
            throw new \RuntimeException('Encrypted data too short');
        }

        // Extract components
        $iv = substr($data, 0, $iv_length);
        $tag = substr($data, $iv_length, self::TAG_LENGTH);
        $ciphertext = substr($data, $iv_length + self::TAG_LENGTH);

        $plaintext = openssl_decrypt(
            $ciphertext,
            self::CIPHER_METHOD,
            $key,
            OPENSSL_RAW_DATA,
            $iv,
            $tag
        );

        if ($plaintext === false) {
            throw new \RuntimeException('Decryption failed - authentication failed or corrupted data');
        }

        return $plaintext;
    }

    /**
     * Encrypt using AES-256-CBC with HMAC.
     *
     * Fallback method for systems without GCM support.
     *
     * @since 1.0.0
     *
     * @param string $plaintext The data to encrypt.
     * @param string $key       The encryption key.
     *
     * @return string|false The encrypted data or false on failure.
     */
    private function encrypt_cbc(string $plaintext, string $key) {
        $iv_length = openssl_cipher_iv_length(self::CIPHER_METHOD_FALLBACK);
        $iv = openssl_random_pseudo_bytes($iv_length);

        if ($iv === false) {
            throw new \RuntimeException('Failed to generate IV');
        }

        // Derive separate keys for encryption and HMAC
        $enc_key = hash_hmac('sha256', 'encrypt', $key, true);
        $mac_key = hash_hmac('sha256', 'authenticate', $key, true);

        $ciphertext = openssl_encrypt(
            $plaintext,
            self::CIPHER_METHOD_FALLBACK,
            $enc_key,
            OPENSSL_RAW_DATA,
            $iv
        );

        if ($ciphertext === false) {
            throw new \RuntimeException('OpenSSL encryption failed');
        }

        // Calculate HMAC over IV + ciphertext
        $mac = hash_hmac('sha256', $iv . $ciphertext, $mac_key, true);

        // Format: version(1) + mode(2) + mac + iv + ciphertext
        $packed = chr(self::FORMAT_VERSION) . chr(2) . $mac . $iv . $ciphertext;

        return base64_encode($packed);
    }

    /**
     * Decrypt using AES-256-CBC with HMAC verification.
     *
     * @since 1.0.0
     *
     * @param string $data The encrypted data (without version/mode bytes).
     * @param string $key  The encryption key.
     *
     * @return string|false The decrypted data or false on failure.
     */
    private function decrypt_cbc(string $data, string $key) {
        $iv_length = openssl_cipher_iv_length(self::CIPHER_METHOD_FALLBACK);
        $mac_length = 32; // SHA-256 produces 32 bytes

        // Validate minimum data length
        $min_length = $mac_length + $iv_length + 1;
        if (strlen($data) < $min_length) {
            throw new \RuntimeException('Encrypted data too short');
        }

        // Derive separate keys for encryption and HMAC
        $enc_key = hash_hmac('sha256', 'encrypt', $key, true);
        $mac_key = hash_hmac('sha256', 'authenticate', $key, true);

        // Extract components
        $mac = substr($data, 0, $mac_length);
        $iv = substr($data, $mac_length, $iv_length);
        $ciphertext = substr($data, $mac_length + $iv_length);

        // Verify HMAC (timing-safe comparison)
        $calculated_mac = hash_hmac('sha256', $iv . $ciphertext, $mac_key, true);

        if (!hash_equals($mac, $calculated_mac)) {
            throw new \RuntimeException('HMAC verification failed');
        }

        $plaintext = openssl_decrypt(
            $ciphertext,
            self::CIPHER_METHOD_FALLBACK,
            $enc_key,
            OPENSSL_RAW_DATA,
            $iv
        );

        if ($plaintext === false) {
            throw new \RuntimeException('Decryption failed');
        }

        return $plaintext;
    }

    /**
     * Derive an encryption key from WordPress salts.
     *
     * Uses HKDF (HMAC-based Key Derivation Function) to derive a secure
     * encryption key from AUTH_KEY and SECURE_AUTH_KEY.
     *
     * @since 1.0.0
     *
     * @param string|null $context Optional context for domain separation.
     *
     * @return string The derived encryption key.
     *
     * @throws \RuntimeException If WordPress security keys are not defined.
     */
    private function derive_key(?string $context = null): string {
        // Use cached key if available and no context specified
        if ($this->encryption_key !== null && $context === null) {
            return $this->encryption_key;
        }

        // Check for custom encryption key constant
        if (defined('FLOYNK_ENCRYPTION_KEY') && !empty(FLOYNK_ENCRYPTION_KEY)) {
            $master_key = FLOYNK_ENCRYPTION_KEY;
        } else {
            // Use WordPress salts as the key material
            if (!defined('AUTH_KEY') || !defined('SECURE_AUTH_KEY')) {
                throw new \RuntimeException(
                    'WordPress security keys (AUTH_KEY, SECURE_AUTH_KEY) are not defined. ' .
                    'Please ensure wp-config.php has proper security keys configured.'
                );
            }

            if (AUTH_KEY === 'put your unique phrase here' ||
                SECURE_AUTH_KEY === 'put your unique phrase here') {
                throw new \RuntimeException(
                    'WordPress security keys have not been configured. ' .
                    'Please set unique values for AUTH_KEY and SECURE_AUTH_KEY in wp-config.php.'
                );
            }

            // Combine WordPress salts for key material
            $master_key = AUTH_KEY . SECURE_AUTH_KEY;
        }

        // Derive key using HKDF
        $info = self::HKDF_INFO;
        if ($context !== null) {
            $info .= ':' . $context;
        }

        $key = $this->hkdf($master_key, self::KEY_LENGTH, $info);

        // Cache the key if no context specified
        if ($context === null) {
            $this->encryption_key = $key;
        }

        return $key;
    }

    /**
     * HKDF (HMAC-based Key Derivation Function) implementation.
     *
     * Implements RFC 5869 HKDF with SHA-256.
     *
     * @since 1.0.0
     *
     * @param string $ikm    Input key material.
     * @param int    $length Desired output length.
     * @param string $info   Optional context/application-specific info.
     * @param string $salt   Optional salt (if empty, uses zeros).
     *
     * @return string The derived key.
     */
    private function hkdf(string $ikm, int $length, string $info = '', string $salt = ''): string {
        // Use PHP's built-in hash_hkdf if available (PHP 7.1.2+)
        if (function_exists('hash_hkdf')) {
            return hash_hkdf('sha256', $ikm, $length, $info, $salt);
        }

        // Fallback implementation for older PHP versions
        $hash_length = 32; // SHA-256 output length

        // Extract step
        if (empty($salt)) {
            $salt = str_repeat("\0", $hash_length);
        }
        $prk = hash_hmac('sha256', $ikm, $salt, true);

        // Expand step
        $output = '';
        $block = '';
        $counter = 1;

        while (strlen($output) < $length) {
            $block = hash_hmac('sha256', $block . $info . chr($counter), $prk, true);
            $output .= $block;
            $counter++;
        }

        return substr($output, 0, $length);
    }

    /**
     * Verify that the encryption system is properly configured.
     *
     * @since 1.0.0
     *
     * @return array{valid: bool, errors: array<string>} Validation result.
     */
    public function verify_configuration(): array {
        $errors = [];

        // Check OpenSSL extension
        if (!extension_loaded('openssl')) {
            $errors[] = 'OpenSSL PHP extension is not loaded.';
        }

        // Check for required cipher methods
        if (!in_array(self::CIPHER_METHOD, openssl_get_cipher_methods(), true) &&
            !in_array(self::CIPHER_METHOD_FALLBACK, openssl_get_cipher_methods(), true)) {
            $errors[] = 'Neither AES-256-GCM nor AES-256-CBC cipher methods are available.';
        }

        // Check WordPress salts
        if (!defined('AUTH_KEY') || !defined('SECURE_AUTH_KEY')) {
            $errors[] = 'WordPress security keys (AUTH_KEY, SECURE_AUTH_KEY) are not defined.';
        } elseif (AUTH_KEY === 'put your unique phrase here' ||
                  SECURE_AUTH_KEY === 'put your unique phrase here') {
            $errors[] = 'WordPress security keys have not been configured with unique values.';
        }

        return [
            'valid' => empty($errors),
            'errors' => $errors,
        ];
    }

    /**
     * Check if GCM mode is being used.
     *
     * @since 1.0.0
     *
     * @return bool True if GCM mode is available and being used.
     */
    public function is_using_gcm(): bool {
        return $this->use_gcm;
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
            error_log('[Floynk Encryption] ' . $message);
        }
    }

    /**
     * Clear the cached encryption key.
     *
     * This should be called if the WordPress salts are changed.
     *
     * @since 1.0.0
     */
    public function clear_key_cache(): void {
        $this->encryption_key = null;
    }

    /**
     * Securely erase a string from memory.
     *
     * Attempts to overwrite the string contents before PHP garbage collection.
     * Note: This is a best-effort approach and may not work in all PHP versions.
     *
     * @since 1.0.0
     *
     * @param string|null $string The string to erase.
     */
    public static function secure_erase(?string &$string): void {
        if ($string === null) {
            return;
        }

        $length = strlen($string);

        // Overwrite with zeros
        for ($i = 0; $i < $length; $i++) {
            $string[$i] = "\0";
        }

        // Unset the variable
        $string = null;
    }
}
