<?php
/**
 * Framework-free runner for the Phase 5 commercial REPRESENTATIVES suite.
 *
 * Mirrors the project's CLI test convention: single PHP file, no database,
 * no live WordPress, no network. Exercises the REAL production classes
 * (SMA\Commercial\*, SMA\Core\*, the REAL ModuleManager) against the
 * in-memory WP doubles in support/commercial-wp-stubs.php.
 *
 * Coverage (P5 §9 — representatives + agreements + identity isolation):
 * module service registration/activation, vocabulary validation, vendor
 * authorization (legacy seller gate), party identity (legacy
 * representative role), cross-category isolation, wholesale/min-order
 * term validation with vendor-catalogue ownership, active-agreement
 * overlap refusal, closed status transitions + append-only history,
 * visibility isolation (vendor/party/foreign), invalid resources failing
 * safely.
 *
 * NO commission computation, attribution, settlement or payout behavior
 * is claimed or tested — terms are representation only (approved P5 §4
 * boundary). Durable persistence / DB-level unique indexes are the
 * documented BLOCKED owner decision; uniqueness here is in-process.
 *
 * Usage:
 *   php tests/unit/run-commercial-representatives.php
 *
 * Exit codes: 0 all passed, 1 one or more failures, 2 non-CLI context.
 *
 * @package SMA\Tests\Unit
 */

namespace SMA\Tests\Unit;

use SMA\Commercial\Representatives\RepresentativesModule;
use SMA\Commercial\Representatives\RepresentativeAgreementService;
use SMA\Commercial\Shared\AgreementVocabulary;
use SMA\Commercial\Shared\CommercialGateway;
use SMA\Core\Events\EventDispatcherInterface;
use SMA\Core\Events\EventResult;
use SMA\Core\Modules\ModuleManager;

const SMA_REP_EXIT_OK      = 0;
const SMA_REP_EXIT_FAILURE = 1;
const SMA_REP_EXIT_ENV     = 2;

if ( PHP_SAPI !== 'cli' ) {
	fwrite( STDERR, "CLI only.\n" );
	exit( SMA_REP_EXIT_ENV );
}

$plugin_root = dirname( __DIR__, 2 );

/* WP doubles FIRST (guarded, global). */
require_once $plugin_root . '/tests/unit/support/commercial-wp-stubs.php';

/* Class loading: Composer autoload preferred, direct requires as fallback. */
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

/* Recording event dispatcher (P4.3 contract, capture-only). */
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

/**
 * Representative agreement tests.
 */
class RepresentativeAgreementTests {

	/**
	 * Fresh world: vendor 10 owns products 100/101; rep 20; second rep 30.
	 *
	 * @return array{dispatcher: RecordingDispatcher, gateway: CommercialGateway, service: RepresentativeAgreementService}
	 */
	private function world() {
		sma_commercial_reset();
		sma_commercial_seed_role( 'seller', [ 'synergyAgent' => true ] );
		sma_commercial_seed_role( 'representative', [] );
		sma_commercial_seed_user( 10, [ 'seller' ] );
		sma_commercial_seed_user( 20, [ 'representative' ] );
		sma_commercial_seed_user( 30, [ 'representative' ] );
		sma_commercial_seed_user( 40 ); // Foreign, no commercial identity.
		sma_commercial_seed_user( 1, [ 'administrator' ], [ 'manage_options' => true ] );
		sma_commercial_seed_post( 100, 'product', 10 );
		sma_commercial_seed_post( 101, 'product', 10 );
		sma_commercial_seed_post( 102, 'product', 30 ); // Foreign-owned product.
		$GLOBALS['sma_com_options']['synergy_representative_setting'] = [ 'representative_permitted_admin_roles' => [ [ 'id' => 'seller' ] ] ];
		$GLOBALS['sma_com_options']['sma_commercial_modules'] = [ 'representatives' => true, 'affiliates' => false, 'marketers' => false ];

		$dispatcher = new RecordingDispatcher();
		$gateway    = new CommercialGateway();
		$service    = new RepresentativeAgreementService( $dispatcher, $gateway );

		return [ 'dispatcher' => $dispatcher, 'gateway' => $gateway, 'service' => $service ];
	}

