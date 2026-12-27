<?php
/**
 * Principal lifecycle service (P8.2; P-02, P-03, OPEN-22).
 *
 * Controlled creation and revalidation live here — never in request
 * handlers and never as a side effect of an administrator login. P0 is
 * created once per site by an installation/migration pass; Vendor
 * Principals are created idempotently only after the provider adapter has
 * validated the Vendor identity.
 *
 * @package SMA\Core\Principal
 */

namespace SMA\Core\Principal;

use SMA\Core\Logging\Logger as CoreLogger;
use SMA\Portal\DokanProviderAdapter;
use SMA\Portal\PrincipalRef;
use SMA\Portal\ProviderAdapterInterface;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class PrincipalLifecycleService {

	const REASON_CARDINALITY_MULTIPLE = 'principal_cardinality_multiple';
	const REASON_INSERT_FAILED        = 'principal_insert_failed';
	const REASON_PROVIDER_INVALID     = 'provider_invalid';
	const REASON_PROVIDER_UNAVAILABLE = 'provider_unavailable';

	/** @var PrincipalRepositoryInterface */
	private $repository;

	/** @var ProviderAdapterInterface */
	private $adapter;

	/** @var object|callable|null */
	private $logger;

	/**
	 * @param PrincipalRepositoryInterface|null $repository
	 * @param ProviderAdapterInterface|null     $adapter
	 * @param object|callable|null              $logger
	 */
	public function __construct(
		PrincipalRepositoryInterface $repository = null,
		ProviderAdapterInterface $adapter = null,
		$logger = null
	) {
		$this->repository = $repository instanceof PrincipalRepositoryInterface
			? $repository
			: new WpPrincipalRepository();
		$this->adapter    = $adapter instanceof ProviderAdapterInterface
			? $adapter
			: new DokanProviderAdapter();
		$this->logger     = $logger;
	}

	/**
	 * @return PrincipalRepositoryInterface
	 */
	public function repository() {
		return $this->repository;
	}

	/**
	 * Idempotent P0 bootstrap. Returns the existing P0 when exactly one is
	 * active. Zero is created; more than one fails closed (P-02).
	 *
	 * @param int    $siteId
	 * @param string $label
	 * @param int    $actorId
	 * @return array{ok: bool, principal: Principal|null, reason: string}
	 */
	public function bootstrapSingleVendor( $siteId, $label = '', $actorId = 0 ) {
		$siteId = (int) $siteId > 0 ? (int) $siteId : 1;
		$active = $this->repository->activeSingleVendors( $siteId );

		if ( count( $active ) > 1 ) {
			$this->diagnose(
				self::REASON_CARDINALITY_MULTIPLE,
				[ 'site_id' => $siteId, 'count' => count( $active ) ]
			);

			return [
				'ok'        => false,
				'principal' => null,
				'reason'    => self::REASON_CARDINALITY_MULTIPLE,
			];
		}

		if ( 1 === count( $active ) ) {
			return [ 'ok' => true, 'principal' => $active[0], 'reason' => '' ];
		}

		$created = $this->repository->insertPrincipal( [
			'principal_key'  => PrincipalRef::PREFIX_SINGLE . $siteId,
			'principal_type' => Principal::TYPE_SINGLE_VENDOR,
			'status'         => Principal::STATUS_ACTIVE,
			'label'          => (string) $label,
			'site_id'        => $siteId,
			'provider_state' => Principal::PROVIDER_STATE_NOT_APPLICABLE,
			'created_by'     => (int) $actorId,
		] );

		if ( null === $created ) {
			// Unique-key race or failed insert: re-read once.
			$again = $this->repository->activeSingleVendors( $siteId );
			if ( 1 === count( $again ) ) {
				return [ 'ok' => true, 'principal' => $again[0], 'reason' => '' ];
			}
			$this->diagnose( self::REASON_INSERT_FAILED, [ 'site_id' => $siteId ] );

			return [ 'ok' => false, 'principal' => null, 'reason' => self::REASON_INSERT_FAILED ];
		}

		$this->audit(
			$created->id(),
			$actorId,
			'principal.created',
			[ 'type' => $created->type(), 'key' => $created->key(), 'site_id' => $siteId ]
		);

		return [ 'ok' => true, 'principal' => $created, 'reason' => '' ];
	}

	/**
	 * Idempotent Vendor Principal creation. The caller MUST have validated
	 * the Vendor identity through the provider adapter first; this method
	 * revalidates before returning the record.
	 *
	 * @param string $provider
	 * @param int    $vendorId
	 * @param string $label
	 * @param int    $siteId
	 * @param int    $actorId
	 * @return array{ok: bool, principal: Principal|null, reason: string}
	 */
	public function ensureProviderVendor( $provider, $vendorId, $label = '', $siteId = 0, $actorId = 0 ) {
		$provider = (string) $provider;
		$vendorId = (int) $vendorId;
		$siteId   = (int) $siteId > 0 ? (int) $siteId : 1;

		if ( '' === $provider || $vendorId < 1 ) {
			return [ 'ok' => false, 'principal' => null, 'reason' => self::REASON_PROVIDER_INVALID ];
		}

		$principal = $this->repository->findProviderVendor( $provider, $vendorId );
		if ( null === $principal ) {
			$principal = $this->repository->insertPrincipal( [
				'principal_key'      => PrincipalRef::PREFIX_MULTIVENDOR . $provider . ':' . $vendorId,
				'principal_type'     => Principal::TYPE_PROVIDER_VENDOR,
				'status'             => Principal::STATUS_ACTIVE,
				'label'              => (string) $label,
				'site_id'            => $siteId,
				'provider'           => $provider,
				'provider_vendor_id' => $vendorId,
				'provider_state'     => Principal::PROVIDER_STATE_VALID,
				'validated_at'       => gmdate( 'Y-m-d H:i:s' ),
				'created_by'         => (int) $actorId,
			] );

			if ( null === $principal ) {
				// Unique-key race: the other request already created it.
				$principal = $this->repository->findProviderVendor( $provider, $vendorId );
			}
			if ( null === $principal ) {
				$this->diagnose( self::REASON_INSERT_FAILED, [ 'provider' => $provider, 'vendor' => $vendorId ] );

				return [ 'ok' => false, 'principal' => null, 'reason' => self::REASON_INSERT_FAILED ];
			}

			$this->audit(
				$principal->id(),
				$actorId,
				'principal.created',
				[ 'type' => $principal->type(), 'key' => $principal->key(), 'provider' => $provider ]
			);
		}

		$revalidated = $this->revalidateProvider( $principal, $actorId );
		if ( ! $revalidated['ok'] ) {
			return [ 'ok' => false, 'principal' => null, 'reason' => $revalidated['reason'] ];
		}

		return [ 'ok' => true, 'principal' => $revalidated['principal'], 'reason' => '' ];
	}

	/**
	 * Revalidate a provider Principal through the approved adapter. An
	 * invalid/unavailable identity is persisted as a closed state and
	 * access is denied; no automatic re-binding occurs (OPEN-22).
	 *
	 * @param Principal $principal
	 * @param int       $actorId
	 * @return array{ok: bool, principal: Principal|null, state: string, reason: string}
	 */
	public function revalidateProvider( Principal $principal, $actorId = 0 ) {
		if ( ! $principal->isProviderVendor() ) {
			return [
				'ok'        => true,
				'principal' => $principal,
				'state'     => Principal::PROVIDER_STATE_NOT_APPLICABLE,
				'reason'    => '',
			];
		}

		$provider = (string) $principal->provider();
		$vendorId = (int) $principal->providerVendorId();
		$state    = Principal::PROVIDER_STATE_UNAVAILABLE;

		if ( (string) $this->adapter->id() !== $provider ) {
			$state = Principal::PROVIDER_STATE_INVALID;
		} elseif ( ! $this->adapter->isAvailable() ) {
			$state = Principal::PROVIDER_STATE_UNAVAILABLE;
		} elseif ( ! $this->adapter->isOperational() ) {
			$state = Principal::PROVIDER_STATE_UNAVAILABLE;
		} elseif ( ! $this->adapter->vendorExists( $vendorId ) ) {
			$state = Principal::PROVIDER_STATE_INVALID;
		} else {
			$state = Principal::PROVIDER_STATE_VALID;
		}

		$now          = gmdate( 'Y-m-d H:i:s' );
		$stateChanged = $principal->providerState() !== $state;
		$neverChecked = null === $principal->validatedAt();
		$updated      = false;
		if ( $stateChanged || $neverChecked ) {
			$updated = $this->repository->updatePrincipal(
				$principal->id(),
				[
					'provider_state' => $state,
					'validated_at'   => $now,
				]
			);
		}

		$fresh = $updated ? $this->repository->findById( $principal->id() ) : null;
		if ( null === $fresh ) {
			$fresh = $principal;
		}

		// Audit only an actual state transition (or the first validation)
		// so a healthy vendor does not grow the audit table per request.
		if ( $stateChanged || $neverChecked ) {
			$this->audit(
				$principal->id(),
				$actorId,
				'provider.revalidated',
				[ 'provider' => $provider, 'vendor' => $vendorId, 'state' => $state ]
			);
		}

		if ( Principal::PROVIDER_STATE_VALID === $state ) {
			return [ 'ok' => true, 'principal' => $fresh, 'state' => $state, 'reason' => '' ];
		}

		$reason = Principal::PROVIDER_STATE_INVALID === $state
			? self::REASON_PROVIDER_INVALID
			: self::REASON_PROVIDER_UNAVAILABLE;
		$this->diagnose( $reason, [ 'provider' => $provider, 'vendor' => $vendorId ] );

		return [ 'ok' => false, 'principal' => null, 'state' => $state, 'reason' => $reason ];
	}

	/**
	 * @param int|null             $principalId
	 * @param int                  $actorId
	 * @param string               $action
	 * @param array<string, mixed> $detail
	 * @return void
	 */
	private function audit( $principalId, $actorId, $action, array $detail = [] ) {
		try {
			$this->repository->audit( $principalId, (int) $actorId, (string) $action, $detail );
		} catch ( \Throwable $error ) {
			unset( $error ); // Audit failure never changes a lifecycle decision.
		}
	}

	/**
	 * @param string               $reason
	 * @param array<string, mixed> $extra
	 * @return void
	 */
	private function diagnose( $reason, array $extra = [] ) {
		$logger = $this->logger;
		if ( null === $logger && class_exists( CoreLogger::class ) ) {
			$logger = new CoreLogger( 'core.principal' );
		}
		if ( null === $logger ) {
			return;
		}

		$context = array_merge( [ 'reason' => (string) $reason ], $extra );
		try {
			if ( is_object( $logger ) && method_exists( $logger, 'warning' ) ) {
				$logger->warning( 'principal lifecycle denied', $context );

				return;
			}
			if ( is_callable( $logger ) ) {
				call_user_func( $logger, 'warning', 'principal lifecycle denied', $context );
			}
		} catch ( \Throwable $error ) {
			unset( $error );
		}
	}
}
