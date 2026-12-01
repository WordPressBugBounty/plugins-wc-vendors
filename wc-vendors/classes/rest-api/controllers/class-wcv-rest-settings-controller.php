<?php
/**
 * Settings registry controller for the public `wcvendors/v1` REST API.
 *
 * @package WCVendors/RestApi
 * @since   2.7.4
 */

use WCVendors\Settings\Email_Directory;
use WCVendors\Settings\Registry;
use WCVendors\Settings\Save;
use WCVendors\Settings\Storage;

defined( 'ABSPATH' ) || exit;

/**
 * Class WCV_REST_Settings_Controller.
 */
class WCV_REST_Settings_Controller extends WCV_REST_Controller {

    /**
     * Route base.
     *
     * @var string
     */
    protected $rest_base = 'settings';

    /**
     * Returned by the save route and the email toggle route when a required value is missing.
     */
    const ERROR_MISSING_PARAM = 'wcv_settings_missing_param';

    /**
     * Returned by the actions route when no handler has the action id.
     */
    const ERROR_ACTION_NOT_FOUND = 'wcv_settings_action_not_found';

    /**
     * Returned by the actions route when a handler returns an unusable result.
     */
    const ERROR_ACTION_INVALID_RESULT = 'wcv_settings_action_invalid_result';

    /**
     * Returned by the email toggle route when the id is not in the email directory.
     */
    const ERROR_EMAIL_NOT_FOUND = 'wcv_settings_email_not_found';

    /**
     * Transient that holds the cached schema and its key.
     */
    const SCHEMA_CACHE = 'wcv_settings_schema';

    /**
     * Register the routes for this controller.
     */
    public function register_routes() {
        $permission = array( $this, 'permissions_check' );

        register_rest_route(
            $this->namespace,
            '/' . $this->rest_base . '/schema',
            array(
                array(
                    'methods'             => WP_REST_Server::READABLE,
                    'callback'            => array( $this, 'get_registry_schema' ),
                    'permission_callback' => $permission,
                ),
            )
        );

        register_rest_route(
            $this->namespace,
            '/' . $this->rest_base . '/values',
            array(
                array(
                    'methods'             => WP_REST_Server::READABLE,
                    'callback'            => array( $this, 'get_values' ),
                    'permission_callback' => $permission,
                    'args'                => array(
                        'page' => array(
                            'description'       => __( 'Settings page id. Leave empty for every page.', 'wc-vendors' ),
                            'type'              => 'string',
                            'sanitize_callback' => 'sanitize_key',
                            'validate_callback' => array( $this, 'validate_page' ),
                        ),
                    ),
                ),
                array(
                    'methods'             => WP_REST_Server::EDITABLE,
                    'callback'            => array( $this, 'save_values' ),
                    'permission_callback' => $permission,
                    'args'                => array(
                        // Not `required`: core checks required args before the
                        // permission callback, which would turn a non-owner 403 into a 400.
                        'page'   => array(
                            'description'       => __( 'Settings page id.', 'wc-vendors' ),
                            'type'              => 'string',
                            'sanitize_callback' => 'sanitize_key',
                            'validate_callback' => array( $this, 'validate_page' ),
                        ),
                        'values' => array(
                            'description' => __( 'UI values keyed by field id.', 'wc-vendors' ),
                            'type'        => 'object',
                        ),
                    ),
                ),
                'schema' => array( $this, 'get_public_item_schema' ),
            )
        );

        register_rest_route(
            $this->namespace,
            '/' . $this->rest_base . '/emails',
            array(
                array(
                    'methods'             => WP_REST_Server::READABLE,
                    'callback'            => array( $this, 'get_emails' ),
                    'permission_callback' => $permission,
                ),
            )
        );

        register_rest_route(
            $this->namespace,
            '/' . $this->rest_base . '/emails/(?P<id>[a-z0-9_-]+)',
            array(
                array(
                    'methods'             => WP_REST_Server::EDITABLE,
                    'callback'            => array( $this, 'update_email' ),
                    'permission_callback' => $permission,
                    'args'                => array(
                        // Not `required`, so a non-owner still gets 403.
                        'enabled' => array(
                            'description' => __( 'Whether the email is sent.', 'wc-vendors' ),
                            'type'        => 'boolean',
                        ),
                    ),
                ),
            )
        );

        register_rest_route(
            $this->namespace,
            '/' . $this->rest_base . '/actions/(?P<action>[a-z0-9_-]+)',
            array(
                array(
                    'methods'             => WP_REST_Server::CREATABLE,
                    'callback'            => array( $this, 'run_action' ),
                    'permission_callback' => $permission,
                ),
            )
        );
    }