	/* ---- Module contract (ModuleManager integration) ---- */

	public function testModuleRegistersAndActivatesThroughManager() {
		$w       = $this->world();
		$manager = new ModuleManager( $w['dispatcher'], null, null );
		$module  = new RepresentativesModule( $w['dispatcher'], $w['gateway'] );

		$registered = $manager->register( $module );
		if ( ! $registered->succeeded() ) {
			throw new \Exception( 'register refused: ' . $registered->errorCode() );
		}
		$activated = $manager->activate( RepresentativesModule::ID );
		if ( ! $activated->succeeded() ) {
			throw new \Exception( 'activate refused: ' . $activated->errorCode() );
		}
		$status = $manager->statusOf( RepresentativesModule::ID );
		if ( ! is_array( $status ) || ( $status['state'] ?? '' ) !== 'active' ) {
			throw new \Exception( 'module must be active after activate' );
		}

		$service = $manager->serviceRegistry()->get( RepresentativesModule::SERVICE_AGREEMENTS );
		if ( ! $service instanceof RepresentativeAgreementService ) {
			throw new \Exception( 'service registry must expose the agreements service' );
		}
		if ( $service !== $module->agreements() ) {
			throw new \Exception( 'registry instance must be the module-owned instance' );
		}
	}

	public function testManifestContractStability() {
		$w      = $this->world();
		$module = new RepresentativesModule( $w['dispatcher'], $w['gateway'] );
		if ( $module->manifest() !== $module->manifest() ) {
			throw new \Exception( 'manifest must be the same instance on repeat calls' );
		}
		if ( $module->providesExtensionPoints() !== null || $module->eventSubscriptions() !== null || $module->migrationOwnership() !== null ) {
			throw new \Exception( 'P5 module declares no extension points, subscriptions or migrations' );
		}
	}

	/* ---- Vocabulary shares (also used by the other suites indirectly) ---- */

	public function testVocabularyValidation() {
		if ( AgreementVocabulary::positiveId( '007' ) !== 7 ) {
			throw new \Exception( 'positiveId must accept clean strings' );
		}
		if ( AgreementVocabulary::positiveId( -1 ) !== null || AgreementVocabulary::positiveId( 0 ) !== null || AgreementVocabulary::positiveId( 'x1' ) !== null ) {
			throw new \Exception( 'positiveId refusals' );
		}
		if ( AgreementVocabulary::nonNegativeAmount( '10.50' ) !== 10.5 || AgreementVocabulary::nonNegativeAmount( -1 ) !== null || AgreementVocabulary::nonNegativeAmount( '1.23456' ) !== null ) {
			throw new \Exception( 'nonNegativeAmount boundaries' );
		}
		if ( ! AgreementVocabulary::canTransition( AgreementVocabulary::STATUS_ACTIVE, AgreementVocabulary::STATUS_SUSPENDED ) ) {
			throw new \Exception( 'active->suspended must be legal' );
		}
		if ( AgreementVocabulary::canTransition( AgreementVocabulary::STATUS_TERMINATED, AgreementVocabulary::STATUS_ACTIVE ) || AgreementVocabulary::canTransition( AgreementVocabulary::STATUS_DRAFT, AgreementVocabulary::STATUS_SUSPENDED ) ) {
			throw new \Exception( 'closed transitions must refuse illegal paths' );
		}
		if ( AgreementVocabulary::validWindow( 5, 4 ) || ! AgreementVocabulary::validWindow( 4, 5 ) || ! AgreementVocabulary::validWindow( 4, null ) ) {
			throw new \Exception( 'validity window semantics' );
		}
		$prices = AgreementVocabulary::wholesalePriceMap( [ '100' => '9.25', 101 => 0 ] );
		if ( $prices === null || $prices !== [ 100 => 9.25, 101 => 0.0 ] ) {
			throw new \Exception( 'wholesalePriceMap canonicalization failed: ' . json_encode( $prices ) );
		}
		if ( AgreementVocabulary::wholesalePriceMap( [ 'x' => 1 ] ) !== null ) {
			throw new \Exception( 'wholesalePriceMap must refuse non-product keys' );
		}
		$qty = AgreementVocabulary::minOrderQuantityMap( [ 100 => 3 ] );
		if ( $qty !== [ 100 => 3 ] || AgreementVocabulary::minOrderQuantityMap( [ 100 => 0 ] ) !== null ) {
			throw new \Exception( 'minOrderQuantityMap semantics' );
		}
		$eligible = AgreementVocabulary::eligibleProducts( [ 100, 100, '102' ] );
		if ( $eligible !== [ 100, 102 ] ) {
			throw new \Exception( 'eligibleProducts must dedupe + sort' );
		}
		if ( AgreementVocabulary::eligibleProducts( array_fill( 0, 201, 1 ) ) !== null ) {
			throw new \Exception( 'eligibleProducts must refuse >200 ids' );
		}
		$tokens = AgreementVocabulary::restrictionTokens( [ 'net_terms', 'b2b_only' ] );
		if ( $tokens !== [ 'b2b_only', 'net_terms' ] || AgreementVocabulary::restrictionTokens( [ 'BAD!' ] ) !== null ) {
			throw new \Exception( 'restrictionTokens semantics' );
		}
	}

