<?php
/**
 * Framework-free runner for the Phase 5 commercial MARKETERS suite.
 *
 * Covers (P5 §9 — marketers): independent identity/lifecycle, the
 * CONFIGURABLE parent/child hierarchy (config-driven depth + titles, never
 * hard-coded), cycle-free parent chains, direct-parent authorization,
 * vendor-sponsored vs representative-sponsored agreements (incl. the
 * existence-only product gate for representative sponsorship — unresolved
 * owner policy documented), product assignment uniqueness within one
 * network (root, product), the reassignment gate (end → pending
 * outstanding → ERR_OUTSTANDING → resolve → re-create), groomed
 * eligibility restriction and visibility isolation.
 *
 * NO commission computation, attribution, settlement or payout behavior
 * is claimed or tested — terms/assignments are representation only.
 *
 * Usage:
 *   php tests/unit/run-commercial-marketers.php
 *
 * Exit codes: 0 all passed, 1 one or more failures, 2 non-CLI context.
 *
 * @package SMA\Tests\Unit
 */

namespace SMA\Tests\Unit;

use SMA\Commercial\Marketers\MarketerEnrollmentService;
use SMA\Commercial\Marketers\MarketerAgreementService;
use SMA\Commercial\Marketers\NetworkAssignmentService;
use SMA\Commercial\Marketers\MarketersModule;
use SMA\Commercial\Shared\AgreementVocabulary;
use SMA\Commercial\Shared\CommercialGateway;
use SMA\Core\Events\EventDispatcherInterface;
use SMA\Core\Events\EventResult;
use SMA\Core\Modules\ModuleManager;

const SMA_MKT_EXIT_OK      = 0;
const SMA_MKT_EXIT_FAILURE = 1;
const SMA_MKT_EXIT_ENV     = 2;

if ( PHP_SAPI !== 'cli' ) {
	fwrite( STDERR, "CLI only.\n" );
	exit( SMA_MKT_EXIT_ENV );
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
	] as $dir ) {
		foreach ( glob( $dir . '*.php' ) as $file ) {
			require_once $file;
		}
	}
}

