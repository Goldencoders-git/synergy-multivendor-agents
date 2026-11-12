<?php
/**
 * Commercial REST controller (Phase 5).
 *
 * Backend API foundations for the three commercial optional modules in
 * the SEPARATE namespace `sma-commercial/v1` (kept apart from the legacy
 * admin namespace `sma-admin/v1`). Authorization is enforced
 * SERVER-SIDE on every operation:
 *
 *  - module state first: a module that was not booted (disabled/unregistered)
 *    produces structured `sma_commercial_module_disabled` /
 *    `sma_commercial_module_unregistered` errors — no route half-works;
 *  - dashboard management: AccessManager `manage_options` (fail-closed
 *    401 for a missing identity, 403 otherwise — legacy envelope);
 *  - operating users (vendor/representative/affiliate/marketer): any
 *    authenticated identity; ownership is then enforced by the domain
 *    services (vendor-of-record, party, enrolled-self), never by the
 *    transport layer and never by frontend visibility;
 *  - NO commercial role gains any admin privilege through these routes.
 *
 * Response contracts mirror the legacy envelope: collections are
 * {items, total, page, per_page, total_pages}; writes are the service
 * result arrays or WP_Error with codes prefixed `sma_commercial_`.
 *
 * This class never touches WP persistence primitives itself: everything
 * flows through the module services and the shared CommercialGateway
 * (passed by the wiring layer in src/Plugin.php).
 *
 * @package SMA\Commercial\Shared
 */

namespace SMA\Commercial\Shared;

use WP_Error;
use WP_REST_Server;
use SMA\Core\Access\AccessManager;
use SMA\Core\Modules\ModuleManager;
use SMA\Commercial\Representatives\RepresentativesModule;
use SMA\Commercial\Affiliates\AffiliatesModule;
use SMA\Commercial\Marketers\MarketersModule;
use SMA\Commercial\Attribution\AttributionModule;
use SMA\Commercial\Attribution\AttributionVocabulary;

final class CommercialRestController {

	const NAMESPACE_COMMERCIAL = 'sma-commercial/v1';

	const ERR_MODULE_DISABLED     = 'sma_commercial_module_disabled';
	const ERR_MODULE_UNREGISTERED = 'sma_commercial_module_unregistered';

	const MODULE_REPRESENTATIVES = AgreementVocabulary::CATEGORY_REPRESENTATIVES;
	const MODULE_AFFILIATES      = AgreementVocabulary::CATEGORY_AFFILIATES;
	const MODULE_MARKETERS       = AgreementVocabulary::CATEGORY_MARKETERS;
	const MODULE_ATTRIBUTION     = 'attribution'; // The Phase 6 module-state key.

	const SERVICE_ID = [
		self::MODULE_REPRESENTATIVES => [
			'agreements' => RepresentativesModule::SERVICE_AGREEMENTS,
		],
		self::MODULE_AFFILIATES      => [
			'agreements' => AffiliatesModule::SERVICE_AGREEMENTS,
			'enrollment' => AffiliatesModule::SERVICE_ENROLLMENT,
		],
		self::MODULE_MARKETERS       => [
			'agreements'  => MarketersModule::SERVICE_AGREEMENTS,
			'enrollment'  => MarketersModule::SERVICE_ENROLLMENT,
			'assignments' => MarketersModule::SERVICE_ASSIGNMENTS,
		],
		self::MODULE_ATTRIBUTION     => [
			'attribution' => AttributionModule::SERVICE_ATTRIBUTION,
			'commissions' => AttributionModule::SERVICE_COMMISSION,
			'refunds'     => AttributionModule::SERVICE_REFUND,
			'adjustments' => AttributionModule::SERVICE_ADJUSTMENT,
		],
	];

	/**
	 * @var ModuleManager
	 */
	private $modules;

	/**
	 * @var CommercialGateway
	 */
	private $gateway;

	/**
	 * Optional live wiring callable (the approved boot path) applied when
	 * an administrator toggles module state — so the change is effective
	 * for the request cycle that togged it, not only the next request.
	 *
	 * @var callable|null
	 */
	private $bootWiring;

	/**
	 * @param ModuleManager     $modules    Core Module Manager service.
	 * @param CommercialGateway $gateway    Shared WP boundary.
	 * @param callable|null     $bootWiring fn(): void — live re-wiring.
	 */
	public function __construct( ModuleManager $modules, CommercialGateway $gateway, $bootWiring = null ) {
		$this->modules    = $modules;
		$this->gateway    = $gateway;
		$this->bootWiring = $bootWiring;
	}

	/* -------------------------------------------------------------------- *
	 * Route registration (hooked from rest_api_init via the wiring layer).  *
	 * -------------------------------------------------------------------- */

	/**
	 * @return void
	 */
	public function register_routes() {
		$routes = $this->routeTable();

		foreach ( $routes as $route ) {
			register_rest_route(
				self::NAMESPACE_COMMERCIAL,
				$route['path'],
				[
					'methods'             => $route['method'],
					'callback'            => $route['callback'],
					'permission_callback' => $route['permission'],
					'args'                => isset( $route['args'] ) ? $route['args'] : [],
				]
			);
		}
	}

