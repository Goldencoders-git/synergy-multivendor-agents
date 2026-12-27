<?php
/**
 * Framework-free runner for the Phase 6 WooCommerce lifecycle suite.
 *
 * Covers (P6 §12 — order lifecycle): ONE idempotent attach of the four
 * WooCommerce hooks, disabled-module probe no-ops, new-order attribution
 * scan, completed → commission computation, cancelled|failed → typed
 * voiding, refund observation (annotation of registered obligations
 * NEVER re-statuses them), repeated hook invocations never duplicate,
 * and unknown orders fail safe inside the observational cage.
 *
 * Usage:
 *   php tests/unit/run-commercial-woo-lifecycle.php
 *
 * Exit codes: 0 all passed, 1 one or more failures, 2 non-CLI context.
 *
 * @package SMA\Tests\Unit
 */

namespace SMA\Tests\Unit;

use SMA\Commercial\Attribution\AttributionService;
use SMA\Commercial\Attribution\AttributionVocabulary;
use SMA\Commercial\Attribution\CommissionCalculator;
use SMA\Commercial\Attribution\CommissionService;
use SMA\Commercial\Attribution\OrderInstrumentation;
use SMA\Commercial\Affiliates\AffiliateEnrollmentService;
use SMA\Commercial\Affiliates\AffiliateAgreementService;
use SMA\Commercial\Shared\AgreementVocabulary;
use SMA\Commercial\Shared\CommercialGateway;
use SMA\Core\Events\EventDispatcherInterface;
use SMA\Core\Events\EventResult;

const SMA_WOO_EXIT_OK      = 0;
const SMA_WOO_EXIT_FAILURE = 1;
const SMA_WOO_EXIT_ENV     = 2;

if ( PHP_SAPI !== 'cli' ) {
	fwrite( STDERR, "CLI only.\n" );
	exit( SMA_WOO_EXIT_ENV );
}

$plugin_root = dirname( __DIR__, 2 );

require_once $plugin_root . '/tests/unit/support/commercial-wp-stubs.php';

if ( file_exists( $plugin_root . '/vendor/autoload.php' ) ) {
	require_once $plugin_root . '/vendor/autoload.php';
} else {
	foreach ( [
		$plugin_root . '/src/Core/Access/',
		$plugin_root . '/src/Core/Events/',
		$plugin_root . '/src/Core/Identity/',
		$plugin_root . '/src/Core/Logging/',
		$plugin_root . '/src/Core/Modules/',
		$plugin_root . '/src/Core/Contracts/',
		$plugin_root . '/src/Commercial/Shared/',
		$plugin_root . '/src/Commercial/Representatives/',
		$plugin_root . '/src/Commercial/Affiliates/',
		$plugin_root . '/src/Commercial/Marketers/',
		$plugin_root . '/src/Commercial/Attribution/',
	] as $dir ) {
		foreach ( glob( $dir . '*.php' ) as $file ) {
			require_once $file;
		}
	}
}

if ( ! class_exists( WooRecordingDispatcher::class ) ) {
	/**
	 * Records every dispatched event; nothing is really fanned out.
	 */
	class WooRecordingDispatcher implements EventDispatcherInterface {

		/** @var array<int, mixed> */
		public $events = [];

		/**
		 * @param mixed $event
		 * @return EventResult
		 */
		public function dispatch( $event ) {
			$this->events[] = $event;

			return EventResult::notDispatchable( $event->name() );
		}

		/**
		 * @param string   $eventName
		 * @param callable $listener
		 * @return void
		 */
		public function subscribe( $eventName, $listener ) {
			unset( $eventName, $listener );
		}

		/**
		 * @param callable $subscriber
		 * @return void
		 */
		public function registerSubscriber( $subscriber ) {
			unset( $subscriber );
		}

		/**
		 * @param string $eventName
		 * @return int
		 */
		public function listenerCount( $eventName ) {
			unset( $eventName );

			return 0;
		}
	}
}

/**
 * WooCommerce order lifecycle suite.
 */
class WooLifecycleSuiteTests {

