<?php
/**
 * Migration ownership contract for modules (Phase 4.4, domain D).
 *
 * DEFINITION ONLY: how a future module DECLARES (a) that it exclusively
 * owns one data zone, (b) the schema/data-layout version currently in
 * effect, (c) an optional compatibility note (free string, value-safe).
 * Executing a migration, changing a schema and comparing ownership across
 * modules is future Module Manager work.
 *
 * @package SMA\Core\Contracts
 */

namespace SMA\Core\Contracts;

interface MigratableModuleInterface {

    /**
     * @return MigrationOwnership
     */
    public function migrationOwnership();
}
