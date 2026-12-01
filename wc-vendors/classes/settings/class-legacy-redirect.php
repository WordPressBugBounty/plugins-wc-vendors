<?php
/**
 * Send old settings tab URLs to the matching page of the settings app.
 *
 * @package WCVendors/Settings
 * @since   2.7.4
 */

namespace WCVendors\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Class Legacy_Redirect.
 */
class Legacy_Redirect {

    /**
     * Redirect an old `tab` / `section` URL when the settings app is on.
     */
    public static function maybe_redirect() {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only redirect.
        if ( UI_Switch::is_legacy() || Legacy_Bridge::is_old_screen_request() || ! isset( $_SERVER['REQUEST_METHOD'] ) || 'GET' !== $_SERVER['REQUEST_METHOD'] ) {
            return;
        }

        if ( ! isset( $_GET['tab'] ) || ! is_string( $_GET['tab'] ) ) {
            return;
        }

        $tab     = sanitize_title( wp_unslash( $_GET['tab'] ) );
        $section = isset( $_GET['section'] ) && is_string( $_GET['section'] ) ? sanitize_title( wp_unslash( $_GET['section'] ) ) : '';
        // phpcs:enable

        if ( '' === $tab ) {
            return;
        }

        // Legacy tab classes add themselves to the tabs list when they load.
        \WCVendors_Admin_Settings::get_settings_pages();
        $registered_tabs = array_keys( (array) apply_filters( 'wcvendors_settings_tabs_array', array() ) );

        // An add-on tab with a bridged page goes to that page in Legacy_Bridge::maybe_redirect_tab().
        if ( ! in_array( $tab, Legacy_Bridge::CORE_TABS, true ) && isset( Registry::build()->get_pages()[ 'legacy_' . $tab ] ) ) {
            return;
        }

        $page = self::resolve( $tab, $section, $registered_tabs );

        if ( '' === $page ) {
            return;
        }

        wp_safe_redirect( admin_url( 'admin.php?page=wcv-settings#/' . $page ) );
        exit;
    }

    /**
     * Find the page for an old tab and section.
     *
     * A section whose core fields all sit on one page goes to that page. Any other
     * section goes to the tab default. A tab that is not mapped and not registered
     * goes to General. A registered tab with no map entry is not redirected.
     *
     * @param string $tab             Legacy tab id.
     * @param string $section         Legacy section id, or ''.
     * @param array  $registered_tabs Legacy tab ids that a settings page registers.
     * @return string Page id, or '' for no redirect.
     */
    public static function resolve( $tab, $section, $registered_tabs ) {
        $registry = Registry::build();
        $defaults = $registry->get_legacy_tab_default();

        if ( ! isset( $defaults[ $tab ] ) ) {
            return in_array( $tab, $registered_tabs, true ) ? '' : 'general';
        }

        $pages   = $registry->get_pages();
        $default = isset( $pages[ $defaults[ $tab ] ] ) ? $defaults[ $tab ] : 'general';

        if ( '' === $section ) {
            return $default;
        }

        $found = array();

        foreach ( $registry->get_fields() as $field ) {
            if ( 'wc-vendors' === $field['owner'] && $tab === $field['legacy_tab'] && $section === $field['legacy_section'] ) {
                $found[ $field['page'] ] = true;
            }
        }

        return 1 === count( $found ) ? (string) key( $found ) : $default;
    }
}
