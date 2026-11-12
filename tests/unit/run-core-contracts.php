<?php
/**
 * Framework-free runner for the Phase 4.4 General Contract Foundations
 * suite.
 *
 * Mirrors the project's CLI test convention: single CLI PHP file, no
 * database, no live WordPress, no network. Exercises the REAL production
 * contract classes (SMA\Core\Contracts\*) plus real-plugin boot/identity/
 * event regression through support/kernel-boot-stubs.php.
 *
 * IMPORTANT: this suite deliberately does NOT test activation/deactivation
 * orchestration — none exists yet (no Module Manager in P4.4). Lifecycle
 * coverage here is contract-level vocabulary + transition validation only.
 *
 * Covers the P4.4 spec behaviors 1–15 (see test methods).
 *
 * Usage:
 *   php tests/unit/run-core-contracts.php
 *
 * Exit codes: 0 all passed, 1 one or more failures, 2 non-CLI context.
 *
 * @package SMA\Tests\Unit
 */

namespace SMA\Tests\Unit;

use SMA\Core\Contracts\ApiMetadata;
use SMA\Core\Contracts\ContractValidated;
use SMA\Core\Contracts\ContractValidator;
use SMA\Core\Contracts\ExtensionProviderInterface;
use SMA\Core\Contracts\FrontendMetadata;
use SMA\Core\Contracts\MigrationOwnership;
use SMA\Core\Contracts\MigratableModuleInterface;
use SMA\Core\Contracts\ModuleDependency;
use SMA\Core\Contracts\ModuleId;
use SMA\Core\Contracts\ModuleInterface;
use SMA\Core\Contracts\ModuleLifecycle;
use SMA\Core\Contracts\ModuleManifest;
use SMA\Core\Contracts\ModuleVersion;
use SMA\Core\Contracts\ModuleVersionConstraint;
use SMA\Core\Contracts\ServiceRegistrationInterface;

const SMA_CONTRACTS_EXIT_OK      = 0;
const SMA_CONTRACTS_EXIT_FAILURE = 1;
const SMA_CONTRACTS_EXIT_ENV     = 2;

if ( PHP_SAPI !== 'cli' ) {
    fwrite( STDERR, "CLI only.\n" );
    exit( SMA_CONTRACTS_EXIT_ENV );
}

$plugin_root = dirname( __DIR__, 2 );
require_once $plugin_root . '/vendor/autoload.php';
require_once __DIR__ . '/support/kernel-boot-stubs.php';

/* ==========================================================================
 * Test doubles: a MINIMAL contract-conformant module and variants.
 * ======================================================================== */

class FakeExtensionProvider implements ExtensionProviderInterface {

    public $points = [];

    public function __construct( $points ) {
        $this->points = $points;
    }

    public function extensionPoints() {
        return $this->points;
    }
}

class FakeServiceRegistration implements ServiceRegistrationInterface {

    public $registered = [];

    public function registerServices( $registry ) {
        $this->registered[] = $registry;
    }
}

class FakeMigrationOwnershipHolder implements MigratableModuleInterface {

    public $ownership;

    public function __construct( MigrationOwnership $ownership = null ) {
        $this->ownership = $ownership;
    }

    public function migrationOwnership() {
        return $this->ownership;
    }
}

class FakeModule implements ModuleInterface {

    private $manifest;

    public function __construct( ModuleManifest $manifest = null ) {
        if ( $manifest === null ) {
            $manifest = new ModuleManifest(
                new ModuleId( 'reports.sales' ),
                'Sales Reports',
                '1.0.0',
                ModuleManifest::TYPE_CONTENT,
                [ new ModuleDependency( 'summary.charting', '^1.0.0' ) ],
                'Sales overview screens'
            );
        }
        $this->manifest = $manifest;
    }

    public function manifest() {
        return $this->manifest;
    }

    public function providesServices() {
        return new FakeServiceRegistration();
    }

    public function providesExtensionPoints() {
        return new FakeExtensionProvider( [
            'reports.weekly' => function () {
                return 'report-payload';
            },
        ] );
    }

    public function eventSubscriptions() {
        // Zero-subscription module: a null deliverable is contract-legal.
        return null;
    }

    public function migrationOwnership() {
        return new FakeMigrationOwnershipHolder(
            new MigrationOwnership( 'reports_sales', 'reports.sales', '1.0.0' )
        );
    }
}

class ContractTests {

    // ---- 1. Valid module metadata -----------------------------------------

