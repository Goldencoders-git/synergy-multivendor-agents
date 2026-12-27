<?php
/**
 * Child harness for ONE RepresentativeWithdraw admin-post handler case
 * (Phase 1.5, step 7 — REP-WD-1).
 *
 * The production handlers terminate via exit() after wp_safe_redirect(), so
 * each case executes as its own PHP process. This script:
 *   1. loads the guarded WP function stubs + the auth simulation
 *      (configurable nonce validity / current user id / capability list),
 *   2. builds $_POST for the case from a JSON config file (argv[1]),
 *   3. requires the REAL production class and invokes the handler,
 *   4. appends every simulated write (post insert/update, post/meta
 *      deletion, redirect) as JSON lines to a log file the parent asserts on.
 *
 * Value-free: simulated nonces, users, balances, and posts only; no real
 * credentials or financial data are involved anywhere.
 *
 * Usage: php representative-withdraw-case.php <configJsonFile>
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
if ( ! function_exists( 'sma_sim_log_line_wd' ) ) {
	/**
	 * Appends one JSONL record for the parent runner.
	 *
	 * @param array $record Record payload.
	 * @return void
	 */
	function sma_sim_log_line_wd( array $record ) {
		file_put_contents( $GLOBALS['sma_sim_log'], json_encode( $record ) . "\n", FILE_APPEND );
	}
}

/* Minimal WP_Error for the harness (global namespace; SMA imports it). */
if ( ! class_exists( 'WP_Error' ) ) {
	class WP_Error {
		public $errors = [];
		public function add( $code, $message, $data = null ) {
			$this->errors[ (string) $code ][] = $message;
		}
		public function has_errors() {
			return ! empty( $this->errors );
		}
	}
}

/* Auth simulation — guarded like the bootstrap stubs. */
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
	function wp_verify_nonce( $nonce, $action = -1 ) {
		$valid = isset( $GLOBALS['sma_sim_auth']['valid_nonce'] ) ? (string) $GLOBALS['sma_sim_auth']['valid_nonce'] : '';
		return '' !== $valid && $nonce === $valid;
	}
}
if ( ! function_exists( 'get_representative_remain' ) ) {
	/**
	 * Balance simulation from the case config (uses rem for all users).
	 *
	 * @return int
	 */
	function get_representative_remain( $user_id ) {
		return isset( $GLOBALS['sma_sim_auth']['balance'] ) ? floatval( $GLOBALS['sma_sim_auth']['balance'] ) : 0.0;
	}
}

/* Text/url helpers. */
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
if ( ! function_exists( 'absint' ) ) {
	function absint( $value ) {
		return abs( intval( $value ) );
	}
}
if ( ! function_exists( 'admin_url' ) ) {
	function admin_url( $path = '' ) {
		return 'http://sim.example/wp-admin/' . ltrim( (string) $path, '/' );
	}
}
if ( ! function_exists( 'wc_get_account_endpoint_url' ) ) {
	function wc_get_account_endpoint_url( $endpoint ) {
		return 'http://sim.example/my-account/' . (string) $endpoint;
	}
}
if ( ! function_exists( 'wp_safe_redirect' ) ) {
	function wp_safe_redirect( $location, $status = 302, $x_redirect_by = 'WordPress' ) {
		sma_sim_log_line_wd( [ 'op' => 'redirect', 'url' => (string) $location, 'status' => intval( $status ) ] );
		return false;
	}
}
if ( ! function_exists( 'add_query_arg' ) ) {
	function add_query_arg( ...$args ) {
		if ( is_array( $args[0] ) ) {
			// (query-array, url).
			$kv  = $args[0];
			$url = (string) $args[1];
		} else {
			// (key, value, url).
			$kv  = [ (string) $args[0] => is_scalar( $args[1] ) ? $args[1] : '' ];
			$url = (string) $args[2];
		}
		$sep = ( false === strpos( $url, '?' ) ) ? '?' : '&';
		$qs  = [];
		foreach ( $kv as $k => $v ) {
			$qs[] = (string) $k . '=' . ( is_scalar( $v ) ? rawurlencode( (string) $v ) : '' );
		}
		return $url . $sep . implode( '&', $qs );
	}
}
if ( ! function_exists( 'esc_url_raw' ) ) {
	function esc_url_raw( $url ) {
		return (string) $url;
	}
}

/* Post store simulation (seeded from the case config). */
$GLOBALS['sma_sim_posts'] = isset( $cfg['seed_posts'] ) && is_array( $cfg['seed_posts'] ) ? $cfg['seed_posts'] : [];
$GLOBALS['sma_sim_meta']  = isset( $cfg['seed_meta'] ) && is_array( $cfg['seed_meta'] ) ? $cfg['seed_meta'] : [];
$GLOBALS['sma_sim_next_id'] = 900;

