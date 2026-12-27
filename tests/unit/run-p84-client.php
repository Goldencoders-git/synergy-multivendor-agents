<?php
/**
 * Framework-free runner for the Phase 8.4 client portal suite (P8-D2).
 *
 * Exercises the REAL production classes:
 *   - SMA\Portal\ClientIdentityResolver (audience separation),
 *   - SMA\Portal\ClientOrderService (own-buyer projection + factual
 *     attribution status, re-using the accepted 8.1 ownership resolver),
 *   - SMA\Portal\ClientPortalRestController (`/portal/client-orders`),
 *   - SMA\Portal\ClientPortal / ClientPortalAssets (endpoint, menu, mount,
 *     CTA deduplication, scoped assets),
 *   - SMA\RepresentativeDashboard CTA suppression,
 *   - SMA\Commercial\Shared\CommercialGateway (real record reads).
 *
 * Usage:
 *   php tests/unit/run-p84-client.php
 *
 * Exit codes: 0 all passed, 1 one or more failures, 2 non-CLI context.
 *
 * @package SMA\Tests\Unit
 */

namespace SMA\Tests\Unit;

use SMA\Commercial\Attribution\AttributionVocabulary;
use SMA\Commercial\Shared\CommercialGateway;
use SMA\Portal\ClientIdentityResolver;
use SMA\Portal\ClientOrderService;
use SMA\Portal\ClientPortal;
use SMA\Portal\ClientPortalAssets;
use SMA\Portal\ClientPortalRestController;
use WP_Error;

const SMA_P84_EXIT_OK      = 0;
const SMA_P84_EXIT_FAILURE = 1;
const SMA_P84_EXIT_ENV     = 2;

if ( PHP_SAPI !== 'cli' ) {
	fwrite( STDERR, "CLI only.\n" );
	exit( SMA_P84_EXIT_ENV );
}

$plugin_root = dirname( __DIR__, 2 );

require_once $plugin_root . '/tests/unit/support/commercial-wp-stubs.php';
require_once $plugin_root . '/tests/unit/support/p82-portal-stubs.php';
require_once $plugin_root . '/tests/unit/support/p84-client-stubs.php';

if ( ! defined( 'SYNERGY_REPRESENTATIVE_PATH' ) ) {
	define( 'SYNERGY_REPRESENTATIVE_PATH', $plugin_root . '/src' );
}
if ( ! defined( 'SYNERGY_REPRESENTATIVE_URL' ) ) {
	define( 'SYNERGY_REPRESENTATIVE_URL', 'http://wp.test/wp-content/plugins/synergy-multivendor-agents/src' );
}

if ( file_exists( $plugin_root . '/vendor/autoload.php' ) ) {
	require_once $plugin_root . '/vendor/autoload.php';
}

class P84ClientTests {

	/**
	 * Deterministic world. Clients 60/61, marketer 50, admin 1, seller 10,
	 * representative 20.
	 *
	 * @return void
	 */
	private function world() {
		sma_commercial_reset();
		sma_p82_reset();
		sma_p84_reset();

		sma_commercial_seed_role( 'administrator', [ 'manage_options' => true ] );
		sma_commercial_seed_role( 'representative', [ 'synergyAgent' => true ] );
		sma_commercial_seed_role( 'seller', [ 'synergyAgent' => true ] );

		sma_commercial_seed_user( 1, [ 'administrator', 'representative' ] );
		sma_commercial_seed_user( 10, [ 'seller' ] );
		sma_commercial_seed_user( 20, [ 'representative' ] );
		sma_commercial_seed_user( 30, [] );
		sma_commercial_seed_user( 60, [] );
		sma_commercial_seed_user( 61, [] );
		sma_commercial_seed_user( 50, [] );
		sma_commercial_seed_user( 51, [] );

		// Marketer enrollment (any profile is a portal actor, never a
		// client — including a non-active status).
		update_user_meta( 50, CommercialGateway::META_MARKETER, [ 'status' => 'suspended' ] );
		// Affiliate enrollment (any profile — including a suspended one) is
		// also a portal actor, never a client (product audit 2026-12-16).
		update_user_meta( 51, CommercialGateway::META_AFFILIATE, [ 'category' => 'affiliates', 'status' => 'suspended' ] );

		$this->asUser( 0 );
	}

	/**
	 * @param int $userId
	 * @return void
	 */
	private function asUser( $userId ) {
		$GLOBALS['sma_com_current_user'] = (int) $userId;
	}

