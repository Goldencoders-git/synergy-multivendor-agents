<?php
/**
 * Framework-free runner for the Phase 8.2 Principal persistence,
 * cardinality, authorization, context and legacy-mapping rules
 * (P-01…P-08).
 *
 * Exercises the REAL production classes against an in-memory repository
 * and the project's WP stubs. No database, no live WordPress, no network.
 *
 * Usage:
 *   php tests/unit/run-p82-principal.php
 *
 * Exit codes: 0 all passed, 1 one or more failures, 2 non-CLI context.
 *
 * @package SMA\Tests\Unit
 */

namespace SMA\Tests\Unit;

use SMA\AdminApp\PrincipalAdminApi;
use SMA\Core\Principal\LegacyPrincipalMapper;
use SMA\Core\Principal\Principal;
use SMA\Core\Principal\PrincipalAccessService;
use SMA\Core\Principal\PrincipalLifecycleService;
use SMA\Core\Principal\PrincipalSchemaInstaller;
use SMA\Core\Principal\WpPrincipalRepository;
use SMA\Portal\PrincipalRef;
use SMA\Portal\PrincipalResolver;
use SMA\Portal\ProviderAdapterInterface;
use SMA\Tests\Support\InMemoryPrincipalRepository;
use WP_Error;

const SMA_P82_PRINCIPAL_EXIT_OK      = 0;
const SMA_P82_PRINCIPAL_EXIT_FAILURE = 1;
const SMA_P82_PRINCIPAL_EXIT_ENV     = 2;

const SMA_P82_P0_KEY = 'single_vendor:site:1';

if ( ! defined( 'ARRAY_A' ) ) {
	define( 'ARRAY_A', 'ARRAY_A' );
}

if ( PHP_SAPI !== 'cli' ) {
	fwrite( STDERR, "CLI only.\n" );
	exit( SMA_P82_PRINCIPAL_EXIT_ENV );
}

$plugin_root = dirname( __DIR__, 2 );

require_once $plugin_root . '/tests/unit/support/commercial-wp-stubs.php';
require_once $plugin_root . '/tests/unit/support/p82-portal-stubs.php';
require_once $plugin_root . '/tests/unit/support/principal-option-stub.php';

if ( file_exists( $plugin_root . '/vendor/autoload.php' ) ) {
	require_once $plugin_root . '/vendor/autoload.php';
}

require_once $plugin_root . '/tests/unit/support/InMemoryPrincipalRepository.php';

/**
 * Mutable provider double for lifecycle/revalidation rules.
 */
final class P82PrincipalFakeAdapter implements ProviderAdapterInterface {

	/** @var bool */
	public $available = true;

	/** @var bool */
	public $operational = true;

	/** @var array<int, bool> */
	public $vendors = [];

	/** @var array<int, string> */
	public $labels = [];

	/**
	 * @return string
	 */
	public function id() {
		return 'dokan';
	}

	/** @return bool */
	public function isAvailable() {
		return $this->available;
	}

	/** @return bool */
	public function isOperational() {
		return $this->operational;
	}

	/**
	 * @param int $userId
	 * @return int
	 */
	public function vendorIdForUser( $userId ) {
		unset( $userId );

		return 0;
	}

	/**
	 * @param int $vendorId
	 * @return bool
	 */
	public function vendorExists( $vendorId ) {
		return isset( $this->vendors[ (int) $vendorId ] );
	}

	/**
	 * @param int $vendorId
	 * @return string
	 */
	public function vendorLabel( $vendorId ) {
		return (string) ( $this->labels[ (int) $vendorId ] ?? '' );
	}

	/**
	 * @return array<string, bool>
	 */
	public function capabilities() {
		return [ 'available' => $this->available, 'operational' => $this->operational ];
	}
}

/**
 * Minimal $wpdb double for schema/repository fail-closed checks.
 */
final class P82PrincipalFakeDb {

	/** @var string */
	public $prefix = 'wp_';

	/** @var bool */
	public $failQueries = false;

	/** @var string[] */
	public $queries = [];

	/** @var bool */
	public $insertResult = false;

	/**
	 * @param string $sql
	 * @return int|false
	 */
	public function query( $sql ) {
		$this->queries[] = (string) $sql;

		return $this->failQueries ? false : 1;
	}

	/**
	 * @param string $sql
	 * @param mixed  ...$args
	 * @return string
	 */
	public function prepare( $sql, ...$args ) {
		unset( $args );

		return (string) $sql;
	}

	/**
	 * @param string $sql
	 * @param mixed  $output
	 * @return array
	 */
	public function get_results( $sql, $output = null ) {
		unset( $sql, $output );

		return [];
	}

	/**
	 * @param string $sql
	 * @param mixed  $output
	 * @return null
	 */
	public function get_row( $sql, $output = null ) {
		unset( $sql, $output );

		return null;
	}

	/**
	 * @param string $sql
	 * @return null
	 */
	public function get_var( $sql ) {
		unset( $sql );

		return null;
	}

