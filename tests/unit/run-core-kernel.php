<?php
/**
 * Framework-free runner for the Phase 4.1 Core Kernel suite.
 *
 * Mirrors the project's CLI test convention (tests/unit/run.php,
 * tests/unit/run-representative-helpers.php): single PHP file, no database,
 * no live WordPress, no network. Two test classes:
 *
 *  - SMA\Tests\Unit\KernelUnitTests: pure-fixture container/kernel/boot
 *    behavior (behaviors 1–8 of the P4.1 spec).
 *  - SMA\Tests\Unit\KernelBootRegression: constructs the REAL SMA\Plugin
 *    against the recorded WP surface in support/kernel-boot-stubs.php and
 *    pins the legacy bootstrap behavior (behavior 12, plus the role
 *    lifecycle integration touchpoints of behaviors 9–10 inside activate()).
 *
 * Usage:
 *   php tests/unit/run-core-kernel.php
 *
 * Exit codes: 0 all passed, 1 one or more failures, 2 non-CLI context.
 *
 * @package SMA\Tests\Unit
 */

namespace SMA\Tests\Unit;

use SMA\Core\Plugin\BootResult;
use SMA\Core\Plugin\Container;
use SMA\Core\Plugin\Kernel;
use SMA\Core\Logging\Logger;
use SMA\Core\Plugin\Exception\ServiceException;
use SMA\Core\Plugin\Exception\ServiceNotDefinedException;

const SMA_KERNEL_EXIT_OK      = 0;
const SMA_KERNEL_EXIT_FAILURE = 1;
const SMA_KERNEL_EXIT_ENV     = 2;

if ( PHP_SAPI !== 'cli' ) {
    fwrite( STDERR, "CLI only.\n" );
    exit( SMA_KERNEL_EXIT_ENV );
}

$plugin_root = dirname( __DIR__, 2 );

/* Class loading: Composer autoload preferred, direct requires as fallback. */
if ( file_exists( $plugin_root . '/vendor/autoload.php' ) ) {
    require_once $plugin_root . '/vendor/autoload.php';
} else {
    require_once $plugin_root . '/src/Core/Plugin/Exception/ServiceException.php';
    require_once $plugin_root . '/src/Core/Plugin/Container.php';
    require_once $plugin_root . '/src/Core/Plugin/BootResult.php';
    require_once $plugin_root . '/src/Core/Plugin/Kernel.php';
    require_once $plugin_root . '/src/Core/Logging/Logger.php';
    require_once $plugin_root . '/src/Core/Identity/Roles.php';
    require_once $plugin_root . '/src/Plugin.php';
}

require_once __DIR__ . '/support/kernel-boot-stubs.php';

/* ==========================================================================
 * Class 1 — pure-fixture kernel/container behavior (P4.1 behaviors 1–8).
 * ======================================================================== */

class KernelUnitTests {

    /** @var array Per-test factory invocation counter (reset per test). */
    private $calls = [];

    /**
     * Reset the per-test counter.
     */
    private function resetCounter() {
        $this->calls = [];
    }

    /**
     * Build a factory closure that records its invocation.
     *
     * @param string $id Service id.
     * @param mixed  $returns Guard: a \Throwable is thrown, anything else returned.
     */
    private function factory( $id, $returns = true ) {
        $calls =& $this->calls;

        return function () use ( &$calls, $id, $returns ) {
            $calls[ $id ] = ( isset( $calls[ $id ] ) ? $calls[ $id ] : 0 ) + 1;
            if ( $returns instanceof \Throwable ) {
                throw $returns;
            }

            return $returns;
        };
    }

    // ---------------------------------------------------------------- 1.

    public function testNormalBootReportsAllServicesBooted() {
        $kernel = new Kernel();
        $kernel->register( 'a', $this->factory( 'a' ) );
        $kernel->register( 'b', $this->factory( 'b' ) );

        $result = $kernel->boot();

        if ( ! $result instanceof BootResult ) {
            throw new \Exception( 'boot() must return a BootResult' );
        }
        if ( ! $result->ok() || ! $result->isComplete() ) {
            throw new \Exception( 'normal boot must be ok()/isComplete()' );
        }
        if ( $result->booted() !== [ 'a', 'b' ] ) {
            throw new \Exception( 'booted() = ' . json_encode( $result->booted() ) );
        }
        if ( $result->failed() !== [] || $result->blocked() !== [] ) {
            throw new \Exception( 'normal boot must have no failed/blocked services' );
        }
        if ( $this->calls !== [ 'a' => 1, 'b' => 1 ] ) {
            throw new \Exception( 'each factory must run exactly once: ' . json_encode( $this->calls ) );
        }
    }

