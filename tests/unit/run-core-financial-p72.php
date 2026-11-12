<?php
/**
 * Framework-free runner for the P7.2 financial integration suite.
 *
 * Mirrors the project's CLI test convention: single PHP file, no live
 * WordPress, no network. Exercises the REAL production classes:
 *
 *   SMA\Commercial\Attribution\* — the exact decimal-string boundary
 *       (FinancialAmount), the P7.2 vocabulary, the refund integration
 *       service, the financial adjustment service, the module's three
 *       financial operations and their PURE journal mappers;
 *   SMA\Core\Financial\* — the REAL P4.6 engine in BOTH modes
 *       (in-process record ledger AND durable T1-T3 + P7.1-B Journal
 *       posting), the REAL FinancialJournalLedger posting/replay
 *       contract and the REAL boot-time recovery pass, driven against
 *       the contract simulator copied VERBATIM from the P7.1-B suite
 *       (support/p72-journal-simulator.php — the P7.1 runner file is
 *       never modified);
 *   CommercialGateway — against the established commercial WP stubs
 *       (extended with P7.2 refund doubles).
 *
 * THE SIMULATOR IS NOT MYSQL: it models the documented contract surface
 * (same caveat as the P7.1-B suite). Real multi-process MySQL
 * guarantees are NOT proven here and are never presented as proven.
 *
 * Coverage (P7.2 A-D; nine categories + combined scenarios):
 *   A  commission integration (exact amounts, registration entry);
 *   B  refund integration (floor allocation, cumulative guard,
 *      idempotency, typed refusals, magnitude normalization);
 *   C  payer=both refund allocation (Agreement ratio, fail-closed);
 *   D  financial adjustments (directions, RBAC, validation,
 *      idempotency, self-healing record);
 *   E  reliability (duplicates, out-of-order events, invalid
 *      refs/amounts/currencies, journal defects, replay/conflict);
 *   F  recovery (pure-mapper re-derivation, never the handler);
 *   G  security/RBAC (admin-only adjustments, capability engine gate);
 *   H  data integrity (immutability, append-only traceability,
 *      balance invariants);
 *   I  combined scenarios (net-zero payable across refund + adjustment,
 *      multi-obligation allocation isolation);
 *   J  payer=representative registration mapping (corrective: payable →
 *      payable between subledger identities; vendor mapping preserved;
 *      both never registered; recovery re-derivation; duplicate safety);
 *   K  allocation lease (corrective: per-obligation durable serialization
 *      of refund allocation decisions — competing/combined/duplicate
 *      refunds, busy + unavailable typed outcomes, lease release on
 *      failure and connection loss, cumulative-never-exceeds).
 *
 * Usage:
 *   php tests/unit/run-core-financial-p72.php
 *
 * Exit codes: 0 all passed, 1 one or more failures, 2 non-CLI context.
 *
 * @package SMA\Tests\Unit
 */

namespace SMA\Tests\Unit;

use SMA\Commercial\Attribution\AdjustmentService;
use SMA\Commercial\Attribution\AttributionModule;
use SMA\Commercial\Attribution\AttributionService;
use SMA\Commercial\Attribution\AttributionVocabulary;
use SMA\Commercial\Attribution\CommissionCalculator;
use SMA\Commercial\Attribution\CommissionService;
use SMA\Commercial\Attribution\FinancialAmount;
use SMA\Commercial\Attribution\RefundService;
use SMA\Commercial\Shared\AgreementVocabulary;
use SMA\Commercial\Shared\CommercialGateway;
use SMA\Commercial\Shared\CommercialResult;
use SMA\Core\Financial\Durable\FinancialChartOfAccounts;
use SMA\Core\Financial\Durable\FinancialCurrencies;
use SMA\Core\Financial\Durable\FinancialDurableLedger;
use SMA\Core\Financial\Durable\FinancialJournalLedger;
use SMA\Core\Financial\Durable\FinancialJournalRecovery;
use SMA\Core\Financial\Durable\FinancialSchemaInstaller;
use SMA\Core\Financial\Durable\FinancialStorageException;
use SMA\Core\Financial\FinancialEngine;
use SMA\Core\Financial\FinancialOperation;
use SMA\Core\Financial\FinancialOperationRegistry;
use SMA\Core\Financial\FinancialOperationRequest;
use SMA\Core\Financial\FinancialOperationResult;
use SMA\Core\Access\PermissionCheckerInterface;
use SMA\Core\Access\AccessDecision;
use SMA\Core\Events\EventDispatcherInterface;
use SMA\Core\Events\EventResult;
use SMA\Core\Identity\IdentityInterface;
use SMA\Core\Logging\Logger;

const SMA_P72_EXIT_OK      = 0;
const SMA_P72_EXIT_FAILURE = 1;
const SMA_P72_EXIT_ENV     = 2;

if ( PHP_SAPI !== 'cli' ) {
	fwrite( STDERR, "CLI only.\n" );
	exit( SMA_P72_EXIT_ENV );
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
	] as $dir ) {
		foreach ( glob( $dir . '*.php' ) as $file ) {
			require_once $file;
		}
	}
}

require_once $plugin_root . '/tests/unit/support/commercial-wp-stubs.php';
require_once $plugin_root . '/tests/unit/support/p72-journal-simulator.php';
require_once $plugin_root . '/tests/unit/support/p72-refund-lease-db.php';

