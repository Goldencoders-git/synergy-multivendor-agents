<?php
/**
 * In-memory WordPress doubles for the Phase 5 commercial suites.
 *
 * WP-free runners exercise the REAL commercial classes through this
 * recording stub surface. Global scope exactly like
 * support/kernel-boot-stubs.php; all Function declarations guarded.
 *
 * Global state (all reset through sma_commercial_reset()):
 *   $GLOBALS['sma_com_options']      option store
 *   $GLOBALS['sma_com_usermeta']     user meta store
 *   $GLOBALS['sma_com_posts']        post store (agreements + assignments + products)
 *   $GLOBALS['sma_com_postmeta']     post meta store
 *   $GLOBALS['sma_com_users']        users (roles + caps)
 *   $GLOBALS['sma_com_roles']        role => caps map
 *   $GLOBALS['sma_com_current_user'] current user id (0 = anonymous)
 *   $GLOBALS['sma_com_routes']       recorded REST route registrations
 *   $GLOBALS['sma_com_hooks']        recorded add_action/add_filter calls
 *   $GLOBALS['sma_com_clock']        monotonic stub clock (post dates)
 *
 * @package SMA\Tests\Unit\Support
 */

if ( defined( 'SMA_COMMERCIAL_STUBS_LOADED' ) ) {
	return;
}
define( 'SMA_COMMERCIAL_STUBS_LOADED', true );

/* ------------------------------------------------------------------ *
 * Store helpers                                                       *
 * ------------------------------------------------------------------ */

if ( ! function_exists( 'sma_commercial_reset' ) ) {
	/**
	 * @return void
	 */
	function sma_commercial_reset() {
		$GLOBALS['sma_com_options']      = [];
		$GLOBALS['sma_com_usermeta']     = [];
		$GLOBALS['sma_com_posts']        = [];
		$GLOBALS['sma_com_postmeta']     = [];
		$GLOBALS['sma_com_users']        = [];
		$GLOBALS['sma_com_roles']        = [];
		$GLOBALS['sma_com_current_user'] = 0;
		$GLOBALS['sma_com_routes']       = [];
		$GLOBALS['sma_com_hooks']        = [];
		$GLOBALS['sma_com_clock']        = 1700000000;
		$GLOBALS['sma_com_orders']       = [];
		$GLOBALS['sma_com_refunds']      = [];
	}
}

if ( ! function_exists( 'sma_commercial_seed_user' ) ) {
	/**
	 * Seed one user; cap computation = their roles' caps + direct caps.
	 *
	 * @param int   $id    User id.
	 * @param array $roles Role ids.
	 * @param array $caps  Direct caps ['capability' => true].
	 * @return void
	 */
	function sma_commercial_seed_user( $id, array $roles = [], array $caps = [] ) {
		$GLOBALS['sma_com_users'][ (int) $id ] = [
			'roles' => array_map( 'strval', $roles ),
			'caps'  => $caps,
		];
	}
}

if ( ! function_exists( 'sma_commercial_seed_role' ) ) {
	/**
	 * Seed one role with caps.
	 *
	 * @param string $role Role id.
	 * @param array  $caps ['capability' => true].
	 * @return void
	 */
	function sma_commercial_seed_role( $role, array $caps ) {
		$GLOBALS['sma_com_roles'][ $role ] = $caps;
	}
}

if ( ! function_exists( 'sma_commercial_user_allcaps' ) ) {
	/**
	 * @param int $id
	 * @return array<string, bool>
	 */
	function sma_commercial_user_allcaps( $id ) {
		$user = isset( $GLOBALS['sma_com_users'][ (int) $id ] ) ? $GLOBALS['sma_com_users'][ (int) $id ] : null;
		if ( $user === null ) {
			return [];
		}
		$allcaps = [];
		foreach ( $user['roles'] as $role ) {
			$roleCaps = isset( $GLOBALS['sma_com_roles'][ $role ] ) ? $GLOBALS['sma_com_roles'][ $role ] : [];
			foreach ( $roleCaps as $cap => $value ) {
				if ( $value ) {
					$allcaps[ $cap ] = true;
				}
			}
		}
		foreach ( $user['caps'] as $cap => $value ) {
			$allcaps[ $cap ] = (bool) $value;
		}

		return $allcaps;
	}
}