    // ---------------------------------------------------------------- 2.

    public function testBootOrderFollowsRegistrationOrder() {
        $order = [];

        $kernel = new Kernel();
        foreach ( [ 's1', 's2', 's3', 's4' ] as $sid ) {
            $kernel->register( $sid, function () use ( &$order, $sid ) {
                $order[] = $sid;

                return $sid;
            } );
        }

        $result = $kernel->boot();

        if ( $order !== [ 's1', 's2', 's3', 's4' ] ) {
            throw new \Exception( 'resolution must follow registration order, got ' . json_encode( $order ) );
        }
        if ( $result->booted() !== [ 's1', 's2', 's3', 's4' ] ) {
            throw new \Exception( 'boot result order mismatch' );
        }
        if ( $kernel->container()->ids() !== [ 's1', 's2', 's3', 's4' ] ) {
            throw new \Exception( 'container ids() must preserve registration order' );
        }
    }

    // ---------------------------------------------------------------- 3.

    public function testDuplicateBootReturnsSameResultWithoutReResolution() {
        $kernel = new Kernel();
        $kernel->register( 'a', $this->factory( 'a' ) );

        $first  = $kernel->boot();
        $second = $kernel->boot();

        if ( $first !== $second || $kernel->result() !== $first ) {
            throw new \Exception( 'second boot() must return the identical stored BootResult' );
        }
        if ( $this->calls !== [ 'a' => 1 ] ) {
            throw new \Exception( 'duplicate boot must not re-resolve services: ' . json_encode( $this->calls ) );
        }

        $closed = true;
        try {
            $kernel->register( 'late', function () {
                return 1;
            } );
            $closed = false;
        } catch ( ServiceException $e ) {
            $closed = true;
        }
        if ( ! $closed ) {
            throw new \Exception( 'registration after boot must be rejected' );
        }

        $cont = new Container( /* nothing */ );
        $cont->bind( 'x', function () {
            return 1;
        } );
        $cont->get( 'x' );
        try {
            $cont->bind( 'x', function () {
                return 2;
            } );
            throw new \Exception( 'duplicate bind must throw' );
        } catch ( \Exception $e ) {
            if ( strpos( $e->getMessage(), "Service 'x' is already bound" ) === false ) {
                throw new \Exception( 'duplicate-bind message must name the id: ' . $e->getMessage() );
            }
        }
    }

    // ---------------------------------------------------------------- 4.

    public function testMissingServiceClearError() {
        $cont = new Container();

        try {
            $cont->get( 'nope' );
            throw new \Exception( 'get() of unbound id must throw' );
        } catch ( ServiceNotDefinedException $e ) {
            if ( strpos( $e->getMessage(), "Service 'nope' is not defined" ) === false ) {
                throw new \Exception( 'message must name the missing id: ' . $e->getMessage() );
            }
        }

        try {
            $cont->dependencies( 'nope' );
            throw new \Exception( 'dependencies() of unbound id must throw' );
        } catch ( ServiceNotDefinedException $e ) {
            // Clear-error contract verified for the metadata reader too.
        }

        $cont->bind( 'present', function () {
            return 1;
        } );
        try {
            $cont->bind( 'missing-dep-holder', function () {
                return 1;
            }, [ 'absent' ] );
            throw new \Exception( 'bind() on unknown dependency must throw' );
        } catch ( ServiceException $e ) {
            if ( strpos( $e->getMessage(), "depends on unknown service 'absent'" ) === false
                || strpos( $e->getMessage(), "Service 'missing-dep-holder'" ) === false ) {
                throw new \Exception( 'message must name holder + missing dependency: ' . $e->getMessage() );
            }
        }

        if ( $cont->has( 'nope' ) !== false || $cont->has( 'present' ) !== true ) {
            throw new \Exception( 'has() must reflect binding state' );
        }
    }

    // ---------------------------------------------------------------- 5.

