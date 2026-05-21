<?php
/**
 * Input Sanitization Helper Class
 *
 * Provides centralized input sanitization functions for the Floynk plugin.
 * Uses WordPress sanitization functions (sanitize_text_field, sanitize_key, etc.)
 * to ensure all user inputs are properly sanitized before use.
 *
 * @package    Floynk
 * @subpackage Floynk/Core/Security
 * @since      1.0.0
 */

namespace Floynk\Core\Security;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Class InputSanitizer
 *
 * Provides static methods for sanitizing various types of user input.
 */
class InputSanitizer {

    /**
     * Sanitize a text field input.
     *
     * Removes all HTML tags and encodes special characters.
     *
     * @since 1.0.0
     * @param mixed $value The value to sanitize.
     * @return string Sanitized string.
     */
    public static function text( $value ) {
        if ( ! is_string( $value ) ) {
            return is_scalar( $value ) ? (string) $value : '';
        }
        return sanitize_text_field( wp_unslash( $value ) );
    }

    /**
     * Sanitize a textarea field input.
     *
     * Preserves newlines while removing HTML tags.
     *
     * @since 1.0.0
     * @param mixed $value The value to sanitize.
     * @return string Sanitized string with preserved newlines.
     */
    public static function textarea( $value ) {
        if ( ! is_string( $value ) ) {
            return is_scalar( $value ) ? (string) $value : '';
        }
        return sanitize_textarea_field( wp_unslash( $value ) );
    }

    /**
     * Sanitize a key (slug-style string).
     *
     * Lowercases, removes whitespace, and allows only alphanumeric, dashes, and underscores.
     *
     * @since 1.0.0
     * @param mixed $value The value to sanitize.
     * @return string Sanitized key.
     */
    public static function key( $value ) {
        if ( ! is_string( $value ) ) {
            return is_scalar( $value ) ? sanitize_key( (string) $value ) : '';
        }
        return sanitize_key( $value );
    }

    /**
     * Sanitize an email address.
     *
     * @since 1.0.0
     * @param mixed $value The value to sanitize.
     * @return string Sanitized email or empty string if invalid.
     */
    public static function email( $value ) {
        if ( ! is_string( $value ) ) {
            return '';
        }
        return sanitize_email( $value );
    }

    /**
     * Sanitize a URL.
     *
     * @since 1.0.0
     * @param mixed  $value     The URL to sanitize.
     * @param array  $protocols Allowed protocols (default: http, https).
     * @return string Sanitized URL or empty string if invalid.
     */
    public static function url( $value, $protocols = [ 'http', 'https' ] ) {
        if ( ! is_string( $value ) ) {
            return '';
        }
        return esc_url_raw( $value, $protocols );
    }

    /**
     * Sanitize an integer value.
     *
     * @since 1.0.0
     * @param mixed $value The value to sanitize.
     * @return int Sanitized integer (always positive via absint).
     */
    public static function absint( $value ) {
        return absint( $value );
    }

    /**
     * Sanitize an integer value (can be negative).
     *
     * @since 1.0.0
     * @param mixed $value The value to sanitize.
     * @return int Sanitized integer.
     */
    public static function int( $value ) {
        return (int) $value;
    }

    /**
     * Sanitize a float value.
     *
     * @since 1.0.0
     * @param mixed $value The value to sanitize.
     * @return float Sanitized float.
     */
    public static function float( $value ) {
        return (float) filter_var( $value, FILTER_SANITIZE_NUMBER_FLOAT, FILTER_FLAG_ALLOW_FRACTION );
    }

    /**
     * Sanitize a price value for WooCommerce.
     *
     * Uses WooCommerce's format_decimal function if available.
     *
     * @since 1.0.0
     * @param mixed $value The price value to sanitize.
     * @return string Sanitized price string.
     */
    public static function price( $value ) {
        if ( $value === '' || $value === null ) {
            return '';
        }

        $float_value = self::float( $value );

        if ( function_exists( 'wc_format_decimal' ) ) {
            return wc_format_decimal( $float_value );
        }

        return number_format( $float_value, 2, '.', '' );
    }

    /**
     * Sanitize a boolean value.
     *
     * @since 1.0.0
     * @param mixed $value The value to sanitize.
     * @return bool Sanitized boolean.
     */
    public static function bool( $value ) {
        return filter_var( $value, FILTER_VALIDATE_BOOLEAN );
    }

    /**
     * Sanitize HTML content (allows safe HTML tags).
     *
     * Uses wp_kses_post which allows post-appropriate HTML.
     *
     * @since 1.0.0
     * @param mixed $value The HTML content to sanitize.
     * @return string Sanitized HTML.
     */
    public static function html( $value ) {
        if ( ! is_string( $value ) ) {
            return '';
        }
        return wp_kses_post( wp_unslash( $value ) );
    }

