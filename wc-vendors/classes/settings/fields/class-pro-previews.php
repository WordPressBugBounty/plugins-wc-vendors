<?php
/**
 * Locked previews of the WC Vendors Pro settings pages.
 *
 * @package WCVendors/Settings
 * @since   2.7.4
 */

namespace WCVendors\Settings\Fields;

use WCVendors\Settings\Registry;

defined( 'ABSPATH' ) || exit;

/**
 * Class Pro_Previews.
 */
class Pro_Previews extends Field_Group {

    /**
     * Add the locked previews. Pro adds the real fields when it is active.
     *
     * @param Registry $registry Settings registry.
     */
    public static function add( $registry ) {
        if ( is_wcv_pro_active() ) {
            return;
        }

        self::add_page( $registry, 'statements', self::statements() );
        self::add_page( $registry, 'ratings', self::ratings() );
        self::add_page( $registry, 'product_reports', self::product_reports() );
    }

    /**
     * Add the sections and locked fields of one page.
     *
     * @param Registry $registry Settings registry.
     * @param string   $page     Page id.
     * @param array    $sections Section label and rows, keyed by section id.
     */
    protected static function add_page( $registry, $page, $sections ) {
        foreach ( $sections as $section => $data ) {
            $registry->add_section( $page, $section, $data[0] );

            $entries = array();

            // Row: key suffix, type, label, default, description, options, placeholder.
            foreach ( $data[1] as $row ) {
                $entries[] = array(
                    'key'         => 'wcvendors_preview_' . $page . '_' . $row[0],
                    'type'        => $row[1],
                    'label'       => $row[2],
                    'default'     => $row[3],
                    'description' => isset( $row[4] ) ? $row[4] : '',
                    'options'     => isset( $row[5] ) ? $row[5] : array(),
                    'placeholder' => isset( $row[6] ) ? $row[6] : '',
                );
            }

            self::add_locked_previews(
                $registry,
                array(
                    'page'    => $page,
                    'section' => $section,
                ),
                $entries
            );
        }
    }

