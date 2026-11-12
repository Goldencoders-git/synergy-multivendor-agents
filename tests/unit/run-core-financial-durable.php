<?php
/**
 * Framework-free runner for the P7.1-A Durable FinancialLedger suite.
 *
 * Mirrors the project's CLI test convention (run-core-kernel.php,
 * run-core-financial.php, …): single PHP file, no live WordPress, no
 * network. Exercises the REAL production classes:
 *
 *   SMA\Core\Financial\*        — engine funnel, VO contracts
 *   SMA\Core\Financial\Durable\* — the four-table durable adapter, the
 *                                  schema installer and the typed storage
 *                                  exceptions, driven against a
 *                                  CONTRACT-FAITHFUL in-memory SQL
 *                                  simulator (below).
 *
 * THE SIMULATOR IS NOT MYSQL: it models the documented contract surface —
 * row uniqueness (typed conflicts), transaction atomicity with rollback
 * consuming nothing, guarded zero-row updates, cross-process interleaves
 * (injected between a body's read and insert), and boundary failures
 * ('definite' = statement never applied; 'ambiguous' = COMMIT response
 * lost, possibly after the server processed it). Every test here proves
 * CONTRACT LOGIC only. Real multi-process MySQL guarantees (true claim
 * races, 1213/1205 injection, disconnect semantics) are verified ONLY in
 * the dedicated WordPress/MySQL environment — currently BLOCKED — and
 * are NOT claimed, directly or implicitly, by this suite.
 *
 * @package SMA\Tests\Unit
 */

namespace SMA\Tests\Unit;

use SMA\Core\Access\AccessDecision;
use SMA\Core\Access\PermissionCheckerInterface;
use SMA\Core\Financial\Durable\FinancialClaimConflictException;
use SMA\Core\Financial\Durable\FinancialDbInterface;
use SMA\Core\Financial\Durable\FinancialDurableLedger;
use SMA\Core\Financial\Durable\FinancialSchemaInstaller;
use SMA\Core\Financial\Durable\FinancialStorageException;
use SMA\Core\Financial\Durable\FinancialWpDbAdapter;
use SMA\Core\Financial\FinancialEngine;
use SMA\Core\Financial\FinancialOperation;
use SMA\Core\Financial\FinancialOperationRegistry;
use SMA\Core\Financial\FinancialOperationRequest;
use SMA\Core\Financial\FinancialOperationResult;
use SMA\Core\Identity\IdentityInterface;
use SMA\Core\Logging\Logger;

const SMA_DUR_EXIT_OK      = 0;
const SMA_DUR_EXIT_FAILURE = 1;
const SMA_DUR_EXIT_ENV     = 2;

