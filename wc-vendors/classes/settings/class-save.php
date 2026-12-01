<?php
/**
 * Save one settings page: validate every field, write once, fire the legacy save actions.
 *
 * @package WCVendors/Settings
 * @since   2.7.4
 */

namespace WCVendors\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Class Save.
 */
class Save {

    /**
     * Save the sent values of one page.
     *
     * Nothing is written unless every sent field passes. Callback fields write
     * first, so a refused callback write stops before any option write, but an
     * earlier callback write stays. A sent value equal to the stored one is not
     * validated again. The legacy actions
     * `wcvendors_settings_save_{tab}`, `wcvendors_update_options_{tab}_{section}` and
     * `wcvendors_update_options_{tab}` fire once per legacy tab and section that has a
     * changed field, then `wcvendors_update_options`
     * and `wcvendors_settings_saved`, in the order of the old save.
     *
     * @param string $page   Page id.
     * @param array  $values UI values keyed by field id.
     * @return array|\WP_Error Keys `skipped`, `forced`, `flushed`; or an error whose
     *                         data holds `errors` keyed by field id.
     */
    public static function save( $page, $values ) {
        // Add-ons add their sanitize filters and save listeners when their old page object is built.
        if ( 0 === strpos( (string) $page, 'legacy_' ) ) {
            Legacy_Bridge::load_pages();
        }

        $fields  = Registry::build()->get_fields( $page );
        $values  = (array) $values;
        $errors  = array();
        $skipped = array();
        $forced  = array();
        $stored  = array();

        $state = array();
        foreach ( $fields as $id => $field ) {
            $current      = Storage::read( $field );
            $state[ $id ] = is_wp_error( $current ) ? null : $current;
        }
        $state = array_merge( $state, array_intersect_key( $values, $fields ) );

        foreach ( $values as $id => $value ) {
            if ( ! isset( $fields[ $id ] ) ) {
                /* translators: %s: field id */
                $errors[ $id ] = new \WP_Error( 'wcv_settings_unknown_field', sprintf( __( '%s is not a field of this page.', 'wc-vendors' ), $id ) );
                continue;
            }

            $field = $fields[ $id ];

            if ( ! self::is_visible( $field, $fields, $state ) ) {
                $skipped[] = $id;
                continue;
            }

            if ( ! Storage::is_missing( $field ) && self::same( Storage::read_stored( $field ), Storage::to_stored( $field, $value ) ) ) {
                continue;
            }

            if ( 'callback' === $field['storage'] && ( empty( $field['storage_args']['write'] ) || ! is_callable( $field['storage_args']['write'] ) ) ) {
                $errors[ $id ] = Storage::callback_error( $field );
                continue;
            }

            $clean = Sanitizer::apply( $field, $value );

            if ( is_wp_error( $clean ) ) {
                $errors[ $id ] = $clean;
                continue;
            }

            $clean = self::apply_legacy_filters( $field, $clean, $value );

            if ( null !== $clean ) {
                $stored[ $id ] = $clean;
            }
        }

        self::check_dashboard_page( $fields, $stored, $errors );
        self::check_ai_moderation( $fields, $stored, $errors, $forced );

        if ( $errors ) {
            return self::invalid( $errors );
        }

        $dirty = array();
        foreach ( $fields as $id => $field ) {
            if ( array_key_exists( $id, $stored ) && ( Storage::is_missing( $field ) || ! self::same( Storage::read_stored( $field ), $stored[ $id ] ) ) ) {
                $dirty[ $id ] = $stored[ $id ];
            }
        }

        foreach ( $dirty as $id => $value ) {
            if ( 'callback' !== $fields[ $id ]['storage'] ) {
                continue;
            }

            $result = Storage::write_callback( $fields[ $id ], $value );

            if ( is_wp_error( $result ) ) {
                return self::invalid( array( $id => $result ) );
            }
        }

        Storage::write_many( $fields, $dirty );

        $tabs = array();
        foreach ( $dirty as $id => $value ) {
            if ( '' !== $fields[ $id ]['legacy_tab'] ) {
                $tabs[ $fields[ $id ]['legacy_tab'] ][ $fields[ $id ]['legacy_section'] ] = true;
            }
        }

        // Same order as the old save: tab save, then the section of the old page save(), then tab update.
        foreach ( $tabs as $tab => $sections ) {
            do_action( 'wcvendors_settings_save_' . $tab );

            foreach ( array_keys( $sections ) as $section ) {
                if ( '' !== (string) $section ) {
                    do_action( 'wcvendors_update_options_' . $tab . '_' . $section );
                }
            }

            do_action( 'wcvendors_update_options_' . $tab );
        }

        do_action( 'wcvendors_update_options' );

        $flushed = false;
        foreach ( array_keys( $dirty ) as $id ) {
            if ( in_array( 'flush_rewrite', $fields[ $id ]['flags'], true ) ) {
                $flushed = true;
                break;
            }
        }

        // The rules in memory were built from the old permalink on init, so a flush
        // now would store them again. Delete the option and WP rebuilds it next request.
        if ( $flushed ) {
            delete_option( 'rewrite_rules' );
        }

        do_action( 'wcvendors_settings_saved' );

        return array(
            'skipped' => $skipped,
            'forced'  => $forced,
            'flushed' => $flushed,
        );
    }

