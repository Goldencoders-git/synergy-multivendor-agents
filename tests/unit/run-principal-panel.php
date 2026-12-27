<?php
/**
 * Framework-free runner for the Principal / Business Manager panel
 * (gap-closure mission).
 *
 * Exercises the REAL production classes without WordPress, database or
 * network:
 *   - SMA\Core\Principal\PrincipalManagerService (durable binding rules);
 *   - SMA\Core\Principal\PrincipalEscalationService (durable requests);
 *   - SMA\Portal\PortalIdentityResolver (principal identity from binding only);
 *   - SMA\Portal\PrincipalResolver (manager resolution, fail-closed);
 *   - SMA\Portal\PortalRestController (principal context);
 *   - SMA\Portal\PrincipalPortalController (routes, authorization, payloads);
 *   - SMA\Portal\PrincipalPortalService (scope isolation);
 *   - SMA\Help\HelpCenter (principal guide and flag filtering).
 *
 * Usage:
 *   php tests/unit/run-principal-panel.php
 *
 * @package SMA\Tests\Unit
 */

namespace SMA\Tests\Unit;

use SMA\Commercial\Shared\AgreementVocabulary;
use SMA\Commercial\Shared\CommercialGateway;
use SMA\Core\Principal\Principal;
use SMA\Core\Principal\PrincipalEscalationService;
use SMA\Core\Principal\PrincipalLifecycleService;
use SMA\Core\Principal\PrincipalManagerService;
use SMA\Help\HelpCenter;
use SMA\Portal\PortalIdentityResolver;
use SMA\Portal\PortalRestController;
use SMA\Portal\PrincipalPortalController;
use SMA\Portal\PrincipalPortalService;
use SMA\Portal\PrincipalRef;
use SMA\Portal\PrincipalResolver;
use SMA\Portal\ProviderAdapterInterface;
use SMA\Tests\Support\InMemoryPrincipalRepository;
use WP_Error;

if ( PHP_SAPI !== 'cli' ) {
	fwrite( STDERR, "CLI only.\n" );
	exit( 2 );
}

$plugin_root = dirname( __DIR__, 2 );

require_once $plugin_root . '/tests/unit/support/commercial-wp-stubs.php';
require_once $plugin_root . '/tests/unit/support/p82-portal-stubs.php';

if ( file_exists( $plugin_root . '/vendor/autoload.php' ) ) {
	require_once $plugin_root . '/vendor/autoload.php';
}
require_once $plugin_root . '/tests/unit/support/InMemoryPrincipalRepository.php';

if ( ! defined( 'SYNERGY_REPRESENTATIVE_PATH' ) ) {
	define( 'SYNERGY_REPRESENTATIVE_PATH', $plugin_root . '/src' );
}
if ( ! defined( 'SYNERGY_REPRESENTATIVE_URL' ) ) {
	define( 'SYNERGY_REPRESENTATIVE_URL', 'http://wp.test/wp-content/plugins/synergy-multivendor-agen/src' );
}
if ( ! class_exists( PPFakeAdapter::class ) ) {
	/**
	 * Provider adapter double (single/multivendor seam).
	 */
	final class PPFakeAdapter implements ProviderAdapterInterface {
		/** @var bool */
		public $available = true;
		/** @var bool */
		public $operational = true;
		/** @var array<int, bool> */
		public $vendors = [];
		/** @return string */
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
		/** @param int $userId @return int */
		public function vendorIdForUser( $userId ) {
			unset( $userId );
			return 0;
		}
		/** @param int $vendorId @return bool */
		public function vendorExists( $vendorId ) {
			return isset( $this->vendors[ (int) $vendorId ] );
		}
		/** @param int $vendorId @return string */
		public function vendorLabel( $vendorId ) {
			return isset( $this->vendors[ (int) $vendorId ] ) ? 'Store ' . (int) $vendorId : '';
		}
		/** @return array<string, bool> */
		public function capabilities() {
			return [ 'available' => $this->available, 'operational' => $this->operational ];
		}
	}
}

class PrincipalPanelTests {

