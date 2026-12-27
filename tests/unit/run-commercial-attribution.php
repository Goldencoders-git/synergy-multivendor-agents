<?php
/**
 * Framework-free runner for the Phase 6 commercial ATTRIBUTION suite.
 *
 * Covers (P6 §12 — attribution): affiliate attribution, marketer
 * attribution with the representative-sponsor trace, product + vendor
 * eligibility through the adopted legacy seller gate, duplicate event
 * handling, conflicting attribution (one conflict record, NO primary),
 * lifecycle voiding/refund observation and historical record integrity
 * (re-scans and agreement changes never rewrite existing records).
 *
 * Usage:
 *   php tests/unit/run-commercial-attribution.php
 *
 * Exit codes: 0 all passed, 1 one or more failures, 2 non-CLI context.
 *
 * @package SMA\Tests\Unit
 */

namespace SMA\Tests\Unit;

use SMA\Commercial\Attribution\AttributionService;
use SMA\Commercial\Attribution\AttributionVocabulary;
use SMA\Commercial\Marketers\MarketerEnrollmentService;
use SMA\Commercial\Marketers\MarketerAgreementService;
use SMA\Commercial\Marketers\NetworkAssignmentService;
use SMA\Commercial\Affiliates\AffiliateEnrollmentService;
use SMA\Commercial\Affiliates\AffiliateAgreementService;
use SMA\Commercial\Shared\AgreementVocabulary;
use SMA\Commercial\Shared\CommercialGateway;
use SMA\Core\Events\EventDispatcherInterface;
use SMA\Core\Events\EventResult;

const SMA_ATTR_EXIT_OK      = 0;
const SMA_ATTR_EXIT_FAILURE = 1;
const SMA_ATTR_EXIT_ENV     = 2;

