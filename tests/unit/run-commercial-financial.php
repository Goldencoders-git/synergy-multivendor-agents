<?php
/**
 * Framework-free runner for the Phase 6 FINANCIAL engine suite.
 *
 * Covers the P4.6 FinancialEngine consumption contract of the Phase 6
 * commission domain (plus the P4.7 notification containment rule):
 * module-claim ownership of the owned operation (prefix/protected
 * prefix/claim-required denials), structured refusal for unknown
 * operations, committed execution with a full ledger-shape audit,
 * denied authorization failing identically and recoverably, duplicate
 * key anchoring to the ORIGINAL sequence, fail-closed pre-validation
 * (unknown obligation, cross-restart replay of a REGISTERED
 * obligation), the no-“paid”-semantics guarantee (registration is
 * NEVER a payment), and notification failures never touching
 * commercial obligation status.
 *
 * Usage:
 *   php tests/unit/run-commercial-financial.php
 *
 * Exit codes: 0 all passed, 1 one or more failures, 2 non-CLI context.
 *
 * @package SMA\Tests\Unit
 */

namespace SMA\Tests\Unit;

use SMA\Commercial\Attribution\AttributionModule;
use SMA\Commercial\Attribution\AttributionVocabulary;
use SMA\Commercial\Attribution\CommissionCalculator;
use SMA\Commercial\Attribution\AttributionService;
use SMA\Commercial\Attribution\CommissionService;
use SMA\Commercial\Affiliates\AffiliateEnrollmentService;
use SMA\Commercial\Affiliates\AffiliateAgreementService;
use SMA\Commercial\Shared\AgreementVocabulary;
use SMA\Commercial\Shared\CommercialGateway;
use SMA\Core\Access\AccessDecision;
use SMA\Core\Access\PermissionCheckerInterface;
use SMA\Core\Events\EventDispatcherInterface;
use SMA\Core\Events\EventResult;
use SMA\Core\Events\GenericEvent;
use SMA\Core\Financial\FinancialDenied;
use SMA\Core\Financial\FinancialEngine;
use SMA\Core\Financial\FinancialOperationRequest;
use SMA\Core\Financial\FinancialOperationResult;
use SMA\Core\Identity\IdentityInterface;
use SMA\Core\Logging\Logger;
use SMA\Core\Notifications\NotificationDelivery;
use SMA\Core\Notifications\NotificationEngine;
use SMA\Core\Notifications\NotificationTemplate;
use SMA\Core\Notifications\NotificationTrigger;

const SMA_FIN_EXIT_OK      = 0;
const SMA_FIN_EXIT_FAILURE = 1;
const SMA_FIN_EXIT_ENV     = 2;

