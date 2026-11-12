<?php
/**
 * REP-AUTH-2 behavioral regression tests (Phase 1.5, step 6):
 * the front-end representative verification form handlers must reject
 * cross-user submissions and invalid nonces.
 *
 * Scope: RepresentativeDashboard::representative_verify_personal() and
 * ::representative_verify_address() — wired via admin_post_representative_
 * verify_personal / admin_post_representative_verify_address (a reachable
 * admin-post.php execution path for ANY logged-in user). Before the fix both
 * handlers (a) used the broken `!isset() && !wp_verify_nonce()` gate that
 * passes any PRESENT-but-invalid nonce, and (b) wrote user meta for the
 * CALLER-SUPPLIED target id with no ownership check: first_name/last_name,
 * the full representative verification PII (bank/shaba/national-code/email),
 * representative_*_verify_status='submitted', forced
 * synergy_enable_selling='no' (selling-permission revocation), and unlinked
 * the target's previously uploaded verification documents.
 *
 * Expected secure behavior (the regression contract, established from the
 * render side: templates/representative-documents.php renders the form with
 * $id = get_current_user_id() — the contract is strictly self-service):
 *   1. A valid rep_verify_{personal,address}_form_nonce nonce is required
 *      (present-but-invalid must be rejected → CSRF protection restored).
 *   2. The submitted target id MUST equal get_current_user_id().
 *   3. Rejection must redirect to the documents form with result=error and
 *      must NOT write any user meta or unlink any document.
 *   4. The legitimate self-service path (own id + valid nonce + valid field
 *      data) keeps its old success behavior (meta written + success
 *      redirect).
 *   5. Invalid field values must abort with no writes (input validation
 *      branch preserved).
 *
 * RED state documented in the Phase 1.5 step 6 report: before the fix, all
 * cross-user and garbage-nonce cases wrote victim meta (and unlinked victim
 * documents) — the tests failed in the expected direction.
 *
 * Execution model: identical to the Step-4 pattern — the handlers exit()
 * after redirecting, so each case runs in a child PHP process
 * (tests/unit/support/representative-verify-form-case.php) against the REAL
 * production class with guarded-stub WP/auth simulation; writes are
 * captured in a JSONL log and asserted here. Value-free: simulated nonces,
 * users, and uploads only.
 *
 * @package SMA\Tests\Unit
 */

namespace SMA\Tests\Unit;

if ( PHP_SAPI !== 'cli' ) {
	fwrite( STDERR, "CLI only.\n" );
	exit( 2 );
}

final class RepresentativeVerifyFormSecurityUnitTests {

	/**
	 * The simulated valid nonce (production mints this via wp_create_nonce
	 * in the form template; the simulation makes it valid by exact match).
	 */
	const SIM_VALID_NONCE = 'simnonce-valid-rep-verify-7f21aa01';

	/**
	 * Absolute path of the child case runner.
	 *
	 * @return string
	 */
	private static function childPath() {
		return dirname( __DIR__ ) . '/unit/support/representative-verify-form-case.php';
	}

	/**
	 * Create one real (empty) temp file to serve as the simulated upload's
	 * tmp_name; the production handler reads its bytes with
	 * file_get_contents() before wp_upload_bits is simulated.
	 *
	 * @return string Path.
	 */
	private static function makeTmpFile() {
		$tmp = tempnam( sys_get_temp_dir(), 'sma-verifyform-tmp-' ) . '.png';
		file_put_contents( $tmp, 'simulated-document-content' );
		return $tmp;
	}

	/**
	 * Build one case config.
	 *
	 * @param string $case  Handler name.
	 * @param array  $auth  Auth simulation: logged_in, current_user_id.
	 * @param array  $post  $_POST payload (already built).
	 * @param array  $seed  Seed meta keyed by user id.
	 * @return array[string=>mixed]
	 */
	private static function baseCase( $case, array $auth, array $post, array $seed = [] ) {
		$log = tempnam( sys_get_temp_dir(), 'sma-verifyform-' );
		if ( false === $log ) {
			throw new \RuntimeException( 'cannot create temp log' );
		}
		file_put_contents( $log, '' );
		return [
			'case'      => $case,
			'auth'      => array_merge( [ 'logged_in' => true, 'current_user_id' => 5, 'valid_nonce' => self::SIM_VALID_NONCE ], $auth ),
			'log'       => $log,
			'plugin'    => dirname( __DIR__, 2 ),
			'seed_meta' => isset( $seed['seed_meta'] ) ? $seed['seed_meta'] : (object) [],
			'post'      => $post,
		];
	}

