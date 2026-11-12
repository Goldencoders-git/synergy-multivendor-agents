<?php
/**
 * Attribution module service registration (Phase 6).
 *
 * The `providesServices()` deliverable of AttributionModule. It claims
 * ONLY ids starting with the module's full id (the ModuleServiceRegistry
 * refuses anything else) and registers zero-arg factories over
 * pre-built service instances (dependencies captured, never container-
 * resolved) — the established P5 registration pattern.
 *
 * @package SMA\Commercial\Attribution
 */

namespace SMA\Commercial\Attribution;

use SMA\Core\Contracts\ServiceRegistrationInterface;
use SMA\Core\Contracts\ServiceRegistryInterface;

final class AttributionServiceRegistration implements ServiceRegistrationInterface {

	/**
	 * @var AttributionService
	 */
	private $attribution;

	/**
	 * @var CommissionService
	 */
	private $commissions;

	/**
	 * @var RefundService|null P7.2 refund financial integration (null
	 *      = legacy three-service registration, preserved for callers
	 *      that construct this registration directly).
	 */
	private $refunds;

	/**
	 * @var AdjustmentService|null P7.2 financial adjustments.
	 */
	private $adjustments;

	/**
	 * @param AttributionService $attribution
	 * @param CommissionService  $commissions
	 * @param RefundService|null $refunds
	 * @param AdjustmentService|null $adjustments
	 */
	public function __construct( AttributionService $attribution, CommissionService $commissions, RefundService $refunds = null, AdjustmentService $adjustments = null ) {
		$this->attribution = $attribution;
		$this->commissions = $commissions;
		$this->refunds     = $refunds;
		$this->adjustments = $adjustments;
	}

	/**
	 * @param ServiceRegistryInterface $registry
	 * @return void
	 */
	public function registerServices( ServiceRegistryInterface $registry ) {
		$attribution = $this->attribution;
		$commissions = $this->commissions;

		$registry->add(
			AttributionModule::SERVICE_ATTRIBUTION,
			static function () use ( $attribution ) {
				return $attribution;
			}
		);

		$registry->add(
			AttributionModule::SERVICE_COMMISSION,
			static function () use ( $commissions ) {
				return $commissions;
			}
		);

		if ( $this->refunds !== null ) {
			$refunds = $this->refunds;
			$registry->add(
				AttributionModule::SERVICE_REFUND,
				static function () use ( $refunds ) {
					return $refunds;
				}
			);
		}

		if ( $this->adjustments !== null ) {
			$adjustments = $this->adjustments;
			$registry->add(
				AttributionModule::SERVICE_ADJUSTMENT,
				static function () use ( $adjustments ) {
					return $adjustments;
				}
			);
		}
	}
}
