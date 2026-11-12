<?php
/**
 * Recorded roles-capability WordPress simulation for the Phase 4.1 role
 * lifecycle suite (tests/unit/run-core-roles.php).
 *
 * Contract (same rules as tests/bootstrap-wp-stubs.php): global-namespace
 * functions, function_exists-guarded, CLI harness only. Records:
 *  - option reads/writes (option map),
 *  - role creations and capability grants (add_role / WP_Roles::add_cap
 *    events, in exact order).
 *
 * The role store shape mirrors wp_roles: role id => ['name' => string,
 * 'capabilities' => array<cap, true|mixed>]. Tests may mutate the map
 * directly to simulate a site administrator's manual capability
 * customization before an upgrade pass.
 *
 * @package SMA\Tests
 */

if ( ! isset( $GLOBALS['sma_role_options'] ) ) {
    $GLOBALS['sma_role_options'] = [ 'sma_roles_registered_version' => false ];
}

if ( ! isset( $GLOBALS['sma_role_events'] ) ) {
    $GLOBALS['sma_role_events'] = [];
}

if ( ! isset( $GLOBALS['sma_role_map'] ) ) {
    $GLOBALS['sma_role_map'] = [];
}

if ( ! function_exists( 'get_option' ) ) {
    function get_option( $name, $default = false ) {
        if ( array_key_exists( $name, $GLOBALS['sma_role_options'] ) ) {
            return $GLOBALS['sma_role_options'][ $name ];
        }

        return $default;
    }
}

if ( ! function_exists( 'update_option' ) ) {
    function update_option( $name, $value, $autoload = null ) {
        $GLOBALS['sma_role_options'][ $name ] = $value;

        return true;
    }
}

if ( ! function_exists( 'delete_option' ) ) {
    function delete_option( $name ) {
        unset( $GLOBALS['sma_role_options'][ $name ] );

        return true;
    }
}

if ( ! function_exists( 'add_role' ) ) {
    function add_role( $role, $display_name, $capabilities = [] ) {
        if ( isset( $GLOBALS['sma_role_map'][ $role ] ) ) {
            // WordPress: add_role on an existing role is a no-op.
            return null;
        }
        $GLOBALS['sma_role_map'][ $role ] = [
            'name'         => $display_name,
            'capabilities' => $capabilities,
        ];
        $GLOBALS['sma_role_events'][] = [
            'kind' => 'add_role',
            'role' => $role,
            'name' => $display_name,
        ];

        return true;
    }
}

if ( ! function_exists( 'get_role' ) ) {
    function get_role( $role ) {
        if ( ! isset( $GLOBALS['sma_role_map'][ $role ] ) ) {
            return null;
        }

        return (object) [
            'name'         => $GLOBALS['sma_role_map'][ $role ]['name'],
            'capabilities' => $GLOBALS['sma_role_map'][ $role ]['capabilities'],
        ];
    }
}

if ( ! class_exists( 'WP_Roles', false ) ) {
    /**
     * Recording WP_Roles stand-in (the WP_Roles methods
     * Roles::register() relies on are only add_cap and friends).
     */
    class WP_Roles {

        /**
         * @var array Legacy options property WP core keeps on this class.
         */
        public $use_db = true;
        public $roles = [];

        public function add_cap( $role, $cap, $grant = true ) {
            if ( ! isset( $GLOBALS['sma_role_map'][ $role ] ) ) {
                // WordPress quietly ignores add_cap() on a missing role.
                return;
            }
            $GLOBALS['sma_role_map'][ $role ]['capabilities'][ $cap ] = $grant;
            $GLOBALS['sma_role_events'][] = [
                'kind' => 'add_cap',
                'role' => $role,
                'cap'  => $cap,
            ];
        }

        public function get_role( $role ) {
            return get_role( $role );
        }

        public function get_names() {
            $names = [];
            foreach ( $GLOBALS['sma_role_map'] as $role => $data ) {
                $names[ $role ] = $data['name'];
            }

            return $names;
        }
    }
}
