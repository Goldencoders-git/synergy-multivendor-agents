<?php
/**
 * Client layer for the integration-http harness (Phase 1.3.1).
 *
 * Additive test infrastructure only.
 *
 * SMA_IT_Client    — real HTTP client against the pinned projects.test host:
 *                    REST with Application-Password Basic auth, AJAX through
 *                    a browser-compatible cookie login + in-page nonce
 *                    scrape, state snapshots through the WP-CLI statecheck
 *                    helper (read-only DB reads).
 * SMA_IT_MockClient — canned responses mirroring the production evidence,
 *                    used by the runner's --selftest mode so the contract
 *                    engine is validated without touching the site.
 *
 * Security notes:
 *  - Sessions are normal WordPress cookie logins (wp-login.php). Credentials
 *    arrive via environment/credential file — never hard-coded, never echoed.
 *  - The state toolchain never mutates; it only reads snapshots.
 *
 * @package SMA_IT (tests/integration-http, global namespace — harness only)
 */

/**
 * State snapshots: shells out to WP-CLI eval-file with the fixtures payload
 * (mode `statecheck`), strictly read-only.
 */
final class SMA_IT_State {

	/** @var string */
	private $wp_cli;
	/** @var string */
	private $wp_root;
	/** @var string plugin-ish root path (contains tests/) */
	private $plugin_root;
	/** @var string */
	private $site_url;

	/**
	 * @param string $wp_cli Path to wp.bat / wp binary.
	 * @param string $wp_root WordPress root (site path).
	 * @param string $plugin_root Path containing tests/integration-http.
	 * @param string $site_url URL used for --url context.
	 */
	public function __construct( $wp_cli, $wp_root, $plugin_root, $site_url ) {
		$this->wp_cli      = $wp_cli;
		$this->wp_root     = $wp_root;
		$this->plugin_root = $plugin_root;
		$this->site_url    = $site_url;
	}

	/**
	 * Run the statecheck mode and decode the JSON line.
	 *
	 * @param string $kind 'user'|'variation'.
	 * @param string $key  Login (user) or numeric id (variation).
	 * @return array|null Snapshot or null when the record does not exist.
	 */
	public function snapshot( $kind, $key ) {
		$payload = $this->plugin_root . '/tests/integration-http/fixtures-wp.php';
		$cmd = 'cmd /c '
			. escapeshellarg( $this->wp_cli )
			. ' eval-file ' . escapeshellarg( $payload )
			. ' statecheck ' . escapeshellarg( $kind ) . ' ' . escapeshellarg( (string) $key )
			. ' --url=' . escapeshellarg( $this->site_url )
			. ' --path=' . escapeshellarg( $this->wp_root );

		$out = array();
		$code = 0;
		exec( $cmd, $out, $code );
		if ( 0 !== $code ) {
			throw new RuntimeException( 'statecheck failed (exit ' . $code . ') for ' . $kind . ' ' . $key );
		}
		foreach ( $out as $line ) {
			$trim = trim( $line );
			if ( '' === $trim || '{' !== $trim[0] ) {
				continue; // skip WP-CLI banner lines.
			}
			$data = json_decode( $trim, true );
			if ( is_array( $data ) ) {
				return $data;
			}
		}
		return null;
	}
}

/**
 * One authenticated (or anonymous) browser-like session with its own
 * WordPress cookie jar and, once fetched, the become-a-representative nonce.
 */
final class SMA_IT_Session {

	/** @var SMA_IT_Http */
	private $http;
	/** @var string login name */
	public $login;
	/** @var string */
	private $wp_pass;
	/** @var array<string,string> cookie jar */
	private $cookies = array();
	/** @var string|null */
	private $nonce = null;

	public function __construct( SMA_IT_Http $http, $login, $wp_pass ) {
		$this->http    = $http;
		$this->login   = $login;
		$this->wp_pass = $wp_pass;
	}

