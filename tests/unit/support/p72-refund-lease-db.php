<?php
/**
 * P7.2 corrective test support — allocation-lease connection simulator.
 *
 * A minimal FinancialDbInterface double that models ONLY the surface the
 * RefundService allocation lease uses (GET_LOCK / RELEASE_LOCK) —
 * deliberately NOT the full journal contract simulator (that lives in
 * p72-journal-simulator.php and is copied verbatim from P7.1-B).
 *
 * CONCURRENCY MODEL (explicit, and NOT MySQL):
 *   - ONE instance == ONE independent database connection (its own
 *     session token), mirroring MySQL's session-scoped advisory locks;
 *   - the static $locks table == the server's advisory-lock registry
 *     shared by every connection in the "server";
 *   - GET_LOCK(name, 0) is non-blocking: 1 when free (or re-held by the
 *     SAME session — MySQL GET_LOCK is re-entrant per session), 0 when
 *     another session holds it;
 *   - RELEASE_LOCK releases only the caller's own hold;
 *   - a connection loss (killConnection() / reconnect()) releases every
 *     lock the session held — session locks die with the connection
 *     (MySQL semantics).
 *
 * THE SIMULATOR IS NOT MYSQL: it models the documented lock contract so
 * the serialization logic can be exercised deterministically. Real
 * multi-process MySQL guarantees are NOT proven here and are never
 * presented as proven (the WordPress/MySQL tier is currently BLOCKED).
 *
 * Failure injection:
 *   - $failQueries  → every query throws (definite storage failure),
 *     modeling a lock-system/provider failure;
 *   - killConnection() → the session dies: subsequent queries throw and
 *     the session's held locks are released server-side.
 *
 * @package SMA\Tests\Unit
 */

use SMA\Core\Financial\Durable\FinancialDbInterface;
use SMA\Core\Financial\Durable\FinancialStorageException;

final class P72LeaseDb implements FinancialDbInterface {

	/** Shared "server" advisory-lock registry: lock name => session token. */
	public static $locks = [];

	/** @var int Monotonic session-token source (one token per connection). */
	private static $tokens = 0;

	/** @var int This connection's session token. */
	private $token;

	/** @var bool Failure injection: every query throws. */
	public $failQueries = false;

	/** @var bool Failure injection: GET_LOCK returns 0 (lock refused). */
	public $refuseAcquire = false;

	/** @var bool Connection-loss state (queries throw; locks released). */
	private $closed = false;

	public function __construct() {
		self::$tokens++;
		$this->token = self::$tokens;
	}

	/**
	 * @return int Session token (connection identity, test observability).
	 */
	public function connectionToken() {
		return $this->token;
	}

	/**
	 * Model a connection LOSS: the session's held locks are released
	 * server-side (MySQL: session locks die with the connection) and
	 * every later statement on this handle throws.
	 *
	 * @return void
	 */
	public function killConnection() {
		foreach ( self::$locks as $name => $owner ) {
			if ( $owner === $this->token ) {
				unset( self::$locks[ $name ] );
			}
		}
		$this->closed = true;
	}

	/**
	 * Model the reconciliation path's FRESH connection: the old session
	 * (and its locks) is gone; the handle becomes a new session.
	 *
	 * @return void
	 */
	public function reconnect() {
		$this->killConnection();
		$this->closed = false;
		self::$tokens++;
		$this->token = self::$tokens;
	}

	/**
	 * @param string                $sql
	 * @param array<int,scalar|int> $params
	 * @return array<int,array<string,mixed>>
	 */
	public function query( $sql, array $params = array() ) {
		if ( $this->closed || $this->failQueries ) {
			throw new FinancialStorageException( 'lease connection lost', FinancialStorageException::OUTCOME_DEFINITE );
		}

		if ( strpos( $sql, 'GET_LOCK' ) !== false ) {
			if ( $this->refuseAcquire ) {
				return [ [ 'lock_result' => '0' ] ];
			}
			$name = (string) $params[0];
			if ( ! isset( self::$locks[ $name ] ) ) {
				self::$locks[ $name ] = $this->token;

				return [ [ 'lock_result' => '1' ] ];
			}

			// Held: 1 only for the SAME session (MySQL re-entrancy).
			return [ [ 'lock_result' => self::$locks[ $name ] === $this->token ? '1' : '0' ] ];
		}

		if ( strpos( $sql, 'RELEASE_LOCK' ) !== false ) {
			$name = (string) $params[0];
			if ( isset( self::$locks[ $name ] ) && self::$locks[ $name ] === $this->token ) {
				unset( self::$locks[ $name ] );

				return [ [ 'lock_result' => '1' ] ];
			}

			return [ [ 'lock_result' => '0' ] ];
		}

		return [];
	}

	/**
	 * @param string                $sql
	 * @param array<int,scalar|int> $params
	 * @return int
	 */
	public function exec( $sql, array $params = array() ) {
		if ( $this->closed || $this->failQueries ) {
			throw new FinancialStorageException( 'lease connection lost', FinancialStorageException::OUTCOME_DEFINITE );
		}

		return 1;
	}

	/** @return void */
	public function begin() {
	}

	/** @return void */
	public function commit() {
	}

	/** @return void */
	public function rollBack() {
	}

	/**
	 * @return string
	 */
	public function prefix() {
		return 'wp_';
	}

	/**
	 * @return bool
	 */
	public function transactionInventoryProbe() {
		return true;
	}

	/**
	 * @return int
	 */
	public function openTransactionsCount() {
		return $this->closed || $this->failQueries ? -1 : 0;
	}
}
