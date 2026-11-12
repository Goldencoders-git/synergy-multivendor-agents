<?php
/**
 * WordPress-backed current-authentication state (Phase 4.2).
 *
 * Thin, read-only wrapper around WordPress core authentication:
 *   - identity source: wp_get_current_user() (cookie/session channel),
 *   - capability source: the resolved WP_User's allcaps map (the exact
 *     map WordPress capabilities are evaluated against).
 *
 * It never WRITES anything: no login, no cap grants, no role changes. It
 * exists so authorization code has one injectable, testable description of
 * "who is calling" instead of repeating wp_get_current_user() inline.
 *
 * Fail-closed by construction: anonymous → id 0, isLoggedIn() false,
 * can() false for everything (a blank/unknown capability name included).
 *
 * @package SMA\Core\Identity
 */

namespace SMA\Core\Identity;

final class CurrentUser implements IdentityInterface {

    /**
     * @var \WP_User|null Cached resolution (null = anonymous or an
     *                      environment where only the classic auth
     *                      primitives are available).
     */
    private $user = null;

    /**
     * @var bool Cached logged-in state (kept separately so environments
     *           simulating WordPress through the classic functions —
     *           is_user_logged_in/current_user_can, as the WP-CLI and some
     *           test harnesses do — resolve correctly).
     */
    private $loggedIn = false;

    /**
     * @var bool
     */
    private $resolved = false;

    /**
     * Report only the authentication STATE (no capability evaluation).
     *
     * @return AuthenticationResult
     */
    public function authentication() {
        if ( $this->isLoggedIn() ) {
            return AuthenticationResult::authenticated( $this->id() );
        }

        return AuthenticationResult::anonymous();
    }

    public function id() {
        $user = $this->resolve();
        if ( $user ) {
            return (int) $user->ID;
        }
        if ( $this->isLoggedIn() && function_exists( 'get_current_user_id' ) ) {
            return (int) get_current_user_id();
        }

        return 0;
    }

    public function isLoggedIn() {
        $this->resolve();

        return $this->loggedIn;
    }

    public function user() {
        return $this->resolve();
    }

    public function can( $capability ) {
        if ( ! is_string( $capability ) || $capability === '' ) {
            return false; // fail closed
        }

        $user = $this->resolve();
        if ( $user ) {
            // allcaps is the map WordPress itself computes for capability
            // evaluation (user_can() uses it); reading it keeps identity logic
            // pure and mock-friendly without bypassing or re-inventing caps.
            return ! empty( $user->allcaps[ $capability ] );
        }

        // Classic-primitive fallback for harnesses/contexts where only the
        // official WordPress auth functions exist (identical semantics:
        // current_user_can() defers to the same current-user machinery).
        return $this->loggedIn && function_exists( 'current_user_can' ) && current_user_can( $capability );
    }

    /**
     * Resolve once per request. Anonymous and broken resolutions are both
     * stored as null (never a partially-initialized user object).
     *
     * @return \WP_User|null
     */
    private function resolve() {
        if ( ! $this->resolved ) {
            $this->resolved = true;
            if ( function_exists( 'wp_get_current_user' ) ) {
                $wp_user = wp_get_current_user();
                if ( is_object( $wp_user ) && isset( $wp_user->ID ) && (int) $wp_user->ID > 0 ) {
                    $this->user     = $wp_user;
                    $this->loggedIn = true;
                }
            } elseif ( function_exists( 'is_user_logged_in' ) ) {
                $this->loggedIn = (bool) is_user_logged_in();
            }
        }

        return $this->user;
    }
}
