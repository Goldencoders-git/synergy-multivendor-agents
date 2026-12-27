<?php
/**
 * Administrator user, customer, agreement and template workflows
 * (gap-closure mission; PO-ADMIN-01, PO-CUSTOMER-01, PO-AGREEMENT-01).
 *
 * Registered from inside the EXISTING AdminRestApi::register_routes()
 * callback, so the plugin's rest_api_init registration count stays
 * unchanged. Every route is gated by `manage_options` (AccessManager,
 * fail-closed) and every write is recorded in the administration audit.
 *
 * Security rules held here:
 *   - passwords and password hashes are NEVER accepted, generated into a
 *     response, or returned by any route;
 *   - customer management never lists or edits an administrator account;
 *   - agreement terms are validated as an array; agreement status changes
 *     append history and never touch amounts or taxonomies;
 *   - enrollment status changes only change `status` on an existing
 *     enrollment profile and preserve every other field.
 *
 * Routes (namespace sma-admin/v1):
 *   GET  /customers                              customer collection
 *   POST /customers                              create customer
 *   GET  /customers/(?P<id>\d+)                  customer detail
 *   POST /customers/(?P<id>\d+)                  edit customer (no credentials)
 *   POST /representatives                        create representative account
 *   POST /representatives/(?P<id>\d+)            edit representative profile
 *   POST /ecosystem/marketers/(?P<id>\d+)/status enrollment status
 *   POST /ecosystem/affiliates/(?P<id>\d+)/status enrollment status
 *   GET  /ecosystem/agreement-templates          approved/draft templates
 *   POST /ecosystem/agreement-templates          create or edit a template
 *   POST /ecosystem/agreements                   create one agreement record
 *   POST /ecosystem/agreements/(?P<id>\d+)/status status transition with history
 *
 * @package SMA\AdminApp
 */

namespace SMA\AdminApp;

