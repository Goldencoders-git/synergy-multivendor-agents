<?php
/**
 * Provider-neutral durable queue (ER-06).
 *
 * The DB-backed queue + WP-Cron/CLI worker is the baseline. An Action
 * Scheduler adapter may replace the drain trigger externally without changing
 * the engine; jobs, idempotency keys and recovery stay here.
 *
 * @package SMA\Core\Notifications\Durable
 */

namespace SMA\Core\Notifications\Durable;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class NotificationQueue {

	/** @var NotificationStoreInterface */
	private $store;

	/** @var string */
	private $prefix;

	/**
	 * @param NotificationStoreInterface $store
	 * @param string                     $prefix
	 */
	public function __construct( NotificationStoreInterface $store, $prefix = 'core' ) {
		$this->store  = $store;
		$this->prefix = (string) $prefix;
	}

	/**
	 * @param string $type
	 * @param string $key
	 * @param array<string, mixed> $payload
	 * @param int|null $notificationId
	 * @param int|null $principalId
	 * @param int $delay
	 * @return int
	 */
	public function enqueue( $type, $key, array $payload = [], $notificationId = null, $principalId = null, $delay = 0 ) {
		$available = gmdate( 'Y-m-d H:i:s', time() + max( 0, (int) $delay ) );
		$jobKey    = (string) $key;

		// Re-enqueueing an existing job (an admin retry, a recovery pass) must
		// revive that job. The job_key column is UNIQUE, so inserting again
		// would either raise a duplicate-key error or silently leave the old
		// completed/failed job in place and the delivery stuck pending.
		$existing = $this->store->jobByKey( $jobKey );
		if ( is_array( $existing ) && (int) ( $existing['id'] ?? 0 ) > 0 ) {
			if ( 'processing' === (string) ( $existing['status'] ?? '' ) ) {
				return (int) $existing['id'];
			}
			$this->store->updateJob(
				(int) $existing['id'],
				[
					'job_type'        => (string) $type,
					'notification_id' => null !== $notificationId ? (int) $notificationId : null,
					'principal_id'    => null !== $principalId ? (int) $principalId : null,
					'payload_json'    => $payload,
					'status'          => 'pending',
					'attempts'        => 0,
					'available_at'    => $available,
					'last_error'      => '',
					'updated_at'      => gmdate( 'Y-m-d H:i:s' ),
				]
			);

			return (int) $existing['id'];
		}

		return $this->store->enqueue(
			[
				'job_key'         => (string) $key,
				'job_type'        => (string) $type,
				'notification_id' => null !== $notificationId ? (int) $notificationId : null,
				'principal_id'    => null !== $principalId ? (int) $principalId : null,
				'payload_json'    => $payload,
				'status'          => 'pending',
				'attempts'        => 0,
				'available_at'    => $available,
				'created_at'      => gmdate( 'Y-m-d H:i:s' ),
				'updated_at'      => gmdate( 'Y-m-d H:i:s' ),
			]
		);
	}

	/**
	 * @param int $notificationId
	 * @param int $deliveryId
	 * @param int $principalId
	 * @param int $delay
	 * @return int
	 */
	public function enqueueDelivery( $notificationId, $deliveryId, $principalId, $delay = 0 ) {
		return $this->enqueue(
			'delivery',
			'delivery:' . (int) $deliveryId,
			[ 'delivery_id' => (int) $deliveryId, 'notification_id' => (int) $notificationId ],
			(int) $notificationId,
			(int) $principalId,
			(int) $delay
		);
	}

	/**
	 * Drain eligible jobs through the processor. One job failure never stops
	 * the batch.
	 *
	 * @param NotificationJobProcessorInterface $processor
	 * @param int                               $limit
	 * @param string|null                       $now
	 * @return array{processed: int, succeeded: int, retried: int, failed: int}
	 */
	public function drain( NotificationJobProcessorInterface $processor, $limit = 20, $now = null ) {
		$now   = null !== $now ? (string) $now : gmdate( 'Y-m-d H:i:s' );
		$jobs  = $this->store->claimJobs( (int) $limit, $now );
		$stats = [ 'processed' => 0, 'succeeded' => 0, 'retried' => 0, 'failed' => 0 ];
		foreach ( $jobs as $job ) {
			$stats['processed']++;
			$attempts = (int) ( $job['attempts'] ?? 0 ) + 1;
			try {
				$result = $processor->processJob( $job );
			} catch ( \Throwable $error ) {
				$result = [ 'ok' => false, 'retry' => true, 'error' => 'processor_exception' ];
			}

			if ( ! empty( $result['ok'] ) ) {
				$stats['succeeded']++;
				$this->store->updateJob(
					(int) $job['id'],
					[
						'status'      => 'completed',
						'attempts'    => $attempts,
						'locked_until'=> null,
						'last_error'  => '',
						'updated_at'  => $now,
					]
				);
				continue;
			}

			$retryable = ! empty( $result['retry'] ) && $attempts < 5;
			$status    = $retryable ? 'pending' : 'failed';
			$available = $retryable
				? gmdate( 'Y-m-d H:i:s', strtotime( $now . ' UTC' ) + ( 60 * $attempts ) )
				: $now;
			if ( $retryable ) {
				$stats['retried']++;
			} else {
				$stats['failed']++;
			}
			$this->store->updateJob(
				(int) $job['id'],
				[
					'status'       => $status,
					'attempts'     => $attempts,
					'available_at' => $available,
					'locked_until' => null,
					'last_error'   => substr( (string) ( $result['error'] ?? 'job_failed' ), 0, 255 ),
					'updated_at'   => $now,
				]
			);
		}

		return $stats;
	}

	/**
	 * Recovery: reclaim expired leases and resume idempotently.
	 *
	 * @param string|null $now
	 * @return int Number of jobs reclaimed.
	 */
	public function recover( $now = null ) {
		$now = null !== $now ? (string) $now : gmdate( 'Y-m-d H:i:s' );
		$db  = null;
		if ( method_exists( $this->store, 'reclaimExpiredJobs' ) ) {
			return (int) $this->store->reclaimExpiredJobs( $now );
		}
		unset( $db );

		return 0;
	}
}
