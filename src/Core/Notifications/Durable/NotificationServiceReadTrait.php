<?php
/**
 * Notification read model, participant mutations and administration
 * (P9-READ-01…05; P9-ACT-01…04; P9-PREF-01…04; P9-ADM-01…04).
 *
 * Every read and mutation is re-authorized on the current request. No method
 * accepts a caller-supplied "can view" flag and possession of an id is never
 * treated as authorization.
 *
 * @package SMA\Core\Notifications\Durable
 */

namespace SMA\Core\Notifications\Durable;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

trait NotificationServiceReadTrait {

	/**
	 * Participant inbox (Representative, Marketer, Principal, Vendor).
	 *
	 * @param int      $principalId
	 * @param int      $userId
	 * @param string[] $audiences
	 * @param array<string, mixed> $filters
	 * @return array<string, mixed>|null Null = denied.
	 */
	public function participantNotifications( $principalId, $userId, array $audiences, array $filters = [] ) {
		$principalId = (int) $principalId;
		$userId      = (int) $userId;
		if ( ! $this->authorizer->principalActive( $principalId ) || $userId < 1 ) {
			return null;
		}
		$audiences = $this->sanitizeAudiences( $audiences );
		if ( empty( $audiences ) ) {
			return null;
		}
		$filters = $this->sanitizeFilters( $filters );
		$rows    = $this->store->recipientNotifications( $userId, $principalId, $audiences, $filters );
		$items   = [];
		foreach ( $rows as $row ) {
			$notification = $row['notification'];
			$recipient    = $row['recipient'];
			$items[]      = [
				'notification' => $this->publicNotification( $notification ),
				'recipient'    => [
					'id'         => (int) $recipient['id'],
					'audience'   => (string) $recipient['audience'],
					'read'       => null !== $recipient['read_at'],
					'read_at'    => $recipient['read_at'],
				],
				'actions'      => $this->publicActions( (int) $notification['id'] ),
			];
		}

		return [
			'items'     => $items,
			'unread'    => $this->store->unreadCount( $userId, $principalId, $audiences ),
			'page'      => (int) ( $filters['page'] ?? 1 ),
			'per_page'  => (int) ( $filters['per_page'] ?? 50 ),
			'audiences' => $audiences,
		];
	}

	/**
	 * Mark one notification read for the current participant only.
	 *
	 * @param int      $principalId
	 * @param int      $userId
	 * @param string[] $audiences
	 * @param int      $notificationId
	 * @return bool
	 */
	public function markRead( $principalId, $userId, array $audiences, $notificationId ) {
		$recipient = $this->authorizer->recipientFor(
			(int) $userId,
			(int) $principalId,
			$this->sanitizeAudiences( $audiences ),
			(int) $notificationId
		);
		if ( null === $recipient ) {
			return false;
		}
		if ( null !== $recipient['read_at'] ) {
			return true;
		}
		$now = $this->now();
		$this->store->updateRecipient(
			(int) $recipient['id'],
			[
				'read_at'        => $now,
				'in_app_read_at' => $now,
				'updated_at'     => $now,
			]
		);
		$notification = $this->store->notification( (int) $notificationId );
		$this->audit->append(
			$this->store,
			'notification.read',
			[ 'audience' => (string) $recipient['audience'] ],
			(int) $principalId,
			(int) $notificationId,
			(int) $userId
		);
		if ( null !== $notification ) {
			$this->store->incrementRollup(
				[
					'principal_id'  => (int) $principalId,
					'day_key'       => substr( $now, 0, 10 ),
					'category_key'  => (string) $notification['category_key'],
					'importance_key'=> (string) $notification['importance_key'],
					'impact_key'    => (string) $notification['impact_key'],
					'channel'       => '*',
					'read_count'    => 1,
				]
			);
		}

		return true;
	}

