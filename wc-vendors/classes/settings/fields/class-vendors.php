<?php
/**
 * Fields for the Vendors settings group.
 *
 * @package WCVendors/Settings
 * @since   2.7.4
 */

namespace WCVendors\Settings\Fields;

use WCVendors\Settings\Registry;

defined( 'ABSPATH' ) || exit;

/**
 * Class Vendors.
 */
class Vendors extends Field_Group {

    /**
     * Add the Vendors sections and fields.
     *
     * @param Registry $registry Settings registry.
     */
    public static function add( $registry ) {
        self::onboarding( $registry );
        self::permissions( $registry );
        self::dashboard( $registry );
        self::storefronts( $registry );
    }

    /**
     * Vendors > Onboarding.
     *
     * @param Registry $registry Settings registry.
     */
    protected static function onboarding( $registry ) {
        $registry->add_section( 'onboarding', 'applications', __( 'Applications', 'wc-vendors' ) );
        $registry->add_section( 'onboarding', 'entry_points', __( 'Entry points', 'wc-vendors' ) );
        $registry->add_section( 'onboarding', 'messages', __( 'Messages', 'wc-vendors' ) );

        self::add_fields(
            $registry,
            array(
                'page'           => 'onboarding',
                'section'        => 'applications',
                'legacy_tab'     => 'general',
                'legacy_section' => '',
            ),
            array(
                array(
                    'key'     => 'wcvendors_vendor_allow_registration',
                    /* translators: %s: vendor name */
                    'label'   => sprintf( __( 'Users can apply to become a %s', 'wc-vendors' ), wcv_get_vendor_name( true, false ) ),
                    'type'    => 'checkbox',
                    'default' => 'yes',
                ),
                array(
                    'key'     => 'wcvendors_vendor_approve_registration',
                    /* translators: %s: vendor name */
                    'label'   => sprintf( __( 'Approve each %s application by hand', 'wc-vendors' ), wcv_get_vendor_name( true, false ) ),
                    'type'    => 'checkbox',
                    'default' => 'no',
                ),
                array(
                    'key'         => 'wcvendors_terms_and_conditions_visibility',
                    'label'       => __( 'Always show the terms and conditions checkbox', 'wc-vendors' ),
                    /* translators: %s: vendor name */
                    'description' => sprintf( __( 'Show it even when "Become a %s" is not checked. The checkbox shows only when a terms and conditions page is set.', 'wc-vendors' ), wcv_get_vendor_name( true, false ) ),
                    'type'        => 'checkbox',
                    'default'     => 'yes',
                ),
            )
        );

        self::add_fields(
            $registry,
            array(
                'page'           => 'onboarding',
                'section'        => 'applications',
                'legacy_tab'     => 'display',
                'legacy_section' => '',
            ),
            array(
                array(
                    'key'     => 'wcvendors_vendor_terms_page_id',
                    'label'   => __( 'Terms and conditions page', 'wc-vendors' ),
                    'type'    => 'page',
                    'default' => '',
                    'flags'   => array( 'flush_rewrite' ),
                ),
            )
        );

        self::add_fields(
            $registry,
            array(
                'page'           => 'onboarding',
                'section'        => 'entry_points',
                'legacy_tab'     => 'display',
                'legacy_section' => 'labels',
            ),
            array(
                array(
                    'key'     => 'wcvendors_become_a_vendor_my_account_link_visibility',
                    /* translators: %s: vendor name */
                    'label'   => sprintf( __( 'Show the "Become a %s" link on the My Account page', 'wc-vendors' ), wcv_get_vendor_name() ),
                    'type'    => 'checkbox',
                    'default' => 'yes',
                ),
                array(
                    'key'         => 'wcvendors_label_become_a_vendor',
                    /* translators: %s: vendor name */
                    'label'       => sprintf( __( 'Text before "%s" in the link', 'wc-vendors' ), wcv_get_vendor_name() ),
                    /* translators: %s: vendor name */
                    'description' => sprintf( __( 'The singular term "%s" is added after this text.', 'wc-vendors' ), wcv_get_vendor_name() ),
                    'type'        => 'text',
                    'default'     => __( 'Become a', 'wc-vendors' ),
                ),
            )
        );

        self::add_fields(
            $registry,
            array(
                'page'           => 'onboarding',
                'section'        => 'entry_points',
                'legacy_tab'     => 'display',
                'legacy_section' => 'advanced',
            ),
            array(
                array(
                    'key'         => 'wcvendors_redirect_wp_registration_to_woocommerce_myaccount',
                    'label'       => __( 'Use WooCommerce registration', 'wc-vendors' ),
                    'description' => __( 'Send WordPress registration to the WooCommerce My Account page.', 'wc-vendors' ),
                    'type'        => 'checkbox',
                    'default'     => 'no',
                ),
            )
        );

        self::add_fields(
            $registry,
            array(
                'page'           => 'onboarding',
                'section'        => 'messages',
                'legacy_tab'     => 'display',
                'legacy_section' => '',
            ),
            array(
                array(
                    'key'         => 'wcvendors_permission_denied_message',
                    'label'       => __( 'Permission denied message', 'wc-vendors' ),
                    /* translators: %s: vendor name */
                    'description' => sprintf( __( 'Shown to guests who try to open the %s dashboard.', 'wc-vendors' ), wcv_get_vendor_name( true, false ) ),
                    'type'        => 'wysiwyg',
                    'default'     => wcv_get_default_permission_denied_message(),
                ),
                array(
                    'key'     => 'wcvendors_permission_denied_message_button_text',
                    'label'   => __( 'Permission denied button text', 'wc-vendors' ),
                    'type'    => 'text',
                    'default' => __( 'Register as a Vendor', 'wc-vendors' ),
                ),
            )
        );
    }

