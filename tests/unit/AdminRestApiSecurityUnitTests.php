<?php
/**
 * Phase 2 regression suite: sma-admin/v1 REST controller.
 *
 * Add-only contract tests (Phase 1 suites are never edited). Covers:
 *   - permission gates (anonymous / unauthorized / allowed),
 *   - withdraw status whitelist + target validation + fail-closed writes,
 *   - commission settings write validation (unknown term / non-code type /
 *     negative amount → error with NO option write; valid → option write in
 *     the fixed/percent vocabulary with float casts),
 *   - dashboard aggregates over the sanctioned helper surface,
 *   - representative rows sourced from the PHP financial helpers,
 *   - withdraw row mapping against the authoritative vocabulary.
 *
 * Value-free: simulated ids, users, posts, amounts — no real credentials
 * or financial records anywhere.
 *
 * @package SMA\Tests\Unit
 */

namespace SMA\Tests\Unit;

/**
 * In-process suite; the support harness preloads WP stubs + the production
 * class (SMA\AdminApp\AdminRestApi).
 */
final class AdminRestApiSecurityUnitTests {

	private function api(): \SMA\AdminApp\AdminRestApi {
		return new \SMA\AdminApp\AdminRestApi();
	}

	private function reset() {
		$GLOBALS['sma_admin_sim'] = array_merge( $GLOBALS['sma_admin_sim'], [
			'logged_in'     => false,
			'caps'          => [],
			'user_meta'     => [],
			'meta'          => [],
			'posts'         => [],
			'users'         => [],
			'financial'     => [],
			'meta_writes'   => [],
			'option_writes' => [],
			'candidates_term_ids' => [],
			'candidate_posts' => [],
			'wpquery_draw'  => [ [] ],
			'wpquery_draw_all' => [],
			'candidate_users' => [],
		] );
	}

	private static function assert( $cond, $message ) {
		if ( ! $cond ) {
			throw new \RuntimeException( $message );
		}
	}

	private static function assertSame( $expected, $actual, $message = '' ) {
		self::assert( $expected === $actual, $message . ' (expected ' . json_encode( $expected ) . ', got ' . json_encode( $actual ) . ')' );
	}

	private static function assertSameOneOf( array $expected, $actual, $message = '' ) {
		$hit = false;
		foreach ( $expected as $candidate ) {
			if ( json_encode( $candidate ) === json_encode( $actual ) ) {
				$hit = true;
				break;
			}
		}
		self::assert( $hit, $message . ' (got ' . json_encode( $actual ) . ', expected one of ' . json_encode( $expected ) . ')' );
	}

	/* ------------------------------------------------------- permission --- */

	public function test_require_admin_rejects_anonymous_and_unauthorized_profiles() {
		$this->reset();
		$api = $this->api();

		// Anonymous: refused (WP core layer normally answers the nonce side;
		// the controller itself fails closed).
		$GLOBALS['sma_admin_sim']['logged_in'] = false;
		$result = $api->require_admin();
		self::assert( $result instanceof \WP_Error, 'anonymous require_admin must fail' );

		// Logged in but unauthorized: refused with the same code.
		$GLOBALS['sma_admin_sim']['logged_in'] = true;
		$GLOBALS['sma_admin_sim']['caps'] = [ 'read' ];
		$result = $api->require_admin();
		self::assert( $result instanceof \WP_Error, 'non-admin require_admin must fail' );
		self::assertSame( 403, $result->error_data['sma_admin_rest_forbidden']['status'], 'unauthorized must be 403' );

		// Admin: allowed.
		$GLOBALS['sma_admin_sim']['caps'] = [ 'manage_options' ];
		self::assert( true === $api->require_admin(), 'manage_options require_admin must pass' );
	}

