<?php
/**
 * Principal resolution (Phase 8.2; P8-D8/P8-D9/P8-D10).
 *
 * Mode + actor → explicit Principal REFERENCE (or a typed fail-closed
 * denial). Resolution is per request and never consults a global
 * "current Principal".
 *
 * Single-vendor mode (no supported provider present):
 *   the ONE persisted active P0 record for the site. The reference is
 *   site-scoped and never derived from an administrator user id, so
 *   replacing the WordPress administrator cannot change it (P8-D10 §2.2).
 *   Zero active P0 records deny; more than one deny (P-02).
 *
 * Multivendor mode (Dokan present):
 *   only after the adapter validates a vendor. For a Representative the
 *   vendor comes from the actor's own ACTIVE representative agreement;
 *   for a Marketer it comes from the supervising Representative (and is
 *   cross-checked against the Marketer's own agreement when one exists).
 *   Zero or multiple candidates, a non-Representative supervisor, or an
 *   invalid vendor all DENY — no arbitrary selection (P8-D10 §2.4/§7).
 *   The Vendor Principal record is created idempotently only AFTER the
 *   adapter validation succeeds (P-03 / OPEN-22); an invalid or
 *   unavailable provider identity is persisted closed and denied.
 *
 * P0 is created by the controlled installation/migration pass, never by a
 * request (P-02). If storage is unavailable this resolver fails closed
 * rather than falling back to a derived identity.
 *
 * @package SMA\Portal
 */

namespace SMA\Portal;

