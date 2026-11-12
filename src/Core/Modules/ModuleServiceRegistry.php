<?php
/**
 * Module-Manager-owned service registry (Phase 4.5, capability D).
 *
 * Implements the P4.4 `ServiceRegistryInterface` contract — the
 * SINGLE registry shape future modules use to contribute services. It is
 * deliberately NOT the Kernel container: modules never receive a Kernel
 * reference, never touch Core services, and never mutate entries of any
 * module other than themselves at registration time.
 *
 * Ownership rules (all fail-closed, structured):
 *  - `add()` is only accepted while a module HOLDS the claim (the claimant
 *    short name is set by the manager around registerServices()). A bare
 *    add() outside a claim is refused.
 *  - a service id must start `<claimant>.'` where claimant is exactly the
 *    CLAIMING module's owner short name — cross-module service claiming is
 *    impossible by construction.
 *  - the `core.` namespace (and everything the manager didn't claim) is
 *    reserved for Core — optional modules never replace Core services (and
 *    Core services live in the Kernel, never here).
 *  - duplicate service ids are refused, even for the same owner (idempotent
 *    re-registration must be explicit, not an overwrite (idempotency semantics:
 *    the second add() never silently replaces the first)).
 *  - entries are immutable once accepted: there is no update/remove API —
 *    "do not allow modules to mutate the registry directly".
 *
 * Resolution is lazy and deterministic: get() invokes the (zero-arg)
 * factory once, caches the instance, and validates declared dependencies
 * are present first.
 *
 * @package SMA\Core\Modules
 */

namespace SMA\Core\Modules;

use SMA\Core\Contracts\ServiceRegistryInterface;

final class ModuleServiceRegistry implements ServiceRegistryInterface {

    const PROTECTED_PREFIX = 'core.';

    /**
     * @var array<string, array{factory: callable, depends: string[],
     *      owner: string, instance: mixed|null}> id => entry.
     */
    private $entries = [];

    /**
     * Order of accepted ids (deterministic listing).
     *
     * @var string[]
     */
    private $order = [];

    /**
     * @var string|null Currently-claiming module id (full ModuleId value,
     *                  set by the manager; null = no claim held/registration
     *                  closed).
     */
    private $claimant = null;

    /**
     * Open the claim for one module (called by the manager around
     * registerServices()). The claimant is the claiming module's FULL
     * module id — service ids must start `<claimant-full-id>.`, which
     * makes cross-module claiming impossible even inside a shared ambient
     * segment. Closes automatically via closeClaim().
     *
     * @param string|null $ownerShortName
     * @return void
     */
    public function openClaim( $ownerShortName ) {
        $this->claimant = $ownerShortName !== null ? (string) $ownerShortName : null;
    }

    /**
     * @return void
     */
    public function closeClaim() {
        $this->claimant = null;
    }

    public function add( $id, $factory, array $depends = [] ) {
        if ( $this->claimant === null ) {
            throw new \SMA\Core\Modules\RegistryDenied( ModuleOperationResult::ERR_REGISTRY_CLAIM_REQUIRED, $id );
        }

        if ( ! is_string( $id ) || $id === '' || strlen( $id ) > 96
            || preg_match( '/^[a-z][a-z0-9_]*(\.[a-z][a-z0-9_]*)+$/', $id ) !== 1 ) {
            throw new \SMA\Core\Modules\RegistryDenied( ModuleOperationResult::ERR_REGISTRY_INVALID_SERVICE, $id );
        }
        if ( strpos( $id, self::PROTECTED_PREFIX ) === 0 ) {
            throw new \SMA\Core\Modules\RegistryDenied( ModuleOperationResult::ERR_REGISTRY_PROTECTED_PREFIX, $id );
        }
        if ( strpos( $id, $this->claimant . '.' ) !== 0 ) {
            throw new \SMA\Core\Modules\RegistryDenied( ModuleOperationResult::ERR_REGISTRY_PREFIX_VIOLATION, $id );
        }
        if ( isset( $this->entries[ $id ] ) ) {
            throw new \SMA\Core\Modules\RegistryDenied( ModuleOperationResult::ERR_REGISTRY_DUPLICATE_SERVICE, $id );
        }
        if ( ! is_callable( $factory ) ) {
            throw new \SMA\Core\Modules\RegistryDenied( ModuleOperationResult::ERR_REGISTRY_INVALID_SERVICE, $id );
        }
        foreach ( $depends as $dep ) {
            if ( ! is_string( $dep ) || $dep === '' ) {
                throw new \SMA\Core\Modules\RegistryDenied( ModuleOperationResult::ERR_REGISTRY_INVALID_SERVICE, $id );
            }
        }

        $this->entries[ $id ] = [
            'factory'  => $factory,
            'depends'  => array_values( $depends ),
            'owner'    => $this->claimant,
            'instance' => null,
            'resolved' => false,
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
     * @return string|null The owning claimant (full module id).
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
     * Resolve one service (once per id). Registry-independent declared
     * dependencies must EXIST in this registry; a missing one resolves to
     * null (fail-closed) — the manager validates availability BEFORE
     * activation instead of half-initializing.
     *
     * @param string $id
     * @return mixed|null
     */
    public function get( $id ) {
        if ( ! isset( $this->entries[ $id ] ) ) {
            return null;
        }
        $entry = &$this->entries[ $id ];
        if ( $entry['resolved'] ) {
            return $entry['instance'];
        }

        foreach ( $entry['depends'] as $dep ) {
            if ( ! isset( $this->entries[ $dep ] ) ) {
                return null; // fail closed: never a part-resolved service
            }
        }

        $entry['instance'] = call_user_func( $entry['factory'] );
        $entry['resolved'] = true;

        return $entry['instance'];
    }

    /**
     * MANAGER-ONLY rollback: removes every entry owned by $ownerShort.
     * This is never reachable through ServiceRegistryInterface — it exists
     * for the manager's transactional registration path so a refused
     * module's partially-added services cannot half-commit (no partial
     * state survives a rejected registration). Fail-closed: cannot touch
     * entries of any other owner and there is no wildcard.
     *
     * @param string $ownerShort
     * @return string[] Removed ids (acceptance order).
     */
    public function rollbackOwner( $ownerShort ) {
        $removed = [];
        foreach ( $this->order as $index => $id ) {
            if ( $this->entries[ $id ]['owner'] === (string) $ownerShort ) {
                $removed[] = $id;
                unset( $this->entries[ $id ], $this->order[ $index ] );
            }
        }
        $this->order = array_values( $this->order );

        return $removed;
    }
}
