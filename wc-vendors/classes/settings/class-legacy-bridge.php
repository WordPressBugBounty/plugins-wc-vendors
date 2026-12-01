<?php
/**
 * Bridge settings tabs added through the old filters into the settings registry.
 *
 * @package WCVendors/Settings
 * @since   2.7.4
 */

namespace WCVendors\Settings;

use WCVendors\Settings\Fields\Field_Group;

defined( 'ABSPATH' ) || exit;

/**
 * Class Legacy_Bridge.
 */
class Legacy_Bridge {

    /**
     * Option that stores the old tabs and fields.
     */
    const OPTION = 'wcvendors_settings_legacy_snapshot';

    /**
     * Query arg that opens the old screen of one tab while the settings app is on.
     */
    const OLD_SCREEN_ARG = 'wcv_old_screen';

    /**
     * Query arg that marks a URL as the target of the redirect to the settings app. It holds the old tab id.
     */
    const FROM_TAB_ARG = 'wcv_from_tab';

    /**
     * Registry group of the bridged pages.
     */
    const GROUP = 'extensions_legacy';

    /**
     * Tabs that the free plugin adds itself.
     */
    const CORE_TABS = array( 'general', 'commission', 'capabilities', 'display', 'notifications', 'advanced', 'form' );

    /**
     * Old field type => registry field type.
     */
    const TYPE_MAP = array(
        'text'               => 'text',
        'email'              => 'email',
        'number'             => 'number',
        'color'              => 'color',
        'textarea'           => 'textarea',
        'select'             => 'select',
        'multiselect'        => 'multiselect',
        'radio'              => 'radio',
        'checkbox'           => 'checkbox',
        'image'              => 'image',
        'wysiwyg'            => 'wysiwyg',
        'single_select_page' => 'page',
        // The show and required table of the old Forms tab of WC Vendors Pro.
        self::FORM_FIELDS    => 'matrix',
    );

    /**
     * Old tab => section to move => section that takes its fields.
     * WC Vendors Pro shows the product form tables under their own title, apart from the Product Form options.
     */
    const MERGED_SECTIONS = array(
        'forms' => array(
            'product_product_form_options' => 'product_product_options',
        ),
    );

    /**
     * Old field type of a table of form fields with a hide and a required checkbox per row.
     */
    const FORM_FIELDS = 'form_fields_required';

    /**
     * Read the old tabs and fields and store them. Runs on the settings page load,
     * because add-ons register their tabs only in wp-admin. Until the first load, the
     * legacy_* pages do not exist, and a REST save of one returns rest_invalid_param.
     * Writes when the tabs differ, also after a change of admin locale. Logs only when the structure hash differs.
     */
    public static function refresh() {
        $snapshot = array();
        $pages    = array();

        foreach ( \WCVendors_Admin_Settings::get_settings_pages() as $page ) {
            if ( is_object( $page ) && method_exists( $page, 'get_id' ) && method_exists( $page, 'get_settings' ) ) {
                $pages[ $page->get_id() ] = $page;
            }
        }

        // Page objects add their tab to this filter when they are built.
        $tabs = (array) apply_filters( 'wcvendors_settings_tabs_array', array() );

        foreach ( $tabs as $tab => $label ) {
            $tab = (string) $tab;

            if ( isset( $pages[ $tab ] ) ) {
                $snapshot[ $tab ] = array(
                    'label'         => self::plain_text( $label ),
                    'custom_markup' => false,
                    'fields'        => self::read_page( $pages[ $tab ] ),
                );
            } elseif ( has_action( 'wcvendors_settings_' . $tab ) ) {
                $snapshot[ $tab ] = array(
                    'label'         => self::plain_text( $label ),
                    'custom_markup' => true,
                    'fields'        => array(),
                );
            }
        }

        $stored = get_option( self::OPTION, array() );

        if ( isset( $stored['tabs'] ) && $stored['tabs'] === $snapshot ) {
            return;
        }

        $hash = self::structure_hash( $snapshot );

        update_option(
            self::OPTION,
            array(
                'hash' => $hash,
                'tabs' => $snapshot,
            ),
            false
        );

        self::clear_schema_cache();

        // Labels and option lists change with the admin locale and the site data. Log only a new structure.
        if ( ! isset( $stored['hash'] ) || $stored['hash'] !== $hash ) {
            self::log( $snapshot );
        }
    }

