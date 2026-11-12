<?php
/**
 * Minimal WordPress/WooCommerce function surface for the commission
 * regression tests outside WordPress.
 *
 * Global namespace ON PURPOSE (same convention as
 * tests/bootstrap-wp-stubs.php): production code in src/functions.php is
 * unnamespaced and resolves unqualified calls through the global function
 * table. Include this file BEFORE src/functions.php.
 *
 * Test-controlled stores:
 *   $GLOBALS['sma_test_options']               option name => value (incl.
 *                                              'synergy_representative_setting',
 *                                              'representative-product-settings')
 *   $GLOBALS['sma_test_commission_orders']     order id => list of item specs
 *   $GLOBALS['sma_test_commission_terms']      product id => list of term ids
 *   $GLOBALS['sma_test_commission_authors']    product id => author value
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

if ( ! function_exists( 'get_userdata' ) ) {
	function get_userdata( $user_id ) {
		if ( is_bool( $user_id ) || null === $user_id || '' === $user_id ) {
			return false;
		}
		if ( ! isset( $GLOBALS['sma_test_commission_users'][ $user_id ] ) ) {
			return false;
		}
		return $GLOBALS['sma_test_commission_users'][ $user_id ];
	}
}

if ( ! function_exists( 'get_post_field' ) ) {
	function get_post_field( $field, $post_id ) {
		if ( 'post_author' === $field && isset( $GLOBALS['sma_test_commission_authors'][ $post_id ] ) ) {
			return $GLOBALS['sma_test_commission_authors'][ $post_id ];
		}
		return '';
	}
}

if ( ! function_exists( 'wc_get_order' ) ) {
	function wc_get_order( $order_id ) {
		if ( ! isset( $GLOBALS['sma_test_commission_orders'][ $order_id ] ) ) {
			return false;
		}
		return new CommissionOrderStub( $order_id );
	}
}

if ( ! function_exists( 'wp_get_post_terms' ) ) {
	function wp_get_post_terms( $post_id, $taxonomy ) {
		if ( ! isset( $GLOBALS['sma_test_commission_terms'][ $post_id ] ) ) {
			return [];
		}
		$out = [];
		foreach ( $GLOBALS['sma_test_commission_terms'][ $post_id ] as $term_id ) {
			$out[] = (object) [ 'term_id' => $term_id ];
		}
		return $out;
	}
}

/** Order stub: get_id() + get_items(). */
class CommissionOrderStub {

	public $id;

	public function __construct( $id ) {
		$this->id = $id;
	}

	public function get_id() {
		return $this->id;
	}

	public function get_items() {
		$out = [];
		foreach ( $GLOBALS['sma_test_commission_orders'][ $this->id ] as $spec ) {
			$out[] = new CommissionItemStub( $spec );
		}
		return $out;
	}
}

/** Item stub matching the WC_Order_Item_Product surface used by the code. */
class CommissionItemStub {

	public $spec;

	public function __construct( $spec ) {
		$this->spec = $spec;
	}

	public function get_product() {
		if ( ! isset( $this->spec['product_id'] ) || false === $this->spec['product_id'] ) {
			return false;
		}
		return new CommissionProductStub( $this->spec['product_id'] );
	}

	public function get_quantity() {
		return $this->spec['quantity'];
	}

	public function get_total() {
		return $this->spec['total'];
	}

	public function get_subtotal() {
		return $this->spec['subtotal'] ?? $this->spec['total'];
	}

	public function get_name() {
		return $this->spec['name'] ?? 'Item';
	}
}

/** Product stub matching the WC_Product surface used by the code. */
class CommissionProductStub {

	public $product_id;

	public function __construct( $product_id ) {
		$this->product_id = $product_id;
	}

	public function get_id() {
		return $this->product_id;
	}

	public function get_price() {
		return $this->spec_value( 'price', 0 );
	}

	public function get_sale_price() {
		return $this->spec_value( 'sale', '' );
	}

	public function get_regular_price() {
		return $this->spec_value( 'regular', '' );
	}

	private function spec_value( $key, $default ) {
		if ( ! isset( $GLOBALS['sma_test_commission_products'][ $this->product_id ] ) ) {
			return $default;
		}
		$spec = $GLOBALS['sma_test_commission_products'][ $this->product_id ];
		return isset( $spec[ $key ] ) ? $spec[ $key ] : $default;
	}
}

// Initialize the simulated stores.
$GLOBALS['sma_test_options']               = [];
$GLOBALS['sma_test_commission_orders']     = [];
$GLOBALS['sma_test_commission_terms']      = [];
$GLOBALS['sma_test_commission_authors']    = [];
$GLOBALS['sma_test_commission_users']      = [];
$GLOBALS['sma_test_commission_products']   = [];
