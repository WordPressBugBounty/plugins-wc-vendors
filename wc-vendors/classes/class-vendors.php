<?php

/**
 * Vendor functions
 *
 * @author  Matt Gates <http://mgates.me>, WC Vendors <http://wcvendors.com>
 * @package WCVendors
 *
 * @since    2.4.8
 * @version  2.6.5 Fix security issues.
 */

/**
 * WC Vendors Vendor class
 *
 * @version 2.4.8
 * @since   2.4.8 - HPOS Compatibility
 */
class WCV_Vendors {

    /**
     * Regex character class for a character outside printable ASCII.
     *
     * @since 2.7.4.1
     */
    const NON_ASCII_CHAR = '[^\x20-\x7E]';

    /**
     * The duplicate object and the stored download files of its source, keyed by the duplicate object ID.
     *
     * @since 2.7.4.1
     * @var array
     */
    private $duplicate_files = array();

    /**
     * Constructor
     *
     * @since 2.6.7 Added comments for better clarity on hook purposes.
     * @since 2.4.8 Added hook to create child orders via API.
     */
    public function __construct() {
        // Classic checkout (shortcode-based).
        add_action( 'woocommerce_checkout_order_processed', array( __CLASS__, 'create_child_orders' ), 10, 1 );

        // Admin-created orders (manual order creation).
        add_action( 'woocommerce_new_order', array( __CLASS__, 'admin_create_child_orders' ), 10, 1 );

        // Cart and Checkout Blocks (Store API).
        add_action( 'woocommerce_store_api_checkout_order_processed', array( __CLASS__, 'create_child_orders' ), 10, 1 );

        // REST API orders.
        add_action( 'woocommerce_rest_insert_shop_order_object', array( __CLASS__, 'create_child_orders_api' ), 10, 1 );

        add_filter( 'woocommerce_order_data_store_cpt_get_orders_query', array( $this, 'cpt_order_query_vars' ), 10, 2 );
        add_filter( 'init', array( $this, 'add_rewrite_rules' ), 0 );

        add_action( 'rest_api_init', array( $this, 'register_rest_fields' ) );
        add_filter( 'rest_request_before_callbacks', array( $this, 'block_vendor_protected_rest_meta' ), 10, 3 );
        add_filter( 'is_protected_meta', array( __CLASS__, 'protect_folded_meta_key_for_vendors' ), 10, 3 );

        // Product attribute meta must be an array. WooCommerce saves product meta with the by_mid function.
        add_filter( 'add_post_metadata', array( $this, 'block_non_array_attribute_meta' ), 10, 4 );
        add_filter( 'update_post_metadata', array( $this, 'block_non_array_attribute_meta' ), 10, 4 );
        add_filter( 'update_post_metadata_by_mid', array( $this, 'block_non_array_attribute_meta_by_mid' ), 10, 4 );
        add_action( 'woocommerce_order_status_changed', array( $this, 'update_sub_order_status' ), 10, 3 );

        if ( wcv_cot_enabled() ) {
            add_filter( 'woocommerce_order_query_args', array( $this, 'order_query_args' ), 10 ); // Only HPOS support meta_query.
            add_action( 'woocommerce_delete_order', array( $this, 'delete_child_orders' ), 10, 1 );
            add_action( 'woocommerce_trash_order', array( $this, 'trash_sub_orders' ), 10 );
            add_action( 'woocommerce_untrash_order', array( $this, 'untrash_sub_orders' ), 10, 2 );
        } else {
            add_action( 'deleted_post', array( $this, 'handle_delete_post' ), 10, 1 );
            add_action( 'trashed_post', array( $this, 'handle_trash_post' ), 10 );
            add_action( 'untrashed_post', array( $this, 'handle_untrash_post' ), 10, 2 );
        }

        $this->add_filters_to_prevent_email_sending();

        // Update vendor approved date.
        add_action( 'remove_user_role', array( $this, 'remove_vendor_date_meta' ), 10, 2 );
        add_action( 'add_user_role', array( $this, 'update_vendor_date_meta' ), 10, 2 );

        // Stop vendors from saving another vendor's downloadable file.
        add_action( 'woocommerce_before_product_object_save', array( $this, 'block_foreign_download_files' ) );
        add_filter( 'rest_request_before_callbacks', array( $this, 'block_foreign_product_duplicate' ), 10, 3 );
        add_action( 'woocommerce_product_duplicate_before_save', array( $this, 'remember_duplicate_source_files' ), 10, 2 );
    }