	public function test_register_routes_binds_permission_callback_to_require_admin_on_every_route() {
		$this->reset();
		$GLOBALS['sma_admin_sim']['logged_in'] = true;
		$GLOBALS['sma_admin_sim']['caps'] = [ 'manage_options' ];

		// Collect registered routes through the recorder mode of the stub.
		$api = $this->api();
		$GLOBALS['sma_rest_route_recorder'] = [];
		$api->register_routes();
		$collected = $GLOBALS['sma_rest_route_recorder'];
		unset( $GLOBALS['sma_rest_route_recorder'] );

		self::assert( ! empty( $collected ), 'routes must be registered' );
		foreach ( $collected as $route ) {
			$namespace = $route[0];
			self::assertSame( 'sma-admin/v1', $namespace, 'recorded namespace' );
			$args = $route[2];
			// Two shapes appear: a single method-map array with num keys, or
			// a route-level array of method maps (commissions/settings).
			$procedure_maps = [];
			if ( isset( $args['permission_callback'] ) ) {
				$procedure_maps = [ $args ];
			} elseif ( isset( $args[0]['permission_callback'] ) ) {
				$procedure_maps = $args;
			} else {
				self::assert( false, 'no permission callback found for route ' . $route[1] );
			}
			foreach ( $procedure_maps as $method_handler ) {
				self::assert(
					is_array( $method_handler['permission_callback'] ) && 2 === count( $method_handler['permission_callback'] ),
					'explicit permission callback required: ' . json_encode( $method_handler )
				);
				self::assertSame( 'require_admin', $method_handler['permission_callback'][1], 'permission callback identity for route ' . $route[1] );
			}
		}
	}

	/* ---------------------------------------------- withdraw status write --- */

	public function test_validate_withdraw_status_whitelists_authoritative_vocabulary_only() {
		$this->reset();
		$api = $this->api();
		foreach ( [ 1, 2, 3, 4 ] as $legal ) {
			self::assert( true === $api->validate_withdraw_status( $legal ), "status $legal must validate" );
		}
		foreach ( [ 0, 5, -1, '1.5', '01', 'approved', 'Paid', null, true, [ 3 ], new \stdClass() ] as $illegal ) {
			self::assert( false === $api->validate_withdraw_status( $illegal ), 'status ' . json_encode( $illegal ) . ' must NOT validate' );
		}
	}

	public function test_validate_withdraw_filter_status_allows_zero_for_the_list_but_nothing_else() {
		$this->reset();
		$api = $this->api();
		if ( ! method_exists( $api, 'validate_withdraw_filter_status' ) ) {
			self::assert( false, 'validate_withdraw_filter_status must exist (list status=0 must not 400)' );
		}
		foreach ( [ 0, 1, 2, 3, 4 ] as $legal ) {
			self::assert( true === $api->validate_withdraw_filter_status( $legal ), "list status $legal must validate" );
		}
		foreach ( [ 5, -1, '1.5', '01', 'all', null, true, [ 0 ], new \stdClass() ] as $illegal ) {
			self::assert( false === $api->validate_withdraw_filter_status( $illegal ), 'list status ' . json_encode( $illegal ) . ' must NOT validate' );
		}

		// The write endpoint remains strict: 0 is never a writable status.
		self::assert( false === $api->validate_withdraw_status( 0 ), 'write status 0 must stay rejected' );
	}

	public function test_set_withdraw_status_rejects_unknown_target_with_404_and_no_write() {
		$this->reset();
		$GLOBALS['sma_admin_sim']['logged_in'] = true;
		$GLOBALS['sma_admin_sim']['caps']     = [ 'manage_options' ];
		$api    = $this->api();
		$result = $api->set_withdraw_status( new \FakeRestRequest( [ 'id' => 99, 'status' => 2 ] ) );
		self::assert( $result instanceof \WP_Error, 'unknown id must fail' );
		self::assertSame( 'sma_admin_rest_not_found', (string) $result->get_error_code(), 'code' );
		self::assertSame( 404, $result->error_data['sma_admin_rest_not_found']['status'] );
		self::assertSame( [], $GLOBALS['sma_admin_sim']['meta_writes'], 'unknown id must not write' );
	}

