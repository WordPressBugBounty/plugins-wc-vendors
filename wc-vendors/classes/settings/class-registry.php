<?php
/**
 * Settings registry: groups, pages, sections and fields.
 *
 * @package WCVendors/Settings
 * @since   2.7.4
 */

namespace WCVendors\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Class Registry.
 */
class Registry {

    /**
     * Built registry for the current request.
     *
     * @var Registry|null
     */
    protected static $instance = null;

    /**
     * Groups in display order, keyed by id.
     *
     * @var array
     */
    protected $groups = array();

    /**
     * Pages keyed by id.
     *
     * @var array
     */
    protected $pages = array();

    /**
     * Normalized field entries keyed by field id.
     *
     * @var array
     */
    protected $fields = array();

    /**
     * Default landing page per legacy tab id.
     *
     * @var array
     */
    protected $legacy_tab_default = array();

    /**
     * Action handlers keyed by action id. Never sent to the client.
     *
     * @var array
     */
    protected $actions = array();

    /**
     * Build the registry once per request and let extensions add to it.
     *
     * @return Registry
     */
    public static function build() {
        if ( null !== self::$instance ) {
            return self::$instance;
        }

        $registry = new self();
        $registry->seed();

        $filtered = apply_filters( 'wcvendors_settings_registry', $registry );

        if ( ! $filtered instanceof self ) {
            _doing_it_wrong( 'wcvendors_settings_registry', 'The filter must return the Registry instance.', '2.7.4' );
            $filtered = $registry;
        }

        self::$instance = $filtered;

        return self::$instance;
    }

    /**
     * Add the core groups and pages. Fields come from their own definitions.
     */
    protected function seed() {
        $tree = array(
            'marketplace'    => array(
                'label' => __( 'Marketplace', 'wc-vendors' ),
                'pages' => array(
                    'general' => __( 'General', 'wc-vendors' ),
                ),
            ),
            'vendors'        => array(
                'label' => wcv_get_vendor_name( false ),
                'pages' => array(
                    'onboarding'  => __( 'Onboarding', 'wc-vendors' ),
                    'permissions' => __( 'Permissions', 'wc-vendors' ),
                    'dashboard'   => __( 'Dashboard', 'wc-vendors' ),
                    'storefronts' => __( 'Storefronts', 'wc-vendors' ),
                ),
            ),
            'products'       => array(
                'label' => __( 'Products', 'wc-vendors' ),
                'pages' => array(
                    'catalog'      => __( 'Catalog', 'wc-vendors' ),
                    'product_form' => __( 'Product Form', 'wc-vendors' ),
                ),
            ),
            'orders'         => array(
                'label' => __( 'Orders', 'wc-vendors' ),
                'pages' => array(
                    'orders'   => __( 'Orders', 'wc-vendors' ),
                    'shipping' => __( 'Shipping', 'wc-vendors' ),
                ),
            ),
            'payments'       => array(
                'label' => __( 'Payments', 'wc-vendors' ),
                'pages' => array(
                    'commissions' => __( 'Commissions', 'wc-vendors' ),
                    'payouts'     => __( 'Payouts', 'wc-vendors' ),
                    'taxes'       => __( 'Taxes', 'wc-vendors' ),
                    'statements'  => __( 'Statements & Invoices', 'wc-vendors' ),
                ),
            ),
            'growth'         => array(
                'label' => __( 'Growth', 'wc-vendors' ),
                'pages' => array(
                    'memberships'     => __( 'Memberships', 'wc-vendors' ),
                    'engage'          => __( 'Engage', 'wc-vendors' ),
                    'ratings'         => __( 'Ratings & Reviews', 'wc-vendors' ),
                    'product_reports' => __( 'Product Reports', 'wc-vendors' ),
                ),
            ),
            'communications' => array(
                'label' => __( 'Communications', 'wc-vendors' ),
                'pages' => array(
                    'emails' => __( 'Emails & Notifications', 'wc-vendors' ),
                ),
            ),
            'system'         => array(
                'label' => __( 'System', 'wc-vendors' ),
                'pages' => array(
                    'integrations' => __( 'Integrations', 'wc-vendors' ),
                    'advanced'     => __( 'Advanced', 'wc-vendors' ),
                ),
            ),
        );

        $descriptions = self::page_descriptions();

        foreach ( $tree as $group_id => $group ) {
            $this->add_group( $group_id, $group['label'] );

            foreach ( $group['pages'] as $page_id => $label ) {
                $this->add_page( $page_id, $group_id, $label, array( 'description' => isset( $descriptions[ $page_id ] ) ? $descriptions[ $page_id ] : '' ) );
            }
        }

        // Landing page per old settings tab.
        $legacy_tabs = array(
            'general'         => 'general',
            'commission'      => 'commissions',
            'capabilities'    => 'permissions',
            'display'         => 'storefronts',
            'notifications'   => 'emails',
            'form'            => 'product_form',
            'forms'           => 'product_form',
            'advanced'        => 'advanced',
            'payments'        => 'payouts',
            // No core fields. The Pro registry fills these pages. Without Pro, they show the locked catalog.
            'statements'      => 'statements',
            'ratings'         => 'ratings',
            'product_reports' => 'product_reports',
        );

        foreach ( $legacy_tabs as $tab => $page_id ) {
            $this->set_legacy_tab_default( $tab, $page_id );
        }
    }

