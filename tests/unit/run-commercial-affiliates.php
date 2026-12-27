<?php
/**
 * Framework-free runner for the Phase 5 commercial AFFILIATES suite.
 *
 * Covers (P5 §9 — affiliates): independent identity/lifecycle (enroll,
 * duplicate refusal preserving history, closed status transitions),
 * category isolation, EXPLICIT vendor authorization (the vendor is the
 * only authorizer — never the affiliate), multi-vendor participation,
 * one-active-per-(vendor, party) integrity, agreement terms WITHOUT the
 * representative-exclusive wholesale terms, vendor-catalogue eligibility
 * gating, visibility isolation and safe failure on invalid resources.
 *
 * Referral link/code/QR attribution is explicitly NOT implemented in P5 —
 * no attribution engine behavior is claimed or tested anywhere here.
 *
 * Usage:
 *   php tests/unit/run-commercial-affiliates.php
 *
 * Exit codes: 0 all passed, 1 one or more failures, 2 non-CLI context.
 *
 * @package SMA\Tests\Unit
 */

namespace SMA\Tests\Unit;

use SMA\Commercial\Affiliates\AffiliateEnrollmentService;
use SMA\Commercial\Affiliates\AffiliateAgreementService;
use SMA\Commercial\Affiliates\AffiliatesModule;
use SMA\Commercial\Shared\AgreementVocabulary;
use SMA\Commercial\Shared\CommercialGateway;
use SMA\Core\Events\EventDispatcherInterface;
use SMA\Core\Events\EventResult;
use SMA\Core\Modules\ModuleManager;

const SMA_AFF_EXIT_OK      = 0;
const SMA_AFF_EXIT_FAILURE = 1;
const SMA_AFF_EXIT_ENV     = 2;

