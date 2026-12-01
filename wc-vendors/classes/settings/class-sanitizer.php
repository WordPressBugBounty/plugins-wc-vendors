<?php
/**
 * Named sanitizers for settings field values.
 *
 * @package WCVendors/Settings
 * @since   2.7.4
 */

namespace WCVendors\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Class Sanitizer.
 */
class Sanitizer {

    /**
     * Sanitize a UI value and return its stored form, or an error.
     *
     * Each named rule stores the same value as the legacy
     * WCVendors_Admin_Settings::save_fields() did for the same field type.
     *
     * @param array $field Normalized field entry.
     * @param mixed $value Value as the UI sends it.
     * @return mixed|\WP_Error
     */
    public static function apply( $field, $value ) {
        $rule = $field['sanitize'];

        if ( is_callable( $rule ) && ! is_string( $rule ) ) {
            return call_user_func( $rule, $value, $field );
        }

        if ( '' === $rule ) {
            $rule = 'checkbox' === $field['type'] ? 'bool' : 'text';
        }

        switch ( $rule ) {
            case 'bool':
                return Storage::to_stored( $field, $value );

            case 'text':
            case 'int':
                return self::scalar( $field, $value, 'wc_clean' );

            case 'textarea':
            case 'css':
                return self::scalar( $field, $value, array( __CLASS__, 'kses_post_trim' ) );

            case 'kses':
                return self::scalar( $field, $value, array( __CLASS__, 'kses_post_unless_unfiltered' ) );

            case 'none':
                // Only for callback fields, whose write callback checks the value.
                if ( 'callback' !== $field['storage'] ) {
                    /* translators: %s: settings field label */
                    return self::error( $field, 'wcv_settings_sanitize_unknown', __( '%s has no sanitizer.', 'wc-vendors' ) );
                }
                return $value;

            case 'choice':
                return self::choice( $field, $value );

            case 'choice_list':
                return self::choice_list( $field, $value );

            case 'page_id':
                return self::page_id( $field, $value );

            case 'commission_rate':
                return self::commission_rate( $field, $value );
        }

        /* translators: %s: settings field label */
        return self::error( $field, 'wcv_settings_sanitize_unknown', __( '%s has no sanitizer.', 'wc-vendors' ) );
    }

    /**
     * Apply a callable to a scalar value.
     *
     * @param array    $field    Field entry.
     * @param mixed    $value    UI value.
     * @param callable $callback Sanitizing callable.
     * @return string|\WP_Error
     */
    protected static function scalar( $field, $value, $callback ) {
        if ( null === $value ) {
            $value = '';
        }

        if ( ! is_scalar( $value ) ) {
            /* translators: %s: settings field label */
            return self::error( $field, 'wcv_settings_invalid_type', __( '%s must be a single value.', 'wc-vendors' ) );
        }

        return call_user_func( $callback, (string) $value );
    }

    /**
     * Trim then wp_kses_post(), as the legacy textarea save did.
     *
     * @param string $value UI value.
     * @return string
     */
    public static function kses_post_trim( $value ) {
        return wp_kses_post( trim( $value ) );
    }

    /**
     * Keep raw HTML for users with unfiltered_html, else wp_kses_post().
     *
     * @param string $value UI value.
     * @return string
     */
    public static function kses_post_unless_unfiltered( $value ) {
        return current_user_can( 'unfiltered_html' ) ? $value : wp_kses_post( $value );
    }

    /**
     * One key of the field options.
     *
     * @param array $field Field entry.
     * @param mixed $value UI value.
     * @return string|\WP_Error
     */
    protected static function choice( $field, $value ) {
        $value = self::scalar( $field, $value, 'wc_clean' );

        if ( is_wp_error( $value ) ) {
            return $value;
        }

        if ( ! self::is_option_key( $field, $value ) ) {
            /* translators: %s: settings field label */
            return self::error( $field, 'wcv_settings_invalid_choice', __( '%s is not one of the allowed values.', 'wc-vendors' ) );
        }

        return $value;
    }

    /**
     * A list of keys of the field options. Empty entries are dropped, as the legacy multiselect did.
     *
     * @param array $field Field entry.
     * @param mixed $value UI value.
     * @return array|\WP_Error
     */
    protected static function choice_list( $field, $value ) {
        if ( null === $value || '' === $value ) {
            $value = array();
        }

        if ( ! is_array( $value ) ) {
            /* translators: %s: settings field label */
            return self::error( $field, 'wcv_settings_invalid_type', __( '%s must be a list.', 'wc-vendors' ) );
        }

        $value = array_values( array_filter( array_map( 'wc_clean', $value ) ) );

        foreach ( $value as $item ) {
            if ( ! is_scalar( $item ) || ! self::is_option_key( $field, $item ) ) {
                /* translators: %s: settings field label */
                return self::error( $field, 'wcv_settings_invalid_choice', __( '%s has a value that is not allowed.', 'wc-vendors' ) );
            }
        }

        return $value;
    }

    /**
     * Empty, or the id of an existing page. Stored as a string, as the legacy save did.
     *
     * @param array $field Field entry.
     * @param mixed $value UI value.
     * @return string|\WP_Error
     */
    protected static function page_id( $field, $value ) {
        $value = self::scalar( $field, $value, 'wc_clean' );

        if ( is_wp_error( $value ) || '' === $value || '0' === $value ) {
            return is_wp_error( $value ) ? $value : '';
        }

        if ( ! ctype_digit( $value ) || 'page' !== get_post_type( (int) $value ) ) {
            /* translators: %s: settings field label */
            return self::error( $field, 'wcv_settings_invalid_page', __( '%s is not a page.', 'wc-vendors' ) );
        }

        return $value;
    }

    /**
     * A number from 0 to 100, with a dot or the WooCommerce decimal separator.
     *
     * @param array $field Field entry.
     * @param mixed $value UI value.
     * @return string|\WP_Error
     */
    protected static function commission_rate( $field, $value ) {
        $value = self::scalar( $field, $value, 'wc_clean' );

        if ( is_wp_error( $value ) ) {
            return $value;
        }

        $number = str_replace( array( wc_get_price_decimal_separator(), ',' ), '.', $value );

        if ( '' === $value || ! is_numeric( $number ) || (float) $number < 0 || (float) $number > 100 ) {
            /* translators: %s: settings field label */
            return self::error( $field, 'wcv_settings_invalid_rate', __( '%s must be a number from 0 to 100.', 'wc-vendors' ) );
        }

        return $value;
    }

    /**
     * Whether a value is a key of the field options.
     *
     * @param array  $field Field entry.
     * @param string $value Candidate.
     * @return bool
     */
    protected static function is_option_key( $field, $value ) {
        return in_array( (string) $value, array_map( 'strval', array_keys( (array) $field['options'] ) ), true );
    }

    /**
     * Build a field error from a translated message with %s for the field label.
     *
     * @param array  $field   Field entry.
     * @param string $code    Error code.
     * @param string $message Translated message with one %s for the label.
     * @return \WP_Error
     */
    public static function error( $field, $code, $message ) {
        $label = '' !== $field['label'] ? $field['label'] : $field['id'];

        return new \WP_Error( $code, sprintf( $message, wp_strip_all_tags( $label ) ) );
    }
}
