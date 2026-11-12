<?php
/**
 * Module lifecycle vocabulary + transition contract (Phase 4.4).
 *
 * DEFINITION ONLY — no runtime orchestration and no module-specific state
 * mutation exist in this phase. Provides:
 *  - the closed state vocabulary every lifecycle mention must use,
 *  - the deterministic `canTransition()` rule future orchestration MUST
 *    respect (contract-validation level, so invalid transitions can be
 *    rejected before anything executes).
 *
 * States: DISCOVERED → VALID → REGISTERED → ACTIVE; ACTIVE → INACTIVE
 * (and back); FAILED / UNAVAILABLE are enterable side-states from any
 * non-terminal state, with recovery paths documented in the map.
 *
 * @package SMA\Core\Contracts
 */

namespace SMA\Core\Contracts;

final class ModuleLifecycle {

    const STATE_DISCOVERED = 'discovered';
    const STATE_VALID      = 'valid';
    const STATE_REGISTERED = 'registered';
    const STATE_ACTIVE     = 'active';
    const STATE_INACTIVE   = 'inactive';
    const STATE_FAILED     = 'failed';
    const STATE_UNAVAILABLE = 'unavailable';

    /**
     * Deterministic allowed-transition map. Keys: from-state; values:
     * reachable next states. Recovery edges are explicit (failed can move
     * back to valid after repair; unavailable re-enters valid/discovered
     * only through re-validation), otherwise failed/unavailable are
     * terminal for the boot of that module.
     */
    const TRANSITIONS = [
        self::STATE_DISCOVERED   => [ self::STATE_VALID, self::STATE_FAILED, self::STATE_UNAVAILABLE ],
        self::STATE_VALID        => [ self::STATE_REGISTERED, self::STATE_FAILED, self::STATE_UNAVAILABLE ],
        self::STATE_REGISTERED   => [ self::STATE_ACTIVE, self::STATE_INACTIVE, self::STATE_FAILED, self::STATE_UNAVAILABLE ],
        self::STATE_ACTIVE       => [ self::STATE_INACTIVE, self::STATE_FAILED ],
        self::STATE_INACTIVE     => [ self::STATE_ACTIVE, self::STATE_REGISTERED, self::STATE_FAILED, self::STATE_UNAVAILABLE ],
        self::STATE_FAILED       => [ self::STATE_VALID, self::STATE_INACTIVE ],
        self::STATE_UNAVAILABLE  => [ self::STATE_VALID, self::STATE_INACTIVE ],
    ];

    /**
     * @param string $state
     * @return bool
     */
    public static function isValid( $state ) {
        return is_string( $state )
            && array_key_exists( $state, self::TRANSITIONS );
    }

    /**
     * Deterministic contract-level transition rule.
     *
     * @param string $from
     * @param string $to
     * @return bool
     */
    public static function canTransition( $from, $to ) {
        if ( ! self::isValid( $from ) || ! self::isValid( $to ) ) {
            return false;
        }

        return in_array( $to, self::TRANSITIONS[ $from ], true );
    }

    /**
     * @return string[]
     */
    public static function states() {
        return array_keys( self::TRANSITIONS );
    }
}
