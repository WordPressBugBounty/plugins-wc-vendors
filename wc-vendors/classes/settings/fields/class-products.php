<?php
/**
 * Fields for the Products settings group.
 *
 * @package WCVendors/Settings
 * @since   2.7.4
 */

namespace WCVendors\Settings\Fields;

use WCVendors\Settings\Registry;

defined( 'ABSPATH' ) || exit;

/**
 * Class Products.
 */
class Products extends Field_Group {

    /**
     * Add the Products sections and fields.
     *
     * @param Registry $registry Settings registry.
     */
    public static function add( $registry ) {
        self::catalog( $registry );
        self::product_form( $registry );
    }

    /**
     * Products > Catalog.
     *
     * @param Registry $registry Settings registry.
     */
    protected static function catalog( $registry ) {
        $vendors = wcv_get_vendor_name( false, false );

        /* translators: %s: vendor name, plural */
        $registry->add_section( 'catalog', 'what_vendors_sell', sprintf( __( 'What %s can sell', 'wc-vendors' ), $vendors ) );
        $registry->add_section( 'catalog', 'moderation', __( 'Moderation & approval', 'wc-vendors' ) );

        self::add_fields(
            $registry,
            array(
                'page'           => 'catalog',
                'section'        => 'what_vendors_sell',
                'legacy_tab'     => 'capabilities',
                'legacy_section' => 'product',
            ),
            array(
                array(
                    'key'         => 'wcvendors_capability_product_types',
                    /* translators: %s: vendor name, plural */
                    'label'       => sprintf( __( 'Product types hidden from %s', 'wc-vendors' ), $vendors ),
                    'type'        => 'multiselect',
                    /* translators: %s: vendor name, plural */
                    'description' => sprintf( __( 'The items you select are hidden from %s.', 'wc-vendors' ), $vendors ),
                    'placeholder' => __( 'Select items to hide', 'wc-vendors' ),
                    'default'     => array(),
                    'storage'     => 'array',
                    'options'     => wc_get_product_types(),
                ),
                array(
                    'key'         => 'wcvendors_capability_product_type_options',
                    /* translators: %s: vendor name, plural */
                    'label'       => sprintf( __( 'Product type options hidden from %s', 'wc-vendors' ), $vendors ),
                    'type'        => 'multiselect',
                    /* translators: %s: vendor name, plural */
                    'description' => sprintf( __( 'The items you select are hidden from %s.', 'wc-vendors' ), $vendors ),
                    'placeholder' => __( 'Select items to hide', 'wc-vendors' ),
                    'default'     => array(),
                    'storage'     => 'array',
                    'options'     => wcv_get_product_type_options(),
                ),
                array(
                    'key'         => 'wcvendors_capability_product_data_tabs',
                    /* translators: %s: vendor name, plural */
                    'label'       => sprintf( __( 'Product data tabs hidden from %s', 'wc-vendors' ), $vendors ),
                    'type'        => 'multiselect',
                    /* translators: %s: vendor name, plural */
                    'description' => sprintf( __( 'The items you select are hidden from %s.', 'wc-vendors' ), $vendors ),
                    'placeholder' => __( 'Select items to hide', 'wc-vendors' ),
                    'default'     => array(),
                    'storage'     => 'array',
                    'options'     => wcv_get_product_data_tabs(),
                ),
                array(
                    'key'     => 'wcvendors_capability_product_sku',
                    /* translators: %s: vendor name, plural */
                    'label'   => sprintf( __( 'Show the SKU field to %s', 'wc-vendors' ), $vendors ),
                    'type'    => 'checkbox',
                    'default' => 'no',
                    'invert'  => true,
                ),
                array(
                    'key'     => 'wcvendors_capability_product_taxes',
                    /* translators: %s: vendor name, plural */
                    'label'   => sprintf( __( 'Show the tax fields to %s', 'wc-vendors' ), $vendors ),
                    'type'    => 'checkbox',
                    'default' => 'no',
                    'invert'  => true,
                ),
            )
        );

        self::add_fields(
            $registry,
            array(
                'page'           => 'catalog',
                'section'        => 'moderation',
                'type'           => 'checkbox',
                'legacy_tab'     => 'capabilities',
                'legacy_section' => '',
            ),
            array(
                array(
                    'key'     => 'wcvendors_capability_products_live',
                    'label'   => __( 'Products publish without approval', 'wc-vendors' ),
                    'default' => 'yes',
                ),
                array(
                    'key'         => 'wcvendors_capability_ai_moderate',
                    'label'       => __( 'Moderate new products with AI', 'wc-vendors' ),
                    'description' => __( 'Needs the StoreAgent AI plugin, active and connected. Turning this on turns off "Products publish without approval".', 'wc-vendors' ),
                    'default'     => 'no',
                ),
            )
        );

        self::add_fields(
            $registry,
            array(
                'page'           => 'catalog',
                'section'        => 'moderation',
                'legacy_tab'     => 'capabilities',
                'legacy_section' => 'product',
            ),
            array(
                array(
                    'key'     => 'wcvendors_pending_vendor_product_action',
                    /* translators: %s: vendor name */
                    'label'   => sprintf( __( 'When a %s is set to pending', 'wc-vendors' ), wcv_get_vendor_name( true, false ) ),
                    'type'    => 'select',
                    'default' => 'do_nothing',
                    'options' => array(
                        'do_nothing'     => __( 'Leave products as is', 'wc-vendors' ),
                        'set_to_draft'   => __( 'Set products to Draft', 'wc-vendors' ),
                        'set_to_pending' => __( 'Set products to Pending Review', 'wc-vendors' ),
                    ),
                ),
            )
        );
    }

