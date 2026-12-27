<?php
/**
 * Framework-free runner for the REAL Phase 8.2 Dokan adapter
 * (src/Portal/DokanProviderAdapter.php).
 *
 * This suite runs in a SEPARATE PHP process per scenario because Dokan is
 * detected through plain function_exists()/defined() calls, which cannot
 * be withdrawn inside one process. tests/unit/run-p82-portal.php covers
 * the single-vendor path (no Dokan at all) and the multivendor pipeline
 * through an injected adapter double; this runner proves that the REAL
 * adapter maps Dokan presence → availability → validation correctly and
 * fails closed in every partial state.
 *
 * What is proven here:
 *   - Dokan absent                  → not available, not operational.
 *   - DOKAN_PLUGIN_VERSION only     → available but NOT operational
 *                                     (presence is never validation).
 *   - only one helper present       → available but NOT operational.
 *   - both helpers present          → operational; a vendor is valid only
 *                                     when the WP user exists AND the
 *                                     store payload is a non-empty array.
 *   - vendor lookup result shapes   → object with get_id() and numeric.
 *   - end-to-end with the REAL adapter + PrincipalResolver: an active
 *     representative agreement resolves to provider:dokan:<id>, a missing
 *     agreement denies with no_principal, a stale vendor denies with
 *     invalid_vendor.
 *
 * Usage:
 *   php tests/unit/run-p82-dokan-adapter.php [none|constant_only|store_only|lookup_only|operational]
 *
 * With no argument every scenario is executed in its own child process.
 *
 * Exit codes: 0 all passed, 1 one or more failures, 2 non-CLI context.
 *
 * @package SMA\Tests\Unit
 */

namespace SMA\Tests\Unit;

use SMA\Commercial\Shared\AgreementVocabulary;
use SMA\Commercial\Shared\CommercialGateway;
use SMA\Core\Principal\PrincipalLifecycleService;
use SMA\Portal\DokanProviderAdapter;
use SMA\Portal\PortalIdentityResolver;
use SMA\Portal\PrincipalResolver;
use SMA\Tests\Support\InMemoryPrincipalRepository;

const SMA_P82_DOKAN_EXIT_OK      = 0;
const SMA_P82_DOKAN_EXIT_FAILURE = 1;
const SMA_P82_DOKAN_EXIT_ENV     = 2;

const SMA_P82_DOKAN_MODES = [ 'none', 'constant_only', 'store_only', 'lookup_only', 'operational' ];

if ( PHP_SAPI !== 'cli' ) {
	fwrite( STDERR, "CLI only.\n" );
	exit( SMA_P82_DOKAN_EXIT_ENV );
}

$plugin_root = dirname( __DIR__, 2 );

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', $plugin_root . '/' );
}

require_once $plugin_root . '/tests/unit/support/commercial-wp-stubs.php';

if ( file_exists( $plugin_root . '/vendor/autoload.php' ) ) {
	require_once $plugin_root . '/vendor/autoload.php';
}

require_once $plugin_root . '/tests/unit/support/InMemoryPrincipalRepository.php';

/**
 * @param string $message
 * @return void
 */
function sma_p82_dokan_fail( $message ) {
	throw new \RuntimeException( $message );
}

/**
 * @param bool   $condition
 * @param string $message
 * @return void
 */
function sma_p82_dokan_assert( $condition, $message ) {
	if ( ! $condition ) {
		sma_p82_dokan_fail( $message );
	}
}

/* ------------------------------------------------------------------ *
 * Parent mode: run every scenario in a child process.                 *
 * ------------------------------------------------------------------ */

$requested_mode = isset( $argv[1] ) ? (string) $argv[1] : '';

