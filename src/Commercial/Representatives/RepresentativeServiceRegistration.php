<?php
/**
 * Representative module service registration (Phase 5).
 *
 * The `providesServices()` deliverable of RepresentativesModule. It claims
 * ONLY ids starting with the module's full id (the ModuleServiceRegistry
 * refuses anything else) and registers zero-arg factories. It never sees
 * the Kernel container.
 *
 * @package SMA\Commercial\Representatives
 */

namespace SMA\Commercial\Representatives;

use SMA\Core\Contracts\ServiceRegistrationInterface;
use SMA\Core\Contracts\ServiceRegistryInterface;

final class RepresentativeServiceRegistration implements ServiceRegistrationInterface {

	/**
	 * @var RepresentativeAgreementService Pre-built by the module (its
	 *                                     dependencies are captured, never
	 *                                     resolved through any container).
	 */
	private $agreements;

	/**
	 * @param RepresentativeAgreementService $agreements
	 */
	public function __construct( RepresentativeAgreementService $agreements ) {
		$this->agreements = $agreements;
	}

	/**
	 * @param ServiceRegistryInterface $registry Module-Manager-owned registry.
	 * @return void
	 */
	public function registerServices( ServiceRegistryInterface $registry ) {
		$agreements = $this->agreements;

		$registry->add(
			RepresentativesModule::SERVICE_AGREEMENTS,
			static function () use ( $agreements ) {
				return $agreements;
			}
		);
	}
}
