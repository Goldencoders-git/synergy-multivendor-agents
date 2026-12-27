<?php
/**
 * In-memory durable notification store.
 *
 * Implements the EXACT same contract as WpNotificationStore so the domain
 * services and the framework-free test suite exercise production logic
 * without WordPress, MySQL or network access.
 *
 * This store is test/diagnostic only; it is never selected in production.
 *
 * @package SMA\Core\Notifications\Durable
 */

namespace SMA\Core\Notifications\Durable;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class InMemoryNotificationStore implements NotificationStoreInterface {

	/** @var int */
	private $seq = 0;

	/** @var array<int, array<string, mixed>> */
	private $importance = [];

	/** @var array<int, array<string, mixed>> */
	private $impact = [];

	/** @var array<string, array<string, mixed>> */
	private $categories = [];

	/** @var array<string, array<string, bool>> */
	private $categoryFields = [];

	/** @var array<string, array<string, bool>> */
	private $categoryAccess = [];

	/** @var array<string, array<string, mixed>> */
	private $templates = [];

	/** @var array<string, array<string, mixed>> */
	private $policies = [];

	/** @var array<string, string> */
	private $matrix = [];

	/** @var array<int, array<string, mixed>> */
	private $preferences = [];

	/** @var array<string, mixed> */
	private $settings = [];

	/** @var array<int, array<string, mixed>> */
	private $notifications = [];

	/** @var array<int, array<string, mixed>> */
	private $recipients = [];

	/** @var array<int, array<string, mixed>> */
	private $deliveries = [];

	/** @var array<int, array<string, mixed>> */
	private $attempts = [];

	/** @var array<int, array<string, mixed>> */
	private $actions = [];

	/** @var array<int, array<string, mixed>> */
	private $executions = [];

	/** @var array<int, array<string, mixed>> */
	private $audit = [];

	/** @var array<int, array<string, mixed>> */
	private $queue = [];

	/** @var array<int, array<string, mixed>> */
	private $campaigns = [];

	/** @var array<string, array<string, int>> */
	private $rollups = [];

	public function __construct() {
		$this->seed();
	}

	/** @return int */
	private function nextId() {
		return ++$this->seq;
	}

	/** @return void */
	private function seed() {
		$this->importance = [];
		foreach ( NotificationDefaults::importanceLevels() as $row ) {
			$this->importance[ (string) $row['level_key'] ] = array_merge(
				$row,
				[ 'visual_json' => $row['visual'] ?? [], 'channel_policy_json' => $row['channel_policy'] ?? [] ]
			);
		}
		$this->impact = [];
		foreach ( NotificationDefaults::impactLevels() as $row ) {
			$this->impact[ (string) $row['level_key'] ] = $row;
		}
		$this->categories = [];
		foreach ( NotificationDefaults::categories() as $row ) {
			$key = (string) $row['category_key'];
			$fields = $row['fields'];
			unset( $row['fields'] );
			$row['active'] = 1;
			$row['sort_order'] = $this->nextId();
			$this->categories[ $key ] = $row;
			$this->categoryFields[ $key ] = [];
			foreach ( array_merge( NotificationDefaults::universalFields(), $fields ) as $field ) {
				$this->categoryFields[ $key ][ (string) $field ] = true;
			}
		}
		$this->templates = [];
		foreach ( NotificationDefaults::templates() as $row ) {
			$row['active'] = 1;
			$this->templates[ $row['importance_key'] . ':' . $row['locale'] ] = $row;
		}
		$this->policies = [];
		foreach ( NotificationDefaults::retentionPolicies() as $row ) {
			$row['active'] = 1;
			$this->policies[ (string) $row['policy_key'] ] = $row;
		}
		$this->matrix = [];
		foreach ( NotificationDefaults::retentionMatrix() as $row ) {
			$this->matrix[ $row['importance_key'] . '|' . $row['impact_key'] ] = (string) $row['policy_key'];
		}
		$this->preferences = [];
		foreach ( NotificationDefaults::preferences() as $row ) {
			$row['updated_by'] = 0;
			$row['updated_at'] = $this->now();
			$this->preferences[] = $row;
		}
		$this->settings = [ 'channels' => NotificationDefaults::channelSettings() ];
	}

	/** @return string */
	private function now() {
		return gmdate( 'Y-m-d H:i:s' );
	}

	/* ---- Configuration ------------------------------------------------- */

	public function importanceLevels() {
		return array_values( $this->importance );
	}

	public function saveImportance( array $row ) {
		$key = isset( $row['level_key'] ) ? (string) $row['level_key'] : '';
		if ( '' === $key ) {
			return false;
		}
		$existing = $this->importance[ $key ] ?? [];
		$this->importance[ $key ] = array_merge( $existing, $row, [ 'level_key' => $key ] );
		return true;
	}

	public function impactLevels() {
		return array_values( $this->impact );
	}

