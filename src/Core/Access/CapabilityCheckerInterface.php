<?php
/**
 * Capability evaluation contract (Phase 4.2).
 *
 * Strictly the "does this identity have WordPress capability X?" question.
 * Deliberately separate from permission gates (nonce+capability bundles)
 * and from resource access — see AccessManager for the current single
 * implementation.
 *
 * @package SMA\Core\Access
 */

namespace SMA\Core\Access;

use SMA\Core\Identity\IdentityInterface;

interface CapabilityCheckerInterface {

    /**
     * @param string                     $capability WordPress capability name.
     * @param IdentityInterface|null     $identity   Explicit identity, or null
     *                                               to use current-authentication
     *                                               resolution.
     * @return AccessDecision
     */
    public function requireCapability( $capability, IdentityInterface $identity = null );
}
