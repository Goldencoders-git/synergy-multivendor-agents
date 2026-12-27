# WP10-1 — Test Environment Inventory

> **Mission:** WP10-1 — Test Environment & Prerequisite Readiness (Phase 10).
> **Date:** 2026-12-22.
> **Type:** environment inventory only; no application, test, schema, dependency or configuration change.
> **Sources:** read-only inspection of the local WAMP installation, MySQL
> information schema, plugin files, test configuration and existing Phase 9
> evidence logs. No credential value is recorded in this document.

## 1. Project and site boundaries

| Item | Value |
| --- | --- |
| Project root (plugin) | `D:/wamp64/www/wordpressProjects/wp-content/plugins/synergy-multivendor-agents` |
| WordPress root | `D:/wamp64/www/wordpressProjects` |
| Active site URL | `http://projects.test` (home and siteurl) |
| Host mapping | `C:\Windows\System32\drivers\etc\hosts`: `127.0.0.1 projects.test`; `# ::1 projects.test` is commented out |
| Relationship | The plugin is installed and active inside the one shared local WordPress site. There is no separate test copy. |
| Web server | Apache 2.4.62 (Win64, WAMP), vhost `projects.test` |
| Plugin version | 1.0.1 (`synergy-multivendor-agents.php`) |
| Table prefix | `wp_` |
| Database name | `wordpress_projects` (same database used by all plugins of this site) |
| HTTP reachability (probe) | `GET http://projects.test/` → HTTP 200 in 4.29 s (IPv4 loopback); HTTP 200 in 2.98 s over `[::1]` |

`wp-config.php` settings relevant to tests (values, not secrets):

- `WP_DEBUG = true`, `WP_DEBUG_LOG = true`, `WP_DEBUG_DISPLAY = true`,
  `WP_ENVIRONMENT_TYPE = 'local'`.
- `WP_HOME` / `WP_SITEURL` = `http://projects.test`.
- No `DISABLE_WP_CRON`, no `AUTOMATIC_UPDATER_DISABLED`, no
  `WP_MEMORY_LIMIT` override, no test-database override.
- No `.maintenance` file exists at the WordPress root.
- `wp-content/upgrade/` contains only `index.php`.
- `wp-content/debug.log` is 191,236,948 bytes (~191 MB) and is still growing.
- The site hosts other active plugins and data unrelated to this plugin
  (see §3), so it is a shared local site, not an isolated test instance.

## 2. Runtime versions

| Component | Version | Source / note |
| --- | --- | --- |
| WordPress | 7.1.5 | `wp-includes/version.php` (DB revision 61833) |
| PHP CLI (default on PATH) | 8.2.27 (ZTS x64) | `php -v`; `D:/wamp64/bin/php/php8.2.27/php.exe` |
| PHP CLI (second supported runtime) | 7.4.33 (ZTS x64) | `D:/wamp64/bin/php/php7.4.33/php.exe` |
| MySQL Server | 9.1.0 Community | `mysql --version`, `SELECT VERSION()` |
| WooCommerce | 10.4.5 | plugin header `woocommerce/woocommerce.php` |
| Dokan (Lite) | 4.2.4 | plugin header `dokan-lite/dokan.php` |
| Node.js | 26.13.1 | `node -v` |
| npm | 12.2.2 | `npm -v` |
| Cypress (package and binary) | 15.17.0 | `cypress version`; bundled Electron 37.6.0 |
| Cypress binary cache | `E:\HermesData\tools\CypressCache` (`CYPRESS_CACHE_FOLDER` is set) | versions present: 13.17.0, 14.5.4, 15.17.0, 15.21.1; 15.17.0 last used about 3 hours before inspection |
| PHPUnit | 9.6.38 | `vendor/bin/phpunit --version`; `vendor/phpunit/phpunit` present |
| webpack | 5.112.2 | `node_modules/webpack/package.json` |
| Git Bash / Windows | WAMP local host | Commands run from plugin root |

PHP CLI limits:

- PHP 8.2.27: `memory_limit = -1`, `max_execution_time = 0`; extensions
  `mysqli`, `curl`, `openssl` loaded.
- PHP 7.4.33: `memory_limit = 128M`.
- PHPUnit config (`phpunit.xml.dist`) sets `memory_limit = 512M`.

### Host resources

| Resource | Observed value |
| --- | --- |
| Physical memory (total) | 16,646,160 KB ≈ 15.9 GB |
| Physical memory (free at inspection) | 5,132,820 KB ≈ 4.9 GB |
| Disk D: (site and MySQL data) | 175 GB total, 158 GB used, 18 GB free (91% used) |
| Disk C: (OS / tools cache) | 168 GB total, 152 GB used, 16 GB free (91% used) |
| MySQL data directory for this database | `D:/wamp64/bin/mysql/mysql9.1.0/data/wordpress_projects` ≈ 224 MB on disk |
| Logical CPUs | not recorded (PowerShell query did not complete in time) |

## 3. WordPress plugin and configuration state

Active plugins from `wp_options.active_plugins`:

1. `dokan-lite/dokan.php` (Dokan 4.2.4) — active on the site; not changed.
2. `fakerpress/fakerpress.php`
3. `synergy-multivendor-agents/synergy-multivendor-agents.php` (this plugin)
4. `synergy-order-rules/synergy-order-rules.php`
5. `synergy-role-manager/synergy-role-manager.php`
6. `synergy-test/synergy-test.php`
7. `woocommerce/woocommerce.php`
8. `wp-rule-test-page/wp-rule-test-page.php`

The site also contains tables from plugins not listed in `active_plugins`
(for example `wp_arm_*`, `wp_sor_*`, `wp_learndash_*`), and other local
databases exist on the same MySQL instance (`wordpress_test_env`, `sor_test`,
`wordpress`, and others). Their purpose and ownership are not part of this
project; none was used or modified.

Relevant options (read-only query):

| Option | Value |
| --- | --- |
| `sma_commercial_modules` | all five modules enabled: representatives, affiliates, marketers, attribution, settlements |
| `sma_financial_schema_version` | `2` |
| `sma_notification_schema_version` | `1` |
| HPOS (`woocommerce_custom_orders_table_enabled`) | `yes`; data sync `no` |
| `sma_e2e_mock_gateway_enabled` | **absent** (test gateway inert) |
| `sma_commercial_payment_callback_secret` | **absent** (callbacks refused, fail-closed) |
| `sma_commercial_payment_test_script` | **absent** (test adapter default outcome) |
| Timezone | `gmt_offset = 0`, empty `timezone_string` (site uses UTC) |

## 4. Database engine and tables

Server settings observed (`SHOW VARIABLES` / `SELECT @@...`):

| Setting | Value |
| --- | --- |
| `default_storage_engine` | `MyISAM` |
| `max_allowed_packet` | 67,108,864 (64 MB) |
| `key_buffer_size` | 256 MB (my.ini) |
| `innodb_buffer_pool_size` | 256 MB |
| `tmp_table_size` / `max_heap_table_size` | 16 MB each |
| `wait_timeout` | 28,800 s |

Database `wordpress_projects` totals:

| Engine | Tables | Data + index size | Free (fragmentation) |
| --- | --- | --- | --- |
| MyISAM | 77 | 190.8 MB | 7.3 MB |
| InnoDB | 67 | 6.2 MB | 9.0 MB |
| **Total** | **144** | **197.0 MB** | — |

Largest tables:

| Table | Engine | Rows (approx.) | Size |
| --- | --- | --- | --- |
| `wp_arm_rule_executions` | MyISAM | 1,125,958 | 175.5 MB |
| `wp_options` | MyISAM | 953 | 6.3 MB |
| `wp_arm_backtrace_log` | MyISAM | 271 | 3.8 MB |
| `wp_sma_notification_audit` | InnoDB | 4,317 | 2.3 MB |
| `wp_woocommerce_sessions` | MyISAM | 131 | 0.7 MB |
| `wp_arm_audit_log` | MyISAM | 2,100 | 0.7 MB |
| `wp_actionscheduler_actions` | MyISAM | 1,414 | 0.64 MB |
| `wp_posts` | MyISAM | 373 | 0.5 MB |
| `wp_sma_notifications` | InnoDB | 18 | 0.17 MB |

