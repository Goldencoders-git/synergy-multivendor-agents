<?php
/**
 * Permission gate contract (Phase 4.2).
 *
 * The bundled authorization pattern this codebase standardized in Phase 1
 * (REP-AUTH family): authenticated operator + capability + valid nonce,
 * checked in that order BEFORE any state change or privileged read.
 *
 * @package SMA\Core\Access
 */

namespace SMA\Core\Access;

use SMA\Core\Identity\IdentityInterface;

interface PermissionCheckerInterface {

    /**
     * @param string                 $nonce    Supplied nonce value ('' = none).
     * @param string                 $action   Nonce action the nonce must verify against.
     * @param string                 $capability Required capability.
     * @param IdentityInterface|null $identity Optional explicit identity.
     * @return AccessDecision Unauthenticated / denied(nonce) / denied(capability) / allowed.
     */
    public function requireNonceGate( $nonce, $action, $capability, IdentityInterface $identity = null );
}
