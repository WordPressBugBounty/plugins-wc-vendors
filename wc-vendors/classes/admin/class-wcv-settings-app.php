<?php
/**
 * Enqueue the settings Vue app on the WC Vendors settings page.
 *
 * @package WCVendors/Settings
 * @since   2.7.4
 */

use WCVendors\Settings\Legacy_Bridge;
use WCVendors\Settings\Registry;
use WCVendors\Settings\UI_Switch;

defined( 'ABSPATH' ) || exit;

/**
 * Class WCV_Settings_App.
 */
class WCV_Settings_App {

    /**
     * Vite app loader.
     *
     * @var WCV_Vite_Loader
     */
    protected $app_loader;

    /**
     * Constructor.
     */
    public function __construct() {
        if ( ! class_exists( 'WCV_Vite_Loader' ) ) {
            require_once WCV_PLUGIN_DIR . 'classes/includes/class-wcv-vite-loader.php';
        }

        $this->app_loader = new WCV_Vite_Loader( 'wcv_settings', 'apps/settings', WCV_PLUGIN_DIR, WCV_PLUGIN_URL );

        add_action( 'admin_enqueue_scripts', array( $this, 'maybe_load_app' ) );
    }

    /**
     * Load the app on the settings page when the new UI is on.
     *
     * @param string $hook Current admin page hook.
     */
    public function maybe_load_app( $hook ) {
        global $current_tab;

        if ( get_plugin_page_hookname( 'wcv-settings', 'wc-vendors' ) !== $hook || UI_Switch::is_legacy() ) {
            return;
        }

        if ( null !== Legacy_Bridge::custom_markup_label( (string) $current_tab ) || Legacy_Bridge::is_old_screen_request() ) {
            return;
        }

        wp_enqueue_editor();

        // Only an add-on image field uses the media library.
        if ( in_array( 'image', wp_list_pluck( Registry::build()->get_fields(), 'type' ), true ) ) {
            wp_enqueue_media();
        }

        $this->app_loader->load_assets(
            array( 'wp-i18n' ),
            array(
                'rest_url'       => rest_url( 'wcvendors/v1' ),
                'wp_rest_url'    => rest_url(),
                'nonce'          => wp_create_nonce( 'wp_rest' ),
                'nonce_url'      => admin_url( 'admin-ajax.php?action=rest-nonce' ),
                'payments_url'   => admin_url( 'admin.php?page=wc-settings&tab=checkout' ),
                'old_screen_url' => admin_url( 'admin.php?page=wcv-settings&tab=general&' . Legacy_Bridge::OLD_SCREEN_ARG . '=1' ),
                'locale'         => str_replace( '_', '-', get_user_locale() ),
                'i18n'           => $this->get_i18n(),
            )
        );
    }