    public function testValidManifestAndMetadataRoundTrip() {
        $manifest = new ModuleManifest(
            new ModuleId( 'reports.sales' ),
            'Sales Reports',
            new ModuleVersion( '1.2.0' ),
            ModuleManifest::TYPE_CONTENT,
            [
                new ModuleDependency( 'summary.charting', '^1.4.0' ),
                new ModuleDependency( 'billing.core', '~0.9.1' ),
            ],
            'Overview screens for weekly sales.',
            new ApiMetadata( 'reports.sales', 'reports/v1', [ '/sales/weekly', '/sales/export' ] ),
            new FrontendMetadata( 'reports.sales', 'reports-overview', [ 'screens/overview.js', 'screens/topbar.css', 'shared/tables.js' ], true, 'manage_options' ),
            new MigrationOwnership( 'reports_sales', 'reports.sales', '1.2.0', 'optin tables only' )
        );

        $module = new FakeModule( $manifest );
        if ( $module->manifest() !== $manifest ) {
            throw new \Exception( 'a module must expose the same manifest object' );
        }
        if ( $manifest->id()->value() !== 'reports.sales' ) {
            throw new \Exception( 'identity lost' );
        }
        if ( $manifest->version()->minor() !== 2 ) {
            throw new \Exception( 'version lost' );
        }
        if ( count( $manifest->dependencies() ) !== 2 ) {
            throw new \Exception( 'dependencies lost' );
        }
        if ( $manifest->api()->namespace() !== 'reports/v1'
            || $manifest->frontend()->mountPoint() !== 'reports-overview'
            || $manifest->migrations()->dataKey() !== 'reports_sales' ) {
            throw new \Exception( 'metadata lost' );
        }
        if ( $manifest->api()->owner()->equals( new ModuleId( 'reports.sales' ) ) !== true ) {
            throw new \Exception( 'metadata owner lost' );
        }

        $validated = ( new ContractValidator() )->validateModule( $module );
        if ( ! $validated->isValid() ) {
            throw new \Exception( 'a conformant module must validate: ' . json_encode( $validated->errors() ) );
        }
    }

    // ---- 2. Invalid identifiers ----------------------------------------------

    public function testInvalidIdentifiersFailSafely() {
        foreach ( [
            '', null, 4711,
            'Reports',                      // upper case
            'rep',                          // too short? 'rep' is fine... see below
            'reports',                      // single segment → must fail (2+ segments required)
            '.reports.sales',               // leading separator
            'reports..sales',               // empty segment
            'reports.-x',                   // invalid segment start
            'reports.sales!',               // bad char
            'https://evil',                 // not an identifier shape
            str_repeat( 'a.0123456789', 10 ), // > 96 chars
        ] as $bad ) {
            try {
                new ModuleId( $bad );
                throw new \Exception( 'invalid identifier accepted: ' . json_encode( $bad ) );
            } catch ( \InvalidArgumentException $e ) {
                // expected; 'rep' case: 3 chars, 1 segment → the pattern
                // requires 2+ segments, so single segments explode here.
            }
        }

        // Sanity: exactly-at-limits ids are fine.
        $ok = new ModuleId( 'a.b' ); // 3 chars, 2 segments
        if ( $ok->owner() !== 'a' ) {
            throw new \Exception( 'shortest valid id must parse' );
        }
    }

    // ---- 3. Invalid versions ------------------------------------------------------

    public function testInvalidVersionsFailSafely() {
        foreach ( [
            '', null, 4711,
            '1.2',            // incomplete
            '1.2.3.4',        // too many parts
            '01.2.3',         // leading zero
            '1.02.3',         // leading zero
            '1.2.03',         // leading zero
            'v1.2.3',         // prefix refused
            '1.2.3 ',         // whitespace refused
            '1.2.3-',         // dangling prerelease separator
            '1.2.3-©',        // invalid prerelease char
        ] as $bad ) {
            try {
                new ModuleVersion( $bad );
                throw new \Exception( 'invalid version accepted: ' . json_encode( $bad ) );
            } catch ( \InvalidArgumentException $e ) {
                // fail-safe
            }
        }

        // Version compare semantics are deterministic (documented).
        $a = new ModuleVersion( '1.2.3' );
        $b = new ModuleVersion( '1.10.0' );
        if ( $a->compareTo( $b ) !== -1 ) {
            throw new \Exception( '1.2.3 < 1.10.0 must compare numerically, not lexicographically' );
        }
        if ( ( new ModuleVersion( '0.0.1-x' ) )->compareTo( new ModuleVersion( '0.0.1' ) ) !== -1 ) {
            throw new \Exception( 'a prerelease must sort below its release' );
        }
        if ( ( new ModuleVersion( '1.0.0' ) )->compareTo( new ModuleVersion( '1.0.0' ) ) !== 0 ) {
            throw new \Exception( 'equal versions compare 0' );
        }
    }

