<?php
/**
 * Financial adjustment service (Phase 7.2-C).
 *
 * INDEPENDENT, traceable positive/negative adjustments of a beneficiary
 * payable, executed ONLY through the Core Financial Engine operation
 * `commercial.attribution.financial_adjustment` (admin-only capability;
 * the engine authorization is defense in depth — the REST/admin channel
 * enforces `manage_options` + nonce BEFORE this service runs).
 *
 * Binding rules encoded here (each traces to an approved P7.2 decision):
 *
 *  - Adjustments never bypass holds, settlements or authorization: an
 *    adjustment performs NO settlement and NO payout — it moves the
 *    payable against the code-owned `financial_adjustment` account
 *    (increase: debit financial_adjustment / credit beneficiary_payable;
 *    decrease: the exact mirror). Negative payable balances are allowed
 *    and may be offset by future earnings (approved financial model).
 *
 *  - Amounts are EXACT decimal strings: the legacy numeric input is
 *    converted ONCE at this boundary (FinancialAmount, fail-closed on
 *    unrepresentable values) — never float arithmetic downstream.
 *
 *  - Currency: an ACTIVE code-owned ISO-4217 currency only; NO implicit
 *    conversion exists anywhere.
 *
 *  - Beneficiary: one of the four approved subledger types with a
 *    positive beneficiary id that must EXIST in the host platform
 *    (user identity; vendor identity likewise resolves through the
 *    host user registry — the plugin has no party store of its own).
 *
 *  - Immutability + idempotency: the engine idempotency key is
 *    deterministic from the record content (`adjust<token>`; token from
 *    the caller's reference when supplied, else a SHA-derived token of
 *    the canonical input). A repeated submission NEVER re-executes and
 *    NEVER re-burns a sequence — the original record is returned, and a
 *    record row that went missing between posting and insert is
 *    self-healed from the ORIGINAL sequence (traceability), never
 *    re-posted.
 *
 *  - Traceability: every accepted adjustment leaves a hidden-CPT record
 *    (`sma_adjustment_type`) with source kind/ref, actor, reason, exact
 *    amount, direction and the financial sequence; history entries are
 *    append-only.
 *
 * @package SMA\Commercial\Attribution
 */

namespace SMA\Commercial\Attribution;

use SMA\Commercial\Shared\CommercialGateway;
use SMA\Commercial\Shared\CommercialResult;
use SMA\Core\Events\EventDispatcherInterface;
use SMA\Core\Events\GenericEvent;
use SMA\Core\Financial\FinancialEngine;
use SMA\Core\Financial\FinancialOperationRequest;
use SMA\Core\Financial\FinancialOperationResult;
use SMA\Core\Financial\Durable\FinancialCurrencies;
use SMA\Core\Financial\Durable\FinancialJournalLine;
use SMA\Core\Identity\IdentityInterface;

final class AdjustmentService {

	const FIN_KEY_PREFIX = 'adjust';

	/** Admin gate (no new base role; existing RBAC least privilege). */
	const ADMIN_CAPABILITY = 'manage_options';

	/**
	 * @var EventDispatcherInterface
	 */
	private $events;

	/**
	 * @var CommercialGateway
	 */
	private $gateway;

	/**
	 * @var callable|null fn(): IdentityInterface|null hook-context identity.
	 */
	private $identityProvider;

	/**
	 * @var callable|null fn(): FinancialEngine|null financial boundary.
	 */
	private $financialProvider;

	/**
	 * @param EventDispatcherInterface $events
	 * @param CommercialGateway        $gateway
	 * @param callable|null            $identityProvider
	 * @param callable|null            $financialProvider
	 */
	public function __construct( EventDispatcherInterface $events, CommercialGateway $gateway, $identityProvider = null, $financialProvider = null ) {
		$this->events           = $events;
		$this->gateway          = $gateway;
		$this->identityProvider = $identityProvider;
		$this->financialProvider = $financialProvider;
	}

	/* ------------------------------------------------------------------
	 * Adjustment creation (admin-only, engine-mediated)
	 * ----------------------------------------------------------------- */

