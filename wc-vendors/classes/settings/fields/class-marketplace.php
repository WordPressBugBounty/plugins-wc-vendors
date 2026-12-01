<?php
/**
 * Fields for the Marketplace settings group.
 *
 * @package WCVendors/Settings
 * @since   2.7.4
 */

namespace WCVendors\Settings\Fields;

use WCVendors\Settings\Registry;

defined( 'ABSPATH' ) || exit;

/**
 * Class Marketplace.
 */
class Marketplace extends Field_Group {

    /**
     * Add the Marketplace sections and fields.
     *
     * @param Registry $registry Settings registry.
     */
    public static function add( $registry ) {
        self::general( $registry );
    }

    /**
     * Marketplace > General.
     *
     * @param Registry $registry Settings registry.
     */
    protected static function general( $registry ) {
        $registry->add_section( 'general', 'terminology', __( 'Terminology', 'wc-vendors' ) );
        $registry->add_section( 'general', 'pages', __( 'Pages', 'wc-vendors' ) );
        $registry->add_section( 'general', 'urls', __( 'URLs', 'wc-vendors' ) );
        /* translators: %s: vendor name */
        $registry->add_section( 'general', 'vendor_accounts', sprintf( __( '%s accounts', 'wc-vendors' ), wcv_get_vendor_name() ) );

        self::add_fields(
            $registry,
            array(
                'page'           => 'general',
                'section'        => 'terminology',
                'legacy_tab'     => 'display',
                'legacy_section' => 'labels',
            ),
            array(
                array(
                    'key'         => 'wcvendors_vendor_singular',
                    'label'       => __( 'Singular term', 'wc-vendors' ),
                    'description' => __( 'Replaces the word "Vendor" everywhere.', 'wc-vendors' ),
                    'type'        => 'text',
                    'default'     => wcv_get_vendor_name(),
                ),
                array(
                    'key'         => 'wcvendors_vendor_plural',
                    'label'       => __( 'Plural term', 'wc-vendors' ),
                    'description' => __( 'Replaces the word "Vendors" everywhere.', 'wc-vendors' ),
                    'type'        => 'text',
                    'default'     => wcv_get_vendor_name( false ),
                ),
            )
        );

        $pages = array(
            array(
                'key'         => 'wcvendors_vendor_dashboard_page_id',
                'label'       => __( 'Dashboard page', 'wc-vendors' ),
                'description' => __( 'The page must contain the [wcv_vendor_dashboard] shortcode.', 'wc-vendors' ),
            ),
            array(
                'key'         => 'wcvendors_vendors_page_id',
                /* translators: %s: vendor name, plural */
                'label'       => sprintf( __( '%s list page', 'wc-vendors' ), wcv_get_vendor_name( false ) ),
                'description' => sprintf(
                    /* translators: %s: shortcode */
                    __( 'The page must contain the %s shortcode.', 'wc-vendors' ),
                    is_wcv_pro_active() ? '[wcv_pro_vendorslist]' : '[wcv_vendorslist]'
                ),
            ),
        );

        if ( ! maybe_load_new_dashboard() ) {
            $pages[] = array(
                'key'         => 'wcvendors_shop_settings_page_id',
                'label'       => __( 'Shop settings page', 'wc-vendors' ),
                'description' => __( 'The page must contain the [wcv_shop_settings] shortcode.', 'wc-vendors' ),
            );
            $pages[] = array(
                'key'         => 'wcvendors_product_orders_page_id',
                'label'       => __( 'Orders page', 'wc-vendors' ),
                'description' => __( 'The page must contain the [wcv_orders] shortcode.', 'wc-vendors' ),
            );
        }

        self::add_fields(
            $registry,
            array(
                'page'           => 'general',
                'section'        => 'pages',
                'type'           => 'page',
                'default'        => '',
                'flags'          => array( 'flush_rewrite' ),
                'legacy_tab'     => 'display',
                'legacy_section' => '',
            ),
            $pages
        );

        self::add_fields(
            $registry,
            array(
                'page'           => 'general',
                'section'        => 'urls',
                'legacy_tab'     => 'display',
                'legacy_section' => '',
            ),
            array(
                array(
                    'key'         => 'wcvendors_vendor_shop_permalink',
                    /* translators: %s: vendor name */
                    'label'       => sprintf( __( '%s store URL base', 'wc-vendors' ), wcv_get_vendor_name() ),
                    'description' => __( 'For example, "vendors" gives store URLs like /vendors/store-name/.', 'wc-vendors' ),
                    'type'        => 'text',
                    'default'     => 'vendors',
                    'sanitize'    => 'text',
                    'flags'       => array( 'flush_rewrite' ),
                ),
            )
        );

        $accounts = array(
            array(
                'key'         => 'wcvendors_vendor_primary_role',
                /* translators: %s: vendor name */
                'label'       => sprintf( __( 'Make the %s role the primary role', 'wc-vendors' ), wcv_get_vendor_name( true, false ) ),
                /* translators: %s: vendor name */
                'description' => sprintf( __( 'A user with more than one role gets the %s role as the first role.', 'wc-vendors' ), wcv_get_vendor_name( true, false ) ),
                'type'        => 'checkbox',
                'default'     => 'no',
            ),
        );

        if ( maybe_load_new_dashboard() ) {
            $accounts[] = array(
                'key'         => 'wcvendors_vendor_can_access_wp_admin',
                /* translators: %s: vendor name, plural */
                'label'       => sprintf( __( '%s can access WP Admin', 'wc-vendors' ), wcv_get_vendor_name( false ) ),
                /* translators: %s: vendor name, plural */
                'description' => sprintf( __( 'When off, %s who open WP Admin go to their dashboard.', 'wc-vendors' ), wcv_get_vendor_name( false, false ) ),
                'type'        => 'checkbox',
                'default'     => 'no',
            );
        }

        self::add_fields(
            $registry,
            array(
                'page'           => 'general',
                'section'        => 'vendor_accounts',
                'legacy_tab'     => 'general',
                'legacy_section' => '',
            ),
            $accounts
        );
    }
}
