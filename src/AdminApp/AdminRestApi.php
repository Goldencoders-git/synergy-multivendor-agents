<?php
/**
 * AdminApp REST API controller (Phase 2).
 *
 * Read-mostly JSON layer for the new React administration application. Its
 * contract inventory lives in
 * C:\Users\Synergy\Documents\sma-checkpoints\phase-2-frontend
 * \api-contract-inventory.md §5; the rules that shape this file:
 *
 *  - No business logic moves here: quantities, commission sums, remain
 *    balances and status vocabularies are produced by the already-hardened
 *    helpers in src/functions.php (get_customer_total_commission(),
 *    get_customer_order_commission(), get_withdraw_status_list(), …) and by
 *    core WP_User_Query / get_posts reads of the same post types and meta
 *    keys the stabilized Phase 1 screens use.
 *  - Every route demands the same capability the admin menus demand
 *    (manage_options), plus the WP core REST cookie-nonce channel
 *    (X-WP-Nonce: wp_rest enforced by WordPress itself before callbacks).
 *  - Every write is whitelisted: withdraw statuses may only be integers in
 *    get_withdraw_status_list()'s exact 1..4 vocabulary; commission
 *    settings may only write the 'fixed'/'percent' vocabulary the
 *    product-settings screen already writes (no new statuses, no new
 *    commission semantics, no schema drift).
 *  - Every collection route is strictly paginated (never unbounded) with
 *    whitelisted sort columns, mirroring the synergy_safe_list_orderby /
 *    synergy_safe_list_order philosophy of Phase 1 (B4).
 *  - Fail-closed: unknown ids 404, malformed args 400, unauthorized 401/403;
 *    a deny path never mutates.
 *
 * @package SMA\AdminApp
 */

namespace SMA\AdminApp;

use WP_REST_Server;
use WP_REST_Request;
use WP_REST_Response;
use WP_Error;
use SMA\Core\Access\AccessManager;

/**
 * Class AdminRestApi.
 */
class AdminRestApi {

	const NAMESPACE_V1 = 'sma-admin/v1';

	/**
	 * Permitted statuses for the withdraw write endpoint (authoritative
	 * vocabulary of get_withdraw_status_list(): 1 Submited, 2 Approved,
	 * 3 Paid, 4 Rejected) — never widened here, never invented.
	 *
	 * @var int[]
	 */
	const WITHDRAW_STATUS_IDS = [ 1, 2, 3, 4 ];

	/**
	 * Withdraw request fields the administrator can never change
	 * (PO-WITHDRAWAL-01). Any payload that carries one of them is refused.
	 *
	 * @var string[]
	 */
	const WITHDRAW_IMMUTABLE_FIELDS = [ 'amount', 'user', 'owner', 'user_id', 'description' ];

	/**
	 * Permitted commission 'type' vocabulary. Identical to the vocabulary the
	 * product-settings POST template writes and get_customer_order_commission()
	 * branches on. The legacy flat/percentage UI-vocabulary mismatch stays an
	 * owner decision and is NOT resolved here.
	 *
	 * @var string[]
	 */
	const COMMISSION_TYPES = [ 'fixed', 'percent' ];

	/**
	 * Optional resolver for the live enrollment services (marketers /
	 * affiliates), wired by the plugin from the module registry. Null keeps
	 * the service path's self-contained fallback.
	 *
	 * @var callable|null
	 */
	private $enrollmentServiceResolver = null;

	/**
	 * Constructor.
	 *
	 * @param callable|null $enrollmentServiceResolver Optional service resolver.
	 */
	public function __construct( $enrollmentServiceResolver = null ) {
		$this->enrollmentServiceResolver = is_callable( $enrollmentServiceResolver ) ? $enrollmentServiceResolver : null;
		add_action( 'rest_api_init', [ $this, 'register_routes' ] );
	}

	/* --------------------------------------------------------------------
	 * Routes
	 * ------------------------------------------------------------------ */