	/**
	 * Deterministic world. Users:
	 *   1  administrator (manage_options)
	 *   20 representative (vendor 10)
	 *   21 representative (vendor 11)
	 *   30 marketer parent 20 (vendor 10)
	 *   33 marketer parent 21 (vendor 11)
	 *   40 plain customer
	 *   60 customer account for order attribution
	 *   61 customer of vendor 11
	 *   70 manager candidate (bound to provider:dokan:10)
	 *   71 second manager candidate
	 *   72 admin-target candidate (administrator)
	 *
	 * @return array<string, int>
	 */
	private function world() {
		sma_commercial_reset();
		sma_p82_reset();
		update_option( PrincipalManagerService::OPTION, [] );
		update_option( PrincipalEscalationService::OPTION, [] );

		sma_commercial_seed_role( 'administrator', [ 'manage_options' => true ] );
		sma_commercial_seed_role( 'representative', [ 'synergyAgent' => true ] );
		sma_commercial_seed_role( 'customer', [] );

		sma_commercial_seed_user( 1, [ 'administrator' ] );
		sma_commercial_seed_user( 20, [ 'representative' ] );
		sma_commercial_seed_user( 21, [ 'representative' ] );
		sma_commercial_seed_user( 30, [] );
		sma_commercial_seed_user( 33, [] );
		sma_commercial_seed_user( 40, [ 'customer' ] );
		sma_commercial_seed_user( 60, [ 'customer' ] );
		sma_commercial_seed_user( 61, [ 'customer' ] );
		sma_commercial_seed_user( 70, [] );
		sma_commercial_seed_user( 71, [] );
		sma_commercial_seed_user( 72, [ 'administrator' ] );

		update_user_meta( 60, 'billing_first_name', 'Customer' );
		update_user_meta( 60, 'billing_last_name', 'Ten' );
		update_user_meta( 60, 'billing_email', 'ten@example.test' );
		update_user_meta( 61, 'billing_email', 'eleven@example.test' );

		update_user_meta( 30, CommercialGateway::META_MARKETER, [ 'status' => AgreementVocabulary::ENROLLMENT_ACTIVE, 'parent' => 20 ] );
		update_user_meta( 33, CommercialGateway::META_MARKETER, [ 'status' => AgreementVocabulary::ENROLLMENT_ACTIVE, 'parent' => 21 ] );

		$gateway = new CommercialGateway();
		$ids     = [];
		$ids['a_rep20_v10'] = $this->agreement( $gateway, AgreementVocabulary::CATEGORY_REPRESENTATIVES, 10, 20, AgreementVocabulary::STATUS_ACTIVE );
		$ids['a_rep21_v11'] = $this->agreement( $gateway, AgreementVocabulary::CATEGORY_REPRESENTATIVES, 11, 21, AgreementVocabulary::STATUS_ACTIVE );
		$ids['a_mk30_v10']  = $this->agreement( $gateway, AgreementVocabulary::CATEGORY_MARKETERS, 10, 30, AgreementVocabulary::STATUS_ACTIVE );
		$ids['a_aff40_v11'] = $this->agreement( $gateway, AgreementVocabulary::CATEGORY_AFFILIATES, 11, 40, AgreementVocabulary::STATUS_ACTIVE );
		$ids['a_aff60_v10'] = $this->agreement( $gateway, AgreementVocabulary::CATEGORY_AFFILIATES, 10, 60, AgreementVocabulary::STATUS_ACTIVE );

		$gateway->insertAttribution( [
			'order' => 5001, 'product' => 100, 'vendor' => 10, 'kind' => 'marketer', 'party' => 30,
			'agreement' => 0, 'assignment' => 0, 'sponsorRep' => 0, 'sponsorType' => '',
			'status' => 'attributed', 'fingerprint' => 'fp-1', 'history' => [],
		] );
		$gateway->insertAttribution( [
			'order' => 5003, 'product' => 100, 'vendor' => 11, 'kind' => 'marketer', 'party' => 33,
			'agreement' => 0, 'assignment' => 0, 'sponsorRep' => 0, 'sponsorType' => '',
			'status' => 'attributed', 'fingerprint' => 'fp-2', 'history' => [],
		] );
		sma_commercial_seed_order( 5001, 'completed', [ [ 100, 1, 100.0 ] ], 60 );
		sma_commercial_seed_order( 5003, 'processing', [ [ 100, 1, 50.0 ] ], 61 );

		$gateway->insertCommission( [
			'order' => 5001, 'product' => 100, 'attribution' => 1, 'party' => 30, 'level' => 1,
			'agreement' => 0, 'mode' => 'online', 'type' => 'marketer', 'amount' => 12.5,
			'payer' => 'vendor', 'payerVendor' => 10, 'payerRep' => 0, 'funding' => 'vendor',
			'pool' => 0.0, 'status' => 'calculated', 'basis' => [ 'line_total' => 100.0 ], 'history' => [],
		] );
		$gateway->insertCommission( [
			'order' => 5003, 'product' => 100, 'attribution' => 2, 'party' => 33, 'level' => 1,
			'agreement' => 0, 'mode' => 'online', 'type' => 'marketer', 'amount' => 7.5,
			'payer' => 'vendor', 'payerVendor' => 11, 'payerRep' => 0, 'funding' => 'vendor',
			'pool' => 0.0, 'status' => 'registered', 'basis' => [ 'line_total' => 50.0 ], 'history' => [],
		] );

		return $ids;
	}