if ( ! function_exists( 'sma_commercial_seed_post' ) ) {
	/**
	 * Seed a post directly (products typically).
	 *
	 * @param int    $id
	 * @param string $type
	 * @param int    $author
	 * @param string $status
	 * @return void
	 */
	function sma_commercial_seed_post( $id, $type, $author = 0, $status = 'publish' ) {
		$GLOBALS['sma_com_posts'][ (int) $id ] = [
			'ID'          => (int) $id,
			'post_type'   => (string) $type,
			'post_author' => (int) $author,
			'post_status' => (string) $status,
			'post_date'   => gmdate( 'Y-m-d H:i:s', $GLOBALS['sma_com_clock'] ),
		];
		$GLOBALS['sma_com_postmeta'][ (int) $id ] = [];
	}
}

if ( ! function_exists( 'sma_commercial_set_option' ) ) {
	/**
	 * @param string $name
	 * @param mixed  $value
	 * @return void
	 */
	function sma_commercial_set_option( $name, $value ) {
		$GLOBALS['sma_com_options'][ $name ] = $value;
	}
}

if ( ! function_exists( 'sma_commercial_slot_meta' ) ) {
	/**
	 * Internal: scalar comparison for the meta_query rewrite.
	 *
	 * @param mixed $stored
	 * @param mixed $wanted
	 * @return bool
	 */
	function sma_commercial_slot_meta( $stored, $wanted ) {
		if ( is_array( $stored ) || is_array( $wanted ) ) {
			return $stored === $wanted;
		}

		return (string) $stored === (string) $wanted;
	}
}

/* ------------------------------------------------------------------ *
 * Option API                                                          *
 * ------------------------------------------------------------------ */

if ( ! function_exists( 'get_option' ) ) {
	/**
	 * @param string $name
	 * @param mixed  $default
	 * @return mixed
	 */
	function get_option( $name, $default = false ) {
		if ( ! isset( $GLOBALS['sma_com_options'] ) ) {
			return $default;
		}
		if ( ! array_key_exists( $name, $GLOBALS['sma_com_options'] ) ) {
			return $default;
		}

		return $GLOBALS['sma_com_options'][ $name ];
	}
}

if ( ! function_exists( 'update_option' ) ) {
	/**
	 * @param string $name
	 * @param mixed  $value
	 * @return bool
	 */
	function update_option( $name, $value, $autoload = null ) {
		$GLOBALS['sma_com_options'][ $name ] = $value;

		return true;
	}
}

/* ------------------------------------------------------------------ *
 * User meta + users                                                   *
 * ------------------------------------------------------------------ */

if ( ! function_exists( 'get_user_meta' ) ) {
	/**
	 * @param int    $id
	 * @param string $key
	 * @param bool   $single
	 * @return mixed
	 */
	function get_user_meta( $id, $key, $single = false ) {
		$store = $GLOBALS['sma_com_usermeta'] ?? [];
		if ( ! isset( $store[ (int) $id ][ $key ] ) ) {
			return '';
		}

		return $store[ (int) $id ][ $key ];
	}
}

if ( ! function_exists( 'update_user_meta' ) ) {
	/**
	 * @param int    $id
	 * @param string $key
	 * @param mixed  $value
	 * @return bool
	 */
	function update_user_meta( $id, $key, $value ) {
		$GLOBALS['sma_com_usermeta'][ (int) $id ][ $key ] = $value;

		return true;
	}
}