	/* ---- Happy path ---- */

	public function testCreateDraftAgreementWithWholesaleTerms() {
		$w    = $this->world();
		$out  = $w['service']->createAgreement( 10, 10, 20, [
			'payer'                 => 'vendor',
			'subordinate_commission_payer' => 'representative',
			'commission_mode'       => 'additive',
			'commission_type'       => 'percent',
			'commission_amount'     => '12.5',
			'wholesale_prices'      => [ 100 => '80' ],
			'min_order_quantities'  => [ 100 => 5 ],
			'eligible_products'     => [ 100, 101 ],
			'restriction_tokens'    => [ 'net_terms' ],
		], [ 'from' => 100, 'to' => 999 ] );
		if ( ! $out->isSuccess() ) {
			throw new \Exception( 'create refused: ' . $out->code() . '/' . $out->detail() );
		}
		$value = $out->value();
		if ( $value['status'] !== AgreementVocabulary::STATUS_DRAFT ) {
			throw new \Exception( 'default initial status must be draft' );
		}
		$terms = $value['terms'];
		if ( $terms['commission_amount'] !== 12.5 || $terms['commission_mode'] !== 'additive' || $terms['commission_type'] !== 'percent' ) {
			throw new \Exception( 'terms canonicalization mismatch' );
		}
		if ( $terms['wholesale_prices'] !== [ 100 => 80.0 ] || $terms['min_order_quantities'] !== [ 100 => 5 ] ) {
			throw new \Exception( 'wholesale/quantity maps mismatch' );
		}
		if ( $terms['subordinate_commission_payer'] !== 'representative' ) {
			throw new \Exception( 'subordinate commission payer term lost' );
		}
		if ( count( $value['history'] ) !== 1 || $value['history'][0]['seq'] !== 1 ) {
			throw new \Exception( 'append-only history must start with seq 1' );
		}
	}

	public function testActiveCreationPublishesIdsOnlyEvent() {
		$w    = $this->world();
		$out  = $w['service']->createAgreement( 10, 10, 20, [], [], AgreementVocabulary::STATUS_ACTIVE );
		if ( ! $out->isSuccess() ) {
			throw new \Exception( 'active creation refused: ' . $out->code() );
		}
		$events = $w['dispatcher']->events;
		if ( count( $events ) !== 1 ) {
			throw new \Exception( 'expected exactly one creation event' );
		}
		if ( $events[0]->name() !== 'commercial.representative.agreement.created' ) {
			throw new \Exception( 'wrong event name: ' . $events[0]->name() );
		}
		$payload = $events[0]->payload();
		if ( ! isset( $payload['agreement_id'], $payload['vendor_id'], $payload['party_id'], $payload['status'] ) ) {
			throw new \Exception( 'event payload shape mismatch' );
		}
		if ( (int) $payload['agreement_id'] !== $out->value()['id'] || (int) $payload['vendor_id'] !== 10 || (int) $payload['party_id'] !== 20 ) {
			throw new \Exception( 'event payload ids mismatch' );
		}
	}

	/* ---- Rules ---- */

