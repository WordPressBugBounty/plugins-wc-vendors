<?php
/**
 * Settings field entry model.
 *
 * @package WCVendors/Settings
 * @since   2.7.4
 */

namespace WCVendors\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Class Field.
 */
class Field {

    /**
     * Field types the registry accepts.
     */
    const TYPES = array(
        'text',
        'email',
        'number',
        'password',
        'color',
        'textarea',
        'select',
        'multiselect',
        'radio',
        'checkbox',
        'page',
        'multi_page',
        'country',
        'multi_country',
        'image',
        'wysiwyg',
        'matrix',
        'repeater',
        'action',
        'webhook_health',
        'email_directory',
    );

    /**
     * Storage types the storage adapter supports.
     */
    const STORAGES = array( 'option', 'serialized', 'array', 'callback' );

    /**
     * Fill defaults and derive the field id.
     *
     * The id is the option key, or `key.sub_key` for serialized storage, so
     * two sub-key fields on one option do not collide. `default` is the stored value.
     *
     * @param array $entry Raw field entry.
     * @return array|\WP_Error Normalized entry, or an error that names the problem.
     */
    public static function normalize( $entry ) {
        $entry = wp_parse_args(
            (array) $entry,
            array(
                'id'             => '',
                'key'            => '',
                'group'          => '',
                'page'           => '',
                'section'        => 'default',
                'label'          => '',
                'description'    => '',
                'placeholder'    => '',
                'suffix'         => '',
                'min'            => '',
                'type'           => 'text',
                'default'        => '',
                'options'        => array(),
                'invert'         => false,
                'owner'          => 'wc-vendors',
                'storage'        => 'option',
                'storage_args'   => array(),
                'legacy_tab'     => '',
                'legacy_section' => '',
                'show_if'        => array(),
                'sanitize'       => '',
                'flags'          => array(),
                'action'         => '',
            )
        );

        if ( '' === $entry['key'] || ! is_string( $entry['key'] ) ) {
            return new \WP_Error( 'wcv_settings_field_key', 'A settings field needs a string key.' );
        }

        if ( ! in_array( $entry['type'], self::TYPES, true ) ) {
            return new \WP_Error( 'wcv_settings_field_type', sprintf( 'Unknown settings field type "%s" on "%s".', $entry['type'], $entry['key'] ) );
        }

        if ( ! in_array( $entry['storage'], self::STORAGES, true ) ) {
            return new \WP_Error( 'wcv_settings_field_storage', sprintf( 'Unknown settings storage "%s" on "%s".', $entry['storage'], $entry['key'] ) );
        }

        if ( 'serialized' === $entry['storage'] && empty( $entry['storage_args']['sub_key'] ) ) {
            return new \WP_Error( 'wcv_settings_field_sub_key', sprintf( 'Serialized field "%s" needs storage_args.sub_key.', $entry['key'] ) );
        }

        if ( ( 'action' === $entry['type'] && '' === $entry['action'] ) || ( '' !== $entry['action'] && ! preg_match( '/^[a-z0-9_-]+$/', (string) $entry['action'] ) ) ) {
            return new \WP_Error( 'wcv_settings_field_action', sprintf( 'Field "%s" needs an action id that matches [a-z0-9_-]+.', $entry['key'] ) );
        }

        if ( '' === $entry['id'] ) {
            $entry['id'] = 'serialized' === $entry['storage']
                ? $entry['key'] . '.' . $entry['storage_args']['sub_key']
                : $entry['key'];
        }

        $entry['invert'] = (bool) $entry['invert'];
        $entry['flags']  = array_values( (array) $entry['flags'] );

        return $entry;
    }

    /**
     * Strip server-only values before the entry goes to the client.
     *
     * @param array $entry Normalized entry.
     * @return array
     */
    public static function to_schema( $entry ) {
        $sub_key = isset( $entry['storage_args']['sub_key'] ) ? $entry['storage_args']['sub_key'] : null;

        unset( $entry['storage_args'] );

        if ( ! is_string( $entry['sanitize'] ) ) {
            $entry['sanitize'] = 'custom';
        }

        $entry['sub_key'] = $sub_key;
        $entry['show_if'] = (object) $entry['show_if'];

        return $entry;
    }
}
