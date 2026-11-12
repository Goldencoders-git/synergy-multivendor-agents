<?php
/**
 * Sales Representatives optional work module (Phase 5).
 *
 * ONE of the three independently-manageable commercial categories. It is
 * a WORK module registered ONLY when the plugin option `sma_commercial_modules`
 * enables it: registered + activated on boot through the established
 * Module Manager interfaces, never through the Kernel container, and it
 * therefore keeps every "manager empty at default boot" Core pin green.
 *
 * Provides the domain service `commercial.representatives.agreements`
 * through its own claim-bound ModuleServiceRegistry entry. NO extension
 * points, NO event subscriptions (the service PUBLISHES events; nothing
 * here subscribes), NO migration ownership (persistence is WP-native —
 * the custom-table/unique-index decision stays BLOCKED pending explicit
 * owner authorization; declared-ownership would imply migrations that do
 * not exist and MUST NOT be invented).
 *
 * Disabled state: module absent from the manager → service registry
 * entry absent → REST layer reports structured `module_disabled` /
 * `module_unregistered` — no route ever half-works, historical agreement
 * records stay untouched.
 *
 * @package SMA\Commercial\Representatives
 */

namespace SMA\Commercial\Representatives;

use SMA\Commercial\Shared\CommercialGateway;
use SMA\Core\Contracts\ModuleDependency;
use SMA\Core\Contracts\ModuleInterface;
use SMA\Core\Contracts\ModuleManifest;
use SMA\Core\Contracts\MigratableModuleInterface;
use SMA\Core\Contracts\ModuleVersion;
use SMA\Core\Contracts\ServiceRegistrationInterface;
use SMA\Core\Contracts\ExtensionProviderInterface;
use SMA\Core\Events\EventDispatcherInterface;
use SMA\Core\Events\EventSubscriberInterface;

final class RepresentativesModule implements ModuleInterface {

	const ID                 = 'commercial.representatives';
	const SERVICE_AGREEMENTS = 'commercial.representatives.agreements';

	/**
	 * @var ModuleManifest|null Memoized (same instance on every call).
	 */
	private $manifest;

	/**
	 * @var RepresentativeAgreementService|null
	 */
	private $agreements;

	/**
	 * @param EventDispatcherInterface $events  Approved P4.3 dispatcher.
	 * @param CommercialGateway        $gateway The WP boundary (shared).
	 */
	public function __construct( EventDispatcherInterface $events, CommercialGateway $gateway ) {
		$this->agreements = new RepresentativeAgreementService( $events, $gateway );
	}

	/**
	 * Built-in service accessor for the wiring layer (boot registers the
	 * SAME instance into the ModuleServiceRegistry; no hidden second path
	 * exists — the registry is the public resolution surface).
	 *
	 * @return RepresentativeAgreementService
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
				'Sales Representatives',
				new ModuleVersion( '1.0.0' ),
				ModuleManifest::TYPE_SERVICE,
				[], // No cross-module dependencies: the three commercial
				// categories stay independently manageable. Shared library
				// reuse (AgreementTerms/CommercialGateway) is composition,
				// never a ModuleDependency.
				'Wholesale representative residency: vendor agreements, wholesale pricing terms and subordinate-network commission responsibility.'
			);
		}

		return $this->manifest;
	}

	/**
	 * @return ServiceRegistrationInterface|null
	 */
	public function providesServices() {
		return new RepresentativeServiceRegistration( $this->agreements );
	}

	/**
	 * @return ExtensionProviderInterface|null
	 */
	public function providesExtensionPoints() {
		return null; // No extension points registered in Phase 5.
	}

	/**
	 * @return EventSubscriberInterface|null
	 */
	public function eventSubscriptions() {
		return null; // This module PUBLISHES representative events only.
	}

	/**
	 * @return MigratableModuleInterface|null
	 */
	public function migrationOwnership() {
		return null; // WP-native persistence; migration execution BLOCKED
		// pending owner authorization (documented in the P5 report).
	}
}
