<?php
/**
 * Framework-free Phase 9 portal/vendor notification surface suite.
 *
 * This replaces the Phase 8.5 display-only runner. The EXISTING
 * `GET /portal/notifications` route is now backed by the durable read model;
 * this suite exercises the REAL controllers against an in-memory durable
 * store and in-memory Principal repository:
 *
 *   - PortalNotificationController (Representative/Marketer) read + read-all
 *     + interactive action + own-preference mutations;
 *   - VendorNotificationController with Dokan absent (independent Synergy
 *     panel) and Dokan present (provider-validated vendor Principal);
 *   - Principal isolation, current-context authorization, audience scoping,
 *     cross-participant read denial and fail-closed unresolved Principals.
 *
 * Usage: php tests/unit/run-p85-notifications.php
 * Exit: 0 all passed, 1 failures, 2 non-CLI.
 *
 * @package SMA\Tests\Unit
 */

namespace SMA\Tests\Unit;

use SMA\Commercial\Shared\AgreementVocabulary;
use SMA\Commercial\Shared\CommercialGateway;
use SMA\Core\Notifications\Durable\ActionRegistry;
use SMA\Core\Notifications\Durable\EventRegistry;
use SMA\Core\Notifications\Durable\InMemoryNotificationStore;
use SMA\Core\Notifications\Durable\NotificationEvent;
use SMA\Core\Notifications\Durable\NotificationService;
use SMA\Core\Notifications\Durable\NotificationActionHandlerInterface;
use SMA\Core\Principal\Principal;
use SMA\Core\Principal\PrincipalLifecycleService;
use SMA\Portal\PortalIdentityResolver;
use SMA\Portal\PortalNotificationController;
use SMA\Portal\ProviderAdapterInterface;
use SMA\Portal\VendorNotificationController;
use SMA\Tests\Support\InMemoryPrincipalRepository;
use WP_Error;

const SMA_P85_EXIT_OK      = 0;
const SMA_P85_EXIT_FAILURE = 1;
const SMA_P85_EXIT_ENV     = 2;

if ( PHP_SAPI !== 'cli' ) {
	fwrite( STDERR, "CLI only.\n" );
	exit( SMA_P85_EXIT_ENV );
}

$plugin_root = dirname( __DIR__, 2 );

require_once $plugin_root . '/tests/unit/support/commercial-wp-stubs.php';
require_once $plugin_root . '/tests/unit/support/p82-portal-stubs.php';
require_once $plugin_root . '/tests/unit/support/p9-stubs.php';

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

/**
 * Fake provider adapter for the vendor-surface tests.
 */
final class P85ProviderAdapter implements ProviderAdapterInterface {

	/** @var bool */
	private $available;
	/** @var bool */
	private $operational;
	/** @var int */
	private $vendorId;

	public function __construct( $available, $operational, $vendorId = 0 ) {
		$this->available   = (bool) $available;
		$this->operational = (bool) $operational;
		$this->vendorId    = (int) $vendorId;
	}

	public function id() {
		return 'dokan';
	}

	public function isAvailable() {
		return $this->available;
	}

	public function isOperational() {
		return $this->operational;
	}

	public function vendorIdForUser( $userId ) {
		return (int) $this->vendorId;
	}

	public function vendorExists( $vendorId ) {
		return (int) $vendorId === $this->vendorId && $this->vendorId > 0;
	}

	public function vendorLabel( $vendorId ) {
		return $this->vendorExists( $vendorId ) ? 'Vendor ' . (int) $vendorId : '';
	}

	public function capabilities() {
		return [ 'validation' => $this->available && $this->operational ];
	}
}

/**
 * Navigate-only action handler (operation actions are covered by the P9
 * domain suite; this suite proves the participant action authorization path).
 */
final class P85ActionHandler implements NotificationActionHandlerInterface {

	public $calls = 0;

	public function key() {
		return 'test.p85';
	}

	public function authorize( array $request ) {
		return true;
	}

	public function execute( array $request ) {
		$this->calls++;
		return [ 'ok' => true, 'result' => [ 'id' => (int) $request['notification_id'] ], 'error_code' => '' ];
	}
}

class P85NotificationTests {

	/** @var string */
	private $now = '2026-01-01 00:00:00';

