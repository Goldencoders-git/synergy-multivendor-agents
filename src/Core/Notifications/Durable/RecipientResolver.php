<?php
/**
 * Authoritative recipient resolution (ER-03a; P9-PO-24/P9-PO-25).
 *
 * Modules never supply a free recipient list. Audience hints are validated:
 *   - Administrator/Principal: live explicit Principal association rows;
 *   - Representative/Marketer: the acting user is re-validated from
 *     plugin records (role / active enrollment), never from a capability;
 *   - Vendor: provider-validated vendor identity; Dokan optional, with a
 *     Synergy vendor-role fallback when Dokan is absent.
 *
 * Historical rows snapshot the resolution basis; later relationship changes
 * never rewrite them (P9-PO-25).
 *
 * @package SMA\Core\Notifications\Durable
 */

namespace SMA\Core\Notifications\Durable;

use SMA\Commercial\Shared\CommercialGateway;
use SMA\Core\Principal\Principal;
use SMA\Core\Principal\PrincipalRepositoryInterface;
use SMA\Core\Principal\WpPrincipalRepository;
use SMA\Portal\DokanProviderAdapter;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class RecipientResolver {

	/** @var PrincipalRepositoryInterface */
	private $principals;

	/** @var CommercialGateway */
	private $gateway;

	/** @var callable|null fn(Principal): int[] */
	private $vendorUsers;

	/**
	 * @param PrincipalRepositoryInterface|null $principals
	 * @param CommercialGateway|null            $gateway
	 * @param callable|null                     $vendorUsers Test/extension seam.
	 */
	public function __construct(
		PrincipalRepositoryInterface $principals = null,
		CommercialGateway $gateway = null,
		$vendorUsers = null
	) {
		$this->principals = $principals instanceof PrincipalRepositoryInterface ? $principals : new WpPrincipalRepository();
		$this->gateway    = $gateway instanceof CommercialGateway ? $gateway : new CommercialGateway();
		$this->vendorUsers = is_callable( $vendorUsers ) ? $vendorUsers : null;
	}

	/**
	 * @param NotificationEvent $event
	 * @param Principal         $principal
	 * @return array<int, array<string, mixed>>
	 */
	public function resolve( NotificationEvent $event, Principal $principal ) {
		$audiences = $event->audiences();
		if ( empty( $audiences ) ) {
			$audiences = $principal->isProviderVendor()
				? [ NotificationDefaults::AUDIENCE_VENDOR, NotificationDefaults::AUDIENCE_ADMIN ]
				: [ NotificationDefaults::AUDIENCE_ADMIN ];
		}

		$out       = [];
		$seen      = [];
		$allowList = $event->recipientUserIds();
		foreach ( $audiences as $audience ) {
			$candidates = $this->candidatesFor( (string) $audience, $event, $principal );
			foreach ( $candidates as $candidate ) {
				$userId = (int) ( $candidate['user_id'] ?? 0 );
				if ( $userId < 1 ) {
					continue;
				}
				if ( ! empty( $allowList ) && ! in_array( $userId, $allowList, true ) ) {
					continue;
				}
				$key = $userId . ':' . (string) $audience;
				if ( isset( $seen[ $key ] ) ) {
					continue;
				}
				if ( in_array( (string) $audience, [ NotificationDefaults::AUDIENCE_ADMIN, NotificationDefaults::AUDIENCE_PRINCIPAL ], true ) ) {
					if ( ! ( new NotificationAuthorizer( $this->principals ) )->adminAuthorized( $userId, $principal->id(), $event->categoryKey() ) ) {
						continue;
					}
				}
				$seen[ $key ] = true;
				$out[]        = [
					'user_id'               => $userId,
					'principal_id'          => $principal->id(),
					'audience'              => (string) $audience,
					'resolution_basis'      => (string) ( $candidate['basis'] ?? 'authoritative_relationship' ),
					'relationship_snapshot' => [
						'principal_key' => $principal->key(),
						'audience'      => (string) $audience,
						'basis'         => (string) ( $candidate['basis'] ?? 'authoritative_relationship' ),
						'resolved_at'   => gmdate( 'Y-m-d H:i:s' ),
					],
				];
			}
		}

		return $out;
	}

	/**
	 * @param string            $audience
	 * @param NotificationEvent $event
	 * @param Principal         $principal
	 * @return array<int, array<string, mixed>>
	 */
	private function candidatesFor( $audience, NotificationEvent $event, Principal $principal ) {
		if ( NotificationDefaults::AUDIENCE_ADMIN === $audience || NotificationDefaults::AUDIENCE_PRINCIPAL === $audience ) {
			$out = [];
			foreach ( $this->principals->activeAssociations( $principal->id() ) as $row ) {
				$userId = (int) ( $row['user_id'] ?? ( $row['admin_user_id'] ?? ( $row['user'] ?? 0 ) ) );
				if ( $userId > 0 ) {
					$out[] = [ 'user_id' => $userId, 'basis' => 'principal_association' ];
				}
			}

			return $out;
		}

		if ( NotificationDefaults::AUDIENCE_REPRESENTATIVE === $audience ) {
			$userId = $event->recipientUserId();
			if ( $userId > 0 && $this->gateway->isRepresentative( $userId ) ) {
				return [ [ 'user_id' => $userId, 'basis' => 'representative_profile' ] ];
			}

			return [];
		}

		if ( NotificationDefaults::AUDIENCE_MARKETER === $audience ) {
			$userId = $event->recipientUserId();
			if ( $userId > 0 ) {
				$profile = $this->gateway->enrollmentProfile( $userId, CommercialGateway::META_MARKETER );
				if ( is_array( $profile ) && isset( $profile['status'] )
					&& \SMA\Commercial\Shared\AgreementVocabulary::ENROLLMENT_ACTIVE === (string) $profile['status'] ) {
					return [ [ 'user_id' => $userId, 'basis' => 'marketer_profile' ] ];
				}
			}

			return [];
		}

		if ( NotificationDefaults::AUDIENCE_VENDOR === $audience ) {
			return $this->vendorCandidates( $principal );
		}

		return [];
	}

	/**
	 * @param Principal $principal
	 * @return array<int, array<string, mixed>>
	 */
	private function vendorCandidates( Principal $principal ) {
		$userIds = [];
		if ( $this->vendorUsers !== null ) {
			$userIds = (array) call_user_func( $this->vendorUsers, $principal );
		} else {
			$userIds = $this->defaultVendorUsers( $principal );
		}

		$out = [];
		foreach ( array_unique( array_filter( array_map( 'intval', $userIds ) ) ) as $userId ) {
			$out[] = [ 'user_id' => (int) $userId, 'basis' => $principal->isProviderVendor() ? 'provider_vendor_identity' : 'site_vendor_role' ];
		}

		return $out;
	}

	/**
	 * Provider-first lookup; Dokan absence degrades to WooCommerce roles.
	 *
	 * @param Principal $principal
	 * @return int[]
	 */
	private function defaultVendorUsers( Principal $principal ) {
		if ( ! function_exists( 'get_users' ) ) {
			return [];
		}
		$adapter = new DokanProviderAdapter();
		if ( $adapter->isAvailable() && $adapter->isOperational() && $principal->isProviderVendor() ) {
			$ids = get_users( [ 'role' => 'seller', 'fields' => 'ID' ] );
			$out = [];
			foreach ( (array) $ids as $userId ) {
				if ( (int) $adapter->vendorIdForUser( (int) $userId ) === (int) $principal->providerVendorId() ) {
					$out[] = (int) $userId;
				}
			}

			return $out;
		}

		// Independent Synergy Vendor panel when Dokan is absent.
		$ids = get_users( [ 'role__in' => [ 'vendor', 'shop_manager' ], 'fields' => 'ID' ] );

		return array_map( 'intval', (array) $ids );
	}
}