	/**
	 * @return array{dispatcher: WooRecordingDispatcher, gateway: CommercialGateway, attribution: AttributionService, commissions: CommissionService}
	 */
	private function world() {
		sma_commercial_reset();
		sma_commercial_seed_role( 'seller', [ 'synergyAgent' => true ] );
		sma_commercial_seed_role( 'representative', [] );
		sma_commercial_seed_user( 10, [ 'seller' ] );
		sma_commercial_seed_user( 20, [] );
		sma_commercial_seed_user( 1, [ 'administrator' ], [ 'manage_options' => true ] );
		sma_commercial_seed_post( 100, 'product', 10 );
		sma_commercial_seed_post( 101, 'product', 10 );
		$GLOBALS['sma_com_options']['synergy_representative_setting'] = [ 'representative_permitted_admin_roles' => [ [ 'id' => 'seller' ] ] ];
		$GLOBALS['sma_com_options']['sma_commercial_modules']               = [
			'representatives' => false,
			'affiliates'      => true,
			'marketers'       => true,
			'attribution'     => true,
		];

		$dispatcher = new WooRecordingDispatcher();
		$gateway    = new CommercialGateway();

		$affiliates         = new AffiliateEnrollmentService( $dispatcher, $gateway );
		$affiliateAgreements = new AffiliateAgreementService( $dispatcher, $gateway, $affiliates );

		$w['attribution'] = new AttributionService( $dispatcher, $gateway );
		$w['commissions'] = new CommissionService( $dispatcher, $gateway, new CommissionCalculator() );

		sma_commercial_set_option( 'sma_commercial_modules', [
			'representatives' => false,
			'affiliates'      => true,
			'marketers'       => true,
			'attribution'     => true,
		] );

		$probe = static function () use ( $gateway ) {
			$state = $gateway->moduleState();
			return isset( $state['attribution'] ) && $state['attribution'] === true;
		};

		OrderInstrumentation::attach( $probe, $w['attribution'], $w['commissions'] );

		return [
			'dispatcher' => $dispatcher,
			'gateway'    => $gateway,
			'attribution' => $w['attribution'],
			'commissions' => $w['commissions'],
		];
	}

	/**
	 * Fixture: an ACTIVE affiliate agreement for vendor 10 / affiliate 20.
	 *
	 * @param array $w
	 * @return void
	 */
	private function seedAffiliateAgreement( array $w ) {
		$affiliates = new AffiliateEnrollmentService( $w['dispatcher'], $w['gateway'] );
		$affiliates->enroll( 20 );
		$agreements = new AffiliateAgreementService( $w['dispatcher'], $w['gateway'], $affiliates );
		$agreements->createAgreement(
			10, 10, 20,
			[ 'payer' => 'vendor', 'commission_mode' => 'additive', 'commission_type' => 'fixed', 'commission_amount' => 5 ],
			[], AgreementVocabulary::STATUS_ACTIVE
		);
	}

	/**
	 * Realistic WooCommerce simulation: the transition hook fires AFTER
	 * the order object reflects the new status, so the fixture store is
	 * updated FIRST.
	 *
	 * @param int    $orderId
	 * @param string $to
	 * @return void
	 */
	private function simulateStatusChange( $orderId, $to ) {
		if ( isset( $GLOBALS['sma_com_orders'][ (int) $orderId ] ) ) {
			$GLOBALS['sma_com_orders'][ (int) $orderId ]['status'] = (string) $to;
		}
	}

	public function testAttachIsIdempotentWithFourHooks() {
		// world() already attached ONCE. Using ONE static instance in this
		// process: a second attach after reset must remain a no-op.
		$w = $this->world();

		$hooks = $w['gateway'];
		OrderInstrumentation::attach( static function () {
			return true;
		}, $w['attribution'], $w['commissions'] );

		$hooks = $GLOBALS['sma_com_hooks'];
		$wc    = [];
		foreach ( $hooks as $entry ) {
			if ( $entry[0] === 'action' && strpos( $entry[1], 'woocommerce_' ) === 0 ) {
				$wc[ $entry[1] ] = true;
			}
		}
		if ( count( $wc ) !== 4 ) {
			throw new \Exception( 'exactly 4 wc actions expected: ' . json_encode( $hooks ) );
		}
		foreach ( OrderInstrumentation::attachedHooks() as $hook ) {
			if ( ! isset( $wc[ $hook ] ) ) {
				throw new \Exception( 'missing hook: ' . $hook );
			}
		}

		// A duplicate attach must NOT add more (idempotent static guard).
		OrderInstrumentation::attach( static function () {
			return true;
		}, $w['attribution'], $w['commissions'] );
		$hooks2 = $GLOBALS['sma_com_hooks'];
		if ( count( $hooks2 ) !== count( $hooks ) ) {
			throw new \Exception( 'duplicate attach must be a no-op' );
		}
	}

