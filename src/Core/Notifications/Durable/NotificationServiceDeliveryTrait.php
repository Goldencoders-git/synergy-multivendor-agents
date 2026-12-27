<?php
/**
 * Notification delivery and queue processing (P9-DLV-01…07; ER-06/ER-07).
 *
 * Each delivery is processed independently: one channel failure never blocks
 * another recipient, channel or notification. Retries are bounded, terminal
 * failures are explicit, and every state transition is audited.
 *
 * @package SMA\Core\Notifications\Durable
 */

namespace SMA\Core\Notifications\Durable;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

trait NotificationServiceDeliveryTrait {

	/**
	 * Queue job processor. Supports durable delivery and retention jobs.
	 *
	 * @param array<string, mixed> $job
	 * @return array{ok: bool, retry: bool, error: string}
	 */
	public function processJob( array $job ) {
		$type = isset( $job['job_type'] ) ? (string) $job['job_type'] : '';
		$payload = isset( $job['payload_json'] ) && is_array( $job['payload_json'] ) ? $job['payload_json'] : [];

		if ( 'delivery' === $type ) {
			$deliveryId = (int) ( $payload['delivery_id'] ?? 0 );
			if ( $deliveryId < 1 ) {
				return [ 'ok' => false, 'retry' => false, 'error' => 'missing_delivery_id' ];
			}

			return $this->deliverOne( $deliveryId );
		}
		if ( 'bulk' === $type && null !== $this->bulkProcessor ) {
			$campaignId = (int) ( $payload['campaign_id'] ?? 0 );
			if ( $campaignId < 1 ) {
				return [ 'ok' => false, 'retry' => false, 'error' => 'missing_campaign_id' ];
			}
			$result = (array) call_user_func( $this->bulkProcessor, $campaignId );

			return [
				'ok'    => ! empty( $result['ok'] ),
				'retry' => ! empty( $result['retry'] ),
				'error' => (string) ( $result['error'] ?? '' ),
			];
		}

		return [ 'ok' => false, 'retry' => false, 'error' => 'unknown_job_type' ];
	}

