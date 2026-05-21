<?php
namespace Floynk\Core\Admin;

use Floynk\Core\Api\ProductsController;
use Floynk\Core\Api\ApiClient;
use Floynk\Core\Capabilities;
use Floynk\Core\Security\InputSanitizer;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * WooCommerce UI Modifications
 *
 * Handles WooCommerce admin UI customizations including:
 * - Product list columns and actions
 * - Order list columns and actions
 * - Product/Order meta boxes
 * - Bulk actions for syncing
 *
 * All actions are protected by proper capability checks using the Capabilities class.
 *
 * @package    Floynk
 * @subpackage Floynk/Core/Admin
 */
class WooCommerceUI {
    private const PRODUCT_FILTER_NONCE_ACTION = 'floynk_product_filters';
    private const PRODUCT_FILTER_NONCE_FIELD  = 'floynk_filter_nonce';

    /**
     * Initialize the class
     */
    public function __construct() {
        // Product list modifications
        add_filter('manage_edit-product_columns', [$this, 'add_product_columns']);
        add_action('manage_product_posts_custom_column', [$this, 'render_product_column'], 10, 2);

        // Admin styles
        add_action('admin_enqueue_scripts', [$this, 'enqueue_styles']);

        // Product edit page scripts for repricer settings
        add_action('admin_enqueue_scripts', [$this, 'enqueue_product_edit_scripts']);

        // Product actions
        add_action('woocommerce_product_bulk_edit_end', [$this, 'add_bulk_edit_fields']);
        add_action('woocommerce_product_bulk_edit_save', [$this, 'save_bulk_edit_fields']);

        // Bulk + AJAX repricer actions
        add_filter('bulk_actions-edit-product', [$this, 'register_product_bulk_actions']);
        add_filter('handle_bulk_actions-edit-product', [$this, 'handle_product_bulk_actions'], 10, 3);
        add_action('wp_ajax_floynk_activate_repricer', [$this, 'handle_activate_repricer']);
        add_action('wp_ajax_floynk_toggle_repricer', [$this, 'handle_toggle_repricer']);

        // Quick row actions for repricer
        add_filter('post_row_actions', [$this, 'add_product_row_actions'], 10, 2);

        // Repricer metabox on product edit page
        add_action('add_meta_boxes_product', [$this, 'add_repricer_meta_box']);

        // Custom product fields (purchase price, shipping costs)
        add_action('woocommerce_product_options_general_product_data', [$this, 'render_custom_product_fields']);
        add_action('woocommerce_process_product_meta', [$this, 'save_custom_product_fields']);

        // Save repricer metabox fields to Floynk when WooCommerce Update button is used
        add_action('woocommerce_process_product_meta', [$this, 'save_repricer_fields_on_product_save']);

        // Repricer counter above product table
        add_action('manage_posts_extra_tablenav', [$this, 'render_repricer_counter']);

        // Product list filter dropdown
        add_action('restrict_manage_posts', [$this, 'add_floynk_filter_dropdown']);
        add_filter('parse_query', [$this, 'filter_products_by_floynk_status']);
    }

    /**
     * Add custom columns to products list.
     *
     * @param array $columns Existing columns
     * @return array Modified columns
     */
    public function add_product_columns($columns) {
        $new_columns = [];

        foreach ($columns as $key => $value) {
            $new_columns[$key] = $value;

            // Add repricer column after title
            if ($key === 'name') {
                $new_columns['floynk_repricer'] = __('Repricer', 'floynk-for-woocommerce');
            }
        }

        return $new_columns;
    }

    /**
     * Register bulk actions for products
     *
     * @param array $bulk_actions Existing bulk actions
     * @return array Modified bulk actions
     */
    public function register_product_bulk_actions($bulk_actions) {
        $bulk_actions['floynk_activate_repricer'] = __('Activate Floynk Repricer', 'floynk-for-woocommerce');
        $bulk_actions['floynk_deactivate_repricer'] = __('Deactivate Floynk Repricer', 'floynk-for-woocommerce');
        $bulk_actions['floynk_restore_prices'] = __('Restore Floynk Prices', 'floynk-for-woocommerce');
        return $bulk_actions;
    }

    /**
     * Handle bulk actions for products (repricer activate/deactivate/restore).
     *
     * @param string $redirect_to Redirect URL
     * @param string $action      Current action
     * @param array  $post_ids    Selected product IDs
     * @return string Modified redirect URL
     */
    public function handle_product_bulk_actions($redirect_to, $action, $post_ids) {
        // Repricer bulk actions are handled elsewhere; this stub stays so the
        // filter hook has a registered callback and returns untouched for
        // anything we don't handle here.
        unset($post_ids);
        unset($action);
        return $redirect_to;
    }

