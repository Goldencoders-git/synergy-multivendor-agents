<?php
/**
 * Durable notification store: deliveries, attempts, queue and actions.
 *
 * @package SMA\Core\Notifications\Durable
 */

namespace SMA\Core\Notifications\Durable;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

trait WpNotificationStoreDeliveryTrait {

	public function addDelivery( array $row ) {
		$row['created_at'] = $row['created_at'] ?? $this->now();
		$row['updated_at'] = $row['updated_at'] ?? $row['created_at'];
		foreach ( [ 'provider_key', 'status', 'attempt_count', 'max_attempts', 'next_attempt_at', 'delivered_at', 'read_state', 'last_error_code', 'last_error_message' ] as $key ) {
			if ( ! array_key_exists( $key, $row ) ) {
				if ( 'status' === $key ) {
					$row[ $key ] = 'pending';
				} elseif ( 'read_state' === $key ) {
					$row[ $key ] = 'unknown';
				} elseif ( in_array( $key, [ 'attempt_count', 'max_attempts' ], true ) ) {
					$row[ $key ] = 0;
				} else {
					$row[ $key ] = null;
				}
			}
		}
		$id = $this->insertRow( 'deliveries', $row );
		if ( $id > 0 ) {
			return $id;
		}
		$existing = $this->queryVar(
			'SELECT id FROM `' . $this->table( 'deliveries' ) . '` WHERE notification_id = %d AND recipient_id = %d AND channel = %s LIMIT 1',
			[ (int) $row['notification_id'], (int) $row['recipient_id'], (string) $row['channel'] ]
		);

		return (int) $existing;
	}

	public function delivery( $id ) {
		return $this->getRow( 'deliveries', (int) $id );
	}

	public function deliveryFor( $notificationId, $recipientId, $channel ) {
		$rows = $this->queryRows(
			'SELECT * FROM `' . $this->table( 'deliveries' ) . '` WHERE notification_id = %d AND recipient_id = %d AND channel = %s LIMIT 1',
			[ (int) $notificationId, (int) $recipientId, (string) $channel ]
		);

		return empty( $rows ) ? null : $this->decodeRow( 'deliveries', $rows[0] );
	}

	public function deliveries( $notificationId ) {
		$rows = $this->queryRows(
			'SELECT * FROM `' . $this->table( 'deliveries' ) . '` WHERE notification_id = %d ORDER BY id ASC',
			[ (int) $notificationId ]
		);

		return $this->decodeRows( 'deliveries', $rows );
	}

	public function updateDelivery( $id, array $fields ) {
		return $this->updateRow( 'deliveries', (int) $id, $fields );
	}

	public function addDeliveryAttempt( array $row ) {
		$row['attempted_at'] = $row['attempted_at'] ?? $this->now();
		$id = $this->insertRow( 'delivery_attempts', $row );
		if ( $id > 0 ) {
			return $id;
		}
		$existing = $this->queryVar(
			'SELECT id FROM `' . $this->table( 'delivery_attempts' ) . '` WHERE delivery_id = %d AND attempt_no = %d LIMIT 1',
			[ (int) $row['delivery_id'], (int) $row['attempt_no'] ]
		);

		return (int) $existing;
	}

	public function deliveryAttempts( $deliveryId ) {
		$rows = $this->queryRows(
			'SELECT * FROM `' . $this->table( 'delivery_attempts' ) . '` WHERE delivery_id = %d ORDER BY attempt_no ASC',
			[ (int) $deliveryId ]
		);

		return $this->decodeRows( 'delivery_attempts', $rows );
	}

	public function enqueue( array $row ) {
		$row['status']       = $row['status'] ?? 'pending';
		$row['attempts']     = $row['attempts'] ?? 0;
		$row['available_at'] = $row['available_at'] ?? $this->now();
		$row['created_at']   = $row['created_at'] ?? $this->now();
		$row['updated_at']   = $row['updated_at'] ?? $row['created_at'];
		$id = $this->insertRow( 'queue', $row );
		if ( $id > 0 ) {
			return $id;
		}
		$existing = $this->queryVar( 'SELECT id FROM `' . $this->table( 'queue' ) . '` WHERE job_key = %s LIMIT 1', [ (string) $row['job_key'] ] );

		return (int) $existing;
	}

