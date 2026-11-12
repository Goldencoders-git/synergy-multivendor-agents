<?php
/**
 * Contract engine for the integration-http harness (Phase 1.3.1).
 *
 * Additive test infrastructure only. The contracts are the black-box
 * equivalents of the PHPUnit integration contracts that do not require
 * Dokan (see the Phase 1.3 reassessment): 12 core contracts plus 3 Phase 1.4
 * additions (R6 bot-route gates, A8 conversion idempotence, A9 malformed-data
 * self fallback). Every denied/invalid write request
 * verifies BOTH the HTTP contract AND state integrity (before/after
 * snapshots); successful state-changing cases act only on harness-owned
 * fixtures.
 *
 * HTTP-status fidelity note (documented in PREFLIGHT.md):
 *  - The handler-level 401 for the logged-out AJAX caller (RepresentativeAjax
 *    :161–163) is consumed by the core admin-ajax.php gate (wp_die('0', 400),
 *    core lines 195–196 in this WP 7.1.3 install) — the black-box assertion
 *    therefore expects HTTP 400 + body `0` for that case. The handler-level
 *    401 branch remains covered by the unchanged PHPUnit suite in a
 *    dedicated WP test environment.
 *
 * @package SMA_IT (tests/integration-http, global namespace — harness only)
 */

/**
 * Assertion accumulator for one contract; PASS when no assertion failed.
 */
final class SMA_IT_Outcome {

	public $id;
	public $name;
	public $details = array();
	private $failed = false;

	public function __construct( $id, $name ) {
		$this->id   = $id;
		$this->name = $name;
	}

	public function assert_true( $cond, $message ) {
		if ( $cond ) {
			$this->details[] = '  ok: ' . $message;
		} else {
			$this->failed    = true;
			$this->details[] = '  FAIL: ' . $message;
		}
	}

	/**
	 * Snapshot equality (deny path: nothing must change).
	 */
	public function assert_state_unchanged( $before, $after, $what ) {
		$this->assert_true(
			is_array( $before ) && is_array( $after ) && serialize( $before ) === serialize( $after ),
			$what . ' state before/after must be identical'
		);
	}

	public function to_result() {
		return array(
			'id'     => $this->id,
			'name'   => $this->name,
			'status' => $this->failed ? 'FAIL' : 'PASS',
			'detail' => implode( "\n", $this->details ),
		);
	}
}

/**
 * The engine. $client is either SMA_IT_Client (live) or SMA_IT_MockClient
 * (selftest) obeying the same method surface.
 */
final class SMA_IT_Engine {

	/** @var object client with rest()/ajax()/nonce_for()/state() */
	private $client;
	/** @var array fixture descriptors (login/id per keyed user, orphan ids) */
	private $fx;

	public function __construct( $client, array $fx ) {
		$this->client = $client;
		$this->fx     = $fx;
	}

	/**
	 * The three Dokan-gated PHPUnit contracts, reported as SKIP-EXPECTED.
	 *
	 * @return array
	 */
	public function dokan_skips() {
		$reason = 'Dokan (dokan-lite) is inactive on projects.test and activation is not approved; '
			. 'these contracts require the Dokan seller role / vendor fixtures (RestSecurityTest.php:69,93,113). '
			. 'Covered by the unchanged PHPUnit suite once a dedicated Dokan-enabled environment exists.';
		return array(
			array(
				'id'     => 'S1_dokan_cross_vendor_edit_denied',
				'name'   => 'Dokan vendor cannot edit another vendor product (PHPUnit: test_updateproduct_denies_cross_vendor_edit_and_leaves_state_intact)',
				'status' => 'SKIP-EXPECTED',
				'detail' => $reason,
			),
			array(
				'id'     => 'S2_dokan_owner_edit_allowed',
				'name'   => 'Dokan vendor updates own product (PHPUnit: test_updateproduct_allows_owner_edit)',
				'status' => 'SKIP-EXPECTED',
				'detail' => $reason,
			),
			array(
				'id'     => 'S3_dokan_variation_authorization_follows_parent',
				'name'   => 'Variation editing authorization follows the parent for Dokan vendors (PHPUnit: test_updateproduct_variation_authorization_follows_parent)',
				'status' => 'SKIP-EXPECTED',
				'detail' => $reason,
			),
		);
	}

