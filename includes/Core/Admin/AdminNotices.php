<?php
/**
 * Admin Notices management for Floynk plugin.
 *
 * Provides a centralized system for displaying WordPress admin notices
 * including success, error, warning, and info messages with support
 * for dismissible notices and transient-based flash messages.
 *
 * @package Floynk\Core\Admin
 * @since 1.0.0
 */

namespace Floynk\Core\Admin;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * AdminNotices Class
 *
 * Centralizes WordPress admin notice display for the Floynk plugin.
 * Supports different notice types (success, error, warning, info),
 * dismissible notices, and flash messages using transients.
 *
 * Features:
 * - Multiple notice types (success, error, warning, info)
 * - Dismissible notices with AJAX support
 * - Flash messages that persist across page loads
 * - Queue system for multiple notices
 * - Sanitized output with proper escaping
 *
 * Usage:
 * ```php
 * // Add a notice immediately
 * AdminNotices::instance()->add_notice( 'Settings saved successfully!', 'success' );
 *
 * // Add a dismissible notice
 * AdminNotices::instance()->add_notice( 'Please configure your API key.', 'warning', true, 'api-key-notice' );
 *
 * // Add a flash notice (persists through redirect)
 * AdminNotices::instance()->add_flash_notice( 'Product synced successfully!', 'success' );
 * ```
 *
 * @since 1.0.0
 */
class AdminNotices {

    /**
     * Notice type constants.
     */
    const TYPE_SUCCESS = 'success';
    const TYPE_ERROR   = 'error';
    const TYPE_WARNING = 'warning';
    const TYPE_INFO    = 'info';

    /**
     * Transient name for flash notices.
     *
     * @var string
     */
    const FLASH_TRANSIENT = 'floynk_admin_notices';

    /**
     * Flash notice expiration time in seconds (5 minutes).
     *
     * @var int
     */
    const FLASH_EXPIRATION = 300;

    /**
     * Option name for dismissed notices.
     *
     * @var string
     */
    const DISMISSED_OPTION = 'floynk_dismissed_notices';

    /**
     * Singleton instance.
     *
     * @var AdminNotices|null
     */
    private static $instance = null;

    /**
     * Queued notices for the current request.
     *
     * @var array
     */
    private $notices = [];

