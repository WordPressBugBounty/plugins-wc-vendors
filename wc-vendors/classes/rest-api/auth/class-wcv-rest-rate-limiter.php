<?php
/**
 * Rate limiter for `wcvendors/v1`.
 *
 * Stores one expiring transient per fixed window. Authenticated requests key on
 * the vendor or owner plus route; the open endpoint keys on IP (IPv6: the /64)
 * plus route with a lower limit.
 *
 * @package WCVendors/RestApi
 * @since   2.7.3
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class WCV_REST_Rate_Limiter.
 */
class WCV_REST_Rate_Limiter {

    /**
     * Window length in seconds.
     *
     * @var int
     */
    protected $window;

    /**
     * Request budget for an authenticated key within one window.
     *
     * @var int
     */
    protected $auth_limit;

    /**
     * Request budget for an open (per IP, IPv6: per /64) key within one window.
     *
     * @var int
     */
    protected $open_limit;

    /**
     * Constructor.
     *
     * @param int $window     Window length in seconds. Default 60.
     * @param int $auth_limit Authenticated budget per window. Default 100.
     * @param int $open_limit Open (per IP, IPv6: per /64) budget per window. Default 20.
     */
    public function __construct( $window = 60, $auth_limit = 100, $open_limit = 20 ) {
        $this->window     = (int) $window;
        $this->auth_limit = (int) $auth_limit;
        $this->open_limit = (int) $open_limit;
    }

    /**
     * Is rate limiting active for this request.
     *
     * Disabled on local and development environments, as the old abstract did.
     * A test can force it on with the `wcv_rest_rate_limiting_enabled` filter.
     *
     * @return bool
     */
    public function is_enabled() {
        $env     = wp_get_environment_type();
        $enabled = ! in_array( $env, array( 'local', 'development' ), true );

        /**
         * Filter whether the REST rate limiter is active.
         *
         * @since 2.7.3
         *
         * @param bool $enabled Whether the limiter runs.
         */
        return (bool) apply_filters( 'wcv_rest_rate_limiting_enabled', $enabled );
    }

    /**
     * Check an authenticated request against the budget.
     *
     * @param string $route     The route being requested.
     * @param int    $actor_id  Vendor or owner user ID.
     * @return true|WP_Error True when within budget, WP_Error 429 otherwise.
     */
    public function check_authenticated( $route, $actor_id ) {
        $key = 'auth_' . md5( (int) $actor_id . '|' . $route );

        return $this->consume( $key, $this->auth_limit );
    }

    /**
     * Check an open (unauthenticated) request against the lower per-IP (IPv6: per /64) budget.
     *
     * @param string $route The route being requested.
     * @return true|WP_Error True when within budget, WP_Error 429 otherwise.
     */
    public function check_open( $route ) {
        $key = 'open_' . md5( $this->get_ip() . '|' . $route );

        return $this->consume( $key, $this->open_limit );
    }

    /**
     * Consume one unit from a window and report whether the caller is over.
     *
     * @param string $key   Bare key (a transient prefix is added).
     * @param int    $limit Budget for the window.
     * @return true|WP_Error
     */
    protected function consume( $key, $limit ) {
        if ( ! $this->is_enabled() ) {
            return true;
        }

        $transient = 'wcv_rl_' . $key;
        $now       = time();
        $window    = get_transient( $transient );

        // Start a fresh fixed window when none is open or the current one expired.
        if ( ! is_array( $window ) || ! isset( $window['count'], $window['reset'] ) || $window['reset'] <= $now ) {
            $window = array(
                'count' => 0,
                'reset' => $now + $this->window,
            );
        }

        // Over budget: reject without another write, so a flood does not keep updating the row.
        if ( (int) $window['count'] >= $limit ) {
            return new WP_Error(
                WCV_REST_Controller::ERROR_RATE_LIMITED,
                __( 'Too many requests. Please try again later.', 'wc-vendors' ),
                array( 'status' => 429 )
            );
        }

        ++$window['count'];

        // Pin the expiry to the window start, not to each request, so the window
        // is truly fixed: the counter clears itself when the window ends and never
        // accumulates across windows under sustained traffic.
        $ttl = max( 1, $window['reset'] - $now );
        set_transient( $transient, $window, $ttl );

        return true;
    }

    /**
     * Get the caller key: the IPv4 address or the IPv6 /64 prefix.
     *
     * @return string
     */
    protected function get_ip() {
        if ( ! isset( $_SERVER['REMOTE_ADDR'] ) ) {
            return 'unknown';
        }

        $ip = filter_var( wp_unslash( $_SERVER['REMOTE_ADDR'] ), FILTER_VALIDATE_IP );

        if ( ! $ip ) {
            return 'invalid';
        }

        if ( filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) ) {
            return (string) $ip;
        }

        $bin = inet_pton( $ip );

        // IPv4-mapped IPv6 (::ffff:a.b.c.d) keys on the IPv4 address.
        if ( substr( $bin, 0, 12 ) === str_repeat( "\0", 10 ) . "\xff\xff" ) {
            return (string) inet_ntop( substr( $bin, 12, 4 ) );
        }

        // Other IPv6 addresses share one budget per /64 prefix.
        return (string) inet_ntop( substr( $bin, 0, 8 ) . str_repeat( "\0", 8 ) );
    }
}
