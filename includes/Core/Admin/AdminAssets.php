<?php
/**
 * Admin Assets management for Floynk plugin.
 *
 * Registers and enqueues admin CSS and JavaScript files with proper
 * dependencies and versioning. Includes script localization with AJAX endpoints.
 *
 * @package Floynk\Core\Admin
 * @since 1.0.0
 */

namespace Floynk\Core\Admin;

use Floynk\Services\AccountDeletionI18n;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * AdminAssets Class
 *
 * Centralizes WordPress admin asset registration and enqueuing for the Floynk plugin.
 * Handles CSS and JavaScript files with proper dependencies, versioning, and localization.
 *
 * Features:
 * - Centralized asset registration
 * - Proper dependency management
 * - Version-based cache busting
 * - Script localization with AJAX endpoints
 * - Page-specific asset loading
 *
 * @since 1.0.0
 */
class AdminAssets {

    /**
     * Script handle prefix for all Floynk scripts.
     *
     * @var string
     */
    const SCRIPT_PREFIX = 'floynk-';

    /**
     * Style handle prefix for all Floynk styles.
     *
     * @var string
     */
    const STYLE_PREFIX = 'floynk-';

    /**
     * Asset handles.
     *
     * @var array
     */
    const HANDLES = [
        'admin'            => 'floynk-admin',
        'admin-notices'    => 'floynk-admin-notices',
        'admin-settings'   => 'floynk-admin-settings',
        'admin-account-deletion' => 'floynk-admin-account-deletion',
        'admin-product'    => 'floynk-admin-product',
        'admin-wc'         => 'floynk-admin-wc',
        'admin-bolcom'     => 'floynk-admin-bolcom',
        'repricer'         => 'floynk-repricer',
        'repricer-list'    => 'floynk-repricer-list',
        'repricer-metabox' => 'floynk-repricer-metabox',
    ];

    /**
     * Singleton instance.
     *
     * @var AdminAssets|null
     */
    private static $instance = null;

    /**
     * Plugin version for cache busting.
     *
     * @var string
     */
    private $version;

    /**
     * Plugin URL for assets.
     *
     * @var string
     */
    private $plugin_url;

    /**
     * Plugin directory path.
     *
     * @var string
     */
    private $plugin_dir;

    /**
     * Registered script handles.
     *
     * @var array
     */
    private $registered_scripts = [];

    /**
     * Registered style handles.
     *
     * @var array
     */
    private $registered_styles = [];