if ( PHP_SAPI !== 'cli' ) {
	fwrite( STDERR, "CLI only.\n" );
	exit( SMA_FIN_EXIT_ENV );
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
		$plugin_root . '/src/Core/Financial/',
		$plugin_root . '/src/Core/Notifications/',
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

if ( ! class_exists( FinRecordingDispatcher::class ) ) {
	/**
	 * Records every dispatched event; nothing is really fanned out.
	 */
	class FinRecordingDispatcher implements EventDispatcherInterface {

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

if ( ! class_exists( FinSuiteIdentity::class ) ) {
	/** Identity double with a programmable capability map. */
	class FinSuiteIdentity implements IdentityInterface {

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

if ( ! class_exists( FinSuiteAuthorizer::class ) ) {
	/** Authorization double reflecting the identity caps, fail-closed. */
	class FinSuiteAuthorizer implements PermissionCheckerInterface {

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

/**
 * Financial engine consumption suite.
 */
class FinEngineSuiteTests {

	/**
	 * @return array{dispatcher: FinRecordingDispatcher, gateway: CommercialGateway}
	 */
	private function world() {
		sma_commercial_reset();
		sma_commercial_seed_role( 'seller', [ 'synergyAgent' => true ] );
		sma_commercial_seed_user( 10, [ 'seller' ] );
		sma_commercial_seed_user( 20, [] );
		sma_commercial_seed_user( 1, [ 'administrator' ], [ 'manage_options' => true ] );
		sma_commercial_seed_post( 100, 'product', 10 );
		$GLOBALS['sma_com_options']['synergy_representative_setting'] = [ 'representative_permitted_admin_roles' => [ [ 'id' => 'seller' ] ] ];
		$GLOBALS['sma_com_options']['sma_commercial_modules']               = [
			'representatives' => false,
			'affiliates'      => true,
			'marketers'       => true,
			'attribution'     => true,
		];

		return [ 'dispatcher' => new FinRecordingDispatcher(), 'gateway' => new CommercialGateway() ];
	}

	/**
	 * A wired module + a real P4.6 engine carrying the owned operation.
	 *
	 * @param array $w world()
	 * @return array{module: AttributionModule, engine: FinancialEngine}
	 */
	private function wiredFinancial( array $w ) {
		$module = new AttributionModule( $w['dispatcher'], $w['gateway'] );

		$engine = new FinancialEngine( new FinSuiteAuthorizer(), null, new Logger( 'core.financial' ), null, static function () {
			return 1700000000;
		} );
		$engine->moduleRegistrationSurface( AttributionModule::ID )
			->add( $module->financialOperation() );
		$engine->closeRegistration();

		return [ 'module' => $module, 'engine' => $engine ];
	}

	/**
	 * One fresh CALCULATED obligation in the current world.
	 *
	 * @param array $w world()
	 * @param int   $orderId
	 * @return int Obligation id.
	 */
	private function calculatedObligation( array $w, $orderId ) {
		$affiliates         = new AffiliateEnrollmentService( $w['dispatcher'], $w['gateway'] );
		$affiliateAgreements = new AffiliateAgreementService( $w['dispatcher'], $w['gateway'], $affiliates );
		$affiliates->enroll( 20 );
		$affiliateAgreements->createAgreement(
			10, 10, 20,
			[ 'payer' => 'vendor', 'commission_mode' => 'additive', 'commission_type' => 'fixed', 'commission_amount' => 5 ],
			[], AgreementVocabulary::STATUS_ACTIVE
		);

		sma_commercial_seed_order( $orderId, 'completed', [ [ 100, 1, 50.0 ] ] );
		(new AttributionService( $w['dispatcher'], $w['gateway'] ))->recordForOrder( $orderId );
		$service = new CommissionService( $w['dispatcher'], $w['gateway'], new CommissionCalculator() );
		$out     = $service->computeForOrder( $orderId );
		if ( $out->value()['commissions'] === [] ) {
			throw new \Exception( 'fixture obligation missing: ' . json_encode( $out->value() ) );
		}

		return (int) $out->value()['commissions'][0];
	}

	/**
	 * Request context the CommissionService itself builds.
	 *
	 * @param array  $w
	 * @param int    $obligationId
	 * @return array<string, mixed>
	 */
	private function serviceContext( array $w, $obligationId ) {
		$ob     = $w['gateway']->readCommission( $obligationId );
		$record = $w['gateway']->readAttribution( (int) $ob['attribution'] );

		return [
			'obligation_id' => $obligationId,
			'order_id'      => (int) $ob['order'],
			'product_id'    => (int) $ob['product'],
			'attribution_id' => (int) $ob['attribution'],
			'party_id'      => (int) $ob['party'],
			'level'         => (int) $ob['level'],
			'agreement_id'  => (int) $ob['agreement'],
			'mode'          => (string) $ob['mode'],
			'type'          => (string) $ob['type'],
			'amount'        => (string) (float) $ob['amount'],
			'payer'         => (string) $ob['payer'],
			'payer_vendor'  => (int) $ob['payerVendor'],
			'payer_rep'     => (int) $ob['payerRep'],
			'funding'       => (string) $ob['funding'],
			'rule_version'  => AttributionVocabulary::RULE_VERSION,
			'fixture_extra' => (int) $record['product'],
		];
	}

	public function testModuleClaimOwnershipEnforced() {
		$w       = $this->world();
		$finance = $this->wiredFinancial( $w );
		$engine  = $finance['engine'];

		if ( $engine->operationOwner( AttributionModule::FIN_OP_ID ) !== AttributionModule::ID ) {
			throw new \Exception( 'operation must be owned by the attribution module: ' . (string) $engine->operationOwner( AttributionModule::FIN_OP_ID ) );
		}

		// A WRONG prefix under the same claim is refused with prefix violation.
		$foreign = new \SMA\Core\Financial\FinancialOperation( 'commercial.other.wrong', 'manage_options', static function () {
			return [];
		} );
		try {
			$engine->moduleRegistrationSurface( AttributionModule::ID )->add( $foreign );
			$engine->closeRegistration();
			throw new \Exception( 'foreign prefix must be DENIED' );
		} catch ( FinancialDenied $denied ) {
			$engine->closeRegistration();
			if ( $denied->errorCode() !== FinancialOperationResult::ERR_REG_PREFIX_VIOLATION ) {
				throw new \Exception( 'typed prefix violation expected: ' . (string) $denied->errorCode() );
			}
		}
	}

	public function testUnknownOperationRefusedStructured() {
		$w  = $this->world();
		$fin = $this->wiredFinancial( $w );

		$result = $fin['engine']->execute(
			new FinancialOperationRequest(
				new FinSuiteIdentity( 1, [ 'manage_options' => true ] ),
				[],
				null
			),
			'commercial.attribution.does_not_exist'
		);
		if ( $result->status() !== FinancialOperationResult::STATUS_INVALID
			|| (string) $result->errorCode() !== FinancialOperationResult::ERR_INVALID_OP ) {
			throw new \Exception( 'unknown op must be structured invalid with ERR_INVALID_OP: ' . (string) $result->errorCode() );
		}
	}

	public function testCommittedExecutionLedgerShape() {
		$w       = $this->world();
		$service = new CommissionService( $w['dispatcher'], $w['gateway'], new CommissionCalculator() );
		$finance = $this->wiredFinancial( $w );

		$id      = $this->calculatedObligation( $w, 970 );
		$context = $this->serviceContext( $w, $id );

		// Engine contract: request context carries at most 40 scalar
		// string-keyed entries (P4.6 hard cap, see FinancialEngine).
		if ( count( $context ) > 40 ) {
			throw new \Exception( 'context key budget must stay inside the engine limit' );
		}

		$result = $finance['engine']->execute(
			new FinancialOperationRequest(
				new FinSuiteIdentity( 1, [ 'manage_options' => true ] ),
				$context,
				'comm' . $id
			),
			AttributionModule::FIN_OP_ID
		);
		if ( $result->status() !== FinancialOperationResult::STATUS_COMMITTED ) {
			throw new \Exception( 'committed execution expected: ' . (string) $result->status() . '/' . (string) $result->errorCode() );
		}

		$last   = $finance['engine']->ledger()->at( $finance['engine']->ledger()->lastSequence() );
		$record = $finance['engine']->ledger()->recordsForKey( 'comm' . $id );
		if ( count( $record ) !== 1 ) {
			throw new \Exception( 'exactly one ledger record per key' );
		}
		$entry = $record[0];
		if ( $entry->sequence() !== $last->sequence()
			|| $entry->operationId() !== AttributionModule::FIN_OP_ID
			|| $entry->owner() !== AttributionModule::ID
			|| $entry->idempotencyKey() !== 'comm' . $id
			|| $entry->status() !== FinancialOperationResult::STATUS_COMMITTED ) {
			throw new \Exception( 'ledger record shape wrong: ' . json_encode( [ 'seq' => $entry->sequence(), 'op' => $entry->operationId(), 'owner' => $entry->owner(), 'key' => $entry->idempotencyKey() ] ) );
		}
	}

	public function testDeniedAuthorizationFailsIdentically() {
		$w       = $this->world();
		$service = new CommissionService( $w['dispatcher'], $w['gateway'], new CommissionCalculator() );
		$finance = $this->wiredFinancial( $w );

		$id = $this->calculatedObligation( $w, 971 );

		$result = $finance['engine']->execute(
			new FinancialOperationRequest(
				new FinSuiteIdentity( 20, [] ),
				$this->serviceContext( $w, $id ),
				'comm' . $id
			),
			AttributionModule::FIN_OP_ID
		);
		if ( $result->status() !== FinancialOperationResult::STATUS_DENIED
			|| (string) $result->errorCode() !== FinancialOperationResult::ERR_FORBIDDEN ) {
			throw new \Exception( 'denied authorization expected: ' . (string) $result->status() . '/' . (string) $result->errorCode() );
		}
		// THE REAL ENGINE CONTRACT: a denial is a REFUSAL WITH A RECORD.
		// Every refusal is a structured attempt record under the owner —
		// exactly one here. The obligation stays recoverable.
		$records = $finance['engine']->ledger()->recordsForKey( 'comm' . $id );
		if ( count( $records ) !== 1
			|| $records[0]->status() !== FinancialOperationResult::STATUS_DENIED
			|| $records[0]->errorCode() !== FinancialOperationResult::ERR_FORBIDDEN ) {
			throw new \Exception( 'denial must be ledger-recorded as denied/forbidden' );
		}
		$ob = $w['gateway']->readCommission( $id );
		if ( $ob['status'] !== AttributionVocabulary::COMM_STATUS_CALCULATED ) {
			throw new \Exception( 'denied must be recoverable, status untouched' );
		}
	}

	public function testDuplicateKeyAnchorsOriginalSequence() {
		$w       = $this->world();
		$service = new CommissionService( $w['dispatcher'], $w['gateway'], new CommissionCalculator() );
		$finance = $this->wiredFinancial( $w );

		$id = $this->calculatedObligation( $w, 972 );
		$context = $this->serviceContext( $w, $id );
		$identity = new FinSuiteIdentity( 1, [ 'manage_options' => true ] );

		$first = $finance['engine']->execute( new FinancialOperationRequest( $identity, $context, 'comm' . $id ), AttributionModule::FIN_OP_ID );
		$again = $finance['engine']->execute( new FinancialOperationRequest( $identity, $context, 'comm' . $id ), AttributionModule::FIN_OP_ID );

		if ( $first->status() !== FinancialOperationResult::STATUS_COMMITTED ) {
			throw new \Exception( 'first commit expected' );
		}
		if ( $again->status() !== FinancialOperationResult::STATUS_DUPLICATED ) {
			throw new \Exception( 'duplicate_refused expected: ' . (string) $again->status() );
		}
		// The engine appends a record per attempt: [commit, duplicate
		// refusal]. The refusal must NOT re-execute the handler and must
		// anchor the ORIGINAL commit's sequence.
		$ledger  = $finance['engine']->ledger();
		$records = $ledger->recordsForKey( 'comm' . $id );
		if ( count( $records ) !== 2 ) {
			throw new \Exception( 'expected [commit, duplicate_refusal] ledger pair: ' . count( $records ) );
		}
		if ( $records[0]->status() !== FinancialOperationResult::STATUS_COMMITTED
			|| $records[1]->status() !== FinancialOperationResult::STATUS_DUPLICATED ) {
			throw new \Exception( 'ledger pair statuses wrong: ' . $records[0]->status() . '/' . $records[1]->status() );
		}
		if ( (int) $again->originalSequence() !== (int) $records[0]->sequence() ) {
			throw new \Exception( 'duplicate must anchor the ORIGINAL commit sequence: ' . (int) $again->originalSequence() );
		}
	}

	public function testNoFalsePaidSemantics() {
		$w       = $this->world();
		$service = new CommissionService( $w['dispatcher'], $w['gateway'], new CommissionCalculator() );
		$finance = $this->wiredFinancial( $w );

		// The commission domain vocabulary must NOT contain a 'paid'
		// status: registration is a ledger record, never a claim of money
		// movement.
		foreach ( AttributionVocabulary::COMM_STATUSES as $status ) {
			if ( stripos( $status, 'paid' ) !== false ) {
				throw new \Exception( 'a paid-like status must never exist: ' . $status );
			}
		}
		if ( stripos( json_encode( AttributionVocabulary::COMM_STATUSES ), 'money' ) !== false ) {
			throw new \Exception( 'no money-movement vocabulary is permitted' );
		}

		$id = $this->calculatedObligation( $w, 973 );

		$result = $finance['engine']->execute(
			new FinancialOperationRequest(
				new FinSuiteIdentity( 1, [ 'manage_options' => true ] ),
				$this->serviceContext( $w, $id ),
				'comm' . $id
			),
			AttributionModule::FIN_OP_ID
		);
		if ( $result->status() !== FinancialOperationResult::STATUS_COMMITTED ) {
			throw new \Exception( 'fixture commit expected' );
		}

		$data = $result->data();
		if ( ! isset( $data['operation'] ) || $data['operation'] !== 'commission_registered' ) {
			throw new \Exception( 'operation data must say commission_registered: ' . json_encode( $data ) );
		}
		foreach ( $data as $key => $value ) {
			if ( is_string( $value ) && stripos( $value, 'paid' ) !== false ) {
				throw new \Exception( 'no paid semantics in operation data: ' . $key );
			}
		}

		// RAW engine execution records history ONLY — the executor handler
		// is read-only. The commercial transition `calculated → registered`
		// is owned EXCLUSIVELY by CommissionService (the service-completion
		// path, covered in the commission suite). Registration is NOT a
		// payment and NOT a status mutation by itself here.
		$ob = $w['gateway']->readCommission( $id );
		if ( $ob['status'] !== AttributionVocabulary::COMM_STATUS_CALCULATED ) {
			throw new \Exception( 'raw engine execution must NOT mutate commercial status: ' . json_encode( $ob ) );
		}
		if ( (int) $ob['financialSeq'] !== 0 ) {
			throw new \Exception( 'no financial sequence without the service path: ' . (string) $ob['financialSeq'] );
		}
	}

	public function testCrossRestartReplayRefusedAtEngine() {
		$w       = $this->world();
		$service = new CommissionService( $w['dispatcher'], $w['gateway'], new CommissionCalculator() );
		$finance = $this->wiredFinancial( $w );

		$id = $this->calculatedObligation( $w, 974 );

		// REAL production path first: the obligation genuinely reaches
		// `registered` through CommissionService — commit + commercial
		// transition (`calculated → registered`). Without this, a raw
		// engine replay would legitimately re-commit (status still
		// `calculated`): the frozen state must genuinely exist.
		$engine      = $finance['engine'];
		$identity    = new FinSuiteIdentity( 1, [ 'manage_options' => true ] );
		$registered  = $service->registerComputed( $id, $engine, $identity );
		if ( ! $registered->isSuccess()
			|| (string) $registered->value()['action'] !== 'registered' ) {
			throw new \Exception( 'fixture registration expected: ' . json_encode( $registered->value() ) );
		}
		$ob = $w['gateway']->readCommission( $id );
		if ( $ob['status'] !== AttributionVocabulary::COMM_STATUS_REGISTERED ) {
			throw new \Exception( 'fixture obligation must be registered now: ' . json_encode( $ob ) );
		}

		// CROSS-RESTART: a NEW engine process (empty in-memory idempotency
		// + empty ledger) sees the same obligation, now REGISTERED. The
		// pre-validator is the durable-refusal anchor: in-process
		// idempotency is NEVER claimed as durable protection.
		$fresh = new FinancialEngine( new FinSuiteAuthorizer(), null, new Logger( 'core.financial' ), null, static function () {
			return 1700000000;
		} );
		$fresh->moduleRegistrationSurface( AttributionModule::ID )
			->add( $this->wiredFinancial( $w )['module']->financialOperation() );
		$fresh->closeRegistration();

		$replay = $fresh->execute(
			new FinancialOperationRequest(
				$identity,
				$this->serviceContext( $w, $id ),
				'comm' . $id
			),
			AttributionModule::FIN_OP_ID
		);
		if ( $replay->status() !== FinancialOperationResult::STATUS_INVALID
			|| (string) $replay->errorCode() !== FinancialOperationResult::ERR_INVALID_REQ ) {
			throw new \Exception( 'cross-restart replay must be wrapped invalid_request: ' . (string) $replay->status() . '/' . (string) $replay->errorCode() );
		}
		// The OWNER's own typed code surfaces in data while the ENGINE's
		// closed code stays stable.
		$replayData = $replay->data();
		if ( ! isset( $replayData['operationErrorCode'] )
			|| $replayData['operationErrorCode'] !== 'invalid_status_registered' ) {
			throw new \Exception( 'refusal must name the frozen status via operationErrorCode: ' . json_encode( $replayData ) );
		}

		// The frozen obligation stays exactly where the first commit left
		// it (recovery is an admin decision, never a silent re-burn).
		$after = $w['gateway']->readCommission( $id );
		if ( (int) $after['financialSeq'] !== (int) $ob['financialSeq']
			|| $after['status'] !== AttributionVocabulary::COMM_STATUS_REGISTERED ) {
			throw new \Exception( 'replay must not disturb the frozen obligation: ' . json_encode( $after ) );
		}
	}

	public function testPreValidatorFailsClosedOnUnknownObligation() {
		$w       = $this->world();
		$finance = $this->wiredFinancial( $w );

		$result = $finance['engine']->execute(
			new FinancialOperationRequest(
				new FinSuiteIdentity( 1, [ 'manage_options' => true ] ),
				[ 'obligation_id' => 424242, 'order_id' => 1 ],
				'comm424242'
			),
			AttributionModule::FIN_OP_ID
		);
		if ( $result->status() !== FinancialOperationResult::STATUS_INVALID
			|| (string) $result->errorCode() !== FinancialOperationResult::ERR_INVALID_REQ ) {
			throw new \Exception( 'unknown obligation must be wrapped invalid_request: ' . (string) $result->status() . '/' . (string) $result->errorCode() );
		}
		$data = $result->data();
		if ( ! isset( $data['operationErrorCode'] )
			|| (string) $data['operationErrorCode'] !== 'unknown_obligation' ) {
			throw new \Exception( 'owner code unknown_obligation expected in data: ' . json_encode( $data ) );
		}
	}

	public function testNotificationFailureNeverChangesStatus() {
		$w       = $this->world();
		$service = new CommissionService( $w['dispatcher'], $w['gateway'], new CommissionCalculator() );
		$finance = $this->wiredFinancial( $w );

		$id = $this->calculatedObligation( $w, 975 );

		// Real P4.7 engine with the module's manager ID and a THROWING
		// template/trigger over the commission-calculated event, plus a
		// throwing delivery provider (structural failure, contained).
		$notifications = new NotificationEngine();
		$notifications->moduleRegistrationSurface( AttributionModule::ID )
			->addTemplate( new NotificationTemplate(
				'commercial.attribution.throwing_notice',
				static function () {
					throw new \RuntimeException( 'rendering exploded' );
				},
				'test double with a failing renderer'
			) )
			->addTrigger( new NotificationTrigger(
				'commercial.attribution.trigger.throwing',
				AttributionVocabulary::EVENT_COMMISSION_CALCULATED,
				'commercial.attribution.throwing_notice'
			) )
			->addDelivery( new NotificationDelivery( 'commercial.attribution.throwing_delivery', static function () {
				throw new \RuntimeException( 'delivery exploded' );
			}, 'test double' ) )
			->closeRegistration();

		$out = $service->computeForOrder( 975 );
		if ( $out->value()['commissions'] === [] ) {
			throw new \Exception( 'fixture expected one obligation' );
		}

		// Fan the recorded event through the notification engine directly
		// (RecordingDispatcher does not subscribe).
		$fan = null;
		foreach ( $w['dispatcher']->events as $event ) {
			if ( $event->name() === AttributionVocabulary::EVENT_COMMISSION_CALCULATED ) {
				$fan = $event;
			}
		}
		if ( $fan === null ) {
			throw new \Exception( 'event must have been recorded by the dispatcher' );
		}
		$notifResult = $notifications->process( $fan );
		if ( $notifResult === null ) {
			throw new \Exception( 'a structured NotificationResult is required' );
		}
		if ( $notifications->ledger()->count() === 0 ) {
			throw new \Exception( 'failed renderings must be ledger-recorded' );
		}
		foreach ( $notifications->ledger()->all() as $record ) {
			// Ledger records are NotificationRecord OBJECTS. A structured
			// failure is render-bad OR any failed handler counter.
			if ( (string) $record->deliverability() === \SMA\Core\Notifications\NotificationResult::RENDER_BAD
				|| $record->handlersFailed() > 0 ) {
				$failureSeen = true;
			}
		}
		if ( ! isset( $failureSeen ) || $failureSeen !== true ) {
			throw new \Exception( 'a structured failure record is expected' );
		}

		// THE CONTAINMENT RULE: commercial data is utterly untouched.
		$ob = $w['gateway']->readCommission( $id );
		if ( $ob['status'] !== AttributionVocabulary::COMM_STATUS_CALCULATED ) {
			throw new \Exception( 'notification failure must NOT change obligation status: ' . json_encode( $ob ) );
		}
		$engineLedger = $finance['engine']->ledger();
		if ( $engineLedger->count() !== 0 ) {
			throw new \Exception( 'notification failure must not touch financial state' );
		}
	}
}

/**
 * Reflection-based test runner (test* methods, self-declared only).
 */
final class FinEngineRunner {

	/**
	 * @return int
	 */
	public function run() {
		$total     = 0;
		$allPassed = [];
		$allFailed = [];

		$classes = [ FinEngineSuiteTests::class ];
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

		return count( $allFailed ) > 0 ? SMA_FIN_EXIT_FAILURE : SMA_FIN_EXIT_OK;
	}
}

exit( ( new FinEngineRunner() )->run() );