	/* ------------------------------------------------------------------ *
	 * Fixture                                                             *
	 * ------------------------------------------------------------------ */

	private function world() {
		sma_commercial_reset();
		sma_p82_reset();
		$GLOBALS['sma_p9_mail_fails'] = false;

		sma_commercial_seed_role( 'administrator', [ 'manage_options' => true ] );
		sma_commercial_seed_role( 'representative', [ 'synergyAgent' => true ] );
		sma_commercial_seed_role( 'seller', [ 'synergyAgent' => true ] );
		sma_commercial_seed_role( 'vendor', [] );

		sma_commercial_seed_user( 1, [ 'administrator' ] );
		sma_commercial_seed_user( 10, [ 'seller' ] );
		sma_commercial_seed_user( 20, [ 'representative' ] );
		sma_commercial_seed_user( 21, [ 'representative' ] );
		sma_commercial_seed_user( 30, [] );
		sma_commercial_seed_user( 31, [] );
		sma_commercial_seed_user( 40, [] );

		$GLOBALS['sma_com_options']['blogname'] = 'Synergy Test Store';

		update_user_meta(
			30,
			CommercialGateway::META_MARKETER,
			[ 'status' => AgreementVocabulary::ENROLLMENT_ACTIVE, 'parent' => 20 ]
		);
		update_user_meta(
			31,
			CommercialGateway::META_MARKETER,
			[ 'status' => 'suspended', 'parent' => 20 ]
		);
	}

	private function asUser( $userId ) {
		$GLOBALS['sma_com_current_user'] = (int) $userId;
	}

	/**
	 * @return InMemoryPrincipalRepository
	 */
	private function principals() {
		$repository = new InMemoryPrincipalRepository();
		$repository->seed(
			[
				'principal_key'  => 'single_vendor:site:1',
				'principal_type' => Principal::TYPE_SINGLE_VENDOR,
				'status'         => Principal::STATUS_ACTIVE,
				'label'          => 'Site One',
				'site_id'        => 1,
				'provider_state' => Principal::PROVIDER_STATE_NOT_APPLICABLE,
			]
		);
		$repository->seed(
			[
				'principal_key'  => 'single_vendor:site:2',
				'principal_type' => Principal::TYPE_SINGLE_VENDOR,
				'status'         => Principal::STATUS_ACTIVE,
				'label'          => 'Site Two',
				'site_id'        => 2,
				'provider_state' => Principal::PROVIDER_STATE_NOT_APPLICABLE,
			]
		);

		return $repository;
	}

	/**
	 * @param InMemoryNotificationStore   $store
	 * @param InMemoryPrincipalRepository $principals
	 * @param ActionRegistry|null         $actions
	 * @return NotificationService
	 */
	private function service( InMemoryNotificationStore $store, InMemoryPrincipalRepository $principals, $actions = null ) {
		$now = $this->now;

		return new NotificationService(
			$store,
			$principals,
			new CommercialGateway(),
			null,
			new EventRegistry(),
			$actions,
			static function ( $userId ) {
				$map = [ 10 => 'vendor@example.test', 20 => 'rep@example.test', 21 => 'rep2@example.test', 30 => 'mk@example.test' ];
				return $map[ (int) $userId ] ?? '';
			},
			static function () use ( &$now ) {
				return (string) $now;
			},
			static function ( $principal ) {
				return ( $principal->id() === 1 || $principal->isProviderVendor() ) ? [ 10 ] : [];
			}
		);
	}

	/**
	 * Publish one fixture event through the REAL intake service.
	 *
	 * @param NotificationService $service
	 * @param array<string, mixed> $overrides
	 * @return int
	 */
	private function publish( NotificationService $service, array $overrides ) {
		$base = [
			'event_name'    => 'core.order.event',
			'source_module' => 'test',
			'principal_id'  => 1,
			'actor_id'      => 20,
			'category_key'  => 'orders',
			'importance_key'=> 'normal',
			'impact_key'    => 'low',
			'audiences'     => [ 'representative' ],
			'context'       => [ 'title' => 'Order update', 'message' => 'Order moved.', 'site_name' => 'Test' ],
		];
		$receipt = $service->publish( new NotificationEvent( array_merge( $base, $overrides ) ) );
		if ( 'accepted' !== ( $receipt['status'] ?? '' ) ) {
			throw new \Exception( 'fixture publish failed: ' . ( $receipt['reason'] ?? 'unknown' ) );
		}

		return (int) $receipt['notification_id'];
	}

