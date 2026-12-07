<?php
/**
 * Product commission rate guard
 *
 * The product commission rate is stored in the pv_commission_rate product meta.
 * Only a user who can manage WooCommerce may add, change or delete it. This class
 * blocks each other write at the metadata level, so the REST API, the CSV importers,
 * the custom fields box and each other path get the same rule.
 *
 * @package WC_Vendors
 * @since   2.7.4
 * @version 2.7.4
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * WCV_Product_Commission_Rate_Guard class.
 *
 * @since   2.7.4
 * @version 2.7.4
 */
class WCV_Product_Commission_Rate_Guard {

    /**
     * Post types that hold a product commission rate.
     *
     * @since 2.7.4
     * @var string[]
     */
    const POST_TYPES = array( 'product', 'product_variation' );

    /**
     * The stored rate of the product that WooCommerce is duplicating. Null when no duplicate is in progress.
     *
     * @since 2.7.4
     * @var string|null
     */
    private $duplicate_rate = null;

    /**
     * The IDs of the posts that WordPress is deleting, as array keys.
     *
     * @since 2.7.4
     * @var array<int, bool>
     */
    private $deleting_posts = array();

    /**
     * Constructor
     *
     * @since 2.7.4
     */
    public function __construct() {

        add_action( 'init', array( $this, 'register_meta' ) );

        add_filter( 'add_post_metadata', array( $this, 'block_add' ), 10, 4 );
        add_filter( 'update_post_metadata', array( $this, 'block_write' ), 10, 3 );
        add_filter( 'delete_post_metadata', array( $this, 'block_write' ), 10, 3 );

        // WooCommerce saves product meta with the by_mid functions. They do not run the filters above.
        add_filter( 'update_post_metadata_by_mid', array( $this, 'block_update_by_mid' ), 10, 4 );
        add_filter( 'delete_post_metadata_by_mid', array( $this, 'block_delete_by_mid' ), 10, 2 );

        // A duplicate keeps the rate of its source product, also when a vendor duplicates it.
        add_action( 'woocommerce_product_duplicate_before_save', array( $this, 'remember_duplicate_rate' ), 10, 2 );
        add_action( 'woocommerce_after_product_object_save', array( $this, 'forget_duplicate_rate' ) );

        // A deleted product takes its rate with it, also when a vendor deletes the product.
        add_action( 'before_delete_post', array( $this, 'start_post_delete' ) );
        add_action( 'deleted_post', array( $this, 'end_post_delete' ) );
    }

    /**
     * Remember a post while WordPress deletes it.
     *
     * WordPress deletes each meta row of a deleted post by meta ID. Without this, the
     * guard keeps the rate row of a product that a vendor deletes, and the row stays
     * in the database with no post.
     *
     * @since 2.7.4
     *
     * @param int $post_id The ID of the post that is deleted.
     *
     * @return void
     */
    public function start_post_delete( $post_id ) {
        $this->deleting_posts[ (int) $post_id ] = true;
    }

    /**
     * Forget a post after WordPress deleted it.
     *
     * @since 2.7.4
     *
     * @param int $post_id The ID of the deleted post.
     *
     * @return void
     */
    public function end_post_delete( $post_id ) {
        unset( $this->deleting_posts[ (int) $post_id ] );
    }

    /**
     * Remember the stored rate of a product that is being duplicated.
     *
     * Without this, the copy that a vendor makes of their own product loses the rate
     * that a manager set on it. The rate is kept only when the user can edit the rate
     * or owns the source product.
     *
     * @since 2.7.4
     *
     * @param WC_Product $duplicate The new product, not saved yet.
     * @param WC_Product $product   The source product.
     *
     * @return void
     */
    public function remember_duplicate_rate( $duplicate, $product ) {

        $this->duplicate_rate = null;

        $user_id = get_current_user_id();

        if ( ! self::can_edit() && ( 0 === $user_id || (int) get_post_field( 'post_author', $product->get_id() ) !== $user_id ) ) {
            return;
        }

        $rate = $this->sanitize_meta_value( get_post_meta( $product->get_id(), WCV_Commission::PRODUCT_RATE_META_KEY, true ) );

        $this->duplicate_rate = '' === $rate ? null : $rate;
    }