if ( ! function_exists( 'get_users' ) ) {
	/**
	 * @param array $args meta_key/fields/number.
	 * @return int[]
	 */
	function get_users( array $args = [] ) {
		$store = $GLOBALS['sma_com_usermeta'] ?? [];
		$out   = [];
		foreach ( $store as $userId => $meta ) {
			if ( ! isset( $meta[ $args['meta_key'] ] ) ) {
				continue;
			}
			$out[] = (int) $userId;
		}
		sort( $out );

		return $out;
	}
}

if ( ! function_exists( 'get_userdata' ) ) {
	/**
	 * @param int $id
	 * @return object|null
	 */
	function get_userdata( $id ) {
		if ( ! isset( $GLOBALS['sma_com_users'][ (int) $id ] ) ) {
			return null;
		}

		$user            = new \stdClass();
		$user->ID        = (int) $id;
		$user->roles     = $GLOBALS['sma_com_users'][ (int) $id ]['roles'];
		$user->allcaps   = \sma_commercial_user_allcaps( $id );

		return $user;
	}
}

if ( ! function_exists( 'get_current_user_id' ) ) {
	/**
	 * @return int
	 */
	function get_current_user_id() {
		return (int) ( $GLOBALS['sma_com_current_user'] ?? 0 );
	}
}

if ( ! function_exists( 'wp_get_current_user' ) ) {
	/**
	 * @return object|null WP_User-shaped or null when anonymous.
	 */
	function wp_get_current_user() {
		return get_userdata( get_current_user_id() );
	}
}

if ( ! function_exists( 'user_can' ) ) {
	/**
	 * @param int    $id
	 * @param string $cap
	 * @return bool
	 */
	function user_can( $id, $cap ) {
		$allcaps = \sma_commercial_user_allcaps( $id );
		if ( isset( $allcaps[ $cap ] ) ) {
			return (bool) $allcaps[ $cap ];
		}

		return false;
	}
}

/* ------------------------------------------------------------------ *
 * Legacy helpers (the gateway consumes those three only)              *
 * ------------------------------------------------------------------ */

if ( ! function_exists( 'synergy_user_roles' ) ) {
	/**
	 * @param int|null $id
	 * @return string[]
	 */
	function synergy_user_roles( $id = null ) {
		$id = $id !== null ? (int) $id : get_current_user_id();
		if ( ! isset( $GLOBALS['sma_com_users'][ $id ] ) ) {
			return [];
		}

		return $GLOBALS['sma_com_users'][ $id ]['roles'];
	}
}

if ( ! function_exists( 'synergy_get_option' ) ) {
	/**
	 * Production-faithful signature: src/functions.php defines
	 * synergy_get_option( $key, $group, $default = false ) and reads $key from
	 * the field-keyed option GROUP array. The former 2-argument stub masked the
	 * C82-DEF-1 / R-12 signature mismatch (a wrong 2-arg call appeared to work
	 * only in tests).
	 *
	 * @param string $key
	 * @param string $group
	 * @param mixed  $default
	 * @return mixed
	 */
	function synergy_get_option( $key, $group, $default = false ) {
		$group_values = get_option( $group, [] );

		if ( ! is_array( $group_values ) ) {
			return $default;
		}

		return array_key_exists( $key, $group_values ) ? $group_values[ $key ] : $default;
	}
}

if ( ! function_exists( 'synergy_is_user_representative' ) ) {
	/**
	 * @param int|null $id
	 * @return bool
	 */
	function synergy_is_user_representative( $id = null ) {
		return in_array( 'representative', synergy_user_roles( $id ), true );
	}
}

/* ------------------------------------------------------------------ *
 * Posts + meta                                                        *
 * ------------------------------------------------------------------ */

if ( ! function_exists( 'get_post' ) ) {
	/**
	 * @param int $id
	 * @return object|null
	 */
	function get_post( $id ) {
		return isset( $GLOBALS['sma_com_posts'][ (int) $id ] )
			? (object) $GLOBALS['sma_com_posts'][ (int) $id ]
			: null;
	}
}

