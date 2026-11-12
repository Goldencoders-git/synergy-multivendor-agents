<?php
/**
 * Framework-free runner for the P7.1-B Financial Journal suite.
 *
 * Mirrors the project's CLI test convention (run-core-financial.php,
 * run-core-financial-durable.php, …): single PHP file, no live
 * WordPress, no network. Exercises the REAL production classes:
 *
 *   SMA\Core\Financial\Durable\* — the closed Chart of Accounts, the
 *       currency authority, the entry/line value objects, the schema
 *       installer (v1→v2), the durable Journal ledger, the recovery
 *       pass, the typed storage exceptions and the P7.1-A durable
 *       ledger + engine integration, driven against a CONTRACT-FAITHFUL
 *       in-memory SQL simulator (below).
 *
 * THE SIMULATOR IS NOT MYSQL: it models the documented contract surface
 * — row uniqueness (typed conflicts), transaction atomicity with
 * rollback consuming nothing, guarded zero-row updates, per-scope
 * sequence allocation, cross-process interleaves (injected between a
 * body's write and its commit; the external winner also consumes the
 * Journal sequence scope and survives our rollback), session-scoped
 * GET_LOCK/RELEASE_LOCK emulation (a reconnect releases the session's
 * lock), and boundary failures ('definite' = statement never applied;
 * 'ambiguous' = COMMIT response lost, possibly after the server
 * processed it; query-level ambiguous = connection loss during a read).
 * Every test here proves CONTRACT LOGIC only. Real multi-process MySQL
 * guarantees (true claim races, 1213/1205 injection, disconnect
 * semantics, cross-session advisory locks) are verified ONLY in the
 * dedicated WordPress/MySQL environment — currently BLOCKED — and are
 * NOT claimed, directly or implicitly, by this suite.
 *
 * @package SMA\Tests\Unit
 */

namespace SMA\Tests\Unit;

use SMA\Core\Access\AccessDecision;
use SMA\Core\Access\PermissionCheckerInterface;
use SMA\Core\Financial\Durable\FinancialChartOfAccounts;
use SMA\Core\Financial\Durable\FinancialClaimConflictException;
use SMA\Core\Financial\Durable\FinancialCurrencies;
use SMA\Core\Financial\Durable\FinancialDbInterface;
use SMA\Core\Financial\Durable\FinancialDurableLedger;
use SMA\Core\Financial\Durable\FinancialJournalEntry;
use SMA\Core\Financial\Durable\FinancialJournalLedger;
use SMA\Core\Financial\Durable\FinancialJournalLine;
use SMA\Core\Financial\Durable\FinancialJournalRecovery;
use SMA\Core\Financial\Durable\FinancialSchemaInstaller;
use SMA\Core\Financial\Durable\FinancialStorageException;
use SMA\Core\Financial\FinancialEngine;
use SMA\Core\Financial\FinancialOperation;
use SMA\Core\Financial\FinancialOperationRegistry;
use SMA\Core\Financial\FinancialOperationRequest;
use SMA\Core\Financial\FinancialOperationResult;
use SMA\Core\Identity\IdentityInterface;
use SMA\Core\Logging\Logger;

const SMA_JRN_EXIT_OK      = 0;
const SMA_JRN_EXIT_FAILURE = 1;
const SMA_JRN_EXIT_ENV     = 2;

if ( PHP_SAPI !== 'cli' ) {
    fwrite( STDERR, "CLI only.\n" );
    exit( SMA_JRN_EXIT_ENV );
}

$plugin_root = dirname( __DIR__, 2 );

/* Class loading: Composer autoload preferred, direct requires as fallback. */
if ( file_exists( $plugin_root . '/vendor/autoload.php' ) ) {
    require_once $plugin_root . '/vendor/autoload.php';
} else {
    foreach ( [
        $plugin_root . '/src/Core/Access/',
        $plugin_root . '/src/Core/Events/',
        $plugin_root . '/src/Core/Identity/',
        $plugin_root . '/src/Core/Logging/',
        $plugin_root . '/src/Core/Financial/',
        $plugin_root . '/src/Core/Financial/Durable/',
    ] as $dir ) {
        foreach ( glob( $dir . '*.php' ) as $file ) {
            require_once $file;
        }
    }
}

/* ==========================================================================
 * Test doubles.
 * ======================================================================== */

class JrnIdentity implements IdentityInterface {

    public $userId;
    public $caps = [];

    public function __construct( $userId = 0, array $caps = [] ) {
        $this->userId = (int) $userId;
        $this->caps   = $caps;
    }

    public function id() {
        return $this->userId;
    }

    public function isLoggedIn() {
        return $this->userId !== 0;
    }

    public function user() {
        return null;
    }

    public function can( $capability ) {
        return (bool) ( isset( $this->caps[ $capability ] ) && $this->caps[ $capability ] );
    }
}

class JrnAuthorizer implements PermissionCheckerInterface {

    public function requireCapability( $capability, IdentityInterface $identity = null ) {
        if ( $identity === null || ! $identity->isLoggedIn() ) {
            return new AccessDecision( AccessDecision::STATUS_UNAUTHENTICATED, 'no identity' );
        }
        if ( ! is_string( $capability ) || $capability === '' || ! $identity->can( $capability ) ) {
            return new AccessDecision( AccessDecision::STATUS_DENIED, 'capability' );
        }
        return new AccessDecision( AccessDecision::STATUS_ALLOWED, 'capability' );
    }

    public function requireNonceGate( $nonce, $action, $capability, IdentityInterface $identity = null ) {
        if ( $identity === null || ! $identity->isLoggedIn() ) {
            return new AccessDecision( AccessDecision::STATUS_UNAUTHENTICATED, 'no identity' );
        }
        return new AccessDecision( AccessDecision::STATUS_DENIED, 'nonce' );
    }
}

/* WordPress options API surface (schema marker, recovery cursor/lease bookkeeping). */
$GLOBALS['jrn_wp_options'] = [];
if ( ! function_exists( 'SMA\Tests\Unit\jrn_get_option' ) ) {
    function jrn_get_option( $name, $default = false ) {
        return isset( $GLOBALS['jrn_wp_options'][ $name ] ) ? $GLOBALS['jrn_wp_options'][ $name ] : $default;
    }
    function jrn_update_option( $name, $value ) {
        $GLOBALS['jrn_wp_options'][ $name ] = $value;
        return true;
    }
    function jrn_add_option( $name, $value ) {
        if ( isset( $GLOBALS['jrn_wp_options'][ $name ] ) ) {
            return false;
        }
        $GLOBALS['jrn_wp_options'][ $name ] = $value;
        return true;
    }
    function jrn_reset_options() {
        $GLOBALS['jrn_wp_options'] = [];
    }
}

/* ==========================================================================
 * Contract-faithful in-memory SQL simulator (durable + journal tables).
 * ======================================================================== */

/**
 * In-memory financial-database simulator implementing FinancialDbInterface
 * for BOTH the P7.1-A durable ledger and the P7.1-B Journal ledger.
 *
 * Atomicity model: begin() captures a SNAPSHOT; writes mutate live state;
 * commit() makes them final (or a plan discards them + throws AMBIGUOUS,
 * optionally KEEPING them when the simulated server had processed the
 * commit); rollback()/unapplied-ambiguous commit restore the snapshot.
 * Entries injected as "another process's committed Journal entry" are
 * stored in an EXTERNAL overlay and SURVIVE this process's rollbacks —
 * including their consumed sequence (the overlay raises the Journal
 * scope counter floor), which is what models a genuine interleaved
 * winner without leaving a uq_sequence collision behind.
 */
class JrnFakeDb implements FinancialDbInterface {

    const PREFIX = 'wp_';

    /* ---- durable tables (P7.1-A) ---- */

    /** @var array<string,array<string,mixed>> idempotency_key => row */
    private $idempotency = [];

    /** @var array<string,array<string,mixed>> attempt_uid => row */
    private $attempts = [];

    /** @var array<int,array<string,mixed>> sequence => row */
    private $records = [];

    /* ---- Journal tables (P7.1-B) ---- */

    /** @var array<string,array<string,mixed>> entry_uid => row */
    private $entries = [];

    /** @var array<string,array<int,array<string,mixed>>> entry_uid => line_no => row */
    private $lines = [];

    /** @var array<string,array<string,mixed>> source_attempt_uid => defect row (never deleted) */
    private $defects = [];

    /** @var int defects-table AUTO_INCREMENT simulation */
    private $defectAutoId = 0;

    /* ---- per-scope sequence allocation ---- */

    /** @var array<string,int> scope_key => last_sequence (both scopes) */
    private $seqScopes = [];

    /* ---- structure ---- */

    /** @var array<string,bool> table presence (information_schema view) */
    private $tables = [];

    /* ---- failure-injection plans (consumed once, in order) ---- */

    /** @var array<int,array<string,string>> stage/match/mode plans */
    private $plans = [];

    /* ---- cross-process overlays ---- */

    /** @var array<string,array<string,mixed>> external journal entries: entry_uid => row */
    private $externalEntries = [];

    /** @var array<string, array> entry lines of EXTERNAL (other-process) rows */
    private $externalLines = [];

    /** @var int highest Journal sequence consumed by an EXTERNAL worker */
    private $externalJournalSeqMax = 0;

    /** @var string|null entry uid of the armed (in-flight) interleave candidate */
    private $interleaveArmedUid = null;

    /* ---- advisory lease (session-scoped; a reconnect releases it) ---- */

    /** @var string|null lock name held by THIS simulated session */
    private $sessionLock = null;

    /** @var array<string,bool> locks held by OTHER processes */
    private $externalLocks = [];

    /* ---- transaction state ---- */

    /** @var array|null begin() snapshot */
    private $snapshotState = null;

    /** @var int transaction depth */
    private $txDepth = 0;

    /** @var array<int,string> statements executed inside the open transaction */
    private $txStatements = [];

    public function __construct() {
    }

    public function prefix() {
        return self::PREFIX;
    }

    /* ---- configuration ---- */

    /**
     * Plans:
     *   stage 'exec',      mode 'definite'          — matched statement never applies.
     *   stage 'commit',    mode 'ambiguous'         — COMMIT response lost, NOT applied.
     *   stage 'commit',    mode 'ambiguous_applied' — COMMIT processed, response lost.
     *   stage 'query',     mode 'ambiguous'         — connection loss during a read.
     *   stage 'query',     mode 'definite'          — read-side definite failure.
     *   stage 'interleave', mode 'external_winner'  — a concurrent worker's Journal
     *       entry insert wins the unique race: it consumes the next Journal
     *       sequence, becomes an EXTERNAL row (survives our rollback) and our
     *       statement raises a typed unique conflict.
     *
     * @param string $stage
     * @param string $match Substring match ('' = any).
     * @param string $mode
     * @return void
     */
    public function plan( $stage, $match, $mode ) {
        $this->plans[] = [ 'stage' => $stage, 'match' => $match, 'mode' => $mode ];
    }

    public function clearPlans() {
        $this->plans = [];
        $this->interleaveArmedUid = null;
    }

    public function dropTable( $name ) {
        unset( $this->tables[ strtolower( (string) $name ) ] );
    }

    public function dropSequenceScope( $scope ) {
        unset( $this->seqScopes[ (string) $scope ] );
    }

    /** Simulate ANOTHER process holding the site advisory lease. */
    public function holdExternalLock( $name ) {
        $this->externalLocks[ (string) $name ] = true;
    }

    public function releaseExternalLock( $name ) {
        unset( $this->externalLocks[ (string) $name ] );
    }

    /* ---- inspection ---- */

    /** @return int Durable financial_records counter for the given scope. */
    public function seqOf( $scope ) {
        return isset( $this->seqScopes[ (string) $scope ] ) ? (int) $this->seqScopes[ (string) $scope ] : -1;
    }

    public function idempotencyRow( $key ) {
        return isset( $this->idempotency[ (string) $key ] ) ? $this->idempotency[ (string) $key ] : null;
    }

    public function attemptRow( $uid ) {
        return isset( $this->attempts[ (string) $uid ] ) ? $this->attempts[ (string) $uid ] : null;
    }

    public function attemptCount() {
        return count( $this->attempts );
    }

    public function recordRow( $sequence ) {
        return isset( $this->records[ (int) $sequence ] ) ? $this->records[ (int) $sequence ] : null;
    }

    public function recordCount() {
        return count( $this->records );
    }

    public function entryRow( $entryUid ) {
        return isset( $this->entries[ (string) $entryUid ] ) ? $this->entries[ (string) $entryUid ] : null;
    }

    /** @return array<int,array<string,mixed>> */
    public function entryLines( $entryUid ) {
        $uid = (string) $entryUid;
        if ( ! isset( $this->lines[ $uid ] ) ) {
            return [];
        }
        $out = $this->lines[ $uid ];
        ksort( $out );

        return array_values( $out );
    }

    public function entryCount() {
        return count( $this->entries );
    }

    /** @return bool information_schema presence of one table. */
    public function hasTable( $name ) {
        return isset( $this->tables[ strtolower( (string) $name ) ] );
    }

    public function defectRow( $sourceAttemptUid ) {
        return isset( $this->defects[ (string) $sourceAttemptUid ] ) ? $this->defects[ (string) $sourceAttemptUid ] : null;
    }

    public function defectCount() {
        return count( $this->defects );
    }

    public function openDefectCount() {
        $n = 0;
        foreach ( $this->defects as $row ) {
            if ( $row['status'] === 'open' ) {
                $n++;
            }
        }

        return $n;
    }

    public function externalEntryCount() {
        return count( $this->externalEntries );
    }

    public function sessionLock() {
        return $this->sessionLock;
    }

    /* ---- FinancialDbInterface: query ---- */

    public function query( $sql, array $params = array() ) {
        $sql    = (string) $sql;
        $params = array_values( $params );

        if ( $this->txDepth > 0 ) {
            $this->txStatements[] = $sql;
        }

        /* Query-level failure plans (connection loss / read failure). */
        if ( $this->consumeQueryPlan( $sql ) ) {
            $mode = $this->lastQueryPlanMode;

            throw new FinancialStorageException(
                'simulator injected query failure',
                $mode === 'ambiguous' ? FinancialStorageException::OUTCOME_AMBIGUOUS : FinancialStorageException::OUTCOME_DEFINITE
            );
        }

        if ( strpos( $sql, 'information_schema.tables' ) !== false ) {
            $rows = [];
            foreach ( array_keys( $this->tables ) as $name ) {
                $rows[] = [ 'table_name' => $name ];
                $rows[] = [ 'TABLE_NAME' => $name ];
            }
            return $rows;
        }

        /* Advisory lease: session-scoped GET_LOCK / RELEASE_LOCK. */
        if ( strpos( $sql, 'GET_LOCK' ) !== false ) {
            $name = isset( $params[0] ) ? (string) $params[0] : '';
            if ( isset( $this->externalLocks[ $name ] ) ) {
                return [ [ 'lock_result' => 0 ] ]; // another worker holds it
            }
            if ( $this->sessionLock === $name ) {
                return [ [ 'lock_result' => 1 ] ]; // re-acquire by holder
            }
            $this->sessionLock = $name;

            return [ [ 'lock_result' => 1 ] ];
        }
        if ( strpos( $sql, 'RELEASE_LOCK' ) !== false ) {
            $name = isset( $params[0] ) ? (string) $params[0] : '';
            if ( $this->sessionLock === $name ) {
                $this->sessionLock = null;

                return [ [ 'lock_result' => 1 ] ];
            }

            return [ [ 'lock_result' => 0 ] ];
        }

        /* ---- Journal entries ---- */
        if ( strpos( $sql, self::PREFIX . 'sma_financial_journal_entries' ) !== false ) {
            if ( ! isset( $params[0] ) ) {
                throw new FinancialStorageException( 'simulator: journal entries select without key', FinancialStorageException::OUTCOME_DEFINITE );
            }
            $key = (string) $params[0];
            foreach ( $this->entries as $row ) {
                if ( strpos( $sql, 'reversal_of_uid = ?' ) !== false ) {
                    $match = $row['reversal_of_uid'] !== null && (string) $row['reversal_of_uid'] === $key;
                } elseif ( strpos( $sql, 'source_attempt_uid = ?' ) !== false ) {
                    $match = $row['source_attempt_uid'] !== null && (string) $row['source_attempt_uid'] === $key;
                } else {
                    $match = (string) $row['entry_uid'] === $key;
                }
                if ( $match ) {
                    return [ $row ];
                }
            }
            return [];
        }

        /* ---- Journal lines ---- */
        if ( strpos( $sql, self::PREFIX . 'sma_financial_journal_lines' ) !== false ) {
            if ( ! isset( $params[0] ) ) {
                throw new FinancialStorageException( 'simulator: journal lines select without entry uid', FinancialStorageException::OUTCOME_DEFINITE );
            }
            $uid = (string) $params[0];
            if ( ! isset( $this->lines[ $uid ] ) ) {
                return [];
            }
            $out = $this->lines[ $uid ];
            ksort( $out );

            return array_values( $out );
        }

        /* ---- Journal defects ---- */
        if ( strpos( $sql, self::PREFIX . 'sma_financial_journal_defects' ) !== false ) {
            if ( strpos( $sql, "status = 'open'" ) !== false ) {
                $out = [];
                foreach ( $this->defects as $row ) {
                    if ( $row['status'] === 'open' ) {
                        $out[] = $row;
                    }
                }
                usort( $out, [ $this, 'sortByFirstSeen' ] );

                return $out;
            }
            if ( ! isset( $params[0] ) ) {
                throw new FinancialStorageException( 'simulator: journal defects select without uid', FinancialStorageException::OUTCOME_DEFINITE );
            }
            $uid = (string) $params[0];

            return isset( $this->defects[ $uid ] ) ? [ $this->defects[ $uid ] ] : [];
        }

        /* ---- Sequence allocator (per scope) ---- */
        if ( strpos( $sql, self::PREFIX . 'sma_financial_sequence' ) !== false ) {
            $scope = self::scopeOf( $sql );
            if ( $scope === null ) {
                throw new FinancialStorageException( 'simulator: sequence select without scope', FinancialStorageException::OUTCOME_DEFINITE );
            }
            if ( ! isset( $this->seqScopes[ $scope ] ) ) {
                return [];
            }

            return [ [ 'last_sequence' => (string) $this->seqScopes[ $scope ] ] ];
        }

        /* ---- Durable attempts ---- */
        if ( strpos( $sql, self::PREFIX . 'sma_financial_attempts' ) !== false ) {
            if ( strpos( $sql, 'created_at < ?' ) !== false ) {
                $staleBefore = (int) $params[0];
                $leaseDue    = (int) $params[1];
                $out = [];
                foreach ( $this->attempts as $row ) {
                    if ( $row['state'] === 'prepared' && (int) $row['created_at'] < $staleBefore ) {
                        $out[] = $row;
                    } elseif ( in_array( $row['state'], [ 'executing', 'outcome_unknown', 'recovery_required' ], true )
                        && (int) $row['lease_until'] !== 0
                        && (int) $row['lease_until'] <= $leaseDue ) {
                        $out[] = $row;
                    }
                }
                usort( $out, [ $this, 'sortByAttemptOrdinal' ] );
                return $out;
            }
            if ( ! isset( $params[0] ) ) {
                $out = array_values( $this->attempts );
                usort( $out, [ $this, 'sortByAttemptOrdinal' ] );
                return $out;
            }
            if ( strpos( $sql, 'WHERE state = ?' ) !== false ) {
                $state = (string) $params[0];
                $out   = [];
                foreach ( $this->attempts as $row ) {
                    if ( $row['state'] === $state ) {
                        $out[] = $row;
                    }
                }
                usort( $out, [ $this, 'sortByAttemptOrdinal' ] );
                return $out;
            }
            $uid = (string) $params[0];
            if ( isset( $this->attempts[ $uid ] ) ) {
                return [ $this->attempts[ $uid ] ];
            }
            return [];
        }

        /* ---- Durable records ---- */
        if ( strpos( $sql, self::PREFIX . 'sma_financial_records' ) !== false ) {
            if ( strpos( $sql, 'COUNT(*)' ) !== false ) {
                if ( strpos( $sql, 'operation_id = ?' ) !== false ) {
                    $count = 0;
                    foreach ( $this->records as $row ) {
                        if ( $row['operation_id'] === (string) $params[0] ) {
                            $count++;
                        }
                    }
                    return [ [ 'row_count' => $count ] ];
                }
                return [ [ 'row_count' => count( $this->records ) ] ];
            }
            if ( strpos( $sql, 'MAX(sequence)' ) !== false ) {
                $max = 0;
                foreach ( array_keys( $this->records ) as $sequence ) {
                    $max = max( $max, (int) $sequence );
                }
                return [ [ 'last_sequence' => $max > 0 ? $max : null ] ];
            }
            if ( strpos( $sql, 'sequence > ?' ) !== false ) {
                // Recovery candidate scan: ascending, batch-limited,
                // terminal committed/resolved records only.
                $cursor = (int) $params[0];
                $limit  = 0;
                if ( preg_match( '/LIMIT\s+(\d+)\s*$/', $sql, $m ) === 1 ) {
                    $limit = (int) $m[1];
                }
                $out = [];
                foreach ( $this->records as $row ) {
                    if ( (int) $row['sequence'] > $cursor
                        && in_array( $row['status'], [ 'committed', 'resolved' ], true ) ) {
                        $out[] = $row;
                    }
                }
                usort( $out, [ $this, 'sortByRecordSequence' ] );
                if ( $limit > 0 ) {
                    $out = array_slice( $out, 0, $limit );
                }
                return $out;
            }
            $rows = [];
            foreach ( $this->records as $row ) {
                $match = true;
                if ( strpos( $sql, 'attempt_uid = ?' ) !== false ) {
                    $match = $row['attempt_uid'] === (string) $params[0];
                } elseif ( strpos( $sql, 'operation_id = ?' ) !== false ) {
                    $match = $row['operation_id'] === (string) $params[0];
                } elseif ( strpos( $sql, 'idempotency_key = ?' ) !== false ) {
                    $match = ( (string) $row['idempotency_key'] === (string) $params[0] );
                } elseif ( strpos( $sql, 'sequence = ?' ) !== false ) {
                    $match = (int) $row['sequence'] === (int) $params[0];
                }
                if ( $match ) {
                    $rows[] = $row;
                }
            }
            usort( $rows, [ $this, 'sortByRecordSequence' ] );
            if ( strpos( $sql, 'LIMIT 1' ) !== false ) {
                $rows = array_slice( $rows, 0, 1 );
            }
            return $rows;
        }

        /* ---- Durable idempotency ---- */
        if ( strpos( $sql, self::PREFIX . 'sma_financial_idempotency' ) !== false ) {
            if ( ! isset( $params[0] ) ) {
                throw new FinancialStorageException( 'simulator: idempotency select without key', FinancialStorageException::OUTCOME_DEFINITE );
            }
            $key = (string) $params[0];
            if ( isset( $this->idempotency[ $key ] ) ) {
                return [ $this->idempotency[ $key ] ];
            }
            return [];
        }

        throw new FinancialStorageException( 'simulator: unmodeled query [' . $this->signature( $sql ) . ']', FinancialStorageException::OUTCOME_DEFINITE );
    }

