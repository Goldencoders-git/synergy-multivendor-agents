<?php
/**
 * Core kernel service-exception family (Phase 4.1).
 *
 * The kernel throws these instead of leaking raw container internals or
 * letting a missing/misregistered service surface as a fatal WordPress
 * error. They are deliberately NOT a general DI framework — the exceptions
 * exist so boot failures are identifiable service events with a service
 * identity attached, exactly as required by the Phase 4.1 spec
 * (structured error recording with service identity + boot stage).
 *
 * @package SMA\Core\Plugin\Exception
 */

namespace SMA\Core\Plugin\Exception;

/**
 * Base exception for every service-registration/resolution error raised by
 * the Core kernel. Carries the affected service id so callers and tests can
 * assert on identity without parsing messages.
 */
class ServiceException extends \Exception {

    /**
     * Service id the error applies to ('' when the error concerns the
     * boot process itself, e.g. registration after boot).
     *
     * @var string
     */
    protected $service = '';

    /**
     * Boot stage the error was raised at ('register', 'resolve',
     * 'dependency' or '' for whole-boot errors).
     *
     * @var string
     */
    protected $stage = '';

    /**
     * @param string $message Human-readable error.
     * @param string $service  Service id (or '' for boot-level errors).
     * @param string $stage    Boot stage ('register'|'resolve'|'dependency') or ''.
     */
    public function __construct( $message, $service = '', $stage = '' ) {
        parent::__construct( $message );
        $this->service = (string) $service;
        $this->stage   = (string) $stage;
    }

    /**
     * Affected service id ('' when not tied to one service).
     *
     * @return string
     */
    public function service() {
        return $this->service;
    }

    /**
     * Boot stage the error was raised at ('' when not stage-specific).
     *
     * @return string
     */
    public function stage() {
        return $this->stage;
    }
}

/**
 * Thrown when a service id is requested or referenced but was never bound.
 * Message names the missing id explicitly so the error is actionable.
 */
class ServiceNotDefinedException extends ServiceException {
}
