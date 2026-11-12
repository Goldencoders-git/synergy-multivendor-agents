<?php
/**
 * Commercial domain shared vocabulary (Phase 5).
 *
 * CLOSED vocabularies + validators used by the three commercial optional
 * modules (representatives / affiliates / marketers). Pure value logic —
 * NO WordPress calls, NO persistence, NO computation of commissions. It
 * only VALIDATES and REPRESENTES approved commercial terms:
 *
 *  - Agreement lifecycle statuses (closed): draft→active→(suspended|expired|
 *    terminated), active↔suspended, terminal states are terminal.
 *  - Payer vocabulary (P5 §4 AUTHORIZED representation): vendor /
 *    representative / both — carried as a CONTRACTUAL TERM, never executed.
 *  - Commission MODE vocabulary from the approved commercial model:
 *    shared_pool | additive. NO calculation, settlement or attribution is
 *    implemented or implied here (those are later approved phases).
 *  - Commission TYPE vocabulary reuses the LEGACY project tokens that the
 *    existing admin REST already publishes: fixed | percent (the
 *    flat/percentage vocabulary in the old settings screen is an explicitly
 *    UNRESOLVED owner vocabulary decision — NOT silently unified).
 *  - Eligible-product / wholesale-price / min-order-quantity terms are
 *    validated as SHAPES only; product-existence/vendor-catalogue ownership
 *    semantics live behind the WP gateway (the marketplace product
 *    availability policy is a DELIBERATELY UNRESOLVED owner decision —
 *    adopted rule = the legacy commission attribution model, documented).
 *
 * Everything fails closed: an invalid value refuses with a typed error
 * code; nothing here mutates state.
 *
 * @package SMA\Commercial\Shared
 */

namespace SMA\Commercial\Shared;

final class AgreementVocabulary {

	const STATUS_DRAFT      = 'draft';
	const STATUS_ACTIVE     = 'active';
	const STATUS_SUSPENDED  = 'suspended';
	const STATUS_EXPIRED    = 'expired';
	const STATUS_TERMINATED = 'terminated';

	const TRANSITIONS = [
		// from => allowed targets.
		self::STATUS_DRAFT     => [ self::STATUS_ACTIVE, self::STATUS_TERMINATED ],
		self::STATUS_ACTIVE    => [ self::STATUS_SUSPENDED, self::STATUS_EXPIRED, self::STATUS_TERMINATED ],
		self::STATUS_SUSPENDED => [ self::STATUS_ACTIVE, self::STATUS_TERMINATED ],
		self::STATUS_EXPIRED   => [],
		self::STATUS_TERMINATED => [],
	];

	const PAYER_VENDOR         = 'vendor';
	const PAYER_REPRESENTATIVE = 'representative';
	const PAYER_BOTH           = 'both';

	const PAYERS = [
		self::PAYER_VENDOR,
		self::PAYER_REPRESENTATIVE,
		self::PAYER_BOTH,
	];

	const MODE_SHARED_POOL = 'shared_pool';
	const MODE_ADDITIVE    = 'additive';

	const COMMISSION_MODES = [
		self::MODE_SHARED_POOL,
		self::MODE_ADDITIVE,
	];

	const COMMISSION_TYPE_FIXED   = 'fixed';
	const COMMISSION_TYPE_PERCENT = 'percent';

	const COMMISSION_TYPES = [
		self::COMMISSION_TYPE_FIXED,
		self::COMMISSION_TYPE_PERCENT,
	];

	const CATEGORY_REPRESENTATIVES = 'representatives';
	const CATEGORY_AFFILIATES      = 'affiliates';
	const CATEGORY_MARKETERS       = 'marketers';

	const CATEGORIES = [
		self::CATEGORY_REPRESENTATIVES,
		self::CATEGORY_MARKETERS,
		self::CATEGORY_AFFILIATES,
	];

	const SPONSOR_VENDOR         = 'vendor';
	const SPONSOR_REPRESENTATIVE = 'representative';

	const MARKETER_SPONSORS = [
		self::SPONSOR_VENDOR,
		self::SPONSOR_REPRESENTATIVE,
	];

	const OUTSTANDING_PENDING  = 'pending';
	const OUTSTANDING_RESOLVED = 'resolved';

	const OUTSTANDING_STATES = [
		self::OUTSTANDING_PENDING,
		self::OUTSTANDING_RESOLVED,
	];

	const ENROLLMENT_PENDING    = 'pending';
	const ENROLLMENT_ACTIVE     = 'active';
	const ENROLLMENT_SUSPENDED  = 'suspended';
	const ENROLLMENT_TERMINATED = 'terminated';

