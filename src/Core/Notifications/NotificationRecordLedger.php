<?php
/**
 * Notification record ledger (Phase 4.7).
 *
 * Append-only, in-process list of content-free NotificationRecord
 * entries, written ONLY by the engine through the explicitly @internal
 * append surface. No update, no overwrite, no removal API exists. Read
 * side: all(), recordsForEvent(), per-sequence at(), counts.
 *
 * Documented HONEST limitation (never silently downgraded and not hidden
 * by a fake persistence claim): in-process and per-request. Durable
 * persistence (storage location, schema, privacy partitioning) is
 * BLOCKED pending explicit architectural authorization — creating a
 * schema now would be a speculative decision, explicitly forbidden by
 * the P4.7 brief (§2.8, §10).
 *
 * @package SMA\Core\Notifications
 */

namespace SMA\Core\Notifications;

final class NotificationRecordLedger {

    /**
     * @var array<int, NotificationRecord> Sequence => record (append order).
     */
    private $records = [];

    /**
     * @var int Highest sequence written so far.
     */
    private $lastSequence = 0;

    /**
     * ENGINE-only append at the next monotonic sequence.
     *
     * @internal Sole writer: the NotificationEngine.
     * @param NotificationRecord $record
     * @return NotificationRecord
     */
    public function append( NotificationRecord $record ) {
        $expected = $this->lastSequence + 1;
        if ( $record->sequence() !== $expected ) {
            throw new \InvalidArgumentException( 'notification record append must use the next monotonic sequence' );
        }
        $this->records[ $record->sequence() ] = $record;
        $this->lastSequence = $record->sequence();

        return $record;
    }

    /**
     * @return NotificationRecord[] In ascending sequence order.
     */
    public function all() {
        return $this->records;
    }

    /**
     * @param string $eventName
     * @return NotificationRecord[]
     */
    public function recordsForEvent( $eventName ) {
        $out = [];
        foreach ( $this->records as $record ) {
            if ( $record->eventName() === (string) $eventName ) {
                $out[] = $record;
            }
        }

        return $out;
    }

    /**
     * @param int $sequence
     * @return NotificationRecord|null
     */
    public function at( $sequence ) {
        return isset( $this->records[ $sequence ] ) ? $this->records[ $sequence ] : null;
    }

    /**
     * @return int
     */
    public function count() {
        return count( $this->records );
    }

    /**
     * @return int
     */
    public function lastSequence() {
        return $this->lastSequence;
    }
}
