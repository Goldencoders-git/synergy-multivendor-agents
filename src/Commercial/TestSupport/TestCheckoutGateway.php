<?php
/**
 * Test-only WooCommerce checkout gateway (Phase 9 acceptance readiness).
 *
 * INERT BY DEFAULT: Plugin wiring registers this gateway class only while
 * the option `sma_e2e_mock_gateway_enabled` is exactly '1'. No real provider
 * is contacted, no credentials exist and no money moves: process_payment()
 * marks the order paid locally and completes it so the approved Woo
 * order-lifecycle instrumentation computes attribution and commission.
 *
 * @package SMA\Commercial\TestSupport
 */

namespace SMA\Commercial\TestSupport;

if ( ! class_exists( '\WC_Payment_Gateway' ) ) {
	return;
}

final class TestCheckoutGateway extends \WC_Payment_Gateway {

	const ID = 'sma_test_gateway';

	public function __construct() {
		$this->id                 = self::ID;
		$this->method_title       = 'SMA Test Gateway';
		$this->method_description = 'Test-only local gateway. No real payment is processed.';
		$this->has_fields         = false;
		$this->supports           = array( 'products' );
		$this->init_form_fields();
		$this->init_settings();
		$this->title       = 'SMA Test Gateway';
		$this->description = 'Test-only local gateway. No real payment is processed.';
		$this->enabled     = 'yes';

		add_action( 'woocommerce_update_options_payment_gateways_' . $this->id, array( $this, 'process_admin_options' ) );
	}

	public function init_form_fields() {
		$this->form_fields = array(
			'enabled'     => array(
				'title'   => 'Enable/Disable',
				'type'    => 'checkbox',
				'label'   => 'Enable SMA Test Gateway',
				'default' => 'no',
			),
			'title'       => array(
				'title'   => 'Title',
				'type'    => 'text',
				'default' => 'SMA Test Gateway',
			),
			'description' => array(
				'title'   => 'Description',
				'type'    => 'textarea',
				'default' => 'Test-only local gateway. No real payment is processed.',
			),
		);
	}

	/**
	 * Confirm the test payment locally and complete the order. Completion
	 * fires the real Woo hook the attribution/commission instrumentation
	 * observes; nothing leaves the machine.
	 *
	 * @param int $order_id
	 * @return array<string,string>
	 */
	public function process_payment( $order_id ) {
		$order = wc_get_order( (int) $order_id );
		if ( ! $order ) {
			return array( 'result' => 'failure' );
		}

		$order->payment_complete( 'sma-test-' . (int) $order->get_id() );
		if ( $order->get_status() !== 'completed' ) {
			$order->update_status( 'completed', 'SMA test gateway: local test payment confirmed' );
		}

		return array(
			'result'   => 'success',
			'redirect' => $order->get_checkout_order_received_url(),
		);
	}
}
