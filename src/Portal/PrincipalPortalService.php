<?php
/**
 * Principal / Business Manager portal read model (gap-closure mission).
 *
 * Every read is scoped to the RESOLVED Principal reference supplied by
 * the server pipeline, never to a request parameter:
 *
 *   - single-vendor Principal: the one site business (its scope is the
 *     whole installation);
 *   - provider-vendor Principal: only records whose vendor equals the
 *     Principal's validated provider vendor id.
 *
 * The payloads are narrow allow-lists. No contract terms, no customer
 * passwords or password hashes, no cross-Principal records. Reads only:
 * this class performs no commercial or financial mutation.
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

final class PrincipalPortalService {

	const MAX_ROWS = 500;

	/** @var CommercialGateway */
	private $gateway;

	/**
	 * @param CommercialGateway|null $gateway Gateway.
	 */
	public function __construct( $gateway = null ) {
		$this->gateway = $gateway instanceof CommercialGateway ? $gateway : new CommercialGateway();
	}

	/**
	 * Overview counts for the resolved Principal.
	 *
	 * @param PrincipalRef $principal Resolved Principal.
	 * @return array<string, int>
	 */
	public function counts( PrincipalRef $principal ) {
		$subordinates = $this->subordinates( $principal );
		$roles        = [ 'representative' => 0, 'marketer' => 0, 'affiliate' => 0 ];
		foreach ( $subordinates as $row ) {
			$role = (string) ( $row['role'] ?? '' );
			if ( isset( $roles[ $role ] ) ) {
				$roles[ $role ]++;
			}
		}

		$agreements = $this->agreements( $principal );
		$active     = 0;
		foreach ( $agreements as $row ) {
			if ( AgreementVocabulary::STATUS_ACTIVE === (string) ( $row['status'] ?? '' ) ) {
				$active++;
			}
		}

		return [
			'representatives_total' => $roles['representative'],
			'marketers_total'       => $roles['marketer'],
			'affiliates_total'      => $roles['affiliate'],
			'agreements_total'      => count( $agreements ),
			'agreements_active'     => $active,
			'customers_total'       => count( $this->customers( $principal ) ),
			'commissions_total'     => count( $this->commissions( $principal )['items'] ),
		];
	}

	/**
	 * Authorized subordinate entities in Principal scope.
	 *
	 * @param PrincipalRef $principal Resolved Principal.
	 * @return array<int, array<string, mixed>>
	 */
	public function subordinates( PrincipalRef $principal ) {
		$rows = [];
		$repIds = $this->representativeIds( $principal );

		foreach ( $repIds as $repId ) {
			$rows[] = [
				'id'          => (int) $repId,
				'name'        => $this->displayName( (int) $repId ),
				'role'        => PortalIdentityResolver::ROLE_REPRESENTATIVE,
				'status'      => $this->userIsRepresentative( (int) $repId ) ? 'active' : 'inactive',
				'parent_id'   => 0,
				'parent_name' => '',
			];
		}

		foreach ( $this->marketerIds( $principal, $repIds ) as $marketerId ) {
			$profile  = $this->gateway->enrollmentProfile( (int) $marketerId, CommercialGateway::META_MARKETER );
			$parentId = is_array( $profile ) ? (int) ( $profile['parent'] ?? 0 ) : 0;
			$rows[]   = [
				'id'          => (int) $marketerId,
				'name'        => $this->displayName( (int) $marketerId ),
				'role'        => PortalIdentityResolver::ROLE_MARKETER,
				'status'      => is_array( $profile ) ? (string) ( $profile['status'] ?? '' ) : '',
				'parent_id'   => $parentId,
				'parent_name' => $parentId > 0 ? $this->displayName( $parentId ) : '',
			];
		}

		foreach ( $this->affiliateIds( $principal ) as $affiliateId ) {
			$rows[] = [
				'id'          => (int) $affiliateId,
				'name'        => $this->displayName( (int) $affiliateId ),
				'role'        => PortalIdentityResolver::ROLE_AFFILIATE,
				'status'      => 'active',
				'parent_id'   => 0,
				'parent_name' => '',
			];
		}

		return $rows;
	}

	/**
	 * Agreements in Principal scope. Financial terms are never included.
	 *
	 * @param PrincipalRef $principal Resolved Principal.
	 * @return array<int, array<string, mixed>>
	 */
	public function agreements( PrincipalRef $principal ) {
		$filters = [];
		$vendor  = $this->scopeVendor( $principal );
		if ( null !== $vendor ) {
			$filters['vendor'] = $vendor;
		}

		$rows = [];
		foreach ( $this->gateway->listAgreementIds( $filters ) as $id ) {
			$record = $this->gateway->readAgreement( (int) $id );
			if ( ! is_array( $record ) ) {
				continue;
			}
			if ( null !== $vendor && (int) ( $record['vendor'] ?? 0 ) !== $vendor ) {
				continue;
			}
			$partyId = (int) ( $record['party'] ?? 0 );
			$rows[]  = [
				'id'          => (int) ( $record['id'] ?? 0 ),
				'category'    => (string) ( $record['category'] ?? '' ),
				'party'       => $partyId,
				'party_name'  => $partyId > 0 ? $this->displayName( $partyId ) : '',
				'status'      => (string) ( $record['status'] ?? '' ),
				'valid_from'  => isset( $record['validFrom'] ) ? $record['validFrom'] : null,
				'valid_to'    => isset( $record['validTo'] ) ? $record['validTo'] : null,
				'created_at'  => (int) ( $record['createdAt'] ?? 0 ),
				'history'     => is_array( $record['history'] ?? null ) ? count( $record['history'] ) : 0,
			];
		}

		usort( $rows, static function ( $a, $b ) {
			return (int) $a['id'] <=> (int) $b['id'];
		} );

		return $rows;
	}

	/**
	 * Customers in Principal scope, derived from attributed orders.
	 * Contact allow-list only: id, name, email, phone and order count.
	 * Never a password, password hash or unrelated customer.
	 *
	 * @param PrincipalRef $principal Resolved Principal.
	 * @return array<int, array<string, mixed>>
	 */
	public function customers( PrincipalRef $principal ) {
		$orderIds = $this->attributedOrderIds( $principal );
		if ( empty( $orderIds ) ) {
			return [];
		}

		$byCustomer = [];
		foreach ( $orderIds as $orderId ) {
			$customerId = $this->orderCustomerId( (int) $orderId );
			if ( $customerId < 1 ) {
				continue;
			}
			if ( ! isset( $byCustomer[ $customerId ] ) ) {
				$byCustomer[ $customerId ] = [ 'orders' => [], 'last_order' => 0 ];
			}
			$byCustomer[ $customerId ]['orders'][] = (int) $orderId;
			$byCustomer[ $customerId ]['last_order'] = max( $byCustomer[ $customerId ]['last_order'], (int) $orderId );
		}
		ksort( $byCustomer );

		$rows = [];
		foreach ( $byCustomer as $customerId => $data ) {
			if ( ! $this->gateway->userExists( (int) $customerId ) ) {
				continue;
			}
			$first = $this->userMeta( (int) $customerId, 'billing_first_name' );
			$last  = $this->userMeta( (int) $customerId, 'billing_last_name' );
			$name  = trim( $first . ' ' . $last );
			if ( '' === $name ) {
				$name = $this->displayName( (int) $customerId );
			}
			$rows[] = [
				'customer_id'   => (int) $customerId,
				'name'          => $name,
				'email'         => $this->userMeta( (int) $customerId, 'billing_email' ),
				'phone'         => $this->userMeta( (int) $customerId, 'billing_phone' ),
				'orders_count'  => count( $data['orders'] ),
				'last_order_id' => (int) $data['last_order'],
			];
		}

		return $rows;
	}

	/**
	 * Commission and attributed-order projection in Principal scope.
	 *
	 * @param PrincipalRef $principal Resolved Principal.
	 * @return array{items: array<int, array<string, mixed>>, totals: array<string, mixed>}
	 */
	public function commissions( PrincipalRef $principal ) {
		$orderIds = $this->attributedOrderIds( $principal );
		$items    = [];
		$totals   = [ 'count' => 0, 'by_status' => [] ];

		foreach ( $orderIds as $orderId ) {
			$orderStatus = $this->gateway->readOrderStatus( (int) $orderId );
			$commissionIds = $this->gateway->listCommissionIds( [ 'order' => (int) $orderId ] );
			if ( empty( $commissionIds ) ) {
				$items[] = [
					'commission_id' => 0,
					'order_id'      => (int) $orderId,
					'order_status'  => null === $orderStatus ? null : (string) $orderStatus,
					'party'         => 0,
					'party_name'    => '',
					'type'          => '',
					'amount'        => null,
					'status'        => '',
				];
				continue;
			}
			foreach ( $commissionIds as $commissionId ) {
				$record = $this->gateway->readCommission( (int) $commissionId );
				if ( ! is_array( $record ) ) {
					continue;
				}
				$partyId = (int) ( $record['party'] ?? 0 );
				$amount  = isset( $record['amount'] ) && is_numeric( $record['amount'] ) ? (float) $record['amount'] : 0.0;
				$status  = (string) ( $record['status'] ?? '' );
				$items[] = [
					'commission_id' => (int) ( $record['id'] ?? $commissionId ),
					'order_id'      => (int) $orderId,
					'order_status'  => null === $orderStatus ? null : (string) $orderStatus,
					'party'         => $partyId,
					'party_name'    => $partyId > 0 ? $this->displayName( $partyId ) : '',
					'type'          => (string) ( $record['type'] ?? '' ),
					'amount'        => $amount,
					'status'        => $status,
				];

				$totals['count']++;
				if ( ! isset( $totals['by_status'][ $status ] ) ) {
					$totals['by_status'][ $status ] = [ 'count' => 0, 'amount' => 0.0 ];
				}
				$totals['by_status'][ $status ]['count']++;
				$totals['by_status'][ $status ]['amount'] = round( $totals['by_status'][ $status ]['amount'] + $amount, 2 );
			}
		}

		usort( $items, static function ( $a, $b ) {
			if ( (int) $a['order_id'] === (int) $b['order_id'] ) {
				return (int) $a['commission_id'] <=> (int) $b['commission_id'];
			}
			return (int) $a['order_id'] <=> (int) $b['order_id'];
		} );

		return [ 'items' => $items, 'totals' => $totals ];
	}

	/* ------------------------------------------------------------------ */

	/**
	 * Vendor scope: null (single vendor) or the validated provider vendor id.
	 *
	 * @param PrincipalRef $principal Principal.
	 * @return int|null
	 */
	private function scopeVendor( PrincipalRef $principal ) {
		if ( $principal->isSingleVendor() ) {
			return null;
		}
		$vendor = (int) $principal->providerVendorId();

		return $vendor > 0 ? $vendor : -1;
	}

	/**
	 * @param PrincipalRef $principal Principal.
	 * @return int[]
	 */
	private function attributedOrderIds( PrincipalRef $principal ) {
		$vendor  = $this->scopeVendor( $principal );
		$filters = [
			'status' => AttributionVocabulary::ATTR_STATUS_ATTRIBUTED,
		];
		if ( null !== $vendor ) {
			$filters['vendor'] = $vendor;
		}

		$orders = [];
		foreach ( $this->gateway->listAttributionIds( $filters ) as $id ) {
			$record = $this->gateway->readAttribution( (int) $id );
			if ( ! is_array( $record ) ) {
				continue;
			}
			if ( AttributionVocabulary::ATTR_STATUS_ATTRIBUTED !== (string) ( $record['status'] ?? '' ) ) {
				continue;
			}
			if ( null !== $vendor && (int) ( $record['vendor'] ?? 0 ) !== $vendor ) {
				continue;
			}
			$orderId = (int) ( $record['order'] ?? 0 );
			if ( $orderId > 0 ) {
				$orders[ $orderId ] = $orderId;
			}
		}
		ksort( $orders );
		$orders = array_values( $orders );
		if ( count( $orders ) > self::MAX_ROWS ) {
			$orders = array_slice( $orders, 0, self::MAX_ROWS );
		}

		return $orders;
	}

	/**
	 * Representatives in Principal scope.
	 *
	 * @param PrincipalRef $principal Principal.
	 * @return int[]
	 */
	private function representativeIds( PrincipalRef $principal ) {
		$vendor = $this->scopeVendor( $principal );
		$ids    = [];

		if ( null === $vendor ) {
			if ( function_exists( 'get_users' ) ) {
				$users = get_users(
					[
						'role'   => 'representative',
						'fields' => 'ID',
						'number' => self::MAX_ROWS,
					]
				);
				foreach ( is_array( $users ) ? $users : [] as $uid ) {
					$ids[ (int) $uid ] = (int) $uid;
				}
			}
		} else {
			foreach ( $this->gateway->listAgreementIds( [
				'category' => AgreementVocabulary::CATEGORY_REPRESENTATIVES,
				'vendor'   => $vendor,
				'status'   => AgreementVocabulary::STATUS_ACTIVE,
			] ) as $agreementId ) {
				$record = $this->gateway->readAgreement( (int) $agreementId );
				if ( ! is_array( $record ) ) {
					continue;
				}
				if ( \SMA\Commercial\Shared\AgreementVocabulary::STATUS_ACTIVE !== (string) ( $record['status'] ?? '' ) ) {
					continue;
				}
				if ( (int) ( $record['vendor'] ?? 0 ) !== $vendor ) {
					continue;
				}
				$party = (int) ( $record['party'] ?? 0 );
				if ( $party > 0 ) {
					$ids[ $party ] = $party;
				}
			}
		}

		ksort( $ids );

		return array_slice( array_values( $ids ), 0, self::MAX_ROWS );
	}

	/**
	 * Marketers in Principal scope.
	 *
	 * @param PrincipalRef $principal Principal.
	 * @param int[]        $rep_ids   In-scope representatives.
	 * @return int[]
	 */
	private function marketerIds( PrincipalRef $principal, array $rep_ids ) {
		$vendor = $this->scopeVendor( $principal );
		$rep_lookup = array_fill_keys( array_map( 'intval', $rep_ids ), true );
		$ids        = [];

		$profiles = $this->gateway->listMarketerProfiles();
		foreach ( is_array( $profiles ) ? $profiles : [] as $marketerId => $profile ) {
			$marketerId = (int) $marketerId;
			if ( $marketerId < 1 || ! is_array( $profile ) ) {
				continue;
			}
			if ( AgreementVocabulary::ENROLLMENT_ACTIVE !== (string) ( $profile['status'] ?? '' ) ) {
				continue;
			}
			$parent = (int) ( $profile['parent'] ?? 0 );
			if ( null === $vendor ) {
				$ids[ $marketerId ] = $marketerId;
				continue;
			}
			if ( isset( $rep_lookup[ $parent ] ) ) {
				$ids[ $marketerId ] = $marketerId;
			}
		}

		if ( null !== $vendor ) {
			foreach ( $this->gateway->listAgreementIds( [
				'category' => AgreementVocabulary::CATEGORY_MARKETERS,
				'vendor'   => $vendor,
				'status'   => AgreementVocabulary::STATUS_ACTIVE,
			] ) as $agreementId ) {
				$record = $this->gateway->readAgreement( (int) $agreementId );
				if ( ! is_array( $record ) || (int) ( $record['vendor'] ?? 0 ) !== $vendor ) {
					continue;
				}
				if ( AgreementVocabulary::STATUS_ACTIVE !== (string) ( $record['status'] ?? '' ) ) {
					continue;
				}
				$party = (int) ( $record['party'] ?? 0 );
				if ( $party > 0 ) {
					$ids[ $party ] = $party;
				}
			}
		}

		ksort( $ids );

		return array_slice( array_values( $ids ), 0, self::MAX_ROWS );
	}

	/**
	 * Affiliates in Principal scope (active affiliate agreements).
	 *
	 * @param PrincipalRef $principal Principal.
	 * @return int[]
	 */
	private function affiliateIds( PrincipalRef $principal ) {
		$vendor  = $this->scopeVendor( $principal );
		$filters = [
			'category' => AgreementVocabulary::CATEGORY_AFFILIATES,
			'status'   => AgreementVocabulary::STATUS_ACTIVE,
		];
		if ( null !== $vendor ) {
			$filters['vendor'] = $vendor;
		}

		$ids = [];
		foreach ( $this->gateway->listAgreementIds( $filters ) as $agreementId ) {
			$record = $this->gateway->readAgreement( (int) $agreementId );
			if ( ! is_array( $record ) ) {
				continue;
			}
			if ( AgreementVocabulary::STATUS_ACTIVE !== (string) ( $record['status'] ?? '' ) ) {
				continue;
			}
			if ( null !== $vendor && (int) ( $record['vendor'] ?? 0 ) !== $vendor ) {
				continue;
			}
			$party = (int) ( $record['party'] ?? 0 );
			if ( $party > 0 ) {
				$ids[ $party ] = $party;
			}
		}
		ksort( $ids );

		return array_values( $ids );
	}

	/**
	 * @param int $userId User id.
	 * @return bool
	 */
	private function userIsRepresentative( $userId ) {
		return (bool) $this->gateway->isRepresentative( (int) $userId );
	}

	/**
	 * @param int $orderId Order id.
	 * @return int
	 */
	private function orderCustomerId( $orderId ) {
		if ( ! function_exists( 'wc_get_order' ) ) {
			return 0;
		}
		$order = wc_get_order( (int) $orderId );
		if ( ! is_object( $order ) || ! method_exists( $order, 'get_customer_id' ) ) {
			return 0;
		}

		return (int) $order->get_customer_id();
	}

	/**
	 * @param int    $userId User id.
	 * @param string $key    Meta key.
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
	 * @param int $userId User id.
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
}
