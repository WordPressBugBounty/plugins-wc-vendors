<?php
/**
 * Locked catalog: settings pages and sections of extensions that are not active.
 *
 * @package WCVendors/Settings
 * @since   2.7.4
 */

namespace WCVendors\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Class Catalog.
 */
class Catalog {

    /**
     * Pricing page that every upsell links to.
     */
    const PRICING_URL = 'https://www.wcvendors.com/pricing/';

    /**
     * Known extensions. Base names and campaigns match WCV_Plugin_Installer::get_allowed_plugins().
     *
     * @return array
     */
    public static function entries() {
        return array(
            array(
                'owner'     => 'wc-vendors-pro',
                'name'      => __( 'WC Vendors Pro', 'wc-vendors' ),
                'base_name' => 'wc-vendors-pro/wcvendors-pro.php',
                'campaign'  => 'upgradetopro',
                // Pages with no bullets show locked field previews.
                'pages'     => array(
                    'product_form'    => array(),
                    'statements'      => array(),
                    'ratings'         => array(),
                    'product_reports' => array(),
                ),
            ),
            // Pro locks the store form section on the free Storefronts page.
            array(
                'owner'     => 'wc-vendors-pro',
                'name'      => __( 'WC Vendors Pro', 'wc-vendors' ),
                'base_name' => 'wc-vendors-pro/wcvendors-pro.php',
                'campaign'  => 'upgradetopro',
                'section'   => array(
                    'page'     => 'storefronts',
                    'id'       => 'store_form_upsell',
                    'before'   => 'store_form',
                    'label'    => __( 'Store form', 'wc-vendors' ),
                    'previews' => array(
                        __( 'Show or hide each store settings form field', 'wc-vendors' ),
                        __( 'Make store settings form fields required', 'wc-vendors' ),
                        __( 'Store details and payout fields', 'wc-vendors' ),
                    ),
                ),
            ),
            array(
                'owner'     => 'wc-vendors-tax',
                'name'      => __( 'WC Vendors Tax', 'wc-vendors' ),
                'base_name' => 'wc-vendors-tax/wc-vendors-tax.php',
                'campaign'  => 'upgradetaxaddon',
                'pages'     => array(
                    'taxes' => array(
                        /* translators: %s: vendor name */
                        sprintf( __( '%s tax system', 'wc-vendors' ), wcv_get_vendor_name() ),
                        __( 'Seller of record', 'wc-vendors' ),
                        __( 'Tax provider: TaxJar or Avalara', 'wc-vendors' ),
                        __( 'Upload orders for reporting and filing', 'wc-vendors' ),
                        __( 'Nexus addresses', 'wc-vendors' ),
                    ),
                ),
            ),
            array(
                'owner'     => 'wc-vendors-membership',
                'name'      => __( 'WC Vendors Membership', 'wc-vendors' ),
                'base_name' => 'wc-vendors-membership/wc-vendors-membership.php',
                'campaign'  => 'upgrademembershipaddon',
                'pages'     => array(
                    'memberships' => array(
                        __( 'Membership system', 'wc-vendors' ),
                        __( 'Product limit without a plan', 'wc-vendors' ),
                        __( 'Require a membership to sell', 'wc-vendors' ),
                        /* translators: %s: vendor name, singular, lowercase */
                        sprintf( __( 'Offer plans during %s signup', 'wc-vendors' ), wcv_get_vendor_name( true, false ) ),
                        __( 'Prune old renewal orders', 'wc-vendors' ),
                    ),
                ),
            ),
            array(
                'owner'     => 'wc-vendors-engage',
                'name'      => __( 'WC Vendors Engage', 'wc-vendors' ),
                'base_name' => 'wc-vendors-engage/wc-vendors-engage.php',
                'campaign'  => 'upgradeengageaddon',
                'pages'     => array(
                    'engage' => array(
                        __( 'Follow button on store pages', 'wc-vendors' ),
                        __( 'Following Stores page in My Account', 'wc-vendors' ),
                        __( 'Follower offers', 'wc-vendors' ),
                        __( 'Offer banner at cart and checkout', 'wc-vendors' ),
                        /* translators: %s: vendor name, plural */
                        sprintf( __( '%s can export follower lists', 'wc-vendors' ), wcv_get_vendor_name( false ) ),
                    ),
                ),
            ),
            array(
                'owner'     => 'wc-vendors-woocommerce-bookings',
                'name'      => __( 'WC Vendors Bookings Integration', 'wc-vendors' ),
                'base_name' => 'wc-vendors-woocommerce-bookings/wcv-woocommerce-bookings.php',
                'campaign'  => 'upgradebookingsaddon',
                'section'   => array(
                    'page'     => 'integrations',
                    'id'       => 'bookings',
                    'label'    => __( 'Bookings', 'wc-vendors' ),
                    'previews' => array(
                        /* translators: %s: vendor name, plural */
                        sprintf( __( '%s manage booking resources', 'wc-vendors' ), wcv_get_vendor_name( false ) ),
                        /* translators: %s: vendor name */
                        sprintf( __( '%s booking calendar', 'wc-vendors' ), wcv_get_vendor_name() ),
                        __( 'Manual bookings', 'wc-vendors' ),
                        __( 'Require a cancellation reason', 'wc-vendors' ),
                    ),
                ),
            ),
            array(
                'owner'     => 'wc-vendors-woocommerce-subscriptions',
                'name'      => __( 'WC Vendors Subscriptions Integration', 'wc-vendors' ),
                'base_name' => 'wc-vendors-woocommerce-subscriptions/wcv-wc-subscriptions.php',
                'campaign'  => 'upgradesubscriptionsaddon',
                'section'   => array(
                    'page'     => 'integrations',
                    'id'       => 'subscriptions',
                    'label'    => __( 'Subscriptions', 'wc-vendors' ),
                    'previews' => array(
                        /* translators: %s: vendor name */
                        sprintf( __( '%s shop subscriptions', 'wc-vendors' ), wcv_get_vendor_name() ),
                        /* translators: %s: vendor name, plural */
                        sprintf( __( '%s can cancel subscriptions', 'wc-vendors' ), wcv_get_vendor_name( false ) ),
                        __( 'Subscription totals display', 'wc-vendors' ),
                    ),
                ),
            ),
        );
    }

