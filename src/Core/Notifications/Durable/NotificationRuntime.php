<?php
/**
 * Notification runtime composition (ER-01; ER-14).
 *
 * Builds the durable service graph exactly once per request context and
 * applies the approved seed event definitions. Extensions register through
 * the documented `sma_notifications_register_events` action; they receive
 * ONLY the claim-bound EventRegistry, never the engine internals.
 *
 * @package SMA\Core\Notifications\Durable
 */

namespace SMA\Core\Notifications\Durable;

use SMA\Commercial\Shared\CommercialGateway;
use SMA\Core\Principal\PrincipalRepositoryInterface;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class NotificationRuntime {

	/**
	 * Event registry with Core defaults and extension claims applied.
	 *
	 * @return EventRegistry
	 */
	public static function events() {
		$registry = new EventRegistry();
		$registry->registerCoreDefaults();

		if ( function_exists( 'do_action' ) ) {
			// Extensions MUST openClaim()/closeClaim() around register(); the
			// registry enforces namespace ownership and core. reservation.
			do_action( 'sma_notifications_register_events', $registry );
		}

		return $registry;
	}

	/**
	 * Fully wired durable service.
	 *
	 * @param NotificationStoreInterface|null   $store
	 * @param PrincipalRepositoryInterface|null $principals
	 * @param CommercialGateway|null            $gateway
	 * @return NotificationService
	 */
	public static function service(
		NotificationStoreInterface $store = null,
		PrincipalRepositoryInterface $principals = null,
		CommercialGateway $gateway = null
	) {
		return new NotificationService(
			$store instanceof NotificationStoreInterface ? $store : new WpNotificationStore(),
			$principals,
			$gateway,
			null,
			self::events(),
			null,
			null,
			null,
			null
		);
	}

	/**
	 * Bulk executor bound to the same store/authorizer as the service.
	 *
	 * @param NotificationService               $service
	 * @param PrincipalRepositoryInterface|null $principals
	 * @return BulkCampaignService
	 */
	public static function bulk( NotificationService $service, PrincipalRepositoryInterface $principals = null ) {
		$bulk = new BulkCampaignService( $service, $service->authorizer(), $principals );
		$service->setBulkProcessor( static function ( $campaignId ) use ( $bulk ) {
			return $bulk->executeById( (int) $campaignId );
		} );

		return $bulk;
	}
}
