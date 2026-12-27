<?php
/**
 * Settlement & Allocation engine service (P7.3 lifecycle + P7.4
 * approval, payment & reconciliation).
 *
 * P7.3 (unchanged): prepares settlements of `registered` commission
 * obligations UP TO the approval/payment boundary — eligibility
 * (fail-closed, typed blockers), batch management, exact allocation,
 * durable-balance-gated reservation, ledger↔reservation consistency,
 * closed transitions, append-only histories.
 *
 * P7.4 (this phase, owner-authorized): the CONTINUATION of that same
 * lifecycle past the boundary — managerial approval with a durable
 * decision record, provider-neutral payment execution through the
 * PaymentAdapterInterface (the engine never touches a provider
 * directly), bounded safe retry, typed callback processing with a
 * durable replay ledger, payout posting through the P4.6 financial
 * engine (ONE financial event per logical batch payment, ever), status
 * inquiry, and typed financial reconciliation. Real provider execution
 * is BLOCKED / NOT EXECUTED (no approved provider/credentials/config):
 * the shipped adapter is the isolated, network-free TestPaymentAdapter.
 *
 * Binding rules encoded here (each traces to the approved spec):
 *
 *  - ELIGIBILITY (fail-closed, every blocker typed): an obligation may
 *    only enter settlement when it is `registered`, its durable
 *    registration posting is verifiable in the Journal storage
 *    (committed record + posted entry + beneficiary_payable credit
 *    line), no settlement hold is open, no unresolved attribution
 *    dispute (conflict record) exists for its order/product pair, no
 *    unresolved refund split (`split_unresolved`) is recorded, its net
 *    eligible amount (amount − posted refund reversals − already
 *    settled allocations) is strictly positive, and it holds no
 *    membership in another ACTIVE batch. Ineligible obligations are
 *    EXCLUDED with their blocker, never approximated.
 *
 *  - ALLOCATION: the allocation amount is the obligation's exact net
 *    eligible amount — an exact decimal string at the DEFAULT currency
 *    (obligations carry no currency of their own; the established P7.2
 *    posting-currency rule; NO implicit conversion is ever performed).
 *    Beneficiary-level deductions (refunds, negative adjustments) are
 *    reflected through the DURABLE payable balance: a batch may never
 *    allocate more per beneficiary than that balance minus every other
 *    active allocation (calculated | reserved | ready). Shortfalls are
 *    fail-closed typed refusals — no partial cut is ever invented.
 *
 *  - RESERVATION: a batch reserves its allocations against the
 *    beneficiary's durable payable. Reservation consumption is
 *    serialized across independent processes by site MySQL advisory
 *    leases at the DURABLE boundary (the P7.2 corrective lease pattern —
 *    GET_LOCK/RELEASE_LOCK through the FinancialDbInterface port).
 *    Duplicate reservation, over-reservation and lease contention are
 *    typed, recoverable outcomes — never silent.
 *
 *  - LEDGER↔RESERVATION CONSISTENCY: enforced at reservation, at the
 *    ready-for-approval gate, AGAIN at approval, and AGAIN immediately
 *    before payment dispatch. A violation moves the batch to `failed`
 *    and RELEASES its reservations.
 *
 *  - APPROVAL (P7.4): only a `ready_for_approval` batch enters
 *    approval (a duplicate approval, an approval of a cancelled/failed
 *    batch or of a drifted batch is a typed refusal); the approver
 *    identity, timestamp, decision and note are recorded durably ONCE
 *    (the approval meta is written only during the approving
 *    transition); rejections carry a required durable reason and
 *    release the reservations through the established cancel path.
 *
 *  - PAYMENT (P7.4): only a durably approved batch may be dispatched;
 *    the payment intent is persisted BEFORE the adapter call; ONE
 *    stable idempotency key per logical batch payment; every dispatch,
 *    callback, inquiry and reconciliation run under the per-payment
 *    advisory lease (order: payment → batch → beneficiary —
 *    deadlock-free by construction); timeout/transport/ambiguous =
 *    pending/unknown (NEVER a second payment, NEVER a reservation
 *    release); a repeated initiate with the SAME idempotency key is
 *    the provider-dedupe crash-recovery path (the adapter contract
 *    guarantees dedupe; an existing provider reference is always
 *    status-inquired FIRST); confirmed success posts the payout through
 *    the financial engine under the SAME key (one Journal entry:
 *    debit beneficiary_payable / credit platform_cash — the approved
 *    closed chart, no new account); confirmed failure moves the batch
 *    to `payment_failed` (reservations PRESERVED — funds did not move;
 *    the bounded retry path re-arms); retries reuse the SAME
 *    idempotency identity, are bounded (MAX_PAYMENT_ATTEMPTS) and
 *    non-concurrent, and are only reachable from confirmed failure.
 *
 *  - CALLBACKS (P7.4): authenticity via the adapter (fail-closed), a
 *    durable seen-event-id replay ledger on the payment record, and
 *    full idempotency — duplicate/delayed/reordered/replayed callbacks
 *    append a receipt and NEVER a financial effect.
 *
 *  - RECONCILIATION (P7.4): typed discrepancy classification over
 *    internal state, provider evidence and the Journal; idempotent,
 *    append-only reports; only the ONE safe class
 *    (provider success not yet reflected internally, amounts matching)
 *    is auto-resolved through the standard success path; every unsafe
 *    class preserves evidence, marks `reconciliation_required` and
 *    prevents further payment activity — no guessing, no compensating
 *    entries without an established rule and traceable source event.
 *
 *  - AUDIT: every batch, obligation and payment record carries an
 *    append-only history; transitions are closed-vocabulary guarded;
 *    nothing is ever destructively rewritten.
 *
 * @package SMA\Commercial\Settlement
 */

namespace SMA\Commercial\Settlement;

use SMA\Commercial\Attribution\AttributionModule;
use SMA\Commercial\Attribution\AttributionVocabulary;
use SMA\Commercial\Attribution\FinancialAmount;
use SMA\Commercial\Shared\AgreementVocabulary;
use SMA\Commercial\Shared\CommercialGateway;
use SMA\Commercial\Shared\CommercialResult;
use SMA\Core\Events\EventDispatcherInterface;
use SMA\Core\Events\GenericEvent;
use SMA\Core\Financial\Durable\FinancialCurrencies;
use SMA\Core\Financial\Durable\FinancialChartOfAccounts;
use SMA\Core\Financial\Durable\FinancialDbInterface;
use SMA\Core\Financial\Durable\FinancialJournalLine;
use SMA\Core\Financial\FinancialEngine;
use SMA\Core\Financial\FinancialOperationRequest;
use SMA\Core\Financial\FinancialOperationResult;

final class SettlementService {

	/** Advisory-lock name prefixes (durable boundary leases). */
	const LEASE_OBLIGATION_PREFIX  = 'sma_settle_oblig_';
	const LEASE_BATCH_PREFIX       = 'sma_settle_batch_';
	const LEASE_BENEFICIARY_PREFIX = 'sma_settle_ben_';
	const LEASE_PAYMENT_PREFIX     = 'sma_settle_pay_';

	/** Allocation idempotency-key prefix (deterministic per pair). */
	const ALLOC_KEY_PREFIX = 'settle_alloc_';

	/** @var EventDispatcherInterface|null */
	private $events;

	/**
	 * @var CommercialGateway The WP boundary (shared with all modules).
	 */
	private $gateway;

	/**
	 * @var callable|null Durable-db source (FinancialDbInterface) for
	 *      the site leases AND the read-only durable queries. Production
	 *      wiring ALWAYS supplies it (FinancialWpDbAdapter); null = the
	 *      durable boundary is unavailable and every eligibility /
	 *      reservation decision FAILS CLOSED.
	 */
	private $durableProvider;

	/**
	 * @var callable|null fn(): FinancialEngine|null The P4.6 financial
	 *      boundary for the payout posting. Null/unresolvable = every
	 *      confirmed success FAILS CLOSED to reconciliation_required
	 *      (the provider evidence is preserved; the Ledger is never
	 *      bypassed).
	 */
	private $financialProvider;

	/**
	 * @var callable|null fn(): IdentityInterface|null Hook-context
	 *      identity for the payout posting (the engine's own
	 *      authorization uses the resolved identity, not the actor id).
	 */
	private $identityProvider;

	/**
	 * @var PaymentAdapterInterface|null The provider-neutral payment
	 *      boundary. Null = every payment operation fails closed typed
	 *      (payment_adapter_unavailable) — never a direct provider call.
	 */
	private $paymentAdapter;

	/**
	 * @param EventDispatcherInterface|null $events            Approved P4.3 dispatcher.
	 * @param CommercialGateway             $gateway          The WP boundary (shared).
	 * @param callable|null                 $durableProvider  FinancialDbInterface source.
	 * @param callable|null                 $financialProvider fn(): FinancialEngine|null.
	 * @param callable|null                 $identityProvider fn(): IdentityInterface|null.
	 * @param PaymentAdapterInterface|null  $paymentAdapter   The payment boundary.
	 */
	public function __construct( $events, CommercialGateway $gateway, $durableProvider = null, $financialProvider = null, $identityProvider = null, $paymentAdapter = null ) {
		$this->events            = $events;
		$this->gateway           = $gateway;
		$this->durableProvider   = $durableProvider;
		$this->financialProvider = $financialProvider;
		$this->identityProvider  = $identityProvider;
		$this->paymentAdapter    = $paymentAdapter instanceof PaymentAdapterInterface ? $paymentAdapter : null;
	}

	/* ==================================================================
	 * Eligibility (P7.3 spec §1)
	 * ================================================================== */

	/**
	 * Evaluate ONE obligation's settlement eligibility. Durable reads
	 * fail closed: without the durable boundary NO obligation is ever
	 * eligible (financial correctness over availability).
	 *
	 * @param int         $obligationId
	 * @param string|null $currency Batch currency context (default currency).
	 * @return array{eligible:bool, amount:string, net:string, blockers:string[],
	 *                obligation:array<string,mixed>|null, beneficiaryType:string|null,
	 *                settled:string, posted_refunds:string}
	 */
	public function evaluateObligation( $obligationId, $currency = null, $exemptBatchId = null ) {
		$obligationId = (int) $obligationId;
		$blockers     = [];
		$currency     = $this->normalizeCurrency( $currency );
		$obligation   = $this->gateway->readCommission( $obligationId );

		if ( $obligation === null ) {
			return $this->decision( false, '0', [ SettlementVocabulary::ERR_UNKNOWN_OBLIGATION ], null, null, '0', '0', '0' );
		}

		// 1. Status: only `registered` obligations are settlement
		//    candidates. calculated | pool_pending | pending_funding |
		//    refund_observed are excluded (the owner eligibility rule —
		//    cancelled/ineligible orders surface as these statuses).
		if ( (string) $obligation['status'] !== AttributionVocabulary::COMM_STATUS_REGISTERED ) {
			$blockers[] = SettlementVocabulary::ERR_NOT_REGISTERED;
		}

		// 2. Beneficiary identity (the attribution kind; fail-closed).
		$beneficiaryType = $this->beneficiaryTypeOf( $obligation );
		if ( $beneficiaryType === null ) {
			$blockers[] = SettlementVocabulary::ERR_INVALID_BENEFICIARY;
		}

		// 3. Durable posting: the registration must be verifiable in the
		//    Journal storage (committed engine record + posted entry +
		//    beneficiary_payable credit line for this party).
		$posting = $this->verifyDurablePosting( $obligationId, (int) $obligation['party'], $currency, $beneficiaryType );
		if ( $posting !== true ) {
			$blockers[] = $posting === null
				? SettlementVocabulary::ERR_DURABLE_UNAVAILABLE
				: SettlementVocabulary::ERR_NOT_DURABLE_POSTED;
		}

		// 4. Settlement hold (explicit financial hold marker).
		$settlement = $this->gateway->readCommissionSettlement( $obligationId );
		if ( $this->hasOpenHold( $settlement ) ) {
			$blockers[] = SettlementVocabulary::ERR_SETTLEMENT_HOLD;
		}

		// 5. Unresolved attribution dispute: an UNVOIDED conflict record
		//    for the same (order, product) pair means the attribution
		//    (and therefore this obligation) is disputed.
		if ( $this->hasUnresolvedDispute( (int) $obligation['order'], (int) $obligation['product'] ) ) {
			$blockers[] = SettlementVocabulary::ERR_ATTRIBUTION_DISPUTED;
		}

		// 6. Unresolved refund split (payer=both awaiting the ratio).
		if ( $this->hasUnresolvedRefundSplit( $obligationId ) ) {
			$blockers[] = SettlementVocabulary::ERR_REFUND_SPLIT_UNRESOLVED;
		}

		// 7. Batch membership: ACTIVE membership in a DIFFERENT batch
		//    blocks re-entry. Membership in the caller's OWN batch
		//    ($exemptBatchId — the calculate/re-derivation pass) is the
		//    expected state and never blocks. Calls without an exemption
		//    (REST reads, creation joins) exclude every active membership.
		$membership = $this->membershipState( $settlement );
		if ( $membership['active'] && (int) $membership['batch'] !== (int) $exemptBatchId ) {
			$blockers[] = SettlementVocabulary::ERR_ALREADY_IN_BATCH;
		}

		// 8. Exact amounts (float legacy meta → ONE deterministic
		//    boundary rendering; never approximated, fail-closed).
		$amount = FinancialAmount::fromLegacyAmount( $obligation['amount'] );
		if ( $amount === null ) {
			$blockers[] = SettlementVocabulary::ERR_AMOUNT_UNPOSTABLE;
			$amount     = '0';
		}

		$postedRefunds = $this->postedRefundTotal( $obligationId, $currency );
		if ( $postedRefunds === null ) {
			$blockers[] = SettlementVocabulary::ERR_AMOUNT_UNPOSTABLE;
			$postedRefunds = '0';
		}

		$settled = $this->settledTotal( $obligationId, $currency );
		if ( $settled === null ) {
			$blockers[] = SettlementVocabulary::ERR_AMOUNT_UNPOSTABLE;
			$settled = '0';
		}

		// 9. Net eligible amount: amount − posted refunds − settled.
		$net = self::floorSub( $amount, $postedRefunds, $currency );
		$net = self::floorSub( $net, $settled, $currency );

		if ( self::isZero( $net, $currency ) ) {
			// Already-settled (fully consumed by ready batches) is the
			// precise "cannot re-settle" blocker; other zero nets are
			// plain zero-net exclusions. A not-registered obligation
			// keeps its own (primary) blocker only.
			if ( ! in_array( SettlementVocabulary::ERR_NOT_REGISTERED, $blockers, true ) ) {
				$blockers[] = self::isZero( $settled, $currency )
					? SettlementVocabulary::ERR_ZERO_NET
					: SettlementVocabulary::ERR_ALREADY_SETTLED;
			}
		}

		$eligible = $blockers === [];

		return $this->decision(
			$eligible,
			$eligible ? $net : '0',
			$blockers,
			$obligation,
			$beneficiaryType,
			$net,
			$settled,
			$postedRefunds
		);
	}

	/**
	 * @param bool        $eligible
	 * @param string      $amount
	 * @param string[]    $blockers
	 * @param array|null  $obligation
	 * @param string|null $beneficiaryType
	 * @param string      $net
	 * @param string      $settled
	 * @param string      $postedRefunds
	 * @return array<string, mixed>
	 */
	private function decision( $eligible, $amount, array $blockers, $obligation, $beneficiaryType, $net, $settled, $postedRefunds ) {
		return [
			'eligible'        => $eligible,
			'amount'          => $amount,
			'net'             => $net,
			'blockers'        => $blockers,
			'obligation'      => $obligation,
			'beneficiaryType' => $beneficiaryType,
			'settled'         => $settled,
			'posted_refunds'  => $postedRefunds,
		];
	}

	/* ==================================================================
	 * Batch lifecycle (P7.3 spec §2 + §6)
	 * ================================================================== */

	/**
	 * Create a settlement batch (draft). Admin-gated (manage_options).
	 * The whole creation decision for ONE beneficiary runs under the
	 * per-beneficiary lease; each membership write additionally runs
	 * under the per-obligation lease, so two concurrent batches can
	 * never both take the same obligation.
	 *
	 * @param int   $actorId Admin actor.
	 * @param array $input   beneficiaryType, beneficiary, currency?,
	 *                       periodFrom?, periodTo?, obligations?, key?.
	 * @return CommercialResult
	 */
	public function createBatch( $actorId, array $input ) {
		if ( ! $this->requireAdmin( $actorId ) ) {
			return CommercialResult::fail( SettlementVocabulary::ERR_FORBIDDEN, 'actor' );
		}

		$type  = isset( $input['beneficiaryType'] ) ? (string) $input['beneficiaryType'] : '';
		$party = isset( $input['beneficiary'] ) ? (int) $input['beneficiary'] : 0;
		if ( ! in_array( $type, AttributionModule::commissionSubledgerTypes(), true ) || $party < 1 ) {
			return CommercialResult::fail( SettlementVocabulary::ERR_INVALID_BENEFICIARY, 'input' );
		}
		if ( ! $this->gateway->userExists( $party ) ) {
			return CommercialResult::fail( SettlementVocabulary::ERR_INVALID_BENEFICIARY, 'unknown_user' );
		}

		$currency = $this->normalizeCurrency( isset( $input['currency'] ) ? $input['currency'] : null );
		if ( ! FinancialCurrencies::isAllowed( $currency ) ) {
			return CommercialResult::fail( SettlementVocabulary::ERR_INVALID_CURRENCY, $currency );
		}

		$periodFrom = isset( $input['periodFrom'] ) ? (int) $input['periodFrom'] : 0;
		$periodTo   = isset( $input['periodTo'] ) ? (int) $input['periodTo'] : 0;
		if ( $periodFrom < 0 || $periodTo < 0 ) {
			return CommercialResult::fail( SettlementVocabulary::ERR_INVALID_INPUT, 'period' );
		}

		$leaseName = $this->beneficiaryLeaseName( $type, $party );
		$lease     = $this->acquireLease( $leaseName );
		if ( $lease['state'] === 'busy' ) {
			return CommercialResult::fail( SettlementVocabulary::ERR_LEASE_BUSY, 'beneficiary_lease' );
		}
		if ( $lease['state'] !== 'held' ) {
			return CommercialResult::fail( SettlementVocabulary::ERR_LEASE_UNAVAILABLE, 'beneficiary_lease' );
		}

		try {
			// Idempotent creation: a repeated key returns the ORIGINAL
			// batch (checked under the beneficiary lease — race-safe).
			$key = isset( $input['key'] ) && is_string( $input['key'] ) && $input['key'] !== ''
				? $input['key'] : '';
			if ( $key !== '' ) {
				$existing = $this->gateway->listBatchIds( [ 'idempotencyKey' => $key ] );
				if ( count( $existing ) > 0 ) {
					return CommercialResult::ok( [
						'batch'  => (int) $existing[0],
						'action' => 'already_created',
					] );
				}
			}

			// Candidate obligations: explicit list (deterministic ASC) or
			// a full scan of this beneficiary's obligations.
			$candidates = isset( $input['obligations'] ) && is_array( $input['obligations'] )
				? array_map( 'intval', $input['obligations'] )
				: $this->gateway->listCommissionIds( [ 'party' => $party ] );
			$candidates = array_values( array_unique( $candidates ) );
			sort( $candidates );

			$now     = (int) $this->gateway->currentTime();
			$batchId = $this->gateway->insertBatch( [
				'status'          => SettlementVocabulary::BATCH_DRAFT,
				'beneficiaryType' => $type,
				'beneficiary'     => $party,
				'currency'        => $currency,
				'periodFrom'      => $periodFrom,
				'periodTo'        => $periodTo,
				'totals'          => [],
				'idempotencyKey'  => $key,
				'actor'           => (int) $actorId,
				'createdAt'       => $now,
				'members'         => [],
				'history'         => SettlementVocabulary::historyEntry( [], 1, $now, '', SettlementVocabulary::BATCH_DRAFT, (int) $actorId, 'batch_created', 0 ),
			] );
			if ( $batchId === null ) {
				return CommercialResult::fail( SettlementVocabulary::ERR_INVALID_INPUT, 'batch_unpersistable' );
			}

			// Join the eligible candidates under their per-obligation
			// leases (serialized against every other batch's join).
			$joined = $this->joinMembers( $batchId, $candidates, $type, $party, $currency, $actorId );

			if ( $joined['joined'] === [] ) {
				// Nothing eligible joined: the draft collapses to
				// cancelled (typed, auditable — never an empty active
				// batch, never a silently swallowed refusal).
				$batch = $this->gateway->readBatch( $batchId );
				$this->transitionBatch( $batch, SettlementVocabulary::BATCH_CANCELLED, $actorId, 'no_eligible_members' );
				$this->publish( SettlementVocabulary::EVENT_BATCH_CANCELLED, [
					'batch'       => (int) $batchId,
					'beneficiary' => $party,
				] );

				return CommercialResult::ok( [
					'batch'    => (int) $batchId,
					'action'   => 'cancelled_empty',
					'joined'   => [],
					'excluded' => $joined['excluded'],
				] );
			}

			$this->publish( SettlementVocabulary::EVENT_BATCH_CREATED, [
				'batch'       => (int) $batchId,
				'beneficiary' => $party,
				'obligations' => count( $joined['joined'] ),
			] );

			return CommercialResult::ok( [
				'batch'    => (int) $batchId,
				'action'   => 'created',
				'joined'   => $joined['joined'],
				'excluded' => $joined['excluded'],
			] );
		} finally {
			$this->releaseLease( $lease['db'], $leaseName );
		}
	}

