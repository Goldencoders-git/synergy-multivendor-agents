<?php
/**
 * Representative role lifecycle (Phase 4.1).
 *
 * Owns ONE thing: registering the 'representative' role and the agent/view
 * capabilities — activation-time and upgrade-time, instead of on every
 * request (the pre-4.1 behavior ran this in SMA\Plugin::__construct()).
 *
 * Compatibility rules (P4.1 spec, honored exactly):
 *  - The ORIGINAL guard is preserved: if the WP_Roles class exists and the
 *    global $wp_roles is not yet populated, instantiate it (same as the
 *    legacy user_roles() body).
 *  - The role is created ONLY when missing, with the exact legacy cap list.
 *    add_role() on an existing role would be a harmless no-op in WordPress,
 *    but we skip the call explicitly so a customized role definition can
 *    never be touched.
 *  - add_cap() calls are ADDITIVE only: synergyAgent + the six
 *    synergy_view_* capabilities on representative and administrator.
 *    Nothing is ever removed or overwritten — a site administrator's
 *    customized capability set survives every upgrade.
 *  - Idempotency: a versioned marker option
 *    (self::VERSION_OPTION = 'sma_roles_registered_version') records the
 *    SYNERGY_REPRESENTATIVE_VERSION the registration went through. When the
 *    marker already matches the current version, register() does nothing —
 *    the per-request cost of the init-hook repair path is a single
 *    get_option().
 *  - Upgrades on existing installations: a version bump (or a pre-existing
 *    install without the marker) makes the next register() run the full
 *    additive pass, creating any missing role and adding any missing cap.
 *    Permissions are never changed beyond the additive legacy set.
 *
 * @package SMA\Core\Identity
 */

namespace SMA\Core\Identity;

use WP_Roles;

final class Roles {

    /**
     * The role this plugin manages.
     */
    const ROLE_ID = 'representative';

    /**
     * Display name used when CREATING the role (legacy value retained).
     */
    const ROLE_NAME = 'Representative';

    /**
     * Versioned migration marker option. Value = SYNERGY_REPRESENTATIVE_VERSION.
     */
    const VERSION_OPTION = 'sma_roles_registered_version';

    /**
     * The exact capability list the legacy add_role() call granted at role
     * creation, in the original order.
     *
     * @return string[]
     */
    public static function creation_caps() {
        return [
            'read'                 => true,
            'publish_posts'        => true,
            'edit_posts'           => true,
            'edit_published_posts' => true,
            'upload_files'         => true,
            'read_product'         => true,
        ];
    }

    /**
     * The additive capability set the legacy body granted via add_cap() to
     * BOTH 'representative' and 'administrator' — the six synergy_view_*
     * caps, in the original order. (The legacy body granted 'synergyAgent'
     * in a separate, preceding add_cap() call; this method lists ONLY the
     * loop body's caps so the registration sequence is call-for-call
     * identical to the pre-4.1 behavior.)
     *
     * @return string[]
     */
    public static function additive_caps() {
        return [
            'synergy_view_sales_overview',
            'synergy_view_sales_report_chart',
            'synergy_view_announcement',
            'synergy_view_order_report',
            'synergy_view_review_reports',
            'synergy_view_product_status_report',
        ];
    }

    /**
     * Register/repair the representative role and capabilities.
     *
     * Idempotent and safe to call from any lifecycle hook (activation,
     * init-driven upgrade repair, or legacy call sites such as
     * SMA\Plugin::user_roles()).
     *
     * @param string|null $version Version to stamp. Defaults to the
     *                             SYNERGY_REPRESENTATIVE_VERSION constant.
     * @return bool True when registration work was performed; false when the
     *              marker shows this version is already fully registered.
     */
    public static function register( $version = null ) {
        if ( $version === null ) {
            $version = self::current_version();
        }

        // Cheap idempotency gate FIRST: normal per-request cost is exactly
        // one get_option (used by the init-time upgrade-repair hook).
        if ( function_exists( 'get_option' ) && get_option( self::VERSION_OPTION ) === $version ) {
            return false;
        }

        // PRESERVED original guard: seed the global $wp_roles if needed.
        global $wp_roles;

        if ( class_exists( 'WP_Roles' ) && ! isset( $wp_roles ) ) {
            $wp_roles = new WP_Roles(); // @codingStandardsIgnoreLine
        }

        // Role creation: ONLY when the role is missing. A site that already
        // customized the role keeps its definition untouched.
        if ( null === self::existing_role( $wp_roles ) && function_exists( 'add_role' ) ) {
            add_role( self::ROLE_ID, self::ROLE_NAME, self::creation_caps() ); // @codingStandardsIgnoreLine
        }

        // Additive capability grant — identical calls to the legacy body.
        // add_cap() only ADDS; it never removes or resets existing caps.
        foreach ( self::role_targets() as $role_id ) {
            $wp_roles->add_cap( $role_id, 'synergyAgent' );
            foreach ( self::additive_caps() as $capability ) {
                $wp_roles->add_cap( $role_id, $capability );
            }
        }

        // Versioned marker: repairs on future upgrades ride on this compare.
        if ( function_exists( 'update_option' ) ) {
            update_option( self::VERSION_OPTION, $version, false );
        }

        return true;
    }

    /**
     * Resolve the version stamp (SYNERGY_REPRESENTATIVE_VERSION, or a stable
     * fallback outside WordPress).
     *
     * @return string
     */
    public static function current_version() {
        return defined( 'SYNERGY_REPRESENTATIVE_VERSION' ) ? SYNERGY_REPRESENTATIVE_VERSION : '1.0.0';
    }

    /**
     * Look up the existing representative role without creating anything.
     *
     * @param \WP_Roles|null $wp_roles Global roles object (may be null).
     * @return object|false|null WP_Role object, false or null when absent.
     */
    private static function existing_role( $wp_roles ) {
        if ( function_exists( 'get_role' ) ) {
            return get_role( self::ROLE_ID );
        }
        if ( $wp_roles !== null && method_exists( $wp_roles, 'get_role' ) ) {
            return $wp_roles->get_role( self::ROLE_ID );
        }

        return null;
    }

    /**
     * Roles that receive the additive capability set (same two roles as the
     * legacy body).
     *
     * @return string[]
     */
    private static function role_targets() {
        return [ self::ROLE_ID, 'administrator' ];
    }
}