    public function testIndependentServiceFailureIsolated() {
        $kernel = new Kernel();
        $kernel->register( 'good1', $this->factory( 'good1' ) );
        $kernel->register( 'bad', $this->factory( 'bad', new \RuntimeException( 'boom' ) ) );
        $kernel->register( 'good2', $this->factory( 'good2' ) );

        $result = $kernel->boot();

        if ( $result->ok() ) {
            throw new \Exception( 'boot with a failure must NOT be ok()' );
        }
        if ( $result->failed() !== [ 'bad' ] ) {
            throw new \Exception( 'only the throwing service is failed: ' . json_encode( $result->failed() ) );
        }
        if ( $result->booted() !== [ 'good1', 'good2' ] ) {
            throw new \Exception( 'independent neighbors must still boot: ' . json_encode( $result->booted() ) );
        }
        if ( $this->calls !== [ 'good1' => 1, 'bad' => 1, 'good2' => 1 ] ) {
            throw new \Exception( 'good2 must still get constructed: ' . json_encode( $this->calls ) );
        }
        if ( $result->isComplete() ) {
            throw new \Exception( 'isComplete() must be false with a failure' );
        }
    }

    // ---------------------------------------------------------------- 6.

    public function testDependentBlockedAfterDependencyFailure() {
        $kernel = new Kernel();
        $kernel->register( 'root', $this->factory( 'root', new \RuntimeException( 'root crashed' ) ) );
        $kernel->register( 'child', $this->factory( 'child' ), [ 'root' ] );
        $kernel->register( 'grandchild', $this->factory( 'grandchild' ), [ 'child' ] );
        $kernel->register( 'independent', $this->factory( 'independent' ) );

        $result = $kernel->boot();

        if ( $result->failed() !== [ 'root' ] ) {
            throw new \Exception( 'root failed expected: ' . json_encode( $result->failed() ) );
        }
        if ( $result->blocked() !== [ 'child', 'grandchild' ] ) {
            throw new \Exception( 'blocked chain expected: ' . json_encode( $result->blocked() ) );
        }
        // Factories of blocked services must never run:
        if ( isset( $this->calls['child'] ) || isset( $this->calls['grandchild'] ) ) {
            throw new \Exception( 'blocked services must not be initialized: ' . json_encode( $this->calls ) );
        }

        // Transitive existence check used by the Kernel:
        if ( $kernel->container()->dependencies( 'child' ) !== [ 'root' ] ) {
            throw new \Exception( 'declared dependencies must be retrievable' );
        }
    }

    // ---------------------------------------------------------------- 7.

    public function testStructuredErrorRecords() {
        $kernel = new Kernel();
        $kernel->register( 'root', $this->factory( 'root', new \RuntimeException( 'value oops' ) ) );
        $kernel->register( 'child', $this->factory( 'child' ), [ 'root' ] );

        $result = $kernel->boot();
        $errors = $result->errors();

        if ( count( $errors ) !== 2 ) {
            throw new \Exception( 'two records expected (' . count( $errors ) . ')' );
        }

        $failed = $errors[0];
        foreach ( [ 'service', 'stage', 'status', 'exception', 'message', 'at' ] as $must ) {
            if ( ! array_key_exists( $must, $failed ) ) {
                throw new \Exception( "record missing field '$must'" );
            }
        }
        if ( $failed['service'] !== 'root' || $failed['status'] !== BootResult::FAILED_STATUS ) {
            throw new \Exception( 'failed record identity wrong: ' . json_encode( $failed ) );
        }
        if ( $failed['stage'] !== 'resolve' ) {
            throw new \Exception( 'failed record stage must be resolve' );
        }
        if ( $failed['exception'] !== 'RuntimeException' || strpos( $failed['message'], 'value oops' ) === false ) {
            throw new \Exception( 'failed record must carry exception class + message' );
        }
        if ( ! is_numeric( $failed['at'] ) ) {
            throw new \Exception( 'record must carry a timestamp' );
        }

        $blocked = $errors[1];
        if ( $blocked['service'] !== 'child' || $blocked['status'] !== BootResult::BLOCKED_STATUS ) {
            throw new \Exception( 'blocked record identity wrong: ' . json_encode( $blocked ) );
        }
        if ( $blocked['stage'] !== 'dependency' ) {
            throw new \Exception( 'blocked record stage must be dependency' );
        }

        // Failure must be LOGGED, never swallowed silently:
        $logged = $kernel->logger()->records();
        $fx     = false;
        foreach ( $logged as $entry ) {
            if ( $entry['level'] === Logger::ERROR && strpos( $entry['message'], "Service 'root' failed" ) !== false ) {
                $fx = true;
            }
        }
        if ( ! $fx ) {
            throw new \Exception( 'a failed service must produce a logger error entry' );
        }
        // And the BLOCKED case a warning entry:
        $wx = false;
        foreach ( $logged as $entry ) {
            if ( $entry['level'] === Logger::WARNING && strpos( $entry['message'], "Service 'child' blocked" ) !== false ) {
                $wx = true;
            }
        }
        if ( ! $wx ) {
            throw new \Exception( 'a blocked service must produce a logger warning entry' );
        }
    }

