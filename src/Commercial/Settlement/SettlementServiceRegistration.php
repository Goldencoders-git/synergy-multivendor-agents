<?php
/**
 * Settlement module service registration (Phase 7.3).
 *
 * The `providesServices()` deliverable of SettlementModule. It claims
 * ONLY ids starting with the module's full id (the ModuleServiceRegistry
 * refuses anything else) and registers a zero-arg factory over the
 * pre-built service instance (dependencies captured, never container-
 * resolved) — the established P5 registration pattern.
 *
 * @package SMA\Commercial\Settlement
 */

namespace SMA\Commercial\Settlement;

use SMA\Core\Contracts\ServiceRegistrationInterface;
use SMA\Core\Contracts\ServiceRegistryInterface;

final class SettlementServiceRegistration implements ServiceRegistrationInterface {

	/**
	 * @var SettlementService
	 */
	private $settlements;

	/**
	 * @param SettlementService $settlements
	 */
	public function __construct( SettlementService $settlements ) {
		$this->settlements = $settlements;
	}

	/**
	 * @param ServiceRegistryInterface $registry
	 * @return void
	 */
	public function registerServices( ServiceRegistryInterface $registry ) {
		$settlements = $this->settlements;

		$registry->add(
			SettlementModule::ID . '.settlements',
			static function () use ( $settlements ) {
				return $settlements;
			}
		);
	}
}
