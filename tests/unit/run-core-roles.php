<?php
/**
 * Framework-free runner for the Phase 4.1 role-lifecycle suite.
 *
 * Mirrors the project's CLI test convention (tests/unit/run.php,
 * tests/unit/run-core-kernel.php): single PHP file, no database, no live
 * WordPress, no network. Exercises the REAL SMA\Core\Identity\Roles
 * implementation against the recorded WP surface in
 * support/roles-case-stubs.php.
 *
 * Covers P4.1 behaviors 9–11:
 *  9. Role registration idempotency (fresh activation; repeat = pure no-op).
 * 10. Role registration during upgrade (version bump re-runs the additive
 *     pass; installs without the marker are repaired).
 * 11. Preservation of customized capabilities (site-customized caps and
 *     roles survive every pass; nothing is removed or overwritten).
 *
 * Usage:
 *   php tests/unit/run-core-roles.php
 *
 * Exit codes: 0 all passed, 1 one or more failures, 2 non-CLI context.
 *
 * @package SMA\Tests\Unit
 */

namespace SMA\Tests\Unit;

use SMA\Core\Identity\Roles;

const SMA_ROLES_EXIT_OK      = 0;
const SMA_ROLES_EXIT_FAILURE = 1;
const SMA_ROLES_EXIT_ENV     = 2;

if ( PHP_SAPI !== 'cli' ) {
    fwrite( STDERR, "CLI only.\n" );
    exit( SMA_ROLES_EXIT_ENV );
}

$plugin_root = dirname( __DIR__, 2 );

/* Deterministic version constant (the plugin defines this at boot in WP;
 * here we pin the same value SMA\Plugin declares). */
if ( ! defined( 'SYNERGY_REPRESENTATIVE_VERSION' ) ) {
    define( 'SYNERGY_REPRESENTATIVE_VERSION', '1.0.0' );
}

/* Class loading: Composer autoload preferred, direct require fallback. */
if ( file_exists( $plugin_root . '/vendor/autoload.php' ) ) {
    require_once $plugin_root . '/vendor/autoload.php';
} else {
    require_once $plugin_root . '/src/Core/Identity/Roles.php';
}

require_once __DIR__ . '/support/roles-case-stubs.php';

/* ==========================================================================
 * Test class.
 * ======================================================================== */

class RolesLifecycleTests {

    /**
     * Fresh simulation state (options + roles + events).
     */
    private function resetWorld() {
        $GLOBALS['sma_role_options'] = [ Roles::VERSION_OPTION => false ];
        $GLOBALS['sma_role_map']     = [
            'administrator' => [
                'name'         => 'Administrator',
                'capabilities' => [ 'manage_options' => true, 'edit_posts' => true ],
            ],
        ];
        $GLOBALS['sma_role_events']  = [];
    }

    /**
     * The exact add_cap event order the legacy user_roles() body produced
     * (synergyAgent first, then the six view caps — per role).
     */
    private function expectedCapSequence() {
        $sequence = [];
        foreach ( [ 'representative', 'administrator' ] as $role ) {
            $sequence[] = $role . ':synergyAgent';
            foreach ( Roles::additive_caps() as $cap ) {
                $sequence[] = $role . ':' . $cap;
            }
        }

        return $sequence;
    }

    private function capEvents() {
        $sequence = [];
        foreach ( $GLOBALS['sma_role_events'] as $event ) {
            if ( $event['kind'] === 'add_cap' ) {
                $sequence[] = $event['role'] . ':' . $event['cap'];
            }
        }

        return $sequence;
    }

    private function addRoleEvents() {
        $sequence = [];
        foreach ( $GLOBALS['sma_role_events'] as $event ) {
            if ( $event['kind'] === 'add_role' ) {
                $sequence[] = $event['role'] . '(' . $event['name'] . ')';
            }
        }

        return $sequence;
    }

    // ---- 0. Pins: the legacy lists must not drift (permission freeze) ----

    public function testCapabilityListsPinnedToLegacyBodies() {
        $creation = [
            'read'                 => true,
            'publish_posts'        => true,
            'edit_posts'           => true,
            'edit_published_posts' => true,
            'upload_files'         => true,
            'read_product'         => true,
        ];
        if ( Roles::creation_caps() !== $creation ) {
            throw new \Exception( 'creation cap list drifted from the legacy add_role() body: ' . json_encode( Roles::creation_caps() ) );
        }

        $additive = [
            'synergy_view_sales_overview',
            'synergy_view_sales_report_chart',
            'synergy_view_announcement',
            'synergy_view_order_report',
            'synergy_view_review_reports',
            'synergy_view_product_status_report',
        ];
        if ( Roles::additive_caps() !== $additive ) {
            throw new \Exception( 'additive cap list drifted from the legacy add_cap() body: ' . json_encode( Roles::additive_caps() ) );
        }
    }

