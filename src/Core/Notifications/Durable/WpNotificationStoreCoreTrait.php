<?php
/**
 * Durable notification store: notification and recipient persistence.
 *
 * Every read path requires a Principal scope; there is no unscoped query.
 *
 * @package SMA\Core\Notifications\Durable
 */

namespace SMA\Core\Notifications\Durable;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

trait WpNotificationStoreCoreTrait {

	public function createNotification( array $row ) {
		$row['created_at'] = $row['created_at'] ?? $this->now();
		$row['updated_at'] = $row['updated_at'] ?? $row['created_at'];
		$row['status']     = $row['status'] ?? NotificationDefaults::STATUS_ACTIVE;

		return $this->insertRow( 'notifications', $row );
	}

	public function updateNotification( $id, array $fields ) {
		return $this->updateRow( 'notifications', (int) $id, $fields );
	}

	public function notification( $id ) {
		return $this->getRow( 'notifications', (int) $id );
	}

	public function notificationByEventKey( $eventKey ) {
		$rows = $this->queryRows(
			'SELECT * FROM `' . $this->table( 'notifications' ) . '` WHERE event_key = %s LIMIT 1',
			[ (string) $eventKey ]
		);

		return empty( $rows ) ? null : $this->decodeRow( 'notifications', $rows[0] );
	}

	public function notifications( array $filters ) {
		if ( ! isset( $filters['principal_id'] ) || (int) $filters['principal_id'] < 1 ) {
			return []; // Isolation: no unscoped list, ever.
		}
		list( $where, $args ) = $this->notificationWhere( $filters );
		$page    = max( 1, (int) ( $filters['page'] ?? 1 ) );
		$perPage = max( 1, min( 200, (int) ( $filters['per_page'] ?? 50 ) ) );
		$offset  = ( $page - 1 ) * $perPage;

		$sql = 'SELECT * FROM `' . $this->table( 'notifications' ) . '` WHERE ' . $where
			. ' ORDER BY id DESC LIMIT %d OFFSET %d';
		$args[] = $perPage;
		$args[] = $offset;

		return $this->decodeRows( 'notifications', $this->queryRows( $sql, $args ) );
	}

	public function countNotifications( array $filters ) {
		if ( ! isset( $filters['principal_id'] ) || (int) $filters['principal_id'] < 1 ) {
			return 0;
		}
		list( $where, $args ) = $this->notificationWhere( $filters );
		$value = $this->queryVar( 'SELECT COUNT(*) FROM `' . $this->table( 'notifications' ) . '` WHERE ' . $where, $args );

		return (int) $value;
	}

	/**
	 * @param array<string, mixed> $filters
	 * @return array{0: string, 1: mixed[]}
	 */
	private function notificationWhere( array $filters ) {
		$where = [ 'principal_id = %d' ];
		$args  = [ (int) $filters['principal_id'] ];

		if ( ! empty( $filters['status'] ) ) {
			$statuses = is_array( $filters['status'] ) ? $filters['status'] : [ $filters['status'] ];
			$statuses = array_values( array_filter( array_map( 'strval', $statuses ) ) );
			if ( ! empty( $statuses ) ) {
				$where[] = 'status IN (' . implode( ',', array_fill( 0, count( $statuses ), '%s' ) ) . ')';
				foreach ( $statuses as $status ) {
					$args[] = $status;
				}
			}
		} elseif ( empty( $filters['include_deleted'] ) ) {
			$where[] = 'status <> %s';
			$args[]  = NotificationDefaults::STATUS_DELETED;
		}

		foreach ( [ 'category_key', 'importance_key', 'impact_key', 'retention_policy_key', 'source_module', 'event_name' ] as $field ) {
			if ( ! empty( $filters[ $field ] ) ) {
				$where[] = $field . ' = %s';
				$args[]  = (string) $filters[ $field ];
			}
		}
		if ( ! empty( $filters['exclude_categories'] ) && is_array( $filters['exclude_categories'] ) ) {
			$excluded = array_values( array_filter( array_map( 'strval', $filters['exclude_categories'] ) ) );
			if ( ! empty( $excluded ) ) {
				$where[] = 'category_key NOT IN (' . implode( ',', array_fill( 0, count( $excluded ), '%s' ) ) . ')';
				foreach ( $excluded as $category ) {
					$args[] = $category;
				}
			}
		}
		if ( ! empty( $filters['date_from'] ) ) {
			$where[] = 'created_at >= %s';
			$args[]  = (string) $filters['date_from'];
		}
		if ( ! empty( $filters['date_to'] ) ) {
			$where[] = 'created_at <= %s';
			$args[]  = (string) $filters['date_to'];
		}
		if ( ! empty( $filters['search'] ) ) {
			$db     = $this->db();
			$needle = '%' . ( $db && method_exists( $db, 'esc_like' ) ? $db->esc_like( (string) $filters['search'] ) : addcslashes( (string) $filters['search'], '_%\\' ) ) . '%';
			$where[] = '(title_en LIKE %s OR body_en LIKE %s OR title_fa LIKE %s OR body_fa LIKE %s OR event_name LIKE %s OR event_id LIKE %s)';
			for ( $i = 0; $i < 6; $i++ ) {
				$args[] = $needle;
			}
		}
		if ( ! empty( $filters['recipient_user_id'] ) ) {
			$where[] = 'EXISTS (SELECT 1 FROM `' . $this->table( 'recipients' ) . '` r WHERE r.notification_id = ' . $this->table( 'notifications' ) . '.id AND r.user_id = %d)';
			$args[]  = (int) $filters['recipient_user_id'];
		}
		if ( ! empty( $filters['audience'] ) ) {
			$where[] = 'EXISTS (SELECT 1 FROM `' . $this->table( 'recipients' ) . '` r WHERE r.notification_id = ' . $this->table( 'notifications' ) . '.id AND r.audience = %s)';
			$args[]  = (string) $filters['audience'];
		}
		if ( ! empty( $filters['bulk_campaign_id'] ) ) {
			$where[] = 'bulk_campaign_id = %d';
			$args[]  = (int) $filters['bulk_campaign_id'];
		}

		return [ implode( ' AND ', $where ), $args ];
	}