	const ENROLLMENT_STATUSES = [
		self::ENROLLMENT_PENDING,
		self::ENROLLMENT_ACTIVE,
		self::ENROLLMENT_SUSPENDED,
		self::ENROLLMENT_TERMINATED,
	];

	/** Closed vocabulary of service-level refusals. */
	const ERR_MODULE_DISABLED     = 'module_disabled';
const ERR_MODULE_UNREGISTERED = 'module_unregistered';
	const ERR_NOT_ENROLLED        = 'not_enrolled';
	const ERR_DUPLICATE_ACTIVE    = 'duplicate_active_enrollment';
	const ERR_INVALID_SPONSOR     = 'invalid_sponsor';
	const ERR_CYCLE               = 'hierarchy_cycle';
	const ERR_TOO_MANY            = 'too_many_entries';
	const ERR_INVALID_ARCH        = 'invalid_assignment';

	const ASSIGNMENT_ACTIVE = 'active';
	const ASSIGNMENT_ENDED  = 'ended';

	const ASSIGNMENT_STATUSES = [
		self::ASSIGNMENT_ACTIVE,
		self::ASSIGNMENT_ENDED,
	];

	/** Error-code vocabulary (closed, value-free). */
	const ERR_INVALID_CATEGORY     = 'invalid_category';
	const ERR_INVALID_VENDOR       = 'invalid_vendor';
	const ERR_INVALID_PARTY        = 'invalid_party';
	const ERR_OVERLAPPING_ACTIVE   = 'overlapping_active_agreement';
	const ERR_INVALID_STATUS       = 'invalid_status_transition';
	const ERR_INVALID_TERMS        = 'invalid_terms';
	const ERR_INVALID_VALIDITY     = 'invalid_validity_window';
	const ERR_NOT_AUTHORIZED       = 'not_authorized';
	const ERR_DUPLICATE_ENROLLMENT = 'duplicate_enrollment';
	const ERR_CROSS_CATEGORY       = 'cross_category_conflict';
	const ERR_UNKNOWN_RECORD       = 'unknown_agreement';
	const ERR_UNKNOWN_ASSIGNMENT   = 'unknown_assignment';
	const ERR_PRODUCT_CONFLICT     = 'product_assignment_conflict';
	const ERR_OUTSTANDING          = 'outstanding_unresolved';
	const ERR_HIERARCHY            = 'invalid_hierarchy';
	const ERR_DEPTH                = 'depth_limit';
	const ERR_INVALID_NAME         = 'invalid_level_name';
	const ERR_INVALID_EVENT        = 'invalid_event';

	/**
	 * Max agreement id length on the wire (records travel as ints; this
	 * bound is for future external identifiers only).
	 */
	const ID_MAX = 10;

	/**
	 * Positive integer (or positive integer string), no leading noise.
	 *
	 * @param mixed $value
	 * @return int|null Positive int, or null when invalid.
	 */
	public static function positiveId( $value ) {
		if ( is_int( $value ) && $value > 0 ) {
			return $value;
		}
		if ( is_string( $value ) && preg_match( '/^\d+$/', $value ) === 1 ) {
			$int = (int) $value;
			if ( $int > 0 && strlen( $value ) <= self::ID_MAX ) {
				return $int;
			}
		}

		return null;
	}

	/**
	 * Non-negative numeric amount (int|float|numeric string), finite.
	 *
	 * @param mixed $value
	 * @return float|null
	 */
	public static function nonNegativeAmount( $value ) {
		if ( is_int( $value ) || ( is_float( $value ) && is_finite( $value ) ) ) {
			$num = (float) $value;
			if ( $num >= 0 && $num <= 9999999999 ) {
				return $num;
			}

			return null;
		}
		if ( is_string( $value ) && preg_match( '/^\d{1,10}(\.\d{1,4})?$/', $value ) === 1 ) {
			return (float) $value;
		}

		return null;
	}

	/**
	 * P7.2 refund-allocation ratio: a FINITE share in [0, 1] — the
	 * REPRESENTATIVE-funded share of any refunded commission amount when
	 * payer=both (the vendor share is the exact remainder 1 − share).
	 *
	 * Representation ONLY (like every term here): the ratio is never
	 * executed by this class; it is consumed by the P7.2 refund
	 * allocation as an exact minor-unit floor computation. An ABSENT
	 * term stays absent (fail-closed: the refund allocation is then
	 * recorded `split_unresolved`, never a silently invented 50/50).
	 *
	 * @param mixed $value
	 * @return float|null
	 */
	public static function shareRatio( $value ) {
		$num = self::nonNegativeAmount( $value );
		if ( $num === null || $num > 1.0 ) {
			return null;
		}

		return $num;
	}