	/**
	 * wp-login.php cookie flow (browser-compatible; test-cookie first).
	 *
	 * @return void
	 */
	public function login() {
		$fields = array(
			'log'         => $this->login,
			'pwd'         => $this->wp_pass,
			'rememberme'  => 'forever',
			'wp-submit'   => 'Log In',
			'redirect_to' => $this->http->base_url() . '/my-account/',
			'testcookie'  => '1',
		);
		$resp = $this->http->request( 'POST', '/wp-login.php', array(
			'body'    => http_build_query( $fields ),
			'cookies' => array( 'wordpress_test_cookie' => 'WP Cookie check' ),
		) );
		$this->absorb_cookies( $resp );

		$logged_in = false;
		foreach ( array_keys( $this->cookies ) as $name ) {
			if ( 0 === strpos( $name, 'wordpress_logged_in_' ) ) {
				$logged_in = true;
			}
		}
		if ( ! $logged_in ) {
			throw new RuntimeException( 'wp-login.php did not establish a session for user (names only, no secrets): ' . $this->login );
		}
	}

	/**
	 * Scrape the become-a-representative nonce from a WooCommerce my-account
	 * page (rendered by woocommerce_after_my_account hook; see Phase 1.3.1
	 * preflight). Bounded: at most the listed candidate pages.
	 *
	 * @return string
	 */
	public function fetch_nonce() {
		if ( null !== $this->nonce ) {
			return $this->nonce;
		}
		foreach ( array( '/my-account/', '/my-account/representative-documents/' ) as $path ) {
			$resp = $this->http->request( 'GET', $path, array( 'cookies' => $this->cookies ) );
			if ( 200 !== $resp->get_status() ) {
				continue;
			}
			if ( false !== strpos( $resp->get_body(), 'synergy-become-representative-btn' )
				&& preg_match( "/nonce:\s*'([a-f0-9]+)/", $resp->get_body(), $m ) ) {
				$this->nonce = $m[1];
				return $this->nonce;
			}
		}
		throw new RuntimeException(
			'become-a-representative nonce not found on my-account pages for ' . $this->login
			. ' — is the account already a representative/seller, or did the account section change?'
		);
	}

	private function absorb_cookies( SMA_IT_Response $resp ) {
		foreach ( $resp->get_set_cookies() as $raw ) {
			$pair = sma_it_parse_set_cookie( $raw );
			if ( $pair ) {
				$this->cookies[ $pair['name'] ] = $pair['value'];
			}
		}
	}

	public function cookies() {
		return $this->cookies;
	}
}

/**
 * Real client used by the live runner.
 */
final class SMA_IT_Client {

	/** @var SMA_IT_Http */
	private $http;
	/** @var array descriptors: key => [login,id,app_password,wp_pass] */
	private $creds;
	/** @var SMA_IT_State|null */
	private $state;
	/** @var array<string,SMA_IT_Session> */
	private $sessions = array();
	/** @var bool */
	private $state_enabled;

	/**
	 * @param SMA_IT_Http   $http Transport.
	 * @param array         $creds Keyed user descriptors (logins/app passwords/ids).
	 * @param SMA_IT_State|null $state Snapshot tool (null disables integrity checks).
	 */
	public function __construct( SMA_IT_Http $http, array $creds, $state = null ) {
		$this->http          = $http;
		$this->creds         = $creds;
		$this->state         = $state;
		$this->state_enabled = ( $state instanceof SMA_IT_State );
	}

	/**
	 * REST request; $user_key null = anonymous. Basic auth via the user's
	 * Application Password (username + app password — never an admin login
	 * password).
	 *
	 * @param string|null $user_key Credentials key or null.
	 * @param string      $method   GET/POST.
	 * @param string      $path     /wp-json/... path.
	 * @param array       $params   Query/body params.
	 * @return SMA_IT_Response
	 */
	public function rest( $user_key, $method, $path, array $params = array() ) {
		$headers = array( 'Accept: application/json' );
		$opts    = array( 'headers' => $headers );

		if ( null !== $user_key ) {
			if ( empty( $this->creds[ $user_key ]['app_password'] ) ) {
				throw new RuntimeException( "Missing application password record for user key '{$user_key}' (credential file incomplete)." );
			}
			$login = $this->creds[ $user_key ]['login'];
			$headers[] = 'Authorization: Basic ' . base64_encode( $login . ':' . $this->creds[ $user_key ]['app_password'] );
			$opts['headers'] = $headers;
		}

		if ( 'GET' === strtoupper( $method ) ) {
			$url = $path . ( $params ? ( ( strpos( $path, '?' ) === false ? '?' : '&' ) . http_build_query( $params ) ) : '' );
			return $this->http->request( 'GET', $url, $opts );
		}
		$opts['body'] = http_build_query( $params );
		return $this->http->request( $method, $path, $opts );
	}

