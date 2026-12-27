<?php
/**
 * Vendor notification inbox (P9-PO-23; §17.2).
 *
 * Dokan is optional and presentation-only. When Dokan is available and
 * operational the inbox is hosted by the Dokan dashboard; otherwise Synergy
 * provides an independent Vendor panel. BOTH surfaces call this same
 * Principal-scoped authorization service, so provider presence is never a
 * security boundary.
 *
 * Routes (existing `sma-commercial/v1` namespace):
 *   GET  /vendor/notifications
 *   POST /vendor/notifications/(?P<id>\d+)/read
 *   POST /vendor/notifications/read-all
 *   POST /vendor/notifications/(?P<id>\d+)/actions/(?P<action>[a-z0-9_.\-]+)
 *   GET  /vendor/notifications/preferences
 *   POST /vendor/notifications/preferences
 *
 * @package SMA\Portal
 */

namespace SMA\Portal;

use WP_Error;
use WP_REST_Server;
use SMA\Commercial\Shared\CommercialGateway;
use SMA\Core\Access\AccessManager;
use SMA\Core\Notifications\Durable\NotificationService;
use SMA\Core\Notifications\Durable\VendorSurfaceResolver;
use SMA\Core\Principal\Principal;
use SMA\Core\Principal\PrincipalLifecycleService;
use SMA\Core\Principal\PrincipalRepositoryInterface;
use SMA\Core\Principal\WpPrincipalRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class VendorNotificationController {

	const NAMESPACE_COMMERCIAL = 'sma-commercial/v1';
	const ERR_FORBIDDEN        = 'sma_portal_forbidden';

	/** @var CommercialGateway */
	private $gateway;

	/** @var ProviderAdapterInterface */
	private $adapter;

	/** @var PrincipalRepositoryInterface */
	private $repository;

	/** @var PrincipalLifecycleService */
	private $lifecycle;

	/** @var NotificationService */
	private $notifications;

	/** @var VendorSurfaceResolver */
	private $surface;

	/**
	 * @param CommercialGateway|null            $gateway
	 * @param ProviderAdapterInterface|null     $adapter
	 * @param PrincipalRepositoryInterface|null $repository
	 * @param PrincipalLifecycleService|null    $lifecycle
	 * @param NotificationService|null          $notifications
	 */
	public function __construct(
		$gateway = null,
		ProviderAdapterInterface $adapter = null,
		PrincipalRepositoryInterface $repository = null,
		PrincipalLifecycleService $lifecycle = null,
		NotificationService $notifications = null
	) {
		$this->gateway    = $gateway instanceof CommercialGateway ? $gateway : new CommercialGateway();
		$this->adapter    = $adapter instanceof ProviderAdapterInterface ? $adapter : new DokanProviderAdapter();
		$this->repository = $repository instanceof PrincipalRepositoryInterface ? $repository : new WpPrincipalRepository();
		$this->lifecycle  = $lifecycle instanceof PrincipalLifecycleService
			? $lifecycle
			: new PrincipalLifecycleService( $this->repository, $this->adapter );
		$this->notifications = $notifications instanceof NotificationService
			? $notifications
			: new NotificationService( null, $this->repository );
		$this->surface = new VendorSurfaceResolver( $this->adapter );
	}

	/**
	 * @return void
	 */
	public function register_routes() {
		register_rest_route(
			self::NAMESPACE_COMMERCIAL,
			'/vendor/notifications',
			[
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => [ $this, 'notifications' ],
				'permission_callback' => [ $this, 'require_participant' ],
				'args'                => [
					'page'         => [ 'type' => 'integer', 'default' => 1, 'minimum' => 1, 'sanitize_callback' => 'absint' ],
					'per_page'     => [ 'type' => 'integer', 'default' => 50, 'minimum' => 1, 'maximum' => 200, 'sanitize_callback' => 'absint' ],
					'unread_only'  => [ 'type' => 'boolean', 'default' => false ],
					'category_key' => [ 'type' => 'string', 'default' => '', 'sanitize_callback' => 'sanitize_text_field' ],
					'search'       => [ 'type' => 'string', 'default' => '', 'sanitize_callback' => 'sanitize_text_field' ],
				],
			]
		);

		register_rest_route(
			self::NAMESPACE_COMMERCIAL,
			'/vendor/notifications/(?P<id>\d+)/read',
			[
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'mark_read' ],
				'permission_callback' => [ $this, 'require_participant' ],
				'args'                => [ 'id' => [ 'type' => 'integer', 'required' => true, 'sanitize_callback' => 'absint' ] ],
			]
		);

		register_rest_route(
			self::NAMESPACE_COMMERCIAL,
			'/vendor/notifications/read-all',
			[
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'mark_all_read' ],
				'permission_callback' => [ $this, 'require_participant' ],
				'args'                => [],
			]
		);

		register_rest_route(
			self::NAMESPACE_COMMERCIAL,
			'/vendor/notifications/(?P<id>\d+)/actions/(?P<action>[a-z0-9_.\-]+)',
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
			'/vendor/notifications/preferences',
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
					'args'                => [ 'preference' => [ 'type' => 'object', 'required' => true ] ],
				],
			]
		);
	}

	/**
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
			[ 'vendor' ],
			$filters
		);
		if ( null === $result ) {
			return $this->error( 403, 'not_authorized' );
		}

		return rest_ensure_response(
			array_merge(
				[
					'status'  => 'available',
					'surface' => $this->surface->surface(),
					'total'   => count( $result['items'] ),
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
		$ok = $this->notifications->markRead( $guard['principal_id'], $guard['user_id'], [ 'vendor' ], (int) $request->get_param( 'id' ) );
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

		return rest_ensure_response( [ 'marked' => (int) $this->notifications->markAllRead( $guard['principal_id'], $guard['user_id'], [ 'vendor' ] ) ] );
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
			[ 'vendor' ],
			(int) $request->get_param( 'id' ),
			(string) $request->get_param( 'action' ),
			(string) ( $request->get_param( 'idempotency_key' ) ?? '' )
		);
		if ( null === $result ) {
			return $this->error( 404, 'not_found' );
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
				'surface'     => $this->surface->surface(),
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
		if ( ! $this->notifications->updatePreferences( $guard['user_id'], $guard['principal_id'], 'user', $preference ) ) {
			return $this->error( 400, 'preference_refused' );
		}

		return rest_ensure_response( [ 'saved' => true ] );
	}

	/**
	 * Resolve the vendor's Principal for the CURRENT request.
	 *
	 * Dokan present: provider-validated vendor Principal (idempotent, closed
	 * on invalid identity). Dokan absent: the ONE active single-vendor
	 * Principal; vendor role membership is still re-checked from WordPress.
	 *
	 * @return array{user_id: int, principal_id: int, surface: string}|WP_Error
	 */
	private function guard() {
		$userId = (int) $this->gateway->currentUserId();
		if ( $userId < 1 ) {
			return $this->error( 401, 'unauthenticated' );
		}

		$dokan = $this->surface->dokanActive();
		if ( $dokan ) {
			$vendorId = (int) $this->surface->vendorIdForUser( $userId );
			if ( $vendorId < 1 ) {
				return $this->error( 403, 'invalid_vendor' );
			}
			$result = $this->lifecycle->ensureProviderVendor(
				(string) $this->adapter->id(),
				$vendorId,
				'',
				0,
				$userId
			);
			if ( empty( $result['ok'] ) || ! ( $result['principal'] ?? null ) instanceof Principal ) {
				return $this->error( 403, (string) ( $result['reason'] ?? 'invalid_vendor' ) );
			}
			$principal = $result['principal'];
		} else {
			if ( ! $this->hasVendorRole( $userId ) ) {
				return $this->error( 403, 'no_identity' );
			}
			$siteId = function_exists( 'get_current_blog_id' ) ? (int) get_current_blog_id() : 1;
			$siteId = $siteId > 0 ? $siteId : 1;
			$active = $this->repository->activeSingleVendors( $siteId );
			if ( 1 !== count( $active ) || ! $active[0] instanceof Principal ) {
				return $this->error( 403, 'no_principal' );
			}
			$principal = $active[0];
		}

		if ( ! $principal->isActive() ) {
			return $this->error( 403, 'no_principal' );
		}

		return [
			'user_id'      => $userId,
			'principal_id' => $principal->id(),
			'surface'      => $dokan ? VendorSurfaceResolver::SURFACE_DOKAN : VendorSurfaceResolver::SURFACE_SYNERGY,
		];
	}

	/**
	 * @param int $userId
	 * @return bool
	 */
	private function hasVendorRole( $userId ) {
		if ( ! function_exists( 'get_userdata' ) ) {
			return false;
		}
		$user = get_userdata( (int) $userId );
		if ( ! $user || empty( $user->roles ) ) {
			return false;
		}

		return ! empty( array_intersect( (array) $user->roles, [ 'vendor', 'seller', 'shop_manager' ] ) );
	}

	/**
	 * @param int    $status
	 * @param string $reason
	 * @return WP_Error
	 */
	private function error( $status, $reason ) {
		$message = 401 === (int) $status
			? 'You must be logged in.'
			: ( 404 === (int) $status ? 'Notification not found.' : 'You are not allowed to access this data.' );

		return new WP_Error(
			self::ERR_FORBIDDEN,
			$message,
			[ 'status' => (int) $status, 'reason' => (string) $reason ]
		);
	}
}