	/**
	 * Valid personal-form payload for a given id.
	 *
	 * @param int    $id   Target user id (as submitted by the attacker/victim).
	 * @param string $nonce Nonce value ('' = omit).
	 * @param string $tmpFile Upload tmp path.
	 * @return array
	 */
	private static function personalPost( $id, $nonce, $tmpFile ) {
		$post = [
			'action'                          => 'representative_verify_personal',
			'submit'                          => 'sim-submit',
			'synergy-representative-personal' => [
				'id'           => (string) $id,
				'firstname'    => 'Sim',
				'lastname'     => 'User',
				'tel'          => '02112345678',
				'mobile'       => '09123456789',
				'nationalcode' => '1234567890',
				'email'        => 'simuser@example.test',
				'bank'         => 'SimBank',
				'shaba'        => '1234567890',
				'type'         => 'sim-personal',
				'description'  => '',
			],
			'_files'                          => [
				'synergy-representative-personal' => [
					'name'     => [ 'file' => 'sim-doc.png' ],
					'tmp_name' => [ 'file' => $tmpFile ],
				],
			],
		];
		if ( '' !== $nonce ) {
			$post['rep_verify_personal_form_nonce'] = $nonce;
		}
		return $post;
	}

	/**
	 * Valid address-form payload for a given id.
	 *
	 * @param int    $id   Target user id.
	 * @param string $nonce Nonce value ('' = omit).
	 * @param string $tmpFile Upload tmp path.
	 * @return array
	 */
	private static function addressPost( $id, $nonce, $tmpFile ) {
		$post = [
			'action'                         => 'representative_verify_address',
			'submit'                         => 'sim-submit',
			'synergy-representative-address' => [
				'id'         => (string) $id,
				'address'    => 'Sim Address Line 1',
				'address2'   => '',
				'state'      => 'sim-state',
				'postalcode' => '12345678901',
			],
			'_files'                         => [
				'synergy-representative-address' => [
					'name'     => [ 'file' => 'sim-doc.png' ],
					'tmp_name' => [ 'file' => $tmpFile ],
				],
			],
		];
		if ( '' !== $nonce ) {
			$post['rep_verify_address_form_nonce'] = $nonce;
		}
		return $post;
	}

	/**
	 * Run one case in a child PHP process (same binary as this runner).
	 *
	 * @param array $case Case config.
	 * @return array{ops: array, exit: int}
	 */
	private static function runCase( array $case ) {
		$cfgFile = tempnam( sys_get_temp_dir(), 'sma-verifyform-cfg-' ) . '.json';
		file_put_contents( $cfgFile, json_encode( $case ) );
		$cmd  = escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( self::childPath() ) . ' ' . escapeshellarg( $cfgFile ) . ' 2>&1';
		$out  = [];
		$exit = 0;
		exec( $cmd, $out, $exit );
		unlink( $cfgFile );

		$ops   = [];
		$rawLog = (string) file_get_contents( $case['log'] );
		foreach ( preg_split( '/\r?\n/', $rawLog ) as $line ) {
			if ( '' === trim( $line ) ) {
				continue;
			}
			$decoded = json_decode( $line, true );
			if ( is_array( $decoded ) ) {
				$ops[] = $decoded;
			}
		}
		return [ 'ops' => $ops, 'exit' => $exit ];
	}

	/* ------------------------------------------------------------ asserts -- */

	private static function assert( $cond, $message ) {
		if ( ! $cond ) {
			throw new \RuntimeException( $message );
		}
	}

	/**
	 * Every simulated write or destructive op recorded for this case.
	 *
	 * @param array $res Result.
	 * @return array ops excluding redirect
	 */
	private static function writeOps( array $res ) {
		return array_values(
			array_filter(
				$res['ops'],
				function ( $op ) {
					return is_array( $op ) && isset( $op['op'] ) && 'redirect' !== $op['op'];
				}
			)
		);
	}

	/**
	 * The redirect url emitted by this case ('' when none).
	 *
	 * @param array $res Result.
	 * @return string
	 */
	private static function redirectUrl( array $res ) {
		foreach ( $res['ops'] as $op ) {
			if ( is_array( $op ) && isset( $op['op'], $op['url'] ) && 'redirect' === $op['op'] ) {
				return (string) $op['url'];
			}
		}
		return '';
	}

	private static function assertRejected( array $res, $what ) {
		$url = self::redirectUrl( $res );
		self::assert( '' !== $url, "$what — expected an error redirect, but the handler produced no redirect" );
		self::assert( 'result=error' === substr( $url, -12 ), "$what — expected result=error redirect, got: $url" );
		self::assert( empty( self::writeOps( $res ) ), "$what — expected NO user-meta writes or deletions, got: " . json_encode( self::writeOps( $res ) ) );
	}