	/**
	 * The join loop (create + retry): under each obligation's lease,
	 * re-evaluate eligibility and append the membership entry.
	 *
	 * @param int    $batchId
	 * @param int[]  $candidates
	 * @param string $type
	 * @param int    $party
	 * @param string $currency
	 * @param int    $actorId
	 * @return array{joined:array<int,array<string,mixed>>, excluded:array<int,array<string,mixed>>}
	 */
	private function joinMembers( $batchId, array $candidates, $type, $party, $currency, $actorId ) {
		$joined   = [];
		$excluded = [];

		foreach ( $candidates as $obligationId ) {
			$decision = $this->evaluateObligation( $obligationId, $currency );

			// Group by beneficiary: the obligation's beneficiary must be
			// THIS batch's beneficiary (type + id).
			$belongsToBatch = $decision['eligible']
				&& $decision['beneficiaryType'] === $type
				&& is_array( $decision['obligation'] )
				&& (int) $decision['obligation']['party'] === $party;

			if ( ! $belongsToBatch ) {
				$excluded[] = [
					'obligation' => (int) $obligationId,
					'blocker'    => $decision['eligible'] ? SettlementVocabulary::ERR_INVALID_BENEFICIARY : implode( ',', $decision['blockers'] ),
				];
				continue;
			}

			// Membership write under the PER-OBLIGATION lease: the whole
			// check-and-join is serialized against other batches.
			$leaseName = self::LEASE_OBLIGATION_PREFIX . (int) $obligationId;
			$lease     = $this->acquireLease( $leaseName );
			if ( $lease['state'] === 'busy' ) {
				$excluded[] = [ 'obligation' => (int) $obligationId, 'blocker' => SettlementVocabulary::ERR_LEASE_BUSY ];
				continue;
			}
			if ( $lease['state'] !== 'held' ) {
				// Wired but not determinable — fail-closed: the
				// obligation is excluded, never joined unserialized.
				$excluded[] = [ 'obligation' => (int) $obligationId, 'blocker' => SettlementVocabulary::ERR_LEASE_UNAVAILABLE ];
				continue;
			}

			try {
				// Re-evaluate under the lease (fresh state).
				$fresh = $this->evaluateObligation( $obligationId, $currency );
				if ( ! $fresh['eligible']
					|| $fresh['beneficiaryType'] !== $type
					|| ! is_array( $fresh['obligation'] )
					|| (int) $fresh['obligation']['party'] !== $party ) {
					$excluded[] = [
						'obligation' => (int) $obligationId,
						'blocker'    => $fresh['eligible'] ? SettlementVocabulary::ERR_INVALID_BENEFICIARY : implode( ',', $fresh['blockers'] ),
					];
					continue;
				}

				$seq = $this->appendSettlementEntry( $obligationId, SettlementVocabulary::MEMBER_JOINED, (int) $batchId, SettlementVocabulary::BATCH_DRAFT, $fresh['amount'], $actorId );
				if ( $seq === null ) {
					$excluded[] = [ 'obligation' => (int) $obligationId, 'blocker' => SettlementVocabulary::ERR_INVALID_INPUT ];
					continue;
				}

				$this->addRosterMember( $batchId, $obligationId );
				$joined[] = [ 'obligation' => (int) $obligationId, 'amount' => $fresh['amount'] ];
			} finally {
				$this->releaseLease( $lease['db'], $leaseName );
			}
		}

		return [ 'joined' => $joined, 'excluded' => $excluded ];
	}

	/**
	 * Calculate a draft batch: exact allocations, availability guard,
	 * totals. Guard failures are typed refusals that change NOTHING.
	 *
	 * @param int $batchId
	 * @param int $actorId
	 * @return CommercialResult
	 */
	public function calculateBatch( $batchId, $actorId ) {
		if ( ! $this->requireAdmin( $actorId ) ) {
			return CommercialResult::fail( SettlementVocabulary::ERR_FORBIDDEN, 'actor' );
		}

		$batch = $this->gateway->readBatch( $batchId );
		if ( $batch === null ) {
			return CommercialResult::fail( SettlementVocabulary::ERR_UNKNOWN_BATCH, 'batch' );
		}
		if ( (string) $batch['status'] !== SettlementVocabulary::BATCH_DRAFT ) {
			return CommercialResult::fail( SettlementVocabulary::ERR_INVALID_TRANSITION, $batch['status'] );
		}

		// The WHOLE calculation decision runs under the batch lease.
		$leaseName = self::LEASE_BATCH_PREFIX . (int) $batchId;
		$lease     = $this->acquireLease( $leaseName );
		if ( $lease['state'] === 'busy' ) {
			return CommercialResult::fail( SettlementVocabulary::ERR_LEASE_BUSY, 'batch_lease' );
		}
		if ( $lease['state'] !== 'held' ) {
			return CommercialResult::fail( SettlementVocabulary::ERR_LEASE_UNAVAILABLE, 'batch_lease' );
		}

		try {
			// Fresh re-read under the lease.
			$batch = $this->gateway->readBatch( $batchId );
			if ( $batch === null || (string) $batch['status'] !== SettlementVocabulary::BATCH_DRAFT ) {
				return CommercialResult::fail( SettlementVocabulary::ERR_INVALID_TRANSITION, 'batch' );
			}

			$currency = (string) $batch['currency'];
			$kept     = [];
			$dropped  = [];
			$allocations = [];
			$totalMinor  = '0';

			foreach ( $batch['members'] as $obligationId ) {
				// The member must still be bound to THIS batch.
				$binding = $this->bindingFor( (int) $obligationId, (int) $batchId );
				if ( $binding === null ) {
					continue; // already left (auditable in the history).
				}

				$decision = $this->evaluateObligation( (int) $obligationId, $currency, (int) $batchId );
				if ( ! $decision['eligible'] ) {
					// No longer eligible (refund arrived, hold set, ...):
					// the member leaves and any calculated allocation of
					// it is dropped (never reserved later); nothing is
					// approximated.
					$this->appendSettlementEntry( (int) $obligationId, SettlementVocabulary::MEMBER_LEFT, (int) $batchId, SettlementVocabulary::BATCH_CANCELLED, '0', $actorId );
					$this->dropCalculatedAllocationsOf( (int) $batchId, (int) $obligationId );
					$dropped[] = [ 'obligation' => (int) $obligationId, 'blocker' => implode( ',', $decision['blockers'] ) ];
					continue;
				}

				$amountMinor = FinancialCurrencies::amountMinorUnits( $currency, (string) $decision['amount'] );
				if ( $amountMinor === null ) {
					$this->appendSettlementEntry( (int) $obligationId, SettlementVocabulary::MEMBER_LEFT, (int) $batchId, SettlementVocabulary::BATCH_CANCELLED, '0', $actorId );
					$dropped[] = [ 'obligation' => (int) $obligationId, 'blocker' => SettlementVocabulary::ERR_AMOUNT_UNPOSTABLE ];
					continue;
				}

				$totalMinor = FinancialCurrencies::addIntegerStrings( $totalMinor, $amountMinor );
				$allocations[] = [
					'obligation' => (int) $obligationId,
					'amount'     => (string) $decision['amount'],
					'order'      => (int) $decision['obligation']['order'],
					'party'      => (int) $decision['obligation']['party'],
				];
				$kept[] = (int) $obligationId;
			}

			if ( $kept === [] ) {
				// Every member dropped: the batch collapses to cancelled
				// (typed, auditable — never an empty calculated batch).
				$this->transitionBatch( $this->gateway->readBatch( $batchId ), SettlementVocabulary::BATCH_CANCELLED, $actorId, 'all_members_dropped' );
				$this->publish( SettlementVocabulary::EVENT_BATCH_CANCELLED, [ 'batch' => (int) $batchId, 'beneficiary' => (int) $batch['beneficiary'] ] );

				return CommercialResult::ok( [
					'batch'   => (int) $batchId,
					'action'  => 'cancelled_empty',
					'dropped' => $dropped,
				] );
			}

			// AVAILABILITY GUARD (durable balance − every OTHER active
			// allocation). Fail-closed: a shortfall refuses the whole
			// calculation — no partial allocation is ever invented.
			$availability = $this->availableForBeneficiary( (string) $batch['beneficiaryType'], (int) $batch['beneficiary'], $currency, (int) $batchId );
			if ( $availability === null ) {
				return CommercialResult::fail( SettlementVocabulary::ERR_DURABLE_UNAVAILABLE, 'balance' );
			}
			if ( self::compareMinor( $totalMinor, $availability['availableMinor'], $currency ) > 0 ) {
				return CommercialResult::fail( SettlementVocabulary::ERR_INSUFFICIENT_AVAILABLE, $availability['balance'] );
			}

			// Allocation records (idempotent keys; traceability
			// allocation → obligation → batch is permanent). A reused key
			// (retry path) is RE-DERIVED to the fresh exact amount: only
			// the calculated state is mutable — a reserved or ready
			// allocation on a DRAFT batch is inconsistent state and is
			// fail-closed refused, never silently overwritten.
			$now = (int) $this->gateway->currentTime();
			foreach ( $allocations as $alloc ) {
				$allocKey = self::ALLOC_KEY_PREFIX . $batchId . 'o' . $alloc['obligation'];
				$existing = $this->gateway->listAllocationIds( [ 'idempotencyKey' => $allocKey ] );
				if ( count( $existing ) === 0 ) {
					$allocId = $this->gateway->insertAllocation( [
						'batch'           => (int) $batchId,
						'obligation'      => (int) $alloc['obligation'],
						'order'           => (int) $alloc['order'],
						'party'           => (int) $alloc['party'],
						'beneficiaryType' => (string) $batch['beneficiaryType'],
						'beneficiary'     => (int) $batch['beneficiary'],
						'amount'          => (string) $alloc['amount'],
						'currency'        => $currency,
						'state'           => SettlementVocabulary::ALLOC_CALCULATED,
						'idempotencyKey'  => $allocKey,
						'createdAt'       => $now,
					] );
					if ( $allocId === null ) {
						return CommercialResult::fail( SettlementVocabulary::ERR_INVALID_INPUT, 'allocation_unpersistable' );
					}
					continue;
				}

				$existingAlloc = $this->gateway->readAllocation( (int) $existing[0] );
				if ( $existingAlloc === null ) {
					return CommercialResult::fail( SettlementVocabulary::ERR_INVALID_INPUT, 'allocation_unreadable' );
				}
				$state = (string) $existingAlloc['state'];
				if ( $state === SettlementVocabulary::ALLOC_CALCULATED ) {
					if ( (string) $existingAlloc['amount'] !== (string) $alloc['amount'] ) {
						$this->gateway->updateAllocationMeta( (int) $existing[0], [
							CommercialGateway::ALLOC_META_AMOUNT => (string) $alloc['amount'],
						] );
					}
					continue;
				}
				if ( in_array( $state, [ SettlementVocabulary::ALLOC_RELEASED, SettlementVocabulary::ALLOC_DROPPED ], true ) ) {
					$this->gateway->updateAllocationMeta( (int) $existing[0], [
						CommercialGateway::ALLOC_META_AMOUNT => (string) $alloc['amount'],
						CommercialGateway::ALLOC_META_STATE => SettlementVocabulary::ALLOC_CALCULATED,
					] );
					continue;
				}

				return CommercialResult::fail( SettlementVocabulary::ERR_INVALID_INPUT, 'allocation_state_conflict' );
			}

			$totals = [
				'allocated'   => self::minorToCanonical( $totalMinor, $currency ),
				'allocations' => count( $allocations ),
				'members'     => count( $kept ),
				'dropped'     => count( $dropped ),
			];

			$this->gateway->updateBatchMeta( $batchId, [
				CommercialGateway::BATCH_META_TOTALS => $totals,
			] );
			$this->transitionBatch( $this->gateway->readBatch( $batchId ), SettlementVocabulary::BATCH_CALCULATED, $actorId, 'batch_calculated' );

			// Membership state entries for the kept members.
			foreach ( $kept as $obligationId ) {
				$this->appendSettlementEntry( (int) $obligationId, SettlementVocabulary::MEMBER_STATE, (int) $batchId, SettlementVocabulary::BATCH_CALCULATED, '0', $actorId );
			}

			$this->publish( SettlementVocabulary::EVENT_BATCH_CALCULATED, [
				'batch'       => (int) $batchId,
				'beneficiary' => (int) $batch['beneficiary'],
				'allocated'   => $totals['allocated'],
			] );

			return CommercialResult::ok( [
				'batch'   => (int) $batchId,
				'action'  => 'calculated',
				'totals'  => $totals,
				'kept'    => $kept,
				'dropped' => $dropped,
			] );
		} finally {
			$this->releaseLease( $lease['db'], $leaseName );
		}
	}

	/**
	 * Reserve a calculated batch: allocations become reservations
	 * against the beneficiary's durable payable. The per-beneficiary
	 * lease serializes reservation consumption across processes.
	 *
	 * @param int $batchId
	 * @param int $actorId
	 * @return CommercialResult
	 */
	public function reserveBatch( $batchId, $actorId ) {
		if ( ! $this->requireAdmin( $actorId ) ) {
			return CommercialResult::fail( SettlementVocabulary::ERR_FORBIDDEN, 'actor' );
		}

		$batch = $this->gateway->readBatch( $batchId );
		if ( $batch === null ) {
			return CommercialResult::fail( SettlementVocabulary::ERR_UNKNOWN_BATCH, 'batch' );
		}
		if ( (string) $batch['status'] === SettlementVocabulary::BATCH_RESERVED ) {
			// Idempotent replay: already reserved.
			return CommercialResult::ok( [ 'batch' => (int) $batchId, 'action' => 'already_reserved' ] );
		}
		if ( (string) $batch['status'] !== SettlementVocabulary::BATCH_CALCULATED ) {
			return CommercialResult::fail( SettlementVocabulary::ERR_INVALID_TRANSITION, $batch['status'] );
		}

		$type  = (string) $batch['beneficiaryType'];
		$party = (int) $batch['beneficiary'];

		// Lock ordering: BATCH lease first, then the BENEFICIARY lease
		// (never the reverse) — deadlock-free by construction.
		$batchLeaseName = self::LEASE_BATCH_PREFIX . (int) $batchId;
		$batchLease     = $this->acquireLease( $batchLeaseName );
		if ( $batchLease['state'] === 'busy' ) {
			return CommercialResult::fail( SettlementVocabulary::ERR_LEASE_BUSY, 'batch_lease' );
		}
		if ( $batchLease['state'] !== 'held' ) {
			return CommercialResult::fail( SettlementVocabulary::ERR_LEASE_UNAVAILABLE, 'batch_lease' );
		}

		try {
			$beneficiaryName = $this->beneficiaryLeaseName( $type, $party );
			$benLease = $this->acquireLease( $beneficiaryName );
			if ( $benLease['state'] === 'busy' ) {
				return CommercialResult::fail( SettlementVocabulary::ERR_LEASE_BUSY, 'beneficiary_lease' );
			}
			if ( $benLease['state'] !== 'held' ) {
				return CommercialResult::fail( SettlementVocabulary::ERR_LEASE_UNAVAILABLE, 'beneficiary_lease' );
			}

			try {
				$batch = $this->gateway->readBatch( $batchId );
				if ( $batch === null || (string) $batch['status'] !== SettlementVocabulary::BATCH_CALCULATED ) {
					return CommercialResult::fail( SettlementVocabulary::ERR_INVALID_TRANSITION, 'batch' );
				}

				$currency     = (string) $batch['currency'];
				$availability = $this->availableForBeneficiary( $type, $party, $currency, (int) $batchId );
				if ( $availability === null ) {
					return CommercialResult::fail( SettlementVocabulary::ERR_DURABLE_UNAVAILABLE, 'balance' );
				}

				// Re-verify every allocation amount and the batch total
				// against the still-available payable.
				$allocs = $this->batchAllocations( $batchId, [ SettlementVocabulary::ALLOC_CALCULATED ] );
				$total  = '0';
				foreach ( $allocs as $alloc ) {
					$minor = FinancialCurrencies::amountMinorUnits( $currency, (string) $alloc['amount'] );
					if ( $minor === null ) {
						return CommercialResult::fail( SettlementVocabulary::ERR_AMOUNT_UNPOSTABLE, (string) $alloc['id'] );
					}
					$total = FinancialCurrencies::addIntegerStrings( $total, $minor );
				}
				if ( self::compareMinor( $total, $availability['availableMinor'], $currency ) > 0 ) {
					return CommercialResult::fail( SettlementVocabulary::ERR_INSUFFICIENT_AVAILABLE, $availability['balance'] );
				}

				foreach ( $allocs as $alloc ) {
					$this->gateway->updateAllocationMeta( (int) $alloc['id'], [
						CommercialGateway::ALLOC_META_STATE => SettlementVocabulary::ALLOC_RESERVED,
					] );
					$this->appendSettlementEntry( (int) $alloc['obligation'], SettlementVocabulary::MEMBER_STATE, (int) $batchId, SettlementVocabulary::BATCH_RESERVED, (string) $alloc['amount'], $actorId );
				}

				$this->transitionBatch( $batch, SettlementVocabulary::BATCH_RESERVED, $actorId, 'batch_reserved' );
				$this->publish( SettlementVocabulary::EVENT_BATCH_RESERVED, [
					'batch'       => (int) $batchId,
					'beneficiary' => $party,
					'reserved'    => self::minorToCanonical( $total, $currency ),
				] );

				return CommercialResult::ok( [
					'batch'    => (int) $batchId,
					'action'   => 'reserved',
					'reserved' => self::minorToCanonical( $total, $currency ),
				] );
			} finally {
				$this->releaseLease( $benLease['db'], $beneficiaryName );
			}
		} finally {
			$this->releaseLease( $batchLease['db'], $batchLeaseName );
		}
	}