    // ---- 4. Invalid dependencies --------------------------------------------

    public function testInvalidDependenciesFailSafely() {
        // Malformed constraint syntax.
        foreach ( [ '', '.5', '^1', '>=1.2.3.4', '==1.2.3', '<=~1.2.3', '1.2.3-' ] as $badConstraint ) {
            $module = 'not-needed';
            try {
                new ModuleDependency( 'outer.module', $badConstraint );
                $module = 'accepted';
                throw new \Exception( 'invalid constraint syntax accepted: ' . json_encode( $badConstraint ) );
            } catch ( \InvalidArgumentException $e ) {
                if ( $module === 'accepted' ) {
                    throw new \Exception( 'unreachable branch' );
                }
            }
        }

        // Dependency entry of the wrong type in a manifest.
        foreach ( [ 'outer.module-x', null, 42, [] ] as $badEntry ) {
            try {
                new ModuleManifest(
                    new ModuleId( 'core.test' ),
                    'Test',
                    '1.0.0',
                    ModuleManifest::TYPE_SERVICE,
                    [ $badEntry ]
                );
                throw new \Exception( 'invalid dependency entry accepted: ' . json_encode( $badEntry ) );
            } catch ( \InvalidArgumentException $e ) {
                // fail-safe
            }
        }

        // Wrong-shape dependency id is caught directly.
        try {
            new ModuleDependency( 'Bad-Id.Shape', '^1.0.0' );
            throw new \Exception( 'invalid dependency MODULE ID accepted' );
        } catch ( \InvalidArgumentException $e ) {
            // expected
        }
    }

    // ---- 5. Duplicate dependency declarations ----------------------------------

    public function testDuplicateDependenciesRefused() {
        try {
            new ModuleManifest(
                new ModuleId( 'mail.sender' ),
                'Sender',
                '1.0.0',
                ModuleManifest::TYPE_SERVICE,
                [
                    new ModuleDependency( 'queue.base', '^1.0.0' ),
                    new ModuleDependency( 'queue.base', '^2.0.0' ),
                ]
            );
            throw new \Exception( 'duplicate dependency must be refused' );
        } catch ( \InvalidArgumentException $e ) {
            if ( strpos( $e->getMessage(), 'Duplicate dependency' ) === false ) {
                throw new \Exception( 'duplicate refusal must be explicit: ' . $e->getMessage() );
            }
        }
    }

    // ---- 6. Lifecycle vocabulary validity ---------------------------------------

    public function testLifecycleVocabularyIsClosedAndDocumented() {
        $states = ModuleLifecycle::states();
        sort( $states );

        $expected = [ 'active', 'discovered', 'failed', 'inactive', 'registered', 'unavailable', 'valid' ];
        if ( $states !== $expected ) {
            throw new \Exception( 'lifecycle vocabulary changed silently: ' . json_encode( $states ) );
        }

        foreach ( ModuleLifecycle::states() as $state ) {
            if ( ! ModuleLifecycle::isValid( $state ) ) {
                throw new \Exception( 'every documented state must self-validate: ' . $state );
            }
        }

        foreach ( [ '', null, 4711, 'exploded', 'ACTIVE' ] as $unknown ) {
            if ( ModuleLifecycle::isValid( $unknown ) ) {
                throw new \Exception( 'invalid state accepted: ' . json_encode( $unknown ) );
            }
        }
    }

    // ---- 7. Invalid lifecycle transitions at contract-validation level ----------

