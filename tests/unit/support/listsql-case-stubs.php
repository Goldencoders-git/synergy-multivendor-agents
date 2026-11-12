<?php
/**
 * Minimal WordPress surface for the list-table SQL whitelist tests
 * (Phase 1 — B4).
 *
 * Global namespace ON PURPOSE (same convention as
 * tests/bootstrap-wp-stubs.php). Include BEFORE the production classes.
 *
 * Captures:
 *   $GLOBALS['sma_test_sql_queries']   raw SQL strings passed to $wpdb
 *   $GLOBALS['sma_test_user_query_args']   args of the last WP_User_Query
 *
 * @package SMA\Tests
 */

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', dirname( __DIR__, 2 ) . '/' );
}

if ( ! defined( 'ARRAY_A' ) ) {
	/* WP-core wp-db output-type constant (get_results 2nd arg). */
	define( 'ARRAY_A', 'ARRAY_A' );
}

if ( ! function_exists( 'sanitize_text_field' ) ) {
	function sanitize_text_field( $value ) {
		if ( is_object( $value ) || is_array( $value ) ) {
			return '';
		}
		return trim( strip_tags( (string) $value ) );
	}
}

if ( ! function_exists( 'wp_unslash' ) ) {
	function wp_unslash( $value ) {
		return is_string( $value ) ? stripslashes( $value ) : $value;
	}
}

/**
 * $wpdb simulation: prefix + prepare + get_results capture.
 */
class SimWpdb {

	public $prefix = 'wp_sim_';

	public function prepare( $query, ...$args ) {
		foreach ( $args as $value ) {
			// LIKE-style %s replacement simulation (search values only).
			$placeholder = strpos( $query, '%s' );
			if ( false !== $placeholder ) {
				$escaped = "'addslashes_stub(" . preg_replace( "/'/", "''", (string) $value ) . ")'";
				$query = substr_replace( $query, $escaped, $placeholder, 2 );
			}
		}
		return $query;
	}

	public function get_results( $query, $output = null ) {
		$GLOBALS['sma_test_sql_queries'][] = (string) $query;
		return [];
	}
}

/**
 * WP_User_Query simulation: store args, no DB.
 */
class WP_User_Query {

	public $args;

	public function __construct( $args = [] ) {
		$this->args = $args;
		$GLOBALS['sma_test_user_query_args'][] = $args;
		$GLOBALS['sma_test_last_user_query'] = $this;
	}

	public function get_total() {
		return 0;
	}

	public function get_results() {
		return [];
	}
}

/**
 * WP_List_Table base simulation for the list-table children.
 */
class WP_List_Table {

	public function __construct( $args = [] ) {
	}
}

$GLOBALS['sma_test_sql_queries']      = [];
$GLOBALS['sma_test_user_query_args']  = [];
$GLOBALS['sma_test_last_user_query']  = null;