    /**
     * Build the old page objects, so add-on sanitize filters and save listeners are added.
     * Add-ons that add their page only when is_admin() (Engage) are not built in REST.
     * The page save() callback is removed: it saves from $_POST, and the registry already saved the fields.
     */
    public static function load_pages() {
        if ( ! class_exists( 'WCVendors_Admin_Settings' ) ) {
            include_once WCV_PLUGIN_DIR . 'classes/admin/class-wcv-admin-settings.php';
        }

        foreach ( \WCVendors_Admin_Settings::get_settings_pages() as $page ) {
            if ( is_object( $page ) && method_exists( $page, 'get_id' ) ) {
                remove_action( 'wcvendors_settings_save_' . $page->get_id(), array( $page, 'save' ) );
            }
        }
    }

    /**
     * Delete the snapshot, so the next settings page load reads the tabs again.
     */
    public static function clear() {
        delete_option( self::OPTION );
        self::clear_schema_cache();
    }

    /**
     * Delete the cached settings schema, so it shows the new bridged pages.
     * Same name as WCV_REST_Settings_Controller::SCHEMA_CACHE, which is not loaded when the REST API is off.
     */
    protected static function clear_schema_cache() {
        delete_transient( 'wcv_settings_schema' );
    }

    /**
     * Add the bridged pages and fields to the registry.
     *
     * @param Registry $registry Settings registry.
     * @return Registry
     */
    public static function register( $registry ) {
        if ( ! $registry instanceof Registry ) {
            return $registry;
        }

        $snapshot = self::get_tabs();
        $bridged  = self::split( $snapshot, self::registry_keys( $registry ) );
        $added    = false;

        foreach ( $snapshot as $tab => $data ) {
            $fields  = $bridged['fields'][ $tab ];
            $skipped = $bridged['skipped'][ $tab ];

            if ( empty( $fields ) && empty( $skipped ) && empty( $data['custom_markup'] ) ) {
                continue;
            }

            if ( ! $added ) {
                $registry->add_group( self::GROUP, __( 'Extensions (legacy)', 'wc-vendors' ) );
                $added = true;
            }

            $page = 'legacy_' . $tab;

            $args = array();

            if ( $data['custom_markup'] ) {
                $args = array(
                    'custom_markup' => true,
                    'url'           => admin_url( 'admin.php?page=wcv-settings&tab=' . rawurlencode( $tab ) ),
                );
            } elseif ( ! empty( $skipped ) ) {
                // Fields the app cannot show stay reachable on the old screen of the tab.
                $skipped_ids        = array_keys( $skipped );
                $args['old_screen'] = array(
                    'url'    => self::old_screen_url( $tab, $data['fields'], $skipped_ids ),
                    'fields' => self::labels( $data['fields'], $skipped_ids ),
                );
            }

            $registry->add_page( $page, self::GROUP, $data['label'], $args );

            $fields = self::merge_sections( $tab, $fields );

            // The tables of one section show as one matrix, with one group per table.
            $matrices = array();

            foreach ( $fields as $field ) {
                if ( isset( $field['rows'] ) ) {
                    $matrices[ $field['section'] ][] = $field;
                }
            }

            foreach ( $fields as $field ) {
                if ( isset( $field['section_label'] ) ) {
                    $registry->add_section( $page, $field['section'], $field['section_label'], $field['section_desc'] );
                    continue;
                }

                $type = self::TYPE_MAP[ $field['type'] ];

                if ( 'matrix' === $type ) {
                    // The matrix takes the place of the first table of its section.
                    if ( $field['id'] === $matrices[ $field['section'] ][0]['id'] ) {
                        self::add_matrix( $registry, $page, $tab, $matrices[ $field['section'] ] );
                    }
                    continue;
                }

                $registry->add_field(
                    array(
                        'key'            => $field['id'],
                        'page'           => $page,
                        'section'        => $field['section'],
                        'label'          => $field['title'],
                        'description'    => $field['desc'],
                        'type'           => $type,
                        'default'        => $field['default'],
                        'options'        => $field['options'],
                        'owner'          => 'legacy',
                        'legacy_tab'     => $tab,
                        'legacy_section' => $field['legacy_section'],
                        'storage'        => 'multiselect' === $type ? 'array' : 'option',
                        'sanitize'       => self::sanitize_rule( $type ),
                    )
                );
            }
        }

        return $registry;
    }

