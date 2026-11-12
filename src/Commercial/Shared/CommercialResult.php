<?php
/**
 * Commercial domain operation result (Phase 5).
 *
 * ONE uniform, WP-free result value used by every commercial service:
 * success carries the produced value (record/toArray), failure carries a
 * CLOSED error-code vocabulary from AgreementVocabulary::ERR_* — never an
 * exception for business-rule refusals (exceptions are reserved for
 * programming errors). Fail-safe by construction: a failed result never
 * carries data content, only the typed code.
 *
 * @package SMA\Commercial\Shared
 */

namespace SMA\Commercial\Shared;

final class CommercialResult {

	/**
	 * @var bool
	 */
	private $ok;

	/**
	 * @var string|null AgreementVocabulary::ERR_* code (null on success).
	 */
	private $code;

	/**
	 * @var string|null Optional short detail (never user content).
	 */
	private $detail;

	/**
	 * @var mixed Primary value on success (null on failure).
	 */
	private $value;

	/**
	 * @param bool       $ok
	 * @param string|null $code
	 * @param string|null $detail
	 * @param mixed      $value
	 */
	private function __construct( $ok, $code, $detail, $value ) {
		$this->ok     = (bool) $ok;
		$this->code   = $code;
		$this->detail = $detail;
		$this->value  = $value;
	}

	/**
	 * @param mixed       $value
	 * @return self
	 */
	public static function ok( $value ) {
		return new self( true, null, null, $value );
	}

	/**
	 * @param string      $code AgreementVocabulary::ERR_*.
	 * @param string|null $detail
	 * @return self
	 */
	public static function fail( $code, $detail = null ) {
		if ( ! is_string( $code ) || $code === '' ) {
			$code = AgreementVocabulary::ERR_INVALID_TERMS;
		}

		return new self( false, $code, is_string( $detail ) ? $detail : null, null );
	}

	/**
	 * @return bool
	 */
	public function isSuccess() {
		return $this->ok;
	}

	/**
	 * @return string|null
	 */
	public function code() {
		return $this->code;
	}

	/**
	 * @return string|null
	 */
	public function detail() {
		return $this->detail;
	}

	/**
	 * @return mixed
	 */
	public function value() {
		return $this->value;
	}

	/**
	 * Wire shape (scrub-safe: codes and values only, never internals).
	 *
	 * @return array<string, mixed>
	 */
	public function toArray() {
		if ( $this->ok ) {
			return [ 'ok' => true, 'value' => $this->value ];
		}

		return [
			'ok'     => false,
			'code'   => (string) $this->code,
			'detail' => $this->detail,
		];
	}
}