	public function saveImpact( array $row ) {
		$key = isset( $row['level_key'] ) ? (string) $row['level_key'] : '';
		if ( '' === $key ) {
			return false;
		}
		$existing = $this->impact[ $key ] ?? [];
		$this->impact[ $key ] = array_merge( $existing, $row, [ 'level_key' => $key ] );
		return true;
	}

	public function categories() {
		$rows = array_values( $this->categories );
		usort( $rows, static function ( $a, $b ) {
			return (int) ( $a['sort_order'] ?? 0 ) <=> (int) ( $b['sort_order'] ?? 0 );
		} );
		return $rows;
	}

	public function category( $key ) {
		$key = (string) $key;
		return $this->categories[ $key ] ?? null;
	}

	public function saveCategory( array $row ) {
		$key = isset( $row['category_key'] ) ? (string) $row['category_key'] : '';
		if ( '' === $key ) {
			return false;
		}
		$existing = $this->categories[ $key ] ?? [ 'category_key' => $key, 'sort_order' => count( $this->categories ) + 1 ];
		$this->categories[ $key ] = array_merge( $existing, $row, [ 'category_key' => $key ] );
		if ( ! isset( $this->categoryFields[ $key ] ) ) {
			$this->categoryFields[ $key ] = [];
			foreach ( NotificationDefaults::universalFields() as $field ) {
				$this->categoryFields[ $key ][ $field ] = true;
			}
		}
		return true;
	}

	public function categoryFields( $categoryKey ) {
		$key = (string) $categoryKey;
		$fields = $this->categoryFields[ $key ] ?? [];
		$out = [];
		foreach ( $fields as $field => $approved ) {
			if ( $approved ) {
				$out[] = (string) $field;
			}
		}
		return $out;
	}

	public function saveCategoryField( $categoryKey, $fieldKey, $approved, $actorId ) {
		$categoryKey = (string) $categoryKey;
		$fieldKey    = (string) $fieldKey;
		if ( '' === $categoryKey || '' === $fieldKey ) {
			return false;
		}
		$this->categoryFields[ $categoryKey ][ $fieldKey ] = (bool) $approved;
		return true;
	}

	public function categoryAccess( $principalId, $userId ) {
		$key = (int) $principalId . ':' . (int) $userId;
		return $this->categoryAccess[ $key ] ?? [];
	}

	public function setCategoryAccess( $principalId, $userId, $categoryKey, $allowed, $actorId ) {
		$key = (int) $principalId . ':' . (int) $userId;
		$this->categoryAccess[ $key ][ (string) $categoryKey ] = (bool) $allowed;
		return true;
	}

	public function templates() {
		return array_values( $this->templates );
	}

	public function template( $importanceKey, $locale ) {
		return $this->templates[ (string) $importanceKey . ':' . (string) $locale ] ?? null;
	}

	public function saveTemplate( array $row ) {
		$importance = isset( $row['importance_key'] ) ? (string) $row['importance_key'] : '';
		$locale     = isset( $row['locale'] ) ? (string) $row['locale'] : '';
		if ( '' === $importance || '' === $locale ) {
			return false;
		}
		$row['active'] = isset( $row['active'] ) ? (int) $row['active'] : 1;
		$this->templates[ $importance . ':' . $locale ] = $row;
		return true;
	}

	public function retentionPolicies() {
		return array_values( $this->policies );
	}

	public function retentionPolicy( $key ) {
		return $this->policies[ (string) $key ] ?? null;
	}

	public function saveRetentionPolicy( array $row ) {
		$key = isset( $row['policy_key'] ) ? (string) $row['policy_key'] : '';
		if ( '' === $key ) {
			return false;
		}
		$existing = $this->policies[ $key ] ?? [ 'policy_key' => $key, 'active' => 1 ];
		$this->policies[ $key ] = array_merge( $existing, $row, [ 'policy_key' => $key ] );
		return true;
	}

	public function retentionMatrix() {
		$rows = [];
		foreach ( $this->matrix as $pair => $policy ) {
			list( $importance, $impact ) = explode( '|', $pair, 2 );
			$rows[] = [
				'importance_key' => $importance,
				'impact_key'     => $impact,
				'policy_key'     => $policy,
			];
		}
		return $rows;
	}

	public function saveRetentionCell( $importanceKey, $impactKey, $policyKey ) {
		if ( ! isset( $this->importance[ (string) $importanceKey ] ) || ! isset( $this->impact[ (string) $impactKey ] ) ) {
			return false;
		}
		if ( ! isset( $this->policies[ (string) $policyKey ] ) ) {
			return false;
		}
		$this->matrix[ (string) $importanceKey . '|' . (string) $impactKey ] = (string) $policyKey;
		return true;
	}

