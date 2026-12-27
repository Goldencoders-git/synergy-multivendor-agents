<?php
/**
 * Ecosystem administration read model (Global Administrator app).
 *
 * The React application needs to SEE the rest of the approved ecosystem
 * (Principals, Marketers, Affiliates, agreements, module state, settings).
 * The commercial domain already stores those records, but its REST routes
 * are participant-scoped (`require_participant` + ownership narrowing
 * inside the services), so an Administrator cannot use them to obtain an
 * ecosystem-wide view. This controller adds ADMIN-ONLY, READ-ONLY
 * projections over the SAME data structures. It performs no business
 * operation and writes nothing:
 *
 *   - no agreement, assignment, enrollment or settlement record is created
 *     or mutated here;
 *   - every route is gated by `manage_options` (AccessManager, fail-closed);
 *   - every value comes from an existing WordPress/WooCommerce record, so
 *     no metric is invented.
 *
 * Registered from inside AdminRestApi::register_routes(), so the plugin's
 * rest_api_init registration count stays unchanged.
 *
 * Routes (namespace sma-admin/v1):
 *   GET /ecosystem/summary     aggregate counts for the dashboard
 *   GET /ecosystem/agreements  agreement list across categories
 *   GET /ecosystem/marketers   marketer profiles (read-only)
 *   GET /ecosystem/affiliates  affiliate profiles (read-only)
 *   GET /ecosystem/settings    effective representative defaults + modules + payment gateway view
 *   POST /ecosystem/settings/payment-gateway  adapter selection + write-only callback secret
 *   POST /ecosystem/settings/representative-defaults  representative defaults layer write
 *   GET /ecosystem/audit       read-only Principal-administration audit trail
 *
 * @package SMA\AdminApp
 */

namespace SMA\AdminApp;

use WP_Error;
use WP_REST_Server;
use SMA\Core\Access\AccessManager;
use SMA\Commercial\Shared\CommercialGateway;
use SMA\Commercial\Settlement\PaymentGatewaySettings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class EcosystemAdminApi.
 */
final class EcosystemAdminApi {

	/**
	 * Shared admin namespace.
	 */
	const NAMESPACE_V1 = AdminRestApi::NAMESPACE_V1;

	/**
	 * Hard ceiling for the unpaged profile projections.
	 */
	const PROFILE_LIMIT = 500;

	/** @var AdminRestApi */
	private $admin;

	/** @var CommercialGateway|null */
	private $gateway;

	/**
	 * @param AdminRestApi|null           $admin   Shared reading primitives.
	 * @param CommercialGateway|null      $gateway Commercial gateway (optional).
	 */
	public function __construct( AdminRestApi $admin = null, CommercialGateway $gateway = null ) {
		$this->admin   = $admin instanceof AdminRestApi ? $admin : new AdminRestApi();
		$this->gateway = $gateway instanceof CommercialGateway
			? $gateway
			: ( class_exists( CommercialGateway::class ) ? new CommercialGateway() : null );
	}

