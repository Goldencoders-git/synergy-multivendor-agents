<?php
/**
 * Attribution & Commission optional work module (Phase 6).
 *
 * ONE independently-manageable commercial category (`commercial.
 * attribution`, the 4th key of the `sma_commercial_modules` option).
 * Registered + activated ONLY when the owner option enables it, through
 * the established Module Manager interfaces — every Core "manager empty
 * at default boot" pin stays green.
 *
 * Provides TWO claim-bound services (attribution domain + commission
 * domain) and exposes the owner-owned artifacts the boot wiring registers
 * under this module's full id:
 *
 *  - the Financial operation `commercial.attribution.register_commission`
 *    (capability manage_options, fail-closed pre-validator, ids-only
 *    handler data) — registration happens ONLY through the P4.6 engine
 *    module registration surface, never any other path;
 *  - the Notification template `commercial.attribution.attribution_notice`
 *    + triggers — the ONLY non-empty integration with the P4.7 engine;
 *    renderers are owner-owned, ids-only, fail-closed shape (title/body).
 *
 * Attribution ≠ commission ≠ money movement: this module NEVER claims a
 * commission is paid; the furthest lifecycle state it produces is
 * `registered` (a configured-ledger registration record).
 *
 * @package SMA\Commercial\Attribution
 */

namespace SMA\Commercial\Attribution;

use SMA\Commercial\Shared\AgreementVocabulary;
use SMA\Commercial\Shared\CommercialGateway;
use SMA\Core\Contracts\ModuleInterface;
use SMA\Core\Contracts\ModuleManifest;
use SMA\Core\Contracts\ModuleVersion;
use SMA\Core\Contracts\ServiceRegistrationInterface;
use SMA\Core\Events\EventDispatcherInterface;
use SMA\Core\Financial\FinancialOperation;
use SMA\Core\Financial\FinancialOperationRequest;
use SMA\Core\Financial\Durable\FinancialCurrencies;
use SMA\Core\Financial\Durable\FinancialChartOfAccounts;
use SMA\Core\Financial\Durable\FinancialJournalLine;
use SMA\Core\Notifications\NotificationTemplate;
use SMA\Core\Notifications\NotificationTrigger;

final class AttributionModule implements ModuleInterface {

	const ID                 = 'commercial.attribution';
	const SERVICE_ATTRIBUTION = 'commercial.attribution.attribution';
	const SERVICE_COMMISSION  = 'commercial.attribution.commission';
	const SERVICE_REFUND      = 'commercial.attribution.refund';
	const SERVICE_ADJUSTMENT  = 'commercial.attribution.adjustment';

	const FIN_OP_ID          = 'commercial.attribution.register_commission';
	const FIN_CAPABILITY     = 'manage_options';
	const TEMPLATE_ID        = 'commercial.attribution.attribution_notice';
	const TRIGGER_ATTRIBUTION_RECORDED = 'commercial.attribution.trigger.recorded';
	const TRIGGER_COMMISSION_CALCULATED = 'commercial.attribution.trigger.commission';

	/**
	 * @var ModuleManifest|null Memoized.
	 */
	private $manifest;

	/**
	 * @var AttributionService
	 */
	private $attribution;

	/**
	 * @var CommissionService
	 */
	private $commissions;

	/**
	 * @var RefundService P7.2 refund financial integration.
	 */
	private $refunds;

	/**
	 * @var AdjustmentService P7.2 financial adjustments.
	 */
	private $adjustments;

	/**
	 * @var CommercialGateway The WP boundary (shared with all modules).
	 */
	private $gateway;

	/**
	 * @param EventDispatcherInterface $events            Approved P4.3 dispatcher.
	 * @param CommercialGateway        $gateway           The WP boundary (shared).
	 * @param callable|null            $identityProvider  Optional hook-context identity source.
	 * @param callable|null            $financialProvider Optional FinancialEngine source (wiring).
	 * @param callable|null            $leaseProvider     Optional durable-db source for the
	 *      durable advisory leases (wiring; Production wires the
	 *      FinancialWpDbAdapter). P7.4: shared by the refund allocation
	 *      lease AND the Representative funding control — the
	 *      CommissionService registration gate and the AdjustmentService
	 *      Representative-debit gate hold the SAME representative-scoped
	 *      site advisory lock the settlement service uses for the
	 *      representative beneficiary identity (one lock per subledger
	 *      identity across every balance-decreasing operation; see the
	 *      services for the exact name contract).
	 */
	public function __construct( EventDispatcherInterface $events, CommercialGateway $gateway, $identityProvider = null, $financialProvider = null, $leaseProvider = null ) {
		$this->gateway     = $gateway;
		$this->attribution = new AttributionService( $events, $gateway );
		$this->commissions = new CommissionService(
			$events,
			$gateway,
			new CommissionCalculator(),
			$identityProvider,
			$financialProvider,
			$leaseProvider
		);
		$this->refunds     = new RefundService(
			$events,
			$gateway,
			$identityProvider,
			$financialProvider,
			$leaseProvider
		);
		$this->adjustments = new AdjustmentService(
			$events,
			$gateway,
			$identityProvider,
			$financialProvider,
			$leaseProvider
		);
	}