	/**
	 * @return ClientIdentityResolver
	 */
	private function identities() {
		return new ClientIdentityResolver( new CommercialGateway() );
	}

	/**
	 * @return ClientOrderService
	 */
	private function service() {
		return new ClientOrderService( new CommercialGateway() );
	}

	/**
	 * @param mixed  $result
	 * @param string $label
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

	/* ------------------------------------------------------------------ *
	 * 1. Identity / audience separation                                   *
	 * ------------------------------------------------------------------ */

	public function testIdentityMatrix() {
		$this->world();
		$identities = $this->identities();

		$client = $identities->resolve( 60 );
		if ( ! is_array( $client )
			|| ClientIdentityResolver::ROLE_CLIENT !== $client['role']
			|| 60 !== (int) $client['userId'] ) {
			throw new \Exception( 'an ordinary authenticated customer must resolve as a client' );
		}

		$closed = [
			'guest'            => 0,
			'unknown user'     => 999,
			'administrator'    => 1,
			'legacy seller'    => 10,
			'representative'   => 20,
			'marketer (any)'   => 50,
			'affiliate (any)'  => 51,
		];
		foreach ( $closed as $label => $userId ) {
			if ( null !== $identities->resolve( $userId ) ) {
				throw new \Exception( $label . ' must NOT resolve as a client' );
			}
		}
	}

	public function testIdentityExcludesVendorCapability() {
		$this->world();
		// A customer account that later gains the legacy vendor capability
		// is not a client any more (P8-D7 audience separation).
		sma_commercial_seed_user( 62, [], [ 'synergyAgent' => true ] );
		if ( null !== $this->identities()->resolve( 62 ) ) {
			throw new \Exception( 'a vendor-capability account must not resolve as a client' );
		}
	}

	/* ------------------------------------------------------------------ *
	 * 2. Own-order projection + factual attribution status                *
	 * ------------------------------------------------------------------ */

	public function testOwnOrdersOnly() {
		$this->world();
		sma_p84_seed_order( 1001, 'completed', 60 );
		sma_p84_seed_order( 1002, 'processing', 60 );
		sma_p84_seed_order( 1003, 'completed', 61 );
		sma_p84_seed_order( 1004, 'completed', 0 ); // guest order

		$this->asUser( 60 );
		$rows = $this->service()->orders( [ 'role' => 'client', 'userId' => 60 ] );

		$ids = array_map( static function ( $row ) {
			return (int) $row['order_id'];
		}, $rows );

		if ( [ 1002, 1001 ] !== $ids ) {
			throw new \Exception( 'own orders must be exactly [1002,1001] (desc), got [' . implode( ',', $ids ) . ']' );
		}
	}

	public function testSpoofedIdentityCannotWiden() {
		$this->world();
		sma_p84_seed_order( 1003, 'completed', 61 );

		$this->asUser( 60 );
		$rows = $this->service()->orders( [ 'role' => 'client', 'userId' => 61 ] );
		if ( [] !== $rows ) {
			throw new \Exception( 'a forged identity array must never project another buyer\'s orders' );
		}

		$rows = $this->service()->orders( [ 'role' => 'marketer', 'userId' => 60 ] );
		if ( [] !== $rows ) {
			throw new \Exception( 'a non-client role must never project orders' );
		}
	}

	public function testUnavailableOrderStoreFailsClosed() {
		$this->world();
		sma_p84_seed_order( 1001, 'completed', 60 );
		$GLOBALS['sma_p84']['orders_fail'] = true;

		$this->asUser( 60 );
		$rows = $this->service()->orders( [ 'role' => 'client', 'userId' => 60 ] );
		if ( [] !== $rows ) {
			throw new \Exception( 'an unavailable order store must produce an empty list, never a guess' );
		}
	}

