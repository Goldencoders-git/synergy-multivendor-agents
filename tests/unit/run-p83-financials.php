<?php
/**
 * Framework-free runner for the Phase 8.3 read-only financial visibility
 * suite (P8-D3).
 *
 * Mirrors the project's CLI convention (single file, no database, no live
 * WordPress, no network). It exercises the REAL production classes:
 *   - SMA\Portal\PortalFinancialService (own-only projection over the
 *     P6/P7 records, exact decimal strings, fail-closed statuses),
 *   - SMA\Portal\PortalRestController (`/portal/financials` pipeline),
 *   - SMA\Portal\PortalIdentityResolver / PrincipalResolver (identity and
 *     Principal scoping),
 *   - SMA\Commercial\Shared\CommercialGateway (the real record reads),
 *   - SMA\Commercial\Settlement\SettlementService::beneficiaryBalanceMinor
 *     through a narrow FinancialDbInterface double (the durable boundary).
 *
 * The durable double answers ONLY the approved payable rollup query shape
 * and returns the configured signed decimal string. It is test-support
 * observability, not a second balance implementation.
 *
 * Usage:
 *   php tests/unit/run-p83-financials.php
 *
 * Exit codes: 0 all passed, 1 one or more failures, 2 non-CLI context.
 *
 * @package SMA\Tests\Unit
 */

namespace SMA\Tests\Unit;

use SMA\Commercial\Attribution\AttributionVocabulary;
use SMA\Commercial\Settlement\SettlementVocabulary;
use SMA\Commercial\Shared\AgreementVocabulary;
use SMA\Commercial\Shared\CommercialGateway;
use SMA\Core\Financial\Durable\FinancialDbInterface;
use SMA\Core\Principal\Principal;
use SMA\Core\Principal\PrincipalLifecycleService;
use SMA\Portal\PortalFinancialService;
use SMA\Portal\PortalRestController;
use SMA\Portal\PrincipalRef;
use SMA\Tests\Support\InMemoryPrincipalRepository;
use WP_Error;

const SMA_P83_EXIT_OK      = 0;
const SMA_P83_EXIT_FAILURE = 1;
const SMA_P83_EXIT_ENV     = 2;

if ( PHP_SAPI !== 'cli' ) {
	fwrite( STDERR, "CLI only.\n" );
	exit( SMA_P83_EXIT_ENV );
}

$plugin_root = dirname( __DIR__, 2 );

require_once $plugin_root . '/tests/unit/support/commercial-wp-stubs.php';
require_once $plugin_root . '/tests/unit/support/p82-portal-stubs.php';

if ( ! defined( 'SYNERGY_REPRESENTATIVE_PATH' ) ) {
	define( 'SYNERGY_REPRESENTATIVE_PATH', $plugin_root . '/src' );
}
if ( ! defined( 'SYNERGY_REPRESENTATIVE_URL' ) ) {
	define( 'SYNERGY_REPRESENTATIVE_URL', 'http://wp.test/wp-content/plugins/synergy-multivendor-agents/src' );
}

if ( file_exists( $plugin_root . '/vendor/autoload.php' ) ) {
	require_once $plugin_root . '/vendor/autoload.php';
}

require_once $plugin_root . '/tests/unit/support/InMemoryPrincipalRepository.php';

if ( ! class_exists( P83FakeFinancialDb::class ) ) {
	/**
	 * Narrow FinancialDbInterface double: the approved payable rollup is
	 * the ONLY query shape it answers. Balances are decimal strings keyed
	 * by `<subledger>|<beneficiary>|<currency>`.
	 */
	final class P83FakeFinancialDb implements FinancialDbInterface {

		/** @var array<string, string> */
		public $balances = [];

		/** @var bool */
		public $fail = false;

		/** @var int */
		public $queries = 0;

		/** @return string */
		public function prefix() {
			return 'wp_';
		}

		/**
		 * @param string $sql
		 * @param array<int, mixed> $params
		 * @return array<int, array<string, mixed>>
		 */
		public function query( $sql, array $params = array() ) {
			$this->queries++;
			if ( $this->fail ) {
				throw new \RuntimeException( 'simulated durable storage failure' );
			}
			if ( false === strpos( (string) $sql, 'sma_financial_journal_lines' )
				|| false === strpos( (string) $sql, "e.status = 'posted'" ) ) {
				throw new \RuntimeException( 'unexpected query shape: ' . $sql );
			}
			if ( count( $params ) !== 4 ) {
				throw new \RuntimeException( 'unexpected payable rollup params' );
			}

			$key = (string) $params[2] . '|' . (string) $params[3] . '|' . (string) $params[0];
			$balance = array_key_exists( $key, $this->balances ) ? (string) $this->balances[ $key ] : '0.000000';

			return [ [ 'balance' => $balance ] ];
		}

		/**
		 * @param string $sql
		 * @param array<int, mixed> $params
		 * @return int
		 */
		public function exec( $sql, array $params = array() ) {
			throw new \RuntimeException( 'read-only financial double refuses exec: ' . $sql . ' ' . count( $params ) );
		}

		/** @return void */
		public function begin() {
			throw new \RuntimeException( 'read-only financial double refuses begin()' );
		}

		/** @return void */
		public function commit() {}

		/** @return void */
		public function rollBack() {}

		/** @return void */
		public function reconnect() {}

		/** @return bool */
		public function transactionInventoryProbe() {
			return false;
		}

		/** @return int */
		public function openTransactionsCount() {
			return -1;
		}
	}
}

