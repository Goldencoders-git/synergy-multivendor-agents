# Test Architecture — Synergy Multivendor Agents

> Phase 1.2 (2026-10-24); §0 and §1.2–2 status refreshed in Phase 1.4
> (2026-10-27). Read with `docs/testing/test-matrix.md` and
> `docs/testing/release-gates.md`. This document describes the selected
> architecture and its honest status per layer.

## 0. Current environment (verified 2026-10-24; PHPUnit/Cypress rows refreshed 2026-10-27)

| Tool | State |
|---|---|
| PHP | 7.4.33 and 8.2.27 CLIs at `D:\wamp64\bin\php\` |
| Composer | 2.8.6 (runs on PHP 8.2.27); `vendor/` contains WPCS (phpcs/phpcbf) **and PHPUnit 9.6.38** (vendored since Phase 1.2.3, executable — verified via `php vendor/phpunit/phpunit/phpunit --version` and real runs) |
| Node / npm | v24.11.0 / 11.17.0 |
| Cypress | npm package 15.9.0; component tests **executable and passing** (5/5 via direct `npx cypress run --component`, verified in Phase 1.3.1; the npm wrapper times out in this shell — a shell quirk, not a Cypress failure) |
| React / testing libs | react 18.3.1, @testing-library/react 16.3.2, jest-dom 6.9.1, user-event 14.6.1 — installed |
| Frontend build | Webpack 5 + Babel (`.babelrc`: `@babel/preset-env` + `@babel/preset-react`), entries under `assets/src/*`, output to `build/` |
| Docker | Not installed → wp-env / any containerized WP is unavailable |
| Existing tests (baseline) | `tests/security-phase1-static.php` (framework-free CLI harness; **102 assertions after Phase 1.4**, incl. the 9-file hardcoded-credential comment-confinement tripwire + OPEN findings ledger); Cypress default scaffold: `cypress/component/ping.cy.jsx` (trivial), example e2e specs, `cypress/support/*` |
| Isolated WP env | None exists. The only local WordPress (`D:\wamp64\www\wordpressProjects`) is live project data and is excluded by safety rules. |

**Offline constraint applied throughout:** this phase runs with no network
access (no `composer update`, no `npm install`, no `cypress install`). Every
layer is either executable from what is already installed or isScaffolded with
exact bring-up steps.

## 1. PHP

### 1.1 Unit tests — implemented and executable now

Production classes in `src/Management` cannot be fully exercised under a
bare PHP process: their constructors call `add_action()` (auto-registration of
REST routes), and the REST callbacks need WordPress/WooCommerce. The pure
validation core, however, has **no WordPress dependency at all**:

- `UpdateProductApi::parse_product_id()` and
  `UpdateProductByBotApi::parse_product_id()` — array/object/bool/float/trim/
  `ctype_digit`-based strictness only;
- `UpdateProductApi::normalize_price()` — the only WordPress touchpoint is the
  pair of separator getters, which is already `function_exists`-guarded in
  production code and falls back to `.` / `,` when WooCommerce is absent.

**Approach**

- `tests/bootstrap-wp-stubs.php` — defines the *minimum* WP function surface
  (`add_action`, `__`, `esc_html__`, …) used at load/instantiation time, guarded
  with `function_exists` so a real WordPress always wins. `WP_REST_Server` /
  `WP_REST_Request` / `WP_Error` stubs are defined **without behavior** —
  integration semantics are *not* simulated; unit tests never rely on them.
- `tests/unit/*.php` — tests calling the **real production implementation**
  through reflection (no test-copy of logic). Assertions are plain PHP; a
  failure throws.
- `tests/unit/run.php` — ~40-line framework-free runner (mirrors the existing
  harness convention the project already uses), exits non-zero on failure and
  prints per-case PASS/FAIL so future PHPUnit porting is mechanical.

executed with both PHP 7.4.33 and 8.2.27.

### 1.2 PHPUnit — vendored and executable (status refresh, Phase 1.4)

- `composer.json` declares `phpunit/phpunit: ^9.6`; since Phase 1.2.3 the
  package is **vendored** (`vendor/phpunit/phpunit`, 9.6.38) and runs the
  suite for real on both PHP runtimes.
- `phpunit.xml.dist` with `bootstrap="tests/bootstrap.php"`,
  `testsUnit` and `tests/integration` suites, `failOnWarning=true`.
- `tests/bootstrap.php` prefers Composer's autoloader and falls back to the
  WP stubs + a tiny classmap when `vendor/autoload.php` is missing.
- Default (no-WP) run census after Phase 1.5: **Tests 52, Skipped 34,
  Assertions 18** — the unit catalogue executes, every integration test
  skips with the documented bring-up message. The skip census is guarded
  by `tests/verify-phpunit-modes.php` (asserts literal `Skipped: 34`),
  5/5 cases on both runtimes.

### 1.2a JS/React verification toolkit (Phase 1.5 step 3B)

- The shipped `build/js/**` bundles are webpack **development-mode** builds
  (`npm run dev` → devtool eval, comments preserved inside `eval(...)`
  source strings, `//# sourceURL` markers) — this is why dead commented-out
  credential examples shipped in the payload historically.
- Bundle regeneration used in step 3B: comment-only source cleanup in
  `assets/src/**`, then `node node_modules/webpack/bin/webpack.js
  --mode development` (npm script wrapper times out in this shell; direct
  node invocation works; dependencies unchanged). The webpack config's
  `payment/front`/`payment/back` entries are commented out in the committed
  config (they were temporarily enabled only around that rebuild and
  byte-restored afterwards).
- Known build blocker: the `payment` app sources cannot compile in this
  tree (imports of `../../data/mockData`, `../payment/theme` and
  `../../../public_html/extra/...` paths outside the plugin). The two
  existing `payment` bundles were therefore scrubbed by direct edit
  (deterministic value replacement, `node --check` verified) instead of
  being regenerated; regenerating them requires fixing those imports first.
- Available JS checks: `node --check` per bundle; babel parse/transform for
  the cleaned JSX (`node tests/js/check-fetch-babel.js`, uses the installed
  `@babel/core`); Cypress component runs for React behavior when relevant.

### 1.3 Integration / REST / AJAX tests — scaffolded, blocked

An integration suite needs a dedicated WordPress + WooCommerce + Dokan install
with its own database. Since Docker is unavailable and the live WAMP WordPress
is off-limits, this is scaffolded:

- `tests/integration/RestSecurityTest.php`, `tests/integration/RepresentativeAjaxTest.php` —
  PHPUnit tests written against the WP test suite conventions
  (`WP_UnitTestCase`, factory `wp()->users/posts`, `wp_set_current_user()`,
  REST via `rest_get_server()->dispatch()`, AJAX via
  `wp_ajax_` handlers after `wp_create_nonce()`), asserting:
  - Routes require their capabilities (anonymous → 401; wrong role → 403).
  - `/updateproduct` vendor isolation (cross-vendor edit → 403, state unchanged).
  - Variation/parent authorization and missing-parent deny.
  - `/get-users` roster filtering for `list_users`.
  - Invoice `/get-code` and `/verify` return 503 *and issue no token material*.
  - Representative conversion: missing/invalid nonce → 403; customer self →
    role change only; non-`edit_users` user targeting others → 403, **state unchanged**.
  - `Allow: POST/GET` mismatches, error codes/statuses as per Phase-1/1.1 contracts.

- `tests/integration/README.md` — exact bring-up steps (two paths):
  1. **wp-env** (once Docker is available) with symlinked plugin + WooCommerce +
     Dokan Lite, dedicated test DB; or
  2. **Manual isolated copy**: a new MySQL database on the WAMP server
     (e.g. `sma_it_test` — a *new* database; the live `projects.test` DB is never
     touched), a copy of WP core in a sibling document-root, fresh WP install
     with `WP_TESTS_*` env vars, then `phpunit` against this suite.

The suite is included in `phpunit.xml.dist`'s `<testsuite name="integration">`;
it will *skip with a clear message* until the env exists, so a global CI run
without the env is not falsely green.

## 2. Cypress Component Testing

- `cypress.config.js` - component devServer config with explicit `webpackConfig`
  passthrough disabled (project's own `webpack.config.js` entries the pages —
  CT uses its own less-large devServer with `.babelrc` respected, so the
  `@testing-library/react` + emotion + MUI toolchain compiles at cypress speed).
- `cypress/support/component.js` extended: registers `mount` (scaffold did)
  and imports `@testing-library/jest-dom` so matchers are available.
- Selected proof component: `assets/src/support/components/Notification.jsx` —
  it renders the app's API-result toaster and is wired to easy-peasy state
  (`app.message`, `app.color`, `app.open`, `app.setOpen`). The spec
  (`cypress/component/support-notification.cy.jsx`) mounts it with a mock
  store and asserts:
  - hidden state (`open=false` renders nothing),
  - success state (message + severity `success` UI),
  - error state (severity `error`),
  - close interaction sets `open=false` through the real store actions.
- Status: **executable and passing** (5/5 component tests, verified in
  Phase 1.3.1 via direct `npx cypress run --component`; the npm script
  wrapper times out in this shell — a shell quirk, not a Cypress failure).

## 3. Cypress E2E

No isolated WordPress installation ⇒ **no E2E test is authored yet** and the
default e2e specs remain untouched. The design (documented in
`tests/integration/README.md`):

- Dedicated WP+WooCommerce+Dokan instance on a separate port + database.
- Deterministic seed plugin/command (users by role, vendor + admin, products)
  executed after `wp-env start` via `wp-env run tests-cli`.
- Secrets live in env vars (`CYPRESS_adminUser`, …) never in the repo.
- A first real scenario is specified in the README: vendor-authorized product
  update accepted; cross-vendor update denied with 403 and unchanged price.

`npm run test:e2e` runs `cypress run --e2e` once the environment exists.

## 4. Command surface (`package.json` scripts)

| Script | Layers | Requires isolated WP? |
|---|---|---|
| `npm run test:php:static` | existing security harness | No |
| `npm run test:php:unit` | fast unit validation tests | No |
| `npm run test:php` | static + unit | No |
| `npm run test:phpunit` | PHPUnit suites (unit once vendored; integration) | Integration needs dedicated WP; unit/no-WP once PHPUnit is vendored |
| `npm run test:component` | Cypress component tests (needs `cypress install` once) | No |
| `npm test` / `npm run test:unit` / `npm run test:integration` | jest/RTL units + msw integration (Phase 3 frontend layer) | No |
| `npm run test:coverage` | jest with istanbul coverage report | No |
| `npm run test:e2e` | **Playwright** E2E (Phase 3 frontend layer; Cypress E2E remains reserved for the vendor-flow plan above) | Yes (`SMA_E2E_BASE_URL` dedicated test WP) |
| `npm run test:e2e:headed` | Playwright E2E with a visible browser | Yes (same contract) |
| `npm run test:all` | jest units && msw integration && Playwright E2E | Yes for the E2E leg only |

CI-ready: every command is a plain exit-code process; a future pipeline runs
`test:php` + `test:phpunit` (skips when env absent) + `test:component` for PRs
and all of it + `test:e2e` for release-gate builds.

## 5. Phase 3 addendum (2026-11-03) — frontend test layers for the Phase-2 React admin app

### 5.1 jest/RTL unit + msw integration layer

- **Location:** `frontend-admin/src/__tests__/` (17 suites, 124 tests —
  121 green, 3 RED are the intentional `[KNOWN DEFECT D-1]` contract
  tests for the DataGrid-v8 prop removals in `DataTable.jsx`).
- **Providers:** `test-utils.jsx` wires the same provider stack the WP
  host uses (runtime config → i18n fa/en → RTK store → MUI theme →
  notistack) plus a **test-only `CrashBoundary`** used to assert render
  crashes without masking them.
- **HTTP interception:** `msw/node` (`msw-support.js`). Fixtures mirror
  the REAL contracts (Phase-2 `sma-admin/v1`, Phase-1 `synergy/v1`
  product endpoints, hardened legacy admin-ajax gates); vocabulary is
  never invented — withdraw statuses stay 1..4, verification statuses
  stay approved|rejected|submitted|verified, commission types stay
  fixed|percent. A request **journal** records every intercepted
  method+path+query for contract assertions; `serverOverrides` injects
  per-test failure responses (401/400/failing POST).
- **Polyfills:** `test-setup.js` restores stream/web, worker_threads and
  undici fetch primitives into the jsdom environment (order-fragile —
  documented); `URL.createObjectURL`/`revokeObjectURL` are jest.fn
  stubs (CSV export tests rely on them).
- **Config:** jest config lives in `package.json` with the `@api`,
  `@app`, `@components`, `@features`, `@hooks`, `@utils`, `@i18n`
  aliases mapped to `frontend-admin/src/*`.
- **Coverage (final run):** all files 82.76% stmts / 76.78% branch /
  74.11% funcs / **83.79% lines**; critical modules ≥ 85% —
  `smaAdminApi.js` 100%, `store.js` 100%, `config-runtime.js` 100%,
  `config.js` 100%, `client.js` 92.3%, `format.js` 95.45%,
  `useRepresentativeActions` 91.11%, `DataTable.jsx` 85.71%. Known
  zeros: `src/index.js` (WP bootstrap entry, jsdom-host limitation) and
  the two ECharts wrappers (canvas; mocked at the module boundary).

### 5.2 Playwright E2E layer (admin React app)

- **Location:** `playwright.config.js` (root; testDir `./e2e/tests`),
  `e2e/helpers.js` (environment contract), `e2e/fixtures.js`
  (`applySkip` contract), `e2e/pages/AdminApp.js` (page object with
  console/page-error/failed-response collectors), 12 scenario specs /
  21 tests.
- **Environment contract:** the suite targets a DEDICATED test
  WordPress instance supplied via `SMA_E2E_BASE_URL` (plus optional
  `SMA_E2E_ADMIN_PATH`, `SMA_E2E_ADMIN_SLUG`, `SMA_E2E_USER`,
  `SMA_E2E_PASSWORD`). It never targets a production URL and never
  provisions WordPress itself.
- **Self-skip guarantee:** every spec calls
  `applySkip(fixture)` right after importing the fixture module;
  without `SMA_E2E_BASE_URL` the run reports **21 skipped** with the
  explicit reason — E2E is NEVER counted as passing when not executed.
  (`npm run test:all` therefore cannot green-wash an environment with
  no E2E.) The per-file skip pattern is used because module-scope
  `test.skip()` on a shared test object and `beforeEach` gating both
  proved order-fragile in Playwright 1.5x.
- **Status:** NOT EXECUTED in Phase 3 — the environment defines no
  `SMA_E2E_BASE_URL` and the Playwright chromium browsers could not be
  downloaded (egress proxy aborts the CONNECT: see the phase report).
  The layer is authored, wired into the command surface, and will run
  as-written in an environment with browser binaries + a test WP.

