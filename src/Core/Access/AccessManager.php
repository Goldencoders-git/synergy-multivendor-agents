<?php
/**
 * Central authorization service (Phase 4.2).
 *
 * Translates the four authorization questions (capability, nonce gate,
 * resource ownership, identity presence) into ONE decision vocabulary,
 * ALWAYS fail-closed:
 *   - anonymous requests → UNAUTHENTICATED (never a silent deny that
 *     indistinguishably merges identity vs permission problems),
 *   - blank/unknown capability or resource type → DENIED (invalid input
 *     is never accidentally permissive),
 *   - every non-ALLOWED outcome denies access for the caller.
 *
 * WordPress stays authoritative for authentication and capability
 * evaluation: this class only composes existing WP primitives
 * (wp_get_current_user allcaps via CurrentUser, wp_verify_nonce, get_post)
 * the same way the hardened Phase-1 call sites do. It deliberately does
 * NOT replace those call sites wholesale in P4.2 — it is registered in the
 * Core kernel and consumed where behavior is regression-pinned
 * (AdminApp\AdminRestApi::require_admin); remaining call sites migrate
 * behind their existing suites in later phases.
 *
 * Reasons are value-free (no capability lists of unauthorized requests,
 * no nonces, no user data) and log-safe by construction.
 *
 * @package SMA\Core\Access
 */

namespace SMA\Core\Access;

use SMA\Core\Identity\CurrentUser;
use SMA\Core\Identity\IdentityInterface;