    // ---------------------------------------------------------------- 8.

    public function testSingletonInstanceSemanticsWithResolvedCache() {
        $cont   = new Container();
        $kernel = new Kernel( $cont );
        $kernel->register( 'shared', function () {
            return new \stdClass();
        } );

        $result = $kernel->boot();
        if ( ! $result->ok() ) {
            throw new \Exception( 'boot must succeed' );
        }

        $a = $cont->get( 'shared' );
        $b = $cont->get( 'shared' );
        if ( $a !== $b ) {
            throw new \Exception( 'cached resolution must return the SAME instance (one per request)' );
        }
        if ( $result->status( 'shared' ) !== BootResult::SUCCESS_STATUS || $result->status( 'ghost' ) !== null ) {
            throw new \Exception( 'status() must reflect booted state' );
        }

        // Circular/ re-entrant resolution is reported unambiguously:
        $selfRef = new Container();
        $selfRef->bind( 'loop', function () use ( $selfRef ) {
            return $selfRef->get( 'loop' );
        } );
        try {
            $selfRef->get( 'loop' );
            throw new \Exception( 're-entrant resolution must throw' );
        } catch ( ServiceException $e ) {
            if ( strpos( $e->getMessage(), 'Circular service resolution detected' ) === false ) {
                throw new \Exception( 'clear circularity error expected: ' . $e->getMessage() );
            }
        }

        // Logger::scrub() defence tripwire (hex-like token redaction):
        $token   = str_repeat( 'a', 64 );
        $scrubbed = Logger::scrub( 'secret ' . $token . ' end' );
        if ( $scrubbed !== 'secret [redacted] end' ) {
            throw new \Exception( 'scrub must redact 32+ hex tokens: ' . $scrubbed );
        }
        if ( Logger::scrub( 'normal text' ) !== 'normal text' ) {
            throw new \Exception( 'scrub must leave short text unchanged' );
        }
    }
}

/* ==========================================================================
 * Class 2 — REAL SMA\Plugin boot regression (P4.1 behavior 12).
 * ======================================================================== */

class KernelBootRegression {

    /**
     * Lazily constructed real plugin (built once — the plugin's own
     * duplicate-construction would double-register hooks and the suite
     * asserts registration-count semantics).
     *
     * @var \SMA\Plugin|null
     */
    private static $plugin = null;

    private function realPlugin() {
        if ( self::$plugin === null ) {
            $GLOBALS['sma_boot_options'] = [];      // clean option store
            $GLOBALS['sma_boot_hooks']   = [];      // clean hook log
            // Fresh role store: guest-like site (administrator only).
            $GLOBALS['sma_boot_role_map']    = [
                'administrator' => [
                    'name'         => 'Administrator',
                    'capabilities' => [ 'manage_options' => true ],
                ],
            ];
            $GLOBALS['sma_boot_role_events'] = [];

            self::$plugin = new \SMA\Plugin();
        }

        return self::$plugin;
    }