	/**
	 * @param InMemoryNotificationStore $store
	 * @param InMemoryPrincipalRepository $principals
	 * @param NotificationService $service
	 * @return array<string, int>
	 */
	private function fixtures( InMemoryNotificationStore $store, InMemoryPrincipalRepository $principals, NotificationService $service ) {
		$ids = [];
		$ids['rep'] = $this->publish(
			$service,
			[
				'event_id'         => 'p85-rep',
				'recipient_user_id'=> 20,
				'actions'          => [
					[
						'action_key'       => 'open',
						'label_en'         => 'Open',
						'label_fa'         => 'باز کردن',
						'destination_type' => 'navigate',
						'target'           => '/portal/orders',
					],
				],
			]
		);
		$ids['rep2'] = $this->publish(
			$service,
			[
				'event_id'          => 'p85-rep2',
				'recipient_user_id' => 21,
				'actor_id'          => 21,
				'context'           => [ 'title' => 'Rep two only', 'message' => 'Private.', 'site_name' => 'Test' ],
			]
		);
		$ids['marketer'] = $this->publish(
			$service,
			[
				'event_id'          => 'p85-marketer',
				'recipient_user_id' => 30,
				'actor_id'          => 30,
				'audiences'         => [ 'marketer' ],
				'category_key'      => 'account',
				'context'           => [ 'title' => 'Marketer update', 'message' => 'Only you.', 'site_name' => 'Test' ],
			]
		);
		$ids['vendor'] = $this->publish(
			$service,
			[
				'event_id'          => 'p85-vendor',
				'recipient_user_id' => 10,
				'actor_id'          => 10,
				'audiences'         => [ 'vendor' ],
				'category_key'      => 'commissions',
				'context'           => [ 'title' => 'Commission settled', 'message' => 'Vendor only.', 'site_name' => 'Test' ],
			]
		);

		return $ids;
	}

	private function data( $response, $label ) {
		if ( $response instanceof WP_Error ) {
			throw new \Exception( $label . ' unexpectedly returned ' . $this->errorReason( $response ) );
		}
		if ( ! $response instanceof \WP_REST_Response ) {
			throw new \Exception( $label . ' did not return a REST response' );
		}

		return (array) $response->get_data();
	}

	/**
	 * @return WP_Error
	 */
	private function expectError( $response, $status, $label ) {
		if ( ! $response instanceof WP_Error ) {
			throw new \Exception( $label . ' must return WP_Error' );
		}
		$data = $response->get_error_data( $response->get_error_code() );
		if ( ! is_array( $data ) || (int) ( $data['status'] ?? 0 ) !== (int) $status ) {
			throw new \Exception( $label . ' must carry status ' . $status );
		}

		return $response;
	}

	private function errorReason( WP_Error $error ) {
		$data = $error->get_error_data( $error->get_error_code() );

		return is_array( $data ) ? (string) ( $data['reason'] ?? '' ) : '';
	}

	/* ------------------------------------------------------------------ *
	 * 1. Route surface                                                    *
	 * ------------------------------------------------------------------ */

	public function testPortalControllerKeepsExistingRouteAndAddsScopedMutations() {
		sma_commercial_reset();
		$controller = new PortalNotificationController();
		$controller->register_routes();

		$gets = 0;
		$posts = 0;
		foreach ( $GLOBALS['sma_com_routes'] as $route ) {
			if ( 'sma-commercial/v1' !== $route['ns'] ) {
				throw new \Exception( 'all notification routes must use the existing namespace' );
			}
			if ( '/portal/notifications' === $route['route'] ) {
				$gets++;
				if ( 'GET' !== $route['methods'] ) {
					throw new \Exception( 'the existing notification route must remain GET' );
				}
			}
			if ( 0 === strpos( $route['route'], '/portal/notifications' ) && 'POST' === $route['methods'] ) {
				$posts++;
			}
			if ( ! is_callable( $route['permission'] ) && ! empty( $route['methods'] ) && is_callable( $route['callback'] ) ) {
				throw new \Exception( 'every notification route needs a permission callback' );
			}
		}
		if ( 1 !== $gets || $posts < 3 ) {
			throw new \Exception( 'expected the existing GET plus additive POST mutations' );
		}
	}

