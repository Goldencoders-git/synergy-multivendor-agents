<?php
/**
 * Framework-free runner for the Phase 6 commercial COMMISSION suite.
 *
 * Covers (P6 §12 — commission): completed-only eligibility trigger,
 * fixed (flat per item row) + percent (discounted line_total × amount)
 * legacy calculator semantics, additive per-level chain (enrollment +
 * agreement gates, level 0 = source, bounded walk), shared-pool
 * reconciliation (Σ allocations == pool; short chain leaves the
 * remainder unallocated), unconfigured distribution → pool_pending
 * parking + frozen re-compute, funding matrix (vendor /
 * representative / both_split_unresolved / pending_funding), zero
 * amount + zero basis skips, duplicate compute freeze, and the
 * registerComputed financial paths (committed / duplicate anchor /
 * denied / unauthenticated / boundary unavailable) against the REAL
 * P4.6 FinancialEngine with test doubles for identity/authorization.
 *
 * Usage:
 *   php tests/unit/run-commercial-commission.php
 *
 * Exit codes: 0 all passed, 1 one or more failures, 2 non-CLI context.
 *
 * @package SMA\Tests\Unit
 */

namespace SMA\Tests\Unit;

use SMA\Commercial\Attribution\AttributionModule;
use SMA\Commercial\Attribution\AttributionService;
use SMA\Commercial\Attribution\AttributionVocabulary;
use SMA\Commercial\Attribution\CommissionService;
use SMA\Commercial\Marketers\MarketerEnrollmentService;
use SMA\Commercial\Marketers\MarketerAgreementService;
use SMA\Commercial\Marketers\NetworkAssignmentService;
use SMA\Commercial\Affiliates\AffiliateEnrollmentService;
use SMA\Commercial\Affiliates\AffiliateAgreementService;
use SMA\Commercial\Shared\AgreementVocabulary;
use SMA\Commercial\Shared\CommercialGateway;
use SMA\Core\Access\AccessDecision;
use SMA\Core\Access\PermissionCheckerInterface;
use SMA\Core\Events\EventDispatcherInterface;
use SMA\Core\Events\EventResult;
use SMA\Core\Financial\FinancialEngine;
use SMA\Core\Identity\IdentityInterface;
use SMA\Core\Logging\Logger;

const SMA_COMM_EXIT_OK      = 0;
const SMA_COMM_EXIT_FAILURE = 1;
const SMA_COMM_EXIT_ENV     = 2;