	/**
	 * Deliver exactly one persisted delivery row.
	 *
	 * @param int $deliveryId
	 * @return array{ok: bool, retry: bool, error: string}
	 */
	public function deliverOne( $deliveryId ) {
		$delivery = $this->store->delivery( (int) $deliveryId );
		if ( null === $delivery ) {
			return [ 'ok' => false, 'retry' => false, 'error' => 'delivery_missing' ];
		}
		if ( in_array( (string) $delivery['status'], [ 'delivered', 'failed', 'skipped' ], true ) ) {
			return [ 'ok' => true, 'retry' => false, 'error' => '' ];
		}

		$notification = $this->store->notification( (int) $delivery['notification_id'] );
		$recipient    = $this->store->recipientById( (int) $delivery['recipient_id'] );
		if ( null === $notification || null === $recipient ) {
			$this->failDelivery( $delivery, 'notification_or_recipient_missing' );

			return [ 'ok' => false, 'retry' => false, 'error' => 'notification_or_recipient_missing' ];
		}
		if ( (int) $notification['principal_id'] !== (int) $delivery['principal_id'] ) {
			$this->failDelivery( $delivery, 'principal_scope_mismatch' );

			return [ 'ok' => false, 'retry' => false, 'error' => 'principal_scope_mismatch' ];
		}

		$channelKey = (string) $delivery['channel'];
		$channel    = $this->channels->channel( $channelKey );
		if ( null === $channel ) {
			$this->failDelivery( $delivery, 'channel_unavailable' );

			return [ 'ok' => false, 'retry' => false, 'error' => 'channel_unavailable' ];
		}

		$userId = (int) $recipient['user_id'];
		$locale = $this->localeFor( $userId );
		$title  = 'fa' === $locale ? (string) $notification['title_fa'] : (string) $notification['title_en'];
		$body   = 'fa' === $locale ? (string) $notification['body_fa'] : (string) $notification['body_en'];
		if ( '' === $title ) {
			$title = (string) $notification['title_en'];
		}
		if ( '' === $body ) {
			$body = (string) $notification['body_en'];
		}

		$request = [
			'notification_id' => (int) $notification['id'],
			'recipient_id'    => (int) $recipient['id'],
			'principal_id'    => (int) $delivery['principal_id'],
			'user_id'         => $userId,
			'to'              => NotificationDefaults::CHANNEL_EMAIL === $channelKey ? $this->userEmail( $userId ) : '',
			'subject'         => $title,
			'title'           => $title,
			'body'            => $body,
			'locale'          => $locale,
			'category_key'    => (string) $notification['category_key'],
			'importance_key'  => (string) $notification['importance_key'],
			'action_url'      => '',
			'headers'         => [],
		];

		$attempt = (int) $delivery['attempt_count'] + 1;
		try {
			$result = (array) $channel->deliver( $request );
		} catch ( \Throwable $error ) {
			$result = [
				'ok'            => false,
				'status'        => 'failed',
				'error_code'    => 'channel_exception',
				'error_message' => 'Channel delivery failed.',
			];
		}

		$ok        = ! empty( $result['ok'] );
		$now       = $this->now();
		$max       = max( 1, (int) ( $delivery['max_attempts'] ?? $this->maxAttempts() ) );
		$terminal  = ! $ok && $attempt >= $max;
		$newStatus = $ok ? 'delivered' : ( $terminal ? 'failed' : 'pending' );

		$this->store->addDeliveryAttempt(
			[
				'delivery_id'   => (int) $delivery['id'],
				'attempt_no'    => $attempt,
				'status'        => $ok ? 'delivered' : 'failed',
				'error_code'    => $ok ? '' : substr( (string) ( $result['error_code'] ?? 'delivery_failed' ), 0, 64 ),
				'error_message' => $ok ? '' : substr( (string) ( $result['error_message'] ?? 'Delivery failed.' ), 0, 255 ),
				'provider_ref'  => substr( (string) ( $result['provider_ref'] ?? '' ), 0, 191 ),
				'attempted_at'  => $now,
			]
		);

		$this->store->updateDelivery(
			(int) $delivery['id'],
			[
				'status'             => $newStatus,
				'attempt_count'      => $attempt,
				'next_attempt_at'    => $terminal ? null : ( $ok ? null : gmdate( 'Y-m-d H:i:s', time() + ( 60 * $attempt ) ) ),
				'delivered_at'       => $ok ? $now : null,
				'read_state'         => $ok && NotificationDefaults::CHANNEL_EMAIL === $channelKey ? 'delivered' : (string) $delivery['read_state'],
				'last_error_code'    => $ok ? '' : substr( (string) ( $result['error_code'] ?? 'delivery_failed' ), 0, 64 ),
				'last_error_message' => $ok ? '' : substr( (string) ( $result['error_message'] ?? 'Delivery failed.' ), 0, 255 ),
				'updated_at'         => $now,
			]
		);

		$this->audit->append(
			$this->store,
			$ok ? 'delivery.succeeded' : ( $terminal ? 'delivery.terminal' : 'delivery.failed' ),
			[
				'channel' => $channelKey,
				'attempt' => $attempt,
				'error'   => $ok ? '' : (string) ( $result['error_code'] ?? 'delivery_failed' ),
			],
			(int) $delivery['principal_id'],
			(int) $delivery['notification_id'],
			$userId
		);

		$this->store->incrementRollup(
			[
				'principal_id'    => (int) $delivery['principal_id'],
				'day_key'         => substr( $now, 0, 10 ),
				'category_key'    => (string) $notification['category_key'],
				'importance_key'  => (string) $notification['importance_key'],
				'impact_key'      => (string) $notification['impact_key'],
				'channel'         => $channelKey,
				'delivered_count' => $ok ? 1 : 0,
				'failed_count'    => $ok ? 0 : 1,
			]
		);

		if ( $ok ) {
			return [ 'ok' => true, 'retry' => false, 'error' => '' ];
		}

		return [
			'ok'    => false,
			'retry' => ! $terminal,
			'error' => (string) ( $result['error_code'] ?? 'delivery_failed' ),
		];
	}

