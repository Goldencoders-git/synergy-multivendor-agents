<?php
/**
 * Deterministic manifest/contract validation service (Phase 4.4).
 *
 * The single place where FUTURE orchestration (the Module Manager) asks
 * "is this module contract-consistent?" BEFORE any registration or
 * activation. Shape validity is already guaranteed by construction (the
 * value objects refuse invalid input); this validator performs the
 * CROSS-CONTRACT checks that need a composed view:
 *
 *   1. exhibit-contract conformance: a ModuleInterface implementation must
 *      return the same manifest on repeat calls, all deliverables it
 *      exposes must be instances of the exact contract interfaces, and
 *      handler tables (extension points) must map strings to callables.
 *   2. lifecycle validity at contract level: the manifest/deps state
 *      vocabulary check for a requested transition via
 *      ModuleLifecycle::canTransition() — orchestration never invents
 *      another vocabulary.
 *   3. dependency-shape aggregation across composed contracts (e.g. no
 *      reference to a nonexistent/invalid identifier shape).
 *
 * It reports a typed result (ContractValidated) with value-free error
 * codes; NO reflection-based auto-discovery, no dynamic loading, no
 * mutation of core internals.
 *
 * @package SMA\Core\Contracts
 */

namespace SMA\Core\Contracts;

final class ContractValidator {

    /**
     * Error codes (stable vocabulary, value-free).
     */
    const ERR_MANIFEST_UNSTABLE      = 'manifest_unstable';
    const ERR_DELIVERABLE_TYPE       = 'deliverable_type_mismatch';
    const ERR_EXTENSION_TABLE        = 'extension_table_invalid';
    const ERR_EXTENSION_ID           = 'extension_point_id_invalid';
    const ERR_EVENT_CONTRACT         = 'event_subscription_contract';
    const ERR_LIFECYCLE_TRANSITION   = 'lifecycle_transition_invalid';
    const ERR_LIFECYCLE_STATE        = 'lifecycle_state_unknown';
    const ERR_MIGRATION_OWNER_MISMATCH = 'migration_owner_mismatch';

    /**
     * Conformance of a module implementation versus its own manifest and
     * the contract surfaces (test behaviors 8–9, 6-7, 13).
     *
     * @param ModuleInterface $module
     * @return ContractValidated
     */
    public function validateModule( ModuleInterface $module ) {
        $errors = [];

        $m1 = $module->manifest();
        $m2 = $module->manifest();
        if ( ! $m1 instanceof ModuleManifest || $m2 !== $m1 ) {
            $errors[] = [ 'code' => self::ERR_MANIFEST_UNSTABLE, 'detail' => '' ];
        }

        // Deliverables must implement the exact contracts (no duck-typing).
        $services = $module->providesServices();
        $extensions = $module->providesExtensionPoints();
        $subscriptions = $module->eventSubscriptions();
        $migrations = $module->migrationOwnership();

        if ( $services !== null && ! $services instanceof ServiceRegistrationInterface ) {
            $errors[] = [ 'code' => self::ERR_DELIVERABLE_TYPE, 'detail' => 'services' ];
        }
        if ( $extensions !== null && ! $extensions instanceof ExtensionProviderInterface ) {
            $errors[] = [ 'code' => self::ERR_DELIVERABLE_TYPE, 'detail' => 'extension-points' ];
        }
        if ( $subscriptions !== null
            && ! $subscriptions instanceof \SMA\Core\Events\EventSubscriberInterface ) {
            $errors[] = [ 'code' => self::ERR_DELIVERABLE_TYPE, 'detail' => 'events' ];
        }
        if ( $migrations !== null && ! $migrations instanceof MigratableModuleInterface ) {
            $errors[] = [ 'code' => self::ERR_DELIVERABLE_TYPE, 'detail' => 'migrations' ];
        }

        // Extension-point table: id-shape + callable validation (behavior 9).
        if ( $extensions !== null ) {
            if ( ! is_array( $extensions->extensionPoints() ) ) {
                $errors[] = [ 'code' => self::ERR_EXTENSION_TABLE, 'detail' => 'not a map' ];
            } else {
                foreach ( $extensions->extensionPoints() as $name => $callable ) {
                    if ( ! is_string( $name ) || ! preg_match( ModuleId::FORMAT_PATTERN, $name ) ) {
                        $errors[] = [ 'code' => self::ERR_EXTENSION_ID, 'detail' => '' ];
                    }
                    if ( ! is_callable( $callable ) ) {
                        $errors[] = [ 'code' => self::ERR_EXTENSION_TABLE, 'detail' => (string) $name ];
                    }
                }
            }
        }

        // Migration ownership must be owned by the module itself (D).
        if ( $migrations !== null
            && ! $migrations->migrationOwnership()->owner()->equals( $module->manifest()->id() ) ) {
            $errors[] = [ 'code' => self::ERR_MIGRATION_OWNER_MISMATCH, 'detail' => '' ];
        }

        return new ContractValidated( $m1, $errors );
    }

    /**
     * Contract-level lifecycle-transition check (behaviors 6–7).
     *
     * @param string $from
     * @param string $to
     * @return ContractValidated
     */
    public function validateTransition( $from, $to ) {
        $errors = [];
        if ( ! ModuleLifecycle::isValid( $from ) ) {
            $errors[] = [ 'code' => self::ERR_LIFECYCLE_STATE, 'detail' => 'from' ];
        }
        if ( ! ModuleLifecycle::isValid( $to ) ) {
            $errors[] = [ 'code' => self::ERR_LIFECYCLE_STATE, 'detail' => 'to' ];
        }
        if ( $errors === [] && ! ModuleLifecycle::canTransition( $from, $to ) ) {
            $errors[] = [ 'code' => self::ERR_LIFECYCLE_TRANSITION, 'detail' => $from . '->' . $to ];
        }

        return new ContractValidated( null, $errors );
    }
}