	public function testVendorControllerRegistersItsOwnRoutesOnly() {
		sma_commercial_reset();
		$controller = new VendorNotificationController();
		$controller->register_routes();

		$found = 0;
		foreach ( $GLOBALS['sma_com_routes'] as $route ) {
			if ( '/vendor/notifications' === $route['route'] && 'GET' === $route['methods'] ) {
				$found++;
			}
			if ( '/portal/notifications' === $route['route'] ) {
				throw new \Exception( 'vendor controller must not touch the portal route' );
			}
		}
		if ( 1 !== $found ) {
			throw new \Exception( 'vendor inbox route missing' );
		}
	}

	/* ------------------------------------------------------------------ *
	 * 2. Portal authorization + isolation                                 *
	 * ------------------------------------------------------------------ */

	public function testGuestAndNonAudienceAreDenied() {
		$this->world();
		$principals = $this->principals();
		$store      = new InMemoryNotificationStore();
		$controller = new PortalNotificationController( null, null, null, $principals, null, $this->service( $store, $principals ) );

		$this->asUser( 0 );
		$this->expectError( $controller->notifications( new \WP_REST_Request() ), 401, 'guest' );

		foreach ( [ 1, 10, 31, 40 ] as $userId ) {
			$this->asUser( $userId );
			$error = $this->expectError( $controller->notifications( new \WP_REST_Request() ), 403, 'non-audience ' . $userId );
			if ( 'no_identity' !== $this->errorReason( $error ) ) {
				throw new \Exception( 'user ' . $userId . ' must be no_identity' );
			}
		}
	}

	public function testRepresentativeAndMarketerSeeOnlyTheirOwnAudience() {
		$this->world();
		$principals = $this->principals();
		$store      = new InMemoryNotificationStore();
		$service    = $this->service( $store, $principals );
		$ids        = $this->fixtures( $store, $principals, $service );
		$controller = new PortalNotificationController( null, null, null, $principals, null, $service );

		$this->asUser( 20 );
		$rep = $this->data( $controller->notifications( new \WP_REST_Request() ), 'representative' );
		if ( 'available' !== $rep['status'] || 1 !== count( $rep['items'] ) || 1 !== (int) $rep['unread'] ) {
			throw new \Exception( 'representative inbox must contain exactly its own unread notification' );
		}
		if ( (int) $rep['items'][0]['notification']['id'] !== $ids['rep'] ) {
			throw new \Exception( 'representative received the wrong notification' );
		}
		if ( ! is_array( $rep['items'][0]['actions'] ) || 1 !== count( $rep['items'][0]['actions'] ) ) {
			throw new \Exception( 'notification actions must be projected' );
		}

		$this->asUser( 30 );
		$marketer = $this->data( $controller->notifications( new \WP_REST_Request() ), 'marketer' );
		if ( 1 !== count( $marketer['items'] ) || (int) $marketer['items'][0]['notification']['id'] !== $ids['marketer'] ) {
			throw new \Exception( 'marketer must see only marketer-audience notifications' );
		}

		$this->asUser( 21 );
		$other = $this->data( $controller->notifications( new \WP_REST_Request() ), 'other representative' );
		if ( 1 !== count( $other['items'] ) || (int) $other['items'][0]['notification']['id'] !== $ids['rep2'] ) {
			throw new \Exception( 'representatives must not see each other\'s notifications' );
		}
	}

