<?php
/**
 * Principal-scoped, read-only financial visibility (Phase 8.3; P8-D3).
 *
 * The service projects ONLY records that already exist from Phases 6–7:
 *
 *   - own commission obligations and their recorded statuses;
 *   - the durable `beneficiary_payable` balance (the same approved
 *     rollup P7.3 uses), rendered as an exact decimal string;
 *   - own paid amounts, taken from confirmed-success payment records;
 *   - own settlement-batch and payment history.
 *
 * Nothing is invented or recomputed: payable is a signed sum of POSTED
 * journal lines, paid is a sum of confirmed terminal payment records, and
 * history is a narrow allow-list over recorded batch/payment/commission
 * records. The mapping is recorded in
 * docs/decisions/p83-t3-ledger-mapping.md.
 *
 * Principal scoping (P8-D2/P8-D8/P8-D10):
 *   - the beneficiary id is always the authenticated user id;
 *   - the role allow-list is fixed by identity;
 *   - a record is visible only when its resolved vendor belongs to the
 *     selected Principal;
 *   - the durable balance has no vendor dimension, so a cross-Principal
 *     span fails closed with `cross_principal_financials` instead of
 *     aggregating another Principal's money.
 *
 * Reads only — there is no mutation path in this class.
 *
 * @package SMA\Portal
 */

namespace SMA\Portal;