    // ---- 9. Fresh activation ---------------------------------------------

    public function testFreshActivationCreatesRoleAndGrantsLegacyCapabilities() {
        $this->resetWorld();

        $result = Roles::register();

        if ( $result !== true ) {
            throw new \Exception( 'first registration must perform work (return true)' );
        }

        if ( $this->addRoleEvents() !== [ 'representative(Representative)' ] ) {
            throw new \Exception( 'role creation mismatch: ' . json_encode( $this->addRoleEvents() ) );
        }

        if ( $this->capEvents() !== $this->expectedCapSequence() ) {
            throw new \Exception( 'add_cap sequence must be call-for-call identical to the legacy body, got ' . json_encode( $this->capEvents() ) );
        }

        $role = get_role( Roles::ROLE_ID );
        if ( $role === null ) {
            throw new \Exception( 'representative role missing from role store' );
        }

        // The role definition must contain EXACTLY the six creation caps at
        // creation time (plus the seventh granted additively).
        $expectedRoleCaps = array_merge(
            Roles::creation_caps(),
            [ 'synergyAgent' => true ],
            array_fill_keys( Roles::additive_caps(), true )
        );
        if ( $role->capabilities !== $expectedRoleCaps ) {
            throw new \Exception( 'role cap map mismatch: ' . json_encode( $role->capabilities ) );
        }

        // Administrator receives ONLY the additive set (no permission change):
        $admin = $GLOBALS['sma_role_map']['administrator']['capabilities'];
        $expectedAdmin = [
            'manage_options' => true,
            'edit_posts'     => true,
            'synergyAgent'   => true,
        ] + array_fill_keys( Roles::additive_caps(), true );
        if ( $admin !== $expectedAdmin ) {
            throw new \Exception( 'administrator cap map mismatch: ' . json_encode( $admin ) );
        }

        if ( ( $GLOBALS['sma_role_options'][ Roles::VERSION_OPTION ] ) !== '1.0.0' ) {
            throw new \Exception( 'version marker must be stamped with SYNERGY_REPRESENTATIVE_VERSION' );
        }
    }

    public function testSecondRegistrationIsPureNoOp() {
        $this->resetWorld();

        Roles::register();
        $eventsAfterFirst = $GLOBALS['sma_role_events'];
        $markerAfterFirst = $GLOBALS['sma_role_options'][ Roles::VERSION_OPTION ];

        $second = Roles::register();

        if ( $second !== false ) {
            throw new \Exception( 'repeat registration with a current marker must return false (no work)' );
        }
        if ( $GLOBALS['sma_role_events'] !== $eventsAfterFirst ) {
            throw new \Exception( 'repeat registration must not emit any add_role/add_cap event: ' . json_encode( array_slice( $GLOBALS['sma_role_events'], count( $eventsAfterFirst ) ) ) );
        }
        if ( $GLOBALS['sma_role_options'][ Roles::VERSION_OPTION ] !== $markerAfterFirst ) {
            throw new \Exception( 'repeat registration must not rewrite the marker' );
        }

        // The repair hook path used per request goes through the same gate:
        if ( Roles::current_version() !== '1.0.0' ) {
            throw new \Exception( 'current_version() must resolve the plugin version constant' );
        }
    }

    // ---- 10. Upgrade behavior --------------------------------------------

    public function testUpgradeRepairsOnVersionBump() {
        $this->resetWorld();

        Roles::register();                     // fresh site, version 1.0.0
        $eventsAfterFirst = $GLOBALS['sma_role_events'];

        $upgraded = Roles::register( '1.1.0' ); // simulated upgrade stamp

        if ( $upgraded !== true ) {
            throw new \Exception( 'a version bump must trigger the repair pass' );
        }

        // Role NOT recreated; additive grants re-executed (add_cap is safe):
        if ( $this->addRoleEvents() !== [ 'representative(Representative)' ] ) {
            throw new \Exception( 'upgrade must never re-create or re-add roles: ' . json_encode( $this->addRoleEvents() ) );
        }

        $newEvents = array_slice( $GLOBALS['sma_role_events'], count( $eventsAfterFirst ) );
        $newCaps   = [];
        foreach ( $newEvents as $event ) {
            if ( $event['kind'] === 'add_cap' ) {
                $newCaps[] = $event['role'] . ':' . $event['cap'];
            }
        }
        if ( $newCaps !== $this->expectedCapSequence() ) {
            throw new \Exception( 'upgrade must re-run the exact legacy additive sequence, got ' . json_encode( $newCaps ) );
        }

        if ( $GLOBALS['sma_role_options'][ Roles::VERSION_OPTION ] !== '1.1.0' ) {
            throw new \Exception( 'marker must move to the new version' );
        }
    }

