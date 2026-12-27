<?php
/**
 * Settlement & Allocation optional work module (Phases 7.3 + 7.4).
 *
 * ONE independently-manageable commercial category (`commercial.
 * settlement`, the 5th key of the `sma_commercial_modules` option).
 * Registered + activated ONLY when the owner option enables it, through
 * the established Module Manager interfaces — every Core "manager empty
 * at default boot" pin stays green.
 *
 * Claims ONE service (the settlement domain engine) and registers ONE
 * financial artifact:
 *
 *  - P7.3 prepared settlements UP TO the approval/payment boundary.
 *    P7.4 (owner-authorized) continues that lifecycle: managerial
 *    approval, provider-neutral payment execution through the
 *    PaymentAdapterInterface (the shipped adapter is the isolated,
 *    network-free TestPaymentAdapter — real provider execution is
 *    BLOCKED / NOT EXECUTED pending an owner provider/credential
 *    decision), bounded safe retry, typed callbacks with a durable
 *    replay ledger, and typed reconciliation.
 *  - The module registers exactly ONE financial operation through the
 *    engine's own claim-bound module surface: the settlement PAYOUT
 *    posting (debit beneficiary_payable / credit platform_cash — the
 *    approved closed chart, no new account). ONE Journal entry per
 *    logical batch payment, ever, under the payment's stable
 *    idempotency key.
 *  - The module PUBLISHES ids-only events through the approved P4.3
 *    dispatcher (P7.3 batch/hold events + the P7.4 approval/payment/
 *    reconciliation events); per the P4.7 contract the owner wires any
 *    trigger mapping — this module registers no Notification template.
 *
 * Its durability model is the P7.2 corrective pattern: read-only exact
 * consistency checks plus site MySQL advisory leases at the DURABLE
 * boundary through the FinancialDbInterface port. When the durable
 * boundary is unwired, every eligibility and reservation decision
 * FAILS CLOSED (typed `durable_boundary_unavailable` /
 * `lease_unavailable`) — never an unserialized allocation.
 *
 * @package SMA\Commercial\Settlement
 */

namespace SMA\Commercial\Settlement;

use SMA\Core\Contracts\EventSubscriberInterface;
use SMA\Core\Contracts\ExtensionProviderInterface;
use SMA\Core\Contracts\MigratableModuleInterface;
use SMA\Core\Contracts\ModuleManifest;
use SMA\Core\Contracts\ModuleVersion;
use SMA\Core\Contracts\ServiceRegistrationInterface;
use SMA\Core\Events\EventDispatcherInterface;
use SMA\Commercial\Shared\AgreementVocabulary;
use SMA\Commercial\Shared\CommercialGateway;
use SMA\Core\Financial\Durable\FinancialChartOfAccounts;
use SMA\Core\Financial\Durable\FinancialCurrencies;
use SMA\Core\Financial\Durable\FinancialJournalLine;
use SMA\Core\Financial\FinancialOperation;
use SMA\Core\Financial\FinancialOperationRequest;

final class SettlementModule implements \SMA\Core\Contracts\ModuleInterface {

	const ID = 'commercial.settlement';

	/** Payout posting capability (the established financial gate). */
	const PAYOUT_CAPABILITY = 'manage_options';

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
	 *      durable boundary is unavailable and every decision FAILS
	 *      CLOSED.
	 */
	private $durableProvider;

	/**
	 * @var callable|null fn(): FinancialEngine|null The P4.6 boundary
	 *      for the payout posting (wiring; null = payout success fails
	 *      closed to reconciliation_required — never a Ledger bypass).
	 */
	private $financialProvider;

	/**
	 * @var callable|null fn(): IdentityInterface|null Hook-context
	 *      identity for the payout posting.
	 */
	private $identityProvider;

	/**
	 * @var PaymentAdapterInterface|null The provider-neutral payment
	 *      boundary (wiring; null = payment operations fail closed).
	 */
	private $paymentAdapter;

	/**
	 * @var SettlementService|null Lazy-built engine.
	 */
	private $settlements;

	/**
	 * @var ModuleManifest|null Memoized immutable manifest (the SAME
	 *      instance every call — the ModuleInterface contract).
	 */
	private $manifest;

	/**
	 * @param EventDispatcherInterface|null $events            Approved P4.3 dispatcher.
	 * @param CommercialGateway             $gateway          The WP boundary (shared).
	 * @param callable|null                 $durableProvider  FinancialDbInterface source
	 *      for the settlement leases + durable reads (wiring; Production
	 *      wires the FinancialWpDbAdapter so settlement decisions
	 *      serialize across processes through site MySQL advisory locks).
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
		$this->paymentAdapter    = $paymentAdapter;
	}

	/**
	 * @return SettlementService
	 */
	public function settlementService() {
		if ( $this->settlements === null ) {
			$this->settlements = new SettlementService(
				$this->events,
				$this->gateway,
				$this->durableProvider,
				$this->financialProvider,
				$this->identityProvider,
				$this->paymentAdapter
			);
		}

		return $this->settlements;
	}

