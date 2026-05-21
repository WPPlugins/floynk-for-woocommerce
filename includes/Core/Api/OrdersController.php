<?php
namespace Floynk\Core\Api;

use WP_REST_Server;
use WP_REST_Request;
use WP_Error;
use WC_Order;
use Floynk\Core\Capabilities;
use Floynk\Core\Security\InputSanitizer;

/**
 * Orders REST API Controller
 *
 * Handles REST API endpoints for order management and synchronization.
 * Uses order-specific capabilities for permission checks.
 *
 * Endpoints:
 * - GET    /floynk/v1/orders              - List orders with pagination and filters
 * - POST   /floynk/v1/orders              - Create a new order
 * - GET    /floynk/v1/orders/{id}         - Get single order
 * - PUT    /floynk/v1/orders/{id}         - Update order
 * - DELETE /floynk/v1/orders/{id}         - Delete order
 * - PUT    /floynk/v1/orders/{id}/status  - Update order status only
 * - POST   /floynk/v1/orders/batch        - Batch create/update/delete orders
 * - GET    /floynk/v1/orders/{id}/sync    - Get order sync status
 * - PUT    /floynk/v1/orders/{id}/sync    - Update order sync status
 * - GET    /floynk/v1/orders/sync/status  - Get sync status for multiple orders
 *
 * @package    Floynk
 * @subpackage Floynk/Core/Api
 * @since      1.0.0
 */
class OrdersController extends BaseController {
    /**
     * Required capability for this controller.
     * Uses order management capability.
     *
     * @var string
     */
    protected $required_capability = Capabilities::MANAGE_ORDERS;

    /**
     * Valid order statuses for WooCommerce.
     *
     * @var array
     */
    protected $valid_statuses = [
        'pending',
        'processing',
        'on-hold',
        'completed',
        'cancelled',
        'refunded',
        'failed',
        'checkout-draft',
    ];

    /**
     * Constructor
     */
    public function __construct() {
        $this->resource_name = 'orders';
        parent::__construct();
    }

    /**
     * Register routes
     */
    public function register_routes() {
        // Collection routes: GET /orders, POST /orders
        register_rest_route(
            $this->namespace,
            '/' . $this->resource_name,
            [
                [
                    'methods'             => WP_REST_Server::READABLE,
                    'callback'            => [$this, 'get_items'],
                    'permission_callback' => [$this, 'check_admin_permissions'],
                    'args'                => $this->get_collection_params(),
                ],
                [
                    'methods'             => WP_REST_Server::CREATABLE,
                    'callback'            => [$this, 'create_item'],
                    'permission_callback' => [$this, 'check_admin_permissions'],
                ],
            ]
        );

        // Single item routes: GET/PUT/DELETE /orders/{id}
        register_rest_route(
            $this->namespace,
            '/' . $this->resource_name . '/(?P<id>[\d]+)',
            [
                [
                    'methods'             => WP_REST_Server::READABLE,
                    'callback'            => [$this, 'get_item'],
                    'permission_callback' => [$this, 'check_admin_permissions'],
                ],
                [
                    'methods'             => WP_REST_Server::EDITABLE,
                    'callback'            => [$this, 'update_item'],
                    'permission_callback' => [$this, 'check_admin_permissions'],
                ],
                [
                    'methods'             => WP_REST_Server::DELETABLE,
                    'callback'            => [$this, 'delete_item'],
                    'permission_callback' => [$this, 'check_admin_permissions'],
                ],
            ]
        );

        // Status update route: PUT /orders/{id}/status
        register_rest_route(
            $this->namespace,
            '/' . $this->resource_name . '/(?P<id>[\d]+)/status',
            [
                [
                    'methods'             => WP_REST_Server::EDITABLE,
                    'callback'            => [$this, 'update_status'],
                    'permission_callback' => [$this, 'check_admin_permissions'],
                ],
            ]
        );

        // Batch operations route: POST /orders/batch
        register_rest_route(
            $this->namespace,
            '/' . $this->resource_name . '/batch',
            [
                [
                    'methods'             => WP_REST_Server::EDITABLE,
                    'callback'            => [$this, 'batch_items'],
                    'permission_callback' => [$this, 'check_admin_permissions'],
                ],
            ]
        );

        // Single order sync status routes: GET/PUT /orders/{id}/sync
        register_rest_route(
            $this->namespace,
            '/' . $this->resource_name . '/(?P<id>[\d]+)/sync',
            [
                [
                    'methods'             => WP_REST_Server::READABLE,
                    'callback'            => [$this, 'get_sync_status'],
                    'permission_callback' => [$this, 'check_admin_permissions'],
                ],
                [
                    'methods'             => WP_REST_Server::EDITABLE,
                    'callback'            => [$this, 'update_sync_status'],
                    'permission_callback' => [$this, 'check_admin_permissions'],
                ],
            ]
        );

        // Bulk sync status route: GET /orders/sync/status
        register_rest_route(
            $this->namespace,
            '/' . $this->resource_name . '/sync/status',
            [
                [
                    'methods'             => WP_REST_Server::READABLE,
                    'callback'            => [$this, 'get_bulk_sync_status'],
                    'permission_callback' => [$this, 'check_admin_permissions'],
                ],
            ]
        );
    }

