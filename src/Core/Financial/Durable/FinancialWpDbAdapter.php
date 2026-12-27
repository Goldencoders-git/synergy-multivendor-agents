<?php
/**
 * WordPress $wpdb implementation of the durable financial storage port.
 *
 * Watches the REAL production database handle ($wpdb + mysqli). This is
 * the only storage port that may run in production; unit tests use an
 * in-memory fake implementing the same FinancialDbInterface.
 *
 * Error mapping (fail-closed):
 *   - statement failures            ⇒ FinancialStorageException (definite)
 *   - UNIQUE/PK violations (errno 1062, 1022, 1553, 1566 family)
 *                                   ⇒ FinancialClaimConflictException
 *   - COMMIT whose response is not observed (errno 2006/2013, i.e. the
 *     server/connection was lost at the commit boundary)
 *                                   ⇒ FinancialStorageException (AMBIGUOUS)
 *     — the caller must reconcile, never assume.
 *
 * Direct-connection invariant: this port always uses $wpdb's single
 * mysqli handle (no polling, no proxies, no replication reads) — the
 * reconciliation criteria documented in FinancialDurableLedger hold ONLY
 * for this topology. Real multi-process concurrency claims (claim races,
 * 1213/1205 injections, disconnect semantics) are verified ONLY in the
 * dedicated WordPress/MySQL test environment (currently BLOCKED) —
 * simulated tests are not proof.
 *
 * @package SMA\Core\Financial\Durable
 */

namespace SMA\Core\Financial\Durable;

final class FinancialWpDbAdapter implements FinancialDbInterface {

	/* Optional injection points (tests/WP-less contexts). */
	private static $staticWpDb = null;

	/** @var object|null wpdb instance override (tests). */
	private $wpDb;
	private $tablePrefix;
	private $callables;

	/**
	 * @param object|null    $wpDb        wpdb instance (defaults to the $wpdb global).
	 * @param string|null    $tablePrefix Table prefix override (defaults to wpdb->prefix).
	 */
	public function __construct( $wpDb = null, $tablePrefix = null ) {
		$this->wpDb = $wpDb !== null ? $wpDb : self::staticWpDb();
		if ( $this->wpDb === null ) {
			throw new \RuntimeException( 'financial durable storage requires the WordPress database service ($wpdb)' );
		}
		$prefix = $tablePrefix !== null ? (string) $tablePrefix : ( isset( $this->wpDb->prefix ) ? (string) $this->wpDb->prefix : '' );
		if ( $prefix === '' ) {
			throw new FinancialStorageException( 'financial durable storage requires a non-empty table prefix', FinancialStorageException::OUTCOME_DEFINITE );
		}
		$this->tablePrefix = $prefix;
	}

	/**
	 * @param object $wpDb Test injection hook.
	 * @return void
	 */
	public static function provideStaticWpDb( $wpDb ) {
		self::$staticWpDb = $wpDb;
	}

	/**
	 * @return object|null
	 */
	private static function staticWpDb() {
		if ( self::$staticWpDb !== null ) {
			return self::$staticWpDb;
		}
		return isset( $GLOBALS['wpdb'] ) ? $GLOBALS['wpdb'] : null;
	}

	/**
	 * @return string
	 */
	public function prefix() {
		return $this->tablePrefix;
	}

	/**
	 * @param string                $sql    Positional `?` placeholders.
	 * @param array<int,scalar|int> $params
	 * @return array<int,array<string,mixed>>
	 */
	public function query( $sql, array $params = array() ) {
		$stmt = $this->prepare( (string) $sql, $params );
		if ( ! $stmt instanceof \mysqli_stmt ) {
			return array();
		}
		$ok = $stmt->execute();
		if ( ! $ok ) {
			$this->throwForStatement( $stmt, 'financial storage query failed' );
			return array(); // keeps analyzers happy; throw() never returns
		}
		$rows = $this->fetchAll( $stmt );
		$this->throwIfConnectionLost( $stmt, 'financial storage query lost the connection' );
		$stmt->close();

		return $rows;
	}

