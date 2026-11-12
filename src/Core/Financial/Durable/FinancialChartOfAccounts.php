<?php
/**
 * P7.1-B Financial Journal — closed Chart of Accounts (approved U1/I1).
 *
 * The EXACT eight code-owned accounts approved by the owner for the
 * P7.1-B Stage 2 Financial Journal Engine:
 *
 *   code                          normal side   beneficiary subledger
 *   ----------------------------  -----------   ---------------------
 *   platform_cash                 debit         no
 *   platform_clearing             debit         no
 *   platform_commission_revenue   credit        no
 *   platform_commission_expense   debit         no
 *   beneficiary_payable           credit        YES (the ONLY
 *                                               subledger-capable account)
 *   unallocated_funds             credit        no
 *   refund_clearing               credit        no (intermediary only
 *                                               in this stage)
 *   financial_adjustment          debit         no
 *
 * The chart is CLOSED: there is no runtime or user-defined account, no
 * persistence, and no way to register additional accounts. The only
 * permitted future change is an owner-approved code modification.
 *
 * The normal side is METADATA documenting the approved design; the
 * Journal's integrity rule is exact debit/credit equality across entry
 * lines, not per-account side enforcement. `refund_clearing` is an
 * INTERMEDIARY account only: no refund business logic exists in
 * P7.1-B (owner decision).
 *
 * Pure static authority: no database access, no WordPress API, no I/O,
 * no side effects — safe for unit tests and for the pure Journal
 * mapper contract.
 *
 * @package SMA\Core\Financial\Durable
 */

namespace SMA\Core\Financial\Durable;

final class FinancialChartOfAccounts {

	const PLATFORM_CASH               = 'platform_cash';
	const PLATFORM_CLEARING           = 'platform_clearing';
	const PLATFORM_COMMISSION_REVENUE = 'platform_commission_revenue';
	const PLATFORM_COMMISSION_EXPENSE = 'platform_commission_expense';
	const BENEFICIARY_PAYABLE         = 'beneficiary_payable';
	const UNALLOCATED_FUNDS           = 'unallocated_funds';
	const REFUND_CLEARING             = 'refund_clearing';
	const FINANCIAL_ADJUSTMENT        = 'financial_adjustment';

	const SIDE_DEBIT  = 'debit';
	const SIDE_CREDIT = 'credit';

	/** @var array<string,array> Closed, code-owned account metadata. */
	private static $accounts = array(
		self::PLATFORM_CASH => array(
			'normal_side'           => self::SIDE_DEBIT,
			'beneficiary_subledger' => false,
			'role'                  => 'Platform-owned cash/treasury position',
		),
		self::PLATFORM_CLEARING => array(
			'normal_side'           => self::SIDE_DEBIT,
			'beneficiary_subledger' => false,
			'role'                  => 'Platform clearing/in-transit position',
		),
		self::PLATFORM_COMMISSION_REVENUE => array(
			'normal_side'           => self::SIDE_CREDIT,
			'beneficiary_subledger' => false,
			'role'                  => 'Platform commission revenue',
		),
		self::PLATFORM_COMMISSION_EXPENSE => array(
			'normal_side'           => self::SIDE_DEBIT,
			'beneficiary_subledger' => false,
			'role'                  => 'Platform commission expense',
		),
		self::BENEFICIARY_PAYABLE => array(
			'normal_side'           => self::SIDE_CREDIT,
			'beneficiary_subledger' => true,
			'role'                  => 'Payable to a beneficiary (the ONLY subledger-capable account)',
		),
		self::UNALLOCATED_FUNDS => array(
			'normal_side'           => self::SIDE_CREDIT,
			'beneficiary_subledger' => false,
			'role'                  => 'Funds not yet allocated to a beneficiary',
		),
		self::REFUND_CLEARING => array(
			'normal_side'           => self::SIDE_CREDIT,
			'beneficiary_subledger' => false,
			'role'                  => 'Refund intermediary ONLY (no refund business logic in P7.1-B)',
		),
		self::FINANCIAL_ADJUSTMENT => array(
			'normal_side'           => self::SIDE_DEBIT,
			'beneficiary_subledger' => false,
			'role'                  => 'Manual/technical financial adjustment',
		),
	);

	/** Closed static authority: no instances. */
	private function __construct() {}

	/**
	 * All approved account codes (stable order = approval order).
	 *
	 * @return string[]
	 */
	public static function codes() {
		return array_keys( self::$accounts );
	}

	/**
	 * @param string $code
	 * @return bool
	 */
	public static function exists( $code ) {
		return is_string( $code ) && isset( self::$accounts[ $code ] );
	}

	/**
	 * Defensive copy of the account metadata, or null when unknown.
	 *
	 * @param string $code
	 * @return array|null
	 */
	public static function account( $code ) {
		if ( ! self::exists( $code ) ) {
			return null;
		}
		$row = self::$accounts[ $code ];

		return array(
			'code'                  => (string) $code,
			'normal_side'           => $row['normal_side'],
			'beneficiary_subledger' => $row['beneficiary_subledger'],
			'role'                  => $row['role'],
		);
	}

	/**
	 * @param string $code
	 * @return string|null 'debit'|'credit', null when unknown.
	 */
	public static function normalSide( $code ) {
		return self::exists( $code ) ? self::$accounts[ $code ]['normal_side'] : null;
	}

	/**
	 * Whether the account may carry a beneficiary subledger identity.
	 * Only `beneficiary_payable` is subledger-capable in P7.1-B.
	 *
	 * @param string $code
	 * @return bool
	 */
	public static function allowsBeneficiarySubledger( $code ) {
		return self::exists( $code ) && true === self::$accounts[ $code ]['beneficiary_subledger'];
	}

	/**
	 * @param string $side
	 * @return bool
	 */
	public static function isSide( $side ) {
		return self::SIDE_DEBIT === $side || self::SIDE_CREDIT === $side;
	}
}