	/**
	 * @return AttributionService
	 */
	public function attribution() {
		return $this->attribution;
	}

	/**
	 * @return CommissionService
	 */
	public function commissions() {
		return $this->commissions;
	}

	/**
	 * @return RefundService
	 */
	public function refundService() {
		return $this->refunds;
	}

	/**
	 * @return AdjustmentService
	 */
	public function adjustmentService() {
		return $this->adjustments;
	}

	/**
	 * @return ModuleManifest
	 */
	public function manifest() {
		if ( $this->manifest === null ) {
			$this->manifest = new ModuleManifest(
				self::ID,
				'Attribution & Commissions',
				new ModuleVersion( '1.0.0' ),
				ModuleManifest::TYPE_SERVICE,
				[], // No cross-module dependencies: composition over the
				// shared CommercialGateway/agreement structures, never a
				// ModuleDependency (the P5 categorization is carried in).
				'Order attribution and contractual commission obligations, executed through the Core Financial boundary.'
			);
		}

		return $this->manifest;
	}

	/**
	 * @return ServiceRegistrationInterface
	 */
	public function providesServices() {
		return new AttributionServiceRegistration(
			$this->attribution,
			$this->commissions,
			$this->refunds,
			$this->adjustments
		);
	}

	/**
	 * @return ExtensionProviderInterface|null
	 */
	public function providesExtensionPoints() {
		return null; // No extension points registered in Phase 6.
	}

	/**
	 * @return EventSubscriberInterface|null
	 */
	public function eventSubscriptions() {
		return null; // This module PUBLISHES ids-only events; the P4.7
		// engine's own subscriber fans them into the registered trigger.
	}

	/**
	 * @return MigratableModuleInterface|null
	 */
	public function migrationOwnership() {
		return null; // WP-native persistence; migration execution stays
		// BLOCKED pending explicit owner authorization.
	}

	/* ------------------------------------------------------------------
	 * Owner-owned engine artifacts (registered by boot wiring via the
	 * engines' OWN module registration surfaces)
	 * ----------------------------------------------------------------- */

	/**
	 * The financial operation performed by THIS module exclusively:
	 * registering a computed commission obligation's ledger record.
	 *
	 * Pre-validator (fail-closed): the context obligation must exist AND
	 * be in `calculated` status. A `registered` obligation reaching the
	 * engine WITHOUT a committed in-process key (cross-restart replay)
	 * is REFUSED — in-process idempotency is never misrepresented as
	 * durable protection.
	 *
	 * P7.2: the executor is the FINANCIAL BOUNDARY — the legacy float
	 * meta amount is converted ONCE here into an exact canonical decimal
	 * string (FinancialAmount, fail-closed on unrepresentable values)
	 * and the beneficiary subledger identity is resolved from the
	 * obligation's attribution record. The durable outcome (T2b
	 * outcome_json) therefore already carries the exact posting inputs,
	 * so the pure Journal mapper and the init-15 recovery pass can
	 * re-derive the entry deterministically (never the handler).
	 *
	 * P7.2 Journal mapper (PURE — no WP calls, no persistence): posts
	 * the registration's double entry. The PAYER decides the funding
	 * side (P7.2 corrective decision, owner-approved):
	 *
	 *   payer=vendor (or a legacy record without a payer field — the
	 *   AgreementTerms default): the platform bears the commission cost,
	 *
	 *     debit  platform_commission_expense  <amount>
	 *     credit beneficiary_payable          <amount>  (receiving
	 *                                          beneficiary subledger)
	 *
	 *   payer=representative: the representative FUNDS a commission
	 *   obligation payable to ANOTHER beneficiary — a payable-to-payable
	 *   transfer between the two subledger identities of the SAME
	 *   account,
	 *
	 *     debit  beneficiary_payable  <amount>  (representative
	 *                                           subledger, ref payer_rep)
	 *     credit beneficiary_payable  <amount>  (receiving beneficiary
	 *                                           subledger)
	 *
	 * Both lines always carry the SAME currency and the EXACT amount.
	 * payer=both is NEVER registered (both_split_unresolved →
	 * pending_funding); if it ever reaches this mapper it is fail-closed
	 * refused. Any unknown payer is fail-closed refused — never guessed.
	 * Fail-closed: unpostable amounts (scale beyond the currency
	 * exponent), unknown beneficiary types and unsupported currencies
	 * throw — the posting is never silently approximated (a defect is
	 * recorded engine-side and recovery re-derives from the same data).
	 *
	 * @return FinancialOperation
	 */
	public function financialOperation() {
		$gateway = $this->gateway;

		$preValidator = static function ( FinancialOperationRequest $request ) use ( $gateway ) {
			$obligation = $gateway->readCommission( (int) $request->contextValue( 'obligation_id' ) );
			if ( $obligation === null ) {
				return 'unknown_obligation';
			}
			if ( (string) $obligation['status'] !== AttributionVocabulary::COMM_STATUS_CALCULATED ) {
				return 'invalid_status_' . (string) $obligation['status'];
			}

			return null; // Accept.
		};

		$executor = static function ( FinancialOperationRequest $request, $attemptUid = null ) use ( $gateway ) {
			$obligation = $gateway->readCommission( (int) $request->contextValue( 'obligation_id' ) );
			if ( $obligation === null ) {
				throw new \RuntimeException( 'commission obligation vanished during execution' );
			}

			// P7.2 financial boundary: exact canonical decimal string,
			// converted ONCE from the legacy float meta (fail-closed).
			$amount = FinancialAmount::fromLegacyAmount( $obligation['amount'] );
			if ( $amount === null ) {
				throw new \RuntimeException( 'commission amount is not representable as an exact decimal string' );
			}

			// Beneficiary subledger identity from the attribution source
			// record (ids only; never names/titles). Unknown kinds are
			// fail-closed at the mapper, never guessed.
			$attribution = $gateway->readAttribution( (int) $obligation['attribution'] );
			$kind        = is_array( $attribution ) ? (string) $attribution['kind'] : '';

			// Ids-only, scalar data contract (≤32 entries, engine-verified).
			$attemptUid = is_string( $attemptUid ) ? $attemptUid : '';
			return [
				'operation'     => 'commission_registered',
				'obligation_id' => (int) $obligation['id'],
				'order_id' => (int) $obligation['order'],
				'product_id'    => (int) $obligation['product'],
				'attribution_id' => (int) $obligation['attribution'],
				'party_id'      => (int) $obligation['party'],
				'level'         => (int) $obligation['level'],
				'agreement_id'  => (int) $obligation['agreement'],
				'amount'        => $amount,
				'beneficiary_type' => $kind,
				'payer'         => (string) $obligation['payer'],
				'payer_vendor' => (int) $obligation['payerVendor'],
				'payer_rep'     => (int) $obligation['payerRep'],
				'mode'          => (string) $obligation['mode'],
				'type'          => (string) $obligation['type'],
				'funding'       => (string) $obligation['funding'],
				'rule_version' => AttributionVocabulary::RULE_VERSION,
				'attempt_uid'  => $attemptUid,
			];
		};

		$journalMapper = static function ( array $contextMap, array $data ) {
			return self::commissionRegistrationEntry( $contextMap, $data );
		};

		return new FinancialOperation(
			self::FIN_OP_ID,
			self::FIN_CAPABILITY,
			$executor,
			$preValidator,
			'Registers a computed commission obligation record in the financial ledger (registration is NOT a payment).',
			FinancialOperation::CLASS_NONE,
			$journalMapper
		);
	}

