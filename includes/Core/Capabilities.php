<?php
/**
 * Capabilities management for Floynk plugin.
 *
 * Provides centralized capability checking and permission validation
 * throughout the plugin using WordPress and WooCommerce capabilities.
 *
 * @package Floynk\Core
 */

namespace Floynk\Core;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Capabilities Class
 *
 * Handles permission validation using WordPress capabilities.
 * Uses WooCommerce capabilities where applicable for proper integration.
 *
 * WordPress Capability Hierarchy (relevant to this plugin):
 * - manage_options: Administrator-level, full site control
 * - manage_woocommerce: WooCommerce administrator, full WC control
 * - edit_products: Can edit products (Shop Manager level)
 * - edit_shop_orders: Can edit orders (Shop Manager level)
 * - view_woocommerce_reports: Can view WC reports
 *
 * @since 1.0.0
 */
class Capabilities {

    /**
     * Capability for managing plugin settings.
     * Requires full WooCommerce management permissions.
     *
     * @var string
     */
    const MANAGE_SETTINGS = 'manage_woocommerce';

    /**
     * Capability for managing products (CRUD operations).
     * Uses WooCommerce's product editing capability.
     *
     * @var string
     */
    const MANAGE_PRODUCTS = 'edit_products';

    /**
     * Capability for managing orders (CRUD operations).
     * Uses WooCommerce's order editing capability.
     *
     * @var string
     */
    const MANAGE_ORDERS = 'edit_shop_orders';

    /**
     * Capability for viewing sync status and reports.
     * Uses WooCommerce's reporting capability.
     *
     * @var string
     */
    const VIEW_REPORTS = 'view_woocommerce_reports';

    /**
     * Capability for full plugin administration.
     * Falls back to WordPress admin capability.
     *
     * @var string
     */
    const FULL_ACCESS = 'manage_options';

    /**
     * Check if the current user can manage plugin settings.
     *
     * This includes:
     * - Viewing and modifying Floynk settings
     * - Managing API connections
     * - Setting global repricer defaults
     *
     * @since 1.0.0
     * @return bool True if user has permission.
     */
    public static function can_manage_settings(): bool {
        return current_user_can( self::MANAGE_SETTINGS );
    }

    /**
     * Check if the current user can manage products.
     *
     * This includes:
     * - Syncing products with Floynk
     * - Viewing product sync status
     * - Setting product-specific repricer settings
     * - CRUD operations on products via REST API
     *
     * @since 1.0.0
     * @return bool True if user has permission.
     */
    public static function can_manage_products(): bool {
        return current_user_can( self::MANAGE_PRODUCTS );
    }

    /**
     * Check if the current user can manage a specific product.
     *
     * @since 1.0.0
     * @param int $product_id The product post ID.
     * @return bool True if user has permission.
     */
    public static function can_manage_product( int $product_id ): bool {
        return current_user_can( 'edit_post', $product_id );
    }

    /**
     * Check if the current user can manage orders.
     *
     * This includes:
     * - Syncing orders with Floynk
     * - Viewing order sync status
     * - CRUD operations on orders via REST API
     *
     * @since 1.0.0
     * @return bool True if user has permission.
     */
    public static function can_manage_orders(): bool {
        return current_user_can( self::MANAGE_ORDERS );
    }

    /**
     * Check if the current user can manage a specific order.
     *
     * @since 1.0.0
     * @param int $order_id The order ID.
     * @return bool True if user has permission.
     */
    public static function can_manage_order( int $order_id ): bool {
        // For HPOS compatibility, check the order capability
        if ( function_exists( 'wc_get_order' ) ) {
            $order = wc_get_order( $order_id );
            if ( $order ) {
                // Check if user can edit this specific order
                return current_user_can( 'edit_shop_order', $order_id );
            }
        }
        // Fallback to post-based check
        return current_user_can( 'edit_post', $order_id );
    }

    /**
     * Check if the current user can view reports and sync status.
     *
     * This includes:
     * - Viewing sync status columns
     * - Viewing sync history
     * - Viewing product/order Floynk status
     *
     * @since 1.0.0
     * @return bool True if user has permission.
     */
    public static function can_view_reports(): bool {
        return current_user_can( self::VIEW_REPORTS );
    }

    /**
     * Check if the current user has full access to the plugin.
     *
     * This is typically reserved for:
     * - Uninstallation operations
     * - Critical settings changes
     * - Debug operations
     *
     * @since 1.0.0
     * @return bool True if user has full access.
     */
    public static function has_full_access(): bool {
        return current_user_can( self::FULL_ACCESS );
    }