	/**
	 * @param string $table
	 * @param array  $data
	 * @param array  $format
	 * @return int|false
	 */
	public function insert( $table, $data, $format = null ) {
		unset( $table, $data, $format );

		return $this->insertResult;
	}

	/**
	 * @param string $table
	 * @param array  $data
	 * @param array  $where
	 * @param array  $format
	 * @param array  $whereFormat
	 * @return int|false
	 */
	public function update( $table, $data, $where, $format = null, $whereFormat = null ) {
		unset( $table, $data, $where, $format, $whereFormat );

		return false;
	}
}

/**
 * Suite.
 */
final class P82PrincipalTests {

	/**
	 * @return InMemoryPrincipalRepository
	 */
	private function repository() {
		return new InMemoryPrincipalRepository();
	}

	/**
	 * @param InMemoryPrincipalRepository $repository
	 * @param string                     $label
	 * @return Principal|null
	 */
	private function seedP0( InMemoryPrincipalRepository $repository, $label = 'Site Store' ) {
		return $repository->seed(
			[
				'principal_key'  => SMA_P82_P0_KEY,
				'principal_type' => Principal::TYPE_SINGLE_VENDOR,
				'status'         => Principal::STATUS_ACTIVE,
				'label'          => $label,
				'site_id'        => 1,
				'provider_state' => Principal::PROVIDER_STATE_NOT_APPLICABLE,
			]
		);
	}

	/**
	 * @param InMemoryPrincipalRepository $repository
	 * @param int                        $vendorId
	 * @param string                     $state
	 * @return Principal|null
	 */
	private function seedVendor( InMemoryPrincipalRepository $repository, $vendorId = 10, $state = Principal::PROVIDER_STATE_VALID ) {
		return $repository->seed(
			[
				'principal_key'      => 'provider:dokan:' . (int) $vendorId,
				'principal_type'     => Principal::TYPE_PROVIDER_VENDOR,
				'status'             => Principal::STATUS_ACTIVE,
				'label'              => 'Store ' . (int) $vendorId,
				'site_id'            => 1,
				'provider'           => 'dokan',
				'provider_vendor_id' => (int) $vendorId,
				'provider_state'     => $state,
				'validated_at'       => gmdate( 'Y-m-d H:i:s' ),
			]
		);
	}

	/**
	 * Reset the stubbed world and seed an administrator (1) and a second
	 * administrator (2) plus a plain user (50).
	 *
	 * @return void
	 */
	private function world() {
		sma_commercial_reset();
		sma_p82_reset();

		sma_commercial_seed_role( 'administrator', [ 'manage_options' => true ] );
		sma_commercial_seed_user( 1, [ 'administrator' ] );
		sma_commercial_seed_user( 2, [ 'administrator' ] );
		sma_commercial_seed_user( 3, [ 'administrator' ] );
		sma_commercial_seed_user( 4, [ 'administrator' ] );
		sma_commercial_seed_user( 50, [] );
		$GLOBALS['sma_com_current_user'] = 1;
	}

	/**
	 * @param mixed $result
	 * @param int   $status
	 * @param string $label
	 * @return WP_Error
	 */
	private function expectError( $result, $status, $label ) {
		if ( ! $result instanceof WP_Error ) {
			throw new \Exception( $label . ': expected WP_Error, got a response' );
		}
		$data = $result->get_error_data( $result->get_error_code() );
		$actual = (int) ( is_array( $data ) && isset( $data['status'] ) ? $data['status'] : 0 );
		if ( $actual !== (int) $status ) {
			throw new \Exception( $label . ': expected status ' . $status . ', got ' . $actual );
		}

		return $result;
	}

	/* ------------------------------------------------------------------ *
	 * 1. Value object + schema                                            *
	 * ------------------------------------------------------------------ */

	public function testPrincipalValueObjectIsNarrowAndValidated() {
		$principal = new Principal(
			[
				'principal_key'  => SMA_P82_P0_KEY,
				'principal_type' => Principal::TYPE_SINGLE_VENDOR,
				'status'         => Principal::STATUS_ACTIVE,
				'label'          => 'Main',
				'site_id'        => 1,
			]
		);

		$wire = $principal->toArray();
		if ( isset( $wire['provider_vendor_id'] ) || isset( $wire['providerVendorId'] ) ) {
			throw new \Exception( 'provider vendor id must never be serialized' );
		}
		if ( 'single' !== $wire['mode'] || SMA_P82_P0_KEY !== $wire['key'] ) {
			throw new \Exception( 'single-vendor wire shape mismatch' );
		}
		if ( ! $principal->toRef() instanceof PrincipalRef || ! $principal->isValidForAccess() ) {
			throw new \Exception( 'single-vendor Principal must be usable' );
		}

		foreach (
			[
				[ 'principal_key' => 'x', 'principal_type' => 'bogus' ],
				[ 'principal_key' => 'provider:dokan:10', 'principal_type' => Principal::TYPE_PROVIDER_VENDOR ],
				[ 'principal_key' => 'x', 'principal_type' => Principal::TYPE_SINGLE_VENDOR, 'status' => 'bogus' ],
			] as $invalid
		) {
			$threw = false;
			try {
				new Principal( $invalid );
			} catch ( \InvalidArgumentException $expected ) {
				$threw = true;
			}
			if ( ! $threw ) {
				throw new \Exception( 'invalid Principal shape must be rejected: ' . json_encode( $invalid ) );
			}
		}

		$invalidProvider = new Principal(
			[
				'principal_key'      => 'provider:dokan:10',
				'principal_type'     => Principal::TYPE_PROVIDER_VENDOR,
				'provider'           => 'dokan',
				'provider_vendor_id' => 10,
				'provider_state'     => Principal::PROVIDER_STATE_INVALID,
			]
		);
		if ( $invalidProvider->isValidForAccess() ) {
			throw new \Exception( 'an invalid provider identity must never be usable' );
		}
	}