use SMA\Commercial\Shared\AgreementVocabulary;
use SMA\Commercial\Shared\CommercialGateway;
use SMA\Core\Principal\Principal;
use SMA\Core\Principal\PrincipalLifecycleService;
use SMA\Core\Principal\PrincipalRepositoryInterface;
use SMA\Core\Principal\WpPrincipalRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class PrincipalResolver {

	const REASON_NO_IDENTITY          = 'no_identity';
	const REASON_PROVIDER_PARTIAL     = 'provider_partial';
	const REASON_NO_PRINCIPAL         = 'no_principal';
	const REASON_AMBIGUOUS_PRINCIPAL  = 'ambiguous_principal';
	const REASON_INVALID_VENDOR       = 'invalid_vendor';
	const REASON_NO_SUPERVISOR        = 'no_supervisor';
	const REASON_SUPERVISION_MISMATCH = 'supervision_mismatch';

	/**
	 * @var CommercialGateway
	 */
	private $gateway;

	/**
	 * @var ProviderAdapterInterface
	 */
	private $adapter;

	/**
	 * @var object|callable|null
	 */
	private $logger;

	/**
	 * @var PrincipalRepositoryInterface
	 */
	private $repository;

	/**
	 * @var PrincipalLifecycleService
	 */
	private $lifecycle;

	/**
	 * @param CommercialGateway|null            $gateway
	 * @param ProviderAdapterInterface|null     $adapter
	 * @param object|callable|null              $logger        Optional diagnostic seam.
	 * @param PrincipalRepositoryInterface|null $repository    Persisted Principal store.
	 * @param PrincipalLifecycleService|null    $lifecycle     Controlled creation/revalidation.
	 */
	public function __construct(
		$gateway = null,
		ProviderAdapterInterface $adapter = null,
		$logger = null,
		PrincipalRepositoryInterface $repository = null,
		PrincipalLifecycleService $lifecycle = null
	) {
		$this->gateway  = $gateway instanceof CommercialGateway ? $gateway : new CommercialGateway();
		$this->adapter  = $adapter instanceof ProviderAdapterInterface ? $adapter : new DokanProviderAdapter();
		$this->logger   = $logger;
		$this->repository = $repository instanceof PrincipalRepositoryInterface
			? $repository
			: new WpPrincipalRepository();
		$this->lifecycle = $lifecycle instanceof PrincipalLifecycleService
			? $lifecycle
			: new PrincipalLifecycleService( $this->repository, $this->adapter, $logger );
	}

	/**
	 * @param array<string, mixed>|null $identity
	 * @param int|null                  $userId
	 * @return array{ok: bool, principal: PrincipalRef|null, reason: string, status: int}
	 */
	public function resolve( $identity, $userId = null ) {
		if ( ! is_array( $identity ) || ! isset( $identity['role'] ) ) {
			return $this->deny( self::REASON_NO_IDENTITY );
		}

		$userId = null !== $userId ? (int) $userId : (int) ( $identity['userId'] ?? 0 );
		$role   = (string) $identity['role'];

		if ( ! in_array( $role, [ PortalIdentityResolver::ROLE_REPRESENTATIVE, PortalIdentityResolver::ROLE_MARKETER, PortalIdentityResolver::ROLE_AFFILIATE, PortalIdentityResolver::ROLE_PRINCIPAL ], true ) ) {
			return $this->deny( self::REASON_NO_IDENTITY );
		}

		if ( PortalIdentityResolver::ROLE_PRINCIPAL === $role ) {
			return $this->resolvePrincipalManager( $identity );
		}

		if ( $this->adapter->isAvailable() ) {
			if ( ! $this->adapter->isOperational() ) {
				$this->diagnose( self::REASON_PROVIDER_PARTIAL, $this->adapter->capabilities() );

				return $this->deny( self::REASON_PROVIDER_PARTIAL );
			}

			return $this->resolveMultivendor( $identity, $userId );
		}

		// Single-vendor path: no provider function is called at all
		// (isAvailable() returned false without a validation call).
		return $this->resolveSingleVendor();
	}

	/**
	 * Resolve the durable Principal bound to a Business Manager user. The
	 * binding is stored (never inferred); zero or multiple bindings, a
	 * missing Principal, an inactive Principal or a provider Principal that
	 * is not valid all fail closed.
	 *
	 * @param array<string, mixed> $identity Resolved identity.
	 * @return array{ok: bool, principal: PrincipalRef|null, reason: string, status: int}
	 */
	private function resolvePrincipalManager( $identity ) {
		$profile = isset( $identity['profile'] ) && is_array( $identity['profile'] ) ? $identity['profile'] : [];
		$keys    = isset( $profile['principal_keys'] ) && is_array( $profile['principal_keys'] )
			? array_values( array_filter( array_map( 'strval', $profile['principal_keys'] ) ) )
			: [];

		if ( empty( $keys ) ) {
			return $this->deny( self::REASON_NO_PRINCIPAL );
		}
		if ( count( $keys ) > 1 ) {
			return $this->deny( self::REASON_AMBIGUOUS_PRINCIPAL );
		}

		$principal = $this->repository->findByKey( (string) $keys[0] );
		if ( ! $principal instanceof Principal || ! $principal->isActive() ) {
			return $this->deny( self::REASON_NO_PRINCIPAL );
		}
		if ( $principal->isProviderVendor() ) {
			if ( Principal::PROVIDER_STATE_VALID !== $principal->providerState() ) {
				return $this->deny( self::REASON_INVALID_VENDOR );
			}
			if ( $this->adapter->isAvailable()
				&& ( ! $this->adapter->isOperational() || ! $this->adapter->vendorExists( $principal->providerVendorId() ) ) ) {
				return $this->deny( self::REASON_INVALID_VENDOR );
			}
		}

		return $this->allow( $principal->toRef() );
	}

	/**
	 * Resolve the ONE persisted active P0 record for this site. Zero and
	 * multiple records fail closed (P-02). Creation belongs to the
	 * controlled installation/migration pass, never to a request.
	 *
	 * @return array{ok: bool, principal: PrincipalRef|null, reason: string, status: int}
	 */
	private function resolveSingleVendor() {
		$siteId = $this->siteId();
		$active = $this->repository->activeSingleVendors( $siteId );

		if ( count( $active ) > 1 ) {
			$this->diagnose( self::REASON_AMBIGUOUS_PRINCIPAL, [ 'site_id' => $siteId, 'count' => count( $active ) ] );

			return $this->deny( self::REASON_AMBIGUOUS_PRINCIPAL );
		}
		if ( 1 !== count( $active ) ) {
			$this->diagnose( self::REASON_NO_PRINCIPAL, [ 'site_id' => $siteId ] );

			return $this->deny( self::REASON_NO_PRINCIPAL );
		}

		$principal = $active[0];
		if ( ! $principal instanceof Principal || ! $principal->isActive() ) {
			return $this->deny( self::REASON_NO_PRINCIPAL );
		}

		return $this->allow( $principal->toRef() );
	}

	/**
	 * @param array<string, mixed> $identity
	 * @param int                  $userId
	 * @return array{ok: bool, principal: PrincipalRef|null, reason: string, status: int}
	 */
	private function resolveMultivendor( $identity, $userId ) {
		$role = (string) $identity['role'];

		if ( PortalIdentityResolver::ROLE_REPRESENTATIVE === $role ) {
			$vendorIds = $this->representativeVendorIds( $userId );
		} elseif ( PortalIdentityResolver::ROLE_AFFILIATE === $role ) {
			$vendorIds = $this->affiliateVendorIds( $userId );
		} else {
			$profile  = isset( $identity['profile'] ) && is_array( $identity['profile'] ) ? $identity['profile'] : [];
			$parentId = (int) ( $profile['parent'] ?? 0 );
			if ( $parentId < 1 ) {
				return $this->deny( self::REASON_NO_SUPERVISOR );
			}
			if ( ! $this->gateway->isRepresentative( $parentId ) ) {
				// `representative_only` hierarchy: a Marketer parent
				// (nested marketers) is an unresolved policy (G.5), so it
				// fails closed rather than inventing a chain walk.
				return $this->deny( self::REASON_SUPERVISION_MISMATCH );
			}

			$repVendors = $this->representativeVendorIds( $parentId );
			$ownVendors = $this->marketerVendorIds( $userId );

			if ( ! empty( $repVendors ) && ! empty( $ownVendors ) ) {
				$vendorIds = array_values( array_intersect( $repVendors, $ownVendors ) );
				if ( empty( $vendorIds ) ) {
					return $this->deny( self::REASON_SUPERVISION_MISMATCH );
				}
			} elseif ( ! empty( $repVendors ) ) {
				$vendorIds = $repVendors;
			} else {
				$vendorIds = $ownVendors;
			}
		}

		$vendorIds = array_values( array_unique( array_filter( array_map( 'intval', $vendorIds ) ) ) );

		if ( empty( $vendorIds ) ) {
			return $this->deny( self::REASON_NO_PRINCIPAL );
		}
		if ( count( $vendorIds ) > 1 ) {
			// MVP has no multi-Principal UX (P8-D10 §2.3.4).
			return $this->deny( self::REASON_AMBIGUOUS_PRINCIPAL );
		}

		$vendorId = (int) $vendorIds[0];
		if ( ! $this->adapter->vendorExists( $vendorId ) ) {
			$this->diagnose( self::REASON_INVALID_VENDOR, [ 'vendor' => $vendorId ] );

			return $this->deny( self::REASON_INVALID_VENDOR );
		}

		// Vendor Principal creation is idempotent and happens ONLY after the
		// adapter proved the vendor exists (P-03). The service revalidates
		// and persists the provider state; an invalid/unavailable identity
		// is denied (OPEN-22).
		$ensured = $this->lifecycle->ensureProviderVendor(
			(string) $this->adapter->id(),
			$vendorId,
			(string) $this->adapter->vendorLabel( $vendorId ),
			$this->siteId(),
			$userId
		);

		if ( empty( $ensured['ok'] ) || ! ( $ensured['principal'] ?? null ) instanceof Principal ) {
			$this->diagnose(
				self::REASON_INVALID_VENDOR,
				[
					'vendor' => $vendorId,
					'reason' => (string) ( $ensured['reason'] ?? '' ),
				]
			);

			return $this->deny( self::REASON_INVALID_VENDOR );
		}

		return $this->allow( $ensured['principal']->toRef() );
	}

	/**
	 * Active representative agreements where the actor is the party.
	 *
	 * @param int $representativeId
	 * @return int[]
	 */
	private function representativeVendorIds( $representativeId ) {
		return $this->vendorIdsFor(
			AgreementVocabulary::CATEGORY_REPRESENTATIVES,
			(int) $representativeId
		);
	}

	/**
	 * Active marketer agreements where the actor is the party.
	 *
	 * @param int $marketerId
	 * @return int[]
	 */
	private function marketerVendorIds( $marketerId ) {
		return $this->vendorIdsFor(
			AgreementVocabulary::CATEGORY_MARKETERS,
			(int) $marketerId
		);
	}

	/**
	 * Active affiliate agreements where the actor is the party.
	 *
	 * @param int $affiliateId
	 * @return int[]
	 */
	private function affiliateVendorIds( $affiliateId ) {
		return $this->vendorIdsFor(
			AgreementVocabulary::CATEGORY_AFFILIATES,
			(int) $affiliateId
		);
	}

	/**
	 * @param string $category
	 * @param int    $partyId
	 * @return int[]
	 */
	private function vendorIdsFor( $category, $partyId ) {
		if ( $partyId < 1 ) {
			return [];
		}

		$ids = $this->gateway->listAgreementIds( [
			'category' => (string) $category,
			'party'    => $partyId,
			'status'   => AgreementVocabulary::STATUS_ACTIVE,
		] );

		$vendors = [];
		foreach ( $ids as $id ) {
			$record = $this->gateway->readAgreement( (int) $id );
			if ( ! is_array( $record ) ) {
				continue;
			}
			if ( (string) ( $record['category'] ?? '' ) !== (string) $category ) {
				continue;
			}
			if ( (int) ( $record['party'] ?? 0 ) !== $partyId ) {
				continue;
			}
			$vendorId = (int) ( $record['vendor'] ?? 0 );
			if ( $vendorId > 0 ) {
				$vendors[] = $vendorId;
			}
		}

		return array_values( array_unique( $vendors ) );
	}

	/**
	 * @param PrincipalRef $principal
	 * @return array{ok: bool, principal: PrincipalRef, reason: string, status: int}
	 */
	private function allow( PrincipalRef $principal ) {
		return [
			'ok'        => true,
			'principal' => $principal,
			'reason'    => '',
			'status'    => 200,
		];
	}

	/**
	 * @param string $reason
	 * @return array{ok: bool, principal: null, reason: string, status: int}
	 */
	private function deny( $reason ) {
		return [
			'ok'        => false,
			'principal' => null,
			'reason'    => (string) $reason,
			'status'    => 403,
		];
	}

	/**
	 * Diagnostic through the existing Core logging channel when wired.
	 * Logging failure never widens access and never breaks the request.
	 *
	 * @param string               $reason
	 * @param array<string, mixed> $extra
	 * @return void
	 */
	private function diagnose( $reason, array $extra = [] ) {
		if ( null === $this->logger ) {
			return;
		}

		$context = array_merge( [ 'reason' => (string) $reason ], $extra );
		try {
			if ( is_object( $this->logger ) && method_exists( $this->logger, 'warning' ) ) {
				$this->logger->warning( 'portal principal resolution denied', $context );
				return;
			}
			if ( is_callable( $this->logger ) ) {
				call_user_func( $this->logger, 'warning', 'portal principal resolution denied', $context );
			}
		} catch ( \Throwable $error ) {
			unset( $error ); // Fail-safe: diagnostics never change a decision.
		}
	}

	/**
	 * @return int
	 */
	private function siteId() {
		$siteId = function_exists( 'get_current_blog_id' ) ? (int) get_current_blog_id() : 1;

		return $siteId > 0 ? $siteId : 1;
	}
}
