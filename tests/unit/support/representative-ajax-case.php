<?php
/**
 * Child harness for ONE RepresentativeAjax handler case (Phase 1.5, step 4).
 *
 * The production handlers terminate via die(json_encode(...)), so each case
 * executes as its own PHP process. This script:
 *   1. loads the guarded WP function stubs + the WP-auth simulation
 *      (configurable nonce/capability/logged-in behaviors, reusing the exact
 *      guarded-stub convention of tests/bootstrap-wp-stubs.php),
 *   2. builds $_POST for the case from a JSON config file (argv[1]),
 *   3. requires the REAL production class and invokes the handler,
 *   4. prints whatever the handler emits before die() (captured by the
 *      parent runner); update_user_meta calls are appended as JSON lines
 *      to a log file the parent asserts on.
 *
 * Value-free: simulated nonces/user data only; no real credentials or
 * production values are involved anywhere.
 *
 * Usage: php representative-ajax-case.php <configJsonFile>
 */

if ( PHP_SAPI !== 'cli' ) {
	fwrite( STDERR, "CLI only.\n" );
	exit( 2 );
}

$case_cfg_path = isset( $argv[1] ) ? $argv[1] : '';
$cfg = $case_cfg_path !== '' && is_file( $case_cfg_path ) ? json_decode( (string) file_get_contents( $case_cfg_path ), true ) : null;
if ( ! is_array( $cfg ) || ! isset( $cfg['case'] ) ) {
	fwrite( STDERR, "bad or missing config\n" );
	exit( 2 );
}

error_reporting( E_ALL );
ini_set( 'display_errors', '1' );

/* Guarded WP stubs first (__, esc_html__, esc_html_e, add_action, add_filter). */
require dirname( __DIR__, 2 ) . DIRECTORY_SEPARATOR . 'bootstrap-wp-stubs.php';

/* Configurable WP-auth simulation — guarded like the bootstrap stubs. */
if ( ! function_exists( 'is_user_logged_in' ) ) {
	function is_user_logged_in() {
		return ! empty( $GLOBALS['sma_sim_auth']['logged_in'] );
	}
}
if ( ! function_exists( 'current_user_can' ) ) {
	/**
	 * Capability simulation: exactly the caps listed in the case config.
	 *
	 * @param string $cap Capability name.
	 * @return bool
	 */
	function current_user_can( $cap, ...$rest ) {
		$caps = isset( $GLOBALS['sma_sim_auth']['caps'] ) && is_array( $GLOBALS['sma_sim_auth']['caps'] ) ? $GLOBALS['sma_sim_auth']['caps'] : [];
		return in_array( $cap, $caps, true );
	}
}
if ( ! function_exists( 'wp_verify_nonce' ) ) {
	/**
	 * Nonce simulation: "valid" only for the exact simulated token and the
	 * action the admin screens mint (synergy_rep_admin_nonce_action).
	 *
	 * @param string $nonce  Nonce value.
	 * @param string $action Nonce action.
	 * @return bool
	 */
	function wp_verify_nonce( $nonce, $action = -1 ) {
		if ( 'synergy_rep_admin_nonce_action' !== $action ) {
			return false;
		}
		$valid = isset( $GLOBALS['sma_sim_auth']['valid_nonce'] ) ? (string) $GLOBALS['sma_sim_auth']['valid_nonce'] : '';
		return '' !== $valid && $nonce === $valid;
	}
}
if ( ! function_exists( 'sanitize_text_field' ) ) {
	function sanitize_text_field( $value ) {
		return trim( strip_tags( (string) $value ) );
	}
}
if ( ! function_exists( 'sanitize_key' ) ) {
	function sanitize_key( $value ) {
		return trim( strtolower( preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $value ) ) ) );
	}
}
if ( ! function_exists( 'wp_unslash' ) ) {
	function wp_unslash( $value ) {
		return is_string( $value ) ? stripslashes( $value ) : $value;
	}
}
if ( ! function_exists( 'sanitize_email' ) ) {
	function sanitize_email( $value ) {
		return trim( strip_tags( (string) $value ) );
	}
}
if ( ! function_exists( 'esc_html' ) ) {
	function esc_html( $value ) {
		return htmlspecialchars( (string) $value, ENT_QUOTES );
	}
}
if ( ! function_exists( 'get_user_by' ) ) {
	/**
	 * User lookup simulation from the case seed map (id => user object data).
	 *
	 * @param string $field Lookup field (only ID is simulated meaningfully).
	 * @param mixed  $value Value.
	 * @return object|false
	 */
	function get_user_by( $field, $value ) {
		if ( strtolower( 'ID' ) !== strtolower( (string) $field ) ) {
			return false;
		}
		$users = isset( $GLOBALS['sma_sim_users'] ) && is_array( $GLOBALS['sma_sim_users'] ) ? $GLOBALS['sma_sim_users'] : [];
		$id    = (string) intval( $value );
		if ( ! array_key_exists( $id, $users ) ) {
			return false;
		}
		$data = is_array( $users[ $id ] ) ? $users[ $id ] : [];
		return (object) array_merge( [ 'ID' => intval( $id ), 'display_name' => 'SimulatedUser' ], $data );
	}
}
if ( ! function_exists( 'get_user_meta' ) ) {
	function get_user_meta( $id, $key = '', $single = false ) {
		$meta = isset( $GLOBALS['sma_sim_meta'] ) && is_array( $GLOBALS['sma_sim_meta'] ) ? $GLOBALS['sma_sim_meta'] : [];
		$row  = isset( $meta[ (string) intval( $id ) ] ) && is_array( $meta[ (string) intval( $id ) ] ) ? $meta[ (string) intval( $id ) ] : [];
		if ( '' === $key ) {
			return $row;
		}
		return array_key_exists( $key, $row ) ? $row[ $key ] : '';
	}
}
if ( ! function_exists( 'update_user_meta' ) ) {
	/**
	 * Records every meta write as a JSON line the parent runner asserts on.
	 *
	 * @param int    $id    User id.
	 * @param string $key   Meta key.
	 * @param mixed  $value Meta value.
	 * @return bool
	 */
	function update_user_meta( $id, $key, $value ) {
		$record = [ 'id' => intval( $id ), 'key' => (string) $key, 'value' => $value ];
		file_put_contents( $GLOBALS['sma_sim_log'], wp_json_encode( $record ) . "\n", FILE_APPEND );
		return true;
	}
}
if ( ! function_exists( 'wp_json_encode' ) ) {
	function wp_json_encode( $data ) {
		return json_encode( $data );
	}
}
if ( ! function_exists( 'absint' ) ) {
	function absint( $value ) {
		return abs( intval( $value ) );
	}
}