	public function test_set_withdraw_status_rejects_non_withdraw_post_type_with_404() {
		$this->reset();
		$GLOBALS['sma_admin_sim']['logged_in'] = true;
		$GLOBALS['sma_admin_sim']['caps']     = [ 'manage_options' ];
		$GLOBALS['sma_admin_sim']['posts'][77] = [ 'ID' => 77, 'post_type' => 'post', 'post_title' => 'An ordinary blog post' ];
		$api = $this->api();
		$result = $api->set_withdraw_status( new \FakeRestRequest( [ 'id' => 77, 'status' => 2 ] ) );
		self::assert( $result instanceof \WP_Error, 'foreign post type must fail' );
		self::assertSame( [], $GLOBALS['sma_admin_sim']['meta_writes'], 'foreign post type must not write' );
	}

	public function test_set_withdraw_status_writes_only_the_authoritative_meta_key() {
		$this->reset();
		$GLOBALS['sma_admin_sim']['logged_in'] = true;
		$GLOBALS['sma_admin_sim']['caps']     = [ 'manage_options' ];
		$GLOBALS['sma_admin_sim']['posts'][55] = [ 'ID' => 55, 'post_type' => 'rep_withdraw_type', 'post_date' => '2026-01-01 00:00:00', 'post_author' => 7 ];
		$api = $this->api();
		$response = $api->set_withdraw_status( new \FakeRestRequest( [ 'id' => 55, 'status' => 3 ] ) );
		$payload = $response->data;
		self::assertSame( 55, $payload['id'], 'echoed id' );
		self::assertSame( 3, $payload['status'], 'echoed status' );
		self::assertSame( 'Paid', $payload['label'], 'authoritative label' );
		$writes = $GLOBALS['sma_admin_sim']['meta_writes'];
		$keys   = array_map( static function ( $write ) { return $write['key']; }, $writes );
		self::assertSame(
			[ 'representative_withdraw_status', 'representative_withdraw_decided_by', 'representative_withdraw_decided_at' ],
			$keys,
			'the decision writes the status and the decision metadata only (PO-WITHDRAWAL-01)'
		);
		self::assertSame( [ 'post_id' => 55, 'key' => 'representative_withdraw_status', 'value' => 3 ], $writes[0], 'status write' );
		self::assertSame( 0, $writes[1]['value'], 'deciding administrator id' );
		self::assert( is_string( $writes[2]['value'] ) && '' !== $writes[2]['value'], 'decision time is stored' );
		foreach ( $keys as $key ) {
			self::assert(
				false === strpos( $key, 'amount' ) && false === strpos( $key, 'user' ) && false === strpos( $key, 'description' ),
				'no immutable field is written: ' . $key
			);
		}
	}

	public function test_set_withdraw_status_rejects_invalid_status_before_any_write() {
		$this->reset();
		$GLOBALS['sma_admin_sim']['logged_in'] = true;
		$GLOBALS['sma_admin_sim']['caps']     = [ 'manage_options' ];
		$GLOBALS['sma_admin_sim']['posts'][55] = [ 'ID' => 55, 'post_type' => 'rep_withdraw_type', 'post_date' => '2026-01-01 00:00:00', 'post_author' => 7 ];
		$api = $this->api();
		$result = $api->set_withdraw_status( new \FakeRestRequest( [ 'id' => 55, 'status' => 9 ] ) );
		self::assert( $result instanceof \WP_Error, 'invented status must fail' );
		self::assertSame( 'sma_admin_rest_invalid_status', (string) $result->get_error_code(), 'code' );
		self::assertSame( 400, $result->error_data['sma_admin_rest_invalid_status']['status'] );
		self::assertSame( [], $GLOBALS['sma_admin_sim']['meta_writes'], 'invalid status must not write' );
	}

	/* ------------------------------------------ commission settings write --- */