	public function expiredNotifications( $now, $limit = 100 ) {
		$limit = max( 1, min( 500, (int) $limit ) );
		$rows  = $this->queryRows(
			'SELECT * FROM `' . $this->table( 'notifications' ) . '` WHERE status = %s AND retention_permanent = 0 AND expires_at IS NOT NULL AND expires_at <= %s ORDER BY expires_at ASC LIMIT %d',
			[ NotificationDefaults::STATUS_ACTIVE, (string) $now, $limit ]
		);

		return $this->decodeRows( 'notifications', $rows );
	}

	public function purgeNotification( $id ) {
		$id = (int) $id;
		$db = $this->db();
		if ( $id < 1 || ! $db || ! method_exists( $db, 'delete' ) ) {
			return false;
		}
		$deliveryIds = [];
		foreach ( $this->queryRows( 'SELECT id FROM `' . $this->table( 'deliveries' ) . '` WHERE notification_id = %d', [ $id ] ) as $row ) {
			$deliveryIds[] = (int) $row['id'];
		}
		foreach ( $deliveryIds as $deliveryId ) {
			$db->delete( $this->table( 'delivery_attempts' ), [ 'delivery_id' => $deliveryId ] );
		}
		$db->delete( $this->table( 'deliveries' ), [ 'notification_id' => $id ] );
		$db->delete( $this->table( 'recipients' ), [ 'notification_id' => $id ] );
		$db->delete( $this->table( 'actions' ), [ 'notification_id' => $id ] );
		$db->delete( $this->table( 'action_executions' ), [ 'notification_id' => $id ] );
		$db->delete( $this->table( 'queue' ), [ 'notification_id' => $id ] );
		$result = $db->delete( $this->table( 'notifications' ), [ 'id' => $id ] );

		return false !== $result;
	}

	public function addRecipient( array $row ) {
		$row['created_at'] = $row['created_at'] ?? $this->now();
		$row['updated_at'] = $row['updated_at'] ?? $row['created_at'];
		$row['read_at']    = $row['read_at'] ?? null;
		$row['in_app_read_at'] = $row['in_app_read_at'] ?? null;
		$row['email_read_state'] = $row['email_read_state'] ?? 'unknown';
		$id = $this->insertRow( 'recipients', $row );
		if ( $id > 0 ) {
			return $id;
		}
		$existing = $this->queryVar(
			'SELECT id FROM `' . $this->table( 'recipients' ) . '` WHERE notification_id = %d AND principal_id = %d AND user_id = %d LIMIT 1',
			[ (int) $row['notification_id'], (int) $row['principal_id'], (int) $row['user_id'] ]
		);

		return (int) $existing;
	}

	public function recipients( $notificationId ) {
		$rows = $this->queryRows(
			'SELECT * FROM `' . $this->table( 'recipients' ) . '` WHERE notification_id = %d ORDER BY id ASC',
			[ (int) $notificationId ]
		);

		return $this->decodeRows( 'recipients', $rows );
	}

