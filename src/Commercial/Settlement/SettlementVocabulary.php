<?php
/**
 * Settlement & Allocation domain shared vocabulary (Phase 7.3).
 *
 * CLOSED vocabularies, typed blocker codes and event names for the
 * P7.3 Settlement & Allocation Engine. Pure value logic — NO WordPress
 * calls, NO persistence, NO computation.
 *
 * Scope boundary (owner spec, binding): P7.3 prepares settlements UP TO
 * the approval/payment boundary. NO approval execution, NO banking, NO
 * reconciliation, NO payout posting happens here — those are Phase 7.4
 * owner decisions. A `ready_for_approval` batch is therefore the
 * TERMINAL state this engine ever produces, exactly like `registered`
 * is the terminal financial state of the P6/P7.1 obligation lifecycle.
 *
 * Lifecycle states: the owner-supplied candidate states
 * (draft / calculated / reserved / ready-for-approval) were checked
 * against the existing architecture before adoption: they follow the
 * same closed-vocabulary + append-only-history shape as the P6
 * obligation statuses and the P5 agreement statuses, and they add NO
 * state to any existing record — they live on the NEW settlement batch
 * record only. Two auxiliary states (cancelled, failed) exist for the
 * failure/retry paths the owner spec requires; both release any
 * reservation they hold.
 *
 * Transition map (closed):
 *
 *   draft            → calculated | cancelled
 *   calculated       → reserved   | cancelled
 *   reserved         → ready_for_approval | failed | cancelled
 *   failed           → draft (retry re-derivation) | cancelled
 *   ready_for_approval → approved (P7.4 managerial approval) | cancelled
 *                      (the rejection path — durable reason, released
 *                      reservations, obligations re-eligible)
 *   approved         → paying (dispatch under the payment lease) |
 *                      cancelled (cancel BEFORE dispatch only)
 *   paying           → paid | payment_pending | payment_failed
 *                      (ONLY confirmed durable outcomes; an ambiguous
 *                      dispatch NEVER lands on payment_failed)
 *   payment_pending  → paid | payment_failed | reconciliation_required
 *                      (only through inquiry/reconciliation evidence)
 *   payment_failed   → approved (bounded safe retry re-arm) | cancelled
 *   reconciliation_required → paid | payment_failed (only through
 *                      established reconciliation evidence)
 *   paid             → (terminal)
 *   cancelled        → (terminal)
 *
 * P7.4 invariants carried over: an ambiguous (pending/unknown) outcome
 * NEVER releases reservations or re-opens eligibility; `cancelled` and
 * `payment_failed` release the reservations they hold (funds did NOT
 * move); `paid` releases nothing (money moved, everything closed).
 *
 * @package SMA\Commercial\Settlement
 */

namespace SMA\Commercial\Settlement;

final class SettlementVocabulary {

	/** Closed static authority: no instances. */
	private function __construct() {}

	/* ==================================================================
	 * Batch lifecycle statuses (closed)
	 * ================================================================== */

	const BATCH_DRAFT      = 'draft';
	const BATCH_CALCULATED = 'calculated';
	const BATCH_RESERVED   = 'reserved';
	const BATCH_READY      = 'ready_for_approval';
	const BATCH_CANCELLED  = 'cancelled';
	const BATCH_FAILED     = 'failed';

	/* P7.4 payment-lifecycle statuses (the owner-spec semantic states;
	 * `payment_dispatch_in_progress` is the dispatch-in-progress state,
	 * `payment_pending` the pending/unknown provider outcome). */
	const BATCH_APPROVED   = 'approved';                 // approved, awaiting dispatch.
	const BATCH_PAYING     = 'payment_dispatch_in_progress';
	const BATCH_PENDING    = 'payment_pending';          // pending/unknown.
	const BATCH_PAID       = 'paid';                     // confirmed success.
	const BATCH_PAY_FAILED = 'payment_failed';           // confirmed failure.
	const BATCH_RECONCILE  = 'reconciliation_required';