    public function testTransitionValidationIsDeterministic() {
        $validator = new ContractValidator();

        // Legal: the documented happy path + recovery edges.
        foreach ( [
            [ ModuleLifecycle::STATE_DISCOVERED, ModuleLifecycle::STATE_VALID ],
            [ ModuleLifecycle::STATE_VALID, ModuleLifecycle::STATE_REGISTERED ],
            [ ModuleLifecycle::STATE_REGISTERED, ModuleLifecycle::STATE_ACTIVE ],
            [ ModuleLifecycle::STATE_ACTIVE, ModuleLifecycle::STATE_INACTIVE ],
            [ ModuleLifecycle::STATE_INACTIVE, ModuleLifecycle::STATE_ACTIVE ],
            [ ModuleLifecycle::STATE_FAILED, ModuleLifecycle::STATE_VALID ],
            [ ModuleLifecycle::STATE_UNAVAILABLE, ModuleLifecycle::STATE_VALID ],
        ] as $pair ) {
            if ( $validator->validateTransition( $pair[0], $pair[1] )->isValid() !== true ) {
                throw new \Exception( "documented transition must be contract-valid: {$pair[0]} -> {$pair[1]}" );
            }
        }

        // Illegal: backwards / cross-state jumps / unknown states.
        foreach ( [
            [ ModuleLifecycle::STATE_ACTIVE, ModuleLifecycle::STATE_DISCOVERED ],
            [ ModuleLifecycle::STATE_DISCOVERED, ModuleLifecycle::STATE_ACTIVE ],
            [ ModuleLifecycle::STATE_VALID, ModuleLifecycle::STATE_ACTIVE ],  // must pass through registration
            [ ModuleLifecycle::STATE_ACTIVE, ModuleLifecycle::STATE_UNAVAILABLE ],
            [ 'unknown-state', ModuleLifecycle::STATE_VALID ],
            [ ModuleLifecycle::STATE_VALID, 'unknown-state' ],
            [ '', '' ],
        ] as $pair ) {
            $result = $validator->validateTransition( $pair[0], $pair[1] );
            if ( $result->isValid() === true ) {
                throw new \Exception( 'this transition must be contract-invalid: ' . json_encode( $pair ) );
            }
        }

        // Malformed transition validation produces typed error codes.
        $result = $validator->validateTransition( 'nope', 'done' );
        $codes  = $result->errorCodes();
        if ( $codes !== [ ContractValidator::ERR_LIFECYCLE_STATE, ContractValidator::ERR_LIFECYCLE_STATE ] ) {
            throw new \Exception( 'unknown states need two typed errors: ' . json_encode( $codes ) );
        }

        $result2 = $validator->validateTransition( ModuleLifecycle::STATE_ACTIVE, ModuleLifecycle::STATE_REGISTERED );
        if ( $result2->errorCodes() !== [ ContractValidator::ERR_LIFECYCLE_TRANSITION ] ) {
            throw new \Exception( 'illegal transition needs the typed transition error: ' . json_encode( $result2->errorCodes() ) );
        }
    }

    // ---- 8. Service contract conformance ---------------------------------------

    public function testServiceRegistrationContractConformance() {
        $module = new FakeModule();

        $services = $module->providesServices();
        if ( ! $services instanceof ServiceRegistrationInterface ) {
            throw new \Exception( 'services deliverable must implement the registration contract' );
        }

        // A Module-Manager-owned registry (never the raw Core container):
        // the contract registers only through add() with id+factory+depends.
        $record    = null;
        $registryStub = new class( $record ) {
            private $record;

            public function __construct( &$record ) {
                $this->record = &$record;
            }

            public function add( $id, $factory, array $depends = [] ) {
                $this->record = [ $id, $factory, $depends ];
            }
        };
        $services->registerServices( $registryStub );
        if ( $record === null ) {
            // The fake registers nothing — verify via an anonymous conformant
            // registrant that the registry path really reached add() once.
            $services2 = new class() implements ServiceRegistrationInterface {
                public function registerServices( $registry ) {
                    $registry->add( 'mail.sender.transports', function () {
                        return 'service-instance';
                    }, [ 'queue.base' ] );
                }
            };
            $services2->registerServices( $registryStub );
        }
        if ( $record === null || $record[0] !== 'mail.sender.transports' ) {
            throw new \Exception( 'registry hook must record the add id: ' . json_encode( $record ) );
        }
        if ( ! is_callable( $record[1] ) || $record[2] !== [ 'queue.base' ] ) {
            throw new \Exception( 'registry hook must carry factory + dependencies verbatim' );
        }

        // A manifest whose deliverable is the WRONG TYPE is flagged.
        $broker = new class() implements ModuleInterface {
            public function manifest() {
                return new ModuleManifest( 'a.a', 'A', '1.0.0', ModuleManifest::TYPE_SERVICE );
            }
            public function providesServices() {
                return 'not-a-registration-object'; // wrong
            }
            public function providesExtensionPoints() {
                return null;
            }
            public function eventSubscriptions() {
                return null;
            }
            public function migrationOwnership() {
                return null;
            }
        };
        $result = ( new ContractValidator() )->validateModule( $broker );
        if ( in_array( ContractValidator::ERR_DELIVERABLE_TYPE, $result->errorCodes(), true ) !== true ) {
            throw new \Exception( 'non-contract deliverable must be flagged: ' . json_encode( $result->errors() ) );
        }
    }

    // ---- 9. Extension-point contract conformance ---------------------------------

