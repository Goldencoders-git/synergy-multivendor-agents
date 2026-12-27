<?php
/**
 * Durable notification store: audit chain, bulk campaigns and analytics.
 *
 * @package SMA\Core\Notifications\Durable
 */

namespace SMA\Core\Notifications\Durable;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

trait WpNotificationStoreAuditTrait {

	public function appendAudit( array $row ) {
		$row['created_at'] = $row['created_at'] ?? $this->now();
		$row['prev_hash']  = (string) $this->lastAuditHash();
		$row['record_hash'] = AuditTrail::hashRecord( (string) $row['prev_hash'], $row );
		if ( is_array( $row['detail_json'] ?? null ) ) {
			$row['detail_json'] = $this->encodeJson( $row['detail_json'] );
		}

		return $this->insertRow( 'audit', $row );
	}

	public function lastAuditHash( $principalId = null ) {
		unset( $principalId );
		$value = $this->queryVar( 'SELECT record_hash FROM `' . $this->table( 'audit' ) . '` ORDER BY id DESC LIMIT 1' );

		return null === $value ? '' : (string) $value;
	}

	public function auditRecords( array $filters ) {
		list( $where, $args ) = $this->auditWhere( $filters );
		$page    = max( 1, (int) ( $filters['page'] ?? 1 ) );
		$perPage = max( 1, min( 200, (int) ( $filters['per_page'] ?? 50 ) ) );
		$args[]  = $perPage;
		$args[]  = ( $page - 1 ) * $perPage;
		$sql     = 'SELECT * FROM `' . $this->table( 'audit' ) . '` WHERE ' . $where . ' ORDER BY id DESC LIMIT %d OFFSET %d';

		return $this->decodeRows( 'audit', $this->queryRows( $sql, $args ) );
	}

	public function auditCount( array $filters ) {
		list( $where, $args ) = $this->auditWhere( $filters );
		$value                = $this->queryVar( 'SELECT COUNT(*) FROM `' . $this->table( 'audit' ) . '` WHERE ' . $where, $args );

		return (int) $value;
	}

	/**
	 * @param array<string, mixed> $filters
	 * @return array{0: string, 1: mixed[]}
	 */
	private function auditWhere( array $filters ) {
		$where = [ '1 = 1' ];
		$args  = [];
		if ( isset( $filters['principal_id'] ) && null !== $filters['principal_id'] && '' !== $filters['principal_id'] ) {
			$where[] = 'principal_id = %d';
			$args[]  = (int) $filters['principal_id'];
		}
		foreach ( [ 'notification_id', 'actor_id' ] as $field ) {
			if ( ! empty( $filters[ $field ] ) ) {
				$where[] = $field . ' = %d';
				$args[]  = (int) $filters[ $field ];
			}
		}
		if ( ! empty( $filters['event_type'] ) ) {
			$where[] = 'event_type = %s';
			$args[]  = (string) $filters['event_type'];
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
			$where[] = '(detail_json LIKE %s OR event_type LIKE %s)';
			$args[]  = $needle;
			$args[]  = $needle;
		}

		return [ implode( ' AND ', $where ), $args ];
	}

	public function auditChain( $limit = 10000 ) {
		$limit = max( 1, min( 1000000, (int) $limit ) );
		$rows  = $this->queryRows( 'SELECT * FROM `' . $this->table( 'audit' ) . '` ORDER BY id ASC LIMIT %d', [ $limit ] );

		return $this->decodeRows( 'audit', $rows );
	}

	public function createCampaign( array $row ) {
		$row['created_at'] = $row['created_at'] ?? $this->now();
		$row['updated_at'] = $row['updated_at'] ?? $row['created_at'];
		$row['status']     = $row['status'] ?? 'draft';

		return $this->insertRow( 'bulk_campaigns', $row );
	}

	public function updateCampaign( $id, array $fields ) {
		return $this->updateRow( 'bulk_campaigns', (int) $id, $fields );
	}

	public function campaign( $id ) {
		return $this->getRow( 'bulk_campaigns', (int) $id );
	}

	public function campaigns( array $filters ) {
		$where = [ '1 = 1' ];
		$args  = [];
		if ( ! empty( $filters['principal_id'] ) ) {
			$where[] = 'principal_id = %d';
			$args[]  = (int) $filters['principal_id'];
		}
		if ( ! empty( $filters['status'] ) ) {
			$where[] = 'status = %s';
			$args[]  = (string) $filters['status'];
		}
		$sql = 'SELECT * FROM `' . $this->table( 'bulk_campaigns' ) . '` WHERE ' . implode( ' AND ', $where ) . ' ORDER BY id DESC';
		if ( ! empty( $filters['per_page'] ) ) {
			$sql   .= ' LIMIT %d OFFSET %d';
			$args[] = max( 1, min( 200, (int) $filters['per_page'] ) );
			$args[] = ( max( 1, (int) ( $filters['page'] ?? 1 ) ) - 1 ) * (int) $filters['per_page'];
		}

		return $this->decodeRows( 'bulk_campaigns', $this->queryRows( $sql, $args ) );
	}

