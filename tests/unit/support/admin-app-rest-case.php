<?php
/**
 * In-process harness for the Phase 2 sma-admin/v1 REST controller.
 *
 * Mirrors the Phase 1 unit-support pattern: guarded WP function stubs +
 * simulated auth/meta/post state, then the REAL production class is
 * required and its callbacks are exercised directly. Every write goes
 * through a simulation log (simuent meta writes, option writes) the test
 * class asserts on.
 *
 * Value-free: simulated ids, users, posts, amounts — no real credentials or
 * financial records anywhere.
 *
 * @package SMA\Tests\Unit
 */

if ( PHP_SAPI !== 'cli' && PHP_SAPI !== '' ) {
	fwrite( STDERR, "Test harness only.\n" );
	exit( 2 );
}

error_reporting( E_ALL );

/* Phase 8.6 harness parity (test infrastructure only): Phase 8.2 wires
 * `PrincipalAdminApi` into `AdminRestApi::register_routes()`, and those
 * Core/Principal classes carry the standard `if ( ! defined( 'ABSPATH' ) )
 * exit;` guard. Production satisfies both (WordPress defines ABSPATH and
 * the plugin bootstrap requires vendor/autoload.php), so the harness must
 * do the same; otherwise the route-registration test cannot reach the
 * Phase 8.2 call and exits silently. No production behaviour changes. */
if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', dirname( __DIR__, 3 ) . DIRECTORY_SEPARATOR );
}
if ( ! class_exists( 'SMA\\AdminApp\\PrincipalAdminApi', false ) ) {
	$sma_autoload = dirname( __DIR__, 3 ) . DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR . 'autoload.php';
	if ( is_file( $sma_autoload ) ) {
		require_once $sma_autoload;
	}
}

/* ------------------------------------------------------------------ WP --- */

if ( ! class_exists( 'WP_Error' ) ) {
	class WP_Error {
		public $errors = [];
		public $error_data = [];
		public function __construct( $code = '', $message = '', $data = [] ) {
			if ( '' !== $code ) {
				$this->errors[ (string) $code ][] = $message;
				$this->error_data[ (string) $code ] = $data;
			}
		}
		public function get_error_code() {
			return '' === $this->errors ? '' : (string) array_key_first( $this->errors );
		}
		public function get_error_messages( $code = '' ) {
			return $this->errors[ (string) $code ] ?? [];
		}
	}
}

if ( ! defined( 'WP_REST_Server' ) ) {
	class WP_REST_Server {
		const READABLE  = 'GET';
		const CREATABLE = 'POST';
	}
}

if ( ! class_exists( 'WP_REST_Response', false ) ) {
	class WP_REST_Response {
		public $data = [];
		public function __construct( $data = [] ) {
			$this->data = $data;
		}
	}
}

/* Simulated state (reconfigurable per test). */
$GLOBALS['sma_admin_sim'] = [
	'logged_in'     => false,
	'caps'          => [],
	'meta'          => [],   // key => value (global post/user meta).
	'posts'         => [],   // id => ['ID','post_type','post_date','post_author', ...].
	'users'         => [],   // id => ['display_name','user_login','roles'...].
	'options'       => [],
	'user_meta'     => [],
	'candidate_terms' => [],
	'candidate_users' => [],
	'meta_writes'   => [],
	'option_writes' => [],
	'status_writes' => [],
];

