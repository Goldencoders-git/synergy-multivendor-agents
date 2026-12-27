<?php
/**
 * Minimal WordPress REST stubs for focused, framework-free tests.
 *
 * Only the surface a REST PERMISSION callback needs: WP_Error, the route
 * registration no-op and rest_ensure_response. Nothing here emulates
 * WordPress behaviour beyond that; the tests target the permission gate and
 * the transport-independent mapping methods.
 *
 * @package SMA\Tests\Unit
 */

if ( ! class_exists( 'WP_Error' ) ) {
	/**
	 * WP_Error stand-in.
	 */
	class WP_Error {

		/** @var string */
		public $code;

		/** @var string */
		public $message;

		/** @var array<string, mixed> */
		public $data;

		/**
		 * @param string $code
		 * @param string $message
		 * @param array  $data
		 */
		public function __construct( $code = '', $message = '', $data = [] ) {
			$this->code    = (string) $code;
			$this->message = (string) $message;
			$this->data    = is_array( $data ) ? $data : [];
		}

		/**
		 * @return string
		 */
		public function get_error_code() {
			return $this->code;
		}

		/**
		 * @return string
		 */
		public function get_error_message() {
			return $this->message;
		}

		/**
		 * @param mixed $code Optional.
		 * @return array<string, mixed>
		 */
		public function get_error_data( $code = null ) {
			return $this->data;
		}
	}
}

if ( ! class_exists( 'WP_REST_Response' ) ) {
	/**
	 * WP_REST_Response stand-in.
	 */
	class WP_REST_Response {

		/** @var mixed */
		public $data;

		/** @var int */
		public $status;

		/**
		 * @param mixed $data
		 * @param int   $status
		 */
		public function __construct( $data = null, $status = 200 ) {
			$this->data   = $data;
			$this->status = (int) $status;
		}

		/**
		 * @return mixed
		 */
		public function get_data() {
			return $this->data;
		}
	}
}

if ( ! function_exists( 'rest_ensure_response' ) ) {
	/**
	 * @param mixed $data
	 * @return WP_REST_Response
	 */
	function rest_ensure_response( $data ) {
		return $data instanceof WP_REST_Response ? $data : new WP_REST_Response( $data );
	}
}

if ( ! function_exists( 'register_rest_route' ) ) {
	/**
	 * Registration is irrelevant for these focused tests.
	 *
	 * @return bool
	 */
	function register_rest_route() {
		return true;
	}
}

if ( ! function_exists( 'absint' ) ) {
	/**
	 * @param mixed $value
	 * @return int
	 */
	function absint( $value ) {
		return abs( (int) $value );
	}
}

if ( ! function_exists( 'sanitize_text_field' ) ) {
	/**
	 * @param mixed $value
	 * @return string
	 */
	function sanitize_text_field( $value ) {
		return is_scalar( $value ) ? trim( (string) $value ) : '';
	}
}