if ( ! function_exists( 'smwd_post_row' ) ) {
	/**
	 * Returns a simulated post row (as WP_Post-like object) or false.
	 *
	 * @param int $id Post id.
	 * @return object|false
	 */
	function smwd_post_row( $id ) {
		$id = (string) intval( $id );
		if ( ! isset( $GLOBALS['sma_sim_posts'][ $id ] ) || ! is_array( $GLOBALS['sma_sim_posts'][ $id ] ) ) {
			return false;
		}
		$data = $GLOBALS['sma_sim_posts'][ $id ];
		return (object) array_merge( [ 'ID' => intval( $id ), 'post_type' => 'post', 'post_author' => 0, 'post_status' => 'publish' ], $data );
	}
}

if ( ! function_exists( 'get_post' ) ) {
	function get_post( $post = null, $output = null, $filter = 'raw' ) {
		return smwd_post_row( intval( $post ) );
	}
}
if ( ! function_exists( 'get_post_meta' ) ) {
	function get_post_meta( $post_id, $key = '', $single = false ) {
		$row = isset( $GLOBALS['sma_sim_meta'][ (string) intval( $post_id ) ] ) && is_array( $GLOBALS['sma_sim_meta'][ (string) intval( $post_id ) ] ) ? $GLOBALS['sma_sim_meta'][ (string) intval( $post_id ) ] : [];
		if ( '' === $key ) {
			return $row;
		}
		return array_key_exists( $key, $row ) ? $row[ $key ] : '';
	}
}
if ( ! function_exists( 'update_post_meta' ) ) {
	function update_post_meta( $post_id, $meta_key, $meta_value, $prev_value = '' ) {
		$GLOBALS['sma_sim_meta'][ (string) intval( $post_id ) ][ $meta_key ] = $meta_value;
		sma_sim_log_line_wd( [ 'op' => 'update_post_meta', 'id' => intval( $post_id ), 'key' => (string) $meta_key, 'value' => $meta_value ] );
		return true;
	}
}
if ( ! function_exists( 'delete_post_meta' ) ) {
	function delete_post_meta( $post_id, $meta_key, $meta_value = '' ) {
		sma_sim_log_line_wd( [ 'op' => 'delete_post_meta', 'id' => intval( $post_id ), 'key' => (string) $meta_key ] );
		unset( $GLOBALS['sma_sim_meta'][ (string) intval( $post_id ) ][ $meta_key ] );
		return true;
	}
}
if ( ! function_exists( 'wp_delete_post' ) ) {
	function wp_delete_post( $postid, $force_delete = false ) {
		sma_sim_log_line_wd( [ 'op' => 'wp_delete_post', 'id' => intval( $postid ) ] );
		unset( $GLOBALS['sma_sim_posts'][ (string) intval( $postid ) ] );
		return smwd_post_row( $postid ) ?: false;
	}
}
if ( ! function_exists( 'wp_insert_post' ) ) {
	function wp_insert_post( $postarr, $wp_error = false, $wp_unslash = true ) {
		$id = isset( $postarr['ID'] ) ? intval( $postarr['ID'] ) : $GLOBALS['sma_sim_next_id']++;
		sma_sim_log_line_wd( [ 'op' => 'wp_insert_post', 'id' => intval( $id ), 'post_type' => isset( $postarr['post_type'] ) ? (string) $postarr['post_type'] : 'post' ] );
		return $id;
	}
}
if ( ! function_exists( 'wp_update_post' ) ) {
	function wp_update_post( $postarr, $wp_error = false, $wp_unslash = true ) {
		$id = isset( $postarr['ID'] ) ? intval( $postarr['ID'] ) : $GLOBALS['sma_sim_next_id']++;
		sma_sim_log_line_wd( [ 'op' => 'wp_update_post', 'id' => intval( $id ), 'post_type' => isset( $postarr['post_type'] ) ? (string) $postarr['post_type'] : '' ] );
		return $id;
	}
}

/* Simulation state. */
$GLOBALS['sma_sim_auth'] = isset( $cfg['auth'] ) && is_array( $cfg['auth'] ) ? $cfg['auth'] : [];

/* Request. */
$_POST = isset( $cfg['post'] ) && is_array( $cfg['post'] ) ? $cfg['post'] : [];

/* Real production class (constructor registers actions; add_action is a no-op stub). */
require $cfg['plugin'] . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR . 'RepresentativeWithdraw.php';

$withdraw = new \SMA\RepresentativeWithdraw();
$handler  = $cfg['case'];

/* P7.5-S5 behavioral mode: call the pure validation core directly (it does
 * NOT exit(); results are logged as codes so the parent asserts without
 * needing a redirect/exit round-trip). Also runnable against a BASELINE
 * tree ('plugin' points elsewhere) for the red/green demonstration. */
if ( $handler === 'p75_check_validation' ) {
	$result = $withdraw->check_synergy_representative_withdraw(
		isset( $cfg['data'] ) && is_array( $cfg['data'] ) ? $cfg['data'] : []
	);
	$codes = [];
	foreach ( $result->errors as $code => $messages ) {
		$codes[] = (string) $code;
	}
	sma_sim_log_line_wd( [ 'op' => 'p75_validation_result', 'codes' => $codes ] );
	exit( 0 );
}

$withdraw->{$handler}();

/* If the handler ever returns without exit()ing, signal that to the parent. */
exit( 0 );
