<?php

namespace SMA;

use WP_Roles;
use SMA\Management\UpdateProductApi;
use SMA\Management\UpdateProductByBotApi;
use SMA\Core\Plugin\Kernel;
use SMA\Core\Identity\Roles;
use SMA\Core\Identity\CurrentUser;
use SMA\Core\Access\AccessManager;
use SMA\Core\Access\ClientOrderOwnershipResolver;
use SMA\Core\Access\VendorProductOwnershipResolver;
use SMA\Core\Events\EventDispatcher;
use SMA\Core\Modules\ModuleManager;
use SMA\Core\Financial\FinancialEngine;
use SMA\Core\Financial\Durable\FinancialDurableLedger;
use SMA\Core\Financial\Durable\FinancialJournalLedger;
use SMA\Core\Financial\Durable\FinancialJournalRecovery;
use SMA\Core\Financial\Durable\FinancialSchemaInstaller;
use SMA\Core\Financial\Durable\FinancialWpDbAdapter;
use SMA\Core\Notifications\NotificationEngine;
use SMA\Core\Notifications\Durable\NotificationRuntime;
use SMA\Core\Notifications\Durable\NotificationSchemaInstaller;
use SMA\Core\Notifications\Durable\WpNotificationStore;
use SMA\Core\Logging\Logger as CoreLogger;
use SMA\Commercial\Shared\CommercialGateway;
use SMA\Commercial\Shared\CommercialRestController;
use SMA\Commercial\Attribution\AttributionModule;
use SMA\Commercial\Attribution\OrderInstrumentation;
use SMA\Commercial\Settlement\SettlementModule;
use SMA\Commercial\Settlement\TestPaymentAdapter;
use SMA\Commercial\Settlement\PaymentGatewaySettings;
use SMA\Commercial\Representatives\RepresentativesModule;
use SMA\Commercial\Affiliates\AffiliatesModule;
use SMA\Commercial\Marketers\MarketersModule;


final class Plugin {

    /**
     * Module version
     *
     * @since 1.0.0
     *
     * @var string
     */
    public $version = '1.0.0';

    /**
     * Class constructor
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function __construct() {
        $this->define_constants();
        $this->includes();
        $this->load_hooks();
        $this->instances();
        // Phase 4.1: role registration is no longer repeated on every
        // request. It happens on ACTIVATION (activate()) and on UPGRADE
        // (this init-timed repair hook, gated by a versioned marker).
        $this->register_role_lifecycle();
    }

    /**
     * Module constants
     *
     * @since 1.0.0
     *
     * @return void
     */
    private function define_constants() {
        define( 'SYNERGY_REPRESENTATIVE_VERSION', $this->version );
        define( 'SYNERGY_REPRESENTATIVE_FILE', __FILE__ );
        define( 'SYNERGY_REPRESENTATIVE_PATH', dirname( SYNERGY_REPRESENTATIVE_FILE ) );
        define( 'SYNERGY_REPRESENTATIVE_INCLUDES', SYNERGY_REPRESENTATIVE_PATH  );
        define( 'SYNERGY_REPRESENTATIVE_URL', plugins_url( '', SYNERGY_REPRESENTATIVE_FILE ) );
        define( 'SYNERGY_REPRESENTATIVE_ASSETS', SYNERGY_REPRESENTATIVE_URL . '/../assets' );
        define( 'SYNERGY_REPRESENTATIVE_VIEWS', SYNERGY_REPRESENTATIVE_PATH . '/../templates' );
        define( 'SYNERGY_REPRESENTATIVE_LANGS', SYNERGY_REPRESENTATIVE_PATH . '/../languages' );
    }

    /**
     * Include module related files
     *
     * @since 1.0.0
     *
     * @return void
     */
    private function includes() {
        require_once SYNERGY_REPRESENTATIVE_INCLUDES . '/functions.php';
        require_once SYNERGY_REPRESENTATIVE_INCLUDES . '/Tarikh.php';
        require_once SYNERGY_REPRESENTATIVE_INCLUDES . '/RepresentativeAdmin.php';
        require_once SYNERGY_REPRESENTATIVE_INCLUDES . '/RepresentativeDashboard.php';
        require_once SYNERGY_REPRESENTATIVE_INCLUDES . '/RepresentativeList.php';
        require_once SYNERGY_REPRESENTATIVE_INCLUDES . '/RepresentativeVerifyList.php';
        require_once SYNERGY_REPRESENTATIVE_INCLUDES . '/RepresentativeProducts.php';
        require_once SYNERGY_REPRESENTATIVE_INCLUDES . '/RepresentativeAjax.php';
        require_once SYNERGY_REPRESENTATIVE_INCLUDES . '/RepresentativeWithdraw.php';
        require_once SYNERGY_REPRESENTATIVE_INCLUDES . '/RepresentativeWithdrawList.php';
        require_once SYNERGY_REPRESENTATIVE_INCLUDES . '/Management/UpdateProductApi.php';
        require_once SYNERGY_REPRESENTATIVE_INCLUDES . '/Management/UpdateProductByBotApi.php';
        // Phase 2: JSON layer for the new React administration application.
        require_once SYNERGY_REPRESENTATIVE_INCLUDES . '/AdminApp/AdminRestApi.php';
        require_once SYNERGY_REPRESENTATIVE_INCLUDES . '/AdminApp/AdminAppAssets.php';
    }

    /**
     * Load hooks for this modules
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function load_hooks() {
        // Activation and Deactivation hook
        add_action( 'init', [ $this, 'localization_setup' ] );
        add_action( 'synergy_activated_module_representative', [ $this, 'activate' ] );
        add_action( 'synergy_deactivated_module_representative', [ $this, 'deactivate' ] );
        add_action( 'woocommerce_flush_rewrite_rules', [ $this, 'flush_rewrite_rules' ] );
        // Phase 7.1-A: idempotent durable financial schema install/repair
        // (marker-gated: full cost runs only until the version matches).
        add_action( 'init', [ $this, 'repair_financial_schema' ], 15 );
        // Phase 8.2: durable Principal schema + controlled P0 bootstrap and
        // legacy mapping. Runs AFTER the financial schema (15) and is
        // marker-gated: one options read per request once complete.
        add_action( 'init', [ $this, 'repair_principal_schema' ], 16 );
        // Phase 9: durable notification schema + approved seed defaults.
        // Marker-gated exactly like the financial/Principal installers.
        add_action( 'init', [ $this, 'repair_notification_schema' ], 17 );
        // Phase 9: asynchronous delivery worker (WP-Cron). The hook itself
        // is inert unless scheduled; scheduling is guarded per request.
        add_action( 'sma_notifications_worker', [ $this, 'run_notification_worker' ], 10 );
        add_action( 'init', [ $this, 'schedule_notification_worker' ], 18 );
        add_action( 'dokan_registration_form_role', array( $this, 'add_representative_checkbox' ) );
        add_action( 'dokan_reg_form_field', array( $this, 'synergy_represetative_form_field' ) );
        add_action( 'wp_enqueue_scripts', [ $this, 'enqueue_scripts' ], 11 );
        //Filters
        add_action( 'admin_enqueue_scripts', [$this, 'synergy_admin_custom_assets']);
        // Test-only local WooCommerce gateway (inert unless the dedicated
        // E2E option is explicitly enabled by the fixture).
        add_filter( 'woocommerce_payment_gateways', static function ( $gateways ) {
            if ( '1' !== (string) get_option( 'sma_e2e_mock_gateway_enabled', '0' ) ) {
                return $gateways;
            }
            if ( class_exists( '\\SMA\\Commercial\\TestSupport\\TestCheckoutGateway' ) ) {
                $gateways[] = 'SMA\\Commercial\\TestSupport\\TestCheckoutGateway';
            }
            return $gateways;
        } );
        add_action(
            'woocommerce_blocks_payment_method_type_registration',
            static function ( $registry ) {
                if ( '1' !== (string) get_option( 'sma_e2e_mock_gateway_enabled', '0' ) ) {
                    return;
                }
                if ( class_exists( '\\SMA\\Commercial\\TestSupport\\TestCheckoutGatewayIntegration' ) ) {
                    $registry->register( new \SMA\Commercial\TestSupport\TestCheckoutGatewayIntegration() );
                }
            }
        );
        add_filter('template_include', [$this, 'synergy_check_template']);
        add_filter('document_title',[$this,'synergy_set_title']);
        //Shortcodes
        add_shortcode('synergy-react-app', [ $this, 'synergy_react_app_shortcode' ]);


    }

    public function synergy_react_app_shortcode() {

        wp_enqueue_style('synergy-calc-css', SYNERGY_REPRESENTATIVE_URL . '/../build/css/widgets/calculator/index.css', '', rand(1, 999999999999), 'screen');
        wp_enqueue_script('synergy-calc-js', SYNERGY_REPRESENTATIVE_URL . '/../build/js/widgets/calculator/index.js', [], rand(1, 999999999999), true);
        $params = array(
            'symbol' => __('$', 'synergy-ma-trans'),
            'message' => __('Synergy Calculator', 'synergy-ma-trans'),
            //'appName' => synergy_get_option( 'app_name', 'synergy_general', 'مدیریت قراردادها' ),
            'appName' => __('Synergy Calculator', 'synergy-ma-trans') . ' - Front',
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'sideBarDefault' => true,
            'translations' => array(
                'welcome' =>  __('Welcome to Synergy Calculator', 'synergy-ma-trans'),
                'missing' =>  __('Your requested page does not exist!', 'synergy-ma-trans'),
                'missing2' => __('No Analyze Data', 'synergy-ma-trans'),
                'welcome3' => __('No Analyze Data', 'synergy-ma-trans'),
                'welcome4' => __('No Analyze Data', 'synergy-ma-trans'),
            ),
        );
        wp_localize_script( 'synergy-calc-js', 'CalculatorSettings', $params );
        /**
         * You can pass in here some data which if you need to have some settings\localization etc for your App,
         * so you'll be able for example generate initial state of your app for Redux, based on some settings provided by WordPress.
         */
        ob_start();
        $settings = array(
            'l18n'       => array(
                'main_title' => 'Hi this is your React app running in WordPress',
            ),
            'some_items' => array( 'lorem ipsum', 'dolor sit amet' ),
        );