    /**
     * Handle AJAX activate repricer for a product.
     */
    public function handle_activate_repricer(): void {
        if (!check_ajax_referer('floynk-wc-admin', 'nonce', false)) {
            wp_send_json_error(['message' => __('Security verification failed. Please refresh the page and try again.', 'floynk-for-woocommerce')], 403);
            return;
        }

        if (!current_user_can(Capabilities::MANAGE_PRODUCTS)) {
            wp_send_json_error(['message' => __('You do not have permission to perform this action.', 'floynk-for-woocommerce')], 403);
            return;
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified by check_ajax_referer() above.
        $product_id = isset($_POST['product_id']) ? absint(wp_unslash($_POST['product_id'])) : 0;
        if (!$product_id) {
            wp_send_json_error(['message' => __('Invalid product ID', 'floynk-for-woocommerce')]);
            return;
        }

        $product = wc_get_product($product_id);
        if (!$product) {
            wp_send_json_error(['message' => __('Product not found', 'floynk-for-woocommerce')]);
            return;
        }

        $result = $this->sync_product_to_floynk($product);

        if ($result['success']) {
            self::invalidate_repricer_caches();

            $product = wc_get_product($product_id);

            ob_start();
            $this->render_repricer_column($product_id);
            $repricer_html = ob_get_clean();

            wp_send_json_success([
                'message'       => __('Repricer activated', 'floynk-for-woocommerce'),
                'repricer_html' => $repricer_html,
            ]);
        } else {
            wp_send_json_error(['message' => $result['error_message']]);
        }
    }

    /**
     * Handle AJAX toggle repricer on/off.
     */
    public function handle_toggle_repricer(): void {
        if (!check_ajax_referer('floynk-wc-admin', 'nonce', false)) {
            wp_send_json_error(['message' => __('Security verification failed. Please refresh the page and try again.', 'floynk-for-woocommerce')], 403);
            return;
        }

        if (!current_user_can(Capabilities::MANAGE_PRODUCTS)) {
            wp_send_json_error(['message' => __('You do not have permission to perform this action.', 'floynk-for-woocommerce')], 403);
            return;
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified by check_ajax_referer() above.
        $repricer_id = isset($_POST['repricer_id']) ? absint(wp_unslash($_POST['repricer_id'])) : 0;
        if (!$repricer_id) {
            wp_send_json_error(['message' => __('Invalid repricer ID', 'floynk-for-woocommerce')]);
            return;
        }

        $api = floynk_get_api_client();
        $result = $api->post("/plugin/repricers/{$repricer_id}/activate/");

        if ($result['success']) {
            self::invalidate_repricer_caches();

            $new_active = $result['data']['state'] ?? null;

            // Update product meta for filter support
            // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified by check_ajax_referer() above.
            $product_id = isset($_POST['product_id']) ? absint(wp_unslash($_POST['product_id'])) : 0;
            if ($product_id) {
                update_post_meta($product_id, '_floynk_repricer_active', $new_active ? '1' : '0');
            }

            wp_send_json_success([
                'message' => $new_active ? __('Repricer activated', 'floynk-for-woocommerce') : __('Repricer paused', 'floynk-for-woocommerce'),
                'active'  => $new_active,
            ]);
        } else {
            wp_send_json_error([
                'message' => $result['error_message'] ?? __('Failed to toggle repricer', 'floynk-for-woocommerce'),
            ]);
        }
    }

    /**
     * Sync a product to Floynk API using bulk sync endpoint
     * Shared method used by AJAX handlers and save hooks
     *
     * @param \WC_Product $product WooCommerce product object
     * @return array Result with 'success' boolean and 'error_message' string if failed
     */
    private function sync_product_to_floynk($product) {
        try {
            $api_client = new ApiClient();
            $product_data = $this->prepare_product_data($product);

            // Use the activate endpoint to link/update the imported Floynk
            // product and ensure its repricer(s) are active.
            $result = $api_client->post('/plugin/products/activate/', $product_data);

            if ($result['success']) {
                if (isset($result['data']['product_id'])) {
                    $product->update_meta_data('_floynk_product_id', $result['data']['product_id']);
                }
                // Store the min/max that were sent (may have been calculated from global %)
                if (!empty($product_data['min_price'])) {
                    $product->update_meta_data('_floynk_min_price', $product_data['min_price']);
                }
                if (!empty($product_data['max_price'])) {
                    $product->update_meta_data('_floynk_max_price', $product_data['max_price']);
                }
                $product->update_meta_data('_floynk_sync_status', 'synced');
                $product->update_meta_data('_floynk_last_sync', current_time('mysql'));
                $product->delete_meta_data('_floynk_sync_error');
                $product->save();

                return ['success' => true, 'error_message' => null];
            } else {
                $product->update_meta_data('_floynk_sync_status', 'failed');
                $product->update_meta_data('_floynk_sync_error', $result['error_message']);
                $product->save();

                return ['success' => false, 'error_message' => $result['error_message']];
            }
        } catch (\Exception $e) {
            $product->update_meta_data('_floynk_sync_status', 'failed');
            $product->update_meta_data('_floynk_sync_error', $e->getMessage());
            $product->save();

            return ['success' => false, 'error_message' => $e->getMessage()];
        }
    }

    /**
     * Render custom product column content.
     *
     * @param string $column  Column name
     * @param int    $post_id Product ID
     */
    public function render_product_column($column, $post_id) {
        if ($column === 'floynk_repricer') {
            $this->render_repricer_column($post_id);
        }
    }

    /**
     * Render buybox status badge.
     *
     * @param string $status Buybox status value
     */
    private function render_buybox_status_badge($status) {
        $labels = [
            'winning' => __('Winning', 'floynk-for-woocommerce'),
            'losing'  => __('Losing', 'floynk-for-woocommerce'),
            'unknown' => __('Unknown', 'floynk-for-woocommerce'),
        ];

        printf(
            '<span class="floynk-buybox-status status-%s">%s</span>',
            esc_attr($status),
            esc_html($labels[$status] ?? $status)
        );
    }

    /**
     * Add bulk edit fields to products.
     */
    public function add_bulk_edit_fields() {
        ?>
        <div class="inline-edit-group">
            <label class="alignleft">
                <span class="title"><?php esc_html_e( 'Floynk Sync', 'floynk-for-woocommerce' ); ?></span>
                <span class="input-text-wrap">
                    <select name="floynk_sync_status">
                        <option value=""><?php esc_html_e( '— No Change —', 'floynk-for-woocommerce' ); ?></option>
                        <option value="pending"><?php esc_html_e( 'Pending', 'floynk-for-woocommerce' ); ?></option>
                        <option value="synced"><?php esc_html_e( 'Synced', 'floynk-for-woocommerce' ); ?></option>
                        <option value="failed"><?php esc_html_e( 'Failed', 'floynk-for-woocommerce' ); ?></option>
                    </select>
                </span>
            </label>
        </div>
        <?php
    }

    /**
     * Save bulk edit fields.
     *
     * @param \WC_Product $product Product object
     */
    public function save_bulk_edit_fields($product) {
        $product_id = is_object($product) && method_exists($product, 'get_id') ? (int) $product->get_id() : 0;
        if (!$product_id || !Capabilities::can_manage_product($product_id)) {
            return;
        }

        $nonce = isset($_REQUEST['_wpnonce']) ? sanitize_text_field(wp_unslash($_REQUEST['_wpnonce'])) : '';
        if (!$nonce || !wp_verify_nonce($nonce, 'bulk-posts')) {
            return;
        }

        $sync_status = isset($_REQUEST['floynk_sync_status']) ? sanitize_key(wp_unslash($_REQUEST['floynk_sync_status'])) : '';
        if (!empty($sync_status)) {
            // Validate against allowed status values
            $allowed_statuses = ['pending', 'synced', 'failed'];
            if (in_array($sync_status, $allowed_statuses, true)) {
                $product->update_meta_data('_floynk_sync_status', $sync_status);
                $product->save();
            }
        }
    }

    /**
     * Render sync status badge
     *
     * @param string $status Status value
     */
    private function render_sync_status_badge($status) {
        $status = $status ?: 'pending';
        $labels = [
            'pending' => __('Pending', 'floynk-for-woocommerce'),
            'synced' => __('Synced', 'floynk-for-woocommerce'),
            'failed' => __('Failed', 'floynk-for-woocommerce'),
            'error' => __('Error', 'floynk-for-woocommerce'),
        ];
        
        printf(
            '<span class="floynk-sync-status status-%s">%s</span>',
            esc_attr($status),
            esc_html($labels[$status] ?? $status)
        );
    }

    /**
     * Enqueue admin styles
     * Supports both legacy post-based storage and HPOS for WooCommerce orders
     *
     * @param string $hook Current admin page
     */
    public function enqueue_styles($hook) {
        $screen = get_current_screen();
        if (!$screen) {
            return;
        }

        // Check if we're on a relevant screen
        $is_relevant_screen = false;

        // Legacy post-based screens (products and legacy orders)
        if (in_array($hook, ['post.php', 'post-new.php', 'edit.php'])) {
            if (isset($screen->post_type) && in_array($screen->post_type, ['product', 'shop_order'])) {
                $is_relevant_screen = true;
            }
        }

        // HPOS order screens (wc-orders page)
        if (!$is_relevant_screen && $screen->id) {
            $hpos_screens = [
                'woocommerce_page_wc-orders',     // Order list
                'woocommerce_page_wc-orders-new', // New order
            ];
            // Also check for edit screen with pattern matching
            if (in_array($screen->id, $hpos_screens) || strpos($screen->id, 'woocommerce_page_wc-orders') === 0) {
                $is_relevant_screen = true;
            }
        }

        if (!$is_relevant_screen) {
            return;
        }

        wp_enqueue_style(
            'floynk-admin-wc',
            FLOYNK_PLUGIN_URL . 'assets/css/admin-wc.css',
            [],
            FLOYNK_VERSION
        );

        wp_enqueue_script(
            'floynk-admin-wc',
            FLOYNK_PLUGIN_URL . 'assets/js/admin-wc.js',
            ['jquery'],
            FLOYNK_VERSION,
            true
        );

        wp_localize_script('floynk-admin-wc', 'floynkWC', [
            'ajaxUrl'   => admin_url('admin-ajax.php'),
            'restUrl'   => rest_url(FLOYNK_REST_NAMESPACE . '/'),
            'nonce'     => wp_create_nonce('floynk-wc-admin'),
            'restNonce' => wp_create_nonce('wp_rest'),
            'i18n'      => [
                'syncing'            => __('Syncing...', 'floynk-for-woocommerce'),
                'syncComplete'       => __('Sync complete!', 'floynk-for-woocommerce'),
                'syncSuccess'        => __('Successfully synced with Floynk', 'floynk-for-woocommerce'),
                'syncError'          => __('Sync failed', 'floynk-for-woocommerce'),
                'synced'             => __('Synced', 'floynk-for-woocommerce'),
                'pending'            => __('Pending', 'floynk-for-woocommerce'),
                'failed'             => __('Failed', 'floynk-for-woocommerce'),
                'syncTimeout'        => __('Sync request timed out. Please try again.', 'floynk-for-woocommerce'),
                'orderSynced'        => __('Order synced successfully', 'floynk-for-woocommerce'),
                'productSynced'      => __('Product synced successfully', 'floynk-for-woocommerce'),
                'confirmBulkSync'    => __('Are you sure you want to sync the selected products?', 'floynk-for-woocommerce'),
                'noProductsSelected' => __('Please select products to sync.', 'floynk-for-woocommerce'),
                'syncStatus'         => __('Sync Status', 'floynk-for-woocommerce'),
                'lastSynced'         => __('Last synced', 'floynk-for-woocommerce'),
                'neverSynced'        => __('Never synced', 'floynk-for-woocommerce'),
                'activate'           => __('Activate', 'floynk-for-woocommerce'),
                'activating'         => __('Activating...', 'floynk-for-woocommerce'),
                'on'                 => __('On', 'floynk-for-woocommerce'),
                'off'                => __('Off', 'floynk-for-woocommerce'),
                'clickToPause'       => __('Click to pause repricer', 'floynk-for-woocommerce'),
                'clickToActivate'    => __('Click to activate repricer', 'floynk-for-woocommerce'),
            ],
            'endpoints' => [
                'sync'     => rest_url(FLOYNK_REST_NAMESPACE . '/products/sync'),
                'bulkSync' => rest_url(FLOYNK_REST_NAMESPACE . '/products/bulk-sync'),
                'status'   => rest_url(FLOYNK_REST_NAMESPACE . '/products/status'),
            ],
        ]);
    }

    /**
     * Enqueue scripts and styles for the product edit page.
     *
     * @param string $hook Current admin page hook.
     */
    public function enqueue_product_edit_scripts($hook) {
        global $post_type;

        // Only load on product edit screens ("post.php" for edit, "post-new.php" for add new)
        if (in_array($hook, ['post.php', 'post-new.php']) && 'product' === $post_type) {
             wp_enqueue_script(
                'floynk-product-admin-js',
                FLOYNK_PLUGIN_URL . 'assets/js/admin-product.js',
                ['jquery', 'wp-util'], // wp-util might be needed later
                FLOYNK_VERSION,
                true // Load in footer
            );

            wp_localize_script(
                'floynk-product-admin-js',
                'floynkProductData',
                [
                    'useGlobalText' => __('Using Global Default', 'floynk-for-woocommerce'),
                    'nonce'         => wp_create_nonce('floynk-admin-nonce'),
                ]
            );

             // Enqueue specific CSS for product admin
              wp_enqueue_style(
                  'floynk-admin-product-css',
                  FLOYNK_PLUGIN_URL . 'assets/css/admin-product.css',
                  [],
                  FLOYNK_VERSION
             );
        }
    }

    /**
     * Custom product field definitions.
     *
     * Maps setting key => field config for uniform rendering, saving, and syncing.
     *
     * @return array
     */
    private function get_custom_field_definitions() {
        $currency = get_woocommerce_currency_symbol();

        return [
            'floynk_enable_purchase_price' => [
                // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- internal config array key, not a WP_Query argument.
                'meta_key'    => '_floynk_purchase_price',
                'label'       => __('Purchase Price', 'floynk-for-woocommerce') . " ({$currency})",
                'description' => __('Cost price / purchase price of this product.', 'floynk-for-woocommerce'),
                'placeholder' => __('e.g. 10.00', 'floynk-for-woocommerce'),
                'data_type'   => 'price',
                'sync_key'    => 'purchase_price',
            ],
            'floynk_enable_shipping_costs' => [
                // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- internal config array key, not a WP_Query argument.
                'meta_key'    => '_floynk_shipping_costs',
                'label'       => __('Shipping Costs', 'floynk-for-woocommerce') . " ({$currency})",
                'description' => __('Shipping costs per unit for this product.', 'floynk-for-woocommerce'),
                'placeholder' => __('e.g. 5.95', 'floynk-for-woocommerce'),
                'data_type'   => 'price',
                'sync_key'    => 'shipping_costs',
            ],
            'floynk_enable_ean' => [
                // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- internal config array key, not a WP_Query argument.
                'meta_key'    => '_floynk_ean',
                'label'       => __('EAN Code', 'floynk-for-woocommerce'),
                'description' => __('EAN / barcode for this product.', 'floynk-for-woocommerce'),
                'placeholder' => __('e.g. 8710400000000', 'floynk-for-woocommerce'),
                'data_type'   => 'text',
                'sync_key'    => 'ean',
            ],
            'floynk_enable_brand' => [
                // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- internal config array key, not a WP_Query argument.
                'meta_key'    => '_floynk_brand',
                'label'       => __('Brand Name', 'floynk-for-woocommerce'),
                'description' => __('Brand / manufacturer of this product.', 'floynk-for-woocommerce'),
                'placeholder' => '',
                'data_type'   => 'text',
                'sync_key'    => 'brand',
            ],
        ];
    }

    /**
     * Render custom product fields on the General tab.
     *
     * Only renders fields that are enabled in Floynk settings.
     */
    public function render_custom_product_fields() {
        $settings = get_option('floynk_settings', []);
        $fields = $this->get_custom_field_definitions();

        $has_fields = false;
        foreach ($fields as $setting_key => $field) {
            if (!empty($settings[$setting_key])) {
                $has_fields = true;
                break;
            }
        }

        if (!$has_fields) {
            return;
        }

        echo '<div class="options_group floynk-custom-fields">';

        foreach ($fields as $setting_key => $field) {
            if (empty($settings[$setting_key])) {
                continue;
            }

            woocommerce_wp_text_input([
                'id'          => $field['meta_key'],
                'label'       => $field['label'],
                'description' => $field['description'],
                'desc_tip'    => true,
                'type'        => 'text',
                'data_type'   => $field['data_type'],
                'placeholder' => $field['placeholder'],
            ]);
        }

        echo '</div>';
    }

    /**
     * Save custom product fields.
     *
     * @param int $post_id The ID of the product being saved.
     */
    public function save_custom_product_fields($post_id) {
        $nonce = isset($_POST['woocommerce_meta_nonce']) ? sanitize_text_field(wp_unslash($_POST['woocommerce_meta_nonce'])) : '';
        if (!$nonce || !wp_verify_nonce($nonce, 'woocommerce_save_data') || !Capabilities::can_manage_product($post_id)) {
            return;
        }

        $settings = get_option('floynk_settings', []);
        $fields = $this->get_custom_field_definitions();

        $product = wc_get_product($post_id);
        if (!$product) {
            return;
        }

        $changed = false;

        foreach ($fields as $setting_key => $field) {
            if (empty($settings[$setting_key]) || !isset($_POST[$field['meta_key']])) {
                continue;
            }

            $value = sanitize_text_field(wp_unslash($_POST[$field['meta_key']]));

            if ($value === '') {
                $product->delete_meta_data($field['meta_key']);
                $changed = true;
                continue;
            }

            if ($field['data_type'] === 'price') {
                $float_val = filter_var($value, FILTER_VALIDATE_FLOAT);
                if ($float_val !== false && $float_val >= 0) {
                    $product->update_meta_data($field['meta_key'], InputSanitizer::price($float_val));
                    $changed = true;
                }
            } else {
                $product->update_meta_data($field['meta_key'], sanitize_text_field($value));
                $changed = true;
            }
        }

        if ($changed) {
            $product->save();
        }
    }

    /**
     * Prepare product data for API sync.
     *
     * @param \WC_Product $product WooCommerce product object.
     * @return array Product data formatted for Floynk API.
     */
    private function prepare_product_data($product) {
        $data = [
            'floynk_product_id' => $product->get_meta('_floynk_product_id') ?: null,
            'wc_product_id' => $product->get_id(),
            'sku'           => $product->get_sku(),
            'name'          => $product->get_name(),
            'description'   => $product->get_description(),
            'price'         => $product->get_price(),
            'regular_price' => $product->get_regular_price(),
            'sale_price'    => $product->get_sale_price(),
            'stock_status'  => $product->get_stock_status(),
            'stock_quantity'=> $product->get_stock_quantity(),
            'type'          => $product->get_type(),
            'status'        => $product->get_status(),
            'categories'    => $product->get_category_ids(),
        ];

        // Add min/max price boundaries
        $min_price = $product->get_meta('_floynk_min_price');
        $max_price = $product->get_meta('_floynk_max_price');
        if ($min_price !== '') {
            $data['min_price'] = (float) $min_price;
        }
        if ($max_price !== '') {
            $data['max_price'] = (float) $max_price;
        }

        // Add custom product fields (shipping costs, ean, brand)
        foreach ($this->get_custom_field_definitions() as $field) {
            // Purchase price is resolved separately via the configured source
            if ($field['sync_key'] === 'purchase_price') {
                continue;
            }
            $value = $product->get_meta($field['meta_key']);
            if ($value !== '') {
                $data[$field['sync_key']] = $field['data_type'] === 'price' ? (float) $value : $value;
            }
        }

        // Resolve purchase price from the configured source (Floynk field, WC Cost, YITH, or custom meta)
        $purchase_price = self::get_purchase_price($product->get_id());
        if ($purchase_price !== null) {
            $data['purchase_price'] = $purchase_price;
        }

        // Fallback: use WooCommerce native GTIN field if EAN not set via custom field
        if (empty($data['ean']) && method_exists($product, 'get_global_unique_id')) {
            $gtin = $product->get_global_unique_id();
            if (!empty($gtin)) {
                $data['ean'] = $gtin;
            }
        }

        return $data;
    }

    /**
     * Prepare order data for API sync.
     *
     * @param \WC_Order $order WooCommerce order object.
     * @return array Order data formatted for Floynk API.
     */
    private function prepare_order_data($order) {
        $items = [];
        foreach ($order->get_items() as $item) {
            $product = $item->get_product();
            $items[] = [
                'wc_product_id'  => $item->get_product_id(),
                'sku'            => $product ? $product->get_sku() : '',
                'name'           => $item->get_name(),
                'quantity'       => $item->get_quantity(),
                'total'          => $item->get_total(),
                'floynk_product_id' => $product ? $product->get_meta('_floynk_product_id') : null,
            ];
        }

        return [
            'wc_order_id'    => $order->get_id(),
            'order_number'   => $order->get_order_number(),
            'status'         => $order->get_status(),
            'total'          => $order->get_total(),
            'currency'       => $order->get_currency(),
            'date_created'   => $order->get_date_created() ? $order->get_date_created()->format('c') : null,
            'billing_email'  => $order->get_billing_email(),
            'items'          => $items,
        ];
    }

    /**
     * Add Floynk sync status filter dropdown to product list.
     *
     * @param string $post_type Current post type.
     */
    public function add_floynk_filter_dropdown($post_type) {
        if ($post_type !== 'product') {
            return;
        }

        $selected = $this->get_product_list_filter_value('floynk_sync_filter', ['not_linked', 'failed', 'pending', 'synced']);
        $repricer_filter = $this->get_product_list_filter_value('floynk_repricer_filter', ['active', 'inactive', 'none']);
        $buybox_filter = $this->get_product_list_filter_value('floynk_buybox_filter', ['yes', 'no']);
        ?>
        <?php wp_nonce_field(self::PRODUCT_FILTER_NONCE_ACTION, self::PRODUCT_FILTER_NONCE_FIELD, false); ?>
        <select name="floynk_sync_filter">
            <option value=""><?php esc_html_e('All Floynk statuses', 'floynk-for-woocommerce'); ?></option>
            <option value="not_linked" <?php selected($selected, 'not_linked'); ?>><?php esc_html_e('Not linked to Floynk', 'floynk-for-woocommerce'); ?></option>
            <option value="failed" <?php selected($selected, 'failed'); ?>><?php esc_html_e('Sync failed', 'floynk-for-woocommerce'); ?></option>
            <option value="pending" <?php selected($selected, 'pending'); ?>><?php esc_html_e('Pending sync', 'floynk-for-woocommerce'); ?></option>
            <option value="synced" <?php selected($selected, 'synced'); ?>><?php esc_html_e('Synced', 'floynk-for-woocommerce'); ?></option>
        </select>
        <select name="floynk_repricer_filter">
            <option value=""><?php esc_html_e('Repricer: All', 'floynk-for-woocommerce'); ?></option>
            <option value="active" <?php selected($repricer_filter, 'active'); ?>><?php esc_html_e('Repricer: Active', 'floynk-for-woocommerce'); ?></option>
            <option value="inactive" <?php selected($repricer_filter, 'inactive'); ?>><?php esc_html_e('Repricer: Inactive', 'floynk-for-woocommerce'); ?></option>
            <option value="none" <?php selected($repricer_filter, 'none'); ?>><?php esc_html_e('Repricer: Not activated', 'floynk-for-woocommerce'); ?></option>
        </select>
        <select name="floynk_buybox_filter">
            <option value=""><?php esc_html_e('Buy Box: All', 'floynk-for-woocommerce'); ?></option>
            <option value="yes" <?php selected($buybox_filter, 'yes'); ?>><?php esc_html_e('Buy Box: Yes', 'floynk-for-woocommerce'); ?></option>
            <option value="no" <?php selected($buybox_filter, 'no'); ?>><?php esc_html_e('Buy Box: No', 'floynk-for-woocommerce'); ?></option>
        </select>
        <?php
    }

    /**
     * Filter products by Floynk sync status.
     *
     * @param \WP_Query $query Current query.
     */
    public function filter_products_by_floynk_status($query) {
        global $pagenow;

        if (!is_admin() || $pagenow !== 'edit.php' || !isset($query->query['post_type']) || $query->query['post_type'] !== 'product') {
            return;
        }

        $sync_filter     = $this->get_product_list_filter_value('floynk_sync_filter', ['not_linked', 'failed', 'pending', 'synced']);
        $repricer_filter = $this->get_product_list_filter_value('floynk_repricer_filter', ['active', 'inactive', 'none']);
        $buybox_filter   = $this->get_product_list_filter_value('floynk_buybox_filter', ['yes', 'no']);

        if ( empty( $sync_filter ) && empty( $repricer_filter ) && empty( $buybox_filter ) ) {
            return;
        }

        $meta_query = $query->get('meta_query') ?: [];

        // Sync status filter
        switch ( $sync_filter ) {
            case 'not_linked':
                $meta_query[] = [
                    'relation' => 'OR',
                    [
                        'key'     => '_floynk_product_id',
                        'compare' => 'NOT EXISTS',
                    ],
                    [
                        'key'     => '_floynk_product_id',
                        'value'   => '',
                        'compare' => '=',
                    ],
                ];
                break;

            case 'failed':
            case 'pending':
            case 'synced':
                $meta_query[] = [
                    'key'     => '_floynk_sync_status',
                    'value'   => $sync_filter,
                    'compare' => '=',
                ];
                break;
        }

        // Repricer status filter
        switch ( $repricer_filter ) {
            case 'active':
                $meta_query[] = [
                    'key'     => '_floynk_repricer_active',
                    'value'   => '1',
                    'compare' => '=',
                ];
                break;
            case 'inactive':
                $meta_query[] = [
                    'key'     => '_floynk_repricer_active',
                    'value'   => '0',
                    'compare' => '=',
                ];
                break;
            case 'none':
                $meta_query[] = [
                    'key'     => '_floynk_repricer_active',
                    'compare' => 'NOT EXISTS',
                ];
                break;
        }

        // Buy box filter
        switch ( $buybox_filter ) {
            case 'yes':
                $meta_query[] = [
                    'key'     => '_floynk_has_buybox',
                    'value'   => '1',
                    'compare' => '=',
                ];
                break;
            case 'no':
                $meta_query[] = [
                    'key'     => '_floynk_has_buybox',
                    'value'   => '0',
                    'compare' => '=',
                ];
                break;
        }

        $query->set('meta_query', $meta_query);
    }

    /**
     * Read a product-list filter value only when the filter nonce is valid.
     *
     * @param string $key            Query argument key.
     * @param array  $allowed_values Allowed sanitized values.
     * @return string
     */
    private function get_product_list_filter_value(string $key, array $allowed_values): string {
        if (!isset($_GET[self::PRODUCT_FILTER_NONCE_FIELD])) {
            return '';
        }

        $nonce = sanitize_text_field(wp_unslash($_GET[self::PRODUCT_FILTER_NONCE_FIELD]));
        if (!wp_verify_nonce($nonce, self::PRODUCT_FILTER_NONCE_ACTION)) {
            return '';
        }

        $value = isset($_GET[$key]) ? sanitize_key(wp_unslash($_GET[$key])) : '';
        return in_array($value, $allowed_values, true) ? $value : '';
    }

    // =========================================================================
    // Task 8: Repricer Column in Product List
    // =========================================================================

    /**
     * Render repricer column content for a product.
     *
     * Fetches repricer data from Django API using the product's EAN, cached with transients.
     *
     * @param int $post_id Product ID.
     */
    private function render_repricer_column(int $post_id): void {
        $product = wc_get_product($post_id);
        if (!$product) {
            echo '<span class="floynk-repricer-no-data">-</span>';
            return;
        }

        $ean = $this->get_product_ean($product);
        if (empty($ean)) {
            echo '<span class="floynk-repricer-no-data">' . esc_html__('No EAN', 'floynk-for-woocommerce') . '</span>';
            return;
        }

        $repricers = $this->get_cached_repricers_for_ean($ean);
        if (empty($repricers)) {
            // Product has EAN but no repricer — show activate button
            delete_post_meta($post_id, '_floynk_repricer_active');
            delete_post_meta($post_id, '_floynk_has_buybox');
            echo '<button type="button" class="button button-small floynk-activate-repricer" '
                . 'data-product-id="' . esc_attr($post_id) . '" '
                . 'title="' . esc_attr__('Activate repricer for this product', 'floynk-for-woocommerce') . '">'
                . esc_html__('Activate', 'floynk-for-woocommerce')
                . '</button>';
            return;
        }

        // Aggregate filter meta across all accounts:
        // active = '1' if ANY account is active
        // has_buybox = '1' if ANY account has buy box
        $any_active = false;
        $any_buybox = false;
        foreach ($repricers as $r) {
            if (!empty($r['active'])) {
                $any_active = true;
            }
            if (!empty($r['has_buy_block'])) {
                $any_buybox = true;
            }
        }
        update_post_meta($post_id, '_floynk_repricer_active', $any_active ? '1' : '0');
        update_post_meta($post_id, '_floynk_has_buybox', $any_buybox ? '1' : '0');

        foreach ($repricers as $repricer) {
            $is_buybox = !empty($repricer['has_buy_block']);
            $price = isset($repricer['repricer_price']) ? (float) $repricer['repricer_price'] : null;
            $country = $repricer['offer_country'] ?? '';
            $is_active = !empty($repricer['active']);
            $repricer_id = $repricer['id'] ?? 0;

            // Buybox indicator
            $bb_tooltip = $is_buybox
                ? __('Buy Box: You have the buy box', 'floynk-for-woocommerce')
                : __('Buy Box: You do not have the buy box', 'floynk-for-woocommerce');
            if ($is_buybox) {
                echo '<span class="floynk-buybox-yes" title="' . esc_attr($bb_tooltip) . '">' . esc_html__('BB', 'floynk-for-woocommerce') . '</span> ';
            } else {
                echo '<span class="floynk-buybox-no" title="' . esc_attr($bb_tooltip) . '">' . esc_html__('BB', 'floynk-for-woocommerce') . '</span> ';
            }

            // Price
            if ($price !== null) {
                echo '<span class="floynk-repricer-price" title="' . esc_attr__('Current repricer price', 'floynk-for-woocommerce') . '">';
                echo '<span class="currency">' . esc_html(get_woocommerce_currency_symbol()) . '</span>';
                echo esc_html(number_format($price, 2, ',', '.'));
                echo '</span> ';
            }

            // Country flag
            if ($country) {
                $flag_class = 'flag-' . strtolower($country);
                /* translators: %s: two-letter country code (e.g. NL, BE) */
                $country_tooltip = sprintf(__('Offer country: %s', 'floynk-for-woocommerce'), strtoupper($country));
                echo '<span class="floynk-country-flag ' . esc_attr($flag_class) . '" title="' . esc_attr($country_tooltip) . '">' . esc_html(strtoupper($country)) . '</span>';
            }

            // On/Off toggle button (same style as sync button)
            echo ' <button type="button" class="button button-small floynk-repricer-toggle-btn '
                . ($is_active ? 'floynk-toggle-on' : 'floynk-toggle-off') . '" '
                . 'data-repricer-id="' . esc_attr($repricer_id) . '" '
                . 'data-product-id="' . esc_attr($post_id) . '" '
                . 'title="' . ($is_active ? esc_attr__('Click to pause repricer', 'floynk-for-woocommerce') : esc_attr__('Click to activate repricer', 'floynk-for-woocommerce')) . '">'
                . ($is_active ? esc_html__('On', 'floynk-for-woocommerce') : esc_html__('Off', 'floynk-for-woocommerce'))
                . '</button>';

            // Store repricer ID as data attribute for bulk actions
            if ($repricer_id) {
                echo '<span class="floynk-repricer-id-holder" data-repricer-id="' . esc_attr($repricer_id) . '" style="display:none;"></span>';
            }

            echo '<br>';
        }
    }

    /**
     * Get the EAN for a WooCommerce product.
     *
     * Checks: custom Floynk EAN meta, WooCommerce native GTIN, SKU fallback.
     *
     * @param \WC_Product $product Product object.
     * @return string|null EAN or null.
     */
    private function get_product_ean(\WC_Product $product): ?string {
        // 1. Custom Floynk EAN field
        $ean = $product->get_meta('_floynk_ean');
        if (!empty($ean)) {
            return $ean;
        }

        // 2. WooCommerce native GTIN field (WC 9.2+)
        if (method_exists($product, 'get_global_unique_id')) {
            $gtin = $product->get_global_unique_id();
            if (!empty($gtin)) {
                return $gtin;
            }
        }

        return null;
    }

    /**
     * Render active repricer counter above the product table.
     *
     * @param string $which 'top' or 'bottom' position.
     */
    public function render_repricer_counter(string $which): void {
        if ('top' !== $which) {
            return;
        }

        $screen = get_current_screen();
        if (!$screen || 'edit-product' !== $screen->id) {
            return;
        }

        // Fetch count from API (cached briefly)
        $cache_key = 'floynk_active_repricer_count';
        $cached = get_transient($cache_key);

        if ($cached !== false) {
            $active_count = $cached['active_count'] ?? 0;
            $limit = $cached['limit'] ?? 500;
        } else {
            $api = floynk_get_api_client();
            $result = $api->get_repricers(['page_size' => 1, 'active' => 'true']);
            if ($result['success'] && isset($result['data'])) {
                $active_count = $result['data']['active_count'] ?? 0;
                $limit = $result['data']['limit'] ?? 500;
                set_transient($cache_key, [
                    'active_count' => $active_count,
                    'limit' => $limit,
                ], 60);
            } else {
                $active_count = 0;
                $limit = 500;
            }
        }

        $pct = $limit > 0 ? round(($active_count / $limit) * 100) : 0;
        ?>
        <div class="floynk-repricer-counter" id="floynk-repricer-counter">
            <span class="floynk-repricer-counter__label">
                <?php
                printf(
                    /* translators: %1$d = active count, %2$d = limit */
                    esc_html__('Active repricers: %1$d / %2$d', 'floynk-for-woocommerce'),
                    (int) $active_count,
                    (int) $limit
                );
                ?>
            </span>
            <span class="floynk-repricer-counter__bar">
                <span class="floynk-repricer-counter__fill" style="width: <?php echo esc_attr($pct); ?>%;"></span>
            </span>
        </div>
        <?php
    }

    /**
     * Cache version key. Bumped to invalidate all repricer transients
     * (column + metabox) at once after any mutation, regardless of which
     * EANs were affected. Backend-agnostic — works with DB and object cache.
     */
    private const REPRICER_CACHE_VERSION_OPTION = 'floynk_repricers_cache_version';

    /**
     * Build the transient cache key for an EAN, scoped to the current
     * cache version. Used by both the product list column and the metabox.
     */
    public static function get_repricer_cache_key(string $ean): string {
        $version = (int) get_option(self::REPRICER_CACHE_VERSION_OPTION, 1);
        return "floynk_repricers_v{$version}_" . md5($ean);
    }

    /**
     * Invalidate all repricer caches (column + metabox) by bumping the
     * cache version. Old transients become orphaned and expire naturally.
     * Call this after any successful repricer mutation.
     */
    public static function invalidate_repricer_caches(): void {
        $version = (int) get_option(self::REPRICER_CACHE_VERSION_OPTION, 1);
        update_option(self::REPRICER_CACHE_VERSION_OPTION, $version + 1, false);
        delete_transient('floynk_active_repricer_count');
    }

    /**
     * Get repricers for an EAN with transient caching.
     *
     * @param string $ean Product EAN.
     * @return array Repricer data array.
     */
    private function get_cached_repricers_for_ean(string $ean): array {
        $cache_key = self::get_repricer_cache_key($ean);
        $cached = get_transient($cache_key);

        if ($cached !== false) {
            return $cached;
        }

        try {
            $api_client = floynk_get_api_client();
            $result = $api_client->get_repricers(['search' => $ean]);

            if ($result['success'] && isset($result['data'])) {
                // Handle paginated response (results key) or direct array
                $repricers = $result['data']['results'] ?? $result['data'];
                if (!is_array($repricers)) {
                    $repricers = [];
                }

                set_transient($cache_key, $repricers, 5 * MINUTE_IN_SECONDS);
                return $repricers;
            }
        } catch (\Exception $e) {
            if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
                // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Guarded by WP_DEBUG.
                error_log('Floynk: Failed to fetch repricers for EAN ' . $ean . ': ' . $e->getMessage());
            }
        }

        // Cache empty result too to avoid hammering the API
        set_transient($cache_key, [], 2 * MINUTE_IN_SECONDS);
        return [];
    }

    /**
     * Add quick row actions to product list.
     *
     * @param array    $actions Existing row actions.
     * @param \WP_Post $post    Current post object.
     * @return array Modified actions.
     */
    public function add_product_row_actions(array $actions, \WP_Post $post): array {
        if ($post->post_type !== 'product') {
            return $actions;
        }

        $product = wc_get_product($post->ID);
        if (!$product) {
            return $actions;
        }

        $ean = $this->get_product_ean($product);
        if (empty($ean)) {
            return $actions;
        }

        $repricers = $this->get_cached_repricers_for_ean($ean);
        if (empty($repricers)) {
            return $actions;
        }

        // Use the first repricer for quick actions
        $repricer = $repricers[0];
        $repricer_id = $repricer['id'] ?? 0;
        if (!$repricer_id) {
            return $actions;
        }

        $is_active = !empty($repricer['active']);

        $actions['floynk_hunt'] = sprintf(
            '<a href="#" class="floynk-row-action floynk-action-hunt" data-repricer-id="%d">%s</a>',
            (int) $repricer_id,
            esc_html__('Hunt now', 'floynk-for-woocommerce')
        );

        $toggle_label = $is_active ? __('Deactivate repricer', 'floynk-for-woocommerce') : __('Activate repricer', 'floynk-for-woocommerce');
        $actions['floynk_toggle'] = sprintf(
            '<a href="#" class="floynk-row-action floynk-action-toggle" data-repricer-id="%d">%s</a>',
            (int) $repricer_id,
            esc_html($toggle_label)
        );

        return $actions;
    }

    /**
     * Save repricer metabox fields to Django when the WooCommerce Update button is used.
     *
     * Reads the floynk_repricer POST array and sends each repricer's changes
     * to the Django API via ApiClient::update_repricer().
     *
     * @param int $post_id The product ID being saved.
     */
    public function save_repricer_fields_on_product_save($post_id) {
        if (!isset($_POST['floynk_repricer_fields_nonce'])
            || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['floynk_repricer_fields_nonce'])), 'floynk_save_repricer_fields')
        ) {
            return;
        }

        if (!Capabilities::can_manage_product($post_id)) {
            return;
        }

        $repricer_data = [];
        if (isset($_POST['floynk_repricer']) && is_array($_POST['floynk_repricer'])) {
            $repricer_data = map_deep(wp_unslash($_POST['floynk_repricer']), 'sanitize_text_field');
        }
        if (empty($repricer_data) || !is_array($repricer_data)) {
            return;
        }

        $api_client = new ApiClient();
        $price_fields = ['min_price_override', 'max_price'];

        foreach ($repricer_data as $repricer_id => $fields) {
            $repricer_id = (int) $repricer_id;
            if ($repricer_id <= 0 || !is_array($fields)) {
                continue;
            }

            $data = [];
            foreach ($price_fields as $key) {
                if (isset($fields[$key]) && $fields[$key] !== '') {
                    $val = filter_var($fields[$key], FILTER_VALIDATE_FLOAT);
                    if ($val !== false && $val >= 0) {
                        $data[$key] = $val;
                    }
                }
            }

            if (empty($data)) {
                continue;
            }

            // Auto-set allow_min_price_override based on whether a min price is provided
            if (isset($data['min_price_override'])) {
                $data['allow_min_price_override'] = $data['min_price_override'] > 0;
            }

            $api_client->update_repricer($repricer_id, $data);
        }

        // Invalidate cache so the metabox shows fresh values on reload
        self::invalidate_repricer_caches();
    }

    // =========================================================================
    // Task 9: Repricer Metabox on Product Detail Page
    // =========================================================================

    /**
     * Register the Floynk Repricer metabox for product edit pages.
     *
     * @param \WP_Post $post Current post object.
     */
    public function add_repricer_meta_box(\WP_Post $post): void {
        add_meta_box(
            'floynk-repricer-details',
            __('Floynk Repricer', 'floynk-for-woocommerce'),
            [$this, 'render_repricer_metabox'],
            'product',
            'side',
            'high'
        );
    }

    /**
     * Render the Floynk Repricer metabox content.
     *
     * Shows per-account repricer info and editable fields fetched from Django API.
     *
     * @param \WP_Post $post Current post object.
     */
    public function render_repricer_metabox(\WP_Post $post): void {
        $product = wc_get_product($post->ID);
        if (!$product) {
            return;
        }

        $ean = $this->get_product_ean($product);
        if (empty($ean)) {
            echo '<div class="floynk-repricer-metabox">';
            echo '<div class="floynk-repricer-no-ean">';
            echo esc_html__('No EAN found for this product. Add an EAN to see repricer data.', 'floynk-for-woocommerce');
            echo '</div></div>';
            return;
        }

        $repricers = $this->get_cached_repricers_for_ean($ean);
        if (empty($repricers)) {
            delete_post_meta($post->ID, '_floynk_repricer_active');
            delete_post_meta($post->ID, '_floynk_has_buybox');
            echo '<div class="floynk-repricer-metabox">';
            echo '<div class="floynk-repricer-empty">';
            echo '<p>' . esc_html__('No repricers found for this product yet.', 'floynk-for-woocommerce') . '</p>';
            echo '<p><button type="button" class="button button-primary floynk-activate-repricer" '
                . 'data-product-id="' . esc_attr($post->ID) . '" '
                . 'title="' . esc_attr__('Activate repricer for this product', 'floynk-for-woocommerce') . '">'
                . esc_html__('Activate', 'floynk-for-woocommerce')
                . '</button></p>';
            echo '</div></div>';
            return;
        }

        wp_nonce_field('floynk_save_repricer_fields', 'floynk_repricer_fields_nonce');
        echo '<div class="floynk-repricer-metabox">';

        foreach ($repricers as $repricer) {
            $this->render_repricer_account_section($repricer);
        }

        echo '</div>';
    }

    /**
     * Render a single repricer account section in the metabox.
     *
     * @param array $repricer Repricer data from API.
     */
    private function render_repricer_account_section(array $repricer): void {
        $id = (int) ($repricer['id'] ?? 0);
        $is_active = !empty($repricer['active']);
        $is_buybox = !empty($repricer['has_buy_block']);
        $buybox_price = $repricer['buybox_price'] ?? null;
        $repricer_price = $repricer['repricer_price'] ?? null;
        $hunt_mode = $repricer['hunt_mode'] ?? '-';
        $last_hunt = $repricer['last_hunt'] ?? null;
        $sellers = $repricer['sellers'] ?? '-';
        $country = $repricer['offer_country'] ?? '';
        $bolcom_name = ($country ? strtoupper($country) . ' — ' : '') . __('Bol.com Account', 'floynk-for-woocommerce');
        // Editable fields live under the nested boloffer key
        $boloffer = $repricer['boloffer'] ?? [];
        $min_price_override = $boloffer['min_price_override'] ?? '';
        $min_price_calculated = $boloffer['min_price'] ?? '';
        $allow_min = !empty($boloffer['allow_min_price_override']);
        // Only show override value — never pre-fill with calculated min_price,
        // otherwise saving writes a manual override unintentionally.
        $min_price_display = ($allow_min && !empty($min_price_override) && (float) $min_price_override > 0)
            ? $min_price_override
            : '';
        $max_price = $boloffer['max_price'] ?? '';
        $currency = get_woocommerce_currency_symbol();

        $flag_class = $country ? 'flag-' . strtolower($country) : '';
        ?>
        <div class="floynk-repricer-account" data-repricer-price="<?php echo esc_attr($repricer_price ?? '0'); ?>">
            <h4>
                <?php if ($country) : ?>
                    <span class="floynk-country-flag <?php echo esc_attr($flag_class); ?>"><?php echo esc_html(strtoupper($country)); ?></span>
                <?php endif; ?>
                <?php echo esc_html($bolcom_name); ?>
            </h4>

            <dl class="floynk-repricer-info">
                <dt><?php esc_html_e('Buy Box', 'floynk-for-woocommerce'); ?></dt>
                <dd>
                    <?php if ($is_buybox) : ?>
                        <span class="floynk-buybox-yes"><?php esc_html_e('Yes', 'floynk-for-woocommerce'); ?></span>
                    <?php else : ?>
                        <span class="floynk-buybox-no"><?php esc_html_e('No', 'floynk-for-woocommerce'); ?></span>
                    <?php endif; ?>
                </dd>

                <dt><?php esc_html_e('BB Price', 'floynk-for-woocommerce'); ?></dt>
                <dd><?php echo $buybox_price !== null ? esc_html($currency . ' ' . number_format((float) $buybox_price, 2, ',', '.')) : '-'; ?></dd>

                <dt><?php esc_html_e('Repricer Price', 'floynk-for-woocommerce'); ?></dt>
                <dd><?php echo $repricer_price !== null ? esc_html($currency . ' ' . number_format((float) $repricer_price, 2, ',', '.')) : '-'; ?></dd>

                <dt><?php esc_html_e('Hunt Mode', 'floynk-for-woocommerce'); ?></dt>
                <dd><?php echo esc_html($hunt_mode); ?></dd>

                <dt><?php esc_html_e('Last Hunt', 'floynk-for-woocommerce'); ?></dt>
                <dd><?php echo $last_hunt ? esc_html(wp_date(get_option('date_format') . ' ' . get_option('time_format'), strtotime($last_hunt))) : '-'; ?></dd>

                <dt><?php esc_html_e('Sellers', 'floynk-for-woocommerce'); ?></dt>
                <dd><?php echo esc_html($sellers); ?></dd>
            </dl>

            <div class="floynk-repricer-toggle">
                <input type="checkbox"
                       class="floynk-repricer-active"
                       data-repricer-id="<?php echo esc_attr($id); ?>"
                       <?php checked($is_active); ?>
                       id="floynk-active-<?php echo esc_attr($id); ?>">
                <label for="floynk-active-<?php echo esc_attr($id); ?>">
                    <?php esc_html_e('Active', 'floynk-for-woocommerce'); ?>
                </label>
            </div>

            <div class="floynk-repricer-field">
                <?php /* translators: %s: currency symbol (e.g. €, $) */ ?>
                <label><?php echo esc_html(sprintf(__('Min Price (%s)', 'floynk-for-woocommerce'), $currency)); ?></label>
                <input type="number" name="floynk_repricer[<?php echo esc_attr($id); ?>][min_price_override]" step="0.01" min="0"
                       value="<?php echo esc_attr($min_price_display); ?>"
                       placeholder="<?php esc_attr_e('No minimum', 'floynk-for-woocommerce'); ?>">
                <?php if (!empty($min_price_calculated) && (float) $min_price_calculated > 0) : ?>
                    <p class="description">
                        <?php
                        echo esc_html(sprintf(
                            /* translators: %s: calculated minimum price with currency */
                            __('Calculated min: %s (leave empty to use formula)', 'floynk-for-woocommerce'),
                            $currency . ' ' . number_format((float) $min_price_calculated, 2, ',', '.')
                        ));
                        ?>
                    </p>
                <?php endif; ?>
            </div>

            <div class="floynk-repricer-field">
                <?php /* translators: %s: currency symbol (e.g. €, $) */ ?>
                <label><?php echo esc_html(sprintf(__('Max Price (%s)', 'floynk-for-woocommerce'), $currency)); ?></label>
                <input type="number" name="floynk_repricer[<?php echo esc_attr($id); ?>][max_price]" step="0.01" min="0"
                       value="<?php echo esc_attr($max_price); ?>"
                       placeholder="<?php esc_attr_e('No maximum', 'floynk-for-woocommerce'); ?>">
            </div>

            <div class="floynk-repricer-actions">
                <button type="button" class="button button-primary floynk-repricer-save" data-repricer-id="<?php echo esc_attr($id); ?>"
                        title="<?php esc_attr_e( 'Save the price settings above to Floynk. Does not trigger a new price hunt.', 'floynk-for-woocommerce' ); ?>">
                    <?php esc_html_e('Update Repricer', 'floynk-for-woocommerce'); ?>
                </button>
                <button type="button" class="button button-secondary floynk-repricer-hunt" data-repricer-id="<?php echo esc_attr($id); ?>"
                        title="<?php esc_attr_e( 'Trigger an immediate price check against competitors on bol.com.', 'floynk-for-woocommerce' ); ?>">
                    <?php esc_html_e('Hunt now', 'floynk-for-woocommerce'); ?>
                </button>
                <button type="button" class="button button-secondary floynk-repricer-restore" data-repricer-id="<?php echo esc_attr($id); ?>"
                        title="<?php esc_attr_e( 'Restore the original marketplace price and stop repricing this product.', 'floynk-for-woocommerce' ); ?>">
                    <?php esc_html_e('Restore', 'floynk-for-woocommerce'); ?>
                </button>
            </div>
        </div>
        <?php
    }

    // =========================================================================
    // Task 12: Purchase Price Source Configuration
    // =========================================================================

    /**
     * Resolve purchase price for a WooCommerce product based on configured source.
     *
     * Sources:
     * - 'wc_cost': WooCommerce native _cost meta
     * - 'yith_cog': YITH Cost of Goods _yith_cog_cost meta
     * - 'custom': User-defined meta key from settings
     * - 'floynk': Floynk custom field _floynk_purchase_price
     *
     * @param int $product_id WooCommerce product ID.
     * @return float|null Purchase price or null if not available.
     */
    public static function get_purchase_price(int $product_id): ?float {
        $settings = get_option('floynk_settings', []);
        $source = $settings['floynk_purchase_price_source'] ?? 'wc_cost';
        $price = null;

        switch ($source) {
            case 'wc_cost':
                $price = get_post_meta($product_id, '_cost', true);
                break;
            case 'yith_cog':
                $price = get_post_meta($product_id, '_yith_cog_cost', true);
                break;
            case 'custom':
                $meta_key = $settings['floynk_purchase_price_custom_meta_key'] ?? '';
                if ($meta_key) {
                    $price = get_post_meta($product_id, sanitize_key($meta_key), true);
                }
                break;
            case 'floynk':
                $price = get_post_meta($product_id, '_floynk_purchase_price', true);
                break;
        }

        return $price !== '' && $price !== false ? (float) $price : null;
    }
}