	/**
	 * Finalize a reserved batch to the P7.3 TERMINAL state
	 * `ready_for_approval` — prepared for the P7.4 approval/payment
	 * boundary. The Ledger↔reservation consistency invariant runs once
	 * more; a violation fails the batch and RELEASES the reservations.
	 *
	 * @param int $batchId
	 * @param int $actorId
	 * @return CommercialResult
	 */
	public function finalizeBatch( $batchId, $actorId ) {
		if ( ! $this->requireAdmin( $actorId ) ) {
			return CommercialResult::fail( SettlementVocabulary::ERR_FORBIDDEN, 'actor' );
		}

		$batch = $this->gateway->readBatch( $batchId );
		if ( $batch === null ) {
			return CommercialResult::fail( SettlementVocabulary::ERR_UNKNOWN_BATCH, 'batch' );
		}
		if ( (string) $batch['status'] === SettlementVocabulary::BATCH_READY ) {
			return CommercialResult::ok( [ 'batch' => (int) $batchId, 'action' => 'already_ready' ] );
		}
		if ( (string) $batch['status'] !== SettlementVocabulary::BATCH_RESERVED ) {
			return CommercialResult::fail( SettlementVocabulary::ERR_INVALID_TRANSITION, $batch['status'] );
		}

		$batchLeaseName = self::LEASE_BATCH_PREFIX . (int) $batchId;
		$batchLease     = $this->acquireLease( $batchLeaseName );
		if ( $batchLease['state'] === 'busy' ) {
			return CommercialResult::fail( SettlementVocabulary::ERR_LEASE_BUSY, 'batch_lease' );
		}
		if ( $batchLease['state'] !== 'held' ) {
			return CommercialResult::fail( SettlementVocabulary::ERR_LEASE_UNAVAILABLE, 'batch_lease' );
		}

		try {
			$beneficiaryName = $this->beneficiaryLeaseName( (string) $batch['beneficiaryType'], (int) $batch['beneficiary'] );
			$benLease = $this->acquireLease( $beneficiaryName );
			if ( $benLease['state'] === 'busy' ) {
				return CommercialResult::fail( SettlementVocabulary::ERR_LEASE_BUSY, 'beneficiary_lease' );
			}
			if ( $benLease['state'] !== 'held' ) {
				return CommercialResult::fail( SettlementVocabulary::ERR_LEASE_UNAVAILABLE, 'beneficiary_lease' );
			}

			try {
				$batch = $this->gateway->readBatch( $batchId );
				if ( $batch === null || (string) $batch['status'] !== SettlementVocabulary::BATCH_RESERVED ) {
					return CommercialResult::fail( SettlementVocabulary::ERR_INVALID_TRANSITION, 'batch' );
				}

				// LEDGER↔RESERVATION CONSISTENCY (read-only invariant):
				// this batch's reservations + every other active
				// allocation must still fit the durable payable.
				// Violation → failed + release (never a silent drift).
				$availability = $this->availableForBeneficiary(
					(string) $batch['beneficiaryType'],
					(int) $batch['beneficiary'],
					(string) $batch['currency'],
					(int) $batchId
				);
				if ( $availability === null ) {
					return CommercialResult::fail( SettlementVocabulary::ERR_DURABLE_UNAVAILABLE, 'balance' );
				}

				$allocs   = $this->batchAllocations( $batchId, [ SettlementVocabulary::ALLOC_RESERVED ] );
				$total    = '0';
				$currency = (string) $batch['currency'];
				foreach ( $allocs as $alloc ) {
					$minor = FinancialCurrencies::amountMinorUnits( $currency, (string) $alloc['amount'] );
					if ( $minor === null ) {
						return CommercialResult::fail( SettlementVocabulary::ERR_AMOUNT_UNPOSTABLE, (string) $alloc['id'] );
					}
					$total = FinancialCurrencies::addIntegerStrings( $total, $minor );
				}

				if ( self::compareMinor( $total, $availability['availableMinor'], $currency ) > 0 ) {
					$this->failBatch( $this->gateway->readBatch( $batchId ), $actorId, 'ledger_reservation_inconsistent' );
					$this->publish( SettlementVocabulary::EVENT_BATCH_FAILED, [
						'batch'       => (int) $batchId,
						'beneficiary' => (int) $batch['beneficiary'],
					] );

					return CommercialResult::fail( SettlementVocabulary::ERR_INSUFFICIENT_AVAILABLE, $availability['balance'] );
				}

				foreach ( $allocs as $alloc ) {
					$this->gateway->updateAllocationMeta( (int) $alloc['id'], [
						CommercialGateway::ALLOC_META_STATE => SettlementVocabulary::ALLOC_READY,
					] );
					$this->appendSettlementEntry( (int) $alloc['obligation'], SettlementVocabulary::MEMBER_SETTLED, (int) $batchId, SettlementVocabulary::BATCH_READY, (string) $alloc['amount'], $actorId );
				}

				$this->transitionBatch( $batch, SettlementVocabulary::BATCH_READY, $actorId, 'batch_ready_for_approval' );
				$this->publish( SettlementVocabulary::EVENT_BATCH_READY, [
					'batch'       => (int) $batchId,
					'beneficiary' => (int) $batch['beneficiary'],
					'ready'       => self::minorToCanonical( $total, $currency ),
				] );

				return CommercialResult::ok( [
					'batch'  => (int) $batchId,
					'action' => 'ready_for_approval',
					'ready'  => self::minorToCanonical( $total, $currency ),
				] );
			} finally {
				$this->releaseLease( $benLease['db'], $beneficiaryName );
			}
		} finally {
			$this->releaseLease( $batchLease['db'], $batchLeaseName );
		}
	}

	/**
	 * Cancel a batch (any active non-terminal state). Reservations are
	 * RELEASED and memberships closed. A `ready_for_approval` batch is
	 * terminal in P7.3 — cancel requires the Phase 7.4 owner surface.
	 *
	 * @param int $batchId
	 * @param int $actorId
	 * @return CommercialResult
	 */
	public function cancelBatch( $batchId, $actorId ) {
		if ( ! $this->requireAdmin( $actorId ) ) {
			return CommercialResult::fail( SettlementVocabulary::ERR_FORBIDDEN, 'actor' );
		}

		$batch = $this->gateway->readBatch( $batchId );
		if ( $batch === null ) {
			return CommercialResult::fail( SettlementVocabulary::ERR_UNKNOWN_BATCH, 'batch' );
		}
		if ( (string) $batch['status'] === SettlementVocabulary::BATCH_READY ) {
			return CommercialResult::fail( SettlementVocabulary::ERR_TERMINAL_STATE, SettlementVocabulary::BATCH_READY );
		}
		if ( (string) $batch['status'] === SettlementVocabulary::BATCH_CANCELLED ) {
			return CommercialResult::ok( [ 'batch' => (int) $batchId, 'action' => 'already_cancelled' ] );
		}
		if ( ! SettlementVocabulary::canTransition( (string) $batch['status'], SettlementVocabulary::BATCH_CANCELLED ) ) {
			return CommercialResult::fail( SettlementVocabulary::ERR_INVALID_TRANSITION, $batch['status'] );
		}

		$batchLeaseName = self::LEASE_BATCH_PREFIX . (int) $batchId;
		$batchLease     = $this->acquireLease( $batchLeaseName );
		if ( $batchLease['state'] === 'busy' ) {
			return CommercialResult::fail( SettlementVocabulary::ERR_LEASE_BUSY, 'batch_lease' );
		}
		if ( $batchLease['state'] !== 'held' ) {
			return CommercialResult::fail( SettlementVocabulary::ERR_LEASE_UNAVAILABLE, 'batch_lease' );
		}

		try {
			$batch = $this->gateway->readBatch( $batchId );
			if ( $batch === null || (string) $batch['status'] === SettlementVocabulary::BATCH_CANCELLED ) {
				return CommercialResult::ok( [ 'batch' => (int) $batchId, 'action' => 'already_cancelled' ] );
			}
			if ( (string) $batch['status'] === SettlementVocabulary::BATCH_READY ) {
				return CommercialResult::fail( SettlementVocabulary::ERR_TERMINAL_STATE, SettlementVocabulary::BATCH_READY );
			}

			// Release every allocation that still holds a reservation and
			// close every still-bound membership. Obligations that held
			// allocations get their left entry from the release itself —
			// the cancel loop closes only the allocation-less members
			// (draft stage), never a duplicate left entry.
			$released     = $this->releaseBatchAllocations( $batchId, $actorId, SettlementVocabulary::ALLOC_RELEASED );
			$withAlloc    = [];
			foreach ( $this->gateway->listAllocationIds( [ 'batch' => $batchId ] ) as $allocId ) {
				$alloc = $this->gateway->readAllocation( $allocId );
				if ( $alloc !== null ) {
					$withAlloc[ (int) $alloc['obligation'] ] = true;
				}
			}
			foreach ( $batch['members'] as $obligationId ) {
				if ( isset( $withAlloc[ (int) $obligationId ] ) ) {
					continue;
				}
				$binding = $this->bindingFor( (int) $obligationId, (int) $batchId );
				if ( $binding !== null ) {
					$this->appendSettlementEntry( (int) $obligationId, SettlementVocabulary::MEMBER_LEFT, (int) $batchId, SettlementVocabulary::BATCH_CANCELLED, '0', $actorId );
				}
			}

			$this->transitionBatch( $this->gateway->readBatch( $batchId ), SettlementVocabulary::BATCH_CANCELLED, $actorId, 'batch_cancelled' );
			$this->publish( SettlementVocabulary::EVENT_BATCH_CANCELLED, [
				'batch'       => (int) $batchId,
				'beneficiary' => (int) $batch['beneficiary'],
				'released'    => $released,
			] );

			return CommercialResult::ok( [
				'batch'    => (int) $batchId,
				'action'   => 'cancelled',
				'released' => $released,
			] );
		} finally {
			$this->releaseLease( $batchLease['db'], $batchLeaseName );
		}
	}

	/**
	 * Retry a failed batch: back to `draft` for a FULL re-derivation
	 * (fresh eligibility, fresh allocations — never stale amounts).
	 * Roster members that re-evaluate eligible re-join under their
	 * per-obligation leases; the rest stay out (history preserved).
	 *
	 * @param int $batchId
	 * @param int $actorId
	 * @return CommercialResult
	 */
	public function retryBatch( $batchId, $actorId ) {
		if ( ! $this->requireAdmin( $actorId ) ) {
			return CommercialResult::fail( SettlementVocabulary::ERR_FORBIDDEN, 'actor' );
		}

		$batch = $this->gateway->readBatch( $batchId );
		if ( $batch === null ) {
			return CommercialResult::fail( SettlementVocabulary::ERR_UNKNOWN_BATCH, 'batch' );
		}
		if ( (string) $batch['status'] !== SettlementVocabulary::BATCH_FAILED ) {
			return CommercialResult::fail( SettlementVocabulary::ERR_INVALID_TRANSITION, $batch['status'] );
		}

		$batchLeaseName = self::LEASE_BATCH_PREFIX . (int) $batchId;
		$batchLease     = $this->acquireLease( $batchLeaseName );
		if ( $batchLease['state'] === 'busy' ) {
			return CommercialResult::fail( SettlementVocabulary::ERR_LEASE_BUSY, 'batch_lease' );
		}
		if ( $batchLease['state'] !== 'held' ) {
			return CommercialResult::fail( SettlementVocabulary::ERR_LEASE_UNAVAILABLE, 'batch_lease' );
		}

		try {
			$batch = $this->gateway->readBatch( $batchId );
			if ( $batch === null || (string) $batch['status'] !== SettlementVocabulary::BATCH_FAILED ) {
				return CommercialResult::fail( SettlementVocabulary::ERR_INVALID_TRANSITION, 'batch' );
			}

			// Re-open the released allocations to the calculated-state
			// pool so the fresh calculation can reuse their keys.
			$this->releaseBatchAllocations( $batchId, $actorId, SettlementVocabulary::ALLOC_CALCULATED, true );
			$this->transitionBatch( $batch, SettlementVocabulary::BATCH_DRAFT, $actorId, 'batch_retry' );

			// Re-join the roster under fresh eligibility.
			$joined = $this->joinMembers(
				$batchId,
				array_map( 'intval', $batch['members'] ),
				(string) $batch['beneficiaryType'],
				(int) $batch['beneficiary'],
				(string) $batch['currency'],
				$actorId
			);

			return CommercialResult::ok( [
				'batch'    => (int) $batchId,
				'action'   => 'retry_draft',
				'joined'   => $joined['joined'],
				'excluded' => $joined['excluded'],
			] );
		} finally {
			$this->releaseLease( $batchLease['db'], $batchLeaseName );
		}
	}

	/* ==================================================================
	 * P7.4 — Approval, Payment & Reconciliation
	 * ================================================================== */

	/**
	 * The payment adapter boundary (REST callback permission gate uses
	 * this; null = unwired and everything payment-related fails closed).
	 *
	 * @return PaymentAdapterInterface|null
	 */
	public function paymentAdapter() {
		return $this->paymentAdapter;
	}

	/**
	 * MANAGERIAL APPROVAL of ONE `ready_for_approval` batch.
	 *
	 * Only the exact P7.3 handoff state enters approval; the batch's
	 * ledger↔reservation consistency is re-verified under the leases
	 * (drift → failed + release, the established finalize path); the
	 * approver identity, timestamp, decision and note are recorded
	 * durably ONCE (during the approving transition — a duplicate
	 * approval is a typed replay, never a second record). Allocations
	 * stay `ready_for_approval` (they are the payment obligation set).
	 *
	 * @param int    $batchId
	 * @param int    $actorId
	 * @param string $note Durable approval note (optional, ≤190 chars).
	 * @return CommercialResult
	 */
	public function approveBatch( $batchId, $actorId, $note = '' ) {
		if ( ! $this->requireAdmin( $actorId ) ) {
			return CommercialResult::fail( SettlementVocabulary::ERR_FORBIDDEN, 'actor' );
		}
		$note = trim( (string) $note );
		if ( strlen( $note ) > 190 ) {
			return CommercialResult::fail( SettlementVocabulary::ERR_INVALID_NOTE, 'note' );
		}

		$batch = $this->gateway->readBatch( $batchId );
		if ( $batch === null ) {
			return CommercialResult::fail( SettlementVocabulary::ERR_UNKNOWN_BATCH, 'batch' );
		}
		if ( (string) $batch['status'] === SettlementVocabulary::BATCH_APPROVED ) {
			// Idempotent replay: the approval is durable; never a second one.
			return CommercialResult::ok( [ 'batch' => (int) $batchId, 'action' => 'already_approved' ] );
		}
		if ( (string) $batch['status'] !== SettlementVocabulary::BATCH_READY ) {
			return CommercialResult::fail( SettlementVocabulary::ERR_INVALID_TRANSITION, $batch['status'] );
		}

		$batchLeaseName = self::LEASE_BATCH_PREFIX . (int) $batchId;
		$batchLease     = $this->acquireLease( $batchLeaseName );
		if ( $batchLease['state'] === 'busy' ) {
			return CommercialResult::fail( SettlementVocabulary::ERR_LEASE_BUSY, 'batch_lease' );
		}
		if ( $batchLease['state'] !== 'held' ) {
			return CommercialResult::fail( SettlementVocabulary::ERR_LEASE_UNAVAILABLE, 'batch_lease' );
		}

		try {
			$beneficiaryName = $this->beneficiaryLeaseName( (string) $batch['beneficiaryType'], (int) $batch['beneficiary'] );
			$benLease = $this->acquireLease( $beneficiaryName );
			if ( $benLease['state'] === 'busy' ) {
				return CommercialResult::fail( SettlementVocabulary::ERR_LEASE_BUSY, 'beneficiary_lease' );
			}
			if ( $benLease['state'] !== 'held' ) {
				return CommercialResult::fail( SettlementVocabulary::ERR_LEASE_UNAVAILABLE, 'beneficiary_lease' );
			}

			try {
				$batch = $this->gateway->readBatch( $batchId );
				if ( $batch === null || (string) $batch['status'] !== SettlementVocabulary::BATCH_READY ) {
					return CommercialResult::fail( SettlementVocabulary::ERR_INVALID_TRANSITION, 'batch' );
				}

				$inconsistent = $this->batchConsistencyViolation( $batch, $actorId );
				if ( $inconsistent !== null ) {
					return $inconsistent;
				}

				// The durable approval decision record — written exactly
				// once, during the approving transition.
				$now       = (int) $this->gateway->currentTime();
				$approval  = [
					'decision' => 'approved',
					'by'       => (int) $actorId,
					'at'       => $now,
					'note'     => $note,
					'seq'      => count( is_array( $batch['history'] ) ? $batch['history'] : [] ) + 1,
				];
				$this->gateway->updateBatchMeta( (int) $batchId, [
					CommercialGateway::BATCH_META_APPROVAL => $approval,
				] );

				$allocs = $this->batchAllocations( (int) $batchId, [ SettlementVocabulary::ALLOC_READY ] );
				foreach ( $allocs as $alloc ) {
					$this->appendSettlementEntry( (int) $alloc['obligation'], SettlementVocabulary::MEMBER_STATE, (int) $batchId, SettlementVocabulary::BATCH_APPROVED, (string) $alloc['amount'], $actorId );
				}

				$this->transitionBatch( $batch, SettlementVocabulary::BATCH_APPROVED, $actorId, $note !== '' ? 'approved:' . $note : 'approved' );
				$this->publish( SettlementVocabulary::EVENT_BATCH_APPROVED, [
					'batch'       => (int) $batchId,
					'beneficiary' => (int) $batch['beneficiary'],
					'approver'    => (int) $actorId,
				] );

				return CommercialResult::ok( [
					'batch'    => (int) $batchId,
					'action'   => 'approved',
					'approved' => self::minorToCanonical( $this->batchReadyTotalMinor( $batch ), (string) $batch['currency'] ),
				] );
			} finally {
				$this->releaseLease( $benLease['db'], $beneficiaryName );
			}
		} finally {
			$this->releaseLease( $batchLease['db'], $batchLeaseName );
		}
	}

	/**
	 * REJECTION of ONE `ready_for_approval` batch (admin-only; a
	 * durable reason is REQUIRED). Releases the reservations through
	 * the established cancel path — the obligations become re-eligible
	 * for a NEW batch (the existing rules' correction path; no
	 * invented re-submission mechanism).
	 *
	 * @param int    $batchId
	 * @param int    $actorId
	 * @param string $reason
	 * @return CommercialResult
	 */
	public function rejectBatch( $batchId, $actorId, $reason ) {
		if ( ! $this->requireAdmin( $actorId ) ) {
			return CommercialResult::fail( SettlementVocabulary::ERR_FORBIDDEN, 'actor' );
		}
		$reason = trim( (string) $reason );
		if ( $reason === '' || strlen( $reason ) > 190 ) {
			return CommercialResult::fail( SettlementVocabulary::ERR_INVALID_REASON, 'reason' );
		}

		$batch = $this->gateway->readBatch( $batchId );
		if ( $batch === null ) {
			return CommercialResult::fail( SettlementVocabulary::ERR_UNKNOWN_BATCH, 'batch' );
		}
		if ( (string) $batch['status'] !== SettlementVocabulary::BATCH_READY ) {
			return CommercialResult::fail( SettlementVocabulary::ERR_INVALID_TRANSITION, $batch['status'] );
		}

		$batchLeaseName = self::LEASE_BATCH_PREFIX . (int) $batchId;
		$batchLease     = $this->acquireLease( $batchLeaseName );
		if ( $batchLease['state'] === 'busy' ) {
			return CommercialResult::fail( SettlementVocabulary::ERR_LEASE_BUSY, 'batch_lease' );
		}
		if ( $batchLease['state'] !== 'held' ) {
			return CommercialResult::fail( SettlementVocabulary::ERR_LEASE_UNAVAILABLE, 'batch_lease' );
		}

		try {
			$batch = $this->gateway->readBatch( $batchId );
			if ( $batch === null || (string) $batch['status'] !== SettlementVocabulary::BATCH_READY ) {
				return CommercialResult::fail( SettlementVocabulary::ERR_INVALID_TRANSITION, 'batch' );
			}

			$released = $this->releaseBatchAllocations( (int) $batchId, $actorId, SettlementVocabulary::ALLOC_RELEASED );
			$this->gateway->updateBatchMeta( (int) $batchId, [
				CommercialGateway::BATCH_META_REJECTION => [
					'decision' => 'rejected',
					'by'       => (int) $actorId,
					'at'       => (int) $this->gateway->currentTime(),
					'reason'   => $reason,
				],
			] );
			$this->transitionBatch( $batch, SettlementVocabulary::BATCH_CANCELLED, $actorId, 'rejected:' . $reason );
			$this->publish( SettlementVocabulary::EVENT_BATCH_REJECTED, [
				'batch'       => (int) $batchId,
				'beneficiary' => (int) $batch['beneficiary'],
				'released'    => $released,
			] );

			return CommercialResult::ok( [
				'batch'    => (int) $batchId,
				'action'   => 'rejected',
				'released' => $released,
			] );
		} finally {
			$this->releaseLease( $batchLease['db'], $batchLeaseName );
		}
	}