    private function assertServiceMap( $plugin ) {
        $container = $plugin->kernel()->container();

        $expected = [
            'representative.admin'           => 'SMA\RepresentativeAdmin',
            'representative.dashboard'       => 'SMA\RepresentativeDashboard',
            'representative.products'        => 'SMA\RepresentativeProducts',
            'representative.ajax'            => 'SMA\RepresentativeAjax',
            'representative.withdraw'        => 'SMA\RepresentativeWithdraw',
            'management.updateproduct'       => 'SMA\Management\UpdateProductApi',
            'management.updateproductbybot'  => 'SMA\Management\UpdateProductByBotApi',
            'adminapp.rest_api'              => 'SMA\AdminApp\AdminRestApi',
            'adminapp.assets'                => 'SMA\AdminApp\AdminAppAssets',
            // P4.2: Identity & Access core (appended; existing nine untouched).
            'core.identity'                  => 'SMA\Core\Identity\CurrentUser',
            'core.access'                    => 'SMA\Core\Access\AccessManager',
            // P4.3: Core event system (appended; dependency-free).
            'core.events'                    => 'SMA\Core\Events\EventDispatcher',
            // P4.5: Core Module Manager (appended; depends on core.events).
            'core.modules'                   => 'SMA\Core\Modules\ModuleManager',
            // P4.6: Core Financial Engine (appended; depends on
            // core.access + core.events). Mandatory Core, not a module.
            'core.financial'                 => 'SMA\Core\Financial\FinancialEngine',
            // P4.7: Core Notification Engine (appended last; depends on
            // core.events). Mandatory Core, not a module.
            'core.notifications'             => 'SMA\Core\Notifications\NotificationEngine',
        ];

        $ids = $container->ids();
        if ( $ids !== array_keys( $expected ) ) {
            throw new \Exception( 'service order must be preserved exactly, got ' . json_encode( $ids ) );
        }

        $boots = $plugin->kernel()->boot();
        if ( $boots->booted() !== array_keys( $expected ) ) {
            throw new \Exception( 'boot order mismatch: ' . json_encode( $boots->booted() ) );
        }

        // P4.2: the access service declares its kernel dependency on identity.
        if ( $container->dependencies( 'core.access' ) !== [ 'core.identity' ] ) {
            throw new \Exception( 'core.access must depend on core.identity in the real wiring' );
        }
        if ( $container->dependencies( 'core.identity' ) !== [] ) {
            throw new \Exception( 'core.identity must be dependency-free in the real wiring' );
        }

        // P4.5: the module manager declares its exact dependency: core.events.
        if ( $container->dependencies( 'core.modules' ) !== [ 'core.events' ] ) {
            throw new \Exception( 'core.modules must depend on core.events in the real wiring' );
        }
        if ( $container->dependencies( 'core.events' ) !== [] ) {
            throw new \Exception( 'core.events must be dependency-free in the real wiring' );
        }

        // P4.6: the financial engine declares its exact dependencies: the
        // P4.2 authorization port and the P4.3 publication port.
        if ( $container->dependencies( 'core.financial' ) !== [ 'core.access', 'core.events' ] ) {
            throw new \Exception( 'core.financial must depend on core.access + core.events in the real wiring' );
        }

        // P4.7: the notification engine declares its exact dependency: the
        // P4.3 publication port.
        if ( $container->dependencies( 'core.notifications' ) !== [ 'core.events' ] ) {
            throw new \Exception( 'core.notifications must depend on core.events in the real wiring' );
        }

        foreach ( $expected as $id => $class ) {
            if ( ! $container->has( $id ) ) {
                throw new \Exception( "service '$id' missing" );
            }
            $service = $container->get( $id );
            if ( get_class( $service ) !== $class ) {
                throw new \Exception( "'$id' resolved to " . get_class( $service ) . ", expected $class" );
            }
            if ( $container->get( $id ) !== $service ) {
                throw new \Exception( "'$id' must resolve to the same instance (singleton semantics preserved)" );
            }
        }
    }

    // ---- 12a. Service set + order + singleton semantics -----------------

    public function testRealPluginBootServiceSetOrderAndSemantics() {
        $plugin = $this->realPlugin();

        $kernel = $plugin->kernel();
        if ( ! $kernel instanceof Kernel ) {
            throw new \Exception( 'Plugin::kernel() must expose the Core Kernel' );
        }

        $result = $kernel->boot();
        if ( ! $result->ok() || ! $result->isComplete() ) {
            throw new \Exception( 'real plugin boot must be healthy: ' . json_encode( [ $result->failed(), $result->blocked() ] ) );
        }

        $this->assertServiceMap( $plugin );

        // Duplicate boot must not re-run the boot pass on the real plugin:
        $again = $kernel->boot();
        if ( $again !== $result ) {
            throw new \Exception( 'second boot() must return the same BootResult (duplicate-boot prevention)' );
        }
    }