if ( ! function_exists( 'get_post_meta' ) ) {
	/**
	 * @param int    $id
	 * @param string $key
	 * @param bool   $single
	 * @return mixed
	 */
	function get_post_meta( $id, $key, $single = false ) {
		$store = $GLOBALS['sma_com_postmeta'] ?? [];
		if ( ! isset( $store[ (int) $id ][ $key ] ) ) {
			return '';
		}

		return $store[ (int) $id ][ $key ];
	}
}

if ( ! function_exists( 'update_post_meta' ) ) {
	/**
	 * @param int    $id
	 * @param string $key
	 * @param mixed  $value
	 * @return bool
	 */
	function update_post_meta( $id, $key, $value ) {
		$GLOBALS['sma_com_postmeta'][ (int) $id ][ $key ] = $value;

		return true;
	}
}

if ( ! function_exists( 'wp_insert_post' ) ) {
	/**
	 * @param array $post
	 * @return int|\WP_Error
	 */
	function wp_insert_post( array $post ) {
		if ( empty( $post['post_type'] ) || empty( $post['post_status'] ) ) {
			return \sma_error_stub( 'invalid_post' );
		}

		$next = 1;
		foreach ( array_keys( $GLOBALS['sma_com_posts'] ) as $existing ) {
			$next = max( $next, (int) $existing + 1 );
		}

		$GLOBALS['sma_com_posts'][ $next ] = [
			'ID'          => $next,
			'post_type'   => (string) $post['post_type'],
			'post_author' => (int) ( $post['post_author'] ?? 0 ),
			'post_status' => (string) $post['post_status'],
			'post_date'   => gmdate( 'Y-m-d H:i:s', $GLOBALS['sma_com_clock'] ),
		];
		$GLOBALS['sma_com_postmeta'][ $next ] = [];

		foreach ( ( isset( $post['meta_input'] ) && is_array( $post['meta_input'] ) ? $post['meta_input'] : [] ) as $key => $value ) {
			$GLOBALS['sma_com_postmeta'][ $next ][ $key ] = $value;
		}

		return $next;
	}
}

if ( ! function_exists( 'get_posts' ) ) {
	/**
	 * Deterministic meta_query + post_type filter (ascending ids).
	 *
	 * Phase 8.2 (additive): the `author` argument is honored, so
	 * author-scoped list queries (vendor portal products) can be verified
	 * for cross-vendor isolation. Callers that pass no `author` keep the
	 * exact previous behaviour.
	 *
	 * @param array $args post_type, post_status, fields, meta_query, author.
	 * @return int[]
	 */
	function get_posts( array $args = [] ) {
		$type   = isset( $args['post_type'] ) ? (string) $args['post_type'] : '';
		$status = isset( $args['post_status'] ) ? (string) $args['post_status'] : 'publish';
		$author = isset( $args['author'] ) ? (int) $args['author'] : 0;
		$clauses = isset( $args['meta_query'] ) && is_array( $args['meta_query'] )
			? array_values( array_filter( $args['meta_query'], 'is_array' ) )
			: [];

		$ids = [];
		foreach ( $GLOBALS['sma_com_posts'] as $id => $post ) {
			if ( $type !== '' && $post['post_type'] !== $type ) {
				continue;
			}
			if ( $post['post_status'] !== $status ) {
				continue;
			}
			if ( $author > 0 && (int) ( $post['post_author'] ?? 0 ) !== $author ) {
				continue;
			}
			$matched = true;
			foreach ( $clauses as $clause ) {
				if ( empty( $clause['key'] ) ) {
					$matched = false;
					break;
				}
				$stored = $GLOBALS['sma_com_postmeta'][ $id ][ $clause['key'] ] ?? null;
				if ( ! \sma_commercial_slot_meta( $stored, $clause['value'] ?? '' ) ) {
					$matched = false;
					break;
				}
			}
			if ( $matched ) {
				$ids[] = (int) $id;
			}
		}
		sort( $ids );

		return $ids;
	}
}