    public function testExtensionPointContractConformance() {
        $validator = new ContractValidator();

        $module = new class() implements ModuleInterface {
            public function manifest() {
                static $m = null;
                if ( $m === null ) {
                    $m = new ModuleManifest( 'b.b', 'B', '1.0.0', ModuleManifest::TYPE_CONTENT );
                }

                return $m;
            }
            public function providesServices() {
                return null;
            }
            public function providesExtensionPoints() {
                return new FakeExtensionProvider( [
                    'reports.export' => function () {
                        return 'ok';
                    },
                ] );
            }
            public function eventSubscriptions() {
                return null;
            }
            public function migrationOwnership() {
                return null;
            }
        };

        $result = $validator->validateModule( $module );
        if ( ! $result->isValid() ) {
            throw new \Exception( 'conforming extension table must validate: ' . json_encode( $result->errors() ) );
        }

        // Bad extension-point NAME shape (not the ModuleId word pattern) is
        // flagged with the typed code.
        $byName = new class() implements ModuleInterface {
            public function manifest() {
                static $m = null;
                if ( $m === null ) {
                    $m = new ModuleManifest( 'c.c', 'C', '1.0.0', ModuleManifest::TYPE_SERVICE );
                }

                return $m;
            }
            public function providesServices() {
                return null;
            }
            public function providesExtensionPoints() {
                return new FakeExtensionProvider( [
                    'reports CLICKME' => function () {
                    }, // illegal name chars
                ] );
            }
            public function eventSubscriptions() {
                return null;
            }
            public function migrationOwnership() {
                return null;
            }
        };
        $res2 = $validator->validateModule( $byName );
        if ( ! in_array( ContractValidator::ERR_EXTENSION_ID, $res2->errorCodes(), true ) ) {
            throw new \Exception( 'bad extension id must be flagged: ' . json_encode( $res2->errors() ) );
        }

        // Non-callable handler is flagged.
        $noLead = new class() implements ModuleInterface {
            private $stableManifest;

            public function __construct() {
                $this->stableManifest = new ModuleManifest( 'd.d', 'D', '1.0.0', ModuleManifest::TYPE_DATA );
            }
            public function manifest() {
                return $this->stableManifest;
            }
            public function providesServices() {
                return null;
            }
            public function providesExtensionPoints() {
                return new FakeExtensionProvider( [ 'reports.render' => 'never-callable' ] );
            }
            public function eventSubscriptions() {
                return null;
            }
            public function migrationOwnership() {
                return null;
            }
        };
        $res3 = $validator->validateModule( $noLead );
        if ( ! in_array( ContractValidator::ERR_EXTENSION_TABLE, $res3->errorCodes(), true ) ) {
            throw new \Exception( 'non-callable extension must be flagged: ' . json_encode( $res3->errors() ) );
        }
    }

    // ---- 10. Migration ownership metadata ----------------------------------------

    public function testMigrationOwnershipMetadata() {
        $ownership = new MigrationOwnership(
            'reports_tables',
            new ModuleId( 'reports.sales' ),
            new ModuleVersion( '1.2.0' ),
            'schema note'
        );

        if ( $ownership->dataKey() !== 'reports_tables'
            || $ownership->owner()->value() !== 'reports.sales'
            || $ownership->schemaVersion()->patch() !== 0
            || $ownership->compatibilityNote() !== 'schema note' ) {
            throw new \Exception( 'migration metadata lost: ' . json_encode( $ownership ) );
        }

        // Invalid data keys fail safely.
        foreach ( [ '', 'Reports_Tables', 'reports-tables', 'a.b.c', str_repeat( 'x', 65 ) ] as $badKey ) {
            try {
                new MigrationOwnership( $badKey, 'reports.sales', '1.0.0' );
                throw new \Exception( 'invalid migration data key accepted: ' . json_encode( $badKey ) );
            } catch ( \InvalidArgumentException $e ) {
                // fail-safe
            }
        }

        // Wrong-owner metadata attached to a manifest is refused at
        // manifest composition (prevents metadata crossing modules).
        $mismatch = new MigrationOwnership( 'foreign_key', 'other.module', '1.0.0' );
        try {
            new ModuleManifest(
                new ModuleId( 'reports.sales' ),
                'Reports',
                '1.0.0',
                ModuleManifest::TYPE_DATA,
                [],
                '',
                null,
                null,
                $mismatch
            );
            throw new \Exception( 'cross-module migration ownership must be refused' );
        } catch ( \InvalidArgumentException $e ) {
            if ( strpos( $e->getMessage(), 'owner' ) === false ) {
                throw new \Exception( 'refusal must explain the ownership rule: ' . $e->getMessage() );
            }
        }

        // Module-level validator cross-checks MIS-owned deliverables too.
        $ownerModule = new class() implements ModuleInterface {
            public function manifest() {
                return new ModuleManifest(
                    new ModuleId( 'reports.sales' ),
                    'Reports',
                    '1.1.0',
                    ModuleManifest::TYPE_DATA
                );
            }
            public function providesServices() {
                return null;
            }
            public function providesExtensionPoints() {
                return null;
            }
            public function eventSubscriptions() {
                return null;
            }
            public function migrationOwnership() {
                return new FakeMigrationOwnershipHolder(
                    new MigrationOwnership( 'reports_tables', 'other.module', '1.0.0' )
                );
            }
        };
        $res = ( new ContractValidator() )->validateModule( $ownerModule );
        if ( ! in_array( ContractValidator::ERR_MIGRATION_OWNER_MISMATCH, $res->errorCodes(), true ) ) {
            throw new \Exception( 'mis-owned migration deliverable must be flagged: ' . json_encode( $res->errors() ) );
        }
    }