	public function testAttributionStatusFacts() {
		$this->world();
		$gateway = new CommercialGateway();
		$service = new ClientOrderService( $gateway );

		sma_p84_seed_order( 1101, 'completed', 60 ); // attributed
		sma_p84_seed_order( 1102, 'processing', 60 ); // no record
		sma_p84_seed_order( 1103, 'completed', 60 ); // conflict only
		sma_p84_seed_order( 1104, 'completed', 60 ); // two distinct statuses
		sma_p84_seed_order( 1105, 'completed', 60 ); // voided
		sma_p84_seed_order( 1106, 'completed', 60 ); // refund observed
		sma_p84_seed_order( 1107, 'completed', 60 ); // duplicate same status

		sma_p84_seed_attribution( $gateway, 1101, AttributionVocabulary::KIND_AFFILIATE, AttributionVocabulary::ATTR_STATUS_ATTRIBUTED );
		sma_p84_seed_attribution( $gateway, 1103, AttributionVocabulary::KIND_CONFLICT, AttributionVocabulary::ATTR_STATUS_ATTRIBUTED );
		sma_p84_seed_attribution( $gateway, 1104, AttributionVocabulary::KIND_AFFILIATE, AttributionVocabulary::ATTR_STATUS_ATTRIBUTED );
		sma_p84_seed_attribution( $gateway, 1104, AttributionVocabulary::KIND_MARKETER, AttributionVocabulary::ATTR_STATUS_VOIDED, 21 );
		sma_p84_seed_attribution( $gateway, 1105, AttributionVocabulary::KIND_MARKETER, AttributionVocabulary::ATTR_STATUS_VOIDED, 21 );
		sma_p84_seed_attribution( $gateway, 1106, AttributionVocabulary::KIND_AFFILIATE, AttributionVocabulary::ATTR_STATUS_REFUND );
		sma_p84_seed_attribution( $gateway, 1107, AttributionVocabulary::KIND_AFFILIATE, AttributionVocabulary::ATTR_STATUS_ATTRIBUTED );
		sma_p84_seed_attribution( $gateway, 1107, AttributionVocabulary::KIND_MARKETER, AttributionVocabulary::ATTR_STATUS_ATTRIBUTED, 21 );

		$this->asUser( 60 );
		$rows = $service->orders( [ 'role' => 'client', 'userId' => 60 ] );

		$byId = [];
		foreach ( $rows as $row ) {
			$byId[ (int) $row['order_id'] ] = $row['attribution_status'];
		}

		$expected = [
			1101 => AttributionVocabulary::ATTR_STATUS_ATTRIBUTED,
			1102 => null,
			1103 => null,
			1104 => null,
			1105 => AttributionVocabulary::ATTR_STATUS_VOIDED,
			1106 => AttributionVocabulary::ATTR_STATUS_REFUND,
			1107 => AttributionVocabulary::ATTR_STATUS_ATTRIBUTED,
		];
		foreach ( $expected as $orderId => $status ) {
			if ( ! array_key_exists( $orderId, $byId ) ) {
				throw new \Exception( 'order ' . $orderId . ' missing from the projection' );
			}
			if ( $byId[ $orderId ] !== $status ) {
				throw new \Exception(
					'order ' . $orderId . ' attribution must be '
					. var_export( $status, true ) . ', got ' . var_export( $byId[ $orderId ], true )
				);
			}
		}
	}

	/* ------------------------------------------------------------------ *
	 * 3. REST route, gate and payload allow-list                           *
	 * ------------------------------------------------------------------ */

	public function testRouteInventoryAndGate() {
		$this->world();
		$controller = new ClientPortalRestController( $this->identities(), $this->service() );

		$controller->register_routes();
		$routes = array_values( array_filter( $GLOBALS['sma_com_routes'], static function ( $route ) {
			return 'sma-commercial/v1' === $route['ns'] && '/portal/client-orders' === $route['route'];
		} ) );

		if ( 1 !== count( $routes ) ) {
			throw new \Exception( 'exactly one /portal/client-orders route must register' );
		}
		$route = $routes[0];
		if ( \WP_REST_Server::READABLE !== $route['methods'] ) {
			throw new \Exception( 'the client route must be READABLE only' );
		}
		$permission = is_array( $route['permission'] ) ? $route['permission'] : [];
		if ( 'require_customer' !== ( $permission[1] ?? '' ) ) {
			throw new \Exception( 'the client route must sit behind require_customer' );
		}

		$this->asUser( 0 );
		$this->expectError( $controller->require_customer(), 401, 'guest gate' );

		foreach ( [ 1, 10, 20, 50 ] as $userId ) {
			$this->asUser( $userId );
			$this->expectError( $controller->require_customer(), 403, 'non-client gate ' . $userId );
		}

		$this->asUser( 60 );
		if ( true !== $controller->require_customer() ) {
			throw new \Exception( 'a resolved client must pass the gate' );
		}
	}