	public function testModuleDisabledFailsClosed() {
		$w = $this->world();
		$GLOBALS['sma_com_options']['sma_commercial_modules'] = [ 'representatives' => false, 'affiliates' => false, 'marketers' => false ];
		$out = $w['service']->createAgreement( 10, 10, 20, [] );
		if ( $out->isSuccess() || $out->code() !== AgreementVocabulary::ERR_MODULE_DISABLED ) {
			throw new \Exception( 'disabled module must fail closed' );
		}
	}

	public function testVendorAuthorizationAndIdentity() {
		$w = $this->world();

		// The actor must BE the vendor: the party cannot self-authorize.
		$out = $w['service']->createAgreement( 20, 10, 20, [] );
		if ( $out->isSuccess() || $out->code() !== AgreementVocabulary::ERR_NOT_AUTHORIZED ) {
			throw new \Exception( 'party actor must be refused: ' . $out->code() );
		}

		// Foreign user: refused.
		$out = $w['service']->createAgreement( 40, 10, 20, [] );
		if ( $out->isSuccess() || $out->code() !== AgreementVocabulary::ERR_NOT_AUTHORIZED ) {
			throw new \Exception( 'foreign actor must be refused' );
		}

		// Admin IS allowed (dashboard management, no commercial rank).
		$out = $w['service']->createAgreement( 1, 10, 20, [] );
		if ( ! $out->isSuccess() ) {
			throw new \Exception( 'admin management refused: ' . $out->code() );
		}

		// But the VENDOR itself must hold the seller gate.
		sma_commercial_seed_user( 11, [] );
		$out = $w['service']->createAgreement( 11, 11, 20, [] );
		if ( $out->isSuccess() || $out->code() !== AgreementVocabulary::ERR_INVALID_VENDOR ) {
			throw new \Exception( 'non-seller "vendor" must be invalid vendor' );
		}
	}

	public function testPartyMustBeRepresentativeOnly() {
		$w = $this->world();

		// Not a representative at all.
		sma_commercial_seed_user( 50, [ 'seller' ] );
		$out = $w['service']->createAgreement( 10, 10, 50, [] );
		if ( $out->isSuccess() || $out->code() !== AgreementVocabulary::ERR_INVALID_PARTY ) {
			throw new \Exception( 'seller-as-party must be invalid party' );
		}

		// Party IS the vendor.
		$out = $w['service']->createAgreement( 10, 10, 10, [] );
		if ( $out->isSuccess() || $out->code() !== AgreementVocabulary::ERR_INVALID_PARTY ) {
			throw new \Exception( 'vendor-as-party must be refused' );
		}
	}

	public function testCrossCategoryIsolation() {
		$w = $this->world();

		// Affiliate enrollment on the rep: profile conflict.
		$GLOBALS['sma_com_usermeta'][20]['sma_affiliate_profile'] = [ 'status' => 'active' ];
		$out = $w['service']->createAgreement( 10, 10, 20, [] );
		if ( $out->isSuccess() || $out->code() !== AgreementVocabulary::ERR_CROSS_CATEGORY ) {
			throw new \Exception( 'affiliate profile must conflict with representative identity' );
		}

		// Fresh world; marketer profile conflict on the rep.
		$w = $this->world();
		$GLOBALS['sma_com_usermeta'][20]['sma_marketer_profile'] = [ 'status' => 'active' ];
		$out = $w['service']->createAgreement( 10, 10, 20, [] );
		if ( $out->isSuccess() || $out->code() !== AgreementVocabulary::ERR_CROSS_CATEGORY ) {
			throw new \Exception( 'marketer profile must conflict with representative identity' );
		}
	}

	public function testWholesaleProductOwnershipGate() {
		$w = $this->world();

		// Product exists but belongs to another vendor.
		$out = $w['service']->createAgreement( 10, 10, 20, [
			'wholesale_prices' => [ 102 => '50' ],
		] );
		if ( $out->isSuccess() || $out->code() !== AgreementVocabulary::ERR_NOT_AUTHORIZED ) {
			throw new \Exception( 'foreign-owned product must be not-authorized: ' . $out->code() );
		}

		// Product does not exist.
		$out = $w['service']->createAgreement( 10, 10, 20, [
			'min_order_quantities' => [ 999 => 2 ],
		] );
		if ( $out->isSuccess() || $out->code() !== AgreementVocabulary::ERR_INVALID_VENDOR ) {
			throw new \Exception( 'missing product must fail with the vendor gate code: ' . $out->code() );
		}
	}

