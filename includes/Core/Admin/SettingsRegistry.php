<?php
namespace Floynk\Core\Admin;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// Import WordPress functions for use in this namespace
use function __;
use function get_option;
use function update_option;
use function sanitize_text_field;
use function sanitize_email;
use function sanitize_key;
use function sanitize_textarea_field;
use function esc_url_raw;
use function wp_kses_post;
use function is_email;

/**
 * Settings Registry Class
 *
 * Provides a structured approach to registering WordPress Settings API
 * sections, fields, and sanitization callbacks for plugin configuration.
 *
 * This class acts as a registry for all plugin settings, providing:
 * - Centralized settings definition
 * - Type-safe sanitization callbacks
 * - Default values management
 * - Field metadata for rendering
 * - Settings validation rules
 *
 * @package Floynk\Core\Admin
 * @since   1.0.0
 */
class SettingsRegistry {

    /**
     * Option group name for WordPress Settings API.
     *
     * @var string
     */
    const OPTION_GROUP = 'floynk_settings';

    /**
     * Page slug for settings page.
     *
     * @var string
     */
    const PAGE_SLUG = 'floynk-settings';

    /**
     * Registered sections.
     *
     * @var array
     */
    private $sections = [];

    /**
     * Registered fields.
     *
     * @var array
     */
    private $fields = [];

    /**
     * Default values for all settings.
     *
     * @var array
     */
    private $defaults = [];

    /**
     * Sanitization callbacks registry.
     *
     * @var array
     */
    private $sanitizers = [];

    /**
     * Validation rules registry.
     *
     * @var array
     */
    private $validators = [];

    /**
     * Singleton instance.
     *
     * @var SettingsRegistry|null
     */
    private static $instance = null;

    /**
     * Whether the registry has been populated. Population is deferred until
     * first data access so that translation calls inside define_sections()
     * and define_fields() are not executed before the `init` hook. WP 6.7+
     * triggers a "_load_textdomain_just_in_time was called incorrectly"
     * notice if `__()` is invoked before `init`.
     *
     * @var bool
     */
    private $populated = false;

