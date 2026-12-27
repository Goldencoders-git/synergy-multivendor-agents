<?php
/**
 * Principal-scoped, read-only portal data (Phase 8.2).
 *
 * Every method takes the resolved identity AND the resolved Principal
 * reference and returns only records that belong to BOTH:
 *   - the party/actor is derived from the identity, never from a request
 *     parameter;
 *   - in multivendor mode the record's vendor must equal the Principal's
 *     validated vendor.
 *
 * The payloads are deliberately narrow allow-lists. No contract terms,
 * balances, payouts, settlement history or cross-participant collections
 * are produced. Customer contact data is produced ONLY by customers(),
 * only for an Offline Marketer, and only for a customer that is assigned
 * to that Marketer or whose order is attributed to that Marketer
 * (BIZ-D021). Reads only — there is no mutation path in this class.
 *
 * Financial visibility note: the owner-authorized Phase 8.2 closure
 * mission explicitly permits a Marketer to see their own attributed orders
 * plus exactly: order id, order status, commission id, commission base,
 * commission amount and commission status. Nothing else financial is
 * exposed (no balances, payouts, settlements or ledgers). This narrow,
 * read-only exception is recorded against the earlier 8.3 assignment in
 * the closure report.
 *
 * @package SMA\Portal
 */

namespace SMA\Portal;