    // ---- 12b. Hook surface pinned (unchanged bootstrap behavior) --------

    private function countHooks( $type, $tag ) {
        $n = 0;
        foreach ( $GLOBALS['sma_boot_hooks'] as $entry ) {
            if ( $entry['type'] === $type && $entry['tag'] === $tag ) {
                $n++;
            }
        }

        return $n;
    }

    private function assertHookPresent( $type, $tag, $method = '' ) {
        foreach ( $GLOBALS['sma_boot_hooks'] as $entry ) {
            if ( $entry['type'] !== $type || $entry['tag'] !== $tag ) {
                continue;
            }
            if ( $method === '' || $entry['callback'] === $method ) {
                return; // found
            }
        }
        throw new \Exception( "hook missing: [$type] '$tag'" . ( $method ? " callback $method" : '' ) );
    }

    public function testRealPluginBootHookSurfacePinned() {
        $plugin = $this->realPlugin();

        // Phase-1 hardened representative AJAX endpoints — each exactly once:
        foreach ( [
            'wp_ajax_process_represetative_status',
            'wp_ajax_process_represetative_request_status',
            'wp_ajax_change_customer_to_representative_request',
            'wp_ajax_change_representative_verify_status',
            'wp_ajax_synergy_dashboard',
        ] as $tag ) {
            if ( $this->countHooks( 'action', $tag ) !== 1 ) {
                throw new \Exception( "hook '$tag' must be registered exactly once (got " . $this->countHooks( 'action', $tag ) . ')' );
            }
        }

        // REST route registrars attached to rest_api_init (2 Management + 1
        // AdminApp + 1 Commercial — Phase 5 adds the sma-commercial/v1
        // registrar via commercial_boot; commercial modules themselves
        // stay OFF by default so the manager remains empty):
        if ( $this->countHooks( 'action', 'rest_api_init' ) !== 4 ) {
            throw new \Exception( 'rest_api_init must be hooked 4x (got ' . $this->countHooks( 'action', 'rest_api_init' ) . ')' );
        }

        // Plugin-level lifecycle + presentation hooks preserved:
        $this->assertHookPresent( 'action', 'init', 'SMA\Plugin::localization_setup' );
        $this->assertHookPresent( 'action', 'synergy_activated_module_representative' );
        $this->assertHookPresent( 'action', 'synergy_deactivated_module_representative' );
        $this->assertHookPresent( 'action', 'init', 'SMA\Plugin::repair_roles_on_upgrade' ); // Phase 4.1 role lifecycle
        $this->assertHookPresent( 'filter', 'template_include' );
        $this->assertHookPresent( 'action', 'admin_enqueue_scripts' );
        $this->assertHookPresent( 'filter', 'query_vars' );
        $this->assertHookPresent( 'action', 'add_meta_boxes' );

        // Phase-2 admin app assets mounted:
        $this->assertHookPresent( 'action', 'admin_menu' );

        // Legacy admin_post families still mounted:
        $this->assertHookPresent( 'action', 'admin_post_represetative_submit' );
        $this->assertHookPresent( 'action', 'admin_post_admin_representative_withdraw_submit' );
        // PO decision 2026-12-17: the legacy front withdraw admin-post hooks
        // (admin_post_representative_withdraw_submit / _delete) are retired
        // with the three legacy Representative withdraw pages.
    }

    // ---- 12c. NO per-request role work (Phase 4.1 behavior change) ------

    public function testRealPluginBootPerformsNoRoleRegistration() {
        $before = count( $GLOBALS['sma_boot_role_events'] );

        $plugin = $this->realPlugin();

        if ( count( $GLOBALS['sma_boot_role_events'] ) !== $before ) {
            throw new \Exception( 'constructor must not touch roles: events=' . json_encode( array_slice( $GLOBALS['sma_boot_role_events'], $before ) ) );
        }
        if ( isset( $GLOBALS['sma_boot_options'][ \SMA\Core\Identity\Roles::VERSION_OPTION ] ) ) {
            throw new \Exception( 'constructor must not write the role version marker' );
        }
    }

    // ---- 12d. Activation path registers roles, then is idempotent --------