	/**
	 * The full (closed) route table.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function routeTable() {
		return [
			// Module state read/toggle ------------------------------------ >
			[
				'path'       => '/modules',
				'method'     => WP_REST_Server::READABLE,
				'callback'   => [ $this, 'get_modules' ],
				'permission' => [ $this, 'require_participant' ],
			],
			[
				'path'       => '/modules/status',
				'method'     => WP_REST_Server::CREATABLE,
				'callback'   => [ $this, 'update_module_status' ],
				'permission' => [ $this, 'require_admin' ],
			],

			// Representativess --------------------------------------------- >
			[
				'path'       => '/representatives/agreements',
				'method'     => WP_REST_Server::CREATABLE,
				'callback'   => function ( $request ) {
					return $this->create_agreement( self::MODULE_REPRESENTATIVES, $request );
				},
				'permission' => [ $this, 'require_participant' ],
				'args'       => [
					'vendor'     => [ 'type' => 'integer', 'required' => true, 'sanitize_callback' => 'absint' ],
					'representative' => [ 'type' => 'integer', 'required' => true, 'sanitize_callback' => 'absint' ],
				],
			],
			[
				'path'       => '/representatives/agreements',
				'method'     => WP_REST_Server::READABLE,
				'callback'   => function ( $request ) {
					return $this->list_agreements( self::MODULE_REPRESENTATIVES, $request );
				},
				'permission' => [ $this, 'require_participant' ],
			],

			// Affiliates ---------------------------------------------------- >
			[
				'path'       => '/affiliates/enroll',
				'method'     => WP_REST_Server::CREATABLE,
				'callback'   => [ $this, 'affiliate_enroll' ],
				'permission' => [ $this, 'require_participant' ],
			],
			[
				'path'       => '/affiliates/me',
				'method'     => WP_REST_Server::READABLE,
				'callback'   => [ $this, 'affiliate_me' ],
				'permission' => [ $this, 'require_participant' ],
			],
			[
				'path'       => '/affiliates/agreements',
				'method'     => WP_REST_Server::CREATABLE,
				'callback'   => function ( $request ) {
					return $this->create_agreement( self::MODULE_AFFILIATES, $request );
				},
				'permission' => [ $this, 'require_participant' ],
				'args'       => [
					'vendor'   => [ 'type' => 'integer', 'required' => true, 'sanitize_callback' => 'absint' ],
					'affiliate' => [ 'type' => 'integer', 'required' => true, 'sanitize_callback' => 'absint' ],
				],
			],
			[
				'path'       => '/affiliates/agreements',
				'method'     => WP_REST_Server::READABLE,
				'callback'   => function ( $request ) {
					return $this->list_agreements( self::MODULE_AFFILIATES, $request );
				},
				'permission' => [ $this, 'require_participant' ],
			],

			// Marketers ----------------------------------------------------- >
			[
				'path'       => '/marketers/enroll',
				'method'     => WP_REST_Server::CREATABLE,
				'callback'   => [ $this, 'marketer_enroll' ],
				'permission' => [ $this, 'require_participant' ],
			],
			[
				'path'       => '/marketers/me',
				'method'     => WP_REST_Server::READABLE,
				'callback'   => [ $this, 'marketer_me' ],
				'permission' => [ $this, 'require_participant' ],
			],
			[
				'path'       => '/marketers/network',
				'method'     => WP_REST_Server::READABLE,
				'callback'   => [ $this, 'marketer_network' ],
				'permission' => [ $this, 'require_participant' ],
				'args'       => [
					'user_id' => [ 'type' => 'integer', 'default' => 0, 'sanitize_callback' => 'absint' ],
				],
			],
			[
				'path'       => '/marketers/parent',
				'method'     => WP_REST_Server::CREATABLE,
				'callback'   => [ $this, 'marketer_set_parent' ],
				'permission' => [ $this, 'require_participant' ],
				'args'       => [
					'child'  => [ 'type' => 'integer', 'required' => true, 'sanitize_callback' => 'absint' ],
					'parent' => [ 'type' => 'integer', 'required' => false, 'default' => 0, 'sanitize_callback' => 'absint' ],
				],
			],
			[
				'path'       => '/marketers/agreements',
				'method'     => WP_REST_Server::CREATABLE,
				'callback'   => function ( $request ) {
					return $this->create_agreement( self::MODULE_MARKETERS, $request );
				},
				'permission' => [ $this, 'require_participant' ],
				'args'       => [
					'sponsor'      => [ 'type' => 'integer', 'required' => true, 'sanitize_callback' => 'absint' ],
					'marketer'     => [ 'type' => 'integer', 'required' => true, 'sanitize_callback' => 'absint' ],
					'sponsor_type' => [ 'type' => 'string', 'default' => 'vendor', 'enum' => [ AgreementVocabulary::SPONSOR_VENDOR, AgreementVocabulary::SPONSOR_REPRESENTATIVE ] ],
				],
			],
			[
				'path'       => '/marketers/agreements',
				'method'     => WP_REST_Server::READABLE,
				'callback'   => function ( $request ) {
					return $this->list_agreements( self::MODULE_MARKETERS, $request );
				},
				'permission' => [ $this, 'require_participant' ],
			],
			[
				'path'       => '/marketers/assignments',
				'method'     => WP_REST_Server::CREATABLE,
				'callback'   => [ $this, 'create_assignment' ],
				'permission' => [ $this, 'require_participant' ],
				'args'       => [
					'agreement' => [ 'type' => 'integer', 'required' => true, 'sanitize_callback' => 'absint' ],
					'product'   => [ 'type' => 'integer', 'required' => true, 'sanitize_callback' => 'absint' ],
					'root'      => [ 'type' => 'integer', 'default' => 0, 'sanitize_callback' => 'absint' ],
				],
			],
			[
				'path'       => '/marketers/assignments',
				'method'     => WP_REST_Server::READABLE,
				'callback'   => [ $this, 'list_assignments' ],
				'permission' => [ $this, 'require_participant' ],
				'args'       => [
					'root' => [ 'type' => 'integer', 'required' => true, 'sanitize_callback' => 'absint' ],
				],
			],
			[
				'path'       => '/assignments/(?P<id>\d+)/end',
				'method'     => WP_REST_Server::CREATABLE,
				'callback'   => [ $this, 'end_assignment' ],
				'permission' => [ $this, 'require_participant' ],
				'args'       => [
					'id' => [ 'type' => 'integer', 'required' => true, 'sanitize_callback' => 'absint' ],
				],
			],
			[
				'path'       => '/assignments/(?P<id>\d+)/resolve',
				'method'     => WP_REST_Server::CREATABLE,
				'callback'   => [ $this, 'resolve_assignment' ],
				'permission' => [ $this, 'require_participant' ],
				'args'       => [
					'id' => [ 'type' => 'integer', 'required' => true, 'sanitize_callback' => 'absint' ],
				],
			],

			// Agreement lifecycle (shared) ---------------------------------- >
			[
				'path'       => '/agreements/(?P<category>[a-z]+)/(?P<id>\d+)/status',
				'method'     => WP_REST_Server::CREATABLE,
				'callback'   => [ $this, 'agreement_status' ],
				'permission' => [ $this, 'require_participant' ],
				'args'       => [
					'category' => [ 'type' => 'string', 'required' => true, 'enum' => [ self::MODULE_REPRESENTATIVES, self::MODULE_AFFILIATES, self::MODULE_MARKETERS ] ],
					'status'   => [ 'type' => 'string', 'required' => true, 'enum' => [ AgreementVocabulary::STATUS_ACTIVE, AgreementVocabulary::STATUS_SUSPENDED, AgreementVocabulary::STATUS_EXPIRED, AgreementVocabulary::STATUS_TERMINATED ] ],
				],
			],
			[
				'path'       => '/agreements/(?P<category>[a-z]+)/(?P<id>\d+)',
				'method'     => WP_REST_Server::READABLE,
				'callback'   => [ $this, 'get_agreement' ],
				'permission' => [ $this, 'require_participant' ],
				'args'       => [
					'category' => [ 'type' => 'string', 'required' => true, 'enum' => [ self::MODULE_REPRESENTATIVES, self::MODULE_AFFILIATES, self::MODULE_MARKETERS ] ],
				],
			],
			[
				'path'       => '/me/agreements',
				'method'     => WP_REST_Server::READABLE,
				'callback'   => [ $this, 'my_agreements' ],
				'permission' => [ $this, 'require_participant' ],
			],

			// Hierarchy metadata (configurable; nothing hard-coded) ---------- >
			[
				'path'       => '/marketers/hierarchy',
				'method'     => WP_REST_Server::READABLE,
				'callback'   => [ $this, 'get_hierarchy' ],
				'permission' => [ $this, 'require_participant' ],
			],
			[
				'path'       => '/marketers/hierarchy',
				'method'     => WP_REST_Server::CREATABLE,
				'callback'   => [ $this, 'set_hierarchy' ],
				'permission' => [ $this, 'require_admin' ],
			],

			// Attribution & Commissions (Phase 6) ---------------------------- >
			[
				'path'       => '/commissions',
				'method'     => WP_REST_Server::READABLE,
				'callback'   => [ $this, 'list_commissions' ],
				'permission' => [ $this, 'require_admin' ],
				'args'       => [
					'order' => [ 'type' => 'integer', 'default' => 0, 'sanitize_callback' => 'absint' ],
				],
			],
			[
				'path'       => '/commissions/register',
				'method'     => WP_REST_Server::CREATABLE,
				'callback'   => [ $this, 'register_commission' ],
				'permission' => [ $this, 'require_admin' ],
				'args'       => [
					'obligation' => [ 'type' => 'integer', 'required' => true, 'sanitize_callback' => 'absint' ],
				],
			],
			[
				'path'       => '/me/attribution',
				'method'     => WP_REST_Server::READABLE,
				'callback'   => [ $this, 'my_attribution' ],
				'permission' => [ $this, 'require_participant' ],
			],
			[
				'path'       => '/me/commissions',
				'method'     => WP_REST_Server::READABLE,
				'callback'   => [ $this, 'my_commissions' ],
				'permission' => [ $this, 'require_participant' ],
			],

			// Refunds + financial adjustments (Phase 7.2) -------------------- >
			[
				'path'       => '/commissions/refund/process',
				'method'     => WP_REST_Server::CREATABLE,
				'callback'   => [ $this, 'process_refund' ],
				'permission' => [ $this, 'require_admin' ],
				'args'       => [
					'order'  => [ 'type' => 'integer', 'required' => true, 'sanitize_callback' => 'absint' ],
					'refund' => [ 'type' => 'integer', 'required' => true, 'sanitize_callback' => 'absint' ],
				],
			],
			[
				'path'       => '/financial/adjustments',
				'method'     => WP_REST_Server::CREATABLE,
				'callback'   => [ $this, 'create_adjustment' ],
				'permission' => [ $this, 'require_admin' ],
			],
			[
				'path'       => '/financial/adjustments',
				'method'     => WP_REST_Server::READABLE,
				'callback'   => [ $this, 'list_adjustments' ],
				'permission' => [ $this, 'require_admin' ],
				'args'       => [
					'beneficiary_type' => [ 'type' => 'string', 'default' => '' ],
					'beneficiary'      => [ 'type' => 'integer', 'default' => 0, 'sanitize_callback' => 'absint' ],
					'currency'         => [ 'type' => 'string', 'default' => '' ],
					'source_kind'      => [ 'type' => 'string', 'default' => '' ],
					'source_ref'       => [ 'type' => 'string', 'default' => '' ],
				],
			],
		];
	}

	/* -------------------------------------------------------------------- *
	 * Permission callbacks                                                  *
	 * -------------------------------------------------------------------- */