	/**
	 * One-of membership for the closed vocabularies above.
	 *
	 * @param mixed   $value
	 * @param mixed[] $allowed
	 * @return bool
	 */
	public static function inVocabulary( $value, array $allowed ) {
		return is_string( $value ) && in_array( $value, $allowed, true );
	}

	/**
	 * Valid status transition?
	 *
	 * @param string $from
	 * @param string $to
	 * @return bool
	 */
	public static function canTransition( $from, $to ) {
		if ( ! self::inVocabulary( $from, [ self::STATUS_DRAFT, self::STATUS_ACTIVE, self::STATUS_SUSPENDED, self::STATUS_EXPIRED, self::STATUS_TERMINATED ] )
			|| ! self::inVocabulary( $to, [ self::STATUS_ACTIVE, self::STATUS_SUSPENDED, self::STATUS_EXPIRED, self::STATUS_TERMINATED ] ) ) {
			return false;
		}
		if ( $from === $to ) {
			return false;
		}

		return isset( self::TRANSITIONS[ $from ] ) && in_array( $to, self::TRANSITIONS[ $from ], true );
	}

	/**
	 * Validity window: both optional (null = open end), from ≤ to.
	 *
	 * @param mixed $from Unix timestamp or null.
	 * @param mixed $to   Unix timestamp or null.
	 * @return bool
	 */
	public static function validWindow( $from, $to ) {
		if ( $from !== null && ! is_int( $from ) ) {
			return false;
		}
		if ( $to !== null && ! is_int( $to ) ) {
			return false;
		}
		if ( $from !== null && $from < 0 ) {
			return false;
		}
		if ( $to !== null && $to < 0 ) {
			return false;
		}
		if ( $from !== null && $to !== null && $from > $to ) {
			return false;
		}

		return true;
	}

	/**
	 * Wholesale price map: product id (positive) => non-negative amount.
	 * STRICT: extra/unknown keys or wrong shapes refuse (fail-closed).
	 *
	 * @param mixed $map
	 * @return array<int, float>|null Null = refused.
	 */
	public static function wholesalePriceMap( $map ) {
		if ( $map === null ) {
			return [];
		}
		if ( ! is_array( $map ) ) {
			return null;
		}
		$out = [];
		foreach ( $map as $key => $value ) {
			$pid = self::positiveId( $key );
			if ( $pid === null ) {
				return null;
			}
			$price = self::nonNegativeAmount( $value );
			if ( $price === null ) {
				return null;
			}
			$out[ $pid ] = $price;
		}
		ksort( $out );

		return $out;
	}

	/**
	 * Minimum order quantity map: product id (positive) => quantity int ≥ 1.
	 *
	 * @param mixed $map
	 * @return array<int, int>|null
	 */
	public static function minOrderQuantityMap( $map ) {
		if ( $map === null ) {
			return [];
		}
		if ( ! is_array( $map ) ) {
			return null;
		}
		$out = [];
		foreach ( $map as $key => $value ) {
			$pid = self::positiveId( $key );
			if ( $pid === null || ! is_int( $value ) || $value < 1 ) {
				return null;
			}
			$out[ $pid ] = $value;
		}
		ksort( $out );

		return $out;
	}

	/**
	 * Eligible-product id list: positive ids, unique, bounded set size.
	 *
	 * @param mixed $list
	 * @return int[]|null
	 */
	public static function eligibleProducts( $list ) {
		if ( $list === null ) {
			return [];
		}
		if ( ! is_array( $list ) || count( $list ) > 200 ) {
			return null;
		}
		$out = [];
		foreach ( $list as $value ) {
			$pid = self::positiveId( $value );
			if ( $pid === null ) {
				return null;
			}
			$out[ $pid ] = true;
		}
		$ids = array_keys( $out );
		sort( $ids );

		return $ids;
	}

	/**
	 * Restriction tokens: representational terms only, shape-validated.
	 * NOT a semantic allow-list — semantics stay with later approved work.
	 *
	 * @param mixed $list
	 * @return string[]|null
	 */
	public static function restrictionTokens( $list ) {
		if ( $list === null ) {
			return [];
		}
		if ( ! is_array( $list ) || count( $list ) > 12 ) {
			return null;
		}
		$out = [];
		foreach ( $list as $token ) {
			if ( ! is_string( $token ) || ! preg_match( '/^[a-z][a-z0-9_]{0,31}$/', $token ) ) {
				return null;
			}
			$out[ $token ] = true;
		}
		$tokens = array_keys( $out );
		sort( $tokens );

		return $tokens;
	}

	/**
	 * History entries: append-only, content-free [seq, at, from, to, actor].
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
}