	public function jobByKey( $jobKey ) {
		$rows = $this->queryRows( 'SELECT * FROM `' . $this->table( 'queue' ) . '` WHERE job_key = %s LIMIT 1', [ (string) $jobKey ] );

		return empty( $rows ) ? null : $this->decodeRow( 'queue', $rows[0] );
	}

	public function job( $id ) {
		return $this->getRow( 'queue', (int) $id );
	}

	public function claimJobs( $limit, $now ) {
		$limit = max( 1, min( 100, (int) $limit ) );
		$rows  = $this->queryRows(
			'SELECT id FROM `' . $this->table( 'queue' ) . '` WHERE status = %s AND available_at <= %s ORDER BY available_at ASC, id ASC LIMIT %d',
			[ 'pending', (string) $now, $limit ]
		);
		$db      = $this->db();
		$claimed = [];
		$lock    = gmdate( 'Y-m-d H:i:s', strtotime( (string) $now . ' UTC' ) + 300 );
		foreach ( $rows as $row ) {
			$id = (int) $row['id'];
			if ( ! $db || ! method_exists( $db, 'query' ) ) {
				continue;
			}
			$affected = $db->query(
				$this->prepare(
					'UPDATE `' . $this->table( 'queue' ) . '` SET status = %s, locked_until = %s, updated_at = %s WHERE id = %d AND status = %s',
					[ 'processing', $lock, (string) $now, $id, 'pending' ]
				)
			);
			if ( false === $affected || (int) $affected < 1 ) {
				continue;
			}
			$job = $this->job( $id );
			if ( null !== $job ) {
				$claimed[] = $job;
			}
		}

		return $claimed;
	}

	public function updateJob( $id, array $fields ) {
		return $this->updateRow( 'queue', (int) $id, $fields );
	}

	public function reclaimExpiredJobs( $now ) {
		$db = $this->db();
		if ( ! $db || ! method_exists( $db, 'query' ) ) {
			return 0;
		}
		$affected = $db->query(
			$this->prepare(
				'UPDATE `' . $this->table( 'queue' ) . '` SET status = %s, locked_until = NULL, updated_at = %s WHERE status = %s AND locked_until IS NOT NULL AND locked_until < %s',
				[ 'pending', (string) $now, 'processing', (string) $now ]
			)
		);

		return false === $affected ? 0 : (int) $affected;
	}

	public function addAction( array $row ) {
		$row['created_at'] = $row['created_at'] ?? $this->now();
		$id = $this->insertRow( 'actions', $row );
		if ( $id > 0 ) {
			return $id;
		}
		$existing = $this->queryVar(
			'SELECT id FROM `' . $this->table( 'actions' ) . '` WHERE notification_id = %d AND action_key = %s LIMIT 1',
			[ (int) $row['notification_id'], (string) $row['action_key'] ]
		);

		return (int) $existing;
	}

	public function actions( $notificationId ) {
		$rows = $this->queryRows(
			'SELECT * FROM `' . $this->table( 'actions' ) . '` WHERE notification_id = %d ORDER BY id ASC',
			[ (int) $notificationId ]
		);

		return $this->decodeRows( 'actions', $rows );
	}

	public function actionExecution( $idempotencyKey ) {
		$rows = $this->queryRows(
			'SELECT * FROM `' . $this->table( 'action_executions' ) . '` WHERE idempotency_key = %s LIMIT 1',
			[ (string) $idempotencyKey ]
		);

		return empty( $rows ) ? null : $this->decodeRow( 'action_executions', $rows[0] );
	}

	public function addActionExecution( array $row ) {
		$row['executed_at'] = $row['executed_at'] ?? $this->now();
		$id = $this->insertRow( 'action_executions', $row );

		return $id > 0;
	}
}