    /**
     * Vendors > Permissions.
     *
     * @param Registry $registry Settings registry.
     */
    protected static function permissions( $registry ) {
        $vendors = wcv_get_vendor_name( false );

        $registry->add_section( 'permissions', 'products', __( 'Products', 'wc-vendors' ) );
        $registry->add_section( 'permissions', 'orders', __( 'Orders', 'wc-vendors' ) );
        $registry->add_section( 'permissions', 'customer_data', __( 'Customer data visibility', 'wc-vendors' ) );

        self::add_fields(
            $registry,
            array(
                'page'           => 'permissions',
                'section'        => 'products',
                'type'           => 'checkbox',
                'legacy_tab'     => 'capabilities',
                'legacy_section' => '',
            ),
            array(
                array(
                    'key'     => 'wcvendors_capability_products_enabled',
                    /* translators: %s: vendor name, plural */
                    'label'   => sprintf( __( '%s can add and edit products', 'wc-vendors' ), $vendors ),
                    'default' => 'yes',
                ),
                array(
                    'key'     => 'wcvendors_capability_products_edit',
                    /* translators: %s: vendor name, plural */
                    'label'   => sprintf( __( '%s can edit live products', 'wc-vendors' ), $vendors ),
                    'default' => 'yes',
                ),
                array(
                    'key'     => 'wcvendors_capability_products_purchase_own',
                    /* translators: %s: vendor name, plural */
                    'label'   => sprintf( __( '%s can buy their own products', 'wc-vendors' ), $vendors ),
                    'default' => 'no',
                ),
                array(
                    'key'     => 'wcvendors_capability_products_review_own',
                    /* translators: %s: vendor name, plural */
                    'label'   => sprintf( __( '%s can review their own products', 'wc-vendors' ), $vendors ),
                    'default' => 'no',
                ),
                array(
                    'key'     => 'wcvendors_vendor_trash_bin_enabled',
                    /* translators: %s: vendor name, plural */
                    'label'   => sprintf( __( '%s can view, restore and delete trashed products', 'wc-vendors' ), $vendors ),
                    'default' => 'no',
                ),
            )
        );

        self::add_fields(
            $registry,
            array(
                'page'           => 'permissions',
                'section'        => 'products',
                'type'           => 'checkbox',
                'legacy_tab'     => 'capabilities',
                'legacy_section' => 'product',
            ),
            array(
                array(
                    'key'     => 'wcvendors_capability_product_duplicate',
                    /* translators: %s: vendor name, plural */
                    'label'   => sprintf( __( '%s can duplicate products', 'wc-vendors' ), $vendors ),
                    'default' => 'no',
                ),
                array(
                    'key'     => 'wcvendors_capability_product_featured',
                    /* translators: %s: vendor name, plural */
                    'label'   => sprintf( __( '%s can mark products as featured', 'wc-vendors' ), $vendors ),
                    'default' => 'no',
                ),
                array(
                    'key'     => 'wcvendors_capability_create_product_tags',
                    /* translators: %s: vendor name, plural */
                    'label'   => sprintf( __( '%s can create new tags', 'wc-vendors' ), $vendors ),
                    'default' => 'yes',
                ),
            )
        );

        self::add_fields(
            $registry,
            array(
                'page'           => 'permissions',
                'section'        => 'orders',
                'type'           => 'checkbox',
                'legacy_tab'     => 'capabilities',
                'legacy_section' => 'order',
            ),
            array(
                array(
                    'key'     => 'wcvendors_capability_order_read_notes',
                    /* translators: %s: vendor name, plural */
                    'label'   => sprintf( __( '%s can view order notes', 'wc-vendors' ), $vendors ),
                    'default' => 'yes',
                ),
                array(
                    'key'     => 'wcvendors_capability_order_update_notes',
                    /* translators: %s: vendor name, plural */
                    'label'   => sprintf( __( '%s can add order notes', 'wc-vendors' ), $vendors ),
                    'default' => 'yes',
                ),
            )
        );

        self::add_fields(
            $registry,
            array(
                'page'           => 'permissions',
                'section'        => 'orders',
                'legacy_tab'     => 'capabilities',
                'legacy_section' => '',
            ),
            array(
                array(
                    'key'     => 'wcvendors_capability_orders_export',
                    /* translators: %s: vendor name, plural */
                    'label'   => sprintf( __( '%s can export their orders to CSV', 'wc-vendors' ), $vendors ),
                    'type'    => 'checkbox',
                    'default' => 'yes',
                ),
            )
        );

        self::add_fields(
            $registry,
            array(
                'page'           => 'permissions',
                'section'        => 'customer_data',
                'type'           => 'checkbox',
                'legacy_tab'     => 'capabilities',
                'legacy_section' => 'order',
            ),
            array(
                array(
                    'key'     => 'wcvendors_capability_order_customer_name',
                    /* translators: %s: vendor name, plural */
                    'label'   => sprintf( __( '%s can see the customer name', 'wc-vendors' ), $vendors ),
                    'default' => 'yes',
                ),
                array(
                    'key'     => 'wcvendors_capability_order_customer_shipping_name',
                    /* translators: %s: vendor name, plural */
                    'label'   => sprintf( __( '%s can see the customer shipping name', 'wc-vendors' ), $vendors ),
                    'default' => 'yes',
                ),
                array(
                    'key'     => 'wcvendors_capability_order_customer_billing',
                    /* translators: %s: vendor name, plural */
                    'label'   => sprintf( __( '%s can see the customer billing address', 'wc-vendors' ), $vendors ),
                    'default' => 'yes',
                ),
                array(
                    'key'     => 'wcvendors_capability_order_customer_shipping',
                    /* translators: %s: vendor name, plural */
                    'label'   => sprintf( __( '%s can see the customer shipping address', 'wc-vendors' ), $vendors ),
                    'default' => 'yes',
                ),
                array(
                    'key'     => 'wcvendors_capability_order_customer_email',
                    /* translators: %s: vendor name, plural */
                    'label'   => sprintf( __( '%s can see the customer email', 'wc-vendors' ), $vendors ),
                    'default' => 'yes',
                ),
                array(
                    'key'     => 'wcvendors_capability_order_customer_phone',
                    /* translators: %s: vendor name, plural */
                    'label'   => sprintf( __( '%s can see the customer phone', 'wc-vendors' ), $vendors ),
                    'default' => 'yes',
                ),
                array(
                    'key'     => 'wcvendors_capability_order_payment_method',
                    /* translators: %s: vendor name, plural */
                    'label'   => sprintf( __( '%s can see the payment method', 'wc-vendors' ), $vendors ),
                    'default' => 'no',
                ),
            )
        );
    }