    /* ---- FinancialDbInterface: exec ---- */

    public function exec( $sql, array $params = array() ) {
        $sql    = (string) $sql;
        $params = array_values( $params );

        if ( $this->txDepth > 0 ) {
            $this->txStatements[] = $sql;
        }

        /* Definite injection: the statement is never applied. */
        if ( $this->consumeInjectedExecFailure( $sql ) ) {
            throw new FinancialStorageException( 'simulator injected definite statement failure', FinancialStorageException::OUTCOME_DEFINITE );
        }

        if ( strpos( $sql, 'CREATE TABLE IF NOT EXISTS' ) !== false ) {
            if ( preg_match( '/CREATE TABLE IF NOT EXISTS (\S+)/', $sql, $m ) === 1 ) {
                $this->tables[ strtolower( $m[1] ) ] = true;
            }
            return 0;
        }

        if ( strpos( $sql, 'INSERT' ) === 0 ) {
            $ignore = strpos( $sql, 'INSERT IGNORE' ) !== false;

            if ( strpos( $sql, self::PREFIX . 'sma_financial_sequence' ) !== false ) {
                // Installer / seed shape: INSERT [IGNORE] with a scope
                // literal or a parameterized scope.
                $scope = self::scopeOf( $sql, $params );
                if ( $scope === null ) {
                    throw new FinancialStorageException( 'simulator: sequence insert without scope', FinancialStorageException::OUTCOME_DEFINITE );
                }
                if ( isset( $this->seqScopes[ $scope ] ) ) {
                    return 0; // already seeded
                }
                $this->seqScopes[ $scope ] = 0;

                return 1;
            }

            if ( strpos( $sql, self::PREFIX . 'sma_financial_idempotency' ) !== false ) {
                if ( $ignore ) {
                    return 0; // predictor seeding: no duplicate modeling
                }
                $key = (string) $params[0];
                if ( isset( $this->idempotency[ $key ] ) ) {
                    throw new FinancialClaimConflictException( 'duplicate idempotency claim', null, 1062 );
                }
                $this->idempotency[ $key ] = [
                    'state'       => 'reserved',
                    'attempt_uid' => (string) $params[1],
                    'sequence'    => null,
                ];
                return 1;
            }

            if ( strpos( $sql, self::PREFIX . 'sma_financial_attempts' ) !== false ) {
                // Distinguish by PARAM COUNT: keyed = 9, keyless = 8.
                if ( count( $params ) === 8 ) {
                    $row = [
                        'attempt_uid'     => (string) $params[0],
                        'operation_id'    => (string) $params[1],
                        'owner'           => (string) $params[2],
                        'idempotency_key' => null,
                        'attempt'         => (int) $params[3],
                        'state'           => 'prepared',
                        'context_json'    => (string) $params[4],
                        'outcome_json'    => null,
                        'history_json'    => (string) $params[5],
                        'created_at'      => (int) $params[6],
                        'updated_at'      => (int) $params[7],
                        'lease_until'     => 0,
                    ];
                } else {
                    $key = (string) $params[3];
                    $row = [
                        'attempt_uid'     => (string) $params[0],
                        'operation_id'    => (string) $params[1],
                        'owner'           => (string) $params[2],
                        'idempotency_key' => $key !== '' ? $key : null,
                        'attempt'         => (int) $params[4],
                        'state'           => 'prepared',
                        'context_json'    => (string) $params[5],
                        'outcome_json'    => null,
                        'history_json'    => (string) $params[6],
                        'created_at'      => (int) $params[7],
                        'updated_at'      => (int) $params[8],
                        'lease_until'     => 0,
                    ];
                }
                if ( isset( $this->attempts[ $row['attempt_uid'] ] ) ) {
                    throw new FinancialClaimConflictException( 'duplicate attempt uid', null, 1062 );
                }
                $this->attempts[ $row['attempt_uid'] ] = $row;
                return 1;
            }

            if ( strpos( $sql, self::PREFIX . 'sma_financial_records' ) !== false ) {
                $row = $this->recordFromInsertParams( $params );
                if ( isset( $this->records[ $row['sequence'] ] ) ) {
                    throw new FinancialClaimConflictException( 'duplicate record sequence', null, 1062 );
                }
                foreach ( $this->records as $existing ) {
                    if ( $existing['attempt_uid'] === $row['attempt_uid'] ) {
                        throw new FinancialClaimConflictException( 'duplicate terminal record for one attempt_uid (uq_attempt_uid)', null, 1062 );
                    }
                    if ( $row['status'] === 'committed' && $row['idempotency_key'] !== null
                        && $existing['status'] === 'committed'
                        && (string) $existing['idempotency_key'] === (string) $row['idempotency_key'] ) {
                        throw new FinancialClaimConflictException( 'committed key already consumed by a committed record (uq_committed_key)', null, 1062 );
                    }
                }
                $this->records[ $row['sequence'] ] = $row;
                return 1;
            }

            if ( strpos( $sql, self::PREFIX . 'sma_financial_journal_entries' ) !== false ) {
                // Cross-process interleave: ARM the concurrent winner —
                // it wins the unique race on this entry insert; the
                // contract-tier conflict surfaces at this transaction's
                // COMMIT (the fake needs the candidate's full row+lines
                // to mirror the winner faithfully).
                if ( ! $ignore && $this->consumeInterleave() ) {
                    $this->interleaveArmedUid = (string) $params[0];
                }
                $row = $this->entryFromInsertParams( $params, $ignore );
                if ( isset( $this->entries[ $row['entry_uid'] ] ) ) {
                    throw new FinancialClaimConflictException( 'duplicate journal entry uid (PK)', null, 1062 );
                }
                if ( $row['sequence'] !== null && $this->sequenceTaken( (int) $row['sequence'], $row['entry_uid'] ) ) {
                    throw new FinancialClaimConflictException( 'duplicate journal sequence (uq_sequence)', null, 1062 );
                }
                if ( $row['source_attempt_uid'] !== null && $this->sourceAttemptTaken( $row['source_attempt_uid'], $row['entry_uid'] ) ) {
                    throw new FinancialClaimConflictException( 'duplicate journal entry for one source attempt (uq_source_attempt)', null, 1062 );
                }
                if ( $row['reversal_of_uid'] !== null && $this->reversalOfTaken( $row['reversal_of_uid'], $row['entry_uid'] ) ) {
                    throw new FinancialClaimConflictException( 'duplicate journal reversal (uq_reversal_of)', null, 1062 );
                }
                $this->entries[ $row['entry_uid'] ] = $row;

                return 1;
            }

            if ( strpos( $sql, self::PREFIX . 'sma_financial_journal_lines' ) !== false ) {
                $n = count( $params );
                // 7 = (uid, no, account, direction, amount, type, ref)
                // 6 = (uid, no, account, direction, amount, type)
                // 5 = (uid, no, account, direction, amount)
                $uid = (string) $params[0];
                if ( ! isset( $this->lines[ $uid ] ) ) {
                    $this->lines[ $uid ] = [];
                }
                $lineNo = (int) $params[1];
                if ( isset( $this->lines[ $uid ][ $lineNo ] ) ) {
                    throw new FinancialClaimConflictException( 'duplicate journal line (PK entry_uid+line_no)', null, 1062 );
                }
                $this->lines[ $uid ][ $lineNo ] = [
                    'entry_uid'       => $uid,
                    'line_no'         => $lineNo,
                    'account_code'    => (string) $params[2],
                    'direction'       => (string) $params[3],
                    'amount'          => $this->decimal6( (string) $params[4] ),
                    'subledger_type'  => $n >= 6 ? (string) $params[5] : null,
                    'beneficiary_ref' => $n >= 7 ? (string) $params[6] : null,
                ];

                return 1;
            }

            if ( strpos( $sql, self::PREFIX . 'sma_financial_journal_defects' ) !== false ) {
                // ( source_attempt_uid, defect_code, status, 0, first, last, detail )
                $uid = (string) $params[0];
                if ( isset( $this->defects[ $uid ] ) ) {
                    throw new FinancialClaimConflictException( 'duplicate defect row for one source attempt (uq_source_attempt)', null, 1062 );
                }
                $this->defectAutoId++;
                $this->defects[ $uid ] = [
                    'id'                => $this->defectAutoId,
                    'source_attempt_uid' => $uid,
                    'defect_code'       => (string) $params[1],
                    'status'            => (string) $params[2],
                    'retry_count'       => 0,
                    'first_seen_at'     => (int) $params[3],
                    'last_attempt_at'   => (int) $params[4],
                    'detail'            => $params[5] !== null ? (string) $params[5] : null,
                    'cleared_at'        => null,
                ];

                return 1;
            }

            throw new FinancialStorageException( 'simulator: unmodeled insert', FinancialStorageException::OUTCOME_DEFINITE );
        }

        if ( strpos( $sql, 'UPDATE' ) === 0 ) {
            if ( strpos( $sql, self::PREFIX . 'sma_financial_idempotency' ) !== false ) {
                return $this->execIdempotencyUpdate( $sql, $params );
            }

            if ( strpos( $sql, self::PREFIX . 'sma_financial_attempts' ) !== false ) {
                return $this->execAttemptsUpdate( $sql, $params );
            }

            if ( strpos( $sql, self::PREFIX . 'sma_financial_sequence' ) !== false ) {
                $scope = self::scopeOf( $sql );
                if ( $scope === null ) {
                    throw new FinancialStorageException( 'simulator: sequence update without scope', FinancialStorageException::OUTCOME_DEFINITE );
                }
                if ( ! isset( $this->seqScopes[ $scope ] ) ) {
                    return 0; // counter row missing: guarded increment fails
                }
                $this->seqScopes[ $scope ] = $this->seqScopes[ $scope ] + 1;

                return 1;
            }

            if ( strpos( $sql, self::PREFIX . 'sma_financial_journal_defects' ) !== false ) {
                return $this->execDefectsUpdate( $sql, $params );
            }

            throw new FinancialStorageException( 'simulator: unmodeled update', FinancialStorageException::OUTCOME_DEFINITE );
        }

        throw new FinancialStorageException( 'simulator: unmodeled statement [' . $this->signature( $sql ) . ']', FinancialStorageException::OUTCOME_DEFINITE );
    }

    /* ---- transactions ---- */

    public function begin() {
        if ( $this->txDepth === 0 ) {
            $this->snapshotState = [
                'idempotency' => $this->idempotency,
                'attempts'    => $this->attempts,
                'records'     => $this->records,
                'seqScopes'   => $this->seqScopes,
                'entries'     => $this->entries,
                'lines'       => $this->lines,
                'defects'     => $this->defects,
                'tables'      => $this->tables,
            ];
            $this->txStatements = [];
        }
        $this->txDepth++;
    }

    public function commit() {
        if ( $this->txDepth === 0 ) {
            return; // autocommit semantics: direct writes are already final
        }
        $this->txDepth--;
        if ( $this->txDepth > 0 ) {
            return;
        }

        /* Interleave: the armed concurrent winner WINS the unique race;
         * our transaction's writes are discarded and the winner's row
         * (mirrored candidate, external uid) SURVIVES the rollback with
         * its consumed sequence. */
        if ( $this->interleaveArmedUid !== null ) {
            $uid = $this->interleaveArmedUid;
            $this->interleaveArmedUid = null;
            $this->externalizeArmedCandidate( $uid );
            $this->restoreSnapshot();
            throw new FinancialClaimConflictException( 'simulated concurrent journal entry conflict', null, 1062 );
        }

        $fired = $this->consumeCommitFailurePlan();

        if ( ! $fired ) {
            $this->snapshotState = null; // writes are final
            $this->txStatements  = [];
        }
    }

    public function rollBack() {
        if ( $this->txDepth === 0 ) {
            return;
        }
        $this->txDepth = 0;
        $this->txStatements = [];
        $this->interleaveArmedUid = null;
        $this->restoreSnapshot();
    }

    /**
     * A rolled-back transaction never consumed a sequence or a claim:
     * restore the pre-transaction snapshot, then re-apply EXTERNAL rows
     * (other processes' committed state is unaffected by our rollback).
     * An external Journal winner ALSO consumed a Journal sequence → the
     * overlay raises the Journal scope counter floor so the next local
     * allocation cannot collide on uq_sequence.
     */
    private function restoreSnapshot() {
        if ( $this->snapshotState === null ) {
            return;
        }
        $this->idempotency = $this->snapshotState['idempotency'];
        $this->attempts    = $this->snapshotState['attempts'];
        $this->records     = $this->snapshotState['records'];
        $this->seqScopes   = $this->snapshotState['seqScopes'];
        $this->entries     = $this->snapshotState['entries'];
        $this->lines       = $this->snapshotState['lines'];
        $this->defects     = $this->snapshotState['defects'];
        $this->tables      = $this->snapshotState['tables'];
        $this->snapshotState = null;

        foreach ( $this->externalEntries as $uid => $row ) {
            $this->entries[ $uid ] = $row;
        }
        foreach ( $this->externalLines as $uid => $lineRows ) {
            $this->lines[ $uid ] = $lineRows;
        }
        if ( isset( $this->seqScopes[ 'financial_journal_entries' ] )
            && $this->externalJournalSeqMax > $this->seqScopes[ 'financial_journal_entries' ] ) {
            $this->seqScopes[ 'financial_journal_entries' ] = $this->externalJournalSeqMax;
        }
    }

    public function reconnect() {
        // Fresh connection: the session's advisory lease DIES with the
        // old connection (MySQL GET_LOCK semantics).
        $this->sessionLock = null;
    }

    public function transactionInventoryProbe() {
        return true;
    }

    public function openTransactionsCount() {
        return 0;
    }

    /* ---- exec helpers: durable guarded updates (ported shapes) ---- */

    private function execIdempotencyUpdate( $sql, array $params ) {
        if ( strpos( $sql, "SET state = 'reserved', attempt_uid = ?" ) !== false ) {
            // Atomic conditional reclaim: (uid, now, key) WHERE key AND state='free'.
            $uid = (string) $params[0];
            $key = (string) $params[2];
            if ( isset( $this->idempotency[ $key ] )
                && $this->idempotency[ $key ]['state'] === 'free'
                && $this->idempotency[ $key ]['attempt_uid'] !== $uid ) {
                $this->idempotency[ $key ] = [
                    'state'       => 'reserved',
                    'attempt_uid' => $uid,
                    'sequence'    => null,
                ];
                return 1;
            }
            return 0;
        }
        if ( strpos( $sql, "SET state = 'free', sequence = NULL" ) !== false ) {
            // Abandoned-prepared release: (now, key, uid) ownership + reserved.
            $key = (string) $params[1];
            $uid = (string) $params[2];
            if ( isset( $this->idempotency[ $key ] )
                && $this->idempotency[ $key ]['attempt_uid'] === $uid
                && $this->idempotency[ $key ]['state'] === 'reserved' ) {
                $this->idempotency[ $key ]['state']    = 'free';
                $this->idempotency[ $key ]['sequence'] = null;
                return 1;
            }
            return 0;
        }
        if ( strpos( $sql, 'SET state = ?, sequence = ?,' ) !== false ) {
            // T3 registry final: (state, sequence, now, key, uid) guarded reserved.
            $state = (string) $params[0];
            $seq   = (int) $params[1];
            $key   = (string) $params[3];
            $uid   = (string) $params[4];
            if ( isset( $this->idempotency[ $key ] )
                && $this->idempotency[ $key ]['attempt_uid'] === $uid
                && $this->idempotency[ $key ]['state'] === 'reserved' ) {
                $this->idempotency[ $key ]['state']    = $state;
                $this->idempotency[ $key ]['sequence'] = $seq;
                return 1;
            }
            return 0;
        }
        if ( strpos( $sql, 'SET state = ?, updated_at = ?' ) !== false ) {
            // Reconciliation settle: (state, now, key, uid).
            $key = (string) $params[2];
            $uid = (string) $params[3];
            if ( isset( $this->idempotency[ $key ] )
                && $this->idempotency[ $key ]['attempt_uid'] === $uid ) {
                $this->idempotency[ $key ]['state'] = (string) $params[0];
                return 1;
            }
            return 0;
        }
        throw new FinancialStorageException( 'simulator: unmodeled idempotency update', FinancialStorageException::OUTCOME_DEFINITE );
    }

    private function execAttemptsUpdate( $sql, array $params ) {
        $uid = (string) $params[ count( $params ) - 1 ];

        if ( strpos( $sql, "SET state = 'executing'" ) !== false ) {
            // (lease_until, updated_at, history_json, uid) guarded on prepared.
            if ( isset( $this->attempts[ $uid ] ) && $this->attempts[ $uid ]['state'] === 'prepared' ) {
                $this->attempts[ $uid ]['state']        = 'executing';
                $this->attempts[ $uid ]['lease_until']  = (int) $params[0];
                $this->attempts[ $uid ]['updated_at']   = (int) $params[1];
                $this->attempts[ $uid ]['history_json'] = (string) $params[2];
                return 1;
            }
            return 0;
        }

        if ( strpos( $sql, 'SET outcome_json = ?' ) !== false ) {
            // (outcome_json, updated_at, uid) guarded on executing.
            if ( isset( $this->attempts[ $uid ] ) && $this->attempts[ $uid ]['state'] === 'executing' ) {
                $this->attempts[ $uid ]['outcome_json'] = (string) $params[0];
                $this->attempts[ $uid ]['updated_at']   = (int) $params[1];
                return 1;
            }
            return 0;
        }

        if ( strpos( $sql, "AND state = 'prepared'" ) !== false ) {
            // closeAbandonedPreparedAttempt attempt-final: (state, now, history, uid).
            $state = (string) $params[0];
            if ( isset( $this->attempts[ $uid ] ) && $this->attempts[ $uid ]['state'] === 'prepared' ) {
                $this->attempts[ $uid ]['state']        = $state;
                $this->attempts[ $uid ]['updated_at']   = (int) $params[1];
                $this->attempts[ $uid ]['history_json'] = (string) $params[2];
                return 1;
            }
            return 0;
        }

        if ( strpos( $sql, 'SET state = ?, updated_at = ?, history_json = ?' ) !== false ) {
            // T3 attempt final + unresolved marking: (state, now, history, uid).
            $state = (string) $params[0];
            if ( isset( $this->attempts[ $uid ] ) && $this->attempts[ $uid ]['state'] === 'executing' ) {
                $this->attempts[ $uid ]['state']        = $state;
                $this->attempts[ $uid ]['updated_at']   = (int) $params[1];
                $this->attempts[ $uid ]['history_json'] = (string) $params[2];
                return 1;
            }
            return 0;
        }

        if ( strpos( $sql, 'SET state = ?, updated_at = ?' ) !== false
            && strpos( $sql, 'history_json' ) === false ) {
            // Reconciliation settle: (state, now, uid); ownership checked upstream.
            if ( isset( $this->attempts[ $uid ] ) ) {
                $this->attempts[ $uid ]['state']      = (string) $params[0];
                $this->attempts[ $uid ]['updated_at'] = (int) $params[1];
                return 1;
            }
            return 0;
        }

        throw new FinancialStorageException( 'simulator: unmodeled attempts update', FinancialStorageException::OUTCOME_DEFINITE );
    }