    /**
     * Sanitize a product/order status value.
     *
     * @since 1.0.0
     * @param mixed $value         The status value to sanitize.
     * @param array $allowed_statuses Optional array of allowed statuses.
     * @return string Sanitized status or empty string if invalid.
     */
    public static function status( $value, $allowed_statuses = [] ) {
        $sanitized = self::key( $value );

        if ( ! empty( $allowed_statuses ) && ! in_array( $sanitized, $allowed_statuses, true ) ) {
            return '';
        }

        return $sanitized;
    }

    /**
     * Sanitize a product type value.
     *
     * @since 1.0.0
     * @param mixed $value The product type to sanitize.
     * @return string Sanitized product type (defaults to 'simple' if invalid).
     */
    public static function product_type( $value ) {
        $allowed_types = [ 'simple', 'variable', 'grouped', 'external' ];
        $sanitized = self::key( $value );

        return in_array( $sanitized, $allowed_types, true ) ? $sanitized : 'simple';
    }

    /**
     * Sanitize a payment method identifier.
     *
     * @since 1.0.0
     * @param mixed $value The payment method to sanitize.
     * @return string Sanitized payment method.
     */
    public static function payment_method( $value ) {
        return self::key( $value );
    }

    /**
     * Sanitize a SKU (Stock Keeping Unit).
     *
     * @since 1.0.0
     * @param mixed $value The SKU to sanitize.
     * @return string Sanitized SKU.
     */
    public static function sku( $value ) {
        if ( ! is_string( $value ) ) {
            return is_scalar( $value ) ? (string) $value : '';
        }

        if ( function_exists( 'wc_clean' ) ) {
            return wc_clean( $value );
        }

        return sanitize_text_field( $value );
    }

    /**
     * Sanitize an array of values.
     *
     * Recursively sanitizes array values based on specified type or callback.
     *
     * @since 1.0.0
     * @param mixed  $value    The array to sanitize.
     * @param string $type     The type of sanitization for values (default: 'text').
     * @param bool   $preserve_keys Whether to preserve array keys.
     * @return array Sanitized array.
     */
    public static function array( $value, $type = 'text', $preserve_keys = true ) {
        if ( ! is_array( $value ) ) {
            return [];
        }

        $sanitized = [];
        foreach ( $value as $key => $item ) {
            $sanitized_key = $preserve_keys ? self::key( $key ) : $key;

            if ( is_array( $item ) ) {
                $sanitized[ $sanitized_key ] = self::array( $item, $type, $preserve_keys );
            } else {
                switch ( $type ) {
                    case 'int':
                    case 'integer':
                        $sanitized[ $sanitized_key ] = self::int( $item );
                        break;
                    case 'absint':
                        $sanitized[ $sanitized_key ] = self::absint( $item );
                        break;
                    case 'float':
                        $sanitized[ $sanitized_key ] = self::float( $item );
                        break;
                    case 'bool':
                    case 'boolean':
                        $sanitized[ $sanitized_key ] = self::bool( $item );
                        break;
                    case 'email':
                        $sanitized[ $sanitized_key ] = self::email( $item );
                        break;
                    case 'url':
                        $sanitized[ $sanitized_key ] = self::url( $item );
                        break;
                    case 'key':
                        $sanitized[ $sanitized_key ] = self::key( $item );
                        break;
                    case 'html':
                        $sanitized[ $sanitized_key ] = self::html( $item );
                        break;
                    case 'textarea':
                        $sanitized[ $sanitized_key ] = self::textarea( $item );
                        break;
                    case 'text':
                    default:
                        $sanitized[ $sanitized_key ] = self::text( $item );
                        break;
                }
            }
        }

        return $sanitized;
    }

    /**
     * Sanitize address data array.
     *
     * Sanitizes common address fields used in WooCommerce orders.
     *
     * @since 1.0.0
     * @param mixed $address The address array to sanitize.
     * @return array Sanitized address data.
     */
    public static function address( $address ) {
        if ( ! is_array( $address ) ) {
            return [];
        }

        $sanitized = [];
        $text_fields = [
            'first_name', 'last_name', 'company', 'address_1', 'address_2',
            'city', 'state', 'postcode', 'country', 'phone',
        ];

        foreach ( $text_fields as $field ) {
            if ( isset( $address[ $field ] ) ) {
                $sanitized[ $field ] = self::text( $address[ $field ] );
            }
        }

        // Handle email separately
        if ( isset( $address['email'] ) ) {
            $sanitized['email'] = self::email( $address['email'] );
        }

        return $sanitized;
    }