	public function testPayloadAllowListAndNoRequestScope() {
		$this->world();
		sma_p84_seed_order( 1201, 'completed', 60 );
		sma_p84_seed_order( 1202, 'processing', 61 );

		$controller = new ClientPortalRestController( $this->identities(), $this->service() );

		$this->asUser( 60 );
		// Adversarial request: another customer id must be ignored.
		$request = new \WP_REST_Request( [ 'customer' => 61, 'user' => 61, 'order' => 1202 ] );
		$payload = $this->data( $controller->client_orders( $request ), 'client orders' );

		if ( ! isset( $payload['items'] ) || ! is_array( $payload['items'] ) ) {
			throw new \Exception( 'the payload must carry an items array' );
		}
		if ( 1 !== count( $payload['items'] ) ) {
			throw new \Exception( 'request parameters must never widen the projection' );
		}
		foreach ( $payload['items'] as $row ) {
			$keys = array_keys( $row );
			sort( $keys );
			$expected = [ 'attribution_status', 'order_id', 'order_status' ];
			sort( $expected );
			if ( $keys !== $expected ) {
				throw new \Exception( 'order row keys must be exactly the allow-list, got [' . implode( ',', $keys ) . ']' );
			}
			if ( 1201 !== (int) $row['order_id'] ) {
				throw new \Exception( 'foreign order leaked through the callback' );
			}
			if ( 'completed' !== $row['order_status'] ) {
				throw new \Exception( 'order status must be the factual store value' );
			}
			if ( null !== $row['attribution_status'] ) {
				throw new \Exception( 'a record-less order must report null attribution' );
			}
		}

		$this->asUser( 1 );
		$this->expectError( $controller->client_orders( new \WP_REST_Request() ), 403, 'admin callback' );

		$this->asUser( 0 );
		$this->expectError( $controller->client_orders( new \WP_REST_Request() ), 401, 'guest callback' );
	}

	public function testNoFinancialFieldsInSource() {
		$source = (string) file_get_contents( dirname( __DIR__, 2 ) . '/src/Portal/ClientOrderService.php' );
		foreach ( [ 'get_billing_', 'get_shipping_', 'insertPayment', 'dispatchBatch', 'insertCommission' ] as $needle ) {
			if ( false !== strpos( $source, $needle ) ) {
				throw new \Exception( 'the client projection must not reference ' . $needle );
			}
		}
	}

	/* ------------------------------------------------------------------ *
	 * 4. My Account host: menu, mount, CTA dedup, assets                   *
	 * ------------------------------------------------------------------ */

	public function testMenuAndRenderOnlyForClients() {
		$this->world();
		$portal = new ClientPortal( new CommercialGateway() );

		$items = [ 'dashboard' => 'Dashboard' ];

		$this->asUser( 1 );
		if ( $items !== $portal->place_menu_item( $items ) ) {
			throw new \Exception( 'an administrator must never receive the client menu item' );
		}
		$this->asUser( 0 );
		if ( $items !== $portal->place_menu_item( $items ) ) {
			throw new \Exception( 'a guest must never receive the client menu item' );
		}

		$this->asUser( 60 );
		$withClient = $portal->place_menu_item( $items );
		if ( ! isset( $withClient[ ClientPortal::ENDPOINT ] ) ) {
			throw new \Exception( 'a client must receive the client menu item' );
		}

		ClientPortal::resetCtaRendered();
		$this->asUser( 1 );
		ob_start();
		$portal->render_portal();
		$adminHtml = (string) ob_get_clean();
		if ( '' !== $adminHtml ) {
			throw new \Exception( 'the client mount must never render for an administrator' );
		}

		$this->asUser( 60 );
		ob_start();
		$portal->render_portal();
		$clientHtml = (string) ob_get_clean();
		if ( false === strpos( $clientHtml, ClientPortal::MOUNT_ID ) ) {
			throw new \Exception( 'the client mount node must render for a client' );
		}
		if ( 1 !== (int) $GLOBALS['sma_p84']['template_calls'] ) {
			throw new \Exception( 'the client section must print the representative CTA exactly once' );
		}
		if ( ! ClientPortal::ctaRendered() ) {
			throw new \Exception( 'the CTA dedup flag must be set after the client section prints it' );
		}
	}

