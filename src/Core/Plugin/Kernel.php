<?php
/**
 * Core plugin kernel (Phase 4.1).
 *
 * Owns the application bootstrap sequencing extracted from SMA\Plugin:
 *
 *  - Services are registered explicitly (order preserved from the
 *    pre-kernel Plugin::instances()) and booted in registration order.
 *  - Failure isolation: a service whose factory throws is recorded FAILED
 *    and boot CONTINUES — independent services still initialize.
 *  - Dependency blocking: a service whose declared dependencies include a
 *    failed or blocked service is recorded BLOCKED (its factory is never
 *    called) and boot continues.
 *  - Structured reporting: every failure/block produces a record with the
 *    service id, boot stage, status, exception class and a scrubbed message;
 *    failures are additionally logged (in-memory always; error_log only
 *    under WP_DEBUG). Failures are never silently swallowed, and catches are
 *    narrowly scoped to per-service resolution.
 *  - Duplicate-boot prevention: boot() runs exactly once; later calls
 *    return the same immutable BootResult.
 *
 * @package SMA\Core\Plugin
 */

namespace SMA\Core\Plugin;

use SMA\Core\Logging\Logger;
use SMA\Core\Plugin\Exception\ServiceException;

final class Kernel {

    /**
     * @var Container
     */
    private $container;

    /**
     * @var Logger
     */
    private $logger;

    /**
     * Status per service id (mid-boot working state; converted to
     * BootResult once the boot pass finishes).
     *
     * @var array<string, string>
     */
    private $statuses = [];

    /**
     * Structured error records (mid-boot working state).
     *
     * @var array<int, array<string, mixed>>
     */
    private $records = [];

    /**
     * @var BootResult|null
     */
    private $result = null;

    /**
     * @param Container|null $container Optional pre-built container.
     * @param Logger|null    $logger    Optional logger (defaults to a
     *                                  'core.kernel' channel logger).
     */
    public function __construct( Container $container = null, Logger $logger = null ) {
        $this->container = $container ? $container : new Container();
        $this->logger    = $logger ? $logger : new Logger( Logger::CHANNEL_KERNEL );
    }

    /**
     * Register a service. Registration order IS the deliberate boot order.
     *
     * @param string   $id       Unique service id.
     * @param callable $factory  Zero-arg factory returning the service.
     * @param string[] $depends  Ids of services this service depends on.
     * @return void
     * @throws ServiceException Duplicate id, invalid dependency, or
     *                          registration after boot has started.
     */
    public function register( $id, $factory, array $depends = [] ) {
        if ( $this->result !== null || $this->statuses !== [] ) {
            throw new ServiceException(
                sprintf( "Service '%s': registration after boot is not allowed.", $id ),
                (string) $id,
                'register'
            );
        }

        $this->container->bind( $id, $factory, $depends );
    }

    /**
     * Boot every registered service, in registration order, with per-service
     * failure isolation: a failing service never stops independent services,
     * services, and dependents of failed services are blocked, not
     * half-initialized.
     *
     * Idempotent: the first call runs the boot pass; later calls return the
     * same BootResult.
     *
     * @return BootResult
     */
    public function boot() {
        if ( $this->result !== null ) {
            return $this->result;
        }

        foreach ( $this->container->ids() as $id ) {
            $this->bootService( $id );
        }

        $this->result = new BootResult( $this->statuses, $this->records );

        return $this->result;
    }

    /**
     * Boot one service (resolve + status bookkeeping).
     *
     * @param string $id Service id.
     * @return void
     */
    private function bootService( $id ) {
        $unavailable = [];
        foreach ( $this->container->dependencies( $id ) as $dep ) {
            $status = isset( $this->statuses[ $dep ] ) ? $this->statuses[ $dep ] : null;
            if ( $status === BootResult::FAILED_STATUS || $status === BootResult::BLOCKED_STATUS ) {
                $unavailable[] = $dep;
            }
        }

        if ( $unavailable !== [] ) {
            $this->statuses[ $id ] = BootResult::BLOCKED_STATUS;
            $this->record(
                $id,
                'dependency',
                BootResult::BLOCKED_STATUS,
                '',
                sprintf( 'Service blocked: unavailable dependency/unavailable dependencies: %s', implode( ', ', $unavailable ) )
            );
            $this->logger->warning(
                sprintf( "Service '%s' blocked; unavailable dependency: %s", $id, implode( ', ', $unavailable ) )
            );
            return;
        }

        try {
            $this->container->get( $id );
            $this->statuses[ $id ] = BootResult::SUCCESS_STATUS;
        } catch ( \Throwable $e ) {
            $this->statuses[ $id ] = BootResult::FAILED_STATUS;
            $this->record(
                $id,
                'resolve',
                BootResult::FAILED_STATUS,
                get_class( $e ),
                $e->getMessage()
            );
            // Report, never swallow: service identity + stage + exception
            // class + scrubbed message. The raw exception object is NOT
            // expanded into the log (no payloads/secrets).
            $this->logger->error(
                sprintf( "Service '%s' failed to boot [%s]: %s", $id, get_class( $e ), $e->getMessage() ),
                [ 'service' => $id, 'stage' => 'resolve' ]
            );
        }
    }

    /**
     * Append one structured error record.
     *
     * @param string $id        Service id.
     * @param string $stage     'resolve' | 'dependency'.
     * @param string $status    BootResult::FAILED_STATUS | BLOCKED_STATUS.
     * @param string $exception Exception class ('' for blocks).
     * @param string $message   Message (scrubbed before storing).
     * @return void
     */
    private function record( $id, $stage, $status, $exception, $message ) {
        $this->records[] = [
            'service'   => $id,
            'stage'     => $stage,
            'status'    => $status,
            'exception' => (string) $exception,
            'message'   => Logger::scrub( (string) $message ),
            'at'        => microtime( true ),
        ];
    }

    /**
     * The boot result (null before the first boot()).
     *
     * @return BootResult|null
     */
    public function result() {
        return $this->result;
    }

    /**
     * The underlying explicit container.
     *
     * @return Container
     */
    public function container() {
        return $this->container;
    }

    /**
     * The kernel logger (its in-memory records are assertions-friendly).
     *
     * @return Logger
     */
    public function logger() {
        return $this->logger;
    }
}
