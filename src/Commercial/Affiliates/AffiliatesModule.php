<?php
/**
 * Affiliates optional work module (Phase 5).
 *
 * Independently-manageable commercial category: registered + activated
 * ONLY when the `sma_commercial_modules` option enables it. Provides
 * `commercial.affiliates.enrollment` and `commercial.affiliates.agreements`
 * through its own claim-bound registry entries. No extension points, no
 * event subscriptions, no migration ownership (documented; persistence is
 * WP-native and the durable-persistence decision stays owner-blocked).
 *
 * Attribution integration foundations ONLY: referral links/codes/QR are
 * NOT implemented in this phase — no attribution engine exists here.
 *
 * @package SMA\Commercial\Affiliates
 */

namespace SMA\Commercial\Affiliates;

use SMA\Commercial\Shared\CommercialGateway;
use SMA\Core\Contracts\ExtensionProviderInterface;
use SMA\Core\Contracts\ModuleInterface;
use SMA\Core\Contracts\ModuleManifest;
use SMA\Core\Contracts\MigratableModuleInterface;
use SMA\Core\Contracts\ModuleVersion;
use SMA\Core\Contracts\ServiceRegistrationInterface;
use SMA\Core\Events\EventDispatcherInterface;
use SMA\Core\Events\EventSubscriberInterface;

final class AffiliatesModule implements ModuleInterface {

	const ID                = 'commercial.affiliates';
	const SERVICE_ENROLLMENT = 'commercial.affiliates.enrollment';
	const SERVICE_AGREEMENTS = 'commercial.affiliates.agreements';

	/**
	 * @var ModuleManifest|null
	 */
	private $manifest;

	/**
	 * @var AffiliateEnrollmentService
	 */
	private $enrollment;

	/**
	 * @var AffiliateAgreementService
	 */
	private $agreements;

	/**
	 * @param EventDispatcherInterface $events
	 * @param CommercialGateway        $gateway
	 */
	public function __construct( EventDispatcherInterface $events, CommercialGateway $gateway ) {
		$this->enrollment = new AffiliateEnrollmentService( $events, $gateway );
		$this->agreements = new AffiliateAgreementService( $events, $gateway, $this->enrollment );
	}

	/**
	 * @return AffiliateEnrollmentService
	 */
	public function enrollment() {
		return $this->enrollment;
	}

	/**
	 * @return AffiliateAgreementService
	 */
	public function agreements() {
		return $this->agreements;
	}

	/**
	 * @return ModuleManifest
	 */
	public function manifest() {
		if ( $this->manifest === null ) {
			$this->manifest = new ModuleManifest(
				self::ID,
				'Affiliates',
				new ModuleVersion( '1.0.0' ),
				ModuleManifest::TYPE_SERVICE,
				[],
				'Affiliate participation: independent identity, explicit per-vendor authorization and agreement-scoped commission terms.'
			);
		}

		return $this->manifest;
	}

	/**
	 * @return ServiceRegistrationInterface|null
	 */
	public function providesServices() {
		return new AffiliateServiceRegistration( $this->enrollment, $this->agreements );
	}

	/**
	 * @return ExtensionProviderInterface|null
	 */
	public function providesExtensionPoints() {
		return null;
	}

	/**
	 * @return EventSubscriberInterface|null
	 */
	public function eventSubscriptions() {
		return null;
	}

	/**
	 * @return MigratableModuleInterface|null
	 */
	public function migrationOwnership() {
		return null;
	}
}