	public function recipient( $notificationId, $userId, $principalId = null ) {
		$sql  = 'SELECT * FROM `' . $this->table( 'recipients' ) . '` WHERE notification_id = %d AND user_id = %d';
		$args = [ (int) $notificationId, (int) $userId ];
		if ( null !== $principalId ) {
			$sql   .= ' AND principal_id = %d';
			$args[] = (int) $principalId;
		}
		$rows = $this->queryRows( $sql . ' LIMIT 1', $args );

		return empty( $rows ) ? null : $this->decodeRow( 'recipients', $rows[0] );
	}

	public function recipientById( $id ) {
		return $this->getRow( 'recipients', (int) $id );
	}

	public function updateRecipient( $id, array $fields ) {
		return $this->updateRow( 'recipients', (int) $id, $fields );
	}

	public function recipientNotifications( $userId, $principalId, array $audiences, array $filters = [] ) {
		$userId      = (int) $userId;
		$principalId = (int) $principalId;
		$audiences   = array_values( array_filter( array_map( 'strval', $audiences ) ) );
		if ( $userId < 1 || $principalId < 1 || empty( $audiences ) ) {
			return [];
		}
		$placeholders = implode( ',', array_fill( 0, count( $audiences ), '%s' ) );
		$sql  = 'SELECT r.* FROM `' . $this->table( 'recipients' ) . '` r INNER JOIN `' . $this->table( 'notifications' ) . '` n ON n.id = r.notification_id'
			. ' WHERE r.user_id = %d AND r.principal_id = %d AND r.audience IN (' . $placeholders . ') AND n.status <> %s';
		$args = array_merge( [ $userId, $principalId ], $audiences, [ NotificationDefaults::STATUS_DELETED ] );

		if ( ! empty( $filters['unread_only'] ) ) {
			$sql   .= ' AND r.read_at IS NULL';
		}
		if ( ! empty( $filters['category_key'] ) ) {
			$sql   .= ' AND n.category_key = %s';
			$args[] = (string) $filters['category_key'];
		}
		if ( ! empty( $filters['importance_key'] ) ) {
			$sql   .= ' AND n.importance_key = %s';
			$args[] = (string) $filters['importance_key'];
		}
		if ( ! empty( $filters['impact_key'] ) ) {
			$sql   .= ' AND n.impact_key = %s';
			$args[] = (string) $filters['impact_key'];
		}
		if ( ! empty( $filters['search'] ) ) {
			$db     = $this->db();
			$needle = '%' . ( $db && method_exists( $db, 'esc_like' ) ? $db->esc_like( (string) $filters['search'] ) : addcslashes( (string) $filters['search'], '_%\\' ) ) . '%';
			$sql   .= ' AND (n.title_en LIKE %s OR n.body_en LIKE %s OR n.title_fa LIKE %s OR n.body_fa LIKE %s)';
			for ( $i = 0; $i < 4; $i++ ) {
				$args[] = $needle;
			}
		}
		$sql .= ' ORDER BY n.id DESC';

		$page    = max( 1, (int) ( $filters['page'] ?? 1 ) );
		$perPage = max( 1, min( 200, (int) ( $filters['per_page'] ?? 50 ) ) );
		$sql    .= ' LIMIT %d OFFSET %d';
		$args[]  = $perPage;
		$args[]  = ( $page - 1 ) * $perPage;

		$out = [];
		foreach ( $this->queryRows( $sql, $args ) as $recipient ) {
			$recipient    = $this->decodeRow( 'recipients', $recipient );
			$notification = $this->notification( (int) $recipient['notification_id'] );
			if ( null !== $notification ) {
				$out[] = [ 'notification' => $notification, 'recipient' => $recipient ];
			}
		}

		return $out;
	}

	public function unreadCount( $userId, $principalId, array $audiences ) {
		$userId      = (int) $userId;
		$principalId = (int) $principalId;
		$audiences   = array_values( array_filter( array_map( 'strval', $audiences ) ) );
		if ( $userId < 1 || $principalId < 1 || empty( $audiences ) ) {
			return 0;
		}
		$placeholders = implode( ',', array_fill( 0, count( $audiences ), '%s' ) );
		$args = array_merge( [ $userId, $principalId ], $audiences, [ NotificationDefaults::STATUS_DELETED ] );
		$value = $this->queryVar(
			'SELECT COUNT(*) FROM `' . $this->table( 'recipients' ) . '` r INNER JOIN `' . $this->table( 'notifications' ) . '` n ON n.id = r.notification_id'
			. ' WHERE r.user_id = %d AND r.principal_id = %d AND r.audience IN (' . $placeholders . ') AND n.status <> %s AND r.read_at IS NULL',
			$args
		);

		return (int) $value;
	}
}
