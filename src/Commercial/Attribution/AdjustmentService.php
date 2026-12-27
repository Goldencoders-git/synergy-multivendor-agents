<?php
/**
 * Financial adjustment service (Phase 7.2-C).
 *
 * INDEPENDENT, traceable positive/negative adjustments of a beneficiary
 * payable, executed ONLY through the Core Financial Engine operation
 * `commercial.attribution.financial_adjustment` (admin-only capability;
 * the engine authorization is defense in depth — the REST/admin channel
 * enforces `manage_options` + nonce BEFORE this service runs).
 *
 * Binding rules encoded here (each traces to an approved P7.2 decision):
 *
 *  - Adjustments never bypass holds, settlements or authorization: an
 *    adjustment performs NO settlement and NO payout — it moves the
 *    payable against the code-owned `financial_adjustment` account
 *    (increase: debit financial_adjustment / credit beneficiary_payable;
 *    decrease: the exact mirror). Negative payable balances are allowed
 *    and may be offset by future earnings (approved financial model).
 *
 *  - Amounts are EXACT decimal strings: the legacy numeric input is
 *    converted ONCE at this boundary (FinancialAmount, fail-closed on
 *    unrepresentable values) — never float arithmetic downstream.
 *
 *  - Currency: an ACTIVE code-owned ISO-4217 currency only; NO implicit
 *    conversion exists anywhere.
 *
 *  - Beneficiary: one of the four approved subledger types with a
 *    positive beneficiary id that must EXIST in the host platform
 *    (user identity; vendor identity likewise resolves through the
 *    host user registry — the plugin has no party store of its own).
 *
 *  - Immutability + idempotency: the engine idempotency key is
 *    deterministic from the record content (`adjust<token>`; token from
 *    the caller's reference when supplied, else a SHA-derived token of
 *    the canonical input). A repeated submission NEVER re-executes and
 *    NEVER re-burns a sequence — the original record is returned, and a
 *    record row that went missing between posting and insert is
 *    self-healed from the ORIGINAL sequence (traceability), never
 *    re-posted.
 *
 *  - Traceability: every accepted adjustment leaves a hidden-CPT record
 *    (`sma_adjustment_type`) with source kind/ref, actor, reason, exact
 *    amount, direction and the financial sequence; history entries are
 *    append-only.
 *
 * @package SMA\Commercial\Attribution
 */

namespace SMA\Commercial\Attribution;

use SMA\Commercial\Shared\CommercialGateway;
use SMA\Commercial\Shared\CommercialResult;
use SMA\Core\Events\EventDispatcherInterface;
use SMA\Core\Events\GenericEvent;
use SMA\Core\Financial\FinancialEngine;
use SMA\Core\Financial\FinancialOperationRequest;
use SMA\Core\Financial\FinancialOperationResult;
use SMA\Core\Financial\Durable\FinancialChartOfAccounts;
use SMA\Core\Financial\Durable\FinancialCurrencies;
use SMA\Core\Financial\Durable\FinancialDbInterface;
use SMA\Core\Financial\Durable\FinancialJournalLine;
use SMA\Core\Identity\IdentityInterface;

final class AdjustmentService {

	const FIN_KEY_PREFIX = 'adjust';

	/** Admin gate (no new base role; existing RBAC least privilege). */
	const ADMIN_CAPABILITY = 'manage_options';

	/**
	 * Advisory-lock prefix of the SHARED Representative lease: the
	 * settlement service's beneficiary-lease name for the
	 * `representative` subledger identity (SettlementService::
	 * LEASE_BENEFICIARY_PREFIX . 'representative_' . id). ONE lock per
	 * representative identity serializes every balance-decreasing
	 * operation (registration funding, representative-as-beneficiary
	 * payout, representative debit adjustment). The literal must stay
	 * byte-equal with SettlementService::LEASE_BENEFICIARY_PREFIX.
	 */
	const REP_LEASE_PREFIX = 'sma_settle_ben_representative_';

	/**
	 * @var EventDispatcherInterface
	 */
	private $events;

	/**
	 * @var CommercialGateway
	 */
	private $gateway;

