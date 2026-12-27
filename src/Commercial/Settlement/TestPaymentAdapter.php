<?php
/**
 * The isolated TEST payment adapter (Phase 7.4).
 *
 * The ONLY shipped PaymentAdapterInterface implementation. There is NO
 * approved real provider (no owner decision, no credentials, no
 * endpoints): real provider execution is BLOCKED / NOT EXECUTED until
 * the owner supplies all three. This adapter is the safe stand-in:
 *
 *  - It NEVER performs network I/O and has no endpoint concept at all
 *    — test configuration CANNOT reach a production payment endpoint
 *    because no endpoint exists in this class.
 *  - Deterministic behavior driven only by its in-memory transaction
 *    table and an injectable script. Default script: initiate →
 *    CONFIRMED SUCCESS (a real provider contract would confirm
 *    success asynchronously; the test adapter's synchronous success
 *    models a provider whose initiate response IS the confirmation).
 *  - MODELS the provider-side idempotency contract: a repeated
 *    initiate with the same idempotency key returns the SAME logical
 *    transaction (same provider reference, original outcome) — this is
 *    what makes a crash-recovery re-issue safe by construction.
 *  - Callback authenticity: the STANDARD HMAC construction
 *    hash_hmac('sha256', event + '|' + payment_key + '|' + outcome,
 *    secret) — the secret is the KEY, never concatenated into the
 *    message (no length-extension / ambiguity surface). With NO secret
 *    configured every callback is refused (fail-closed).
 *  - Redaction: a fixed whitelist; nothing else survives.
 *
 * @package SMA\Commercial\Settlement
 */

namespace SMA\Commercial\Settlement;

final class TestPaymentAdapter implements PaymentAdapterInterface {

	const SIGNATURE_ALGO = 'sha256';

	/** @var string Callback secret (owner-wired; '' = refuse all callbacks). */
	private $secret;

	/**
	 * Injectable outcome script per initiate call: a
	 * PaymentAdapterInterface::OUTCOME_* constant, or a callable
	 * fn(array $payment, int $callIndex): string. Test-only control.
	 *
	 * @var mixed
	 */
	public $script;

	/**
	 * In-memory transaction table: idempotency key => [
	 * providerRef, outcome ]. THE dedupe table (crash-recovery
	 * re-issues resolve through it).
	 *
	 * @var array<string, array<string, mixed>>
	 */
	public $transactions = [];

	/** @var int Total initiate calls (script index + test observability). */
	public $initiateCalls = 0;

	/**
	 * @param string $secret Callback secret ('' = fail-closed callbacks).
	 * @param mixed  $script Optional deterministic outcome script.
	 */
	public function __construct( $secret = '', $script = null ) {
		$this->secret = (string) $secret;
		$this->script = $script;
	}

	/**
	 * @return string
	 */
	public function label() {
		return 'test_adapter';
	}

	/**
	 * @param array<string, mixed> $payment
	 * @return PaymentAdapterResult
	 */
	public function initiate( array $payment ) {
		$this->initiateCalls++;
		$key = isset( $payment['idempotencyKey'] ) ? (string) $payment['idempotencyKey'] : '';

		// Provider-side dedupe: an already-known key returns the SAME
		// logical transaction (never a second one). A CONFIRMED FAILURE
		// is different: the provider treats a re-initiate under the
		// same key as a NEW attempt (a definitive failure never
		// dedupes into a success; the same identity is reused per the
		// engine's safe-retry contract).
		if ( isset( $this->transactions[ $key ] )
			&& (string) $this->transactions[ $key ]['outcome'] !== PaymentAdapterInterface::OUTCOME_FAILURE ) {
			$tx = $this->transactions[ $key ];

			return new PaymentAdapterResult(
				(string) $tx['outcome'],
				(string) $tx['providerRef'],
				$this->redact( [ 'provider_ref' => $tx['providerRef'], 'deduped' => true ] ),
				'duplicate initiate deduped by idempotency key'
			);
		}
		if ( isset( $this->transactions[ $key ] ) ) {
			unset( $this->transactions[ $key ] ); // Failed tx → a new attempt.
		}

		$ref      = 'testpay_' . substr( hash( self::SIGNATURE_ALGO, $key ), 0, 16 );
		$outcome  = $this->scriptedOutcome( $payment );
		$txOutcome = $outcome === PaymentAdapterInterface::OUTCOME_TRANSPORT_ERROR
			? PaymentAdapterInterface::OUTCOME_PENDING // Nothing durably recorded transport-side.
			: $outcome;

		if ( $outcome !== PaymentAdapterInterface::OUTCOME_TRANSPORT_ERROR ) {
			$this->transactions[ $key ] = [ 'providerRef' => $ref, 'outcome' => $txOutcome ];
		}

		return new PaymentAdapterResult(
			$outcome,
			$outcome === PaymentAdapterInterface::OUTCOME_TRANSPORT_ERROR ? '' : $ref,
			$this->redact( [ 'provider_ref' => $ref, 'outcome' => $txOutcome ] ),
			'test adapter scripted outcome'
		);
	}

