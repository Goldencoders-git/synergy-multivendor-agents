<?php
/**
 * Marketer module service registration (Phase 5).
 *
 * @package SMA\Commercial\Marketers
 */

namespace SMA\Commercial\Marketers;

use SMA\Core\Contracts\ServiceRegistrationInterface;
use SMA\Core\Contracts\ServiceRegistryInterface;

final class MarketerServiceRegistration implements ServiceRegistrationInterface {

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
	 * @param MarketerEnrollmentService $enrollment
	 * @param MarketerAgreementService  $agreements
	 * @param NetworkAssignmentService  $assignments
	 */
	public function __construct( MarketerEnrollmentService $enrollment, MarketerAgreementService $agreements, NetworkAssignmentService $assignments ) {
		$this->enrollment  = $enrollment;
		$this->agreements  = $agreements;
		$this->assignments = $assignments;
	}

	/**
	 * @param ServiceRegistryInterface $registry
	 * @return void
	 */
	public function registerServices( ServiceRegistryInterface $registry ) {
		$enrollment  = $this->enrollment;
		$agreements  = $this->agreements;
		$assignments = $this->assignments;

		$registry->add(
			MarketersModule::SERVICE_ENROLLMENT,
			static function () use ( $enrollment ) {
				return $enrollment;
			}
		);
		$registry->add(
			MarketersModule::SERVICE_AGREEMENTS,
			static function () use ( $agreements ) {
				return $agreements;
			}
		);
		$registry->add(
			MarketersModule::SERVICE_ASSIGNMENTS,
			static function () use ( $assignments ) {
				return $assignments;
			}
		);
	}
}
