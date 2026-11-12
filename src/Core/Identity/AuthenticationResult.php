<?php
/**
 * Authentication state value object (Phase 4.2).
 *
 * Answers ONLY "who is calling" (state), never "may they act" — that is
 * AccessDecision's job. Keeping the two types separate is the architectural
 * guard for the "authentication !== authorization" rule.
 *
 * @package SMA\Core\Identity
 */

namespace SMA\Core\Identity;

final class AuthenticationResult {

    const REASON_ANONYMOUS     = 'anonymous';
    const REASON_AUTHENTICATED = 'authenticated';

    /**
     * @var bool
     */
    private $authenticated = false;

    /**
     * @var int
     */
    private $userId = 0;

    /**
     * @var string
     */
    private $reason = self::REASON_ANONYMOUS;

    /**
     * @param bool   $authenticated
     * @param int    $userId
     * @param string $reason self::REASON_*
     */
    public function __construct( $authenticated, $userId, $reason ) {
        $this->authenticated = (bool) $authenticated;
        $this->userId        = (int) $userId;
        $this->reason        = (string) $reason;
    }

    public static function anonymous() {
        return new self( false, 0, self::REASON_ANONYMOUS );
    }

    public static function authenticated( $userId ) {
        return new self( true, (int) $userId, self::REASON_AUTHENTICATED );
    }

    /**
     * @return bool
     */
    public function isAuthenticated() {
        return $this->authenticated;
    }

    /**
     * @return int
     */
    public function userId() {
        return $this->userId;
    }

    /**
     * @return string
     */
    public function reason() {
        return $this->reason;
    }
}
