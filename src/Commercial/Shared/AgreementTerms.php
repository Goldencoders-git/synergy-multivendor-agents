<?php
/**
 * Agreement terms validation + canonicalization (Phase 5).
 *
 * REPRESENTATION ONLY: validates the contractual terms the approved
 * commercial model registered — payer responsibility, commission-mode
 * vocabulary (shared_pool|additive), commission type/amount vocabulary
 * (legacy tokens fixed|percent), eligible products, wholesale-pricing
 * maps (representatives only) and shape-validated restriction tokens.
 *
 * NO commission calculation, NO settlement, NO attribution, NO precedence
 * invention happens here, ever. Unknown term keys are refused (fail-closed):
 * a term the owners did not register must not silently pass.
 *
 * @package SMA\Commercial\Shared
 */

namespace SMA\Commercial\Shared;

final class AgreementTerms {

	/** Keys validated/canonicalized (closed list). */
	const KNOWN_KEYS = [
		'payer',
		'subordinate_commission_payer',
		'commission_mode',
		'commission_type',
		'commission_amount',
		'eligible_products',
		'wholesale_prices',
		'min_order_quantities',
		'restriction_tokens',
		/* P7.2 refund-allocation term: the representative-funded share
		 * [0, 1] of any refunded commission when payer=both. Consumed ONLY
		 * by refund allocation (never by commission funding — the P6
		 * both_split_unresolved funding matrix is preserved unchanged). */
		'refund_split_ratio',
	];

