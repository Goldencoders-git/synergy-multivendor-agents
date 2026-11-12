<?php
/**
 * Typed UNIQUE/PK conflict inside the durable financial storage.
 *
 * Outcome is always DEFINITE: a constraint violation means the complete
 * statement never applied. Carries the registry state the claimer must
 * re-read to respond in a controlled way (duplicate with original
 * sequence, or unresolved reservation) — the claim never executes a
 * handler on conflict.
 *
 * @package SMA\Core\Financial\Durable
 */

namespace SMA\Core\Financial\Durable;

final class FinancialClaimConflictException extends FinancialStorageException {

	/** @var string|array<string,mixed>|null Registry row observed after the conflict (state/attempt_uid/sequence), null when unknown. */
	private $registryState;

	/**
	 * @param string                              $message
	 * @param string|array<string,mixed>|null     $registryState
	 * @param int                                 $code
	 * @param \Throwable|null                     $previous
	 */
	public function __construct( $message, $registryState = null, $code = 0, $previous = null ) {
		parent::__construct( (string) $message, self::OUTCOME_DEFINITE, (int) $code, $previous );
		$this->registryState = $registryState;
	}

	/**
	 * @return string|array<string,mixed>|null
	 */
	public function registryState() {
		return $this->registryState;
	}
}