    /**
     * Forget the remembered rate after any product save.
     *
     * The first add of the rate after a duplicate starts also clears it, see block_add().
     * This clears it when the copy adds no rate row.
     *
     * @since 2.7.4
     *
     * @return void
     */
    public function forget_duplicate_rate() {
        $this->duplicate_rate = null;
    }

    /**
     * Block an add of the commission rate meta.
     *
     * One add is allowed for a user who may not edit the rate: the copy of the stored
     * rate of the source product while WooCommerce duplicates that product.
     *
     * @since 2.7.4
     * @since 2.7.4.1 Match the key as MySQL compares keys.
     *
     * @param null|bool $check      Null to continue, any other value to stop the write.
     * @param int       $object_id  The post ID.
     * @param string    $meta_key   The meta key.
     * @param mixed     $meta_value The meta value.
     *
     * @return null|bool False when the write is blocked.
     */
    public function block_add( $check, $object_id, $meta_key, $meta_value = '' ) {

        if ( ! self::is_rate_key( $meta_key ) ) {
            return $check;
        }

        // The first add of the key after a duplicate starts is the add of the copy. Use the remembered rate once.
        $duplicate_rate       = $this->duplicate_rate;
        $this->duplicate_rate = null;

        if (
            null !== $duplicate_rate
            && 'product' === get_post_type( $object_id )
            && $this->sanitize_meta_value( $meta_value ) === $duplicate_rate
        ) {
            return $check;
        }

        return $this->is_blocked( (int) $object_id ) ? false : $check;
    }

    /**
     * Register the commission rate meta for products and variations.
     *
     * The auth callback makes the core meta capability checks fail for a user who
     * may not edit the rate. The sanitize callback removes an invalid rate on each write.
     *
     * @since 2.7.4
     *
     * @return void
     */
    public function register_meta() {

        foreach ( self::POST_TYPES as $post_type ) {
            register_post_meta(
                $post_type,
                WCV_Commission::PRODUCT_RATE_META_KEY,
                array(
                    'type'              => 'string',
                    'single'            => true,
                    'show_in_rest'      => false,
                    'sanitize_callback' => array( $this, 'sanitize_meta_value' ),
                    'auth_callback'     => array( $this, 'auth_callback' ),
                )
            );
        }
    }

    /**
     * Sanitize the commission rate meta value before it is stored.
     *
     * The value is returned as a string. WooCommerce saves a float product meta again
     * as a string, so a float from this callback would start an endless loop.
     *
     * @since 2.7.4
     *
     * @param mixed $meta_value The meta value.
     *
     * @return string The rate, or an empty string when the rate is not valid.
     */
    public function sanitize_meta_value( $meta_value ) {

        $rate = WCV_Commission::sanitize_product_commission_rate( WCV_Commission::decimal_comma_to_dot( $meta_value ) );

        return '' === $rate ? '' : wc_float_to_string( $rate );
    }

    /**
     * Auth callback for the commission rate meta.
     *
     * @since 2.7.4
     *
     * @param bool   $allowed  Whether the user can edit the meta. Not used.
     * @param string $meta_key The meta key.
     * @param int    $post_id  The product ID.
     * @param int    $user_id  The user ID.
     *
     * @return bool
     */
    public function auth_callback( $allowed, $meta_key, $post_id, $user_id ) {
        return self::can_edit( (int) $user_id );
    }

    /**
     * Check if a user may edit the product commission rate.
     *
     * This class adds no filter of its own to change this result. A filter that
     * returns true would let a vendor set their own commission rate.
     *
     * @since 2.7.4
     *
     * @param int|null $user_id The user ID. Null for the current user. WP-CLI and cron
     *                          requests are allowed only when this is null.
     *
     * @return bool
     */
    private static function can_edit( $user_id = null ) {

        if ( null !== $user_id ) {
            return user_can( $user_id, 'manage_woocommerce' );
        }

        return current_user_can( 'manage_woocommerce' )
            || ( defined( 'WP_CLI' ) && WP_CLI )
            || wp_doing_cron();
    }