	/**
	 * admin-ajax.php POST. $user_key null sends no cookies (anonymous).
	 *
	 * @param string|null $user_key Credentials key or null.
	 * @param array       $post     action/data/nonce payload.
	 * @return SMA_IT_Response
	 */
	public function ajax( $user_key, array $post ) {
		$opts = array( 'body' => http_build_query( $post ) );
		if ( null !== $user_key ) {
			$opts['cookies'] = $this->ensure_session( $user_key )->cookies();
		}
		return $this->http->request( 'POST', '/wp-admin/admin-ajax.php', $opts );
	}

	/**
	 * Fresh/valid nonce as the given session user would see it.
	 *
	 * @param string $user_key Credentials key.
	 * @return string
	 */
	public function nonce_for( $user_key ) {
		return $this->ensure_session( $user_key )->fetch_nonce();
	}

	private function ensure_session( $user_key ) {
		if ( isset( $this->sessions[ $user_key ] ) ) {
			return $this->sessions[ $user_key ];
		}
		if ( empty( $this->creds[ $user_key ]['wp_pass'] ) ) {
			throw new RuntimeException( "Missing wp password record for user key '{$user_key}' (needed for the cookie AJAX flow)." );
		}
		$session = new SMA_IT_Session( $this->http, $this->creds[ $user_key ]['login'], $this->creds[ $user_key ]['wp_pass'] );
		$session->login();
		$this->sessions[ $user_key ] = $session;
		return $session;
	}

	/**
	 * Before/after state snapshot for integrity checks.
	 *
	 * @param string $kind 'user'|'variation'.
	 * @param string $key  login or id.
	 * @return array|null
	 */
	public function state( $kind, $key ) {
		if ( ! $this->state_enabled ) {
			return null;
		}
		return $this->state->snapshot( $kind, $key );
	}
}

/**
 * Mock client for --selftest: canned responses shaped exactly like the
 * documented production behavior; no network, no fixtures, no site contact.
 */
final class SMA_IT_MockClient {

	/** @var array descriptor-like fixtures used by the canned world */
	public $fx;
	/** @var array<string,array> snapshot world (mutated by simulated success paths) */
	private $world;
	/** @var bool|null fault injection: override for one specific signature */
	public $fault = null;
	/** @var array<int,string> request log */
	public $log = array();

	public function __construct( array $fx ) {
		$this->fx = $fx;
		$this->world = array(
			'admin'      => array( 'login' => $fx['admin']['login'],      'roles' => array( 'administrator' ) ),
			'customer1'  => array( 'login' => $fx['customer1']['login'],  'roles' => array( 'customer' ) ),
			'customer2'  => array( 'login' => $fx['customer2']['login'],  'roles' => array( 'customer', 'editor' ) ),
		);
	}

	/**
	 * Convenience for tests: convert a canned payload to a Response.
	 */
	private function resp( $status, array $headers, $body ) {
		return new SMA_IT_Response( $status, $headers, $body );
	}