	public function testReadAndActionAreScopedToTheCurrentParticipant() {
		$this->world();
		$principals = $this->principals();
		$store      = new InMemoryNotificationStore();
		$actions    = new ActionRegistry();
		$actions->register( new P85ActionHandler(), 'test' );
		$service    = $this->service( $store, $principals, $actions );
		$ids        = $this->fixtures( $store, $principals, $service );
		$controller = new PortalNotificationController( null, null, null, $principals, null, $service );

		$this->asUser( 20 );
		$read = $this->data(
			$controller->mark_read( new \WP_REST_Request( [ 'id' => $ids['rep'] ] ) ),
			'mark read'
		);
		if ( empty( $read['read'] ) ) {
			throw new \Exception( 'own notification must be markable read' );
		}
		$recipient = $store->recipient( $ids['rep'], 20, 1 );
		if ( null === $recipient || null === $recipient['read_at'] ) {
			throw new \Exception( 'read state must persist' );
		}

		$navigate = $this->data(
			$controller->execute_action( new \WP_REST_Request( [ 'id' => $ids['rep'], 'action' => 'open' ] ) ),
			'action'
		);
		if ( 'navigated' !== ( $navigate['status'] ?? '' ) || '/portal/orders' !== ( $navigate['target'] ?? '' ) ) {
			throw new \Exception( 'navigate action must return its authorized target' );
		}

		$this->asUser( 21 );
		$this->expectError(
			$controller->mark_read( new \WP_REST_Request( [ 'id' => $ids['rep'] ] ) ),
			404,
			'cross-participant read'
		);
		$marked = $this->data( $controller->mark_all_read( new \WP_REST_Request() ), 'mark all' );
		if ( ! isset( $marked['marked'] ) ) {
			throw new \Exception( 'mark-all must report a count' );
		}
		if ( null !== $store->recipient( $ids['rep'], 21, 1 ) ) {
			throw new \Exception( 'cross-participant read must not create a recipient row' );
		}
	}

	public function testOwnPreferencesAreAllowedButCrossPrincipalWritesAreNot() {
		$this->world();
		$principals = $this->principals();
		$store      = new InMemoryNotificationStore();
		$service    = $this->service( $store, $principals );
		$this->fixtures( $store, $principals, $service );
		$controller = new PortalNotificationController( null, null, null, $principals, null, $service );

		$this->asUser( 20 );
		$saved = $this->data(
			$controller->update_preferences(
				new \WP_REST_Request( [ 'preference' => [ 'category_key' => 'orders', 'channel' => 'email', 'enabled' => 0 ] ] )
			),
			'own preference'
		);
		if ( empty( $saved['saved'] ) ) {
			throw new \Exception( 'own preference write must succeed after identity resolution' );
		}

		// Direct service call for a FOREIGN Principal stays denied; the
		// request-scoped validator only accepts the resolved pair.
		if ( $service->updatePreferences( 20, 2, 'user', [ 'category_key' => 'orders', 'channel' => '*', 'enabled' => 0 ] ) ) {
			throw new \Exception( 'cross-Principal preference write must be denied' );
		}
	}

	public function testAdversarialParametersCannotWidenTheProjection() {
		$this->world();
		$principals = $this->principals();
		$store      = new InMemoryNotificationStore();
		$service    = $this->service( $store, $principals );
		$ids        = $this->fixtures( $store, $principals, $service );
		$controller = new PortalNotificationController( null, null, null, $principals, null, $service );

		$this->asUser( 20 );
		$baseline = $this->data( $controller->notifications( new \WP_REST_Request() ), 'baseline' );
		$attacked = $this->data(
			$controller->notifications(
				new \WP_REST_Request(
					[
						'user_id'   => 21,
						'recipient' => 21,
						'principal' => 'provider:dokan:99',
						'role'      => 'administrator',
						'items'     => [ [ 'title' => 'INJECTED' ] ],
					]
				)
			),
			'adversarial'
		);
		if ( count( $baseline['items'] ) !== count( $attacked['items'] ) ) {
			throw new \Exception( 'request parameters must never widen the projection' );
		}
	}

	public function testUnresolvedPrincipalFailsClosed() {
		$this->world();
		$principals = new InMemoryPrincipalRepository(); // No P0.
		$store      = new InMemoryNotificationStore();
		$controller = new PortalNotificationController( null, null, null, $principals, null, $this->service( $store, $principals ) );

		$this->asUser( 20 );
		$error = $this->expectError( $controller->notifications( new \WP_REST_Request() ), 403, 'unresolved principal' );
		if ( '' === $this->errorReason( $error ) ) {
			throw new \Exception( 'principal denial must carry a reason' );
		}
	}

	/* ------------------------------------------------------------------ *
	 * 3. Vendor surface                                                   *
	 * ------------------------------------------------------------------ */