    /**
     * Get orders with pagination and filtering
     *
     * Supports filtering by:
     * - status: Order status (pending, processing, completed, etc.)
     * - customer: Customer ID
     * - date_created_after: Orders created after this date (ISO 8601)
     * - date_created_before: Orders created before this date (ISO 8601)
     * - sync_status: Floynk sync status (synced, pending, failed)
     *
     * @since 1.0.0
     * @param WP_REST_Request $request Full details about the request
     * @return WP_REST_Response|WP_Error
     */
    public function get_items($request) {
        $pagination = $this->get_pagination_params($request);

        $args = [
            'limit'   => $pagination['per_page'],
            'page'    => $pagination['page'],
            'status'  => InputSanitizer::key($request->get_param('status')) ?: 'any',
            'orderby' => InputSanitizer::key($request->get_param('orderby')) ?: 'date',
            'order'   => InputSanitizer::key($request->get_param('order')) ?: 'DESC',
        ];

        // Filter by customer ID
        $customer_id = $request->get_param('customer');
        if ($customer_id) {
            $args['customer_id'] = InputSanitizer::absint($customer_id);
        }

        // Filter by date range
        $date_after = $request->get_param('date_created_after');
        if ($date_after) {
            $args['date_created'] = '>=' . sanitize_text_field($date_after);
        }

        $date_before = $request->get_param('date_created_before');
        if ($date_before) {
            if (isset($args['date_created'])) {
                // Both after and before specified - use date query
                $args['date_created'] = [
                    sanitize_text_field($date_after) . '...' . sanitize_text_field($date_before),
                ];
            } else {
                $args['date_created'] = '<=' . sanitize_text_field($date_before);
            }
        }

        // Get total count for pagination
        $count_args = array_merge($args, ['limit' => -1, 'return' => 'ids']);
        $total_items = count(wc_get_orders($count_args));

        // Get orders
        $orders = wc_get_orders($args);
        $data = [];

        foreach ($orders as $order) {
            $item_data = $this->prepare_item_for_response($order, $request);

            // Filter by sync status if specified
            $sync_status_filter = InputSanitizer::key($request->get_param('sync_status'));
            if ($sync_status_filter) {
                $order_sync_status = $item_data['sync_info']['status'] ?? 'pending';
                if ($order_sync_status !== $sync_status_filter) {
                    continue;
                }
            }

            $data[] = $item_data;
        }

        return $this->format_paginated_response(
            $data,
            $total_items,
            $pagination['page'],
            $pagination['per_page']
        );
    }

    /**
     * Get single order
     *
     * @param WP_REST_Request $request Full details about the request
     * @return WP_REST_Response|WP_Error
     */
    public function get_item($request) {
        $order = wc_get_order($request['id']);

        if (!$order) {
            return $this->format_error(
                __('Order not found', 'floynk-for-woocommerce'),
                404
            );
        }

        return $this->format_response(
            $this->prepare_item_for_response($order, $request)
        );
    }