	/**
	 * @param string                $sql    Positional `?` placeholders.
	 * @param array<int,scalar|int> $params
	 * @return int Affected row count.
	 */
	public function exec( $sql, array $params = array() ) {
		$stmt = $this->prepare( (string) $sql, $params );
		if ( ! $stmt instanceof \mysqli_stmt ) {
			return 0;
		}
		$ok = $stmt->execute();
		if ( ! $ok ) {
			$this->throwForStatement( $stmt, 'financial storage statement failed' );
			return 0; // keeps analyzers happy; throw() never returns
		}
		$affected = (int) $stmt->affected_rows;
		$this->throwIfConnectionLost( $stmt, 'financial storage statement lost the connection' );
		$stmt->close();

		return $affected;
	}

	/**
	 * @return void
	 */
	public function begin() {
		$wpDb = $this->wpDb;
		if ( isset( $wpDb->dbh ) && $wpDb->dbh instanceof \mysqli ) {
			// START TRANSACTION is rejected by the prepared-statement
			// protocol on MySQL 8+/9 (error 1295); run it directly.
			try {
				$ok = $wpDb->dbh->query( 'START TRANSACTION' );
			} catch ( \mysqli_sql_exception $e ) {
				throw new FinancialStorageException( 'financial storage begin failed [' . (int) $e->getCode() . ']', FinancialStorageException::OUTCOME_DEFINITE, (int) $e->getCode(), $e );
			}
			if ( false === $ok ) {
				throw new FinancialStorageException( 'financial storage begin failed [' . (int) $wpDb->dbh->errno . ']', FinancialStorageException::OUTCOME_DEFINITE, (int) $wpDb->dbh->errno );
			}
			return;
		}
		$this->execRaw( 'START TRANSACTION' );
	}

	/**
	 * @return void
	 */
	public function commit() {
		try {
			$this->execRaw( 'COMMIT' );
		} catch ( \mysqli_sql_exception $e ) {
			// COMMIT sent but its response lost (connection died at the
			// boundary) → AMBIGUOUS: the caller reconciles, never assumes.
			throw new FinancialStorageException(
				'financial storage commit response unobserved [' . $this->safeSqlState( $e ) . ']',
				FinancialStorageException::OUTCOME_AMBIGUOUS,
				(int) $e->getCode(),
				$e
			);
		} catch ( \Throwable $e ) {
			// Unknown commit failure: never guessed as success or failure.
			throw new FinancialStorageException(
				'financial storage commit outcome unobserved [' . get_class( $e ) . ']',
				FinancialStorageException::OUTCOME_AMBIGUOUS,
				0,
				$e
			);
		}
	}

	/**
	 * @return void
	 */
	public function rollBack() {
		$this->execRaw( 'ROLLBACK' );
	}

	/**
	 * Force a FRESH connection so reconciliation observations never see a
	 * possibly-failed session's state. Uses WordPress' own repair path
	 * (wpdb::check_connection) after a deliberate disconnect.
	 *
	 * @return void
	 */
	public function reconnect() {
		$wpDb = $this->wpDb;
		try {
			if ( isset( $wpDb->dbh ) && $wpDb->dbh instanceof \mysqli ) {
				@$wpDb->dbh->close();
			}
		} catch ( \Throwable $ignored ) {
			// Connection may already be gone; wpdb will re-establish it.
		}
		if ( method_exists( $wpDb, 'check_connection' ) ) {
			$wpDb->check_connection( false );
		}
		if ( ! isset( $wpDb->dbh ) || ! ( $wpDb->dbh instanceof \mysqli ) ) {
			throw new FinancialStorageException( 'financial storage reconciliation could not establish a fresh connection', FinancialStorageException::OUTCOME_DEFINITE );
		}
	}

	/**
	 * @return bool
	 */
	public function transactionInventoryProbe() {
		try {
			$rows = $this->query(
				'SELECT COUNT(*) AS probe FROM information_schema.innodb_trx',
				array()
			);

			return is_array( $rows ) && isset( $rows[0]['probe'] );
		} catch ( \Throwable $ignored ) {
			return false;
		}
	}