	/**
	 * The settlement PAYOUT financial operation (P7.4): ONE Journal
	 * entry per logical batch payment. The CREDIT (funding) side is
	 * PAYER-UNIFIED (owner-approved P7.4 Representative funding model,
	 * 2026-11-15) — for BOTH payers the payout posts:
	 *
	 *     debit  beneficiary_payable  <amount>  (beneficiary subledger)
	 *     credit platform_cash        <amount>
	 *
	 * The earlier payer-aware shape (payer=representative crediting the
	 * representative subledger as a payable-to-payable transfer) was
	 * SUPERSEDED: the representative's funding debit (posted at
	 * registration) stays committed and future representative earnings
	 * restore the balance normally (no reimbursement operation, no new
	 * account). The payer identity REMAINS MANDATORY input
	 * (vendor | representative, with payer_rep/payer_vendor evidence):
	 * it is recorded in the memo for audit traceability and the batch's
	 * uniform payer identity drives the MIXED-PAYER DISPATCH REFUSAL —
	 * an unsupported payer reaching this mapper is an engine defect and
	 * THROWS (fail-closed — never a silent platform_cash charge).
	 *
	 * The established accounting rule over the APPROVED closed chart
	 * (no new account, no runtime chart change): the payout reduces the
	 * beneficiary's payable and is funded from platform_cash.
	 *
	 * Fail-closed: unpostable amounts, unknown beneficiary types,
	 * unsupported currencies and unsupported payers throw (the engine
	 * records a defect; the payment service marks reconciliation-
	 * required — never a silent approximation).
	 *
	 * @return FinancialOperation
	 */
	public function payoutOperation() {
		$preValidator = static function ( FinancialOperationRequest $request ) {
			if ( ! FinancialCurrencies::amountIsCanonicalPositive( $request->contextValue( 'amount' ) ) ) {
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
			if ( (int) $request->contextValue( 'batch_id' ) < 1 ) {
				return 'invalid_batch';
			}
			$payer = (string) $request->contextValue( 'payer' );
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
				'operation'       => 'settlement_payout',
				'batch_id'        => (int) $request->contextValue( 'batch_id' ),
				'amount'          => (string) $request->contextValue( 'amount' ),
				'currency'        => (string) $request->contextValue( 'currency' ),
				'beneficiary_type' => (string) $request->contextValue( 'beneficiary_type' ),
				'beneficiary'     => (int) $request->contextValue( 'beneficiary' ),
				'payer'           => (string) $request->contextValue( 'payer' ),
				'payer_rep'       => (int) $request->contextValue( 'payer_rep' ),
				'payer_vendor'    => (int) $request->contextValue( 'payer_vendor' ),
				'provider'        => (string) $request->contextValue( 'provider' ),
				'provider_ref'    => (string) $request->contextValue( 'provider_ref' ),
				'attempt_uid'     => $attemptUid,
			];
		};

		return new FinancialOperation(
			SettlementVocabulary::PAYOUT_FIN_OP_ID,
			self::PAYOUT_CAPABILITY,
			$executor,
			$preValidator,
			'Posts the payout Journal entry of ONE confirmed settlement batch payment (debit beneficiary_payable; credit platform_cash for BOTH payers — approved P7.4 model; the payer context stays mandatory for traceability and the mixed-payer refusal).',
			FinancialOperation::CLASS_NONE,
			[ self::class, 'payoutPostingEntry' ]
		);
	}

