<?php
/**
 * Child harness for ONE RepresentativeProducts admin-post handler case
 * (Phase 1 — B2).
 *
 * The production handlers terminate via exit() after wp_safe_redirect(), so
 * each case executes as its own PHP process. This script:
 *   1. loads the guarded WP function stubs + the auth simulation
 *      (per-action nonce validity / current user id),
 *   2. builds $_POST for the case from a JSON config file (argv[1]),
 *   3. requires the REAL production class and invokes the handler,
 *   4. appends every simulated write (post insert/update, post/meta
 *      mutation, redirect) as JSON lines to a log file the parent asserts on.
 *
 * Mirrors tests/unit/support/representative-withdraw-case.php (REP-WD-1).
 *
 * Value-free: simulated nonces, users, and posts only; no real credentials
 * or financial data are involved anywhere.
 *
 * Usage: php representative-products-case.php <configJsonFile>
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

/* Guarded WP stubs first (add_action / translations). */
require dirname( __DIR__, 2 ) . DIRECTORY_SEPARATOR . 'bootstrap-wp-stubs.php';

/* Simulated write log path. */
$GLOBALS['sma_sim_log'] = isset( $cfg['log'] ) ? $cfg['log'] : '';
if ( '' === $GLOBALS['sma_sim_log'] ) {
	fwrite( STDERR, "missing log config\n" );
	exit( 2 );
}
if ( ! function_exists( 'sma_sim_log_line_rp' ) ) {
	/**
	 * Appends one JSONL record for the parent runner.
	 *
	 * @param array $record Record payload.
	 * @return void
	 */
	function sma_sim_log_line_rp( array $record ) {
		file_put_contents( $GLOBALS['sma_sim_log'], json_encode( $record ) . "\n", FILE_APPEND );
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
/*
 * Per-action nonce simulation unlike the withdraw harness: the products
 * handlers verify DIFFERENT actions, so validity is configured per action:
 * $GLOBALS['sma_sim_auth']['valid_nonces'][action] === expected token.
 */
if ( ! function_exists( 'wp_verify_nonce' ) ) {
	function wp_verify_nonce( $nonce, $action = -1 ) {
		$table = isset( $GLOBALS['sma_sim_auth']['valid_nonces'] ) && is_array( $GLOBALS['sma_sim_auth']['valid_nonces'] ) ? $GLOBALS['sma_sim_auth']['valid_nonces'] : [];
		return isset( $table[ (string) $action ] ) && is_string( $nonce ) && $table[ (string) $action ] === $nonce;
	}
}

/* Sanitizers / urls. */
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
if ( ! function_exists( 'wc_get_page_permalink' ) ) {
	function wc_get_page_permalink( $page ) {
		return 'http://sim.example/my-account';
	}
}
if ( ! function_exists( 'wc_get_page_id' ) ) {
	function wc_get_page_id( $page ) {
		return 7;
	}
}
if ( ! function_exists( 'wp_safe_redirect' ) ) {
	function wp_safe_redirect( $location, $status = 302, $x_redirect_by = 'WordPress' ) {
		sma_sim_log_line_rp( [ 'op' => 'redirect', 'url' => (string) $location, 'status' => intval( $status ) ] );
		return false;
	}
}
if ( ! function_exists( 'add_query_arg' ) ) {
	function add_query_arg( ...$args ) {
		if ( is_array( $args[0] ) ) {
			$kv  = $args[0];
			$url = (string) $args[1];
		} else {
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
if ( ! function_exists( 'map_deep' ) ) {
	function map_deep( $value, $callback ) {
		if ( is_array( $value ) ) {
			$out = [];
			foreach ( $value as $k => $v ) {
				$out[ $k ] = map_deep( $v, $callback );
			}
			return $out;
		}
		return is_string( $value ) ? call_user_func( $callback, $value ) : $value;
	}
}

/* Post store simulation (seeded from the case config). */
$GLOBALS['sma_sim_posts']  = isset( $cfg['seed_posts'] ) && is_array( $cfg['seed_posts'] ) ? $cfg['seed_posts'] : [];
$GLOBALS['sma_sim_meta']   = isset( $cfg['seed_meta'] ) && is_array( $cfg['seed_meta'] ) ? $cfg['seed_meta'] : [];
$GLOBALS['sma_sim_next_id'] = 900;

if ( ! function_exists( 'smrp_post_row' ) ) {
	/**
	 * Returns a simulated post row (WP_Post-like object) or false.
	 *
	 * @param int $id Post id.
	 * @return object|false
	 */
	function smrp_post_row( $id ) {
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
		return smrp_post_row( intval( $post ) );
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
		sma_sim_log_line_rp( [ 'op' => 'update_post_meta', 'id' => intval( $post_id ), 'key' => (string) $meta_key, 'value' => $meta_value ] );
		return true;
	}
}
if ( ! function_exists( 'delete_post_meta' ) ) {
	function delete_post_meta( $post_id, $meta_key, $meta_value = '' ) {
		sma_sim_log_line_rp( [ 'op' => 'delete_post_meta', 'id' => intval( $post_id ), 'key' => (string) $meta_key ] );
		unset( $GLOBALS['sma_sim_meta'][ (string) intval( $post_id ) ][ $meta_key ] );
		return true;
	}
}
if ( ! function_exists( 'wp_insert_post' ) ) {
	function wp_insert_post( $postarr, $wp_error = false, $wp_unslash = true ) {
		$id = isset( $postarr['ID'] ) ? intval( $postarr['ID'] ) : $GLOBALS['sma_sim_next_id']++;
		sma_sim_log_line_rp( [ 'op' => 'wp_insert_post', 'id' => intval( $id ), 'post_type' => isset( $postarr['post_type'] ) ? (string) $postarr['post_type'] : 'post' ] );
		return $id;
	}
}
if ( ! function_exists( 'wp_update_post' ) ) {
	function wp_update_post( $postarr, $wp_error = false, $wp_unslash = true ) {
		$id = isset( $postarr['ID'] ) ? intval( $postarr['ID'] ) : $GLOBALS['sma_sim_next_id']++;
		sma_sim_log_line_rp( [ 'op' => 'wp_update_post', 'id' => intval( $id ), 'post_type' => isset( $postarr['post_type'] ) ? (string) $postarr['post_type'] : '' ] );
		return $id;
	}
}

/* Simulation state. */
$GLOBALS['sma_sim_auth'] = isset( $cfg['auth'] ) && is_array( $cfg['auth'] ) ? $cfg['auth'] : [];

/* Request. */
$_POST = isset( $cfg['post'] ) && is_array( $cfg['post'] ) ? $cfg['post'] : [];

/* Real production class (constructor registers actions; add_action is a no-op stub). */
require $cfg['plugin'] . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR . 'RepresentativeProducts.php';

$products = new \SMA\RepresentativeProducts();
$handler  = $cfg['case'];
$products->{$handler}();

/* If the handler ever returns without exit()ing, signal that to the parent. */
exit( 0 );