Table groups relevant to this plugin:

- **Plugin InnoDB tables** (`wp_sma_*`): financial tables (7 tables:
  attempts, idempotency, journal_defects, journal_entries, journal_lines,
  records, sequence), notification tables, Principal tables, admin audit.
  All use InnoDB. No plugin table uses MyISAM.
- **WooCommerce core tables**: mixed. `wp_wc_orders`, `wp_wc_orders_meta`,
  `wp_wc_order_addresses`, `wp_wc_order_stats`, etc. are MyISAM on this
  site; `wp_woocommerce_sessions`, `wp_woocommerce_order_items`,
  `wp_woocommerce_order_itemmeta`, `wp_woocommerce_log` are MyISAM.
  HPOS is enabled (`wp_wc_orders`), but other WooCommerce tables are not.
- **Dokan tables**: mostly InnoDB; `wp_dokan_follow_store_followers` and
  `wp_dokan_report_abuse_reports` are MyISAM (empty).
- **Action Scheduler tables** (MyISAM): actions 1,414 rows (complete 995,
  failed 407, pending 12), claims 48, logs 452, groups 18.
  `CHECK TABLE` on `wp_actionscheduler_actions`, `_claims`, `_groups`,
  `_logs` returned **OK** for all four (2026-12-22). A full `CHECK TABLE`
  of all 77 MyISAM tables was not repeated in this mission because the
  large unrelated `wp_arm_rule_executions` table makes that check slow
  (the Phase 9 record reports all 76 MyISAM tables OK after the
  2026-12-18 repair).
- MySQL log records repeated warnings: combining InnoDB and MyISAM in the
  same statement/transaction is deprecated (for example
  `wp_dokan_order_stats` + `wp_wc_order_stats`, `wp_sma_notification_queue`
  + `wp_options`, `wp_sor_settlement` + `wp_wc_order_tax_lookup`).

## 5. Automatic-update state

| Evidence | Value |
| --- | --- |
| `auto_update_core_dev` | `enabled` |
| `auto_update_core_major` | `enabled` |
| `auto_update_core_minor` | `enabled` |
| `auto_update_plugins` | one unrelated plugin (`RTL-CareUnit/RTL-CareUnit.php`) |
| `auto_update_themes` | empty |
| `auto_updater.lock` | present (value 1,797,944,445 = 2026-12-22 13:00:45 UTC) |
| `auto_core_update_notified` | recorded failure for WordPress 7.2 (2026-12-10) |
| Cron entry `wp_version_check` | due 1,797,976,684 = **2026-12-22 21:58:04 UTC** (twicedaily) |
| Cron entry `wp_update_plugins` | due 2026-12-22 22:28:04 UTC |
| Cron entry `wp_update_themes` | due 2026-12-22 22:58:05 UTC |
| `.maintenance` present now | No |
| `wp-content/upgrade/` | only `index.php` |
| Historical incident | 2026-12-16/17 and 2026-12-22: core auto-update attempt left `.maintenance` near 21:58 UTC, causing HTTP 503 on unrelated specs (report §16.2, §21.4) |

The next `wp_version_check` slot is at 21:58 UTC on the mission date, matching
the historical auto-update window observed by Phase 9.

## 6. Test infrastructure inventory

### Commands (from `package.json`, unchanged)

| Script | Command |
| --- | --- |
| `test:cypress:e2e` | `cypress run --e2e --browser electron` |
| `test:cypress:component` | `cypress run --component --browser electron` |
| `test:php:static` | `php tests/security-phase1-static.php` |
| `test:php:unit` | `php tests/unit/run.php` |
| `test:php` | `php tests/unit/run.php && php tests/security-phase1-static.php` |
| `test` | `npm run test:php && npm run test:cypress:component && npm run test:cypress:e2e` |
| `build` / `lint` | `webpack --mode production` / `eslint frontend-admin frontend-portal` |