	/**
	 * The payout Journal mapper (engine → Journal entry). PAYER-UNIFIED
	 * POSTING (owner-approved P7.4 Representative funding model,
	 * 2026-11-15): the credit side is ALWAYS platform_cash — the
	 * platform pays the beneficiary using funding attributed to the
	 * payer. For payer=representative this SUPERSEDES the previous
	 * payable-to-payable credit back to the representative subledger;
	 * the representative's funding debit (posted at registration)
	 * stays committed, and future representative earnings restore the
	 * balance normally (no reimbursement operation, no new account).
	 *
	 * The payer identity remains MANDATORY input (vendor |
	 * representative): it is recorded in the memo for audit
	 * traceability and an unsupported payer is still fail-closed
	 * (never a silent platform_cash charge).
	 *
	 * @param array<string, mixed> $contextMap
	 * @param array<string, mixed> $data
	 * @return array<string, mixed>
	 * @throws \UnexpectedValueException Fail-closed on unpostable inputs
	 *   (including any unsupported payer — never a platform_cash charge).
	 */
	public static function payoutPostingEntry( array $contextMap, array $data ) {
		$amount = isset( $data['amount'] ) && is_string( $data['amount'] ) ? $data['amount'] : '';
		if ( ! FinancialCurrencies::amountIsCanonicalPositive( $amount ) ) {
			throw new \UnexpectedValueException( 'payout journal amount must be an exact positive canonical decimal string' );
		}
		$type = isset( $data['beneficiary_type'] ) ? (string) $data['beneficiary_type'] : '';
		if ( ! in_array( $type, FinancialJournalLine::subledgerTypes(), true ) ) {
			throw new \UnexpectedValueException( 'payout journal beneficiary type is unknown (subledger identity refused)' );
		}
		$partyId = isset( $data['beneficiary'] ) ? (int) $data['beneficiary'] : 0;
		if ( $partyId < 1 ) {
			throw new \UnexpectedValueException( 'payout journal beneficiary id must be a positive id' );
		}
		$currency = isset( $contextMap['default_currency'] ) ? FinancialCurrencies::canonicalCurrencyCode( $contextMap['default_currency'] ) : null;
		$allowed  = isset( $contextMap['allowed_currencies'] ) && is_array( $contextMap['allowed_currencies'] )
			? $contextMap['allowed_currencies'] : [];
		if ( $currency === null || ! FinancialCurrencies::isActive( $currency ) || ! in_array( $currency, $allowed, true ) ) {
			throw new \UnexpectedValueException( 'payout journal currency must be the allowed default currency' );
		}
		$payer     = isset( $data['payer'] ) ? (string) $data['payer'] : '';
		$payerRep  = isset( $data['payer_rep'] ) ? (int) $data['payer_rep'] : 0;
		$payerVendor = isset( $data['payer_vendor'] ) ? (int) $data['payer_vendor'] : 0;
		if ( $payer === AgreementVocabulary::PAYER_VENDOR && $payerVendor >= 1 ) {
			$fundingMemo = 'payer vendor payer_vendor ' . $payerVendor;
		} elseif ( $payer === AgreementVocabulary::PAYER_REPRESENTATIVE && $payerRep >= 1 ) {
			// Traceability only: the posting shape is payer-unified
			// (credit platform_cash); the representative funder is
			// recorded in the memo for the audit trail.
			$fundingMemo = 'payer representative payer_rep ' . $payerRep;
		} else {
			// FAIL-CLOSED: an unsupported payer must never be silently
			// charged to platform_cash (the engine records the defect;
			// the payment service marks reconciliation-required).
			throw new \UnexpectedValueException( 'payout journal payer funding is unsupported (vendor | representative required; both/unknown/mixed refused)' );
		}
		$credit = [
			'account'   => FinancialChartOfAccounts::PLATFORM_CASH,
			'direction' => FinancialJournalLine::DIRECTION_CREDIT,
			'amount'    => $amount,
		];

		return [
			'currency' => $currency,
			'memo'     => 'settlement_payout batch ' . (int) ( isset( $data['batch_id'] ) ? $data['batch_id'] : 0 )
				. ' ' . $fundingMemo
				. ' provider_ref ' . (string) ( isset( $data['provider_ref'] ) ? $data['provider_ref'] : '' ),
			'lines'    => [
				[
					'account'         => FinancialChartOfAccounts::BENEFICIARY_PAYABLE,
					'direction'       => FinancialJournalLine::DIRECTION_DEBIT,
					'amount'          => $amount,
					'subledger_type'  => (string) $type,
					'beneficiary_ref' => (string) $partyId,
				],
				$credit,
			],
		];
	}

	/**
	 * @return ModuleManifest
	 */
	public function manifest() {
		if ( $this->manifest === null ) {
			$this->manifest = new ModuleManifest(
				self::ID,
				'Settlement & Allocation',
				new ModuleVersion( '1.1.0' ),
				ModuleManifest::TYPE_SERVICE,
				[], // No cross-module dependencies: composition over the
				// shared CommercialGateway structures and read-only Journal
				// consistency checks, never a ModuleDependency.
				'Settlement batch preparation through approval, provider-neutral payment execution (test adapter), payout posting, bounded retry and reconciliation.'
			);
		}

		return $this->manifest;
	}

	/**
	 * @return ServiceRegistrationInterface
	 */
	public function providesServices() {
		return new SettlementServiceRegistration( $this->settlementService() );
	}

	/**
	 * @return ExtensionProviderInterface|null
	 */
	public function providesExtensionPoints() {
		return null; // No extension points registered in Phase 7.3.
	}

	/**
	 * @return EventSubscriberInterface|null
	 */
	public function eventSubscriptions() {
		return null; // This module PUBLISHES ids-only events; the P4.7
		// engine's own subscriber fans them into owner-registered
		// triggers.
	}

	/**
	 * @return MigratableModuleInterface|null
	 */
	public function migrationOwnership() {
		return null; // WP-native persistence; migration execution stays
		// BLOCKED pending explicit owner authorization.
	}
}