	/**
	 * Single source of truth for the live contract list:
	 * array( id, name, engine-method ). Used by run() and by --dry-run.
	 *
	 * @return array
	 */
	public function describe() {
		return array(
			array( 'R1', 'updateproduct route: 401 anonymous / 403 insufficient role (PHPUnit: test_updateproduct_route_rejects_anonymous_and_insufficient_roles)', 'c_updateproduct_route_rejects_anonymous_and_insufficient_roles' ),
			array( 'R2', 'gettotalusers: 401 anonymous / 403 without list_users / edit_users accounts hidden (PHPUnit: test_getusers_requires_list_users_and_filters_privileged)', 'c_getusers_requires_list_users_and_filters_privileged' ),
			array( 'R3', 'invoice/get-code disabled for every caller, no token material (PHPUnit: test_getcode_endpoint_is_disabled_for_everyone)', 'c_getcode_endpoint_is_disabled' ),
			array( 'R4', 'invoice/verify disabled, no OTP material (PHPUnit: test_verify_endpoint_is_disabled_for_everyone)', 'c_verify_endpoint_is_disabled' ),
			array( 'R5', 'updateproduct fails closed for a broken-parent variation (PHPUnit: test_updateproduct_fails_closed_for_missing_parent)', 'c_updateproduct_fails_closed_for_missing_parent' ),
			array( 'A1', 'AJAX missing nonce denies and converts nobody (PHPUnit: test_missing_nonce_denies_and_converts_nobody)', 'c_ajax_missing_nonce_denies' ),
			array( 'A2', 'AJAX invalid nonce denies (PHPUnit: test_invalid_nonce_denies)', 'c_ajax_invalid_nonce_denies' ),
			array( 'A3', 'nonce minted for a foreign session/action denies (PHPUnit: test_foreign_action_nonce_denies)', 'c_ajax_foreign_action_nonce_denies' ),
			array( 'A4', 'logged-out caller denied before any conversion (PHPUnit: test_logged_out_is_denied)', 'c_ajax_logged_out_is_denied' ),
			array( 'A5', 'self-service conversion succeeds and preserves unrelated roles (PHPUnit: test_valid_self_conversion_preserves_other_roles)', 'c_ajax_valid_self_conversion_preserves_other_roles' ),
			array( 'A6', 'non-privileged caller cannot convert another account, target untouched (PHPUnit: test_non_privileged_cannot_convert_others)', 'c_ajax_non_privileged_cannot_convert_others' ),
			array( 'A7', 'edit_users holder converts others; unknown target answers 400 (PHPUnit: test_edit_users_holder_conversion_paths)', 'c_ajax_edit_users_holder_conversion_paths' ),
			array( 'R6', 'updateproductbybot route: 401 anonymous / 403 without manage_woocommerce (Phase 1.4; PHPUnit: RestSecurityExtendedTest.php::test_updateproductbybot_route_gates)', 'c_updateproductbybot_route_gates' ),
			array( 'A8', 'repeated self conversion is idempotent: second call answers success again, no role churn (Phase 1.4; PHPUnit: RepresentativeAjaxExtendedTest.php::test_repeated_self_conversion_is_idempotent)', 'c_ajax_repeated_conversion_idempotent' ),
			array( 'A9', 'malformed data falls back to SELF: garbage/negative/decimal values convert the caller, not a fabricated target (Phase 1.4; PHPUnit: RepresentativeAjaxExtendedTest.php::test_malformed_data_falls_back_to_self)', 'c_ajax_malformed_data_falls_back_to_self' ),
		);
	}

	/**
	 * Run all 15 black-box contracts.
	 *
	 * @return array Outcome arrays in fixed order (15 entries).
	 */
	public function run() {
		$results = array();
		foreach ( $this->describe() as $spec ) {
			$method = $spec[2];
			$results[] = $this->$method();
		}
		return $results;
	}

	/* ----------------------------------------------------------------- REST */