use WP_Error;
use WP_REST_Server;
use SMA\Commercial\Shared\AgreementVocabulary;
use SMA\Commercial\Shared\CommercialGateway;
use SMA\Commercial\Marketers\MarketerEnrollmentService;
use SMA\Commercial\Affiliates\AffiliateEnrollmentService;
use SMA\Core\Access\AccessManager;
use SMA\Core\Audit\AdminAudit;
use SMA\Core\Events\EventDispatcher;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class AdminUserApi {

	const NAMESPACE_V1 = AdminRestApi::NAMESPACE_V1;

	/** Agreement status vocabulary (AgreementVocabulary). */
	const AGREEMENT_STATUSES = [ 'draft', 'active', 'suspended', 'expired', 'terminated' ];

	const TEMPLATE_OPTION = 'sma_agreement_templates';
	const ACCOUNT_STATUS_META = 'sma_account_status';

	/** @var CommercialGateway|null */
	private $gateway;

	/**
	 * Optional resolver returning the live enrollment service for a kind
	 * ('marketers' | 'affiliates'). Wired by the plugin from the module
	 * registry so the administrator status route uses the SAME service
	 * instance (and event dispatcher) as the participant flows.
	 *
	 * @var callable|null
	 */
	private $serviceResolver;

	/**
	 * @param CommercialGateway|null $gateway         Gateway.
	 * @param callable|null          $serviceResolver Optional enrollment-service resolver.
	 */
	public function __construct( CommercialGateway $gateway = null, $serviceResolver = null ) {
		$this->gateway = $gateway instanceof CommercialGateway
			? $gateway
			: ( class_exists( CommercialGateway::class ) ? new CommercialGateway() : null );
		$this->serviceResolver = is_callable( $serviceResolver ) ? $serviceResolver : null;
	}

	/**
	 * Register routes.
	 *
	 * @return void
	 */
	public function register_routes() {
		register_rest_route(
			self::NAMESPACE_V1,
			'/customers',
			[
				[
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => [ $this, 'list_customers' ],
					'permission_callback' => [ $this, 'require_admin' ],
					'args'                => [
						'search' => [
							'type'              => 'string',
							'default'           => '',
							'sanitize_callback' => 'sanitize_text_field',
						],
					],
				],
				[
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => [ $this, 'create_customer' ],
					'permission_callback' => [ $this, 'require_admin' ],
					'args'                => [
						'user_login'   => [ 'type' => 'string', 'required' => true, 'sanitize_callback' => 'sanitize_user' ],
						'user_email'   => [ 'type' => 'string', 'required' => true, 'sanitize_callback' => 'sanitize_email' ],
						'display_name' => [ 'type' => 'string', 'default' => '', 'sanitize_callback' => 'sanitize_text_field' ],
						'first_name'   => [ 'type' => 'string', 'default' => '', 'sanitize_callback' => 'sanitize_text_field' ],
						'last_name'    => [ 'type' => 'string', 'default' => '', 'sanitize_callback' => 'sanitize_text_field' ],
						'phone'        => [ 'type' => 'string', 'default' => '', 'sanitize_callback' => 'sanitize_text_field' ],
					],
				],
			]
		);

		register_rest_route(
			self::NAMESPACE_V1,
			'/customers/(?P<id>\d+)',
			[
				[
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => [ $this, 'get_customer' ],
					'permission_callback' => [ $this, 'require_admin' ],
					'args'                => [
						'id' => [ 'type' => 'integer', 'required' => true, 'sanitize_callback' => 'absint' ],
					],
				],
				[
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => [ $this, 'update_customer' ],
					'permission_callback' => [ $this, 'require_admin' ],
					'args'                => [
						'id'           => [ 'type' => 'integer', 'required' => true, 'sanitize_callback' => 'absint' ],
						'display_name' => [ 'type' => 'string', 'default' => '', 'sanitize_callback' => 'sanitize_text_field' ],
						'user_email'   => [ 'type' => 'string', 'default' => '', 'sanitize_callback' => 'sanitize_email' ],
						'first_name'   => [ 'type' => 'string', 'default' => '', 'sanitize_callback' => 'sanitize_text_field' ],
						'last_name'    => [ 'type' => 'string', 'default' => '', 'sanitize_callback' => 'sanitize_text_field' ],
						'phone'        => [ 'type' => 'string', 'default' => '', 'sanitize_callback' => 'sanitize_text_field' ],
						'status'       => [ 'type' => 'string', 'default' => '', 'enum' => [ '', 'active', 'suspended' ] ],
					],
				],
			]
		);

		register_rest_route(
			self::NAMESPACE_V1,
			'/representatives',
			[
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'create_representative' ],
				'permission_callback' => [ $this, 'require_admin' ],
				'args'                => [
					'user_login'   => [ 'type' => 'string', 'required' => true, 'sanitize_callback' => 'sanitize_user' ],
					'user_email'   => [ 'type' => 'string', 'required' => true, 'sanitize_callback' => 'sanitize_email' ],
					'display_name' => [ 'type' => 'string', 'default' => '', 'sanitize_callback' => 'sanitize_text_field' ],
				],
			]
		);

		register_rest_route(
			self::NAMESPACE_V1,
			'/representatives/(?P<id>\d+)',
			[
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'update_representative' ],
				'permission_callback' => [ $this, 'require_admin' ],
				'args'                => [
					'id'           => [ 'type' => 'integer', 'required' => true, 'sanitize_callback' => 'absint' ],
					'display_name' => [ 'type' => 'string', 'default' => '', 'sanitize_callback' => 'sanitize_text_field' ],
					'user_email'   => [ 'type' => 'string', 'default' => '', 'sanitize_callback' => 'sanitize_email' ],
					'selling'      => [ 'type' => 'string', 'default' => '', 'enum' => [ '', 'yes', 'no' ] ],
				],
			]
		);

		foreach ( [ 'marketers' => CommercialGateway::META_MARKETER, 'affiliates' => CommercialGateway::META_AFFILIATE ] as $kind => $meta_key ) {
			register_rest_route(
				self::NAMESPACE_V1,
				'/ecosystem/' . $kind . '/(?P<id>\d+)/status',
				[
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => [ $this, 'update_enrollment_status' ],
					'permission_callback' => [ $this, 'require_admin' ],
					'args'                => [
						'id'     => [ 'type' => 'integer', 'required' => true, 'sanitize_callback' => 'absint' ],
						'status' => [
							'type'     => 'string',
							'required' => true,
							'enum'     => AgreementVocabulary::ENROLLMENT_STATUSES,
						],
						'kind'   => [ 'type' => 'string', 'default' => $kind ],
					],
				]
			);
		}

		register_rest_route(
			self::NAMESPACE_V1,
			'/ecosystem/agreement-templates',
			[
				[
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => [ $this, 'list_templates' ],
					'permission_callback' => [ $this, 'require_admin' ],
				],
				[
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => [ $this, 'save_template' ],
					'permission_callback' => [ $this, 'require_admin' ],
					'args'                => [
						'id'       => [ 'type' => 'integer', 'default' => 0, 'sanitize_callback' => 'absint' ],
						'name'     => [ 'type' => 'string', 'required' => true, 'sanitize_callback' => 'sanitize_text_field' ],
						'category' => [ 'type' => 'string', 'required' => true, 'enum' => AgreementVocabulary::CATEGORIES ],
						'status'   => [ 'type' => 'string', 'default' => 'draft', 'enum' => [ 'draft', 'approved' ] ],
						'terms'    => [ 'type' => 'object', 'default' => [] ],
					],
				],
			]
		);

		register_rest_route(
			self::NAMESPACE_V1,
			'/ecosystem/agreements',
			[
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'create_agreement' ],
				'permission_callback' => [ $this, 'require_admin' ],
				'args'                => [
					'category'    => [ 'type' => 'string', 'required' => true, 'enum' => AgreementVocabulary::CATEGORIES ],
					'vendor'      => [ 'type' => 'integer', 'required' => true, 'sanitize_callback' => 'absint' ],
					'party'       => [ 'type' => 'integer', 'required' => true, 'sanitize_callback' => 'absint' ],
					'status'      => [ 'type' => 'string', 'default' => 'active', 'enum' => self::AGREEMENT_STATUSES ],
					'terms'       => [ 'type' => 'object', 'default' => [] ],
					'template_id' => [ 'type' => 'integer', 'default' => 0, 'sanitize_callback' => 'absint' ],
					'valid_from'  => [ 'type' => 'integer', 'default' => 0, 'sanitize_callback' => 'absint' ],
					'valid_to'    => [ 'type' => 'integer', 'default' => 0, 'sanitize_callback' => 'absint' ],
				],
			]
		);

		register_rest_route(
			self::NAMESPACE_V1,
			'/ecosystem/agreements/(?P<id>\d+)/status',
			[
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'change_agreement_status' ],
				'permission_callback' => [ $this, 'require_admin' ],
				'args'                => [
					'id'     => [ 'type' => 'integer', 'required' => true, 'sanitize_callback' => 'absint' ],
					'status' => [
						'type'     => 'string',
						'required' => true,
						'enum'     => [
							AgreementVocabulary::STATUS_ACTIVE,
							AgreementVocabulary::STATUS_SUSPENDED,
							AgreementVocabulary::STATUS_EXPIRED,
							AgreementVocabulary::STATUS_TERMINATED,
						],
					],
				],
			]
		);
	}

	/**
	 * Shared admin gate (identical identity to every admin route).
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

	/* ------------------------------------------------------------------ *
	 * Customers                                                           *
	 * ------------------------------------------------------------------ */

	/**
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function list_customers( $request ) {
		$search = (string) $request->get_param( 'search' );
		$rows   = [];

		if ( function_exists( 'get_users' ) ) {
			$args = [
				'role'   => 'customer',
				'number' => 200,
			];
			if ( '' !== $search ) {
				$args['search']         = '*' . $search . '*';
				$args['search_columns'] = [ 'user_login', 'user_email', 'display_name' ];
			}
			foreach ( (array) get_users( $args ) as $user ) {
				$rows[] = $this->customer_row( $user );
			}
		}

		return rest_ensure_response( [ 'items' => $rows, 'total' => count( $rows ) ] );
	}

	/**
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|WP_Error
	 */
	public function get_customer( $request ) {
		$id   = (int) $request->get_param( 'id' );
		$user = $this->customer_user( $id );
		if ( $user instanceof WP_Error ) {
			return $user;
		}

		return rest_ensure_response( $this->customer_row( $user ) );
	}

	/**
	 * Create one customer account. No password is accepted or returned.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|WP_Error
	 */
	public function create_customer( $request ) {
		$login  = (string) $request->get_param( 'user_login' );
		$email  = (string) $request->get_param( 'user_email' );
		$display = (string) $request->get_param( 'display_name' );

		if ( '' === $login || '' === $email ) {
			return new WP_Error( 'sma_admin_invalid', 'Login and email are required.', [ 'status' => 400 ] );
		}
		if ( function_exists( 'username_exists' ) && username_exists( $login ) ) {
			return new WP_Error( 'sma_admin_conflict', 'This login already exists.', [ 'status' => 409 ] );
		}
		if ( function_exists( 'email_exists' ) && email_exists( $email ) ) {
			return new WP_Error( 'sma_admin_conflict', 'This email already exists.', [ 'status' => 409 ] );
		}

		$userdata = [
			'user_login'   => $login,
			'user_email'   => $email,
			'user_pass'    => wp_generate_password( 32, true ),
			'display_name' => '' !== $display ? $display : $login,
			'role'         => 'customer',
		];
		$first = (string) $request->get_param( 'first_name' );
		$last  = (string) $request->get_param( 'last_name' );
		if ( '' !== $first ) {
			$userdata['first_name'] = $first;
		}
		if ( '' !== $last ) {
			$userdata['last_name'] = $last;
		}

		$result = wp_insert_user( $userdata );
		if ( is_wp_error( $result ) ) {
			return new WP_Error( 'sma_admin_invalid', 'The customer could not be created.', [ 'status' => 400 ] );
		}
		$id = (int) $result;

		update_user_meta( $id, 'billing_first_name', $first );
		update_user_meta( $id, 'billing_last_name', $last );
		update_user_meta( $id, 'billing_email', $email );
		update_user_meta( $id, 'billing_phone', (string) $request->get_param( 'phone' ) );
		update_user_meta( $id, self::ACCOUNT_STATUS_META, 'active' );

		$this->audit( 'customer.created', 'customer', $id, [ 'login' => $login ] );

		$user = function_exists( 'get_userdata' ) ? get_userdata( $id ) : null;

		return rest_ensure_response( [ 'created' => true, 'id' => $id, 'customer' => $user ? $this->customer_row( $user ) : [ 'id' => $id ] ] );
	}

	/**
	 * Edit one customer account. Passwords, roles and hashes are refused.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|WP_Error
	 */
	public function update_customer( $request ) {
		$id   = (int) $request->get_param( 'id' );
		$user = $this->customer_user( $id );
		if ( $user instanceof WP_Error ) {
			return $user;
		}

		$update = [ 'ID' => $id ];
		$display = (string) $request->get_param( 'display_name' );
		$email   = (string) $request->get_param( 'user_email' );
		if ( '' !== $display ) {
			$update['display_name'] = $display;
		}
		if ( '' !== $email ) {
			if ( function_exists( 'email_exists' ) && email_exists( $email ) && (int) email_exists( $email ) !== $id ) {
				return new WP_Error( 'sma_admin_conflict', 'This email already exists.', [ 'status' => 409 ] );
			}
			$update['user_email'] = $email;
		}
		$first = (string) $request->get_param( 'first_name' );
		$last  = (string) $request->get_param( 'last_name' );
		if ( array_key_exists( 'first_name', (array) $request->get_param( '_fields' ) ) || '' !== $first ) {
			$update['first_name'] = $first;
		}
		if ( array_key_exists( 'last_name', (array) $request->get_param( '_fields' ) ) || '' !== $last ) {
			$update['last_name'] = $last;
		}
		$result = wp_update_user( $update );
		if ( is_wp_error( $result ) ) {
			return new WP_Error( 'sma_admin_invalid', 'The customer could not be updated.', [ 'status' => 400 ] );
		}

		$phone = (string) $request->get_param( 'phone' );
		if ( '' !== $phone ) {
			update_user_meta( $id, 'billing_phone', $phone );
		}
		$status = (string) $request->get_param( 'status' );
		if ( in_array( $status, [ 'active', 'suspended' ], true ) ) {
			update_user_meta( $id, self::ACCOUNT_STATUS_META, $status );
		}

		$this->audit( 'customer.updated', 'customer', $id, array_keys( array_diff_key( $update, [ 'ID' => true ] ) ) );

		$fresh = function_exists( 'get_userdata' ) ? get_userdata( $id ) : $user;

		return rest_ensure_response( [ 'updated' => true, 'id' => $id, 'customer' => $this->customer_row( $fresh ) ] );
	}

	/* ------------------------------------------------------------------ *
	 * Representatives                                                     *
	 * ------------------------------------------------------------------ */

	/**
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|WP_Error
	 */
	public function create_representative( $request ) {
		$login   = (string) $request->get_param( 'user_login' );
		$email   = (string) $request->get_param( 'user_email' );
		$display = (string) $request->get_param( 'display_name' );

		if ( '' === $login || '' === $email ) {
			return new WP_Error( 'sma_admin_invalid', 'Login and email are required.', [ 'status' => 400 ] );
		}
		if ( function_exists( 'username_exists' ) && username_exists( $login ) ) {
			return new WP_Error( 'sma_admin_conflict', 'This login already exists.', [ 'status' => 409 ] );
		}
		if ( function_exists( 'email_exists' ) && email_exists( $email ) ) {
			return new WP_Error( 'sma_admin_conflict', 'This email already exists.', [ 'status' => 409 ] );
		}

		$result = wp_insert_user( [
			'user_login'   => $login,
			'user_email'   => $email,
			'user_pass'    => wp_generate_password( 32, true ),
			'display_name' => '' !== $display ? $display : $login,
			'role'         => 'representative',
		] );
		if ( is_wp_error( $result ) ) {
			return new WP_Error( 'sma_admin_invalid', 'The representative could not be created.', [ 'status' => 400 ] );
		}
		$id = (int) $result;

		// Standard WordPress account invitation: the new Representative
		// receives the core "new user" notification with a password-set
		// link. No password is ever sent to the administrator or returned
		// by this route, and the account cannot be used until the invited
		// user sets a password through WordPress.
		$invited = false;
		if ( function_exists( 'wp_new_user_notification' ) ) {
			wp_new_user_notification( $id, null, 'user' );
			$invited = true;
		} elseif ( function_exists( 'retrieve_password' ) ) {
			$sent    = retrieve_password( $login );
			$invited = ! is_wp_error( $sent );
		}

		$this->audit( 'representative.created', 'representative', $id, [ 'login' => $login, 'invited' => $invited ] );

		return rest_ensure_response( [ 'created' => true, 'id' => $id, 'invited' => $invited ] );
	}

	/**
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|WP_Error
	 */
	public function update_representative( $request ) {
		$id   = (int) $request->get_param( 'id' );
		$user = function_exists( 'get_userdata' ) ? get_userdata( $id ) : null;
		if ( ! is_object( $user ) ) {
			return new WP_Error( 'sma_admin_not_found', 'Representative not found.', [ 'status' => 404 ] );
		}
		$roles = isset( $user->roles ) && is_array( $user->roles ) ? $user->roles : [];
		if ( ! in_array( 'representative', $roles, true ) ) {
			return new WP_Error( 'sma_admin_not_found', 'Representative not found.', [ 'status' => 404 ] );
		}

		$update = [ 'ID' => $id ];
		$display = (string) $request->get_param( 'display_name' );
		$email   = (string) $request->get_param( 'user_email' );
		if ( '' !== $display ) {
			$update['display_name'] = $display;
		}
		if ( '' !== $email ) {
			if ( function_exists( 'email_exists' ) && email_exists( $email ) && (int) email_exists( $email ) !== $id ) {
				return new WP_Error( 'sma_admin_conflict', 'This email already exists.', [ 'status' => 409 ] );
			}
			$update['user_email'] = $email;
		}
		if ( count( $update ) > 1 ) {
			$result = wp_update_user( $update );
			if ( is_wp_error( $result ) ) {
				return new WP_Error( 'sma_admin_invalid', 'The representative could not be updated.', [ 'status' => 400 ] );
			}
		}

		$selling = (string) $request->get_param( 'selling' );
		if ( in_array( $selling, [ 'yes', 'no' ], true ) ) {
			update_user_meta( $id, 'synergy_enable_selling', $selling );
		}

		$this->audit( 'representative.updated', 'representative', $id, array_keys( array_diff_key( $update, [ 'ID' => true ] ) ) );

		return rest_ensure_response( [ 'updated' => true, 'id' => $id ] );
	}

	/* ------------------------------------------------------------------ *
	 * Enrollment status                                                   *
	 * ------------------------------------------------------------------ */

	/**
	 * Change one existing enrollment status (marketer | affiliate).
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|WP_Error
	 */
	public function update_enrollment_status( $request ) {
		$id     = (int) $request->get_param( 'id' );
		$kind   = (string) $request->get_param( 'kind' );
		$status = (string) $request->get_param( 'status' );

		if ( ! in_array( $kind, [ 'marketers', 'affiliates' ], true ) ) {
			return new WP_Error( 'sma_admin_invalid', 'Unknown enrollment kind.', [ 'status' => 400 ] );
		}
		if ( ! in_array( $status, AgreementVocabulary::ENROLLMENT_STATUSES, true ) ) {
			return new WP_Error( 'sma_admin_invalid', 'Unknown enrollment status.', [ 'status' => 400 ] );
		}
		if ( ! $this->gateway ) {
			return new WP_Error( 'sma_admin_unavailable', 'Commercial gateway unavailable.', [ 'status' => 500 ] );
		}

		// Service-driven lifecycle (WP10-2-D02 / R-24): the status write
		// goes through the owning enrollment service, which enforces
		// administrator authority, module state, closed vocabulary and
		// profile existence, persists the status, appends the complete
		// history entry (from/to/actor/timestamp) and dispatches the status
		// event. The old direct user-meta write bypassed all of that.
		$service = $this->resolve_enrollment_service( $kind );
		if ( $service === null ) {
			return new WP_Error( 'sma_admin_unavailable', 'Enrollment service unavailable.', [ 'status' => 503 ] );
		}

		$actor  = function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0;
		$result = $service->adminChangeEnrollmentStatus( $actor, $id, $status );
		if ( ! $result->isSuccess() ) {
			$code = (string) $result->code();
			if ( $code === AgreementVocabulary::ERR_NOT_ENROLLED ) {
				return new WP_Error( 'sma_admin_not_found', 'Enrollment not found.', [ 'status' => 404 ] );
			}
			$http = $code === AgreementVocabulary::ERR_NOT_AUTHORIZED
				? 403
				: ( $code === AgreementVocabulary::ERR_MODULE_DISABLED ? 503 : 400 );

			return new WP_Error( 'sma_admin_invalid', 'The enrollment could not be updated.', [ 'status' => $http ] );
		}

		$value   = $result->value();
		$changed = ! empty( $value['changed'] );
		if ( $changed ) {
			$this->audit( 'enrollment.status_updated', $kind, $id, [ 'status' => $status ] );
		}

		return rest_ensure_response( [ 'updated' => true, 'id' => $id, 'status' => $status, 'changed' => $changed ] );
	}

	/**
	 * Resolve the LIVE enrollment service for one kind. Uses the injected
	 * module-registry resolver when present; otherwise builds the owning
	 * service directly with the gateway (still the service path, never a
	 * direct user-meta write).
	 *
	 * @param string $kind marketers | affiliates
	 * @return object|null
	 */
	private function resolve_enrollment_service( $kind ) {
		if ( $this->serviceResolver !== null ) {
			try {
				$service = call_user_func( $this->serviceResolver, $kind );
				if ( is_object( $service ) ) {
					return $service;
				}
			} catch ( \Throwable $error ) {
				unset( $error );
			}
		}

		$events = class_exists( EventDispatcher::class ) ? new EventDispatcher() : null;
		if ( $events === null ) {
			return null;
		}
		if ( 'marketers' === $kind && class_exists( MarketerEnrollmentService::class ) ) {
			return new MarketerEnrollmentService( $events, $this->gateway );
		}
		if ( 'affiliates' === $kind && class_exists( AffiliateEnrollmentService::class ) ) {
			return new AffiliateEnrollmentService( $events, $this->gateway );
		}

		return null;
	}

	/* ------------------------------------------------------------------ *
	 * Agreement templates                                                 *
	 * ------------------------------------------------------------------ */

	/**
	 * @return array<int, array<string, mixed>>
	 */
	public function templates() {
		$raw = function_exists( 'get_option' ) ? get_option( self::TEMPLATE_OPTION, [] ) : [];
		return is_array( $raw ) ? array_values( $raw ) : [];
	}

	/**
	 * @return \WP_REST_Response
	 */
	public function list_templates() {
		return rest_ensure_response( [ 'items' => $this->templates(), 'total' => count( $this->templates() ) ] );
	}

	/**
	 * Create or edit one contract template.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|WP_Error
	 */
	public function save_template( $request ) {
		$id       = (int) $request->get_param( 'id' );
		$name     = (string) $request->get_param( 'name' );
		$category = (string) $request->get_param( 'category' );
		$status   = (string) $request->get_param( 'status' );
		$terms    = $request->get_param( 'terms' );
		$terms    = is_array( $terms ) ? $terms : [];

		if ( '' === $name || ! in_array( $category, AgreementVocabulary::CATEGORIES, true ) ) {
			return new WP_Error( 'sma_admin_invalid', 'Invalid template.', [ 'status' => 400 ] );
		}
		if ( ! in_array( $status, [ 'draft', 'approved' ], true ) ) {
			$status = 'draft';
		}

		$rows   = $this->templates();
		$actor  = (int) get_current_user_id();
		$now    = gmdate( 'Y-m-d H:i:s' );
		$saved  = null;
		$found  = false;

		if ( $id > 0 ) {
			foreach ( $rows as $index => $row ) {
				if ( (int) ( $row['id'] ?? 0 ) === $id ) {
					$rows[ $index ]['name']       = $name;
					$rows[ $index ]['category']   = $category;
					$rows[ $index ]['status']     = $status;
					$rows[ $index ]['terms']      = $terms;
					$rows[ $index ]['updated_by'] = $actor;
					$rows[ $index ]['updated_at'] = $now;
					$saved = $rows[ $index ];
					$found = true;
					break;
				}
			}
		}
		if ( ! $found ) {
			$max = 0;
			foreach ( $rows as $row ) {
				$max = max( $max, (int) ( $row['id'] ?? 0 ) );
			}
			$saved = [
				'id'         => $max + 1,
				'name'       => $name,
				'category'   => $category,
				'status'     => $status,
				'terms'      => $terms,
				'created_by' => $actor,
				'created_at' => $now,
				'updated_by' => $actor,
				'updated_at' => $now,
			];
			$rows[] = $saved;
		}

		if ( ! function_exists( 'update_option' ) || ! update_option( self::TEMPLATE_OPTION, array_values( $rows ), false ) ) {
			return new WP_Error( 'sma_admin_unavailable', 'The template could not be saved.', [ 'status' => 500 ] );
		}

		$this->audit( 'agreement_template.saved', 'agreement_template', (int) $saved['id'], [ 'status' => $status, 'category' => $category ] );

		return rest_ensure_response( [ 'saved' => true, 'template' => $saved ] );
	}

	/* ------------------------------------------------------------------ *
	 * Agreements                                                          *
	 * ------------------------------------------------------------------ */

	/**
	 * Create one agreement record under administrator oversight. Party-led
	 * conclusion remains in the participant-scoped commercial service; this
	 * route is the approved administrator workflow and is fully audited.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|WP_Error
	 */
	public function create_agreement( $request ) {
		if ( ! $this->gateway ) {
			return new WP_Error( 'sma_admin_unavailable', 'Commercial gateway unavailable.', [ 'status' => 500 ] );
		}
		$category = (string) $request->get_param( 'category' );
		$vendor   = (int) $request->get_param( 'vendor' );
		$party    = (int) $request->get_param( 'party' );
		$status   = (string) $request->get_param( 'status' );
		$terms    = $request->get_param( 'terms' );
		$terms    = is_array( $terms ) ? $terms : [];
		$template_id = (int) $request->get_param( 'template_id' );
		$valid_from  = (int) $request->get_param( 'valid_from' );
		$valid_to    = (int) $request->get_param( 'valid_to' );

		if ( ! in_array( $category, AgreementVocabulary::CATEGORIES, true ) ) {
			return new WP_Error( 'sma_admin_invalid', 'Invalid agreement category.', [ 'status' => 400 ] );
		}
		if ( ! in_array( $status, self::AGREEMENT_STATUSES, true ) ) {
			return new WP_Error( 'sma_admin_invalid', 'Invalid agreement status.', [ 'status' => 400 ] );
		}
		if ( $vendor < 1 || $party < 1 || ! function_exists( 'get_userdata' ) || ! get_userdata( $vendor ) || ! get_userdata( $party ) ) {
			return new WP_Error( 'sma_admin_invalid', 'Vendor and party must be existing users.', [ 'status' => 400 ] );
		}
		if ( $vendor === $party ) {
			return new WP_Error( 'sma_admin_invalid', 'Vendor and party must be different users.', [ 'status' => 400 ] );
		}
		if ( $valid_from > 0 && $valid_to > 0 && $valid_to < $valid_from ) {
			return new WP_Error( 'sma_admin_invalid', 'Invalid validity window.', [ 'status' => 400 ] );
		}

		if ( $template_id > 0 ) {
			$template = null;
			foreach ( $this->templates() as $row ) {
				if ( (int) ( $row['id'] ?? 0 ) === $template_id ) {
					$template = $row;
					break;
				}
			}
			if ( null === $template || 'approved' !== (string) ( $template['status'] ?? '' ) ) {
				return new WP_Error( 'sma_admin_invalid', 'Only an approved template can be used.', [ 'status' => 400 ] );
			}
			if ( (string) ( $template['category'] ?? '' ) !== $category ) {
				return new WP_Error( 'sma_admin_invalid', 'Template category mismatch.', [ 'status' => 400 ] );
			}
			$base  = is_array( $template['terms'] ?? null ) ? $template['terms'] : [];
			$terms = array_merge( $base, $terms );
		}

		$actor   = (int) get_current_user_id();
		$history = AgreementVocabulary::historyEntry( [], 1, time(), 'none', $status, $actor );
		$id      = $this->gateway->insertAgreement( [
			'category'    => $category,
			'vendor'      => $vendor,
			'party'       => $party,
			'sponsor'     => 0,
			'sponsorType' => '',
			'status'      => $status,
			'terms'       => $terms,
			'validFrom'   => $valid_from > 0 ? $valid_from : null,
			'validTo'     => $valid_to > 0 ? $valid_to : null,
			'history'     => $history,
		] );
		if ( ! is_int( $id ) || $id < 1 ) {
			return new WP_Error( 'sma_admin_invalid', 'The agreement could not be created.', [ 'status' => 500 ] );
		}

		$this->audit( 'agreement.created', 'agreement', $id, [
			'category'    => $category,
			'status'      => $status,
			'template_id' => $template_id,
		] );

		return rest_ensure_response( [ 'created' => true, 'id' => $id ] );
	}

	/**
	 * Change one agreement status with an appended history entry.
	 * Terms, amounts and parties are not editable through this route.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|WP_Error
	 */
	public function change_agreement_status( $request ) {
		if ( ! $this->gateway ) {
			return new WP_Error( 'sma_admin_unavailable', 'Commercial gateway unavailable.', [ 'status' => 500 ] );
		}
		$id     = (int) $request->get_param( 'id' );
		$status = (string) $request->get_param( 'status' );

		$record = $this->gateway->readAgreement( $id );
		if ( ! is_array( $record ) ) {
			return new WP_Error( 'sma_admin_not_found', 'Agreement not found.', [ 'status' => 404 ] );
		}
		$from    = (string) ( $record['status'] ?? '' );
		$history = is_array( $record['history'] ?? null ) ? $record['history'] : [];
		$history = AgreementVocabulary::historyEntry( $history, count( $history ) + 1, time(), $from, $status, (int) get_current_user_id() );

		if ( ! $this->gateway->updateAgreementMeta( $id, [
			CommercialGateway::META_STATUS  => $status,
			CommercialGateway::META_HISTORY => $history,
		] ) ) {
			return new WP_Error( 'sma_admin_invalid', 'The agreement status could not be updated.', [ 'status' => 500 ] );
		}

		$this->audit( 'agreement.status_changed', 'agreement', $id, [ 'from' => $from, 'to' => $status ] );

		return rest_ensure_response( [ 'updated' => true, 'id' => $id, 'status' => $status, 'history' => count( $history ) ] );
	}

	/* ------------------------------------------------------------------ *
	 * Helpers                                                             *
	 * ------------------------------------------------------------------ */

	/**
	 * Customer user lookup that refuses administrators and missing ids.
	 *
	 * @param int $id User id.
	 * @return object|WP_Error
	 */
	private function customer_user( $id ) {
		$user = function_exists( 'get_userdata' ) ? get_userdata( (int) $id ) : null;
		if ( ! is_object( $user ) ) {
			return new WP_Error( 'sma_admin_not_found', 'Customer not found.', [ 'status' => 404 ] );
		}
		if ( function_exists( 'user_can' ) && user_can( (int) $id, 'manage_options' ) ) {
			return new WP_Error( 'sma_admin_forbidden', 'Administrator accounts are not customer records.', [ 'status' => 403 ] );
		}

		return $user;
	}

	/**
	 * Narrow customer row. Never includes user_pass or a hash.
	 *
	 * @param object $user WP_User-like object.
	 * @return array<string, mixed>
	 */
	private function customer_row( $user ) {
		$id = isset( $user->ID ) ? (int) $user->ID : 0;
		$meta = static function ( $key ) use ( $id ) {
			if ( ! function_exists( 'get_user_meta' ) ) {
				return '';
			}
			$value = get_user_meta( $id, $key, true );
			return is_scalar( $value ) ? (string) $value : '';
		};
		$first = $meta( 'billing_first_name' );
		$last  = $meta( 'billing_last_name' );
		$name  = trim( $first . ' ' . $last );

		return [
			'id'            => $id,
			'user_login'    => isset( $user->user_login ) ? (string) $user->user_login : '',
			'display_name'  => isset( $user->display_name ) ? (string) $user->display_name : '',
			'email'         => isset( $user->user_email ) ? (string) $user->user_email : '',
			'roles'         => isset( $user->roles ) && is_array( $user->roles ) ? array_values( $user->roles ) : [],
			'registered'    => isset( $user->user_registered ) ? (string) $user->user_registered : '',
			'status'        => '' !== $meta( self::ACCOUNT_STATUS_META ) ? $meta( self::ACCOUNT_STATUS_META ) : 'active',
			'billing_name'  => $name,
			'billing_email' => $meta( 'billing_email' ),
			'billing_phone' => $meta( 'billing_phone' ),
		];
	}

	/**
	 * @param string $event     Audit event.
	 * @param string $entity    Entity type.
	 * @param int    $entity_id Entity id.
	 * @param array  $detail    Detail.
	 * @return void
	 */
	private function audit( $event, $entity, $entity_id, array $detail = [] ) {
		if ( ! class_exists( AdminAudit::class ) ) {
			return;
		}
		try {
			AdminAudit::record(
				(string) $event,
				(string) $entity,
				(int) $entity_id,
				$detail,
				0,
				(int) get_current_user_id()
			);
		} catch ( \Throwable $error ) {
			unset( $error );
		}
	}
}