    /**
     * Statements fields, as in the Pro Statements tab.
     *
     * @return array
     */
    protected static function statements() {
        $vendors = wcv_get_vendor_name( false, false );
        $plural  = wcv_get_vendor_name( false, true );

        return array(
            'statements_general' => array(
                __( 'Statements', 'wc-vendors' ),
                array(
                    /* translators: %s: vendor name */
                    array( 'enable_tab', 'checkbox', sprintf( __( 'Enable %s statements', 'wc-vendors' ), wcv_get_vendor_name( true, false ) ), 'yes' ),
                    /* translators: %s: vendor name, plural */
                    array( 'auto_generate', 'checkbox', __( 'Auto-generate statements', 'wc-vendors' ), 'yes', sprintf( __( 'Automatically generate monthly statements for all %s on the 1st of each month.', 'wc-vendors' ), $vendors ) ),
                    /* translators: %s: vendor name, plural */
                    array( 'email_notification', 'checkbox', __( 'Email notification', 'wc-vendors' ), 'yes', sprintf( __( 'Send %s an email when their monthly statement is generated.', 'wc-vendors' ), $vendors ) ),
                    /* translators: %s: vendor name, plural */
                    array( 'only_active_vendors', 'checkbox', sprintf( __( 'Only generate for %s with activity', 'wc-vendors' ), $vendors ), 'no' ),
                    array(
                        'recipient_mode',
                        'select',
                        __( 'Statement recipients', 'wc-vendors' ),
                        'all',
                        '',
                        array(
                            /* translators: %s: vendor name, plural */
                            'all'      => sprintf( __( 'All %s', 'wc-vendors' ), $plural ),
                            /* translators: %s: vendor name, plural */
                            'selected' => sprintf( __( 'Selected %s only', 'wc-vendors' ), $plural ),
                            /* translators: %s: vendor name, plural */
                            'excluded' => sprintf( __( 'All %s except selected', 'wc-vendors' ), $plural ),
                        ),
                    ),
                    array(
                        'vendor_self_generate',
                        'checkbox',
                        /* translators: %s: vendor name */
                        sprintf( __( '%s self-generation', 'wc-vendors' ), wcv_get_vendor_name( true, true ) ),
                        'yes',
                        /* translators: %s: vendor name, plural */
                        sprintf( __( 'Allow %s to generate statements for a chosen month from their dashboard.', 'wc-vendors' ), $vendors ),
                    ),
                    array( 'mark_commissions_paid', 'checkbox', __( 'Mark commissions paid with statement', 'wc-vendors' ), 'no' ),
                ),
            ),
            'statements_pdf'     => array(
                __( 'Statement PDF customization', 'wc-vendors' ),
                array(
                    array(
                        'pdf_logo_position',
                        'select',
                        __( 'Logo position', 'wc-vendors' ),
                        'top-left',
                        '',
                        array(
                            'top-left'  => __( 'Top left', 'wc-vendors' ),
                            'top-right' => __( 'Top right', 'wc-vendors' ),
                            'left'      => __( 'Left', 'wc-vendors' ),
                            'center'    => __( 'Center', 'wc-vendors' ),
                            'right'     => __( 'Right', 'wc-vendors' ),
                        ),
                    ),
                    array( 'pdf_logo_max_width', 'number', __( 'Logo max width (px)', 'wc-vendors' ), '200' ),
                    array( 'pdf_logo_max_height', 'number', __( 'Logo max height (px)', 'wc-vendors' ), '', __( 'Leave empty for no height limit.', 'wc-vendors' ), array(), __( 'Auto', 'wc-vendors' ) ),
                    array( 'pdf_header_note', 'textarea', __( 'Custom header note', 'wc-vendors' ), '', __( 'Optional text shown below the statement details and above the financial table. Line breaks are preserved.', 'wc-vendors' ) ),
                    array( 'pdf_footer_text', 'textarea', __( 'Custom footer text', 'wc-vendors' ), '' ),
                    array(
                        'pdf_visible_rows',
                        'multiselect',
                        __( 'Visible financial rows', 'wc-vendors' ),
                        array( 'orders', 'gross_revenue', 'commissions', 'tax', 'shipping', 'refunds', 'fees' ),
                        __( 'Choose which financial rows appear on the PDF. The Net Payable row is always shown.', 'wc-vendors' ),
                        array(
                            'orders'        => __( 'Orders', 'wc-vendors' ),
                            'gross_revenue' => __( 'Gross revenue', 'wc-vendors' ),
                            'commissions'   => __( 'Commissions', 'wc-vendors' ),
                            'tax'           => __( 'Tax', 'wc-vendors' ),
                            'shipping'      => __( 'Shipping', 'wc-vendors' ),
                            'refunds'       => __( 'Refunds', 'wc-vendors' ),
                            'fees'          => __( 'Fees', 'wc-vendors' ),
                        ),
                    ),
                    array( 'pdf_tax_rate', 'number', __( 'Additional tax rate (%)', 'wc-vendors' ), '0' ),
                    array( 'pdf_tax_label', 'text', __( 'Additional tax label', 'wc-vendors' ), __( 'Service Tax', 'wc-vendors' ), __( 'Label shown for the additional tax row on the PDF.', 'wc-vendors' ) ),
                ),
            ),
        );
    }