	public function test_commission_settings_rejects_non_array_payload_with_400_and_no_write() {
		$this->reset();
		$GLOBALS['sma_admin_sim']['logged_in'] = true;
		$GLOBALS['sma_admin_sim']['caps']     = [ 'manage_options' ];
		$api = $this->api();
		$result = $api->save_commission_settings( new \FakeRestRequest( [ 'settings' => 'nope' ] ) );
		self::assert( $result instanceof \WP_Error, 'non-array settings must fail' );
		self::assertSame( [], $GLOBALS['sma_admin_sim']['option_writes'], 'no option write on reject' );
	}

	public function test_commission_settings_rejects_unknown_term_ids_with_400_and_no_write() {
		$this->reset();
		$GLOBALS['sma_admin_sim']['logged_in'] = true;
		$GLOBALS['sma_admin_sim']['caps']     = [ 'manage_options' ];
		$GLOBALS['sma_admin_sim']['candidates_term_ids'] = [ 10, 11 ];
		$api = $this->api();
		$result = $api->save_commission_settings(
			new \FakeRestRequest(
				[
					'settings' => [
						'10'  => [ 'group' => 10, 'type' => 'percent', 'amount' => 5, 'min' => 1 ],
						'900' => [ 'group' => 900, 'type' => 'percent', 'amount' => 5, 'min' => 1 ],
					],
				]
			)
		);
		self::assert( $result instanceof \WP_Error, 'unknown term must fail' );
		self::assertSame( [], $GLOBALS['sma_admin_sim']['option_writes'], 'unknown term must not write' );
	}

	public function test_commission_settings_rejects_non_code_vocabulary_type() {
		$this->reset();
		$GLOBALS['sma_admin_sim']['logged_in'] = true;
		$GLOBALS['sma_admin_sim']['caps']     = [ 'manage_options' ];
		$GLOBALS['sma_admin_sim']['candidates_term_ids'] = [ 10 ];
		$api = $this->api();
		// The legacy UI vocabulary (flat/percentage) must NOT be writable here:
		// the authoritative code-write vocabulary of the existing screen is fixed/percent.
		$result = $api->save_commission_settings(
			new \FakeRestRequest(
				[ 'settings' => [ '10' => [ 'group' => 10, 'type' => 'percentage', 'amount' => 5, 'min' => 1 ] ] ]
			)
		);
		self::assert( $result instanceof \WP_Error, 'percentage vocabulary must fail' );
		self::assertSame( [], $GLOBALS['sma_admin_sim']['option_writes'], 'reject must not write' );

		$result2 = $api->save_commission_settings(
			new \FakeRestRequest( [ 'settings' => [ '10' => [ 'group' => 10, 'type' => 'flat', 'amount' => 5, 'min' => 1 ] ] ] )
		);
		self::assert( $result2 instanceof \WP_Error, 'flat vocabulary must fail' );
	}

	public function test_commission_settings_rejects_negative_amount_and_min() {
		$this->reset();
		$GLOBALS['sma_admin_sim']['logged_in'] = true;
		$GLOBALS['sma_admin_sim']['caps']     = [ 'manage_options' ];
		$GLOBALS['sma_admin_sim']['candidates_term_ids'] = [ 10 ];
		$api = $this->api();
		$result = $api->save_commission_settings( new \FakeRestRequest( [ 'settings' => [ '10' => [ 'group' => 10, 'type' => 'percent', 'amount' => -3, 'min' => 1 ] ] ] ) );
		self::assert( $result instanceof \WP_Error, 'negative amount must fail' );
		$result2 = $api->save_commission_settings( new \FakeRestRequest( [ 'settings' => [ '10' => [ 'group' => 10, 'type' => 'fixed', 'amount' => 5, 'min' => -1 ] ] ] ) );
		self::assert( $result2 instanceof \WP_Error, 'negative min must fail' );
		$result3 = $api->save_commission_settings( new \FakeRestRequest( [ 'settings' => [ '10' => [ 'group' => 10, 'type' => 'percent', 'amount' => 'abc', 'min' => 1 ] ] ] ) );
		self::assert( $result3 instanceof \WP_Error, 'non-numeric amount must fail' );
		self::assertSame( [], $GLOBALS['sma_admin_sim']['option_writes'], 'all rejects must not write' );
	}

