<?php
/**
 * Attribution + Commission domain shared vocabulary (Phase 6).
 *
 * CLOSED vocabularies, typed error codes and event names for the
 * attribution and commission domains. Pure value logic — NO WordPress
 * calls, NO persistence, NO computation. The approved Phase 6 brief
 * fixes the domain contracts:
 *
 *  - Attribution statuses: attributed | voided | refund_observed — a
 *    conflict record is a SEPARATE record kind, never a status rewrite.
 *  - Attribution kinds: affiliate | marketer | conflict.
 *  - Commission obligation statuses: calculated | pool_pending |
 *    pending_funding | registered | refund_observed. `registered` is the
 *    FURTHEST state the financial boundary ever produces: registration in
 *    the configured ledger is NEVER a payment and never claimed as one.
 *  - Funding states: resolved | payer_unresolved | both_split_unresolved.
 *
 * Rule version: every persisted obligation carries the calculation rule
 * version so historical results stay reproducible against their recorded
 * inputs (approved Phase 6 commission-correctness requirement).
 *
 * @package SMA\Commercial\Attribution
 */

namespace SMA\Commercial\Attribution;

final class AttributionVocabulary {

	/** Calculation rule version (any behavior change MUST bump this). */
	const RULE_VERSION = 'p6-1';

	/* Attribution kinds. */
	const KIND_AFFILIATE = 'affiliate';
	const KIND_MARKETER  = 'marketer';
	const KIND_CONFLICT  = 'conflict';

	const KINDS = [
		self::KIND_AFFILIATE,
		self::KIND_MARKETER,
		self::KIND_CONFLICT,
	];

	/* Attribution lifecycle statuses. */
	const ATTR_STATUS_ATTRIBUTED = 'attributed';
	const ATTR_STATUS_VOIDED     = 'voided';
	const ATTR_STATUS_REFUND     = 'refund_observed';

	const ATTR_STATUSES = [
		self::ATTR_STATUS_ATTRIBUTED,
		self::ATTR_STATUS_VOIDED,
		self::ATTR_STATUS_REFUND,
	];

	/* Commission obligation statuses. */
	const COMM_STATUS_CALCULATED     = 'calculated';
	const COMM_STATUS_POOL_PENDING   = 'pool_pending';
	const COMM_STATUS_PENDING_FUNDING = 'pending_funding';
	const COMM_STATUS_REGISTERED     = 'registered';
	const COMM_STATUS_REFUND_OBSERVED = 'refund_observed';

	const COMM_STATUSES = [
		self::COMM_STATUS_CALCULATED,
		self::COMM_STATUS_POOL_PENDING,
		self::COMM_STATUS_PENDING_FUNDING,
		self::COMM_STATUS_REGISTERED,
		self::COMM_STATUS_REFUND_OBSERVED,
	];

	/* Funding states (payer responsibility traceability). */
	const FUNDING_RESOLVED             = 'resolved';
	const FUNDING_PAYER_UNRESOLVED     = 'payer_unresolved';
	const FUNDING_BOTH_SPLIT_UNRESOLVED = 'both_split_unresolved';

	const FUNDING_STATES = [
		self::FUNDING_RESOLVED,
		self::FUNDING_PAYER_UNRESOLVED,
		self::FUNDING_BOTH_SPLIT_UNRESOLVED,
	];

	/* Order lifecycle statuses the engine reacts to (WooCommerce). */
	const ORDER_STATUS_COMPLETED = 'completed';
	const ORDER_STATUS_CANCELLED = 'cancelled';
	const ORDER_STATUS_FAILED    = 'failed';
	const ORDER_STATUS_REFUNDED  = 'refunded';