    /**
     * Create order
     *
     * @param WP_REST_Request $request Full details about the request
     * @return WP_REST_Response|WP_Error
     */
    public function create_item($request) {
        $validation = $this->validate_request_data($request->get_params(), [
            'line_items' => ['required' => true, 'type' => 'array'],
        ]);

        if (is_wp_error($validation)) {
            return $validation;
        }

        try {
            // Sanitize input data
            $sanitized = InputSanitizer::order_data($request->get_params());

            $order = wc_create_order();

            // Add line items
            if (!empty($sanitized['line_items'])) {
                foreach ($sanitized['line_items'] as $item) {
                    if (empty($item['product_id'])) {
                        continue;
                    }

                    $product = wc_get_product($item['product_id']);
                    if (!$product) {
                        continue;
                    }

                    $order->add_product(
                        $product,
                        $item['quantity'] ?? 1,
                        [
                            'subtotal' => $item['subtotal'] ?? '',
                            'total' => $item['total'] ?? '',
                        ]
                    );
                }
            }

            // Add billing address
            if (!empty($sanitized['billing'])) {
                $order->set_address($sanitized['billing'], 'billing');
            }

            // Add shipping address
            if (!empty($sanitized['shipping'])) {
                $order->set_address($sanitized['shipping'], 'shipping');
            }

            // Set other order data
            if (!empty($sanitized['customer_note'])) {
                $order->set_customer_note($sanitized['customer_note']);
            }

            if (!empty($sanitized['payment_method'])) {
                $order->set_payment_method($sanitized['payment_method']);
            }

            if (!empty($sanitized['status'])) {
                $order->set_status($sanitized['status']);
            }

            $order->calculate_totals();
            $order->save();

            return $this->format_response(
                $this->prepare_item_for_response($order, $request),
                201
            );
        } catch (\Exception $e) {
            return $this->format_error(
                $e->getMessage(),
                400
            );
        }
    }

    /**
     * Update order
     *
     * @param WP_REST_Request $request Full details about the request
     * @return WP_REST_Response|WP_Error
     */
    public function update_item($request) {
        $order = wc_get_order($request['id']);

        if (!$order) {
            return $this->format_error(
                __('Order not found', 'floynk-for-woocommerce'),
                404
            );
        }

        try {
            // Sanitize input data
            $sanitized = InputSanitizer::order_data($request->get_params());

            // Update line items
            if (!empty($sanitized['line_items'])) {
                $order->remove_order_items();

                foreach ($sanitized['line_items'] as $item) {
                    if (empty($item['product_id'])) {
                        continue;
                    }

                    $product = wc_get_product($item['product_id']);
                    if (!$product) {
                        continue;
                    }

                    $order->add_product(
                        $product,
                        $item['quantity'] ?? 1,
                        [
                            'subtotal' => $item['subtotal'] ?? '',
                            'total' => $item['total'] ?? '',
                        ]
                    );
                }
            }

            // Update billing address
            if (!empty($sanitized['billing'])) {
                $order->set_address($sanitized['billing'], 'billing');
            }

            // Update shipping address
            if (!empty($sanitized['shipping'])) {
                $order->set_address($sanitized['shipping'], 'shipping');
            }

            // Update other order data
            if (isset($sanitized['customer_note'])) {
                $order->set_customer_note($sanitized['customer_note']);
            }

            if (isset($sanitized['payment_method'])) {
                $order->set_payment_method($sanitized['payment_method']);
            }

            if (isset($sanitized['status'])) {
                $order->set_status($sanitized['status']);
            }

            $order->calculate_totals();
            $order->save();

            return $this->format_response(
                $this->prepare_item_for_response($order, $request)
            );
        } catch (\Exception $e) {
            return $this->format_error(
                $e->getMessage(),
                400
            );
        }
    }

    /**
     * Delete order
     *
     * @param WP_REST_Request $request Full details about the request
     * @return WP_REST_Response|WP_Error
     */
    public function delete_item($request) {
        $order = wc_get_order($request['id']);

        if (!$order) {
            return $this->format_error(
                __('Order not found', 'floynk-for-woocommerce'),
                404
            );
        }

        $result = $order->delete(true);

        if (!$result) {
            return $this->format_error(
                __('Failed to delete order', 'floynk-for-woocommerce'),
                500
            );
        }

        return $this->format_response(
            ['deleted' => true, 'id' => $request['id']]
        );
    }