    /**
     * Vendors > Dashboard.
     *
     * @param Registry $registry Settings registry.
     */
    protected static function dashboard( $registry ) {
        $registry->add_section( 'dashboard', 'navigation', __( 'Menu & page headings', 'wc-vendors' ) );
        $registry->add_section( 'dashboard', 'data_display', __( 'Data display', 'wc-vendors' ) );
        $registry->add_section( 'dashboard', 'pagination', __( 'Pagination', 'wc-vendors' ) );

        self::add_fields(
            $registry,
            array(
                'page'           => 'dashboard',
                'section'        => 'navigation',
                'type'           => 'checkbox',
                'default'        => 'no',
                'legacy_tab'     => 'display',
                'legacy_section' => 'advanced',
            ),
            array(
                array(
                    'key'   => 'wcvendors_dashboard_sticky_menu',
                    'label' => __( 'Keep the dashboard menu visible on scroll', 'wc-vendors' ),
                ),
                array(
                    'key'   => 'wcvendors_dashboard_scroll_to_top',
                    'label' => __( 'Show a scroll to top button', 'wc-vendors' ),
                ),
                array(
                    'key'         => 'wcvendors_dashboard_show_all_menu_items',
                    'label'       => __( 'Show all menu items in the menu bar', 'wc-vendors' ),
                    'description' => __( 'Do not collapse extra items into a burger menu.', 'wc-vendors' ),
                ),
            )
        );

        $headings = array();

        foreach ( wcv_get_dashboard_heading_pages() as $slug => $label ) {
            $headings[] = array(
                'key'          => 'wcvendors_dashboard_headings',
                /* translators: %s: dashboard page name */
                'label'        => sprintf( __( '%s page heading', 'wc-vendors' ), $label ),
                'description'  => __( 'Leave blank to use the default label.', 'wc-vendors' ),
                'placeholder'  => $label,
                'storage'      => 'serialized',
                'storage_args' => array( 'sub_key' => $slug ),
            );
        }

        self::add_fields(
            $registry,
            array(
                'page'           => 'dashboard',
                'section'        => 'navigation',
                'type'           => 'text',
                'default'        => '',
                'legacy_tab'     => 'display',
                'legacy_section' => 'labels',
            ),
            $headings
        );

        self::add_fields(
            $registry,
            array(
                'page'           => 'dashboard',
                'section'        => 'data_display',
                'legacy_tab'     => 'commission',
                'legacy_section' => '',
            ),
            array(
                array(
                    'key'         => 'wcvendors_dashboard_orders_show_reversed_orders',
                    'label'       => __( 'Show reversed and refunded orders on the orders dashboard', 'wc-vendors' ),
                    'description' => __( 'When off, the order list hides these orders.', 'wc-vendors' ),
                    'type'        => 'checkbox',
                    'default'     => 'no',
                ),
            )
        );

        self::add_fields(
            $registry,
            array(
                'page'           => 'dashboard',
                'section'        => 'pagination',
                'type'           => 'number',
                'default'        => 20,
                'legacy_tab'     => 'display',
                'legacy_section' => '',
            ),
            array(
                array(
                    'key'   => 'wcvendors_orders_per_page',
                    'label' => __( 'Orders per page', 'wc-vendors' ),
                ),
                array(
                    'key'   => 'wcvendors_products_per_page',
                    'label' => __( 'Products per page', 'wc-vendors' ),
                ),
            )
        );
    }

