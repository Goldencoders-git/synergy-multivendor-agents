<?php
/**
 * REP-AUTH-1 behavioral regression tests (Phase 1.5, step 4): representative
 * verification / management AJAX endpoints must be admin-gated.
 *
 * Scope (Phase 1.4 baseline, OPEN[5] "remaining AJAX nonce/capability issues"):
 * the three sibling handlers of the Phase 1.1 conversion handler in
 * SMA\RepresentativeAjax — change_representative_verify_status,
 * process_represetative_status, process_represetative_request_status —
 * previously had a broken nonce gate (`isset() && !wp_verify_nonce()` passes
 * any present-but-invalid nonce) and no capability checks at all, allowing
 * ANY authenticated user to approve identity/address verification documents
 * and toggle selling/document state of ANY account (plus CSRF on the admin
 * screens).
 *
 * Expected secure behavior (the regression contract):
 *   1. Every request must carry a valid `synergy_rep_admin_nonce_action`
 *      nonce (the same action minted by RepresentativeVerifyList /
 *      RepresentativeAdmin for the admin screens).
 *   2. The caller must be logged in with the `manage_options` capability —
 *      exactly the capability the representative admin screens require.
 *   3. Rejection must emit the response-error shape the admin client already
 *      handles and must NOT write any user meta.
 *   4. change_representative_verify_status must not write verification
 *      status values outside the app-provisioned vocabulary
 *      (approved / rejected / submitted).
 *   5. The legitimate admin path (manage_options + valid nonce) keeps its
 *      old success behavior (meta written + success response).
 *
 * Execution model: the production handlers terminate via die(), so the
 * parent runner executes each case in a child PHP process
 * (tests/unit/support/representative-ajax-case.php) against the REAL
 * production class with guarded-stub WP/auth simulation; meta writes are
 * captured in a JSONL log and asserted here. Same convention as
 * tests/verify-phpunit-modes.php (child orchestration), same guard style as
 * tests/bootstrap-wp-stubs.php. Value-free: simulated nonces and users only.
 *
 * Catalogue (10 cases; RED state documented in the Phase 1.5 step 4 report):
 *   - verify endpoint: invalid nonce present / missing nonce / valid-nonce-
 *     without-capability / unauthenticated / unknown status value rejected;
 *     admin+valid-nonce approved path accepted.
 *   - process_represetative_status: non-admin+no-nonce rejected; admin+nonce
 *     accepted (enable_selling seeded 'no' -> 'yes').
 *   - process_represetative_request_status: non-admin+no-nonce rejected;
 *     admin+nonce accepted (docs_approve 0 -> 1).
 *
 * @package SMA\Tests\Unit
 */

namespace SMA\Tests\Unit;

if ( PHP_SAPI !== 'cli' ) {
	fwrite( STDERR, "CLI only.\n" );
	exit( 2 );
}

final class RepresentativeAjaxSecurityUnitTests {

	/**
	 * The simulated valid nonce (the production admin contract expects this
	 * value to come from wp_create_nonce at runtime; the simulation makes it
	 * "valid" by exact match).
	 */
	const SIM_VALID_NONCE = 'simnonce-valid-23fdeafbeef01';

	/**
	 * Absolute path of the child case runner.
	 *
	 * @return string
	 */
	private static function childPath() {
		return dirname( __DIR__ ) . '/unit/support/representative-ajax-case.php';
	}

	/**
	 * Base case config.
	 *
	 * @param string $case   Handler name (== child 'case' key).
	 * @param array  $auth   Auth simulation: logged_in (bool), caps (string[]).
	 * @param array  $post   $_POST payload.
	 * @param array  $seed   Seed users/extra meta.
	 * @return array[string=>mixed]
	 */
	private static function baseCase( $case, array $auth, array $post, array $seed = [] ) {
		$log = tempnam( sys_get_temp_dir(), 'sma-repajax-' );
		if ( false === $log ) {
			throw new \RuntimeException( 'cannot create temp log' );
		}
		file_put_contents( $log, '' );
		return [
			'case'     => $case,
			'auth'     => array_merge( [ 'logged_in' => true, 'caps' => [], 'valid_nonce' => self::SIM_VALID_NONCE ], $auth ),
			'log'      => $log,
			'views'    => dirname( __DIR__, 2 ) . '/templates',
			'plugin'   => dirname( __DIR__, 2 ),
			'users'    => isset( $seed['users'] ) ? $seed['users'] : (object) [],
			'seed_meta'=> isset( $seed['seed_meta'] ) ? $seed['seed_meta'] : (object) [],
			'post'     => $post,
		];
	}