	/**
	 * Dashboard management gate (legacy fail-closed envelope).
	 *
	 * @return bool|WP_Error
	 */
	public function require_admin() {
		$decision = ( new AccessManager() )->requireCapability( AccessManager::CAP_MANAGE_OPTIONS );
		if ( $decision->isAllowed() ) {
			return true;
		}
		if ( 'missing-identity' === $decision->denyClass() ) {
			return new WP_Error( 'sma_commercial_forbidden', 'You must be logged in.', [ 'status' => 401 ] );
		}

		return new WP_Error( 'sma_commercial_forbidden', 'You are not allowed to manage this data.', [ 'status' => 403 ] );
	}

	/**
	 * Participant gate: any authenticated identity. Ownership narrowing
	 * happens in the domain services.
	 *
	 * @return bool|WP_Error
	 */
	public function require_participant() {
		$access = new AccessManager();
		if ( $access->isAuthenticated() ) {
			return true;
		}

		return new WP_Error( 'sma_commercial_forbidden', 'You must be logged in.', [ 'status' => 401 ] );
	}

	/* -------------------------------------------------------------------- *
	 * Route callbacks                                                       *
	 * -------------------------------------------------------------------- */

	/**
	 * Authenticated read of which commercial modules are enabled.
	 *
	 * @return \WP_REST_Response|WP_Error
	 */
	public function get_modules( $request ) {
		unset( $request );

		return $this->json_response( [
			'modules' => $this->gateway->moduleState(),
		] );
	}