    private function execDefectsUpdate( $sql, array $params ) {
        if ( strpos( $sql, "SET defect_code = ?" ) !== false ) {
            // Refresh + reopen: (code, now, detail, uid); row must exist.
            $uid = (string) $params[3];
            if ( ! isset( $this->defects[ $uid ] ) ) {
                return 0;
            }
            $this->defects[ $uid ]['defect_code']     = (string) $params[0];
            $this->defects[ $uid ]['status']          = 'open';
            $this->defects[ $uid ]['retry_count']     = (int) $this->defects[ $uid ]['retry_count'] + 1;
            $this->defects[ $uid ]['last_attempt_at'] = (int) $params[1];
            $this->defects[ $uid ]['detail']          = $params[2] !== null ? (string) $params[2] : null;
            $this->defects[ $uid ]['cleared_at']      = null;

            return 1;
        }

        if ( strpos( $sql, "SET status = 'cleared'" ) !== false ) {
            // Atomic open-defect clear: (now, uid) WHERE status='open'.
            $uid = (string) $params[1];
            if ( isset( $this->defects[ $uid ] ) && $this->defects[ $uid ]['status'] === 'open' ) {
                $this->defects[ $uid ]['status']     = 'cleared';
                $this->defects[ $uid ]['cleared_at'] = (int) $params[0];

                return 1;
            }
            return 0;
        }

        throw new FinancialStorageException( 'simulator: unmodeled defects update', FinancialStorageException::OUTCOME_DEFINITE );
    }

    /* ---- insert parsers ---- */

    private function recordFromInsertParams( array $params ) {
        if ( count( $params ) === 9 ) {
            // Keyed: (seq, op, owner, key, status, error, attempt, uid, recorded).
            return [
                'sequence'        => (int) $params[0],
                'operation_id'    => (string) $params[1],
                'owner'           => (string) $params[2],
                'idempotency_key' => (string) $params[3],
                'status'          => (string) $params[4],
                'error_code'      => (string) $params[5],
                'attempt'         => (int) $params[6],
                'attempt_uid'     => (string) $params[7],
                'recorded_at'     => (int) $params[8],
            ];
        }
        // Keyless: (seq, op, owner, status, error, attempt, uid, recorded).
        return [
            'sequence'        => (int) $params[0],
            'operation_id'    => (string) $params[1],
            'owner'           => (string) $params[2],
            'idempotency_key' => null,
            'status'          => (string) $params[3],
            'error_code'      => (string) $params[4],
            'attempt'         => (int) $params[5],
            'attempt_uid'     => (string) $params[6],
            'recorded_at'     => (int) $params[7],
        ];
    }

    /**
     * Journal entry insert. With-source shape (8 params):
     * (uid, source, seq, currency, memo, reversal, status, posted).
     * Reversal shape (7 params): (uid, seq, currency, memo, reversal,
     * status, posted) — source_attempt_uid is the literal NULL.
     */
    private function entryFromInsertParams( array $params, $ignore ) {
        if ( count( $params ) === 8 ) {
            return [
                'entry_uid'         => (string) $params[0],
                'source_attempt_uid' => (string) $params[1],
                'sequence'          => (int) $params[2],
                'currency'          => (string) $params[3],
                'memo'              => $params[4] !== null ? (string) $params[4] : null,
                'reversal_of_uid'   => $params[5] !== null ? (string) $params[5] : null,
                'status'            => (string) $params[6],
                'posted_at'         => (int) $params[7],
            ];
        }

        return [
            'entry_uid'         => (string) $params[0],
            'source_attempt_uid' => null,
            'sequence'          => (int) $params[1],
            'currency'          => (string) $params[2],
            'memo'              => $params[3] !== null ? (string) $params[3] : null,
            'reversal_of_uid'   => $params[4] !== null ? (string) $params[4] : null,
            'status'            => (string) $params[5],
            'posted_at'         => (int) $params[6],
        ];
    }

    /* ---- uniqueness cross-checks (local + external winners) ---- */

    private function sequenceTaken( $sequence, $excludeUid ) {
        $sequence = (int) $sequence;
        foreach ( $this->entries as $uid => $row ) {
            if ( $uid !== $excludeUid && (int) $row['sequence'] === $sequence ) {
                return true;
            }
        }
        foreach ( $this->externalEntries as $uid => $row ) {
            if ( $uid !== $excludeUid && (int) $row['sequence'] === $sequence ) {
                return true;
            }
        }

        return false;
    }

    private function sourceAttemptTaken( $sourceAttemptUid, $excludeUid ) {
        foreach ( $this->entries as $uid => $row ) {
            if ( $uid !== $excludeUid && $row['source_attempt_uid'] === $sourceAttemptUid ) {
                return true;
            }
        }

        return false;
    }

    private function reversalOfTaken( $reversalOfUid, $excludeUid ) {
        foreach ( $this->entries as $uid => $row ) {
            if ( $uid !== $excludeUid
                && $row['reversal_of_uid'] !== null
                && (string) $row['reversal_of_uid'] === $reversalOfUid ) {
                return true;
            }
        }

        return false;
    }

    /**
     * The interleaved concurrent worker WINS the unique race: it keeps
     * the contested sequence and its entry row — a mirror of the
     * in-flight candidate (same source/reversal identity, currency,
     * memo, status, timestamp AND lines) under its own external uid —
     * becomes EXTERNAL state that survives our rollback. The Journal
     * scope counter is raised to the consumed sequence so the next
     * local allocation cannot collide on uq_sequence.
     */
    private function externalizeArmedCandidate( $candidateUid ) {
        $candidateUid = (string) $candidateUid;
        if ( ! isset( $this->entries[ $candidateUid ] ) ) {
            return; // nothing to mirror (defensive)
        }
        $scope     = 'financial_journal_entries';
        $counter   = isset( $this->seqScopes[ $scope ] ) ? (int) $this->seqScopes[ $scope ] : 0;
        $winnerSeq = (int) $this->entries[ $candidateUid ]['sequence'];
        if ( $winnerSeq > $counter ) {
            $this->seqScopes[ $scope ] = $winnerSeq;
        }
        if ( $winnerSeq > $this->externalJournalSeqMax ) {
            $this->externalJournalSeqMax = $winnerSeq;
        }

        $winner              = $this->entries[ $candidateUid ];
        $winner['entry_uid'] = str_repeat( 'e', 32 );
        $this->entries[ $winner['entry_uid'] ]         = $winner;
        $this->externalEntries[ $winner['entry_uid'] ] = $winner;

        if ( isset( $this->lines[ $candidateUid ] ) ) {
            $mirrored = [];
            foreach ( $this->lines[ $candidateUid ] as $lineNo => $line ) {
                $mirrored[ $lineNo ]              = $line;
                $mirrored[ $lineNo ]['entry_uid'] = $winner['entry_uid'];
            }
            $this->lines[ $winner['entry_uid'] ]         = $mirrored;
            $this->externalLines[ $winner['entry_uid'] ] = $mirrored;
        }
    }

    /* ---- DECIMAL(20,6) storage rendering ---- */

    /** '1.5' → '1.500000'; '10' → '10.000000' (string arithmetic only). */
    private function decimal6( $amount ) {
        $parts    = explode( '.', (string) $amount );
        $integer  = $parts[0];
        $fraction = isset( $parts[1] ) ? $parts[1] : '';
        $fraction = substr( str_pad( $fraction, 6, '0' ), 0, 6 );

        return $integer . '.' . $fraction;
    }

    /* ---- plan consumption ---- */

    /** @var string mode of the last consumed query plan */
    private $lastQueryPlanMode = 'definite';

    private function consumeQueryPlan( $sql ) {
        foreach ( $this->plans as $index => $plan ) {
            if ( $plan['stage'] !== 'query'
                || ( $plan['mode'] !== 'ambiguous' && $plan['mode'] !== 'definite' ) ) {
                continue;
            }
            if ( $plan['match'] !== '' && strpos( $sql, $plan['match'] ) === false ) {
                continue;
            }
            unset( $this->plans[ $index ] );
            $this->lastQueryPlanMode = $plan['mode'];

            return true;
        }
        return false;
    }

    private function consumeInjectedExecFailure( $sql ) {
        foreach ( $this->plans as $index => $plan ) {
            if ( $plan['stage'] !== 'exec' || $plan['mode'] !== 'definite' ) {
                continue;
            }
            if ( $plan['match'] !== '' && strpos( $sql, $plan['match'] ) === false ) {
                continue;
            }
            unset( $this->plans[ $index ] );
            return true;
        }
        return false;
    }

    private function consumeInterleave() {
        foreach ( $this->plans as $index => $plan ) {
            if ( $plan['stage'] !== 'interleave' || $plan['mode'] !== 'external_winner' ) {
                continue;
            }
            unset( $this->plans[ $index ] );
            return true;
        }
        return false;
    }

    /**
     * Consume a remaining commit-boundary plan whose match hits any
     * statement executed inside the closing transaction.
     *
     * @return bool True when a plan fired (and the exception was thrown).
     */
    private function consumeCommitFailurePlan() {
        foreach ( $this->plans as $index => $plan ) {
            if ( $plan['stage'] !== 'commit'
                || ( $plan['mode'] !== 'ambiguous' && $plan['mode'] !== 'ambiguous_applied' ) ) {
                continue;
            }
            if ( $plan['match'] !== '' ) {
                $hit = false;
                foreach ( $this->txStatements as $statement ) {
                    if ( strpos( $statement, $plan['match'] ) !== false ) {
                        $hit = true;
                        break;
                    }
                }
                if ( ! $hit ) {
                    continue;
                }
            }
            unset( $this->plans[ $index ] );
            if ( $plan['mode'] === 'ambiguous_applied' ) {
                $this->snapshotState = null; // commit WAS processed — writes stay
                throw new FinancialStorageException( 'simulated lost commit response (applied)', FinancialStorageException::OUTCOME_AMBIGUOUS );
            }
            $this->restoreSnapshot(); // unapplied — rollback semantics (externals re-applied)
            throw new FinancialStorageException( 'simulated lost commit response (unapplied)', FinancialStorageException::OUTCOME_AMBIGUOUS );
        }
        return false;
    }

    /* ---- shared helpers ---- */

    /** Parse the sequence scope from a statement: `scope_key = 'x'`
     * (SELECT/UPDATE), the installer's `VALUES ( 'x', ...` literal, or
     * a parameterized `( scope_key ) VALUES ( ? )` seed. */
    private function scopeOf( $sql, array $params = array() ) {
        $sql = (string) $sql;
        if ( preg_match( "/scope_key\s*=\s*'([a-z_]+)'/", $sql, $m ) === 1 ) {
            return (string) $m[1];
        }
        if ( preg_match( "/VALUES\s*\(\s*'([a-z_]+)'/", $sql, $m ) === 1 ) {
            return (string) $m[1];
        }
        if ( isset( $params[0] ) && is_string( $params[0] ) && preg_match( '/^[a-z_]+$/', $params[0] ) === 1 ) {
            return (string) $params[0];
        }

        return null;
    }

    private function signature( $sql ) {
        return substr( preg_replace( '/\s+/', ' ', trim( $sql ) ), 0, 80 );
    }

    private function sortByFirstSeen( $a, $b ) {
        return (int) $a['first_seen_at'] - (int) $b['first_seen_at'];
    }

    private function sortByAttemptOrdinal( $a, $b ) {
        return (int) $a['attempt'] - (int) $b['attempt'];
    }

    private function sortByRecordSequence( $a, $b ) {
        return (int) $a['sequence'] - (int) $b['sequence'];
    }
}

/* ==========================================================================
 * Handler double: records every invocation with its correlated uid.
 * ======================================================================== */

class JrnHandler {

    /** @var int */
    public $calls = 0;

    /** @var array<int,string|null> attemptUid correlation per call */
    public $uids = [];

    /** @var string|null throwable class to simulate a handler failure */
    public $throwClass = null;

    /** @var array<string,scalar|null> returned data map */
    public $payload = [ 'echo' => 'payload' ];

    public function execute( $request, $attemptUid = null ) {
        $this->calls++;
        $this->uids[] = is_string( $attemptUid ) ? $attemptUid : null;
        if ( $this->throwClass !== null ) {
            $class = $this->throwClass;
            throw new $class( 'handler boom' );
        }

        return $this->payload;
    }
}

/* ==========================================================================
 * The P7.1-B suite.
 *   CONTRACT SIMULATION ONLY: JrnFakeDb models the documented SQL surface.
 *   NOT a real-MySQL proof.
 * ======================================================================== */

class FinancialJournalSuite {

    private $pass = 0;
    private $fail = 0;
    private $failures = [];

    /* ------------------------------------------------------------------
     * Harness.
     * --------------------------------------------------------------- */

    private function clockFn( $base = 1700000000 ) {
        return function () use ( $base ) {
            static $n = 0;
            ++$n;

            return $base + $n;
        };
    }

    private function db() {
        return new JrnFakeDb();
    }

    private function durable( JrnFakeDb $db ) {
        return new FinancialDurableLedger( $db, $this->clockFn(), 0 );
    }

    private function journal( JrnFakeDb $db ) {
        return new FinancialJournalLedger( $db, $this->clockFn(), 0 );
    }

    private function installer( JrnFakeDb $db ) {
        return new FinancialSchemaInstaller(
            $db,
            'SMA\Tests\Unit\jrn_get_option',
            'SMA\Tests\Unit\jrn_update_option',
            'SMA\Tests\Unit\jrn_add_option'
        );
    }

    /**
     * Durable-mode engine with one registered operation 'core.op.test'
     * (owner 'core', capability 'fin_do'), the P7.1-A ledger and the
     * P7.1-B Journal engine wired (settle 0; no sleeps).
     *
     * @param JrnFakeDb    $db
     * @param JrnHandler   $handler
     * @param callable|null $mapper Pure Journal mapper (null = none).
     * @return array{0:FinancialEngine,1:JrnHandler}
     */
    private function engine( JrnFakeDb $db, JrnHandler $handler = null, $mapper = null ) {
        // Durable-mode engine tests need the v2 schema (idempotency,
        // attempts, records, BOTH sequence scopes) — install it here.
        $this->installer( $db )->install();
        $handler  = $handler !== null ? $handler : new JrnHandler();
        $registry = new FinancialOperationRegistry();
        $engine   = new FinancialEngine(
            new JrnAuthorizer(),
            null,
            null,
            $registry,
            $this->clockFn(),
            $this->durable( $db ),
            $this->journal( $db )
        );
        $registry->openClaim( 'core' );
        $registry->add(
            new FinancialOperation(
                'core.op.test',
                'fin_do',
                [ $handler, 'execute' ],
                null,
                null,
                FinancialOperation::CLASS_EXTERNAL,
                $mapper
            )
        );
        $registry->closeClaim();

        return [ $engine, $handler ];
    }

    private function request( $key = 'k-payload', $userId = 7, array $caps = [ 'fin_do' => true ], array $ctx = [] ) {
        return new FinancialOperationRequest( new JrnIdentity( $userId, $caps ), $ctx, $key );
    }

    private function uid32( $char = 'a' ) {
        return str_repeat( $char, 32 );
    }

    private function uid() {
        return bin2hex( random_bytes( 16 ) );
    }

    /* ------------------------------------------------------------------
     * Journal shapes.
     * --------------------------------------------------------------- */

    /** Approved mapper-output spec (IRR; balanced 1.00 / 1.00). */
    private function spec( array $overrides = [] ) {
        return array_merge(
            [
                'currency' => 'IRR',
                'memo'     => 'unit memo',
                'lines'    => [
                    [ 'account' => 'platform_cash', 'direction' => 'debit', 'amount' => '1.00' ],
                    [ 'account' => 'beneficiary_payable', 'direction' => 'credit', 'amount' => '1.00', 'subledger_type' => 'vendor', 'beneficiary_ref' => 'vendor-7' ],
                ],
            ],
            $overrides
        );
    }

    /** Pure mapper returning a FIXED spec (capturing its context map). */
    private function mapperFor( $spec, array &$contextOut = null ) {
        return function ( $context, $data ) use ( $spec, &$contextOut ) {
            $contextOut = $context;

            return is_string( $spec ) && $spec === 'null' ? null : $spec;
        };
    }

    /** Pure mapper that always throws (deterministic failure). */
    private function throwingMapper( $class = 'RuntimeException' ) {
        return function ( $context, $data ) use ( $class ) {
            throw new $class( 'mapper boom' );
        };
    }

    /** Recovery mapper-provider: known ids get the mapper, others don't. */
    private function providerFor( $mapper, array $knownIds = [ 'core.op.test' ] ) {
        return function ( $operationId ) use ( $mapper, $knownIds ) {
            if ( in_array( (string) $operationId, $knownIds, true ) ) {
                return [ 'known' => true, 'mapper' => $mapper ];
            }

            return [ 'known' => false, 'mapper' => null ];
        };
    }

    /**
     * One committed durable record through the P7.1-A T-contracts ONLY
     * (no handler involved anywhere).
     *
     * @param JrnFakeDb $db
     * @param string    $uid   32-hex attempt identity.
     * @param string    $key   Idempotency key ('' = keyless).
     * @param array|null $data Captured outcome data (null = skip capture).
     * @return FinancialRecord
     */
    private function committedRecord( JrnFakeDb $db, $uid, $key, array $data = null ) {
        $ledger = $this->durable( $db );
        $ledger->claimAndCreateAttempt( $uid, 'core.op.test', 'core', $key !== '' ? $key : null, 1, [], 100 );
        $ledger->beginExecution( $uid, 100 );
        if ( $data !== null ) {
            $ledger->captureOutcome( $uid, $data, 110 );
        }

        return $ledger->finalizeAttempt(
            $uid,
            [
                'status'         => 'committed',
                'errorCode'      => '',
                'operationId'    => 'core.op.test',
                'owner'          => 'core',
                'idempotencyKey' => $key !== '' ? $key : null,
                'attempt'        => 1,
                'registryState'  => 'consumed_committed',
                'attemptState'   => 'committed',
            ],
            120
        );
    }

    /**
     * Recovery engine with a per-test options store (cursor, last_run).
     *
     * @param JrnFakeDb    $db
     * @param callable|null $provider fn(opId): array{known,mapper}
     * @param array         $options  REFERENCE — survives across passes.
     * @return FinancialJournalRecovery
     */
    private function recovery( JrnFakeDb $db, $provider, array &$options ) {
        return new FinancialJournalRecovery(
            $db,
            $this->journal( $db ),
            $provider,
            function ( $name, $default = false ) use ( &$options ) {
                return isset( $options[ $name ] ) ? $options[ $name ] : $default;
            },
            function ( $name, $value ) use ( &$options ) {
                $options[ $name ] = $value;
                return true;
            },
            $this->clockFn()
        );
    }

    /* ------------------------------------------------------------------
     * Assertions.
     * --------------------------------------------------------------- */

    private function assert( $name, $condition ) {
        if ( $condition ) {
            $this->pass++;
            printf( "  [PASS] %s\n", $name );

            return;
        }
        $this->fail++;
        $this->failures[] = $name;
        printf( "  [FAIL] %s\n", $name );
    }

    private function assertSameValue( $name, $expected, $actual ) {
        $ok = $expected === $actual || (string) $expected === (string) $actual;
        if ( ! $ok ) {
            printf( "         expected %s got %s\n", var_export( $expected, true ), var_export( $actual, true ) );
        }
        $this->assert( $name, $ok );
    }

    private function assertHexUid( $name, $uid ) {
        $this->assert( $name, is_string( $uid ) && preg_match( '/^[a-f0-9]{32}$/', $uid ) === 1 );
    }

    /**
     * Expect exactly one throwable of $class from $fn; return it (null
     * when nothing/anything else was thrown — already reported as FAIL).
     */
    private function assertThrows( $name, $class, $fn ) {
        $threw = null;
        try {
            $fn();
        } catch ( \Throwable $e ) {
            $threw = $e;
        }
        $ok = $threw !== null && $threw instanceof $class;
        if ( $threw === null ) {
            printf( "         expected %s — nothing thrown\n", $class );
        } elseif ( ! $ok ) {
            printf( "         expected %s got %s\n", $class, get_class( $threw ) );
        }
        $this->assert( $name, $ok );

        return $ok ? $threw : null;
    }

    /* ==================================================================
     * Tests — schema v2 (split gates, additive upgrade, fail-closed).
     * ============================================================== */