    /**
     * Get the one-line description of each core page. It shows below the page title.
     *
     * @return array Page id => description.
     */
    protected static function page_descriptions() {
        $vendor  = wcv_get_vendor_name( true, false );
        $vendors = wcv_get_vendor_name( false, false );

        return array(
            /* translators: %s: vendor name */
            'general'         => sprintf( __( 'Marketplace identity, pages and %s account basics.', 'wc-vendors' ), $vendor ),
            /* translators: %s: vendor name, plural */
            'onboarding'      => sprintf( __( 'How people apply, sign up and become %s.', 'wc-vendors' ), $vendors ),
            /* translators: %s: vendor name, plural */
            'permissions'     => sprintf( __( 'What %s can do and see.', 'wc-vendors' ), $vendors ),
            /* translators: %s: vendor name */
            'dashboard'       => sprintf( __( 'The %s dashboard: navigation, data display and pagination.', 'wc-vendors' ), $vendor ),
            /* translators: 1: vendor name, 2: vendor name, plural */
            'storefronts'     => sprintf( __( 'What shoppers see on %1$s store pages and the %2$s list.', 'wc-vendors' ), $vendor, $vendors ),
            /* translators: %s: vendor name, plural */
            'catalog'         => sprintf( __( 'What %s can sell and how products get approved.', 'wc-vendors' ), $vendors ),
            /* translators: %s: vendor name */
            'product_form'    => sprintf( __( 'Which fields the %s product form shows and requires.', 'wc-vendors' ), $vendor ),
            /* translators: %s: vendor name, plural */
            'orders'          => sprintf( __( 'What %s see on orders and how fulfillment flows.', 'wc-vendors' ), $vendors ),
            /* translators: %s: vendor name */
            'shipping'        => sprintf( __( 'The %s shipping system and its marketplace defaults.', 'wc-vendors' ), $vendor ),
            /* translators: %s: vendor name */
            'commissions'     => sprintf( __( 'How %s earnings are calculated.', 'wc-vendors' ), $vendor ),
            /* translators: %s: vendor name, plural */
            'payouts'         => sprintf( __( 'How %s get paid.', 'wc-vendors' ), $vendors ),
            /* translators: %s: vendor name */
            'taxes'           => sprintf( __( 'Tax calculation for each %s.', 'wc-vendors' ), $vendor ),
            /* translators: %s: vendor name */
            'statements'      => sprintf( __( '%s statements and PDF invoices.', 'wc-vendors' ), wcv_get_vendor_name() ),
            /* translators: %s: vendor name, plural */
            'memberships'     => sprintf( __( 'Sell membership plans to %s.', 'wc-vendors' ), $vendors ),
            /* translators: %s: vendor name */
            'engage'          => sprintf( __( 'Customers follow %s stores and get follower-only offers.', 'wc-vendors' ), $vendor ),
            /* translators: %s: vendor name */
            'ratings'         => sprintf( __( 'The %s feedback system that customers see.', 'wc-vendors' ), $vendor ),
            'product_reports' => __( 'Let shoppers report problem products.', 'wc-vendors' ),
            'emails'          => __( 'Every WC Vendors email in one place.', 'wc-vendors' ),
            'integrations'    => __( 'Connections to other platforms and plugins.', 'wc-vendors' ),
            'advanced'        => __( 'Performance, diagnostics and data management.', 'wc-vendors' ),
        );
    }

    /**
     * Add a group. Groups render in the order they are added.
     *
     * @param string $id    Group id.
     * @param string $label Group label.
     * @return Registry
     */
    public function add_group( $id, $label ) {
        $this->groups[ $id ] = array(
            'id'    => $id,
            'label' => $label,
            'pages' => array(),
        );

        return $this;
    }

