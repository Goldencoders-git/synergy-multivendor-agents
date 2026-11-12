<?php
/**
 * Commission calculator (Phase 6) — the pure calculation DOMAIN.
 *
 * NO WordPress calls, NO persistence, NO funding decisions, NO financial
 * execution. Only the arithmetic that the APPROVED DECISION TABLE encodes
 * (Phase 6 §4 of the brief; each rule cites its basis):
 *
 *  `fixed`   — flat amount PER ITEM ROW (not per unit): the adopted
 *              legacy semantics (src/functions.php get_customer_order_
 *              commission(): `$row_total = $amount;`, approved as-is in
 *              P1 and unchanged since). Basis: the row, not line_total.
 *  `percent` — line_total × amount / 100 on the DISCOUNTED line total
 *              (the adopted legacy basis: `$item_total * ($amount/100)`;
 *              readOrderItems() records the line's get_total(), i.e. the
 *              after-discount amount actually paid for the line).
 *  Unknown   — a type outside the closed vocabulary returns null
 *              (fail-closed); an unknown token must never be silently
 *              treated as zero.
 *
 *  Rounding: NONE anywhere — no currency precision/tax handling has been
 *  approved (OWNER DECISION REQUIRED), so every value is stored and
 *  reconciled unrounded. Basis maps always carry `'rounding' => 'none'`.
 *
 *  Shared-pool allocation: pool × share[level], no rounding. The shares
 *  come from the owner-validated option map (Σ == 1 ± 1e-9, enforced by
 *  the gateway), so Σ(pool × share) ≡ pool arithmetically when every
 *  configured level is present in the chain; a chain shorter than the
 *  configured levels allocates LESS than the pool (the difference is
 *  never redistributed by an invented rule).
 *
 *  Quantity/threshold conditions: NOT implemented — `min_order_
 *  quantities` is a wholesale-terms token (Phase 5), not a commission
 *  gate, and no commission quantity condition has been approved
 *  (OWNER DECISION REQUIRED). The engine therefore applies no quantity
 *  condition on agreement-based commissions.
 *
 * @package SMA\Commercial\Attribution
 */

namespace SMA\Commercial\Attribution;

final class CommissionCalculator {

	/** Commission type tokens (legacy project vocabulary, P5 §4). */
	const TYPE_FIXED   = 'fixed';
	const TYPE_PERCENT = 'percent';

	const TYPES = [
		self::TYPE_FIXED,
		self::TYPE_PERCENT,
	];

	/**
	 * One line-item commission value for an agreement's own terms.
	 *
	 * @param string $type        Legacy token fixed|percent.
	 * @param float $amountParam  The agreement's commission_amount term.
	 * @param float $lineTotal    DISCOUNTED line total (after discounts).
	 * @return float|null Null = type outside the approved vocabulary.
	 */
	public function lineCommission( $type, $amountParam, $lineTotal ) {
		if ( ! is_string( $type ) || ! in_array( $type, self::TYPES, true ) ) {
			return null;
		}

		$amount = (float) $amountParam;
		$total  = (float) $lineTotal;

		if ( $type === self::TYPE_PERCENT ) {
			return $total * ( $amount / 100.0 );
		}

		// type === fixed: flat PER ITEM ROW (legacy semantics, see doc).
		return $amount;
	}

	/**
	 * Distribute one shared pool over the configured levels.
	 *
	 * @param float              $pool          Unrounded pool value.
	 * @param array<int, float>  $distribution  Owner-validated level=>share map.
	 * @return array<int, float> level => allocation (unrounded).
	 */
	public function poolAllocations( $pool, array $distribution ) {
		$poolValue = (float) $pool;
		$out       = [];
		foreach ( $distribution as $level => $share ) {
			$out[ (int) $level ] = $poolValue * (float) $share;
		}
		ksort( $out );

		return $out;
	}
}
