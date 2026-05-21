<?php
namespace Floynk\Core\Api;

use WP_REST_Server;
use WP_REST_Request;
use WP_REST_Response;
use WP_Error;
use WC_Product;
use WC_Product_Simple;
use WC_Product_Variable;
use Floynk\Core\Capabilities;
use Floynk\Core\Security\InputSanitizer;

/**
 * Products REST API Controller
 *
 * Handles REST API endpoints for product management and synchronization.
 * Provides endpoints for:
 * - CRUD operations on WooCommerce products
 * - Filtering and searching products
 * - Bulk operations (create, update, delete)
 * - Syncing products with Floynk platform
 *
 * @package    Floynk
 * @subpackage Floynk/Core/Api
 * @since      1.0.0
 */
class ProductsController extends BaseController {
    /**
     * Required capability for this controller.
     * Uses product management capability.
     *
     * @var string
     */
    protected $required_capability = Capabilities::MANAGE_PRODUCTS;

    /**
     * Allowed product types for validation.
     *
     * @var array
     */
    protected $allowed_product_types = ['simple', 'variable', 'grouped', 'external'];

    /**
     * Allowed stock statuses for filtering.
     *
     * @var array
     */
    protected $allowed_stock_statuses = ['instock', 'outofstock', 'onbackorder'];

    /**
     * Allowed product statuses for filtering.
     *
     * @var array
     */
    protected $allowed_statuses = ['publish', 'draft', 'pending', 'private', 'trash', 'any'];

    /**
     * Allowed orderby values for sorting.
     *
     * @var array
     */
    protected $allowed_orderby = ['date', 'id', 'title', 'slug', 'price', 'modified', 'menu_order', 'name'];

    /**
     * Constructor
     */
    public function __construct() {
        $this->resource_name = 'products';
        parent::__construct();
    }