	public function preferences( $scope, $principalId = 0, $userId = 0 ) {
		$out = [];
		foreach ( $this->preferences as $row ) {
			if ( (string) $row['scope'] !== (string) $scope ) {
				continue;
			}
			if ( (int) $row['principal_id'] !== 0 && (int) $row['principal_id'] !== (int) $principalId ) {
				continue;
			}
			if ( (int) $row['user_id'] !== 0 && (int) $row['user_id'] !== (int) $userId ) {
				continue;
			}
			$out[] = $row;
		}
		return $out;
	}

	public function savePreference( array $row ) {
		$scope = (string) ( $row['scope'] ?? '' );
		if ( ! in_array( $scope, [ 'admin', 'user' ], true ) ) {
			return false;
		}
		$row = array_merge(
			[
				'principal_id' => 0,
				'user_id'      => 0,
				'category_key' => '*',
				'channel'      => '*',
				'enabled'      => 1,
				'mandatory'    => 0,
				'group_key'    => '',
				'updated_by'   => 0,
			],
			$row
		);
		$row['updated_at'] = $this->now();
		foreach ( $this->preferences as $index => $existing ) {
			if ( (string) $existing['scope'] === $scope
				&& (int) $existing['principal_id'] === (int) $row['principal_id']
				&& (int) $existing['user_id'] === (int) $row['user_id']
				&& (string) $existing['category_key'] === (string) $row['category_key']
				&& (string) $existing['channel'] === (string) $row['channel'] ) {
				$this->preferences[ $index ] = $row;
				return true;
			}
		}
		$this->preferences[] = $row;
		return true;
	}

	public function getSetting( $key, $default = null ) {
		return array_key_exists( (string) $key, $this->settings ) ? $this->settings[ (string) $key ] : $default;
	}

	public function setSetting( $key, $value ) {
		$this->settings[ (string) $key ] = $value;
		return true;
	}

	/* ---- Notifications ------------------------------------------------- */

	public function createNotification( array $row ) {
		$id = $this->nextId();
		$row['id'] = $id;
		$row['created_at'] = $row['created_at'] ?? $this->now();
		$row['updated_at'] = $row['updated_at'] ?? $row['created_at'];
		$this->notifications[ $id ] = $row;
		return $id;
	}

	public function updateNotification( $id, array $fields ) {
		$id = (int) $id;
		if ( ! isset( $this->notifications[ $id ] ) ) {
			return false;
		}
		$this->notifications[ $id ] = array_merge( $this->notifications[ $id ], $fields, [ 'updated_at' => $this->now() ] );
		return true;
	}

	public function notification( $id ) {
		return $this->notifications[ (int) $id ] ?? null;
	}

	public function notificationByEventKey( $eventKey ) {
		foreach ( $this->notifications as $row ) {
			if ( (string) $row['event_key'] === (string) $eventKey ) {
				return $row;
			}
		}
		return null;
	}

	public function notifications( array $filters ) {
		$rows = array_values( array_filter( $this->notifications, function ( $row ) use ( $filters ) {
			return $this->matchesNotificationFilters( $row, $filters );
		} ) );
		usort( $rows, static function ( $a, $b ) {
			return (int) $b['id'] <=> (int) $a['id'];
		} );
		$page     = max( 1, (int) ( $filters['page'] ?? 1 ) );
		$perPage  = max( 1, min( 200, (int) ( $filters['per_page'] ?? 50 ) ) );
		$offset   = ( $page - 1 ) * $perPage;
		return array_slice( $rows, $offset, $perPage );
	}

	public function countNotifications( array $filters ) {
		$count = 0;
		foreach ( $this->notifications as $row ) {
			if ( $this->matchesNotificationFilters( $row, $filters ) ) {
				$count++;
			}
		}
		return $count;
	}

