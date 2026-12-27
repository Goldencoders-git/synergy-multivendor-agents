<?php
/**
 * Refund integration service (Phase 7.2-B).
 *
 * The financial handling of WooCommerce refunds against the P7.1
 * Financial Engine — SEPARATE financial operations, never an edit or
 * rewrite of historical journal entries or settled history.
 *
 * Binding rules encoded here (each traces to an approved P7.2 decision):
 *
 *  - Refunds are INDEPENDENT financial operations: for every REGISTERED
 *    commission obligation affected by a refund, ONE financial operation
 *    `commercial.attribution.process_refund` runs with idempotency key
 *    `refund<refundId>c<obligationId>` — exactly-once per pair through
 *    the engine, and its Journal entry (debit beneficiary_payable /
 *    credit platform_commission_expense, subledger identity preserved)
 *    is the compensating reversal. History is never edited.
 *
 *  - Allocation: the refunded amount attributable to the obligation's
 *    product line determines the reversed commission share — an EXACT
 *    proportional FLOOR at the currency minor units
 *    (FinancialAmount::proportionalFloor). The floor is the approved
 *    conservative direction: a refund never reverses MORE than its
 *    proportional share; the residual stays in the payable (never
 *    silently redistributed, never rounded up). Full refunds reverse
 *    exactly the full obligation share; partial refunds their share.
 *
 *  - Allocation serialization (P7.2 corrective decision, owner-approved):
 *    the whole per-obligation allocation decision (duplicate probe,
 *    cumulative guard, financial operation, allocation append) runs
 *    under a PER-OBGLIGATION lease at the DURABLE boundary — a site
 *    MySQL advisory lock (GET_LOCK(?, 0)) taken through the
 *    FinancialDbInterface port, the same session-scoped lease pattern
 *    as FinancialJournalRecovery. Two independent processes (and
 *    database connections) therefore never interleave the
 *    read-modify-write of one obligation's allocation state, and the
 *    cumulative accepted allocation can never exceed the refundable
 *    obligation. Different obligations use different lock names —
 *    independent processing is preserved. When the lease cannot be
 *    determined the outcome is a typed recoverable refusal
 *    (`allocation_lease_unavailable`) — NEVER an unserialized
 *    allocation (fail-closed). A lease refused by contention is a
 *    typed recoverable outcome (`allocation_busy`): it records
 *    nothing and never blocks a later legitimate refund. Unwired
 *    construction (no lease provider) keeps the pre-corrective
 *    behavior — production wiring ALWAYS supplies the lease provider.
 *
 *  - Representative serialization (P74-D4, owner-approved 2026-11-16):
 *    a registered-obligation refund whose posting would DEBIT a
 *    `beneficiary_payable` subledger of type `representative` (the
 *    obligation's beneficiary identity) additionally runs under the
 *    SHARED Representative-scoped advisory lease
 *    (`sma_settle_ben_representative_<repId>`, byte-equal with
 *    SettlementService / CommissionService / AdjustmentService),
 *    acquired AFTER the per-obligation lease on the SAME session and
 *    released FIRST (reverse order), both in finally blocks. The
 *    lease SERIALIZES the refund against the other Representative
 *    balance-decreasing operations (rep-funded registration,
 *    Representative debit adjustment, Representative-beneficiary
 *    payout); it adds NO balance gate — refund accounting, the
 *    cumulative refundable guard and the exactly-once posting are
 *    unchanged. Busy/unavailable (including an unwired lease
 *    provider) are typed recoverable refusals (`rep_lease_busy` /
 *    `rep_lease_unavailable`) recorded BEFORE any posting or
 *    allocation persist. A refund that cannot debit the
 *    Representative subledger keeps the established single-lease
 *    behavior. The attribution engine only produces
 *    affiliate/marketer beneficiary kinds today, so this surface is
 *    DEFENSIVE reachability (mirrors the representative-beneficiary
 *    payout surface).
 *
 *  - `payer=both`: the obligation is NEVER registered (P6 preserved
 *    funding matrix: both_split_unresolved → pending_funding). Its
 *    refund is therefore recorded as an ALLOCATION ONLY (no posting,
 *    nothing is payable): the approved Agreement ratio term
 *    `refund_split_ratio` (representative share, [0,1]) splits the
 *    refunded commission between the representative and the vendor as
 *    exact minor-unit floors. An ABSENT ratio is fail-closed
 *    (`split_unresolved`) — never a silently invented 50/50.
 *
 *  - Refunds BEFORE/DURING/AFTER financial processing: an obligation in
 *    `calculated`/`refund_observed` never registered, so a refund
 *    carries no payable to reverse (no posting, no inconsistency); the
 *    refund op pre-validator refuses non-`registered` obligations
 *    (recoverable), and a refund processed before registration leaves
 *    nothing to compensate — the obligation then cannot register
 *    anymore (existing P6 status rule), keeping balances consistent.
 *
 *  - Unsupported business rules are NOT invented: amount-only refunds
 *    (no line items) cannot be attributed to product lines and their
 *    obligations are simply NOT affected; a refund allocation that
 *    would exceed the obligation's not-yet-reversed amount is refused
 *    typed (`refused_exceeds`), never clamped silently.
 *
 * Traceability: every outcome appends one entry to the obligation's
 * `sma_comm_refund_alloc` list (refund id, exact decimal-string amount,
 * closed state) — append-only, never rewritten.
 *
 * @package SMA\Commercial\Attribution
 */