    /**
     * Move the fields of a section into another section of the same tab, as MERGED_SECTIONS says.
     *
     * @param string $tab    Old tab id.
     * @param array  $fields Entries of one tab: section entries and field entries, in order.
     * @return array
     */
    protected static function merge_sections( $tab, $fields ) {
        $map = isset( self::MERGED_SECTIONS[ $tab ] ) ? self::MERGED_SECTIONS[ $tab ] : array();

        foreach ( $map as $from => $to ) {
            $index = array();

            foreach ( $fields as $position => $field ) {
                if ( isset( $field['section_label'] ) ) {
                    $index[ $field['section'] ] = $position;
                }
            }

            if ( ! isset( $index[ $from ], $index[ $to ] ) ) {
                continue;
            }

            // The header of the target section takes the place of the header of the moved section.
            $desc                      = $fields[ $index[ $from ] ]['section_desc'];
            $fields[ $index[ $from ] ] = $fields[ $index[ $to ] ];
            unset( $fields[ $index[ $to ] ] );

            foreach ( $fields as $position => $field ) {
                if ( ! isset( $field['section_label'] ) && $field['section'] === $from ) {
                    $fields[ $position ]['section'] = $to;

                    // The help text of the moved section stays with its tables.
                    if ( isset( $field['rows'] ) ) {
                        $fields[ $position ]['section_help'] = $desc;
                    }
                }
            }

            $fields = array_values( $fields );
        }

        return $fields;
    }

    /**
     * Add one matrix field for the form field tables of a section.
     *
     * @param Registry $registry Settings registry.
     * @param string   $page     Registry page id.
     * @param string   $tab      Old tab id.
     * @param array    $groups   Stored table entries of one section.
     */
    protected static function add_matrix( $registry, $page, $tab, $groups ) {
        $registry->add_field(
            array(
                'key'            => 'wcv_legacy_matrix_' . sanitize_key( $tab . '_' . $groups[0]['section'] ),
                'page'           => $page,
                'section'        => $groups[0]['section'],
                'label'          => empty( $groups[0]['legacy_label'] )
                    ? __( 'Form fields', 'wc-vendors' )
                    /* translators: %s: name of a form, for example Product */
                    : sprintf( __( '%s form fields', 'wc-vendors' ), $groups[0]['legacy_label'] ),
                'description'    => isset( $groups[0]['section_help'] ) ? $groups[0]['section_help'] : '',
                'type'           => 'matrix',
                'default'        => array(),
                'options'        => array_map( array( __CLASS__, 'matrix_group' ), $groups ),
                'owner'          => 'legacy',
                'legacy_tab'     => $tab,
                'legacy_section' => $groups[0]['legacy_section'],
                'storage'        => 'callback',
                'storage_args'   => array(
                    'read'  => array( __CLASS__, 'read_matrix' ),
                    'write' => array( __CLASS__, 'write_matrix' ),
                ),
                'sanitize'       => array( __CLASS__, 'sanitize_matrix' ),
            )
        );
    }

    /**
     * Check the value of a bridged matrix before a write. Each cell must be on or off.
     *
     * @param mixed $value Value from the request.
     * @param array $field Field entry.
     * @return array|\WP_Error
     */
    public static function sanitize_matrix( $value, $field ) {
        if ( ! is_array( $value ) || array_filter( $value, 'is_bool' ) !== $value ) {
            /* translators: %s: settings field label */
            return Sanitizer::error( $field, 'wcv_settings_invalid_matrix', __( '%s must be a list of on and off values.', 'wc-vendors' ) );
        }

        return $value;
    }

    /**
     * Make a matrix group from a stored table of form fields.
     *
     * @param array $field Stored table entry.
     * @return array
     */
    protected static function matrix_group( $field ) {
        return array(
            'label'           => $field['title'],
            'required_column' => ! empty( $field['required'] ),
            'rows'            => $field['rows'],
        );
    }