	/**
	 * P7.2 — the refund financial operation: an INDEPENDENT financial
	 * reversal of (part of) a registered commission obligation's
	 * payable, driven by an actual WooCommerce refund. History is NEVER
	 * edited: the refund posts its OWN compensating Journal entry.
	 *
	 *     debit  beneficiary_payable          <amount>  (subledger)
	 *     credit platform_commission_expense  <amount>
	 *
	 * The exact allocation (proportional floor at the currency minor
	 * units, never over-reversing) is prepared by RefundService into the
	 * request context; the pre-validator re-verifies the obligation is
	 * still `registered`, the refund is readable and the allocation is
	 * an exact positive canonical string. Idempotency: one engine
	 * idempotency key per (refund, obligation) pair (`refund<r>c<comm>`).
	 *
	 * @return FinancialOperation
	 */
	public function refundOperation() {
		$gateway = $this->gateway;

		$preValidator = static function ( FinancialOperationRequest $request ) use ( $gateway ) {
			$obligation = $gateway->readCommission( (int) $request->contextValue( 'obligation_id' ) );
			if ( $obligation === null ) {
				return 'unknown_obligation';
			}
			if ( (string) $obligation['status'] !== AttributionVocabulary::COMM_STATUS_REGISTERED ) {
				return 'invalid_status_' . (string) $obligation['status'];
			}
			if ( $gateway->readRefund( (int) $request->contextValue( 'refund_id' ) ) === null ) {
				return 'unknown_refund';
			}
			$amount = $request->contextValue( 'amount' );
			if ( ! FinancialAmount::isCanonicalPositive( $amount ) ) {
				return 'invalid_amount';
			}
			$type = (string) $request->contextValue( 'beneficiary_type' );
			if ( ! in_array( $type, self::commissionSubledgerTypes(), true ) ) {
				return 'invalid_beneficiary';
			}
			if ( (int) $request->contextValue( 'party_id' ) < 1 ) {
				return 'invalid_beneficiary';
			}
			// P7.4 Representative funding model: the reversal side must
			// mirror the obligation's approved payer. Absent payer = the
			// legacy vendor default (historical data); an unsupported
			// payer or a representative payer without its identity is
			// fail-closed (the mapper would refuse anyway — the engine
			// defect is caught before execution).
			$payer = (string) $request->contextValue( 'payer' );
			if ( $payer === '' ) {
				$payer = AgreementVocabulary::PAYER_VENDOR;
			}
			if ( $payer !== AgreementVocabulary::PAYER_VENDOR
				&& $payer !== AgreementVocabulary::PAYER_REPRESENTATIVE ) {
				return 'unsupported_payer_funding';
			}
			if ( $payer === AgreementVocabulary::PAYER_REPRESENTATIVE
				&& (int) $request->contextValue( 'payer_rep' ) < 1 ) {
				return 'unsupported_payer_funding';
			}

			return null; // Accept.
		};

		$executor = static function ( FinancialOperationRequest $request, $attemptUid = null ) {
			$attemptUid = is_string( $attemptUid ) ? $attemptUid : '';

			return [
				'operation'     => 'commission_refunded',
				'obligation_id' => (int) $request->contextValue( 'obligation_id' ),
				'order_id'      => (int) $request->contextValue( 'order_id' ),
				'refund_id'     => (int) $request->contextValue( 'refund_id' ),
				'party_id'      => (int) $request->contextValue( 'party_id' ),
				'beneficiary_type' => (string) $request->contextValue( 'beneficiary_type' ),
				'amount'        => (string) $request->contextValue( 'amount' ),
				'payer'         => (string) $request->contextValue( 'payer' ),
				'payer_rep'     => (int) $request->contextValue( 'payer_rep' ),
				'payer_vendor'  => (int) $request->contextValue( 'payer_vendor' ),
				'attempt_uid'   => $attemptUid,
			];
		};

		$journalMapper = static function ( array $contextMap, array $data ) {
			return self::refundCompensationEntry( $contextMap, $data );
		};

		return new FinancialOperation(
			AttributionVocabulary::REFUND_FIN_OP_ID,
			self::FIN_CAPABILITY,
			$executor,
			$preValidator,
			'Processes the financial reversal of (part of) a registered commission obligation caused by an actual refund. PAYER-AWARE (P7.4): vendor reversals credit commission expense; representative reversals restore the original funding subledger.',
			FinancialOperation::CLASS_NONE,
			$journalMapper
		);
	}