	/**
	 * Administrator toggling of module state (applies the approved boot
	 * wiring immediately when available).
	 *
	 * @param \WP_REST_Request $request
	 * @return \WP_REST_Response|WP_Error
	 */
	public function update_module_status( $request ) {
		$body    = $request->get_json_params();
		$modules = is_array( $body ) && isset( $body['modules'] ) && is_array( $body['modules'] )
			? $body['modules']
			: ( is_array( $body ) ? $body : [] );

		$allowed = [ self::MODULE_REPRESENTATIVES, self::MODULE_AFFILIATES, self::MODULE_MARKETERS, self::MODULE_ATTRIBUTION ];
		$state   = [];
		foreach ( $allowed as $module ) {
			$state[ $module ] = isset( $modules[ $module ] )
				? ( $modules[ $module ] === true || $modules[ $module ] === 1 || $modules[ $module ] === '1' )
				: false;
		}

		$this->gateway->setModuleState( $state );
		if ( is_callable( $this->bootWiring ) ) {
			call_user_func( $this->bootWiring );
		}

		return $this->json_response( [ 'modules' => $this->gateway->moduleState() ] );
	}

	/* -------------------------------------------------------------------- *
	 * Agreements (per category)                                             *
	 * -------------------------------------------------------------------- */

	/**
	 * @param string $category
	 * @param mixed  $request
	 * @return \WP_REST_Response|WP_Error
	 */
	private function create_agreement( $category, $request ) {
		$service = $this->service( $category, 'agreements' );
		if ( $service === null ) {
			return $this->module_error( $category );
		}

		$actorId = $this->gateway->currentUserId();

		if ( $category === self::MODULE_MARKETERS ) {
			$result = $service->createAgreement(
				$actorId,
				(int) $request->get_param( 'sponsor' ),
				(int) $request->get_param( 'marketer' ),
				(string) ( $request->get_param( 'sponsor_type' ) !== null ? $request->get_param( 'sponsor_type' ) : AgreementVocabulary::SPONSOR_VENDOR ),
				$this->terms_payload( $request ),
				$this->window_payload( $request ),
				$this->status_payload( $request )
			);
		} else {
			$partyParam = $category === self::MODULE_REPRESENTATIVES ? 'representative' : 'affiliate';
			$result     = $service->createAgreement(
				$actorId,
				(int) $request->get_param( 'vendor' ),
				(int) $request->get_param( $partyParam ),
				$this->terms_payload( $request ),
				$this->window_payload( $request ),
				$this->status_payload( $request )
			);
		}

		return $this->service_result( $result );
	}

	/**
	 * @param string $category
	 * @param mixed  $request
	 * @return \WP_REST_Response|WP_Error
	 */
	private function list_agreements( $category, $request ) {
		$service = $this->service( $category, 'agreements' );
		if ( $service === null ) {
			return $this->module_error( $category );
		}

		return $this->service_collection( $service->listAgreements( $this->gateway->currentUserId() ) );
	}

	/**
	 * @param \WP_REST_Request $request
	 * @return \WP_REST_Response|WP_Error
	 */
	public function get_agreement( $request ) {
		$category = (string) $request->get_param( 'category' );
		$service  = $this->service( $category, 'agreements' );
		if ( $service === null ) {
			return $this->module_error( $category );
		}

		return $this->service_result( $service->readAgreement(
			$this->gateway->currentUserId(),
			(int) $request->get_param( 'id' )
		) );
	}

	/**
	 * @param \WP_REST_Request $request
	 * @return \WP_REST_Response|WP_Error
	 */
	public function agreement_status( $request ) {
		$category = (string) $request->get_param( 'category' );
		$service  = $this->service( $category, 'agreements' );
		if ( $service === null ) {
			return $this->module_error( $category );
		}

		return $this->service_result( $service->changeStatus(
			$this->gateway->currentUserId(),
			(int) $request->get_param( 'id' ),
			(string) $request->get_param( 'status' )
		) );
	}