	/**
	 * @return int -1 when unsupported.
	 */
	public function openTransactionsCount() {
		try {
			$rows = $this->query(
				'SELECT COUNT(*) AS trx_count FROM information_schema.innodb_trx',
				array()
			);
			if ( is_array( $rows ) && isset( $rows[0]['trx_count'] ) ) {
				return (int) $rows[0]['trx_count'];
			}
		} catch ( \Throwable $ignored ) {
		}

		return -1;
	}

	/* ------------------------------------------------------------------ */
	/* Internals                                                          */
	/* ------------------------------------------------------------------ */

	/**
	 * Prepare a statement through the wpdb mysqli handle with positional
	 * `?` binding (all values bound as strings; MySQL coerces numerics —
	 * the byte-exact VARBINARY comparison stays the storage's job).
	 *
	 * @param string                $sql
	 * @param array<int,scalar|int> $params
	 * @return \mysqli_stmt|null
	 */
	private function prepare( $sql, array $params ) {
		$wpDb = $this->wpDb;
		if ( ! isset( $wpDb->dbh ) || ! ( $wpDb->dbh instanceof \mysqli ) ) {
			if ( method_exists( $wpDb, 'check_connection' ) ) {
				$wpDb->check_connection( false );
			}
			if ( ! isset( $wpDb->dbh ) || ! ( $wpDb->dbh instanceof \mysqli ) ) {
				throw new FinancialStorageException( 'financial storage cannot reach the database connection', FinancialStorageException::OUTCOME_DEFINITE );
			}
		}

		try {
			$stmt = $wpDb->dbh->prepare( $sql );
		} catch ( \mysqli_sql_exception $prepareException ) {
			// Report-strict mode (mysqli_report): prepare failures throw
			// instead of returning false. A failed prepare NEVER executed
			// anything — normalize into the typed DEFINITE contract and
			// preserve the original exception as the cause.
			throw new FinancialStorageException(
				'financial storage prepare failed [' . (int) $wpDb->dbh->errno . ']',
				FinancialStorageException::OUTCOME_DEFINITE,
				(int) $wpDb->dbh->errno,
				$prepareException
			);
		}
		if ( $stmt === false ) {
			// Prepare failures: definite (the statement never applied).
			throw new FinancialStorageException(
				'financial storage prepare failed [' . (string) $wpDb->dbh->errno . ']',
				FinancialStorageException::OUTCOME_DEFINITE,
				(int) $wpDb->dbh->errno
			);
		}
		if ( $params !== array() ) {
			$types = '';
			$bound = array();
			foreach ( $params as $param ) {
				$types .= 's';
				$bound[] = $param === null ? null : (string) $param;
			}
			$refs = array();
			foreach ( $bound as $index => $value ) {
				$refs[ $index ] = &$bound[ $index ];
			}
			array_unshift( $refs, $types );
			$ok = call_user_func_array( array( $stmt, 'bind_param' ), $refs );
			if ( ! $ok ) {
				$stmt->close();
				throw new FinancialStorageException( 'financial storage parameter binding failed', FinancialStorageException::OUTCOME_DEFINITE );
			}
		}

		return $stmt;
	}

	/**
	 * Statement-execution error handling.
	 *
	 * @param \mysqli_stmt $stmt
	 * @return array<int,array<string,mixed>>
	 */
	private function fetchAll( \mysqli_stmt $stmt ) {
		$result = $stmt->get_result();
		if ( $result === false ) {
			$stmt->close();
			throw new FinancialStorageException( 'financial storage result retrieval failed', FinancialStorageException::OUTCOME_DEFINITE );
		}
		$rows = array();
		while ( ( $row = $result->fetch_assoc() ) !== null ) {
			$rows[] = $row;
		}
		$result->close();

		return $rows;
	}