	/**
	 * Mark every unread notification for this participant as read.
	 *
	 * @param int      $principalId
	 * @param int      $userId
	 * @param string[] $audiences
	 * @return int Number marked.
	 */
	public function markAllRead( $principalId, $userId, array $audiences ) {
		$audiences = $this->sanitizeAudiences( $audiences );
		if ( empty( $audiences ) ) {
			return 0;
		}
		$count = 0;
		for ( $page = 1; $page <= 100; $page++ ) {
			$rows = $this->store->recipientNotifications(
				(int) $userId,
				(int) $principalId,
				$audiences,
				[ 'unread_only' => true, 'page' => $page, 'per_page' => 200 ]
			);
			if ( empty( $rows ) ) {
				break;
			}
			foreach ( $rows as $row ) {
				if ( $this->markRead( (int) $principalId, (int) $userId, $audiences, (int) $row['notification']['id'] ) ) {
					$count++;
				}
			}
			if ( count( $rows ) < 200 ) {
				break;
			}
		}

		return $count;
	}

	/**
	 * Execute (or resolve) an interactive notification action.
	 *
	 * @param int      $principalId
	 * @param int      $userId
	 * @param string[] $audiences
	 * @param int      $notificationId
	 * @param string   $actionKey
	 * @param string   $idempotencyKey Optional caller key.
	 * @return array<string, mixed>|null Null = denied.
	 */
	public function executeAction( $principalId, $userId, array $audiences, $notificationId, $actionKey, $idempotencyKey = '' ) {
		$principalId    = (int) $principalId;
		$userId         = (int) $userId;
		$notificationId = (int) $notificationId;
		$recipient      = $this->authorizer->recipientFor( $userId, $principalId, $this->sanitizeAudiences( $audiences ), $notificationId );
		if ( null === $recipient ) {
			return null;
		}
		$notification = $this->store->notification( $notificationId );
		if ( null === $notification ) {
			return null;
		}
		$action = null;
		foreach ( $this->store->actions( $notificationId ) as $row ) {
			if ( (string) $row['action_key'] === (string) $actionKey ) {
				$action = $row;
				break;
			}
		}
		if ( null === $action ) {
			$this->audit->append(
				$this->store,
				'action.denied',
				[ 'action_key' => (string) $actionKey, 'reason' => 'unknown_action' ],
				$principalId,
				$notificationId,
				$userId
			);

			return [ 'status' => 'denied', 'reason' => 'unknown_action', 'result' => null ];
		}

		$capability = (string) ( $action['required_capability'] ?? '' );
		if ( '' !== $capability && ! current_user_can( $capability ) ) {
			$this->audit->append(
				$this->store,
				'action.denied',
				[ 'action_key' => (string) $actionKey, 'reason' => 'capability_denied' ],
				$principalId,
				$notificationId,
				$userId
			);

			return [ 'status' => 'denied', 'reason' => 'capability_denied', 'result' => null ];
		}

		if ( 'navigate' === (string) $action['destination_type'] ) {
			$this->audit->append(
				$this->store,
				'action.navigated',
				[ 'action_key' => (string) $actionKey ],
				$principalId,
				$notificationId,
				$userId
			);

			return [ 'status' => 'navigated', 'target' => (string) $action['target'], 'result' => null ];
		}

		$handlerKey = (string) ( $action['handler_key'] ?? '' );
		$handler    = $this->actions->handler( $handlerKey );
		if ( null === $handler ) {
			$this->audit->append(
				$this->store,
				'action.denied',
				[ 'action_key' => (string) $actionKey, 'reason' => 'handler_unavailable' ],
				$principalId,
				$notificationId,
				$userId
			);

			return [ 'status' => 'denied', 'reason' => 'handler_unavailable', 'result' => null ];
		}

		$scope = (string) ( $action['idempotency_scope'] ?? 'actor' );
		$seed  = '' !== (string) $idempotencyKey
			? (string) $idempotencyKey
			: $notificationId . '|' . (string) $actionKey . '|' . ( 'principal' === $scope ? $principalId : $userId );
		$idem = 'act:' . hash( 'sha256', $principalId . '|' . $seed );

		$existing = $this->store->actionExecution( $idem );
		if ( null !== $existing ) {
			return [
				'status' => 'duplicate',
				'result' => $existing['result_json'],
			];
		}

		$request = [
			'principal_id'    => $principalId,
			'user_id'         => $userId,
			'notification_id' => $notificationId,
			'action_key'      => (string) $actionKey,
			'action'          => $action,
			'notification'    => $notification,
			'idempotency_key' => $idem,
		];

		$authorized = false;
		try {
			$authorized = true === $handler->authorize( $request );
		} catch ( \Throwable $error ) {
			$authorized = false;
		}
		if ( ! $authorized ) {
			$this->audit->append(
				$this->store,
				'action.denied',
				[ 'action_key' => (string) $actionKey, 'reason' => 'handler_denied' ],
				$principalId,
				$notificationId,
				$userId
			);

			return [ 'status' => 'denied', 'reason' => 'handler_denied', 'result' => null ];
		}

		try {
			$result = (array) $handler->execute( $request );
		} catch ( \Throwable $error ) {
			$result = [ 'ok' => false, 'result' => null, 'error_code' => 'handler_exception' ];
		}
		$ok = ! empty( $result['ok'] );

		$this->store->addActionExecution(
			[
				'notification_id' => $notificationId,
				'action_key'      => (string) $actionKey,
				'actor_id'        => $userId,
				'principal_id'    => $principalId,
				'idempotency_key' => $idem,
				'status'          => $ok ? 'executed' : 'failed',
				'result_json'     => $result['result'] ?? null,
				'executed_at'     => $this->now(),
			]
		);

		$this->audit->append(
			$this->store,
			$ok ? 'action.executed' : 'action.failed',
			[
				'action_key' => (string) $actionKey,
				'error'      => $ok ? '' : (string) ( $result['error_code'] ?? 'handler_failed' ),
			],
			$principalId,
			$notificationId,
			$userId
		);
		if ( $ok ) {
			$this->store->incrementRollup(
				[
					'principal_id'  => $principalId,
					'day_key'       => substr( $this->now(), 0, 10 ),
					'category_key'  => (string) $notification['category_key'],
					'importance_key'=> (string) $notification['importance_key'],
					'impact_key'    => (string) $notification['impact_key'],
					'channel'       => '*',
					'action_count'  => 1,
				]
			);
		}

		return [
			'status' => $ok ? 'executed' : 'failed',
			'result' => $result['result'] ?? null,
			'error'  => $ok ? '' : (string) ( $result['error_code'] ?? 'handler_failed' ),
		];
	}