    /**
     * Evaluate show_if against the merged UI state of the page.
     *
     * @param array $field  Field entry.
     * @param array $fields Page fields keyed by id.
     * @param array $state  UI values keyed by field id.
     * @return bool
     */
    public static function is_visible( $field, $fields, $state ) {
        foreach ( (array) $field['show_if'] as $parent => $expected ) {
            $actual = isset( $state[ $parent ] ) ? $state[ $parent ] : null;

            if ( isset( $fields[ $parent ] ) && 'checkbox' === $fields[ $parent ]['type'] ) {
                if ( wc_string_to_bool( $actual ) !== (bool) $expected ) {
                    return false;
                }
                continue;
            }

            if ( (string) $actual !== (string) $expected ) {
                return false;
            }
        }

        return true;
    }

    /**
     * Run the two legacy sanitize filters with a legacy-shaped option array.
     *
     * @param array $field Field entry.
     * @param mixed $value Sanitized stored value.
     * @param mixed $raw   Value as the UI sent it.
     * @return mixed Null means the filters dropped the field.
     */
    protected static function apply_legacy_filters( $field, $value, $raw ) {
        $option = array(
            'id'      => 'serialized' === $field['storage'] ? $field['key'] . '[' . $field['storage_args']['sub_key'] . ']' : $field['key'],
            'type'    => $field['type'],
            'default' => $field['default'],
            'options' => $field['options'],
        );

        $value = apply_filters( 'wcvendors_admin_settings_sanitize_option', $value, $option, $raw );

        return apply_filters( 'wcvendors_admin_settings_sanitize_option_' . $field['key'], $value, $option, $raw );
    }

    /**
     * The dashboard page must hold the dashboard shortcode.
     *
     * @param array $fields Page fields keyed by id.
     * @param array $stored Stored values keyed by field id.
     * @param array $errors Errors keyed by field id, by reference.
     */
    protected static function check_dashboard_page( $fields, $stored, &$errors ) {
        $id = 'wcvendors_vendor_dashboard_page_id';

        if ( empty( $stored[ $id ] ) ) {
            return;
        }

        $post = get_post( (int) $stored[ $id ] );

        if ( $post && false === strpos( $post->post_content, '[wcv_vendor_dashboard]' ) ) {
            $errors[ $id ] = Sanitizer::error(
                $fields[ $id ],
                'wcv_settings_dashboard_shortcode',
                /* translators: %s: settings field label */
                __( '%s does not have the correct shortcode. Please add the [wcv_vendor_dashboard] shortcode to the page or select another page.', 'wc-vendors' )
            );
        }
    }

    /**
     * AI moderation needs StoreAgent active and connected, and turns off live products.
     *
     * @param array $fields Page fields keyed by id.
     * @param array $stored Stored values keyed by field id, by reference.
     * @param array $errors Errors keyed by field id, by reference.
     * @param array $forced UI values the save forced, keyed by field id, by reference.
     */
    protected static function check_ai_moderation( $fields, &$stored, &$errors, &$forced ) {
        $id   = 'wcvendors_capability_ai_moderate';
        $live = 'wcvendors_capability_products_live';

        if ( ! isset( $fields[ $id ] ) ) {
            return;
        }

        $changed = isset( $stored[ $id ] );
        $ai      = $changed ? $stored[ $id ] : Storage::read_stored( $fields[ $id ] );

        if ( 'yes' !== $ai ) {
            return;
        }

        $basename = 'storeagent-ai-for-woocommerce/storeagent-ai-for-woocommerce.php';
        $error    = null;

        if ( ! wcv_is_plugin_installed( $basename ) || ! is_plugin_active( $basename ) ) {
            /* translators: %s: settings field label */
            $error = Sanitizer::error( $fields[ $id ], 'wcv_settings_storeagent_inactive', __( '%s needs the StoreAgent AI plugin active.', 'wc-vendors' ) );
        } elseif ( class_exists( '\SAAI\Helpers\Connect' ) && ! \SAAI\Helpers\Connect::is_connected() ) {
            /* translators: %s: settings field label */
            $error = Sanitizer::error( $fields[ $id ], 'wcv_settings_storeagent_disconnected', __( '%s needs the StoreAgent AI plugin connected.', 'wc-vendors' ) );
        }

        if ( $error ) {
            // A stored yes is turned off on any save of this page, so the rest of the page saves.
            if ( $changed ) {
                $errors[ $id ] = $error;
            } else {
                $stored[ $id ] = 'no';
                $forced[ $id ] = false;
            }
            return;
        }

        if ( ! isset( $fields[ $live ] ) ) {
            return;
        }

        $current = isset( $stored[ $live ] ) ? $stored[ $live ] : Storage::read_stored( $fields[ $live ] );

        if ( 'no' !== $current ) {
            $stored[ $live ] = 'no';
            $forced[ $live ] = false;
        }
    }

    /**
     * Whether a stored value equals a candidate. Scalars compare as strings.
     *
     * @param mixed $current Stored value.
     * @param mixed $next    Candidate stored value.
     * @return bool
     */
    protected static function same( $current, $next ) {
        if ( is_wp_error( $current ) ) {
            return false;
        }

        if ( is_array( $current ) || is_array( $next ) ) {
            return $current == $next; // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual
        }

        return (string) $current === (string) $next;
    }

    /**
     * Build the 400 error that carries the per-field error map.
     *
     * @param array $errors WP_Error per field id.
     * @return \WP_Error
     */
    protected static function invalid( $errors ) {
        $map = array();

        foreach ( $errors as $id => $error ) {
            $map[ $id ] = array(
                'code'    => $error->get_error_code(),
                'message' => $error->get_error_message(),
            );
        }

        return new \WP_Error(
            'wcv_settings_invalid',
            __( 'Some settings could not be saved.', 'wc-vendors' ),
            array(
                'status' => 400,
                'errors' => $map,
            )
        );
    }
}
