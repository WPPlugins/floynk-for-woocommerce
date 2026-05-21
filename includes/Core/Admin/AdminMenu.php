<?php
/**
 * Admin Menu management for Floynk plugin.
 *
 * Registers Floynk submenu under WooCommerce menu in WordPress admin.
 * Handles navigation and page routing for plugin pages.
 *
 * @package Floynk\Core\Admin
 */

namespace Floynk\Core\Admin;

use Floynk\Core\Capabilities;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * AdminMenu Class
 *
 * Centralizes WordPress admin menu registration for the Floynk plugin.
 * All plugin admin pages are registered as submenus under WooCommerce.
 *
 * Menu structure:
 * - WooCommerce
 *   - Floynk (Dashboard - main entry point)
 *   - Floynk Settings
 *
 * @since 1.0.0
 */
class AdminMenu {

    /**
     * WooCommerce parent menu slug.
     *
     * @var string
     */
    const PARENT_SLUG = 'woocommerce';

    /**
     * Main Floynk menu slug (dashboard/overview page).
     *
     * @var string
     */
    const MENU_SLUG = 'floynk';

    /**
     * Settings page slug.
     *
     * @var string
     */
    const SETTINGS_SLUG = 'floynk-settings';

    /**
     * Page hook suffix for the main Floynk page.
     *
     * @var string|false
     */
    private $main_page_hook = false;

    /**
     * Page hook suffix for the settings page.
     *
     * @var string|false
     */
    private $settings_page_hook = false;

    /**
     * Registered pages configuration.
     *
     * @var array
     */
    private $pages = [];

    /**
     * Singleton instance.
     *
     * @var AdminMenu|null
     */
    private static $instance = null;

