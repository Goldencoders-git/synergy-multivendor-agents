<?php
/**
 * Notification administration REST API (P9-PO-11; ER-01; §17.1).
 *
 * Routes (namespace `sma-admin/v1`, registered from inside the existing
 * AdminRestApi::register_routes() callback so no new rest_api_init hook):
 *
 *   GET  /notifications
 *   GET  /notifications/(?P<id>\d+)
 *   POST /notifications/(?P<id>\d+)/read-diagnostics (audit verify helper)
 *   POST /notifications/deliveries/(?P<id>\d+)/retry
 *   GET  /notifications/config
 *   POST /notifications/config
 *   GET  /notifications/preferences
 *   POST /notifications/preferences
 *   GET  /notifications/analytics
 *   GET  /notifications/analytics/export
 *   GET  /notifications/audit
 *   GET  /notifications/audit/verify
 *   POST /notifications/bulk/preview
 *   POST /notifications/bulk
 *   POST /notifications/bulk/(?P<id>\d+)/execute
 *
 * `manage_options` is the transport gate only. Every callback re-resolves
 * the selected Principal from the `principal` value and requires an explicit
 * association (P9-OWN-11/P9-SEC-03); possession of an id is never enough.
 *
 * @package SMA\AdminApp
 */

namespace SMA\AdminApp;

