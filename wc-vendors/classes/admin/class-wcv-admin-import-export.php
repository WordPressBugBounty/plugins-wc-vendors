<?php

/**
 * Add vendor id to the import and export of products for admins
 *
 * Allow vendor details to be exported and imported via the product screen as admins.
 *
 * @version 2.6.5 - Fix security issues.
 *
 * @phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedClassFound
 *
 * @package    WCVendors
 * @subpackage WCVendors/admin
 * @author     Jamie Madden <support@wcvendors.com>
 */
class WCV_Admin_Import_Export {

    /**
     * The version of this plugin.
     *
     * @since    2.1.15
     * @access   private
     * @var      string $version The current version of this plugin.
     */
    private $version;

    /**
     * Script suffix for debugging
     *
     * @since    2.1.15
     * @access   private
     * @var      string $suffix script suffix for including minified file versions
     */
    private $suffix;

    /**
     * Is the plugin in debug mode
     *
     * @since    2.1.15
     * @access   private
     * @var      bool $debug plugin is in debug mode
     */
    private $debug;

    /**
     * Initialize the class and set its properties.
     *
     * @since    2.1.15
     */
    public function __construct() {
        add_filter( 'woocommerce_csv_product_import_mapping_options', array( $this, 'add_column_to_importer' ) );
        add_filter( 'woocommerce_csv_product_import_mapping_default_columns', array( $this, 'add_column_to_mapping_screen' ) );
        add_filter( 'woocommerce_product_export_column_names', array( $this, 'add_export_column' ) );
        add_filter( 'woocommerce_product_export_product_default_columns', array( $this, 'add_export_column' ) );
        add_filter( 'woocommerce_product_export_product_column_vendor_id', array( $this, 'add_export_data' ), 10, 2 );
        add_filter( 'woocommerce_product_import_inserted_product_object', array( $this, 'process_import' ), 10, 2 );
        add_filter( 'woocommerce_product_import_process_item_data', array( $this, 'check_product_owner' ) );
        add_filter( 'woocommerce_product_import_process_item_data', array( $this, 'check_protected_meta' ) );
        add_action( 'woocommerce_product_import_before_process_item', array( $this, 'set_product_vendor' ), 10, 1 );
    }

    /**
     * Register the 'Custom Column' column in the importer.
     *
     * @since    2.1.15
     * @param array $options - The options for the importer.
     * @return array $options - The options for the importer.
     */
    public function add_column_to_importer( $options ) {

        $options['vendor_id'] = __( 'Vendor ID', 'wc-vendors' );

        $options = apply_filters_deprecated( 'wcv_csv_product_import_mapping_options', array( $options ), '2.3.0', 'wcvendors_csv_product_import_mapping_options' );
        return apply_filters( 'wcvendors_csv_product_import_mapping_options', $options );
    }

    /**
     * Add automatic mapping support for 'Custom Column'.
     * This will automatically select the correct mapping for columns named 'Custom Column' or 'custom column'.
     *
     * @since    2.1.15
     * @param array $columns - The columns to be exported.
     * @return array $columns - The columns to be exported.
     */
    public function add_column_to_mapping_screen( $columns ) {

        $columns['Vendor ID'] = 'vendor_id';

        return $columns;
    }

    /**
     * Process the data read from the CSV file.
     * This just saves the value in meta data, but you can do anything you want here with the data.
     *
     * @since    2.1.15
     * @param WC_Product $product - Product being imported or updated.
     * @param array      $data   - CSV data read for the product.
     * @return WC_Product $product
     */
    public function process_import( $product, $data ) {

        if ( ! $this->is_product_author( $data ) ) {
            return $product;
        }

        if ( is_a( $product, 'WC_Product' ) || is_a( $product, 'WC_Product_Variation' ) ) {

            $post = array(
                'ID'          => $product->get_id(),
                'post_author' => $this->get_import_vendor_id( $data ),
            );

            $update = wp_update_post( $post );

        }

        return $product;
    }

    /**
     * Check product owner
     *
     * Check who owns the product. The importer reports the row as failed
     * if the current user is not the owner of the product.
     *
     * @param array $data - The product raw data.
     * @return array $data - The product raw data.
     * @throws Exception When the current user does not own the product.
     * @version 2.7.4
     * @since   2.2.1
     */
    public function check_product_owner( $data ) {

        if ( ! $this->is_product_author( $data ) ) {
            throw new Exception( esc_html__( 'Product cannot be imported: The product belongs to another vendor.', 'wc-vendors' ), 403 );
        }

        return $data;
    }