	/**
	 * @return InMemoryPrincipalRepository
	 */
	private function repository() {
		$repository = new InMemoryPrincipalRepository();
		$repository->seed( [
			'principal_key'  => 'single_vendor:site:1',
			'principal_type' => Principal::TYPE_SINGLE_VENDOR,
			'status'         => Principal::STATUS_ACTIVE,
			'label'          => 'Synergy Test Store',
			'site_id'        => 1,
			'provider_state' => Principal::PROVIDER_STATE_NOT_APPLICABLE,
		] );
		$repository->seed( [
			'principal_key'      => 'provider:dokan:10',
			'principal_type'     => Principal::TYPE_PROVIDER_VENDOR,
			'status'             => Principal::STATUS_ACTIVE,
			'label'              => 'Store 10',
			'site_id'            => 1,
			'provider'           => 'dokan',
			'provider_vendor_id' => 10,
			'provider_state'     => Principal::PROVIDER_STATE_VALID,
		] );
		$repository->seed( [
			'principal_key'      => 'provider:dokan:11',
			'principal_type'     => Principal::TYPE_PROVIDER_VENDOR,
			'status'             => Principal::STATUS_ACTIVE,
			'label'              => 'Store 11',
			'site_id'            => 1,
			'provider'           => 'dokan',
			'provider_vendor_id' => 11,
			'provider_state'     => Principal::PROVIDER_STATE_VALID,
		] );

		return $repository;
	}

	/**
	 * @return PPFakeAdapter
	 */
	private function adapter() {
		$adapter          = new PPFakeAdapter();
		$adapter->vendors = [ 10 => true, 11 => true ];
		return $adapter;
	}

