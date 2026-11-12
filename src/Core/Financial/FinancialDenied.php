<?php
/**
 * Refused financial-registry operation (Phase 4.6).
 *
 * FinancialOperationRegistry::add() throws this typed exception with a
 * stable FinancialOperationResult error code — the engine converts it into
 * a structured, attributable registration failure. Never leaks payloads.
 * It deliberately mirrors the P4.5 RegistryDenied shape so reviewers who
 * know the Module Manager noise channel can read this one instantly.
 *
 * @package SMA\Core\Financial
 */

namespace SMA\Core\Financial;

final class FinancialDenied extends \RuntimeException {

    /**
     * @var string One of the FinancialOperationResult ERR_* codes.
     */
    private $code2;

    /**
     * @var string|null The operation id involved (value-free).
     */
    private $operationId;

    /**
     * @param string      $errorCode
     * @param string|null $operationId
     */
    public function __construct( $errorCode, $operationId = null ) {
        parent::__construct( 'financial registry denied' );
        $this->code2       = (string) $errorCode;
        $this->operationId = $operationId !== null ? (string) $operationId : null;
    }

    /**
     * @return string
     */
    public function errorCode() {
        return $this->code2;
    }

    /**
     * @return string|null
     */
    public function operationId() {
        return $this->operationId;
    }
}