    /**
     * Get singleton instance.
     *
     * @since 1.0.0
     * @return AdminMenu
     */
    public static function instance(): AdminMenu {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Initialize the admin menu.
     *
     * @since 1.0.0
     */
    private function __construct() {
        // Note: init_pages() is deferred until register_menus() because it
        // calls __() for page titles. Running it here would trigger
        // _load_textdomain_just_in_time warnings in WP 6.7+ since this
        // singleton is constructed on the plugins_loaded hook (before init).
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
     */
    public function __wakeup() {
        throw new \Exception( 'Cannot unserialize singleton' );
    }

    /**
     * Initialize page configurations.
     *
     * @since 1.0.0
     */
    private function init_pages(): void {
        /**
         * Filter the admin pages configuration.
         *
         * @since 1.0.0
         * @param array $pages Array of page configurations.
         */
        $this->pages = apply_filters( 'floynk_admin_pages', [
            self::MENU_SLUG => [
                'page_title' => __( 'Floynk', 'floynk-for-woocommerce' ),
                'menu_title' => __( 'Floynk', 'floynk-for-woocommerce' ),
                'capability' => Capabilities::MANAGE_SETTINGS,
                'callback'   => [ $this, 'render_dashboard_page' ],
                'position'   => 55,
                'is_main'    => true,
            ],
        ] );
    }

    /**
     * Initialize WordPress hooks.
     *
     * @since 1.0.0
     */
    private function init_hooks(): void {
        add_action( 'admin_menu', [ $this, 'register_menus' ], 20 );
        add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_admin_assets' ] );
        add_filter( 'admin_body_class', [ $this, 'add_body_class' ] );
    }

    /**
     * Register admin menu items under WooCommerce.
     *
     * @since 1.0.0
     */
    public function register_menus(): void {
        // Ensure WooCommerce is active
        if ( ! $this->is_woocommerce_admin_active() ) {
            return;
        }

        // Populate pages lazily — deferred from __construct because the
        // page/menu titles are translated strings.
        if ( empty( $this->pages ) ) {
            $this->init_pages();
        }

        // Register main Floynk menu as first submenu
        $main_page = $this->pages[ self::MENU_SLUG ] ?? null;
        if ( $main_page ) {
            $this->main_page_hook = add_submenu_page(
                self::PARENT_SLUG,
                $main_page['page_title'],
                $main_page['menu_title'],
                $main_page['capability'],
                self::MENU_SLUG,
                $main_page['callback']
            );
        }

        /**
         * Fires after Floynk admin menus are registered.
         *
         * @since 1.0.0
         * @param AdminMenu $this AdminMenu instance.
         */
        do_action( 'floynk_admin_menus_registered', $this );
    }

    /**
     * Check if WooCommerce admin menu is available.
     *
     * @since 1.0.0
     * @return bool True if WooCommerce admin is active.
     */
    private function is_woocommerce_admin_active(): bool {
        // Check if WooCommerce functions are available
        if ( ! function_exists( 'wc_get_screen_ids' ) ) {
            return false;
        }

        return true;
    }

    /**
     * Render the main dashboard page.
     *
     * @since 1.0.0
     */
    public function render_dashboard_page(): void {
        // Check permissions
        if ( ! Capabilities::can_manage_settings() ) {
            wp_die(
                esc_html__( 'You do not have permission to access this page.', 'floynk-for-woocommerce' ),
                esc_html__( 'Permission Denied', 'floynk-for-woocommerce' ),
                [ 'response' => 403, 'back_link' => true ]
            );
        }

        $current_tab = $this->get_current_tab();

        ?>
        <div class="wrap floynk-admin-wrap">
            <h1 class="wp-heading-inline"><?php esc_html_e( 'Floynk', 'floynk-for-woocommerce' ); ?></h1>

            <?php $this->render_navigation_tabs(); ?>

            <div class="floynk-admin-content">
                <?php
                if ( $current_tab === 'settings' ) {
                    $settings = new Settings();
                    $settings->render_settings_page();
                } elseif ( $current_tab === 'repricer' ) {
                    $settings = new Settings();
                    $settings->render_repricer_tab();
                } elseif ( $current_tab === 'bolcom' ) {
                    $this->render_bolcom_page();
                } else {
                    /**
                     * Fires when rendering the dashboard page content.
                     *
                     * @since 1.0.0
                     * @param string $current_tab Current active tab.
                     */
                    do_action( 'floynk_dashboard_content', $current_tab );

                    if ( ! has_action( 'floynk_dashboard_content' ) ) {
                        $this->render_default_dashboard();
                    }
                }
                ?>
            </div>
        </div>
        <?php
    }

    /**
     * Render navigation tabs for Floynk admin pages.
     *
     * @since 1.0.0
     */
    public function render_navigation_tabs(): void {
        $current_tab = $this->get_current_tab();

        $tabs = [
            'overview' => [
                'label' => __( 'Dashboard', 'floynk-for-woocommerce' ),
                'url'   => admin_url( 'admin.php?page=' . self::MENU_SLUG ),
            ],
            'settings' => [
                'label' => __( 'Settings', 'floynk-for-woocommerce' ),
                'url'   => admin_url( 'admin.php?page=' . self::MENU_SLUG . '&tab=settings' ),
            ],
            'repricer' => [
                'label' => __( 'Repricer', 'floynk-for-woocommerce' ),
                'url'   => admin_url( 'admin.php?page=' . self::MENU_SLUG . '&tab=repricer' ),
            ],
            'bolcom' => [
                'label' => __( 'Bol.com', 'floynk-for-woocommerce' ),
                'url'   => admin_url( 'admin.php?page=' . self::MENU_SLUG . '&tab=bolcom' ),
            ],
        ];

        /**
         * Filter the navigation tabs.
         *
         * @since 1.0.0
         * @param array  $tabs        Navigation tabs.
         * @param string $current_tab Current active tab.
         */
        $tabs = apply_filters( 'floynk_admin_tabs', $tabs, $current_tab );

        ?>
        <nav class="nav-tab-wrapper floynk-nav-tabs">
            <?php foreach ( $tabs as $slug => $tab ) : ?>
                <a href="<?php echo esc_url( $tab['url'] ); ?>"
                   class="nav-tab <?php echo esc_attr( $current_tab === $slug ? 'nav-tab-active' : '' ); ?>">
                    <?php echo esc_html( $tab['label'] ); ?>
                </a>
            <?php endforeach; ?>
        </nav>
        <?php
    }

    /**
     * Render default dashboard content.
     *
     * Shows connection status, quick stats, and action buttons.
     *
     * @since 1.0.0
     */
    private function render_default_dashboard(): void {
        $connection_status = get_option( 'floynk_connection_status', [ 'status' => 'unknown' ] );
        $is_connected = isset( $connection_status['status'] ) && $connection_status['status'] === 'success';

        ?>
        <div class="floynk-dashboard">
            <!-- Connection Status Card -->
            <div class="floynk-card floynk-connection-status">
                <h2><?php esc_html_e( 'Connection Status', 'floynk-for-woocommerce' ); ?></h2>
                <div class="floynk-status-indicator <?php echo esc_attr( $is_connected ? 'status-connected' : 'status-disconnected' ); ?>">
                    <span class="dashicons <?php echo esc_attr( $is_connected ? 'dashicons-yes-alt' : 'dashicons-dismiss' ); ?>"></span>
                    <?php
                    if ( $is_connected ) {
                        esc_html_e( 'Connected', 'floynk-for-woocommerce' );
                    } else {
                        esc_html_e( 'Not Connected', 'floynk-for-woocommerce' );
                    }
                    ?>
                </div>
                <?php if ( ! $is_connected ) : ?>
                    <p class="description">
                        <?php
                        printf(
                            wp_kses(
                                /* translators: %s: Settings page URL */
                                __( 'Connect your store to Floynk to enable product syncing and repricing. <a href="%s">Go to Settings</a>', 'floynk-for-woocommerce' ),
                                [ 'a' => [ 'href' => [] ] ]
                            ),
                            esc_url( admin_url( 'admin.php?page=' . self::MENU_SLUG . '&tab=settings' ) )
                        );
                        ?>
                    </p>
                <?php endif; ?>
            </div>

            <!-- Quick Actions Card -->
            <div class="floynk-card floynk-quick-actions">
                <h2><?php esc_html_e( 'Quick Actions', 'floynk-for-woocommerce' ); ?></h2>
                <div class="floynk-actions-grid">
                    <a href="<?php echo esc_url( admin_url( 'edit.php?post_type=product' ) ); ?>" class="button button-secondary">
                        <span class="dashicons dashicons-products"></span>
                        <?php esc_html_e( 'Manage Products', 'floynk-for-woocommerce' ); ?>
                    </a>
                    <a href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::MENU_SLUG . '&tab=settings' ) ); ?>" class="button button-secondary">
                        <span class="dashicons dashicons-admin-settings"></span>
                        <?php esc_html_e( 'Plugin Settings', 'floynk-for-woocommerce' ); ?>
                    </a>
                </div>
            </div>

            <!-- Getting Started Card (shown when not connected) -->
            <?php if ( ! $is_connected ) : ?>
            <div class="floynk-card floynk-getting-started">
                <h2><?php esc_html_e( 'Getting Started', 'floynk-for-woocommerce' ); ?></h2>
                <ol class="floynk-steps">
                    <li>
                        <strong><?php esc_html_e( 'Connect to Floynk', 'floynk-for-woocommerce' ); ?></strong>
                        <p><?php esc_html_e( 'Get a free API key or create a Floynk account to start syncing your products.', 'floynk-for-woocommerce' ); ?></p>
                    </li>
                    <li>
                        <strong><?php esc_html_e( 'Configure Settings', 'floynk-for-woocommerce' ); ?></strong>
                        <p><?php esc_html_e( 'Set up your repricing defaults and sync preferences.', 'floynk-for-woocommerce' ); ?></p>
                    </li>
                    <li>
                        <strong><?php esc_html_e( 'Sync Your Products', 'floynk-for-woocommerce' ); ?></strong>
                        <p><?php esc_html_e( 'Start syncing products to enable automated repricing.', 'floynk-for-woocommerce' ); ?></p>
                    </li>
                </ol>
                <a href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::MENU_SLUG . '&tab=settings' ) ); ?>" class="button button-primary">
                    <?php esc_html_e( 'Get Started', 'floynk-for-woocommerce' ); ?>
                </a>
            </div>
            <?php endif; ?>
        </div>

        <?php
    }

    /**
     * Render the Bol.com page content.
     *
     * @since 1.2.0
     */
    private function render_bolcom_page(): void {
        $bolcom_page = new BolComPage();
        $bolcom_page->render();
    }

    /**
     * Get the current page slug.
     *
     * @since 1.0.0
     * @return string Current page slug.
     */
    public function get_current_page(): string {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only operation
        return isset( $_GET['page'] ) ? sanitize_text_field( wp_unslash( $_GET['page'] ) ) : '';
    }

    /**
     * Get the current tab within a page.
     *
     * @since 1.0.0
     * @return string Current tab slug.
     */
    public function get_current_tab(): string {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only operation
        return isset( $_GET['tab'] ) ? sanitize_text_field( wp_unslash( $_GET['tab'] ) ) : 'overview';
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
     * Enqueue admin assets for Floynk pages.
     *
     * This method is now a compatibility shim. Asset management is handled
     * by the AdminAssets class for centralized control.
     *
     * @since 1.0.0
     * @param string $hook Current admin page hook.
     */
    public function enqueue_admin_assets( string $hook ): void {
        // Asset management is now handled by AdminAssets class
        // This method remains for backward compatibility with any code
        // that may be calling it directly or hooking into its actions.

        if ( ! $this->is_floynk_page() ) {
            return;
        }

        /**
         * Fires when enqueuing Floynk admin assets.
         *
         * @since 1.0.0
         * @deprecated 1.1.0 Use 'floynk_enqueue_page_assets' instead.
         * @param string $hook Current admin page hook.
         */
        do_action( 'floynk_admin_enqueue_assets', $hook );
    }

    /**
     * Add body class for Floynk admin pages.
     *
     * @since 1.0.0
     * @param string $classes Existing body classes.
     * @return string Modified body classes.
     */
    public function add_body_class( string $classes ): string {
        if ( $this->is_floynk_page() ) {
            $classes .= ' floynk-admin-page';
        }
        return $classes;
    }

    /**
     * Get the main menu page hook.
     *
     * @since 1.0.0
     * @return string|false Page hook suffix or false.
     */
    public function get_main_page_hook() {
        return $this->main_page_hook;
    }

    /**
     * Get the settings page hook.
     *
     * @since 1.0.0
     * @return string|false Page hook suffix or false.
     */
    public function get_settings_page_hook() {
        return $this->settings_page_hook;
    }

    /**
     * Get admin page URL.
     *
     * @since 1.0.0
     * @param string $page_slug Page slug (use class constants).
     * @param array  $args      Additional query arguments.
     * @return string Admin page URL.
     */
    public static function get_page_url( string $page_slug, array $args = [] ): string {
        $args['page'] = $page_slug;
        return add_query_arg( $args, admin_url( 'admin.php' ) );
    }

    /**
     * Get dashboard page URL.
     *
     * @since 1.0.0
     * @return string Dashboard URL.
     */
    public static function get_dashboard_url(): string {
        return self::get_page_url( self::MENU_SLUG );
    }

    /**
     * Get settings page URL.
     *
     * @since 1.0.0
     * @return string Settings URL.
     */
    public static function get_settings_url(): string {
        return self::get_page_url( self::MENU_SLUG, [ 'tab' => 'settings' ] );
    }
}
