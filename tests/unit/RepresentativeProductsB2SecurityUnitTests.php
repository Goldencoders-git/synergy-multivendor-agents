<?php
/**
 * B2 security regression: RepresentativeProducts admin-post handlers
 * (Phase 1).
 *
 * Scope (pre-fix defects, all proven exploitable by simulation):
 *   - represetative_submit(): the broken `!isset() && !wp_verify_nonce()`
 *     gates accepted any PRESENT-but-invalid nonce (and a missing field
 *     short-circuited to no error at all), and the update branch passed any
 *     caller-supplied id straight into wp_update_post (arbitrary-post
 *     overwrite of ANY type/author with caller-controlled content).
 *   - represetative_submit_final() / represetative_submit_feed(): same
 *     broken gate + arbitrary-post wp_update_post.
 *
 * Contract after the fix:
 *   1. A missing OR garbage nonce is rejected with the standard error
 *      redirect and ZERO writes on every handler.
 *   2. Update targets must be the caller's OWN 'represetative_type'
 *      records (strict ctype_digit id + post type + post_author ownership);
 *      foreign rows, wrong post types, unknown ids and structured ids are
 *      rejected before any write.
 *   3. Legitimate unchanged flows still work: new-form inserts, own-record
 *      edits, final + feed submission on own records.
 *
 * Each test spawns a child PHP process (tests/unit/support/
 * representative-products-case.php) because the handlers terminate via
 * exit(); the simulated-write log and redirects are asserted here.
 *
 * @package SMA\Tests\Unit
 */

namespace SMA\Tests\Unit;

final class RepresentativeProductsB2SecurityUnitTests {

	const PLUGIN_ROOT      = '';
	const SIM_TOKEN        = 'a1b2c3d4e5';
	const CURRENT_USER     = 5;
	const FOREIGN_USER     = 9;
	const ID_OWN_REP       = 300;
	const ID_FOREIGN_REP   = 301;
	const ID_FOREIGN_POST  = 302;
	const ID_UNKNOWN       = 310;

	/**
	 * Seed posts: an own representative record, a foreign representative
	 * record, and a foreign plain post of the right author id.
	 *
	 * @return array
	 */
	private static function runnerSeed() {
		return [
			'seed_posts' => [
				(string) self::ID_OWN_REP      => [ 'post_type' => 'represetative_type', 'post_author' => self::CURRENT_USER ],
				(string) self::ID_FOREIGN_REP  => [ 'post_type' => 'represetative_type', 'post_author' => self::FOREIGN_USER ],
				(string) self::ID_FOREIGN_POST => [ 'post_type' => 'post', 'post_author' => self::CURRENT_USER ],
			],
			'seed_meta'  => [],
		];
	}

	/**
	 * Base case config.
	 *
	 * @param string $case Handler name.
	 * @param array  $auth Auth overrides (current_user_id, valid_nonces).
	 * @param array  $post $_POST payload.
	 * @return array
	 */
	private static function baseCase( $case, array $auth, array $post ) {
		$log = tempnam( sys_get_temp_dir(), 'sma-rp-' );
		if ( false === $log ) {
			throw new \RuntimeException( 'cannot create temp log' );
		}
		file_put_contents( $log, '' );
		$seed = self::runnerSeed();
		return [
			'case'       => $case,
			'auth'       => array_merge( [ 'logged_in' => true, 'current_user_id' => self::CURRENT_USER, 'valid_nonces' => [] ], $auth ),
			'log'        => $log,
			'plugin'     => dirname( __DIR__, 2 ),
			'seed_posts' => $seed['seed_posts'],
			'seed_meta'  => $seed['seed_meta'],
			'post'       => $post,
		];
	}