    /**
     * Ratings fields, as in the Pro Ratings tab.
     *
     * @return array
     */
    protected static function ratings() {
        return array(
            'ratings_general' => array(
                /* translators: %s: vendor name */
                sprintf( __( '%s ratings system', 'wc-vendors' ), wcv_get_vendor_name() ),
                array(
                    /* translators: %s: vendor name, plural */
                    array( 'feedback_system', 'checkbox', __( 'Feedback system', 'wc-vendors' ), 'yes', sprintf( __( 'Start all %s at a 5 star rating until they receive their first feedback score.', 'wc-vendors' ), wcv_get_vendor_name( false, false ) ) ),
                    /* translators: %s: vendor name */
                    array( 'feedback_sync_reviews', 'checkbox', __( 'Sync with WooCommerce reviews', 'wc-vendors' ), 'no', sprintf( __( 'Copy %s ratings to WooCommerce reviews.', 'wc-vendors' ), wcv_get_vendor_name( true, false ) ) ),
                    array( 'feedback_display', 'checkbox', __( 'Hide feedback on single product pages', 'wc-vendors' ), 'no', __( 'Only show feedback at the store level.', 'wc-vendors' ) ),
                    array(
                        'feedback_sort_order',
                        'select',
                        __( 'Feedback sort', 'wc-vendors' ),
                        'desc',
                        __( 'What order to display the feedback in.', 'wc-vendors' ),
                        array(
                            'desc' => __( 'Newest', 'wc-vendors' ),
                            'asc'  => __( 'Oldest', 'wc-vendors' ),
                        ),
                    ),
                    array(
                        'feedback_order_status',
                        'select',
                        __( 'Order status', 'wc-vendors' ),
                        'processing',
                        __( 'The order status required before feedback can be left.', 'wc-vendors' ),
                        array(
                            'processing' => __( 'Processing', 'wc-vendors' ),
                            'completed'  => __( 'Completed', 'wc-vendors' ),
                        ),
                    ),
                    array( 'delete_ratings', 'checkbox', __( 'Delete ratings', 'wc-vendors' ), 'no', __( 'Delete ratings when a product is permanently deleted.', 'wc-vendors' ) ),
                ),
            ),
        );
    }

    /**
     * Product reports fields, as in the Pro Product Reports tab.
     *
     * @return array
     */
    protected static function product_reports() {
        return array(
            'product_reports_general' => array(
                __( 'General', 'wc-vendors' ),
                array(
                    array( 'enabled', 'checkbox', __( 'Enable product reports', 'wc-vendors' ), 'no', __( 'Show a report option on product pages.', 'wc-vendors' ) ),
                    array( 'button_label', 'text', __( 'Button label', 'wc-vendors' ), __( 'Report this product', 'wc-vendors' ), __( 'Text on the report button or link.', 'wc-vendors' ) ),
                    array( 'popup_title', 'text', __( 'Popup title', 'wc-vendors' ), __( 'Report product', 'wc-vendors' ), __( 'Title of the report popup.', 'wc-vendors' ) ),
                    array( 'select_reason_label', 'text', __( 'Select reason label', 'wc-vendors' ), __( 'Select a reason', 'wc-vendors' ), __( 'Label of the reason dropdown.', 'wc-vendors' ) ),
                    array( 'description_input_label', 'text', __( 'Description input label', 'wc-vendors' ), __( 'Tell us about the issue', 'wc-vendors' ), __( 'Label of the description field.', 'wc-vendors' ) ),
                    array(
                        'display_style',
                        'select',
                        __( 'Display style', 'wc-vendors' ),
                        'link',
                        __( 'Choose how the report option is displayed on the product page.', 'wc-vendors' ),
                        array(
                            'button' => __( 'Button', 'wc-vendors' ),
                            'link'   => __( 'Link', 'wc-vendors' ),
                        ),
                    ),
                    array( 'visibility_loggedin', 'checkbox', __( 'Show for logged-in users', 'wc-vendors' ), 'yes' ),
                    array( 'visibility_loggedout', 'checkbox', __( 'Show for logged-out users', 'wc-vendors' ), 'no', __( 'Show the report option to logged-out users (will require login to submit).', 'wc-vendors' ) ),
                    array( 'email_notification', 'checkbox', __( 'Enable new report email notification', 'wc-vendors' ), 'yes', __( 'Send an email to the admin when a new report is submitted.', 'wc-vendors' ) ),
                ),
            ),
        );
    }
}
