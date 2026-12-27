<?php
/**
 * Global-namespace WordPress option stub for the Principal suite.
 *
 * The Principal suite file itself is namespaced, so a function declared
 * there would not satisfy the production `function_exists('add_option')`
 * check. This file intentionally has NO namespace, mirroring the other
 * test support stubs.
 *
 * @package SMA\Tests
 */

if ( ! function_exists( 'add_option' ) ) {
	/**
	 * @param string $name
	 * @param mixed  $value
	 * @param string $deprecated
	 * @param mixed  $autoload
	 * @return bool
	 */
	function add_option( $name, $value, $deprecated = '', $autoload = 'yes' ) {
		unset( $deprecated, $autoload );
		if ( array_key_exists( $name, $GLOBALS['sma_com_options'] ) ) {
			return false;
		}
		$GLOBALS['sma_com_options'][ $name ] = $value;

		return true;
	}
}