	/**
	 * All agreement records of the current user across enabled categories.
	 *
	 * @param \WP_REST_Request $request
	 * @return \WP_REST_Response|WP_Error
	 */
	public function my_agreements( $request ) {
		unset( $request );

		$actorId   = $this->gateway->currentUserId();
		$items     = [];
		foreach ( [ self::MODULE_REPRESENTATIVES, self::MODULE_AFFILIATES, self::MODULE_MARKETERS ] as $category ) {
			$service = $this->service( $category, 'agreements' );
			if ( $service === null ) {
				continue; // Missing optional module: never fatal.
			}
			$result = $service->listAgreements( $actorId );
			if ( $result->isSuccess() && is_array( $result->value() ) ) {
				$items = array_merge( $items, $result->value() );
			}
		}

		return $this->json_response( $this->envelope( $items ) );
	}

	/* -------------------------------------------------------------------- *
	 * Affiliate enrollment/me                                               *
	 * -------------------------------------------------------------------- */

	/**
	 * @param \WP_REST_Request $request
	 * @return \WP_REST_Response|WP_Error
	 */
	public function affiliate_enroll( $request ) {
		$service = $this->service( self::MODULE_AFFILIATES, 'enrollment' );
		if ( $service === null ) {
			return $this->module_error( self::MODULE_AFFILIATES );
		}

		$body = $request->get_json_params();
		$status = is_array( $body ) && isset( $body['status'] ) && is_string( $body['status'] )
			? $body['status']
			: AgreementVocabulary::ENROLLMENT_ACTIVE;

		return $this->service_result( $service->enroll( $this->gateway->currentUserId(), 0, $status ) );
	}

	/**
	 * @param \WP_REST_Request $request
	 * @return \WP_REST_Response|WP_Error
	 */
	public function affiliate_me( $request ) {
		unset( $request );

		$service = $this->service( self::MODULE_AFFILIATES, 'enrollment' );
		if ( $service === null ) {
			return $this->module_error( self::MODULE_AFFILIATES );
		}

		return $this->service_result( $service->viewEnrollment( $this->gateway->currentUserId() ) );
	}

	/* -------------------------------------------------------------------- *
	 * Marketer enrollment/network/assignments                               *
	 * -------------------------------------------------------------------- */

	/**
	 * @param \WP_REST_Request $request
	 * @return \WP_REST_Response|WP_Error
	 */
	public function marketer_enroll( $request ) {
		$service = $this->service( self::MODULE_MARKETERS, 'enrollment' );
		if ( $service === null ) {
			return $this->module_error( self::MODULE_MARKETERS );
		}

		return $this->service_result( $service->enroll( $this->gateway->currentUserId() ) );
	}

	/**
	 * @param \WP_REST_Request $request
	 * @return \WP_REST_Response|WP_Error
	 */
	public function marketer_me( $request ) {
		unset( $request );

		$service = $this->service( self::MODULE_MARKETERS, 'enrollment' );
		if ( $service === null ) {
			return $this->module_error( self::MODULE_MARKETERS );
		}

		return $this->service_result( $service->viewEnrollment( $this->gateway->currentUserId() ) );
	}

	/**
	 * Network view: a caller's own profile, or (direct parent / admin)
	 * another member's subtree.
	 *
	 * @param \WP_REST_Request $request
	 * @return \WP_REST_Response|WP_Error
	 */
	public function marketer_network( $request ) {
		$service = $this->service( self::MODULE_MARKETERS, 'enrollment' );
		if ( $service === null ) {
			return $this->module_error( self::MODULE_MARKETERS );
		}

		$actorId = $this->gateway->currentUserId();
		$userId  = (int) ( $request->get_param( 'user_id' ) !== null ? $request->get_param( 'user_id' ) : 0 );

		if ( $userId === 0 || $userId === $actorId ) {
			$profile = $service->viewEnrollment( $actorId, $actorId );
			if ( ! $profile->isSuccess() ) {
				return $this->service_result( $profile );
			}
			$children = $service->listChildren( $actorId, $actorId );

			return $this->service_result( CommercialResult::ok( [
				'profile'  => $profile->value(),
				'children' => $children->isSuccess() ? $children->value()['children'] : [],
			] ) );
		}

		// Explicit hierarchy-authorization basis (parent or admin checks
		// inside the service listChildren).
		return $this->service_collection( $service->listChildren( $actorId, $userId ) );
	}

	/**
	 * @param \WP_REST_Request $request
	 * @return \WP_REST_Response|WP_Error
	 */
	public function marketer_set_parent( $request ) {
		$service = $this->service( self::MODULE_MARKETERS, 'enrollment' );
		if ( $service === null ) {
			return $this->module_error( self::MODULE_MARKETERS );
		}

		return $this->service_result( $service->setParent(
			$this->gateway->currentUserId(),
			(int) $request->get_param( 'child' ),
			(int) $request->get_param( 'parent' )
		) );
	}

	/**
	 * @param \WP_REST_Request $request
	 * @return \WP_REST_Response|WP_Error
	 */
	public function get_hierarchy( $request ) {
		unset( $request );

		$service = $this->service( self::MODULE_MARKETERS, 'enrollment' );
		if ( $service === null ) {
			return $this->module_error( self::MODULE_MARKETERS );
		}

		return $this->json_response( $service->hierarchyConfig() );
	}