	/**
	 * PAYMENT DISPATCH for ONE durably approved batch.
	 *
	 * Runs under the PAYMENT lease first (payment → batch →
	 * beneficiary, deadlock-free order), persists the intent BEFORE the
	 * adapter call, and maps the adapter's TYPED outcome:
	 *
	 *   confirmed_success  → payout posting (engine, same key) +
	 *                        allocations → paid + batch → paid;
	 *   confirmed_failure  → batch → payment_failed (reservations
	 *                        PRESERVED; funds did not move; bounded
	 *                        retry re-arms);
	 *   pending/transport  → batch → payment_pending (never a second
	 *                        payment, never a reservation release).
	 *
	 * A record already holding a provider reference is STATUS-INQUIRED
	 * first (crash recovery); a re-initiate with the SAME idempotency
	 * key is only issued when no reference exists (provider-dedupe
	 * contract).
	 *
	 * @param int $batchId
	 * @param int $actorId
	 * @return CommercialResult
	 */
	public function dispatchPayment( $batchId, $actorId ) {
		if ( ! $this->requireAdmin( $actorId ) ) {
			return CommercialResult::fail( SettlementVocabulary::ERR_FORBIDDEN, 'actor' );
		}
		if ( $this->paymentAdapter === null ) {
			return CommercialResult::fail( SettlementVocabulary::ERR_PAYMENT_ADAPTER_UNAVAILABLE, 'adapter' );
		}

		$batch = $this->gateway->readBatch( $batchId );
		if ( $batch === null ) {
			return CommercialResult::fail( SettlementVocabulary::ERR_UNKNOWN_BATCH, 'batch' );
		}
		$status = (string) $batch['status'];
		if ( $status !== SettlementVocabulary::BATCH_APPROVED ) {
			// Idempotent replay of an ALREADY-RESOLVED payment: a paid
			// batch re-dispatch is a typed no-op (never a second payment).
			if ( $status === SettlementVocabulary::BATCH_PAID ) {
				$paidPayment = $this->gateway->readPaymentByKey( $this->paymentKey( (int) $batchId ) );
				if ( $paidPayment !== null && (string) $paidPayment['state'] === SettlementVocabulary::PAY_CONFIRMED_SUCCESS ) {
					return CommercialResult::ok( [ 'batch' => (int) $batchId, 'action' => 'already_paid', 'effect' => 'none' ] );
				}

				return CommercialResult::fail( SettlementVocabulary::ERR_INVALID_TRANSITION, $status );
			}

			// Crash-mid-dispatch recovery: a batch left PAYING with a
			// DISPATCHABLE payment record re-enters the dispatch
			// protocol. A provider reference present means inquiry
			// FIRST (inside the shared protocol); an empty reference
			// means a re-issue under the SAME key (the provider dedupe
			// contract makes that safe). Anything else is refused.
			if ( $status !== SettlementVocabulary::BATCH_PAYING ) {
				return CommercialResult::fail( SettlementVocabulary::ERR_INVALID_TRANSITION, $status );
			}
			$crashPayment = $this->gateway->readPaymentByKey( $this->paymentKey( (int) $batchId ) );
			if ( $crashPayment === null
				|| ! in_array( (string) $crashPayment['state'], SettlementVocabulary::dispatchablePaymentStates(), true ) ) {
				return CommercialResult::fail( SettlementVocabulary::ERR_INVALID_TRANSITION, $status );
			}
		}

		return $this->dispatchPaymentInternal( $batch, $actorId, 'dispatch' );
	}

	/**
	 * BOUNDED SAFE RETRY: re-arms a CONFIRMED-FAILURE payment (the only
	 * safely-retryable outcome), under the SAME idempotency identity,
	 * bounded by MAX_PAYMENT_ATTEMPTS, non-concurrent (payment lease).
	 * An unknown outcome is NEVER retried — inquiry/reconciliation is
	 * the required recovery path there.
	 *
	 * @param int $batchId
	 * @param int $actorId
	 * @return CommercialResult
	 */
	public function retryPayment( $batchId, $actorId ) {
		if ( ! $this->requireAdmin( $actorId ) ) {
			return CommercialResult::fail( SettlementVocabulary::ERR_FORBIDDEN, 'actor' );
		}
		if ( $this->paymentAdapter === null ) {
			return CommercialResult::fail( SettlementVocabulary::ERR_PAYMENT_ADAPTER_UNAVAILABLE, 'adapter' );
		}

		$batch = $this->gateway->readBatch( $batchId );
		if ( $batch === null ) {
			return CommercialResult::fail( SettlementVocabulary::ERR_UNKNOWN_BATCH, 'batch' );
		}
		if ( (string) $batch['status'] !== SettlementVocabulary::BATCH_PAY_FAILED ) {
			return CommercialResult::fail( SettlementVocabulary::ERR_INVALID_TRANSITION, $batch['status'] );
		}

		// Re-arm UNDER the payment lease (lock order: payment → batch;
		// the re-arm writes are the only mutations before the shared
		// dispatch protocol re-validates everything under its own
		// leases). The SAME idempotency key is reused — same logical
		// payment, ever.
		$payLeaseName = $this->paymentLeaseName( (int) $batchId );
		$payLease     = $this->acquireLease( $payLeaseName );
		if ( $payLease['state'] === 'busy' ) {
			return CommercialResult::fail( SettlementVocabulary::ERR_LEASE_BUSY, 'payment_lease' );
		}
		if ( $payLease['state'] !== 'held' ) {
			return CommercialResult::fail( SettlementVocabulary::ERR_LEASE_UNAVAILABLE, 'payment_lease' );
		}

		try {
			$payment = $this->gateway->readPaymentByKey( $this->paymentKey( (int) $batchId ) );
			if ( $payment === null ) {
				return CommercialResult::fail( SettlementVocabulary::ERR_UNKNOWN_PAYMENT, 'payment' );
			}
			if ( (string) $payment['state'] !== SettlementVocabulary::PAY_CONFIRMED_FAILURE
				&& (string) $payment['state'] !== SettlementVocabulary::PAY_RETRY_ELIGIBLE ) {
				return CommercialResult::fail( SettlementVocabulary::ERR_INVALID_TRANSITION, $payment['state'] );
			}
			if ( (int) $payment['attempts'] >= SettlementVocabulary::MAX_PAYMENT_ATTEMPTS ) {
				return CommercialResult::fail( SettlementVocabulary::ERR_RETRY_EXHAUSTED, (string) $payment['attempts'] );
			}

			$batchLeaseName = self::LEASE_BATCH_PREFIX . (int) $batchId;
			$batchLease     = $this->acquireLease( $batchLeaseName );
			if ( $batchLease['state'] === 'busy' ) {
				return CommercialResult::fail( SettlementVocabulary::ERR_LEASE_BUSY, 'batch_lease' );
			}
			if ( $batchLease['state'] !== 'held' ) {
				return CommercialResult::fail( SettlementVocabulary::ERR_LEASE_UNAVAILABLE, 'batch_lease' );
			}

			try {
				$batch   = $this->gateway->readBatch( $batchId );
				$payment = $this->gateway->readPaymentByKey( $this->paymentKey( (int) $batchId ) );
				if ( $batch === null || $payment === null
					|| (string) $batch['status'] !== SettlementVocabulary::BATCH_PAY_FAILED ) {
					return CommercialResult::fail( SettlementVocabulary::ERR_INVALID_TRANSITION, 'batch' );
				}

				$rearm = $this->transitionBatchLeased(
					$batch,
					SettlementVocabulary::BATCH_APPROVED,
					$actorId,
					'payment_retry_rearm:attempt_' . ( (int) $payment['attempts'] + 1 )
				);
				if ( $rearm !== null ) {
					return $rearm;
				}
				$this->gateway->updatePaymentMeta( (int) $payment['id'], [
					CommercialGateway::PAY_META_STATE    => SettlementVocabulary::PAY_AWAITING_DISPATCH,
					CommercialGateway::PAY_META_ATTEMPTS => (int) $payment['attempts'] + 1,
				] );
				$this->appendPaymentHistory( $payment['id'], [
					'action'  => 'retry_rearmed',
					'at'      => (int) $this->gateway->currentTime(),
					'actor'   => (int) $actorId,
					'attempt' => (int) $payment['attempts'] + 1,
				] );
			} finally {
				$this->releaseLease( $batchLease['db'], $batchLeaseName );
			}
		} finally {
			$this->releaseLease( $payLease['db'], $payLeaseName );
		}

		$batch = $this->gateway->readBatch( $batchId );

		return $this->dispatchPaymentInternal( $batch, $actorId, 'retry' );
	}

	/**
	 * STATUS INQUIRY of ONE dispatched payment (admin-only; the safe
	 * recovery path for pending/unknown outcomes BEFORE any retry).
	 *
	 * @param int $batchId
	 * @param int $actorId
	 * @return CommercialResult
	 */
	public function inquirePayment( $batchId, $actorId ) {
		if ( ! $this->requireAdmin( $actorId ) ) {
			return CommercialResult::fail( SettlementVocabulary::ERR_FORBIDDEN, 'actor' );
		}
		if ( $this->paymentAdapter === null ) {
			return CommercialResult::fail( SettlementVocabulary::ERR_PAYMENT_ADAPTER_UNAVAILABLE, 'adapter' );
		}

		$batch = $this->gateway->readBatch( $batchId );
		if ( $batch === null ) {
			return CommercialResult::fail( SettlementVocabulary::ERR_UNKNOWN_BATCH, 'batch' );
		}

		$payment = $this->gateway->readPaymentByKey( $this->paymentKey( (int) $batchId ) );
		if ( $payment === null ) {
			return CommercialResult::fail( SettlementVocabulary::ERR_UNKNOWN_PAYMENT, 'payment' );
		}
		if ( (string) $payment['providerRef'] === '' ) {
			// Never dispatched: nothing to inquire about.
			return CommercialResult::fail( SettlementVocabulary::ERR_UNKNOWN_PAYMENT, 'no_provider_reference' );
		}
		if ( (string) $payment['state'] === SettlementVocabulary::PAY_CONFIRMED_SUCCESS
			|| (string) $payment['state'] === SettlementVocabulary::PAY_CONFIRMED_FAILURE
			|| (string) $payment['state'] === SettlementVocabulary::PAY_RETRY_ELIGIBLE ) {
			// Terminal outcome already known — inquiry is a no-op read.
			return CommercialResult::ok( [ 'batch' => (int) $batchId, 'action' => 'already_resolved', 'state' => (string) $payment['state'] ] );
		}

		$leaseName = $this->paymentLeaseName( (int) $batchId );
		$lease     = $this->acquireLease( $leaseName );
		if ( $lease['state'] === 'busy' ) {
			return CommercialResult::fail( SettlementVocabulary::ERR_LEASE_BUSY, 'payment_lease' );
		}
		if ( $lease['state'] !== 'held' ) {
			return CommercialResult::fail( SettlementVocabulary::ERR_LEASE_UNAVAILABLE, 'payment_lease' );
		}

		try {
			$payment = $this->gateway->readPaymentByKey( $this->paymentKey( (int) $batchId ) );
			if ( $payment === null ) {
				return CommercialResult::fail( SettlementVocabulary::ERR_UNKNOWN_PAYMENT, 'payment' );
			}

			$batchLeaseName = self::LEASE_BATCH_PREFIX . (int) $batchId;
			$batchLease     = $this->acquireLease( $batchLeaseName );
			if ( $batchLease['state'] === 'busy' ) {
				return CommercialResult::fail( SettlementVocabulary::ERR_LEASE_BUSY, 'batch_lease' );
			}
			if ( $batchLease['state'] !== 'held' ) {
				return CommercialResult::fail( SettlementVocabulary::ERR_LEASE_UNAVAILABLE, 'batch_lease' );
			}

			try {
				$payment = $this->gateway->readPaymentByKey( $this->paymentKey( (int) $batchId ) );

				$result = $this->paymentAdapter->queryStatus( (string) $payment['providerRef'] );
				$this->appendPaymentHistory( $payment['id'], [
					'action'  => 'status_inquiry',
					'at'      => (int) $this->gateway->currentTime(),
					'actor'   => (int) $actorId,
					'outcome' => (string) $result->outcome(),
					'evidence' => $result->evidence(),
				] );

				if ( (string) $result->outcome() === PaymentAdapterInterface::OUTCOME_SUCCESS ) {
					return $this->finalizePaymentSuccess( $payment, $result->providerReference() !== '' ? $result->providerReference() : (string) $payment['providerRef'], $result->evidence() );
				}
				if ( (string) $result->outcome() === PaymentAdapterInterface::OUTCOME_FAILURE ) {
					return $this->confirmPaymentFailure( $payment, $result->evidence() );
				}

				// Pending/transport: stays unknown — typed, never guessed.
				if ( (string) $payment['state'] !== SettlementVocabulary::PAY_PENDING_UNKNOWN ) {
					$this->gateway->updatePaymentMeta( (int) $payment['id'], [
						CommercialGateway::PAY_META_STATE => SettlementVocabulary::PAY_PENDING_UNKNOWN,
						CommercialGateway::PAY_META_EVIDENCE => $result->evidence(),
					] );
				}
				$batch = $this->gateway->readBatch( $batchId );
				if ( $batch !== null && (string) $batch['status'] === SettlementVocabulary::BATCH_PAYING ) {
					$this->transitionBatch( $batch, SettlementVocabulary::BATCH_PENDING, $actorId, 'payment_inquiry_pending' );
				}

				return CommercialResult::ok( [
					'batch'  => (int) $batchId,
					'action' => 'pending_unknown',
					'state'  => SettlementVocabulary::PAY_PENDING_UNKNOWN,
				] );
			} finally {
				$this->releaseLease( $batchLease['db'], $batchLeaseName );
			}
		} finally {
			$this->releaseLease( $lease['db'], $leaseName );
		}
	}

	/**
	 * PROVIDER CALLBACK processing (authenticity verified; replay
	 * ledger durable). A duplicate/delayed/reordered/replayed callback
	 * appends a receipt and NEVER a financial effect. Fail-closed on
	 * unverified payloads, missing event/routing keys and unknown
	 * payments.
	 *
	 * @param array<string, mixed> $payload
	 * @return CommercialResult
	 */
	public function recordCallback( array $payload ) {
		if ( $this->paymentAdapter === null ) {
			return CommercialResult::fail( SettlementVocabulary::ERR_PAYMENT_ADAPTER_UNAVAILABLE, 'adapter' );
		}
		if ( ! $this->paymentAdapter->verifyCallback( $payload ) ) {
			return CommercialResult::fail( SettlementVocabulary::ERR_CALLBACK_UNVERIFIED, 'signature' );
		}
		$eventId = $this->paymentAdapter->callbackReference( $payload );
		$payKey  = $this->paymentAdapter->callbackPaymentKey( $payload );
		if ( $eventId === '' || $payKey === '' ) {
			return CommercialResult::fail( SettlementVocabulary::ERR_CALLBACK_UNVERIFIED, 'missing_event_or_key' );
		}

		$payment = $this->gateway->readPaymentByKey( $payKey );
		if ( $payment === null ) {
			return CommercialResult::fail( SettlementVocabulary::ERR_CALLBACK_UNKNOWN, 'payment' );
		}

		$leaseName = $this->paymentLeaseName( (int) $payment['batch'] );
		$lease     = $this->acquireLease( $leaseName );
		if ( $lease['state'] === 'busy' ) {
			return CommercialResult::fail( SettlementVocabulary::ERR_LEASE_BUSY, 'payment_lease' );
		}
		if ( $lease['state'] !== 'held' ) {
			return CommercialResult::fail( SettlementVocabulary::ERR_LEASE_UNAVAILABLE, 'payment_lease' );
		}

		try {
			$payment = $this->gateway->readPaymentByKey( $payKey );
			if ( $payment === null ) {
				return CommercialResult::fail( SettlementVocabulary::ERR_CALLBACK_UNKNOWN, 'payment' );
			}

			$batchLeaseName = self::LEASE_BATCH_PREFIX . (int) $payment['batch'];
			$batchLease     = $this->acquireLease( $batchLeaseName );
			if ( $batchLease['state'] === 'busy' ) {
				return CommercialResult::fail( SettlementVocabulary::ERR_LEASE_BUSY, 'batch_lease' );
			}
			if ( $batchLease['state'] !== 'held' ) {
				return CommercialResult::fail( SettlementVocabulary::ERR_LEASE_UNAVAILABLE, 'batch_lease' );
			}

			try {
				$payment = $this->gateway->readPaymentByKey( $payKey );
				if ( $payment === null ) {
					return CommercialResult::fail( SettlementVocabulary::ERR_CALLBACK_UNKNOWN, 'payment' );
				}

				$seen = is_array( $payment['callbacks'] ) ? $payment['callbacks'] : [];
				$now  = (int) $this->gateway->currentTime();
				$outcome = $this->paymentAdapter->callbackOutcome( $payload );
				$evidence = $this->paymentAdapter->redact( $payload );

				if ( in_array( $eventId, array_column( $seen, 'event' ), true ) ) {
					// REPLAY: recorded, zero financial effect.
					$this->appendCallbackReceipt( $payment['id'], [
						'event'   => $eventId,
						'at'      => $now,
						'outcome' => $outcome,
						'duplicate' => true,
					] );

					return CommercialResult::ok( [
						'batch'  => (int) $payment['batch'],
						'action' => 'duplicate_callback',
						'effect' => 'none',
					] );
				}

				$this->appendCallbackReceipt( $payment['id'], [
					'event'   => $eventId,
					'at'      => $now,
					'outcome' => $outcome,
					'duplicate' => false,
				] );

				$batch = $this->gateway->readBatch( (int) $payment['batch'] );
				if ( $batch === null ) {
					return CommercialResult::fail( SettlementVocabulary::ERR_UNKNOWN_BATCH, 'batch' );
				}

				if ( $outcome === PaymentAdapterInterface::OUTCOME_SUCCESS ) {
					if ( (string) $payment['state'] === SettlementVocabulary::PAY_CONFIRMED_SUCCESS ) {
						// Late duplicate after success: receipt only.
						return CommercialResult::ok( [
							'batch'  => (int) $payment['batch'],
							'action' => 'already_paid',
							'effect' => 'none',
						] );
					}
					if ( (string) $payment['state'] === SettlementVocabulary::PAY_CONFIRMED_FAILURE
						|| (string) $payment['state'] === SettlementVocabulary::PAY_RETRY_ELIGIBLE ) {
						// CONTRADICTION: the provider now claims success
						// but the internal state is a confirmed failure
						// (or re-armed). NEVER self-repaired —
						// reconciliation evidence, no posting, no flip.
						$this->markReconciliationRequired( $payment, $batch, SettlementVocabulary::REC_UNRESOLVABLE, $evidence );

						return CommercialResult::fail( SettlementVocabulary::ERR_RECONCILIATION_REQUIRED, SettlementVocabulary::REC_UNRESOLVABLE );
					}

					return $this->finalizePaymentSuccess(
						$payment,
						isset( $payload['provider_ref'] ) && is_string( $payload['provider_ref'] ) && (string) $payload['provider_ref'] !== ''
							? (string) $payload['provider_ref'] : (string) $payment['providerRef'],
						$evidence
					);
				}

				if ( $outcome === PaymentAdapterInterface::OUTCOME_FAILURE ) {
					if ( (string) $payment['state'] === SettlementVocabulary::PAY_CONFIRMED_SUCCESS ) {
						// Provider failure vs internal success: NEVER
						// self-repaired — reconciliation evidence.
						$this->markReconciliationRequired( $payment, $batch, SettlementVocabulary::REC_PROVIDER_FAILURE_INTERNAL_SUCCESS, $evidence );

						return CommercialResult::fail( SettlementVocabulary::ERR_RECONCILIATION_REQUIRED, SettlementVocabulary::REC_PROVIDER_FAILURE_INTERNAL_SUCCESS );
					}

					return $this->confirmPaymentFailure( $payment, $evidence );
				}

				// Pending callback: receipt only, state untouched.
				return CommercialResult::ok( [
					'batch'  => (int) $payment['batch'],
					'action' => 'callback_pending',
					'effect' => 'none',
				] );
			} finally {
				$this->releaseLease( $batchLease['db'], $batchLeaseName );
			}
		} finally {
			$this->releaseLease( $lease['db'], $leaseName );
		}
	}