	/**
	 * Administrator notification list (Principal-scoped, category-restricted).
	 *
	 * @param int                  $userId
	 * @param int                  $principalId
	 * @param array<string, mixed> $filters
	 * @return array<string, mixed>|null Null = denied.
	 */
	public function adminNotifications( $userId, $principalId, array $filters = [] ) {
		$userId      = (int) $userId;
		$principalId = (int) $principalId;
		if ( ! $this->authorizer->adminAuthorized( $userId, $principalId ) ) {
			return null;
		}
		$filters = $this->sanitizeFilters( $filters );
		if ( ! empty( $filters['category_key'] ) && ! $this->authorizer->categoryAllowed( $userId, $principalId, (string) $filters['category_key'] ) ) {
			return [ 'items' => [], 'total' => 0, 'denied' => true, 'page' => 1, 'per_page' => 50 ];
		}
		$denied = [];
		foreach ( $this->store->categoryAccess( $principalId, $userId ) as $category => $allowed ) {
			if ( ! $allowed ) {
				$denied[] = (string) $category;
			}
		}
		$filters['principal_id']       = $principalId;
		$filters['exclude_categories'] = $denied;
		$items = [];
		foreach ( $this->store->notifications( $filters ) as $row ) {
			$items[] = $this->adminNotificationRow( $row );
		}

		return [
			'items'    => $items,
			'total'    => $this->store->countNotifications( $filters ),
			'page'     => (int) ( $filters['page'] ?? 1 ),
			'per_page' => (int) ( $filters['per_page'] ?? 50 ),
			'denied'   => false,
		];
	}