    /**
     * Get the singleton instance.
     *
     * @return SettingsRegistry
     */
    public static function instance(): SettingsRegistry {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Constructor.
     *
     * Intentionally empty — see $populated docblock. Use ensure_populated()
     * inside every public data accessor to build the registry on first use.
     */
    private function __construct() {
    }

    /**
     * Populate sections, fields, sanitizers, and validators on first access.
     *
     * MUST be called by every public method that reads from $this->sections,
     * $this->fields, $this->defaults, $this->sanitizers, or $this->validators.
     */
    private function ensure_populated(): void {
        if ( $this->populated ) {
            return;
        }
        $this->populated = true;
        $this->define_sections();
        $this->define_fields();
        $this->register_sanitizers();
        $this->register_validators();
    }

    /**
     * Define all settings sections.
     *
     * @return void
     */
    private function define_sections(): void {
        $this->sections = [
            // Authentication Section
            'floynk_auth_section' => [
                'id'          => 'floynk_auth_section',
                'title'       => __( 'Authentication Settings', 'floynk-for-woocommerce' ),
                'description' => __( 'Configure your Floynk API connection.', 'floynk-for-woocommerce' ),
                'priority'    => 10,
            ],

            // Product Fields Section
            'floynk_product_fields_section' => [
                'id'          => 'floynk_product_fields_section',
                'title'       => __( 'Custom Product Fields', 'floynk-for-woocommerce' ),
                'description' => __( 'Enable optional fields on WooCommerce products. Only enable these if you don\'t already have another plugin providing them.', 'floynk-for-woocommerce' ),
                'priority'    => 35,
            ],

            // Repricer Section — rendered by the Repricer tab manually,
            // NOT on the Settings tab.  'settings_tab' => false tells
            // register_sections_from_registry() to skip it.
            'floynk_repricer_section' => [
                'id'           => 'floynk_repricer_section',
                'title'        => __( 'Repricer Configuration', 'floynk-for-woocommerce' ),
                'description'  => __( 'Advanced repricer settings that control hunt behavior, timing, rounding, and price defaults.', 'floynk-for-woocommerce' ),
                'priority'     => 45,
                'settings_tab' => false,
            ],
        ];
    }

    /**
     * Define all settings fields.
     *
     * @return void
     */
    private function define_fields(): void {
        $this->fields = [
            // === Authentication Section Fields ===
            'floynk_api_key' => [
                'id'          => 'floynk_api_key',
                'title'       => __( 'Floynk API Key', 'floynk-for-woocommerce' ),
                'section'     => 'floynk_auth_section',
                'type'        => 'password',
                'description' => __( 'You can find your API Key in your Floynk account settings.', 'floynk-for-woocommerce' ),
                'default'     => '',
                'sanitize'    => 'text',
                'validate'    => 'api_key',
                'args'        => [
                    'placeholder'  => __( 'Enter your Floynk API Key', 'floynk-for-woocommerce' ),
                    'autocomplete' => 'off',
                    'class'        => 'regular-text',
                ],
            ],

            // === Product Fields Section Fields ===
            'floynk_enable_purchase_price' => [
                'id'          => 'floynk_enable_purchase_price',
                'title'       => __( 'Purchase Price Field', 'floynk-for-woocommerce' ),
                'section'     => 'floynk_product_fields_section',
                'type'        => 'checkbox',
                'description' => __( 'Add a purchase price (cost price) field to every WooCommerce product.', 'floynk-for-woocommerce' ),
                'default'     => false,
                'sanitize'    => 'boolean',
                'validate'    => null,
            ],

            'floynk_enable_shipping_costs' => [
                'id'          => 'floynk_enable_shipping_costs',
                'title'       => __( 'Shipping Costs Field', 'floynk-for-woocommerce' ),
                'section'     => 'floynk_product_fields_section',
                'type'        => 'checkbox',
                'description' => __( 'Add a product shipping costs field to every WooCommerce product.', 'floynk-for-woocommerce' ),
                'default'     => false,
                'sanitize'    => 'boolean',
                'validate'    => null,
            ],

            'floynk_enable_ean' => [
                'id'          => 'floynk_enable_ean',
                'title'       => __( 'EAN Code Field', 'floynk-for-woocommerce' ),
                'section'     => 'floynk_product_fields_section',
                'type'        => 'checkbox',
                'description' => __( 'Add an EAN / barcode field to every WooCommerce product.', 'floynk-for-woocommerce' ),
                'default'     => false,
                'sanitize'    => 'boolean',
                'validate'    => null,
            ],

            'floynk_enable_brand' => [
                'id'          => 'floynk_enable_brand',
                'title'       => __( 'Brand Name Field', 'floynk-for-woocommerce' ),
                'section'     => 'floynk_product_fields_section',
                'type'        => 'checkbox',
                'description' => __( 'Add a brand name field to every WooCommerce product.', 'floynk-for-woocommerce' ),
                'default'     => false,
                'sanitize'    => 'boolean',
                'validate'    => null,
            ],

            // === Repricer Section Fields ===

            // -- Hunt Behavior Group --
            'floynk_repricer_aggressive_factor' => [
                'id'          => 'floynk_repricer_aggressive_factor',
                'title'       => __( 'Aggressive Factor', 'floynk-for-woocommerce' ),
                'section'     => 'floynk_repricer_section',
                'type'        => 'number',
                'description' => __( 'How aggressively the repricer undercuts competitors (0-100). Higher = more aggressive.', 'floynk-for-woocommerce' ),
                'default'     => '',
                'sanitize'    => 'integer',
                'validate'    => 'repricer_aggressive_factor',
                'args'        => [
                    'min'   => 0,
                    'max'   => 100,
                    'step'  => 1,
                    'class' => 'small-text',
                ],
            ],

            'floynk_default_hunt_up_factor' => [
                'id'          => 'floynk_default_hunt_up_factor',
                'title'       => __( 'Hunt Up Factor', 'floynk-for-woocommerce' ),
                'section'     => 'floynk_repricer_section',
                'type'        => 'number',
                'description' => __( 'Percentage to increase price when hunting up (1-100).', 'floynk-for-woocommerce' ),
                'default'     => '',
                'sanitize'    => 'integer',
                'validate'    => 'repricer_hunt_up_factor',
                'args'        => [
                    'min'   => 1,
                    'max'   => 100,
                    'step'  => 1,
                    'class' => 'small-text',
                    'suffix' => '%',
                ],
            ],

            'floynk_repricer_manual_down_factor' => [
                'id'          => 'floynk_repricer_manual_down_factor',
                'title'       => __( 'Fixed Down Step', 'floynk-for-woocommerce' ),
                'section'     => 'floynk_repricer_section',
                'type'        => 'number',
                'description' => __( 'Fixed amount to decrease per hunt (e.g. 0.05 for 5 cents). Leave empty to use the Hunt Up Factor percentage instead.', 'floynk-for-woocommerce' ),
                'default'     => '',
                'sanitize'    => 'float',
                'validate'    => null,
                'args'        => [
                    'min'    => 0,
                    'step'   => 0.01,
                    'class'  => 'small-text',
                    'suffix' => function_exists('get_woocommerce_currency_symbol') ? get_woocommerce_currency_symbol() : '',
                ],
            ],

            'floynk_repricer_manual_up_factor' => [
                'id'          => 'floynk_repricer_manual_up_factor',
                'title'       => __( 'Fixed Up Step', 'floynk-for-woocommerce' ),
                'section'     => 'floynk_repricer_section',
                'type'        => 'number',
                'description' => __( 'Fixed amount to increase per hunt (e.g. 0.05 for 5 cents). Leave empty to use the Hunt Up Factor percentage instead.', 'floynk-for-woocommerce' ),
                'default'     => '',
                'sanitize'    => 'float',
                'validate'    => null,
                'args'        => [
                    'min'    => 0,
                    'step'   => 0.01,
                    'class'  => 'small-text',
                    'suffix' => function_exists('get_woocommerce_currency_symbol') ? get_woocommerce_currency_symbol() : '',
                ],
            ],

            // -- Hunt Timing Group --
            'floynk_default_hunt_up_interval' => [
                'id'          => 'floynk_default_hunt_up_interval',
                'title'       => __( 'Hunt Up Interval', 'floynk-for-woocommerce' ),
                'section'     => 'floynk_repricer_section',
                'type'        => 'number',
                'description' => __( 'Minutes between hunt-up checks when holding buy box.', 'floynk-for-woocommerce' ),
                'default'     => '',
                'sanitize'    => 'integer',
                'validate'    => 'positive_integer',
                'args'        => [
                    'min'    => 0,
                    'step'   => 1,
                    'class'  => 'small-text',
                    'suffix' => __( 'minutes', 'floynk-for-woocommerce' ),
                ],
            ],

            'floynk_default_hunt_up_interval_lost_buy_box' => [
                'id'          => 'floynk_default_hunt_up_interval_lost_buy_box',
                'title'       => __( 'Hunt Up Interval (Lost Buy Box)', 'floynk-for-woocommerce' ),
                'section'     => 'floynk_repricer_section',
                'type'        => 'number',
                'description' => __( 'Minutes between hunt-up checks when buy box is lost.', 'floynk-for-woocommerce' ),
                'default'     => '',
                'sanitize'    => 'integer',
                'validate'    => 'positive_integer',
                'args'        => [
                    'min'    => 0,
                    'step'   => 1,
                    'class'  => 'small-text',
                    'suffix' => __( 'minutes', 'floynk-for-woocommerce' ),
                ],
            ],

            // -- Price Rounding Group --
            'floynk_bol_repricer_basic_rounding' => [
                'id'          => 'floynk_bol_repricer_basic_rounding',
                'title'       => __( 'Basic Rounding', 'floynk-for-woocommerce' ),
                'section'     => 'floynk_repricer_section',
                'type'        => 'select',
                'description' => __( 'Round repriced amounts to the nearest step.', 'floynk-for-woocommerce' ),
                'default'     => '0.01',
                'sanitize'    => 'text',
                'validate'    => 'repricer_basic_rounding',
                'options'     => [
                    '0.01' => '0.01',
                    '0.05' => '0.05',
                    '0.09' => '0.09',
                    '0.10' => '0.10',
                    '0.50' => '0.50',
                ],
            ],

            'floynk_bol_repricer_advanced_rounding' => [
                'id'          => 'floynk_bol_repricer_advanced_rounding',
                'title'       => __( 'Advanced Rounding', 'floynk-for-woocommerce' ),
                'section'     => 'floynk_repricer_section',
                'type'        => 'select',
                'description' => __( 'Additional rounding logic applied after basic rounding.', 'floynk-for-woocommerce' ),
                'default'     => '10',
                'sanitize'    => 'text',
                'validate'    => 'repricer_advanced_rounding',
                'options'     => [
                    '10'  => '10',
                    '20'  => '20',
                    'ALL' => __( 'ALL', 'floynk-for-woocommerce' ),
                ],
            ],

            // -- Default Prices Group --
            'floynk_default_min_price' => [
                'id'          => 'floynk_default_min_price',
                'title'       => __( 'Default Minimum Price', 'floynk-for-woocommerce' ),
                'section'     => 'floynk_repricer_section',
                'type'        => 'text',
                'description' => __( 'Formula or fixed value for the default minimum price (e.g., "purchase_price * 1.2").', 'floynk-for-woocommerce' ),
                'default'     => '',
                'sanitize'    => 'text',
                'validate'    => null,
                'args'        => [
                    'placeholder' => 'e.g., purchase_price * 1.2',
                    'class'       => 'regular-text',
                ],
            ],

            'floynk_default_max_price' => [
                'id'          => 'floynk_default_max_price',
                'title'       => __( 'Default Maximum Price', 'floynk-for-woocommerce' ),
                'section'     => 'floynk_repricer_section',
                'type'        => 'text',
                'description' => __( 'Formula or fixed value for the default maximum price (e.g., "purchase_price * 2.0").', 'floynk-for-woocommerce' ),
                'default'     => '',
                'sanitize'    => 'text',
                'validate'    => null,
                'args'        => [
                    'placeholder' => 'e.g., purchase_price * 2.0',
                    'class'       => 'regular-text',
                ],
            ],

            'floynk_default_price_marketplace' => [
                'id'          => 'floynk_default_price_marketplace',
                'title'       => __( 'Default Marketplace Price', 'floynk-for-woocommerce' ),
                'section'     => 'floynk_repricer_section',
                'type'        => 'text',
                'description' => __( 'Default marketplace price field reference or formula.', 'floynk-for-woocommerce' ),
                'default'     => '',
                'sanitize'    => 'text',
                'validate'    => null,
                'args'        => [
                    'class' => 'regular-text',
                ],
            ],

            'floynk_min_price_calculation_formula' => [
                'id'          => 'floynk_min_price_calculation_formula',
                'title'       => __( 'Min Price Calculation Formula', 'floynk-for-woocommerce' ),
                'section'     => 'floynk_repricer_section',
                'type'        => 'text',
                'description' => __( 'Formula to calculate the minimum price dynamically (e.g., "purchase_price * 1.1 + shipping").', 'floynk-for-woocommerce' ),
                'default'     => '',
                'sanitize'    => 'text',
                'validate'    => null,
                'args'        => [
                    'placeholder' => 'e.g., purchase_price * 1.1 + shipping',
                    'class'       => 'regular-text',
                ],
            ],

            'floynk_no_competitors_hunt_up_max_price' => [
                'id'          => 'floynk_no_competitors_hunt_up_max_price',
                'title'       => __( 'No Competitors Max Price', 'floynk-for-woocommerce' ),
                'section'     => 'floynk_repricer_section',
                'type'        => 'text',
                'description' => __( 'Maximum price to hunt up to when there are no competitors.', 'floynk-for-woocommerce' ),
                'default'     => '',
                'sanitize'    => 'text',
                'validate'    => null,
                'args'        => [
                    'class' => 'regular-text',
                ],
            ],

            // -- Purchase Price Source Group (local-only, wp_options) --
            'floynk_purchase_price_source' => [
                'id'          => 'floynk_purchase_price_source',
                'title'       => __( 'Purchase Price Source', 'floynk-for-woocommerce' ),
                'section'     => 'floynk_repricer_section',
                'type'        => 'select',
                'description' => __( 'Where to read the purchase price from for min-price calculations.', 'floynk-for-woocommerce' ),
                'default'     => 'floynk',
                'sanitize'    => 'key',
                'validate'    => 'purchase_price_source',
                'options'     => [
                    'floynk'   => __( 'Floynk (synced from backend)', 'floynk-for-woocommerce' ),
                    'wc_cost'  => __( 'WooCommerce Cost of Goods', 'floynk-for-woocommerce' ),
                    'yith_cog' => __( 'YITH Cost of Goods', 'floynk-for-woocommerce' ),
                    'custom'   => __( 'Custom Meta Key', 'floynk-for-woocommerce' ),
                ],
            ],

            'floynk_purchase_price_custom_meta_key' => [
                'id'          => 'floynk_purchase_price_custom_meta_key',
                'title'       => __( 'Custom Meta Key', 'floynk-for-woocommerce' ),
                'section'     => 'floynk_repricer_section',
                'type'        => 'text',
                'description' => __( 'The product meta key containing the purchase price. Only used when "Custom Meta Key" is selected above.', 'floynk-for-woocommerce' ),
                'default'     => '',
                'sanitize'    => 'text',
                'validate'    => null,
                'args'        => [
                    'placeholder' => '_custom_purchase_price',
                    'class'       => 'regular-text',
                ],
            ],

        ];

        // Extract defaults
        foreach ( $this->fields as $field_id => $field ) {
            $this->defaults[ $field_id ] = $field['default'];
        }
    }

    /**
     * Register sanitization callbacks for each field type.
     *
     * @return void
     */
    private function register_sanitizers(): void {
        $this->sanitizers = [
            'text'     => [ $this, 'sanitize_text' ],
            'password' => [ $this, 'sanitize_text' ],
            'email'    => [ $this, 'sanitize_email' ],
            'url'      => [ $this, 'sanitize_url' ],
            'integer'  => [ $this, 'sanitize_integer' ],
            'float'    => [ $this, 'sanitize_float' ],
            'boolean'  => [ $this, 'sanitize_boolean' ],
            'key'      => [ $this, 'sanitize_key' ],
            'textarea' => [ $this, 'sanitize_textarea' ],
            'html'     => [ $this, 'sanitize_html' ],
            'array'    => [ $this, 'sanitize_array' ],
        ];
    }

    /**
     * Register validation rules.
     *
     * @return void
     */
    private function register_validators(): void {
        $this->validators = [
            'api_key'                    => [ $this, 'validate_api_key' ],
            'positive_integer'           => [ $this, 'validate_positive_integer' ],
            'repricer_aggressive_factor' => [ $this, 'validate_repricer_aggressive_factor' ],
            'repricer_hunt_up_factor'    => [ $this, 'validate_repricer_hunt_up_factor' ],
            'repricer_basic_rounding'    => [ $this, 'validate_repricer_basic_rounding' ],
            'repricer_advanced_rounding' => [ $this, 'validate_repricer_advanced_rounding' ],
            'purchase_price_source'      => [ $this, 'validate_purchase_price_source' ],
        ];
    }

    // =============================================================================
    // PUBLIC METHODS
    // =============================================================================

    /**
     * Get all registered sections.
     *
     * @return array
     */
    public function get_sections(): array {
        $this->ensure_populated();
        return $this->sections;
    }

    /**
     * Get all registered fields.
     *
     * @return array
     */
    public function get_fields(): array {
        $this->ensure_populated();
        return $this->fields;
    }

    /**
     * Get a specific section.
     *
     * @param string $section_id The section ID.
     * @return array|null The section data or null if not found.
     */
    public function get_section( string $section_id ): ?array {
        $this->ensure_populated();
        return $this->sections[ $section_id ] ?? null;
    }

    /**
     * Get a specific field.
     *
     * @param string $field_id The field ID.
     * @return array|null The field data or null if not found.
     */
    public function get_field( string $field_id ): ?array {
        $this->ensure_populated();
        return $this->fields[ $field_id ] ?? null;
    }

    /**
     * Get fields for a specific section.
     *
     * @param string $section_id The section ID.
     * @return array Array of fields for the section.
     */
    public function get_fields_for_section( string $section_id ): array {
        $this->ensure_populated();
        return array_filter(
            $this->fields,
            function( $field ) use ( $section_id ) {
                return $field['section'] === $section_id;
            }
        );
    }

    /**
     * Get all default values.
     *
     * @return array
     */
    public function get_defaults(): array {
        $this->ensure_populated();
        return $this->defaults;
    }

    /**
     * Get the default value for a specific field.
     *
     * @param string $field_id The field ID.
     * @return mixed The default value or null.
     */
    public function get_default( string $field_id ) {
        $this->ensure_populated();
        return $this->defaults[ $field_id ] ?? null;
    }

    /**
     * Get the current value of a field with fallback to default.
     *
     * @param string $field_id The field ID.
     * @return mixed The current value or default.
     */
    public function get_value( string $field_id ) {
        $options = get_option( self::OPTION_GROUP, [] );
        if ( isset( $options[ $field_id ] ) ) {
            return $options[ $field_id ];
        }
        return $this->get_default( $field_id );
    }

    /**
     * Sanitize and validate a single field value.
     *
     * @param string $field_id The field ID.
     * @param mixed  $value    The value to sanitize.
     * @return mixed The sanitized value.
     */
    public function sanitize_field( string $field_id, $value ) {
        $this->ensure_populated();
        $field = $this->get_field( $field_id );

        if ( ! $field ) {
            return $value;
        }

        // Get the sanitize type and callback
        $sanitize_type = $field['sanitize'] ?? 'text';
        $sanitizer     = $this->sanitizers[ $sanitize_type ] ?? $this->sanitizers['text'];

        return call_user_func( $sanitizer, $value, $field );
    }

    /**
     * Validate a single field value.
     *
     * @param string $field_id The field ID.
     * @param mixed  $value    The value to validate.
     * @return true|\WP_Error True if valid, WP_Error otherwise.
     */
    public function validate_field( string $field_id, $value ) {
        $this->ensure_populated();
        $field = $this->get_field( $field_id );

        if ( ! $field || empty( $field['validate'] ) ) {
            return true;
        }

        $validator = $this->validators[ $field['validate'] ] ?? null;

        if ( ! $validator ) {
            return true;
        }

        return call_user_func( $validator, $value, $field );
    }

    /**
     * Sanitize all settings values.
     *
     * @param array $input The input values.
     * @return array The sanitized values.
     */
    public function sanitize_all( array $input ): array {
        $this->ensure_populated();
        $output = [];

        foreach ( $this->fields as $field_id => $field ) {
            if ( isset( $input[ $field_id ] ) ) {
                $output[ $field_id ] = $this->sanitize_field( $field_id, $input[ $field_id ] );
            } elseif ( $field['type'] === 'checkbox' ) {
                // Unchecked checkboxes aren't submitted
                $output[ $field_id ] = false;
            }
        }

        return $output;
    }

    /**
     * Validate all settings values.
     *
     * @param array $input The input values.
     * @return array Array of WP_Error objects for invalid fields.
     */
    public function validate_all( array $input ): array {
        $this->ensure_populated();
        $errors = [];

        foreach ( $this->fields as $field_id => $field ) {
            if ( ! isset( $input[ $field_id ] ) ) {
                continue;
            }

            $result = $this->validate_field( $field_id, $input[ $field_id ] );

            if ( is_wp_error( $result ) ) {
                $errors[ $field_id ] = $result;
            }
        }

        return $errors;
    }

    /**
     * Get options for a select or radio field.
     *
     * @param string $field_id The field ID.
     * @return array Array of options.
     */
    public function get_field_options( string $field_id ): array {
        $field = $this->get_field( $field_id );
        return $field['options'] ?? [];
    }

    // =============================================================================
    // SANITIZATION CALLBACKS
    // =============================================================================

    /**
     * Sanitize text value.
     *
     * @param mixed $value The value to sanitize.
     * @param array $field The field definition.
     * @return string
     */
    public function sanitize_text( $value, array $field ): string {
        return sanitize_text_field( (string) $value );
    }

    /**
     * Sanitize email value.
     *
     * @param mixed $value The value to sanitize.
     * @param array $field The field definition.
     * @return string
     */
    public function sanitize_email( $value, array $field ): string {
        $value = (string) $value;
        if ( empty( $value ) ) {
            return '';
        }
        return sanitize_email( $value );
    }

    /**
     * Sanitize URL value.
     *
     * @param mixed $value The value to sanitize.
     * @param array $field The field definition.
     * @return string
     */
    public function sanitize_url( $value, array $field ): string {
        return esc_url_raw( (string) $value );
    }

    /**
     * Sanitize integer value.
     *
     * @param mixed $value The value to sanitize.
     * @param array $field The field definition.
     * @return int
     */
    public function sanitize_integer( $value, array $field ) {
        $value = (string) $value;
        if ( $value === '' ) {
            if ( isset( $field['default'] ) && $field['default'] === '' ) {
                return '';
            }
            return isset( $field['default'] ) ? (int) $field['default'] : 0;
        }
        return (int) $value;
    }

    /**
     * Sanitize float value.
     *
     * @param mixed $value The value to sanitize.
     * @param array $field The field definition.
     * @return float|string Returns empty string if empty, otherwise float.
     */
    public function sanitize_float( $value, array $field ) {
        $value = trim( (string) $value );
        if ( $value === '' ) {
            return '';
        }
        return (float) $value;
    }

    /**
     * Sanitize boolean value.
     *
     * @param mixed $value The value to sanitize.
     * @param array $field The field definition.
     * @return bool
     */
    public function sanitize_boolean( $value, array $field ): bool {
        return filter_var( $value, FILTER_VALIDATE_BOOLEAN );
    }

    /**
     * Sanitize key value.
     *
     * @param mixed $value The value to sanitize.
     * @param array $field The field definition.
     * @return string
     */
    public function sanitize_key( $value, array $field ): string {
        $value = sanitize_key( (string) $value );

        // Validate against allowed options if defined
        if ( isset( $field['options'] ) && ! array_key_exists( $value, $field['options'] ) ) {
            return $field['default'] ?? '';
        }

        return $value;
    }

    /**
     * Sanitize textarea value.
     *
     * @param mixed $value The value to sanitize.
     * @param array $field The field definition.
     * @return string
     */
    public function sanitize_textarea( $value, array $field ): string {
        return sanitize_textarea_field( (string) $value );
    }

    /**
     * Sanitize HTML value.
     *
     * @param mixed $value The value to sanitize.
     * @param array $field The field definition.
     * @return string
     */
    public function sanitize_html( $value, array $field ): string {
        return wp_kses_post( (string) $value );
    }

    /**
     * Sanitize array value.
     *
     * @param mixed $value The value to sanitize.
     * @param array $field The field definition.
     * @return array
     */
    public function sanitize_array( $value, array $field ): array {
        if ( ! is_array( $value ) ) {
            return [];
        }

        return array_map( 'sanitize_text_field', $value );
    }

    // =============================================================================
    // VALIDATION CALLBACKS
    // =============================================================================

    /**
     * Validate API key.
     *
     * @param mixed $value The value to validate.
     * @param array $field The field definition.
     * @return true|\WP_Error
     */
    public function validate_api_key( $value, array $field ) {
        if ( empty( $value ) ) {
            return true; // Empty is allowed
        }

        // API key format validation (adjust pattern as needed)
        if ( strlen( $value ) < 20 ) {
            return new \WP_Error(
                'invalid_api_key',
                __( 'API key appears to be invalid. Please check and try again.', 'floynk-for-woocommerce' )
            );
        }

        return true;
    }

    /**
     * Validate positive integer.
     *
     * @param mixed $value The value to validate.
     * @param array $field The field definition.
     * @return true|\WP_Error
     */
    public function validate_positive_integer( $value, array $field ) {
        if ( (int) $value < 0 ) {
            return new \WP_Error(
                'invalid_positive_integer',
                __( 'Value must be a positive number.', 'floynk-for-woocommerce' )
            );
        }
        return true;
    }

    /**
     * Validate repricer aggressive factor.
     *
     * @param mixed $value The value to validate.
     * @param array $field The field definition.
     * @return true|\WP_Error
     */
    public function validate_repricer_aggressive_factor( $value, array $field ) {
        if ( $value === '' ) {
            return true;
        }
        $value = (int) $value;
        if ( $value < 0 || $value > 100 ) {
            return new \WP_Error(
                'invalid_aggressive_factor',
                __( 'Aggressive factor must be between 0 and 100.', 'floynk-for-woocommerce' )
            );
        }
        return true;
    }

    /**
     * Validate repricer hunt up factor.
     *
     * @param mixed $value The value to validate.
     * @param array $field The field definition.
     * @return true|\WP_Error
     */
    public function validate_repricer_hunt_up_factor( $value, array $field ) {
        if ( $value === '' ) {
            return true;
        }
        $value = (int) $value;
        if ( $value < 1 || $value > 100 ) {
            return new \WP_Error(
                'invalid_hunt_up_factor',
                __( 'Hunt up factor must be between 1 and 100.', 'floynk-for-woocommerce' )
            );
        }
        return true;
    }

    /**
     * Validate repricer basic rounding.
     *
     * @param mixed $value The value to validate.
     * @param array $field The field definition.
     * @return true|\WP_Error
     */
    public function validate_repricer_basic_rounding( $value, array $field ) {
        $allowed = array_keys( $field['options'] ?? [] );
        if ( ! in_array( $value, $allowed, true ) ) {
            return new \WP_Error(
                'invalid_basic_rounding',
                __( 'Invalid basic rounding option selected.', 'floynk-for-woocommerce' )
            );
        }
        return true;
    }

    /**
     * Validate repricer advanced rounding.
     *
     * @param mixed $value The value to validate.
     * @param array $field The field definition.
     * @return true|\WP_Error
     */
    public function validate_repricer_advanced_rounding( $value, array $field ) {
        $allowed = array_keys( $field['options'] ?? [] );
        if ( ! in_array( $value, $allowed, true ) ) {
            return new \WP_Error(
                'invalid_advanced_rounding',
                __( 'Invalid advanced rounding option selected.', 'floynk-for-woocommerce' )
            );
        }
        return true;
    }

    /**
     * Validate purchase price source.
     *
     * @param mixed $value The value to validate.
     * @param array $field The field definition.
     * @return true|\WP_Error
     */
    public function validate_purchase_price_source( $value, array $field ) {
        $allowed = array_keys( $field['options'] ?? [] );
        if ( ! in_array( $value, $allowed, true ) ) {
            return new \WP_Error(
                'invalid_purchase_price_source',
                __( 'Invalid purchase price source selected.', 'floynk-for-woocommerce' )
            );
        }
        return true;
    }

    // =============================================================================
    // UTILITY METHODS
    // =============================================================================

    /**
     * Export current settings to array.
     *
     * @return array
     */
    public function export_settings(): array {
        $this->ensure_populated();
        $options = get_option( self::OPTION_GROUP, [] );
        $export  = [];

        foreach ( $this->fields as $field_id => $field ) {
            $export[ $field_id ] = $options[ $field_id ] ?? $field['default'];
        }

        return $export;
    }

    /**
     * Import settings from array.
     *
     * @param array $settings The settings to import.
     * @return bool|\WP_Error True on success, WP_Error on failure.
     */
    public function import_settings( array $settings ) {
        // Sanitize all values
        $sanitized = $this->sanitize_all( $settings );

        // Validate all values
        $errors = $this->validate_all( $sanitized );

        if ( ! empty( $errors ) ) {
            return new \WP_Error(
                'import_validation_failed',
                __( 'Settings import failed validation.', 'floynk-for-woocommerce' ),
                $errors
            );
        }

        // Merge with existing settings
        $existing = get_option( self::OPTION_GROUP, [] );
        $merged   = array_merge( $existing, $sanitized );

        return update_option( self::OPTION_GROUP, $merged );
    }

    /**
     * Reset settings to defaults.
     *
     * @param array|null $field_ids Specific field IDs to reset, or null for all.
     * @return bool
     */
    public function reset_to_defaults( ?array $field_ids = null ): bool {
        $this->ensure_populated();
        $options = get_option( self::OPTION_GROUP, [] );

        if ( $field_ids === null ) {
            // Reset all
            return update_option( self::OPTION_GROUP, $this->defaults );
        }

        // Reset specific fields
        foreach ( $field_ids as $field_id ) {
            if ( isset( $this->defaults[ $field_id ] ) ) {
                $options[ $field_id ] = $this->defaults[ $field_id ];
            }
        }

        return update_option( self::OPTION_GROUP, $options );
    }
}