if ( PHP_SAPI !== 'cli' ) {
	fwrite( STDERR, "CLI only.\n" );
	exit( SMA_COMM_EXIT_ENV );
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

if ( ! class_exists( CommissionRecordingDispatcher::class ) ) {
	/**
	 * Records every dispatched event; nothing is really fanned out.
	 */
	class CommissionRecordingDispatcher implements EventDispatcherInterface {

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

if ( ! class_exists( FinIdentityDouble::class ) ) {
	/** Identity double with a programmable capability map. */
	class FinIdentityDouble implements IdentityInterface {

		public $userId;
		public $caps = [];

		public function __construct( $userId = 0, array $caps = [] ) {
			$this->userId = (int) $userId;
			$this->caps   = $caps;
		}

		public function id() {
			return $this->userId;
		}

		public function isLoggedIn() {
			return $this->userId !== 0;
		}

		public function user() {
			return null;
		}

		public function can( $capability ) {
			return (bool) ( isset( $this->caps[ $capability ] ) && $this->caps[ $capability ] );
		}
	}
}

if ( ! class_exists( FinAuthorizerDouble::class ) ) {
	/** Authorization double reflecting the identity caps, fail-closed. */
	class FinAuthorizerDouble implements PermissionCheckerInterface {

		public function requireCapability( $capability, IdentityInterface $identity = null ) {
			if ( $identity === null || ! $identity->isLoggedIn() ) {
				return new AccessDecision( AccessDecision::STATUS_UNAUTHENTICATED, 'no identity' );
			}
			if ( ! is_string( $capability ) || $capability === '' || ! $identity->can( $capability ) ) {
				return new AccessDecision( AccessDecision::STATUS_DENIED, 'capability' );
			}

			return new AccessDecision( AccessDecision::STATUS_ALLOWED, 'capability' );
		}

		/**
		 * Transport gate: not consumed by the engine.
		 *
		 * @param string $nonce
		 * @param string $action
		 * @param string $capability
		 * @return AccessDecision
		 */
		public function requireNonceGate( $nonce, $action, $capability, IdentityInterface $identity = null ) {
			unset( $nonce, $action, $capability );
			if ( $identity === null || ! $identity->isLoggedIn() ) {
				return new AccessDecision( AccessDecision::STATUS_UNAUTHENTICATED, 'no identity' );
			}

			return new AccessDecision( AccessDecision::STATUS_DENIED, 'nonce' );
		}
	}
}

/**
 * Commission suite. Fixtures: vendors 10/11 (sellers) with products
 * 100/101 and 105; affiliate 20; marketers 30→31 chain; admin 1.
 */
class CommissionSuiteTests {

	/** @var int Frozen ledger counter (per-process, engine-local). */
	private $seq = 0;

	/**
	 * @return array{dispatcher: CommissionRecordingDispatcher, gateway: CommercialGateway, affiliates: AffiliateEnrollmentService, affiliateAgreements: AffiliateAgreementService, marketers: MarketerEnrollmentService, marketerAgreements: MarketerAgreementService, assignments: NetworkAssignmentService, attribution: AttributionService}
	 */
	private function world() {
		sma_commercial_reset();
		$this->seq = 0;
		sma_commercial_seed_role( 'seller', [ 'synergyAgent' => true ] );
		sma_commercial_seed_role( 'representative', [] );
		sma_commercial_seed_user( 10, [ 'seller' ] );
		sma_commercial_seed_user( 11, [ 'seller' ] );
		sma_commercial_seed_user( 20, [] );
		sma_commercial_seed_user( 30, [] );
		sma_commercial_seed_user( 31, [] );
		sma_commercial_seed_user( 55, [ 'representative' ] );
		sma_commercial_seed_user( 1, [ 'administrator' ], [ 'manage_options' => true ] );
		sma_commercial_seed_post( 100, 'product', 10 );
		sma_commercial_seed_post( 101, 'product', 10 );
		sma_commercial_seed_post( 105, 'product', 11 );
		$GLOBALS['sma_com_options']['synergy_representative_setting'] = [ 'representative_permitted_admin_roles' => [ [ 'id' => 'seller' ] ] ];
		$GLOBALS['sma_com_options']['sma_commercial_modules']               = [
			'representatives' => false,
			'affiliates'      => true,
			'marketers'       => true,
			'attribution'     => true,
		];

		$dispatcher        = new CommissionRecordingDispatcher();
		$gateway           = new CommercialGateway();
		$affiliates        = new AffiliateEnrollmentService( $dispatcher, $gateway );
		$affiliateAgreements = new AffiliateAgreementService( $dispatcher, $gateway, $affiliates );
		$marketers         = new MarketerEnrollmentService( $dispatcher, $gateway );
		$marketerAgreements = new MarketerAgreementService( $dispatcher, $gateway, $marketers );
		$assignments       = new NetworkAssignmentService( $dispatcher, $gateway, $marketerAgreements );
		$attribution       = new AttributionService( $dispatcher, $gateway );

		return [
			'dispatcher'          => $dispatcher,
			'gateway'             => $gateway,
			'affiliates'          => $affiliates,
			'affiliateAgreements' => $affiliateAgreements,
			'marketers'           => $marketers,
			'marketerAgreements'  => $marketerAgreements,
			'assignments'         => $assignments,
			'attribution'         => $attribution,
		];
	}

	/* ---- Trigger gate ---- */

	public function testCompletedStatusIsTheOnlyTrigger() {
		$w = $this->world();
		$w['affiliates']->enroll( 20 );
		$w['affiliateAgreements']->createAgreement( 10, 10, 20, [ 'payer' => 'vendor' ], [], AgreementVocabulary::STATUS_ACTIVE );

		sma_commercial_seed_order( 940, 'processing', [ [ 100, 2, 50.0 ] ] );
		$w['attribution']->recordForOrder( 940 );

		$service = new CommissionService( $w['dispatcher'], $w['gateway'], new \SMA\Commercial\Attribution\CommissionCalculator() );
		$out     = $service->computeForOrder( 940 );
		if ( ! $out->isSuccess() ) {
			throw new \Exception( 'non-completed status must be a typed no-op, not failure: ' . $out->code() );
		}
		if ( $out->value()['action'] !== 'skipped_status' ) {
			throw new \Exception( 'processing order must be skipped: ' . json_encode( $out->value() ) );
		}
		if ( $w['gateway']->listCommissionIds( [ 'order' => 940 ] ) !== [] ) {
			throw new \Exception( 'no obligations may exist without completion' );
		}
	}

	public function testUnknownOrderFailsTyped() {
		$w         = $this->world();
		$service   = new CommissionService( $w['dispatcher'], $w['gateway'], new \SMA\Commercial\Attribution\CommissionCalculator() );
		$out       = $service->computeForOrder( 777777 );
		if ( $out->isSuccess() || $out->code() !== AttributionVocabulary::ERR_UNKNOWN_ORDER ) {
			throw new \Exception( 'unknown order must fail typed: ' . json_encode( $out ) );
		}
	}

	/* ---- Calculator semantics ---- */

	public function testFixedIsFlatPerRow() {
		$w = $this->world();
		$w['affiliates']->enroll( 20 );
		$w['affiliateAgreements']->createAgreement(
			10, 10, 20,
			[ 'payer' => 'vendor', 'commission_mode' => 'additive', 'commission_type' => 'fixed', 'commission_amount' => 5 ],
			[], AgreementVocabulary::STATUS_ACTIVE
		);

		sma_commercial_seed_order( 941, 'completed', [ [ 100, 2, 50.0 ] ] );
		$w['attribution']->recordForOrder( 941 );

		$service = new CommissionService( $w['dispatcher'], $w['gateway'], new \SMA\Commercial\Attribution\CommissionCalculator() );
		$out     = $service->computeForOrder( 941 );
		if ( count( $out->value()['commissions'] ) !== 1 ) {
			throw new \Exception( 'one obligation expected: ' . json_encode( $out->value() ) );
		}
		$obligation = $w['gateway']->readCommission( (int) $out->value()['commissions'][0] );
		// Legacy `$row_total = $amount`: flat per row regardless of qty/total.
		if ( (float) $obligation['amount'] !== 5.0 ) {
			throw new \Exception( 'fixed amount must be flat 5.0: ' . json_encode( $obligation ) );
		}
		if ( $obligation['type'] !== 'fixed'
			|| $obligation['basis']['rounding'] !== 'none'
			|| (float) $obligation['basis']['line_total'] !== 50.0
			|| (int) $obligation['basis']['quantity'] !== 2
			|| (float) $obligation['basis']['amount_param'] !== 5.0 ) {
			throw new \Exception( 'fixed basis shape wrong: ' . json_encode( $obligation['basis'] ) );
		}
	}

	public function testPercentUsesDiscountedLineTotalWithoutRounding() {
		$w = $this->world();
		$w['affiliates']->enroll( 20 );
		$w['affiliateAgreements']->createAgreement(
			10, 10, 20,
			[ 'payer' => 'vendor', 'commission_mode' => 'additive', 'commission_type' => 'percent', 'commission_amount' => 10 ],
			[], AgreementVocabulary::STATUS_ACTIVE
		);

		sma_commercial_seed_order( 942, 'completed', [ [ 100, 1, 33.25 ] ] );
		$w['attribution']->recordForOrder( 942 );

		$calculator = new \SMA\Commercial\Attribution\CommissionCalculator();
		$service    = new CommissionService( $w['dispatcher'], $w['gateway'], $calculator );
		$out        = $service->computeForOrder( 942 );
		$obligation = $w['gateway']->readCommission( (int) $out->value()['commissions'][0] );
		$expected   = 33.25 * ( 10 / 100 );
		if ( abs( (float) $obligation['amount'] - $expected ) > 1e-12 ) {
			throw new \Exception( 'percent must be line_total*(amount/100) unrounded: ' . json_encode( $obligation ) );
		}
		if ( $obligation['basis']['rounding'] !== 'none' || $obligation['basis']['line_total'] !== 33.25 ) {
			throw new \Exception( 'percent basis must record line_total + rounding=none' );
		}
	}

	/* ---- Additive chain ---- */

	public function testAdditiveChainWalksEnrolledAncestors() {
		$w = $this->world();
		$w['marketers']->enroll( 30 );
		$w['marketers']->enroll( 31 );
		$w['marketers']->setParent( 31, 30, 31 ); // child 30's parent → 31.

		// Root agreement (source): additive percent commission.
		$rootAgreement = $w['marketerAgreements']->createAgreement(
			10, 10, 30, AgreementVocabulary::SPONSOR_VENDOR,
			[ 'payer' => 'vendor', 'commission_mode' => 'additive', 'commission_type' => 'fixed', 'commission_amount' => 6, 'eligible_products' => [ 100 ] ],
			[], AgreementVocabulary::STATUS_ACTIVE
		);
		$w['assignments']->createAssignment( 10, (int) $rootAgreement->value()['id'], 100, 30 );

		// Ancestor agreement for 31: additive 4 fixed.
		$w['marketerAgreements']->createAgreement(
			10, 10, 31, AgreementVocabulary::SPONSOR_VENDOR,
			[ 'payer' => 'vendor', 'commission_mode' => 'additive', 'commission_type' => 'fixed', 'commission_amount' => 4, 'eligible_products' => [ 100 ] ],
			[], AgreementVocabulary::STATUS_ACTIVE
		);

		sma_commercial_seed_order( 943, 'completed', [ [ 100, 1, 100.0 ] ] );
		$w['attribution']->recordForOrder( 943 );

		$service = new CommissionService( $w['dispatcher'], $w['gateway'], new \SMA\Commercial\Attribution\CommissionCalculator() );
		$out     = $service->computeForOrder( 943 );
		if ( count( $out->value()['commissions'] ) !== 2 ) {
			throw new \Exception( 'two chain obligations expected: ' . json_encode( $out->value() ) );
		}

		$levels = [];
		foreach ( $out->value()['commissions'] as $cid ) {
			$ob = $w['gateway']->readCommission( (int) $cid );
			$levels[ (int) $ob['level'] ] = $ob;
		}
		if ( ! isset( $levels[0], $levels[1] ) ) {
			throw new \Exception( 'levels 0 and 1 expected: ' . json_encode( $levels ) );
		}
		if ( (int) $levels[0]['party'] !== 30 || (float) $levels[0]['amount'] !== 6.0 ) {
			throw new \Exception( 'level 0 = attribution ROOT with own terms: ' . json_encode( $levels[0] ) );
		}
		if ( (int) $levels[1]['party'] !== 31 || (float) $levels[1]['amount'] !== 4.0 ) {
			throw new \Exception( 'level 1 = enrolled parent with own terms: ' . json_encode( $levels[1] ) );
		}
	}

	public function testChainStopsWithoutActiveAncestorAgreement() {
		$w = $this->world();
		$w['marketers']->enroll( 30 );
		$w['marketers']->enroll( 31 );
		$w['marketers']->setParent( 31, 30, 31 );
		// NO agreement for 31 at all.

		$rootAgreement = $w['marketerAgreements']->createAgreement(
			10, 10, 30, AgreementVocabulary::SPONSOR_VENDOR,
			[ 'payer' => 'vendor', 'commission_mode' => 'additive', 'commission_type' => 'fixed', 'commission_amount' => 6, 'eligible_products' => [ 100 ] ],
			[], AgreementVocabulary::STATUS_ACTIVE
		);
		$w['assignments']->createAssignment( 10, (int) $rootAgreement->value()['id'], 100, 30 );

		sma_commercial_seed_order( 944, 'completed', [ [ 100, 1, 100.0 ] ] );
		$w['attribution']->recordForOrder( 944 );

		$service = new CommissionService( $w['dispatcher'], $w['gateway'], new \SMA\Commercial\Attribution\CommissionCalculator() );
		$out     = $service->computeForOrder( 944 );
		if ( count( $out->value()['commissions'] ) !== 1 ) {
			throw new \Exception( 'walk must stop at the first non-qualifying ancestor: ' . json_encode( $out->value() ) );
		}
	}

	public function testAffiliateChainsAreLevelZeroOnly() {
		$w = $this->world();
		$w['affiliates']->enroll( 20 );
		$w['affiliates']->enroll( 30 );
		$w['marketers']->setParent( 20, 20, 30 ); // an affiliate has no hierarchy — ignored.
		$w['affiliateAgreements']->createAgreement(
			10, 10, 20,
			[ 'payer' => 'vendor', 'commission_mode' => 'additive', 'commission_type' => 'fixed', 'commission_amount' => 5 ],
			[], AgreementVocabulary::STATUS_ACTIVE
		);

		sma_commercial_seed_order( 945, 'completed', [ [ 100, 1, 80.0 ] ] );
		$w['attribution']->recordForOrder( 945 );

		$service = new CommissionService( $w['dispatcher'], $w['gateway'], new \SMA\Commercial\Attribution\CommissionCalculator() );
		$out     = $service->computeForOrder( 945 );
		if ( count( $out->value()['commissions'] ) !== 1 ) {
			throw new \Exception( 'affiliate chains must be exactly level 0: ' . json_encode( $out->value() ) );
		}
		$ob = $w['gateway']->readCommission( (int) $out->value()['commissions'][0] );
		if ( (int) $ob['level'] !== 0 ) {
			throw new \Exception( 'level must be 0' );
		}
	}

	/* ---- Shared pool ---- */

	public function testPoolDistributionSumsToPool() {
		$w = $this->world();
		$GLOBALS['sma_com_options']['sma_commission_pool_distribution'] = [ 0 => 0.6, 1 => 0.4 ];

		$w['marketers']->enroll( 30 );
		$w['marketers']->enroll( 31 );
		$w['marketers']->setParent( 31, 30, 31 );
		$rootAgreement = $w['marketerAgreements']->createAgreement(
			10, 10, 30, AgreementVocabulary::SPONSOR_VENDOR,
			[ 'payer' => 'vendor', 'commission_mode' => 'shared_pool', 'commission_type' => 'percent', 'commission_amount' => 10, 'eligible_products' => [ 100 ] ],
			[], AgreementVocabulary::STATUS_ACTIVE
		);
		$w['assignments']->createAssignment( 10, (int) $rootAgreement->value()['id'], 100, 30 );
		$w['marketerAgreements']->createAgreement(
			10, 10, 31, AgreementVocabulary::SPONSOR_VENDOR,
			[ 'payer' => 'vendor', 'eligible_products' => [ 100 ] ],
			[], AgreementVocabulary::STATUS_ACTIVE
		);

		sma_commercial_seed_order( 946, 'completed', [ [ 100, 1, 50.0 ] ] );
		$w['attribution']->recordForOrder( 946 );

		$service = new CommissionService( $w['dispatcher'], $w['gateway'], new \SMA\Commercial\Attribution\CommissionCalculator() );
		$out     = $service->computeForOrder( 946 );
		$commissions = $out->value()['commissions'];
		if ( count( $commissions ) !== 2 ) {
			throw new \Exception( 'pool must reach levels 0+1: ' . json_encode( $out->value() ) );
		}

		$sum = 0.0;
		foreach ( $commissions as $cid ) {
			$ob   = $w['gateway']->readCommission( (int) $cid );
			$sum += (float) $ob['amount'];
		}
		if ( abs( $sum - 5.0 ) > 1e-9 ) {
			throw new \Exception( 'Σ allocations == pool (5.0) required: ' . $sum );
		}
	}

	public function testUnconfiguredPoolParksPendingAndFreezes() {
		$w = $this->world();
		// NO sma_commission_pool_distribution option at all.

		$w['marketers']->enroll( 30 );
		$rootAgreement = $w['marketerAgreements']->createAgreement(
			10, 10, 30, AgreementVocabulary::SPONSOR_VENDOR,
			[ 'payer' => 'vendor', 'commission_mode' => 'shared_pool', 'commission_type' => 'fixed', 'commission_amount' => 7, 'eligible_products' => [ 100 ] ],
			[], AgreementVocabulary::STATUS_ACTIVE
		);
		$w['assignments']->createAssignment( 10, (int) $rootAgreement->value()['id'], 100, 30 );

		sma_commercial_seed_order( 947, 'completed', [ [ 100, 1, 70.0 ] ] );
		$w['attribution']->recordForOrder( 947 );

		$service = new CommissionService( $w['dispatcher'], $w['gateway'], new \SMA\Commercial\Attribution\CommissionCalculator() );
		$out     = $service->computeForOrder( 947 );
		if ( count( $out->value()['pool_pending'] ) !== 1 ) {
			throw new \Exception( 'unconfigured pool must park ONE pool_pending: ' . json_encode( $out->value() ) );
		}
		$ob = $w['gateway']->readCommission( (int) $out->value()['pool_pending'][0] );
		if ( $ob['status'] !== AttributionVocabulary::COMM_STATUS_POOL_PENDING
			|| $ob['mode'] !== 'shared_pool'
			|| (float) $ob['pool'] !== 7.0 ) {
			throw new \Exception( 'parked pool shape wrong: ' . json_encode( $ob ) );
		}

		// The parked obligation FREEZES re-computation (no duplicates).
		$again = $service->computeForOrder( 947 );
		if ( $again->value()['action'] !== 'existing' ) {
			throw new \Exception( 're-compute must be frozen by the parked obligation: ' . json_encode( $again->value() ) );
		}

		$events = array_map( static function ( $e ) {
			return $e->name();
		}, $w['dispatcher']->events );
		if ( ! in_array( AttributionVocabulary::EVENT_COMMISSION_POOL_PENDING, $events, true ) ) {
			throw new \Exception( 'pool_pending event must be published' );
		}
	}

	/* ---- Funding matrix ---- */

	public function testPayerVendorResolvesToItemVendor() {
		$w = $this->world();
		$w['affiliates']->enroll( 20 );
		$w['affiliateAgreements']->createAgreement(
			10, 10, 20,
			[ 'payer' => 'vendor', 'commission_mode' => 'additive', 'commission_type' => 'fixed', 'commission_amount' => 3 ],
			[], AgreementVocabulary::STATUS_ACTIVE
		);

		sma_commercial_seed_order( 948, 'completed', [ [ 100, 1, 40.0 ] ] );
		$w['attribution']->recordForOrder( 948 );

		$service = new CommissionService( $w['dispatcher'], $w['gateway'], new \SMA\Commercial\Attribution\CommissionCalculator() );
		$out     = $service->computeForOrder( 948 );
		$ob      = $w['gateway']->readCommission( (int) $out->value()['commissions'][0] );
		if ( $ob['payer'] !== 'vendor'
			|| (int) $ob['payerVendor'] !== 10
			|| (int) $ob['payerRep'] !== 0
			|| $ob['funding'] !== AttributionVocabulary::FUNDING_RESOLVED
			|| $ob['status'] !== AttributionVocabulary::COMM_STATUS_CALCULATED ) {
			throw new \Exception( 'payer=vendor matrix wrong: ' . json_encode( $ob ) );
		}
	}

	public function testPayerRepresentativeNeedsRepSponsor() {
		$w = $this->world();
		$w['affiliates']->enroll( 20 );
		// Vendor-sponsored agreement + payer=representative: payer identity
		// cannot be resolved → payer_unresolved / pending_funding.
		$w['affiliateAgreements']->createAgreement(
			10, 10, 20,
			[ 'payer' => 'representative', 'commission_mode' => 'additive', 'commission_type' => 'fixed', 'commission_amount' => 3 ],
			[], AgreementVocabulary::STATUS_ACTIVE
		);

		sma_commercial_seed_order( 949, 'completed', [ [ 100, 1, 40.0 ] ] );
		$w['attribution']->recordForOrder( 949 );

		$service = new CommissionService( $w['dispatcher'], $w['gateway'], new \SMA\Commercial\Attribution\CommissionCalculator() );
		$out     = $service->computeForOrder( 949 );
		$ob      = $w['gateway']->readCommission( (int) $out->value()['commissions'][0] );
		if ( $ob['funding'] !== AttributionVocabulary::FUNDING_PAYER_UNRESOLVED
			|| $ob['status'] !== AttributionVocabulary::COMM_STATUS_PENDING_FUNDING ) {
			throw new \Exception( 'unresolvable rep payer must stay pending_funding: ' . json_encode( $ob ) );
		}
	}

	public function testPayerBothStaysPendingFunding() {
		$w = $this->world();
		$w['affiliates']->enroll( 20 );
		$w['affiliateAgreements']->createAgreement(
			10, 10, 20,
			[ 'payer' => 'both', 'commission_mode' => 'additive', 'commission_type' => 'fixed', 'commission_amount' => 3 ],
			[], AgreementVocabulary::STATUS_ACTIVE
		);

		sma_commercial_seed_order( 950, 'completed', [ [ 100, 1, 40.0 ] ] );
		$w['attribution']->recordForOrder( 950 );

		$service = new CommissionService( $w['dispatcher'], $w['gateway'], new \SMA\Commercial\Attribution\CommissionCalculator() );
		$out     = $service->computeForOrder( 950 );
		$ob      = $w['gateway']->readCommission( (int) $out->value()['commissions'][0] );
		if ( $ob['funding'] !== AttributionVocabulary::FUNDING_BOTH_SPLIT_UNRESOLVED
			|| (int) $ob['payerVendor'] !== 10
			|| $ob['status'] !== AttributionVocabulary::COMM_STATUS_PENDING_FUNDING ) {
			throw new \Exception( 'payer=both must record known identities and stay pending_funding: ' . json_encode( $ob ) );
		}

		// payer=both never registers: wire the real engine because the
		// typed refusal must come from the STATUS pre-validation, not a
		// missing boundary.
		$finance   = $this->financialWorld( $w );
		$register  = $service->registerComputed(
			(int) $ob['id'],
			$finance['engine'],
			new FinIdentityDouble( 1, [ 'manage_options' => true ] )
		);
		if ( $register->isSuccess()
			|| $register->code() !== AttributionVocabulary::ERR_INVALID_STATUS ) {
			throw new \Exception( 'pending_funding obligations must never register: ' . $register->code() . '/' . $register->detail() );
		}
	}

	/* ---- Guards + idempotency ---- */

	public function testZeroAmountAndZeroBasisProduceNoObligation() {
		$w = $this->world();
		$w['affiliates']->enroll( 20 );
		$w['affiliateAgreements']->createAgreement(
			10, 10, 20,
			[ 'payer' => 'vendor', 'commission_mode' => 'additive', 'commission_type' => 'fixed', 'commission_amount' => 0 ],
			[], AgreementVocabulary::STATUS_ACTIVE
		);

		sma_commercial_seed_order( 951, 'completed', [ [ 100, 1, 0.0 ] ] );
		$w['attribution']->recordForOrder( 951 );

		$service = new CommissionService( $w['dispatcher'], $w['gateway'], new \SMA\Commercial\Attribution\CommissionCalculator() );
		$out     = $service->computeForOrder( 951 );
		if ( $out->value()['commissions'] !== [] ) {
			throw new \Exception( 'zero amount AND zero basis must produce no obligation: ' . json_encode( $out->value() ) );
		}
	}

	public function testDuplicateComputeIsFrozen() {
		$w = $this->world();
		$w['affiliates']->enroll( 20 );
		$w['affiliateAgreements']->createAgreement(
			10, 10, 20,
			[ 'payer' => 'vendor', 'commission_mode' => 'additive', 'commission_type' => 'fixed', 'commission_amount' => 5 ],
			[], AgreementVocabulary::STATUS_ACTIVE
		);

		sma_commercial_seed_order( 952, 'completed', [ [ 100, 1, 50.0 ] ] );
		$w['attribution']->recordForOrder( 952 );

		$service = new CommissionService( $w['dispatcher'], $w['gateway'], new \SMA\Commercial\Attribution\CommissionCalculator() );
		$first   = $service->computeForOrder( 952 );
		$again   = $service->computeForOrder( 952 );
		if ( $again->value()['action'] !== 'existing'
			|| count( $w['gateway']->listCommissionIds( [ 'order' => 952 ] ) ) !== 1 ) {
			throw new \Exception( 'duplicate compute must freeze: ' . json_encode( $again->value() ) );
		}
		if ( $first->value()['commissions'][0] !== $again->value()['commissions'][0] ) {
			throw new \Exception( 'ids must match' );
		}
	}

	/* ---- Financial registration ---- */

	/**
	 * Real P4.6 engine wired with the module's owned operation and a
	 * programmable clock (sequence stability in tests).
	 *
	 * @param array $world world()
	 * @return array{engine: FinancialEngine, module: AttributionModule}
	 */
	private function financialWorld( array $world ) {
		$identityProvider = static function () {
			return new FinIdentityDouble( 1, [ 'manage_options' => true ] );
		};
		$module = new AttributionModule( $world['dispatcher'], $world['gateway'], $identityProvider );

		$engine = new FinancialEngine( new FinAuthorizerDouble(), null, new Logger( 'core.financial' ), null, static function () {
			return 1700000000;
		} );
		$engine->moduleRegistrationSurface( AttributionModule::ID )
			->add( $module->financialOperation() );
		$engine->closeRegistration();

		$this->seq = 0;

		return [ 'engine' => $engine, 'module' => $module ];
	}

	public function testRegisterCommittedAnchorsLedgerSequence() {
		$w       = $this->world();
		$service = new CommissionService( $w['dispatcher'], $w['gateway'], new \SMA\Commercial\Attribution\CommissionCalculator() );
		$finance = $this->financialWorld( $w );

		$w['affiliates']->enroll( 20 );
		$w['affiliateAgreements']->createAgreement(
			10, 10, 20,
			[ 'payer' => 'vendor', 'commission_mode' => 'additive', 'commission_type' => 'fixed', 'commission_amount' => 5 ],
			[], AgreementVocabulary::STATUS_ACTIVE
		);
		sma_commercial_seed_order( 953, 'completed', [ [ 100, 1, 50.0 ] ] );
		$w['attribution']->recordForOrder( 953 );
		$out = $service->computeForOrder( 953 );
		$id  = (int) $out->value()['commissions'][0];

		$register = $service->registerComputed(
			$id,
			$finance['engine'],
			new FinIdentityDouble( 1, [ 'manage_options' => true ] )
		);
		if ( ! $register->isSuccess() || $register->value()['action'] !== 'registered' ) {
			throw new \Exception( 'committed registration expected: ' . json_encode( $register ) );
		}
		$ob = $w['gateway']->readCommission( $id );
		if ( $ob['status'] !== AttributionVocabulary::COMM_STATUS_REGISTERED
			|| (int) $ob['financialSeq'] < 1 ) {
			throw new \Exception( 'registered + ledger anchor expected: ' . json_encode( $ob ) );
		}
		if ( (int) $ob['financialSeq'] !== (int) $register->value()['financial_seq'] ) {
			throw new \Exception( 'ledger sequence anchor mismatch' );
		}
	}

	public function testDuplicateRegisterAnchorsOriginalSequence() {
		$w       = $this->world();
		$service = new CommissionService( $w['dispatcher'], $w['gateway'], new \SMA\Commercial\Attribution\CommissionCalculator() );
		$finance = $this->financialWorld( $w );

		$w['affiliates']->enroll( 20 );
		$w['affiliateAgreements']->createAgreement(
			10, 10, 20,
			[ 'payer' => 'vendor', 'commission_mode' => 'additive', 'commission_type' => 'fixed', 'commission_amount' => 5 ],
			[], AgreementVocabulary::STATUS_ACTIVE
		);
		sma_commercial_seed_order( 954, 'completed', [ [ 100, 1, 50.0 ] ] );
		$w['attribution']->recordForOrder( 954 );
		$out = $service->computeForOrder( 954 );
		$id  = (int) $out->value()['commissions'][0];

		$first = $service->registerComputed(
			$id,
			$finance['engine'],
			new FinIdentityDouble( 1, [ 'manage_options' => true ] )
		);
		if ( ! $first->isSuccess() ) {
			throw new \Exception( 'first registration failed: ' . json_encode( $first ) );
		}

		// Reset the local status to simulate replay of (registered wl)
		// duplicate_refused from a PENDING engine — the key was committed.
		$w['gateway']->updateCommissionMeta( $id, [ 'sma_comm_status' => AttributionVocabulary::COMM_STATUS_CALCULATED ] );
		$again = $service->registerComputed(
			$id,
			$finance['engine'],
			new FinIdentityDouble( 1, [ 'manage_options' => true ] )
		);
		if ( ! $again->isSuccess() ) {
			throw new \Exception( 'duplicate anchor must succeed: ' . json_encode( $again ) );
		}
		$ob = $w['gateway']->readCommission( $id );

		// STATE RECOVERY NOTE — the registered status was reset locally to
		// CALCULATED: that is why the history is long. The ANCHOR must
		// remain the ORIGINAL first-commit sequence, never a new burn.
		if ( (int) $ob['financialSeq'] !== (int) $first->value()['financial_seq'] ) {
			throw new \Exception( 'duplicate anchor must reuse the ORIGINAL sequence: ' . json_encode( [ 'first' => $first->value(), 'again' => $again->value() ] ) );
		}
	}

	public function testRegisterDeniedStaysCalculated() {
		$w       = $this->world();
		$service = new CommissionService( $w['dispatcher'], $w['gateway'], new \SMA\Commercial\Attribution\CommissionCalculator() );
		$finance = $this->financialWorld( $w );

		$w['affiliates']->enroll( 20 );
		$w['affiliateAgreements']->createAgreement(
			10, 10, 20,
			[ 'payer' => 'vendor', 'commission_mode' => 'additive', 'commission_type' => 'fixed', 'commission_amount' => 5 ],
			[], AgreementVocabulary::STATUS_ACTIVE
		);
		sma_commercial_seed_order( 955, 'completed', [ [ 100, 1, 50.0 ] ] );
		$w['attribution']->recordForOrder( 955 );
		$out = $service->computeForOrder( 955 );
		$id  = (int) $out->value()['commissions'][0];

		// Identity WITHOUT manage_options: engine denies the capability.
		$register = $service->registerComputed(
			$id,
			$finance['engine'],
			new FinIdentityDouble( 20, [] )
		);
		if ( $register->isSuccess() ) {
			throw new \Exception( 'denied registration must fail typed' );
		}
		$ob = $w['gateway']->readCommission( $id );

		// The obligation STAYS calculated: recoverable through admin REST.
		if ( $ob['status'] !== AttributionVocabulary::COMM_STATUS_CALCULATED ) {
			throw new \Exception( 'denied must NOT lose recoverability: ' . json_encode( $ob ) );
		}
	}

	public function testRegisterUnauthenticatedStaysCalculated() {
		$w       = $this->world();
		$service = new CommissionService( $w['dispatcher'], $w['gateway'], new \SMA\Commercial\Attribution\CommissionCalculator() );

		$w['affiliates']->enroll( 20 );
		$w['affiliateAgreements']->createAgreement(
			10, 10, 20,
			[ 'payer' => 'vendor', 'commission_mode' => 'additive', 'commission_type' => 'fixed', 'commission_amount' => 5 ],
			[], AgreementVocabulary::STATUS_ACTIVE
		);
		sma_commercial_seed_order( 956, 'completed', [ [ 100, 1, 50.0 ] ] );
		$w['attribution']->recordForOrder( 956 );
		$out     = $service->computeForOrder( 956 );
		$id      = (int) $out->value()['commissions'][0];
		$finance = $this->financialWorld( $w );

		$register = $service->registerComputed( $id, $finance['engine'], new FinIdentityDouble( 0 ) );
		if ( $register->isSuccess() || $register->code() !== AttributionVocabulary::ERR_NOT_AUTHORIZED ) {
			throw new \Exception( 'anonymous attempt must be typed refused: ' . $register->code() . '/' . $register->detail() );
		}
		$ob = $w['gateway']->readCommission( $id );
		if ( $ob['status'] !== AttributionVocabulary::COMM_STATUS_CALCULATED ) {
			throw new \Exception( 'status must remain calculated' );
		}
	}

	public function testFinancialBoundaryUnavailableIsTyped() {
		$w = $this->world();
		// Constructor without financialProvider AND explicit null engine.
		$service = new CommissionService( $w['dispatcher'], $w['gateway'], new \SMA\Commercial\Attribution\CommissionCalculator() );

		$w['affiliates']->enroll( 20 );
		$w['affiliateAgreements']->createAgreement(
			10, 10, 20,
			[ 'payer' => 'vendor', 'commission_mode' => 'additive', 'commission_type' => 'fixed', 'commission_amount' => 5 ],
			[], AgreementVocabulary::STATUS_ACTIVE
		);
		sma_commercial_seed_order( 957, 'completed', [ [ 100, 1, 50.0 ] ] );
		$w['attribution']->recordForOrder( 957 );
		$out = $service->computeForOrder( 957 );
		$id  = (int) $out->value()['commissions'][0];

		$register = $service->registerComputed( $id );
		if ( $register->isSuccess()
			|| $register->code() !== AttributionVocabulary::ERR_FINANCIAL_UNAVAILABLE ) {
			throw new \Exception( 'missing boundary must be typed unavailable: ' . json_encode( $register ) );
		}
		$ob = $w['gateway']->readCommission( $id );
		if ( $ob['status'] !== AttributionVocabulary::COMM_STATUS_CALCULATED ) {
			throw new \Exception( 'obligation must stay recoverable' );
		}
	}

	public function testReplayOfRegisteredIsIdempotentRead() {
		$w       = $this->world();
		$service = new CommissionService( $w['dispatcher'], $w['gateway'], new \SMA\Commercial\Attribution\CommissionCalculator() );
		$finance = $this->financialWorld( $w );

		$w['affiliates']->enroll( 20 );
		$w['affiliateAgreements']->createAgreement(
			10, 10, 20,
			[ 'payer' => 'vendor', 'commission_mode' => 'additive', 'commission_type' => 'fixed', 'commission_amount' => 5 ],
			[], AgreementVocabulary::STATUS_ACTIVE
		);
		sma_commercial_seed_order( 958, 'completed', [ [ 100, 1, 50.0 ] ] );
		$w['attribution']->recordForOrder( 958 );
		$out = $service->computeForOrder( 958 );
		$id  = (int) $out->value()['commissions'][0];

		$first = $service->registerComputed(
			$id,
			$finance['engine'],
			new FinIdentityDouble( 1, [ 'manage_options' => true ] )
		);
		if ( ! $first->isSuccess() ) {
			throw new \Exception( 'first registration failed: ' . json_encode( $first ) );
		}

		$replay = $service->registerComputed(
			$id,
			$finance['engine'],
			new FinIdentityDouble( 1, [ 'manage_options' => true ] )
		);
		if ( ! $replay->isSuccess() || $replay->value()['action'] !== 'already_registered' ) {
			throw new \Exception( 'replay must be an idempotent read: ' . json_encode( $replay ) );
		}
		if ( (int) $replay->value()['financial_seq'] !== (int) $first->value()['financial_seq'] ) {
			throw new \Exception( 'replay must return the ORIGINAL sequence: ' . json_encode( [ 'first' => $first->value(), 'replay' => $replay->value() ] ) );
		}
	}
}

/**
 * Reflection-based test runner (test* methods, self-declared only).
 */
final class CommissionRunner {

	/**
	 * @return int
	 */
	public function run() {
		$total     = 0;
		$allPassed = [];
		$allFailed = [];

		$classes = [ CommissionSuiteTests::class ];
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

		return count( $allFailed ) > 0 ? SMA_COMM_EXIT_FAILURE : SMA_COMM_EXIT_OK;
	}
}

exit( ( new CommissionRunner() )->run() );