	/**
	 * Administrator notification detail with recipients, deliveries, attempts
	 * and actions. Cross-Principal ids are indistinguishable from missing ids.
	 *
	 * @param int $userId
	 * @param int $principalId
	 * @param int $notificationId
	 * @return array<string, mixed>|null
	 */
	public function adminNotification( $userId, $principalId, $notificationId ) {
		$userId         = (int) $userId;
		$principalId    = (int) $principalId;
		$notificationId = (int) $notificationId;
		$notification   = $this->store->notification( $notificationId );
		if ( null === $notification || (int) $notification['principal_id'] !== $principalId ) {
			return null;
		}
		if ( ! $this->authorizer->adminAuthorized( $userId, $principalId, (string) $notification['category_key'] ) ) {
			return null;
		}
		$recipients = [];
		foreach ( $this->store->recipients( $notificationId ) as $recipient ) {
			$recipients[] = [
				'id'         => (int) $recipient['id'],
				'user_id'    => (int) $recipient['user_id'],
				'audience'   => (string) $recipient['audience'],
				'read'       => null !== $recipient['read_at'],
				'read_at'    => $recipient['read_at'],
				'basis'      => (string) $recipient['resolution_basis'],
			];
		}
		$deliveries = [];
		foreach ( $this->store->deliveries( $notificationId ) as $delivery ) {
			$attempts = [];
			foreach ( $this->store->deliveryAttempts( (int) $delivery['id'] ) as $attempt ) {
				$attempts[] = [
					'attempt_no' => (int) $attempt['attempt_no'],
					'status'     => (string) $attempt['status'],
					'error_code' => (string) $attempt['error_code'],
					'attempted_at' => (string) $attempt['attempted_at'],
				];
			}
			$deliveries[] = [
				'id'            => (int) $delivery['id'],
				'channel'       => (string) $delivery['channel'],
				'status'        => (string) $delivery['status'],
				'attempt_count' => (int) $delivery['attempt_count'],
				'max_attempts'  => (int) $delivery['max_attempts'],
				'error_code'    => (string) $delivery['last_error_code'],
				'error_message' => (string) $delivery['last_error_message'],
				'attempts'      => $attempts,
			];
		}

		return [
			'notification' => $this->publicNotification( $notification, true ),
			'recipients'   => $recipients,
			'deliveries'   => $deliveries,
			'actions'      => $this->publicActions( $notificationId ),
		];
	}

	/**
	 * Update preferences (admin policy or an individual's own preferences).
	 *
	 * @param int                  $userId
	 * @param int                  $principalId
	 * @param string               $scope      admin|user
	 * @param array<string, mixed> $preference
	 * @return bool
	 */
	public function updatePreferences( $userId, $principalId, $scope, array $preference ) {
		$userId      = (int) $userId;
		$principalId = (int) $principalId;
		$scope       = in_array( (string) $scope, [ 'admin', 'user' ], true ) ? (string) $scope : '';
		if ( '' === $scope || $userId < 1 || $principalId < 1 ) {
			return false;
		}
		if ( 'admin' === $scope && ! $this->authorizer->adminAuthorized( $userId, $principalId ) ) {
			return false;
		}
		if ( 'user' === $scope && ! $this->participantBelongs( $userId, $principalId ) ) {
			return false;
		}
		$category = isset( $preference['category_key'] ) ? (string) $preference['category_key'] : '*';
		$channel  = isset( $preference['channel'] ) ? (string) $preference['channel'] : '*';
		if ( '*' !== $category && null === $this->store->category( $category ) ) {
			return false;
		}
		if ( ! in_array( $channel, [ '*', NotificationDefaults::CHANNEL_IN_APP, NotificationDefaults::CHANNEL_EMAIL ], true ) ) {
			return false;
		}
		$enabled   = ! empty( $preference['enabled'] ) ? 1 : 0;
		$mandatory = 'admin' === $scope && ! empty( $preference['mandatory'] ) ? 1 : 0;
		if ( 'user' === $scope && 0 === $enabled && $this->isMandatory( $principalId, $category, $channel ) ) {
			return false; // Mandatory policy cannot be disabled by a user.
		}
		$saved = $this->store->savePreference(
			[
				'scope'        => $scope,
				'principal_id' => 'admin' === $scope ? $principalId : $principalId,
				'user_id'      => 'user' === $scope ? $userId : 0,
				'category_key' => $category,
				'channel'      => $channel,
				'enabled'      => $enabled,
				'mandatory'    => $mandatory,
				'group_key'    => (string) ( $preference['group_key'] ?? '' ),
				'updated_by'   => $userId,
				'updated_at'   => $this->now(),
			]
		);
		if ( $saved ) {
			$this->audit->append(
				$this->store,
				'preferences.updated',
				[ 'scope' => $scope, 'category' => $category, 'channel' => $channel, 'enabled' => $enabled ],
				$principalId,
				null,
				$userId
			);
		}

		return (bool) $saved;
	}