	public function testDuplicateActiveAgreementRefused() {
		$w = $this->world();
		$out = $w['service']->createAgreement( 10, 10, 20, [], [], AgreementVocabulary::STATUS_ACTIVE );
		if ( ! $out->isSuccess() ) {
			throw new \Exception( 'first active creation refused: ' . $out->code() );
		}
		$out2 = $w['service']->createAgreement( 10, 10, 20, [], [], AgreementVocabulary::STATUS_ACTIVE );
		if ( $out2->isSuccess() || $out2->code() !== AgreementVocabulary::ERR_OVERLAPPING_ACTIVE ) {
			throw new \Exception( 'second active agreement must be refused' );
		}

		// Draft next to an active is still fine, and per-vendor scoping:
		$out3 = $w['service']->createAgreement( 10, 10, 20, [] );
		if ( ! $out3->isSuccess() ) {
			throw new \Exception( 'a draft alongside an active must be allowed' );
		}
	}

	public function testStatusTransitionsAndHistoryAppend() {
		$w = $this->world();
		$out  = $w['service']->createAgreement( 10, 10, 20, [] );
		$id   = $out->value()['id'];

		$act = $w['service']->changeStatus( 10, $id, AgreementVocabulary::STATUS_ACTIVE );
		if ( ! $act->isSuccess() ) {
			throw new \Exception( 'draft->active refused: ' . $act->code() );
		}
		$susp = $w['service']->changeStatus( 10, $id, AgreementVocabulary::STATUS_SUSPENDED );
		if ( ! $susp->isSuccess() ) {
			throw new \Exception( 'active->suspended refused' );
		}
		$term = $w['service']->changeStatus( 10, $id, AgreementVocabulary::STATUS_TERMINATED );
		if ( ! $term->isSuccess() ) {
			throw new \Exception( 'suspended->terminated refused' );
		}

		// Terminal states are terminal.
		$re = $w['service']->changeStatus( 10, $id, AgreementVocabulary::STATUS_ACTIVE );
		if ( $re->isSuccess() || $re->code() !== AgreementVocabulary::ERR_INVALID_STATUS ) {
			throw new \Exception( 'terminated->active must be refused' );
		}

		$record = $w['service']->readAgreement( 10, $id )->value();
		if ( count( $record['history'] ) !== 4 ) {
			throw new \Exception( 'history must record created + 3 transitions, got ' . count( $record['history'] ) );
		}
		$seqs = [];
		foreach ( $record['history'] as $entry ) {
			$seqs[] = $entry['seq'];
		}
		if ( $seqs !== [ 1, 2, 3, 4 ] ) {
			throw new \Exception( 'history sequence must be strictly increasing' );
		}
	}

	public function testPartyCannotTransitionState() {
		$w   = $this->world();
		$out = $w['service']->createAgreement( 10, 10, 20, [] );
		$id  = $out->value()['id'];
		$act = $w['service']->changeStatus( 20, $id, AgreementVocabulary::STATUS_ACTIVE );
		if ( $act->isSuccess() || $act->code() !== AgreementVocabulary::ERR_NOT_AUTHORIZED ) {
			throw new \Exception( 'commercial party must never mutate status' );
		}

		// But the party CAN read its own agreement.
		$read = $w['service']->readAgreement( 20, $id );
		if ( ! $read->isSuccess() ) {
			throw new \Exception( 'party read access refused: ' . $read->code() );
		}
	}