class P83FinancialTests {

	/**
	 * Deterministic world for the financial projections.
	 *
	 * @return array<string, int>
	 */
	private function world() {
		sma_commercial_reset();
		sma_p82_reset();

		sma_commercial_seed_role( 'administrator', [ 'manage_options' => true ] );
		sma_commercial_seed_role( 'representative', [ 'synergyAgent' => true ] );

		sma_commercial_seed_user( 1, [ 'administrator' ] );
		sma_commercial_seed_user( 20, [ 'representative' ] );
		sma_commercial_seed_user( 21, [ 'representative' ] );
		sma_commercial_seed_user( 30, [] );
		sma_commercial_seed_user( 40, [] );
		sma_commercial_seed_user( 50, [] );
		sma_commercial_seed_user( 60, [] );
		sma_commercial_seed_user( 61, [] );

		$GLOBALS['sma_com_options']['blogname'] = 'Synergy Test Store';

		update_user_meta( 30, CommercialGateway::META_MARKETER, [ 'status' => AgreementVocabulary::ENROLLMENT_ACTIVE, 'parent' => 20 ] );
		update_user_meta( 40, CommercialGateway::META_MARKETER, [ 'status' => AgreementVocabulary::ENROLLMENT_ACTIVE, 'parent' => 21 ] );
		update_user_meta( 60, CommercialGateway::META_MARKETER, [ 'status' => AgreementVocabulary::ENROLLMENT_ACTIVE, 'parent' => 20 ] );
		update_user_meta( 61, CommercialGateway::META_MARKETER, [ 'status' => AgreementVocabulary::ENROLLMENT_ACTIVE, 'parent' => 20 ] );

		$gateway = new CommercialGateway();
		$ids     = [];

		$ids['a_rep20_v10'] = $this->agreement( $gateway, AgreementVocabulary::CATEGORY_REPRESENTATIVES, 10, 20 );
		$ids['a_rep21_v11'] = $this->agreement( $gateway, AgreementVocabulary::CATEGORY_REPRESENTATIVES, 11, 21 );
		$ids['a_mk30_v10']  = $this->agreement( $gateway, AgreementVocabulary::CATEGORY_MARKETERS, 10, 30 );
		$ids['a_mk40_v11']  = $this->agreement( $gateway, AgreementVocabulary::CATEGORY_MARKETERS, 11, 40 );

		$ids['at_m30_v10_a'] = $this->attribution( $gateway, 6001, 30, 10, 'marketer' );
		$ids['at_m30_v10_b'] = $this->attribution( $gateway, 6002, 30, 10, 'marketer' );
		$ids['at_m30_v11']   = $this->attribution( $gateway, 6003, 30, 11, 'marketer' );
		$ids['at_m40_v10']   = $this->attribution( $gateway, 6004, 40, 10, 'marketer' );
		$ids['at_rep20_v10'] = $this->attribution( $gateway, 6005, 20, 10, 'representative' );
		$ids['at_aff20_v10'] = $this->attribution( $gateway, 6006, 20, 10, 'affiliate' );

		$ids['c_m30_a']   = $this->commission( $gateway, 6001, 30, $ids['at_m30_v10_a'], 12.5, 100.0, 'marketer', AttributionVocabulary::COMM_STATUS_CALCULATED );
		$ids['c_m30_b']   = $this->commission( $gateway, 6002, 30, $ids['at_m30_v10_b'], 7.5, 50.0, 'marketer', AttributionVocabulary::COMM_STATUS_REGISTERED );
		$ids['c_m30_v11'] = $this->commission( $gateway, 6003, 30, $ids['at_m30_v11'], 3.0, 25.0, 'marketer', AttributionVocabulary::COMM_STATUS_CALCULATED );
		$ids['c_m40']     = $this->commission( $gateway, 6004, 40, $ids['at_m40_v10'], 99.0, 800.0, 'marketer', AttributionVocabulary::COMM_STATUS_CALCULATED );
		$ids['c_rep20']   = $this->commission( $gateway, 6005, 20, $ids['at_rep20_v10'], 20.0, 200.0, 'representative', AttributionVocabulary::COMM_STATUS_CALCULATED );
		$ids['c_aff20']   = $this->commission( $gateway, 6006, 20, $ids['at_aff20_v10'], 5.0, 50.0, 'affiliate', AttributionVocabulary::COMM_STATUS_REGISTERED );
		// A marketer-kind commission owned by a Representative: the role
		// allow-list must hide it from the Representative projection.
		$ids['c_rep20_mk'] = $this->commission( $gateway, 6001, 20, $ids['at_m30_v10_a'], 1.0, 10.0, 'marketer', AttributionVocabulary::COMM_STATUS_CALCULATED );

		$ids['b_m30_paid'] = $this->batch( $gateway, 'marketer', 30, 'IRR', [ $ids['c_m30_a'] ], '150.00', SettlementVocabulary::BATCH_PAID );
		$ids['b_m30_ready'] = $this->batch( $gateway, 'marketer', 30, 'IRR', [ $ids['c_m30_b'] ], '75.00', SettlementVocabulary::BATCH_READY );
		$ids['b_m30_usd']  = $this->batch( $gateway, 'marketer', 30, 'USD', [ $ids['c_m30_a'] ], '10.00', SettlementVocabulary::BATCH_APPROVED );
		// A batch that claims Marketer 30 as beneficiary but whose recorded
		// member belongs to another party: it must never be visible.
		$ids['b_m30_foreign'] = $this->batch( $gateway, 'marketer', 30, 'IRR', [ $ids['c_m40'] ], '99.00', SettlementVocabulary::BATCH_PAID );
		$ids['b_m40']      = $this->batch( $gateway, 'marketer', 40, 'IRR', [ $ids['c_m40'] ], '99.00', SettlementVocabulary::BATCH_PAID );

		$ids['p_m30_paid'] = $this->payment( $gateway, $ids['b_m30_paid'], 'marketer', 30, 'IRR', '150.00', SettlementVocabulary::PAY_CONFIRMED_SUCCESS );
		$ids['p_m30_closed'] = $this->payment( $gateway, $ids['b_m30_ready'], 'marketer', 30, 'IRR', '75.00', SettlementVocabulary::PAY_RECONCILED_CLOSED );
		$ids['p_m30_pending'] = $this->payment( $gateway, $ids['b_m30_ready'], 'marketer', 30, 'IRR', '999.00', SettlementVocabulary::PAY_PENDING_UNKNOWN );
		$ids['p_m30_failed'] = $this->payment( $gateway, $ids['b_m30_paid'], 'marketer', 30, 'IRR', '1.00', SettlementVocabulary::PAY_CONFIRMED_FAILURE );
		$ids['p_m30_usd']  = $this->payment( $gateway, $ids['b_m30_usd'], 'marketer', 30, 'USD', '10.00', SettlementVocabulary::PAY_CONFIRMED_SUCCESS );
		// A payment on the invisible foreign batch: must stay hidden.
		$ids['p_m30_foreign'] = $this->payment( $gateway, $ids['b_m30_foreign'], 'marketer', 30, 'IRR', '99.00', SettlementVocabulary::PAY_CONFIRMED_SUCCESS );
		$ids['p_m40']      = $this->payment( $gateway, $ids['b_m40'], 'marketer', 40, 'IRR', '99.00', SettlementVocabulary::PAY_CONFIRMED_SUCCESS );

		return $ids;
	}