	/**
	 * Record ONE financial adjustment.
	 *
	 * @param int                     $actorId  Admin actor id (informational;
	 *                                          the ENGINE authorization uses
	 *                                          the resolved IdentityInterface).
	 * @param array<string, mixed>    $input    beneficiaryType, beneficiary,
	 *      direction, amount, currency, reason [, sourceKind, sourceRef,
	 *      reference (deterministic idempotency token source)].
	 * @param FinancialEngine|null    $engine   The P4.6 boundary; null = resolve
	 *                                          through the wiring provider.
	 * @param IdentityInterface|null  $identity Explicit actor; when null the
	 *                                          hook-context provider runs.
	 * @return CommercialResult
	 */
	public function create( $actorId, array $input, FinancialEngine $engine = null, $identity = null ) {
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

		if ( $identity === null && is_callable( $this->identityProvider ) ) {
			$identity = call_user_func( $this->identityProvider );
		}
		if ( ! $identity instanceof IdentityInterface || ! $identity->isLoggedIn() ) {
			return CommercialResult::fail( AttributionVocabulary::ERR_NOT_AUTHORIZED, 'unauthenticated' );
		}
		if ( ! $identity->can( self::ADMIN_CAPABILITY ) ) {
			return CommercialResult::fail( AttributionVocabulary::ERR_NOT_AUTHORIZED, 'capability' );
		}

		// --- Amount: the exact decimal-string boundary (fail-closed). ---
		$amount = FinancialAmount::fromLegacyAmount( isset( $input['amount'] ) ? $input['amount'] : null );
		if ( $amount === null ) {
			return CommercialResult::fail( AttributionVocabulary::ERR_INVALID_AMOUNT, 'amount' );
		}

		// --- Currency: active AND inside the site allowed set (the
		//     same closed set the Journal posting enforces — the
		//     service never admits a currency the Journal would
		//     refuse). ---
		$currency = FinancialCurrencies::canonicalCurrencyCode( isset( $input['currency'] ) ? $input['currency'] : null );
		if ( $currency === null || ! FinancialCurrencies::isActive( $currency ) || ! FinancialCurrencies::isAllowed( $currency ) ) {
			return CommercialResult::fail( AttributionVocabulary::ERR_INVALID_CURRENCY, 'currency' );
		}

		// --- Beneficiary: approved subledger type + positive host id. ---
		$type = (string) ( isset( $input['beneficiaryType'] ) ? $input['beneficiaryType'] : '' );
		if ( ! in_array( $type, FinancialJournalLine::subledgerTypes(), true ) ) {
			return CommercialResult::fail( AttributionVocabulary::ERR_INVALID_BENEFICIARY, 'beneficiary_type' );
		}
		$beneficiary = (int) ( isset( $input['beneficiary'] ) ? $input['beneficiary'] : 0 );
		if ( $beneficiary < 1 || ! $this->gateway->userExists( $beneficiary ) ) {
			return CommercialResult::fail( AttributionVocabulary::ERR_INVALID_BENEFICIARY, 'beneficiary' );
		}

		// --- Direction: closed vocabulary. ---
		$direction = (string) ( isset( $input['direction'] ) ? $input['direction'] : '' );
		if ( ! AttributionVocabulary::inVocabulary( $direction, AttributionVocabulary::ADJUST_DIRECTIONS ) ) {
			return CommercialResult::fail( AttributionVocabulary::ERR_INVALID_DIRECTION, 'direction' );
		}

		// --- Reason: required narration (traceability). ---
		$reason = trim( (string) ( isset( $input['reason'] ) ? $input['reason'] : '' ) );
		if ( $reason === '' || strlen( $reason ) > 190 ) {
			return CommercialResult::fail( AttributionVocabulary::ERR_INVALID_REASON, 'reason' );
		}

		// --- Source association (normalized, optional). ---
		$sourceKind = trim( (string) ( isset( $input['sourceKind'] ) ? $input['sourceKind'] : '' ) );
		if ( $sourceKind === '' ) {
			$sourceKind = 'manual';
		}
		if ( preg_match( '/^[a-z][a-z0-9_]{0,31}$/', $sourceKind ) !== 1 ) {
			return CommercialResult::fail( AttributionVocabulary::ERR_UNKNOWN_ADJUSTMENT, 'source_kind' );
		}
		$sourceRef = trim( (string) ( isset( $input['sourceRef'] ) ? $input['sourceRef'] : '' ) );
		if ( $sourceRef !== '' && ( strlen( $sourceRef ) > 64 || preg_match( '/^[0-9A-Za-z._:-]{1,64}$/', $sourceRef ) !== 1 ) ) {
			return CommercialResult::fail( AttributionVocabulary::ERR_UNKNOWN_ADJUSTMENT, 'source_ref' );
		}

		// --- Deterministic idempotency token (content-derived). ---
		$key = self::FIN_KEY_PREFIX . $this->idempotencyToken(
			$amount,
			$currency,
			$type,
			$beneficiary,
			$direction,
			$sourceKind,
			$sourceRef,
			isset( $input['reference'] ) ? $input['reference'] : null
		);

		$result = $engine->execute(
			new FinancialOperationRequest(
				$identity,
				[
					'beneficiary_type' => $type,
					'beneficiary'      => $beneficiary,
					'direction'        => $direction,
					'amount'           => $amount,
					'currency'         => $currency,
					'reason'           => $reason,
					'source_kind'      => $sourceKind,
					'source_ref'       => $sourceRef,
				],
				$key
			),
			AttributionVocabulary::ADJUSTMENT_FIN_OP_ID
		);

		if ( $result->status() === FinancialOperationResult::STATUS_COMMITTED
			|| $result->status() === FinancialOperationResult::STATUS_DUPLICATED ) {
			$sequence = $result->status() === FinancialOperationResult::STATUS_COMMITTED
				? (int) $engine->ledger()->lastSequence()
				: (int) $result->originalSequence();

			$recordId = $this->ensureRecord( $key, [
				'beneficiaryType' => $type,
				'beneficiary'     => $beneficiary,
				'direction'       => $direction,
				'amount'          => $amount,
				'currency'        => $currency,
				'reason'          => $reason,
				'sourceKind'      => $sourceKind,
				'sourceRef'       => $sourceRef,
				'actor'           => (int) $identity->id(),
				'financialSeq'    => $sequence,
				'idempotencyKey'  => $key,
				'createdAt'       => (int) $this->gateway->currentTime(),
			] );

			if ( $result->status() === FinancialOperationResult::STATUS_COMMITTED ) {
				$this->publish( AttributionVocabulary::EVENT_ADJUSTMENT_RECORDED, [
					'adjustment' => (int) $recordId,
					'financial_seq' => $sequence,
					'actor'      => (int) $identity->id(),
				] );

				return CommercialResult::ok( [
					'adjustment'    => (int) $recordId,
					'action'        => 'recorded',
					'financial_seq' => $sequence,
					'status'        => FinancialOperationResult::STATUS_COMMITTED,
				] );
			}

			// Replay of an already-committed key: idempotent read.
			return CommercialResult::ok( [
				'adjustment'    => (int) $recordId,
				'action'        => 'already_recorded',
				'financial_seq' => $sequence,
				'status'        => FinancialOperationResult::STATUS_DUPLICATED,
			] );
		}

		// denied | invalid | failed: nothing recorded, recoverable.
		return CommercialResult::fail(
			AttributionVocabulary::ERR_NOT_AUTHORIZED,
			'financial_' . (string) $result->status() . ':' . (string) $result->errorCode()
		);
	}