if ( '' === $requested_mode ) {
	echo "SMA Phase 8.2 Dokan adapter scenarios (separate processes)\n";
	echo str_repeat( '-', 60 ) . "\n";

	$failures = 0;
	foreach ( SMA_P82_DOKAN_MODES as $mode ) {
		$command = escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __FILE__ ) . ' ' . escapeshellarg( $mode ) . ' 2>&1';
		$output  = [];
		$status  = 0;
		exec( $command, $output, $status );
		$last = count( $output ) > 0 ? $output[ count( $output ) - 1 ] : '';
		if ( 0 === $status ) {
			echo "  [PASS] {$mode}\n";
			continue;
		}
		$failures++;
		echo "  [FAIL] {$mode}\n";
		foreach ( $output as $line ) {
			echo '         ' . $line . "\n";
		}
		if ( '' === $last ) {
			echo "         (no output)\n";
		}
	}

	echo str_repeat( '-', 60 ) . "\n";
	printf( "Passed: %d, Failed: %d, Total: %d\n", count( SMA_P82_DOKAN_MODES ) - $failures, $failures, count( SMA_P82_DOKAN_MODES ) );

	exit( $failures > 0 ? SMA_P82_DOKAN_EXIT_FAILURE : SMA_P82_DOKAN_EXIT_OK );
}

/* ------------------------------------------------------------------ *
 * Child mode: load the stand-ins for exactly one scenario.            *
 * ------------------------------------------------------------------ */

if ( ! in_array( $requested_mode, SMA_P82_DOKAN_MODES, true ) ) {
	fwrite( STDERR, 'Unknown scenario: ' . $requested_mode . "\n" );
	exit( SMA_P82_DOKAN_EXIT_ENV );
}

$GLOBALS['sma_p82_dokan_mode'] = $requested_mode;
require_once $plugin_root . '/tests/unit/support/p82-dokan-stubs.php';

sma_commercial_reset();

/* WP users 5,6,7,9 exist; vendor user 8 deliberately does NOT (deleted
 * vendor account with a stale store record). */
sma_commercial_seed_user( 5, [] );
sma_commercial_seed_user( 6, [] );
sma_commercial_seed_user( 7, [] );
sma_commercial_seed_user( 9, [] );

$adapter = new DokanProviderAdapter();

$checks = 0;

/**
 * @param string $label
 * @return void
 */
$check = static function ( $label ) use ( &$checks ) {
	$checks++;
	echo "  [ok] {$label}\n";
};