	/**
	 * @var callable|null fn(): IdentityInterface|null hook-context identity.
	 */
	private $identityProvider;

	/**
	 * @var callable|null fn(): FinancialEngine|null financial boundary.
	 */
	private $financialProvider;

	/**
	 * Durable-db source for the Representative debit-adjustment control:
	 * callable(): FinancialDbInterface|null. Used for BOTH the
	 * representative-scoped advisory lease AND the authoritative posted
	 * balance read. An unwired/failed boundary makes every
	 * Representative DECREASE adjustment fail closed (typed,
	 * recoverable) — never unserialized, never ungated.
	 *
	 * @var callable|null
	 */
	private $leaseProvider;

	/**
	 * @param EventDispatcherInterface $events
	 * @param CommercialGateway        $gateway
	 * @param callable|null            $identityProvider
	 * @param callable|null            $financialProvider
	 * @param callable|null            $leaseProvider    Durable-db source for the
	 *                                                   Representative debit gate (shared lease
	 *                                                   + authoritative balance).
	 */
	public function __construct( EventDispatcherInterface $events, CommercialGateway $gateway, $identityProvider = null, $financialProvider = null, $leaseProvider = null ) {
		$this->events           = $events;
		$this->gateway          = $gateway;
		$this->identityProvider = $identityProvider;
		$this->financialProvider = $financialProvider;
		$this->leaseProvider    = $leaseProvider;
	}

	/* ------------------------------------------------------------------
	 * Adjustment creation (admin-only, engine-mediated)
	 * ----------------------------------------------------------------- */