### Cypress

- Config: `cypress.config.js`.
- E2E spec pattern: `cypress/e2e/**/*.spec.cy.js`; **41 spec files on disk**
  (including spec 16 Dokan-absent and the four spec 39/40 settlement/checkout
  specs). Component pattern: `cypress/components/**/*.cy.jsx` and
  `cypress/unit/**/*.cy.jsx` (41 files across `cypress/components` and
  `cypress/unit`).
- Browsers: Electron bundled with Cypress 15.17.0 (binary available in the
  configured cache folder). No system browser was checked.
- Timeouts: command 25 s, request 45 s, response 60 s, page load 120 s.
- E2E gate: every E2E test self-skips unless `SMA_E2E_BASE_URL` is set
  (`cypress/support/e2e-gate.js`). Login needs `SMA_E2E_USER` and
  `SMA_E2E_PASSWORD`. Admin slug/path come from `SMA_E2E_ADMIN_SLUG` /
  `SMA_E2E_ADMIN_PATH` (defaults `sma-admin`, `/wp-admin/`).
- Dokan-absent gate: spec 16 runs only when `SMA_DOKAN_STATE=absent`;
  otherwise its 4 tests are pending with an explicit reason.
- Artifacts: config does not set a custom `videosFolder` or
  `screenshotsFolder`; default is `cypress/videos` and `cypress/screenshots`
  under the plugin root (`cypress/screenshots`, `cypress/downloads`,
  `cypress/results` directories exist). Phase 9 full runs passed
  `screenshotsFolder=/tmp/sma-e2e-full` and `video=false` on the command line.
- Existing evidence logs: `docs/reports/evidence/readiness-2026-12-19/`
  (24 files, including the 2026-12-22 full E2E rerun log and the attempt-1
  maintenance log). These are read-only and unchanged.

### PHPUnit

- Config: `phpunit.xml.dist`; bootstrap `tests/bootstrap.php`; two test
  suites: `unit` (`tests/unit/*Test.php`) and `integration`
  (`tests/integration/*Test.php`).
- PHPUnit binary: `vendor/bin/phpunit` (9.6.38). The framework-free PHP unit
  runner is `tests/unit/run.php` (46 `tests/unit/run-*.php` runners on disk).
- Mode contract:
  - default (`SMA_TESTS_WP` unset or 0): WordPress stubs are loaded; the
    integration suite skips **34 tests** with an explicit message;
  - `SMA_TESTS_WP=1` without `SMA_INTEGRATION_BOOTSTRAP`: aborts with exit 2;
  - `SMA_TESTS_WP=1` with a bootstrap that does not load WordPress: exit 3;
  - valid WordPress test bootstrap: real integration run.
- Integration requirements (`tests/integration/README.md`): an isolated
  WordPress + WooCommerce + Dokan environment, a dedicated database, a
  WordPress PHPUnit test library (`tests/phpunit`), and a bootstrap file
  (documented at `tests/integration/bootstrap-wp.php`). The integration
  README recommends `--process-isolation` for the integration suite.
- WordPress test library: **absent** (`D:/wamp64/www/wordpressProjects/tests`
  does not exist). Docker is not available (`docker` not found).