	public function testProbeOffIsSilentNoOp() {
		$w = $this->world();
		$this->seedAffiliateAgreement( $w );

		// Disable the module AFTER attach (runtime toggle).
		sma_commercial_set_option( 'sma_commercial_modules', [
			'representatives' => false,
			'affiliates'      => false,
			'marketers'       => false,
			'attribution'     => false,
		] );

		sma_commercial_seed_order( 960, 'processing', [ [ 100, 1, 40.0 ] ] );
		OrderInstrumentation::onNewOrder( 960 );
		OrderInstrumentation::onStatusChanged( 960, 'processing', 'completed' );
		OrderInstrumentation::onStatusChanged( 960, 'completed', 'cancelled' );
		OrderInstrumentation::onOrderRefunded( 960, 55 );

		if ( $w['gateway']->listAttributionIds( [ 'order' => 960 ] ) !== [] ) {
			throw new \Exception( 'disabled module must not attribute' );
		}
		if ( $w['gateway']->listCommissionIds( [ 'order' => 960 ] ) !== [] ) {
			throw new \Exception( 'disabled module must not compute commissions' );
		}
	}

	public function testNewOrderHookScansAttribution() {
		$w = $this->world();
		$this->seedAffiliateAgreement( $w );

		sma_commercial_seed_order( 961, 'processing', [ [ 100, 1, 40.0 ] ] );
		OrderInstrumentation::onNewOrder( 961 );

		$ids = $w['gateway']->listAttributionIds( [ 'order' => 961 ] );
		if ( count( $ids ) !== 1 ) {
			throw new \Exception( 'new order must attribute once: ' . json_encode( $ids ) );
		}
	}

	public function testCompletedHookComputesCommissions() {
		$w = $this->world();
		$this->seedAffiliateAgreement( $w );

		sma_commercial_seed_order( 962, 'processing', [ [ 100, 1, 40.0 ] ] );
		OrderInstrumentation::onNewOrder( 962 );
		$this->simulateStatusChange( 962, 'completed' );
		OrderInstrumentation::onStatusChanged( 962, 'processing', 'completed' );

		$commissions = $w['gateway']->listCommissionIds( [ 'order' => 962 ] );
		if ( count( $commissions ) !== 1 ) {
			throw new \Exception( 'completed order must compute one obligation: ' . json_encode( $commissions ) );
		}
		$ob = $w['gateway']->readCommission( (int) $commissions[0] );
		if ( $ob['status'] !== AttributionVocabulary::COMM_STATUS_CALCULATED ) {
			throw new \Exception( 'calculated status expected: ' . json_encode( $ob ) );
		}
	}

	public function testCancelledAndFailedHookVoidsAttribution() {
		$w = $this->world();
		$this->seedAffiliateAgreement( $w );

		// Cancelled path.
		sma_commercial_seed_order( 963, 'pending', [ [ 100, 1, 40.0 ] ] );
		OrderInstrumentation::onNewOrder( 963 );
		OrderInstrumentation::onStatusChanged( 963, 'pending', 'cancelled' );
		$ids = $w['gateway']->listAttributionIds( [ 'order' => 963 ] );
		if ( count( $ids ) !== 1 ) {
			throw new \Exception( 'cancelled order must still hold its record: ' . json_encode( $ids ) );
		}
		$record = $w['gateway']->readAttribution( (int) $ids[0] );
		if ( $record['status'] !== AttributionVocabulary::ATTR_STATUS_VOIDED ) {
			throw new \Exception( 'cancelled must void the attribution: ' . json_encode( $record ) );
		}

		// Failed path.
		sma_commercial_seed_order( 964, 'pending', [ [ 100, 1, 40.0 ] ] );
		OrderInstrumentation::onNewOrder( 964 );
		OrderInstrumentation::onStatusChanged( 964, 'pending', 'failed' );
		$ids2 = $w['gateway']->listAttributionIds( [ 'order' => 964 ] );
		$record2 = $w['gateway']->readAttribution( (int) $ids2[0] );
		if ( $record2['status'] !== AttributionVocabulary::ATTR_STATUS_VOIDED ) {
			throw new \Exception( 'failed must void the attribution' );
		}

		// AVOIDED mutation: no commissions may ever have been computed.
		if ( $w['gateway']->listCommissionIds( [ 'order' => 963 ] ) !== []
			|| $w['gateway']->listCommissionIds( [ 'order' => 964 ] ) !== [] ) {
			throw new \Exception( 'voided orders must not own obligations' );
		}
	}