	public function analytics( array $filters ) {
		$principalId = isset( $filters['principal_id'] ) ? (int) $filters['principal_id'] : 0;
		$empty       = [
			'generated'     => 0,
			'by_day'        => [],
			'by_category'   => [],
			'by_importance' => [],
			'by_impact'     => [],
			'delivered'     => 0,
			'failed'        => 0,
			'channels'      => [],
			'read'          => 0,
			'unread'        => 0,
			'actions'       => 0,
			'errors'        => [],
		];
		if ( $principalId < 1 ) {
			return $empty;
		}

		$where = [ 'principal_id = %d' ];
		$args  = [ $principalId ];
		foreach ( [ 'category_key', 'importance_key', 'impact_key' ] as $field ) {
			if ( ! empty( $filters[ $field ] ) ) {
				$where[] = $field . ' = %s';
				$args[]  = (string) $filters[ $field ];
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
		$sqlWhere = implode( ' AND ', $where );
		$table    = $this->table( 'notifications' );

		$out = $empty;
		$out['generated'] = (int) $this->queryVar( 'SELECT COUNT(*) FROM `' . $table . '` WHERE ' . $sqlWhere, $args );

		foreach ( $this->queryRows( 'SELECT DATE(created_at) AS day_key, COUNT(*) AS total FROM `' . $table . '` WHERE ' . $sqlWhere . ' GROUP BY DATE(created_at) ORDER BY day_key ASC', $args ) as $row ) {
			$out['by_day'][ (string) $row['day_key'] ] = (int) $row['total'];
		}
		foreach ( $this->queryRows( 'SELECT category_key AS k, COUNT(*) AS total FROM `' . $table . '` WHERE ' . $sqlWhere . ' GROUP BY category_key', $args ) as $row ) {
			$out['by_category'][ (string) $row['k'] ] = (int) $row['total'];
		}
		foreach ( $this->queryRows( 'SELECT importance_key AS k, COUNT(*) AS total FROM `' . $table . '` WHERE ' . $sqlWhere . ' GROUP BY importance_key', $args ) as $row ) {
			$out['by_importance'][ (string) $row['k'] ] = (int) $row['total'];
		}
		foreach ( $this->queryRows( 'SELECT impact_key AS k, COUNT(*) AS total FROM `' . $table . '` WHERE ' . $sqlWhere . ' GROUP BY impact_key', $args ) as $row ) {
			$out['by_impact'][ (string) $row['k'] ] = (int) $row['total'];
		}

		$readSql = 'SELECT SUM(CASE WHEN r.read_at IS NOT NULL THEN 1 ELSE 0 END) AS read_total, SUM(CASE WHEN r.read_at IS NULL THEN 1 ELSE 0 END) AS unread_total'
			. ' FROM `' . $this->table( 'recipients' ) . '` r INNER JOIN `' . $table . '` n ON n.id = r.notification_id WHERE n.' . str_replace( ' AND ', ' AND n.', 'principal_id = %d' );
		// Build the read scope explicitly to avoid ambiguous column names.
		$readWhere = [ 'n.principal_id = %d' ];
		$readArgs  = [ $principalId ];
		foreach ( [ 'category_key', 'importance_key', 'impact_key' ] as $field ) {
			if ( ! empty( $filters[ $field ] ) ) {
				$readWhere[] = 'n.' . $field . ' = %s';
				$readArgs[]  = (string) $filters[ $field ];
			}
		}
		if ( ! empty( $filters['date_from'] ) ) {
			$readWhere[] = 'n.created_at >= %s';
			$readArgs[]  = (string) $filters['date_from'];
		}
		if ( ! empty( $filters['date_to'] ) ) {
			$readWhere[] = 'n.created_at <= %s';
			$readArgs[]  = (string) $filters['date_to'];
		}
		$readSql = 'SELECT SUM(CASE WHEN r.read_at IS NOT NULL THEN 1 ELSE 0 END) AS read_total, SUM(CASE WHEN r.read_at IS NULL THEN 1 ELSE 0 END) AS unread_total'
			. ' FROM `' . $this->table( 'recipients' ) . '` r INNER JOIN `' . $table . '` n ON n.id = r.notification_id WHERE ' . implode( ' AND ', $readWhere );
		$readRow = $this->queryRows( $readSql, $readArgs );
		if ( ! empty( $readRow ) ) {
			$out['read']   = (int) ( $readRow[0]['read_total'] ?? 0 );
			$out['unread'] = (int) ( $readRow[0]['unread_total'] ?? 0 );
		}

		$out['actions'] = (int) $this->queryVar(
			'SELECT COUNT(*) FROM `' . $this->table( 'action_executions' ) . '` a INNER JOIN `' . $table . '` n ON n.id = a.notification_id WHERE ' . str_replace( 'principal_id', 'n.principal_id', $sqlWhere ),
			$args
		);

		$deliveryWhere = [ 'n.principal_id = %d' ];
		$deliveryArgs  = [ $principalId ];
		if ( ! empty( $filters['channel'] ) ) {
			$deliveryWhere[] = 'd.channel = %s';
			$deliveryArgs[]  = (string) $filters['channel'];
		}
		if ( ! empty( $filters['date_from'] ) ) {
			$deliveryWhere[] = 'n.created_at >= %s';
			$deliveryArgs[]  = (string) $filters['date_from'];
		}
		if ( ! empty( $filters['date_to'] ) ) {
			$deliveryWhere[] = 'n.created_at <= %s';
			$deliveryArgs[]  = (string) $filters['date_to'];
		}
		$deliveryRows = $this->queryRows(
			'SELECT d.channel AS k, d.status AS s, COUNT(*) AS total, d.last_error_code AS err FROM `' . $this->table( 'deliveries' ) . '` d INNER JOIN `' . $table . '` n ON n.id = d.notification_id WHERE ' . implode( ' AND ', $deliveryWhere ) . ' GROUP BY d.channel, d.status, d.last_error_code',
			$deliveryArgs
		);
		foreach ( $deliveryRows as $row ) {
			$channel = (string) $row['k'];
			if ( ! isset( $out['channels'][ $channel ] ) ) {
				$out['channels'][ $channel ] = [ 'delivered' => 0, 'failed' => 0, 'pending' => 0 ];
			}
			$total = (int) $row['total'];
			if ( 'delivered' === (string) $row['s'] ) {
				$out['channels'][ $channel ]['delivered'] += $total;
				$out['delivered'] += $total;
			} elseif ( 'failed' === (string) $row['s'] ) {
				$out['channels'][ $channel ]['failed'] += $total;
				$out['failed'] += $total;
				if ( '' !== (string) $row['err'] ) {
					$out['errors'][ (string) $row['err'] ] = (int) ( $out['errors'][ (string) $row['err'] ] ?? 0 ) + $total;
				}
			} else {
				$out['channels'][ $channel ]['pending'] += $total;
			}
		}

		return $out;
	}

	public function incrementRollup( array $dimensions ) {
		$db = $this->db();
		if ( ! $db || ! method_exists( $db, 'query' ) ) {
			return;
		}
		$row = [
			'principal_id'    => (int) ( $dimensions['principal_id'] ?? 0 ),
			'day_key'         => (string) ( $dimensions['day_key'] ?? gmdate( 'Y-m-d' ) ),
			'category_key'    => (string) ( $dimensions['category_key'] ?? '*' ),
			'importance_key'  => (string) ( $dimensions['importance_key'] ?? '*' ),
			'impact_key'      => (string) ( $dimensions['impact_key'] ?? '*' ),
			'channel'         => (string) ( $dimensions['channel'] ?? '*' ),
			'generated_count' => (int) ( $dimensions['generated_count'] ?? 0 ),
			'delivered_count' => (int) ( $dimensions['delivered_count'] ?? 0 ),
			'failed_count'    => (int) ( $dimensions['failed_count'] ?? 0 ),
			'read_count'      => (int) ( $dimensions['read_count'] ?? 0 ),
			'action_count'    => (int) ( $dimensions['action_count'] ?? 0 ),
			'updated_at'      => $this->now(),
		];
		$sql = 'INSERT INTO `' . $this->table( 'analytics_daily' ) . '` (principal_id, day_key, category_key, importance_key, impact_key, channel, generated_count, delivered_count, failed_count, read_count, action_count, updated_at)'
			. ' VALUES (%d, %s, %s, %s, %s, %s, %d, %d, %d, %d, %d, %s)'
			. ' ON DUPLICATE KEY UPDATE generated_count = generated_count + VALUES(generated_count), delivered_count = delivered_count + VALUES(delivered_count), failed_count = failed_count + VALUES(failed_count), read_count = read_count + VALUES(read_count), action_count = action_count + VALUES(action_count), updated_at = VALUES(updated_at)';
		$db->query(
			$this->prepare(
				$sql,
				[
					$row['principal_id'], $row['day_key'], $row['category_key'], $row['importance_key'], $row['impact_key'], $row['channel'],
					$row['generated_count'], $row['delivered_count'], $row['failed_count'], $row['read_count'], $row['action_count'], $row['updated_at'],
				]
			)
		);
	}
}