	/**
	 * FINANCIAL RECONCILIATION of ONE payment: internal state vs
	 * provider evidence vs the Journal. Typed, idempotent, append-only
	 * reports. ONLY the provider-success-not-reflected class (with a
	 * matching amount) is auto-resolved — through the standard success
	 * path, never through an invented compensating entry. Every unsafe
	 * class preserves evidence, marks `reconciliation_required` and
	 * prevents further payment activity.
	 *
	 * @param int $batchId
	 * @param int $actorId
	 * @return CommercialResult
	 */
	public function reconcilePayment( $batchId, $actorId ) {
		if ( ! $this->requireAdmin( $actorId ) ) {
			return CommercialResult::fail( SettlementVocabulary::ERR_FORBIDDEN, 'actor' );
		}
		if ( $this->paymentAdapter === null ) {
			return CommercialResult::fail( SettlementVocabulary::ERR_PAYMENT_ADAPTER_UNAVAILABLE, 'adapter' );
		}

		$batch = $this->gateway->readBatch( $batchId );
		if ( $batch === null ) {
			return CommercialResult::fail( SettlementVocabulary::ERR_UNKNOWN_BATCH, 'batch' );
		}

		$payment = $this->gateway->readPaymentByKey( $this->paymentKey( (int) $batchId ) );
		if ( $payment === null ) {
			return CommercialResult::fail( SettlementVocabulary::ERR_UNKNOWN_PAYMENT, 'payment' );
		}

		$leaseName = $this->paymentLeaseName( (int) $batchId );
		$lease     = $this->acquireLease( $leaseName );
		if ( $lease['state'] === 'busy' ) {
			return CommercialResult::fail( SettlementVocabulary::ERR_LEASE_BUSY, 'payment_lease' );
		}
		if ( $lease['state'] !== 'held' ) {
			return CommercialResult::fail( SettlementVocabulary::ERR_LEASE_UNAVAILABLE, 'payment_lease' );
		}

		try {
			$payment = $this->gateway->readPaymentByKey( $this->paymentKey( (int) $batchId ) );
			$batch   = $this->gateway->readBatch( $batchId );
			if ( $payment === null || $batch === null ) {
				return CommercialResult::fail( SettlementVocabulary::ERR_UNKNOWN_PAYMENT, 'payment' );
			}

			$state    = (string) $payment['state'];
			$ledgerOk = $this->verifyPayoutPosting( (int) $batchId, (int) $payment['beneficiary'], (string) $payment['currency'], (string) $payment['beneficiaryType'] );

			// Provider evidence (only when a reference exists).
			$providerOutcome = null;
			$providerEvidence = [];
			if ( (string) $payment['providerRef'] !== '' ) {
				$result = $this->paymentAdapter->queryStatus( (string) $payment['providerRef'] );
				$providerOutcome  = (string) $result->outcome();
				$providerEvidence = $result->evidence();
			}

			$class = $this->classifyReconciliation( $payment, $batch, $ledgerOk, $providerOutcome );
			$this->appendPaymentHistory( $payment['id'], [
				'action'   => 'reconciliation',
				'at'       => (int) $this->gateway->currentTime(),
				'actor'    => (int) $actorId,
				'class'    => $class,
				'evidence' => $providerEvidence,
			] );

			// THE ONE safe auto-resolution: the provider confirms
			// success, the Ledger has NOT posted, the internal state is
			// not success — resolve through the standard success path.
			if ( $class === SettlementVocabulary::REC_PROVIDER_SUCCESS_UNREFLECTED ) {
				$out = $this->finalizePaymentSuccess( $payment, (string) $payment['providerRef'], $providerEvidence );
				if ( $out->isSuccess() ) {
					$this->gateway->updatePaymentMeta( (int) $payment['id'], [
						CommercialGateway::PAY_META_RECONCILIATION => [
							'class'     => $class,
							'resolved'  => 'paid',
							'at'        => (int) $this->gateway->currentTime(),
						],
					] );
				}

				return $out;
			}

			if ( $class === SettlementVocabulary::REC_MATCHED ) {
				// Idempotent report; nothing to repair.
				$this->gateway->updatePaymentMeta( (int) $payment['id'], [
					CommercialGateway::PAY_META_RECONCILIATION => [
						'class'    => $class,
						'resolved' => 'none_needed',
						'at'       => (int) $this->gateway->currentTime(),
					],
				] );

				return CommercialResult::ok( [
					'batch'  => (int) $batchId,
					'action' => 'reconciled',
					'class'  => $class,
				] );
			}

			// Every unsafe class: evidence preserved, further payment
			// activity prevented, typed reason exposed. No repair.
			$this->markReconciliationRequired( $payment, $batch, $class, $providerEvidence );

			return CommercialResult::fail( SettlementVocabulary::ERR_RECONCILIATION_REQUIRED, $class );
		} finally {
			$this->releaseLease( $lease['db'], $leaseName );
		}
	}

	/**
	 * The durable payment record of ONE batch (read surface).
	 *
	 * @param int $batchId
	 * @return array<string, mixed>|null
	 */
	public function paymentDetail( $batchId ) {
		return $this->gateway->readPaymentByKey( $this->paymentKey( (int) $batchId ) );
	}

	/* ------------------------------------------------------------------
	 * P7.4 internals
	 * ----------------------------------------------------------------- */

	/**
	 * The stable idempotency key of ONE batch's logical payment.
	 *
	 * @param int $batchId
	 * @return string
	 */
	private function paymentKey( $batchId ) {
		return SettlementVocabulary::PAYMENT_KEY_PREFIX . (int) $batchId;
	}

	/**
	 * @param int $batchId
	 * @return string
	 */
	private function paymentLeaseName( $batchId ) {
		return self::LEASE_PAYMENT_PREFIX . (int) $batchId;
	}

	/**
	 * Σ minor units of the batch's ready allocations.
	 *
	 * @param array<string, mixed> $batch
	 * @return string Minor units (digit string).
	 */
	private function batchReadyTotalMinor( $batch ) {
		$total    = '0';
		$currency = (string) $batch['currency'];
		foreach ( $this->batchAllocations( (int) $batch['id'], [ SettlementVocabulary::ALLOC_READY ] ) as $alloc ) {
			$minor = FinancialCurrencies::amountMinorUnits( $currency, (string) $alloc['amount'] );
			if ( $minor === null ) {
				continue; // Callers fail closed on unpostable amounts.
			}
			$total = FinancialCurrencies::addIntegerStrings( $total, $minor );
		}

		return $total;
	}

	/**
	 * The batch's UNIFORM payer funding identity (P7.4 reconciliation):
	 * derived from every ready allocation's commission obligation — the
	 * same records the P7.2 registration funding was built from.
	 *
	 * P7.4 Representative funding model (owner-approved 2026-11-15):
	 * the PAYOUT POSTING SHAPE is payer-UNIFIED (always credit
	 * platform_cash — the prior payable-to-payable credit back to the
	 * representative subledger was superseded; the representative's
	 * funding debit stays committed and future earnings restore the
	 * balance). The payer identity therefore remains REQUIRED for:
	 *  - audit traceability (memo records payer / payer_rep /
	 *    payer_vendor), and
	 *  - the MIXED-PAYER DISPATCH REFUSAL (below) — a batch whose
	 *    ready allocations disagree on the payer (or representative
	 *    funder) is never dispatched.
	 *
	 *   payer=vendor         → 'vendor'         (platform funds).
	 *   payer=representative → 'representative' (the representative
	 *                                            funded the obligations;
	 *                                            the payout is still a
	 *                                            platform_cash credit —
	 *                                            the funder travels in
	 *                                            payer_rep for the audit
	 *                                            trail).
	 *
	 * payer=both is NEVER registered (pending_funding — excluded from
	 * eligibility upstream); any both/unknown/mixed-payer/uniformity-
	 * violation batch is UNRESOLVABLE here: null (fail closed — the
	 * caller refuses dispatch BEFORE any provider interaction; the
	 * platform is never silently treated as the payer).
	 *
	 * @param int $batchId
	 * @return array{payer:string, payer_rep:int, payer_vendor:int}|null
	 */
	private function batchPayerFunding( $batchId ) {
		$payer       = null;
		$payerRep    = 0;
		$payerVendor = 0;
		foreach ( $this->batchAllocations( (int) $batchId, [ SettlementVocabulary::ALLOC_READY ] ) as $alloc ) {
			$obligation = $this->gateway->readCommission( (int) $alloc['obligation'] );
			if ( $obligation === null ) {
				return null;
			}
			$op = (string) $obligation['payer'];
			$ov = (int) $obligation['payerVendor'];
			$or = (int) $obligation['payerRep'];
			if ( $op === AgreementVocabulary::PAYER_VENDOR && $ov >= 1 && $or === 0 ) {
				$next = AgreementVocabulary::PAYER_VENDOR;
			} elseif ( $op === AgreementVocabulary::PAYER_REPRESENTATIVE && $or >= 1 ) {
				$next = AgreementVocabulary::PAYER_REPRESENTATIVE;
			} else {
				return null; // both / unknown / malformed payer data.
			}
			if ( $payer !== null && ( $payer !== $next
				|| ( $next === AgreementVocabulary::PAYER_REPRESENTATIVE && $payerRep !== $or ) ) ) {
				return null; // mixed payers / mixed representative funders.
			}
			$payer       = $next;
			$payerRep    = $or;
			$payerVendor = $ov;
		}

		if ( $payer === null ) {
			return null; // no ready allocation: unresolvable funding.
		}

		return [ 'payer' => $payer, 'payer_rep' => $payerRep, 'payer_vendor' => $payerVendor ];
	}

	/**
	 * The batch's ledger↔reservation consistency check (read-only),
	 * shared by approval and dispatch. Null = consistent; a
	 * CommercialResult = the typed refusal (the batch was moved to
	 * `failed` + released, the established finalize path).
	 *
	 * @param array<string, mixed> $batch
	 * @param int                  $actorId
	 * @return CommercialResult|null
	 */
	private function batchConsistencyViolation( $batch, $actorId ) {
		$currency     = (string) $batch['currency'];
		$availability = $this->availableForBeneficiary(
			(string) $batch['beneficiaryType'],
			(int) $batch['beneficiary'],
			$currency,
			(int) $batch['id']
		);
		if ( $availability === null ) {
			return CommercialResult::fail( SettlementVocabulary::ERR_DURABLE_UNAVAILABLE, 'balance' );
		}

		$allocs = $this->batchAllocations( (int) $batch['id'], [ SettlementVocabulary::ALLOC_READY ] );
		$total  = '0';
		foreach ( $allocs as $alloc ) {
			$minor = FinancialCurrencies::amountMinorUnits( $currency, (string) $alloc['amount'] );
			if ( $minor === null ) {
				return CommercialResult::fail( SettlementVocabulary::ERR_AMOUNT_UNPOSTABLE, (string) $alloc['id'] );
			}
			$total = FinancialCurrencies::addIntegerStrings( $total, $minor );
		}

		if ( self::compareMinor( $total, $availability['availableMinor'], $currency ) > 0 ) {
			$this->failBatch( $this->gateway->readBatch( (int) $batch['id'] ), $actorId, 'ledger_reservation_inconsistent' );
			$this->publish( SettlementVocabulary::EVENT_BATCH_FAILED, [
				'batch'       => (int) $batch['id'],
				'beneficiary' => (int) $batch['beneficiary'],
			] );

			return CommercialResult::fail( SettlementVocabulary::ERR_INSUFFICIENT_AVAILABLE, $availability['balance'] );
		}

		return null;
	}

	/**
	 * Transition a batch under an ALREADY-HELD batch lease (returns a
	 * typed refusal instead of writing when the re-read disagrees).
	 *
	 * @param array<string, mixed>|null $batch
	 * @param string                    $to
	 * @param int                       $actorId
	 * @param string                    $note
	 * @return CommercialResult|null Null on success.
	 */
	private function transitionBatchLeased( $batch, $to, $actorId, $note ) {
		if ( $batch === null ) {
			return CommercialResult::fail( SettlementVocabulary::ERR_UNKNOWN_BATCH, 'batch' );
		}
		$fresh = $this->gateway->readBatch( (int) $batch['id'] );
		if ( $fresh === null || (string) $fresh['status'] !== (string) $batch['status']
			|| ! SettlementVocabulary::canTransition( (string) $batch['status'], (string) $to ) ) {
			return CommercialResult::fail( SettlementVocabulary::ERR_INVALID_TRANSITION, (string) $batch['status'] );
		}

		$this->transitionBatch( $fresh, (string) $to, $actorId, (string) $note );

		return null;
	}

