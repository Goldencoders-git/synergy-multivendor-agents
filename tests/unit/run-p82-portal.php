<?php
/**
 * Framework-free runner for the Phase 8.2 Synergy Representative /
 * Marketer portal suite.
 *
 * Mirrors the project's CLI test convention (single file, no database, no
 * live WordPress, no network). Exercises the REAL production classes:
 *   - SMA\Portal\AgentPortal (endpoint + menu + mount + scoped assets),
 *   - SMA\Portal\AgentPortalAssets (enqueue/localization/RTL/fail-safe),
 *   - SMA\Portal\PortalIdentityResolver (identity from plugin records only),
 *   - SMA\Portal\PrincipalResolver (single-vendor seam + validated provider),
 *   - SMA\Portal\PortalDataService (Principal-scoped read-only payloads),
 *   - SMA\Portal\PortalRestController (server-side pipeline, 4 read-only
 *     routes, no admin-wide branch, no mutation),
 *   - SMA\Portal\PrincipalRef (opaque reference, no persistence),
 *   - the corrected SMA\Commercial\Shared\CommercialRestController
 *     (`/me/products` removed; `/me/agreements` denies administrators),
 *   - legacy coexistence: the REAL SMA\RepresentativeDashboard hooks stay
 *     registered and its menu ordering is preserved alongside the appended
 *     portal item (P8-D5).
 *
 * Provider reality: the in-process run has NO Dokan functions, which is the
 * single-vendor case. Multivendor resolution is exercised through an
 * injected ProviderAdapterInterface double (the same seam production uses
 * for the Dokan adapter); the REAL Dokan adapter detection is covered by
 * tests/unit/run-p82-dokan-adapter.php in a separate process.
 *
 * Usage:
 *   php tests/unit/run-p82-portal.php
 *
 * Exit codes: 0 all passed, 1 one or more failures, 2 non-CLI context.
 *
 * @package SMA\Tests\Unit
 */

namespace SMA\Tests\Unit;

use SMA\Commercial\Attribution\AttributionVocabulary;
use SMA\Commercial\Shared\AgreementVocabulary;
use SMA\Commercial\Shared\CommercialGateway;
use SMA\Commercial\Shared\CommercialRestController;
use SMA\Core\Events\EventDispatcherInterface;
use SMA\Core\Events\EventResult;
use SMA\Core\Modules\ModuleManager;
use SMA\Core\Principal\Principal;
use SMA\Core\Principal\PrincipalLifecycleService;
use SMA\Portal\AgentPortal;
use SMA\Portal\AgentPortalAssets;
use SMA\Portal\CustomerAssignmentService;
use SMA\Portal\MarketerAccessMode;
use SMA\Portal\PortalDataService;
use SMA\Portal\PortalIdentityResolver;
use SMA\Portal\PortalRestController;
use SMA\Portal\PrincipalRef;
use SMA\Portal\PrincipalResolver;
use SMA\Portal\ProviderAdapterInterface;
use SMA\RepresentativeDashboard;
use SMA\Tests\Support\InMemoryPrincipalRepository;
use WP_Error;

const SMA_P82_EXIT_OK      = 0;
const SMA_P82_EXIT_FAILURE = 1;
const SMA_P82_EXIT_ENV     = 2;

if ( PHP_SAPI !== 'cli' ) {
	fwrite( STDERR, "CLI only.\n" );
	exit( SMA_P82_EXIT_ENV );
}

$plugin_root = dirname( __DIR__, 2 );

require_once $plugin_root . '/tests/unit/support/commercial-wp-stubs.php';
require_once $plugin_root . '/tests/unit/support/p82-portal-stubs.php';

/* Plugin constants the portal host consumes (defined by the plugin
 * bootstrap in WordPress; the CLI suite defines them here). The production
 * values point at src/ — the hosts append '/../build/<app>'. */
if ( ! defined( 'SYNERGY_REPRESENTATIVE_PATH' ) ) {
	define( 'SYNERGY_REPRESENTATIVE_PATH', $plugin_root . '/src' );
}
if ( ! defined( 'SYNERGY_REPRESENTATIVE_URL' ) ) {
	define( 'SYNERGY_REPRESENTATIVE_URL', 'http://wp.test/wp-content/plugins/synergy-multivendor-agents/src' );
}

if ( file_exists( $plugin_root . '/vendor/autoload.php' ) ) {
	require_once $plugin_root . '/vendor/autoload.php';
}

// In-memory Principal store (not on the PSR-4 path by design).
require_once $plugin_root . '/tests/unit/support/InMemoryPrincipalRepository.php';

