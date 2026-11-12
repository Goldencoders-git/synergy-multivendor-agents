<?php
/**
 * Financial Engine operation registry (Phase 4.6, capability A).
 *
 * The SINGLE registry of described financial operations. It implements the
 * SAME ownership model the P4.5 Module Manager established for module
 * services (an accepted project decision, deliberately reused here):
 *
 *  - Registration requires an OPEN CLAIM. The claimant is the owner's
 *    full id: `'core'` for the Core surface, the module's FULL module id
 *    for a module surface. Claims are opened and closed exclusively by
 *    the engine (moduleRegistrationSurface / coreRegistrationSurface /
 *    closeRegistration) — no other code path can open one.
 *  - An operation id must start `<claimant>.' — cross-owner claiming is
 *    impossible by construction, so a module can never create or replace
 *    a Core operation.
 *  - The `core.` namespace is PROTECTED: only the exact claimant 'core'
 *    may own ids under it (defense in depth on top of the prefix rule,
 *    covering claimant ids whose first segment happens to be 'core').
 *  - Duplicate ids are refused outright — a registered operation is
 *    immutable forever: NO replacement and NO removal API exists. Core
 *    operations therefore cannot be shadowed or swapped after the fact.
 *  - Containment on rejection: `rollbackOwner()` (engine/manager-only)
 *    removes every still-registered entry of exactly one owner so a
 *    refused multi-registration can half-commit nothing. This is the only
 *    removal path that exists anywhere.
 *
 * Failure shape: every refusal throws FinancialDenied with a stable
 * FinancialOperationResult error code.
 *
 * @package SMA\Core\Financial
 */

namespace SMA\Core\Financial;

final class FinancialOperationRegistry {

    const PROTECTED_CORE_PREFIX = 'core.';

    /**
     * @var array<string, array{operation: FinancialOperation, owner: string}> id => entry
     */
    private $entries = [];

    /**
     * @var string[] Accepted ids in acceptance order.
     */
    private $order = [];

    /**
     * @var string|null Currently open claimant ('core' or full module id), null = closed.
     */
    private $claimant = null;

    /**
     * Engine-only claim control. Opening a claim while another is open is
     * refused — a claim surface can never be hijacked mid-flight.
     *
     * @param string $owner 'core' or a full module id (2+ segments).
     * @return void
     * @throws FinancialDenied
     */
    public function openClaim( $owner ) {
        $owner = (string) $owner;
        if ( $this->claimant !== null ) {
            throw new FinancialDenied( FinancialOperationResult::ERR_REG_CLAIM_BUSY, null );
        }
        if ( ! self::validOwnerId( $owner ) ) {
            throw new FinancialDenied( FinancialOperationResult::ERR_REG_INVALID_OP, null );
        }
        $this->claimant = $owner;
    }

    /**
     * @return void
     */
    public function closeClaim() {
        $this->claimant = null;
    }

    /**
     * @return string|null
     */
    public function openClaimant() {
        return $this->claimant;
    }

    /**
     * Accept one operation under the open claim. Ordering of the checks
     * is deliberate: claim → shape → protected prefix → owner prefix →
     * duplicate. Every check fail-closes BEFORE any state movement.
     *
     * @param FinancialOperation $operation
     * @throws FinancialDenied Stable error code.
     */
    public function add( FinancialOperation $operation ) {
        if ( $this->claimant === null ) {
            throw new FinancialDenied( FinancialOperationResult::ERR_REG_CLAIM_REQUIRED, $operation->id() );
        }

        if ( $this->claimant !== 'core' && $operation->isCoreNamespaced() ) {
            throw new FinancialDenied( FinancialOperationResult::ERR_REG_PROTECTED_PREFIX, $operation->id() );
        }

        if ( strpos( $operation->id(), $this->claimant . '.' ) !== 0 ) {
            throw new FinancialDenied( FinancialOperationResult::ERR_REG_PREFIX_VIOLATION, $operation->id() );
        }

        $id = $operation->id();
        if ( isset( $this->entries[ $id ] ) ) {
            throw new FinancialDenied( FinancialOperationResult::ERR_REG_DUPLICATE, $id );
        }

        $this->entries[ $id ] = [
            'operation' => $operation,
            'owner'     => $this->claimant,
        ];
        $this->order[] = $id;
    }

    /**
     * @param string $id
     * @return bool
     */
    public function has( $id ) {
        return isset( $this->entries[ $id ] );
    }

    /**
     * @param string $id
     * @return string|null The owning owner id ('core' or full module id), or null.
     */
    public function ownerOf( $id ) {
        return isset( $this->entries[ $id ] ) ? $this->entries[ $id ]['owner'] : null;
    }

    /**
     * @return string[] Accepted ids in deterministic acceptance order.
     */
    public function ids() {
        return $this->order;
    }

    /**
     * @return int
     */
    public function count() {
        return count( $this->order );
    }

    /**
     * ENGINE-only read pass. Never exposed to modules: callers get the
     * surfaced registration API during registration and read-only answers
     * from the engine afterwards.
     *
     * @param string $id
     * @return FinancialOperation|null
     */
    public function operationFor( $id ) {
        return isset( $this->entries[ $id ] ) ? $this->entries[ $id ]['operation'] : null;
    }

    /**
     * ENGINE/manager-only rollback: removes every entry owned by exactly
     * one full owner id. No wildcard, no touching other owners, ignores
     * the open claim state (it is used inside registration recovery).
     *
     * @param string $fullOwnerId
     * @return string[] Removed ids (acceptance order).
     */
    public function rollbackOwner( $fullOwnerId ) {
        $removed = [];
        foreach ( $this->order as $index => $id ) {
            if ( $this->entries[ $id ]['owner'] === (string) $fullOwnerId ) {
                $removed[] = $id;
                unset( $this->entries[ $id ], $this->order[ $index ] );
            }
        }
        $this->order = array_values( $this->order );

        return $removed;
    }

    /**
     * Owner id validator: 1–96 chars, lower word segments separated by
     * dots, at least one segment. 'core' (1 segment) and canonical module
     * ids (2+ segments, ModuleId-identical) both validate.
     *
     * @param string $owner
     * @return bool
     */
    public static function validOwnerId( $owner ) {
        return is_string( $owner ) && $owner !== '' && strlen( $owner ) <= 96
            && preg_match( '/^[a-z][a-z0-9_]*(\.[a-z][a-z0-9_]*)*$/', $owner ) === 1;
    }
}