    /**
     * Lock the pages and sections of every extension that is not active.
     *
     * @param Registry $registry Settings registry.
     * @return Registry
     */
    public static function apply( $registry ) {
        if ( ! $registry instanceof Registry ) {
            return $registry;
        }

        $pages = $registry->get_pages();

        foreach ( self::entries() as $entry ) {
            if ( self::is_active( $entry['base_name'] ) ) {
                continue;
            }

            if ( isset( $entry['section'] ) ) {
                $section = $entry['section'];
                $registry->lock_section( $section['page'], $section['id'], $section['label'], self::upsell( $entry, $section['label'] ), $section['previews'], false, isset( $section['before'] ) ? $section['before'] : '' );
                continue;
            }

            foreach ( $entry['pages'] as $page_id => $previews ) {
                if ( ! isset( $pages[ $page_id ] ) ) {
                    continue;
                }

                $registry->lock_section( $page_id, 'locked', '', self::upsell( $entry, $pages[ $page_id ]['label'] ), $previews, true );
            }
        }

        return $registry;
    }

    /**
     * Check if a plugin is active on this site or network wide.
     *
     * @param string $base_name Plugin base name.
     * @return bool
     */
    public static function is_active( $base_name ) {
        if ( in_array( $base_name, (array) get_option( 'active_plugins', array() ), true ) ) {
            return true;
        }

        return is_multisite() && isset( get_site_option( 'active_sitewide_plugins', array() )[ $base_name ] );
    }

    /**
     * Build the upsell copy of one entry.
     *
     * @param array  $entry Catalog entry.
     * @param string $title Page or section label.
     * @return array
     */
    protected static function upsell( $entry, $title ) {
        return array(
            'owner'  => $entry['owner'],
            /* translators: 1: settings page or section name, 2: extension name. */
            'title'  => sprintf( __( '%1$s requires %2$s', 'wc-vendors' ), $title, $entry['name'] ),
            /* translators: %s: extension name. */
            'text'   => sprintf( __( 'These settings become editable when %s is installed and active.', 'wc-vendors' ), $entry['name'] ),
            'button' => __( 'View extension', 'wc-vendors' ),
            'url'    => add_query_arg(
                array(
                    'utm_source'   => 'plugin',
                    'utm_medium'   => 'settingsapp',
                    'utm_campaign' => $entry['campaign'],
                ),
                self::PRICING_URL
            ),
        );
    }
}
