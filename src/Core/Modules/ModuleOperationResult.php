<?php
/**
 * Module-operation result value object (Phase 4.5).
 *
 * Structured, attributable outcome of one Module Manager operation:
 * which operation, which target module, succeeded-or-failed, a stable
 * value-free error code, and the per-module outcomes of traversed
 * dependency chains (for activation/deactivation). No exception payloads,
 * no secrets — exception classes only.
 *
 * Error-code vocabulary (closed):
 *   ok · duplicate_module · invalid_contract · extension_conflict ·
 *   services_rejected · invalid_module_id · invalid_transition ·
 *   circular_dependency · missing_dependency · activation_failed ·
 *   deactivation_failed · unknown_module · dependent_block ·
 *   registry_claim_required · registry_prefix_violation ·
 *   registry_duplicate_service · registry_protected_prefix ·
 *   registry_invalid_service
 *
 * @package SMA\Core\Modules
 */

namespace SMA\Core\Modules;

final class ModuleOperationResult {

    const CHAIN_OK          = 'ok';

    const ERR_DUPLICATE_MODULE  = 'duplicate_module';
    const ERR_INVALID_CONTRACT  = 'invalid_contract';
    const ERR_EXTENSION_CONFLICT = 'extension_conflict';
    const ERR_SERVICES_REJECTED = 'services_rejected';
    const ERR_INVALID_MODULE_ID = 'invalid_module_id';
    const ERR_INVALID_TRANSITION = 'invalid_transition';
    const ERR_CIRCULAR_DEPENDENCY = 'circular_dependency';
    const ERR_MISSING_DEPENDENCY = 'missing_dependency';
    const ERR_ACTIVATION_FAILED = 'activation_failed';
    const ERR_DEACTIVATION_FAILED = 'deactivation_failed';
    const ERR_UNKNOWN_MODULE    = 'unknown_module';
    const ERR_DEPENDENT_BLOCK   = 'dependent_block';
    const ERR_REGISTRY_CLAIM_REQUIRED = 'registry_claim_required';
    const ERR_REGISTRY_PREFIX_VIOLATION = 'registry_prefix_violation';
    const ERR_REGISTRY_DUPLICATE_SERVICE = 'registry_duplicate_service';
    const ERR_REGISTRY_PROTECTED_PREFIX = 'registry_protected_prefix';
    const ERR_REGISTRY_INVALID_SERVICE = 'registry_invalid_service';

    /**
     * @var string
     */
    private $operation;

    /**
     * @var string|null Target module id (null: manager-level).
     */
    private $moduleId;

    /**
     * @var bool
     */
    private $succeeded;

    /**
     * @var string errorCode ('' on success)
     */
    private $errorCode;

    /**
     * @var array<int, array{id: string, outcome: string, errorCode: string,
     *      exception?: string}> Per-module chain outcomes.
     */
    private $chain;

    /**
     * @param string   $operation
     * @param string|null $moduleId
     * @param bool     $succeeded
     * @param string   $errorCode
     * @param array    $chain
     */
    public function __construct( $operation, $moduleId, $succeeded, $errorCode = '', array $chain = [] ) {
        $this->operation = (string) $operation;
        $this->moduleId  = $moduleId !== null ? (string) $moduleId : null;
        $this->succeeded = (bool) $succeeded;
        $this->errorCode = $succeeded ? '' : (string) $errorCode;
        $this->chain     = array_values( $chain );
    }

    public static function ok( $operation, $moduleId = null, array $chain = [] ) {
        return new self( $operation, $moduleId, true, self::CHAIN_OK, $chain );
    }

    public static function failed( $operation, $moduleId, $errorCode, array $chain = [] ) {
        return new self( $operation, $moduleId, false, (string) $errorCode, $chain );
    }

    /**
     * @return string
     */
    public function operation() {
        return $this->operation;
    }

    /**
     * @return string|null
     */
    public function moduleId() {
        return $this->moduleId;
    }

    /**
     * @return bool
     */
    public function succeeded() {
        return $this->succeeded;
    }

    /**
     * @return string
     */
    public function errorCode() {
        return $this->errorCode;
    }

    /**
     * @return array
     */
    public function chain() {
        return $this->chain;
    }

    /**
     * @param string $targetId
     * @return array|null
     */
    public function chainEntryFor( $targetId ) {
        foreach ( $this->chain as $entry ) {
            if ( $entry['id'] === $targetId ) {
                return $entry;
            }
        }

        return null;
    }
}