try {
	sma_p82_dokan_assert( 'dokan' === $adapter->id(), 'adapter id must be dokan' );
	$check( 'id()' );

	$capabilities = $adapter->capabilities();

	switch ( $requested_mode ) {
		case 'none':
			sma_p82_dokan_assert( false === $adapter->isAvailable(), 'absent Dokan must not be available' );
			sma_p82_dokan_assert( false === $adapter->isOperational(), 'absent Dokan must not be operational' );
			sma_p82_dokan_assert( 0 === $adapter->vendorIdForUser( 100 ), 'absent Dokan must not resolve a vendor' );
			sma_p82_dokan_assert( false === $adapter->vendorExists( 7 ), 'absent Dokan must not validate a vendor' );
			sma_p82_dokan_assert( '' === $adapter->vendorLabel( 7 ), 'absent Dokan must not expose a label' );
			sma_p82_dokan_assert(
				false === $capabilities['available'] && false === $capabilities['operational']
				&& false === $capabilities['vendor_lookup'] && false === $capabilities['store_lookup'],
				'absent Dokan capabilities must all be false: ' . json_encode( $capabilities )
			);
			$check( 'absent Dokan fails closed on every entry point' );
			break;

		case 'constant_only':
			sma_p82_dokan_assert( true === $adapter->isAvailable(), 'version constant counts as presence' );
			sma_p82_dokan_assert( false === $adapter->isOperational(), 'presence must never imply validation' );
			sma_p82_dokan_assert( 0 === $adapter->vendorIdForUser( 100 ), 'non-operational adapter must not resolve' );
			sma_p82_dokan_assert( false === $adapter->vendorExists( 7 ), 'non-operational adapter must not validate' );
			sma_p82_dokan_assert( '' === $adapter->vendorLabel( 7 ), 'no store helper means no label' );
			sma_p82_dokan_assert(
				true === $capabilities['available'] && false === $capabilities['operational'],
				'constant-only capabilities mismatch: ' . json_encode( $capabilities )
			);
			$check( 'version constant is presence, never validation' );
			break;

		case 'store_only':
			sma_p82_dokan_assert( true === $adapter->isAvailable(), 'store helper counts as presence' );
			sma_p82_dokan_assert( false === $adapter->isOperational(), 'one helper is not enough' );
			sma_p82_dokan_assert( 0 === $adapter->vendorIdForUser( 100 ), 'partial adapter must not resolve' );
			sma_p82_dokan_assert( false === $adapter->vendorExists( 7 ), 'partial adapter must not validate' );
			sma_p82_dokan_assert(
				true === $capabilities['store_lookup'] && false === $capabilities['vendor_lookup'],
				'store-only capabilities mismatch: ' . json_encode( $capabilities )
			);
			$check( 'store helper alone is not operational' );
			break;

		case 'lookup_only':
			sma_p82_dokan_assert( true === $adapter->isAvailable(), 'lookup helper counts as presence' );
			sma_p82_dokan_assert( false === $adapter->isOperational(), 'one helper is not enough' );
			sma_p82_dokan_assert( 0 === $adapter->vendorIdForUser( 100 ), 'partial adapter must not resolve' );
			sma_p82_dokan_assert( false === $adapter->vendorExists( 7 ), 'partial adapter must not validate' );
			sma_p82_dokan_assert( '' === $adapter->vendorLabel( 7 ), 'missing store helper means no label' );
			sma_p82_dokan_assert(
				true === $capabilities['vendor_lookup'] && false === $capabilities['store_lookup'],
				'lookup-only capabilities mismatch: ' . json_encode( $capabilities )
			);
			$check( 'lookup helper alone is not operational' );
			break;

		case 'operational':
			sma_p82_dokan_assert( true === $adapter->isAvailable(), 'operational adapter must be available' );
			sma_p82_dokan_assert( true === $adapter->isOperational(), 'both helpers make the adapter operational' );
			sma_p82_dokan_assert(
				true === $capabilities['available'] && true === $capabilities['operational']
				&& true === $capabilities['vendor_lookup'] && true === $capabilities['store_lookup'],
				'operational capabilities mismatch: ' . json_encode( $capabilities )
			);
			$check( 'both helpers make the adapter operational' );

			// Vendor lookup shapes: object get_id(), numeric string, unknown user.
			sma_p82_dokan_assert( 7 === $adapter->vendorIdForUser( 100 ), 'object get_id() lookup must resolve 7' );
			sma_p82_dokan_assert( 6 === $adapter->vendorIdForUser( 103 ), 'numeric lookup must be cast' );
			sma_p82_dokan_assert( 0 === $adapter->vendorIdForUser( 101 ), 'zero vendor id must be rejected' );
			sma_p82_dokan_assert( 0 === $adapter->vendorIdForUser( 0 ), 'guest id must be rejected' );
			sma_p82_dokan_assert( 0 === $adapter->vendorIdForUser( -4 ), 'negative id must be rejected' );
			$check( 'vendor lookup shapes (object / numeric / invalid)' );

			// Validation requires an existing WP user AND a non-empty store.
			sma_p82_dokan_assert( true === $adapter->vendorExists( 7 ), 'existing vendor must validate' );
			sma_p82_dokan_assert( true === $adapter->vendorExists( 6 ), 'numeric-path vendor must validate' );
			sma_p82_dokan_assert( false === $adapter->vendorExists( 8 ), 'deleted vendor user must fail closed' );
			sma_p82_dokan_assert( false === $adapter->vendorExists( 9 ), 'empty store payload must fail closed' );
			sma_p82_dokan_assert( false === $adapter->vendorExists( 5 ), 'non-array store payload must fail closed' );
			sma_p82_dokan_assert( false === $adapter->vendorExists( 0 ), 'zero vendor id must fail closed' );
			sma_p82_dokan_assert( 0 === $adapter->vendorIdForUser( 102 ), 'deleted vendor user must not resolve' );
			sma_p82_dokan_assert( 0 === $adapter->vendorIdForUser( 104 ), 'empty store vendor must not resolve' );
			sma_p82_dokan_assert( 0 === $adapter->vendorIdForUser( 105 ), 'non-array store vendor must not resolve' );
			$check( 'vendor validation requires a live user and a real store' );

			sma_p82_dokan_assert( 'Store Seven' === $adapter->vendorLabel( 7 ), 'store name must be the label' );
			sma_p82_dokan_assert( '' === $adapter->vendorLabel( 9 ), 'empty store must yield an empty label' );
			// A stale store record may still carry a name, so the label is
			// display-only: PrincipalResolver reads it ONLY after
			// vendorExists() validated the same vendor id.
			sma_p82_dokan_assert( 'Deleted Store' === $adapter->vendorLabel( 8 ), 'stale store record keeps its display name' );
			sma_p82_dokan_assert( '' === $adapter->vendorLabel( 12 ), 'absent store record must yield an empty label' );
			$check( 'vendor label comes from the store payload only' );

			// End-to-end: REAL adapter + REAL PrincipalResolver.
			sma_commercial_seed_role( 'representative', [ 'synergyAgent' => true ] );
			sma_commercial_seed_user( 20, [ 'representative' ] );
			sma_commercial_seed_user( 21, [ 'representative' ] );
			sma_commercial_seed_user( 22, [ 'representative' ] );
			sma_commercial_seed_user( 30, [ 'seller' ] );

			$gateway = new CommercialGateway();
			$valid   = $gateway->insertAgreement( [
				'category'    => AgreementVocabulary::CATEGORY_REPRESENTATIVES,
				'vendor'      => 7,
				'party'       => 20,
				'sponsor'     => 0,
				'sponsorType' => '',
				'status'      => AgreementVocabulary::STATUS_ACTIVE,
				'terms'       => [],
				'validFrom'   => null,
				'validTo'     => null,
				'createdAt'   => 0,
				'history'     => [],
			] );
			$stale   = $gateway->insertAgreement( [
				'category'    => AgreementVocabulary::CATEGORY_REPRESENTATIVES,
				'vendor'      => 8,
				'party'       => 22,
				'sponsor'     => 0,
				'sponsorType' => '',
				'status'      => AgreementVocabulary::STATUS_ACTIVE,
				'terms'       => [],
				'validFrom'   => null,
				'validTo'     => null,
				'createdAt'   => 0,
				'history'     => [],
			] );
			sma_p82_dokan_assert( is_int( $valid ) && is_int( $stale ), 'agreement seeding failed' );

			$identities = new PortalIdentityResolver( $gateway );
			$principals = new InMemoryPrincipalRepository();
			$resolver   = new PrincipalResolver(
				$gateway,
				$adapter,
				null,
				$principals,
				new PrincipalLifecycleService( $principals, $adapter )
			);

			$allowed = $resolver->resolve( $identities->resolve( 20 ), 20 );
			sma_p82_dokan_assert( ! empty( $allowed['ok'] ), 'valid agreement must resolve: ' . $allowed['reason'] );
			sma_p82_dokan_assert(
				$allowed['principal'] instanceof \SMA\Portal\PrincipalRef
				&& 'provider:dokan:7' === $allowed['principal']->key(),
				'valid agreement must resolve to provider:dokan:7'
			);
			sma_p82_dokan_assert( 'Store Seven' === $allowed['principal']->label(), 'validated label must be exposed' );
			$wire = $allowed['principal']->toArray();
			sma_p82_dokan_assert(
				! array_key_exists( 'provider_vendor_id', $wire ) && ! array_key_exists( 'providerVendorId', $wire ),
				'provider vendor id must stay off the wire contract'
			);
			$check( 'real adapter resolves a validated vendor PrincipalRef' );

			$none = $resolver->resolve( $identities->resolve( 21 ), 21 );
			sma_p82_dokan_assert(
				empty( $none['ok'] ) && PrincipalResolver::REASON_NO_PRINCIPAL === $none['reason'],
				'representative without an agreement must deny with no_principal, got ' . $none['reason']
			);
			$check( 'no agreement denies with no_principal' );

			$invalid = $resolver->resolve( $identities->resolve( 22 ), 22 );
			sma_p82_dokan_assert(
				empty( $invalid['ok'] ) && PrincipalResolver::REASON_INVALID_VENDOR === $invalid['reason'],
				'stale vendor must deny with invalid_vendor, got ' . $invalid['reason']
			);
			$check( 'stale/deleted vendor denies with invalid_vendor' );

			$seller = $identities->resolve( 30 );
			sma_p82_dokan_assert( null === $seller, 'seller role is never a portal identity (provider presence is not identity)' );
			$check( 'Dokan seller is not a portal identity' );
			break;
	}

	echo "[PASS] {$requested_mode} ({$checks} checks)\n";
	exit( SMA_P82_DOKAN_EXIT_OK );
} catch ( \Throwable $error ) {
	echo '[FAIL] ' . $error->getMessage() . "\n";
	exit( SMA_P82_DOKAN_EXIT_FAILURE );
}