	public function testSchemaCreatesFiveTablesAndOneActiveP0Invariant() {
		$installer  = new PrincipalSchemaInstaller( new P82PrincipalFakeDb(), 'wp_' );
		$statements = $installer->statements();

		if ( 5 !== count( $statements ) ) {
			throw new \Exception( 'expected 5 Principal tables, got ' . count( $statements ) );
		}
		$sql = implode( "\n", $statements );
		foreach ( [ 'sma_principals', 'sma_principal_admins', 'sma_principal_legacy_map', 'sma_principal_legacy_alias', 'sma_principal_audit' ] as $table ) {
			if ( false === strpos( $sql, $table ) ) {
				throw new \Exception( 'missing table ' . $table );
			}
		}
		if ( 5 !== substr_count( $sql, 'CREATE TABLE IF NOT EXISTS' ) ) {
			throw new \Exception( 'every statement must be a non-destructive CREATE TABLE IF NOT EXISTS' );
		}
		if ( false === strpos( $sql, 'uq_active_single_vendor' ) || false === strpos( $sql, 'GENERATED ALWAYS AS' ) ) {
			throw new \Exception( 'one-active-P0 storage invariant missing' );
		}
		if ( preg_match( '/\b(DROP|TRUNCATE)\b/i', $sql ) || preg_match( '/\bALTER\s+TABLE\b/i', $sql ) ) {
			throw new \Exception( 'schema must never be destructive' );
		}
		foreach ( $statements as $statement ) {
			if ( false === stripos( $statement, 'ENGINE=InnoDB' ) ) {
				throw new \Exception( 'Principal tables must be InnoDB' );
			}
		}
	}

	public function testSchemaInstallIsIdempotentAndFailClosed() {
		sma_commercial_reset();
		$db        = new P82PrincipalFakeDb();
		$installer = new PrincipalSchemaInstaller( $db, 'wp_' );

		if ( ! $installer->install() ) {
			throw new \Exception( 'install must succeed on a clean database double' );
		}
		if ( ! $installer->isInstalled() || '1' !== $installer->installedMarker() ) {
			throw new \Exception( 'install must set the version marker' );
		}
		$before = count( $db->queries );
		if ( ! $installer->install() || count( $db->queries ) !== $before + 5 ) {
			throw new \Exception( 'install must be idempotently re-runnable (CREATE TABLE IF NOT EXISTS)' );
		}

		sma_commercial_reset();
		$failing = new P82PrincipalFakeDb();
		$failing->failQueries = true;
		$broken  = new PrincipalSchemaInstaller( $failing, 'wp_' );
		if ( $broken->install() ) {
			throw new \Exception( 'a failed statement must fail the install' );
		}
		if ( '' !== $broken->installedMarker() ) {
			throw new \Exception( 'a failed install must never set the marker (fail-closed)' );
		}
	}

	/* ------------------------------------------------------------------ *
	 * 2. Cardinality                                                      *
	 * ------------------------------------------------------------------ */

	public function testBootstrapCreatesExactlyOneP0AndIsIdempotent() {
		$repository = $this->repository();
		$lifecycle  = new PrincipalLifecycleService( $repository );

		$first = $lifecycle->bootstrapSingleVendor( 1, 'Site Store', 0 );
		if ( empty( $first['ok'] ) || ! $first['principal'] instanceof Principal ) {
			throw new \Exception( 'bootstrap must create P0' );
		}
		$active = $repository->activeSingleVendors( 1 );
		if ( 1 !== count( $active ) || SMA_P82_P0_KEY !== $active[0]->key() ) {
			throw new \Exception( 'exactly one P0 must exist' );
		}

		$second = $lifecycle->bootstrapSingleVendor( 1, 'Site Store', 0 );
		if ( empty( $second['ok'] ) || $second['principal']->id() !== $first['principal']->id() ) {
			throw new \Exception( 'bootstrap must be idempotent' );
		}
		if ( 1 !== count( $repository->activeSingleVendors( 1 ) ) ) {
			throw new \Exception( 'a repeated bootstrap must not create a second P0' );
		}
	}