	/**
	 * @param CommercialGateway $gateway
	 * @param string            $category
	 * @param int               $vendor
	 * @param int               $party
	 * @return int
	 */
	private function agreement( CommercialGateway $gateway, $category, $vendor, $party ) {
		$id = $gateway->insertAgreement( [
			'category'    => (string) $category,
			'vendor'      => (int) $vendor,
			'party'       => (int) $party,
			'sponsor'     => 0,
			'sponsorType' => '',
			'status'      => AgreementVocabulary::STATUS_ACTIVE,
			'terms'       => [ 'secret_terms' => 'must-never-leak' ],
			'validFrom'   => null,
			'validTo'     => null,
			'createdAt'   => 0,
			'history'     => [],
		] );
		if ( ! is_int( $id ) ) {
			throw new \RuntimeException( 'agreement seed failed' );
		}

		return $id;
	}

	/**
	 * @param CommercialGateway $gateway
	 * @param int               $order
	 * @param int               $party
	 * @param int               $vendor
	 * @param string            $kind
	 * @return int
	 */
	private function attribution( CommercialGateway $gateway, $order, $party, $vendor, $kind ) {
		$id = $gateway->insertAttribution( [
			'order'       => (int) $order,
			'product'     => 100,
			'vendor'      => (int) $vendor,
			'kind'        => (string) $kind,
			'party'       => (int) $party,
			'agreement'   => 0,
			'assignment'  => 0,
			'sponsorRep'  => 0,
			'sponsorType' => '',
			'status'      => AttributionVocabulary::ATTR_STATUS_ATTRIBUTED,
			'fingerprint' => 'fp-' . $order . '-' . $party . '-' . $vendor,
			'history'     => [],
		] );
		if ( ! is_int( $id ) ) {
			throw new \RuntimeException( 'attribution seed failed' );
		}

		return $id;
	}

	/**
	 * @param CommercialGateway $gateway
	 * @param int               $order
	 * @param int               $party
	 * @param int               $attributionId
	 * @param float             $amount
	 * @param float             $base
	 * @param string            $type
	 * @param string            $status
	 * @return int
	 */
	private function commission( CommercialGateway $gateway, $order, $party, $attributionId, $amount, $base, $type, $status ) {
		$id = $gateway->insertCommission( [
			'order'       => (int) $order,
			'product'     => 100,
			'attribution' => (int) $attributionId,
			'party'       => (int) $party,
			'level'       => 1,
			'agreement'   => 0,
			'mode'        => 'online',
			'type'        => (string) $type,
			'amount'      => (float) $amount,
			'payer'       => 'vendor',
			'payerVendor' => 0,
			'payerRep'    => 0,
			'funding'     => 'vendor',
			'pool'        => 0.0,
			'status'      => (string) $status,
			'basis'       => [ 'line_total' => (float) $base ],
			'history'     => [],
		] );
		if ( ! is_int( $id ) ) {
			throw new \RuntimeException( 'commission seed failed' );
		}

		return $id;
	}