	private function c_updateproduct_route_rejects_anonymous_and_insufficient_roles() {
		$o = new SMA_IT_Outcome( 'R1', 'updateproduct route: 401 anonymous / 403 insufficient role (PHPUnit: test_updateproduct_route_rejects_anonymous_and_insufficient_roles)' );

		$anon = $this->client->rest( null, 'GET', '/wp-json/synergy/v1/updateproduct', array( 'id' => '1', 'is_in_stock' => '1' ) );
		$o->assert_true( 401 === $anon->get_status(), 'anonymous GET answers 401 (got ' . $anon->get_status() . ')' );

		$sub = $this->client->rest( 'subscriber', 'GET', '/wp-json/synergy/v1/updateproduct', array( 'id' => '1', 'is_in_stock' => '1' ) );
		$o->assert_true( 403 === $sub->get_status(), 'subscriber GET answers 403 (got ' . $sub->get_status() . ')' );
		$json = $sub->json();
		$o->assert_true( is_array( $json ) && 'rest_forbidden' === ( $json['code'] ?? '' ), 'subscriber denial body carries code rest_forbidden' );

		return $o->to_result();
	}

	private function c_getusers_requires_list_users_and_filters_privileged() {
		$o = new SMA_IT_Outcome( 'R2', 'gettotalusers: 401 anonymous / 403 without list_users / edit_users accounts hidden (PHPUnit: test_getusers_requires_list_users_and_filters_privileged)' );

		$anon = $this->client->rest( null, 'GET', '/wp-json/synergy/v1/gettotalusers', array() );
		$o->assert_true( 401 === $anon->get_status(), 'anonymous GET answers 401 (got ' . $anon->get_status() . ')' );

		$sub = $this->client->rest( 'subscriber', 'GET', '/wp-json/synergy/v1/gettotalusers', array() );
		$o->assert_true( 403 === $sub->get_status(), 'subscriber GET answers 403 (got ' . $sub->get_status() . ')' );

		$resp = $this->client->rest( 'listuser', 'GET', '/wp-json/synergy/v1/gettotalusers', array() );
		$o->assert_true( 200 === $resp->get_status(), 'list_users-only caller GET answers 200 (got ' . $resp->get_status() . ')' );
		$json = $resp->json();
		$o->assert_true( is_array( $json ) && ! empty( $json['users'] ) && is_array( $json['users'] ), 'body carries a users list' );
		$ids = array();
		foreach ( (array) ( $json['users'] ?? array() ) as $u ) {
			$ids[] = (int) ( $u['id'] ?? 0 );
		}
		$o->assert_true( in_array( (int) $this->fx['listuser']['id'], $ids, true ), "list includes the caller's own fixture id" );
		$o->assert_true( ! in_array( (int) $this->fx['admin']['id'], $ids, true ), 'edit_users-holding fixture admin id is hidden from a list_users-only caller' );

		return $o->to_result();
	}

	private function c_getcode_endpoint_is_disabled() {
		$o = new SMA_IT_Outcome( 'R3', 'invoice/get-code disabled for every caller, no token material (PHPUnit: test_getcode_endpoint_is_disabled_for_everyone)' );

		$resp = $this->client->rest( null, 'GET', '/wp-json/synergy/v1/invoice/get-code', array(
			'user'         => 'anyone@example.local',
			'login_code'   => '0000',
			'consumer_key' => 'x',
		) );
		$o->assert_true( 503 === $resp->get_status(), 'answers 503 (got ' . $resp->get_status() . ')' );
		$json = $resp->json();
		$o->assert_true( is_array( $json ) && 'sma_rest_invoice_login_disabled' === ( $json['code'] ?? '' ), 'body code is sma_rest_invoice_login_disabled' );
		$o->assert_true( false === stripos( $resp->get_body(), 'token' ), 'no token material in the body' );

		return $o->to_result();
	}

