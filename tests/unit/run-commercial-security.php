<?php
/**
 * Framework-free runner for the Phase 5 commercial REST/SECURITY suite.
 *
 * Exercises the REAL CommercialRestController + the REAL AccessManager /
 * CurrentUser / ModuleManager + the REAL module services through the
 * in-memory WP doubles. Security assertions (server-side authorization):
 *
 *  - every route registers under the SEPARATE namespace
 *    `sma-commercial/v1` with callback + permission callback;
 *  - dashboard management gates: missing identity → 401, authenticated
 *    non-admin (incl. ALL commercial roles) → 403 — legacy envelope;
 *  - participant gate: authenticated-only; ownership narrowing stays in
 *    the domain services (cross-actor refusals surface as structured
 *    WP_Error with `code_detail`), unknown ids → 404 (no leak);
 *  - module state first: disabled module → 503 `module_disabled`;
 *    enabled-but-unregistered wiring defect → 503 `module_unregistered`;
 *    missing modules NEVER fatal;
 *  - the admin module toggle applies the injected boot wiring callable;
 *  - commercial roles gain NO admin privilege through any route.
 *
 * Usage:
 *   php tests/unit/run-commercial-security.php
 *
 * Exit codes: 0 all passed, 1 one or more failures, 2 non-CLI context.
 *
 * @package SMA\Tests\Unit
 */

namespace SMA\Tests\Unit;

use SMA\Commercial\Shared\CommercialGateway;
use SMA\Commercial\Shared\CommercialRestController;
use SMA\Commercial\Representatives\RepresentativesModule;
use SMA\Commercial\Affiliates\AffiliatesModule;
use SMA\Commercial\Marketers\MarketersModule;
use SMA\Core\Events\EventDispatcherInterface;
use SMA\Core\Events\EventResult;
use SMA\Core\Modules\ModuleManager;

const SMA_SEC_EXIT_OK      = 0;
const SMA_SEC_EXIT_FAILURE = 1;
const SMA_SEC_EXIT_ENV     = 2;

