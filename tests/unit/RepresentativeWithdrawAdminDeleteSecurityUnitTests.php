<?php
/**
 * B1 security regression: RepresentativeWithdraw::admin_representative_withdraw_delete()
 * (Phase 1).
 *
 * Pre-fix defects: the admin delete endpoint had NO nonce at all
 * (CSRF: any admin session could be tricked into deleting a withdraw
 * record), allowed ANY logged-in account holding manage_options even
 * without the commerce capability, accepted is_numeric targets (decimals,
 * negatives), and deleted Any post id of Any type by id (wipe of foreign
 * content by primary-key guess).
 *
 * Contract after the fix (admin flow preserved):
 *   1. A missing or garbage nonce is rejected with an error redirect to
 *      the admin withdraw screen and ZERO deletions.
 *   2. The handler requires BOTH manage_options and manage_woocommerce.
 *   3. The target must be an existing 'rep_withdraw_type' post with a
 *      strict digit id; anything else leaves the store untouched.
 *   4. A legitimate admin delete of an actual withdraw record still works
 *      (meta wipe + post deletion, 'deleted' result).
 *
 * Reuses the REP-WD-1 child harness (tests/unit/support/
 * representative-withdraw-case.php), which exercises the REAL production
 * class; each test runs as its own PHP process because the handler exits.
 *
 * @package SMA\Tests\Unit
 */

namespace SMA\Tests\Unit;

final class RepresentativeWithdrawAdminDeleteSecurityUnitTests {

	const SIM_TOKEN        = 'a1b2c3d4e5';
	const ADMIN_USER       = 1;
	const ID_WITHDRAW      = 400;
	const ID_FOREIGN_TYPE  = 402;
	const ID_UNKNOWN       = 410;

	/**
	 * Base case config for the admin delete handler.
	 *
	 * @param array $auth Auth overrides (caps, valid_nonce).
	 * @param array $post $_POST payload override.
	 * @return array
	 */
	private static function deleteCase( array $auth, array $post ) {
		$log = tempnam( sys_get_temp_dir(), 'sma-b1-' );
		if ( false === $log ) {
			throw new \RuntimeException( 'cannot create temp log' );
		}
		file_put_contents( $log, '' );
		return [
			'case'       => 'admin_representative_withdraw_delete',
			'auth'       => array_merge( [
				'logged_in'       => true,
				'current_user_id' => self::ADMIN_USER,
				'caps'            => [ 'manage_options', 'manage_woocommerce' ],
				'valid_nonce'     => self::SIM_TOKEN,
			], $auth ),
			'log'        => $log,
			'plugin'     => dirname( __DIR__, 2 ),
			'seed_posts' => [
				(string) self::ID_WITHDRAW     => [ 'post_type' => 'rep_withdraw_type', 'post_author' => 5 ],
				(string) self::ID_FOREIGN_TYPE => [ 'post_type' => 'post', 'post_author' => self::ADMIN_USER ],
			],
			'seed_meta'  => [
				(string) self::ID_WITHDRAW => [ 'representative_withdraw_amount' => '400', 'representative_withdraw_status' => 1 ],
			],
			'post'       => $post,
		];
	}

