<?php
/**
 * Commission service (Phase 6) — the commission DOMAIN.
 *
 * Separate from attribution (AttributionService) and from financial
 * execution (the Core FinancialEngine). Decision-table rules encoded
 * here (each traces to the adopted legacy semantics or an explicitly
 * documented owner decision):
 *
 *  ELIGIBILITY TRIGGER — ADOPTED legacy rule: commissions are computed
 *  ONLY at order status `completed` (src/functions.php's legacy surfaces
 *  also only expose completed-historical order aggregates). Created/
 *  processing orders produce NO obligations (P6 brief §6: order creation
 *  alone must never imply eligibility).
 *
 *  IDEMPOTENCY — any existing obligations for the order freeze the
 *  computation (no duplicate obligations, 'existing' outcome); the
 *  in-process guarantee is immediately-before-insert (durable uniqueness
 *  remains the BLOCKED owner decision — never represented as durable).
 *
 *  RECHECKS AT COMPUTE TIME — attribution integrity stays historical:
 *  (a) the vendor still owns the product (adopted legacy gate), (b) the
 *  SOURCE agreement is still active and INSIDE its validity window,
 *  (c) terms still cover the product. Violations stop that item
 *  (typed outcome), they never rewrite the attribution record.
 *
 *  MODES (P5 §4 vocabulary, semantics adopted here and recorded in the
 *  decision table):
 *   - `additive`    : the chain uphill from the attribution source
 *                     participant (parent links of the enrolled-marketer
 *                     profiles, P5 §5) produces ONE obligation per chain
 *                     participant from that participant's OWN active,
 *                     product-covering agreement terms. The walk stops at
 *                     the first participant without a qualifying additive
 *                     agreement (mixed schemes per chain participant are
 *                     an OWNER DECISION REQUIRED), at a cycle, at the
 *                     configured max_depth, and at the hard cap (level 8:
 *                     the distribution-config and enrollment domain bound).
 *                     Level definitions: level 0 = attribution source
 *                     participant, level N+1 = parent of level N
 *                     (sale-relative and reproducible from the walk itself;
 *                     enrollment-profile `level` fields are network-global
 *                     and NOT used for sale distributions).
 *   - `shared_pool` : the pool = the source agreement's own terms applied
 *                     to the order line basis (commission_type/amount of
 *                     the agreement that earned the sale). Distribution
 *                     across the chain comes EXCLUSIVELY from the owner
 *                     option `sma_commission_pool_distribution`
 *                     (level=>share, Σ==1): an absent/invalid option parks
 *                     ONE `pool_pending` obligation (typed event, no
 *                     silent split, recoverable only when the owner signs
 *                     off the scheme). A chain shorter than the configured
 *                     levels allocates less than the pool — the remainder
 *                     is never redistributed by an invented rule.
 *
 *  ZERO/NEGATIVE GUARDS — zero/non-positive amounts and zero line bases
 *  produce NO obligation (P6 brief §4 correctness); negative rows are
 *  already excluded at the gateway boundary.
 *
 *  FUNDING MATRIX (P5 payer vocabulary — representation now executed as
 *  far as the approved terms allow; every payer decision is traceable
 *  per obligation):
 *    payer=vendor         → payerVendor = the item's product vendor
 *                           (the actual funding vendor identity);
 *                           funding = resolved.
 *    payer=representative → ONLY meaningful for rep-sponsored agreements:
 *                           payerRep = agreement sponsor; funding =
 *                           resolved. On any other agreement shape the
 *                           payer identity cannot be resolved —
 *                           funding = payer_unresolved (typed).
 *    payer=both           → BOTH identities are recorded as far as known,
 *                           but the split RATIO is an unresolved OWNER
 *                           decision: funding = both_split_unresolved and
 *                           the obligation stays `pending_funding` —
 *                           never registered, never silently split.
 *
 *  FINANCIAL REGISTRATION — exclusively through the P4.6 engine (owned
 *  operation `commercial.attribution.register_commission`, idempotency
 *  key `comm<obligationId>`): committed → status `registered` +
 *  ledger sequence; `duplicate_refused` → the anchor already committed
 *  in-process, the obligation is finalized registered with the ORIGINAL
 *  sequence (never a different key burn); denied/invalid/failed → the
 *  obligation STAYS `calculated` for admin recovery (no false negatives,
 *  no invented status). Registration is NEVER a payment and never
 *  claimed as one.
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
use SMA\Core\Identity\IdentityInterface;

final class CommissionService {

	/* Financial operation (owner-scoped, module-prefix enforced). */
	const FIN_OP_ID      = 'commercial.attribution.register_commission';
	const FIN_CAPABILITY = 'manage_options';
	const ADMIN_CAPABILITY = 'manage_options'; // Server-side ledger-view gate.
	const FIN_OP_KEY_PREFIX = 'comm';

	/** Hard walk bound: distribution config + enrollment levels both stop at 8. */
	const MAX_CHAIN_LEVEL = 8;

	/**
	 * @var EventDispatcherInterface
	 */
	private $events;

	/**
	 * @var CommercialGateway
	 */
	private $gateway;

	/**
	 * @var CommissionCalculator
	 */
	private $calculator;

	/**
	 * Hook-context identity fallback: callable(): IdentityInterface|null.
	 *
	 * @var callable|null
	 */
	private $identityProvider;

	/**
	 * Financial boundary source: callable(): FinancialEngine|null. The
	 * wiring layer provides the kernel container access; the service
	 * NEVER constructs an engine itself.
	 *
	 * @var callable|null
	 */
	private $financialProvider;

	/**
	 * @param EventDispatcherInterface $events
	 * @param CommercialGateway        $gateway
	 * @param CommissionCalculator     $calculator
	 * @param callable|null            $identityProvider  Optional hook-context identity source.
	 * @param callable|null            $financialProvider Optional engine source (wiring layer).
	 */
	public function __construct( EventDispatcherInterface $events, CommercialGateway $gateway, CommissionCalculator $calculator, $identityProvider = null, $financialProvider = null ) {
		$this->events           = $events;
		$this->gateway          = $gateway;
		$this->calculator       = $calculator;
		$this->identityProvider = $identityProvider;
		$this->financialProvider = $financialProvider;
	}

	/* ------------------------------------------------------------------
	 * Computation
	 * ----------------------------------------------------------------- */

	/**
	 * Commission computation for one order (system flow; hook-driven).
	 * The adopted trigger: order status MUST be `completed`; any other
	 * status is a typed no-op (never an invented schedule).
	 *
	 * @param int $orderId
	 * @return CommercialResult
	 */
	public function computeForOrder( $orderId ) {
		$orderId = (int) $orderId;
		$status  = $this->gateway->readOrderStatus( $orderId );
		if ( $status === null ) {
			return CommercialResult::fail( AttributionVocabulary::ERR_UNKNOWN_ORDER, 'order_unreadable' );
		}
		if ( $status !== AttributionVocabulary::ORDER_STATUS_COMPLETED ) {
			return CommercialResult::ok( [ 'order' => $orderId, 'action' => 'skipped_status', 'status' => (string) $status ] );
		}

		// Idempotency: obligations for the order already exist → freeze.
		$existing = $this->gateway->listCommissionIds( [ 'order' => $orderId ] );
		if ( $existing !== [] ) {
			return CommercialResult::ok( [ 'order' => $orderId, 'action' => 'existing', 'commissions' => $existing ] );
		}

		$items = $this->gateway->readOrderItems( $orderId );
		if ( $items === null ) {
			return CommercialResult::fail( AttributionVocabulary::ERR_UNKNOWN_ORDER, 'order_unreadable' );
		}
		// Aggregate same-product rows (amount basis reproducibility).
		$bases = [];
		foreach ( $items as $row ) {
			$product = (int) $row['product'];
			if ( ! isset( $bases[ $product ] ) ) {
				$bases[ $product ] = [ 'product' => $product, 'total' => 0.0, 'quantity' => 0 ];
			}
			$bases[ $product ]['total']    += (float) $row['line_total'];
			$bases[ $product ]['quantity'] += (int) $row['quantity'];
		}

		$now = (int) $this->gateway->currentTime();

		$out   = [];
		$made  = [];
		$parked = [];
		foreach ( $this->gateway->listAttributionIds( [ 'order' => $orderId ] ) as $attributionId ) {
			$record = $this->gateway->readAttribution( (int) $attributionId );
			if ( $record === null
				|| ( $record['kind'] !== AttributionVocabulary::KIND_AFFILIATE
					&& $record['kind'] !== AttributionVocabulary::KIND_MARKETER )
				|| $record['status'] !== AttributionVocabulary::ATTR_STATUS_ATTRIBUTED ) {
				continue; // Conflict records / terminal records are not commission sources.
			}

			$product = (int) $record['product'];
			if ( ! isset( $bases[ $product ] ) ) {
				$out[] = [ 'attribution' => (int) $attributionId, 'result' => 'no_line_basis' ];
				continue;
			}
			$base = $bases[ $product ];

			// Recheck (a): the vendor must still own the product.
			if ( (int) $record['vendor'] < 1
				|| ! $this->gateway->vendorOwnsProduct( (int) $record['vendor'], $product ) ) {
				$out[] = [ 'attribution' => (int) $attributionId, 'result' => 'vendor_no_longer_owns' ];
				continue;
			}

			// Recheck (b)+(c): source agreement active, windowed, covering.
			$agreement = $this->qualifyingAgreement( (int) $record['agreement'], (int) $record['vendor'], $product, $now );
			if ( $agreement === null ) {
				$out[] = [ 'attribution' => (int) $attributionId, 'result' => 'agreement_not_qualifying' ];
				continue;
			}

			$terms       = $agreement['terms'];
			$amountParam = isset( $terms['commission_amount'] ) ? (float) $terms['commission_amount'] : 0.0;
			$mode        = isset( $terms['commission_mode'] ) ? (string) $terms['commission_mode'] : AgreementVocabulary::MODE_ADDITIVE;

			if ( $amountParam <= 0.0 ) {
				$out[] = [ 'attribution' => (int) $attributionId, 'result' => 'zero_amount' ];
				continue;
			}
			if ( (float) $base['total'] <= 0.0 ) {
				$out[] = [ 'attribution' => (int) $attributionId, 'result' => 'zero_line_basis' ];
				continue;
			}

			if ( $mode === AgreementVocabulary::MODE_ADDITIVE ) {
				foreach ( $this->additiveChain( $record, $agreement, $base, $now ) as $obligation ) {					$made[] = $obligation['id'];
					$this->publish( AttributionVocabulary::EVENT_COMMISSION_CALCULATED, [
						'order'      => $orderId,
						'commission' => $obligation['id'],
						'attribution' => (int) $attributionId,
						'party'      => (int) $obligation['party'],
					] );
					$out[] = [ 'attribution' => (int) $attributionId, 'result' => 'obligation', 'commission' => $obligation['id'], 'party' => $obligation['party'], 'level' => $obligation['level'] ];
				}
				continue;
			}

			// MODE_SHARED_POOL.
			$type = isset( $terms['commission_type'] ) ? (string) $terms['commission_type'] : AgreementVocabulary::COMMISSION_TYPE_FIXED;
			$pool = $this->calculator->lineCommission( $type, $amountParam, (float) $base['total'] );
			if ( $pool === null ) {
				$out[] = [ 'attribution' => (int) $attributionId, 'result' => 'invalid_type' ];
				continue;
			}
			$distribution = $this->gateway->poolDistributionConfig();
			if ( $distribution === [] ) {
				// Fail-closed parking: NO silent split is ever invented.
				$parker = $this->insertObligation(
					$orderId,
					$product,
					(int) $attributionId,
					(int) $record['party'],
					0,
					(int) $record['agreement'],
					AgreementVocabulary::MODE_SHARED_POOL,
					$type,
					(float) $pool,
					(float) $base['total'],
					(int) $base['quantity'],
					$agreement,
					(int) $record['vendor'],
					AttributionVocabulary::COMM_STATUS_POOL_PENDING
				);
				if ( $parker['id'] > 0 ) {
					$parked[] = $parker['id'];
					$this->publish( AttributionVocabulary::EVENT_COMMISSION_POOL_PENDING, [
						'order'      => $orderId,
						'commission' => $parker['id'],
						'attribution' => (int) $attributionId,
					] );
					$out[] = [ 'attribution' => (int) $attributionId, 'result' => 'pool_pending', 'commission' => $parker['id'] ];
				}
				continue;
			}

			$chain = $this->chainParticipants( $record, $agreement, $now );
			$allocations = $this->calculator->poolAllocations( $pool, $distribution );
			$allocated   = 0.0;
			foreach ( $allocations as $level => $allocation ) {
				if ( ! isset( $chain[ $level ] ) ) {
					continue; // Shorter chain: remainder never redistributed.
				}
				$participant = $chain[ $level ];
				$consumerAgreement = $participant['agreement'];
				$moved = $this->insertObligation(
					$orderId,
					$product,
					(int) $attributionId,
					$participant['party'],
					(int) $level,
					(int) $consumerAgreement['id'],
					AgreementVocabulary::MODE_SHARED_POOL,
					$type,
					(float) $allocation,
					(float) $base['total'],
					(int) $base['quantity'],
					$consumerAgreement,
					(int) $record['vendor'],
					null
				);
				if ( $moved['id'] > 0 ) {
					$made[] = $moved['id'];
					$allocated += (float) $allocation;
					$this->publish( AttributionVocabulary::EVENT_COMMISSION_CALCULATED, [
						'order'      => $orderId,
						'commission' => $moved['id'],
						'attribution' => (int) $attributionId,
						'party'      => $participant['party'],
					] );
					$out[] = [ 'attribution' => (int) $attributionId, 'result' => 'obligation', 'commission' => $moved['id'], 'party' => $participant['party'], 'level' => (int) $level ];
				}
			}

			$out[] = [
				'attribution' => (int) $attributionId,
				'result'      => 'pool_distributed',
				'pool'        => (float) $pool,
				'allocated'   => $allocated,
			];
		}

		return CommercialResult::ok( [
			'order'      => $orderId,
			'commissions' => $made,
			'pool_pending' => $parked,
			'items'      => $out,
		] );
	}

	/* ------------------------------------------------------------------
	 * Financial registration (the ONLY path into the ledger boundary)
	 * ----------------------------------------------------------------- */

	/**
	 * Register ONE computed obligation with the Core Financial Engine.
	 *
	 * @param int                     $obligationId
	 * @param FinancialEngine|null    $engine       The P4.6 boundary; null = resolve
	 *                                              through the wiring-provided source.
	 * @param IdentityInterface|null  $identity     Explicit actor; when null the
	 *                                              hook-context identity provider runs.
	 * @return CommercialResult
	 */
	public function registerComputed( $obligationId, FinancialEngine $engine = null, $identity = null ) {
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

		$obligationId = (int) $obligationId;
		$obligation   = $this->gateway->readCommission( $obligationId );
		if ( $obligation === null ) {
			return CommercialResult::fail( AttributionVocabulary::ERR_UNKNOWN_COMMISSION, 'obligation' );
		}

		if ( (string) $obligation['status'] === AttributionVocabulary::COMM_STATUS_REGISTERED ) {
			// Replay of an already-registered obligation: idempotent read.
			return CommercialResult::ok( [
				'commission'    => $obligationId,
				'action'        => 'already_registered',
				'financial_seq' => (int) $obligation['financialSeq'],
			] );
		}
		if ( (string) $obligation['status'] !== AttributionVocabulary::COMM_STATUS_CALCULATED ) {
			return CommercialResult::fail(
				AttributionVocabulary::ERR_INVALID_STATUS,
				'status_' . (string) $obligation['status']
			);
		}

		if ( $identity === null && is_callable( $this->identityProvider ) ) {
			$identity = call_user_func( $this->identityProvider );
		}
		if ( ! $identity instanceof IdentityInterface || ! $identity->isLoggedIn() ) {
			// Hook-context anonymous attempt: denied WITHOUT status loss —
			// the obligation stays `calculated` for admin REST recovery.
			return CommercialResult::fail( AttributionVocabulary::ERR_NOT_AUTHORIZED, 'unauthenticated' );
		}

		$context = [
			'obligation_id' => $obligationId,
			'order_id'      => (int) $obligation['order'],
			'product_id'    => (int) $obligation['product'],
			'attribution_id' => (int) $obligation['attribution'],
			'party_id'      => (int) $obligation['party'],
			'level'         => (int) $obligation['level'],
			'agreement_id'  => (int) $obligation['agreement'],
			'mode'          => (string) $obligation['mode'],
			'type'          => (string) $obligation['type'],
			'amount'        => (string) (float) $obligation['amount'],
			'payer'         => (string) $obligation['payer'],
			'payer_vendor'  => (int) $obligation['payerVendor'],
			'payer_rep'     => (int) $obligation['payerRep'],
			'funding'       => (string) $obligation['funding'],
			'rule_version'  => AttributionVocabulary::RULE_VERSION,
		];

		$result = $engine->execute(
			new FinancialOperationRequest(
				$identity,
				$context,
				self::FIN_OP_KEY_PREFIX . $obligationId
			),
			self::FIN_OP_ID
		);

		if ( $result->status() === FinancialOperationResult::STATUS_COMMITTED ) {
			// The handler runs BEFORE the commit anchor is written, so the
			// assigned sequence is taken from the ledger tail (in-process;
			// the committed outcome was appended moments ago).
			$committed = $this->commitRegistration( $obligation, (int) $engine->ledger()->lastSequence() );
			return CommercialResult::ok( [
				'commission'    => $obligationId,
				'action'        => 'registered',
				'financial_seq' => $committed,
				'status'        => FinancialOperationResult::STATUS_COMMITTED,
			] );
		}

		if ( $result->status() === FinancialOperationResult::STATUS_DUPLICATED ) {
			// The key committed in-process under an earlier request: anchor
			// to the ORIGINAL sequence, never re-execute, never re-burn.
			$committed = $this->commitRegistration( $obligation, (int) $result->originalSequence() );
			return CommercialResult::ok( [
				'commission'    => $obligationId,
				'action'        => 'already_registered',
				'financial_seq' => $committed,
				'status'        => FinancialOperationResult::STATUS_DUPLICATED,
			] );
		}

		// denied | invalid | failed: the obligation stays `calculated`
		// (recoverable); the engine refusal is typed through untouched.
		return CommercialResult::fail(
			AttributionVocabulary::ERR_NOT_AUTHORIZED,
			'financial_' . (string) $result->status() . ':' . (string) $result->errorCode()
		);
	}

	/**
	 * @param array<string, mixed> $obligation
	 * @param int                  $sequence
	 * @return int The committed sequence.
	 */
	private function commitRegistration( array $obligation, $sequence ) {
		$history = AttributionVocabulary::historyEntry(
			is_array( $obligation['history'] ) ? $obligation['history'] : [],
			count( is_array( $obligation['history'] ) ? $obligation['history'] : [] ) + 1,
			(int) $this->gateway->currentTime(),
			(string) $obligation['status'],
			AttributionVocabulary::COMM_STATUS_REGISTERED,
			0
		);
		$this->gateway->updateCommissionMeta( (int) $obligation['id'], [
			CommercialGateway::COMM_META_STATUS  => AttributionVocabulary::COMM_STATUS_REGISTERED,
			CommercialGateway::COMM_META_FIN_SEQ => (int) $sequence,
			CommercialGateway::COMM_META_HISTORY => $history,
		] );

		return (int) $sequence;
	}

	/* ------------------------------------------------------------------
	 * Chain + agreement qualification
	 * ----------------------------------------------------------------- */

	/**
	 * Additive obligations for the whole uphill chain.
	 *
	 * @param array<string, mixed> $record    Attribution record.
	 * @param array<string, mixed> $agreement Source agreement.
	 * @param array<string, mixed> $base      Aggregated line basis.
	 * @param int                  $now
	 * @return array<int, array<string, mixed>> Created obligation descriptors.
	 */
	private function additiveChain( array $record, array $agreement, array $base, $now ) {
		$made = [];
		$party = (int) $record['party'];
		if ( $party < 1 ) {
			return $made;
		}

		$chain = $this->chainParticipants( $record, $agreement, $now );

		foreach ( $chain as $level => $participant ) {
			$consumerAgreement = $participant['agreement'];

			// Chain-scheme compatibility: a participant whose own terms are
			// shared_pool does NOT become additive (mixed schemes per chain
			// step = OWNER DECISION REQUIRED): the walk's obligations stop
			// upstream of that participant.
			$consumerMode = isset( $consumerAgreement['terms']['commission_mode'] )
				? (string) $consumerAgreement['terms']['commission_mode'] : AgreementVocabulary::MODE_ADDITIVE;
			if ( $consumerMode !== AgreementVocabulary::MODE_ADDITIVE ) {
				break;
			}

			$type  = isset( $consumerAgreement['terms']['commission_type'] )
				? (string) $consumerAgreement['terms']['commission_type'] : AgreementVocabulary::COMMISSION_TYPE_FIXED;
			$param = isset( $consumerAgreement['terms']['commission_amount'] )
				? (float) $consumerAgreement['terms']['commission_amount'] : 0.0;

			$amount = $this->calculator->lineCommission( $type, $param, (float) $base['total'] );
			if ( $amount === null || $amount <= 0.0 ) {
				break; // Stop: downstream obligations of an invalid step are not invented.
			}

			$created = $this->insertObligation(
				(int) $record['order'],
				(int) $record['product'],
				(int) $record['id'],
				$participant['party'],
				(int) $level,
				(int) $consumerAgreement['id'],
				AgreementVocabulary::MODE_ADDITIVE,
				$type,
				(float) $amount,
				(float) $base['total'],
				(int) $base['quantity'],
				$consumerAgreement,
				(int) $record['vendor'],
				null
			);
			if ( $created['id'] > 0 ) {
				$made[] = [ 'id' => $created['id'], 'party' => $participant['party'], 'level' => $level ];
			}
		}

		return $made;
	}

	/**
	 * The distribution chain: the attribution SOURCE participant at
	 * level 0 (always carrying its already-qualified source agreement),
	 * then — for MARKETER-kind sources ONLY — the uphill ancestors in
	 * the enrolled-marketer parent chain. Each ancestor participant must
	 * hold an ACTIVE marketer ENROLLMENT (suspended marketers never earn)
	 * and an ACTIVE, product-covering MARKETER agreement with the item
	 * vendor. Cycle-guarded; bounded by max_depth and the level-8 domain
	 * cap. An AFFILIATE source has no hierarchy — its chain is exactly
	 * level 0.
	 *
	 * @param array<string, mixed> $record    Attribution record.
	 * @param array<string, mixed> $agreement Source agreement (pre-qualified).
	 * @param int                  $now
	 * @return array<int, array{party: int, agreement: array<string, mixed>}> Level => participant.
	 */
	private function chainParticipants( array $record, array $agreement, $now ) {
		$chain = [];

		$party = (int) $record['party'];
		if ( $party < 1 ) {
			return $chain;
		}
		$chain[0] = [ 'party' => $party, 'agreement' => $agreement ];

		// Marketer networks only: affiliates carry no parent relationships.
		if ( (string) $record['kind'] !== AttributionVocabulary::KIND_MARKETER ) {
			return $chain;
		}

		// The source marketer must still be an ACTIVE enrolled identity.
		$profile = $this->gateway->enrollmentProfile( $party, CommercialGateway::META_MARKETER );
		if ( ! is_array( $profile )
			|| ( isset( $profile['status'] ) ? (string) $profile['status'] : '' ) !== AgreementVocabulary::ENROLLMENT_ACTIVE ) {
			return $chain;
		}

		$hierarchy = $this->gateway->hierarchyConfig();
		$maxDepth  = $hierarchy['max_depth'];

		$cursor  = $party;
		$visited = [ $party => true ];
		$level   = 1;
		while ( $cursor > 0 && $level <= self::MAX_CHAIN_LEVEL ) {
			if ( $maxDepth !== null && $level > (int) $maxDepth ) {
				break;
			}

			$cursorProfile = $this->gateway->enrollmentProfile( $cursor, CommercialGateway::META_MARKETER );
			$parent        = ( is_array( $cursorProfile ) && isset( $cursorProfile['parent'] ) ) ? (int) $cursorProfile['parent'] : 0;
			if ( $parent < 1 || isset( $visited[ $parent ] ) ) {
				break; // Root of the enrollment chain OR cycle: guarded.
			}

			// Suspension/termination on the ancestor participant ends the
			// chain (an inactive identity never adapts an obligation).
			$parentProfile = $this->gateway->enrollmentProfile( $parent, CommercialGateway::META_MARKETER );
			if ( ! is_array( $parentProfile )
				|| ( isset( $parentProfile['status'] ) ? (string) $parentProfile['status'] : '' ) !== AgreementVocabulary::ENROLLMENT_ACTIVE ) {
				break;
			}

			$agreementId = (int) $this->sourceAgreementFor( $parent, (int) $record['vendor'], (int) $record['product'] );
			$ancestor    = $agreementId > 0
				? $this->qualifyingAgreement( $agreementId, (int) $record['vendor'], (int) $record['product'], $now )
				: null;
			if ( $ancestor === null ) {
				break; // First non-qualifying ancestor stops the chain.
			}

			$chain[ $level ] = [ 'party' => $parent, 'agreement' => $ancestor ];
			$visited[ $parent ] = true;
			$cursor = $parent;
			$level++;
		}

		ksort( $chain );

		return $chain;
	}

	/**
	 * Deterministic agreement id for one (marketer party, vendor,
	 * product): ascending ids, first ACTIVE match.
	 *
	 * @param int $partyId
	 * @param int $vendorId
	 * @param int $productId
	 * @return int 0 when none.
	 */
	private function sourceAgreementFor( $partyId, $vendorId, $productId ) {
		unset( $productId );

		$ids = $this->gateway->listAgreementIds( [
			'category' => AgreementVocabulary::CATEGORY_MARKETERS,
			'vendor'   => (int) $vendorId,
			'party'    => (int) $partyId,
			'status'   => AgreementVocabulary::STATUS_ACTIVE,
		] );

		return $ids !== [] ? (int) $ids[0] : 0;
	}

	/**
	 * Qualification of ONE agreement record at compute time:
	 * exists, active, vendor owns, window covers the compute timestamp,
	 * terms cover the product.
	 *
	 * @param int $agreementId
	 * @param int $vendorId
	 * @param int $productId
	 * @param int $now
	 * @return array<string, mixed>|null The agreement record (extended with terms).
	 */
	private function qualifyingAgreement( $agreementId, $vendorId, $productId, $now ) {
		$agreement = $this->gateway->readAgreement( (int) $agreementId );
		if ( $agreement === null
			|| (string) $agreement['status'] !== AgreementVocabulary::STATUS_ACTIVE ) {
			return null;
		}
		if ( (int) $agreement['vendor'] !== (int) $vendorId ) {
			return null; // Agreement belongs to another vendor's catalogue authorization.
		}
		if ( $agreement['validFrom'] !== null && (int) $now < (int) $agreement['validFrom'] ) {
			return null;
		}
		if ( $agreement['validTo'] !== null && (int) $now > (int) $agreement['validTo'] ) {
			return null;
		}

		$eligible = isset( $agreement['terms']['eligible_products'] ) && is_array( $agreement['terms']['eligible_products'] )
			? $agreement['terms']['eligible_products'] : [];
		if ( ! AttributionVocabulary::coversProduct( $eligible, $productId ) ) {
			return null;
		}

		return $agreement;
	}

	/* ------------------------------------------------------------------
	 * Obligation persistence + funding resolution
	 * ----------------------------------------------------------------- */

	/**
	 * Funding resolution per the recorded matrix. `$statusOverride`
	 * carries the park/status decision of the caller (shared_pool parking
	 * passes pool_pending explicitly); null = resolved (calculated) or a
	 * pending_funding state from the matrix.
	 *
	 * @param int    $orderId
	 * @param int    $productId
	 * @param int    $attributionId
	 * @param int    $partyId
	 * @param int    $level
	 * @param int    $agreementId
	 * @param string $mode
	 * @param string $type
	 * @param float  $amount
	 * @param float  $lineTotal                      The aggregated discounted line basis.
	 * @param int    $quantity                       The aggregated row quantity.
	 * @param array<string, mixed> $agreement       The obligation's OWN agreement record.
	 * @param int    $vendorId                        The item vendor (actual funding vendor identity).
	 * @param string|null $statusOverride
	 * @return array{id: int, status: string, funding: string}
	 */
	private function insertObligation(
		$orderId,
		$productId,
		$attributionId,
		$partyId,
		$level,
		$agreementId,
		$mode,
		$type,
		$amount,
		$lineTotal,
		$quantity,
		array $agreement,
		$vendorId,
		$statusOverride
	) {
		$terms = isset( $agreement['terms'] ) && is_array( $agreement['terms'] ) ? $agreement['terms'] : [];
		$payer = isset( $terms['payer'] ) ? (string) $terms['payer'] : AgreementVocabulary::PAYER_VENDOR;

		$payerVendor = 0;
		$payerRep    = 0;
		$funding     = AttributionVocabulary::FUNDING_RESOLVED;

		if ( $payer === AgreementVocabulary::PAYER_VENDOR ) {
			$payerVendor = (int) $vendorId;
			if ( $payerVendor < 1 ) {
				$funding = AttributionVocabulary::FUNDING_PAYER_UNRESOLVED;
			}
		} elseif ( $payer === AgreementVocabulary::PAYER_REPRESENTATIVE ) {
			$sponsorType = isset( $agreement['sponsorType'] ) ? (string) $agreement['sponsorType'] : '';
			$sponsor     = isset( $agreement['sponsor'] ) ? (int) $agreement['sponsor'] : 0;
			if ( $sponsorType === AgreementVocabulary::SPONSOR_REPRESENTATIVE && $sponsor > 0 ) {
				$payerRep = $sponsor;
			} else {
				$funding = AttributionVocabulary::FUNDING_PAYER_UNRESOLVED;
			}
		} elseif ( $payer === AgreementVocabulary::PAYER_BOTH ) {
			// Both responsibilities are recorded AS FAR AS KNOWN; the ratio
			// is an OWNER DECISION REQUIRED — never silently split.
			$payerVendor = (int) $vendorId;
			$sponsorType = isset( $agreement['sponsorType'] ) ? (string) $agreement['sponsorType'] : '';
			$sponsor     = isset( $agreement['sponsor'] ) ? (int) $agreement['sponsor'] : 0;
			if ( $sponsorType === AgreementVocabulary::SPONSOR_REPRESENTATIVE && $sponsor > 0 ) {
				$payerRep = $sponsor;
			}
			$funding = AttributionVocabulary::FUNDING_BOTH_SPLIT_UNRESOLVED;
		} else {
			$funding = AttributionVocabulary::FUNDING_PAYER_UNRESOLVED;
		}

		$status = $statusOverride;
		if ( $status === null ) {
			$status = $funding === AttributionVocabulary::FUNDING_RESOLVED
				? AttributionVocabulary::COMM_STATUS_CALCULATED
				: AttributionVocabulary::COMM_STATUS_PENDING_FUNDING;
		}

		$basis = AttributionVocabulary::basis(
			(string) $type,
			isset( $terms['commission_amount'] ) ? (float) $terms['commission_amount'] : 0.0,
			(float) $lineTotal,
			(int) $quantity,
			(int) $productId,
			(int) $this->gateway->currentTime(),
			(string) $mode
		);

		$id = $this->gateway->insertCommission( [
			'order'       => (int) $orderId,
			'product'     => (int) $productId,
			'attribution' => (int) $attributionId,
			'party'       => (int) $partyId,
			'level'       => (int) $level,
			'agreement'   => (int) $agreementId,
			'mode'        => (string) $mode,
			'type'        => (string) $type,
			'amount'      => (float) $amount,
			'payer'       => $payer,
			'payerVendor' => $payerVendor,
			'payerRep'    => $payerRep,
			'funding'     => $funding,
			'pool'        => $mode === AgreementVocabulary::MODE_SHARED_POOL ? (float) $amount : 0.0,
			'status'      => $status,
			'basis'       => $basis,
			'history'     => AttributionVocabulary::historyEntry( [], 1, (int) $this->gateway->currentTime(), 'bare', (string) $status, 0 ),
		] );

		return [
			'id'     => $id !== null ? (int) $id : 0,
			'status' => $status,
			'funding' => $funding,
		];
	}

	/* ------------------------------------------------------------------
	 * Authorized reads
	 * ----------------------------------------------------------------- */

	/**
	 * ADMIN ledger view of commission obligations. Authorization is
	 * SERVER-SIDE: the caller must hold manage_options (verified through
	 * the WP boundary — the transport gate (nonce) runs before this).
	 *
	 * @param int $actorId
	 * @param int $orderId Optional deterministic narrowing (0 = all).
	 * @return CommercialResult
	 */
	public function listForAdmin( $actorId, $orderId = 0 ) {
		if ( (int) $actorId < 1 || ! $this->gateway->userCan( (int) $actorId, self::ADMIN_CAPABILITY ) ) {
			return CommercialResult::fail( AttributionVocabulary::ERR_NOT_AUTHORIZED, 'admin_scope' );
		}

		$filters = (int) $orderId > 0 ? [ 'order' => (int) $orderId ] : [];
		$items   = [];
		foreach ( $this->gateway->listCommissionIds( $filters ) as $id ) {
			$record = $this->gateway->readCommission( (int) $id );
			if ( $record !== null ) {
				$items[] = $record;
			}
		}

		return CommercialResult::ok( [ 'items' => $items, 'total' => count( $items ) ] );
	}

	/**
	 * Participant view of own obligations (admins aside, exactly the
	 * participant's own records are ever returned).
	 *
	 * @param int $actorId       Authenticated caller.
	 * @param int $participantId Requested subject.
	 * @return CommercialResult
	 */
	public function listForParticipant( $actorId, $participantId ) {
		$isAdmin = $this->gateway->userCan( (int) $actorId, self::ADMIN_CAPABILITY );
		if ( ! $isAdmin && (int) $actorId !== (int) $participantId ) {
			return CommercialResult::fail( AttributionVocabulary::ERR_NOT_AUTHORIZED, 'participant_scope' );
		}

		$items = [];
		foreach ( $this->gateway->listCommissionIds( [ 'party' => (int) $participantId ] ) as $id ) {
			$record = $this->gateway->readCommission( (int) $id );
			if ( $record !== null ) {
				$items[] = $record;
			}
		}

		return CommercialResult::ok( [ 'items' => $items, 'total' => count( $items ) ] );
	}

	/**
	 * @param string $name
	 * @param array<string, mixed> $payload ids-only.
	 * @return void
	 */
	private function publish( $name, array $payload ) {
		if ( $this->events !== null ) {
			$this->events->dispatch( new GenericEvent( $name, $payload ) );
		}
	}
}