	/**
	 * All batch statuses (closed; presence in this list is the only
	 * status admission test).
	 *
	 * @return string[]
	 */
	public static function batchStatuses() {
		return [
			self::BATCH_DRAFT,
			self::BATCH_CALCULATED,
			self::BATCH_RESERVED,
			self::BATCH_READY,
			self::BATCH_CANCELLED,
			self::BATCH_FAILED,
			self::BATCH_APPROVED,
			self::BATCH_PAYING,
			self::BATCH_PENDING,
			self::BATCH_PAID,
			self::BATCH_PAY_FAILED,
			self::BATCH_RECONCILE,
		];
	}

	/**
	 * Statuses in which a batch (and its obligations' membership) is
	 * ACTIVE: membership blocks re-entry into another batch. Cancelled
	 * and failed batches release their obligations. Post-P7.4: a paid
	 * batch stays BOUND (its obligations are consumed by the payment —
	 * blocked by settledTotal, never re-opened).
	 *
	 * @return string[]
	 */
	public static function activeBatchStatuses() {
		return [
			self::BATCH_DRAFT,
			self::BATCH_CALCULATED,
			self::BATCH_RESERVED,
			self::BATCH_READY,
			self::BATCH_APPROVED,
			self::BATCH_PAYING,
			self::BATCH_PENDING,
			self::BATCH_PAY_FAILED,
			self::BATCH_RECONCILE,
			self::BATCH_PAID,
		];
	}

	/**
	 * The valid transition map (from => allowed targets). Terminal
	 * statuses map to an empty list.
	 *
	 * @return array<string, string[]>
	 */
	public static function batchTransitions() {
		return [
			self::BATCH_DRAFT      => [ self::BATCH_CALCULATED, self::BATCH_CANCELLED ],
			self::BATCH_CALCULATED => [ self::BATCH_RESERVED, self::BATCH_CANCELLED ],
			self::BATCH_RESERVED   => [ self::BATCH_READY, self::BATCH_FAILED, self::BATCH_CANCELLED ],
			self::BATCH_FAILED     => [ self::BATCH_DRAFT, self::BATCH_CANCELLED ],
			self::BATCH_READY      => [ self::BATCH_APPROVED, self::BATCH_CANCELLED ],
			self::BATCH_APPROVED   => [ self::BATCH_PAYING, self::BATCH_CANCELLED ],
			self::BATCH_PAYING     => [ self::BATCH_PAID, self::BATCH_PENDING, self::BATCH_PAY_FAILED ],
			self::BATCH_PENDING    => [ self::BATCH_PAID, self::BATCH_PAY_FAILED, self::BATCH_RECONCILE ],
			self::BATCH_PAY_FAILED => [ self::BATCH_APPROVED, self::BATCH_CANCELLED ],
			self::BATCH_RECONCILE  => [ self::BATCH_PAID, self::BATCH_PAY_FAILED ],
			self::BATCH_PAID       => [],
			self::BATCH_CANCELLED  => [],
		];
	}

	/**
	 * Whether from → to is a valid batch transition.
	 *
	 * @param string $from
	 * @param string $to
	 * @return bool
	 */
	public static function canTransition( $from, $to ) {
		if ( ! self::inVocabulary( $from, self::batchStatuses() )
			|| ! self::inVocabulary( $to, self::batchStatuses() ) ) {
			return false;
		}

		return in_array( $to, self::batchTransitions()[ $from ], true );
	}

	/* ==================================================================
	 * Obligation settlement membership states (closed)
	 * ================================================================== */

	/**
	 * Membership entries are appended on the obligation's settlement
	 * list at join time and at every member-affecting batch state
	 * change. The LATEST entry for a batch defines the membership
	 * state; obligation-level values mirror the batch status plus the
	 * explicit leave marker.
	 */
	const MEMBER_JOINED   = 'joined';       // appended when the obligation enters a batch (draft)
	const MEMBER_STATE    = 'state';        // appended when the owning batch changes state
	const MEMBER_LEFT     = 'left';         // appended when the obligation leaves (cancel/drop)
	const MEMBER_SETTLED  = 'settled';      // appended when the owning batch reaches ready_for_approval