	/**
	 * The shared dispatch protocol (admin-dispatch and retry re-arm).
	 * Caller: admin gate passed, adapter wired, batch is `approved`,
	 * payment/batch/beneficiary leases NOT yet held.
	 *
	 * @param array<string, mixed>|null $batch
	 * @param int                       $actorId
	 * @param string                    $action 'dispatch'|'retry'.
	 * @return CommercialResult
	 */
	private function dispatchPaymentInternal( $batch, $actorId, $action ) {
		if ( $batch === null || ( (string) $batch['status'] !== SettlementVocabulary::BATCH_APPROVED
			&& (string) $batch['status'] !== SettlementVocabulary::BATCH_PAYING ) ) {
			return CommercialResult::fail( SettlementVocabulary::ERR_INVALID_TRANSITION, 'batch' );
		}
		$batchId = (int) $batch['id'];

		// Lock ordering: PAYMENT → BATCH → BENEFICIARY (every payment
		// mutation follows this order — deadlock-free by construction).
		$payLeaseName = $this->paymentLeaseName( $batchId );
		$payLease     = $this->acquireLease( $payLeaseName );
		if ( $payLease['state'] === 'busy' ) {
			return CommercialResult::fail( SettlementVocabulary::ERR_LEASE_BUSY, 'payment_lease' );
		}
		if ( $payLease['state'] !== 'held' ) {
			return CommercialResult::fail( SettlementVocabulary::ERR_LEASE_UNAVAILABLE, 'payment_lease' );
		}

		try {
			$batchLeaseName = self::LEASE_BATCH_PREFIX . $batchId;
			$batchLease     = $this->acquireLease( $batchLeaseName );
			if ( $batchLease['state'] === 'busy' ) {
				return CommercialResult::fail( SettlementVocabulary::ERR_LEASE_BUSY, 'batch_lease' );
			}
			if ( $batchLease['state'] !== 'held' ) {
				return CommercialResult::fail( SettlementVocabulary::ERR_LEASE_UNAVAILABLE, 'batch_lease' );
			}

			try {
				$beneficiaryName = $this->beneficiaryLeaseName( (string) $batch['beneficiaryType'], (int) $batch['beneficiary'] );
				$benLease = $this->acquireLease( $beneficiaryName );
				if ( $benLease['state'] === 'busy' ) {
					return CommercialResult::fail( SettlementVocabulary::ERR_LEASE_BUSY, 'beneficiary_lease' );
				}
				if ( $benLease['state'] !== 'held' ) {
					return CommercialResult::fail( SettlementVocabulary::ERR_LEASE_UNAVAILABLE, 'beneficiary_lease' );
				}

				try {
					$batch = $this->gateway->readBatch( $batchId );
					if ( $batch === null || ( (string) $batch['status'] !== SettlementVocabulary::BATCH_APPROVED
						&& (string) $batch['status'] !== SettlementVocabulary::BATCH_PAYING ) ) {
						return CommercialResult::fail( SettlementVocabulary::ERR_INVALID_TRANSITION, 'batch' );
					}

					// REVALIDATION immediately before dispatch.
					$inconsistent = $this->batchConsistencyViolation( $batch, $actorId );
					if ( $inconsistent !== null ) {
						return $inconsistent;
					}

					// PAYER-AWARE PAYOUT GUARD (P7.4 reconciliation): the
					// funding side of the payout posting must match the
					// obligations' approved payer. An unresolvable payer
					// (mixed / both / unknown / uniformity violation) is
					// a typed refusal BEFORE the intent persist and
					// BEFORE any provider interaction — the platform is
					// never silently treated as the payer, the batch
					// stays approved, reservations stay held.
					$payerFunding = $this->batchPayerFunding( $batchId );
					if ( $payerFunding === null ) {
						return CommercialResult::fail( SettlementVocabulary::ERR_PAYMENT_INCONSISTENT, 'unsupported_payer_funding' );
					}

					$amount = self::minorToCanonical( $this->batchReadyTotalMinor( $batch ), (string) $batch['currency'] );
					if ( FinancialCurrencies::amountMinorUnits( (string) $batch['currency'], $amount ) === null ) {
						return CommercialResult::fail( SettlementVocabulary::ERR_AMOUNT_UNPOSTABLE, 'total' );
					}

					// Persist/adopt the payment intent BEFORE any
					// provider interaction (a crash can never cause an
					// untracked payment).
					$key     = $this->paymentKey( $batchId );
					$payment = $this->gateway->readPaymentByKey( $key );
					$preExisting = false;
					if ( $payment === null ) {
						$approval = (array) $batch['approval'];
						$paymentId = $this->gateway->insertPayment( [
							'batch'          => $batchId,
							'state'          => SettlementVocabulary::PAY_AWAITING_DISPATCH,
							'amount'         => $amount,
							'currency'       => (string) $batch['currency'],
							'beneficiaryType' => (string) $batch['beneficiaryType'],
							'beneficiary'    => (int) $batch['beneficiary'],
							'idempotencyKey' => $key,
							'provider'       => $this->paymentAdapter->label(),
							'approval'       => $approval,
							'attempts'       => 1,
							'createdAt'      => (int) $this->gateway->currentTime(),
						] );
						if ( $paymentId === null ) {
							return CommercialResult::fail( SettlementVocabulary::ERR_UNKNOWN_PAYMENT, 'intent_persist_failed' );
						}
						$this->appendPaymentHistory( $paymentId, [
							'action'  => 'intent_created',
							'at'      => (int) $this->gateway->currentTime(),
							'actor'   => (int) $actorId,
							'amount'  => $amount,
						] );
						$payment = $this->gateway->readPayment( $paymentId );
					} else {
						// Existing record: dispatchable states only.
						$preExisting = true;
						$state = (string) $payment['state'];
						if ( $state === SettlementVocabulary::PAY_CONFIRMED_SUCCESS ) {
							return CommercialResult::ok( [ 'batch' => $batchId, 'action' => 'already_paid', 'effect' => 'none' ] );
						}
						if ( $state === SettlementVocabulary::PAY_PENDING_UNKNOWN || $state === SettlementVocabulary::PAY_RECONCILE_REQUIRED ) {
							// Unknown outcome: NEVER blindly re-paid —
							// inquiry/reconciliation is the recovery path.
							return CommercialResult::fail( SettlementVocabulary::ERR_PAYMENT_PENDING, $state );
						}
						if ( $state === SettlementVocabulary::PAY_CONFIRMED_FAILURE || $state === SettlementVocabulary::PAY_RETRY_ELIGIBLE ) {
							return CommercialResult::fail( SettlementVocabulary::ERR_INVALID_TRANSITION, $state );
						}
					}
					if ( $payment === null ) {
						return CommercialResult::fail( SettlementVocabulary::ERR_UNKNOWN_PAYMENT, 'payment' );
					}

					// Crash recovery: an existing provider reference is
					// status-inquired FIRST — a re-initiate is only
					// issued when NO reference exists (provider-dedupe
					// contract covers the lost-call window).
					if ( (string) $payment['providerRef'] !== '' ) {
						$inquiry = $this->paymentAdapter->queryStatus( (string) $payment['providerRef'] );
						if ( (string) $inquiry->outcome() === PaymentAdapterInterface::OUTCOME_SUCCESS ) {
							return $this->finalizePaymentSuccess( $payment, (string) $payment['providerRef'], $inquiry->evidence(), true );
						}
						if ( (string) $inquiry->outcome() === PaymentAdapterInterface::OUTCOME_FAILURE ) {
							return $this->confirmPaymentFailure( $payment, $inquiry->evidence() );
						}

						// Pending/transport on inquiry: unknown, never re-paid.
						$this->gateway->updatePaymentMeta( (int) $payment['id'], [
							CommercialGateway::PAY_META_STATE => SettlementVocabulary::PAY_PENDING_UNKNOWN,
							CommercialGateway::PAY_META_EVIDENCE => $inquiry->evidence(),
						] );
						$this->appendPaymentHistory( $payment['id'], [
							'action'  => 'dispatch_inquiry_pending',
							'at'      => (int) $this->gateway->currentTime(),
							'actor'   => (int) $actorId,
							'outcome' => (string) $inquiry->outcome(),
						] );
						$batchNow = $this->gateway->readBatch( $batchId );
						if ( $batchNow !== null && (string) $batchNow['status'] === SettlementVocabulary::BATCH_PAYING ) {
							$this->transitionBatch( $batchNow, SettlementVocabulary::BATCH_PENDING, $actorId, 'dispatch_inquiry_pending' );
						}
						$this->publish( SettlementVocabulary::EVENT_PAYMENT_PENDING, [ 'batch' => $batchId ] );

						return CommercialResult::fail( SettlementVocabulary::ERR_PAYMENT_PENDING, (string) $inquiry->outcome() );
					}

					// Dispatch-in-progress marker BEFORE the adapter call.
					// A crash RE-ISSUE of a pre-existing record is a NEW
					// attempt: the bounded budget counts it (the retry
					// path counts its own increment at re-arm).
					if ( $preExisting && $action === 'dispatch' ) {
						$this->gateway->updatePaymentMeta( (int) $payment['id'], [
							CommercialGateway::PAY_META_ATTEMPTS => (int) $payment['attempts'] + 1,
						] );
						$payment = $this->gateway->readPayment( (int) $payment['id'] );
					}
					$this->gateway->updatePaymentMeta( (int) $payment['id'], [
						CommercialGateway::PAY_META_STATE => SettlementVocabulary::PAY_DISPATCHING,
					] );
					if ( (string) $batch['status'] === SettlementVocabulary::BATCH_APPROVED ) {
						$this->transitionBatch( $this->gateway->readBatch( $batchId ), SettlementVocabulary::BATCH_PAYING, $actorId, 'payment_dispatching' );
						$this->publish( SettlementVocabulary::EVENT_PAYMENT_DISPATCHED, [ 'batch' => $batchId ] );
					}

					$result = $this->paymentAdapter->initiate( [
						'idempotencyKey'  => $key,
						'batch'           => $batchId,
						'amount'          => (string) $payment['amount'],
						'currency'        => (string) $payment['currency'],
						'beneficiaryType' => (string) $payment['beneficiaryType'],
						'beneficiary'     => (int) $payment['beneficiary'],
					] );

					$this->appendPaymentHistory( $payment['id'], [
						'action'   => $action,
						'at'       => (int) $this->gateway->currentTime(),
						'actor'    => (int) $actorId,
						'outcome'  => (string) $result->outcome(),
						'providerRef' => (string) $result->providerReference(),
						'evidence' => $result->evidence(),
					] );

					if ( (string) $result->outcome() === PaymentAdapterInterface::OUTCOME_SUCCESS ) {
						return $this->finalizePaymentSuccess( $this->gateway->readPayment( (int) $payment['id'] ), (string) $result->providerReference(), $result->evidence(), true );
					}
					if ( (string) $result->outcome() === PaymentAdapterInterface::OUTCOME_FAILURE ) {
						return $this->confirmPaymentFailure( $this->gateway->readPayment( (int) $payment['id'] ), $result->evidence() );
					}

					// PENDING / TRANSPORT ERROR: unknown outcome. Never a
					// second payment, never a reservation release.
					$providerRef = (string) $result->providerReference();
					$this->gateway->updatePaymentMeta( (int) $payment['id'], array_merge( [
						CommercialGateway::PAY_META_STATE => SettlementVocabulary::PAY_PENDING_UNKNOWN,
						CommercialGateway::PAY_META_EVIDENCE => $result->evidence(),
					], $providerRef !== '' ? [ CommercialGateway::PAY_META_PROVIDER_REF => $providerRef ] : [] ) );
					$batchNow = $this->gateway->readBatch( $batchId );
					if ( $batchNow !== null && (string) $batchNow['status'] === SettlementVocabulary::BATCH_PAYING ) {
						$this->transitionBatch( $batchNow, SettlementVocabulary::BATCH_PENDING, $actorId, 'payment_outcome_unknown:' . (string) $result->outcome() );
					}
					$this->publish( SettlementVocabulary::EVENT_PAYMENT_PENDING, [ 'batch' => $batchId ] );

					return CommercialResult::fail( SettlementVocabulary::ERR_PAYMENT_PENDING, (string) $result->outcome() );
				} finally {
					$this->releaseLease( $benLease['db'], $beneficiaryName );
				}
			} finally {
				$this->releaseLease( $batchLease['db'], $batchLeaseName );
			}
		} finally {
			$this->releaseLease( $payLease['db'], $payLeaseName );
		}
	}

	/**
	 * The CONFIRMED-SUCCESS finalization (dispatch, inquiry, callback
	 * and reconciliation all converge here; idempotent). Posts the
	 * payout through the financial engine under the batch's stable
	 * idempotency key — ONE financial event per logical payment, ever.
	 * An unwired financial boundary is FAIL-CLOSED: reconciliation
	 * required, evidence preserved, never a Ledger bypass.
	 *
	 * P7.4 Representative funding model (owner-approved 2026-11-15):
	 * a payout to a REPRESENTATIVE beneficiary is a balance-decreasing
	 * operation on the representative subledger, so it runs under the
	 * SHARED representative-scoped advisory lease (the same lock the
	 * rep-funded registration and the representative debit adjustment
	 * hold). The DISPATCH path already holds this lease (it is the
	 * batch beneficiary lease, acquired last in the deterministic
	 * order pay → batch → beneficiary) and passes
	 * `$beneficiaryLeaseHeld = true` — never re-acquired (the advisory
	 * registry is session-scoped; the caller's finally releases it).
	 * Every OTHER convergence path (inquiry, callback, reconciliation)
	 * passes `false` and the lease is acquired here, wrapped around
	 * the whole execute → consume → return span, released in finally.
	 * Busy/unavailable are typed, fail-closed refusals BEFORE any
	 * posting.
	 *
	 * @param array<string, mixed> $payment
	 * @param string               $providerRef
	 * @param array<string, mixed> $evidence Redacted.
	 * @param bool                 $beneficiaryLeaseHeld true when the caller
	 *      already holds the batch's beneficiary lease (dispatch path).
	 * @return CommercialResult
	 */
	private function finalizePaymentSuccess( $payment, $providerRef, array $evidence, $beneficiaryLeaseHeld = false ) {
		if ( $payment === null ) {
			return CommercialResult::fail( SettlementVocabulary::ERR_UNKNOWN_PAYMENT, 'payment' );
		}
		$batchId = (int) $payment['batch'];
		$batch   = $this->gateway->readBatch( $batchId );
		if ( $batch === null ) {
			return CommercialResult::fail( SettlementVocabulary::ERR_UNKNOWN_BATCH, 'batch' );
		}

		// Idempotent replay after success: receipt only, no second posting.
		if ( (string) $payment['state'] === SettlementVocabulary::PAY_CONFIRMED_SUCCESS ) {
			return CommercialResult::ok( [ 'batch' => $batchId, 'action' => 'already_paid', 'effect' => 'none' ] );
		}

		// Shared Representative lease (see docblock): acquired ONLY by
		// the non-dispatch paths; the dispatch path already holds it.
		$repLeaseName = null;
		$repLeaseDb   = null;
		if ( (string) $payment['beneficiaryType'] === FinancialJournalLine::SUBLEDGER_REPRESENTATIVE
			&& $beneficiaryLeaseHeld !== true ) {
			$repLeaseName = $this->beneficiaryLeaseName( FinancialJournalLine::SUBLEDGER_REPRESENTATIVE, (int) $payment['beneficiary'] );
			$repLease     = $this->acquireLease( $repLeaseName );
			if ( $repLease['state'] === 'busy' ) {
				return CommercialResult::fail( SettlementVocabulary::ERR_LEASE_BUSY, 'representative_lease' );
			}
			if ( $repLease['state'] !== 'held' ) {
				return CommercialResult::fail( SettlementVocabulary::ERR_LEASE_UNAVAILABLE, 'representative_lease' );
			}
			$repLeaseDb = $repLease['db'];
		}

		try {
		$engine = is_callable( $this->financialProvider ) ? call_user_func( $this->financialProvider ) : null;
		if ( ! $engine instanceof FinancialEngine ) {
			// FAIL-CLOSED: provider says success but the Ledger is
			// unreachable — mark reconciliation, never claim paid.
			$this->markReconciliationRequired( $payment, $batch, SettlementVocabulary::REC_INTERNAL_SUCCESS_NO_LEDGER, $evidence );

			return CommercialResult::fail( SettlementVocabulary::ERR_FINANCIAL_UNAVAILABLE, 'engine' );
		}

		$identity = is_callable( $this->identityProvider ) ? call_user_func( $this->identityProvider ) : null;
		if ( $identity === null || ! method_exists( $identity, 'isLoggedIn' ) || ! $identity->isLoggedIn() ) {
			$this->markReconciliationRequired( $payment, $batch, SettlementVocabulary::REC_INTERNAL_SUCCESS_NO_LEDGER, $evidence );

			return CommercialResult::fail( SettlementVocabulary::ERR_FORBIDDEN, 'unauthenticated' );
		}

		$key  = $this->paymentKey( $batchId );
		// The payer funding identity travels with the posting request
		// (traceability + the payout mapper's input). Null here must
		// never happen (the dispatch guard refuses first) — an empty
		// payer makes the payout mapper THROW (fail-closed engine
		// defect → reconciliation-required), never platform_cash.
		$payerFunding = $this->batchPayerFunding( $batchId );
		$post = $engine->execute(
			new FinancialOperationRequest(
				$identity,
				[
					'batch_id'         => $batchId,
					'amount'           => (string) $payment['amount'],
					'currency'         => (string) $payment['currency'],
					'beneficiary_type' => (string) $payment['beneficiaryType'],
					'beneficiary'      => (int) $payment['beneficiary'],
					'provider'         => $this->paymentAdapter !== null ? $this->paymentAdapter->label() : '',
					'provider_ref'     => (string) $providerRef,
					'payer'            => $payerFunding !== null ? (string) $payerFunding['payer'] : '',
					'payer_rep'        => $payerFunding !== null ? (int) $payerFunding['payer_rep'] : 0,
					'payer_vendor'     => $payerFunding !== null ? (int) $payerFunding['payer_vendor'] : 0,
				],
				$key
			),
			SettlementVocabulary::PAYOUT_FIN_OP_ID
		);

		if ( (string) $post->status() !== FinancialOperationResult::STATUS_COMMITTED
			&& (string) $post->status() !== FinancialOperationResult::STATUS_DUPLICATED ) {
			// The payout posting failed (denied/invalid/failed): the
			// payment can NOT be marked paid — reconciliation path.
			$this->markReconciliationRequired( $payment, $batch, SettlementVocabulary::REC_INTERNAL_SUCCESS_NO_LEDGER, $evidence );

			return CommercialResult::fail( SettlementVocabulary::ERR_FINANCIAL_UNAVAILABLE, 'posting_' . (string) $post->status() );
		}

		$sequence = (string) $post->status() === FinancialOperationResult::STATUS_COMMITTED
			? (int) $engine->ledger()->lastSequence()
			: (int) $post->originalSequence();

		// Verify the durable payout posting (read-only Journal proof).
		$ledgerOk = $this->verifyPayoutPosting( $batchId, (int) $payment['beneficiary'], (string) $payment['currency'], (string) $payment['beneficiaryType'] );
		if ( $ledgerOk !== true ) {
			$this->markReconciliationRequired( $payment, $batch, SettlementVocabulary::REC_INTERNAL_SUCCESS_NO_LEDGER, $evidence );

			return CommercialResult::fail( SettlementVocabulary::ERR_FINANCIAL_UNAVAILABLE, 'posting_unverified' );
		}

		// Consume the reservations: allocations → paid, membership → paid.
		$actorId = 0;
		foreach ( $this->batchAllocations( $batchId, [ SettlementVocabulary::ALLOC_READY ] ) as $alloc ) {
			$this->gateway->updateAllocationMeta( (int) $alloc['id'], [
				CommercialGateway::ALLOC_META_STATE => SettlementVocabulary::ALLOC_PAID,
			] );
			$this->appendSettlementEntry( (int) $alloc['obligation'], SettlementVocabulary::MEMBER_STATE, $batchId, SettlementVocabulary::BATCH_PAID, (string) $alloc['amount'], $actorId );
		}

		$this->gateway->updatePaymentMeta( (int) $payment['id'], [
			CommercialGateway::PAY_META_STATE         => SettlementVocabulary::PAY_CONFIRMED_SUCCESS,
			CommercialGateway::PAY_META_PROVIDER_REF => (string) $providerRef,
			CommercialGateway::PAY_META_EVIDENCE     => $evidence,
			CommercialGateway::PAY_META_FIN_SEQ      => $sequence,
		] );
		$this->appendPaymentHistory( (int) $payment['id'], [
			'action'      => 'payment_confirmed',
			'at'          => (int) $this->gateway->currentTime(),
			'providerRef' => (string) $providerRef,
			'financialSeq' => $sequence,
		] );

		$batch = $this->gateway->readBatch( $batchId );
		if ( $batch !== null && (string) $batch['status'] !== SettlementVocabulary::BATCH_PAID
			&& SettlementVocabulary::canTransition( (string) $batch['status'], SettlementVocabulary::BATCH_PAID ) ) {
			$this->transitionBatch( $batch, SettlementVocabulary::BATCH_PAID, $actorId, 'payment_confirmed' );
		}
		$this->publish( SettlementVocabulary::EVENT_PAYMENT_PAID, [
			'batch'        => $batchId,
			'beneficiary'  => (int) $payment['beneficiary'],
			'financial_seq' => $sequence,
		] );

		return CommercialResult::ok( [
			'batch'        => $batchId,
			'action'       => 'paid',
			'financialSeq' => $sequence,
		] );
		} finally {
			if ( $repLeaseDb !== null ) {
				// Always released — the non-dispatch paths only (the
				// dispatch path's beneficiary lease is released by the
				// caller's own finally; a lost connection already
				// released it server-side: session-scoped lock).
				$this->releaseLease( $repLeaseDb, $repLeaseName );
			}
		}
	}

	/**
	 * The CONFIRMED-FAILURE finalization: batch → payment_failed,
	 * payment → confirmed_failure (retry_eligible within the bounded
	 * budget). Reservations are PRESERVED (funds did not move; the
	 * retry re-arms or cancel releases them — never a silent release).
	 *
	 * @param array<string, mixed> $payment
	 * @param array<string, mixed> $evidence Redacted.
	 * @return CommercialResult
	 */
	private function confirmPaymentFailure( $payment, array $evidence ) {
		if ( $payment === null ) {
			return CommercialResult::fail( SettlementVocabulary::ERR_UNKNOWN_PAYMENT, 'payment' );
		}
		$batchId = (int) $payment['batch'];
		$batch   = $this->gateway->readBatch( $batchId );
		if ( $batch === null ) {
			return CommercialResult::fail( SettlementVocabulary::ERR_UNKNOWN_BATCH, 'batch' );
		}

		if ( (string) $payment['state'] === SettlementVocabulary::PAY_CONFIRMED_SUCCESS ) {
			// Provider failure AFTER internal success: never self-repaired.
			$this->markReconciliationRequired( $payment, $batch, SettlementVocabulary::REC_PROVIDER_FAILURE_INTERNAL_SUCCESS, $evidence );

			return CommercialResult::fail( SettlementVocabulary::ERR_RECONCILIATION_REQUIRED, SettlementVocabulary::REC_PROVIDER_FAILURE_INTERNAL_SUCCESS );
		}

		$retryEligible = (int) $payment['attempts'] < SettlementVocabulary::MAX_PAYMENT_ATTEMPTS;
		$this->gateway->updatePaymentMeta( (int) $payment['id'], [
			CommercialGateway::PAY_META_STATE => $retryEligible
				? SettlementVocabulary::PAY_RETRY_ELIGIBLE
				: SettlementVocabulary::PAY_CONFIRMED_FAILURE,
			CommercialGateway::PAY_META_EVIDENCE => $evidence,
		] );
		$this->appendPaymentHistory( (int) $payment['id'], [
			'action'  => 'payment_failed',
			'at'      => (int) $this->gateway->currentTime(),
			'retry_eligible' => $retryEligible,
		] );

		$batch = $this->gateway->readBatch( $batchId );
		if ( $batch !== null && (string) $batch['status'] !== SettlementVocabulary::BATCH_PAY_FAILED
			&& SettlementVocabulary::canTransition( (string) $batch['status'], SettlementVocabulary::BATCH_PAY_FAILED ) ) {
			$this->transitionBatch( $batch, SettlementVocabulary::BATCH_PAY_FAILED, 0, 'payment_confirmed_failed' );
		}
		$this->publish( SettlementVocabulary::EVENT_PAYMENT_FAILED, [ 'batch' => $batchId ] );

		// A confirmed failure is a durable OUTCOME (not a refusal): the
		// caller learns the typed state; retry is the bounded path.
		return CommercialResult::ok( [
			'batch'          => $batchId,
			'action'         => 'payment_failed',
			'state'          => $retryEligible
				? SettlementVocabulary::PAY_RETRY_ELIGIBLE
				: SettlementVocabulary::PAY_CONFIRMED_FAILURE,
			'retry_eligible' => $retryEligible,
		] );
	}