	/**
	 * Configuration snapshot for the administration screen.
	 *
	 * @param int $userId
	 * @param int $principalId
	 * @return array<string, mixed>|null
	 */
	public function configuration( $userId, $principalId ) {
		$userId      = (int) $userId;
		$principalId = (int) $principalId;
		if ( ! $this->authorizer->adminAuthorized( $userId, $principalId ) ) {
			return null;
		}

		return [
			'importance'  => $this->store->importanceLevels(),
			'impact'      => $this->store->impactLevels(),
			'categories'  => $this->store->categories(),
			'templates'   => $this->store->templates(),
			'retention'   => $this->store->retentionPolicies(),
			'matrix'      => $this->store->retentionMatrix(),
			'preferences' => [
				'admin' => $this->store->preferences( 'admin', $principalId, 0 ),
				'user'  => $this->store->preferences( 'user', $principalId, $userId ),
			],
			'channels'    => $this->store->getSetting( 'channels', NotificationDefaults::channelSettings() ),
			'access'      => $this->store->categoryAccess( $principalId, $userId ),
		];
	}

	/**
	 * Guarded configuration update. Unknown types are refused.
	 *
	 * @param int                  $userId
	 * @param int                  $principalId
	 * @param string               $type
	 * @param array<string, mixed> $payload
	 * @return bool
	 */
	public function updateConfiguration( $userId, $principalId, $type, array $payload ) {
		$userId      = (int) $userId;
		$principalId = (int) $principalId;
		if ( ! $this->authorizer->adminAuthorized( $userId, $principalId ) ) {
			return false;
		}
		$type  = (string) $type;
		$saved = false;
		switch ( $type ) {
			case 'importance':
				$saved = $this->store->saveImportance( $this->pick( $payload, [ 'level_key', 'label_en', 'label_fa', 'rank', 'active', 'visual', 'channel_policy' ] ) );
				break;
			case 'impact':
				$saved = $this->store->saveImpact( $this->pick( $payload, [ 'level_key', 'label_en', 'label_fa', 'rank', 'active' ] ) );
				break;
			case 'category':
				$saved = $this->store->saveCategory( $this->pick( $payload, [ 'category_key', 'label_en', 'label_fa', 'description', 'active', 'group_availability', 'sort_order', 'fields', 'changed_by' ] ) );
				break;
			case 'category_field':
				$saved = $this->store->saveCategoryField(
					(string) ( $payload['category_key'] ?? '' ),
					(string) ( $payload['field_key'] ?? '' ),
					! empty( $payload['approved'] ),
					$userId
				);
				break;
			case 'template':
				$saved = $this->store->saveTemplate( $this->pick( $payload, [ 'importance_key', 'locale', 'title_template', 'body_template', 'active' ] ) );
				break;
			case 'retention_policy':
				$saved = $this->store->saveRetentionPolicy( $this->pick( $payload, [ 'policy_key', 'label_en', 'label_fa', 'duration_days', 'permanent', 'expiry_action', 'active' ] ) );
				break;
			case 'retention_matrix':
				$saved = $this->store->saveRetentionCell(
					(string) ( $payload['importance_key'] ?? '' ),
					(string) ( $payload['impact_key'] ?? '' ),
					(string) ( $payload['policy_key'] ?? '' )
				);
				break;
			case 'channels':
				$settings = $this->store->getSetting( 'channels', NotificationDefaults::channelSettings() );
				$settings = is_array( $settings ) ? $settings : NotificationDefaults::channelSettings();
				$merged   = $this->mergeChannelSettings( $settings, $payload );
				$saved    = $this->store->setSetting( 'channels', $merged );
				break;
			case 'category_access':
				$saved = $this->store->setCategoryAccess(
					$principalId,
					(int) ( $payload['admin_user_id'] ?? 0 ),
					(string) ( $payload['category_key'] ?? '' ),
					! empty( $payload['allowed'] ),
					$userId
				);
				break;
		}
		if ( $saved ) {
			$this->audit->append(
				$this->store,
				'config.updated',
				[ 'type' => $type, 'keys' => array_keys( $payload ) ],
				$principalId,
				null,
				$userId
			);
		}

		return (bool) $saved;
	}

