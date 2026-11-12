<?php
/**
 * Extension-point contract for modules (Phase 4.4, domain C).
 *
 * Named, callable extension points a future module OFFERS; other modules
 * interact ONLY through these names — never by reaching into the provider
 * module's internals or the Container. Consumers must perform their own
 * authorization (P4.2) before doing anything privileged with the result —
 * an extension point is a notification/service hook like events, not an
 * authorization mechanism.
 *
 * DEFINITION ONLY: dispatch/orchestration of extension points belongs to
 * the future Module Manager.
 *
 * @package SMA\Core\Contracts
 */

namespace SMA\Core\Contracts;

interface ExtensionProviderInterface {

    /**
     * @return array<string, callable> Extension point name → callable.
     *                                  Names follow the ModuleId shape
     *                                  (validated by ModuleId) and MUST
     *                                  be unique per module; a consumer
     *                                  references the point by
     *                                  `<extensionPointName>`.
     */
    public function extensionPoints();
}