	/**
	 * Record ONE financial adjustment.
	 *
	 * @param int                     $actorId  Admin actor id (informational;
	 *                                          the ENGINE authorization uses
	 *                                          the resolved IdentityInterface).
	 * @param array<string, mixed>    $input    beneficiaryType, beneficiary,
	 *      direction, amount, currency, reason [, sourceKind, sourceRef,
	 *      reference (deterministic idempotency token source)].
	 * @param FinancialEngine|null    $engine   The P4.6 boundary; null = resolve
	 *                                          through the wiring provider.
	 * @param IdentityInterface|null  $identity Explicit actor; when null the
	 *                                          hook-context provider runs.
	 * @return CommercialResult
	 */
	public function create( $actorId, array $input, FinancialEngine $engine = null, $identity = null ) {
		if ( $engine === null && is_callable( $this->financialProvider ) ) {
			$resolved = call_user_func( $this->financialProvider );
			if ( $resolved instanceof FinancialEngine ) {
				$engine = $resolved;
			}
		}
		if ( $engine === null ) {
			// Wiring defect surfaced as a typed, recoverable failure —
			// never a bypass of the Financial boundary.
			return CommercialResult::fail( AttributionVocabulary::ERR_FINANCIAL_UNAVAILABLE, 'engine' );
		}

		if ( $identity === null && is_callable( $this->identityProvider ) ) {
			$identity = call_user_func( $this->identityProvider );
		}
		if ( ! $identity instanceof IdentityInterface || ! $identity->isLoggedIn() ) {
			return CommercialResult::fail( AttributionVocabulary::ERR_NOT_AUTHORIZED, 'unauthenticated' );
		}
		if ( ! $identity->can( self::ADMIN_CAPABILITY ) ) {
			return CommercialResult::fail( AttributionVocabulary::ERR_NOT_AUTHORIZED, 'capability' );
		}

		// --- Amount: the exact decimal-string boundary (fail-closed). ---
		$amount = FinancialAmount::fromLegacyAmount( isset( $input['amount'] ) ? $input['amount'] : null );
		if ( $amount === null ) {
			return CommercialResult::fail( AttributionVocabulary::ERR_INVALID_AMOUNT, 'amount' );
		}

		// --- Currency: active AND inside the site allowed set (the
		//     same closed set the Journal posting enforces — the
		//     service never admits a currency the Journal would
		//     refuse). ---
		$currency = FinancialCurrencies::canonicalCurrencyCode( isset( $input['currency'] ) ? $input['currency'] : null );
		if ( $currency === null || ! FinancialCurrencies::isActive( $currency ) || ! FinancialCurrencies::isAllowed( $currency ) ) {
			return CommercialResult::fail( AttributionVocabulary::ERR_INVALID_CURRENCY, 'currency' );
		}

		// --- Beneficiary: approved subledger type + positive host id. ---
		$type = (string) ( isset( $input['beneficiaryType'] ) ? $input['beneficiaryType'] : '' );
		if ( ! in_array( $type, FinancialJournalLine::subledgerTypes(), true ) ) {
			return CommercialResult::fail( AttributionVocabulary::ERR_INVALID_BENEFICIARY, 'beneficiary_type' );
		}
		$beneficiary = (int) ( isset( $input['beneficiary'] ) ? $input['beneficiary'] : 0 );
		if ( $beneficiary < 1 || ! $this->gateway->userExists( $beneficiary ) ) {
			return CommercialResult::fail( AttributionVocabulary::ERR_INVALID_BENEFICIARY, 'beneficiary' );
		}

		// --- Direction: closed vocabulary. ---
		$direction = (string) ( isset( $input['direction'] ) ? $input['direction'] : '' );
		if ( ! AttributionVocabulary::inVocabulary( $direction, AttributionVocabulary::ADJUST_DIRECTIONS ) ) {
			return CommercialResult::fail( AttributionVocabulary::ERR_INVALID_DIRECTION, 'direction' );
		}

		// --- Reason: required narration (traceability). ---
		$reason = trim( (string) ( isset( $input['reason'] ) ? $input['reason'] : '' ) );
		if ( $reason === '' || strlen( $reason ) > 190 ) {
			return CommercialResult::fail( AttributionVocabulary::ERR_INVALID_REASON, 'reason' );
		}

		// --- Source association (normalized, optional). ---
		$sourceKind = trim( (string) ( isset( $input['sourceKind'] ) ? $input['sourceKind'] : '' ) );
		if ( $sourceKind === '' ) {
			$sourceKind = 'manual';
		}
		if ( preg_match( '/^[a-z][a-z0-9_]{0,31}$/', $sourceKind ) !== 1 ) {
			return CommercialResult::fail( AttributionVocabulary::ERR_UNKNOWN_ADJUSTMENT, 'source_kind' );
		}
		$sourceRef = trim( (string) ( isset( $input['sourceRef'] ) ? $input['sourceRef'] : '' ) );
		if ( $sourceRef !== '' && ( strlen( $sourceRef ) > 64 || preg_match( '/^[0-9A-Za-z._:-]{1,64}$/', $sourceRef ) !== 1 ) ) {
			return CommercialResult::fail( AttributionVocabulary::ERR_UNKNOWN_ADJUSTMENT, 'source_ref' );
		}

		// --- Deterministic idempotency token (content-derived). ---
		$key = self::FIN_KEY_PREFIX . $this->idempotencyToken(
			$amount,
			$currency,
			$type,
			$beneficiary,
			$direction,
			$sourceKind,
			$sourceRef,
			isset( $input['reference'] ) ? $input['reference'] : null
		);

		// P7.4 Representative funding control (owner-approved
		// 2026-11-15): a DECREASE (debit) against the REPRESENTATIVE
		// subledger is permitted ONLY when the representative's posted
		// available funding covers it — the representative's payable
		// balance must never become negative through an authorized
		// debit path. The check-then-post span runs under the SHARED
		// representative-scoped advisory lease (the same lock the
		// rep-funded registration and the representative-as-beneficiary
		// payout hold), so concurrent registration/adjustment/payout
		// can never overspend the same balance. Credit adjustments and
		// every other subledger identity keep the established
		// ungated path.
		$repGate = $type === FinancialJournalLine::SUBLEDGER_REPRESENTATIVE
			&& $direction === AttributionVocabulary::ADJUST_DIRECTION_DECREASE;
		$repLease = null;
		if ( $repGate ) {
			$repLease = $this->acquireLease( $beneficiary );
			if ( $repLease['state'] === 'unwired' || $repLease['state'] === 'unavailable' ) {
				// Fail-closed: the gate cannot run unserialized (the
				// balance read is equally unavailable) — typed,
				// recoverable, nothing recorded.
				return CommercialResult::fail( AttributionVocabulary::ERR_REP_LEASE_UNAVAILABLE, 'funding_lease' );
			}
			if ( $repLease['state'] === 'busy' ) {
				// Another balance-decreasing operation for the SAME
				// representative holds the lease: typed, recoverable.
				return CommercialResult::fail( AttributionVocabulary::ERR_REP_LEASE_BUSY, 'funding_lease' );
			}
		}

		try {
			if ( $repGate ) {
				// Crash-recovery ordering: a COMMITTED durable adjustment
				// record is probed BEFORE the gate — an idempotent replay
				// of an already-posted decrease must return the original
				// record ('already_recorded'), never be refused by the
				// balance its own posting already reduced.
				$committed = $this->durableAdjustmentCommitted( $key );
				if ( $committed === null ) {
					return CommercialResult::fail( AttributionVocabulary::ERR_FINANCIAL_UNAVAILABLE, 'funding_recovery_probe' );
				}
				if ( $committed === false ) {
					$balance = $this->repBalanceMinor( $beneficiary, $currency );
					if ( $balance === null ) {
						return CommercialResult::fail( AttributionVocabulary::ERR_FINANCIAL_UNAVAILABLE, 'funding_balance' );
					}
					$amountMinor = FinancialCurrencies::amountMinorUnits( $currency, $amount );
					if ( $amountMinor === null ) {
						return CommercialResult::fail( AttributionVocabulary::ERR_INVALID_AMOUNT, 'amount' );
					}
					if ( $balance['negative'] || self::compareMinor( $balance['minor'], $amountMinor ) < 0 ) {
						// Exact equality is permitted (resulting balance
						// 0); below it the debit is refused typed with NO
						// posting.
						return CommercialResult::fail( AttributionVocabulary::ERR_INSUFFICIENT_REP_FUNDING, 'representative_funding' );
					}
				}
			}

			$result = $engine->execute(
				new FinancialOperationRequest(
					$identity,
					[
						'beneficiary_type' => $type,
						'beneficiary'      => $beneficiary,
						'direction'        => $direction,
						'amount'           => $amount,
						'currency'         => $currency,
						'reason'           => $reason,
						'source_kind'      => $sourceKind,
						'source_ref'       => $sourceRef,
					],
					$key
				),
				AttributionVocabulary::ADJUSTMENT_FIN_OP_ID
			);
		} finally {
			if ( $repLease !== null ) {
				// Always released — including on exceptions, typed
				// refusals and recovery paths (a lost connection already
				// released it server-side: session-scoped lock).
				$this->releaseLease( $repLease['db'], $beneficiary );
			}
		}

		if ( $result->status() === FinancialOperationResult::STATUS_COMMITTED
			|| $result->status() === FinancialOperationResult::STATUS_DUPLICATED ) {
			$sequence = $result->status() === FinancialOperationResult::STATUS_COMMITTED
				? (int) $engine->ledger()->lastSequence()
				: (int) $result->originalSequence();

			$recordId = $this->ensureRecord( $key, [
				'beneficiaryType' => $type,
				'beneficiary'     => $beneficiary,
				'direction'       => $direction,
				'amount'          => $amount,
				'currency'        => $currency,
				'reason'          => $reason,
				'sourceKind'      => $sourceKind,
				'sourceRef'       => $sourceRef,
				'actor'           => (int) $identity->id(),
				'financialSeq'    => $sequence,
				'idempotencyKey'  => $key,
				'createdAt'       => (int) $this->gateway->currentTime(),
			] );

			if ( $result->status() === FinancialOperationResult::STATUS_COMMITTED ) {
				$this->publish( AttributionVocabulary::EVENT_ADJUSTMENT_RECORDED, [
					'adjustment' => (int) $recordId,
					'financial_seq' => $sequence,
					'actor'      => (int) $identity->id(),
				] );

				return CommercialResult::ok( [
					'adjustment'    => (int) $recordId,
					'action'        => 'recorded',
					'financial_seq' => $sequence,
					'status'        => FinancialOperationResult::STATUS_COMMITTED,
				] );
			}

			// Replay of an already-committed key: idempotent read.
			return CommercialResult::ok( [
				'adjustment'    => (int) $recordId,
				'action'        => 'already_recorded',
				'financial_seq' => $sequence,
				'status'        => FinancialOperationResult::STATUS_DUPLICATED,
			] );
		}

		// denied | invalid | failed: nothing recorded, recoverable.
		return CommercialResult::fail(
			AttributionVocabulary::ERR_NOT_AUTHORIZED,
			'financial_' . (string) $result->status() . ':' . (string) $result->errorCode()
		);
	}