if ( ! function_exists( 'register_post_type' ) ) {
	/**
	 * @param string $type
	 * @param array  $args
	 * @return object
	 */
	function register_post_type( $type, array $args = [] ) {
		$GLOBALS['sma_com_hooks'][] = [ 'post_type', $type, $args ];

		return new \stdClass();
	}
}

/* ------------------------------------------------------------------ *
 * Hooks                                                               *
 * ------------------------------------------------------------------ */

if ( ! function_exists( 'add_action' ) ) {
	/**
	 * @param string   $tag
	 * @param callable $callback
	 * @param int      $priority
	 * @param int      $acceptedArgs
	 * @return true
	 */
	function add_action( $tag, $callback, $priority = 10, $acceptedArgs = 1 ) {
		$GLOBALS['sma_com_hooks'][] = [ 'action', $tag, $callback, $priority ];

		return true;
	}
}

if ( ! function_exists( 'add_filter' ) ) {
	/**
	 * @param string   $tag
	 * @param callable $callback
	 * @return true
	 */
	function add_filter( $tag, $callback, $priority = 10, $acceptedArgs = 1 ) {
		$GLOBALS['sma_com_hooks'][] = [ 'filter', $tag, $callback, $priority ];

		return true;
	}
}

/* ------------------------------------------------------------------ *
 * WP_Error + REST surface                                             *
 * ------------------------------------------------------------------ */

if ( ! class_exists( 'WP_Error' ) ) {
	/**
	 * Minimal WP_Error double.
	 */
	class WP_Error {

		/** @var array<int, string> */
		public $errors = [];

		/** @var array<int, mixed> */
		public $error_data = [];

		/**
		 * @param string $code
		 * @param string $message
		 * @param mixed  $data
		 */
		public function __construct( $code = '', $message = '', $data = [] ) {
			$this->errors[ $code ] = $message;
			if ( $data !== [] ) {
				$this->error_data[ $code ] = $data;
			}
		}

		/**
		 * @return string First code.
		 */
		public function get_error_code() {
			$codes = array_keys( $this->errors );

			return $codes !== [] ? (string) $codes[0] : '';
		}

		/**
		 * @param string $code
		 * @return mixed|false
		 */
		public function get_error_data( $code = '' ) {
			if ( $code === '' ) {
				return false;
			}

			return $this->error_data[ $code ] ?? false;
		}
	}
}

/**
 * @param string $code
 * @return \WP_Error
 */
function sma_error_stub( $code = 'error' ) { // phpcs:ignore Squiz.Functions.GlobalFunction — WP stub.
	return new \WP_Error( $code, (string) $code, [ 'status' => 400 ] );
}

if ( ! function_exists( 'is_wp_error' ) ) {
	/**
	 * @param mixed $thing
	 * @return bool
	 */
	function is_wp_error( $thing ) {
		return $thing instanceof \WP_Error
			|| ( is_object( $thing ) && isset( $thing->errors ) && is_array( $thing->errors ) );
	}
}

if ( ! class_exists( 'WP_REST_Server' ) ) {
	/**
	 * Minimal method-constant double.
	 */
	class WP_REST_Server {

		const READABLE  = 'GET';
		const CREATABLE = 'POST';
		const ALLMETHODS = 'ANY';
	}
}

if ( ! class_exists( 'WP_REST_Response' ) ) {
	/**
	 * Minimal response double.
	 */
	class WP_REST_Response {

		/** @var mixed */
		public $data;

		/**
		 * @param mixed $data
		 */
		public function __construct( $data = null ) {
			$this->data = $data;
		}

		/**
		 * Real WP API mirror (Phase 8.2 suites read the payload this way).
		 *
		 * @return mixed
		 */
		public function get_data() {
			return $this->data;
		}
	}
}