	/**
	 * Register the read-only routes.
	 *
	 * @return void
	 */
	public function register_routes() {
		register_rest_route(
			self::NAMESPACE_V1,
			'/ecosystem/summary',
			[
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => [ $this, 'summary' ],
				'permission_callback' => [ $this, 'require_admin' ],
				'args'                => [],
			]
		);

		register_rest_route(
			self::NAMESPACE_V1,
			'/ecosystem/agreements',
			[
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => [ $this, 'agreements' ],
				'permission_callback' => [ $this, 'require_admin' ],
				'args'                => [
					'page'     => [
						'type'              => 'integer',
						'default'           => 1,
						'minimum'           => 1,
						'sanitize_callback' => 'absint',
					],
					'per_page' => [
						'type'              => 'integer',
						'default'           => 10,
						'minimum'           => 1,
						'maximum'           => 100,
						'sanitize_callback' => 'absint',
					],
					'category' => [
						'type'    => 'string',
						'default' => '',
						'enum'    => [ '', 'representatives', 'affiliates', 'marketers' ],
					],
					'status'   => [
						'type'    => 'string',
						'default' => '',
						'enum'    => [ '', 'active', 'suspended', 'expired', 'terminated' ],
					],
				],
			]
		);

		register_rest_route(
			self::NAMESPACE_V1,
			'/ecosystem/marketers',
			[
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => [ $this, 'marketers' ],
				'permission_callback' => [ $this, 'require_admin' ],
				'args'                => [ 'search' => $this->search_arg() ],
			]
		);

		register_rest_route(
			self::NAMESPACE_V1,
			'/ecosystem/affiliates',
			[
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => [ $this, 'affiliates' ],
				'permission_callback' => [ $this, 'require_admin' ],
				'args'                => [ 'search' => $this->search_arg() ],
			]
		);

		register_rest_route(
			self::NAMESPACE_V1,
			'/ecosystem/settings',
			[
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => [ $this, 'settings' ],
				'permission_callback' => [ $this, 'require_admin' ],
				'args'                => [],
			]
		);

		// Final Release Readiness: payment gateway adapter selection and
		// write-only callback secret. Admin-gated, validated, audited; the
		// secret value is never returned. No real provider is shipped.
		register_rest_route(
			self::NAMESPACE_V1,
			'/ecosystem/settings/payment-gateway',
			[
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'save_payment_gateway' ],
				'permission_callback' => [ $this, 'require_admin' ],
				'args'                => [
					'adapter'         => [
						'type'              => 'string',
						'required'          => true,
						'sanitize_callback' => 'sanitize_key',
					],
					'callback_secret' => [
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => 'sanitize_text_field',
					],
					'clear_secret'    => [
						'type'              => 'boolean',
						'default'           => false,
						'sanitize_callback' => 'rest_sanitize_boolean',
					],
				],
			]
		);