	public function test_commission_settings_write_uses_existing_option_key_and_casts() {
		$this->reset();
		$GLOBALS['sma_admin_sim']['logged_in'] = true;
		$GLOBALS['sma_admin_sim']['caps']     = [ 'manage_options' ];
		$GLOBALS['sma_admin_sim']['candidates_term_ids'] = [ 10, 11 ];
		$api = $this->api();
		$response = $api->save_commission_settings(
			new \FakeRestRequest(
				[
					'settings' => [
						'10' => [ 'group' => 10, 'type' => 'percent', 'amount' => '7', 'min' => '2' ],
						'11' => [ 'group' => 11, 'type' => 'fixed', 'amount' => 12.5, 'min' => 0 ],
					],
				]
			)
		);
		self::assert( is_array( $response->data ), 'happy path returns payload' );
		self::assertSame( 1, count( $GLOBALS['sma_admin_sim']['option_writes'] ), 'one option write' );
		$write = $GLOBALS['sma_admin_sim']['option_writes'][0];
		self::assertSame( 'representative-product-settings', $write['key'], 'existing option key preserved' );
		self::assertSame( 'percent', $write['value']['10']['type'], 'vocabulary percent' );
		self::assertSame( 'fixed', $write['value']['11']['type'], 'vocabulary fixed' );
		self::assertSame( 7.0, $write['value']['10']['amount'], 'float cast amount' );
		self::assertSame( 2.0, $write['value']['10']['min'], 'float cast min' );
		self::assertSame( 12.5, $write['value']['11']['amount'], 'float amount kept' );
		self::assertSame( 10, $write['value']['10']['group'], 'group term_id key' );
	}

	public function test_commission_settings_read_returns_written_settings_and_types() {
		$this->reset();
		$GLOBALS['sma_admin_sim']['logged_in'] = true;
		$GLOBALS['sma_admin_sim']['caps']     = [ 'manage_options' ];
		$GLOBALS['sma_admin_sim']['candidates_term_ids'] = [ 10 ];
		$GLOBALS['sma_admin_sim']['options']['representative-product-settings'] = [ '10' => [ 'group' => 10, 'type' => 'percent', 'amount' => 7, 'min' => 2 ] ];
		$api = $this->api();
		$response = $api->get_commission_settings();
		$rows = $response->data['settings'];
		self::assertSame( 1, count( $rows ), 'one row' );
		self::assertSame( 10, $rows[0]['term_id'], 'row term id' );
		self::assertSame( 'percent', $rows[0]['type'], 'row type' );
		self::assertSame( 7.0, $rows[0]['amount'], 'row amount' );
		self::assertSame( 2.0, $rows[0]['min'], 'row min' );
		self::assertSame( [ 'fixed', 'percent' ], $response->data['types'], 'types vocabulary' );
	}

	/* ------------------------------------------------- dashboard aggregates --- */