    // ---- 11. API metadata validation -------------------------------------------------

    public function testApiMetadataValidation() {
        $api = new ApiMetadata( 'reports.sales', 'reports/v2', [ '/sales/weekly', '/export/csv' ] );
        if ( $api->namespace() !== 'reports/v2' || $api->routes() !== [ '/sales/weekly', '/export/csv' ] ) {
            throw new \Exception( 'api metadata lost' );
        }

        // Namespace shape + reserved prefixes + route shape fail safe.
        foreach ( [ '', 'reports', 'reports/v', 'REPORTS/v1', 'reports /v1', 'reports/x' ] as $badNs ) {
            try {
                new ApiMetadata( 'reports.sales', $badNs, [] );
                throw new \Exception( 'invalid API namespace accepted: ' . json_encode( $badNs ) );
            } catch ( \InvalidArgumentException $e ) {
                // fail-safe
            }
        }

        foreach ( [ 'sma-admin/v9', 'core/v1', 'wp/v2' ] as $ownedNamespace ) {
            try {
                new ApiMetadata( 'reports.sales', $ownedNamespace, [] );
                throw new \Exception( 'reserved API namespace accepted: ' . json_encode( $ownedNamespace ) );
            } catch ( \InvalidArgumentException $e ) {
                if ( strpos( $e->getMessage(), 'Reserved' ) === false ) {
                    throw new \Exception( 'reserved refusal must be explicit: ' . $e->getMessage() );
                }
            }
        }

        foreach ( [ '/A', 'no-slash', '//double', '/trailing/', '/has spaces', '/Esc../', '/too-long' . str_repeat( 'x', 100 ) ] as $badRoute ) {
            try {
                new ApiMetadata( 'reports.sales', 'reports/v1', [ $badRoute ] );
                throw new \Exception( 'invalid route path accepted: ' . json_encode( $badRoute ) );
            } catch ( \InvalidArgumentException $e ) {
                // fail-safe
            }
        }

        // Route ceiling is a contract (max 32), fail-safe refusal.
        $routes = [];
        for ( $i = 0; $i < ApiMetadata::MAX_ROUTES + 1; $i++ ) {
            $routes[] = '/route-' . $i;
        }
        try {
            new ApiMetadata( 'reports.sales', 'reports/v1', $routes );
            throw new \Exception( 'route ceiling refused at construction' );
        } catch ( \InvalidArgumentException $e ) {
            // expected
        }

        // Cross-module owner attach refuses.
        try {
            new ModuleManifest(
                new ModuleId( 'other.other' ),
                'Other',
                '1.0.0',
                ModuleManifest::TYPE_CONTENT,
                [],
                '',
                new ApiMetadata( 'reports.sales', 'reports/v1', [] )
            );
            throw new \Exception( 'api metadata with foreign owner must be refused' );
        } catch ( \InvalidArgumentException $e ) {
            // expected
        }
    }

    // ---- 12. Frontend metadata validation ---------------------------------------------

