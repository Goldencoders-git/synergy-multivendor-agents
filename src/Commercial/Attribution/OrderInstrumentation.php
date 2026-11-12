<?php
/**
 * WooCommerce order-lifecycle instrumentation (Phase 6).
 *
 * The FIRST order-lifecycle hook surface of this plugin: the legacy
 * commercial code reads orders only on demand (src/functions.php) — it
 * registers no lifecycle observers. Every hook here is attached ONCE
 * (idempotent static guard) and each callback re-verifies, at call time,
 * that the attribution module is enabled (a runtime toggle never runs
 * half the pipeline or crashes).
 *
 * Hook → domain mapping (all system flows; authorization for USER views
 * stays in the REST/domain surfaces):
 *
 *  woocommerce_new_order           → attribution scan ONE
 *                                    (eligibility for commissions is a
 *                                    COMPLETED-status decision, never an
 *                                    order-creation assumption);
 *  woocommerce_update_order        → pre-completion safe re-scan;
 *                                    post-completion observation only
 *                                    (modified amounts are OWNER DECISION
 *                                    REQUIRED — nothing silently recomputed);
 *  woocommerce_order_status_changed→ completed → commission computation;
 *                                    cancelled|failed → attribution voiding;
 *                                    (refunds are observed on the refund hook);
 *  woocommerce_order_refunded      → refund observation (full or partial:
 *                                    observation ONLY — no amount math is
 *                                    permitted by any approved rule yet).
 *
 * Resilience note (documented in the Phase 6 report): these are
 * OBSERVATIONAL flows wired into shop checkout paths — an instrumentation
 * failure must never break order placement, so callables are caged.
 *
 * @package SMA\Commercial\Attribution
 */

namespace SMA\Commercial\Attribution;

final class OrderInstrumentation {

	/**
	 * Idempotent attach guard (one global instance, ever).
	 *
	 * @var bool
	 */
	private static $attached = false;

	/**
	 * @var callable fn(): bool — live module-enabled probe.
	 */
	private static $enabled;

	/**
	 * @var AttributionService|null
	 */
	private static $attribution;

	/**
	 * @var CommissionService|null
	 */
	private static $commissions;

	/**
	 * @var RefundService|null P7.2 refund financial integration (null in
	 *      legacy wiring — refund hooks then observe only, as in P6).
	 */
	private static $refunds;

	/**
	 * Attach the lifecycle hooks (idempotent: repeated calls are no-ops).
	 *
	 * @param callable                 $enabledProbe fn(): bool module-enabled probe.
	 * @param AttributionService       $attribution
	 * @param CommissionService        $commissions
	 * @param RefundService|null       $refunds      P7.2 refund financial
	 *                                               integration (optional;
	 *                                               null = P6 observation-only).
	 * @return void
	 */
	public static function attach( $enabledProbe, AttributionService $attribution, CommissionService $commissions, RefundService $refunds = null ) {
		if ( self::$attached ) {
			return; // A second attach is a wiring defect, never a second observer.
		}
		self::$attached     = true;
		self::$enabled      = $enabledProbe;
		self::$attribution  = $attribution;
		self::$commissions  = $commissions;
		self::$refunds      = $refunds;

		add_action( 'woocommerce_new_order', [ self::class, 'onNewOrder' ], 10, 1 );
		add_action( 'woocommerce_update_order', [ self::class, 'onUpdateOrder' ], 10, 1 );
		add_action( 'woocommerce_order_status_changed', [ self::class, 'onStatusChanged' ], 10, 3 );
		add_action( 'woocommerce_order_refunded', [ self::class, 'onOrderRefunded' ], 10, 2 );
	}

	/**
	 * Hook introspection surface (tests/wiring): which hooks are attached.
	 *
	 * @return string[]
	 */
	public static function attachedHooks() {
		return self::$attached ? [
			'woocommerce_new_order',
			'woocommerce_update_order',
			'woocommerce_order_status_changed',
			'woocommerce_order_refunded',
		] : [];
	}

	/**
	 * @param mixed $orderId
	 * @return void
	 */
	public static function onNewOrder( $orderId ) {
		if ( ! self::enabled() ) {
			return;
		}
		self::cage( static function () use ( $orderId ) {
			self::$attribution->recordForOrder( (int) $orderId );
		} );
	}

	/**
	 * @param mixed $orderId
	 * @return void
	 */
	public static function onUpdateOrder( $orderId ) {
		if ( ! self::enabled() ) {
			return;
		}
		self::cage( static function () use ( $orderId ) {
			self::$attribution->observeUpdate( (int) $orderId );
		} );
	}

	/**
	 * @param mixed $orderId
	 * @param mixed $from WooCommerce passed old status slug.
	 * @param mixed $to   New status slug.
	 * @return void
	 */
	public static function onStatusChanged( $orderId, $from, $to ) {
		unset( $from );

		if ( ! self::enabled() ) {
			return;
		}
		$to = (string) $to;
		self::cage( static function () use ( $orderId, $to ) {
			if ( $to === AttributionVocabulary::ORDER_STATUS_COMPLETED ) {
				self::$commissions->computeForOrder( (int) $orderId );
				return;
			}
			if ( $to === AttributionVocabulary::ORDER_STATUS_CANCELLED
				|| $to === AttributionVocabulary::ORDER_STATUS_FAILED ) {
				self::$attribution->voidForOrder( (int) $orderId );
			}
		} );
	}

	/**
	 * @param mixed $orderId
	 * @param mixed $refundId
	 * @return void
	 */
	public static function onOrderRefunded( $orderId, $refundId ) {
		if ( ! self::enabled() ) {
			return;
		}
		self::cage( static function () use ( $orderId, $refundId ) {
			self::$attribution->observeRefund( (int) $orderId, (int) $refundId );
			// P7.2: the FINANCIAL integration runs after the lifecycle
			// observation (independent, typed outcomes; engine idempotency
			// keys make a re-fired hook a no-op). Null service = P6 wiring
			// (observation only, preserved).
			if ( self::$refunds !== null ) {
				self::$refunds->processRefund( (int) $orderId, (int) $refundId );
			}
		} );
	}

	/* ------------------------------------------------------------------ */

	/**
	 * @return bool
	 */
	private static function enabled() {
		return is_callable( self::$enabled )
			&& call_user_func( self::$enabled )
			&& self::$attribution !== null
			&& self::$commissions !== null;
	}

	/**
	 * Observational cage: a domain throw is contained, never propagated
	 * into the WooCommerce lifecycle it observes.
	 *
	 * @param callable $flow
	 * @return void
	 */
	private static function cage( $flow ) {
		try {
			call_user_func( $flow );
		} catch ( \Throwable $e ) {
			// Contained by design (see class doc). No silent domain state
			// change occurs: every stateful surface re-verifies inputs.
		}
	}
}