	/**
	 * P7.2 — the financial adjustment operation: an INDEPENDENT,
	 * traceable positive/negative adjustment of a beneficiary's payable,
	 * always balanced against the code-owned `financial_adjustment`
	 * account. No arbitrary accounts, no runtime chart changes, no hold
	 * bypass (no settlement is performed by an adjustment).
	 *
	 *     increase: debit  financial_adjustment  /  credit beneficiary_payable (subledger)
	 *     decrease: debit  beneficiary_payable (subledger)  /  credit financial_adjustment
	 *
	 * Negative payable balances are allowed and may be offset by future
	 * earnings (approved financial model) — with ONE owner-approved
	 * P7.4 exception: a DECREASE (debit) against the REPRESENTATIVE
	 * subledger is permitted only when the representative's posted
	 * available funding covers it (the representative's payable balance
	 * must never become negative through an authorized debit path).
	 * The AdjustmentService enforces this before the engine executes,
	 * under the shared Representative-scoped advisory lease.
	 *
	 * @return FinancialOperation
	 */
	public function adjustmentOperation() {
		$preValidator = static function ( FinancialOperationRequest $request ) {
			if ( ! FinancialAmount::isCanonicalPositive( $request->contextValue( 'amount' ) ) ) {
				return 'invalid_amount';
			}
			$currency = FinancialCurrencies::canonicalCurrencyCode( $request->contextValue( 'currency' ) );
			if ( $currency === null || ! FinancialCurrencies::isActive( $currency ) ) {
				return 'unsupported_currency';
			}
			$type = (string) $request->contextValue( 'beneficiary_type' );
			if ( ! in_array( $type, FinancialJournalLine::subledgerTypes(), true ) ) {
				return 'invalid_beneficiary';
			}
			if ( (int) $request->contextValue( 'beneficiary' ) < 1 ) {
				return 'invalid_beneficiary';
			}
			if ( ! AttributionVocabulary::inVocabulary(
				(string) $request->contextValue( 'direction' ),
				AttributionVocabulary::ADJUST_DIRECTIONS
			) ) {
				return 'invalid_direction';
			}
			$reason = trim( (string) $request->contextValue( 'reason' ) );
			if ( $reason === '' ) {
				return 'invalid_reason';
			}

			return null; // Accept.
		};

		$executor = static function ( FinancialOperationRequest $request, $attemptUid = null ) {
			$attemptUid = is_string( $attemptUid ) ? $attemptUid : '';

			return [
				'operation'     => 'financial_adjustment',
				'beneficiary_type' => (string) $request->contextValue( 'beneficiary_type' ),
				'beneficiary'   => (int) $request->contextValue( 'beneficiary' ),
				'direction'     => (string) $request->contextValue( 'direction' ),
				'amount'        => (string) $request->contextValue( 'amount' ),
				'currency'      => FinancialCurrencies::canonicalCurrencyCode( $request->contextValue( 'currency' ) ),
				'reason'        => (string) $request->contextValue( 'reason' ),
				'source_kind'   => (string) $request->contextValue( 'source_kind' ),
				'source_ref'    => (string) $request->contextValue( 'source_ref' ),
				'attempt_uid'   => $attemptUid,
			];
		};

		$journalMapper = static function ( array $contextMap, array $data ) {
			return self::adjustmentEntry( $contextMap, $data );
		};

		return new FinancialOperation(
			AttributionVocabulary::ADJUSTMENT_FIN_OP_ID,
			self::FIN_CAPABILITY,
			$executor,
			$preValidator,
			'Records an independent, traceable positive/negative financial adjustment of a beneficiary payable.',
			FinancialOperation::CLASS_NONE,
			$journalMapper
		);
	}