namespace SMA\Commercial\Attribution;

use SMA\Commercial\Shared\AgreementVocabulary;
use SMA\Commercial\Shared\CommercialGateway;
use SMA\Commercial\Shared\CommercialResult;
use SMA\Core\Events\EventDispatcherInterface;
use SMA\Core\Events\GenericEvent;
use SMA\Core\Financial\FinancialEngine;
use SMA\Core\Financial\FinancialOperationRequest;
use SMA\Core\Financial\FinancialOperationResult;
use SMA\Core\Financial\Durable\FinancialCurrencies;
use SMA\Core\Financial\Durable\FinancialDbInterface;
use SMA\Core\Financial\Durable\FinancialJournalLine;
use SMA\Core\Identity\IdentityInterface;

final class RefundService {

	const FIN_KEY_PREFIX = 'refund';

	/**
	 * Advisory-lock name prefix for the per-obligation allocation lease
	 * (MySQL GET_LOCK names are limited to 64 characters; the helper
	 * hashes oversized names deterministically). The obligation id is
	 * appended — different obligations serialize independently.
	 */
	const LEASE_PREFIX = 'sma_refund_alloc_';
	const LEASE_RESULT_BUSY       = 'allocation_busy';
	const LEASE_RESULT_UNAVAILABLE = 'allocation_lease_unavailable';

	/**
	 * P74-D4 (owner-approved 2026-11-16): advisory-lock name prefix for
	 * the SHARED Representative lease — byte-equal with
	 * SettlementService / CommissionService / AdjustmentService naming,
	 * so every Representative balance-decreasing operation serializes
	 * on the SAME per-representative lock.
	 */
	const REP_LEASE_PREFIX = 'sma_settle_ben_representative_';
	const LEASE_RESULT_REP_BUSY        = 'rep_lease_busy';
	const LEASE_RESULT_REP_UNAVAILABLE = 'rep_lease_unavailable';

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
	 * @var callable|null fn(): FinancialDbInterface durable-db source for
	 * the per-obligation allocation lease (production wiring). Null =
	 * legacy unwired construction (unserialized allocation state).
	 */
	private $leaseProvider;

	/**
	 * @param EventDispatcherInterface $events
	 * @param CommercialGateway        $gateway
	 * @param callable|null            $identityProvider
	 * @param callable|null            $financialProvider
	 * @param callable|null            $leaseProvider    Durable-db source for the
	 *      allocation lease (Production wires the FinancialWpDbAdapter).
	 */
	public function __construct( EventDispatcherInterface $events, CommercialGateway $gateway, $identityProvider = null, $financialProvider = null, $leaseProvider = null ) {
		$this->events           = $events;
		$this->gateway          = $gateway;
		$this->identityProvider = $identityProvider;
		$this->financialProvider = $financialProvider;
		$this->leaseProvider    = $leaseProvider;
	}

	/* ------------------------------------------------------------------
	 * Refund processing (system flow; hook-driven + admin recovery)
	 * ----------------------------------------------------------------- */

	/**
	 * Process ONE WooCommerce refund against the order's commission
	 * obligations. The refund must already be readable through the
	 * gateway boundary (readRefund). Every obligation outcome is typed;
	 * a refusal never mutates the obligation's financial state.
	 *
	 * @param int $orderId
	 * @param int $refundId
	 * @return CommercialResult
	 */
	public function processRefund( $orderId, $refundId ) {
		$orderId  = (int) $orderId;
		$refundId = (int) $refundId;

		$refund = $this->gateway->readRefund( $refundId );
		if ( $refund === null ) {
			return CommercialResult::fail( AttributionVocabulary::ERR_UNKNOWN_REFUND, 'refund_unreadable' );
		}
		if ( (int) $refund['order'] !== $orderId ) {
			return CommercialResult::fail( AttributionVocabulary::ERR_UNKNOWN_REFUND, 'refund_order_mismatch' );
		}

		// Exact per-product refunded line totals (the ONLY float boundary
		// touch — converted once, fail-closed on unrepresentable values).
		$refundLines = $this->refundLinesByProduct( $refund );

		$out = [];
		foreach ( $this->gateway->listCommissionIds( [ 'order' => $orderId ] ) as $obligationId ) {
			$obligation = $this->gateway->readCommission( (int) $obligationId );
			if ( $obligation === null ) {
				continue; // Vanished between listing and read: typed skip.
			}

			$status = (string) $obligation['status'];
			if ( $status === AttributionVocabulary::COMM_STATUS_REGISTERED ) {
				$out[] = $this->processRegisteredObligation( $obligation, $refund, $refundLines );
				continue;
			}
			if ( $status === AttributionVocabulary::COMM_STATUS_PENDING_FUNDING
				|| $status === AttributionVocabulary::COMM_STATUS_POOL_PENDING ) {
				$out[] = $this->recordSplitAllocation( $obligation, $refund, $refundLines );
				continue;
			}
			// calculated | refund_observed | registered-history-only: no
			// payable exists — nothing to reverse, nothing to invent.
		}

		return CommercialResult::ok( [
			'order'  => $orderId,
			'refund' => $refundId,
			'items'  => $out,
		] );
	}