    /**
     * Check if a vendor may use a file URL as a product download.
     *
     * Allows files already on the product, attachments the vendor uploaded or that belong to
     * the vendor's products, and URLs on other hosts that do not name another user's uploads file.
     * Users with manage_woocommerce may use any file.
     *
     * @since 2.7.4.1
     *
     * @param string $file           The download file URL.
     * @param array  $existing_files File URLs already saved on the product.
     * @param int    $user_id        The vendor ID. Defaults to the current user.
     *
     * @return bool
     */
    public static function is_allowed_vendor_download_file( $file, $existing_files = array(), $user_id = 0 ) {
        $user_id = $user_id ? absint( $user_id ) : get_current_user_id();

        if ( user_can( $user_id, 'manage_woocommerce' ) ) {
            return true;
        }

        // Check the same value that WooCommerce stores and serves.
        $download = new WC_Product_Download();
        $download->set_file( trim( (string) $file ) );
        $file = $download->get_file();

        if ( '' === $file ) {
            return false;
        }

        if ( in_array( $file, (array) $existing_files, true ) ) {
            return true;
        }

        // A shortcode can point at any storage object, so stores must allow it on purpose.
        if ( '[' === substr( $file, 0, 1 ) && ']' === substr( $file, -1 ) ) {
            /**
             * Filter whether a vendor may use a shortcode as a download file.
             *
             * @since 2.7.4.1
             *
             * @param bool   $allowed Whether the shortcode is allowed. Default false.
             * @param string $file    The shortcode.
             * @param int    $user_id The vendor ID.
             */
            return (bool) apply_filters( 'wcv_vendor_download_shortcode_allowed', false, $file, $user_id );
        }

        // WooCommerce compares the scheme case-sensitively, so do the same.
        $parts  = wp_parse_url( $file );
        $scheme = isset( $parts['scheme'] ) ? $parts['scheme'] : '';
        $host   = isset( $parts['host'] ) ? strtolower( rtrim( $parts['host'], '.' ) ) : '';
        if ( ! in_array( $scheme, array( 'http', 'https' ), true ) || '' === $host ) {
            return false;
        }

        $upload_dir    = wp_get_upload_dir();
        $attachment_id = attachment_url_to_postid( $file );
        if ( $attachment_id ) {
            // The lookup can swap "http" inside the path, so trust only an exact URL match.
            $attached_url = $upload_dir['baseurl'] . '/' . get_post_meta( $attachment_id, '_wp_attached_file', true );
            if ( set_url_scheme( $attached_url, 'https' ) === set_url_scheme( $file, 'https' ) ) {
                return self::vendor_owns_attachment( $attachment_id, $user_id );
            }

            // A filter, such as an offload plugin, can map another URL to the attachment.
            if ( ! self::vendor_owns_attachment( $attachment_id, $user_id ) ) {
                return false;
            }
        }

        // WooCommerce serves a URL that contains a site URL as a local file, so reject it.
        $site_urls  = array( $upload_dir['baseurl'], home_url(), site_url(), network_home_url(), network_site_url() );
        $site_hosts = array();
        foreach ( $site_urls as $site_url ) {
            $site_hosts[] = preg_replace( '/^www\./', '', strtolower( (string) wp_parse_url( $site_url, PHP_URL_HOST ) ) );

            $site_url = untrailingslashit( preg_replace( '#^https?:#i', '', $site_url ) );
            if ( '' !== $site_url && false !== stripos( $file, $site_url ) ) {
                return false;
            }
        }

        // Reject dot segments and double slashes. Web servers collapse them, so they can hide a site path.
        $raw_path = rawurldecode( isset( $parts['path'] ) ? $parts['path'] : '' );
        $path     = strtolower( $raw_path );
        if ( false !== strpos( $path, '//' ) || preg_match( '#/\.\.?(/|$)#', $path ) ) {
            return false;
        }

        if ( false !== strpos( $path, '/woocommerce_uploads/' ) ) {
            return false;
        }

        $upload_path = strtolower( untrailingslashit( (string) wp_parse_url( $upload_dir['baseurl'], PHP_URL_PATH ) ) );
        $upload_pos  = '' !== $upload_path ? strpos( $path, $upload_path . '/' ) : false;
        if ( false === $upload_pos ) {
            return true;
        }

        // Reject the uploads path on this site, its www alias or an IP host.
        $is_site_host = in_array( preg_replace( '/^www\./', '', $host ), $site_hosts, true ) || false !== filter_var( trim( $host, '[]' ), FILTER_VALIDATE_IP );
        if ( $is_site_host ) {
            return false;
        }

        /**
         * Filter the hosts on which a vendor may link a file in the uploads path.
         *
         * The site host, IP hosts and woocommerce_uploads paths are still rejected.
         * Do not add a host that serves this site's uploads, such as a pull CDN.
         *
         * @since 2.7.4.1
         *
         * @param string[] $hosts   Host names. Default empty.
         * @param int      $user_id The vendor ID.
         */
        foreach ( (array) apply_filters( 'wcv_vendor_download_trusted_hosts', array(), $user_id ) as $trusted_host ) {
            if ( is_string( $trusted_host ) && strtolower( rtrim( trim( $trusted_host ), '.' ) ) === $host ) {
                return true;
            }
        }

        // Any host name can point at this server, so check the uploads file that the path names.
        // WordPress redirects a path with trailing punctuation to the path without it.
        $relative = substr( $raw_path, $upload_pos + strlen( $upload_path ) + 1 );
        $relative = preg_replace( '/(?:[\s!"\'(),.;{}]|\xC2\xA0|\xE2\x80\x9C|\xE2\x80\x9D)+$/', '', $relative );

        // An image file can also be a sub-size, or the original of a "-scaled", "-rotated" or edited file.
        $original = preg_replace( '/-\d+x\d+(\.(?:jpe?g|png|gif|webp|avif|heic))$/i', '$1', $relative );
        $ext      = preg_match( '/\.[^.\/]+$/', $original, $match ) ? $match[0] : '';
        $base     = substr( $original, 0, strlen( $original ) - strlen( $ext ) );
        // Each edit replaces the "-e<digits>" suffix, so an older edit and the unedited file have the same stem.
        $stem   = preg_replace( '/-e\d+$/', '', $base );
        $names  = array_unique(
            array(
                $relative,
                $original,
                $base . '-scaled' . $ext,
                $base . '-rotated' . $ext,
                $stem . $ext,
                $stem . '-scaled' . $ext,
                $stem . '-rotated' . $ext,
            )
        );
        $edited = '#^' . preg_quote( $stem, '#' ) . '(?:-scaled|-rotated)?-e\d+\.[^./]+$#i';

        global $wpdb;
        $sql  = "SELECT pm.post_id, pm.meta_value FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE p.post_type = 'attachment' AND pm.meta_key = '_wp_attached_file' AND ( pm.meta_value IN (" . implode( ',', array_fill( 0, count( $names ), '%s' ) ) . ')';
        $args = array_values( $names );
        if ( '' !== wp_basename( $stem ) ) {
            // Edited images are stored as "name-e<digits>.ext". The match is checked below.
            $sql   .= ' OR pm.meta_value LIKE %s';
            $args[] = $wpdb->esc_like( $stem ) . '-%';
        }
        $sql .= ' )';

        $candidates = $wpdb->get_results( $wpdb->prepare( $sql, $args ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared

        $names = array_map( 'strtolower', $names );
        foreach ( $candidates as $candidate ) {
            if ( ! in_array( strtolower( $candidate->meta_value ), $names, true ) && ! preg_match( $edited, $candidate->meta_value ) ) {
                continue;
            }

            if ( ! self::vendor_owns_attachment( absint( $candidate->post_id ), $user_id ) ) {
                return false;
            }
        }

        return true;
    }

    /**
     * Check if a vendor uploaded an attachment, or owns the product it is attached to.
     *
     * @since 2.7.4.1
     *
     * @param int $attachment_id The attachment ID.
     * @param int $user_id       The vendor ID.
     *
     * @return bool
     */
    private static function vendor_owns_attachment( $attachment_id, $user_id ) {
        $attachment = get_post( $attachment_id );
        if ( ! $attachment ) {
            return false;
        }

        if ( absint( $attachment->post_author ) === $user_id ) {
            return true;
        }

        $parent_id = absint( $attachment->post_parent );

        return $parent_id && 'product' === get_post_type( $parent_id ) && absint( self::get_vendor_from_product( $parent_id ) ) === $user_id;
    }

    /**
     * Remove download files a vendor may not use before a product saves.
     *
     * @since 2.7.4.1
     *
     * @param WC_Product $product The product being saved.
     */
    public function block_foreign_download_files( $product ) {
        $user_id = get_current_user_id();

        if ( ! $user_id || current_user_can( 'manage_woocommerce' ) || ! self::is_vendor( $user_id ) ) {
            return;
        }

        // Generic meta must not write the downloads and skip this check.
        $product->delete_meta_data( '_downloadable_files' );

        $is_new = ! $product->get_id();
        if ( ! $is_new && ! array_key_exists( 'downloads', $product->get_changes() ) ) {
            return;
        }

        // A new product has no stored files. A duplicate of the vendor's own product keeps the source files.
        if ( $is_new ) {
            $key            = spl_object_id( $product );
            $existing_files = array();
            if ( isset( $this->duplicate_files[ $key ] ) && $this->duplicate_files[ $key ][0] === $product ) {
                $existing_files = $this->duplicate_files[ $key ][1];
            }
            unset( $this->duplicate_files[ $key ] );
        } else {
            $existing_files = self::get_stored_download_files( $product );
        }

        $downloads = $product->get_downloads( 'edit' );
        $kept      = array();
        foreach ( $downloads as $download_id => $download ) {
            if ( self::is_allowed_vendor_download_file( $download->get_file(), $existing_files, $user_id ) ) {
                $kept[ $download_id ] = $download;
            }
        }

        if ( count( $kept ) === count( $downloads ) ) {
            return;
        }

        $product->set_props( array( 'downloads' => $kept ) );

        self::add_download_notice();
    }

    /**
     * Stop the REST product duplicate route for products the user cannot edit, or when the "id" param differs from the route ID.
     *
     * @since 2.7.4.1
     *
     * @param mixed           $response The response, or a WP_Error.
     * @param array           $handler  The route handler.
     * @param WP_REST_Request $request  The request.
     *
     * @return mixed
     */
    public function block_foreign_product_duplicate( $response, $handler, $request ) {
        if ( is_wp_error( $response ) || ! preg_match( '#/products/(\d+)/duplicate$#i', $request->get_route(), $matches ) ) {
            return $response;
        }

        // WooCommerce duplicates the "id" param, and a query or body value can override the route ID.
        $product_id = absint( $request->get_param( 'id' ) );
        if ( absint( $matches[1] ) === $product_id && ( current_user_can( 'manage_woocommerce' ) || current_user_can( 'edit_post', $product_id ) ) ) {
            return $response;
        }

        return new WP_Error( 'wcv_rest_cannot_duplicate', __( 'Sorry, you cannot duplicate this product.', 'wc-vendors' ), array( 'status' => rest_authorization_required_code() ) );
    }

    /**
     * Remember the stored download files of a vendor's own product before it is duplicated.
     *
     * @since 2.7.4.1
     *
     * @param WC_Product $duplicate The duplicate product, not saved yet.
     * @param WC_Product $source    The product being duplicated.
     */
    public function remember_duplicate_source_files( $duplicate, $source ) {
        $user_id = get_current_user_id();
        if ( ! $user_id || current_user_can( 'manage_woocommerce' ) || ! self::is_vendor( $user_id ) || absint( self::get_vendor_from_product( $source->get_id() ) ) !== $user_id ) {
            return;
        }

        // Keep the object too, so PHP cannot reuse its ID for another product.
        $this->duplicate_files[ spl_object_id( $duplicate ) ] = array( $duplicate, self::get_stored_download_files( $source ) );
    }

    /**
     * Get the download file URLs that are stored on a product, without unsaved changes.
     *
     * @since 2.7.4.1
     *
     * @param WC_Product $product The product.
     *
     * @return array
     */
    private static function get_stored_download_files( $product ) {
        $data  = $product->get_data();
        $files = array();
        foreach ( (array) $data['downloads'] as $download ) {
            $files[] = $download->get_file();
        }

        return $files;
    }

    /**
     * Show a download file error to the user, in wp-admin or on the frontend.
     *
     * @since 2.7.4.1
     *
     * @param string $message The error message. Defaults to the "own files only" message.
     */
    public static function add_download_notice( $message = '' ) {
        if ( '' === $message ) {
            $message = __( 'Some downloadable files were not saved. You can only use your own files.', 'wc-vendors' );
        }

        // The wp-admin variation save is AJAX and prints the meta box errors in its response.
        $admin_screen = ! wp_doing_ajax() || doing_action( 'wp_ajax_woocommerce_save_variations' );
        if ( is_admin() && $admin_screen && class_exists( 'WC_Admin_Meta_Boxes' ) ) {
            WC_Admin_Meta_Boxes::add_error( $message );
        } elseif ( function_exists( 'wc_add_notice' ) && WC()->session && ! wc_has_notice( $message, 'error' ) ) {
            wc_add_notice( $message, 'error' );
        }
    }

    /**
     * Add filters to WooCommerce email enabled
     *
     * @return void
     * @version 2.4.9.2
     * @since   2.4.9.2
     */
    public function add_filters_to_prevent_email_sending() {

        $page = isset( $_GET['page'] ) ? sanitize_text_field( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
        $tab  = isset( $_GET['tab'] ) ? sanitize_text_field( wp_unslash( $_GET['tab'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification

        if ( 'wc-settings' === $page && 'email' === $tab ) {
            return;
        }

        $filters = array(
            'woocommerce_email_enabled_new_order',
            'woocommerce_email_enabled_failed_order',
            'woocommerce_email_enabled_cancelled_order',
            'woocommerce_email_enabled_customer_completed_order',
            'woocommerce_email_enabled_customer_invoice',
            'woocommerce_email_enabled_customer_note',
            'woocommerce_email_enabled_customer_on_hold_order',
            'woocommerce_email_enabled_customer_processing_order',
            'woocommerce_email_enabled_customer_refunded_order',
            'woocommerce_email_enabled_vendor_notify_cancelled_order',
            'woocommerce_email_enabled_vendor_notify_order',
            'woocommerce_email_enabled_admin_notify_shipped',
        );

        /**
         * Allow other plugins to add their own filters to prevent emails from being sent.
         *
         * @param array $filters The filters to add to in order to disable emails.
         */
        $filters = apply_filters( 'wcvendors_email_enabled_filters', $filters );

        foreach ( $filters as $filter_name ) {
            add_filter( $filter_name, array( $this, 'disable_emails_for_sub_orders' ), 10, 2 );
        }
    }

    /**
     * Disable email for sub orders
     *
     * @param bool     $is_enabled Whether the email is enabled or not.
     * @param WC_Order $order The order object.
     *
     * @return bool $is_enabled Whether the email is enabled or not.
     * @version 2.4.9.2
     * @since   2.4.9.2 - Added
     * @version 2.5.1 - add object check
     */
    public function disable_emails_for_sub_orders( $is_enabled, $order ) {
        if ( ! is_a( $order, 'WC_Order' ) ) {
            return $is_enabled;
        }

        /**
         * Allows to filter the order types to disable emails for
         *
         * @param array $order_types The order types to disable emails for.
         * @return array $order_types The filtered order types to disable emails for.
         */
        $disable_for_order_types = apply_filters(
            'wcvendors_disable_email_for_order_types',
            array( 'shop_order_vendor' )
        );

        if ( in_array( $order->get_type(), $disable_for_order_types, true ) ) {
            return false;
        }

        return $is_enabled;
    }

    /**
     * Retrieve all products for a vendor
     *
     * @param int $vendor_id The vendor Id.
     *
     * @return array
     */
    public static function get_vendor_products( $vendor_id ) {

        $args = array(
            'limit'  => -1,
            'author' => $vendor_id,
            'status' => 'publish',
        );

        $args = apply_filters_deprecated(
            'pv_get_vendor_products_args',
            array( $args ),
            '2.4.9',
            'wcvendors_get_vendor_products_args'
        );
        $args = apply_filters( 'wcvendors_get_vendor_products_args', $args );

        return wc_get_products( $args );
    }

    /**
     * Get default commission rate for a vendor
     *
     * @param int $vendor_id The vendor Id.
     * @return number
     * @version 2.4.8
     * @since   2.0.0
     */
    public static function get_default_commission( $vendor_id ) {
        return get_user_meta( $vendor_id, 'pv_custom_commission_rate', true );
    }

    /**
     * Get vendors from an order including all user meta and vendor items filtered and grouped
     *
     * @param WC_Order $order The order object.
     *
     * @return array|WP_Error $vendors Array of vendor details or WP_Error if invalid order.
     * @version  2.6.5 Corrected text domain.
     * @since   2.4.8 - Added HPOS Compatibility.
     */
    public static function get_vendors_from_order( $order ) {

        $vendors = array();

        if ( ! is_a( $order, 'WC_Order' ) ) {
            return new WP_Error(
                'invalid_order',
                __( 'Cannot get vendors from an invalid order object.', 'wc-vendors' )
            );
        }

        // Only loop through order items if there isn't an error.
        $order_items = $order->get_items();

        if ( count( $order_items ) > 0 ) {

            foreach ( $order_items as $order_item ) {
                if ( ! is_a( $order_item, 'WC_Order_Item_Product' ) ) {
                    continue;
                }

                $product_id = ! empty( $order_item->get_variation_id() ) ? $order_item->get_variation_id() : $order_item->get_product_id();

                // Check if product exists.
                $product = wc_get_product( $product_id );

                if ( ! $product instanceof \WC_Product ) {
                    continue;
                }

                $vendor_id = self::get_vendor_from_product( $product_id );

                if ( ! self::is_vendor( $vendor_id ) ) {
                    continue;
                }

                if ( array_key_exists( $vendor_id, $vendors ) ) {
                    $vendors[ $vendor_id ]['line_items'][ $order_item->get_id() ] = $order_item;
                } else {
                    $vendor_details        = array(
                        'vendor'     => get_userdata( $vendor_id ),
                        'line_items' => array(
                            $order_item->get_id() => $order_item,
                        ),
                    );
                    $vendors[ $vendor_id ] = $vendor_details;
                }
            }
        }

        // legacy filter left in place.
        $vendors = apply_filters_deprecated(
            'pv_vendors_from_order',
            array( $vendors, $order ),
            WCV_VERSION,
            'wcvendors_get_vendors_from_order'
        );

        return apply_filters( 'wcvendors_get_vendors_from_order', $vendors, $order );
    }

    /**
     * Get vendor IDs from order
     *
     * @param WC_Order $order The order object.
     * @return int[]
     * @version 2.4.8
     * @since   2.4.8 - Added.
     */
    public static function get_vendor_ids_from_order( $order ) {
        return (array) $order->get_meta( 'wcv_vendor_ids' );
    }

    /**
     * Get sub order ids from order object
     *
     * @param WC_Order $order The order object.
     * @return WC_Order[]
     * @version 2.5.1 - Added check
     * @version 2.4.8
     * @since   2.4.8 - Added.
     */
    public static function get_order_sub_orders( $order ) {

        if ( ! is_a( $order, 'WC_Order' ) ) {
            return array();
        }

        $sub_order_ids = (array) $order->get_meta( 'wcv_sub_orders' );

        $sub_order_ids = array_filter( $sub_order_ids );

        return wcv_get_vendor_orders(
            array(
                'type'    => WC_Order_Vendor::ORDER_TYPE,
                'include' => $sub_order_ids,
            )
        );
    }


    /**
     * Get vendor dues from order.
     *
     * @param WC_Order $order The order object.
     * @param bool     $group Whether to group the dues by vendor.
     *
     * @return array
     * @version 2.7.0 - Fixed fatal error on deleted products, order discount and shipping/tax remainders
     *                   applied once instead of per line item in ungrouped mode, and vendor with user ID 1
     *                   no longer overwritten by the admin dues.
     */
    public static function get_vendor_dues_from_order( $order, $group = true ) {

        $receiver                         = array();
        $admin_dues                       = array();
        $shipping_given                   = 0;
        $tax_given                        = 0;
        $item_keys                        = array();
        WCV_Shipping::$pps_shipping_costs = array();

        $give_tax_setting      = 'yes' === get_option( 'wcvendors_vendor_give_taxes', 'no' );
        $give_shipping_setting = 'yes' === get_option( 'wcvendors_vendor_give_shipping', 'no' );
        $shipping_disabled     = 'no' === get_option( 'woocommerce_calc_shipping' );

        foreach ( $order->get_items() as $key => $order_item ) {

            $product_id = ! empty( $order_item['variation_id'] ) ? $order_item['variation_id'] : $order_item['product_id'];
            $author     = self::get_vendor_from_product( $product_id );

            if ( ! self::is_vendor( $author ) ) {
                continue;
            }

            $give_tax               = $give_tax_setting;
            $give_shipping          = $give_shipping_setting;
            $give_tax_override      = get_user_meta( $author, 'wcv_give_vendor_tax', true );
            $give_shipping_override = get_user_meta( $author, 'wcv_give_vendor_shipping', true );
            $commission             = WCV_Commission::calculate_commission( $order_item['line_subtotal'], $product_id, $order, $order_item['qty'], $order_item );
            $tax                    = ! empty( $order_item['line_tax'] ) ? (float) $order_item['line_tax'] : 0;
            $order_id               = $order->get_id();

            // Check if shipping is enabled.
            if ( $shipping_disabled ) {
                $shipping     = 0;
                $shipping_tax = 0;
            } else {
                $shipping_costs = WCV_Shipping::get_shipping_due( $order_id, $order_item, $author, $product_id );
                $shipping       = $shipping_costs['amount'];
                $shipping_tax   = $shipping_costs['tax'];
            }

            $_product = wc_get_product( $product_id );

            // Trust the recorded line item taxes when the product no longer exists.
            $is_taxable = $_product instanceof WC_Product ? $_product->is_taxable() : ( $tax > 0 || (float) $shipping_tax > 0 );

            // Add line item tax and shipping taxes together.
            $total_tax = $is_taxable ? (float) $tax + (float) $shipping_tax : 0;

            // Tax override on a per vendor basis.
            if ( $give_tax_override ) {
                $give_tax = true;
            }
            // Shipping override.
            if ( $give_shipping_override ) {
                $give_shipping = true;
            }

            $shipping_given += $give_shipping ? (float) $shipping : 0;
            $tax_given      += $give_tax ? (float) $total_tax : 0;

            $give  = 0;
            $give += ! empty( $receiver[ $author ]['total'] ) ? (float) $receiver[ $author ]['total'] : 0;
            $give += $give_shipping ? (float) $shipping : 0;
            $give += (float) $commission;
            $give += $give_tax ? (float) $total_tax : 0;

            if ( $group ) {

                $receiver[ $author ] = array(
                    'vendor_id'  => (int) $author,
                    'commission' => ! empty( $receiver[ $author ]['commission'] ) ? (float) $receiver[ $author ]['commission'] + (float) $commission : (float) $commission,
                    'shipping'   => $give_shipping ? ( ! empty( $receiver[ $author ]['shipping'] ) ? (float) $receiver[ $author ]['shipping'] + (float) $shipping : (float) $shipping ) : 0,
                    'tax'        => $give_tax ? ( ! empty( $receiver[ $author ]['tax'] ) ? (float) $receiver[ $author ]['tax'] + (float) $total_tax : (float) $total_tax ) : 0,
                    'qty'        => ! empty( $receiver[ $author ]['qty'] ) ? (int) $receiver[ $author ]['qty'] + (int) $order_item['qty'] : (int) $order_item['qty'],
                    'total'      => (float) $give,
                );

            } else {
                $item_keys[]                 = $key;
                $commission_base             = WCV_Commission::get_commission_base( $order_item['line_subtotal'], $product_id, $order, $order_item['qty'], $order_item );
                $receiver[ $author ][ $key ] = array(
                    'vendor_id'       => (int) $author,
                    'product_id'      => $product_id,
                    'commission'      => (float) $commission,
                    'commission_base' => (float) $commission_base,
                    'shipping'        => $give_shipping ? (float) $shipping : 0,
                    'tax'             => $give_tax ? (float) $total_tax : 0,
                    'qty'             => (int) $order_item['qty'],
                    'total'           => ( $give_shipping ? (float) $shipping : 0 ) + (float) $commission + ( $give_tax ? (float) $total_tax : 0 ),
                );

            }

            $admin_comm = (float) $order_item['line_subtotal'] - (float) $commission;

            if ( $group ) {
                $admin_dues = array(
                    'vendor_id'  => 1,
                    'qty'        => ! empty( $admin_dues['qty'] ) ? (int) $admin_dues['qty'] + (int) $order_item['qty'] : (int) $order_item['qty'],
                    'commission' => ! empty( $admin_dues['commission'] ) ? (float) $admin_dues['commission'] + (float) $admin_comm : (float) $admin_comm,
                    'total'      => ! empty( $admin_dues['total'] ) ? (float) $admin_dues['total'] + (float) $admin_comm : (float) $admin_comm,
                );
            } else {
                $admin_dues[ $key ] = array(
                    'vendor_id'  => 1,
                    'product_id' => $product_id,
                    'commission' => (float) $admin_comm,
                    'shipping'   => 0,
                    'tax'        => 0,
                    'qty'        => (int) $order_item['qty'],
                    'total'      => (float) $admin_comm,
                );
            }
        }

        // Add remainders on end to admin.
        $discount = (float) $order->get_total_discount();
        $shipping = round( ( (float) $order->get_shipping_total() - (float) $shipping_given ), 2 );
        $tax      = round( ( (float) $order->get_total_tax() - (float) $tax_given ), 2 );
        $total    = ( (float) $tax + (float) $shipping ) - (float) $discount;

        if ( ! empty( $admin_dues ) ) {
            if ( $group ) {
                $r_total                  = round( (float) $admin_dues['total'], 2 );
                $admin_dues['commission'] = round( (float) $admin_dues['commission'], 2 ) - round( (float) $discount, 2 );
                $admin_dues['shipping']   = (float) $shipping;
                $admin_dues['tax']        = (float) $tax;
                $admin_dues['total']      = (float) $r_total + round( (float) $total, 2 );

                // The store owner can also be a vendor (user ID 1) - merge instead of overwriting their dues.
                if ( isset( $receiver[1] ) ) {
                    $admin_dues['commission'] += (float) $receiver[1]['commission'];
                    $admin_dues['shipping']   += (float) $receiver[1]['shipping'];
                    $admin_dues['tax']        += (float) $receiver[1]['tax'];
                    $admin_dues['total']      += (float) $receiver[1]['total'];
                }

                $receiver[1] = $admin_dues;
            } elseif ( ! empty( $item_keys ) ) {
                // Apply the order level discount and shipping/tax remainders once, against the first line item.
                $first_key                              = reset( $item_keys );
                $r_total                                = round( (float) $admin_dues[ $first_key ]['total'], 2 );
                $admin_dues[ $first_key ]['commission'] = round( (float) $admin_dues[ $first_key ]['commission'], 2 ) - round( (float) $discount, 2 );
                $admin_dues[ $first_key ]['shipping']   = (float) $shipping;
                $admin_dues[ $first_key ]['tax']        = (float) $tax;
                $admin_dues[ $first_key ]['total']      = (float) $r_total + round( (float) $total, 2 );

                foreach ( $admin_dues as $key => $details ) {
                    // The store owner can also be a vendor (user ID 1) - merge instead of overwriting their dues.
                    if ( isset( $receiver[1][ $key ] ) ) {
                        $receiver[1][ $key ]['commission'] += $details['commission'];
                        $receiver[1][ $key ]['shipping']   += $details['shipping'];
                        $receiver[1][ $key ]['tax']        += $details['tax'];
                        $receiver[1][ $key ]['total']      += $details['total'];
                    } else {
                        $receiver[1][ $key ] = $details;
                    }
                }
            }
        }

        // Reset the array keys.
        $receiver = apply_filters_deprecated(
            'wcv_vendor_dues',
            array( $receiver, $order, $group ),
            '2.3.0',
            'wcvendors_vendor_dues'
        );

        return apply_filters( 'wcvendors_vendor_dues', $receiver, $order, $group );
    }


    /**
     * Return the PayPal address for a vendor.
     *
     * If no PayPal is set, it returns the vendor's email.
     *
     * @param int $vendor_id The vendor ID.
     *
     * @return string
     */
    public static function get_vendor_paypal( $vendor_id ) {

        $paypal = get_user_meta( $vendor_id, $meta_key = 'pv_paypal', true );
        $paypal = ! empty( $paypal ) ? $paypal : get_the_author_meta( 'user_email', $vendor_id );

        return $paypal;
    }

    /**
     * Check if a vendor has an amount due for an order already
     *
     * @param int $vendor_id The vendor ID.
     * @param int $order_id  The order ID.
     *
     * @return string|null
     * @version  2.6.5 Fix security issues.
     */
    public static function count_due_by_vendor( $vendor_id, $order_id ) {

        global $wpdb;
        $sql   = $wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}pv_commission WHERE vendor_id = %d AND order_id = %d AND status = %s",
            $vendor_id,
            $order_id,
            'due'
        );
        $count = $wpdb->get_var( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

        return (int) $count ? (int) $count : 0;
    }

    /**
     * All commission due for a specific vendor
     *
     * @param int $vendor_id The vendor ID.
     *
     * @return array
     * @version  2.6.5 Fix security issues.
     */
    public static function get_due_orders_by_vendor( $vendor_id ) {

        global $wpdb;

        $sql = $wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}pv_commission WHERE vendor_id = %d AND status = %s",
            $vendor_id,
            'due'
        );

        $results = $wpdb->get_results( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

        if ( ! is_array( $results ) ) {
            return array();
        }

        return $results;
    }

    /**
     * Get vendor from product.
     *
     * @param int $product_id The product ID.
     *
     * @return int
     */
    public static function get_vendor_from_product( $product_id ) {
        $author = -1;

        // Make sure we are returning an author for products or product variations only.
        if ( 'product' === get_post_type( $product_id ) || 'product_variation' === get_post_type( $product_id ) ) {
            $parent = get_post_ancestors( $product_id );
            if ( $parent ) {
                $product_id = $parent[0];
            }

            $post   = get_post( $product_id );
            $author = $post ? $post->post_author : 1;

            $author = apply_filters_deprecated(
                'pv_product_author',
                array( $author, $product_id ),
                '2.4.9',
                'wcvendors_product_author'
            );

            $author = apply_filters( 'wcvendors_product_author', $author, $product_id );
        }

        return $author;
    }

    /**
     * Reject vendor REST writes to WooCommerce products that set protected meta keys (see is_vendor_protected_meta_key()).
     *
     * @since 2.7.4.1
     *
     * @param WP_REST_Response|WP_HTTP_Response|WP_Error|mixed $response Result to send to the client.
     * @param array                                            $handler  Route handler.
     * @param WP_REST_Request                                  $request  Request.
     *
     * @return WP_REST_Response|WP_HTTP_Response|WP_Error|mixed
     */
    public function block_vendor_protected_rest_meta( $response, $handler, $request ) {
        if ( is_wp_error( $response ) || in_array( $request->get_method(), array( 'GET', 'HEAD' ), true ) ) {
            return $response;
        }

        // WordPress matches REST routes without case, so this check must too.
        $is_product_route = (bool) preg_match( '#^/(wc/v[0-9]+|wc-analytics)/products#i', $request->get_route() );

        // Other namespaces can reuse the WooCommerce product controllers.
        $controller = isset( $handler['callback'] ) && is_array( $handler['callback'] ) && isset( $handler['callback'][0] ) ? $handler['callback'][0] : null;
        if ( $controller instanceof WC_REST_Products_V2_Controller || $controller instanceof WC_REST_Products_V1_Controller ) {
            $is_product_route = true;
        }

        if ( ! $is_product_route ) {
            return $response;
        }

        $user_id = get_current_user_id();
        if ( ! self::is_vendor( $user_id ) || user_can( $user_id, 'manage_woocommerce' ) ) {
            return $response;
        }

        // Single and batch (create/update) payloads. Check each source alone, because one source can hide another in get_params().
        // get_body_params() does not parse a form-encoded non-POST body on its own.
        $request->get_params();

        $items = array();
        foreach ( array( $request->get_json_params(), $request->get_body_params(), $request->get_query_params() ) as $source ) {
            $source  = (array) $source;
            $items[] = $source;
            foreach ( array( 'create', 'update' ) as $action ) {
                if ( isset( $source[ $action ] ) && is_array( $source[ $action ] ) ) {
                    $items = array_merge( $items, array_values( $source[ $action ] ) );
                }
            }
        }

        foreach ( $items as $item ) {
            if ( ! is_array( $item ) || empty( $item['meta_data'] ) || ! is_array( $item['meta_data'] ) ) {
                continue;
            }

            foreach ( $item['meta_data'] as $meta ) {
                if ( ! is_array( $meta ) ) {
                    continue;
                }

                $is_protected = isset( $meta['key'] ) && self::is_vendor_protected_meta_key( $meta['key'] );

                // A write by meta ID can rename or change an existing protected row.
                if ( ! $is_protected && ! empty( $meta['id'] ) ) {
                    $row          = get_metadata_by_mid( 'post', absint( $meta['id'] ) );
                    $is_protected = $row && self::is_vendor_protected_meta_key( $row->meta_key );
                }

                if ( $is_protected ) {
                    return new WP_Error(
                        'wcvendors_rest_protected_meta',
                        __( 'You are not allowed to set protected meta data.', 'wc-vendors' ),
                        array( 'status' => 403 )
                    );
                }
            }
        }

        return $response;
    }

    /**
     * Check if a product meta key is protected from vendor writes.
     *
     * MySQL can match a key that starts with a character outside printable ASCII (for example a full-width underscore) to a protected key, so those keys are protected too.
     *
     * @since 2.7.4.1
     *
     * @param mixed $meta_key Meta key.
     *
     * @return bool
     */
    public static function is_vendor_protected_meta_key( $meta_key ) {
        return is_string( $meta_key ) && ( is_protected_meta( $meta_key, 'post' ) || preg_match( '/^' . self::NON_ASCII_CHAR . '/', $meta_key ) );
    }

    /**
     * Protect post meta keys that start with a character outside printable ASCII for vendors.
     *
     * Core checks this filter for custom fields writes, for example the add-meta AJAX action.
     *
     * @since 2.7.4.1
     *
     * @param bool   $is_protected Whether the key is protected.
     * @param string $meta_key     Meta key.
     * @param string $meta_type    Meta type.
     *
     * @return bool
     */
    public static function protect_folded_meta_key_for_vendors( $is_protected, $meta_key, $meta_type ) {
        if ( $is_protected || 'post' !== $meta_type || ! is_string( $meta_key ) || ! preg_match( '/^' . self::NON_ASCII_CHAR . '/', $meta_key ) ) {
            return $is_protected;
        }

        return ! current_user_can( 'manage_woocommerce' ) && self::is_vendor( get_current_user_id() );
    }

    /**
     * Block a write of a non-array value to the product attribute meta keys.
     *
     * A string in these keys can hold serialized objects.
     *
     * @since 2.7.4.1
     *
     * @param null|bool $check      Null to allow the write.
     * @param int       $object_id  Post ID.
     * @param string    $meta_key   Meta key.
     * @param mixed     $meta_value Meta value.
     *
     * @return null|bool False to block the write, else $check.
     */
    public function block_non_array_attribute_meta( $check, $object_id, $meta_key, $meta_value ) {
        if ( ! is_array( $meta_value ) && $this->is_attribute_meta_key( $meta_key ) ) {
            return false;
        }

        return $check;
    }

    /**
     * Check if a meta key matches a product attribute meta key, as MySQL compares keys.
     *
     * @since 2.7.4.1
     *
     * @param string $meta_key Meta key.
     *
     * @return bool
     */
    private function is_attribute_meta_key( $meta_key ) {
        return self::meta_key_matches( $meta_key, array( '_product_attributes', '_default_attributes' ) );
    }

    /**
     * Check if a post meta key matches one of the keys, as MySQL compares keys.
     *
     * @since 2.7.4.1
     *
     * @param mixed    $meta_key Meta key.
     * @param string[] $keys     Lowercase ASCII keys to compare with.
     *
     * @return bool
     */
    public static function meta_key_matches( $meta_key, $keys ) {
        $meta_key = is_scalar( $meta_key ) ? (string) $meta_key : '';

        // MySQL matches meta keys without case and without trailing spaces.
        if ( in_array( strtolower( rtrim( $meta_key, ' ' ) ), $keys, true ) ) {
            return true;
        }

        // The collation also folds accents, full-width forms and ignorable characters. Let MySQL compare those keys.
        if ( ! preg_match( '/' . self::NON_ASCII_CHAR . '/', $meta_key ) ) {
            return false;
        }

        global $wpdb;
        static $columns = array();
        static $results = array();

        $table     = $wpdb->postmeta;
        $cache_key = implode( ',', $keys ) . '|' . $meta_key;
        if ( isset( $results[ $table ][ $cache_key ] ) ) {
            return $results[ $table ][ $cache_key ];
        }

        // Compare with the meta_key column collation, which can differ from the connection collation.
        if ( ! isset( $columns[ $table ] ) ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $column            = $wpdb->get_row( $wpdb->prepare( 'SELECT CHARACTER_SET_NAME AS cs, COLLATION_NAME AS co FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s AND COLUMN_NAME = %s', $table, 'meta_key' ) );
            $columns[ $table ] = ( $column && preg_match( '/^\w+$/', $column->cs . $column->co ) ) ? $column : false;
        }

        $column       = $columns[ $table ];
        $placeholders = implode( ', ', array_fill( 0, count( $keys ), '%s' ) );
        if ( $column ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
            $match = $wpdb->get_var( $wpdb->prepare( "SELECT CONVERT(%s USING {$column->cs}) COLLATE {$column->co} IN ({$placeholders})", array_merge( array( $meta_key ), $keys ) ) );
        } else {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
            $match = $wpdb->get_var( $wpdb->prepare( "SELECT %s IN ({$placeholders})", array_merge( array( $meta_key ), $keys ) ) );
        }

        // A database error returns null. Treat it as a match so the write is blocked, and do not cache it.
        if ( null === $match ) {
            return true;
        }

        $results[ $table ][ $cache_key ] = (bool) $match;

        return $results[ $table ][ $cache_key ];
    }

    /**
     * Block a write by meta ID of a non-array value to the product attribute meta keys.
     *
     * @since 2.7.4.1
     *
     * @param null|bool    $check      Null to allow the write.
     * @param int          $meta_id    Meta ID.
     * @param mixed        $meta_value Meta value.
     * @param string|false $meta_key   Meta key, or false when the key does not change.
     *
     * @return null|bool False to block the write, else $check.
     */
    public function block_non_array_attribute_meta_by_mid( $check, $meta_id, $meta_value, $meta_key ) {
        if ( false === $meta_key ) {
            $meta     = get_metadata_by_mid( 'post', $meta_id );
            $meta_key = $meta ? $meta->meta_key : '';
        }

        return $this->block_non_array_attribute_meta( $check, 0, $meta_key, $meta_value );
    }

    /**
     * Checks whether the ID provided is vendor capable or not
     *
     * @param int $user_id The User ID.
     *
     * @return bool
     */
    public static function is_vendor( $user_id ) {
        $user         = get_userdata( $user_id );
        $vendor_roles = apply_filters( 'wcvendors_vendor_roles', array( 'vendor' ) );
        $is_vendor    = false;

        if ( is_object( $user ) && is_array( $user->roles ) ) {

            foreach ( $vendor_roles as $role ) {
                if ( in_array( $role, $user->roles, true ) ) {
                    $is_vendor = true;
                    break;
                }
            }
        }

        $is_vendor = apply_filters_deprecated(
            'pv_is_vendor',
            array( $is_vendor, $user_id ),
            '2.4.9',
            'wcvendors_is_vendor'
        );

        return apply_filters( 'wcvendors_is_vendor', $is_vendor, $user_id );
    }


    /**
     * Grabs the vendor ID from a shop slug, username or int
     * and returns the vendor_id if it's actually a vendor
     *
     * @param string|int $input The shop slug, user ID, or username.
     *
     * @return int|false
     * @version 2.7.1 Added fast-path for numeric vendor IDs to skip the get_users() lookup.
     * @version 2.7.4 Return false for an empty or shared slug.
     */
    public static function get_vendor_id( $input ) {
        if ( empty( $input ) ) {
            return false;
        }

        // Numeric vendor ID needs no slug lookup; skip the get_users() query.
        if ( is_numeric( $input ) && self::is_vendor( (int) $input ) ) {
            return (int) $input;
        }

        $slug = sanitize_title( $input );

        if ( empty( $slug ) ) {
            return false;
        }

        // Text that is not a valid slug, such as john.doe, can only be a username link.
        if ( $slug !== $input ) {
            $user = get_user_by( 'login', $input );
            if ( $user && $user->user_login === $input && self::is_vendor( $user->ID ) ) {
                return (int) $user->ID;
            }
        }

        $users = get_users(
            array(
                'meta_key'   => 'pv_shop_slug', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
                'meta_value' => $slug, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
                'fields'     => 'ID',
                'number'     => 2,
            )
        );

        // Two users with one slug: do not guess which store the URL is for.
        if ( count( $users ) > 1 ) {
            return false;
        }

        if ( 1 === count( $users ) ) {
            $vendor_id = (int) $users[0];
        } else {
            $user      = get_user_by( 'login', $input );
            $vendor_id = $user ? (int) $user->ID : 0;
        }

        if ( $vendor_id && self::is_vendor( $vendor_id ) ) {
            return $vendor_id;
        }

        return false;
    }


    /**
     * Retrieve the shop page for a specific vendor
     *
     * @param int $vendor_id The vendor ID.
     *
     * @return string
     */
    public static function get_vendor_shop_page( $vendor_id ) {

        $vendor_id = self::get_vendor_id( $vendor_id );
        if ( ! $vendor_id ) {
            return '';
        }

        $slug   = get_user_meta( $vendor_id, 'pv_shop_slug', true );
        $vendor = ! $slug ? get_userdata( $vendor_id )->user_login : $slug;

        if ( get_option( 'permalink_structure' ) ) {
            $permalink = trailingslashit( get_option( 'wcvendors_vendor_shop_permalink' ) );

            return trailingslashit( home_url( sprintf( '/%s%s', $permalink, $vendor ) ) );
        } else {
            return esc_url( add_query_arg( array( 'vendor_shop' => $vendor ), get_post_type_archive_link( 'product' ) ) );
        }
    }


    /**
     * Retrieve the shop name for a specific vendor
     *
     * @param int $vendor_id The vendor Id.
     *
     * @return string
     */
    public static function get_vendor_shop_name( $vendor_id ) {

        $vendor_id = self::get_vendor_id( $vendor_id );
        $name      = $vendor_id ? get_user_meta( $vendor_id, 'pv_shop_name', true ) : false;
        $vendor    = get_userdata( $vendor_id );
        $shop_name = ( ! $name && $vendor ) ? $vendor->user_login : $name;

        return $shop_name;
    }


    /**
     * Check if is pending vendor.
     *
     * @param int $user_id The user Id.
     *
     * @return bool
     */
    public static function is_pending( $user_id ) {

        $user = get_userdata( $user_id );

        if ( ! $user ) {
            return false;
        }

        $roles = $user->roles;

        return in_array( 'pending_vendor', $roles, true );
    }

    /**
     * Is this a vendor product.
     *
     * @param string $role The vendor's role.
     * @return boolean
     */
    public static function is_vendor_product( $role ) {
        return ( 'vendor' === $role ) ? true : false;
    }

    /**
     * Is this the vendors shop archive page or a single vendor product?
     *
     * @return boolean
     * @since   2.1.3
     * @version 2.1.3
     */
    public static function is_vendor_page() {

        global $post;

        $vendor_shop = urldecode( get_query_var( 'vendor_shop' ) );
        $vendor_id   = self::get_vendor_id( $vendor_shop );

        if ( ! $vendor_id && is_a( $post, 'WC_Product' ) ) {
            if ( self::is_vendor( $post->post_author ) ) {
                $vendor_id = $post->post_author;
            }
        }

        return $vendor_id ? true : false;
    }

    /**
     * Is this a vendor single product page
     *
     * @param int $vendor_id The vendor ID.
     * @return boolean
     */
    public static function is_vendor_product_page( $vendor_id ) {

        $vendor_product = self::is_vendor_product( wcv_get_user_role( $vendor_id ) );

        return $vendor_product ? true : false;
    }

    /**
     * Get vendor sold by display name
     *
     * @param int $vendor_id The user ID.
     *
     * @return string
     */
    public static function get_vendor_sold_by( $vendor_id ) {

        $vendor_display_name = get_option( 'wcvendors_display_shop_display_name' );
        $vendor              = get_userdata( $vendor_id );

        if ( ! $vendor ) {
            return '';
        }

        switch ( $vendor_display_name ) {
            case 'display_name':
                $display_name = $vendor->display_name;
                break;
            case 'user_login':
                $display_name = $vendor->user_login;
                break;
            case 'user_email':
                $display_name = $vendor->user_email;
                break;
            default:
                $display_name = self::get_vendor_shop_name( $vendor_id );
                break;
        }

        return $display_name;
    }

    /**
     * Split order into vendor orders (when applicable) after checkout
     *
     * @since 1.0.0
     *
     * @param int|WC_Order $order_object_or_id The order ID, or WC_Order object.
     *
     * @return WC_Order_Vendor[] $vendor_orders Array of vendor orders.
     */
    public static function create_child_orders( $order_object_or_id ) {

        $order = null;

        if ( is_numeric( $order_object_or_id ) ) {
            $order = wc_get_order( $order_object_or_id );
        } elseif ( is_a( $order_object_or_id, 'WC_Order' ) ) {
            $order = $order_object_or_id;
        }

        if ( ! $order ) {
            return array();
        }

        $sub_orders = self::get_sub_orders( $order );

        if ( ! empty( $sub_orders ) ) {
            return $sub_orders;
        }

        $items = $order->get_items();

        if ( empty( $items ) ) {
            return array();
        }

        $vendor_items = array();

        foreach ( $items as $item_id => $item ) {
            if ( isset( $item['product_id'] ) && 0 !== $item['product_id'] ) {
                // check if product exists.
                $product = wc_get_product( $item['product_id'] );
                if ( ! $product instanceof \WC_Product ) {
                    continue;
                }
                // check if product is from vendor.
                $product_author = get_post_field( 'post_author', $item['product_id'] );
                if ( self::is_vendor( $product_author ) ) {
                    $vendor_items[ $product_author ][ $item_id ] = array(
                        'item_id'      => $item_id,
                        'qty'          => $item['qty'],
                        'total'        => $item['line_total'],
                        'subtotal'     => $item['line_subtotal'],
                        'tax'          => $item['line_tax'],
                        'subtotal_tax' => $item['line_subtotal_tax'],
                        'tax_data'     => maybe_unserialize( $item['line_tax_data'] ),
                        'commission'   => WCV_Commission::calculate_commission(
                            $item['line_subtotal'],
                            $item['product_id'],
                            $order,
                            $item['qty'],
                            $item
                        ),
                    );
                }
            }
        }

        $vendor_ids    = array();
        $child_orders  = array();
        $vendor_orders = array();
        $status        = $order->get_status();
        $order_status  = 'wc-' !== substr( $status, 0, 3 ) ? 'wc-' . $status : $status;

        foreach ( $vendor_items as $vendor_id => $items ) {
            if ( ! empty( $items ) ) {

                $vendor_order = self::create_vendor_order(
                    array(
                        'parent_id'   => $order->get_id(),
                        'vendor_id'   => $vendor_id,
                        'customer_id' => $order->get_customer_id(),
                        'line_items'  => $items,
                        'status'      => $order_status,
                        'date'        => $order->get_date_created(),
                    )
                );

                $vendor_ids[]    = $vendor_id;
                $child_orders[]  = $vendor_order->get_id();
                $vendor_orders[] = $vendor_order;
            }
        }

        if ( ! empty( $vendor_ids ) ) {
            $order->add_meta_data( 'wcv_vendor_ids', $vendor_ids, true );
        }

        if ( ! empty( $child_orders ) ) {
            $order->add_meta_data( 'wcv_sub_orders', $child_orders, true );
        }

        if ( ! empty( $vendor_ids ) || ! empty( $child_orders ) ) {
            $order->save();
        }

        if ( wcv_cot_enabled() ) {
            add_post_meta( $order->get_id(), 'wcv_vendor_ids', $vendor_ids, true );
            add_post_meta( $order->get_id(), 'wcv_sub_orders', $child_orders, true );
        }

        return $vendor_orders;
    }

    /**
     * Create child orders when order is created via the API
     *
     * @param WC_Order $order The order object.
     * @return void
     * @version 2.4.8
     * @since   2.4.8
     */
    public static function create_child_orders_api( $order ) {
        self::create_child_orders( $order );
    }

    /**
     * Update sub order status when parent order status changes.
     *
     * @param int    $order_id   The parent order ID.
     * @param string $old_status The old order status.
     * @param string $new_status The new order status.
     * @return void
     * @version 2.4.9.2
     * @since   2.4.9.2 - Refactor remove_action
     * @since   2.4.8   - Added.
     */
    public function update_sub_order_status( $order_id, $old_status, $new_status ) {
        $order = wc_get_order( $order_id );

        if ( ! $order || 'shop_order' !== $order->get_type() ) {
            return;
        }

        $sub_order_ids = array_filter( (array) $order->get_meta( 'wcv_sub_orders' ) );

        if ( empty( $sub_order_ids ) ) {
            return;
        }

        remove_action( 'woocommerce_order_status_changed', array( $this, 'update_sub_order_status' ), 10 );
        $payment_gategay = $order->get_payment_method();
        $method_title    = $order->get_payment_method_title();
        foreach ( $sub_order_ids as $sub_order_id ) {
            if ( ! $sub_order_id ) {
                continue;
            }
            $sub_order = wcv_get_order( $sub_order_id );

            if ( $sub_order->get_status() === $old_status || $sub_order->get_status() !== $new_status ) {
                $sub_order->set_payment_method( $payment_gategay );
                $sub_order->set_payment_method_title( $method_title );
                $sub_order->set_status( $new_status );
                $sub_order->save();
            }
        }

        add_action( 'woocommerce_order_status_changed', array( $this, 'update_sub_order_status' ), 10, 3 );
    }

    /**
     * Create a new vendor order programmatically
     *
     * Returns a new vendor_order object on success which can then be used to add additional data.
     *
     * @version 2.4.8
     * @since   2.4.8 - Added HPOS Compatibility.
     *
     * @param array $args The details of the order to be created.
     *
     * @return WC_Order_Vendor|WP_Error
     */
    public static function create_vendor_order( $args = array() ) {
        global $wpdb;

        $default_args = array(
            'vendor_id'       => null,
            'parent_id'       => 0,
            'vendor_order_id' => 0,
            'line_items'      => array(),
            'date'            => current_time( 'mysql', 0 ),
            'status'          => 'wc-completed',
            'customer_id'     => get_current_user_id(),
        );

        $args = wp_parse_args( $args, $default_args );

        $args = apply_filters_deprecated(
            'woocommerce_new_vendor_order_data',
            array( $args ),
            '2.4.8',
            'wcvendors_new_vendor_order_data'
        );

        $updating = $args['vendor_order_id'] > 0;

        $vendor_order = null;

        if ( $updating ) {
            $vendor_order = new WC_Order_Vendor( $args['vendor_order_id'], $args['vendor_id'] );
            $vendor_order->set_date_modified( $args['date'] );
        } else {
            $vendor_order = new WC_Order_Vendor();
            $vendor_order->set_date_created( $args['date'] );
        }

        $vendor_order->set_customer_id( $args['customer_id'] );
        $vendor_order->set_vendor_id( $args['vendor_id'] );
        $vendor_order->set_status( $args['status'] );
        $vendor_order->set_parent_id( $args['parent_id'] );

        $commission = 0;

        foreach ( $args['line_items'] as $item ) {
            $commission += $item['commission'];
        }

        $order_item_product_ids = self::get_order_item_product_ids( $args['line_items'] );
        if ( ! empty( $order_item_product_ids ) ) {
            $vendor_order->add_meta_data( 'wcv_product_ids', $order_item_product_ids, true );
        }

        $vendor_order->add_meta_data( 'wcv_vendor_id', $args['vendor_id'], true );
        $vendor_order->add_meta_data( 'wcv_commission', $commission, true );

        $vendor_order_id = $vendor_order->save();

        if ( is_wp_error( $vendor_order_id ) ) {
            return $vendor_order_id;
        }

        // Manually update the post author since the COT does not have post_author.
        if ( ! wcv_cot_enabled() ) {
            $wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
                $wpdb->posts,
                array(
                    'post_author' => $args['customer_id'],
                    'post_status' => $args['status'],
                ),
                array( 'ID' => $vendor_order_id )
            );
        }

        if ( wcv_cot_enabled() ) {
            add_post_meta( $vendor_order_id, 'wcv_vendor_id', $args['vendor_id'], true );
            add_post_meta( $vendor_order_id, 'wcv_commission', $commission, true );
        }

        if ( ! $updating ) {

            // Get vendor order object.
            if ( is_null( $vendor_order ) ) {
                $vendor_order = wcv_get_order( $vendor_order_id );
            }

            // Order currency is the same used for the parent order.
            $order = $vendor_order->get_parent_order();
            $vendor_order->set_currency( $order->get_currency() );
            $vendor_order->set_customer_id( $order->get_customer_id() );
            $vendor_order->set_billing_email( $order->get_billing_email() );
            $vendor_order->set_payment_method( $order->get_payment_method() );
            $vendor_order->set_payment_method_title( $order->get_payment_method_title() );
            $vendor_order->set_transaction_id( $order->get_transaction_id() );

            if ( count( $args['line_items'] ) > 0 ) {
                $order_items = $order->get_items( array( 'line_item', 'fee', 'shipping' ) );

                foreach ( $args['line_items'] as $vendor_order_item_id => $vendor_order_item ) {

                    if ( isset( $order_items[ $vendor_order_item_id ] ) ) {
                        if ( empty( $vendor_order_item['qty'] ) && empty( $vendor_order_item['total'] ) && empty( $vendor_order_item['tax'] ) ) {
                            continue;
                        }

                        // Prevents errors when the order has no taxes.
                        if ( ! isset( $vendor_order_item['tax'] ) ) {
                            $vendor_order_item['tax'] = array();
                        }

                        switch ( $order_items[ $vendor_order_item_id ]['type'] ) {
                            case 'line_item':
                                $line_item_args = array(
                                    'totals' => array(
                                        'subtotal'     => $vendor_order_item['subtotal'],
                                        'total'        => $vendor_order_item['total'],
                                        'subtotal_tax' => $vendor_order_item['subtotal_tax'],
                                        'tax'          => $vendor_order_item['tax'],
                                        'tax_data'     => $vendor_order_item['tax_data'],
                                    ),
                                );
                                $line_item      = new WC_Order_Item_Product( $vendor_order_item_id );
                                $new_item_id    = $vendor_order->add_product( $line_item->get_product(), isset( $vendor_order_item['qty'] ) ? $vendor_order_item['qty'] : 0, $line_item_args );
                                wc_add_order_item_meta( $new_item_id, '_vendor_order_item_id', $vendor_order_item_id );
                                wc_add_order_item_meta( $new_item_id, '_vendor_commission', $vendor_order_item['commission'] );
                                break;
                            case 'shipping':
                                $shipping = new WC_Shipping_Rate();
                                $shipping->set_label( $order_items[ $vendor_order_item_id ]['name'] );
                                $shipping->set_id( $order_items[ $vendor_order_item_id ]['method_id'] );
                                $shipping->set_cost( $vendor_order_item['total'] );
                                $shipping->set_taxes( $vendor_order_item['tax'] );

                                $new_item_id = $vendor_order->add_shipping( $shipping );
                                wc_add_order_item_meta( $new_item_id, '_vendor_order_item_id', $vendor_order_item_id );
                                break;
                            case 'fee':
                                $fee            = new stdClass();
                                $fee->name      = $order_items[ $vendor_order_item_id ]['name'];
                                $fee->tax_class = $order_items[ $vendor_order_item_id ]['tax_class'];
                                $fee->taxable   = '0' !== $fee->tax_class;
                                $fee->amount    = $vendor_order_item['total'];
                                $fee->tax       = array_sum( $vendor_order_item['tax'] );
                                $fee->tax_data  = $vendor_order_item['tax'];

                                $new_item_id = $vendor_order->add_fee( $fee );
                                wc_add_order_item_meta( $new_item_id, '_vendor_order_item_id', $vendor_order_item_id );
                                break;
                        }
                    }
                }
                $vendor_order->update_taxes();
            }

            $vendor_order->calculate_totals( false );

            $vendor_order->save();

            do_action( 'woocommerce_vendor_order_created', $vendor_order_id, $args );
        }

        // Clear transients.
        wc_delete_shop_order_transients( $args['parent_id'] );

        return is_null( $vendor_order ) ? new WC_Order_Vendor( $vendor_order_id ) : $vendor_order;
    }

    /**
     * Get product IDs for the order items.
     *
     * @param WC_Order_Item_Product[] $line_items The list of line items.
     * @return int[]
     * @version 2.4.8
     * @since   2.4.8 - Added.
     */
    public static function get_order_item_product_ids( $line_items ) {
        $vendor_product_ids = array();
        foreach ( $line_items as $item ) {
            $product = new WC_Order_Item_Product( $item['item_id'] );

            $product_id = $product->get_variation_id() > 0 ? $product->get_variation_id() : $product->get_product_id();

            $vendor_product_ids[] = $product_id;
        }

        return $vendor_product_ids;
    }

    /**
     * Get vendor orders
     *
     * @param array $args The order query args.
     * @return WC_Order_Vendor[]
     */
    public static function get_vendor_orders( $args ) {
        return wcv_get_vendor_orders( $args );
    }

    /**
     * Find the parent product id if the variation has been deleted
     *
     * @since   1.9.13
     * @version 2.4.8
     *
     * @param int $order_id   The order ID.
     * @param int $product_id The product ID.
     * @access public
     */
    public static function find_parent_id_from_order( $order_id, $product_id ) {
        $order = wc_get_order( $order_id );

        if ( ! $order ) {
            return $product_id;
        }

        $order_items = $order->get_items();

        foreach ( $order_items as $order_item ) {
            $product = new WC_Order_Item_Product( $order_item->get_id() );

            $item_product_id   = $product->get_product_id();
            $item_variation_id = $product->get_variation_id();

            if ( $item_variation_id === $product_id ) {
                return $item_product_id;
            }
        }

        return $product_id;
    }

    /**
     * Delete sub orders when an order is deleted from posts table.
     *
     * @param int $post_id The post ID of the order.
     * @return void
     * @version 2.4.8
     * @since   2.4.8 - Added.
     */
    public function handle_delete_post( $post_id ) {
        if ( get_post_type( $post_id ) !== 'shop_order' ) {
            return;
        }

        $this->delete_child_orders( $post_id );
    }

    /**
     * Trash sub orders when an order is trashed from the posts table.
     *
     * @param int $post_id The post ID of the order.
     * @return void
     * @version 2.4.8
     * @since   2.4.8 - Added.
     */
    public function handle_trash_post( $post_id ) {
        if ( 'shop_order' !== get_post_type( $post_id ) ) {
            return;
        }

        $this->trash_sub_orders( $post_id );
    }

    /**
     * Untrash sub orders when an order is untrashed from the posts table.
     *
     * @param int    $post_id The post ID of the order.
     * @param string $previous_status The status of the order before it was trashed.
     * @return void
     * @version 2.4.8
     * @since   2.4.8 -
     */
    public function handle_untrash_post( $post_id, $previous_status ) {
        if ( 'shop_order' !== get_post_type( $post_id ) ) {
            return;
        }

        $this->untrash_sub_orders( $post_id, $previous_status );
    }

    /**
     * Delete child orders if the parent order is deleted
     *
     * @param int $order_id The post ID.
     *
     * @since 2.1.13
     * @access public
     */
    public function delete_child_orders( $order_id ) {
        $child_orders = $this->get_sub_orders( $order_id );

        if ( empty( $child_orders ) ) {
            return;
        }

        foreach ( $child_orders as $child_order ) {
            $child_order->delete( true );
        }
    }

    /**
     * Trash sub orders when the parent order is trashed.
     *
     * @param int $order_id The id of the order that was trashed.
     * @return void
     * @version 2.4.8
     * @since   2.4.8 - Added.
     */
    public function trash_sub_orders( $order_id ) {
        $sub_orders = $this->get_sub_orders( $order_id );

        if ( empty( $sub_orders ) ) {
            return;
        }

        foreach ( $sub_orders as $sub_order ) {
            $sub_order->delete();
        }
    }

    /**
     * Untrash sub orders when the parent order is untrashed.
     *
     * @param int    $order_id The id of the order that was untrashed.
     * @param string $previous_status The order status before it was trashed.
     * @return void
     * @version 2.4.8
     * @since   2.4.8 - Added.
     */
    public function untrash_sub_orders( $order_id, $previous_status ) {
        $sub_orders = $this->get_sub_orders( $order_id );

        if ( empty( $sub_orders ) ) {
            return;
        }

        foreach ( $sub_orders as $sub_order ) {
            $sub_order->set_status( $previous_status );
            $sub_order->save();
        }
    }

    /**
     * Get sub orders for an order given it's id.
     *
     * @param int $order_id The ID of the order.
     * @return WC_Order[]
     * @version 2.4.8
     * @since   2.4.8 - Added.
     */
    public static function get_sub_orders( $order_id ) {
        if ( is_a( $order_id, 'WC_Order' ) ) {
            $order_id = $order_id->get_id();
        }
        $statuses   = array_keys( wc_get_order_statuses() );
        $statuses[] = 'trash';

        $child_order_query = array(
            'parent' => $order_id,
            'type'   => 'shop_order_vendor',
            'status' => $statuses,
            'limit'  => -1,
        );

        $child_orders = wc_get_orders( $child_order_query );

        return apply_filters(
            'wcvendors_get_child_orders',
            $child_orders,
            $order_id
        );
    }

    /**
     * Handle custom order query vars.
     *
     * @param array $query - Args for WP_Query.
     * @param array $query_vars - Query vars from WC_Order_Query.
     * @return array modified $query
     */
    public function cpt_order_query_vars( $query, $query_vars ) {
        return array_merge( $query, $this->order_query_args( $query_vars ) );
    }

    /**
     * Add order query args.
     *
     * @param array $query_args The query args.
     * @return array
     * @version 2.4.8
     * @since   2.4.8 - Added.
     */
    public function order_query_args( $query_args ) {
        if ( isset( $query_args['vendor_id'] ) || isset( $query_args['wcv_vendor_id'] ) ) {
            $vendor_ids = isset( $query_args['vendor_id'] ) ? $query_args['vendor_id'] : $query_args['wcv_vendor_id'];

            $query_args['meta_query']['relation'] = 'OR';

            $query_args['meta_query'][] = array(
                'key'     => '_vendor_id',
                'compare' => is_array( $vendor_ids ) ? 'IN' : '=',
                'value'   => $vendor_ids,
            );

            $query_args['meta_query'][] = array(
                'key'     => 'wcv_vendor_id',
                'compare' => is_array( $vendor_ids ) ? 'IN' : '=',
                'value'   => $vendor_ids,
            );
            unset( $query_args['vendor_id'] );
            unset( $query_args['wcv_vendor_id'] );
            unset( $query_args['wcv_vendor_ids'] );
        }

        if ( isset( $query_args['product_id'] ) || isset( $query_args['wcv_product_ids'] ) ) {
            $product_ids                = isset( $query_args['product_id'] ) ? $query_args['product_id'] : $query_args['wcv_product_ids'];
            $query_args['meta_query'][] = array(
                'key'     => 'wcv_product_ids',
                'compare' => 'LIKE',
                'value'   => is_array( $product_ids ) ? maybe_serialize( $product_ids ) : $product_ids,
            );
            unset( $query_args['product_id'] );
            unset( $query_args['wcv_product_ids'] );
        }

        if ( isset( $query_args['wcv_sub_orders'] ) || isset( $query_args['sub_order'] ) ) {
            $sub_orders = isset( $query_args['wcv_sub_orders'] ) ? $query_args['wcv_sub_orders'] : $query_args['sub_order'];

            $query_args['meta_query'][] = array(
                'key'     => 'wcv_sub_orders',
                'compare' => 'LIKE',
                'value'   => is_array( $sub_orders ) ? maybe_serialize( $sub_orders ) : $sub_orders,
            );
            unset( $query_args['wcv_sub_orders'] );
            unset( $query_args['sub_order'] );
        }

        return $query_args;
    }

    /**
     * Moved to vendors class
     *
     * @version 2.2.0
     * @since 2.0.9
     */
    public static function add_rewrite_rules() {

        $permalink = untrailingslashit( get_option( 'wcvendors_vendor_shop_permalink', 'vendors' ) );

        // Remove beginning slash.
        if ( '/' === substr( $permalink, 0, 1 ) ) {
            $permalink = substr( $permalink, 1, strlen( $permalink ) );
        }

        add_rewrite_tag( '%vendor_shop%', '([^&]+)' );

        add_rewrite_rule( $permalink . '/page/([0-9]+)', 'index.php?pagename=' . $permalink . '&paged=$matches[1]', 'top' );
        add_rewrite_rule( $permalink . '/([^/]*)/page/([0-9]+)', 'index.php?post_type=product&vendor_shop=$matches[1]&paged=$matches[2]', 'top' );
        add_rewrite_rule( $permalink . '/([^/]*)', 'index.php?post_type=product&vendor_shop=$matches[1]', 'top' );
    }

    /**
     * Register custom user meta to be returned via API
     *
     * @return void
     * @version 2.4.8
     * @since   2.4.8
     */
    public function register_rest_fields() {
        register_rest_field(
            'user',
            'wcvendors_meta',
            array(
                'get_callback'    => array( $this, 'get_vendor_shop_details' ),
                'update_callback' => null,
                'schema'          => null,
            )
        );

        register_rest_field(
            'user',
            'is_vendor',
            array(
                'get_callback'    => function ( $user ) {
                    return self::is_vendor( $user['id'] );
                },
                'update_callback' => null,
                'schema'          => null,
            )
        );
    }

    /**
     * Get vendor seller info via API request
     *
     * Adds wcvendor_meta to user object on API request
     *
     * @param array $user       The retrieved WordPress user.
     *
     * @since   2.4.8
     * @version 2.4.8
     *
     * @return array
     */
    public function get_vendor_shop_details( $user ) {
        if ( ! is_a( $user, 'WP_User' ) ) {
            return array();
        }

        $vendor_id   = $user['id'];
        $shop_slug   = $vendor_id ? get_user_meta( $vendor_id, 'pv_shop_slug', true ) : '';
        $description = $vendor_id ? get_user_meta( $vendor_id, 'pv_shop_description', true ) : '';
        $seller_info = $vendor_id ? get_user_meta( $vendor_id, 'pv_seller_info', true ) : '';

        return array(
            'shop_name'   => self::get_vendor_shop_name( $vendor_id ),
            'shop_slug'   => $shop_slug,
            'description' => $description,
            'seller_info' => $seller_info,
        );
    }

    /**
     * Create child orders when order is created via admin
     *
     * @param int $order_id The order ID.
     * @return array|null Returns array from create_child_orders() or null if conditions not met.
     * @since 2.5.1.1
     * @since 2.6.7 Added check for _created_via to prevent duplicate calls.
     */
    public static function admin_create_child_orders( $order_id ) {

        // Only run for manually created orders in admin.
        if ( ! is_admin() || ! current_user_can( 'manage_woocommerce' ) ) {
            return;
        }

        $wp_nonce = isset( $_POST['woocommerce_meta_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['woocommerce_meta_nonce'] ) ) : '';

        if ( ! wp_verify_nonce( $wp_nonce, 'woocommerce_save_data' ) ) {
            return;
        }

        // Get order object.
        $order = wc_get_order( $order_id );

        if ( ! $order ) {
            return;
        }

        $created_via = $order->get_created_via();

        if ( 'admin' !== $created_via ) {
            return;
        }

        return self::create_child_orders( $order );
    }


    /**
     * Remove vendor date meta
     *
     * @param int    $user_id The user id.
     * @param string $role The role.
     */
    public function remove_vendor_date_meta( $user_id, $role ) {

        switch ( $role ) {
            case 'vendor':
                delete_user_meta( $user_id, '_wcv_approve_date' );
                break;
            case 'pending_vendor':
                delete_user_meta( $user_id, '_wcv_apply_date' );
                break;
            default:
                break;
        }
    }

    /**
     * Update vendor date meta
     *
     * @param int    $user_id The user id.
     * @param string $role The role.
     */
    public function update_vendor_date_meta( $user_id, $role ) {
        if ( 'vendor' === $role ) {
            $is_meta_exits = get_user_meta( $user_id, '_wcv_approve_date', true );
            if ( ! $is_meta_exits ) {
                wcv_update_approve_date( $user_id );
            }
        }

        if ( 'pending_vendor' === $role ) {
            $is_meta_exits = get_user_meta( $user_id, '_wcv_apply_date', true );
            if ( ! $is_meta_exits ) {
                wcv_update_apply_date( $user_id );
            }
        }
    }
}