    /**
     * Vendors > Storefronts.
     *
     * @param Registry $registry Settings registry.
     */
    protected static function storefronts( $registry ) {
        $vendor = wcv_get_vendor_name( true, false );

        $registry->add_section( 'storefronts', 'store_pages', __( 'Store pages', 'wc-vendors' ) );
        $registry->add_section( 'storefronts', 'labels', __( 'Labels & badges', 'wc-vendors' ) );
        /* translators: %s: vendor name, plural */
        $registry->add_section( 'storefronts', 'vendors_list', sprintf( __( '%s list', 'wc-vendors' ), wcv_get_vendor_name( false ) ) );

        self::add_fields(
            $registry,
            array(
                'page'           => 'storefronts',
                'section'        => 'store_pages',
                'legacy_tab'     => 'display',
                'legacy_section' => '',
            ),
            array(
                array(
                    'key'     => 'wcvendors_display_shop_headers',
                    /* translators: %s: vendor name */
                    'label'   => sprintf( __( 'Show the %s shop header', 'wc-vendors' ), $vendor ),
                    'type'    => 'checkbox',
                    'default' => 'no',
                ),
                array(
                    'key'     => 'wcvendors_store_single_headers',
                    'label'   => __( 'Show the shop header on single product pages', 'wc-vendors' ),
                    'type'    => 'checkbox',
                    'default' => 'no',
                    'show_if' => array( 'wcvendors_display_shop_headers' => true ),
                ),
                array(
                    'key'     => 'wcvendors_display_shop_description',
                    /* translators: %s: vendor name */
                    'label'   => sprintf( __( 'Show the %s shop description', 'wc-vendors' ), $vendor ),
                    'type'    => 'checkbox',
                    'default' => 'no',
                ),
                array(
                    'key'         => 'wcvendors_display_shop_description_html',
                    /* translators: %s: vendor name */
                    'label'       => sprintf( __( 'Allow HTML in the %s shop description', 'wc-vendors' ), $vendor ),
                    /* translators: %s: vendor name */
                    'description' => sprintf( __( 'You can change this per %s on the user account.', 'wc-vendors' ), $vendor ),
                    'type'        => 'checkbox',
                    'default'     => 'no',
                ),
                array(
                    'key'     => 'wcvendors_vendor_shop_sidebar_enabled',
                    /* translators: %s: vendor name */
                    'label'   => sprintf( __( 'Show a sidebar on %s store pages', 'wc-vendors' ), $vendor ),
                    'type'    => 'checkbox',
                    'default' => 'no',
                ),
                array(
                    'key'     => 'wcvendors_display_shop_display_name',
                    /* translators: %s: vendor name */
                    'label'   => sprintf( __( '%s display name', 'wc-vendors' ), wcv_get_vendor_name() ),
                    'type'    => 'select',
                    'default' => 'shop_name',
                    'options' => array(
                        'display_name' => __( 'Display name', 'wc-vendors' ),
                        'shop_name'    => __( 'Shop name', 'wc-vendors' ),
                        /* translators: %s: vendor name */
                        'user_login'   => sprintf( __( '%s Username', 'wc-vendors' ), wcv_get_vendor_name() ),
                        /* translators: %s: vendor name */
                        'user_email'   => sprintf( __( '%s Email', 'wc-vendors' ), wcv_get_vendor_name() ),
                    ),
                ),
                array(
                    'key'     => 'wcvendors_display_vendors_avatar_source',
                    'label'   => __( 'Default avatar', 'wc-vendors' ),
                    'type'    => 'select',
                    'default' => 'gravatar_default',
                    'options' => wcv_get_avatar_sources(),
                ),
            )
        );

        self::add_fields(
            $registry,
            array(
                'page'           => 'storefronts',
                'section'        => 'labels',
                'legacy_tab'     => 'display',
                'legacy_section' => 'labels',
            ),
            array(
                array(
                    'key'     => 'wcvendors_display_label_sold_by_enable',
                    'label'   => __( 'Show "Sold by" labels', 'wc-vendors' ),
                    'type'    => 'checkbox',
                    'default' => 'yes',
                ),
                array(
                    'key'     => 'wcvendors_label_sold_by',
                    'label'   => __( '"Sold by" label', 'wc-vendors' ),
                    'type'    => 'text',
                    'default' => __( 'Sold By', 'wc-vendors' ),
                ),
                array(
                    'key'     => 'wcvendors_label_sold_by_separator',
                    'label'   => __( '"Sold by" separator', 'wc-vendors' ),
                    'type'    => 'text',
                    'default' => __( ':', 'wc-vendors' ),
                ),
                array(
                    'key'     => 'wcvendors_label_store_info_enable',
                    /* translators: %s: vendor name */
                    'label'   => sprintf( __( 'Show the %s store info tab on product pages', 'wc-vendors' ), $vendor ),
                    'type'    => 'checkbox',
                    'default' => 'yes',
                ),
                array(
                    'key'     => 'wcvendors_display_label_store_info',
                    'label'   => __( 'Store info tab label', 'wc-vendors' ),
                    'type'    => 'text',
                    'default' => __( 'Store Info', 'wc-vendors' ),
                    'show_if' => array( 'wcvendors_label_store_info_enable' => true ),
                ),
            )
        );

        self::add_fields(
            $registry,
            array(
                'page'           => 'storefronts',
                'section'        => 'vendors_list',
                'legacy_tab'     => 'display',
                'legacy_section' => '',
            ),
            array(
                array(
                    'key'     => 'wcvendors_display_vendors_list_type',
                    /* translators: %s: vendor name */
                    'label'   => sprintf( __( 'Default %s list layout', 'wc-vendors' ), $vendor ),
                    'type'    => 'select',
                    'default' => 'grid',
                    'options' => array(
                        'grid' => __( 'Grid', 'wc-vendors' ),
                        'list' => __( 'List', 'wc-vendors' ),
                    ),
                ),
            )
        );

        if ( ! is_wcv_pro_active() ) {
            $registry->add_section( 'storefronts', 'store_form', __( 'Store form', 'wc-vendors' ) );

            self::add_matrix_preview(
                $registry,
                array(
                    'key'            => 'wcvendors_form_preview_store',
                    'page'           => 'storefronts',
                    'section'        => 'store_form',
                    'label'          => __( 'Store settings form fields', 'wc-vendors' ),
                    'legacy_section' => '',
                    'options'        => self::store_form_rows(),
                )
            );
        }
    }