if ( ! class_exists( 'WP_REST_Request' ) ) {
	/**
	 * Minimal request double for route callbacks.
	 */
	class WP_REST_Request {

		/** @var array<string, mixed> */
		private $params = [];

		/** @var array<string, mixed>|null */
		private $json = [];

		/**
		 * @param array<string, mixed> $params
		 * @param array<string, mixed>|null $json
		 */
		public function __construct( array $params = [] ) {
			$this->setParams( $params );
		}

		/**
		 * @param array<string, mixed> $params
		 * @return void
		 */
		public function setParams( array $params ) {
			$this->params = array_merge( $this->params, $params );
		}

		/**
		 * @param array<string, mixed>|null $json
		 * @return void
		 */
		public function setJson( $json ) {
			$this->json = $json;
		}

		/**
		 * @param string $key
		 * @return mixed|null
		 */
		public function get_param( $key ) {
			return $this->params[ $key ] ?? null;
		}

		/**
		 * @return array
		 */
		public function get_json_params() {
			return is_array( $this->json ) ? $this->json : [];
		}
	}
}

if ( ! function_exists( 'rest_ensure_response' ) ) {
	/**
	 * @param mixed $data
	 * @return \WP_REST_Response
	 */
	function rest_ensure_response( $data ) {
		return new \WP_REST_Response( $data );
	}
}

if ( ! function_exists( 'register_rest_route' ) ) {
	/**
	 * @param string $ns
	 * @param string $route
	 * @param array  $args
	 * @return bool
	 */
	function register_rest_route( $ns, $route, array $args = [] ) {
		$GLOBALS['sma_com_routes'][] = [
			'ns'             => (string) $ns,
			'route'          => (string) $route,
			'methods'        => isset( $args['methods'] ) ? $args['methods'] : '',
			'callback'       => isset( $args['callback'] ) ? $args['callback'] : null,
			'permission'     => isset( $args['permission_callback'] ) ? $args['permission_callback'] : null,
			'args'           => isset( $args['args'] ) ? $args['args'] : [],
		];

		return true;
	}
}

if ( ! function_exists( 'rest_validate_request_arg' ) ) {
	/**
	 * @param mixed $value
	 * @return bool
	 */
	function rest_validate_request_arg( $value, $request = null, $param = '' ) { // phpcs:ignore — WP stub signature.
		return $value !== null;
	}
}


/* ------------------------------------------------------------------ *
 * WooCommerce order doubles (Phase 6)                                 *
 * ------------------------------------------------------------------ */

if ( ! class_exists( 'SMA_Commerce_Product' ) ) {
	/**
	 * Minimal product double: the id is the identity key (never titles).
	 */
	final class SMA_Commerce_Product {
		/**
		 * @var int
		 */
		private $id;

		/**
		 * @param int $id
		 */
		public function __construct( $id ) {
			$this->id = (int) $id;
		}

		/**
		 * @return int
		 */
		public function get_id() {
			return $this->id;
		}
	}
}

if ( ! class_exists( 'SMA_Commerce_OrderItem' ) ) {
	/**
	 * Minimal order-item double.
	 */
	final class SMA_Commerce_OrderItem {
		/**
		 * @var int
		 */
		private $productId;

		/**
		 * @var int
		 */
		private $quantity;

		/**
		 * @var float
		 */
		private $total;

		/**
		 * @param int   $productId
		 * @param int   $quantity
		 * @param float $total
		 */
		public function __construct( $productId, $quantity, $total ) {
			$this->productId = (int) $productId;
			$this->quantity  = (int) $quantity;
			$this->total     = (float) $total;
		}

		/**
		 * @return SMA_Commerce_Product|null Null = missing/deleted product.
		 */
		public function get_product() {
			$post = isset( $GLOBALS['sma_com_posts'][ $this->productId ] ) ? $GLOBALS['sma_com_posts'][ $this->productId ] : null;
			if ( $post === null || ( isset( $post['post_type'] ) ? $post['post_type'] : '' ) !== 'product' ) {
				return null;
			}

			return new SMA_Commerce_Product( $this->productId );
		}

		/**
		 * @return int
		 */
		public function get_quantity() {
			return $this->quantity;
		}

		/**
		 * @return float
		 */
		public function get_total() {
			return $this->total;
		}
	}
}

