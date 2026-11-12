<?php
/**
 * Child harness for ONE RepresentativeDashboard verify-form handler case
 * (Phase 1.5, step 6 — REP-AUTH-2).
 *
 * The production handlers terminate via exit() after wp_safe_redirect(), so
 * each case executes as its own PHP process. This script:
 *   1. loads the guarded WP function stubs + the auth simulation
 *      (configurable nonce validity / current user id / logged-in flag,
 *      reusing the guarded-stub convention of tests/bootstrap-wp-stubs.php),
 *   2. builds $_POST/$_SERVER for the case from a JSON config file (argv[1]),
 *   3. requires the REAL production class and invokes the handler,
 *   4. appends every simulated write (update_user_meta, unlink, redirect)
 *      as JSON lines to a log file the parent runner asserts on.
 *
 * Value-free: simulated nonces/users/uploads only; no real credentials or
 * production data are involved anywhere.
 *
 * Usage: php representative-verify-form-case.php <configJsonFile>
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

/* Guarded WP stubs first. */
require dirname( __DIR__, 2 ) . DIRECTORY_SEPARATOR . 'bootstrap-wp-stubs.php';

/* Simulated write log path. */
$GLOBALS['sma_sim_log'] = isset( $cfg['log'] ) ? $cfg['log'] : '';
if ( '' === $GLOBALS['sma_sim_log'] ) {
	fwrite( STDERR, "missing log config\n" );
	exit( 2 );
}
if ( ! function_exists( 'synergy_is_representative_enabled' ) ) {
	/**
	 * Simulated src/functions.php helper consumed by the constructor.
	 *
	 * @return bool Always false in the harness (no withdraw-menu wiring needed).
	 */
	function synergy_is_representative_enabled( $user_id ) {
		return false;
	}
}
if ( ! function_exists( 'sma_sim_log_line' ) ) {
	/**
	 * Appends one JSONL record for the parent runner.
	 *
	 * @param array $record Record payload.
	 * @return void
	 */
	function sma_sim_log_line( array $record ) {
		file_put_contents( $GLOBALS['sma_sim_log'], json_encode( $record ) . "\n", FILE_APPEND );
	}
}

/* Auth simulation — guarded like the bootstrap stubs. */
if ( ! function_exists( 'absint' ) ) {
	function absint( $value ) {
		return abs( intval( $value ) );
	}
}
if ( ! function_exists( 'is_user_logged_in' ) ) {
	function is_user_logged_in() {
		return ! empty( $GLOBALS['sma_sim_auth']['logged_in'] );
	}
}
if ( ! function_exists( 'get_current_user_id' ) ) {
	function get_current_user_id() {
		return isset( $GLOBALS['sma_sim_auth']['current_user_id'] ) ? intval( $GLOBALS['sma_sim_auth']['current_user_id'] ) : 0;
	}
}
if ( ! function_exists( 'current_user_can' ) ) {
	function current_user_can( $cap, ...$rest ) {
		$caps = isset( $GLOBALS['sma_sim_auth']['caps'] ) && is_array( $GLOBALS['sma_sim_auth']['caps'] ) ? $GLOBALS['sma_sim_auth']['caps'] : [];
		return in_array( $cap, $caps, true );
	}
}
if ( ! function_exists( 'wp_verify_nonce' ) ) {
	/**
	 * Nonce simulation: the configured token is treated as valid (any action
	 * minted for the verify forms); everything else is invalid.
	 *
	 * @param string $nonce  Nonce value.
	 * @param string $action Nonce action.
	 * @return bool
	 */
	function wp_verify_nonce( $nonce, $action = -1 ) {
		$valid = isset( $GLOBALS['sma_sim_auth']['valid_nonce'] ) ? (string) $GLOBALS['sma_sim_auth']['valid_nonce'] : '';
		return '' !== $valid && $nonce === $valid;
	}
}

