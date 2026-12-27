<?php
/**
 * Immutable notification event value object (P9-EVT-01/P9-API-02).
 *
 * Modules publish this typed event through the central service. A recipient
 * list can never bypass authoritative resolution: the optional audience/user
 * hint is validated against Principal/relationship records before it becomes
 * a recipient assignment.
 *
 * @package SMA\Core\Notifications\Durable
 */

namespace SMA\Core\Notifications\Durable;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class NotificationEvent {

	/** @var string */
	private $eventId;
	/** @var string */
	private $eventName;
	/** @var string */
	private $version;
	/** @var string */
	private $sourceModule;
	/** @var int */
	private $principalId;
	/** @var string */
	private $occurredAt;
	/** @var int */
	private $actorId;
	/** @var string */
	private $categoryKey;
	/** @var string */
	private $importanceKey;
	/** @var string */
	private $impactKey;
	/** @var array<string, mixed> */
	private $context;
	/** @var array<string, array<string, mixed>> */
	private $contextByLocale = [];
	/** @var array<int, array<string, mixed>> */
	private $actions;
	/** @var string[] */
	private $audiences;
	/** @var int */
	private $recipientUserId;
	/** @var int[] */
	private $recipientUserIds = [];
	/** @var string|null */
	private $overridePolicyKey;
	/** @var string */
	private $idempotencyKey;
	/** @var array<string, mixed> */
	private $resourceRefs;
	/** @var string[] */
	private $channels;

	/**
	 * @param array<string, mixed> $data
	 * @throws \InvalidArgumentException
	 */
	public function __construct( array $data ) {
		$this->eventId           = trim( (string) ( $data['event_id'] ?? '' ) );
		$this->eventName         = trim( (string) ( $data['event_name'] ?? '' ) );
		$this->version           = trim( (string) ( $data['version'] ?? '1' ) );
		$this->sourceModule      = trim( (string) ( $data['source_module'] ?? '' ) );
		$this->principalId       = (int) ( $data['principal_id'] ?? 0 );
		$this->occurredAt        = (string) ( $data['occurred_at'] ?? gmdate( 'Y-m-d H:i:s' ) );
		$this->actorId           = (int) ( $data['actor_id'] ?? 0 );
		$this->categoryKey       = trim( (string) ( $data['category_key'] ?? '' ) );
		$this->importanceKey     = trim( (string) ( $data['importance_key'] ?? '' ) );
		$this->impactKey         = trim( (string) ( $data['impact_key'] ?? '' ) );
		$this->context           = isset( $data['context'] ) && is_array( $data['context'] ) ? $data['context'] : [];
		$this->contextByLocale   = [];
		if ( isset( $data['context_by_locale'] ) && is_array( $data['context_by_locale'] ) ) {
			foreach ( [ 'en', 'fa' ] as $locale ) {
				if ( isset( $data['context_by_locale'][ $locale ] ) && is_array( $data['context_by_locale'][ $locale ] ) ) {
					$this->contextByLocale[ $locale ] = $data['context_by_locale'][ $locale ];
				}
			}
		}
		$this->actions           = isset( $data['actions'] ) && is_array( $data['actions'] ) ? $data['actions'] : [];
		$this->audiences         = isset( $data['audiences'] ) && is_array( $data['audiences'] )
			? array_values( array_unique( array_filter( array_map( 'strval', $data['audiences'] ) ) ) )
			: [];
		$this->recipientUserId   = (int) ( $data['recipient_user_id'] ?? 0 );
		$this->recipientUserIds  = isset( $data['recipient_user_ids'] ) && is_array( $data['recipient_user_ids'] )
			? array_values( array_unique( array_filter( array_map( 'intval', $data['recipient_user_ids'] ) ) ) )
			: [];
		$this->overridePolicyKey = isset( $data['override_policy_key'] ) && '' !== (string) $data['override_policy_key']
			? (string) $data['override_policy_key']
			: null;
		$this->idempotencyKey    = trim( (string) ( $data['idempotency_key'] ?? '' ) );
		$this->resourceRefs      = isset( $data['resource_refs'] ) && is_array( $data['resource_refs'] ) ? $data['resource_refs'] : [];
		$this->channels          = isset( $data['channels'] ) && is_array( $data['channels'] )
			? array_values( array_unique( array_filter( array_map( 'strval', $data['channels'] ) ) ) )
			: [];

		if ( '' === $this->eventId || '' === $this->eventName || '' === $this->sourceModule ) {
			throw new \InvalidArgumentException( 'Notification event requires event_id, event_name and source_module.' );
		}
		if ( $this->principalId < 1 ) {
			throw new \InvalidArgumentException( 'Notification event requires an explicit principal_id.' );
		}
		if ( '' === $this->categoryKey || '' === $this->importanceKey || '' === $this->impactKey ) {
			throw new \InvalidArgumentException( 'Notification event requires category, importance and impact.' );
		}
		if ( preg_match( '/[^a-zA-Z0-9_.\-]/', $this->eventName ) ) {
			throw new \InvalidArgumentException( 'Notification event name is invalid.' );
		}
	}

