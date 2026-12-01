<?php
/**
 * Fields for the System settings group.
 *
 * @package WCVendors/Settings
 * @since   2.7.4
 */

namespace WCVendors\Settings\Fields;

use WCVendors\Settings\Registry;

defined( 'ABSPATH' ) || exit;

/**
 * Class System.
 */
class System extends Field_Group {

    /**
     * Add the System sections and fields.
     *
     * @param Registry $registry Settings registry.
     */
    public static function add( $registry ) {
        self::advanced( $registry );
    }

    /**
     * System > Advanced.
     *
     * @param Registry $registry Settings registry.
     */
    protected static function advanced( $registry ) {
        // Same gate as the legacy screen: a paid plugin ignores the tracking option.
        $show_tracking = ! \Usage::has_paid_plugin_active();

        $registry->add_section( 'advanced', 'performance', __( 'Performance', 'wc-vendors' ) );
        if ( $show_tracking ) {
            $registry->add_section( 'advanced', 'usage_tracking', __( 'Usage tracking', 'wc-vendors' ) );
        }
        $registry->add_section( 'advanced', 'theme_compatibility', __( 'Theme compatibility', 'wc-vendors' ) );
        $registry->add_section(
            'advanced',
            'data_management',
            __( 'Data management', 'wc-vendors' ),
            __( 'These options run when you deactivate the plugin. You cannot get deleted data back.', 'wc-vendors' )
        );

        self::add_fields(
            $registry,
            array(
                'page'           => 'advanced',
                'section'        => 'performance',
                'legacy_tab'     => 'general',
                'legacy_section' => '',
            ),
            array(
                array(
                    'key'     => 'wcvendors_enable_dashboard_cache',
                    'label'   => __( 'Cache the Marketplace Dashboard', 'wc-vendors' ),
                    'type'    => 'checkbox',
                    'default' => 'yes',
                ),
            )
        );

        // No legacy_tab: the legacy screen moves this field between tabs at runtime.
        if ( $show_tracking ) {
            self::add_fields(
                $registry,
                array(
                    'page'    => 'advanced',
                    'section' => 'usage_tracking',
                ),
                array(
                    array(
                        'key'     => 'wcvendors_allow_tracking',
                        'label'   => __( 'Share non-sensitive usage data with WC Vendors', 'wc-vendors' ),
                        'type'    => 'checkbox',
                        'default' => 'no',
                    ),
                )
            );
        }

        self::add_fields(
            $registry,
            array(
                'page'           => 'advanced',
                'section'        => 'theme_compatibility',
                'legacy_tab'     => 'display',
                'legacy_section' => 'advanced',
            ),
            array(
                array(
                    'key'         => 'wcvendors_display_advanced_stylesheet',
                    'label'       => __( 'Product edit page CSS', 'wc-vendors' ),
                    /* translators: %s: vendor name, plural */
                    'description' => sprintf( __( 'Loaded on the WooCommerce product edit page in WP Admin for %s.', 'wc-vendors' ), wcv_get_vendor_name( false, false ) ),
                    'type'        => 'textarea',
                    'default'     => '',
                    'sanitize'    => 'css',
                ),
            )
        );

        $granular = array( 'wcvendors_uninstall_delete_all_data' => false );

        self::add_fields(
            $registry,
            array(
                'page'           => 'advanced',
                'section'        => 'data_management',
                'type'           => 'checkbox',
                'default'        => 'no',
                'flags'          => array( 'danger' ),
                'legacy_tab'     => 'advanced',
                'legacy_section' => '',
            ),
            array(
                array(
                    'key'         => 'wcvendors_uninstall_delete_all_data',
                    'label'       => __( 'Delete all WC Vendors data when you deactivate the plugin', 'wc-vendors' ),
                    'description' => __( 'Deletes the custom tables, settings, pages and roles. Turn this off to choose what to delete.', 'wc-vendors' ),
                ),
                array(
                    'key'         => 'wcvendors_uninstall_delete_custom_table',
                    'label'       => __( 'Delete the custom tables', 'wc-vendors' ),
                    'description' => __( 'This deletes all commissions.', 'wc-vendors' ),
                    'show_if'     => $granular,
                ),
                array(
                    'key'     => 'wcvendors_uninstall_delete_settings_options',
                    'label'   => __( 'Delete the settings options', 'wc-vendors' ),
                    'show_if' => $granular,
                ),
                array(
                    'key'     => 'wcvendors_uninstall_delete_custom_pages',
                    'label'   => __( 'Delete the pages WC Vendors created', 'wc-vendors' ),
                    'show_if' => $granular,
                ),
                array(
                    'key'     => 'wcvendors_uninstall_delete_vendor_roles',
                    'label'   => __( 'Remove the custom roles', 'wc-vendors' ),
                    'show_if' => $granular,
                ),
            )
        );
    }
}
