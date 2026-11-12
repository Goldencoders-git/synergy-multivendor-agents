<?php
/**
 * Recorded WordPress identity/access simulation for the Phase 4.2 identity
 * suite (tests/unit/run-core-identity.php support file).
 *
 * Must be required BEFORE tests/unit/support/kernel-boot-stubs.php in a
 * runner: the function_exists guards mean the FIRST definition of each
 * function wins, and this file's versions are the controllable ones
 * (current user, capability map, nonces, posts).
 *
 * Simulation model:
 *  - $GLOBALS['sma_id_users'][id]   => ['roles'=>[], 'allcaps'=>[]]
 *  - $GLOBALS['sma_id_current']     => current user id (0 = anonymous)
 *  - $GLOBALS['sma_id_nonce_ok'][$action] => [token, ...] valid nonces
 *  - $GLOBALS['sma_id_posts'][$id]  => ['post_type','post_author']
 *  - $GLOBALS['sma_id_postmeta'][$id] => meta map
 * Helpers: sma_id_reset_world(), sma_id_set_user(), sma_id_grant_nonce().
 *
 * Rules (same contract as tests/bootstrap-wp-stubs.php): global-namespace,
 * function_exists-guarded, CLI harness only.
 *
 * @package SMA\Tests
 */

if ( ! function_exists( 'sma_id_reset_world' ) ) {
    function sma_id_reset_world() {
        $GLOBALS['sma_id_users']     = [];
        $GLOBALS['sma_id_current']   = 0;
        $GLOBALS['sma_id_nonce_ok']  = [];
        $GLOBALS['sma_id_posts']     = [];
        $GLOBALS['sma_id_postmeta']  = [];
    }
}

if ( ! function_exists( 'sma_id_set_user' ) ) {
    function sma_id_set_user( $id, array $allcaps = [], array $roles = [] ) {
        $GLOBALS['sma_id_users'][ $id ]  = [ 'roles' => $roles, 'allcaps' => $allcaps ];
        $GLOBALS['sma_id_current']       = $id;

        return (object) [
            'ID'      => $id,
            'roles'   => $roles,
            'allcaps' => $allcaps,
        ];
    }
}

if ( ! function_exists( 'sma_id_grant_nonce' ) ) {
    function sma_id_grant_nonce( $action, $token ) {
        $GLOBALS['sma_id_nonce_ok'][ $action ][] = $token;
    }
}

if ( ! function_exists( 'get_current_user_id' ) ) {
    function get_current_user_id() {
        return isset( $GLOBALS['sma_id_current'] ) ? (int) $GLOBALS['sma_id_current'] : 0;
    }
}

if ( ! function_exists( 'wp_get_current_user' ) ) {
    function wp_get_current_user() {
        $id = get_current_user_id();
        if ( $id > 0 && isset( $GLOBALS['sma_id_users'][ $id ] ) ) {
            $u = $GLOBALS['sma_id_users'][ $id ];

            return (object) [
                'ID'      => $id,
                'roles'   => $u['roles'],
                'allcaps' => $u['allcaps'],
            ];
        }

        return (object) [ 'ID' => 0, 'roles' => [], 'allcaps' => [] ];
    }
}

if ( ! function_exists( 'is_user_logged_in' ) ) {
    function is_user_logged_in() {
        return get_current_user_id() > 0;
    }
}

if ( ! function_exists( 'current_user_can' ) ) {
    function current_user_can( $capability ) {
        if ( ! is_string( $capability ) || $capability === '' ) {
            return false; // fail closed like WP evaluates blank caps
        }
        $u = wp_get_current_user();

        return ! empty( $u->allcaps[ $capability ] );
    }
}

if ( ! function_exists( 'user_can' ) ) {
    function user_can( $user, $capability ) {
        if ( is_object( $user ) && ! empty( $user->allcaps[ $capability ] ) ) {
            return true;
        }

        return current_user_can( $capability );
    }
}

if ( ! function_exists( 'wp_verify_nonce' ) ) {
    function wp_verify_nonce( $nonce, $action ) {
        $action = (string) $action;
        if ( ! isset( $GLOBALS['sma_id_nonce_ok'][ $action ] ) ) {
            return false;
        }

        return in_array( (string) $nonce, $GLOBALS['sma_id_nonce_ok'][ $action ], true ) ? 1 : false;
    }
}

if ( ! function_exists( 'get_post' ) ) {
    function get_post( $id ) {
        $id = (int) $id;
        if ( $id < 1 || ! isset( $GLOBALS['sma_id_posts'][ $id ] ) ) {
            return null;
        }
        $p = $GLOBALS['sma_id_posts'][ $id ];

        return (object) [
            'ID'                         => $id,
            'post_type'                  => $p['post_type'],
            'post_author'                => $p['post_author'],
            'post_status'                => isset( $p['post_status'] ) ? $p['post_status'] : 'publish',
        ];
    }
}

if ( ! function_exists( 'get_post_meta' ) ) {
    function get_post_meta( $id, $key = '', $single = false ) {
        $id = (int) $id;
        if ( ! isset( $GLOBALS['sma_id_postmeta'][ $id ] ) ) {
            return '';
        }
        if ( $key === '' ) {
            return $GLOBALS['sma_id_postmeta'][ $id ];
        }

        return isset( $GLOBALS['sma_id_postmeta'][ $id ][ $key ] )
            ? $GLOBALS['sma_id_postmeta'][ $id ][ $key ] : '';
    }
}

if ( ! class_exists( 'WP_Error', false ) ) {
    /**
     * Minimal WP_Error stand-in (mirrors the codes/statuses the REST
     * permission callbacks return; enough for require_admin regression).
     */
    class WP_Error {

        public $code;
        public $message;
        public $data;

        public function __construct( $code = '', $message = '', $data = [] ) {
            $this->code    = $code;
            $this->message = $message;
            $this->data    = $data;
        }

        public function get_error_code() {
            return $this->code;
        }

        public function get_error_message() {
            return $this->message;
        }

        public function get_error_data() {
            return $this->data;
        }
    }
}

// Fresh simulation world for whoever includes this file.
sma_id_reset_world();