    /**
     * Get singleton instance.
     *
     * @since 1.0.0
     * @return AdminNotices
     */
    public static function instance(): AdminNotices {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Initialize the admin notices manager.
     *
     * @since 1.0.0
     */
    private function __construct() {
        $this->init_hooks();
    }

    /**
     * Prevent cloning.
     *
     * @since 1.0.0
     */
    private function __clone() {}

    /**
     * Prevent unserializing.
     *
     * @since 1.0.0
     * @throws \Exception When trying to unserialize.
     */
    public function __wakeup() {
        throw new \Exception( 'Cannot unserialize singleton' );
    }

    /**
     * Initialize WordPress hooks.
     *
     * @since 1.0.0
     */
    private function init_hooks(): void {
        // Display notices on admin pages
        add_action( 'admin_notices', [ $this, 'display_notices' ] );

        // Handle AJAX dismiss requests
        add_action( 'wp_ajax_floynk_dismiss_notice', [ $this, 'ajax_dismiss_notice' ] );

        // Load flash notices from transient
        add_action( 'admin_init', [ $this, 'load_flash_notices' ], 1 );
    }

    /**
     * Add a notice to the queue.
     *
     * @since 1.0.0
     * @param string $message     The notice message.
     * @param string $type        Notice type: 'success', 'error', 'warning', or 'info'.
     * @param bool   $dismissible Whether the notice is dismissible.
     * @param string $notice_id   Optional unique ID for dismissible notices.
     * @return void
     */
    public function add_notice( string $message, string $type = self::TYPE_INFO, bool $dismissible = false, string $notice_id = '' ): void {
        // Validate notice type
        $type = $this->validate_type( $type );

        // Skip if this notice has been dismissed
        if ( ! empty( $notice_id ) && $this->is_notice_dismissed( $notice_id ) ) {
            return;
        }

        $this->notices[] = [
            'message'     => $message,
            'type'        => $type,
            'dismissible' => $dismissible,
            'notice_id'   => $notice_id,
        ];
    }

    /**
     * Add a success notice.
     *
     * @since 1.0.0
     * @param string $message     The notice message.
     * @param bool   $dismissible Whether the notice is dismissible.
     * @param string $notice_id   Optional unique ID for dismissible notices.
     * @return void
     */
    public function add_success( string $message, bool $dismissible = false, string $notice_id = '' ): void {
        $this->add_notice( $message, self::TYPE_SUCCESS, $dismissible, $notice_id );
    }

    /**
     * Add an error notice.
     *
     * @since 1.0.0
     * @param string $message     The notice message.
     * @param bool   $dismissible Whether the notice is dismissible.
     * @param string $notice_id   Optional unique ID for dismissible notices.
     * @return void
     */
    public function add_error( string $message, bool $dismissible = false, string $notice_id = '' ): void {
        $this->add_notice( $message, self::TYPE_ERROR, $dismissible, $notice_id );
    }

    /**
     * Add a warning notice.
     *
     * @since 1.0.0
     * @param string $message     The notice message.
     * @param bool   $dismissible Whether the notice is dismissible.
     * @param string $notice_id   Optional unique ID for dismissible notices.
     * @return void
     */
    public function add_warning( string $message, bool $dismissible = false, string $notice_id = '' ): void {
        $this->add_notice( $message, self::TYPE_WARNING, $dismissible, $notice_id );
    }

    /**
     * Add an info notice.
     *
     * @since 1.0.0
     * @param string $message     The notice message.
     * @param bool   $dismissible Whether the notice is dismissible.
     * @param string $notice_id   Optional unique ID for dismissible notices.
     * @return void
     */
    public function add_info( string $message, bool $dismissible = false, string $notice_id = '' ): void {
        $this->add_notice( $message, self::TYPE_INFO, $dismissible, $notice_id );
    }

    /**
     * Add a flash notice that persists through page redirects.
     *
     * Flash notices are stored in a transient and displayed on the next page load.
     * Useful for displaying notices after form submissions that redirect.
     *
     * @since 1.0.0
     * @param string $message     The notice message.
     * @param string $type        Notice type: 'success', 'error', 'warning', or 'info'.
     * @param bool   $dismissible Whether the notice is dismissible.
     * @return void
     */
    public function add_flash_notice( string $message, string $type = self::TYPE_INFO, bool $dismissible = false ): void {
        $type = $this->validate_type( $type );

        // Get existing flash notices
        $flash_notices = get_transient( self::FLASH_TRANSIENT );
        if ( ! is_array( $flash_notices ) ) {
            $flash_notices = [];
        }

        // Add the new notice
        $flash_notices[] = [
            'message'     => $message,
            'type'        => $type,
            'dismissible' => $dismissible,
            'notice_id'   => '',
        ];

        // Save the notices
        set_transient( self::FLASH_TRANSIENT, $flash_notices, self::FLASH_EXPIRATION );
    }

    /**
     * Add a flash success notice.
     *
     * @since 1.0.0
     * @param string $message     The notice message.
     * @param bool   $dismissible Whether the notice is dismissible.
     * @return void
     */
    public function add_flash_success( string $message, bool $dismissible = false ): void {
        $this->add_flash_notice( $message, self::TYPE_SUCCESS, $dismissible );
    }

    /**
     * Add a flash error notice.
     *
     * @since 1.0.0
     * @param string $message     The notice message.
     * @param bool   $dismissible Whether the notice is dismissible.
     * @return void
     */
    public function add_flash_error( string $message, bool $dismissible = false ): void {
        $this->add_flash_notice( $message, self::TYPE_ERROR, $dismissible );
    }

    /**
     * Add a flash warning notice.
     *
     * @since 1.0.0
     * @param string $message     The notice message.
     * @param bool   $dismissible Whether the notice is dismissible.
     * @return void
     */
    public function add_flash_warning( string $message, bool $dismissible = false ): void {
        $this->add_flash_notice( $message, self::TYPE_WARNING, $dismissible );
    }

    /**
     * Add a flash info notice.
     *
     * @since 1.0.0
     * @param string $message     The notice message.
     * @param bool   $dismissible Whether the notice is dismissible.
     * @return void
     */
    public function add_flash_info( string $message, bool $dismissible = false ): void {
        $this->add_flash_notice( $message, self::TYPE_INFO, $dismissible );
    }

    /**
     * Load flash notices from transient.
     *
     * @since 1.0.0
     * @return void
     */
    public function load_flash_notices(): void {
        $flash_notices = get_transient( self::FLASH_TRANSIENT );

        if ( is_array( $flash_notices ) && ! empty( $flash_notices ) ) {
            foreach ( $flash_notices as $notice ) {
                if ( isset( $notice['message'], $notice['type'] ) ) {
                    $this->notices[] = [
                        'message'     => $notice['message'],
                        'type'        => $notice['type'],
                        'dismissible' => $notice['dismissible'] ?? false,
                        'notice_id'   => $notice['notice_id'] ?? '',
                    ];
                }
            }

            // Clear the flash notices
            delete_transient( self::FLASH_TRANSIENT );
        }
    }

    /**
     * Display all queued notices.
     *
     * @since 1.0.0
     * @return void
     */
    public function display_notices(): void {
        /**
         * Filter notices before display.
         *
         * @since 1.0.0
         * @param array $notices Array of notices to display.
         */
        $notices = apply_filters( 'floynk_admin_notices', $this->notices );

        foreach ( $notices as $notice ) {
            $this->render_notice(
                $notice['message'],
                $notice['type'],
                $notice['dismissible'],
                $notice['notice_id']
            );
        }

        // Clear the notices after display
        $this->notices = [];

        /**
         * Fires after admin notices are displayed.
         *
         * @since 1.0.0
         * @param array $notices The notices that were displayed.
         */
        do_action( 'floynk_after_admin_notices', $notices );
    }

    /**
     * Render a single notice.
     *
     * @since 1.0.0
     * @param string $message     The notice message.
     * @param string $type        Notice type.
     * @param bool   $dismissible Whether the notice is dismissible.
     * @param string $notice_id   Optional notice ID for persistence.
     * @return void
     */
    private function render_notice( string $message, string $type, bool $dismissible, string $notice_id ): void {
        $classes = [
            'notice',
            'notice-' . esc_attr( $type ),
            'floynk-notice',
        ];

        if ( $dismissible ) {
            $classes[] = 'is-dismissible';
        }

        $class_string = implode( ' ', $classes );

        if ( ! empty( $notice_id ) && $dismissible ) {
            printf(
                '<div class="%1$s" data-notice-id="%2$s" data-nonce="%3$s"><p>%4$s</p></div>',
                esc_attr( $class_string ),
                esc_attr( $notice_id ),
                esc_attr( wp_create_nonce( 'floynk_dismiss_notice_' . $notice_id ) ),
                wp_kses_post( $message )
            );

            return;
        }

        printf(
            '<div class="%1$s"><p>%2$s</p></div>',
            esc_attr( $class_string ),
            wp_kses_post( $message )
        );
    }

    /**
     * Handle AJAX request to dismiss a notice.
     *
     * @since 1.0.0
     * @return void
     */
    public function ajax_dismiss_notice(): void {
        // Verify the request
        $notice_id = isset( $_POST['notice_id'] ) ? sanitize_key( wp_unslash( $_POST['notice_id'] ) ) : '';
        $nonce     = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';

        if ( empty( $notice_id ) ) {
            wp_send_json_error( [ 'message' => __( 'Invalid notice ID.', 'floynk-for-woocommerce' ) ] );
        }

        if ( ! wp_verify_nonce( $nonce, 'floynk_dismiss_notice_' . $notice_id ) ) {
            wp_send_json_error( [ 'message' => __( 'Security check failed.', 'floynk-for-woocommerce' ) ] );
        }

        // Check user capability
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( [ 'message' => __( 'Permission denied.', 'floynk-for-woocommerce' ) ] );
        }

        // Mark the notice as dismissed
        $this->dismiss_notice( $notice_id );

        wp_send_json_success( [ 'message' => __( 'Notice dismissed.', 'floynk-for-woocommerce' ) ] );
    }

