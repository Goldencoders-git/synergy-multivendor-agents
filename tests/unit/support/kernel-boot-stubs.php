<?php
/**
 * Recorded WP environment surface for the Phase 4.1 kernel BOOT-REGRESSION
 * harness (tests/unit support file).
 *
 * Scope: enough of the WordPress surface to construct the REAL SMA\Plugin
 * (constants, includes(), load_hooks(), the nine kernel services,
 * activate()) outside WordPress and observe everything observable:
 *  - every add_action/add_filter/add_shortcode callback registration,
 *  - the option store,
 *  - the role store (add_role / WP_Roles::add_cap events).
 *
 * Rules (same contract as tests/bootstrap-wp-stubs.php):
 *  - global-namespace functions so unqualified WP calls in src/ resolve;
 *  - every definition guarded with function_exists (a real WP wins);
 *  - CLI harness only — never include in a live WordPress request;
 *  - records live in $GLOBALS so tests may assert on them.
 *
 * @package SMA\Tests
 */

if ( ! defined( 'ABSPATH' ) ) {
    define( 'ABSPATH', 'sma-test-argspath/' );
}

if ( ! isset( $GLOBALS['sma_boot_hooks'] ) ) {
    $GLOBALS['sma_boot_hooks'] = [];
}

if ( ! isset( $GLOBALS['sma_boot_options'] ) ) {
    $GLOBALS['sma_boot_options'] = [];
}

if ( ! isset( $GLOBALS['sma_boot_role_events'] ) ) {
    // Each event: ['kind' => 'add_role'|'add_cap', ...details].
    $GLOBALS['sma_boot_role_events'] = [];
}

if ( ! isset( $GLOBALS['sma_boot_role_map'] ) ) {
    // Simulated wp_roles role store: role id => ['name'=>..., 'capabilities'=>[]].
    $GLOBALS['sma_boot_role_map'] = [
        'administrator' => [
            'name'         => 'Administrator',
            'capabilities' => [ 'manage_options' => true ],
        ],
    ];
}

if ( ! function_exists( 'sma_boot_records_hook' ) ) {
    /**
     * Record one hook registration event.
     */
    function sma_boot_records_hook( $type, $tag, $callback, $priority ) {
        $method = '';
        if ( is_array( $callback ) && is_object( $callback[0] ) ) {
            $method = get_class( $callback[0] ) . '::' . $callback[1];
        } elseif ( is_string( $callback ) ) {
            $method = $callback;
        }
        $GLOBALS['sma_boot_hooks'][] = [
            'type'     => $type,
            'tag'      => $tag,
            'callback' => $method,
            'priority' => $priority,
        ];

        return true;
    }
}

if ( ! function_exists( 'add_action' ) ) {
    function add_action( $tag, $callback, $priority = 10, $accepted_args = 1 ) {
        return sma_boot_records_hook( 'action', $tag, $callback, $priority );
    }
}

if ( ! function_exists( 'add_filter' ) ) {
    function add_filter( $tag, $callback, $priority = 10, $accepted_args = 1 ) {
        return sma_boot_records_hook( 'filter', $tag, $callback, $priority );
    }
}

if ( ! function_exists( 'add_shortcode' ) ) {
    function add_shortcode( $tag, $callback ) {
        return sma_boot_records_hook( 'shortcode', $tag, $callback, 10 );
    }
}

if ( ! function_exists( 'apply_filters' ) ) {
    function apply_filters( $tag, $value ) {
        return $value; // phpcs:ignore WordPress.NamingConventions -- test stub
    }
}

if ( ! function_exists( 'do_action' ) ) {
    function do_action( $tag, ...$args ) {
        sma_boot_records_hook( 'do', $tag, '', 10 );
    }
}

if ( ! function_exists( '__' ) ) {
    function __( $text, $domain = 'default' ) {
        return $text;
    }
}

if ( ! function_exists( 'esc_html__' ) ) {
    function esc_html__( $text, $domain = 'default' ) {
        return $text;
    }
}

if ( ! function_exists( 'esc_html_e' ) ) {
    function esc_html_e( $text, $domain = 'default' ) {
        echo $text; // phpcs:ignore WordPress.Security.EscapeOutput -- test stub
    }
}

if ( ! function_exists( 'esc_attr_e' ) ) {
    function esc_attr_e( $text, $domain = 'default' ) {
        echo $text; // phpcs:ignore WordPress.Security.EscapeOutput -- test stub
    }
}

if ( ! function_exists( '_doing_it_wrong' ) ) {
    function _doing_it_wrong( $function, $message, $version ) {
        // Deliberately silent — the harness never treats a WP dev warning
        // as a crash; templates are not rendered here.
    }
}

if ( ! function_exists( 'plugins_url' ) ) {
    function plugins_url( $path = '', $file = '' ) {
        return 'http://example.test/wp-content/plugins/test-host' . $path;
    }
}

