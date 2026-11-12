<?php
/**
 * Service registration contract for modules (Phase 4.4, domain C).
 *
 * How a future module CONTRIBUTES its services: its
 * providesServices() deliverable implements this interface and registers
 * entries into the Module-Manager-owned ServiceRegistryInterface (NOT the
 * raw Kernel container). The registry CONTRACT itself lives in its own
 * file (ServiceRegistryInterface.php) since Phase 4.5 so autoloading
 * resolves both by name; the public semantics are UNCHANGED.
 *
 * DEFINITION ONLY at P4.4: the implementation arrived in Phase 4.5
 * (ModuleManager's ModuleServiceRegistry). Contracts are not registered
 * as Kernel services (task §6).
 *
 * @package SMA\Core\Contracts
 */

namespace SMA\Core\Contracts;

interface ServiceRegistrationInterface {

    /**
     * @param ServiceRegistryInterface $registry The Module-Manager-owned
     *                                           registry (NOT the raw
     *                                           Kernel container).
     * @return void
     */
    public function registerServices( ServiceRegistryInterface $registry );
}