	/* ==================================================================
	 * P7.2 pure Journal mappers (no WP calls, no persistence, no I/O —
	 * deterministic from (contextMap, dataMap) alone, so the init-15
	 * recovery pass can re-derive entries from durable T2b data without
	 * ever re-executing a handler).
	 * ================================================================== */

	/** @var array<string,string> Attribution kinds → approved subledger types. */
	private static $kindSubledgerMap = [
		'affiliate'     => FinancialJournalLine::SUBLEDGER_AFFILIATE,
		'marketer'      => FinancialJournalLine::SUBLEDGER_MARKETER,
		'representative' => FinancialJournalLine::SUBLEDGER_REPRESENTATIVE,
	];

	/**
	 * @return string[] The subledger types a commission beneficiary may carry.
	 */
	public static function commissionSubledgerTypes() {
		return array_values( self::$kindSubledgerMap );
	}

	/**
	 * Registration entry: debit commission expense / credit beneficiary
	 * payable. The currency is the engine context's DEFAULT currency —
	 * obligations carry no currency of their own and NO implicit
	 * conversion is ever performed; the posting validator enforces the
	 * site's allowed set independently (fail-closed).
	 *
	 * @param array<string, mixed> $contextMap Engine-provided context (operation_id, owner, attempt_uid, sequence, idempotency_key, default_currency, allowed_currencies).
	 * @param array<string, mixed> $data       Durable executor data (exact decimal-string amount included).
	 * @return array<string, mixed>|null Null = deterministic "no entry" contract (never used here).
	 * @throws \UnexpectedValueException Fail-closed on unpostable inputs.
	 */
	public static function commissionRegistrationEntry( array $contextMap, array $data ) {
		$amount = isset( $data['amount'] ) && is_string( $data['amount'] ) ? $data['amount'] : '';
		if ( ! FinancialCurrencies::amountIsCanonicalPositive( $amount ) ) {
			throw new \UnexpectedValueException( 'commission journal amount must be an exact positive canonical decimal string' );
		}
		$type = isset( $data['beneficiary_type'] ) ? (string) $data['beneficiary_type'] : '';
		if ( ! isset( self::$kindSubledgerMap[ $type ] ) ) {
			throw new \UnexpectedValueException( 'commission journal beneficiary type is unknown (subledger identity refused)' );
		}
		$partyId = isset( $data['party_id'] ) ? (int) $data['party_id'] : 0;
		if ( $partyId < 1 ) {
			throw new \UnexpectedValueException( 'commission journal party id must be a positive id' );
		}
		$currency = isset( $contextMap['default_currency'] ) ? FinancialCurrencies::canonicalCurrencyCode( $contextMap['default_currency'] ) : null;
		$allowed  = isset( $contextMap['allowed_currencies'] ) && is_array( $contextMap['allowed_currencies'] )
			? $contextMap['allowed_currencies'] : [];
		if ( $currency === null || ! FinancialCurrencies::isActive( $currency ) || ! in_array( $currency, $allowed, true ) ) {
			throw new \UnexpectedValueException( 'commission journal currency must be the allowed default currency' );
		}

		// The payer decides the funding side. Absent payer = the legacy
		// default (AgreementTerms normalizes an absent payer to
		// PAYER_VENDOR) — historical re-derivation never breaks.
		$payer = isset( $data['payer'] ) && is_string( $data['payer'] ) && $data['payer'] !== ''
			? $data['payer'] : AgreementVocabulary::PAYER_VENDOR;
		if ( $payer === AgreementVocabulary::PAYER_BOTH ) {
			// Never registered (both_split_unresolved → pending_funding):
			// reaching this mapper means a broken upstream contract.
			throw new \UnexpectedValueException( 'commission journal payer both is never registered (fail-closed)' );
		}
		if ( $payer !== AgreementVocabulary::PAYER_VENDOR
			&& $payer !== AgreementVocabulary::PAYER_REPRESENTATIVE ) {
			throw new \UnexpectedValueException( 'commission journal payer is unknown (subledger funding side refused)' );
		}

		$obligationId = isset( $data['obligation_id'] ) ? (int) $data['obligation_id'] : 0;
		$orderId      = isset( $data['order_id'] ) ? (int) $data['order_id'] : 0;

		if ( $payer === AgreementVocabulary::PAYER_REPRESENTATIVE ) {
			// The representative FUNDS an obligation payable to another
			// beneficiary: payable → payable between the two subledger
			// identities (same account, same currency, exact amount).
			$payerRep = isset( $data['payer_rep'] ) ? (int) $data['payer_rep'] : 0;
			if ( $payerRep < 1 ) {
				throw new \UnexpectedValueException( 'commission journal representative payer id must be a positive id' );
			}

			return [
				'currency' => $currency,
				'memo'     => 'commission_registered obligation ' . $obligationId . ' order ' . $orderId,
				'lines'    => [
					[
						'account'         => FinancialChartOfAccounts::BENEFICIARY_PAYABLE,
						'direction'       => FinancialJournalLine::DIRECTION_DEBIT,
						'amount'          => $amount,
						'subledger_type'  => self::$kindSubledgerMap['representative'],
						'beneficiary_ref' => (string) $payerRep,
					],
					[
						'account'         => FinancialChartOfAccounts::BENEFICIARY_PAYABLE,
						'direction'       => FinancialJournalLine::DIRECTION_CREDIT,
						'amount'          => $amount,
						'subledger_type'  => self::$kindSubledgerMap[ $type ],
						'beneficiary_ref' => (string) $partyId,
					],
				],
			];
		}

		return [
			'currency' => $currency,
			'memo'     => 'commission_registered obligation ' . $obligationId . ' order ' . $orderId,
			'lines'    => [
				[
					'account'   => FinancialChartOfAccounts::PLATFORM_COMMISSION_EXPENSE,
					'direction' => FinancialJournalLine::DIRECTION_DEBIT,
					'amount'    => $amount,
				],
				[
					'account'         => FinancialChartOfAccounts::BENEFICIARY_PAYABLE,
					'direction'       => FinancialJournalLine::DIRECTION_CREDIT,
					'amount'          => $amount,
					'subledger_type'  => self::$kindSubledgerMap[ $type ],
					'beneficiary_ref' => (string) $partyId,
				],
			],
		];
	}