	/** @param array<string, mixed> $row @param array<string, mixed> $filters @return bool */
	private function matchesNotificationFilters( array $row, array $filters ) {
		if ( isset( $filters['principal_id'] ) && (int) $row['principal_id'] !== (int) $filters['principal_id'] ) {
			return false;
		}
		if ( ! empty( $filters['status'] ) ) {
			$statuses = is_array( $filters['status'] ) ? $filters['status'] : [ $filters['status'] ];
			if ( ! in_array( (string) $row['status'], array_map( 'strval', $statuses ), true ) ) {
				return false;
			}
		} elseif ( ! isset( $filters['include_deleted'] ) || ! $filters['include_deleted'] ) {
			if ( (string) $row['status'] === NotificationDefaults::STATUS_DELETED ) {
				return false;
			}
		}
		foreach ( [ 'category_key', 'importance_key', 'impact_key', 'retention_policy_key', 'source_module' ] as $field ) {
			if ( ! empty( $filters[ $field ] ) && (string) $row[ $field ] !== (string) $filters[ $field ] ) {
				return false;
			}
		}
		if ( ! empty( $filters['exclude_categories'] ) && is_array( $filters['exclude_categories'] ) ) {
			if ( in_array( (string) $row['category_key'], array_map( 'strval', $filters['exclude_categories'] ), true ) ) {
				return false;
			}
		}
		if ( ! empty( $filters['date_from'] ) && (string) $row['created_at'] < (string) $filters['date_from'] ) {
			return false;
		}
		if ( ! empty( $filters['date_to'] ) && (string) $row['created_at'] > (string) $filters['date_to'] ) {
			return false;
		}
		if ( ! empty( $filters['search'] ) ) {
			$needle = strtolower( (string) $filters['search'] );
			$hay    = strtolower( (string) $row['title_en'] . ' ' . (string) $row['body_en'] . ' ' . (string) $row['title_fa'] . ' ' . (string) $row['body_fa'] . ' ' . (string) $row['event_name'] . ' ' . (string) $row['event_id'] );
			if ( false === strpos( $hay, $needle ) ) {
				return false;
			}
		}
		if ( ! empty( $filters['recipient_user_id'] ) ) {
			$found = false;
			foreach ( $this->recipients as $recipient ) {
				if ( (int) $recipient['notification_id'] === (int) $row['id']
					&& (int) $recipient['user_id'] === (int) $filters['recipient_user_id'] ) {
					$found = true;
					break;
				}
			}
			if ( ! $found ) {
				return false;
			}
		}
		if ( ! empty( $filters['audience'] ) ) {
			$found = false;
			foreach ( $this->recipients as $recipient ) {
				if ( (int) $recipient['notification_id'] === (int) $row['id']
					&& (string) $recipient['audience'] === (string) $filters['audience'] ) {
					$found = true;
					break;
				}
			}
			if ( ! $found ) {
				return false;
			}
		}
		return true;
	}

	public function expiredNotifications( $now, $limit = 100 ) {
		$out = [];
		foreach ( $this->notifications as $row ) {
			if ( count( $out ) >= (int) $limit ) {
				break;
			}
			if ( (string) $row['status'] !== NotificationDefaults::STATUS_ACTIVE ) {
				continue;
			}
			if ( ! empty( $row['retention_permanent'] ) ) {
				continue;
			}
			if ( empty( $row['expires_at'] ) || (string) $row['expires_at'] > (string) $now ) {
				continue;
			}
			$out[] = $row;
		}

		return $out;
	}

	public function purgeNotification( $id ) {
		$id = (int) $id;
		if ( ! isset( $this->notifications[ $id ] ) ) {
			return false;
		}
		$deliveryIds = [];
		foreach ( $this->deliveries as $deliveryId => $delivery ) {
			if ( (int) $delivery['notification_id'] === $id ) {
				$deliveryIds[] = (int) $deliveryId;
			}
		}
		foreach ( $deliveryIds as $deliveryId ) {
			unset( $this->deliveries[ $deliveryId ] );
		}
		foreach ( $this->attempts as $attemptId => $attempt ) {
			if ( in_array( (int) $attempt['delivery_id'], $deliveryIds, true ) ) {
				unset( $this->attempts[ $attemptId ] );
			}
		}
		foreach ( $this->recipients as $recipientId => $recipient ) {
			if ( (int) $recipient['notification_id'] === $id ) {
				unset( $this->recipients[ $recipientId ] );
			}
		}
		foreach ( $this->actions as $actionId => $action ) {
			if ( (int) $action['notification_id'] === $id ) {
				unset( $this->actions[ $actionId ] );
			}
		}
		foreach ( $this->executions as $executionId => $execution ) {
			if ( (int) $execution['notification_id'] === $id ) {
				unset( $this->executions[ $executionId ] );
			}
		}
		foreach ( $this->queue as $jobId => $job ) {
			if ( (int) ( $job['notification_id'] ?? 0 ) === $id ) {
				unset( $this->queue[ $jobId ] );
			}
		}
		unset( $this->notifications[ $id ] );

		return true;
	}

	/* ---- Recipients ---------------------------------------------------- */

	public function addRecipient( array $row ) {
		foreach ( $this->recipients as $existing ) {
			if ( (int) $existing['notification_id'] === (int) $row['notification_id']
				&& (int) $existing['user_id'] === (int) $row['user_id']
				&& (int) $existing['principal_id'] === (int) $row['principal_id'] ) {
				return (int) $existing['id'];
			}
		}
		$id = $this->nextId();
		$row['id'] = $id;
		$row['created_at'] = $row['created_at'] ?? $this->now();
		$row['updated_at'] = $row['updated_at'] ?? $row['created_at'];
		$row['read_at'] = $row['read_at'] ?? null;
		$row['in_app_read_at'] = $row['in_app_read_at'] ?? null;
		$row['email_read_state'] = $row['email_read_state'] ?? 'unknown';
		$this->recipients[ $id ] = $row;
		return $id;
	}

	public function recipients( $notificationId ) {
		$out = [];
		foreach ( $this->recipients as $row ) {
			if ( (int) $row['notification_id'] === (int) $notificationId ) {
				$out[] = $row;
			}
		}
		return $out;
	}