    /** Fresh install: 7 tables, marker '2', BOTH sequence scopes seeded
     * at 0 (the Journal owns 'financial_journal_entries' exclusively). */
    public function t01_fresh_install_v2_split_marker() {
        jrn_reset_options();
        $db        = $this->db();
        $installer = $this->installer( $db );
        $this->assertSameValue( 't01 fresh marker empty', '', $installer->installedMarker() );
        $this->assertSameValue( 't01 not installed', false, $installer->isInstalled() );
        $this->assertSameValue( 't01 install ok', true, $installer->install() );
        $this->assertSameValue( 't01 marker v2', '2', $installer->installedMarker() );
        $this->assertSameValue( 't01 isInstalled', true, $installer->isInstalled() );

        foreach ( [
            'wp_sma_financial_idempotency',
            'wp_sma_financial_attempts',
            'wp_sma_financial_records',
            'wp_sma_financial_sequence',
            'wp_sma_financial_journal_entries',
            'wp_sma_financial_journal_lines',
            'wp_sma_financial_journal_defects',
        ] as $table ) {
            $this->assertSameValue( "t01 table {$table}", true, $db->hasTable( $table ) );
        }

        $this->assertSameValue( 't01 records scope seeded 0', 0, $db->seqOf( 'financial_records' ) );
        $this->assertSameValue( 't01 journal scope seeded 0', 0, $db->seqOf( 'financial_journal_entries' ) );

        // Idempotent re-install: same marker, counters untouched.
        $this->assertSameValue( 't01 reinstall ok', true, $installer->install() );
        $this->assertSameValue( 't01 reinstall marker', '2', $installer->installedMarker() );
        $this->assertSameValue( 't01 reinstall counters', 0, $db->seqOf( 'financial_records' ) );
    }

    /** v1→v2 upgrade is ADDITIVE: durable history (marker '1', counter at
     * 5) survives byte-for-byte; only the journal layer is added. */
    public function t02_v1_to_v2_upgrade_preserves_durable_history() {
        jrn_reset_options();
        $db        = $this->db();
        $installer = $this->installer( $db );
        $installer->install(); // establish a v2-shaped site first...

        // ...then rewind it to an exact v1 state.
        jrn_update_option( FinancialSchemaInstaller::VERSION_OPTION, '1' );
        $journalTables = [
            JrnFakeDb::PREFIX . 'sma_financial_journal_entries',
            JrnFakeDb::PREFIX . 'sma_financial_journal_lines',
            JrnFakeDb::PREFIX . 'sma_financial_journal_defects',
        ];
        foreach ( $journalTables as $table ) {
            $db->dropTable( $table );
        }
        $db->dropSequenceScope( 'financial_journal_entries' );
        for ( $i = 0; $i < 5; $i++ ) {
            $db->exec(
                'UPDATE ' . JrnFakeDb::PREFIX . 'sma_financial_sequence'
                . " SET last_sequence = last_sequence + 1 WHERE scope_key = 'financial_records'",
                []
            );
        }

        $this->assertSameValue( 't02 pre marker v1', '1', $installer->installedMarker() );
        $this->assertSameValue( 't02 pre counter 5', 5, $db->seqOf( 'financial_records' ) );

        $this->assertSameValue( 't02 upgrade ok', true, $installer->install() );
        $this->assertSameValue( 't02 marker v2', '2', $installer->installedMarker() );
        $this->assertSameValue( 't02 durable counter preserved', 5, $db->seqOf( 'financial_records' ) );
        $this->assertSameValue( 't02 journal counter fresh 0', 0, $db->seqOf( 'financial_journal_entries' ) );
        foreach ( $journalTables as $table ) {
            $this->assertSameValue( "t02 journal table {$table} recreated", true, $db->hasTable( $table ) );
        }
        $this->assertSameValue( 't02 durable tables intact', true, $db->hasTable( JrnFakeDb::PREFIX . 'sma_financial_records' ) );
    }

    /** Fail-closed Journal DDL: a journal table creation failure leaves
     * the marker UNTOUCHED — the v1 gate (ledger only) stays engaged. */
    public function t03_fail_closed_journal_ddl_keeps_v1_gate() {
        jrn_reset_options();
        $db        = $this->db();
        $installer = $this->installer( $db );
        $db->plan( 'exec', 'CREATE TABLE IF NOT EXISTS ' . JrnFakeDb::PREFIX . 'sma_financial_journal_lines', 'definite' );

        $this->assertSameValue( 't03 install fails', false, $installer->install() );
        $this->assertSameValue( 't03 marker untouched (empty)', '', $installer->installedMarker() );
        $this->assertSameValue( 't03 not installed', false, $installer->isInstalled() );
        $this->assertSameValue( 't03 entries table created before failure', true, $db->hasTable( JrnFakeDb::PREFIX . 'sma_financial_journal_entries' ) );
        $this->assertSameValue( 't03 lines table absent', false, $db->hasTable( JrnFakeDb::PREFIX . 'sma_financial_journal_lines' ) );
    }

    /** Fail-closed fresh DDL and fail-closed journal scope seed: no
     * marker is EVER written on a partial statement-clean failure. */
    public function t04_fail_closed_fresh_ddl_and_journal_seed() {
        // (a) a durable DDL failure on a fresh site.
        jrn_reset_options();
        $db        = $this->db();
        $installer = $this->installer( $db );
        $db->plan( 'exec', 'CREATE TABLE IF NOT EXISTS ' . JrnFakeDb::PREFIX . 'sma_financial_idempotency', 'definite' );
        $this->assertSameValue( 't04a install fails', false, $installer->install() );
        $this->assertSameValue( 't04a marker stays empty', '', $installer->installedMarker() );

        // (b) the JOURNAL scope seed fails on an otherwise-clean install.
        jrn_reset_options();
        $db        = $this->db();
        $installer = $this->installer( $db );
        $db->plan( 'exec', "VALUES ( 'financial_journal_entries'", 'definite' );
        $this->assertSameValue( 't04b install fails', false, $installer->install() );
        $this->assertSameValue( 't04b marker stays empty', '', $installer->installedMarker() );
        $this->assertSameValue( 't04b records scope seeded', 0, $db->seqOf( 'financial_records' ) );
        $this->assertSameValue( 't04b journal scope absent', -1, $db->seqOf( 'financial_journal_entries' ) );
        $this->assertSameValue( 't04b durable tables exist', true, $db->hasTable( JrnFakeDb::PREFIX . 'sma_financial_records' ) );
    }

    /** Split verification gates: journal storage verification is
     * INDEPENDENT of the durable ledger verification. */
    public function t05_verify_journal_storage_split_gates() {
        jrn_reset_options();
        $db        = $this->db();
        $installer = $this->installer( $db );
        $installer->install();
        $journal = $this->journal( $db );
        $durable = $this->durable( $db );

        $ok = true;
        try {
            $journal->verifyJournalStorage();
            $durable->verifyStorage();
        } catch ( \Throwable $e ) {
            $ok = false;
        }
        $this->assert( 't05 both gates pass on a complete schema', $ok );

        // Missing journal table: journal gate fails, ledger gate passes.
        $db->dropTable( JrnFakeDb::PREFIX . 'sma_financial_journal_lines' );
        $threw = $this->assertThrows(
            't05 journal gate fails on missing lines table',
            'SMA\Core\Financial\Durable\FinancialStorageException',
            function () use ( $journal ) {
                $journal->verifyJournalStorage();
            }
        );
        $this->assertSameValue( 't05 missing-table outcome DEFINITE', 'definite', $threw !== null ? $threw->outcome() : null );
        $ledgerOk = true;
        try {
            $durable->verifyStorage();
        } catch ( \Throwable $e ) {
            $ledgerOk = false;
        }
        $this->assert( 't05 ledger gate INDEPENDENT (still passes)', $ledgerOk );

        // Missing journal scope counter row: journal gate fails.
        $db->dropSequenceScope( 'financial_journal_entries' );
        $this->assertThrows(
            't05 journal gate fails on missing scope counter',
            'SMA\Core\Financial\Durable\FinancialStorageException',
            function () use ( $journal ) {
                $journal->verifyJournalStorage();
            }
        );
        $ledgerOk = true;
        try {
            $durable->verifyStorage();
        } catch ( \Throwable $e ) {
            $ledgerOk = false;
        }
        $this->assert( 't05 ledger gate still passes with journal counter gone', $ledgerOk );
    }

    /* ==================================================================
     * Tests — chart of accounts, currency authority, VO contracts.
     * ============================================================== */

    /** The Chart of Accounts is CLOSED: exactly the eight approved
     * codes; only beneficiary_payable carries a beneficiary subledger. */
    public function t06_chart_of_accounts_closed_set() {
        $this->assertSameValue( 't06 eight accounts', 8, count( FinancialChartOfAccounts::codes() ) );
        foreach ( [
            'platform_cash',
            'platform_clearing',
            'platform_commission_revenue',
            'platform_commission_expense',
            'beneficiary_payable',
            'unallocated_funds',
            'refund_clearing',
            'financial_adjustment',
        ] as $code ) {
            $this->assertSameValue( "t06 code {$code} exists", true, FinancialChartOfAccounts::exists( $code ) );
        }
        $this->assertSameValue( 't06 unknown code absent', false, FinancialChartOfAccounts::exists( 'platform_slush' ) );
        $this->assertSameValue( 't06 beneficiary_payable subledger-capable', true, FinancialChartOfAccounts::allowsBeneficiarySubledger( 'beneficiary_payable' ) );
        $this->assertSameValue( 't06 platform_cash not subledger-capable', false, FinancialChartOfAccounts::allowsBeneficiarySubledger( 'platform_cash' ) );
        $this->assertSameValue( 't06 platform_commission_revenue normal credit', 'credit', FinancialChartOfAccounts::normalSide( 'platform_commission_revenue' ) );
        $this->assertSameValue( 't06 platform_cash normal debit', 'debit', FinancialChartOfAccounts::normalSide( 'platform_cash' ) );
        $this->assertSameValue( 't06 debit is a side', true, FinancialChartOfAccounts::isSide( 'debit' ) );
        $this->assertSameValue( 't06 credit is a side', true, FinancialChartOfAccounts::isSide( 'credit' ) );
        $this->assertSameValue( 't06 DR is not a side', false, FinancialChartOfAccounts::isSide( 'DR' ) );
    }

    /** Currency authority: IRR default (exponent 2), the exact owner-
     * mandated amount grammar, scale and minimum minor-unit rules. */
    public function t07_currency_authority_amount_grammar() {
        $this->assertSameValue( 't07 default currency IRR', 'IRR', FinancialCurrencies::DEFAULT_CURRENCY );
        $this->assertSameValue( 't07 IRR exponent 2', 2, FinancialCurrencies::exponent( 'IRR' ) );
        $this->assertSameValue( 't07 one minor unit IRR', '0.01', FinancialCurrencies::oneMinorUnit( 'IRR' ) );
        $this->assertSameValue( 't07 JPY exponent 0', 0, FinancialCurrencies::exponent( 'JPY' ) );
        $this->assertSameValue( 't07 BHD exponent 3', 3, FinancialCurrencies::exponent( 'BHD' ) );
        $this->assertSameValue( 't07 inactive code rejected', false, FinancialCurrencies::isActive( 'AAA' ) );
        $this->assertSameValue( 't07 lowercase canonicalized', true, FinancialCurrencies::isActive( 'irr' ) );

        // Canonical positive grammar (storage scale 10^-6 granularity).
        $this->assertSameValue( 't07 zero rejected', false, FinancialCurrencies::amountIsCanonicalPositive( '0' ) );
        $this->assertSameValue( 't07 one unit accepted', true, FinancialCurrencies::amountIsCanonicalPositive( '1' ) );
        $this->assertSameValue( 't07 smallest storage unit accepted', true, FinancialCurrencies::amountIsCanonicalPositive( '0.000001' ) );
        $this->assertSameValue( 't07 below storage unit rejected', false, FinancialCurrencies::amountIsCanonicalPositive( '0.0000001' ) );
        foreach ( [ '01', '1.', '.5', '1,5', '-1', ' 1', '1 ', '+1', '1.2.3', 'e5', '0x1', '', '1e3' ] as $bad ) {
            $this->assertSameValue( "t07 grammar rejects '{$bad}'", false, FinancialCurrencies::amountIsCanonicalPositive( $bad ) );
        }
        $this->assertSameValue( 't07 14 integer digits accepted', true, FinancialCurrencies::amountIsCanonicalPositive( '99999999999999' ) );
        $this->assertSameValue( 't07 15 integer digits rejected', false, FinancialCurrencies::amountIsCanonicalPositive( '999999999999999' ) );
        $this->assertSameValue( 't07 max scale accepted', true, FinancialCurrencies::amountIsCanonicalPositive( '12345678901234.999999' ) );

        // Currency-specific validation.
        $this->assertSameValue( 't07 IRR 1.00 valid', true, FinancialCurrencies::validateAmount( 'IRR', '1.00' ) );
        $this->assertSameValue( 't07 IRR scale 3 invalid', false, FinancialCurrencies::validateAmount( 'IRR', '1.000' ) );
        $this->assertSameValue( 't07 IRR minimum minor unit', true, FinancialCurrencies::validateAmount( 'IRR', '0.01' ) );
        $this->assertSameValue( 't07 IRR below minimum', false, FinancialCurrencies::validateAmount( 'IRR', '0.001' ) );
        $this->assertSameValue( 't07 IRR zero invalid', false, FinancialCurrencies::validateAmount( 'IRR', '0.00' ) );
        $this->assertSameValue( 't07 BHD mill unit valid', true, FinancialCurrencies::validateAmount( 'BHD', '1.001' ) );
        $this->assertSameValue( 't07 BHD scale 4 invalid', false, FinancialCurrencies::validateAmount( 'BHD', '1.0001' ) );
        $this->assertSameValue( 't07 JPY whole unit valid', true, FinancialCurrencies::validateAmount( 'JPY', '1' ) );
        $this->assertSameValue( 't07 JPY fraction invalid', false, FinancialCurrencies::validateAmount( 'JPY', '0.1' ) );
        $this->assertSameValue( 't07 inactive currency invalid', false, FinancialCurrencies::validateAmount( 'AAA', '1' ) );

        // No-float exactness: minor-unit round trip.
        $this->assertSameValue( 't07 minor units 1500', '1500', FinancialCurrencies::amountMinorUnits( 'IRR', '15.00' ) );
        $this->assertSameValue( 't07 canonical from minor units', '0.05', FinancialCurrencies::minorUnitsToCanonical( '5', 2 ) );
        $this->assertSameValue( 't07 exact string addition', '2000', FinancialCurrencies::addIntegerStrings( '999', '1001' ) );
    }

    /** Line VO: closed account set, direction, exact positive amounts,
     * four approved subledger types and the ASCII beneficiary contract. */
    public function t08_line_value_object_contract() {
        $line = new FinancialJournalLine( 'platform_cash', 'debit', '1.00' );
        $this->assertSameValue( 't08 account carried', 'platform_cash', $line->accountCode() );
        $this->assertSameValue( 't08 direction carried', 'debit', $line->direction() );
        $this->assertSameValue( 't08 amount exact string', '1.00', $line->amount() );
        $this->assertSameValue( 't08 no subledger', null, $line->subledgerType() );
        $this->assertSameValue( 't08 no ref', null, $line->beneficiaryRef() );

        $sub = new FinancialJournalLine( 'beneficiary_payable', 'credit', '0.01', 'vendor', 'Vendor-007' );
        $this->assertSameValue( 't08 subledger carried', 'vendor', $sub->subledgerType() );
        $this->assertSameValue( 't08 ref BYTE-EXACT (case preserved)', 'Vendor-007', $sub->beneficiaryRef() );

        $this->assertSameValue( 't08 four approved types', 4, count( FinancialJournalLine::subledgerTypes() ) );

        // Rejections.
        $this->assertThrows( 't08 unknown account', 'InvalidArgumentException', function () {
            new FinancialJournalLine( 'platform_slush', 'debit', '1.00' );
        } );
        $this->assertThrows( 't08 bad direction', 'InvalidArgumentException', function () {
            new FinancialJournalLine( 'platform_cash', 'DR', '1.00' );
        } );
        $this->assertThrows( 't08 zero amount', 'InvalidArgumentException', function () {
            new FinancialJournalLine( 'platform_cash', 'debit', '0' );
        } );
        $this->assertThrows( 't08 bad grammar amount', 'InvalidArgumentException', function () {
            new FinancialJournalLine( 'platform_cash', 'debit', '1.5.0' );
        } );
        $this->assertThrows( 't08 subledger on non-subledger account', 'InvalidArgumentException', function () {
            new FinancialJournalLine( 'platform_cash', 'debit', '1.00', 'vendor' );
        } );
        $this->assertThrows( 't08 unknown subledger type', 'InvalidArgumentException', function () {
            new FinancialJournalLine( 'beneficiary_payable', 'credit', '1.00', 'partner' );
        } );
        $this->assertThrows( 't08 ref without subledger type', 'InvalidArgumentException', function () {
            new FinancialJournalLine( 'beneficiary_payable', 'credit', '1.00', null, 'vendor-7' );
        } );
        $this->assertThrows( 't08 non-ASCII ref rejected', 'InvalidArgumentException', function () {
            new FinancialJournalLine( 'beneficiary_payable', 'credit', '1.00', 'vendor', 'vendör' );
        } );
        $this->assertThrows( 't08 ref with space rejected', 'InvalidArgumentException', function () {
            new FinancialJournalLine( 'beneficiary_payable', 'credit', '1.00', 'vendor', 'vendor 7' );
        } );
        $this->assertThrows( 't08 empty ref rejected', 'InvalidArgumentException', function () {
            new FinancialJournalLine( 'beneficiary_payable', 'credit', '1.00', 'vendor', '' );
        } );
        $this->assertThrows( 't08 ref over 64 bytes rejected', 'InvalidArgumentException', function () {
            new FinancialJournalLine( 'beneficiary_payable', 'credit', '1.00', 'vendor', str_repeat( 'a', 65 ) );
        } );
        $ok = new FinancialJournalLine( 'beneficiary_payable', 'credit', '1.00', 'vendor', str_repeat( 'a', 64 ) );
        $this->assertSameValue( 't08 64-byte ref accepted', 64, strlen( (string) $ok->beneficiaryRef() ) );
    }