	/**
	 * @param CommercialGateway $gateway
	 * @param string            $type
	 * @param int               $beneficiary
	 * @param string            $currency
	 * @param int[]             $members
	 * @param string            $allocated
	 * @param string            $status
	 * @return int
	 */
	private function batch( CommercialGateway $gateway, $type, $beneficiary, $currency, array $members, $allocated, $status ) {
		$id = $gateway->insertBatch( [
			'actor'           => 1,
			'status'          => (string) $status,
			'beneficiaryType' => (string) $type,
			'beneficiary'     => (int) $beneficiary,
			'currency'        => (string) $currency,
			'periodFrom'      => 1700000000,
			'periodTo'        => 1700086400,
			'totals'          => [ 'allocated' => (string) $allocated, 'members' => count( $members ), 'allocations' => count( $members ), 'dropped' => 0 ],
			'members'         => $members,
			'idempotencyKey'  => 'batch-' . $type . '-' . $beneficiary . '-' . $currency . '-' . $allocated,
			'createdAt'       => 1700090000,
			'history'         => [],
		] );
		if ( ! is_int( $id ) ) {
			throw new \RuntimeException( 'batch seed failed' );
		}

		return $id;
	}

	/**
	 * @param CommercialGateway $gateway
	 * @param int               $batchId
	 * @param string            $type
	 * @param int               $beneficiary
	 * @param string            $currency
	 * @param string            $amount
	 * @param string            $state
	 * @return int
	 */
	private function payment( CommercialGateway $gateway, $batchId, $type, $beneficiary, $currency, $amount, $state ) {
		$id = $gateway->insertPayment( [
			'batch'           => (int) $batchId,
			'state'           => (string) $state,
			'amount'          => (string) $amount,
			'currency'        => (string) $currency,
			'beneficiaryType' => (string) $type,
			'beneficiary'     => (int) $beneficiary,
			'idempotencyKey'  => 'pay-' . $batchId . '-' . $state,
			'provider'        => 'manual',
			'providerRef'     => 'SECRET-PROVIDER-REF',
			'evidence'        => [ 'secret' => 'evidence-should-never-leak' ],
			'attempts'        => 2,
			'history'         => [ [ 'secret' => 'history-should-never-leak' ] ],
			'callbacks'       => [ [ 'secret' => 'callback-should-never-leak' ] ],
			'approval'        => [ 'secret' => 'approval-should-never-leak' ],
			'createdAt'       => 1700100000,
		] );
		if ( ! is_int( $id ) ) {
			throw new \RuntimeException( 'payment seed failed' );
		}

		return $id;
	}

	/* ------------------------------------------------------------------ *
	 * Helpers                                                             *
	 * ------------------------------------------------------------------ */

	/**
	 * @param int    $userId
	 * @param string $role
	 * @param int    $parent
	 * @return array<string, mixed>
	 */
	private function identity( $userId, $role, $parent = 0 ) {
		return [
			'userId'  => (int) $userId,
			'role'    => (string) $role,
			'profile' => $parent > 0 ? [ 'parent' => (int) $parent ] : null,
		];
	}

	/**
	 * @return PrincipalRef
	 */
	private function singlePrincipal() {
		return PrincipalRef::singleVendorSite( 1, 'Synergy Test Store' );
	}

	/**
	 * @param string $provider
	 * @param int    $vendorId
	 * @return PrincipalRef
	 */
	private function vendorPrincipal( $provider, $vendorId ) {
		return PrincipalRef::multivendor( $provider, $vendorId, 'Vendor ' . $vendorId );
	}

	/**
	 * @param P83FakeFinancialDb|false|null $db false = provider returns null.
	 * @return PortalFinancialService
	 */
	private function service( $db ) {
		$provider = $db instanceof P83FakeFinancialDb
			? static function () use ( $db ) {
				return $db;
			}
			: null;

		return new PortalFinancialService( new CommercialGateway(), $provider );
	}

	/**
	 * @param P83FakeFinancialDb|null $db
	 * @return PortalRestController
	 */
	private function controller( $db = null ) {
		$repository = $this->principalRepository();

		return new PortalRestController(
			new CommercialGateway(),
			null,
			null,
			$repository,
			new PrincipalLifecycleService( $repository ),
			$db instanceof P83FakeFinancialDb
				? static function () use ( $db ) {
					return $db;
				}
				: null
		);
	}

	/**
	 * @return InMemoryPrincipalRepository
	 */
	private function principalRepository() {
		$repository = new InMemoryPrincipalRepository();
		$repository->seed(
			[
				'principal_key'  => 'single_vendor:site:1',
				'principal_type' => Principal::TYPE_SINGLE_VENDOR,
				'status'         => Principal::STATUS_ACTIVE,
				'label'          => 'Synergy Test Store',
				'site_id'        => 1,
				'provider_state' => Principal::PROVIDER_STATE_NOT_APPLICABLE,
			]
		);

		return $repository;
	}

	/**
	 * @return P83FakeFinancialDb
	 */
	private function db() {
		$db = new P83FakeFinancialDb();
		$db->balances = [
			'marketer|30|IRR'       => '1000.50',
			'marketer|30|USD'       => '20.00',
			'marketer|40|IRR'       => '99.00',
			'representative|20|IRR' => '100.00',
			'affiliate|20|IRR'      => '50.00',
			'marketer|61|IRR'       => '-20.00',
		];

		return $db;
	}

