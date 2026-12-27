<?php
/**
 * Central durable notification service (P9-ENG-01…06; ER-01).
 *
 * One engine handles event intake, classification, recipient resolution,
 * safe rendering, persistence, exactly-one retention, per-channel delivery,
 * read state, actions, retries, audit and analytics. Business modules only
 * publish typed events; they never implement their own notification system.
 *
 * @package SMA\Core\Notifications\Durable
 */

namespace SMA\Core\Notifications\Durable;

use SMA\Commercial\Shared\CommercialGateway;
use SMA\Core\Principal\PrincipalAccessService;
use SMA\Core\Principal\PrincipalRepositoryInterface;
use SMA\Core\Principal\WpPrincipalRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/NotificationServiceIntakeTrait.php';
require_once __DIR__ . '/NotificationServiceDeliveryTrait.php';
require_once __DIR__ . '/NotificationServiceReadTrait.php';

final class NotificationService implements NotificationJobProcessorInterface {

	use NotificationServiceIntakeTrait;
	use NotificationServiceDeliveryTrait;
	use NotificationServiceReadTrait;

	/** @var NotificationStoreInterface */
	private $store;
	/** @var NotificationAuthorizer */
	private $authorizer;
	/** @var RecipientResolver */
	private $recipients;
	/** @var RetentionResolver */
	private $retention;
	/** @var TemplateRenderer */
	private $renderer;
	/** @var AuditTrail */
	private $audit;
	/** @var ChannelRegistry */
	private $channels;
	/** @var NotificationQueue */
	private $queue;
	/** @var EventRegistry */
	private $events;
	/** @var ActionRegistry */
	private $actions;
	/** @var callable */
	private $userEmail;
	/** @var callable */
	private $clock;
	/** @var VendorSurfaceResolver */
	private $vendorSurface;
	/** @var callable|null fn(int $campaignId): array */
	private $bulkProcessor;

	/** @var callable|null fn(int $userId, int $principalId): bool */
	private $participantValidator;

	/**
	 * @param NotificationStoreInterface|null   $store
	 * @param PrincipalRepositoryInterface|null $principals
	 * @param CommercialGateway|null            $gateway
	 * @param ChannelRegistry|null              $channels
	 * @param EventRegistry|null                $events
	 * @param ActionRegistry|null               $actions
	 * @param callable|null                     $userEmail fn(int): string
	 * @param callable|null                     $clock     fn(): string UTC datetime
	 * @param callable|null                     $vendorUsers fn(Principal): int[]
	 */
	public function __construct(
		NotificationStoreInterface $store = null,
		PrincipalRepositoryInterface $principals = null,
		CommercialGateway $gateway = null,
		ChannelRegistry $channels = null,
		EventRegistry $events = null,
		ActionRegistry $actions = null,
		$userEmail = null,
		$clock = null,
		$vendorUsers = null
	) {
		$this->store      = $store instanceof NotificationStoreInterface ? $store : new WpNotificationStore();
		$principals       = $principals instanceof PrincipalRepositoryInterface ? $principals : new WpPrincipalRepository();
		$this->authorizer = new NotificationAuthorizer( $principals, $this->store );
		$this->recipients = new RecipientResolver( $principals, $gateway, $vendorUsers );
		$this->retention  = new RetentionResolver( $this->store );
		$this->renderer   = new TemplateRenderer( $this->store );
		$this->audit      = new AuditTrail();
		$this->channels   = $channels instanceof ChannelRegistry ? $channels : new ChannelRegistry();
		$this->events     = $events instanceof EventRegistry ? $events : new EventRegistry();
		$this->actions    = $actions instanceof ActionRegistry ? $actions : new ActionRegistry();
		$this->queue      = new NotificationQueue( $this->store );
		$this->userEmail  = is_callable( $userEmail ) ? $userEmail : static function ( $userId ) {
			if ( function_exists( 'get_userdata' ) ) {
				$user = get_userdata( (int) $userId );
				if ( $user && isset( $user->user_email ) ) {
					return (string) $user->user_email;
				}
			}

			return '';
		};
		$this->clock = is_callable( $clock ) ? $clock : static function () {
			return gmdate( 'Y-m-d H:i:s' );
		};
		$this->vendorSurface = new VendorSurfaceResolver();
		if ( empty( $this->channels->keys() ) ) {
			$this->channels->registerCoreDefaults();
		}
	}

	/** @return NotificationStoreInterface */
	public function store() {
		return $this->store;
	}

	/** @return NotificationAuthorizer */
	public function authorizer() {
		return $this->authorizer;
	}

	/** @return EventRegistry */
	public function events() {
		return $this->events;
	}

	/** @return ActionRegistry */
	public function actions() {
		return $this->actions;
	}

	/** @return ChannelRegistry */
	public function channels() {
		return $this->channels;
	}

	/** @return NotificationQueue */
	public function queue() {
		return $this->queue;
	}

	/** @return AuditTrail */
	public function auditTrail() {
		return $this->audit;
	}

	/** @return VendorSurfaceResolver */
	public function vendorSurface() {
		return $this->vendorSurface;
	}

	/**
	 * Register the bulk executor (composition seam; avoids a circular
	 * constructor dependency while keeping bulk on the same engine).
	 *
	 * @param callable|null $processor fn(int $campaignId): array
	 * @return void
	 */
	public function setBulkProcessor( $processor ) {
		$this->bulkProcessor = is_callable( $processor ) ? $processor : null;
	}