	/* ------------------------------------------------------------------ */

	/**
	 * Exact canonical refunded line totals per product.
	 *
	 * @param array<string, mixed> $refund
	 * @return array<int, string> product id => canonical decimal string.
	 */
	private function refundLinesByProduct( array $refund ) {
		$floats = [];
		foreach ( is_array( $refund['items'] ) ? $refund['items'] : [] as $row ) {
			$product = (int) $row['product'];
			if ( ! isset( $floats[ $product ] ) ) {
				$floats[ $product ] = 0.0;
			}
			$floats[ $product ] += (float) $row['line_total'];
		}

		$out = [];
		foreach ( $floats as $product => $total ) {
			$canonical = FinancialAmount::fromLegacyAmount( $total );
			if ( $canonical !== null ) {
				$out[ $product ] = $canonical;
			}
			// Unrepresentable product lines are simply absent: the
			// obligations of that product are then not affected —
			// never approximated.
		}

		return $out;
	}

	/**
	 * The registered-obligation path, serialized under the per-obligation
	 * allocation lease (durable boundary). The WHOLE decision — duplicate
	 * probe, cumulative guard, financial operation, allocation append —
	 * runs while the lease is held, so two independent processes can
	 * never interleave the read-modify-write of this obligation's
	 * allocation state.
	 *
	 * P74-D4: when the refund posting would debit a Representative
	 * subledger, the decision body ALSO holds the shared
	 * Representative-scoped lease — acquired INSIDE this lease on the
	 * SAME session (deterministic order: obligation first, Representative
	 * second) and released FIRST (reverse order) by the body's own
	 * finally, so this outer finally always releases the obligation
	 * lease LAST.
	 *
	 * @param array<string, mixed>  $obligation
	 * @param array<string, mixed>  $refund
	 * @param array<int, string>    $refundLines
	 * @return array<string, mixed> Typed outcome row (ids + state only).
	 */
	private function processRegisteredObligation( array $obligation, array $refund, array $refundLines ) {
		$obligationId = (int) $obligation['id'];

		$lease = $this->acquireAllocationLease( $obligationId );
		if ( $lease['state'] === 'busy' ) {
			// Another process holds this obligation's decision: typed,
			// recoverable, records nothing — a later (or admin-retried)
			// processing runs with fresh state under the same lease.
			return [ 'commission' => $obligationId, 'result' => self::LEASE_RESULT_BUSY ];
		}
		if ( $lease['state'] === 'unavailable' ) {
			// Wired but not determinable: fail-closed — never allocate
			// unserialized when serialization was configured.
			return [ 'commission' => $obligationId, 'result' => self::LEASE_RESULT_UNAVAILABLE ];
		}

		try {
			return $this->allocateRegisteredRefund( $obligation, $refund, $refundLines, $lease['db'] );
		} finally {
			// Always released — including on exceptions. A lost connection
			// already released it server-side (session-scoped lock).
			// Released LAST: the body released the shared Representative
			// lease FIRST (reverse acquisition order, P74-D4).
			$this->releaseAllocationLease( $lease['db'], $obligationId );
		}
	}