	public function testZeroP0FailsClosed() {
		$repository = $this->repository();
		$adapter    = new P82PrincipalFakeAdapter();
		$adapter->available = false;
		$resolver   = new PrincipalResolver(
			null,
			$adapter,
			null,
			$repository,
			new PrincipalLifecycleService( $repository, $adapter )
		);

		$result = $resolver->resolve( [ 'role' => 'representative', 'userId' => 20 ], 20 );
		if ( ! empty( $result['ok'] ) || PrincipalResolver::REASON_NO_PRINCIPAL !== $result['reason'] ) {
			throw new \Exception( 'zero P0 must deny with no_principal, got ' . $result['reason'] );
		}
	}

	public function testMultipleP0FailsClosed() {
		$repository = $this->repository();
		$this->seedP0( $repository );
		$repository->forceInsert(
			[
				'principal_key'  => 'single_vendor:site:1:legacy',
				'principal_type' => Principal::TYPE_SINGLE_VENDOR,
				'status'         => Principal::STATUS_ACTIVE,
				'label'          => 'Duplicate',
				'site_id'        => 1,
			]
		);
		if ( 2 !== count( $repository->activeSingleVendors( 1 ) ) ) {
			throw new \Exception( 'fixture must contain two active P0 records' );
		}

		$adapter  = new P82PrincipalFakeAdapter();
		$adapter->available = false;
		$resolver = new PrincipalResolver(
			null,
			$adapter,
			null,
			$repository,
			new PrincipalLifecycleService( $repository, $adapter )
		);
		$result   = $resolver->resolve( [ 'role' => 'representative', 'userId' => 20 ], 20 );
		if ( ! empty( $result['ok'] ) || PrincipalResolver::REASON_AMBIGUOUS_PRINCIPAL !== $result['reason'] ) {
			throw new \Exception( 'multiple P0 must deny with ambiguous_principal, got ' . $result['reason'] );
		}

		$bootstrap = ( new PrincipalLifecycleService( $repository ) )->bootstrapSingleVendor( 1, 'Site' );
		if ( ! empty( $bootstrap['ok'] ) || PrincipalLifecycleService::REASON_CARDINALITY_MULTIPLE !== $bootstrap['reason'] ) {
			throw new \Exception( 'bootstrap must refuse when multiple P0 exist' );
		}
	}

	/* ------------------------------------------------------------------ *
	 * 3. Administrator authorization                                      *
	 * ------------------------------------------------------------------ */

	public function testAdministratorIsNeverAutomaticallyAuthorized() {
		$this->world();
		$repository = $this->repository();
		$this->seedP0( $repository );
		$access = new PrincipalAccessService( $repository );

		if ( ! user_can( 1, 'manage_options' ) ) {
			throw new \Exception( 'fixture administrator must hold manage_options' );
		}
		$decision = $access->authorize( 1, SMA_P82_P0_KEY );
		if ( ! empty( $decision['ok'] ) || PrincipalAccessService::REASON_NOT_AUTHORIZED !== $decision['reason'] ) {
			throw new \Exception( 'administrator must NOT be authorized without an explicit association' );
		}
		if ( [] !== $access->principalsFor( 1 ) ) {
			throw new \Exception( 'an unassociated administrator must see no Principal' );
		}
	}

	public function testExplicitClaimGrantAndRevoke() {
		$this->world();
		$repository = $this->repository();
		$this->seedP0( $repository );
		$access = new PrincipalAccessService( $repository );

		$claim = $access->claim( 1, SMA_P82_P0_KEY );
		if ( empty( $claim['ok'] ) ) {
			throw new \Exception( 'first explicit claim must succeed: ' . $claim['reason'] );
		}
		if ( empty( $access->authorize( 1, SMA_P82_P0_KEY )['ok'] ) ) {
			throw new \Exception( 'the claiming administrator must be authorized' );
		}

		$secondClaim = $access->claim( 2, SMA_P82_P0_KEY );
		if ( ! empty( $secondClaim['ok'] ) || PrincipalAccessService::REASON_ALREADY_CLAIMED !== $secondClaim['reason'] ) {
			throw new \Exception( 'claim must not take over an already-managed Principal' );
		}

		$nonAdmin = $access->grant( 1, SMA_P82_P0_KEY, 50 );
		if ( ! empty( $nonAdmin['ok'] ) || PrincipalAccessService::REASON_TARGET_NOT_ADMIN !== $nonAdmin['reason'] ) {
			throw new \Exception( 'a non-administrator target must be refused' );
		}

		$unauthorizedGrant = $access->grant( 4, SMA_P82_P0_KEY, 2 );
		if ( ! empty( $unauthorizedGrant['ok'] ) || PrincipalAccessService::REASON_NOT_AUTHORIZED !== $unauthorizedGrant['reason'] ) {
			throw new \Exception( 'an unassociated administrator must not grant access' );
		}

		if ( empty( $access->grant( 1, SMA_P82_P0_KEY, 2, 'second admin' )['ok'] ) ) {
			throw new \Exception( 'an authorized administrator must be able to grant a second administrator' );
		}
		if ( empty( $access->authorize( 2, SMA_P82_P0_KEY )['ok'] ) ) {
			throw new \Exception( 'the granted administrator must be authorized' );
		}

		if ( empty( $access->revoke( 1, SMA_P82_P0_KEY, 2, 'no longer needed' )['ok'] ) ) {
			throw new \Exception( 'revoke must succeed' );
		}
		$afterRevoke = $access->authorize( 2, SMA_P82_P0_KEY );
		if ( ! empty( $afterRevoke['ok'] ) || PrincipalAccessService::REASON_NOT_AUTHORIZED !== $afterRevoke['reason'] ) {
			throw new \Exception( 'revocation must be immediate on the next request' );
		}
	}