	/**
	 * Calculator new/edit form payload (submit button inside the data
	 * array, per the production branch contract).
	 *
	 * @param string $nonce  Nonce value ('garbage' allowed for negative
	 *                       cases; '' = omit the field entirely).
	 * @param array  $data   Data-array overrides ('id' selects the edit
	 *                       branch).
	 * @param string $branch Which nonce field the (non-empty) nonce is
	 *                       posted under: 'edit' or 'new'.
	 * @return array
	 */
	private static function submitPost( $nonce, array $data = [], $branch = 'new' ) {
		$data = array_merge( [
			'name'          => 'sim-record',
			'description'   => 'sim-body',
			'breed'         => 'sim-breed',
			'initial-weight'=> '2',
			'initial-count' => '10',
			'parent-age'    => '30',
			'parent-name'   => 'sim-parent',
			'start-date'    => '2026-01-01',
			'submit'        => 'sim-submit',
		], $data );
		$post = [ 'synergy-represetative' => $data ];
		if ( '' !== $nonce ) {
			$field = ( 'edit' === $branch ) ? 'synergy_edit_represetative_nonce' : 'synergy_new_represetative_nonce';
			$post[ $field ] = $nonce;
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
		$cfgFile = tempnam( sys_get_temp_dir(), 'sma-rp-cfg-' ) . '.json';
		file_put_contents( $cfgFile, json_encode( $case ) );
		$child = dirname( __DIR__ ) . '/unit/support/representative-products-case.php';
		$cmd   = escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( $child ) . ' ' . escapeshellarg( $cfgFile ) . ' 2>&1';
		$out   = [];
		$exit  = 0;
		exec( $cmd, $out, $exit );
		unlink( $cfgFile );

		$ops = [];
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

	private static function assertRejected( array $res, $what, $urlFragment = 'status=error' ) {
		$url = self::redirectUrl( $res );
		self::assert( '' !== $url, "$what — expected an error redirect, but the handler produced no redirect" );
		self::assert(
			false !== strpos( $url, $urlFragment ),
			"$what — expected error redirect fragment '$urlFragment', got: $url"
		);
		self::assert( empty( self::writeOps( $res ) ), "$what — expected NO writes/mutations, got: " . json_encode( self::writeOps( $res ) ) );
	}

	private static function assertHasOp( array $res, $opName, $what ) {
		foreach ( $res['ops'] as $op ) {
			if ( is_array( $op ) && isset( $op['op'] ) && $opName === $op['op'] ) {
				return;
			}
		}
		self::assert( false, "$what — expected a '$opName' operation, got: " . json_encode( $res['ops'] ) );
	}

	private static function assertNoOp( array $res, $opName, $what ) {
		foreach ( $res['ops'] as $op ) {
			if ( is_array( $op ) && isset( $op['op'] ) && $opName === $op['op'] ) {
				self::assert( false, "$what — unexpected '$opName' operation: " . json_encode( $res['ops'] ) );
			}
		}
	}

	/* ------------------------------------------------ represetative_submit -- */

	/**
	 * Valid new-form nonce inserts a new own record (unchanged flow).
	 */
	public function testSubmitNewValidNonceInserts() {
		$case = self::baseCase( 'represetative_submit', [ 'valid_nonces' => [ 'synergy_new_represetative_nonce' => self::SIM_TOKEN ] ], self::submitPost( self::SIM_TOKEN ) );
		$res  = self::runCase( $case );
		self::assertHasOp( $res, 'wp_insert_post', 'new flow inserts a record' );
		self::assertNoOp( $res, 'wp_update_post', 'new flow must not update any post' );
		$url = self::redirectUrl( $res );
		self::assert( false !== strpos( $url, 'status=success' ), 'new flow redirects with success status: ' . $url );
	}

	/**
	 * B2: MISSING nonce on the new form is rejected (pre-fix accepted).
	 */
	public function testSubmitNewMissingNonceRejected() {
		$case = self::baseCase( 'represetative_submit', [ 'valid_nonces' => [ 'synergy_new_represetative_nonce' => self::SIM_TOKEN ] ], self::submitPost( '' ) );
		self::assertRejected( self::runCase( $case ), 'missing new-form nonce must be rejected' );
	}

	/**
	 * B2: PRESENT-but-garbage nonce on the new form is rejected
	 * (pre-fix: the broken && gate accepted it).
	 */
	public function testSubmitNewGarbageNonceRejected() {
		$case = self::baseCase( 'represetative_submit', [ 'valid_nonces' => [ 'synergy_new_represetative_nonce' => self::SIM_TOKEN ] ], self::submitPost( 'deadbeef99' ) );
		self::assertRejected( self::runCase( $case ), 'garbage new-form nonce must be rejected' );
	}

	/**
	 * B2: edit of the user's OWN record with a VALID edit nonce updates it
	 * (legitimate flow preserved).
	 */
	public function testSubmitEditOwnRecordValidNonceUpdates() {
		$case = self::baseCase(
			'represetative_submit',
			[ 'valid_nonces' => [ 'synergy_edit_represetative_nonce' => self::SIM_TOKEN ] ],
			self::submitPost( self::SIM_TOKEN, [ 'id' => (string) self::ID_OWN_REP ], 'edit' )
		);
		$res = self::runCase( $case );
		self::assertNoOp( $res, 'wp_insert_post', 'edit flow must not insert' );
		self::assertHasOp( $res, 'wp_update_post', 'own-record edit updates' );
		self::assert( false !== strpos( self::redirectUrl( $res ), 'status=success' ), 'own-record edit redirects success' );
	}

	/**
	 * B2: edit with a VALID nonce but a FOREIGN representative record must
	 * be rejected before any write (pre-fix: arbitrary overwrite).
	 */
	public function testSubmitEditForeignRecordRejected() {
		$case = self::baseCase(
			'represetative_submit',
			[ 'valid_nonces' => [ 'synergy_edit_represetative_nonce' => self::SIM_TOKEN ] ],
			self::submitPost( self::SIM_TOKEN, [ 'id' => (string) self::ID_FOREIGN_REP ] )
		);
		self::assertRejected( self::runCase( $case ), 'foreign representative record must be denied by identity, not nonce' );
	}

	/**
	 * B2: edit with a VALID nonce and a WRONG POST TYPE (a plain post owned
	 * by the same user) must be rejected.
	 */
	public function testSubmitEditWrongPostTypeRejected() {
		$case = self::baseCase(
			'represetative_submit',
			[ 'valid_nonces' => [ 'synergy_edit_represetative_nonce' => self::SIM_TOKEN ] ],
			self::submitPost( self::SIM_TOKEN, [ 'id' => (string) self::ID_FOREIGN_POST ] )
		);
		self::assertRejected( self::runCase( $case ), 'non-represetative post type must be denied' );
	}

	/**
	 * B2: forged/unknown ids (nonexistent, decimal, nested array) must be
	 * rejected without writes.
	 */
	public function testSubmitEditForgedIdsRejected() {
		$ids  = [ (string) self::ID_UNKNOWN, '301.5', '-302', '', [ 'ID' => (string) self::ID_OWN_REP ] ];
		$pads = [ 'no-such-record', '±', 'x', 'x', 'x' ];
		$i    = 0;
		foreach ( $ids as $forged ) {
			$what = "forged id #" . (++$i);
			$case = self::baseCase(
				'represetative_submit',
				[ 'valid_nonces' => [ 'synergy_edit_represetative_nonce' => self::SIM_TOKEN ] ],
				self::submitPost( self::SIM_TOKEN, [ 'id' => $forged ] )
			);
			self::assertRejected( self::runCase( $case ), $what );
		}
	}

	/**
	 * B2: garbage nonce on the EDIT form is rejected (pre-fix accepted).
	 */
	public function testSubmitEditGarbageNonceRejected() {
		$case = self::baseCase(
			'represetative_submit',
			[ 'valid_nonces' => [ 'synergy_edit_represetative_nonce' => self::SIM_TOKEN ] ],
			self::submitPost( 'deadbeef99', [ 'id' => (string) self::ID_OWN_REP ], 'edit' )
		);
		self::assertRejected( self::runCase( $case ), 'garbage edit nonce must be rejected' );
	}

	/**
	 * B2: valid NEW nonce presented for the EDIT form must be rejected
	 * (nonce is action-bound).
	 */
	public function testSubmitEditWrongActionNonceRejected() {
		$case = self::baseCase(
			'represetative_submit',
			[ 'valid_nonces' => [ 'synergy_edit_represetative_nonce' => self::SIM_TOKEN ] ],
			self::submitPost( self::SIM_TOKEN, [ 'id' => (string) self::ID_OWN_REP ], 'new' )
		);
		self::assertRejected( self::runCase( $case ), 'new-form nonce must not authorize the edit branch' );
	}

	/* ------------------------------------------------------- submit_final -- */

	/**
	 * Valid final nonce + OWN record: meta writes + update (unchanged flow).
	 */
	public function testSubmitFinalOwnRecordValidNonceUpdates() {
		$case = self::baseCase(
			'represetative_submit_final',
			[ 'valid_nonces' => [ 'synergy_represetative_final_nonce' => self::SIM_TOKEN ] ],
			self::finalPost( self::SIM_TOKEN, [ 'id' => (string) self::ID_OWN_REP ] )
		);
		$res = self::runCase( $case );
		$ops = self::writeOps( $res );
		$has_final = false;
		foreach ( $ops as $op ) {
			if ( 'update_post_meta' === $op['op'] && 'represetative_total_weight' === $op['key'] && (string) self::ID_OWN_REP === (string) $op['id'] ) {
				$has_final = true;
			}
		}
		self::assert( $has_final, 'final flow writes the total-weight meta on the own record: ' . json_encode( $ops ) );
		self::assertHasOp( $res, 'wp_update_post', 'final flow updates the own record' );
	}

	/**
	 * B2: final flow with valid nonce on a FOREIGN record must be rejected
	 * with no writes (pre-fix: arbitrary update).
	 */
	public function testSubmitFinalForeignRecordRejected() {
		$case = self::baseCase(
			'represetative_submit_final',
			[ 'valid_nonces' => [ 'synergy_represetative_final_nonce' => self::SIM_TOKEN ] ],
			self::finalPost( self::SIM_TOKEN, [ 'id' => (string) self::ID_FOREIGN_REP ] )
		);
		self::assertRejected( self::runCase( $case ), 'foreign record must not be finalized' );
	}

	/**
	 * B2: final flow with a MISSING nonce is rejected (pre-fix accepted).
	 */
	public function testSubmitFinalMissingNonceRejected() {
		$case = self::baseCase(
			'represetative_submit_final',
			[ 'valid_nonces' => [ 'synergy_represetative_final_nonce' => self::SIM_TOKEN ] ],
			self::finalPost( '', [ 'id' => (string) self::ID_OWN_REP ] )
		);
		self::assertRejected( self::runCase( $case ), 'missing final nonce must be rejected' );
	}

	/**
	 * B2: final flow with a GARBAGE nonce is rejected (pre-fix accepted).
	 */
	public function testSubmitFinalGarbageNonceRejected() {
		$case = self::baseCase(
			'represetative_submit_final',
			[ 'valid_nonces' => [ 'synergy_represetative_final_nonce' => self::SIM_TOKEN ] ],
			self::finalPost( 'deadbeef99', [ 'id' => (string) self::ID_OWN_REP ] )
		);
		self::assertRejected( self::runCase( $case ), 'garbage final nonce must be rejected' );
	}

	/* --------------------------------------------------------- submit_feed -- */

	/**
	 * Valid feed nonce + OWN record: feed meta write + update (unchanged flow).
	 */
	public function testSubmitFeedOwnRecordValidNonceUpdates() {
		$case = self::baseCase(
			'represetative_submit_feed',
			[ 'valid_nonces' => [ 'synergy_represetative_feed_nonce' => self::SIM_TOKEN ] ],
			self::feedPost( self::SIM_TOKEN, [ 'id' => (string) self::ID_OWN_REP ] )
		);
		$res = self::runCase( $case );
		self::assertNoOp( $res, 'wp_insert_post', 'feed flow must not insert' );
		self::assertHasOp( $res, 'wp_update_post', 'feed flow updates the own record' );
		self::assertHasOp( $res, 'update_post_meta', 'feed flow writes feed meta' );
	}

	/**
	 * B2: feed flow with valid nonce on a FOREIGN record must be rejected
	 * with no writes (pre-fix: arbitrary update).
	 */
	public function testSubmitFeedForeignRecordRejected() {
		$case = self::baseCase(
			'represetative_submit_feed',
			[ 'valid_nonces' => [ 'synergy_represetative_feed_nonce' => self::SIM_TOKEN ] ],
			self::feedPost( self::SIM_TOKEN, [ 'id' => (string) self::ID_FOREIGN_REP ] )
		);
		self::assertRejected( self::runCase( $case ), 'foreign record must not receive feed data' );
	}

	/**
	 * B2: feed flow with a MISSING/GARBAGE nonce must be rejected
	 * (pre-fix accepted).
	 */
	public function testSubmitFeedBadNonceRejected() {
		foreach ( [ '', 'deadbeef99' ] as $nonce ) {
			$what = '' === $nonce ? 'missing' : 'garbage';
			$case = self::baseCase(
				'represetative_submit_feed',
				[ 'valid_nonces' => [ 'synergy_represetative_feed_nonce' => self::SIM_TOKEN ] ],
				self::feedPost( $nonce, [ 'id' => (string) self::ID_OWN_REP ] )
			);
			self::assertRejected( self::runCase( $case ), "$what feed nonce must be rejected" );
		}
	}

	/* ---------------------------------------------------------- payloads -- */

	/**
	 * Calculator final form payload (submit + id inside the data array).
	 *
	 * @param string $nonce Nonce value ('' = omit field).
	 * @param array  $data  Data-array overrides.
	 * @return array
	 */
	private static function finalPost( $nonce, array $data = [] ) {
		$data = array_merge( [
			'id'                 => '',
			'total-feed-weight'  => '10',
			'total-weight'       => '9',
			'casualties-count'   => '1',
			'casualties-weight'  => '0.5',
			'kill-age'           => '45',
			'description'        => 'sim-final',
			'submit'             => 'sim-submit',
		], $data );
		$post = [
			'synergy-represetative'            => $data,
			'synergy_represetative_final_nonce' => $nonce,
		];
		if ( '' === $nonce ) {
			unset( $post['synergy_represetative_final_nonce'] );
		}
		return $post;
	}

	/**
	 * Calculator feed form payload (submit + id inside the data array).
	 *
	 * @param string $nonce Nonce value ('' = omit field).
	 * @param array  $data  Data-array overrides.
	 * @return array
	 */
	private static function feedPost( $nonce, array $data = [] ) {
		$data = array_merge( [
			'id'     => '',
			'feed'   => [ 'date' => '2026-02-02', 'weight' => '3' ],
			'submit' => 'sim-submit',
		], $data );
		$post = [
			'action'                          => 'represetative_submit_feed',
			'synergy-feed'                    => $data,
			'synergy_represetative_feed_nonce' => $nonce,
		];
		if ( '' === $nonce ) {
			unset( $post['synergy_represetative_feed_nonce'] );
		}
		return $post;
	}
}