if ( ! function_exists( 'get_option' ) ) {
    function get_option( $name, $default = false ) {
        if ( array_key_exists( $name, $GLOBALS['sma_boot_options'] ) ) {
            return $GLOBALS['sma_boot_options'][ $name ];
        }

        return $default;
    }
}

if ( ! function_exists( 'update_option' ) ) {
    function update_option( $name, $value, $autoload = null ) {
        $GLOBALS['sma_boot_options'][ $name ] = $value;

        return true;
    }
}

if ( ! function_exists( 'add_option' ) ) {
    function add_option( $name, $value, $deprecated = '', $autoload = null ) {
        if ( ! array_key_exists( $name, $GLOBALS['sma_boot_options'] ) ) {
            $GLOBALS['sma_boot_options'][ $name ] = $value;

            return true;
        }

        return false;
    }
}

if ( ! function_exists( 'get_user_meta' ) ) {
    function get_user_meta( $user_id, $key = '', $single = false ) {
        // Guest by default: the representative-selling switch is off, which
        // mirrors a visitor request (user id 0 has no user meta).
        return '';
    }
}

if ( ! function_exists( 'get_current_user_id' ) ) {
    function get_current_user_id() {
        return 0;
    }
}

if ( ! function_exists( 'get_terms' ) ) {
    function get_terms( $taxonomy, $args = [] ) {
        return [];
    }
}

if ( ! function_exists( 'flush_rewrite_rules' ) ) {
    function flush_rewrite_rules( $hard = true ) {
        $GLOBALS['sma_boot_options']['__flush_rewrite_rules_calls'] = (
            isset( $GLOBALS['sma_boot_options']['__flush_rewrite_rules_calls'] )
                ? $GLOBALS['sma_boot_options']['__flush_rewrite_rules_calls'] : 0
        ) + 1;

        return true;
    }
}

if ( ! function_exists( 'add_role' ) ) {
    function add_role( $role, $display_name, $capabilities = [] ) {
        if ( isset( $GLOBALS['sma_boot_role_map'][ $role ] ) ) {
            // WordPress add_role() is a no-op when the role already exists.
            return null;
        }
        $GLOBALS['sma_boot_role_map'][ $role ] = [
            'name'       => $display_name,
            'capabilities' => $capabilities,
        ];
        $GLOBALS['sma_boot_role_events'][] = [
            'kind' => 'add_role',
            'role' => $role,
            'name' => $display_name,
        ];

        return true;
    }
}

if ( ! function_exists( 'sma_boot_role_caps' ) ) {
    function sma_boot_role_caps( $role ) {
        return isset( $GLOBALS['sma_boot_role_map'][ $role ] )
            ? $GLOBALS['sma_boot_role_map'][ $role ]['capabilities']
            : null;
    }
}

if ( ! class_exists( 'WP_Roles', false ) ) {
    /**
     * Recording WP_Roles stand-in (constructor-guard compatible).
     */
    class WP_Roles {

        public $roles = [];
        public $role_objects = [];
        public $role_names = [];

        public function __construct() {
            // Seed with nothing; the harness role map owns state.
        }

        public function add_cap( $role, $cap, $grant = true ) {
            if ( ! isset( $GLOBALS['sma_boot_role_map'][ $role ] ) ) {
                // WordPress quietly ignores add_cap() on missing roles.
                return;
            }
            $GLOBALS['sma_boot_role_map'][ $role ]['capabilities'][ $cap ] = $grant;
            $GLOBALS['sma_boot_role_events'][] = [
                'kind' => 'add_cap',
                'role' => $role,
                'cap'  => $cap,
            ];
        }

        public function get_role( $role ) {
            if ( ! isset( $GLOBALS['sma_boot_role_map'][ $role ] ) ) {
                return null;
            }

            return (object) [
                'name' => $GLOBALS['sma_boot_role_map'][ $role ]['name'],
                'capabilities' => $GLOBALS['sma_boot_role_map'][ $role ]['capabilities'],
            ];
        }

        public function get_names() {
            $names = [];
            foreach ( $GLOBALS['sma_boot_role_map'] as $role => $data ) {
                $names[ $role ] = $data['name'];
            }

            return $names;
        }
    }
}

if ( ! class_exists( 'WP_List_Table', false ) ) {
    /**
     * Minimal WP_List_Table stand-in. The production list screens construct
     * it with the legacy args array only; nothing else is exercised here.
     */
    class WP_List_Table {

        protected $_args = [];

        public function __construct( $args = [] ) {
            $this->_args = $args;
        }
    }
}

if ( ! function_exists( 'register_activation_hook' ) ) {
    function register_activation_hook( $file, $callback ) {
        return sma_boot_records_hook( 'action', 'activate_' . basename( (string) $file ), $callback, 10 );
    }
}

if ( ! function_exists( 'register_deactivation_hook' ) ) {
    function register_deactivation_hook( $file, $callback ) {
        return sma_boot_records_hook( 'action', 'deactivate_' . basename( (string) $file ), $callback, 10 );
    }
}
