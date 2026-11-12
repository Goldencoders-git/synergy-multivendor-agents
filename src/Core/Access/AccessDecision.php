<?php
/**
 * Authorization decision value object (Phase 4.2).
 *
 * Immutable result of an authorization evaluation. Fail-closed is encoded
 * in the type: only explicitly ALLOWED grants access — any default, null
 * or unknown outcome is a deny when callers use allowed().
 *
 * Statuses (task §6 contract):
 *  - ALLOWED          : operation explicitly permitted.
 *  - DENIED           : authenticated but not permitted (capability,
 *                       nonce, ownership). Carries a stable, scrub-safe
 *                       reason suitable for logs.
 *  - UNAUTHENTICATED  : no anonymous fallback — the request has no identity.
 *  - UNAVAILABLE      : the targeted resource does not exist / is not of the
 *                       expected kind. Callers decide how this maps to
 *                       HTTP (404 etc.) — the DECISION never leaks details
 *                       about whether a differently-protected resource
 *                       exists (generic reason only).
 *
 * @package SMA\Core\Access
 */

namespace SMA\Core\Access;

final class AccessDecision {

    const STATUS_ALLOWED         = 'allowed';
    const STATUS_DENIED          = 'denied';
    const STATUS_UNAUTHENTICATED = 'unauthenticated';
    const STATUS_UNAVAILABLE     = 'unavailable';

    /**
     * @var string self::STATUS_*
     */
    private $status;

    /**
     * @var string
     */
    private $reason = '';

    /**
     * @param string $status self::STATUS_*
     * @param string $reason Stable, value-free description.
     */
    public function __construct( $status, $reason = '' ) {
        $this->status = (string) $status;
        $this->reason = (string) $reason;
    }

    public static function allowed() {
        return new self( self::STATUS_ALLOWED, 'permitted' );
    }

    public static function denied( $reason ) {
        return new self( self::STATUS_DENIED, (string) $reason );
    }

    public static function unauthenticated() {
        return new self( self::STATUS_UNAUTHENTICATED, 'no authenticated identity' );
    }

    public static function unavailable( $reason ) {
        return new self( self::STATUS_UNAVAILABLE, (string) $reason );
    }

    /**
     * The ONLY grant. Anything unknown/empty defaults to denied.
     *
     * @return bool
     */
    public function isAllowed() {
        return $this->status === self::STATUS_ALLOWED;
    }

    /**
     * @return string self::STATUS_*
     */
    public function status() {
        return $this->status;
    }

    /**
     * @return string
     */
    public function reason() {
        return $this->reason;
    }

    /**
     * Convenience classification used by HTTP adapters: whether the deny
     * class is the anonymous one (existing REST adapters map this to 401)
     * vs. a real authorization failure (403) or missing/unavailable target
     * (404). Fail-closed only concerns allowed(); unknown statuses here
     * report 'denied'-class mapping.
     *
     * @return string 'missing-identity' | 'denied' | 'unavailable'
     */
    public function denyClass() {
        if ( $this->status === self::STATUS_UNAUTHENTICATED ) {
            return 'missing-identity';
        }
        if ( $this->status === self::STATUS_UNAVAILABLE ) {
            return 'unavailable';
        }

        return 'denied';
    }
}