	/**
	 * Refund compensation entry (PAYER-AWARE, owner-approved P7.4
	 * Representative funding model, 2026-11-15): the reversal mirrors
	 * the ORIGINAL registration funding side of the reversed share
	 * (partial or full), posted as an INDEPENDENT immutable entry
	 * (history is never edited).
	 *
	 *   payer=vendor         → debit  beneficiary_payable (beneficiary)
	 *                          credit platform_commission_expense
	 *                          (the exact mirror of the expense-funded
	 *                          registration; vendor accounting is
	 *                          UNCHANGED).
	 *   payer=representative → debit  beneficiary_payable (beneficiary)
	 *                          credit beneficiary_payable under the
	 *                          ORIGINAL representative's subledger
	 *                          (payer_rep) — the funding allocation is
	 *                          RESTORED, bounded by the caller's
	 *                          cumulative guard (never more than the
	 *                          remaining refundable share, never more
	 *                          than the original funding debit, once
	 *                          per durable refund/obligation pair).
	 *
	 * An absent payer = the legacy vendor default (historical
	 * re-derivation never breaks). payer=both is never registered and
	 * is refused here fail-closed.
	 *
	 * @param array<string, mixed> $contextMap
	 * @param array<string, mixed> $data
	 * @return array<string, mixed>
	 * @throws \UnexpectedValueException Fail-closed on unpostable inputs.
	 */
	public static function refundCompensationEntry( array $contextMap, array $data ) {
		$amount = isset( $data['amount'] ) && is_string( $data['amount'] ) ? $data['amount'] : '';
		if ( ! FinancialCurrencies::amountIsCanonicalPositive( $amount ) ) {
			throw new \UnexpectedValueException( 'refund journal amount must be an exact positive canonical decimal string' );
		}
		$type = isset( $data['beneficiary_type'] ) ? (string) $data['beneficiary_type'] : '';
		if ( ! isset( self::$kindSubledgerMap[ $type ] ) ) {
			throw new \UnexpectedValueException( 'refund journal beneficiary type is unknown (subledger identity refused)' );
		}
		$partyId = isset( $data['party_id'] ) ? (int) $data['party_id'] : 0;
		if ( $partyId < 1 ) {
			throw new \UnexpectedValueException( 'refund journal party id must be a positive id' );
		}
		$currency = isset( $contextMap['default_currency'] ) ? FinancialCurrencies::canonicalCurrencyCode( $contextMap['default_currency'] ) : null;
		$allowed  = isset( $contextMap['allowed_currencies'] ) && is_array( $contextMap['allowed_currencies'] )
			? $contextMap['allowed_currencies'] : [];
		if ( $currency === null || ! FinancialCurrencies::isActive( $currency ) || ! in_array( $currency, $allowed, true ) ) {
			throw new \UnexpectedValueException( 'refund journal currency must be the allowed default currency' );
		}

		$obligationId = isset( $data['obligation_id'] ) ? (int) $data['obligation_id'] : 0;
		$refundId     = isset( $data['refund_id'] ) ? (int) $data['refund_id'] : 0;

		// The payer decides the REVERSAL side — the mirror of the
		// original registration funding. Absent payer = the legacy
		// vendor default (historical re-derivation never breaks).
		$payer = isset( $data['payer'] ) && is_string( $data['payer'] ) && $data['payer'] !== ''
			? $data['payer'] : AgreementVocabulary::PAYER_VENDOR;
		if ( $payer === AgreementVocabulary::PAYER_BOTH ) {
			// Never registered (both_split_unresolved → pending_funding):
			// reaching this mapper means a broken upstream contract.
			throw new \UnexpectedValueException( 'refund journal payer both is never registered (fail-closed)' );
		}
		if ( $payer !== AgreementVocabulary::PAYER_VENDOR
			&& $payer !== AgreementVocabulary::PAYER_REPRESENTATIVE ) {
			throw new \UnexpectedValueException( 'refund journal payer is unknown (reversal funding side refused)' );
		}

		if ( $payer === AgreementVocabulary::PAYER_REPRESENTATIVE ) {
			// The representative FUNDED the obligation: the refund
			// restores the representative's funding position (payable →
			// payable between the two subledger identities, same
			// account, same currency, exact amount).
			$payerRep = isset( $data['payer_rep'] ) ? (int) $data['payer_rep'] : 0;
			if ( $payerRep < 1 ) {
				throw new \UnexpectedValueException( 'refund journal representative payer id must be a positive id' );
			}

			return [
				'currency' => $currency,
				'memo'     => 'refund_processed refund ' . $refundId . ' obligation ' . $obligationId . ' payer_rep ' . $payerRep,
				'lines'    => [
					[
						'account'         => FinancialChartOfAccounts::BENEFICIARY_PAYABLE,
						'direction'       => FinancialJournalLine::DIRECTION_DEBIT,
						'amount'          => $amount,
						'subledger_type'  => self::$kindSubledgerMap[ $type ],
						'beneficiary_ref' => (string) $partyId,
					],
					[
						'account'         => FinancialChartOfAccounts::BENEFICIARY_PAYABLE,
						'direction'       => FinancialJournalLine::DIRECTION_CREDIT,
						'amount'          => $amount,
						'subledger_type'  => self::$kindSubledgerMap['representative'],
						'beneficiary_ref' => (string) $payerRep,
					],
				],
			];
		}

		return [
			'currency' => $currency,
			'memo'     => 'refund_processed refund ' . $refundId . ' obligation ' . $obligationId,
			'lines'    => [
				[
					'account'         => FinancialChartOfAccounts::BENEFICIARY_PAYABLE,
					'direction'       => FinancialJournalLine::DIRECTION_DEBIT,
					'amount'          => $amount,
					'subledger_type'  => self::$kindSubledgerMap[ $type ],
					'beneficiary_ref' => (string) $partyId,
				],
				[
					'account'   => FinancialChartOfAccounts::PLATFORM_COMMISSION_EXPENSE,
					'direction' => FinancialJournalLine::DIRECTION_CREDIT,
					'amount'    => $amount,
				],
			],
		];
	}

