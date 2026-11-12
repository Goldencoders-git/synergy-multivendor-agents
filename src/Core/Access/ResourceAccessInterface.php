<?php
/**
 * Resource-level access contract (Phase 4.2).
 *
 * Answers "may this IDENTITY touch THIS specific record?" — a question
 * general capability checks cannot answer ("can manage withdrawals" is not
 * "may modify somebody else's withdrawal"). Owners of resource types are
 * implemented inside AccessManager over the existing, hardened Phase-1
 * record contracts (no new ownership semantics invented).
 *
 * @package SMA\Core\Access
 */

namespace SMA\Core\Access;

use SMA\Core\Identity\IdentityInterface;

interface ResourceAccessInterface {

    /**
     * @param string                 $resourceType Stable resource-type key
     *                                           (currently: 'withdraw_record').
     * @param int                    $resourceId   Target record id (positive int).
     * @param IdentityInterface|null $identity     Optional explicit identity.
     * @return AccessDecision ALLOWED | DENIED | UNAUTHENTICATED | UNAVAILABLE
     */
    public function requireResourceOwnership( $resourceType, $resourceId, IdentityInterface $identity = null );
}