    /**
     * Read a bridged matrix from the old hide and required options.
     * Show is the opposite of the old hide option.
     *
     * @param array $field Field entry.
     * @return array Option key => on or off.
     */
    public static function read_matrix( $field ) {
        $values = array();
        $rows   = self::matrix_rows( $field );

        // One query for all rows. Many of these options have no row yet.
        if ( function_exists( 'wp_prime_option_caches' ) ) {
            wp_prime_option_caches( array_filter( array_merge( wp_list_pluck( $rows, 'show_key' ), wp_list_pluck( $rows, 'required_key' ) ) ) );
        }

        foreach ( $rows as $row ) {
            $values[ $row['show_key'] ] = 'yes' !== get_option( $row['show_key'], $row['default'] );

            if ( null !== $row['required_key'] ) {
                $values[ $row['required_key'] ] = 'yes' === get_option( $row['required_key'], $row['default'] );
            }
        }

        return $values;
    }

    /**
     * Write a bridged matrix to the old hide and required options. Only the keys of its rows are written.
     *
     * @param array $field Field entry.
     * @param mixed $value Option key => on or off.
     * @return bool
     */
    public static function write_matrix( $field, $value ) {
        $value = is_array( $value ) ? $value : array();

        foreach ( self::matrix_rows( $field ) as $row ) {
            $has_show     = array_key_exists( $row['show_key'], $value );
            $has_required = null !== $row['required_key'] && array_key_exists( $row['required_key'], $value );
            $shown        = $has_show ? wc_string_to_bool( $value[ $row['show_key'] ] ) : 'yes' !== get_option( $row['show_key'], $row['default'] );

            if ( $has_show ) {
                self::write_matrix_option( $row['show_key'], ! $shown, $row );
            }

            // A hidden field cannot be required.
            if ( null !== $row['required_key'] && ! $shown && ( $has_show || $has_required ) ) {
                self::write_matrix_option( $row['required_key'], false, $row );
            } elseif ( $has_required ) {
                self::write_matrix_option( $row['required_key'], wc_string_to_bool( $value[ $row['required_key'] ] ), $row );
            }
        }

        return true;
    }

    /**
     * Write one old checkbox option of a matrix row. The old sanitize filters run as in the old save.
     *
     * @param string $key Option key.
     * @param bool   $on  Checkbox state.
     * @param array  $row Matrix row.
     */
    protected static function write_matrix_option( $key, $on, $row ) {
        $option = array(
            'id'      => $key,
            'type'    => 'checkbox',
            'default' => $row['default'],
        );
        $raw    = $on ? '1' : null;
        $value  = apply_filters( 'wcvendors_admin_settings_sanitize_option', wc_bool_to_string( $on ), $option, $raw );
        $value  = apply_filters( 'wcvendors_admin_settings_sanitize_option_' . $key, $value, $option, $raw );

        if ( null !== $value ) {
            update_option( $key, $value );
        }
    }

    /**
     * Get the rows of all groups of a matrix field.
     *
     * @param array $field Field entry.
     * @return array
     */
    protected static function matrix_rows( $field ) {
        $rows = array();

        foreach ( (array) $field['options'] as $group ) {
            foreach ( $group['rows'] as $row ) {
                $rows[] = $row;
            }
        }

        return $rows;
    }

    /**
     * Get the sanitizer of a bridged field. A select keeps only a listed value, as the old save did.
     * Multiselect values are not checked against the stored options, which can be old.
     * The add-on sanitize filters still run.
     *
     * @param string $type Registry field type.
     * @return string|callable
     */
    protected static function sanitize_rule( $type ) {
        if ( 'multiselect' === $type ) {
            return static function ( $value ) {
                return array_values( array_filter( array_map( 'wc_clean', (array) $value ) ) );
            };
        }

        if ( 'select' === $type || 'radio' === $type ) {
            return static function ( $value, $field ) {
                $value   = wc_clean( is_scalar( $value ) ? (string) $value : '' );
                $allowed = array_map( 'strval', array_keys( (array) $field['options'] ) );

                if ( in_array( $value, $allowed, true ) ) {
                    return $value;
                }

                // Same fallback as the old save_fields(): the default, else the first option, else no write.
                if ( ! empty( $field['default'] ) ) {
                    return (string) $field['default'];
                }

                return isset( $allowed[0] ) ? $allowed[0] : null;
            };
        }

        return isset( Field_Group::SANITIZE_BY_TYPE[ $type ] ) ? Field_Group::SANITIZE_BY_TYPE[ $type ] : '';
    }