    public function testFrontendMetadataValidation() {
        $fe = new FrontendMetadata( 'reports.sales', 'sales-overview', [
            'screens/overview.js',
            'screens/topbar.css',
            'shared/tables.js',
        ], true, 'manage_options' );

        if ( $fe->mountPoint() !== 'sales-overview'
            || $fe->assets() !== [ 'screens/overview.js', 'screens/topbar.css', 'shared/tables.js' ]
            || $fe->requiresLogin() !== true
            || $fe->capability() !== 'manage_options' ) {
            throw new \Exception( 'frontend metadata lost: ' . json_encode( $fe ) );
        }

        foreach ( [ '', 'A-Bad', 'has space', 'ünicode', 'a', self::class . '\\x' ] as $badMount ) {
            try {
                new FrontendMetadata( 'reports.sales', $badMount, [] );
                throw new \Exception( 'invalid mount point accepted: ' . json_encode( $badMount ) );
            } catch ( \InvalidArgumentException $e ) {
                // fail-safe
            }
        }

        // Traversal and absolute escapes must ALWAYS be refused.
        foreach ( [ '../escape.js', '/absolute.js', 'a/../../shell.js', 'A:x\\windows.js', 'screens/./x.js', 'shell.php' ] as $badAsset ) {
            try {
                new FrontendMetadata( 'reports.sales', 'sales-overview', [ $badAsset ] );
                throw new \Exception( 'traversal/invalid asset accepted: ' . json_encode( $badAsset ) );
            } catch ( \InvalidArgumentException $e ) {
                // fail-safe
            }
        }

        // Capability hints stay shape-clean (no spaces/cap arrays).
        foreach ( [ 'manage options', 'ALL_CAPS_LOWER_X', 'cap!bad' ] as $badCap ) {
            try {
                new FrontendMetadata( 'reports.sales', 'sales-overview', [], false, $badCap );
                throw new \Exception( 'invalid capability hint accepted: ' . json_encode( $badCap ) );
            } catch ( \InvalidArgumentException $e ) {
                // fail-safe
            }
        }
    }

    // ---- 13. Invalid metadata fail-safe behavior ---------------------------------------

    public function testInvalidMetadataNeverProducesHalfObjects() {
        // Display-name, type, description breaches are all refused.
        $attempts = [
            function () {
                return new ModuleManifest( 'x.x', '', '1.0.0', ModuleManifest::TYPE_SERVICE );
            },
            function () {
                return new ModuleManifest( 'x.x', str_repeat( 'n', 81 ), '1.0.0', ModuleManifest::TYPE_SERVICE );
            },
            function () {
                return new ModuleManifest( 'x.x', 'Name', '1.0.0', 'not-in-vocabulary' );
            },
            function () {
                return new ModuleManifest( 'x.x', 'Name', '1.0.0', ModuleManifest::TYPE_CONTENT, [], str_repeat( 'd', 201 ) );
            },
        ];

        foreach ( $attempts as $i => $attempt ) {
            try {
                $attempt();
                throw new \Exception( 'invalid manifest accepted at attempt ' . $i );
            } catch ( \InvalidArgumentException $e ) {
                // fail-safe
            }
        }

        // Validator result has NO mutation surface and no success by default:
        $validator = new ContractValidator();
        $empty = $validator->validateTransition( 'nope', 'active' );
        if ( $empty->isValid() ) {
            throw new \Exception( 'invalid transition must not self-report successful' );
        }
        if ( $empty->manifest() !== null ) {
            throw new \Exception( 'transition validation must not fabricate a manifest' );
        }

        // A conformant validator result carries the original manifest.
        $module = new FakeModule();
        $result = $validator->validateModule( $module );
        if ( $result->manifest() !== $module->manifest() || ! $result->isValid() ) {
            throw new \Exception( 'manifest identity not preserved on validation result' );
        }
    }

    // ---- 14. No financial vocabulary leakage -------------------------------------------

    public function testNoFinancialVocabularyInContracts() {
        // STRICT P4.4 financial boundary: the contract domain must stay
        // free of commission/ledger/payment/settlement vocabulary AND the
        // provisional flat/percentage tokens (surface needs owner signoff).
        // 'percent' family matched with word boundaries to avoid unrelated
        // substrings, etc. Scans EVERY file under src/Core/Contracts.
        $forbidden = [
            '/commission/i',
            '/payout/i',
            '/settlement/i',
            '/\bledger\b/i',
            '/\bflat\b/i',
            '/percentage/i',
            '/\bpercent(?:age)?\b/i',
            '/\bfixed[_\- ]?fee\b/i',
        ];

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator( $this->contractsDir, \FilesystemIterator::SKIP_DOTS ),
            \RecursiveIteratorIterator::LEAVES_ONLY
        );