	public function testOneAdministratorMayManageMultiplePrincipalsWithoutCrossLeakage() {
		$this->world();
		$repository = $this->repository();
		$this->seedP0( $repository );
		$this->seedVendor( $repository, 10 );
		$this->seedVendor( $repository, 11 );
		$access = new PrincipalAccessService( $repository );

		$claim = $access->claim( 1, SMA_P82_P0_KEY );
		if ( empty( $claim['ok'] ) ) {
			throw new \Exception( 'claim failed: ' . $claim['reason'] );
		}
		if ( empty( $access->claim( 1, 'provider:dokan:10' )['ok'] ) ) {
			throw new \Exception( 'administrator 1 must be able to claim the unassociated vendor 10 explicitly' );
		}
		if ( empty( $access->claim( 1, 'provider:dokan:11' )['ok'] ) ) {
			throw new \Exception( 'administrator 1 must be able to claim the unassociated vendor 11 explicitly' );
		}

		$keys = array_map(
			static function ( Principal $principal ) {
				return $principal->key();
			},
			$access->principalsFor( 1 )
		);
		sort( $keys );
		$expected = [ 'provider:dokan:10', 'provider:dokan:11', SMA_P82_P0_KEY ];
		sort( $expected );
		if ( $keys !== $expected ) {
			throw new \Exception( 'administrator 1 must see exactly its three explicit Principals, got ' . json_encode( $keys ) );
		}

		if ( empty( $access->grant( 1, 'provider:dokan:10', 2 )['ok'] ) ) {
			throw new \Exception( 'vendor 10 grant to administrator 2 failed' );
		}
		if ( empty( $access->authorize( 2, 'provider:dokan:10' )['ok'] ) ) {
			throw new \Exception( 'administrator 2 must be authorized for vendor 10' );
		}
		$leak = $access->authorize( 2, 'provider:dokan:11' );
		if ( ! empty( $leak['ok'] ) || PrincipalAccessService::REASON_NOT_AUTHORIZED !== $leak['reason'] ) {
			throw new \Exception( 'administrator 2 must NOT inherit access to vendor 11' );
		}
	}

	public function testContextPayloadIsNarrowAndOperationScoped() {
		$this->world();
		$repository = $this->repository();
		$this->seedP0( $repository );
		$this->seedVendor( $repository, 10 );
		$access = new PrincipalAccessService( $repository );
		$access->claim( 1, SMA_P82_P0_KEY );
		$access->claim( 1, 'provider:dokan:10' );

		$p0 = $access->context( 1, SMA_P82_P0_KEY );
		if ( empty( $p0['ok'] ) || ! is_array( $p0['principal'] ) ) {
			throw new \Exception( 'P0 context must resolve' );
		}
		if ( isset( $p0['principal']['provider_vendor_id'] ) || isset( $p0['principal']['providerVendorId'] ) ) {
			throw new \Exception( 'context must not leak the provider vendor id' );
		}
		if ( in_array( 'revalidate', $p0['principal']['authorized_operations'], true ) ) {
			throw new \Exception( 'P0 must not advertise provider revalidation' );
		}

		$vendor = $access->context( 1, 'provider:dokan:10' );
		if ( empty( $vendor['ok'] ) || ! in_array( 'revalidate', $vendor['principal']['authorized_operations'], true ) ) {
			throw new \Exception( 'a provider Principal must advertise revalidation' );
		}
	}

	/* ------------------------------------------------------------------ *
	 * 4. Legacy mapping                                                   *
	 * ------------------------------------------------------------------ */