	/**
	 * Register routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {

		register_rest_route(
			self::NAMESPACE_V1,
			'/stats/dashboard',
			[
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => [ $this, 'get_dashboard_stats' ],
				'permission_callback' => [ $this, 'require_admin' ],
				'args'                => [],
			]
		);

		register_rest_route(
			self::NAMESPACE_V1,
			'/representatives',
			[
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => [ $this, 'get_representatives' ],
				'permission_callback' => [ $this, 'require_admin' ],
				'args'                => [
					'page'     => $this->arg_positive_int(),
					'per_page' => $this->arg_per_page(),
					'search'   => [ 'type' => 'string', 'required' => false, 'sanitize_callback' => 'sanitize_text_field' ],
					'orderby'  => [
						'type'    => 'string',
						'enum'    => [ 'id', 'user_login', 'display_name', 'user_registered' ],
						'default' => 'user_registered',
					],
					'order'    => [
						'type'    => 'string',
						'enum'    => [ 'asc', 'desc' ],
						'default' => 'desc',
					],
					/* "pending" restricts the COLLECTION to representatives with
					 * a submitted document, server-side. The verification queue
					 * used to filter one page in the browser, so a pending
					 * representative on a later page was invisible (blueprint
					 * D-03). The definition matches the menu badge. */
					'verification' => [
						'type'    => 'string',
						'default' => '',
						/* 'unsubmitted' mirrors the classic screen's "Not Submitted"
						 * column: no personal document AND no address document has
						 * been sent yet. Read-only narrowing; no write happens. */
						'enum'    => [ '', 'pending', 'unsubmitted' ],
					],
				],
			]
		);

		register_rest_route(
			self::NAMESPACE_V1,
			'/representatives/(?P<id>\d+)',
			[
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => [ $this, 'get_representative' ],
				'permission_callback' => [ $this, 'require_admin' ],
				'args'                => [
					'id' => [
						'type'              => 'integer',
						'required'          => true,
						'sanitize_callback' => 'absint',
					],
				],
			]
		);

		register_rest_route(
			self::NAMESPACE_V1,
			'/withdraws',
			[
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => [ $this, 'get_withdraws' ],
				'permission_callback' => [ $this, 'require_admin' ],
				'args'                => [
					'page'     => $this->arg_positive_int(),
					'per_page' => $this->arg_per_page(),
					'status'   => [
						'type'    => 'integer',
						'default' => 0,
						'sanitize_callback' => 'absint',
						/* 0 is the list's explicit "all statuses" filter. The
						 * write endpoint keeps the strict 1..4 validator. */
						'validate_callback' => [ $this, 'validate_withdraw_filter_status' ],
					],
					'user_id'  => [
						'type'    => 'integer',
						'default' => 0,
						'sanitize_callback' => 'absint',
					],
					'order'    => [
						'type'    => 'string',
						'enum'    => [ 'asc', 'desc' ],
						'default' => 'desc',
					],
				],
			]
		);

		// PO-WITHDRAWAL-01: the administrator DECIDES a request (approve /
		// reject). The amount, the owner and the submitted text are immutable:
		// no route accepts them. This route is the decision contract and
		// records the decision reason.
		register_rest_route(
			self::NAMESPACE_V1,
			'/withdraws/(?P<id>\d+)',
			[
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'update_withdraw' ],
				'permission_callback' => [ $this, 'require_admin' ],
				'args'                => [
					'id'     => [
						'type'              => 'integer',
						'required'          => true,
						'sanitize_callback' => 'absint',
					],
					'status' => [
						'type'              => 'integer',
						'required'          => true,
						'validate_callback' => [ $this, 'validate_withdraw_status' ],
					],
					'reason' => [
						'type'              => 'string',
						'required'          => false,
						'sanitize_callback' => 'sanitize_text_field',
					],
				],
			]
		);

		register_rest_route(
			self::NAMESPACE_V1,
			'/withdraws/(?P<id>\d+)/status',
			[
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'set_withdraw_status' ],
				'permission_callback' => [ $this, 'require_admin' ],
				'args'                => [
					'id'     => [
						'type'              => 'integer',
						'required'          => true,
						'sanitize_callback' => 'absint',
					],
					'status' => [
						'type'              => 'integer',
						'required'          => true,
						'validate_callback' => [ $this, 'validate_withdraw_status' ],
					],
				],
			]
		);

		register_rest_route(
			self::NAMESPACE_V1,
			'/commissions/orders',
			[
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => [ $this, 'get_commission_orders' ],
				'permission_callback' => [ $this, 'require_admin' ],
				'args'                => [
					'page'     => $this->arg_positive_int(),
					'per_page' => $this->arg_per_page(),
					'user_id'  => [
						'type'    => 'integer',
						'required' => true,
						'sanitize_callback' => 'absint',
					],
				],
			]
		);

		register_rest_route(
			self::NAMESPACE_V1,
			'/commissions/settings',
			[
				[
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => [ $this, 'get_commission_settings' ],
					'permission_callback' => [ $this, 'require_admin' ],
				],
				[
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => [ $this, 'save_commission_settings' ],
					'permission_callback' => [ $this, 'require_admin' ],
					'args'                => [
						'settings' => [
							'type'     => 'object',
							'required' => true,
						],
					],
				],
			]
		);

		register_rest_route(
			self::NAMESPACE_V1,
			'/products',
			[
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => [ $this, 'get_products' ],
				'permission_callback' => [ $this, 'require_admin' ],
				'args'                => [
					'page'     => $this->arg_positive_int(),
					'per_page' => $this->arg_per_page(),
					'search'   => [ 'type' => 'string', 'required' => false, 'sanitize_callback' => 'sanitize_text_field' ],
				],
			]
		);

		// Phase 8.2 Principal administration (P-04…P-08). Registered from
		// INSIDE this existing rest_api_init callback; no additional hook.
		( new PrincipalAdminApi() )->register_routes();

		// Phase 9 central notification administration (P9-PO-11; §17.1).
		// Same transport gate and explicit Principal revalidation; the
		// rest_api_init registration count is unchanged.
		( new NotificationAdminApi() )->register_routes();

		// Global Administrator ecosystem read model (Global Admin app):
		// admin-only, READ-ONLY projections over existing commercial and
		// WordPress records (agreements, marketer/affiliate profiles,
		// module state, representative defaults). No business operation
		// and no write is exposed here.
		( new EcosystemAdminApi( $this ) )->register_routes();

		// Gap-closure mission: administrator customer, representative,
		// enrollment-status, agreement-template and agreement workflows.
		// Registered from INSIDE this existing rest_api_init callback; every
		// route is manage_options-gated and audited.
		( new AdminUserApi( null, $this->enrollmentServiceResolver ) )->register_routes();
	}

	/* --------------------------------------------------------------------
	 * Permission / validation primitives
	 * ------------------------------------------------------------------ */

	/**
	 * Shared route gate: identical capability identity to the admin menus
	 * that host the React application. WordPress core has already rejected
	 * invalid/missing wp_rest nonces before a callback runs; the anonymous
	 * case surfaces as 401, the authenticated-but-unauthorized as 403.
	 *
	 * Phase 4.2: the evaluation itself now runs through the Core Access
	 * service (SMA\Core\Access\AccessManager::requireCapability, always
	 * fail-closed). The observable contract is byte-identical to the
	 * pre-4.2 inline implementation — same WP_Error codes, messages and
	 * HTTP statuses (pinned by run-admin-app-rest.php and the P4.2 identity
	 * suite) — only the evaluation moved behind the stable checker.
	 *
	 * @return WP_Error|true
	 */
	public function require_admin() {
		$decision = ( new AccessManager() )->requireCapability( AccessManager::CAP_MANAGE_OPTIONS );
		if ( $decision->isAllowed() ) {
			return true;
		}
		if ( 'missing-identity' === $decision->denyClass() ) {
			return new WP_Error(
				'sma_admin_rest_forbidden',
				'You must be logged in.',
				[ 'status' => 401 ]
			);
		}
		return new WP_Error(
			'sma_admin_rest_forbidden',
			'You are not allowed to manage this data.',
			[ 'status' => 403 ]
		);
	}

	/**
	 * Validates a withdraw status argument: strict membership of the
	 * authoritative 1..4 vocabulary.
	 *
	 * @param mixed $value Arg value.
	 * @return bool|WP_Error
	 */
	public function validate_withdraw_status( $value ) {
		if ( is_array( $value ) || is_object( $value ) || is_bool( $value ) ) {
			return false;
		}
		if ( (string) $value !== (string) ( (int) $value ) ) {
			return false;
		}
		if ( ! in_array( (int) $value, self::WITHDRAW_STATUS_IDS, true ) ) {
			return false;
		}
		return true;
	}

	/**
	 * Validates the LIST filter status argument: 0 means "all statuses";
	 * otherwise the same strict 1..4 vocabulary. The write endpoint never
	 * uses this looser form (validate_withdraw_status stays 1..4 only).
	 *
	 * @param mixed $value Arg value.
	 * @return bool
	 */
	public function validate_withdraw_filter_status( $value ) {
		if ( is_array( $value ) || is_object( $value ) || is_bool( $value ) ) {
			return false;
		}
		if ( (string) $value !== (string) ( (int) $value ) ) {
			return false;
		}
		return in_array( (int) $value, [ 0, 1, 2, 3, 4 ], true );
	}

	/**
	 * Common positive-int page arg definition.
	 *
	 * @return array
	 */
	private function arg_positive_int() {
		return [
			'type'              => 'integer',
			'default'           => 1,
			'minimum'           => 1,
			'sanitize_callback' => 'absint',
			'validate_callback' => 'rest_validate_request_arg',
		];
	}

	/**
	 * Common per_page arg definition (hard ceiling — collections never
	 * return unbounded datasets).
	 *
	 * @return array
	 */
	private function arg_per_page() {
		return [
			'type'              => 'integer',
			'default'           => 10,
			'minimum'           => 1,
			'maximum'           => 100,
			'sanitize_callback' => 'absint',
			'validate_callback' => 'rest_validate_request_arg',
		];
	}

	/* --------------------------------------------------------------------
	 * Callbacks: collections
	 * ------------------------------------------------------------------ */

	/**
	 * GET /stats/dashboard.
	 *
	 * The only overview endpoint of the new app; every figure is an
	 * aggregation over the same roles/meta/post types the Phase 1 screens
	 * read — nothing is fabricated client-side and no metric has an
	 * undefined business meaning.
	 *
	 * @return WP_REST_Response
	 */
	public function get_dashboard_stats(): WP_REST_Response {
		$representative_ids = $this->representative_user_ids();

		$reps_active        = 0;
		$reps_fully_verified = 0;
		$reps_pending_guard = 0;
		$commissions_total  = 0;
		$remain_total       = 0;

		foreach ( $representative_ids as $rep_id ) {
			if ( 'yes' === get_user_meta( (int) $rep_id, 'synergy_enable_selling', true ) ) {
				$reps_active++;
			}
			if ( $this->representative_fully_verified( (int) $rep_id ) ) {
				$reps_fully_verified++;
			}
			if ( $this->representative_has_pending_verification( (int) $rep_id ) ) {
				$reps_pending_guard++;
			}
			$commissions_total += (float) $this->representative_metric( (int) $rep_id, 'commissions_total' );
			$remain_total      += (float) $this->representative_metric( (int) $rep_id, 'remain' );
		}

		$withdraws = $this->withdraw_aggregates();

		$data = [
			'representatives' => [
				'total'           => count( $representative_ids ),
				'active'          => $reps_active,
				'fully_verified'  => $reps_fully_verified,
				'pending_verify'  => $reps_pending_guard,
				'commissions'     => (float) $commissions_total,
				'remain'          => (float) $remain_total,
			],
			'withdraws'       => $withdraws,
		];

		return rest_ensure_response( $data );
	}

	/**
	 * GET /representatives — paged/searchable list.
	 *
	 * Same selection basis as the stabilized legacy list (the representative
	 * role registered by the plugin), with true SQL pagination instead of
	 * fetch-all-then-slice.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function get_representatives( WP_REST_Request $request ): WP_REST_Response {
		$page     = max( 1, (int) $request->get_param( 'page' ) );
		$per_page = max( 1, (int) $request->get_param( 'per_page' ) );
		$search   = (string) $request->get_param( 'search' );
		$orderby  = (string) $request->get_param( 'orderby' );
		$order    = 'asc' === strtolower( (string) $request->get_param( 'order' ) ) ? 'ASC' : 'DESC';

		$args = [
			'role'   => 'representative',
			'number' => $per_page,
			'paged'  => $page,
			'orderby' => $orderby,
			'order'  => $order,
			'fields' => 'all',
		];
		if ( 'pending' === (string) $request->get_param( 'verification' ) ) {
			$args['meta_query'] = [
				'relation' => 'OR',
				[
					'key'     => 'representative_personal_verify_status',
					'value'   => 'submitted',
					'compare' => '=',
				],
				[
					'key'     => 'representative_address_verify_status',
					'value'   => 'submitted',
					'compare' => '=',
				],
			];
		}
		if ( 'unsubmitted' === (string) $request->get_param( 'verification' ) ) {
			$args['meta_query'] = [
				'relation' => 'AND',
				[
					'relation' => 'OR',
					[
						'key'     => 'representative_personal_verify_status',
						'compare' => 'NOT EXISTS',
					],
					[
						'key'     => 'representative_personal_verify_status',
						'value'   => '',
						'compare' => '=',
					],
				],
				[
					'relation' => 'OR',
					[
						'key'     => 'representative_address_verify_status',
						'compare' => 'NOT EXISTS',
					],
					[
						'key'     => 'representative_address_verify_status',
						'value'   => '',
						'compare' => '=',
					],
				],
			];
		}
		if ( '' !== $search ) {
			$args['search'] = '*' . $search . '*';
			// WP masks search to configured columns; also search display
			// name explicitly (mirrors the legacy screen's columns).
			$args['search_columns'] = [ 'user_login', 'user_email', 'display_name' ];
		}
		if ( ! function_exists( 'get_users' ) ) {
			// Test-harness friendliness mirrors the production stubs; the
			// production path always defines get_users() via WP_User_Query.
			return new WP_Error( 'sma_admin_rest_env', 'Users API unavailable.', [ 'status' => 500 ] );
		}
		$query = new \WP_User_Query( $args );
		$total = (int) $query->get_total();

		$items = [];
		foreach ( $query->get_results() as $user ) {
			$items[] = $this->representative_row( $user->ID, $user );
		}

		$response = rest_ensure_response(
			[
				'items'    => $items,
				'total'    => $total,
				'page'     => $page,
				'per_page' => $per_page,
				'total_pages' => (int) ceil( $total / $per_page ),
			]
		);
		return $response;
	}

	/**
	 * GET /representatives/{id}.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_representative( WP_REST_Request $request ) {
		$id = (int) $request->get_param( 'id' );
		$user = get_user_by( 'ID', $id );
		if ( ! $user ) {
			return new WP_Error( 'sma_admin_rest_not_found', 'Representative not found.', [ 'status' => 404 ] );
		}

		$row                    = $this->representative_row( $id, $user, true );
		$row['personal_info']   = $this->safe_meta_array( $id, 'representative_personal_info' );
		$row['address_info']    = $this->safe_meta_array( $id, 'representative_address_info' );
		$row['confirmations']   = [
			'personal_verify_status' => (string) get_user_meta( $id, 'representative_personal_verify_status', true ),
			'address_verify_status'  => (string) get_user_meta( $id, 'representative_address_verify_status', true ),
			'id_verify_status'       => (string) get_user_meta( $id, 'representative_id_verify_status', true ),
			'company_verify_status'  => (string) get_user_meta( $id, 'representative_company_verify_status', true ),
			'docs_approve'           => (string) get_user_meta( $id, 'representative_docs_approve', true ),
		];

		return rest_ensure_response( $row );
	}

	/**
	 * GET /withdraws — paged list. Uses the REAL meta key
	 * representative_withdraw_status (the legacy screen's 'withdraw_status'
	 * filter predates Phase 2 and is dead code we deliberately do not copy).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function get_withdraws( WP_REST_Request $request ): WP_REST_Response {
		$page     = max( 1, (int) $request->get_param( 'page' ) );
		$per_page = max( 1, (int) $request->get_param( 'per_page' ) );
		$status   = (int) $request->get_param( 'status' );
		$user_id  = (int) $request->get_param( 'user_id' );
		$order    = 'asc' === strtolower( (string) $request->get_param( 'order' ) ) ? 'ASC' : 'DESC';

		$query_args = [
			'post_type'      => 'rep_withdraw_type',
			'post_status'    => 'publish',
			'posts_per_page' => $per_page,
			'paged'          => $page,
			'orderby'        => 'post_date',
			'order'          => $order,
			'fields'         => 'all',
		];

		$meta_query = [];
		if ( array_key_exists( 'status', $request->get_params() ) && in_array( $status, self::WITHDRAW_STATUS_IDS, true ) ) {
			$meta_query[] = [
				'key'     => 'representative_withdraw_status',
				'value'   => $status,
				'compare' => '=',
				'type'    => 'NUMERIC',
			];
		}
		if ( $user_id > 0 ) {
			$meta_query[] = [
				'key'     => 'representative_withdraw_user',
				'value'   => $user_id,
				'compare' => '=',
				'type'    => 'NUMERIC',
			];
		}
		if ( ! empty( $meta_query ) ) {
			$query_args['meta_query'] = $meta_query;
		}

		$query = new \WP_Query( $query_args );
		$total = (int) $query->found_posts;

		$items = [];
		foreach ( $query->posts as $post ) {
			$items[] = $this->withdraw_row( $post );
		}

		return rest_ensure_response(
			[
				'items'    => $items,
				'total'    => $total,
				'page'     => $page,
				'per_page' => $per_page,
				'total_pages' => (int) ceil( $total / $per_page ),
			]
		);
	}

	/**
	 * GET /commissions/orders — completed orders of one representative with
	 * the PHP-computed commission per order (the financial authority stays
	 * get_customer_order_commission()).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_commission_orders( WP_REST_Request $request ) {
		$page     = max( 1, (int) $request->get_param( 'page' ) );
		$per_page = max( 1, (int) $request->get_param( 'per_page' ) );
		$user_id  = (int) $request->get_param( 'user_id' );

		if ( $user_id < 1 ) {
			return new WP_Error( 'sma_admin_rest_invalid_user', 'A representative user_id is required.', [ 'status' => 400 ] );
		}

		// R-16 (HPOS): read the customer's completed orders through
		// wc_get_orders() (works on HPOS custom order tables and legacy
		// post storage). The previous get_posts() meta_key query returned
		// nothing on HPOS sites.
		$orders = [];
		if ( function_exists( 'wc_get_orders' ) ) {
			$orders = wc_get_orders(
				[
					'limit'    => $per_page,
					'page'     => $page,
					'customer' => $user_id,
					'status'   => [ 'completed' ],
					'orderby'  => 'date',
					'order'    => 'DESC',
					'return'   => 'ids',
				]
			);
		}

		$items = [];
		foreach ( (array) $orders as $order_id ) {
			$order = function_exists( 'wc_get_order' ) ? wc_get_order( (int) $order_id ) : null;
			if ( ! $order ) {
				continue;
			}
			$items[] = [
				'order_id'   => (int) $order->get_id(),
				'date'       => (string) $order->get_date_created() ? $order->get_date_created()->date( 'c' ) : '',
				'total'      => (float) $order->get_total(),
				'commission' => (float) get_customer_order_commission( $order->get_id() ),
				'items'      => $this->order_item_rows( $order ),
			];
		}

		return rest_ensure_response(
			[
				'items'    => $items,
				'page'     => $page,
				'per_page' => $per_page,
			]
		);
	}

	/**
	 * GET /commissions/settings.
	 *
	 * @return WP_REST_Response
	 */
	public function get_commission_settings(): WP_REST_Response {
		return rest_ensure_response(
			[
				'settings' => $this->commission_settings_rows(),
				'types'    => self::COMMISSION_TYPES,
			]
		);
	}

	/**
	 * POST /commissions/settings.
	 *
	 * Full-replace write of { term_id: {group,type,amount,min} } — the exact
	 * schema and write site of the existing product-settings POST template,
	 * hardened: unknown term ids rejected, type whitelisted to
	 * fixed/percent, amount/min numeric non-negative; ANY invalid entry
	 * rejects the whole write (fail-closed, no partial state).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function save_commission_settings( WP_REST_Request $request ) {
		$raw = $request->get_param( 'settings' );
		if ( ! is_array( $raw ) ) {
			return new WP_Error( 'sma_admin_rest_invalid_settings', 'Invalid settings payload.', [ 'status' => 400 ] );
		}

		// Authoritative term inventory (product_cat) — unknown keys rejected.
		$valid_term_ids = $this->product_category_ids();
		$validated = [];
		foreach ( $raw as $key => $entry ) {
			$term_id = (int) $key;
			if ( $term_id < 1 || ! in_array( $term_id, $valid_term_ids, true ) ) {
				return new WP_Error( 'sma_admin_rest_invalid_term', 'Unknown product category: ' . (int) $term_id, [ 'status' => 400 ] );
			}
			if ( ! is_array( $entry ) ) {
				return new WP_Error( 'sma_admin_rest_invalid_settings', 'Invalid settings payload.', [ 'status' => 400 ] );
			}
			$type = (string) ( $entry['type'] ?? '' );
			if ( ! in_array( $type, self::COMMISSION_TYPES, true ) ) {
				return new WP_Error( 'sma_admin_rest_invalid_type', 'Invalid commission type for category ' . $term_id . '.', [ 'status' => 400 ] );
			}
			$amount = $entry['amount'] ?? null;
			$min    = $entry['min'] ?? null;
			if ( ! is_numeric( $amount ) || (float) $amount < 0 ) {
				return new WP_Error( 'sma_admin_rest_invalid_amount', 'Invalid commission amount for category ' . $term_id . '.', [ 'status' => 400 ] );
			}
			if ( ! is_numeric( $min ) || (float) $min < 0 ) {
				return new WP_Error( 'sma_admin_rest_invalid_min', 'Invalid minimum for category ' . $term_id . '.', [ 'status' => 400 ] );
			}
			$validated[ (string) $term_id ] = [
				'group'  => $term_id,
				'type'   => $type,
				'amount' => (float) $amount,
				'min'    => (float) $min,
			];
		}

		if ( ! function_exists( 'update_option' ) ) {
			return new WP_Error( 'sma_admin_rest_env', 'Options API unavailable.', [ 'status' => 500 ] );
		}
		update_option( 'representative-product-settings', $validated, false );

		return rest_ensure_response(
			[
				'saved'    => true,
				'settings' => $this->commission_settings_rows(),
			]
		);
	}

	/**
	 * GET /products — paged product list (read-side for the Products
	 * module; mutations reuse the existing synergy/v1/updateproduct family).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function get_products( WP_REST_Request $request ): WP_REST_Response {
		$page     = max( 1, (int) $request->get_param( 'page' ) );
		$per_page = max( 1, (int) $request->get_param( 'per_page' ) );
		$search   = (string) $request->get_param( 'search' );

		$items = $this->product_rows( $page, $per_page, $search );
		$total = count( $this->product_ids( $search ) );

		return rest_ensure_response(
			[
				'items'    => $items,
				'total'    => $total,
				'page'     => $page,
				'per_page' => $per_page,
				'total_pages' => (int) ceil( $total / $per_page ),
			]
		);
	}

	/* --------------------------------------------------------------------
	 * Callbacks: writes
	 * ------------------------------------------------------------------ */

	/**
	 * POST /withdraws/{id}/status.
	 *
	 * Strict administrative status write. The target must be an existing
	 * rep_withdraw_type post; the status must exist in the authoritative
	 * 1..4 vocabulary; nothing else on the record is touched.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function set_withdraw_status( WP_REST_Request $request ) {
		return $this->apply_withdraw_decision(
			(int) $request->get_param( 'id' ),
			(int) $request->get_param( 'status' ),
			(string) ( $request->get_param( 'reason' ) ? $request->get_param( 'reason' ) : '' )
		);
	}

	/**
	 * Applies ONE administrative decision to a withdraw request.
	 *
	 * Shared body of both decision routes (`/withdraws/{id}` and
	 * `/withdraws/{id}/status`). It writes the status, the decision reason and
	 * the deciding administrator, and never touches the amount, the owner or
	 * the submitted text (PO-WITHDRAWAL-01).
	 *
	 * @param int    $id     Withdraw post id.
	 * @param int    $status Target status (1..4).
	 * @param string $reason Optional decision reason.
	 * @return WP_REST_Response|WP_Error
	 */
	private function apply_withdraw_decision( int $id, int $status, string $reason = '' ) {
		$target = get_post( $id );
		if ( ! $target || 'rep_withdraw_type' !== $target->post_type ) {
			return new WP_Error( 'sma_admin_rest_not_found', 'Withdraw request not found.', [ 'status' => 404 ] );
		}

		if ( ! in_array( $status, self::WITHDRAW_STATUS_IDS, true ) ) {
			return new WP_Error( 'sma_admin_rest_invalid_status', 'Invalid withdraw status.', [ 'status' => 400 ] );
		}

		if ( ! function_exists( 'update_post_meta' ) ) {
			return new WP_Error( 'sma_admin_rest_env', 'Meta API unavailable.', [ 'status' => 500 ] );
		}
		$previous = (int) get_post_meta( $id, 'representative_withdraw_status', true );
		$owner    = (int) get_post_meta( $id, 'representative_withdraw_user', true );
		$amount   = (string) get_post_meta( $id, 'representative_withdraw_amount', true );

		// Idempotence guard: a repeated decision is not a new event.
		if ( $previous === $status ) {
			return new WP_Error(
				'sma_admin_rest_withdraw_no_change',
				__( 'The withdraw request already has this status.', 'synergy-ma-trans' ),
				[ 'status' => 409 ]
			);
		}

		$reason = sanitize_text_field( $reason );

		update_post_meta( $id, 'representative_withdraw_status', $status );
		if ( '' !== $reason ) {
			update_post_meta( $id, 'representative_withdraw_decision_reason', $reason );
		}
		update_post_meta( $id, 'representative_withdraw_decided_by', (int) get_current_user_id() );
		update_post_meta( $id, 'representative_withdraw_decided_at', current_time( 'mysql' ) );

		// Durable administration audit (OD-L8): status changes are
		// administrative actions on a financial record. No sensitive data.
		if ( class_exists( '\SMA\Core\Audit\AdminAudit' ) ) {
			try {
				\SMA\Core\Audit\AdminAudit::record(
					'withdraw.status_changed',
					'representative_withdraw',
					(string) $id,
					[
						'owner'           => $owner,
						'status'          => $status,
						'previous_status' => $previous,
						'has_reason'      => '' !== $reason,
					],
					0,
					(int) get_current_user_id()
				);
			} catch ( \Throwable $error ) {
				unset( $error ); // Audit must never break the status write.
			}
		}

		$labels = function_exists( 'get_withdraw_status_list' ) ? get_withdraw_status_list() : [];

		return rest_ensure_response(
			[
				'id'     => $id,
				'owner'  => $owner,
				'amount' => $amount, // untouched original value
				'status' => $status,
				'label'  => isset( $labels[ $status ] ) ? (string) $labels[ $status ] : '',
				'reason' => $reason,
			]
		);
	}

	/**
	 * POST /withdraws/{id} — administrative DECISION (PO-WITHDRAWAL-01).
	 *
	 * The administrator may approve or reject a request. The amount, the owner
	 * and the submitted text belong to the original request and are immutable:
	 * a payload that carries any of them is REFUSED (400), never silently
	 * ignored, so a caller cannot believe an edit happened. A user who wants a
	 * different amount submits a new request.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function update_withdraw( WP_REST_Request $request ) {
		foreach ( self::WITHDRAW_IMMUTABLE_FIELDS as $field ) {
			if ( null !== $request->get_param( $field ) ) {
				return new WP_Error(
					'sma_admin_rest_withdraw_immutable',
					sprintf(
						/* translators: %s: rejected field name. */
						__( 'The field "%s" of a withdraw request is immutable. Only the decision (approve or reject) can be recorded; a different amount needs a new request.', 'synergy-ma-trans' ),
						$field
					),
					[ 'status' => 400 ]
				);
			}
		}

		return $this->apply_withdraw_decision(
			(int) $request->get_param( 'id' ),
			(int) $request->get_param( 'status' ),
			(string) ( $request->get_param( 'reason' ) ? $request->get_param( 'reason' ) : '' )
		);
	}

	/* --------------------------------------------------------------------
	 * Reading primitives (thin, testable)
	 * ------------------------------------------------------------------ */

	/**
	 * IDs of every representative-role user.
	 *
	 * @return int[]
	 */
	public function representative_user_ids(): array {
		if ( ! class_exists( 'WP_User_Query' ) ) {
			return [];
		}
		$query = new \WP_User_Query(
			[
				'role'   => 'representative',
				'number' => - 1,
				'fields' => 'ID',
			]
		);
		return array_map( 'intval', $query->get_results() );
	}

	/**
	 * One representative row's payload (detail flag adds deeper data).
	 *
	 * @param int          $user_id           User ID.
	 * @param object|null  $user              User object.
	 * @param bool         $with_financials   Whether to compute the (heavier) metrics.
	 * @return array
	 */
	public function representative_row( int $user_id, $user = null, bool $with_financials = true ): array {
		$row = [
			'id'              => $user_id,
			'display_name'    => (string) ( $user->display_name ?? '' ),
			'user_login'      => (string) ( $user->user_login ?? '' ),
			'user_email'      => (string) ( $user->user_email ?? '' ),
			'roles'           => is_object( $user ) && isset( $user->roles ) && is_array( $user->roles ) ? array_values( $user->roles ) : [],
			'registered'      => (string) ( $user->user_registered ?? '' ),
			'selling'         => 'yes' === get_user_meta( $user_id, 'synergy_enable_selling', true ),
			'status'          => (string) get_user_meta( $user_id, 'synergy_enable_selling', true ),
			'docs_approve'    => (string) get_user_meta( $user_id, 'representative_docs_approve', true ),
			'personal_verify_status' => (string) get_user_meta( $user_id, 'representative_personal_verify_status', true ),
			'address_verify_status'  => (string) get_user_meta( $user_id, 'representative_address_verify_status', true ),
			'fully_verified'  => $this->representative_fully_verified( $user_id ),
			'pending_verify'  => $this->representative_has_pending_verification( $user_id ),
		];

		if ( $with_financials ) {
			$row['metrics'] = [
				'completed_orders' => $this->representative_metric( $user_id, 'completed_orders' ),
				'commissions_total' => $this->representative_metric( $user_id, 'commissions_total' ),
				'withdraws_total'  => $this->representative_metric( $user_id, 'withdraws_total' ),
				'remain'           => $this->representative_metric( $user_id, 'remain' ),
			];
		}

		return $row;
	}

	/**
	 * The PHP-authoritative per-representative metrics (no JS recompute).
	 *
	 * @param int    $user_id User ID.
	 * @param string $metric  Metric key.
	 * @return float|int
	 */
	public function representative_metric( int $user_id, string $metric ) {
		switch ( $metric ) {
			case 'completed_orders':
				return function_exists( 'get_customer_total_completed_order' ) ? (float) get_customer_total_completed_order( $user_id ) : 0;
			case 'commissions_total':
				return function_exists( 'get_customer_total_commission' ) ? (float) get_customer_total_commission( $user_id ) : 0;
			case 'withdraws_total':
				return function_exists( 'get_customer_total_withdraws' ) ? (float) get_customer_total_withdraws( $user_id ) : 0;
			case 'remain':
				return function_exists( 'get_representative_remain' ) ? (float) get_representative_remain( $user_id ) : 0;
		}
		return 0;
	}

	/**
	 * Fully-verified definition: the exact triple the legacy sell-toggle
	 * gate checks (id + address + company == 'verified').
	 *
	 * @param int $user_id User ID.
	 * @return bool
	 */
	public function representative_fully_verified( int $user_id ): bool {
		return 'verified' === (string) get_user_meta( $user_id, 'representative_id_verify_status', true )
			&& 'verified' === (string) get_user_meta( $user_id, 'representative_address_verify_status', true )
			&& 'verified' === (string) get_user_meta( $user_id, 'representative_company_verify_status', true );
	}

	/**
	 * Pending-verification definition: same criteria as the legacy
	 * awaiting-mod counter (personal OR address == 'submitted').
	 *
	 * @param int $user_id User ID.
	 * @return bool
	 */
	public function representative_has_pending_verification( int $user_id ): bool {
		return ( 'submitted' === (string) get_user_meta( $user_id, 'representative_personal_verify_status', true ) )
			|| ( 'submitted' === (string) get_user_meta( $user_id, 'representative_address_verify_status', true ) );
	}

	/**
	 * One withdraw row's payload.
	 *
	 * @param object $post WP_Post (or ARRAY_A row for harness simplicity —
	 *                     object/public-field structures only).
	 * @return array
	 */
	public function withdraw_row( $post ): array {
		$id      = is_object( $post ) ? (int) $post->ID : (int) ( $post['ID'] ?? 0 );
		$date    = is_object( $post ) ? (string) $post->post_date : (string) ( $post['post_date'] ?? '' );
		$author  = is_object( $post ) ? (int) $post->post_author : (int) ( $post['post_author'] ?? 0 );
		$status  = (string) get_post_meta( $id, 'representative_withdraw_status', true );
		$user_id = (string) get_post_meta( $id, 'representative_withdraw_user', true );
		$amount  = (string) get_post_meta( $id, 'representative_withdraw_amount', true );

		$withdraw_user = '' !== $user_id ? get_user_by( 'ID', (int) $user_id ) : false;
		$labels        = function_exists( 'get_withdraw_status_list' ) ? get_withdraw_status_list() : [];
		$status_key    = ctype_digit( $status ) ? (int) $status : 0;
		$decided_by    = (int) get_post_meta( $id, 'representative_withdraw_decided_by', true );
		$decided_user  = $decided_by > 0 ? get_user_by( 'ID', $decided_by ) : false;

		return [
			'id'           => $id,
			'date'         => $date,
			'amount'       => is_numeric( $amount ) ? (float) $amount : 0.0,
			'status'       => $status_key,
			'status_label' => $withdraw_user && isset( $labels[ $status_key ] ) ? (string) $labels[ $status_key ] : ( isset( $labels[ $status_key ] ) ? (string) $labels[ $status_key ] : '' ),
			'user'         => [
				'id'           => (int) $user_id,
				'display_name' => $withdraw_user ? (string) $withdraw_user->display_name : '',
			],
			'description'  => (string) get_post_meta( $id, 'representative_withdraw_description', true ),
			/* PO-WITHDRAWAL-01 / AUD-07: the stored decision and its history
			 * are shown to the operator, never only kept in the database. */
			'decision'     => [
				'reason'          => (string) get_post_meta( $id, 'representative_withdraw_decision_reason', true ),
				'decided_by'      => $decided_by,
				'decided_by_name' => $decided_user ? (string) $decided_user->display_name : '',
				'decided_at'      => (string) get_post_meta( $id, 'representative_withdraw_decided_at', true ),
			],
			'history'      => $this->withdraw_history( $id ),
		];
	}

	/**
	 * Status-change history of one withdraw request, oldest first (AUD-07).
	 *
	 * Reads the append-only administration audit written by
	 * apply_withdraw_decision(). Only existing records are returned; this
	 * method never invents an event.
	 *
	 * @param int $id Withdraw post id.
	 * @return array[]
	 */
	public function withdraw_history( int $id ): array {
		if ( $id < 1 || ! class_exists( '\SMA\Core\Audit\AdminAudit' ) ) {
			return [];
		}
		global $wpdb;
		if ( ! is_object( $wpdb ) || ! method_exists( $wpdb, 'get_results' ) ) {
			return [];
		}

		try {
			$result = \SMA\Core\Audit\AdminAudit::query(
				[
					'event'       => 'withdraw.status_changed',
					'entity_type' => 'representative_withdraw',
					'entity_id'   => (string) $id,
					'per_page'    => 50,
				]
			);
		} catch ( \Throwable $error ) {
			unset( $error );
			return [];
		}

		$labels = function_exists( 'get_withdraw_status_list' ) ? get_withdraw_status_list() : [];
		$rows   = [];

		foreach ( array_reverse( $result['items'] ?? [] ) as $item ) {
			$detail = is_array( $item['detail'] ?? null ) ? $item['detail'] : [];
			$status = (int) ( $detail['status'] ?? 0 );
			$prev   = (int) ( $detail['previous_status'] ?? 0 );
			$actor  = (int) ( $item['actor_id'] ?? 0 );
			$user   = $actor > 0 ? get_user_by( 'ID', $actor ) : false;

			$rows[] = [
				'status'          => $status,
				'status_label'    => isset( $labels[ $status ] ) ? (string) $labels[ $status ] : '',
				'previous_status' => $prev,
				'previous_label'  => isset( $labels[ $prev ] ) ? (string) $labels[ $prev ] : '',
				'actor_id'        => $actor,
				'actor_name'      => $user ? (string) $user->display_name : '',
				'has_reason'      => ! empty( $detail['has_reason'] ),
				'at'              => (string) ( $item['created_at'] ?? '' ),
			];
		}

		return $rows;
	}

	/**
	 * Withdraw aggregates for the dashboard: count + amount per status 1..4
	 * (authoritative vocabulary keys only).
	 *
	 * @return array<string, array<int, int|float>>
	 */
	public function withdraw_aggregates(): array {
		$posts = get_posts(
			[
				'numberposts' => - 1,
				'post_type'   => 'rep_withdraw_type',
				'post_status' => 'publish',
			]
		);

		$counts     = array_fill_keys( self::WITHDRAW_STATUS_IDS, 0 );
		$amounts    = array_fill_keys( self::WITHDRAW_STATUS_IDS, 0.0 );
		$processing = 0.0;

		foreach ( $posts as $post ) {
			$status = ctype_digit( (string) get_post_meta( $post->ID, 'representative_withdraw_status', true ) )
				? (int) get_post_meta( $post->ID, 'representative_withdraw_status', true )
				: 0;
			$amount = get_post_meta( $post->ID, 'representative_withdraw_amount', true );
			$value  = is_numeric( $amount ) ? (float) $amount : 0.0;

			if ( in_array( $status, self::WITHDRAW_STATUS_IDS, true ) ) {
				$counts[ $status ]++;
				$amounts[ $status ] += $value;
			}
			if ( in_array( $status, [ 1, 2 ], true ) ) {
				$processing += $value;
			}
		}

		return [
			'counts'     => $counts,
			'amounts'    => $amounts,
			'processing' => $processing,
		];
	}

	/**
	 * Commission settings rows joined with the product_cat term inventory.
	 *
	 * @return array[]
	 */
	public function commission_settings_rows(): array {
		$option = get_option( 'representative-product-settings', [] );
		if ( ! is_array( $option ) ) {
			$option = [];
		}

		$rows = [];
		foreach ( $this->product_category_ids() as $term_id ) {
			$config   = isset( $option[ (string) $term_id ] ) && is_array( $option[ (string) $term_id ] )
				? $option[ (string) $term_id ]
				: ( isset( $option[ $term_id ] ) && is_array( $option[ $term_id ] ) ? $option[ $term_id ] : [] );
			$rows[] = [
				'term_id' => $term_id,
				'name'    => $this->product_category_name( $term_id ),
				'type'    => isset( $config['type'] ) ? (string) $config['type'] : '',
				'amount'  => isset( $config['amount'] ) && is_numeric( $config['amount'] ) ? (float) $config['amount'] : 0.0,
				'min'     => isset( $config['min'] ) && is_numeric( $config['min'] ) ? (float) $config['min'] : 0.0,
			];
		}
		return $rows;
	}

	/**
	 * All product_cat term ids (id order).
	 *
	 * @return int[]
	 */
	public function product_category_ids(): array {
		if ( ! function_exists( 'get_terms' ) ) {
			return [];
		}
		$terms = get_terms(
			[
				'taxonomy'   => 'product_cat',
				'orderby'    => 'id',
				'order'      => 'asc',
				'hide_empty' => false,
			]
		);
		if ( ! is_array( $terms ) ) {
			return [];
		}
		return array_map(
			static function ( $term ) {
				return (int) ( is_object( $term ) ? $term->term_id : $term );
			},
			$terms
		);
	}

	/**
	 * One product_cat term name (or empty string).
	 *
	 * @param int $term_id Term id.
	 * @return string
	 */
	public function product_category_name( int $term_id ): string {
		if ( ! function_exists( 'get_term' ) ) {
			return '';
		}
		$term = get_term( $term_id, 'product_cat' );
		return ( $term && ! is_wp_error( $term ) ) ? (string) $term->name : '';
	}

	/**
	 * Product listings primitives (kept small + guarded for the harness).
	 *
	 * @param int    $page     Page.
	 * @param int    $per_page Per page.
	 * @param string $search   Name search.
	 * @return array[]
	 */
	public function product_rows( int $page, int $per_page, string $search ): array {
		if ( ! function_exists( 'wc_get_products' ) ) {
			return [];
		}
		$args = [
			'status' => [ 'publish' ],
			'limit'  => $per_page,
			'offset' => ( $page - 1 ) * $per_page,
			'orderby' => 'date',
			'order'  => 'DESC',
		];
		if ( '' !== $search ) {
			$args['like'] = $search;
		}
		$products = wc_get_products( $args );

		$rows = [];
		foreach ( $products as $product ) {
			$post_id = method_exists( $product, 'get_id' ) ? (int) $product->get_id() : 0;
			$author  = $post_id > 0 ? (int) get_post_field( 'post_author', $post_id ) : 0;
			$author_user = $author > 0 ? get_user_by( 'ID', $author ) : false;
			$rows[]  = [
				'id'            => $post_id,
				'name'          => method_exists( $product, 'get_name' ) ? (string) $product->get_name() : '',
				'type'          => method_exists( $product, 'get_type' ) ? (string) $product->get_type() : '',
				'price'         => method_exists( $product, 'get_price' ) ? (float) $product->get_price() : 0.0,
				'sale_price'    => method_exists( $product, 'get_sale_price' ) ? (float) $product->get_sale_price() : 0.0,
				'regular_price' => method_exists( $product, 'get_regular_price' ) ? (float) $product->get_regular_price() : 0.0,
				'stock_status'  => $post_id > 0 && function_exists( 'get_post_meta' ) ? (string) ( method_exists( $product, 'get_stock_status' ) ? $product->get_stock_status() : '' ) : '',
				'author'        => [
					'id'           => $author,
					'display_name' => $author_user ? (string) $author_user->display_name : '',
				],
				'update_by_bot' => (int) ( $post_id > 0 ? get_post_meta( $post_id, 'update_by_bot', true ) : 0 ),
			];
		}
		return $rows;
	}

	/**
	 * Product id listing helper.
	 *
	 * @param string $search Search string (optional).
	 * @return int[]
	 */
	public function product_ids( string $search = '' ): array {
		if ( ! function_exists( 'wc_get_products' ) ) {
			return [];
		}
		$args = [ 'limit' => - 1, 'status' => [ 'publish' ] ];
		if ( '' !== $search ) {
			$args['like'] = $search;
		}
		$products = wc_get_products( $args );
		$ids      = [];
		foreach ( $products as $product ) {
			$ids[] = (int) $product->get_id();
		}
		return $ids;
	}

	/**
	 * Order item rows joined to the commission driver data (read-only).
	 *
	 * @param object $order WC_Order.
	 * @return array[]
	 */
	public function order_item_rows( $order ): array {
		$rows = [];
		if ( ! is_object( $order ) || ! method_exists( $order, 'get_items' ) ) {
			return $rows;
		}
		foreach ( $order->get_items() as $item ) {
			$rows[] = [
				'name'     => (string) $item->get_name(),
				'quantity' => (int) $item->get_quantity(),
				'total'    => (float) $item->get_total(),
			];
		}
		return $rows;
	}

	/**
	 * Fetches one user meta value that should be an array (harness-safe).
	 *
	 * @param int    $user_id User id.
	 * @param string $key     Meta key.
	 * @return array
	 */
	public function safe_meta_array( int $user_id, string $key ): array {
		$value = get_user_meta( $user_id, $key, true );
		return is_array( $value ) ? $value : [];
	}
}