	/**
	 * @param \WP_REST_Request $request
	 * @return \WP_REST_Response|WP_Error
	 */
	public function set_hierarchy( $request ) {
		$service = $this->service( self::MODULE_MARKETERS, 'enrollment' );
		if ( $service === null ) {
			return $this->module_error( self::MODULE_MARKETERS );
		}

		$body = $request->get_json_params();
		if ( ! is_array( $body ) ) {
			return new WP_Error( 'sma_commercial_invalid', 'Invalid hierarchy payload.', [ 'status' => 400 ] );
		}

		$maxDepth = isset( $body['max_depth'] ) ? $body['max_depth'] : null;
		if ( $maxDepth !== null && ! is_int( $maxDepth ) ) {
			$maxDepth = ( is_string( $maxDepth ) && preg_match( '/^\d+$/', $maxDepth ) === 1 ) ? (int) $maxDepth : null;
			if ( $maxDepth === null && isset( $body['max_depth'] ) ) {
				return new WP_Error( 'sma_commercial_invalid', 'Invalid max_depth.', [ 'status' => 400 ] );
			}
		}

		return $this->service_result( $service->setHierarchyConfig( $this->gateway->currentUserId(), $maxDepth, isset( $body['titles'] ) ? $body['titles'] : null ) );
	}

	/* -------------------------------------------------------------------- *
	 * Attribution & Commissions (Phase 6)                                    *
	 * -------------------------------------------------------------------- */

	/**
	 * ADMIN ledger view of commission obligations (P6 §10: financial and
	 * commercial records are NEVER exposed to unauthorized participants;
	 * commission LISTING is administrator-only).
	 *
	 * @param \WP_REST_Request $request
	 * @return \WP_REST_Response|WP_Error
	 */
	public function list_commissions( $request ) {
		$service = $this->service( self::MODULE_ATTRIBUTION, 'commissions' );
		if ( $service === null ) {
			return $this->module_error( self::MODULE_ATTRIBUTION );
		}

		$orderId = (int) ( $request->get_param( 'order' ) !== null ? $request->get_param( 'order' ) : 0 );

		return $this->service_result( $service->listForAdmin( $this->gateway->currentUserId(), $orderId ) );
	}

	/**
	 * ADMIN recovery path for a computed obligation whose hook-context
	 * registration was denied/unavailable: re-runs attribution's financial
	 * registration through the P4.6 engine under the CURRENT admin
	 * identity (nonce/CSRF = transport gate, capability = engine gate).
	 *
	 * @param \WP_REST_Request $request
	 * @return \WP_REST_Response|WP_Error
	 */
	public function register_commission( $request ) {
		$service = $this->service( self::MODULE_ATTRIBUTION, 'commissions' );
		if ( $service === null ) {
			return $this->module_error( self::MODULE_ATTRIBUTION );
		}

		return $this->service_result( $service->registerComputed( (int) $request->get_param( 'obligation' ) ) );
	}

	/**
	 * Participant view: own attribution records ONLY (ownership narrowed
	 * inside the domain service; administrators see any).
	 *
	 * @return \WP_REST_Response|WP_Error
	 */
	public function my_attribution() {
		$service = $this->service( self::MODULE_ATTRIBUTION, 'attribution' );
		if ( $service === null ) {
			return $this->module_error( self::MODULE_ATTRIBUTION );
		}

		$actor = $this->gateway->currentUserId();

		return $this->service_result( $service->listForParticipant( $actor, $actor ) );
	}

	/**
	 * Participant view: own commission obligations ONLY.
	 *
	 * @return \WP_REST_Response|WP_Error
	 */
	public function my_commissions() {
		$service = $this->service( self::MODULE_ATTRIBUTION, 'commissions' );
		if ( $service === null ) {
			return $this->module_error( self::MODULE_ATTRIBUTION );
		}

		$actor = $this->gateway->currentUserId();

		return $this->service_result( $service->listForParticipant( $actor, $actor ) );
	}

	/**
	 * ADMIN recovery/processing path for ONE WooCommerce refund against
	 * an order's commission obligations (P7.2): re-runs the refund
	 * financial integration through the P4.6 engine under the CURRENT
	 * admin identity (hook-context identity provider; engine idempotency
	 * keys make repeated submissions exact no-ops). Outcomes are typed
	 * per obligation; a refusal never mutates financial state.
	 *
	 * @param \WP_REST_Request $request
	 * @return \WP_REST_Response|WP_Error
	 */
	public function process_refund( $request ) {
		$service = $this->service( self::MODULE_ATTRIBUTION, 'refunds' );
		if ( $service === null ) {
			return $this->module_error( self::MODULE_ATTRIBUTION );
		}

		return $this->service_result( $service->processRefund(
			(int) $request->get_param( 'order' ),
			(int) $request->get_param( 'refund' )
		) );
	}

	/**
	 * ADMIN creation of ONE financial adjustment (P7.2): engine-mediated,
	 * exact decimal-string amounts, deterministic idempotency key — a
	 * repeated submission returns the ORIGINAL record, never a second
	 * posting.
	 *
	 * @param \WP_REST_Request $request
	 * @return \WP_REST_Response|WP_Error
	 */
	public function create_adjustment( $request ) {
		$service = $this->service( self::MODULE_ATTRIBUTION, 'adjustments' );
		if ( $service === null ) {
			return $this->module_error( self::MODULE_ATTRIBUTION );
		}

		$body = $request->get_json_params();
		if ( ! is_array( $body ) ) {
			return new WP_Error( 'sma_commercial_invalid', 'Invalid adjustment payload.', [ 'status' => 400 ] );
		}

		return $this->service_result( $service->create(
			$this->gateway->currentUserId(),
			[
				'beneficiaryType' => isset( $body['beneficiary_type'] ) ? (string) $body['beneficiary_type'] : '',
				'beneficiary'     => isset( $body['beneficiary'] ) ? (int) $body['beneficiary'] : 0,
				'direction'       => isset( $body['direction'] ) ? (string) $body['direction'] : '',
				'amount'          => isset( $body['amount'] ) ? $body['amount'] : null,
				'currency'        => isset( $body['currency'] ) ? (string) $body['currency'] : '',
				'reason'          => isset( $body['reason'] ) ? (string) $body['reason'] : '',
				'sourceKind'      => isset( $body['source_kind'] ) ? (string) $body['source_kind'] : '',
				'sourceRef'       => isset( $body['source_ref'] ) ? (string) $body['source_ref'] : '',
				'reference'       => isset( $body['reference'] ) ? (string) $body['reference'] : null,
			]
		) );
	}