	/**
	 * The lease-held registered-obligation decision body.
	 *
	 * P74-D4 (owner-approved 2026-11-16): when the posting would debit a
	 * Representative subledger (the obligation's beneficiary identity),
	 * this body additionally holds the SHARED Representative lease —
	 * acquired on the SAME session as the per-obligation lease
	 * (deterministic order: obligation lease first, Representative lease
	 * second), held across the cumulative guard, financial execution and
	 * allocation recording, and released FIRST in the finally (reverse
	 * order). Busy/unavailable are typed fail-closed refusals recorded
	 * BEFORE any posting or allocation persist. The lease SERIALIZES
	 * only — it adds NO balance restriction: the refund still posts when
	 * the Representative's posted balance is insufficient.
	 *
	 * @param array<string, mixed>       $obligation
	 * @param array<string, mixed>       $refund
	 * @param array<int, string>         $refundLines
	 * @param FinancialDbInterface|null  $db  The ALREADY-HELD allocation
	 *      lease's session — the Representative lease is acquired on the
	 *      SAME session (one session holds both named locks). Null =
	 *      legacy unwired lease construction (see
	 *      processRegisteredObligation): a Representative-debiting
	 *      refund then fails closed as `rep_lease_unavailable`; every
	 *      other refund keeps the pre-corrective behavior.
	 * @return array<string, mixed>
	 */
	private function allocateRegisteredRefund( array $obligation, array $refund, array $refundLines, $db = null ) {
		$obligationId = (int) $obligation['id'];
		$refundId     = (int) $refund['id'];
		$productId    = (int) $obligation['product'];

		// Idempotent domain read: any existing allocation entry for this
		// refund means the pair was already processed (the engine key is
		// the structural exactly-once barrier; this is the observable).
		$existing = $this->allocEntryForRefund( $obligationId, $refundId );
		if ( $existing !== null ) {
			return [ 'commission' => $obligationId, 'result' => (string) $existing['state'], 'amount' => (string) $existing['amount'] ];
		}

		if ( ! isset( $refundLines[ $productId ] ) ) {
			return [ 'commission' => $obligationId, 'result' => 'not_affected' ];
		}

		$commAmount = FinancialAmount::fromLegacyAmount( $obligation['amount'] );
		$basisLine  = isset( $obligation['basis']['line_total'] )
			? FinancialAmount::fromLegacyAmount( $obligation['basis']['line_total'] ) : null;
		if ( $commAmount === null || $basisLine === null ) {
			// Invalid source data: fail-closed, never approximated.
			return [ 'commission' => $obligationId, 'result' => 'amount_unpostable' ];
		}

		$allocation = FinancialAmount::proportionalFloor( $commAmount, $refundLines[ $productId ], $basisLine, self::postingCurrency() );
		if ( $allocation === null ) {
			return [ 'commission' => $obligationId, 'result' => 'amount_unpostable' ];
		}
		if ( self::isZero( $allocation ) ) {
			return [ 'commission' => $obligationId, 'result' => 'zero_allocation' ];
		}

		// Beneficiary subledger identity from the attribution source.
		// Hoisted BEFORE the lease acquisition so the shared
		// Representative lease is only taken for refunds that actually
		// debit the Representative subledger (P74-D4 scope); the
		// cumulative guard below still runs INSIDE both leases.
		$beneficiary = $this->beneficiaryTypeOf( $obligation );
		if ( $beneficiary === null ) {
			return [ 'commission' => $obligationId, 'result' => 'invalid_beneficiary' ];
		}

		// P74-D4: Representative-debiting refund → the SHARED
		// Representative lease, acquired SECOND on the SAME session
		// (never re-acquired — this operation already holds the
		// obligation lease and it is a DIFFERENT lock name). Busy /
		// unavailable are typed fail-closed refusals: nothing posted,
		// nothing persisted, the obligation lease is still released by
		// the caller's finally.
		$repLeaseHeld = false;
		if ( $beneficiary === FinancialJournalLine::SUBLEDGER_REPRESENTATIVE ) {
			$repLease = $this->acquireRepresentativeLease( $db, (int) $obligation['party'] );
			if ( $repLease['state'] === 'busy' ) {
				return [ 'commission' => $obligationId, 'result' => self::LEASE_RESULT_REP_BUSY ];
			}
			if ( $repLease['state'] !== 'held' ) {
				return [ 'commission' => $obligationId, 'result' => self::LEASE_RESULT_REP_UNAVAILABLE ];
			}
			$repLeaseHeld = true;
		}

		try {
			// Cumulative guard: never reverse more than the obligation's
			// not-yet-reversed amount (exact string comparison).
			$reversed   = $this->reversedTotal( $obligationId );
			$remaining  = self::subMinor( self::minorUnits( $commAmount ), self::minorUnits( $reversed ) );
			$allocMinor = self::minorUnits( $allocation );
			if ( FinancialAmount::compareIntegerStrings( $allocMinor, $remaining ) > 0 ) {
				$this->appendAllocEntry( $obligationId, [
					'refund' => $refundId,
					'amount' => $allocation,
					'state'  => AttributionVocabulary::REFUND_ALLOC_EXCEEDS,
					'party'  => (int) $obligation['party'],
					'at'     => (int) $this->gateway->currentTime(),
				] );

				return [ 'commission' => $obligationId, 'result' => 'refused_exceeds', 'amount' => $allocation ];
			}

			$identity = $this->resolveIdentity();
			if ( $identity === null || ! $identity instanceof IdentityInterface || ! $identity->isLoggedIn() ) {
				// Hook-context anonymous attempt: typed refusal — recoverable
				// through the admin REST surface (same as registration).
				return [ 'commission' => $obligationId, 'result' => 'unauthenticated' ];
			}

			$engine = $this->resolveEngine();
			if ( $engine === null ) {
				return [ 'commission' => $obligationId, 'result' => 'financial_boundary_unavailable' ];
			}

			$result = $engine->execute(
				new FinancialOperationRequest(
					$identity,
					[
						'obligation_id'   => $obligationId,
						'order_id'        => (int) $obligation['order'],
						'refund_id'       => $refundId,
						'party_id'        => (int) $obligation['party'],
						'beneficiary_type' => $beneficiary,
						'amount'          => $allocation,
						// P7.4 Representative funding model: the reversal side
						// mirrors the ORIGINAL registration funding — the
						// obligation's approved payer identity (absent = the
						// legacy vendor default for historical data; the
						// operation validator + Journal mapper refuse every
						// unsupported shape fail-closed).
						'payer'           => (string) $obligation['payer'],
						'payer_rep'       => (int) $obligation['payerRep'],
						'payer_vendor'    => (int) $obligation['payerVendor'],
					],
					self::FIN_KEY_PREFIX . $refundId . 'c' . $obligationId
				),
				AttributionVocabulary::REFUND_FIN_OP_ID
			);

			if ( $result->status() === FinancialOperationResult::STATUS_COMMITTED
				|| $result->status() === FinancialOperationResult::STATUS_DUPLICATED ) {
				// Committed here, or committed under an earlier request
				// (in-process duplicate anchor): record the allocation.
				$this->appendAllocEntry( $obligationId, [
					'refund' => $refundId,
					'amount' => $allocation,
					'state'  => AttributionVocabulary::REFUND_ALLOC_POSTED,
					'party'  => (int) $obligation['party'],
					'at'     => (int) $this->gateway->currentTime(),
				] );
				if ( $result->status() === FinancialOperationResult::STATUS_COMMITTED ) {
					$this->annotateHistory( $obligationId, (string) $obligation['status'] );
					$this->publish( AttributionVocabulary::EVENT_COMMISSION_REFUND_PROCESSED, [
						'order'      => (int) $obligation['order'],
						'commission' => $obligationId,
						'refund'     => $refundId,
						'party'      => (int) $obligation['party'],
					] );
				}

				return [
					'commission' => $obligationId,
					'result'     => $result->status() === FinancialOperationResult::STATUS_COMMITTED ? 'reversed' : 'already_reversed',
					'amount'     => $allocation,
				];
			}

			// denied | invalid | failed: recoverable, nothing recorded.
			return [
				'commission' => $obligationId,
				'result'     => 'financial_' . (string) $result->status() . ':' . (string) $result->errorCode(),
			];
		} finally {
			// Representative lease released FIRST (reverse acquisition
			// order, P74-D4) — on EVERY path, including exceptions. The
			// obligation lease is released by the caller's finally
			// (LAST). A lost connection already released both
			// server-side (session-scoped locks).
			if ( $repLeaseHeld ) {
				$this->releaseRepresentativeLease( $db, (int) $obligation['party'] );
			}
		}
	}