    /**
     * Store settings form rows, as in the free Forms tab.
     *
     * @return array
     */
    protected static function store_form_rows() {
        return self::matrix_groups(
            array(
                array(
                    __( 'Form tabs', 'wc-vendors' ),
                    false,
                    array( __( 'Store', 'wc-vendors' ), __( 'Payouts', 'wc-vendors' ) ),
                ),
                array(
                    __( 'Store tab fields', 'wc-vendors' ),
                    true,
                    array(
                        /* translators: %s: vendor name */
                        sprintf( __( '%s name', 'wc-vendors' ), wcv_get_vendor_name() ),
                        __( 'Store description', 'wc-vendors' ),
                        __( 'Seller info', 'wc-vendors' ),
                        __( 'Company / blog URL', 'wc-vendors' ),
                        __( 'Store phone', 'wc-vendors' ),
                        /* translators: %s: vendor name */
                        sprintf( __( 'Store address (if you turn this off, %s shipping does not work)', 'wc-vendors' ), wcv_get_vendor_name( true, false ) ),
                    ),
                ),
                array(
                    __( 'Payouts tab fields', 'wc-vendors' ),
                    false,
                    array(
                        __( 'PayPal email', 'wc-vendors' ),
                        __( 'PayPal payout method', 'wc-vendors' ),
                        __( 'Venmo ID', 'wc-vendors' ),
                        __( 'Bank Account Name', 'wc-vendors' ),
                        __( 'Bank Account Number', 'wc-vendors' ),
                        __( 'Bank Name', 'wc-vendors' ),
                        __( 'Routing number', 'wc-vendors' ),
                        __( 'IBAN', 'wc-vendors' ),
                        __( 'BIC/SWIFT', 'wc-vendors' ),
                    ),
                ),
            )
        );
    }
}