	/* ------------------------------------------------------------------
	 * Admin reads (least privilege: manage_options)
	 * ----------------------------------------------------------------- */

	/**
	 * @param array<string, mixed> $filters Subset of: beneficiaryType,
	 *        beneficiary, actor, currency, sourceKind, sourceRef.
	 * @return array<int, array<string, mixed>>
	 */
	public function listForAdmin( array $filters ) {
		$out = [];
		foreach ( $this->gateway->listAdjustmentIds( $filters ) as $id ) {
			$record = $this->gateway->readAdjustment( (int) $id );
			if ( $record !== null ) {
				$out[] = $record;
			}
		}

		return $out;
	}

	/**
	 * @param int $id
	 * @return array<string, mixed>|null
	 */
	public function readForAdmin( $id ) {
		return $this->gateway->readAdjustment( (int) $id );
	}

	/* ------------------------------------------------------------------ */

	/**
	 * Deterministic token for the idempotency key: the caller's
	 * reference when supplied (normalized, ≤56 token chars), else a
	 * SHA-256-derived hex token of the canonical record content (the
	 * SAME submission can never create two independent adjustments).
	 *
	 * @param string $amount
	 * @param string $currency
	 * @param string $type
	 * @param int    $beneficiary
	 * @param string $direction
	 * @param string $sourceKind
	 * @param string $sourceRef
	 * @param mixed  $reference
	 * @return string Token chars [0-9a-f/_-] only, ≤56 chars.
	 */
	private function idempotencyToken( $amount, $currency, $type, $beneficiary, $direction, $sourceKind, $sourceRef, $reference ) {
		if ( is_string( $reference ) && $reference !== '' ) {
			$normalized = strtolower( trim( $reference ) );
			$normalized = preg_replace( '/[^0-9a-z._\-]/', '_', $normalized );
			if ( is_string( $normalized ) && $normalized !== '' ) {
				return substr( $normalized, 0, 56 );
			}
		}

		$digest = hash( 'sha256', implode( '|', [
			$amount,
			$currency,
			$type,
			(string) $beneficiary,
			$direction,
			$sourceKind,
			$sourceRef,
		] ) );

		return substr( $digest, 0, 32 );
	}