use WP_Error;
use WP_REST_Server;
use SMA\Core\Access\AccessManager;
use SMA\Core\Notifications\Durable\AnalyticsService;
use SMA\Core\Notifications\Durable\BulkCampaignService;
use SMA\Core\Notifications\Durable\NotificationRuntime;
use SMA\Core\Notifications\Durable\NotificationService;
use SMA\Core\Principal\Principal;
use SMA\Core\Principal\PrincipalRepositoryInterface;
use SMA\Core\Principal\WpPrincipalRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class NotificationAdminApi {

	const NAMESPACE_V1 = AdminRestApi::NAMESPACE_V1;

	/** @var NotificationService */
	private $service;

	/** @var BulkCampaignService */
	private $bulk;

	/** @var AnalyticsService */
	private $analytics;

	/** @var PrincipalRepositoryInterface */
	private $repository;

	/**
	 * @param NotificationService|null          $service
	 * @param PrincipalRepositoryInterface|null $repository
	 */
	public function __construct(
		NotificationService $service = null,
		PrincipalRepositoryInterface $repository = null
	) {
		$this->repository = $repository instanceof PrincipalRepositoryInterface
			? $repository
			: new WpPrincipalRepository();
		$this->service = $service instanceof NotificationService
			? $service
			: NotificationRuntime::service( null, $this->repository );
		$this->bulk      = NotificationRuntime::bulk( $this->service, $this->repository );
		$this->analytics = new AnalyticsService(
			$this->service->store(),
			$this->service->authorizer(),
			$this->service->auditTrail()
		);
	}

	/**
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
			'/notifications',
			[
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => [ $this, 'list_notifications' ],
				'permission_callback' => [ $this, 'require_admin' ],
				'args'                => array_merge( [ 'principal' => $principal_arg ], $this->filter_args() ),
			]
		);

		register_rest_route(
			self::NAMESPACE_V1,
			'/notifications/(?P<id>\d+)',
			[
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => [ $this, 'get_notification' ],
				'permission_callback' => [ $this, 'require_admin' ],
				'args'                => [
					'principal' => $principal_arg,
					'id'        => $this->id_arg(),
				],
			]
		);

		register_rest_route(
			self::NAMESPACE_V1,
			'/notifications/deliveries/(?P<id>\d+)/retry',
			[
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'retry_delivery' ],
				'permission_callback' => [ $this, 'require_admin' ],
				'args'                => [
					'principal' => $principal_arg,
					'id'        => $this->id_arg(),
				],
			]
		);

		register_rest_route(
			self::NAMESPACE_V1,
			'/notifications/config',
			[
				[
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => [ $this, 'get_configuration' ],
					'permission_callback' => [ $this, 'require_admin' ],
					'args'                => [ 'principal' => $principal_arg ],
				],
				[
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => [ $this, 'update_configuration' ],
					'permission_callback' => [ $this, 'require_admin' ],
					'args'                => [
						'principal' => $principal_arg,
						'type'      => [
							'type'              => 'string',
							'required'          => true,
							'sanitize_callback' => 'sanitize_text_field',
						],
						'payload'   => [
							'type'     => 'object',
							'required' => true,
						],
					],
				],
			]
		);

		register_rest_route(
			self::NAMESPACE_V1,
			'/notifications/preferences',
			[
				[
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => [ $this, 'get_preferences' ],
					'permission_callback' => [ $this, 'require_admin' ],
					'args'                => [ 'principal' => $principal_arg ],
				],
				[
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => [ $this, 'update_preferences' ],
					'permission_callback' => [ $this, 'require_admin' ],
					'args'                => [
						'principal' => $principal_arg,
						'scope'     => [
							'type'    => 'string',
							'default' => 'admin',
							'enum'    => [ 'admin', 'user' ],
						],
						'preference' => [
							'type'     => 'object',
							'required' => true,
						],
					],
				],
			]
		);

		register_rest_route(
			self::NAMESPACE_V1,
			'/notifications/analytics',
			[
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => [ $this, 'analytics' ],
				'permission_callback' => [ $this, 'require_admin' ],
				'args'                => array_merge( [ 'principal' => $principal_arg ], $this->filter_args() ),
			]
		);

		register_rest_route(
			self::NAMESPACE_V1,
			'/notifications/analytics/export',
			[
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => [ $this, 'export' ],
				'permission_callback' => [ $this, 'require_admin' ],
				'args'                => array_merge( [ 'principal' => $principal_arg ], $this->filter_args() ),
			]
		);

		register_rest_route(
			self::NAMESPACE_V1,
			'/notifications/audit',
			[
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => [ $this, 'audit' ],
				'permission_callback' => [ $this, 'require_admin' ],
				'args'                => array_merge(
					[
						'principal' => $principal_arg,
						'event_type' => [
							'type'              => 'string',
							'default'           => '',
							'sanitize_callback' => 'sanitize_text_field',
						],
					],
					$this->filter_args()
				),
			]
		);

		register_rest_route(
			self::NAMESPACE_V1,
			'/notifications/audit/verify',
			[
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => [ $this, 'verify_audit' ],
				'permission_callback' => [ $this, 'require_admin' ],
				'args'                => [ 'principal' => $principal_arg ],
			]
		);

		register_rest_route(
			self::NAMESPACE_V1,
			'/notifications/bulk/preview',
			[
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'bulk_preview' ],
				'permission_callback' => [ $this, 'require_admin' ],
				'args'                => [
					'principal'  => $principal_arg,
					'definition' => [
						'type'     => 'object',
						'required' => true,
					],
				],
			]
		);

		register_rest_route(
			self::NAMESPACE_V1,
			'/notifications/bulk',
			[
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'bulk_create' ],
				'permission_callback' => [ $this, 'require_admin' ],
				'args'                => [
					'principal'  => $principal_arg,
					'definition' => [
						'type'     => 'object',
						'required' => true,
					],
				],
			]
		);

		register_rest_route(
			self::NAMESPACE_V1,
			'/notifications/bulk/(?P<id>\d+)/execute',
			[
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'bulk_execute' ],
				'permission_callback' => [ $this, 'require_admin' ],
				'args'                => [
					'principal' => $principal_arg,
					'id'        => $this->id_arg(),
				],
			]
		);
	}

	/* --------------------------------------------------------------------
	 * Permission / validation
	 * ------------------------------------------------------------------ */

	/**
	 * Transport gate only; Principal access is decided per callback.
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
	 * @param \WP_REST_Request $request
	 * @return \WP_REST_Response|WP_Error
	 */
	public function list_notifications( $request ) {
		$guard = $this->guard( $request );
		if ( $guard instanceof WP_Error ) {
			return $guard;
		}
		$result = $this->service->adminNotifications( $guard['user_id'], $guard['principal_id'], $this->filters( $request ) );
		if ( null === $result ) {
			return $this->denied();
		}

		return rest_ensure_response( $result );
	}

	/**
	 * @param \WP_REST_Request $request
	 * @return \WP_REST_Response|WP_Error
	 */
	public function get_notification( $request ) {
		$guard = $this->guard( $request );
		if ( $guard instanceof WP_Error ) {
			return $guard;
		}
		$result = $this->service->adminNotification( $guard['user_id'], $guard['principal_id'], (int) $request->get_param( 'id' ) );
		if ( null === $result ) {
			return $this->not_found();
		}

		return rest_ensure_response( $result );
	}

	/**
	 * @param \WP_REST_Request $request
	 * @return \WP_REST_Response|WP_Error
	 */
	public function retry_delivery( $request ) {
		$guard = $this->guard( $request );
		if ( $guard instanceof WP_Error ) {
			return $guard;
		}
		$delivery = $this->service->store()->delivery( (int) $request->get_param( 'id' ) );
		if ( null === $delivery ) {
			return $this->not_found();
		}
		$notification = $this->service->store()->notification( (int) $delivery['notification_id'] );
		if ( null === $notification || (int) $notification['principal_id'] !== $guard['principal_id'] ) {
			return $this->not_found();
		}
		if ( ! $this->service->authorizer()->adminAuthorized( $guard['user_id'], $guard['principal_id'], (string) $notification['category_key'] ) ) {
			return $this->denied();
		}
		if ( ! $this->service->retryDelivery( (int) $delivery['id'] ) ) {
			return new WP_Error(
				'sma_notification_retry_refused',
				'This delivery cannot be retried.',
				[ 'status' => 409, 'reason' => 'not_retryable' ]
			);
		}

		return rest_ensure_response( [ 'retried' => true, 'delivery_id' => (int) $delivery['id'] ] );
	}

	/**
	 * @param \WP_REST_Request $request
	 * @return \WP_REST_Response|WP_Error
	 */
	public function get_configuration( $request ) {
		$guard = $this->guard( $request );
		if ( $guard instanceof WP_Error ) {
			return $guard;
		}
		$config = $this->service->configuration( $guard['user_id'], $guard['principal_id'] );
		if ( null === $config ) {
			return $this->denied();
		}

		return rest_ensure_response( $config );
	}

	/**
	 * @param \WP_REST_Request $request
	 * @return \WP_REST_Response|WP_Error
	 */
	public function update_configuration( $request ) {
		$guard = $this->guard( $request );
		if ( $guard instanceof WP_Error ) {
			return $guard;
		}
		$payload = $request->get_param( 'payload' );
		$payload = is_array( $payload ) ? $payload : [];
		$saved   = $this->service->updateConfiguration(
			$guard['user_id'],
			$guard['principal_id'],
			(string) $request->get_param( 'type' ),
			$payload
		);
		if ( ! $saved ) {
			return new WP_Error(
				'sma_notification_config_refused',
				'The configuration change was refused.',
				[ 'status' => 400, 'reason' => 'invalid_or_denied' ]
			);
		}

		return rest_ensure_response( [ 'saved' => true ] );
	}

	/**
	 * @param \WP_REST_Request $request
	 * @return \WP_REST_Response|WP_Error
	 */
	public function get_preferences( $request ) {
		$guard = $this->guard( $request );
		if ( $guard instanceof WP_Error ) {
			return $guard;
		}
		$config = $this->service->configuration( $guard['user_id'], $guard['principal_id'] );
		if ( null === $config ) {
			return $this->denied();
		}

		return rest_ensure_response( [ 'preferences' => $config['preferences'], 'access' => $config['access'] ] );
	}

	/**
	 * @param \WP_REST_Request $request
	 * @return \WP_REST_Response|WP_Error
	 */
	public function update_preferences( $request ) {
		$guard = $this->guard( $request );
		if ( $guard instanceof WP_Error ) {
			return $guard;
		}
		$preference = $request->get_param( 'preference' );
		$preference = is_array( $preference ) ? $preference : [];
		$saved      = $this->service->updatePreferences(
			$guard['user_id'],
			$guard['principal_id'],
			(string) $request->get_param( 'scope' ),
			$preference
		);
		if ( ! $saved ) {
			return new WP_Error(
				'sma_notification_preference_refused',
				'The preference change was refused.',
				[ 'status' => 400, 'reason' => 'invalid_or_denied' ]
			);
		}

		return rest_ensure_response( [ 'saved' => true ] );
	}

	/**
	 * @param \WP_REST_Request $request
	 * @return \WP_REST_Response|WP_Error
	 */
	public function analytics( $request ) {
		$guard = $this->guard( $request );
		if ( $guard instanceof WP_Error ) {
			return $guard;
		}
		$dashboard = $this->analytics->dashboard( $guard['user_id'], $guard['principal_id'], $this->filters( $request ) );
		if ( null === $dashboard ) {
			return $this->denied();
		}

		return rest_ensure_response( $dashboard );
	}

	/**
	 * @param \WP_REST_Request $request
	 * @return \WP_REST_Response|WP_Error
	 */
	public function export( $request ) {
		$guard = $this->guard( $request );
		if ( $guard instanceof WP_Error ) {
			return $guard;
		}
		$csv = $this->analytics->exportCsv( $guard['user_id'], $guard['principal_id'], $this->filters( $request ) );
		if ( null === $csv ) {
			return $this->denied();
		}

		return rest_ensure_response(
			[
				'format'   => 'csv',
				'filename' => 'notifications-' . $guard['principal_id'] . '-' . gmdate( 'Ymd-His' ) . '.csv',
				'content'  => $csv,
			]
		);
	}

	/**
	 * @param \WP_REST_Request $request
	 * @return \WP_REST_Response|WP_Error
	 */
	public function audit( $request ) {
		$guard = $this->guard( $request );
		if ( $guard instanceof WP_Error ) {
			return $guard;
		}
		$filters                   = $this->filters( $request );
		$filters['principal_id']   = $guard['principal_id'];
		$filters['event_type']     = (string) $request->get_param( 'event_type' );
		$filters['per_page']       = max( 1, min( 200, (int) ( $filters['per_page'] ?? 50 ) ) );
		$filters['page']           = max( 1, (int) ( $filters['page'] ?? 1 ) );
		$records                   = $this->service->store()->auditRecords( $filters );
		$total                     = $this->service->store()->auditCount( $filters );

		return rest_ensure_response(
			[ 'items' => $records, 'total' => $total, 'page' => $filters['page'], 'per_page' => $filters['per_page'] ]
		);
	}

	/**
	 * @param \WP_REST_Request $request
	 * @return \WP_REST_Response|WP_Error
	 */
	public function verify_audit( $request ) {
		$guard = $this->guard( $request );
		if ( $guard instanceof WP_Error ) {
			return $guard;
		}

		return rest_ensure_response( $this->service->verifyAudit() );
	}

	/**
	 * @param \WP_REST_Request $request
	 * @return \WP_REST_Response|WP_Error
	 */
	public function bulk_preview( $request ) {
		$guard = $this->guard( $request );
		if ( $guard instanceof WP_Error ) {
			return $guard;
		}
		$definition = $request->get_param( 'definition' );
		$definition = is_array( $definition ) ? $definition : [];
		$result     = $this->bulk->preview( $guard['user_id'], $guard['principal_id'], $definition );
		if ( null === $result ) {
			return $this->denied();
		}

		return rest_ensure_response( $result );
	}

	/**
	 * @param \WP_REST_Request $request
	 * @return \WP_REST_Response|WP_Error
	 */
	public function bulk_create( $request ) {
		$guard = $this->guard( $request );
		if ( $guard instanceof WP_Error ) {
			return $guard;
		}
		$definition = $request->get_param( 'definition' );
		$definition = is_array( $definition ) ? $definition : [];
		$campaignId = $this->bulk->create( $guard['user_id'], $guard['principal_id'], $definition );
		if ( $campaignId < 1 ) {
			return new WP_Error(
				'sma_notification_bulk_refused',
				'The bulk campaign was refused.',
				[ 'status' => 400, 'reason' => 'invalid_definition' ]
			);
		}

		return rest_ensure_response( [ 'campaign_id' => $campaignId, 'status' => 'draft' ] );
	}

	/**
	 * @param \WP_REST_Request $request
	 * @return \WP_REST_Response|WP_Error
	 */
	public function bulk_execute( $request ) {
		$guard = $this->guard( $request );
		if ( $guard instanceof WP_Error ) {
			return $guard;
		}
		$result = $this->bulk->execute( $guard['user_id'], $guard['principal_id'], (int) $request->get_param( 'id' ) );
		if ( null === $result ) {
			return $this->denied();
		}

		return rest_ensure_response( $result );
	}

	/* --------------------------------------------------------------------
	 * Internals
	 * ------------------------------------------------------------------ */

	/**
	 * Re-resolve the Principal on THIS request and require an explicit
	 * association. A forged/foreign `principal` value never grants access.
	 *
	 * @param \WP_REST_Request $request
	 * @return array{user_id: int, principal_id: int, principal: Principal}|WP_Error
	 */
	private function guard( $request ) {
		$userId = (int) $this->current_user_id();
		if ( $userId < 1 ) {
			return new WP_Error( 'sma_admin_rest_forbidden', 'You must be logged in.', [ 'status' => 401 ] );
		}
		$key       = (string) $request->get_param( 'principal' );
		$principal = $this->repository->findByKey( $key );
		if ( ! $principal instanceof Principal || ! $principal->isActive() ) {
			return $this->denied();
		}
		if ( ! $this->service->authorizer()->adminAuthorized( $userId, $principal->id() ) ) {
			return $this->denied();
		}

		return [
			'user_id'      => $userId,
			'principal_id' => $principal->id(),
			'principal'    => $principal,
		];
	}

	/**
	 * @param \WP_REST_Request $request
	 * @return array<string, mixed>
	 */
	private function filters( $request ) {
		$out = [
			'page'     => max( 1, (int) ( $request->get_param( 'page' ) ?? 1 ) ),
			'per_page' => max( 1, min( 200, (int) ( $request->get_param( 'per_page' ) ?? 50 ) ) ),
		];
		foreach ( [ 'category_key', 'importance_key', 'impact_key', 'status', 'search', 'date_from', 'date_to' ] as $field ) {
			$value = $request->get_param( $field );
			if ( is_string( $value ) && '' !== $value ) {
				$out[ $field ] = $value;
			}
		}

		return $out;
	}

	/**
	 * @return array<string, mixed>
	 */
	private function filter_args() {
		return [
			'page'           => [
				'type'              => 'integer',
				'default'           => 1,
				'minimum'           => 1,
				'sanitize_callback' => 'absint',
			],
			'per_page'       => [
				'type'              => 'integer',
				'default'           => 50,
				'minimum'           => 1,
				'maximum'           => 200,
				'sanitize_callback' => 'absint',
			],
			'category_key'   => [
				'type'              => 'string',
				'default'           => '',
				'sanitize_callback' => 'sanitize_text_field',
			],
			'importance_key' => [
				'type'              => 'string',
				'default'           => '',
				'sanitize_callback' => 'sanitize_text_field',
			],
			'impact_key'     => [
				'type'              => 'string',
				'default'           => '',
				'sanitize_callback' => 'sanitize_text_field',
			],
			'status'         => [
				'type'              => 'string',
				'default'           => '',
				'sanitize_callback' => 'sanitize_text_field',
			],
			'search'         => [
				'type'              => 'string',
				'default'           => '',
				'sanitize_callback' => 'sanitize_text_field',
			],
			'date_from'      => [
				'type'              => 'string',
				'default'           => '',
				'sanitize_callback' => 'sanitize_text_field',
			],
			'date_to'        => [
				'type'              => 'string',
				'default'           => '',
				'sanitize_callback' => 'sanitize_text_field',
			],
		];
	}

	/**
	 * @return array<string, mixed>
	 */
	private function id_arg() {
		return [
			'type'              => 'integer',
			'required'          => true,
			'sanitize_callback' => 'absint',
		];
	}

	/**
	 * @return WP_Error
	 */
	private function denied() {
		return new WP_Error(
			'sma_notification_forbidden',
			'You are not allowed to access this notification data.',
			[ 'status' => 403, 'reason' => 'not_authorized' ]
		);
	}

	/**
	 * @return WP_Error
	 */
	private function not_found() {
		return new WP_Error(
			'sma_notification_not_found',
			'Notification not found.',
			[ 'status' => 404, 'reason' => 'not_found' ]
		);
	}

	/**
	 * @return int
	 */
	private function current_user_id() {
		if ( function_exists( 'get_current_user_id' ) ) {
			return (int) get_current_user_id();
		}
		if ( isset( $GLOBALS['sma_com_current_user'] ) ) {
			return (int) $GLOBALS['sma_com_current_user'];
		}

		return 0;
	}
}