    public function testRealPluginActivateRegistersRolesThenIdempotent() {
        $plugin = $this->realPlugin();

        $GLOBALS['sma_boot_options'] = [];      // clean option store for activation
        $GLOBALS['sma_boot_role_events'] = [];
        $GLOBALS['sma_boot_role_map']    = [
            'administrator' => [
                'name'         => 'Administrator',
                'capabilities' => [ 'manage_options' => true ],
            ],
        ];

        $plugin->activate();

        $events = $GLOBALS['sma_boot_role_events'];

        $adds = 0;
        foreach ( $events as $event ) {
            if ( $event['kind'] === 'add_role' && $event['role'] === \SMA\Core\Identity\Roles::ROLE_ID ) {
                $adds++;
            }
        }
        if ( $adds !== 1 ) {
            throw new \Exception( 'activation must create the representative role exactly once' );
        }

        // Cap events: synergyAgent once per role + 6 view caps once per role = 14.
        $caps = [];
        foreach ( $events as $event ) {
            if ( $event['kind'] === 'add_cap' ) {
                $caps[] = $event['role'] . ':' . $event['cap'];
            }
        }
        $expectedCaps = [];
        foreach ( [ 'representative', 'administrator' ] as $role ) {
            $expectedCaps[] = $role . ':synergyAgent';
            foreach ( \SMA\Core\Identity\Roles::additive_caps() as $capName ) {
                $expectedCaps[] = $role . ':' . $capName;
            }
        }
        if ( $caps !== $expectedCaps ) {
            throw new \Exception( 'additive cap sequence mismatch: ' . json_encode( $caps ) );
        }

        if ( ( $GLOBALS['sma_boot_options'][ \SMA\Core\Identity\Roles::VERSION_OPTION ] ?? '' ) !== '1.0.0' ) {
            throw new \Exception( 'activation must stamp the version marker' );
        }

        $capsAfter = count( $GLOBALS['sma_boot_role_events'] );
        $plugin->user_roles(); // legacy entry point delegates; marker already current
        if ( count( $GLOBALS['sma_boot_role_events'] ) !== $capsAfter ) {
            throw new \Exception( 'legacy user_roles() must be a no-op while the marker is current' );
        }

        // Seeded commission settings option + flush behavior preserved:
        $seeds = $GLOBALS['sma_boot_options']['representative-product-settings'] ?? null;
        if ( $seeds !== [] ) {
            throw new \Exception( 'activate() must seed the commission settings option exactly as before' );
        }
        if ( empty( $GLOBALS['sma_boot_options']['__flush_rewrite_rules_calls'] ) ) {
            throw new \Exception( 'activate() must still flush rewrite rules' );
        }
    }
}

/* ----------------------------------------------------------------- Run -- */

$classes = [ KernelUnitTests::class, KernelBootRegression::class ];

$allPassed = [];
$allFailed = [];
$total     = 0;

echo "SMA Core Kernel unit tests (Phase 4.1, WP-free)\n";
echo str_repeat( '-', 60 ) . "\n";

foreach ( $classes as $class ) {
    $ref = new \ReflectionClass( $class );
    echo "[{$class}]\n";
    foreach ( $ref->getMethods( \ReflectionMethod::IS_PUBLIC ) as $method ) {
        $name = $method->getName();
        if ( strpos( $name, 'test' ) !== 0 || $method->getDeclaringClass()->getName() !== $class ) {
            continue;
        }
        $total++;
        // Fresh instance per method: test state must not leak across cases.
        $tests = new $class();
        try {
            $tests->{$name}();
            $allPassed[] = $name;
            echo "  [PASS] {$name}\n";
        } catch ( \Throwable $e ) {
            $allFailed[] = [ $name, $e ];
            echo "  [FAIL] {$name}: {$e->getMessage()}\n";
        }
    }
}

echo str_repeat( '-', 60 ) . "\n";
printf( "Passed: %d, Failed: %d, Total: %d\n", count( $allPassed ), count( $allFailed ), $total );

if ( count( $allFailed ) > 0 ) {
    foreach ( $allFailed as $item ) {
        printf( "\nFAIL %s\n", $item[0] );
        echo $item[1]->getTraceAsString() . "\n";
    }
    exit( SMA_KERNEL_EXIT_FAILURE );
}

exit( SMA_KERNEL_EXIT_OK );