       /**

        * data-default-settings passed as an attribute.

        */
       ?>
        <div id="synergy-calculator" class="synergy-calculator my-0 w-[100%] h-[400px] bg-[#0e111f]"  data-default-settings="<?php esc_attr_e( wp_json_encode( $settings ) ); ?>">
			<div class="flex justify-center items-center w-100 h-screen">
				<img src="<?php echo SYNERGY_REPRESENTATIVE_ASSETS . '/images/loader15.gif' ?>" />
			</div>
		</div>
        <?php
        $output = ob_get_contents();
        ob_end_clean();

        return $output;
    }

    /**
     * Core kernel instance booted by instances() (Phase 4.1).
     *
     * @var Kernel|null
     */
    private $kernel = null;

    /**
     * Synergy My Account portal host (Phase 8.2; P8-D4/D5/D7).
     *
     * Constructed after the 16-service kernel boot, NOT as a kernel
     * service: the boot pin (16 services) and the rest_api_init pin (4x)
     * stay untouched. Null until instances() runs.
     *
     * @var Portal\AgentPortal|null
     */
    private $agentPortal = null;

    /**
     * Synergy client portal host (Phase 8.4; P8-D2).
     *
     * Independent of the Representative/Marketer portal so the accepted
     * 8.2/8.3 identity semantics stay byte-for-byte intact. Constructed
     * directly (not as a kernel service); null until instances() runs.
     *
     * @var Portal\ClientPortal|null
     */
    private $clientPortal = null;

    /**
     * Create module related class instances via the Core Kernel (Phase 4.1).
     *
     * The service LIST and instantiation ORDER are preserved verbatim from
     * the pre-kernel implementation: the same nine services are constructed
     * exactly once per request, in this exact order, with the same
     * constructor side effects (hook registrations, default-option seeding).
     * The presentation-facing bootstrap behavior is unchanged; the kernel
     * adds failure isolation (a failing service no longer aborts the whole
     * instances() chain) and testable boot results.
     *
     * @since 1.0.0
     *
     * @return void
     */
    private function instances() {

        $kernel = new Kernel();

        // Registration order == deliberate boot order (not reordered).
        $kernel->register( 'representative.admin', function () {
            return new RepresentativeAdmin();
        } );
        $kernel->register( 'representative.dashboard', function () {
            return new RepresentativeDashboard();
        } );
        $kernel->register( 'representative.products', function () {
            return new RepresentativeProducts();
        } );
        $kernel->register( 'representative.ajax', function () {
            return new RepresentativeAjax();
        } );
        $kernel->register( 'representative.withdraw', function () {
            return new RepresentativeWithdraw();
        } );
        // Required product REST APIs (Phase 1 reconstruction).
        $kernel->register( 'management.updateproduct', function () {
            return new UpdateProductApi();
        } );
        $kernel->register( 'management.updateproductbybot', function () {
            return new UpdateProductByBotApi();
        } );
        // Phase 2: sma-admin/v1 endpoints for the administration app.
        // The resolver closure is lazy: it runs at rest_api_init (after the
        // mandatory boot and commercial wiring) and returns the live
        // enrollment service from the module registry for the admin status
        // route (WP10-2-D02 service-driven lifecycle).
        $kernel->register( 'adminapp.rest_api', function () use ( $kernel ) {
            return new AdminApp\AdminRestApi(
                static function ( $kind ) use ( $kernel ) {
                    try {
                        $modules = $kernel->container()->get( 'core.modules' );
                        if ( ! is_object( $modules ) || ! method_exists( $modules, 'serviceRegistry' ) ) {
                            return null;
                        }
                        if ( 'marketers' === $kind ) {
                            return $modules->serviceRegistry()->get( \SMA\Commercial\Marketers\MarketersModule::SERVICE_ENROLLMENT );
                        }
                        if ( 'affiliates' === $kind ) {
                            return $modules->serviceRegistry()->get( \SMA\Commercial\Affiliates\AffiliatesModule::SERVICE_ENROLLMENT );
                        }
                    } catch ( \Throwable $error ) {
                        unset( $error );
                    }
                    return null;
                }
            );
        } );
        // Phase 2: admin page host + scoped enqueue of the React bundle.
        $kernel->register( 'adminapp.assets', function () {
            return new AdminApp\AdminAppAssets();
        } );

        // Phase 4.2: Identity & Access core. Appended AFTER the nine legacy
        // services so every existing registration position is unchanged.
        // 'core.access' declares its dependency on 'core.identity' — the
        // kernel blocks it (fail-closed semantics) instead of half-booting
        // if identity resolution ever fails.
        $kernel->register( 'core.identity', function () {
            return new CurrentUser();
        } );
        $kernel->register( 'core.access', function () {
            return new AccessManager();
        }, [ 'core.identity' ] );

        // Phase 4.3: Core event system. Mandatory service, appended LAST so
        // every existing position (1–11) stays unchanged. Dependency-free by
        // design: the Core event contract must not be blocked by identity
        // (or any other) failure — a subscriber's own authorization checks
        // use core.access, but notification itself stays authorization-
        // neutral. The dispatcher owns its own 'core.events' logger channel.
        $kernel->register( 'core.events', function () {
            return new EventDispatcher( new CoreLogger( 'core.events' ) );
        } );

        // Phase 4.5: Core Module Manager. Mandatory Core infrastructure for
        // OPTIONAL work modules, appended LAST so every existing position
        // (1–13) stays unchanged; position 14 depends on 'core.events' —
        // the kernel blocks it (fail-closed) instead of half-booting if the
        // event system ever fails. The manager receives the booted P4.3
        // dispatcher and owns its own 'core.modules' logger channel; it
        // never receives the Kernel or Container itself.
        $kernel->register( 'core.modules', function () use ( $kernel ) {
            return new ModuleManager(
                $kernel->container()->get( 'core.events' ),
                null,
                new CoreLogger( 'core.modules' )
            );
        }, [ 'core.events' ] );

        // Phase 4.6: Core Financial Engine. Mandatory Core infrastructure
        // (NOT an optional module), appended LAST so every existing
        // position (1–14) stays unchanged; position 15 depends on
        // 'core.events' (P4.3 publication) and 'core.access' (P4.2
        // authorization on the calling identity) — the kernel blocks it
        // (fail-closed) if either ever fails. The engine receives the
        // already-booted ports through the container and its own
        // 'core.financial' logger channel; it NEVER receives the Kernel
        // or Container themselves.
        //
        // Phase 7.1-A: durable mode wiring. The schema marker option is
        // the enable-gate (one options read per request):
        //   - never installed      → Phase 4.6 in-process mode (unchanged);
        //   - installed & verified → durable mode (claims, attempts,
        //                             terminal records and sequences live
        //                             in the four approved tables);
        //   - installed but BROKEN → the engine FAILS TO BOOT (fail-closed
        //     kernel semantics): once durable operation has begun there is
        //     NO silent fallback to in-process storage (P7.1-A §2.15).
        $kernel->register( 'core.financial', function () use ( $kernel ) {
            $coreLogger = new CoreLogger( 'core.financial' );
            $durable = null;
            $engaged = false;
            $installer = null;
            try {
                $db        = new FinancialWpDbAdapter();
                $installer = new FinancialSchemaInstaller( $db );
                if ( $installer->isInstalled() ) {
                    // Durable mode ENGAGED: from here on there is no
                    // in-process fallback (P7.1-A §2.15).
                    $engaged = true;
                    $durable = new FinancialDurableLedger( $db );
                    $durable->verifyStorage(); // fail-closed on any gap.
                }
            } catch ( \Throwable $e ) {
                if ( $engaged ) {
                    // Durable-selected engine that cannot verify its
                    // storage never half-boots into in-process mode.
                    $coreLogger->log(
                        'error',
                        sprintf( 'Financial durable storage verification failed [%s]', get_class( $e ) ),
                        array( 'operation' => 'core.financial.boot' )
                    );
                    throw $e;
                }
                // Never-installed (or no DB service yet) engines run the
                // unchanged Phase 4.6 in-process mode.
                $coreLogger->log(
                    'warning',
                    sprintf( 'Financial durable mode not active [%s]', get_class( $e ) ),
                    array( 'operation' => 'core.financial.boot' )
                );
                $durable = null;
            }

            // Phase 7.1-B: Journal gate — SEPARATE from the ledger gate.
            // Journal readiness = marker '2' + verified journal storage.
            // A Journal gap NEVER un-engages durable mode and NEVER fails
            // the boot: the engine simply boots without the Journal
            // (D18) and every such condition is observable in the log.
            $journal = null;
            if ( $durable !== null && $installer !== null ) {
                try {
                    if ( $installer->installedMarker() === (string) FinancialSchemaInstaller::SCHEMA_VERSION ) {
                        $journal = new FinancialJournalLedger( $db );
                        $journal->verifyJournalStorage();
                    }
                } catch ( \Throwable $journalFailure ) {
                    $journal = null;
                    $coreLogger->log(
                        'error',
                        sprintf( 'Financial journal storage not available [%s]', get_class( $journalFailure ) ),
                        array( 'operation' => 'core.financial.boot' )
                    );
                }
            }

            return new FinancialEngine(
                $kernel->container()->get( 'core.access' ),
                $kernel->container()->get( 'core.events' ),
                $coreLogger,
                null,
                null,
                $durable,
                $journal
            );
        }, [ 'core.access', 'core.events' ] );

        // Phase 4.7: Core Notification Engine. Mandatory Core infrastructure
        // (NOT an optional module), appended LAST so every existing position
        // (1–15) stays unchanged; position 16 depends on 'core.events' only —
        // the kernel blocks it (fail-closed) if the event system ever fails.
        // The engine receives the already-booted P4.3 dispatcher (it attaches
        // to it exactly once and subscribes inbound listeners lazily, one per
        // event type, the first time a trigger for that type is registered)
        // and its own 'core.notifications' logger channel; it NEVER receives
        // the Kernel or Container themselves. No templates, triggers or
        // delivery handlers are pre-registered here: like P4.6, the engine
        // boots idle — extension is exclusive to Core components and modules
        // through the claim-bound registration surfaces.
        $kernel->register( 'core.notifications', function () use ( $kernel ) {
            return new NotificationEngine(
                $kernel->container()->get( 'core.events' ),
                new CoreLogger( 'core.notifications' )
            );
        }, [ 'core.events' ] );

        $kernel->boot();
        $this->kernel = $kernel;

        // Phase 8.1: portal ownership resolvers (P8-D2/D4 foundation).
        // Additive, fail-closed wiring: the AccessManager denies any
        // resource type without a resolver, refuses duplicate/built-in
        // registrations, and resolver failures can never widen access.
        // A registration problem is logged through the EXISTING Core
        // logging infrastructure (CV-8.1 Objective A) and never aborts
        // the boot — the portal foundation must not disturb the
        // 16-service kernel pin.
        $this->wire_portal_ownership_resolvers( $kernel );

        // Phase 5: Commercial roles & agreement foundations. Appended AFTER
        // the mandatory 16-service boot so every existing registration
        // position and the 16-service pin stay unchanged. The three
        // commercial work modules are OPTIONAL: they are constructed and
        // registered here ONLY when the owner-controlled option
        // 'sma_commercial_modules' enables them (default OFF = no module
        // constructs, Module Manager stays EMPTY, no REST routes register).
        $this->commercial_boot( $kernel );

        // Phase 8.2: Synergy My Account portal (P8-D4/D5/D7). Purely
        // ADDITIVE UI wiring — one endpoint + menu item + scoped assets,
        // constructed directly (like the commercial modules, NOT as a
        // kernel service) so the 16-service boot pin and the 4x
        // rest_api_init pin stay untouched; the portal consumes the
        // EXISTING sma-commercial/v1 namespace (no new REST namespace)
        // and reaches Dokan only through Portal\DokanProviderAdapter
        // (P8-D1/P8-D8).
        if ( $this->agentPortal === null ) {
            $this->agentPortal = new Portal\AgentPortal();
        }

        // Phase 8.4: client portal (P8-D2). Same additive discipline —
        // one endpoint + menu item + scoped assets. Plain customers are
        // deliberately NOT reclassified by PortalIdentityResolver; the
        // client surface has its own resolver and its own single route.
        if ( $this->clientPortal === null ) {
            $this->clientPortal = new Portal\ClientPortal();
        }
    }

    /**
     * Phase 8.1 (CV-8.1 Objective A): portal ownership resolver wiring.
     *
     * Boot safety first: a wiring failure (container failure, registration
     * exception) can NEVER abort the boot — unregistered resource types
     * stay fail-closed DENIED inside the AccessManager, so a wiring
     * problem only ever narrows access, never widens it.
     *
     * The failure is also never silently lost: it is recorded through the
     * EXISTING Core logging infrastructure (levelled, structured,
     * scrub-safe; mirrored to PHP error_log only while WP_DEBUG is on),
     * on a dedicated `core.access` channel, carrying the exception CLASS
     * name only — raw exception payloads are never expanded into the log
     * (P4.1 logging rule). Successful registration logs NOTHING (no
     * operational noise).
     *
     * Logging itself is caged: a logger failure is swallowed so the
     * corrective log can never introduce a boot failure of its own.
     *
     * @param object $kernel The booted Core kernel.
     * @param object $logger Optional logger seam (tests only; production
     *                       leaves it null and the real `core.access`
     *                       channel Logger is created here).
     * @return void
     */
    private function wire_portal_ownership_resolvers( $kernel, $logger = null ) {
        try {
            $access = $kernel->container()->get( 'core.access' );
            if ( $access instanceof AccessManager ) {
                $access->registerResourceOwnershipResolver(
                    AccessManager::RES_CLIENT_ORDER,
                    new ClientOrderOwnershipResolver()
                );
                $access->registerResourceOwnershipResolver(
                    AccessManager::RES_VENDOR_PRODUCT,
                    new VendorProductOwnershipResolver()
                );
            }
        } catch ( \Throwable $resolverFailure ) {
            // Unregistered types stay denied (fail-closed); no boot impact.
            try {
                if ( $logger === null ) {
                    $logger = new CoreLogger( 'core.access' );
                }
                $logger->warning(
                    'portal ownership resolver wiring failed; unregistered resource types stay denied',
                    [ 'exception' => get_class( $resolverFailure ) ]
                );
            } catch ( \Throwable $loggingFailure ) {
                // Boot safety beats observability: logging must not fatal.
            }
        }
    }

    /**
     * Phase 5 commercial wiring: registers + activates the enabled
     * commercial optional modules through the approved Module Manager
     * surfaces (never the Kernel), hooks the hidden agreement/assignment
     * post types unconditionally (CPT registration is a persistence-level
     * concern and must stay available to PRESERVE historical records even
     * when a module is disabled), and registers the sma-commercial/v1 REST
     * routes only at rest_api_init.
     *
     * The wiring is idempotent per request: re-registration attempts are
     * tolerated by checking the manager state first.
     *
     * @param Kernel $kernel The booted core kernel.
     * @return void
     */
    private function commercial_boot( Kernel $kernel ) {
        $modules = $kernel->container()->get( 'core.modules' );
        $events  = $kernel->container()->get( 'core.events' );
        $gateway = new CommercialGateway();

        // Hidden post types: legacy rep_withdraw_type precedent — register
        // unconditionally at init so historical agreement/assignment
        // records remain queryable across any module state.
        $gateway->hookPostTypes();

        $wiring = function () use ( $kernel, $gateway ) {
            $modules = $kernel->container()->get( 'core.modules' );
            $events  = $kernel->container()->get( 'core.events' );
            $state   = $gateway->moduleState();

            if ( isset( $state['representatives'] ) && $state['representatives'] === true
                && $modules->statusOf( RepresentativesModule::ID ) === null ) {
                $modules->register( new RepresentativesModule( $events, $gateway ) );
                $modules->activate( RepresentativesModule::ID );
            }
            if ( isset( $state['affiliates'] ) && $state['affiliates'] === true
                && $modules->statusOf( AffiliatesModule::ID ) === null ) {
                $modules->register( new AffiliatesModule( $events, $gateway ) );
                $modules->activate( AffiliatesModule::ID );
            }
            if ( isset( $state['marketers'] ) && $state['marketers'] === true
                && $modules->statusOf( MarketersModule::ID ) === null ) {
                $modules->register( new MarketersModule( $events, $gateway ) );
                $modules->activate( MarketersModule::ID );
            }

            // Phase 6: Attribution & Commission engine (4th optional module
            // key). Financial + notification artifacts are registered under
            // this module's full id through the engines' OWN claim-bound
            // module surfaces — never any other path. The order lifecycle
            // observer attaches idempotently; it re-verifies the module
            // state at every hook call, so a disable mid-request is safe.
            if ( isset( $state['attribution'] ) && $state['attribution'] === true
                && $modules->statusOf( AttributionModule::ID ) === null ) {
                $financial     = $kernel->container()->get( 'core.financial' );
                $notifications = $kernel->container()->get( 'core.notifications' );
                $access        = $kernel->container()->get( 'core.access' );

                // Hook-context identity fallback: the CURRENT USER (P4.2
                // contract). An anonymous context is refused with a typed
                // 'unauthenticated' failure and the obligation stays
                // recoverable via the admin REST surface.
                $identityProvider = static function () use ( $access ) {
                    $identity = $access->identity();
                    return $identity instanceof CurrentUser ? $identity : null;
                };
                $financialProvider = static function () use ( $kernel ) {
                    $engine = $kernel->container()->get( 'core.financial' );
                    return $engine instanceof FinancialEngine ? $engine : null;
                };

                // P7.2 corrective: refund ALLOCATION LEASE provider — the
                // durable DB port over the production $wpdb handle. Every
                // per-obligation allocation decision (registered + split
                // paths) serializes through a site MySQL advisory lock
                // (GET_LOCK/RELEASE_LOCK, the FinancialJournalRecovery
                // pattern) across independent processes and connections.
                // A construction failure (no DB service) surfaces as a
                // provider throw → RefundService fails closed typed
                // (allocation_lease_unavailable), never unserialized.
                $leaseProvider = static function () {
                    return new FinancialWpDbAdapter();
                };

                $module = new AttributionModule( $events, $gateway, $identityProvider, $financialProvider, $leaseProvider );
                $modules->register( $module );
                $modules->activate( AttributionModule::ID );

                // Financial operations: P4.6 engine module surface, claim
                // opened + closed in the same logical block. P7.2 adds the
                // refund-compensation and financial-adjustment operations
                // under the SAME module claim (separate ops, never reusing
                // the registration path). The claim stays open until
                // closeRegistration(); add() does not close it.
                $registration = $financial->moduleRegistrationSurface( AttributionModule::ID );
                $registration->add( $module->financialOperation() );
                $registration->add( $module->refundOperation() );
                $registration->add( $module->adjustmentOperation() );
                $financial->closeRegistration();

                // Notification template + triggers (P4.7): the module id is
                // the claim; the engine fans published events into the
                // registered trigger exactly once per event type.
                $notifications->moduleRegistrationSurface( AttributionModule::ID )
                    ->addTemplate( $module->notificationTemplate() );
                foreach ( $module->notificationTriggers() as $trigger ) {
                    $notifications->addTrigger( $trigger );
                }
                $notifications->closeRegistration();

                // WooCommerce order lifecycle observation (idempotent,
                // one global attach, callback-time module probe). P7.2
                // adds the refund financial integration as the 4th
                // observer dependency (backward-compatible signature).
                OrderInstrumentation::attach(
                    static function () use ( $gateway ) {
                        $state = $gateway->moduleState();
                        return isset( $state['attribution'] ) && $state['attribution'] === true;
                    },
                    $module->attribution(),
                    $module->commissions(),
                    $module->refundService()
                );
            }

            // Phases 7.3 + 7.4: Settlement & Allocation engine (5th
            // optional module key). P7.3 prepared settlements UP TO the
            // approval/payment boundary; P7.4 (owner-authorized)
            // continues that lifecycle: managerial approval,
            // provider-neutral payment execution through the
            // PaymentAdapterInterface, payout posting through the
            // engine's own claim-bound module surface (ONE Journal
            // entry per logical batch payment, debit
            // beneficiary_payable / credit platform_cash — the approved
            // closed chart), bounded safe retry and typed
            // reconciliation. The payment adapter shipped here is the
            // isolated, network-free TestPaymentAdapter: there is NO
            // approved real provider (owner decision + credentials +
            // configuration pending), so real provider execution is
            // BLOCKED / NOT EXECUTED. The callback secret option
            // defaults to '' — every callback is refused (fail-closed).
            // The durable DB port is wired for the site advisory leases
            // (P7.2 corrective pattern), the read-only Journal
            // consistency checks and the payout-posting proof; an
            // unwired durable boundary makes every settlement decision
            // fail closed.
            if ( isset( $state['settlements'] ) && $state['settlements'] === true
                && $modules->statusOf( SettlementModule::ID ) === null ) {
                $financial = $kernel->container()->get( 'core.financial' );
                $access    = $kernel->container()->get( 'core.access' );

                $leaseProvider = static function () {
                    return new FinancialWpDbAdapter();
                };

                // Same hook-context identity + financial providers as
                // the attribution block (the engine's own authorization
                // resolves the identity; an anonymous context fails
                // closed — the payout is never posted unauthenticated).
                $identityProvider = static function () use ( $access ) {
                    $identity = $access->identity();
                    return $identity instanceof CurrentUser ? $identity : null;
                };
                $financialProvider = static function () use ( $kernel ) {
                    $engine = $kernel->container()->get( 'core.financial' );
                    return $engine instanceof FinancialEngine ? $engine : null;
                };

                // The payment boundary: resolved through the validated
                // settings layer. The default (and only shipped) adapter is
                // the isolated TestPaymentAdapter; an unknown/corrupt stored
                // adapter resolves to NO adapter (fail-closed), never
                // silently to the test adapter. The callback secret is an
                // owner configuration option; an empty (default) secret
                // refuses EVERY callback.
                $callbackSecret = PaymentGatewaySettings::callbackSecret();
                // Test-only deterministic outcome control for the isolated
                // TestPaymentAdapter (empty = default success). Owner-set
                // option, no REST surface; used by the settlement fixtures.
                $testScript = apply_filters( 'sma_commercial_payment_test_script', null );
                if ( null === $testScript ) {
                    $storedScript = get_option( 'sma_commercial_payment_test_script', '' );
                    $testScript   = is_string( $storedScript ) && '' !== $storedScript ? $storedScript : null;
                }
                $paymentAdapter = PaymentGatewaySettings::configuredAdapter( $testScript );

                $settlementModule = new SettlementModule( $events, $gateway, $leaseProvider, $financialProvider, $identityProvider, $paymentAdapter );
                $modules->register( $settlementModule );
                $modules->activate( SettlementModule::ID );

                // The settlement payout financial operation: P4.6 engine
                // module surface, claim opened + closed in the same
                // logical block (the attribution pattern; add() does not
                // close the claim).
                $registration = $financial->moduleRegistrationSurface( SettlementModule::ID );
                $registration->add( $settlementModule->payoutOperation() );
                $financial->closeRegistration();
            }
        };

        // Register + activate the enabled modules for THIS request.
        call_user_func( $wiring );

        // REST routes only at rest_api_init (never at boot).
        add_action( 'rest_api_init', function () use ( $kernel, $gateway, $wiring ) {
            $controller = new CommercialRestController(
                $kernel->container()->get( 'core.modules' ),
                $gateway,
                $wiring
            );
            $controller->register_routes();

            // Phase 8.2: the Synergy portal routes live in the SAME
            // namespace and the SAME rest_api_init registration (the 4x
            // pin stays intact). Server-side authorization is re-run per
            // request by the controller; this registration grants nothing.
            // Persisted Principals are shared by the portal resolver so a
            // request can never fall back to a derived identity.
            $principalRepository = new Core\Principal\WpPrincipalRepository();
            $principalLifecycle  = new Core\Principal\PrincipalLifecycleService(
                $principalRepository,
                null,
                new CoreLogger( 'core.principal' )
            );
            $portal = new Portal\PortalRestController(
                $gateway,
                new CoreLogger( 'core.portal' ),
                null,
                $principalRepository,
                $principalLifecycle,
                // Phase 8.3: read-only durable financial boundary for the
                // own-beneficiary balance rollup. The provider is lazy so
                // no write/connection happens at registration time; a
                // missing/absent durable schema fails closed in the
                // financial service (`durable_unavailable`), never as an
                // exception or a fabricated zero.
                static function () {
                    return new FinancialWpDbAdapter();
                }
            );
            $portal->register_routes();

            // Phase 8.4: the client route is registered by its OWN
            // controller inside this same rest_api_init closure, so the
            // accepted six-route pin on PortalRestController is untouched
            // and the 4x closure pin stays intact.
            $clientPortal = new Portal\ClientPortalRestController(
                new Portal\ClientIdentityResolver( $gateway ),
                new Portal\ClientOrderService( $gateway )
            );
            $clientPortal->register_routes();

            // Phase 9: the existing `GET /portal/notifications` route now
            // serves the authorized durable read model (ARCHITECTURE §17.3).
            // Mutations (read/read-all/actions/preferences) are additive on
            // the same controller; the accepted six-route pin on
            // PortalRestController is untouched. The Vendor inbox calls the
            // same Principal-scoped service (P9-PO-23).
            $notificationService = NotificationRuntime::service( null, $principalRepository, $gateway );

            $notificationPortal = new Portal\PortalNotificationController(
                $gateway,
                new CoreLogger( 'core.portal' ),
                null,
                $principalRepository,
                $principalLifecycle,
                $notificationService
            );
            $notificationPortal->register_routes();

            $vendorPortal = new Portal\VendorNotificationController(
                $gateway,
                null,
                $principalRepository,
                $principalLifecycle,
                $notificationService
            );
			$vendorPortal->register_routes();

			// User Guide addendum: the in-product Help Center routes are
			// registered by their own controllers inside this same closure.
			// The administrator guide is admin-gated; the portal guide is
			// resolved per request from the caller identity.
			$helpAdmin = new Help\HelpRestController();
			$helpAdmin->register_routes();
			$helpPortal = new Help\PortalHelpController( $gateway );
			$helpPortal->register_routes();

			// Gap-closure mission: Principal / Business Manager panel routes.
			// Same namespace, same closure; every route re-runs the identity
			// and Principal pipeline server-side.
			$principalPortal = new Portal\PrincipalPortalController( $gateway );
			$principalPortal->register_routes();
		} );
    }

    /**
     * The booted Core kernel (test/harness accessor).
     *
     * @since 4.1.0
     *
     * @return Kernel|null Null before boot.
     */
    public function kernel() {
        return $this->kernel;
    }

    /**
     * Register the role lifecycle hooks (Phase 4.1).
     *
     * The init hook performs the upgrade-repair pass on existing
     * installations: per-request cost is one get_option() (the marker
     * compare inside Roles::register()); the full additive registration only
     * runs when the plugin version changed.
     *
     * @since 4.1.0
     *
     * @return void
     */
    private function register_role_lifecycle() {
        add_action( 'init', [ $this, 'repair_roles_on_upgrade' ], 10 );
    }

    /**
     * Upgrade-safe role registration/repair (Phase 4.1).
     *
     * @since 4.1.0
     *
     * @return void
     */
    public function repair_roles_on_upgrade() {
        Roles::register();
    }

    /**
     * Install/repair the durable financial schema (Phase 7.1-A).
     *
     * Marker-gated on every request: `init` cost is one get_option()
     * comparison; the full idempotent install (CREATE TABLE IF NOT
     * EXISTS + counter seed + marker write) runs only while the marker
     * does not equal the current schema version. NEVER destructive — no
     * existing table is altered, replaced or discarded, and a failed
     * install leaves the marker untouched, so durable mode stays OFF
     * (fail-closed) until a successful install.
     *
     * Phase 7.1-B: after schema repair this same init-15 hook attempts
     * the JOURNAL recovery pass under its own split gates (marker '2' +
     * verified Journal storage) and site lease — fully contained, never
     * degrading ledger readiness or the request.
     *
     * @since 7.1.0
     *
     * @return void
     */
    public function repair_financial_schema() {
        $installer = null;
        try {
            $db        = new FinancialWpDbAdapter();
            $installer = new FinancialSchemaInstaller( $db );
            if ( ! $installer->isInstalled() ) {
                // Best-effort install; failure keeps the marker absent (or
                // at '1' for a partially-upgraded v2), which means durable
                // mode (or the Journal) never activates — fail-closed.
                $installer->install();
            }
        } catch ( \Throwable $schemaFailure ) {
            // Fail-closed: schema verification remains unavailable, durable
            // mode stays off. Repeat on the next request (idempotent).
            return;
        }

        // Phase 7.1-B: Journal recovery at the approved init-15 point —
        // schema repair FIRST, then Journal storage verification and the
        // leased recovery pass. Fully contained: a Journal/recovery
        // problem NEVER degrades ledger readiness or the request.
        try {
            $this->run_financial_journal_recovery( $installer );
        } catch ( \Throwable $recoveryFailure ) {
            // Observable by design (logged inside); never fatal here.
        }
    }

    /**
     * Install/verify the durable Principal schema and run the CONTROLLED
     * one-time P0 bootstrap + legacy mapping pass (Phase 8.2; P-01…P-06).
     *
     * Marker-gated per request: after the schema marker and the migration
     * marker match, the per-request cost is two options reads. P0 creation
     * happens here (installation/migration), never in a request handler.
     * No administrator association is created automatically (P-04).
     *
     * NEVER destructive: CREATE TABLE IF NOT EXISTS only; a failed install
     * leaves both markers untouched so Principal-scoped operations fail
     * closed on the next request.
     *
     * @since 8.2.0
     *
     * @return void
     */
    public function repair_principal_schema() {
        if ( ! function_exists( 'get_current_blog_id' ) ) {
            return;
        }

        $siteId = (int) get_current_blog_id();
        $siteId = $siteId > 0 ? $siteId : 1;

        try {
            $installer = new Core\Principal\PrincipalSchemaInstaller();
            if ( ! $installer->isInstalled() && ! $installer->install() ) {
                // Fail-closed: without storage no Principal resolves.
                return;
            }

            $repository = new Core\Principal\WpPrincipalRepository();
            $lifecycle  = new Core\Principal\PrincipalLifecycleService(
                $repository,
                null,
                new CoreLogger( 'core.principal' )
            );

            $label  = function_exists( 'get_option' ) ? (string) get_option( 'blogname', '' ) : '';
            $result = $lifecycle->bootstrapSingleVendor( $siteId, $label, 0 );
            if ( empty( $result['ok'] ) ) {
                // Zero/multiple P0: never guess; portal resolution denies.
                return;
            }

            if ( $installer->migrationComplete() ) {
                return;
            }

            // One-time legacy mapping. A scan that could not enumerate the
            // legacy store does NOT advance the marker (retried next pass).
            $mapper  = new Core\Principal\LegacyPrincipalMapper( $repository );
            $summary = $mapper->scan( $siteId );
            if ( ! empty( $summary['ok'] ) ) {
                $installer->markMigrationComplete();
            }
        } catch ( \Throwable $principalFailure ) {
            // Fail-closed; the idempotent pass retries on the next request.
            return;
        }
    }

    /**
     * Install/repair the durable notification schema and seed the approved
     * defaults exactly once per schema version (Phase 9; ER-02).
     *
     * Additive + idempotent only (CREATE TABLE IF NOT EXISTS / upserts). A
     * failed install leaves the marker untouched, so notification routes
     * keep their previous (fail-closed) behaviour until a successful repair.
     *
     * @since 9.0.0
     *
     * @return void
     */
    public function repair_notification_schema() {
        if ( ! function_exists( 'get_option' ) ) {
            return;
        }

        try {
            $installer = new NotificationSchemaInstaller();
            if ( ! $installer->isInstalled() && ! $installer->install() ) {
                return;
            }

            $seedMarker = (string) get_option( 'sma_notification_seed_version', '' );
            if ( $seedMarker === (string) NotificationSchemaInstaller::SCHEMA_VERSION ) {
                return;
            }

            $store = new WpNotificationStore();
            if ( method_exists( $store, 'seedDefaults' ) ) {
                $store->seedDefaults();
            }
            update_option( 'sma_notification_seed_version', (string) NotificationSchemaInstaller::SCHEMA_VERSION, false );
        } catch ( \Throwable $notificationFailure ) {
            // Fail-closed; retry on the next request (idempotent).
            return;
        }
    }

    /**
     * Schedule the durable notification worker on WP-Cron (Phase 9; ER-06).
     *
     * @since 9.0.0
     *
     * @return void
     */
    public function schedule_notification_worker() {
        if ( ! function_exists( 'wp_next_scheduled' ) || ! function_exists( 'wp_schedule_event' ) ) {
            return;
        }
        try {
            if ( false === wp_next_scheduled( 'sma_notifications_worker' ) ) {
                wp_schedule_event( time() + 60, 'hourly', 'sma_notifications_worker' );
            }
        } catch ( \Throwable $scheduleFailure ) {
            // Never degrade the request because scheduling failed.
            return;
        }
    }

    /**
     * Drain the durable notification queue (WP-Cron / CLI entry point).
     *
     * @since 9.0.0
     *
     * @return void
     */
    public function run_notification_worker() {
        try {
            $service = NotificationRuntime::service();
            $service->runWorker( 50 );
        } catch ( \Throwable $workerFailure ) {
            // Contained: a worker failure never surfaces as a fatal request.
            return;
        }
    }

    /**
     * P7.1-B Journal recovery integration (init-15).
     *
     * Gates (split from the ledger's): marker '2' + verified Journal
     * storage + verified durable storage (recovery reads the durable
     * tables read-only). One pass maximum per request; the pass itself
     * enforces the site lease and the 60-second interval.
     *
     * @param FinancialSchemaInstaller|null $installer Installer from the schema-repair step.
     * @return void
     */
    private function run_financial_journal_recovery( $installer ) {
        if ( ! $installer instanceof FinancialSchemaInstaller
            || $installer->installedMarker() !== (string) FinancialSchemaInstaller::SCHEMA_VERSION ) {
            return; // Journal gate: marker '2' only.
        }

        $db      = new FinancialWpDbAdapter();
        $journal = new FinancialJournalLedger( $db );
        $journal->verifyJournalStorage(); // fail-closed; caller contains.

        $durable = new FinancialDurableLedger( $db );
        $durable->verifyStorage(); // Journal recovery READS durable tables.

        // Pure-mapper provider: resolves through the engine's registry
        // surface ONLY (known + mapper). Recovery never receives the
        // engine, the registry or any handler — a handler can never be
        // re-executed from here.
        $kernel  = $this->kernel;
        $engineMemo = array( 'resolved' => false, 'engine' => null );
        $mapperProvider = static function ( $operationId ) use ( $kernel, &$engineMemo ) {
            try {
                if ( ! $engineMemo['resolved'] ) {
                    $engine = $kernel->container()->get( 'core.financial' );
                    $engineMemo['engine']   = $engine instanceof FinancialEngine ? $engine : null;
                    $engineMemo['resolved'] = true;
                }
                $engine = $engineMemo['engine'];
                if ( ! $engine instanceof FinancialEngine ) {
                    return array( 'known' => false, 'mapper' => null );
                }

                return array(
                    'known'  => $engine->hasOperation( (string) $operationId ),
                    'mapper' => $engine->journalMapperFor( (string) $operationId ),
                );
            } catch ( \Throwable $providerFailure ) {
                return array( 'known' => false, 'mapper' => null );
            }
        };

        $recovery = new FinancialJournalRecovery( $db, $journal, $mapperProvider );
        $summary  = $recovery->runRecoveryPass();

        // Observable pass result (scrub-safe: counters only).
        $logger = new CoreLogger( 'core.financial' );
        $logger->log(
            $summary['halted'] ? 'error' : 'info',
            sprintf(
                'Financial journal recovery pass: ran=%d scanned=%d posted=%d replayed=%d skipped=%d defects=%d halted=%d cursor=%s',
                $summary['ran'] ? 1 : 0,
                (int) $summary['scanned'],
                (int) $summary['posted'],
                (int) $summary['replayed'],
                (int) $summary['skipped'],
                (int) $summary['defects'],
                $summary['halted'] ? 1 : 0,
                $summary['cursor'] === null ? 'n/a' : (string) (int) $summary['cursor']
            ),
            array( 'operation' => 'core.financial.journal.recovery' )
        );
    }

    /**
     * Plugin activation hook
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function activate() {
        // Phase 7.1-A: durable financial schema install (idempotent,
        // non-destructive; a FAILED install never sets the marker, so
        // durable mode stays off — fail-closed).
        $this->repair_financial_schema();

        // Phase 8.2: durable Principal schema + controlled P0 bootstrap
        // and legacy mapping (same idempotent, fail-closed contract).
        $this->repair_principal_schema();

        // Phase 4.1: role registration moved here from the every-request
        // constructor — additive + idempotent, never resets customizations.
        Roles::register();
        if(get_option('representative-product-settings') == false) {
            $cat_args = array(
                'orderby' => 'id',
                'order' => 'asc',
                'hide_empty' => false,
            );
            $product_cats = get_terms('product_cat', $cat_args);
            $out = [];
            foreach ($product_cats as $cat) {
                $out[$cat->term_id] = [
                    'group' => $cat->term_id,
                    'type' => 'percent',
                    'amount' => 0,
                    'min' => 0,
                ];
            }
            update_option('representative-product-settings', $out);
        }
        $this->flush_rewrite_rules();
    }

    /**
     * Plugin deactivation hook
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function deactivate() {
        $this->flush_rewrite_rules();
    }

    /**
     * Flush rewrite rules
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function flush_rewrite_rules() {
        flush_rewrite_rules( true );
    }

    /**
     * Initialize plugin for localization
     *
     * @uses load_plugin_textdomain()
     */
    public function localization_setup() {
        $lang_dir = SYNERGY_REPRESENTATIVE_LANGS . '/';
        // OD-L11: determine_locale() honours the signed-in administrator's
        // locale in wp-admin (get_locale() always returned the SITE locale,
        // so an English administrator still saw the Persian menu labels).
        // On the front end there is no user locale, so the site locale wins.
        $locale = apply_filters( 'plugin_locale', determine_locale(), 'synergy-ma-trans' );
        $mofile = sprintf( '%1$s-%2$s.mo', 'synergy-ma-trans', $locale );
        $mofile_local   = $lang_dir . $mofile;
        $mofile_global  = WP_LANG_DIR . '/synergy-ma-trans/' . $mofile;
        if( file_exists( $mofile_global ) ) {

            load_textdomain( 'synergy-ma-trans', $mofile_global );
        } elseif( file_exists( $mofile_local ) ) {
            load_textdomain( 'synergy-ma-trans', $mofile_local );
        } else {
            // Load the default language files
            load_plugin_textdomain( 'synergy-ma-trans', false, $lang_dir );
        }
    }

    /**
     * Init synergy user roles
     *
     * Phase 4.1: the implementation now lives in SMA\Core\Identity\Roles
     * (activation/upgrade lifecycle with a versioned marker). This legacy
     * public entry point is kept for back-compat and delegates to it; the
     * constructor no longer calls it on every request.
     *
     * @since synergy 1.0
     *
     * @global WP_Roles $wp_roles
     */
    public function user_roles() {
        Roles::register();
    }

    function enqueue_scripts()
    {
        global $pagename;
        wp_enqueue_style('representative-css', SYNERGY_REPRESENTATIVE_ASSETS . '/css/representative.css', '', '1.0.0', 'screen');

        // if($pagename == 'my-account') {
        //     wp_enqueue_style('training_system_jgrowl_css', SYNERGY_REPRESENTATIVE_ASSETS . '/css/jquery.jgrowl.min.css', false, '1.0.0', 'screen');
        //     wp_enqueue_script('training_system_jgrowl_js', SYNERGY_REPRESENTATIVE_ASSETS . '/js/jquery.jgrowl.min.js');
        //     wp_enqueue_script('training_system_script_js', SYNERGY_REPRESENTATIVE_ASSETS . '/js/scripts.js');
        //     wp_enqueue_style('bootstrap-css', SYNERGY_REPRESENTATIVE_ASSETS . '/css/bootstrap.min.css', 'jquery', '1.0.0', 'screen');
        //     wp_enqueue_script('bootstrap-js', SYNERGY_REPRESENTATIVE_ASSETS . '/js/bootstrap.min.js');
        //     wp_enqueue_script('bootstrap-json-js', SYNERGY_REPRESENTATIVE_ASSETS . '/js/jquery.serializejson.min.js');
        //     wp_enqueue_style('synergy_select2_skin', SYNERGY_REPRESENTATIVE_ASSETS . '/css/select2.min.css', false, '1.0.0', 'screen');
        //     wp_enqueue_script('synergy_select2_skin', SYNERGY_REPRESENTATIVE_ASSETS . '/js/select2.full.min.js');

        // }

        if(in_array($pagename, array('management')) || $this->synergy_check_path()){
            //$this->remove_all_script_style();
            $script_params = array(
                'symbol' => __('$', 'synergy-ma-trans'),
                'message' => __('Synergy Contract Management System', 'synergy-ma-trans'),
                //'appName' => synergy_get_option( 'app_name', 'synergy_general', 'مدیریت قراردادها' ),
                'appName' => __('Synergy Contract Management System', 'synergy-ma-trans') . ' - Front',
                'ajaxUrl' => admin_url('admin-ajax.php'),
                'sideBarDefault' => true,
                'translations' => array(
                    'welcome' =>  __('Welcome to Synergy App', 'synergy-ma-trans'),
                    'missing' =>  __('Your requested page does not exist!', 'synergy-ma-trans'),
                    'missing2' => __('No Analyze Data', 'synergy-ma-trans'),
                    'welcome3' => __('No Analyze Data', 'synergy-ma-trans'),
                    'welcome4' => __('No Analyze Data', 'synergy-ma-trans'),
                ),
            );
            wp_enqueue_style('synergy-management-css', SYNERGY_REPRESENTATIVE_URL . '/../build/css/management/front/index.css', '', rand(1, 999999999999), 'screen');
            wp_enqueue_script('synergy-management-js', SYNERGY_REPRESENTATIVE_URL . '/../build/js/management/front/index.js', [], rand(1, 999999999999), true);
            wp_localize_script( 'synergy-management-js', 'SynergySettings', $script_params );
        }

        if($pagename == 'freelance' || $this->synergy_check_path('freelance')){
            //$this->remove_all_script_style();
            $script_params = array(
                'symbol' => __('$', 'synergy-ma-trans'),
                'message' => __('Synergy Freelance Management System', 'synergy-ma-trans'),
                //'appName' => synergy_get_option( 'app_name', 'synergy_general', 'مدیریت قراردادها' ),
                'appName' => __('Synergy Freelance Management System', 'synergy-ma-trans') . ' - Front',
                'ajaxUrl' => admin_url('admin-ajax.php'),
                'sideBarDefault' => true,
                'translations' => array(
                    'welcome' =>  __('Welcome to Synergy App', 'synergy-ma-trans'),
                    'missing' =>  __('Your requested page does not exist!', 'synergy-ma-trans'),
                    'missing2' => __('No Analyze Data', 'synergy-ma-trans'),
                    'welcome3' => __('No Analyze Data', 'synergy-ma-trans'),
                    'welcome4' => __('No Analyze Data', 'synergy-ma-trans'),
                ),
            );
            wp_enqueue_style('synergy-freelance-css', SYNERGY_REPRESENTATIVE_URL . '/../build/css/freelance/front/index.css', '', rand(1, 999999999999), 'screen');
            wp_enqueue_script('synergy-freelance-js', SYNERGY_REPRESENTATIVE_URL . '/../build/js/freelance/front/index.js', [], rand(1, 999999999999), true);
            wp_localize_script( 'synergy-freelance-js', 'SynergySettings', $script_params );
        }

        // if($pagename == 'payment' || $this->synergy_check_path('payment')){
        //     //$this->remove_all_script_style();
        //     $script_params = array(
        //         'symbol' => __('$', 'synergy-ma-trans'),
        //         'message' => __('Synergy Payment Management System', 'synergy-ma-trans'),
        //         'appName' => __('Synergy Payment Management System', 'synergy-ma-trans') . ' - Front',
        //         'ajaxUrl' => admin_url('admin-ajax.php'),
        //         'sideBarDefault' => true,
        //         'translations' => array(
        //             'welcome' =>  __('Welcome to Payment App', 'synergy-ma-trans'),
        //             'missing' =>  __('Your requested page does not exist!', 'synergy-ma-trans'),
        //             'missing2' => __('No Analyze Data', 'synergy-ma-trans'),
        //             'welcome3' => __('No Analyze Data', 'synergy-ma-trans'),
        //             'welcome4' => __('No Analyze Data', 'synergy-ma-trans'),
        //         ),
        //     );
        //     wp_enqueue_style('synergy-payment-css', SYNERGY_REPRESENTATIVE_URL . '/../build/css/payment/front/index.css', '', rand(1, 999999999999), 'screen');
        //     wp_enqueue_script('synergy-payment-js', SYNERGY_REPRESENTATIVE_URL . '/../build/js/payment/front/index.js', [], rand(1, 999999999999), true);
        //     wp_localize_script( 'synergy-payment-js', 'SynergySettings', $script_params );
        // }

        if($pagename == 'support' || $this->synergy_check_path('support')){
            //$this->remove_all_script_style();
            $script_params = array(
                'symbol' => __('$', 'synergy-ma-trans'),
                'message' => __('Synergy Support System', 'synergy-ma-trans'),
                'appName' => __('Synergy Support System', 'synergy-ma-trans') . ' - Front',
                'ajaxUrl' => admin_url('admin-ajax.php'),
                'sideBarDefault' => true,
                'translations' => array(
                    'welcome' =>  __('Welcome to Synergy Support App', 'synergy-ma-trans'),
                    'missing' =>  __('Your requested page does not exist!', 'synergy-ma-trans'),
                    'missing2' => __('No Analyze Data', 'synergy-ma-trans'),
                    'welcome3' => __('No Analyze Data', 'synergy-ma-trans'),
                    'welcome4' => __('No Analyze Data', 'synergy-ma-trans'),
                ),
            );
            wp_enqueue_style('synergy-support-css', SYNERGY_REPRESENTATIVE_URL . '/../build/css/support/front/index.css', '', rand(1, 999999999999), 'screen');
            wp_enqueue_script('synergy-support-js', SYNERGY_REPRESENTATIVE_URL . '/../build/js/support/front/index.js', [], rand(1, 999999999999), true);
            wp_localize_script( 'synergy-support-js', 'SynergySettings', $script_params );
        }

    }

    function synergy_admin_custom_assets()
    {
        if ( isset($_GET["page"]) && in_array($_GET["page"], array('management')) ) {
            $script_params = array(
                'message' => __('Synergy Management System', 'synergy-ma-trans'),
                //'appName' => synergy_get_option( 'app_name', 'synergy_general', 'مدیریت قراردادها' ),
                'appName' => __('Synergy Management System', 'synergy-ma-trans') . ' - Back',
                'ajaxUrl' => admin_url('admin-ajax.php'),
                'sideBarDefault' => true,
                'translations' => array(
                    'welcome' =>  __('Welcome to Management App', 'synergy-ma-trans'),
                    'missing' =>  __('Your requested page does not exist!', 'synergy-ma-trans'),
                    'missing2' => __('No Analyze Data', 'synergy-ma-trans'),
                    'welcome3' => __('No Analyze Data', 'synergy-ma-trans'),
                    'welcome4' => __('No Analyze Data', 'synergy-ma-trans'),
                ),
            );
            wp_enqueue_style('synergy-management-css', SYNERGY_REPRESENTATIVE_URL . '/../build/css/management/back/index.css', '', rand(1, 999999999999), 'screen');
            wp_enqueue_script('synergy-management-js', SYNERGY_REPRESENTATIVE_URL . '/../build/js/management/back/index.js', [], rand(1, 999999999999), true);
            wp_localize_script( 'synergy-management-js', 'SynergySettings', $script_params );

        }

        if ( isset($_GET["page"]) && in_array($_GET["page"], array('freelance')) ) {
            $script_params = array(
                'message' => __('Synergy Freelance System', 'synergy-ma-trans'),
                //'appName' => synergy_get_option( 'app_name', 'synergy_general', 'مدیریت قراردادها' ),
                'appName' => __('Synergy Freelance System', 'synergy-ma-trans') . ' - Back',
                'ajaxUrl' => admin_url('admin-ajax.php'),
                'sideBarDefault' => true,
                'translations' => array(
                    'welcome' =>  __('Welcome to Freelance App', 'synergy-ma-trans'),
                    'missing' =>  __('Your requested page does not exist!', 'synergy-ma-trans'),
                    'missing2' => __('No Analyze Data', 'synergy-ma-trans'),
                    'welcome3' => __('No Analyze Data', 'synergy-ma-trans'),
                    'welcome4' => __('No Analyze Data', 'synergy-ma-trans'),
                ),
            );
            wp_enqueue_style('synergy-app-css', SYNERGY_REPRESENTATIVE_URL . '/../build/css/freelance/back/index.css', '', rand(1, 999999999999), 'screen');
            wp_enqueue_script('synergy-app-js', SYNERGY_REPRESENTATIVE_URL . '/../build/js/freelance/back/index.js', [], rand(1, 999999999999), true);
            wp_localize_script( 'synergy-app-js', 'SynergySettings', $script_params );

        }

        // if ( isset($_GET["page"]) && in_array($_GET["page"], array('payment')) ) {
        //     $script_params = array(
        //         'message' => __('Synergy Payment System', 'synergy-ma-trans'),
        //         //'appName' => synergy_get_option( 'app_name', 'synergy_general', 'مدیریت قراردادها' ),
        //         'appName' => __('Synergy Payment System', 'synergy-ma-trans') . ' - Back',
        //         'ajaxUrl' => admin_url('admin-ajax.php'),
        //         'sideBarDefault' => true,
        //         'translations' => array(
        //             'welcome' =>  __('Welcome to Payment App', 'synergy-ma-trans'),
        //             'missing' =>  __('Your requested page does not exist!', 'synergy-ma-trans'),
        //             'missing2' => __('No Analyze Data', 'synergy-ma-trans'),
        //             'welcome3' => __('No Analyze Data', 'synergy-ma-trans'),
        //             'welcome4' => __('No Analyze Data', 'synergy-ma-trans'),
        //         ),
        //     );
        //     wp_enqueue_style('synergy-payment-css', SYNERGY_REPRESENTATIVE_URL . '/../build/css/payment/back/index.css', '', rand(1, 999999999999), 'screen');
        //     wp_enqueue_script('synergy-payment-js', SYNERGY_REPRESENTATIVE_URL . '/../build/js/payment/back/index.js', [], rand(1, 999999999999), true);
        //     wp_localize_script( 'synergy-payment-js', 'SynergySettings', $script_params );

        // }

    }

    function synergy_set_title($title){

        if ( $this->synergy_check_path('management') || (is_404() && $this->synergy_check_path('management')) ) {
            return __('Synergy Contract Management System', 'synergy-ma-trans');
        }

        if ( $this->synergy_check_path('freelance') || (is_404() && $this->synergy_check_path('freelance')) ) {
            return __('Synergy Freelance Management System', 'synergy-ma-trans');
        }

        // if ( $this->synergy_check_path('payment') || (is_404() && $this->synergy_check_path('payment')) ) {
        //     return __('Synergy Payment Management System', 'synergy-ma-trans');
        // }

        if ( $this->synergy_check_path('support') || (is_404() && $this->synergy_check_path('support')) ) {
            return __('Synergy Support System', 'synergy-ma-trans');
        }
        return $title;
    }

    public function synergy_check_template($template) {

            if (
                    $this->synergy_check_path('management') ||
                    $this->synergy_check_path('freelance') ||
                    $this->synergy_check_path('support')
                    //$this->synergy_check_path('payment')
                ) {
                $plugin_template = SYNERGY_REPRESENTATIVE_VIEWS . '/page-app.php'; // Default template
                return $plugin_template;
            }

            return $template;
        }

    public function synergy_check_path($path = 'management'){
        global $wp;

        $current_url = home_url(add_query_arg(array(), $wp->request));
        $prefix = home_url().'/' . $path; // Your page
        $prefixExist = strpos($current_url, $prefix) !== false;

        return $prefixExist;

    }


    function synergy_represetative_form_field() {
        // P8-D1: Dokan is OPTIONAL. In production these hooks only fire
        // while Dokan renders its seller-registration form; the guard
        // additionally makes the callback safe under ANY load order and
        // against direct invocation — missing Dokan renders nothing and
        // can never fatal or disrupt independent functionality.
        if ( ! function_exists( 'dokan_get_seller_registration_form_data' ) ) {
            return '';
        }
        $data       = dokan_get_seller_registration_form_data();
        $role       = isset( $data['role'] ) ? $data['role'] : 'customer';
        $role_style = ( $role === 'customer' ) ? 'display:none' : '';
        $check = '';
        ?>
        <div class="show_if_representative" style="<?php echo esc_attr( $role_style ); ?>">

            <div class="split-row form-row-wide">

                <p class="form-row form-group form-row-wide">
                    <label for="shop-phone"><?php esc_html_e( 'Phone Number', 'synergy-ma-trans' ); ?><span class="required">*</span></label>
                    <input type="text" class="input-text form-control" name="phone" id="shop-phone" value="<?php echo ! empty( $data['phone'] ) ? esc_attr( $data['phone'] ) : ''; ?>" required="required" />
                    <small><?php echo __('Add phone without zero', 'synergy-ma-trans'); ?></small>
                </p>
                <?php
                // CV-8.1 Objective B: EVERY Dokan function this callback
                // invokes is individually guarded. A partially-available
                // Dokan (the P8-D1 guard function present, another API
                // missing) must not fatal either: absent functions fall
                // back to the exact values the Dokan-present code treats
                // as "terms disabled" (empty option / empty URL → the
                // terms block is skipped), so valid Dokan-present
                // behavior is unchanged.
                $show_terms_condition = function_exists( 'dokan_get_option' )
                    ? dokan_get_option( 'enable_tc_on_reg', 'synergy_general' )
                    : '';
                $terms_condition_url  = function_exists( 'dokan_get_terms_condition_url' )
                    ? dokan_get_terms_condition_url()
                    : '';

                if ( 'on' === $show_terms_condition && $terms_condition_url ) {
                    ?>
                    <p class="form-row form-group form-row-wide">
                        <input class="tc_check_box" type="checkbox" id="tc_agree" name="tc_agree" required="required">
                        <label style="display: inline" for="tc_agree">
                            <?php
                            printf(
                            /* translators: %1$s: opening anchor tag with link, %2$s: an ampersand %3$s: closing anchor tag */
                                __( 'I have read and agree to the %1$sTerms %2$s Conditions%3$s.', 'synergy-ma-trans' ),
                                sprintf( '<a target="_blank" href="%s">', esc_url( $terms_condition_url ) ),
                                '',
                                '</a>'
                            );
                            ?>
                        </label>
                    </p>
                    <?php
                }
                ?>
            </div>
        </div>
        <?php
        return $check;
    }

    function add_representative_checkbox() {
        // P8-D1: Dokan is OPTIONAL (see synergy_represetative_form_field()).
        if ( ! function_exists( 'dokan_get_seller_registration_form_data' ) ) {
            return '';
        }
        $data       = dokan_get_seller_registration_form_data();
        $role       = isset( $data['role'] ) ? $data['role'] : 'customer';
        $check = '';
        ?>
        </br>
        <label class="radio d-flex flex-row-reverse justify-content-between mx-1">
            <input type="radio" name="role" value="representative"<?php checked( $role, 'representative' ); ?> class="synergy-role-representative">
            <?php esc_html_e( "I am a representative", "synergy-ma-trans" ); ?>
        </label>
        <?php
        return $check;
    }
}