if ( ! class_exists( 'SMA_Commerce_Order' ) ) {
	/**
	 * Minimal WC order double.
	 */
	final class SMA_Commerce_Order {
		/**
		 * @var string
		 */
		private $status;

		/**
		 * @var SMA_Commerce_OrderItem[]
		 */
		private $items;

		/**
		 * @var int
		 */
		private $customerId;

		/**
		 * @param string $status     WooCommerce status slug.
		 * @param array  $items      [ [ productId, quantity, lineTotal ], ... ].
		 * @param int    $customerId Customer user id (0 = guest).
		 */
		public function __construct( $status, array $items, $customerId = 0 ) {
			$this->status     = (string) $status;
			$this->items      = [];
			$this->customerId = (int) $customerId;
			foreach ( $items as $item ) {
				$this->items[] = new SMA_Commerce_OrderItem( $item[0], $item[1], $item[2] );
			}
		}

		/**
		 * @return SMA_Commerce_OrderItem[]
		 */
		public function get_items() {
			return $this->items;
		}

		/**
		 * @return string
		 */
		public function get_status() {
			return $this->status;
		}

		/**
		 * @return int
		 */
		public function get_customer_id() {
			return $this->customerId;
		}
	}
}

if ( ! function_exists( 'sma_commercial_seed_order' ) ) {
	/**
	 * Seed one order in the in-process order store.
	 *
	 * @param int    $orderId Order id (post id space: use large ids).
	 * @param string $status  WooCommerce status slug.
	 * @param array  $items   [ [ productId, quantity, lineTotal ], ... ].
	 * @param int    $customerId Customer user id (0 = guest).
	 * @return void
	 */
	function sma_commercial_seed_order( $orderId, $status, array $items, $customerId = 0 ) {
		$GLOBALS['sma_com_orders'][ (int) $orderId ] = [
			'status'   => (string) $status,
			'items'    => $items,
			'customer' => (int) $customerId,
		];
	}
}

if ( ! function_exists( 'sma_commercial_remove_order' ) ) {
	/**
	 * Simulate an unreadable/unknown order (the gateway null-path).
	 *
	 * @param int $orderId
	 * @return void
	 */
	function sma_commercial_remove_order( $orderId ) {
		unset( $GLOBALS['sma_com_orders'][ (int) $orderId ] );
	}
}

if ( ! function_exists( 'wc_get_order' ) ) {
	/**
	 * WooCommerce order/refund reader double: null = unknown order
	 * (the same semantic the real API exposes for non-order/absent
	 * ids). P7.2: refund ids (seeded via sma_commercial_seed_refund)
	 * dispatch to the refund double.
	 *
	 * @param int $orderId
	 * @return SMA_Commerce_Order|SMA_Commerce_Refund|null
	 */
	function wc_get_order( $orderId = false ) {
		$orderId = (int) $orderId;
		if ( $orderId < 1 ) {
			return null;
		}
		if ( isset( $GLOBALS['sma_com_refunds'][ $orderId ] ) ) {
			$refund = $GLOBALS['sma_com_refunds'][ $orderId ];

			return new SMA_Commerce_Refund(
				$refund['id'],
				$refund['order'],
				$refund['amount'],
				$refund['reason'],
				is_array( $refund['items'] ) ? $refund['items'] : []
			);
		}
		if ( ! isset( $GLOBALS['sma_com_orders'][ $orderId ] ) ) {
			return null;
		}

		$order = $GLOBALS['sma_com_orders'][ $orderId ];

		return new SMA_Commerce_Order(
			$order['status'],
			is_array( $order['items'] ) ? $order['items'] : [],
			(int) ( $order['customer'] ?? 0 )
		);
	}
}

/* ==========================================================================
 * P7.2 WooCommerce refund doubles (the same duck-typed surface the
 * gateway's readRefund() probes: get_amount/get_items/get_parent_id/
 * get_reason; refund items get_product_id/get_quantity/get_total).
 * ======================================================================== */

