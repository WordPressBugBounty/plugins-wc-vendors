<?php
/**
 * Divi Theme Support Class.
 *
 * @since 2.5.2
 * @version 2.7.4 - Support Divi Theme Builder product archive templates on vendor stores.
 *
 * @phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedNamespaceFound
 * @phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedClassFound
 */

namespace WC_Vendors\Classes\Font\Theme_Support;

use function WC_Vendors\Classes\Includes\wcv_is_dashboard_page;
/**
 * Add support for the Divi Theme.
 *
 * @see https://www.elegantthemes.com/gallery/divi/
 */
class WCVendors_Theme_Support_Divi {


    /**
     * Constructor
     */
    public function __construct() {
        add_filter( 'wcv_dashboard_wrapper_class', array( $this, 'disable_smooth_scroll' ) );
        add_action( 'template_redirect', array( $this, 'remove_sidebar' ) );
        add_filter( 'body_class', array( $this, 'set_full_width' ) );
        add_action( 'wp_enqueue_scripts', array( $this, 'style_updates' ) );
        add_filter( 'woocommerce_shortcode_products_query', array( $this, 'filter_store_products_query' ) );
        add_action( 'et_theme_builder_template_before_body', array( $this, 'store_header' ), 10, 2 );
    }

    /**
     * Limit the Divi Woo Products module to the store vendor when it uses the current page.
     *
     * @since 2.7.4
     * @version 2.7.4
     *
     * @param array $query_args The product query arguments.
     * @return array
     */
    public function filter_store_products_query( $query_args ) {
        if ( ! $this->is_divi_current_loop_query() ) {
            return $query_args;
        }

        $vendor_id = \WCV_Vendors::get_vendor_id( urldecode( get_query_var( 'vendor_shop' ) ) );
        if ( $vendor_id ) {
            $query_args['author'] = $vendor_id;
        }

        return $query_args;
    }

    /**
     * Check if a Divi 5 or Divi 4 shop module with "Use Current Page" is running the query.
     *
     * Divi attaches these filters only while such a module renders.
     *
     * @since 2.7.4
     * @version 2.7.4
     *
     * @return bool
     */
    private function is_divi_current_loop_query() {
        global $wp_filter;

        foreach ( $wp_filter['woocommerce_shortcode_products_query']->callbacks as $callbacks ) {
            foreach ( $callbacks as $callback ) {
                $function = $callback['function'];
                if ( array( 'ET\Builder\Packages\ModuleLibrary\WooCommerce\Products\WooCommerceProductsModule', 'filter_vendors_products_query' ) === $function ) {
                    return true;
                }
                if ( is_array( $function ) && $function[0] instanceof \ET_Builder_Module_Shop && 'filter_taxonomy_products_query' === $function[1] ) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Print the store header before a Divi Theme Builder body layout on a vendor store.
     *
     * The body layout replaces the WooCommerce template, so woocommerce_before_main_content never runs.
     *
     * @since 2.7.4
     * @version 2.7.4
     *
     * @param int  $layout_id      The body layout ID.
     * @param bool $layout_enabled Whether the body layout is enabled.
     */
    public function store_header( $layout_id, $layout_enabled ) {
        if ( ! $layout_enabled || ! is_post_type_archive( 'product' ) || ! \WCV_Vendors::get_vendor_id( urldecode( get_query_var( 'vendor_shop' ) ) ) ) {
            return;
        }

        $wrapper    = remove_action( 'woocommerce_before_main_content', 'et_divi_output_content_wrapper', 10 );
        $breadcrumb = remove_action( 'woocommerce_before_main_content', 'woocommerce_breadcrumb', 20 );

        do_action( 'woocommerce_before_main_content' );

        if ( $wrapper ) {
            add_action( 'woocommerce_before_main_content', 'et_divi_output_content_wrapper', 10 );
        }
        if ( $breadcrumb ) {
            add_action( 'woocommerce_before_main_content', 'woocommerce_breadcrumb', 20 );
        }
    }

    /**
     * Need to add a style to the dashboard wrapper to disable divi's smooth scroll.
     *
     * @param string $styles The current styles.
     */
    public function disable_smooth_scroll( $styles ) {
        $styles = 'et_smooth_scroll_disabled';
        return $styles;
    }

    /**
     * Remove sidebar from store and dashboard page
     *
     * @return void
     */
    public function remove_sidebar() {
        if ( wcv_is_dashboard_page( get_the_ID() ) ) {
            unregister_sidebar( 'sidebar-1' );
        }
    }

    /**
     * Make the dashboard full width
     *
     * @param array $classes The current classes.
     */
    public function set_full_width( $classes ) {

        if ( wcv_is_dashboard_page( get_the_ID() ) ) {

            if ( ! in_array( 'et_full_width_page', $classes, true ) ) {
                $classes[] = 'et_full_width_page';
                $classes[] = 'et_no_sidebar';
            }
        }

        return $classes;
    }


    /**
     * Add style updates to ensure theme works correctly.
     */
    public function style_updates() {

        $style  = '#left-area ul { padding: 0 !important;}';
        $style .= '.media-button-select { font-size: 15px !important; padding-top: 0 !important}';

        wp_add_inline_style( 'woocommerce-layout', $style );
    }
}
return new WCVendors_Theme_Support_Divi();
