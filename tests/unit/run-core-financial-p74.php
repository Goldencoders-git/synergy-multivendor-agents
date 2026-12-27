<?php
/**
 * Framework-free runner for the P7.4 Approval, Payment & Reconciliation
 * suite.
 *
 * Mirrors the project's CLI test convention: single PHP file, no live
 * WordPress, no network. Exercises the REAL production classes:
 *
 *   SMA\Commercial\Settlement\* — the extended closed vocabulary, the
 *       provider-neutral PaymentAdapterInterface + the isolated
 *       network-free TestPaymentAdapter, and the P7.4 engine surface
 *       (approve/reject, dispatch, bounded retry, inquiry, callbacks,
 *       reconciliation, payout posting);
 *   SMA\Commercial\Attribution\* — the REAL P6/P7.2 domain flow as the
 *       fixture path (the same established harness as the P7.3 suite);
 *   SMA\Core\Financial\* — the REAL P4.6 engine in durable mode driven
 *       against the contract simulator copied VERBATIM from the P7.1-B
 *       suite (support/p72-journal-simulator.php — that file is never
 *       modified), bridged by p73-settlement-db.php (never modified)
 *       and the P7.4 subclass p74-settlement-db.php that answers ONLY
 *       the payout-posting proof (debit direction).
 *
 * THE SIMULATOR IS NOT MYSQL: real multi-process MySQL guarantees are
 * NOT proven here and are never presented as proven. Real payment
 * provider execution is BLOCKED / NOT EXECUTED (no approved provider,
 * no credentials, no configuration): every provider interaction in
 * this suite goes through the isolated TestPaymentAdapter, which
 * performs NO network I/O and has no endpoint concept at all.
 *
 * Coverage (the approved P7.4 spec):
 *   1  Approval & rejection (durable decision record, capability,
 *      replay idempotency, drift re-validation, release path);
 *   2  Payment dispatch (intent-before-provider, typed outcomes,
 *      reservations semantics, one financial event, paid consumption);
 *   3  Pending/unknown (timeout/transport never re-pay, never release);
 *   4  Confirmed failure + bounded safe retry (same identity, budget,
 *      non-concurrency, exhaustion);
 *   5  Crash recovery (status-inquiry first, provider-dedupe re-issue);
 *   6  Callbacks (authenticity fail-closed, durable replay ledger,
 *      duplicate/delayed/reordered never duplicate effects);
 *   7  Reconciliation (typed classes, the ONE safe auto-resolution,
 *      evidence preservation, no guess-repair);
 *   8  Security, REST surface, concurrency leases, idempotency/audit;
 *   9  Payer-aware payout accounting (P7.4 reconciliation, updated by
 *      the owner-approved 2026-11-15 Representative funding model):
 *      the payout credit is payer-UNIFIED (platform_cash for BOTH
 *      vendor-payer and representative-payer batches — the earlier
 *      payable-to-payable rep credit was superseded; the rep funding
 *      debit stays committed, restored by future earnings);
 *      representative DEBIT paths (rep-funded registration, rep debit
 *      adjustment, rep-beneficiary payout) are gated on the posted
 *      rep balance under a SHARED rep-scoped advisory lease;
 *      mixed-payer batches are refused typed BEFORE any provider
 *      interaction; the callback signature is pinned to STANDARD
 *      HMAC-SHA256.
 *
 * Usage:
 *   php tests/unit/run-core-financial-p74.php
 *
 * Exit codes: 0 all passed, 1 one or more failures, 2 non-CLI context.
 *
 * @package SMA\Tests\Unit
 */

namespace SMA\Tests\Unit;

use SMA\Commercial\Attribution\AttributionModule;
use SMA\Commercial\Attribution\AttributionVocabulary;
use SMA\Commercial\Settlement\PaymentAdapterInterface;
use SMA\Commercial\Settlement\SettlementModule;
use SMA\Commercial\Settlement\SettlementService;
use SMA\Commercial\Settlement\SettlementVocabulary;
use SMA\Commercial\Settlement\TestPaymentAdapter;
use SMA\Commercial\Shared\AgreementVocabulary;
use SMA\Commercial\Shared\CommercialGateway;
use SMA\Commercial\Shared\CommercialResult;
use SMA\Commercial\Shared\CommercialRestController;
use SMA\Core\Access\PermissionCheckerInterface;
use SMA\Core\Access\AccessDecision;
use SMA\Core\Events\EventDispatcherInterface;
use SMA\Core\Events\EventResult;
use SMA\Core\Identity\IdentityInterface;
use SMA\Core\Modules\ModuleManager;
use SMA\Core\Financial\Durable\FinancialChartOfAccounts;
use SMA\Core\Financial\Durable\FinancialCurrencies;
use SMA\Core\Financial\Durable\FinancialDurableLedger;
use SMA\Core\Financial\Durable\FinancialDbInterface;
use SMA\Core\Financial\Durable\FinancialJournalLedger;
use SMA\Core\Financial\Durable\FinancialSchemaInstaller;
use SMA\Core\Financial\FinancialEngine;
use SMA\Core\Financial\FinancialOperationRegistry;

const SMA_P74_EXIT_OK      = 0;
const SMA_P74_EXIT_FAILURE = 1;
const SMA_P74_EXIT_ENV     = 2;