	const MEMBER_ACTIONS = [
		self::MEMBER_JOINED,
		self::MEMBER_STATE,
		self::MEMBER_LEFT,
		self::MEMBER_SETTLED,
	];

	/* ==================================================================
	 * Allocation states (closed; point-in-time mirror of the batch)
	 * ================================================================== */

	const ALLOC_CALCULATED = 'calculated';
	const ALLOC_RESERVED   = 'reserved';
	const ALLOC_READY      = 'ready_for_approval';
	const ALLOC_RELEASED   = 'released';
	const ALLOC_DROPPED    = 'dropped';
	const ALLOC_PAID       = 'paid';       // P7.4: consumed by a confirmed payment.

	const ALLOC_STATES = [
		self::ALLOC_CALCULATED,
		self::ALLOC_RESERVED,
		self::ALLOC_READY,
		self::ALLOC_RELEASED,
		self::ALLOC_DROPPED,
		self::ALLOC_PAID,
	];

	/* ==================================================================
	 * P7.4 payment-record states (closed; the payment record carries
	 * its OWN state — non-overlapping, mapped 1:1 onto the owner-spec
	 * semantic states; the BATCH status mirrors it)
	 * ================================================================== */

	const PAY_AWAITING_DISPATCH = 'approved_awaiting_dispatch';
	const PAY_DISPATCHING       = 'dispatch_in_progress';
	const PAY_PENDING_UNKNOWN   = 'pending_unknown';
	const PAY_CONFIRMED_SUCCESS = 'confirmed_success';
	const PAY_CONFIRMED_FAILURE = 'confirmed_failure';
	const PAY_RETRY_ELIGIBLE    = 'retry_eligible';
	const PAY_RECONCILE_REQUIRED = 'reconciliation_required';
	const PAY_RECONCILED_CLOSED = 'reconciled_closed';

	const PAY_STATES = [
		self::PAY_AWAITING_DISPATCH,
		self::PAY_DISPATCHING,
		self::PAY_PENDING_UNKNOWN,
		self::PAY_CONFIRMED_SUCCESS,
		self::PAY_CONFIRMED_FAILURE,
		self::PAY_RETRY_ELIGIBLE,
		self::PAY_RECONCILE_REQUIRED,
		self::PAY_RECONCILED_CLOSED,
	];

	/**
	 * Payment-record states that may enter a DISPATCH (fresh or
	 * crash-recovery re-issue under the SAME idempotency key; the
	 * provider-side dedupe contract makes the re-issue a no-op when the
	 * first call actually landed). Everything else is refused typed.
	 *
	 * @return string[]
	 */
	public static function dispatchablePaymentStates() {
		return [
			self::PAY_AWAITING_DISPATCH,
			self::PAY_DISPATCHING, // Crash-after-call recovery; providerRef present → inquiry first.
		];
	}

	/* ==================================================================
	 * P7.4 reconciliation discrepancy classes (closed)
	 * ================================================================== */

	const REC_MATCHED                        = 'matched';
	const REC_PROVIDER_SUCCESS_UNREFLECTED   = 'provider_success_not_reflected';
	const REC_INTERNAL_SUCCESS_NO_LEDGER     = 'internal_success_without_ledger';
	const REC_PROVIDER_FAILURE_INTERNAL_SUCCESS = 'provider_failure_internal_success';
	const REC_AMOUNT_MISMATCH                = 'amount_mismatch';
	const REC_CURRENCY_MISMATCH              = 'currency_mismatch';
	const REC_REFERENCE_MISMATCH             = 'beneficiary_reference_mismatch';
	const REC_DUPLICATE_PROVIDER_REF         = 'duplicate_provider_reference';
	const REC_MISSING_PROVIDER_REF           = 'missing_provider_reference';
	const REC_UNRESOLVABLE                   = 'unresolvable_outcome';
	const REC_STATE_INCONSISTENT             = 'ledger_reservation_payment_state_inconsistent';