/* Simulation state from the case config. */
$GLOBALS['sma_sim_auth']  = isset( $cfg['auth'] ) && is_array( $cfg['auth'] ) ? $cfg['auth'] : [];
$GLOBALS['sma_sim_users'] = isset( $cfg['users'] ) && is_array( $cfg['users'] ) ? $cfg['users'] : [];
$GLOBALS['sma_sim_meta']  = isset( $cfg['seed_meta'] ) && is_array( $cfg['seed_meta'] ) ? $cfg['seed_meta'] : [];
$GLOBALS['sma_sim_log']   = isset( $cfg['log'] ) ? $cfg['log'] : ( sys_get_temp_dir() . '/sma-repajax-sim.log' );
if ( ! is_array( $GLOBALS['sma_sim_auth'] ) ) {
	fwrite( STDERR, "bad auth config\n" );
	exit( 2 );
}

/* The production success path includes the real verify-actions template. */
if ( ! defined( 'SYNERGY_REPRESENTATIVE_VIEWS' ) ) {
	define( 'SYNERGY_REPRESENTATIVE_VIEWS', $cfg['views'] );
}

/* Build the request for this case. */
$_POST = isset( $cfg['post'] ) && is_array( $cfg['post'] ) ? $cfg['post'] : [];
if ( isset( $_SERVER['REMOTE_ADDR'] ) ) {
	// keep PHP notice-free.
} else {
	$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
}

/* Real production class (constructor registers actions; the add_action stub is a no-op). */
require $cfg['plugin'] . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR . 'RepresentativeAjax.php';

$ajax    = new \SMA\RepresentativeAjax();
$handler = $cfg['case'];
$ajax->{$handler}();

/* If the handler ever returns without die()ing, signal that to the parent. */
die( json_encode( [ 'status' => 'no-die', 'message' => 'handler returned without terminating' ] ) );