    /**
     * Whether this request asks for the old screen of one tab while the settings app is on.
     *
     * @return bool
     */
    public static function is_old_screen_request() {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only view switch.
        return ! UI_Switch::is_legacy() && ! empty( $_GET[ self::OLD_SCREEN_ARG ] );
    }

    /**
     * Send an old `tab` URL of an add-on tab to its page in the settings app.
     * Core tabs and custom-markup tabs are not redirected here.
     * The target sets `tab` to the tab slug and adds `wcv_from_tab`. Both stay in the URL when the app changes its page.
     */
    public static function maybe_redirect_tab() {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only redirect.
        if ( UI_Switch::is_legacy() || self::is_old_screen_request() || ! isset( $_SERVER['REQUEST_METHOD'] ) || 'GET' !== $_SERVER['REQUEST_METHOD'] ) {
            return;
        }

        $tab = self::query_slug( 'tab' );

        if ( '' === $tab || in_array( $tab, self::CORE_TABS, true ) || null !== self::custom_markup_label( $tab ) ) {
            return;
        }

        // The target sets `tab` to the slug, so this arg stops a second redirect.
        if ( self::query_slug( self::FROM_TAB_ARG ) === $tab ) {
            return;
        }

        $page  = 'legacy_' . $tab;
        $pages = Registry::build()->get_pages();

        if ( ! isset( $pages[ $page ] ) ) {
            return;
        }

        // Add-ons read `tab` and their own args after the redirect, for example to show a notice.
        $keep = array_diff_key( map_deep( wp_unslash( $_GET ), 'sanitize_text_field' ), array_flip( array( 'page', 'section' ) ) );
        // phpcs:enable

        $keep                       = self::plain_keys( $keep );
        $keep['tab']                = $tab;
        $keep[ self::FROM_TAB_ARG ] = $tab;

        wp_safe_redirect( add_query_arg( urlencode_deep( $keep ), admin_url( 'admin.php?page=wcv-settings' ) ) . '#/' . $page );
        exit;
    }

    /**
     * Drop the query args with a key that is not plain. WordPress does not encode keys, so a `#` in a key breaks the app route.
     * This also drops a nested key with a dot, a colon or a space.
     *
     * @param array $args Query args.
     * @return array
     */
    protected static function plain_keys( $args ) {
        foreach ( $args as $key => $value ) {
            if ( ! preg_match( '/^[A-Za-z0-9_-]+$/D', (string) $key ) ) {
                unset( $args[ $key ] );
            } elseif ( is_array( $value ) ) {
                $args[ $key ] = self::plain_keys( $value );
            }
        }

        return $args;
    }

    /**
     * Read a query arg as a slug.
     *
     * @param string $key Query arg name.
     * @return string Empty when the arg is missing or is not a string.
     */
    protected static function query_slug( $key ) {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only redirect.
        return isset( $_GET[ $key ] ) && is_string( $_GET[ $key ] ) ? sanitize_title( wp_unslash( $_GET[ $key ] ) ) : '';
    }

    /**
     * Build the old screen URL of a tab. It opens the old section of the first given field.
     *
     * @param string $tab    Old tab id.
     * @param array  $fields Stored fields of the tab.
     * @param array  $ids    Field ids.
     * @return string
     */
    protected static function old_screen_url( $tab, $fields, $ids ) {
        $args = array(
            'page' => 'wcv-settings',
            'tab'  => $tab,
        );

        foreach ( $fields as $field ) {
            if ( isset( $field['id'] ) && in_array( $field['id'], $ids, true ) ) {
                if ( '' !== $field['legacy_section'] ) {
                    $args['section'] = $field['legacy_section'];
                }
                break;
            }
        }

        $args[ self::OLD_SCREEN_ARG ] = '1';

        return add_query_arg( array_map( 'rawurlencode', $args ), admin_url( 'admin.php' ) );
    }

    /**
     * Get the labels of the fields with the given ids. A field with no label is left out.
     *
     * @param array $fields Stored fields of a tab.
     * @param array $ids    Field ids.
     * @return array
     */
    protected static function labels( $fields, $ids ) {
        $labels = array();

        foreach ( $fields as $field ) {
            if ( isset( $field['id'] ) && in_array( $field['id'], $ids, true ) && '' !== $field['title'] ) {
                $labels[] = $field['title'];
            }
        }

        return $labels;
    }

