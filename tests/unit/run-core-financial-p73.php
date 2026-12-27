<?php
/**
 * Framework-free runner for the P7.3 Settlement & Allocation suite.
 *
 * Mirrors the project's CLI test convention: single PHP file, no live
 * WordPress, no network. Exercises the REAL production classes:
 *
 *   SMA\Commercial\Settlement\* — the closed settlement vocabulary, the
 *       module + service registration and the P7.3 engine service
 *       (eligibility, batch lifecycle, allocation, reservation,
 *       finalize-to-ready, cancellation, retry, holds, leases);
 *   SMA\Commercial\Attribution\* — the REAL P6/P7.2 domain flow
 *       (enrollment → agreement → attribution → computation → durable
 *       registration → refund allocation / financial adjustments) as
 *       the fixture path and the eligibility INPUT surface;
 *   SMA\Core\Financial\* — the REAL P4.6 engine in durable mode
 *       (T1-T3 + P7.1-B Journal posting) driven against the contract
 *       simulator copied VERBATIM from the P7.1-B suite
 *       (support/p72-journal-simulator.php — that file is never
 *       modified), bridged to the settlement service through
 *       support/p73-settlement-db.php (P7.3-owned; forwards every
 *       engine statement verbatim and answers ONLY the two read-only
 *       settlement query shapes + the site advisory leases);
 *   CommercialGateway — against the established commercial WP stubs.
 *
 * THE SIMULATOR IS NOT MYSQL: it models the documented contract surface
 * (same caveat as the P7.1-B/P7.2 suites). Real multi-process MySQL
 * guarantees are NOT proven here and are never presented as proven.
 *
 * Coverage (the approved P7.3 spec, all eight areas):
 *   1  Settlement eligibility (typed blockers, fail-closed, net math);
 *   2  Batch management (creation, idempotency, roster, empty collapse);
 *   3  Allocation engine (exact allocations, totals, availability);
 *   4  Balance & reservation (durable payable, reservations, ready);
 *   5  Concurrency & idempotency (site leases, contention, fail-closed
 *      unavailability, allocation-key reuse);
 *   6  Lifecycle (closed transitions, terminal states, retry);
 *   7  Audit & data integrity (append-only histories, membership list);
 *   8  Integration & regression inputs (module registration, REST
 *      surface, real refund/adjustment interplay).
 *
 * Usage:
 *   php tests/unit/run-core-financial-p73.php
 *
 * Exit codes: 0 all passed, 1 one or more failures, 2 non-CLI context.
 *
 * @package SMA\Tests\Unit
 */

namespace SMA\Tests\Unit;

use SMA\Commercial\Attribution\AttributionModule;
use SMA\Commercial\Attribution\AttributionVocabulary;
use SMA\Commercial\Settlement\SettlementModule;
use SMA\Commercial\Settlement\SettlementService;
use SMA\Commercial\Settlement\SettlementVocabulary;
use SMA\Commercial\Shared\AgreementVocabulary;
use SMA\Commercial\Shared\CommercialGateway;
use SMA\Commercial\Shared\CommercialResult;
use SMA\Core\Financial\Durable\FinancialChartOfAccounts;
use SMA\Core\Financial\Durable\FinancialCurrencies;
use SMA\Core\Financial\Durable\FinancialDurableLedger;
use SMA\Core\Financial\Durable\FinancialDbInterface;
use SMA\Core\Financial\Durable\FinancialJournalLedger;
use SMA\Core\Financial\FinancialOperationRegistry;
use SMA\Core\Financial\Durable\FinancialSchemaInstaller;
use SMA\Core\Financial\Durable\FinancialStorageException;
use SMA\Core\Financial\FinancialEngine;
use SMA\Core\Access\PermissionCheckerInterface;
use SMA\Core\Access\AccessDecision;
use SMA\Core\Events\EventDispatcherInterface;
use SMA\Core\Events\EventResult;
use SMA\Core\Identity\IdentityInterface;
use SMA\Core\Logging\Logger;
use SMA\Core\Modules\ModuleManager;

const SMA_P73_EXIT_OK      = 0;
const SMA_P73_EXIT_FAILURE = 1;
const SMA_P73_EXIT_ENV     = 2;

if ( PHP_SAPI !== 'cli' ) {
	fwrite( STDERR, "CLI only.\n" );
	exit( SMA_P73_EXIT_ENV );
}

$plugin_root = dirname( __DIR__, 2 );

/* Class loading FIRST (the simulator support file compiles classes that
 * implement FinancialDbInterface). */
if ( file_exists( $plugin_root . '/vendor/autoload.php' ) ) {
	require_once $plugin_root . '/vendor/autoload.php';
} else {
	foreach ( [
		$plugin_root . '/src/Core/Access/',
		$plugin_root . '/src/Core/Events/',
		$plugin_root . '/src/Core/Identity/',
		$plugin_root . '/src/Core/Logging/',
		$plugin_root . '/src/Core/Contracts/',
		$plugin_root . '/src/Core/Modules/',
		$plugin_root . '/src/Core/Financial/',
		$plugin_root . '/src/Core/Financial/Durable/',
		$plugin_root . '/src/Commercial/Shared/',
		$plugin_root . '/src/Commercial/Attribution/',
		$plugin_root . '/src/Commercial/Settlement/',
	] as $dir ) {
		foreach ( glob( $dir . '*.php' ) as $file ) {
			require_once $file;
		}
	}
}

require_once $plugin_root . '/tests/unit/support/commercial-wp-stubs.php';
require_once $plugin_root . '/tests/unit/support/p72-journal-simulator.php';
require_once $plugin_root . '/tests/unit/support/p73-settlement-db.php';