	/**
	 * Mark a payment/batch RECONCILIATION-REQUIRED: evidence preserved,
	 * further payment activity prevented, typed reason appended.
	 *
	 * @param array<string, mixed> $payment
	 * @param array<string, mixed> $batch
	 * @param string               $class REC_* class.
	 * @param array<string, mixed> $evidence Redacted.
	 * @return void
	 */
	private function markReconciliationRequired( $payment, $batch, $class, array $evidence ) {
		$this->gateway->updatePaymentMeta( (int) $payment['id'], [
			CommercialGateway::PAY_META_STATE         => SettlementVocabulary::PAY_RECONCILE_REQUIRED,
			CommercialGateway::PAY_META_RECONCILIATION => [
				'class'    => (string) $class,
				'at'       => (int) $this->gateway->currentTime(),
				'evidence' => $evidence,
			],
		] );
		$this->appendPaymentHistory( (int) $payment['id'], [
			'action'  => 'reconciliation_required',
			'at'      => (int) $this->gateway->currentTime(),
			'class'   => (string) $class,
			'evidence' => $evidence,
		] );

		$batch = $this->gateway->readBatch( (int) $payment['batch'] );
		if ( $batch !== null && (string) $batch['status'] !== SettlementVocabulary::BATCH_RECONCILE
			&& SettlementVocabulary::canTransition( (string) $batch['status'], SettlementVocabulary::BATCH_RECONCILE ) ) {
			$this->transitionBatch( $batch, SettlementVocabulary::BATCH_RECONCILE, 0, 'reconciliation_required:' . (string) $class );
		}
		$this->publish( SettlementVocabulary::EVENT_RECONCILIATION_REQUIRED, [
			'batch' => (int) $payment['batch'],
			'class' => (string) $class,
		] );
	}

	/**
	 * Typed reconciliation classification (pure decision, no writes).
	 *
	 * @param array<string, mixed>      $payment
	 * @param array<string, mixed>      $batch
	 * @param bool|null                 $ledgerOk The payout-posting proof.
	 * @param string|null               $providerOutcome OUTCOME_*|null.
	 * @return string REC_* class.
	 */
	private function classifyReconciliation( $payment, $batch, $ledgerOk, $providerOutcome ) {
		$state = (string) $payment['state'];
		$batchStatus = (string) $batch['status'];

		if ( $state === SettlementVocabulary::PAY_CONFIRMED_SUCCESS ) {
			if ( $ledgerOk !== true ) {
				return SettlementVocabulary::REC_INTERNAL_SUCCESS_NO_LEDGER;
			}
			if ( $providerOutcome === PaymentAdapterInterface::OUTCOME_FAILURE ) {
				return SettlementVocabulary::REC_PROVIDER_FAILURE_INTERNAL_SUCCESS;
			}
			if ( $providerOutcome !== null && $providerOutcome !== PaymentAdapterInterface::OUTCOME_SUCCESS ) {
				return SettlementVocabulary::REC_UNRESOLVABLE;
			}
			if ( $batchStatus !== SettlementVocabulary::BATCH_PAID ) {
				return SettlementVocabulary::REC_STATE_INCONSISTENT;
			}

			return SettlementVocabulary::REC_MATCHED;
		}

		if ( $state === SettlementVocabulary::PAY_PENDING_UNKNOWN ) {
			if ( (string) $payment['providerRef'] === '' ) {
				return SettlementVocabulary::REC_MISSING_PROVIDER_REF;
			}
			if ( $providerOutcome === PaymentAdapterInterface::OUTCOME_SUCCESS ) {
				return $ledgerOk === true
					? SettlementVocabulary::REC_STATE_INCONSISTENT
					: SettlementVocabulary::REC_PROVIDER_SUCCESS_UNREFLECTED;
			}
			if ( $providerOutcome === PaymentAdapterInterface::OUTCOME_FAILURE ) {
				return SettlementVocabulary::REC_UNRESOLVABLE; // Contradiction — owner decision required.
			}

			return SettlementVocabulary::REC_UNRESOLVABLE;
		}

		if ( $state === SettlementVocabulary::PAY_DISPATCHING || $state === SettlementVocabulary::PAY_AWAITING_DISPATCH ) {
			if ( $ledgerOk === true ) {
				return SettlementVocabulary::REC_STATE_INCONSISTENT; // Ledger posted without a confirmed outcome.
			}

			return SettlementVocabulary::REC_UNRESOLVABLE;
		}

		if ( $state === SettlementVocabulary::PAY_RECONCILE_REQUIRED ) {
			return SettlementVocabulary::REC_UNRESOLVABLE; // Already exceptioned — evidence preserved, no escalation guessing.
		}

		if ( $state === SettlementVocabulary::PAY_CONFIRMED_FAILURE || $state === SettlementVocabulary::PAY_RETRY_ELIGIBLE ) {
			if ( $ledgerOk === true ) {
				return SettlementVocabulary::REC_PROVIDER_FAILURE_INTERNAL_SUCCESS;
			}
			if ( $providerOutcome === PaymentAdapterInterface::OUTCOME_SUCCESS ) {
				return SettlementVocabulary::REC_PROVIDER_SUCCESS_UNREFLECTED;
			}

			return SettlementVocabulary::REC_MATCHED;
		}

		return SettlementVocabulary::REC_UNRESOLVABLE;
	}

	/**
	 * Read-only proof of the durable payout posting: committed engine
	 * record (key settle_pay<batch>) + posted entry + beneficiary_payable
	 * DEBIT line for the beneficiary. (The P7.3 registration proof is
	 * the same shape with the credit direction.)
	 *
	 * @param int    $batchId
	 * @param int    $beneficiary
	 * @param string $currency
	 * @param string $beneficiaryType
	 * @return bool|null true=verified, false=not posted, null=unavailable.
	 */
	private function verifyPayoutPosting( $batchId, $beneficiary, $currency, $beneficiaryType ) {
		$db = $this->durableDb();
		if ( $db === null || $beneficiaryType === '' ) {
			return null;
		}

		$prefix = $db->prefix();
		$key    = $this->paymentKey( (int) $batchId );

		try {
			$rows = $db->query(
				'/* payout_posting_check */ SELECT e.entry_uid FROM ' . $prefix . 'sma_financial_records r'
				. ' INNER JOIN ' . $prefix . 'sma_financial_journal_entries e ON e.source_attempt_uid = r.attempt_uid'
				. ' WHERE r.idempotency_key = ? AND r.status = \'committed\''
				. ' AND e.status = \'posted\' AND e.currency = ?'
				. ' AND EXISTS (SELECT 1 FROM ' . $prefix . 'sma_financial_journal_lines l'
				. '   WHERE l.entry_uid = e.entry_uid AND l.account_code = ?'
				. '   AND l.direction = \'debit\' AND l.subledger_type = ?'
				. '   AND l.beneficiary_ref = ?)',
				[ $key, $currency, FinancialChartOfAccounts::BENEFICIARY_PAYABLE, (string) $beneficiaryType, (string) (int) $beneficiary ]
			);
		} catch ( \Throwable $storageFailure ) {
			return null;
		}

		return count( $rows ) >= 1;
	}

	/**
	 * Append ONE entry to the payment record's append-only history.
	 *
	 * @param int                 $paymentId
	 * @param array<string,mixed> $entry
	 * @return void
	 */
	private function appendPaymentHistory( $paymentId, array $entry ) {
		$payment = $this->gateway->readPayment( (int) $paymentId );
		if ( $payment === null ) {
			return;
		}
		$history = is_array( $payment['history'] ) ? $payment['history'] : [];
		$entry['seq'] = count( $history ) + 1;
		$history[] = $entry;
		$this->gateway->updatePaymentMeta( (int) $paymentId, [
			CommercialGateway::PAY_META_HISTORY => $history,
		] );
	}

	/**
	 * Append ONE callback receipt (the durable replay ledger).
	 *
	 * @param int                 $paymentId
	 * @param array<string,mixed> $receipt
	 * @return void
	 */
	private function appendCallbackReceipt( $paymentId, array $receipt ) {
		$payment = $this->gateway->readPayment( (int) $paymentId );
		if ( $payment === null ) {
			return;
		}
		$seen = is_array( $payment['callbacks'] ) ? $payment['callbacks'] : [];
		$receipt['seq'] = count( $seen ) + 1;
		$seen[] = $receipt;
		$this->gateway->updatePaymentMeta( (int) $paymentId, [
			CommercialGateway::PAY_META_CALLBACKS => $seen,
		] );
	}

	/* ==================================================================
	 * Financial holds (P7.3 spec §1 — "financial holds prevent")
	 * ================================================================== */

	/**
	 * Set an explicit settlement hold on ONE obligation (admin-only;
	 * append-only; a typed reason is required).
	 *
	 * @param int    $obligationId
	 * @param int    $actorId
	 * @param string $reason
	 * @return CommercialResult
	 */
	public function setHold( $obligationId, $actorId, $reason ) {
		if ( ! $this->requireAdmin( $actorId ) ) {
			return CommercialResult::fail( SettlementVocabulary::ERR_FORBIDDEN, 'actor' );
		}
		$obligationId = (int) $obligationId;
		$reason       = is_string( $reason ) ? trim( $reason ) : '';
		if ( $reason === '' || strlen( $reason ) > 190 ) {
			return CommercialResult::fail( SettlementVocabulary::ERR_INVALID_REASON, 'reason' );
		}
		if ( $this->gateway->readCommission( $obligationId ) === null ) {
			return CommercialResult::fail( SettlementVocabulary::ERR_UNKNOWN_OBLIGATION, 'obligation' );
		}

		$leaseName = self::LEASE_OBLIGATION_PREFIX . $obligationId;
		$lease     = $this->acquireLease( $leaseName );
		if ( $lease['state'] === 'busy' ) {
			return CommercialResult::fail( SettlementVocabulary::ERR_LEASE_BUSY, 'obligation_lease' );
		}
		if ( $lease['state'] !== 'held' ) {
			return CommercialResult::fail( SettlementVocabulary::ERR_LEASE_UNAVAILABLE, 'obligation_lease' );
		}

		try {
			if ( $this->hasOpenHold( $this->gateway->readCommissionSettlement( $obligationId ) ) ) {
				return CommercialResult::fail( SettlementVocabulary::ERR_HOLD_EXISTS, 'hold' );
			}

			$this->appendRawSettlementEntry( $obligationId, [
				'at'     => (int) $this->gateway->currentTime(),
				'action' => 'hold',
				'batch'  => 0,
				'state'  => 'hold',
				'reason' => $reason,
				'actor'  => (int) $actorId,
			] );
			$this->publish( SettlementVocabulary::EVENT_HOLD_SET, [
				'obligation' => $obligationId,
				'actor'      => (int) $actorId,
			] );

			return CommercialResult::ok( [ 'obligation' => $obligationId, 'action' => 'hold_set' ] );
		} finally {
			$this->releaseLease( $lease['db'], $leaseName );
		}
	}

	/**
	 * Release an open settlement hold (admin-only; append-only).
	 *
	 * @param int    $obligationId
	 * @param int    $actorId
	 * @param string $note
	 * @return CommercialResult
	 */
	public function releaseHold( $obligationId, $actorId, $note = '' ) {
		if ( ! $this->requireAdmin( $actorId ) ) {
			return CommercialResult::fail( SettlementVocabulary::ERR_FORBIDDEN, 'actor' );
		}
		$obligationId = (int) $obligationId;
		$note         = is_string( $note ) ? trim( $note ) : '';
		if ( $this->gateway->readCommission( $obligationId ) === null ) {
			return CommercialResult::fail( SettlementVocabulary::ERR_UNKNOWN_OBLIGATION, 'obligation' );
		}

		$leaseName = self::LEASE_OBLIGATION_PREFIX . $obligationId;
		$lease     = $this->acquireLease( $leaseName );
		if ( $lease['state'] === 'busy' ) {
			return CommercialResult::fail( SettlementVocabulary::ERR_LEASE_BUSY, 'obligation_lease' );
		}
		if ( $lease['state'] !== 'held' ) {
			return CommercialResult::fail( SettlementVocabulary::ERR_LEASE_UNAVAILABLE, 'obligation_lease' );
		}

		try {
			if ( ! $this->hasOpenHold( $this->gateway->readCommissionSettlement( $obligationId ) ) ) {
				return CommercialResult::fail( SettlementVocabulary::ERR_NO_OPEN_HOLD, 'hold' );
			}

			$this->appendRawSettlementEntry( $obligationId, [
				'at'     => (int) $this->gateway->currentTime(),
				'action' => 'hold_released',
				'batch'  => 0,
				'state'  => 'hold_released',
				'reason' => $note,
				'actor'  => (int) $actorId,
			] );
			$this->publish( SettlementVocabulary::EVENT_HOLD_RELEASED, [
				'obligation' => $obligationId,
				'actor'      => (int) $actorId,
			] );

			return CommercialResult::ok( [ 'obligation' => $obligationId, 'action' => 'hold_released' ] );
		} finally {
			$this->releaseLease( $lease['db'], $leaseName );
		}
	}

	/* ==================================================================
	 * Read surfaces (admin / detail)
	 * ================================================================== */

	/**
	 * Batch detail: batch + allocations.
	 *
	 * @param int $batchId
	 * @return array<string, mixed>|null
	 */
	public function batchDetail( $batchId ) {
		$batch = $this->gateway->readBatch( $batchId );
		if ( $batch === null ) {
			return null;
		}

		$allocations = [];
		foreach ( $this->gateway->listAllocationIds( [ 'batch' => $batchId ] ) as $allocId ) {
			$allocation = $this->gateway->readAllocation( $allocId );
			if ( $allocation !== null ) {
				$allocations[] = $allocation;
			}
		}

		return [ 'batch' => $batch, 'allocations' => $allocations ];
	}

	/**
	 * @param array<string, mixed> $filters
	 * @return array<int, array<string, mixed>>
	 */
	public function listBatches( array $filters ) {
		$out = [];
		foreach ( $this->gateway->listBatchIds( $filters ) as $id ) {
			$batch = $this->gateway->readBatch( $id );
			if ( $batch !== null ) {
				$out[] = $batch;
			}
		}

		return $out;
	}

	/**
	 * The durable payable balance of ONE beneficiary (read-only exact
	 * rollup over the posted Journal lines). Returns the SIGNED minor
	 * unit structure, or null when the durable boundary is unavailable.
	 *
	 * @param string $beneficiaryType
	 * @param int    $beneficiary
	 * @param string $currency
	 * @return array{minor:string, negative:bool}|null
	 */
	public function beneficiaryBalanceMinor( $beneficiaryType, $beneficiary, $currency ) {
		$db = $this->durableDb();
		if ( $db === null ) {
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
				[ $currency, FinancialChartOfAccounts::BENEFICIARY_PAYABLE, (string) $beneficiaryType, (string) (int) $beneficiary ]
			);
		} catch ( \Throwable $storageFailure ) {
			return null;
		}
		if ( count( $rows ) !== 1 || ! isset( $rows[0]['balance'] ) ) {
			return null;
		}