if ( ! class_exists( RecordingDispatcher::class ) ) {
	/**
	 * Records every dispatched event (ids-only payloads asserted).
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

class MarketerSuiteTests {

	/**
	 * Fresh world: vendor 10 (owns product 100); reps 30/31; marketers
	 * enrolled per test; foreign 40; admin 1.
	 *
	 * @return array{dispatcher: RecordingDispatcher, gateway: CommercialGateway, enrollment: MarketerEnrollmentService, agreements: MarketerAgreementService, assignments: NetworkAssignmentService}
	 */
	private function world() {
		sma_commercial_reset();
		sma_commercial_seed_role( 'seller', [ 'synergyAgent' => true ] );
		sma_commercial_seed_role( 'representative', [] );
		sma_commercial_seed_user( 10, [ 'seller' ] );
		sma_commercial_seed_user( 30, [ 'representative' ] );
		sma_commercial_seed_user( 31, [ 'representative' ] );
		sma_commercial_seed_user( 40, [] );
		sma_commercial_seed_user( 1, [ 'administrator' ], [ 'manage_options' => true ] );
		// P7.2 fail-closed repair: the enrolled network members (20-23)
		// MUST exist on the host platform — gateway->userExists() no
		// longer admits missing users (a WP get_userdata() null/false
		// used to pass the old `!== false` probe).
		sma_commercial_seed_user( 20, [] );
		sma_commercial_seed_user( 21, [] );
		sma_commercial_seed_user( 22, [] );
		sma_commercial_seed_user( 23, [] );
		sma_commercial_seed_post( 100, 'product', 10 );
		sma_commercial_seed_post( 101, 'product', 10 );
		$GLOBALS['sma_com_options']['synergy_representative_setting'] = [ 'representative_permitted_admin_roles' => [ [ 'id' => 'seller' ] ] ];
		$GLOBALS['sma_com_options']['sma_commercial_modules']               = [ 'representatives' => false, 'affiliates' => false, 'marketers' => true ];

		$dispatcher  = new RecordingDispatcher();
		$gateway     = new CommercialGateway();
		$enrollment  = new MarketerEnrollmentService( $dispatcher, $gateway );
		$agreements  = new MarketerAgreementService( $dispatcher, $gateway, $enrollment );
		$assignments = new NetworkAssignmentService( $dispatcher, $gateway, $agreements );

		return [
			'dispatcher'  => $dispatcher,
			'gateway'     => $gateway,
			'enrollment'  => $enrollment,
			'agreements'  => $agreements,
			'assignments' => $assignments,
		];
	}

	/* ---- Module contract ---- */

	public function testModuleRegistersThreeServices() {
		$w       = $this->world();
		$manager = new ModuleManager( $w['dispatcher'], null, null );
		$module  = new MarketersModule( $w['dispatcher'], $w['gateway'] );
		$reg     = $manager->register( $module );
		if ( ! $reg->succeeded() ) {
			throw new \Exception( 'register refused: ' . $reg->errorCode() );
		}
		$ids = $manager->serviceRegistry()->ids();
		foreach ( [ MarketersModule::SERVICE_ENROLLMENT, MarketersModule::SERVICE_AGREEMENTS, MarketersModule::SERVICE_ASSIGNMENTS ] as $id ) {
			if ( ! in_array( $id, $ids, true ) ) {
				throw new \Exception( 'missing service: ' . $id );
			}
		}
	}

	/* ---- Identity + hierarchy ---- */

	public function testEnrollHappyPathAndCrossCategory() {
		$w = $this->world();

		$out = $w['enrollment']->enroll( 40 );
		if ( ! $out->isSuccess() || $out->value()['status'] !== AgreementVocabulary::ENROLLMENT_ACTIVE ) {
			throw new \Exception( 'enroll refused: ' . var_export( $out->code(), true ) );
		}
		$profile = $w['gateway']->enrollmentProfile( 40, CommercialGateway::META_MARKETER );
		if ( $profile === null || (int) $profile['parent'] !== 0 || (int) $profile['level'] !== 0 ) {
			throw new \Exception( 'new marketer must be an unlinked network root' );
		}

		// Duplicate refused.
		$dup = $w['enrollment']->enroll( 40 );
		if ( $dup->isSuccess() || $dup->code() !== AgreementVocabulary::ERR_DUPLICATE_ENROLLMENT ) {
			throw new \Exception( 'duplicate enrollment must be refused' );
		}

		// Representative role → cross category.
		$rep = $w['enrollment']->enroll( 30 );
		if ( $rep->isSuccess() || $rep->code() !== AgreementVocabulary::ERR_CROSS_CATEGORY ) {
			throw new \Exception( 'representative must be cross-category refused' );
		}
	}

	public function testParentLinkRequiresEligibleParent() {
		$w = $this->world();
		$w['enrollment']->enroll( 40 );

		// Non-eligible parent (a plain seller user — no marketer profile,
		// no representative role).
		$bad = $w['enrollment']->setParent( 40, 40, 10 );
		if ( $bad->isSuccess() || $bad->code() !== AgreementVocabulary::ERR_INVALID_SPONSOR ) {
			throw new \Exception( 'non-eligible parent must be refused: ' . var_export( $bad->code(), true ) );
		}

		// Missing parent user.
		$missing = $w['enrollment']->setParent( 40, 40, 999 );
		if ( $missing->isSuccess() || $missing->code() !== AgreementVocabulary::ERR_INVALID_SPONSOR ) {
			throw new \Exception( 'missing parent must be refused' );
		}

		// Eligible: representative may parent (representation foundation).
		$ok = $w['enrollment']->setParent( 40, 40, 30 );
		if ( ! $ok->isSuccess() ) {
			throw new \Exception( 'rep parenting refused: ' . $ok->code() . '/' . $ok->detail() );
		}

		// Detach back to network root.
		$detach = $w['enrollment']->setParent( 40, 40, 0 );
		if ( ! $detach->isSuccess() || $detach->value()['parent'] !== 0 ) {
			throw new \Exception( 'detach to root must be allowed: ' . $detach->code() );
		}
	}

	public function testHierarchyIsConfigDriven() {
		$w = $this->world();

		// Defaults (no config option): unlimited depth, no titles.
		$config = $w['enrollment']->hierarchyConfig();
		if ( $config['max_depth'] !== null || $config['titles'] !== [] ) {
			throw new \Exception( 'absent config must be null-depth/empty titles: ' . json_encode( $config ) );
		}

		// Admin sets depth 2 + titles.
		$set = $w['enrollment']->setHierarchyConfig( 1, 2, [
			[ 'level' => 1, 'title' => 'Team Lead' ],
			[ 'level' => 2, 'title' => 'Agent' ],
		] );
		if ( ! $set->isSuccess() ) {
			throw new \Exception( 'setHierarchyConfig refused: ' . $set->code() . '/' . $set->detail() );
		}
		if ( $set->value()['max_depth'] !== 2 || $set->value()['titles'][1] !== 'Team Lead' ) {
			throw new \Exception( 'config roundtrip mismatch: ' . json_encode( $set->value() ) );
		}

		// Non-admin refused.
		$out = $w['enrollment']->setHierarchyConfig( 40, 3, null );
		if ( $out->isSuccess() || $out->code() !== AgreementVocabulary::ERR_NOT_AUTHORIZED ) {
			throw new \Exception( 'non-admin hierarchy config must be refused' );
		}
	}

	public function testChainCycleAndDepthEnforcement() {
		$w = $this->world();
		$w['enrollment']->enroll( 20 );
		$w['enrollment']->enroll( 21 );
		$w['enrollment']->enroll( 22 );

		// Build 20 -> 21 -> 22 chain (parent links; actor = child).
		$a = $w['enrollment']->setParent( 21, 21, 20 );
		if ( ! $a->isSuccess() ) {
			throw new \Exception( 'first link refused: ' . $a->code() . '/' . $a->detail() );
		}
		$b = $w['enrollment']->setParent( 22, 22, 21 );
		if ( ! $b->isSuccess() ) {
			throw new \Exception( 'second link refused: ' . $b->code() . '/' . $b->detail() );
		}

		// Cycle: making 20 a child of 22 would close the loop.
		$loop = $w['enrollment']->setParent( 20, 20, 22 );
		if ( $loop->isSuccess() || $loop->code() !== AgreementVocabulary::ERR_CYCLE ) {
			throw new \Exception( 'cycle must be refused: ' . var_export( $loop->code(), true ) );
		}

		// Depth: max_depth 2 — a third level is beyond it.
		$GLOBALS['sma_com_options']['sma_marketer_hierarchy'] = [ 'max_depth' => 2, 'titles' => [] ];
		$w['enrollment']->enroll( 23 );
		$deep = $w['enrollment']->setParent( 23, 23, 22 );
		if ( $deep->isSuccess() || $deep->code() !== AgreementVocabulary::ERR_DEPTH ) {
			throw new \Exception( 'beyond-depth link must be refused: ' . var_export( $deep->code(), true ) );
		}
	}

	public function testRepresentativeParentingAndChildListing() {
		$w = $this->world();
		$w['enrollment']->enroll( 20 );
		$w['enrollment']->enroll( 21 );

		// A representative may parent marketers (representation foundation).
		$ok = $w['enrollment']->setParent( 20, 20, 30 );
		if ( ! $ok->isSuccess() ) {
			throw new \Exception( 'rep parenting refused: ' . $ok->code() . '/' . $ok->detail() );
		}

		// Grandchild under 20 (now level 1).
		$ok2 = $w['enrollment']->setParent( 21, 21, 20 );
		if ( ! $ok2->isSuccess() ) {
			throw new \Exception( 'link under marketer refused: ' . $ok2->code() );
		}
		if ( (int) $w['gateway']->enrollmentProfile( 21, CommercialGateway::META_MARKETER )['level'] !== 2 ) {
			throw new \Exception( 'level under a rep-rooted chain must be 2' );
		}

		// The DIRECT parent may list children; others may not.
		$list = $w['enrollment']->listChildren( 30, 20 );
		if ( ! $list->isSuccess() || count( $list->value()['children'] ) !== 1 ) {
			throw new \Exception( 'direct-parent child listing failed: ' . json_encode( $list->value() ) );
		}
		$stranger = $w['enrollment']->listChildren( 40, 20 );
		if ( $stranger->isSuccess() || $stranger->code() !== AgreementVocabulary::ERR_NOT_AUTHORIZED ) {
			throw new \Exception( 'stranger child listing must be refused' );
		}
	}

	/* ---- Agreements ---- */

	public function testVendorSponsoredAgreementWithCatalogueGate() {
		$w = $this->world();
		$w['enrollment']->enroll( 20 );

		$out = $w['agreements']->createAgreement( 10, 10, 20, AgreementVocabulary::SPONSOR_VENDOR, [
			'eligible_products' => [ 100 ],
			'payer'             => 'vendor',
		], [], AgreementVocabulary::STATUS_ACTIVE );
		if ( ! $out->isSuccess() ) {
			throw new \Exception( 'vendor agreement refused: ' . $out->code() . '/' . $out->detail() );
		}
		if ( $out->value()['sponsor_type'] !== AgreementVocabulary::SPONSOR_VENDOR ) {
			throw new \Exception( 'sponsor type must be vendor' );
		}

		// Foreign catalogue product (exists, owned by a non-seller user);
		// id 900 avoids the stub's auto-increment (agreement) ids.
		sma_commercial_seed_post( 900, 'product', 99 );
		$bad = $w['agreements']->createAgreement( 10, 10, 20, AgreementVocabulary::SPONSOR_VENDOR, [
			'eligible_products' => [ 900 ],
		] );
		if ( $bad->isSuccess() || $bad->code() !== AgreementVocabulary::ERR_NOT_AUTHORIZED ) {
			throw new \Exception( 'foreign catalogue must be refused: ' . var_export( $bad->code(), true ) );
		}
	}

	public function testRepresentativeSponsoredAgreementExistenceOnlyGate() {
		$w = $this->world();
		$w['enrollment']->enroll( 20 );

		// Representative-sponsor: existence-only gate; the rep owns no
		// catalogue, products merely need to exist (documented unresolved
		// delegation policy exercised verbatim).
		$out = $w['agreements']->createAgreement( 30, 30, 20, AgreementVocabulary::SPONSOR_REPRESENTATIVE, [
			'eligible_products' => [ 100, 101 ],
		], [], AgreementVocabulary::STATUS_ACTIVE );
		if ( ! $out->isSuccess() ) {
			throw new \Exception( 'rep agreement refused: ' . $out->code() . '/' . $out->detail() );
		}

		// Non-existent product still refused.
		$bad = $w['agreements']->createAgreement( 30, 30, 20, AgreementVocabulary::SPONSOR_REPRESENTATIVE, [
			'eligible_products' => [ 999 ],
		] );
		if ( $bad->isSuccess() || $bad->code() !== AgreementVocabulary::ERR_INVALID_VENDOR ) {
			throw new \Exception( 'missing product must be refused: ' . var_export( $bad->code(), true ) );
		}

		// A plain seller user cannot act as representative sponsor.
		$bad2 = $w['agreements']->createAgreement( 10, 10, 20, AgreementVocabulary::SPONSOR_REPRESENTATIVE, [] );
		if ( $bad2->isSuccess() || $bad2->code() !== AgreementVocabulary::ERR_INVALID_SPONSOR ) {
			throw new \Exception( 'non-rep representative-sponsor must be refused: ' . var_export( $bad2->code(), true ) );
		}
	}

	public function testPartyMustBeActiveMarketerAndOneActivePerAuthority() {
		$w = $this->world();

		// Not enrolled.
		$out = $w['agreements']->createAgreement( 10, 10, 20, AgreementVocabulary::SPONSOR_VENDOR );
		if ( $out->isSuccess() || $out->code() !== AgreementVocabulary::ERR_INVALID_PARTY ) {
			throw new \Exception( 'un-enrolled party refused' );
		}

		$w['enrollment']->enroll( 20 );
		$a = $w['agreements']->createAgreement( 10, 10, 20, AgreementVocabulary::SPONSOR_VENDOR, [], [], AgreementVocabulary::STATUS_ACTIVE );
		if ( ! $a->isSuccess() ) {
			throw new \Exception( 'first active agreement refused: ' . $a->code() );
		}
		$dup = $w['agreements']->createAgreement( 10, 10, 20, AgreementVocabulary::SPONSOR_VENDOR, [], [], AgreementVocabulary::STATUS_ACTIVE );
		if ( $dup->isSuccess() || $dup->code() !== AgreementVocabulary::ERR_OVERLAPPING_ACTIVE ) {
			throw new \Exception( 'duplicate active (authority, party) must be refused' );
		}
	}

	public function testAgreementTransitionsAndPartyNoMutate() {
		$w = $this->world();
		$w['enrollment']->enroll( 20 );
		$a  = $w['agreements']->createAgreement( 10, 10, 20, AgreementVocabulary::SPONSOR_VENDOR );
		$id = $a->value()['id'];

		$act = $w['agreements']->changeStatus( 10, $id, AgreementVocabulary::STATUS_ACTIVE );
		if ( ! $act->isSuccess() ) {
			throw new \Exception( 'draft->active refused: ' . $act->code() );
		}

		// The marketer party CANNOT mutate status, but CAN read.
		$party = $w['agreements']->changeStatus( 20, $id, AgreementVocabulary::STATUS_SUSPENDED );
		if ( $party->isSuccess() || $party->code() !== AgreementVocabulary::ERR_NOT_AUTHORIZED ) {
			throw new \Exception( 'party must not mutate status' );
		}
		$read = $w['agreements']->readAgreement( 20, $id );
		if ( ! $read->isSuccess() ) {
			throw new \Exception( 'party read refused: ' . $read->code() );
		}

		// Foreign actor learns nothing about transitions either.
		$foreign = $w['agreements']->changeStatus( 40, $id, AgreementVocabulary::STATUS_SUSPENDED );
		if ( $foreign->isSuccess() || $foreign->code() !== AgreementVocabulary::ERR_NOT_AUTHORIZED ) {
			throw new \Exception( 'foreign transition must be refused' );
		}
	}

	/* ---- Assignments ---- */

	public function testAssignmentUniquenessWithinNetwork() {
		$w = $this->world();
		$w['enrollment']->enroll( 20 );
		$a  = $w['agreements']->createAgreement( 10, 10, 20, AgreementVocabulary::SPONSOR_VENDOR, [], [], AgreementVocabulary::STATUS_ACTIVE );
		$id = $a->value()['id'];

		$first = $w['assignments']->createAssignment( 10, $id, 100 );
		if ( ! $first->isSuccess() ) {
			throw new \Exception( 'first assignment refused: ' . $first->code() . '/' . $first->detail() );
		}
		if ( (int) $first->value()['root_id'] !== 20 || (int) $first->value()['product_id'] !== 100 ) {
			throw new \Exception( 'assignment shape mismatch: ' . json_encode( $first->value() ) );
		}

		// Same (root=20, product=100): active overlap conflict.
		$second = $w['assignments']->createAssignment( 10, $id, 100 );
		if ( $second->isSuccess() || $second->code() !== AgreementVocabulary::ERR_PRODUCT_CONFLICT ) {
			throw new \Exception( 'overlap (root, product) must conflict: ' . var_export( $second->code(), true ) );
		}

		// A DIFFERENT product in the same network is fine.
		$other = $w['assignments']->createAssignment( 10, $id, 101 );
		if ( ! $other->isSuccess() ) {
			throw new \Exception( 'second product refused: ' . $other->code() );
		}

		// Approval vocabulary only: draft agreements produce no assignments.
		$w['enrollment']->enroll( 21 );
		$draft = $w['agreements']->createAgreement( 10, 10, 21, AgreementVocabulary::SPONSOR_VENDOR );
		$d2    = $w['assignments']->createAssignment( 10, $draft->value()['id'], 100 );
		if ( $d2->isSuccess() || $d2->code() !== AgreementVocabulary::ERR_INVALID_STATUS ) {
			throw new \Exception( 'draft agreement must reject assignments: ' . var_export( $d2->code(), true ) );
		}
	}

	public function testReassignmentGateOutstandingThenResolve() {
		$w = $this->world();
		$w['enrollment']->enroll( 20 );
		$a  = $w['agreements']->createAgreement( 10, 10, 20, AgreementVocabulary::SPONSOR_VENDOR, [], [], AgreementVocabulary::STATUS_ACTIVE );
		$id = $a->value()['id'];

		$first = $w['assignments']->createAssignment( 10, $id, 100 );
		$asmt  = (int) $first->value()['id'];

		// End (vendor): outstanding becomes pending.
		$end = $w['assignments']->endAssignment( 10, $asmt );
		if ( ! $end->isSuccess() || $end->value()['outstanding'] !== AgreementVocabulary::OUTSTANDING_PENDING ) {
			throw new \Exception( 'end must set pending outstanding: ' . $end->code() );
		}

		// Re-create now blocked by the outstanding state.
		$blocked = $w['assignments']->createAssignment( 10, $id, 100 );
		if ( $blocked->isSuccess() || $blocked->code() !== AgreementVocabulary::ERR_OUTSTANDING ) {
			throw new \Exception( 'pending outstanding must block reassignment: ' . var_export( $blocked->code(), true ) );
		}

		// Only the vendor/admin (never the network root) resolves.
		$rootTry = $w['assignments']->resolveOutstanding( 20, $asmt );
		if ( $rootTry->isSuccess() || $rootTry->code() !== AgreementVocabulary::ERR_NOT_AUTHORIZED ) {
			throw new \Exception( 'network root must not resolve outstanding' );
		}
		$resolved = $w['assignments']->resolveOutstanding( 10, $asmt );
		if ( ! $resolved->isSuccess() ) {
			throw new \Exception( 'vendor resolve refused: ' . $resolved->code() );
		}

		// Now re-creation succeeds (fresh active assignment).
		$again = $w['assignments']->createAssignment( 10, $id, 100 );
		if ( ! $again->isSuccess() ) {
			throw new \Exception( 're-creation after resolve refused: ' . $again->code() );
		}

		// Event names cover the full lifecycle.
		$names = [];
		foreach ( $w['dispatcher']->events as $event ) {
			$names[] = $event->name();
		}
		foreach ( [ 'commercial.assignment.created', 'commercial.assignment.ended', 'commercial.assignment.resolved' ] as $wanted ) {
			if ( ! in_array( $wanted, $names, true ) ) {
				throw new \Exception( 'missing lifecycle event: ' . $wanted );
			}
		}
	}

	public function testEligibilityRestrictionEnforced() {
		$w = $this->world();
		$w['enrollment']->enroll( 20 );
		$a  = $w['agreements']->createAgreement( 10, 10, 20, AgreementVocabulary::SPONSOR_VENDOR, [
			'eligible_products' => [ 100 ],
		], [], AgreementVocabulary::STATUS_ACTIVE );
		$id = $a->value()['id'];

		// Product 101 exists + is vendor-owned but NOT eligible.
		$out = $w['assignments']->createAssignment( 10, $id, 101 );
		if ( $out->isSuccess() || $out->code() !== AgreementVocabulary::ERR_NOT_AUTHORIZED ) {
			throw new \Exception( 'non-eligible product must be refused: ' . var_export( $out->code(), true ) );
		}

		// Foreign-owned product (vendor 99) refused as well; id 900 avoids
		// the stub's auto-increment (agreement) ids.
		sma_commercial_seed_post( 900, 'product', 99 );
		$out2 = $w['assignments']->createAssignment( 10, $id, 900 );
		if ( $out2->isSuccess() || $out2->code() !== AgreementVocabulary::ERR_NOT_AUTHORIZED ) {
			throw new \Exception( 'foreign-owned product must be refused' );
		}
	}

	public function testAssignmentVisibilityIsolation() {
		$w = $this->world();
		$w['enrollment']->enroll( 20 );
		$w['enrollment']->enroll( 21 );
		$a   = $w['agreements']->createAgreement( 10, 10, 20, AgreementVocabulary::SPONSOR_VENDOR, [], [], AgreementVocabulary::STATUS_ACTIVE );
		$id1 = $a->value()['id'];
		$w['assignments']->createAssignment( 10, $id1, 100 );

		// The network root sees its assignments.
		$root = $w['assignments']->listAssignments( 20, 20 );
		if ( ! $root->isSuccess() || count( $root->value() ) !== 1 ) {
			throw new \Exception( 'root listing failed' );
		}

		// Its DIRECT parent (a representative) may view; strangers may not.
		$w['enrollment']->setParent( 20, 20, 30 );
		$parent = $w['assignments']->listAssignments( 30, 20 );
		if ( ! $parent->isSuccess() ) {
			throw new \Exception( 'direct parent listing refused: ' . $parent->code() );
		}
		$stranger = $w['assignments']->listAssignments( 40, 20 );
		if ( $stranger->isSuccess() || $stranger->code() !== AgreementVocabulary::ERR_NOT_AUTHORIZED ) {
			throw new \Exception( 'stranger listing must be refused' );
		}

		// A second network (root 21) sees nothing.
		$w['agreements']->createAgreement( 10, 10, 21, AgreementVocabulary::SPONSOR_VENDOR, [], [], AgreementVocabulary::STATUS_ACTIVE );
		$other = $w['assignments']->listAssignments( 21, 21 );
		if ( ! $other->isSuccess() || count( $other->value() ) !== 0 ) {
			throw new \Exception( 'empty network list must not leak' );
		}
	}

	public function testModuleDisabledFailsClosedEverywhere() {
		$w = $this->world();
		$GLOBALS['sma_com_options']['sma_commercial_modules'] = [ 'representatives' => false, 'affiliates' => false, 'marketers' => false ];

		$out = $w['enrollment']->enroll( 20 );
		if ( $out->isSuccess() || $out->code() !== AgreementVocabulary::ERR_MODULE_DISABLED ) {
			throw new \Exception( 'disabled enrollment must fail closed' );
		}
		$out = $w['agreements']->createAgreement( 10, 10, 20, AgreementVocabulary::SPONSOR_VENDOR );
		if ( $out->isSuccess() || $out->code() !== AgreementVocabulary::ERR_MODULE_DISABLED ) {
			throw new \Exception( 'disabled agreements must fail closed' );
		}
		$out = $w['assignments']->createAssignment( 10, 1, 100 );
		if ( $out->isSuccess() || $out->code() !== AgreementVocabulary::ERR_MODULE_DISABLED ) {
			throw new \Exception( 'disabled assignments must fail closed' );
		}
	}
}

/* ------------------------------------------------------------------ Run -- */

if ( ! function_exists( 'sma_mkt_run_suite' ) ) {
	/**
	 * @return int
	 */
	function sma_mkt_run_suite() {
		$classes = [ MarketerSuiteTests::class ];

		$allPassed = [];
		$allFailed = [];
		$total     = 0;

		echo "SMA Commercial Marketers suite (Phase 5, WP-free)\n";
		echo str_repeat( '-', 60 ) . "\n";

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

		return count( $allFailed ) > 0 ? SMA_MKT_EXIT_FAILURE : SMA_MKT_EXIT_OK;
	}
}

exit( sma_mkt_run_suite() );
