<?php
/**
 * Minimal WordPress function surface for the meta-box/save-hook security
 * tests (Phase 1 — B3).
 *
 * Global namespace ON PURPOSE (same convention as
 * tests/bootstrap-wp-stubs.php). Include BEFORE the production classes.
 *
 * Test-controlled stores:
 *   $GLOBALS['sma_test_mb_meta']   post_id => [meta_key => value]
 *   $GLOBALS['sma_test_mb_log']    simulated update_post_meta records
 *
 * @package SMA\Tests
 */

if ( ! function_exists( 'esc_attr' ) ) {
	/**
	 * Attribute escaping simulation (WP core semantics for scalar input,
	 * which is the input production must feed it).
	 *
	 * @param string $value Value.
	 * @return string
	 */
	function esc_attr( $value ) {
		return htmlspecialchars( (string) $value, ENT_QUOTES );
	}
}

if ( ! function_exists( 'sanitize_text_field' ) ) {
	/**
	 * Text-field sanitation simulation (models modern WP core behavior:
	 * structured types yield '' — production must feed it scalars the same
	 * way it must on a real WordPress).
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	function sanitize_text_field( $value ) {
		if ( is_object( $value ) || is_array( $value ) ) {
			return '';
		}
		return trim( strip_tags( (string) $value ) );
	}
}

if ( ! function_exists( 'get_post_meta' ) ) {
	function get_post_meta( $post_id, $key = '', $single = false ) {
		$row = isset( $GLOBALS['sma_test_mb_meta'][ (string) intval( $post_id ) ] ) && is_array( $GLOBALS['sma_test_mb_meta'][ (string) intval( $post_id ) ] ) ? $GLOBALS['sma_test_mb_meta'][ (string) intval( $post_id ) ] : [];
		if ( '' === $key ) {
			return $row;
		}
		return array_key_exists( $key, $row ) ? $row[ $key ] : '';
	}
}

if ( ! function_exists( 'update_post_meta' ) ) {
	function update_post_meta( $post_id, $meta_key, $meta_value, $prev_value = '' ) {
		$GLOBALS['sma_test_mb_meta'][ (string) intval( $post_id ) ][ $meta_key ] = $meta_value;
		$GLOBALS['sma_test_mb_log'][] = [
			'op'    => 'update_post_meta',
			'id'    => intval( $post_id ),
			'key'   => (string) $meta_key,
			'value' => $meta_value,
		];
		return true;
	}
}

// Initialize the simulated stores.
$GLOBALS['sma_test_mb_meta'] = [];
$GLOBALS['sma_test_mb_log']  = [];