	/**
	 * Admin withdraw-list delete-form payload (id value only; the nonce
	 * field is appended/below by the caller).
	 *
	 * @param string $nonce Nonce value ('' = omit field).
	 * @param string $id    Raw id value to post.
	 * @return array
	 */
	private static function deletePost( $nonce, $id = null ) {
		if ( null === $id ) {
			$id = (string) self::ID_WITHDRAW;
		}
		$post = [
			'action'                                  => 'admin_representative_withdraw_delete',
			'synergy-representative-withdraw-delete'  => [ 'id' => $id ],
		];
		if ( '' !== $nonce ) {
			$post['synergy_representative_withdraw_nonce'] = $nonce;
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
		$cfgFile = tempnam( sys_get_temp_dir(), 'sma-b1-cfg-' ) . '.json';
		file_put_contents( $cfgFile, json_encode( $case ) );
		$child = dirname( __DIR__ ) . '/unit/support/representative-withdraw-case.php';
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

	private static function deleteOps( array $res ) {
		return array_values(
			array_filter(
				$res['ops'],
				function ( $op ) {
					$kind = isset( $op['op'] ) ? $op['op'] : '';
					return is_array( $op ) && ( 'delete_post_meta' === $kind || 'wp_delete_post' === $kind || 'update_post_meta' === $kind || 'wp_insert_post' === $kind || 'wp_update_post' === $kind );
				}
			)
		);
	}

	private static function redirectUrl( array $res ) {
		foreach ( $res['ops'] as $op ) {
			if ( is_array( $op ) && isset( $op['op'], $op['url'] ) && 'redirect' === $op['op'] ) {
				return (string) $op['url'];
			}
		}
		return '';
	}

	private static function assertNothingDeleted( array $res, $what ) {
		self::assert( empty( self::deleteOps( $res ) ), "$what — expected NO deletions/writes, got: " . json_encode( self::deleteOps( $res ) ) );
	}

	private static function assertHasKinds( array $res, $opName, $what ) {
		foreach ( $res['ops'] as $op ) {
			if ( is_array( $op ) && isset( $op['op'] ) && $opName === $op['op'] ) {
				return;
			}
		}
		self::assert( false, "$what — expected a '$opName' operation, got: " . json_encode( $res['ops'] ) );
	}

	/* --------------------------------------------------------------- tests -- */

	/**
	 * B1: a MISSING nonce is rejected (pre-fix: deleted any submitted id).
	 */
	public function testAdminDeleteMissingNonceRejected() {
		$case = self::deleteCase( [], self::deletePost( '' ) );
		$res  = self::runCase( $case );
		self::assertNothingDeleted( $res, 'missing admin delete nonce' );
		self::assert(
			false !== strpos( self::redirectUrl( $res ), 'result=error' ),
			'missing nonce must land on the admin list error redirect: ' . self::redirectUrl( $res )
		);
	}

	/**
	 * B1: a GARBAGE nonce is rejected.
	 */
	public function testAdminDeleteGarbageNonceRejected() {
		$case = self::deleteCase( [], self::deletePost( 'deadbeef99' ) );
		$res  = self::runCase( $case );
		self::assertNothingDeleted( $res, 'garbage admin delete nonce' );
	}

	/**
	 * B1: a VALID nonce but no commerce capability is refused with nothing
	 * deleted (silent no-op exit, admin flow preserved).
	 */
	public function testAdminDeleteWithoutCommerceCapabilityRefused() {
		$case = self::deleteCase( [ 'caps' => [ 'manage_options' ] ], self::deletePost( self::SIM_TOKEN ) );
		$res  = self::runCase( $case );
		self::assertNothingDeleted( $res, 'capability-less delete' );
	}

	/**
	 * B1: a valid nonce + both capabilities + an ACTUAL rep_withdraw_type
	 * record deletes its meta and the post, then redirects 'deleted'.
	 */
	public function testAdminDeleteRealWithdrawRecordSucceeds() {
		$case = self::deleteCase( [], self::deletePost( self::SIM_TOKEN ) );
		$res  = self::runCase( $case );
		self::assertHasKinds( $res, 'delete_post_meta', 'meta wipe of the withdraw record' );
		self::assertHasKinds( $res, 'wp_delete_post', 'post deletion of the withdraw record' );
		self::assert(
			false !== strpos( self::redirectUrl( $res ), 'result=deleted' ),
			'delete success redirect: ' . self::redirectUrl( $res )
		);
	}

	/**
	 * B1: a valid nonce + any id of a NON-withdraw type is not deleted.
	 */
	public function testAdminDeleteNonWithdrawPostTypeRejected() {
		$case = self::deleteCase( [], self::deletePost( self::SIM_TOKEN, (string) self::ID_FOREIGN_TYPE ) );
		$res  = self::runCase( $case );
		self::assertNothingDeleted( $res, 'non-withdraw post type delete' );
	}

	/**
	 * B1: forged ids (decimal, negative) that the former is_numeric gate
	 * accepted are now rejected before any deletion.
	 */
	public function testAdminDeleteForgedIdsRejected() {
		foreach ( [ '402.5', '-400' ] as $forged ) {
			$case = self::deleteCase( [], self::deletePost( self::SIM_TOKEN, $forged ) );
			$res  = self::runCase( $case );
			self::assertNothingDeleted( $res, "forged id '$forged'" );
		}
	}
}