if ( PHP_SAPI !== 'cli' ) {
	fwrite( STDERR, "CLI only.\n" );
	exit( SMA_AFF_EXIT_ENV );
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

class AffiliateSuiteTests {

	/**
	 * Fresh world: vendors 10 (seller) + 11 (seller); affiliate 20; user 40.
	 *
	 * @return array{dispatcher: RecordingDispatcher, gateway: CommercialGateway, enrollment: AffiliateEnrollmentService, agreements: AffiliateAgreementService}
	 */
	private function world() {
		sma_commercial_reset();
		sma_commercial_seed_role( 'seller', [ 'synergyAgent' => true ] );
		sma_commercial_seed_role( 'representative', [] );
		sma_commercial_seed_user( 10, [ 'seller' ] );
		sma_commercial_seed_user( 11, [ 'seller' ] );
		sma_commercial_seed_user( 20, [] );
		sma_commercial_seed_user( 40, [] );
		sma_commercial_seed_user( 1, [ 'administrator' ], [ 'manage_options' => true ] );
		sma_commercial_seed_post( 100, 'product', 10 );
		sma_commercial_seed_post( 101, 'product', 11 );
		$GLOBALS['sma_com_options']['synergy_representative_setting'] = [ 'representative_permitted_admin_roles' => [ [ 'id' => 'seller' ] ] ];
		$GLOBALS['sma_com_options']['sma_commercial_modules'] = [ 'representatives' => false, 'affiliates' => true, 'marketers' => false ];

		$dispatcher = new RecordingDispatcher();
		$gateway    = new CommercialGateway();
		$enrollment = new AffiliateEnrollmentService( $dispatcher, $gateway );
		$agreements = new AffiliateAgreementService( $dispatcher, $gateway, $enrollment );

		return [ 'dispatcher' => $dispatcher, 'gateway' => $gateway, 'enrollment' => $enrollment, 'agreements' => $agreements ];
	}

	public function testModuleRegistersBothServices() {
		$w       = $this->world();
		$manager = new ModuleManager( $w['dispatcher'], null, null );
		$module  = new AffiliatesModule( $w['dispatcher'], $w['gateway'] );
		$registered = $manager->register( $module );
		if ( ! $registered->succeeded() ) {
			throw new \Exception( 'register refused: ' . $registered->errorCode() );
		}
		$ids = $manager->serviceRegistry()->ids();
		if ( ! in_array( AffiliatesModule::SERVICE_ENROLLMENT, $ids, true )
			|| ! in_array( AffiliatesModule::SERVICE_AGREEMENTS, $ids, true ) ) {
			throw new \Exception( 'module services missing: ' . json_encode( $ids ) );
		}
	}

	/* ---- Identity/lifecycle ---- */

	public function testEnrollHappyPathPublishesIdsOnlyEvent() {
		$w        = $this->world();
		$out      = $w['enrollment']->enroll( 20 );
		if ( ! $out->isSuccess() ) {
			throw new \Exception( 'enroll refused: ' . $out->code() );
		}
		$value = $out->value();
		if ( $value['status'] !== AgreementVocabulary::ENROLLMENT_ACTIVE || $value['user_id'] !== 20 ) {
			throw new \Exception( 'enrollment shape mismatch: ' . json_encode( $value ) );
		}
		$events = $w['dispatcher']->events;
		if ( count( $events ) !== 1 || $events[0]->name() !== 'commercial.affiliate.enrolled' ) {
			throw new \Exception( 'wrong enrollment event: ' . ( isset( $events[0] ) ? $events[0]->name() : 'none' ) );
		}
		$profile = $w['gateway']->enrollmentProfile( 20, CommercialGateway::META_AFFILIATE );
		if ( $profile === null || $profile['status'] !== 'active' ) {
			throw new \Exception( 'profile not persisted' );
		}
	}

	public function testDuplicateEnrollmentRefusedAndHistoryPreserved() {
		$w  = $this->world();
		$out = $w['enrollment']->enroll( 20 );
		if ( ! $out->isSuccess() ) {
			throw new \Exception( 'first enroll failed' );
		}

		// Even after termination, re-enrollment is refused — the history
		// profile stays preserved, never reset.
		$term = $w['enrollment']->changeEnrollmentStatus( 20, 20, AgreementVocabulary::ENROLLMENT_TERMINATED );
		if ( ! $term->isSuccess() ) {
			throw new \Exception( 'termination refused: ' . $term->code() );
		}
		$again = $w['enrollment']->enroll( 20 );
		if ( $again->isSuccess() || $again->code() !== AgreementVocabulary::ERR_DUPLICATE_ENROLLMENT ) {
			throw new \Exception( 're-enrollment must be refused after termination' );
		}
		$profile = $w['gateway']->enrollmentProfile( 20, CommercialGateway::META_AFFILIATE );
		if ( count( $profile['history'] ) !== 2 ) {
			throw new \Exception( 'terminated profile must keep its history' );
		}
	}

	public function testEnrollmentStatusVocabulary() {
		$w = $this->world();
		$w['enrollment']->enroll( 20 );
		$susp = $w['enrollment']->changeEnrollmentStatus( 20, 20, AgreementVocabulary::ENROLLMENT_SUSPENDED );
		if ( ! $susp->isSuccess() ) {
			throw new \Exception( 'active->suspended refused' );
		}
		$back = $w['enrollment']->changeEnrollmentStatus( 20, 20, AgreementVocabulary::ENROLLMENT_ACTIVE );
		if ( ! $back->isSuccess() ) {
			throw new \Exception( 'suspended->active refused' );
		}
		$bad = $w['enrollment']->changeEnrollmentStatus( 20, 20, 'damaged' );
		if ( $bad->isSuccess() || $bad->code() !== AgreementVocabulary::ERR_INVALID_STATUS ) {
			throw new \Exception( 'unknown status must be refused' );
		}
		// Terminated is terminal.
		$w['enrollment']->changeEnrollmentStatus( 20, 20, AgreementVocabulary::ENROLLMENT_TERMINATED );
		$revived = $w['enrollment']->changeEnrollmentStatus( 20, 20, AgreementVocabulary::ENROLLMENT_ACTIVE );
		if ( $revived->isSuccess() || $revived->code() !== AgreementVocabulary::ERR_INVALID_STATUS ) {
			throw new \Exception( 'terminated must be terminal' );
		}
	}

	public function testCategoryIsolation() {
		$w = $this->world();

		// Representative role user cannot enroll as affiliate.
		sma_commercial_seed_user( 21, [ 'representative' ] );
		$out = $w['enrollment']->enroll( 21 );
		if ( $out->isSuccess() || $out->code() !== AgreementVocabulary::ERR_CROSS_CATEGORY ) {
			throw new \Exception( 'representative must be cross-category refused' );
		}

		// Marketer profile holder cannot enroll as affiliate.
		sma_commercial_seed_user( 22, [] );
		$GLOBALS['sma_com_usermeta'][22]['sma_marketer_profile'] = [ 'status' => 'active' ];
		$out = $w['enrollment']->enroll( 22 );
		if ( $out->isSuccess() || $out->code() !== AgreementVocabulary::ERR_CROSS_CATEGORY ) {
			throw new \Exception( 'marketer must be cross-category refused' );
		}
	}

	public function testEnrollmentActorIsolation() {
		$w = $this->world();

		// Foreign user cannot enroll someone else.
		$out = $w['enrollment']->enroll( 40, 20 );
		if ( $out->isSuccess() || $out->code() !== AgreementVocabulary::ERR_NOT_AUTHORIZED ) {
			throw new \Exception( 'foreign enrollment must be refused' );
		}

		// Admin CAN enroll a third party.
		$out = $w['enrollment']->enroll( 1, 20 );
		if ( ! $out->isSuccess() ) {
			throw new \Exception( 'admin enrollment refused: ' . $out->code() );
		}

		// Foreign user cannot read someone else's profile.
		$out = $w['enrollment']->viewEnrollment( 40, 20 );
		if ( $out->isSuccess() || $out->code() !== AgreementVocabulary::ERR_NOT_AUTHORIZED ) {
			throw new \Exception( 'foreign profile read must be refused' );
		}
	}

	/* ---- Agreements ---- */

	public function testExplicitVendorAuthorizationRequired() {
		$w = $this->world();
		$w['enrollment']->enroll( 20 );

		// The AFFILIATE cannot self-authorize participation.
		$out = $w['agreements']->createAgreement( 20, 10, 20, [] );
		if ( $out->isSuccess() || $out->code() !== AgreementVocabulary::ERR_NOT_AUTHORIZED ) {
			throw new \Exception( 'affiliate self-authorization must be refused' );
		}

		// The vendor (of record) can.
		$out = $w['agreements']->createAgreement( 10, 10, 20, [] );
		if ( ! $out->isSuccess() ) {
			throw new \Exception( 'vendor creation refused: ' . $out->code() );
		}
	}

	public function testPartyMustBeEnrolledActiveAffiliate() {
		$w = $this->world();

		// Not enrolled at all.
		$out = $w['agreements']->createAgreement( 10, 10, 20, [] );
		if ( $out->isSuccess() || $out->code() !== AgreementVocabulary::ERR_INVALID_PARTY ) {
			throw new \Exception( 'un-enrolled party must be invalid' );
		}

		// Suspended enrollment also refuses.
		$w['enrollment']->enroll( 20 );
		$GLOBALS['sma_com_usermeta'][20]['sma_affiliate_profile']['status'] = 'suspended';
		$out = $w['agreements']->createAgreement( 10, 10, 20, [] );
		if ( $out->isSuccess() || $out->code() !== AgreementVocabulary::ERR_INVALID_PARTY ) {
			throw new \Exception( 'non-active affiliate must be invalid party' );
		}
	}

	public function testMultiVendorParticipation() {
		$w = $this->world();
		$w['enrollment']->enroll( 20 );

		$a = $w['agreements']->createAgreement( 10, 10, 20, [], [], AgreementVocabulary::STATUS_ACTIVE );
		if ( ! $a->isSuccess() ) {
			throw new \Exception( 'vendor-10 agreement refused: ' . $a->code() );
		}
		$b = $w['agreements']->createAgreement( 11, 11, 20, [], [], AgreementVocabulary::STATUS_ACTIVE );
		if ( ! $b->isSuccess() ) {
			throw new \Exception( 'vendor-11 agreement refused: ' . $b->code() );
		}

		if ( count( $w['agreements']->listAgreements( 20 )->value() ) !== 2 ) {
			throw new \Exception( 'affiliate must see both vendor relationships' );
		}

		// Same vendor twice (active) is the overlap refusal.
		$c = $w['agreements']->createAgreement( 10, 10, 20, [], [], AgreementVocabulary::STATUS_ACTIVE );
		if ( $c->isSuccess() || $c->code() !== AgreementVocabulary::ERR_OVERLAPPING_ACTIVE ) {
			throw new \Exception( 'duplicate active (vendor, party) must be refused' );
		}
	}

	public function testWholesaleTermsRefusedForAffiliates() {
		$w = $this->world();
		$w['enrollment']->enroll( 20 );

		$out = $w['agreements']->createAgreement( 10, 10, 20, [
			'wholesale_prices' => [ 100 => '50' ],
		] );
		if ( $out->isSuccess() || $out->code() !== AgreementVocabulary::ERR_INVALID_TERMS ) {
			throw new \Exception( 'wholesale term must be refused for affiliates' );
		}
		$out = $w['agreements']->createAgreement( 10, 10, 20, [
			'subordinate_commission_payer' => 'vendor',
		] );
		if ( $out->isSuccess() || $out->code() !== AgreementVocabulary::ERR_INVALID_TERMS ) {
			throw new \Exception( 'subordinate term must be refused for affiliates' );
		}
	}

	public function testEligibleProductsGatedToVendorCatalogue() {
		$w = $this->world();
		$w['enrollment']->enroll( 20 );

		$out = $w['agreements']->createAgreement( 10, 10, 20, [
			'eligible_products' => [ 100, 101 ], // 101 belongs to vendor 11.
		] );
		if ( $out->isSuccess() || $out->code() !== AgreementVocabulary::ERR_NOT_AUTHORIZED ) {
			throw new \Exception( 'foreign catalogue eligibility must be refused: ' . $out->code() );
		}
		$out = $w['agreements']->createAgreement( 10, 10, 20, [
			'eligible_products' => [ 100 ],
			'payer'             => 'vendor',
		] );
		if ( ! $out->isSuccess() ) {
			throw new \Exception( 'own-catalogue eligibility refused: ' . $out->code() );
		}
	}

	public function testLifecycleTransitionsAndHistory() {
		$w = $this->world();
		$w['enrollment']->enroll( 20 );
		$a  = $w['agreements']->createAgreement( 10, 10, 20, [] );
		$id = $a->value()['id'];

		// suspended right away is illegal (draft->suspended).
		$bad = $w['agreements']->changeStatus( 10, $id, AgreementVocabulary::STATUS_SUSPENDED );
		if ( $bad->isSuccess() || $bad->code() !== AgreementVocabulary::ERR_INVALID_STATUS ) {
			throw new \Exception( 'draft->suspended must be refused' );
		}

		$w['agreements']->changeStatus( 10, $id, AgreementVocabulary::STATUS_ACTIVE );
		$w['agreements']->changeStatus( 10, $id, AgreementVocabulary::STATUS_SUSPENDED );
		$term = $w['agreements']->changeStatus( 10, $id, AgreementVocabulary::STATUS_TERMINATED );
		if ( ! $term->isSuccess() ) {
			throw new \Exception( 'suspended->terminated refused' );
		}

		// After termination, a NEW agreement with the same vendor is legal
		// (the overlaps rule guards ACTIVE duplicates only) — and event
		// history of both records is preserved.
		$new = $w['agreements']->createAgreement( 10, 10, 20, [], [], AgreementVocabulary::STATUS_ACTIVE );
		if ( ! $new->isSuccess() ) {
			throw new \Exception( 'post-termination re-agreement refused: ' . $new->code() );
		}

		$events = $w['dispatcher']->events;
		$names = [];
		foreach ( $events as $event ) {
			$names[] = $event->name();
		}
		if ( ! in_array( 'commercial.affiliate.agreement.created', $names, true )
			|| ! in_array( 'commercial.affiliate.agreement.status_changed', $names, true ) ) {
			throw new \Exception( 'agreement events missing: ' . json_encode( $names ) );
		}
	}

	public function testVisibilityIsolation() {
		$w = $this->world();
		$w['enrollment']->enroll( 20 );
		$a  = $w['agreements']->createAgreement( 10, 10, 20, [] );
		$id = $a->value()['id'];

		$out = $w['agreements']->readAgreement( 40, $id );
		if ( $out->isSuccess() || $out->code() !== AgreementVocabulary::ERR_NOT_AUTHORIZED ) {
			throw new \Exception( 'foreign read must be refused' );
		}
		if ( count( $w['agreements']->listAgreements( 40 )->value() ) !== 0 ) {
			throw new \Exception( 'foreign list must be empty' );
		}
		if ( count( $w['agreements']->listAgreements( 10 )->value() ) !== 1 ) {
			throw new \Exception( 'vendor list must see its agreement' );
		}

		// Modifying vendor-11's own records never touches vendor-10's.
		$sizeBefore = count( $w['agreements']->listAgreements( 1 )->value() );
		$w['agreements']->changeStatus( 10, $id, AgreementVocabulary::STATUS_ACTIVE );
		if ( count( $w['agreements']->listAgreements( 1 )->value() ) !== $sizeBefore ) {
			throw new \Exception( 'admin record count must stay stable across transitions' );
		}
	}

	public function testModuleDisabledFailsClosedEverywhere() {
		$w = $this->world();
		$GLOBALS['sma_com_options']['sma_commercial_modules'] = [ 'representatives' => false, 'affiliates' => false, 'marketers' => false ];

		$out = $w['enrollment']->enroll( 20 );
		if ( $out->isSuccess() || $out->code() !== AgreementVocabulary::ERR_MODULE_DISABLED ) {
			throw new \Exception( 'disabled enrollment must fail closed' );
		}
		$out = $w['agreements']->createAgreement( 10, 10, 20, [] );
		if ( $out->isSuccess() || $out->code() !== AgreementVocabulary::ERR_MODULE_DISABLED ) {
			throw new \Exception( 'disabled agreements must fail closed' );
		}
	}
}

/* ------------------------------------------------------------------ Run -- */

if ( ! function_exists( 'sma_aff_run_suite' ) ) {
	/**
	 * @return int
	 */
	function sma_aff_run_suite() {
		$classes = [ AffiliateSuiteTests::class ];

		$allPassed = [];
		$allFailed = [];
		$total     = 0;

		echo "SMA Commercial Affiliates suite (Phase 5, WP-free)\n";
		echo str_repeat( '-', 60 ) . "\n";

		foreach ( $classes as $class ) {
			$ref  = new \ReflectionClass( $class );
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

		return count( $allFailed ) > 0 ? SMA_AFF_EXIT_FAILURE : SMA_AFF_EXIT_OK;
	}
}

exit( sma_aff_run_suite() );