	public function testLegacyCtaIsSuppressedAfterClientRender() {
		$this->world();
		$portal = new ClientPortal( new CommercialGateway() );
		$dashboard = new \SMA\RepresentativeDashboard();

		$this->asUser( 60 );

		// Baseline: no client section printed → legacy CTA renders.
		ClientPortal::resetCtaRendered();
		$GLOBALS['sma_p84']['template_calls'] = 0;
		ob_start();
		$dashboard->render_become_a_representative_section();
		ob_end_clean();
		if ( 1 !== (int) $GLOBALS['sma_p84']['template_calls'] ) {
			throw new \Exception( 'the legacy CTA must render when the client section has not' );
		}

		// After the client section printed it → legacy render is silent.
		ClientPortal::resetCtaRendered();
		ob_start();
		$portal->render_portal();
		ob_end_clean();
		$GLOBALS['sma_p84']['template_calls'] = 0;
		ob_start();
		$dashboard->render_become_a_representative_section();
		$suppressed = (string) ob_get_clean();
		if ( '' !== $suppressed || 0 !== (int) $GLOBALS['sma_p84']['template_calls'] ) {
			throw new \Exception( 'the legacy CTA must not render twice on the client view' );
		}
	}

	public function testAssetsAreScopedAndLocalized() {
		$this->world();
		$assets = new ClientPortalAssets( new CommercialGateway() );

		$this->asUser( 60 );
		$GLOBALS['sma_p82']['is_account_page'] = true;
		$GLOBALS['sma_p82']['query_vars']      = [ ClientPortal::ENDPOINT => '1' ];

		$assets->enqueue();
		if ( ! in_array( 'sma-client-app', $GLOBALS['sma_p82']['enqueued_scripts'], true ) ) {
			throw new \Exception( 'the client bundle must enqueue on the client view' );
		}
		if ( ! in_array( 'sma-client-app', $GLOBALS['sma_p82']['enqueued_styles'], true ) ) {
			throw new \Exception( 'the client stylesheet must enqueue on the client view' );
		}
		$localized = $GLOBALS['sma_p82']['localized'][ ClientPortal::LOCALIZED_VAR ] ?? null;
		if ( ! is_array( $localized ) || ClientPortal::ENDPOINT !== ( $localized['endpoint'] ?? '' ) ) {
			throw new \Exception( 'window.smaClientApp must carry the client endpoint' );
		}
		if ( false === strpos( (string) ( $localized['restRoot'] ?? '' ), 'sma-commercial/v1' ) ) {
			throw new \Exception( 'the client config must target the existing REST namespace' );
		}

		// Wrong view, wrong identity and RTL mirror.
		sma_p82_reset();
		$this->asUser( 60 );
		$GLOBALS['sma_p82']['query_vars'] = [ 'synergy-portal' => '1' ];
		$assets->enqueue();
		if ( in_array( 'sma-client-app', $GLOBALS['sma_p82']['enqueued_scripts'], true ) ) {
			throw new \Exception( 'the client bundle must not enqueue on the Representative portal view' );
		}

		sma_p82_reset();
		$this->asUser( 1 );
		$GLOBALS['sma_p82']['query_vars'] = [ ClientPortal::ENDPOINT => '1' ];
		$assets->enqueue();
		if ( in_array( 'sma-client-app', $GLOBALS['sma_p82']['enqueued_scripts'], true ) ) {
			throw new \Exception( 'the client bundle must not enqueue for an administrator' );
		}

		sma_p82_reset();
		$this->asUser( 60 );
		$GLOBALS['sma_p82']['query_vars'] = [ ClientPortal::ENDPOINT => '1' ];
		$GLOBALS['sma_p82']['is_rtl']     = true;
		$assets->enqueue();
		if ( ! in_array( 'sma-client-app-rtl', $GLOBALS['sma_p82']['enqueued_styles'], true ) ) {
			throw new \Exception( 'the RTL mirror must enqueue on an RTL site' );
		}
	}
}

/* ----------------------------------------------------------------- Run -- */

$allPassed = [];
$allFailed = [];
$total     = 0;

echo "SMA Phase 8.4 client portal tests (WP-free)\n";
echo str_repeat( '-', 64 ) . "\n";

$ref = new \ReflectionClass( P84ClientTests::class );
foreach ( $ref->getMethods( \ReflectionMethod::IS_PUBLIC ) as $method ) {
	$name = $method->getName();
	if ( strpos( $name, 'test' ) !== 0 || $method->getDeclaringClass()->getName() !== P84ClientTests::class ) {
		continue;
	}
	$total++;
	$tests = new P84ClientTests();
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
	exit( SMA_P84_EXIT_FAILURE );
}

exit( SMA_P84_EXIT_OK );