	private function c_verify_endpoint_is_disabled() {
		$o = new SMA_IT_Outcome( 'R4', 'invoice/verify disabled, no OTP material (PHPUnit: test_verify_endpoint_is_disabled_for_everyone)' );

		$resp = $this->client->rest( null, 'POST', '/wp-json/synergy/v1/invoice/verify', array(
			'mobile'     => '09000000000',
			'code'       => '0000',
			'first_name' => 'A',
			'last_name'  => 'B',
		) );
		$o->assert_true( 503 === $resp->get_status(), 'answers 503 (got ' . $resp->get_status() . ')' );
		$json = $resp->json();
		$o->assert_true( is_array( $json ) && 'sma_rest_invoice_verify_disabled' === ( $json['code'] ?? '' ), 'body code is sma_rest_invoice_verify_disabled' );
		$o->assert_true( false === stripos( $resp->get_body(), 'token' ) && false === stripos( $resp->get_body(), 'otp' ), 'no OTP/token material in the body' );

		return $o->to_result();
	}

	private function c_updateproduct_fails_closed_for_missing_parent() {
		$o = new SMA_IT_Outcome( 'R5', 'updateproduct fails closed for a broken-parent variation (PHPUnit: test_updateproduct_fails_closed_for_missing_parent)' );

		$orphan_id = (int) $this->fx['orphan_id'];
		$before    = $this->client->state( 'variation', (string) $orphan_id );
		$o->assert_true( is_array( $before ), 'orphan variation fixture snapshot readable (id ' . $orphan_id . ')' );

		$resp = $this->client->rest( 'admin', 'GET', '/wp-json/synergy/v1/updateproduct', array(
			'id'          => (string) $orphan_id,
			'is_in_stock' => '1',
		) );
		$o->assert_true( 403 === $resp->get_status(), 'admin GET on orphan variation answers 403 (got ' . $resp->get_status() . ')' );

		$after = $this->client->state( 'variation', (string) $orphan_id );
		$o->assert_state_unchanged( $before, $after, 'orphan variation' );

		return $o->to_result();
	}

	/* ----------------------------------------------------------------- AJAX */

	/**
	 * Build the admin-ajax action payload.
	 */
	private function payload( $nonce, $data = null ) {
		$p = array( 'action' => 'change_customer_to_representative_request' );
		if ( null !== $data ) {
			$p['data'] = (string) $data;
		}
		if ( null !== $nonce ) {
			$p['nonce'] = $nonce;
		}
		return $p;
	}

	/**
	 * Same outcome, executed strictly before any success conversion: a nonce
	 * whose action/session is wrong must never convert anybody.
	 */
	private function c_ajax_missing_nonce_denies() {
		$o    = new SMA_IT_Outcome( 'A1', 'AJAX missing nonce denies and converts nobody (PHPUnit: test_missing_nonce_denies_and_converts_nobody)' );
		$c1   = $this->fx['customer1'];
		$state = $this->client->state( 'user', $c1['login'] );
		$o->assert_true( is_array( $state ), 'customer1 fixture snapshot readable' );

		$resp = $this->client->ajax( 'customer1', $this->payload( null, $c1['id'] ) );
		$o->assert_true( 403 === $resp->get_status(), 'answers HTTP 403 (got ' . $resp->get_status() . ')' );
		$json = $resp->json();
		$o->assert_true( is_array( $json ) && false === ( $json['success'] ?? false ), 'JSON success === false' );
		$o->assert_true( is_array( $json ) && false !== strpos( (string) ( ( $json['data']['message'] ?? '' ) ), 'Security check failed' ), 'error message is the CSRF check failure' );

		$after = $this->client->state( 'user', $c1['login'] );
		$o->assert_state_unchanged( $state, $after, 'customer1' );
		return $o->to_result();
	}

	private function c_ajax_invalid_nonce_denies() {
		$o    = new SMA_IT_Outcome( 'A2', 'AJAX invalid nonce denies (PHPUnit: test_invalid_nonce_denies)' );
		$c1   = $this->fx['customer1'];
		$state = $this->client->state( 'user', $c1['login'] );

		$resp = $this->client->ajax( 'customer1', $this->payload( 'not-a-real-nonce', $c1['id'] ) );
		$o->assert_true( 403 === $resp->get_status(), 'answers HTTP 403 (got ' . $resp->get_status() . ')' );
		$json = $resp->json();
		$o->assert_true( is_array( $json ) && false === ( $json['success'] ?? false ), 'JSON success === false' );

		$after = $this->client->state( 'user', $c1['login'] );
		$o->assert_state_unchanged( $state, $after, 'customer1' );
		return $o->to_result();
	}