    /**
     * Mark a notice as dismissed.
     *
     * @since 1.0.0
     * @param string $notice_id The notice ID to dismiss.
     * @return void
     */
    public function dismiss_notice( string $notice_id ): void {
        $dismissed = get_option( self::DISMISSED_OPTION, [] );

        if ( ! is_array( $dismissed ) ) {
            $dismissed = [];
        }

        $dismissed[ $notice_id ] = time();

        update_option( self::DISMISSED_OPTION, $dismissed );

        /**
         * Fires after a notice is dismissed.
         *
         * @since 1.0.0
         * @param string $notice_id The dismissed notice ID.
         */
        do_action( 'floynk_notice_dismissed', $notice_id );
    }

    /**
     * Check if a notice has been dismissed.
     *
     * @since 1.0.0
     * @param string $notice_id The notice ID to check.
     * @return bool True if the notice has been dismissed.
     */
    public function is_notice_dismissed( string $notice_id ): bool {
        $dismissed = get_option( self::DISMISSED_OPTION, [] );

        return isset( $dismissed[ $notice_id ] );
    }

    /**
     * Reset a dismissed notice so it shows again.
     *
     * @since 1.0.0
     * @param string $notice_id The notice ID to reset.
     * @return void
     */
    public function reset_dismissed_notice( string $notice_id ): void {
        $dismissed = get_option( self::DISMISSED_OPTION, [] );

        if ( isset( $dismissed[ $notice_id ] ) ) {
            unset( $dismissed[ $notice_id ] );
            update_option( self::DISMISSED_OPTION, $dismissed );
        }
    }