    /**
     * Get all available Floynk capabilities.
     *
     * Useful for documentation and debugging.
     *
     * @since 1.0.0
     * @return array Array of capability constants.
     */
    public static function get_all_capabilities(): array {
        return [
            'manage_settings' => self::MANAGE_SETTINGS,
            'manage_products' => self::MANAGE_PRODUCTS,
            'manage_orders'   => self::MANAGE_ORDERS,
            'view_reports'    => self::VIEW_REPORTS,
            'full_access'     => self::FULL_ACCESS,
        ];
    }

    /**
     * Check if a user has a specific capability for REST API requests.
     *
     * Returns a boolean for success or a WP_Error for failure,
     * suitable for use as a permission_callback in REST routes.
     *
     * @since 1.0.0
     * @param string $capability The capability to check.
     * @param string $error_message Optional custom error message.
     * @return bool|\WP_Error True if authorized, WP_Error otherwise.
     */
    public static function check_rest_permission( string $capability, string $error_message = '' ): bool|\WP_Error {
        if ( current_user_can( $capability ) ) {
            return true;
        }

        if ( empty( $error_message ) ) {
            $error_message = __( 'You do not have permission to perform this action.', 'floynk-for-woocommerce' );
        }

        return new \WP_Error(
            'rest_forbidden',
            $error_message,
            [ 'status' => rest_authorization_required_code() ]
        );
    }

    /**
     * Check permission for managing settings in REST API context.
     *
     * @since 1.0.0
     * @return bool|\WP_Error True if authorized, WP_Error otherwise.
     */
    public static function check_settings_permission(): bool|\WP_Error {
        return self::check_rest_permission(
            self::MANAGE_SETTINGS,
            __( 'You do not have permission to manage Floynk settings.', 'floynk-for-woocommerce' )
        );
    }

    /**
     * Check permission for managing products in REST API context.
     *
     * @since 1.0.0
     * @return bool|\WP_Error True if authorized, WP_Error otherwise.
     */
    public static function check_products_permission(): bool|\WP_Error {
        return self::check_rest_permission(
            self::MANAGE_PRODUCTS,
            __( 'You do not have permission to manage products.', 'floynk-for-woocommerce' )
        );
    }

    /**
     * Check permission for managing orders in REST API context.
     *
     * @since 1.0.0
     * @return bool|\WP_Error True if authorized, WP_Error otherwise.
     */
    public static function check_orders_permission(): bool|\WP_Error {
        return self::check_rest_permission(
            self::MANAGE_ORDERS,
            __( 'You do not have permission to manage orders.', 'floynk-for-woocommerce' )
        );
    }

    /**
     * Verify a nonce and check if user is logged in.
     *
     * Combines nonce verification with user authentication check.
     *
     * @since 1.0.0
     * @param string $nonce The nonce value to verify.
     * @param string $action The nonce action name.
     * @return bool True if nonce is valid and user is logged in.
     */
    public static function verify_nonce( string $nonce, string $action ): bool {
        if ( ! is_user_logged_in() ) {
            return false;
        }

        return (bool) wp_verify_nonce( $nonce, $action );
    }

    /**
     * Verify an AJAX request nonce and capability.
     *
     * Use this for AJAX handlers to verify both nonce and permissions.
     * Sends JSON error response if verification fails.
     *
     * @since 1.0.0
     * @param string $nonce_action The nonce action name.
     * @param string $nonce_key The key in $_REQUEST containing the nonce.
     * @param string $capability The capability to check.
     * @return bool True if verification passes, false if failed (after sending error).
     */
    public static function verify_ajax_request( string $nonce_action, string $nonce_key, string $capability ): bool {
        // Check nonce
        if ( ! check_ajax_referer( $nonce_action, $nonce_key, false ) ) {
            wp_send_json_error(
                [ 'message' => __( 'Security verification failed. Please refresh the page and try again.', 'floynk-for-woocommerce' ) ],
                403
            );
            return false;
        }

        // Check capability
        if ( ! current_user_can( $capability ) ) {
            wp_send_json_error(
                [ 'message' => __( 'You do not have permission to perform this action.', 'floynk-for-woocommerce' ) ],
                403
            );
            return false;
        }

        return true;
    }

    /**
     * Get human-readable capability description.
     *
     * Useful for admin notices and error messages.
     *
     * @since 1.0.0
     * @param string $capability The capability constant.
     * @return string Human-readable description.
     */
    public static function get_capability_label( string $capability ): string {
        $labels = [
            self::MANAGE_SETTINGS => __( 'Manage WooCommerce Settings', 'floynk-for-woocommerce' ),
            self::MANAGE_PRODUCTS => __( 'Edit Products', 'floynk-for-woocommerce' ),
            self::MANAGE_ORDERS   => __( 'Edit Orders', 'floynk-for-woocommerce' ),
            self::VIEW_REPORTS    => __( 'View Reports', 'floynk-for-woocommerce' ),
            self::FULL_ACCESS     => __( 'Full Administration', 'floynk-for-woocommerce' ),
        ];

        return $labels[ $capability ] ?? $capability;
    }
}
