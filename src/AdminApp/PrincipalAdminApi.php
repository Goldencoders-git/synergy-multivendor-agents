<?php
/**
 * Principal administration REST API (P8.2; P-04…P-08).
 *
 * Registered from inside the EXISTING AdminRestApi::register_routes()
 * callback, so the plugin's rest_api_init registration count is unchanged.
 *
 * Every protected operation re-resolves the selected Principal on the
 * server from the `principal` request value; a client-supplied context is
 * never trusted. The Administrator capability gate (`manage_options`) is
 * only the transport gate — it does NOT grant Principal access. Access
 * requires an explicit association row (P-04/P-05).
 *
 * Routes (namespace sma-admin/v1):
 *   GET  /principals                  authorized Principals for this account
 *   POST /principals/context          validate one selected context
 *   POST /principals/claim            explicit first-administrator bootstrap
 *   POST /principals/grant            grant one Administrator
 *   POST /principals/revoke           revoke one Administrator
 *   GET  /principals/admins           associations for one Principal
 *   POST /principals/revalidate       revalidate a Vendor Principal
 *   GET  /principals/legacy-mappings  legacy mapping report
 *   POST /principals/legacy-scan      idempotent legacy mapping pass
 *
 * @package SMA\AdminApp
 */

namespace SMA\AdminApp;