	/**
	 * ADMIN listing of financial adjustment records (filtered).
	 *
	 * @param \WP_REST_Request $request
	 * @return \WP_REST_Response|WP_Error
	 */
	public function list_adjustments( $request ) {
		$service = $this->service( self::MODULE_ATTRIBUTION, 'adjustments' );
		if ( $service === null ) {
			return $this->module_error( self::MODULE_ATTRIBUTION );
		}

		$filters = [];
		$map     = [
			'beneficiaryType' => 'beneficiary_type',
			'beneficiary'     => 'beneficiary',
			'currency'        => 'currency',
			'sourceKind'      => 'source_kind',
			'sourceRef'       => 'source_ref',
		];
		foreach ( $map as $filterKey => $param ) {
			$value = $request->get_param( $param );
			if ( $value !== null && $value !== '' ) {
				$filters[ $filterKey ] = $filterKey === 'beneficiary' ? (int) $value : $value;
			}
		}

		$records = $service->listForAdmin( $filters );
		if ( $records === [] ) {
			return $this->json_response( $this->envelope( [] ) );
		}

		return $this->json_response( $this->envelope( $records ) );
	}

	/**
	 * @param \WP_REST_Request $request
	 * @return \WP_REST_Response|WP_Error
	 */
	public function create_assignment( $request ) {
		$service = $this->service( self::MODULE_MARKETERS, 'assignments' );
		if ( $service === null ) {
			return $this->module_error( self::MODULE_MARKETERS );
		}

		return $this->service_result( $service->createAssignment(
			$this->gateway->currentUserId(),
			(int) $request->get_param( 'agreement' ),
			(int) $request->get_param( 'product' ),
			(int) ( $request->get_param( 'root' ) !== null ? $request->get_param( 'root' ) : 0 )
		) );
	}

	/**
	 * @param \WP_REST_Request $request
	 * @return \WP_REST_Response|WP_Error
	 */
	public function list_assignments( $request ) {
		$service = $this->service( self::MODULE_MARKETERS, 'assignments' );
		if ( $service === null ) {
			return $this->module_error( self::MODULE_MARKETERS );
		}

		return $this->service_collection(
			$service->listAssignments( $this->gateway->currentUserId(), (int) $request->get_param( 'root' ) ),
			'items'
		);
	}

	/**
	 * @param \WP_REST_Request $request
	 * @return \WP_REST_Response|WP_Error
	 */
	public function end_assignment( $request ) {
		return $this->assignment_mutation( $request, 'endAssignment' );
	}

	/**
	 * @param \WP_REST_Request $request
	 * @return \WP_REST_Response|WP_Error
	 */
	public function resolve_assignment( $request ) {
		return $this->assignment_mutation( $request, 'resolveOutstanding' );
	}

	/**
	 * @param \WP_REST_Request $request
	 * @param string           $method
	 * @return \WP_REST_Response|WP_Error
	 */
	private function assignment_mutation( $request, $method ) {
		$service = $this->service( self::MODULE_MARKETERS, 'assignments' );
		if ( $service === null ) {
			return $this->module_error( self::MODULE_MARKETERS );
		}

		return $this->service_result( $service->{$method}(
			$this->gateway->currentUserId(),
			(int) $request->get_param( 'id' )
		) );
	}

	/* -------------------------------------------------------------------- *
	 * Service plumbing                                                      *
	 * -------------------------------------------------------------------- */

	/**
	 * Resolve a module service from the Module Manager registry; null when
	 * the module is disabled and/or unregistered (structured error path —
	 * never a fatal on a missing optional module).
	 *
	 * @param string $category
	 * @param string $kind 'agreements' | 'enrollment' | 'assignments'.
	 * @return object|null
	 */
	private function service( $category, $kind ) {
		if ( ! isset( self::SERVICE_ID[ $category ][ $kind ] ) ) {
			return null;
		}

		$state = $this->gateway->moduleState();
		if ( ! isset( $state[ $category ] ) || $state[ $category ] !== true ) {
			return null;
		}
		if ( $this->modules->statusOf( $this->moduleIdOf( $category ) ) === null ) {
			// Unregistered-but-enabled is a wiring defect: fail closed.
			return null;
		}

		return $this->modules->serviceRegistry()->get( self::SERVICE_ID[ $category ][ $kind ] );
	}

	/**
	 * @param string $category
	 * @return WP_Error
	 */
	private function module_error( $category ) {
		$state  = $this->gateway->moduleState();
		$code   = isset( $state[ $category ] ) && $state[ $category ] === true
			? self::ERR_MODULE_UNREGISTERED
			: self::ERR_MODULE_DISABLED;
		$status = 503;

		return new WP_Error( $code, 'Commercial module unavailable.', [ 'status' => $status ] );
	}