	public function testLegacyMappingNeverGuesses() {
		$repository = $this->repository();
		$p0         = $this->seedP0( $repository );
		$vendor     = $this->seedVendor( $repository, 10 );
		$mapper     = new LegacyPrincipalMapper( $repository );

		$mapped = $mapper->mapRecord( LegacyPrincipalMapper::RECORD_AGREEMENT, '501', 10, 1 );
		if ( empty( $mapped['ok'] ) || LegacyPrincipalMapper::STATUS_MAPPED !== $mapped['status'] || $mapped['principal_id'] !== $vendor->id() ) {
			throw new \Exception( 'an unambiguous vendor must map to its provider Principal' );
		}

		$unmapped = $mapper->mapRecord( LegacyPrincipalMapper::RECORD_ATTRIBUTION, '502', 99, 1 );
		if ( empty( $unmapped['ok'] ) || LegacyPrincipalMapper::STATUS_UNMAPPED !== $unmapped['status'] ) {
			throw new \Exception( 'no candidate must be recorded as unmapped, never guessed' );
		}

		$noVendor = $mapper->mapRecord( LegacyPrincipalMapper::RECORD_COMMISSION, '503', 0, 1 );
		if ( LegacyPrincipalMapper::STATUS_UNMAPPED !== $noVendor['status'] || LegacyPrincipalMapper::REASON_NO_VENDOR !== $noVendor['reason'] ) {
			throw new \Exception( 'a record without a vendor reference must be unmapped' );
		}

		// Adding a P0 legacy alias makes vendor 10 ambiguous (two candidates).
		$repository->addLegacyAlias( $p0->id(), 'legacy_vendor', '10', 0 );
		if ( 2 !== count( $repository->candidatePrincipalsForVendor( 10, 1 ) ) ) {
			throw new \Exception( 'fixture must produce two candidate Principals' );
		}
		$ambiguous = $mapper->mapRecord( LegacyPrincipalMapper::RECORD_AGREEMENT, '504', 10, 1 );
		if ( LegacyPrincipalMapper::STATUS_AMBIGUOUS !== $ambiguous['status'] ) {
			throw new \Exception( 'multiple candidates must be recorded as ambiguous' );
		}

		// Idempotent: a recorded mapping is not rewritten.
		$repeat = $mapper->mapRecord( LegacyPrincipalMapper::RECORD_AGREEMENT, '501', 10, 1 );
		if ( empty( $repeat['ok'] ) || empty( $repeat['skipped'] ) ) {
			throw new \Exception( 'a mapped record must be skipped on rerun' );
		}

		$report = $mapper->report( LegacyPrincipalMapper::STATUS_AMBIGUOUS );
		if ( 1 !== count( $report ) || '504' !== (string) $report[0]['legacy_ref'] ) {
			throw new \Exception( 'ambiguous mappings must be reportable' );
		}
	}

	public function testLegacyScanEnumeratesEveryRecordTypeAndIsIdempotent() {
		sma_commercial_reset();
		sma_p82_reset();

		$repository = $this->repository();
		$this->seedVendor( $repository, 10 );
		$mapper = new LegacyPrincipalMapper( $repository );

		// The stub get_posts() compares post_status exactly; 'any' is the
		// mapper's production query value and is seeded verbatim here.
		sma_commercial_seed_post( 700, 'sma_agreement_type', 0, 'any' );
		update_post_meta( 700, 'sma_agree_vendor', 10 );
		sma_commercial_seed_post( 701, 'sma_attribution_type', 0, 'any' );
		update_post_meta( 701, 'sma_attr_vendor', 99 );
		sma_commercial_seed_post( 702, 'sma_commission_type', 0, 'any' );
		update_post_meta( 702, 'sma_comm_payer_vendor', 10 );

		$first = $mapper->scan( 1 );
		if ( empty( $first['ok'] ) ) {
			throw new \Exception( 'scan must complete against the stub store' );
		}
		if ( 3 !== $first['scanned'] || 2 !== $first['mapped'] || 1 !== $first['unmapped'] || 0 !== $first['ambiguous'] ) {
			throw new \Exception( 'scan summary mismatch: ' . json_encode( $first ) );
		}

		$second = $mapper->scan( 1 );
		if ( 3 !== $second['scanned'] || 2 !== $second['skipped'] || 1 !== $second['unmapped'] ) {
			throw new \Exception( 'a repeated scan must be idempotent: ' . json_encode( $second ) );
		}
	}

	/* ------------------------------------------------------------------ *
	 * 5. Vendor revalidation                                              *
	 * ------------------------------------------------------------------ */