    /**
     * Register routes
     */
    public function register_routes() {
        // Collection routes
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
                    'args'                => $this->get_create_item_args(),
                ],
            ]
        );

        // Single item routes
        register_rest_route(
            $this->namespace,
            '/' . $this->resource_name . '/(?P<id>[\d]+)',
            [
                [
                    'methods'             => WP_REST_Server::READABLE,
                    'callback'            => [$this, 'get_item'],
                    'permission_callback' => [$this, 'check_admin_permissions'],
                    'args'                => [
                        'id' => [
                            'description' => __('Unique identifier for the product.', 'floynk-for-woocommerce'),
                            'type'        => 'integer',
                            'required'    => true,
                        ],
                    ],
                ],
                [
                    'methods'             => WP_REST_Server::EDITABLE,
                    'callback'            => [$this, 'update_item'],
                    'permission_callback' => [$this, 'check_admin_permissions'],
                    'args'                => $this->get_update_item_args(),
                ],
                [
                    'methods'             => WP_REST_Server::DELETABLE,
                    'callback'            => [$this, 'delete_item'],
                    'permission_callback' => [$this, 'check_admin_permissions'],
                    'args'                => [
                        'id' => [
                            'description' => __('Unique identifier for the product.', 'floynk-for-woocommerce'),
                            'type'        => 'integer',
                            'required'    => true,
                        ],
                        'force' => [
                            'description' => __('Whether to bypass trash and force deletion.', 'floynk-for-woocommerce'),
                            'type'        => 'boolean',
                            'default'     => false,
                        ],
                    ],
                ],
            ]
        );

        // Batch operations route
        register_rest_route(
            $this->namespace,
            '/' . $this->resource_name . '/batch',
            [
                [
                    'methods'             => WP_REST_Server::EDITABLE,
                    'callback'            => [$this, 'batch_items'],
                    'permission_callback' => [$this, 'check_admin_permissions'],
                    'args'                => [
                        'create' => [
                            'description' => __('Products to create.', 'floynk-for-woocommerce'),
                            'type'        => 'array',
                            'items'       => ['type' => 'object'],
                        ],
                        'update' => [
                            'description' => __('Products to update.', 'floynk-for-woocommerce'),
                            'type'        => 'array',
                            'items'       => ['type' => 'object'],
                        ],
                        'delete' => [
                            'description' => __('Product IDs to delete.', 'floynk-for-woocommerce'),
                            'type'        => 'array',
                            'items'       => ['type' => 'integer'],
                        ],
                    ],
                ],
            ]
        );

        // Sync route for Floynk integration
        register_rest_route(
            $this->namespace,
            '/' . $this->resource_name . '/sync',
            [
                [
                    'methods'             => WP_REST_Server::CREATABLE,
                    'callback'            => [$this, 'sync_products'],
                    'permission_callback' => [$this, 'check_admin_permissions'],
                    'args'                => [
                        'product_ids' => [
                            'description' => __('Specific product IDs to sync. If empty, syncs all eligible products.', 'floynk-for-woocommerce'),
                            'type'        => 'array',
                            'items'       => ['type' => 'integer'],
                            'default'     => [],
                        ],
                        'force' => [
                            'description' => __('Force sync even if products are already synced.', 'floynk-for-woocommerce'),
                            'type'        => 'boolean',
                            'default'     => false,
                        ],
                    ],
                ],
            ]
        );

        // Sync status route
        register_rest_route(
            $this->namespace,
            '/' . $this->resource_name . '/sync/status',
            [
                [
                    'methods'             => WP_REST_Server::READABLE,
                    'callback'            => [$this, 'get_sync_status'],
                    'permission_callback' => [$this, 'check_admin_permissions'],
                ],
            ]
        );

        // Product sync status for individual products
        register_rest_route(
            $this->namespace,
            '/' . $this->resource_name . '/(?P<id>[\d]+)/sync-status',
            [
                [
                    'methods'             => WP_REST_Server::READABLE,
                    'callback'            => [$this, 'get_product_sync_status'],
                    'permission_callback' => [$this, 'check_admin_permissions'],
                    'args'                => [
                        'id' => [
                            'description' => __('Unique identifier for the product.', 'floynk-for-woocommerce'),
                            'type'        => 'integer',
                            'required'    => true,
                        ],
                    ],
                ],
            ]
        );
    }

    /**
     * Get collection parameters for filtering and pagination.
     *
     * @since 1.0.0
     * @return array Collection parameters.
     */
    public function get_collection_params() {
        $params = parent::get_collection_params();

        $params['status'] = [
            'description'       => __('Limit result set to products with a specific status.', 'floynk-for-woocommerce'),
            'type'              => 'string',
            'default'           => 'publish',
            'enum'              => $this->allowed_statuses,
            'sanitize_callback' => 'sanitize_key',
            'validate_callback' => 'rest_validate_request_arg',
        ];

        $params['type'] = [
            'description'       => __('Limit result set to products of a specific type.', 'floynk-for-woocommerce'),
            'type'              => 'string',
            'enum'              => $this->allowed_product_types,
            'sanitize_callback' => 'sanitize_key',
            'validate_callback' => 'rest_validate_request_arg',
        ];

        $params['category'] = [
            'description'       => __('Limit result set to products in a specific category ID.', 'floynk-for-woocommerce'),
            'type'              => 'integer',
            'sanitize_callback' => 'absint',
            'validate_callback' => 'rest_validate_request_arg',
        ];

        $params['tag'] = [
            'description'       => __('Limit result set to products with a specific tag ID.', 'floynk-for-woocommerce'),
            'type'              => 'integer',
            'sanitize_callback' => 'absint',
            'validate_callback' => 'rest_validate_request_arg',
        ];

        $params['sku'] = [
            'description'       => __('Limit result set to products with a specific SKU.', 'floynk-for-woocommerce'),
            'type'              => 'string',
            'sanitize_callback' => 'sanitize_text_field',
            'validate_callback' => 'rest_validate_request_arg',
        ];

        $params['stock_status'] = [
            'description'       => __('Limit result set to products with a specific stock status.', 'floynk-for-woocommerce'),
            'type'              => 'string',
            'enum'              => $this->allowed_stock_statuses,
            'sanitize_callback' => 'sanitize_key',
            'validate_callback' => 'rest_validate_request_arg',
        ];

        $params['featured'] = [
            'description'       => __('Limit result set to featured products.', 'floynk-for-woocommerce'),
            'type'              => 'boolean',
            'sanitize_callback' => 'rest_sanitize_boolean',
            'validate_callback' => 'rest_validate_request_arg',
        ];

        $params['on_sale'] = [
            'description'       => __('Limit result set to products on sale.', 'floynk-for-woocommerce'),
            'type'              => 'boolean',
            'sanitize_callback' => 'rest_sanitize_boolean',
            'validate_callback' => 'rest_validate_request_arg',
        ];

        $params['min_price'] = [
            'description'       => __('Limit result set to products with a minimum price.', 'floynk-for-woocommerce'),
            'type'              => 'number',
            'sanitize_callback' => 'floatval',
            'validate_callback' => 'rest_validate_request_arg',
        ];

        $params['max_price'] = [
            'description'       => __('Limit result set to products with a maximum price.', 'floynk-for-woocommerce'),
            'type'              => 'number',
            'sanitize_callback' => 'floatval',
            'validate_callback' => 'rest_validate_request_arg',
        ];

        $params['sync_status'] = [
            'description'       => __('Limit result set to products with a specific Floynk sync status.', 'floynk-for-woocommerce'),
            'type'              => 'string',
            'enum'              => ['synced', 'pending', 'failed', 'never'],
            'sanitize_callback' => 'sanitize_key',
            'validate_callback' => 'rest_validate_request_arg',
        ];

        $params['include'] = [
            'description'       => __('Limit result set to specific product IDs.', 'floynk-for-woocommerce'),
            'type'              => 'array',
            'items'             => ['type' => 'integer'],
            'default'           => [],
            'sanitize_callback' => function($value) {
                return array_map('absint', (array) $value);
            },
        ];

        // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- REST endpoint argument schema, mirrors core WP REST API; not a WP_Query call.
        $params['exclude'] = [
            'description'       => __('Exclude specific product IDs from result set.', 'floynk-for-woocommerce'),
            'type'              => 'array',
            'items'             => ['type' => 'integer'],
            'default'           => [],
            'sanitize_callback' => function($value) {
                return array_map('absint', (array) $value);
            },
        ];

        return $params;
    }

    /**
     * Get arguments for create item endpoint.
     *
     * @since 1.0.0
     * @return array Endpoint arguments.
     */
    protected function get_create_item_args() {
        return [
            'name' => [
                'description'       => __('Product name.', 'floynk-for-woocommerce'),
                'type'              => 'string',
                'required'          => true,
                'sanitize_callback' => 'sanitize_text_field',
            ],
            'type' => [
                'description'       => __('Product type.', 'floynk-for-woocommerce'),
                'type'              => 'string',
                'default'           => 'simple',
                'enum'              => $this->allowed_product_types,
                'sanitize_callback' => 'sanitize_key',
            ],
            'regular_price' => [
                'description'       => __('Product regular price.', 'floynk-for-woocommerce'),
                'type'              => 'string',
                'required'          => true,
            ],
            'sale_price' => [
                'description' => __('Product sale price.', 'floynk-for-woocommerce'),
                'type'        => 'string',
            ],
            'description' => [
                'description' => __('Product description.', 'floynk-for-woocommerce'),
                'type'        => 'string',
            ],
            'short_description' => [
                'description' => __('Product short description.', 'floynk-for-woocommerce'),
                'type'        => 'string',
            ],
            'sku' => [
                'description'       => __('Unique SKU.', 'floynk-for-woocommerce'),
                'type'              => 'string',
                'sanitize_callback' => 'sanitize_text_field',
            ],
            'manage_stock' => [
                'description' => __('Stock management at product level.', 'floynk-for-woocommerce'),
                'type'        => 'boolean',
                'default'     => false,
            ],
            'stock_quantity' => [
                'description' => __('Stock quantity.', 'floynk-for-woocommerce'),
                'type'        => 'integer',
            ],
            'stock_status' => [
                'description' => __('Stock status.', 'floynk-for-woocommerce'),
                'type'        => 'string',
                'enum'        => $this->allowed_stock_statuses,
            ],
            'categories' => [
                'description' => __('List of category IDs.', 'floynk-for-woocommerce'),
                'type'        => 'array',
                'items'       => ['type' => 'integer'],
            ],
            'tags' => [
                'description' => __('List of tag IDs.', 'floynk-for-woocommerce'),
                'type'        => 'array',
                'items'       => ['type' => 'integer'],
            ],
        ];
    }

    /**
     * Get arguments for update item endpoint.
     *
     * @since 1.0.0
     * @return array Endpoint arguments.
     */
    protected function get_update_item_args() {
        $args = $this->get_create_item_args();

        // None of the fields are required for update
        foreach ($args as $key => $arg) {
            $args[$key]['required'] = false;
        }

        $args['id'] = [
            'description' => __('Unique identifier for the product.', 'floynk-for-woocommerce'),
            'type'        => 'integer',
            'required'    => true,
        ];

        return $args;
    }

    /**
     * Get products with filtering and pagination support.
     *
     * @since 1.0.0
     * @param WP_REST_Request $request Full details about the request.
     * @return WP_REST_Response|WP_Error Response object on success, WP_Error on failure.
     */
    public function get_items($request) {
        // Build query arguments
        $args = $this->build_query_args($request);

        // Get products
        $products = wc_get_products($args);

        // Get total count for pagination
        $count_args = $args;
        $count_args['limit'] = -1;
        $count_args['return'] = 'ids';
        $total_products = wc_get_products($count_args);
        $total_items = count($total_products);

        // Prepare response data
        $data = [];
        foreach ($products as $product) {
            $data[] = $this->prepare_item_for_response($product, $request);
        }

        // Get pagination params
        $pagination = $this->get_pagination_params($request);

        return $this->format_paginated_response(
            $data,
            $total_items,
            $pagination['page'],
            $pagination['per_page']
        );
    }

    /**
     * Build WooCommerce query arguments from request parameters.
     *
     * @since 1.0.0
     * @param WP_REST_Request $request Request object.
     * @return array Query arguments for wc_get_products().
     */
    protected function build_query_args($request) {
        $pagination = $this->get_pagination_params($request);

        $args = [
            'limit'   => $pagination['per_page'],
            'page'    => $pagination['page'],
            'orderby' => $request->get_param('orderby') ?: 'date',
            'order'   => strtoupper($request->get_param('order') ?: 'DESC'),
        ];

        // Status filter
        $status = $request->get_param('status');
        if ($status && $status !== 'any') {
            $args['status'] = $status;
        }

        // Product type filter
        $type = $request->get_param('type');
        if ($type) {
            $args['type'] = $type;
        }

        // Category filter
        $category = $request->get_param('category');
        if ($category) {
            $args['category'] = [$category];
        }

        // Tag filter
        $tag = $request->get_param('tag');
        if ($tag) {
            $args['tag'] = [$tag];
        }

        // SKU filter
        $sku = $request->get_param('sku');
        if ($sku) {
            $args['sku'] = $sku;
        }

        // Stock status filter
        $stock_status = $request->get_param('stock_status');
        if ($stock_status) {
            $args['stock_status'] = $stock_status;
        }

        // Featured filter
        $featured = $request->get_param('featured');
        if ($featured !== null) {
            $args['featured'] = $featured;
        }

        // Search filter
        $search = $request->get_param('search');
        if ($search) {
            $args['s'] = $search;
        }

        // Include specific products
        $include = $request->get_param('include');
        if (!empty($include)) {
            $args['include'] = $include;
        }

        // Exclude specific products
        $exclude = $request->get_param('exclude');
        if (!empty($exclude)) {
            // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- intentional client-supplied exclusion list passed through to wc_get_products.
            $args['exclude'] = $exclude;
        }

        // Price range filter (requires custom meta query)
        $min_price = $request->get_param('min_price');
        $max_price = $request->get_param('max_price');
        if ($min_price !== null || $max_price !== null) {
            $args = $this->add_price_filter_args($args, $min_price, $max_price);
        }

        // On sale filter
        $on_sale = $request->get_param('on_sale');
        if ($on_sale !== null && $on_sale) {
            $args['include'] = $this->get_on_sale_product_ids($args);
            if (empty($args['include'])) {
                // No products on sale, return empty result
                $args['include'] = [0];
            }
        }

        // Sync status filter (custom meta)
        $sync_status = $request->get_param('sync_status');
        if ($sync_status) {
            $args = $this->add_sync_status_filter_args($args, $sync_status);
        }

        return $args;
    }

    /**
     * Add price filter arguments to query.
     *
     * @since 1.0.0
     * @param array      $args      Existing query arguments.
     * @param float|null $min_price Minimum price.
     * @param float|null $max_price Maximum price.
     * @return array Modified query arguments.
     */
    protected function add_price_filter_args($args, $min_price, $max_price) {
        if (!isset($args['meta_query'])) {
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- intentional price range filter on _price meta; admin-only product listing endpoint.
            $args['meta_query'] = [];
        }

        if ($min_price !== null) {
            $args['meta_query'][] = [
                'key'     => '_price',
                'value'   => $min_price,
                'compare' => '>=',
                'type'    => 'DECIMAL(10,2)',
            ];
        }

        if ($max_price !== null) {
            $args['meta_query'][] = [
                'key'     => '_price',
                'value'   => $max_price,
                'compare' => '<=',
                'type'    => 'DECIMAL(10,2)',
            ];
        }

        if (count($args['meta_query']) > 1) {
            $args['meta_query']['relation'] = 'AND';
        }

        return $args;
    }

    /**
     * Get product IDs that are on sale.
     *
     * @since 1.0.0
     * @param array $args Base query arguments.
     * @return array Product IDs on sale.
     */
    protected function get_on_sale_product_ids($args) {
        $on_sale_ids = wc_get_product_ids_on_sale();

        // If we have existing include filter, intersect
        if (!empty($args['include'])) {
            return array_intersect($args['include'], $on_sale_ids);
        }

        return $on_sale_ids;
    }

    /**
     * Add sync status filter arguments to query.
     *
     * @since 1.0.0
     * @param array  $args        Existing query arguments.
     * @param string $sync_status Sync status to filter by.
     * @return array Modified query arguments.
     */
    protected function add_sync_status_filter_args($args, $sync_status) {
        if (!isset($args['meta_query'])) {
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- intentional filter on _floynk_sync_status meta; admin-only product listing endpoint.
            $args['meta_query'] = [];
        }

        if ($sync_status === 'never') {
            // Products that have never been synced (meta doesn't exist)
            $args['meta_query'][] = [
                'key'     => '_floynk_sync_status',
                'compare' => 'NOT EXISTS',
            ];
        } else {
            $args['meta_query'][] = [
                'key'     => '_floynk_sync_status',
                'value'   => $sync_status,
                'compare' => '=',
            ];
        }

        return $args;
    }

    /**
     * Get single product.
     *
     * @since 1.0.0
     * @param WP_REST_Request $request Full details about the request.
     * @return WP_REST_Response|WP_Error Response object on success, WP_Error on failure.
     */
    public function get_item($request) {
        $product_id = absint($request['id']);
        $product = wc_get_product($product_id);

        if (!$product) {
            return $this->format_not_found(__('Product', 'floynk-for-woocommerce'));
        }

        return $this->format_response(
            $this->prepare_item_for_response($product, $request)
        );
    }

    /**
     * Create a new product.
     *
     * @since 1.0.0
     * @param WP_REST_Request $request Full details about the request.
     * @return WP_REST_Response|WP_Error Response object on success, WP_Error on failure.
     */
    public function create_item($request) {
        // Validate required fields
        $validation = $this->validate_request_data($request->get_params(), [
            'name' => ['required' => true, 'type' => 'string', 'min_length' => 1],
            'regular_price' => ['required' => true],
        ]);

        if (is_wp_error($validation)) {
            return $this->format_validation_error($validation);
        }

        try {
            // Sanitize input data
            $sanitized = InputSanitizer::product_data($request->get_params());

            // Create product based on type
            $product_type = InputSanitizer::product_type($request->get_param('type') ?: 'simple');
            $product = $this->create_product_by_type($product_type);

            // Set basic properties
            $this->set_product_properties($product, $sanitized);

            // Set categories if provided
            $categories = $request->get_param('categories');
            if (!empty($categories) && is_array($categories)) {
                $product->set_category_ids(array_map('absint', $categories));
            }

            // Set tags if provided
            $tags = $request->get_param('tags');
            if (!empty($tags) && is_array($tags)) {
                $product->set_tag_ids(array_map('absint', $tags));
            }

            // Save product
            $product_id = $product->save();

            if (!$product_id) {
                return $this->format_error(
                    __('Failed to create product.', 'floynk-for-woocommerce'),
                    500,
                    [],
                    'floynk_product_create_failed'
                );
            }

            // Set initial sync status
            update_post_meta($product_id, '_floynk_sync_status', 'pending');

            // Reload product to get all data
            $product = wc_get_product($product_id);

            /**
             * Fires after a product is created via the REST API.
             *
             * @since 1.0.0
             * @param WC_Product      $product  The created product.
             * @param WP_REST_Request $request  Request object.
             */
            do_action('floynk_rest_product_created', $product, $request);

            return $this->format_response(
                $this->prepare_item_for_response($product, $request),
                201
            );
        } catch (\Exception $e) {
            return $this->handle_exception($e, 400);
        }
    }

    /**
     * Create product object by type.
     *
     * @since 1.0.0
     * @param string $type Product type.
     * @return WC_Product Product object.
     */
    protected function create_product_by_type($type) {
        switch ($type) {
            case 'variable':
                return new WC_Product_Variable();
            case 'grouped':
                return new \WC_Product_Grouped();
            case 'external':
                return new \WC_Product_External();
            case 'simple':
            default:
                return new WC_Product_Simple();
        }
    }

    /**
     * Set product properties from sanitized data.
     *
     * @since 1.0.0
     * @param WC_Product $product   Product object.
     * @param array      $sanitized Sanitized data.
     */
    protected function set_product_properties($product, $sanitized) {
        if (isset($sanitized['name'])) {
            $product->set_name($sanitized['name']);
        }

        if (isset($sanitized['regular_price'])) {
            $product->set_regular_price($sanitized['regular_price']);
        }

        if (isset($sanitized['sale_price'])) {
            $product->set_sale_price($sanitized['sale_price']);
        }

        if (isset($sanitized['description'])) {
            $product->set_description($sanitized['description']);
        }

        if (isset($sanitized['short_description'])) {
            $product->set_short_description($sanitized['short_description']);
        }

        if (isset($sanitized['sku'])) {
            $product->set_sku($sanitized['sku']);
        }

        if (isset($sanitized['manage_stock'])) {
            $product->set_manage_stock($sanitized['manage_stock']);
        }

        if (isset($sanitized['stock_quantity'])) {
            $product->set_stock_quantity($sanitized['stock_quantity']);
        }

        // Stock status
        if (isset($sanitized['stock_status'])) {
            $product->set_stock_status($sanitized['stock_status']);
        }
    }

    /**
     * Update an existing product.
     *
     * @since 1.0.0
     * @param WP_REST_Request $request Full details about the request.
     * @return WP_REST_Response|WP_Error Response object on success, WP_Error on failure.
     */
    public function update_item($request) {
        $product_id = absint($request['id']);
        $product = wc_get_product($product_id);

        if (!$product) {
            return $this->format_not_found(__('Product', 'floynk-for-woocommerce'));
        }

        try {
            // Sanitize input data
            $sanitized = InputSanitizer::product_data($request->get_params());

            // Set product properties
            $this->set_product_properties($product, $sanitized);

            // Update categories if provided
            $categories = $request->get_param('categories');
            if ($categories !== null && is_array($categories)) {
                $product->set_category_ids(array_map('absint', $categories));
            }

            // Update tags if provided
            $tags = $request->get_param('tags');
            if ($tags !== null && is_array($tags)) {
                $product->set_tag_ids(array_map('absint', $tags));
            }

            // Save product
            $product->save();

            // Mark as pending sync since it was modified
            update_post_meta($product_id, '_floynk_sync_status', 'pending');

            // Reload product to get updated data
            $product = wc_get_product($product_id);

            /**
             * Fires after a product is updated via the REST API.
             *
             * @since 1.0.0
             * @param WC_Product      $product  The updated product.
             * @param WP_REST_Request $request  Request object.
             */
            do_action('floynk_rest_product_updated', $product, $request);

            return $this->format_response(
                $this->prepare_item_for_response($product, $request)
            );
        } catch (\Exception $e) {
            return $this->handle_exception($e, 400);
        }
    }

    /**
     * Delete a product.
     *
     * @since 1.0.0
     * @param WP_REST_Request $request Full details about the request.
     * @return WP_REST_Response|WP_Error Response object on success, WP_Error on failure.
     */
    public function delete_item($request) {
        $product_id = absint($request['id']);
        $product = wc_get_product($product_id);

        if (!$product) {
            return $this->format_not_found(__('Product', 'floynk-for-woocommerce'));
        }

        $force = $request->get_param('force') ?: false;

        // Store product data before deletion
        $previous_data = $this->prepare_item_for_response($product, $request);

        try {
            $result = $product->delete($force);

            if (!$result) {
                return $this->format_error(
                    __('Failed to delete product.', 'floynk-for-woocommerce'),
                    500,
                    [],
                    'floynk_product_delete_failed'
                );
            }

            /**
             * Fires after a product is deleted via the REST API.
             *
             * @since 1.0.0
             * @param int             $product_id    The deleted product ID.
             * @param array           $previous_data The product data before deletion.
             * @param WP_REST_Request $request       Request object.
             */
            do_action('floynk_rest_product_deleted', $product_id, $previous_data, $request);

            return $this->format_response([
                'deleted'  => true,
                'id'       => $product_id,
                'previous' => $previous_data,
            ]);
        } catch (\Exception $e) {
            return $this->handle_exception($e, 500);
        }
    }

    /**
     * Batch create, update, or delete products.
     *
     * @since 1.0.0
     * @param WP_REST_Request $request Full details about the request.
     * @return WP_REST_Response|WP_Error Response object on success, WP_Error on failure.
     */
    public function batch_items($request) {
        $result = [
            'created' => [],
            'updated' => [],
            'deleted' => [],
            'errors'  => [],
        ];

        // Limit batch size to prevent timeouts
        $max_batch_size = apply_filters('floynk_products_batch_limit', 100);

        // Process creation
        $create_items = $request->get_param('create') ?: [];
        if (!empty($create_items)) {
            $create_items = array_slice($create_items, 0, $max_batch_size);

            foreach ($create_items as $index => $product_data) {
                $create_request = new WP_REST_Request('POST');
                $create_request->set_body_params($product_data);
                $response = $this->create_item($create_request);

                if (is_wp_error($response)) {
                    $result['errors'][] = [
                        'operation' => 'create',
                        'index'     => $index,
                        'code'      => $response->get_error_code(),
                        'message'   => $response->get_error_message(),
                    ];
                } else {
                    $response_data = $response->get_data();
                    $result['created'][] = $response_data['data'] ?? $response_data;
                }
            }
        }

        // Process updates
        $update_items = $request->get_param('update') ?: [];
        if (!empty($update_items)) {
            $update_items = array_slice($update_items, 0, $max_batch_size);

            foreach ($update_items as $index => $product_data) {
                if (empty($product_data['id'])) {
                    $result['errors'][] = [
                        'operation' => 'update',
                        'index'     => $index,
                        'code'      => 'missing_id',
                        'message'   => __('Product ID is required for update.', 'floynk-for-woocommerce'),
                    ];
                    continue;
                }

                $update_request = new WP_REST_Request('PUT');
                $update_request->set_body_params($product_data);
                $update_request->set_param('id', absint($product_data['id']));
                $response = $this->update_item($update_request);

                if (is_wp_error($response)) {
                    $result['errors'][] = [
                        'operation'  => 'update',
                        'index'      => $index,
                        'product_id' => $product_data['id'],
                        'code'       => $response->get_error_code(),
                        'message'    => $response->get_error_message(),
                    ];
                } else {
                    $response_data = $response->get_data();
                    $result['updated'][] = $response_data['data'] ?? $response_data;
                }
            }
        }

        // Process deletions
        $delete_items = $request->get_param('delete') ?: [];
        if (!empty($delete_items)) {
            $delete_items = array_slice($delete_items, 0, $max_batch_size);

            foreach ($delete_items as $index => $product_id) {
                $product_id = absint($product_id);
                if (!$product_id) {
                    $result['errors'][] = [
                        'operation' => 'delete',
                        'index'     => $index,
                        'code'      => 'invalid_id',
                        'message'   => __('Invalid product ID.', 'floynk-for-woocommerce'),
                    ];
                    continue;
                }

                $delete_request = new WP_REST_Request('DELETE');
                $delete_request->set_param('id', $product_id);
                $delete_request->set_param('force', true);
                $response = $this->delete_item($delete_request);

                if (is_wp_error($response)) {
                    $result['errors'][] = [
                        'operation'  => 'delete',
                        'index'      => $index,
                        'product_id' => $product_id,
                        'code'       => $response->get_error_code(),
                        'message'    => $response->get_error_message(),
                    ];
                } else {
                    $result['deleted'][] = $product_id;
                }
            }
        }

        /**
         * Fires after batch operations are completed.
         *
         * @since 1.0.0
         * @param array           $result  Batch operation results.
         * @param WP_REST_Request $request Request object.
         */
        do_action('floynk_rest_products_batch_completed', $result, $request);

        return $this->format_response([
            'created' => $result['created'],
            'updated' => $result['updated'],
            'deleted' => $result['deleted'],
            'errors'  => $result['errors'],
            'summary' => [
                'created_count' => count($result['created']),
                'updated_count' => count($result['updated']),
                'deleted_count' => count($result['deleted']),
                'error_count'   => count($result['errors']),
            ],
        ]);
    }

    /**
     * Prepare product data for response.
     *
     * @since 1.0.0
     * @param WC_Product      $product Product object.
     * @param WP_REST_Request $request Request object.
     * @return array Formatted product data.
     */
    public function prepare_item_for_response($product, $request) {
        $product_id = $product->get_id();

        $data = [
            'id'                => $product_id,
            'name'              => $product->get_name(),
            'slug'              => $product->get_slug(),
            'type'              => $product->get_type(),
            'status'            => $product->get_status(),
            'featured'          => $product->get_featured(),
            'description'       => $product->get_description(),
            'short_description' => $product->get_short_description(),
            'sku'               => $product->get_sku(),
            'price'             => $product->get_price(),
            'regular_price'     => $product->get_regular_price(),
            'sale_price'        => $product->get_sale_price(),
            'on_sale'           => $product->is_on_sale(),
            'date_created'      => wc_rest_prepare_date_response($product->get_date_created()),
            'date_modified'     => wc_rest_prepare_date_response($product->get_date_modified()),
            'stock_quantity'    => $product->get_stock_quantity(),
            'stock_status'      => $product->get_stock_status(),
            'manage_stock'      => $product->get_manage_stock(),
            'weight'            => $product->get_weight(),
            'dimensions'        => [
                'length' => $product->get_length(),
                'width'  => $product->get_width(),
                'height' => $product->get_height(),
            ],
            'categories'        => $this->get_taxonomy_terms($product, 'product_cat'),
            'tags'              => $this->get_taxonomy_terms($product, 'product_tag'),
            'images'            => $this->get_product_images($product),
            'permalink'         => $product->get_permalink(),
        ];

        // Add Floynk sync metadata
        $data['floynk_sync'] = [
            'status'     => get_post_meta($product_id, '_floynk_sync_status', true) ?: 'never',
            'last_sync'  => get_post_meta($product_id, '_floynk_last_sync', true) ?: null,
            'sync_error' => get_post_meta($product_id, '_floynk_sync_error', true) ?: null,
        ];

        /**
         * Filter product response data.
         *
         * @since 1.0.0
         * @param array           $data    Response data.
         * @param WC_Product      $product Product object.
         * @param WP_REST_Request $request Request object.
         */
        return apply_filters('floynk_rest_prepare_product', $data, $product, $request);
    }

    /**
     * Get taxonomy terms for a product.
     *
     * @since 1.0.0
     * @param WC_Product $product  Product object.
     * @param string     $taxonomy Taxonomy name.
     * @return array Array of term data.
     */
    protected function get_taxonomy_terms($product, $taxonomy) {
        $terms = get_the_terms($product->get_id(), $taxonomy);

        if (!$terms || is_wp_error($terms)) {
            return [];
        }

        return array_map(function($term) {
            return [
                'id'   => $term->term_id,
                'name' => $term->name,
                'slug' => $term->slug,
            ];
        }, $terms);
    }

    /**
     * Get product images.
     *
     * @since 1.0.0
     * @param WC_Product $product Product object.
     * @return array Array of image data.
     */
    protected function get_product_images($product) {
        $images = [];

        // Featured image
        $image_id = $product->get_image_id();
        if ($image_id) {
            $images[] = [
                'id'       => $image_id,
                'src'      => wp_get_attachment_url($image_id),
                'alt'      => get_post_meta($image_id, '_wp_attachment_image_alt', true),
                'position' => 0,
            ];
        }

        // Gallery images
        $gallery_ids = $product->get_gallery_image_ids();
        foreach ($gallery_ids as $position => $gallery_id) {
            $images[] = [
                'id'       => $gallery_id,
                'src'      => wp_get_attachment_url($gallery_id),
                'alt'      => get_post_meta($gallery_id, '_wp_attachment_image_alt', true),
                'position' => $position + 1,
            ];
        }

        return $images;
    }

    /**
     * Sync products with Floynk platform.
     *
     * @since 1.0.0
     * @param WP_REST_Request $request Full details about the request.
     * @return WP_REST_Response|WP_Error Response object on success, WP_Error on failure.
     */
    public function sync_products($request) {
        $product_ids = $request->get_param('product_ids') ?: [];
        $force = $request->get_param('force') ?: false;

        // Sanitize product IDs
        $product_ids = array_map('absint', $product_ids);
        $product_ids = array_filter($product_ids);

        try {
            // Get ProductSyncService
            $api_client = new ApiClient();
            $sync_service = new \Floynk\Services\ProductSyncService($api_client);

            // If specific product IDs provided, sync only those
            if (!empty($product_ids)) {
                $result = $this->sync_specific_products($product_ids, $sync_service, $force);
            } else {
                // Run full sync
                $result = $sync_service->run_sync();
            }

            /**
             * Fires after product sync is completed.
             *
             * @since 1.0.0
             * @param array           $result  Sync result.
             * @param WP_REST_Request $request Request object.
             */
            do_action('floynk_rest_products_synced', $result, $request);

            return $this->format_response($result);
        } catch (\Exception $e) {
            return $this->handle_exception($e, 500);
        }
    }

    /**
     * Sync specific products by ID.
     *
     * @since 1.0.0
     * @param array                              $product_ids  Product IDs to sync.
     * @param \Floynk\Services\ProductSyncService $sync_service Sync service instance.
     * @param bool                               $force        Whether to force sync.
     * @return array Sync result.
     */
    protected function sync_specific_products($product_ids, $sync_service, $force = false) {
        $result = [
            'status'    => 'completed',
            'attempted' => 0,
            'succeeded' => 0,
            'failed'    => 0,
            'products'  => [],
        ];

        $api_client = new ApiClient();

        foreach ($product_ids as $product_id) {
            $product = wc_get_product($product_id);
            if (!$product) {
                $result['failed']++;
                $result['products'][] = [
                    'id'      => $product_id,
                    'status'  => 'failed',
                    'message' => __('Product not found.', 'floynk-for-woocommerce'),
                ];
                continue;
            }

            // Check if already synced and not forcing
            $current_status = get_post_meta($product_id, '_floynk_sync_status', true);
            if ($current_status === 'synced' && !$force) {
                $result['products'][] = [
                    'id'      => $product_id,
                    'status'  => 'skipped',
                    'message' => __('Already synced.', 'floynk-for-woocommerce'),
                ];
                continue;
            }

            $result['attempted']++;

            // Format product data for API
            $product_data = $this->format_product_for_sync($product);

            // Send to Floynk API
            $api_result = $api_client->create_product($product_data);

            if ($api_result['success']) {
                update_post_meta($product_id, '_floynk_sync_status', 'synced');
                update_post_meta($product_id, '_floynk_last_sync', current_time('mysql', true));
                delete_post_meta($product_id, '_floynk_sync_error');

                $result['succeeded']++;
                $result['products'][] = [
                    'id'      => $product_id,
                    'status'  => 'synced',
                    'message' => __('Successfully synced.', 'floynk-for-woocommerce'),
                ];
            } else {
                $error_message = $api_result['error_message'] ?? __('Unknown error.', 'floynk-for-woocommerce');
                update_post_meta($product_id, '_floynk_sync_status', 'failed');
                update_post_meta($product_id, '_floynk_sync_error', $error_message);

                $result['failed']++;
                $result['products'][] = [
                    'id'      => $product_id,
                    'status'  => 'failed',
                    'message' => $error_message,
                ];
            }
        }

        // Determine overall status
        if ($result['succeeded'] === 0 && $result['failed'] > 0) {
            $result['status'] = 'failed';
        } elseif ($result['succeeded'] > 0 && $result['failed'] > 0) {
            $result['status'] = 'partial';
        }

        return $result;
    }

    /**
     * Format product data for Floynk API sync.
     *
     * @since 1.0.0
     * @param WC_Product $product Product object.
     * @return array Formatted product data.
     */
    protected function format_product_for_sync($product) {
        $product_id = $product->get_id();
        $image_id = $product->get_image_id();
        $image_url = $image_id ? wp_get_attachment_url($image_id) : null;
        $gallery_ids = $product->get_gallery_image_ids();
        $gallery_urls = array_map('wp_get_attachment_url', $gallery_ids);

        $data = [
            'id'                => $product_id,
            'sku'               => $product->get_sku(),
            'name'              => $product->get_name(),
            'description'       => $product->get_description(),
            'short_description' => $product->get_short_description(),
            'regular_price'     => $product->get_regular_price(),
            'sale_price'        => $product->get_sale_price(),
            'price'             => $product->get_price(),
            'stock_quantity'    => $product->get_manage_stock() ? $product->get_stock_quantity() : null,
            'stock_status'      => $product->get_stock_status(),
            'manage_stock'      => $product->get_manage_stock(),
            'weight'            => $product->get_weight(),
            'dimensions'        => $product->get_dimensions(false),
            'permalink'         => $product->get_permalink(),
            'status'            => $product->get_status(),
            'type'              => $product->get_type(),
            'image_url'         => $image_url,
            'gallery_urls'      => array_values(array_filter($gallery_urls)),
            'categories'        => wp_get_post_terms($product_id, 'product_cat', ['fields' => 'ids']),
            'tags'              => wp_get_post_terms($product_id, 'product_tag', ['fields' => 'names']),
        ];

        /**
         * Filter product data before sending to Floynk API.
         *
         * @since 1.0.0
         * @param array      $data    Product data.
         * @param WC_Product $product Product object.
         */
        return apply_filters('floynk_format_product_data_for_sync', $data, $product);
    }

    /**
     * Get overall sync status for all products.
     *
     * @since 1.0.0
     * @param WP_REST_Request $request Full details about the request.
     * @return WP_REST_Response Response object.
     */
    public function get_sync_status($request) {
        global $wpdb;

        // Get counts for each sync status
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Complex aggregation query.
        $results = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT pm.meta_value as sync_status, COUNT(*) as count
                FROM {$wpdb->postmeta} pm
                INNER JOIN {$wpdb->posts} p ON pm.post_id = p.ID
                WHERE pm.meta_key = %s
                AND p.post_type = 'product'
                AND p.post_status = 'publish'
                GROUP BY pm.meta_value",
                '_floynk_sync_status'
            ),
            ARRAY_A
        );

        $status_counts = [
            'synced'  => 0,
            'pending' => 0,
            'failed'  => 0,
            'never'   => 0,
        ];

        foreach ($results as $row) {
            $status = $row['sync_status'];
            if (isset($status_counts[$status])) {
                $status_counts[$status] = (int) $row['count'];
            }
        }

        // Count products that have never been synced (no meta)
        $total_products = wp_count_posts('product');
        $total_published = isset($total_products->publish) ? (int) $total_products->publish : 0;
        $total_with_status = array_sum($status_counts) - $status_counts['never'];
        $status_counts['never'] = max(0, $total_published - $total_with_status);

        // Get last sync time
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Aggregation query.
        $last_sync = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT MAX(pm.meta_value)
                FROM {$wpdb->postmeta} pm
                INNER JOIN {$wpdb->posts} p ON pm.post_id = p.ID
                WHERE pm.meta_key = %s
                AND p.post_type = 'product'",
                '_floynk_last_sync'
            )
        );

        return $this->format_response([
            'total_products'    => $total_published,
            'sync_status'       => $status_counts,
            'last_sync'         => $last_sync,
            'sync_percentage'   => $total_published > 0
                ? round(($status_counts['synced'] / $total_published) * 100, 2)
                : 0,
        ]);
    }

    /**
     * Get sync status for a specific product.
     *
     * @since 1.0.0
     * @param WP_REST_Request $request Full details about the request.
     * @return WP_REST_Response|WP_Error Response object on success, WP_Error on failure.
     */
    public function get_product_sync_status($request) {
        $product_id = absint($request['id']);
        $product = wc_get_product($product_id);

        if (!$product) {
            return $this->format_not_found(__('Product', 'floynk-for-woocommerce'));
        }

        $sync_status = get_post_meta($product_id, '_floynk_sync_status', true) ?: 'never';
        $last_sync = get_post_meta($product_id, '_floynk_last_sync', true) ?: null;
        $sync_error = get_post_meta($product_id, '_floynk_sync_error', true) ?: null;

        return $this->format_response([
            'product_id'  => $product_id,
            'product_name' => $product->get_name(),
            'sync_status' => $sync_status,
            'last_sync'   => $last_sync,
            'sync_error'  => $sync_error,
            'is_synced'   => $sync_status === 'synced',
            'needs_sync'  => in_array($sync_status, ['pending', 'failed', 'never'], true),
        ]);
    }
}