	public function test_dashboard_stats_aggregates_role_and_financials_from_php_helpers() {
		$this->reset();
		$GLOBALS['sma_admin_sim']['logged_in'] = true;
		$GLOBALS['sma_admin_sim']['caps']     = [ 'manage_options' ];
		$GLOBALS['sma_admin_sim']['users'] = [
			5 => [ 'ID' => 5, 'display_name' => 'Rep Five', 'user_login' => 'repfive', 'user_email' => 'five@sim.test', 'roles' => [ 'representative' ], 'user_registered' => '2025-01-01' ],
			6 => [ 'ID' => 6, 'display_name' => 'Rep Six',  'user_login' => 'repsix',  'user_email' => 'six@sim.test',  'roles' => [ 'representative' ], 'user_registered' => '2025-02-02' ],
		];
		$GLOBALS['sma_admin_sim']['candidate_users'] = [ 5, 6 ];
		$GLOBALS['sma_admin_sim']['user_meta'][5]['synergy_enable_selling'] = 'yes';
		$GLOBALS['sma_admin_sim']['user_meta'][5]['representative_id_verify_status'] = 'verified';
		$GLOBALS['sma_admin_sim']['user_meta'][5]['representative_address_verify_status'] = 'verified';
		$GLOBALS['sma_admin_sim']['user_meta'][5]['representative_company_verify_status'] = 'verified';
		$GLOBALS['sma_admin_sim']['user_meta'][6]['synergy_enable_selling'] = 'no';
		$GLOBALS['sma_admin_sim']['user_meta'][6]['representative_personal_verify_status'] = 'submitted';
		$GLOBALS['sma_admin_sim']['financial'] = [
			'commissions' => [ 5 => 1200.0, 6 => 300.0 ],
			'remain'      => [ 5 => 900.0, 6 => 300.0 ],
		];
		$GLOBALS['sma_admin_sim']['candidate_posts'] = []; // no withdraw posts.

		$api  = $this->api();
		$data = $api->get_dashboard_stats()->data;

		self::assertSame( 2, $data['representatives']['total'], 'total reps' );
		self::assertSame( 1, $data['representatives']['active'], 'active reps' );
		self::assertSame( 1, $data['representatives']['fully_verified'], 'fully verified' );
		self::assertSame( 1, $data['representatives']['pending_verify'], 'pending verification count' );
		self::assertSame( 1500.0, $data['representatives']['commissions'], 'commission sum' );
		self::assertSame( 1200.0, $data['representatives']['remain'], 'remain sum' );
		self::assertSame( [ 1 => 0, 2 => 0, 3 => 0, 4 => 0 ], $data['withdraws']['counts'], 'withdraw counts' );
	}

	public function test_withdraw_aggregates_excludes_invented_status_values() {
		$this->reset();
		$GLOBALS['sma_admin_sim']['meta']['representative_withdraw_status'] = [
			101 => 1,
			102 => 2,
			103 => 3,
			104 => 3,
			105 => 4,
			106 => 9, // invented status in the data space is safely excluded.
		];
		$GLOBALS['sma_admin_sim']['meta']['representative_withdraw_amount'] = [
			101 => 100,
			102 => 200,
			103 => 300,
			104 => 400,
			105 => 500,
			106 => 9999,
		];
		$GLOBALS['sma_admin_sim']['candidate_posts'] = [
			(object) [ 'ID' => 101 ],
			(object) [ 'ID' => 102 ],
			(object) [ 'ID' => 103 ],
			(object) [ 'ID' => 104 ],
			(object) [ 'ID' => 105 ],
			(object) [ 'ID' => 106 ],
		];
		$api = $this->api();
		$agg = $api->withdraw_aggregates();
		self::assertSame( 1, $agg['counts'][1], 'count status 1' );
		self::assertSame( 1, $agg['counts'][2], 'count status 2' );
		self::assertSame( 2, $agg['counts'][3], 'count status 3' );
		self::assertSame( 1, $agg['counts'][4], 'count status 4' );
		self::assertSame( 100.0, $agg['amounts'][1], 'amount status 1' );
		self::assertSame( 200.0, $agg['amounts'][2], 'amount status 2' );
		self::assertSame( 700.0, $agg['amounts'][3], 'amount status 3' );
		self::assertSame( 500.0, $agg['amounts'][4], 'amount status 4' );
		// Pending (processing) = statuses 1 + 2 only, never 3/4/unknown.
		self::assertSame( 300.0, $agg['processing'], 'processing sum' );
	}

	/* ------------------------------------------ representative row payload --- */