    /**
     * Add a page to a group.
     *
     * @param string $id    Page id.
     * @param string $group Group id.
     * @param string $label Page label.
     * @param array  $args  Optional. `description` (string) shows below the page title.
     *                      `custom_markup` (bool) for a page that renders its own
     *                      markup at `url` (string) instead of fields. `old_screen` (array) with
     *                      the `url` of the old screen and the `fields` labels that only show there.
     * @return Registry
     */
    public function add_page( $id, $group, $label, $args = array() ) {
        if ( ! isset( $this->groups[ $group ] ) ) {
            _doing_it_wrong( __METHOD__, esc_html( sprintf( 'Unknown settings group "%s" for page "%s".', $group, $id ) ), '2.7.4' );
            return $this;
        }

        $this->pages[ $id ] = array(
            'id'            => $id,
            'group'         => $group,
            'label'         => $label,
            'description'   => isset( $args['description'] ) ? (string) $args['description'] : '',
            'custom_markup' => ! empty( $args['custom_markup'] ),
            'url'           => isset( $args['url'] ) ? esc_url_raw( (string) $args['url'], array( 'http', 'https' ) ) : '',
            'old_screen'    => array(
                'url'    => isset( $args['old_screen']['url'] ) ? esc_url_raw( (string) $args['old_screen']['url'], array( 'http', 'https' ) ) : '',
                'fields' => isset( $args['old_screen']['fields'] ) ? array_values( array_map( 'strval', (array) $args['old_screen']['fields'] ) ) : array(),
            ),
            'locked'        => false,
            'sections'      => array(),
        );

        if ( ! in_array( $id, $this->groups[ $group ]['pages'], true ) ) {
            $this->groups[ $group ]['pages'][] = $id;
        }

        return $this;
    }

    /**
     * Add a section to a page.
     *
     * @param string $page        Page id.
     * @param string $id          Section id.
     * @param string $label       Section label.
     * @param string $description Optional section description.
     * @return Registry
     */
    public function add_section( $page, $id, $label, $description = '' ) {
        if ( ! isset( $this->pages[ $page ] ) ) {
            _doing_it_wrong( __METHOD__, esc_html( sprintf( 'Unknown settings page "%s" for section "%s".', $page, $id ) ), '2.7.4' );
            return $this;
        }

        $this->pages[ $page ]['sections'][ $id ] = array(
            'id'          => $id,
            'label'       => $label,
            'description' => $description,
        );

        return $this;
    }

    /**
     * Add a locked section with an upsell and preview labels.
     *
     * @param string $page      Page id.
     * @param string $id        Section id.
     * @param string $label     Section label.
     * @param array  $upsell    Upsell copy: owner, title, text, button, url.
     * @param array  $previews  Preview labels.
     * @param bool   $lock_page Lock the whole page and show the section first.
     * @param string $before    Optional. Id of the section to show this section before.
     * @return Registry
     */
    public function lock_section( $page, $id, $label, $upsell, $previews, $lock_page = false, $before = '' ) {
        if ( ! isset( $this->pages[ $page ] ) ) {
            _doing_it_wrong( __METHOD__, esc_html( sprintf( 'Unknown settings page "%s" for section "%s".', $page, $id ) ), '2.7.4' );
            return $this;
        }

        // Allow only http(s) links for the upsell button.
        $upsell        = (array) $upsell;
        $upsell['url'] = isset( $upsell['url'] ) ? esc_url_raw( $upsell['url'], array( 'http', 'https' ) ) : '';

        $section = array(
            'id'          => $id,
            'label'       => $label,
            'description' => '',
            'locked'      => true,
            'upsell'      => $upsell,
            'previews'    => array_values( (array) $previews ),
        );

        if ( $lock_page ) {
            $this->pages[ $page ]['locked']   = true;
            $this->pages[ $page ]['sections'] = array( $id => $section ) + $this->pages[ $page ]['sections'];
        } elseif ( isset( $this->pages[ $page ]['sections'][ $before ] ) ) {
            $sections = array();

            foreach ( $this->pages[ $page ]['sections'] as $key => $current ) {
                if ( $key === $before ) {
                    $sections[ $id ] = $section;
                }
                $sections[ $key ] = $current;
            }

            $this->pages[ $page ]['sections'] = $sections;
        } else {
            $this->pages[ $page ]['sections'][ $id ] = $section;
        }

        return $this;
    }