if ( ! class_exists( P82Dispatcher::class ) ) {
	/**
	 * Records dispatched events without firing subscribers.
	 */
	class P82Dispatcher implements EventDispatcherInterface {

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

if ( ! class_exists( P82FakeAdapter::class ) ) {
	/**
	 * Provider adapter double for the multivendor resolution paths. It
	 * models exactly the three states the portal must distinguish:
	 * absent, partial (present but not validating) and operational.
	 */
	final class P82FakeAdapter implements ProviderAdapterInterface {

		/** @var bool */
		public $available = true;

		/** @var bool */
		public $operational = true;

		/** @var array<int, bool> */
		public $vendors = [];

		/** @var array<int, string> */
		public $labels = [];

		/**
		 * @return string
		 */
		public function id() {
			return 'dokan';
		}

		/**
		 * @return bool
		 */
		public function isAvailable() {
			return $this->available;
		}

		/**
		 * @return bool
		 */
		public function isOperational() {
			return $this->operational;
		}

		/**
		 * @param int $userId
		 * @return int
		 */
		public function vendorIdForUser( $userId ) {
			unset( $userId );

			return 0;
		}

		/**
		 * @param int $vendorId
		 * @return bool
		 */
		public function vendorExists( $vendorId ) {
			return isset( $this->vendors[ (int) $vendorId ] );
		}

		/**
		 * @param int $vendorId
		 * @return string
		 */
		public function vendorLabel( $vendorId ) {
			return isset( $this->labels[ (int) $vendorId ] ) ? $this->labels[ (int) $vendorId ] : '';
		}

		/**
		 * @return array<string, bool>
		 */
		public function capabilities() {
			return [ 'available' => $this->available, 'operational' => $this->operational ];
		}
	}
}

class P82PortalTests {

	/* ------------------------------------------------------------------ *
	 * Fixture                                                             *
	 * ------------------------------------------------------------------ */

	/**
	 * Builds the deterministic world. Returns the seeded record ids so
	 * tests never guess post ids.
	 *
	 * @return array<string, int>
	 */
	private function world() {
		sma_commercial_reset();
		sma_p82_reset();

		sma_commercial_seed_role( 'administrator', [ 'manage_options' => true ] );
		sma_commercial_seed_role( 'representative', [ 'synergyAgent' => true ] );
		sma_commercial_seed_role( 'seller', [ 'synergyAgent' => true ] );

		// 1 = administrator who ALSO holds the representative role.
		sma_commercial_seed_user( 1, [ 'administrator', 'representative' ] );
		sma_commercial_seed_user( 10, [ 'seller' ] );
		sma_commercial_seed_user( 20, [ 'representative' ] );
		sma_commercial_seed_user( 21, [ 'representative' ] );
		sma_commercial_seed_user( 22, [ 'representative' ] );
		sma_commercial_seed_user( 23, [ 'representative' ] );
		sma_commercial_seed_user( 30, [] );
		sma_commercial_seed_user( 31, [] );
		sma_commercial_seed_user( 32, [] );
		sma_commercial_seed_user( 33, [] );
		sma_commercial_seed_user( 34, [] );
		sma_commercial_seed_user( 35, [] );
		sma_commercial_seed_user( 40, [] );
		sma_commercial_seed_user( 50, [] );
		sma_commercial_seed_user( 60, [] );
		sma_commercial_seed_user( 61, [] );
		sma_commercial_seed_user( 62, [] );
		sma_commercial_seed_user( 63, [] );

		// Plain customer accounts (never portal identities). Billing meta is
		// the approved operational contact allow-list.
		update_user_meta( 60, 'billing_first_name', 'Customer' );
		update_user_meta( 60, 'billing_last_name', 'Sixty' );
		update_user_meta( 60, 'billing_email', 'sixty@example.test' );
		update_user_meta( 60, 'billing_phone', '+1555000060' );
		update_user_meta( 60, 'billing_address_1', '60 Main Street' );
		update_user_meta( 60, 'billing_city', 'Sixtyville' );
		update_user_meta( 60, 'billing_postcode', '6060' );
		update_user_meta( 60, 'billing_country', 'US' );
		update_user_meta( 61, 'billing_first_name', 'Customer' );
		update_user_meta( 61, 'billing_last_name', 'Sixty-One' );
		update_user_meta( 61, 'billing_email', 'sixtyone@example.test' );
		update_user_meta( 61, 'billing_phone', '+1555000061' );
		update_user_meta( 62, 'billing_first_name', 'Assigned' );
		update_user_meta( 62, 'billing_last_name', 'Customer' );
		update_user_meta( 62, 'billing_email', 'assigned@example.test' );
		update_user_meta( 62, 'billing_phone', '+1555000062' );
		update_user_meta( 62, 'billing_address_1', '62 Assigned Road' );
		update_user_meta( 63, 'billing_first_name', 'Unassigned' );
		update_user_meta( 63, 'billing_last_name', 'Customer' );
		update_user_meta( 63, 'billing_email', 'unassigned@example.test' );
		update_user_meta( 63, 'billing_phone', '+1555000063' );

		$GLOBALS['sma_com_options']['blogname'] = 'Synergy Test Store';
		$GLOBALS['sma_p82']['query_vars']       = [ AgentPortal::ENDPOINT => '' ];

		// Marketer enrollments (profile status + supervising parent).
		update_user_meta( 30, CommercialGateway::META_MARKETER, [ 'status' => AgreementVocabulary::ENROLLMENT_ACTIVE, 'parent' => 20 ] );
		update_user_meta( 31, CommercialGateway::META_MARKETER, [ 'status' => AgreementVocabulary::ENROLLMENT_ACTIVE, 'parent' => 20 ] );
		update_user_meta( 32, CommercialGateway::META_MARKETER, [ 'status' => 'suspended', 'parent' => 20 ] );
		update_user_meta( 33, CommercialGateway::META_MARKETER, [ 'status' => AgreementVocabulary::ENROLLMENT_ACTIVE, 'parent' => 21 ] );
		update_user_meta( 34, CommercialGateway::META_MARKETER, [ 'status' => AgreementVocabulary::ENROLLMENT_ACTIVE, 'parent' => 10 ] );
		update_user_meta( 35, CommercialGateway::META_MARKETER, [ 'status' => AgreementVocabulary::ENROLLMENT_ACTIVE, 'parent' => 20 ] );
		update_user_meta( 50, CommercialGateway::META_MARKETER, [ 'status' => AgreementVocabulary::ENROLLMENT_ACTIVE, 'parent' => 0 ] );
		// Representative 20 ALSO has an active marketer profile: role precedence.
		update_user_meta( 20, CommercialGateway::META_MARKETER, [ 'status' => AgreementVocabulary::ENROLLMENT_ACTIVE, 'parent' => 0 ] );

		$gateway = new CommercialGateway();
		$ids     = [];

		$ids['a_rep20_v10']      = $this->agreement( $gateway, AgreementVocabulary::CATEGORY_REPRESENTATIVES, 10, 20, AgreementVocabulary::STATUS_ACTIVE );
		$ids['a_rep20_v10_term'] = $this->agreement( $gateway, AgreementVocabulary::CATEGORY_REPRESENTATIVES, 10, 20, AgreementVocabulary::STATUS_TERMINATED );
		$ids['a_aff20_v10']      = $this->agreement( $gateway, AgreementVocabulary::CATEGORY_AFFILIATES, 10, 20, AgreementVocabulary::STATUS_ACTIVE );
		$ids['a_rep20_v99_susp'] = $this->agreement( $gateway, AgreementVocabulary::CATEGORY_REPRESENTATIVES, 99, 20, AgreementVocabulary::STATUS_SUSPENDED );
		$ids['a_rep21_v11']      = $this->agreement( $gateway, AgreementVocabulary::CATEGORY_REPRESENTATIVES, 11, 21, AgreementVocabulary::STATUS_ACTIVE );
		$ids['a_rep21_v10_susp'] = $this->agreement( $gateway, AgreementVocabulary::CATEGORY_REPRESENTATIVES, 10, 21, AgreementVocabulary::STATUS_SUSPENDED );
		$ids['a_rep22_v10']      = $this->agreement( $gateway, AgreementVocabulary::CATEGORY_REPRESENTATIVES, 10, 22, AgreementVocabulary::STATUS_ACTIVE );
		$ids['a_rep22_v11']      = $this->agreement( $gateway, AgreementVocabulary::CATEGORY_REPRESENTATIVES, 11, 22, AgreementVocabulary::STATUS_ACTIVE );
		$ids['a_rep23_v99']      = $this->agreement( $gateway, AgreementVocabulary::CATEGORY_REPRESENTATIVES, 99, 23, AgreementVocabulary::STATUS_ACTIVE );
		$ids['a_mk30_v10']       = $this->agreement( $gateway, AgreementVocabulary::CATEGORY_MARKETERS, 10, 30, AgreementVocabulary::STATUS_ACTIVE );
		$ids['a_mk31_v10']       = $this->agreement( $gateway, AgreementVocabulary::CATEGORY_MARKETERS, 10, 31, AgreementVocabulary::STATUS_ACTIVE );
		$ids['a_mk33_v11']       = $this->agreement( $gateway, AgreementVocabulary::CATEGORY_MARKETERS, 11, 33, AgreementVocabulary::STATUS_ACTIVE );
		$ids['a_mk35_v11']       = $this->agreement( $gateway, AgreementVocabulary::CATEGORY_MARKETERS, 11, 35, AgreementVocabulary::STATUS_ACTIVE );

		$ids['at_5001_30_10'] = $this->attribution( $gateway, 5001, 30, 10, AttributionVocabulary::ATTR_STATUS_ATTRIBUTED );
		$ids['at_5002_30_10'] = $this->attribution( $gateway, 5002, 30, 10, AttributionVocabulary::ATTR_STATUS_ATTRIBUTED );
		$ids['at_5003_30_11'] = $this->attribution( $gateway, 5003, 30, 11, AttributionVocabulary::ATTR_STATUS_ATTRIBUTED );
		$ids['at_5004_30_10'] = $this->attribution( $gateway, 5004, 30, 10, AttributionVocabulary::ATTR_STATUS_VOIDED );
		$ids['at_5005_30_10'] = $this->attribution( $gateway, 5005, 30, 10, AttributionVocabulary::ATTR_STATUS_ATTRIBUTED );
		$ids['at_5001_31_10'] = $this->attribution( $gateway, 5001, 31, 10, AttributionVocabulary::ATTR_STATUS_ATTRIBUTED );

		sma_commercial_seed_order( 5001, 'completed', [ [ 100, 1, 100.0 ] ], 60 );
		sma_commercial_seed_order( 5002, 'processing', [ [ 100, 2, 40.0 ] ], 61 );

		$ids['c_5001_30'] = $this->commission( $gateway, 5001, 30, $ids['at_5001_30_10'], 12.5, 100.0, AttributionVocabulary::COMM_STATUS_CALCULATED );
		$ids['c_5002_30'] = $this->commission( $gateway, 5002, 30, $ids['at_5002_30_10'], 5.0, 40.0, AttributionVocabulary::COMM_STATUS_REGISTERED );
		$ids['c_5001_31'] = $this->commission( $gateway, 5001, 31, $ids['at_5001_31_10'], 99.0, 800.0, AttributionVocabulary::COMM_STATUS_CALCULATED );

		return $ids;
	}

	/**
	 * @param CommercialGateway $gateway
	 * @param string            $category
	 * @param int               $vendor
	 * @param int               $party
	 * @param string            $status
	 * @return int
	 */
	private function agreement( CommercialGateway $gateway, $category, $vendor, $party, $status ) {
		$id = $gateway->insertAgreement( [
			'category'    => (string) $category,
			'vendor'      => (int) $vendor,
			'party'       => (int) $party,
			'sponsor'     => 0,
			'sponsorType' => '',
			'status'      => (string) $status,
			'terms'       => [ 'secret_terms' => 'must-never-leak' ],
			'validFrom'   => null,
			'validTo'     => null,
			'createdAt'   => 0,
			'history'     => [],
		] );
		if ( ! is_int( $id ) ) {
			throw new \RuntimeException( 'agreement seed failed' );
		}

		return $id;
	}

	/**
	 * @param CommercialGateway $gateway
	 * @param int               $order
	 * @param int               $party
	 * @param int               $vendor
	 * @param string            $status
	 * @return int
	 */
	private function attribution( CommercialGateway $gateway, $order, $party, $vendor, $status ) {
		$id = $gateway->insertAttribution( [
			'order'       => (int) $order,
			'product'     => 100,
			'vendor'      => (int) $vendor,
			'kind'        => 'marketer',
			'party'       => (int) $party,
			'agreement'   => 0,
			'assignment'  => 0,
			'sponsorRep'  => 0,
			'sponsorType' => '',
			'status'      => (string) $status,
			'fingerprint' => 'fp-' . $order . '-' . $party . '-' . $vendor,
			'history'     => [],
		] );
		if ( ! is_int( $id ) ) {
			throw new \RuntimeException( 'attribution seed failed' );
		}

		return $id;
	}

	/**
	 * @param CommercialGateway $gateway
	 * @param int               $order
	 * @param int               $party
	 * @param int               $attributionId
	 * @param float             $amount
	 * @param float             $base
	 * @param string            $status
	 * @return int
	 */
	private function commission( CommercialGateway $gateway, $order, $party, $attributionId, $amount, $base, $status ) {
		$id = $gateway->insertCommission( [
			'order'       => (int) $order,
			'product'     => 100,
			'attribution' => (int) $attributionId,
			'party'       => (int) $party,
			'level'       => 1,
			'agreement'   => 0,
			'mode'        => 'online',
			'type'        => 'marketer',
			'amount'      => (float) $amount,
			'payer'       => 'vendor',
			'payerVendor' => 0,
			'payerRep'    => 0,
			'funding'     => 'vendor',
			'pool'        => 0.0,
			'status'      => (string) $status,
			'basis'       => [ 'line_total' => (float) $base ],
			'history'     => [],
		] );
		if ( ! is_int( $id ) ) {
			throw new \RuntimeException( 'commission seed failed' );
		}

		return $id;
	}

	/* ------------------------------------------------------------------ *
	 * Helpers                                                             *
	 * ------------------------------------------------------------------ */

	/**
	 * @param int $userId
	 * @return void
	 */
	private function asUser( $userId ) {
		$GLOBALS['sma_com_current_user'] = (int) $userId;
	}

	/**
	 * Seeded in-memory Principal store. The P0 label mirrors the site option
	 * the fixture sets; creation here substitutes the controlled
	 * installation pass (P-02).
	 *
	 * @return InMemoryPrincipalRepository
	 */
	private function principalRepository() {
		$repository = new InMemoryPrincipalRepository();
		$repository->seed(
			[
				'principal_key'  => 'single_vendor:site:1',
				'principal_type' => Principal::TYPE_SINGLE_VENDOR,
				'status'         => Principal::STATUS_ACTIVE,
				'label'          => 'Synergy Test Store',
				'site_id'        => 1,
				'provider_state' => Principal::PROVIDER_STATE_NOT_APPLICABLE,
			]
		);

		return $repository;
	}

	/**
	 * @return PortalRestController
	 */
	private function controller() {
		$repository = $this->principalRepository();

		// `null` adapter = the production Dokan adapter. With no Dokan
		// functions loaded this is the single-vendor site (P8-D8 seam).
		return new PortalRestController(
			new CommercialGateway(),
			null,
			null,
			$repository,
			new PrincipalLifecycleService( $repository )
		);
	}

	/**
	 * @param P82FakeAdapter $adapter
	 * @return PortalRestController
	 */
	private function multiController( P82FakeAdapter $adapter ) {
		$repository = new InMemoryPrincipalRepository();

		return new PortalRestController(
			new CommercialGateway(),
			null,
			$adapter,
			$repository,
			new PrincipalLifecycleService( $repository, $adapter )
		);
	}

	/**
	 * @param CommercialGateway       $gateway
	 * @param ProviderAdapterInterface $adapter
	 * @param bool                    $withP0 Seed the single-vendor record.
	 * @return PrincipalResolver
	 */
	private function resolver( CommercialGateway $gateway, ProviderAdapterInterface $adapter, $withP0 = false ) {
		$repository = $withP0 ? $this->principalRepository() : new InMemoryPrincipalRepository();

		return new PrincipalResolver(
			$gateway,
			$adapter,
			null,
			$repository,
			new PrincipalLifecycleService( $repository, $adapter )
		);
	}

	/**
	 * @return P82FakeAdapter
	 */
	private function operationalAdapter() {
		$adapter           = new P82FakeAdapter();
		$adapter->available   = true;
		$adapter->operational = true;
		$adapter->vendors     = [ 10 => true, 11 => true ];
		$adapter->labels      = [ 10 => 'Store A', 11 => 'Store B' ];

		return $adapter;
	}

	/**
	 * @param \WP_REST_Response|WP_Error $result
	 * @param string                     $label
	 * @return array<string, mixed>
	 */
	private function data( $result, $label ) {
		if ( $result instanceof WP_Error ) {
			throw new \Exception( $label . ': unexpected WP_Error ' . $result->get_error_code() );
		}

		return $result->get_data();
	}

	/**
	 * @param mixed  $result
	 * @param int    $status
	 * @param string $label
	 * @return WP_Error
	 */
	private function expectError( $result, $status, $label ) {
		if ( ! $result instanceof WP_Error ) {
			throw new \Exception( $label . ': expected a closed denial, got a response' );
		}
		if ( $this->errorStatus( $result ) !== (int) $status ) {
			throw new \Exception( $label . ': expected status ' . $status . ', got ' . $this->errorStatus( $result ) );
		}

		return $result;
	}

	/**
	 * @param WP_Error $error
	 * @return int
	 */
	private function errorStatus( WP_Error $error ) {
		$data = $error->get_error_data( $error->get_error_code() );

		return (int) ( is_array( $data ) && isset( $data['status'] ) ? $data['status'] : 0 );
	}

	/**
	 * @param WP_Error $error
	 * @return string
	 */
	private function errorReason( WP_Error $error ) {
		$data = $error->get_error_data( $error->get_error_code() );

		return (string) ( is_array( $data ) && isset( $data['reason'] ) ? $data['reason'] : '' );
	}

	/**
	 * @param string $tag
	 * @param string $type action|filter|any
	 * @return int
	 */
	private function hookCount( $tag, $type = 'any' ) {
		$count = 0;
		foreach ( $GLOBALS['sma_com_hooks'] as $hook ) {
			if ( $hook[1] === $tag && ( $type === 'any' || $hook[0] === $type ) ) {
				$count++;
			}
		}

		return $count;
	}

	/**
	 * @return array<string, array<string, mixed>> route => registration
	 */
	private function portalRoutes() {
		$out = [];
		foreach ( $GLOBALS['sma_com_routes'] as $route ) {
			if ( $route['ns'] === 'sma-commercial/v1' && 0 === strpos( (string) $route['route'], '/portal/' ) ) {
				$out[ (string) $route['route'] ] = $route;
			}
		}

		return $out;
	}

	/**
	 * @param array $needles
	 * @param array $haystack
	 * @param string $label
	 * @return void
	 */
	private function assertContainsAll( array $needles, array $haystack, $label ) {
		foreach ( $needles as $needle ) {
			if ( ! in_array( $needle, $haystack, true ) ) {
				throw new \Exception( $label . ': missing ' . $needle . ' in [' . implode( ',', $haystack ) . ']' );
			}
		}
	}

	/**
	 * @param array $haystack
	 * @param array $needles
	 * @param string $label
	 * @return void
	 */
	private function assertContainsNone( array $needles, array $haystack, $label ) {
		foreach ( $needles as $needle ) {
			if ( in_array( $needle, $haystack, true ) ) {
				throw new \Exception( $label . ': forbidden ' . $needle . ' present' );
			}
		}
	}

	/* ------------------------------------------------------------------ *
	 * 1. PrincipalRef (opaque, non-persistent)                            *
	 * ------------------------------------------------------------------ */

	public function testPrincipalRefSingleVendorIsSiteScoped() {
		$ref = PrincipalRef::singleVendorSite( 0, 'Store' );

		if ( $ref->key() !== 'single_vendor:site:1' ) {
			throw new \Exception( 'unexpected single-vendor key: ' . $ref->key() );
		}
		if ( ! $ref->isSingleVendor() || $ref->mode() !== PrincipalRef::MODE_SINGLE ) {
			throw new \Exception( 'single-vendor mode not reported' );
		}
		if ( $ref->provider() !== null ) {
			throw new \Exception( 'single-vendor ref must not carry a provider' );
		}
	}

	public function testPrincipalRefMultivendorHidesProviderVendorIdOnWire() {
		$ref  = PrincipalRef::multivendor( 'dokan', 7, 'Store A' );
		$wire = $ref->toArray();

		if ( $ref->key() !== 'provider:dokan:7' ) {
			throw new \Exception( 'unexpected multivendor key: ' . $ref->key() );
		}
		if ( $ref->providerVendorId() !== 7 ) {
			throw new \Exception( 'provider vendor id lost' );
		}
		if ( array_key_exists( 'provider_vendor_id', $wire ) || array_key_exists( 'providerVendorId', $wire ) ) {
			throw new \Exception( 'provider vendor id must not be serialized to the wire contract' );
		}
		if ( $wire['provider'] !== 'dokan' || $wire['label'] !== 'Store A' ) {
			throw new \Exception( 'wire contract incomplete' );
		}
	}

	public function testPrincipalRefRejectsInvalidConstruction() {
		$threw = false;
		try {
			PrincipalRef::multivendor( 'dokan', 0 );
		} catch ( \InvalidArgumentException $error ) {
			$threw = true;
		}
		if ( ! $threw ) {
			throw new \Exception( 'zero provider vendor id must be rejected' );
		}

		$threw = false;
		try {
			new PrincipalRef( '', PrincipalRef::MODE_SINGLE );
		} catch ( \InvalidArgumentException $error ) {
			$threw = true;
		}
		if ( ! $threw ) {
			throw new \Exception( 'empty key must be rejected' );
		}
	}

	/* ------------------------------------------------------------------ *
	 * 2. Identity resolution (plugin records only)                        *
	 * ------------------------------------------------------------------ */

	public function testIdentityResolutionMatrix() {
		$this->world();
		$resolver = new PortalIdentityResolver( new CommercialGateway() );

		if ( $resolver->resolve( 0 ) !== null ) {
			throw new \Exception( 'guest must not resolve' );
		}
		if ( $resolver->resolve( 10 ) !== null ) {
			throw new \Exception( 'seller (synergyAgent) must not be a portal identity' );
		}
		if ( $resolver->resolve( 1 ) !== null ) {
			throw new \Exception( 'administrator (even with representative role) must not resolve' );
		}
		if ( $resolver->resolve( 40 ) !== null ) {
			throw new \Exception( 'plain customer must not resolve' );
		}
		if ( $resolver->resolve( 32 ) !== null ) {
			throw new \Exception( 'suspended marketer profile must not resolve' );
		}

		$rep = $resolver->resolve( 20 );
		if ( ! is_array( $rep ) || $rep['role'] !== PortalIdentityResolver::ROLE_REPRESENTATIVE ) {
			throw new \Exception( 'representative role must resolve as representative (precedence over marketer profile)' );
		}
		$marketer = $resolver->resolve( 30 );
		if ( ! is_array( $marketer ) || $marketer['role'] !== PortalIdentityResolver::ROLE_MARKETER ) {
			throw new \Exception( 'active marketer profile must resolve as marketer' );
		}
		if ( ! isset( $marketer['profile']['parent'] ) || (int) $marketer['profile']['parent'] !== 20 ) {
			throw new \Exception( 'marketer profile must be carried for supervision resolution' );
		}
	}

	/* ------------------------------------------------------------------ *
	 * 3. Principal resolution                                             *
	 * ------------------------------------------------------------------ */

	public function testSingleVendorPrincipalIsSiteScopedAndActive() {
		$this->world();
		$gateway = new CommercialGateway();

		// A fake adapter that reports "absent" models the no-provider site.
		$absent            = new P82FakeAdapter();
		$absent->available = false;
		$resolver          = $this->resolver( $gateway, $absent, true );

		foreach ( [ 20, 30 ] as $userId ) {
			$identity = ( new PortalIdentityResolver( $gateway ) )->resolve( $userId );
			$result   = $resolver->resolve( $identity, $userId );

			if ( empty( $result['ok'] ) || ! $result['principal'] instanceof PrincipalRef ) {
				throw new \Exception( 'single-vendor Principal must resolve for user ' . $userId );
			}
			if ( $result['principal']->key() !== 'single_vendor:site:1' ) {
				throw new \Exception( 'single-vendor Principal must be site-scoped' );
			}
			if ( $result['principal']->label() !== 'Synergy Test Store' ) {
				throw new \Exception( 'single-vendor label must come from the site, got ' . $result['principal']->label() );
			}
		}
	}

	public function testMultivendorPrincipalRequiresValidatedVendor() {
		$this->world();
		$gateway  = new CommercialGateway();
		$adapter  = $this->operationalAdapter();
		$resolver = $this->resolver( $gateway, $adapter );
		$ident    = new PortalIdentityResolver( $gateway );

		$expected = [
			20 => [ 'provider:dokan:10', 'Store A' ],
			21 => [ 'provider:dokan:11', 'Store B' ],
			30 => [ 'provider:dokan:10', 'Store A' ],
			33 => [ 'provider:dokan:11', 'Store B' ],
		];
		foreach ( $expected as $userId => $pair ) {
			$result = $resolver->resolve( $ident->resolve( $userId ), $userId );
			if ( empty( $result['ok'] ) || ! $result['principal'] instanceof PrincipalRef ) {
				throw new \Exception( 'multivendor Principal must resolve for user ' . $userId . ' (' . $result['reason'] . ')' );
			}
			if ( $result['principal']->key() !== $pair[0] ) {
				throw new \Exception( 'user ' . $userId . ' must resolve to ' . $pair[0] . ', got ' . $result['principal']->key() );
			}
			if ( $result['principal']->label() !== $pair[1] ) {
				throw new \Exception( 'user ' . $userId . ' label mismatch: ' . $result['principal']->label() );
			}
		}
	}

	public function testMultivendorDenialsFailClosed() {
		$this->world();
		$gateway  = new CommercialGateway();
		$adapter  = $this->operationalAdapter();
		$resolver = $this->resolver( $gateway, $adapter );
		$ident    = new PortalIdentityResolver( $gateway );

		$cases = [
			22 => PrincipalResolver::REASON_AMBIGUOUS_PRINCIPAL,
			23 => PrincipalResolver::REASON_INVALID_VENDOR,
			34 => PrincipalResolver::REASON_SUPERVISION_MISMATCH,
			35 => PrincipalResolver::REASON_SUPERVISION_MISMATCH,
			50 => PrincipalResolver::REASON_NO_SUPERVISOR,
		];
		foreach ( $cases as $userId => $reason ) {
			$result = $resolver->resolve( $ident->resolve( $userId ), $userId );
			if ( ! empty( $result['ok'] ) || $result['principal'] !== null ) {
				throw new \Exception( 'user ' . $userId . ' must be denied' );
			}
			if ( $result['reason'] !== $reason ) {
				throw new \Exception( 'user ' . $userId . ' expected reason ' . $reason . ', got ' . $result['reason'] );
			}
		}

		// Partial provider: present but not validating.
		$partial            = new P82FakeAdapter();
		$partial->available   = true;
		$partial->operational = false;
		$result             = $this->resolver( $gateway, $partial )->resolve( $ident->resolve( 20 ), 20 );
		if ( ! empty( $result['ok'] ) || $result['reason'] !== PrincipalResolver::REASON_PROVIDER_PARTIAL ) {
			throw new \Exception( 'partial provider must deny with provider_partial' );
		}
	}

	/* ------------------------------------------------------------------ *
	 * 4. My Account host: endpoint, menu, mount, assets                   *
	 * ------------------------------------------------------------------ */

	public function testEndpointIsAdditiveAndNeutral() {
		$this->world();
		$this->asUser( 0 );

		$portal = new AgentPortal();
		if ( AgentPortal::ENDPOINT !== 'synergy-portal' ) {
			throw new \Exception( 'endpoint slug must be neutral synergy-portal, got ' . AgentPortal::ENDPOINT );
		}
		if ( $this->hookCount( 'init' ) < 1 ) {
			throw new \Exception( 'portal must hook endpoint registration on init' );
		}
		$portal->register_endpoint();

		$endpoints = $GLOBALS['sma_p82']['rewrite_endpoints'];
		if ( count( $endpoints ) !== 1 ) {
			throw new \Exception( 'portal must register exactly ONE endpoint, got ' . count( $endpoints ) );
		}
		if ( $endpoints[0]['name'] !== 'synergy-portal' ) {
			throw new \Exception( 'endpoint slug mismatch: ' . $endpoints[0]['name'] );
		}
		if ( $endpoints[0]['places'] !== ( EP_ROOT | EP_PAGES ) ) {
			throw new \Exception( 'endpoint must register EP_ROOT|EP_PAGES' );
		}
	}

	public function testQueryVarAndSingleFlush() {
		$this->world();
		$portal = new AgentPortal();

		$vars = $portal->add_query_var( [ 'p' ] );
		$this->assertContainsAll( [ 'p', 'synergy-portal' ], $vars, 'query vars' );

		$portal->register_endpoint();
		$first = $GLOBALS['sma_p82']['flush_calls'];
		$portal = new AgentPortal();
		$portal->register_endpoint();
		$second = $GLOBALS['sma_p82']['flush_calls'];

		if ( $first !== 1 || $second !== 1 ) {
			throw new \Exception( 'flush must run once per marker version, got ' . $first . '/' . $second );
		}

		unset( $GLOBALS['sma_com_options'][ AgentPortal::REWRITE_MARKER ] );
		$portal = new AgentPortal();
		$portal->register_endpoint();
		if ( $GLOBALS['sma_p82']['flush_calls'] !== 2 ) {
			throw new \Exception( 'marker removal must trigger a new flush' );
		}
	}

	public function testMenuAppendedOnlyForPortalIdentities() {
		$this->world();
		$portal = new AgentPortal();
		$items  = [ 'dashboard' => 'Dashboard', 'orders' => 'Orders', 'edit-account' => 'Account' ];

		// Guests, customers, sellers, administrators and suspended marketers.
		foreach ( [ 0, 40, 10, 1, 32 ] as $userId ) {
			$this->asUser( $userId );
			$result = $portal->place_menu_item( $items );
			if ( $result !== $items ) {
				throw new \Exception( 'menu must be returned unchanged for user ' . $userId );
			}
		}

		// Representative and active marketer: appended, legacy order intact.
		foreach ( [ 20, 30 ] as $userId ) {
			$this->asUser( $userId );
			$result = $portal->place_menu_item( $items );
			if ( array_keys( $result ) !== [ 'dashboard', 'orders', 'edit-account', 'synergy-portal' ] ) {
				throw new \Exception( 'portal item must be APPENDED for user ' . $userId . ', got [' . implode( ',', array_keys( $result ) ) . ']' );
			}
			if ( $result['synergy-portal'] !== 'Synergy Portal' ) {
				throw new \Exception( 'unexpected portal label: ' . $result['synergy-portal'] );
			}
		}
	}

	public function testMenuFilterToleratesNonArrayInput() {
		$this->world();
		$this->asUser( 20 );

		$portal = new AgentPortal();
		if ( $portal->place_menu_item( null ) !== null ) {
			throw new \Exception( 'non-array menu input must pass through unchanged' );
		}
	}

	public function testMountNodeOnlyForPortalIdentities() {
		$this->world();
		$portal = new AgentPortal();

		$this->asUser( 20 );
		ob_start();
		$portal->render_portal();
		$html = (string) ob_get_clean();
		if ( strpos( $html, 'id="sma-portal-root"' ) === false ) {
			throw new \Exception( 'representative mount node missing: ' . $html );
		}
		if ( strpos( $html, 'data-endpoint="synergy-portal"' ) === false ) {
			throw new \Exception( 'mount node must carry the neutral endpoint attribute' );
		}

		foreach ( [ 0, 40, 10, 1, 32 ] as $userId ) {
			$this->asUser( $userId );
			ob_start();
			$portal->render_portal();
			$html = (string) ob_get_clean();
			if ( trim( $html ) !== '' ) {
				throw new \Exception( 'non-portal user ' . $userId . ' must not receive portal markup' );
			}
		}
	}

	public function testAssetsEnqueueOnPortalViewOnly() {
		$this->world();
		$this->asUser( 20 );

		$portal = new AgentPortal();
		$GLOBALS['sma_p82']['query_vars'] = [ 'synergy-portal' => AgentPortal::ENDPOINT ];
		$portal->assets();

		$this->assertContainsAll( [ 'sma-portal-app' ], $GLOBALS['sma_p82']['enqueued_styles'], 'styles' );
		$this->assertContainsAll( [ 'sma-portal-app' ], $GLOBALS['sma_p82']['enqueued_scripts'], 'scripts' );

		$script = $GLOBALS['sma_p82']['scripts']['sma-portal-app'];
		if ( strpos( $script['src'], '/build/portal-app/js/sma-portal' ) === false ) {
			throw new \Exception( 'portal script URL must point at build/portal-app/js/sma-portal*, got ' . $script['src'] );
		}
		if ( $script['src'] === '' || $script['ver'] === '' || $script['ver'] === '0' ) {
			throw new \Exception( 'portal script must be versioned by filemtime' );
		}

		// Canonical endpoint URL: add_rewrite_endpoint() sets the query var to
		// '' — that IS the portal view (PD-04), so the assets must enqueue.
		sma_p82_reset();
		$this->asUser( 20 );
		$GLOBALS['sma_p82']['query_vars'] = [ 'synergy-portal' => '' ];
		$portal->assets();
		$this->assertContainsAll( [ 'sma-portal-app' ], $GLOBALS['sma_p82']['enqueued_styles'], 'canonical styles' );
		$this->assertContainsAll( [ 'sma-portal-app' ], $GLOBALS['sma_p82']['enqueued_scripts'], 'canonical scripts' );

		// Trailing segment keeps loading the same bundle.
		sma_p82_reset();
		$this->asUser( 20 );
		$GLOBALS['sma_p82']['query_vars'] = [ 'synergy-portal' => 'detail' ];
		$portal->assets();
		$this->assertContainsAll( [ 'sma-portal-app' ], $GLOBALS['sma_p82']['enqueued_scripts'], 'trailing scripts' );

		// No portal query var at all: a clean My Account view.
		sma_p82_reset();
		$this->asUser( 20 );
		$GLOBALS['sma_p82']['query_vars'] = [];
		$portal->assets();
		if ( ! empty( $GLOBALS['sma_p82']['enqueued_scripts'] ) ) {
			throw new \Exception( 'assets must not enqueue outside the portal view' );
		}

		// Not My Account at all.
		sma_p82_reset();
		$GLOBALS['sma_p82']['is_account_page'] = false;
		$GLOBALS['sma_p82']['query_vars']      = [ 'synergy-portal' => AgentPortal::ENDPOINT ];
		$portal->assets();
		if ( ! empty( $GLOBALS['sma_p82']['enqueued_scripts'] ) ) {
			throw new \Exception( 'assets must not enqueue outside My Account' );
		}
	}

	public function testAssetsSkippedForNonPortalIdentities() {
		$this->world();
		$portal = new AgentPortal();

		foreach ( [ 0, 40, 10, 1, 32 ] as $userId ) {
			sma_p82_reset();
			$this->asUser( $userId );
			$GLOBALS['sma_p82']['query_vars'] = [ 'synergy-portal' => AgentPortal::ENDPOINT ];
			$portal->assets();

			if ( ! empty( $GLOBALS['sma_p82']['enqueued_scripts'] ) || ! empty( $GLOBALS['sma_p82']['enqueued_styles'] ) ) {
				throw new \Exception( 'non-portal user ' . $userId . ' must not receive portal assets' );
			}
		}
	}

	public function testRuntimeConfigUsesExistingNamespaceAndDecodesCurrency() {
		$this->world();
		$this->asUser( 20 );

		$assets = new AgentPortalAssets();
		$config = $assets->runtime_config();

		if ( strpos( $config['restRoot'], 'sma-commercial/v1' ) === false ) {
			throw new \Exception( 'runtime config must target sma-commercial/v1, got ' . $config['restRoot'] );
		}
		if ( $config['wpRestNonce'] === '' ) {
			throw new \Exception( 'runtime config must carry a wp_rest nonce' );
		}
		if ( $config['i18nLanguage'] !== 'fa' ) {
			throw new \Exception( 'fa_IR must map to fa' );
		}
		if ( $config['myAccountUrl'] !== 'http://wp.test/my-account/' ) {
			throw new \Exception( 'my account URL missing' );
		}
		if ( $config['currencySymbol'] === '' || strpos( $config['currencySymbol'], '&#' ) !== false ) {
			throw new \Exception( 'currency symbol must be decoded, got ' . $config['currencySymbol'] );
		}
		if ( $config['endpoint'] !== 'synergy-portal' ) {
			throw new \Exception( 'runtime config endpoint must be neutral' );
		}

		$GLOBALS['sma_p82']['locale'] = 'en_US';
		$configEn = $assets->runtime_config();
		if ( $configEn['i18nLanguage'] !== 'en' ) {
			throw new \Exception( 'en_US must map to en' );
		}
	}

	public function testRtlMirrorOnlyOnRtlSites() {
		$this->world();
		$this->asUser( 20 );
		$portal = new AgentPortal();
		$GLOBALS['sma_p82']['query_vars'] = [ 'synergy-portal' => AgentPortal::ENDPOINT ];

		$GLOBALS['sma_p82']['is_rtl'] = true;
		$portal->assets();
		$this->assertContainsAll( [ 'sma-portal-app', 'sma-portal-app-rtl' ], $GLOBALS['sma_p82']['enqueued_styles'], 'rtl styles' );
		$rtl = $GLOBALS['sma_p82']['styles']['sma-portal-app-rtl'];
		if ( strpos( $rtl['src'], '.rtl.css' ) === false ) {
			throw new \Exception( 'RTL style must point at the .rtl.css mirror' );
		}

		sma_p82_reset();
		$this->asUser( 20 );
		$GLOBALS['sma_p82']['query_vars'] = [ 'synergy-portal' => AgentPortal::ENDPOINT ];
		$portal->assets();
		if ( in_array( 'sma-portal-app-rtl', $GLOBALS['sma_p82']['enqueued_styles'], true ) ) {
			throw new \Exception( 'RTL mirror must not load on LTR sites' );
		}
	}

	public function testAssetDiscoveryAndWooCommerceFailSafe() {
		$assets   = new AgentPortalAssets();
		$manifest = $assets->build_manifest( 'C:/sma-no-such-build-dir-' . uniqid() );

		foreach ( [ 'js', 'css', 'rtl_css' ] as $key ) {
			if ( $manifest[ $key ] !== '' ) {
				throw new \Exception( 'missing artifacts must yield an empty ' . $key );
			}
		}
		if ( $manifest['version'] !== '0' ) {
			throw new \Exception( 'missing artifacts must yield version 0' );
		}

		$this->world();
		$this->asUser( 20 );
		$GLOBALS['sma_p82']['wc_present'] = false;
		$config = $assets->runtime_config();
		if ( $config['currencySymbol'] !== '' || $config['myAccountUrl'] !== '' ) {
			throw new \Exception( 'missing WooCommerce must degrade to empty values' );
		}
	}

	/* ------------------------------------------------------------------ *
	 * 5. Portal REST routes: transport + server-side pipeline             *
	 * ------------------------------------------------------------------ */

	public function testPortalRoutesAreSixReadOnlyRoutesInExistingNamespace() {
		$this->world();
		$this->controller()->register_routes();

		$routes = $this->portalRoutes();
		$expected = [ '/portal/context', '/portal/agreements', '/portal/supervision', '/portal/orders', '/portal/customers', '/portal/financials', '/portal/withdrawals', '/portal/marketer/access-mode', '/portal/verification', '/portal/verification/file' ];
		if ( array_keys( $routes ) !== $expected ) {
			throw new \Exception( 'portal routes mismatch: [' . implode( ',', array_keys( $routes ) ) . ']' );
		}
		// PO decision 2026-12-17: /portal/withdrawals has a READ list route and
		// a CREATABLE submit route. PO decision 2026-12-18: marketer self-service
		// access mode registers a CREATABLE route. Every other route is READABLE.
		$withdrawMethods = [];
		$accessMethods   = [];
		$verifyMethods   = [];
		foreach ( $GLOBALS['sma_com_routes'] as $registered ) {
			if ( $registered['ns'] !== 'sma-commercial/v1' ) {
				continue;
			}
			if ( $registered['route'] === '/portal/withdrawals' ) {
				$withdrawMethods[] = $registered['methods'];
			}
			if ( $registered['route'] === '/portal/marketer/access-mode' ) {
				$accessMethods[] = $registered['methods'];
			}
			if ( $registered['route'] === '/portal/verification' ) {
				$verifyMethods[] = $registered['methods'];
			}
		}
		sort( $withdrawMethods );
		if ( $withdrawMethods !== [ 'GET', 'POST' ] ) {
			throw new \Exception( 'portal withdrawals must register READABLE + CREATABLE: ' . implode( ',', $withdrawMethods ) );
		}
		if ( $accessMethods !== [ 'POST' ] ) {
			throw new \Exception( 'marketer access-mode must register CREATABLE only: ' . implode( ',', $accessMethods ) );
		}
		sort( $verifyMethods );
		if ( $verifyMethods !== [ 'GET', 'POST' ] ) {
			throw new \Exception( 'portal verification must register READABLE + CREATABLE: ' . implode( ',', $verifyMethods ) );
		}
		foreach ( $routes as $path => $route ) {
			if ( $path === '/portal/withdrawals' || $path === '/portal/marketer/access-mode' || $path === '/portal/verification' ) {
				continue;
			}
			if ( $route['methods'] !== \WP_REST_Server::READABLE ) {
				throw new \Exception( $path . ' must be READABLE only' );
			}
			$permission = is_array( $route['permission'] ) ? $route['permission'] : [];
			if ( ( $permission[1] ?? '' ) !== 'require_participant' ) {
				throw new \Exception( $path . ' must gate with require_participant' );
			}
		}
		if ( array_key_exists( '/portal/products', $routes ) ) {
			throw new \Exception( 'no products route may exist in the portal' );
		}
	}

	public function testTransportGateRefusesGuests() {
		$this->world();
		$this->asUser( 0 );
		$controller = $this->controller();
		$controller->register_routes();

		$routes     = $this->portalRoutes();
		$permission = $routes['/portal/context']['permission'];
		$refusal    = call_user_func( $permission );

		$this->expectError( $refusal, 401, 'guest transport gate' );

		// Defense in depth: direct callback bypass is still refused.
		$this->expectError( $controller->context( new \WP_REST_Request() ), 401, 'direct guest callback' );
	}

	public function testContextForRepresentativeAndMarketer() {
		$this->world();
		$controller = $this->controller();

		$this->asUser( 20 );
		$rep = $this->data( $controller->context( new \WP_REST_Request() ), 'representative context' );

		if ( $rep['role'] !== 'representative' ) {
			throw new \Exception( 'representative role mismatch' );
		}
		if ( $rep['principal']['key'] !== 'single_vendor:site:1' || $rep['mode'] !== 'single' ) {
			throw new \Exception( 'single-vendor Principal not exposed' );
		}
		if ( $rep['principal']['label'] !== 'Synergy Test Store' ) {
			throw new \Exception( 'Principal label must be the site business name' );
		}
		$this->assertContainsAll( [ 'dashboard', 'agreements', 'supervision', 'withdrawals', 'financials', 'legacy' ], $rep['sections'], 'representative sections' );
		$this->assertContainsNone( [ 'orders' ], $rep['sections'], 'representative sections' );
		if ( (int) $rep['counts']['agreements_total'] !== 4 || (int) $rep['counts']['agreements_active'] !== 2 ) {
			throw new \Exception( 'representative agreement counts wrong: ' . wp_json_encode( $rep['counts'] ) );
		}
		if ( (int) $rep['counts']['supervision_total'] !== 3 ) {
			throw new \Exception( 'representative supervision count must be 3, got ' . $rep['counts']['supervision_total'] );
		}
		if ( $rep['counts']['orders_total'] !== null ) {
			throw new \Exception( 'representative must not receive an order count' );
		}
		if ( $rep['marketer'] !== null ) {
			throw new \Exception( 'representative must not receive marketer block' );
		}
		if ( count( $rep['legacy_links'] ) !== 2 ) {
			throw new \Exception( 'representative must receive 2 remaining legacy links (withdraw pages retired), got ' . count( $rep['legacy_links'] ) );
		}
		$legacyKeys = array_map( static function ( $link ) { return (string) $link['key']; }, $rep['legacy_links'] );
		if ( $legacyKeys !== [ 'representative', 'representative-documents' ] ) {
			throw new \Exception( 'unexpected legacy link keys: ' . implode( ',', $legacyKeys ) );
		}
		foreach ( $rep['legacy_links'] as $link ) {
			if ( strpos( $link['url'], 'http://wp.test/my-account/' ) !== 0 ) {
				throw new \Exception( 'legacy link URL must point at My Account: ' . $link['url'] );
			}
		}

		$this->asUser( 30 );
		$mk = $this->data( $controller->context( new \WP_REST_Request() ), 'marketer context' );
		if ( $mk['role'] !== 'marketer' ) {
			throw new \Exception( 'marketer role mismatch' );
		}
		$this->assertContainsAll( [ 'dashboard', 'agreements', 'supervision', 'orders', 'financials' ], $mk['sections'], 'marketer sections' );
		$this->assertContainsNone( [ 'legacy' ], $mk['sections'], 'marketer sections' );
		if ( (int) $mk['counts']['orders_total'] !== 4 ) {
			throw new \Exception( 'marketer order count must be 4 in single-vendor mode, got ' . $mk['counts']['orders_total'] );
		}
		if ( $mk['counts']['supervision_total'] !== null ) {
			throw new \Exception( 'marketer must not receive a supervision count' );
		}
		if ( $mk['marketer']['access_mode'] !== 'online' || $mk['marketer']['contact_access'] !== false ) {
			throw new \Exception( 'marketer privacy must default to Online without contact access' );
		}
		if ( (int) $mk['marketer']['supervisor']['id'] !== 20 ) {
			throw new \Exception( 'marketer supervisor mismatch' );
		}
		if ( ! empty( $mk['legacy_links'] ) ) {
			throw new \Exception( 'marketer must not receive legacy links' );
		}
	}

	public function testContextDeniedForEveryNonAudience() {
		$this->world();
		$controller = $this->controller();

		foreach ( [ 10, 1, 40, 32 ] as $userId ) {
			$this->asUser( $userId );
			$error = $this->expectError( $controller->context( new \WP_REST_Request() ), 403, 'non-audience ' . $userId );
			if ( $this->errorReason( $error ) !== 'no_identity' ) {
				throw new \Exception( 'user ' . $userId . ' must be denied with no_identity, got ' . $this->errorReason( $error ) );
			}
		}
	}

	public function testAgreementsPayloadIsNarrowAndPrincipalScoped() {
		$this->world();
		$controller = $this->controller();

		$this->asUser( 20 );
		$body = $this->data( $controller->agreements( new \WP_REST_Request() ), 'representative agreements' );
		$items = $body['items'];
		if ( count( $items ) !== 4 ) {
			throw new \Exception( 'representative must see 4 agreements, got ' . count( $items ) );
		}
		$categories = [];
		$statuses   = [];
		foreach ( $items as $item ) {
			$keys = array_keys( $item );
			sort( $keys );
			if ( $keys !== [ 'category', 'created_at', 'id', 'status', 'valid_from', 'valid_to' ] ) {
				throw new \Exception( 'agreement payload must carry allow-listed fields only, got [' . implode( ',', $keys ) . ']' );
			}
			$categories[] = $item['category'];
			$statuses[]   = $item['status'];
		}
		$this->assertContainsAll( [ 'representatives', 'affiliates' ], $categories, 'agreement categories' );
		if ( ! in_array( 'terminated', $statuses, true ) ) {
			throw new \Exception( 'terminated agreements must be preserved (no historical rewrite)' );
		}
		if ( strpos( (string) wp_json_encode( $body ), 'must-never-leak' ) !== false ) {
			throw new \Exception( 'contract terms must never reach the portal payload' );
		}

		$this->asUser( 30 );
		$mk = $this->data( $controller->agreements( new \WP_REST_Request() ), 'marketer agreements' );
		if ( count( $mk['items'] ) !== 1 || $mk['items'][0]['category'] !== 'marketers' ) {
			throw new \Exception( 'marketer must see exactly their own marketer agreement' );
		}
	}

	public function testOrdersPayloadIsOnlineMarketerOnlyAndNarrow() {
		$this->world();
		$controller = $this->controller();

		$this->asUser( 30 );
		$body  = $this->data( $controller->orders( new \WP_REST_Request() ), 'marketer orders' );
		$rows  = $body['items'];
		$byOrder = [];
		foreach ( $rows as $row ) {
			$keys = array_keys( $row );
			sort( $keys );
			if ( $keys !== [ 'commission_amount', 'commission_base', 'commission_id', 'commission_status', 'order_id', 'order_status' ] ) {
				throw new \Exception( 'order payload must carry approved fields only, got [' . implode( ',', $keys ) . ']' );
			}
			$byOrder[ (int) $row['order_id'] ] = $row;
		}
		if ( array_keys( $byOrder ) !== [ 5001, 5002, 5003, 5005 ] ) {
			throw new \Exception( 'marketer must see exactly own attributed orders, got [' . implode( ',', array_keys( $byOrder ) ) . ']' );
		}
		if ( $byOrder[5001]['order_status'] !== 'completed' || (float) $byOrder[5001]['commission_base'] !== 100.0
			|| (float) $byOrder[5001]['commission_amount'] !== 12.5 || $byOrder[5001]['commission_status'] !== 'calculated' ) {
			throw new \Exception( 'order 5001 commission projection mismatch: ' . wp_json_encode( $byOrder[5001] ) );
		}
		if ( (float) $byOrder[5001]['commission_amount'] === 99.0 ) {
			throw new \Exception( "another marketer's commission leaked" );
		}
		if ( $byOrder[5002]['order_status'] !== 'processing' ) {
			throw new \Exception( 'order 5002 status mismatch' );
		}
		if ( (int) $byOrder[5003]['commission_id'] !== 0 || $byOrder[5003]['order_status'] !== null ) {
			throw new \Exception( 'order without commission/unknown order must be explicit null/0' );
		}

		$encoded = (string) wp_json_encode( $body );
		foreach ( [ 'phone', 'address', 'email', 'billing', 'shipping', 'customer' ] as $forbidden ) {
			if ( stripos( $encoded, $forbidden ) !== false ) {
				throw new \Exception( 'privacy leak: ' . $forbidden . ' present in the order payload' );
			}
		}

		$this->asUser( 20 );
		$this->expectError( $controller->orders( new \WP_REST_Request() ), 403, 'representative orders' );
	}

	public function testSupervisionPayloads() {
		$this->world();
		$controller = $this->controller();

		$this->asUser( 20 );
		$rep = $this->data( $controller->supervision( new \WP_REST_Request() ), 'representative supervision' );
		if ( $rep['role'] !== 'representative' ) {
			throw new \Exception( 'supervision role mismatch' );
		}
		$ids = array_map( static function ( $marketer ) {
			return (int) $marketer['id'];
		}, $rep['marketers'] );
		if ( $ids !== [ 30, 31, 35 ] ) {
			throw new \Exception( 'representative must supervise exactly [30,31,35], got [' . implode( ',', $ids ) . ']' );
		}
		if ( $rep['contact_access'] !== false ) {
			throw new \Exception( 'representative supervision must not imply contact access' );
		}
		foreach ( $rep['marketers'] as $marketer ) {
			if ( array_keys( $marketer ) !== [ 'id', 'name', 'status' ] ) {
				throw new \Exception( 'supervision marketer payload must be allow-listed' );
			}
		}

		$this->asUser( 30 );
		$mk = $this->data( $controller->supervision( new \WP_REST_Request() ), 'marketer supervision' );
		if ( $mk['role'] !== 'marketer' || (int) $mk['supervisor']['id'] !== 20 ) {
			throw new \Exception( 'marketer supervisor mismatch' );
		}
		if ( $mk['access_mode'] !== 'online' || $mk['contact_access'] !== false ) {
			throw new \Exception( 'marketer access mode must be Online without contact access' );
		}
	}

	public function testMultivendorPipelineScopesToValidatedVendor() {
		$this->world();
		$controller = $this->multiController( $this->operationalAdapter() );

		$this->asUser( 20 );
		$rep = $this->data( $controller->context( new \WP_REST_Request() ), 'mv representative context' );
		if ( $rep['principal']['key'] !== 'provider:dokan:10' || $rep['mode'] !== 'multivendor' ) {
			throw new \Exception( 'multivendor Principal mismatch: ' . $rep['principal']['key'] );
		}
		if ( $rep['principal']['label'] !== 'Store A' ) {
			throw new \Exception( 'validated vendor label missing' );
		}

		// Agreements exclude the vendor-99 record in multivendor mode.
		$agreements = $this->data( $controller->agreements( new \WP_REST_Request() ), 'mv agreements' );
		if ( count( $agreements['items'] ) !== 3 ) {
			throw new \Exception( 'multivendor agreements must exclude foreign vendors, got ' . count( $agreements['items'] ) );
		}

		// Supervision excludes marketer 35 (own vendor 11).
		$supervision = $this->data( $controller->supervision( new \WP_REST_Request() ), 'mv supervision' );
		$ids         = array_map( static function ( $marketer ) {
			return (int) $marketer['id'];
		}, $supervision['marketers'] );
		if ( $ids !== [ 30, 31 ] ) {
			throw new \Exception( 'multivendor supervision must be [30,31], got [' . implode( ',', $ids ) . ']' );
		}

		$this->asUser( 30 );
		$orders = $this->data( $controller->orders( new \WP_REST_Request() ), 'mv orders' );
		$orderIds = array_map( static function ( $row ) {
			return (int) $row['order_id'];
		}, $orders['items'] );
		if ( $orderIds !== [ 5001, 5002, 5005 ] ) {
			throw new \Exception( 'multivendor orders must exclude the foreign vendor, got [' . implode( ',', $orderIds ) . ']' );
		}

		$this->asUser( 21 );
		$rep21 = $this->data( $controller->context( new \WP_REST_Request() ), 'mv rep21 context' );
		if ( $rep21['principal']['key'] !== 'provider:dokan:11' ) {
			throw new \Exception( 'representative 21 must resolve to vendor 11' );
		}
	}

	public function testMultivendorDenialsReachTheTransport() {
		$this->world();
		$controller = $this->multiController( $this->operationalAdapter() );

		$cases = [
			22 => PrincipalResolver::REASON_AMBIGUOUS_PRINCIPAL,
			23 => PrincipalResolver::REASON_INVALID_VENDOR,
			34 => PrincipalResolver::REASON_SUPERVISION_MISMATCH,
			35 => PrincipalResolver::REASON_SUPERVISION_MISMATCH,
			50 => PrincipalResolver::REASON_NO_SUPERVISOR,
		];
		foreach ( $cases as $userId => $reason ) {
			$this->asUser( $userId );
			$error = $this->expectError( $controller->context( new \WP_REST_Request() ), 403, 'mv user ' . $userId );
			if ( $this->errorReason( $error ) !== $reason ) {
				throw new \Exception( 'mv user ' . $userId . ' expected ' . $reason . ', got ' . $this->errorReason( $error ) );
			}
		}

		$partial            = new P82FakeAdapter();
		$partial->available   = true;
		$partial->operational = false;
		$this->asUser( 20 );
		$error = $this->expectError( $this->multiController( $partial )->context( new \WP_REST_Request() ), 403, 'partial provider' );
		if ( $this->errorReason( $error ) !== PrincipalResolver::REASON_PROVIDER_PARTIAL ) {
			throw new \Exception( 'partial provider reason mismatch' );
		}

		$unvalidated           = new P82FakeAdapter();
		$unvalidated->available   = true;
		$unvalidated->operational = true;
		$unvalidated->vendors     = [];
		$this->asUser( 20 );
		$error = $this->expectError( $this->multiController( $unvalidated )->context( new \WP_REST_Request() ), 403, 'invalid vendor' );
		if ( $this->errorReason( $error ) !== PrincipalResolver::REASON_INVALID_VENDOR ) {
			throw new \Exception( 'unvalidated vendor reason mismatch' );
		}
	}

	/* ------------------------------------------------------------------ *
	 * 6. Corrected commercial controller (rejected-defect regression)     *
	 * ------------------------------------------------------------------ */

	public function testRejectedVendorProductsRouteIsGone() {
		$this->world();
		$dispatcher = new P82Dispatcher();
		$gateway    = new CommercialGateway();
		$manager    = new ModuleManager( $dispatcher, null, null );
		$controller = new CommercialRestController( $manager, $gateway, null );
		$controller->register_routes();

		$routes = [];
		foreach ( $GLOBALS['sma_com_routes'] as $route ) {
			$routes[ (string) $route['route'] ] = $route;
		}
		if ( array_key_exists( '/me/products', $routes ) ) {
			throw new \Exception( 'rejected /me/products route must be removed' );
		}
		if ( ! array_key_exists( '/me/agreements', $routes ) ) {
			throw new \Exception( '/me/agreements must stay registered (P8-D5)' );
		}
	}

	public function testMyAgreementsDeniesAdminAndGuests() {
		$this->world();
		$dispatcher = new P82Dispatcher();
		$gateway    = new CommercialGateway();
		$manager    = new ModuleManager( $dispatcher, null, null );
		$controller = new CommercialRestController( $manager, $gateway, null );

		$this->asUser( 0 );
		$this->expectError( $controller->my_agreements( new \WP_REST_Request() ), 401, 'guest my_agreements' );

		$this->asUser( 1 );
		$this->expectError( $controller->my_agreements( new \WP_REST_Request() ), 403, 'admin my_agreements' );
	}

	/* ------------------------------------------------------------------ *
	 * 7. Legacy coexistence (P8-D5)                                       *
	 * ------------------------------------------------------------------ */

	public function testLegacyRepresentativeInterfaceCoexistsWithoutDisplacement() {
		$this->world();
		$this->asUser( 20 );

		// Boot the LEGACY interface first (its hooks must survive), then the portal.
		new RepresentativeDashboard();
		new AgentPortal();

		$menuHooks = $this->hookCount( 'woocommerce_account_menu_items' );
		if ( $menuHooks !== 2 ) {
			throw new \Exception( 'both menu filters must be registered (legacy + portal), got ' . $menuHooks );
		}

		foreach ( [
			'woocommerce_account_representative_endpoint',
			'woocommerce_account_representative-documents_endpoint',
			'woocommerce_account_representative-orders_endpoint',
			'woocommerce_after_my_account',
		] as $legacy_tag ) {
			if ( $this->hookCount( $legacy_tag ) < 1 ) {
				throw new \Exception( 'legacy hook removed: ' . $legacy_tag );
			}
		}

		if ( $this->hookCount( 'woocommerce_account_synergy-portal_endpoint' ) !== 1 ) {
			throw new \Exception( 'portal endpoint hook must be registered exactly once' );
		}

		$legacy = new RepresentativeDashboard();
		$portal = new AgentPortal();
		$core   = [ 'dashboard' => 'Dashboard', 'orders' => 'Orders', 'edit-account' => 'Account' ];

		$afterLegacy = $legacy->place_representative_menu( $core );
		$combined    = $portal->place_menu_item( $afterLegacy );

		$expected = [
			'representative',
			'representative-documents',
			'dashboard',
			'orders',
			'edit-account',
			'synergy-portal',
		];
		if ( array_keys( $combined ) !== $expected ) {
			throw new \Exception( 'legacy menu order not preserved: [' . implode( ',', array_keys( $combined ) ) . ']' );
		}
	}

	/* ------------------------------------------------------------------ *
	 * 8. Offline Marketer contact access + customer responsibility        *
	 *    (BIZ-D021, Phase 8.2 closure)                                    *
	 * ------------------------------------------------------------------ */

	/**
	 * @return PrincipalRef
	 */
	private function singlePrincipal() {
		return PrincipalRef::singleVendorSite( 1, 'Synergy Test Store' );
	}

	/**
	 * @param int $vendor
	 * @return PrincipalRef
	 */
	private function vendorPrincipal( $vendor = 10 ) {
		return PrincipalRef::multivendor( 'dokan', (int) $vendor, 'Store' );
	}

	public function testMarketerAccessModeAssignedBySupervisingRepresentative() {
		$this->world();
		$gateway = new CommercialGateway();
		$modes   = new MarketerAccessMode( $gateway );

		if ( $modes->mode( 30 ) !== MarketerAccessMode::MODE_ONLINE || $modes->allowsContact( 30 ) ) {
			throw new \Exception( 'absent type must fail safe to Online without contact access' );
		}

		$result = $modes->setMode( 20, 30, MarketerAccessMode::MODE_OFFLINE, 'field follow-up' );
		if ( empty( $result['ok'] ) || empty( $result['changed'] ) ) {
			throw new \Exception( 'supervising representative must be able to assign Offline: ' . wp_json_encode( $result ) );
		}
		if ( $modes->mode( 30 ) !== MarketerAccessMode::MODE_OFFLINE || ! $modes->allowsContact( 30 ) ) {
			throw new \Exception( 'Offline assignment not effective immediately' );
		}

		$history = $modes->history( 30 );
		if ( count( $history ) !== 1 ) {
			throw new \Exception( 'mode change must append one audit entry' );
		}
		$entry = $history[0];
		if ( $entry['from'] !== MarketerAccessMode::MODE_ONLINE
			|| $entry['to'] !== MarketerAccessMode::MODE_OFFLINE
			|| (int) $entry['actor'] !== 20
			|| (int) $entry['at'] <= 0
			|| $entry['reason'] !== 'field follow-up' ) {
			throw new \Exception( 'mode audit entry mismatch: ' . wp_json_encode( $entry ) );
		}

		// No type change is a no-op (no duplicate audit noise).
		$noop = $modes->setMode( 20, 30, MarketerAccessMode::MODE_OFFLINE );
		if ( empty( $noop['ok'] ) || ! empty( $noop['changed'] ) || count( $modes->history( 30 ) ) !== 1 ) {
			throw new \Exception( 'repeating the current mode must be a no-op' );
		}

		if ( ! empty( $modes->setMode( 21, 30, MarketerAccessMode::MODE_ONLINE )['ok'] ) ) {
			throw new \Exception( 'a non-supervising representative must not change the type' );
		}
		if ( ! empty( $modes->setMode( 1, 30, MarketerAccessMode::MODE_ONLINE )['ok'] ) ) {
			throw new \Exception( 'an administrator must not change the portal type' );
		}
		if ( ! empty( $modes->setMode( 20, 30, 'sometimes' )['ok'] ) ) {
			throw new \Exception( 'an invalid mode must be refused' );
		}

		// The change is visible through the per-request supervision payload.
		$controller = $this->controller();
		$this->asUser( 30 );
		$mk = $this->data( $controller->context( new \WP_REST_Request() ), 'offline marketer context' );
		if ( $mk['marketer']['access_mode'] !== 'offline' || $mk['marketer']['contact_access'] !== true ) {
			throw new \Exception( 'context must expose the assigned Offline mode and contact access' );
		}

		$return = $modes->setMode( 20, 30, MarketerAccessMode::MODE_ONLINE, 'back online' );
		if ( empty( $return['ok'] ) || $modes->allowsContact( 30 ) || count( $modes->history( 30 ) ) !== 2 ) {
			throw new \Exception( 'returning to Online must revoke contact access immediately and append history' );
		}
	}

	public function testMarketerSelfServiceAccessMode() {
		$this->world();
		$gateway = new CommercialGateway();
		$modes   = new MarketerAccessMode( $gateway );

		// Initial mode is Online.
		if ( $modes->mode( 30 ) !== MarketerAccessMode::MODE_ONLINE ) {
			throw new \Exception( 'initial marketer mode must be Online' );
		}

		$off = $modes->setOwnMode( 30, MarketerAccessMode::MODE_OFFLINE, 'lunch break' );
		if ( empty( $off['ok'] ) || empty( $off['changed'] ) || $modes->mode( 30 ) !== MarketerAccessMode::MODE_OFFLINE || ! $modes->allowsContact( 30 ) ) {
			throw new \Exception( 'a marketer must be able to set own Offline mode: ' . wp_json_encode( $off ) );
		}
		$history = $modes->history( 30 );
		if ( count( $history ) !== 1 || (int) $history[0]['actor'] !== 30 || ( $history[0]['source'] ?? '' ) !== 'self' ) {
			throw new \Exception( 'self-service change must record the actor and source in history' );
		}

		// Repeating the current mode is a no-op.
		$noop = $modes->setOwnMode( 30, MarketerAccessMode::MODE_OFFLINE );
		if ( empty( $noop['ok'] ) || ! empty( $noop['changed'] ) || count( $modes->history( 30 ) ) !== 1 ) {
			throw new \Exception( 'repeating the current own mode must be a no-op' );
		}

		// Invalid mode, non-marketer actor and administrator are refused.
		if ( ! empty( $modes->setOwnMode( 30, 'sometimes' )['ok'] ) ) {
			throw new \Exception( 'an invalid mode must be refused' );
		}
		if ( ! empty( $modes->setOwnMode( 20, MarketerAccessMode::MODE_OFFLINE )['ok'] ) ) {
			throw new \Exception( 'a non-marketer must not change own marketer mode' );
		}
		if ( ! empty( $modes->setOwnMode( 1, MarketerAccessMode::MODE_OFFLINE )['ok'] ) ) {
			throw new \Exception( 'an administrator must not use the marketer self-service path' );
		}

		$back = $modes->setOwnMode( 30, MarketerAccessMode::MODE_ONLINE, 'back' );
		if ( empty( $back['ok'] ) || $modes->mode( 30 ) !== MarketerAccessMode::MODE_ONLINE || $modes->allowsContact( 30 ) || count( $modes->history( 30 ) ) !== 2 ) {
			throw new \Exception( 'returning to Online must revoke contact access and append history' );
		}
	}

	public function testOnlineMarketerIsDeniedContactEvenWhenAssigned() {
		$this->world();
		$gateway     = new CommercialGateway();
		$assignments = new CustomerAssignmentService( $gateway );
		$controller  = $this->controller();

		// Customer 62 is assigned while the Marketer is still Online.
		$assigned = $assignments->assign( 20, 62, 30, $this->singlePrincipal(), 'follow-up' );
		if ( empty( $assigned['ok'] ) ) {
			throw new \Exception( 'assignment setup failed: ' . wp_json_encode( $assigned ) );
		}

		$this->asUser( 30 );
		$error = $this->expectError( $controller->customers( new \WP_REST_Request() ), 403, 'online contact route' );
		if ( $this->errorReason( $error ) !== 'contact_not_permitted' ) {
			throw new \Exception( 'Online contact denial reason mismatch: ' . $this->errorReason( $error ) );
		}

		// Defense in depth: the data service never returns contact for Online.
		$identity = ( new PortalIdentityResolver( $gateway ) )->resolve( 30 );
		$rows     = ( new PortalDataService( $gateway ) )->customers( $identity, $this->singlePrincipal() );
		if ( [] !== $rows ) {
			throw new \Exception( 'Online Marketer received contact rows even though assigned' );
		}

		$context = $this->data( $controller->context( new \WP_REST_Request() ), 'online context' );
		if ( $context['marketer']['access_mode'] !== 'online' || $context['marketer']['contact_access'] !== false ) {
			throw new \Exception( 'Online context must report no contact access' );
		}

		// After a Representative assigns Offline, the same assignment is usable.
		( new MarketerAccessMode( $gateway ) )->setMode( 20, 30, MarketerAccessMode::MODE_OFFLINE );
		$body = $this->data( $controller->customers( new \WP_REST_Request() ), 'offline contact route' );
		$ids  = array_map( static function ( $row ) {
			return (int) $row['customer_id'];
		}, $body['items'] );
		if ( ! in_array( 62, $ids, true ) ) {
			throw new \Exception( 'assigned customer missing after Offline assignment' );
		}
	}

	public function testOfflineContactAccessIsAssignedOrAttributedOnly() {
		$this->world();
		$gateway = new CommercialGateway();
		( new MarketerAccessMode( $gateway ) )->setMode( 20, 30, MarketerAccessMode::MODE_OFFLINE );
		$controller = $this->controller();

		$this->asUser( 30 );
		$body = $this->data( $controller->customers( new \WP_REST_Request() ), 'attributed contact' );
		$ids  = array_map( static function ( $row ) {
			return (int) $row['customer_id'];
		}, $body['items'] );
		if ( $ids !== [ 60, 61 ] ) {
			throw new \Exception( 'attributed customers must be exactly [60,61], got [' . implode( ',', $ids ) . ']' );
		}
		foreach ( $body['items'] as $row ) {
			if ( 'attributed' !== $row['source'] ) {
				throw new \Exception( 'attributed customer source mismatch' );
			}
		}

		// Assignment adds an operational customer without any order.
		$assigned = ( new CustomerAssignmentService( $gateway ) )->assign( 20, 62, 30, $this->singlePrincipal(), 'order taking' );
		if ( empty( $assigned['ok'] ) ) {
			throw new \Exception( 'assignment failed: ' . wp_json_encode( $assigned ) );
		}

		$body = $this->data( $controller->customers( new \WP_REST_Request() ), 'assigned contact' );
		$ids  = array_map( static function ( $row ) {
			return (int) $row['customer_id'];
		}, $body['items'] );
		if ( $ids !== [ 60, 61, 62 ] ) {
			throw new \Exception( 'assigned + attributed customers must be [60,61,62], got [' . implode( ',', $ids ) . ']' );
		}

		$byId = [];
		foreach ( $body['items'] as $row ) {
			$keys = array_keys( $row );
			sort( $keys );
			if ( $keys !== [ 'address', 'customer_id', 'email', 'name', 'phone', 'source' ] ) {
				throw new \Exception( 'contact payload must be allow-listed, got [' . implode( ',', $keys ) . ']' );
			}
			$addressKeys = array_keys( $row['address'] );
			sort( $addressKeys );
			if ( $addressKeys !== [ 'city', 'country', 'line1', 'line2', 'postcode', 'state' ] ) {
				throw new \Exception( 'contact address must be allow-listed, got [' . implode( ',', $addressKeys ) . ']' );
			}
			$byId[ (int) $row['customer_id'] ] = $row;
		}
		if ( 'assigned' !== $byId[62]['source'] || $byId[62]['phone'] !== '+1555000062'
			|| $byId[62]['email'] !== 'assigned@example.test'
			|| $byId[62]['address']['line1'] !== '62 Assigned Road' ) {
			throw new \Exception( 'assigned contact projection mismatch: ' . wp_json_encode( $byId[62] ) );
		}

		$encoded = (string) wp_json_encode( $body );
		foreach ( [ 'order_id', 'commission', 'balance', 'payout', 'settlement', 'terms' ] as $forbidden ) {
			if ( stripos( $encoded, $forbidden ) !== false ) {
				throw new \Exception( 'forbidden field leaked into contact payload: ' . $forbidden );
			}
		}
		if ( false !== strpos( $encoded, 'unassigned@example.test' ) ) {
			throw new \Exception( 'an unrelated customer contact leaked' );
		}

		// A Representative has no contact surface at all.
		$this->asUser( 20 );
		$error = $this->expectError( $controller->customers( new \WP_REST_Request() ), 403, 'representative contact route' );
		if ( $this->errorReason( $error ) !== 'not_a_marketer' ) {
			throw new \Exception( 'representative contact denial reason mismatch' );
		}
	}

	public function testReassignmentRevokesPreviousContactImmediatelyAndAudits() {
		$this->world();
		$gateway     = new CommercialGateway();
		$modes       = new MarketerAccessMode( $gateway );
		$assignments = new CustomerAssignmentService( $gateway );
		$controller  = $this->controller();

		$modes->setMode( 20, 30, MarketerAccessMode::MODE_OFFLINE );
		$modes->setMode( 20, 31, MarketerAccessMode::MODE_OFFLINE );

		$assignments->assign( 20, 62, 30, $this->singlePrincipal(), 'first' );
		$this->asUser( 30 );
		$before = $this->data( $controller->customers( new \WP_REST_Request() ), 'before reassignment' );
		$beforeIds = array_map( static function ( $row ) {
			return (int) $row['customer_id'];
		}, $before['items'] );
		if ( ! in_array( 62, $beforeIds, true ) ) {
			throw new \Exception( 'customer 62 must be visible to its current Marketer' );
		}

		$result = $assignments->assign( 20, 62, 31, $this->singlePrincipal(), 'hand-over' );
		if ( empty( $result['ok'] ) || (int) $result['previous'] !== 30 ) {
			throw new \Exception( 'reassignment must succeed and report the previous Marketer' );
		}

		$this->asUser( 30 );
		$after = $this->data( $controller->customers( new \WP_REST_Request() ), 'after reassignment' );
		$afterIds = array_map( static function ( $row ) {
			return (int) $row['customer_id'];
		}, $after['items'] );
		if ( in_array( 62, $afterIds, true ) ) {
			throw new \Exception( 'previous Marketer retained access after reassignment' );
		}

		$this->asUser( 31 );
		$next = $this->data( $controller->customers( new \WP_REST_Request() ), 'new marketer' );
		$nextIds = array_map( static function ( $row ) {
			return (int) $row['customer_id'];
		}, $next['items'] );
		if ( ! in_array( 62, $nextIds, true ) ) {
			throw new \Exception( 'new Marketer did not receive operational access' );
		}

		$current = $assignments->current( 62 );
		if ( null === $current || 31 !== $current['marketer'] || $this->singlePrincipal()->key() !== $current['principal'] ) {
			throw new \Exception( 'one current primary Marketer must be maintained' );
		}

		$history  = $assignments->history( 62 );
		$actions  = array_map( static function ( $entry ) {
			return (string) $entry['action'];
		}, $history );
		if ( $actions !== [ 'assigned', 'revoked', 'reassigned' ] ) {
			throw new \Exception( 'reassignment audit trail mismatch: [' . implode( ',', $actions ) . ']' );
		}
		foreach ( $history as $entry ) {
			if ( (int) $entry['actor'] !== 20 || (int) $entry['at'] <= 0 ) {
				throw new \Exception( 'every assignment audit entry needs actor + timestamp' );
			}
		}
		if ( (int) $history[1]['marketer'] !== 30 || (string) $history[1]['reason'] !== 'reassigned' ) {
			throw new \Exception( 'revocation entry must name the previous Marketer' );
		}
	}

	public function testTakeBackAndRevocationRemoveContactImmediately() {
		$this->world();
		$gateway     = new CommercialGateway();
		$modes       = new MarketerAccessMode( $gateway );
		$assignments = new CustomerAssignmentService( $gateway );
		$controller  = $this->controller();

		$modes->setMode( 20, 30, MarketerAccessMode::MODE_OFFLINE );
		$assignments->assign( 20, 62, 30, $this->singlePrincipal(), 'temporary' );

		$revoked = $assignments->revoke( 20, 62, $this->singlePrincipal(), 'customer asked' );
		if ( empty( $revoked['ok'] ) || null !== $assignments->current( 62 ) ) {
			throw new \Exception( 'revocation must clear the current assignment' );
		}
		$this->asUser( 30 );
		$rows = $this->data( $controller->customers( new \WP_REST_Request() ), 'after revoke' );
		$ids  = array_map( static function ( $row ) {
			return (int) $row['customer_id'];
		}, $rows['items'] );
		if ( in_array( 62, $ids, true ) ) {
			throw new \Exception( 'revoked customer remained accessible' );
		}

		$assignments->assign( 20, 62, 30, $this->singlePrincipal(), 'again' );
		$taken = $assignments->takeBack( 20, 62, $this->singlePrincipal(), 'reclaimed' );
		if ( empty( $taken['ok'] ) || null !== $assignments->current( 62 ) ) {
			throw new \Exception( 'take-back must clear the current assignment' );
		}
		$this->asUser( 30 );
		$rows = $this->data( $controller->customers( new \WP_REST_Request() ), 'after take-back' );
		$ids  = array_map( static function ( $row ) {
			return (int) $row['customer_id'];
		}, $rows['items'] );
		if ( in_array( 62, $ids, true ) ) {
			throw new \Exception( 'taken-back customer remained accessible' );
		}

		$history = $assignments->history( 62 );
		$actions = array_map( static function ( $entry ) {
			return (string) $entry['action'];
		}, $history );
		if ( ! in_array( 'taken_back', $actions, true ) || 1 !== count( array_keys( $actions, 'revoked', true ) ) ) {
			throw new \Exception( 'revoke/take-back audit history mismatch: [' . implode( ',', $actions ) . ']' );
		}
	}

	public function testAssignmentDoesNotMutateAttributionOrOrder() {
		$this->world();
		$gateway     = new CommercialGateway();
		$assignments = new CustomerAssignmentService( $gateway );
		$ids         = $this->world();

		$attributionBefore = $gateway->readAttribution( $ids['at_5001_30_10'] );
		$commissionBefore  = $gateway->readCommission( $ids['c_5001_30'] );
		$orderStatusBefore = $gateway->readOrderStatus( 5001 );

		$assignments->assign( 20, 62, 30, $this->singlePrincipal(), 'follow-up' );
		$assignments->assign( 20, 62, 31, $this->singlePrincipal(), 'hand-over' );
		$assignments->revoke( 20, 62, $this->singlePrincipal(), 'end' );

		if ( $attributionBefore !== $gateway->readAttribution( $ids['at_5001_30_10'] ) ) {
			throw new \Exception( 'assignment/reassignment rewrote attribution history' );
		}
		if ( $commissionBefore !== $gateway->readCommission( $ids['c_5001_30'] ) ) {
			throw new \Exception( 'assignment/reassignment rewrote a commission record' );
		}
		if ( $orderStatusBefore !== $gateway->readOrderStatus( 5001 ) ) {
			throw new \Exception( 'assignment/reassignment changed an order' );
		}
	}

	public function testAssignmentRejectsUnauthorizedActorsAndCrossPrincipal() {
		$this->world();
		$gateway     = new CommercialGateway();
		$assignments = new CustomerAssignmentService( $gateway );

		$admin = $assignments->assign( 1, 62, 30, $this->singlePrincipal() );
		if ( ! empty( $admin['ok'] ) || $admin['reason'] !== CustomerAssignmentService::ERR_NOT_REPRESENTATIVE ) {
			throw new \Exception( 'administrator assignment must be refused' );
		}

		$otherRep = $assignments->assign( 21, 62, 30, $this->singlePrincipal() );
		if ( ! empty( $otherRep['ok'] ) || $otherRep['reason'] !== CustomerAssignmentService::ERR_NOT_SUPERVISOR ) {
			throw new \Exception( 'a non-supervising representative must not assign' );
		}

		$notCustomer = $assignments->assign( 20, 20, 30, $this->singlePrincipal() );
		if ( ! empty( $notCustomer['ok'] ) || $notCustomer['reason'] !== CustomerAssignmentService::ERR_NOT_CUSTOMER ) {
			throw new \Exception( 'a portal actor must never be accepted as a customer' );
		}

		$vendor = $assignments->assign( 20, 10, 30, $this->singlePrincipal() );
		if ( ! empty( $vendor['ok'] ) || $vendor['reason'] !== CustomerAssignmentService::ERR_NOT_CUSTOMER ) {
			throw new \Exception( 'a Dokan seller must never be accepted as a customer' );
		}

		$assignments->assign( 20, 62, 30, $this->singlePrincipal(), 'scoped' );
		$cross = $assignments->assign( 20, 62, 31, $this->vendorPrincipal( 11 ) );
		if ( ! empty( $cross['ok'] ) || $cross['reason'] !== CustomerAssignmentService::ERR_PRINCIPAL_MISMATCH ) {
			throw new \Exception( 'cross-Principal reassignment must be refused' );
		}
		if ( [] !== $assignments->assignmentsForMarketer( 30, $this->vendorPrincipal( 11 ) ) ) {
			throw new \Exception( 'assignment must not leak into another Principal scope' );
		}
		if ( [ 62 ] !== $assignments->assignmentsForMarketer( 30, $this->singlePrincipal() ) ) {
			throw new \Exception( 'assignment must be visible inside its own Principal scope' );
		}
	}

	public function testMalformedOrUnauthorizedMarketersCannotReceiveContact() {
		$this->world();
		$gateway     = new CommercialGateway();
		$modes       = new MarketerAccessMode( $gateway );
		$assignments = new CustomerAssignmentService( $gateway );

		$suspended = $modes->setMode( 20, 32, MarketerAccessMode::MODE_OFFLINE );
		if ( ! empty( $suspended['ok'] ) || $suspended['reason'] !== MarketerAccessMode::ERR_NOT_ACTIVE_MARKETER ) {
			throw new \Exception( 'a suspended marketer must not receive Offline contact access' );
		}
		$suspendedAssign = $assignments->assign( 20, 62, 32, $this->singlePrincipal() );
		if ( ! empty( $suspendedAssign['ok'] ) || $suspendedAssign['reason'] !== CustomerAssignmentService::ERR_NOT_ACTIVE_MARKETER ) {
			throw new \Exception( 'a suspended marketer must not receive customer assignments' );
		}

		$unsupervised = $assignments->assign( 20, 62, 50, $this->singlePrincipal() );
		if ( ! empty( $unsupervised['ok'] ) || $unsupervised['reason'] !== CustomerAssignmentService::ERR_NOT_SUPERVISOR ) {
			throw new \Exception( 'an unsupervised marketer must not receive assignments' );
		}
		if ( $modes->mode( 999 ) !== MarketerAccessMode::MODE_ONLINE || [] !== $modes->history( 999 ) ) {
			throw new \Exception( 'unknown marketers must fail safe to Online with no history' );
		}
	}
}

/* ----------------------------------------------------------------- Run -- */

$allPassed = [];
$allFailed = [];
$total     = 0;

echo "SMA Phase 8.2 Synergy portal tests (WP-free)\n";
echo str_repeat( '-', 60 ) . "\n";

$ref = new \ReflectionClass( P82PortalTests::class );
foreach ( $ref->getMethods( \ReflectionMethod::IS_PUBLIC ) as $method ) {
	$name = $method->getName();
	if ( strpos( $name, 'test' ) !== 0 || $method->getDeclaringClass()->getName() !== P82PortalTests::class ) {
		continue;
	}
	$total++;
	$tests = new P82PortalTests();
	try {
		$tests->{$name}();
		$allPassed[] = $name;
		echo "  [PASS] {$name}\n";
	} catch ( \Throwable $e ) {
		$allFailed[] = [ $name, $e ];
		echo "  [FAIL] {$name}: {$e->getMessage()}\n";
	}
}

echo str_repeat( '-', 60 ) . "\n";
printf( "Passed: %d, Failed: %d, Total: %d\n", count( $allPassed ), count( $allFailed ), $total );

if ( count( $allFailed ) > 0 ) {
	foreach ( $allFailed as $item ) {
		printf( "\nFAIL %s\n", $item[0] );
		echo $item[1]->getTraceAsString() . "\n";
	}
	exit( SMA_P82_EXIT_FAILURE );
}

exit( SMA_P82_EXIT_OK );
