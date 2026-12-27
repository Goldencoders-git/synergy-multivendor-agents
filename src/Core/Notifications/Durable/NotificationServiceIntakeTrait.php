<?php
/**
 * Notification intake: validation, classification, rendering, persistence,
 * recipient assignment and durable intent (P9-LC-01…07).
 *
 * @package SMA\Core\Notifications\Durable
 */

namespace SMA\Core\Notifications\Durable;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

trait NotificationServiceIntakeTrait {

	/**
	 * Publish one immutable notification event.
	 *
	 * @param NotificationEvent $event
	 * @return array<string, mixed> Receipt.
	 */
	public function publish( NotificationEvent $event ) {
		$now      = $this->now();
		$eventKey = $event->canonicalKey();

		$existing = $this->store->notificationByEventKey( $eventKey );
		if ( null !== $existing ) {
			return [
				'status'          => 'duplicate',
				'reason'          => '',
				'notification_id' => (int) $existing['id'],
				'recipient_count' => count( $this->store->recipients( (int) $existing['id'] ) ),
				'delivery_count'  => count( $this->store->deliveries( (int) $existing['id'] ) ),
			];
		}

		$principal = $this->authorizer->principal( $event->principalId() );
		if ( null === $principal || ! $principal->isActive() ) {
			$this->audit->append(
				$this->store,
				'event.rejected',
				[ 'reason' => 'principal_unavailable', 'event_name' => $event->eventName() ],
				$event->principalId(),
				null,
				$event->actorId()
			);

			return $this->failure( 'principal_unavailable' );
		}

		$this->audit->append(
			$this->store,
			'event.received',
			[ 'event_name' => $event->eventName(), 'version' => $event->version(), 'source_module' => $event->sourceModule() ],
			$event->principalId(),
			null,
			$event->actorId()
		);

		$configError = $this->validateClassification( $event );
		if ( '' !== $configError ) {
			$this->audit->append( $this->store, 'event.rejected', [ 'reason' => $configError ], $event->principalId(), null, $event->actorId() );

			return $this->failure( $configError );
		}

		$payloadError = $this->validatePayload( $event );
		if ( '' !== $payloadError ) {
			$this->audit->append( $this->store, 'event.rejected', [ 'reason' => $payloadError ], $event->principalId(), null, $event->actorId() );

			return $this->failure( $payloadError );
		}

		$retention = $this->retention->resolve( $event->importanceKey(), $event->impactKey(), $event->overridePolicyKey(), $now );
		if ( null === $retention ) {
			$this->audit->append( $this->store, 'retention.unresolved', [], $event->principalId(), null, $event->actorId() );

			return $this->failure( 'retention_unresolved' );
		}

		$content = $this->renderContent( $event );
		if ( null === $content ) {
			$this->audit->append( $this->store, 'event.rejected', [ 'reason' => 'render_failed' ], $event->principalId(), null, $event->actorId() );

			return $this->failure( 'render_failed' );
		}

		$recipients = $this->recipients->resolve( $event, $principal );
		if ( empty( $recipients ) ) {
			$this->audit->append(
				$this->store,
				'recipient.denied',
				[ 'reason' => 'no_authoritative_recipient', 'category' => $event->categoryKey() ],
				$event->principalId(),
				null,
				$event->actorId()
			);

			return $this->failure( 'no_recipients' );
		}

		$notificationId = $this->store->createNotification(
			[
				'event_id'               => $event->eventId(),
				'event_key'              => $eventKey,
				'event_name'             => $event->eventName(),
				'event_version'          => $event->version(),
				'source_module'          => $event->sourceModule(),
				'principal_id'           => $event->principalId(),
				'principal_snapshot'     => $this->encodeJson(
					[
						'key'     => $principal->key(),
						'type'    => $principal->type(),
						'label'   => $principal->label(),
						'site_id' => $principal->siteId(),
					]
				),
				'category_key'           => $event->categoryKey(),
				'importance_key'         => $event->importanceKey(),
				'impact_key'             => $event->impactKey(),
				'classification_snapshot'=> $event->classificationSnapshot(),
				'retention_policy_key'   => $retention['policy_key'],
				'retention_band'         => $retention['retention_band'],
				'retention_days'         => $retention['retention_days'],
				'retention_permanent'    => $retention['retention_permanent'],
				'retention_action'       => $retention['retention_action'],
				'expires_at'             => $retention['expires_at'],
				'status'                 => NotificationDefaults::STATUS_ACTIVE,
				'title_en'               => $content['en']['title'],
				'body_en'                => $content['en']['body'],
				'title_fa'               => $content['fa']['title'],
				'body_fa'                => $content['fa']['body'],
				'payload_snapshot'       => $event->context(),
				'origin_snapshot'        => $event->originSnapshot(),
				'actor_id'               => $event->actorId(),
				'created_at'             => $now,
				'updated_at'             => $now,
			]
		);

		if ( $notificationId < 1 ) {
			$existing = $this->store->notificationByEventKey( $eventKey );
			if ( null !== $existing ) {
				return [
					'status'          => 'duplicate',
					'reason'          => '',
					'notification_id' => (int) $existing['id'],
					'recipient_count' => count( $this->store->recipients( (int) $existing['id'] ) ),
					'delivery_count'  => count( $this->store->deliveries( (int) $existing['id'] ) ),
				];
			}
			$this->audit->append( $this->store, 'notification.persist_failed', [], $event->principalId(), null, $event->actorId() );

			return $this->failure( 'persist_failed' );
		}

		$recipientIds = [];
		foreach ( $recipients as $recipient ) {
			$recipientIds[] = $this->store->addRecipient(
				[
					'notification_id'       => $notificationId,
					'principal_id'          => (int) $recipient['principal_id'],
					'user_id'               => (int) $recipient['user_id'],
					'audience'              => (string) $recipient['audience'],
					'resolution_basis'      => (string) $recipient['resolution_basis'],
					'relationship_snapshot' => $recipient['relationship_snapshot'],
					'created_at'            => $now,
					'updated_at'            => $now,
				]
			);
		}

		$actions = $this->persistActions( $notificationId, $event, $principal->id(), $event->actorId() );

		$channelKeys = $this->channelKeys( $event );
		$deliveryIds = [];
		foreach ( $this->store->recipients( $notificationId ) as $recipient ) {
			foreach ( $channelKeys as $channelKey ) {
				if ( ! $this->preferenceEnabled( $principal->id(), (int) $recipient['user_id'], $event->categoryKey(), $channelKey ) ) {
					continue;
				}
				$deliveryId = $this->store->addDelivery(
					[
						'notification_id' => $notificationId,
						'recipient_id'    => (int) $recipient['id'],
						'principal_id'    => $principal->id(),
						'channel'         => $channelKey,
						'provider_key'    => $this->providerKey( $channelKey ),
						'status'          => 'pending',
						'attempt_count'   => 0,
						'max_attempts'    => $this->maxAttempts(),
						'read_state'      => NotificationDefaults::CHANNEL_EMAIL === $channelKey ? 'unknown' : 'unread',
						'created_at'      => $now,
						'updated_at'      => $now,
					]
				);
				if ( $deliveryId > 0 ) {
					$deliveryIds[] = $deliveryId;
					$this->queue->enqueueDelivery( $notificationId, $deliveryId, $principal->id() );
				}
			}
		}

		$this->audit->append(
			$this->store,
			'notification.generated',
			[
				'category'    => $event->categoryKey(),
				'importance'  => $event->importanceKey(),
				'impact'      => $event->impactKey(),
				'recipients'  => count( $recipientIds ),
				'actions'     => count( $actions ),
			],
			$principal->id(),
			$notificationId,
			$event->actorId()
		);
		$this->audit->append(
			$this->store,
			'retention.resolved',
			[
				'policy'    => $retention['policy_key'],
				'band'      => $retention['retention_band'],
				'permanent' => $retention['retention_permanent'],
			],
			$principal->id(),
			$notificationId,
			$event->actorId()
		);
		$this->audit->append(
			$this->store,
			'recipient.resolved',
			[ 'count' => count( $recipientIds ), 'basis' => 'authoritative_resolution' ],
			$principal->id(),
			$notificationId,
			$event->actorId()
		);
		$this->audit->append(
			$this->store,
			'delivery.queued',
			[ 'count' => count( $deliveryIds ) ],
			$principal->id(),
			$notificationId,
			$event->actorId()
		);
		$this->store->incrementRollup(
			[
				'principal_id'    => $principal->id(),
				'day_key'         => substr( $now, 0, 10 ),
				'category_key'    => $event->categoryKey(),
				'importance_key'  => $event->importanceKey(),
				'impact_key'      => $event->impactKey(),
				'channel'         => '*',
				'generated_count' => 1,
			]
		);

		return [
			'status'          => 'accepted',
			'reason'          => '',
			'notification_id' => $notificationId,
			'recipient_count' => count( $recipientIds ),
			'delivery_count'  => count( $deliveryIds ),
			'retention'       => $retention,
		];
	}