	/**
	 * A participant may only write preferences inside a Principal they are
	 * explicitly associated with or have actually received notifications
	 * under. Possession of a numeric id is not enough.
	 *
	 * @param int $userId
	 * @param int $principalId
	 * @return bool
	 */
	private function participantBelongs( $userId, $principalId ) {
		if ( $this->authorizer->adminAuthorized( $userId, $principalId ) ) {
			return true;
		}
		$audiences = [
			NotificationDefaults::AUDIENCE_REPRESENTATIVE,
			NotificationDefaults::AUDIENCE_MARKETER,
			NotificationDefaults::AUDIENCE_PRINCIPAL,
			NotificationDefaults::AUDIENCE_VENDOR,
			NotificationDefaults::AUDIENCE_ADMIN,
		];
		$rows = $this->store->recipientNotifications( (int) $userId, (int) $principalId, $audiences, [ 'page' => 1, 'per_page' => 1 ] );
		if ( ! empty( $rows ) ) {
			return true;
		}

		// A controller that already resolved identity + Principal through the
		// accepted pipeline may register a request-scoped validator. It is
		// never persisted and never accepts a client-supplied flag.
		if ( is_callable( $this->participantValidator ) ) {
			return (bool) call_user_func( $this->participantValidator, (int) $userId, (int) $principalId );
		}

		return false;
	}

	/**
	 * @param array<string, mixed> $notification
	 * @param bool                 $detail
	 * @return array<string, mixed>
	 */
	private function publicNotification( array $notification, $detail = false ) {
		$row = [
			'id'              => (int) $notification['id'],
			'event_id'        => (string) $notification['event_id'],
			'event_name'      => (string) $notification['event_name'],
			'source_module'   => (string) $notification['source_module'],
			'category_key'    => (string) $notification['category_key'],
			'importance_key'  => (string) $notification['importance_key'],
			'impact_key'      => (string) $notification['impact_key'],
			'status'          => (string) $notification['status'],
			'title_en'        => (string) $notification['title_en'],
			'body_en'         => (string) $notification['body_en'],
			'title_fa'        => (string) $notification['title_fa'],
			'body_fa'         => (string) $notification['body_fa'],
			'created_at'      => (string) $notification['created_at'],
			'retention_band'  => (string) $notification['retention_band'],
			'expires_at'      => $notification['expires_at'],
			'principal_id'    => (int) $notification['principal_id'],
		];
		if ( $detail ) {
			$row['classification'] = $notification['classification_snapshot'];
			$row['origin']         = $notification['origin_snapshot'];
			$row['payload']        = $notification['payload_snapshot'];
		}

		return $row;
	}

	/**
	 * @param int $notificationId
	 * @return array<int, array<string, mixed>>
	 */
	private function publicActions( $notificationId ) {
		$out = [];
		foreach ( $this->store->actions( (int) $notificationId ) as $action ) {
			$out[] = [
				'action_key'       => (string) $action['action_key'],
				'label_en'         => (string) $action['label_en'],
				'label_fa'         => (string) $action['label_fa'],
				'destination_type' => (string) $action['destination_type'],
				'target'           => (string) $action['target'],
			];
		}

		return $out;
	}

	/**
	 * @param array<string, mixed> $notification
	 * @return array<string, mixed>
	 */
	private function adminNotificationRow( array $notification ) {
		$row = $this->publicNotification( $notification );
		$row['recipient_count'] = count( $this->store->recipients( (int) $notification['id'] ) );
		$row['delivery_count']  = count( $this->store->deliveries( (int) $notification['id'] ) );

		return $row;
	}