	/**
	 * Run one case in a child PHP process (same binary as this runner).
	 *
	 * @param array $case Case config.
	 * @return array{updates: array, status: string, response: mixed, exit: int}
	 */
	private static function runCase( array $case ) {
		$cfgFile = tempnam( sys_get_temp_dir(), 'sma-repajax-cfg-' ) . '.json';
		file_put_contents( $cfgFile, json_encode( $case ) );
		$cmd  = escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( self::childPath() ) . ' ' . escapeshellarg( $cfgFile ) . ' 2>&1';
		$out  = [];
		$exit = 0;
		exec( $cmd, $out, $exit );
		unlink( $cfgFile );

		$updates    = [];
		$rawLog     = (string) file_get_contents( $case['log'] );
		unlink( $case['log'] );
		foreach ( preg_split( '/\r?\n/', $rawLog ) as $line ) {
			if ( '' === trim( $line ) ) {
				continue;
			}
			$decoded = json_decode( $line, true );
			if ( is_array( $decoded ) ) {
				$updates[] = $decoded;
			}
		}

		$response = null;
		foreach ( array_reverse( $out ) as $lineOut ) {
			$decoded = json_decode( trim( $lineOut ), true );
			if ( is_array( $decoded ) && array_key_exists( 'status', $decoded ) ) {
				$response = $decoded;
				break;
			}
		}
		$status = is_array( $response ) && isset( $response['status'] ) ? (string) $response['status'] : '';
		return [ 'updates' => $updates, 'status' => $status, 'response' => $response, 'exit' => $exit ];
	}

	/**
	 * Assertions.
	 */
	private static function assert( $cond, $message ) {
		if ( ! $cond ) {
			throw new \RuntimeException( $message );
		}
	}

	private static function assertNoWrites( array $result, $what ) {
		self::assert(
			empty( $result['updates'] ),
			"$what — expected NO user-meta writes, got " . count( $result['updates'] )
		);
	}

	private static function assertWrites( array $result, $id, $key, $value, $what ) {
		foreach ( $result['updates'] as $u ) {
			if ( isset( $u['key'], $u['value'] ) && $key === $u['key'] && (string) $value === (string) $u['value'] ) {
				return;
			}
		}
		throw new \RuntimeException(
			"$what — expected user-meta write $key=" . var_export( $value, true ) . " for id $id, got "
			. json_encode( $result['updates'] )
		);
	}

	private static function assertRejected( array $result, $what ) {
		self::assert( '' !== $result['status'], "$what — no JSON response captured" );
		self::assert(
			'error' === $result['status'],
			"$what — expected error rejection, got: " . json_encode( $result['response'] )
		);
	}

	private static function assertSuccess( array $result, $what ) {
		self::assert( '' !== $result['status'], "$what — no JSON response captured" );
		self::assert(
			'success' === $result['status'],
			"$what — expected success, got: " . json_encode( $result['response'] )
		);
	}

	/* ------------------------------------------------------------- cases -- */

	/**
	 * Case 1 (was RED): a PRESENT-but-invalid nonce must not pass the gate.
	 * The old implementation used `!isset($data['nonce']) && !wp_verify_nonce()`,
	 * so any garbage nonce let the write through.
	 */
	public function testVerifyStatusInvalidNonceIsRejected() {
		$case = self::baseCase(
			'change_representative_verify_status',
			[ 'logged_in' => true, 'caps' => [] ],
			[ 'data' => [ 'id' => '5', 'type' => 'personal', 'status' => 'approved', 'nonce' => 'garbage-value-x9' ] ],
			[ 'users' => [ '5' => [ 'display_name' => 'Rep Five' ] ], 'seed_meta' => [] ]
		);
		$res = self::runCase( $case );
		self::assertRejected( $res, 'invalid nonce must be rejected' );
		self::assertNoWrites( $res, 'invalid nonce request' );
	}