    /**
     * Products > Product Form.
     *
     * @param Registry $registry Settings registry.
     */
    protected static function product_form( $registry ) {
        if ( is_wcv_pro_active() ) {
            return;
        }

        $registry->add_section( 'product_form', 'product_form', __( 'Product form', 'wc-vendors' ) );

        self::add_matrix_preview(
            $registry,
            array(
                'key'            => 'wcvendors_form_preview_product',
                'page'           => 'product_form',
                'section'        => 'product_form',
                'label'          => __( 'Product form fields', 'wc-vendors' ),
                'legacy_section' => 'product',
                'options'        => self::product_form_rows(),
            )
        );
    }

    /**
     * Product form rows, as in the free Forms tab.
     *
     * @return array
     */
    protected static function product_form_rows() {
        return self::matrix_groups(
            array(
                array(
                    __( 'Basic', 'wc-vendors' ),
                    true,
                    array(
                        __( 'Description', 'wc-vendors' ),
                        __( 'Short Description', 'wc-vendors' ),
                        __( 'Categories', 'wc-vendors' ),
                        __( 'Tags', 'wc-vendors' ),
                        __( 'Attributes', 'wc-vendors' ),
                    ),
                ),
                array(
                    __( 'Media', 'wc-vendors' ),
                    true,
                    array(
                        __( 'Featured Image (also disables the gallery)', 'wc-vendors' ),
                        __( 'Gallery', 'wc-vendors' ),
                    ),
                ),
                array(
                    __( 'General', 'wc-vendors' ),
                    true,
                    array(
                        __( 'SKU', 'wc-vendors' ),
                        __( 'Private listing', 'wc-vendors' ),
                        __( 'External URL', 'wc-vendors' ),
                        __( 'Button text for external url', 'wc-vendors' ),
                        __( 'Price (disables sale price)', 'wc-vendors' ),
                        __( 'Sale price', 'wc-vendors' ),
                        __( 'Tax', 'wc-vendors' ),
                        __( 'Download files (also disables all download fields)', 'wc-vendors' ),
                        /* translators: %s: vendor name, plural */
                        sprintf( __( 'Disable the %s ability to change file URL to prevent remote file URLs', 'wc-vendors' ), wcv_get_vendor_name( false, false ) ),
                        __( 'Download limit', 'wc-vendors' ),
                        __( 'Download expiry', 'wc-vendors' ),
                        __( 'Download type', 'wc-vendors' ),
                    ),
                ),
                array(
                    __( 'Inventory', 'wc-vendors' ),
                    true,
                    array(
                        __( 'Manage Inventory (also disables all inventory fields)', 'wc-vendors' ),
                        __( 'Stock qty', 'wc-vendors' ),
                        __( 'Backorders', 'wc-vendors' ),
                        __( 'Stock status', 'wc-vendors' ),
                        __( 'Low stock threshold', 'wc-vendors' ),
                        __( 'Sold individually', 'wc-vendors' ),
                    ),
                ),
                array(
                    __( 'Shipping', 'wc-vendors' ),
                    true,
                    array(
                        __( 'Weight', 'wc-vendors' ),
                        __( 'Dimensions', 'wc-vendors' ),
                        __( 'Shipping class', 'wc-vendors' ),
                    ),
                ),
                array(
                    __( 'Upsells / Cross sells', 'wc-vendors' ),
                    true,
                    array(
                        __( 'Up sells', 'wc-vendors' ),
                        __( 'Cross sells', 'wc-vendors' ),
                        __( 'Grouped Products', 'wc-vendors' ),
                    ),
                ),
                array(
                    __( 'Variations', 'wc-vendors' ),
                    true,
                    array(
                        __( 'Featured Image', 'wc-vendors' ),
                        __( 'SKU', 'wc-vendors' ),
                        __( 'Enabled', 'wc-vendors' ),
                        __( 'Downloadable', 'wc-vendors' ),
                        __( 'Virtual', 'wc-vendors' ),
                        __( 'Manage Stock', 'wc-vendors' ),
                        __( 'Price', 'wc-vendors' ),
                        __( 'Sale Price', 'wc-vendors' ),
                        __( 'Stock QTY', 'wc-vendors' ),
                        __( 'Allow backorders', 'wc-vendors' ),
                        __( 'Stock Status', 'wc-vendors' ),
                        __( 'Weight', 'wc-vendors' ),
                        __( 'Dimensions', 'wc-vendors' ),
                        __( 'Shipping Class', 'wc-vendors' ),
                        __( 'Tax Class', 'wc-vendors' ),
                        __( 'Description', 'wc-vendors' ),
                        __( 'Download files ( disables all download fields on variations )', 'wc-vendors' ),
                        __( 'Download limit', 'wc-vendors' ),
                        __( 'Download expiry', 'wc-vendors' ),
                    ),
                ),
                array(
                    __( 'Product SEO', 'wc-vendors' ),
                    false,
                    array(
                        __( 'Product SEO (Disables all product SEO fields)', 'wc-vendors' ),
                        __( 'Title', 'wc-vendors' ),
                        __( 'Description', 'wc-vendors' ),
                        __( 'Keywords', 'wc-vendors' ),
                        __( 'OpenGraph', 'wc-vendors' ),
                        __( 'Twitter', 'wc-vendors' ),
                    ),
                ),
                array(
                    __( 'Advanced', 'wc-vendors' ),
                    false,
                    array(
                        __( 'Purchase Notes', 'wc-vendors' ),
                        __( 'Product Order', 'wc-vendors' ),
                    ),
                ),
            )
        );
    }
}