	public function rest( $user_key, $method, $path, array $params = array() ) {
		$sig = 'REST ' . $method . ' ' . $path . ' user=' . ( $user_key ?? 'anon' );
		$this->log[] = $sig;

		// Phase 1.4 (R6): the bot route MUST be matched before the updateproduct
		// branch — /updateproductbybot CONTAINS /updateproduct, and a strpos
		// on the prefix alone would mis-route the bot canned world.
		if ( false !== strpos( $path, '/updateproductbybot' ) ) {
			if ( null === $user_key ) {
				return $this->canned_or_fault( $sig, array( 401, array(), wp_json_encode( array( 'code' => 'rest_unauthorized', 'message' => 'You must be logged in.', 'data' => array( 'status' => 401 ) ) ) ) );
			}
			if ( 'subscriber' === $user_key ) {
				return $this->canned_or_fault( $sig, array( 403, array(), wp_json_encode( array( 'code' => 'rest_forbidden', 'message' => 'You are not allowed to modify products.', 'data' => array( 'status' => 403 ) ) ) ) );
			}
			// Authoritative caller: canned success (meta-flip behavior is
			// covered by the PHPUnit extended suite, not by the gate contract).
			return $this->canned_or_fault( $sig, array( 200, array(), wp_json_encode( array( 'success' => true ) ) ) );
		}
		if ( false !== strpos( $path, '/updateproduct' ) ) {
			if ( null === $user_key ) {
				return $this->canned_or_fault( $sig, array( 401, array(), wp_json_encode( array( 'code' => 'rest_unauthorized', 'message' => 'You must be logged in.', 'data' => array( 'status' => 401 ) ) ) ) );
			}
			if ( 'subscriber' === $user_key ) {
				return $this->canned_or_fault( $sig, array( 403, array(), wp_json_encode( array( 'code' => 'rest_forbidden', 'message' => 'You are not allowed to modify products.', 'data' => array( 'status' => 403 ) ) ) ) );
			}
			if ( 'admin' === $user_key ) {
				// Orphan variation: production answers 403 rest_forbidden and persists nothing.
				return $this->canned_or_fault( $sig, array( 403, array(), wp_json_encode( array( 'code' => 'rest_forbidden', 'message' => 'You are not allowed to modify this product.', 'data' => array( 'status' => 403 ) ) ) ) );
			}
		}
		if ( false !== strpos( $path, '/gettotalusers' ) ) {
			if ( null === $user_key ) {
				return $this->canned_or_fault( $sig, array( 401, array(), wp_json_encode( array( 'code' => 'rest_unauthorized', 'message' => 'You must be logged in.', 'data' => array( 'status' => 401 ) ) ) ) );
			}
			if ( 'subscriber' === $user_key ) {
				return $this->canned_or_fault( $sig, array( 403, array(), wp_json_encode( array( 'code' => 'rest_forbidden', 'message' => 'You are not allowed to access this resource.', 'data' => array( 'status' => 403 ) ) ) ) );
			}
			// list_users-only caller: admin hidden by production build_response.
			$users = array(
				array( 'id' => $this->fx['listuser']['id'], 'first_name' => '', 'last_name' => '', 'user_login' => $this->fx['listuser']['login'], 'display_name' => $this->fx['listuser']['login'], 'roles' => array( 'editor' ) ),
				array( 'id' => $this->fx['customer1']['id'], 'first_name' => '', 'last_name' => '', 'user_login' => $this->fx['customer1']['login'], 'display_name' => $this->fx['customer1']['login'], 'roles' => array( 'customer' ) ),
			);
			return $this->canned_or_fault( $sig, array( 200, array(), wp_json_encode( array( 'success' => true, 'users' => $users ) ) ) );
		}
		if ( false !== strpos( $path, '/invoice/get-code' ) ) {
			return $this->canned_or_fault( $sig, array( 503, array(), wp_json_encode( array( 'code' => 'sma_rest_invoice_login_disabled', 'message' => 'Invoice login is not available.', 'data' => array( 'status' => 503 ) ) ) ) );
		}
		if ( false !== strpos( $path, '/invoice/verify' ) ) {
			return $this->canned_or_fault( $sig, array( 503, array(), wp_json_encode( array( 'code' => 'sma_rest_invoice_verify_disabled', 'message' => 'Invoice verification is not available.', 'data' => array( 'status' => 503 ) ) ) ) );
		}
		throw new RuntimeException( 'MockClient: un-mocked REST path ' . $path );
	}