	public function testRefundHookObservesLifecycleOnly() {
		$w = $this->world();
		$this->seedAffiliateAgreement( $w );

		sma_commercial_seed_order( 965, 'completed', [ [ 100, 1, 40.0 ] ] );
		OrderInstrumentation::onNewOrder( 965 );
		$this->simulateStatusChange( 965, 'completed' );
		OrderInstrumentation::onStatusChanged( 965, 'processing', 'completed' );

		// Register one obligation (ledger registration path with doubles
		// is covered in the commission suite — fixture it here directly).
		$cid = $w['gateway']->insertCommission( [
			'order' => 965, 'product' => 100, 'attribution' => 0, 'party' => 20,
			'level' => 0, 'agreement' => 1, 'mode' => 'additive', 'type' => 'fixed',
			'amount' => 5.0, 'payer' => 'vendor', 'payerVendor' => 10, 'payerRep' => 0,
			'funding' => 'resolved', 'pool' => 0.0, 'status' => 'registered',
			'basis' => [], 'history' => [],
		] );

		OrderInstrumentation::onOrderRefunded( 965, 87 );

		$attrIds = $w['gateway']->listAttributionIds( [ 'order' => 965 ] );
		$attr    = $w['gateway']->readAttribution( (int) $attrIds[0] );
		if ( $attr['status'] !== AttributionVocabulary::ATTR_STATUS_REFUND ) {
			throw new \Exception( 'refund observation must reach the attribution record: ' . json_encode( $attr ) );
		}
		$ob = $w['gateway']->readCommission( (int) $cid );
		if ( $ob['status'] !== AttributionVocabulary::COMM_STATUS_REGISTERED ) {
			throw new \Exception( 'registered obligations must NEVER be re-statused by refunds: ' . json_encode( $ob ) );
		}
	}

	public function testRepeatedHookInvocationsNeverDuplicate() {
		$w = $this->world();
		$this->seedAffiliateAgreement( $w );

		sma_commercial_seed_order( 966, 'processing', [ [ 100, 1, 40.0 ] ] );
		OrderInstrumentation::onNewOrder( 966 );
		OrderInstrumentation::onNewOrder( 966 );
		OrderInstrumentation::onUpdateOrder( 966 );
		$this->simulateStatusChange( 966, 'completed' );
		OrderInstrumentation::onStatusChanged( 966, 'processing', 'completed' );
		OrderInstrumentation::onStatusChanged( 966, 'completed', 'completed' ); // re-fire.

		if ( count( $w['gateway']->listAttributionIds( [ 'order' => 966 ] ) ) !== 1 ) {
			throw new \Exception( 'one attribution only' );
		}
		if ( count( $w['gateway']->listCommissionIds( [ 'order' => 966 ] ) ) !== 1 ) {
			throw new \Exception( 'one obligation only' );
		}
	}

	public function testUnknownOrderFailsSafeInsideCage() {
		$w = $this->world();

		// No order seeded: every callback must be a contained no-op.
		OrderInstrumentation::onNewOrder( 999999 );
		OrderInstrumentation::onUpdateOrder( 999999 );
		OrderInstrumentation::onStatusChanged( 999999, 'pending', 'completed' );
		OrderInstrumentation::onOrderRefunded( 999999, 1 );

		if ( $w['gateway']->listAttributionIds( [ 'order' => 999999 ] ) !== []
			|| $w['gateway']->listCommissionIds( [ 'order' => 999999 ] ) !== [] ) {
			throw new \Exception( 'unknown orders must create nothing' );
		}
	}
}

/**
 * Reflection-based test runner (test* methods, self-declared only).
 */
final class WooLifecycleRunner {

	/**
	 * @return int
	 */
	public function run() {
		$total     = 0;
		$allPassed = [];
		$allFailed = [];

		$classes = [ WooLifecycleSuiteTests::class ];
		foreach ( $classes as $class ) {
			$ref = new \ReflectionClass( $class );
			echo "[{$class}]\n";
			foreach ( $ref->getMethods( \ReflectionMethod::IS_PUBLIC ) as $method ) {
				$name = $method->getName();
				if ( strpos( $name, 'test' ) !== 0 || $method->getDeclaringClass()->getName() !== $class ) {
					continue;
				}
				$total++;
				$tests = new $class();
				try {
					$tests->{$name}();
					$allPassed[] = $name;
					echo "  [PASS] {$name}\n";
				} catch ( \Throwable $e ) {
					$allFailed[] = [ $name, $e ];
					echo "  [FAIL] {$name}: {$e->getMessage()}\n";
				}
			}
		}

		echo str_repeat( '-', 60 ) . "\n";
		printf( "Passed: %d, Failed: %d, Total: %d\n", count( $allPassed ), count( $allFailed ), $total );

		return count( $allFailed ) > 0 ? SMA_WOO_EXIT_FAILURE : SMA_WOO_EXIT_OK;
	}
}

exit( ( new WooLifecycleRunner() )->run() );