	/**
	 * @param NotificationEvent $event
	 * @return string Empty when valid.
	 */
	private function validateClassification( NotificationEvent $event ) {
		$category = $this->store->category( $event->categoryKey() );
		if ( null === $category || empty( $category['active'] ) ) {
			return 'category_unavailable';
		}
		$importanceFound = false;
		foreach ( $this->store->importanceLevels() as $row ) {
			if ( (string) $row['level_key'] === $event->importanceKey() && ! empty( $row['active'] ) ) {
				$importanceFound = true;
				break;
			}
		}
		if ( ! $importanceFound ) {
			return 'importance_unavailable';
		}
		$impactFound = false;
		foreach ( $this->store->impactLevels() as $row ) {
			if ( (string) $row['level_key'] === $event->impactKey() && ! empty( $row['active'] ) ) {
				$impactFound = true;
				break;
			}
		}
		if ( ! $impactFound ) {
			return 'impact_unavailable';
		}

		$versionSupported = false;
		$nameFound        = false;
		foreach ( $this->events->definitions() as $definition ) {
			if ( (string) $definition->name() === $event->eventName() ) {
				$nameFound = true;
				if ( (string) $definition->version() === $event->version() ) {
					$versionSupported = true;
				}
			}
		}
		if ( $nameFound && ! $versionSupported ) {
			return 'event_version_unsupported';
		}

		return '';
	}