    /**
     * Add a field. A bad entry is skipped with a notice, so one extension cannot break the screen.
     *
     * @param array $entry Field entry. See Field::normalize() for the keys.
     * @return Registry
     */
    public function add_field( $entry ) {
        $field = Field::normalize( $entry );

        if ( is_wp_error( $field ) ) {
            _doing_it_wrong( __METHOD__, esc_html( $field->get_error_message() ), '2.7.4' );
            return $this;
        }

        if ( ! isset( $this->pages[ $field['page'] ] ) ) {
            _doing_it_wrong( __METHOD__, esc_html( sprintf( 'Unknown settings page "%s" for field "%s".', $field['page'], $field['id'] ) ), '2.7.4' );
            return $this;
        }

        $field['group'] = $this->pages[ $field['page'] ]['group'];

        if ( ! isset( $this->pages[ $field['page'] ]['sections'][ $field['section'] ] ) ) {
            $this->add_section( $field['page'], $field['section'], '' );
        }

        $this->fields[ $field['id'] ] = $field;

        return $this;
    }

    /**
     * Set the default landing page of a legacy tab.
     *
     * @param string $tab  Legacy tab id.
     * @param string $page Page id.
     * @return Registry
     */
    public function set_legacy_tab_default( $tab, $page ) {
        $this->legacy_tab_default[ $tab ] = $page;

        return $this;
    }

    /**
     * Get the legacy tab default map.
     *
     * @return array
     */
    public function get_legacy_tab_default() {
        return $this->legacy_tab_default;
    }

    /**
     * Register the handler of a settings action.
     *
     * The handler gets the WP_REST_Request and returns array( 'message' => string, 'value' => mixed ) or a WP_Error.
     * The app shows `value` as the new field value. A null `value` keeps the current one.
     *
     * @param string   $id       Action id. Must match [a-z0-9_-]+.
     * @param callable $callback Handler.
     * @return Registry
     */
    public function register_action( $id, $callback ) {
        if ( ! is_string( $id ) || ! preg_match( '/^[a-z0-9_-]+$/', $id ) || ! is_callable( $callback ) ) {
            _doing_it_wrong( __METHOD__, esc_html( sprintf( 'Settings action "%s" needs an id that matches [a-z0-9_-]+ and a callable handler.', is_string( $id ) ? $id : '' ) ), '2.7.4' );
            return $this;
        }

        $this->actions[ $id ] = $callback;

        return $this;
    }

    /**
     * Get the handler of a settings action.
     *
     * @param string $id Action id.
     * @return callable|null
     */
    public function get_action( $id ) {
        return isset( $this->actions[ $id ] ) ? $this->actions[ $id ] : null;
    }

    /**
     * Get one field.
     *
     * @param string $id Field id.
     * @return array|null
     */
    public function get_field( $id ) {
        return isset( $this->fields[ $id ] ) ? $this->fields[ $id ] : null;
    }

    /**
     * Get the fields of one page, or of every page.
     *
     * @param string $page Optional page id.
     * @return array Fields keyed by id.
     */
    public function get_fields( $page = '' ) {
        if ( '' === $page ) {
            return $this->fields;
        }

        return array_filter(
            $this->fields,
            function ( $field ) use ( $page ) {
                return $field['page'] === $page;
            }
        );
    }

    /**
     * Get the pages keyed by id.
     *
     * @return array
     */
    public function get_pages() {
        return $this->pages;
    }

    /**
     * Get the client schema: nested groups, pages, sections and fields with no callables.
     *
     * @return array
     */
    public function get_schema() {
        $groups = array();

        foreach ( $this->groups as $group ) {
            $pages = array();

            foreach ( $group['pages'] as $page_id ) {
                $page     = $this->pages[ $page_id ];
                $sections = array();

                foreach ( $page['sections'] as $section ) {
                    $section['fields']          = array();
                    $sections[ $section['id'] ] = $section;
                }

                foreach ( $this->get_fields( $page_id ) as $field ) {
                    $sections[ $field['section'] ]['fields'][] = Field::to_schema( $field );
                }

                $pages[] = array(
                    'id'            => $page['id'],
                    'label'         => $page['label'],
                    'description'   => $page['description'],
                    'custom_markup' => $page['custom_markup'],
                    'url'           => $page['url'],
                    'old_screen'    => $page['old_screen'],
                    'locked'        => $page['locked'],
                    'sections'      => array_values( $sections ),
                );
            }

            $groups[] = array(
                'id'    => $group['id'],
                'label' => $group['label'],
                'pages' => $pages,
            );
        }

        return array(
            'groups'             => $groups,
            'legacy_tab_default' => (object) $this->legacy_tab_default,
        );
    }
}
