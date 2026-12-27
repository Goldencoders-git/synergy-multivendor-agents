<?php
/**
 * Bulk and broadcast campaigns (P9-BULK-01…08; ER-12).
 *
 * A campaign is a first-class record. Preview renders real content without
 * sending. Execution fans out in idempotent, checkpointed batches through the
 * SAME NotificationService used by event-driven notifications; there is no
 * independent notification subsystem and no separate delivery path.
 *
 * Authorization re-validates the Administrator association and Principal
 * scope on every call. Cross-Principal target expansion is refused.
 *
 * @package SMA\Core\Notifications\Durable
 */

namespace SMA\Core\Notifications\Durable;

use SMA\Commercial\Shared\CommercialGateway;
use SMA\Core\Principal\Principal;
use SMA\Core\Principal\PrincipalRepositoryInterface;
use SMA\Core\Principal\WpPrincipalRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class BulkCampaignService {

	const BATCH_SIZE = 25;

	/** @var NotificationService */
	private $service;

	/** @var NotificationStoreInterface */
	private $store;

	/** @var NotificationAuthorizer */
	private $authorizer;

	/** @var PrincipalRepositoryInterface */
	private $principals;

	/** @var CommercialGateway */
	private $gateway;

	/** @var callable|null fn(Principal, string, array): array<int, array{user_id:int, audience:string}> */
	private $targetProvider;

	/**
	 * @param NotificationService                    $service
	 * @param NotificationAuthorizer|null            $authorizer
	 * @param PrincipalRepositoryInterface|null      $principals
	 * @param CommercialGateway|null                 $gateway
	 * @param callable|null                          $targetProvider Test/extension seam.
	 */
	public function __construct(
		NotificationService $service,
		NotificationAuthorizer $authorizer = null,
		PrincipalRepositoryInterface $principals = null,
		CommercialGateway $gateway = null,
		$targetProvider = null
	) {
		$this->service        = $service;
		$this->store          = $service->store();
		$this->authorizer     = $authorizer instanceof NotificationAuthorizer ? $authorizer : $service->authorizer();
		$this->principals     = $principals instanceof PrincipalRepositoryInterface ? $principals : new WpPrincipalRepository();
		$this->gateway        = $gateway instanceof CommercialGateway ? $gateway : new CommercialGateway();
		$this->targetProvider = is_callable( $targetProvider ) ? $targetProvider : null;
	}

	/**
	 * Resolve and summarize targets, render real content, send nothing.
	 *
	 * @param int                  $userId
	 * @param int                  $principalId
	 * @param array<string, mixed> $data
	 * @return array<string, mixed>|null Null = denied.
	 */
	public function preview( $userId, $principalId, array $data ) {
		$principal = $this->authorize( $userId, $principalId );
		if ( null === $principal ) {
			return null;
		}
		$definition = $this->validateDefinition( $data );
		if ( null === $definition ) {
			return [ 'ok' => false, 'reason' => 'invalid_definition' ];
		}
		$targets = $this->resolveTargets( $principal, $data, $userId );
		if ( null === $targets ) {
			return [ 'ok' => false, 'reason' => 'invalid_targets' ];
		}
		$content = $this->render( $definition, $data );
		if ( null === $content ) {
			return [ 'ok' => false, 'reason' => 'render_failed' ];
		}

		return [
			'ok'             => true,
			'target_count'   => count( $targets ),
			'targets'        => $targets,
			'content'        => $content,
			'raw'            => [
				'en' => [ 'title' => (string) $data['title_en'], 'message' => (string) $data['message_en'] ],
				'fa' => [
					'title'   => $this->localizedOrEnglish( $data, 'title_fa', 'title_en' ),
					'message' => $this->localizedOrEnglish( $data, 'message_fa', 'message_en' ),
				],
			],
			'category_key'   => $definition['category_key'],
			'importance_key' => $definition['importance_key'],
			'impact_key'     => $definition['impact_key'],
			'channels'       => $this->channels( $data ),
		];
	}

	/**
	 * Persist a draft campaign (no notifications yet).
	 *
	 * @param int                  $userId
	 * @param int                  $principalId
	 * @param array<string, mixed> $data
	 * @return int 0 on failure/denial.
	 */
	public function create( $userId, $principalId, array $data ) {
		$preview = $this->preview( $userId, $principalId, $data );
		if ( null === $preview || empty( $preview['ok'] ) ) {
			return 0;
		}
		$campaignId = $this->store->createCampaign(
			[
				'sender_id'       => (int) $userId,
				'principal_id'    => (int) $principalId,
				'target_type'     => (string) ( $data['target_type'] ?? 'all' ),
				'target_snapshot' => [
					'targets' => $preview['targets'],
					'query'   => $this->safeTargetQuery( $data ),
				],
				'category_key'    => $preview['category_key'],
				'importance_key'  => $preview['importance_key'],
				'impact_key'      => $preview['impact_key'],
				'channels_json'   => $preview['channels'],
				'preview_json'    => [
					'content'      => $preview['content'],
					'raw'          => $preview['raw'] ?? [],
					'target_count' => $preview['target_count'],
				],
				'status'          => 'draft',
				'total_targets'   => (int) $preview['target_count'],
				'processed_count' => 0,
				'cursor_value'    => 0,
				'results_json'    => [ 'accepted' => 0, 'duplicate' => 0, 'rejected' => 0, 'errors' => [] ],
				'created_at'      => gmdate( 'Y-m-d H:i:s' ),
				'updated_at'      => gmdate( 'Y-m-d H:i:s' ),
			]
		);
		if ( $campaignId < 1 ) {
			return 0;
		}
		$this->service->auditTrail()->append(
			$this->store,
			'bulk.created',
			[
				'campaign_id' => $campaignId,
				'category'    => $preview['category_key'],
				'targets'     => (int) $preview['target_count'],
			],
			(int) $principalId,
			null,
			(int) $userId
		);

		return $campaignId;
	}

	/**
	 * Execute (or resume) a campaign. Batches are idempotent and checkpointed.
	 *
	 * @param int $userId
	 * @param int $principalId
	 * @param int $campaignId
	 * @return array<string, mixed>|null Null = denied.
	 */
	public function execute( $userId, $principalId, $campaignId ) {
		$principal = $this->authorize( $userId, $principalId );
		if ( null === $principal ) {
			return null;
		}
		$campaign = $this->store->campaign( (int) $campaignId );
		if ( null === $campaign || (int) $campaign['principal_id'] !== (int) $principalId ) {
			return null;
		}

		return $this->runCampaign( $campaign );
	}

	/**
	 * Queue worker entry point. Authorization already happened when the
	 * campaign was created; Principal scope is re-checked from the record.
	 *
	 * @param int $campaignId
	 * @return array<string, mixed>
	 */
	public function executeById( $campaignId ) {
		$campaign = $this->store->campaign( (int) $campaignId );
		if ( null === $campaign ) {
			return [ 'ok' => false, 'retry' => false, 'error' => 'campaign_missing' ];
		}
		$result = $this->runCampaign( $campaign );

		return [
			'ok'    => ! empty( $result['ok'] ),
			'retry' => ! empty( $result['retry'] ),
			'error' => (string) ( $result['error'] ?? '' ),
		];
	}

	/**
	 * @param array<string, mixed> $campaign
	 * @return array<string, mixed>
	 */
	private function runCampaign( array $campaign ) {
		$campaignId = (int) $campaign['id'];
		if ( in_array( (string) $campaign['status'], [ 'completed', 'failed' ], true ) ) {
			return [ 'ok' => true, 'retry' => false, 'error' => '', 'status' => (string) $campaign['status'] ];
		}
		$snapshot = is_array( $campaign['target_snapshot'] ) ? $campaign['target_snapshot'] : [];
		$targets  = isset( $snapshot['targets'] ) && is_array( $snapshot['targets'] ) ? array_values( $snapshot['targets'] ) : [];
		$total    = count( $targets );
		$cursor   = max( 0, (int) $campaign['cursor_value'] );
		$results  = is_array( $campaign['results_json'] )
			? $campaign['results_json']
			: [ 'accepted' => 0, 'duplicate' => 0, 'rejected' => 0, 'errors' => [] ];
		foreach ( [ 'accepted', 'duplicate', 'rejected' ] as $key ) {
			$results[ $key ] = (int) ( $results[ $key ] ?? 0 );
		}
		$results['errors'] = is_array( $results['errors'] ?? null ) ? $results['errors'] : [];
		if ( $cursor >= $total ) {
			return $this->finishCampaign( $campaign, $results, $total );
		}

		$this->store->updateCampaign( $campaignId, [ 'status' => 'running', 'updated_at' => gmdate( 'Y-m-d H:i:s' ) ] );
		$channels = is_array( $campaign['channels_json'] ) ? $campaign['channels_json'] : [];
		$context  = $this->campaignContent( $campaign );
		$batch    = array_slice( $targets, $cursor, self::BATCH_SIZE );
		foreach ( $batch as $index => $target ) {
			$userId   = (int) ( $target['user_id'] ?? 0 );
			$audience = (string) ( $target['audience'] ?? '' );
			if ( $userId < 1 || '' === $audience ) {
				$results['rejected']++;
				continue;
			}
			$eventKey = 'bulk:' . $campaignId . ':' . $userId . ':' . $audience;
			try {
				$event = new NotificationEvent(
					[
						'event_id'         => $eventKey,
						'event_name'       => 'core.bulk.message',
						'version'          => '1',
						'source_module'    => 'core',
						'principal_id'     => (int) $campaign['principal_id'],
						'actor_id'         => (int) $campaign['sender_id'],
						'category_key'     => (string) $campaign['category_key'],
						'importance_key'   => (string) $campaign['importance_key'],
						'impact_key'       => (string) $campaign['impact_key'],
						'audiences'        => [ $audience ],
						'recipient_user_id' => $userId,
						'recipient_user_ids' => [ $userId ],
						'channels'         => $channels,
						'context'          => $context['base'],
						'context_by_locale' => $context['localized'],
						'idempotency_key'  => $eventKey,
					]
				);
				$receipt = $this->service->publish( $event );
				$status  = (string) ( $receipt['status'] ?? 'rejected' );
				if ( isset( $results[ $status ] ) ) {
					$results[ $status ]++;
				} else {
					$results['rejected']++;
				}
				if ( 'rejected' === $status ) {
					$results['errors'][] = [
						'user_id' => $userId,
						'reason'  => (string) ( $receipt['reason'] ?? 'rejected' ),
					];
				}
			} catch ( \Throwable $error ) {
				$results['rejected']++;
				$results['errors'][] = [ 'user_id' => $userId, 'reason' => 'exception' ];
			}
			$cursor = $this->processed( $campaignId, $cursor + 1, $results );
		}

		$this->service->auditTrail()->append(
			$this->store,
			'bulk.batch',
			[
				'campaign_id' => $campaignId,
				'from'        => $cursor - count( $batch ),
				'to'          => $cursor,
				'total'       => $total,
			],
			(int) $campaign['principal_id'],
			null,
			(int) $campaign['sender_id']
		);

		$fresh = $this->store->campaign( $campaignId );
		if ( null !== $fresh && (int) $fresh['cursor_value'] < $total ) {
			return [
				'ok'     => true,
				'retry'  => true,
				'error'  => '',
				'status' => 'partial',
				'cursor' => (int) $fresh['cursor_value'],
				'total'  => $total,
			];
		}

		return $this->finishCampaign( null !== $fresh ? $fresh : $campaign, $results, $total );
	}

	/**
	 * @param int                  $campaignId
	 * @param int                  $cursor
	 * @param array<string, mixed> $results
	 * @return int
	 */
	private function processed( $campaignId, $cursor, array $results ) {
		$this->store->updateCampaign(
			(int) $campaignId,
			[
				'cursor_value'    => (int) $cursor,
				'processed_count' => (int) $cursor,
				'results_json'    => $results,
				'updated_at'      => gmdate( 'Y-m-d H:i:s' ),
			]
		);

		return (int) $cursor;
	}

	/**
	 * @param array<string, mixed> $campaign
	 * @param array<string, mixed> $results
	 * @param int                  $total
	 * @return array<string, mixed>
	 */
	private function finishCampaign( array $campaign, array $results, $total ) {
		$status = (int) $results['rejected'] > 0 || (int) $results['accepted'] + (int) $results['duplicate'] < $total
			? 'partial'
			: 'completed';
		$this->store->updateCampaign(
			(int) $campaign['id'],
			[
				'status'          => $status,
				'processed_count' => $total,
				'cursor_value'    => $total,
				'results_json'    => $results,
				'executed_at'     => gmdate( 'Y-m-d H:i:s' ),
				'updated_at'      => gmdate( 'Y-m-d H:i:s' ),
			]
		);
		$this->service->auditTrail()->append(
			$this->store,
			'bulk.finished',
			[
				'campaign_id' => (int) $campaign['id'],
				'status'      => $status,
				'accepted'    => (int) $results['accepted'],
				'duplicate'   => (int) $results['duplicate'],
				'rejected'    => (int) $results['rejected'],
			],
			(int) $campaign['principal_id'],
			null,
			(int) $campaign['sender_id']
		);

		return [
			'ok'     => 'completed' === $status,
			'retry'  => false,
			'error'  => 'partial' === $status ? 'partial_failure' : '',
			'status' => $status,
			'total'  => $total,
			'results'=> $results,
		];
	}

	/**
	 * @param int $userId
	 * @param int $principalId
	 * @return Principal|null
	 */
	private function authorize( $userId, $principalId ) {
		$principal = $this->principals->findById( (int) $principalId );
		if ( ! $principal instanceof Principal || ! $principal->isActive() ) {
			return null;
		}
		if ( ! $this->authorizer->adminAuthorized( (int) $userId, (int) $principalId ) ) {
			return null;
		}

		return $principal;
	}

	/**
	 * @param array<string, mixed> $data
	 * @return array<string, string>|null
	 */
	private function validateDefinition( array $data ) {
		$category = (string) ( $data['category_key'] ?? '' );
		$categoryRow = $this->store->category( $category );
		if ( null === $categoryRow || empty( $categoryRow['active'] ) ) {
			return null;
		}
		$importance = (string) ( $data['importance_key'] ?? '' );
		$impact     = (string) ( $data['impact_key'] ?? '' );
		$levels     = [];
		foreach ( $this->store->importanceLevels() as $row ) {
			if ( ! empty( $row['active'] ) ) {
				$levels['importance'][ (string) $row['level_key'] ] = true;
			}
		}
		foreach ( $this->store->impactLevels() as $row ) {
			if ( ! empty( $row['active'] ) ) {
				$levels['impact'][ (string) $row['level_key'] ] = true;
			}
		}
		if ( empty( $levels['importance'][ $importance ] ) || empty( $levels['impact'][ $impact ] ) ) {
			return null;
		}
		if ( '' === trim( (string) ( $data['title_en'] ?? '' ) ) || '' === trim( (string) ( $data['message_en'] ?? '' ) ) ) {
			return null;
		}

		return [
			'category_key'   => $category,
			'importance_key' => $importance,
			'impact_key'     => $impact,
		];
	}

	/**
	 * Localized value, falling back to the English text when it is blank.
	 *
	 * The bulk form always submits both locales, so an omitted/blank localized
	 * field must not suppress rendering (the renderer fails closed on an empty
	 * title/body).
	 *
	 * @param array<string, mixed> $data
	 * @param string               $localizedKey
	 * @param string               $fallbackKey
	 * @return string
	 */
	private function localizedOrEnglish( array $data, $localizedKey, $fallbackKey ) {
		$value = isset( $data[ $localizedKey ] ) ? trim( (string) $data[ $localizedKey ] ) : '';

		return '' !== $value ? (string) $data[ $localizedKey ] : (string) ( $data[ $fallbackKey ] ?? '' );
	}

	/**
	 * @param array<string, mixed> $definition
	 * @param array<string, mixed> $data
	 * @return array<string, mixed>|null
	 */
	private function render( array $definition, array $data ) {
		$base = [
			'title'     => (string) $data['title_en'],
			'message'   => (string) $data['message_en'],
			'site_name' => function_exists( 'get_bloginfo' ) ? (string) get_bloginfo( 'name' ) : '',
		];
		$localized = [
			'fa' => [
				'title'   => $this->localizedOrEnglish( $data, 'title_fa', 'title_en' ),
				'message' => $this->localizedOrEnglish( $data, 'message_fa', 'message_en' ),
			],
		];

		return $this->service->previewContent( $definition['importance_key'], $definition['category_key'], $base, $localized );
	}

	/**
	 * @param Principal            $principal
	 * @param array<string, mixed> $data
	 * @param int                  $userId
	 * @return array<int, array{user_id: int, audience: string}>|null
	 */
	private function resolveTargets( Principal $principal, array $data, $userId ) {
		unset( $userId );
		$targetType = (string) ( $data['target_type'] ?? 'all' );

		// Cross-Principal expansion is refused before any target provider or
		// recipient resolution runs.
		if ( 'principal' === $targetType ) {
			$requested = isset( $data['principal_ids'] ) && is_array( $data['principal_ids'] ) ? array_map( 'intval', $data['principal_ids'] ) : [];
			if ( empty( $requested ) || ! in_array( (int) $principal->id(), $requested, true ) ) {
				return null;
			}
			$targetType = 'all';
		}

		if ( $this->targetProvider !== null ) {
			$targets = call_user_func( $this->targetProvider, $principal, $targetType, $data );
			return $this->normalizeTargets( $targets );
		}

		$targets = [];
		$groups  = 'groups' === $targetType && isset( $data['audiences'] ) && is_array( $data['audiences'] )
			? array_values( array_unique( array_map( 'strval', $data['audiences'] ) ) )
			: [];

		if ( 'users' === $targetType ) {
			$userIds = isset( $data['user_ids'] ) && is_array( $data['user_ids'] ) ? array_map( 'intval', $data['user_ids'] ) : [];
			foreach ( array_unique( array_filter( $userIds ) ) as $targetUserId ) {
				$audience = $this->audienceForUser( $principal, (int) $targetUserId );
				if ( '' !== $audience ) {
					$targets[] = [ 'user_id' => (int) $targetUserId, 'audience' => $audience ];
				}
			}

			return $this->normalizeTargets( $targets );
		}

		if ( 'all' === $targetType || empty( $groups ) ) {
			$groups = [
				NotificationDefaults::AUDIENCE_ADMIN,
				NotificationDefaults::AUDIENCE_PRINCIPAL,
				NotificationDefaults::AUDIENCE_VENDOR,
			];
		}
		foreach ( $groups as $audience ) {
			foreach ( $this->audienceUsers( $principal, $audience ) as $targetUserId ) {
				$targets[] = [ 'user_id' => (int) $targetUserId, 'audience' => (string) $audience ];
			}
		}

		return $this->normalizeTargets( $targets );
	}

	/**
	 * @param mixed $targets
	 * @return array<int, array{user_id: int, audience: string}>
	 */
	private function normalizeTargets( $targets ) {
		$out  = [];
		$seen = [];
		foreach ( (array) $targets as $target ) {
			$userId   = (int) ( $target['user_id'] ?? 0 );
			$audience = (string) ( $target['audience'] ?? '' );
			if ( $userId < 1 || '' === $audience ) {
				continue;
			}
			$key = $userId . ':' . $audience;
			if ( isset( $seen[ $key ] ) ) {
				continue;
			}
			$seen[ $key ] = true;
			$out[]        = [ 'user_id' => $userId, 'audience' => $audience ];
		}

		return $out;
	}

	/**
	 * @param Principal $principal
	 * @param string    $audience
	 * @return int[]
	 */
	private function audienceUsers( Principal $principal, $audience ) {
		if ( in_array( $audience, [ NotificationDefaults::AUDIENCE_ADMIN, NotificationDefaults::AUDIENCE_PRINCIPAL ], true ) ) {
			$ids = [];
			foreach ( $this->principals->activeAssociations( $principal->id() ) as $row ) {
				$id = (int) ( $row['user_id'] ?? ( $row['admin_user_id'] ?? 0 ) );
				if ( $id > 0 ) {
					$ids[] = $id;
				}
			}

			return array_values( array_unique( $ids ) );
		}
		if ( NotificationDefaults::AUDIENCE_VENDOR === $audience ) {
			return $this->vendorUsers( $principal );
		}

		return [];
	}

	/**
	 * @param Principal $principal
	 * @param int       $userId
	 * @return string
	 */
	private function audienceForUser( Principal $principal, $userId ) {
		foreach ( $this->principals->activeAssociations( $principal->id() ) as $row ) {
			if ( (int) ( $row['user_id'] ?? ( $row['admin_user_id'] ?? 0 ) ) === (int) $userId ) {
				return NotificationDefaults::AUDIENCE_ADMIN;
			}
		}
		foreach ( $this->vendorUsers( $principal ) as $vendorUserId ) {
			if ( (int) $vendorUserId === (int) $userId ) {
				return NotificationDefaults::AUDIENCE_VENDOR;
			}
		}
		if ( $this->gateway->isRepresentative( (int) $userId ) ) {
			return NotificationDefaults::AUDIENCE_REPRESENTATIVE;
		}

		return '';
	}

	/**
	 * @param Principal $principal
	 * @return int[]
	 */
	private function vendorUsers( Principal $principal ) {
		if ( ! function_exists( 'get_users' ) ) {
			return [];
		}
		if ( $principal->isProviderVendor() ) {
			$adapter = new \SMA\Portal\DokanProviderAdapter();
			if ( $adapter->isAvailable() && $adapter->isOperational() ) {
				$out = [];
				foreach ( (array) get_users( [ 'role' => 'seller', 'fields' => 'ID' ] ) as $userId ) {
					if ( (int) $adapter->vendorIdForUser( (int) $userId ) === (int) $principal->providerVendorId() ) {
						$out[] = (int) $userId;
					}
				}

				return $out;
			}
		}

		return array_map( 'intval', (array) get_users( [ 'role__in' => [ 'vendor', 'shop_manager' ], 'fields' => 'ID' ] ) );
	}

	/**
	 * @param array<string, mixed> $data
	 * @return string[]
	 */
	private function channels( array $data ) {
		$requested = isset( $data['channels'] ) && is_array( $data['channels'] )
			? array_values( array_map( 'strval', $data['channels'] ) )
			: [ NotificationDefaults::CHANNEL_IN_APP ];
		$settings = $this->store->getSetting( 'channels', NotificationDefaults::channelSettings() );
		$out      = [];
		foreach ( $requested as $channel ) {
			if ( in_array( $channel, [ NotificationDefaults::CHANNEL_IN_APP, NotificationDefaults::CHANNEL_EMAIL ], true )
				&& is_array( $settings )
				&& ! empty( $settings[ $channel ]['enabled'] ) ) {
				$out[] = $channel;
			}
		}

		return array_values( array_unique( $out ) );
	}

	/**
	 * @param array<string, mixed> $campaign
	 * @return array{base: array<string, mixed>, localized: array<string, array<string, mixed>>}
	 */
	private function campaignContent( array $campaign ) {
		$preview = is_array( $campaign['preview_json'] ) ? $campaign['preview_json'] : [];
		$content = isset( $preview['content'] ) && is_array( $preview['content'] ) ? $preview['content'] : [];
		$raw     = isset( $preview['raw'] ) && is_array( $preview['raw'] ) ? $preview['raw'] : [];
		$en      = isset( $raw['en'] ) && is_array( $raw['en'] )
			? $raw['en']
			: ( isset( $content['en'] ) && is_array( $content['en'] ) ? [ 'title' => (string) ( $content['en']['title'] ?? '' ), 'message' => (string) ( $content['en']['body'] ?? '' ) ] : [ 'title' => '', 'message' => '' ] );
		$fa      = isset( $raw['fa'] ) && is_array( $raw['fa'] ) ? $raw['fa'] : $en;

		return [
			'base'      => [ 'title' => (string) $en['title'], 'message' => (string) $en['message'], 'site_name' => '' ],
			'localized' => [
				'fa' => [ 'title' => (string) $fa['title'], 'message' => (string) $fa['message'] ],
			],
		];
	}

	/**
	 * @param array<string, mixed> $data
	 * @return array<string, mixed>
	 */
	private function safeTargetQuery( array $data ) {
		$out = [ 'target_type' => (string) ( $data['target_type'] ?? 'all' ) ];
		foreach ( [ 'audiences', 'user_ids', 'principal_ids' ] as $key ) {
			if ( isset( $data[ $key ] ) && is_array( $data[ $key ] ) ) {
				$out[ $key ] = array_values( $data[ $key ] );
			}
		}

		return $out;
	}
}