	/**
	 * The `payer=both` path, serialized under the SAME per-obligation
	 * allocation lease (the split allocation is also a read-modify-write
	 * of the obligation's append-only allocation list).
	 *
	 * @param array<string, mixed>  $obligation
	 * @param array<string, mixed>  $refund
	 * @param array<int, string>    $refundLines
	 * @return array<string, mixed>
	 */
	private function recordSplitAllocation( array $obligation, array $refund, array $refundLines ) {
		$obligationId = (int) $obligation['id'];

		$lease = $this->acquireAllocationLease( $obligationId );
		if ( $lease['state'] === 'busy' ) {
			return [ 'commission' => $obligationId, 'result' => self::LEASE_RESULT_BUSY ];
		}
		if ( $lease['state'] === 'unavailable' ) {
			return [ 'commission' => $obligationId, 'result' => self::LEASE_RESULT_UNAVAILABLE ];
		}

		try {
			return $this->allocateSplitRefund( $obligation, $refund, $refundLines );
		} finally {
			$this->releaseAllocationLease( $lease['db'], $obligationId );
		}
	}

	/**
	 * The lease-held payer=both allocation decision body.
	 *
	 * @param array<string, mixed>  $obligation
	 * @param array<string, mixed>  $refund
	 * @param array<int, string>    $refundLines
	 * @return array<string, mixed>
	 */
	private function allocateSplitRefund( array $obligation, array $refund, array $refundLines ) {
		$obligationId = (int) $obligation['id'];
		$refundId     = (int) $refund['id'];
		$productId    = (int) $obligation['product'];

		$existing = $this->allocEntryForRefund( $obligationId, $refundId );
		if ( $existing !== null ) {
			return [ 'commission' => $obligationId, 'result' => (string) $existing['state'], 'amount' => (string) $existing['amount'] ];
		}

		$payer   = (string) $obligation['payer'];
		$funding = (string) $obligation['funding'];
		if ( $payer !== AgreementVocabulary::PAYER_BOTH
			|| $funding !== AttributionVocabulary::FUNDING_BOTH_SPLIT_UNRESOLVED ) {
			// payer_unresolved / other pending states: no funding
			// identities are known — an allocation would be invented.
			return [ 'commission' => $obligationId, 'result' => 'funding_unresolved' ];
		}

		if ( ! isset( $refundLines[ $productId ] ) ) {
			return [ 'commission' => $obligationId, 'result' => 'not_affected' ];
		}

		$commAmount = FinancialAmount::fromLegacyAmount( $obligation['amount'] );
		$basisLine  = isset( $obligation['basis']['line_total'] )
			? FinancialAmount::fromLegacyAmount( $obligation['basis']['line_total'] ) : null;
		if ( $commAmount === null || $basisLine === null ) {
			return [ 'commission' => $obligationId, 'result' => 'amount_unpostable' ];
		}

		$refundShare = FinancialAmount::proportionalFloor( $commAmount, $refundLines[ $productId ], $basisLine, self::postingCurrency() );
		if ( $refundShare === null ) {
			return [ 'commission' => $obligationId, 'result' => 'amount_unpostable' ];
		}
		if ( self::isZero( $refundShare ) ) {
			return [ 'commission' => $obligationId, 'result' => 'zero_allocation' ];
		}

		// The Agreement ratio term (representative share [0,1]).
		$agreement = $this->gateway->readAgreement( (int) $obligation['agreement'] );
		$ratio     = is_array( $agreement ) && isset( $agreement['terms']['refund_split_ratio'] )
			? AgreementVocabulary::shareRatio( $agreement['terms']['refund_split_ratio'] )
			: null;

		if ( $ratio === null ) {
			// Fail-closed: never a silently invented 50/50 split.
			$this->appendAllocEntry( $obligationId, [
				'refund' => $refundId,
				'amount' => $refundShare,
				'state'  => AttributionVocabulary::REFUND_ALLOC_SPLIT_UNRESOLVED,
				'party'  => (int) $obligation['party'],
				'at'     => (int) $this->gateway->currentTime(),
			] );

			return [ 'commission' => $obligationId, 'result' => 'split_unresolved', 'amount' => $refundShare ];
		}

		$repShare = '0';
		if ( $ratio > 0.0 ) {
			$ratioCanonical = FinancialAmount::fromLegacyAmount( $ratio );
			$repShare       = $ratioCanonical !== null
				? FinancialAmount::proportionalFloor( $refundShare, $ratioCanonical, '1', self::postingCurrency() )
				: null;
			if ( $repShare === null ) {
				return [ 'commission' => $obligationId, 'result' => 'amount_unpostable' ];
			}
		}
		$vendorShare = self::minorToCanonical( self::subMinor( self::minorUnits( $refundShare ), self::minorUnits( $repShare ) ) );

		$this->appendAllocEntry( $obligationId, [
			'refund' => $refundId,
			'amount' => $refundShare,
			'state'  => AttributionVocabulary::REFUND_ALLOC_SPLIT,
			'rep'    => $repShare,
			'vendor' => $vendorShare,
			'party'  => (int) $obligation['party'],
			'at'     => (int) $this->gateway->currentTime(),
		] );
		$this->annotateHistory( $obligationId, (string) $obligation['status'] );

		return [
			'commission' => $obligationId,
			'result'     => 'split_recorded',
			'amount'     => $refundShare,
			'rep'        => $repShare,
			'vendor'     => $vendorShare,
		];
	}