    /**
     * Owner only. No rate limiter on the settings routes.
     *
     * @param WP_REST_Request $request Full details about the request.
     * @return true|WP_Error
     */
    public function permissions_check( $request ) {
        if ( $this->permissions()->is_owner() ) {
            return true;
        }

        return $this->error(
            self::ERROR_FORBIDDEN,
            __( 'You are not allowed to access this resource.', 'wc-vendors' ),
            rest_authorization_required_code()
        );
    }

    /**
     * Check that a page id exists in the registry.
     *
     * @param string $value Page id.
     * @return bool
     */
    public function validate_page( $value ) {
        return is_string( $value ) && isset( Registry::build()->get_pages()[ sanitize_key( $value ) ] );
    }

    /**
     * Get the registry schema.
     *
     * @param WP_REST_Request $request Full details about the request.
     * @return WP_REST_Response
     */
    public function get_registry_schema( $request ) {
        $key    = $this->schema_cache_key();
        $cached = get_transient( self::SCHEMA_CACHE );
        $hit    = is_array( $cached ) && isset( $cached['key'], $cached['schema'] ) && $key === $cached['key'];

        if ( $hit ) {
            $schema = $cached['schema'];
        } else {
            $schema = Registry::build()->get_schema();
            set_transient(
                self::SCHEMA_CACHE,
                array(
                    'key'    => $key,
                    'schema' => $schema,
                ),
                WEEK_IN_SECONDS
            );
        }

        $response = rest_ensure_response( $schema );
        $response->header( 'X-WCV-Settings-Cache', $hit ? 'hit' : 'miss' );

        return $response;
    }

    /**
     * Build the schema cache key from what changes the schema: locale, active plugins, theme, vendor names, store currency and site name.
     *
     * @return string
     */
    protected function schema_cache_key() {
        if ( ! function_exists( 'get_plugin_data' ) ) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }

        $plugins = (array) get_option( 'active_plugins', array() );

        if ( is_multisite() ) {
            $plugins = array_merge( $plugins, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
        }

        $versions = array();

        foreach ( array_unique( $plugins ) as $plugin ) {
            $file                = WP_PLUGIN_DIR . '/' . $plugin;
            $versions[ $plugin ] = is_readable( $file ) ? get_plugin_data( $file, false, false )['Version'] : '';
        }

        ksort( $versions );

        return md5(
            wp_json_encode(
                array(
                    determine_locale(),
                    WCV_VERSION,
                    $versions,
                    get_stylesheet(),
                    wcv_get_vendor_name(),
                    wcv_get_vendor_name( false ),
                    get_woocommerce_currency(),
                    get_bloginfo( 'name' ),
                )
            )
        );
    }

    /**
     * Get the current values of one page, or of every page.
     *
     * A field whose storage fails reads as null and its error goes in `errors`,
     * so one broken field does not hide the rest.
     *
     * @param WP_REST_Request $request Full details about the request.
     * @return WP_REST_Response
     */
    public function get_values( $request ) {
        return rest_ensure_response( $this->read_page( (string) $request->get_param( 'page' ) ) );
    }

    /**
     * Save the sent values of one page, then return the fresh page values.
     *
     * A failed save returns 400 with `data.errors` keyed by field id and writes nothing.
     *
     * @param WP_REST_Request $request Full details about the request.
     * @return WP_REST_Response|WP_Error
     */
    public function save_values( $request ) {
        $page   = (string) $request->get_param( 'page' );
        $values = $request->get_param( 'values' );

        if ( '' === $page || ! is_array( $values ) ) {
            return $this->error(
                self::ERROR_MISSING_PARAM,
                __( 'A settings save needs a page id and a values object.', 'wc-vendors' )
            );
        }

        $result = Save::save( $page, $values );

        if ( is_wp_error( $result ) ) {
            return $result;
        }

        $body            = $this->read_page( $page );
        $body['skipped'] = $result['skipped'];
        $body['forced']  = (object) $result['forced'];
        $body['flushed'] = $result['flushed'];

        return rest_ensure_response( $body );
    }