	/* Error codes (closed, value-free). */
	const ERR_MODULE_DISABLED  = 'module_disabled';
	const ERR_UNKNOWN_ORDER    = 'unknown_order';
	const ERR_NO_CANDIDATE     = 'no_attribution_candidate';
	const ERR_CONFLICT         = 'attribution_conflict';
	const ERR_DUPLICATE        = 'duplicate_attribution';
	const ERR_UNKNOWN_ATTRIBUTION = 'unknown_attribution';
	const ERR_NOT_AUTHORIZED   = 'not_authorized';
	const ERR_UNKNOWN_COMMISSION  = 'unknown_obligation';
	const ERR_POOL_UNCONFIGURED   = 'pool_distribution_unconfigured';
	const ERR_PAYER_UNRESOLVED    = 'payer_unresolved';
	const ERR_ALREADY_REGISTERED  = 'already_registered';
	const ERR_INVALID_STATUS      = 'invalid_status_transition';
	const ERR_INVALID_PARTICIPANT = 'invalid_participant';
	const ERR_FINANCIAL_UNAVAILABLE = 'financial_boundary_unavailable';

	/* P7.4 — Representative funding model (owner-approved 2026-11-15).
	 * A Representative-FUNDED registration and a Representative DEBIT
	 * adjustment are permitted only against the representative's posted
	 * payable balance; insufficient funding is a typed, fail-closed
	 * refusal (no posting, no status transition). */
	const ERR_INSUFFICIENT_REP_FUNDING = 'insufficient_representative_funding';
	const ERR_REP_LEASE_BUSY        = 'representative_lease_busy';
	const ERR_REP_LEASE_UNAVAILABLE = 'representative_lease_unavailable';

	/* P7.2 — refund + adjustment integration error codes (closed). */
	const ERR_UNKNOWN_REFUND       = 'unknown_refund';
	const ERR_REFUND_UNREADABLE    = 'refund_unreadable';
	const ERR_REFUND_NOT_ALLOCATABLE = 'refund_not_allocatable';
	const ERR_REFUND_EXCEEDS       = 'refund_exceeds_commission';
	const ERR_UNKNOWN_ADJUSTMENT   = 'unknown_adjustment';
	const ERR_INVALID_AMOUNT       = 'invalid_amount';
	const ERR_INVALID_CURRENCY     = 'unsupported_currency';
	const ERR_INVALID_BENEFICIARY  = 'invalid_beneficiary';
	const ERR_INVALID_DIRECTION    = 'invalid_direction';
	const ERR_INVALID_REASON       = 'invalid_reason';

	/* Event names (all payloads ids-only, P4.3 dispatcher). */
	const EVENT_ATTRIBUTION_RECORDED = 'commercial.attribution.recorded';
	const EVENT_ATTRIBUTION_CONFLICT = 'commercial.attribution.conflict';
	const EVENT_ATTRIBUTION_VOIDED   = 'commercial.attribution.voided';
	const EVENT_ATTRIBUTION_REFUND   = 'commercial.attribution.refund_observed';
	const EVENT_COMMISSION_CALCULATED = 'commercial.commission.calculated';
	const EVENT_COMMISSION_POOL_PENDING = 'commercial.commission.pool_pending';
	const EVENT_COMMISSION_REFUND    = 'commercial.commission.refund_observed';

	/* P7.2 event names (ids-only payloads, P4.3 dispatcher). */
	const EVENT_COMMISSION_REFUND_PROCESSED = 'commercial.commission.refund_processed';
	const EVENT_ADJUSTMENT_RECORDED  = 'commercial.financial.adjustment_recorded';

	/* P7.2 financial operation ids (module claim `commercial.attribution`). */
	const REFUND_FIN_OP_ID      = 'commercial.attribution.process_refund';
	const ADJUSTMENT_FIN_OP_ID  = 'commercial.attribution.financial_adjustment';

	/* Refund allocation states (closed, per obligation refund-alloc list). */
	const REFUND_ALLOC_POSTED   = 'posted';
	const REFUND_ALLOC_UNREGISTERED = 'unregistered';
	const REFUND_ALLOC_SPLIT    = 'split';
	const REFUND_ALLOC_SPLIT_UNRESOLVED = 'split_unresolved';
	const REFUND_ALLOC_EXCEEDS  = 'refused_exceeds';
	const REFUND_ALLOC_UNALLOCATABLE = 'unallocatable';