	public function testVendorCreationIsIdempotentAndRevalidationFailsClosed() {
		$this->world();
		$repository = $this->repository();
		$adapter    = new P82PrincipalFakeAdapter();
		$adapter->vendors = [ 10 => true ];
		$adapter->labels  = [ 10 => 'Store Ten' ];
		$lifecycle  = new PrincipalLifecycleService( $repository, $adapter );

		$first = $lifecycle->ensureProviderVendor( 'dokan', 10, 'Store Ten', 1, 0 );
		if ( empty( $first['ok'] ) || ! $first['principal'] instanceof Principal ) {
			throw new \Exception( 'a validated vendor must create a Principal: ' . $first['reason'] );
		}
		$second = $lifecycle->ensureProviderVendor( 'dokan', 10, 'Store Ten', 1, 0 );
		if ( empty( $second['ok'] ) || $second['principal']->id() !== $first['principal']->id() ) {
			throw new \Exception( 'vendor Principal creation must be idempotent' );
		}
		if ( Principal::PROVIDER_STATE_VALID !== $second['principal']->providerState() ) {
			throw new \Exception( 'a validated vendor must be stored valid' );
		}

		$access = new PrincipalAccessService( $repository );
		$access->claim( 1, $first['principal']->key() );
		if ( empty( $access->authorize( 1, $first['principal']->key() )['ok'] ) ) {
			throw new \Exception( 'an associated valid vendor must authorize' );
		}

		// The vendor disappears: stored state closes and access is denied.
		$adapter->vendors = [];
		$closed = $lifecycle->revalidateProvider( $second['principal'], 1 );
		if ( ! empty( $closed['ok'] ) || Principal::PROVIDER_STATE_INVALID !== $closed['state'] ) {
			throw new \Exception( 'a vanished vendor must revalidate invalid' );
		}
		$denied = $access->authorize( 1, $first['principal']->key() );
		if ( ! empty( $denied['ok'] ) || PrincipalAccessService::REASON_PROVIDER_INVALID !== $denied['reason'] ) {
			throw new \Exception( 'an invalid provider must deny even an associated administrator' );
		}

		// Provider unavailable (plugin gone) is distinct from invalid.
		$adapter->available = false;
		$unavailable = $lifecycle->revalidateProvider( $repository->findByKey( $first['principal']->key() ), 1 );
		if ( ! empty( $unavailable['ok'] ) || Principal::PROVIDER_STATE_UNAVAILABLE !== $unavailable['state'] ) {
			throw new \Exception( 'an unavailable provider must revalidate unavailable' );
		}

		// Recovery after the vendor is valid again.
		$adapter->available = true;
		$adapter->vendors   = [ 10 => true ];
		$recovered = $lifecycle->revalidateProvider( $repository->findByKey( $first['principal']->key() ), 1 );
		if ( empty( $recovered['ok'] ) || Principal::PROVIDER_STATE_VALID !== $recovered['state'] ) {
			throw new \Exception( 'a recovered vendor must revalidate valid' );
		}
		if ( empty( $access->authorize( 1, $first['principal']->key() )['ok'] ) ) {
			throw new \Exception( 'access must resume after a successful revalidation' );
		}
	}

	public function testProviderMismatchFailsClosed() {
		$repository = $this->repository();
		$repository->seed(
			[
				'principal_key'      => 'provider:other:10',
				'principal_type'     => Principal::TYPE_PROVIDER_VENDOR,
				'status'             => Principal::STATUS_ACTIVE,
				'label'              => 'Other',
				'site_id'            => 1,
				'provider'           => 'other',
				'provider_vendor_id' => 10,
				'provider_state'     => Principal::PROVIDER_STATE_VALID,
			]
		);
		$adapter   = new P82PrincipalFakeAdapter();
		$lifecycle = new PrincipalLifecycleService( $repository, $adapter );
		$result    = $lifecycle->revalidateProvider( $repository->findByKey( 'provider:other:10' ) );

		if ( ! empty( $result['ok'] ) || Principal::PROVIDER_STATE_INVALID !== $result['state'] ) {
			throw new \Exception( 'a Principal from a different provider must fail closed' );
		}
	}

	/* ------------------------------------------------------------------ *
	 * 6. Missing storage                                                  *
	 * ------------------------------------------------------------------ */

	public function testRepositoryFailsClosedWithoutStorage() {
		$db         = new P82PrincipalFakeDb();
		$repository = new WpPrincipalRepository( $db, 'wp_' );

		if ( [] !== $repository->activeSingleVendors( 1 ) ) {
			throw new \Exception( 'missing storage must never return a Principal' );
		}
		if ( null !== $repository->findByKey( SMA_P82_P0_KEY ) ) {
			throw new \Exception( 'missing storage must not resolve a key' );
		}
		if ( null !== $repository->insertPrincipal( [ 'principal_key' => SMA_P82_P0_KEY, 'principal_type' => Principal::TYPE_SINGLE_VENDOR ] ) ) {
			throw new \Exception( 'missing storage must not create a Principal' );
		}
		if ( $repository->isAuthorized( 1, 1 ) ) {
			throw new \Exception( 'missing storage must never authorize' );
		}
	}

	/* ------------------------------------------------------------------ *
	 * 7. Admin REST surface                                               *
	 * ------------------------------------------------------------------ */