    /**
     * Get singleton instance.
     *
     * @since 1.0.0
     * @return AdminAssets
     */
    public static function instance(): AdminAssets {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Initialize the admin assets manager.
     *
     * @since 1.0.0
     */
    private function __construct() {
        $this->version    = defined( 'FLOYNK_VERSION' ) ? FLOYNK_VERSION : '1.0.0';
        $this->plugin_url = defined( 'FLOYNK_PLUGIN_URL' ) ? FLOYNK_PLUGIN_URL : '';
        $this->plugin_dir = defined( 'FLOYNK_PLUGIN_DIR' ) ? FLOYNK_PLUGIN_DIR : '';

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
        // Register scripts and styles early
        add_action( 'admin_enqueue_scripts', [ $this, 'register_assets' ], 5 );

        // Enqueue assets on Floynk pages
        add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_floynk_page_assets' ], 15 );

        // Enqueue assets on WooCommerce product pages
        add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_woocommerce_assets' ], 15 );
    }

    /**
     * Register all plugin scripts and styles.
     *
     * Scripts and styles are registered but not enqueued until needed.
     * This allows for proper dependency resolution.
     *
     * @since 1.0.0
     * @param string $hook Current admin page hook.
     */
    public function register_assets( string $hook ): void {
        $this->register_styles();
        $this->register_scripts();

        /**
         * Fires after Floynk admin assets are registered.
         *
         * @since 1.0.0
         * @param AdminAssets $this AdminAssets instance.
         * @param string      $hook Current admin page hook.
         */
        do_action( 'floynk_admin_assets_registered', $this, $hook );
    }

    /**
     * Register all admin styles.
     *
     * @since 1.0.0
     */
    private function register_styles(): void {
        // Main admin styles (shared across all Floynk pages)
        wp_register_style(
            self::HANDLES['admin'],
            $this->get_asset_url( 'css/admin.css' ),
            [],
            $this->get_asset_version( 'css/admin.css' )
        );
        $this->registered_styles[] = self::HANDLES['admin'];

        // Settings page specific styles
        wp_register_style(
            self::HANDLES['admin-settings'],
            $this->get_asset_url( 'css/admin-settings.css' ),
            [ self::HANDLES['admin'] ],
            $this->get_asset_version( 'css/admin-settings.css' )
        );
        $this->registered_styles[] = self::HANDLES['admin-settings'];

        // Product edit page styles
        wp_register_style(
            self::HANDLES['admin-product'],
            $this->get_asset_url( 'css/admin-product.css' ),
            [],
            $this->get_asset_version( 'css/admin-product.css' )
        );
        $this->registered_styles[] = self::HANDLES['admin-product'];

        // WooCommerce integration styles
        wp_register_style(
            self::HANDLES['admin-wc'],
            $this->get_asset_url( 'css/admin-wc.css' ),
            [],
            $this->get_asset_version( 'css/admin-wc.css' )
        );
        $this->registered_styles[] = self::HANDLES['admin-wc'];

        // Repricer styles (product list columns + metabox)
        wp_register_style(
            self::HANDLES['repricer'],
            $this->get_asset_url( 'css/repricer.css' ),
            [],
            $this->get_asset_version( 'css/repricer.css' )
        );
        $this->registered_styles[] = self::HANDLES['repricer'];

        // Bol.com admin tab styles
        wp_register_style(
            self::HANDLES['admin-bolcom'],
            $this->get_asset_url( 'css/admin-bolcom.css' ),
            [ self::HANDLES['admin'] ],
            $this->get_asset_version( 'css/admin-bolcom.css' )
        );
        $this->registered_styles[] = self::HANDLES['admin-bolcom'];

        /**
         * Filter the registered admin styles.
         *
         * @since 1.0.0
         * @param array $styles Array of registered style handles.
         */
        $this->registered_styles = apply_filters( 'floynk_registered_admin_styles', $this->registered_styles );
    }

    /**
     * Register all admin scripts.
     *
     * @since 1.0.0
     */
    private function register_scripts(): void {
        // Admin notices script (loaded globally for dismiss handling)
        wp_register_script(
            self::HANDLES['admin-notices'],
            $this->get_asset_url( 'js/admin-notices.js' ),
            [ 'jquery' ],
            $this->get_asset_version( 'js/admin-notices.js' ),
            true // Load in footer
        );
        $this->registered_scripts[] = self::HANDLES['admin-notices'];

        // Shared account deletion script (Settings + onboarding recovery).
        wp_register_script(
            self::HANDLES['admin-account-deletion'],
            $this->get_asset_url( 'js/admin-account-deletion.js' ),
            [ 'jquery' ],
            $this->get_asset_version( 'js/admin-account-deletion.js' ),
            true
        );
        $this->registered_scripts[] = self::HANDLES['admin-account-deletion'];

        // Settings page script
        wp_register_script(
            self::HANDLES['admin-settings'],
            $this->get_asset_url( 'js/admin-settings.js' ),
            [ 'jquery', self::HANDLES['admin-account-deletion'] ],
            $this->get_asset_version( 'js/admin-settings.js' ),
            true // Load in footer
        );
        $this->registered_scripts[] = self::HANDLES['admin-settings'];

        // Product edit page script
        wp_register_script(
            self::HANDLES['admin-product'],
            $this->get_asset_url( 'js/admin-product.js' ),
            [ 'jquery' ],
            $this->get_asset_version( 'js/admin-product.js' ),
            true
        );
        $this->registered_scripts[] = self::HANDLES['admin-product'];

        // WooCommerce integration script
        wp_register_script(
            self::HANDLES['admin-wc'],
            $this->get_asset_url( 'js/admin-wc.js' ),
            [ 'jquery' ],
            $this->get_asset_version( 'js/admin-wc.js' ),
            true
        );
        $this->registered_scripts[] = self::HANDLES['admin-wc'];

        // Repricer list script (product list page quick actions + bulk actions)
        wp_register_script(
            self::HANDLES['repricer-list'],
            $this->get_asset_url( 'js/repricer-list.js' ),
            [ 'jquery', 'wp-api-fetch' ],
            $this->get_asset_version( 'js/repricer-list.js' ),
            true
        );
        $this->registered_scripts[] = self::HANDLES['repricer-list'];

        // Repricer metabox script (product detail page)
        wp_register_script(
            self::HANDLES['repricer-metabox'],
            $this->get_asset_url( 'js/repricer-metabox.js' ),
            [ 'jquery', 'wp-api-fetch' ],
            $this->get_asset_version( 'js/repricer-metabox.js' ),
            true
        );
        $this->registered_scripts[] = self::HANDLES['repricer-metabox'];

        // Bol.com wizard script
        wp_register_script(
            self::HANDLES['admin-bolcom'],
            $this->get_asset_url( 'js/admin-bolcom.js' ),
            [ 'jquery' ],
            $this->get_asset_version( 'js/admin-bolcom.js' ),
            true
        );
        $this->registered_scripts[] = self::HANDLES['admin-bolcom'];

        /**
         * Filter the registered admin scripts.
         *
         * @since 1.0.0
         * @param array $scripts Array of registered script handles.
         */
        $this->registered_scripts = apply_filters( 'floynk_registered_admin_scripts', $this->registered_scripts );
    }

    /**
     * Enqueue assets for Floynk admin pages.
     *
     * @since 1.0.0
     * @param string $hook Current admin page hook.
     */
    public function enqueue_floynk_page_assets( string $hook ): void {
        // Check if we're on a Floynk page
        if ( ! $this->is_floynk_page() ) {
            return;
        }

        // Enqueue main admin styles (always on Floynk pages)
        wp_enqueue_style( self::HANDLES['admin'] );

        // Enqueue admin notices script for dismiss handling
        $this->enqueue_notices_assets();

        // Get current page slug
        $page_slug = $this->get_current_page();

        // Page-specific assets — Settings and Repricer tabs within the Floynk
        // page both load the same admin-settings bundle (it contains the
        // connection-test, disconnect, and purchase-price-source handlers).
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $current_tab = isset( $_GET['tab'] ) ? sanitize_text_field( wp_unslash( $_GET['tab'] ) ) : '';
        if ( 'floynk' === $page_slug && in_array( $current_tab, [ 'settings', 'repricer' ], true ) ) {
            $this->enqueue_settings_assets();
        }

        // Bol.com tab assets
        if ( 'floynk' === $page_slug && 'bolcom' === $current_tab ) {
            $this->enqueue_bolcom_assets();
        }

        /**
         * Fires when enqueuing Floynk page assets.
         *
         * @since 1.0.0
         * @param string $hook      Current admin page hook.
         * @param string $page_slug Current Floynk page slug.
         */
        do_action( 'floynk_enqueue_page_assets', $hook, $page_slug );
    }

    /**
     * Enqueue assets for settings page.
     *
     * @since 1.0.0
     */
    public function enqueue_settings_assets(): void {
        wp_enqueue_style( self::HANDLES['admin-settings'] );
        wp_enqueue_script( self::HANDLES['admin-account-deletion'] );
        wp_enqueue_script( self::HANDLES['admin-settings'] );

        wp_localize_script(
            self::HANDLES['admin-account-deletion'],
            'floynkAccountDeletion',
            AccountDeletionI18n::get_script_localization()
        );

        // Localize settings script with AJAX data
        $this->localize_settings_script();
    }

    /**
     * Enqueue assets for the Bol.com admin tab.
     *
     * @since 1.0.1
     */
    public function enqueue_bolcom_assets(): void {
        wp_enqueue_style( self::HANDLES['admin-bolcom'] );
        wp_enqueue_script( self::HANDLES['admin-bolcom'] );

        wp_localize_script(
            self::HANDLES['admin-bolcom'],
            'floynkBolcom',
            [
                'ajaxUrl' => admin_url( 'admin-ajax.php' ),
                'nonce'   => wp_create_nonce( 'floynk_bolcom_nonce' ),
                'i18n'    => [
                    'enterBoth'    => __( 'Please enter both Client ID and Client Secret.', 'floynk-for-woocommerce' ),
                    'verifying'    => __( 'Verifying...', 'floynk-for-woocommerce' ),
                    'verified'     => __( 'Credentials verified!', 'floynk-for-woocommerce' ),
                    'verify'       => __( 'Verify Credentials', 'floynk-for-woocommerce' ),
                    'verifyFailed' => __( 'Verification failed.', 'floynk-for-woocommerce' ),
                    'networkError' => __( 'Network error. Please try again.', 'floynk-for-woocommerce' ),
                    'enterName'    => __( 'Please enter an account name.', 'floynk-for-woocommerce' ),
                    'saving'       => __( 'Saving...', 'floynk-for-woocommerce' ),
                    'saved'        => __( 'Account saved successfully!', 'floynk-for-woocommerce' ),
                    'save'         => __( 'Save Account', 'floynk-for-woocommerce' ),
                    'saveFailed'   => __( 'Failed to save account.', 'floynk-for-woocommerce' ),
                    'confirmDelete' => __( 'Are you sure you want to delete the Bol.com account', 'floynk-for-woocommerce' ),
                    'deleting'     => __( 'Deleting...', 'floynk-for-woocommerce' ),
                    'del'          => __( 'Delete', 'floynk-for-woocommerce' ),
                    'deleteFailed' => __( 'Failed to delete account.', 'floynk-for-woocommerce' ),
                    'refreshNow'       => __( 'Refresh offers now', 'floynk-for-woocommerce' ),
                    'refreshing'       => __( 'Refreshing...', 'floynk-for-woocommerce' ),
                    'refreshStarting'  => __( 'Starting refresh...', 'floynk-for-woocommerce' ),
                    'refreshProgress'  => __( 'Imported {processed} of {total} offers...', 'floynk-for-woocommerce' ),
                    'refreshComplete'  => __( 'Successfully refreshed {total} offers.', 'floynk-for-woocommerce' ),
                    'refreshFailed'    => __( 'Refresh failed. Please try again.', 'floynk-for-woocommerce' ),
                    'retryRefresh'     => __( 'Retry refresh', 'floynk-for-woocommerce' ),
                ],
            ]
        );
    }

    /**
     * Enqueue assets for WooCommerce pages.
     *
     * @since 1.0.0
     * @param string $hook Current admin page hook.
     */
    public function enqueue_woocommerce_assets( string $hook ): void {
        // Product list page
        if ( 'edit.php' === $hook ) {
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            $post_type = isset( $_GET['post_type'] ) ? sanitize_key( wp_unslash( $_GET['post_type'] ) ) : '';
            if ( 'product' === $post_type ) {
                wp_enqueue_style( self::HANDLES['admin-wc'] );
                wp_enqueue_script( self::HANDLES['admin-wc'] );

                // Repricer column assets
                wp_enqueue_style( self::HANDLES['repricer'] );
                wp_enqueue_script( self::HANDLES['repricer-list'] );
                $this->localize_repricer_script( self::HANDLES['repricer-list'] );
            }
        }

        // Product edit page
        if ( 'post.php' === $hook || 'post-new.php' === $hook ) {
            global $post;
            if ( $post && 'product' === $post->post_type ) {
                wp_enqueue_style( self::HANDLES['admin-product'] );
                wp_enqueue_script( self::HANDLES['admin-product'] );
                $this->localize_product_script();

                // Repricer metabox assets
                wp_enqueue_style( self::HANDLES['repricer'] );
                wp_enqueue_script( self::HANDLES['repricer-metabox'] );
                $this->localize_repricer_script( self::HANDLES['repricer-metabox'] );
            }
        }

        /**
         * Fires when enqueuing WooCommerce page assets.
         *
         * @since 1.0.0
         * @param string $hook Current admin page hook.
         */
        do_action( 'floynk_enqueue_woocommerce_assets', $hook );
    }

    /**
     * Localize settings script with AJAX data and translations.
     *
     * @since 1.0.0
     */
    public function localize_settings_script(): void {
        $data = $this->get_settings_localization_data();

        wp_localize_script(
            self::HANDLES['admin-settings'],
            'floynkSettings',
            $data
        );

        /**
         * Fires after settings script is localized.
         *
         * @since 1.0.0
         * @param array $data Localization data.
         */
        do_action( 'floynk_settings_script_localized', $data );
    }

    /**
     * Enqueue admin notices assets.
     *
     * Should be called on admin pages where Floynk notices may appear.
     *
     * @since 1.0.0
     */
    public function enqueue_notices_assets(): void {
        wp_enqueue_script( self::HANDLES['admin-notices'] );
        $this->localize_notices_script();
    }

    /**
     * Localize admin notices script with AJAX data.
     *
     * @since 1.0.0
     */
    public function localize_notices_script(): void {
        $data = [
            'ajaxUrl' => admin_url( 'admin-ajax.php' ),
            'nonce'   => wp_create_nonce( 'floynk_notices_nonce' ),
            'debug'   => defined( 'FLOYNK_DEBUG' ) && FLOYNK_DEBUG,
        ];

        /**
         * Filter the notices localization data.
         *
         * @since 1.0.0
         * @param array $data Localization data.
         */
        $data = apply_filters( 'floynk_notices_localization_data', $data );

        wp_localize_script(
            self::HANDLES['admin-notices'],
            'floynkNotices',
            $data
        );
    }

    /**
     * Get localization data for settings script.
     *
     * @since 1.0.0
     * @return array Localization data.
     */
    public function get_settings_localization_data(): array {
        $data = [
            'ajaxUrl'  => admin_url( 'admin-ajax.php' ),
            'restUrl'  => rest_url( FLOYNK_REST_NAMESPACE . '/' ),
            'nonce'    => wp_create_nonce( 'floynk_settings_nonce' ),
            'restNonce' => wp_create_nonce( 'wp_rest' ),
            'i18n'     => $this->get_settings_translations(),
            'config'   => [
                'debug'       => defined( 'FLOYNK_DEBUG' ) && FLOYNK_DEBUG,
                'environment' => defined( 'FLOYNK_ENVIRONMENT' ) ? FLOYNK_ENVIRONMENT : 'production',
            ],
        ];

        /**
         * Filter the settings localization data.
         *
         * @since 1.0.0
         * @param array $data Localization data.
         */
        return apply_filters( 'floynk_settings_localization_data', $data );
    }

    /**
     * Get translations for settings script.
     *
     * @since 1.0.0
     * @return array Translation strings.
     */
    private function get_settings_translations(): array {
        return [
            // Connection testing
            'testing'            => __( 'Testing connection...', 'floynk-for-woocommerce' ),
            'success'            => __( 'Connection successful!', 'floynk-for-woocommerce' ),
            'error'              => __( 'Connection failed', 'floynk-for-woocommerce' ),
            'enterKey'           => __( 'Please enter an API key first', 'floynk-for-woocommerce' ),
            'troubleshooting'    => __( 'Troubleshooting:', 'floynk-for-woocommerce' ),
            'warnings'           => __( 'Warnings:', 'floynk-for-woocommerce' ),
            'connectionDetails'  => __( 'Connection Details:', 'floynk-for-woocommerce' ),
            'checkConnection'    => __( 'Check your internet connection.', 'floynk-for-woocommerce' ),
            'tryAgain'           => __( 'Try again in a few moments.', 'floynk-for-woocommerce' ),

            // Connection status widget
            'connected'              => __( 'Connected', 'floynk-for-woocommerce' ),
            'connectedWithWarnings'  => __( 'Connected (with warnings)', 'floynk-for-woocommerce' ),
            'disconnected'           => __( 'Disconnected', 'floynk-for-woocommerce' ),
            'unknown'                => __( 'Unknown', 'floynk-for-woocommerce' ),
            'errorCode'              => __( 'Error Code:', 'floynk-for-woocommerce' ),
            'justNow'                => __( 'Just now', 'floynk-for-woocommerce' ),
            'minuteAgo'              => __( 'minute ago', 'floynk-for-woocommerce' ),
            'minutesAgo'             => __( 'minutes ago', 'floynk-for-woocommerce' ),
            'hourAgo'                => __( 'hour ago', 'floynk-for-woocommerce' ),
            'hoursAgo'               => __( 'hours ago', 'floynk-for-woocommerce' ),
            'lastChecked'            => __( 'Last checked:', 'floynk-for-woocommerce' ),
            'connectionCheckFailed'  => __( 'Failed to check connection status', 'floynk-for-woocommerce' ),

            // Free registration
            'registering'        => __( 'Creating free account...', 'floynk-for-woocommerce' ),
            'registrationError'  => __( 'Failed to create free account', 'floynk-for-woocommerce' ),
            'freeTierLimits'     => __( 'Free Tier Limits:', 'floynk-for-woocommerce' ),
            'maxProducts'        => __( 'Max Products', 'floynk-for-woocommerce' ),
            'syncInterval'       => __( 'Sync Interval', 'floynk-for-woocommerce' ),
            'minutes'            => __( 'minutes', 'floynk-for-woocommerce' ),
            'reloadPage'         => __( 'Account created! Would you like to reload the page to see your updated connection status?', 'floynk-for-woocommerce' ),

            // Settings
            'saving'              => __( 'Saving...', 'floynk-for-woocommerce' ),
            'saved'               => __( 'Settings saved.', 'floynk-for-woocommerce' ),
            'saveError'           => __( 'Failed to save settings.', 'floynk-for-woocommerce' ),
            'confirmDisconnect'   => __( 'Disconnect only removes the API key from WordPress. Your Floynk account will remain on Floynk servers. Continue?', 'floynk-for-woocommerce' ),
            'disconnect'          => __( 'Disconnect (remove API key from WordPress only)', 'floynk-for-woocommerce' ),
            'disconnecting'       => __( 'Disconnecting...', 'floynk-for-woocommerce' ),
        ];
    }

    /**
     * Localize WooCommerce integration script.
     *
     * @since 1.0.0
     */
    public function localize_wc_script(): void {
        $data = $this->get_wc_localization_data();

        wp_localize_script(
            self::HANDLES['admin-wc'],
            'floynkWC',
            $data
        );
    }

    /**
     * Get localization data for WooCommerce script.
     *
     * @since 1.0.0
     * @return array Localization data.
     */
    public function get_wc_localization_data(): array {
        $data = [
            'ajaxUrl'   => admin_url( 'admin-ajax.php' ),
            'restUrl'   => rest_url( FLOYNK_REST_NAMESPACE . '/' ),
            'nonce'     => wp_create_nonce( 'floynk-wc-admin' ),
            'restNonce' => wp_create_nonce( 'wp_rest' ),
            'i18n'      => $this->get_wc_translations(),
            'endpoints' => [
                'sync'       => rest_url( FLOYNK_REST_NAMESPACE . '/products/sync' ),
                'bulkSync'   => rest_url( FLOYNK_REST_NAMESPACE . '/products/bulk-sync' ),
                'status'     => rest_url( FLOYNK_REST_NAMESPACE . '/products/status' ),
            ],
        ];

        /**
         * Filter the WooCommerce localization data.
         *
         * @since 1.0.0
         * @param array $data Localization data.
         */
        return apply_filters( 'floynk_wc_localization_data', $data );
    }

    /**
     * Get translations for WooCommerce script.
     *
     * @since 1.0.0
     * @return array Translation strings.
     */
    private function get_wc_translations(): array {
        return [
            'syncing'            => __( 'Syncing...', 'floynk-for-woocommerce' ),
            'syncComplete'       => __( 'Sync complete!', 'floynk-for-woocommerce' ),
            'syncSuccess'        => __( 'Successfully synced with Floynk', 'floynk-for-woocommerce' ),
            'syncError'          => __( 'Sync failed', 'floynk-for-woocommerce' ),
            'synced'             => __( 'Synced', 'floynk-for-woocommerce' ),
            'pending'            => __( 'Pending', 'floynk-for-woocommerce' ),
            'failed'             => __( 'Failed', 'floynk-for-woocommerce' ),
            'syncTimeout'        => __( 'Sync request timed out. Please try again.', 'floynk-for-woocommerce' ),
            'orderSynced'        => __( 'Order synced successfully', 'floynk-for-woocommerce' ),
            'productSynced'      => __( 'Product synced successfully', 'floynk-for-woocommerce' ),
            'confirmBulkSync'    => __( 'Are you sure you want to sync the selected products?', 'floynk-for-woocommerce' ),
            'noProductsSelected' => __( 'Please select products to sync.', 'floynk-for-woocommerce' ),
            'syncStatus'         => __( 'Sync Status', 'floynk-for-woocommerce' ),
            'lastSynced'         => __( 'Last synced', 'floynk-for-woocommerce' ),
            'neverSynced'        => __( 'Never synced', 'floynk-for-woocommerce' ),
        ];
    }

    /**
     * Localize product edit script.
     *
     * @since 1.0.0
     */
    public function localize_product_script(): void {
        global $post;

        $data = [
            'ajaxUrl'   => admin_url( 'admin-ajax.php' ),
            'restUrl'   => rest_url( FLOYNK_REST_NAMESPACE . '/' ),
            'nonce'     => wp_create_nonce( 'floynk_product_nonce' ),
            'restNonce' => wp_create_nonce( 'wp_rest' ),
            'productId' => $post ? $post->ID : 0,
            'i18n'      => $this->get_product_translations(),
            'endpoints' => [
                'sync'    => rest_url( FLOYNK_REST_NAMESPACE . '/products/' . ( $post ? $post->ID : '' ) . '/sync' ),
                'status'  => rest_url( FLOYNK_REST_NAMESPACE . '/products/' . ( $post ? $post->ID : '' ) . '/status' ),
                'reprice' => rest_url( FLOYNK_REST_NAMESPACE . '/products/' . ( $post ? $post->ID : '' ) . '/reprice' ),
            ],
        ];

        /**
         * Filter the product localization data.
         *
         * @since 1.0.0
         * @param array $data      Localization data.
         * @param int   $productId Current product ID.
         */
        $data = apply_filters( 'floynk_product_localization_data', $data, $post ? $post->ID : 0 );

        wp_localize_script(
            self::HANDLES['admin-product'],
            'floynkProduct',
            $data
        );
    }

    /**
     * Localize repricer script with i18n strings.
     *
     * @since 1.3.0
     * @param string $handle Script handle to localize.
     */
    public function localize_repricer_script( string $handle ): void {
        wp_localize_script(
            $handle,
            'floynkRepricer',
            [
                'ajaxUrl' => admin_url( 'admin-ajax.php' ),
                'nonce'   => wp_create_nonce( 'floynk-wc-admin' ),
                'i18n' => [
                    'save'               => __( 'Update Repricer', 'floynk-for-woocommerce' ),
                    'saving'             => __( 'Saving...', 'floynk-for-woocommerce' ),
                    'saved'              => __( 'Saved!', 'floynk-for-woocommerce' ),
                    'error'              => __( 'An error occurred', 'floynk-for-woocommerce' ),
                    'huntNow'            => __( 'Hunt now', 'floynk-for-woocommerce' ),
                    'hunting'            => __( 'Hunting...', 'floynk-for-woocommerce' ),
                    'huntScheduled'      => __( 'Hunt scheduled!', 'floynk-for-woocommerce' ),
                    'toggling'           => __( 'Toggling...', 'floynk-for-woocommerce' ),
                    'activate'           => __( 'Activate', 'floynk-for-woocommerce' ),
                    'activating'         => __( 'Activating...', 'floynk-for-woocommerce' ),
                    'activationFailed'   => __( 'Activation failed. Please try again.', 'floynk-for-woocommerce' ),
                    'confirmRestore'     => __( 'Are you sure you want to restore the original price? This will deactivate the repricer.', 'floynk-for-woocommerce' ),
                    'confirmBulk'        => __( 'Are you sure you want to perform this action on the selected products?', 'floynk-for-woocommerce' ),
                    'noProductsSelected' => __( 'Please select products first.', 'floynk-for-woocommerce' ),
                    'noRepricersFound'   => __( 'No repricers found for the selected products.', 'floynk-for-woocommerce' ),
                    'bulkPartialError'   => __( 'Completed with errors.', 'floynk-for-woocommerce' ),
                    'succeeded'          => __( 'succeeded', 'floynk-for-woocommerce' ),
                ],
            ]
        );
    }

    /**
     * Get translations for product script.
     *
     * @since 1.0.0
     * @return array Translation strings.
     */
    private function get_product_translations(): array {
        return [
            'syncing'       => __( 'Syncing product...', 'floynk-for-woocommerce' ),
            'syncComplete'  => __( 'Product synced successfully!', 'floynk-for-woocommerce' ),
            'syncError'     => __( 'Failed to sync product', 'floynk-for-woocommerce' ),
            'repricing'     => __( 'Updating price...', 'floynk-for-woocommerce' ),
            'repriceComplete' => __( 'Price updated!', 'floynk-for-woocommerce' ),
            'repriceError'  => __( 'Failed to update price', 'floynk-for-woocommerce' ),
            'lastSynced'    => __( 'Last synced', 'floynk-for-woocommerce' ),
            'neverSynced'   => __( 'Never synced', 'floynk-for-woocommerce' ),
            'syncNow'       => __( 'Sync Now', 'floynk-for-woocommerce' ),
        ];
    }

    /**
     * Get full URL for an asset file.
     *
     * @since 1.0.0
     * @param string $relative_path Relative path from assets directory.
     * @return string Full URL to the asset.
     */
    public function get_asset_url( string $relative_path ): string {
        return $this->plugin_url . 'assets/' . ltrim( $relative_path, '/' );
    }

    /**
     * Get asset version for cache busting.
     *
     * In development mode, uses file modification time for immediate cache invalidation.
     * In production, uses the plugin version.
     *
     * @since 1.0.0
     * @param string $relative_path Relative path from assets directory.
     * @return string Version string.
     */
    public function get_asset_version( string $relative_path ): string {
        // Use file modification time in development for easier debugging
        if ( defined( 'FLOYNK_DEBUG' ) && FLOYNK_DEBUG ) {
            $file_path = $this->plugin_dir . 'assets/' . ltrim( $relative_path, '/' );
            if ( file_exists( $file_path ) ) {
                return (string) filemtime( $file_path );
            }
        }

        return $this->version;
    }

    /**
     * Check if we're on a Floynk admin page.
     *
     * @since 1.0.0
     * @return bool True if on a Floynk page.
     */
    public function is_floynk_page(): bool {
        $current_page = $this->get_current_page();
        return strpos( $current_page, 'floynk' ) === 0;
    }

    /**
     * Get the current admin page slug.
     *
     * @since 1.0.0
     * @return string Current page slug.
     */
    public function get_current_page(): string {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        return isset( $_GET['page'] ) ? sanitize_text_field( wp_unslash( $_GET['page'] ) ) : '';
    }

    /**
     * Get registered script handles.
     *
     * @since 1.0.0
     * @return array Array of registered script handles.
     */
    public function get_registered_scripts(): array {
        return $this->registered_scripts;
    }

    /**
     * Get registered style handles.
     *
     * @since 1.0.0
     * @return array Array of registered style handles.
     */
    public function get_registered_styles(): array {
        return $this->registered_styles;
    }

    /**
     * Check if a script is registered.
     *
     * @since 1.0.0
     * @param string $handle Script handle.
     * @return bool True if script is registered.
     */
    public function is_script_registered( string $handle ): bool {
        return in_array( $handle, $this->registered_scripts, true ) && wp_script_is( $handle, 'registered' );
    }

    /**
     * Check if a style is registered.
     *
     * @since 1.0.0
     * @param string $handle Style handle.
     * @return bool True if style is registered.
     */
    public function is_style_registered( string $handle ): bool {
        return in_array( $handle, $this->registered_styles, true ) && wp_style_is( $handle, 'registered' );
    }

    /**
     * Manually enqueue a specific script.
     *
     * @since 1.0.0
     * @param string $handle Script handle from HANDLES constant.
     * @return bool True if script was enqueued.
     */
    public function enqueue_script( string $handle ): bool {
        if ( isset( self::HANDLES[ $handle ] ) ) {
            $handle = self::HANDLES[ $handle ];
        }

        if ( wp_script_is( $handle, 'registered' ) ) {
            wp_enqueue_script( $handle );
            return true;
        }

        return false;
    }

    /**
     * Manually enqueue a specific style.
     *
     * @since 1.0.0
     * @param string $handle Style handle from HANDLES constant.
     * @return bool True if style was enqueued.
     */
    public function enqueue_style( string $handle ): bool {
        if ( isset( self::HANDLES[ $handle ] ) ) {
            $handle = self::HANDLES[ $handle ];
        }

        if ( wp_style_is( $handle, 'registered' ) ) {
            wp_enqueue_style( $handle );
            return true;
        }

        return false;
    }

}