    /**
     * Reset all dismissed notices.
     *
     * @since 1.0.0
     * @return void
     */
    public function reset_all_dismissed_notices(): void {
        delete_option( self::DISMISSED_OPTION );
    }

    /**
     * Validate and sanitize notice type.
     *
     * @since 1.0.0
     * @param string $type The notice type to validate.
     * @return string Valid notice type.
     */
    private function validate_type( string $type ): string {
        $valid_types = [
            self::TYPE_SUCCESS,
            self::TYPE_ERROR,
            self::TYPE_WARNING,
            self::TYPE_INFO,
        ];

        return in_array( $type, $valid_types, true ) ? $type : self::TYPE_INFO;
    }

    /**
     * Get valid notice types.
     *
     * @since 1.0.0
     * @return array Array of valid notice types.
     */
    public static function get_valid_types(): array {
        return [
            self::TYPE_SUCCESS,
            self::TYPE_ERROR,
            self::TYPE_WARNING,
            self::TYPE_INFO,
        ];
    }

    /**
     * Get the count of queued notices.
     *
     * @since 1.0.0
     * @return int Number of queued notices.
     */
    public function get_notice_count(): int {
        return count( $this->notices );
    }

    /**
     * Get all queued notices.
     *
     * @since 1.0.0
     * @return array Array of queued notices.
     */
    public function get_notices(): array {
        return $this->notices;
    }

    /**
     * Clear all queued notices.
     *
     * @since 1.0.0
     * @return void
     */
    public function clear_notices(): void {
        $this->notices = [];
    }

    /**
     * Check if there are any queued notices.
     *
     * @since 1.0.0
     * @return bool True if there are queued notices.
     */
    public function has_notices(): bool {
        return ! empty( $this->notices );
    }

    /**
     * Check if there are any notices of a specific type.
     *
     * @since 1.0.0
     * @param string $type The notice type to check for.
     * @return bool True if there are notices of the specified type.
     */
    public function has_notices_of_type( string $type ): bool {
        $type = $this->validate_type( $type );

        foreach ( $this->notices as $notice ) {
            if ( $notice['type'] === $type ) {
                return true;
            }
        }

        return false;
    }
}