    /**
     * Update order status
     *
     * @param WP_REST_Request $request Full details about the request
     * @return WP_REST_Response|WP_Error
     */
    public function update_status($request) {
        $validation = $this->validate_request_data($request->get_params(), [
            'status' => ['required' => true, 'type' => 'string'],
        ]);

        if (is_wp_error($validation)) {
            return $validation;
        }

        $order = wc_get_order($request['id']);

        if (!$order) {
            return $this->format_error(
                __('Order not found', 'floynk-for-woocommerce'),
                404
            );
        }

        try {
            $sanitized_status = InputSanitizer::key($request['status']);
            $order->set_status($sanitized_status);
            $order->save();

            return $this->format_response(
                $this->prepare_item_for_response($order, $request)
            );
        } catch (\Exception $e) {
            return $this->format_error(
                $e->getMessage(),
                400
            );
        }
    }

    /**
     * Batch create, update, or delete orders
     *
     * Accepts arrays of orders to create, update, or delete in a single request.
     * Similar to WooCommerce REST API batch endpoint.
     *
     * @since 1.0.0
     * @param WP_REST_Request $request Full details about the request
     * @return WP_REST_Response|WP_Error
     */
    public function batch_items($request) {
        $validation = $this->validate_request_data($request->get_params(), [
            'create' => ['type' => 'array'],
            'update' => ['type' => 'array'],
            'delete' => ['type' => 'array'],
        ]);

        if (is_wp_error($validation)) {
            return $validation;
        }

        $result = [
            'created' => [],
            'updated' => [],
            'deleted' => [],
            'errors'  => [],
        ];

        // Process creation
        if (!empty($request['create'])) {
            foreach ($request['create'] as $index => $order_data) {
                $create_request = new WP_REST_Request('POST');
                $create_request->set_body_params($order_data);
                $response = $this->create_item($create_request);

                if (is_wp_error($response)) {
                    $result['errors'][] = [
                        'operation' => 'create',
                        'index'     => $index,
                        'error'     => $response->get_error_message(),
                    ];
                } else {
                    $result['created'][] = $response->get_data()['data'];
                }
            }
        }

        // Process updates
        if (!empty($request['update'])) {
            foreach ($request['update'] as $index => $order_data) {
                if (empty($order_data['id'])) {
                    $result['errors'][] = [
                        'operation' => 'update',
                        'index'     => $index,
                        'error'     => __('Missing order ID for update', 'floynk-for-woocommerce'),
                    ];
                    continue;
                }

                $update_request = new WP_REST_Request('PUT');
                $update_request->set_body_params($order_data);
                $update_request->set_param('id', $order_data['id']);
                $response = $this->update_item($update_request);

                if (is_wp_error($response)) {
                    $result['errors'][] = [
                        'operation' => 'update',
                        'index'     => $index,
                        'id'        => $order_data['id'],
                        'error'     => $response->get_error_message(),
                    ];
                } else {
                    $result['updated'][] = $response->get_data()['data'];
                }
            }
        }

        // Process deletions
        if (!empty($request['delete'])) {
            foreach ($request['delete'] as $index => $order_id) {
                $delete_request = new WP_REST_Request('DELETE');
                $delete_request->set_param('id', $order_id);
                $response = $this->delete_item($delete_request);

                if (is_wp_error($response)) {
                    $result['errors'][] = [
                        'operation' => 'delete',
                        'index'     => $index,
                        'id'        => $order_id,
                        'error'     => $response->get_error_message(),
                    ];
                } else {
                    $result['deleted'][] = $order_id;
                }
            }
        }

        return $this->format_response($result);
    }

    /**
     * Get sync status for a single order
     *
     * Returns Floynk synchronization information for an order.
     *
     * @since 1.0.0
     * @param WP_REST_Request $request Full details about the request
     * @return WP_REST_Response|WP_Error
     */
    public function get_sync_status($request) {
        $order = wc_get_order($request['id']);

        if (!$order) {
            return $this->format_error(
                __('Order not found', 'floynk-for-woocommerce'),
                404
            );
        }

        return $this->format_response([
            'id'        => $order->get_id(),
            'sync_info' => $this->get_order_sync_info($order),
        ]);
    }