	public function recipient( $notificationId, $userId, $principalId = null ) {
		foreach ( $this->recipients as $row ) {
			if ( (int) $row['notification_id'] !== (int) $notificationId || (int) $row['user_id'] !== (int) $userId ) {
				continue;
			}
			if ( null !== $principalId && (int) $row['principal_id'] !== (int) $principalId ) {
				continue;
			}
			return $row;
		}
		return null;
	}

	public function recipientById( $id ) {
		return $this->recipients[ (int) $id ] ?? null;
	}

	public function updateRecipient( $id, array $fields ) {
		$id = (int) $id;
		if ( ! isset( $this->recipients[ $id ] ) ) {
			return false;
		}
		$this->recipients[ $id ] = array_merge( $this->recipients[ $id ], $fields, [ 'updated_at' => $this->now() ] );
		return true;
	}

	public function recipientNotifications( $userId, $principalId, array $audiences, array $filters = [] ) {
		$out = [];
		foreach ( $this->recipients as $recipient ) {
			if ( (int) $recipient['user_id'] !== (int) $userId || (int) $recipient['principal_id'] !== (int) $principalId ) {
				continue;
			}
			if ( ! in_array( (string) $recipient['audience'], $audiences, true ) ) {
				continue;
			}
			$notification = $this->notification( (int) $recipient['notification_id'] );
			if ( null === $notification ) {
				continue;
			}
			if ( (string) $notification['status'] === NotificationDefaults::STATUS_DELETED ) {
				continue;
			}
			if ( ! empty( $filters['unread_only'] ) && ! empty( $recipient['read_at'] ) ) {
				continue;
			}
			if ( ! empty( $filters['category_key'] ) && (string) $notification['category_key'] !== (string) $filters['category_key'] ) {
				continue;
			}
			$out[] = [ 'notification' => $notification, 'recipient' => $recipient ];
		}
		usort( $out, static function ( $a, $b ) {
			return (int) $b['notification']['id'] <=> (int) $a['notification']['id'];
		} );
		$page    = max( 1, (int) ( $filters['page'] ?? 1 ) );
		$perPage = max( 1, min( 200, (int) ( $filters['per_page'] ?? 50 ) ) );
		return array_slice( $out, ( $page - 1 ) * $perPage, $perPage );
	}

	public function unreadCount( $userId, $principalId, array $audiences ) {
		$count = 0;
		foreach ( $this->recipients as $recipient ) {
			if ( (int) $recipient['user_id'] !== (int) $userId || (int) $recipient['principal_id'] !== (int) $principalId ) {
				continue;
			}
			if ( ! in_array( (string) $recipient['audience'], $audiences, true ) ) {
				continue;
			}
			if ( ! empty( $recipient['read_at'] ) ) {
				continue;
			}
			$notification = $this->notification( (int) $recipient['notification_id'] );
			if ( null !== $notification && (string) $notification['status'] !== NotificationDefaults::STATUS_DELETED ) {
				$count++;
			}
		}
		return $count;
	}

	/* ---- Deliveries ---------------------------------------------------- */

	public function addDelivery( array $row ) {
		foreach ( $this->deliveries as $existing ) {
			if ( (int) $existing['notification_id'] === (int) $row['notification_id']
				&& (int) $existing['recipient_id'] === (int) $row['recipient_id']
				&& (string) $existing['channel'] === (string) $row['channel'] ) {
				return (int) $existing['id'];
			}
		}
		$id = $this->nextId();
		$row['id'] = $id;
		$row['created_at'] = $row['created_at'] ?? $this->now();
		$row['updated_at'] = $row['updated_at'] ?? $row['created_at'];
		foreach ( [ 'provider_key', 'status', 'attempt_count', 'max_attempts', 'next_attempt_at', 'delivered_at', 'read_state', 'last_error_code', 'last_error_message' ] as $key ) {
			if ( ! isset( $row[ $key ] ) ) {
				$row[ $key ] = in_array( $key, [ 'attempt_count', 'max_attempts' ], true ) ? 0 : ( 'status' === $key ? 'pending' : ( 'read_state' === $key ? 'unknown' : '' ) );
			}
		}
		$this->deliveries[ $id ] = $row;
		return $id;
	}

	public function delivery( $id ) {
		return $this->deliveries[ (int) $id ] ?? null;
	}

	public function deliveryFor( $notificationId, $recipientId, $channel ) {
		foreach ( $this->deliveries as $row ) {
			if ( (int) $row['notification_id'] === (int) $notificationId
				&& (int) $row['recipient_id'] === (int) $recipientId
				&& (string) $row['channel'] === (string) $channel ) {
				return $row;
			}
		}
		return null;
	}

	public function deliveries( $notificationId ) {
		$out = [];
		foreach ( $this->deliveries as $row ) {
			if ( (int) $row['notification_id'] === (int) $notificationId ) {
				$out[] = $row;
			}
		}
		return $out;
	}

