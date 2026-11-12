<?php
/**
 * Financial operation request value object (Phase 4.6).
 *
 * Everything one execution of a registered financial operation receives:
 * the actor's identity (P4.2 contract), an explicitly whitelisted context
 * map, and an optional idempotency key (the duplicate-operation anchor).
 *
 * Authorization boundary (P4.6 §B): the ENGINE requires the actor to be
 * logged-in AND to hold the operation's registered capability. Nonce /
 * CSRF verification is a TRANSPORT concern — the WordPress REST or admin
 * channel that receives the HTTP request must verify the nonce through
 * AccessManager::requireNonceGate() BEFORE calling the engine; the engine
 * does not re-guess transport state it cannot see. This split is the same
 * channel split the Phase 1 hardening standardized.
 *
 * Strictness by construction (fail-safe):
 *  - the identity is REQUIRED (there is no system identity concept yet —
 *    a documented P4.2 limitation, not silently invented here);
 *  - context is a flat map: string keys (pattern-checked), scalar-or-null
 *    values only, at most 40 entries. Objects/arrays are refused so a
 *    request can never smuggle injection surface into handlers' logs;
 *  - idempotency key: optional, 1–64 chars, token charset only.
 * Invalid input raises \InvalidArgumentException: an invalid request can
 * never exist as an object.
 *
 * @package SMA\Core\Financial
 */

namespace SMA\Core\Financial;

use SMA\Core\Identity\IdentityInterface;

final class FinancialOperationRequest {

    const KEY_PATTERN     = '/^[A-Za-z0-9_\-]{1,64}$/';
    const CONTEXT_KEY_MAX = 40;

    /**
     * @var IdentityInterface Never null, never anonymous (validated as
     *                        logged-in by the ENGINE; ownership of the
     *                        identity object alone is not authorization).
     */
    private $identity;

    /**
     * @var array<string, scalar|null> Flat, whitelist-validated context.
     */
    private $context;

    /**
     * @var string|null
     */
    private $idempotencyKey;

    /**
     * @param IdentityInterface   $identity       Actor (must be logged in — enforced by engine).
     * @param array<string, mixed> $context       Flat scalar|null map.
     * @param string|null          $idempotencyKey Optional duplicate-protection key.
     */
    public function __construct( IdentityInterface $identity, array $context = [], $idempotencyKey = null ) {
        $this->identity = $identity;

        if ( count( $context ) > self::CONTEXT_KEY_MAX ) {
            throw new \InvalidArgumentException( 'financial operation request context exceeds the 40-entry limit' );
        }
        $clean = [];
        foreach ( $context as $key => $value ) {
            if ( ! is_string( $key ) || $key === '' || strlen( $key ) > 64
                || preg_match( '/^[A-Za-z][A-Za-z0-9_\-]{0,63}$/', $key ) !== 1 ) {
                throw new \InvalidArgumentException( 'financial operation request context key must match the documented pattern' );
            }
            if ( ! is_scalar( $value ) && $value !== null ) {
                throw new \InvalidArgumentException( 'financial operation request context values must be scalar or null' );
            }
            $clean[ $key ] = $value;
        }
        $this->context = $clean;

        if ( $idempotencyKey !== null ) {
            if ( ! is_string( $idempotencyKey )
                || preg_match( self::KEY_PATTERN, $idempotencyKey ) !== 1 ) {
                throw new \InvalidArgumentException( 'financial operation idempotency key must match the documented token pattern (or be null)' );
            }
        }
        $this->idempotencyKey = $idempotencyKey !== null ? (string) $idempotencyKey : null;
    }

    /**
     * @return IdentityInterface
     */
    public function identity() {
        return $this->identity;
    }

    /**
     * Reads one context value.
     *
     * @param string $key
     * @param bool   $present Set to true when the key existed in the map.
     * @return scalar|null The value when present, null otherwise.
     */
    public function contextValue( $key, &$present = null ) {
        $present = array_key_exists( $key, $this->context );

        return $present ? $this->context[ $key ] : null;
    }

    /**
     * @return array<string, scalar|null>
     */
    public function context() {
        return $this->context;
    }

    /**
     * @return string|null
     */
    public function idempotencyKey() {
        return $this->idempotencyKey;
    }
}