- `tests/integration-http/` harness: black-box HTTP contracts pinned to
  `http://projects.test`. Non-mutating modes (`--preflight`, `--selftest`,
  `--selftest-fault`, `--dry-run`) exist. It requires WP-CLI (`D:\wp-cli\wp.bat`
  exists; `wp` is not on the Git Bash PATH; `php /d/wp-cli/wp-cli.phar` is
  available) and credentials in a file outside the project
  (`%USERPROFILE%\.sma-it\`). Its documented known issues: ambient HTTP proxy
  and the `::1 projects.test` hosts entry (currently commented out; IPv4
  answers HTTP 200 in about 4 s on this inspection).

### Test-only payment components (source inspection)

| Component | Guard / behavior |
| --- | --- |
| `SMA\Commercial\TestSupport\TestCheckoutGateway` | Registered in `Plugin::load_hooks()` only when option `sma_e2e_mock_gateway_enabled` is exactly `'1'`. Local order completion only; no network, no credentials. Option is currently **absent**, so the gateway is inert. |
| `SMA\Commercial\TestSupport\TestCheckoutGatewayIntegration` | Same option guard; exposes the local gateway to the WooCommerce Checkout block only under that guard. |
| `SMA\Commercial\Settlement\TestPaymentAdapter` | The only shipped `PaymentAdapterInterface` implementation. No network I/O, no endpoint, deterministic scripted outcomes; callbacks refused when the secret is empty (default). Option `sma_commercial_payment_callback_secret` is absent; `sma_commercial_payment_test_script` is absent. |

No production payment provider setting, credential or endpoint is configured in
the inspected code or options.

### Fixtures and seed data (live scripts)

| Script | Purpose | Safety boundary (from source) |
| --- | --- | --- |
| `tests/live/verification-fixture.php` | `seed`, `delete`, `reset-docs`, `status`; creates `sma_e2e_*` users, vendor, agreements, orders, products | Only `sma_e2e_`-prefixed accounts; delete removes only fixture-owned records and `sma_e2e_ui_*` users. Sets `verif_rep` document statuses to `submitted` (spec 05 prerequisite). |
| `tests/live/settlement-fixture.php` | `seed`, `new`, `reset`, `set-outcome`, `set-callback-secret`, `status`, `verify`, `verify-key`, `callback-payload` | Only `sma_e2e_settle_*` users/records; temporarily adds `seller` to permitted admin roles and restores it on reset. |
| `tests/live/woo-checkout-fixture.php` | `enable`, `reset`, `status`; enables `sma_e2e_mock_gateway_enabled` only for the test run | Only `sma_e2e_checkout_*` users/records; reset removes the option and restores the role snapshot. |
| `tests/live/onboarding-fixture.php` | Onboarding helper reset and reset-link lookup | Fixture-scoped (source reviewed in Phase 9). |
| `tests/live/cleanup-p9.php` | `--clean-fixtures`, `--reseal-audit` (explicit opt-in) | Removes only P9 LIVE fixture notifications/queue rows; never deletes audit rows in clean mode. |
| `tests/live/probe-dokan.php` | Read-only Dokan detection probe | Read-only. |
| `tests/live/diag.php`, `probe-bulk.php`, `run-p9-live.php` | Diagnostics / Phase 9 live harness | Not run in this mission. |

Current fixture state observed in the database (no fixture script was run):

- Base fixture users exist (`sma_e2e_admin`, `sma_e2e_verif_rep`,
  `sma_e2e_portal_rep`, `sma_e2e_mapped_rep`, `sma_e2e_portal_vendor`,
  `sma_e2e_marketer`, `sma_e2e_affiliate`, `sma_e2e_client_a`,
  `sma_e2e_client_b`, `sma_e2e_manager`, `sma_e2e_edit_rep`,
  `sma_e2e_docs_rep`).
- `sma_e2e_verif_rep` has `personal=approved`, `address=submitted` (not the
  fully `submitted` state expected by a fresh seed; `seed` resets it).
- Leftover prefixed accounts exist from earlier runs: 11 `sma_e2e_cust_*`,
  10 `sma_e2e_ui_rep_*`, plus `sma_e2e_admin2` and `sma_e2e_rep`
  (34 `sma_e2e*` accounts in total). The current delete helper covers
  `sma_e2e_ui_*` but not `sma_e2e_cust_*` or `sma_e2e_rep`/`sma_e2e_admin2`.
- Fixture-owned options are present (`_sma_e2e_fixture_*`,
  `_sma_e2e_withdraw_*`); `sma_e2e_mock_gateway_enabled` is absent.

### Environment variables referenced by tests (names only)

`SMA_E2E_BASE_URL`, `SMA_E2E_USER`, `SMA_E2E_PASSWORD`,
`SMA_E2E_ADMIN_SLUG`, `SMA_E2E_ADMIN_PATH`, `SMA_DOKAN_STATE`,
`SMA_TESTS_WP`, `SMA_INTEGRATION_BOOTSTRAP`, `SMA_IT_*`
(`SMA_IT_CREDENTIALS`, `SMA_IT_BASE_URL`, `SMA_IT_WP_CLI`, `SMA_IT_WP_ROOT`,
`SMA_IT_CONNECT_HOST`), `SMA_WP_ROOT`, `CI`, `NO_PROXY`,
`CYPRESS_CACHE_FOLDER` (system set). No credential value is recorded here.

## 7. Existing backups and recovery evidence

| Item | Finding |
| --- | --- |
| Plugin/file backups | `wp-content/plugins/sma-backup-*` (13 directories, latest `sma-backup-phase9-final-2026-12-18` with `MANIFEST.sha256`) and `D:/wamp64/www/wordpressProjects/_backups/` (file-level snapshots with manifests). These are **file** backups, not database backups. |
| Database dump (`*.sql`, `*.sql.gz`) | **None found** in the plugin root, `wp-content/plugins`, `wp-content`, or the WordPress root. |
| `mysqldump.exe` | Available at `D:/wamp64/bin/mysql/mysql9.1.0/bin/mysqldump.exe`. |
| Restoration verification | **Not found / not verified.** No record of a database restore test was located. |
| Integrity evidence | Phase 9 records: `REPAIR TABLE` on Action Scheduler actions/claims (CHECK OK), `TRUNCATE` of the ~87M-row Action Scheduler logs table (about 8 GB), `CHECK TABLE` on all 76 MyISAM tables (all OK). This mission re-checked only the four Action Scheduler tables: all OK. |
| Backup/restore freshness | No dated DB backup was found newer than the 2026-12-18 environment repair. |

## 8. Evidence sources used

- Local files: `wp-config.php`, `wp-includes/version.php`,
  `wp-content/plugins/{woocommerce,dokan-lite,synergy-multivendor-agents}/…`,
  `cypress.config.js`, `package.json`, `phpunit.xml.dist`, `composer.json`,
  `tests/bootstrap.php`, `tests/verify-phpunit-modes.php`,
  `tests/integration/README.md`, `tests/integration-http/README.md` and
  `PREFLIGHT.md`, `tests/live/*.php`, `src/Plugin.php`,
  `src/Commercial/TestSupport/*.php`,
  `src/Commercial/Settlement/TestPaymentAdapter.php`,
  `cypress/e2e/16-dokan-absent-fallback.spec.cy.js`,
  `cypress/support/e2e-gate.js`, `cypress/support/e2e.js`.
- Read-only MySQL queries: `information_schema.tables`, `SHOW VARIABLES`,
  `wp_options`, `wp_users`/`wp_usermeta`, `CHECK TABLE` on Action Scheduler
  tables.
- Logs (read-only): `D:/wamp64/logs/mysql.log`, `D:/wamp64/logs/php_error.log`,
  `wp-content/debug.log`, `docs/reports/evidence/readiness-2026-12-19/*`.
- Project documents: `docs/phases/phase-09/ACCEPTANCE_RECORD.md`,
  `docs/reports/comprehensive-product-audit-and-e2e-coverage-report.md`
  §16.2, §21.3, §21.4, §21.10, `docs/testing/release-gates.md`,
  `docs/testing/QA_EVIDENCE.md`, `docs/phases/phase-10/EXECUTION_PLAN.md`,
  `docs/phases/phase-10/RISK_AND_TECHNICAL_DEBT_REGISTER.md`.

No application code, test code, fixture, database table, WordPress option,
plugin state or configuration was changed during this inventory.