	public function updateDelivery( $id, array $fields ) {
		$id = (int) $id;
		if ( ! isset( $this->deliveries[ $id ] ) ) {
			return false;
		}
		$this->deliveries[ $id ] = array_merge( $this->deliveries[ $id ], $fields, [ 'updated_at' => $this->now() ] );
		return true;
	}

	public function addDeliveryAttempt( array $row ) {
		foreach ( $this->attempts as $existing ) {
			if ( (int) $existing['delivery_id'] === (int) $row['delivery_id']
				&& (int) $existing['attempt_no'] === (int) $row['attempt_no'] ) {
				return (int) $existing['id'];
			}
		}
		$id = $this->nextId();
		$row['id'] = $id;
		$row['attempted_at'] = $row['attempted_at'] ?? $this->now();
		$this->attempts[ $id ] = $row;
		return $id;
	}

	public function deliveryAttempts( $deliveryId ) {
		$out = [];
		foreach ( $this->attempts as $row ) {
			if ( (int) $row['delivery_id'] === (int) $deliveryId ) {
				$out[] = $row;
			}
		}
		usort( $out, static function ( $a, $b ) {
			return (int) $a['attempt_no'] <=> (int) $b['attempt_no'];
		} );
		return $out;
	}

	/* ---- Queue --------------------------------------------------------- */

	public function enqueue( array $row ) {
		foreach ( $this->queue as $existing ) {
			if ( (string) $existing['job_key'] === (string) $row['job_key'] ) {
				return (int) $existing['id'];
			}
		}
		$id = $this->nextId();
		$row['id'] = $id;
		$row['status'] = $row['status'] ?? 'pending';
		$row['attempts'] = $row['attempts'] ?? 0;
		$row['available_at'] = $row['available_at'] ?? $this->now();
		$row['created_at'] = $row['created_at'] ?? $this->now();
		$row['updated_at'] = $row['updated_at'] ?? $row['created_at'];
		$this->queue[ $id ] = $row;
		return $id;
	}

	public function jobByKey( $jobKey ) {
		foreach ( $this->queue as $row ) {
			if ( (string) $row['job_key'] === (string) $jobKey ) {
				return $row;
			}
		}
		return null;
	}

	public function job( $id ) {
		return $this->queue[ (int) $id ] ?? null;
	}

	public function claimJobs( $limit, $now ) {
		$claimed = [];
		foreach ( $this->queue as $index => $row ) {
			if ( count( $claimed ) >= (int) $limit ) {
				break;
			}
			if ( (string) $row['status'] !== 'pending' ) {
				continue;
			}
			if ( (string) $row['available_at'] > (string) $now ) {
				continue;
			}
			$this->queue[ $index ]['status'] = 'processing';
			$this->queue[ $index ]['locked_until'] = gmdate( 'Y-m-d H:i:s', strtotime( $now . ' +5 minutes' ) );
			$this->queue[ $index ]['updated_at'] = $this->now();
			$claimed[] = $this->queue[ $index ];
		}
		return $claimed;
	}

	public function updateJob( $id, array $fields ) {
		$id = (int) $id;
		if ( ! isset( $this->queue[ $id ] ) ) {
			return false;
		}
		$this->queue[ $id ] = array_merge( $this->queue[ $id ], $fields, [ 'updated_at' => $this->now() ] );
		return true;
	}

	public function reclaimExpiredJobs( $now ) {
		$count = 0;
		foreach ( $this->queue as $index => $job ) {
			if ( (string) $job['status'] !== 'processing' ) {
				continue;
			}
			if ( ! empty( $job['locked_until'] ) && (string) $job['locked_until'] < (string) $now ) {
				$this->queue[ $index ]['status']       = 'pending';
				$this->queue[ $index ]['locked_until'] = null;
				$this->queue[ $index ]['updated_at']   = $this->now();
				$count++;
			}
		}

		return $count;
	}

	/* ---- Actions ------------------------------------------------------- */

	public function addAction( array $row ) {
		foreach ( $this->actions as $existing ) {
			if ( (int) $existing['notification_id'] === (int) $row['notification_id']
				&& (string) $existing['action_key'] === (string) $row['action_key'] ) {
				return (int) $existing['id'];
			}
		}
		$id = $this->nextId();
		$row['id'] = $id;
		$row['created_at'] = $row['created_at'] ?? $this->now();
		$this->actions[ $id ] = $row;
		return $id;
	}

	public function actions( $notificationId ) {
		$out = [];
		foreach ( $this->actions as $row ) {
			if ( (int) $row['notification_id'] === (int) $notificationId ) {
				$out[] = $row;
			}
		}
		return $out;
	}

	public function actionExecution( $idempotencyKey ) {
		foreach ( $this->executions as $row ) {
			if ( (string) $row['idempotency_key'] === (string) $idempotencyKey ) {
				return $row;
			}
		}
		return null;
	}