    /**
     * Get the label of a custom-markup tab.
     *
     * @param string $tab Old tab id.
     * @return string|null Null when the tab is not a custom-markup tab.
     */
    public static function custom_markup_label( $tab ) {
        $tabs = self::get_tabs();

        return empty( $tabs[ $tab ]['custom_markup'] ) ? null : $tabs[ $tab ]['label'];
    }

    /**
     * Render a custom-markup tab in an old-style wrapper with no form and no save button.
     *
     * @param string $tab Old tab id.
     */
    public static function render_custom_markup( $tab ) {
        echo '<div class="wrap wcvendors">';
        echo '<h1>' . esc_html( (string) self::custom_markup_label( $tab ) ) . '</h1>';
        do_action( 'wcvendors_sections_' . $tab );
        do_action( 'wcvendors_settings_' . $tab );
        echo '</div>';
    }

    /**
     * Get the stored tabs.
     *
     * @return array
     */
    protected static function get_tabs() {
        $stored = get_option( self::OPTION, array() );

        return isset( $stored['tabs'] ) && is_array( $stored['tabs'] ) ? $stored['tabs'] : array();
    }

    /**
     * Read the fields of every section of an old page. Section markers are kept as
     * entries with `section_label`.
     *
     * @param object $page Old settings page.
     * @return array
     */
    protected static function read_page( $page ) {
        global $current_section;

        $previous = $current_section;
        $sections = method_exists( $page, 'get_sections' ) ? (array) $page->get_sections() : array();
        $sections = empty( $sections ) ? array( '' => '' ) : $sections;
        $fields   = array();

        foreach ( array_keys( $sections ) as $legacy_section ) {
            $legacy_section  = (string) $legacy_section;
            $current_section = $legacy_section;
            $section         = '' === $legacy_section ? 'default' : $legacy_section;

            foreach ( (array) $page->get_settings( $legacy_section ) as $index => $value ) {
                if ( ! is_array( $value ) || empty( $value['type'] ) || ! empty( $value['should_hide'] ) ) {
                    continue;
                }

                if ( 'title' === $value['type'] ) {
                    // Two old sections can use the same title id, so the old section is part of the id.
                    $base     = ( ! empty( $value['id'] ) && is_string( $value['id'] ) ) ? $value['id'] : 'section_' . $index;
                    $section  = sanitize_key( '' === $legacy_section ? $base : $legacy_section . '_' . $base );
                    $fields[] = array(
                        'section'       => $section,
                        'section_label' => isset( $value['title'] ) ? self::plain_text( $value['title'] ) : '',
                        'section_desc'  => isset( $value['desc'] ) && is_scalar( $value['desc'] ) ? self::plain_text( $value['desc'] ) : '',
                    );
                    continue;
                }

                // A table of form fields has no id of its own. Its rows hold the option keys.
                if ( self::FORM_FIELDS === $value['type'] ) {
                    $rows = self::read_form_rows( $value );

                    if ( ! empty( $rows ) ) {
                        $fields[] = array(
                            'id'             => sanitize_key( 'wcv_form_fields_' . $page->get_id() . '_' . $legacy_section . '_' . $index ),
                            'type'           => self::FORM_FIELDS,
                            'title'          => isset( $value['title'] ) ? self::plain_text( $value['title'] ) : '',
                            'required'       => ! empty( $value['require'] ),
                            'legacy_label'   => isset( $sections[ $legacy_section ] ) && is_scalar( $sections[ $legacy_section ] ) ? self::plain_text( $sections[ $legacy_section ] ) : '',
                            'rows'           => $rows,
                            'section'        => $section,
                            'legacy_section' => $legacy_section,
                        );
                    }
                    continue;
                }

                if ( 'sectionend' === $value['type'] || empty( $value['id'] ) || ! is_string( $value['id'] ) ) {
                    continue;
                }

                // Same fallbacks as the old renderer: `name` for the label, a string `desc_tip` for the help text.
                $title = isset( $value['title'] ) ? $value['title'] : ( isset( $value['name'] ) ? $value['name'] : '' );
                $desc  = isset( $value['desc'] ) && is_scalar( $value['desc'] ) && '' !== $value['desc']
                    ? $value['desc']
                    : ( isset( $value['desc_tip'] ) && is_string( $value['desc_tip'] ) ? $value['desc_tip'] : '' );

                $fields[] = array(
                    'id'             => $value['id'],
                    'type'           => (string) $value['type'],
                    'title'          => self::plain_text( $title ),
                    'desc'           => self::plain_text( $desc ),
                    'default'        => isset( $value['default'] ) ? self::scalars( $value['default'] ) : '',
                    'options'        => isset( $value['options'] ) && is_array( $value['options'] ) ? self::scalars( $value['options'] ) : array(),
                    'section'        => $section,
                    'legacy_section' => $legacy_section,
                );
            }
        }

        $current_section = $previous;

        return $fields;
    }