if ( PHP_SAPI !== 'cli' ) {
    fwrite( STDERR, "CLI only.\n" );
    exit( SMA_DUR_EXIT_ENV );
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

class DurIdentity implements IdentityInterface {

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

class DurAuthorizer implements PermissionCheckerInterface {

    public function requireCapability( $capability, IdentityInterface $identity = null ) {
        if ( $identity === null || ! $identity->isLoggedIn() ) {
            return new AccessDecision( AccessDecision::STATUS_UNAUTHENTICATED, 'no identity' );
        }
        if ( ! is_string( $capability ) || $capability === '' || ! $identity->can( $capability ) ) {
            return new AccessDecision( AccessDecision::STATUS_DENIED, 'capability' );
        }
        return new AccessDecision( AccessDecision::STATUS_ALLOWED, 'capability' );
    }

    /**
     * Transport-channel gate: NOT what the engine consumes. Fail-closed
     * stub to fulfill the P4.2 contract shape.
     */
    public function requireNonceGate( $nonce, $action, $capability, IdentityInterface $identity = null ) {
        if ( $identity === null || ! $identity->isLoggedIn() ) {
            return new AccessDecision( AccessDecision::STATUS_UNAUTHENTICATED, 'no identity' );
        }
        return new AccessDecision( AccessDecision::STATUS_DENIED, 'nonce' );
    }
}

/* WordPress options API surface for the schema-installer tests. */
$GLOBALS['dur_wp_options'] = [];
if ( ! function_exists( 'SMA\Tests\Unit\dur_get_option' ) ) {
    function dur_get_option( $name, $default = false ) {
        return isset( $GLOBALS['dur_wp_options'][ $name ] ) ? $GLOBALS['dur_wp_options'][ $name ] : $default;
    }
    function dur_update_option( $name, $value ) {
        $GLOBALS['dur_wp_options'][ $name ] = $value;
        return true;
    }
    function dur_add_option( $name, $value ) {
        if ( isset( $GLOBALS['dur_wp_options'][ $name ] ) ) {
            return false;
        }
        $GLOBALS['dur_wp_options'][ $name ] = $value;
        return true;
    }
}

/* ==========================================================================
 * Contract-faithful in-memory SQL simulator.
 * ======================================================================== */

/**
 * In-memory financial-database simulator implementing FinancialDbInterface.
 *
 * Atomicity model: begin() captures a SNAPSHOT; writes mutate live state;
 * commit() makes them final (or a plan discards them + throws AMBIGUOUS,
 * optionally KEEPING them when the simulated server had processed the
 * commit); rollback()/unapplied-ambiguous commit restore the snapshot.
 * Rows injected as "another process's committed claim" are stored in an
 * EXTERNAL overlay and SURVIVE this process's rollbacks — that is what
 * models a genuine interleaved winner.
 */
class DurFakeDb implements FinancialDbInterface {

    const PREFIX = 'wp_';

    /** @var array<string,array<string,mixed>> idempotency_key => row */
    private $idempotency = [];

    /** @var array<string,array<string,mixed>> attempt_uid => row */
    private $attempts = [];

    /** @var array<int,array<string,mixed>> sequence => row */
    private $records = [];

    private $seqCounter = 0;

    /** @var array<string,bool> table presence (information_schema view) */
    private $tables = [];

    /* ---- failure-injection plans (consumed once, in order) ---- */
    private $plans = [];

    /** @var array<string,array<string,mixed>> external (cross-process) idempotency rows: key => row */
    private $externalIdempotency = [];

    /** @var array|null configured winner for interleave plans */
    private $interleaveWinner = null;

    /** @var array|null begin() snapshot */
    private $snapshotState = null;

    /** @var int transaction depth */
    private $txDepth = 0;

    /** @var array<int,string> statements executed inside the open transaction */
    private $txStatements = [];

    public function __construct() {
    }

    /* ---- configuration ---- */

    public function plan( $stage, $match, $mode ) {
        $this->plans[] = [ 'stage' => $stage, 'match' => $match, 'mode' => $mode ];
    }

    public function clearPlans() {
        $this->plans = [];
    }

    public function setInterleaveWinner( array $winner ) {
        $this->interleaveWinner = $winner;
    }

    public function dropTable( $name ) {
        unset( $this->tables[ strtolower( $name ) ] );
    }

    /**
     * Force a registry row's state/uid (focused state-guard tests only):
     * simulates external processes having moved the row out of `reserved`
     * (e.g. a controlled release) between the engine's lock-free reads.
     */
    public function forceRegistryState( $key, $state, $uid, $sequence = null ) {
        $this->idempotency[ (string) $key ] = [
            'state'       => (string) $state,
            'attempt_uid' => (string) $uid,
            'sequence'    => $sequence,
        ];
    }

    /* ---- inspection ---- */

    public function seqCounter() {
        return $this->seqCounter;
    }

    public function idempotencyRow( $key ) {
        return isset( $this->idempotency[ $key ] ) ? $this->idempotency[ $key ] : null;
    }

    public function attemptRow( $uid ) {
        return isset( $this->attempts[ $uid ] ) ? $this->attempts[ $uid ] : null;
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

    public function externalCount() {
        return count( $this->externalIdempotency );
    }

    /* ---- FinancialDbInterface ---- */

    public function prefix() {
        return self::PREFIX;
    }

    public function query( $sql, array $params = array() ) {
        $sql    = (string) $sql;
        $params = array_values( $params );

        if ( $this->txDepth > 0 ) {
            $this->txStatements[] = $sql;
        }

        if ( strpos( $sql, 'information_schema.tables' ) !== false ) {
            $rows = [];
            foreach ( array_keys( $this->tables ) as $name ) {
                $rows[] = [ 'table_name' => $name ];
                $rows[] = [ 'TABLE_NAME' => $name ];
            }
            return $rows;
        }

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
                usort( $out, [ $this, 'sortBySequence' ] );
                return $out;
            }
            if ( ! isset( $params[0] ) ) {
                // attemptsForState(null): whole-table listing.
                $out = array_values( $this->attempts );
                usort( $out, [ $this, 'sortBySequence' ] );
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
                usort( $out, [ $this, 'sortBySequence' ] );
                return $out;
            }
            $uid = (string) $params[0];
            if ( isset( $this->attempts[ $uid ] ) ) {
                return [ $this->attempts[ $uid ] ];
            }
            return [];
        }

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
            usort( $rows, [ $this, 'sortBySequence' ] );
            if ( strpos( $sql, 'LIMIT 1' ) !== false ) {
                $rows = array_slice( $rows, 0, 1 );
            }
            return $rows;
        }

        if ( strpos( $sql, self::PREFIX . 'sma_financial_sequence' ) !== false ) {
            return [ [ 'last_sequence' => (string) $this->seqCounter ] ];
        }

        throw new FinancialStorageException( 'simulator: unmodeled query [' . $this->signature( $sql ) . ']', FinancialStorageException::OUTCOME_DEFINITE );
    }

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

            if ( strpos( $sql, self::PREFIX . 'sma_financial_idempotency' ) !== false ) {
                if ( $ignore ) {
                    return 0; // predictor seeding: no duplicate modeling
                }
                // Claim-race interleave injection.
                if ( $this->consumeInterleave( $sql ) ) {
                    $winner = $this->interleaveWinner;
                    $simKey = $winner !== null ? (string) $winner['key'] : 'winner-key';
                    $this->externalIdempotency[ $simKey ] = $winner !== null
                        ? [
                            'state'       => (string) $winner['state'],
                            'attempt_uid' => (string) $winner['uid'],
                            'sequence'    => $winner['sequence'],
                        ]
                        : [ 'state' => 'reserved', 'attempt_uid' => str_repeat( 'f', 32 ), 'sequence' => null ];
                    throw new FinancialClaimConflictException( 'simulated concurrent claim conflict', null, 1062 );
                }
                $key = (string) $params[0];
                if ( isset( $this->idempotency[ $key ] ) || isset( $this->externalIdempotency[ $key ] ) ) {
                    throw new FinancialClaimConflictException( 'duplicate idempotency claim', null, 1062 );
                }
                // VALUES ( ?, 'reserved', ?, NULL, ?, ? )
                $this->idempotency[ $key ] = [
                    'state'       => 'reserved',
                    'attempt_uid' => (string) $params[1],
                    'sequence'    => null,
                ];
                return 1;
            }

            if ( strpos( $sql, self::PREFIX . 'sma_financial_sequence' ) !== false ) {
                if ( $this->seqCounter > 0 ) {
                    return 0; // INSERT IGNORE: row already present
                }
                return 1; // seeded (counter stays 0)
            }

            if ( strpos( $sql, self::PREFIX . 'sma_financial_attempts' ) !== false ) {
                // Distinguish by PARAM COUNT: keyed = 9, keyless = 8.
                if ( count( $params ) === 8 ) {
                    // Keyless: (uid, op, owner, attempt, ctx, hist, created, updated)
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

            throw new FinancialStorageException( 'simulator: unmodeled insert', FinancialStorageException::OUTCOME_DEFINITE );
        }

        if ( strpos( $sql, 'UPDATE' ) === 0 ) {
            if ( strpos( $sql, self::PREFIX . 'sma_financial_idempotency' ) !== false ) {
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
                    // T3 registry final: (state, sequence, now, key, uid)
                    // WHERE key + uid AND state = 'reserved' (mirrors the
                    // production WHERE predicate exactly).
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

            if ( strpos( $sql, self::PREFIX . 'sma_financial_attempts' ) !== false ) {
                return $this->execAttemptsUpdate( $sql, $params );
            }

            if ( strpos( $sql, self::PREFIX . 'sma_financial_sequence' ) !== false ) {
                if ( $this->seqCounter < 0 ) {
                    throw new FinancialStorageException( 'simulator: corrupted allocator', FinancialStorageException::OUTCOME_DEFINITE );
                }
                $this->seqCounter = $this->seqCounter + 1;
                return 1;
            }

            throw new FinancialStorageException( 'simulator: unmodeled update', FinancialStorageException::OUTCOME_DEFINITE );
        }

        throw new FinancialStorageException( 'simulator: unmodeled statement [' . $this->signature( $sql ) . ']', FinancialStorageException::OUTCOME_DEFINITE );
    }

    /**
     * Attempt-row updates, in the exact statement shapes the adapter emits.
     */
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
            // closeAbandonedPreparedAttempt attempt-final: (state, now,
            // history, uid) guarded on prepared.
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
            // T3 attempt final + unresolved marking: (state, now, history,
            // uid) guarded on executing.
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

    public function begin() {
        if ( $this->txDepth === 0 ) {
            $this->snapshotState = [
                'idempotency' => $this->idempotency,
                'attempts'    => $this->attempts,
                'records'     => $this->records,
                'seqCounter'  => $this->seqCounter,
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
        $this->restoreSnapshot();
    }

    /**
     * A rolled-back transaction never consumed a sequence or a claim:
     * restore the pre-transaction snapshot, then re-apply EXTERNAL rows
     * (other processes' committed state is unaffected by our rollback).
     */
    private function restoreSnapshot() {
        if ( $this->snapshotState === null ) {
            return;
        }
        $this->idempotency = $this->snapshotState['idempotency'];
        $this->attempts    = $this->snapshotState['attempts'];
        $this->records     = $this->snapshotState['records'];
        $this->seqCounter  = $this->snapshotState['seqCounter'];
        $this->tables      = $this->snapshotState['tables'];
        $this->snapshotState = null;
        foreach ( $this->externalIdempotency as $key => $row ) {
            $this->idempotency[ $key ] = $row;
        }
    }

    public function reconnect() {
        // Single simulated connection: identity-preserving no-op.
    }

    public function transactionInventoryProbe() {
        return true;
    }

    public function openTransactionsCount() {
        return 0;
    }

    /* ---- internals ---- */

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
        // Keyless (idempotency_key NULL): (seq, op, owner, status, error, attempt, uid, recorded).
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
     * Consume a remaining commit-boundary plan whose match hits any
     * statement executed inside the closing transaction. Modes:
     *   ambiguous          COMMIT response lost, NOT applied → rollback discards.
     *   ambiguous_applied  COMMIT processed, response lost   → writes STAY.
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
            $this->restoreSnapshot(); // unapplied → rollback semantics (externals re-applied)
            throw new FinancialStorageException( 'simulated lost commit response (unapplied)', FinancialStorageException::OUTCOME_AMBIGUOUS );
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

    private function consumeInterleave( $sql ) {
        foreach ( $this->plans as $index => $plan ) {
            if ( $plan['stage'] !== 'interleave' || $plan['mode'] !== 'external_winner' ) {
                continue;
            }
            unset( $this->plans[ $index ] );
            return true;
        }
        return false;
    }

    private function signature( $sql ) {
        return substr( preg_replace( '/\s+/', ' ', trim( $sql ) ), 0, 80 );
    }

    private function sortBySequence( $a, $b ) {
        $seqA = isset( $a['sequence'] ) ? (int) $a['sequence'] : 0;
        $seqB = isset( $b['sequence'] ) ? (int) $b['sequence'] : 0;

        return $seqA - $seqB;
    }
}

/* ==========================================================================
 * mysqli/wpdb doubles for the ADAPTER-LEVEL failure-path tests (D1/D2).
 * No live MySQL: the subclass overrides prepare() so no connection is
 * ever attempted; the internal mysqli state is never touched.
 * ======================================================================== */

class DurMysqliStub extends \mysqli {

    /** @var string|null 'exception' (report-strict simulation) | 'false' (classic failure) */
    public $planFailure = null;

    public function __construct() {
        // Zero-arg parent ctor: creates an INITIALIZED but UNCONNECTED
        // mysqli object (verified: thread_id/host_info throw "Property
        // access is not allowed yet", connect_errno 0 — no connection
        // is attempted, so the suite stays WP-free and network-free).
        // Skipping the parent ctor entirely would leave the internal
        // state "never constructed", where even errno reads throw
        // "object is already closed" on PHP 8.x — which the adapter's
        // failure branches legitimately read for diagnostics.
        parent::__construct();
    }

    #[\ReturnTypeWillChange]
    public function prepare( $sql ) {
        if ( $this->planFailure === 'exception' ) {
            throw new \mysqli_sql_exception( 'simulated strict-mode prepare failure', 2006 );
        }
        if ( $this->planFailure === 'false' ) {
            return false;
        }

        return parent::prepare( $sql ); // unreachable in these tests
    }
}

class DurWpdbStub {

    /** @var string */
    public $prefix = 'wp_';

    /** @var \mysqli */
    public $dbh;
}

/* ==========================================================================
 * Handler double: records every invocation with its correlated uid.
 * ======================================================================== */

class DurHandler {    /** @var int */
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
 * The P7.1-A suite.
 *   CONTRACT SIMULATION ONLY: DurFakeDb models the documented SQL surface
 *   (uniqueness, atomicity, guarded updates, injected boundary failures,
 *   injected cross-process interleaves). NOT a real-MySQL proof.
 * ======================================================================== */

class FinancialDurableSuite {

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
        return new DurFakeDb();
    }

    private function ledger( DurFakeDb $db, $settleSeconds = null, $preparedStale = null ) {
        return new FinancialDurableLedger( $db, $this->clockFn(), $settleSeconds, $preparedStale );
    }

    /**
     * Durable-mode engine with one registered operation: id
     * 'core.op.test', owner 'core', capability 'fin_do'.
     *
     * @return array{0:FinancialEngine,1:DurHandler}
     */
    private function engine( DurFakeDb $db, DurHandler $handler = null, $settleSeconds = null, $preparedStale = null ) {
        $handler  = $handler !== null ? $handler : new DurHandler();
        $registry = new FinancialOperationRegistry();
        $ledger   = $this->ledger( $db, $settleSeconds, $preparedStale );
        $engine   = new FinancialEngine(
            new DurAuthorizer(),
            null,
            null,
            $registry,
            $this->clockFn(),
            $ledger
        );
        $registry->openClaim( 'core' );
        $registry->add(
            new FinancialOperation(
                'core.op.test',
                'fin_do',
                [ $handler, 'execute' ]
            )
        );
        $registry->closeClaim();

        return [ $engine, $handler ];
    }

    private function request( $key = 'k-payload', $userId = 7, array $caps = [ 'fin_do' => true ], array $ctx = [] ) {
        return new FinancialOperationRequest( new DurIdentity( $userId, $caps ), $ctx, $key );
    }

    private function uid32( $char = 'a' ) {
        return str_repeat( $char, 32 );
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

    /* ------------------------------------------------------------------
     * Tests.
     * --------------------------------------------------------------- */

    /** Fresh keyed claim → T1..T3 commit lives at sequence 1; the handler
     * is invoked exactly once with the stable attemptUid; registry reads
     * consumed_committed. */
    public function t01_fresh_claim_commit_lifecycle() {
        $db     = $this->db();
        list( $engine, $handler ) = $this->engine( $db );
        $result = $engine->execute( $this->request(), 'core.op.test' );

        $this->assertSameValue( 't01 committed status', 'committed', $result->status() );
        $this->assertSameValue( 't01 committed() true', true, $result->committed() );
        $this->assertSameValue( 't01 handler executed once', 1, $handler->calls );
        $this->assertSameValue( 't01 data map carried', [ 'echo' => 'payload' ], $result->data() );
        $this->assertHexUid( 't01 result uid is 32-hex', $result->attemptUid() );
        $this->assertSameValue( 't01 uid flowed to handler', $result->attemptUid(), $handler->uids[0] );
        $this->assertSameValue( 't01 sequence allocated from 1', 1, $result->originalSequence() );
        $this->assertSameValue( 't01 counter advanced to 1', 1, $db->seqCounter() );

        $record = $db->recordRow( 1 );
        $this->assertSameValue( 't01 record status committed', 'committed', $record['status'] );
        $this->assertSameValue( 't01 record uid correlated', $result->attemptUid(), $record['attempt_uid'] );
        $this->assertSameValue( 't01 record key persisted', 'k-payload', $record['idempotency_key'] );

        $attempt = $db->attemptRow( $result->attemptUid() );
        $this->assertSameValue( 't01 attempt final committed', 'committed', $attempt['state'] );
        $this->assertSameValue( 't01 outcome captured', true, is_string( $attempt['outcome_json'] ) );

        $registryRow = $db->idempotencyRow( 'k-payload' );
        $this->assertSameValue( 't01 registry consumed_committed', 'consumed_committed', $registryRow['state'] );
        $this->assertSameValue( 't01 registry sequence 1', 1, $registryRow['sequence'] );
    }

    /** A committed key is consumed for replay: duplicate_refused references
     * the ORIGINAL commit sequence and the handler is never re-run. */
    public function t02_duplicate_refusal_references_original_sequence_no_rerun() {
        $db = $this->db();
        list( $engine, $handler ) = $this->engine( $db );
        $engine->execute( $this->request(), 'core.op.test' );

        $second = $engine->execute( $this->request(), 'core.op.test' );
        $this->assertSameValue( 't02 duplicate_refused status', 'duplicate_refused', $second->status() );
        $this->assertSameValue( 't02 handler not re-executed', 1, $handler->calls );
        $this->assertSameValue( 't02 references original sequence 1', 1, $second->originalSequence() );
        $this->assertHexUid( 't02 refusal carries fresh uid', $second->attemptUid() );

        $firstUid = $db->recordRow( 1 )['attempt_uid'];
        $this->assertSameValue( 't02 uid differs per attempt', true, $second->attemptUid() !== $firstUid );

        $this->assertSameValue( 't02 exactly two records (commit + refusal)', 2, $db->recordCount() );
        $refusal = $db->recordRow( 2 );
        $this->assertSameValue( 't02 refusal record status', 'duplicate_refused', $refusal['status'] );
        $this->assertSameValue( 't02 refusal uid correlated', $second->attemptUid(), $refusal['attempt_uid'] );
    }

    /** A definitive handler failure terminalizes the approved failed
     * triple (failed ↔ failed_definitive ↔ free) and the same key is
     * reclaimable with contiguous sequences. */
    public function t03_failed_attempt_releases_key_and_sequences_stay_contiguous() {
        $db      = $this->db();
        $handler = new DurHandler();
        $handler->throwClass = 'RuntimeException';
        list( $engine, $handler ) = $this->engine( $db, $handler );

        $first = $engine->execute( $this->request(), 'core.op.test' );
        $this->assertSameValue( 't03 first failed status', 'failed', $first->status() );
        $this->assertSameValue( 't03 execution_failed code', 'execution_failed', $first->errorCode() );
        $this->assertSameValue( 't03 handler ran and threw', 1, $handler->calls );

        $record = $db->recordRow( 1 );
        $this->assertSameValue( 't03 failed record at seq 1', 'failed', $record['status'] );
        $attempt = $db->attemptRow( $first->attemptUid() );
        $this->assertSameValue( 't03 attempt failed_definitive', 'failed_definitive', $attempt['state'] );
        $this->assertSameValue( 't03 registry released to free', 'free', $db->idempotencyRow( 'k-payload' )['state'] );

        $handler->throwClass = null;
        $second = $engine->execute( $this->request(), 'core.op.test' );
        $this->assertSameValue( 't03 second attempt committed', 'committed', $second->status() );
        $this->assertSameValue( 't03 sequence contiguous (1,2)', 2, $second->originalSequence() );
        $this->assertSameValue( 't03 handler ran again (reclaim)', 2, $handler->calls );
        $this->assertSameValue( 't03 registry consumed_committed again', 'consumed_committed', $db->idempotencyRow( 'k-payload' )['state'] );
    }

    /** A key held reserved by ANOTHER attempt is answered with the
     * controlled no-execution response: no execution, no registry churn. */
    public function t04_reserved_key_controlled_no_execution() {
        $db = $this->db();
        $holderLedger = $this->ledger( $db );
        $holderUid = $this->uid32( 'e' );
        $claim = $holderLedger->claimAndCreateAttempt( $holderUid, 'core.op.test', 'other-owner', 'k-held', 1, [] );
        $this->assertSameValue( 't04 holder claimed', 'claimed', $claim['outcome'] );

        list( $engine, $handler ) = $this->engine( $db );
        $result = $engine->execute( $this->request( 'k-held' ), 'core.op.test' );
        $this->assertSameValue( 't04 reserved status', 'reserved', $result->status() );
        $this->assertSameValue( 't04 reserved_unresolved code', 'reserved_unresolved', $result->errorCode() );
        $this->assertSameValue( 't04 no execution', 0, $handler->calls );
        $this->assertSameValue( 't04 registry untouched (holder uid)', $holderUid, $db->idempotencyRow( 'k-held' )['attempt_uid'] );
        $this->assertSameValue( 't04 exactly one refusal record', 1, $db->recordCount() );
        $refusal = $db->recordRow( 1 );
        $this->assertSameValue( 't04 refusal reserved status', 'reserved', $refusal['status'] );
        $this->assertSameValue( 't04 refusal uid is ours', $result->attemptUid(), $refusal['attempt_uid'] );
    }

    /** Simulated claim RACE (injected interleave, contract-tier only): the
     * loser's transaction rolls back and the injected concurrent winner's
     * row survives; the loser re-reads and responds on the winner's state. */
    public function t05_claim_race_external_losers() {
        // (a) winner still reserved → the loser refuses with reserved_unresolved.
        $db = $this->db();
        $db->setInterleaveWinner( [
            'key'      => 'k-race-reserved',
            'uid'      => $this->uid32( 'c' ),
            'state'    => 'reserved',
            'sequence' => null,
        ] );
        $db->plan( 'interleave', '', 'external_winner' );
        list( $engine, $handler ) = $this->engine( $db );
        $result = $engine->execute( $this->request( 'k-race-reserved' ), 'core.op.test' );
        $this->assertSameValue( 't05a reserved refined response', 'reserved', $result->status() );
        $this->assertSameValue( 't05a no execution', 0, $handler->calls );
        $this->assertSameValue( 't05a winner keeps the claim', $this->uid32( 'c' ), $db->idempotencyRow( 'k-race-reserved' )['attempt_uid'] );

        // (b) winner already committed → duplicate_refused WITH its sequence.
        $db2 = $this->db();
        $db2->setInterleaveWinner( [
            'key'      => 'k-race-committed',
            'uid'      => $this->uid32( 'd' ),
            'state'    => 'consumed_committed',
            'sequence' => 7,
        ] );
        $db2->plan( 'interleave', '', 'external_winner' );
        list( $engine2, $handler2 ) = $this->engine( $db2 );
        $dup = $engine2->execute( $this->request( 'k-race-committed' ), 'core.op.test' );
        $this->assertSameValue( 't05b duplicate_refused status', 'duplicate_refused', $dup->status() );
        $this->assertSameValue( 't05b references winner sequence 7', 7, $dup->originalSequence() );
        $this->assertSameValue( 't05b no execution', 0, $handler2->calls );
    }

    /** Keyless lifecycle: no registry involvement; each execute() is an
     * independent attempt; identity protection is uq_attempt_uid. */
    public function t06_keyless_lifecycle() {
        $db = $this->db();
        list( $engine, $handler ) = $this->engine( $db );
        $first = $engine->execute( $this->request( null ), 'core.op.test' );
        $this->assertSameValue( 't06 first committed', 'committed', $first->status() );
        $this->assertSameValue( 't06 keyless uid 32-hex', true, preg_match( '/^[a-f0-9]{32}$/', (string) $first->attemptUid() ) === 1 );
        $attempt = $db->attemptRow( $first->attemptUid() );
        $this->assertSameValue( 't06 attempt is keyless', true, $attempt['idempotency_key'] === null || $attempt['idempotency_key'] === '' );
        $this->assertSameValue( 't06 no registry row', 0, $db->externalCount() );

        $second = $engine->execute( $this->request( null ), 'core.op.test' );
        $this->assertSameValue( 't06 keyless replays execute again', 'committed', $second->status() );
        $this->assertSameValue( 't06 handler executed twice', 2, $handler->calls );
        $this->assertSameValue( 't06 second uid differs', true, $second->attemptUid() !== $first->attemptUid() );
        $this->assertSameValue( 't06 sequences contiguous', 2, $second->originalSequence() );
    }

    /** T1 ambiguous COMMIT, unapplied: fresh-connection probe proves the
     * full rollback (attempt row absent) → SQL-only retry claims cleanly,
     * consumed nothing (no lost sequence, no lost registration). */
    public function t07_ambiguous_t1_unapplied_retry_claims() {
        $db = $this->db();
        $db->plan( 'commit', 'INSERT INTO wp_sma_financial_idempotency', 'ambiguous' );
        list( $engine, $handler ) = $this->engine( $db );
        $result = $engine->execute( $this->request(), 'core.op.test' );
        $this->assertSameValue( 't07 committed after retry', 'committed', $result->status() );
        $this->assertSameValue( 't07 handler invoked once', 1, $handler->calls );
        $this->assertSameValue( 't07 sequence 1 (no gap)', 1, $result->originalSequence() );
        $this->assertSameValue( 't07 one attempt row only', 1, $db->attemptCount() );
        $this->assertSameValue( 't07 one terminal record', 1, $db->recordCount() );
        $this->assertSameValue( 't07 registry consumed_committed', 'consumed_committed', $db->idempotencyRow( 'k-payload' )['state'] );
    }

    /** T1 ambiguous COMMIT, APPLIED (server processed it): the probe finds
     * the attempt row → lifecycle proceeds WITHOUT re-claiming; exactly
     * one terminal record. */
    public function t08_ambiguous_t1_applied_probe_proceeds() {
        $db = $this->db();
        $db->plan( 'commit', 'INSERT INTO wp_sma_financial_idempotency', 'ambiguous_applied' );
        list( $engine, $handler ) = $this->engine( $db );
        $result = $engine->execute( $this->request(), 'core.op.test' );
        $this->assertSameValue( 't08 committed', 'committed', $result->status() );
        $this->assertSameValue( 't08 one record (never two)', 1, $db->recordCount() );
        $this->assertSameValue( 't08 one attempt row', 1, $db->attemptCount() );
        $this->assertSameValue( 't08 record is the commit', 'committed', $db->recordRow( 1 )['status'] );
        $this->assertSameValue( 't08 registry consumed_committed', 'consumed_committed', $db->idempotencyRow( 'k-payload' )['state'] );
    }

    /** T2 (execution lease) ambiguous COMMIT, unapplied: the engine probes
     * `prepared` → SQL-only retry of T2; the lease then commits and the
     * lifecycle completes committed. */
    public function t09_ambiguous_t2_unapplied_retry() {
        $db = $this->db();
        $db->plan( 'commit', "SET state = 'executing'", 'ambiguous' );
        list( $engine, $handler ) = $this->engine( $db );
        $result = $engine->execute( $this->request(), 'core.op.test' );
        $this->assertSameValue( 't09 committed after T2 retry', 'committed', $result->status() );
        $this->assertSameValue( 't09 handler invoked once', 1, $handler->calls );
        $this->assertSameValue( 't09 attempt final committed', 'committed', $db->attemptRow( $result->attemptUid() )['state'] );
        $this->assertSameValue( 't09 lease was set', true, (int) $db->attemptRow( $result->attemptUid() )['lease_until'] > 0 );
    }

    /** T2 ambiguous COMMIT, APPLIED: the probe finds `executing` → the
     * lifecycle proceeds without re-running T2. */
    public function t10_ambiguous_t2_applied_probe_proceeds() {
        $db = $this->db();
        $db->plan( 'commit', "SET state = 'executing'", 'ambiguous_applied' );
        list( $engine, $handler ) = $this->engine( $db );
        $result = $engine->execute( $this->request(), 'core.op.test' );
        $this->assertSameValue( 't10 committed', 'committed', $result->status() );
        $this->assertSameValue( 't10 handler invoked once', 1, $handler->calls );
        $this->assertSameValue( 't10 one record', 1, $db->recordCount() );
    }

    /** T3 ambiguous COMMIT, APPLIED (the terminalization DID land): full
     * reconcile settles from the existing record — the result is
     * committed and there is never a second record. */
    public function t11_ambiguous_applied_t3_reconciles_committed() {
        $db = $this->db();
        $db->plan( 'commit', 'SET state = ?, sequence', 'ambiguous_applied' );
        list( $engine, $handler ) = $this->engine( $db );
        $result = $engine->execute( $this->request(), 'core.op.test' );
        $this->assertSameValue( 't11 committed status', 'committed', $result->status() );
        $this->assertSameValue( 't11 exactly one record', 1, $db->recordCount() );
        $this->assertSameValue( 't11 sequence 1 from the record', 1, $result->originalSequence() );
        $this->assertSameValue( 't11 data preserved through reconcile', [ 'echo' => 'payload' ], $result->data() );
        $this->assertSameValue( 't11 attempt terminal', 'committed', $db->attemptRow( $result->attemptUid() )['state'] );
        $this->assertSameValue( 't11 registry consumed_committed', 'consumed_committed', $db->idempotencyRow( 'k-payload' )['state'] );

        // Replay consults the reconciled registry: duplicate without rerun.
        $dup = $engine->execute( $this->request(), 'core.op.test' );
        $this->assertSameValue( 't11 replay duplicate_refused', 'duplicate_refused', $dup->status() );
        $this->assertSameValue( 't11 replay references seq 1', 1, $dup->originalSequence() );
        $this->assertSameValue( 't11 still one record (refusal record aside)', 2, $db->recordCount() );
    }

    /** T3 budget exhausted on persistent definite failures: the attempt
     * PARKS (recovery_required), the reservation is KEPT, no terminal
     * record is fabricated, and the allocator consumed nothing (proved by
     * the rolled-back transactions). */
    public function t12_t3_budget_exhaustion_parks_without_record() {
        $db = $this->db();
        $db->plan( 'commit', 'SET state = ?, sequence', 'ambiguous' );
        $db->plan( 'commit', 'SET state = ?, sequence', 'ambiguous' );
        $db->plan( 'commit', 'SET state = ?, sequence', 'ambiguous' );
        list( $engine, $handler ) = $this->engine( $db );
        $result = $engine->execute( $this->request(), 'core.op.test' );
        $this->assertSameValue( 't12 outcome unknown status', 'outcome_unknown', $result->status() );
        $this->assertSameValue( 't12 storage_failure code', 'storage_failure', $result->errorCode() );
        $this->assertSameValue( 't12 handler RAN (parked, not re-run)', 1, $handler->calls );
        $this->assertSameValue( 't12 NO terminal record', 0, $db->recordCount() );
        $this->assertSameValue( 't12 allocator consumed nothing (rollback)', 0, $db->seqCounter() );
        $this->assertSameValue( 't12 attempt parked recovery_required', 'recovery_required', $db->attemptRow( $result->attemptUid() )['state'] );
        $this->assertSameValue( 't12 reservation KEPT (invariant 5)', 'reserved', $db->idempotencyRow( 'k-payload' )['state'] );
    }

    /** T2b outcome capture fails definitively: the handler RAN, its effect
     * is unprovable → parked outcome_unknown; reservation kept; never a
     * fabricated committed record. */
    public function t13_uncaptured_outcome_parks() {
        $db = $this->db();
        $db->plan( 'exec', 'SET outcome_json', 'definite' );
        list( $engine, $handler ) = $this->engine( $db );
        $result = $engine->execute( $this->request(), 'core.op.test' );
        $this->assertSameValue( 't13 outcome unknown status', 'outcome_unknown', $result->status() );
        $this->assertSameValue( 't13 no terminal record', 0, $db->recordCount() );
        $this->assertSameValue( 't13 attempt recovery_required', 'recovery_required', $db->attemptRow( $result->attemptUid() )['state'] );
        $this->assertSameValue( 't13 reservation kept', 'reserved', $db->idempotencyRow( 'k-payload' )['state'] );
        $this->assertSameValue( 't13 no allocation', 0, $db->seqCounter() );
    }

    /** Safe recovery of a stale `prepared` attempt (handler provably never
     * invoked): approved failed triple with 'recovered_no_effect', then
     * the key is reclaimable by a fresh claim. */
    public function t14_prepared_abandoned_recovery_closes_then_key_reclaimable() {
        $db = $this->db();
        $ledger = $this->ledger( $db, null, 30 ); // preparedStale = 30s
        $victimUid = $this->uid32( 'b' );
        $ledger->claimAndCreateAttempt( $victimUid, 'core.op.test', 'core', 'k-stale', 1, [], 100 );

        $managed = $ledger->recoverStaleAttempts( 1000 );
        $this->assertSameValue( 't14 exactly one managed action', 1, count( $managed ) );
        $this->assertSameValue( 't14 action closed_no_effect', 'closed_no_effect', $managed[0]['action'] );

        $record = $db->recordRow( 1 );
        $this->assertSameValue( 't14 record failed', 'failed', $record['status'] );
        $this->assertSameValue( 't14 reason recovered_no_effect', 'recovered_no_effect', $record['error_code'] );
        $this->assertSameValue( 't14 attempt failed_definitive', 'failed_definitive', $db->attemptRow( $victimUid )['state'] );
        $registryRow = $db->idempotencyRow( 'k-stale' );
        $this->assertSameValue( 't14 registry free', 'free', $registryRow['state'] );

        // Budget check: recovery consumed exactly one sequence (no gaps).
        $this->assertSameValue( 't14 allocator at 1', 1, $db->seqCounter() );

        $claim = $ledger->claimAndCreateAttempt( $this->uid32( 'f' ), 'core.op.test', 'core', 'k-stale', 1, [], 1100 );
        $this->assertSameValue( 't14 key reclaimable', 'claimed', $claim['outcome'] );
        $this->assertSameValue( 't14 new attempt owns the key', $this->uid32( 'f' ), $db->idempotencyRow( 'k-stale' )['attempt_uid'] );
    }

    /** Recovery of an `executing` attempt whose outcome WAS durably
     * captured: SQL-only finalization to the approved committed triple —
     * the handler is never re-invoked. */
    public function t15_recovery_finalizes_captured_committed_outcome() {
        $db = $this->db();
        $ledger = $this->ledger( $db );
        $uid = $this->uid32( '9' );
        $ledger->claimAndCreateAttempt( $uid, 'core.op.test', 'core', 'k-recover', 1, [], 100 );
        $ledger->beginExecution( $uid, 100 );
        $ledger->captureOutcome( $uid, [ 'echo' => 'payload' ], 100 );

        $managed = $ledger->recoverStaleAttempts( 500 ); // lease_until = 400 <= 500
        $this->assertSameValue( 't15 finalized_committed', 'finalized_committed', $managed[0]['action'] );
        $record = $db->recordRow( 1 );
        $this->assertSameValue( 't15 committed record', 'committed', $record['status'] );
        $this->assertSameValue( 't15 uid correlated', $uid, $record['attempt_uid'] );
        $this->assertSameValue( 't15 attempt committed', 'committed', $db->attemptRow( $uid )['state'] );
        $registryRow = $db->idempotencyRow( 'k-recover' );
        $this->assertSameValue( 't15 consumed_committed', 'consumed_committed', $registryRow['state'] );
        $this->assertSameValue( 't15 registry sequence 1', 1, $registryRow['sequence'] );
    }

    /** Explicit uncertainty (recovery_required / outcome_unknown) is
     * ONLY listed by recovery — never auto-resolved, never auto-released. */
    public function t16_uncertainty_listed_never_auto_resolved() {
        $db = $this->db();
        $db->plan( 'exec', 'SET outcome_json', 'definite' );
        list( $engine, $handler ) = $this->engine( $db );
        $result = $engine->execute( $this->request(), 'core.op.test' ); // parks as recovery_required
        $this->assertSameValue( 't16 setup parked', 'outcome_unknown', $result->status() );
        $before = $db->attemptRow( $result->attemptUid() );

        $ledger = $this->ledger( $db );
        // Recovery clock must be past the attempt's wall-clock lease
        // (beginExecution lease = ledger clock + LEASE_SECONDS).
        $managed = $ledger->recoverStaleAttempts( 9999000000 );
        $this->assertSameValue( 't16 listed_unresolvable', 'listed_unresolvable', $managed[0]['action'] );
        $after = $db->attemptRow( $result->attemptUid() );
        $this->assertSameValue( 't16 state unchanged', $before['state'], $after['state'] );
        $this->assertSameValue( 't16 still no record', 0, $db->recordCount() );
        $this->assertSameValue( 't16 reservation still kept', 'reserved', $db->idempotencyRow( 'k-payload' )['state'] );
    }

    /** Schema lifecycle + structural verifyStorage fail-closed. */
    public function t17_installer_and_verify_fail_closed() {
        $options = [];
        $db = $this->db();
        $installer = new FinancialSchemaInstaller(
            $db,
            function ( $name, $default = false ) use ( &$options ) {
                return isset( $options[ $name ] ) ? $options[ $name ] : $default;
            },
            function ( $name, $value ) use ( &$options ) {
                $options[ $name ] = (string) $value;

                return true;
            },
            function ( $name, $value ) use ( &$options ) {
                if ( isset( $options[ $name ] ) ) {
                    return false;
                }
                $options[ $name ] = (string) $value;

                return true;
            }
        );
        $ledger = $this->ledger( $db );

        // (a) Nothing installed: verifyStorage must fail closed.
        $missing = false;
        try {
            $ledger->verifyStorage();
        } catch ( FinancialStorageException $e ) {
            $missing = $e->outcome() === FinancialStorageException::OUTCOME_DEFINITE;
        }
        $this->assertSameValue( 't17a verify fails closed on missing tables', true, $missing );
        $this->assertSameValue( 't17a not installed', false, $installer->isInstalled() );

        // (b) A failed install NEVER sets the marker (no durable mode).
        $db->plan( 'exec', 'wp_sma_financial_records', 'definite' );
        $this->assertSameValue( 't17b install reports failure', false, $installer->install() );
        $this->assertSameValue( 't17b marker NOT set on failure', false, isset( $options[ FinancialSchemaInstaller::VERSION_OPTION ] ) );
        $db->clearPlans();

        // (c) Clean install: idempotent, marker set only after success.
        $this->assertSameValue( 't17c clean install succeeds', true, $installer->install() );
        $this->assertSameValue( 't17c marker equals schema version', (string) FinancialSchemaInstaller::SCHEMA_VERSION, $options[ FinancialSchemaInstaller::VERSION_OPTION ] );
        $this->assertSameValue( 't17c isInstalled true', true, $installer->isInstalled() );
        $this->assertSameValue( 't17c re-install idempotent', true, $installer->install() );

        // (d) Structure verify passes against the installed fake schema.
        $verified = false;
        try {
            $ledger->verifyStorage();
            $verified = true;
        } catch ( \Throwable $ignored ) {
        }
        $this->assertSameValue( 't17d verifyStorage passes after install', true, $verified );

        // (e) Missing table afterwards → fail closed again.
        $db->dropTable( 'wp_sma_financial_records' );
        $broken = false;
        try {
            $ledger->verifyStorage();
        } catch ( FinancialStorageException $e ) {
            $broken = $e->outcome() === FinancialStorageException::OUTCOME_DEFINITE;
        }
        $this->assertSameValue( 't17e broken schema still fails closed', true, $broken );
    }

    /** Unapproved final triples are rejected BEFORE any allocation or
     * insert (defense-in-depth triple validation). */
    public function t18_unapproved_triples_rejected() {
        $db = $this->db();
        $ledger = $this->ledger( $db );

        $base = [
            'status'       => 'committed',
            'errorCode'    => '',
            'operationId'  => 'core.op.test',
            'owner'        => 'core',
            'attempt'      => 1,
        ];

        $cases = [
            'keyed committed with free registry'    => array( 'idempotencyKey' => 'k-x', 'registryState' => 'free',            'attemptState' => 'committed' ),
            'keyed failed with consumed_committed'  => array( 'idempotencyKey' => 'k-x', 'registryState' => 'consumed_committed', 'attemptState' => 'failed_definitive' ),
            'keyed committed with no registry'      => array( 'idempotencyKey' => 'k-x', 'registryState' => null,             'attemptState' => 'committed' ),
            'keyless with registry state non-null'  => array( 'idempotencyKey' => null,  'registryState' => 'free',           'attemptState' => 'committed' ),
            'unknown status token'                  => array( 'idempotencyKey' => 'k-x', 'registryState' => 'consumed_committed', 'attemptState' => 'committed', 'status' => 'indeterminate' ),
            'committed with resolved attempt state' => array( 'idempotencyKey' => 'k-x', 'registryState' => 'consumed_committed', 'attemptState' => 'resolved' ),
        ];

        foreach ( $cases as $label => $override ) {
            $spec = array_merge( $base, $override );
            $spec['status'] = isset( $override['status'] ) ? $override['status'] : $base['status'];
            $spec['attemptState'] = $override['attemptState'];

            $threw = false;
            try {
                // Trivially valid uid keeps the path constant (uid IS 32-hex).
                $ledger->finalizeAttempt( $this->uid32( '3' ), $spec, 1 );
            } catch ( FinancialStorageException $e ) {
                $threw = $e->outcome() === FinancialStorageException::OUTCOME_DEFINITE;
            } catch ( \Throwable $any ) {
                $threw = false;
            }
            $this->assertSameValue( 't18 rejected: ' . $label, true, $threw );
        }

        // Nothing was ever allocated or written by rejected triples.
        $this->assertSameValue( 't18 no allocation from rejects', 0, $db->seqCounter() );
        $this->assertSameValue( 't18 no record from rejects', 0, $db->recordCount() );
    }

    /** `committed` terminalization requires a durably CAPTURED outcome. */
    public function t19_committed_without_capture_rejected() {
        $db = $this->db();
        $ledger = $this->ledger( $db );
        $uid = $this->uid32( '7' );
        $ledger->claimAndCreateAttempt( $uid, 'core.op.test', 'core', 'k-cap', 1, [], 100 );
        $ledger->beginExecution( $uid, 100 );

        $spec = [
            'status'         => 'committed',
            'errorCode'      => '',
            'operationId'    => 'core.op.test',
            'owner'          => 'core',
            'idempotencyKey' => 'k-cap',
            'attempt'        => 1,
            'registryState'  => 'consumed_committed',
            'attemptState'   => 'committed',
        ];

        $threw = false;
        try {
            $ledger->finalizeAttempt( $uid, $spec, 110 );
        } catch ( FinancialStorageException $e ) {
            $threw = $e->outcome() === FinancialStorageException::OUTCOME_DEFINITE;
        }
        $this->assertSameValue( 't19 no capture → rejected', true, $threw );
        $this->assertSameValue( 't19 nothing written', 0, $db->recordCount() );
        $this->assertSameValue( 't19 no allocation', 0, $db->seqCounter() );
        $this->assertSameValue( 't19 attempt still executing', 'executing', $db->attemptRow( $uid )['state'] );

        // With the capture in place the SAME spec finalizes committed.
        $ledger->captureOutcome( $uid, [ 'echo' => 'payload' ], 120 );
        $record = $ledger->finalizeAttempt( $uid, $spec, 130 );
        $this->assertSameValue( 't19 then it commits', 'committed', $record->status() );
        $this->assertSameValue( 't19 sequence 1', 1, $record->sequence() );
        $this->assertSameValue( 't19 uid correlates', $uid, $record->attemptUid() );
    }

    /** Durable read port: direct appends are refused (records only flow
     * through the T-contracts). */
    public function t20_direct_append_refused() {
        $ledger = $this->ledger( $this->db() );
        $record = new \SMA\Core\Financial\FinancialRecord(
            1, 'core.op.test', 'core', 'k-x', 'committed', '', 1, 100, $this->uid32( '4' )
        );
        $threw = false;
        try {
            $ledger->append( $record );
        } catch ( FinancialStorageException $e ) {
            $threw = $e->outcome() === FinancialStorageException::OUTCOME_DEFINITE;
        }
        $this->assertSameValue( 't20 append refused', true, $threw );
        $this->assertSameValue( 't20 nothing recorded', 0, count( $ledger->all() ) );
    }

    /** Gate refusals write durable, sequence-allocated refusal records but
     * never touch the registry (pre-validation stays BEFORE a T1 claim). */
    public function t21_gate_refusals_record_without_registry() {
        $db = $this->db();
        list( $engine, $handler ) = $this->engine( $db );

        $anon = $engine->execute( $this->request( 'k-anon', 0 ), 'core.op.test' );
        $this->assertSameValue( 't21 anonymous denied', 'denied', $anon->status() );
        $this->assertSameValue( 't21 unauthenticated code', 'unauthenticated', $anon->errorCode() );
        $this->assertHexUid( 't21 anonymous uid present', $anon->attemptUid() );

        $denied = $engine->execute( $this->request( 'k-caps', 7, [] ), 'core.op.test' );
        $this->assertSameValue( 't21 forbidden denied', 'denied', $denied->status() );

        $this->assertSameValue( 't21 no execution', 0, $handler->calls );
        $this->assertSameValue( 't21 refusal records exist', 2, $db->recordCount() );
        $this->assertSameValue( 't21 no registry row for anon key', null, $db->idempotencyRow( 'k-anon' ) );
        $this->assertSameValue( 't21 no registry row for caps key', null, $db->idempotencyRow( 'k-caps' ) );
        $this->assertSameValue( 't21 allocator advanced by refusals', 2, $db->seqCounter() );
    }

    /** D1 — prepare-time failures are normalized into the typed DEFINITE
     * contract in BOTH failure modes (report-strict throw and classic
     * false return); the original exception is preserved as the cause. */
    public function t22_d1_prepare_failure_normalization() {
        $wpDb = new DurWpdbStub();
        $wpDb->dbh = new DurMysqliStub();
        $adapter = new FinancialWpDbAdapter( $wpDb, 'wp_' );

        // (a) Report-strict mode: prepare() throws mysqli_sql_exception.
        $wpDb->dbh->planFailure = 'exception';
        $typed = null;
        try {
            $adapter->exec( 'INSERT INTO wp_sma_financial_sequence ( scope_key ) VALUES ( ? )', [ 'financial_records' ] );
        } catch ( FinancialStorageException $e ) {
            $typed = $e;
        }
        $this->assert( 't22a exception mode → typed storage exception', $typed instanceof FinancialStorageException );
        $this->assertSameValue( 't22a outcome DEFINITE', 'definite', $typed !== null ? $typed->outcome() : null );
        $this->assert( 't22a original exception preserved as cause', $typed !== null && $typed->getPrevious() instanceof \mysqli_sql_exception );

        // (b) Classic mode: prepare() returns false (semantics unchanged).
        $wpDb->dbh->planFailure = 'false';
        $typedFalse = null;
        try {
            $adapter->exec( 'SELECT 1' );
        } catch ( FinancialStorageException $e ) {
            $typedFalse = $e;
        }
        $this->assert( 't22b false-return → typed storage exception', $typedFalse instanceof FinancialStorageException );
        $this->assertSameValue( 't22b outcome DEFINITE', 'definite', $typedFalse !== null ? $typedFalse->outcome() : null );
        $this->assert( 't22b no cause in classic mode', $typedFalse !== null && $typedFalse->getPrevious() === null );
    }

    /** D2 — connection-loss classification reads BOTH handles; only the
     * loss codes (2006/2013/2055) classify AMBIGUOUS; classification is
     * parameter-pure (no stale state can classify a later failure). */
    public function t23_d2_connection_loss_classification() {
        $wpDb = new DurWpdbStub();
        $wpDb->dbh = new DurMysqliStub();
        $adapter = new FinancialWpDbAdapter( $wpDb, 'wp_' );

        $helper = new \ReflectionMethod( 'SMA\Core\Financial\Durable\FinancialWpDbAdapter', 'throwIfConnectionLostByErrno' );
        $helper->setAccessible( true );
        $invoke = function ( $stmtErrno, $connErrno ) use ( $helper, $adapter ) {
            try {
                $helper->invoke( $adapter, $stmtErrno, $connErrno, 'unit probe' );

                return null; // no classification
            } catch ( FinancialStorageException $e ) {
                return $e;
            }
        };

        // (a) Loss code reported by the STATEMENT handle.
        $a = $invoke( 2013, 0 );
        $this->assertSameValue( 't23a stmt-only loss → AMBIGUOUS', 'ambiguous', $a !== null ? $a->outcome() : null );
        $this->assertSameValue( 't23a stmt errno carried as code', 2013, $a !== null ? $a->getCode() : null );

        // (b) Loss code reported ONLY by the CONNECTION handle.
        $b = $invoke( 0, 2006 );
        $this->assertSameValue( 't23b conn-only loss → AMBIGUOUS', 'ambiguous', $b !== null ? $b->outcome() : null );
        $this->assertSameValue( 't23b conn errno carried as code', 2006, $b !== null ? $b->getCode() : null );

        // (c) Third loss code from the statement handle.
        $c = $invoke( 2055, 0 );
        $this->assertSameValue( 't23c 2055 → AMBIGUOUS', 'ambiguous', $c !== null ? $c->outcome() : null );

        // (d) Both handles zero → NO classification (never ambiguous).
        $this->assertSameValue( 't23d both-zero → no classification', null, $invoke( 0, 0 ) );

        // (e) Unrelated errors are NOT classified as ambiguous.
        $this->assertSameValue( 't23e 1062 → no loss classification', null, $invoke( 1062, 0 ) );
        $this->assertSameValue( 't23e 1205 → no loss classification', null, $invoke( 1205, 1205 ) );

        // (f) Stale-errno purity: a loss classification for one failure
        // cannot leak into a later unrelated (both-zero) failure.
        $this->assert( 't23f first failure classifies', $invoke( 2013, 0 ) instanceof FinancialStorageException );
        $this->assertSameValue( 't23f later both-zero failure NOT classified', null, $invoke( 0, 0 ) );
    }

    /** T3 defense-in-depth state guard — the registry-final UPDATE no
     * longer applies unless the row is STILL `reserved` (ownership alone
     * is not enough); a guarded miss fails the whole transaction. */
    public function t24_t3_registry_state_guard() {
        $db = $this->db();
        $ledger = $this->ledger( $db );
        $uid = $this->uid32( '5' );
        $ledger->claimAndCreateAttempt( $uid, 'core.op.test', 'core', 'k-guard', 1, [], 100 );
        $ledger->beginExecution( $uid, 100 );
        $ledger->captureOutcome( $uid, [ 'echo' => 'payload' ], 110 );

        $spec = [
            'status'         => 'committed',
            'errorCode'      => '',
            'operationId'    => 'core.op.test',
            'owner'          => 'core',
            'idempotencyKey' => 'k-guard',
            'attempt'        => 1,
            'registryState'  => 'consumed_committed',
            'attemptState'   => 'committed',
        ];

        // The row left `reserved` while owned by this attempt: the
        // guarded final must reject with NOTHING written anywhere.
        $db->forceRegistryState( 'k-guard', 'free', $uid );
        $threw = null;
        try {
            $ledger->finalizeAttempt( $uid, $spec, 120 );
        } catch ( FinancialStorageException $e ) {
            $threw = $e;
        }
        $this->assert( 't24 guarded miss rejected', $threw instanceof FinancialStorageException );
        $this->assertSameValue( 't24 outcome DEFINITE', 'definite', $threw !== null ? $threw->outcome() : null );
        $this->assertSameValue( 't24 no terminal record', 0, $db->recordCount() );
        $this->assertSameValue( 't24 no allocation', 0, $db->seqCounter() );
        $this->assertSameValue( 't24 attempt still executing', 'executing', $db->attemptRow( $uid )['state'] );
        $this->assertSameValue( 't24 registry untouched (free, same uid)', 'free', $db->idempotencyRow( 'k-guard' )['state'] );

        // Prove the blocker was the STATE (not ownership): restore
        // `reserved` under the SAME uid — the identical spec finalizes.
        $db->forceRegistryState( 'k-guard', 'reserved', $uid );
        $record = $ledger->finalizeAttempt( $uid, $spec, 130 );
        $this->assertSameValue( 't24 restored reserved → finalizes', 'committed', $record->status() );
        $this->assertSameValue( 't24 record sequence 1', 1, $record->sequence() );
        $this->assertSameValue( 't24 registry now consumed_committed', 'consumed_committed', $db->idempotencyRow( 'k-guard' )['state'] );
    }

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

printf( "SMA Core Financial DURABLE tests (Phase 7.1-A, WP-free)\n" );
printf( "Contract-simulation tier: NOT real MySQL — see file header.\n" );
printf( "------------------------------------------------------------\n" );

$suite      = new FinancialDurableSuite();
$methods    = get_class_methods( $suite );
$ran        = 0;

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
    exit( SMA_DUR_EXIT_FAILURE );
}
exit( SMA_DUR_EXIT_OK );