    /**
     * Update sync status for a single order
     *
     * Allows setting Floynk synchronization status and related metadata.
     *
     * @since 1.0.0
     * @param WP_REST_Request $request Full details about the request
     * @return WP_REST_Response|WP_Error
     */
    public function update_sync_status($request) {
        $validation = $this->validate_request_data($request->get_params(), [
            'status' => [
                'required' => true,
                'type'     => 'string',
                'enum'     => ['pending', 'synced', 'failed', 'skipped'],
            ],
        ]);

        if (is_wp_error($validation)) {
            return $validation;
        }

        $order = wc_get_order($request['id']);

        if (!$order) {
            return $this->format_error(
                __('Order not found', 'floynk-for-woocommerce'),
                404
            );
        }

        try {
            $sync_status = InputSanitizer::key($request['status']);
            $order->update_meta_data('_floynk_sync_status', $sync_status);
            $order->update_meta_data('_floynk_last_sync', current_time('mysql', true));

            // Handle error message for failed status
            if ($sync_status === 'failed' && !empty($request['error_message'])) {
                $error_message = InputSanitizer::text($request['error_message']);
                $order->update_meta_data('_floynk_sync_error', $error_message);
            } elseif ($sync_status !== 'failed') {
                $order->delete_meta_data('_floynk_sync_error');
            }

            // Handle external ID (Floynk system ID)
            if (!empty($request['external_id'])) {
                $external_id = InputSanitizer::text($request['external_id']);
                $order->update_meta_data('_floynk_external_id', $external_id);
            }

            $order->save();

            return $this->format_response([
                'id'        => $order->get_id(),
                'sync_info' => $this->get_order_sync_info($order),
            ]);
        } catch (\Exception $e) {
            return $this->format_error(
                $e->getMessage(),
                400
            );
        }
    }

    /**
     * Get bulk sync status for multiple orders
     *
     * Returns sync status for multiple orders at once.
     * Accepts order IDs via query parameter.
     *
     * @since 1.0.0
     * @param WP_REST_Request $request Full details about the request
     * @return WP_REST_Response|WP_Error
     */
    public function get_bulk_sync_status($request) {
        $ids = $request->get_param('ids');
        $sync_status_filter = InputSanitizer::key($request->get_param('status'));

        $result = [
            'items'   => [],
            'summary' => [
                'total'   => 0,
                'synced'  => 0,
                'pending' => 0,
                'failed'  => 0,
                'skipped' => 0,
            ],
        ];

        // If specific IDs provided, get those orders
        if (!empty($ids)) {
            if (is_string($ids)) {
                $ids = array_map('absint', explode(',', $ids));
            } elseif (is_array($ids)) {
                $ids = array_map('absint', $ids);
            }

            foreach ($ids as $order_id) {
                $order = wc_get_order($order_id);
                if ($order) {
                    $sync_info = $this->get_order_sync_info($order);
                    $status = $sync_info['status'];

                    // Apply filter if specified
                    if ($sync_status_filter && $status !== $sync_status_filter) {
                        continue;
                    }

                    $result['items'][] = [
                        'id'        => $order_id,
                        'sync_info' => $sync_info,
                    ];

                    $result['summary']['total']++;
                    if (isset($result['summary'][$status])) {
                        $result['summary'][$status]++;
                    }
                }
            }
        } else {
            // Get orders with specific sync status or all
            $args = [
                'limit'  => $request->get_param('per_page') ?: 100,
                'page'   => $request->get_param('page') ?: 1,
                'status' => 'any',
            ];

            if ($sync_status_filter) {
                // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- intentional filter on indexed Floynk sync status meta; admin-only endpoint, low cardinality.
                $args['meta_key']   = '_floynk_sync_status';
                // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- intentional filter on indexed Floynk sync status meta; admin-only endpoint, low cardinality.
                $args['meta_value'] = $sync_status_filter;
            }

            $orders = wc_get_orders($args);

            foreach ($orders as $order) {
                $sync_info = $this->get_order_sync_info($order);
                $status = $sync_info['status'];

                $result['items'][] = [
                    'id'        => $order->get_id(),
                    'sync_info' => $sync_info,
                ];

                $result['summary']['total']++;
                if (isset($result['summary'][$status])) {
                    $result['summary'][$status]++;
                }
            }
        }

        return $this->format_response($result);
    }