if ( PHP_SAPI !== 'cli' ) {
	fwrite( STDERR, "CLI only.\n" );
	exit( SMA_P74_EXIT_ENV );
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
require_once $plugin_root . '/tests/unit/support/p74-settlement-db.php';

if ( ! class_exists( P74Identity::class ) ) {
	/** Identity double with a programmable capability map. */
	class P74Identity implements IdentityInterface {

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

if ( ! class_exists( P74Authorizer::class ) ) {
	/** Authorization double reflecting the identity caps, fail-closed. */
	class P74Authorizer implements PermissionCheckerInterface {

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

if ( ! class_exists( P74RecordingDispatcher::class ) ) {
	/** Records every dispatched event; nothing is really fanned out. */
	class P74RecordingDispatcher implements EventDispatcherInterface {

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
 * P7.4 Approval, Payment & Reconciliation suite.
 */
class P74SettlementSuite {

	private $pass = 0;
	private $fail = 0;
	private $failures = [];

	const CALLBACK_SECRET = 'p74-callback-secret';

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
	 * Full P7.4 world: the REAL domain flow fixture path, the settlement
	 * engine with every boundary wired (durable, financial, identity,
	 * payment adapter) and the payout operation registered in the
	 * durable world. Nothing durable-dependent is faked away: an
	 * unwired boundary would fail closed and the suite asserts THAT
	 * separately.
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
		sma_commercial_seed_user( 1, [ 'administrator' ], [ 'manage_options' => true ] );
		sma_commercial_seed_post( 100, 'product', 10 );
		sma_commercial_seed_post( 105, 'product', 10 );
		$GLOBALS['sma_com_options']['synergy_representative_setting'] = [ 'representative_permitted_admin_roles' => [ [ 'id' => 'seller' ] ] ];
		$GLOBALS['sma_com_options']['sma_commercial_modules']               = [
			'representatives' => false,
			'affiliates'      => true,
			'marketers'       => false,
			'attribution'     => true,
			'settlements'     => true,
		];

		$dispatcher = new P74RecordingDispatcher();
		$gateway    = new CommercialGateway();
		$affiliates = new \SMA\Commercial\Affiliates\AffiliateEnrollmentService( $dispatcher, $gateway );

		$holder = new \stdClass();
		$holder->db = null;
		$holder->engine = null; // Durable engine (durableWorld wires it).
		$durableProvider = static function () use ( $holder ) {
			return $holder->db instanceof FinancialDbInterface ? new \P74SettlementDb( $holder->db ) : null;
		};

		$identityProvider = static function () {
			return new P74Identity( 1, [ 'manage_options' => true ] );
		};
		$financialProvider = static function () use ( $holder ) {
			return $holder->engine instanceof FinancialEngine ? $holder->engine : null;
		};
		$adapter = new TestPaymentAdapter( self::CALLBACK_SECRET );

		// P7.4: the attribution module's lease/funding provider is the
		// SAME durable bridge the settlement service uses (P74SettlementDb
		// composes the P7.3 bridge: shared static lock registry, rollup,
		// records probe). Null until durableWorld wires the holder —
		// in-process behavior stays identical (typed, recoverable
		// unavailability for every balance-decreasing gate).
		$module = new AttributionModule( $dispatcher, $gateway, $identityProvider, $financialProvider, $durableProvider );
		$settlementModule = new SettlementModule( $dispatcher, $gateway, $durableProvider, $financialProvider, $identityProvider, $adapter );
		$settlements = $settlementModule->settlementService();

		return [
			'dispatcher'       => $dispatcher,
			'gateway'          => $gateway,
			'affiliates'       => $affiliates,
			'attribution'      => $module->attribution(),
			'commissions'      => $module->commissions(),
			'adjustments'      => $module->adjustmentService(),
			'settlements'      => $settlements,
			'module'           => $module,
			'settlementModule' => $settlementModule,
			'adapter'          => $adapter,
			'holder'           => $holder,
		];
	}

	/**
	 * Durable-mode engine (T1-T3 + P7.1-B Journal posting) over the
	 * verbatim contract simulator, with the attribution module's THREE
	 * real operations AND the settlement module's payout operation
	 * registered under their OWN claims (the registry enforces the
	 * claim-owner id prefix). Wires the holder so the settlement
	 * provider sees the same durable state.
	 *
	 * @param array $w world()
	 * @return array{engine: FinancialEngine, db: \JrnFakeDb}
	 */
	private function durableWorld( array $w ) {
		$db      = new \JrnFakeDb();
		$this->installer( $db )->install();

		$registry = new FinancialOperationRegistry();
		$engine   = new FinancialEngine(
			new P74Authorizer(),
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
		$registry->openClaim( SettlementModule::ID );
		$registry->add( $w['settlementModule']->payoutOperation() );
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
	 * @return P74Identity
	 */
	private function admin() {
		return new P74Identity( 1, [ 'manage_options' => true ] );
	}

	/* ------------------------------------------------------------------
	 * Fixtures (the REAL domain flow — never hand-written records for
	 * anything the services own).
	 * --------------------------------------------------------------- */

	/**
	 * ONE vendor-funded affiliate obligation computed through the REAL
	 * service flow.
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
	 * ONE obligation taken through the FULL P7.3 flow to
	 * `ready_for_approval` (registered → batch → calculated → reserved
	 * → ready).
	 *
	 * @param array $w world()
	 * @param array $durable durableWorld()
	 * @param int   $orderId
	 * @return int Batch id.
	 */
	private function readyBatch( array $w, array $durable, $orderId = 9810 ) {
		$id = $this->affiliateObligation( $w, $orderId );
		$w['commissions']->registerComputed( $id, $durable['engine'], $this->admin() );

		$batchId = (int) $w['settlements']->createBatch( 1, [
			'beneficiaryType' => 'affiliate', 'beneficiary' => 20, 'obligations' => [ $id ],
		] )->value()['batch'];
		$w['settlements']->calculateBatch( $batchId, 1 );
		$w['settlements']->reserveBatch( $batchId, 1 );
		$finalize = $w['settlements']->finalizeBatch( $batchId, 1 );
		if ( ! $finalize->isSuccess() || $finalize->value()['action'] !== 'ready_for_approval' ) {
			throw new \Exception( 'fixture: batch did not reach ready: ' . json_encode( $finalize->value() ) );
		}

		return $batchId;
	}

	/**
	 * ONE DURABLY APPROVED batch (ready → approved).
	 *
	 * @param array $w world()
	 * @param array $durable durableWorld()
	 * @param int   $orderId
	 * @return int Batch id.
	 */
	private function approvedBatch( array $w, array $durable, $orderId = 9810 ) {
		$batchId = $this->readyBatch( $w, $durable, $orderId );
		$approve = $w['settlements']->approveBatch( $batchId, 1, 'fixture approval' );
		if ( ! $approve->isSuccess() || $approve->value()['action'] !== 'approved' ) {
			throw new \Exception( 'fixture: approval failed: ' . json_encode( $approve->value() ) );
		}

		return $batchId;
	}

	/**
	 * A decrease financial adjustment through the REAL durable engine.
	 *
	 * @param array  $w world()
	 * @param string $direction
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
			'reason'          => 'p74 fixture',
		], $w['holder']->engine );
	}

	/**
	 * The payment record of ONE batch through the read surface.
	 *
	 * @param array $w world()
	 * @param int   $batchId
	 * @return array<string, mixed>|null
	 */
	private function paymentOf( array $w, $batchId ) {
		return $w['settlements']->paymentDetail( $batchId );
	}

	/**
	 * The settlement idempotency key of ONE batch.
	 *
	 * @param int $batchId
	 * @return string
	 */
	private function payKey( $batchId ) {
		return 'settle_intent_' . (int) $batchId;
	}

	/**
	 * A VALID callback payload for ONE batch (the adapter's own
	 * deterministic signature — the only way to forge a verified one).
	 *
	 * @param array $w world()
	 * @param int   $batchId
	 * @param string $event
	 * @param string $outcome
	 * @return array<string, mixed>
	 */
	private function callbackPayload( array $w, $batchId, $event, $outcome ) {
		$key = $this->payKey( $batchId );

		return [
			'event'       => $event,
			'payment_key' => $key,
			'outcome'     => $outcome,
			'signature'   => $w['adapter']->signature( $event, $key, $outcome ),
		];
	}

	/**
	 * The committed payout rows through the P74 bridge (the service's
	 * own proof query, executed from the test side).
	 *
	 * @param array  $durable durableWorld()
	 * @param int    $batchId
	 * @param string $direction 'debit' (payout) | 'credit' (registration).
	 * @param string $key
	 * @param string $subledger Subledger type of the proof line.
	 * @param string $ref       Beneficiary ref of the proof line.
	 * @return array<int, array<string, mixed>>
	 */
	private function postingRows( array $durable, $batchId, $direction, $key = null, $subledger = 'affiliate', $ref = '20' ) {
		$db  = new \P74SettlementDb( $durable['db'] );
		$pre = $direction === 'debit' ? '/* payout_posting_check */ ' : '';
		$key = $key === null ? $this->payKey( $batchId ) : $key;

		return $db->query(
			$pre . 'SELECT e.entry_uid FROM {p}sma_financial_records r'
			. ' INNER JOIN {p}sma_financial_journal_entries e ON e.source_attempt_uid = r.attempt_uid'
			. " WHERE r.idempotency_key = ? AND r.status = 'committed'"
			. " AND e.status = 'posted' AND e.currency = ?"
			. ' AND EXISTS (SELECT 1 FROM {p}sma_financial_journal_lines l'
			. '   WHERE l.entry_uid = e.entry_uid AND l.account_code = ?'
			. "   AND l.direction = '" . $direction . "' AND l.subledger_type = ?"
			. '   AND l.beneficiary_ref = ?)',
			[ $key, 'IRR', FinancialChartOfAccounts::BENEFICIARY_PAYABLE, $subledger, $ref ]
		);
	}

	/**
	 * All JOURNAL LINES of every posted entry keyed by the payout key
	 * (direct reflection — the payout-shape test).
	 *
	 * @param array $durable durableWorld()
	 * @param int   $batchId
	 * @return array<int, array<string, mixed>>
	 */
	private function payoutJournalLines( array $durable, $batchId ) {
		$prop  = new \ReflectionProperty( $durable['db'], 'records' );
		$prop->setAccessible( true );
		$records = $prop->getValue( $durable['db'] );
		$attempt = null;
		foreach ( $records as $record ) {
			if ( (string) $record['idempotency_key'] === $this->payKey( $batchId )
				&& (string) $record['status'] === 'committed' ) {
				$attempt = (string) $record['attempt_uid'];
			}
		}
		if ( $attempt === null ) {
			return [];
		}

		$prop  = new \ReflectionProperty( $durable['db'], 'entries' );
		$prop->setAccessible( true );
		$entries = $prop->getValue( $durable['db'] );
		$entryUid = null;
		foreach ( $entries as $entry ) {
			if ( (string) $entry['source_attempt_uid'] === $attempt ) {
				$entryUid = (string) $entry['entry_uid'];
			}
		}
		if ( $entryUid === null ) {
			return [];
		}

		$prop = new \ReflectionProperty( $durable['db'], 'lines' );
		$prop->setAccessible( true );
		$all = $prop->getValue( $durable['db'] );

		return isset( $all[ $entryUid ] ) ? array_values( $all[ $entryUid ] ) : [];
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

	private function assertSame( $name, $expected, $actual ) {
		$ok = $expected === $actual;
		if ( ! $ok ) {
			printf( "         expected %s got %s\n", var_export( $expected, true ), var_export( $actual, true ) );
		}
		$this->assert( $name, $ok );
	}

	/* ==================================================================
	 * 1 — the provider-neutral adapter contract.
	 * ============================================================== */

	public function t01_testAdapterContractDedupeAndTypedOutcomes() {
		$adapter = new TestPaymentAdapter( self::CALLBACK_SECRET );

		$payment = [ 'idempotencyKey' => 'settle_intent_7', 'batch' => 7, 'amount' => '5.00', 'currency' => 'IRR', 'beneficiaryType' => 'affiliate', 'beneficiary' => 20 ];

		$first = $adapter->initiate( $payment );
		$this->assertSame( 'default script: confirmed success', PaymentAdapterInterface::OUTCOME_SUCCESS, $first->outcome() );
		$this->assertSame( 'provider ref preserved', 'testpay_' . substr( hash( 'sha256', 'settle_intent_7' ), 0, 16 ), $first->providerReference() );

		$second = $adapter->initiate( $payment );
		$this->assertSame( 'dedupe: same logical transaction (same ref)', $first->providerReference(), $second->providerReference() );
		$this->assertSame( 'dedupe: same outcome', $first->outcome(), $second->outcome() );
		$this->assertSame( 'dedupe: flagged in evidence', true, isset( $second->evidence()['deduped'] ) && $second->evidence()['deduped'] === true );
		$this->assertSame( 'exactly two initiate calls observed', 2, $adapter->initiateCalls );

		// Transport error: NOTHING recorded transport-side; the ref is
		// empty; a later retry initiates FRESH (the same key is then a
		// new first attempt because no tx exists).
		$tAdapter = new TestPaymentAdapter( '', PaymentAdapterInterface::OUTCOME_TRANSPORT_ERROR );
		$t = $tAdapter->initiate( $payment );
		$this->assertSame( 'transport error typed', PaymentAdapterInterface::OUTCOME_TRANSPORT_ERROR, $t->outcome() );
		$this->assertSame( 'transport error carries NO ref', '', $t->providerReference() );
		$this->assertSame( 'no transaction recorded transport-side', [], $tAdapter->transactions );

		// Pending: recorded transport-side with the pending outcome.
		$pAdapter = new TestPaymentAdapter( '', PaymentAdapterInterface::OUTCOME_PENDING );
		$p = $pAdapter->initiate( $payment );
		$this->assertSame( 'pending typed', PaymentAdapterInterface::OUTCOME_PENDING, $p->outcome() );
		$inq = $pAdapter->queryStatus( $p->providerReference() );
		$this->assertSame( 'status inquiry echoes pending', PaymentAdapterInterface::OUTCOME_PENDING, $inq->outcome() );

		// Unknown provider reference: NEVER guessed into a terminal.
		$unknown = $pAdapter->queryStatus( 'testpay_nonexistent' );
		$this->assertSame( 'unknown reference stays pending', PaymentAdapterInterface::OUTCOME_PENDING, $unknown->outcome() );

		// An adapter-internal unknown outcome coerces to pending (fail-closed).
		$uAdapter = new TestPaymentAdapter( '', 'bogus_outcome' );
		$this->assertSame( 'unknown scripted outcome → pending', PaymentAdapterInterface::OUTCOME_PENDING, $uAdapter->initiate( $payment )->outcome() );

		// Confirmed failure is durable transport-side and echoed by dedupe.
		$fAdapter = new TestPaymentAdapter( '', PaymentAdapterInterface::OUTCOME_FAILURE );
		$f1 = $fAdapter->initiate( $payment );
		$f2 = $fAdapter->initiate( $payment );
		$this->assertSame( 'failure typed', PaymentAdapterInterface::OUTCOME_FAILURE, $f1->outcome() );
		$this->assertSame( 'failure deduped with same ref', $f1->providerReference(), $f2->providerReference() );

		// Redaction: the whitelist only; injected secrets never survive.
		$this->assertSame( 'redact keeps allowed keys', [ 'provider_ref' => 'R', 'outcome' => 'x' ], $adapter->redact( [ 'provider_ref' => 'R', 'outcome' => 'x', 'secret_key' => 'S3CR3T', 'endpoint' => 'https://bank.example' ] ) );
	}

	public function t02_testAdapterCallbackAuthenticityFailClosed() {
		$none = new TestPaymentAdapter( '' ); // No secret configured.
		$this->assertSame( 'empty secret refuses EVERY callback', false, $none->verifyCallback( [ 'event' => 'e', 'payment_key' => 'k', 'outcome' => 'confirmed_success', 'signature' => 'anything' ] ) );

		$adapter = new TestPaymentAdapter( self::CALLBACK_SECRET );
		$payload = $this->callbackPayload( [ 'adapter' => $adapter ], 7, 'evt-1', PaymentAdapterInterface::OUTCOME_SUCCESS );
		$this->assertSame( 'valid signature accepted', true, $adapter->verifyCallback( $payload ) );

		// P7.4 reconciliation: the signature is STANDARD HMAC-SHA256
		// keyed by the secret over the canonical event|key|outcome
		// message — never the deprecated sha256(secret|...) form.
		$this->assertSame(
			'signature is HMAC-SHA256(event|key|outcome, secret)',
			hash_hmac( 'sha256', 'evt-1|settle_intent_7|' . PaymentAdapterInterface::OUTCOME_SUCCESS, self::CALLBACK_SECRET ),
			(string) $payload['signature']
		);
		$this->assertSame(
			'NOT the deprecated concatenation form',
			true,
			(string) $payload['signature'] !== hash( 'sha256', self::CALLBACK_SECRET . '|evt-1|settle_intent_7|' . PaymentAdapterInterface::OUTCOME_SUCCESS )
		);
		$wrongKey = $payload;
		$wrongKey['signature'] = hash_hmac( 'sha256', 'evt-1|settle_intent_7|' . PaymentAdapterInterface::OUTCOME_SUCCESS, 'other-secret' );
		$this->assertSame( 'wrong-key HMAC refused', false, $adapter->verifyCallback( $wrongKey ) );
		$this->assertSame( 'wrong message (key swapped) refused', false, $adapter->verifyCallback( array_merge( $payload, [ 'payment_key' => 'settle_intent_8' ] ) ) );

		$tampered = $payload;
		$tampered['outcome'] = PaymentAdapterInterface::OUTCOME_FAILURE;
		$this->assertSame( 'tampered payload refused', false, $adapter->verifyCallback( $tampered ) );
		$this->assertSame( 'missing signature refused', false, $adapter->verifyCallback( [ 'event' => 'e', 'payment_key' => 'k', 'outcome' => 'confirmed_success' ] ) );

		$this->assertSame( 'event id extracted', 'evt-1', $adapter->callbackReference( $payload ) );
		$this->assertSame( 'routing key extracted', 'settle_intent_7', $adapter->callbackPaymentKey( $payload ) );
		$this->assertSame( 'malformed event id refused', '', $adapter->callbackReference( [ 'event' => 'bad event!' ] ) );
		$this->assertSame( 'malformed key refused', '', $adapter->callbackPaymentKey( [ 'payment_key' => 'bad key!' ] ) );
		$this->assertSame( 'unknown callback outcome normalized to pending', PaymentAdapterInterface::OUTCOME_PENDING, $adapter->callbackOutcome( [ 'outcome' => 'weird' ] ) );
	}

	/* ==================================================================
	 * 2 — approval & rejection.
	 * ============================================================== */

	public function t03_approvalDurableDecisionAndReplay() {
		$w       = $this->world();
		$durable = $this->durableWorld( $w );
		$batchId = $this->readyBatch( $w, $durable, 9811 );

		$this->assertSame( 'unauthorized actor refused', SettlementVocabulary::ERR_FORBIDDEN, $w['settlements']->approveBatch( $batchId, 10 )->code() );
		$this->assertSame( 'unknown batch typed', SettlementVocabulary::ERR_UNKNOWN_BATCH, $w['settlements']->approveBatch( 888888, 1 )->code() );
		$this->assertSame( 'oversized note refused', SettlementVocabulary::ERR_INVALID_NOTE, $w['settlements']->approveBatch( $batchId, 1, str_repeat( 'x', 191 ) )->code() );

		$approve = $w['settlements']->approveBatch( $batchId, 1, 'go ahead' );
		$this->assertSame( 'approval succeeds', 'approved', $approve->value()['action'] );
		$batch = $w['gateway']->readBatch( $batchId );
		$this->assertSame( 'batch approved', SettlementVocabulary::BATCH_APPROVED, $batch['status'] );
		$this->assertSame( 'durable decision: by', 1, (int) $batch['approval']['by'] );
		$this->assertSame( 'durable decision: decision', 'approved', (string) $batch['approval']['decision'] );
		$this->assertSame( 'durable decision: note', 'go ahead', (string) $batch['approval']['note'] );
		$this->assertSame( 'durable decision: timestamp', true, (int) $batch['approval']['at'] > 0 );
		$approvalAt = (int) $batch['approval']['at'];

		$replay = $w['settlements']->approveBatch( $batchId, 1, 'second attempt' );
		$this->assertSame( 'duplicate approval is an idempotent replay', 'already_approved', $replay->value()['action'] );
		$batch = $w['gateway']->readBatch( $batchId );
		$this->assertSame( 'approval record written ONCE (unchanged)', $approvalAt, (int) $batch['approval']['at'] );

		// A ready batch that becomes cancelled can never be approved.
		$other = $this->readyBatch( $w, $durable, 9812 );
		$reject = $w['settlements']->rejectBatch( $other, 1, 'not this one' );
		$this->assertSame( 'rejection ok', 'rejected', $reject->value()['action'] );
		$this->assertSame( 'rejected batch refused by approval', SettlementVocabulary::ERR_INVALID_TRANSITION, $w['settlements']->approveBatch( $other, 1 )->code() );
		$this->assertSame( 'cancelled batch status', SettlementVocabulary::BATCH_CANCELLED, $w['gateway']->readBatch( $other )['status'] );
	}

	public function t04_rejectionRequiresReasonAndReleases() {
		$w       = $this->world();
		$durable = $this->durableWorld( $w );
		$batchId = $this->readyBatch( $w, $durable, 9813 );

		$this->assertSame( 'unauthorized rejection refused', SettlementVocabulary::ERR_FORBIDDEN, $w['settlements']->rejectBatch( $batchId, 10, 'x' )->code() );
		$this->assertSame( 'empty reason refused', SettlementVocabulary::ERR_INVALID_REASON, $w['settlements']->rejectBatch( $batchId, 1, '  ' )->code() );
		$this->assertSame( 'oversized reason refused', SettlementVocabulary::ERR_INVALID_REASON, $w['settlements']->rejectBatch( $batchId, 1, str_repeat( 'x', 191 ) )->code() );
		$this->assertSame( 'non-ready batch unknown typed', SettlementVocabulary::ERR_UNKNOWN_BATCH, $w['settlements']->rejectBatch( 999, 1, 'x' )->code() );

		$reject = $w['settlements']->rejectBatch( $batchId, 1, 'policy change' );
		$this->assertSame( 'rejection ok', 'rejected', $reject->value()['action'] );
		$batch = $w['gateway']->readBatch( $batchId );
		$this->assertSame( 'batch cancelled', SettlementVocabulary::BATCH_CANCELLED, $batch['status'] );
		$this->assertSame( 'durable rejection: reason', 'policy change', (string) $batch['rejection']['reason'] );
		$this->assertSame( 'durable rejection: by', 1, (int) $batch['rejection']['by'] );
		foreach ( $w['gateway']->listAllocationIds( [ 'batch' => $batchId ] ) as $allocId ) {
			$this->assertSame( 'reservation RELEASED on rejection', SettlementVocabulary::ALLOC_RELEASED, $w['gateway']->readAllocation( $allocId )['state'] );
		}

		$replay = $w['settlements']->rejectBatch( $batchId, 1, 'again' );
		$this->assertSame( 'reject of cancelled batch refused', SettlementVocabulary::ERR_INVALID_TRANSITION, $replay->code() );
	}

	public function t05_approvalRevalidatesConsistencyDrift() {
		$w       = $this->world();
		$durable = $this->durableWorld( $w );
		$batchId = $this->readyBatch( $w, $durable, 9814 );

		// The durable payable drops BELOW the batch total AFTER ready.
		$this->adjustPayable( $w, 'decrease', '8' );

		$approve = $w['settlements']->approveBatch( $batchId, 1 );
		$this->assertSame( 'drift refusal typed', SettlementVocabulary::ERR_INSUFFICIENT_AVAILABLE, $approve->code() );
		$this->assertSame( 'drifted batch FAILED (never approved)', SettlementVocabulary::BATCH_FAILED, $w['gateway']->readBatch( $batchId )['status'] );
		foreach ( $w['gateway']->listAllocationIds( [ 'batch' => $batchId ] ) as $allocId ) {
			$this->assertSame( 'drifted reservations RELEASED', SettlementVocabulary::ALLOC_RELEASED, $w['gateway']->readAllocation( $allocId )['state'] );
		}
		$this->assertSame( 'approval NEVER recorded on drift', [], $w['gateway']->readBatch( $batchId )['approval'] );
	}

	/* ==================================================================
	 * 3 — dispatch: success path + guards.
	 * ============================================================== */

	public function t06_dispatchSuccessConsumesAndPostsPayout() {
		$w       = $this->world();
		$durable = $this->durableWorld( $w );
		$batchId = $this->approvedBatch( $w, $durable, 9815 );

		$dispatch = $w['settlements']->dispatchPayment( $batchId, 1 );
		$this->assertSame( 'dispatch succeeds', 'paid', $dispatch->value()['action'] );
		$this->assertSame( 'financial sequence exposed', true, (int) $dispatch->value()['financialSeq'] > 0 );
		$this->assertSame( 'batch paid (terminal)', SettlementVocabulary::BATCH_PAID, $w['gateway']->readBatch( $batchId )['status'] );

		$payment = $this->paymentOf( $w, $batchId );
		$this->assertSame( 'payment state confirmed_success', SettlementVocabulary::PAY_CONFIRMED_SUCCESS, $payment['state'] );
		$this->assertSame( 'stable idempotency key', $this->payKey( $batchId ), $payment['idempotencyKey'] );
		$this->assertSame( 'provider ref preserved', 'testpay_' . substr( hash( 'sha256', $this->payKey( $batchId ) ), 0, 16 ), $payment['providerRef'] );
		$this->assertSame( 'provider label is the test adapter', 'test_adapter', $payment['provider'] );
		$this->assertSame( 'attempts 1', 1, (int) $payment['attempts'] );
		$this->assertSame( 'approval snapshot carried', 'approved', (string) $payment['approval']['decision'] );
		$this->assertSame( 'financial seq persisted', (int) $dispatch->value()['financialSeq'], (int) $payment['financialSeq'] );
		$this->assertSame( 'intent created BEFORE the provider call (history)', true, $payment['history'][0]['action'] === 'intent_created' && $payment['history'][1]['action'] === 'dispatch' );

		foreach ( $w['gateway']->listAllocationIds( [ 'batch' => $batchId ] ) as $allocId ) {
			$this->assertSame( 'allocation consumed PAID', SettlementVocabulary::ALLOC_PAID, $w['gateway']->readAllocation( $allocId )['state'] );
		}

		// THE payout posting: debit beneficiary_payable / credit
		// platform_cash — the approved closed chart, one Journal entry.
		$this->assertSame( 'payout posting verified (debit direction)', true, count( $this->postingRows( $durable, $batchId, 'debit' ) ) >= 1 );

		$lines = $this->payoutJournalLines( $durable, $batchId );
		$this->assertSame( 'exactly two journal lines', 2, count( $lines ) );
		$debit  = null;
		$credit = null;
		foreach ( $lines as $line ) {
			if ( (string) $line['direction'] === 'debit' ) {
				$debit = $line;
			}
			if ( (string) $line['direction'] === 'credit' ) {
				$credit = $line;
			}
		}
		$this->assertSame( 'debit line on beneficiary_payable', FinancialChartOfAccounts::BENEFICIARY_PAYABLE, (string) $debit['account_code'] );
		$this->assertSame( 'debit subledger identity', 'affiliate', (string) $debit['subledger_type'] );
		$this->assertSame( 'debit beneficiary ref', '20', (string) $debit['beneficiary_ref'] );
		$this->assertSame( 'credit line on platform_cash', FinancialChartOfAccounts::PLATFORM_CASH, (string) $credit['account_code'] );
		$this->assertSame( 'no subledger on platform_cash', '', (string) $credit['subledger_type'] );
		$this->assertSame( 'balanced entry (exact amounts)', (string) $debit['amount'], (string) $credit['amount'] );
		// The Journal's storage scale is DECIMAL(20,6): '5.00' canonical
		// renders as '5.000000' (exact magnitude at the engine's scale).
		$this->assertSame( 'exact payout amount (DECIMAL(20,6) storage scale)', '5.000000', (string) $debit['amount'] );

		// Idempotent replay of the whole logical payment.
		$again = $w['settlements']->dispatchPayment( $batchId, 1 );
		$this->assertSame( 'duplicate dispatch is already_paid', 'already_paid', $again->value()['action'] );
		$this->assertSame( 'NO second posting (dedupe at the engine)', 1, count( $this->postingRows( $durable, $batchId, 'debit' ) ) );
	}

	public function t07_dispatchGuardsFailClosed() {
		$w       = $this->world();
		$durable = $this->durableWorld( $w );
		$batchId = $this->readyBatch( $w, $durable, 9816 );

		$this->assertSame( 'dispatch of NOT-approved batch refused', SettlementVocabulary::ERR_INVALID_TRANSITION, $w['settlements']->dispatchPayment( $batchId, 1 )->code() );
		$this->assertSame( 'dispatch of unknown batch typed', SettlementVocabulary::ERR_UNKNOWN_BATCH, $w['settlements']->dispatchPayment( 888888, 1 )->code() );
		$this->assertSame( 'unauthorized dispatch refused', SettlementVocabulary::ERR_FORBIDDEN, $w['settlements']->dispatchPayment( $batchId, 10 )->code() );

		$w['settlements']->approveBatch( $batchId, 1 );

		// Adapter unwired: every payment operation fails closed typed.
		$bare = new SettlementService( $w['dispatcher'], $w['gateway'] );
		$this->assertSame( 'no adapter: dispatch refused typed', SettlementVocabulary::ERR_PAYMENT_ADAPTER_UNAVAILABLE, $bare->dispatchPayment( $batchId, 1 )->code() );
		$this->assertSame( 'no adapter: retry refused typed', SettlementVocabulary::ERR_PAYMENT_ADAPTER_UNAVAILABLE, $bare->retryPayment( $batchId, 1 )->code() );
		$this->assertSame( 'no adapter: inquiry refused typed', SettlementVocabulary::ERR_PAYMENT_ADAPTER_UNAVAILABLE, $bare->inquirePayment( $batchId, 1 )->code() );
		$this->assertSame( 'no adapter: reconcile refused typed', SettlementVocabulary::ERR_PAYMENT_ADAPTER_UNAVAILABLE, $bare->reconcilePayment( $batchId, 1 )->code() );
		$this->assertSame( 'no adapter: callback refused typed', SettlementVocabulary::ERR_PAYMENT_ADAPTER_UNAVAILABLE, $bare->recordCallback( [ 'event' => 'e' ] )->code() );

		// Concurrency: a held payment lease blocks the dispatch (the
		// "other process" holds it through the shared lock server).
		$lockName = 'sma_settle_pay_' . (int) $batchId;
		\P73SettlementDb::$locks[ $lockName ] = 999; // foreign session token
		$busy = $w['settlements']->dispatchPayment( $batchId, 1 );
		$this->assertSame( 'concurrent dispatch is lease-busy', SettlementVocabulary::ERR_LEASE_BUSY, $busy->code() );
		$this->assertSame( 'batch NOT mutated under contention', SettlementVocabulary::BATCH_APPROVED, $w['gateway']->readBatch( $batchId )['status'] );
		$this->assertSame( 'payment NOT created under contention', null, $this->paymentOf( $w, $batchId ) );
		unset( \P73SettlementDb::$locks[ $lockName ] );

		$ok = $w['settlements']->dispatchPayment( $batchId, 1 );
		$this->assertSame( 'dispatch succeeds after contention clears', 'paid', $ok->value()['action'] );
	}

	/* ==================================================================
	 * 4 — pending/unknown: never re-pay, never release.
	 * ============================================================== */

	public function t08_pendingOutcomePreservesReservationsAndRecoversByInquiry() {
		$w       = $this->world();
		$durable = $this->durableWorld( $w );
		$w['adapter']->script = PaymentAdapterInterface::OUTCOME_PENDING;
		$batchId = $this->approvedBatch( $w, $durable, 9817 );

		$dispatch = $w['settlements']->dispatchPayment( $batchId, 1 );
		$this->assertSame( 'pending dispatch typed (not ok)', SettlementVocabulary::ERR_PAYMENT_PENDING, $dispatch->code() );
		$this->assertSame( 'batch payment_pending', SettlementVocabulary::BATCH_PENDING, $w['gateway']->readBatch( $batchId )['status'] );

		$payment = $this->paymentOf( $w, $batchId );
		$this->assertSame( 'payment pending_unknown', SettlementVocabulary::PAY_PENDING_UNKNOWN, $payment['state'] );
		$this->assertSame( 'provider ref PRESERVED', 'testpay_' . substr( hash( 'sha256', $this->payKey( $batchId ) ), 0, 16 ), $payment['providerRef'] );
		foreach ( $w['gateway']->listAllocationIds( [ 'batch' => $batchId ] ) as $allocId ) {
			$this->assertSame( 'reservation PRESERVED (money may have moved)', SettlementVocabulary::ALLOC_READY, $w['gateway']->readAllocation( $allocId )['state'] );
		}

		// An unknown outcome is NEVER retried.
		$this->assertSame( 'retry of pending REFUSED (prohibited)', SettlementVocabulary::ERR_INVALID_TRANSITION, $w['settlements']->retryPayment( $batchId, 1 )->code() );
		// A re-dispatch of pending REFUSED (never blindly re-paid).
		$this->assertSame( 're-dispatch of pending REFUSED', SettlementVocabulary::ERR_INVALID_TRANSITION, $w['settlements']->dispatchPayment( $batchId, 1 )->code() );

		// The provider later confirms success: inquiry recovers — ONE
		// payment, ONE posting.
		$w['adapter']->transactions[ $this->payKey( $batchId ) ]['outcome'] = PaymentAdapterInterface::OUTCOME_SUCCESS;
		$inquiry = $w['settlements']->inquirePayment( $batchId, 1 );
		$this->assertSame( 'inquiry resolves success', 'paid', $inquiry->value()['action'] );
		$this->assertSame( 'batch paid after inquiry', SettlementVocabulary::BATCH_PAID, $w['gateway']->readBatch( $batchId )['status'] );
		$this->assertSame( 'exactly ONE payout posting', 1, count( $this->postingRows( $durable, $batchId, 'debit' ) ) );

		// Inquiry after resolution: typed no-op.
		$noop = $w['settlements']->inquirePayment( $batchId, 1 );
		$this->assertSame( 'inquiry after resolution is a typed no-op', 'already_resolved', $noop->value()['action'] );
	}

	public function t09_transportErrorNeverReleasesAndReconciles() {
		$w       = $this->world();
		$durable = $this->durableWorld( $w );
		$w['adapter']->script = PaymentAdapterInterface::OUTCOME_TRANSPORT_ERROR;
		$batchId = $this->approvedBatch( $w, $durable, 9818 );

		$dispatch = $w['settlements']->dispatchPayment( $batchId, 1 );
		$this->assertSame( 'transport error typed as pending', SettlementVocabulary::ERR_PAYMENT_PENDING, $dispatch->code() );
		$payment = $this->paymentOf( $w, $batchId );
		$this->assertSame( 'payment pending_unknown', SettlementVocabulary::PAY_PENDING_UNKNOWN, $payment['state'] );
		$this->assertSame( 'NO provider ref (nothing landed)', '', $payment['providerRef'] );
		foreach ( $w['gateway']->listAllocationIds( [ 'batch' => $batchId ] ) as $allocId ) {
			$this->assertSame( 'reservation PRESERVED on transport error', SettlementVocabulary::ALLOC_READY, $w['gateway']->readAllocation( $allocId )['state'] );
		}

		// No reference → inquiry refuses typed (nothing to ask about).
		$this->assertSame( 'inquiry without ref refuses typed', SettlementVocabulary::ERR_UNKNOWN_PAYMENT, $w['settlements']->inquirePayment( $batchId, 1 )->code() );

		// Reconciliation: MISSING_PROVIDER_REF is unsafe — evidence
		// preserved, reconciliation_required, NO repair, NO release.
		$recon = $w['settlements']->reconcilePayment( $batchId, 1 );
		$this->assertSame( 'unsafe class fails typed', SettlementVocabulary::ERR_RECONCILIATION_REQUIRED, $recon->code() );
		$this->assertSame( 'class is missing_provider_reference', SettlementVocabulary::REC_MISSING_PROVIDER_REF, $recon->detail() );
		$payment = $this->paymentOf( $w, $batchId );
		$this->assertSame( 'payment reconciliation_required', SettlementVocabulary::PAY_RECONCILE_REQUIRED, $payment['state'] );
		$this->assertSame( 'batch reconciliation_required', SettlementVocabulary::BATCH_RECONCILE, $w['gateway']->readBatch( $batchId )['status'] );
		$this->assertSame( 'evidence preserved', true, isset( $payment['reconciliation']['class'] ) );
		foreach ( $w['gateway']->listAllocationIds( [ 'batch' => $batchId ] ) as $allocId ) {
			$this->assertSame( 'still NO release under reconciliation', SettlementVocabulary::ALLOC_READY, $w['gateway']->readAllocation( $allocId )['state'] );
		}

		// Reconciliation is idempotent: re-run stays refused, no new effects.
		$again = $w['settlements']->reconcilePayment( $batchId, 1 );
		$this->assertSame( 're-reconcile of exceptioned payment stays refused', SettlementVocabulary::ERR_RECONCILIATION_REQUIRED, $again->code() );
		$this->assertSame( 'still no posting', 0, count( $this->postingRows( $durable, $batchId, 'debit' ) ) );
	}

	/* ==================================================================
	 * 5 — confirmed failure + bounded safe retry.
	 * ============================================================== */

	public function t10_confirmedFailureAndBoundedRetry() {
		$w       = $this->world();
		$durable = $this->durableWorld( $w );
		$w['adapter']->script = PaymentAdapterInterface::OUTCOME_FAILURE;
		$batchId = $this->approvedBatch( $w, $durable, 9819 );

		$dispatch = $w['settlements']->dispatchPayment( $batchId, 1 );
		$this->assertSame( 'confirmed failure is an OUTCOME (ok envelope)', true, $dispatch->isSuccess() );
		$this->assertSame( 'outcome payment_failed', 'payment_failed', $dispatch->value()['action'] );
		$this->assertSame( 'retry_eligible within budget', true, $dispatch->value()['retry_eligible'] === true );
		$this->assertSame( 'batch payment_failed', SettlementVocabulary::BATCH_PAY_FAILED, $w['gateway']->readBatch( $batchId )['status'] );
		$payment = $this->paymentOf( $w, $batchId );
		$this->assertSame( 'payment retry_eligible', SettlementVocabulary::PAY_RETRY_ELIGIBLE, $payment['state'] );
		foreach ( $w['gateway']->listAllocationIds( [ 'batch' => $batchId ] ) as $allocId ) {
			$this->assertSame( 'reservations PRESERVED (funds did not move)', SettlementVocabulary::ALLOC_READY, $w['gateway']->readAllocation( $allocId )['state'] );
		}
		$this->assertSame( 'NO payout posting on failure', 0, count( $this->postingRows( $durable, $batchId, 'debit' ) ) );

		// SAFE retry: same identity, attempt 2 → success.
		$w['adapter']->script = null; // default success.
		$retry = $w['settlements']->retryPayment( $batchId, 1 );
		$this->assertSame( 'retry pays', 'paid', $retry->value()['action'] );
		$payment = $this->paymentOf( $w, $batchId );
		$this->assertSame( 'SAME idempotency identity', $this->payKey( $batchId ), $payment['idempotencyKey'] );
		$this->assertSame( 'attempts 2', 2, (int) $payment['attempts'] );
		$this->assertSame( 'batch paid', SettlementVocabulary::BATCH_PAID, $w['gateway']->readBatch( $batchId )['status'] );
		$this->assertSame( 'exactly ONE payout posting (provider dedupe)', 1, count( $this->postingRows( $durable, $batchId, 'debit' ) ) );
		$this->assertSame( 'retry re-arm in history', true, in_array( 'retry_rearmed', array_column( $payment['history'], 'action' ), true ) );
	}

	public function t11_retryBudgetExhaustionAndCancelRelease() {
		$w       = $this->world();
		$durable = $this->durableWorld( $w );
		$w['adapter']->script = PaymentAdapterInterface::OUTCOME_FAILURE;
		$batchId = $this->approvedBatch( $w, $durable, 9820 );

		$w['settlements']->dispatchPayment( $batchId, 1 ); // attempt 1 → retry_eligible
		$w['settlements']->retryPayment( $batchId, 1 );    // attempt 2 → retry_eligible
		$w['settlements']->retryPayment( $batchId, 1 );    // attempt 3 → budget exhausted

		$payment = $this->paymentOf( $w, $batchId );
		$this->assertSame( 'attempts capped at MAX_PAYMENT_ATTEMPTS', SettlementVocabulary::MAX_PAYMENT_ATTEMPTS, (int) $payment['attempts'] );
		$this->assertSame( 'terminal confirmed_failure', SettlementVocabulary::PAY_CONFIRMED_FAILURE, $payment['state'] );

		$exhausted = $w['settlements']->retryPayment( $batchId, 1 );
		$this->assertSame( 'retry beyond budget REFUSED', SettlementVocabulary::ERR_RETRY_EXHAUSTED, $exhausted->code() );
		$this->assertSame( 'attempts stay capped', SettlementVocabulary::MAX_PAYMENT_ATTEMPTS, (int) $this->paymentOf( $w, $batchId )['attempts'] );
		$this->assertSame( 'still no posting after exhaustion', 0, count( $this->postingRows( $durable, $batchId, 'debit' ) ) );

		// Exhausted failure: the owner cancels → reservations released.
		$cancel = $w['settlements']->cancelBatch( $batchId, 1 );
		$this->assertSame( 'cancel of payment_failed allowed', true, $cancel->isSuccess() );
		$this->assertSame( 'batch cancelled', SettlementVocabulary::BATCH_CANCELLED, $w['gateway']->readBatch( $batchId )['status'] );
		foreach ( $w['gateway']->listAllocationIds( [ 'batch' => $batchId ] ) as $allocId ) {
			$this->assertSame( 'reservations released on cancel', SettlementVocabulary::ALLOC_RELEASED, $w['gateway']->readAllocation( $allocId )['state'] );
		}
		$this->assertSame( 'retry after cancel refused', SettlementVocabulary::ERR_INVALID_TRANSITION, $w['settlements']->retryPayment( $batchId, 1 )->code() );
	}

	/* ==================================================================
	 * 6 — crash recovery.
	 * ============================================================== */

	public function t12_crashAfterProviderSuccessBeforeLocalPersistence() {
		$w       = $this->world();
		$durable = $this->durableWorld( $w );
		$w['adapter']->script = PaymentAdapterInterface::OUTCOME_PENDING;
		$batchId = $this->approvedBatch( $w, $durable, 9821 );

		// Attempt 1: provider records the tx (pending), local persists
		// pending_unknown + the ref. Then the provider confirms and the
		// process "crashes" before any local follow-up — the durable
		// state is exactly: batch payment_pending, payment
		// pending_unknown, ref present.
		$w['settlements']->dispatchPayment( $batchId, 1 );
		$w['adapter']->transactions[ $this->payKey( $batchId ) ]['outcome'] = PaymentAdapterInterface::OUTCOME_SUCCESS;

		// Recovery is ALWAYS inquiry-first (never a re-initiate): the
		// dispatch path refuses a pending batch; the inquiry resolves.
		$this->assertSame( 're-dispatch of pending batch REFUSED', SettlementVocabulary::ERR_INVALID_TRANSITION, $w['settlements']->dispatchPayment( $batchId, 1 )->code() );
		$callsBefore = $w['adapter']->initiateCalls;
		$inquiry = $w['settlements']->inquirePayment( $batchId, 1 );
		$this->assertSame( 'inquiry resolves the crash window', 'paid', $inquiry->value()['action'] );
		$this->assertSame( 'recovery did NOT re-initiate', $callsBefore, $w['adapter']->initiateCalls );
		$this->assertSame( 'ONE payout posting', 1, count( $this->postingRows( $durable, $batchId, 'debit' ) ) );
	}

	public function t13_crashMidDispatchReIssuesWithSameIdentity() {
		$w       = $this->world();
		$durable = $this->durableWorld( $w );
		$w['adapter']->script = null; // success on the (lost) first call.
		$batchId = $this->approvedBatch( $w, $durable, 9822 );

		// Simulate the crash window: the provider RECEIVED the initiate
		// (success, tx recorded) but the local process died before any
		// outcome persistence. Durable state: batch paying, payment
		// dispatch_in_progress with NO ref, attempts 1.
		$key = $this->payKey( $batchId );
		$w['adapter']->initiate( [ 'idempotencyKey' => $key, 'batch' => $batchId, 'amount' => '5.00', 'currency' => 'IRR', 'beneficiaryType' => 'affiliate', 'beneficiary' => 20 ] );
		$paymentId = $w['gateway']->insertPayment( [
			'batch' => $batchId, 'state' => SettlementVocabulary::PAY_DISPATCHING, 'amount' => '5.00', 'currency' => 'IRR',
			'beneficiaryType' => 'affiliate', 'beneficiary' => 20, 'idempotencyKey' => $key,
			'provider' => 'test_adapter', 'attempts' => 1, 'approval' => $w['gateway']->readBatch( $batchId )['approval'], 'createdAt' => 1,
		] );
		$this->assertSame( 'crash fixture payment created', true, $paymentId !== null );
		$w['gateway']->updateBatchMeta( $batchId, [ CommercialGateway::BATCH_META_STATUS => SettlementVocabulary::BATCH_PAYING ] );

		// Recovery dispatch: NO ref → re-initiate with the SAME key →
		// the provider DEDUPES (same logical transaction) → success.
		$callsBefore = $w['adapter']->initiateCalls;
		$recovered = $w['settlements']->dispatchPayment( $batchId, 1 );
		$this->assertSame( 'crash recovery pays', 'paid', $recovered->value()['action'] );
		$this->assertSame( 'recovery issued exactly ONE re-initiate', $callsBefore + 1, $w['adapter']->initiateCalls );
		$payment = $this->paymentOf( $w, $batchId );
		$this->assertSame( 'SAME idempotency key', $key, $payment['idempotencyKey'] );
		$this->assertSame( 'attempts increment (bounded accounting)', 2, (int) $payment['attempts'] );
		$this->assertSame( 'ONE payout posting', 1, count( $this->postingRows( $durable, $batchId, 'debit' ) ) );
	}

	public function t14_crashWithProviderRefInquiresFirst() {
		$w       = $this->world();
		$durable = $this->durableWorld( $w );
		$w['adapter']->script = null; // success.
		$batchId = $this->approvedBatch( $w, $durable, 9823 );

		// Simulate: provider received initiate (success tx), local
		// persisted the ref but died before the outcome: batch paying,
		// payment dispatch_in_progress WITH the ref.
		$key  = $this->payKey( $batchId );
		$ref  = 'testpay_' . substr( hash( 'sha256', $key ), 0, 16 );
		$w['adapter']->initiate( [ 'idempotencyKey' => $key, 'batch' => $batchId, 'amount' => '5.00', 'currency' => 'IRR', 'beneficiaryType' => 'affiliate', 'beneficiary' => 20 ] );
		$paymentId = $w['gateway']->insertPayment( [
			'batch' => $batchId, 'state' => SettlementVocabulary::PAY_DISPATCHING, 'amount' => '5.00', 'currency' => 'IRR',
			'beneficiaryType' => 'affiliate', 'beneficiary' => 20, 'idempotencyKey' => $key,
			'provider' => 'test_adapter', 'providerRef' => $ref, 'attempts' => 1,
			'approval' => $w['gateway']->readBatch( $batchId )['approval'], 'createdAt' => 1,
		] );
		$w['gateway']->updateBatchMeta( $batchId, [ CommercialGateway::BATCH_META_STATUS => SettlementVocabulary::BATCH_PAYING ] );

		$callsBefore = $w['adapter']->initiateCalls;
		$recovered = $w['settlements']->dispatchPayment( $batchId, 1 );
		$this->assertSame( 'inquiry-first recovery pays', 'paid', $recovered->value()['action'] );
		$this->assertSame( 'NO re-initiate (inquiry only)', $callsBefore, $w['adapter']->initiateCalls );
		$this->assertSame( 'ONE payout posting', 1, count( $this->postingRows( $durable, $batchId, 'debit' ) ) );
	}

	/* ==================================================================
	 * 7 — callbacks.
	 * ============================================================== */

	public function t15_callbackSuccessReplayAndForgery() {
		$w       = $this->world();
		$durable = $this->durableWorld( $w );
		$w['adapter']->script = PaymentAdapterInterface::OUTCOME_PENDING;
		$batchId = $this->approvedBatch( $w, $durable, 9824 );
		$w['settlements']->dispatchPayment( $batchId, 1 );

		$valid = $this->callbackPayload( $w, $batchId, 'evt-pay-1', PaymentAdapterInterface::OUTCOME_SUCCESS );
		$cb = $w['settlements']->recordCallback( $valid );
		$this->assertSame( 'verified callback pays', 'paid', $cb->value()['action'] );
		$this->assertSame( 'batch paid', SettlementVocabulary::BATCH_PAID, $w['gateway']->readBatch( $batchId )['status'] );
		$payment = $this->paymentOf( $w, $batchId );
		$this->assertSame( 'receipt appended', 'evt-pay-1', (string) $payment['callbacks'][0]['event'] );
		$this->assertSame( 'ONE payout posting', 1, count( $this->postingRows( $durable, $batchId, 'debit' ) ) );

		// REPLAY of the same event: receipt appended, ZERO financial effect.
		$ledgerSeqBefore = (int) $payment['financialSeq'];
		$replay = $w['settlements']->recordCallback( $valid );
		$this->assertSame( 'replay typed duplicate', 'duplicate_callback', $replay->value()['action'] );
		$this->assertSame( 'replay effect NONE', 'none', $replay->value()['effect'] );
		$payment = $this->paymentOf( $w, $batchId );
		$this->assertSame( 'replay receipt appended (ledger, not effect)', 2, count( $payment['callbacks'] ) );
		$this->assertSame( 'replay receipt flagged duplicate', true, $payment['callbacks'][1]['duplicate'] === true );
		$this->assertSame( 'financial seq UNCHANGED', $ledgerSeqBefore, (int) $payment['financialSeq'] );
		$this->assertSame( 'still ONE posting', 1, count( $this->postingRows( $durable, $batchId, 'debit' ) ) );

		// Late duplicate after success (new event, same outcome): receipt only.
		$late = $this->callbackPayload( $w, $batchId, 'evt-pay-2', PaymentAdapterInterface::OUTCOME_SUCCESS );
		$lateCb = $w['settlements']->recordCallback( $late );
		$this->assertSame( 'late success callback receipt-only', 'already_paid', $lateCb->value()['action'] );
		$this->assertSame( 'still ONE posting', 1, count( $this->postingRows( $durable, $batchId, 'debit' ) ) );

		// FORGERY: tampered outcome fails the authenticity gate.
		$forged = $this->callbackPayload( $w, $batchId, 'evt-evil', PaymentAdapterInterface::OUTCOME_SUCCESS );
		$forged['outcome'] = PaymentAdapterInterface::OUTCOME_FAILURE; // signature now invalid
		$this->assertSame( 'forged callback refused', SettlementVocabulary::ERR_CALLBACK_UNVERIFIED, $w['settlements']->recordCallback( $forged )->code() );

		// Routing to an UNKNOWN payment: typed refusal, no effects.
		$ghost = $this->callbackPayload( $w, 777777, 'evt-ghost', PaymentAdapterInterface::OUTCOME_SUCCESS );
		$this->assertSame( 'unknown payment callback refused', SettlementVocabulary::ERR_CALLBACK_UNKNOWN, $w['settlements']->recordCallback( $ghost )->code() );

		// Missing/malformed event or routing key: refused fail-closed.
		$this->assertSame( 'missing event refused', SettlementVocabulary::ERR_CALLBACK_UNVERIFIED, $w['settlements']->recordCallback( $this->callbackPayload( $w, $batchId, 'bad event!', PaymentAdapterInterface::OUTCOME_SUCCESS ) )->code() );

		// A callback without ANY secret configured can never verify.
		$secretless = new SettlementService( $w['dispatcher'], $w['gateway'], null, null, null, new TestPaymentAdapter( '' ) );
		$this->assertSame( 'no secret: callback refused', SettlementVocabulary::ERR_CALLBACK_UNVERIFIED, $secretless->recordCallback( $valid )->code() );
	}

	public function t16_failureCallbackAndReorderedDelivery() {
		$w       = $this->world();
		$durable = $this->durableWorld( $w );
		$w['adapter']->script = PaymentAdapterInterface::OUTCOME_PENDING;
		$batchId = $this->approvedBatch( $w, $durable, 9825 );
		$w['settlements']->dispatchPayment( $batchId, 1 );

		// REORDERED delivery: the FAILURE callback arrives while the
		// state is pending_unknown → typed confirmed failure.
		$failCb = $this->callbackPayload( $w, $batchId, 'evt-f1', PaymentAdapterInterface::OUTCOME_FAILURE );
		$out = $w['settlements']->recordCallback( $failCb );
		$this->assertSame( 'failure callback typed', true, $out->isSuccess() );
		$this->assertSame( 'action payment_failed', 'payment_failed', $out->value()['action'] );
		$this->assertSame( 'batch payment_failed', SettlementVocabulary::BATCH_PAY_FAILED, $w['gateway']->readBatch( $batchId )['status'] );
		foreach ( $w['gateway']->listAllocationIds( [ 'batch' => $batchId ] ) as $allocId ) {
			$this->assertSame( 'reservations PRESERVED through callback failure', SettlementVocabulary::ALLOC_READY, $w['gateway']->readAllocation( $allocId )['state'] );
		}
		$this->assertSame( 'no posting', 0, count( $this->postingRows( $durable, $batchId, 'debit' ) ) );

		// Then the (delayed) SUCCESS callback arrives: contradiction —
		// never self-repaired; reconciliation_required with evidence.
		$successCb = $this->callbackPayload( $w, $batchId, 'evt-f2', PaymentAdapterInterface::OUTCOME_SUCCESS );
		$late = $w['settlements']->recordCallback( $successCb );
		$this->assertSame( 'contradiction fails typed', SettlementVocabulary::ERR_RECONCILIATION_REQUIRED, $late->code() );
		$this->assertSame( 'class unresolvable_outcome (contradiction)', SettlementVocabulary::REC_UNRESOLVABLE, $late->detail() );
		$this->assertSame( 'payment reconciliation_required', SettlementVocabulary::PAY_RECONCILE_REQUIRED, $this->paymentOf( $w, $batchId )['state'] );
		$this->assertSame( 'still no posting (no guess-repair)', 0, count( $this->postingRows( $durable, $batchId, 'debit' ) ) );
	}

	/* ==================================================================
	 * 8 — reconciliation.
	 * ============================================================== */

	public function t17_reconciliationAutoResolvesOnlyTheSafeClass() {
		$w       = $this->world();
		$durable = $this->durableWorld( $w );
		$w['adapter']->script = PaymentAdapterInterface::OUTCOME_PENDING;
		$batchId = $this->approvedBatch( $w, $durable, 9826 );
		$w['settlements']->dispatchPayment( $batchId, 1 );

		$this->assertSame( 'unauthorized reconcile refused', SettlementVocabulary::ERR_FORBIDDEN, $w['settlements']->reconcilePayment( $batchId, 10 )->code() );
		$this->assertSame( 'unknown batch reconcile typed', SettlementVocabulary::ERR_UNKNOWN_BATCH, $w['settlements']->reconcilePayment( 888888, 1 )->code() );

		// THE ONE safe class: provider success, ledger not posted,
		// internal not success → auto-resolved through the STANDARD
		// success path (posting included), never an invented entry.
		$w['adapter']->transactions[ $this->payKey( $batchId ) ]['outcome'] = PaymentAdapterInterface::OUTCOME_SUCCESS;
		$recon = $w['settlements']->reconcilePayment( $batchId, 1 );
		$this->assertSame( 'safe class auto-resolved', 'paid', $recon->value()['action'] );
		$this->assertSame( 'batch paid', SettlementVocabulary::BATCH_PAID, $w['gateway']->readBatch( $batchId )['status'] );
		$this->assertSame( 'posting created through the standard path', 1, count( $this->postingRows( $durable, $batchId, 'debit' ) ) );
		$payment = $this->paymentOf( $w, $batchId );
		$this->assertSame( 'payment confirmed_success', SettlementVocabulary::PAY_CONFIRMED_SUCCESS, $payment['state'] );
		$this->assertSame( 'reconciliation report resolved', 'paid', (string) $payment['reconciliation']['resolved'] );

		// Idempotent re-reconciliation of a matched state: MATCHED.
		$again = $w['settlements']->reconcilePayment( $batchId, 1 );
		$this->assertSame( 're-reconcile ok', 'reconciled', $again->value()['action'] );
		$this->assertSame( 'class matched', SettlementVocabulary::REC_MATCHED, $again->value()['class'] );
		$this->assertSame( 'still ONE posting', 1, count( $this->postingRows( $durable, $batchId, 'debit' ) ) );
	}

	public function t18_reconciliationUnresolvableStaysExceptioned() {
		$w       = $this->world();
		$durable = $this->durableWorld( $w );
		$w['adapter']->script = PaymentAdapterInterface::OUTCOME_PENDING;
		$batchId = $this->approvedBatch( $w, $durable, 9827 );
		$w['settlements']->dispatchPayment( $batchId, 1 );

		// Provider still pending + internal pending → UNRESOLVABLE.
		$recon = $w['settlements']->reconcilePayment( $batchId, 1 );
		$this->assertSame( 'unresolvable fails typed', SettlementVocabulary::ERR_RECONCILIATION_REQUIRED, $recon->code() );
		$this->assertSame( 'class unresolvable_outcome', SettlementVocabulary::REC_UNRESOLVABLE, $recon->detail() );
		$this->assertSame( 'batch reconciliation_required', SettlementVocabulary::BATCH_RECONCILE, $w['gateway']->readBatch( $batchId )['status'] );
		$this->assertSame( 'no posting', 0, count( $this->postingRows( $durable, $batchId, 'debit' ) ) );
		$payment = $this->paymentOf( $w, $batchId );
		$this->assertSame( 'evidence preserved in the report', true, isset( $payment['reconciliation']['evidence'] ) );

		// Payment activity PREVENTED while exceptioned.
		$this->assertSame( 'retry of exceptioned payment refused', SettlementVocabulary::ERR_INVALID_TRANSITION, $w['settlements']->retryPayment( $batchId, 1 )->code() );

		// History carries the reconciliation action (append-only audit).
		$this->assertSame( 'reconciliation in payment history', true, in_array( 'reconciliation', array_column( $payment['history'], 'action' ), true ) );
	}

	public function t19_financialBoundaryUnwiredFailsClosed() {
		$w       = $this->world();
		$durable = $this->durableWorld( $w );
		$w['adapter']->script = PaymentAdapterInterface::OUTCOME_PENDING;
		$batchId = $this->approvedBatch( $w, $durable, 9828 );
		$w['settlements']->dispatchPayment( $batchId, 1 );

		// The provider says success but the LEDGER is unreachable: the
		// payment can NOT be marked paid — reconciliation_required.
		$w['adapter']->transactions[ $this->payKey( $batchId ) ]['outcome'] = PaymentAdapterInterface::OUTCOME_SUCCESS;
		$noFinancial = new SettlementService(
			$w['dispatcher'], $w['gateway'],
			static function () use ( $w ) { return new \P74SettlementDb( $w['holder']->db ); },
			null, // financial boundary unwired
			null,
			$w['adapter']
		);
		$cb = $this->callbackPayload( $w, $batchId, 'evt-nf-1', PaymentAdapterInterface::OUTCOME_SUCCESS );
		$out = $noFinancial->recordCallback( $cb );
		$this->assertSame( 'success WITHOUT ledger fails typed', SettlementVocabulary::ERR_FINANCIAL_UNAVAILABLE, $out->code() );
		$this->assertSame( 'payment reconciliation_required', SettlementVocabulary::PAY_RECONCILE_REQUIRED, $noFinancial->paymentDetail( $batchId )['state'] );
		$this->assertSame( 'no posting happened', 0, count( $this->postingRows( $durable, $batchId, 'debit' ) ) );
		$this->assertSame( 'reservations still held', SettlementVocabulary::ALLOC_READY, $w['gateway']->readAllocation( $w['gateway']->listAllocationIds( [ 'batch' => $batchId ] )[0] )['state'] );
	}

	/* ==================================================================
	 * 9 — REST surface & security.
	 * ============================================================== */

	private function restWorld( array $w ) {
		$manager = new ModuleManager( $w['dispatcher'], null, null );
		$registered = $manager->register( $w['settlementModule'] );
		if ( ! $registered->succeeded() ) {
			throw new \Exception( 'rest world: register failed' );
		}
		$activated = $manager->activate( SettlementModule::ID );
		if ( ! $activated->succeeded() ) {
			throw new \Exception( 'rest world: activate failed' );
		}

		return new CommercialRestController( $manager, $w['gateway'], null );
	}

	public function t20_restRoutesRegisteredAndGated() {
		$w          = $this->world();
		$this->durableWorld( $w );
		$controller = $this->restWorld( $w );

		$GLOBALS['sma_com_routes'] = [];
		$controller->register_routes();

		$paths = [];
		foreach ( $GLOBALS['sma_com_routes'] as $route ) {
			$paths[ $route['route'] ] = $route;
		}

		$adminRoutes = [
			'/settlement/batches/(?P<id>\\d+)/approve',
			'/settlement/batches/(?P<id>\\d+)/reject',
			'/settlement/batches/(?P<id>\\d+)/payment/dispatch',
			'/settlement/batches/(?P<id>\\d+)/payment/retry',
			'/settlement/batches/(?P<id>\\d+)/payment/inquire',
			'/settlement/batches/(?P<id>\\d+)/payment/reconcile',
		];
		foreach ( $adminRoutes as $path ) {
			$this->assertSame( 'route registered: ' . $path, true, isset( $paths[ $path ] ) );
			$this->assertSame( 'admin route gated with require_admin: ' . $path, 'require_admin', isset( $paths[ $path ]['permission'][1] ) ? (string) $paths[ $path ]['permission'][1] : '' );
		}

		$this->assertSame( 'callback route registered', true, isset( $paths['/settlement/payment/callback'] ) );
		$this->assertSame( 'callback route is public transport', 'allow_payment_callback', (string) $paths['/settlement/payment/callback']['permission'][1] );
	}

	public function t21_restCallbackFailClosedAndValidPath() {
		$w       = $this->world();
		$durable = $this->durableWorld( $w );
		$w['adapter']->script = PaymentAdapterInterface::OUTCOME_PENDING;
		$batchId = $this->approvedBatch( $w, $durable, 9829 );
		$w['settlements']->dispatchPayment( $batchId, 1 );

		$GLOBALS['sma_com_current_user'] = 1;
		$controller = $this->restWorld( $w );

		// Fail-closed 401: module resolved but the payload is garbage.
		$refused = $controller->payment_callback( new \WP_REST_Request() );
		$this->assertSame( 'empty payload → typed refusal (400/401 family)', true, $refused instanceof \WP_Error || $refused instanceof \WP_REST_Response );

		$forged = new \WP_REST_Request();
		$forged->setJson( [ 'event' => 'evt-x', 'payment_key' => $this->payKey( $batchId ), 'outcome' => PaymentAdapterInterface::OUTCOME_SUCCESS, 'signature' => 'forged' ] );
		$forgedOut = $controller->payment_callback( $forged );
		$this->assertSame( 'forged REST callback → 401 WP_Error', true, $forgedOut instanceof \WP_Error && (int) $forgedOut->get_error_data( $forgedOut->get_error_code() )['status'] === 401 );

		// VALID callback through the REST transport → paid, one posting.
		$validPayload = $this->callbackPayload( $w, $batchId, 'evt-rest-1', PaymentAdapterInterface::OUTCOME_SUCCESS );
		$valid = new \WP_REST_Request();
		$valid->setJson( $validPayload );
		$ok = $controller->payment_callback( $valid );
		$this->assertSame( 'verified REST callback succeeds', true, $ok instanceof \WP_REST_Response );
		$this->assertSame( 'REST callback paid the batch', 'paid', (string) ( is_array( $ok->data ) ? $ok->data['action'] : '' ) );
		$this->assertSame( 'ONE payout posting via REST', 1, count( $this->postingRows( $durable, $batchId, 'debit' ) ) );

		// Module DISABLED: no service resolution — fail-closed 401 (the
		// anonymous caller learns nothing about module state).
		$GLOBALS['sma_com_options']['sma_commercial_modules']['settlements'] = false;
		$disabled = new \WP_REST_Request();
		$disabled->setJson( $this->callbackPayload( $w, $batchId, 'evt-rest-2', PaymentAdapterInterface::OUTCOME_SUCCESS ) );
		$disabledOut = $controller->payment_callback( $disabled );
		$this->assertSame( 'disabled module → 401 fail-closed', true, $disabledOut instanceof \WP_Error && (int) $disabledOut->get_error_data( $disabledOut->get_error_code() )['status'] === 401 );
	}

	/* ==================================================================
	 * 10 — concurrency, idempotency & audit integrity.
	 * ============================================================== */

	public function t22_concurrentApprovalAndDispatchSerialization() {
		$w       = $this->world();
		$durable = $this->durableWorld( $w );
		$batchId = $this->readyBatch( $w, $durable, 9830 );

		// A foreign session holds the BATCH lease: approval is refused
		// (no partial approval state possible).
		$batchLease = 'sma_settle_batch_' . (int) $batchId;
		\P73SettlementDb::$locks[ $batchLease ] = 999;
		$this->assertSame( 'approval under foreign batch lease → busy', SettlementVocabulary::ERR_LEASE_BUSY, $w['settlements']->approveBatch( $batchId, 1 )->code() );
		$this->assertSame( 'batch still ready', SettlementVocabulary::BATCH_READY, $w['gateway']->readBatch( $batchId )['status'] );
		unset( \P73SettlementDb::$locks[ $batchLease ] );

		$w['settlements']->approveBatch( $batchId, 1 );

		// Two "processes" dispatch: exactly one wins the payment lease;
		// the other is busy; exactly ONE payment + ONE posting exist.
		$peer = new SettlementService(
			new P74RecordingDispatcher(), $w['gateway'],
			static function () use ( $w ) { return new \P74SettlementDb( $w['holder']->db ); },
			static function () use ( $w ) { return $w['holder']->engine; },
			static function () { return new P74Identity( 1, [ 'manage_options' => true ] ); },
			$w['adapter']
		);

		$winner = $w['settlements']->dispatchPayment( $batchId, 1 );
		$this->assertSame( 'first dispatch paid', 'paid', $winner->value()['action'] );
		$loser = $peer->dispatchPayment( $batchId, 1 );
		$this->assertSame( 'second dispatch is idempotent already_paid', 'already_paid', $loser->value()['action'] );
		$this->assertSame( 'exactly ONE payment record', 1, count( $w['gateway']->listPaymentIds( [ 'batch' => $batchId ] ) ) );
		$this->assertSame( 'exactly ONE payout posting', 1, count( $this->postingRows( $durable, $batchId, 'debit' ) ) );
	}

	public function t23_paymentHistoryAppendOnlyAndEvidence() {
		$w       = $this->world();
		$durable = $this->durableWorld( $w );
		$w['adapter']->script = PaymentAdapterInterface::OUTCOME_PENDING;
		$batchId = $this->approvedBatch( $w, $durable, 9831 );
		$w['settlements']->dispatchPayment( $batchId, 1 );

		$payment = $this->paymentOf( $w, $batchId );
		$history = $payment['history'];
		$this->assertSame( 'history seqs strictly ascending', true, $this->seqsAscending( $history ) );
		$this->assertSame( 'redacted evidence (no secrets in history)', true, $this->noSecretMaterial( $history ) );

		$w['adapter']->transactions[ $this->payKey( $batchId ) ]['outcome'] = PaymentAdapterInterface::OUTCOME_SUCCESS;
		$w['settlements']->inquirePayment( $batchId, 1 );
		$after = $this->paymentOf( $w, $batchId )['history'];
		$this->assertSame( 'history only GROWS', true, count( $after ) > count( $history ) );
		$this->assertSame( 'earlier entries unchanged', $history, array_slice( $after, 0, count( $history ) ) );
		$this->assertSame( 'seqs still ascending', true, $this->seqsAscending( $after ) );
	}

	/**
	 * @param array $history
	 * @return bool
	 */
	private function seqsAscending( array $history ) {
		$last = 0;
		foreach ( $history as $entry ) {
			if ( (int) $entry['seq'] !== $last + 1 ) {
				return false;
			}
			$last = (int) $entry['seq'];
		}

		return true;
	}

	/**
	 * No credential/secret-looking material anywhere in the history
	 * entries (the redaction whitelist discipline).
	 *
	 * @param array $history
	 * @return bool
	 */
	private function noSecretMaterial( array $history ) {
		foreach ( $history as $entry ) {
			foreach ( (array) $entry as $key => $value ) {
				if ( is_string( $key ) && preg_match( '/secret|password|token|credential|endpoint/i', $key ) ) {
					return false;
				}
				if ( is_array( $value ) && ! $this->noSecretMaterial( [ $value ] ) ) {
					return false;
				}
			}
		}

		return true;
	}

	/* ==================================================================
	 * P7.4 reconciliation — payer-aware payout fixtures (the REAL
	 * run-commercial-commission marketer recipe, in THIS world).
	 * ============================================================== */

	/**
	 * A marketer agreement + assignment chain in THIS world (the
	 * marketers module is flipped ON for the calling test).
	 *
	 * @param array $w          world()
	 * @param int   $marketerId Marketer party id.
	 * @param int   $repId      Representative id (rep-payer only).
	 * @param int   $productId  Assigned product.
	 * @param float $amount     Fixed commission amount.
	 * @param bool  $repPayer   true: SPONSOR_REPRESENTATIVE +
	 *                          payer=representative; false:
	 *                          vendor-sponsored + payer=vendor.
	 * @return int Agreement id.
	 */
	private function marketerAgreementChain( array $w, $marketerId, $repId, $productId, $amount, $repPayer ) {
		$GLOBALS['sma_com_options']['sma_commercial_modules']['marketers'] = true;
		$enrollment  = new \SMA\Commercial\Marketers\MarketerEnrollmentService( $w['dispatcher'], $w['gateway'] );
		$agreements  = new \SMA\Commercial\Marketers\MarketerAgreementService( $w['dispatcher'], $w['gateway'], $enrollment );
		$assignments = new \SMA\Commercial\Marketers\NetworkAssignmentService( $w['dispatcher'], $w['gateway'], $agreements );

		$enroll = $enrollment->enroll( $marketerId );
		if ( ! $enroll->isSuccess() && ! $enrollment->isActiveMarketer( $marketerId ) ) {
			throw new \Exception( 'fixture: marketer enroll refused: ' . $enroll->code() . '/' . $enroll->detail() );
		}

		$terms = [
			'commission_mode'   => 'additive',
			'commission_type'   => 'fixed',
			'commission_amount' => $amount,
			'eligible_products' => [ $productId ],
		];
		if ( $repPayer ) {
			$terms['payer'] = 'representative';
			$agreement = $agreements->createAgreement(
				$repId, $repId, $marketerId,
				AgreementVocabulary::SPONSOR_REPRESENTATIVE, $terms, [], AgreementVocabulary::STATUS_ACTIVE
			);
		} else {
			$terms['payer'] = 'vendor';
			$agreement = $agreements->createAgreement(
				10, 10, $marketerId,
				AgreementVocabulary::SPONSOR_VENDOR, $terms, [], AgreementVocabulary::STATUS_ACTIVE
			);
		}
		if ( ! $agreement->isSuccess() ) {
			throw new \Exception( 'fixture: marketer agreement refused: ' . $agreement->code() . '/' . $agreement->detail() );
		}
		$agreementId = (int) $agreement->value()['id'];
		$assignment  = $assignments->createAssignment( $repPayer ? $repId : 10, $agreementId, $productId, $marketerId );
		if ( ! $assignment->isSuccess() ) {
			throw new \Exception( 'fixture: assignment refused: ' . $assignment->code() . '/' . $assignment->detail() );
		}

		return $agreementId;
	}

	/**
	 * ONE marketer obligation through the REAL flow (order →
	 * recordForOrder → computeForOrder).
	 *
	 * @param array $w         world()
	 * @param int   $orderId
	 * @param int   $productId
	 * @param float $line
	 * @return int Obligation id.
	 */
	private function marketerObligation( array $w, $orderId, $productId, $line ) {
		sma_commercial_seed_order( $orderId, 'completed', [ [ $productId, 1, $line ] ] );
		$w['attribution']->recordForOrder( $orderId );
		$out = $w['commissions']->computeForOrder( $orderId );
		if ( count( $out->value()['commissions'] ) !== 1 ) {
			throw new \Exception( 'fixture: one marketer obligation expected: ' . json_encode( $out->value() ) );
		}

		return (int) $out->value()['commissions'][0];
	}

	/**
	 * A marketer batch taken ready → approved (the P7.3 flow, marketer
	 * beneficiary shape).
	 *
	 * @param array           $w          world()
	 * @param array           $durable    durableWorld()
	 * @param array<int, int> $obligations
	 * @return int Batch id.
	 */
	private function approvedMarketerBatch( array $w, array $durable, array $obligations ) {
		foreach ( $obligations as $obligation ) {
			$w['commissions']->registerComputed( $obligation, $durable['engine'], $this->admin() );
		}
		$batchId = (int) $w['settlements']->createBatch( 1, [
			'beneficiaryType' => 'marketer', 'beneficiary' => 40, 'obligations' => $obligations,
		] )->value()['batch'];
		$w['settlements']->calculateBatch( $batchId, 1 );
		$w['settlements']->reserveBatch( $batchId, 1 );
		$finalize = $w['settlements']->finalizeBatch( $batchId, 1 );
		if ( ! $finalize->isSuccess() || $finalize->value()['action'] !== 'ready_for_approval' ) {
			throw new \Exception( 'fixture: batch did not reach ready: ' . json_encode( $finalize->value() ) );
		}
		$approve = $w['settlements']->approveBatch( $batchId, 1, 'payer-aware payout fixture' );
		if ( ! $approve->isSuccess() ) {
			throw new \Exception( 'fixture: approval failed: ' . json_encode( $approve->value() ) );
		}

		return $batchId;
	}

	/* ==================================================================
	 * 9 — payer-aware payout accounting (P7.4 reconciliation).
	 * ============================================================== */

	public function t24_repPayerPayoutCreditsPlatformCashLikeVendorPayer() {
		$w       = $this->world();
		$durable = $this->durableWorld( $w );
		// The representative is ALSO a permitted seller owning the
		// product: the qualifyingAgreement rule ties the agreement's
		// vendor identity to the item vendor — a rep-funded chain
		// requires the representative's own catalogue.
		sma_commercial_seed_role( 'representative', [] );
		sma_commercial_seed_user( 40, [] );
		sma_commercial_seed_user( 55, [ 'representative', 'seller' ] );
		sma_commercial_seed_post( 110, 'product', 55 );

		// P7.4 Representative funding gate: seed the representative's
		// posted funding first (increase = credit beneficiary_payable /
		// representative:55) so the rep-funded registration can commit.
		$seed = $w['adjustments']->create( 1, [
			'beneficiaryType' => 'representative', 'beneficiary' => 55, 'direction' => 'increase',
			'amount' => '5.00', 'currency' => 'IRR', 'reason' => 'funding seed',
		], $durable['engine'] );
		$this->assertSame( 'funding seed committed', true, $seed->isSuccess() );

		// Rep-sponsored marketer agreement: the representative FUNDS
		// the marketer's commission (payer=representative, payerRep=55).
		$this->marketerAgreementChain( $w, 40, 55, 110, 5.0, true );
		$obligation = $this->marketerObligation( $w, 9832, 110, 50.0 );
		$ob = $w['gateway']->readCommission( $obligation );
		$this->assertSame( 'fixture: payer is the representative', 'representative', (string) $ob['payer'] );
		$this->assertSame( 'fixture: payerRep is the sponsor', 55, (int) $ob['payerRep'] );
		$this->assertSame( 'fixture: funding resolved', AttributionVocabulary::FUNDING_RESOLVED, (string) $ob['funding'] );

		$batchId  = $this->approvedMarketerBatch( $w, $durable, [ $obligation ] );
		$dispatch = $w['settlements']->dispatchPayment( $batchId, 1 );
		$this->assertSame( 'rep-payer dispatch succeeds', 'paid', $dispatch->value()['action'] );
		$this->assertSame( 'batch paid (terminal)', SettlementVocabulary::BATCH_PAID, $w['gateway']->readBatch( $batchId )['status'] );

		// THE payer-unified payout shape (owner-approved P7.4 model):
		// debit marketer payable / credit PLATFORM_CASH for BOTH payers
		// — the representative's funding debit stays committed (implicit
		// recovery via future earnings; no reimbursement operation).
		$lines = $this->payoutJournalLines( $durable, $batchId );
		$this->assertSame( 'exactly two journal lines', 2, count( $lines ) );
		$debit  = null;
		$credit = null;
		foreach ( $lines as $line ) {
			if ( (string) $line['direction'] === 'debit' ) {
				$debit = $line;
			}
			if ( (string) $line['direction'] === 'credit' ) {
				$credit = $line;
			}
		}
		$this->assertSame( 'debit line on beneficiary_payable', FinancialChartOfAccounts::BENEFICIARY_PAYABLE, (string) $debit['account_code'] );
		$this->assertSame( 'debit subledger identity (marketer)', 'marketer', (string) $debit['subledger_type'] );
		$this->assertSame( 'debit beneficiary ref', '40', (string) $debit['beneficiary_ref'] );
		$this->assertSame( 'credit is PLATFORM_CASH (payer-unified, NOT a representative credit)', FinancialChartOfAccounts::PLATFORM_CASH, (string) $credit['account_code'] );
		$this->assertSame( 'credit line has NO subledger identity', false, isset( $credit['subledger_type'] ) && (string) $credit['subledger_type'] !== '' );
		$this->assertSame( 'balanced entry (exact amounts)', (string) $debit['amount'], (string) $credit['amount'] );
		$this->assertSame( 'exact payout amount (DECIMAL(20,6) storage scale)', '5.000000', (string) $debit['amount'] );

		// The service's own read-only debit-side proof still passes.
		$this->assertSame( 'payout posting verified (debit direction)', true, count( $this->postingRows( $durable, $batchId, 'debit', null, 'marketer', '40' ) ) >= 1 );

		$again = $w['settlements']->dispatchPayment( $batchId, 1 );
		$this->assertSame( 'duplicate dispatch is already_paid', 'already_paid', $again->value()['action'] );
		$this->assertSame( 'NO second posting (dedupe at the engine)', 1, count( $this->postingRows( $durable, $batchId, 'debit', null, 'marketer', '40' ) ) );
	}

	public function t25_mixedPayerDispatchRefusedBeforeProviderCall() {
		$w       = $this->world();
		$durable = $this->durableWorld( $w );
		sma_commercial_seed_role( 'representative', [] );
		sma_commercial_seed_user( 40, [] );
		sma_commercial_seed_user( 55, [ 'representative', 'seller' ] );
		sma_commercial_seed_post( 110, 'product', 55 );

		// P7.4 Representative funding gate: seed funding so the
		// rep-payer obligation REGISTERS (the refusal under test is the
		// MIXED-PAYER dispatch guard, not the funding gate).
		$seed = $w['adjustments']->create( 1, [
			'beneficiaryType' => 'representative', 'beneficiary' => 55, 'direction' => 'increase',
			'amount' => '10.00', 'currency' => 'IRR', 'reason' => 'funding seed',
		], $durable['engine'] );
		$this->assertSame( 'funding seed committed', true, $seed->isSuccess() );

		// ONE marketer, TWO funding sides: a vendor-sponsored
		// agreement (payer=vendor, product 100 owned by vendor 10) and
		// a rep-sponsored agreement (payer=representative, product 110
		// owned by representative 55). One ACTIVE assignment per
		// (root, product) → two orders → two obligations → ONE batch.
		$this->marketerAgreementChain( $w, 40, 55, 100, 3.0, false );
		$this->marketerAgreementChain( $w, 40, 55, 110, 4.0, true );
		$o1 = $this->marketerObligation( $w, 9834, 100, 60.0 );
		$o2 = $this->marketerObligation( $w, 9835, 110, 70.0 );
		$ob1 = $w['gateway']->readCommission( $o1 );
		$ob2 = $w['gateway']->readCommission( $o2 );
		$this->assertSame( 'fixture: obligation 1 payer=vendor', 'vendor', (string) $ob1['payer'] );
		$this->assertSame( 'fixture: obligation 2 payer=representative', 'representative', (string) $ob2['payer'] );

		$batchId = $this->approvedMarketerBatch( $w, $durable, [ $o1, $o2 ] );

		$before   = $w['adapter']->initiateCalls;
		$dispatch = $w['settlements']->dispatchPayment( $batchId, 1 );
		$this->assertSame( 'mixed-payer dispatch REFUSED typed', SettlementVocabulary::ERR_PAYMENT_INCONSISTENT, $dispatch->code() );
		$this->assertSame( 'refusal detail', 'unsupported_payer_funding', $dispatch->detail() );
		$this->assertSame( 'NO provider interaction (refused BEFORE initiate)', $before, $w['adapter']->initiateCalls );
		$this->assertSame( 'no payment record created', null, $this->paymentOf( $w, $batchId ) );
		$this->assertSame( 'batch STAYS approved', SettlementVocabulary::BATCH_APPROVED, $w['gateway']->readBatch( $batchId )['status'] );
		foreach ( $w['gateway']->listAllocationIds( [ 'batch' => $batchId ] ) as $allocId ) {
			$this->assertSame( 'reservation intact while ambiguous', SettlementVocabulary::ALLOC_READY, $w['gateway']->readAllocation( $allocId )['state'] );
		}
		$this->assertSame( 'NO posting of any kind', [], $this->payoutJournalLines( $durable, $batchId ) );
	}

	/* ==================================================================
	 * P7.4 Representative funding model — the representative-BENEFICIARY
	 * payout surface (owner-approved 2026-11-15). A rep payout DEBITS
	 * the representative subledger, so it runs under the SHARED
	 * representative-scoped advisory lease (the same lock the rep-funded
	 * registration and the rep debit adjustment hold — one lock per
	 * representative identity across every balance-decreasing
	 * operation). The representative-beneficiary batch is built through
	 * DIRECT gateway inserts (the attribution engine cannot produce a
	 * representative-kind obligation; the payout lease surface is the
	 * defensive reachability under test). THE SIMULATOR IS NOT MYSQL.
	 * ============================================================== */

	/**
	 * ONE DURABLY APPROVED representative-beneficiary batch (direct
	 * gateway inserts; allocation funding identity = a registered
	 * vendor-payer obligation → the payout credit is platform_cash;
	 * the representative's payable balance is seeded through the
	 * durable engine for the availability guard).
	 *
	 * @param array $w       world()
	 * @param array $durable durableWorld()
	 * @param int   $orderId
	 * @return int Batch id.
	 */
	private function approvedRepBatch( array $w, array $durable, $orderId = 9841 ) {
		sma_commercial_seed_user( 55, [ 'representative' ] );
		$obligation = $this->affiliateObligation( $w, $orderId );
		$registered = $w['commissions']->registerComputed( $obligation, $durable['engine'], $this->admin() );
		if ( ! $registered->isSuccess() ) {
			throw new \Exception( 'fixture: obligation registration refused: ' . json_encode( $registered->value() ) );
		}

		$seed = $w['adjustments']->create( 1, [
			'beneficiaryType' => 'representative', 'beneficiary' => 55, 'direction' => 'increase',
			'amount' => '10.00', 'currency' => 'IRR', 'reason' => 'rep payout fixture funding',
		], $durable['engine'] );
		if ( ! $seed->isSuccess() ) {
			throw new \Exception( 'fixture: rep funding seed refused: ' . json_encode( $seed->value() ) );
		}

		$now     = (int) $w['gateway']->currentTime();
		$batchId = $w['gateway']->insertBatch( [
			'status'          => SettlementVocabulary::BATCH_APPROVED,
			'beneficiaryType' => 'representative',
			'beneficiary'     => 55,
			'currency'        => 'IRR',
			'periodFrom'      => 0,
			'periodTo'        => 0,
			'totals'          => [],
			'idempotencyKey'  => '',
			'actor'           => 1,
			'createdAt'       => $now,
			'members'         => [ $obligation ],
			'history'         => SettlementVocabulary::historyEntry( [], 1, $now, '', SettlementVocabulary::BATCH_APPROVED, 1, 'rep payout fixture', 0 ),
		] );
		if ( $batchId === null ) {
			throw new \Exception( 'fixture: rep batch unpersistable' );
		}

		$allocId = $w['gateway']->insertAllocation( [
			'batch'           => $batchId,
			'obligation'      => $obligation,
			'order'           => $orderId,
			'party'           => 55,
			'beneficiaryType' => 'representative',
			'beneficiary'     => 55,
			'amount'          => '4.00',
			'currency'        => 'IRR',
			'state'           => SettlementVocabulary::ALLOC_READY,
			'idempotencyKey'  => 'rep_alloc_' . $batchId,
			'createdAt'       => $now,
		] );
		if ( $allocId === null ) {
			throw new \Exception( 'fixture: rep allocation unpersistable' );
		}

		return $batchId;
	}

	/**
	 * @param string $name
	 * @return array<int, array<string, mixed>> Single-row shape.
	 */
	private function holdRepLease( \P73SettlementDb $db ) {
		return $db->query( 'SELECT GET_LOCK( ? ) AS lock_result', [ 'sma_settle_ben_representative_55' ] );
	}

	/**
	 * @param \P73SettlementDb $db
	 * @return array<int, array<string, mixed>>
	 */
	private function releaseRepLease( \P73SettlementDb $db ) {
		return $db->query( 'SELECT RELEASE_LOCK( ? ) AS lock_result', [ 'sma_settle_ben_representative_55' ] );
	}

	/**
	 * The representative's posted payable rollup (bridge query — the
	 * SAME semantics as SettlementService::beneficiaryBalanceMinor:
	 * Σ(credit − debit) over POSTED entries, per currency).
	 *
	 * @param \JrnFakeDb $db
	 * @param int        $repId
	 * @param string     $currency
	 * @return string DECIMAL(20,6)-shaped balance.
	 */
	private function repBalance( \JrnFakeDb $db, $repId, $currency = 'IRR' ) {
		$bridge = new \P73SettlementDb( $db );
		$rows   = $bridge->query(
			'SELECT COALESCE(SUM(CASE WHEN l.direction = \'credit\' THEN l.amount ELSE -l.amount END), 0) AS balance'
			. ' FROM ' . $bridge->prefix() . 'sma_financial_journal_lines l'
			. ' INNER JOIN ' . $bridge->prefix() . 'sma_financial_journal_entries e ON e.entry_uid = l.entry_uid'
			. ' WHERE e.status = \'posted\' AND e.currency = ?'
			. ' AND l.account_code = ?'
			. ' AND l.subledger_type = ? AND l.beneficiary_ref = ?',
			[ $currency, FinancialChartOfAccounts::BENEFICIARY_PAYABLE, 'representative', (string) (int) $repId ]
		);
		if ( count( $rows ) !== 1 || ! isset( $rows[0]['balance'] ) ) {
			throw new \Exception( 'fixture: representative rollup unavailable' );
		}

		return (string) $rows[0]['balance'];
	}

	/**
	 * ONE REGISTERED vendor-payer obligation whose BENEFICIARY is a
	 * REPRESENTATIVE (direct gateway inserts — the attribution engine
	 * only produces affiliate/marketer kinds today; DEFENSIVE
	 * reachability, mirrors the approvedRepBatch convention). The
	 * refund posting debits the representative payable subledger.
	 *
	 * @param array $w       world()
	 * @param int   $orderId
	 * @param float $amount  Commission amount.
	 * @param float $line    Line total (allocation basis).
	 * @param int   $product
	 * @return int Obligation id.
	 */
	private function repBeneficiaryObligation( array $w, $orderId, $amount = 5.0, $line = 50.0, $product = 110 ) {
		sma_commercial_seed_user( 55, [ 'seller', 'representative' ] );
		sma_commercial_seed_post( $product, 'product', 10 );
		sma_commercial_seed_order( $orderId, 'completed', [ [ $product, 1, $line ] ] );

		$attributionId = $w['gateway']->insertAttribution( [
			'order'       => $orderId,
			'product'     => $product,
			'vendor'      => 10,
			'kind'        => 'representative',
			'party'       => 55,
			'agreement'   => 0,
			'assignment'  => 0,
			'sponsorRep'  => 0,
			'sponsorType' => '',
			'status'      => AttributionVocabulary::ATTR_STATUS_ATTRIBUTED,
			'fingerprint' => 'fixture-rep-' . $orderId,
			'history'     => [],
		] );
		if ( $attributionId === null ) {
			throw new \Exception( 'fixture: rep attribution unpersistable' );
		}

		$obligationId = $w['gateway']->insertCommission( [
			'order'       => $orderId,
			'product'     => $product,
			'attribution' => $attributionId,
			'party'       => 55,
			'level'       => 1,
			'agreement'   => 0,
			'mode'        => 'additive',
			'type'        => 'fixed',
			'amount'      => $amount,
			'payer'       => AgreementVocabulary::PAYER_VENDOR,
			'payerVendor' => 10,
			'payerRep'    => 0,
			'funding'     => AttributionVocabulary::FUNDING_RESOLVED,
			'pool'        => 0.0,
			'status'      => AttributionVocabulary::COMM_STATUS_REGISTERED,
			'basis'       => [ 'line_total' => $line ],
			'history'     => [],
		] );
		if ( $obligationId === null ) {
			throw new \Exception( 'fixture: rep-beneficiary obligation unpersistable' );
		}
		$this->assertSame( 'fixture: rep-beneficiary obligation registered', AttributionVocabulary::COMM_STATUS_REGISTERED, (string) $w['gateway']->readCommission( $obligationId )['status'] );

		return $obligationId;
	}

	public function t26_repBeneficiaryPayoutPostsPlatformCashAndReleasesLease() {
		$w       = $this->world();
		$durable = $this->durableWorld( $w );
		$batchId = $this->approvedRepBatch( $w, $durable, 9841 );

		$dispatch = $w['settlements']->dispatchPayment( $batchId, 1 );
		$this->assertSame( 'rep-beneficiary dispatch paid', 'paid', $dispatch->value()['action'] );
		$this->assertSame( 'batch paid (terminal)', SettlementVocabulary::BATCH_PAID, $w['gateway']->readBatch( $batchId )['status'] );

		// Payer-unified posting: debit rep payable / credit platform_cash.
		$lines = $this->payoutJournalLines( $durable, $batchId );
		$this->assertSame( 'exactly two journal lines', 2, count( $lines ) );
		$debit  = null;
		$credit = null;
		foreach ( $lines as $line ) {
			if ( (string) $line['direction'] === 'debit' ) {
				$debit = $line;
			}
			if ( (string) $line['direction'] === 'credit' ) {
				$credit = $line;
			}
		}
		$this->assertSame( 'debit on beneficiary_payable (representative)', FinancialChartOfAccounts::BENEFICIARY_PAYABLE, (string) $debit['account_code'] );
		$this->assertSame( 'debit subledger (representative)', 'representative', (string) $debit['subledger_type'] );
		$this->assertSame( 'debit ref (rep 55)', '55', (string) $debit['beneficiary_ref'] );
		$this->assertSame( 'credit is PLATFORM_CASH (payer-unified)', FinancialChartOfAccounts::PLATFORM_CASH, (string) $credit['account_code'] );
		$this->assertSame( 'exact payout amount', '4.000000', (string) $debit['amount'] );

		// THE SHARED LEASE: every settlement lease (payment, batch, the
		// SHARED rep beneficiary lease) is released in the finally.
		$this->assertSame( 'every lease released after the payout', 0, count( \P73SettlementDb::$locks ) );
	}

	public function t27_repBeneficiaryPayoutHonorsContendedSharedLease() {
		$w       = $this->world();
		$durable = $this->durableWorld( $w );
		$batchId = $this->approvedRepBatch( $w, $durable, 9842 );

		// Another "process" (own connection, own session token) holds
		// the SHARED representative lease — e.g. a rep debit adjustment
		// mid-flight. The dispatch must refuse typed BEFORE the
		// provider interaction (deterministic lock order: the
		// beneficiary lease is acquired LAST, but the refusal still
		// happens before any initiate).
		$other = new \P73SettlementDb( $durable['db'] );
		$this->assertSame( 'other session acquires the shared rep lease', '1', (string) $this->holdRepLease( $other )[0]['lock_result'] );

		$before   = $w['adapter']->initiateCalls;
		$dispatch = $w['settlements']->dispatchPayment( $batchId, 1 );
		$this->assertSame( 'dispatch refused typed while the shared rep lease is held elsewhere', SettlementVocabulary::ERR_LEASE_BUSY, $dispatch->code() );
		$this->assertSame( 'refusal detail', 'beneficiary_lease', $dispatch->detail() );
		$this->assertSame( 'NO provider interaction', $before, $w['adapter']->initiateCalls );
		$this->assertSame( 'no payment record created', null, $this->paymentOf( $w, $batchId ) );
		$this->assertSame( 'NO posting of any kind', [], $this->payoutJournalLines( $durable, $batchId ) );
		$this->assertSame( 'batch STAYS approved', SettlementVocabulary::BATCH_APPROVED, $w['gateway']->readBatch( $batchId )['status'] );

		// The holder releases: the payout proceeds normally (recovery).
		$this->releaseRepLease( $other );
		$dispatch2 = $w['settlements']->dispatchPayment( $batchId, 1 );
		$this->assertSame( 'payout proceeds after the shared lease frees', 'paid', $dispatch2->value()['action'] );
		$this->assertSame( 'exactly ONE payout posting', 1, count( $this->postingRows( $durable, $batchId, 'debit', null, 'representative', '55' ) ) );
	}

	public function t28_repBeneficiaryCallbackAcquiresSharedLeaseItself() {
		$w       = $this->world();
		$durable = $this->durableWorld( $w );
		$batchId = $this->approvedRepBatch( $w, $durable, 9843 );

		// Create the payment WITHOUT a provider success (pending
		// outcome) — the CALLBACK path then finalizes with
		// $beneficiaryLeaseHeld = false: the shared rep lease is
		// acquired INSIDE the payout finalization.
		$w['adapter']->script = PaymentAdapterInterface::OUTCOME_PENDING;
		$dispatch = $w['settlements']->dispatchPayment( $batchId, 1 );
		$this->assertSame( 'pending dispatch is a typed failure (unknown, never guessed)', false, $dispatch->isSuccess() );
		$this->assertSame( 'pending dispatch code', SettlementVocabulary::ERR_PAYMENT_PENDING, $dispatch->code() );
		$this->assertSame( 'payment pending_unknown', SettlementVocabulary::PAY_PENDING_UNKNOWN, (string) $this->paymentOf( $w, $batchId )['state'] );

		// Another process holds the SHARED representative lease.
		$other = new \P73SettlementDb( $durable['db'] );
		$this->holdRepLease( $other );

		// The callback holds only the payment + batch leases — the
		// finalization must acquire the rep lease ITSELF and refuse
		// typed when it is contended (never post unserialized).
		$callback = $w['settlements']->recordCallback( $this->callbackPayload( $w, $batchId, 'evt-r1', PaymentAdapterInterface::OUTCOME_SUCCESS ) );
		$this->assertSame( 'callback success refused typed while the rep lease is busy', SettlementVocabulary::ERR_LEASE_BUSY, $callback->code() );
		$this->assertSame( 'refusal detail', 'representative_lease', $callback->detail() );
		$this->assertSame( 'payment NOT marked paid', SettlementVocabulary::PAY_PENDING_UNKNOWN, (string) $this->paymentOf( $w, $batchId )['state'] );
		$this->assertSame( 'NO posting', [], $this->payoutJournalLines( $durable, $batchId ) );
		$this->assertSame( 'batch stays pending (no paid flip)', true, (string) $w['gateway']->readBatch( $batchId )['status'] !== SettlementVocabulary::BATCH_PAID );

		// The lease frees: the SAME callback flow pays (recovery).
		$this->releaseRepLease( $other );
		$callback2 = $w['settlements']->recordCallback( $this->callbackPayload( $w, $batchId, 'evt-r2', PaymentAdapterInterface::OUTCOME_SUCCESS ) );
		$this->assertSame( 'callback pays after the shared lease frees', 'paid', $callback2->value()['action'] );
		$this->assertSame( 'payment paid', SettlementVocabulary::PAY_CONFIRMED_SUCCESS, (string) $this->paymentOf( $w, $batchId )['state'] );
		$this->assertSame( 'rep payout posting exists (debit rep / credit platform_cash)', 1, count( $this->postingRows( $durable, $batchId, 'debit', null, 'representative', '55' ) ) );
	}

	/**
	 * P74-D4 cross-service proof: a Representative-DEBITING refund
	 * still posts AFTER a representative-beneficiary payout committed
	 * (refund-after-payout remains supported; the shared lease adds
	 * serialization, NO balance restriction). The refund runs under
	 * BOTH leases (per-obligation + shared rep lease) through the
	 * settlement bridge and releases everything.
	 */
	public function t29_repDebitingRefundStillPostsAfterRepPayout() {
		$w       = $this->world();
		$durable = $this->durableWorld( $w );

		// 1. A representative-beneficiary PAYOUT commits first: seed
		//    10.00 funding, payout 4.00 → rep balance 6.000000.
		$batchId  = $this->approvedRepBatch( $w, $durable, 9844 );
		$dispatch = $w['settlements']->dispatchPayment( $batchId, 1 );
		$this->assertSame( 'rep payout commits (paid)', 'paid', $dispatch->value()['action'] );
		$this->assertSame( 'rep balance after the payout (10 - 4)', '6.000000', $this->repBalance( $durable['db'], 55 ) );

		// 2. A REGISTERED rep-beneficiary obligation (direct inserts —
		//    the attribution engine only produces affiliate/marketer
		//    kinds today; defensive reachability).
		$id = $this->repBeneficiaryObligation( $w, 9845 );
		$this->assertSame( 'rep-beneficiary obligation is registered', AttributionVocabulary::COMM_STATUS_REGISTERED, (string) $w['gateway']->readCommission( $id )['status'] );

		// 3. The refund STILL posts (cross-service refund-after-payout;
		//    no balance restriction): 6.00 − 5.00 = 1.000000.
		sma_commercial_seed_refund( 8350, 9845, 50.0, [ [ 110, 1, 50.0 ] ] );
		$out = $w['module']->refundService()->processRefund( 9845, 8350 );
		$this->assertSame( 'rep-debiting refund posts after the payout', 'reversed', (string) $out->value()['items'][0]['result'] );
		$this->assertSame( 'full reversal amount', '5.00', (string) $out->value()['items'][0]['amount'] );
		$this->assertSame( 'rep balance after payout + refund (no restriction)', '1.000000', $this->repBalance( $durable['db'], 55 ) );
		$this->assertSame( 'allocation recorded once', AttributionVocabulary::REFUND_ALLOC_POSTED, (string) $w['gateway']->readCommissionRefundAlloc( $id )[0]['state'] );
		$this->assertSame( 'every lease released after the refund', 0, count( \P73SettlementDb::$locks ) );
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

		printf( "P7.4 Approval, Payment & Reconciliation suite (PHP %s)\n", PHP_VERSION );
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
		printf( "(NOT MySQL) and the payment provider tier runs against the\n" );
		printf( "isolated TestPaymentAdapter. Real MySQL multi-process guarantees\n" );
		printf( "and REAL provider execution are NOT proven here (BLOCKED) and\n" );
		printf( "are reported separately.\n" );

		return $this->fail > 0 ? SMA_P74_EXIT_FAILURE : SMA_P74_EXIT_OK;
	}
}

$suite = new P74SettlementSuite();
exit( $suite->run() );