    /**
     * Read the rows of an old table of form fields. A row with no option key is left out.
     *
     * @param array $value Old table entry.
     * @return array Rows with `label`, `show_key`, `required_key` and `default`.
     */
    protected static function read_form_rows( $value ) {
        $rows = array();

        foreach ( isset( $value['fields'] ) ? (array) $value['fields'] : array() as $row ) {
            if ( ! is_array( $row ) || empty( $row['id'] ) || ! is_string( $row['id'] ) || false !== strpos( $row['id'], '[' ) ) {
                continue;
            }

            $rows[] = array(
                'label'        => isset( $row['title'] ) ? self::plain_text( $row['title'] ) : '',
                'show_key'     => $row['id'],
                'required_key' => ! empty( $row['required_id'] ) && is_string( $row['required_id'] ) ? $row['required_id'] : null,
                'default'      => isset( $row['default'] ) && 'yes' === $row['default'] ? 'yes' : 'no',
            );
        }

        return $rows;
    }

    /**
     * Hash of the tab and field structure only, without labels and option lists.
     *
     * @param array $snapshot Stored tabs.
     * @return string
     */
    protected static function structure_hash( $snapshot ) {
        $structure = array();

        foreach ( $snapshot as $tab => $data ) {
            $structure[ $tab ] = array( $data['custom_markup'], array() );

            foreach ( $data['fields'] as $field ) {
                $structure[ $tab ][1][] = isset( $field['section_label'] )
                    ? array( $field['section'] )
                    : array( $field['id'], $field['type'], $field['section'], isset( $field['rows'] ) ? wp_list_pluck( $field['rows'], 'show_key' ) : array() );
            }
        }

        return md5( (string) wp_json_encode( $structure ) );
    }

    /**
     * Keep scalars and arrays of scalars. Closures and objects cannot go into an option.
     *
     * @param mixed $value Value from an old field.
     * @return mixed
     */
    protected static function scalars( $value ) {
        if ( is_array( $value ) ) {
            $storable = static function ( $item ) {
                return is_scalar( $item ) || is_array( $item );
            };

            return array_map( array( __CLASS__, 'scalars' ), array_filter( $value, $storable ) );
        }

        return is_scalar( $value ) ? $value : '';
    }

    /**
     * Make plain text from old markup. The app prints text, so entities are decoded
     * and a line break becomes a space.
     *
     * @param mixed $text Old label or description.
     * @return string
     */
    protected static function plain_text( $text ) {
        $text = preg_replace( '#<br\s*/?>#i', ' ', (string) $text );

        return trim( html_entity_decode( wp_strip_all_tags( $text ), ENT_QUOTES, 'UTF-8' ) );
    }

    /**
     * Get the option keys the registry already owns, without bridged fields.
     *
     * @param Registry $registry Settings registry.
     * @return array Keys as array keys.
     */
    protected static function registry_keys( $registry ) {
        $keys = array();

        foreach ( $registry->get_fields() as $field ) {
            if ( 'legacy' !== $field['owner'] ) {
                $keys[ $field['key'] ] = true;
                $keys[ $field['id'] ]  = true;
            }
        }

        return $keys;
    }