	public function addActionExecution( array $row ) {
		if ( null !== $this->actionExecution( (string) $row['idempotency_key'] ) ) {
			return false;
		}
		$id = $this->nextId();
		$row['id'] = $id;
		$row['executed_at'] = $row['executed_at'] ?? $this->now();
		$this->executions[ $id ] = $row;
		return true;
	}

	/* ---- Audit --------------------------------------------------------- */

	public function appendAudit( array $row ) {
		$prev = $this->lastAuditHash();
		$row['prev_hash'] = $prev;
		$row['created_at'] = $row['created_at'] ?? $this->now();
		$row['record_hash'] = AuditTrail::hashRecord( $prev, $row );
		$id = $this->nextId();
		$row['id'] = $id;
		$this->audit[ $id ] = $row;
		return $id;
	}

	public function lastAuditHash( $principalId = null ) {
		unset( $principalId );
		if ( empty( $this->audit ) ) {
			return '';
		}
		$last = end( $this->audit );
		return (string) $last['record_hash'];
	}

	public function auditRecords( array $filters ) {
		$out = array_values( array_filter( $this->audit, function ( $row ) use ( $filters ) {
			return $this->matchesAuditFilters( $row, $filters );
		} ) );
		$out = array_reverse( $out );
		$page    = max( 1, (int) ( $filters['page'] ?? 1 ) );
		$perPage = max( 1, min( 200, (int) ( $filters['per_page'] ?? 50 ) ) );
		return array_slice( $out, ( $page - 1 ) * $perPage, $perPage );
	}

	public function auditCount( array $filters ) {
		$count = 0;
		foreach ( $this->audit as $row ) {
			if ( $this->matchesAuditFilters( $row, $filters ) ) {
				$count++;
			}
		}
		return $count;
	}

	/** @param array<string, mixed> $row @param array<string, mixed> $filters @return bool */
	private function matchesAuditFilters( array $row, array $filters ) {
		if ( isset( $filters['principal_id'] ) && (int) $row['principal_id'] !== (int) $filters['principal_id'] ) {
			return false;
		}
		foreach ( [ 'notification_id', 'actor_id' ] as $field ) {
			if ( ! empty( $filters[ $field ] ) && (int) $row[ $field ] !== (int) $filters[ $field ] ) {
				return false;
			}
		}
		if ( ! empty( $filters['event_type'] ) && (string) $row['event_type'] !== (string) $filters['event_type'] ) {
			return false;
		}
		if ( ! empty( $filters['date_from'] ) && (string) $row['created_at'] < (string) $filters['date_from'] ) {
			return false;
		}
		if ( ! empty( $filters['date_to'] ) && (string) $row['created_at'] > (string) $filters['date_to'] ) {
			return false;
		}
		if ( ! empty( $filters['search'] ) && false === strpos( (string) $row['detail_json'], (string) $filters['search'] ) ) {
			return false;
		}
		return true;
	}

	public function auditChain( $limit = 10000 ) {
		$rows = array_values( $this->audit );
		return array_slice( $rows, 0, (int) $limit );
	}

	/* ---- Bulk campaigns ------------------------------------------------ */

	public function createCampaign( array $row ) {
		$id = $this->nextId();
		$row['id'] = $id;
		$row['created_at'] = $row['created_at'] ?? $this->now();
		$row['updated_at'] = $row['updated_at'] ?? $row['created_at'];
		$this->campaigns[ $id ] = $row;
		return $id;
	}

	public function updateCampaign( $id, array $fields ) {
		$id = (int) $id;
		if ( ! isset( $this->campaigns[ $id ] ) ) {
			return false;
		}
		$this->campaigns[ $id ] = array_merge( $this->campaigns[ $id ], $fields, [ 'updated_at' => $this->now() ] );
		return true;
	}

	public function campaign( $id ) {
		return $this->campaigns[ (int) $id ] ?? null;
	}

	public function campaigns( array $filters ) {
		$out = [];
		foreach ( $this->campaigns as $row ) {
			if ( isset( $filters['principal_id'] ) && (int) $row['principal_id'] !== (int) $filters['principal_id'] ) {
				continue;
			}
			$out[] = $row;
		}
		usort( $out, static function ( $a, $b ) {
			return (int) $b['id'] <=> (int) $a['id'];
		} );
		return $out;
	}

	/* ---- Analytics ----------------------------------------------------- */