	/**
	 * @param CommercialGateway $gateway
	 * @param string            $category
	 * @param int               $vendor
	 * @param int               $party
	 * @param string            $status
	 * @return int
	 */
	private function agreement( CommercialGateway $gateway, $category, $vendor, $party, $status ) {
		$id = $gateway->insertAgreement( [
			'category'    => $category,
			'vendor'      => $vendor,
			'party'       => $party,
			'sponsor'     => 0,
			'sponsorType' => '',
			'status'      => $status,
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
	 * @param mixed $result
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
	 * @param mixed $result
	 * @param int   $status
	 * @param string $label
	 * @return WP_Error
	 */
	private function expectError( $result, $status, $label ) {
		if ( ! $result instanceof WP_Error ) {
			throw new \Exception( $label . ': expected WP_Error, got response' );
		}
		$data = $result->get_error_data( $result->get_error_code() );
		$got  = is_array( $data ) && isset( $data['status'] ) ? (int) $data['status'] : 0;
		if ( $got !== (int) $status ) {
			throw new \Exception( $label . ': expected status ' . $status . ', got ' . $got );
		}
		return $result;
	}

	/* ------------------------------------------------------------------ */

	public function testManagerBindingLifecycle() {
		$this->world();
		$repository = $this->repository();
		$service    = new PrincipalManagerService( $repository );

		$assign = $service->assign( 'provider:dokan:10', 70, 1, 'business manager appointment' );
		if ( empty( $assign['ok'] ) ) {
			throw new \Exception( 'binding must succeed for a non-admin user: ' . $assign['reason'] );
		}
		if ( $service->principalKeysForUser( 70 ) !== [ 'provider:dokan:10' ] ) {
			throw new \Exception( 'bound user must resolve to its principal key' );
		}

		$duplicate = $service->assign( 'provider:dokan:10', 70, 1, '' );
		if ( ! empty( $duplicate['ok'] ) || PrincipalManagerService::REASON_ALREADY_BOUND !== $duplicate['reason'] ) {
			throw new \Exception( 'duplicate binding must be refused' );
		}

		$admin = $service->assign( 'provider:dokan:10', 72, 1, '' );
		if ( ! empty( $admin['ok'] ) || PrincipalManagerService::REASON_MANAGER_IS_ADMIN !== $admin['reason'] ) {
			throw new \Exception( 'administrator accounts must not receive a manager binding' );
		}

		$missing = $service->assign( 'provider:dokan:999', 71, 1, '' );
		if ( ! empty( $missing['ok'] ) || PrincipalManagerService::REASON_NO_PRINCIPAL !== $missing['reason'] ) {
			throw new \Exception( 'unknown principal must be refused' );
		}

		$rows = $service->managersFor( 'provider:dokan:10' );
		if ( count( $rows ) !== 1 || (int) $rows[0]['user_id'] !== 70 ) {
			throw new \Exception( 'managersFor must list the active manager' );
		}

		$revoke = $service->revoke( 'provider:dokan:10', 70, 1, 'end of role' );
		if ( empty( $revoke['ok'] ) || $service->principalKeysForUser( 70 ) !== [] ) {
			throw new \Exception( 'revocation must remove the active binding immediately' );
		}
		$again = $service->revoke( 'provider:dokan:10', 70, 1, '' );
		if ( ! empty( $again['ok'] ) || PrincipalManagerService::REASON_NOT_BOUND !== $again['reason'] ) {
			throw new \Exception( 'revoking an inactive binding must be refused' );
		}

		$actions = array_map( static function ( $row ) {
			return $row['action'];
		}, $repository->auditLog() );
		if ( ! in_array( 'manager.assigned', $actions, true ) || ! in_array( 'manager.revoked', $actions, true ) ) {
			throw new \Exception( 'binding changes must be audited' );
		}
	}

	public function testIdentityResolutionRequiresStoredBinding() {
		$this->world();
		$repository = $this->repository();
		$managers   = new PrincipalManagerService( $repository );
		$identity   = new PortalIdentityResolver( new CommercialGateway(), $managers );

		// No binding: plain customer stays non-portal.
		if ( null !== $identity->resolve( 40 ) ) {
			throw new \Exception( 'unbound customer must not resolve' );
		}
		// Administrator never resolves even if a stale option exists.
		update_option( PrincipalManagerService::OPTION, [ 'provider:dokan:10' => [ 1 => [ 'status' => 'active' ] ] ] );
		if ( null !== $identity->resolve( 1 ) ) {
			throw new \Exception( 'administrator must never resolve as portal identity' );
		}

		update_option( PrincipalManagerService::OPTION, [] );
		$service = new PrincipalManagerService( $repository );
		$service->assign( 'provider:dokan:10', 70, 1, '' );
		$resolved = $identity->resolve( 70 );
		if ( ! is_array( $resolved ) || PortalIdentityResolver::ROLE_PRINCIPAL !== $resolved['role'] ) {
			throw new \Exception( 'bound user must resolve as principal' );
		}
		if ( ! isset( $resolved['profile']['principal_keys'][0] ) || 'provider:dokan:10' !== $resolved['profile']['principal_keys'][0] ) {
			throw new \Exception( 'identity must carry the stored principal key' );
		}
		// Existing roles still resolve.
		$rep = $identity->resolve( 20 );
		if ( ! is_array( $rep ) || PortalIdentityResolver::ROLE_REPRESENTATIVE !== $rep['role'] ) {
			throw new \Exception( 'representative resolution must stay intact' );
		}
	}

	public function testResolverFailsClosedForAmbiguityAndInvalidProvider() {
		$this->world();
		$repository = $this->repository();
		$adapter    = $this->adapter();
		$managers   = new PrincipalManagerService( $repository );
		$identity   = new PortalIdentityResolver( new CommercialGateway(), $managers );
		$resolver   = new PrincipalResolver(
			new CommercialGateway(),
			$adapter,
			null,
			$repository,
			new PrincipalLifecycleService( $repository, $adapter )
		);

		$managers->assign( 'provider:dokan:10', 70, 1, '' );
		$result = $resolver->resolve( $identity->resolve( 70 ), 70 );
		if ( empty( $result['ok'] ) || 'provider:dokan:10' !== $result['principal']->key() ) {
			throw new \Exception( 'valid provider principal must resolve for its manager: ' . ( $result['reason'] ?? '' ) );
		}

		// Two bindings: ambiguous, deny.
		$managers->assign( 'provider:dokan:11', 70, 1, '' );
		$ambiguous = $resolver->resolve( $identity->resolve( 70 ), 70 );
		if ( ! empty( $ambiguous['ok'] ) || PrincipalResolver::REASON_AMBIGUOUS_PRINCIPAL !== $ambiguous['reason'] ) {
			throw new \Exception( 'two bindings must fail closed as ambiguous' );
		}
		$managers->revoke( 'provider:dokan:11', 70, 1, '' );

		// Adapter reports the vendor no longer exists: deny.
		$adapter->vendors = [ 11 => true ];
		$invalid = $resolver->resolve( $identity->resolve( 70 ), 70 );
		if ( ! empty( $invalid['ok'] ) || PrincipalResolver::REASON_INVALID_VENDOR !== $invalid['reason'] ) {
			throw new \Exception( 'invalid provider vendor must deny the manager' );
		}

		// No binding: cannot resolve.
		$none = $resolver->resolve( [ 'role' => 'principal', 'userId' => 71, 'profile' => [] ], 71 );
		if ( ! empty( $none['ok'] ) || PrincipalResolver::REASON_NO_PRINCIPAL !== $none['reason'] ) {
			throw new \Exception( 'a principal identity without a stored key must deny' );
		}
	}

	public function testContextAndControllerRoutes() {
		$this->world();
		$repository = $this->repository();
		$adapter    = $this->adapter();
		( new PrincipalManagerService( $repository ) )->assign( 'provider:dokan:10', 70, 1, '' );

		$GLOBALS['sma_com_current_user'] = 70;
		$controller = new PortalRestController(
			new CommercialGateway(),
			null,
			$adapter,
			$repository,
			new PrincipalLifecycleService( $repository, $adapter )
		);
		$context = $this->data( $controller->context( new \WP_REST_Request() ), 'principal context' );
		if ( 'principal' !== $context['role'] || 'provider:dokan:10' !== $context['principal']['key'] ) {
			throw new \Exception( 'context must expose the resolved manager principal' );
		}
		foreach ( [ 'dashboard', 'subordinates', 'agreements', 'customers', 'commissions', 'escalations', 'help' ] as $section ) {
			if ( ! in_array( $section, $context['sections'], true ) ) {
				throw new \Exception( 'missing principal section ' . $section );
			}
		}
		if ( array_key_exists( 'legacy', $context['sections'] ) || ! empty( $context['legacy_links'] ) ) {
			throw new \Exception( 'principal must not receive legacy representative links' );
		}

		$panel = new PrincipalPortalController( new CommercialGateway(), $repository, $adapter );
		$panel->register_routes();
		$principal_routes = [];
		foreach ( $GLOBALS['sma_com_routes'] as $route ) {
			if ( 0 === strpos( (string) $route['route'], '/portal/principal/' ) ) {
				$principal_routes[] = (string) $route['route'];
			}
		}
		foreach ( [ '/portal/principal/overview', '/portal/principal/subordinates', '/portal/principal/agreements', '/portal/principal/customers', '/portal/principal/commissions', '/portal/principal/escalations' ] as $path ) {
			if ( ! in_array( $path, $principal_routes, true ) ) {
				throw new \Exception( 'missing principal route ' . $path );
			}
		}

		$overview = $this->data( $panel->overview(), 'principal overview' );
		if ( 'Store 10' !== $overview['principal']['label'] || (int) $overview['counts']['representatives_total'] !== 1 ) {
			throw new \Exception( 'overview must report the resolved principal scope: ' . wp_json_encode( $overview ) );
		}

		$subordinates = $this->data( $panel->subordinates(), 'principal subordinates' )['items'];
		$ids = array_map( static function ( $row ) {
			return (int) $row['id'] . ':' . $row['role'];
		}, $subordinates );
		if ( in_array( '21:representative', $ids, true ) || in_array( '33:marketer', $ids, true ) ) {
			throw new \Exception( 'another business subordinate leaked into the scope' );
		}
		if ( ! in_array( '20:representative', $ids, true ) || ! in_array( '30:marketer', $ids, true ) ) {
			throw new \Exception( 'in-scope subordinates missing: ' . implode( ',', $ids ) );
		}

		// Denials: representative and customer cannot call the principal panel.
		$GLOBALS['sma_com_current_user'] = 20;
		$this->expectError( $panel->overview(), 403, 'representative at principal route' );
		$GLOBALS['sma_com_current_user'] = 40;
		$this->expectError( $panel->overview(), 403, 'customer at principal route' );
		$GLOBALS['sma_com_current_user'] = 0;
		$this->expectError( $panel->overview(), 401, 'guest at principal route' );
	}

	public function testServiceScopeIsolation() {
		$this->world();
		$service = new PrincipalPortalService( new CommercialGateway() );

		$p10 = PrincipalRef::multivendor( 'dokan', 10, 'Store 10' );
		$agreements = $service->agreements( $p10 );
		$categories = array_map( static function ( $row ) {
			return $row['party'] . ':' . $row['category'];
		}, $agreements );
		if ( in_array( '40:affiliates', $categories, true ) || in_array( '21:representatives', $categories, true ) ) {
			throw new \Exception( 'agreement of another business leaked: ' . implode( ',', $categories ) );
		}
		if ( ! in_array( '20:representatives', $categories, true ) || ! in_array( '30:marketers', $categories, true ) ) {
			throw new \Exception( 'in-scope agreements missing: ' . implode( ',', $categories ) );
		}

		$commissions = $service->commissions( $p10 );
		if ( count( $commissions['items'] ) !== 1 || 5001 !== (int) $commissions['items'][0]['order_id'] ) {
			throw new \Exception( 'commission scope mismatch: ' . wp_json_encode( $commissions ) );
		}
		if ( 1 !== (int) $commissions['totals']['count'] || ! isset( $commissions['totals']['by_status']['calculated'] ) ) {
			throw new \Exception( 'commission totals mismatch' );
		}
		if ( 12.5 !== (float) $commissions['totals']['by_status']['calculated']['amount'] ) {
			throw new \Exception( 'commission amount must come from the stored record' );
		}

		$customers = $service->customers( $p10 );
		if ( count( $customers ) !== 1 || 60 !== (int) $customers[0]['customer_id'] ) {
			throw new \Exception( 'customer scope mismatch: ' . wp_json_encode( $customers ) );
		}
		$encoded = (string) wp_json_encode( [ $agreements, $commissions, $customers ] );
		if ( false !== strpos( $encoded, 'must-never-leak' ) || false !== stripos( $encoded, 'user_pass' ) ) {
			throw new \Exception( 'terms or credential fields leaked into the principal payload' );
		}

		// The other business sees its own records only.
		$p11 = PrincipalRef::multivendor( 'dokan', 11, 'Store 11' );
		$orders11 = array_map( static function ( $row ) {
			return (int) $row['order_id'];
		}, $service->commissions( $p11 )['items'] );
		if ( $orders11 !== [ 5003 ] ) {
			throw new \Exception( 'second business must see only its own order records' );
		}
	}

	public function testEscalationLifecycleAndAudit() {
		$this->world();
		$service = new PrincipalEscalationService();

		$bad = $service->submit( 'provider:dokan:10', 70, '', 'message' );
		if ( ! empty( $bad['ok'] ) || PrincipalEscalationService::REASON_INVALID_INPUT !== $bad['reason'] ) {
			throw new \Exception( 'empty subject must be refused' );
		}

		$created = $service->submit( 'provider:dokan:10', 70, 'Add a representative', 'Please enroll representative 21.' );
		if ( empty( $created['ok'] ) || (int) $created['id'] !== 1 ) {
			throw new \Exception( 'valid escalation must be stored' );
		}
		$list = $service->forPrincipal( 'provider:dokan:10' );
		if ( count( $list ) !== 1 || 'open' !== $list[0]['status'] || 70 !== (int) $list[0]['user_id'] ) {
			throw new \Exception( 'escalation list must show the stored open request' );
		}
		if ( count( $service->forPrincipal( 'provider:dokan:11' ) ) !== 0 ) {
			throw new \Exception( 'escalation must not be visible to another principal' );
		}
		$resolved = $service->resolve( 1, 1, 'Handled by office' );
		if ( empty( $resolved['ok'] ) || 'resolved' !== $service->all()[0]['status'] ) {
			throw new \Exception( 'escalation resolve must persist' );
		}
		$missing = $service->resolve( 999, 1, '' );
		if ( ! empty( $missing['ok'] ) || PrincipalEscalationService::REASON_NOT_FOUND !== $missing['reason'] ) {
			throw new \Exception( 'unknown escalation must be refused' );
		}
	}

	public function testPrincipalHelpGuideIsRoleScoped() {
		$guide = HelpCenter::portal_payload( 'principal', [ 'principal_manager' => true ], 'en' );
		if ( ! is_array( $guide ) || 'principal' !== $guide['guide'] ) {
			throw new \Exception( 'principal guide must load' );
		}
		$ids = [];
		foreach ( $guide['chapters'] as $chapter ) {
			foreach ( $chapter['topics'] as $topic ) {
				$ids[] = (string) $topic['id'];
			}
		}
		if ( ! in_array( 'escalation-request', $ids, true ) ) {
			throw new \Exception( 'principal guide must include escalation topic when flagged' );
		}
		$text = strtolower( (string) wp_json_encode( $guide ) );
		if ( false !== strpos( $text, 'manage_options' ) || false !== strpos( $text, 'administrator guide' ) ) {
			throw new \Exception( 'principal guide must not include administrator-only content' );
		}
		$fa = HelpCenter::guide( 'principal', 'fa' );
		if ( ! is_array( $fa ) || count( $fa['chapters'] ) !== count( $guide['chapters'] ) ) {
			throw new \Exception( 'principal guide must keep en/fa chapter parity' );
		}
	}
}

/* ----------------------------------------------------------------- Run -- */

$allPassed = [];
$allFailed = [];
$total     = 0;

echo "SMA Principal panel tests (WP-free)\n";
echo str_repeat( '-', 60 ) . "\n";

$ref = new \ReflectionClass( PrincipalPanelTests::class );
foreach ( $ref->getMethods( \ReflectionMethod::IS_PUBLIC ) as $method ) {
	$name = $method->getName();
	if ( strpos( $name, 'test' ) !== 0 || $method->getDeclaringClass()->getName() !== PrincipalPanelTests::class ) {
		continue;
	}
	$total++;
	$tests = new PrincipalPanelTests();
	try {
		$tests->{$name}();
		$allPassed[] = $name;
		echo "  [PASS] {$name}\n";
	} catch ( \Throwable $e ) {
		$allFailed[] = [ $name, $e ];
		echo "  [FAIL] {$name}: {$e->getMessage()}\n";
	}
}

echo str_repeat( '-', 60 ) . "\n";
printf( "Passed: %d, Failed: %d, Total: %d\n", count( $allPassed ), count( $allFailed ), $total );
exit( count( $allFailed ) > 0 ? 1 : 0 );
