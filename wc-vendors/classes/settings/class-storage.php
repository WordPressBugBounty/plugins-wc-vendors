<?php
/**
 * Read and write one settings field value.
 *
 * @package WCVendors/Settings
 * @since   2.7.4
 */

namespace WCVendors\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Class Storage.
 */
class Storage {

    /**
     * Read the value of a field as the UI shows it.
     *
     * @param array $field Normalized field entry.
     * @return mixed|\WP_Error
     */
    public static function read( $field ) {
        $value = self::read_stored( $field );

        if ( is_wp_error( $value ) ) {
            return $value;
        }

        if ( 'checkbox' === $field['type'] ) {
            $value = wc_string_to_bool( $value );
            $value = $field['invert'] ? ! $value : $value;
        }

        return $value;
    }

    /**
     * Convert a UI value to the value the storage holds. No database access.
     *
     * @param array $field Normalized field entry.
     * @param mixed $value Value as the UI shows it.
     * @return mixed
     */
    public static function to_stored( $field, $value ) {
        if ( 'checkbox' === $field['type'] ) {
            $value = wc_string_to_bool( $value );
            return wc_bool_to_string( $field['invert'] ? ! $value : $value );
        }

        if ( 'array' === $field['storage'] ) {
            return self::to_array( $value );
        }

        return $value;
    }

    /**
     * Read the stored value of a field, with no UI conversion.
     *
     * @param array $field Normalized field entry.
     * @return mixed|\WP_Error
     */
    public static function read_stored( $field ) {
        $args = (array) $field['storage_args'];

        switch ( $field['storage'] ) {
            case 'serialized':
                $row = get_option( $field['key'], array() );
                return is_array( $row ) && array_key_exists( $args['sub_key'], $row ) ? $row[ $args['sub_key'] ] : $field['default'];

            case 'array':
                return self::to_array( get_option( $field['key'], $field['default'] ) );

            case 'callback':
                if ( empty( $args['read'] ) || ! is_callable( $args['read'] ) ) {
                    return self::callback_error( $field );
                }
                return call_user_func( $args['read'], $field );

            default:
                return get_option( $field['key'], $field['default'] );
        }
    }

    /**
     * Whether the field has no stored row yet. Callback fields are never missing.
     *
     * @param array $field Normalized field entry.
     * @return bool
     */
    public static function is_missing( $field ) {
        if ( 'callback' === $field['storage'] ) {
            return false;
        }

        $row = get_option( $field['key'], null );

        if ( 'serialized' === $field['storage'] ) {
            return ! is_array( $row ) || ! array_key_exists( $field['storage_args']['sub_key'], $row );
        }

        return null === $row;
    }

    /**
     * Write stored values of option, array and serialized fields, one update per option key.
     *
     * Serialized fields on one option merge into a single row read once.
     * Callback fields are skipped; see write_callback().
     *
     * @param array $fields Normalized field entries keyed by field id.
     * @param array $stored Stored values keyed by field id.
     */
    public static function write_many( $fields, $stored ) {
        $rows = array();

        foreach ( $stored as $id => $value ) {
            $field = $fields[ $id ];

            if ( 'callback' === $field['storage'] ) {
                continue;
            }

            if ( 'serialized' === $field['storage'] ) {
                if ( ! isset( $rows[ $field['key'] ] ) ) {
                    $row                   = get_option( $field['key'], array() );
                    $rows[ $field['key'] ] = is_array( $row ) ? $row : array();
                }
                $rows[ $field['key'] ][ $field['storage_args']['sub_key'] ] = $value;
                continue;
            }

            $rows[ $field['key'] ] = $value;
        }

        foreach ( $rows as $key => $row ) {
            update_option( $key, $row );
        }
    }

    /**
     * Write a stored value through the write callback of a callback field.
     *
     * @param array $field  Normalized field entry.
     * @param mixed $stored Stored value.
     * @return bool|\WP_Error
     */
    public static function write_callback( $field, $stored ) {
        $args = (array) $field['storage_args'];

        if ( empty( $args['write'] ) || ! is_callable( $args['write'] ) ) {
            return self::callback_error( $field );
        }

        return call_user_func( $args['write'], $field, $stored );
    }

    /**
     * Cast a stored value to a list. An empty value is an empty list.
     *
     * @param mixed $value Stored value.
     * @return array
     */
    protected static function to_array( $value ) {
        return ( '' === $value || false === $value || null === $value ) ? array() : (array) $value;
    }

    /**
     * Error for a callback field with no usable callable.
     *
     * @param array $field Normalized field entry.
     * @return \WP_Error
     */
    public static function callback_error( $field ) {
        return new \WP_Error(
            'wcv_settings_storage_callback',
            sprintf( 'Callback storage on "%s" needs callable read and write handlers.', $field['id'] )
        );
    }
}