if ( ! function_exists( 'is_user_logged_in' ) ) {
	function is_user_logged_in() {
		return ! empty( $GLOBALS['sma_admin_sim']['logged_in'] );
	}
}
if ( ! function_exists( 'current_user_can' ) ) {
	function current_user_can( $cap, ...$rest ) {
		return in_array( $cap, (array) $GLOBALS['sma_admin_sim']['caps'], true );
	}
}
if ( ! function_exists( 'get_current_user_id' ) ) {
	function get_current_user_id() {
		return (int) ( $GLOBALS['sma_admin_sim']['user_id'] ?? 0 );
	}
}
if ( ! function_exists( 'current_time' ) ) {
	function current_time( $type = 'mysql' ) {
		return 'mysql' === $type ? gmdate( 'Y-m-d H:i:s' ) : time();
	}
}
if ( ! function_exists( 'add_action' ) ) {
	function add_action( ...$args ) {}
}
if ( ! function_exists( 'register_rest_route' ) ) {
	function register_rest_route( $namespace, $route, $args = [], $override = false ) {
		if ( isset( $GLOBALS['sma_rest_route_recorder'] ) && is_array( $GLOBALS['sma_rest_route_recorder'] ) ) {
			$GLOBALS['sma_rest_route_recorder'][] = [ $namespace, $route, $args ];
		}
		return true;
	}
}
if ( ! function_exists( 'rest_validate_request_arg' ) ) {
	function rest_validate_request_arg( $value, $request = null, $param = '' ) {
		return is_scalar( $value ) || is_array( $value );
	}
}
if ( ! function_exists( 'absint' ) ) {
	function absint( $value ) {
		return abs( intval( $value ) );
	}
}
if ( ! function_exists( 'sanitize_text_field' ) ) {
	function sanitize_text_field( $value ) {
		return trim( strip_tags( (string) $value ) );
	}
}
if ( ! function_exists( 'get_user_meta' ) ) {
	function get_user_meta( $user_id, $key = '', $single = false ) {
		return $GLOBALS['sma_admin_sim']['user_meta'][ (int) $user_id ][ (string) $key ] ?? '';
	}
}
if ( ! function_exists( 'get_post_meta' ) ) {
	function get_post_meta( $post_id, $key = '', $single = false ) {
		return $GLOBALS['sma_admin_sim']['meta'][ (string) $key ][ (int) $post_id ] ?? '';
	}
}
if ( ! function_exists( 'update_post_meta' ) ) {
	function update_post_meta( $post_id, $key, $value ) {
		$GLOBALS['sma_admin_sim']['meta'][ (string) $key ][ (int) $post_id ] = $value;
		$GLOBALS['sma_admin_sim']['meta_writes'][] = [ 'post_id' => (int) $post_id, 'key' => (string) $key, 'value' => $value ];
		return true;
	}
}
if ( ! function_exists( 'get_post' ) ) {
	function get_post( $id ) {
		$id = (int) $id;
		return isset( $GLOBALS['sma_admin_sim']['posts'][ $id ] ) ? (object) $GLOBALS['sma_admin_sim']['posts'][ $id ] : null;
	}
}
if ( ! function_exists( 'get_user_by' ) ) {
	function get_user_by( $field, $value ) {
		if ( 'ID' === $field ) {
			$id = (int) $value;
			return isset( $GLOBALS['sma_admin_sim']['users'][ $id ] ) ? (object) $GLOBALS['sma_admin_sim']['users'][ $id ] : false;
		}
		return false;
	}
}
if ( ! function_exists( 'get_option' ) ) {
	function get_option( $key, $default = false ) {
		return $GLOBALS['sma_admin_sim']['options'][ (string) $key ] ?? $default;
	}
}
if ( ! function_exists( 'update_option' ) ) {
	function update_option( $key, $value ) {
		$GLOBALS['sma_admin_sim']['options'][ (string) $key ] = $value;
		$GLOBALS['sma_admin_sim']['option_writes'][] = [ 'key' => (string) $key, 'value' => $value ];
		return true;
	}
}
if ( ! function_exists( 'get_post_field' ) ) {
	function get_post_field( $field, $post_id ) {
		return $GLOBALS['sma_admin_sim']['posts'][ (int) $post_id ][ (string) $field ] ?? '';
	}
}
if ( ! function_exists( 'get_posts' ) ) {
	function get_posts( $args = [] ) {
		return $GLOBALS['sma_admin_sim']['candidate_posts']; /* reconfigured per test */
	}
}
if ( ! function_exists( 'get_terms' ) ) {
	function get_terms( $args = [] ) {
		$ids = (array) $GLOBALS['sma_admin_sim']['candidates_term_ids'];
		$out = [];
		foreach ( $ids as $id ) {
			$term = new stdClass();
			$term->term_id = (int) $id;
			$term->name    = 'Cat ' . (int) $id;
			$out[] = $term;
		}
		return $out;
	}
}
if ( ! function_exists( 'get_term' ) ) {
	function get_term( $id, $taxonomy = '' ) {
		$term = new stdClass();
		$term->term_id = (int) $id;
		$term->name    = 'Cat ' . (int) $id;
		return $term;
	}
}
if ( ! function_exists( 'is_wp_error' ) ) {
	function is_wp_error( $thing ) {
		return $thing instanceof WP_Error;
	}
}
if ( ! function_exists( 'rest_ensure_response' ) ) {
	function rest_ensure_response( $data ) {
		return new WP_REST_Response( $data );
	}
}
if ( ! function_exists( 'wc_get_order' ) ) {
	function wc_get_order( $id ) {
		return false;
	}
}