	/**
	 * Canonical duplicate-prevention key (event identity + module + version
	 * + Principal). Stable across retries and producer replays.
	 *
	 * @return string
	 */
	public function canonicalKey() {
		$seed = $this->idempotencyKey !== ''
			? $this->idempotencyKey
			: $this->eventId;

		return 'evt:' . hash(
			'sha256',
			implode( '|', [ $this->sourceModule, $this->eventName, $this->version, (string) $this->principalId, $seed ] )
		);
	}

	/** @return string */
	public function eventId() {
		return $this->eventId;
	}

	/** @return string */
	public function eventName() {
		return $this->eventName;
	}

	/** @return string */
	public function version() {
		return $this->version;
	}

	/** @return string */
	public function sourceModule() {
		return $this->sourceModule;
	}

	/** @return int */
	public function principalId() {
		return $this->principalId;
	}

	/** @return string */
	public function occurredAt() {
		return $this->occurredAt;
	}

	/** @return int */
	public function actorId() {
		return $this->actorId;
	}

	/** @return string */
	public function categoryKey() {
		return $this->categoryKey;
	}

	/** @return string */
	public function importanceKey() {
		return $this->importanceKey;
	}

	/** @return string */
	public function impactKey() {
		return $this->impactKey;
	}

	/** @return array<string, mixed> */
	public function context() {
		return $this->context;
	}

	/** @return array<string, array<string, mixed>> */
	public function contextByLocale() {
		return $this->contextByLocale;
	}

	/** @return array<int, array<string, mixed>> */
	public function actions() {
		return $this->actions;
	}

	/** @return string[] */
	public function audiences() {
		return $this->audiences;
	}

	/** @return int */
	public function recipientUserId() {
		return $this->recipientUserId;
	}

	/** @return int[] */
	public function recipientUserIds() {
		return $this->recipientUserIds;
	}

	/** @return string|null */
	public function overridePolicyKey() {
		return $this->overridePolicyKey;
	}

	/** @return string */
	public function idempotencyKey() {
		return $this->idempotencyKey;
	}

	/** @return array<string, mixed> */
	public function resourceRefs() {
		return $this->resourceRefs;
	}

	/** @return string[] */
	public function channels() {
		return $this->channels;
	}

	/**
	 * Snapshot persisted on the notification: origin evidence without secrets.
	 *
	 * @return array<string, mixed>
	 */
	public function originSnapshot() {
		return [
			'event_id'      => $this->eventId,
			'event_name'    => $this->eventName,
			'version'       => $this->version,
			'source_module' => $this->sourceModule,
			'occurred_at'   => $this->occurredAt,
			'actor_id'      => $this->actorId,
			'resource_refs' => $this->resourceRefs,
			'idempotency'   => $this->idempotencyKey,
		];
	}

	/**
	 * Classification snapshot (reproducible retention/content decision).
	 *
	 * @return array<string, mixed>
	 */
	public function classificationSnapshot() {
		return [
			'category_key'   => $this->categoryKey,
			'importance_key' => $this->importanceKey,
			'impact_key'     => $this->impactKey,
			'override'       => $this->overridePolicyKey,
		];
	}
}