/* WP function stubs used by the handlers. */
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
if ( ! function_exists( 'wp_slash' ) ) {
	function wp_slash( $value ) {
		return is_string( $value ) ? addslashes( $value ) : $value;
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
	function update_user_meta( $id, $key, $value ) {
		sma_sim_log_line( [ 'op' => 'update_user_meta', 'id' => intval( $id ), 'key' => (string) $key, 'value' => $value ] );
		return true;
	}
}
if ( ! function_exists( 'wp_upload_bits' ) ) {
	/**
	 * Upload simulation: succeeds with a fixed simulated path whenever a
	 * non-empty filename is supplied (the harness never does real IO here).
	 *
	 * @return array
	 */
	function wp_upload_bits( $name, $deprecated = null, $content = null ) {
		if ( '' === (string) $name || null === $content || false === $content ) {
			return [ 'error' => 'simulated: bad upload input' ];
		}
		return [
			'error' => false,
			'url'   => 'http://sim.example/uploads/simulated-upload.bin',
			'type'  => 'application/octet-stream',
			'file'  => 'C:/sim-uploads/simulated-upload.bin',
		];
	}
}
if ( ! function_exists( 'wp_generate_uuid4' ) ) {
	function wp_generate_uuid4() {
		return 'sim-uuid-0000';
	}
}
if ( ! function_exists( 'unlink' ) ) {
	function unlink( $path, $context = null ) {
		sma_sim_log_line( [ 'op' => 'unlink', 'path' => (string) $path ] );
		return true;
	}
}
if ( ! function_exists( 'wp_safe_redirect' ) ) {
	function wp_safe_redirect( $location, $status = 302, $x_redirect_by = 'WordPress' ) {
		sma_sim_log_line( [ 'op' => 'redirect', 'url' => (string) $location, 'status' => intval( $status ) ] );
		return false;
	}
}
if ( ! function_exists( 'add_query_arg' ) ) {
	function add_query_arg( ...$args ) {
		$url = is_array( $args[1] ) || func_num_args() === 2 ? $args[1] : $args[0];
		$query = [];
		foreach ( $args[0] as $k => $v ) {
			$query[] = $k . '=' . rawurlencode( (string) $v );
		}
		return $url . '?' . implode( '&', $query );
	}
}
if ( ! function_exists( 'esc_url_raw' ) ) {
	function esc_url_raw( $url ) {
		return (string) $url;
	}
}
if ( ! function_exists( 'wc_get_page_permalink' ) ) {
	function wc_get_page_permalink( $page ) {
		return 'http://sim.example/shop/' . str_replace( '_', '-', strtolower( (string) $page ) );
	}
}
if ( ! function_exists( 'wc_get_page_id' ) ) {
	function wc_get_page_id( $page ) {
		return 9;
	}
}
if ( ! function_exists( 'map_deep' ) ) {
	function map_deep( $value, $callback ) {
		if ( is_array( $value ) ) {
			$out = [];
			foreach ( $value as $k => $v ) {
				$out[ $k ] = map_deep( $v, $callback );
			}
			return $out;
		}
		return call_user_func( $callback, $value );
	}
}

/* Simulation state from the case config. */
$GLOBALS['sma_sim_auth'] = isset( $cfg['auth'] ) && is_array( $cfg['auth'] ) ? $cfg['auth'] : [];
$GLOBALS['sma_sim_meta'] = isset( $cfg['seed_meta'] ) && is_array( $cfg['seed_meta'] ) ? $cfg['seed_meta'] : [];

/* Build the request for this case. */
$_POST = isset( $cfg['post'] ) && is_array( $cfg['post'] ) ? $cfg['post'] : [];
if ( isset( $_POST['_files'] ) && is_array( $_POST['_files'] ) ) {
	$_FILES = $_POST['_files'];
	unset( $_POST['_files'] );
}
if ( ! isset( $_FILES ) || ! is_array( $_FILES ) ) {
	$_FILES = [];
}
if ( isset( $cfg['server'] ) && is_array( $cfg['server'] ) ) {
	foreach ( $cfg['server'] as $k => $v ) {
		$_SERVER[ $k ] = $v;
	}
}

/* Real production class (constructor registers actions; add_action is a no-op stub). */
require $cfg['plugin'] . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR . 'RepresentativeDashboard.php';

$dashboard = new \SMA\RepresentativeDashboard();
$handler   = $cfg['case'];
$dashboard->{$handler}();

/* If the handler ever returns without exit()ing, signal that to the parent. */
exit( 0 );