	/**
	 * Payload/placeholder allow-list (P9-PO-29 / P9-SEC-13).
	 *
	 * @param NotificationEvent $event
	 * @return string Empty when valid.
	 */
	private function validatePayload( NotificationEvent $event ) {
		$allowed = [];
		foreach ( NotificationDefaults::universalFields() as $field ) {
			$allowed[ $field ] = true;
		}
		foreach ( $this->store->categoryFields( $event->categoryKey() ) as $field ) {
			$allowed[ $field ] = true;
		}
		$contexts = [ $event->context() ];
		foreach ( $event->contextByLocale() as $localeContext ) {
			$contexts[] = $localeContext;
		}
		foreach ( $contexts as $context ) {
			foreach ( $context as $key => $value ) {
				$key = (string) $key;
				if ( in_array( $key, NotificationDefaults::prohibitedFields(), true ) ) {
					return 'prohibited_field';
				}
				if ( ! isset( $allowed[ $key ] ) ) {
					return 'unknown_field';
				}
				if ( is_array( $value ) || is_object( $value ) || is_resource( $value ) ) {
					return 'invalid_field_value';
				}
			}
			foreach ( [ 'title', 'message' ] as $required ) {
				if ( ! isset( $context[ $required ] ) || '' === trim( (string) $context[ $required ] ) ) {
					return 'missing_' . $required;
				}
			}
		}

		return '';
	}

	/**
	 * Render both locales from the same template snapshot.
	 *
	 * @param NotificationEvent $event
	 * @return array<string, array{title: string, body: string}>|null
	 */
	private function renderContent( NotificationEvent $event ) {
		$context = $event->context();
		if ( ! isset( $context['site_name'] ) && function_exists( 'get_bloginfo' ) ) {
			$context['site_name'] = (string) get_bloginfo( 'name' );
		}
		$byLocale = $event->contextByLocale();
		$out      = [];
		foreach ( [ 'en', 'fa' ] as $locale ) {
			$localeContext = isset( $byLocale[ $locale ] )
				? array_merge( $context, $byLocale[ $locale ] )
				: $context;
			$rendered = $this->renderer->render( $event->importanceKey(), $event->categoryKey(), $locale, $localeContext );
			if ( null === $rendered ) {
				return null;
			}
			$out[ $locale ] = $rendered;
		}

		return $out;
	}