    /**
     * Read the values of one page, or of every page.
     *
     * @param string $page Page id, or empty for every page.
     * @return array Keys `values` and `errors`, both keyed by field id.
     */
    protected function read_page( $page ) {
        $values = array();
        $errors = array();

        foreach ( Registry::build()->get_fields( $page ) as $id => $field ) {
            $value = Storage::read( $field );

            if ( is_wp_error( $value ) ) {
                $errors[ $id ] = $value->get_error_code();
                $value         = null;
            }

            $values[ $id ] = $value;
        }

        return array(
            'values' => (object) $values,
            'errors' => (object) $errors,
        );
    }

    /**
     * Run one registered settings action.
     *
     * @param WP_REST_Request $request Full details about the request.
     * @return WP_REST_Response|WP_Error
     */
    public function run_action( $request ) {
        $handler = Registry::build()->get_action( (string) $request->get_param( 'action' ) );

        if ( null === $handler ) {
            return $this->error(
                self::ERROR_ACTION_NOT_FOUND,
                __( 'This settings action does not exist.', 'wc-vendors' ),
                404
            );
        }

        $result = call_user_func( $handler, $request );

        if ( is_wp_error( $result ) ) {
            $data = $result->get_error_data();

            if ( ! is_array( $data ) || ! isset( $data['status'] ) ) {
                $result->add_data( array_merge( is_array( $data ) ? $data : array(), array( 'status' => 400 ) ) );
            }

            return $result;
        }

        if ( ! is_array( $result ) || ! isset( $result['message'] ) || ! is_string( $result['message'] ) ) {
            return $this->error(
                self::ERROR_ACTION_INVALID_RESULT,
                __( 'The settings action returned an invalid result.', 'wc-vendors' ),
                500
            );
        }

        return rest_ensure_response(
            array(
                'message' => $result['message'],
                'value'   => isset( $result['value'] ) ? $result['value'] : null,
            )
        );
    }

    /**
     * List the WC Vendors family emails, grouped by recipient.
     *
     * @param WP_REST_Request $request Full details about the request.
     * @return WP_REST_Response
     */
    public function get_emails( $request ) {
        return rest_ensure_response( array( 'emails' => Email_Directory::rows() ) );
    }

    /**
     * Turn one family email on or off, then return its fresh row.
     *
     * @param WP_REST_Request $request Full details about the request.
     * @return WP_REST_Response|WP_Error
     */
    public function update_email( $request ) {
        if ( null === $request->get_param( 'enabled' ) ) {
            return $this->error(
                self::ERROR_MISSING_PARAM,
                __( 'An email update needs an enabled value.', 'wc-vendors' )
            );
        }

        $row = Email_Directory::set_enabled( (string) $request->get_param( 'id' ), (bool) $request->get_param( 'enabled' ) );

        if ( null === $row ) {
            return $this->error(
                self::ERROR_EMAIL_NOT_FOUND,
                __( 'This email is not in the WC Vendors email directory.', 'wc-vendors' ),
                404
            );
        }

        return rest_ensure_response( $row );
    }

    /**
     * Get the values payload schema.
     *
     * @return array
     */
    public function get_item_schema() {
        return array(
            '$schema'    => 'http://json-schema.org/draft-04/schema#',
            'title'      => 'wcv_settings_values',
            'type'       => 'object',
            'properties' => array(
                'values'  => array(
                    'description' => __( 'Field values keyed by field id.', 'wc-vendors' ),
                    'type'        => 'object',
                    'context'     => array( 'view', 'edit' ),
                    'readonly'    => true,
                ),
                'errors'  => array(
                    'description' => __( 'Error codes keyed by field id, for fields that could not be read.', 'wc-vendors' ),
                    'type'        => 'object',
                    'context'     => array( 'view', 'edit' ),
                    'readonly'    => true,
                ),
                'skipped' => array(
                    'description' => __( 'Ids of sent fields that show_if hid, so they were not written. Save only.', 'wc-vendors' ),
                    'type'        => 'array',
                    'items'       => array( 'type' => 'string' ),
                    'context'     => array( 'edit' ),
                    'readonly'    => true,
                ),
                'forced'  => array(
                    'description' => __( 'UI values the save set on its own, keyed by field id. Save only.', 'wc-vendors' ),
                    'type'        => 'object',
                    'context'     => array( 'edit' ),
                    'readonly'    => true,
                ),
                'flushed' => array(
                    'description' => __( 'Whether the save cleared the rewrite rules. Save only.', 'wc-vendors' ),
                    'type'        => 'boolean',
                    'context'     => array( 'edit' ),
                    'readonly'    => true,
                ),
            ),
        );
    }
}
