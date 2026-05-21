<?php
/**
 * Service for handling product synchronization logic.
 *
 * @package Floynk\Services
 */

namespace Floynk\Services;

use Floynk\Core\Api\ApiClient;
use WC_Product;
use WP_Query;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * ProductSyncService Class
 */
class ProductSyncService {

    /**
     * API Client instance.
     * @var ApiClient
     */
    private $api_client;

    /**
     * Constructor.
     * @param ApiClient $api_client Instance of the API client.
     */
    public function __construct(ApiClient $api_client) {
        $this->api_client = $api_client;
    }

    /**
     * Run the product synchronization process.
     *
     * @return array Status of the sync process.
     */
    public function run_sync() {
        if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
            // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
            error_log( 'Floynk Sync Service: Starting product sync run...' );
        }
        $start_time = microtime(true);
        $processed_count = 0; // Counts products attempted to format
        $success_count = 0; // Counts products successfully processed by API
        $failed_count = 0; // Counts products that failed formatting or API processing
        $api_result = null;
        $product_id_map = []; // Map payload index to product ID for status updates

        // TODO: Implement sync lock check (e.g., using transients)

        $products_to_sync = $this->get_products_for_sync();

        if (empty($products_to_sync)) {
            if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
                // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
                error_log( 'Floynk Sync Service: No products found for sync.' );
            }
            // TODO: Unlock sync
            return ['status' => 'no_products', 'processed' => 0, 'failed' => 0];
        }

        $products_payload = [];
        $original_product_objects = []; // Keep original objects for meta updates
        foreach ($products_to_sync as $product) {
            if ($product instanceof WC_Product) {
                 $product_id = $product->get_id();
                 $processed_count++;
                 $formatted_product = $this->format_product_data($product);
                 if ($formatted_product !== null) {
                    $products_payload[] = $formatted_product;
                    // Map index in payload back to product ID
                    $product_id_map[count($products_payload) - 1] = $product_id;
                    $original_product_objects[$product_id] = $product;
                 } else {
                     $failed_count++; // Count formatting failures
                     // Update meta immediately for formatting failure
                     $this->update_product_sync_status($product_id, 'failed', __('Failed to format product data', 'floynk-for-woocommerce'));
                 }
            }
        }
        $payload_count = count($products_payload); // Count of items actually sent
        if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
            // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
            error_log( "Floynk Sync Service: Formatted {$payload_count} products (attempted: {$processed_count}, formatting failed: {$failed_count})." );
        }

        if (empty($products_payload)) {
             if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
                 // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
                 error_log( 'Floynk Sync Service: No products successfully formatted for API payload.' );
             }
             // TODO: Unlock sync
             return ['status' => 'formatting_failed', 'processed' => $processed_count, 'failed' => $failed_count];
        }

        // --- Call API (bulk sync endpoint) ---
        $api_endpoint = '/plugin/sync/products/';
        $api_payload = ['products' => $products_payload];
        if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
            // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
            error_log( "Floynk Sync Service: Sending {$payload_count} products to API endpoint {$api_endpoint}" );
        }

        $attempt = 1;
        $max_attempts = 2; // Allow one retry
        $retry_delay_seconds = 5;

        do {
            $api_result = $this->api_client->post($api_endpoint, $api_payload);
            $is_transient_error = !$api_result['success'] && (
                $api_result['status_code'] === 429 || // Rate Limited
                $api_result['status_code'] >= 500 || // Server Error
                in_array($api_result['error_code'], ['http_request_failed', 'timeout']) // WP_Error network/timeout
             );

             if ($api_result['success'] || !$is_transient_error || $attempt >= $max_attempts) {
                 break; // Exit loop on success, non-transient error, or max attempts reached
             }

             // Transient error, prepare for retry
             $attempt++;
             $current_attempt = $attempt -1;
             if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
                 // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
                 error_log( "Floynk Sync Service: API call failed attempt {$current_attempt}/{$max_attempts} (Transient Error: {$api_result['error_code']} - {$api_result['error_message']}). Retrying in {$retry_delay_seconds} seconds..." );
             }
             sleep($retry_delay_seconds);
             $retry_delay_seconds *= 2; // Exponential backoff (optional)

        } while ($attempt <= $max_attempts);


        // --- Process API Result --- 
        if ($api_result['success']) {
            if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
                // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
                error_log( "Floynk Sync Service: API call successful (Status: {$api_result['status_code']}). Processing results..." );
            }
            // Check if response contains detailed results per item
            if (isset($api_result['data']['results']) && is_array($api_result['data']['results'])) {
                 $results_data = $api_result['data']['results'];
                 $items_processed_by_api = count($results_data);
                 if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
                     // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
                     error_log( "Floynk Sync Service: API returned results for {$items_processed_by_api} items." );
                 }

                 // Create a map of product ID to its result for efficient lookup
                 $result_map = [];
                 foreach ($results_data as $item_result) {
                     if (isset($item_result['id'])) { // Assuming API returns the WC Product ID
                         $result_map[$item_result['id']] = $item_result;
                     }
                 }

                 // Loop through the products we *sent* in the payload
                 foreach($product_id_map as $index => $product_id) {
                      if (isset($result_map[$product_id])) {
                           $item_result = $result_map[$product_id];
                           if (isset($item_result['status']) && $item_result['status'] === 'success') {
                               $this->update_product_sync_status($product_id, 'synced');
                               $success_count++;
                           } else {
                               $error_msg = $item_result['message'] ?? __('Unknown API processing error', 'floynk-for-woocommerce');
                               $this->update_product_sync_status($product_id, 'failed', $error_msg);
                               $failed_count++;
                           }
                      } else {
                           // API didn't return a status for this product ID we sent?
                           if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
                               // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
                               error_log( "Floynk Sync Service: Warning - No result returned from API for product ID {$product_id}." );
                           }
                           $this->update_product_sync_status($product_id, 'failed', __('No status returned from API', 'floynk-for-woocommerce'));
                           $failed_count++;
                      }
                 }

                 // Sanity check counts
                 if ($payload_count !== ($success_count + $failed_count - ($processed_count - $payload_count))) {
                      if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
                          // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
                          error_log( "Floynk Sync Service: Warning - Count mismatch after processing API results. Sent={$payload_count}, Success={$success_count}, Failed={$failed_count}, FormatFailed=" . ( $processed_count - $payload_count ) );
                      }
                 }

            } else {
                 // API call succeeded but didn't return expected results array
                 // Assume all items in payload succeeded, update meta accordingly
                 if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
                     // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
                     error_log( "Floynk Sync Service: API call successful but no detailed 'results' found in response data. Assuming all {$payload_count} items succeeded." );
                 }
                 $success_count = $payload_count;
                 foreach ($product_id_map as $index => $product_id) {
                     $this->update_product_sync_status($product_id, 'synced');
                 }
            }
        } else {
            // API call failed (non-transient or final retry failed)
             $error_msg = "API Error ({$api_result['error_code']}): {$api_result['error_message']}";
            if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
                // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
                error_log( "Floynk Sync Service: API call failed definitively! {$error_msg}" );
            }
            // Mark all products in this specific batch/payload as failed
            $failed_count = $processed_count; // Reset failed count to include all attempted
            $success_count = 0;
            foreach ($product_id_map as $index => $product_id) {
                 $this->update_product_sync_status($product_id, 'failed', $error_msg);
            }
        }

        $end_time = microtime(true);
        $duration = round($end_time - $start_time, 2);
        // Ensure failed_count includes formatting failures
        $total_failed = $failed_count; 
        if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
            // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
            error_log( "Floynk Sync Service: Product sync run finished in {$duration} seconds. Attempted: {$processed_count}, Succeeded (API): {$success_count}, Failed (Total): {$total_failed}." );
        }

        // TODO: Unlock sync

        // Determine overall status based on counts
        $final_status = 'failed';
        if ($success_count === $processed_count) {
            $final_status = 'completed';
        } elseif ($success_count > 0) {
            $final_status = 'partial';
        }

        return [
            'status'    => $final_status,
            'attempted' => $processed_count,
            'succeeded' => $success_count,
            'failed'    => $total_failed,
            'api_response_summary' => [
                 'success' => $api_result['success'],
                 'status_code' => $api_result['status_code'],
                 'error_code' => $api_result['error_code'],
                 'error_message' => $api_result['error_message'],
             ]
        ];
    }

    /**
     * Helper function to update product sync status meta.
     *
     * @param int    $product_id    WC Product ID.
     * @param string $status        New status ('synced', 'failed', 'pending').
     * @param string|null $error_message Optional error message if status is 'failed'.
     */
    protected function update_product_sync_status($product_id, $status, $error_message = null) {
        $status = sanitize_key($status);
        update_post_meta($product_id, '_floynk_sync_status', $status);
        update_post_meta($product_id, '_floynk_last_sync', current_time('mysql', true)); // Use GMT time

        if ($status === 'failed' && $error_message !== null) {
            // Sanitize error message before saving
            update_post_meta($product_id, '_floynk_sync_error', wp_strip_all_tags($error_message));
        } elseif ($status !== 'failed') {
             // Clear error on success or if status becomes pending again
             delete_post_meta($product_id, '_floynk_sync_error');
        }
    }

    /**
     * Get WooCommerce products eligible for synchronization.
     *
     * @return WC_Product[] Array of product objects.
     */
    protected function get_products_for_sync() {
        $base_args = [
            'post_type'      => 'product',
            'post_status'    => 'publish',
            'posts_per_page' => -1,
            'fields'         => 'ids',
            'no_found_rows'  => true,
            // Add any other base filters, e.g., meta query for sync enabled status if implemented
            // 'meta_query' => [[ 'key' => '_floynk_sync_enabled', 'value' => 'yes' ]]
        ];

        $total_products_query = new WP_Query($base_args);
        $product_ids_to_fetch = $total_products_query->posts;

        if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
            // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
            error_log( 'Floynk Sync Service: Total eligible products found: ' . count( $product_ids_to_fetch ) . '.' );
        }

        if (empty($product_ids_to_fetch)) {
             return []; // No products to fetch
        }

        // Now fetch the actual product objects for the selected IDs
        // Using wc_get_products is generally preferred for getting product objects
        $products = wc_get_products([
            'include' => $product_ids_to_fetch,
            'limit'   => count($product_ids_to_fetch), // Fetch exactly the IDs we selected
            'return'  => 'objects',
            'status'  => 'publish', // Re-include status just in case
             // Ordering by include preserves the prioritized order (usually)
             'orderby' => 'include',
        ]);

        if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
            // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
            error_log( 'Floynk Sync Service: Fetched ' . count( $products ) . ' product objects for sync.' );
        }

        // If the count doesn't match, log a warning (could happen if a product was deleted between queries)
        if (count($products) !== count($product_ids_to_fetch)) {
             if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
                 // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
                 error_log( 'Floynk Sync Service Warning: Mismatch between selected IDs (' . count( $product_ids_to_fetch ) . ') and fetched objects (' . count( $products ) . '). Some products might have been deleted.' );
             }
        }

        return $products;
    }

    /**
     * Format a WC_Product object into the structure expected by the Floynk API.
     *
     * @param WC_Product $product The WooCommerce product object.
     * @return array|null Formatted product data array or null on failure.
     */
    protected function format_product_data(WC_Product $product) {
        try {
            $product_id = $product->get_id();
            $image_id  = $product->get_image_id();
            $image_url = $image_id ? wp_get_attachment_url($image_id) : null;
            $gallery_ids = $product->get_gallery_image_ids();
            $gallery_urls = array_map('wp_get_attachment_url', $gallery_ids);

            $data = [
                'id'            => $product_id, // WC Product ID
                'sku'           => $product->get_sku(),
                'name'          => $product->get_name(),
                'description'   => $product->get_description(),
                'short_description' => $product->get_short_description(),
                'regular_price' => $product->get_regular_price(),
                'sale_price'    => $product->get_sale_price(),
                'price'         => $product->get_price(), // Current price
                'stock_quantity'=> $product->get_manage_stock() ? $product->get_stock_quantity() : null,
                'stock_status'  => $product->get_stock_status(), // e.g., 'instock', 'outofstock'
                'manage_stock'  => $product->get_manage_stock(),
                'weight'        => $product->get_weight(),
                'dimensions'    => $product->get_dimensions(false), // Get as array [length, width, height]
                'permalink'     => $product->get_permalink(),
                'status'        => $product->get_status(), // e.g., 'publish'
                'type'          => $product->get_type(), // e.g., 'simple', 'variable'
                'image_url'     => $image_url,
                'gallery_urls'  => array_values(array_filter($gallery_urls)), // Ensure clean array
                'categories'    => wp_get_post_terms($product_id, 'product_cat', ['fields' => 'ids']), // Get category IDs
                'tags'          => wp_get_post_terms($product_id, 'product_tag', ['fields' => 'names']), // Get tag names
                // Add other relevant fields: attributes, variations (if variable), meta data?
            ];

            // Add custom product fields when set
            $custom_meta = [
                '_floynk_purchase_price' => 'purchase_price',
                '_floynk_shipping_costs' => 'shipping_costs',
                '_floynk_ean'            => 'ean',
                '_floynk_brand'          => 'brand',
            ];
            foreach ($custom_meta as $meta_key => $sync_key) {
                $value = $product->get_meta($meta_key);
                if ($value !== '') {
                    $data[$sync_key] = $value;
                }
            }

            // TODO: Handle variations for variable products
            if ($product->is_type('variable')) {
                // $variations = $product->get_available_variations();
                // $data['variations'] = $this->format_variations_data($variations);
            }

            // Allow other parts of the plugin/theme to modify data before sending
            return apply_filters('floynk_format_product_data_for_sync', $data, $product);

        } catch (\Exception $e) {
            if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
                // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
                error_log( 'Floynk Sync Service: Error formatting product ID ' . $product->get_id() . ': ' . $e->getMessage() );
            }
            return null;
        }
    }

    // TODO: Add format_variations_data helper method if needed

}
