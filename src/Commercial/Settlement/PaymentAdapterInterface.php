<?php
/**
 * Provider-neutral Payment Adapter contract (Phase 7.4).
 *
 * The settlement payment boundary. EVERY provider interaction of the
 * settlement engine goes through exactly this surface — the engine
 * never talks to a provider, network or gateway directly.
 *
 * Provider neutrality rules (owner spec, binding):
 *  - NO provider/bank/gateway is selected or invented by this contract.
 *    A REAL provider requires an explicit owner decision + credentials
 *    + configuration; until that exists the ONLY shipped implementation
 *    is the isolated TestPaymentAdapter (no network, deterministic).
 *  - Outcomes are TYPED and NON-OVERLAPPING. A transport failure is
 *    NEVER a confirmed failure: it is reported as
 *    OUTCOME_TRANSPORT_ERROR and the service treats it as
 *    pending/unknown.
 *  - `initiate()` carries the caller's idempotency key. The adapter
 *    CONTRACT requires provider-side dedupe on that key: a repeated
 *    initiate with the same key MUST return the same logical
 *    transaction (the TestPaymentAdapter models exactly this). A
 *    crash-recovery re-issue under the same key is therefore never a
 *    second payment.
 *  - Provider transaction/reference identifiers are preserved
 *    verbatim; response evidence is redacted by the adapter BEFORE it
 *    leaves this boundary (no credentials/secrets ever cross).
 *  - Callback authenticity + replay tokens are verified here; the
 *    payment service owns the durable replay ledger (seen event ids).
 *
 * @package SMA\Commercial\Settlement
 */

namespace SMA\Commercial\Settlement;

interface PaymentAdapterInterface {

	/* Typed outcomes (closed). */
	const OUTCOME_SUCCESS        = 'confirmed_success';
	const OUTCOME_FAILURE        = 'confirmed_failure';
	const OUTCOME_PENDING        = 'pending_unknown';
	const OUTCOME_TRANSPORT_ERROR = 'transport_error';

	/**
	 * Human-safe provider label (never credentials, never endpoints).
	 *
	 * @return string
	 */
	public function label();

	/**
	 * Initiate ONE logical payment. MUST be idempotent on
	 * $payment['idempotencyKey'] (provider-side dedupe contract).
	 *
	 * @param array<string, mixed> $payment idempotencyKey, batch,
	 *        amount (exact canonical decimal string), currency,
	 *        beneficiaryType, beneficiary. No secrets, no endpoints.
	 * @return PaymentAdapterResult
	 */
	public function initiate( array $payment );

	/**
	 * Query the provider status of ONE previously initiated payment.
	 *
	 * @param string $providerReference The preserved provider ref.
	 * @return PaymentAdapterResult
	 */
	public function queryStatus( $providerReference );

	/**
	 * Verify ONE callback payload's authenticity (signature/secret).
	 * Fail-closed: an unverifiable payload is refused here.
	 *
	 * @param array<string, mixed> $payload
	 * @return bool
	 */
	public function verifyCallback( array $payload );

	/**
	 * The provider EVENT id of ONE callback (the durable replay
	 * token). Empty string when the payload carries none (refused by
	 * the service — a callback without an event id can never be
	 * replay-checked).
	 *
	 * @param array<string, mixed> $payload
	 * @return string
	 */
	public function callbackReference( array $payload );

	/**
	 * The settlement idempotency key a callback belongs to (the
	 * routing key), or '' when absent (refused by the service).
	 *
	 * @param array<string, mixed> $payload
	 * @return string
	 */
	public function callbackPaymentKey( array $payload );

	/**
	 * The typed OUTCOME_* a callback reports (normalized; never
	 * trusted beyond the authenticity gate that already ran).
	 *
	 * @param array<string, mixed> $payload
	 * @return string One of the OUTCOME_* constants.
	 */
	public function callbackOutcome( array $payload );

	/**
	 * Redact ONE raw provider response/callback payload down to the
	 * audit-safe evidence set that may be persisted or logged. Secrets,
	 * credentials and endpoint material MUST NOT survive this.
	 *
	 * @param array<string, mixed> $payload
	 * @return array<string, mixed>
	 */
	public function redact( array $payload );
}
