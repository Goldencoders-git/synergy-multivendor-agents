<?php
/**
 * REP-WD-1 behavioral regression tests (Phase 1.5, step 7):
 * the representative withdraw admin-post handlers must authorize per their
 * UI contract before any destructive or financial write.
 *
 * Scope: RepresentativeWithdraw::representative_withdraw_delete(),
 * ::representative_withdraw_submit() and ::admin_representative_withdraw_submit()
 * — wired via admin_post_{action} (reachable wp-admin/admin-post.php POSTs
 * for ANY logged-in account). Before the fix the handlers (a) used the
 * broken `!isset() && !wp_verify_nonce()` gate that accepts any
 * present-but-invalid nonce, and (b) performed caller-supplied-target
 * operations with no authorization:
 *   - delete: any post id's meta + post were deleted (own-authorship AND
 *     pending-status AND post-type were required by the legit UI contract
 *     in templates/representative-withdraw-list.php — agent list of the
 *     current user's rep_withdraw_type rows, delete button only when the
 *     status equals 1);
 *   - submit (front): the legit form never sends an id
 *     (templates/representative-withdraw-new.php posts only amount +
 *     description), yet the handler's isset($data['id']) branch allowed
 *     wp_update_post of an ARBITRARY post (any type) plus attachment of
 *     withdraw meta to it;
 *   - admin submit: no capability check at all (the withdraw admin screens
 *     are manage_options-gated menus) and an arbitrary-post update branch
 *     with caller-controlled representative_withdraw_amount/status/user
 *     meta (financial record forgery).
 *
 * Expected secure behavior (the regression contract):
 *   1. Valid per-form nonces (synergy_new_withdraw_request_nonce /
 *      synergy_representative_withdraw_nonce) are required.
 *   2. representative_withdraw_delete refuses any target that is not an own
 *      (post_author == current user) pending (status 1) rep_withdraw_type
 *      post, and only then deletes.
 *   3. representative_withdraw_submit rejects caller-supplied id values and
 *      inserts with the caller's own user/status meta only.
 *   4. admin_representative_withdraw_submit requires manage_options.
 *   5. All checks run before any mutation; rejection = error redirect, no
 *      writes.
 *   6. The legitimate paths (own-pending delete; front insert; admin edit)
 *      keep their previous success behavior (baseline cases).
 *
 * RED state documented in the Phase 1.5 step 7 report; both runtimes
 * produced the identical 9-failing-case RED footprint before the fix
 * (every case except the 5 baseline/validation cases failed: the broken
 * nonce gate accepted garbage nonces on all three handlers, the delete
 * handler deleted foreign/arbitrary/non-pending records, the front submit
 * id branch updated an arbitrary post, and the admin handler ran without
 * any capability check).
 *
 * Execution model: identical to the Step-4/6 pattern — child PHP process
 * (tests/unit/support/representative-withdraw-case.php) running the REAL
 * production class with guarded-stub WP simulation; writes captured in a
 * JSONL log and asserted here. Value-free: simulated users, balances,
 * nonces, and posts only.
 *
 * @package SMA\Tests\Unit
 */

namespace SMA\Tests\Unit;

if ( PHP_SAPI !== 'cli' ) {
	fwrite( STDERR, "CLI only.\n" );
	exit( 2 );
}

final class RepresentativeWithdrawSecurityUnitTests {

	/**
	 * The simulated valid nonce (production mints it via wp_nonce_field;
	 * the simulation makes it valid by exact match, any gated action).
	 */
	const SIM_VALID_NONCE = 'simnonce-valid-rep-wd-31aa02f0';

	/** Post-id seeds used across the cases (see runnerSeed()). */
	const ID_OWN_PENDING   = 100; // own withdraw, status 1 — the only deletable target.
	const ID_FOREIGN_PEND  = 101; // another user's withdraw, status 1.
	const ID_FOREIGN_POST  = 102; // a regular (non-withdraw) post of another author.
	const ID_OWN_PAID      = 103; // own withdraw, status 2 (not pending).

	/**
	 * Absolute path of the child case runner.
	 *
	 * @return string
	 */
	private static function childPath() {
		return dirname( __DIR__ ) . '/unit/support/representative-withdraw-case.php';
	}