	/**
	 * Adjustment entry: the payable moves against the code-owned
	 * `financial_adjustment` account (never an arbitrary account; the
	 * Chart of Accounts stays closed).
	 *
	 * @param array<string, mixed> $contextMap
	 * @param array<string, mixed> $data
	 * @return array<string, mixed>
	 * @throws \UnexpectedValueException Fail-closed on unpostable inputs.
	 */
	public static function adjustmentEntry( array $contextMap, array $data ) {
		$amount = isset( $data['amount'] ) && is_string( $data['amount'] ) ? $data['amount'] : '';
		if ( ! FinancialCurrencies::amountIsCanonicalPositive( $amount ) ) {
			throw new \UnexpectedValueException( 'adjustment journal amount must be an exact positive canonical decimal string' );
		}
		$type = isset( $data['beneficiary_type'] ) && is_string( $data['beneficiary_type'] ) ? $data['beneficiary_type'] : '';
		if ( ! in_array( $type, FinancialJournalLine::subledgerTypes(), true ) ) {
			throw new \UnexpectedValueException( 'adjustment journal beneficiary type must be one of the four approved subledger types' );
		}
		$beneficiary = isset( $data['beneficiary'] ) ? (int) $data['beneficiary'] : 0;
		if ( $beneficiary < 1 ) {
			throw new \UnexpectedValueException( 'adjustment journal beneficiary must be a positive id' );
		}
		$currency = isset( $data['currency'] ) && is_string( $data['currency'] ) ? FinancialCurrencies::canonicalCurrencyCode( $data['currency'] ) : null;
		$allowed  = isset( $contextMap['allowed_currencies'] ) && is_array( $contextMap['allowed_currencies'] )
			? $contextMap['allowed_currencies'] : [];
		if ( $currency === null || ! FinancialCurrencies::isActive( $currency ) || ! in_array( $currency, $allowed, true ) ) {
			throw new \UnexpectedValueException( 'adjustment journal currency must be an active allowed currency' );
		}
		$direction = isset( $data['direction'] ) ? (string) $data['direction'] : '';
		if ( ! AttributionVocabulary::inVocabulary( $direction, AttributionVocabulary::ADJUST_DIRECTIONS ) ) {
			throw new \UnexpectedValueException( 'adjustment journal direction must be increase or decrease' );
		}

		$reason = isset( $data['reason'] ) && is_string( $data['reason'] ) ? trim( $data['reason'] ) : '';
		if ( $reason === '' ) {
			throw new \UnexpectedValueException( 'adjustment journal requires a non-empty reason' );
		}
		// Memo budget: ids + narration, at most 190 characters.
		$sourceRef = isset( $data['source_ref'] ) && is_string( $data['source_ref'] ) ? $data['source_ref'] : '';
		$memo      = 'financial_adjustment ' . $direction . ' ' . $type . ':' . $beneficiary
			. ( $sourceRef !== '' ? ' ref:' . $sourceRef : '' )
			. ( $reason !== '' ? ' — ' . $reason : '' );
		$memo = self::truncateMemo( $memo, 190 );

		$isIncrease = $direction === AttributionVocabulary::ADJUST_DIRECTION_INCREASE;

		return [
			'currency' => $currency,
			'memo'     => $memo,
			'lines'    => $isIncrease
				? [
					[
						'account'   => FinancialChartOfAccounts::FINANCIAL_ADJUSTMENT,
						'direction' => FinancialJournalLine::DIRECTION_DEBIT,
						'amount'    => $amount,
					],
					[
						'account'         => FinancialChartOfAccounts::BENEFICIARY_PAYABLE,
						'direction'       => FinancialJournalLine::DIRECTION_CREDIT,
						'amount'          => $amount,
						'subledger_type'  => $type,
						'beneficiary_ref' => (string) $beneficiary,
					],
				]
				: [
					[
						'account'         => FinancialChartOfAccounts::BENEFICIARY_PAYABLE,
						'direction'       => FinancialJournalLine::DIRECTION_DEBIT,
						'amount'          => $amount,
						'subledger_type'  => $type,
						'beneficiary_ref' => (string) $beneficiary,
					],
					[
						'account'   => FinancialChartOfAccounts::FINANCIAL_ADJUSTMENT,
						'direction' => FinancialJournalLine::DIRECTION_CREDIT,
						'amount'    => $amount,
					],
				],
		];
	}