	private static function assertSuccessMetaWrite( array $res, $id, $key, $value, $what ) {
		$url = self::redirectUrl( $res );
		self::assert( 'result=success' === substr( $url, -14 ), "$what — expected result=success redirect, got: $url" );
		foreach ( $res['ops'] as $op ) {
			if ( is_array( $op )
				&& isset( $op['op'], $op['key'], $op['id'] )
				&& 'update_user_meta' === $op['op']
				&& (string) $id === (string) $op['id']
				&& $key === $op['key']
			) {
				if ( is_array( $value ) ) {
					return;
				}
				if ( (string) $value === (string) $op['value'] ) {
					return;
				}
			}
		}
		throw new \RuntimeException(
			"$what — expected user-meta write $key=" . var_export( $value, true ) . " for id $id, got "
			. json_encode( $res['ops'] )
		);
	}

	/* ---------------------------------------------------------- case seeds -- */

	/**
	 * Seed for the victim document-unlink scenario: the target user already
	 * has uploaded verification documents on file.
	 *
	 * @return array seed_meta config
	 */
	private static function victimSeed() {
		return [
			'seed_meta' => [
				'44' => [
					'representative_personal_info' => [
						'files' => [ 'doc0' => [ 'file' => 'C:/sim-uploads/victim-doc-0.png' ] ],
					],
				],
			],
		];
	}

	/* ------------------------------------------------------------- cases -- */
	// Personal form handler.

	/**
	 * Case 1 (was RED): a logged-in user submitting the SELF id with a
	 * PRESENT-but-invalid nonce must be rejected. The broken
	 * `isset() && !wp_verify_nonce()` gate let this through — CSRF-enabled
	 * against any logged-in victim.
	 */
	public function testPersonalSelfGarbageNonceRejected() {
		$case = self::baseCase(
			'representative_verify_personal',
			[ 'logged_in' => true, 'current_user_id' => 5 ],
			self::personalPost( 5, 'garbage-nonce-x1', self::makeTmpFile() )
		);
		$res = self::runCase( $case );
		self::assertRejected( $res, 'own id with garbage nonce must be rejected' );
	}

	/**
	 * Case 2 (was RED): cross-user submission with a garbage nonce must be
	 * rejected without writing victim meta AND without deleting the
	 * victim's uploaded verification documents.
	 */
	public function testPersonalCrossUserGarbageNonceRejected() {
		$case = self::baseCase(
			'representative_verify_personal',
			[ 'logged_in' => true, 'current_user_id' => 5 ],
			self::personalPost( 44, 'garbage-nonce-x2', self::makeTmpFile() ),
			self::victimSeed()
		);
		$res = self::runCase( $case );
		self::assertRejected( $res, 'cross-user id with garbage nonce must be rejected' );
		$unlinkOps = [];
		foreach ( $res['ops'] as $op ) {
			if ( is_array( $op ) && isset( $op['op'] ) && 'unlink' === $op['op'] ) {
				$unlinkOps[] = $op;
			}
		}
		self::assert( empty( $unlinkOps ), 'cross-user submission must not delete victim documents, got unlinks: ' . json_encode( $unlinkOps ) );
	}

	/**
	 * Case 3 (was RED): cross-user submission with a VALID nonce must STILL
	 * be rejected — the form is strictly self-service (the render side
	 * always submits the current user id; no admin caller posts here).
	 */
	public function testPersonalCrossUserValidNonceRejected() {
		$case = self::baseCase(
			'representative_verify_personal',
			[ 'logged_in' => true, 'current_user_id' => 5 ],
			self::personalPost( 44, self::SIM_VALID_NONCE, self::makeTmpFile() ),
			self::victimSeed()
		);
		$res = self::runCase( $case );
		self::assertRejected( $res, 'cross-user id with valid nonce must be rejected' );
	}

	/**
	 * Case 4: a MISSING nonce must be rejected (baseline branch preserved).
	 */
	public function testPersonalSelfMissingNonceRejected() {
		$case = self::baseCase(
			'representative_verify_personal',
			[ 'logged_in' => true, 'current_user_id' => 5 ],
			self::personalPost( 5, '', self::makeTmpFile() )
		);
		$res = self::runCase( $case );
		self::assertRejected( $res, 'missing nonce must be rejected' );
	}