	private function c_ajax_foreign_action_nonce_denies() {
		$o  = new SMA_IT_Outcome( 'A3', 'nonce minted for a foreign session/action denies (PHPUnit: test_foreign_action_nonce_denies)' );
		$c1 = $this->fx['customer1'];
		$state = $this->client->state( 'user', $c1['login'] );

		// Genuinely foreign nonce: minted inside the ADMIN session, replayed
		// inside the customer session (wp_verify_nonce binds to user+token).
		$foreign = $this->client->nonce_for( 'admin' );
		$resp    = $this->client->ajax( 'customer1', $this->payload( $foreign, $c1['id'] ) );
		$o->assert_true( 403 === $resp->get_status(), 'answers HTTP 403 (got ' . $resp->get_status() . ')' );
		$json = $resp->json();
		$o->assert_true( is_array( $json ) && false === ( $json['success'] ?? false ), 'JSON success === false' );

		$after = $this->client->state( 'user', $c1['login'] );
		$o->assert_state_unchanged( $state, $after, 'customer1' );
		return $o->to_result();
	}

	private function c_ajax_logged_out_is_denied() {
		$o  = new SMA_IT_Outcome( 'A4', 'logged-out caller denied before any conversion (PHPUnit: test_logged_out_is_denied)' );
		$c1 = $this->fx['customer1'];
		$state = $this->client->state( 'user', $c1['login'] );

		// Valid-looking nonce, but no cookies at all: the core admin-ajax gate
		// answers wp_die('0', 400) because the action has no nopriv handler
		// (core admin-ajax.php:195–196). The handler-level 401 branch is
		// covered by the PHPUnit suite over the in-process dispatch.
		$resp = $this->client->ajax( null, $this->payload( 'aaaaaaaa1', $c1['id'] ) );
		$o->assert_true( 400 === $resp->get_status(), 'core gate answers HTTP 400 (got ' . $resp->get_status() . ')' );
		$o->assert_true( '0' === rtrim( $resp->get_body() ), "body is exactly the core-gate marker '0'" );

		$after = $this->client->state( 'user', $c1['login'] );
		$o->assert_state_unchanged( $state, $after, 'customer1' );
		return $o->to_result();
	}

	private function c_ajax_valid_self_conversion_preserves_other_roles() {
		$o   = new SMA_IT_Outcome( 'A5', 'self-service conversion succeeds and preserves unrelated roles (PHPUnit: test_valid_self_conversion_preserves_other_roles)' );
		$c2  = $this->fx['customer2'];
		$state = $this->client->state( 'user', $c2['login'] );
		$o->assert_true(
			is_array( $state ) && in_array( 'customer', (array) ( $state['roles'] ?? array() ), true ) && in_array( 'editor', (array) ( $state['roles'] ?? array() ), true ),
			'customer2 fixture starts as customer + unrelated editor role'
		);

		$resp = $this->client->ajax( 'customer2', $this->payload( $this->client->nonce_for( 'customer2' ), $c2['id'] ) );
		$o->assert_true( 200 === $resp->get_status(), 'answers HTTP 200 (got ' . $resp->get_status() . ')' );
		$json = $resp->json();
		$o->assert_true( is_array( $json ) && true === ( $json['success'] ?? false ), 'JSON success === true' );
		$o->assert_true( is_array( $json ) && isset( $json['data']['html'] ) && is_string( $json['data']['html'] ) && '' !== $json['data']['html'], 'success payload carries the html part' );

		$after = $this->client->state( 'user', $c2['login'] );
		$o->assert_true( is_array( $after ) && in_array( 'representative', (array) ( $after['roles'] ?? array() ), true ), 'customer2 became representative' );
		$o->assert_true( is_array( $after ) && in_array( 'editor', (array) ( $after['roles'] ?? array() ), true ), 'unrelated editor role survived (SEC-005)' );
		$o->assert_true( is_array( $after ) && ! in_array( 'customer', (array) ( $after['roles'] ?? array() ), true ), 'plain customer role no longer present' );

		return $o->to_result();
	}