	/**
	 * @param int $userId
	 * @return void
	 */
	private function asUser( $userId ) {
		$GLOBALS['sma_com_current_user'] = (int) $userId;
	}

	/**
	 * @param \WP_REST_Response|WP_Error $result
	 * @param string                     $label
	 * @return array<string, mixed>
	 */
	private function data( $result, $label ) {
		if ( $result instanceof WP_Error ) {
			throw new \Exception( $label . ': unexpected WP_Error ' . $result->get_error_code() );
		}

		return $result->get_data();
	}

	/**
	 * @param mixed  $result
	 * @param int    $status
	 * @param string $label
	 * @return WP_Error
	 */
	private function expectError( $result, $status, $label ) {
		if ( ! $result instanceof WP_Error ) {
			throw new \Exception( $label . ': expected a closed denial, got a response' );
		}
		$data = $result->get_error_data( $result->get_error_code() );
		$got  = (int) ( is_array( $data ) && isset( $data['status'] ) ? $data['status'] : 0 );
		if ( $got !== (int) $status ) {
			throw new \Exception( $label . ': expected status ' . $status . ', got ' . $got );
		}

		return $result;
	}

	/**
	 * @param array<string, mixed> $rows
	 * @param string               $currency
	 * @return array<string, mixed>|null
	 */
	private function total( array $rows, $currency ) {
		foreach ( $rows as $row ) {
			if ( is_array( $row ) && (string) ( $row['currency'] ?? '' ) === (string) $currency ) {
				return $row;
			}
		}

		return null;
	}