if ( ! class_exists( 'WP_User_Query', false ) ) {
	/**
	 * Minimal user-query stub honouring the simulated inventory.
	 */
	class WP_User_Query {
		public $results = [];
		public $total = 0;
		public function __construct( $args = [] ) {
			$ids = isset( $GLOBALS['sma_admin_sim']['candidate_users'] ) ? (array) $GLOBALS['sma_admin_sim']['candidate_users'] : [];
			$this->results = array_slice( $ids, 0, isset( $args['number'] ) && (int) $args['number'] > 0 ? (int) $args['number'] : count( $ids ) );
			$this->total   = isset( $args['number'] ) && 1 === (int) $args['number'] ? count( $ids ) : count( $ids );
		}
		public function get_results() {
			return $this->results;
		}
		public function get_total() {
			return $this->total;
		}
	}
}

if ( ! class_exists( 'WP_Query', false ) ) {
	class WP_Query {
		public $posts = [];
		public $found_posts = 0;
		public function __construct( $args = [] ) {
			$draws = isset( $GLOBALS['sma_admin_sim']['wpquery_draw'] ) ? $GLOBALS['sma_admin_sim']['wpquery_draw'] : [ [] ];
			$first = array_shift( $draws ) ?: [];
			$this->posts       = $first;
			$this->found_posts = count( $GLOBALS['sma_admin_sim']['wpquery_draw_all'] ?? $first );
			$GLOBALS['sma_admin_sim']['wpquery_draw'] = $draws;
		}
	}
}

/* Financial helpers (simulated authoritative source of truth). */
if ( ! function_exists( 'get_customer_total_completed_order' ) ) {
	function get_customer_total_completed_order( $user_id ) {
		return $GLOBALS['sma_admin_sim']['financial'][ 'orders' ][ (int) $user_id ] ?? 0;
	}
}
if ( ! function_exists( 'get_customer_total_commission' ) ) {
	function get_customer_total_commission( $user_id ) {
		return $GLOBALS['sma_admin_sim']['financial'][ 'commissions' ][ (int) $user_id ] ?? 0;
	}
}
if ( ! function_exists( 'get_customer_total_withdraws' ) ) {
	function get_customer_total_withdraws( $user_id ) {
		return $GLOBALS['sma_admin_sim']['financial'][ 'withdraws' ][ (int) $user_id ] ?? 0;
	}
}
if ( ! function_exists( 'get_representative_remain' ) ) {
	function get_representative_remain( $user_id ) {
		return $GLOBALS['sma_admin_sim']['financial'][ 'remain' ][ (int) $user_id ] ?? 0;
	}
}
if ( ! function_exists( 'get_withdraw_status_list' ) ) {
	function get_withdraw_status_list() {
		return [
			1 => 'Submited',
			2 => 'Approved',
			3 => 'Paid',
			4 => 'Rejected',
		];
	}
}

/* ------------------------------------------------- Production class ----- */

if ( ! class_exists( 'SMA\AdminApp\AdminRestApi', false ) ) {
	/* Phase 4.2: require_admin evaluates through the Core Access service;
	 * its class chain must be loadable alongside the controller. Guarded,
	 * leaf-first. */
	$core_dir = dirname( __DIR__, 3 ) . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR . 'Core' . DIRECTORY_SEPARATOR;
	foreach ( [
		'Identity/IdentityInterface.php',
		'Identity/AuthenticationResult.php',
		'Identity/CurrentUser.php',
		'Access/AccessDecision.php',
		'Access/CapabilityCheckerInterface.php',
		'Access/PermissionCheckerInterface.php',
		'Access/ResourceAccessInterface.php',
		'Access/AccessManager.php',
	] as $core_class_file ) {
		require $core_dir . $core_class_file;
	}
	require dirname( __DIR__, 3 ) . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR . 'AdminApp' . DIRECTORY_SEPARATOR . 'AdminRestApi.php';
}

use SMA\AdminApp\AdminRestApi;

/**
 * Shared accessor for the controller + sim state.
 */
final class AdminAppRestController {

	/** @var AdminRestApi */
	public $api;

	public function __construct() {
		$this->api = new AdminRestApi();
	}
}

if ( ! class_exists( 'WP_REST_Request', false ) ) {
	/**
	 * Minimal request stub the fake extends.
	 */
	class WP_REST_Request {
	}
}

/**
 * A minimal fake WP_REST_Request for callback invocation.
 */
final class FakeRestRequest extends WP_REST_Request {

	private $params = [];

	public function __construct( array $params = [] ) {
		$this->params = $params;
	}

	public function get_param( $key ) {
		return isset( $this->params[ $key ] ) ? $this->params[ $key ] : null;
	}

	public function get_params() {
		return $this->params;
	}
}