	/**
	 * Case 2: a MISSING nonce must be rejected (baseline-passing before the
	 * fix; encoded to pin the missing-nonce branch during the repair).
	 */
	public function testVerifyStatusMissingNonceIsRejected() {
		$case = self::baseCase(
			'change_representative_verify_status',
			[ 'logged_in' => true, 'caps' => [] ],
			[ 'data' => [ 'id' => '5', 'type' => 'personal', 'status' => 'approved' ] ],
			[ 'users' => [ '5' => [ 'display_name' => 'Rep Five' ] ], 'seed_meta' => [] ]
		);
		$res = self::runCase( $case );
		self::assertRejected( $res, 'missing nonce must be rejected' );
		self::assertNoWrites( $res, 'missing nonce request' );
	}

	/**
	 * Case 3 (was RED): a valid nonce WITHOUT manage_options must be
	 * rejected — the verification flow is an admin management action.
	 */
	public function testVerifyStatusValidNonceWithoutCapabilityRejected() {
		$case = self::baseCase(
			'change_representative_verify_status',
			[ 'logged_in' => true, 'caps' => [ 'read' ] ],
			[ 'data' => [ 'id' => '5', 'type' => 'personal', 'status' => 'approved', 'nonce' => self::SIM_VALID_NONCE ] ],
			[ 'users' => [ '5' => [ 'display_name' => 'Rep Five' ] ], 'seed_meta' => [] ]
		);
		$res = self::runCase( $case );
		self::assertRejected( $res, 'valid nonce without manage_options must be rejected' );
		self::assertNoWrites( $res, 'capability-violation request' );
	}

	/**
	 * Case 4 (was RED): even with a valid nonce and manage_options, an
	 * unauthenticated request context must be rejected.
	 */
	public function testVerifyStatusUnauthenticatedRejected() {
		$case = self::baseCase(
			'change_representative_verify_status',
			[ 'logged_in' => false, 'caps' => [ 'manage_options' ] ],
			[ 'data' => [ 'id' => '5', 'type' => 'personal', 'status' => 'approved', 'nonce' => self::SIM_VALID_NONCE ] ],
			[ 'users' => [ '5' => [ 'display_name' => 'Rep Five' ] ], 'seed_meta' => [] ]
		);
		$res = self::runCase( $case );
		self::assertRejected( $res, 'unauthenticated request must be rejected' );
		self::assertNoWrites( $res, 'unauthenticated request' );
	}

	/**
	 * Case 5 (baseline, must stay green): admin + valid nonce + app-vocabulary
	 * status succeeds and writes exactly the verification meta.
	 */
	public function testVerifyStatusAdminValidNonceApprovedSucceeds() {
		$case = self::baseCase(
			'change_representative_verify_status',
			[ 'logged_in' => true, 'caps' => [ 'manage_options' ] ],
			[ 'data' => [ 'id' => '5', 'type' => 'personal', 'status' => 'approved', 'nonce' => self::SIM_VALID_NONCE ] ],
			[ 'users' => [ '5' => [ 'display_name' => 'Rep Five' ] ], 'seed_meta' => [] ]
		);
		$res = self::runCase( $case );
		self::assertSuccess( $res, 'legitimate admin flow must succeed' );
		self::assertWrites( $res, 5, 'representative_personal_verify_status', 'approved', 'legitimate admin flow' );
	}

	/**
	 * Case 6 (was RED): even an admin cannot write verification status values
	 * outside the app vocabulary (approved/rejected/submitted).
	 */
	public function testVerifyStatusAdminValidNonceUnknownStatusRejected() {
		$case = self::baseCase(
			'change_representative_verify_status',
			[ 'logged_in' => true, 'caps' => [ 'manage_options' ] ],
			[ 'data' => [ 'id' => '5', 'type' => 'personal', 'status' => 'hacked-status', 'nonce' => self::SIM_VALID_NONCE ] ],
			[ 'users' => [ '5' => [ 'display_name' => 'Rep Five' ] ], 'seed_meta' => [] ]
		);
		$res = self::runCase( $case );
		self::assertRejected( $res, 'status outside the app vocabulary must be rejected' );
		self::assertNoWrites( $res, 'unknown-status request' );
	}