    /**
     * Block an add, update or delete of the commission rate meta.
     *
     * @since 2.7.4
     * @since 2.7.4.1 Match the key as MySQL compares keys.
     *
     * @param null|bool $check     Null to continue, any other value to stop the write.
     * @param int       $object_id The post ID. 0 when the meta is deleted from all posts.
     * @param string    $meta_key  The meta key.
     *
     * @return null|bool False when the write is blocked.
     */
    public function block_write( $check, $object_id, $meta_key ) {

        if ( ! self::is_rate_key( $meta_key ) ) {
            return $check;
        }

        return $this->is_blocked( (int) $object_id ) ? false : $check;
    }

    /**
     * Block an update of the commission rate meta by meta ID.
     *
     * The update is checked against the key of the stored row and the new key.
     * The new key matters because an update by meta ID can rename a row.
     *
     * @since 2.7.4
     * @since 2.7.4.1 Match the key as MySQL compares keys.
     *
     * @param null|bool    $check      Null to continue, any other value to stop the write.
     * @param int          $meta_id    The meta ID.
     * @param mixed        $meta_value The new meta value.
     * @param string|false $meta_key   The new meta key, false to keep the key.
     *
     * @return null|bool False when the write is blocked.
     */
    public function block_update_by_mid( $check, $meta_id, $meta_value, $meta_key = false ) {

        // A user who may edit the rate may write each row. Skip the row lookup.
        if ( self::can_edit() ) {
            return $check;
        }

        $meta = get_metadata_by_mid( 'post', $meta_id );

        if ( ! $meta ) {
            return $check;
        }

        if ( ! self::is_rate_key( $meta_key ) && ! self::is_rate_key( $meta->meta_key ) ) {
            return $check;
        }

        return $this->is_blocked( (int) $meta->post_id ) ? false : $check;
    }

    /**
     * Block a delete of the commission rate meta by meta ID.
     *
     * @since 2.7.4
     * @since 2.7.4.1 Match the key as MySQL compares keys.
     *
     * @param null|bool $check   Null to continue, any other value to stop the delete.
     * @param int       $meta_id The meta ID.
     *
     * @return null|bool False when the delete is blocked.
     */
    public function block_delete_by_mid( $check, $meta_id ) {

        // A user who may edit the rate may delete each row. Skip the row lookup.
        if ( self::can_edit() ) {
            return $check;
        }

        $meta = get_metadata_by_mid( 'post', $meta_id );

        if ( ! $meta || ! self::is_rate_key( $meta->meta_key ) ) {
            return $check;
        }

        return $this->is_blocked( (int) $meta->post_id ) ? false : $check;
    }

    /**
     * Check if a meta key matches the commission rate key, as MySQL compares keys.
     *
     * A key such as PV_Commission_Rate is a different key in PHP, but MySQL finds the
     * pv_commission_rate row with it.
     *
     * @since 2.7.4.1
     *
     * @param mixed $meta_key The meta key.
     *
     * @return bool
     */
    private static function is_rate_key( $meta_key ) {
        return WCV_Vendors::meta_key_matches( $meta_key, array( WCV_Commission::PRODUCT_RATE_META_KEY ) );
    }

    /**
     * Check if a write of the commission rate meta on a post must be blocked.
     *
     * A blocked write is logged.
     *
     * @since 2.7.4
     *
     * @param int $post_id The post ID. 0 when the meta is deleted from all posts.
     *
     * @return bool
     */
    private function is_blocked( $post_id ) {

        // The rate row goes with a post that is deleted.
        if ( $post_id && isset( $this->deleting_posts[ $post_id ] ) ) {
            return false;
        }

        // The key on other post types is not a commission rate.
        if ( $post_id && ! in_array( get_post_type( $post_id ), self::POST_TYPES, true ) ) {
            return false;
        }

        if ( self::can_edit() ) {
            return false;
        }

        // Log the block, so a site owner can see why a rate did not save.
        wc_get_logger()->notice(
            sprintf(
                'Blocked a change of the product commission rate of post #%d by user #%d. Only a user who can manage WooCommerce can change it.',
                $post_id,
                get_current_user_id()
            ),
            array( 'source' => 'wcvendors' )
        );

        return true;
    }
}
