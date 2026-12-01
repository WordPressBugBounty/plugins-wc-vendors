<?php
/**
 * Shared helpers for the settings field groups.
 *
 * @package WCVendors/Settings
 * @since   2.7.4
 */

namespace WCVendors\Settings\Fields;

use WCVendors\Settings\Registry;

defined( 'ABSPATH' ) || exit;

/**
 * Class Field_Group.
 */
class Field_Group {

    /**
     * Named sanitizer per field type, used when an entry sets none.
     */
    const SANITIZE_BY_TYPE = array(
        'checkbox'    => 'bool',
        'text'        => 'text',
        'textarea'    => 'textarea',
        'number'      => 'int',
        'select'      => 'choice',
        'multiselect' => 'choice_list',
        'page'        => 'page_id',
        'wysiwyg'     => 'kses',
        'matrix'      => 'none',
    );

    /**
     * Add the free-plugin sections and fields.
     *
     * @param Registry $registry Settings registry.
     * @return Registry
     */
    public static function register( $registry ) {
        if ( ! $registry instanceof Registry ) {
            return $registry;
        }

        Marketplace::add( $registry );
        Vendors::add( $registry );
        Products::add( $registry );
        Payments::add( $registry );
        Communications::add( $registry );
        System::add( $registry );
        Pro_Previews::add( $registry );

        return $registry;
    }

    /**
     * Add fields that share a page, section and legacy location.
     *
     * @param Registry $registry Settings registry.
     * @param array    $common   Keys every entry shares.
     * @param array    $entries  Field entries.
     */
    protected static function add_fields( $registry, $common, $entries ) {
        foreach ( $entries as $entry ) {
            $entry = array_merge( $common, $entry );

            if ( empty( $entry['sanitize'] ) && isset( self::SANITIZE_BY_TYPE[ $entry['type'] ] ) ) {
                $entry['sanitize'] = self::SANITIZE_BY_TYPE[ $entry['type'] ];
            }

            $registry->add_field( $entry );
        }
    }

    /**
     * Add a locked form matrix preview. Free stores nothing for it.
     *
     * @param Registry $registry Settings registry.
     * @param array    $entry    Field entry.
     */
    protected static function add_matrix_preview( $registry, $entry ) {
        self::add_fields(
            $registry,
            array(
                'type'         => 'matrix',
                'default'      => array(),
                'owner'        => 'wc-vendors-pro',
                'storage'      => 'callback',
                'storage_args' => array(
                    'read'  => array( __CLASS__, 'read_matrix_preview' ),
                    'write' => array( __CLASS__, 'refuse_locked_write' ),
                ),
                'legacy_tab'   => 'form',
            ),
            array( $entry )
        );
    }

    /**
     * Add locked previews of Pro fields. Free stores nothing for them.
     *
     * @param Registry $registry Settings registry.
     * @param array    $common   Keys every entry shares.
     * @param array    $entries  Field entries.
     */
    protected static function add_locked_previews( $registry, $common, $entries ) {
        self::add_fields(
            $registry,
            array_merge(
                array(
                    'owner'        => 'wc-vendors-pro',
                    'storage'      => 'callback',
                    'storage_args' => array(
                        'read'  => array( __CLASS__, 'read_locked_preview' ),
                        'write' => array( __CLASS__, 'refuse_locked_write' ),
                    ),
                    'flags'        => array( 'locked' ),
                ),
                $common
            ),
            $entries
        );
    }

    /**
     * Read a locked preview. It shows the Pro default.
     *
     * @param array $field Field entry.
     * @return mixed
     */
    public static function read_locked_preview( $field ) {
        return $field['default'];
    }

    /**
     * Read a matrix preview. Every cell is off.
     *
     * @return array
     */
    public static function read_matrix_preview() {
        return array();
    }

    /**
     * Refuse a write to a locked Pro preview, matrix or field.
     *
     * @param array $field Field entry.
     * @return \WP_Error
     */
    public static function refuse_locked_write( $field ) {
        return new \WP_Error(
            'wcv_settings_pro_required',
            sprintf( 'Field "%s" needs WC Vendors Pro.', $field['id'] )
        );
    }

    /**
     * Build matrix groups from labels.
     *
     * @param array $groups Groups of label, required column flag and row labels.
     * @return array
     */
    protected static function matrix_groups( $groups ) {
        $out = array();

        foreach ( $groups as $group ) {
            $rows = array();

            foreach ( $group[2] as $label ) {
                $rows[] = array(
                    'label'        => $label,
                    'show_key'     => null,
                    'required_key' => null,
                );
            }

            $out[] = array(
                'label'           => $group[0],
                'required_column' => $group[1],
                'rows'            => $rows,
            );
        }

        return $out;
    }
}
