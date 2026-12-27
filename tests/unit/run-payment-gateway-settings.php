<?php
/**
 * Focused unit test: payment gateway settings (Final Release Readiness).
 *
 * Pins the provider-neutral settings boundary:
 *  - default view exposes the isolated test adapter and never a secret value;
 *  - unknown adapters are refused (400) and resolve fail-closed (null);
 *  - the callback secret is write-only, validated, never returned, and can be
 *    cleared (callbacks stay fail-closed when empty);
 *  - registered adapters without a working adapter filter resolve to null.
 *
 * No WordPress, no database, no network.
 *
 * Usage: php tests/unit/run-payment-gateway-settings.php
 *
 * @package SMA\Tests\Unit
 */

const SMA_GATEWAY_EXIT_OK      = 0;
const SMA_GATEWAY_EXIT_FAILURE = 1;

if ( PHP_SAPI !== 'cli' ) {
	fwrite( STDERR, "CLI only.\n" );
	exit( 2 );
}

$plugin_root = dirname( __DIR__, 2 );
if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', $plugin_root . '/' );
}

if ( ! class_exists( 'WP_Error' ) ) {
	/** Minimal WP_Error. */
	class WP_Error {
		public $code;
		public $message;
		public $data;

		/**
		 * @param string $code    Code.
		 * @param string $message Message.
		 * @param array  $data    Data.
		 */
		public function __construct( $code = '', $message = '', $data = [] ) {
			$this->code    = $code;
			$this->message = $message;
			$this->data    = $data;
		}

		/** @return array */
		public function get_error_data() {
			return $this->data;
		}
	}
}

if ( ! function_exists( 'is_wp_error' ) ) {
	/**
	 * @param mixed $thing Value.
	 * @return bool
	 */
	function is_wp_error( $thing ) {
		return $thing instanceof WP_Error;
	}
}

if ( ! function_exists( 'sanitize_key' ) ) {
	/**
	 * @param string $value Value.
	 * @return string
	 */
	function sanitize_key( $value ) {
		return strtolower( preg_replace( '/[^a-z0-9_\-]/i', '', (string) $value ) );
	}
}

if ( ! function_exists( 'apply_filters' ) ) {
	/**
	 * @param string $tag  Tag.
	 * @param mixed  $value Value.
	 * @return mixed
	 */
	function apply_filters( $tag, $value ) {
		global $sma_test_filters;
		$sma_test_filters = isset( $sma_test_filters ) ? $sma_test_filters : [];
		if ( ! isset( $sma_test_filters[ $tag ] ) ) {
			return $value;
		}
		$args = func_get_args();
		foreach ( $sma_test_filters[ $tag ] as $callback ) {
			$value = call_user_func_array( $callback, array_merge( [ $value ], array_slice( $args, 2 ) ) );
		}
		return $value;
	}
}

if ( ! function_exists( 'get_option' ) ) {
	/**
	 * @param string $name    Name.
	 * @param mixed  $default Default.
	 * @return mixed
	 */
	function get_option( $name, $default = false ) {
		global $sma_test_options;
		$sma_test_options = isset( $sma_test_options ) ? $sma_test_options : [];
		return array_key_exists( $name, $sma_test_options ) ? $sma_test_options[ $name ] : $default;
	}
}

if ( ! function_exists( 'update_option' ) ) {
	/**
	 * @param string $name     Name.
	 * @param mixed  $value    Value.
	 * @param mixed  $autoload Autoload.
	 * @return bool
	 */
	function update_option( $name, $value, $autoload = null ) {
		global $sma_test_options;
		unset( $autoload );
		$sma_test_options = isset( $sma_test_options ) ? $sma_test_options : [];
		$sma_test_options[ $name ] = $value;
		return true;
	}
}

if ( ! function_exists( 'rest_url' ) ) {
	/**
	 * @param string $path Path.
	 * @return string
	 */
	function rest_url( $path = '' ) {
		return 'https://example.test/wp-json/' . ltrim( (string) $path, '/' );
	}
}

require_once $plugin_root . '/src/Commercial/Settlement/PaymentAdapterInterface.php';
require_once $plugin_root . '/src/Commercial/Settlement/TestPaymentAdapter.php';
require_once $plugin_root . '/src/Commercial/Settlement/PaymentGatewaySettings.php';

use SMA\Commercial\Settlement\PaymentGatewaySettings;
use SMA\Commercial\Settlement\TestPaymentAdapter;

$failures = 0;
$checks   = 0;

/**
 * @param bool   $condition Condition.
 * @param string $label     Label.
 * @return void
 */
function check( $condition, $label ) {
	global $failures, $checks;
	$checks++;
	if ( $condition ) {
		echo "[PASS] {$label}\n";
		return;
	}
	$failures++;
	echo "[FAIL] {$label}\n";
}

global $sma_test_options, $sma_test_filters;
$sma_test_options = [];
$sma_test_filters = [];