		// PO-ADMIN-02: representative defaults are writable per layer.
		register_rest_route(
			self::NAMESPACE_V1,
			'/ecosystem/settings/representative-defaults',
			[
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'save_representative_defaults' ],
				'permission_callback' => [ $this, 'require_admin' ],
				'args'                => [
					'scope'     => [
						'type'     => 'string',
						'required' => true,
						'enum'     => [
							RepresentativeDefaults::SCOPE_SYSTEM,
							RepresentativeDefaults::SCOPE_PRINCIPAL,
							RepresentativeDefaults::SCOPE_REPRESENTATIVE,
						],
					],
					'target_id' => [
						'type'              => 'integer',
						'default'           => 0,
						'sanitize_callback' => 'absint',
					],
					'values'    => [
						'type'     => 'object',
						'required' => true,
					],
				],
			]
		);

		/**
		 * Read-only audit projection. The rows come from the audit trail the
		 * Principal services already write (`{prefix}sma_principal_audit`). No
		 * audit record is created, changed or deleted here, and no record is
		 * synthesised: an empty result is reported as empty, with the covered
		 * and not-covered event families stated explicitly.
		 */
		register_rest_route(
			self::NAMESPACE_V1,
			'/ecosystem/audit',
			[
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => [ $this, 'audit' ],
				'permission_callback' => [ $this, 'require_admin' ],
				'args'                => [
					'page'      => [
						'type'              => 'integer',
						'default'           => 1,
						'minimum'           => 1,
						'sanitize_callback' => 'absint',
					],
					'per_page'  => [
						'type'              => 'integer',
						'default'           => 25,
						'minimum'           => 1,
						'maximum'           => 100,
						'sanitize_callback' => 'absint',
					],
					'action'    => [
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => 'sanitize_text_field',
					],
					'principal' => [
						'type'              => 'integer',
						'default'           => 0,
						'sanitize_callback' => 'absint',
					],
					'actor'     => [
						'type'              => 'integer',
						'default'           => 0,
						'sanitize_callback' => 'absint',
					],
				],
			]
		);
	}

	/**
	 * Transport gate — identical identity to every other admin route.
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

	/* -------------------------------------------------------------------- *
	 * Callbacks                                                             *
	 * -------------------------------------------------------------------- */

	/**
	 * GET /ecosystem/summary — aggregate counts over existing records.
	 *
	 * @return \WP_REST_Response
	 */
	public function summary() {
		$representatives = $this->admin->representative_user_ids();
		$active          = 0;
		$pending         = 0;
		$commissions     = 0.0;
		$remain          = 0.0;

		foreach ( $representatives as $rep_id ) {
			if ( 'yes' === get_user_meta( (int) $rep_id, 'synergy_enable_selling', true ) ) {
				$active++;
			}
			if ( $this->admin->representative_has_pending_verification( (int) $rep_id ) ) {
				$pending++;
			}
			$commissions += (float) $this->admin->representative_metric( (int) $rep_id, 'commissions_total' );
			$remain      += (float) $this->admin->representative_metric( (int) $rep_id, 'remain' );
		}

		$agreements = $this->agreement_counts();

		return rest_ensure_response(
			[
				'representatives' => [
					'total'     => count( $representatives ),
					'active'    => $active,
					'pending'   => $pending,
					'commissions' => $commissions,
					'remain'    => $remain,
				],
				'withdraws'       => $this->admin->withdraw_aggregates(),
				'agreements'      => $agreements,
				'marketers'       => [ 'total' => count( $this->marketer_profiles( '' ) ) ],
				'affiliates'      => [ 'total' => count( $this->affiliate_profiles( '' ) ) ],
				'modules'         => $this->module_state(),
			]
		);
	}

	/**
	 * GET /ecosystem/agreements — paged agreement list.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function agreements( $request ) {
		$page     = max( 1, (int) $request->get_param( 'page' ) );
		$per_page = min( 100, max( 1, (int) $request->get_param( 'per_page' ) ) );
		$category = (string) $request->get_param( 'category' );
		$status   = (string) $request->get_param( 'status' );

		if ( ! class_exists( 'WP_Query' ) ) {
			return rest_ensure_response( [ 'items' => [], 'total' => 0, 'page' => $page, 'per_page' => $per_page, 'total_pages' => 0 ] );
		}

		$meta_query = [];
		if ( '' !== $category ) {
			$meta_query[] = [ 'key' => CommercialGateway::META_CATEGORY, 'value' => $category ];
		}
		if ( '' !== $status ) {
			$meta_query[] = [ 'key' => CommercialGateway::META_STATUS, 'value' => $status ];
		}

		$query = new \WP_Query(
			[
				'post_type'      => CommercialGateway::AGREEMENT_POST_TYPE,
				'post_status'    => 'publish',
				'posts_per_page' => $per_page,
				'paged'          => $page,
				'orderby'        => 'date',
				'order'          => 'DESC',
				'fields'         => 'ids',
				'meta_query'     => $meta_query,
			]
		);

		$items = [];
		foreach ( (array) $query->posts as $post_id ) {
			$row = $this->agreement_row( (int) $post_id );
			if ( null !== $row ) {
				$items[] = $row;
			}
		}

		return rest_ensure_response(
			[
				'items'       => $items,
				'total'       => (int) $query->found_posts,
				'page'        => $page,
				'per_page'    => $per_page,
				'total_pages' => (int) $query->max_num_pages,
			]
		);
	}

	/**
	 * GET /ecosystem/marketers — read-only Marketer profiles.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function marketers( $request ) {
		$rows = $this->marketer_profiles( (string) $request->get_param( 'search' ) );

		return rest_ensure_response(
			[
				'items' => array_values( $rows ),
				'total' => count( $rows ),
			]
		);
	}

	/**
	 * GET /ecosystem/affiliates — read-only Affiliate profiles.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function affiliates( $request ) {
		$rows = $this->affiliate_profiles( (string) $request->get_param( 'search' ) );

		return rest_ensure_response(
			[
				'items' => array_values( $rows ),
				'total' => count( $rows ),
			]
		);
	}

	/**
	 * GET /ecosystem/settings — effective configuration and the defaults
	 * layers (PO-ADMIN-02).
	 *
	 * @return \WP_REST_Response
	 */
	public function settings() {
		$option = get_option( 'synergy_representative_setting', [] );
		$option = is_array( $option ) ? $option : [];
		$system = RepresentativeDefaults::system_layer();

		return rest_ensure_response(
			[
				'representative' => [
					'label'                 => $system['label'],
					'commission_type'       => $system['commission_type'],
					'commission'            => $system['commission'],
					'permitted_admin_roles' => $this->permitted_roles( $option ),
					'writable'              => true,
				],
				'defaults'       => [
					'fields'          => RepresentativeDefaults::FIELDS,
					'commissionTypes' => RepresentativeDefaults::COMMISSION_TYPES,
					'precedence'      => RepresentativeDefaults::precedence(),
					'layers'          => $this->defaults_layers(),
					/* A default is used when a record is created. It never
					 * rewrites an existing representative (no code path does). */
					'appliesTo'       => 'new_records_only',
				],
				'modules'        => $this->module_state(),
				'hierarchy'      => $this->gateway ? $this->gateway->hierarchyConfig() : [],
				'settlement'     => [
					'toggleable' => true,
					'note'       => 'settlements',
				],
				'payment_gateway' => PaymentGatewaySettings::view(),
			]
		);
	}

	/**
	 * POST /ecosystem/settings/payment-gateway — validate and persist the
	 * adapter selection and (write-only) callback secret. The response never
	 * contains the secret value; an unknown adapter is refused with 400.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function save_payment_gateway( $request ) {
		$result = PaymentGatewaySettings::save(
			[
				'adapter'         => (string) $request->get_param( 'adapter' ),
				'callback_secret' => (string) $request->get_param( 'callback_secret' ),
				'clear_secret'    => (bool) $request->get_param( 'clear_secret' ),
			]
		);

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return rest_ensure_response( $result );
	}

	/**
	 * POST /ecosystem/settings/representative-defaults — writes ONE layer.
	 *
	 * The system layer is complete after a write (omitted fields are cleared).
	 * A principal or representative layer with no value is removed, which
	 * means "inherit the next layer". Existing records are never touched.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function save_representative_defaults( $request ) {
		$scope  = (string) $request->get_param( 'scope' );
		$target = (int) $request->get_param( 'target_id' );
		$values = $request->get_param( 'values' );
		$values = is_array( $values ) ? $values : [];

		$result = RepresentativeDefaults::save( $scope, $target, $values );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		if ( class_exists( '\SMA\Core\Audit\AdminAudit' ) ) {
			try {
				\SMA\Core\Audit\AdminAudit::record(
					'defaults.updated',
					'representative_defaults',
					$scope . ':' . $target,
					[ 'scope' => $scope, 'target' => $target, 'fields' => array_keys( $values ) ],
					0,
					(int) get_current_user_id()
				);
			} catch ( \Throwable $error ) {
				unset( $error );
			}
		}

		return rest_ensure_response(
			[
				'saved'  => true,
				'scope'  => $scope,
				'layers' => $this->defaults_layers(),
			]
		);
	}

	/**
	 * The layers plus the effective values the layers resolve to.
	 *
	 * @return array
	 */
	private function defaults_layers(): array {
		$store = RepresentativeDefaults::store();

		return [
			'system'          => RepresentativeDefaults::system_layer(),
			'principals'      => $store['principals'],
			'representatives' => $store['representatives'],
		];
	}

	/* -------------------------------------------------------------------- *
	 * Read helpers                                                          *
	 * -------------------------------------------------------------------- */

	/**
	 * GET /ecosystem/audit — read-only audit trail over existing records.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|WP_Error
	 */
	public function audit( $request ) {
		global $wpdb;

		$page     = max( 1, (int) $request->get_param( 'page' ) );
		$per_page = min( 100, max( 1, (int) $request->get_param( 'per_page' ) ) );
		$action   = (string) $request->get_param( 'action' );
		$principal = (int) $request->get_param( 'principal' );
		$actor     = (int) $request->get_param( 'actor' );

		if ( ! is_object( $wpdb ) || ! method_exists( $wpdb, 'get_results' ) ) {
			return new WP_Error( 'sma_admin_audit_env', 'Audit store unavailable.', [ 'status' => 500 ] );
		}

		$table = $wpdb->prefix . 'sma_principal_audit';
		$exists = (bool) $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) );
		if ( ! $exists ) {
			// The Principal store is missing, but the administration event
			// store may still answer. Report it rather than failing.
			return $this->audit_admin_only( $page, $per_page, $action, $principal, $actor );
		}

		$where  = [];
		$values = [];
		if ( '' !== $action ) {
			$where[]  = 'action = %s';
			$values[] = $action;
		}
		if ( $principal > 0 ) {
			$where[]  = 'principal_id = %d';
			$values[] = $principal;
		}
		if ( $actor > 0 ) {
			$where[]  = 'actor_id = %d';
			$values[] = $actor;
		}
		$where_sql = empty( $where ) ? '' : ' WHERE ' . implode( ' AND ', $where );

		$count_sql = "SELECT COUNT(*) FROM {$table}{$where_sql}";
		$total     = (int) ( empty( $values )
			? $wpdb->get_var( $count_sql )
			: $wpdb->get_var( $wpdb->prepare( $count_sql, $values ) ) );

		// Two stores are merged by time, so each store's newest
		// page*per_page rows are fetched; the cap keeps a deep page from
		// loading a whole table.
		$fetch     = min( 200, $page * $per_page );
		$rows_sql  = "SELECT id, principal_id, actor_id, action, detail, created_at FROM {$table}{$where_sql} ORDER BY created_at DESC, id DESC LIMIT %d";
		$rows_args = array_merge( $values, [ $fetch ] );
		$rows      = $wpdb->get_results( $wpdb->prepare( $rows_sql, $rows_args ), ARRAY_A );

		$items = [];
		foreach ( is_array( $rows ) ? $rows : [] as $row ) {
			$actor_user = (int) $row['actor_id'] > 0 && function_exists( 'get_userdata' )
				? get_userdata( (int) $row['actor_id'] )
				: null;
			$detail = json_decode( (string) $row['detail'], true );

			$items[] = [
				'id'             => (int) $row['id'],
				'principal_id'   => (int) $row['principal_id'],
				'actor_id'       => (int) $row['actor_id'],
				'actor_name'     => is_object( $actor_user ) ? (string) $actor_user->display_name : '',
				'source'         => 'principal_administration',
				'action'         => (string) $row['action'],
				'detail'         => is_array( $detail ) ? $detail : [],
				'created_at'     => (string) $row['created_at'],
			];
		}

		$actions = $wpdb->get_col( "SELECT DISTINCT action FROM {$table} ORDER BY action ASC" );
		$actions = array_values( is_array( $actions ) ? $actions : [] );

		// OD-L8/OD-L13: administrative settlement, financial-adjustment,
		// module-configuration and withdraw-record events come from their own
		// append-only store. No record is synthesised: an empty store adds
		// nothing to the page.
		$admin_events = \SMA\Core\Audit\AdminAudit::query(
			[
				'page'      => 1,
				'per_page'  => $fetch,
				'event'     => $action,
				'actor'     => $actor,
				'principal' => $principal,
			]
		);
		foreach ( $admin_events['items'] as $row ) {
			$actor_user = (int) $row['actor_id'] > 0 && function_exists( 'get_userdata' )
				? get_userdata( (int) $row['actor_id'] )
				: null;
			$items[] = [
				'id'           => (int) $row['id'],
				'principal_id' => (int) $row['principal_id'],
				'actor_id'     => (int) $row['actor_id'],
				'actor_name'   => is_object( $actor_user ) ? (string) $actor_user->display_name : '',
				'source'       => 'administration',
				'action'       => (string) $row['event'],
				'detail'       => is_array( $row['detail'] ) ? $row['detail'] : [],
				'created_at'   => (string) $row['created_at'],
			];
		}

		usort(
			$items,
			static function ( $a, $b ) {
				if ( $a['created_at'] === $b['created_at'] ) {
					return $b['id'] <=> $a['id'];
				}
				return strcmp( $b['created_at'], $a['created_at'] );
			}
		);

		$total   = (int) $total + (int) $admin_events['total'];
		$actions = array_values( array_unique( array_merge( $actions, $admin_events['actions'] ) ) );
		sort( $actions );
		$items = array_slice( $items, ( $page - 1 ) * $per_page, $per_page );

		return rest_ensure_response(
			[
				'items'       => $items,
				'total'       => $total,
				'page'        => $page,
				'per_page'    => $per_page,
				'total_pages' => (int) ceil( $total / $per_page ),
				'store'       => 'available',
				'actions'     => $actions,
				'coverage'    => [
					'principal_access' => true,
					'notifications'    => true,
					'settlement'       => true,
					'financial'        => true,
					'modules'          => true,
					'note'             => 'Principal access/lifecycle, administrative settlement actions, financial adjustments, module configuration and withdraw-record edits are recorded durably. Notification delivery audit remains on the notification audit screen.',
				],
			]
		);
	}

	/**
	 * Audit projection when the Principal store is unavailable.
	 *
	 * @param int    $page
	 * @param int    $per_page
	 * @param string $action
	 * @param int    $principal
	 * @param int    $actor
	 * @return \WP_REST_Response
	 */
	private function audit_admin_only( $page, $per_page, $action, $principal, $actor ) {
		$store = \SMA\Core\Audit\AdminAudit::query(
			[
				'page'      => $page,
				'per_page'  => $per_page,
				'event'     => $action,
				'actor'     => $actor,
				'principal' => $principal,
			]
		);

		$items = [];
		foreach ( $store['items'] as $row ) {
			$actor_user = (int) $row['actor_id'] > 0 && function_exists( 'get_userdata' )
				? get_userdata( (int) $row['actor_id'] )
				: null;
			$items[] = [
				'id'           => (int) $row['id'],
				'principal_id' => (int) $row['principal_id'],
				'actor_id'     => (int) $row['actor_id'],
				'actor_name'   => is_object( $actor_user ) ? (string) $actor_user->display_name : '',
				'source'       => 'administration',
				'action'       => (string) $row['event'],
				'detail'       => is_array( $row['detail'] ) ? $row['detail'] : [],
				'created_at'   => (string) $row['created_at'],
			];
		}

		$total = (int) $store['total'];

		return rest_ensure_response(
			[
				'items'       => $items,
				'total'       => $total,
				'page'        => $page,
				'per_page'    => $per_page,
				'total_pages' => (int) ceil( $total / $per_page ),
				'store'       => 'available',
				'actions'     => array_values( $store['actions'] ),
				'coverage'    => [
					'principal_access' => false,
					'notifications'    => false,
					'settlement'       => true,
					'financial'        => true,
					'modules'          => true,
					'note'             => 'Only the administration event store is available on this installation.',
				],
			]
		);
	}

	/**
	 * @param string $search
	 * @return array<int, array<string, mixed>>
	 */
	private function marketer_profiles( $search ) {
		if ( ! $this->gateway ) {
			return [];
		}

		$out = [];
		foreach ( $this->gateway->listMarketerProfiles() as $user_id => $profile ) {
			$out[ (int) $user_id ] = $this->profile_row( (int) $user_id, $profile, (int) ( $profile['parent'] ?? 0 ) );
		}

		return $this->filter_by_search( $out, $search );
	}

	/**
	 * @param string $search
	 * @return array<int, array<string, mixed>>
	 */
	private function affiliate_profiles( $search ) {
		if ( ! function_exists( 'get_users' ) ) {
			return [];
		}

		$users = get_users(
			[
				'meta_key' => CommercialGateway::META_AFFILIATE,
				'fields'   => 'ID',
				'number'   => self::PROFILE_LIMIT,
			]
		);

		$out = [];
		foreach ( is_array( $users ) ? $users : [] as $uid ) {
			$profile = $this->gateway ? $this->gateway->enrollmentProfile( (int) $uid, CommercialGateway::META_AFFILIATE ) : null;
			if ( is_array( $profile ) ) {
				$out[ (int) $uid ] = $this->profile_row( (int) $uid, $profile, (int) ( $profile['vendor'] ?? 0 ) );
			}
		}

		return $this->filter_by_search( $out, $search );
	}

	/**
	 * @param int   $user_id
	 * @param array $profile
	 * @param int   $parent_id
	 * @return array<string, mixed>
	 */
	private function profile_row( $user_id, array $profile, $parent_id ) {
		$user   = function_exists( 'get_userdata' ) ? get_userdata( (int) $user_id ) : null;
		$parent = $parent_id > 0 && function_exists( 'get_userdata' ) ? get_userdata( $parent_id ) : null;

		return [
			'user_id'      => (int) $user_id,
			'display_name' => is_object( $user ) ? (string) $user->display_name : '',
			'user_login'   => is_object( $user ) ? (string) $user->user_login : '',
			'status'       => isset( $profile['status'] ) ? (string) $profile['status'] : '',
			'level'        => isset( $profile['level'] ) ? (int) $profile['level'] : 0,
			'enrolled_at'  => isset( $profile['enrolled_at'] ) ? (int) $profile['enrolled_at'] : 0,
			'parent'       => (int) $parent_id,
			'parent_name'  => is_object( $parent ) ? (string) $parent->display_name : '',
		];
	}

	/**
	 * @param array  $rows
	 * @param string $search
	 * @return array
	 */
	private function filter_by_search( array $rows, $search ) {
		$needle = strtolower( trim( (string) $search ) );
		if ( '' === $needle ) {
			return $rows;
		}

		return array_filter(
			$rows,
			static function ( $row ) use ( $needle ) {
				return false !== strpos( strtolower( $row['display_name'] ), $needle )
					|| false !== strpos( strtolower( $row['user_login'] ), $needle );
			}
		);
	}

	/**
	 * @param int $post_id
	 * @return array<string, mixed>|null
	 */
	private function agreement_row( $post_id ) {
		if ( ! $this->gateway ) {
			return null;
		}
		$record = $this->gateway->readAgreement( (int) $post_id );
		if ( ! is_array( $record ) ) {
			return null;
		}

		$party = $record['party'] > 0 && function_exists( 'get_userdata' ) ? get_userdata( (int) $record['party'] ) : null;

		return [
			'id'           => (int) $record['id'],
			'category'     => (string) $record['category'],
			'party'        => (int) $record['party'],
			'party_name'   => is_object( $party ) ? (string) $party->display_name : '',
			'vendor'       => (int) $record['vendor'],
			'sponsor'      => (int) $record['sponsor'],
			'sponsor_type' => (string) $record['sponsorType'],
			'status'       => (string) $record['status'],
			'valid_from'   => $record['validFrom'],
			'valid_to'     => $record['validTo'],
			'created_at'   => (int) $record['createdAt'],
			'history'      => is_array( $record['history'] ) ? count( $record['history'] ) : 0,
			'terms'        => is_array( $record['terms'] ) ? $record['terms'] : [],
		];
	}

	/**
	 * Agreement totals per status and per category (existing records only).
	 *
	 * @return array<string, mixed>
	 */
	private function agreement_counts() {
		if ( ! class_exists( 'WP_Query' ) ) {
			return [ 'total' => 0, 'by_status' => [], 'by_category' => [] ];
		}

		$by_status   = [];
		$by_category = [];
		$total       = 0;

		foreach ( [ 'active', 'suspended', 'expired', 'terminated' ] as $status ) {
			$by_status[ $status ] = $this->agreement_count( [ [ 'key' => CommercialGateway::META_STATUS, 'value' => $status ] ] );
			$total               += $by_status[ $status ];
		}
		foreach ( [ 'representatives', 'affiliates', 'marketers' ] as $category ) {
			$by_category[ $category ] = $this->agreement_count( [ [ 'key' => CommercialGateway::META_CATEGORY, 'value' => $category ] ] );
		}

		return [ 'total' => $total, 'by_status' => $by_status, 'by_category' => $by_category ];
	}

	/**
	 * @param array $meta_query
	 * @return int
	 */
	private function agreement_count( array $meta_query ) {
		$query = new \WP_Query(
			[
				'post_type'      => CommercialGateway::AGREEMENT_POST_TYPE,
				'post_status'    => 'publish',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'meta_query'     => $meta_query,
			]
		);

		return (int) $query->found_posts;
	}

	/**
	 * @param array $option
	 * @return array<int, string>
	 */
	private function permitted_roles( array $option ) {
		if ( empty( $option['representative_permitted_admin_roles'] ) || ! is_array( $option['representative_permitted_admin_roles'] ) ) {
			return [];
		}

		$roles = [];
		foreach ( $option['representative_permitted_admin_roles'] as $entry ) {
			if ( is_array( $entry ) && isset( $entry['id'] ) ) {
				$roles[] = (string) $entry['id'];
			}
		}

		return $roles;
	}

	/**
	 * @return array<string, bool>
	 */
	private function module_state() {
		return $this->gateway ? $this->gateway->moduleState() : [];
	}

	/**
	 * @return array
	 */
	private function search_arg() {
		return [
			'type'              => 'string',
			'required'          => false,
			'default'           => '',
			'sanitize_callback' => 'sanitize_text_field',
		];
	}
}