    /** Entry VO: 2..64 lines, whole-entry currency, memo cap, byte-exact
     * balance at the currency scale, reversal entries carry no source. */
    public function t09_entry_value_object_contract() {
        $uid   = $this->uid32( '1' );
        $lines = [
            new FinancialJournalLine( 'platform_cash', 'debit', '1.50' ),
            new FinancialJournalLine( 'beneficiary_payable', 'credit', '1.00', 'vendor', 'v-1' ),
            new FinancialJournalLine( 'beneficiary_payable', 'credit', '0.50', 'vendor', 'v-2' ),
        ];
        $entry = new FinancialJournalEntry( $uid, $this->uid32( 'a' ), 'irr', 'memo', $lines );
        $this->assertSameValue( 't09 currency canonicalized', 'IRR', $entry->currency() );
        $this->assertSameValue( 't09 three lines', 3, $entry->lineCount() );
        $this->assertSameValue( 't09 debit total canonical', '1.50', $entry->debitTotal() );
        $this->assertSameValue( 't09 credit total canonical', '1.50', $entry->creditTotal() );

        // Reversal shape: null source attempt.
        $reversal = new FinancialJournalEntry( $this->uid32( '2' ), null, 'IRR', null, [
            new FinancialJournalLine( 'platform_cash', 'credit', '1.50' ),
            new FinancialJournalLine( 'beneficiary_payable', 'debit', '1.50', 'vendor', 'v-1' ),
        ] );
        $this->assertSameValue( 't09 reversal has no source', null, $reversal->sourceAttemptUid() );
        $this->assertSameValue( 't09 reversal memo may be null', null, $reversal->memo() );

        // Memo boundary: exactly 190 chars ok, 191 rejected.
        $memo190 = str_repeat( 'm', 190 );
        $entry190 = new FinancialJournalEntry( $this->uid32( '3' ), $this->uid32( 'b' ), 'IRR', $memo190, [
            new FinancialJournalLine( 'platform_cash', 'debit', '1.00' ),
            new FinancialJournalLine( 'beneficiary_payable', 'credit', '1.00', 'vendor', 'v-1' ),
        ] );
        $this->assertSameValue( 't09 memo 190 accepted', 190, strlen( (string) $entry190->memo() ) );
        $this->assertThrows( 't09 memo 191 rejected', 'InvalidArgumentException', function () use ( $uid ) {
            new FinancialJournalEntry( $uid, $this->uid32( 'b' ), 'IRR', str_repeat( 'm', 191 ), [
                new FinancialJournalLine( 'platform_cash', 'debit', '1.00' ),
                new FinancialJournalLine( 'beneficiary_payable', 'credit', '1.00', 'vendor', 'v-1' ),
            ] );
        } );
        $this->assertThrows( 't09 empty memo rejected', 'InvalidArgumentException', function () use ( $uid ) {
            new FinancialJournalEntry( $uid, $this->uid32( 'b' ), 'IRR', '', [
                new FinancialJournalLine( 'platform_cash', 'debit', '1.00' ),
                new FinancialJournalLine( 'beneficiary_payable', 'credit', '1.00', 'vendor', 'v-1' ),
            ] );
        } );

        // Line-count boundaries: build 64 / 65 balanced line sets.
        $many = [];
        for ( $i = 0; $i < 63; $i++ ) {
            $many[] = new FinancialJournalLine( 'platform_cash', 'debit', '0.01' );
        }
        $many[] = new FinancialJournalLine( 'beneficiary_payable', 'credit', '0.63', 'vendor', 'v-1' );
        $this->assertSameValue( 't09 64 lines accepted', 64, count( $many ) );
        $entry64 = new FinancialJournalEntry( $this->uid32( '4' ), $this->uid32( 'c' ), 'IRR', null, $many );
        $this->assertSameValue( 't09 64-line entry built', 64, $entry64->lineCount() );

        $tooMany = $many;
        $tooMany[] = new FinancialJournalLine( 'beneficiary_payable', 'credit', '0.01', 'vendor', 'v-2' );
        $this->assertThrows( 't09 65 lines rejected', 'InvalidArgumentException', function () use ( $tooMany ) {
            new FinancialJournalEntry( $this->uid32( '5' ), $this->uid32( 'c' ), 'IRR', null, $tooMany );
        } );
        $this->assertThrows( 't09 one line rejected', 'InvalidArgumentException', function () use ( $uid ) {
            new FinancialJournalEntry( $uid, $this->uid32( 'c' ), 'IRR', null, [
                new FinancialJournalLine( 'platform_cash', 'debit', '1.00' ),
            ] );
        } );

        // Balance, sides, currency and identity rejections.
        $this->assertThrows( 't09 unbalanced rejected', 'InvalidArgumentException', function () use ( $uid ) {
            new FinancialJournalEntry( $uid, $this->uid32( 'c' ), 'IRR', null, [
                new FinancialJournalLine( 'platform_cash', 'debit', '1.00' ),
                new FinancialJournalLine( 'beneficiary_payable', 'credit', '0.99', 'vendor', 'v-1' ),
            ] );
        } );
        $this->assertThrows( 't09 missing debit side', 'InvalidArgumentException', function () use ( $uid ) {
            new FinancialJournalEntry( $uid, $this->uid32( 'c' ), 'IRR', null, [
                new FinancialJournalLine( 'platform_cash', 'credit', '1.00' ),
                new FinancialJournalLine( 'beneficiary_payable', 'credit', '1.00', 'vendor', 'v-1' ),
            ] );
        } );
        $this->assertThrows( 't09 missing credit side', 'InvalidArgumentException', function () use ( $uid ) {
            new FinancialJournalEntry( $uid, $this->uid32( 'c' ), 'IRR', null, [
                new FinancialJournalLine( 'platform_cash', 'debit', '1.00' ),
                new FinancialJournalLine( 'beneficiary_payable', 'debit', '1.00', 'vendor', 'v-1' ),
            ] );
        } );
        $this->assertThrows( 't09 inactive currency rejected', 'InvalidArgumentException', function () use ( $uid ) {
            new FinancialJournalEntry( $uid, $this->uid32( 'c' ), 'AAA', null, [
                new FinancialJournalLine( 'platform_cash', 'debit', '1' ),
                new FinancialJournalLine( 'beneficiary_payable', 'credit', '1', 'vendor', 'v-1' ),
            ] );
        } );
        $this->assertThrows( 't09 invalid entry uid rejected', 'InvalidArgumentException', function () {
            new FinancialJournalEntry( 'NOT-HEX', $this->uid32( 'c' ), 'IRR', null, [
                new FinancialJournalLine( 'platform_cash', 'debit', '1.00' ),
                new FinancialJournalLine( 'beneficiary_payable', 'credit', '1.00', 'vendor', 'v-1' ),
            ] );
        } );
        $this->assertThrows( 't09 invalid source uid rejected', 'InvalidArgumentException', function () {
            new FinancialJournalEntry( $this->uid32( '6' ), 'xyz', 'IRR', null, [
                new FinancialJournalLine( 'platform_cash', 'debit', '1.00' ),
                new FinancialJournalLine( 'beneficiary_payable', 'credit', '1.00', 'vendor', 'v-1' ),
            ] );
        } );
        $this->assertThrows( 't09 line amount violates currency scale', 'InvalidArgumentException', function () use ( $uid ) {
            new FinancialJournalEntry( $uid, $this->uid32( 'c' ), 'IRR', null, [
                new FinancialJournalLine( 'platform_cash', 'debit', '1.001' ),
                new FinancialJournalLine( 'beneficiary_payable', 'credit', '1.001', 'vendor', 'v-1' ),
            ] );
        } );
    }

    /* ==================================================================
     * Tests — shared mapper-output authority + Journal posting.
     * ============================================================== */

    /** The shared validator builds a valid VO from well-formed mapper
     * output and rejects ANY malformed context/shape (fail-closed). */
    public function t10_mapper_validator_happy_and_identity() {
        $allowed = [ 'IRR' ];
        $entry   = FinancialJournalLedger::journalEntryFromMapperOutput( $this->uid32( 'a' ), $this->spec(), $allowed );
        $this->assertHexUid( 't10 entry uid is 32-hex', $entry->entryUid() );
        $this->assertSameValue( 't10 source attempt carried', $this->uid32( 'a' ), $entry->sourceAttemptUid() );
        $this->assertSameValue( 't10 currency canonical', 'IRR', $entry->currency() );
        $this->assertSameValue( 't10 memo carried', 'unit memo', $entry->memo() );
        $this->assertSameValue( 't10 two lines', 2, $entry->lineCount() );
        $this->assertSameValue( 't10 subledger carried', 'vendor', $entry->lines()[1]->subledgerType() );
        $this->assertSameValue( 't10 ref byte-exact', 'vendor-7', $entry->lines()[1]->beneficiaryRef() );

        // Currency code normalization: 'irr' is canonicalized upstream.
        $lower = FinancialJournalLedger::journalEntryFromMapperOutput( $this->uid32( 'b' ), $this->spec( [ 'currency' => 'irr' ] ), $allowed );
        $this->assertSameValue( 't10 lowercase currency accepted', 'IRR', $lower->currency() );

        // Identity gate: the source attempt uid must be a valid 32-hex.
        $this->assertThrows( 't10 invalid attempt uid', 'UnexpectedValueException', function () use ( $allowed ) {
            FinancialJournalLedger::journalEntryFromMapperOutput( 'nope', $this->spec(), $allowed );
        } );

        // Fresh identity per call (replay safety does not rely on it).
        $second = FinancialJournalLedger::journalEntryFromMapperOutput( $this->uid32( 'a' ), $this->spec(), $allowed );
        $this->assert( 't10 distinct uids per validation', $second->entryUid() !== $entry->entryUid() );
    }

    /** Mapper-output rejections: shape, currency authority, memo, line
     * count/shape, subledger rules and balance — NOTHING is weakened. */
    public function t11_mapper_validator_rejections() {
        $allowed = [ 'IRR' ];
        $uid     = $this->uid32( 'a' );
        $v       = [ 'SMA\Core\Financial\Durable\FinancialJournalLedger', 'journalEntryFromMapperOutput' ];

        $this->assertThrows( 't11 non-array output', 'UnexpectedValueException', function () use ( $v, $uid, $allowed ) {
            call_user_func( $v, $uid, 'nope', $allowed );
        } );
        $this->assertThrows( 't11 null output', 'UnexpectedValueException', function () use ( $v, $uid, $allowed ) {
            call_user_func( $v, $uid, null, $allowed );
        } );
        $this->assertThrows( 't11 missing currency', 'UnexpectedValueException', function () use ( $v, $uid, $allowed ) {
            call_user_func( $v, $uid, [ 'memo' => 'm', 'lines' => [] ], $allowed );
        } );
        $this->assertThrows( 't11 inactive currency', 'UnexpectedValueException', function () use ( $v, $uid, $allowed ) {
            call_user_func( $v, $uid, $this->spec( [ 'currency' => 'AAA' ] ), $allowed );
        } );
        $this->assertThrows( 't11 active-but-not-allowed currency', 'UnexpectedValueException', function () use ( $v, $uid, $allowed ) {
            call_user_func( $v, $uid, $this->spec( [ 'currency' => 'USD' ] ), $allowed );
        } );
        $this->assertThrows( 't11 empty-string memo', 'UnexpectedValueException', function () use ( $v, $uid, $allowed ) {
            call_user_func( $v, $uid, $this->spec( [ 'memo' => '' ] ), $allowed );
        } );
        $this->assertThrows( 't11 over-long memo', 'InvalidArgumentException', function () use ( $v, $uid, $allowed ) {
            call_user_func( $v, $uid, $this->spec( [ 'memo' => str_repeat( 'm', 191 ) ] ), $allowed );
        } );
        $this->assertThrows( 't11 missing lines', 'UnexpectedValueException', function () use ( $v, $uid, $allowed ) {
            call_user_func( $v, $uid, [ 'currency' => 'IRR', 'memo' => 'm' ], $allowed );
        } );
        $this->assertThrows( 't11 one line', 'UnexpectedValueException', function () use ( $v, $uid, $allowed ) {
            call_user_func( $v, $uid, $this->spec( [ 'lines' => [ $this->spec()['lines'][0] ] ] ), $allowed );
        } );
        $lines = $this->spec()['lines'];
        for ( $i = 0; $i < 63; $i++ ) {
            $lines[] = [ 'account' => 'platform_cash', 'direction' => 'debit', 'amount' => '0.01' ];
        }
        $this->assertThrows( 't11 65 lines', 'UnexpectedValueException', function () use ( $v, $uid, $allowed, $lines ) {
            call_user_func( $v, $uid, $this->spec( [ 'lines' => $lines ] ), $allowed );
        } );
        $this->assertThrows( 't11 line not an array', 'UnexpectedValueException', function () use ( $v, $uid, $allowed ) {
            call_user_func( $v, $uid, $this->spec( [ 'lines' => [ 'x', 'y' ] ] ), $allowed );
        } );
        $this->assertThrows( 't11 line missing amount', 'UnexpectedValueException', function () use ( $v, $uid, $allowed ) {
            call_user_func( $v, $uid, $this->spec( [ 'lines' => [
                [ 'account' => 'platform_cash', 'direction' => 'debit' ],
                [ 'account' => 'beneficiary_payable', 'direction' => 'credit', 'amount' => '1.00', 'subledger_type' => 'vendor', 'beneficiary_ref' => 'v-1' ],
            ] ] ), $allowed );
        } );
        $this->assertThrows( 't11 non-string amount', 'UnexpectedValueException', function () use ( $v, $uid, $allowed ) {
            call_user_func( $v, $uid, $this->spec( [ 'lines' => [
                [ 'account' => 'platform_cash', 'direction' => 'debit', 'amount' => 1.5 ],
                [ 'account' => 'beneficiary_payable', 'direction' => 'credit', 'amount' => '1.00', 'subledger_type' => 'vendor', 'beneficiary_ref' => 'v-1' ],
            ] ] ), $allowed );
        } );
        $this->assertThrows( 't11 unknown account', 'InvalidArgumentException', function () use ( $v, $uid, $allowed ) {
            call_user_func( $v, $uid, $this->spec( [ 'lines' => [
                [ 'account' => 'platform_slush', 'direction' => 'debit', 'amount' => '1.00' ],
                [ 'account' => 'beneficiary_payable', 'direction' => 'credit', 'amount' => '1.00', 'subledger_type' => 'vendor', 'beneficiary_ref' => 'v-1' ],
            ] ] ), $allowed );
        } );
        $this->assertThrows( 't11 bad direction', 'InvalidArgumentException', function () use ( $v, $uid, $allowed ) {
            call_user_func( $v, $uid, $this->spec( [ 'lines' => [
                [ 'account' => 'platform_cash', 'direction' => 'dr', 'amount' => '1.00' ],
                [ 'account' => 'beneficiary_payable', 'direction' => 'credit', 'amount' => '1.00', 'subledger_type' => 'vendor', 'beneficiary_ref' => 'v-1' ],
            ] ] ), $allowed );
        } );
        $this->assertThrows( 't11 subledger on non-subledger account', 'InvalidArgumentException', function () use ( $v, $uid, $allowed ) {
            call_user_func( $v, $uid, $this->spec( [ 'lines' => [
                [ 'account' => 'platform_cash', 'direction' => 'debit', 'amount' => '1.00', 'subledger_type' => 'vendor' ],
                [ 'account' => 'beneficiary_payable', 'direction' => 'credit', 'amount' => '1.00', 'subledger_type' => 'vendor', 'beneficiary_ref' => 'v-1' ],
            ] ] ), $allowed );
        } );
        $this->assertThrows( 't11 ref without type', 'InvalidArgumentException', function () use ( $v, $uid, $allowed ) {
            call_user_func( $v, $uid, $this->spec( [ 'lines' => [
                [ 'account' => 'platform_cash', 'direction' => 'debit', 'amount' => '1.00' ],
                [ 'account' => 'beneficiary_payable', 'direction' => 'credit', 'amount' => '1.00', 'beneficiary_ref' => 'v-1' ],
            ] ] ), $allowed );
        } );
        $this->assertThrows( 't11 invalid ref bytes', 'InvalidArgumentException', function () use ( $v, $uid, $allowed ) {
            call_user_func( $v, $uid, $this->spec( [ 'lines' => [
                [ 'account' => 'platform_cash', 'direction' => 'debit', 'amount' => '1.00' ],
                [ 'account' => 'beneficiary_payable', 'direction' => 'credit', 'amount' => '1.00', 'subledger_type' => 'vendor', 'beneficiary_ref' => 'v 1' ],
            ] ] ), $allowed );
        } );
        $this->assertThrows( 't11 unbalanced output', 'InvalidArgumentException', function () use ( $v, $uid, $allowed ) {
            call_user_func( $v, $uid, $this->spec( [ 'lines' => [
                [ 'account' => 'platform_cash', 'direction' => 'debit', 'amount' => '2.00' ],
                [ 'account' => 'beneficiary_payable', 'direction' => 'credit', 'amount' => '1.00', 'subledger_type' => 'vendor', 'beneficiary_ref' => 'v-1' ],
            ] ] ), $allowed );
        } );
        $this->assertThrows( 't11 zero amount', 'InvalidArgumentException', function () use ( $v, $uid, $allowed ) {
            call_user_func( $v, $uid, $this->spec( [ 'lines' => [
                [ 'account' => 'platform_cash', 'direction' => 'debit', 'amount' => '0.00' ],
                [ 'account' => 'beneficiary_payable', 'direction' => 'credit', 'amount' => '0.00', 'subledger_type' => 'vendor', 'beneficiary_ref' => 'v-1' ],
            ] ] ), $allowed );
        } );
        $this->assertThrows( 't11 scale exceeds currency', 'InvalidArgumentException', function () use ( $v, $uid, $allowed ) {
            call_user_func( $v, $uid, $this->spec( [ 'lines' => [
                [ 'account' => 'platform_cash', 'direction' => 'debit', 'amount' => '1.001' ],
                [ 'account' => 'beneficiary_payable', 'direction' => 'credit', 'amount' => '1.001', 'subledger_type' => 'vendor', 'beneficiary_ref' => 'v-1' ],
            ] ] ), $allowed );
        } );
    }

    /** Happy posting: one transaction allocates the JOURNAL scope
     * sequence, inserts the entry + lines and reports `posted`. */
    public function t13_post_happy_path() {
        jrn_reset_options();
        $db      = $this->db();
        $this->installer( $db )->install();
        $journal = $this->journal( $db );
        $uid     = $this->uid32( 'a' );
        $entry   = FinancialJournalLedger::journalEntryFromMapperOutput( $uid, $this->spec(), [ 'IRR' ] );

        $verdict = $journal->postCommitted( $uid, $entry );
        $this->assertSameValue( 't13 outcome posted', 'posted', $verdict['outcome'] );
        $this->assertSameValue( 't13 first journal sequence 1', 1, $verdict['sequence'] );
        $this->assertSameValue( 't13 entry uid matches VO', $entry->entryUid(), $verdict['entry_uid'] );
        $this->assertSameValue( 't13 counter advanced', 1, $db->seqOf( 'financial_journal_entries' ) );
        $this->assertSameValue( 't13 records scope UNTOUCHED', 0, $db->seqOf( 'financial_records' ) );

        $row = $db->entryRow( $entry->entryUid() );
        $this->assertSameValue( 't13 entry status posted', 'posted', $row['status'] );
        $this->assertSameValue( 't13 source attempt stored', $uid, $row['source_attempt_uid'] );
        $this->assertSameValue( 't13 no reversal origin', null, $row['reversal_of_uid'] );
        $this->assertSameValue( 't13 currency stored', 'IRR', $row['currency'] );
        $this->assertSameValue( 't13 memo stored', 'unit memo', $row['memo'] );
        $this->assertSameValue( 't13 one entry row', 1, $db->entryCount() );

        $lines = $db->entryLines( $entry->entryUid() );
        $this->assertSameValue( 't13 two line rows', 2, count( $lines ) );
        $this->assertSameValue( 't13 line order preserved', 0, $lines[0]['line_no'] );
        $this->assertSameValue( 't13 debit line stored', 'platform_cash', $lines[0]['account_code'] );
        $this->assertSameValue( 't13 amount at DECIMAL(20,6) scale', '1.000000', $lines[0]['amount'] );
        $this->assertSameValue( 't13 credit line stored', 'beneficiary_payable', $lines[1]['account_code'] );
        $this->assertSameValue( 't13 subledger stored', 'vendor', $lines[1]['subledger_type'] );
        $this->assertSameValue( 't13 ref stored byte-exact', 'vendor-7', $lines[1]['beneficiary_ref'] );
        $this->assertSameValue( 't13 no defect row', 0, $db->defectCount() );
    }

    /** Replay: the same content under a DIFFERENT random entry uid is
     * recognized as the SAME posting (uq_source_attempt) — replayed,
     * never re-inserted, never deleted. */
    public function t14_replay_identical_content() {
        jrn_reset_options();
        $db      = $this->db();
        $this->installer( $db )->install();
        $journal = $this->journal( $db );
        $uid     = $this->uid32( 'a' );

        $first  = FinancialJournalLedger::journalEntryFromMapperOutput( $uid, $this->spec(), [ 'IRR' ] );
        $posted = $journal->postCommitted( $uid, $first );
        $this->assertSameValue( 't14 first post', 'posted', $posted['outcome'] );

        // A fresh in-memory VO (different random uid), identical content.
        $second  = FinancialJournalLedger::journalEntryFromMapperOutput( $uid, $this->spec(), [ 'IRR' ] );
        $replay  = $journal->postCommitted( $uid, $second );
        $this->assertSameValue( 't14 replay outcome', 'replayed', $replay['outcome'] );
        $this->assertSameValue( 't14 original sequence reported', $posted['sequence'], $replay['sequence'] );
        $this->assertSameValue( 't14 original entry uid reported', $posted['entry_uid'], $replay['entry_uid'] );
        $this->assertSameValue( 't14 still one entry', 1, $db->entryCount() );
        $this->assertSameValue( 't14 counter NOT double-allocated', 1, $db->seqOf( 'financial_journal_entries' ) );
        $this->assertSameValue( 't14 lines intact', 2, count( $db->entryLines( $posted['entry_uid'] ) ) );
    }

    /** Content mismatch on replay is a structural anomaly: definite
     * failure, the stored winner is never silently re-written. */
    public function t15_replay_content_mismatch_rejected() {
        jrn_reset_options();
        $db      = $this->db();
        $this->installer( $db )->install();
        $journal = $this->journal( $db );
        $uid     = $this->uid32( 'a' );

        $first = FinancialJournalLedger::journalEntryFromMapperOutput( $uid, $this->spec(), [ 'IRR' ] );
        $journal->postCommitted( $uid, $first );

        $different = FinancialJournalLedger::journalEntryFromMapperOutput(
            $uid,
            $this->spec( [ 'memo' => 'DIFFERENT', 'lines' => [
                [ 'account' => 'platform_cash', 'direction' => 'debit', 'amount' => '2.00' ],
                [ 'account' => 'beneficiary_payable', 'direction' => 'credit', 'amount' => '2.00', 'subledger_type' => 'vendor', 'beneficiary_ref' => 'vendor-7' ],
            ] ] ),
            [ 'IRR' ]
        );
        $threw = $this->assertThrows(
            't15 mismatch throws definite',
            'SMA\Core\Financial\Durable\FinancialStorageException',
            function () use ( $journal, $uid, $different ) {
                $journal->postCommitted( $uid, $different );
            }
        );
        $this->assertSameValue( 't15 outcome DEFINITE', 'definite', $threw !== null ? $threw->outcome() : null );
        $this->assertSameValue( 't15 original intact', 1, $db->entryCount() );
        $this->assertSameValue( 't15 original memo intact', 'unit memo', $db->entryRow( $first->entryUid() )['memo'] );
        $this->assertSameValue( 't15 counter unchanged', 1, $db->seqOf( 'financial_journal_entries' ) );

        // Currency mismatch alone is also a content mismatch.
        $usd = FinancialJournalLedger::journalEntryFromMapperOutput(
            $uid,
            $this->spec( [ 'currency' => 'USD', 'lines' => [
                [ 'account' => 'platform_cash', 'direction' => 'debit', 'amount' => '1.00' ],
                [ 'account' => 'beneficiary_payable', 'direction' => 'credit', 'amount' => '1.00', 'subledger_type' => 'vendor', 'beneficiary_ref' => 'vendor-7' ],
            ] ] ),
            [ 'IRR', 'USD' ]
        );
        $threw2 = $this->assertThrows(
            't15 currency mismatch throws',
            'SMA\Core\Financial\Durable\FinancialStorageException',
            function () use ( $journal, $uid, $usd ) {
                $journal->postCommitted( $uid, $usd );
            }
        );
        $this->assertSameValue( 't15 currency mismatch DEFINITE', 'definite', $threw2 !== null ? $threw2->outcome() : null );
    }