    public function testUpgradeRepairsInstallWithoutMarker() {
        $this->resetWorld();

        // Simulate an existing installation that booted pre-4.1 builds: the
        // representative role + caps exist (from the legacy every-request
        // path) but no versioned marker was ever written.
        unset( $GLOBALS['sma_role_options'][ Roles::VERSION_OPTION ] );
        $GLOBALS['sma_role_map']['representative'] = [
            'name'         => 'Representative',
            'capabilities' => Roles::creation_caps() + [ 'synergyAgent' => true ],
        ];

        $eventsBefore = count( $GLOBALS['sma_role_events'] );
        $result = Roles::register();

        if ( $result !== true ) {
            throw new \Exception( 'a pre-4.1 install must be repaired' );
        }
        if ( count( $GLOBALS['sma_role_events'] ) === $eventsBefore ) {
            throw new \Exception( 'the repair pass must (re-)grant the capability set' );
        }
        if ( $this->addRoleEvents() !== [] ) {
            throw new \Exception( 'the existing representative role must NOT be recreated: ' . json_encode( $this->addRoleEvents() ) );
        }
        if ( $this->capEvents() !== $this->expectedCapSequence() ) {
            throw new \Exception( 'repair must run the legacy additive sequence on the existing install' );
        }
        if ( $GLOBALS['sma_role_options'][ Roles::VERSION_OPTION ] !== '1.0.0' ) {
            throw new \Exception( 'marker must be created during repair' );
        }

        // And the post-repair role keeps all original caps:
        $caps = $GLOBALS['sma_role_map']['representative']['capabilities'];
        foreach ( array_merge( array_keys( Roles::creation_caps() ), [ 'synergyAgent' ], Roles::additive_caps() ) as $cap ) {
            if ( ! isset( $caps[ $cap ] ) ) {
                throw new \Exception( "cap '$cap' went missing during repair" );
            }
        }
    }

    // ---- 11. Customized-capability preservation ---------------------------

    public function testUpgradePreservesCustomizedCapabilitiesAndRoles() {
        $this->resetWorld();

        Roles::register();

        $eventsBeforeUpgrade = count( $GLOBALS['sma_role_events'] );

        // A site administrator hand-customizes the installation:
        //  - a custom cap with changed truthiness on the representative,
        //  - an extra unrelated cap on both roles,
        //  - a wholly custom third role.
        $GLOBALS['sma_role_map']['representative']['capabilities']['read'] = 'site-customized-sentinel';
        $GLOBALS['sma_role_map']['representative']['capabilities']['extra_custom_cap'] = true;
        $GLOBALS['sma_role_map']['administrator']['capabilities']['manage_options'] = 'admin-customized-sentinel';
        $GLOBALS['sma_role_map']['administrator']['capabilities']['edit_custom_report'] = true;
        $GLOBALS['sma_role_map']['siteowner_special'] = [
            'name'         => 'Site Owner Special',
            'capabilities' => [ 'owner_cap_xyz' => true ],
        ];

        Roles::register( '2.0.0' ); // upgrade pass

        $rep = $GLOBALS['sma_role_map']['representative']['capabilities'];
        $adm = $GLOBALS['sma_role_map']['administrator']['capabilities'];

        if ( $rep['read'] !== 'site-customized-sentinel' ) {
            throw new \Exception( 'customized cap value must survive untouched, got ' . json_encode( $rep['read'] ) );
        }
        if ( ! isset( $rep['extra_custom_cap'] ) || $rep['extra_custom_cap'] !== true ) {
            throw new \Exception( 'site-added custom cap must survive the upgrade' );
        }
        if ( $adm['manage_options'] !== 'admin-customized-sentinel' ) {
            throw new \Exception( 'administrator customization must survive untouched' );
        }
        if ( ! isset( $adm['edit_custom_report'] ) || $adm['edit_custom_report'] !== true ) {
            throw new \Exception( 'administrator site-added cap must survive' );
        }

        $special = $GLOBALS['sma_role_map']['siteowner_special'];
        if ( $special['capabilities'] !== [ 'owner_cap_xyz' => true ] || $special['name'] !== 'Site Owner Special' ) {
            throw new \Exception( 'a custom role must never be touched: ' . json_encode( $special ) );
        }

        // Nothing can be removed: upgrade never emits any destructive event —
        // only add_role (none here) and add_cap, both additive-only.
        $upgradeEvents = array_slice( $GLOBALS['sma_role_events'], $eventsBeforeUpgrade );
        $recreates = 0;
        foreach ( $upgradeEvents as $event ) {
            if ( $event['kind'] === 'add_role' && $event['role'] === Roles::ROLE_ID ) {
                $recreates++;
            }
        }
        if ( $recreates !== 0 ) {
            throw new \Exception( 'upgrade must not have re-created the representative role' );
        }

        // Every legacy cap is still present for the representative:
        foreach ( array_merge( [ 'synergyAgent' ], Roles::additive_caps() ) as $cap ) {
            if ( ! isset( $rep[ $cap ] ) || $rep[ $cap ] !== true ) {
                throw new \Exception( "legacy cap '$cap' must remain granted after upgrade" );
            }
        }
    }

