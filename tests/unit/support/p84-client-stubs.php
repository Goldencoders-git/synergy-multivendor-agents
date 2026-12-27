<?php
/**
 * WordPress/WooCommerce stubs for the Phase 8.4 client portal suite.
 *
 * Additive to commercial-wp-stubs.php + p82-portal-stubs.php (loaded
 * FIRST; function_exists() guards keep those definitions authoritative).
 * Everything here is a recorder, a switch or a duck-typed order double —
 * no behaviour is invented beyond what the production classes consume.
 *
 * @package SMA\Tests\Unit
 */

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', dirname( __DIR__, 3 ) . '/' );
}

/**
 * Resets the client-portal recorded surface.
 *
 * @return void
 */
function sma_p84_reset() {
	$GLOBALS['sma_p84'] = [
		'orders'            => [],
		'orders_fail'       => false,
		'template_calls'    => 0,
		'template_last'     => '',
		'last_orders_args'  => null,
	];
}

sma_p84_reset();

if ( ! function_exists( 'synergy_is_user_representative' ) ) {
	/**
	 * Legacy representative-role check (production helper equivalent).
	 *
	 * @param int|null $userId
	 * @return bool
	 */
	function synergy_is_user_representative( $userId ) {
		if ( null === $userId || empty( $userId ) ) {
			return false;
		}
		$user = get_userdata( (int) $userId );
		if ( ! $user ) {
			return false;
		}

		return in_array( 'representative', (array) $user->roles, true );
	}
}

if ( ! function_exists( 'synergy_is_user_seller' ) ) {
	/**
	 * Legacy seller check used by the CTA template guard.
	 *
	 * @param int|null $userId
	 * @return bool
	 */
	function synergy_is_user_seller( $userId ) {
		return user_can( (int) $userId, 'synergyAgent' );
	}
}

if ( ! function_exists( 'synergy_is_user_representative_active' ) ) {
	/**
	 * Legacy active-representative check.
	 *
	 * @param int|null $userId
	 * @return bool
	 */
	function synergy_is_user_representative_active( $userId ) {
		unset( $userId );

		return false;
	}
}

if ( ! function_exists( 'synergy_representative_get_template' ) ) {
	/**
	 * Template renderer recorder (never includes a template file).
	 *
	 * @param string $name
	 * @param mixed  $args
	 * @return void
	 */
	function synergy_representative_get_template( $name, $args = [] ) {
		unset( $args );
		$GLOBALS['sma_p84']['template_calls']++;
		$GLOBALS['sma_p84']['template_last'] = (string) $name;
	}
}

if ( ! class_exists( 'SMA_P84_Order' ) ) {
	/**
	 * Duck-typed WooCommerce order for the `wc_get_orders` double.
	 */
	final class SMA_P84_Order {

		/** @var int */
		private $id;

		/** @var string */
		private $status;

		/** @var int */
		private $customer;

		/**
		 * @param int    $id
		 * @param string $status
		 * @param int    $customer
		 */
		public function __construct( $id, $status, $customer ) {
			$this->id       = (int) $id;
			$this->status   = (string) $status;
			$this->customer = (int) $customer;
		}

		/** @return int */
		public function get_id() {
			return $this->id;
		}

		/** @return string */
		public function get_status() {
			return $this->status;
		}

		/** @return int */
		public function get_customer_id() {
			return $this->customer;
		}
	}
}

if ( ! function_exists( 'sma_p84_seed_order' ) ) {
	/**
	 * Seeds ONE order in both order stores:
	 *   - the `wc_get_orders` list (id/status/customer surface),
	 *   - the commercial store so the accepted Phase 8.1 ownership resolver
	 *     (`wc_get_order`) reads the same buyer.
	 *
	 * @param int    $id
	 * @param string $status
	 * @param int    $customer
	 * @return void
	 */
	function sma_p84_seed_order( $id, $status, $customer ) {
		$GLOBALS['sma_p84']['orders'][] = new SMA_P84_Order( $id, $status, $customer );
		sma_commercial_seed_order( (int) $id, (string) $status, [], (int) $customer );
	}
}

if ( ! function_exists( 'wc_get_orders' ) ) {
	/**
	 * WooCommerce order-list double. Answers the `customer` filter only,
	 * exactly like the store API; any other filter is recorded but not
	 * interpreted. `orders_fail` simulates an unavailable store (null).
	 *
	 * @param array $args
	 * @return array<int, SMA_P84_Order>|null
	 */
	function wc_get_orders( $args = [] ) {
		$GLOBALS['sma_p84']['last_orders_args'] = $args;
		if ( $GLOBALS['sma_p84']['orders_fail'] ) {
			return null;
		}

		$customer = isset( $args['customer'] ) ? (int) $args['customer'] : -1;
		$orders   = $GLOBALS['sma_p84']['orders'];
		if ( $customer < 0 ) {
			return $orders;
		}

		$filtered = [];
		foreach ( $orders as $order ) {
			if ( $order->get_customer_id() === $customer ) {
				$filtered[] = $order;
			}
		}

		return $filtered;
	}
}

if ( ! function_exists( 'sma_p84_seed_attribution' ) ) {
	/**
	 * Seeds one attribution record through the REAL gateway writer.
	 *
	 * @param \SMA\Commercial\Shared\CommercialGateway $gateway
	 * @param int    $order
	 * @param string $kind
	 * @param string $status
	 * @param int    $party
	 * @return int
	 */
	function sma_p84_seed_attribution( $gateway, $order, $kind, $status, $party = 20 ) {
		$id = $gateway->insertAttribution( [
			'order'       => (int) $order,
			'product'     => 100 + (int) $order,
			'vendor'      => 5,
			'kind'        => (string) $kind,
			'party'       => (int) $party,
			'agreement'   => 0,
			'assignment'  => 0,
			'sponsorRep'  => 0,
			'sponsorType' => '',
			'status'      => (string) $status,
			'fingerprint' => 'fp-' . $order . '-' . $kind . '-' . $status . '-' . $party,
			'history'     => [],
		] );
		if ( ! is_int( $id ) ) {
			throw new \RuntimeException( 'attribution seed failed' );
		}

		return $id;
	}
}