    /** Content equality is evaluated at the DECIMAL(20,6) STORAGE scale:
     * '1.5' == '1.50' == '1.500000'; a genuinely different value fails. */
    public function t16_storage_scale_content_equality() {
        jrn_reset_options();
        $db      = $this->db();
        $this->installer( $db )->install();
        $journal = $this->journal( $db );
        $uid     = $this->uid32( 'a' );

        $first = FinancialJournalLedger::journalEntryFromMapperOutput( $uid, $this->spec(), [ 'IRR' ] );
        $journal->postCommitted( $uid, $first );

        // Same value rendered differently ('1.0' == '1.00' at the
        // currency's minor units): replay must succeed.
        $rescaled = FinancialJournalLedger::journalEntryFromMapperOutput( $uid, $this->spec( [ 'lines' => [
            [ 'account' => 'platform_cash', 'direction' => 'debit', 'amount' => '1.0' ],
            [ 'account' => 'beneficiary_payable', 'direction' => 'credit', 'amount' => '1.0', 'subledger_type' => 'vendor', 'beneficiary_ref' => 'vendor-7' ],
        ] ] ), [ 'IRR' ] );
        $replay = $journal->postCommitted( $uid, $rescaled );
        $this->assertSameValue( 't16 rescaled value recognized equal', 'replayed', $replay['outcome'] );
        $this->assertSameValue( 't16 still one entry', 1, $db->entryCount() );

        // One storage unit apart: mismatch.
        $off = FinancialJournalLedger::journalEntryFromMapperOutput( $uid, $this->spec( [ 'lines' => [
            [ 'account' => 'platform_cash', 'direction' => 'debit', 'amount' => '1.01' ],
            [ 'account' => 'beneficiary_payable', 'direction' => 'credit', 'amount' => '1.01', 'subledger_type' => 'vendor', 'beneficiary_ref' => 'vendor-7' ],
        ] ] ), [ 'IRR' ] );
        $threw = $this->assertThrows(
            't16 one-unit difference rejected',
            'SMA\Core\Financial\Durable\FinancialStorageException',
            function () use ( $journal, $uid, $off ) {
                $journal->postCommitted( $uid, $off );
            }
        );
        $this->assertSameValue( 't16 mismatch DEFINITE', 'definite', $threw !== null ? $threw->outcome() : null );
    }

    /** A failed posting consumes NOTHING: the whole transaction rolls
     * back (entry, lines AND the sequence allocation). */
    public function t17_sequence_rollback_on_posting_failure() {
        jrn_reset_options();
        $db      = $this->db();
        $this->installer( $db )->install();
        $journal = $this->journal( $db );
        $uid     = $this->uid32( 'a' );
        $entry   = FinancialJournalLedger::journalEntryFromMapperOutput( $uid, $this->spec(), [ 'IRR' ] );

        $db->plan( 'exec', 'sma_financial_journal_lines', 'definite' );
        $this->assertThrows(
            't17 posting throws definite',
            'SMA\Core\Financial\Durable\FinancialStorageException',
            function () use ( $journal, $uid, $entry ) {
                $journal->postCommitted( $uid, $entry );
            }
        );
        $this->assertSameValue( 't17 no entry persisted', 0, $db->entryCount() );
        $this->assertSameValue( 't17 journal sequence consumed NOTHING', 0, $db->seqOf( 'financial_journal_entries' ) );

        // The SAME posting succeeds on a later attempt from sequence 1.
        $db->clearPlans();
        $verdict = $journal->postCommitted( $uid, $entry );
        $this->assertSameValue( 't17 retry posts', 'posted', $verdict['outcome'] );
        $this->assertSameValue( 't17 retry allocated sequence 1', 1, $verdict['sequence'] );
    }

    /* ==================================================================
     * Tests — ambiguity resolution + cross-process interleaves.
     * ============================================================== */

    /** Ambiguous commit where the server DID process it: fresh
     * observation finds the posted entry — reconciled success verdict. */
    public function t18_ambiguous_commit_applied_reconciles() {
        jrn_reset_options();
        $db      = $this->db();
        $this->installer( $db )->install();
        $journal = $this->journal( $db );
        $uid     = $this->uid32( 'a' );
        $entry   = FinancialJournalLedger::journalEntryFromMapperOutput( $uid, $this->spec(), [ 'IRR' ] );

        $db->plan( 'commit', 'sma_financial_journal_entries', 'ambiguous_applied' );
        $verdict = $journal->postCommitted( $uid, $entry );
        $this->assertSameValue( 't18 reconciled outcome', 'replayed', $verdict['outcome'] );
        $this->assertSameValue( 't18 sequence from storage', 1, $verdict['sequence'] );
        $this->assertSameValue( 't18 entry persisted exactly once', 1, $db->entryCount() );
        $this->assertSameValue( 't18 counter reflects the applied commit', 1, $db->seqOf( 'financial_journal_entries' ) );
        $this->assertSameValue( 't18 content verified', 'unit memo', $db->entryRow( $verdict['entry_uid'] )['memo'] );
    }

    /** Ambiguous commit where the server did NOT process it: two fresh
     * observations prove absence — DEFINITE failure, never a blind retry
     * within the same pass; the allocation is consumed by nobody. */
    public function t19_ambiguous_commit_unapplied_proven_absent() {
        jrn_reset_options();
        $db      = $this->db();
        $this->installer( $db )->install();
        $journal = $this->journal( $db );
        $uid     = $this->uid32( 'a' );
        $entry   = FinancialJournalLedger::journalEntryFromMapperOutput( $uid, $this->spec(), [ 'IRR' ] );

        $db->plan( 'commit', 'sma_financial_journal_entries', 'ambiguous' );
        $threw = $this->assertThrows(
            't19 proven-absent throws definite',
            'SMA\Core\Financial\Durable\FinancialStorageException',
            function () use ( $journal, $uid, $entry ) {
                $journal->postCommitted( $uid, $entry );
            }
        );
        $this->assertSameValue( 't19 outcome DEFINITE', 'definite', $threw !== null ? $threw->outcome() : null );
        $this->assertSameValue( 't19 nothing persisted', 0, $db->entryCount() );
        $this->assertSameValue( 't19 allocation rolled back', 0, $db->seqOf( 'financial_journal_entries' ) );

        // A LATER pass may retry the same attempt (guarded by the unique
        // barrier) and posts from sequence 1.
        $verdict = $journal->postCommitted( $uid, $entry );
        $this->assertSameValue( 't19 later pass posts', 'posted', $verdict['outcome'] );
        $this->assertSameValue( 't19 later pass sequence 1', 1, $verdict['sequence'] );
    }

    /** Cross-process interleave: the concurrent worker's entry wins the
     * unique race, keeps its sequence and SURVIVES our rollback; the
     * replay verifies it content-equal; the next allocation cannot
     * collide on uq_sequence. */
    public function t20_interleave_external_winner_replayed_and_counter_safe() {
        jrn_reset_options();
        $db      = $this->db();
        $this->installer( $db )->install();
        $journal = $this->journal( $db );
        $uid     = $this->uid32( 'a' );
        $entry   = FinancialJournalLedger::journalEntryFromMapperOutput( $uid, $this->spec(), [ 'IRR' ] );

        $db->plan( 'interleave', 'sma_financial_journal_entries', 'external_winner' );
        $verdict = $journal->postCommitted( $uid, $entry );
        $this->assertSameValue( 't20 replayed the external winner', 'replayed', $verdict['outcome'] );
        $this->assertSameValue( 't20 winner sequence 1', 1, $verdict['sequence'] );
        $this->assertSameValue( 't20 winner uid is the external row', $this->uid32( 'e' ), $verdict['entry_uid'] );
        $this->assertSameValue( 't20 exactly one entry', 1, $db->entryCount() );
        $this->assertSameValue( 't20 external overlay retained', 1, $db->externalEntryCount() );
        $this->assertSameValue( 't20 counter floored at external consumption', 1, $db->seqOf( 'financial_journal_entries' ) );

        // The NEXT posting must allocate sequence 2 (no uq_sequence hang).
        $secondUid = $this->uid32( 'b' );
        $second    = FinancialJournalLedger::journalEntryFromMapperOutput( $secondUid, $this->spec(), [ 'IRR' ] );
        $secondVerdict = $journal->postCommitted( $secondUid, $second );
        $this->assertSameValue( 't20 next posting succeeds', 'posted', $secondVerdict['outcome'] );
        $this->assertSameValue( 't20 next sequence 2', 2, $secondVerdict['sequence'] );
        $this->assertSameValue( 't20 two entries total', 2, $db->entryCount() );
    }

    /* ==================================================================
     * Tests — reversal (separate immutable entry, exactly-once, chains).
     * ============================================================== */

    /** Reversal: canonical lock order, mirror lines with swapped
     * directions, identity preserved, source_attempt_uid NULL, and
     * chains are permitted (a reversal is itself reversible). */
    public function t21_reversal_mirror_and_chains() {
        jrn_reset_options();
        $db      = $this->db();
        $this->installer( $db )->install();
        $journal = $this->journal( $db );
        $uid     = $this->uid32( 'a' );

        $original = FinancialJournalLedger::journalEntryFromMapperOutput( $uid, $this->spec(), [ 'IRR' ] );
        $posted   = $journal->postCommitted( $uid, $original );
        $origUid  = $posted['entry_uid'];

        $reversal = $journal->reverse( $origUid, 'reversal memo', $this->uid32( '9' ) );
        $this->assertSameValue( 't21 reversal posted', 'posted', $reversal['outcome'] );
        $this->assertSameValue( 't21 reversal sequence 2', 2, $reversal['sequence'] );

        $row = $db->entryRow( $reversal['entry_uid'] );
        $this->assertSameValue( 't21 reversal has NO source attempt', null, $row['source_attempt_uid'] );
        $this->assertSameValue( 't21 reversal_of the original', $origUid, $row['reversal_of_uid'] );
        $this->assertSameValue( 't21 reversal status posted', 'posted', $row['status'] );
        $this->assertSameValue( 't21 currency preserved', 'IRR', $row['currency'] );
        $this->assertSameValue( 't21 reversal memo carried', 'reversal memo', $row['memo'] );

        $origLines = $db->entryLines( $origUid );
        $revLines  = $db->entryLines( $reversal['entry_uid'] );
        $this->assertSameValue( 't21 mirror line count', count( $origLines ), count( $revLines ) );
        foreach ( $origLines as $index => $line ) {
            $mirror = $revLines[ $index ];
            $this->assertSameValue( "t21 mirror account {$index}", $line['account_code'], $mirror['account_code'] );
            $swapped = $line['direction'] === 'debit' ? 'credit' : 'debit';
            $this->assertSameValue( "t21 mirror direction swapped {$index}", $swapped, $mirror['direction'] );
            $this->assertSameValue( "t21 mirror amount preserved {$index}", $line['amount'], $mirror['amount'] );
            $this->assertSameValue( "t21 mirror subledger preserved {$index}", $line['subledger_type'], $mirror['subledger_type'] );
            $this->assertSameValue( "t21 mirror ref preserved {$index}", $line['beneficiary_ref'], $mirror['beneficiary_ref'] );
        }

        $this->assertSameValue( 't21 original unchanged (still posted)', 'posted', $db->entryRow( $origUid )['status'] );

        // Chain: reversing the reversal is permitted (exactly-once too).
        $chain = $journal->reverse( $reversal['entry_uid'], 'chain memo', $this->uid32( '8' ) );
        $this->assertSameValue( 't21 chain posted', 'posted', $chain['outcome'] );
        $this->assertSameValue( 't21 chain sequence 3', 3, $chain['sequence'] );
        $this->assertSameValue( 't21 chain reversal_of the reversal', $reversal['entry_uid'], $db->entryRow( $chain['entry_uid'] )['reversal_of_uid'] );
        $this->assertSameValue( 't21 three entries total', 3, $db->entryCount() );

        // Guards.
        $this->assertThrows( 't21 unknown original rejected', 'SMA\Core\Financial\Durable\FinancialStorageException', function () use ( $journal ) {
            $journal->reverse( $this->uid32( 'f' ), null, $this->uid32( '7' ) );
        } );
        $this->assertThrows( 't21 invalid uid argument rejected', 'InvalidArgumentException', function () use ( $journal ) {
            $journal->reverse( 'nope', null, null );
        } );
    }

    /** Concurrent reversal: the uq_reversal_of winner is replayed —
     * exactly one reversal entry per original, ever. */
    public function t22_concurrent_reversal_exactly_once() {
        jrn_reset_options();
        $db      = $this->db();
        $this->installer( $db )->install();
        $journal = $this->journal( $db );
        $uid     = $this->uid32( 'a' );

        $original = FinancialJournalLedger::journalEntryFromMapperOutput( $uid, $this->spec(), [ 'IRR' ] );
        $posted   = $journal->postCommitted( $uid, $original );
        $origUid  = $posted['entry_uid'];

        // The concurrent worker's REVERSAL insert wins the race.
        $db->plan( 'interleave', 'sma_financial_journal_entries', 'external_winner' );
        $verdict = $journal->reverse( $origUid, 'loser memo', $this->uid32( '9' ) );
        $this->assertSameValue( 't22 loser replays the winner', 'replayed', $verdict['outcome'] );
        $this->assertSameValue( 't22 winner reported', $this->uid32( 'e' ), $verdict['entry_uid'] );
        $this->assertSameValue( 't22 one reversal row only', 2, $db->entryCount() );

        // Retrying the reversal is idempotent (same winner reported).
        $again = $journal->reverse( $origUid, 'another loser', $this->uid32( '7' ) );
        $this->assertSameValue( 't22 retry replays again', 'replayed', $again['outcome'] );
        $this->assertSameValue( 't22 same winner', $this->uid32( 'e' ), $again['entry_uid'] );
        $this->assertSameValue( 't22 still two entries', 2, $db->entryCount() );
    }

    /* ==================================================================
     * Tests — reversal ambiguity + persistent defect tracking (D16).
     * ============================================================== */

    /** An ambiguous reversal commit that was NOT processed is proven
     * absent by fresh observations (same protocol as posting). */
    public function t23_reversal_ambiguous_unapplied_proven_absent() {
        jrn_reset_options();
        $db      = $this->db();
        $this->installer( $db )->install();
        $journal = $this->journal( $db );
        $uid     = $this->uid32( 'a' );

        $original = FinancialJournalLedger::journalEntryFromMapperOutput( $uid, $this->spec(), [ 'IRR' ] );
        $posted   = $journal->postCommitted( $uid, $original );

        $db->plan( 'commit', 'sma_financial_journal_entries', 'ambiguous' );
        $threw = $this->assertThrows(
            't23 proven-absent reversal throws definite',
            'SMA\Core\Financial\Durable\FinancialStorageException',
            function () use ( $journal, $posted ) {
                $journal->reverse( $posted['entry_uid'], null, $this->uid32( '9' ) );
            }
        );
        $this->assertSameValue( 't23 outcome DEFINITE', 'definite', $threw !== null ? $threw->outcome() : null );
        $this->assertSameValue( 't23 original only', 1, $db->entryCount() );
        $this->assertSameValue( 't23 allocation rolled back', 1, $db->seqOf( 'financial_journal_entries' ) );
    }

    /** Defect lifecycle: insert → clear → RETAINED (never deleted). */
    public function t24_defect_record_clear_retained() {
        jrn_reset_options();
        $db      = $this->db();
        $this->installer( $db )->install();
        $journal = $this->journal( $db );
        $uid     = $this->uid32( 'a' );

        $journal->recordDefect( $uid, FinancialJournalLedger::DEFECT_JOURNAL, "line1\nline2\tcolumn", 1000 );
        $row = $db->defectRow( $uid );
        $this->assertSameValue( 't24 defect open', 'open', $row['status'] );
        $this->assertSameValue( 't24 retry_count 0', 0, $row['retry_count'] );
        $this->assertSameValue( 't24 first_seen stamped', 1000, $row['first_seen_at'] );
        $this->assertSameValue( 't24 last_attempt stamped', 1000, $row['last_attempt_at'] );
        $this->assertSameValue( 't24 detail sanitized single-line', 'line1 line2 column', $row['detail'] );
        $this->assertSameValue( 't24 not cleared yet', null, $row['cleared_at'] );
        $this->assertSameValue( 't24 open count 1', 1, $db->openDefectCount() );

        $affected = $journal->clearOpenDefect( $uid, 2000 );
        $this->assertSameValue( 't24 clear affected one', 1, $affected );
        $row = $db->defectRow( $uid );
        $this->assertSameValue( 't24 status cleared', 'cleared', $row['status'] );
        $this->assertSameValue( 't24 cleared_at stamped', 2000, $row['cleared_at'] );
        $this->assertSameValue( 't24 cleared rows RETAINED', 1, $db->defectCount() );
        $this->assertSameValue( 't24 open count 0', 0, $db->openDefectCount() );

        // Clearing again affects nothing.
        $this->assertSameValue( 't24 double-clear no-op', 0, $journal->clearOpenDefect( $uid, 3000 ) );

        // Clear an attempt that never had a defect: no-op.
        $this->assertSameValue( 't24 clear absent no-op', 0, $journal->clearOpenDefect( $this->uid32( 'b' ), 3000 ) );
        $this->assertThrows( 't24 unknown attempt on read', 'InvalidArgumentException', function () use ( $journal ) {
            $journal->defectFor( 'zzz' );
        } );
    }

    /** A failure AFTER a cleared defect reopens it: retry_count grows,
     * first_seen is immutable, last_attempt advances, cleared_at resets. */
    public function t25_defect_reopen_and_retry_count() {
        jrn_reset_options();
        $db      = $this->db();
        $this->installer( $db )->install();
        $journal = $this->journal( $db );
        $uid     = $this->uid32( 'a' );

        $journal->recordDefect( $uid, FinancialJournalLedger::DEFECT_JOURNAL, 'first', 1000 );
        $journal->clearOpenDefect( $uid, 1100 );
        $journal->recordDefect( $uid, FinancialJournalLedger::DEFECT_MANUAL_REVIEW, 'recurred', 2000 );

        $row = $db->defectRow( $uid );
        $this->assertSameValue( 't25 reopened', 'open', $row['status'] );
        $this->assertSameValue( 't25 retry_count 1', 1, $row['retry_count'] );
        $this->assertSameValue( 't25 first_seen IMMUTABLE', 1000, $row['first_seen_at'] );
        $this->assertSameValue( 't25 last_attempt advanced', 2000, $row['last_attempt_at'] );
        $this->assertSameValue( 't25 cleared_at reset', null, $row['cleared_at'] );
        $this->assertSameValue( 't25 latest code kept', FinancialJournalLedger::DEFECT_MANUAL_REVIEW, $row['defect_code'] );
        $this->assertSameValue( 't25 still one row (never duplicated)', 1, $db->defectCount() );

        $journal->recordDefect( $uid, FinancialJournalLedger::DEFECT_JOURNAL, 'again', 3000 );
        $row = $db->defectRow( $uid );
        $this->assertSameValue( 't25 retry_count 2', 2, $row['retry_count'] );
        $this->assertSameValue( 't25 open count still 1', 1, $db->openDefectCount() );

        $open = $journal->openDefects();
        $this->assertSameValue( 't25 openDefects lists it', $uid, $open[0]['source_attempt_uid'] );

        // Validation guards.
        $this->assertThrows( 't25 invalid uid rejected', 'InvalidArgumentException', function () use ( $journal ) {
            $journal->recordDefect( 'nope', FinancialJournalLedger::DEFECT_JOURNAL, null, 1 );
        } );
        $this->assertThrows( 't25 empty code rejected', 'InvalidArgumentException', function () use ( $journal, $uid ) {
            $journal->recordDefect( $uid, '', null, 1 );
        } );
        $this->assertThrows( 't25 over-long code rejected', 'InvalidArgumentException', function () use ( $journal, $uid ) {
            $journal->recordDefect( $uid, str_repeat( 'x', 65 ), null, 1 );
        } );
    }

    /* ==================================================================
     * Tests — engine integration (posting only AFTER successful T3).
     * ============================================================== */