	/**
	 * @param string $category
	 * @return string
	 */
	private function moduleIdOf( $category ) {
		$map = [
			self::MODULE_REPRESENTATIVES => 'commercial.representatives',
			self::MODULE_AFFILIATES      => 'commercial.affiliates',
			self::MODULE_MARKETERS       => 'commercial.marketers',
			self::MODULE_ATTRIBUTION     => AttributionModule::ID,
		];

		return $map[ $category ];
	}

	/**
	 * @param \SMA\Commercial\Shared\CommercialResult $result
	 * @return \WP_REST_Response|WP_Error
	 */
	private function service_result( $result ) {
		if ( $result->isSuccess() ) {
			return $this->json_response( $result->value() );
		}

		return new WP_Error(
			'sma_commercial_rest_error',
			(string) $result->code(),
			[
				'status'      => $this->status_for( $result->code() ),
				'code_detail' => (string) $result->code(),
			]
		);
	}

	/**
	 * @param \SMA\Commercial\Shared\CommercialResult $result
	 * @param string                           $valueKey
	 * @return \WP_REST_Response|WP_Error
	 */
	private function service_collection( $result, $valueKey = 'items' ) {
		if ( ! $result->isSuccess() ) {
			return new WP_Error(
				'sma_commercial_rest_error',
				(string) $result->code(),
				[
					'status'      => $this->status_for( $result->code() ),
					'code_detail' => (string) $result->code(),
				]
			);
		}

		$value = $result->value();
		if ( is_array( $value ) && isset( $value[ $valueKey ] ) ) {
			return $this->json_response( $value );
		}

		return $this->json_response( $this->envelope( is_array( $value ) ? $value : [] ) );
	}

	/**
	 * @param string $code
	 * @return int
	 */
	private function status_for( $code ) {
		switch ( $code ) {
			case AgreementVocabulary::ERR_MODULE_DISABLED:
			case AgreementVocabulary::ERR_MODULE_UNREGISTERED:
			case AttributionVocabulary::ERR_FINANCIAL_UNAVAILABLE:
				return 503;
			case AgreementVocabulary::ERR_NOT_AUTHORIZED:
			case AgreementVocabulary::ERR_CROSS_CATEGORY:
			case AttributionVocabulary::ERR_NOT_AUTHORIZED:
				return 403;
			case AgreementVocabulary::ERR_UNKNOWN_RECORD:
			case AgreementVocabulary::ERR_UNKNOWN_ASSIGNMENT:
			case AttributionVocabulary::ERR_UNKNOWN_ATTRIBUTION:
			case AttributionVocabulary::ERR_UNKNOWN_COMMISSION:
				return 404;
			case AgreementVocabulary::ERR_OVERLAPPING_ACTIVE:
			case AgreementVocabulary::ERR_DUPLICATE_ENROLLMENT:
			case AgreementVocabulary::ERR_PRODUCT_CONFLICT:
			case AttributionVocabulary::ERR_DUPLICATE:
			case AttributionVocabulary::ERR_CONFLICT:
			case AttributionVocabulary::ERR_ALREADY_REGISTERED:
			case AttributionVocabulary::ERR_REFUND_EXCEEDS:
				return 409;
			case AttributionVocabulary::ERR_INVALID_STATUS:
			case AttributionVocabulary::ERR_UNKNOWN_ORDER:
			case AttributionVocabulary::ERR_REFUND_NOT_ALLOCATABLE:
			case AttributionVocabulary::ERR_INVALID_AMOUNT:
			case AttributionVocabulary::ERR_INVALID_CURRENCY:
			case AttributionVocabulary::ERR_INVALID_BENEFICIARY:
			case AttributionVocabulary::ERR_INVALID_DIRECTION:
			case AttributionVocabulary::ERR_INVALID_REASON:
				return 422;
			case AttributionVocabulary::ERR_UNKNOWN_REFUND:
			case AttributionVocabulary::ERR_UNKNOWN_ADJUSTMENT:
			case AttributionVocabulary::ERR_REFUND_UNREADABLE:
				return 404;
			default:
				return 400;
		}
	}

	/**
	 * @return array<string, mixed>
	 */
	private function envelope( array $items ) {
		return [
			'items'       => $items,
			'total'       => count( $items ),
			'page'        => 1,
			'per_page'    => count( $items ),
			'total_pages' => 1,
		];
	}

	/**
	 * @param mixed $payload
	 * @return \WP_REST_Response (mirror of rest_ensure_response semantics)
	 */
	private function json_response( $payload ) {
		return rest_ensure_response( $payload );
	}

	/**
	 * @param \WP_REST_Request $request
	 * @return array<string, mixed>
	 */
	private function terms_payload( $request ) {
		$body = $request->get_json_params();
		if ( is_array( $body ) && isset( $body['terms'] ) && is_array( $body['terms'] ) ) {
			return $body['terms'];
		}

		return [];
	}

	/**
	 * @param \WP_REST_Request $request
	 * @return array{from: int|null, to: int|null}
	 */
	private function window_payload( $request ) {
		$body = $request->get_json_params();
		if ( is_array( $body ) && isset( $body['window'] ) && is_array( $body['window'] ) ) {
			return [
				'from' => isset( $body['window']['from'] ) ? (int) $body['window']['from'] : null,
				'to'   => isset( $body['window']['to'] ) ? (int) $body['window']['to'] : null,
			];
		}

		return [ 'from' => null, 'to' => null ];
	}

	/**
	 * @param \WP_REST_Request $request
	 * @return string
	 */
	private function status_payload( $request ) {
		$body = $request->get_json_params();
		if ( is_array( $body ) && isset( $body['status'] ) && is_string( $body['status'] ) ) {
			return $body['status'];
		}

		return AgreementVocabulary::STATUS_DRAFT;
	}
}