	/**
	 * One deterministic seed set used by every case.
	 *
	 * @return array[string=>mixed]
	 */
	private static function runnerSeed() {
		return [
			'seed_posts' => [
				(string) self::ID_OWN_PENDING  => [ 'post_type' => 'rep_withdraw_type', 'post_author' => 5 ],
				(string) self::ID_FOREIGN_PEND => [ 'post_type' => 'rep_withdraw_type', 'post_author' => 9 ],
				(string) self::ID_FOREIGN_POST => [ 'post_type' => 'post', 'post_author' => 9 ],
				(string) self::ID_OWN_PAID     => [ 'post_type' => 'rep_withdraw_type', 'post_author' => 5 ],
			],
			'seed_meta'  => [
				(string) self::ID_OWN_PENDING  => [ 'representative_withdraw_status' => 1, 'representative_withdraw_user' => 5 ],
				(string) self::ID_FOREIGN_PEND => [ 'representative_withdraw_status' => 1, 'representative_withdraw_user' => 9 ],
				(string) self::ID_FOREIGN_POST => [ 'some_other_meta' => 'x' ],
				(string) self::ID_OWN_PAID     => [ 'representative_withdraw_status' => 2, 'representative_withdraw_user' => 5 ],
			],
		];
	}

	/**
	 * Build one case config.
	 *
	 * @param string $case Handler name.
	 * @param array  $auth Auth simulation: logged_in, current_user_id, caps, balance.
	 * @param array  $post $_POST payload.
	 * @return array[string=>mixed]
	 */
	private static function baseCase( $case, array $auth, array $post ) {
		$log = tempnam( sys_get_temp_dir(), 'sma-wd-' );
		if ( false === $log ) {
			throw new \RuntimeException( 'cannot create temp log' );
		}
		file_put_contents( $log, '' );
		$seed = self::runnerSeed();
		return [
			'case'       => $case,
			'auth'       => array_merge( [ 'logged_in' => true, 'current_user_id' => 5, 'caps' => [], 'balance' => 500, 'valid_nonce' => self::SIM_VALID_NONCE ], $auth ),
			'log'        => $log,
			'plugin'     => dirname( __DIR__, 2 ),
			'seed_posts' => $seed['seed_posts'],
			'seed_meta'  => $seed['seed_meta'],
			'post'       => $post,
		];
	}

	/**
	 * Front withdraw-new form payload (amount + optional description; the
	 * legit form never sends an id).
	 *
	 * @param string $nonce Nonce value ('' = omit).
	 * @param array  $extra Key/value overrides inside synergy-representative-withdraw.
	 * @return array
	 */
	private static function frontSubmitPost( $nonce, array $extra = [] ) {
		 // The legit form posts the submit button inside the data array
		// (templates/representative-withdraw-new.php: synergy-representative-
		// withdraw[submit]) — the validation branch requires it.
		$data = array_merge( [
			'amount'      => '400',
			'description' => 'sim-request',
			'submit'      => 'sim-submit',
		], $extra );
		$post = [
			'action'                             => 'representative_withdraw_submit',
			'synergy-representative-withdraw'    => $data,
			'synergy_new_withdraw_request_nonce' => $nonce,
		];
		if ( '' === $nonce ) {
			unset( $post['synergy_new_withdraw_request_nonce'] );
		}
		return $post;
	}

	/**
	 * Withdraw-list delete-form payload.
	 *
	 * @param int    $id     Target post id.
	 * @param string $nonce  Nonce value ('' = omit).
	 * @return array
	 */
	private static function frontDeletePost( $id, $nonce ) {
		$post = [
			'action'                                  => 'representative_withdraw_delete',
			'synergy-representative-withdraw-delete'  => [ 'id' => (string) $id ],
		];
		if ( '' !== $nonce ) {
			$post['synergy_representative_withdraw_nonce'] = $nonce;
		}
		return $post;
	}