	const REC_CLASSES = [
		self::REC_MATCHED,
		self::REC_PROVIDER_SUCCESS_UNREFLECTED,
		self::REC_INTERNAL_SUCCESS_NO_LEDGER,
		self::REC_PROVIDER_FAILURE_INTERNAL_SUCCESS,
		self::REC_AMOUNT_MISMATCH,
		self::REC_CURRENCY_MISMATCH,
		self::REC_REFERENCE_MISMATCH,
		self::REC_DUPLICATE_PROVIDER_REF,
		self::REC_MISSING_PROVIDER_REF,
		self::REC_UNRESOLVABLE,
		self::REC_STATE_INCONSISTENT,
	];

	/* ==================================================================
	 * Typed blocker codes (eligibility + lifecycle failures)
	 * ================================================================== */

	const ERR_UNKNOWN_OBLIGATION   = 'unknown_obligation';
	const ERR_UNKNOWN_BATCH        = 'unknown_batch';
	const ERR_UNKNOWN_ALLOC        = 'unknown_allocation';
	const ERR_NOT_REGISTERED       = 'not_registered';
	const ERR_NOT_DURABLE_POSTED   = 'not_durable_posted';
	const ERR_SETTLEMENT_HOLD      = 'settlement_hold';
	const ERR_ATTRIBUTION_DISPUTED = 'attribution_disputed';
	const ERR_REFUND_SPLIT_UNRESOLVED = 'refund_split_unresolved';
	const ERR_ALREADY_IN_BATCH     = 'already_in_active_batch';
	const ERR_ALREADY_SETTLED      = 'already_settled';
	const ERR_AMOUNT_UNPOSTABLE    = 'amount_unpostable';
	const ERR_ZERO_NET             = 'zero_net';
	const ERR_INSUFFICIENT_AVAILABLE = 'insufficient_available';
	const ERR_DURABLE_UNAVAILABLE  = 'durable_boundary_unavailable';
	const ERR_LEASE_BUSY           = 'lease_busy';
	const ERR_LEASE_UNAVAILABLE    = 'lease_unavailable';
	const ERR_INVALID_TRANSITION   = 'invalid_status_transition';
	const ERR_TERMINAL_STATE       = 'terminal_state';
	const ERR_NOT_FOUND            = 'not_found';
	const ERR_FORBIDDEN            = 'not_authorized';
	const ERR_HOLD_EXISTS          = 'hold_already_open';
	const ERR_NO_OPEN_HOLD         = 'no_open_hold';
	const ERR_INVALID_REASON       = 'invalid_reason';
	const ERR_INVALID_BENEFICIARY  = 'invalid_beneficiary';
	const ERR_INVALID_CURRENCY     = 'unsupported_currency';
	const ERR_INVALID_INPUT        = 'invalid_input';
	const ERR_EMPTY_BATCH          = 'no_eligible_obligations';
	const ERR_DUPLICATE_KEY        = 'duplicate_idempotency_key';

	/* P7.4 approval / payment / reconciliation typed codes. */
	const ERR_INVALID_NOTE         = 'invalid_note';
	const ERR_PAYMENT_ADAPTER_UNAVAILABLE = 'payment_adapter_unavailable';
	const ERR_UNKNOWN_PAYMENT      = 'unknown_payment';
	const ERR_PAYMENT_PENDING      = 'payment_outcome_pending';
	const ERR_RETRY_EXHAUSTED      = 'retry_exhausted';
	const ERR_CALLBACK_UNVERIFIED  = 'callback_unverified';
	const ERR_CALLBACK_UNKNOWN     = 'callback_unknown_payment';
	const ERR_RECONCILIATION_REQUIRED = 'reconciliation_required';
	const ERR_AMOUNT_MISMATCH      = 'amount_mismatch';
	const ERR_CURRENCY_MISMATCH    = 'currency_mismatch';
	const ERR_REFERENCE_MISMATCH   = 'beneficiary_reference_mismatch';
	const ERR_DUPLICATE_PROVIDER_REF = 'duplicate_provider_reference';
	const ERR_FINANCIAL_UNAVAILABLE = 'financial_boundary_unavailable';
	const ERR_PAYMENT_INCONSISTENT = 'payment_state_inconsistent';