use WP_Error;
use WP_REST_Server;
use SMA\Core\Access\AccessManager;
use SMA\Core\Principal\LegacyPrincipalMapper;
use SMA\Core\Principal\Principal;
use SMA\Core\Principal\PrincipalAccessService;
use SMA\Core\Principal\PrincipalEscalationService;
use SMA\Core\Principal\PrincipalLifecycleService;
use SMA\Core\Principal\PrincipalManagerService;
use SMA\Core\Principal\PrincipalRepositoryInterface;
use SMA\Core\Principal\PrincipalSchemaInstaller;
use SMA\Core\Principal\WpPrincipalRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class PrincipalAdminApi {

	const NAMESPACE_V1 = AdminRestApi::NAMESPACE_V1;

	/** @var PrincipalRepositoryInterface */
	private $repository;

	/** @var PrincipalAccessService */
	private $access;

	/** @var PrincipalLifecycleService */
	private $lifecycle;

	/** @var LegacyPrincipalMapper */
	private $mapper;

	/** @var PrincipalManagerService */
	private $managers;

	/** @var PrincipalEscalationService */
	private $escalations;

	/**
	 * @param PrincipalRepositoryInterface|null $repository
	 * @param PrincipalAccessService|null       $access
	 * @param PrincipalLifecycleService|null    $lifecycle
	 * @param LegacyPrincipalMapper|null        $mapper
	 * @param PrincipalManagerService|null      $managers
	 * @param PrincipalEscalationService|null   $escalations
	 */
	public function __construct(
		PrincipalRepositoryInterface $repository = null,
		PrincipalAccessService $access = null,
		PrincipalLifecycleService $lifecycle = null,
		LegacyPrincipalMapper $mapper = null,
		PrincipalManagerService $managers = null,
		PrincipalEscalationService $escalations = null
	) {
		$this->repository = $repository instanceof PrincipalRepositoryInterface
			? $repository
			: new WpPrincipalRepository();
		$this->access     = $access instanceof PrincipalAccessService
			? $access
			: new PrincipalAccessService( $this->repository );
		$this->lifecycle  = $lifecycle instanceof PrincipalLifecycleService
			? $lifecycle
			: new PrincipalLifecycleService( $this->repository );
		$this->mapper     = $mapper instanceof LegacyPrincipalMapper
			? $mapper
			: new LegacyPrincipalMapper( $this->repository );
		$this->managers    = $managers instanceof PrincipalManagerService
			? $managers
			: new PrincipalManagerService( $this->repository );
		$this->escalations = $escalations instanceof PrincipalEscalationService
			? $escalations
			: new PrincipalEscalationService();
	}

	/**
	 * Register routes. Called from inside AdminRestApi::register_routes().
	 *
	 * @return void
	 */
	public function register_routes() {
		$principal_arg = [
			'type'              => 'string',
			'required'          => true,
			'sanitize_callback' => 'sanitize_text_field',
			'validate_callback' => [ $this, 'validate_principal_key' ],
		];

		register_rest_route(
			self::NAMESPACE_V1,
			'/principals',
			[
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => [ $this, 'list_principals' ],
				'permission_callback' => [ $this, 'require_admin' ],
				'args'                => [],
			]
		);

		register_rest_route(
			self::NAMESPACE_V1,
			'/principals/context',
			[
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'context' ],
				'permission_callback' => [ $this, 'require_admin' ],
				'args'                => [ 'principal' => $principal_arg ],
			]
		);

		register_rest_route(
			self::NAMESPACE_V1,
			'/principals/claim',
			[
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'claim' ],
				'permission_callback' => [ $this, 'require_admin' ],
				'args'                => [ 'principal' => $principal_arg ],
			]
		);

		register_rest_route(
			self::NAMESPACE_V1,
			'/principals/grant',
			[
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'grant' ],
				'permission_callback' => [ $this, 'require_admin' ],
				'args'                => [
					'principal'   => $principal_arg,
					'target_user' => [
						'type'              => 'integer',
						'required'          => true,
						'sanitize_callback' => 'absint',
					],
					'reason'      => [
						'type'              => 'string',
						'required'          => false,
						'default'           => '',
						'sanitize_callback' => 'sanitize_text_field',
					],
				],
			]
		);

		register_rest_route(
			self::NAMESPACE_V1,
			'/principals/revoke',
			[
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'revoke' ],
				'permission_callback' => [ $this, 'require_admin' ],
				'args'                => [
					'principal'   => $principal_arg,
					'target_user' => [
						'type'              => 'integer',
						'required'          => true,
						'sanitize_callback' => 'absint',
					],
					'reason'      => [
						'type'              => 'string',
						'required'          => false,
						'default'           => '',
						'sanitize_callback' => 'sanitize_text_field',
					],
				],
			]
		);

		register_rest_route(
			self::NAMESPACE_V1,
			'/principals/admins',
			[
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => [ $this, 'admins' ],
				'permission_callback' => [ $this, 'require_admin' ],
				'args'                => [ 'principal' => $principal_arg ],
			]
		);

		register_rest_route(
			self::NAMESPACE_V1,
			'/principals/revalidate',
			[
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'revalidate' ],
				'permission_callback' => [ $this, 'require_admin' ],
				'args'                => [ 'principal' => $principal_arg ],
			]
		);

		register_rest_route(
			self::NAMESPACE_V1,
			'/principals/legacy-mappings',
			[
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => [ $this, 'legacy_mappings' ],
				'permission_callback' => [ $this, 'require_admin' ],
				'args'                => [
					'status' => [
						'type'    => 'string',
						'default' => '',
						'enum'    => [ '', LegacyPrincipalMapper::STATUS_MAPPED, LegacyPrincipalMapper::STATUS_UNMAPPED, LegacyPrincipalMapper::STATUS_AMBIGUOUS ],
					],
				],
			]
		);

		register_rest_route(
			self::NAMESPACE_V1,
			'/principals/legacy-scan',
			[
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'legacy_scan' ],
				'permission_callback' => [ $this, 'require_admin' ],
				'args'                => [],
			]
		);

		// Gap-closure mission: Business Manager bindings and escalations.
		register_rest_route(
			self::NAMESPACE_V1,
			'/principals/managers',
			[
				[
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => [ $this, 'managers' ],
					'permission_callback' => [ $this, 'require_admin' ],
					'args'                => [
						'principal' => [
							'type'              => 'string',
							'required'          => false,
							'default'           => '',
							'sanitize_callback' => 'sanitize_text_field',
						],
					],
				],
				[
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => [ $this, 'assign_manager' ],
					'permission_callback' => [ $this, 'require_admin' ],
					'args'                => [
						'principal' => $principal_arg,
						'user_id'   => [ 'type' => 'integer', 'required' => true, 'sanitize_callback' => 'absint' ],
						'reason'    => [ 'type' => 'string', 'default' => '', 'sanitize_callback' => 'sanitize_text_field' ],
					],
				],
			]
		);

		register_rest_route(
			self::NAMESPACE_V1,
			'/principals/managers/revoke',
			[
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'revoke_manager' ],
				'permission_callback' => [ $this, 'require_admin' ],
				'args'                => [
					'principal' => $principal_arg,
					'user_id'   => [ 'type' => 'integer', 'required' => true, 'sanitize_callback' => 'absint' ],
					'reason'    => [ 'type' => 'string', 'default' => '', 'sanitize_callback' => 'sanitize_text_field' ],
				],
			]
		);

		register_rest_route(
			self::NAMESPACE_V1,
			'/principals/escalations',
			[
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => [ $this, 'list_escalations' ],
				'permission_callback' => [ $this, 'require_admin' ],
				'args'                => [
					'status' => [
						'type'    => 'string',
						'default' => '',
						'enum'    => [ '', PrincipalEscalationService::STATUS_OPEN, PrincipalEscalationService::STATUS_RESOLVED ],
					],
				],
			]
		);

		register_rest_route(
			self::NAMESPACE_V1,
			'/principals/escalations/(?P<id>\d+)/resolve',
			[
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'resolve_escalation' ],
				'permission_callback' => [ $this, 'require_admin' ],
				'args'                => [
					'id'   => [ 'type' => 'integer', 'required' => true, 'sanitize_callback' => 'absint' ],
					'note' => [ 'type' => 'string', 'default' => '', 'sanitize_callback' => 'sanitize_textarea_field' ],
				],
			]
		);
	}

	/* --------------------------------------------------------------------
	 * Permission / validation
	 * ------------------------------------------------------------------ */

	/**
	 * Transport gate only. Principal access is decided per route callback.
	 *
	 * @return WP_Error|true
	 */
	public function require_admin() {
		$decision = ( new AccessManager() )->requireCapability( AccessManager::CAP_MANAGE_OPTIONS );
		if ( $decision->isAllowed() ) {
			return true;
		}
		if ( 'missing-identity' === $decision->denyClass() ) {
			return new WP_Error( 'sma_admin_rest_forbidden', 'You must be logged in.', [ 'status' => 401 ] );
		}

		return new WP_Error( 'sma_admin_rest_forbidden', 'You are not allowed to manage this data.', [ 'status' => 403 ] );
	}

	/**
	 * @param mixed $value
	 * @return bool
	 */
	public function validate_principal_key( $value ) {
		if ( ! is_string( $value ) || '' === $value ) {
			return false;
		}

		return 1 === preg_match( '/^(?:single_vendor:site:\d+|provider:[a-z0-9_.\-]+:\d+)$/', $value );
	}

	/* --------------------------------------------------------------------
	 * Callbacks
	 * ------------------------------------------------------------------ */

	/**
	 * GET /principals — authorized Principals only (never the global list).
	 *
	 * @return \WP_REST_Response
	 */
	public function list_principals() {
		$userId    = $this->current_user_id();
		$principal = $this->access->principalsFor( $userId );

		$items = [];
		foreach ( $principal as $record ) {
			$items[] = $this->present( $record );
		}

		return rest_ensure_response(
			[
				'items'      => $items,
				'total'      => count( $items ),
				'claimable'  => $this->claimable( $userId ),
				'current'    => null,
			]
		);
	}

	/**
	 * POST /principals/context — server-side validation of the selection.
	 *
	 * @param \WP_REST_Request $request
	 * @return \WP_REST_Response|WP_Error
	 */
	public function context( $request ) {
		$key      = (string) $request->get_param( 'principal' );
		$decision = $this->access->context( $this->current_user_id(), $key );
		if ( empty( $decision['ok'] ) ) {
			return $this->error_for_reason( (string) $decision['reason'], 'This Principal context is not available.' );
		}

		return rest_ensure_response( [ 'principal' => $decision['principal'] ] );
	}

	/**
	 * POST /principals/claim — explicit first-administrator bootstrap.
	 * Never automatic: the caller must name the Principal and be an
	 * Administrator, and the Principal must have zero active associations.
	 *
	 * @param \WP_REST_Request $request
	 * @return \WP_REST_Response|WP_Error
	 */
	public function claim( $request ) {
		$userId   = $this->current_user_id();
		$key      = (string) $request->get_param( 'principal' );
		$decision = $this->access->claim( $userId, $key );
		if ( empty( $decision['ok'] ) ) {
			return $this->error_for_reason( (string) $decision['reason'], 'This Principal cannot be claimed.' );
		}

		$context = $this->access->context( $userId, $key );
		if ( empty( $context['ok'] ) ) {
			return $this->error_for_reason( (string) $context['reason'], 'This Principal context is not available.' );
		}

		return rest_ensure_response(
			[
				'claimed'   => true,
				'principal' => $context['principal'],
			]
		);
	}

	/**
	 * POST /principals/grant.
	 *
	 * @param \WP_REST_Request $request
	 * @return \WP_REST_Response|WP_Error
	 */
	public function grant( $request ) {
		$decision = $this->access->grant(
			$this->current_user_id(),
			(string) $request->get_param( 'principal' ),
			(int) $request->get_param( 'target_user' ),
			(string) $request->get_param( 'reason' )
		);
		if ( empty( $decision['ok'] ) ) {
			return $this->error_for_reason( (string) $decision['reason'], 'The authorization could not be granted.' );
		}

		return rest_ensure_response( [ 'granted' => true ] );
	}

	/**
	 * POST /principals/revoke.
	 *
	 * @param \WP_REST_Request $request
	 * @return \WP_REST_Response|WP_Error
	 */
	public function revoke( $request ) {
		$decision = $this->access->revoke(
			$this->current_user_id(),
			(string) $request->get_param( 'principal' ),
			(int) $request->get_param( 'target_user' ),
			(string) $request->get_param( 'reason' )
		);
		if ( empty( $decision['ok'] ) ) {
			return $this->error_for_reason( (string) $decision['reason'], 'The authorization could not be revoked.' );
		}

		return rest_ensure_response( [ 'revoked' => true ] );
	}

	/**
	 * GET /principals/admins — associations for the SELECTED Principal.
	 *
	 * @param \WP_REST_Request $request
	 * @return \WP_REST_Response|WP_Error
	 */
	public function admins( $request ) {
		$principal = $this->authorized_principal( (string) $request->get_param( 'principal' ) );
		if ( $principal instanceof WP_Error ) {
			return $principal;
		}

		$items = [];
		foreach ( $this->repository->activeAssociations( $principal->id() ) as $row ) {
			$userId = (int) $row['user_id'];
			$user   = function_exists( 'get_userdata' ) ? get_userdata( $userId ) : null;
			$items[] = [
				'user_id'    => $userId,
				'user_login' => is_object( $user ) && isset( $user->user_login ) ? (string) $user->user_login : '',
				'granted_by' => (int) $row['granted_by'],
				'granted_at' => (string) $row['granted_at'],
			];
		}

		return rest_ensure_response(
			[
				'principal' => $principal->key(),
				'items'     => $items,
				'total'     => count( $items ),
			]
		);
	}

	/**
	 * POST /principals/revalidate — revalidate a Vendor Principal through
	 * the approved provider adapter. Invalid/unavailable keeps access
	 * denied (OPEN-22).
	 *
	 * @param \WP_REST_Request $request
	 * @return \WP_REST_Response|WP_Error
	 */
	public function revalidate( $request ) {
		$principal = $this->authorized_principal( (string) $request->get_param( 'principal' ) );
		if ( $principal instanceof WP_Error ) {
			return $principal;
		}

		$result = $this->lifecycle->revalidateProvider( $principal, $this->current_user_id() );
		if ( empty( $result['ok'] ) ) {
			return $this->error_for_reason( (string) $result['reason'], 'The provider identity is not valid.' );
		}

		$context = $this->access->context( $this->current_user_id(), $principal->key() );

		return rest_ensure_response(
			[
				'revalidated' => true,
				'state'       => (string) $result['state'],
				'principal'   => ! empty( $context['ok'] ) ? $context['principal'] : $result['principal']->toArray(),
			]
		);
	}

	/**
	 * GET /principals/legacy-mappings — recorded mapping decisions.
	 *
	 * @param \WP_REST_Request $request
	 * @return \WP_REST_Response
	 */
	public function legacy_mappings( $request ) {
		$status = (string) $request->get_param( 'status' );
		$rows   = $this->mapper->report( $status );

		$items = [];
		foreach ( $rows as $row ) {
			$items[] = [
				'legacy_type'  => (string) ( $row['legacy_type'] ?? '' ),
				'legacy_ref'   => (string) ( $row['legacy_ref'] ?? '' ),
				'principal_id' => isset( $row['principal_id'] ) ? (int) $row['principal_id'] : 0,
				'status'       => (string) ( $row['status'] ?? '' ),
				'detail'       => (string) ( $row['detail'] ?? '' ),
			];
		}

		return rest_ensure_response(
			[
				'items' => $items,
				'total' => count( $items ),
			]
		);
	}

	/**
	 * POST /principals/legacy-scan — idempotent controlled mapping pass.
	 *
	 * @return \WP_REST_Response|WP_Error
	 */
	public function legacy_scan() {
		$installer = new PrincipalSchemaInstaller();
		if ( ! $installer->isInstalled() ) {
			return new WP_Error( 'sma_principal_schema', 'Principal storage is not available.', [ 'status' => 409 ] );
		}

		$summary = $this->mapper->scan( $this->site_id() );
		$status  = empty( $summary['ok'] ) ? 409 : 200;

		return new \WP_REST_Response( $summary, $status );
	}

	/**
	 * GET /principals/managers — active Business Manager bindings.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function managers( $request ) {
		$key = (string) $request->get_param( 'principal' );
		if ( '' !== $key ) {
			$items = $this->managers->managersFor( $key );
			return rest_ensure_response( [ 'principal' => $key, 'items' => $items, 'total' => count( $items ) ] );
		}

		$items = $this->managers->all();

		return rest_ensure_response( [ 'items' => $items, 'total' => count( $items ) ] );
	}

	/**
	 * POST /principals/managers — bind a non-administrator user as Business
	 * Manager of one Principal (durable, audited).
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|WP_Error
	 */
	public function assign_manager( $request ) {
		$key      = (string) $request->get_param( 'principal' );
		$decision = $this->managers->assign(
			$key,
			(int) $request->get_param( 'user_id' ),
			$this->current_user_id(),
			(string) $request->get_param( 'reason' )
		);
		if ( empty( $decision['ok'] ) ) {
			return $this->error_for_reason( (string) $decision['reason'], 'The Business Manager binding could not be created.' );
		}

		return rest_ensure_response( [ 'bound' => true ] );
	}

	/**
	 * POST /principals/managers/revoke — revoke one binding immediately.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|WP_Error
	 */
	public function revoke_manager( $request ) {
		$decision = $this->managers->revoke(
			(string) $request->get_param( 'principal' ),
			(int) $request->get_param( 'user_id' ),
			$this->current_user_id(),
			(string) $request->get_param( 'reason' )
		);
		if ( empty( $decision['ok'] ) ) {
			return $this->error_for_reason( (string) $decision['reason'], 'The Business Manager binding could not be revoked.' );
		}

		return rest_ensure_response( [ 'revoked' => true ] );
	}

	/**
	 * GET /principals/escalations — durable Business Manager requests.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function list_escalations( $request ) {
		$status = (string) $request->get_param( 'status' );
		$items  = [];
		foreach ( array_reverse( $this->escalations->all() ) as $row ) {
			if ( '' !== $status && (string) $row['status'] !== $status ) {
				continue;
			}
			$user = (int) $row['user_id'] > 0 && function_exists( 'get_userdata' ) ? get_userdata( (int) $row['user_id'] ) : null;
			$row['user_login']   = is_object( $user ) && isset( $user->user_login ) ? (string) $user->user_login : '';
			$row['display_name'] = is_object( $user ) && isset( $user->display_name ) ? (string) $user->display_name : '';
			$items[] = $row;
		}

		return rest_ensure_response( [ 'items' => $items, 'total' => count( $items ) ] );
	}

	/**
	 * POST /principals/escalations/(?P<id>\d+)/resolve — mark resolved.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|WP_Error
	 */
	public function resolve_escalation( $request ) {
		$id      = (int) $request->get_param( 'id' );
		$result  = $this->escalations->resolve( $id, $this->current_user_id(), (string) $request->get_param( 'note' ) );
		if ( empty( $result['ok'] ) ) {
			return new WP_Error( 'sma_principal_escalation', 'The escalation could not be resolved.', [ 'status' => 404 ] );
		}

		if ( class_exists( '\SMA\Core\Audit\AdminAudit' ) ) {
			try {
				\SMA\Core\Audit\AdminAudit::record( 'escalation.resolved', 'principal_escalation', $id, [], 0, $this->current_user_id() );
			} catch ( \Throwable $error ) {
				unset( $error );
			}
		}

		return rest_ensure_response( [ 'resolved' => true, 'id' => $id ] );
	}

	/* --------------------------------------------------------------------
	 * Helpers
	 * ------------------------------------------------------------------ */

	/**
	 * @param string $key
	 * @return Principal|WP_Error
	 */
	private function authorized_principal( $key ) {
		$decision = $this->access->authorize( $this->current_user_id(), $key );
		if ( empty( $decision['ok'] ) || ! ( $decision['principal'] ?? null ) instanceof Principal ) {
			return $this->error_for_reason( (string) $decision['reason'], 'This Principal context is not available.' );
		}

		return $decision['principal'];
	}

	/**
	 * @param Principal $principal
	 * @return array<string, mixed>
	 */
	private function present( Principal $principal ) {
		return [
			'key'            => $principal->key(),
			'mode'           => $principal->isSingleVendor() ? 'single' : 'multivendor',
			'type'           => $principal->type(),
			'status'         => $principal->status(),
			'label'          => $principal->label(),
			'provider'       => $principal->provider(),
			'provider_state' => $principal->providerState(),
			'available'      => $principal->isValidForAccess(),
			'operations'     => $this->access->operationsFor( $principal ),
		];
	}

	/**
	 * P0 records that currently have ZERO associations — the only ones an
	 * explicit claim may take. Never includes provider Principals.
	 *
	 * @param int $userId
	 * @return array<int, array<string, mixed>>
	 */
	private function claimable( $userId ) {
		unset( $userId );
		$out = [];
		foreach ( $this->repository->activeSingleVendors( $this->site_id() ) as $principal ) {
			if ( 0 === $this->repository->activeAssociationCount( $principal->id() ) ) {
				$out[] = [
					'key'   => $principal->key(),
					'label' => $principal->label(),
				];
			}
		}

		return $out;
	}

	/**
	 * @param string $reason
	 * @param string $message
	 * @return WP_Error
	 */
	private function error_for_reason( $reason, $message ) {
		$status = 403;
		switch ( (string) $reason ) {
			case PrincipalAccessService::REASON_INVALID_INPUT:
			case PrincipalAccessService::REASON_TARGET_NOT_ADMIN:
				$status = 400;
				break;
			case PrincipalAccessService::REASON_NO_PRINCIPAL:
				$status = 404;
				break;
			case PrincipalAccessService::REASON_ALREADY_CLAIMED:
			case PrincipalAccessService::REASON_PRINCIPAL_INACTIVE:
			case PrincipalAccessService::REASON_PROVIDER_INVALID:
			case PrincipalAccessService::REASON_PROVIDER_UNAVAILABLE:
				$status = 409;
				break;
			default:
				$status = 403;
				break;
		}

		return new WP_Error( 'sma_principal_' . ( '' !== (string) $reason ? (string) $reason : 'denied' ), $message, [ 'status' => $status ] );
	}

	/**
	 * @return int
	 */
	private function current_user_id() {
		return function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0;
	}

	/**
	 * @return int
	 */
	private function site_id() {
		$siteId = function_exists( 'get_current_blog_id' ) ? (int) get_current_blog_id() : 1;

		return $siteId > 0 ? $siteId : 1;
	}
}
