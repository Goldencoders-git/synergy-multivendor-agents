<?php
/**
 * Marketers optional work module (Phase 5).
 *
 * Independently-manageable commercial category: registered + activated
 * ONLY when the `sma_commercial_modules` option enables it. Provides the
 * enrollment, agreement and network-assignment services through its own
 * claim-bound registry entries. No extension points, no event
 * subscriptions, no migration ownership (documented in the P5 report).
 *
 * No hierarchy titles or network depth are hard-coded anywhere here:
 * configurable metadata flows through the gateway hierarchy option.
 *
 * @package SMA\Commercial\Marketers
 */

namespace SMA\Commercial\Marketers;

use SMA\Commercial\Shared\CommercialGateway;
use SMA\Core\Contracts\ExtensionProviderInterface;
use SMA\Core\Contracts\ModuleInterface;
use SMA\Core\Contracts\ModuleManifest;
use SMA\Core\Contracts\MigratableModuleInterface;
use SMA\Core\Contracts\ModuleVersion;
use SMA\Core\Contracts\ServiceRegistrationInterface;
use SMA\Core\Events\EventDispatcherInterface;
use SMA\Core\Events\EventSubscriberInterface;

final class MarketersModule implements ModuleInterface {

	const ID                 = 'commercial.marketers';
	const SERVICE_ENROLLMENT = 'commercial.marketers.enrollment';
	const SERVICE_AGREEMENTS = 'commercial.marketers.agreements';
	const SERVICE_ASSIGNMENTS = 'commercial.marketers.assignments';

	/**
	 * @var ModuleManifest|null
	 */
	private $manifest;

	/**
	 * @var MarketerEnrollmentService
	 */
	private $enrollment;

	/**
	 * @var MarketerAgreementService
	 */
	private $agreements;

	/**
	 * @var NetworkAssignmentService
	 */
	private $assignments;

	/**
	 * @param EventDispatcherInterface $events
	 * @param CommercialGateway        $gateway
	 */
	public function __construct( EventDispatcherInterface $events, CommercialGateway $gateway ) {
		$this->enrollment = new MarketerEnrollmentService( $events, $gateway );
		$this->agreements = new MarketerAgreementService( $events, $gateway, $this->enrollment );
		// Composition inside the module (enrollment is needs-validated by
		// the agreement service) — never a cross-module dependency.
		$this->assignments = new NetworkAssignmentService( $events, $gateway, $this->agreements );
	}

	/**
	 * @return MarketerEnrollmentService
	 */
	public function enrollment() {
		return $this->enrollment;
	}

	/**
	 * @return MarketerAgreementService
	 */
	public function agreements() {
		return $this->agreements;
	}

	/**
	 * @return NetworkAssignmentService
	 */
	public function assignments() {
		return $this->assignments;
	}

	/**
	 * @return ModuleManifest
	 */
	public function manifest() {
		if ( $this->manifest === null ) {
			$this->manifest = new ModuleManifest(
				self::ID,
				'Marketers',
				new ModuleVersion( '1.0.0' ),
				ModuleManifest::TYPE_SERVICE,
				[],
				'Marketer networks: vendor or representative sponsorship, configurable hierarchy and product-assignment rules.'
			);
		}

		return $this->manifest;
	}

	/**
	 * @return ServiceRegistrationInterface|null
	 */
	public function providesServices() {
		return new MarketerServiceRegistration( $this->enrollment, $this->agreements, $this->assignments );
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