    /**
     * Split the stored fields per tab into fields to bridge and skipped fields.
     * A key in two tabs is bridged once, from the first tab.
     *
     * @param array $snapshot Stored tabs.
     * @param array $owned    Keys the registry already owns.
     * @return array Keys `fields` (tab => entries), `skipped` (tab => key => reason) and `duplicate` (tab => keys).
     */
    protected static function split( $snapshot, $owned ) {
        $result  = array(
            'fields'    => array(),
            'skipped'   => array(),
            'duplicate' => array(),
        );
        $bridged = array();

        foreach ( $snapshot as $tab => $data ) {
            $result['fields'][ $tab ]    = array();
            $result['skipped'][ $tab ]   = array();
            $result['duplicate'][ $tab ] = array();
            $pending_section             = null;

            foreach ( $data['fields'] as $field ) {
                if ( isset( $field['section_label'] ) ) {
                    $pending_section = $field;
                    continue;
                }

                if ( isset( $bridged[ $field['id'] ] ) ) {
                    $result['duplicate'][ $tab ][] = $field['id'];
                    continue;
                }

                if ( isset( $owned[ $field['id'] ] ) ) {
                    continue;
                }

                // The old save stores `option[sub_key]` ids inside one option. The registry cannot map them yet.
                if ( false !== strpos( $field['id'], '[' ) ) {
                    $result['skipped'][ $tab ][ $field['id'] ] = 'array-style id';
                    continue;
                }

                if ( ! isset( self::TYPE_MAP[ $field['type'] ] ) ) {
                    $result['skipped'][ $tab ][ $field['id'] ] = sprintf( 'type "%s"', $field['type'] );
                    continue;
                }

                // A table keeps only the rows with option keys that no other field has.
                if ( isset( $field['rows'] ) ) {
                    $rows = array();

                    foreach ( $field['rows'] as $row ) {
                        $keys = array_filter( array( $row['show_key'], $row['required_key'] ) );

                        if ( array_intersect_key( array_flip( $keys ), $owned + $bridged ) ) {
                            continue;
                        }

                        $bridged += array_fill_keys( $keys, true );
                        $rows[]   = $row;
                    }

                    if ( empty( $rows ) ) {
                        continue;
                    }

                    $field['rows'] = $rows;
                }

                if ( null !== $pending_section && $pending_section['section'] === $field['section'] ) {
                    $result['fields'][ $tab ][] = $pending_section;
                }
                $pending_section = null;

                $owned[ $field['id'] ]      = true;
                $bridged[ $field['id'] ]    = true;
                $result['fields'][ $tab ][] = $field;
            }
        }

        return $result;
    }

    /**
     * Log the deprecated use of the old filters to the WooCommerce log.
     *
     * @param array $snapshot Stored tabs.
     */
    protected static function log( $snapshot ) {
        if ( ! function_exists( 'wc_get_logger' ) ) {
            return;
        }

        $logger  = wc_get_logger();
        $context = array( 'source' => 'wcv-settings' );
        $bridged = self::split( $snapshot, self::registry_keys( Registry::build() ) );

        foreach ( $snapshot as $tab => $data ) {
            $keys = array();
            foreach ( $bridged['fields'][ $tab ] as $field ) {
                if ( isset( $field['id'] ) ) {
                    $keys[] = $field['id'];
                }
            }

            if ( empty( $keys ) && empty( $data['custom_markup'] ) ) {
                // No field of this tab shows in the app, so only the skipped fields are logged.
                $tab_notice = '';
            } elseif ( ! in_array( $tab, self::CORE_TABS, true ) ) {
                $tab_notice = sprintf( 'Settings tab "%s" uses the deprecated legacy settings filters. It shows under Extensions (legacy).', $tab );
            } else {
                $tab_notice = sprintf( 'Legacy settings filters add fields to tab "%s": %s. They show under Extensions (legacy).', $tab, implode( ', ', $keys ) );
            }

            if ( '' !== $tab_notice ) {
                $logger->notice( $tab_notice, $context );
            }

            foreach ( $bridged['skipped'][ $tab ] as $key => $reason ) {
                $logger->notice( sprintf( 'Legacy settings field "%s" on tab "%s" is not supported (%s). It shows only on the old settings screen of the tab.', $key, $tab, $reason ), $context );
            }

            foreach ( $bridged['duplicate'][ $tab ] as $key ) {
                $logger->notice( sprintf( 'Legacy settings field "%s" on tab "%s" is already added from an earlier tab. Only the first tab shows it.', $key, $tab ), $context );
            }
        }
    }
}