    /** Mapper success: the committed result is preserved, the entry is
     * posted in the Journal's OWN transaction and the mapper receives
     * the deterministic context map + durable data. */
    public function t26_engine_mapper_success_full_integration() {
        jrn_reset_options();
        $db         = $this->db();
        $contextOut = null;
        $mapper     = $this->mapperFor( $this->spec(), $contextOut );
        list( $engine, $handler ) = $this->engine( $db, null, $mapper );

        $result = $engine->execute( $this->request(), 'core.op.test' );
        $this->assertSameValue( 't26 committed preserved', 'committed', $result->status() );
        $this->assertSameValue( 't26 handler executed once', 1, $handler->calls );
        $this->assertSameValue( 't26 one journal entry', 1, $db->entryCount() );

        // Context map contract.
        $this->assertSameValue( 't26 context operation_id', 'core.op.test', $contextOut['operation_id'] );
        $this->assertSameValue( 't26 context owner', 'core', $contextOut['owner'] );
        $this->assertSameValue( 't26 context attempt_uid = record uid', $result->attemptUid(), $contextOut['attempt_uid'] );
        $this->assertSameValue( 't26 context sequence', 1, $contextOut['sequence'] );
        $this->assertSameValue( 't26 context idempotency_key', 'k-payload', $contextOut['idempotency_key'] );
        $this->assertSameValue( 't26 context default_currency', 'IRR', $contextOut['default_currency'] );
        $this->assertSameValue( 't26 context allowed (no WP → floor)', [ 'IRR' ], $contextOut['allowed_currencies'] );

        // Sequence scopes are INDEPENDENT: record seq 1 (financial_records),
        // journal seq 1 (financial_journal_entries).
        $this->assertSameValue( 't26 record sequence 1', 1, $result->originalSequence() );
        $this->assertSameValue( 't26 records counter 1', 1, $db->seqOf( 'financial_records' ) );
        $this->assertSameValue( 't26 journal counter 1', 1, $db->seqOf( 'financial_journal_entries' ) );

        $probe = $this->journal( $db )->entryRowForSourceAttempt( $result->attemptUid() );
        $this->assert( 't26 entry discoverable by source attempt', is_array( $probe ) );
        $this->assertSameValue( 't26 entry posted status', 'posted', $probe['status'] );
        $this->assertSameValue( 't26 entry content from mapper', 'unit memo', $probe['memo'] );
        $this->assertSameValue( 't26 entry currency', 'IRR', $probe['currency'] );
        $this->assertSameValue( 't26 entry journal sequence', 1, $probe['sequence'] );
        $this->assertSameValue( 't26 no defects', 0, $db->defectCount() );
    }

    /** No mapper (or durable/Journal wiring absent) = zero behavior
     * change (D18): committed results with NO entry and NO defects. */
    public function t27_engine_no_mapper_and_d18_wiring() {
        jrn_reset_options();
        $db = $this->db();

        // (a) Journal wired but the operation registered no mapper.
        list( $engine, $handler ) = $this->engine( $db, null, null );
        $result = $engine->execute( $this->request(), 'core.op.test' );
        $this->assertSameValue( 't27a committed preserved', 'committed', $result->status() );
        $this->assertSameValue( 't27a handler ran once', 1, $handler->calls );
        $this->assertSameValue( 't27a no entry', 0, $db->entryCount() );
        $this->assertSameValue( 't27a no defects', 0, $db->defectCount() );
        $this->assertSameValue( 't27a journal counter untouched', 0, $db->seqOf( 'financial_journal_entries' ) );

        // (b) D18 at the engine boundary: durable===null forces the
        // Journal OFF even when a journal engine object is handed to the
        // constructor AND the operation registers a mapper. Fresh db:
        // t27a's durable execution must not pollute these counts.
        $db2 = $this->db();
        $this->installer( $db2 )->install();
        $inProcessRegistry = new FinancialOperationRegistry();
        $inProcess = new FinancialEngine(
            new JrnAuthorizer(),
            null,
            null,
            $inProcessRegistry,
            $this->clockFn(),
            null,
            $this->journal( $db2 )
        );
        $inProcessRegistry->openClaim( 'core' );
        $inProcessRegistry->add(
            new FinancialOperation(
                'core.op.test',
                'fin_do',
                [ new JrnHandler(), 'execute' ],
                null,
                null,
                FinancialOperation::CLASS_EXTERNAL,
                $this->mapperFor( $this->spec() )
            )
        );
        $inProcessRegistry->closeClaim();
        $result2 = $inProcess->execute( $this->request(), 'core.op.test' );
        $this->assertSameValue( 't27b in-process committed', 'committed', $result2->status() );
        $this->assertSameValue( 't27b no durable record path', 0, $db2->recordCount() );
        $this->assertSameValue( 't27b no entry posted (D18)', 0, $db2->entryCount() );

        // (c) journalMapperFor surfaces the registered mapper (recovery hook).
        list( $engine2, $unused ) = $this->engine( $db, null, $this->mapperFor( $this->spec() ) );
        $this->assert( 't27c mapper surfaced for known op', is_callable( $engine2->journalMapperFor( 'core.op.test' ) ) );
        $this->assertSameValue( 't27c mapper null for unknown op', null, $engine2->journalMapperFor( 'core.op.unknown' ) );
        $this->assertSameValue( 't27c hasOperation true', true, $engine2->hasOperation( 'core.op.test' ) );
        $this->assertSameValue( 't27c hasOperation false for unknown', false, $engine2->hasOperation( 'core.op.unknown' ) );
    }

    /** Journal failures NEVER downgrade a finalized ledger outcome:
     * mapper throw / invalid output — persistent defect, committed kept. */
    public function t28_engine_journal_failure_defect_committed_preserved() {
        jrn_reset_options();
        $db = $this->db();

        // (a) deterministic mapper exception.
        list( $engine, $handler ) = $this->engine( $db, null, $this->throwingMapper() );
        $result = $engine->execute( $this->request(), 'core.op.test' );
        $this->assertSameValue( 't28a committed preserved', 'committed', $result->status() );
        $this->assertSameValue( 't28a data intact', [ 'echo' => 'payload' ], $result->data() );
        $this->assertSameValue( 't28a handler ran once', 1, $handler->calls );
        $this->assertSameValue( 't28a no entry', 0, $db->entryCount() );
        $this->assertSameValue( 't28a one open defect', 1, $db->openDefectCount() );
        $defect = $db->defectRow( $result->attemptUid() );
        $this->assertSameValue( 't28a defect code journal_defect', FinancialJournalLedger::DEFECT_JOURNAL, $defect['defect_code'] );
        $this->assert( 't28a defect detail is scrub-safe (class name only)', strpos( (string) $defect['detail'], 'RuntimeException' ) !== false );
        $this->assert( 't28a defect detail leaks no payload', strpos( (string) $defect['detail'], 'payload' ) === false );

        // (b) invalid mapper output (active but not-allowed currency).
        jrn_reset_options();
        $db2 = $this->db();
        list( $engine2, $handler2 ) = $this->engine( $db2, null, $this->mapperFor( $this->spec( [ 'currency' => 'USD' ] ) ) );
        $result2 = $engine2->execute( $this->request(), 'core.op.test' );
        $this->assertSameValue( 't28b committed preserved', 'committed', $result2->status() );
        $this->assertSameValue( 't28b no entry', 0, $db2->entryCount() );
        $this->assertSameValue( 't28b one open defect', 1, $db2->openDefectCount() );
        $this->assertSameValue( 't28b defect code journal_defect', FinancialJournalLedger::DEFECT_JOURNAL, $db2->defectRow( $result2->attemptUid() )['defect_code'] );

        // (c) mapper null contract: no entry, NO defect, committed kept.
        jrn_reset_options();
        $db3 = $this->db();
        list( $engine3, $handler3 ) = $this->engine( $db3, null, $this->mapperFor( 'null' ) );
        $result3 = $engine3->execute( $this->request(), 'core.op.test' );
        $this->assertSameValue( 't28c committed preserved', 'committed', $result3->status() );
        $this->assertSameValue( 't28c no entry', 0, $db3->entryCount() );
        $this->assertSameValue( 't28c no defect', 0, $db3->defectCount() );
        $this->assertSameValue( 't28c handler ran once', 1, $handler3->calls );
    }

    /** Duplicate execution: the durable refusal path never reaches the
     * Journal — the original entry stays exactly one. */
    public function t29_engine_duplicate_refusal_never_reposts() {
        jrn_reset_options();
        $db     = $this->db();
        $mapper = $this->mapperFor( $this->spec() );
        list( $engine, $handler ) = $this->engine( $db, null, $mapper );

        $first = $engine->execute( $this->request(), 'core.op.test' );
        $this->assertSameValue( 't29 first committed', 'committed', $first->status() );

        $second = $engine->execute( $this->request(), 'core.op.test' );
        $this->assertSameValue( 't29 second duplicate_refused', 'duplicate_refused', $second->status() );
        $this->assertSameValue( 't29 handler not re-executed', 1, $handler->calls );
        $this->assertSameValue( 't29 one entry only', 1, $db->entryCount() );
        $this->assertSameValue( 't29 journal counter 1', 1, $db->seqOf( 'financial_journal_entries' ) );
        $this->assertSameValue( 't29 no defects', 0, $db->defectCount() );
    }

    /** Ambiguous JOURNAL commit inside the engine: applied — reconciled
     * success; unapplied — defect + committed outcome preserved. */
    public function t30_engine_ambiguous_journal_commit() {
        // (a) applied: the entry provably exists — reconciled posting.
        jrn_reset_options();
        $db     = $this->db();
        $mapper = $this->mapperFor( $this->spec() );
        list( $engine, $handler ) = $this->engine( $db, null, $mapper );
        $db->plan( 'commit', 'sma_financial_journal_entries', 'ambiguous_applied' );

        $result = $engine->execute( $this->request(), 'core.op.test' );
        $this->assertSameValue( 't30a committed preserved', 'committed', $result->status() );
        $this->assertSameValue( 't30a entry persisted exactly once', 1, $db->entryCount() );
        $this->assertSameValue( 't30a no defects (reconciled)', 0, $db->defectCount() );
        $this->assertSameValue( 't30a counter reflects applied commit', 1, $db->seqOf( 'financial_journal_entries' ) );

        // (b) unapplied: proven absent — persistent defect, outcome kept.
        jrn_reset_options();
        $db     = $this->db();
        $mapper = $this->mapperFor( $this->spec() );
        list( $engine, $handler ) = $this->engine( $db, null, $mapper );
        $db->plan( 'commit', 'sma_financial_journal_entries', 'ambiguous' );

        $result = $engine->execute( $this->request(), 'core.op.test' );
        $this->assertSameValue( 't30b committed preserved', 'committed', $result->status() );
        $this->assertSameValue( 't30b nothing posted', 0, $db->entryCount() );
        $this->assertSameValue( 't30b one open defect', 1, $db->openDefectCount() );
        $defect = $db->defectRow( $result->attemptUid() );
        $this->assertSameValue( 't30b defect code journal_defect', FinancialJournalLedger::DEFECT_JOURNAL, $defect['defect_code'] );
        $this->assert( 't30b durable record intact', $db->recordCount() === 1 );
        $this->assert( 't30b handler ran exactly once', $handler->calls === 1 );

        // The recovery pass can still post this attempt later (t32..).
        $provider = $this->providerFor( $mapper );
        $options  = [];
        $recovery = $this->recovery( $db, $provider, $options );
        $summary  = $recovery->runRecoveryPass( 1700000000 );
        $this->assertSameValue( 't30b recovery posts the defected attempt', 1, $summary['posted'] );
        $this->assertSameValue( 't30b recovery cursor advanced', 1, $options[ FinancialJournalRecovery::OPTION_CURSOR ] );
        $this->assertSameValue( 't30b entry now exists', 1, $db->entryCount() );
    }

    /** Posting that fails DEFINITELY inside the engine: defect recorded
     * and the outcome is NEVER downgraded or re-run. */
    public function t31_engine_definite_posting_failure_defect() {
        jrn_reset_options();
        $db     = $this->db();
        $mapper = $this->mapperFor( $this->spec() );
        list( $engine, $handler ) = $this->engine( $db, null, $mapper );
        $db->plan( 'exec', 'sma_financial_journal_lines', 'definite' );

        $result = $engine->execute( $this->request(), 'core.op.test' );
        $this->assertSameValue( 't31 committed preserved', 'committed', $result->status() );
        $this->assertSameValue( 't31 no entry (lines insert failed)', 0, $db->entryCount() );
        $this->assertSameValue( 't31 one open defect', 1, $db->openDefectCount() );
        $this->assertSameValue( 't31 no partial sequence consumed', 0, $db->seqOf( 'financial_journal_entries' ) );
        $this->assert( 't31 handler ran exactly once', $handler->calls === 1 );
    }

    /* ==================================================================
     * Tests — recovery pass (init-15): gates, cursor rules, defects.
     * ============================================================== */

    /** Pass gates: unverified journal storage, externally held lease and
     * the 60-second interval each stop the pass BEFORE any work; the
     * interval/lease bookkeeping is only written when a pass RAN. */
    public function t32_recovery_gates() {
        jrn_reset_options();
        $db       = $this->db();
        $installer = $this->installer( $db );
        $installer->install();
        $options  = [];
        $provider = $this->providerFor( $this->mapperFor( $this->spec() ) );
        $recovery = $this->recovery( $db, $provider, $options );

        // (a) unverified journal storage.
        $db->dropTable( JrnFakeDb::PREFIX . 'sma_financial_journal_lines' );
        $summary = $recovery->runRecoveryPass( 1000 );
        $this->assertSameValue( 't32a not ran', false, $summary['ran'] );
        $this->assertSameValue( 't32a reason', 'journal_storage_unverified', $summary['reason'] );
        $this->assert( 't32a last_run NOT touched', ! isset( $options[ FinancialJournalRecovery::OPTION_LAST_RUN ] ) );
        $installer->install(); // restore the table

        // (b) interval not elapsed.
        $options[ FinancialJournalRecovery::OPTION_LAST_RUN ] = 970;
        $summary = $recovery->runRecoveryPass( 1000 );
        $this->assertSameValue( 't32b not ran', false, $summary['ran'] );
        $this->assertSameValue( 't32b reason', 'interval_not_elapsed', $summary['reason'] );

        // (c) lease held by another worker.
        unset( $options[ FinancialJournalRecovery::OPTION_LAST_RUN ] ); // interval gate passes on 0/no value
        $db->holdExternalLock( JrnFakeDb::PREFIX . FinancialJournalRecovery::LOCK_NAME );
        $summary = $recovery->runRecoveryPass( 1000 );
        $this->assertSameValue( 't32c not ran', false, $summary['ran'] );
        $this->assertSameValue( 't32c reason', 'lease_held_by_another_worker', $summary['reason'] );
        $this->assert( 't32c last_run NOT touched on lease failure', ! isset( $options[ FinancialJournalRecovery::OPTION_LAST_RUN ] ) );
        $db->releaseExternalLock( JrnFakeDb::PREFIX . FinancialJournalRecovery::LOCK_NAME );

        // (d) interval elapsed → the pass runs (empty candidate set).
        $options[ FinancialJournalRecovery::OPTION_LAST_RUN ] = 939;
        $summary = $recovery->runRecoveryPass( 1000 );
        $this->assertSameValue( 't32d ran', true, $summary['ran'] );
        $this->assertSameValue( 't32d reason', 'pass_complete', $summary['reason'] );
        $this->assertSameValue( 't32d nothing scanned', 0, $summary['scanned'] );
        $this->assertSameValue( 't32d last_run stamped', 1000, $options[ FinancialJournalRecovery::OPTION_LAST_RUN ] );
    }

    /** Happy pass: one committed durable attempt with durable captured
     * data and a pure mapper — posted; cursor advances; the handler is
     * provably never involved (no new attempts, none re-finalized). */
    public function t33_recovery_happy_pass_and_cursor() {
        jrn_reset_options();
        $db        = $this->db();
        $installer = $this->installer( $db );
        $installer->install();
        $uid = $this->uid32( 'a' );
        $this->committedRecord( $db, $uid, 'k-1', [ 'echo' => 'payload' ] );

        $options  = [];
        $provider = $this->providerFor( $this->mapperFor( $this->spec() ) );
        $recovery = $this->recovery( $db, $provider, $options );

        $summary = $recovery->runRecoveryPass( 1000 );
        $this->assertSameValue( 't33 ran', true, $summary['ran'] );
        $this->assertSameValue( 't33 scanned 1', 1, $summary['scanned'] );
        $this->assertSameValue( 't33 posted 1', 1, $summary['posted'] );
        $this->assertSameValue( 't33 not halted', false, $summary['halted'] );
        $this->assertSameValue( 't33 cursor advanced', 1, $options[ FinancialJournalRecovery::OPTION_CURSOR ] );
        $this->assertSameValue( 't33 last_sequence seen', 1, $summary['last_sequence'] );

        $entry = $this->journal( $db )->entryRowForSourceAttempt( $uid );
        $this->assert( 't33 entry exists', is_array( $entry ) );
        $this->assertSameValue( 't33 entry posted', 'posted', $entry['status'] );
        $this->assertSameValue( 't33 entry content from durable data', 'unit memo', $entry['memo'] );
        $this->assertSameValue( 't33 no defect for a clean post', 0, $db->defectCount() );

        // No handler involvement: no NEW attempts, the attempt stays
        // terminally committed, no second record.
        $this->assertSameValue( 't33 attempt count unchanged', 1, $db->attemptCount() );
        $this->assertSameValue( 't33 attempt still committed', 'committed', $db->attemptRow( $uid )['state'] );
        $this->assertSameValue( 't33 exactly one record', 1, $db->recordCount() );

        // A second pass re-processes NOTHING (cursor moved forward).
        $summary2 = $recovery->runRecoveryPass( 2000 );
        $this->assertSameValue( 't33 second pass idempotent', 0, $summary2['scanned'] );
        $this->assertSameValue( 't33 cursor stable', 1, $options[ FinancialJournalRecovery::OPTION_CURSOR ] );
    }

    /** Skip rules: no registered mapper, or the deterministic
     * "no entry" contract — silently skipped, cursor advances, no
     * entry, no defect. */
    public function t34_recovery_skip_rules() {
        // (a) known operation WITHOUT a mapper.
        jrn_reset_options();
        $db        = $this->db();
        $installer = $this->installer( $db );
        $installer->install();
        $uid = $this->uid32( 'a' );
        $this->committedRecord( $db, $uid, 'k-1', [ 'echo' => 'payload' ] );

        $options  = [];
        $provider = $this->providerFor( null ); // known, mapper null
        $recovery = $this->recovery( $db, $provider, $options );
        $summary  = $recovery->runRecoveryPass( 1000 );
        $this->assertSameValue( 't34a skipped', 1, $summary['skipped'] );
        $this->assertSameValue( 't34a cursor advanced', 1, $options[ FinancialJournalRecovery::OPTION_CURSOR ] );
        $this->assertSameValue( 't34a no entry', 0, $db->entryCount() );
        $this->assertSameValue( 't34a no defect', 0, $db->defectCount() );
        $this->assertSameValue( 't34a not halted', false, $summary['halted'] );

        // (b) mapper returns null (deterministic no-entry contract).
        jrn_reset_options();
        $db        = $this->db();
        $installer = $this->installer( $db );
        $installer->install();
        $uid = $this->uid32( 'b' );
        $this->committedRecord( $db, $uid, 'k-2', [ 'echo' => 'payload' ] );

        $options  = [];
        $provider = $this->providerFor( $this->mapperFor( 'null' ) );
        $recovery = $this->recovery( $db, $provider, $options );
        $summary  = $recovery->runRecoveryPass( 1000 );
        $this->assertSameValue( 't34b skipped', 1, $summary['skipped'] );
        $this->assertSameValue( 't34b cursor advanced', 1, $options[ FinancialJournalRecovery::OPTION_CURSOR ] );
        $this->assertSameValue( 't34b no entry', 0, $db->entryCount() );
        $this->assertSameValue( 't34b no defect', 0, $db->defectCount() );
    }

    /** Permanent outcomes recorded BEFORE the cursor advances: unknown
     * operation (manual review) and unavailable durable data. */
    public function t35_recovery_unknown_op_and_missing_data() {
        // (a) unknown operation id → manual_review defect, cursor advances.
        jrn_reset_options();
        $db        = $this->db();
        $installer = $this->installer( $db );
        $installer->install();
        $uid = $this->uid32( 'a' );
        $this->committedRecord( $db, $uid, 'k-1', [ 'echo' => 'payload' ] );

        $options  = [];
        $provider = $this->providerFor( $this->mapperFor( $this->spec() ), [] ); // nothing known
        $recovery = $this->recovery( $db, $provider, $options );
        $summary  = $recovery->runRecoveryPass( 1000 );
        $this->assertSameValue( 't35a defects 1', 1, $summary['defects'] );
        $this->assertSameValue( 't35a cursor advanced AFTER the defect', 1, $options[ FinancialJournalRecovery::OPTION_CURSOR ] );
        $this->assertSameValue( 't35a not halted', false, $summary['halted'] );
        $defect = $db->defectRow( $uid );
        $this->assertSameValue( 't35a defect code manual_review', FinancialJournalLedger::DEFECT_MANUAL_REVIEW, $defect['defect_code'] );
        $this->assertSameValue( 't35a defect open', 'open', $defect['status'] );
        $this->assertSameValue( 't35a no entry', 0, $db->entryCount() );

        // The unknown-op defect is RETRYABLE once the mapper registers.
        $options2 = [ FinancialJournalRecovery::OPTION_CURSOR => 1 ];
        $provider2 = $this->providerFor( $this->mapperFor( $this->spec() ) );
        $retry = $this->recovery( $db, $provider2, $options2 )->retryAttempt( $uid, 5000 );
        $this->assertSameValue( 't35a retry posts', 'posted', $retry['outcome'] );
        $this->assertSameValue( 't35a defect cleared by success', 'cleared', $db->defectRow( $uid )['status'] );
        $this->assertSameValue( 't35a row retained', 1, $db->defectCount() );

        // (b) committed record WITHOUT durable captured data.
        jrn_reset_options();
        $db        = $this->db();
        $installer = $this->installer( $db );
        $installer->install();
        $uid = $this->uid32( 'b' );
        // Malformed durable outcome data (non-scalar value): T2b capture
        // succeeded but the recovery's decode rejects the shape — the
        // production "durable outcome data unavailable" manual-review path.
        $this->committedRecord( $db, $uid, 'k-2', [ 'broken' => [] ] );

        $options  = [];
        $provider = $this->providerFor( $this->mapperFor( $this->spec() ) );
        $recovery = $this->recovery( $db, $provider, $options );
        $summary  = $recovery->runRecoveryPass( 1000 );
        $this->assertSameValue( 't35b defects 1', 1, $summary['defects'] );
        $this->assertSameValue( 't35b cursor advanced', 1, $options[ FinancialJournalRecovery::OPTION_CURSOR ] );
        $defect = $db->defectRow( $uid );
        $this->assertSameValue( 't35b defect code manual_review', FinancialJournalLedger::DEFECT_MANUAL_REVIEW, $defect['defect_code'] );
        $this->assertSameValue( 't35b no entry', 0, $db->entryCount() );
    }