use SMA\Commercial\Attribution\AttributionVocabulary;
use SMA\Commercial\Shared\AgreementVocabulary;
use SMA\Commercial\Shared\CommercialGateway;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class PortalDataService {

	/**
	 * @var CommercialGateway
	 */
	private $gateway;

	/**
	 * @var MarketerAccessMode
	 */
	private $accessModes;

	/**
	 * @var CustomerAssignmentService
	 */
	private $assignments;

	/**
	 * @param CommercialGateway|null          $gateway
	 * @param MarketerAccessMode|null         $accessModes
	 * @param CustomerAssignmentService|null  $assignments
	 */
	public function __construct( $gateway = null, $accessModes = null, $assignments = null ) {
		$this->gateway     = $gateway instanceof CommercialGateway ? $gateway : new CommercialGateway();
		$this->accessModes = $accessModes instanceof MarketerAccessMode ? $accessModes : new MarketerAccessMode( $this->gateway );
		$this->assignments = $assignments instanceof CustomerAssignmentService
			? $assignments
			: new CustomerAssignmentService( $this->gateway );
	}

	/**
	 * Own agreements, principal-scoped. Financial `terms` are never read
	 * into the payload.
	 *
	 * @param array<string, mixed> $identity
	 * @param PrincipalRef         $principal
	 * @return array<int, array<string, mixed>>
	 */
	public function agreements( $identity, PrincipalRef $principal ) {
		$userId = (int) ( $identity['userId'] ?? 0 );
		$role   = (string) ( $identity['role'] ?? '' );
		if ( $userId < 1 ) {
			return [];
		}

		if ( PortalIdentityResolver::ROLE_REPRESENTATIVE === $role ) {
			$categories = [ AgreementVocabulary::CATEGORY_REPRESENTATIVES, AgreementVocabulary::CATEGORY_AFFILIATES ];
		} elseif ( PortalIdentityResolver::ROLE_AFFILIATE === $role ) {
			$categories = [ AgreementVocabulary::CATEGORY_AFFILIATES ];
		} else {
			$categories = [ AgreementVocabulary::CATEGORY_MARKETERS ];
		}

		$items = [];
		foreach ( $categories as $category ) {
			foreach ( $this->gateway->listAgreementIds( [ 'category' => $category, 'party' => $userId ] ) as $id ) {
				$record = $this->gateway->readAgreement( (int) $id );
				if ( ! is_array( $record ) ) {
					continue;
				}
				if ( (string) ( $record['category'] ?? '' ) !== (string) $category ) {
					continue;
				}
				if ( (int) ( $record['party'] ?? 0 ) !== $userId ) {
					continue;
				}
				if ( ! $this->belongsToPrincipal( (int) ( $record['vendor'] ?? 0 ), $principal ) ) {
					continue;
				}

				$items[] = [
					'id'         => (int) ( $record['id'] ?? 0 ),
					'category'   => (string) $category,
					'status'     => (string) ( $record['status'] ?? '' ),
					'valid_from' => isset( $record['validFrom'] ) ? $record['validFrom'] : null,
					'valid_to'   => isset( $record['validTo'] ) ? $record['validTo'] : null,
					'created_at' => (int) ( $record['createdAt'] ?? 0 ),
				];
			}
		}

		usort( $items, static function ( $a, $b ) {
			return (int) $a['id'] <=> (int) $b['id'];
		} );

		return $items;
	}

	/**
	 * Supervision summary:
	 *   Representative → own direct Marketers only (id + display name);
	 *   Marketer       → the supervising Representative + the assigned
	 *                    access mode.
	 *
	 * The Marketer type is the Representative-assigned Online/Offline mode
	 * (BIZ-D021). An absent or invalid mode fails safe to Online, so
	 * contact_access is false unless the Representative explicitly set
	 * Offline. The mode is read per request: a change is effective
	 * immediately and affects future access only.
	 *
	 * @param array<string, mixed> $identity
	 * @param PrincipalRef         $principal
	 * @return array<string, mixed>
	 */
	public function supervision( $identity, PrincipalRef $principal ) {
		$role   = (string) ( $identity['role'] ?? '' );
		$userId = (int) ( $identity['userId'] ?? 0 );

		if ( PortalIdentityResolver::ROLE_MARKETER === $role ) {
			$profile  = isset( $identity['profile'] ) && is_array( $identity['profile'] ) ? $identity['profile'] : [];
			$parentId = (int) ( $profile['parent'] ?? 0 );
			$mode     = $this->accessModes->mode( $userId );

			return [
				'role'           => PortalIdentityResolver::ROLE_MARKETER,
				'supervisor'     => $this->participantRef( $parentId ),
				'access_mode'    => $mode,
				'contact_access' => MarketerAccessMode::MODE_OFFLINE === $mode,
			];
		}

		if ( PortalIdentityResolver::ROLE_AFFILIATE === $role ) {
			$vendors = [];
			foreach ( $this->agreements( $identity, $principal ) as $agreement ) {
				if ( AgreementVocabulary::STATUS_ACTIVE !== (string) ( $agreement['status'] ?? '' ) ) {
					continue;
				}
				$vendors[ (int) $agreement['id'] ] = (int) ( $agreement['id'] ?? 0 );
			}
			$affiliations = [];
			foreach ( $this->gateway->listAgreementIds( [
				'category' => AgreementVocabulary::CATEGORY_AFFILIATES,
				'party'    => $userId,
				'status'   => AgreementVocabulary::STATUS_ACTIVE,
			] ) as $agreementId ) {
				$record = $this->gateway->readAgreement( (int) $agreementId );
				if ( ! is_array( $record ) || (int) ( $record['party'] ?? 0 ) !== $userId ) {
					continue;
				}
				if ( ! $this->belongsToPrincipal( (int) ( $record['vendor'] ?? 0 ), $principal ) ) {
					continue;
				}
				$vendorId = (int) ( $record['vendor'] ?? 0 );
				if ( $vendorId > 0 ) {
					$affiliations[] = [
						'id'     => $vendorId,
						'name'   => $this->displayName( $vendorId ),
						'status' => AgreementVocabulary::STATUS_ACTIVE,
					];
				}
			}

			return [
				'role'           => PortalIdentityResolver::ROLE_AFFILIATE,
				'affiliations'   => $affiliations,
				'marketers'      => [],
				'access_mode'    => null,
				'contact_access' => false,
			];
		}

		$marketers = [];
		foreach ( $this->gateway->listMarketerProfiles() as $marketerId => $profile ) {
			$marketerId = (int) $marketerId;
			if ( $marketerId < 1 || ! is_array( $profile ) ) {
				continue;
			}
			if ( (int) ( $profile['parent'] ?? 0 ) !== $userId ) {
				continue;
			}
			if ( AgreementVocabulary::ENROLLMENT_ACTIVE !== (string) ( $profile['status'] ?? '' ) ) {
				continue;
			}
			if ( ! $this->marketerBelongsToPrincipal( $marketerId, $principal ) ) {
				continue;
			}

			$marketers[] = [
				'id'     => $marketerId,
				'name'   => $this->displayName( $marketerId ),
				'status' => AgreementVocabulary::ENROLLMENT_ACTIVE,
			];
		}

		return [
			'role'           => PortalIdentityResolver::ROLE_REPRESENTATIVE,
			'marketers'      => $marketers,
			'access_mode'    => null,
			'contact_access' => false,
		];
	}

	/**
	 * Online Marketer order visibility: own attributed orders and the
	 * approved limited fields only.
	 *
	 * @param array<string, mixed> $identity
	 * @param PrincipalRef         $principal
	 * @return array<int, array<string, mixed>>
	 */
	public function orders( $identity, PrincipalRef $principal ) {
		$userId = (int) ( $identity['userId'] ?? 0 );
		$role   = (string) ( $identity['role'] ?? '' );
		if ( $userId < 1 || PortalIdentityResolver::ROLE_MARKETER !== $role ) {
			return [];
		}

		$orderIds = [];
		foreach ( $this->gateway->listAttributionIds( [ 'party' => $userId ] ) as $attributionId ) {
			$attribution = $this->gateway->readAttribution( (int) $attributionId );
			if ( ! is_array( $attribution ) ) {
				continue;
			}
			if ( (int) ( $attribution['party'] ?? 0 ) !== $userId ) {
				continue;
			}
			if ( AttributionVocabulary::ATTR_STATUS_ATTRIBUTED !== (string) ( $attribution['status'] ?? '' ) ) {
				continue;
			}
			if ( ! $this->belongsToPrincipal( (int) ( $attribution['vendor'] ?? 0 ), $principal ) ) {
				continue;
			}
			$orderId = (int) ( $attribution['order'] ?? 0 );
			if ( $orderId > 0 ) {
				$orderIds[ $orderId ] = $orderId;
			}
		}

		ksort( $orderIds );

		$rows = [];
		foreach ( $orderIds as $orderId ) {
			$status     = $this->gateway->readOrderStatus( $orderId );
			$commission = $this->commissionRows( $userId, $orderId );

			if ( empty( $commission ) ) {
				$rows[] = [
					'order_id'           => (int) $orderId,
					'order_status'       => null === $status ? null : (string) $status,
					'commission_id'      => 0,
					'commission_base'    => null,
					'commission_amount'  => null,
					'commission_status'  => '',
				];
				continue;
			}

			foreach ( $commission as $row ) {
				$row['order_id']     = (int) $orderId;
				$row['order_status'] = null === $status ? null : (string) $status;
				$rows[]             = $row;
			}
		}

		return $rows;
	}

	/**
	 * Server-side contact-permission derivation for the current identity.
	 * Only an active Marketer explicitly typed Offline may receive
	 * customer contact data (BIZ-D021). Representatives never do.
	 *
	 * @param array<string, mixed> $identity
	 * @return bool
	 */
	public function contactAccess( $identity ) {
		if ( ! is_array( $identity ) || PortalIdentityResolver::ROLE_MARKETER !== (string) ( $identity['role'] ?? '' ) ) {
			return false;
		}

		return $this->accessModes->allowsContact( (int) ( $identity['userId'] ?? 0 ) );
	}

	/**
	 * Offline Marketer customer-contact surface (BIZ-D021).
	 *
	 * Allowed customers are exactly:
	 *   - customers explicitly assigned to this Marketer under this
	 *     Principal; and
	 *   - customers whose order is attributed to this Marketer under this
	 *     Principal.
	 *
	 * Assignment and attribution are evaluated independently and are never
	 * treated as proof of each other. An Online Marketer (or a
	 * Representative) receives an empty result here; the REST layer also
	 * refuses the route with 403.
	 *
	 * Only contact allow-list fields are returned. No order, commission,
	 * balance, payout or settlement field is present.
	 *
	 * @param array<string, mixed> $identity
	 * @param PrincipalRef         $principal
	 * @return array<int, array<string, mixed>>
	 */
	public function customers( $identity, PrincipalRef $principal ) {
		$userId = (int) ( $identity['userId'] ?? 0 );
		$role   = (string) ( $identity['role'] ?? '' );
		if ( $userId < 1 || PortalIdentityResolver::ROLE_MARKETER !== $role ) {
			return [];
		}
		if ( ! $this->accessModes->allowsContact( $userId ) ) {
			return [];
		}

		$assigned = [];
		foreach ( $this->assignments->assignmentsForMarketer( $userId, $principal ) as $customerId ) {
			$customerId = (int) $customerId;
			if ( $customerId > 0 ) {
				$assigned[ $customerId ] = true;
			}
		}

		$attributed = [];
		foreach ( $this->gateway->listAttributionIds( [ 'party' => $userId ] ) as $attributionId ) {
			$attribution = $this->gateway->readAttribution( (int) $attributionId );
			if ( ! is_array( $attribution ) ) {
				continue;
			}
			if ( (int) ( $attribution['party'] ?? 0 ) !== $userId ) {
				continue;
			}
			if ( AttributionVocabulary::ATTR_STATUS_ATTRIBUTED !== (string) ( $attribution['status'] ?? '' ) ) {
				continue;
			}
			if ( ! $this->belongsToPrincipal( (int) ( $attribution['vendor'] ?? 0 ), $principal ) ) {
				continue;
			}

			$customerId = $this->orderCustomerId( (int) ( $attribution['order'] ?? 0 ) );
			if ( $customerId > 0 ) {
				$attributed[ $customerId ] = true;
			}
		}

		$customerIds = array_keys( $assigned + $attributed );
		sort( $customerIds );

		$rows = [];
		foreach ( $customerIds as $customerId ) {
			$customerId = (int) $customerId;
			if ( ! $this->isCustomerAccount( $customerId ) ) {
				continue;
			}

			$row = $this->contactRow( $customerId );
			if ( isset( $assigned[ $customerId ] ) && isset( $attributed[ $customerId ] ) ) {
				$row['source'] = 'assigned_and_attributed';
			} elseif ( isset( $assigned[ $customerId ] ) ) {
				$row['source'] = 'assigned';
			} else {
				$row['source'] = 'attributed';
			}
			$rows[] = $row;
		}

		return $rows;
	}

	/**
	 * Counts for the overview. Derived from the SAME principal-scoped
	 * reads, never from site-wide queries.
	 *
	 * @param array<string, mixed> $identity
	 * @param PrincipalRef         $principal
	 * @return array<string, int|null>
	 */
	public function counts( $identity, PrincipalRef $principal ) {
		$agreements = $this->agreements( $identity, $principal );
		$active     = 0;
		foreach ( $agreements as $agreement ) {
			if ( AgreementVocabulary::STATUS_ACTIVE === (string) ( $agreement['status'] ?? '' ) ) {
				$active++;
			}
		}

		$role       = (string) ( $identity['role'] ?? '' );
		$isMarketer = PortalIdentityResolver::ROLE_MARKETER === $role;
		$isMarketingActor = in_array( $role, [ PortalIdentityResolver::ROLE_MARKETER, PortalIdentityResolver::ROLE_AFFILIATE ], true );

		return [
			'agreements_total'  => count( $agreements ),
			'agreements_active' => $active,
			'supervision_total' => $isMarketingActor ? null : count( $this->supervision( $identity, $principal )['marketers'] ?? [] ),
			'orders_total'      => $isMarketer ? count( $this->orders( $identity, $principal ) ) : null,
		];
	}

	/**
	 * Links to the remaining legacy Representative pages (dashboard and
	 * documents). The three legacy withdraw pages are RETIRED and are
	 * never linked; withdrawals live in the portal Withdrawals section.
	 * Representative only.
	 *
	 * @param array<string, mixed> $identity
	 * @return array<int, array{key: string, url: string}>
	 */
	public function legacyLinks( $identity ) {
		if ( PortalIdentityResolver::ROLE_REPRESENTATIVE !== (string) ( $identity['role'] ?? '' ) ) {
			return [];
		}

		$base = function_exists( 'wc_get_page_permalink' ) ? (string) wc_get_page_permalink( 'myaccount' ) : '';
		if ( '' === $base ) {
			return [];
		}
		$base = rtrim( $base, '/' ) . '/';

		$links = [];
		foreach ( [ 'representative', 'representative-documents' ] as $endpoint ) {
			$links[] = [
				'key' => $endpoint,
				'url' => $base . $endpoint . '/',
			];
		}

		return $links;
	}

	/**
	 * @param int $userId
	 * @param int $orderId
	 * @return array<int, array<string, mixed>>
	 */
	private function commissionRows( $userId, $orderId ) {
		$rows = [];
		foreach ( $this->gateway->listCommissionIds( [ 'party' => $userId, 'order' => (int) $orderId ] ) as $commissionId ) {
			$record = $this->gateway->readCommission( (int) $commissionId );
			if ( ! is_array( $record ) ) {
				continue;
			}
			if ( (int) ( $record['party'] ?? 0 ) !== (int) $userId ) {
				continue;
			}
			if ( (int) ( $record['order'] ?? 0 ) !== (int) $orderId ) {
				continue;
			}

			$basis = isset( $record['basis'] ) && is_array( $record['basis'] ) ? $record['basis'] : [];
			$rows[] = [
				'commission_id'     => (int) ( $record['id'] ?? 0 ),
				'commission_base'   => isset( $basis['line_total'] ) && is_numeric( $basis['line_total'] )
					? (float) $basis['line_total']
					: null,
				'commission_amount' => isset( $record['amount'] ) && is_numeric( $record['amount'] )
					? (float) $record['amount']
					: null,
				'commission_status' => (string) ( $record['status'] ?? '' ),
			];
		}

		usort( $rows, static function ( $a, $b ) {
			return (int) $a['commission_id'] <=> (int) $b['commission_id'];
		} );

		return $rows;
	}

	/**
	 * Resolve the WooCommerce customer id for an order. A guest order
	 * (customer id 0) has no customer account to expose here.
	 *
	 * @param int $orderId
	 * @return int
	 */
	private function orderCustomerId( $orderId ) {
		$orderId = (int) $orderId;
		if ( $orderId < 1 || ! function_exists( 'wc_get_order' ) ) {
			return 0;
		}

		$order = wc_get_order( $orderId );
		if ( ! is_object( $order ) || ! method_exists( $order, 'get_customer_id' ) ) {
			return 0;
		}

		return (int) $order->get_customer_id();
	}

	/**
	 * A customer account is a real user that is not a portal actor and not
	 * an administrator. This keeps privileged accounts out of the contact
	 * surface even if an assignment record points at one.
	 *
	 * @param int $customerId
	 * @return bool
	 */
	private function isCustomerAccount( $customerId ) {
		$customerId = (int) $customerId;
		if ( $customerId < 1 || ! $this->gateway->userExists( $customerId ) ) {
			return false;
		}
		if ( $this->gateway->userCan( $customerId, 'manage_options' ) ) {
			return false;
		}
		if ( $this->gateway->userCan( $customerId, 'synergyAgent' ) ) {
			return false;
		}
		if ( $this->gateway->isRepresentative( $customerId ) ) {
			return false;
		}
		if ( null !== $this->gateway->enrollmentProfile( $customerId, CommercialGateway::META_MARKETER ) ) {
			return false;
		}

		return true;
	}

	/**
	 * Narrow contact allow-list. Billing details are the approved
	 * operational contact fields; no order, payment or financial data is
	 * read here.
	 *
	 * @param int $customerId
	 * @return array<string, mixed>
	 */
	private function contactRow( $customerId ) {
		$first = $this->userMeta( $customerId, 'billing_first_name' );
		$last  = $this->userMeta( $customerId, 'billing_last_name' );
		$name  = trim( $first . ' ' . $last );
		if ( '' === $name ) {
			$name = $this->displayName( $customerId );
		}

		return [
			'customer_id' => (int) $customerId,
			'name'        => $name,
			'email'       => $this->userMeta( $customerId, 'billing_email' ),
			'phone'       => $this->userMeta( $customerId, 'billing_phone' ),
			'address'     => [
				'line1'    => $this->userMeta( $customerId, 'billing_address_1' ),
				'line2'    => $this->userMeta( $customerId, 'billing_address_2' ),
				'city'     => $this->userMeta( $customerId, 'billing_city' ),
				'state'    => $this->userMeta( $customerId, 'billing_state' ),
				'postcode' => $this->userMeta( $customerId, 'billing_postcode' ),
				'country'  => $this->userMeta( $customerId, 'billing_country' ),
			],
		];
	}

	/**
	 * @param int    $userId
	 * @param string $key
	 * @return string
	 */
	private function userMeta( $userId, $key ) {
		if ( ! function_exists( 'get_user_meta' ) ) {
			return '';
		}

		$value = get_user_meta( (int) $userId, (string) $key, true );

		return is_scalar( $value ) ? (string) $value : '';
	}

	/**
	 * @param int $userId
	 * @return array{id: int, name: string, role: string}|null
	 */
	private function participantRef( $userId ) {
		$userId = (int) $userId;
		if ( $userId < 1 ) {
			return null;
		}

		return [
			'id'   => $userId,
			'name' => $this->displayName( $userId ),
			'role' => PortalIdentityResolver::ROLE_REPRESENTATIVE,
		];
	}

	/**
	 * @param int $userId
	 * @return string
	 */
	private function displayName( $userId ) {
		if ( ! function_exists( 'get_userdata' ) ) {
			return '';
		}
		$user = get_userdata( (int) $userId );
		if ( is_object( $user ) && isset( $user->display_name ) && is_string( $user->display_name ) ) {
			return $user->display_name;
		}

		return '';
	}

	/**
	 * @param int          $vendorId
	 * @param PrincipalRef $principal
	 * @return bool
	 */
	private function belongsToPrincipal( $vendorId, PrincipalRef $principal ) {
		if ( $principal->isSingleVendor() ) {
			return true;
		}

		return (int) $vendorId === (int) $principal->providerVendorId();
	}

	/**
	 * A listed Marketer must resolve to the Representative's Principal in
	 * multivendor mode. In single-vendor mode all direct children of the
	 * one Principal's Representative belong to it.
	 *
	 * @param int          $marketerId
	 * @param PrincipalRef $principal
	 * @return bool
	 */
	private function marketerBelongsToPrincipal( $marketerId, PrincipalRef $principal ) {
		if ( $principal->isSingleVendor() ) {
			return true;
		}

		$vendors = [];
		foreach ( $this->gateway->listAgreementIds( [
			'category' => AgreementVocabulary::CATEGORY_MARKETERS,
			'party'    => (int) $marketerId,
			'status'   => AgreementVocabulary::STATUS_ACTIVE,
		] ) as $id ) {
			$record = $this->gateway->readAgreement( (int) $id );
			if ( is_array( $record ) && (int) ( $record['party'] ?? 0 ) === (int) $marketerId ) {
				$vendors[] = (int) ( $record['vendor'] ?? 0 );
			}
		}

		// No agreement of its own: hierarchy membership is the only
		// signal, and the resolver already verified the chain/parent.
		if ( empty( $vendors ) ) {
			return true;
		}

		return in_array( (int) $principal->providerVendorId(), array_map( 'intval', $vendors ), true );
	}
}