if ( ! class_exists( 'SMA_Commerce_RefundItem' ) ) {
	/**
	 * Minimal WC refund item double: positive refunded magnitudes.
	 */
	final class SMA_Commerce_RefundItem {
		/**
		 * @var int
		 */
		private $productId;

		/**
		 * @var int
		 */
		private $quantity;

		/**
		 * @var float
		 */
		private $total;

		/**
		 * @param int   $productId
		 * @param int   $quantity
		 * @param float $total
		 */
		public function __construct( $productId, $quantity, $total ) {
			$this->productId = (int) $productId;
			$this->quantity  = (int) $quantity;
			$this->total     = (float) $total;
		}

		/**
		 * @return int
		 */
		public function get_product_id() {
			return $this->productId;
		}

		/**
		 * @return int
		 */
		public function get_quantity() {
			return $this->quantity;
		}

		/**
		 * @return float
		 */
		public function get_total() {
			return $this->total;
		}
	}
}

if ( ! class_exists( 'SMA_Commerce_Refund' ) ) {
	/**
	 * Minimal WC refund order double (a refund IS a wc order to wc_get_order).
	 */
	final class SMA_Commerce_Refund {
		/**
		 * @var int
		 */
		private $id;

		/**
		 * @var int
		 */
		private $parentId;

		/**
		 * @var float
		 */
		private $amount;

		/**
		 * @var string
		 */
		private $reason;

		/**
		 * @var SMA_Commerce_RefundItem[]
		 */
		private $items;

		/**
		 * @param int    $id
		 * @param int    $parentId Parent order id.
		 * @param float  $amount   Positive refunded magnitude.
		 * @param string $reason
		 * @param array  $items    [ [ productId, quantity, refundedLineTotal ], ... ].
		 */
		public function __construct( $id, $parentId, $amount, $reason = '', array $items = [] ) {
			$this->id       = (int) $id;
			$this->parentId = (int) $parentId;
			$this->amount   = abs( (float) $amount );
			$this->reason   = (string) $reason;
			$this->items    = [];
			foreach ( $items as $item ) {
				$this->items[] = new SMA_Commerce_RefundItem( $item[0], $item[1], $item[2] );
			}
		}

		/**
		 * @return SMA_Commerce_RefundItem[]
		 */
		public function get_items() {
			return $this->items;
		}

		/**
		 * @return float
		 */
		public function get_amount() {
			return $this->amount;
		}

		/**
		 * @return string
		 */
		public function get_reason() {
			return $this->reason;
		}

		/**
		 * @return int
		 */
		public function get_parent_id() {
			return $this->parentId;
		}
	}
}

if ( ! function_exists( 'sma_commercial_seed_refund' ) ) {
	/**
	 * Seed ONE refund in the in-process refund store.
	 *
	 * @param int    $refundId Refund id (MUST not collide with order ids).
	 * @param int    $orderId  Parent order id.
	 * @param float  $amount   Positive refunded magnitude.
	 * @param array  $items    [ [ productId, quantity, refundedLineTotal ], ... ].
	 * @param string $reason
	 * @return void
	 */
	function sma_commercial_seed_refund( $refundId, $orderId, $amount, array $items = [], $reason = '' ) {
		$GLOBALS['sma_com_refunds'][ (int) $refundId ] = [
			'id'     => (int) $refundId,
			'order'  => (int) $orderId,
			'amount' => (float) $amount,
			'reason' => (string) $reason,
			'items'  => $items,
		];
	}
}

if ( ! function_exists( 'sma_commercial_remove_refund' ) ) {
	/**
	 * Simulate an unreadable/unknown refund (the gateway null-path).
	 *
	 * @param int $refundId
	 * @return void
	 */
	function sma_commercial_remove_refund( $refundId ) {
		unset( $GLOBALS['sma_com_refunds'][ (int) $refundId ] );
	}
}