final class AccessManager implements
    CapabilityCheckerInterface,
    PermissionCheckerInterface,
    ResourceAccessInterface {

    /**
     * WordPress capability every hardened admin-console gate requires.
     */
    const CAP_MANAGE_OPTIONS = 'manage_options';

    /**
     * Resource types supported over existing record contracts. A type NOT
     * in this map is denied as 'unknown resource type' — never guessed at.
     *
     * Phase 8.1: additional contract-backed portal types may be served by
     * a registered OwnershipResolverInterface (see
     * registerResourceOwnershipResolver()); WITHOUT a resolver they stay
     * DENIED exactly like any unknown type.
     */
    const RES_WITHDRAW_RECORD = 'withdraw_record';

    /**
     * Phase 8.1 (P8-D2): WooCommerce order owned by the buying customer
     * (client portal). Resolver: ClientOrderOwnershipResolver.
     */
    const RES_CLIENT_ORDER = 'client_order';

    /**
     * Phase 8.1: marketplace product owned by its author (vendor portal
     * base). Resolver: VendorProductOwnershipResolver.
     */
    const RES_VENDOR_PRODUCT = 'vendor_product';

    /**
     * The withdraw CPT the existing front-end contract validates against.
     */
    const POST_TYPE_WITHDRAW = 'rep_withdraw_type';

    /**
     * Meta key the existing contract reads pending-status from (exact
     * value '1' = pending, per get_withdraw_status_list()).
     */
    const META_WITHDRAW_STATUS = 'representative_withdraw_status';

    /**
     * @var IdentityInterface|null Explicit identity (tests/injection);
     *                              null → live WordPress identity.
     */
    private $identity;

    /**
     * @var array<string,OwnershipResolverInterface> Contract-backed
     *      ownership resolvers by exact resource type (Phase 8.1).
     */
    private $resolvers = [];

    /**
     * @param IdentityInterface|null $identity Injected identity resolver;
     *                                         defaults to the live WP one.
     */
    public function __construct( IdentityInterface $identity = null ) {
        $this->identity = $identity;
    }

    /**
     * The identity used for evaluation (injected one wins).
     *
     * @return IdentityInterface
     */
    public function identity() {
        if ( $this->identity !== null ) {
            return $this->identity;
        }

        return new CurrentUser();
    }

    /**
     * Is there an authenticated identity for this evaluation at all?
     *
     * @param IdentityInterface|null $identity Optional explicit identity.
     * @return bool
     */
    public function isAuthenticated( IdentityInterface $identity = null ) {
        return $this->identityFor( $identity )->isLoggedIn();
    }

    /**
     * CAPABILITY question: capability-only gate (no nonce, no resource).
     * Order of reasons mirrors the existing REST permission callbacks:
     * unauthenticated (401-equivalent) → invalid/missing (403-equivalent).
     *
     * @param string                 $capability
     * @param IdentityInterface|null $identity
     * @return AccessDecision
     */
    public function requireCapability( $capability, IdentityInterface $identity = null ) {
        $identity = $this->identityFor( $identity );

        if ( ! $identity->isLoggedIn() ) {
            return AccessDecision::unauthenticated();
        }

        if ( ! is_string( $capability ) || $capability === '' ) {
            // Fail closed: an invalid capability REQUEST must never be
            // permissive by accident.
            return AccessDecision::denied( 'invalid capability request' );
        }

        if ( $identity->can( $capability ) ) {
            return AccessDecision::allowed();
        }

        return AccessDecision::denied( 'missing capability: ' . $capability );
    }

    /**
     * PERMISSION question: the REP-AUTH-1 bundle — authenticated operator,
     * capability, then nonce — in exactly the verification order the
     * hardened AJAX/admin-post handlers use (cap before nonce cost, as in
     * deny_unauthorized_admin_request()).
     *
     * @param string                 $nonce
     * @param string                 $action
     * @param string                 $capability
     * @param IdentityInterface|null $identity
     * @return AccessDecision
     */
    public function requireNonceGate( $nonce, $action, $capability, IdentityInterface $identity = null ) {
        $capabilityDecision = $this->requireCapability( $capability, $identity );
        if ( ! $capabilityDecision->isAllowed() ) {
            return $capabilityDecision; // unauthenticated or denied already
        }

        $action = (string) $action;
        if ( $action === '' || ( ! is_string( $nonce ) && ! is_numeric( $nonce ) ) ) {
            return AccessDecision::denied( 'missing or malformed nonce' );
        }
        $nonce = (string) $nonce;

        if ( $nonce === '' || ! function_exists( 'wp_verify_nonce' )
            || ! wp_verify_nonce( $nonce, $action ) ) {
            return AccessDecision::denied( 'invalid nonce' );
        }

        return AccessDecision::allowed();
    }

    /**
     * Register a contract-backed ownership resolver for ONE resource type
     * (Phase 8.1). Fail-closed registration discipline:
     *   - blank/non-string type → refused,
     *   - the built-in Phase 1 type (withdraw_record) can NEVER be
     *     overridden,
     *   - duplicate registration is REFUSED (first registration wins;
     *     silently replacing an ownership contract is never permitted),
     *   - the resolver's own resourceType() must match the registered key.
     *
     * @param string                     $resourceType Exact resource type.
     * @param OwnershipResolverInterface $resolver     The resolver.
     * @return bool True when registered; false when refused.
     */
    public function registerResourceOwnershipResolver( $resourceType, OwnershipResolverInterface $resolver ) {
        if ( ! is_string( $resourceType ) || $resourceType === '' ) {
            return false;
        }
        if ( $resourceType === self::RES_WITHDRAW_RECORD ) {
            return false;
        }
        if ( isset( $this->resolvers[ $resourceType ] ) ) {
            return false;
        }
        if ( ! $resolver instanceof OwnershipResolverInterface
            || $resolver->resourceType() !== $resourceType ) {
            return false;
        }

        $this->resolvers[ $resourceType ] = $resolver;

        return true;
    }

    /**
     * RESOURCE question: ownership of one specific record, decided ONLY
     * through the existing Phase-1 record contracts. 'withdraw_record'
     * mirrors RepresentativeWithdraw's hardened front-end check verbatim:
     * record exists → is a rep_withdraw_type → post_author is the caller →
     * meta status is exactly '1' (pending). Everything else fails closed;
     * existence is reported as UNAVAILABLE without leaking further shape.
     *
     * Phase 8.1: contract-backed portal types (RES_CLIENT_ORDER,
     * RES_VENDOR_PRODUCT) dispatch to their registered resolver AFTER the
     * same fail-closed identity checks — the resolver receives a validated
     * id and an authenticated identity and answers in the same decision
     * vocabulary. Types without a resolver remain DENIED.
     *
     * @param string                 $resourceType
     * @param int|string             $resourceId
     * @param IdentityInterface|null $identity
     * @return AccessDecision
     */
    public function requireResourceOwnership( $resourceType, $resourceId, IdentityInterface $identity = null ) {
        $identity = $this->identityFor( $identity );

        if ( ! $identity->isLoggedIn() ) {
            return AccessDecision::unauthenticated();
        }

        if ( ! is_string( $resourceType ) || $resourceType === '' ) {
            return AccessDecision::denied( 'unknown resource type' );
        }
        if ( $resourceType !== self::RES_WITHDRAW_RECORD
            && ! isset( $this->resolvers[ $resourceType ] ) ) {
            // Fail closed: types without a contract behind them are
            // not invented here (no future business assumptions).
            return AccessDecision::denied( 'unknown resource type' );
        }

        $id = (int) $resourceId;
        if ( $id < 1 ) {
            return AccessDecision::unavailable( 'invalid resource reference' );
        }

        if ( $resourceType === self::RES_WITHDRAW_RECORD ) {
            return $this->resolveWithdrawRecordOwnership( $id, $identity );
        }

        // Phase 8.1: resolver dispatch (identity + id already validated).
        return $this->resolvers[ $resourceType ]->resolveOwnership( $id, $identity );
    }

    /**
     * The BUILT-IN Phase 1 withdraw-record ownership contract, verbatim.
     *
     * @param int               $id       Pre-validated record id.
     * @param IdentityInterface $identity Authenticated identity.
     * @return AccessDecision
     */
    private function resolveWithdrawRecordOwnership( $id, IdentityInterface $identity ) {
        $post = false;
        if ( function_exists( 'get_post' ) ) {
            $post = get_post( $id );
        }
        if ( ! $post || ( isset( $post->post_type ) && $post->post_type !== self::POST_TYPE_WITHDRAW ) ) {
            // Quote-only: identical observable contract to the existing
            // handlers (404-class), no resource-shape hints.
            return AccessDecision::unavailable( 'resource not found' );
        }

        if ( (int) $post->post_author !== $identity->id() ) {
            return AccessDecision::denied( 'not the record owner' );
        }

        $status = '';
        if ( function_exists( 'get_post_meta' ) ) {
            $status = get_post_meta( $id, self::META_WITHDRAW_STATUS, true );
        }
        if ( '1' !== (string) $status ) {
            // Existing contract: only the caller's own PENDING records are
            // actionable; anything else is denied without distinguishing.
            return AccessDecision::denied( 'record not actionable for this operator' );
        }

        return AccessDecision::allowed();
    }

    /**
     * @param IdentityInterface|null $identity
     * @return IdentityInterface
     */
    private function identityFor( $identity ) {
        return $identity !== null ? $identity : $this->identity();
    }
}
