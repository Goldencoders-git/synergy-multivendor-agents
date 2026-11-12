<?php
/**
 * Core kernel service container (Phase 4.1).
 *
 * Minimal, explicit, framework-free service registry. Design constraints
 * (from the Phase 4.0 architecture plan and P4.1 task):
 *
 *  - Explicit registration: every service id is bound with a factory before
 *    it can be resolved. Unknown ids raise ServiceNotDefinedException with a
 *    clear, actionable message.
 *  - Singleton semantics where the plugin requires them: resolved services
 *    are cached, so every get() for an id returns the SAME instance — the
 *    exact "one instance per request" semantics SMA\Plugin had when it
 *    hard-'new'-ed each service exactly once.
 *  - No reflection, no automatic dependency injection, no auto-wiring.
 *    Dependencies are declared explicitly in bind() and are consumed by the
 *    KERNEL for boot isolation decisions; factories resolve their own
 *    dependencies the plain way.
 *  - No circular-dependency ambiguity: dependencies must reference services
 *    that are ALREADY bound at bind() time. Later-bound services therefore
 *    can never depend on earlier ones' ids, making the graph acyclic by
 *    construction; a re-entrant resolution attempt is additionally detected
 *    and reported at resolve time.
 *
 * @package SMA\Core\Plugin
 */

namespace SMA\Core\Plugin;

use SMA\Core\Plugin\Exception\ServiceException;
use SMA\Core\Plugin\Exception\ServiceNotDefinedException;

final class Container {

    /**
     * Service factories, keyed by service id, in registration order.
     *
     * @var array<string, callable>
     */
    private $factories = [];

    /**
     * Declared dependencies per service id (registration-time validated).
     *
     * @var array<string, string[]>
     */
    private $depends = [];

    /**
     * Resolved instances (singleton cache), in first-resolution order.
     *
     * @var array<string, mixed>
     */
    private $instances = [];

    /**
     * Ids currently being resolved (re-entrancy detection).
     *
     * @var array<string, bool>
     */
    private $resolving = [];

    /**
     * Bind a service. Registration order is preserved and IS the deliberate
     * boot order used by the Kernel.
     *
     * @param string   $id       Unique service id (e.g. 'representative.admin').
     * @param callable $factory  Zero-arg factory producing the service instance.
     * @param string[] $depends  Ids of services this service requires. Each must
     *                           already be bound (cycle-avoidance by construction).
     * @return void
     * @throws ServiceException On duplicate id, invalid id/dependency, or a
     *                          dependency referencing an unbound service.
     */
    public function bind( $id, $factory, array $depends = [] ) {
        if ( ! is_string( $id ) || $id === '' ) {
            throw new ServiceException( 'Container::bind() requires a non-empty string service id.' );
        }
        if ( ! is_callable( $factory ) ) {
            throw new ServiceException( sprintf( "Service '%s': the factory must be callable.", $id ), $id, 'register' );
        }
        if ( isset( $this->factories[ $id ] ) ) {
            throw new ServiceException(
                sprintf( "Service '%s' is already bound. Duplicate registration is not allowed.", $id ),
                $id,
                'register'
            );
        }
        foreach ( $depends as $dep ) {
            if ( ! is_string( $dep ) || $dep === '' ) {
                throw new ServiceException(
                    sprintf( "Service '%s' declares an invalid (empty or non-string) dependency.", $id ),
                    $id,
                    'register'
                );
            }
            if ( ! isset( $this->factories[ $dep ] ) ) {
                throw new ServiceException(
                    sprintf(
                        "Service '%s' depends on unknown service '%s'. Dependencies must be bound BEFORE the dependent service.",
                        $id,
                        $dep
                    ),
                    $id,
                    'register'
                );
            }
            if ( $dep === $id ) {
                throw new ServiceException(
                    sprintf( "Service '%s' cannot depend on itself.", $id ),
                    $id,
                    'register'
                );
            }
        }

        $this->factories[ $id ] = $factory;
        $this->depends[ $id ]   = $depends;
    }

    /**
     * Whether a service id has been bound.
     *
     * @param string $id Service id.
     * @return bool
     */
    public function has( $id ) {
        return isset( $this->factories[ $id ] );
    }

    /**
     * Resolve a service (cached: same instance on every call — the plugin's
     * existing one-instance-per-request semantics).
     *
     * @param string $id Service id.
     * @return mixed The service instance.
     * @throws ServiceNotDefinedException When the id was never bound.
     * @throws ServiceException           On circular (re-entrant) resolution.
     */
    public function get( $id ) {
        if ( ! is_string( $id ) || ! isset( $this->factories[ $id ] ) ) {
            throw new ServiceNotDefinedException(
                sprintf( "Service '%s' is not defined. Bind the service before resolving it.", $id ),
                (string) $id,
                'resolve'
            );
        }
        if ( array_key_exists( $id, $this->instances ) ) {
            return $this->instances[ $id ];
        }
        if ( isset( $this->resolving[ $id ] ) ) {
            // With bind()-time dependency validation this should never occur,
            // but a factory calling get() on its own id is still reported
            // unambiguously instead of looping to the recursion limit.
            throw new ServiceException(
                sprintf( "Circular service resolution detected for '%s'.", $id ),
                $id,
                'resolve'
            );
        }

        $this->resolving[ $id ] = true;
        try {
            $this->instances[ $id ] = ( $this->factories[ $id ] )();
        } finally {
            unset( $this->resolving[ $id ] );
        }

        return $this->instances[ $id ];
    }

    /**
     * Declared dependencies for a service id.
     *
     * @param string $id Service id.
     * @return string[]
     * @throws ServiceNotDefinedException When the id was never bound.
     */
    public function dependencies( $id ) {
        if ( ! isset( $this->depends[ $id ] ) ) {
            throw new ServiceNotDefinedException(
                sprintf( "Service '%s' is not defined.", $id ),
                (string) $id,
                'resolve'
            );
        }

        return $this->depends[ $id ];
    }

    /**
     * All bound service ids in registration order (the deliberate boot order).
     *
     * @return string[]
     */
    public function ids() {
        return array_keys( $this->factories );
    }
}
