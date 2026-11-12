<?php
/**
 * Minimal Core-compatible logging (Phase 4.1).
 *
 * Only what the kernel needs today: levelled structured records kept
 * in-memory for tests/reporting, mirrored to PHP's error_log() ONLY while
 * WP_DEBUG is enabled so production stays quiet by default. No external
 * dependency, no daemon, no rotation — that belongs to a later phase.
 *
 * Security rules (P4.1 spec): never log credentials, nonces, personal data
 * or payment secrets. As a defence-in-depth tripwire every message passes
 * through Logger::scrub(), which redacts 32+ character hex-like tokens
 * (hashes/hex secrets) before storing or emitting anything. Kernel messages
 * themselves only ever carry service ids, boot stages and exception class
 * names — raw exception payloads are never expanded into the log.
 *
 * @package SMA\Core\Logging
 */

namespace SMA\Core\Logging;

final class Logger {

    const DEBUG   = 'debug';
    const INFO    = 'info';
    const WARNING = 'warning';
    const ERROR   = 'error';

    /**
     * Channel name for the Core kernel.
     */
    const CHANNEL_KERNEL = 'core.kernel';

    /**
     * @var string
     */
    private $channel;

    /**
     * In-memory records: ['channel','level','message','context','at'].
     *
     * @var array<int, array<string, mixed>>
     */
    private $records = [];

    /**
     * @param string $channel Stable dot-separated channel id.
     */
    public function __construct( $channel = 'core' ) {
        $this->channel = (string) $channel;
    }

    /**
     * Record one entry (and mirror to error_log under WP_DEBUG only).
     *
     * @param string                  $level   One of the level constants.
     * @param string                  $message Human-readable message.
     * @param array<string, mixed>    $context Optional structured context
     *                                         (values must already be
     *                                         scrub-safe by the caller).
     * @return void
     */
    public function log( $level, $message, array $context = [] ) {
        $message = self::scrub( (string) $message );

        $this->records[] = [
            'channel' => $this->channel,
            'level'   => (string) $level,
            'message' => $message,
            'context' => $context,
            'at'      => microtime( true ),
        ];

        if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
            // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- intentional debug-only mirror
            error_log( sprintf( '[sma:%s] %s: %s', $this->channel, $level, $message ) );
        }
    }

    public function debug( $message, array $context = [] ) {
        $this->log( self::DEBUG, $message, $context );
    }

    public function info( $message, array $context = [] ) {
        $this->log( self::INFO, $message, $context );
    }

    public function warning( $message, array $context = [] ) {
        $this->log( self::WARNING, $message, $context );
    }

    public function error( $message, array $context = [] ) {
        $this->log( self::ERROR, $message, $context );
    }

    /**
     * All recorded entries (in order).
     *
     * @return array<int, array<string, mixed>>
     */
    public function records() {
        return $this->records;
    }

    /**
     * Defends against accidentally logging hash-like secrets: any 32+ char
     * run of hex characters becomes '[redacted]'.
     *
     * @param string $message Raw message.
     * @return string
     */
    public static function scrub( $message ) {
        return preg_replace( '/[0-9a-fA-F]{32,}/', '[redacted]', (string) $message );
    }
}