/* Default view. */
$view = PaymentGatewaySettings::view();
check( 'test_adapter' === $view['adapter'], 'default adapter is the test adapter' );
check( true === $view['adapter_available'], 'the default adapter is available' );
check( false === $view['callback_secret_configured'], 'no secret is configured by default' );
check( false === $view['real_gateway_connected'], 'real gateway is never reported connected' );
check( false !== strpos( $view['callback_url'], 'sma-commercial/v1/settlement/payment/callback' ), 'callback URL is the settlement payment callback' );
check( false === array_key_exists( 'callback_secret', $view ), 'view has no callback_secret field' );
check( ! isset( $view['adapters'][1] ), 'only the built-in test adapter ships' );

/* Unknown adapter refused. */
$bad = PaymentGatewaySettings::save( [ 'adapter' => 'evil_gateway', 'callback_secret' => '', 'clear_secret' => false ] );
check( is_wp_error( $bad ), 'unknown adapter is refused' );
check( 400 === $bad->get_error_data()['status'], 'unknown adapter refusal is 400' );
check( 'sma_payment_gateway_invalid_adapter' === $bad->code, 'unknown adapter refusal names the code' );

/* Secret validation. */
$short = PaymentGatewaySettings::save( [ 'adapter' => 'test_adapter', 'callback_secret' => 'short', 'clear_secret' => false ] );
check( is_wp_error( $short ) && 400 === $short->get_error_data()['status'], 'a short secret is refused with 400' );
$ctrl = PaymentGatewaySettings::save( [ 'adapter' => 'test_adapter', 'callback_secret' => str_repeat( 'a', 20 ) . "\n", 'clear_secret' => false ] );
check( is_wp_error( $ctrl ), 'a secret with a control character is refused' );
check( '' === PaymentGatewaySettings::callbackSecret(), 'refused writes do not store a secret' );

/* Valid save; secret never returned. */
$secret = 'Sma-Test-Callback-Secret-2026!';
$saved  = PaymentGatewaySettings::save( [ 'adapter' => 'test_adapter', 'callback_secret' => $secret, 'clear_secret' => false ] );
check( is_array( $saved ) && true === $saved['saved'], 'a valid save succeeds' );
check( true === $saved['secret_changed'], 'secret change reported' );
check( true === $saved['callback_secret_configured'], 'view reports the secret configured' );
check( false === strpos( json_encode( $saved ), $secret ), 'the save response never contains the secret value' );
check( $secret === get_option( 'sma_commercial_payment_callback_secret', '' ), 'the secret is stored in the option' );

/* Empty secret keeps the stored value. */
$kept = PaymentGatewaySettings::save( [ 'adapter' => 'test_adapter', 'callback_secret' => '', 'clear_secret' => false ] );
check( is_array( $kept ) && true === $kept['callback_secret_configured'], 'an empty secret keeps the stored secret' );
check( $secret === PaymentGatewaySettings::callbackSecret(), 'stored secret is unchanged' );

/* Clear removes the secret. */
$cleared = PaymentGatewaySettings::save( [ 'adapter' => 'test_adapter', 'callback_secret' => '', 'clear_secret' => true ] );
check( is_array( $cleared ) && true === $cleared['secret_cleared'] && false === $cleared['callback_secret_configured'], 'clear_secret removes the secret' );
check( '' === PaymentGatewaySettings::callbackSecret(), 'cleared secret is empty (callbacks fail closed)' );

/* Adapter resolution. */
check( PaymentGatewaySettings::configuredAdapter() instanceof TestPaymentAdapter, 'configured adapter resolves to the test adapter' );
check( null === PaymentGatewaySettings::adapterFor( 'unknown_adapter' ), 'an unknown adapter resolves to null (fail-closed)' );
check( null === PaymentGatewaySettings::adapterFor( '' ), 'an empty adapter resolves to null' );
check( null === PaymentGatewaySettings::adapterFor( '../evil' ), 'a malformed adapter id resolves to null' );

/* A registered adapter without an adapter factory still fails closed. */
$sma_test_filters['sma_commercial_payment_adapters'][] = static function ( $adapters ) {
	$adapters['custom_provider'] = [
		'id'         => 'custom_provider',
		'label'      => 'Custom provider (registered in test)',
		'mode'       => 'test',
		'production' => false,
	];
	return $adapters;
};
$registered = PaymentGatewaySettings::availableAdapters();
check( isset( $registered['custom_provider'] ), 'a registered adapter appears in availableAdapters' );
check( null === PaymentGatewaySettings::adapterFor( 'custom_provider' ), 'a registered adapter without a factory resolves to null (fail-closed)' );

/* Corrupt stored adapter: view marks unavailable, resolution fails closed. */
update_option( PaymentGatewaySettings::OPTION_ADAPTER, 'corrupt value!', false );
$corrupt = PaymentGatewaySettings::view();
check( false === $corrupt['adapter_available'], 'a corrupt stored adapter is reported unavailable' );
check( null === PaymentGatewaySettings::configuredAdapter(), 'a corrupt stored adapter resolves to null, never the test adapter' );

echo "------------------------------------------------------------\n";
echo 'Passed: ' . ( $checks - $failures ) . ', Failed: ' . $failures . ', Total: ' . $checks . "\n";
exit( $failures > 0 ? SMA_GATEWAY_EXIT_FAILURE : SMA_GATEWAY_EXIT_OK );