	/**
	 * Insert the traceability record when absent (self-healing on the
	 * duplicate path: the POSTING is the financial truth; the record is
	 * repaired from the ORIGINAL sequence, never re-posted).
	 *
	 * @param string               $key
	 * @param array<string, mixed> $data
	 * @return int|null Record id (null = insert failure; typed defect).
	 */
	private function ensureRecord( $key, array $data ) {
		$existing = $this->gateway->listAdjustmentIds( [ 'idempotencyKey' => $key ] );
		if ( ! empty( $existing ) ) {
			return (int) $existing[0];
		}

		$data['history'] = AttributionVocabulary::historyEntry(
			[],
			1,
			(int) $this->gateway->currentTime(),
			'',
			'adjustment_recorded',
			(int) $data['actor']
		);

		return $this->gateway->insertAdjustment( $data );
	}

	/**
	 * @param string $name
	 * @param array  $payload ids-only.
	 * @return void
	 */
	private function publish( $name, array $payload ) {
		if ( $this->events !== null ) {
			$this->events->dispatch( new GenericEvent( $name, $payload ) );
		}
	}

	/* ------------------------------------------------------------------
	 * P7.4 Representative funding control (owner-approved 2026-11-15).
	 * The advisory lease reuses the established GET_LOCK pattern and
	 * naming; the balance read is the authoritative posted rollup over
	 * the representative's beneficiary_payable subledger for the
	 * ADJUSTMENT'S OWN currency (Σ(credit − debit) over POSTED entries
	 * — the SAME semantics as SettlementService::beneficiaryBalanceMinor).
	 * ----------------------------------------------------------------- */

