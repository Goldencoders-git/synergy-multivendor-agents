<?php
/**
 * Module contract (Phase 4.4, domain A/B/C definition).
 *
 * EVERY optional-work module implements this interface. It is the stable
 * identity contract the future Module Manager relies on: a module = an
 * immutable manifest plus OPTIONAL deliverables, each of which is itself
 * an explicit contract implemented only when the module really provides
 * it:
 *  - `providesServices()` (ServiceRegistrationInterface) — register its
 *    own services at registration time (through a Future ServiceRegistry
 *    contract, never the raw Container),
 *  - `providesExtensionPoints()` (ExtensionProviderInterface) — named
 *    extension hooks other modules may consume,
 *  - `eventSubscriptions()` (EventSubscriberInterface) — event handlers
 *    through the approved P4.3 Core interface, dispatched like any other
 *    subscriber (no special path),
 *  - `migrationOwnership()` (MigratableModuleInterface) — declared data
 *    ownership.
 *
 * Runtime orchestration (discovery, instantiation, registration, state
 * changes) is NOT in this phase; a contract = what the Module Manager may
 * call, never what is automatically executed.
 *
 * @package SMA\Core\Contracts
 */

namespace SMA\Core\Contracts;

interface ModuleInterface {

    /**
     * The immutable manifest describing this module (id, name, version,
     * type, dependencies, metadata). Must return the SAME manifest on every
     * call (immutability contract).
     *
     * @return ModuleManifest
     */
    public function manifest();

    /**
     * Service-registration stage hook (ServiceRegistrationInterface) or
     * null when the module registers no Core-adjacent services.
     *
     * @return ServiceRegistrationInterface|null
     */
    public function providesServices();

    /**
     * Extension-point registration (ExtensionProviderInterface) or null.
     *
     * @return ExtensionProviderInterface|null
     */
    public function providesExtensionPoints();

    /**
     * Event subscriptions via the approved Core event contract
     * (SMA\Core\Events\EventSubscriberInterface) or null.
     *
     * @return \SMA\Core\Events\EventSubscriberInterface|null
     */
    public function eventSubscriptions();

    /**
     * Declared migration ownership (MigratableModuleInterface) or null.
     *
     * @return MigratableModuleInterface|null
     */
    public function migrationOwnership();
}