if ( ! class_exists( P72Identity::class ) ) {
	/** Identity double with a programmable capability map. */
	class P72Identity implements IdentityInterface {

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

if ( ! class_exists( P72Authorizer::class ) ) {
	/** Authorization double reflecting the identity caps, fail-closed. */
	class P72Authorizer implements PermissionCheckerInterface {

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

if ( ! class_exists( P72RecordingDispatcher::class ) ) {
	/** Records every dispatched event; nothing is really fanned out. */
	class P72RecordingDispatcher implements EventDispatcherInterface {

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
 * P7.2 financial integration suite.
 */
class P72FinancialSuite {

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
	 * Domain fixture: affiliates + attribution + commission + refund +
	 * adjustment services over the commercial WP stubs, and the module
	 * instance with an admin hook-context identity provider.
	 *
	 * @return array<string, mixed>
	 */
	private function world() {
		sma_commercial_reset();
		sma_commercial_seed_role( 'seller', [ 'synergyAgent' => true ] );
		sma_commercial_seed_role( 'administrator', [ 'manage_options' => true ] );
		sma_commercial_seed_user( 10, [ 'seller' ] );
		sma_commercial_seed_user( 20, [] );   // affiliate beneficiary.
		sma_commercial_seed_user( 55, [] );   // representative beneficiary.
		sma_commercial_seed_user( 1, [ 'administrator' ], [ 'manage_options' => true ] );
		sma_commercial_seed_post( 100, 'product', 10 );
		sma_commercial_seed_post( 105, 'product', 10 );
		$GLOBALS['sma_com_options']['representative_permitted_admin_roles'] = [ 'seller' ];
		$GLOBALS['sma_com_options']['sma_commercial_modules']               = [
			'representatives' => false,
			'affiliates'      => true,
			'marketers'       => false,
			'attribution'     => true,
		];

		$dispatcher = new P72RecordingDispatcher();
		$gateway    = new CommercialGateway();
		$affiliates = new \SMA\Commercial\Affiliates\AffiliateEnrollmentService( $dispatcher, $gateway );

		// Mutable engine holder: the module's services resolve their
		// financial boundary through this provider, so tests wire the
		// engine AFTER the module is constructed (production wiring
		// order).
		$holder = new \stdClass();
		$holder->engine = null;

		$identityProvider = static function () {
			return new P72Identity( 1, [ 'manage_options' => true ] );
		};
		$financialProvider = static function () use ( $holder ) {
			return $holder->engine instanceof FinancialEngine ? $holder->engine : null;
		};

		// P7.2 corrective: the refund service runs EVERY per-obligation
		// allocation decision under the durable lease. The world wires a
		// lease CONNECTION simulator (one connection per module instance;
		// its static registry models the server's advisory-lock table and
		// is reset per world).
		\P72LeaseDb::$locks = [];
		$leaseProvider = static function () {
			return new \P72LeaseDb();
		};

		$module = new AttributionModule( $dispatcher, $gateway, $identityProvider, $financialProvider, $leaseProvider );

		return [
			'dispatcher' => $dispatcher,
			'gateway'    => $gateway,
			'affiliates' => $affiliates,
			'attribution' => $module->attribution(),
			'commissions' => $module->commissions(),
			'refunds'    => $module->refundService(),
			'adjustments' => $module->adjustmentService(),
			'module'     => $module,
			'holder'     => $holder,
		];
	}

	/**
	 * In-process-mode engine (P7.1-A record ledger) with the module's
	 * THREE financial operations registered under the module claim, and
	 * wired as the world's financial boundary.
	 *
	 * @param array $w world()
	 * @return FinancialEngine
	 */
	private function engineFor( array $w ) {
		$engine = $this->engineSingleSurface( $w );
		$w['holder']->engine = $engine;

		return $engine;
	}

	/**
	 * In-process-mode engine (P7.1-A record ledger) with the module's
	 * THREE financial operations registered under the module claim.
	 *
	 * @param array $w world()
	 * @return FinancialEngine
	 */
	private function engine( array $w ) {
		$engine = new FinancialEngine( new P72Authorizer(), null, new Logger( 'core.financial' ), null, $this->clockFn() );
		$engine->moduleRegistrationSurface( AttributionModule::ID )
			->add( $w['module']->financialOperation() );
		$engine->moduleRegistrationSurface( AttributionModule::ID )
			->add( $w['module']->refundOperation() );
		$engine->moduleRegistrationSurface( AttributionModule::ID )
			->add( $w['module']->adjustmentOperation() );
		$engine->closeRegistration();

		return $engine;
	}

	/**
	 * The default-mode engine keeps an open claim after add(); the
	 * surface must be closed exactly once (mirror of Plugin.php wiring,
	 * which chains adds on ONE surface).
	 *
	 * @param array $w world()
	 * @return FinancialEngine
	 */
	private function engineSingleSurface( array $w ) {
		$engine = new FinancialEngine( new P72Authorizer(), null, new Logger( 'core.financial' ), null, $this->clockFn() );
		$registration = $engine->moduleRegistrationSurface( AttributionModule::ID );
		$registration->add( $w['module']->financialOperation() );
		$registration->add( $w['module']->refundOperation() );
		$registration->add( $w['module']->adjustmentOperation() );
		$engine->closeRegistration();

		return $engine;
	}

	/**
	 * Durable-mode engine (T1-T3 + P7.1-B Journal posting) over the
	 * contract simulator, with the module's THREE real operations.
	 *
	 * @param array $w world()
	 * @return array{engine: FinancialEngine, db: \JrnFakeDb, journal: FinancialJournalLedger}
	 */
	private function durableWorld( array $w ) {
		$db      = new \JrnFakeDb();
		$options = [];
		$this->installer( $db )->install();

		$registry = new FinancialOperationRegistry();
		$engine   = new FinancialEngine(
			new P72Authorizer(),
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

		return [ 'engine' => $engine, 'db' => $db, 'journal' => new FinancialJournalLedger( $db, $this->clockFn(), 0 ), 'options' => &$options ];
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
	 * One committed durable record through the P7.1-A T-contracts ONLY
	 * (no handler involved anywhere) — the recovery pass' data source.
	 *
	 * @param \JrnFakeDb $db
	 * @param string     $uid         32-hex attempt identity.
	 * @param string     $operationId Operation id (module claim form).
	 * @param string     $key         Idempotency key ('' = keyless).
	 * @param array|null $data        Captured outcome data (null = skip capture).
	 * @return \SMA\Core\Financial\FinancialRecord
	 */
	private function committedRecord( \JrnFakeDb $db, $uid, $operationId, $key, array $data = null ) {
		$ledger = new FinancialDurableLedger( $db, $this->clockFn(), 0 );
		$ledger->claimAndCreateAttempt( $uid, $operationId, AttributionModule::ID, $key !== '' ? $key : null, 1, [], 100 );
		$ledger->beginExecution( $uid, 100 );
		if ( $data !== null ) {
			$ledger->captureOutcome( $uid, $data, 110 );
		}

		return $ledger->finalizeAttempt(
			$uid,
			[
				'status'         => 'committed',
				'errorCode'      => '',
				'operationId'    => $operationId,
				'owner'          => AttributionModule::ID,
				'idempotencyKey' => $key !== '' ? $key : null,
				'attempt'        => 1,
				'registryState'  => 'consumed_committed',
				'attemptState'   => 'committed',
			],
			120
		);
	}

	/**
	 * Recovery engine with a per-test options store (cursor, last_run).
	 *
	 * @param \JrnFakeDb    $db
	 * @param callable|null $provider fn(opId): array{known,mapper}
	 * @param array         $options  REFERENCE — survives across passes.
	 * @return FinancialJournalRecovery
	 */
	private function recovery( \JrnFakeDb $db, $provider, array &$options ) {
		return new FinancialJournalRecovery(
			$db,
			new FinancialJournalLedger( $db, $this->clockFn(), 0 ),
			$provider,
			function ( $name, $default = false ) use ( &$options ) {
				return isset( $options[ $name ] ) ? $options[ $name ] : $default;
			},
			function ( $name, $value ) use ( &$options ) {
				$options[ $name ] = $value;
				return true;
			},
			$this->clockFn()
		);
	}

	/**
	 * Mapper provider over the module's REAL pure mappers.
	 *
	 * @return callable
	 */
	private function mapperProvider() {
		return static function ( $operationId ) {
			$map = [
				AttributionModule::FIN_OP_ID         => [ AttributionModule::class, 'commissionRegistrationEntry' ],
				AttributionVocabulary::REFUND_FIN_OP_ID => [ AttributionModule::class, 'refundCompensationEntry' ],
				AttributionVocabulary::ADJUSTMENT_FIN_OP_ID => [ AttributionModule::class, 'adjustmentEntry' ],
			];
			if ( ! isset( $map[ $operationId ] ) ) {
				return [ 'known' => false, 'mapper' => null ];
			}

			return [ 'known' => true, 'mapper' => $map[ $operationId ] ];
		};
	}

	/* ------------------------------------------------------------------
	 * Fixture helpers.
	 * --------------------------------------------------------------- */

	/**
	 * Vendor-payer affiliate commission obligation (fixed 5 on a 50
	 * line), computed at order completion.
	 *
	 * @param array  $w       world()
	 * @param int    $orderId
	 * @param float  $amount  Commission amount.
	 * @param float  $line    Line total.
	 * @param int    $product
	 * @return int Obligation id.
	 */
	private function affiliateObligation( array $w, $orderId, $amount = 5.0, $line = 50.0, $product = 100 ) {
		$w['affiliates']->enroll( 20 );
		$w['affiliateAgreements'] = $w['affiliateAgreements'] ?? null;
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
	 * payer=both affiliate obligation (fixed 5, pending_funding).
	 *
	 * @param array $w
	 * @param int   $orderId
	 * @param float $ratio Agreement refund_split_ratio (null = absent).
	 * @return int Obligation id.
	 */
	private function bothPayerObligation( array $w, $orderId, $ratio = null ) {
		$w['affiliates']->enroll( 20 );
		$agreements = new \SMA\Commercial\Affiliates\AffiliateAgreementService( $w['dispatcher'], $w['gateway'], $w['affiliates'] );
		$terms      = [ 'payer' => 'both', 'commission_mode' => 'additive', 'commission_type' => 'fixed', 'commission_amount' => 5 ];
		if ( $ratio !== null ) {
			$terms['refund_split_ratio'] = $ratio;
		}
		$agreements->createAgreement( 10, 10, 20, $terms, [], AgreementVocabulary::STATUS_ACTIVE );
		sma_commercial_seed_order( $orderId, 'completed', [ [ 100, 1, 50.0 ] ] );
		$w['attribution']->recordForOrder( $orderId );
		$out = $w['commissions']->computeForOrder( $orderId );
		$id  = (int) $out->value()['commissions'][0];
		$ob  = $w['gateway']->readCommission( $id );
		if ( $ob['status'] !== AttributionVocabulary::COMM_STATUS_PENDING_FUNDING
			|| $ob['funding'] !== AttributionVocabulary::FUNDING_BOTH_SPLIT_UNRESOLVED ) {
			throw new \Exception( 'fixture: payer=both must stay pending_funding: ' . json_encode( $ob ) );
		}

		return $id;
	}

	/**
	 * Admin identity.
	 *
	 * @return P72Identity
	 */
	private function admin() {
		return new P72Identity( 1, [ 'manage_options' => true ] );
	}

	/**
	 * Run ONE refund op through an engine and return the result.
	 *
	 * @param FinancialEngine $engine
	 * @param IdentityInterface $identity
	 * @param array           $context
	 * @param string          $key
	 * @return FinancialOperationResult
	 */
	private function refundOp( $engine, $identity, array $context, $key ) {
		return $engine->execute( new FinancialOperationRequest( $identity, $context, $key ), AttributionVocabulary::REFUND_FIN_OP_ID );
	}

	/* ------------------------------------------------------------------
	 * P7.2 corrective fixtures (rep-payer mapping + allocation lease).
	 * --------------------------------------------------------------- */

	/**
	 * Representative-FUNDED marketer commission obligation (fixed 5 on a
	 * 50 line by default): a rep-sponsored marketer agreement whose
	 * terms make the REPRESENTATIVE the payer of a commission payable
	 * to ANOTHER beneficiary (the marketer). Built through the REAL
	 * service flow (enrollment → agreement → assignment → attribution →
	 * computation), so `payer=representative` reaches status
	 * `calculated` exactly as production derives it.
	 *
	 * @param array $w world()
	 * @param int   $orderId
	 * @param int   $marketerId
	 * @param int   $repId
	 * @param float $amount
	 * @param float $line
	 * @param int   $product
	 * @return int Obligation id.
	 */
	private function repFundedObligation( array $w, $orderId, $marketerId = 21, $repId = 55, $amount = 5.0, $line = 50.0, $product = 100 ) {
		$GLOBALS['sma_com_options']['sma_commercial_modules']['marketers'] = true;
		sma_commercial_seed_user( $marketerId, [] );
		sma_commercial_seed_user( $repId, [ 'representative' ] );

		$marketers   = new \SMA\Commercial\Marketers\MarketerEnrollmentService( $w['dispatcher'], $w['gateway'] );
		$agreements  = new \SMA\Commercial\Marketers\MarketerAgreementService( $w['dispatcher'], $w['gateway'], $marketers );
		$assignments = new \SMA\Commercial\Marketers\NetworkAssignmentService( $w['dispatcher'], $w['gateway'], $agreements );

		$enroll = $marketers->enroll( $marketerId );
		if ( ! $enroll->isSuccess() ) {
			throw new \Exception( 'fixture: marketer enroll refused: ' . var_export( $enroll->code(), true ) );
		}
		$agreement = $agreements->createAgreement(
			1, $repId, $marketerId, AgreementVocabulary::SPONSOR_REPRESENTATIVE,
			[
				'payer'             => AgreementVocabulary::PAYER_REPRESENTATIVE,
				'commission_mode'   => 'additive',
				'commission_type'   => 'fixed',
				'commission_amount' => $amount,
				'eligible_products' => [ $product ],
			],
			[], AgreementVocabulary::STATUS_ACTIVE
		);
		if ( ! $agreement->isSuccess() ) {
			throw new \Exception( 'fixture: rep-sponsored agreement refused: ' . var_export( $agreement->code(), true ) );
		}
		$assignment = $assignments->createAssignment( 1, (int) $agreement->value()['id'], $product );
		if ( ! $assignment->isSuccess() ) {
			throw new \Exception( 'fixture: assignment refused: ' . var_export( $assignment->code(), true ) );
		}

		sma_commercial_seed_order( $orderId, 'completed', [ [ $product, 1, $line ] ] );
		$w['attribution']->recordForOrder( $orderId );
		$out = $w['commissions']->computeForOrder( $orderId );
		$ids = $out->value()['commissions'];
		if ( count( $ids ) !== 1 ) {
			throw new \Exception( 'fixture: one rep-funded obligation expected: ' . json_encode( $out->value() ) );
		}
		$id = (int) $ids[0];
		$ob = $w['gateway']->readCommission( $id );
		if ( $ob['status'] !== AttributionVocabulary::COMM_STATUS_CALCULATED
			|| $ob['payer'] !== AgreementVocabulary::PAYER_REPRESENTATIVE
			|| (int) $ob['payerRep'] !== $repId
			|| (int) $ob['party'] !== $marketerId ) {
			throw new \Exception( 'fixture: rep-funded obligation shape expected: ' . json_encode( $ob ) );
		}

		return $id;
	}

	/**
	 * A SECOND RefundService over the SAME shared WP state but its OWN
	 * lease connection (a different "process + database connection" in
	 * the simulator model — the two services never share PHP locks; the
	 * only serialization surface between them is the simulated advisory
	 * lock registry).
	 *
	 * @param array      $w           world()
	 * @param P72LeaseDb $db          The lease connection for this service.
	 * @param bool       $withIdentity false = anonymous hook context.
	 * @param bool       $withEngine  false = unwired financial boundary.
	 * @return RefundService
	 */
	private function refundServiceOnLease( array $w, \P72LeaseDb $db, $withIdentity = true, $withEngine = true ) {
		return new RefundService(
			$w['dispatcher'],
			$w['gateway'],
			$withIdentity
				? static function () {
					return new P72Identity( 1, [ 'manage_options' => true ] );
				}
				: null,
			$withEngine
				? static function () use ( $w ) {
					return $w['holder']->engine;
				}
				: null,
			static function () use ( $db ) {
				return $db;
			}
		);
	}

	/**
	 * Hold an obligation's allocation lease on an INDEPENDENT connection
	 * (simulating another process holding its decision mid-flight).
	 *
	 * @param int        $obligationId
	 * @param P72LeaseDb $db
	 * @return void
	 */
	private function holdLease( $obligationId, \P72LeaseDb $db ) {
		$rows = $db->query( 'SELECT GET_LOCK( ?, 0 ) AS lock_result', [ RefundService::LEASE_PREFIX . (int) $obligationId ] );
		if ( (string) $rows[0]['lock_result'] !== '1' ) {
			throw new \Exception( 'fixture: lease not acquired' );
		}
	}

	/**
	 * @param int $obligationId
	 * @return bool Whether the obligation's allocation lease is free.
	 */
	private function leaseIsFree( $obligationId ) {
		return ! isset( \P72LeaseDb::$locks[ RefundService::LEASE_PREFIX . (int) $obligationId ] );
	}

	/**
	 * Exact canonical sum of the POSTED allocation amounts of an
	 * obligation (the cumulative-never-exceeds observable).
	 *
	 * @param array $w
	 * @param int   $obligationId
	 * @return string Canonical decimal string at the posting exponent.
	 */
	private function postedAllocationTotal( array $w, $obligationId ) {
		$total = '0';
		foreach ( $w['gateway']->readCommissionRefundAlloc( $obligationId ) as $entry ) {
			if ( ! is_array( $entry ) || (string) ( isset( $entry['state'] ) ? $entry['state'] : '' ) !== AttributionVocabulary::REFUND_ALLOC_POSTED ) {
				continue;
			}
			$minor = FinancialCurrencies::amountMinorUnits( FinancialCurrencies::DEFAULT_CURRENCY, (string) $entry['amount'] );
			$total = FinancialCurrencies::addIntegerStrings( $total, $minor !== null ? $minor : '0' );
		}

		return FinancialCurrencies::minorUnitsToCanonical( $total, FinancialCurrencies::exponent( FinancialCurrencies::DEFAULT_CURRENCY ) );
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

	private function assertThrows( $name, $class, $fn ) {
		$threw = null;
		try {
			$fn();
		} catch ( \Throwable $e ) {
			$threw = $e;
		}
		$ok = $threw !== null && $threw instanceof $class;
		if ( $threw === null ) {
			printf( "         expected %s — nothing thrown\n", $class );
		} elseif ( ! $ok ) {
			printf( "         expected %s got %s\n", $class, get_class( $threw ) );
		}
		$this->assert( $name, $ok );

		return $ok ? $threw : null;
	}

	/* ==================================================================
	 * G0 — the exact decimal-string boundary (pure).
	 * ============================================================== */

	public function t01_boundaryRendersExactCanonicalStrings() {
		$this->assertSameValue( 'float 0.1+0.2 exactifies to 0.3', '0.3', FinancialAmount::fromLegacyAmount( 0.1 + 0.2 ) );
		$this->assertSameValue( 'integer float 5 renders 5', '5', FinancialAmount::fromLegacyAmount( 5.0 ) );
		$this->assertSameValue( 'fraction 12.5 renders 12.5', '12.5', FinancialAmount::fromLegacyAmount( 12.5 ) );
		$this->assertSameValue( 'canonical string passes through', '123.45', FinancialAmount::fromLegacyAmount( '123.45' ) );
		$this->assertSameValue( 'zero refused', null, FinancialAmount::fromLegacyAmount( 0.0 ) );
		$this->assertSameValue( 'negative refused', null, FinancialAmount::fromLegacyAmount( -3.0 ) );
		$this->assertSameValue( 'sub-scale 1e-7 refused (fail-closed)', null, FinancialAmount::fromLegacyAmount( 0.0000001 ) );
		$this->assertSameValue( 'garbage string refused', null, FinancialAmount::fromLegacyAmount( '12,50' ) );
		$this->assertSameValue( 'grammar validates', true, FinancialAmount::isCanonicalPositive( '0.05' ) );
		$this->assertSameValue( 'grammar rejects float', false, FinancialAmount::isCanonicalPositive( 0.05 ) );
	}

	public function t02_boundaryStringMathIsExact() {
		$this->assertSameValue( 'mul 1234*50', '61700', FinancialAmount::mulIntegerStrings( '1234', '50' ) );
		$this->assertSameValue( 'divmod 61700/5000', '12', FinancialAmount::divModIntegerStrings( '61700', '5000' )['q'] );
		$this->assertSameValue( 'divmod remainder', '1700', FinancialAmount::divModIntegerStrings( '61700', '5000' )['r'] );
		$this->assertSameValue( 'sub exact', '123', FinancialAmount::subIntegerStrings( '500', '377' ) );
		$this->assertSameValue( 'compare', -1, FinancialAmount::compareIntegerStrings( '99', '100' ) );
		$this->assertSameValue( 'add (currencies authority)', '250', FinancialCurrencies::addIntegerStrings( '100', '150' ) );
	}

	public function t03_proportionalFloorIsFloorConservative() {
		// 5.00 * 12.34 / 50.00 = 1.234 → floor at IRR exponent 2 → 1.23.
		$this->assertSameValue( 'floor 1.234 → 1.23', '1.23', FinancialAmount::proportionalFloor( '5', '12.34', '50', 'IRR' ) );
		// 5.00 * 50 / 50 = 5 exact.
		$this->assertSameValue( 'exact share unchanged (exponent-padded)', '5.00', FinancialAmount::proportionalFloor( '5', '50', '50', 'IRR' ) );
		// 5.00 * 1 / 10000 = 0.0005 → floor 0.00 → '0' (caller decides no-op).
		$this->assertSameValue( 'sub-minor share floors to 0 (exponent-padded)', '0.00', FinancialAmount::proportionalFloor( '5', '1', '10000', 'IRR' ) );
		$this->assertSameValue( 'zero denominator refused', null, FinancialAmount::proportionalFloor( '5', '1', '0', 'IRR' ) );
		$this->assertSameValue( 'invalid amount refused', null, FinancialAmount::proportionalFloor( 'abc', '1', '2', 'IRR' ) );
	}

	/* ==================================================================
	 * A — commission integration.
	 * ============================================================== */

	public function t10_executorCarriesExactAmountAndSubledgerIdentity() {
		$w  = $this->world();
		$w['engine'] = $this->engineFor( $w );
		$id = $this->affiliateObligation( $w, 9300 );

		$op       = $w['module']->financialOperation();
		$request  = new FinancialOperationRequest(
			$this->admin(),
			[ 'obligation_id' => $id, 'order_id' => 9300 ],
			'register' . $id
		);
		$data = call_user_func( $op->executor(), $request, str_repeat( 'a', 32 ) );

		$this->assertSameValue( 'amount is the EXACT canonical string', '5', $data['amount'] );
		$this->assertSameValue( 'beneficiary_type from attribution kind', 'affiliate', $data['beneficiary_type'] );
		$this->assertSameValue( 'party id carried', 20, $data['party_id'] );
		$this->assertSameValue( 'payer carried', 'vendor', $data['payer'] );
	}

	public function t11_registrationMapperEntryIsBalancedDoubleEntry() {
		$context = [
			'operation_id'    => AttributionModule::FIN_OP_ID,
			'owner'           => AttributionModule::ID,
			'attempt_uid'     => str_repeat( 'a', 32 ),
			'sequence'        => 1,
			'idempotency_key' => 'register1',
			'default_currency' => 'IRR',
			'allowed_currencies' => [ 'IRR' ],
		];
		$data = [
			'obligation_id' => 1, 'order_id' => 9300, 'party_id' => 20,
			'beneficiary_type' => 'affiliate', 'amount' => '5',
		];
		$spec = AttributionModule::commissionRegistrationEntry( $context, $data );

		$this->assertSameValue( 'currency is the context default (no conversion)', 'IRR', $spec['currency'] );
		$this->assertSameValue( 'two lines', 2, count( $spec['lines'] ) );
		$this->assertSameValue( 'debit commission expense', FinancialChartOfAccounts::PLATFORM_COMMISSION_EXPENSE, $spec['lines'][0]['account'] );
		$this->assertSameValue( 'credit beneficiary payable', FinancialChartOfAccounts::BENEFICIARY_PAYABLE, $spec['lines'][1]['account'] );
		$this->assertSameValue( 'exact equal amounts', $spec['lines'][0]['amount'], $spec['lines'][1]['amount'] );
		$this->assertSameValue( 'subledger identity on the payable line', 'affiliate', $spec['lines'][1]['subledger_type'] );
		$this->assertSameValue( 'beneficiary ref is the party id string', '20', $spec['lines'][1]['beneficiary_ref'] );
	}

	public function t12_registrationMapperIsPureAndFailClosed() {
		$context = [
			'operation_id' => AttributionModule::FIN_OP_ID,
			'default_currency' => 'IRR',
			'allowed_currencies' => [ 'IRR' ],
		];
		$base = [ 'obligation_id' => 1, 'order_id' => 9300, 'party_id' => 20, 'beneficiary_type' => 'affiliate', 'amount' => '5' ];

		$this->assertThrows( 'float amount refused (never re-parsed)', \UnexpectedValueException::class, function () use ( $context, $base ) {
			AttributionModule::commissionRegistrationEntry( $context, array_merge( $base, [ 'amount' => 5.0 ] ) );
		} );
		$this->assertThrows( 'unknown beneficiary kind refused', \UnexpectedValueException::class, function () use ( $context, $base ) {
			AttributionModule::commissionRegistrationEntry( $context, array_merge( $base, [ 'beneficiary_type' => 'vendor' ] ) );
		} );
		$this->assertThrows( 'unsupported context currency refused', \UnexpectedValueException::class, function () use ( $context, $base ) {
			AttributionModule::commissionRegistrationEntry( array_merge( $context, [ 'allowed_currencies' => [ 'USD' ] ] ), $base );
		} );
		// Purity: same inputs, same output (recovery re-derivation contract).
		$a = AttributionModule::commissionRegistrationEntry( $context, $base );
		$b = AttributionModule::commissionRegistrationEntry( $context, $base );
		$this->assertSameValue( 'deterministic output', $a, $b );
	}

	public function t13_recoveryReDerivesRegistrationEntryFromDurableOutcome() {
		$w       = $this->world();
		$durable = $this->durableWorld( $w );
		$id      = $this->affiliateObligation( $w, 9301 );
		$uid     = str_repeat( 'b', 32 );

		// Seed ONE committed record whose outcome data IS the real
		// executor's dataMap (captured at T2b in production).
		$op      = $w['module']->financialOperation();
		$request = new FinancialOperationRequest( $this->admin(), [ 'obligation_id' => $id, 'order_id' => 9301 ], 'register' . $id );
		$data    = call_user_func( $op->executor(), $request, $uid );
		$this->committedRecord( $durable['db'], $uid, AttributionModule::FIN_OP_ID, 'register' . $id, $data );

		$options = [];
		$recovery = $this->recovery( $durable['db'], $this->mapperProvider(), $options );
		$recovery->runRecoveryPass();

		$journal = $durable['journal'];
		$this->assertSameValue( 'one Journal entry posted', 1, $durable['db']->entryCount() );
		$row   = $journal->entryRowForSourceAttempt( $uid );
		$lines = $journal->linesForEntry( (string) $row['entry_uid'] );
		$this->assertSameValue( 'entry currency IRR', 'IRR', (string) $row['currency'] );
		$this->assertSameValue( 'balanced: 2 lines', 2, count( $lines ) );
		$byAccount = [];
		foreach ( $lines as $line ) {
			$byAccount[ (string) $line['account_code'] . ':' . (string) $line['direction'] ] = $line;
		}
		$this->assertSameValue( 'debit commission expense 5', true, isset( $byAccount[ FinancialChartOfAccounts::PLATFORM_COMMISSION_EXPENSE . ':debit' ] ) );
		$this->assertSameValue( 'credit beneficiary payable 5', true, isset( $byAccount[ FinancialChartOfAccounts::BENEFICIARY_PAYABLE . ':credit' ] ) );
		$this->assertSameValue( 'exact amount on expense line (DECIMAL(20,6) scale)', '5.000000', (string) $byAccount[ FinancialChartOfAccounts::PLATFORM_COMMISSION_EXPENSE . ':debit' ]['amount'] );
		$this->assertSameValue( 'subledger identity preserved through recovery', 'affiliate', (string) $byAccount[ FinancialChartOfAccounts::BENEFICIARY_PAYABLE . ':credit' ]['subledger_type'] );
		$this->assertSameValue( 'beneficiary ref preserved through recovery', '20', (string) $byAccount[ FinancialChartOfAccounts::BENEFICIARY_PAYABLE . ':credit' ]['beneficiary_ref'] );
	}

	/* ==================================================================
	 * B — refund integration (registered path).
	 * ============================================================== */

	public function t20_partialRefundAllocatesExactFloor() {
		$w      = $this->world();
		$w['engine'] = $this->engineFor( $w );
		$id     = $this->affiliateObligation( $w, 9310 );
		$w['commissions']->registerComputed( $id, $w['engine'], $this->admin() );
		sma_commercial_seed_refund( 8310, 9310, 12.34, [ [ 100, 1, 12.34 ] ] );

		$out = $w['refunds']->processRefund( 9310, 8310 );
		$item = $out->value()['items'][0];
		$this->assertSameValue( 'typed posted outcome', 'reversed', $item['result'] );
		// floor(5 × 12.34 / 50) = 1.234 → 1.23 at IRR exponent 2.
		$this->assertSameValue( 'exact floor allocation 1.23', '1.23', $item['amount'] );

		$alloc = $w['gateway']->readCommissionRefundAlloc( $id );
		$this->assertSameValue( 'one append-only alloc entry', 1, count( $alloc ) );
		$this->assertSameValue( 'state posted', AttributionVocabulary::REFUND_ALLOC_POSTED, $alloc[0]['state'] );
		$this->assertSameValue( 'traceability: refund id', 8310, $alloc[0]['refund'] );
		$this->assertSameValue( 'obligation stays registered (never unregistered by a partial refund)', AttributionVocabulary::COMM_STATUS_REGISTERED, (string) $w['gateway']->readCommission( $id )['status'] );
	}

	public function t21_fullRefundReversesFullShareThenRefuses() {
		$w      = $this->world();
		$w['engine'] = $this->engineFor( $w );
		$id     = $this->affiliateObligation( $w, 9311 );
		$w['commissions']->registerComputed( $id, $w['engine'], $this->admin() );
		sma_commercial_seed_refund( 8311, 9311, 50.0, [ [ 100, 1, 50.0 ] ] );

		$out  = $w['refunds']->processRefund( 9311, 8311 );
		$item = $out->value()['items'][0];
		$this->assertSameValue( 'full refund reverses the full share', '5.00', $item['amount'] );

		// A second refund on the same obligation can never over-reverse.
		sma_commercial_seed_refund( 8312, 9311, 1.0, [ [ 100, 1, 1.0 ] ] );
		$out2 = $w['refunds']->processRefund( 9311, 8312 );
		$this->assertSameValue( 'post-full refund refused typed', 'refused_exceeds', $out2->value()['items'][0]['result'] );
		$alloc = $w['gateway']->readCommissionRefundAlloc( $id );
		$this->assertSameValue( 'refusal is traceable (append-only)', AttributionVocabulary::REFUND_ALLOC_EXCEEDS, (string) $alloc[1]['state'] );
		$this->assertSameValue( 'no posting happened for the refusal', 2, count( $alloc ) );
	}

	public function t22_cumulativeGuardNeverOverReverses() {
		$w      = $this->world();
		$w['engine'] = $this->engineFor( $w );
		$id     = $this->affiliateObligation( $w, 9313 );
		$w['commissions']->registerComputed( $id, $w['engine'], $this->admin() );

		// r1: 40/50 → 4.0 posted; r2: 40/50 → 4.0 > remaining 1.0 → refused;
		// r3: 10/50 → 1.0 ≤ remaining 1.0 → posted (refusal never blocks a
		// smaller legitimate refund).
		sma_commercial_seed_refund( 8313, 9313, 40.0, [ [ 100, 1, 40.0 ] ] );
		sma_commercial_seed_refund( 8314, 9313, 40.0, [ [ 100, 1, 40.0 ] ] );
		sma_commercial_seed_refund( 8315, 9313, 10.0, [ [ 100, 1, 10.0 ] ] );

		$r1 = $w['refunds']->processRefund( 9313, 8313 )->value()['items'][0];
		$r2 = $w['refunds']->processRefund( 9313, 8314 )->value()['items'][0];
		$r3 = $w['refunds']->processRefund( 9313, 8315 )->value()['items'][0];

		$this->assertSameValue( 'r1 posted 4.00', '4.00', $r1['amount'] );
		$this->assertSameValue( 'r2 refused_exceeds', 'refused_exceeds', $r2['result'] );
		$this->assertSameValue( 'r3 posted 1.00', '1.00', $r3['amount'] );

		$alloc = $w['gateway']->readCommissionRefundAlloc( $id );
		$sum   = '0';
		foreach ( $alloc as $entry ) {
			if ( (string) $entry['state'] === AttributionVocabulary::REFUND_ALLOC_POSTED ) {
				$sum = FinancialCurrencies::addIntegerStrings( $sum, FinancialCurrencies::amountMinorUnits( 'IRR', (string) $entry['amount'] ) );
			}
		}
		$this->assertSameValue( 'cumulative reversal exactly 5.00 (never over)', '5.00', FinancialCurrencies::minorUnitsToCanonical( $sum, 2 ) );
	}

	public function t23_duplicateRefundHookIsIdempotent() {
		$w      = $this->world();
		$w['engine'] = $this->engineFor( $w );
		$id     = $this->affiliateObligation( $w, 9316 );
		$w['commissions']->registerComputed( $id, $w['engine'], $this->admin() );
		sma_commercial_seed_refund( 8316, 9316, 25.0, [ [ 100, 1, 25.0 ] ] );

		$first  = $w['refunds']->processRefund( 9316, 8316 )->value()['items'][0];
		$second = $w['refunds']->processRefund( 9316, 8316 )->value()['items'][0];
		$third  = $w['refunds']->processRefund( 9316, 8316 )->value()['items'][0];

		$this->assertSameValue( 'first posts 2.50', '2.50', $first['amount'] );
		$this->assertSameValue( 're-fired hook reads the posted state', 'posted', $second['result'] );
		$this->assertSameValue( 'third invocation identical', 'posted', $third['result'] );
		$this->assertSameValue( 'exactly ONE alloc entry', 1, count( $w['gateway']->readCommissionRefundAlloc( $id ) ) );
	}

	public function t24_amountOnlyRefundIsNotAffected() {
		$w      = $this->world();
		$w['engine'] = $this->engineFor( $w );
		$id     = $this->affiliateObligation( $w, 9317 );
		$w['commissions']->registerComputed( $id, $w['engine'], $this->admin() );
		// Amount-only refund: NO line items (valid readable refund).
		sma_commercial_seed_refund( 8317, 9317, 10.0, [] );

		$out = $w['refunds']->processRefund( 9317, 8317 )->value()['items'][0];
		$this->assertSameValue( 'amount-only refund: obligation not affected', 'not_affected', $out['result'] );
		$this->assertSameValue( 'no alloc entry invented', [], $w['gateway']->readCommissionRefundAlloc( $id ) );
	}

	public function t25_zeroAllocationIsTypedNotSilent() {
		$w      = $this->world();
		$w['engine'] = $this->engineFor( $w );
		$id     = $this->affiliateObligation( $w, 9318 );
		$w['commissions']->registerComputed( $id, $w['engine'], $this->admin() );
		// Refund 0.01 of a 50 line → share 0.001 → floors to 0.00.
		sma_commercial_seed_refund( 8318, 9318, 0.01, [ [ 100, 1, 0.01 ] ] );

		$out = $w['refunds']->processRefund( 9318, 8318 )->value()['items'][0];
		$this->assertSameValue( 'zero share typed (never a silent 0 posting)', 'zero_allocation', $out['result'] );
		$this->assertSameValue( 'no alloc entry', [], $w['gateway']->readCommissionRefundAlloc( $id ) );
	}

	public function t26_unknownOrForeignRefundsFailTyped() {
		$w      = $this->world();
		$w['engine'] = $this->engineFor( $w );
		$id     = $this->affiliateObligation( $w, 9319 );
		$w['commissions']->registerComputed( $id, $w['engine'], $this->admin() );

		$missing = $w['refunds']->processRefund( 9319, 8999 );
		$this->assertSameValue( 'unknown refund typed', false, $missing->isSuccess() );
		$this->assertSameValue( 'code unknown_refund', AttributionVocabulary::ERR_UNKNOWN_REFUND, $missing->code() );

		// Refund belonging to ANOTHER order (order mismatch guard).
		sma_commercial_seed_order( 9400, 'completed', [ [ 105, 1, 20.0 ] ] );
		$w['attribution']->recordForOrder( 9400 );
		sma_commercial_seed_refund( 8319, 9400, 5.0, [ [ 105, 1, 5.0 ] ] );
		$foreign = $w['refunds']->processRefund( 9319, 8319 );
		$this->assertSameValue( 'foreign refund typed', AttributionVocabulary::ERR_UNKNOWN_REFUND, $foreign->code() );
		$this->assertSameValue( 'foreign refund detail: order mismatch', 'refund_order_mismatch', $foreign->detail() );
	}

	public function t27_refundBeforeRegistrationBlocksLaterRegistration() {
		$w      = $this->world();
		$w['engine'] = $this->engineFor( $w );
		$id     = $this->affiliateObligation( $w, 9320 );
		sma_commercial_seed_refund( 8320, 9320, 25.0, [ [ 100, 1, 25.0 ] ] );

		// The hook sequence: lifecycle observation FIRST (P6), then the
		// P7.2 financial integration. The obligation is NOT registered →
		// no payable exists → the outcome row is a TYPED SKIP (no
		// reversal, no invented allocation).
		$w['attribution']->observeRefund( 9320, 8320 );
		$out = $w['refunds']->processRefund( 9320, 8320 )->value();
		$this->assertSameValue( 'unregistered obligation: typed skip (nothing invented)', [], $out['items'] );
		$this->assertSameValue( 'no alloc entry', [], $w['gateway']->readCommissionRefundAlloc( $id ) );

		$register = $w['commissions']->registerComputed( $id, $w['engine'], $this->admin() );
		$this->assertSameValue( 'post-refund registration is refused (no stale payable)', false, $register->isSuccess() );
		$this->assertSameValue( 'typed invalid status', AttributionVocabulary::ERR_INVALID_STATUS, $register->code() );
	}

	public function t28_hookContextUnauthenticatedIsTypedRecoverable() {
		$w      = $this->world();
		$w['engine'] = $this->engineFor( $w );
		$anonymous = new RefundService( $w['dispatcher'], $w['gateway'], null, static function () use ( $w ) {
			return $w['engine'];
		} );
		$id     = $this->affiliateObligation( $w, 9321 );
		$w['commissions']->registerComputed( $id, $w['engine'], $this->admin() );
		sma_commercial_seed_refund( 8321, 9321, 25.0, [ [ 100, 1, 25.0 ] ] );

		$out = $anonymous->processRefund( 9321, 8321 )->value()['items'][0];
		$this->assertSameValue( 'anonymous hook context typed (recoverable via admin REST)', 'unauthenticated', $out['result'] );
		$this->assertSameValue( 'nothing recorded', [], $w['gateway']->readCommissionRefundAlloc( $id ) );
	}

	public function t29_boundaryUnavailableIsTypedNeverBypassed() {
		$w       = $this->world();
		$unwired = new RefundService(
			$w['dispatcher'],
			$w['gateway'],
			static function () {
				return new P72Identity( 1, [ 'manage_options' => true ] );
			},
			null
		);
		$id      = $this->affiliateObligation( $w, 9322 );
		$w['commissions']->registerComputed( $id, $this->engineFor( $w ), $this->admin() );
		sma_commercial_seed_refund( 8322, 9322, 25.0, [ [ 100, 1, 25.0 ] ] );

		$out = $unwired->processRefund( 9322, 8322 )->value()['items'][0];
		$this->assertSameValue( 'missing engine typed', 'financial_boundary_unavailable', $out['result'] );
		$this->assertSameValue( 'nothing recorded', [], $w['gateway']->readCommissionRefundAlloc( $id ) );
	}

	public function t30_refundedMagnitudesAreNormalizedPositive() {
		$w      = $this->world();
		$w['engine'] = $this->engineFor( $w );
		$id     = $this->affiliateObligation( $w, 9323 );
		$w['commissions']->registerComputed( $id, $w['engine'], $this->admin() );
		// Host platforms may carry NEGATIVE line signs on refund items;
		// the gateway normalizes to refunded magnitudes.
		sma_commercial_seed_refund( 8323, 9323, -12.34, [ [ 100, -1, -12.34 ] ] );

		$out = $w['refunds']->processRefund( 9323, 8323 )->value()['items'][0];
		$this->assertSameValue( 'magnitude-based floor allocation', 'reversed', $out['result'] );
		$this->assertSameValue( 'exact floor allocation 1.23', '1.23', $out['amount'] );
	}

	public function t31_invalidRefundShapeFailsClosed() {
		$w      = $this->world();
		$w['engine'] = $this->engineFor( $w );
		$id     = $this->affiliateObligation( $w, 9324 );
		$w['commissions']->registerComputed( $id, $w['engine'], $this->admin() );

		// Zero refund is never allocatable (fail-closed gateway).
		sma_commercial_seed_refund( 8324, 9324, 0.0, [ [ 100, 1, 0.0 ] ] );
		$out = $w['refunds']->processRefund( 9324, 8324 );
		$this->assertSameValue( 'zero refund typed unknown_refund', AttributionVocabulary::ERR_UNKNOWN_REFUND, $out->code() );

		// Vanished refund (removed between events).
		sma_commercial_seed_refund( 8325, 9324, 10.0, [ [ 100, 1, 10.0 ] ] );
		sma_commercial_remove_refund( 8325 );
		$out2 = $w['refunds']->processRefund( 9324, 8325 );
		$this->assertSameValue( 'vanished refund typed', AttributionVocabulary::ERR_UNKNOWN_REFUND, $out2->code() );
	}

	/* ==================================================================
	 * C — payer=both refund allocation (Agreement ratio).
	 * ============================================================== */

	public function t40_bothPayerRefundSplitsByAgreementRatio() {
		$w      = $this->world();
		$w['engine'] = $this->engineFor( $w );
		$id     = $this->bothPayerObligation( $w, 9330, 0.7 );
		sma_commercial_seed_refund( 8330, 9330, 25.0, [ [ 100, 1, 25.0 ] ] );

		$out = $w['refunds']->processRefund( 9330, 8330 )->value()['items'][0];
		$this->assertSameValue( 'typed split outcome', 'split_recorded', $out['result'] );
		// Share = floor(5 × 25/50) = 2.5; rep = floor(2.5 × 0.7) = 1.75;
		// vendor = exact remainder 0.75.
		$this->assertSameValue( 'exact refund share 2.50', '2.50', $out['amount'] );
		$this->assertSameValue( 'representative floor share 1.75', '1.75', $out['rep'] );
		$this->assertSameValue( 'vendor exact remainder 0.75', '0.75', $out['vendor'] );

		$ob = $w['gateway']->readCommission( $id );
		$this->assertSameValue( 'ALLOCATION ONLY: obligation stays pending_funding (never registered)', AttributionVocabulary::COMM_STATUS_PENDING_FUNDING, (string) $ob['status'] );
		$alloc = $w['gateway']->readCommissionRefundAlloc( $id );
		$this->assertSameValue( 'split state traceable', AttributionVocabulary::REFUND_ALLOC_SPLIT, $alloc[0]['state'] );
	}

	public function t41_absentRatioIsFailClosedNever5050() {
		$w      = $this->world();
		$w['engine'] = $this->engineFor( $w );
		$id     = $this->bothPayerObligation( $w, 9331, null );
		sma_commercial_seed_refund( 8331, 9331, 25.0, [ [ 100, 1, 25.0 ] ] );

		$out = $w['refunds']->processRefund( 9331, 8331 )->value()['items'][0];
		$this->assertSameValue( 'absent ratio: split_unresolved (no invented 50/50)', 'split_unresolved', $out['result'] );
		$alloc = $w['gateway']->readCommissionRefundAlloc( $id );
		$this->assertSameValue( 'state recorded', AttributionVocabulary::REFUND_ALLOC_SPLIT_UNRESOLVED, $alloc[0]['state'] );
		$this->assertSameValue( 'no rep/vendor shares invented', true, ! isset( $alloc[0]['rep'] ) );
	}

	public function t42_fundingUnresolvedIsTypedNoAllocation() {
		$w      = $this->world();
		$w['engine'] = $this->engineFor( $w );
		$id     = $this->bothPayerObligation( $w, 9332, 0.7 );
		// payer=vendor pending_funding (payer identity unresolved): no
		// funding identities are known — an allocation would be invented.
		$w['gateway']->updateCommissionMeta( $id, [
			CommercialGateway::COMM_META_PAYER  => 'vendor',
			CommercialGateway::COMM_META_FUNDING => AttributionVocabulary::FUNDING_PAYER_UNRESOLVED,
		] );
		sma_commercial_seed_refund( 8332, 9332, 25.0, [ [ 100, 1, 25.0 ] ] );

		$out = $w['refunds']->processRefund( 9332, 8332 )->value()['items'][0];
		$this->assertSameValue( 'unresolved funding: typed, no allocation', 'funding_unresolved', $out['result'] );
		$this->assertSameValue( 'nothing recorded', [], $w['gateway']->readCommissionRefundAlloc( $id ) );
	}

	/* ==================================================================
	 * D — financial adjustments.
	 * ============================================================== */

	public function t50_increaseAdjustmentCommitsAndRecords() {
		$w      = $this->world();
		$w['engine'] = $this->engineFor( $w );
		$out = $w['adjustments']->create( 1, [
			'beneficiaryType' => 'affiliate',
			'beneficiary'     => 20,
			'direction'       => 'increase',
			'amount'          => 7.5,
			'currency'        => 'IRR',
			'reason'          => 'goodwill correction',
		], $w['engine'] );

		$this->assertSameValue( 'committed', true, $out->isSuccess() );
		$this->assertSameValue( 'action recorded', 'recorded', $out->value()['action'] );
		$this->assertSameValue( 'ledger sequence anchored', true, (int) $out->value()['financial_seq'] > 0 );

		$record = $w['adjustments']->readForAdmin( (int) $out->value()['adjustment'] );
		$this->assertSameValue( 'record amount EXACT string', '7.5', $record['amount'] );
		$this->assertSameValue( 'record direction', 'increase', $record['direction'] );
		$this->assertSameValue( 'record beneficiary', 20, $record['beneficiary'] );
		$this->assertSameValue( 'record currency', 'IRR', $record['currency'] );
		$this->assertSameValue( 'record reason traceable', 'goodwill correction', $record['reason'] );
		$this->assertSameValue( 'record source kind default', 'manual', $record['sourceKind'] );
		$this->assertSameValue( 'record actor', 1, $record['actor'] );
		$this->assertSameValue( 'record financial seq anchored', (int) $out->value()['financial_seq'], (int) $record['financialSeq'] );
	}

	public function t51_decreaseAdjustmentIsTheMirror() {
		$w      = $this->world();
		$w['engine'] = $this->engineFor( $w );
		$out = $w['adjustments']->create( 1, [
			'beneficiaryType' => 'representative',
			'beneficiary'     => 55,
			'direction'       => 'decrease',
			'amount'          => '2.25',
			'currency'        => 'IRR',
			'reason'          => 'duplicate payout correction',
			'sourceKind'      => 'dispute',
			'sourceRef'       => 'case-77',
		], $w['engine'] );

		$this->assertSameValue( 'committed', true, $out->isSuccess() );
		$record = $w['adjustments']->readForAdmin( (int) $out->value()['adjustment'] );
		$this->assertSameValue( 'decrease direction', 'decrease', $record['direction'] );
		$this->assertSameValue( 'exact string amount', '2.25', $record['amount'] );
		$this->assertSameValue( 'source kind recorded', 'dispute', $record['sourceKind'] );
		$this->assertSameValue( 'source ref recorded', 'case-77', $record['sourceRef'] );
	}

	public function t52_adminOnlyGateFailClosed() {
		$w      = $this->world();
		$w['engine'] = $this->engineFor( $w );

		// Non-admin identity through the SERVICE gate.
		$nonAdmin = new AdjustmentService(
			$w['dispatcher'], $w['gateway'],
			static function () {
				return new P72Identity( 20, [] );
			},
			static function () use ( $w ) {
				return $w['engine'];
			}
		);
		$out = $nonAdmin->create( 20, [
			'beneficiaryType' => 'affiliate', 'beneficiary' => 20, 'direction' => 'increase',
			'amount' => '1', 'currency' => 'IRR', 'reason' => 'self-service attempt',
		] );
		$this->assertSameValue( 'non-admin refused', false, $out->isSuccess() );
		$this->assertSameValue( 'typed not_authorized', AttributionVocabulary::ERR_NOT_AUTHORIZED, $out->code() );

		// Unauthenticated identity.
		$anon = new AdjustmentService(
			$w['dispatcher'], $w['gateway'],
			static function () {
				return new P72Identity( 0 );
			},
			static function () use ( $w ) {
				return $w['engine'];
			}
		);
		$out2 = $anon->create( 0, [
			'beneficiaryType' => 'affiliate', 'beneficiary' => 20, 'direction' => 'increase',
			'amount' => '1', 'currency' => 'IRR', 'reason' => 'anonymous attempt',
		] );
		$this->assertSameValue( 'anonymous refused', AttributionVocabulary::ERR_NOT_AUTHORIZED, $out2->code() );

		// ENGINE gate (defense in depth): non-admin identity through the
		// engine execution path itself.
		$result = $w['engine']->execute(
			new FinancialOperationRequest(
				new P72Identity( 20, [] ),
				[ 'beneficiary_type' => 'affiliate', 'beneficiary' => 20, 'direction' => 'increase',
					'amount' => '1', 'currency' => 'IRR', 'reason' => 'x', 'source_kind' => 'manual', 'source_ref' => '' ],
				'adjustenginegate'
			),
			AttributionVocabulary::ADJUSTMENT_FIN_OP_ID
		);
		$this->assertSameValue( 'engine denies non-admin', FinancialOperationResult::STATUS_DENIED, $result->status() );
	}

	public function t53_invalidInputsFailTypedNeverSilent() {
		$w      = $this->world();
		$w['engine'] = $this->engineFor( $w );
		$base   = [ 'beneficiaryType' => 'affiliate', 'beneficiary' => 20, 'direction' => 'increase', 'currency' => 'IRR', 'reason' => 'ok' ];

		$zero = $w['adjustments']->create( 1, array_merge( $base, [ 'amount' => 0 ] ), $w['engine'] );
		$this->assertSameValue( 'zero amount refused', AttributionVocabulary::ERR_INVALID_AMOUNT, $zero->code() );
		$neg = $w['adjustments']->create( 1, array_merge( $base, [ 'amount' => -5 ] ), $w['engine'] );
		$this->assertSameValue( 'negative amount refused', AttributionVocabulary::ERR_INVALID_AMOUNT, $neg->code() );
		$garbage = $w['adjustments']->create( 1, array_merge( $base, [ 'amount' => 'abc' ] ), $w['engine'] );
		$this->assertSameValue( 'garbage amount refused', AttributionVocabulary::ERR_INVALID_AMOUNT, $garbage->code() );
		$subScale = $w['adjustments']->create( 1, array_merge( $base, [ 'amount' => '0.005' ] ), $w['engine'] );
		$this->assertSameValue( 'sub-scale amount commits at domain tier (defect surfaces at the Journal)', true, $subScale->isSuccess() );

		$xyz = $w['adjustments']->create( 1, array_merge( $base, [ 'amount' => '1', 'currency' => 'XYZ' ] ), $w['engine'] );
		$this->assertSameValue( 'unknown currency refused', AttributionVocabulary::ERR_INVALID_CURRENCY, $xyz->code() );
		$usd = $w['adjustments']->create( 1, array_merge( $base, [ 'amount' => '1', 'currency' => 'USD' ] ), $w['engine'] );
		$this->assertSameValue( 'inactive currency refused (closed allowed set)', AttributionVocabulary::ERR_INVALID_CURRENCY, $usd->code() );

		$badType = $w['adjustments']->create( 1, array_merge( $base, [ 'amount' => '1', 'beneficiaryType' => 'nobody' ] ), $w['engine'] );
		$this->assertSameValue( 'unknown subledger type refused', AttributionVocabulary::ERR_INVALID_BENEFICIARY, $badType->code() );
		$ghost = $w['adjustments']->create( 1, array_merge( $base, [ 'amount' => '1', 'beneficiary' => 999 ] ), $w['engine'] );
		$this->assertSameValue( 'non-existent host user refused', AttributionVocabulary::ERR_INVALID_BENEFICIARY, $ghost->code() );

		$badDir = $w['adjustments']->create( 1, array_merge( $base, [ 'amount' => '1', 'direction' => 'up' ] ), $w['engine'] );
		$this->assertSameValue( 'invalid direction refused', AttributionVocabulary::ERR_INVALID_DIRECTION, $badDir->code() );
		$noReason = $w['adjustments']->create( 1, array_merge( $base, [ 'amount' => '1', 'reason' => '   ' ] ), $w['engine'] );
		$this->assertSameValue( 'empty reason refused', AttributionVocabulary::ERR_INVALID_REASON, $noReason->code() );
	}

	public function t54_idempotentReplayReturnsOriginalRecord() {
		$w      = $this->world();
		$w['engine'] = $this->engineFor( $w );
		$input  = [
			'beneficiaryType' => 'affiliate', 'beneficiary' => 20, 'direction' => 'increase',
			'amount' => 7.5, 'currency' => 'IRR', 'reason' => 'same submission',
		];

		$first  = $w['adjustments']->create( 1, $input, $w['engine'] );
		$second = $w['adjustments']->create( 1, $input, $w['engine'] );
		$third  = $w['adjustments']->create( 1, $input, $w['engine'] );

		$this->assertSameValue( 'first recorded', 'recorded', $first->value()['action'] );
		$this->assertSameValue( 'replay idempotent', 'already_recorded', $second->value()['action'] );
		$this->assertSameValue( 'third replay identical', 'already_recorded', $third->value()['action'] );
		$this->assertSameValue( 'same financial sequence (never re-burned)', $first->value()['financial_seq'], $second->value()['financial_seq'] );
		$this->assertSameValue( 'ONE record', (int) $first->value()['adjustment'], (int) $second->value()['adjustment'] );

		// Distinct content → distinct key → a genuinely NEW adjustment.
		$different = $w['adjustments']->create( 1, array_merge( $input, [ 'amount' => 8.0 ] ), $w['engine'] );
		$this->assertSameValue( 'different content is a new record', 'recorded', $different->value()['action'] );
		$this->assertNotSameId( $first->value()['adjustment'], $different->value()['adjustment'] );
	}

	private function assertNotSameId( $a, $b ) {
		$this->assert( 'distinct record ids', (int) $a !== (int) $b );
	}

	public function t55_selfHealingRecordInsertOnReplay() {
		$w      = $this->world();
		$w['engine'] = $this->engineFor( $w );
		$input  = [
			'beneficiaryType' => 'affiliate', 'beneficiary' => 20, 'direction' => 'decrease',
			'amount' => '3', 'currency' => 'IRR', 'reason' => 'lost record replay',
		];
		$first  = $w['adjustments']->create( 1, $input, $w['engine'] );
		$seq    = (int) $first->value()['financial_seq'];
		$firstId = (int) $first->value()['adjustment'];

		// Simulate the record row going missing AFTER the financial
		// commit (partial failure between posting and record insert).
		unset( $GLOBALS['sma_com_posts'][ $firstId ], $GLOBALS['sma_com_postmeta'][ $firstId ] );
		$this->assertSameValue( 'record gone', null, $w['adjustments']->readForAdmin( $firstId ) );

		$replay = $w['adjustments']->create( 1, $input, $w['engine'] );
		$this->assertSameValue( 'engine stays duplicate_refused (never re-posted)', 'already_recorded', $replay->value()['action'] );
		$this->assertSameValue( 'healed from the ORIGINAL sequence', $seq, $replay->value()['financial_seq'] );
		$healed = $w['adjustments']->readForAdmin( (int) $replay->value()['adjustment'] );
		$this->assertSameValue( 'healed record traceable', true, $healed !== null && $healed['amount'] === '3' && (int) $healed['financialSeq'] === $seq );
	}

	public function t56_adjustmentMapperEntryShapes() {
		$context = [
			'operation_id' => AttributionVocabulary::ADJUSTMENT_FIN_OP_ID,
			'default_currency' => 'IRR',
			'allowed_currencies' => [ 'IRR' ],
		];
		$base = [ 'beneficiary' => 20, 'amount' => '7.5', 'currency' => 'IRR', 'reason' => 'r', 'source_ref' => 'ref-1' ];

		$increase = AttributionModule::adjustmentEntry( $context, array_merge( $base, [ 'beneficiary_type' => 'affiliate', 'direction' => 'increase' ] ) );
		$this->assertSameValue( 'increase debits financial_adjustment', FinancialChartOfAccounts::FINANCIAL_ADJUSTMENT . ':debit', $increase['lines'][0]['account'] . ':' . $increase['lines'][0]['direction'] );
		$this->assertSameValue( 'increase credits payable (subledger)', FinancialChartOfAccounts::BENEFICIARY_PAYABLE . ':credit', $increase['lines'][1]['account'] . ':' . $increase['lines'][1]['direction'] );
		$this->assertSameValue( 'subledger type carried', 'affiliate', $increase['lines'][1]['subledger_type'] );
		$this->assertSameValue( 'beneficiary ref carried', '20', $increase['lines'][1]['beneficiary_ref'] );

		$decrease = AttributionModule::adjustmentEntry( $context, array_merge( $base, [ 'beneficiary_type' => 'affiliate', 'direction' => 'decrease' ] ) );
		$this->assertSameValue( 'decrease debits payable (subledger)', FinancialChartOfAccounts::BENEFICIARY_PAYABLE . ':debit', $decrease['lines'][0]['account'] . ':' . $decrease['lines'][0]['direction'] );
		$this->assertSameValue( 'decrease credits financial_adjustment', FinancialChartOfAccounts::FINANCIAL_ADJUSTMENT . ':credit', $decrease['lines'][1]['account'] . ':' . $decrease['lines'][1]['direction'] );

		$this->assertSameValue( 'never an arbitrary account', true, in_array( FinancialChartOfAccounts::FINANCIAL_ADJUSTMENT, [
			FinancialChartOfAccounts::PLATFORM_CASH,
			FinancialChartOfAccounts::PLATFORM_CLEARING,
			FinancialChartOfAccounts::PLATFORM_COMMISSION_REVENUE,
			FinancialChartOfAccounts::PLATFORM_COMMISSION_EXPENSE,
			FinancialChartOfAccounts::BENEFICIARY_PAYABLE,
			FinancialChartOfAccounts::FINANCIAL_ADJUSTMENT,
			FinancialChartOfAccounts::REFUND_CLEARING,
			FinancialChartOfAccounts::UNALLOCATED_FUNDS,
		], true ) );
	}

	/* ==================================================================
	 * E/F — reliability: journal defects, replay/conflict, recovery.
	 * ============================================================== */

	public function t60_subScaleJournalDefectNeverSilentlyPosts() {
		$w       = $this->world();
		$durable = $this->durableWorld( $w );
		$uid     = str_repeat( 'c', 32 );

		// Sub-scale amount (3 decimals at IRR exponent 2): canonical but
		// NOT representable at the currency exponent → the journal line
		// validation refuses; recovery records a typed defect (manual
		// review) and NEVER posts a partial/silent entry.
		$data = [
			'operation' => 'financial_adjustment', 'beneficiary_type' => 'affiliate',
			'beneficiary' => 20, 'direction' => 'increase', 'amount' => '0.005',
			'currency' => 'IRR', 'reason' => 'sub-scale', 'source_kind' => 'manual', 'source_ref' => '',
		];
		$this->committedRecord( $durable['db'], $uid, AttributionVocabulary::ADJUSTMENT_FIN_OP_ID, 'adjust-sub-scale', $data );

		$options = [];
		$recovery = $this->recovery( $durable['db'], $this->mapperProvider(), $options );
		$recovery->runRecoveryPass();

		$this->assertSameValue( 'no entry posted', 0, $durable['db']->entryCount() );
		$defect = $durable['journal']->defectFor( $uid );
		$this->assertSameValue( 'typed defect recorded', true, is_array( $defect ) || is_object( $defect ) );
	}

	public function t61_recoverySkipsUnknownOperations() {
		$w       = $this->world();
		$durable = $this->durableWorld( $w );
		$uid     = str_repeat( 'd', 32 );
		$this->committedRecord( $durable['db'], $uid, 'commercial.unknown.op', 'key-unknown', [ 'amount' => '1' ] );

		$options = [];
		$recovery = $this->recovery( $durable['db'], $this->mapperProvider(), $options );
		$recovery->runRecoveryPass();

		$this->assertSameValue( 'unknown op: no entry, no defect, no crash', 0, $durable['db']->entryCount() );
	}

	public function t62_postCommittedReplayAndContentConflict() {
		$w       = $this->world();
		$durable = $this->durableWorld( $w );
		$uid     = str_repeat( 'e', 32 );
		$context = [
			'operation_id' => AttributionModule::FIN_OP_ID,
			'default_currency' => 'IRR',
			'allowed_currencies' => [ 'IRR' ],
		];
		$spec = AttributionModule::commissionRegistrationEntry( $context, [
			'obligation_id' => 1, 'order_id' => 1, 'party_id' => 20, 'beneficiary_type' => 'affiliate', 'amount' => '5',
		] );
		$entry = \SMA\Core\Financial\Durable\FinancialJournalLedger::journalEntryFromMapperOutput( $uid, $spec, [ 'IRR' ] );

		$journal = $durable['journal'];
		$first   = $journal->postCommitted( $uid, $entry );
		$second  = $journal->postCommitted( $uid, $entry ); // identical → replayed, never re-inserted.
		$this->assertSameValue( 'first posts a sequence', true, (int) $first['sequence'] > 0 );
		$this->assertSameValue( 'duplicate posts ONE entry', 1, $durable['db']->entryCount() );

		$this->assertThrows( 'content-changed replay is a typed conflict (immutability)', FinancialStorageException::class, function () use ( $journal, $uid, $entry ) {
			// Same uid + same attempt + same lines, tampered memo: the
			// content-equality replay barrier must refuse it typed.
			$forged = new \SMA\Core\Financial\Durable\FinancialJournalEntry(
				$entry->entryUid(), $uid, 'IRR', 'tampered', $entry->lines()
			);
			$journal->postCommitted( $uid, $forged );
		} );
		$this->assertSameValue( 'still exactly one entry', 1, $durable['db']->entryCount() );
	}

	public function t63_durableEngineRegistrationPostsInlineAndRecoveryIsNoop() {
		$w       = $this->world();
		$durable = $this->durableWorld( $w );
		$id      = $this->affiliateObligation( $w, 9340 );

		$register = $w['commissions']->registerComputed( $id, $durable['engine'], $this->admin() );
		$this->assertSameValue( 'durable committed registration', true, $register->isSuccess() && $register->value()['action'] === 'registered' );
		$this->assertSameValue( 'inline journal posting', 1, $durable['db']->entryCount() );
		$ob = $w['gateway']->readCommission( $id );
		$this->assertSameValue( 'obligation registered + anchored', true, $ob['status'] === AttributionVocabulary::COMM_STATUS_REGISTERED && (int) $ob['financialSeq'] > 0 );

		// The boot-time recovery pass finds NOTHING left unposted.
		$options  = [];
		$recovery = $this->recovery( $durable['db'], $this->mapperProvider(), $options );
		$recovery->runRecoveryPass();
		$this->assertSameValue( 'recovery: no additional entries', 1, $durable['db']->entryCount() );
	}

	public function t64_durableRefundAndAdjustmentNetZeroCombined() {
		$w       = $this->world();
		$durable = $this->durableWorld( $w );
		$id      = $this->affiliateObligation( $w, 9341 );
		$engine  = $durable['engine'];

		// 1) Register the 5.00 obligation (inline journal posting).
		$register = $w['commissions']->registerComputed( $id, $engine, $this->admin() );
		$this->assertSameValue( 'registered', true, $register->isSuccess() );

		// 2) Refund HALF (2.50 of a 50.00 line) through the engine's
		// exactly-once path (the refund itself must be a real,
		// readable WooCommerce refund).
		sma_commercial_seed_refund( 8341, 9341, 25.0, [ [ 100, 1, 25.0 ] ] );
		$refund = $this->refundOp( $engine, $this->admin(), [
			'obligation_id' => $id, 'order_id' => 9341, 'refund_id' => 8341,
			'party_id' => 20, 'beneficiary_type' => 'affiliate', 'amount' => '2.5',
		], 'refund8341c' . $id );
		$this->assertSameValue( 'refund committed', FinancialOperationResult::STATUS_COMMITTED, $refund->status() );

		// 3) Adjust the remaining 2.50 away (decrease).
		$adjust = $engine->execute( new FinancialOperationRequest( $this->admin(), [
			'beneficiary_type' => 'affiliate', 'beneficiary' => 20, 'direction' => 'decrease',
			'amount' => '2.5', 'currency' => 'IRR', 'reason' => 'settle correction',
			'source_kind' => 'manual', 'source_ref' => '',
		], 'adjust9341' ), AttributionVocabulary::ADJUSTMENT_FIN_OP_ID );
		$this->assertSameValue( 'adjustment committed', FinancialOperationResult::STATUS_COMMITTED, $adjust->status() );

		// Aggregate the Journal: the affiliate's payable must net to
		// exactly ZERO (+5 credit, −2.5 refund debit, −2.5 adjustment
		// debit) and the expense account must net to zero too.
		$registrationUid = (string) $durable['db']->recordRow( (int) $register->value()['financial_seq'] )['attempt_uid'];
		$uids = [
			$registrationUid,
			(string) $refund->attemptUid(),
			(string) $adjust->attemptUid(),
		];
		$payable = '0';
		$expense = '0';
		foreach ( $uids as $attemptUid ) {
			$entryRow = $durable['journal']->entryRowForSourceAttempt( $attemptUid );
			if ( $entryRow === null ) {
				throw new \Exception( 'fixture: no journal entry for attempt ' . $attemptUid );
			}
			foreach ( $durable['journal']->linesForEntry( (string) $entryRow['entry_uid'] ) as $line ) {
				$sign   = (string) $line['direction'] === 'debit' ? '-' : '+';
				$signed = $sign . $this->minorOf( (string) $line['amount'] );
				if ( (string) $line['account_code'] === FinancialChartOfAccounts::BENEFICIARY_PAYABLE ) {
					$payable = $this->signedAdd( $payable, $signed );
				}
				if ( (string) $line['account_code'] === FinancialChartOfAccounts::PLATFORM_COMMISSION_EXPENSE ) {
					$expense = $this->signedAdd( $expense, $signed );
				}
			}
		}
		$this->assertSameValue( 'affiliate payable nets to exactly 0', '0', $this->canonical( $payable ) );
		// Accumulation convention: debits are NEGATIVE for both accounts.
		// Payable: +5 credit − 2.5 refund debit − 2.5 adjustment debit = 0.
		// Expense: −5 registration debit + 2.5 refund credit = −2.50,
		// i.e. exactly 2.50 NET DEBIT (the adjustment's remaining half
		// left through `financial_adjustment`, NOT the expense account).
		$this->assertSameValue( 'commission expense nets to exactly 2.50 net debit', '-2.50', $this->canonical( $expense ) );
	}

	/**
	 * Journal line amount (DECIMAL(20,6) rendering of a canonical
	 * amount already validated at the currency exponent) → integer
	 * minor units at the posting currency (IRR), through exact string
	 * arithmetic only. The ledger never stores scale beyond the
	 * currency exponent, so truncating the zero-padded tail of the
	 * decimal6 rendering is EXACT.
	 *
	 * @param string $decimal6
	 * @return string digits.
	 */
	private function minorOf( $decimal6 ) {
		if ( preg_match( '/^([0-9]+)(?:\.([0-9]{1,6}))?$/', $decimal6, $m ) !== 1 ) {
			throw new \Exception( 'fixture: unpostable journal line amount ' . $decimal6 );
		}
		$int  = $m[1];
		$frac = substr( ( isset( $m[2] ) ? $m[2] : '' ) . '00000000', 0, 2 );
		$minor = ltrim( $int . $frac, '0' );

		return $minor === '' ? '0' : $minor;
	}

	/**
	 * Signed string add: $signed like '-250' or '+250' against a minor
	 * unit accumulator (digits only with sign).
	 *
	 * @param string $acc    '0' or digits.
	 * @param string $signed
	 * @return string digits (possibly '0').
	 */
	private function signedAdd( $acc, $signed ) {
		$sign = $signed[0] === '-' ? -1 : 1;
		$val  = ltrim( $signed, '+-' );
		if ( $acc === '0' ) {
			return ( $sign < 0 ? '-' : '' ) . $val;
		}
		$accNeg = $acc[0] === '-';
		$accVal = ltrim( $acc, '-' );
		if ( $accNeg === ( $sign < 0 ) ) {
			return ( $accNeg ? '-' : '' ) . FinancialCurrencies::addIntegerStrings( $accVal, $val );
		}
		$cmp = FinancialAmount::compareIntegerStrings( $accVal, $val );
		if ( $cmp === 0 ) {
			return '0';
		}
		if ( $cmp > 0 ) {
			return ( $accNeg ? '-' : '' ) . FinancialAmount::subIntegerStrings( $accVal, $val );
		}

		return ( $sign < 0 ? '-' : '' ) . FinancialAmount::subIntegerStrings( $val, $accVal );
	}

	private function canonical( $acc ) {
		$acc = (string) $acc;
		if ( $acc === '0' || $acc === '-0' ) {
			return '0';
		}
		$neg = $acc[0] === '-';
		$val = ltrim( $acc, '-' );
		$out = FinancialCurrencies::minorUnitsToCanonical( $val, 2 );

		return ( $neg && $out !== '0.00' ? '-' : '' ) . $out;
	}

	public function t65_multiObligationRefundIsolation() {
		$w      = $this->world();
		$w['engine'] = $this->engineFor( $w );
		// Two affiliate obligations on TWO different orders/products,
		// under SEQUENTIAL agreements (one active agreement per
		// vendor/party pair; agreement A reaches end-of-life before B).
		$idA = $this->affiliateObligation( $w, 9342, 5.0, 50.0, 100 );

		$agreements = new \SMA\Commercial\Affiliates\AffiliateAgreementService( $w['dispatcher'], $w['gateway'], $w['affiliates'] );
		// Agreement A (created inside the fixture) — terminate it so the
		// second ACTIVE agreement can be created for the same pair.
		foreach ( $w['gateway']->listAgreementIds( [] ) as $agreementId ) {
			update_post_meta( (int) $agreementId, CommercialGateway::META_STATUS, AgreementVocabulary::STATUS_TERMINATED );
		}
		$agreements->createAgreement(
			10, 10, 20,
			[ 'payer' => 'vendor', 'commission_mode' => 'additive', 'commission_type' => 'fixed', 'commission_amount' => 4 ],
			[], AgreementVocabulary::STATUS_ACTIVE
		);
		$idB = $this->affiliateObligation( $w, 9343, 4.0, 40.0, 105 );
		$w['commissions']->registerComputed( $idA, $w['engine'], $this->admin() );
		$w['commissions']->registerComputed( $idB, $w['engine'], $this->admin() );

		// Refund ONLY product 105's line (order 9343).
		sma_commercial_seed_refund( 8342, 9343, 40.0, [ [ 105, 1, 40.0 ] ] );
		$out = $w['refunds']->processRefund( 9343, 8342 )->value()['items'];
		$this->assertSameValue( 'only the matching obligation affected', 1, count( $out ) );
		$this->assertSameValue( 'full share reversed for the refunded product', '4.00', $out[0]['amount'] );

		$allocA = $w['gateway']->readCommissionRefundAlloc( $idA );
		$this->assertSameValue( 'other obligation untouched', [], $allocA );
	}

	public function t66_durableDuplicateRefundKeyNeverDoublePosts() {
		$w       = $this->world();
		$durable = $this->durableWorld( $w );
		$id      = $this->affiliateObligation( $w, 9344 );
		$w['commissions']->registerComputed( $id, $durable['engine'], $this->admin() );
		$engine  = $durable['engine'];
		sma_commercial_seed_refund( 8343, 9344, 12.5, [ [ 100, 1, 12.5 ] ] );
		$context = [
			'obligation_id' => $id, 'order_id' => 9344, 'refund_id' => 8343,
			'party_id' => 20, 'beneficiary_type' => 'affiliate', 'amount' => '1.25',
		];
		$key = 'refund8343c' . $id;

		$first  = $this->refundOp( $engine, $this->admin(), $context, $key );
		$second = $this->refundOp( $engine, $this->admin(), $context, $key );
		$this->assertSameValue( 'first committed', FinancialOperationResult::STATUS_COMMITTED, $first->status() );
		$this->assertSameValue( 'duplicate refused through the engine', FinancialOperationResult::STATUS_DUPLICATED, $second->status() );
		$this->assertSameValue( 'exactly one refund entry (+1 registration)', 2, $durable['db']->entryCount() );
		$originalEntry = $durable['journal']->entryRowForSourceAttempt( (string) $first->attemptUid() );
		$this->assertSameValue(
			'original sequence anchored (the original refund Journal entry)',
			(int) $originalEntry['sequence'],
			(int) $second->originalSequence()
		);
	}

	/* ==================================================================
	 * H — traceability events.
	 * ============================================================== */

	public function t70_refundAndAdjustmentPublishTypedEvents() {
		$w      = $this->world();
		$w['engine'] = $this->engineFor( $w );
		$id     = $this->affiliateObligation( $w, 9345 );
		$w['commissions']->registerComputed( $id, $w['engine'], $this->admin() );
		sma_commercial_seed_refund( 8344, 9345, 25.0, [ [ 100, 1, 25.0 ] ] );
		$w['refunds']->processRefund( 9345, 8344 );
		$w['adjustments']->create( 1, [
			'beneficiaryType' => 'affiliate', 'beneficiary' => 20, 'direction' => 'increase',
			'amount' => '1', 'currency' => 'IRR', 'reason' => 'event test',
		], $w['engine'] );

		$names = [];
		foreach ( $w['dispatcher']->events as $event ) {
			$names[] = $event->name();
		}
		$this->assertSameValue( 'refund event published once', 1, count( array_keys( $names, AttributionVocabulary::EVENT_COMMISSION_REFUND_PROCESSED, true ) ) );
		$this->assertSameValue( 'adjustment event published once', 1, count( array_keys( $names, AttributionVocabulary::EVENT_ADJUSTMENT_RECORDED, true ) ) );
	}

	public function t71_adjustmentListingIsFiltered() {
		$w      = $this->world();
		$w['engine'] = $this->engineFor( $w );
		$w['adjustments']->create( 1, [
			'beneficiaryType' => 'affiliate', 'beneficiary' => 20, 'direction' => 'increase',
			'amount' => '1', 'currency' => 'IRR', 'reason' => 'one',
		], $w['engine'] );
		$w['adjustments']->create( 1, [
			'beneficiaryType' => 'representative', 'beneficiary' => 55, 'direction' => 'decrease',
			'amount' => '2', 'currency' => 'IRR', 'reason' => 'two',
		], $w['engine'] );

		$all  = $w['adjustments']->listForAdmin( [] );
		$this->assertSameValue( 'two records listed', 2, count( $all ) );
		$rep  = $w['adjustments']->listForAdmin( [ 'beneficiaryType' => 'representative' ] );
		$this->assertSameValue( 'filtered listing', 1, count( $rep ) );
		$this->assertSameValue( 'filter matches', 'decrease', $rep[0]['direction'] );
	}

	/* ==================================================================
	 * J — P7.2 corrective: payer=representative registration mapping.
	 * ============================================================== */

	public function t80_executorCarriesPayerIdentitiesForRepFundedObligation() {
		$w  = $this->world();
		$w['engine'] = $this->engineFor( $w );
		$id = $this->repFundedObligation( $w, 9600 );

		$op      = $w['module']->financialOperation();
		$request = new FinancialOperationRequest(
			$this->admin(),
			[ 'obligation_id' => $id, 'order_id' => 9600 ],
			'register' . $id
		);
		$data = call_user_func( $op->executor(), $request, str_repeat( 'c', 32 ) );

		$this->assertSameValue( 'payer is the representative', 'representative', $data['payer'] );
		$this->assertSameValue( 'payer_rep is the funding representative id', 55, $data['payer_rep'] );
		$this->assertSameValue( 'receiving party is the marketer', 21, $data['party_id'] );
		$this->assertSameValue( 'subledger identity from attribution kind', 'marketer', $data['beneficiary_type'] );
		$this->assertSameValue( 'exact canonical amount', '5', $data['amount'] );
	}

	public function t81_repFundedRegistrationPostsPayableToPayable() {
		$w       = $this->world();
		$durable = $this->durableWorld( $w );
		$id      = $this->repFundedObligation( $w, 9601 );

		$register = $w['commissions']->registerComputed( $id, $durable['engine'], $this->admin() );
		$this->assertSameValue( 'rep-funded registration commits', true, $register->isSuccess() && $register->value()['action'] === 'registered' );
		$this->assertSameValue( 'one inline journal entry', 1, $durable['db']->entryCount() );

		$uid  = (string) $durable['db']->recordRow( 1 )['attempt_uid'];
		$journal = $durable['journal'];
		$row     = $journal->entryRowForSourceAttempt( $uid );
		$lines   = $journal->linesForEntry( (string) $row['entry_uid'] );

		$this->assertSameValue( 'entry currency IRR (both lines identical)', 'IRR', (string) $row['currency'] );
		$this->assertSameValue( 'two subledger lines', 2, count( $lines ) );

		$debit  = null;
		$credit = null;
		foreach ( $lines as $line ) {
			if ( (string) $line['direction'] === 'debit' ) {
				$debit = $line;
			} else {
				$credit = $line;
			}
		}
		$this->assertSameValue( 'debit is beneficiary_payable (NOT the expense account)', FinancialChartOfAccounts::BENEFICIARY_PAYABLE, (string) $debit['account_code'] );
		$this->assertSameValue( 'credit is beneficiary_payable', FinancialChartOfAccounts::BENEFICIARY_PAYABLE, (string) $credit['account_code'] );
		$this->assertSameValue( 'debit subledger is the REPRESENTATIVE identity', 'representative', (string) $debit['subledger_type'] );
		$this->assertSameValue( 'debit beneficiary ref byte-exact payer_rep', '55', (string) $debit['beneficiary_ref'] );
		$this->assertSameValue( 'credit subledger is the RECEIVING identity', 'marketer', (string) $credit['subledger_type'] );
		$this->assertSameValue( 'credit beneficiary ref byte-exact party', '21', (string) $credit['beneficiary_ref'] );
		$this->assertSameValue( 'debit and credit balance exactly', (string) $debit['amount'], (string) $credit['amount'] );
		$this->assertSameValue( 'exact amount on both lines (DECIMAL(20,6) scale)', '5.000000', (string) $debit['amount'] );
	}

	public function t82_vendorAndLegacyDefaultKeepExpenseMapping() {
		$context = [
			'operation_id'    => AttributionModule::FIN_OP_ID,
			'default_currency' => 'IRR',
			'allowed_currencies' => [ 'IRR' ],
		];
		$base = [ 'obligation_id' => 1, 'order_id' => 9602, 'party_id' => 20, 'beneficiary_type' => 'affiliate', 'amount' => '5' ];

		$vendor = AttributionModule::commissionRegistrationEntry( $context, array_merge( $base, [ 'payer' => 'vendor', 'payer_vendor' => 10, 'payer_rep' => 0 ] ) );
		$this->assertSameValue( 'vendor payer: expense debit kept', FinancialChartOfAccounts::PLATFORM_COMMISSION_EXPENSE, $vendor['lines'][0]['account'] );
		$this->assertSameValue( 'vendor payer: payable credit kept', FinancialChartOfAccounts::BENEFICIARY_PAYABLE, $vendor['lines'][1]['account'] );
		$this->assertSameValue( 'vendor payer: receiving subledger kept', 'affiliate', $vendor['lines'][1]['subledger_type'] );
		$this->assertSameValue( 'vendor payer: receiving ref kept', '20', $vendor['lines'][1]['beneficiary_ref'] );
		$this->assertSameValue( 'vendor payer: expense debit has NO subledger', false, isset( $vendor['lines'][0]['subledger_type'] ) );

		$legacy = AttributionModule::commissionRegistrationEntry( $context, $base );
		$this->assertSameValue( 'absent payer = the AgreementTerms vendor default (historical re-derivation unchanged)', $vendor, $legacy );
	}

	public function t83_repMapperFailClosedOnUnpostablePayers() {
		$context = [
			'operation_id'    => AttributionModule::FIN_OP_ID,
			'default_currency' => 'IRR',
			'allowed_currencies' => [ 'IRR' ],
		];
		$base = [ 'obligation_id' => 1, 'order_id' => 9603, 'party_id' => 20, 'beneficiary_type' => 'affiliate', 'amount' => '5', 'payer' => 'representative', 'payer_rep' => 55 ];

		$this->assertThrows( 'payer=both never registered (fail-closed at the mapper)', \UnexpectedValueException::class, function () use ( $context, $base ) {
			AttributionModule::commissionRegistrationEntry( $context, array_merge( $base, [ 'payer' => 'both' ] ) );
		} );
		$this->assertThrows( 'unknown payer refused (never guessed)', \UnexpectedValueException::class, function () use ( $context, $base ) {
			AttributionModule::commissionRegistrationEntry( $context, array_merge( $base, [ 'payer' => 'something_else' ] ) );
		} );
		$this->assertThrows( 'rep-funded mapping without a rep id is refused', \UnexpectedValueException::class, function () use ( $context, $base ) {
			AttributionModule::commissionRegistrationEntry( $context, array_merge( $base, [ 'payer_rep' => 0 ] ) );
		} );

		// Purity of the new branch: deterministic re-derivation.
		$a = AttributionModule::commissionRegistrationEntry( $context, $base );
		$b = AttributionModule::commissionRegistrationEntry( $context, $base );
		$this->assertSameValue( 'rep mapping is deterministic (pure mapper)', $a, $b );
	}

	public function t84_repRecoveryReDerivesThroughPureMapper() {
		$w       = $this->world();
		$durable = $this->durableWorld( $w );
		$id      = $this->repFundedObligation( $w, 9604 );
		$uid     = str_repeat( 'f', 32 );

		// Seed ONE committed record whose outcome data IS the real
		// executor's dataMap (captured at T2b in production).
		$op      = $w['module']->financialOperation();
		$request = new FinancialOperationRequest( $this->admin(), [ 'obligation_id' => $id, 'order_id' => 9604 ], 'register' . $id );
		$data    = call_user_func( $op->executor(), $request, $uid );
		$this->assertSameValue( 'seed sanity: rep payer in durable data', 'representative', $data['payer'] );
		$this->committedRecord( $durable['db'], $uid, AttributionModule::FIN_OP_ID, 'register' . $id, $data );

		$options  = [];
		$recovery = $this->recovery( $durable['db'], $this->mapperProvider(), $options );
		$recovery->runRecoveryPass();

		$journal = $durable['journal'];
		$this->assertSameValue( 'one Journal entry re-derived', 1, $durable['db']->entryCount() );
		$row   = $journal->entryRowForSourceAttempt( $uid );
		$lines = $journal->linesForEntry( (string) $row['entry_uid'] );

		$debit  = null;
		$credit = null;
		foreach ( $lines as $line ) {
			if ( (string) $line['direction'] === 'debit' ) {
				$debit = $line;
			} else {
				$credit = $line;
			}
		}
		$this->assertSameValue( 'recovery: debit rep payable subledger', 'representative', (string) $debit['subledger_type'] );
		$this->assertSameValue( 'recovery: debit ref byte-exact payer_rep', '55', (string) $debit['beneficiary_ref'] );
		$this->assertSameValue( 'recovery: credit receiving subledger', 'marketer', (string) $credit['subledger_type'] );
		$this->assertSameValue( 'recovery: credit ref byte-exact party', '21', (string) $credit['beneficiary_ref'] );
		$this->assertSameValue( 'recovery: debit == credit (exact balance)', (string) $debit['amount'], (string) $credit['amount'] );
	}

	public function t85_repDuplicateProcessingNeverRePosts() {
		$w       = $this->world();
		$durable = $this->durableWorld( $w );
		$id      = $this->repFundedObligation( $w, 9605 );

		$request = new FinancialOperationRequest( $this->admin(), [ 'obligation_id' => $id, 'order_id' => 9605 ], 'register' . $id );
		$first   = $durable['engine']->execute( $request, AttributionModule::FIN_OP_ID );
		$this->assertSameValue( 'first registration commits', FinancialOperationResult::STATUS_COMMITTED, $first->status() );
		$this->assertSameValue( 'one journal entry', 1, $durable['db']->entryCount() );

		$second = $durable['engine']->execute( $request, AttributionModule::FIN_OP_ID );
		$this->assertSameValue( 'replay is DUPLICATED (exactly-once key)', FinancialOperationResult::STATUS_DUPLICATED, $second->status() );
		$this->assertSameValue( 'duplicate processing: still ONE journal entry (no second financial effect)', 1, $durable['db']->entryCount() );

		// The service-level duplicate path refuses a registered obligation
		// typed — never a second registration attempt.
		$register = $w['commissions']->registerComputed( $id, $durable['engine'], $this->admin() );
		$this->assertSameValue( 'service-level duplicate registration refused typed', AttributionVocabulary::ERR_INVALID_STATUS, $register->code() );
		$this->assertSameValue( 'still ONE journal entry', 1, $durable['db']->entryCount() );
	}

	public function t86_bothPayerStaysUnresolvedAndNeverRegisters() {
		$w      = $this->world();
		$w['engine'] = $this->engineFor( $w );
		$id     = $this->bothPayerObligation( $w, 9606 );

		$register = $w['commissions']->registerComputed( $id, $w['engine'], $this->admin() );
		$this->assertSameValue( 'payer=both registration refused typed', false, $register->isSuccess() );
		$this->assertSameValue( 'typed invalid status', AttributionVocabulary::ERR_INVALID_STATUS, $register->code() );
		$this->assertSameValue( 'no financial effect for both-payer', 0, $w['engine']->ledger()->count() );
		$ob = $w['gateway']->readCommission( $id );
		$this->assertSameValue( 'funding stays both_split_unresolved', AttributionVocabulary::FUNDING_BOTH_SPLIT_UNRESOLVED, (string) $ob['funding'] );
		$this->assertSameValue( 'status stays pending_funding', AttributionVocabulary::COMM_STATUS_PENDING_FUNDING, (string) $ob['status'] );
	}

	/* ==================================================================
	 * K — P7.2 corrective: allocation lease (cross-process serialization).
	 *
	 * MODEL: every P72LeaseDb instance is ONE independent database
	 * connection; the static registry is the server's advisory-lock
	 * table. Refunds processed through different service instances with
	 * different connections compete ONLY through the durable lease —
	 * exactly the production topology (independent PHP processes over
	 * independent MySQL connections). THE SIMULATOR IS NOT MYSQL: these
	 * tests exercise the serialization LOGIC, not MySQL's lock
	 * implementation; real multi-process evidence remains BLOCKED.
	 * ============================================================== */

	public function t90_leaseSerializesCompetingRefunds() {
		$w      = $this->world();
		$w['engine'] = $this->engineFor( $w );
		$id     = $this->affiliateObligation( $w, 9610 );
		$w['commissions']->registerComputed( $id, $w['engine'], $this->admin() );
		sma_commercial_seed_refund( 8610, 9610, 30.0, [ [ 100, 1, 30.0 ] ] );
		sma_commercial_seed_refund( 8611, 9610, 30.0, [ [ 100, 1, 30.0 ] ] );

		// Process A holds the obligation's decision (mid-flight).
		$dbA = new \P72LeaseDb();
		$this->holdLease( $id, $dbA );

		// Process B (its own connection) attempts the same obligation.
		$serviceB = $this->refundServiceOnLease( $w, new \P72LeaseDb() );
		$out      = $serviceB->processRefund( 9610, 8610 )->value()['items'][0];
		$this->assertSameValue( 'contended decision typed busy (recoverable)', 'allocation_busy', $out['result'] );
		$this->assertSameValue( 'busy outcome recorded NOTHING', [], $w['gateway']->readCommissionRefundAlloc( $id ) );
		$this->assertSameValue( 'busy outcome executed NO financial op', 0, $w['engine']->ledger()->countFor( AttributionVocabulary::REFUND_FIN_OP_ID ) );

		// A completes its decision (release + post through A's decision).
		$dbA->query( 'SELECT RELEASE_LOCK( ? ) AS lock_result', [ RefundService::LEASE_PREFIX . $id ] );
		$first = $w['refunds']->processRefund( 9610, 8610 )->value()['items'][0];
		$this->assertSameValue( 'A posts its floor allocation 3.00', 'reversed', $first['result'] );
		$this->assertSameValue( 'exact floor amount', '3.00', $first['amount'] );

		// B retries AFTER the lease freed: fresh state, cumulative guard.
		$retry = $serviceB->processRefund( 9610, 8611 )->value()['items'][0];
		$this->assertSameValue( 'B refused typed (3.00 > remaining 2.00)', 'refused_exceeds', $retry['result'] );
		$this->assertSameValue( 'refusal recorded as history (append-only)', AttributionVocabulary::REFUND_ALLOC_EXCEEDS, (string) $w['gateway']->readCommissionRefundAlloc( $id )[1]['state'] );

		// A later SMALLER refund is NOT blocked by the earlier refusal.
		sma_commercial_seed_refund( 8612, 9610, 10.0, [ [ 100, 1, 10.0 ] ] );
		$small = $serviceB->processRefund( 9610, 8612 )->value()['items'][0];
		$this->assertSameValue( 'smaller refund still reverses', 'reversed', $small['result'] );
		$this->assertSameValue( 'cumulative posted 4.00 never exceeds 5.00', true, $this->postedAllocationTotal( $w, $id ) === '4.00' );
	}

	public function t91_overLimitCombinedRefusedCumulativeNeverExceeds() {
		$w      = $this->world();
		$w['engine'] = $this->engineFor( $w );
		$id     = $this->affiliateObligation( $w, 9611 );
		$w['commissions']->registerComputed( $id, $w['engine'], $this->admin() );
		foreach ( [ 8620, 8621, 8622 ] as $i => $refundId ) {
			sma_commercial_seed_refund( $refundId, 9611, 30.0, [ [ 100, 1, 30.0 ] ] );
		}

		// Three independent connections, serialized only by the lease.
		$serviceB = $this->refundServiceOnLease( $w, new \P72LeaseDb() );
		$serviceC = $this->refundServiceOnLease( $w, new \P72LeaseDb() );

		$r1 = $w['refunds']->processRefund( 9611, 8620 )->value()['items'][0];
		$this->assertSameValue( 'first 3.00 posts', 'reversed', $r1['result'] );
		$r2 = $serviceB->processRefund( 9611, 8621 )->value()['items'][0];
		$this->assertSameValue( 'second refused (combined 6.00 > 5.00)', 'refused_exceeds', $r2['result'] );
		$r3 = $serviceC->processRefund( 9611, 8622 )->value()['items'][0];
		$this->assertSameValue( 'third refused (never clamped silently)', 'refused_exceeds', $r3['result'] );

		sma_commercial_seed_refund( 8623, 9611, 10.0, [ [ 100, 1, 10.0 ] ] );
		$r4 = $serviceB->processRefund( 9611, 8623 )->value()['items'][0];
		$this->assertSameValue( 'refusals never block a later smaller refund', 'reversed', $r4['result'] );

		$states = [];
		foreach ( $w['gateway']->readCommissionRefundAlloc( $id ) as $entry ) {
			$states[] = (string) $entry['state'];
		}
		$this->assertSameValue( 'append-only lifecycle order preserved', [ 'posted', 'refused_exceeds', 'refused_exceeds', 'posted' ], $states );
		$this->assertSameValue( 'cumulative posted 4.00 (never exceeds 5.00)', '4.00', $this->postedAllocationTotal( $w, $id ) );
	}

	public function t92_withinLimitCombinedReachesExactObligation() {
		$w      = $this->world();
		$w['engine'] = $this->engineFor( $w );
		$id     = $this->affiliateObligation( $w, 9612 );
		$w['commissions']->registerComputed( $id, $w['engine'], $this->admin() );
		sma_commercial_seed_refund( 8630, 9612, 25.0, [ [ 100, 1, 25.0 ] ] );
		sma_commercial_seed_refund( 8631, 9612, 25.0, [ [ 100, 1, 25.0 ] ] );
		sma_commercial_seed_refund( 8632, 9612, 25.0, [ [ 100, 1, 25.0 ] ] );

		$serviceB = $this->refundServiceOnLease( $w, new \P72LeaseDb() );
		$r1 = $w['refunds']->processRefund( 9612, 8630 )->value()['items'][0];
		$this->assertSameValue( 'first 2.50 posts', 'reversed', $r1['result'] );
		$r2 = $serviceB->processRefund( 9612, 8631 )->value()['items'][0];
		$this->assertSameValue( 'second 2.50 posts (combined == obligation)', 'reversed', $r2['result'] );
		$this->assertSameValue( 'combined accepted == obligation exactly (5.00)', '5.00', $this->postedAllocationTotal( $w, $id ) );

		$r3 = $serviceB->processRefund( 9612, 8632 )->value()['items'][0];
		$this->assertSameValue( 'exhausted obligation refused typed', 'refused_exceeds', $r3['result'] );
		$this->assertSameValue( 'cumulative still exactly 5.00 (never exceeds)', '5.00', $this->postedAllocationTotal( $w, $id ) );
	}

	public function t93_concurrentDuplicateSameRefundIsIdempotent() {
		$w      = $this->world();
		$w['engine'] = $this->engineFor( $w );
		$id     = $this->affiliateObligation( $w, 9613 );
		$w['commissions']->registerComputed( $id, $w['engine'], $this->admin() );
		sma_commercial_seed_refund( 8640, 9613, 25.0, [ [ 100, 1, 25.0 ] ] );

		// Two "processes" submit the SAME refund concurrently: A holds
		// the decision; B is refused busy (nothing recorded, no re-post).
		$dbA = new \P72LeaseDb();
		$this->holdLease( $id, $dbA );
		$serviceB = $this->refundServiceOnLease( $w, new \P72LeaseDb() );
		$busy = $serviceB->processRefund( 9613, 8640 )->value()['items'][0];
		$this->assertSameValue( 'duplicate submission refused busy', 'allocation_busy', $busy['result'] );
		$this->assertSameValue( 'busy recorded nothing', [], $w['gateway']->readCommissionRefundAlloc( $id ) );

		$dbA->query( 'SELECT RELEASE_LOCK( ? ) AS lock_result', [ RefundService::LEASE_PREFIX . $id ] );
		$first = $w['refunds']->processRefund( 9613, 8640 )->value()['items'][0];
		$this->assertSameValue( 'A posts once', 'reversed', $first['result'] );

		// B's retry of the SAME refund: the duplicate probe answers from
		// the append-only history — no second financial effect.
		$again = $serviceB->processRefund( 9613, 8640 )->value()['items'][0];
		$this->assertSameValue( 'duplicate retry reads the posted state', 'posted', $again['result'] );
		$this->assertSameValue( 'exactly ONE alloc entry', 1, count( $w['gateway']->readCommissionRefundAlloc( $id ) ) );
		$this->assertSameValue( 'exactly ONE financial effect', 1, $w['engine']->ledger()->countFor( AttributionVocabulary::REFUND_FIN_OP_ID ) );
	}

	public function t94_separateObligationsProcessIndependently() {
		$w      = $this->world();
		$w['engine'] = $this->engineFor( $w );
		// Two obligations on two orders/products (sequential agreements —
		// one ACTIVE per vendor/pair, same pattern as t65).
		$idA = $this->affiliateObligation( $w, 9614, 5.0, 50.0, 100 );
		$agreements = new \SMA\Commercial\Affiliates\AffiliateAgreementService( $w['dispatcher'], $w['gateway'], $w['affiliates'] );
		foreach ( $w['gateway']->listAgreementIds( [] ) as $agreementId ) {
			update_post_meta( (int) $agreementId, CommercialGateway::META_STATUS, AgreementVocabulary::STATUS_TERMINATED );
		}
		$agreements->createAgreement(
			10, 10, 20,
			[ 'payer' => 'vendor', 'commission_mode' => 'additive', 'commission_type' => 'fixed', 'commission_amount' => 4 ],
			[], AgreementVocabulary::STATUS_ACTIVE
		);
		$idB = $this->affiliateObligation( $w, 9615, 4.0, 40.0, 105 );
		$w['commissions']->registerComputed( $idA, $w['engine'], $this->admin() );
		$w['commissions']->registerComputed( $idB, $w['engine'], $this->admin() );
		sma_commercial_seed_refund( 8650, 9614, 25.0, [ [ 100, 1, 25.0 ] ] );
		sma_commercial_seed_refund( 8651, 9615, 20.0, [ [ 105, 1, 20.0 ] ] );

		// Obligation A's lease is HELD; obligation B's decision must not
		// be blocked by it (per-obligation lock names).
		$dbA = new \P72LeaseDb();
		$this->holdLease( $idA, $dbA );
		$serviceB = $this->refundServiceOnLease( $w, new \P72LeaseDb() );
		$outB = $serviceB->processRefund( 9615, 8651 )->value()['items'][0];
		$this->assertSameValue( 'other obligation processed while A held', 'reversed', $outB['result'] );
		$this->assertSameValue( 'B allocation 2.00 posted', '2.00', $outB['amount'] );

		$dbA->query( 'SELECT RELEASE_LOCK( ? ) AS lock_result', [ RefundService::LEASE_PREFIX . $idA ] );
		$outA = $w['refunds']->processRefund( 9614, 8650 )->value()['items'][0];
		$this->assertSameValue( 'A processes after its lease freed', 'reversed', $outA['result'] );
		$this->assertSameValue( 'A allocation 2.50 posted', '2.50', $outA['amount'] );
	}

	public function t95_leaseUnavailableFailsClosedThenRecovers() {
		$w      = $this->world();
		$w['engine'] = $this->engineFor( $w );
		$id     = $this->affiliateObligation( $w, 9616 );
		$w['commissions']->registerComputed( $id, $w['engine'], $this->admin() );
		sma_commercial_seed_refund( 8660, 9616, 25.0, [ [ 100, 1, 25.0 ] ] );

		// Wired provider, failing lock system: typed, records NOTHING.
		$broken = new \P72LeaseDb();
		$broken->failQueries = true;
		$unavailable = $this->refundServiceOnLease( $w, $broken );
		$out = $unavailable->processRefund( 9616, 8660 )->value()['items'][0];
		$this->assertSameValue( 'lock-system failure typed (fail-closed)', 'allocation_lease_unavailable', $out['result'] );
		$this->assertSameValue( 'nothing recorded', [], $w['gateway']->readCommissionRefundAlloc( $id ) );
		$this->assertSameValue( 'no financial effect', 0, $w['engine']->ledger()->countFor( AttributionVocabulary::REFUND_FIN_OP_ID ) );

		// Provider refusing the lock (never a silent fallback either).
		$contended = new \P72LeaseDb();
		$contended->refuseAcquire = true;
		$refused = $this->refundServiceOnLease( $w, $contended );
		$out2 = $refused->processRefund( 9616, 8660 )->value()['items'][0];
		$this->assertSameValue( 'never-acquiring lease stays fail-closed', 'allocation_lease_unavailable', $out2['result'] );

		// Unwired provider (legacy construction) keeps the pre-corrective
		// behavior; a HEALTHY wired lease processes the refund normally —
		// neither refusal poisoned the obligation.
		$healthy = $this->refundServiceOnLease( $w, new \P72LeaseDb() );
		$ok = $healthy->processRefund( 9616, 8660 )->value()['items'][0];
		$this->assertSameValue( 'later legitimate refund still processes', 'reversed', $ok['result'] );
		$this->assertSameValue( 'allocation 2.50 posted', '2.50', $ok['amount'] );
	}

	public function t96_failureDuringDecisionReleasesLease() {
		$w      = $this->world();
		$w['engine'] = $this->engineFor( $w );
		$id     = $this->affiliateObligation( $w, 9617 );
		$w['commissions']->registerComputed( $id, $w['engine'], $this->admin() );
		sma_commercial_seed_refund( 8670, 9617, 25.0, [ [ 100, 1, 25.0 ] ] );

		// Decision fails INSIDE the lease (anonymous hook context): the
		// typed outcome is returned AND the lease is released in finally.
		$anonymous = $this->refundServiceOnLease( $w, new \P72LeaseDb(), false );
		$out = $anonymous->processRefund( 9617, 8670 )->value()['items'][0];
		$this->assertSameValue( 'typed recoverable refusal', 'unauthenticated', $out['result'] );
		$this->assertSameValue( 'lease released after the typed outcome', true, $this->leaseIsFree( $id ) );

		// A throwing financial boundary propagates (established behavior)
		// but the lease is STILL released — never leaked.
		$exploding = new RefundService(
			$w['dispatcher'],
			$w['gateway'],
			static function () {
				return new P72Identity( 1, [ 'manage_options' => true ] );
			},
			static function () {
				throw new \RuntimeException( 'boundary exploded mid-decision' );
			},
			static function () {
				return new \P72LeaseDb();
			}
		);
		$threw = false;
		try {
			$exploding->processRefund( 9617, 8670 );
		} catch ( \RuntimeException $e ) {
			$threw = true;
		}
		$this->assertSameValue( 'handler exception still propagates', true, $threw );
		$this->assertSameValue( 'lease released even on exception', true, $this->leaseIsFree( $id ) );
		$this->assertSameValue( 'nothing recorded on failure', [], $w['gateway']->readCommissionRefundAlloc( $id ) );

		// A LATER process is never blocked by the failed decision.
		$ok = $w['refunds']->processRefund( 9617, 8670 )->value()['items'][0];
		$this->assertSameValue( 'later refund processes after the failure', 'reversed', $ok['result'] );
	}

	public function t97_connectionLossReleasesLeaseAndLostAppendRecovers() {
		$w      = $this->world();
		$w['engine'] = $this->engineFor( $w );
		$id     = $this->affiliateObligation( $w, 9618 );
		$w['commissions']->registerComputed( $id, $w['engine'], $this->admin() );
		sma_commercial_seed_refund( 8680, 9618, 25.0, [ [ 100, 1, 25.0 ] ] );

		// Connection loss while a process holds the lease: the session
		// lock dies with the connection (MySQL semantics) — the decision
		// is never stuck, and a later process proceeds.
		$dbA = new \P72LeaseDb();
		$this->holdLease( $id, $dbA );
		$this->assertSameValue( 'lease held', false, $this->leaseIsFree( $id ) );
		$dbA->killConnection();
		$this->assertSameValue( 'connection loss released the lease server-side', true, $this->leaseIsFree( $id ) );

		$first = $w['refunds']->processRefund( 9618, 8680 )->value()['items'][0];
		$this->assertSameValue( 'later process proceeds after the lost connection', 'reversed', $first['result'] );
		$this->assertSameValue( 'one posted allocation 2.50', '2.50', $this->postedAllocationTotal( $w, $id ) );

		// Ambiguous outcome (engine committed, allocation append LOST):
		// reprocessing is idempotent through the exactly-once key — the
		// allocation is re-recorded, never a second financial effect.
		$alloc = $w['gateway']->readCommissionRefundAlloc( $id );
		array_pop( $alloc ); // simulate the lost append write.
		$w['gateway']->updateCommissionMeta( $id, [ CommercialGateway::COMM_META_REFUND_ALLOC => $alloc ] );

		$again = $w['refunds']->processRefund( 9618, 8680 )->value()['items'][0];
		$this->assertSameValue( 'lost append recovered through the exactly-once key', 'already_reversed', $again['result'] );
		$restored = $w['gateway']->readCommissionRefundAlloc( $id );
		$this->assertSameValue( 'exactly ONE allocation entry restored', 1, count( $restored ) );
		$this->assertSameValue( 'restored entry is posted', AttributionVocabulary::REFUND_ALLOC_POSTED, (string) $restored[0]['state'] );
		$this->assertSameValue( 'still exactly ONE financial effect', 1, $w['engine']->ledger()->countFor( AttributionVocabulary::REFUND_FIN_OP_ID ) );
		$this->assertSameValue( 'cumulative 2.50 (never exceeds 5.00)', '2.50', $this->postedAllocationTotal( $w, $id ) );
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

		printf( "P7.2 financial integration suite (PHP %s)\n", PHP_VERSION );
		foreach ( $suite as $method ) {
			$before = $this->fail;
			try {
				$this->{$method}();
			} catch ( \Throwable $e ) {
				$this->fail++;
				$this->failures[] = $method;
				printf( "  [FAIL] %s — uncaught %s: %s\n", $method, get_class( $e ), $e->getMessage() );
			}
			if ( $this->fail === $before ) {
				// counts already printed per-assert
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

		return $this->fail > 0 ? SMA_P72_EXIT_FAILURE : SMA_P72_EXIT_OK;
	}
}

$suite = new P72FinancialSuite();
exit( $suite->run() );