	/**
	 * Representative lease name: the settlement service's beneficiary
	 * lease for the representative subledger identity (same literal
	 * convention; ≤64 chars, oversized names hashed deterministically
	 * like SettlementService::leaseName).
	 *
	 * @param int $repId
	 * @return string
	 */
	private function repLeaseName( $repId ) {
		$name = self::REP_LEASE_PREFIX . (int) $repId;
		if ( strlen( $name ) <= 64 ) {
			return $name;
		}

		return 'sma_settle_' . md5( $name );
	}

	/**
	 * Acquire the shared Representative lease (GET_LOCK, non-blocking,
	 * session-scoped — the established RefundService/SettlementService
	 * pattern over the durable-db provider).
	 *
	 * @param int $repId
	 * @return array{state:string, db:FinancialDbInterface|null}
	 */
	private function acquireLease( $repId ) {
		if ( ! is_callable( $this->leaseProvider ) ) {
			return [ 'state' => 'unwired', 'db' => null ];
		}

		try {
			$db = call_user_func( $this->leaseProvider );
		} catch ( \Throwable $providerFailure ) {
			return [ 'state' => 'unavailable', 'db' => null ];
		}
		if ( ! $db instanceof FinancialDbInterface ) {
			return [ 'state' => 'unavailable', 'db' => null ];
		}

		try {
			$rows = $db->query( 'SELECT GET_LOCK( ?, 0 ) AS lock_result', array( $this->repLeaseName( $repId ) ) );
		} catch ( \Throwable $lockFailure ) {
			return [ 'state' => 'unavailable', 'db' => null ];
		}
		if ( count( $rows ) !== 1 ) {
			return [ 'state' => 'unavailable', 'db' => null ];
		}
		$value = $rows[0]['lock_result'];

		return is_numeric( $value ) && (int) $value === 1
			? [ 'state' => 'held', 'db' => $db ]
			: [ 'state' => 'busy', 'db' => null ];
	}

	/**
	 * Release the lease (best-effort, ALWAYS called in finally). A lost
	 * connection already released it server-side — the lock dies with
	 * the session.
	 *
	 * @param FinancialDbInterface|null $db
	 * @param int                       $repId
	 * @return void
	 */
	private function releaseLease( $db, $repId ) {
		if ( ! $db instanceof FinancialDbInterface ) {
			return;
		}
		try {
			$db->query( 'SELECT RELEASE_LOCK( ? ) AS lock_result', array( $this->repLeaseName( $repId ) ) );
		} catch ( \Throwable $ignored ) {
			// Connection gone: the lease died with it. Never a reason to
			// crash the typed outcome.
		}
	}