	/* ------------------------------------------------------------------ */

	/**
	 * Acquire the per-obligation allocation lease at the DURABLE
	 * boundary: a site MySQL advisory lock (GET_LOCK(?, 0), non-blocking)
	 * taken through the FinancialDbInterface port — the same
	 * session-scoped lease pattern as FinancialJournalRecovery. The lock
	 * serializes the whole per-obligation allocation decision across
	 * INDEPENDENT PROCESSES AND DATABASE CONNECTIONS: PHP-level locks
	 * are never relied on, and different obligations use different lock
	 * names so their processing stays independent.
	 *
	 * @param int $obligationId
	 * @return array{state:string, db:FinancialDbInterface|null}
	 *      state 'held'        → the lease is HELD (release in finally);
	 *      state 'unwired'     → no lease provider is wired (legacy
	 *                            unwired construction — the
	 *                            pre-corrective behavior; production
	 *                            wiring ALWAYS supplies the provider);
	 *      state 'busy'        → another process holds the lease
	 *                            (contention): a typed recoverable
	 *                            outcome, nothing recorded, never a
	 *                            blocker for a later legitimate refund;
	 *      state 'unavailable' → wired but not determinable (provider
	 *                            failure, non-port value, lock system
	 *                            unavailable) — fail-closed: NEVER
	 *                            allocate unserialized when
	 *                            serialization was configured.
	 */
	private function acquireAllocationLease( $obligationId ) {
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
			$rows = $db->query( 'SELECT GET_LOCK( ?, 0 ) AS lock_result', array( $this->leaseName( $obligationId ) ) );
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
	 * Release the allocation lease (best-effort, ALWAYS called in
	 * finally). A lost connection already released it server-side —
	 * the lock dies with the session.
	 *
	 * @param FinancialDbInterface|null $db
	 * @param int                       $obligationId
	 * @return void
	 */
	private function releaseAllocationLease( $db, $obligationId ) {
		if ( ! $db instanceof FinancialDbInterface ) {
			return;
		}
		try {
			$db->query( 'SELECT RELEASE_LOCK( ? ) AS lock_result', array( $this->leaseName( $obligationId ) ) );
		} catch ( \Throwable $ignored ) {
			// Connection gone: the lease died with it. Never a reason to
			// crash the typed outcome.
		}
	}

	/**
	 * Acquire the SHARED Representative lease (P74-D4,
	 * owner-approved 2026-11-16): the SAME session-scoped
	 * GET_LOCK(?, 0) advisory lease every other Representative
	 * balance-decreasing operation holds (rep-funded registration,
	 * Representative debit adjustment, Representative-beneficiary
	 * payout), byte-equal name — so a refund that debits the
	 * Representative subledger can never interleave with them. MUST be
	 * acquired on the SAME session as the per-obligation allocation
	 * lease (one session holds both named locks) and only AFTER it
	 * (deterministic order); never re-acquired while held.
	 *
	 * @param FinancialDbInterface|null $db    The allocation lease's
	 *      session. Null (legacy unwired lease construction) =
	 *      unavailable — fail-closed, nothing recorded.
	 * @param int                       $repId
	 * @return array{state:string}
	 *      state 'held'        → the lease is HELD (release FIRST in the
	 *                            body's finally, before the caller
	 *                            releases the obligation lease);
	 *      state 'busy'        → another process holds the shared lease
	 *                            (contention): a typed recoverable
	 *                            refusal, nothing recorded, never a
	 *                            blocker for a later legitimate refund;
	 *      state 'unavailable' → unwired provider, provider failure,
	 *                            non-port value or lock system failure —
	 *                            fail-closed: NEVER post the refund
	 *                            unserialized when serialization was
	 *                            configured.
	 */
	private function acquireRepresentativeLease( $db, $repId ) {
		if ( ! $db instanceof FinancialDbInterface ) {
			return [ 'state' => 'unavailable' ];
		}

		try {
			$rows = $db->query( 'SELECT GET_LOCK( ?, 0 ) AS lock_result', array( $this->repLeaseName( $repId ) ) );
		} catch ( \Throwable $lockFailure ) {
			return [ 'state' => 'unavailable' ];
		}
		if ( count( $rows ) !== 1 ) {
			return [ 'state' => 'unavailable' ];
		}
		$value = $rows[0]['lock_result'];

		return is_numeric( $value ) && (int) $value === 1
			? [ 'state' => 'held' ]
			: [ 'state' => 'busy' ];
	}

	/**
	 * Release the shared Representative lease (best-effort, ALWAYS in
	 * the body's finally — FIRST, reverse acquisition order). A lost
	 * connection already released it server-side — the lock dies with
	 * the session.
	 *
	 * @param FinancialDbInterface|null $db
	 * @param int                       $repId
	 * @return void
	 */
	private function releaseRepresentativeLease( $db, $repId ) {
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
	 * Advisory-lock name for the shared Representative lease — the
	 * settlement service's beneficiary lease for the representative
	 * subledger identity (same literal convention as
	 * CommissionService/AdjustmentService; ≤64 chars, oversized names
	 * hashed deterministically like SettlementService::leaseName).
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
	 * Advisory-lock name for one obligation's allocation decision
	 * (MySQL GET_LOCK names are limited to 64 chars — oversized ids are
	 * hashed deterministically, so the name stays stable per obligation).
	 *
	 * @param int $obligationId
	 * @return string
	 */
	private function leaseName( $obligationId ) {
		$name = self::LEASE_PREFIX . (int) $obligationId;
		if ( strlen( $name ) <= 64 ) {
			return $name;
		}

		return self::LEASE_PREFIX . md5( $name );
	}

	/**
	 * The posting currency: the DEFAULT currency (obligations carry no
	 * currency of their own; no implicit conversion is ever performed —
	 * the posting validator enforces the site's allowed set).
	 *
	 * @return string
	 */
	private static function postingCurrency() {
		return FinancialCurrencies::DEFAULT_CURRENCY;
	}

	/**
	 * Whether a canonical amount is ZERO at the posting currency's
	 * minor units (renderings are exponent-padded, e.g. '0.00').
	 *
	 * @param string $amount
	 * @return bool
	 */
	private static function isZero( $amount ) {
		return FinancialAmount::compareIntegerStrings( self::minorUnits( $amount ), '0' ) === 0;
	}

	/**
	 * Integer minor units of a canonical amount at the posting currency,
	 * '0' when the value is not exactly representable (callers compare
	 * with fail-closed guards, never silently).
	 *
	 * @param string $amount
	 * @return string Digit-only string.
	 */
	private static function minorUnits( $amount ) {
		$minor = FinancialCurrencies::amountMinorUnits( self::postingCurrency(), (string) $amount );

		return $minor !== null ? $minor : '0';
	}

	/**
	 * Exact a - b on minor-unit strings (a >= b required by callers).
	 *
	 * @param string $a
	 * @param string $b
	 * @return string
	 */
	private static function subMinor( $a, $b ) {
		return FinancialAmount::compareIntegerStrings( $a, $b ) >= 0
			? FinancialAmount::subIntegerStrings( $a, $b )
			: '0';
	}

	/**
	 * @param string $minorUnits
	 * @return string Canonical decimal string (never null; '0' fallback).
	 */
	private static function minorToCanonical( $minorUnits ) {
		$exponent = FinancialCurrencies::exponent( self::postingCurrency() );
		$out      = FinancialCurrencies::minorUnitsToCanonical( (string) $minorUnits, $exponent );

		return $out !== null ? $out : '0';
	}

	/**
	 * Beneficiary subledger type from the obligation's attribution kind,
	 * or null when the source cannot provide one (fail-closed).
	 *
	 * @param array<string, mixed> $obligation
	 * @return string|null
	 */
	private function beneficiaryTypeOf( array $obligation ) {
		$attribution = $this->gateway->readAttribution( (int) $obligation['attribution'] );
		$kind        = is_array( $attribution ) ? (string) $attribution['kind'] : '';
		if ( in_array( $kind, AttributionModule::commissionSubledgerTypes(), true ) ) {
			return $kind;
		}

		return null;
	}

	/**
	 * The allocation list entry for one refund id, or null.
	 *
	 * @param int $obligationId
	 * @param int $refundId
	 * @return array<string, mixed>|null
	 */
	private function allocEntryForRefund( $obligationId, $refundId ) {
		foreach ( $this->gateway->readCommissionRefundAlloc( $obligationId ) as $entry ) {
			if ( is_array( $entry ) && isset( $entry['refund'] ) && (int) $entry['refund'] === (int) $refundId ) {
				return $entry;
			}
		}

		return null;
	}

	/**
	 * Exact sum of the POSTED reversal amounts of an obligation.
	 *
	 * @param int $obligationId
	 * @return string Canonical decimal string ('0' when none).
	 */
	private function reversedTotal( $obligationId ) {
		$total = '0';
		foreach ( $this->gateway->readCommissionRefundAlloc( $obligationId ) as $entry ) {
			if ( ! is_array( $entry ) || (string) ( isset( $entry['state'] ) ? $entry['state'] : '' ) !== AttributionVocabulary::REFUND_ALLOC_POSTED ) {
				continue;
			}
			$amount = (string) ( isset( $entry['amount'] ) ? $entry['amount'] : '0' );
			if ( ! FinancialAmount::isCanonicalPositive( $amount ) ) {
				continue; // Malformed history never poisons the total.
			}
			$total = FinancialCurrencies::addIntegerStrings( $total, self::minorUnits( $amount ) );
		}

		return self::minorToCanonical( $total );
	}

	/**
	 * Append ONE allocation entry (append-only; never rewritten).
	 *
	 * @param int                  $obligationId
	 * @param array<string, mixed> $entry
	 * @return void
	 */
	private function appendAllocEntry( $obligationId, array $entry ) {
		$list   = $this->gateway->readCommissionRefundAlloc( $obligationId );
		$list[] = $entry;
		$this->gateway->updateCommissionMeta( (int) $obligationId, [
			CommercialGateway::COMM_META_REFUND_ALLOC => $list,
		] );
	}

	/**
	 * History annotation (append-only, content-free shape).
	 *
	 * @param int    $obligationId
	 * @param string $status Current status (from == to: annotation only).
	 * @return void
	 */
	private function annotateHistory( $obligationId, $status ) {
		$obligation = $this->gateway->readCommission( $obligationId );
		if ( $obligation === null ) {
			return;
		}
		$history = is_array( $obligation['history'] ) ? $obligation['history'] : [];
		$history = AttributionVocabulary::historyEntry(
			$history,
			count( $history ) + 1,
			(int) $this->gateway->currentTime(),
			$status,
			$status,
			0
		);
		$this->gateway->updateCommissionMeta( (int) $obligationId, [
			CommercialGateway::COMM_META_HISTORY => $history,
		] );
	}

	/**
	 * @return IdentityInterface|null
	 */
	private function resolveIdentity() {
		if ( is_callable( $this->identityProvider ) ) {
			$resolved = call_user_func( $this->identityProvider );

			return $resolved instanceof IdentityInterface ? $resolved : null;
		}

		return null;
	}

	/**
	 * @return FinancialEngine|null
	 */
	private function resolveEngine() {
		if ( is_callable( $this->financialProvider ) ) {
			$resolved = call_user_func( $this->financialProvider );

			return $resolved instanceof FinancialEngine ? $resolved : null;
		}

		return null;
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
}
