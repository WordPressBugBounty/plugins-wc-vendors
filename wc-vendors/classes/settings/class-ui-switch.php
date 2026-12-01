<?php
/**
 * Decide whether the old PHP settings screen renders.
 *
 * @package WCVendors/Settings
 * @since   2.7.4
 */

namespace WCVendors\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Class UI_Switch.
 */
class UI_Switch {

    /**
     * Default when the constant is not defined. The new UI is on.
     */
    const DEFAULT_LEGACY = false;

    /**
     * Whether the old settings screen renders. `WCV_LEGACY_SETTINGS_UI` overrides the default.
     *
     * @return bool
     */
    public static function is_legacy() {
        // The new UI needs the REST routes.
        if ( defined( 'WCV_DISABLE_REST_API' ) && constant( 'WCV_DISABLE_REST_API' ) ) {
            return true;
        }

        if ( defined( 'WCV_LEGACY_SETTINGS_UI' ) ) {
            return (bool) constant( 'WCV_LEGACY_SETTINGS_UI' );
        }

        return self::DEFAULT_LEGACY;
    }
}
