<?php
/**
 * Global-namespace WordPress stand-ins required by the Phase 9 suite.
 *
 * The suite itself lives in a namespace, so global functions (add_option,
 * locale helpers, mail validation) are defined here where WordPress would
 * define them.
 *
 * @package SMA\Tests\Unit
 */

if ( ! function_exists( 'add_option' ) ) {
	/**
	 * @param string $name
	 * @param mixed  $value
	 * @param string $deprecated
	 * @param string $autoload
	 * @return bool
	 */
	function add_option( $name, $value, $deprecated = '', $autoload = 'yes' ) {
		if ( ! isset( $GLOBALS['sma_com_options'] ) ) {
			$GLOBALS['sma_com_options'] = [];
		}
		if ( array_key_exists( $name, $GLOBALS['sma_com_options'] ) ) {
			return false;
		}
		$GLOBALS['sma_com_options'][ $name ] = $value;

		return true;
	}
}

if ( ! function_exists( 'get_user_locale' ) ) {
	/**
	 * @param int $userId
	 * @return string
	 */
	function get_user_locale( $userId = 0 ) {
		$locales = $GLOBALS['sma_p9_user_locales'] ?? [];
		return isset( $locales[ (int) $userId ] ) ? (string) $locales[ (int) $userId ] : 'en_US';
	}
}

if ( ! function_exists( 'is_email' ) ) {
	/**
	 * @param string $value
	 * @return string|false
	 */
	function is_email( $value ) {
		return false !== filter_var( (string) $value, FILTER_VALIDATE_EMAIL ) ? (string) $value : false;
	}
}

if ( ! function_exists( 'wp_mail' ) ) {
	/**
	 * Baseline mail stub: succeeds unless explicitly forced to fail.
	 *
	 * @param string $to
	 * @param string $subject
	 * @param string $message
	 * @param array  $headers
	 * @return bool
	 */
	function wp_mail( $to, $subject, $message, $headers = [] ) {
		unset( $to, $subject, $message, $headers );
		return empty( $GLOBALS['sma_p9_mail_fails'] );
	}
}