use SMA\Commercial\Attribution\AttributionModule;
use SMA\Commercial\Attribution\FinancialAmount;
use SMA\Commercial\Settlement\SettlementService;
use SMA\Commercial\Settlement\SettlementVocabulary;
use SMA\Commercial\Shared\CommercialGateway;
use SMA\Core\Financial\Durable\FinancialCurrencies;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class PortalFinancialService {

	const STATUS_AVAILABLE             = 'available';
	const STATUS_CROSS_PRINCIPAL       = 'cross_principal_financials';
	const STATUS_DURABLE_UNAVAILABLE   = 'durable_unavailable';
	const STATUS_UNAVAILABLE           = 'unavailable';

	const REASON_NONE                  = '';
	const REASON_CROSS_PRINCIPAL       = 'cross_principal_financials';
	const REASON_DURABLE_UNAVAILABLE   = 'durable_unavailable';
	const REASON_CURRENCY_UNAVAILABLE  = 'currency_unavailable';
	const REASON_AMOUNT_UNREADABLE     = 'amount_unreadable';
	const REASON_NO_IDENTITY           = 'no_identity';

	/** Payment states that prove money actually moved (confirmed terminal). */
	const PAID_STATES = [
		SettlementVocabulary::PAY_CONFIRMED_SUCCESS,
		SettlementVocabulary::PAY_RECONCILED_CLOSED,
	];

	/** @var CommercialGateway */
	private $gateway;

	/** @var SettlementService */
	private $settlements;

	/**
	 * @param CommercialGateway|null $gateway          Commercial read surface.
	 * @param callable|null          $durableProvider  fn(): FinancialDbInterface|null.
	 * @param SettlementService|null $settlements      Injected balance authority.
	 */
	public function __construct( $gateway = null, $durableProvider = null, $settlements = null ) {
		$this->gateway     = $gateway instanceof CommercialGateway ? $gateway : new CommercialGateway();
		$this->settlements = $settlements instanceof SettlementService
			? $settlements
			: new SettlementService( null, $this->gateway, $durableProvider );
	}

	/**
	 * The complete read-only financial projection for one identity.
	 *
	 * @param array<string, mixed> $identity
	 * @param PrincipalRef         $principal
	 * @return array<string, mixed>
	 */
	public function financials( $identity, PrincipalRef $principal ) {
		$userId = (int) ( is_array( $identity ) ? ( $identity['userId'] ?? 0 ) : 0 );
		$role   = (string) ( is_array( $identity ) ? ( $identity['role'] ?? '' ) : '' );

		if ( $userId < 1 || ! in_array( $role, [ PortalIdentityResolver::ROLE_REPRESENTATIVE, PortalIdentityResolver::ROLE_MARKETER, PortalIdentityResolver::ROLE_AFFILIATE ], true ) ) {
			return $this->response( self::STATUS_UNAVAILABLE, self::REASON_NO_IDENTITY, [], [], [], [], [] );
		}

		$allowedKinds = $this->allowedKinds( $role );

		$commissionScan = $this->commissions( $userId, $principal, $allowedKinds );
		$types          = $commissionScan['types'];
		if ( empty( $types ) ) {
			$types = [ $this->primaryKind( $role ) ];
		}

		$batchScan    = $this->settlementHistory( $userId, $principal, $types );
		$paymentRows  = $this->payments( $userId, $types, $batchScan['visible'] );

		$crossPrincipal = $commissionScan['cross'] || $batchScan['cross'];

		// History is own-record scoped and remains visible even when an
		// amount cannot be exposed. No amount is ever aggregated across
		// Principals.
		if ( $crossPrincipal ) {
			return $this->response(
				self::STATUS_CROSS_PRINCIPAL,
				self::REASON_CROSS_PRINCIPAL,
				$commissionScan['rows'],
				$batchScan['rows'],
				$paymentRows,
				[],
				[]
			);
		}

		$currencies = $this->candidateCurrencies( $batchScan['rows'], $paymentRows );
		$balances   = [];
		$totals     = [];
		$durableGap = false;
		$currencyGap = false;
		$amountGap  = false;

		foreach ( $currencies as $currency ) {
			$exponent = FinancialCurrencies::exponent( $currency );
			if ( null === $exponent ) {
				$currencyGap = true;
				continue;
			}

			$sum = [ 'minor' => '0', 'negative' => false ];
			foreach ( $types as $type ) {
				$balance = $this->settlements->beneficiaryBalanceMinor( $type, $userId, $currency );
				if ( ! is_array( $balance ) || ! isset( $balance['minor'], $balance['negative'] ) ) {
					$durableGap = true;
					continue;
				}

				$rendered = $this->renderSigned( (string) $balance['minor'], (bool) $balance['negative'], $exponent );
				if ( null === $rendered ) {
					$durableGap = true;
					continue;
				}

				$balances[] = [
					'beneficiary_type' => (string) $type,
					'currency'         => (string) $currency,
					'payable'          => $rendered,
				];

				$sum = $this->signedAdd(
					$sum,
					[
						'minor'    => (string) $balance['minor'],
						'negative' => (bool) $balance['negative'],
					]
				);
			}

			$payable = $this->renderSigned( $sum['minor'], $sum['negative'], $exponent );
			if ( null === $payable ) {
				$durableGap = true;
				continue;
			}

			$paidMinor = '0';
			foreach ( $paymentRows as $payment ) {
				if ( (string) $payment['currency'] !== (string) $currency ) {
					continue;
				}
				if ( ! in_array( (string) $payment['state'], self::PAID_STATES, true ) ) {
					continue;
				}

				$minor = FinancialCurrencies::amountMinorUnits( $currency, (string) $payment['amount'] );
				if ( null === $minor ) {
					$amountGap = true;
					continue;
				}
				$paidMinor = FinancialCurrencies::addIntegerStrings( $paidMinor, $minor );
			}

			$paid = FinancialCurrencies::minorUnitsToCanonical( $paidMinor, $exponent );
			if ( null === $paid ) {
				$amountGap = true;
				continue;
			}

			$totals[] = [
				'currency' => (string) $currency,
				'payable'  => $payable,
				'paid'     => $paid,
				'active'   => $this->isActiveCurrency( (string) $currency, $sum['minor'], $paidMinor, $batchScan['rows'], $paymentRows ),
			];
		}

		if ( $durableGap ) {
			return $this->response(
				self::STATUS_DURABLE_UNAVAILABLE,
				self::REASON_DURABLE_UNAVAILABLE,
				$commissionScan['rows'],
				$batchScan['rows'],
				$paymentRows,
				[],
				[]
			);
		}

		if ( $currencyGap ) {
			return $this->response(
				self::STATUS_UNAVAILABLE,
				self::REASON_CURRENCY_UNAVAILABLE,
				$commissionScan['rows'],
				$batchScan['rows'],
				$paymentRows,
				[],
				[]
			);
		}

		if ( $amountGap ) {
			return $this->response(
				self::STATUS_UNAVAILABLE,
				self::REASON_AMOUNT_UNREADABLE,
				$commissionScan['rows'],
				$batchScan['rows'],
				$paymentRows,
				[],
				[]
			);
		}

		// Keep only currencies with recorded activity; a completely idle
		// account still reports the durable zero of the default currency.
		$active = array_values( array_filter( $totals, static function ( $row ) {
			return ! empty( $row['active'] );
		} ) );
		if ( empty( $active ) ) {
			$default = FinancialCurrencies::DEFAULT_CURRENCY;
			foreach ( $totals as $row ) {
				if ( (string) $row['currency'] === $default ) {
					$active[] = $row;
					break;
				}
			}
			if ( empty( $active ) && ! empty( $totals ) ) {
				$active[] = $totals[0];
			}
		}

		$publicTotals = [];
		foreach ( $active as $row ) {
			$publicTotals[] = [
				'currency' => (string) $row['currency'],
				'payable'  => (string) $row['payable'],
				'paid'     => (string) $row['paid'],
			];
		}

		$single   = 1 === count( $publicTotals ) ? $publicTotals[0] : null;
		$response = $this->response(
			self::STATUS_AVAILABLE,
			self::REASON_NONE,
			$commissionScan['rows'],
			$batchScan['rows'],
			$paymentRows,
			$balances,
			$publicTotals
		);
		$response['currency']       = null === $single ? null : (string) $single['currency'];
		$response['payable']        = null === $single ? null : (string) $single['payable'];
		$response['paid']           = null === $single ? null : (string) $single['paid'];
		$response['multi_currency'] = count( $publicTotals ) > 1;

		return $response;
	}

	/* ------------------------------------------------------------------ *
	 * Commissions                                                         *
	 * ------------------------------------------------------------------ */

	/**
	 * @param string $role
	 * @return string[]
	 */
	private function allowedKinds( $role ) {
		if ( PortalIdentityResolver::ROLE_REPRESENTATIVE === $role ) {
			return [ 'representative', 'affiliate' ];
		}
		if ( PortalIdentityResolver::ROLE_AFFILIATE === $role ) {
			return [ 'affiliate' ];
		}

		return [ 'marketer' ];
	}

	/**
	 * @param string $role
	 * @return string
	 */
	private function primaryKind( $role ) {
		if ( PortalIdentityResolver::ROLE_REPRESENTATIVE === $role ) {
			return 'representative';
		}

		return PortalIdentityResolver::ROLE_AFFILIATE === $role ? 'affiliate' : 'marketer';
	}

	/**
	 * Own commission rows + the set of own participation types + the
	 * cross-Principal signal.
	 *
	 * @param int          $userId
	 * @param PrincipalRef $principal
	 * @param string[]     $allowedKinds
	 * @return array{rows: array<int, array<string, mixed>>, types: string[], cross: bool}
	 */
	private function commissions( $userId, PrincipalRef $principal, array $allowedKinds ) {
		$rows  = [];
		$types = [];
		$cross = false;

		foreach ( $this->gateway->listCommissionIds( [ 'party' => $userId ] ) as $commissionId ) {
			$record = $this->gateway->readCommission( (int) $commissionId );
			if ( ! is_array( $record ) || (int) ( $record['party'] ?? 0 ) !== $userId ) {
				continue;
			}

			$attribution = $this->gateway->readAttribution( (int) ( $record['attribution'] ?? 0 ) );
			$kind        = $this->commissionKind( $record, $attribution );
			if ( ! in_array( $kind, $allowedKinds, true ) ) {
				continue;
			}

			$vendor = $this->commissionVendor( $record, $attribution );
			if ( ! $this->belongsToPrincipal( $vendor, $principal ) ) {
				// The durable balance has no vendor dimension: a foreign
				// own commission means the amount cannot be separated.
				$cross = true;
				continue;
			}

			$types[ $kind ] = true;

			$basis = isset( $record['basis'] ) && is_array( $record['basis'] ) ? $record['basis'] : [];
			$rows[] = [
				'commission_id'     => (int) ( $record['id'] ?? 0 ),
				'order_id'          => (int) ( $record['order'] ?? 0 ),
				'order_status'      => $this->orderStatus( (int) ( $record['order'] ?? 0 ) ),
				'commission_base'   => isset( $basis['line_total'] ) && is_numeric( $basis['line_total'] )
					? (float) $basis['line_total']
					: null,
				'commission_amount' => isset( $record['amount'] ) && is_numeric( $record['amount'] )
					? (float) $record['amount']
					: null,
				'commission_status' => (string) ( $record['status'] ?? '' ),
				'beneficiary_type'  => (string) $kind,
				'created_at'        => (int) ( $record['createdAt'] ?? 0 ),
			];
		}

		usort( $rows, static function ( $a, $b ) {
			return (int) $a['commission_id'] <=> (int) $b['commission_id'];
		} );

		return [
			'rows'  => $rows,
			'types' => array_keys( $types ),
			'cross' => $cross,
		];
	}

	/**
	 * The commission participation type: the linked attribution `kind`
	 * (the SAME source of truth P7.2/P7.3 use), with the recorded
	 * commission type as a strict fallback.
	 *
	 * @param array<string, mixed>      $record
	 * @param array<string, mixed>|null $attribution
	 * @return string
	 */
	private function commissionKind( array $record, $attribution ) {
		$valid = AttributionModule::commissionSubledgerTypes();

		if ( is_array( $attribution ) ) {
			$kind = (string) ( $attribution['kind'] ?? '' );
			if ( in_array( $kind, $valid, true ) ) {
				return $kind;
			}
		}

		$fallback = (string) ( $record['type'] ?? '' );

		return in_array( $fallback, $valid, true ) ? $fallback : '';
	}

	/**
	 * @param array<string, mixed>      $record
	 * @param array<string, mixed>|null $attribution
	 * @return int
	 */
	private function commissionVendor( array $record, $attribution ) {
		if ( is_array( $attribution ) ) {
			$vendor = (int) ( $attribution['vendor'] ?? 0 );
			if ( $vendor > 0 ) {
				return $vendor;
			}
		}

		return (int) ( $record['payerVendor'] ?? 0 );
	}

	/* ------------------------------------------------------------------ *
	 * Settlement history                                                  *
	 * ------------------------------------------------------------------ */

	/**
	 * @param int          $userId
	 * @param PrincipalRef $principal
	 * @param string[]     $types
	 * @return array{rows: array<int, array<string, mixed>>, visible: array<int, bool>, cross: bool}
	 */
	private function settlementHistory( $userId, PrincipalRef $principal, array $types ) {
		$rows    = [];
		$visible = [];
		$cross   = false;

		foreach ( $types as $type ) {
			foreach ( $this->gateway->listBatchIds( [
				'beneficiaryType' => (string) $type,
				'beneficiary'     => $userId,
			] ) as $batchId ) {
				$batch = $this->gateway->readBatch( (int) $batchId );
				if ( ! is_array( $batch ) ) {
					continue;
				}
				if ( (int) ( $batch['beneficiary'] ?? 0 ) !== $userId
					|| (string) ( $batch['beneficiaryType'] ?? '' ) !== (string) $type ) {
					continue;
				}

				$scope = $this->batchScope( $batch, $userId, $principal );
				if ( $scope['cross'] ) {
					$cross = true;
				}
				if ( ! $scope['visible'] ) {
					continue;
				}

				$visible[ (int) $batch['id'] ] = true;

				$totals = isset( $batch['totals'] ) && is_array( $batch['totals'] ) ? $batch['totals'] : [];
				$allocated = isset( $totals['allocated'] ) && is_string( $totals['allocated'] )
					&& preg_match( '/^(0|[1-9][0-9]{0,13})(\.[0-9]{1,6})?$/', $totals['allocated'] ) === 1
					? (string) $totals['allocated']
					: null;
				$count = isset( $totals['members'] ) && is_numeric( $totals['members'] )
					? (int) $totals['members']
					: ( isset( $batch['members'] ) && is_array( $batch['members'] ) ? count( $batch['members'] ) : 0 );

				$rows[] = [
					'batch_id'         => (int) $batch['id'],
					'status'           => (string) ( $batch['status'] ?? '' ),
					'currency'         => (string) ( $batch['currency'] ?? '' ),
					'period_from'      => (int) ( $batch['periodFrom'] ?? 0 ),
					'period_to'        => (int) ( $batch['periodTo'] ?? 0 ),
					'allocated'        => $allocated,
					'commission_count' => $count,
					'created_at'       => (int) ( $batch['createdAt'] ?? 0 ),
				];
			}
		}

		usort( $rows, static function ( $a, $b ) {
			return (int) $a['batch_id'] <=> (int) $b['batch_id'];
		} );

		return [
			'rows'    => $rows,
			'visible' => $visible,
			'cross'   => $cross,
		];
	}

	/**
	 * A batch is visible only when every recorded member is the
	 * authenticated user and, in multivendor mode, every member resolves
	 * to the selected Principal. An unresolvable multivendor batch is
	 * never guessed.
	 *
	 * @param array<string, mixed> $batch
	 * @param int                  $userId
	 * @param PrincipalRef         $principal
	 * @return array{visible: bool, cross: bool}
	 */
	private function batchScope( array $batch, $userId, PrincipalRef $principal ) {
		$members = isset( $batch['members'] ) && is_array( $batch['members'] )
			? array_map( 'intval', $batch['members'] )
			: [];

		if ( $principal->isSingleVendor() ) {
			foreach ( $members as $memberId ) {
				$member = $this->gateway->readCommission( (int) $memberId );
				if ( is_array( $member ) && (int) ( $member['party'] ?? 0 ) !== $userId ) {
					return [ 'visible' => false, 'cross' => false ];
				}
			}

			return [ 'visible' => true, 'cross' => false ];
		}

		if ( empty( $members ) ) {
			return [ 'visible' => false, 'cross' => false ];
		}

		foreach ( $members as $memberId ) {
			$member = $this->gateway->readCommission( (int) $memberId );
			if ( ! is_array( $member ) || (int) ( $member['party'] ?? 0 ) !== $userId ) {
				return [ 'visible' => false, 'cross' => false ];
			}

			$attribution = $this->gateway->readAttribution( (int) ( $member['attribution'] ?? 0 ) );
			$vendor      = $this->commissionVendor( $member, $attribution );
			if ( ! $this->belongsToPrincipal( $vendor, $principal ) ) {
				return [ 'visible' => false, 'cross' => true ];
			}
		}

		return [ 'visible' => true, 'cross' => false ];
	}

	/* ------------------------------------------------------------------ *
	 * Payment history                                                     *
	 * ------------------------------------------------------------------ */

	/**
	 * @param int          $userId
	 * @param string[]     $types
	 * @param array<int, bool> $visibleBatches
	 * @return array<int, array<string, mixed>>
	 */
	private function payments( $userId, array $types, array $visibleBatches ) {
		$rows = [];

		foreach ( $types as $type ) {
			foreach ( $this->gateway->listPaymentIds( [
				'beneficiaryType' => (string) $type,
				'beneficiary'     => $userId,
			] ) as $paymentId ) {
				$payment = $this->gateway->readPayment( (int) $paymentId );
				if ( ! is_array( $payment ) ) {
					continue;
				}
				if ( (int) ( $payment['beneficiary'] ?? 0 ) !== $userId
					|| (string) ( $payment['beneficiaryType'] ?? '' ) !== (string) $type ) {
					continue;
				}
				if ( ! isset( $visibleBatches[ (int) ( $payment['batch'] ?? 0 ) ] ) ) {
					continue;
				}

				$rows[] = [
					'payment_id' => (int) ( $payment['id'] ?? 0 ),
					'batch_id'   => (int) ( $payment['batch'] ?? 0 ),
					'state'      => (string) ( $payment['state'] ?? '' ),
					'amount'     => (string) ( $payment['amount'] ?? '' ),
					'currency'   => (string) ( $payment['currency'] ?? '' ),
					'created_at' => (int) ( $payment['createdAt'] ?? 0 ),
				];
			}
		}

		usort( $rows, static function ( $a, $b ) {
			return (int) $a['payment_id'] <=> (int) $b['payment_id'];
		} );

		return $rows;
	}

	/* ------------------------------------------------------------------ *
	 * Amount helpers                                                      *
	 * ------------------------------------------------------------------ */

	/**
	 * @param array<int, array<string, mixed>> $batches
	 * @param array<int, array<string, mixed>> $payments
	 * @return string[]
	 */
	private function candidateCurrencies( array $batches, array $payments ) {
		$set = [ (string) FinancialCurrencies::DEFAULT_CURRENCY => true ];

		foreach ( $batches as $batch ) {
			$currency = (string) ( $batch['currency'] ?? '' );
			if ( '' !== $currency ) {
				$set[ $currency ] = true;
			}
		}
		foreach ( $payments as $payment ) {
			$currency = (string) ( $payment['currency'] ?? '' );
			if ( '' !== $currency ) {
				$set[ $currency ] = true;
			}
		}

		return array_keys( $set );
	}

	/**
	 * @param string $currency
	 * @param string $payableMinor
	 * @param string $paidMinor
	 * @param array<int, array<string, mixed>> $batches
	 * @param array<int, array<string, mixed>> $payments
	 * @return bool
	 */
	private function isActiveCurrency( $currency, $payableMinor, $paidMinor, array $batches, array $payments ) {
		if ( '0' !== (string) $payableMinor || '0' !== (string) $paidMinor ) {
			return true;
		}
		foreach ( $batches as $batch ) {
			if ( (string) ( $batch['currency'] ?? '' ) === (string) $currency ) {
				return true;
			}
		}
		foreach ( $payments as $payment ) {
			if ( (string) ( $payment['currency'] ?? '' ) === (string) $currency ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * @param string $minor    Digit-only minor units.
	 * @param bool   $negative
	 * @param int    $exponent
	 * @return string|null
	 */
	private function renderSigned( $minor, $negative, $exponent ) {
		$rendered = FinancialCurrencies::minorUnitsToCanonical( (string) $minor, (int) $exponent );
		if ( null === $rendered ) {
			return null;
		}

		return ( $negative && '0' !== (string) $minor ? '-' : '' ) . $rendered;
	}

	/**
	 * Exact signed addition of two minor-unit values (no integers, no
	 * floats — pure string arithmetic).
	 *
	 * @param array{minor: string, negative: bool} $sum
	 * @param array{minor: string, negative: bool} $value
	 * @return array{minor: string, negative: bool}
	 */
	private function signedAdd( array $sum, array $value ) {
		$a = (string) $sum['minor'];
		$b = (string) $value['minor'];

		if ( $sum['negative'] === $value['negative'] ) {
			$sum['minor'] = FinancialCurrencies::addIntegerStrings( $a, $b );
		} elseif ( $sum['negative'] ) {
			$cmp = FinancialAmount::compareIntegerStrings( $a, $b );
			if ( $cmp >= 0 ) {
				$sum['minor'] = FinancialAmount::subIntegerStrings( $a, $b );
			} else {
				$sum['minor']    = FinancialAmount::subIntegerStrings( $b, $a );
				$sum['negative'] = false;
			}
		} else {
			$cmp = FinancialAmount::compareIntegerStrings( $a, $b );
			if ( $cmp > 0 ) {
				$sum['minor'] = FinancialAmount::subIntegerStrings( $a, $b );
			} elseif ( 0 === $cmp ) {
				$sum['minor']    = '0';
				$sum['negative'] = false;
			} else {
				$sum['minor']    = FinancialAmount::subIntegerStrings( $b, $a );
				$sum['negative'] = true;
			}
		}

		if ( '0' === $sum['minor'] ) {
			$sum['negative'] = false;
		}

		return $sum;
	}

	/* ------------------------------------------------------------------ *
	 * Shared helpers                                                      *
	 * ------------------------------------------------------------------ */

	/**
	 * @param int $vendorId
	 * @param PrincipalRef $principal
	 * @return bool
	 */
	private function belongsToPrincipal( $vendorId, PrincipalRef $principal ) {
		if ( $principal->isSingleVendor() ) {
			return true;
		}

		return (int) $vendorId > 0 && (int) $vendorId === (int) $principal->providerVendorId();
	}

	/**
	 * @param int $orderId
	 * @return string|null
	 */
	private function orderStatus( $orderId ) {
		$status = $this->gateway->readOrderStatus( (int) $orderId );

		return null === $status ? null : (string) $status;
	}

	/**
	 * @param string $status
	 * @param string $reason
	 * @param array<int, array<string, mixed>> $commissions
	 * @param array<int, array<string, mixed>> $settlements
	 * @param array<int, array<string, mixed>> $payments
	 * @param array<int, array<string, mixed>> $balances
	 * @param array<int, array<string, mixed>> $totals
	 * @return array<string, mixed>
	 */
	private function response( $status, $reason, array $commissions, array $settlements, array $payments, array $balances, array $totals ) {
		return [
			'read_only'        => true,
			'status'           => (string) $status,
			'reason'           => (string) $reason,
			'currency'         => null,
			'payable'          => null,
			'paid'             => null,
			'multi_currency'   => false,
			'balances'         => array_values( $balances ),
			'totals'           => array_values( $totals ),
			'commissions'      => array_values( $commissions ),
			'settlements'      => array_values( $settlements ),
			'payments'         => array_values( $payments ),
		];
	}
}
