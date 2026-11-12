<?php
/**
 * Financial durable-storage database port (P7.1-A).
 *
 * The narrow database surface the durable ledger adapter runs its
 * T1/T2/T2b/T3 transaction contracts through. It is deliberately tiny:
 * typed parameter execution, explicit transaction controls, a fresh
 * connection request for ambiguity reconciliation, and the InnoDB
 * transaction-inventory probe availability flag.
 *
 * SQL handed to this port uses positional `?` placeholders. BINARY
 * semantics (VARBINARY idempotency keys, byte-exact comparison matching
 * the PHP engine) are the real adapter's responsibility.
 *
 * Ports implementing this interface must throw
 * FinancialStorageException (outcome definite) for statement failures,
 * FinancialClaimConflictException for UNIQUE/PK violations, and
 * FinancialStorageException (outcome ambiguous) when a COMMIT response
 * is lost. Everything fail-closed: no silent retries, no silent
 * fallbacks.
 *
 * @package SMA\Core\Financial\Durable
 */

namespace SMA\Core\Financial\Durable;

interface FinancialDbInterface {

	/**
	 * Table prefix (current site, WP convention).
	 *
	 * @return string e.g. 'wp_' (multisite strategy = per-site tables).
	 */
	public function prefix();

	/**
	 * Execute a SELECT and fetch all rows.
	 *
	 * @param string                $sql    Positional `?` placeholders.
	 * @param array<int,scalar|int> $params
	 * @return array<int,array<string,mixed>>
	 */
	public function query( $sql, array $params = array() );

	/**
	 * Execute one INSERT/UPDATE/DELETE statement.
	 *
	 * @param string                $sql    Positional `?` placeholders.
	 * @param array<int,scalar|int> $params
	 * @return int Affected row count.
	 */
	public function exec( $sql, array $params = array() );

	/** @return void */
	public function begin();

	/**
	 * Commit the current transaction. MUST throw with an AMBIGUOUS
	 * outcome when the COMMIT response is not observed (the caller then
	 * reconciles — never assumes success or failure).
	 *
	 * @return void
	 */
	public function commit();

	/** @return void */
	public function rollBack();

	/**
	 * Establish a FRESH connection so a reconciliation read observes the
	 * server's committed state, never a possibly-failed connection's
	 * cached view.
	 *
	 * @return void
	 */
	public function reconnect();

	/**
	 * Whether the InnoDB transaction-inventory probe
	 * (information_schema.innodb_trx) is available on this server.
	 *
	 * @return bool
	 */
	public function transactionInventoryProbe();

	/**
	 * Count transactions the server reports as open for the current
	 * connection. Returns -1 when the probe is unsupported.
	 *
	 * @return int
	 */
	public function openTransactionsCount();
}