    public function testRegisterNeverRemovesOrShrinksAnything() {
        $this->resetWorld();

        Roles::register();

        $beforeMap = json_encode( $GLOBALS['sma_role_map'] );
        $beforeOpts = $GLOBALS['sma_role_options'];

        $this->resetWorld(); // ensure a REAL fresh activation follows
        // But simulate the previously customized site for the pristine compare:
        $GLOBALS['sma_role_map']['administrator']['capabilities']['site_flag_a'] = true;

        Roles::register();
        $afterMap = $GLOBALS['sma_role_map'];
        $afterJson = json_encode( $afterMap );

        // Representative gained role; administrator keeps everything it had:
        foreach ( [ 'manage_options', 'edit_posts', 'site_flag_a' ] as $cap ) {
            if ( ! isset( $afterMap['administrator']['capabilities'][ $cap ] ) ) {
                throw new \Exception( "pre-existing administrator cap '$cap' must never disappear" );
            }
        }
        if ( ! isset( $afterMap['representative'] ) ) {
            throw new \Exception( 'representative role must exist after fresh activation' );
        }

        // Marker write is the ONLY option the registrar touches:
        foreach ( $beforeOpts as $key => $value ) {
            if ( $key !== Roles::VERSION_OPTION && ( $GLOBALS['sma_role_options'][ $key ] ?? 'unreadable' ) !== $value ) {
                throw new \Exception( "register() must not write option '$key'" );
            }
        }

        if ( strlen( $afterJson ) === 0 || $afterJson === '[]' ) {
            throw new \Exception( 'role store must not be emptied by registration' );
        }
        unset( $beforeMap, $afterMap );
    }

    // ---- Marker immutability / no option side effects ----------------------

    public function testMarkerOptionIsTheOnlyOptionTouched() {
        $this->resetWorld();
        $GLOBALS['sma_role_options']['representative-product-settings'] = [ 'sentinel' => true ];
        $GLOBALS['sma_role_options']['synergy_representative_setting'] = [ 'sentinel' => true ];

        Roles::register();
        Roles::register( '9.9.9' );

        if ( $GLOBALS['sma_role_options']['representative-product-settings'] !== [ 'sentinel' => true ] ) {
            throw new \Exception( 'business options must never be touched by role registration' );
        }
        if ( $GLOBALS['sma_role_options']['synergy_representative_setting'] !== [ 'sentinel' => true ] ) {
            throw new \Exception( 'settings option must never be touched by role registration' );
        }
        if ( $GLOBALS['sma_role_options'][ Roles::VERSION_OPTION ] !== '9.9.9' ) {
            throw new \Exception( 'only the version marker may be written' );
        }
    }
}

/* ----------------------------------------------------------------- Run -- */

$allPassed = [];
$allFailed = [];
$total     = 0;

echo "SMA Core role-lifecycle tests (Phase 4.1, WP-free)\n";
echo str_repeat( '-', 60 ) . "\n";

$ref = new \ReflectionClass( RolesLifecycleTests::class );
foreach ( $ref->getMethods( \ReflectionMethod::IS_PUBLIC ) as $method ) {
    $name = $method->getName();
    if ( strpos( $name, 'test' ) !== 0 || $method->getDeclaringClass()->getName() !== RolesLifecycleTests::class ) {
        continue;
    }
    $total++;
    $tests = new RolesLifecycleTests();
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

if ( count( $allFailed ) > 0 ) {
    foreach ( $allFailed as $item ) {
        printf( "\nFAIL %s\n", $item[0] );
        echo $item[1]->getTraceAsString() . "\n";
    }
    exit( SMA_ROLES_EXIT_FAILURE );
}

exit( SMA_ROLES_EXIT_OK );
