<?php
/**
 * Typed payment-adapter result (Phase 7.4).
 *
 * ONE uniform, WP-free value: the normalized provider outcome, the
 * preserved provider transaction reference and the REDACTED response
 * evidence. A transport error is a distinct outcome — the service maps
 * it to pending/unknown, never to a confirmed failure.
 *
 * @package SMA\Commercial\Settlement
 */

namespace SMA\Commercial\Settlement;

final class PaymentAdapterResult {

	/** @var string One of PaymentAdapterInterface::OUTCOME_*. */
	private $outcome;

	/** @var string The provider transaction/reference id ('' when none). */
	private $providerReference;

	/** @var array<string, mixed> Redacted, persist-safe evidence. */
	private $evidence;

	/** @var string Short human-safe message (never credentials). */
	private $message;

	/**
	 * @param string                $outcome
	 * @param string                $providerReference
	 * @param array<string, mixed>  $evidence
	 * @param string                $message
	 */
	public function __construct( $outcome, $providerReference, array $evidence, $message = '' ) {
		$outcome = (string) $outcome;
		if ( ! in_array( $outcome, [
			PaymentAdapterInterface::OUTCOME_SUCCESS,
			PaymentAdapterInterface::OUTCOME_FAILURE,
			PaymentAdapterInterface::OUTCOME_PENDING,
			PaymentAdapterInterface::OUTCOME_TRANSPORT_ERROR,
		], true ) ) {
			// Fail-closed: an unknown outcome is pending/unknown — the
			// service NEVER guesses an untyped answer into success.
			$outcome = PaymentAdapterInterface::OUTCOME_PENDING;
		}

		$this->outcome           = $outcome;
		$this->providerReference = (string) $providerReference;
		$this->evidence          = $evidence;
		$this->message           = (string) $message;
	}

	/**
	 * @return string
	 */
	public function outcome() {
		return $this->outcome;
	}

	/**
	 * @return string
	 */
	public function providerReference() {
		return $this->providerReference;
	}

	/**
	 * @return array<string, mixed>
	 */
	public function evidence() {
		return $this->evidence;
	}

	/**
	 * @return string
	 */
	public function message() {
		return $this->message;
	}
}