		return self::signedDecimalToMinor( (string) $rows[0]['balance'], $exponent );
	}

	/* ==================================================================
	 * Durable reads + availability
	 * ================================================================== */

	/**
	 * @return FinancialDbInterface|null
	 */
	private function durableDb() {
		if ( ! is_callable( $this->durableProvider ) ) {
			return null;
		}

		try {
			$db = call_user_func( $this->durableProvider );
		} catch ( \Throwable $providerFailure ) {
			return null;
		}

		return $db instanceof FinancialDbInterface ? $db : null;
	}

	/**
	 * Verify the durable registration posting of ONE obligation:
	 * committed engine record for the registration key + posted Journal
	 * entry + beneficiary_payable credit line for the party. The
	 * subledger identity filter uses the obligation's OWN beneficiary
	 * type (never a guessed one); when the identity itself is unknown
	 * the line-level proof cannot be established and the check fails.
	 *
	 * @param int         $obligationId
	 * @param int         $partyId
	 * @param string      $currency
	 * @param string|null $beneficiaryType
	 * @return bool|null true=verified, false=not posted, null=durable
	 *                   boundary unavailable (fail-closed at the caller).
	 */
	private function verifyDurablePosting( $obligationId, $partyId, $currency, $beneficiaryType ) {
		$db = $this->durableDb();
		if ( $db === null || $beneficiaryType === null ) {
			return null;
		}

		$prefix = $db->prefix();
		$key    = 'comm' . (int) $obligationId;

		try {
			$rows = $db->query(
				'SELECT e.entry_uid FROM ' . $prefix . 'sma_financial_records r'
				. ' INNER JOIN ' . $prefix . 'sma_financial_journal_entries e ON e.source_attempt_uid = r.attempt_uid'
				. ' WHERE r.idempotency_key = ? AND r.status = \'committed\''
				. ' AND e.status = \'posted\' AND e.currency = ?'
				. ' AND EXISTS (SELECT 1 FROM ' . $prefix . 'sma_financial_journal_lines l'
				. '   WHERE l.entry_uid = e.entry_uid AND l.account_code = ?'
				. '   AND l.direction = \'credit\' AND l.subledger_type = ?'
				. '   AND l.beneficiary_ref = ?)',
				[ $key, $currency, FinancialChartOfAccounts::BENEFICIARY_PAYABLE, (string) $beneficiaryType, (string) $partyId ]
			);
		} catch ( \Throwable $storageFailure ) {
			return null;
		}

		return count( $rows ) >= 1;
	}

	/**
	 * Availability for ONE beneficiary: durable payable balance − every
	 * OTHER active allocation (calculated | reserved | ready) across all
	 * batches. The caller holds the beneficiary lease.
	 *
	 * @param string $beneficiaryType
	 * @param int    $beneficiary
	 * @param string $currency
	 * @param int    $excludeBatchId Allocations of THIS batch are excluded
	 *                               (the caller adds its own total).
	 * @return array{balance:string, reserved:string, available:string}|null
	 */
	private function availableForBeneficiary( $beneficiaryType, $beneficiary, $currency, $excludeBatchId ) {
		$balance = $this->beneficiaryBalanceMinor( $beneficiaryType, $beneficiary, $currency );
		if ( $balance === null ) {
			return null;
		}

		$exponent = FinancialCurrencies::exponent( $currency );

		// A negative payable (decrease adjustments / over-reversal)
		// leaves NOTHING available — the refund/adjustment reflection
		// rule (never a settlement from a negative balance).
		$balanceMinor = $balance['negative'] ? '0' : $balance['minor'];

		$reservedMinor = '0';
		foreach ( $this->gateway->listAllocationIds( [
			'beneficiaryType' => $beneficiaryType,
			'beneficiary'     => $beneficiary,
		] ) as $allocId ) {
			$alloc = $this->gateway->readAllocation( $allocId );
			if ( $alloc === null
				|| (string) $alloc['currency'] !== $currency
				|| (int) $alloc['batch'] === (int) $excludeBatchId ) {
				continue;
			}
			if ( ! in_array( (string) $alloc['state'], [
				SettlementVocabulary::ALLOC_CALCULATED,
				SettlementVocabulary::ALLOC_RESERVED,
				SettlementVocabulary::ALLOC_READY,
			], true ) ) {
				continue;
			}

			$minor = FinancialCurrencies::amountMinorUnits( $currency, (string) $alloc['amount'] );
			if ( $minor === null ) {
				// Corrupt allocation amount: fail-closed (never guessed).
				return null;
			}
			$reservedMinor = FinancialCurrencies::addIntegerStrings( $reservedMinor, $minor );
		}

		$availableMinor = FinancialAmount::compareIntegerStrings( $balanceMinor, $reservedMinor ) >= 0
			? FinancialAmount::subIntegerStrings( $balanceMinor, $reservedMinor )
			: '0';

		return [
			'balance'        => FinancialCurrencies::minorUnitsToCanonical( $balanceMinor, $exponent ),
			'reserved'       => FinancialCurrencies::minorUnitsToCanonical( $reservedMinor, $exponent ),
			'available'      => FinancialCurrencies::minorUnitsToCanonical( $availableMinor, $exponent ),
			'balanceMinor'   => $balanceMinor,
			'availableMinor' => $availableMinor,
		];
	}

	/* ==================================================================
	 * Settlement-list primitives (obligation side)
	 * ================================================================== */

	/**
	 * Append ONE settlement entry (serialized by the caller's
	 * per-obligation lease). Returns the seq, or null when the list
	 * could not be persisted.
	 *
	 * @param int    $obligationId
	 * @param string $action MEMBER_* marker
	 * @param int    $batchId
	 * @param string $state
	 * @param string $amount
	 * @param int    $actorId
	 * @return int|null
	 */
	private function appendSettlementEntry( $obligationId, $action, $batchId, $state, $amount, $actorId ) {
		$persisted = $this->appendRawSettlementEntry( $obligationId, [
			'at'     => (int) $this->gateway->currentTime(),
			'action' => (string) $action,
			'batch'  => (int) $batchId,
			'state'  => (string) $state,
			'amount' => (string) $amount,
			'actor'  => (int) $actorId,
		] );

		return $persisted !== null ? (int) $persisted['seq'] : null;
	}

	/**
	 * @param int   $obligationId
	 * @param array $entry Entry WITHOUT seq (assigned here).
	 * @return array|null The persisted entry (with seq), null on failure.
	 */
	private function appendRawSettlementEntry( $obligationId, array $entry ) {
		$list = $this->gateway->readCommissionSettlement( $obligationId );
		$entry['seq'] = count( $list ) + 1;
		$list[]       = $entry;

		return $this->gateway->writeCommissionSettlement( $obligationId, $list ) ? $entry : null;
	}

	/**
	 * Whether the settlement list holds an OPEN hold (a hold without a
	 * later release).
	 *
	 * @param array<int, array<string, mixed>> $list
	 * @return bool
	 */
	private function hasOpenHold( array $list ) {
		$open = false;
		foreach ( $list as $entry ) {
			$action = isset( $entry['action'] ) ? (string) $entry['action'] : '';
			if ( $action === 'hold' ) {
				$open = true;
			}
			if ( $action === 'hold_released' ) {
				$open = false;
			}
		}

		return $open;
	}

	/**
	 * Membership map of the settlement list: latest entry per batch.
	 *
	 * @param array<int, array<string, mixed>> $list
	 * @return array<int, array<string, mixed>> batch => latest entry.
	 */
	private function membershipMap( array $list ) {
		$latest = [];
		foreach ( $list as $entry ) {
			$batch = isset( $entry['batch'] ) ? (int) $entry['batch'] : 0;
			if ( $batch < 1 ) {
				continue;
			}
			$latest[ $batch ] = $entry;
		}

		return $latest;
	}

	/**
	 * Membership status summary: any ACTIVE membership.
	 *
	 * @param array<int, array<string, mixed>> $list
	 * @return array{active:bool}
	 */
	private function membershipState( array $list ) {
		$active      = false;
		$activeBatch = null;
		foreach ( $this->membershipMap( $list ) as $batchId => $entry ) {
			$action = isset( $entry['action'] ) ? (string) $entry['action'] : '';
			$state  = isset( $entry['state'] ) ? (string) $entry['state'] : '';
			if ( $action === SettlementVocabulary::MEMBER_JOINED ) {
				$active      = true;
				$activeBatch = (int) $batchId;
			}
			if ( $action === SettlementVocabulary::MEMBER_STATE
				&& SettlementVocabulary::inVocabulary( $state, SettlementVocabulary::activeBatchStatuses() ) ) {
				$active      = true;
				$activeBatch = (int) $batchId;
			}
		}

		return [ 'active' => $active, 'batch' => $activeBatch ];
	}

	/**
	 * The binding entry of ONE obligation for ONE batch (latest), or
	 * null when the obligation is not (or no longer) bound to it.
	 *
	 * @param int $obligationId
	 * @param int $batchId
	 * @return array<string, mixed>|null
	 */
	private function bindingFor( $obligationId, $batchId ) {
		$latest = $this->membershipMap( $this->gateway->readCommissionSettlement( $obligationId ) );
		if ( ! isset( $latest[ $batchId ] ) ) {
			return null;
		}

		$entry  = $latest[ $batchId ];
		$action = (string) $entry['action'];
		if ( $action === SettlementVocabulary::MEMBER_LEFT ) {
			return null;
		}

		return $entry;
	}

	/**
	 * Add a roster member (batch meta; caller holds the leases that
	 * serialize the join).
	 *
	 * @param int $batchId
	 * @param int $obligationId
	 * @return void
	 */
	private function addRosterMember( $batchId, $obligationId ) {
		$batch = $this->gateway->readBatch( $batchId );
		if ( $batch === null ) {
			return;
		}
		$members = array_map( 'intval', $batch['members'] );
		if ( ! in_array( (int) $obligationId, $members, true ) ) {
			$members[] = (int) $obligationId;
			$this->gateway->updateBatchMeta( $batchId, [
				CommercialGateway::BATCH_META_MEMBERS => $members,
			] );
		}
	}

	/* ==================================================================
	 * Amount helpers (exact; DEFAULT currency context)
	 * ================================================================== */

	/**
	 * The posting currency: the DEFAULT currency (obligations carry no
	 * currency of their own; no implicit conversion is ever performed —
	 * the established P7.2 rule).
	 *
	 * @param string|null $currency
	 * @return string
	 */
	private function normalizeCurrency( $currency ) {
		$code = FinancialCurrencies::canonicalCurrencyCode( $currency !== null ? $currency : FinancialCurrencies::DEFAULT_CURRENCY );

		return $code !== null ? $code : FinancialCurrencies::DEFAULT_CURRENCY;
	}

	/**
	 * Exact floor(max(0, a − b)) at the currency's minor units. Zero
	 * amounts ('0' | '0.00') are legitimate INPUTS here — the "nothing"
	 * values of the subtraction; the posting-time minimum-one-minor-unit
	 * rule does not apply to a subtraction operand. Not
	 * grammar-representable values fail closed to '0' (never guessed).
	 *
	 * @param string $a
	 * @param string $b
	 * @param string $currency
	 * @return string Canonical decimal string.
	 */
	private static function floorSub( $a, $b, $currency ) {
		$exponent = FinancialCurrencies::exponent( $currency );
		if ( $exponent === null ) {
			return '0';
		}
		$aMinor = self::minorUnitsAllowingZero( (string) $a, $exponent );
		$bMinor = self::minorUnitsAllowingZero( (string) $b, $exponent );
		if ( $aMinor === null || $bMinor === null ) {
			return '0';
		}

		$out = FinancialAmount::compareIntegerStrings( $aMinor, $bMinor ) >= 0
			? FinancialAmount::subIntegerStrings( $aMinor, $bMinor )
			: '0';

		return self::minorToCanonical( $out, $currency );
	}

	/**
	 * Minor units of a grammar-valid decimal string, zero included;
	 * null when the string is not grammar-valid or its scale would be
	 * approximated at the currency's exponent (fail-closed).
	 *
	 * @param string $amount
	 * @param int    $exponent
	 * @return string|null Digit-only minor units.
	 */
	private static function minorUnitsAllowingZero( $amount, $exponent ) {
		if ( preg_match( FinancialCurrencies::AMOUNT_GRAMMAR, $amount ) !== 1 ) {
			return null;
		}
		$parts    = explode( '.', $amount );
		$fraction = isset( $parts[1] ) ? $parts[1] : '';
		if ( strlen( $fraction ) > $exponent ) {
			return null;
		}
		$minor = ltrim( $parts[0] . str_pad( $fraction, $exponent, '0' ), '0' );

		return $minor === '' ? '0' : $minor;
	}

	/**
	 * @param string $minorA
	 * @param string $minorB
	 * @param string $currency
	 * @return int -1 | 0 | 1
	 */
	private static function compareMinor( $minorA, $minorB, $currency ) {
		unset( $currency );
		$minorA = preg_match( '/^[0-9]+$/', (string) $minorA ) === 1 ? (string) $minorA : '0';
		$minorB = preg_match( '/^[0-9]+$/', (string) $minorB ) === 1 ? (string) $minorB : '0';

		return FinancialAmount::compareIntegerStrings( $minorA, $minorB );
	}

	/**
	 * @param string $amount
	 * @param string $currency
	 * @return bool
	 */
	private static function isZero( $amount, $currency ) {
		$minor = FinancialCurrencies::amountMinorUnits( $currency, (string) $amount );

		return $minor === null || FinancialAmount::compareIntegerStrings( $minor, '0' ) === 0;
	}

	/**
	 * @param string $minorUnits
	 * @param string $currency
	 * @return string
	 */
	private static function minorToCanonical( $minorUnits, $currency ) {
		$exponent = FinancialCurrencies::exponent( $currency );
		$out      = FinancialCurrencies::minorUnitsToCanonical( (string) $minorUnits, $exponent );

		return $out !== null ? $out : '0';
	}

	/**
	 * Parse a storage DECIMAL(20,6) rendering (possibly negative) into
	 * signed minor units AT THE CURRENCY'S EXPONENT (the storage scale
	 * is 10^-6; the conversion divides by 10^(6 − exponent) — never
	 * approximated: a non-zero remainder below one minor unit fails
	 * closed, it is never truncated).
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

	/* ==================================================================
	 * Attribution-side reads (dispute, refunds, settled, identity)
	 * ================================================================== */

	/**
	 * Beneficiary subledger type from the obligation's attribution kind
	 * (the SAME derivation the P7.2 refund path uses — one source of
	 * truth, never a second mapping).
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
	 * Unresolved attribution dispute: an UNVOIDED conflict record for
	 * the same (order, product) pair.
	 *
	 * @param int $orderId
	 * @param int $productId
	 * @return bool
	 */
	private function hasUnresolvedDispute( $orderId, $productId ) {
		foreach ( $this->gateway->listAttributionIds( [
			'order'   => $orderId,
			'product' => $productId,
			'kind'    => AttributionVocabulary::KIND_CONFLICT,
		] ) as $conflictId ) {
			$record = $this->gateway->readAttribution( $conflictId );
			if ( $record !== null && (string) $record['status'] !== AttributionVocabulary::ATTR_STATUS_VOIDED ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Unresolved refund split recorded on the obligation.
	 *
	 * @param int $obligationId
	 * @return bool
	 */
	private function hasUnresolvedRefundSplit( $obligationId ) {
		foreach ( $this->gateway->readCommissionRefundAlloc( $obligationId ) as $entry ) {
			if ( is_array( $entry )
				&& isset( $entry['state'] )
				&& (string) $entry['state'] === AttributionVocabulary::REFUND_ALLOC_SPLIT_UNRESOLVED ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Exact total of POSTED refund reversals of the obligation.
	 *
	 * @param int    $obligationId
	 * @param string $currency
	 * @return string|null Null on any unreadable entry (fail-closed).
	 */
	private function postedRefundTotal( $obligationId, $currency ) {
		$total = '0';
		foreach ( $this->gateway->readCommissionRefundAlloc( $obligationId ) as $entry ) {
			if ( ! is_array( $entry ) || ! isset( $entry['state'] ) || (string) $entry['state'] !== AttributionVocabulary::REFUND_ALLOC_POSTED ) {
				continue;
			}
			$minor = FinancialCurrencies::amountMinorUnits( $currency, (string) ( isset( $entry['amount'] ) ? $entry['amount'] : '' ) );
			if ( $minor === null ) {
				return null;
			}
			$total = FinancialCurrencies::addIntegerStrings( $total, $minor );
		}

		return self::minorToCanonical( $total, $currency );
	}

	/**
	 * Exact total already settled (allocations of ready batches and
	 * allocations consumed by a confirmed payment — a paid allocation
	 * is just as consumed as a ready one; the payment NEVER re-opens
	 * eligibility).
	 *
	 * @param int    $obligationId
	 * @param string $currency
	 * @return string|null Null on any unreadable allocation (fail-closed).
	 */
	private function settledTotal( $obligationId, $currency ) {
		$total = '0';
		foreach ( $this->gateway->listAllocationIds( [ 'obligation' => $obligationId ] ) as $allocId ) {
			$alloc = $this->gateway->readAllocation( $allocId );
			if ( $alloc === null ) {
				return null;
			}
			if ( (string) $alloc['state'] !== SettlementVocabulary::ALLOC_READY
				&& (string) $alloc['state'] !== SettlementVocabulary::ALLOC_PAID ) {
				continue;
			}
			$minor = FinancialCurrencies::amountMinorUnits( $currency, (string) $alloc['amount'] );
			if ( $minor === null ) {
				return null;
			}
			$total = FinancialCurrencies::addIntegerStrings( $total, $minor );
		}

		return self::minorToCanonical( $total, $currency );
	}

	/* ==================================================================
	 * Batch internals
	 * ================================================================== */

	/**
	 * @param int   $batchId
	 * @param array $states
	 * @return array<int, array<string, mixed>>
	 */
	private function batchAllocations( $batchId, array $states ) {
		$out = [];
		foreach ( $this->gateway->listAllocationIds( [ 'batch' => $batchId ] ) as $allocId ) {
			$alloc = $this->gateway->readAllocation( $allocId );
			if ( $alloc !== null && in_array( (string) $alloc['state'], $states, true ) ) {
				$out[] = $alloc;
			}
		}

		return $out;
	}

	/**
	 * Mark every CALCULATED allocation of ONE obligation within ONE
	 * batch as dropped (the member left; it must never be reserved).
	 *
	 * @param int $batchId
	 * @param int $obligationId
	 * @return void
	 */
	private function dropCalculatedAllocationsOf( $batchId, $obligationId ) {
		foreach ( $this->gateway->listAllocationIds( [ 'batch' => $batchId, 'obligation' => $obligationId ] ) as $allocId ) {
			$alloc = $this->gateway->readAllocation( $allocId );
			if ( $alloc !== null && (string) $alloc['state'] === SettlementVocabulary::ALLOC_CALCULATED ) {
				$this->gateway->updateAllocationMeta( $allocId, [
					CommercialGateway::ALLOC_META_STATE => SettlementVocabulary::ALLOC_DROPPED,
				] );
			}
		}
	}

	/**
	 * Append the batch history transition entry (validity checked by
	 * the caller via canTransition).
	 *
	 * @param array<string, mixed>|null $batch
	 * @param string $to
	 * @param int    $actorId
	 * @param string $note
	 * @return void
	 */
	private function transitionBatch( $batch, $to, $actorId, $note ) {
		if ( $batch === null ) {
			return;
		}
		$batchId = (int) $batch['id'];
		$from    = (string) $batch['status'];
		$now     = (int) $this->gateway->currentTime();
		$history = is_array( $batch['history'] ) ? $batch['history'] : [];

		$this->gateway->updateBatchMeta( $batchId, [
			CommercialGateway::BATCH_META_STATUS  => (string) $to,
			CommercialGateway::BATCH_META_HISTORY => SettlementVocabulary::historyEntry(
				$history,
				count( $history ) + 1,
				$now,
				$from,
				(string) $to,
				(int) $actorId,
				(string) $note,
				$batchId
			),
		] );
	}

	/**
	 * Fail a batch: allocations released, memberships left.
	 *
	 * @param array<string, mixed>|null $batch
	 * @param int    $actorId
	 * @param string $reason
	 * @return void
	 */
	private function failBatch( $batch, $actorId, $reason ) {
		if ( $batch === null ) {
			return;
		}
		$this->releaseBatchAllocations( (int) $batch['id'], $actorId, SettlementVocabulary::ALLOC_RELEASED );
		foreach ( $batch['members'] as $obligationId ) {
			$binding = $this->bindingFor( (int) $obligationId, (int) $batch['id'] );
			if ( $binding !== null ) {
				$this->appendSettlementEntry( (int) $obligationId, SettlementVocabulary::MEMBER_LEFT, (int) $batch['id'], SettlementVocabulary::BATCH_FAILED, '0', $actorId );
			}
		}
		$this->transitionBatch( $batch, SettlementVocabulary::BATCH_FAILED, $actorId, 'batch_failed:' . $reason );
	}

	/**
	 * Release (or re-open) the allocations of ONE batch.
	 *
	 * @param int    $batchId
	 * @param int    $actorId
	 * @param string $targetState ALLOC_RELEASED | ALLOC_CALCULATED (retry)
	 * @param bool   $keepMemberships True when the memberships must NOT
	 *                                be closed (retry re-derives them).
	 * @return int Released count.
	 */
	private function releaseBatchAllocations( $batchId, $actorId, $targetState, $keepMemberships = false ) {
		$released = 0;
		foreach ( $this->gateway->listAllocationIds( [ 'batch' => $batchId ] ) as $allocId ) {
			$alloc = $this->gateway->readAllocation( $allocId );
			if ( $alloc === null
				|| ! in_array( (string) $alloc['state'], [
					SettlementVocabulary::ALLOC_CALCULATED,
					SettlementVocabulary::ALLOC_RESERVED,
					SettlementVocabulary::ALLOC_READY,
				], true ) ) {
				continue;
			}

			$this->gateway->updateAllocationMeta( $allocId, [
				CommercialGateway::ALLOC_META_STATE => (string) $targetState,
			] );

			if ( ! $keepMemberships ) {
				$this->appendSettlementEntry(
					(int) $alloc['obligation'],
					SettlementVocabulary::MEMBER_LEFT,
					(int) $batchId,
					SettlementVocabulary::BATCH_CANCELLED,
					'0',
					$actorId
				);
			}
			$released++;
		}

		return $released;
	}

	/* ==================================================================
	 * Durable leases (the P7.2 corrective pattern, generalized)
	 * ================================================================== */

	/**
	 * Acquire a site MySQL advisory lease at the DURABLE boundary
	 * (GET_LOCK(?, 0), non-blocking) through the FinancialDbInterface
	 * port — the same session-scoped lease pattern as
	 * FinancialJournalRecovery and the P7.2 refund allocation lease.
	 * The lock serializes the caller's decision across INDEPENDENT
	 * PROCESSES AND DATABASE CONNECTIONS; PHP-level locks are never
	 * relied on.
	 *
	 * @param string $name
	 * @return array{state:string, db:FinancialDbInterface|null}
	 *      state 'held' | 'busy' | 'unavailable'. Unwired construction
	 *      is UNAVAILABLE (fail-closed): production wiring ALWAYS
	 *      supplies the provider, and a settlement decision is never
	 *      taken unserialized.
	 */
	private function acquireLease( $name ) {
		if ( ! is_callable( $this->durableProvider ) ) {
			return [ 'state' => 'unavailable', 'db' => null ];
		}

		try {
			$db = call_user_func( $this->durableProvider );
		} catch ( \Throwable $providerFailure ) {
			return [ 'state' => 'unavailable', 'db' => null ];
		}
		if ( ! $db instanceof FinancialDbInterface ) {
			return [ 'state' => 'unavailable', 'db' => null ];
		}

		try {
			$rows = $db->query( 'SELECT GET_LOCK( ?, 0 ) AS lock_result', array( $this->leaseName( $name ) ) );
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
	 * @param string                    $name
	 * @return void
	 */
	private function releaseLease( $db, $name ) {
		if ( ! $db instanceof FinancialDbInterface ) {
			return;
		}
		try {
			$db->query( 'SELECT RELEASE_LOCK( ? ) AS lock_result', array( $this->leaseName( $name ) ) );
		} catch ( \Throwable $ignored ) {
			// Connection gone: the lease died with it.
		}
	}

	/**
	 * Advisory-lock name (MySQL GET_LOCK names are limited to 64 chars
	 * — oversized names are hashed deterministically, so the name stays
	 * stable per key).
	 *
	 * @param string $name
	 * @return string
	 */
	private function leaseName( $name ) {
		$name = (string) $name;
		if ( strlen( $name ) <= 64 ) {
			return $name;
		}

		return 'sma_settle_' . md5( $name );
	}

	/**
	 * Beneficiary lease name (subledger type + id scope).
	 *
	 * @param string $beneficiaryType
	 * @param int    $beneficiary
	 * @return string
	 */
	private function beneficiaryLeaseName( $beneficiaryType, $beneficiary ) {
		return self::LEASE_BENEFICIARY_PREFIX . $beneficiaryType . '_' . (int) $beneficiary;
	}

	/* ==================================================================
	 * Authorization + events
	 * ================================================================== */

	/**
	 * Admin gate (defense in depth: the REST/admin channel enforces
	 * manage_options + nonce BEFORE this service runs).
	 *
	 * @param int $actorId
	 * @return bool
	 */
	private function requireAdmin( $actorId ) {
		return $this->gateway->userCan( (int) $actorId, 'manage_options' );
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
