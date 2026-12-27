<?php
/**
 * Test-only Blocks checkout integration for TestCheckoutGateway.
 *
 * INERT BY DEFAULT: registered by Plugin wiring only while
 * `sma_e2e_mock_gateway_enabled` is exactly '1'. It only exposes the local
 * gateway label/description to the Checkout block; server-side payment is
 * handled by the legacy gateway through WooCommerce's Store API legacy path.
 *
 * @package SMA\Commercial\TestSupport
 */

namespace SMA\Commercial\TestSupport;

use Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType;

if ( ! class_exists( AbstractPaymentMethodType::class ) ) {
	return;
}

final class TestCheckoutGatewayIntegration extends AbstractPaymentMethodType {

	protected $name = TestCheckoutGateway::ID;

	public function initialize() {
		$this->settings = array(
			'enabled'     => get_option( 'sma_e2e_mock_gateway_enabled', '0' ),
			'title'       => 'SMA Test Gateway',
			'description' => 'Test-only local gateway. No real payment is processed.',
		);
	}

	public function is_active() {
		return '1' === (string) get_option( 'sma_e2e_mock_gateway_enabled', '0' );
	}

	public function get_payment_method_script_handles() {
		$handle = 'sma-test-checkout-gateway';
		if ( ! wp_script_is( $handle, 'registered' ) ) {
			$plugin_root = dirname( __DIR__, 3 );
			wp_register_script(
				$handle,
				plugins_url( 'assets/js/sma-test-checkout-gateway.js', $plugin_root . '/synergy-multivendor-agents.php' ),
				array( 'wc-blocks-registry', 'wc-settings', 'wp-element' ),
				'1.0.0',
				true
			);
		}

		return array( $handle );
	}

	public function get_payment_method_data() {
		return array(
			'title'       => $this->get_setting( 'title' ),
			'description' => $this->get_setting( 'description' ),
			'supports'    => $this->get_supported_features(),
		);
	}
}