	/**
	 * @param string[] $audiences
	 * @return string[]
	 */
	private function sanitizeAudiences( array $audiences ) {
		$allowed = [
			NotificationDefaults::AUDIENCE_REPRESENTATIVE,
			NotificationDefaults::AUDIENCE_MARKETER,
			NotificationDefaults::AUDIENCE_PRINCIPAL,
			NotificationDefaults::AUDIENCE_VENDOR,
			NotificationDefaults::AUDIENCE_ADMIN,
		];

		return array_values( array_unique( array_intersect( array_map( 'strval', $audiences ), $allowed ) ) );
	}

	/**
	 * @param array<string, mixed> $filters
	 * @return array<string, mixed>
	 */
	private function sanitizeFilters( array $filters ) {
		$out = [];
		foreach ( [ 'category_key', 'importance_key', 'impact_key', 'retention_policy_key', 'source_module', 'search', 'date_from', 'date_to' ] as $key ) {
			if ( isset( $filters[ $key ] ) && '' !== (string) $filters[ $key ] ) {
				$out[ $key ] = (string) $filters[ $key ];
			}
		}
		/*
		 * The administration list exposes a lifecycle filter. Dropping it here
		 * made the UI's category/search filters work while the status selector
		 * silently returned every row (archived/deleted included). Only the
		 * three approved lifecycle values are forwarded; anything else is
		 * ignored rather than passed to the store.
		 */
		if ( isset( $filters['status'] ) && ! is_array( $filters['status'] ) ) {
			$status = (string) $filters['status'];
			if ( in_array( $status, [ 'active', 'archived', 'deleted' ], true ) ) {
				$out['status'] = $status;
			}
		}
		$out['page']       = max( 1, (int) ( $filters['page'] ?? 1 ) );
		$out['per_page']   = max( 1, min( 200, (int) ( $filters['per_page'] ?? 50 ) ) );
		$out['unread_only'] = ! empty( $filters['unread_only'] );

		return $out;
	}

	/**
	 * @param int    $principalId
	 * @param string $category
	 * @param string $channel
	 * @return bool
	 */
	private function isMandatory( $principalId, $category, $channel ) {
		foreach ( $this->store->preferences( 'admin', (int) $principalId, 0 ) as $row ) {
			if ( empty( $row['mandatory'] ) ) {
				continue;
			}
			if ( $this->preferenceMatches( $row, $category, $channel ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * @param array<string, mixed> $payload
	 * @param string[]             $keys
	 * @return array<string, mixed>
	 */
	private function pick( array $payload, array $keys ) {
		$out = [];
		foreach ( $keys as $key ) {
			if ( array_key_exists( $key, $payload ) ) {
				$out[ $key ] = $payload[ $key ];
			}
		}

		return $out;
	}

	/**
	 * @param array<string, mixed> $current
	 * @param array<string, mixed> $payload
	 * @return array<string, mixed>
	 */
	private function mergeChannelSettings( array $current, array $payload ) {
		$merged = $current;
		foreach ( [ 'in_app', 'email' ] as $channel ) {
			if ( isset( $payload[ $channel ] ) && is_array( $payload[ $channel ] ) ) {
				$merged[ $channel ] = array_merge(
					is_array( $merged[ $channel ] ?? null ) ? $merged[ $channel ] : [],
					[
						'enabled'  => ! empty( $payload[ $channel ]['enabled'] ) ? true : false,
						'provider' => 'email' === $channel ? WpMailEmailProvider::KEY : 'core.in_app',
					]
				);
			}
		}
		if ( isset( $payload['retry'] ) && is_array( $payload['retry'] ) ) {
			$merged['retry'] = [
				'max_attempts'     => max( 1, min( 10, (int) ( $payload['retry']['max_attempts'] ?? 3 ) ) ),
				'interval_seconds' => max( 30, min( 86400, (int) ( $payload['retry']['interval_seconds'] ?? 300 ) ) ),
			];
		}

		return $merged;
	}
}