	const REFUND_ALLOC_STATES = [
		self::REFUND_ALLOC_POSTED,
		self::REFUND_ALLOC_UNREGISTERED,
		self::REFUND_ALLOC_SPLIT,
		self::REFUND_ALLOC_SPLIT_UNRESOLVED,
		self::REFUND_ALLOC_EXCEEDS,
		self::REFUND_ALLOC_UNALLOCATABLE,
	];

	/* P7.2 adjustment directions (closed): effect on the beneficiary payable. */
	const ADJUST_DIRECTION_INCREASE = 'increase';
	const ADJUST_DIRECTION_DECREASE = 'decrease';

	const ADJUST_DIRECTIONS = [
		self::ADJUST_DIRECTION_INCREASE,
		self::ADJUST_DIRECTION_DECREASE,
	];

	/**
	 * @param mixed $value
	 * @return bool
	 */
	public static function inVocabulary( $value, array $allowed ) {
		return is_string( $value ) && in_array( $value, $allowed, true );
	}

	/**
	 * Attribution fingerprint (deterministic, ids-only): the candidate set
	 * that a (order, product) scan produced. Conflict records dedupe on
	 * this; single-candidate records on (order, product, kind, party).
	 *
	 * @param array<int, string> $candidateMarks e.g. ['affiliate:20', ...]
	 * @return string
	 */
	public static function fingerprint( array $candidateMarks ) {
		$clean = [];
		foreach ( $candidateMarks as $mark ) {
			if ( is_string( $mark ) && $mark !== '' && strlen( $mark ) <= 128 ) {
				$clean[] = $mark;
			}
		}
		sort( $clean );

		return implode( '|', $clean );
	}

	/**
	 * Attribution history entry: append-only, content-free shape like the
	 * agreement history [seq, at, from, to, actor] (0 = system actor).
	 *
	 * @param mixed[] $existing
	 * @param int     $seq
	 * @param int     $at
	 * @param string  $from
	 * @param string  $to
	 * @param int     $actorId
	 * @return mixed[]
	 */
	public static function historyEntry( array $existing, $seq, $at, $from, $to, $actorId ) {
		$existing[] = [
			'seq'   => (int) $seq,
			'at'    => (int) $at,
			'from'  => (string) $from,
			'to'    => (string) $to,
			'actor' => (int) $actorId,
		];

		return $existing;
	}

	/**
	 * Commission basis map (reproducibility record): rule version, type,
	 * amount parameter, line total, quantity, product, computed timestamp
	 * and the funded payer vocabulary.
	 *
	 * @param string $type         Legacy token fixed|percent.
	 * @param float $amountParam
	 * @param float $lineTotal
	 * @param int   $quantity
	 * @param int   $productId
	 * @param int   $computedAt
	 * @param string $mode
	 * @return array<string, mixed>
	 */
	public static function basis( $type, $amountParam, $lineTotal, $quantity, $productId, $computedAt, $mode ) {
		return [
			'rule_version' => self::RULE_VERSION,
			'type'         => (string) $type,
			'amount_param' => (float) $amountParam,
			'line_total'   => (float) $lineTotal,
			'quantity'     => (int) $quantity,
			'product'      => (int) $productId,
			'mode'         => (string) $mode,
			'computed_at'  => (int) $computedAt,
			'rounding'     => 'none',
		];
	}

	/**
	 * Eligibility check of one product against an agreement's
	 * eligible_products term (Phase 5 shape): empty list = whole vendor
	 * catalogue (the established P5 agreement-assignment semantics).
	 *
	 * @param int[] $eligible
	 * @param int   $productId
	 * @return bool
	 */
	public static function coversProduct( array $eligible, $productId ) {
		if ( $eligible === [] ) {
			return true;
		}

		return in_array( (int) $productId, $eligible, true );
	}
}