	public function ajax( $user_key, array $post ) {
		$sig = 'AJAX user=' . ( $user_key ?? 'anon' ) . ' nonce-present=' . ( isset( $post['nonce'] ) ? '1' : '0' ) . ' data=' . ( isset( $post['data'] ) ? $post['data'] : '' );
		$this->log[] = $sig;

		if ( null === $user_key ) {
			// Core gate (wp-admin/admin-ajax.php:195–196): wp_die('0', 400).
			return $this->canned_or_fault( $sig, array( 400, array(), '0' ) );
		}

		$valid_nonce = true;
		$acting      = $user_key;

		if ( ! isset( $post['nonce'] ) ) {
			$valid_nonce = false;
		} elseif ( 'mock-session-nonce-' . $user_key !== $post['nonce'] ) {
			// Wrong nonce (also the foreign-session case): same deny branch.
			$valid_nonce = false;
		}

		if ( ! $valid_nonce ) {
			return $this->canned_or_fault( $sig, array( 403, array(), wp_json_encode( array( 'success' => false, 'data' => array( 'message' => 'Security check failed. Please reload the page and try again.', 'status' => 403 ) ) ) ) );
		}

		// Phase 1.4: production-accurate target resolution (strict digits).
		// Only a trimmed all-digit `data` becomes a target id; empty, negative,
		// decimal or garbage values fall back to requesting-user SELF — mirroring
		// RepresentativeAjax.php:171–182 (the A9 contract depends on this shape).
		$requested = 0;
		if ( isset( $post['data'] ) && ! is_array( $post['data'] ) ) {
			$raw = trim( (string) $post['data'] );
			if ( '' !== $raw && ctype_digit( $raw ) ) {
				$requested = (int) $raw;
			}
		}
		$self = ( 0 === $requested ) ? $this->fx[ $acting ]['id'] : $requested;

		if ( $self !== $this->fx[ $acting ]['id'] ) {
			// Cross-target: needs edit_user capability — only admin has it.
			if ( 'admin' !== $acting ) {
				return $this->canned_or_fault( $sig, array( 403, array(), wp_json_encode( array( 'success' => false, 'data' => array( 'message' => 'You are not allowed to manage this account.', 'status' => 403 ) ) ) ) );
			}
		}

		$target_key = $this->key_of_id( $self );
		if ( null === $target_key ) {
			return $this->canned_or_fault( $sig, array( 400, array(), wp_json_encode( array( 'success' => false, 'data' => array( 'message' => 'Invalid user.', 'status' => 400 ) ) ) ) );
		}

		// Simulate the production conversion (roles flip; other roles survive;
		// add_role() has no-op dedup semantics — repeats never duplicate).
		$this->world[ $target_key ]['roles'] = array_values( array_unique( array_diff(
			array_merge( (array) $this->world[ $target_key ]['roles'], array( 'representative' ) ),
			array( 'customer' )
		) ) );

		return $this->canned_or_fault( $sig, array( 200, array(), wp_json_encode( array( 'success' => true, 'data' => array( 'html' => '<div>became-a-representative-section</div>' ) ) ) ) );
	}

	public function nonce_for( $user_key ) {
		$this->log[] = 'NONCE ' . $user_key;
		return 'mock-session-nonce-' . $user_key;
	}

	public function state( $kind, $key ) {
		$this->log[] = 'STATE ' . $kind . ' ' . $key;
		if ( 'user' === $kind ) {
			foreach ( $this->world as $k => $rec ) {
				if ( $rec['login'] === $key ) {
					return array( 'id' => $this->fx[ $k ]['id'], 'login' => $key, 'roles' => array_values( $rec['roles'] ) );
				}
			}
			return null;
		}
		// variation snapshot — constant canned world.
		return array( 'id' => (int) $key, 'parent' => $this->fx['orphan_parent'], 'regular_price' => '5', 'author' => '1' );
	}

	private function key_of_id( $id ) {
		foreach ( $this->fx as $k => $rec ) {
			if ( isset( $rec['id'] ) && $rec['id'] === $id ) {
				return $k;
			}
		}
		return null;
	}

	private function canned_or_fault( $sig, array $canned ) {
		if ( null !== $this->fault && 0 === strpos( $sig, $this->fault ) ) {
			list( $status, $headers, $body ) = $canned;
			// Corrupt exactly the status code to prove the engine catches it.
			return new SMA_IT_Response( 200 + ( 403 === $status ? 20 : 0 ), $headers, $body );
		}
		return new SMA_IT_Response( $canned[0], $canned[1], $canned[2] );
	}
}