	/**
	 * @param string $providerReference
	 * @return PaymentAdapterResult
	 */
	public function queryStatus( $providerReference ) {
		$ref = (string) $providerReference;
		foreach ( $this->transactions as $tx ) {
			if ( (string) $tx['providerRef'] === $ref ) {
				return new PaymentAdapterResult(
					(string) $tx['outcome'],
					$ref,
					$this->redact( [ 'provider_ref' => $ref, 'outcome' => $tx['outcome'] ] ),
					'status inquiry'
				);
			}
		}

		return new PaymentAdapterResult(
			PaymentAdapterInterface::OUTCOME_PENDING,
			$ref,
			$this->redact( [ 'provider_ref' => $ref, 'unknown_reference' => true ] ),
			'unknown provider reference (treated pending — never guessed)'
		);
	}

	/**
	 * @param array<string, mixed> $payload
	 * @return bool
	 */
	public function verifyCallback( array $payload ) {
		if ( $this->secret === '' ) {
			return false; // No secret configured: refuse everything.
		}
		$expected = $this->signature(
			isset( $payload['event'] ) ? (string) $payload['event'] : '',
			isset( $payload['payment_key'] ) ? (string) $payload['payment_key'] : '',
			isset( $payload['outcome'] ) ? (string) $payload['outcome'] : ''
		);

		return isset( $payload['signature'] ) && hash_equals( $expected, (string) $payload['signature'] );
	}

	/**
	 * @param array<string, mixed> $payload
	 * @return string
	 */
	public function callbackReference( array $payload ) {
		$event = isset( $payload['event'] ) ? (string) $payload['event'] : '';

		return preg_match( '/^[0-9A-Za-z._:\-]{1,64}$/', $event ) === 1 ? $event : '';
	}

	/**
	 * @param array<string, mixed> $payload
	 * @return string
	 */
	public function callbackPaymentKey( array $payload ) {
		$key = isset( $payload['payment_key'] ) ? (string) $payload['payment_key'] : '';

		return preg_match( '/^[A-Za-z0-9_\-]{1,64}$/', $key ) === 1 ? $key : '';
	}

	/**
	 * @param array<string, mixed> $payload
	 * @return string
	 */
	public function callbackOutcome( array $payload ) {
		$outcome = isset( $payload['outcome'] ) ? (string) $payload['outcome'] : '';

		return in_array( $outcome, [
			PaymentAdapterInterface::OUTCOME_SUCCESS,
			PaymentAdapterInterface::OUTCOME_FAILURE,
			PaymentAdapterInterface::OUTCOME_PENDING,
		], true ) ? $outcome : PaymentAdapterInterface::OUTCOME_PENDING;
	}

	/**
	 * Fixed whitelist redaction (audit-safe evidence only).
	 *
	 * @param array<string, mixed> $payload
	 * @return array<string, mixed>
	 */
	public function redact( array $payload ) {
		$allowed = [ 'provider_ref', 'outcome', 'deduped', 'unknown_reference', 'event', 'payment_key' ];
		$out     = [];
		foreach ( $allowed as $key ) {
			if ( isset( $payload[ $key ] ) && is_scalar( $payload[ $key ] ) ) {
				$out[ $key ] = $payload[ $key ];
			}
		}

		return $out;
	}

	/**
	 * The deterministic callback signature: STANDARD HMAC-SHA256 over
	 * the canonical payload (event|payment_key|outcome), keyed by the
	 * callback secret (P7.4 reconciliation correction — the previous
	 * sha256(secret|...) concatenation was non-standard). A test USES
	 * this to forge a valid callback; anything else fails.
	 *
	 * @param string $event
	 * @param string $paymentKey
	 * @param string $outcome
	 * @return string
	 */
	public function signature( $event, $paymentKey, $outcome ) {
		return hash_hmac( self::SIGNATURE_ALGO, $event . '|' . $paymentKey . '|' . $outcome, $this->secret );
	}

	/**
	 * @param array<string, mixed> $payment
	 * @return string
	 */
	private function scriptedOutcome( array $payment ) {
		if ( $this->script === null ) {
			return PaymentAdapterInterface::OUTCOME_SUCCESS;
		}
		if ( is_callable( $this->script ) ) {
			$outcome = call_user_func( $this->script, $payment, $this->initiateCalls );

			return is_string( $outcome ) ? $outcome : PaymentAdapterInterface::OUTCOME_PENDING;
		}

		return is_string( $this->script ) ? $this->script : PaymentAdapterInterface::OUTCOME_PENDING;
	}
}
