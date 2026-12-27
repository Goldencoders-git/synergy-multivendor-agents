<?php
/**
 * P7.1-A financial schema installer (activation/migration ownership).
 *
 * Installs the four APPROVED durable financial tables, idempotently and
 * non-destructively:
 *
 *   {prefix}sma_financial_idempotency — key-first registry; one row per
 *         key EVER claimed (state lifecycle only; rows are never deleted).
 *   {prefix}sma_financial_attempts    — one row per execution attempt,
 *         append-only embedded audit history.
 *   {prefix}sma_financial_records     — immutable terminal execution
 *         history; exactly one terminal record per attempt
 *         (uq_attempt_uid); committed keys consumed ONLY here
 *         (uq_committed_key on a STORED generated column — multiple
 *         NULLs are permitted, only committed keyed rows collide).
 *   {prefix}sma_financial_sequence    — atomic allocator; last_sequence
 *         starts at 0; first allocated = 1; rollback consumes nothing
 *         (same-transaction increment).
 *
 * P7.1-B (schema version 2 — ADDITIVE only, never destructive):
 *
 *   {prefix}sma_financial_journal_entries — one immutable double-entry
 *         Journal Entry per source attempt (uq_source_attempt; multiple
 *         NULLs permitted for reversal entries), its own sequence scope
 *         ('financial_journal_entries'; the P7.1-A financial-record
 *         sequence is NEVER consumed by the Journal), the reversal
 *         exactly-once barrier (uq_reversal_of) and the posted status.
 *   {prefix}sma_financial_journal_lines   — immutable lines: Chart of
 *         Accounts code, direction, exact DECIMAL(20,6) amount and the
 *         byte-exact VARBINARY(64) beneficiary reference.
 *   {prefix}sma_financial_journal_defects — persistent, observable
 *         defect tracking (one row per source attempt; open/cleared
 *         retained forever — a defect is never silently deleted).
 *
 * Semantics:
 *   - CREATE TABLE IF NOT EXISTS: safe repeated activation, no destructive
 *     operations, existing authoritative history (if any) untouched.
 *   - VARBINARY(64) idempotency keys: byte-exact storage/comparison
 *     matching the PHP engine's `===`/array-key binary semantics (the
 *     PAD SPACE nuance of CHAR/VARCHAR collations is eliminated).
 *   - Versioned marker option (WordPress options API) AFTER success:
 *     a FAILED installation never sets the marker, so durable mode can
 *     never silently enable on a broken schema (fail-closed).
 *   - No destructive migration: this gate's schema is version 2 and
 *     contains no ALTER/DROP of pre-existing tables and never replaces
 *     or discards existing financial history. The v1→v2 upgrade is
 *     CREATE-IF-NOT-EXISTS only: every P7.1-A table, row and sequence
 *     value is preserved byte-for-byte.
 *   - SPLIT GATES (P7.1-B): the marker value IS the gate input —
 *     ledger readiness = any non-empty marker + ledger storage
 *     verification; journal readiness = marker '2' + journal storage
 *     verification. A partial v2 upgrade keeps the marker at '1'
 *     (durable ledger stays engaged, Journal stays disabled).
 *
 * @package SMA\Core\Financial\Durable
 */

namespace SMA\Core\Financial\Durable;

final class FinancialSchemaInstaller {

	const SCHEMA_VERSION  = 2;
	const VERSION_OPTION  = 'sma_financial_schema_version';
	const SCOPE_FINANCIAL_RECORDS = 'financial_records';
	/** P7.1-B: the Journal's OWN sequence scope — never the P7.1-A record scope. */
	const SCOPE_FINANCIAL_JOURNAL_ENTRIES = 'financial_journal_entries';

	/** @var FinancialDbInterface */
	private $db;

	/** @var callable (string $option, string|false $default = false): mixed WordPress options API. */
	private $getOption;

	/** @var callable (string $option, mixed $value, bool $autoload = true): bool */
	private $updateOption;

	/** @var callable (string $option, mixed $value, string|bool $autoload = false, string|null $deprecated = null, string|bool $yes = true): bool */
	private $addOption;

	/**
	 * @param FinancialDbInterface $db           Storage port (prefix/exec).
	 * @param callable|null        $getOption    WP get_option adapter.
	 * @param callable|null        $updateOption WP update_option adapter.
	 * @param callable|null        $addOption    WP add_option adapter.
	 */
	public function __construct( $db, $getOption = null, $updateOption = null, $addOption = null ) {
		if ( ! $db instanceof FinancialDbInterface ) {
			throw new \InvalidArgumentException( 'financial schema installer requires a FinancialDbInterface storage port' );
		}
		$this->db           = $db;
		$prefix             = (string) $db->prefix();
		$this->getOption    = is_callable( $getOption ) ? $getOption : static function ( $name, $default = false ) {
			return function_exists( 'get_option' ) ? get_option( $name, $default ) : ( $default === false ? false : $default );
		};
		$this->updateOption = is_callable( $updateOption ) ? $updateOption : static function ( $name, $value ) {
			return function_exists( 'update_option' ) ? update_option( $name, $value ) : false;
		};
		$this->addOption    = is_callable( $addOption ) ? $addOption : static function ( $name, $value ) {
			return function_exists( 'add_option' ) ? add_option( $name, $value, '', false ) : false;
		};
	}