	private function c_ajax_non_privileged_cannot_convert_others() {
		$o  = new SMA_IT_Outcome( 'A6', 'non-privileged caller cannot convert another account, target untouched (PHPUnit: test_non_privileged_cannot_convert_others)' );
		$c1 = $this->fx['customer1'];
		$c2 = $this->fx['customer2'];
		$state = $this->client->state( 'user', $c2['login'] );

		$resp = $this->client->ajax( 'customer1', $this->payload( $this->client->nonce_for( 'customer1' ), $c2['id'] ) );
		$o->assert_true( 403 === $resp->get_status(), 'cross-target attempt answers HTTP 403 (got ' . $resp->get_status() . ')' );
		$json = $resp->json();
		$o->assert_true( is_array( $json ) && false === ( $json['success'] ?? false ), 'JSON success === false' );
		$o->assert_true( is_array( $json ) && false !== strpos( (string) ( ( $json['data']['message'] ?? '' ) ), 'not allowed' ), 'error message is the object-level denial' );

		$after = $this->client->state( 'user', $c2['login'] );
		$o->assert_state_unchanged( $state, $after, 'customer2' );
		return $o->to_result();
	}

	private function c_ajax_edit_users_holder_conversion_paths() {
		$o  = new SMA_IT_Outcome( 'A7', "edit_users holder converts others; unknown target answers 400 (PHPUnit: test_edit_users_holder_conversion_paths)" );
		$c1 = $this->fx['customer1'];
		$state = $this->client->state( 'user', $c1['login'] );

		// Admin converts a real fixture target.
		$resp = $this->client->ajax( 'admin', $this->payload( $this->client->nonce_for( 'admin' ), $c1['id'] ) );
		$o->assert_true( 200 === $resp->get_status(), 'admin conversion of a real target answers HTTP 200 (got ' . $resp->get_status() . ')' );
		$json = $resp->json();
		$o->assert_true( is_array( $json ) && true === ( $json['success'] ?? false ), 'JSON success === true' );

		$after = $this->client->state( 'user', $c1['login'] );
		$o->assert_true( is_array( $after ) && in_array( 'representative', (array) ( $after['roles'] ?? array() ), true ), 'converted target became representative' );

		// Unknown target: never a fabricated success.
		$resp2 = $this->client->ajax( 'admin', $this->payload( $this->client->nonce_for( 'admin' ), '999999995' ) );
		$o->assert_true( 400 === $resp2->get_status(), 'unknown target answers HTTP 400 (got ' . $resp2->get_status() . ')' );
		$json2 = $resp2->json();
		$o->assert_true( is_array( $json2 ) && false === ( $json2['success'] ?? false ), 'JSON success === false for the unknown target' );

		return $o->to_result();
	}

	/* ------------------------------------------------ Phase 1.4 contracts */

	private function c_updateproductbybot_route_gates() {
		$o  = new SMA_IT_Outcome( 'R6', 'updateproductbybot route: 401 anonymous / 403 without manage_woocommerce (Phase 1.4; PHPUnit: RestSecurityExtendedTest.php::test_updateproductbybot_route_gates)' );

		$anon = $this->client->rest( null, 'GET', '/wp-json/synergy/v1/updateproductbybot', array( 'id' => '1', 'update_by_bot' => '1' ) );
		$o->assert_true( 401 === $anon->get_status(), 'anonymous GET answers 401 (got ' . $anon->get_status() . ')' );
		$json = $anon->json();
		$o->assert_true( is_array( $json ) && 'rest_unauthorized' === ( $json['code'] ?? '' ), 'anonymous denial body carries code rest_unauthorized' );

		$sub = $this->client->rest( 'subscriber', 'GET', '/wp-json/synergy/v1/updateproductbybot', array( 'id' => '1', 'update_by_bot' => '1' ) );
		$o->assert_true( 403 === $sub->get_status(), 'subscriber GET answers 403 (got ' . $sub->get_status() . ')' );
		$json = $sub->json();
		$o->assert_true( is_array( $json ) && 'rest_forbidden' === ( $json['code'] ?? '' ), 'subscriber denial body carries code rest_forbidden' );

		return $o->to_result();
	}