	/**
	 * Memo truncation at a character budget (UTF-8 aware with a byte
	 * fallback, mirroring the entry VO's conservative counting).
	 *
	 * @param string $memo
	 * @param int    $maxChars
	 * @return string
	 */
	private static function truncateMemo( $memo, $maxChars ) {
		if ( function_exists( 'mb_strlen' ) && function_exists( 'mb_substr' ) ) {
			return mb_strlen( $memo, 'UTF-8' ) > $maxChars ? mb_substr( $memo, 0, $maxChars, 'UTF-8' ) : $memo;
		}

		return strlen( $memo ) > $maxChars ? substr( $memo, 0, $maxChars ) : $memo;
	}

	/**
	 * The module's notification template (owner-owned renderer,
	 * ids-only output, structural title/body contract).
	 *
	 * @return NotificationTemplate
	 */
	public function notificationTemplate() {
		$renderer = static function ( $eventName, array $payload ) {
			$ids = [];
			foreach ( [ 'order', 'attribution', 'conflict', 'commission', 'party', 'refund', 'product' ] as $key ) {
				if ( isset( $payload[ $key ] ) && is_scalar( $payload[ $key ] ) ) {
					$ids[ $key ] = (int) $payload[ $key ];
				}
			}

			$parts = [];
			foreach ( $ids as $key => $value ) {
				$parts[] = $key . '=' . $value;
			}
			$body = 'event=' . (string) $eventName;

			return [
				'title' => 'Commercial attribution notice: ' . (string) $eventName,
				'body'  => $body === '' ? 'ids-only' : $body . ( $parts === [] ? '' : ' ids: ' . implode( ' ', $parts ) ),
			];
		};

		return new NotificationTemplate(
			self::TEMPLATE_ID,
			$renderer,
			'Ids-only attribution/commission lifecycle notice (never any participant name or amount semantics beyond recorded ids).'
		);
	}

	/**
	 * @return NotificationTrigger[]
	 */
	public function notificationTriggers() {
		return [
			new NotificationTrigger(
				self::TRIGGER_ATTRIBUTION_RECORDED,
				AttributionVocabulary::EVENT_ATTRIBUTION_RECORDED,
				self::TEMPLATE_ID
			),
			new NotificationTrigger(
				self::TRIGGER_COMMISSION_CALCULATED,
				AttributionVocabulary::EVENT_COMMISSION_CALCULATED,
				self::TEMPLATE_ID
			),
		];
	}
}
