<?php
/**
 * Core kernel boot result (Phase 4.1).
 *
 * Immutable, testable value object describing one kernel boot: which
 * services booted, which failed, which were blocked because one of their
 * declared dependencies failed/was blocked — plus structured error records
 * carrying service identity and boot stage.
 *
 * @package SMA\Core\Plugin
 */

namespace SMA\Core\Plugin;

final class BootResult {

    const SUCCESS_STATUS = 'booted';
    const FAILED_STATUS  = 'failed';
    const BLOCKED_STATUS = 'blocked';

    /**
     * Status per service id: self::SUCCESS_STATUS | FAILED_STATUS | BLOCKED_STATUS.
     *
     * @var array<string, string>
     */
    private $statuses = [];

    /**
     * Structured error records, in boot order.
     *
     * @var array<int, array<string, mixed>>
     */
    private $records = [];

    /**
     * Build from resolved boot state. Use Kernel::boot() / ::result() in
     * production; a public constructor for tests/harnesses only.
     *
     * @param array<string, string>              $statuses Status per service id.
     * @param array<int, array<string, mixed>>   $records  Structured error records.
     */
    public function __construct( array $statuses, array $records = [] ) {
        $this->statuses = $statuses;
        $this->records  = $records;
    }

    /**
     * Fully healthy boot? (No service failed AND no service was blocked.)
     * Mirrors the old unguarded Plugin::instances() contract: every service
     * got instantiated exactly once.
     *
     * @return bool
     */
    public function ok() {
        return $this->failed() === [] && $this->blocked() === [];
    }

    /**
     * Boot ran to completion for the registered service set (every id has an
     * accounted status — no silently skipped service).
     *
     * @return bool
     */
    public function isComplete() {
        return $this->failed() === [] && $this->blocked() === [];
    }

    /**
     * All service ids that resolved successfully, in boot order.
     *
     * @return string[]
     */
    public function booted() {
        return array_keys( $this->statuses, self::SUCCESS_STATUS, true );
    }

    /**
     * All service ids whose factory threw, in boot order.
     *
     * @return string[]
     */
    public function failed() {
        return array_keys( $this->statuses, self::FAILED_STATUS, true );
    }

    /**
     * All service ids that were NOT initialized because a declared dependency
     * failed or itself was blocked, in boot order.
     *
     * @return string[]
     */
    public function blocked() {
        return array_keys( $this->statuses, self::BLOCKED_STATUS, true );
    }

    /**
     * Status of one service id, or null when unknown.
     *
     * @param string $id Service id.
     * @return string|null
     */
    public function status( $id ) {
        return isset( $this->statuses[ $id ] ) ? $this->statuses[ $id ] : null;
    }

    /**
     * Structured error records: each is
     * ['service' => string, 'stage' => 'resolve'|'dependency', 'status' =>
     * 'failed'|'blocked', 'exception' => string(class), 'message' => string
     * (scrubbed), 'at' => float(microtime)].
     *
     * @return array<int, array<string, mixed>>
     */
    public function errors() {
        return $this->records;
    }

    /**
     * All accounted service ids, in boot order.
     *
     * @return string[]
     */
    public function services() {
        return array_keys( $this->statuses );
    }
}