	private function c_ajax_repeated_conversion_idempotent() {
		$o   = new SMA_IT_Outcome( 'A8', 'repeated self conversion is idempotent: second call answers success again, no role churn (Phase 1.4; PHPUnit: RepresentativeAjaxExtendedTest.php::test_repeated_self_conversion_is_idempotent)' );
		$c1  = $this->fx['customer1'];
		$nonce = $this->client->nonce_for( 'customer1' );

		// First successful self conversion.
		$resp = $this->client->ajax( 'customer1', $this->payload( $nonce, $c1['id'] ) );
		$o->assert_true( 200 === $resp->get_status(), 'first self conversion answers HTTP 200 (got ' . $resp->get_status() . ')' );
		$json = $resp->json();
		$o->assert_true( is_array( $json ) && true === ( $json['success'] ?? false ), 'first call: JSON success === true' );

		// Second identical call: success again; roles converge to exactly one
		// representative, customer stays gone, unrelated roles untouched.
		$resp2 = $this->client->ajax( 'customer1', $this->payload( $nonce, $c1['id'] ) );
		$o->assert_true( 200 === $resp2->get_status(), 'repeated self conversion answers HTTP 200 (got ' . $resp2->get_status() . ')' );
		$json2 = $resp2->json();
		$o->assert_true( is_array( $json2 ) && true === ( $json2['success'] ?? false ), 'repeat call: JSON success === true' );

		$after = $this->client->state( 'user', $c1['login'] );
		$roles = (array) ( $after['roles'] ?? array() );
		$o->assert_true( is_array( $after ) && array( 'representative' ) === array_values( array_unique( $roles ) ), 'roles exactly [representative] after the repeat — no duplicates' );
		$o->assert_true( is_array( $after ) && ! in_array( 'customer', $roles, true ), 'plain customer role still absent after the repeat' );

		return $o->to_result();
	}

	private function c_ajax_malformed_data_falls_back_to_self() {
		$o   = new SMA_IT_Outcome( 'A9', 'malformed data falls back to SELF: garbage/negative/decimal values convert the caller, not a fabricated target (Phase 1.4; PHPUnit: RepresentativeAjaxExtendedTest.php::test_malformed_data_falls_back_to_self)' );

		// Run on the admin session: the self fallback converts the CALLER
		// (always-allowed self service), never a fabricated other account and
		// never an error. The PHPUnit extended suite additionally covers the
		// array/whitespace cases in-process.
		$admin  = $this->fx['admin'];
		$before = $this->client->state( 'user', $admin['login'] );
		$o->assert_true(
			is_array( $before ) && in_array( 'administrator', (array) ( $before['roles'] ?? array() ), true ) && ! in_array( 'representative', (array) ( $before['roles'] ?? array() ), true ),
			'admin fixture is not yet representative before the malformed-data calls'
		);

		foreach ( array( 'not-a-user', '-5', '5.5' ) as $garbage ) {
			$resp = $this->client->ajax( 'admin', $this->payload( $this->client->nonce_for( 'admin' ), $garbage ) );
			$o->assert_true( 200 === $resp->get_status(), "malformed data '{$garbage}' falls back to SELF and succeeds (got " . $resp->get_status() . ')' );
			$json = $resp->json();
			$o->assert_true( is_array( $json ) && true === ( $json['success'] ?? false ), "malformed data '{$garbage}': JSON success === true (self conversion)" );
		}

		$after = $this->client->state( 'user', $admin['login'] );
		$roles = (array) ( $after['roles'] ?? array() );
		sort( $roles );
		$o->assert_true(
			is_array( $after ) && array( 'administrator', 'representative' ) === $roles,
			'admin self-fallback kept the administrator role, added representative, and never converted a fabricated other account'
		);

		return $o->to_result();
	}
}