    /** Deterministic mapper failures (throw / invalid output) are
     * permanent defects recorded BEFORE the cursor advances — the pass
     * still completes (not a storage failure). */
    public function t36_recovery_mapper_failures_defect_and_advance() {
        // (a) mapper throws.
        jrn_reset_options();
        $db        = $this->db();
        $installer = $this->installer( $db );
        $installer->install();
        $uid = $this->uid32( 'a' );
        $this->committedRecord( $db, $uid, 'k-1', [ 'echo' => 'payload' ] );

        $options  = [];
        $provider = $this->providerFor( $this->throwingMapper() );
        $recovery = $this->recovery( $db, $provider, $options );
        $summary  = $recovery->runRecoveryPass( 1000 );
        $this->assertSameValue( 't36a defects 1', 1, $summary['defects'] );
        $this->assertSameValue( 't36a cursor advanced', 1, $options[ FinancialJournalRecovery::OPTION_CURSOR ] );
        $this->assertSameValue( 't36a NOT halted', false, $summary['halted'] );
        $defect = $db->defectRow( $uid );
        $this->assertSameValue( 't36a defect code journal_defect', FinancialJournalLedger::DEFECT_JOURNAL, $defect['defect_code'] );
        $this->assert( 't36a detail names the mapper exception class', strpos( (string) $defect['detail'], 'RuntimeException' ) !== false );
        $this->assertSameValue( 't36a no entry', 0, $db->entryCount() );

        // (b) invalid mapper output.
        jrn_reset_options();
        $db        = $this->db();
        $installer = $this->installer( $db );
        $installer->install();
        $uid = $this->uid32( 'b' );
        $this->committedRecord( $db, $uid, 'k-2', [ 'echo' => 'payload' ] );

        $options  = [];
        $provider = $this->providerFor( $this->mapperFor( $this->spec( [ 'currency' => 'USD' ] ) ) );
        $recovery = $this->recovery( $db, $provider, $options );
        $summary  = $recovery->runRecoveryPass( 1000 );
        $this->assertSameValue( 't36b defects 1', 1, $summary['defects'] );
        $this->assertSameValue( 't36b cursor advanced', 1, $options[ FinancialJournalRecovery::OPTION_CURSOR ] );
        $this->assertSameValue( 't36b NOT halted', false, $summary['halted'] );
        $this->assertSameValue( 't36b defect code journal_defect', FinancialJournalLedger::DEFECT_JOURNAL, $db->defectRow( $uid )['defect_code'] );
        $this->assertSameValue( 't36b no entry', 0, $db->entryCount() );
    }

    /** Storage failure during posting: defect recorded, pass HALTED,
     * cursor does NOT advance; the NEXT pass re-processes the same
     * candidate (guarded by the unique barrier) and the success clears
     * the defect ATOMICALLY (row retained). */
    public function t37_recovery_storage_failure_halt_and_retry() {
        jrn_reset_options();
        $db        = $this->db();
        $installer = $this->installer( $db );
        $installer->install();
        $uid = $this->uid32( 'a' );
        $this->committedRecord( $db, $uid, 'k-1', [ 'echo' => 'payload' ] );

        $options  = [];
        $provider = $this->providerFor( $this->mapperFor( $this->spec() ) );
        $recovery = $this->recovery( $db, $provider, $options );

        $db->plan( 'exec', 'sma_financial_journal_lines', 'definite' );
        $summary = $recovery->runRecoveryPass( 1000 );
        $this->assertSameValue( 't37 pass 1 halted', true, $summary['halted'] );
        $this->assertSameValue( 't37 pass 1 reason', 'halted_storage_failure', $summary['reason'] );
        $this->assertSameValue( 't37 pass 1 scanned 1', 1, $summary['scanned'] );
        $this->assertSameValue( 't37 pass 1 posted 0', 0, $summary['posted'] );
        $this->assertSameValue( 't37 pass 1 defect stored', 1, $summary['defects'] );
        $this->assertSameValue( 't37 cursor did NOT advance', 0, isset( $options[ FinancialJournalRecovery::OPTION_CURSOR ] ) ? $options[ FinancialJournalRecovery::OPTION_CURSOR ] : 0 );
        $this->assertSameValue( 't37 defect open', 'open', $db->defectRow( $uid )['status'] );
        $this->assertSameValue( 't37 no entry after halt', 0, $db->entryCount() );

        // Next pass (interval elapsed): the SAME candidate is retried.
        $db->clearPlans();
        $summary2 = $recovery->runRecoveryPass( 2000 );
        $this->assertSameValue( 't37 pass 2 not halted', false, $summary2['halted'] );
        $this->assertSameValue( 't37 pass 2 posted 1', 1, $summary2['posted'] );
        $this->assertSameValue( 't37 pass 2 cursor advanced', 1, $options[ FinancialJournalRecovery::OPTION_CURSOR ] );
        $entry = $this->journal( $db )->entryRowForSourceAttempt( $uid );
        $this->assert( 't37 entry now exists', is_array( $entry ) );
        $this->assertSameValue( 't37 defect CLEARED atomically', 'cleared', $db->defectRow( $uid )['status'] );
        $this->assertSameValue( 't37 defect row RETAINED', 1, $db->defectCount() );
        $this->assert( 't37 cleared_at stamped', $db->defectRow( $uid )['cleared_at'] !== null );
    }

    /** Connection loss during the durable attempt read: the pass aborts
     * SAFELY — no defect write on a dying connection, no blind retry,
     * cursor stays, and the advisory lease is released. */
    public function t38_recovery_connection_loss_aborts_safely() {
        jrn_reset_options();
        $db        = $this->db();
        $installer = $this->installer( $db );
        $installer->install();
        $uid = $this->uid32( 'a' );
        $this->committedRecord( $db, $uid, 'k-1', [ 'echo' => 'payload' ] );

        $options  = [];
        $provider = $this->providerFor( $this->mapperFor( $this->spec() ) );
        $recovery = $this->recovery( $db, $provider, $options );

        $db->plan( 'query', 'sma_financial_attempts', 'ambiguous' );
        $summary = $recovery->runRecoveryPass( 1000 );
        $this->assertSameValue( 't38 pass halted', true, $summary['halted'] );
        $this->assertSameValue( 't38 reason', 'halted_storage_failure', $summary['reason'] );
        $this->assertSameValue( 't38 NO defect written on a dying connection', 0, $summary['defects'] );
        $this->assertSameValue( 't38 cursor stays', 0, isset( $options[ FinancialJournalRecovery::OPTION_CURSOR ] ) ? $options[ FinancialJournalRecovery::OPTION_CURSOR ] : 0 );
        $this->assertSameValue( 't38 no entry', 0, $db->entryCount() );
        $this->assertSameValue( 't38 lease released (finally)', null, $db->sessionLock() );

        // Recovery works once the connection is healthy again.
        $db->clearPlans();
        $summary2 = $recovery->runRecoveryPass( 2000 );
        $this->assertSameValue( 't38 recovery completes later', 1, $summary2['posted'] );
        $this->assertSameValue( 't38 cursor advances then', 1, $options[ FinancialJournalRecovery::OPTION_CURSOR ] );
    }

    /** Batch limit: exactly 50 candidates per pass, ascending sequence;
     * the remainder is processed by the next pass. */
    public function t39_recovery_batch_limit_ascending() {
        jrn_reset_options();
        $db        = $this->db();
        $installer = $this->installer( $db );
        $installer->install();

        $uids = [];
        for ( $i = 1; $i <= 52; $i++ ) {
            $uid    = $this->uid();
            $uids[] = $uid;
            $this->committedRecord( $db, $uid, 'k-' . $i, [ 'echo' => 'payload' ] );
        }

        $options  = [];
        $provider = $this->providerFor( $this->mapperFor( $this->spec() ) );
        $recovery = $this->recovery( $db, $provider, $options );

        $summary = $recovery->runRecoveryPass( 1000 );
        $this->assertSameValue( 't39 pass 1 scanned exactly 50', 50, $summary['scanned'] );
        $this->assertSameValue( 't39 pass 1 posted 50', 50, $summary['posted'] );
        $this->assertSameValue( 't39 pass 1 cursor at record 50', 50, $options[ FinancialJournalRecovery::OPTION_CURSOR ] );
        $this->assertSameValue( 't39 pass 1 posted 50 entries', 50, $db->entryCount() );

        // Ascending: the FIRST processed record holds journal sequence 1.
        $this->assertSameValue( 't39 first-in ascending order', 1, $this->journal( $db )->entryRowForSourceAttempt( $uids[0] )['sequence'] );
        $this->assertSameValue( 't39 fiftieth in ascending order', 50, $this->journal( $db )->entryRowForSourceAttempt( $uids[49] )['sequence'] );
        $this->assertSameValue( 't39 record 51 not yet processed', null, $this->journal( $db )->entryRowForSourceAttempt( $uids[50] ) );

        $summary2 = $recovery->runRecoveryPass( 2000 );
        $this->assertSameValue( 't39 pass 2 scanned 2', 2, $summary2['scanned'] );
        $this->assertSameValue( 't39 pass 2 cursor at record 52', 52, $options[ FinancialJournalRecovery::OPTION_CURSOR ] );
        $this->assertSameValue( 't39 all 52 entries posted', 52, $db->entryCount() );
        $this->assertSameValue( 't39 journal counter 52', 52, $db->seqOf( 'financial_journal_entries' ) );
    }

    /** Manual retry surface (pure mapper + posting only): full outcome
     * matrix — never the handler, never the ledger lifecycle. */
    public function t40_retry_attempt_matrix() {
        jrn_reset_options();
        $db        = $this->db();
        $installer = $this->installer( $db );
        $installer->install();
        $options = [];

        // (a) invalid identity.
        $provider = $this->providerFor( $this->mapperFor( $this->spec() ) );
        $recovery = $this->recovery( $db, $provider, $options );
        $result   = $recovery->retryAttempt( 'nope', 1000 );
        $this->assertSameValue( 't40a invalid identity not retryable', 'not_retryable', $result['outcome'] );
        $this->assertSameValue( 't40a detail', 'invalid attempt identity', $result['detail'] );

        // (b) storage unverified.
        $db->dropTable( JrnFakeDb::PREFIX . 'sma_financial_journal_lines' );
        $result = $recovery->retryAttempt( $this->uid32( 'a' ), 1000 );
        $this->assertSameValue( 't40b unverified storage not retryable', 'not_retryable', $result['outcome'] );
        $this->assertSameValue( 't40b detail', 'journal_storage_unverified', $result['detail'] );
        $installer->install();

        // (c) no terminal record.
        $result = $recovery->retryAttempt( $this->uid32( 'c' ), 1000 );
        $this->assertSameValue( 't40c missing record not retryable', 'not_retryable', $result['outcome'] );
        $this->assertSameValue( 't40c detail', 'no committed terminal record for this attempt', $result['detail'] );

        // (d) unknown operation.
        $uid = $this->uid32( 'a' );
        $this->committedRecord( $db, $uid, 'k-1', [ 'echo' => 'payload' ] );
        $providerUnknown = $this->providerFor( $this->mapperFor( $this->spec() ), [] );
        $recoveryUnknown = $this->recovery( $db, $providerUnknown, $options );
        $result = $recoveryUnknown->retryAttempt( $uid, 1000 );
        $this->assertSameValue( 't40d unknown operation', 'unknown_operation', $result['outcome'] );

        // (e) known but no mapper.
        $providerNoMapper = $this->providerFor( null );
        $recoveryNoMapper = $this->recovery( $db, $providerNoMapper, $options );
        $result = $recoveryNoMapper->retryAttempt( $uid, 1000 );
        $this->assertSameValue( 't40e not applicable', 'not_applicable', $result['outcome'] );

        // (f) happy retry: posts, clears an open defect; then replays.
        $this->journal( $db )->recordDefect( $uid, FinancialJournalLedger::DEFECT_JOURNAL, 'engine posting failure', 900 );
        $result = $recovery->retryAttempt( $uid, 1000 );
        $this->assertSameValue( 't40f retry posts', 'posted', $result['outcome'] );
        $this->assert( 't40f entry exists', is_array( $this->journal( $db )->entryRowForSourceAttempt( $uid ) ) );
        $this->assertSameValue( 't40f defect cleared', 'cleared', $db->defectRow( $uid )['status'] );
        $result = $recovery->retryAttempt( $uid, 2000 );
        $this->assertSameValue( 't40f retry replays exactly-once', 'replayed', $result['outcome'] );
        $this->assertSameValue( 't40f still one entry', 1, $db->entryCount() );

        // (g) throwing mapper on retry → failed + defect (reopened).
        $providerThrow = $this->providerFor( $this->throwingMapper() );
        $recoveryThrow = $this->recovery( $db, $providerThrow, $options );
        $result = $recoveryThrow->retryAttempt( $uid, 3000 );
        $this->assertSameValue( 't40g failed outcome', 'failed', $result['outcome'] );
        $this->assert( 't40g detail names the exception class', strpos( (string) $result['detail'], 'RuntimeException' ) !== false );
        $this->assertSameValue( 't40g defect REOPENED', 'open', $db->defectRow( $uid )['status'] );
        $this->assertSameValue( 't40g retry_count grew', 1, $db->defectRow( $uid )['retry_count'] );
        $this->assertSameValue( 't40g entry untouched', 1, $db->entryCount() );

        // (h) committed attempt WITHOUT durable data → manual review.
        jrn_reset_options();
        $db        = $this->db();
        $installer = $this->installer( $db );
        $installer->install();
        $uid2 = $this->uid32( 'b' );
        $this->committedRecord( $db, $uid2, 'k-2', [ 'broken' => [] ] );
        $options2 = [];
        $recovery2 = $this->recovery( $db, $this->providerFor( $this->mapperFor( $this->spec() ) ), $options2 );
        $result = $recovery2->retryAttempt( $uid2, 1000 );
        $this->assertSameValue( 't40h manual review', 'manual_review', $result['outcome'] );
        $this->assertSameValue( 't40h defect stored', FinancialJournalLedger::DEFECT_MANUAL_REVIEW, $db->defectRow( $uid2 )['defect_code'] );
    }

    /** P7.1-A regression through the SHARED simulator: the durable
     * T-contract lifecycle still behaves byte-faithfully when the
     * Journal tables and scope live in the same database. */
    public function t41_durable_regression_through_shared_fake() {
        jrn_reset_options();
        $db        = $this->db();
        $installer = $this->installer( $db );
        $installer->install();
        $ledger = $this->durable( $db );
        $ledger->verifyStorage();

        $uid    = $this->uid32( 'd' );
        $claim  = $ledger->claimAndCreateAttempt( $uid, 'core.op.test', 'core', 'k-durable', 1, [], 100 );
        $this->assertSameValue( 't41 claim outcome', 'claimed', is_array( $claim ) && isset( $claim['outcome'] ) ? $claim['outcome'] : 'claimed' );
        $ledger->beginExecution( $uid, 100 );
        $ledger->captureOutcome( $uid, [ 'echo' => 'payload' ], 110 );
        $record = $ledger->finalizeAttempt(
            $uid,
            [
                'status'         => 'committed',
                'errorCode'      => '',
                'operationId'    => 'core.op.test',
                'owner'          => 'core',
                'idempotencyKey' => 'k-durable',
                'attempt'        => 1,
                'registryState'  => 'consumed_committed',
                'attemptState'   => 'committed',
            ],
            120
        );
        $this->assertSameValue( 't41 record committed', 'committed', $record->status() );
        $this->assertSameValue( 't41 record sequence 1', 1, $record->sequence() );
        $this->assertSameValue( 't41 records counter 1', 1, $db->seqOf( 'financial_records' ) );
        $this->assertSameValue( 't41 attempt terminal', 'committed', $db->attemptRow( $uid )['state'] );
        $this->assertSameValue( 't41 registry consumed', 'consumed_committed', $db->idempotencyRow( 'k-durable' )['state'] );
        $this->assertSameValue( 't41 outcome captured', true, is_string( $db->attemptRow( $uid )['outcome_json'] ) );

        // The durable lifecycle NEVER touched the Journal scope.
        $this->assertSameValue( 't41 journal counter untouched', 0, $db->seqOf( 'financial_journal_entries' ) );
        $this->assertSameValue( 't41 no journal entries', 0, $db->entryCount() );
        $this->assertSameValue( 't41 no defects', 0, $db->defectCount() );

        // Failed lifecycle releases the key back to free (sequence kept).
        $uid2   = $this->uid32( 'e' );
        $ledger->claimAndCreateAttempt( $uid2, 'core.op.test', 'core', 'k-fail', 1, [], 100 );
        $ledger->beginExecution( $uid2, 100 );
        $failed = $ledger->finalizeAttempt(
            $uid2,
            [
                'status'         => 'failed',
                'errorCode'      => 'execution_failed',
                'operationId'    => 'core.op.test',
                'owner'          => 'core',
                'idempotencyKey' => 'k-fail',
                'attempt'        => 1,
                'registryState'  => 'free',
                'attemptState'   => 'failed_definitive',
            ],
            120
        );
        $this->assertSameValue( 't41 failed record', 'failed', $failed->status() );
        $this->assertSameValue( 't41 registry released', 'free', $db->idempotencyRow( 'k-fail' )['state'] );
        $this->assertSameValue( 't41 failed releases key to free', 'free', $db->idempotencyRow( 'k-fail' )['state'] );

        // A failed outcome does NOT burn the key: a fresh attempt can
        // claim the same key again (deterministic retryable — only
        // committed outcomes consume a key).
        $reclaim = $ledger->claimAndCreateAttempt( $this->uid32( '9' ), 'core.op.test', 'core', 'k-fail', 1, [], 200 );
        $this->assertSameValue( 't41 failed key reclaimable', 'claimed', $reclaim['outcome'] );
    }

    /* @@JRN-SUITE-TESTS */

    /* ==================================================================
     * Summary helpers used by the runner.
     * ============================================================== */
    public function totals() {
        return [ $this->pass, $this->fail ];
    }

    /** Unexpected exception escaping one test method — counted as a FAIL. */
    public function failException( $method, $class ) {
        $this->fail++;
        $this->failures[] = $method . ' (unexpected ' . (string) $class . ')';
    }
}

/* ==========================================================================
 * CLI runner entry (exit 0 = all green, 1 = failures, 2 = wrong env).
 * ======================================================================== */

printf( "SMA Core Financial JOURNAL tests (Phase 7.1-B, WP-free)\n" );
printf( "Contract-simulation tier: NOT real MySQL — see file header.\n" );
printf( "------------------------------------------------------------\n" );

$suite   = new FinancialJournalSuite();
$methods = get_class_methods( $suite );
$ran     = 0;

foreach ( $methods as $method ) {
    if ( preg_match( '/^t\d+_/', (string) $method ) !== 1 ) {
        continue;
    }
    try {
        $suite->$method();
        $ran++;
    } catch ( \Throwable $unexpected ) {
        printf( "  [FAIL] %s — unexpected exception: %s (%s)\n", $method, get_class( $unexpected ), $unexpected->getMessage() );
        $suite->failException( $method, get_class( $unexpected ) );
        $ran++;
    }
}

list( $pass, $fail ) = $suite->totals();

printf( "------------------------------------------------------------\n" );
printf( "Passed: %d, Failed: %d, Total: %d (suite methods run: %d)\n", $pass, $fail, $pass + $fail, $ran );
printf( "Reminder: this suite proves CONTRACT LOGIC against a simulated\n" );
printf( "SQL surface. Real multi-process MySQL guarantees (claim races,\n" );
printf( "1213/1205, disconnect semantics) are NOT proven here.\n" );

if ( $fail > 0 ) {
    exit( SMA_JRN_EXIT_FAILURE );
}
exit( SMA_JRN_EXIT_OK );