	public function analytics( array $filters ) {
		$generated = 0;
		$byCategory = [];
		$byImportance = [];
		$byImpact = [];
		$byDay = [];
		$read = 0;
		$unread = 0;
		$action = 0;

		foreach ( $this->notifications as $row ) {
			if ( isset( $filters['principal_id'] ) && (int) $row['principal_id'] !== (int) $filters['principal_id'] ) {
				continue;
			}
			if ( ! empty( $filters['category_key'] ) && (string) $row['category_key'] !== (string) $filters['category_key'] ) {
				continue;
			}
			if ( ! empty( $filters['importance_key'] ) && (string) $row['importance_key'] !== (string) $filters['importance_key'] ) {
				continue;
			}
			if ( ! empty( $filters['impact_key'] ) && (string) $row['impact_key'] !== (string) $filters['impact_key'] ) {
				continue;
			}
			if ( ! empty( $filters['date_from'] ) && (string) $row['created_at'] < (string) $filters['date_from'] ) {
				continue;
			}
			if ( ! empty( $filters['date_to'] ) && (string) $row['created_at'] > (string) $filters['date_to'] ) {
				continue;
			}
			$generated++;
			$byCategory[ (string) $row['category_key'] ] = (int) ( $byCategory[ (string) $row['category_key'] ] ?? 0 ) + 1;
			$byImportance[ (string) $row['importance_key'] ] = (int) ( $byImportance[ (string) $row['importance_key'] ] ?? 0 ) + 1;
			$byImpact[ (string) $row['impact_key'] ] = (int) ( $byImpact[ (string) $row['impact_key'] ] ?? 0 ) + 1;
			$day = substr( (string) $row['created_at'], 0, 10 );
			$byDay[ $day ] = (int) ( $byDay[ $day ] ?? 0 ) + 1;

			foreach ( $this->recipients as $recipient ) {
				if ( (int) $recipient['notification_id'] !== (int) $row['id'] ) {
					continue;
				}
				if ( ! empty( $recipient['read_at'] ) ) {
					$read++;
				} else {
					$unread++;
				}
			}
			foreach ( $this->executions as $execution ) {
				if ( (int) $execution['notification_id'] === (int) $row['id'] ) {
					$action++;
				}
			}
		}

		$channel = [];
		$delivered = 0;
		$failed = 0;
		$errors = [];
		foreach ( $this->deliveries as $row ) {
			if ( isset( $filters['principal_id'] ) && (int) $row['principal_id'] !== (int) $filters['principal_id'] ) {
				continue;
			}
			if ( ! empty( $filters['channel'] ) && (string) $row['channel'] !== (string) $filters['channel'] ) {
				continue;
			}
			$name = (string) $row['channel'];
			$channel[ $name ] = $channel[ $name ] ?? [ 'delivered' => 0, 'failed' => 0, 'pending' => 0 ];
			if ( (string) $row['status'] === 'delivered' ) {
				$channel[ $name ]['delivered']++;
				$delivered++;
			} elseif ( (string) $row['status'] === 'failed' ) {
				$channel[ $name ]['failed']++;
				$failed++;
				if ( '' !== (string) $row['last_error_code'] ) {
					$errors[ (string) $row['last_error_code'] ] = (int) ( $errors[ (string) $row['last_error_code'] ] ?? 0 ) + 1;
				}
			} else {
				$channel[ $name ]['pending']++;
			}
		}

		return [
			'generated'       => $generated,
			'by_day'          => $byDay,
			'by_category'     => $byCategory,
			'by_importance'   => $byImportance,
			'by_impact'       => $byImpact,
			'delivered'       => $delivered,
			'failed'          => $failed,
			'channels'        => $channel,
			'read'            => $read,
			'unread'          => $unread,
			'actions'         => $action,
			'errors'          => $errors,
		];
	}

	public function incrementRollup( array $dimensions ) {
		$key = implode( '|', [
			(int) ( $dimensions['principal_id'] ?? 0 ),
			(string) ( $dimensions['day_key'] ?? gmdate( 'Y-m-d' ) ),
			(string) ( $dimensions['category_key'] ?? '*' ),
			(string) ( $dimensions['importance_key'] ?? '*' ),
			(string) ( $dimensions['impact_key'] ?? '*' ),
			(string) ( $dimensions['channel'] ?? '*' ),
		] );
		if ( ! isset( $this->rollups[ $key ] ) ) {
			$this->rollups[ $key ] = [ 'generated_count' => 0, 'delivered_count' => 0, 'failed_count' => 0, 'read_count' => 0, 'action_count' => 0 ];
		}
		foreach ( [ 'generated_count', 'delivered_count', 'failed_count', 'read_count', 'action_count' ] as $field ) {
			if ( ! empty( $dimensions[ $field ] ) ) {
				$this->rollups[ $key ][ $field ] += (int) $dimensions[ $field ];
			}
		}
	}

	/* ---- Test helpers -------------------------------------------------- */

	/** @return int */
	public function auditSize() {
		return count( $this->audit );
	}

	/** @param int $id @param array<string, mixed> $fields @return bool */
	public function tamperAudit( $id, array $fields ) {
		$id = (int) $id;
		if ( ! isset( $this->audit[ $id ] ) ) {
			return false;
		}
		$this->audit[ $id ] = array_merge( $this->audit[ $id ], $fields );
		return true;
	}

	/** @return array<int, array<string, mixed>> */
	public function allNotifications() {
		return array_values( $this->notifications );
	}
}