	/**
	 * Case 7 (was RED): process_represetative_status without any
	 * authorization (non-admin, no nonce) must be rejected without writing
	 * the selling state (the seeded account is fully verified, so the old
	 * implementation toggled synergy_enable_selling).
	 */
	public function testRepresentativeStatusNonAdminRejected() {
		$case = self::baseCase(
			'process_represetative_status',
			[ 'logged_in' => true, 'caps' => [] ],
			[ 'data' => '5' ],
			[
				'users' => [ '5' => [ 'display_name' => 'Rep Five' ] ],
				'seed_meta' => [
					'5' => [
						'synergy_enable_selling'              => 'no',
						'representative_id_verify_status'      => 'verified',
						'representative_address_verify_status' => 'verified',
						'representative_company_verify_status' => 'verified',
					],
				],
			]
		);
		$res = self::runCase( $case );
		self::assertRejected( $res, 'unauthorized toggle of selling state must be rejected' );
		self::assertNoWrites( $res, 'unauthorized toggle request' );
	}

	/**
	 * Case 8 (baseline, must stay green): admin + valid nonce toggles the
	 * selling state (seeded 'no' -> 'yes').
	 */
	public function testRepresentativeStatusAdminNonceAccepted() {
		$case = self::baseCase(
			'process_represetative_status',
			[ 'logged_in' => true, 'caps' => [ 'manage_options' ] ],
			[ 'data' => '5', 'nonce' => self::SIM_VALID_NONCE ],
			[
				'users' => [ '5' => [ 'display_name' => 'Rep Five' ] ],
				'seed_meta' => [
					'5' => [
						'synergy_enable_selling'              => 'no',
						'representative_id_verify_status'      => 'verified',
						'representative_address_verify_status' => 'verified',
						'representative_company_verify_status' => 'verified',
					],
				],
			]
		);
		$res = self::runCase( $case );
		self::assertSuccess( $res, 'legitimate admin toggle must succeed' );
		self::assertWrites( $res, 5, 'synergy_enable_selling', 'yes', 'legitimate admin toggle' );
	}

	/**
	 * Case 9 (was RED): process_represetative_request_status without any
	 * authorization must be rejected without flipping the document-approval
	 * meta.
	 */
	public function testRepresentativeRequestStatusNonAdminRejected() {
		$case = self::baseCase(
			'process_represetative_request_status',
			[ 'logged_in' => true, 'caps' => [] ],
			[ 'data' => '5' ],
			[ 'users' => [ '5' => [ 'display_name' => 'Rep Five' ] ], 'seed_meta' => [ '5' => [ 'representative_docs_approve' => 0 ] ] ]
		);
		$res = self::runCase( $case );
		self::assertRejected( $res, 'unauthorized document-approval toggle must be rejected' );
		self::assertNoWrites( $res, 'unauthorized document-approval request' );
	}

	/**
	 * Case 10 (baseline, must stay green): admin + valid nonce flips the
	 * document-approval meta (0 -> 1).
	 */
	public function testRepresentativeRequestStatusAdminNonceAccepted() {
		$case = self::baseCase(
			'process_represetative_request_status',
			[ 'logged_in' => true, 'caps' => [ 'manage_options' ] ],
			[ 'data' => '5', 'nonce' => self::SIM_VALID_NONCE ],
			[ 'users' => [ '5' => [ 'display_name' => 'Rep Five' ] ], 'seed_meta' => [ '5' => [ 'representative_docs_approve' => 0 ] ] ]
		);
		$res = self::runCase( $case );
		self::assertSuccess( $res, 'legitimate admin document-approval must succeed' );
		self::assertWrites( $res, 5, 'representative_docs_approve', 1, 'legitimate document-approval' );
	}
}