	public function testInvalidTermsRefusals() {
		$w = $this->world();

		$types = [
			[ [ 'payer' => 'nobody' ], 'payer' ],
			[ [ 'commission_mode' => 'exclusive' ], 'commission_mode' ],
			[ [ 'commission_type' => 'flat' ], 'commission_type' ], // legacy screen vocabulary NOT accepted.
			[ [ 'commission_amount' => -5 ], 'commission_amount' ],
			[ [ 'unknown_term' => 1 ], 'unknown_term_key' ],
			[ [ 'restriction_tokens' => [ 'NO CAPS' ] ], 'restriction_tokens' ],
			[ [ 'subordinate_commission_payer' => 'both' ], null ], // allowed for representatives.
		];
		foreach ( $types as $case ) {
			$out = $w['service']->createAgreement( 10, 10, 20, $case[0] );
			if ( $case[1] === null ) {
				if ( ! $out->isSuccess() ) {
					throw new \Exception( 'subordinate term must be accepted for representatives: ' . $out->code() );
				}
				continue;
			}
			if ( $out->isSuccess() || $out->detail() !== $case[1] ) {
				throw new \Exception( 'terms refusal expected for ' . $case[1] . ', got ok=' . var_export( $out->isSuccess(), true ) . ' detail=' . (string) $out->detail() );
			}
		}
	}

	public function testValidityWindowAndInitialStatus() {
		$w = $this->world();
		$out = $w['service']->createAgreement( 10, 10, 20, [], [ 'from' => 500, 'to' => 100 ] );
		if ( $out->isSuccess() || $out->code() !== AgreementVocabulary::ERR_INVALID_VALIDITY ) {
			throw new \Exception( 'inverted window must be refused' );
		}
		$out = $w['service']->createAgreement( 10, 10, 20, [], [], 'expired' );
		if ( $out->isSuccess() || $out->code() !== AgreementVocabulary::ERR_INVALID_STATUS ) {
			throw new \Exception( 'non draft/active initial status must be refused' );
		}
	}

	public function testUnknownResourceFailsSafely() {
		$w = $this->world();
		$out = $w['service']->readAgreement( 10, 999 );
		if ( $out->isSuccess() || $out->code() !== AgreementVocabulary::ERR_UNKNOWN_RECORD ) {
			throw new \Exception( 'unknown agreement must fail as unknown record' );
		}
		$out = $w['service']->readAgreement( 40, 999 );
		if ( $out->isSuccess() || $out->code() !== AgreementVocabulary::ERR_UNKNOWN_RECORD ) {
			throw new \Exception( 'foreign actor must NOT learn about unknown ids' );
		}
	}

	public function testReadVisibilityIsolation() {
		$w   = $this->world();
		$out = $w['service']->createAgreement( 10, 10, 20, [] );
		$id  = $out->value()['id'];

		// Foreign party sees nothing: unknown-record semantics, no leak.
		$out = $w['service']->readAgreement( 40, $id );
		if ( $out->isSuccess() || $out->code() !== AgreementVocabulary::ERR_NOT_AUTHORIZED ) {
			throw new \Exception( 'foreign read must be refused: ' . $out->code() );
		}

		// The second rep cannot see vendor-10 agreements.
		$out = $w['service']->readAgreement( 30, $id );
		if ( $out->isSuccess() || $out->code() !== AgreementVocabulary::ERR_NOT_AUTHORIZED ) {
			throw new \Exception( 'cross-rep read must be refused' );
		}

		// Lists: vendor sees 1, party sees 1, foreign sees 0.
		if ( count( $w['service']->listAgreements( 10 )->value() ) !== 1
			|| count( $w['service']->listAgreements( 20 )->value() ) !== 1
			|| count( $w['service']->listAgreements( 40 )->value() ) !== 0 ) {
			throw new \Exception( 'list visibility isolation failed' );
		}

		// Admin lists everything in the category.
		if ( count( $w['service']->listAgreements( 1 )->value() ) !== 1 ) {
			throw new \Exception( 'admin list must see the category' );
		}
	}
}

/* ------------------------------------------------------------------ Run -- */

if ( ! function_exists( 'sma_rep_run_suite' ) ) {
	/**
	 * @return int
	 */
	function sma_rep_run_suite() {
		$classes = [ RepresentativeAgreementTests::class ];

		$allPassed = [];
		$allFailed = [];
		$total     = 0;

		echo "SMA Commercial Representatives suite (Phase 5, WP-free)\n";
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

		return count( $allFailed ) > 0 ? SMA_REP_EXIT_FAILURE : SMA_REP_EXIT_OK;
	}
}

exit( sma_rep_run_suite() );
