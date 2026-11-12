<?php
/**
 * Refused notification-registry operation (Phase 4.7).
 *
 * NotificationRegistry add/refuse paths throw this typed exception with a
 * stable NotificationResult error code — the engine converts it into a
 * structured, attributable registration failure. Never leaks payloads.
 * Mirrors the P4.5 RegistryDenied / P4.6 FinancialDenied shape so reviewers
 * can read the same noise channel.
 *
 * @package SMA\Core\Notifications
 */

namespace SMA\Core\Notifications;

final class NotificationDenied extends \RuntimeException {

    /**
     * @var string One of the NotificationResult ERR_* codes.
     */
    private $code2;

    /**
     * @var string|null The registration identifier involved (value-free).
     */
    private $subject;

    /**
     * @param string      $errorCode
     * @param string|null $subject
     */
    public function __construct( $errorCode, $subject = null ) {
        parent::__construct( 'notification registry denied' );
        $this->code2   = (string) $errorCode;
        $this->subject = $subject !== null ? (string) $subject : null;
    }

    /**
     * @return string
     */
    public function errorCode() {
        return $this->code2;
    }

    /**
     * @return string|null
     */
    public function subject() {
        return $this->subject;
    }
}