	/**
	 * @param array<int, array<string, mixed>> $rows
	 * @param string                           $key
	 * @param int                              $id
	 * @return bool
	 */
	private function hasRowId( array $rows, $key, $id ) {
		foreach ( $rows as $row ) {
			if ( is_array( $row ) && (int) ( $row[ $key ] ?? 0 ) === (int) $id ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * @param array<string, mixed> $row
	 * @param string[]             $expected
	 * @param string               $label
	 * @return void
	 */
	private function assertExactKeys( array $row, array $expected, $label ) {
		$actual = array_keys( $row );
		sort( $actual );
		sort( $expected );
		if ( $actual !== $expected ) {
			throw new \Exception( $label . ' keys mismatch: [' . implode( ',', $actual ) . ']' );
		}
	}

	/**
	 * Recursively refuses any key that is not part of the financial
	 * allow-list (provider evidence, internal history, contact data, …).
	 *
	 * @param mixed    $value
	 * @param string[] $forbidden
	 * @param string   $path
	 * @return void
	 */
	private function assertNoForbiddenKeys( $value, array $forbidden, $path = '' ) {
		if ( ! is_array( $value ) ) {
			return;
		}
		foreach ( $value as $key => $child ) {
			$key = (string) $key;
			if ( in_array( $key, $forbidden, true ) ) {
				throw new \Exception( 'forbidden key exposed at ' . $path . '/' . $key );
			}
			$this->assertNoForbiddenKeys( $child, $forbidden, $path . '/' . $key );
		}
	}

	/* ------------------------------------------------------------------ *
	 * 1. Own projection: exact payable/paid + narrow allow-lists          *
	 * ------------------------------------------------------------------ */

	public function testOwnProjectionIsExactAndMultiCurrency() {
		$ids = $this->world();
		$out = $this->service( $this->db() )->financials( $this->identity( 30, 'marketer', 20 ), $this->singlePrincipal() );

		if ( true !== $out['read_only'] || PortalFinancialService::STATUS_AVAILABLE !== $out['status'] ) {
			throw new \Exception( 'own financial projection must be read-only + available, got ' . $out['status'] );
		}
		if ( ! $out['multi_currency'] || null !== $out['currency'] || null !== $out['payable'] || null !== $out['paid'] ) {
			throw new \Exception( 'multi-currency projection must not expose a single-currency aggregate' );
		}

		$irr = $this->total( $out['totals'], 'IRR' );
		$usd = $this->total( $out['totals'], 'USD' );
		if ( null === $irr || '1000.50' !== $irr['payable'] || '225.00' !== $irr['paid'] ) {
			throw new \Exception( 'IRR payable/paid mismatch: ' . wp_json_encode( $irr ) );
		}
		if ( null === $usd || '20.00' !== $usd['payable'] || '10.00' !== $usd['paid'] ) {
			throw new \Exception( 'USD payable/paid mismatch: ' . wp_json_encode( $usd ) );
		}

		// Only the caller's own commissions; the foreign-party commission
		// and the hidden foreign batch/payment never appear.
		if ( count( $out['commissions'] ) !== 3
			|| $this->hasRowId( $out['commissions'], 'commission_id', $ids['c_m40'] )
			|| ! $this->hasRowId( $out['commissions'], 'commission_id', $ids['c_m30_v11'] ) ) {
			throw new \Exception( 'own commission projection leaked or lost rows' );
		}
		foreach ( $out['commissions'] as $row ) {
			$this->assertExactKeys(
				$row,
				[ 'commission_id', 'order_id', 'order_status', 'commission_base', 'commission_amount', 'commission_status', 'beneficiary_type', 'created_at' ],
				'commission row'
			);
		}

		if ( count( $out['settlements'] ) !== 3
			|| $this->hasRowId( $out['settlements'], 'batch_id', $ids['b_m30_foreign'] )
			|| $this->hasRowId( $out['settlements'], 'batch_id', $ids['b_m40'] ) ) {
			throw new \Exception( 'settlement history leaked a foreign/hidden batch' );
		}
		foreach ( $out['settlements'] as $row ) {
			$this->assertExactKeys(
				$row,
				[ 'batch_id', 'status', 'currency', 'period_from', 'period_to', 'allocated', 'commission_count', 'created_at' ],
				'settlement row'
			);
		}

		if ( count( $out['payments'] ) !== 5
			|| $this->hasRowId( $out['payments'], 'payment_id', $ids['p_m30_foreign'] )
			|| $this->hasRowId( $out['payments'], 'payment_id', $ids['p_m40'] ) ) {
			throw new \Exception( 'payment history leaked a foreign/hidden payment' );
		}
		foreach ( $out['payments'] as $row ) {
			$this->assertExactKeys(
				$row,
				[ 'payment_id', 'batch_id', 'state', 'amount', 'currency', 'created_at' ],
				'payment row'
			);
		}

		$this->assertExactKeys(
			$out,
			[ 'read_only', 'status', 'reason', 'currency', 'payable', 'paid', 'multi_currency', 'balances', 'totals', 'commissions', 'settlements', 'payments' ],
			'top-level projection'
		);

		$this->assertNoForbiddenKeys(
			$out,
			[
				'providerRef', 'provider', 'evidence', 'attempts', 'callbacks', 'approval',
				'reconciliation', 'history', 'idempotencyKey', 'actor', 'basis', 'payer',
				'payerVendor', 'payerRep', 'customer', 'email', 'phone', 'address',
				'terms', 'secret', 'notes', 'vendor',
			]
		);
	}

	public function testPaidCountsOnlyConfirmedTerminalStates() {
		$this->world();
		$irr = $this->total(
			$this->service( $this->db() )->financials( $this->identity( 30, 'marketer', 20 ), $this->singlePrincipal() )['totals'],
			'IRR'
		);

		// 150.00 confirmed + 75.00 reconciled; pending 999.00 and failed
		// 1.00 must never contribute.
		if ( '225.00' !== $irr['paid'] ) {
			throw new \Exception( 'paid must sum confirmed terminal states only, got ' . $irr['paid'] );
		}
	}

	public function testRepresentativeAllowListAggregatesOwnTypes() {
		$ids = $this->world();
		$out = $this->service( $this->db() )->financials( $this->identity( 20, 'representative' ), $this->singlePrincipal() );

		if ( PortalFinancialService::STATUS_AVAILABLE !== $out['status'] || 'IRR' !== $out['currency'] ) {
			throw new \Exception( 'representative projection must be available in IRR' );
		}
		if ( '150.00' !== $out['payable'] || '0.00' !== $out['paid'] ) {
			throw new \Exception( 'representative payable/paid mismatch: ' . $out['payable'] . '/' . $out['paid'] );
		}
		if ( count( $out['commissions'] ) !== 2
			|| $this->hasRowId( $out['commissions'], 'commission_id', $ids['c_rep20_mk'] ) ) {
			throw new \Exception( 'representative must see only representative/affiliate commissions' );
		}

		$types = array_map(
			static function ( $row ) {
				return (string) $row['beneficiary_type'];
			},
			$out['balances']
		);
		sort( $types );
		if ( [ 'affiliate', 'representative' ] !== $types ) {
			throw new \Exception( 'representative balance types mismatch: ' . implode( ',', $types ) );
		}
	}

	public function testNegativeBalanceIsRenderedExactly() {
		$ids = $this->world();
		$this->commission( new CommercialGateway(), 6007, 61, $ids['at_m30_v10_a'], 1.0, 10.0, 'marketer', AttributionVocabulary::COMM_STATUS_CALCULATED );

		$out = $this->service( $this->db() )->financials( $this->identity( 61, 'marketer', 20 ), $this->singlePrincipal() );
		if ( PortalFinancialService::STATUS_AVAILABLE !== $out['status'] || '-20.00' !== $out['payable'] ) {
			throw new \Exception( 'negative payable must be rendered exactly, got ' . (string) $out['payable'] );
		}
	}

	public function testIdleAccountReportsDurableZeroOnly() {
		$this->world();
		$out = $this->service( $this->db() )->financials( $this->identity( 60, 'marketer', 20 ), $this->singlePrincipal() );

		if ( PortalFinancialService::STATUS_AVAILABLE !== $out['status'] || '0.00' !== $out['payable'] || '0.00' !== $out['paid'] ) {
			throw new \Exception( 'an idle account must report the durable zero, not a missing amount' );
		}
		if ( ! empty( $out['commissions'] ) || ! empty( $out['settlements'] ) || ! empty( $out['payments'] ) ) {
			throw new \Exception( 'idle account must have empty histories' );
		}
	}

	/* ------------------------------------------------------------------ *
	 * 2. Cross-user / cross-Principal isolation                           *
	 * ------------------------------------------------------------------ */

	public function testCrossUserFinancialReadsNeverLeak() {
		$ids = $this->world();
		$out = $this->service( $this->db() )->financials( $this->identity( 30, 'marketer', 20 ), $this->singlePrincipal() );

		foreach ( [ 'commissions' => 'commission_id', 'settlements' => 'batch_id', 'payments' => 'payment_id' ] as $list => $key ) {
			foreach ( $out[ $list ] as $row ) {
				$id = (int) $row[ $key ];
				if ( in_array( $id, [ $ids['c_m40'], $ids['b_m40'], $ids['p_m40'] ], true ) ) {
					throw new \Exception( 'cross-user record leaked into ' . $list );
				}
			}
		}
	}

	public function testCrossPrincipalSpanWithholdsAmounts() {
		$ids = $this->world();
		$out = $this->service( $this->db() )->financials( $this->identity( 30, 'marketer', 20 ), $this->vendorPrincipal( 'dokan', 10 ) );

		if ( PortalFinancialService::STATUS_CROSS_PRINCIPAL !== $out['status']
			|| 'cross_principal_financials' !== $out['reason'] ) {
			throw new \Exception( 'cross-Principal span must fail closed, got ' . $out['status'] );
		}
		if ( null !== $out['payable'] || null !== $out['paid'] || ! empty( $out['totals'] ) || ! empty( $out['balances'] ) ) {
			throw new \Exception( 'cross-Principal projection must withhold every aggregated amount' );
		}
		// History stays own-scoped and read-only.
		if ( ! $this->hasRowId( $out['commissions'], 'commission_id', $ids['c_m30_a'] )
			|| $this->hasRowId( $out['commissions'], 'commission_id', $ids['c_m30_v11'] ) ) {
			throw new \Exception( 'cross-Principal history must show only the selected vendor records' );
		}
	}

	public function testSamePrincipalMultivendorProjectionIsAvailable() {
		$this->world();
		$out = $this->service( $this->db() )->financials( $this->identity( 30, 'marketer', 20 ), $this->vendorPrincipal( 'dokan', 10 ) );

		// The fixture deliberately contains a vendor-11 commission, so the
		// same call is cross-Principal.
		if ( PortalFinancialService::STATUS_CROSS_PRINCIPAL !== $out['status'] ) {
			throw new \Exception( 'fixture must be cross-Principal before the clean-case check' );
		}

		// A vendor-10-only Marketer (user 60 has no commissions) resolves
		// to its own durable zero under the same provider Principal.
		$clean = $this->service( $this->db() )->financials( $this->identity( 60, 'marketer', 20 ), $this->vendorPrincipal( 'dokan', 10 ) );
		if ( PortalFinancialService::STATUS_AVAILABLE !== $clean['status'] || '0.00' !== $clean['payable'] ) {
			throw new \Exception( 'a clean multivendor Principal must expose its own durable zero' );
		}
	}

	/* ------------------------------------------------------------------ *
	 * 3. Fail-closed statuses                                             *
	 * ------------------------------------------------------------------ */

	public function testDurableUnavailableWithholdsAmountsButKeepsHistory() {
		$this->world();
		$out = $this->service( null )->financials( $this->identity( 30, 'marketer', 20 ), $this->singlePrincipal() );

		if ( PortalFinancialService::STATUS_DURABLE_UNAVAILABLE !== $out['status']
			|| 'durable_unavailable' !== $out['reason'] ) {
			throw new \Exception( 'missing durable boundary must fail closed, got ' . $out['status'] );
		}
		if ( null !== $out['payable'] || null !== $out['paid'] || ! empty( $out['totals'] ) || ! empty( $out['balances'] ) ) {
			throw new \Exception( 'durable-unavailable projection must withhold amounts' );
		}
		if ( empty( $out['commissions'] ) || empty( $out['settlements'] ) || empty( $out['payments'] ) ) {
			throw new \Exception( 'read-only history must remain visible when amounts are withheld' );
		}
	}

	public function testDurableStorageFailureFailsClosed() {
		$this->world();
		$db = $this->db();
		$db->fail = true;
		$out = $this->service( $db )->financials( $this->identity( 30, 'marketer', 20 ), $this->singlePrincipal() );

		if ( PortalFinancialService::STATUS_DURABLE_UNAVAILABLE !== $out['status'] || null !== $out['payable'] ) {
			throw new \Exception( 'a thrown durable failure must be caught and fail closed' );
		}
	}

	public function testUnreadablePaymentAmountFailsClosed() {
		$ids = $this->world();
		$this->payment( new CommercialGateway(), $ids['b_m30_paid'], 'marketer', 30, 'IRR', '10.005', SettlementVocabulary::PAY_CONFIRMED_SUCCESS );

		$out = $this->service( $this->db() )->financials( $this->identity( 30, 'marketer', 20 ), $this->singlePrincipal() );
		if ( PortalFinancialService::STATUS_UNAVAILABLE !== $out['status'] || 'amount_unreadable' !== $out['reason'] ) {
			throw new \Exception( 'an unreadable confirmed amount must fail closed, got ' . $out['status'] . '/' . $out['reason'] );
		}
		if ( null !== $out['paid'] || ! empty( $out['totals'] ) ) {
			throw new \Exception( 'no partial paid total may be exposed' );
		}
	}

	public function testUnsupportedCurrencyFailsClosed() {
		$ids = $this->world();
		$this->batch( new CommercialGateway(), 'marketer', 30, 'ZZZ', [ $ids['c_m30_a'] ], '5.00', SettlementVocabulary::BATCH_READY );

		$out = $this->service( $this->db() )->financials( $this->identity( 30, 'marketer', 20 ), $this->singlePrincipal() );
		if ( PortalFinancialService::STATUS_UNAVAILABLE !== $out['status'] || 'currency_unavailable' !== $out['reason'] ) {
			throw new \Exception( 'an unsupported recorded currency must fail closed, got ' . $out['status'] . '/' . $out['reason'] );
		}
	}

	public function testMissingIdentityIsRefused() {
		$this->world();
		$out = $this->service( $this->db() )->financials( [ 'userId' => 0, 'role' => '' ], $this->singlePrincipal() );

		if ( PortalFinancialService::STATUS_UNAVAILABLE !== $out['status'] || 'no_identity' !== $out['reason'] ) {
			throw new \Exception( 'a missing portal identity must be refused' );
		}
		if ( ! empty( $out['commissions'] ) || ! empty( $out['settlements'] ) || ! empty( $out['payments'] ) ) {
			throw new \Exception( 'no identity must never produce records' );
		}
	}

	/* ------------------------------------------------------------------ *
	 * 4. REST pipeline: transport, identity, Principal, read-only routes  *
	 * ------------------------------------------------------------------ */

	public function testControllerFinancialsIsOwnScopedAndReadOnly() {
		$ids        = $this->world();
		$db         = $this->db();
		$controller = $this->controller( $db );

		$this->asUser( 30 );
		$mk = $this->data( $controller->financials( new \WP_REST_Request() ), 'marketer financials' );
		if ( PortalFinancialService::STATUS_AVAILABLE !== $mk['status'] || true !== $mk['read_only'] ) {
			throw new \Exception( 'marketer controller projection must be available + read-only' );
		}

		$this->asUser( 40 );
		$other = $this->data( $controller->financials( new \WP_REST_Request() ), 'other marketer financials' );
		foreach ( $other['commissions'] as $row ) {
			if ( (int) $row['commission_id'] === (int) $ids['c_m30_a'] ) {
				throw new \Exception( 'controller leaked another party\'s commission' );
			}
		}

		$this->asUser( 1 );
		$this->expectError( $controller->financials( new \WP_REST_Request() ), 403, 'administrator' );

		$this->asUser( 50 );
		$this->expectError( $controller->financials( new \WP_REST_Request() ), 403, 'non-portal user' );

		$this->asUser( 0 );
		$this->expectError( $controller->financials( new \WP_REST_Request() ), 401, 'guest' );
	}

	public function testFinancialsRouteIsTheOnlySixthReadOnlyRoute() {
		$this->world();
		$controller = $this->controller( $this->db() );
		$controller->register_routes();

		$portal = [];
		foreach ( $GLOBALS['sma_com_routes'] as $route ) {
			if ( 'sma-commercial/v1' === $route['ns'] && 0 === strpos( (string) $route['route'], '/portal/' ) ) {
				$portal[ (string) $route['route'] ] = $route;
			}
		}

		// PO decision 2026-12-17: /portal/withdrawals adds a READ list route and
		// a CREATABLE submit route; every other portal route stays READABLE.
		$expected = [ '/portal/context', '/portal/agreements', '/portal/supervision', '/portal/orders', '/portal/customers', '/portal/financials', '/portal/withdrawals', '/portal/marketer/access-mode', '/portal/verification', '/portal/verification/file' ];
		if ( array_keys( $portal ) !== $expected ) {
			throw new \Exception( 'portal route inventory mismatch: [' . implode( ',', array_keys( $portal ) ) . ']' );
		}
		foreach ( $portal as $path => $route ) {
			if ( $path === '/portal/withdrawals' || $path === '/portal/marketer/access-mode' || $path === '/portal/verification' ) {
				continue;
			}
			if ( \WP_REST_Server::READABLE !== $route['methods'] ) {
				throw new \Exception( $path . ' must be READABLE only' );
			}
			$permission = is_array( $route['permission'] ) ? $route['permission'] : [];
			if ( 'require_participant' !== ( $permission[1] ?? '' ) ) {
				throw new \Exception( $path . ' must stay behind the participant transport gate' );
			}
		}
	}
}

/* ----------------------------------------------------------------- Run -- */

$allPassed = [];
$allFailed = [];
$total     = 0;

echo "SMA Phase 8.3 read-only financial visibility tests (WP-free)\n";
echo str_repeat( '-', 64 ) . "\n";

$ref = new \ReflectionClass( P83FinancialTests::class );
foreach ( $ref->getMethods( \ReflectionMethod::IS_PUBLIC ) as $method ) {
	$name = $method->getName();
	if ( strpos( $name, 'test' ) !== 0 || $method->getDeclaringClass()->getName() !== P83FinancialTests::class ) {
		continue;
	}
	$total++;
	$tests = new P83FinancialTests();
	try {
		$tests->{$name}();
		$allPassed[] = $name;
		echo "  [PASS] {$name}\n";
	} catch ( \Throwable $e ) {
		$allFailed[] = [ $name, $e ];
		echo "  [FAIL] {$name}: {$e->getMessage()}\n";
	}
}

echo str_repeat( '-', 64 ) . "\n";
printf( "Passed: %d, Failed: %d, Total: %d\n", count( $allPassed ), count( $allFailed ), $total );

if ( count( $allFailed ) > 0 ) {
	foreach ( $allFailed as $item ) {
		printf( "\nFAIL %s\n", $item[0] );
		echo $item[1]->getTraceAsString() . "\n";
	}
	exit( SMA_P83_EXIT_FAILURE );
}

exit( SMA_P83_EXIT_OK );