    /**
     * Get Floynk sync information for an order
     *
     * @since 1.0.0
     * @param WC_Order $order Order object
     * @return array Sync information
     */
    private function get_order_sync_info($order) {
        return [
            'status'      => $order->get_meta('_floynk_sync_status') ?: 'pending',
            'last_sync'   => $order->get_meta('_floynk_last_sync') ?: null,
            'external_id' => $order->get_meta('_floynk_external_id') ?: null,
            'error'       => $order->get_meta('_floynk_sync_error') ?: null,
        ];
    }

    /**
     * Prepare item for response
     *
     * @since 1.0.0
     * @param WC_Order        $order   Order object
     * @param WP_REST_Request $request Request object
     * @return array
     */
    public function prepare_item_for_response($order, $request) {
        return [
            'id'                   => $order->get_id(),
            'status'               => $order->get_status(),
            'currency'             => $order->get_currency(),
            'date_created'         => wc_rest_prepare_date_response($order->get_date_created()),
            'date_modified'        => wc_rest_prepare_date_response($order->get_date_modified()),
            'discount_total'       => $order->get_discount_total(),
            'discount_tax'         => $order->get_discount_tax(),
            'shipping_total'       => $order->get_shipping_total(),
            'shipping_tax'         => $order->get_shipping_tax(),
            'cart_tax'             => $order->get_cart_tax(),
            'total'                => $order->get_total(),
            'total_tax'            => $order->get_total_tax(),
            'customer_id'          => $order->get_customer_id(),
            'customer_note'        => $order->get_customer_note(),
            'billing'              => [
                'first_name' => $order->get_billing_first_name(),
                'last_name'  => $order->get_billing_last_name(),
                'company'    => $order->get_billing_company(),
                'address_1'  => $order->get_billing_address_1(),
                'address_2'  => $order->get_billing_address_2(),
                'city'       => $order->get_billing_city(),
                'state'      => $order->get_billing_state(),
                'postcode'   => $order->get_billing_postcode(),
                'country'    => $order->get_billing_country(),
                'email'      => $order->get_billing_email(),
                'phone'      => $order->get_billing_phone(),
            ],
            'shipping'             => [
                'first_name' => $order->get_shipping_first_name(),
                'last_name'  => $order->get_shipping_last_name(),
                'company'    => $order->get_shipping_company(),
                'address_1'  => $order->get_shipping_address_1(),
                'address_2'  => $order->get_shipping_address_2(),
                'city'       => $order->get_shipping_city(),
                'state'      => $order->get_shipping_state(),
                'postcode'   => $order->get_shipping_postcode(),
                'country'    => $order->get_shipping_country(),
            ],
            'payment_method'       => $order->get_payment_method(),
            'payment_method_title' => $order->get_payment_method_title(),
            'transaction_id'       => $order->get_transaction_id(),
            'line_items'           => $this->get_line_items($order),
            'meta_data'            => $this->get_meta_data($order),
            'sync_info'            => $this->get_order_sync_info($order),
        ];
    }

    /**
     * Get order line items
     *
     * @param WC_Order $order Order object
     * @return array
     */
    private function get_line_items($order) {
        $items = [];

        foreach ($order->get_items() as $item_id => $item) {
            $product = $item->get_product();
            $items[] = [
                'id' => $item_id,
                'name' => $item->get_name(),
                'product_id' => $item->get_product_id(),
                'variation_id' => $item->get_variation_id(),
                'quantity' => $item->get_quantity(),
                'tax_class' => $item->get_tax_class(),
                'subtotal' => $item->get_subtotal(),
                'subtotal_tax' => $item->get_subtotal_tax(),
                'total' => $item->get_total(),
                'total_tax' => $item->get_total_tax(),
                'sku' => $product ? $product->get_sku() : '',
                'price' => $product ? $product->get_price() : '',
            ];
        }

        return $items;
    }

    /**
     * Get order meta data
     *
     * @param WC_Order $order Order object
     * @return array
     */
    private function get_meta_data($order) {
        $meta_data = [];
        foreach ($order->get_meta_data() as $meta) {
            $meta_data[] = [
                'id' => $meta->id,
                'key' => $meta->key,
                'value' => $meta->value,
            ];
        }
        return $meta_data;
    }
}