	/**
	 * Whether a COMMITTED durable adjustment record exists for this
	 * exactly-once key (`adjust<token>`). Idempotent-replay probe: a
	 * repeated submission of an ALREADY-POSTED Representative decrease
	 * returns the original record — it must never be re-gated against
	 * the balance its own posting already reduced.
	 *
	 * @param string $key
	 * @return bool|null true=committed, false=not committed, null=the
	 *                   durable boundary cannot answer (fail-closed).
	 */
	private function durableAdjustmentCommitted( $key ) {
		if ( ! is_callable( $this->leaseProvider ) ) {
			return null;
		}

		try {
			$db = call_user_func( $this->leaseProvider );
		} catch ( \Throwable $providerFailure ) {
			return null;
		}
		if ( ! $db instanceof FinancialDbInterface ) {
			return null;
		}

		try {
			$rows = $db->query(
				'SELECT status FROM ' . $db->prefix() . 'sma_financial_records WHERE idempotency_key = ?',
				array( $key )
			);
		} catch ( \Throwable $storageFailure ) {
			return null;
		}
		foreach ( $rows as $row ) {
			if ( isset( $row['status'] ) && (string) $row['status'] === 'committed' ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * The authoritative POSTED payable balance of ONE representative in
	 * the given currency: Σ(credit − debit) over POSTED Journal lines
	 * of `beneficiary_payable` under the representative subledger.
	 * Returns the signed minor-unit structure, or null when the durable
	 * boundary is unavailable (fail-closed at the caller).
	 *
	 * @param int    $repId
	 * @param string $currency The adjustment's own validated currency.
	 * @return array{minor:string, negative:bool}|null
	 */
	private function repBalanceMinor( $repId, $currency ) {
		if ( ! is_callable( $this->leaseProvider ) ) {
			return null;
		}

		try {
			$db = call_user_func( $this->leaseProvider );
		} catch ( \Throwable $providerFailure ) {
			return null;
		}
		if ( ! $db instanceof FinancialDbInterface ) {
			return null;
		}

		$exponent = FinancialCurrencies::exponent( $currency );
		if ( $exponent === null ) {
			return null;
		}

		$prefix = $db->prefix();
		try {
			$rows = $db->query(
				'SELECT COALESCE(SUM(CASE WHEN l.direction = \'credit\' THEN l.amount ELSE -l.amount END), 0) AS balance'
				. ' FROM ' . $prefix . 'sma_financial_journal_lines l'
				. ' INNER JOIN ' . $prefix . 'sma_financial_journal_entries e ON e.entry_uid = l.entry_uid'
				. ' WHERE e.status = \'posted\' AND e.currency = ?'
				. ' AND l.account_code = ?'
				. ' AND l.subledger_type = ? AND l.beneficiary_ref = ?',
				[ $currency, FinancialChartOfAccounts::BENEFICIARY_PAYABLE, FinancialJournalLine::SUBLEDGER_REPRESENTATIVE, (string) (int) $repId ]
			);
		} catch ( \Throwable $storageFailure ) {
			return null;
		}
		if ( count( $rows ) !== 1 || ! isset( $rows[0]['balance'] ) ) {
			return null;
		}

		return self::signedDecimalToMinor( (string) $rows[0]['balance'], $exponent );
	}

	/**
	 * Non-negative minor-unit integer-string comparison (exact, no
	 * floats; the sign is handled by the caller before this runs).
	 *
	 * @param string $a Digit-only.
	 * @param string $b Digit-only.
	 * @return int -1 | 0 | 1
	 */
	private static function compareMinor( $a, $b ) {
		$a = is_string( $a ) && preg_match( '/^[0-9]+$/', $a ) === 1 ? ltrim( $a, '0' ) : '0';
		$b = is_string( $b ) && preg_match( '/^[0-9]+$/', $b ) === 1 ? ltrim( $b, '0' ) : '0';
		if ( $a === '' ) {
			$a = '0';
		}
		if ( $b === '' ) {
			$b = '0';
		}
		$la = strlen( $a );
		$lb = strlen( $b );
		if ( $la !== $lb ) {
			return $la < $lb ? -1 : 1;
		}

		return $a === $b ? 0 : ( $a < $b ? -1 : 1 );
	}

	/**
	 * Signed storage DECIMAL(20,6) → minor units at the currency's
	 * exponent (exact; sub-minor-unit precision fails closed). Mirrors
	 * SettlementService::signedDecimalToMinor.
	 *
	 * @param string $value
	 * @param int    $exponent
	 * @return array{minor:string, negative:bool}|null
	 */
	private static function signedDecimalToMinor( $value, $exponent ) {
		$value = trim( (string) $value );
		if ( preg_match( '/^(-?)([0-9]+)(?:\.([0-9]{1,6}))?$/', $value, $m ) !== 1 ) {
			return null;
		}

		$negative = $m[1] === '-';
		$fraction = isset( $m[3] ) ? str_pad( $m[3], 6, '0' ) : '000000'; // storage scale 6.
		$remainder = substr( $fraction, $exponent );
		if ( trim( $remainder, '0' ) !== '' ) {
			return null; // sub-minor-unit precision would be lost — fail closed.
		}
		$minor = ltrim( $m[2] . substr( $fraction, 0, $exponent ), '0' );

		return [
			'minor'    => $minor === '' ? '0' : $minor,
			'negative' => $negative,
		];
	}
}