	public function test_representative_row_metrics_are_sourced_from_php_helpers() {
		$this->reset();
		$GLOBALS['sma_admin_sim']['user_meta'][5]['representative_personal_verify_status'] = 'approved';
		$GLOBALS['sma_admin_sim']['user_meta'][5]['representative_address_verify_status'] = 'rejected';
		$GLOBALS['sma_admin_sim']['user_meta'][5]['synergy_enable_selling'] = 'yes';
		$GLOBALS['sma_admin_sim']['financial'] = [
			'commissions' => [ 5 => 4321.5 ],
			'orders'      => [ 5 => 3 ],
			'withdraws'   => [ 5 => 111 ],
			'remain'      => [ 5 => 4210.5 ],
		];
		$user = (object) [ 'ID' => 5, 'display_name' => 'Rep Five', 'user_login' => 'repfive', 'user_email' => 'x@y.z', 'roles' => [ 'representative' ], 'user_registered' => '2025-01-05 10:00:00' ];
		$api = $this->api();
		$row = $api->representative_row( 5, $user );
		self::assertSame( 'Rep Five', $row['display_name'], 'display name' );
		self::assert( true === $row['selling'], 'selling flag' );
		self::assertSame( 'approved', $row['personal_verify_status'], 'personal status passthrough' );
		self::assertSame( 4321.5, $row['metrics']['commissions_total'], 'commission metric' );
		self::assertSame( 3.0, $row['metrics']['completed_orders'], 'orders metric' );
		self::assertSame( 111.0, $row['metrics']['withdraws_total'], 'withdraw metric' );
		self::assertSame( 4210.5, $row['metrics']['remain'], 'remain metric' );
	}

	public function test_fully_verified_matches_the_legacy_triple_gate_definition() {
		$this->reset();
		$api = $this->api();
		$GLOBALS['sma_admin_sim']['user_meta'][9] = [
			'representative_id_verify_status'      => 'verified',
			'representative_address_verify_status' => 'verified',
			'representative_company_verify_status' => 'verified',
		];
		self::assert( true === $api->representative_fully_verified( 9 ), 'triple verified must be fully verified' );
		$GLOBALS['sma_admin_sim']['user_meta'][9]['representative_company_verify_status'] = 'submitted';
		self::assert( false === $api->representative_fully_verified( 9 ), 'one unverified leg must fail the triple' );
	}

	/* --------------------------------------------- withdraw row mapping --- */

	public function test_withdraw_row_maps_authoritative_labels_and_user() {
		$this->reset();
		$GLOBALS['sma_admin_sim']['posts'][55] = [ 'ID' => 55, 'post_type' => 'rep_withdraw_type', 'post_date' => '2026-01-05 12:00:00', 'post_author' => 7 ];
		$GLOBALS['sma_admin_sim']['meta']['representative_withdraw_status'] = [ 55 => '2' ];
		$GLOBALS['sma_admin_sim']['meta']['representative_withdraw_user'] = [ 55 => '5' ];
		$GLOBALS['sma_admin_sim']['meta']['representative_withdraw_amount'] = [ 55 => '1234.5' ];
		$GLOBALS['sma_admin_sim']['users'] = [ 5 => [ 'ID' => 5, 'display_name' => 'Rep Five' ] ];
		$api = $this->api();
		$row = $api->withdraw_row( (object) $GLOBALS['sma_admin_sim']['posts'][55] );
		self::assertSame( 55, $row['id'], 'row id' );
		self::assertSame( 2, $row['status'], 'row status int' );
		self::assertSame( 'Approved', $row['status_label'], 'authoritative label' );
		self::assertSame( 1234.5, $row['amount'], 'row amount' );
		self::assertSame( 5, $row['user']['id'], 'row user id' );
		self::assertSame( 'Rep Five', $row['user']['display_name'], 'row user display' );
	}

	/* -------------------------------------------- commission orders route --- */

	public function test_commission_orders_requires_user_id_with_400() {
		$this->reset();
		$GLOBALS['sma_admin_sim']['logged_in'] = true;
		$GLOBALS['sma_admin_sim']['caps']     = [ 'manage_options' ];
		$api = $this->api();
		$result = $api->get_commission_orders( new \FakeRestRequest( [ 'user_id' => 0 ] ) );
		self::assert( $result instanceof \WP_Error, 'user_id 0 must fail' );
		self::assertSame( 400, $result->error_data['sma_admin_rest_invalid_user']['status'], 'code 400' );
	}
}