	/* ------------------------------------------------------------------
	 * Admin reads (least privilege: manage_options)
	 * ----------------------------------------------------------------- */

	/**
	 * @param array<string, mixed> $filters Subset of: beneficiaryType,
	 *        beneficiary, actor, currency, sourceKind, sourceRef.
	 * @return array<int, array<string, mixed>>
	 */
	public function listForAdmin( array $filters ) {
		$out = [];
		foreach ( $this->gateway->listAdjustmentIds( $filters ) as $id ) {
			$record = $this->gateway->readAdjustment( (int) $id );
			if ( $record !== null ) {
				$out[] = $record;
			}
		}

		return $out;
	}

	/**
	 * @param int $id
	 * @return array<string, mixed>|null
	 */
	public function readForAdmin( $id ) {
		return $this->gateway->readAdjustment( (int) $id );
	}

	/* ------------------------------------------------------------------ */

	/**
	 * Deterministic token for the idempotency key: the caller's
	 * reference when supplied (normalized, ≤56 token chars), else a
	 * SHA-256-derived hex token of the canonical record content (the
	 * SAME submission can never create two independent adjustments).
	 *
	 * @param string $amount
	 * @param string $currency
	 * @param string $type
	 * @param int    $beneficiary
	 * @param string $direction
	 * @param string $sourceKind
	 * @param string $sourceRef
	 * @param mixed  $reference
	 * @return string Token chars [0-9a-f/_-] only, ≤56 chars.
	 */
	private function idempotencyToken( $amount, $currency, $type, $beneficiary, $direction, $sourceKind, $sourceRef, $reference ) {
		if ( is_string( $reference ) && $reference !== '' ) {
			$normalized = strtolower( trim( $reference ) );
			$normalized = preg_replace( '/[^0-9a-z._\-]/', '_', $normalized );
			if ( is_string( $normalized ) && $normalized !== '' ) {
				return substr( $normalized, 0, 56 );
			}
		}

		$digest = hash( 'sha256', implode( '|', [
			$amount,
			$currency,
			$type,
			(string) $beneficiary,
			$direction,
			$sourceKind,
			$sourceRef,
		] ) );

		return substr( $digest, 0, 32 );
	}

	/**
	 * Insert the traceability record when absent (self-healing on the
	 * duplicate path: the POSTING is the financial truth; the record is
	 * repaired from the ORIGINAL sequence, never re-posted).
	 *
	 * @param string               $key
	 * @param array<string, mixed> $data
	 * @return int|null Record id (null = insert failure; typed defect).
	 */
	private function ensureRecord( $key, array $data ) {
		$existing = $this->gateway->listAdjustmentIds( [ 'idempotencyKey' => $key ] );
		if ( ! empty( $existing ) ) {
			return (int) $existing[0];
		}

		$data['history'] = AttributionVocabulary::historyEntry(
			[],
			1,
			(int) $this->gateway->currentTime(),
			'',
			'adjustment_recorded',
			(int) $data['actor']
		);

		return $this->gateway->insertAdjustment( $data );
	}

	/**
	 * @param string $name
	 * @param array  $payload ids-only.
	 * @return void
	 */
	private function publish( $name, array $payload ) {
		if ( $this->events !== null ) {
			$this->events->dispatch( new GenericEvent( $name, $payload ) );
		}
	}
}