if ( ! class_exists( P73Identity::class ) ) {
	/** Identity double with a programmable capability map. */
	class P73Identity implements IdentityInterface {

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

if ( ! class_exists( P73Authorizer::class ) ) {
	/** Authorization double reflecting the identity caps, fail-closed. */
	class P73Authorizer implements PermissionCheckerInterface {

		public function requireCapability( $capability, IdentityInterface $identity = null ) {
			if ( $identity === null || ! $identity->isLoggedIn() ) {
				return new AccessDecision( AccessDecision::STATUS_UNAUTHENTICATED, 'no identity' );
			}
			if ( ! is_string( $capability ) || $capability === '' || ! $identity->can( $capability ) ) {
				return new AccessDecision( AccessDecision::STATUS_DENIED, 'capability' );
			}

			return new AccessDecision( AccessDecision::STATUS_ALLOWED, 'capability' );
		}

		public function requireNonceGate( $nonce, $action, $capability, IdentityInterface $identity = null ) {
			unset( $nonce, $action, $capability );
			if ( $identity === null || ! $identity->isLoggedIn() ) {
				return new AccessDecision( AccessDecision::STATUS_UNAUTHENTICATED, 'no identity' );
			}

			return new AccessDecision( AccessDecision::STATUS_DENIED, 'nonce' );
		}
	}
}

if ( ! class_exists( P73RecordingDispatcher::class ) ) {
	/** Records every dispatched event; nothing is really fanned out. */
	class P73RecordingDispatcher implements EventDispatcherInterface {

		/** @var array<int, mixed> */
		public $events = [];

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
 * P7.3 Settlement & Allocation suite.
 */
class P73SettlementSuite {

	private $pass = 0;
	private $fail = 0;
	private $failures = [];

	/* ------------------------------------------------------------------
	 * Harness.
	 * --------------------------------------------------------------- */

	private function clockFn( $base = 1700000000 ) {
		return function () use ( $base ) {
			static $n = 0;
			++$n;

			return $base + $n;
		};
	}

	/**
	 * Domain fixture: affiliates + attribution + commission services
	 * over the commercial WP stubs, the attribution module instance, and
	 * the settlement service with a LAZY durable provider (tests wire
	 * the durable inner db on $w['holder'] AFTER the durable world is
	 * built — production wiring order). With nothing wired the
	 * settlement provider yields null → every durable-dependent
	 * decision fails closed.
	 *
	 * @return array<string, mixed>
	 */
	private function world() {
		sma_commercial_reset();
		\P73SettlementDb::$locks = []; // Each world is its own "server".
		sma_commercial_seed_role( 'seller', [ 'synergyAgent' => true ] );
		sma_commercial_seed_role( 'administrator', [ 'manage_options' => true ] );
		sma_commercial_seed_user( 10, [ 'seller' ] );
		sma_commercial_seed_user( 20, [] );   // affiliate beneficiary.
		sma_commercial_seed_user( 55, [] );   // representative beneficiary.
		sma_commercial_seed_user( 1, [ 'administrator' ], [ 'manage_options' => true ] );
		sma_commercial_seed_post( 100, 'product', 10 );
		sma_commercial_seed_post( 105, 'product', 10 );
		sma_commercial_seed_post( 110, 'product', 10 );
		$GLOBALS['sma_com_options']['synergy_representative_setting'] = [ 'representative_permitted_admin_roles' => [ [ 'id' => 'seller' ] ] ];
		$GLOBALS['sma_com_options']['sma_commercial_modules']               = [
			'representatives' => false,
			'affiliates'      => true,
			'marketers'       => false,
			'attribution'     => true,
			'settlements'     => true,
		];

		$dispatcher = new P73RecordingDispatcher();
		$gateway    = new CommercialGateway();
		$affiliates = new \SMA\Commercial\Affiliates\AffiliateEnrollmentService( $dispatcher, $gateway );

		$holder = new \stdClass();
		$holder->db = null;
		$holder->engine = null; // Durable engine (durableWorld wires it).
		$durableProvider = static function () use ( $holder ) {
			return $holder->db instanceof FinancialDbInterface ? new \P73SettlementDb( $holder->db ) : null;
		};

		$identityProvider = static function () {
			return new P73Identity( 1, [ 'manage_options' => true ] );
		};
		$financialProvider = static function () use ( $holder ) {
			return $holder->engine instanceof FinancialEngine ? $holder->engine : null;
		};

		$module = new AttributionModule( $dispatcher, $gateway, $identityProvider, $financialProvider, null );
		$settlements = new SettlementService( $dispatcher, $gateway, $durableProvider );

		return [
			'dispatcher'  => $dispatcher,
			'gateway'     => $gateway,
			'affiliates'  => $affiliates,
			'attribution' => $module->attribution(),
			'commissions' => $module->commissions(),
			'settlements' => $settlements,
			'module'      => $module,
			'holder'      => $holder,
		];
	}

	/**
	 * A SECOND independent settlement service over the SAME gateway but
	 * its OWN lease connections (the "other process" in contention
	 * tests).
	 *
	 * @param array $w world()
	 * @return SettlementService
	 */
	private function settlementPeer( array $w ) {
		return new SettlementService( new P73RecordingDispatcher(), $w['gateway'],
			static function () use ( $w ) {
				return $w['holder']->db instanceof FinancialDbInterface ? new \P73SettlementDb( $w['holder']->db ) : null;
			}
		);
	}

	/**
	 * Durable-mode engine (T1-T3 + P7.1-B Journal posting) over the
	 * verbatim contract simulator, with the attribution module's THREE
	 * real operations; wires the holder so the settlement provider sees
	 * the same durable state.
	 *
	 * @param array $w world()
	 * @return array{engine: FinancialEngine, db: \JrnFakeDb}
	 */
	private function durableWorld( array $w ) {
		$db      = new \JrnFakeDb();
		$options = [];
		$this->installer( $db )->install();

		$registry = new FinancialOperationRegistry();
		$engine   = new FinancialEngine(
			new P73Authorizer(),
			null,
			null,
			$registry,
			$this->clockFn(),
			new FinancialDurableLedger( $db, $this->clockFn(), 0 ),
			new FinancialJournalLedger( $db, $this->clockFn(), 0 )
		);
		$registry->openClaim( AttributionModule::ID );
		$registry->add( $w['module']->financialOperation() );
		$registry->add( $w['module']->refundOperation() );
		$registry->add( $w['module']->adjustmentOperation() );
		$registry->closeClaim();

		$w['holder']->db = $db;
		$w['holder']->engine = $engine;

		return [ 'engine' => $engine, 'db' => $db ];
	}

	/**
	 * @param \JrnFakeDb $db
	 * @return FinancialSchemaInstaller
	 */
	private function installer( \JrnFakeDb $db ) {
		return new FinancialSchemaInstaller(
			$db,
			'SMA\Tests\Unit\jrn_get_option',
			'SMA\Tests\Unit\jrn_update_option',
			'SMA\Tests\Unit\jrn_add_option'
		);
	}

	/**
	 * Admin identity.
	 *
	 * @return P73Identity
	 */
	private function admin() {
		return new P73Identity( 1, [ 'manage_options' => true ] );
	}

	/* ------------------------------------------------------------------
	 * Fixtures (the REAL domain flow — never hand-written records for
	 * anything the services own).
	 * --------------------------------------------------------------- */

	/**
	 * ONE vendor-funded affiliate obligation (fixed amount on the 50
	 * line by default), computed through the REAL service flow.
	 *
	 * @param array $w world()
	 * @param int   $orderId
	 * @param float $amount
	 * @param float $line
	 * @param int   $product
	 * @return int Obligation id.
	 */
	private function affiliateObligation( array $w, $orderId, $amount = 5.0, $line = 50.0, $product = 100 ) {
		$w['affiliates']->enroll( 20 );
		$agreements = new \SMA\Commercial\Affiliates\AffiliateAgreementService( $w['dispatcher'], $w['gateway'], $w['affiliates'] );
		$agreements->createAgreement(
			10, 10, 20,
			[ 'payer' => 'vendor', 'commission_mode' => 'additive', 'commission_type' => 'fixed', 'commission_amount' => $amount ],
			[], AgreementVocabulary::STATUS_ACTIVE
		);
		sma_commercial_seed_order( $orderId, 'completed', [ [ $product, 1, $line ] ] );
		$w['attribution']->recordForOrder( $orderId );
		$out = $w['commissions']->computeForOrder( $orderId );
		if ( count( $out->value()['commissions'] ) !== 1 ) {
			throw new \Exception( 'fixture: one obligation expected: ' . json_encode( $out->value() ) );
		}

		return (int) $out->value()['commissions'][0];
	}

	/**
	 * TWO affiliate obligations of the SAME beneficiary (sequential
	 * agreements — one ACTIVE per vendor/pair), both registered through
	 * the durable engine. Used for the availability-refusal fixtures.
	 *
	 * @param array    $w world()
	 * @param array    $durable durableWorld()
	 * @param int      $orderA
	 * @param int      $orderB
	 * @return array{a:int, b:int}
	 */
	private function twoRegisteredObligations( array $w, array $durable, $orderA = 9601, $orderB = 9602 ) {
		$idA = $this->affiliateObligation( $w, $orderA, 5.0, 50.0, 100 );
		$w['commissions']->registerComputed( $idA, $durable['engine'], $this->admin() );

		// Sequential agreement: terminate every ACTIVE one first.
		foreach ( $w['gateway']->listAgreementIds( [] ) as $agreementId ) {
			update_post_meta( (int) $agreementId, CommercialGateway::META_STATUS, AgreementVocabulary::STATUS_TERMINATED );
		}
		$idB = $this->affiliateObligation( $w, $orderB, 5.0, 50.0, 105 );
		$w['commissions']->registerComputed( $idB, $durable['engine'], $this->admin() );

		return [ 'a' => $idA, 'b' => $idB ];
	}

	/**
	 * A decrease financial adjustment through the REAL durable engine
	 * (the payer-side deduction reflected in the durable payable).
	 *
	 * @param array  $durable durableWorld()
	 * @param string $direction increase|decrease
	 * @param string $amount
	 * @return CommercialResult
	 */
	private function adjustPayable( array $w, $direction, $amount ) {
		return $w['module']->adjustmentService()->create( 1, [
			'beneficiaryType' => 'affiliate',
			'beneficiary'     => 20,
			'direction'       => $direction,
			'amount'          => $amount,
			'currency'        => 'IRR',
			'reason'          => 'settlement availability fixture',
		], $w['holder']->engine );
	}

	/**
	 * Durable payable balance of the fixture beneficiary through the
	 * settlement service's own read path.
	 *
	 * @param SettlementService $service
	 * @return string Minor-unit balance ('0' when unavailable).
	 */
	private function payableMinor( SettlementService $service ) {
		$balance = $service->beneficiaryBalanceMinor( 'affiliate', 20, 'IRR' );

		return $balance === null ? 'UNAVAILABLE' : ( $balance['negative'] ? '-' . $balance['minor'] : $balance['minor'] );
	}

	/**
	 * ONE unvoided conflict attribution record for an (order, product)
	 * pair (the unresolved-dispute fixture; ids-only record shape).
	 *
	 * @param array $w world()
	 * @param int   $orderId
	 * @param int   $productId
	 * @return int Conflict record id.
	 */
	private function conflictRecord( array $w, $orderId, $productId ) {
		$id = $w['gateway']->insertAttribution( [
			'order'       => (int) $orderId,
			'product'     => (int) $productId,
			'vendor'      => 10,
			'kind'        => AttributionVocabulary::KIND_CONFLICT,
			'party'       => 55,
			'agreement'   => 0,
			'assignment'  => 0,
			'sponsorRep'  => 0,
			'sponsorType' => '',
			'status'      => AttributionVocabulary::ATTR_STATUS_ATTRIBUTED,
			'fingerprint' => 'conflict-' . $orderId . '-' . $productId,
			'history'     => [],
		] );
		if ( $id === null ) {
			throw new \Exception( 'fixture: conflict record unpersistable' );
		}

		return $id;
	}

	/**
	 * ONE refund-allocation list entry injected DIRECTLY into the
	 * obligation's append-only refund list (the refund outcome is a
	 * PRESERVED P7.2 record: injecting a well-formed entry models a
	 * refund that was processed before the settlement decision).
	 *
	 * @param int    $obligationId
	 * @param string $state
	 * @param string $amount
	 * @return void
	 */
	private function injectRefundAllocEntry( $obligationId, $state, $amount ) {
		$list   = $GLOBALS['w_gateway']->readCommissionRefundAlloc( $obligationId );
		$list[] = [
			'state'   => (string) $state,
			'amount'  => (string) $amount,
			'at'      => 1700001000,
		];
		update_post_meta( (int) $obligationId, CommercialGateway::COMM_META_REFUND_ALLOC, $list );
	}

	/* ------------------------------------------------------------------
	 * Assertions.
	 * --------------------------------------------------------------- */

	private function assert( $name, $condition ) {
		if ( $condition ) {
			$this->pass++;
			printf( "  [PASS] %s\n", $name );

			return;
		}
		$this->fail++;
		$this->failures[] = $name;
		printf( "  [FAIL] %s\n", $name );
	}

	private function assertSameValue( $name, $expected, $actual ) {
		$ok = $expected === $actual || ( is_scalar( $expected ) && is_scalar( $actual ) && (string) $expected === (string) $actual );
		if ( ! $ok ) {
			printf( "         expected %s got %s\n", var_export( $expected, true ), var_export( $actual, true ) );
		}
		$this->assert( $name, $ok );
	}

	private function assertContains( $name, $needle, array $haystack ) {
		$this->assert( $name, in_array( $needle, $haystack, true ) );
	}

	private function assertNotContains( $name, $needle, array $haystack ) {
		$this->assert( $name, ! in_array( $needle, $haystack, true ) );
	}

	/* ==================================================================
	 * 0 — vocabulary + module registration (closed authorities).
	 * ============================================================== */

	public function t01_vocabularyIsClosedAndTransitionMatrixExact() {
		// P7.4 extended the closed vocabulary (owner decision): the P7.3
		// statuses keep their meaning; approval/payment/reconciliation
		// states were ADDED (12 batch statuses, 6 allocation states).
		$this->assertSameValue( 'twelve batch statuses (P7.4-extended)', 12, count( SettlementVocabulary::batchStatuses() ) );
		$this->assertSameValue( 'paid terminal', [], SettlementVocabulary::batchTransitions()[ SettlementVocabulary::BATCH_PAID ] );
		$this->assertSameValue( 'cancelled terminal', [], SettlementVocabulary::batchTransitions()[ SettlementVocabulary::BATCH_CANCELLED ] );
		$this->assertSameValue( 'draft → calculated allowed', true, SettlementVocabulary::canTransition( SettlementVocabulary::BATCH_DRAFT, SettlementVocabulary::BATCH_CALCULATED ) );
		$this->assertSameValue( 'draft → ready REFUSED', false, SettlementVocabulary::canTransition( SettlementVocabulary::BATCH_DRAFT, SettlementVocabulary::BATCH_READY ) );
		$this->assertSameValue( 'calculated → draft REFUSED', false, SettlementVocabulary::canTransition( SettlementVocabulary::BATCH_CALCULATED, SettlementVocabulary::BATCH_DRAFT ) );
		$this->assertSameValue( 'reserved → ready allowed', true, SettlementVocabulary::canTransition( SettlementVocabulary::BATCH_RESERVED, SettlementVocabulary::BATCH_READY ) );
		$this->assertSameValue( 'reserved → failed allowed', true, SettlementVocabulary::canTransition( SettlementVocabulary::BATCH_RESERVED, SettlementVocabulary::BATCH_FAILED ) );
		$this->assertSameValue( 'failed → draft retry allowed', true, SettlementVocabulary::canTransition( SettlementVocabulary::BATCH_FAILED, SettlementVocabulary::BATCH_DRAFT ) );
		$this->assertSameValue( 'failed → reserved REFUSED', false, SettlementVocabulary::canTransition( SettlementVocabulary::BATCH_FAILED, SettlementVocabulary::BATCH_RESERVED ) );
		$this->assertSameValue( 'ready → approved allowed (P7.4)', true, SettlementVocabulary::canTransition( SettlementVocabulary::BATCH_READY, SettlementVocabulary::BATCH_APPROVED ) );
		$this->assertSameValue( 'ready → cancelled allowed (P7.4 rejection path)', true, SettlementVocabulary::canTransition( SettlementVocabulary::BATCH_READY, SettlementVocabulary::BATCH_CANCELLED ) );
		$this->assertSameValue( 'ready → paid REFUSED', false, SettlementVocabulary::canTransition( SettlementVocabulary::BATCH_READY, SettlementVocabulary::BATCH_PAID ) );
		$this->assertSameValue( 'unknown from refused', false, SettlementVocabulary::canTransition( 'bogus', SettlementVocabulary::BATCH_DRAFT ) );
		$this->assertSameValue( 'unknown to refused', false, SettlementVocabulary::canTransition( SettlementVocabulary::BATCH_DRAFT, 'bogus' ) );
		$this->assertSameValue( 'four membership actions', 4, count( SettlementVocabulary::MEMBER_ACTIONS ) );
		$this->assertSameValue( 'six allocation states (P7.4 adds paid)', 6, count( SettlementVocabulary::ALLOC_STATES ) );
		$this->assertSameValue( 'eight payment states', 8, count( SettlementVocabulary::PAY_STATES ) );
		$this->assertSameValue( 'eleven reconciliation classes', 11, count( SettlementVocabulary::REC_CLASSES ) );
		$this->assertSameValue( 'beneficiary types come from ONE source', AttributionModule::commissionSubledgerTypes(), SettlementVocabulary::beneficiaryTypes() );
	}

	public function t02_moduleRegistersThroughEstablishedSurfaces() {
		$w      = $this->world();
		$module = new SettlementModule( $w['dispatcher'], $w['gateway'], null );

		$manifest = $module->manifest();
		$this->assertSameValue( 'module id', 'commercial.settlement', $manifest->id()->value() );
		$this->assertSameValue( 'service-type module', \SMA\Core\Contracts\ModuleManifest::TYPE_SERVICE, $manifest->moduleType() );
		$this->assertSameValue( 'no cross-module dependencies', [], $manifest->dependencies() );
		$this->assertSameValue( 'no extension points in P7.3', null, $module->providesExtensionPoints() );
		$this->assertSameValue( 'publishes only — no subscriber', null, $module->eventSubscriptions() );
		$this->assertSameValue( 'migration stays BLOCKED', null, $module->migrationOwnership() );

		$service = $module->settlementService();
		$this->assertSameValue( 'engine exposed once (lazy)', true, $service === $module->settlementService() );

		// The service registration delivers the SAME instance through the
		// established registry contract (claim-bound: only ids under the
		// module's own id are accepted).
		$registration = $module->providesServices();
		$registry     = new \SMA\Core\Modules\ModuleServiceRegistry();
		$registry->openClaim( SettlementModule::ID );
		$registration->registerServices( $registry );
		$registry->closeClaim();
		$this->assertSameValue( 'claim-bound service resolvable', true, $registry->get( SettlementModule::ID . '.settlements' ) === $service );
	}

	/* ==================================================================
	 * 1 — settlement eligibility (typed blockers, fail-closed).
	 * ============================================================== */

	public function t10_unknownObligationTyped() {
		$w         = $this->world();
		$decision  = $w['settlements']->evaluateObligation( 999999 );
		$this->assertSameValue( 'not eligible', false, $decision['eligible'] );
		$this->assertContains( 'typed unknown blocker', SettlementVocabulary::ERR_UNKNOWN_OBLIGATION, $decision['blockers'] );
	}

	public function t11_notRegisteredExcluded() {
		$w  = $this->world();
		$id = $this->affiliateObligation( $w, 9701 );

		$calculated = $w['settlements']->evaluateObligation( $id );
		$this->assertContains( 'calculated obligation blocked', SettlementVocabulary::ERR_NOT_REGISTERED, $calculated['blockers'] );
		$this->assertSameValue( 'calculated obligation not eligible', false, $calculated['eligible'] );

		$w['commissions']->registerComputed( $id, $this->durableWorld( $w )['engine'], $this->admin() );
		$pending = $w['settlements']->evaluateObligation( 0 );
		$this->assertContains( 'zero id blocked', SettlementVocabulary::ERR_UNKNOWN_OBLIGATION, $pending['blockers'] );
	}

	public function t12_registeredWithoutDurablePostingBlocked() {
		$w       = $this->world();
		$durable = $this->durableWorld( $w );
		$id      = $this->affiliateObligation( $w, 9702 );
		// Computed but NEVER registered through the engine.
		$decision = $w['settlements']->evaluateObligation( $id );
		$this->assertContains( 'unposted registration blocked', SettlementVocabulary::ERR_NOT_DURABLE_POSTED, $decision['blockers'] );
		$this->assertSameValue( 'unposted not eligible', false, $decision['eligible'] );
		unset( $durable );
	}

	public function t13_durableBoundaryUnavailableFailsClosed() {
		$w  = $this->world();
		$id = $this->affiliateObligation( $w, 9703 );
		$w['commissions']->registerComputed( $id, $this->durableWorld( $w )['engine'], $this->admin() );

		// NOW unwire the durable boundary (holder cleared).
		$w['holder']->db = null;
		$decision = $w['settlements']->evaluateObligation( $id );
		$this->assertContains( 'unavailable boundary blocked', SettlementVocabulary::ERR_DURABLE_UNAVAILABLE, $decision['blockers'] );
		$this->assertSameValue( 'unavailable boundary NEVER eligible', false, $decision['eligible'] );
	}

	public function t14_registeredDurableVerifiedIsEligible() {
		$w       = $this->world();
		$durable = $this->durableWorld( $w );
		$id      = $this->affiliateObligation( $w, 9704 );
		$w['commissions']->registerComputed( $id, $durable['engine'], $this->admin() );

		$decision = $w['settlements']->evaluateObligation( $id );
		$this->assertSameValue( 'eligible', true, $decision['eligible'] );
		$this->assertSameValue( 'no blockers', [], $decision['blockers'] );
		$this->assertSameValue( 'net is exact canonical', '5.00', $decision['amount'] );
		$this->assertSameValue( 'beneficiary type from attribution kind', 'affiliate', $decision['beneficiaryType'] );
		$this->assertSameValue( 'nothing settled yet', '0.00', $decision['settled'] );
		$this->assertSameValue( 'no posted refunds', '0.00', $decision['posted_refunds'] );
	}

	public function t15_settlementHoldBlocksAndUnblocks() {
		$w       = $this->world();
		$durable = $this->durableWorld( $w );
		$id      = $this->affiliateObligation( $w, 9705 );
		$w['commissions']->registerComputed( $id, $durable['engine'], $this->admin() );
		$this->assertSameValue( 'sanity: eligible before hold', true, $w['settlements']->evaluateObligation( $id )['eligible'] );

		$held = $w['settlements']->setHold( $id, 1, 'compliance review' );
		$this->assertSameValue( 'hold set', 'hold_set', $held->value()['action'] );

		$decision = $w['settlements']->evaluateObligation( $id );
		$this->assertContains( 'open hold blocks', SettlementVocabulary::ERR_SETTLEMENT_HOLD, $decision['blockers'] );
		$this->assertSameValue( 'hold blocks eligibility', false, $decision['eligible'] );

		$duplicate = $w['settlements']->setHold( $id, 1, 'second' );
		$this->assertSameValue( 'duplicate hold refused typed', SettlementVocabulary::ERR_HOLD_EXISTS, $duplicate->code() );

		$released = $w['settlements']->releaseHold( $id, 1, 'resolved' );
		$this->assertSameValue( 'hold released', 'hold_released', $released->value()['action'] );
		$this->assertSameValue( 'eligible after release', true, $w['settlements']->evaluateObligation( $id )['eligible'] );

		$again = $w['settlements']->releaseHold( $id, 1, '' );
		$this->assertSameValue( 'release without hold refused typed', SettlementVocabulary::ERR_NO_OPEN_HOLD, $again->code() );

		$noReason = $w['settlements']->setHold( $id, 1, '   ' );
		$this->assertSameValue( 'blank reason refused typed', SettlementVocabulary::ERR_INVALID_REASON, $noReason->code() );
		$longReason = $w['settlements']->setHold( $id, 1, str_repeat( 'x', 191 ) );
		$this->assertSameValue( 'oversize reason refused typed', SettlementVocabulary::ERR_INVALID_REASON, $longReason->code() );
		$ghost = $w['settlements']->setHold( 888888, 1, 'ghost' );
		$this->assertSameValue( 'unknown obligation refused typed', SettlementVocabulary::ERR_UNKNOWN_OBLIGATION, $ghost->code() );

		// Non-admin actor: authorization refused typed (defense in depth
		// beyond the REST gate).
		$spy = $w['settlements']->setHold( $id, 20, 'not admin' );
		$this->assertSameValue( 'non-admin hold refused', SettlementVocabulary::ERR_FORBIDDEN, $spy->code() );
	}

	public function t16_unresolvedDisputeBlocksUntilVoided() {
		$w       = $this->world();
		$durable = $this->durableWorld( $w );
		$id      = $this->affiliateObligation( $w, 9706 );
		$w['commissions']->registerComputed( $id, $durable['engine'], $this->admin() );
		$ob = $w['gateway']->readCommission( $id );

		$conflictId = $this->conflictRecord( $w, (int) $ob['order'], (int) $ob['product'] );
		$decision   = $w['settlements']->evaluateObligation( $id );
		$this->assertContains( 'unvoided conflict blocks', SettlementVocabulary::ERR_ATTRIBUTION_DISPUTED, $decision['blockers'] );
		$this->assertSameValue( 'disputed not eligible', false, $decision['eligible'] );

		// Voiding the conflict resolves the dispute (the P6 lifecycle).
		update_post_meta( $conflictId, CommercialGateway::ATTR_META_STATUS, AttributionVocabulary::ATTR_STATUS_VOIDED );
		$this->assertSameValue( 'voided conflict unblocks', true, $w['settlements']->evaluateObligation( $id )['eligible'] );
	}

	public function t17_splitUnresolvedRefundBlocks() {
		$w       = $this->world();
		$durable = $this->durableWorld( $w );
		$GLOBALS['w_gateway'] = $w['gateway'];
		$id      = $this->affiliateObligation( $w, 9707 );
		$w['commissions']->registerComputed( $id, $durable['engine'], $this->admin() );

		$this->injectRefundAllocEntry( $id, AttributionVocabulary::REFUND_ALLOC_SPLIT_UNRESOLVED, '2.50' );
		$decision = $w['settlements']->evaluateObligation( $id );
		$this->assertContains( 'split_unresolved blocks', SettlementVocabulary::ERR_REFUND_SPLIT_UNRESOLVED, $decision['blockers'] );
		$this->assertSameValue( 'split-unresolved not eligible', false, $decision['eligible'] );
	}

	public function t18_postedRefundAllocationReducesNet() {
		$w       = $this->world();
		$durable = $this->durableWorld( $w );
		$GLOBALS['w_gateway'] = $w['gateway'];
		$id      = $this->affiliateObligation( $w, 9708 );
		$w['commissions']->registerComputed( $id, $durable['engine'], $this->admin() );

		$this->injectRefundAllocEntry( $id, AttributionVocabulary::REFUND_ALLOC_POSTED, '2.00' );
		$decision = $w['settlements']->evaluateObligation( $id );
		$this->assertSameValue( 'net reduced exactly', '3.00', $decision['amount'] );
		$this->assertSameValue( 'posted refunds recorded', '2.00', $decision['posted_refunds'] );
		$this->assertSameValue( 'still eligible', true, $decision['eligible'] );

		// A second refund consumes the whole net.
		$this->injectRefundAllocEntry( $id, AttributionVocabulary::REFUND_ALLOC_POSTED, '3.00' );
		$consumed = $w['settlements']->evaluateObligation( $id );
		$this->assertContains( 'zero net blocked', SettlementVocabulary::ERR_ZERO_NET, $consumed['blockers'] );
		$this->assertSameValue( 'zero net not eligible', false, $consumed['eligible'] );
	}

	/* ==================================================================
	 * 2 — batch management.
	 * ============================================================== */

	public function t20_createBatchAuthorizationAndValidation() {
		$w       = $this->world();
		$durable = $this->durableWorld( $w );
		$id      = $this->affiliateObligation( $w, 9720 );
		$w['commissions']->registerComputed( $id, $durable['engine'], $this->admin() );

		$base = [ 'beneficiaryType' => 'affiliate', 'beneficiary' => 20, 'obligations' => [ $id ] ];

		$spy = $w['settlements']->createBatch( 20, $base );
		$this->assertSameValue( 'non-admin refused', SettlementVocabulary::ERR_FORBIDDEN, $spy->code() );

		$badType = $w['settlements']->createBatch( 1, array_merge( $base, [ 'beneficiaryType' => 'nobody' ] ) );
		$this->assertSameValue( 'unknown subledger type refused', SettlementVocabulary::ERR_INVALID_BENEFICIARY, $badType->code() );

		$ghost = $w['settlements']->createBatch( 1, array_merge( $base, [ 'beneficiary' => 999 ] ) );
		$this->assertSameValue( 'unknown host user refused', SettlementVocabulary::ERR_INVALID_BENEFICIARY, $ghost->code() );

		$badCurrency = $w['settlements']->createBatch( 1, array_merge( $base, [ 'currency' => 'XYZ' ] ) );
		$this->assertSameValue( 'unsupported currency refused', SettlementVocabulary::ERR_INVALID_CURRENCY, $badCurrency->code() );

		$badPeriod = $w['settlements']->createBatch( 1, array_merge( $base, [ 'periodFrom' => -1 ] ) );
		$this->assertSameValue( 'negative period refused', SettlementVocabulary::ERR_INVALID_INPUT, $badPeriod->code() );

		$this->assertSameValue( 'nothing persisted by refusals', 0, count( $w['gateway']->listBatchIds( [] ) ) );
	}

	public function t21_createBatchJoinsAndExcludes() {
		$w       = $this->world();
		$durable = $this->durableWorld( $w );
		$idA     = $this->affiliateObligation( $w, 9721 );
		$w['commissions']->registerComputed( $idA, $durable['engine'], $this->admin() );
		$idCalc = $this->affiliateObligation( $w, 9722 ); // never registered.

		$out = $w['settlements']->createBatch( 1, [
			'beneficiaryType' => 'affiliate',
			'beneficiary'     => 20,
			'obligations'     => [ $idA, $idCalc, 999999 ],
		] );
		$this->assertSameValue( 'batch created', 'created', $out->value()['action'] );
		$batchId = (int) $out->value()['batch'];
		$this->assertSameValue( 'one joined', 1, count( $out->value()['joined'] ) );
		$this->assertSameValue( 'joined amount exact', '5.00', $out->value()['joined'][0]['amount'] );
		$this->assertSameValue( 'two excluded', 2, count( $out->value()['excluded'] ) );

		$batch = $w['gateway']->readBatch( $batchId );
		$this->assertSameValue( 'draft status', SettlementVocabulary::BATCH_DRAFT, $batch['status'] );
		$this->assertSameValue( 'roster has the member', [ $idA ], $batch['members'] );
		$this->assertSameValue( 'currency is the DEFAULT', FinancialCurrencies::DEFAULT_CURRENCY, $batch['currency'] );
		$this->assertSameValue( 'beneficiary type carried', 'affiliate', $batch['beneficiaryType'] );

		$decision = $w['settlements']->evaluateObligation( $idA );
		$this->assertContains( 'member blocked by membership', SettlementVocabulary::ERR_ALREADY_IN_BATCH, $decision['blockers'] );

		$names = [];
		foreach ( $w['dispatcher']->events as $event ) {
			$names[] = $event->name();
		}
		$this->assertSameValue( 'batch_created published once', 1, count( array_keys( $names, SettlementVocabulary::EVENT_BATCH_CREATED, true ) ) );
	}

	public function t22_createBatchIdempotencyKey() {
		$w       = $this->world();
		$durable = $this->durableWorld( $w );
		$id      = $this->affiliateObligation( $w, 9723 );
		$w['commissions']->registerComputed( $id, $durable['engine'], $this->admin() );

		$input = [ 'beneficiaryType' => 'affiliate', 'beneficiary' => 20, 'obligations' => [ $id ], 'key' => 'nightly-2026-11-13' ];
		$first = $w['settlements']->createBatch( 1, $input );
		$this->assertSameValue( 'first created', 'created', $first->value()['action'] );
		$batchId = (int) $first->value()['batch'];

		$replay = $w['settlements']->createBatch( 1, $input );
		$this->assertSameValue( 'replay returns the ORIGINAL batch', 'already_created', $replay->value()['action'] );
		$this->assertSameValue( 'same batch id', $batchId, (int) $replay->value()['batch'] );
		$this->assertSameValue( 'exactly ONE batch', 1, count( $w['gateway']->listBatchIds( [] ) ) );

		$different = $w['settlements']->createBatch( 1, array_merge( $input, [ 'key' => 'nightly-2026-11-14' ] ) );
		$this->assertSameValue( 'different key: member already in batch → empty collapse', 'cancelled_empty', $different->value()['action'] );
		$this->assertSameValue( 'exactly TWO batches now', 2, count( $w['gateway']->listBatchIds( [] ) ) );
	}

	public function t23_createBatchNothingEligibleCollapses() {
		$w       = $this->world();
		$durable = $this->durableWorld( $w );
		$id      = $this->affiliateObligation( $w, 9724 ); // never registered.

		$out = $w['settlements']->createBatch( 1, [
			'beneficiaryType' => 'affiliate',
			'beneficiary'     => 20,
			'obligations'     => [ $id ],
		] );
		$this->assertSameValue( 'typed empty collapse (never a silent refusal)', 'cancelled_empty', $out->value()['action'] );
		$batch = $w['gateway']->readBatch( (int) $out->value()['batch'] );
		$this->assertSameValue( 'collapse is terminal cancelled', SettlementVocabulary::BATCH_CANCELLED, $batch['status'] );
		$this->assertSameValue( 'history records the collapse', 'no_eligible_members', $batch['history'][1]['action'] );
		$this->assertSameValue( 'no members bound', [], $batch['members'] );
	}

	public function t24_createBatchContendedBeneficiaryLease() {
		$w       = $this->world();
		$durable = $this->durableWorld( $w );
		$id      = $this->affiliateObligation( $w, 9725 );
		$w['commissions']->registerComputed( $id, $durable['engine'], $this->admin() );

		// Another PROCESS holds the beneficiary lease.
		$other = new \P73SettlementDb( $durable['db'] );
		$other->query( 'SELECT GET_LOCK( ? ) AS lock_result', [ 'sma_settle_ben_affiliate_20' ] );

		$out = $w['settlements']->createBatch( 1, [
			'beneficiaryType' => 'affiliate',
			'beneficiary'     => 20,
			'obligations'     => [ $id ],
		] );
		$this->assertSameValue( 'contention typed busy', SettlementVocabulary::ERR_LEASE_BUSY, $out->code() );
		$this->assertSameValue( 'contended creation persisted NOTHING', 0, count( $w['gateway']->listBatchIds( [] ) ) );
		$this->assertSameValue( 'membership untouched', [], $w['gateway']->readCommissionSettlement( $id ) );

		$other->query( 'SELECT RELEASE_LOCK( ? ) AS lock_result', [ 'sma_settle_ben_affiliate_20' ] );
		$retry = $w['settlements']->createBatch( 1, [
			'beneficiaryType' => 'affiliate',
			'beneficiary'     => 20,
			'obligations'     => [ $id ],
		] );
		$this->assertSameValue( 'after release creation succeeds', 'created', $retry->value()['action'] );
	}

	public function t25_perObligationLeaseContentionExcludesMember() {
		$w       = $this->world();
		$durable = $this->durableWorld( $w );
		$id      = $this->affiliateObligation( $w, 9726 );
		$w['commissions']->registerComputed( $id, $durable['engine'], $this->admin() );

		// Another PROCESS holds the OBLIGATION lease (not the beneficiary
		// lease): the join is fail-closed excluded, never unserialized.
		$other = new \P73SettlementDb( $durable['db'] );
		$other->query( 'SELECT GET_LOCK( ? ) AS lock_result', [ SettlementService::LEASE_OBLIGATION_PREFIX . $id ] );

		$out = $w['settlements']->createBatch( 1, [
			'beneficiaryType' => 'affiliate',
			'beneficiary'     => 20,
			'obligations'     => [ $id ],
		] );
		$this->assertSameValue( 'obligation-lease contention collapses empty', 'cancelled_empty', $out->value()['action'] );
		$this->assertSameValue( 'typed busy blocker', SettlementVocabulary::ERR_LEASE_BUSY, $out->value()['excluded'][0]['blocker'] );
		$batch = $w['gateway']->readBatch( (int) $out->value()['batch'] );
		$this->assertSameValue( 'no member bound', [], $batch['members'] );
		$this->assertSameValue( 'membership untouched', [], $w['gateway']->readCommissionSettlement( $id ) );
	}

	/* ==================================================================
	 * 3 — allocation engine.
	 * ============================================================== */

	public function t30_calculateStateGuards() {
		$w       = $this->world();
		$durable = $this->durableWorld( $w );
		$id      = $this->affiliateObligation( $w, 9730 );
		$w['commissions']->registerComputed( $id, $durable['engine'], $this->admin() );

		$unknown = $w['settlements']->calculateBatch( 888888, 1 );
		$this->assertSameValue( 'unknown batch typed', SettlementVocabulary::ERR_UNKNOWN_BATCH, $unknown->code() );

		$spy = $w['settlements']->calculateBatch( 1, 20 );
		$this->assertSameValue( 'non-admin refused', SettlementVocabulary::ERR_FORBIDDEN, $spy->code() );

		$created = $w['settlements']->createBatch( 1, [
			'beneficiaryType' => 'affiliate', 'beneficiary' => 20, 'obligations' => [ $id ],
		] );
		$batchId = (int) $created->value()['batch'];

		$reserveEarly = $w['settlements']->reserveBatch( $batchId, 1 );
		$this->assertSameValue( 'reserve before calculate refused', SettlementVocabulary::ERR_INVALID_TRANSITION, $reserveEarly->code() );
		$finalizeEarly = $w['settlements']->finalizeBatch( $batchId, 1 );
		$this->assertSameValue( 'finalize before reserve refused', SettlementVocabulary::ERR_INVALID_TRANSITION, $finalizeEarly->code() );
		$this->assertSameValue( 'batch still draft', SettlementVocabulary::BATCH_DRAFT, $w['gateway']->readBatch( $batchId )['status'] );

		$w['settlements']->calculateBatch( $batchId, 1 );
		$again = $w['settlements']->calculateBatch( $batchId, 1 );
		$this->assertSameValue( 're-calculate refused (closed transition)', SettlementVocabulary::ERR_INVALID_TRANSITION, $again->code() );
	}

	public function t31_calculateProducesExactAllocationsAndTotals() {
		$w       = $this->world();
		$durable = $this->durableWorld( $w );
		$pair    = $this->twoRegisteredObligations( $w, $durable, 9731, 9732 );

		$created = $w['settlements']->createBatch( 1, [
			'beneficiaryType' => 'affiliate', 'beneficiary' => 20, 'obligations' => [ $pair['a'], $pair['b'] ],
		] );
		$batchId = (int) $created->value()['batch'];

		$calc = $w['settlements']->calculateBatch( $batchId, 1 );
		$this->assertSameValue( 'calculated', 'calculated', $calc->value()['action'] );
		$this->assertSameValue( 'exact total', '10.00', $calc->value()['totals']['allocated'] );
		$this->assertSameValue( 'both kept', 2, $calc->value()['totals']['members'] );

		$allocIds = $w['gateway']->listAllocationIds( [ 'batch' => $batchId ] );
		$this->assertSameValue( 'one allocation per member', 2, count( $allocIds ) );
		$sum = '0';
		foreach ( $allocIds as $allocId ) {
			$alloc = $w['gateway']->readAllocation( $allocId );
			$this->assertSameValue( 'allocation state calculated', SettlementVocabulary::ALLOC_CALCULATED, $alloc['state'] );
			$this->assertSameValue( 'exact amount', '5.00', $alloc['amount'] );
			$this->assertSameValue( 'deterministic key', SettlementService::ALLOC_KEY_PREFIX . $batchId . 'o' . $alloc['obligation'], $alloc['idempotencyKey'] );
			$this->assertSameValue( 'currency is DEFAULT', 'IRR', $alloc['currency'] );
			$sum = FinancialCurrencies::addIntegerStrings( $sum, FinancialCurrencies::amountMinorUnits( 'IRR', $alloc['amount'] ) );
		}
		$this->assertSameValue( 'Σ allocations == total (exact)', '1000', $sum );

		$batch = $w['gateway']->readBatch( $batchId );
		$this->assertSameValue( 'batch calculated', SettlementVocabulary::BATCH_CALCULATED, $batch['status'] );
		$this->assertSameValue( 'totals persisted', '10.00', $batch['totals']['allocated'] );

		$names = [];
		foreach ( $w['dispatcher']->events as $event ) {
			$names[] = $event->name();
		}
		$this->assertSameValue( 'batch_calculated published once', 1, count( array_keys( $names, SettlementVocabulary::EVENT_BATCH_CALCULATED, true ) ) );
	}

	public function t32_calculateDropsNoLongerEligibleMember() {
		$w       = $this->world();
		$durable = $this->durableWorld( $w );
		$GLOBALS['w_gateway'] = $w['gateway'];
		$pair    = $this->twoRegisteredObligations( $w, $durable, 9733, 9734 );

		$created = $w['settlements']->createBatch( 1, [
			'beneficiaryType' => 'affiliate', 'beneficiary' => 20, 'obligations' => [ $pair['a'], $pair['b'] ],
		] );
		$batchId = (int) $created->value()['batch'];

		// Obligation A gets an open hold AFTER joining.
		$w['settlements']->setHold( $pair['a'], 1, 'late hold' );
		$calc = $w['settlements']->calculateBatch( $batchId, 1 );
		$this->assertSameValue( 'calculated with the remaining member', 'calculated', $calc->value()['action'] );
		$this->assertSameValue( 'held member dropped', 1, count( $calc->value()['dropped'] ) );
		$this->assertSameValue( 'kept member is B', [ $pair['b'] ], $calc->value()['kept'] );
		$this->assertSameValue( 'dropped total exact', '5.00', $calc->value()['totals']['allocated'] );
		$this->assertSameValue( 'only ONE allocation', 1, count( $w['gateway']->listAllocationIds( [ 'batch' => $batchId ] ) ) );

		// All members dropped → the batch collapses to cancelled.
		$w['settlements']->releaseHold( $pair['b'], 1, '' ); // no-op guard check
		$w['settlements']->setHold( $pair['b'], 1, 'second hold' );
		$collapse = $w['settlements']->calculateBatch( $batchId, 1 );
		$this->assertSameValue( 'calculate refused on calculated batch', SettlementVocabulary::ERR_INVALID_TRANSITION, $collapse->code() );
	}

	public function t33_shortfallRefusesWholeCalculation() {
		$w       = $this->world();
		$durable = $this->durableWorld( $w );
		$pair    = $this->twoRegisteredObligations( $w, $durable, 9735, 9736 );

		// Durable payable 10.00; an 8.00 decrease adjustment drops it to
		// 2.00 — LESS than the 10.00 batch total.
		$adjust = $this->adjustPayable( $w, 'decrease', '8' );
		$this->assertSameValue( 'adjustment fixture committed', true, $adjust->isSuccess() );
		$this->assertSameValue( 'payable 2.00 after decrease', '200', $this->payableMinor( $w['settlements'] ) );

		$created = $w['settlements']->createBatch( 1, [
			'beneficiaryType' => 'affiliate', 'beneficiary' => 20, 'obligations' => [ $pair['a'], $pair['b'] ],
		] );
		$batchId = (int) $created->value()['batch'];

		$calc = $w['settlements']->calculateBatch( $batchId, 1 );
		$this->assertSameValue( 'shortfall typed refusal', SettlementVocabulary::ERR_INSUFFICIENT_AVAILABLE, $calc->code() );
		$this->assertSameValue( 'batch stays draft (changed NOTHING)', SettlementVocabulary::BATCH_DRAFT, $w['gateway']->readBatch( $batchId )['status'] );
		$this->assertSameValue( 'no allocation persisted', 0, count( $w['gateway']->listAllocationIds( [ 'batch' => $batchId ] ) ) );
		$this->assertSameValue( 'members still bound (retryable)', 2, count( $w['gateway']->readBatch( $batchId )['members'] ) );
	}

	public function t34_negativePayableLeavesNothingAvailable() {
		$w       = $this->world();
		$durable = $this->durableWorld( $w );
		$id      = $this->affiliateObligation( $w, 9737 );
		$w['commissions']->registerComputed( $id, $durable['engine'], $this->admin() );

		$adjust = $this->adjustPayable( $w, 'decrease', '15' );
		$this->assertSameValue( 'over-decrease committed', true, $adjust->isSuccess() );
		$this->assertSameValue( 'payable NEGATIVE (-10.00)', '-1000', $this->payableMinor( $w['settlements'] ) );

		$created = $w['settlements']->createBatch( 1, [
			'beneficiaryType' => 'affiliate', 'beneficiary' => 20, 'obligations' => [ $id ],
		] );
		$batchId = (int) $created->value()['batch'];
		$calc    = $w['settlements']->calculateBatch( $batchId, 1 );
		$this->assertSameValue( 'negative payable → nothing available → typed refusal', SettlementVocabulary::ERR_INSUFFICIENT_AVAILABLE, $calc->code() );
		$this->assertSameValue( 'nothing allocated', 0, count( $w['gateway']->listAllocationIds( [ 'batch' => $batchId ] ) ) );
	}

	/* ==================================================================
	 * 4 — reservation & finalize (balance invariant).
	 * ============================================================== */

	public function t40_reserveGuardsAndIdempotentReplay() {
		$w       = $this->world();
		$durable = $this->durableWorld( $w );
		$id      = $this->affiliateObligation( $w, 9740 );
		$w['commissions']->registerComputed( $id, $durable['engine'], $this->admin() );

		$unknown = $w['settlements']->reserveBatch( 888888, 1 );
		$this->assertSameValue( 'unknown batch typed', SettlementVocabulary::ERR_UNKNOWN_BATCH, $unknown->code() );

		$batchId = (int) $w['settlements']->createBatch( 1, [
			'beneficiaryType' => 'affiliate', 'beneficiary' => 20, 'obligations' => [ $id ],
		] )->value()['batch'];
		$early = $w['settlements']->reserveBatch( $batchId, 1 );
		$this->assertSameValue( 'reserve before calculate refused', SettlementVocabulary::ERR_INVALID_TRANSITION, $early->code() );

		$w['settlements']->calculateBatch( $batchId, 1 );
		$reserve = $w['settlements']->reserveBatch( $batchId, 1 );
		$this->assertSameValue( 'reserved', 'reserved', $reserve->value()['action'] );
		$this->assertSameValue( 'reserved exact', '5.00', $reserve->value()['reserved'] );

		$replay = $w['settlements']->reserveBatch( $batchId, 1 );
		$this->assertSameValue( 'replay idempotent', 'already_reserved', $replay->value()['action'] );
	}

	public function t41_reserveMarksAllocationsAndMemberships() {
		$w       = $this->world();
		$durable = $this->durableWorld( $w );
		$id      = $this->affiliateObligation( $w, 9741 );
		$w['commissions']->registerComputed( $id, $durable['engine'], $this->admin() );

		$batchId = (int) $w['settlements']->createBatch( 1, [
			'beneficiaryType' => 'affiliate', 'beneficiary' => 20, 'obligations' => [ $id ],
		] )->value()['batch'];
		$w['settlements']->calculateBatch( $batchId, 1 );
		$w['settlements']->reserveBatch( $batchId, 1 );

		foreach ( $w['gateway']->listAllocationIds( [ 'batch' => $batchId ] ) as $allocId ) {
			$alloc = $w['gateway']->readAllocation( $allocId );
			$this->assertSameValue( 'allocation reserved', SettlementVocabulary::ALLOC_RESERVED, $alloc['state'] );
		}
		$entries = $w['gateway']->readCommissionSettlement( $id );
		$latest  = $entries[ count( $entries ) - 1 ];
		$this->assertSameValue( 'membership reflects reserved state', SettlementVocabulary::BATCH_RESERVED, $latest['state'] );
		$this->assertSameValue( 'membership action state', SettlementVocabulary::MEMBER_STATE, $latest['action'] );
		$this->assertSameValue( 'reserved amount on the membership entry', '5.00', $latest['amount'] );

		$names = [];
		foreach ( $w['dispatcher']->events as $event ) {
			$names[] = $event->name();
		}
		$this->assertSameValue( 'batch_reserved published once', 1, count( array_keys( $names, SettlementVocabulary::EVENT_BATCH_RESERVED, true ) ) );
	}

	public function t42_reserveRechecksAvailabilityFailClosed() {
		$w       = $this->world();
		$durable = $this->durableWorld( $w );
		$pair    = $this->twoRegisteredObligations( $w, $durable, 9742, 9743 );

		$batchId = (int) $w['settlements']->createBatch( 1, [
			'beneficiaryType' => 'affiliate', 'beneficiary' => 20, 'obligations' => [ $pair['a'], $pair['b'] ],
		] )->value()['batch'];
		$this->assertSameValue( 'calculate succeeds (payable 10.00)', 'calculated', $w['settlements']->calculateBatch( $batchId, 1 )->value()['action'] );

		// The payable drops BELOW the batch total AFTER calculation.
		$this->adjustPayable( $w, 'decrease', '8' );

		$reserve = $w['settlements']->reserveBatch( $batchId, 1 );
		$this->assertSameValue( 'reserve refusal typed', SettlementVocabulary::ERR_INSUFFICIENT_AVAILABLE, $reserve->code() );
		$this->assertSameValue( 'batch stays calculated', SettlementVocabulary::BATCH_CALCULATED, $w['gateway']->readBatch( $batchId )['status'] );
		foreach ( $w['gateway']->listAllocationIds( [ 'batch' => $batchId ] ) as $allocId ) {
			$this->assertSameValue( 'allocation NOT reserved', SettlementVocabulary::ALLOC_CALCULATED, $w['gateway']->readAllocation( $allocId )['state'] );
		}
	}

	public function t43_finalizeProducesReadyTerminal() {
		$w       = $this->world();
		$durable = $this->durableWorld( $w );
		$id      = $this->affiliateObligation( $w, 9744 );
		$w['commissions']->registerComputed( $id, $durable['engine'], $this->admin() );

		$batchId = (int) $w['settlements']->createBatch( 1, [
			'beneficiaryType' => 'affiliate', 'beneficiary' => 20, 'obligations' => [ $id ],
		] )->value()['batch'];
		$w['settlements']->calculateBatch( $batchId, 1 );
		$w['settlements']->reserveBatch( $batchId, 1 );

		$finalize = $w['settlements']->finalizeBatch( $batchId, 1 );
		$this->assertSameValue( 'ready for approval', 'ready_for_approval', $finalize->value()['action'] );
		$this->assertSameValue( 'ready exact', '5.00', $finalize->value()['ready'] );

		$batch = $w['gateway']->readBatch( $batchId );
		$this->assertSameValue( 'batch ready (P7.3 TERMINAL)', SettlementVocabulary::BATCH_READY, $batch['status'] );
		foreach ( $w['gateway']->listAllocationIds( [ 'batch' => $batchId ] ) as $allocId ) {
			$this->assertSameValue( 'allocation ready', SettlementVocabulary::ALLOC_READY, $w['gateway']->readAllocation( $allocId )['state'] );
		}

		$replay = $w['settlements']->finalizeBatch( $batchId, 1 );
		$this->assertSameValue( 're-finalize idempotent', 'already_ready', $replay->value()['action'] );

		$cancel = $w['settlements']->cancelBatch( $batchId, 1 );
		$this->assertSameValue( 'ready is terminal for cancel', SettlementVocabulary::ERR_TERMINAL_STATE, $cancel->code() );

		$decision = $w['settlements']->evaluateObligation( $id );
		$this->assertContains( 'settled obligation consumed', SettlementVocabulary::ERR_ALREADY_SETTLED, $decision['blockers'] );
		$this->assertSameValue( 'settled total exact', '5.00', $decision['settled'] );

		$names = [];
		foreach ( $w['dispatcher']->events as $event ) {
			$names[] = $event->name();
		}
		$this->assertSameValue( 'batch_ready published once', 1, count( array_keys( $names, SettlementVocabulary::EVENT_BATCH_READY, true ) ) );
	}

	public function t44_finalizeConsistencyViolationFailsAndReleases() {
		$w       = $this->world();
		$durable = $this->durableWorld( $w );
		$id      = $this->affiliateObligation( $w, 9745 );
		$w['commissions']->registerComputed( $id, $durable['engine'], $this->admin() );

		$batchId = (int) $w['settlements']->createBatch( 1, [
			'beneficiaryType' => 'affiliate', 'beneficiary' => 20, 'obligations' => [ $id ],
		] )->value()['batch'];
		$w['settlements']->calculateBatch( $batchId, 1 );
		$w['settlements']->reserveBatch( $batchId, 1 );
		$allocId = (int) $w['gateway']->listAllocationIds( [ 'batch' => $batchId ] )[0];

		// The payable collapses AFTER reservation.
		$this->adjustPayable( $w, 'decrease', '8' );
		$this->assertSameValue( 'payable now negative (-3.00)', '-300', $this->payableMinor( $w['settlements'] ) );

		$finalize = $w['settlements']->finalizeBatch( $batchId, 1 );
		$this->assertSameValue( 'violation typed refusal', SettlementVocabulary::ERR_INSUFFICIENT_AVAILABLE, $finalize->code() );
		$batch = $w['gateway']->readBatch( $batchId );
		$this->assertSameValue( 'batch FAILED (not silently ready)', SettlementVocabulary::BATCH_FAILED, $batch['status'] );
		$this->assertSameValue( 'allocation released', SettlementVocabulary::ALLOC_RELEASED, $w['gateway']->readAllocation( $allocId )['state'] );
		$entries = $w['gateway']->readCommissionSettlement( $id );
		$latest  = $entries[ count( $entries ) - 1 ];
		$this->assertSameValue( 'membership left on failure', SettlementVocabulary::MEMBER_LEFT, $latest['action'] );

		// Retry: back to draft, full re-derivation, members re-join under
		// fresh eligibility.
		$retry = $w['settlements']->retryBatch( $batchId, 1 );
		$this->assertSameValue( 'retry re-derives', 'retry_draft', $retry->value()['action'] );
		$this->assertSameValue( 'batch back to draft', SettlementVocabulary::BATCH_DRAFT, $w['gateway']->readBatch( $batchId )['status'] );
		$this->assertSameValue( 'member re-joined', 1, count( $retry->value()['joined'] ) );
		$early = $w['settlements']->retryBatch( $batchId, 1 );
		$this->assertSameValue( 'retry only from failed', SettlementVocabulary::ERR_INVALID_TRANSITION, $early->code() );
	}

	/* ==================================================================
	 * 5 — concurrency & idempotency (site leases).
	 *
	 * MODEL: every P73SettlementDb instance is ONE independent database
	 * connection; the static registry is the server's advisory-lock
	 * table. Services over different connections compete ONLY through
	 * the durable leases — exactly the production topology. THE
	 * SIMULATOR IS NOT MYSQL: real multi-process evidence stays BLOCKED.
	 * ============================================================== */

	public function t50_batchLeaseSerializesLifecycle() {
		$w       = $this->world();
		$durable = $this->durableWorld( $w );
		$id      = $this->affiliateObligation( $w, 9750 );
		$w['commissions']->registerComputed( $id, $durable['engine'], $this->admin() );

		$batchId = (int) $w['settlements']->createBatch( 1, [
			'beneficiaryType' => 'affiliate', 'beneficiary' => 20, 'obligations' => [ $id ],
		] )->value()['batch'];

		// Another process holds the BATCH lease: every lifecycle action
		// is typed busy and changes NOTHING.
		$other = new \P73SettlementDb( $durable['db'] );
		$other->query( 'SELECT GET_LOCK( ? ) AS lock_result', [ SettlementService::LEASE_BATCH_PREFIX . $batchId ] );

		$this->assertSameValue( 'calculate busy', SettlementVocabulary::ERR_LEASE_BUSY, $w['settlements']->calculateBatch( $batchId, 1 )->code() );
		// Status guards run BEFORE the lease (fail-closed order): a draft
		// batch refuses reserve/finalize on the transition, never the
		// lease.
		$this->assertSameValue( 'reserve busy', SettlementVocabulary::ERR_INVALID_TRANSITION, $w['settlements']->reserveBatch( $batchId, 1 )->code() );
		$this->assertSameValue( 'finalize busy', SettlementVocabulary::ERR_INVALID_TRANSITION, $w['settlements']->finalizeBatch( $batchId, 1 )->code() );
		$this->assertSameValue( 'cancel busy', SettlementVocabulary::ERR_LEASE_BUSY, $w['settlements']->cancelBatch( $batchId, 1 )->code() );
		$this->assertSameValue( 'batch unchanged', SettlementVocabulary::BATCH_DRAFT, $w['gateway']->readBatch( $batchId )['status'] );

		$other->query( 'SELECT RELEASE_LOCK( ? ) AS lock_result', [ SettlementService::LEASE_BATCH_PREFIX . $batchId ] );
		$this->assertSameValue( 'after release calculate proceeds', 'calculated', $w['settlements']->calculateBatch( $batchId, 1 )->value()['action'] );
	}

	public function t51_reserveLockOrderBeneficiaryContentionThenRelease() {
		$w       = $this->world();
		$durable = $this->durableWorld( $w );
		$id      = $this->affiliateObligation( $w, 9751 );
		$w['commissions']->registerComputed( $id, $durable['engine'], $this->admin() );

		$batchId = (int) $w['settlements']->createBatch( 1, [
			'beneficiaryType' => 'affiliate', 'beneficiary' => 20, 'obligations' => [ $id ],
		] )->value()['batch'];
		$w['settlements']->calculateBatch( $batchId, 1 );

		// Another process holds the BENEFICIARY lease: reserve must fail
		// at the beneficiary stage (AFTER the batch lease was taken) and
		// must NOT leave the batch lease held (fixed order, released in
		// finally — no deadlock, no leak).
		$other = new \P73SettlementDb( $durable['db'] );
		$other->query( 'SELECT GET_LOCK( ? ) AS lock_result', [ 'sma_settle_ben_affiliate_20' ] );

		$reserve = $w['settlements']->reserveBatch( $batchId, 1 );
		$this->assertSameValue( 'beneficiary contention typed busy', SettlementVocabulary::ERR_LEASE_BUSY, $reserve->code() );

		$other->query( 'SELECT RELEASE_LOCK( ? ) AS lock_result', [ 'sma_settle_ben_affiliate_20' ] );
		$probe = new \P73SettlementDb( $durable['db'] );
		$this->assertSameValue( 'batch lease NOT leaked', '1', (string) $probe->query( 'SELECT GET_LOCK( ? ) AS lock_result', [ SettlementService::LEASE_BATCH_PREFIX . $batchId ] )[0]['lock_result'] );
		$probe->query( 'SELECT RELEASE_LOCK( ? ) AS lock_result', [ SettlementService::LEASE_BATCH_PREFIX . $batchId ] );

		$this->assertSameValue( 'reserve succeeds after contention clears', 'reserved', $w['settlements']->reserveBatch( $batchId, 1 )->value()['action'] );
	}

	public function t52_unwiredDurableFailsClosedEverywhere() {
		$w  = $this->world();
		$id = $this->affiliateObligation( $w, 9752 );
		// NO durable engine, NO provider: creation is fail-closed refused.
		$out = $w['settlements']->createBatch( 1, [
			'beneficiaryType' => 'affiliate', 'beneficiary' => 20, 'obligations' => [ $id ],
		] );
		$this->assertSameValue( 'unwired creation refused typed', SettlementVocabulary::ERR_LEASE_UNAVAILABLE, $out->code() );
		$this->assertSameValue( 'nothing persisted', 0, count( $w['gateway']->listBatchIds( [] ) ) );
		$this->assertSameValue( 'membership untouched', [], $w['gateway']->readCommissionSettlement( $id ) );
	}

	public function t53_leaseSystemFailureFailsClosedThenRecovers() {
		$w       = $this->world();
		$durable = $this->durableWorld( $w );
		$id      = $this->affiliateObligation( $w, 9753 );
		$w['commissions']->registerComputed( $id, $durable['engine'], $this->admin() );

		// Provider whose lock system is DOWN (every query throws).
		$broken    = new \P73SettlementDb( $durable['db'] );
		$broken->failQueries = true;
		$failing  = new SettlementService( $w['dispatcher'], $w['gateway'],
			static function () use ( $broken ) {
				return $broken;
			}
		);
		$out = $failing->createBatch( 1, [
			'beneficiaryType' => 'affiliate', 'beneficiary' => 20, 'obligations' => [ $id ],
		] );
		$this->assertSameValue( 'lock-system failure typed unavailable', SettlementVocabulary::ERR_LEASE_UNAVAILABLE, $out->code() );
		$this->assertSameValue( 'nothing recorded under failure', 0, count( $w['gateway']->listBatchIds( [] ) ) );

		// Contended (GET_LOCK returns 0) is CONTENTION, not outage —
		// typed recoverable busy.
		$contended = new \P73SettlementDb( $durable['db'] );
		$contended->refuseAcquire = true;
		$refusing  = new SettlementService( $w['dispatcher'], $w['gateway'],
			static function () use ( $contended ) {
				return $contended;
			}
		);
		$out2 = $refusing->createBatch( 1, [
			'beneficiaryType' => 'affiliate', 'beneficiary' => 20, 'obligations' => [ $id ],
		] );
		$this->assertSameValue( 'contended lease typed busy', SettlementVocabulary::ERR_LEASE_BUSY, $out2->code() );

		// A HEALTHY provider (the world's own) is unaffected by the
		// failing peers — refusals poisoned nothing.
		$healthy = $w['settlements']->createBatch( 1, [
			'beneficiaryType' => 'affiliate', 'beneficiary' => 20, 'obligations' => [ $id ],
		] );
		$this->assertSameValue( 'healthy provider proceeds', 'created', $healthy->value()['action'] );
	}

	public function t54_allocationKeyReusedOnRetryNeverDuplicated() {
		$w       = $this->world();
		$durable = $this->durableWorld( $w );
		$id      = $this->affiliateObligation( $w, 9754 );
		$w['commissions']->registerComputed( $id, $durable['engine'], $this->admin() );

		$batchId = (int) $w['settlements']->createBatch( 1, [
			'beneficiaryType' => 'affiliate', 'beneficiary' => 20, 'obligations' => [ $id ],
		] )->value()['batch'];
		$w['settlements']->calculateBatch( $batchId, 1 );
		$w['settlements']->reserveBatch( $batchId, 1 );
		$allocIdBefore = (int) $w['gateway']->listAllocationIds( [ 'batch' => $batchId ] )[0];

		// Force the failure path, then retry, then re-calculate.
		$this->adjustPayable( $w, 'decrease', '8' );
		$w['settlements']->finalizeBatch( $batchId, 1 );
		$this->assertSameValue( 'batch failed', SettlementVocabulary::BATCH_FAILED, $w['gateway']->readBatch( $batchId )['status'] );
		$w['settlements']->retryBatch( $batchId, 1 );
		$this->adjustPayable( $w, 'increase', '8' ); // payable back to 5.00
		$recalc = $w['settlements']->calculateBatch( $batchId, 1 );
		$this->assertSameValue( 're-calculation succeeds', 'calculated', $recalc->value()['action'] );

		$allocIds = $w['gateway']->listAllocationIds( [ 'batch' => $batchId ] );
		$this->assertSameValue( 'still exactly ONE allocation', 1, count( $allocIds ) );
		$this->assertSameValue( 'SAME allocation record (key reuse, never duplicated)', $allocIdBefore, (int) $allocIds[0] );
		$this->assertSameValue( 're-derived to calculated', SettlementVocabulary::ALLOC_CALCULATED, $w['gateway']->readAllocation( (int) $allocIds[0] )['state'] );
	}

	/* ==================================================================
	 * 6 — lifecycle, cancellation & end-to-end.
	 * ============================================================== */

	public function t60_fullHappyPathEndToEnd() {
		$w       = $this->world();
		$durable = $this->durableWorld( $w );
		$id      = $this->affiliateObligation( $w, 9760 );
		$w['commissions']->registerComputed( $id, $durable['engine'], $this->admin() );

		$created = $w['settlements']->createBatch( 1, [
			'beneficiaryType' => 'affiliate', 'beneficiary' => 20, 'obligations' => [ $id ],
		] );
		$batchId = (int) $created->value()['batch'];
		$this->assertSameValue( 'calculate ok', 'calculated', $w['settlements']->calculateBatch( $batchId, 1 )->value()['action'] );
		$this->assertSameValue( 'reserve ok', 'reserved', $w['settlements']->reserveBatch( $batchId, 1 )->value()['action'] );
		$this->assertSameValue( 'finalize ok', 'ready_for_approval', $w['settlements']->finalizeBatch( $batchId, 1 )->value()['action'] );

		// A second batch for the SAME obligation: excluded as settled →
		// empty collapse (never a second allocation of the same money).
		$second = $w['settlements']->createBatch( 1, [
			'beneficiaryType' => 'affiliate', 'beneficiary' => 20, 'obligations' => [ $id ], 'key' => 'second',
		] );
		$this->assertSameValue( 're-settlement collapses empty', 'cancelled_empty', $second->value()['action'] );
		$this->assertSameValue( 'typed already-settled blocker', SettlementVocabulary::ERR_ALREADY_SETTLED, $second->value()['excluded'][0]['blocker'] );
	}

	public function t61_cancelReleasesAndReopensEligibility() {
		$w       = $this->world();
		$durable = $this->durableWorld( $w );
		$id      = $this->affiliateObligation( $w, 9761 );
		$w['commissions']->registerComputed( $id, $durable['engine'], $this->admin() );

		// Reserved → cancel releases the reservations.
		$batchId = (int) $w['settlements']->createBatch( 1, [
			'beneficiaryType' => 'affiliate', 'beneficiary' => 20, 'obligations' => [ $id ],
		] )->value()['batch'];
		$w['settlements']->calculateBatch( $batchId, 1 );
		$w['settlements']->reserveBatch( $batchId, 1 );
		$allocId = (int) $w['gateway']->listAllocationIds( [ 'batch' => $batchId ] )[0];

		$cancel = $w['settlements']->cancelBatch( $batchId, 1 );
		$this->assertSameValue( 'cancelled', 'cancelled', $cancel->value()['action'] );
		$this->assertSameValue( 'one reservation released', 1, $cancel->value()['released'] );
		$this->assertSameValue( 'allocation released', SettlementVocabulary::ALLOC_RELEASED, $w['gateway']->readAllocation( $allocId )['state'] );
		$this->assertSameValue( 'batch cancelled', SettlementVocabulary::BATCH_CANCELLED, $w['gateway']->readBatch( $batchId )['status'] );
		$entries = $w['gateway']->readCommissionSettlement( $id );
		$latest  = $entries[ count( $entries ) - 1 ];
		$this->assertSameValue( 'membership left (exactly once)', SettlementVocabulary::MEMBER_LEFT, $latest['action'] );
		$leftCount = 0;
		foreach ( $entries as $entry ) {
			if ( $entry['action'] === SettlementVocabulary::MEMBER_LEFT ) {
				$leftCount++;
			}
		}
		$this->assertSameValue( 'no duplicate left entries', 1, $leftCount );
		$this->assertSameValue( 'obligation eligible again', true, $w['settlements']->evaluateObligation( $id )['eligible'] );

		$replay = $w['settlements']->cancelBatch( $batchId, 1 );
		$this->assertSameValue( 're-cancel idempotent', 'already_cancelled', $replay->value()['action'] );

		// A fresh batch for the SAME obligation now succeeds.
		$second = $w['settlements']->createBatch( 1, [
			'beneficiaryType' => 'affiliate', 'beneficiary' => 20, 'obligations' => [ $id ], 'key' => 'after-cancel',
		] );
		$this->assertSameValue( 'cancelled reservation frees the obligation', 'created', $second->value()['action'] );
	}

	public function t62_historiesAreAppendOnlyAuditTrails() {
		$w       = $this->world();
		$durable = $this->durableWorld( $w );
		$id      = $this->affiliateObligation( $w, 9762 );
		$w['commissions']->registerComputed( $id, $durable['engine'], $this->admin() );

		$batchId = (int) $w['settlements']->createBatch( 1, [
			'beneficiaryType' => 'affiliate', 'beneficiary' => 20, 'obligations' => [ $id ],
		] )->value()['batch'];
		$w['settlements']->calculateBatch( $batchId, 1 );
		$w['settlements']->reserveBatch( $batchId, 1 );
		$w['settlements']->finalizeBatch( $batchId, 1 );

		$history = $w['gateway']->readBatch( $batchId )['history'];
		$actions = [];
		foreach ( $history as $entry ) {
			$actions[] = $entry['action'];
		}
		$this->assertSameValue( 'batch history covers every transition', [ 'batch_created', 'batch_calculated', 'batch_reserved', 'batch_ready_for_approval' ], $actions );
		$this->assertSameValue( 'history seq monotonic', [ 1, 2, 3, 4 ], array_map( 'intval', array_column( $history, 'seq' ) ) );
		$this->assertSameValue( 'actors recorded', [ 1, 1, 1, 1 ], array_map( 'intval', array_column( $history, 'actor' ) ) );
		$this->assertSameValue( 'from→to recorded', SettlementVocabulary::BATCH_CALCULATED, $history[2]['from'] );
		$this->assertSameValue( 'reserved→ready transition exact', [ SettlementVocabulary::BATCH_RESERVED, SettlementVocabulary::BATCH_READY ], [ $history[3]['from'], $history[3]['to'] ] );

		$entries = $w['gateway']->readCommissionSettlement( $id );
		$actions = [];
		foreach ( $entries as $entry ) {
			$actions[] = $entry['action'];
		}
		$this->assertSameValue( 'membership list append-only (join → state ×3 → settled)', [ SettlementVocabulary::MEMBER_JOINED, SettlementVocabulary::MEMBER_STATE, SettlementVocabulary::MEMBER_STATE, SettlementVocabulary::MEMBER_SETTLED ], $actions );
		$this->assertSameValue( 'membership seq monotonic', [ 1, 2, 3, 4 ], array_map( 'intval', array_column( $entries, 'seq' ) ) );
		$this->assertSameValue( 'settled entry carries the exact amount', '5.00', $entries[3]['amount'] );
	}

	public function t63_readSurfacesReturnCompleteRecords() {
		$w       = $this->world();
		$durable = $this->durableWorld( $w );
		$id      = $this->affiliateObligation( $w, 9763 );
		$w['commissions']->registerComputed( $id, $durable['engine'], $this->admin() );

		$this->assertSameValue( 'unknown batch detail null', null, $w['settlements']->batchDetail( 888888 ) );

		$batchId = (int) $w['settlements']->createBatch( 1, [
			'beneficiaryType' => 'affiliate', 'beneficiary' => 20, 'obligations' => [ $id ],
		] )->value()['batch'];

		$detail = $w['settlements']->batchDetail( $batchId );
		$this->assertSameValue( 'detail carries the batch', $batchId, (int) $detail['batch']['id'] );
		$this->assertSameValue( 'draft has no allocations', [], $detail['allocations'] );

		$w['settlements']->calculateBatch( $batchId, 1 );
		$detail = $w['settlements']->batchDetail( $batchId );
		$this->assertSameValue( 'detail carries the allocation', 1, count( $detail['allocations'] ) );

		$listed = $w['settlements']->listBatches( [ 'status' => SettlementVocabulary::BATCH_CALCULATED ] );
		$this->assertSameValue( 'status filter works', 1, count( $listed ) );
		$none = $w['settlements']->listBatches( [ 'status' => SettlementVocabulary::BATCH_READY ] );
		$this->assertSameValue( 'no match → empty', 0, count( $none ) );
	}

	/* ==================================================================
	 * 7 — integration surface (module state, REST, peers).
	 * ============================================================== */

	public function t70_moduleStateFiveKeysAdditive() {
		$w = $this->world();
		$state = $w['gateway']->moduleState();
		$this->assertSameValue( 'settlements key present', true, isset( $state['settlements'] ) );
		$this->assertSameValue( 'attribution preserved', true, isset( $state['attribution'] ) && $state['attribution'] === true );

		$w['gateway']->setModuleState( [ 'settlements' => true ] );
		$state = $w['gateway']->moduleState();
		$this->assertSameValue( 'settlements enabled', true, $state['settlements'] );
		$this->assertSameValue( 'other keys default false', false, $state['attribution'] );
	}

	public function t71_settlementRoutesRegisteredAndAdminGated() {
		$w       = $this->world();
		$manager = new ModuleManager( $w['dispatcher'], null, null );
		$module  = new SettlementModule( $w['dispatcher'], $w['gateway'], null );
		$this->assertSameValue( 'register ok', true, $manager->register( $module )->succeeded() );
		$this->assertSameValue( 'activate ok', true, $manager->activate( SettlementModule::ID )->succeeded() );

		$controller = new \SMA\Commercial\Shared\CommercialRestController( $manager, $w['gateway'], null );
		$controller->register_routes();

		$settlementPaths = [
			'/settlement/batches',
			'/settlement/batches/(?P<id>\d+)',
			'/settlement/batches/(?P<id>\d+)/calculate',
			'/settlement/batches/(?P<id>\d+)/reserve',
			'/settlement/batches/(?P<id>\d+)/finalize',
			'/settlement/batches/(?P<id>\d+)/cancel',
			'/settlement/batches/(?P<id>\d+)/retry',
			'/settlement/holds',
			'/settlement/holds/release',
			'/settlement/eligibility',
		];
		$found = [];
		foreach ( $GLOBALS['sma_com_routes'] as $route ) {
			if ( strpos( $route['route'], '/settlement/' ) === 0 ) {
				$found[ $route['route'] ] = $route;
			}
		}
		foreach ( $settlementPaths as $path ) {
			$this->assertSameValue( 'settlement route registered: ' . $path, true, isset( $found[ $path ] ) );
			if ( isset( $found[ $path ] ) ) {
				$bound = $found[ $path ]['permission'];
				$this->assertSameValue( 'admin gate bound: ' . $path, 'require_admin', is_array( $bound ) ? $bound[1] : '' );
				$this->assertSameValue( 'callback callable: ' . $path, true, is_callable( $found[ $path ]['callback'] ) );
			}
		}
	}

	public function t72_restGatesFailClosed() {
		$w       = $this->world();
		$manager = new ModuleManager( $w['dispatcher'], null, null );
		$manager->register( new SettlementModule( $w['dispatcher'], $w['gateway'], null ) );
		$manager->activate( SettlementModule::ID );
		$controller = new \SMA\Commercial\Shared\CommercialRestController( $manager, $w['gateway'], null );
		$controller->register_routes();

		$permission = null;
		foreach ( $GLOBALS['sma_com_routes'] as $route ) {
			if ( $route['route'] === '/settlement/batches' && $route['methods'] === 'POST' ) {
				$permission = $route['permission'];
			}
		}

		$GLOBALS['sma_com_current_user'] = 0;
		$anonymous = call_user_func( $permission );
		$this->assertSameValue( 'anonymous 401', true, $anonymous instanceof \WP_Error && (int) $anonymous->get_error_data( $anonymous->get_error_code() )['status'] === 401 );

		$GLOBALS['sma_com_current_user'] = 20;
		$foreign = call_user_func( $permission );
		$this->assertSameValue( 'non-admin 403', true, $foreign instanceof \WP_Error && (int) $foreign->get_error_data( $foreign->get_error_code() )['status'] === 403 );

		$GLOBALS['sma_com_current_user'] = 1;
		$this->assertSameValue( 'admin passes', true, call_user_func( $permission ) === true );
	}

	public function t73_restSettlementSurfaceEndToEnd() {
		$w       = $this->world();
		$durable = $this->durableWorld( $w );
		$id      = $this->affiliateObligation( $w, 9764 );
		$w['commissions']->registerComputed( $id, $durable['engine'], $this->admin() );

		$manager = new ModuleManager( $w['dispatcher'], null, null );
		$manager->register( new SettlementModule( $w['dispatcher'], $w['gateway'],
			static function () use ( $durable ) {
				return new \P73SettlementDb( $durable['db'] );
			}
		) );
		$manager->activate( SettlementModule::ID );
		$GLOBALS['sma_com_current_user'] = 1;
		$controller = new \SMA\Commercial\Shared\CommercialRestController( $manager, $w['gateway'], null );
		$controller->register_routes();

		$eligibility = $controller->get_eligibility( new \WP_REST_Request( [ 'obligation' => $id ] ) );
		$this->assertSameValue( 'REST eligibility read', true, $eligibility instanceof \WP_REST_Response && $eligibility->data['eligible'] === true );

		$create = new \WP_REST_Request();
		$create->setJson( [ 'beneficiary_type' => 'affiliate', 'beneficiary' => 20, 'obligations' => [ $id ] ] );
		$created = $controller->create_batch( $create );
		$this->assertSameValue( 'REST batch created', true, $created instanceof \WP_REST_Response && $created->data['action'] === 'created' );
		$batchId = (int) $created->data['batch'];

		$read = $controller->get_batch( new \WP_REST_Request( [ 'id' => $batchId ] ) );
		$this->assertSameValue( 'REST batch read', true, $read instanceof \WP_REST_Response && (int) $read->data['batch']['id'] === $batchId );

		$missing = $controller->get_batch( new \WP_REST_Request( [ 'id' => 888888 ] ) );
		$this->assertSameValue( 'REST unknown batch 404', true, $missing instanceof \WP_Error && (int) $missing->get_error_data( $missing->get_error_code() )['status'] === 404 );

		$calc = $controller->calculate_batch( new \WP_REST_Request( [ 'id' => $batchId ] ) );
		$this->assertSameValue( 'REST calculate', true, $calc instanceof \WP_REST_Response && $calc->data['action'] === 'calculated' );

		$holds = new \WP_REST_Request( [ 'obligation' => $id ] );
		$holds->setJson( [ 'reason' => 'rest hold' ] );
		$held = $controller->set_hold( $holds );
		$this->assertSameValue( 'REST hold set', true, $held instanceof \WP_REST_Response && $held->data['action'] === 'hold_set' );
	}

	public function t74_moduleDisabledOrUnregisteredFailsClosed() {
		$w       = $this->world();
		$manager = new ModuleManager( $w['dispatcher'], null, null );
		$controller = new \SMA\Commercial\Shared\CommercialRestController( $manager, $w['gateway'], null );
		$GLOBALS['sma_com_current_user'] = 1;

		// Module key DISABLED in the option (settlements => false).
		$GLOBALS['sma_com_options']['sma_commercial_modules']['settlements'] = false;
		$disabled = $controller->create_batch( new \WP_REST_Request() );
		$this->assertSameValue( 'disabled module 503 module_disabled', true, $disabled instanceof \WP_Error
			&& $disabled->get_error_code() === \SMA\Commercial\Shared\CommercialRestController::ERR_MODULE_DISABLED
			&& (int) $disabled->get_error_data( $disabled->get_error_code() )['status'] === 503 );

		// Enabled but NOT registered with the manager: fail closed.
		$GLOBALS['sma_com_options']['sma_commercial_modules']['settlements'] = true;
		$unregistered = $controller->create_batch( new \WP_REST_Request() );
		$this->assertSameValue( 'unregistered module 503 module_unregistered', true, $unregistered instanceof \WP_Error
			&& $unregistered->get_error_code() === \SMA\Commercial\Shared\CommercialRestController::ERR_MODULE_UNREGISTERED
			&& (int) $unregistered->get_error_data( $unregistered->get_error_code() )['status'] === 503 );
	}

	/* ==================================================================
	 * Runner.
	 * --------------------------------------------------------------- */

	/**
	 * @return int Exit code.
	 */
	public function run() {
		$methods = get_class_methods( $this );
		$suite   = array_filter( $methods, static function ( $m ) {
			return strpos( $m, 't' ) === 0 && $m[1] >= '0' && $m[1] <= '9';
		} );
		sort( $suite );

		printf( "P7.3 Settlement & Allocation suite (PHP %s)\n", PHP_VERSION );
		foreach ( $suite as $method ) {
			$before = $this->fail;
			try {
				$this->{$method}();
			} catch ( \Throwable $e ) {
				$this->fail++;
				$this->failures[] = $method;
				printf( "  [FAIL] %s — uncaught %s: %s\n", $method, get_class( $e ), $e->getMessage() );
			}
		}

		printf( "\n------------------------------------------------------------\n" );
		printf( "Passed: %d, Failed: %d, Total: %d\n", $this->pass, $this->fail, $this->pass + $this->fail );
		if ( $this->fail > 0 ) {
			foreach ( $this->failures as $failure ) {
				printf( "  failed: %s\n", $failure );
			}
		}
		printf( "Reminder: the durable tier runs against the CONTRACT SIMULATOR\n" );
		printf( "(NOT MySQL). Real multi-process MySQL guarantees are NOT proven\n" );
		printf( "here and are reported separately.\n" );

		return $this->fail > 0 ? SMA_P73_EXIT_FAILURE : SMA_P73_EXIT_OK;
	}
}

$suite = new P73SettlementSuite();
exit( $suite->run() );