	public function testVendorInboxWorksWithoutDokan() {
		$this->world();
		$principals = $this->principals();
		$store      = new InMemoryNotificationStore();
		$service    = $this->service( $store, $principals );
		$ids        = $this->fixtures( $store, $principals, $service );
		$adapter    = new P85ProviderAdapter( false, false );
		$controller = new VendorNotificationController(
			new CommercialGateway(),
			$adapter,
			$principals,
			new PrincipalLifecycleService( $principals, $adapter ),
			$service
		);

		$this->asUser( 10 );
		$vendor = $this->data( $controller->notifications( new \WP_REST_Request() ), 'vendor' );
		if ( 'synergy' !== $vendor['surface'] || 1 !== count( $vendor['items'] ) || (int) $vendor['items'][0]['notification']['id'] !== $ids['vendor'] ) {
			throw new \Exception( 'independent Vendor panel must serve the vendor inbox' );
		}

		$this->asUser( 20 );
		$error = $this->expectError( $controller->notifications( new \WP_REST_Request() ), 403, 'non-vendor' );
		if ( 'no_identity' !== $this->errorReason( $error ) ) {
			throw new \Exception( 'a representative must not use the Vendor inbox' );
		}
	}

	public function testVendorInboxUsesDokanProviderPrincipalWhenActive() {
		$this->world();
		$principals = $this->principals();
		$provider   = $principals->seed(
			[
				'principal_key'      => 'provider:dokan:7',
				'principal_type'     => Principal::TYPE_PROVIDER_VENDOR,
				'status'             => Principal::STATUS_ACTIVE,
				'label'              => 'Dokan Vendor',
				'site_id'            => 1,
				'provider'           => 'dokan',
				'provider_vendor_id' => 7,
				'provider_state'     => Principal::PROVIDER_STATE_VALID,
				'validated_at'       => gmdate( 'Y-m-d H:i:s' ),
			]
		);
		$store   = new InMemoryNotificationStore();
		$service = $this->service( $store, $principals );
		$receipt = $service->publish(
			new NotificationEvent(
				[
					'event_id'          => 'p85-dokan-vendor',
					'event_name'        => 'core.commission.event',
					'source_module'     => 'test',
					'principal_id'      => $provider->id(),
					'actor_id'          => 10,
					'recipient_user_id' => 10,
					'category_key'      => 'commissions',
					'importance_key'    => 'normal',
					'impact_key'        => 'low',
					'audiences'         => [ 'vendor' ],
					'context'           => [ 'title' => 'Dokan update', 'message' => 'Vendor only.', 'site_name' => 'Test' ],
				]
			)
		);
		if ( 'accepted' !== $receipt['status'] ) {
			throw new \Exception( 'Dokan vendor fixture failed: ' . ( $receipt['reason'] ?? '' ) );
		}

		$adapter    = new P85ProviderAdapter( true, true, 7 );
		$controller = new VendorNotificationController(
			new CommercialGateway(),
			$adapter,
			$principals,
			new PrincipalLifecycleService( $principals, $adapter ),
			$service
		);

		$this->asUser( 10 );
		$vendor = $this->data( $controller->notifications( new \WP_REST_Request() ), 'dokan vendor' );
		if ( 'dokan' !== $vendor['surface'] || 1 !== count( $vendor['items'] ) ) {
			throw new \Exception( 'Dokan surface must serve the same Principal-scoped inbox' );
		}

		// A user the provider does not validate must be denied.
		$invalid = new P85ProviderAdapter( true, true, 0 );
		$denied  = new VendorNotificationController(
			new CommercialGateway(),
			$invalid,
			$principals,
			new PrincipalLifecycleService( $principals, $invalid ),
			$service
		);
		$this->asUser( 10 );
		$this->expectError( $denied->notifications( new \WP_REST_Request() ), 403, 'invalid vendor' );
	}
}

/* ----------------------------------------------------------------- Run -- */

$allPassed = [];
$allFailed = [];
$total     = 0;

echo "SMA Phase 9 portal/vendor notification surface tests (WP-free)\n";
echo str_repeat( '-', 64 ) . "\n";

$ref = new \ReflectionClass( P85NotificationTests::class );
foreach ( $ref->getMethods( \ReflectionMethod::IS_PUBLIC ) as $method ) {
	$name = $method->getName();
	if ( 0 !== strpos( $name, 'test' ) || $method->getDeclaringClass()->getName() !== P85NotificationTests::class ) {
		continue;
	}
	$total++;
	$tests = new P85NotificationTests();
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
	exit( SMA_P85_EXIT_FAILURE );
}

exit( SMA_P85_EXIT_OK );
