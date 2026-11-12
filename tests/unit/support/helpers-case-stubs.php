<?php
/**
 * Minimal WordPress/WooCommerce function surface for the global helper
 * behavior tests outside WordPress.
 *
 * Global namespace ON PURPOSE: production code in src/functions.php is
 * unnamespaced and resolves unqualified calls through the global function
 * table (same convention as tests/bootstrap-wp-stubs.php). Include this file
 * BEFORE src/functions.php.
 *
 * The stores below are test-controlled:
 *   $GLOBALS['sma_test_options']      option name => value
 *   $GLOBALS['sma_test_user_meta']    user_id => [meta_key => value]
 *   $GLOBALS['sma_test_users']        user_id => object{roles: array, ID}
 *   $GLOBALS['sma_test_permalinks']   post_id => permalink string (or false)
 *   $GLOBALS['sma_test_wc_pages']     page key => URL
 *   $GLOBALS['sma_test_wp_roles']     wp_roles() return value
 *
 * @package SMA\Tests
 */

if ( ! defined( 'SYNERGY_REPRESENTATIVE_INCLUDES' ) ) {
	define( 'SYNERGY_REPRESENTATIVE_INCLUDES', dirname( __DIR__, 3 ) . '/src' );
}

if ( ! function_exists( 'get_option' ) ) {
	function get_option( $name, $default = false ) {
		$value = isset( $GLOBALS['sma_test_options'][ $name ] ) ? $GLOBALS['sma_test_options'][ $name ] : null;
		if ( $value === null && ! array_key_exists( $name, $GLOBALS['sma_test_options'] ) ) {
			return $default;
		}
		return $value;
	}
}

if ( ! function_exists( 'update_option' ) ) {
	function update_option( $name, $value, $autoload = null ) {
		$GLOBALS['sma_test_options'][ $name ] = $value;
		return true;
	}
}

if ( ! function_exists( 'get_user_meta' ) ) {
	function get_user_meta( $user_id, $key, $single ) {
		return $GLOBALS['sma_test_user_meta'][ $user_id ][ $key ] ?? '';
	}
}

if ( ! function_exists( 'update_user_meta' ) ) {
	function update_user_meta( $user_id, $key, $value ) {
		$GLOBALS['sma_test_user_meta'][ $user_id ][ $key ] = $value;
		return true;
	}
}

if ( ! function_exists( 'get_userdata' ) ) {
	function get_userdata( $user_id ) {
		return $GLOBALS['sma_test_users'][ $user_id ] ?? null;
	}
}

if ( ! function_exists( 'get_permalink' ) ) {
	function get_permalink( $post_id ) {
		return $GLOBALS['sma_test_permalinks'][ $post_id ] ?? false;
	}
}

if ( ! function_exists( 'home_url' ) ) {
	function home_url( $path = '' ) {
		return 'https://sim.test' . $path;
	}
}

if ( ! function_exists( 'wc_get_page_permalink' ) ) {
	function wc_get_page_permalink( $page ) {
		return $GLOBALS['sma_test_wc_pages'][ $page ] ?? '';
	}
}

if ( ! function_exists( 'wp_roles' ) ) {
	function wp_roles() {
		return $GLOBALS['sma_test_wp_roles'];
	}
}

/**
 * WP_Roles simulation for the global function table.
 */
class WP_Roles {

	/**
	 * Role map.
	 *
	 * @var array
	 */
	private $names;

	public function __construct( $names = [] ) {
		$this->names = $names;
	}

	public function get_names() {
		return $this->names;
	}
}

// Initialize the simulated stores.
$GLOBALS['sma_test_options']    = [];
$GLOBALS['sma_test_user_meta']  = [];
$GLOBALS['sma_test_users']      = [];
$GLOBALS['sma_test_permalinks'] = [];
$GLOBALS['sma_test_wc_pages']   = [ 'myaccount' => 'https://sim.test/my-account' ];
$GLOBALS['sma_test_wp_roles']   = null;
