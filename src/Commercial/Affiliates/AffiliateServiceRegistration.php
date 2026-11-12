<?php
/**
 * Affiliate module service registration (Phase 5).
 *
 * Claims ONLY `commercial.affiliates.*` ids; zero-arg factories; never
 * the Kernel container.
 *
 * @package SMA\Commercial\Affiliates
 */

namespace SMA\Commercial\Affiliates;

use SMA\Core\Contracts\ServiceRegistrationInterface;
use SMA\Core\Contracts\ServiceRegistryInterface;

final class AffiliateServiceRegistration implements ServiceRegistrationInterface {

	/**
	 * @var AffiliateEnrollmentService
	 */
	private $enrollment;

	/**
	 * @var AffiliateAgreementService
	 */
	private $agreements;

	/**
	 * @param AffiliateEnrollmentService $enrollment
	 * @param AffiliateAgreementService  $agreements
	 */
	public function __construct( AffiliateEnrollmentService $enrollment, AffiliateAgreementService $agreements ) {
		$this->enrollment = $enrollment;
		$this->agreements = $agreements;
	}

	/**
	 * @param ServiceRegistryInterface $registry
	 * @return void
	 */
	public function registerServices( ServiceRegistryInterface $registry ) {
		$enrollment = $this->enrollment;
		$agreements = $this->agreements;

		$registry->add(
			AffiliatesModule::SERVICE_ENROLLMENT,
			static function () use ( $enrollment ) {
				return $enrollment;
			}
		);
		$registry->add(
			AffiliatesModule::SERVICE_AGREEMENTS,
			static function () use ( $agreements ) {
				return $agreements;
			}
		);
	}
}
