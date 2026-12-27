<?php
/**
 * Portal notification controller (Phase 8.5 route; Phase 9 durable model).
 *
 * Preserves the accepted route `GET /portal/notifications` in the existing
 * `sma-commercial/v1` namespace while replacing the Phase 8.5 unavailable
 * projection with the authorized durable read model (§17.3). Participant
 * mutations (read, mark-all, interactive actions, own preferences) are
 * additive routes on the same controller so the accepted Phase 8.2/8.3
 * six-route pin on PortalRestController stays untouched.
 *
 * Pipeline on EVERY request:
 *
 *   transport (authenticated) -> portal identity (Representative | Marketer)
 *     -> Principal reference (accepted resolver) -> persisted durable
 *     Principal -> Principal-scoped read/mutation.
 *
 * A guest receives 401; an authenticated caller without a portal identity
 * (Administrator, Vendor, plain user) receives 403. A Principal ref that does
 * not map to a persisted active Principal fails closed.
 *
 * @package SMA\Portal
 */

namespace SMA\Portal;

use WP_Error;
use WP_REST_Server;
use SMA\Core\Access\AccessManager;
use SMA\Commercial\Shared\CommercialGateway;
use SMA\Core\Notifications\Durable\NotificationService;
use SMA\Core\Principal\Principal;
use SMA\Core\Principal\PrincipalLifecycleService;
use SMA\Core\Principal\PrincipalRepositoryInterface;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class PortalNotificationController {

	const NAMESPACE_COMMERCIAL = 'sma-commercial/v1';

	const ERR_FORBIDDEN = 'sma_portal_forbidden';

	/** @var CommercialGateway */
	private $gateway;

	/** @var PortalIdentityResolver */
	private $identities;

	/** @var PrincipalResolver */
	private $principals;

	/** @var PrincipalRepositoryInterface */
	private $repository;

	/** @var NotificationService */
	private $notifications;

	/**
	 * @param CommercialGateway|null            $gateway
	 * @param object|callable|null              $logger
	 * @param ProviderAdapterInterface|null     $adapter
	 * @param PrincipalRepositoryInterface|null $repository
	 * @param PrincipalLifecycleService|null    $lifecycle
	 * @param NotificationService|null          $notifications
	 */
	public function __construct(
		$gateway = null,
		$logger = null,
		ProviderAdapterInterface $adapter = null,
		PrincipalRepositoryInterface $repository = null,
		PrincipalLifecycleService $lifecycle = null,
		NotificationService $notifications = null
	) {
		$this->gateway    = $gateway instanceof CommercialGateway ? $gateway : new CommercialGateway();
		$this->identities = new PortalIdentityResolver( $this->gateway );
		$this->repository = $repository instanceof PrincipalRepositoryInterface
			? $repository
			: new \SMA\Core\Principal\WpPrincipalRepository();
		$this->principals = new PrincipalResolver(
			$this->gateway,
			$adapter instanceof ProviderAdapterInterface ? $adapter : new DokanProviderAdapter(),
			$logger,
			$this->repository,
			$lifecycle
		);
		$this->notifications = $notifications instanceof NotificationService
			? $notifications
			: new NotificationService( null, $this->repository );
	}

	/**
	 * @return void
	 */
	public function register_routes() {
		register_rest_route(
			self::NAMESPACE_COMMERCIAL,
			'/portal/notifications',
			[
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => [ $this, 'notifications' ],
				'permission_callback' => [ $this, 'require_participant' ],
				'args'                => [
					'page'        => [ 'type' => 'integer', 'default' => 1, 'minimum' => 1, 'sanitize_callback' => 'absint' ],
					'per_page'    => [ 'type' => 'integer', 'default' => 50, 'minimum' => 1, 'maximum' => 200, 'sanitize_callback' => 'absint' ],
					'unread_only' => [ 'type' => 'boolean', 'default' => false ],
					'category_key'=> [ 'type' => 'string', 'default' => '', 'sanitize_callback' => 'sanitize_text_field' ],
					'search'      => [ 'type' => 'string', 'default' => '', 'sanitize_callback' => 'sanitize_text_field' ],
				],
			]
		);

		register_rest_route(
			self::NAMESPACE_COMMERCIAL,
			'/portal/notifications/(?P<id>\d+)/read',
			[
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'mark_read' ],
				'permission_callback' => [ $this, 'require_participant' ],
				'args'                => [ 'id' => [ 'type' => 'integer', 'required' => true, 'sanitize_callback' => 'absint' ] ],
			]
		);

		register_rest_route(
			self::NAMESPACE_COMMERCIAL,
			'/portal/notifications/read-all',
			[
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'mark_all_read' ],
				'permission_callback' => [ $this, 'require_participant' ],
				'args'                => [],
			]
		);

		register_rest_route(
			self::NAMESPACE_COMMERCIAL,
			'/portal/notifications/(?P<id>\d+)/actions/(?P<action>[a-z0-9_.\-]+)',
			[
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'execute_action' ],
				'permission_callback' => [ $this, 'require_participant' ],
				'args'                => [
					'id'     => [ 'type' => 'integer', 'required' => true, 'sanitize_callback' => 'absint' ],
					'action' => [ 'type' => 'string', 'required' => true, 'sanitize_callback' => 'sanitize_text_field' ],
				],
			]
		);

		register_rest_route(
			self::NAMESPACE_COMMERCIAL,
			'/portal/notifications/preferences',
			[
				[
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => [ $this, 'get_preferences' ],
					'permission_callback' => [ $this, 'require_participant' ],
					'args'                => [],
				],
				[
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => [ $this, 'update_preferences' ],
					'permission_callback' => [ $this, 'require_participant' ],
					'args'                => [
						'preference' => [ 'type' => 'object', 'required' => true ],
					],
				],
			]
		);
	}

	/**
	 * Transport gate: any authenticated WordPress identity. Identity and
	 * Principal are decided inside each callback.
	 *
	 * @return bool|WP_Error
	 */
	public function require_participant() {
		$access = new AccessManager();
		if ( $access->isAuthenticated() ) {
			return true;
		}

		return $this->error( 401, 'unauthenticated' );
	}

	/**
	 * Authorized durable participant inbox.
	 *
	 * @param \WP_REST_Request $request
	 * @return \WP_REST_Response|WP_Error
	 */
	public function notifications( $request ) {
		$guard = $this->guard();
		if ( $guard instanceof WP_Error ) {
			return $guard;
		}
		$filters = [
			'page'        => max( 1, (int) ( $request->get_param( 'page' ) ?? 1 ) ),
			'per_page'    => max( 1, min( 200, (int) ( $request->get_param( 'per_page' ) ?? 50 ) ) ),
			'unread_only' => ! empty( $request->get_param( 'unread_only' ) ),
		];
		foreach ( [ 'category_key', 'search' ] as $field ) {
			$value = $request->get_param( $field );
			if ( is_string( $value ) && '' !== $value ) {
				$filters[ $field ] = $value;
			}
		}
		$result = $this->notifications->participantNotifications(
			$guard['principal_id'],
			$guard['user_id'],
			$guard['audiences'],
			$filters
		);
		if ( null === $result ) {
			return $this->error( 403, 'not_authorized' );
		}

		return rest_ensure_response(
			array_merge(
				[
					'status'    => 'available',
					'read_only' => false,
					'total'     => count( $result['items'] ),
				],
				$result
			)
		);
	}

	/**
	 * @param \WP_REST_Request $request
	 * @return \WP_REST_Response|WP_Error
	 */
	public function mark_read( $request ) {
		$guard = $this->guard();
		if ( $guard instanceof WP_Error ) {
			return $guard;
		}
		$ok = $this->notifications->markRead(
			$guard['principal_id'],
			$guard['user_id'],
			$guard['audiences'],
			(int) $request->get_param( 'id' )
		);
		if ( ! $ok ) {
			return $this->error( 404, 'not_found' );
		}

		return rest_ensure_response( [ 'read' => true, 'notification_id' => (int) $request->get_param( 'id' ) ] );
	}

	/**
	 * @param \WP_REST_Request $request
	 * @return \WP_REST_Response|WP_Error
	 */
	public function mark_all_read( $request ) {
		unset( $request );
		$guard = $this->guard();
		if ( $guard instanceof WP_Error ) {
			return $guard;
		}
		$marked = $this->notifications->markAllRead(
			$guard['principal_id'],
			$guard['user_id'],
			$guard['audiences']
		);

		return rest_ensure_response( [ 'marked' => (int) $marked ] );
	}

	/**
	 * @param \WP_REST_Request $request
	 * @return \WP_REST_Response|WP_Error
	 */
	public function execute_action( $request ) {
		$guard = $this->guard();
		if ( $guard instanceof WP_Error ) {
			return $guard;
		}
		$result = $this->notifications->executeAction(
			$guard['principal_id'],
			$guard['user_id'],
			$guard['audiences'],
			(int) $request->get_param( 'id' ),
			(string) $request->get_param( 'action' ),
			(string) ( $request->get_param( 'idempotency_key' ) ?? '' )
		);
		if ( null === $result ) {
			return $this->error( 404, 'not_found' );
		}
		if ( empty( $result['ok'] ) && in_array( (string) ( $result['reason'] ?? '' ), [ 'denied', 'handler_denied' ], true ) ) {
			return $this->error( 403, (string) $result['reason'] );
		}

		return rest_ensure_response( $result );
	}

	/**
	 * @param \WP_REST_Request $request
	 * @return \WP_REST_Response|WP_Error
	 */
	public function get_preferences( $request ) {
		unset( $request );
		$guard = $this->guard();
		if ( $guard instanceof WP_Error ) {
			return $guard;
		}
		$store = $this->notifications->store();

		return rest_ensure_response(
			[
				'preferences' => $store->preferences( 'user', $guard['principal_id'], $guard['user_id'] ),
				'channels'    => $store->getSetting( 'channels', [] ),
			]
		);
	}

	/**
	 * @param \WP_REST_Request $request
	 * @return \WP_REST_Response|WP_Error
	 */
	public function update_preferences( $request ) {
		$guard = $this->guard();
		if ( $guard instanceof WP_Error ) {
			return $guard;
		}
		$preference = $request->get_param( 'preference' );
		$preference = is_array( $preference ) ? $preference : [];
		$this->notifications->setParticipantValidator(
			static function ( $validatedUserId, $validatedPrincipalId ) use ( $guard ) {
				return (int) $validatedUserId === $guard['user_id'] && (int) $validatedPrincipalId === $guard['principal_id'];
			}
		);
		$saved      = $this->notifications->updatePreferences(
			$guard['user_id'],
			$guard['principal_id'],
			'user',
			$preference
		);
		if ( ! $saved ) {
			return $this->error( 400, 'preference_refused' );
		}

		return rest_ensure_response( [ 'saved' => true ] );
	}

	/**
	 * Per-request pipeline and durable Principal mapping.
	 *
	 * @return array{user_id: int, principal_id: int, audiences: string[], identity: array<string, mixed>}|WP_Error
	 */
	private function guard() {
		$userId = (int) $this->gateway->currentUserId();
		if ( $userId < 1 ) {
			return $this->error( 401, 'unauthenticated' );
		}

		$identity = $this->identities->resolve( $userId );
		if ( null === $identity ) {
			return $this->error( 403, 'no_identity' );
		}

		$resolved = $this->principals->resolve( $identity, $userId );
		if ( empty( $resolved['ok'] ) || ! ( $resolved['principal'] ?? null ) instanceof PrincipalRef ) {
			return $this->error( 403, (string) ( $resolved['reason'] ?? 'no_principal' ) );
		}

		/** @var PrincipalRef $ref */
		$ref       = $resolved['principal'];
		$principal = $this->repository->findByKey( $ref->key() );
		if ( ! $principal instanceof Principal || ! $principal->isActive() ) {
			return $this->error( 403, 'no_principal' );
		}

		$role      = (string) ( $identity['role'] ?? '' );
		$audiences = [];
		if ( PortalIdentityResolver::ROLE_REPRESENTATIVE === $role ) {
			$audiences = [ 'representative' ];
		} elseif ( PortalIdentityResolver::ROLE_MARKETER === $role ) {
			$audiences = [ 'marketer' ];
		} elseif ( PortalIdentityResolver::ROLE_AFFILIATE === $role ) {
			$audiences = [ 'affiliate' ];
		}
		if ( empty( $audiences ) ) {
			return $this->error( 403, 'no_identity' );
		}

		return [
			'user_id'      => $userId,
			'principal_id' => $principal->id(),
			'audiences'    => $audiences,
			'identity'     => $identity,
		];
	}

	/**
	 * @param int    $status
	 * @param string $reason Closed diagnostic code (no record content).
	 * @return WP_Error
	 */
	private function error( $status, $reason ) {
		$message = 401 === (int) $status
			? 'You must be logged in.'
			: ( 404 === (int) $status ? 'Notification not found.' : 'You are not allowed to access this data.' );

		return new WP_Error(
			self::ERR_FORBIDDEN,
			$message,
			[
				'status' => (int) $status,
				'reason' => (string) $reason,
			]
		);
	}
}