	/**
	 * @return string
	 */
	public function installedMarker() {
		$value = call_user_func( $this->getOption, self::VERSION_OPTION, false );

		return ( is_string( $value ) || is_int( $value ) ) && (string) $value !== '' ? (string) $value : '';
	}

	/**
	 * Whether the schema is installed for exactly this gate's version
	 * (marker-based fast path — one options read per request).
	 *
	 * @return bool
	 */
	public function isInstalled() {
		return $this->installedMarker() === (string) self::SCHEMA_VERSION;
	}

	/**
	 * Install/verify the schema. Idempotent; safe on every activation and
	 * every upgrade pass. NEVER destructive. Returns false (without any
	 * marker change) when ANY statement fails — the caller must fail-closed
	 * and must not enable durable mode.
	 *
	 * @return bool
	 */
	public function install() {
		$prefix = (string) $this->db->prefix();
		$tIdem  = $prefix . 'sma_financial_idempotency';
		$tAtt   = $prefix . 'sma_financial_attempts';
		$tRec   = $prefix . 'sma_financial_records';
		$tSeq   = $prefix . 'sma_financial_sequence';

		$ddl = array(
			/* ---- P7.1-A v1 tables (unchanged, verbatim) ---- */
			"CREATE TABLE IF NOT EXISTS {$tIdem} (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
				idempotency_key VARBINARY(64) NOT NULL,
				state VARCHAR(24) NOT NULL,
				attempt_uid CHAR(32) NOT NULL,
				sequence BIGINT UNSIGNED NULL DEFAULT NULL,
				claimed_at BIGINT UNSIGNED NOT NULL,
				updated_at BIGINT UNSIGNED NOT NULL,
				PRIMARY KEY (idempotency_key),
				KEY idx_id (id),
				UNIQUE KEY uq_attempt (attempt_uid),
				KEY idx_state (state)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci",

			"CREATE TABLE IF NOT EXISTS {$tAtt} (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
				attempt_uid CHAR(32) NOT NULL,
				operation_id VARCHAR(128) NOT NULL,
				owner VARCHAR(128) NOT NULL,
				idempotency_key VARBINARY(64) NULL DEFAULT NULL,
				attempt INT UNSIGNED NOT NULL,
				state VARCHAR(24) NOT NULL,
				context_json TEXT NULL,
				outcome_json TEXT NULL,
				history_json TEXT NULL,
				created_at BIGINT UNSIGNED NOT NULL,
				updated_at BIGINT UNSIGNED NOT NULL,
				lease_until BIGINT UNSIGNED NOT NULL DEFAULT 0,
				PRIMARY KEY (id),
				UNIQUE KEY uq_attempt_uid (attempt_uid),
				KEY idx_state_lease (state, lease_until),
				KEY idx_key (idempotency_key)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci",

			"CREATE TABLE IF NOT EXISTS {$tRec} (
				sequence BIGINT UNSIGNED NOT NULL,
				operation_id VARCHAR(128) NOT NULL,
				owner VARCHAR(128) NOT NULL,
				idempotency_key VARBINARY(64) NULL DEFAULT NULL,
				status VARCHAR(24) NOT NULL,
				error_code VARCHAR(64) NOT NULL DEFAULT '',
				attempt INT UNSIGNED NOT NULL,
				attempt_uid CHAR(32) NOT NULL,
				recorded_at BIGINT UNSIGNED NOT NULL,
				committed_key VARBINARY(64) GENERATED ALWAYS AS (
					CASE WHEN status = 'committed' THEN idempotency_key END
				) STORED,
				PRIMARY KEY (sequence),
				UNIQUE KEY uq_attempt_uid (attempt_uid),
				UNIQUE KEY uq_committed_key (committed_key),
				KEY idx_op (operation_id),
				KEY idx_key (idempotency_key)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci",

			"CREATE TABLE IF NOT EXISTS {$tSeq} (
				scope_key VARCHAR(64) NOT NULL,
				last_sequence BIGINT UNSIGNED NOT NULL DEFAULT 0,
				updated_at BIGINT UNSIGNED NOT NULL DEFAULT 0,
				PRIMARY KEY (scope_key)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci",
		);

		$tJEnt = $prefix . 'sma_financial_journal_entries';
		$tJLin = $prefix . 'sma_financial_journal_lines';
		$tJDef = $prefix . 'sma_financial_journal_defects';

		/* ---- P7.1-B v2 Journal tables (ADDITIVE; never ALTER/DROP v1) ---- */
		$journalDdl = array(
			"CREATE TABLE IF NOT EXISTS {$tJEnt} (
				entry_uid CHAR(32) NOT NULL,
				source_attempt_uid CHAR(32) NULL DEFAULT NULL,
				sequence BIGINT UNSIGNED NOT NULL,
				currency VARCHAR(3) NOT NULL,
				memo VARCHAR(190) NULL DEFAULT NULL,
				reversal_of_uid CHAR(32) NULL DEFAULT NULL,
				status VARCHAR(16) NOT NULL DEFAULT 'posted',
				posted_at BIGINT UNSIGNED NOT NULL,
				PRIMARY KEY (entry_uid),
				UNIQUE KEY uq_source_attempt (source_attempt_uid),
				UNIQUE KEY uq_sequence (sequence),
				UNIQUE KEY uq_reversal_of (reversal_of_uid),
				KEY idx_status (status)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci",

			"CREATE TABLE IF NOT EXISTS {$tJLin} (
				entry_uid CHAR(32) NOT NULL,
				line_no SMALLINT UNSIGNED NOT NULL,
				account_code VARCHAR(64) NOT NULL,
				direction VARCHAR(8) NOT NULL,
				amount DECIMAL(20,6) NOT NULL,
				subledger_type VARCHAR(24) NULL DEFAULT NULL,
				beneficiary_ref VARBINARY(64) NULL DEFAULT NULL,
				PRIMARY KEY (entry_uid, line_no),
				KEY idx_account (account_code),
				KEY idx_subledger (subledger_type, beneficiary_ref)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci",

			"CREATE TABLE IF NOT EXISTS {$tJDef} (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
				source_attempt_uid CHAR(32) NOT NULL,
				defect_code VARCHAR(64) NOT NULL,
				status VARCHAR(16) NOT NULL DEFAULT 'open',
				retry_count INT UNSIGNED NOT NULL DEFAULT 0,
				first_seen_at BIGINT UNSIGNED NOT NULL,
				last_attempt_at BIGINT UNSIGNED NOT NULL,
				detail TEXT NULL,
				cleared_at BIGINT UNSIGNED NULL DEFAULT NULL,
				PRIMARY KEY (id),
				UNIQUE KEY uq_source_attempt (source_attempt_uid),
				KEY idx_status (status)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci",
		);

		foreach ( $ddl as $statement ) {
			try {
				$this->db->exec( $statement, array() );
			} catch ( \Throwable $failure ) {
				// Fail-closed: marker stays at the previous (or empty)
				// value; the caller must not enable durable mode.
				return false;
			}
		}
		foreach ( $journalDdl as $statement ) {
			try {
				$this->db->exec( $statement, array() );
			} catch ( \Throwable $failure ) {
				// Fail-closed AND split-gate safe: a failed Journal DDL
				// leaves the marker untouched — an upgraded v1 site keeps
				// marker '1' (durable ledger engaged, Journal disabled).
				return false;
			}
		}

		// Seed the allocator counter exactly once (idempotent; starts at 0
		// so the FIRST allocated sequence is 1).
		try {
			$this->db->exec(
				'INSERT IGNORE INTO ' . $tSeq
				. " ( scope_key, last_sequence, updated_at ) VALUES ( '" . self::SCOPE_FINANCIAL_RECORDS . "', 0, ? )",
				array( time() )
			);
		} catch ( \Throwable $failure ) {
			return false;
		}

		// P7.1-B: seed the Journal's OWN sequence scope (separate counter;
		// never touches the financial_records counter).
		try {
			$this->db->exec(
				'INSERT IGNORE INTO ' . $tSeq
				. " ( scope_key, last_sequence, updated_at ) VALUES ( '" . self::SCOPE_FINANCIAL_JOURNAL_ENTRIES . "', 0, ? )",
				array( time() )
			);
		} catch ( \Throwable $failure ) {
			// Journal scope seed failed → marker does NOT advance: the
			// v1 site stays on the ledger-only gate.
			return false;
		}

		// Structure-level final verification happens at wiring time via
		// FinancialDurableLedger::verifyStorage() (ledger gate) and
		// FinancialJournalLedger::verifyJournalStorage() (Journal gate,
		// marker '2' only) — the marker option is the enable-gate and
		// only moves AFTER a statement-clean install.

		// Marker: set/repair AFTER a statement-clean success. add_option
		// with autoload=false keeps the runtime request cost at one read
		// inside isInstalled().
		$existingMarker = $this->installedMarker();
		if ( $existingMarker === (string) self::SCHEMA_VERSION ) {
			return true;
		}
		if ( $existingMarker !== '' ) {
			$ok = (bool) call_user_func( $this->updateOption, self::VERSION_OPTION, (string) self::SCHEMA_VERSION );
		} else {
			$ok = (bool) call_user_func( $this->addOption, self::VERSION_OPTION, (string) self::SCHEMA_VERSION );
		}
		if ( ! $ok ) {
			// Verify it now reads back as the current version (a truly
			// failed write is a fail-closed outcome).
			return $this->installedMarker() === (string) self::SCHEMA_VERSION;
		}

		return true;
	}
}