	public function testAdminApiShowsOnlyAuthorizedPrincipalsAndValidatesContext() {
		$this->world();
		$repository = $this->repository();
		$this->seedP0( $repository );
		$this->seedVendor( $repository, 10 );
		$access    = new PrincipalAccessService( $repository );
		$lifecycle = new PrincipalLifecycleService( $repository );
		$mapper    = new LegacyPrincipalMapper( $repository );
		$api       = new PrincipalAdminApi( $repository, $access, $lifecycle, $mapper );

		$before = $api->list_principals()->get_data();
		if ( 0 !== $before['total'] || 1 !== count( $before['claimable'] ) ) {
			throw new \Exception( 'an unassociated administrator must see zero Principals and one claimable P0' );
		}

		$claim = $api->claim( new \WP_REST_Request( [ 'principal' => SMA_P82_P0_KEY ] ) );
		if ( $claim instanceof WP_Error ) {
			throw new \Exception( 'claim endpoint failed: ' . $claim->get_error_code() );
		}
		$after = $api->list_principals()->get_data();
		if ( 1 !== $after['total'] || SMA_P82_P0_KEY !== $after['items'][0]['key'] ) {
			throw new \Exception( 'the claimed P0 must be the only listed Principal' );
		}
		if ( [] !== $after['claimable'] ) {
			throw new \Exception( 'a claimed P0 must not remain claimable' );
		}

		$forged = $api->context( new \WP_REST_Request( [ 'principal' => 'provider:dokan:10' ] ) );
		$this->expectError( $forged, 403, 'forged/unassociated context' );

		$notAdmin = $api->grant(
			new \WP_REST_Request(
				[
					'principal'   => SMA_P82_P0_KEY,
					'target_user' => 50,
					'reason'      => 'test',
				]
			)
		);
		$this->expectError( $notAdmin, 400, 'non-administrator target' );

		$granted = $api->grant(
			new \WP_REST_Request(
				[
					'principal'   => SMA_P82_P0_KEY,
					'target_user' => 2,
					'reason'      => 'second admin',
				]
			)
		);
		if ( $granted instanceof WP_Error ) {
			throw new \Exception( 'grant endpoint failed: ' . $granted->get_error_code() );
		}

		$admins = $api->admins( new \WP_REST_Request( [ 'principal' => SMA_P82_P0_KEY ] ) )->get_data();
		if ( 2 !== $admins['total'] ) {
			throw new \Exception( 'association directory must contain both administrators' );
		}

		// Administrator 2 sees only the Principal it was explicitly given.
		$GLOBALS['sma_com_current_user'] = 2;
		$asTwo = $api->list_principals()->get_data();
		if ( 1 !== $asTwo['total'] || SMA_P82_P0_KEY !== $asTwo['items'][0]['key'] ) {
			throw new \Exception( 'administrator 2 must see exactly the granted Principal' );
		}

		if ( ! $api->validate_principal_key( SMA_P82_P0_KEY ) || ! $api->validate_principal_key( 'provider:dokan:10' ) ) {
			throw new \Exception( 'official Principal keys must validate' );
		}
		foreach ( [ '', 'bogus', 'single_vendor:site:x', 'provider::10', 'provider:dokan:0x10' ] as $invalid ) {
			if ( $api->validate_principal_key( $invalid ) ) {
				throw new \Exception( 'invalid Principal key accepted: ' . $invalid );
			}
		}
	}

	public function testAdminApiLegacyReportUsesRecordedDecisionsOnly() {
		$this->world();
		$repository = $this->repository();
		$this->seedVendor( $repository, 10 );
		$mapper = new LegacyPrincipalMapper( $repository );
		$mapper->mapRecord( LegacyPrincipalMapper::RECORD_AGREEMENT, '900', 10, 1 );
		$mapper->mapRecord( LegacyPrincipalMapper::RECORD_AGREEMENT, '901', 99, 1 );
		$api = new PrincipalAdminApi(
			$repository,
			new PrincipalAccessService( $repository ),
			new PrincipalLifecycleService( $repository ),
			$mapper
		);

		$all = $api->legacy_mappings( new \WP_REST_Request() )->get_data();
		if ( 2 !== $all['total'] ) {
			throw new \Exception( 'legacy report must include every recorded decision' );
		}
		$unmapped = $api->legacy_mappings( new \WP_REST_Request( [ 'status' => LegacyPrincipalMapper::STATUS_UNMAPPED ] ) )->get_data();
		if ( 1 !== $unmapped['total'] || '901' !== $unmapped['items'][0]['legacy_ref'] ) {
			throw new \Exception( 'status filter must return only unmapped records' );
		}
	}
}

/* ---------------------------------------------------------------------- *
 * Runner                                                                  *
 * ---------------------------------------------------------------------- */

$tests = new P82PrincipalTests();
$methods = array_values(
	array_filter(
		get_class_methods( $tests ),
		static function ( $method ) {
			return 0 === strpos( $method, 'test' );
		}
	)
);

$failures = [];
foreach ( $methods as $method ) {
	try {
		$tests->{$method}();
		$results[] = [ $method, null ];
	} catch ( \Throwable $error ) {
		$failures[] = [ $method, $error ];
		$results[]  = [ $method, $error ];
	}
}

echo "SMA Phase 8.2 Principal persistence/authorization tests (WP-free)\n";
echo str_repeat( '-', 60 ) . "\n";
foreach ( $results as $result ) {
	if ( null === $result[1] ) {
		echo "  [PASS] {$result[0]}\n";
	} else {
		echo "  [FAIL] {$result[0]}: {$result[1]->getMessage()}\n";
	}
}
echo str_repeat( '-', 60 ) . "\n";
echo 'Passed: ' . ( count( $methods ) - count( $failures ) ) . ', Failed: ' . count( $failures ) . ', Total: ' . count( $methods ) . "\n";

if ( ! empty( $failures ) ) {
	foreach ( $failures as $failure ) {
		echo "\n{$failure[0]} trace:\n" . $failure[1]->getTraceAsString() . "\n";
	}
	exit( SMA_P82_PRINCIPAL_EXIT_FAILURE );
}

exit( SMA_P82_PRINCIPAL_EXIT_OK );
