<?php
/**
 * Refused registry operation (Phase 4.5).
 *
 * ModuleServiceRegistry::add() throws this typed exception with a stable
 * ModuleOperationResult error code — the manager converts it into a
 * structured, attributable registration failure. Never leaks payloads.
 *
 * @package SMA\Core\Modules
 */

namespace SMA\Core\Modules;

final class RegistryDenied extends \RuntimeException {

    /**
     * @var string One of the ERR_REGISTRY_* codes.
     */
    private $code2;

    /**
     * @var string|null The service id involved (value-free).
     */
    private $serviceId;

    /**
     * @param string      $errorCode
     * @param string|null $serviceId
     */
    public function __construct( $errorCode, $serviceId = null ) {
        parent::__construct( 'service registry denied' );
        $this->code2     = (string) $errorCode;
        $this->serviceId = $serviceId !== null ? (string) $serviceId : null;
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
    public function serviceId() {
        return $this->serviceId;
    }
}