if ( PHP_SAPI !== 'cli' ) {
	fwrite( STDERR, "CLI only.\n" );
	exit( SMA_ATTR_EXIT_ENV );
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

if ( ! class_exists( RecordingDispatcher::class ) ) {
	/**
	 * Records every dispatched event; nothing is really fanned out.
	 */
	class RecordingDispatcher implements EventDispatcherInterface {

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
 * Attribution suite. Fixtures: vendor 10 (seller) holding products
 * 100/101; vendor 11 (seller) holding product 105; affiliate 20;
 * marketers 30 (network with child 31); representative 55; admin 1.
 */
class AttributionSuiteTests {

	/**
	 * @return array{dispatcher: RecordingDispatcher, gateway: CommercialGateway, affiliates: AffiliateEnrollmentService, affiliateAgreements: AffiliateAgreementService, marketers: MarketerEnrollmentService, marketerAgreements: MarketerAgreementService, assignments: NetworkAssignmentService, attribution: AttributionService}
	 */
	private function world() {
		sma_commercial_reset();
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

		$dispatcher = new RecordingDispatcher();
		$gateway    = new CommercialGateway();

		$affiliates         = new AffiliateEnrollmentService( $dispatcher, $gateway );
		$affiliateAgreements = new AffiliateAgreementService( $dispatcher, $gateway, $affiliates );
		$marketers          = new MarketerEnrollmentService( $dispatcher, $gateway );
		$marketerAgreements = new MarketerAgreementService( $dispatcher, $gateway, $marketers );
		$assignments        = new NetworkAssignmentService( $dispatcher, $gateway, $marketerAgreements );
		$attribution        = new AttributionService( $dispatcher, $gateway );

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

	/* ---- Affiliate attribution ---- */

	public function testAffiliateAttributionRecorded() {
		$w = $this->world();

		$enroll = $w['affiliates']->enroll( 20 );
		if ( ! $enroll->isSuccess() ) {
			throw new \Exception( 'affiliate enroll refused: ' . $enroll->code() );
		}
		$agreement = $w['affiliateAgreements']->createAgreement(
			10, 10, 20, [ 'payer' => 'vendor' ], [], AgreementVocabulary::STATUS_ACTIVE
		);
		if ( ! $agreement->isSuccess() ) {
			throw new \Exception( 'affiliate agreement refused: ' . $agreement->code() . '/' . $agreement->detail() );
		}
		$agreementId = (int) $agreement->value()['id'];

		sma_commercial_seed_order( 900, 'processing', [ [ 100, 2, 50.0 ] ] );
		$out = $w['attribution']->recordForOrder( 900 );
		if ( ! $out->isSuccess() ) {
			throw new \Exception( 'attribution scan failed: ' . $out->code() );
		}
		$recorded = $out->value()['recorded'];
		if ( count( $recorded ) !== 1 || (int) $recorded[0] < 1 ) {
			throw new \Exception( 'exactly one attribution expected: ' . json_encode( $recorded ) );
		}

		$record = $w['gateway']->readAttribution( (int) $recorded[0] );
		if ( $record['kind'] !== AttributionVocabulary::KIND_AFFILIATE
			|| (int) $record['party'] !== 20
			|| (int) $record['vendor'] !== 10
			|| (int) $record['product'] !== 100
			|| (int) $record['agreement'] !== $agreementId
			|| (int) $record['order'] !== 900
			|| $record['status'] !== AttributionVocabulary::ATTR_STATUS_ATTRIBUTED
			|| $record['fingerprint'] !== 'affiliate:20' ) {
			throw new \Exception( 'attribution record shape wrong: ' . json_encode( $record ) );
		}
		if ( count( $record['history'] ) !== 1 ) {
			throw new \Exception( 'creation history entry expected' );
		}

		// Event published: ids-only payload.
		$events = array_map( static function ( $e ) {
			return $e->name();
		}, $w['dispatcher']->events );
		if ( ! in_array( AttributionVocabulary::EVENT_ATTRIBUTION_RECORDED, $events, true ) ) {
			throw new \Exception( 'recorded event must be published' );
		}
	}

	public function testVendorGateSkipsUnpermittedVendors() {
		$w = $this->world();

		// Vendor 11's authorizing role must be inside the permitted list:
		// REMOVE the gate option so the skill check fails for seller 11.
		$GLOBALS['sma_com_options']['synergy_representative_setting'] = [ 'representative_permitted_admin_roles' => [ [ 'id' => 'administrator' ] ] ];

		$enroll = $w['affiliates']->enroll( 20 );
		$w['affiliateAgreements']->createAgreement( 11, 11, 20, [], [], AgreementVocabulary::STATUS_ACTIVE );

		sma_commercial_seed_order( 901, 'processing', [ [ 105, 1, 30.0 ] ] );
		$out = $w['attribution']->recordForOrder( 901 );
		if ( ! $out->isSuccess() ) {
			throw new \Exception( 'scan must never fatally fail' );
		}
		$item = $out->value()['items'][0];
		if ( $item['result'] !== 'skipped_no_vendor' ) {
			throw new \Exception( 'vendor gate must refuse attribution: ' . json_encode( $item ) );
		}
		if ( $out->value()['recorded'] !== [] ) {
			throw new \Exception( 'no records may happen without the vendor gate' );
		}
	}

	public function testMarketerAttributionCarriesSponsorTrace() {
		$w = $this->world();

		$w['marketers']->enroll( 30 );
		// Rep-sponsored marketer agreement: the delegation POLICY is the
		// unresolved Phase 5 decision — sponsorship is carried as a TRACE.
		$agreement = $w['marketerAgreements']->createAgreement(
			55, 55, 30, AgreementVocabulary::SPONSOR_REPRESENTATIVE,
			[ 'eligible_products' => [ 100 ] ], [], AgreementVocabulary::STATUS_ACTIVE
		);
		if ( ! $agreement->isSuccess() ) {
			throw new \Exception( 'marketer agreement refused: ' . $agreement->code() . '/' . $agreement->detail() );
		}
		$assignment = $w['assignments']->createAssignment( 55, (int) $agreement->value()['id'], 100, 30 );
		if ( ! $assignment->isSuccess() ) {
			throw new \Exception( 'assignment refused: ' . $assignment->code() . '/' . $assignment->detail() );
		}

		sma_commercial_seed_order( 902, 'processing', [ [ 100, 1, 80.0 ] ] );
		$out = $w['attribution']->recordForOrder( 902 );
		$recorded = $out->value()['recorded'];
		if ( count( $recorded ) !== 1 ) {
			throw new \Exception( 'one marketer attribution expected: ' . json_encode( $out->value() ) );
		}

		$record = $w['gateway']->readAttribution( (int) $recorded[0] );
		if ( $record['kind'] !== AttributionVocabulary::KIND_MARKETER
			|| (int) $record['party'] !== 30
			|| (int) $record['assignment'] < 1
			|| (int) $record['sponsorRep'] !== 55
			|| $record['sponsorType'] !== AgreementVocabulary::SPONSOR_REPRESENTATIVE ) {
			throw new \Exception( 'marketer attribution shape wrong: ' . json_encode( $record ) );
		}
	}

	public function testRepeatedEventsNeverDuplicate() {
		$w = $this->world();

		$w['affiliates']->enroll( 20 );
		$w['affiliateAgreements']->createAgreement( 10, 10, 20, [], [], AgreementVocabulary::STATUS_ACTIVE );

		sma_commercial_seed_order( 903, 'processing', [ [ 100, 1, 40.0 ] ] );
		$first  = $w['attribution']->recordForOrder( 903 );
		$second = $w['attribution']->recordForOrder( 903 );

		if ( count( $first->value()['recorded'] ) !== 1 ) {
			throw new \Exception( 'first scan must record exactly one' );
		}
		if ( count( $second->value()['recorded'] ) !== 0 ) {
			throw new \Exception( 're-scan must not create new records: ' . json_encode( $second->value() ) );
		}
		$item = $second->value()['items'][0];
		if ( $item['result'] !== 'existing' || (int) $item['attribution'] !== (int) $first->value()['recorded'][0] ) {
			throw new \Exception( 're-scan must report the existing record' );
		}

		// Multiple re-scans keep the count at one.
		$w['attribution']->recordForOrder( 903 );
		$ids = $w['gateway']->listAttributionIds( [ 'order' => 903 ] );
		if ( count( $ids ) !== 1 ) {
			throw new \Exception( 'duplicate prevention broken: ' . json_encode( $ids ) );
		}
	}

	public function testConflictingCandidatesProduceNoPrimary() {
		$w = $this->world();

		// BOTH an affiliate AND a marketer network qualify for product 100.
		$w['affiliates']->enroll( 20 );
		$w['affiliateAgreements']->createAgreement( 10, 10, 20, [], [], AgreementVocabulary::STATUS_ACTIVE );

		$w['marketers']->enroll( 30 );
		$ma = $w['marketerAgreements']->createAgreement(
			10, 10, 30, AgreementVocabulary::SPONSOR_VENDOR, [], [], AgreementVocabulary::STATUS_ACTIVE
		);
		$w['assignments']->createAssignment( 10, (int) $ma->value()['id'], 100, 30 );

		sma_commercial_seed_order( 904, 'processing', [ [ 100, 1, 60.0 ] ] );
		$out = $w['attribution']->recordForOrder( 904 );
		$recorded = $out->value()['recorded'];
		if ( count( $recorded ) !== 1 ) {
			throw new \Exception( 'exactly ONE conflict record expected: ' . json_encode( $out->value() ) );
		}

		$record = $w['gateway']->readAttribution( (int) $recorded[0] );
		if ( $record['kind'] !== AttributionVocabulary::KIND_CONFLICT
			|| (int) $record['party'] !== 0
			|| $record['fingerprint'] !== 'affiliate:20|marketer:30' ) {
			throw new \Exception( 'conflict record shape wrong: ' . json_encode( $record ) );
		}

		$events = array_map( static function ( $e ) {
			return $e->name();
		}, $w['dispatcher']->events );
		if ( ! in_array( AttributionVocabulary::EVENT_ATTRIBUTION_CONFLICT, $events, true ) ) {
			throw new \Exception( 'conflict event must be published' );
		}

		// Re-scan dedupes the conflict record (ids-only fingerprint).
		$again = $w['attribution']->recordForOrder( 904 );
		if ( count( $w['gateway']->listAttributionIds( [ 'order' => 904 ] ) ) !== 1 ) {
			throw new \Exception( 're-scan must not duplicate the conflict record' );
		}
		if ( $again->value()['items'][0]['result'] !== 'existing' ) {
			throw new \Exception( 're-scan must be frozen by the existing record' );
		}

		// A conflict record is NEVER a commission source: no cruel primary
		// party (party = 0) can be trusted downstream — asserted by shape.
		if ( $record['status'] !== AttributionVocabulary::ATTR_STATUS_ATTRIBUTED ) {
			throw new \Exception( 'conflict record should stay attributed-observed' );
		}
	}

	public function testEligibleProductsNarrowAffiliateScope() {
		$w = $this->world();

		$w['affiliates']->enroll( 20 );
		// Agreement covers ONLY product 101.
		$w['affiliateAgreements']->createAgreement(
			10, 10, 20, [ 'eligible_products' => [ 101 ] ], [], AgreementVocabulary::STATUS_ACTIVE
		);

		sma_commercial_seed_order( 905, 'processing', [ [ 100, 1, 10.0 ], [ 101, 1, 10.0 ] ] );
		$out = $w['attribution']->recordForOrder( 905 );
		$items = $out->value()['items'];
		$byProduct = [];
		foreach ( $items as $item ) {
			$byProduct[ $item['product'] ] = $item['result'];
		}
		if ( $byProduct[100] !== 'no_candidate' ) {
			throw new \Exception( 'uncovered product must have no candidate: ' . json_encode( $byProduct ) );
		}
		if ( $byProduct[101] !== 'recorded' ) {
			throw new \Exception( 'covered product must be recorded: ' . json_encode( $byProduct ) );
		}
	}

	public function testVoidRefusesWhenCommissionsExist() {
		$w = $this->world();

		$w['affiliates']->enroll( 20 );
		$w['affiliateAgreements']->createAgreement( 10, 10, 20, [ 'payer' => 'vendor' ], [], AgreementVocabulary::STATUS_ACTIVE );

		sma_commercial_seed_order( 906, 'completed', [ [ 100, 1, 50.0 ] ] );
		$rec = $w['attribution']->recordForOrder( 906 );
		$attributionId = (int) $rec->value()['recorded'][0];

		// Simulate one computed obligation for the order (the blocking
		// condition) — insert through the gateway directly.
		$obligation = $w['gateway']->insertCommission( [
			'order' => 906, 'product' => 100, 'attribution' => $attributionId, 'party' => 20,
			'level' => 0, 'agreement' => 1, 'mode' => 'additive', 'type' => 'fixed',
			'amount' => 5.0, 'payer' => 'vendor', 'payerVendor' => 10, 'payerRep' => 0,
			'funding' => 'resolved', 'pool' => 0.0, 'status' => 'calculated',
			'basis' => [], 'history' => [],
		] );
		if ( $obligation === null ) {
			throw new \Exception( 'fixture obligation insert failed' );
		}

		$void = $w['attribution']->voidForOrder( 906 );
		if ( $void->isSuccess() || $void->detail() !== 'void_blocked_by_commissions' ) {
			throw new \Exception( 'void must be refused once commissions exist: ' . json_encode( $void ) );
		}
		$still = $w['gateway']->readAttribution( $attributionId );
		if ( $still['status'] !== AttributionVocabulary::ATTR_STATUS_ATTRIBUTED ) {
			throw new \Exception( 'attribution must NOT be mutated past obligations' );
		}
	}

	public function testVoidCleansWhenNoObligations() {
		$w = $this->world();

		$w['affiliates']->enroll( 20 );
		$w['affiliateAgreements']->createAgreement( 10, 10, 20, [], [], AgreementVocabulary::STATUS_ACTIVE );

		sma_commercial_seed_order( 907, 'failed', [ [ 100, 1, 50.0 ] ] );
		$rec = $w['attribution']->recordForOrder( 907 );
		$attributionId = (int) $rec->value()['recorded'][0];

		$void = $w['attribution']->voidForOrder( 907 );
		if ( ! $void->isSuccess() ) {
			throw new \Exception( 'clean void failed: ' . $void->code() );
		}
		$record = $w['gateway']->readAttribution( $attributionId );
		if ( $record['status'] !== AttributionVocabulary::ATTR_STATUS_VOIDED ) {
			throw new \Exception( 'voided status expected: ' . json_encode( $record ) );
		}
		if ( count( $record['history'] ) !== 2 ) {
			throw new \Exception( 'lifecycle history must be append-only' );
		}
	}

	public function testRefundObservationMovesLifecycleOnly() {
		$w = $this->world();

		$w['affiliates']->enroll( 20 );
		$w['affiliateAgreements']->createAgreement( 10, 10, 20, [ 'payer' => 'vendor' ], [], AgreementVocabulary::STATUS_ACTIVE );

		sma_commercial_seed_order( 908, 'completed', [ [ 100, 1, 50.0 ] ] );
		$rec = $w['attribution']->recordForOrder( 908 );
		$attributionId = (int) $rec->value()['recorded'][0];

		// A computed obligation in 'pending_funding' + one 'registered'.
		$pending = $w['gateway']->insertCommission( [
			'order' => 908, 'product' => 100, 'attribution' => $attributionId, 'party' => 20,
			'level' => 0, 'agreement' => 1, 'mode' => 'additive', 'type' => 'fixed',
			'amount' => 5.0, 'payer' => 'vendor', 'payerVendor' => 10, 'payerRep' => 0,
			'funding' => 'resolved', 'pool' => 0.0, 'status' => 'calculated',
			'basis' => [], 'history' => [],
		] );
		$registered = $w['gateway']->insertCommission( [
			'order' => 908, 'product' => 100, 'attribution' => $attributionId, 'party' => 20,
			'level' => 0, 'agreement' => 1, 'mode' => 'additive', 'type' => 'fixed',
			'amount' => 8.0, 'payer' => 'vendor', 'payerVendor' => 10, 'payerRep' => 0,
			'funding' => 'resolved', 'pool' => 0.0, 'status' => 'registered',
			'basis' => [], 'history' => [],
		] );

		$observed = $w['attribution']->observeRefund( 908, 12345 );
		if ( ! $observed->isSuccess() ) {
			throw new \Exception( 'refund observation failed: ' . $observed->code() );
		}

		$attr = $w['gateway']->readAttribution( $attributionId );
		if ( $attr['status'] !== AttributionVocabulary::ATTR_STATUS_REFUND ) {
			throw new \Exception( 'attribution must become refund_observed: ' . json_encode( $attr ) );
		}

		$caught = 0;
		foreach ( $observed->value()['commissions'] as $cid ) {
			$comm = $w['gateway']->readCommission( (int) $cid );
			if ( (int) $cid === (int) $registered ) {
				// A REGISTERED obligation is annotated, never reflown.
				if ( $comm['status'] !== AttributionVocabulary::COMM_STATUS_REGISTERED ) {
					throw new \Exception( 'registered obligations must NEVER be re-statused by refund observation' );
				}
				$caught = 1;
			} elseif ( $comm['status'] === AttributionVocabulary::COMM_STATUS_REFUND_OBSERVED ) {
				$caught = 2;
			}
		}
		if ( $caught === 0 ) {
			throw new \Exception( 'no commission refund observation happened' );
		}

		// No amount was recalculated or negated by the refund flow.
		$pendingRecord = $w['gateway']->readCommission( (int) $pending );
		if ( (float) $pendingRecord['amount'] !== 5.0 ) {
			throw new \Exception( 'refund observation must never mutate amounts' );
		}
	}

	public function testHistoricalIntegrityAgainstAgreementChange() {
		$w = $this->world();

		$w['affiliates']->enroll( 20 );
		$agreement = $w['affiliateAgreements']->createAgreement( 10, 10, 20, [], [], AgreementVocabulary::STATUS_ACTIVE );
		$agreementId = (int) $agreement->value()['id'];

		sma_commercial_seed_order( 909, 'processing', [ [ 100, 1, 20.0 ] ] );
		$rec = $w['attribution']->recordForOrder( 909 );
		$attributionId = (int) $rec->value()['recorded'][0];

		// The agreement is later terminated: attribution stays intact.
		$change = $w['affiliateAgreements']->changeStatus( 10, $agreementId, AgreementVocabulary::STATUS_TERMINATED );
		if ( ! $change->isSuccess() ) {
			throw new \Exception( 'agreement termination failed in fixture' );
		}

		$again = $w['attribution']->recordForOrder( 909 );
		if ( $again->value()['items'][0]['result'] !== 'existing' ) {
			throw new \Exception( 're-scan must remain frozen at the historical record' );
		}
		$record = $w['gateway']->readAttribution( $attributionId );
		if ( (int) $record['agreement'] !== $agreementId
			|| $record['status'] !== AttributionVocabulary::ATTR_STATUS_ATTRIBUTED ) {
			throw new \Exception( 'agreement changes must never silently rewrite historical attribution' );
		}
		if ( $record['fingerprint'] !== 'affiliate:20' ) {
			throw new \Exception( 'fingerprint integrity broken' );
		}
	}

	public function testParticipantViewIsolation() {
		$w = $this->world();

		$w['affiliates']->enroll( 20 );
		$w['affiliateAgreements']->createAgreement( 10, 10, 20, [], [], AgreementVocabulary::STATUS_ACTIVE );
		sma_commercial_seed_order( 910, 'processing', [ [ 100, 1, 20.0 ] ] );
		$rec = $w['attribution']->recordForOrder( 910 );
		$attributionId = (int) $rec->value()['recorded'][0];

		// The participant sees own records.
		$own = $w['attribution']->listForParticipant( 20, 20 );
		if ( ! $own->isSuccess() || $own->value()['total'] !== 1 ) {
			throw new \Exception( 'participant must see own attribution' );
		}

		// Foreign authenticated identity sees nothing.
		$foreign = $w['attribution']->listForParticipant( 31, 20 );
		if ( $foreign->isSuccess() || $foreign->code() !== AttributionVocabulary::ERR_NOT_AUTHORIZED ) {
			throw new \Exception( 'cross-participant listing must be refused' );
		}

		// Admin owns the total view.
		$admin = $w['attribution']->listForParticipant( 1, 20 );
		if ( ! $admin->isSuccess() || $admin->value()['total'] !== 1 ) {
			throw new \Exception( 'administrator must read any record' );
		}

		// Ownership-narrowed single read.
		$single = $w['attribution']->readAttribution( 20, $attributionId );
		if ( ! $single->isSuccess() ) {
			throw new \Exception( 'owner single read refused' );
		}
		$foreignSingle = $w['attribution']->readAttribution( 31, $attributionId );
		if ( $foreignSingle->isSuccess() || $foreignSingle->code() !== AttributionVocabulary::ERR_NOT_AUTHORIZED ) {
			throw new \Exception( 'foreign single read must be refused' );
		}

		// Unknown ids never leak.
		$unknown = $w['attribution']->readAttribution( 1, 424242 );
		if ( $unknown->isSuccess() || $unknown->code() !== AttributionVocabulary::ERR_UNKNOWN_ATTRIBUTION ) {
			throw new \Exception( 'unknown id must 404-style fail' );
		}
	}
}

/**
 * Reflection-based test runner (test* methods, self-declared only).
 */
final class AttributionRunner {

	/**
	 * @return int
	 */
	public function run() {
		$total    = 0;
		$allPassed = [];
		$allFailed = [];

		$classes = [ AttributionSuiteTests::class ];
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

		return count( $allFailed ) > 0 ? SMA_ATTR_EXIT_FAILURE : SMA_ATTR_EXIT_OK;
	}
}

exit( ( new AttributionRunner() )->run() );
