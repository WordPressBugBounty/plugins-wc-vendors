<?php
/**
 * Fields for the Communications settings group.
 *
 * @package WCVendors/Settings
 * @since   2.7.4
 */

namespace WCVendors\Settings\Fields;

use WCVendors\Settings\Registry;

defined( 'ABSPATH' ) || exit;

/**
 * Class Communications.
 */
class Communications extends Field_Group {

    /**
     * Add the Communications sections and fields.
     *
     * @param Registry $registry Settings registry.
     */
    public static function add( $registry ) {
        self::emails( $registry );
    }

    /**
     * Communications > Emails & Notifications.
     *
     * @param Registry $registry Settings registry.
     */
    protected static function emails( $registry ) {
        $vendor = wcv_get_vendor_name( true, false );

        $registry->add_section( 'emails', 'directory', __( 'Email directory', 'wc-vendors' ) );
        $registry->add_section( 'emails', 'stock_alerts', __( 'Stock alerts', 'wc-vendors' ) );

        $registry->add_field(
            array(
                'key'          => 'wcvendors_email_directory',
                'page'         => 'emails',
                'section'      => 'directory',
                'type'         => 'email_directory',
                'label'        => __( 'Emails', 'wc-vendors' ),
                'description'  => __( 'Turn emails on or off. Edit opens the WooCommerce email editor.', 'wc-vendors' ),
                'default'      => null,
                'sanitize'     => 'none',
                'storage'      => 'callback',
                'storage_args' => array(
                    'read'  => array( __CLASS__, 'read_email_directory' ),
                    'write' => array( __CLASS__, 'write_email_directory' ),
                ),
            )
        );

        $registry->add_section( 'emails', 'reminders', __( 'Reminders', 'wc-vendors' ) );

        self::add_fields(
            $registry,
            array(
                'page'           => 'emails',
                'section'        => 'stock_alerts',
                'type'           => 'checkbox',
                'default'        => 'yes',
                'legacy_tab'     => 'wc_inventory',
                'legacy_section' => '',
            ),
            array(
                array(
                    'key'   => 'wcvendors_notify_low_stock',
                    /* translators: %s: vendor name */
                    'label' => sprintf( __( 'Send low stock notifications to the %s', 'wc-vendors' ), $vendor ),
                ),
                array(
                    'key'   => 'wcvendors_notify_no_stock',
                    /* translators: %s: vendor name */
                    'label' => sprintf( __( 'Send out of stock notifications to the %s', 'wc-vendors' ), $vendor ),
                ),
                array(
                    'key'   => 'wcvendors_notify_backorder_stock',
                    /* translators: %s: vendor name */
                    'label' => sprintf( __( 'Send backorder notifications to the %s', 'wc-vendors' ), $vendor ),
                ),
            )
        );

        $enabled = array( 'wcvendors_notify_vendor_out_of_stock' => true );

        self::add_fields(
            $registry,
            array(
                'page'           => 'emails',
                'section'        => 'reminders',
                'legacy_tab'     => 'notifications',
                'legacy_section' => '',
            ),
            array(
                array(
                    'key'         => 'wcvendors_notify_vendor_out_of_stock',
                    /* translators: %s: vendor name, plural */
                    'label'       => sprintf( __( 'Send out of stock reminders to %s', 'wc-vendors' ), wcv_get_vendor_name( false, false ) ),
                    'description' => __( 'Runs the daily stock check. The out of stock reminder email in the email directory must also be on.', 'wc-vendors' ),
                    'type'        => 'checkbox',
                    'default'     => 'no',
                ),
                array(
                    'key'         => 'wcvendors_out_of_stock_threshold_days',
                    'label'       => __( 'Reminder threshold (days)', 'wc-vendors' ),
                    'description' => __( 'Days a product must be out of stock before the first reminder. 0 = remind as soon as the product is out of stock.', 'wc-vendors' ),
                    'type'        => 'number',
                    'default'     => '7',
                    'min'         => 0,
                    'show_if'     => $enabled,
                ),
                array(
                    'key'     => 'wcvendors_out_of_stock_reminder_frequency',
                    'label'   => __( 'Reminder frequency', 'wc-vendors' ),
                    'type'    => 'select',
                    'default' => 'weekly',
                    'options' => array(
                        'weekly'  => __( 'Weekly', 'wc-vendors' ),
                        'monthly' => __( 'Monthly', 'wc-vendors' ),
                    ),
                    'show_if' => $enabled,
                ),
            )
        );
    }

    /**
     * Read the email directory field. The directory has no value of its own.
     *
     * @return null
     */
    public static function read_email_directory() {
        return null;
    }

    /**
     * Refuse an email directory write. Each email saves through the emails route.
     *
     * @param array $field Field entry.
     * @return \WP_Error
     */
    public static function write_email_directory( $field ) {
        return new \WP_Error(
            'wcv_settings_email_directory_read_only',
            sprintf( 'Field "%s" saves through the settings emails route.', $field['id'] )
        );
    }
}
