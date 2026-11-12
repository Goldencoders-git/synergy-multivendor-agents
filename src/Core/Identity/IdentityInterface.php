<?php
/**
 * Stable identity contract (Phase 4.2).
 *
 * The ONLY promise future Core services and optional modules may rely on
 * about "who is operating this request". Authentication stays exclusively
 * WordPress-backed (cookies/session — CurrentUser is a thin read of
 * wp_get_current_user(), never a replacement).
 *
 * @package SMA\Core\Identity
 */

namespace SMA\Core\Identity;

interface IdentityInterface {

    /**
     * WordPress user id of the current identity (0 = anonymous).
     *
     * @return int
     */
    public function id();

    /**
     * Whether an authenticated (non-anonymous) identity is present.
     *
     * @return bool
     */
    public function isLoggedIn();

    /**
     * The underlying WP_User, or null for an anonymous request.
     *
     * @return \WP_User|null
     */
    public function user();

    /**
     * Whether the identity possesses a WordPress capability.
     * Unknown/blank capability names must evaluate to false (fail closed).
     *
     * @param string $capability WordPress capability name.
     * @return bool
     */
    public function can( $capability );
}