        $scanned = 0;
        foreach ( $iterator as $fileInfo ) {
            if ( ! $fileInfo->isFile() || $fileInfo->getExtension() !== 'php' ) {
                continue;
            }
            $scanned++;
            $contents = file_get_contents( $fileInfo->getPathname() );
            if ( $contents === false ) {
                throw new \Exception( 'contracts file unreadable: ' . $fileInfo->getPathname() );
            }
            foreach ( $forbidden as $pattern ) {
                if ( preg_match_all( $pattern, $contents, $m ) > 0 ) {
                    throw new \Exception(
                        sprintf(
                            'financial vocabulary leaked into %s via pattern %s: %s',
                            $fileInfo->getPathname(),
                            $pattern,
                            json_encode( $m[0] )
                        )
                    );
                }
            }
        }

        if ( $scanned < 14 ) {
            throw new \Exception( 'contract scan must cover all contract files, scanned ' . $scanned );
        }
    }

    private $contractsDir;

    public function __construct() {
        $this->contractsDir = dirname( __DIR__, 2 ) . '/src/Core/Contracts';
    }

    // ---- 15. Kernel and Event regression -------------------------------------------------

    public function testKernelServicesAndEventSystemUnchanged() {
        // Real-plugin boot: EXACT 16 services, all healthy. P4.4 added no
        // contract service (contracts are value objects — Kernel untouched);
        // P4.5 appended the Module Manager (core.modules, depends on
        // core.events); P4.6 appended the Financial Engine (core.financial,
        // depends on core.access + core.events); P4.7 appended the
        // Notification Engine as the one newest Core service
        // (core.notifications, depends on core.events).
        $GLOBALS['sma_boot_options'] = [];
        $GLOBALS['sma_boot_hooks']   = [];
        $GLOBALS['sma_boot_role_map']    = [
            'administrator' => [
                'name'         => 'Administrator',
                'capabilities' => [ 'manage_options' => true ],
            ],
        ];
        $GLOBALS['sma_boot_role_events'] = [];

        $plugin = new \SMA\Plugin();
        $kernel = $plugin->kernel();
        $result = $kernel->boot();

        if ( ! $result->ok() || ! $result->isComplete() ) {
            throw new \Exception( 'real plugin boot must stay healthy after P4.4: ' . json_encode( [ $result->failed(), $result->blocked() ] ) );
        }

        $ids = $kernel->container()->ids();
        if ( $ids !== [
            'representative.admin', 'representative.dashboard', 'representative.products',
            'representative.ajax', 'representative.withdraw',
            'management.updateproduct', 'management.updateproductbybot',
            'adminapp.rest_api', 'adminapp.assets',
            'core.identity', 'core.access', 'core.events',
            'core.modules',
            'core.financial',
            'core.notifications',
        ] ) {
            throw new \Exception( 'P4.7 must append exactly one service (core.notifications): ' . json_encode( $ids ) );
        }

        // Event contract still dispatches and still does not influence auth.
        $events = $kernel->container()->get( 'core.events' );
        $res    = $events->dispatch( new \SMA\Core\Events\GenericEvent( 'contract.test.probe', [] ) );
        if ( ! $res instanceof \SMA\Core\Events\EventResult || ! $res->notificationSuccessful() ) {
            throw new \Exception( 'event dispatch must stay healthy: ' . json_encode( $res ? $res->failed() : [ get_class( $res ) ] ) );
        }

        $access = $kernel->container()->get( 'core.access' );
        $dec    = $access->requireCapability( 'manage_options' );
        if ( $dec->status() !== \SMA\Core\Access\AccessDecision::STATUS_UNAUTHENTICATED ) {
            throw new \Exception( 'identity contract changed: ' . $dec->status() );
        }
        $events->dispatch( new \SMA\Core\Events\GenericEvent( 'contract.test.elevation', [ 'manage_options' => true ] ) );
        if ( $access->requireCapability( 'manage_options' )->status() !== \SMA\Core\Access\AccessDecision::STATUS_UNAUTHENTICATED ) {
            throw new \Exception( 'events must still not influence authorization' );
        }
    }
}

/* ----------------------------------------------------------------- Run -- */

$allPassed = [];
$allFailed = [];
$total     = 0;

echo "SMA Core contract foundations tests (Phase 4.4, WP-free)\n";
echo str_repeat( '-', 60 ) . "\n";

$ref = new \ReflectionClass( ContractTests::class );
foreach ( $ref->getMethods( \ReflectionMethod::IS_PUBLIC ) as $method ) {
    $name = $method->getName();
    if ( strpos( $name, 'test' ) !== 0 || $method->getDeclaringClass()->getName() !== ContractTests::class ) {
        continue;
    }
    $total++;
    $tests = new ContractTests();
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
    exit( SMA_CONTRACTS_EXIT_FAILURE );
}

exit( SMA_CONTRACTS_EXIT_OK );