    /**
     * Fail the import row when a vendor changes protected meta keys (see WCV_Vendors::is_vendor_protected_meta_key()).
     *
     * A scalar value that matches the stored value, as the exporter writes it, is removed from the row
     * and is not written. A blank cell for a key the product does not have is removed too.
     *
     * @since 2.7.4.1
     *
     * @param array $data The product raw data.
     * @return array The product raw data.
     * @throws Exception When a vendor changes a protected meta key.
     */
    public function check_protected_meta( $data ) {

        if ( empty( $data['meta_data'] ) || ! is_array( $data['meta_data'] ) || current_user_can( 'manage_woocommerce' ) || ! WCV_Vendors::is_vendor( get_current_user_id() ) ) {
            return $data;
        }

        $product_id = null;

        foreach ( $data['meta_data'] as $index => $meta ) {
            if ( ! isset( $meta['key'] ) || ! WCV_Vendors::is_vendor_protected_meta_key( $meta['key'] ) ) {
                continue;
            }

            if ( null === $product_id ) {
                $product_id = 0;
                if ( ! empty( $data['id'] ) ) {
                    $product_id = absint( $data['id'] );
                } elseif ( ! empty( $data['sku'] ) ) {
                    $product_id = absint( wc_get_product_id_by_sku( $data['sku'] ) );
                }
            }

            $exists = $product_id && metadata_exists( 'post', $product_id, $meta['key'] );
            $stored = $exists ? get_post_meta( $product_id, $meta['key'], true ) : '';
            $value  = isset( $meta['value'] ) ? $meta['value'] : '';

            if ( is_scalar( $stored ) && is_scalar( $value ) ) {
                $stored = (string) $stored;
                // The exporter prefixes these characters with ', and the importer runs meta through wp_kses_post().
                $exported = in_array( substr( $stored, 0, 1 ), array( '=', '+', '-', '@', "\t", "\r" ), true ) ? "'" . $stored : $stored;

                if ( in_array( (string) $value, array( $stored, wp_kses_post( $stored ), wp_kses_post( $exported ) ), true ) ) {
                    unset( $data['meta_data'][ $index ] );
                    continue;
                }
            }

            throw new Exception( esc_html__( 'Product cannot be imported: You are not allowed to set protected meta data.', 'wc-vendors' ), 403 );
        }

        $data['meta_data'] = array_values( $data['meta_data'] );

        return $data;
    }

    /**
     * Check if the current user may import this row.
     *
     * Managers may import any row. Other users may import new rows and rows for products they own.
     *
     * @param array $data - The product data.
     * @return boolean
     * @version 2.7.4
     * @since   2.2.1
     */
    public function is_product_author( $data ) {

        if ( current_user_can( 'manage_woocommerce' ) ) {
            return true;
        }

        $product_ids = array();

        if ( ! empty( $data['id'] ) ) {
            $product_ids[] = absint( $data['id'] );
        } elseif ( ! empty( $data['sku'] ) ) {
            $product_ids[] = absint( wc_get_product_id_by_sku( $data['sku'] ) );
        }

        if ( ! empty( $data['parent_id'] ) ) {
            $product_ids[] = absint( $data['parent_id'] );
        }

        // Rows for new products have no existing product to check.
        foreach ( array_filter( $product_ids ) as $product_id ) {
            if ( get_post( $product_id ) && (int) WCV_Vendors::get_vendor_from_product( $product_id ) !== get_current_user_id() ) {
                return false;
            }
        }

        return true;
    }

    /**
     * Get the vendor to assign to an imported product.
     *
     * @since 2.7.4
     * @param array $data - The product data.
     * @return int
     */
    private function get_import_vendor_id( $data ) {

        if ( ! empty( $data['vendor_id'] ) && current_user_can( 'manage_woocommerce' ) ) {
            return absint( $data['vendor_id'] );
        }

        return get_current_user_id();
    }

    /**
     * Add the custom column to the exporter and the exporter column menu.
     *
     * @since    2.1.15
     * @param array $columns - The columns to be exported.
     * @return array $columns - The columns to be exported.
     */
    public function add_export_column( $columns ) {

        $columns['vendor_id'] = 'Vendor ID';

        return $columns;
    }

    /**
     * Provide the data to be exported for one item in the column.
     *
     * @since    2.1.15
     * @param mixed      $value - Should be in a format that can be output into a text file (string, numeric, etc).
     * @param WC_Product $product - The product object.
     * @return mixed $value - Should be in a format that can be output into a text file (string, numeric, etc).
     */
    public function add_export_data( $value, $product ) {
        $vendor_id = WCV_Vendors::get_vendor_from_product( $product->get_id() );

        return $vendor_id;
    }

    /**
     * Set the product vendor
     *
     * @since 2.6.1
     *
     * @param array $data - The product data.
     * @return void
     */
    public function set_product_vendor( $data ) {
        $vendor_id = $this->get_import_vendor_id( $data );

        add_filter(
            'woocommerce_new_product_data',
            function ( $new_product_data ) use ( $vendor_id ) {
                $new_product_data['post_author'] = $vendor_id;
                return $new_product_data;
            },
            10,
            2
        );
    }
}