	/**
	 * @param int               $notificationId
	 * @param NotificationEvent $event
	 * @param int               $principalId
	 * @param int               $actorId
	 * @return string[] Persisted action keys.
	 */
	private function persistActions( $notificationId, NotificationEvent $event, $principalId, $actorId ) {
		$persisted = [];
		foreach ( $event->actions() as $action ) {
			if ( ! is_array( $action ) ) {
				continue;
			}
			$key = isset( $action['action_key'] ) ? (string) $action['action_key'] : '';
			if ( '' === $key || preg_match( '/[^a-zA-Z0-9_.\-]/', $key ) ) {
				continue;
			}
			$destination = isset( $action['destination_type'] ) ? (string) $action['destination_type'] : 'navigate';
			if ( ! in_array( $destination, [ 'navigate', 'operation' ], true ) ) {
				continue;
			}
			$handlerKey = isset( $action['handler_key'] ) ? (string) $action['handler_key'] : '';
			if ( 'operation' === $destination && null === $this->actions->handler( $handlerKey ) ) {
				$this->audit->append(
					$this->store,
					'action.registration_denied',
					[ 'action_key' => $key, 'reason' => 'handler_not_registered' ],
					$principalId,
					$notificationId,
					$actorId
				);
				continue;
			}
			$target = isset( $action['target'] ) ? (string) $action['target'] : '';
			if ( 'navigate' === $destination && ! $this->safeTarget( $target ) ) {
				continue;
			}
			$id = $this->store->addAction(
				[
					'notification_id'     => (int) $notificationId,
					'action_key'          => $key,
					'label_en'            => (string) ( $action['label_en'] ?? $key ),
					'label_fa'            => (string) ( $action['label_fa'] ?? $key ),
					'destination_type'    => $destination,
					'target'              => $target,
					'required_capability' => (string) ( $action['required_capability'] ?? '' ),
					'handler_key'         => $handlerKey,
					'idempotency_scope'   => (string) ( $action['idempotency_scope'] ?? 'actor' ),
					'created_at'          => $this->now(),
				]
			);
			if ( $id > 0 ) {
				$persisted[] = $key;
			}
		}

		return $persisted;
	}

	/**
	 * @param string $target
	 * @return bool
	 */
	private function safeTarget( $target ) {
		if ( '' === trim( $target ) ) {
			return false;
		}
		if ( 0 === strpos( $target, '/' ) ) {
			return true;
		}
		$scheme = strtolower( (string) parse_url( $target, PHP_URL_SCHEME ) );

		return in_array( $scheme, [ 'http', 'https' ], true );
	}

	/**
	 * @param NotificationEvent $event
	 * @return string[]
	 */
	private function channelKeys( NotificationEvent $event ) {
		$requested = $event->channels();
		$settings  = $this->store->getSetting( 'channels', NotificationDefaults::channelSettings() );
		$enabled   = [];
		if ( is_array( $settings ) ) {
			foreach ( $settings as $key => $config ) {
				if ( in_array( (string) $key, [ 'in_app', 'email' ], true ) && ! empty( $config['enabled'] ) ) {
					$enabled[] = (string) $key;
				}
			}
		}
		if ( empty( $requested ) ) {
			$requested = $enabled;
		}
		$out = [];
		foreach ( $requested as $key ) {
			$key = (string) $key;
			if ( in_array( $key, $enabled, true ) && null !== $this->channels->channel( $key ) ) {
				$out[] = $key;
			}
		}

		return array_values( array_unique( $out ) );
	}

	/**
	 * @param string $channelKey
	 * @return string
	 */
	private function providerKey( $channelKey ) {
		$settings = $this->store->getSetting( 'channels', NotificationDefaults::channelSettings() );
		if ( is_array( $settings ) && isset( $settings[ $channelKey ]['provider'] ) ) {
			return (string) $settings[ $channelKey ]['provider'];
		}

		return NotificationDefaults::CHANNEL_EMAIL === $channelKey ? WpMailEmailProvider::KEY : 'core.in_app';
	}

	/** @return int */
	private function maxAttempts() {
		$settings = $this->store->getSetting( 'channels', NotificationDefaults::channelSettings() );
		if ( is_array( $settings ) && isset( $settings['retry']['max_attempts'] ) ) {
			return max( 1, (int) $settings['retry']['max_attempts'] );
		}

		return 3;
	}

	/**
	 * @param mixed $value
	 * @return string
	 */
	private function encodeJson( $value ) {
		$encoded = json_encode( $value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );

		return false === $encoded ? '{}' : $encoded;
	}
}
