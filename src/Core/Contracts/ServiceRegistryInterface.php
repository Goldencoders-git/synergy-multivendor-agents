<?php
/**
 * Service registry contract (Phase 4.4, domain C — split into its own file
 * in Phase 4.5 so Composer's PSR-4 autoloader can resolve it by name; the
 * public semantics are UNCHANGED, only the file layout moved).
 *
 * How a future module ADDS its services: explicitly, via a ServiceRegistry
 * implementation owned by the future Module Manager. The registry contract
 * mirrors the Kernel registration shape (id + factory + dependencies) so
 * module service wiring stays consistent with Core conventions, WITHOUT
 * exposing the mutable Kernel/Container internals — modules never get a
 * reference to the real container.
 *
 * @package SMA\Core\Contracts
 */

namespace SMA\Core\Contracts;

interface ServiceRegistryInterface {

    /**
     * Register one module service (same determinism rules as Core\Kernel:
     * unique id, zero-arg factory, dependency ids).
     *
     * @param string   $id       The module's short name is RECOMMENDED as
     *                               the first segment of the service id,
     *                               mirroring service-id hygiene.
     * @param callable $factory  Zero-arg factory.
     * @param string[] $depends
     * @return void
     */
    public function add( $id, $factory, array $depends = [] );
}