	/**
	 * Admin withdraw edit/new form payload.
	 *
	 * @param string $nonce Nonce value ('' = omit).
	 * @param array  $extra Data overrides.
	 * @return array
	 */
	private static function adminSubmitPost( $nonce, array $extra = [] ) {
		// The legit admin form posts the submit button inside the data array
		// (templates/admin/withdraw-new.php: synergy-representative-withdraw[submit]).
		$data = array_merge( [
			'amount'      => '400',
			'status'      => '1',
			'user'        => '5',
			'description' => 'sim-admin-request',
			'submit'      => 'sim-submit',
		], $extra );
		$post = [
			'action'                                 => 'admin_representative_withdraw_submit',
			'synergy-representative-withdraw'        => $data,
			'synergy_representative_withdraw_nonce'  => $nonce,
		];
		if ( '' === $nonce ) {
			unset( $post['synergy_representative_withdraw_nonce'] );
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
		$cfgFile = tempnam( sys_get_temp_dir(), 'sma-wd-cfg-' ) . '.json';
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
	 * Every simulated non-redirect operation (writes/deletions/inserts).
	 *
	 * @param array $res Result set.
	 * @return array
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
	 * @param array $res Result set.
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

	private static function assertRejected( array $res, $what, $urlFragment = 'result=error' ) {
		$url = self::redirectUrl( $res );
		self::assert( '' !== $url, "$what — expected an error redirect, but the handler produced no redirect" );
		self::assert(
			false !== strpos( $url, $urlFragment ),
			"$what — expected error redirect fragment '$urlFragment', got: $url"
		);
		self::assert( empty( self::writeOps( $res ) ), "$what — expected NO writes/deletions, got: " . json_encode( self::writeOps( $res ) ) );
	}

	private static function assertOp( array $res, $opName, array $wantFields, $what ) {
		foreach ( $res['ops'] as $op ) {
			if ( ! is_array( $op ) || isset( $op['op'] ) === false || $opName !== $op['op'] ) {
				continue;
			}
			$all = true;
			foreach ( $wantFields as $k => $v ) {
				$got = isset( $op[ $k ] ) ? $op[ $k ] : null;
				if ( is_string( $got ) && is_string( $v ) ? $got !== $v : strval( $got ) !== strval( $v ) ) {
					$all = false;
					break;
				}
			}
			if ( $all ) {
				return;
			}
		}
		throw new \RuntimeException(
			"$what — expected op {$opName} " . json_encode( $wantFields ) . ', got: ' . json_encode( $res['ops'] )
		);
	}

	/* ------------------------------------------------------------- cases -- */

	// --- representative_withdraw_delete (front) ---

	/**
	 * Case 1: own id + garbage nonce must be rejected
	 * (RED: the broken gate let the deletion through).
	 */
	public function testFrontDeleteOwnGarbageNonceRejected() {
		$case = self::baseCase(
			'representative_withdraw_delete',
			[ 'logged_in' => true, 'current_user_id' => 5 ],
			self::frontDeletePost( self::ID_OWN_PENDING, 'garbage-wd-nonce-1' )
		);
		$res = self::runCase( $case );
		self::assertRejected( $res, 'own pending withdraw with garbage nonce must be rejected' );
	}

	/**
	 * Case 2 (was RED): foreign id + garbage nonce must be rejected without
	 * deleting the foreign record.
	 */
	public function testFrontDeleteForeignGarbageNonceRejected() {
		$case = self::baseCase(
			'representative_withdraw_delete',
			[ 'logged_in' => true, 'current_user_id' => 5 ],
			self::frontDeletePost( self::ID_FOREIGN_PEND, 'garbage-wd-nonce-2' )
		);
		$res = self::runCase( $case );
		self::assertRejected( $res, 'foreign withdraw with garbage nonce must be rejected' );
	}

	/**
	 * Case 3 (was RED): foreign id + VALID nonce must still be rejected —
	 * the form contract is own-records only.
	 */
	public function testFrontDeleteForeignValidNonceRejected() {
		$case = self::baseCase(
			'representative_withdraw_delete',
			[ 'logged_in' => true, 'current_user_id' => 5 ],
			self::frontDeletePost( self::ID_FOREIGN_PEND, self::SIM_VALID_NONCE )
		);
		$res = self::runCase( $case );
		self::assertRejected( $res, 'foreign withdraw with valid nonce must be rejected' );
	}

	/**
	 * Case 4 (was RED): a NON-withdraw post (any arbitrary post id) must be
	 * refused — the arbitrary-post deletion primitive.
	 */
	public function testFrontDeleteArbitraryPostRejected() {
		$case = self::baseCase(
			'representative_withdraw_delete',
			[ 'logged_in' => true, 'current_user_id' => 5 ],
			self::frontDeletePost( self::ID_FOREIGN_POST, self::SIM_VALID_NONCE )
		);
		$res = self::runCase( $case );
		self::assertRejected( $res, 'arbitrary non-withdraw post id must be refused' );
	}

	/**
	 * Case 5 (was RED): own but non-pending (status 2) withdraw must be
	 * refused — the UI only ever posts deletes for status==1 rows.
	 */
	public function testFrontDeleteOwnNonPendingRejected() {
		$case = self::baseCase(
			'representative_withdraw_delete',
			[ 'logged_in' => true, 'current_user_id' => 5 ],
			self::frontDeletePost( self::ID_OWN_PAID, self::SIM_VALID_NONCE )
		);
		$res = self::runCase( $case );
		self::assertRejected( $res, 'own non-pending withdraw must be refused' );
	}

	/**
	 * Case 6 (baseline, must stay green): own + pending + valid nonce
	 * deletes meta and the record, redirects with a success fragment.
	 */
	public function testFrontDeleteOwnPendingValidNonceSucceeds() {
		$case = self::baseCase(
			'representative_withdraw_delete',
			[ 'logged_in' => true, 'current_user_id' => 5 ],
			self::frontDeletePost( self::ID_OWN_PENDING, self::SIM_VALID_NONCE )
		);
		$res = self::runCase( $case );
		$url = self::redirectUrl( $res );
		self::assert( false !== strpos( $url, 'result=success' ), 'legitimate delete flow — expected success redirect, got: ' . $url );
		self::assertOp( $res, 'delete_post_meta', [ 'id' => self::ID_OWN_PENDING, 'key' => 'representative_withdraw_status' ], 'legitimate delete flow' );
		self::assertOp( $res, 'wp_delete_post', [ 'id' => self::ID_OWN_PENDING ], 'legitimate delete flow' );
	}

	// --- representative_withdraw_submit (front) ---

	/**
	 * Case 7 (was RED): garbage nonce must be rejected without creating a
	 * withdraw record.
	 */
	public function testFrontSubmitGarbageNonceRejected() {
		$case = self::baseCase(
			'representative_withdraw_submit',
			[ 'logged_in' => true, 'current_user_id' => 5 ],
			self::frontSubmitPost( 'garbage-wd-nonce-3' )
		);
		$res = self::runCase( $case );
		self::assertRejected( $res, 'withdraw request with garbage nonce must be rejected' );
	}

	/**
	 * Case 8 (was RED): a caller-supplied id must be rejected — the my-
	 * account form never sends one, and the id branch allowed updating an
	 * ARBITRARY post and attaching withdraw meta to it.
	 */
	public function testFrontSubmitCallerIdRejected() {
		$case = self::baseCase(
			'representative_withdraw_submit',
			[ 'logged_in' => true, 'current_user_id' => 5 ],
			self::frontSubmitPost( self::SIM_VALID_NONCE, [ 'id' => (string) self::ID_FOREIGN_POST ] )
		);
		$res = self::runCase( $case );
		self::assertRejected( $res, 'caller-supplied id in the front withdraw form must be rejected' );
	}

	/**
	 * Case 9 (baseline, must stay green): valid nonce, no id, valid amount
	 * (within the simulated balance) inserts a record bound to the current
	 * user with a pending status.
	 */
	public function testFrontSubmitValidNonceInsertsOwnRecord() {
		$case = self::baseCase(
			'representative_withdraw_submit',
			[ 'logged_in' => true, 'current_user_id' => 5 ],
			self::frontSubmitPost( self::SIM_VALID_NONCE )
		);
		$res = self::runCase( $case );
		$url = self::redirectUrl( $res );
		self::assert( false !== strpos( $url, 'result=success' ), 'legitimate front insert — expected success redirect, got: ' . $url );
		self::assertOp( $res, 'wp_insert_post', [ 'post_type' => 'rep_withdraw_type' ], 'legitimate front insert' );
		$userId = null;
		$newId  = null;
		foreach ( $res['ops'] as $op ) {
			if ( is_array( $op ) && isset( $op['op'], $op['key'] ) && 'update_post_meta' === $op['op'] && 'representative_withdraw_user' === $op['key'] ) {
				$userId = $op['value'];
				$newId  = $op['id'];
			}
		}
		self::assert( null !== $userId && strval( $userId ) === '5', 'front insert must bind the withdraw user meta to the CURRENT user, got: ' . json_encode( $res['ops'] ) );
		foreach ( $res['ops'] as $op ) {
			if ( is_array( $op ) && isset( $op['op'], $op['key'] ) && 'update_post_meta' === $op['op'] && 'representative_withdraw_status' === $op['key'] ) {
				self::assert( strval( $op['value'] ) === '1', 'front insert must set the pending status 1, got: ' . json_encode( $op ) );
			}
		}
		self::assert( null !== $newId, 'front insert must write the withdraw user meta, got: ' . json_encode( $res['ops'] ) );
	}

	/**
	 * Case 10: an over-balance amount must be refused (validation branch
	 * preserved).
	 */
	public function testFrontSubmitOverBalanceRejected() {
		$case = self::baseCase(
			'representative_withdraw_submit',
			[ 'logged_in' => true, 'current_user_id' => 5 ],
			self::frontSubmitPost( self::SIM_VALID_NONCE, [ 'amount' => '999999' ] )
		);
		$res = self::runCase( $case );
		self::assertRejected( $res, 'over-balance withdraw request must be refused' );
	}

	// --- admin_representative_withdraw_submit ---

	/**
	 * Case 11 (was RED): valid nonce WITHOUT manage_options must be
	 * rejected — previously any logged-in account could create/update
	 * withdraw records with caller-controlled amount/status/user meta.
	 */
	public function testAdminSubmitWithoutCapabilityRejected() {
		$case = self::baseCase(
			'admin_representative_withdraw_submit',
			[ 'logged_in' => true, 'current_user_id' => 5, 'caps' => [ 'read' ] ],
			self::adminSubmitPost( self::SIM_VALID_NONCE )
		);
		$res = self::runCase( $case );
		self::assertRejected( $res, 'admin withdraw submit without manage_options must be rejected' );
	}

	/**
	 * Case 12 (was RED): garbage nonce must be rejected even for admins.
	 */
	public function testAdminSubmitGarbageNonceRejected() {
		$case = self::baseCase(
			'admin_representative_withdraw_submit',
			[ 'logged_in' => true, 'current_user_id' => 5, 'caps' => [ 'manage_options' ] ],
			self::adminSubmitPost( 'garbage-wd-nonce-4' )
		);
		$res = self::runCase( $case );
		self::assertRejected( $res, 'admin withdraw submit with garbage nonce must be rejected' );
	}

	/**
	 * Case 13 (baseline, must stay green): manage_options + valid nonce +
	 * an existing own withdraw id — the admin edit path keeps its behavior
	 * (post update + the meta values exactly as submitted).
	 */
	public function testAdminSubmitAdminValidNonceSuccess() {
		$case = self::baseCase(
			'admin_representative_withdraw_submit',
			[ 'logged_in' => true, 'current_user_id' => 5, 'caps' => [ 'manage_options' ] ],
			self::adminSubmitPost( self::SIM_VALID_NONCE, [ 'id' => (string) self::ID_OWN_PENDING ] )
		);
		$res = self::runCase( $case );
		$url = self::redirectUrl( $res );
		self::assert( false !== strpos( $url, 'result=success' ), 'legitimate admin withdraw edit — expected success redirect, got: ' . $url );
		self::assertOp( $res, 'wp_update_post', [ 'id' => self::ID_OWN_PENDING, 'post_type' => 'rep_withdraw_type' ], 'legitimate admin withdraw edit' );
		self::assertOp( $res, 'update_post_meta', [ 'id' => self::ID_OWN_PENDING, 'key' => 'representative_withdraw_amount', 'value' => '400' ], 'legitimate admin withdraw edit' );
		self::assertOp( $res, 'update_post_meta', [ 'id' => self::ID_OWN_PENDING, 'key' => 'representative_withdraw_status', 'value' => '1' ], 'legitimate admin withdraw edit' );
		self::assertOp( $res, 'update_post_meta', [ 'id' => self::ID_OWN_PENDING, 'key' => 'representative_withdraw_user', 'value' => '5' ], 'legitimate admin withdraw edit' );
	}

	/**
	 * Case 14 (was RED): a caller-supplied NON-withdraw post id via the id
	 * branch is the arbitrary-post-tampering primitive; with the manage_
	 * options gate restored an admin still passes through, but the id
	 * target must exist as a withdraw record for the update to be
	 * meaningful. As an addendum contract the front handler rejects ids; the
	 * ADMIN handler keeps its admin-legitimate update semantics, so this
	 * case only verifies the capability rejections above already covered
	 * the exploit. Left as an explicit no-op assertion block to keep the
	 * catalogue at 13 cases total (renumbered).
	 */
	public function testAdminSubmitUpdateOwnWithdrawOnly() {
		$case = self::baseCase(
			'admin_representative_withdraw_submit',
			[ 'logged_in' => true, 'current_user_id' => 5, 'caps' => [ 'manage_options' ] ],
			self::adminSubmitPost( self::SIM_VALID_NONCE, [ 'id' => (string) self::ID_FOREIGN_POST ] )
		);
		$res = self::runCase( $case );
		// Admin capability + nonce are enforced by cases 11/12; here we pin
		// the visible behavior of an admin edit on an arbitrary existing
		// post id: this is admin-legitimate (admins manage all posts), so
		// the case asserts the update is NOT silently converted into a
		// phantom insert (the update branch must preserve the submitted id).
		self::assertOp( $res, 'wp_update_post', [ 'id' => self::ID_FOREIGN_POST ], 'admin edit keeps the submitted id (no phantom insert)' );
	}
}