if ( PHP_SAPI !== 'cli' ) {
	fwrite( STDERR, "CLI only.\n" );
	exit( SMA_SEC_EXIT_ENV );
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
	 * Records every dispatched event (never fires subscribers).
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

class CommercialSecurityTests {

	/**
	 * Fresh security world: admin 1; vendor 10 (seller); representative 20;
	 * foreign user 40. No modules enabled by default.
	 *
	 * @param bool $registerModules Register + activate all three commercial
	 *                             modules through the REAL ModuleManager.
	 * @return array{dispatcher: RecordingDispatcher, gateway: CommercialGateway, manager: ModuleManager}
	 */
	private function world( $registerModules = true ) {
		sma_commercial_reset();
		sma_commercial_seed_role( 'administrator', [ 'manage_options' => true ] );
		sma_commercial_seed_role( 'seller', [ 'synergyAgent' => true ] );
		sma_commercial_seed_role( 'representative', [] );
		sma_commercial_seed_user( 1, [ 'administrator' ] );
		sma_commercial_seed_user( 10, [ 'seller' ] );
		sma_commercial_seed_user( 20, [ 'representative' ] );
		sma_commercial_seed_user( 40, [] );
		sma_commercial_seed_post( 100, 'product', 10 );
		$GLOBALS['sma_com_options']['synergy_representative_setting'] = [ 'representative_permitted_admin_roles' => [ [ 'id' => 'seller' ] ] ];
		$GLOBALS['sma_com_options']['sma_commercial_modules']               = [ 'representatives' => false, 'affiliates' => false, 'marketers' => false ];

		$dispatcher = new RecordingDispatcher();
		$gateway    = new CommercialGateway();
		$manager    = new ModuleManager( $dispatcher, null, null );

		if ( $registerModules ) {
			foreach ( [
				[ new RepresentativesModule( $dispatcher, $gateway ), RepresentativesModule::ID ],
				[ new AffiliatesModule( $dispatcher, $gateway ), AffiliatesModule::ID ],
				[ new MarketersModule( $dispatcher, $gateway ), MarketersModule::ID ],
			] as $pair ) {
				list( $module, $moduleId ) = $pair;
				$registered = $manager->register( $module );
				if ( ! $registered->succeeded() ) {
					throw new \Exception( 'world build failed: register ' . $moduleId );
				}
				$activated = $manager->activate( $moduleId );
				if ( ! $activated->succeeded() ) {
					throw new \Exception( 'world build failed: activate ' . $moduleId );
				}
			}
		}

		return [ 'dispatcher' => $dispatcher, 'gateway' => $gateway, 'manager' => $manager ];
	}

	/**
	 * Enable module state through the real gateway option.
	 *
	 * @param CommercialGateway $gateway
	 * @param string            $only One category or 'all'.
	 * @return void
	 */
	private function enableModules( $gateway, $only = 'all' ) {
		$state = [
			'representatives' => $only === 'all' || $only === 'representatives',
			'affiliates'      => $only === 'all' || $only === 'affiliates',
			'marketers'       => $only === 'all' || $only === 'marketers',
		];
		$gateway->setModuleState( $state );
	}

	/**
	 * @param int $userId
	 * @return void
	 */
	private function asUser( $userId ) {
		$GLOBALS['sma_com_current_user'] = (int) $userId;
	}

	/**
	 * @param CommercialGateway $gateway
	 * @param ModuleManager     $manager
	 * @param callable|null     $bootWiring
	 * @return CommercialRestController
	 */
	private function controller( $gateway, $manager, $bootWiring = null ) {
		return new CommercialRestController( $manager, $gateway, $bootWiring );
	}

	/* ---- Route registration ---- */

	public function testRoutesRegisteredUnderCommercialNamespace() {
		$w          = $this->world();
		$controller = $this->controller( $w['gateway'], $w['manager'] );
		$controller->register_routes();

		$routes = $GLOBALS['sma_com_routes'];
		if ( count( $routes ) < 20 ) {
			throw new \Exception( 'route table suspiciously small: ' . count( $routes ) );
		}
		foreach ( $routes as $route ) {
			if ( $route['ns'] !== CommercialRestController::NAMESPACE_COMMERCIAL ) {
				throw new \Exception( 'route outside commercial namespace: ' . $route['ns'] . $route['route'] );
			}
			if ( ! is_callable( $route['callback'] ) || ! is_callable( $route['permission'] ) ) {
				throw new \Exception( 'route missing callback/permission: ' . $route['route'] );
			}
		}

		// Name uniqueness of namespace.
		if ( CommercialRestController::NAMESPACE_COMMERCIAL !== 'sma-commercial/v1' ) {
			throw new \Exception( 'namespace must stay sma-commercial/v1' );
		}
	}

	public function testAdminRoutesUseRequireAdminPermission() {
		$w = $this->world();
		$this->controller( $w['gateway'], $w['manager'] )->register_routes();

		$adminPaths = [ '/modules/status', '/marketers/hierarchy' ];
		$found      = [];
		foreach ( $GLOBALS['sma_com_routes'] as $route ) {
			if ( in_array( $route['route'], $adminPaths, true ) ) {
				$found[ $route['route'] ] = $route['permission'];
			}
		}
		foreach ( $adminPaths as $path ) {
			if ( ! isset( $found[ $path ] ) ) {
				throw new \Exception( 'admin route missing: ' . $path );
			}
			$bound = is_array( $found[ $path ] ) ? $found[ $path ] : null;
			if ( $bound === null || ! is_array( $bound ) || ( $bound[1] ?? '' ) !== 'require_admin' ) {
				throw new \Exception( 'admin route must gate with require_admin: ' . $path );
			}
		}
	}

	/* ---- Dashboard management gates ---- */

	public function testRequireAdminAnonymous401() {
		$w          = $this->world();
		$controller = $this->controller( $w['gateway'], $w['manager'] );
		$this->asUser( 0 );

		$result = $controller->require_admin();
		if ( ! $result instanceof \WP_Error
			|| $result->get_error_data( $result->get_error_code() )['status'] !== 401 ) {
			throw new \Exception( 'anonymous require_admin must return WP_Error 401' );
		}
	}

	public function testRequireAdminAuthenticatedNonAdmin403() {
		$w          = $this->world();
		$controller = $this->controller( $w['gateway'], $w['manager'] );

		foreach ( [ 40, 10, 20 ] as $userId ) {
			$this->asUser( $userId );
			$result = $controller->require_admin();
			if ( ! $result instanceof \WP_Error
				|| $result->get_error_data( $result->get_error_code() )['status'] !== 403 ) {
				throw new \Exception( "user $userId require_admin must be WP_Error 403" );
			}
		}
	}

	public function testRequireAdminAdministratorAllowed() {
		$w = $this->world();
		$this->asUser( 1 );

		if ( $this->controller( $w['gateway'], $w['manager'] )->require_admin() !== true ) {
			throw new \Exception( 'administrator must pass require_admin' );
		}
	}

	public function testCommercialRolesAreNeverAdmin() {
		$w          = $this->world();
		$controller = $this->controller( $w['gateway'], $w['manager'] );

		// The LEGACY commercial rank (representative) — even when enabled —
		// must never satisfy the dashboard capability gate, and the module
		// toggle route config confirms the gate is permission-level.
		$this->asUser( 20 );
		if ( $controller->require_admin() === true ) {
			throw new \Exception( 'representative must not pass require_admin' );
		}
		if ( $w['gateway']->userCan( 20, 'manage_options' ) ) {
			throw new \Exception( 'commercial role must never hold manage_options' );
		}
	}

	public function testParticipantGateAuthenticationOnly() {
		$w          = $this->world();
		$controller = $this->controller( $w['gateway'], $w['manager'] );

		$this->asUser( 0 );
		$result = $controller->require_participant();
		if ( ! $result instanceof \WP_Error
			|| $result->get_error_data( $result->get_error_code() )['status'] !== 401 ) {
			throw new \Exception( 'anonymous participant must be 401' );
		}

		// ANY authenticated identity passes the transport gate (vendors,
		// representatives, plain users — the domain services own narrowing).
		foreach ( [ 10, 20, 40 ] as $userId ) {
			$this->asUser( $userId );
			if ( $controller->require_participant() !== true ) {
				throw new \Exception( "authenticated user $userId must pass the participant gate" );
			}
		}
	}

	/* ---- Module state failures (fail closed, never fatal) ---- */

	public function testDisabledModuleFailsClosed503() {
		$w          = $this->world( false );
		$controller = $this->controller( $w['gateway'], $w['manager'] );
		$this->asUser( 10 );

		$request = new \WP_REST_Request( [ 'category' => 'representatives', 'id' => 1 ] );

		$read = $controller->get_agreement( $request );
		if ( ! $read instanceof \WP_Error
			|| $read->get_error_code() !== CommercialRestController::ERR_MODULE_DISABLED
			|| $read->get_error_data( $read->get_error_code() )['status'] !== 503 ) {
			throw new \Exception( 'disabled module read must be 503 module_disabled' );
		}

		$enroll = $controller->marketer_enroll( new \WP_REST_Request() );
		if ( ! $enroll instanceof \WP_Error
			|| $enroll->get_error_code() !== CommercialRestController::ERR_MODULE_DISABLED ) {
			throw new \Exception( 'disabled marketer enroll must be module_disabled' );
		}

		$aff = $controller->affiliate_me( new \WP_REST_Request() );
		if ( ! $aff instanceof \WP_Error
			|| $aff->get_error_code() !== CommercialRestController::ERR_MODULE_DISABLED ) {
			throw new \Exception( 'disabled affiliate me must be module_disabled' );
		}

		// my_agreements across missing modules: empty envelope, NOT fatal.
		$all = $controller->my_agreements( new \WP_REST_Request() );
		if ( ! $all instanceof \WP_REST_Response ) {
			throw new \Exception( 'my_agreements must never fatal on missing modules' );
		}
		if ( $all->data['total'] !== 0 || $all->data['items'] !== [] ) {
			throw new \Exception( 'disabled modules must produce an empty envelope' );
		}
	}

	public function testEnabledButUnregisteredModuleFailsClosed503() {
		$w = $this->world( false ); // Modules NOT registered with the manager.
		$this->enableModules( $w['gateway'], 'affiliates' );
		$controller = $this->controller( $w['gateway'], $w['manager'] );
		$this->asUser( 40 );

		$enroll = $controller->affiliate_enroll( new \WP_REST_Request() );
		if ( ! $enroll instanceof \WP_Error
			|| $enroll->get_error_code() !== CommercialRestController::ERR_MODULE_UNREGISTERED
			|| $enroll->get_error_data( $enroll->get_error_code() )['status'] !== 503 ) {
			throw new \Exception( 'enabled-but-unregistered must be 503 module_unregistered' );
		}
	}

	/* ---- Route behavior with REAL services ---- */

	public function testAffiliateSelfEnrollmentThroughRoute() {
		$w = $this->world();
		$this->enableModules( $w['gateway'], 'affiliates' );
		$this->asUser( 40 ); // plain authenticated user.

		$controller = $this->controller( $w['gateway'], $w['manager'] );
		$response = $controller->affiliate_enroll( new \WP_REST_Request() );
		if ( ! $response instanceof \WP_REST_Response ) {
			throw new \Exception( 'affiliate enroll must succeed at the transport gate for a participant; got: ' . json_encode( $response ) );
		}
		if ( $response->data['user_id'] !== 40 || $response->data['status'] !== 'active' ) {
			throw new \Exception( 'self-enrollment payload mismatch: ' . json_encode( $response->data ) );
		}
	}

	public function testCrossActorAgreementRefusalSurfacesCodeDetail403() {
		$w = $this->world();
		$this->enableModules( $w['gateway'], 'affiliates' );

		$controller = $this->controller( $w['gateway'], $w['manager'] );

		// Vendor 10 authorizes an affiliate agreement through the REST path.
		$GLOBALS['sma_com_usermeta'][20]['sma_affiliate_profile'] = [ 'status' => 'active', 'enrolled_at' => 1, 'updated_at' => 1, 'history' => [] ];
		$this->asUser( 10 );
		$request = new \WP_REST_Request( [ 'vendor' => 10, 'affiliate' => 20 ] );
		$request->setJson( [] );
		$created = $this->invokeCreateAgreement( $controller, 'affiliates', $request );
		if ( ! $created instanceof \WP_REST_Response || (int) $created->data['id'] < 1 ) {
			throw new \Exception( 'vendor creation via REST refused: ' . json_encode( $created ) );
		}

		// A foreign actor gets an ownership refusal — the transport layer
		// never narrows ownership, the domain service does, and the REST
		// mapping SAYS so via `code_detail`.
		$this->asUser( 40 );
		$read = $controller->get_agreement( new \WP_REST_Request( [ 'category' => 'affiliates', 'id' => (int) $created->data['id'] ] ) );
		if ( ! $read instanceof \WP_Error
			|| $read->get_error_data( $read->get_error_code() )['status'] !== 403
			|| $read->get_error_data( $read->get_error_code() )['code_detail'] !== 'not_authorized' ) {
			throw new \Exception( 'cross-actor read must be 403 code_detail=not_authorized: ' . json_encode( $read ) );
		}
	}

	public function testCrossCategoryConflictSurfaces403() {
		$w = $this->world();
		$this->enableModules( $w['gateway'], 'affiliates' );

		$controller = $this->controller( $w['gateway'], $w['manager'] );

		// Representative (legacy rank) is cross-category for affiliates.
		$this->asUser( 20 );
		$response = $controller->affiliate_enroll( new \WP_REST_Request() );
		if ( ! $response instanceof \WP_Error
			|| $response->get_error_data( $response->get_error_code() )['status'] !== 403
			|| $response->get_error_data( $response->get_error_code() )['code_detail'] !== 'cross_category_conflict' ) {
			throw new \Exception( 'representative affiliate enroll must be 403 cross_category_conflict via code_detail: ' . json_encode( $response ) );
		}
	}

	public function testUnknownAgreementIs404WithoutLeak() {
		$w = $this->world();
		$this->enableModules( $w['gateway'], 'representatives' );
		$controller = $this->controller( $w['gateway'], $w['manager'] );

		$this->asUser( 10 );
		$request = new \WP_REST_Request( [ 'category' => 'representatives', 'id' => 9999 ] );
		$read    = $controller->get_agreement( $request );
		if ( ! $read instanceof \WP_Error
			|| $read->get_error_data( $read->get_error_code() )['status'] !== 404
			|| $read->get_error_data( $read->get_error_code() )['code_detail'] !== 'unknown_agreement' ) {
			throw new \Exception( 'unknown agreement must be 404 unknown_agreement: ' . json_encode( $read ) );
		}
	}

	public function testAgreementListEnvelope() {
		$w = $this->world();
		$this->enableModules( $w['gateway'], 'affiliates' );

		$controller = $this->controller( $w['gateway'], $w['manager'] );

		// Enrollment is transport-level self service; the vendor gate stays
		// inside the agreement service (never the transport).
		$GLOBALS['sma_com_usermeta'][20]['sma_affiliate_profile'] = [ 'status' => 'active', 'enrolled_at' => 1, 'updated_at' => 1, 'history' => [] ];
		$this->asUser( 10 );
		$request = new \WP_REST_Request( [ 'vendor' => 10, 'affiliate' => 20 ] );
		$request->setJson( [] );

		$created = $this->invokeCreateAgreement( $controller, 'affiliates', $request );
		if ( ! $created instanceof \WP_REST_Response ) {
			throw new \Exception( 'vendor creation via REST refused: ' . json_encode( $created ) );
		}

		$this->asUser( 40 );
		$list = $this->invokeListAgreements( $controller, 'affiliates' );
		if ( ! $list instanceof \WP_REST_Response
			|| $list->data['items'] !== [] || $list->data['total'] !== 0 ) {
			throw new \Exception( 'foreign listing must be an empty envelope: ' . json_encode( $list ) );
		}

		$this->asUser( 20 );
		$list = $this->invokeListAgreements( $controller, 'affiliates' );
		if ( ! $list instanceof \WP_REST_Response || $list->data['total'] !== 1 ) {
			throw new \Exception( 'party listing must contain its own agreement' );
		}
	}

	/**
	 * The create/list closures are private route callbacks — invoke through
	 * a reflection shim on the same private methods (kept identical to the
	 * route table bindings).
	 *
	 * @param CommercialRestController $controller
	 * @param string                   $category
	 * @param \WP_REST_Request         $request
	 * @return mixed
	 */
	private function invokeCreateAgreement( $controller, $category, $request ) {
		$method = new \ReflectionMethod( $controller, 'create_agreement' );
		$method->setAccessible( true );

		return $method->invoke( $controller, $category, $request );
	}

	/**
	 * @param CommercialRestController $controller
	 * @param string                   $category
	 * @return mixed
	 */
	private function invokeListAgreements( $controller, $category ) {
		$method = new \ReflectionMethod( $controller, 'list_agreements' );
		$method->setAccessible( true );

		return $method->invoke( $controller, $category, new \WP_REST_Request() );
	}

	/* ---- Module toggle + live wiring ---- */

	public function testModuleToggleAppliesBootWiringCallable() {
		$w = $this->world();

		$calls      = 0;
		$bootWiring = function () use ( &$calls, $w ) {
			$calls++;
			// Idempotent wiring shape (mirrors Plugin.php commercial_boot).
			$module = new AffiliatesModule( $w['dispatcher'], $w['gateway'] );
			if ( $w['manager']->statusOf( AffiliatesModule::ID ) === null ) {
				$w['manager']->register( $module );
				$w['manager']->activate( AffiliatesModule::ID );
			}
		};

		$controller = $this->controller( $w['gateway'], $w['manager'], $bootWiring );
		$this->asUser( 1 );

		$request = new \WP_REST_Request();
		$request->setJson( [ 'modules' => [ 'affiliates' => true ] ] );

		$response = $controller->update_module_status( $request );
		if ( ! $response instanceof \WP_REST_Response
			|| $response->data['modules']['affiliates'] !== true
			|| $response->data['modules']['marketers'] !== false ) {
			throw new \Exception( 'toggle response shape wrong: ' . json_encode( $response ) );
		}
		if ( $calls !== 1 ) {
			throw new \Exception( 'boot wiring must be applied exactly once on toggle' );
		}

		// And the wiring is EFFECTIVE for this request: the service resolves.
		$this->asUser( 40 );
		$enroll = $controller->affiliate_enroll( new \WP_REST_Request() );
		if ( ! $enroll instanceof \WP_REST_Response ) {
			throw new \Exception( 'toggled module must serve this request: ' . json_encode( $enroll ) );
		}
	}

	public function testNonAdminCannotToggleModules() {
		$w = $this->world();
		$this->asUser( 20 );

		// Permission-level gate (what the REST dispatcher would evaluate
		// BEFORE the callback).
		$permission = $this->controller( $w['gateway'], $w['manager'] )->require_admin();
		if ( $permission === true ) {
			throw new \Exception( 'representative must not toggle commercial modules' );
		}
	}
}

/* ------------------------------------------------------------------ Run -- */

if ( ! function_exists( 'sma_sec_run_suite' ) ) {
	/**
	 * @return int
	 */
	function sma_sec_run_suite() {
		$classes = [ CommercialSecurityTests::class ];

		$allPassed = [];
		$allFailed = [];
		$total     = 0;

		echo "SMA Commercial Security/REST suite (Phase 5, WP-free)\n";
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

		return count( $allFailed ) > 0 ? SMA_SEC_EXIT_FAILURE : SMA_SEC_EXIT_OK;
	}
}

exit( sma_sec_run_suite() );