	/**
	 * Map a failed statement: constraint conflicts → typed claim
	 * conflicts; everything else → definite storage failure.
	 *
	 * Connection-loss classification reads BOTH handles at the failure
	 * point: some loss modes surface only on the statement handle, others
	 * only on the connection handle. mysqli errno is per-last-call
	 * semantics and a reconnect() builds a fresh handle, so a stale
	 * connection errno cannot classify a later unrelated failure —
	 * unrelated errors (both handles zero, or ordinary server errors
	 * like 1062/1205) never match the loss set and keep their existing
	 * definite/conflict classification.
	 *
	 * @param \mysqli_stmt $stmt
	 * @param string       $what
	 * @return void
	 */
	private function throwForStatement( \mysqli_stmt $stmt, $what ) {
		$errno  = (int) $stmt->errno;
		$conn   = $this->connectionErrno();
		$stmt->close();

		$this->throwIfConnectionLostByErrno( $errno, $conn, $what );
		if ( in_array( $errno, array( 1022, 1062, 1553, 1566, 1859, 1867, 1868, 1869 ), true ) ) {
			// Unique/PK violation: the complete statement never applied —
			// DEFINITE conflict, typed for the claim/finalize paths.
			throw new FinancialClaimConflictException( $what . ' [' . $errno . ']', null, $errno );
		}
		throw new FinancialStorageException( $what . ' [' . $errno . ']', FinancialStorageException::OUTCOME_DEFINITE, $errno );
	}

	/**
	 * @return void
	 */
	private function throwIfConnectionLost( \mysqli_stmt $stmt, $what ) {
		$this->throwIfConnectionLostByErrno( (int) $stmt->errno, $this->connectionErrno(), $what );
	}

	/**
	 * Connection-loss errnos shared by statement and connection handles.
	 */
	const CONNECTION_LOSS_ERRNOS = array( 2006, 2013, 2055 );

	/**
	 * Current errno on the wpdb connection handle (0 when unavailable —
	 * never a classification signal).
	 *
	 * @return int
	 */
	private function connectionErrno() {
		$wpDb = $this->wpDb;
		if ( ! isset( $wpDb->dbh ) || ! ( $wpDb->dbh instanceof \mysqli ) ) {
			return 0;
		}

		return (int) $wpDb->dbh->errno;
	}

	/**
	 * Classify a failure as a lost-commit-boundary (AMBIGUOUS) outcome
	 * ONLY when one of the two handles reports a connection-loss code.
	 * Both handles zero (or any unrelated code) ⇒ no classification.
	 *
	 * @param int    $statementErrno  errno reported by the statement handle.
	 * @param int    $connectionErrno errno reported by the connection handle.
	 * @param string $what
	 * @return void
	 */
	private function throwIfConnectionLostByErrno( $statementErrno, $connectionErrno, $what ) {
		$statementErrno  = (int) $statementErrno;
		$connectionErrno = (int) $connectionErrno;
		if ( in_array( $statementErrno, self::CONNECTION_LOSS_ERRNOS, true )
			|| in_array( $connectionErrno, self::CONNECTION_LOSS_ERRNOS, true ) ) {
			throw new FinancialStorageException(
				$what . ': connection lost at the database boundary [' . $statementErrno . '/' . $connectionErrno . ']',
				FinancialStorageException::OUTCOME_AMBIGUOUS,
				$statementErrno !== 0 ? $statementErrno : $connectionErrno
			);
		}
	}

	/**
	 * Scalar-safe SQL state for exception messages (value-free).
	 *
	 * @return string
	 */
	private function safeSqlState( \Exception $e ) {
		return (string) $e->getCode();
	}

	/**
	 * Unparameterized control statement (no user input ever reaches it).
	 *
	 * @return void
	 */
	private function execRaw( $sql ) {
		$stmt = $this->prepare( $sql, array() );
		if ( ! $stmt instanceof \mysqli_stmt ) {
			return;
		}
		if ( ! $stmt->execute() ) {
			$this->throwForStatement( $stmt, 'financial storage control statement failed' );
			return; // keeps analyzers happy; throw() never returns
		}
		$stmt->close();
	}
}
