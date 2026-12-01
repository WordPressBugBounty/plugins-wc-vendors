<?php
/**
 * Email directory for the settings app: WC Vendors family emails grouped by recipient.
 *
 * @package WCVendors/Settings
 * @since   2.7.4
 */

namespace WCVendors\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Class Email_Directory.
 */
class Email_Directory {

    /**
     * Recipient groups in display order.
     */
    const GROUPS = array( 'admin', 'vendor', 'customer', 'legacy' );

    /**
     * Family emails by id: recipient group and owner plugin.
     */
    const EMAILS = array(
        'admin_notify_application'         => array( 'admin', 'wc-vendors' ),
        'admin_notify_approved'            => array( 'admin', 'wc-vendors' ),
        'admin_notify_product'             => array( 'admin', 'wc-vendors' ),
        'admin_notify_shipped'             => array( 'admin', 'wc-vendors' ),
        'product_report_submitted'         => array( 'admin', 'wc-vendors-pro' ),
        'admin_new_refund_request'         => array( 'admin', 'wc-vendors-gateway-stripe-connect' ),
        'vendor_notify_application'        => array( 'vendor', 'wc-vendors' ),
        'vendor_notify_approved'           => array( 'vendor', 'wc-vendors' ),
        'vendor_notify_denied'             => array( 'vendor', 'wc-vendors' ),
        'vendor_notify_order'              => array( 'vendor', 'wc-vendors' ),
        'vendor_notify_cancelled_order'    => array( 'vendor', 'wc-vendors' ),
        'wcv_vendor_out_of_stock_reminder' => array( 'vendor', 'wc-vendors' ),
        'wcv_vendor_statement_ready'       => array( 'vendor', 'wc-vendors-pro' ),
        'store_contact'                    => array( 'vendor', 'wc-vendors-pro' ),
        'product_report_accepted'          => array( 'vendor', 'wc-vendors-pro' ),
        'product_report_adjusted'          => array( 'vendor', 'wc-vendors-pro' ),
        'product_report_resolved'          => array( 'vendor', 'wc-vendors-pro' ),
        'product_report_responded'         => array( 'vendor', 'wc-vendors-pro' ),
        'vendor_refund_request_approved'   => array( 'vendor', 'wc-vendors-gateway-stripe-connect' ),
        'vendor_refund_request_rejected'   => array( 'vendor', 'wc-vendors-gateway-stripe-connect' ),
        'vendor_new_booking'               => array( 'vendor', 'wc-vendors-woocommerce-bookings' ),
        'vendor_booking_cancelled'         => array( 'vendor', 'wc-vendors-woocommerce-bookings' ),
        'wcv_wcs_cancelled_subscription'   => array( 'vendor', 'wc-vendors-woocommerce-subscriptions' ),
        'vendor_renewal_order'             => array( 'vendor', 'wc-vendors-woocommerce-subscriptions' ),
        'wcv_engage_vendor_new_follower'   => array( 'vendor', 'wc-vendors-engage' ),
        'customer_notify_shipped'          => array( 'customer', 'wc-vendors' ),
        'customer-mark-received'           => array( 'customer', 'wc-vendors-pro' ),
        'product_report_accepted_reporter' => array( 'customer', 'wc-vendors-pro' ),
        'wcv_vendor_invoice'               => array( 'customer', 'wc-vendors-pro' ),
        'wcv_sc_renewal_failed_email'      => array( 'customer', 'wc-vendors-gateway-stripe-connect' ),
        'vendor_application'               => array( 'legacy', 'wc-vendors' ),
        'admin_new_vendor_product'         => array( 'legacy', 'wc-vendors' ),
        'vendor_notify_shipped'            => array( 'legacy', 'wc-vendors' ),
    );

    /**
     * Get the directory map: email id => group and owner.
     *
     * @return array
     */
    private static function map() {
        $map = array();

        foreach ( self::EMAILS as $id => $entry ) {
            $map[ $id ] = array(
                'group' => $entry[0],
                'owner' => $entry[1],
            );
        }

        /**
         * Filter the email directory map. Add-ons add their emails here.
         *
         * @since 2.7.4
         *
         * @param array $map Email id => array( group, owner ). Group is admin, vendor, customer or legacy.
         *                   Ids must match [a-z0-9_-]+ or the toggle route cannot reach them.
         */
        $map = (array) apply_filters( 'wcvendors_settings_email_directory', $map );

        foreach ( $map as $id => $entry ) {
            $map[ $id ] = wp_parse_args(
                (array) $entry,
                array(
                    'group' => '',
                    'owner' => '',
                )
            );
        }

        return $map;
    }

    /**
     * Get the rows of the registered family emails, sorted by group.
     *
     * @return array
     */
    public static function rows() {
        $map  = self::map();
        $rows = array_fill_keys( self::GROUPS, array() );

        foreach ( WC()->mailer()->get_emails() as $key => $email ) {
            if ( ! $email instanceof \WC_Email || ! isset( $map[ $email->id ] ) ) {
                continue;
            }

            $row = self::row( $key, $email, $map[ $email->id ] );

            if ( isset( $rows[ $row['group'] ] ) ) {
                $rows[ $row['group'] ][] = $row;
            }
        }

        return array_merge( ...array_values( $rows ) );
    }

    /**
     * Turn one family email on or off through the storage adapter.
     *
     * @param string $id      Email id.
     * @param bool   $enabled New state.
     * @return array|null Fresh row, or null when the id is not in the directory or its email is not registered.
     */
    public static function set_enabled( $id, $enabled ) {
        $map = self::map();

        if ( ! isset( $map[ $id ] ) || ! in_array( $map[ $id ]['group'], self::GROUPS, true ) ) {
            return null;
        }

        foreach ( WC()->mailer()->get_emails() as $key => $email ) {
            if ( ! $email instanceof \WC_Email || $email->id !== $id ) {
                continue;
            }

            $field = Field::normalize(
                array(
                    'key'          => 'woocommerce_' . $id . '_settings',
                    'type'         => 'checkbox',
                    'storage'      => 'serialized',
                    'storage_args' => array( 'sub_key' => 'enabled' ),
                )
            );

            Storage::write_many(
                array( $field['id'] => $field ),
                array( $field['id'] => Storage::to_stored( $field, $enabled ) )
            );

            // The mailer keeps the old settings in memory.
            $email->init_settings();

            return self::row( $key, $email, $map[ $id ] );
        }

        return null;
    }

    /**
     * Build one row.
     *
     * The edit link uses the lower-case array key: WooCommerce matches the section on it, not on the email id.
     *
     * @param string    $key   Array key in the mailer email list.
     * @param \WC_Email $email Email object.
     * @param array     $entry Map entry.
     * @return array
     */
    private static function row( $key, $email, $entry ) {
        return array(
            'id'          => $email->id,
            'title'       => wp_strip_all_tags( $email->get_title() ),
            'description' => wp_strip_all_tags( $email->get_description() ),
            'group'       => (string) $entry['group'],
            'owner'       => (string) $entry['owner'],
            'enabled'     => 'yes' === $email->get_option( 'enabled' ),
            'edit_url'    => esc_url_raw( admin_url( 'admin.php?page=wc-settings&tab=email&section=' . strtolower( $key ) ) ),
        );
    }
}