	/**
	 * Case 5 (baseline, must stay green): the legitimate self-service flow
	 * (own id + valid nonce + valid field data) succeeds and writes exactly
	 * the expected meta on the caller's own account.
	 */
	public function testPersonalSelfValidNonceSuccess() {
		$case = self::baseCase(
			'representative_verify_personal',
			[ 'logged_in' => true, 'current_user_id' => 5 ],
			self::personalPost( 5, self::SIM_VALID_NONCE, self::makeTmpFile() )
		);
		$res = self::runCase( $case );
		self::assertSuccessMetaWrite( $res, 5, 'first_name', 'Sim', 'legitimate self-service personal flow' );
		self::assertSuccessMetaWrite( $res, 5, 'last_name', 'User', 'legitimate self-service personal flow' );
		self::assertSuccessMetaWrite( $res, 5, 'representative_personal_verify_status', 'submitted', 'legitimate self-service personal flow' );
		self::assertSuccessMetaWrite( $res, 5, 'synergy_enable_selling', 'no', 'legitimate self-service personal flow' );
	}

	/**
	 * Case 6 (baseline): an invalid field value must abort with an error
	 * redirect and no writes even with a valid nonce on the own id.
	 */
	public function testPersonalSelfValidNonceInvalidFieldNoWrite() {
		$post = self::personalPost( 5, self::SIM_VALID_NONCE, self::makeTmpFile() );
		$post['synergy-representative-personal']['nationalcode'] = 'NOT-NUMERIC';
		$case = self::baseCase(
			'representative_verify_personal',
			[ 'logged_in' => true, 'current_user_id' => 5 ],
			$post
		);
		$res = self::runCase( $case );
		self::assertRejected( $res, 'invalid field value must abort without writes' );
	}

	// Address form handler.

	/**
	 * Case 7 (was RED): cross-user address submission with garbage nonce.
	 */
	public function testAddressCrossUserGarbageNonceRejected() {
		$case = self::baseCase(
			'representative_verify_address',
			[ 'logged_in' => true, 'current_user_id' => 5 ],
			self::addressPost( 44, 'garbage-nonce-x3', self::makeTmpFile() )
		);
		$res = self::runCase( $case );
		self::assertRejected( $res, 'cross-user id with garbage nonce must be rejected (address)' );
	}

	/**
	 * Case 8 (was RED): cross-user address submission with a VALID nonce
	 * must still be rejected (strict self-service contract).
	 */
	public function testAddressCrossUserValidNonceRejected() {
		$case = self::baseCase(
			'representative_verify_address',
			[ 'logged_in' => true, 'current_user_id' => 5 ],
			self::addressPost( 44, self::SIM_VALID_NONCE, self::makeTmpFile() )
		);
		$res = self::runCase( $case );
		self::assertRejected( $res, 'cross-user id with valid nonce must be rejected (address)' );
	}

	/**
	 * Case 9 (was RED): own id + garbage nonce must be rejected.
	 */
	public function testAddressSelfGarbageNonceRejected() {
		$case = self::baseCase(
			'representative_verify_address',
			[ 'logged_in' => true, 'current_user_id' => 5 ],
			self::addressPost( 5, 'garbage-nonce-x4', self::makeTmpFile() )
		);
		$res = self::runCase( $case );
		self::assertRejected( $res, 'own id with garbage nonce must be rejected (address)' );
	}

	/**
	 * Case 10: own id + missing nonce must be rejected (baseline branch).
	 */
	public function testAddressSelfMissingNonceRejected() {
		$case = self::baseCase(
			'representative_verify_address',
			[ 'logged_in' => true, 'current_user_id' => 5 ],
			self::addressPost( 5, '', self::makeTmpFile() )
		);
		$res = self::runCase( $case );
		self::assertRejected( $res, 'missing nonce must be rejected (address)' );
	}

	/**
	 * Case 11 (baseline, must stay green): legitimate self-service address
	 * flow succeeds and writes the expected meta.
	 */
	public function testAddressSelfValidNonceSuccess() {
		$case = self::baseCase(
			'representative_verify_address',
			[ 'logged_in' => true, 'current_user_id' => 5 ],
			self::addressPost( 5, self::SIM_VALID_NONCE, self::makeTmpFile() )
		);
		$res = self::runCase( $case );
		self::assertSuccessMetaWrite( $res, 5, 'representative_address_verify_status', 'submitted', 'legitimate self-service address flow' );
		self::assertSuccessMetaWrite( $res, 5, 'synergy_enable_selling', 'no', 'legitimate self-service address flow' );
	}

	/**
	 * Case 12 (baseline): an invalid postal code must abort with an error
	 * redirect and no writes even with a valid nonce on the own id.
	 */
	public function testAddressSelfValidNonceInvalidFieldNoWrite() {
		$post = self::addressPost( 5, self::SIM_VALID_NONCE, self::makeTmpFile() );
		$post['synergy-representative-address']['postalcode'] = 'NOT-NUMERIC';
		$case = self::baseCase(
			'representative_verify_address',
			[ 'logged_in' => true, 'current_user_id' => 5 ],
			$post
		);
		$res = self::runCase( $case );
		self::assertRejected( $res, 'invalid postal code must abort without writes' );
	}
}