	/**
	 * Administrative retry: resets a terminal (or pending) delivery and
	 * enqueues it again. No new delivery row is created.
	 *
	 * @param int $deliveryId
	 * @return bool
	 */
	public function retryDelivery( $deliveryId ) {
		$delivery = $this->store->delivery( (int) $deliveryId );
		if ( null === $delivery ) {
			return false;
		}
		if ( 'delivered' === (string) $delivery['status'] ) {
			return false;
		}
		$this->store->updateDelivery(
			(int) $delivery['id'],
			[
				'status'          => 'pending',
				'next_attempt_at' => null,
				'last_error_code' => '',
				'last_error_message' => '',
				'updated_at'      => $this->now(),
			]
		);
		$this->queue->enqueueDelivery(
			(int) $delivery['notification_id'],
			(int) $delivery['id'],
			(int) $delivery['principal_id'],
			0
		);
		$this->audit->append(
			$this->store,
			'delivery.retried',
			[ 'channel' => (string) $delivery['channel'] ],
			(int) $delivery['principal_id'],
			(int) $delivery['notification_id'],
			0
		);

		return true;
	}

	/**
	 * Retention run: archive or delete expired notifications exactly once.
	 *
	 * @param int $limit
	 * @return array{archived: int, deleted: int}
	 */
	public function retentionRun( $limit = 200 ) {
		$now     = $this->now();
		$expired = $this->store->expiredNotifications( $now, (int) $limit );
		$stats   = [ 'archived' => 0, 'deleted' => 0 ];
		foreach ( $expired as $row ) {
			$id = (int) $row['id'];
			if ( 'archive' === (string) $row['retention_action'] ) {
				$this->store->updateNotification(
					$id,
					[
						'status'      => NotificationDefaults::STATUS_ARCHIVED,
						'archived_at' => $now,
						'updated_at'  => $now,
					]
				);
				$stats['archived']++;
				$this->audit->append(
					$this->store,
					'retention.archived',
					[ 'band' => (string) $row['retention_band'] ],
					(int) $row['principal_id'],
					$id,
					0
				);
				continue;
			}
			if ( 'delete' === (string) $row['retention_action'] ) {
				$this->audit->append(
					$this->store,
					'retention.deleted',
					[ 'band' => (string) $row['retention_band'] ],
					(int) $row['principal_id'],
					$id,
					0
				);
				if ( $this->store->purgeNotification( $id ) ) {
					$stats['deleted']++;
				}
			}
		}

		return $stats;
	}

	/**
	 * Recovery of expired queue leases plus idempotent resumption.
	 *
	 * @return int
	 */
	public function recover() {
		return $this->queue->recover( $this->now() );
	}

	/**
	 * Verify the audit hash chain and record the verification result.
	 *
	 * @return array{ok: bool, checked: int, broken_at: int|null, reason: string}
	 */
	public function verifyAudit() {
		$result = $this->audit->verify( $this->store );
		$this->audit->append(
			$this->store,
			'audit.verified',
			[
				'ok'        => ! empty( $result['ok'] ),
				'checked'   => (int) $result['checked'],
				'broken_at' => $result['broken_at'],
				'reason'    => (string) $result['reason'],
			],
			null,
			null,
			0
		);

		return $result;
	}

	/**
	 * @param array<string, mixed> $delivery
	 * @param string               $code
	 * @return void
	 */
	private function failDelivery( array $delivery, $code ) {
		$this->store->updateDelivery(
			(int) $delivery['id'],
			[
				'status'             => 'failed',
				'last_error_code'    => substr( (string) $code, 0, 64 ),
				'last_error_message' => 'Delivery could not be processed.',
				'updated_at'         => $this->now(),
			]
		);
		$this->audit->append(
			$this->store,
			'delivery.terminal',
			[ 'channel' => (string) $delivery['channel'], 'error' => (string) $code ],
			(int) $delivery['principal_id'],
			(int) $delivery['notification_id'],
			0
		);
	}
}
