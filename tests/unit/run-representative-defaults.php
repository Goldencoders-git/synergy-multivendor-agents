<?php
/**
 * Focused unit test: representative defaults (PO-ADMIN-02).
 *
 * Pins the three layers, the precedence order, the validation rules and the
 * central promise: a default never rewrites an existing value. The test uses
 * in-memory option stubs, so it runs without WordPress.
 *
 * Usage: php tests/unit/run-representative-defaults.php
 *
 * @package SMA\Tests\Unit
 */

const SMA_DEFAULTS_EXIT_OK      = 0;
const SMA_DEFAULTS_EXIT_FAILURE = 1;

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

if ( ! function_exists( '__' ) ) {
	/**
	 * @param string $text   Text.
	 * @param string $domain Domain.
	 * @return string
	 */
	function __( $text, $domain = '' ) {
		unset( $domain );
		return $text;
	}
}

if ( ! function_exists( 'sanitize_text_field' ) ) {
	/**
	 * @param string $value Value.
	 * @return string
	 */
	function sanitize_text_field( $value ) {
		return trim( preg_replace( '/\s+/', ' ', (string) $value ) );
	}
}

if ( ! function_exists( 'get_option' ) ) {
	/**
	 * @param string $name    Option name.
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
	 * @param string $name     Option name.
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

require_once $plugin_root . '/src/AdminApp/RepresentativeDefaults.php';

use SMA\AdminApp\RepresentativeDefaults;

$failures = 0;
$checks   = 0;

/**
 * @param bool   $condition
 * @param string $label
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

/**
 * Resets the option store.
 *
 * @return void
 */
function reset_store() {
	global $sma_test_options;
	$sma_test_options = [];
}

/* The declared precedence, highest first. */
check(
	[ 'representatives', 'principals', 'system' ] === RepresentativeDefaults::precedence(),
	'precedence is representative -> principal -> system'
);

/* System layer only. */
reset_store();
RepresentativeDefaults::save( 'system', 0, [ 'label' => 'Agent', 'commission_type' => 'percent', 'commission' => '5' ] );
$effective = RepresentativeDefaults::effective( 0, 0 );
check( 'Agent' === $effective['label']['value'], 'the system label answers with no overrides' );
check( 'system' === $effective['label']['source'], 'the source is reported as system' );

/* Principal override wins over the system layer. */
RepresentativeDefaults::save( 'principals', 12, [ 'commission' => '7.5' ] );
$effective = RepresentativeDefaults::effective( 12, 0 );
check( '7.5' === $effective['commission']['value'], 'the principal value wins' );
check( 'principals' === $effective['commission']['source'], 'the source is reported as principals' );
check( 'Agent' === $effective['label']['value'], 'an unset principal field inherits the system value' );
check( 'system' === $effective['label']['source'], 'the inherited field reports the system source' );

/* A representative override wins over the principal layer. */
RepresentativeDefaults::save( 'representatives', 44, [ 'commission' => '9' ] );
$effective = RepresentativeDefaults::effective( 12, 44 );
check( '9' === $effective['commission']['value'], 'the representative value wins' );
check( 'representatives' === $effective['commission']['source'], 'the source is reported as representatives' );

/* A different representative is unaffected. */
$other = RepresentativeDefaults::effective( 12, 45 );
check( '7.5' === $other['commission']['value'], 'another representative still resolves the principal value' );

/* Clearing every field removes the override (inherit). */
RepresentativeDefaults::save( 'representatives', 44, [ 'label' => '', 'commission_type' => '', 'commission' => '' ] );
$effective = RepresentativeDefaults::effective( 12, 44 );
check( '7.5' === $effective['commission']['value'], 'a cleared override falls back to the principal layer' );
check( ! isset( RepresentativeDefaults::store()['representatives']['44'] ), 'the empty override is removed from storage' );

/* Validation. */
reset_store();
check( is_wp_error( RepresentativeDefaults::save( 'nowhere', 0, [] ) ), 'an unknown scope is refused' );
check( is_wp_error( RepresentativeDefaults::save( 'principals', 0, [ 'commission' => '1' ] ) ), 'a missing target id is refused' );
check( is_wp_error( RepresentativeDefaults::save( 'system', 0, [ 'commission_type' => 'magic' ] ) ), 'an unknown commission type is refused' );
check( is_wp_error( RepresentativeDefaults::save( 'system', 0, [ 'commission' => '-1' ] ) ), 'a negative commission is refused' );
check( is_wp_error( RepresentativeDefaults::save( 'system', 0, [ 'commission' => 'abc' ] ) ), 'a non-numeric commission is refused' );
check( ! is_wp_error( RepresentativeDefaults::save( 'system', 0, [ 'commission' => '0' ] ) ), 'zero commission is allowed' );

/* The values a new record would receive. */
reset_store();
RepresentativeDefaults::save( 'system', 0, [ 'label' => 'Agent', 'commission_type' => 'fixed', 'commission' => '2' ] );
RepresentativeDefaults::save( 'principals', 7, [ 'commission_type' => 'percent' ] );
$new = RepresentativeDefaults::for_new_representative( 7 );
check( 'Agent' === $new['label'], 'a new record inherits the system label' );
check( 'percent' === $new['commission_type'], 'a new record inherits the principal override' );
check( '2' === $new['commission'], 'a new record inherits the system commission' );

/* A default never writes to a record: the class has no user/meta API. */
$source = file_get_contents( $plugin_root . '/src/AdminApp/RepresentativeDefaults.php' );
check( false === strpos( $source, 'update_user_meta' ), 'the defaults model never writes user meta' );
check( false === strpos( $source, 'update_post_meta' ), 'the defaults model never writes a record' );
check( false === strpos( $source, "update_option( 'synergy_representative_setting'" ), 'the legacy option is read, never written' );

echo "------------------------------------------------------------\n";
echo 'Passed: ' . ( $checks - $failures ) . ', Failed: ' . $failures . ', Total: ' . $checks . "\n";
exit( $failures > 0 ? SMA_DEFAULTS_EXIT_FAILURE : SMA_DEFAULTS_EXIT_OK );