	/**
	 * Validate a raw terms input for one agreement category.
	 *
	 * @param array<string, mixed> $input          Raw terms.
	 * @param callable             $productGate    fn(int $productId): true|string —
	 *                                             true when the product exists AND
	 *                                             is inside the vendor's authorized
	 *                                             catalogue; otherwise a typed
	 *                                             AgreementVocabulary::ERR_* code
	 *                                             (gateway rule; never leaks ids).
	 * @param bool                 $allowWholesale True ONLY for representative
	 *                                             agreements (wholesale_prices +
	 *                                             min_order_quantities are
	 *                                             representative-exclusive terms).
	 * @return array{ok: bool, code: ?string, detail: ?string, terms: array<string, mixed>}
	 */
	public static function validate( array $input, $productGate, $allowWholesale ) {
		if ( ! is_callable( $productGate ) ) {
			$productGate = static function () {
				return AgreementVocabulary::ERR_INVALID_TERMS;
			};
		}

		foreach ( array_keys( $input ) as $key ) {
			if ( ! in_array( $key, self::KNOWN_KEYS, true ) ) {
				return self::reject( AgreementVocabulary::ERR_INVALID_TERMS, 'unknown_term_key' );
			}
		}

		// Payer responsibility: vendor | representative | both (closed).
		if ( isset( $input['payer'] ) ) {
			if ( ! AgreementVocabulary::inVocabulary( $input['payer'], AgreementVocabulary::PAYERS ) ) {
				return self::reject( AgreementVocabulary::ERR_INVALID_TERMS, 'payer' );
			}
		} else {
			$input['payer'] = AgreementVocabulary::PAYER_VENDOR;
		}

		// Subordinate-marketer commission responsibility (optional;
		// representatives' agreements carry it; vocabulary reuses PAYER —
		// representation only, never execution).
		if ( isset( $input['subordinate_commission_payer'] ) ) {
			if ( ! AgreementVocabulary::inVocabulary(
				$input['subordinate_commission_payer'],
				AgreementVocabulary::PAYERS
			) ) {
				return self::reject( AgreementVocabulary::ERR_INVALID_TERMS, 'subordinate_commission_payer' );
			}
			if ( ! $allowWholesale ) {
				// Representative-exclusive term.
				return self::reject( AgreementVocabulary::ERR_INVALID_TERMS, 'subordinate_commission_payer' );
			}
		}

		// Commission-mode vocabulary from the approved model: shared_pool |
		// additive — preserved, never contradicted, never executed.
		if ( isset( $input['commission_mode'] ) ) {
			if ( ! AgreementVocabulary::inVocabulary( $input['commission_mode'], AgreementVocabulary::COMMISSION_MODES ) ) {
				return self::reject( AgreementVocabulary::ERR_INVALID_TERMS, 'commission_mode' );
			}
		} else {
			$input['commission_mode'] = AgreementVocabulary::MODE_SHARED_POOL;
		}

		// Commission type vocabulary: legacy tokens fixed | percent (the
		// flat/percentage screen vocabulary stays an UNRESOLVED owner
		// decision — never silently unified).
		if ( isset( $input['commission_type'] ) ) {
			if ( ! AgreementVocabulary::inVocabulary( $input['commission_type'], AgreementVocabulary::COMMISSION_TYPES ) ) {
				return self::reject( AgreementVocabulary::ERR_INVALID_TERMS, 'commission_type' );
			}
		} else {
			$input['commission_type'] = AgreementVocabulary::COMMISSION_TYPE_FIXED;
		}

		// Amount: non-negative, bounded, numeric.
		if ( isset( $input['commission_amount'] ) ) {
			$amount = AgreementVocabulary::nonNegativeAmount( $input['commission_amount'] );
			if ( $amount === null ) {
				return self::reject( AgreementVocabulary::ERR_INVALID_TERMS, 'commission_amount' );
			}
			$input['commission_amount'] = $amount;
		} else {
			$input['commission_amount'] = 0.0;
		}

		// Eligible products: ids validated AND gated through the
		// vendor-catalogue rule (existence + ownership at gateway level).
		if ( isset( $input['eligible_products'] ) ) {
			$products = AgreementVocabulary::eligibleProducts( $input['eligible_products'] );
			if ( $products === null ) {
				return self::reject( AgreementVocabulary::ERR_INVALID_TERMS, 'eligible_products' );
			}
			$refusal = self::gateProducts( $products, $productGate );
			if ( $refusal !== true ) {
				return self::reject( $refusal, 'eligible_products' );
			}
			$input['eligible_products'] = $products;
		} else {
			$input['eligible_products'] = [];
		}

		if ( isset( $input['wholesale_prices'] ) || isset( $input['min_order_quantities'] ) ) {
			if ( ! $allowWholesale ) {
				return self::reject( AgreementVocabulary::ERR_INVALID_TERMS, 'wholesale_term_in_non_representative_agreement' );
			}

			$prices = AgreementVocabulary::wholesalePriceMap( isset( $input['wholesale_prices'] ) ? $input['wholesale_prices'] : null );
			if ( $prices === null ) {
				return self::reject( AgreementVocabulary::ERR_INVALID_TERMS, 'wholesale_prices' );
			}
			$refusal = self::gateProducts( array_keys( $prices ), $productGate );
			if ( $refusal !== true ) {
				return self::reject( $refusal, 'wholesale_prices' );
			}

			$quantities = AgreementVocabulary::minOrderQuantityMap( isset( $input['min_order_quantities'] ) ? $input['min_order_quantities'] : null );
			if ( $quantities === null ) {
				return self::reject( AgreementVocabulary::ERR_INVALID_TERMS, 'min_order_quantities' );
			}
			$refusal = self::gateProducts( array_keys( $quantities ), $productGate );
			if ( $refusal !== true ) {
				return self::reject( $refusal, 'min_order_quantities' );
			}

			$input['wholesale_prices']     = $prices;
			$input['min_order_quantities'] = $quantities;
		} else {
			$input['wholesale_prices']     = [];
			$input['min_order_quantities'] = [];
		}

		if ( isset( $input['restriction_tokens'] ) ) {
			$tokens = AgreementVocabulary::restrictionTokens( $input['restriction_tokens'] );
			if ( $tokens === null ) {
				return self::reject( AgreementVocabulary::ERR_INVALID_TERMS, 'restriction_tokens' );
			}
			$input['restriction_tokens'] = $tokens;
		} else {
			$input['restriction_tokens'] = [];
		}

		// P7.2 refund-allocation ratio (optional): share [0, 1] — the
		// representative-funded share of any refunded commission when
		// payer=both. Refund-allocation ONLY (never a funding split).
		if ( isset( $input['refund_split_ratio'] ) ) {
			$ratio = AgreementVocabulary::shareRatio( $input['refund_split_ratio'] );
			if ( $ratio === null ) {
				return self::reject( AgreementVocabulary::ERR_INVALID_TERMS, 'refund_split_ratio' );
			}
			$input['refund_split_ratio'] = $ratio;
		}

		$terms = [
			'payer'                => (string) $input['payer'],
			'commission_mode'      => (string) $input['commission_mode'],
			'commission_type'      => (string) $input['commission_type'],
			'commission_amount'    => (float) $input['commission_amount'],
			'eligible_products'    => array_map( 'intval', $input['eligible_products'] ),
			'wholesale_prices'     => $input['wholesale_prices'],
			'min_order_quantities' => $input['min_order_quantities'],
			'restriction_tokens'   => $input['restriction_tokens'],
		];
		if ( isset( $input['refund_split_ratio'] ) ) {
			$terms['refund_split_ratio'] = (float) $input['refund_split_ratio'];
		}
		if ( $allowWholesale && isset( $input['subordinate_commission_payer'] ) ) {
			$terms['subordinate_commission_payer'] = (string) $input['subordinate_commission_payer'];
		}

		return [ 'ok' => true, 'code' => null, 'detail' => null, 'terms' => $terms ];
	}

	/**
	 * @param int[]    $productIds
	 * @param callable $productGate
	 * @return true|string true when every id passes; else the gate's ERR_* code.
	 */
	private static function gateProducts( array $productIds, $productGate ) {
		foreach ( $productIds as $pid ) {
			$outcome = call_user_func( $productGate, (int) $pid );
			if ( $outcome === true ) {
				continue;
			}

			return is_string( $outcome ) && $outcome !== '' ? $outcome : AgreementVocabulary::ERR_INVALID_TERMS;
		}

		return true;
	}

	/**
	 * @param string      $code
	 * @param string|null $detail
	 * @return array{ok: bool, code: ?string, detail: ?string, terms: array}
	 */
	private static function reject( $code, $detail ) {
		return [ 'ok' => false, 'code' => $code, 'detail' => $detail, 'terms' => [] ];
	}
}