	/* ==================================================================
	 * Event names (ids-only payloads, P4.3 dispatcher)
	 * ================================================================== */

	const EVENT_BATCH_CREATED   = 'commercial.settlement.batch_created';
	const EVENT_BATCH_CALCULATED = 'commercial.settlement.batch_calculated';
	const EVENT_BATCH_RESERVED  = 'commercial.settlement.batch_reserved';
	const EVENT_BATCH_READY     = 'commercial.settlement.batch_ready_for_approval';
	const EVENT_BATCH_CANCELLED = 'commercial.settlement.batch_cancelled';
	const EVENT_BATCH_FAILED    = 'commercial.settlement.batch_failed';
	const EVENT_HOLD_SET        = 'commercial.settlement.hold_set';
	const EVENT_HOLD_RELEASED   = 'commercial.settlement.hold_released';

	/* P7.4 approval + payment lifecycle events (ids-only payloads). */
	const EVENT_BATCH_APPROVED   = 'commercial.settlement.batch_approved';
	const EVENT_BATCH_REJECTED   = 'commercial.settlement.batch_rejected';
	const EVENT_PAYMENT_DISPATCHED = 'commercial.settlement.payment_dispatched';
	const EVENT_PAYMENT_PENDING  = 'commercial.settlement.payment_pending';
	const EVENT_PAYMENT_FAILED   = 'commercial.settlement.payment_failed';
	const EVENT_PAYMENT_PAID     = 'commercial.settlement.payment_paid';
	const EVENT_RECONCILIATION_REQUIRED = 'commercial.settlement.reconciliation_required';

	/* ==================================================================
	 * P7.4 bounded values + the payout posting identity
	 * ================================================================== */

	/** Bounded safe retry budget per logical payment (attempts). */
	const MAX_PAYMENT_ATTEMPTS = 3;

	/** The P7.4 payout financial operation id (registered under the
	 * settlement module's own engine claim — the registry enforces the
	 * claim-owner prefix, exactly like the attribution ops). */
	const PAYOUT_FIN_OP_ID = 'commercial.settlement.payout';

	/** Idempotency-key prefix of the payout posting (ONE financial
	 * event per logical batch payment, ever). */
	const PAYOUT_KEY_PREFIX = 'settle_pay';

	/** The payment intent idempotency-key prefix (per batch). */
	const PAYMENT_KEY_PREFIX = 'settle_intent_';

	/**
	 * @param mixed $value
	 * @param array $allowed
	 * @return bool
	 */
	public static function inVocabulary( $value, array $allowed ) {
		return is_string( $value ) && in_array( $value, $allowed, true );
	}

	/**
	 * Settlement history entry (obligation + batch records): append-only,
	 * content-free shape like the established P5/P6 history
	 * [seq, at, from, to, actor] extended with the settlement marker.
	 *
	 * @param mixed[] $existing
	 * @param int     $seq
	 * @param int     $at
	 * @param string  $from
	 * @param string  $to
	 * @param int     $actorId
	 * @param string  $action Membership action marker (MEMBER_*).
	 * @param int     $batchId
	 * @return mixed[]
	 */
	public static function historyEntry( array $existing, $seq, $at, $from, $to, $actorId, $action = '', $batchId = 0 ) {
		$existing[] = [
			'seq'    => (int) $seq,
			'at'     => (int) $at,
			'from'   => (string) $from,
			'to'     => (string) $to,
			'actor'  => (int) $actorId,
			'action' => (string) $action,
			'batch'  => (int) $batchId,
		];

		return $existing;
	}

	/**
	 * The beneficiary subledger types a settlement batch may carry —
	 * EXACTLY the commission beneficiary identities the attribution
	 * module owns (ONE source of truth; the payer side is never a
	 * settlement beneficiary).
	 *
	 * @return string[]
	 */
	public static function beneficiaryTypes() {
		return \SMA\Commercial\Attribution\AttributionModule::commissionSubledgerTypes();
	}
}