    /**
     * Strings the app shows.
     *
     * @return array
     */
    protected function get_i18n() {
        return array(
            'title'              => __( 'Settings', 'wc-vendors' ),
            'search'             => __( 'Search settings or an option key', 'wc-vendors' ),
            'no_results'         => __( 'No settings found.', 'wc-vendors' ),
            /* translators: %d: number of search results */
            'results_count'      => __( 'Settings found: %d', 'wc-vendors' ),
            'unsaved'            => __( 'Unsaved changes on this page', 'wc-vendors' ),
            'discard'            => __( 'Discard', 'wc-vendors' ),
            'save'               => __( 'Save changes', 'wc-vendors' ),
            'saved'              => __( 'Settings saved.', 'wc-vendors' ),
            'retry'              => __( 'Retry', 'wc-vendors' ),
            'save_failed'        => __( 'The settings could not be saved. Your changes are kept. Try again.', 'wc-vendors' ),
            'save_invalid'       => __( 'Some fields have errors. Fix them and save again.', 'wc-vendors' ),
            'no_permission'      => __( 'You do not have permission to change these settings.', 'wc-vendors' ),
            'skipped'            => __( 'Some hidden fields were not saved.', 'wc-vendors' ),
            /* translators: %s: settings field label */
            'forced'             => __( 'The save changed this field: %s', 'wc-vendors' ),
            'leave_title'        => __( 'Leave this page?', 'wc-vendors' ),
            'leave_content'      => __( 'You have unsaved changes. If you leave, you lose them.', 'wc-vendors' ),
            'leave'              => __( 'Leave', 'wc-vendors' ),
            'stay'               => __( 'Stay', 'wc-vendors' ),
            'load_failed'        => __( 'The settings could not be loaded.', 'wc-vendors' ),
            'unsupported'        => __( 'This field is not available here yet.', 'wc-vendors' ),
            'old_screen_notice'  => __( 'Some settings of this page show only on the old settings screen.', 'wc-vendors' ),
            'old_screen_link'    => __( 'Open the old settings screen', 'wc-vendors' ),
            'image_choose'       => __( 'Choose image', 'wc-vendors' ),
            'image_remove'       => __( 'Remove image', 'wc-vendors' ),
            /* translators: %s: settings field label */
            'image_choose_for'   => __( 'Choose image: %s', 'wc-vendors' ),
            /* translators: %s: settings field label */
            'image_remove_for'   => __( 'Remove image: %s', 'wc-vendors' ),
            /* translators: %s: settings field label */
            'color_pick'         => __( 'Pick a color: %s', 'wc-vendors' ),
            'select_page'        => __( 'Select a page', 'wc-vendors' ),
            'pages_failed'       => __( 'The page list could not be loaded.', 'wc-vendors' ),
            'payments_link'      => __( 'Payment gateways', 'wc-vendors' ),
            'payments_link_hint' => __( 'Opens WooCommerce > Settings > Payments', 'wc-vendors' ),
            'matrix_field'       => __( 'Field', 'wc-vendors' ),
            'matrix_show'        => __( 'Show', 'wc-vendors' ),
            'matrix_required'    => __( 'Required', 'wc-vendors' ),
            /* translators: %s: form field label */
            'matrix_show_cell'   => __( 'Show: %s', 'wc-vendors' ),
            /* translators: %s: form field label */
            'matrix_req_cell'    => __( 'Required: %s', 'wc-vendors' ),
            'matrix_req_off'     => __( 'Turn on Show to make this required.', 'wc-vendors' ),
            'matrix_no_option'   => __( 'Not available', 'wc-vendors' ),
            'repeater_add'       => __( 'Add row', 'wc-vendors' ),
            'repeater_remove'    => __( 'Remove', 'wc-vendors' ),
            /* translators: 1: column label, 2: row number */
            'repeater_cell'      => __( '%1$s, row %2$d', 'wc-vendors' ),
            /* translators: %d: row number */
            'repeater_remove_at' => __( 'Remove row %d', 'wc-vendors' ),
            'action_run'         => __( 'Run', 'wc-vendors' ),
            'action_dirty'       => __( 'Save your changes first.', 'wc-vendors' ),
            'action_failed'      => __( 'The action failed. Try again.', 'wc-vendors' ),
            'health_refresh'     => __( 'Refresh', 'wc-vendors' ),
            'health_empty'       => __( 'No webhook data yet.', 'wc-vendors' ),
            'health_ok'          => __( 'Working', 'wc-vendors' ),
            'health_fail'        => __( 'Failing', 'wc-vendors' ),
            'health_idle'        => __( 'No events yet', 'wc-vendors' ),
            /* translators: %s: date and time */
            'health_success'     => __( 'Last success: %s', 'wc-vendors' ),
            /* translators: %s: date and time */
            'health_failure'     => __( 'Last failure: %s', 'wc-vendors' ),
            'health_never'       => __( 'never', 'wc-vendors' ),
            'emails_failed'      => __( 'The email list could not be loaded.', 'wc-vendors' ),
            'email_save_failed'  => __( 'The email could not be saved. Try again.', 'wc-vendors' ),
            'email_edit'         => __( 'Edit', 'wc-vendors' ),
            'emails_admin'       => __( 'To the marketplace admin', 'wc-vendors' ),
            /* translators: %s: vendor name, plural */
            'emails_vendor'      => sprintf( __( 'To %s', 'wc-vendors' ), wcv_get_vendor_name( false, false ) ),
            'emails_customer'    => __( 'To customers', 'wc-vendors' ),
            'emails_legacy'      => __( 'Legacy', 'wc-vendors' ),
            'locked'             => __( 'Locked', 'wc-vendors' ),
            'locked_includes'    => __( 'What you get', 'wc-vendors' ),
            /* translators: %s: current settings page name */
            'sections'           => __( 'Sections: %s', 'wc-vendors' ),
            'opens_new_tab'      => __( '(opens in a new tab)', 'wc-vendors' ),
        );
    }
}

new WCV_Settings_App();