	/** @return callable|null */
	public function bulkProcessor() {
		return $this->bulkProcessor;
	}

	/**
	 * Install a per-request participant validator.
	 *
	 * The portal/vendor controllers resolve identity + Principal through the
	 * accepted pipelines; they hand the resolved result to the service so an
	 * own-preference write does not depend on already having received a
	 * notification. The validator is request-scoped and never persisted.
	 *
	 * @param callable|null $validator fn(int $userId, int $principalId): bool
	 * @return void
	 */
	public function setParticipantValidator( $validator ) {
		$this->participantValidator = is_callable( $validator ) ? $validator : null;
	}

	/**
	 * Preview rendered content without persisting or sending anything.
	 *
	 * @param string               $importanceKey
	 * @param string               $categoryKey
	 * @param array<string, mixed> $context
	 * @param array<string, array<string, mixed>> $localized
	 * @return array<string, array{title: string, body: string}>|null
	 */
	public function previewContent( $importanceKey, $categoryKey, array $context, array $localized = [] ) {
		if ( ! isset( $context['site_name'] ) && function_exists( 'get_bloginfo' ) ) {
			$context['site_name'] = (string) get_bloginfo( 'name' );
		}
		$out = [];
		foreach ( [ 'en', 'fa' ] as $locale ) {
			$localeContext = isset( $localized[ $locale ] ) ? array_merge( $context, $localized[ $locale ] ) : $context;
			$rendered      = $this->renderer->preview( (string) $importanceKey, (string) $categoryKey, $locale, $localeContext );
			if ( null === $rendered ) {
				return null;
			}
			$out[ $locale ] = $rendered;
		}

		return $out;
	}

	/**
	 * Drain the durable queue (WP-Cron / CLI worker entry point).
	 *
	 * @param int $limit
	 * @return array{processed: int, succeeded: int, retried: int, failed: int}
	 */
	public function runWorker( $limit = 20 ) {
		$this->recover();

		return $this->queue->drain( $this, (int) $limit, $this->now() );
	}

	/**
	 * @return string
	 */
	private function now() {
		$value = call_user_func( $this->clock );

		return is_string( $value ) && '' !== $value ? $value : gmdate( 'Y-m-d H:i:s' );
	}

	/**
	 * @param int $userId
	 * @return string
	 */
	private function userEmail( $userId ) {
		$value = call_user_func( $this->userEmail, (int) $userId );

		return is_string( $value ) ? $value : '';
	}

	/**
	 * Locale resolution: user locale -> site locale -> English.
	 *
	 * @param int $userId
	 * @return string en|fa
	 */
	private function localeFor( $userId ) {
		$locale = '';
		if ( function_exists( 'get_user_locale' ) ) {
			$locale = (string) get_user_locale( (int) $userId );
		}
		if ( '' === $locale && function_exists( 'get_locale' ) ) {
			$locale = (string) get_locale();
		}

		return 0 === strpos( $locale, 'fa' ) ? 'fa' : 'en';
	}

	/**
	 * Preference precedence: mandatory admin policy > admin restriction >
	 * user preference > default enabled. Mandatory system categories cannot be
	 * disabled by users.
	 *
	 * @param int    $principalId
	 * @param int    $userId
	 * @param string $categoryKey
	 * @param string $channel
	 * @return bool
	 */
	private function preferenceEnabled( $principalId, $userId, $categoryKey, $channel ) {
		$admin = $this->store->preferences( 'admin', (int) $principalId, 0 );
		foreach ( $admin as $row ) {
			if ( ! $this->preferenceMatches( $row, $categoryKey, $channel ) ) {
				continue;
			}
			if ( ! empty( $row['mandatory'] ) ) {
				return true;
			}
		}
		foreach ( $admin as $row ) {
			if ( ! $this->preferenceMatches( $row, $categoryKey, $channel ) ) {
				continue;
			}
			if ( empty( $row['enabled'] ) ) {
				return false;
			}
		}
		$user = $this->store->preferences( 'user', (int) $principalId, (int) $userId );
		foreach ( $user as $row ) {
			if ( ! $this->preferenceMatches( $row, $categoryKey, $channel ) ) {
				continue;
			}
			if ( empty( $row['enabled'] ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * @param array<string, mixed> $row
	 * @param string               $categoryKey
	 * @param string               $channel
	 * @return bool
	 */
	private function preferenceMatches( array $row, $categoryKey, $channel ) {
		$rowCategory = (string) ( $row['category_key'] ?? '*' );
		$rowChannel  = (string) ( $row['channel'] ?? '*' );
		$catMatch    = '*' === $rowCategory || $rowCategory === (string) $categoryKey;
		$chMatch     = '*' === $rowChannel || $rowChannel === (string) $channel;

		return $catMatch && $chMatch;
	}

	/**
	 * Fail-closed receipt helper.
	 *
	 * @param string               $reason
	 * @param array<string, mixed> $extra
	 * @return array<string, mixed>
	 */
	private function failure( $reason, array $extra = [] ) {
		return array_merge(
			[
				'status'         => 'rejected',
				'reason'         => (string) $reason,
				'notification_id' => 0,
				'recipient_count' => 0,
				'delivery_count'  => 0,
			],
			$extra
		);
	}
}