    /**
     * Sanitize line item data array.
     *
     * Sanitizes line item data for orders.
     *
     * @since 1.0.0
     * @param mixed $item The line item array to sanitize.
     * @return array Sanitized line item data.
     */
    public static function line_item( $item ) {
        if ( ! is_array( $item ) ) {
            return [];
        }

        $sanitized = [];

        // Integer fields
        $int_fields = [ 'product_id', 'variation_id', 'quantity' ];
        foreach ( $int_fields as $field ) {
            if ( isset( $item[ $field ] ) ) {
                $sanitized[ $field ] = self::absint( $item[ $field ] );
            }
        }

        // Price/decimal fields
        $price_fields = [ 'subtotal', 'total', 'subtotal_tax', 'total_tax' ];
        foreach ( $price_fields as $field ) {
            if ( isset( $item[ $field ] ) ) {
                $sanitized[ $field ] = self::price( $item[ $field ] );
            }
        }

        // Text fields
        if ( isset( $item['name'] ) ) {
            $sanitized['name'] = self::text( $item['name'] );
        }

        return $sanitized;
    }

    /**
     * Sanitize product data from REST API request.
     *
     * @since 1.0.0
     * @param array $data The product data array to sanitize.
     * @return array Sanitized product data.
     */
    public static function product_data( $data ) {
        if ( ! is_array( $data ) ) {
            return [];
        }

        $sanitized = [];

        // Text fields
        $text_fields = [ 'name', 'slug' ];
        foreach ( $text_fields as $field ) {
            if ( isset( $data[ $field ] ) ) {
                $sanitized[ $field ] = self::text( $data[ $field ] );
            }
        }

        // HTML/textarea fields (descriptions)
        $html_fields = [ 'description', 'short_description' ];
        foreach ( $html_fields as $field ) {
            if ( isset( $data[ $field ] ) ) {
                $sanitized[ $field ] = self::html( $data[ $field ] );
            }
        }

        // SKU
        if ( isset( $data['sku'] ) ) {
            $sanitized['sku'] = self::sku( $data['sku'] );
        }

        // Product type
        if ( isset( $data['type'] ) ) {
            $sanitized['type'] = self::product_type( $data['type'] );
        }

        // Price fields
        $price_fields = [ 'regular_price', 'sale_price', 'price' ];
        foreach ( $price_fields as $field ) {
            if ( isset( $data[ $field ] ) ) {
                $sanitized[ $field ] = self::price( $data[ $field ] );
            }
        }

        // Integer fields
        if ( isset( $data['stock_quantity'] ) ) {
            $sanitized['stock_quantity'] = self::int( $data['stock_quantity'] );
        }

        // Boolean fields
        if ( isset( $data['manage_stock'] ) ) {
            $sanitized['manage_stock'] = self::bool( $data['manage_stock'] );
        }

        return $sanitized;
    }

    /**
     * Sanitize order data from REST API request.
     *
     * @since 1.0.0
     * @param array $data The order data array to sanitize.
     * @return array Sanitized order data.
     */
    public static function order_data( $data ) {
        if ( ! is_array( $data ) ) {
            return [];
        }

        $sanitized = [];

        // Status
        if ( isset( $data['status'] ) ) {
            $sanitized['status'] = self::key( $data['status'] );
        }

        // Payment method
        if ( isset( $data['payment_method'] ) ) {
            $sanitized['payment_method'] = self::payment_method( $data['payment_method'] );
        }

        // Customer note (textarea)
        if ( isset( $data['customer_note'] ) ) {
            $sanitized['customer_note'] = self::textarea( $data['customer_note'] );
        }

        // Billing address
        if ( isset( $data['billing'] ) && is_array( $data['billing'] ) ) {
            $sanitized['billing'] = self::address( $data['billing'] );
        }

        // Shipping address
        if ( isset( $data['shipping'] ) && is_array( $data['shipping'] ) ) {
            $sanitized['shipping'] = self::address( $data['shipping'] );
        }

        // Line items
        if ( isset( $data['line_items'] ) && is_array( $data['line_items'] ) ) {
            $sanitized['line_items'] = [];
            foreach ( $data['line_items'] as $item ) {
                $sanitized_item = self::line_item( $item );
                if ( ! empty( $sanitized_item ) ) {
                    $sanitized['line_items'][] = $sanitized_item;
                }
            }
        }

        return $sanitized;
    }

    /**
     * Sanitize a value by type.
     *
     * @since 1.0.0
     * @param mixed  $value The value to sanitize.
     * @param string $type  The type of sanitization.
     * @return mixed Sanitized value.
     */
    public static function sanitize_by_type( $value, $type ) {
        switch ( $type ) {
            case 'int':
            case 'integer':
                return self::int( $value );
            case 'absint':
                return self::absint( $value );
            case 'float':
                return self::float( $value );
            case 'price':
                return self::price( $value );
            case 'bool':
            case 'boolean':
                return self::bool( $value );
            case 'email':
                return self::email( $value );
            case 'url':
                return self::url( $value );
            case 'key':
                return self::key( $value );
            case 'html':
                return self::html( $value );
            case 'textarea':
                return self::textarea( $value );
            case 'sku':
                return self::sku( $value );
            case 'array':
                return self::array( $value );
            case 'text':
            default:
                return self::text( $value );
        }
    }
}
