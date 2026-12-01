<?php
/**
 * Fields for the Payments settings group.
 *
 * @package WCVendors/Settings
 * @since   2.7.4
 */

namespace WCVendors\Settings\Fields;

use WCVendors\Settings\Registry;

defined( 'ABSPATH' ) || exit;

/**
 * Class Payments.
 */
class Payments extends Field_Group {

    /**
     * Add the Payments sections and fields.
     *
     * @param Registry $registry Settings registry.
     */
    public static function add( $registry ) {
        self::commissions( $registry );
        self::payouts( $registry );
    }

    /**
     * Payments > Commissions.
     *
     * @param Registry $registry Settings registry.
     */
    protected static function commissions( $registry ) {
        $vendor = wcv_get_vendor_name( true, false );

        $registry->add_section( 'commissions', 'base_commission', __( 'Base commission', 'wc-vendors' ) );
        /* translators: %s: vendor name, plural */
        $registry->add_section( 'commissions', 'what_vendors_receive', sprintf( __( 'What %s receive', 'wc-vendors' ), wcv_get_vendor_name( false, false ) ) );

        self::add_fields(
            $registry,
            array(
                'page'           => 'commissions',
                'section'        => 'base_commission',
                'legacy_tab'     => 'commission',
                'legacy_section' => '',
            ),
            array(
                array(
                    'key'         => 'wcvendors_vendor_commission_rate',
                    /* translators: %s: vendor name */
                    'label'       => sprintf( __( '%s commission %%', 'wc-vendors' ), wcv_get_vendor_name() ),
                    'description' => __( 'A number from 0 to 100.', 'wc-vendors' ),
                    'type'        => 'text',
                    'suffix'      => '%',
                    'default'     => '50',
                    'sanitize'    => 'commission_rate',
                ),
            )
        );

        $receive = array(
            array(
                'key'     => 'wcvendors_vendor_give_taxes',
                /* translators: %s: vendor name */
                'label'   => sprintf( __( 'Give taxes to the %s', 'wc-vendors' ), $vendor ),
                'type'    => 'checkbox',
                'default' => 'no',
            ),
        );

        /* translators: %s: vendor name */
        $give_shipping = sprintf( __( 'Give shipping to the %s', 'wc-vendors' ), $vendor );

        if ( is_wcv_pro_active() ) {
            $receive[] = array(
                'key'     => 'wcvendors_vendor_give_shipping',
                'label'   => $give_shipping,
                'type'    => 'checkbox',
                'default' => 'no',
            );
        }

        self::add_fields(
            $registry,
            array(
                'page'           => 'commissions',
                'section'        => 'what_vendors_receive',
                'legacy_tab'     => 'general',
                'legacy_section' => '',
            ),
            $receive
        );

        if ( ! is_wcv_pro_active() ) {
            self::add_locked_previews(
                $registry,
                array(
                    'page'    => 'commissions',
                    'section' => 'what_vendors_receive',
                ),
                array(
                    array(
                        'key'         => 'wcvendors_preview_commissions_give_shipping',
                        'label'       => $give_shipping,
                        'description' => __( 'Requires WC Vendors Pro.', 'wc-vendors' ),
                        'type'        => 'checkbox',
                        'default'     => 'no',
                    ),
                )
            );
        }
    }

    /**
     * Payments > Payouts.
     *
     * @param Registry $registry Settings registry.
     */
    protected static function payouts( $registry ) {
        $registry->add_section(
            'payouts',
            'paypal',
            __( 'PayPal Payouts', 'wc-vendors' ),
            __( 'Used by the PayPal payouts file export on the Commissions screen.', 'wc-vendors' )
        );

        self::add_fields(
            $registry,
            array(
                'page'           => 'payouts',
                'section'        => 'paypal',
                'legacy_tab'     => 'commission',
                'legacy_section' => 'paypal',
            ),
            array(
                array(
                    'key'     => 'wcvendors_paypal_web_currency',
                    'label'   => __( 'Payout currency', 'wc-vendors' ),
                    'type'    => 'select',
                    'default' => get_woocommerce_currency(),
                    'options' => wcv_paypal_currencies(),
                ),
                array(
                    'key'     => 'wcvendors_paypal_payout_note',
                    'label'   => __( 'Payout note', 'wc-vendors' ),
                    'type'    => 'textarea',
                    /* translators: %s: site name */
                    'default' => sprintf( __( 'Commission payout for %s', 'wc-vendors' ), get_bloginfo( 'name' ) ),
                ),
            )
        );
    }
}
