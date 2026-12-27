# WP10-1 — Test Environment Readiness Assessment

> **Mission:** WP10-1 — Test Environment & Prerequisite Readiness (Phase 10).
> **Date:** 2026-12-22.
> **Type:** assessment only; no configuration, infrastructure, test or
> application change.
> **Inventory basis:** [WP10-1-ENVIRONMENT-INVENTORY.md](./WP10-1-ENVIRONMENT-INVENTORY.md).
> **Statuses used:** READY / READY WITH LIMITATIONS / BLOCKED /
> REQUIRES AUTHORIZATION / NOT ASSESSED.

## 1. Classification summary

| # | Prerequisite | Status | Short reason |
| --- | --- | --- | --- |
| 1 | Project root and active WordPress identified | READY | Plugin active on `http://projects.test`; versions recorded. |
| 2 | PHP unit suites and static harness runtime | READY | PHP 8.2.27 and 7.4.33 present; PHPUnit 9.6.38 present; runners exist. |
| 3 | React component/Cypress runtime | READY | Cypress 15.17.0 binary present in configured cache; config intact. |
| 4 | Cypress browser E2E against current site | READY WITH LIMITATIONS | Works on the active Dokan site; spec 16 stays pending; fixture seed needed; auto-update window risk; shared site. |
| 5 | Fixture and seed-data readiness | READY WITH LIMITATIONS | Seed/reset scripts exist and are fixture-scoped; current state is stale; leftover `sma_e2e_*` users not covered by cleanup; seed must run before full E2E. |
| 6 | WooCommerce and local payment test safety | READY WITH LIMITATIONS | Mock gateway option is absent (inert); settlement adapter has no network path or credentials; callbacks fail-closed; safe for sandbox tests only. |
| 7 | Dokan-present testing | READY WITH LIMITATIONS | Dokan 4.2.4 active on the site; Spec 15 ran in Phase 9; changing Dokan state is not authorized. |
| 8 | Database engine stability (MyISAM/Action Scheduler) | READY WITH LIMITATIONS | Action Scheduler tables check OK and are small now; 77 MyISAM tables; 175.5 MB unrelated MyISAM table; 91% disk used; historical OOM corruption. |
| 9 | Database backup and restore readiness | BLOCKED | No database dump or restore record found; only file-level backups; creating a DB backup needs authorization and a defined location. |
| 10 | WordPress automatic-update interference | READY WITH LIMITATIONS | Auto-updates are enabled and the next window is due 21:58 UTC; safe-window scheduling is usable; no maintenance-mode pre-check exists in the test runner. |
| 11 | Maintenance-mode failure clarity in the test runner | REQUIRES AUTHORIZATION | Adding a maintenance-mode/infrastructure pre-check changes test code; not authorized in WP10-1. Current behavior is a normal failing request (503), not a distinct infrastructure failure. |
| 12 | PHPUnit integration suite prerequisite | BLOCKED | No isolated WordPress + WooCommerce + Dokan environment, no dedicated test database, no WordPress PHPUnit test library, no bootstrap file. |
| 13 | Dokan-absent browser environment (spec 16) | BLOCKED | Dokan is active on the only site; no isolated without-Dokan copy exists. |
| 14 | Isolated test environments (Dokan-absent and integration) | REQUIRES AUTHORIZATION | Provisioning a clone, database and vhost/port is an infrastructure change. Plan: [WP10-1-PROVISIONING-PLAN.md](./WP10-1-PROVISIONING-PLAN.md). |
| 15 | Separate database for testing | REQUIRES AUTHORIZATION | Other local databases exist but belong to other projects; creating a dedicated test database needs authorization. |
| 16 | Real payment provider test readiness | BLOCKED (by scope) | No approved provider, credentials or endpoint; real-money execution is excluded from Phase 10. Not needed for the current regression plan. |
| 17 | Real multi-process MySQL concurrency verification | REQUIRES AUTHORIZATION (deferred) | Requires separate infrastructure authorization; simulator evidence only (R-11). Not needed for WP10-1 completion. |
| 18 | Environment isolation and reproducibility | REQUIRES AUTHORIZATION | Current tests run on the shared active site; full isolation needs the provisioning plan. |
| 19 | Live durable financial journal state (R-17) | READY WITH LIMITATIONS | Schema marker `sma_financial_schema_version = 2`; 7 `wp_sma_financial*` tables present; no read/write test was run and no schema change was made. |
| 20 | WP-CLI / integration-HTTP harness | READY WITH LIMITATIONS | `D:\wp-cli\wp.bat` and `wp-cli.phar` exist; `wp` is not on the Git Bash PATH; harness credentials are not present and live runs remain approval-gated. |
| 21 | Host resources (memory/disk) | READY WITH LIMITATIONS | ~15.9 GB RAM (~4.9 GB free); D: has 18 GB free (91% used); `debug.log` is ~191 MB and growing; prior 8 GB DB log growth incident. |

## 2. Database stability assessment

### 2.1 Storage engines

- The MySQL server default is **MyISAM**; `wordpress_projects` has **77
  MyISAM tables (190.8 MB)** and 67 InnoDB tables (6.2 MB).
- All plugin-owned tables (`wp_sma_*`, including the 7 financial tables) are
  **InnoDB**. The plugin does not create MyISAM tables.
- WordPress core, many WooCommerce tables and the Action Scheduler tables are
  MyISAM on this site.
- MySQL 9.1.0 logs deprecation warnings for statements/transactions that
  write both InnoDB and MyISAM tables (observed in `mysql.log` on
  2026-12-21/22). This is an engine-mix risk, not a current failure.

### 2.2 Growth and expensive-operation risks

| Table | Engine | Size / rows | Risk |
| --- | --- | --- | --- |
| `wp_arm_rule_executions` | MyISAM | 175.5 MB, ~1.13M rows | Largest table in the database; belongs to the unrelated `arm`/role-manager data; dominates DB size and disk use. |
| `wp_options` | MyISAM | 6.3 MB, 953 rows | MyISAM table; growing options/transients make `CHECK`/repair slower. |
| `wp_arm_backtrace_log`, `wp_arm_audit_log` | MyISAM | 3.8 MB + 0.7 MB | Unrelated log tables; growth risk. |
| `wp_actionscheduler_actions` / `_logs` / `_claims` | MyISAM | 0.64 MB / 0.06 MB / <0.01 MB | Previously the failure point: on 2026-12-18 the logs table held ~87.36M rows (~8 GB) after a MySQL out-of-memory crash corrupted the actions/claims tables. Now 452 log rows. |
| `wp_sma_notification_audit` | InnoDB | 2.3 MB, 4,317 rows | Largest plugin-owned table; InnoDB, moderate growth. |
| `wp_woocommerce_sessions` | MyISAM | 0.7 MB, 131 rows | Session table; MyISAM. |

### 2.3 Action Scheduler health (read-only check on 2026-12-22)

- `CHECK TABLE` results: `wp_actionscheduler_actions` **OK**,
  `wp_actionscheduler_claims` **OK**, `wp_actionscheduler_groups` **OK**,
  `wp_actionscheduler_logs` **OK**.
- Row state: actions 1,414 (complete 995, failed 407, pending 12), claims 48,
  logs 452, groups 18.
- Assessment: healthy at inspection time. The 407 failed actions are historical
  rows, not a current corruption signal. No repair or truncation was done.
- A full 77-table MyISAM `CHECK TABLE` was not repeated (the large
  `wp_arm_rule_executions` table makes it slow); Phase 9 recorded all 76
  MyISAM tables OK after the 2026-12-18 repair.

### 2.4 Backup and restore

- File-level backups exist for plugin/code/doc changes
  (`sma-backup-*`, `_backups/*`) with manifests.
- **No database dump (`*.sql` / `*.sql.gz`) was found** in the inspected
  locations, and **no restore verification record** was found.
- `mysqldump.exe` is installed and can produce a dump, but running it creates
  a new file and uses server I/O; this was not authorized in WP10-1.
- Diagnosis: database backup readiness is **BLOCKED**. A release-candidate
  run without a recent verified database backup would risk the accepted
  evidence trail and the historical data on this shared site.

### 2.5 Recommended corrective operations (document only — not executed)

| Recommendation | Expected impact | Backup required | Authorization needed |
| --- | --- | --- | --- |
| Create a database dump before each full regression: `mysqldump` of `wordpress_projects` to a dated file outside the project tree (or an approved backup folder). | Read-only on data; temporary server I/O; consumes disk (expect tens to hundreds of MB; current DB ~197 MB logical). | This dump itself is the backup. | **Yes** — file creation, server load and backup location decision. |
| Verify restore by importing the dump into a **separate** disposable database. | No effect on the active database; temporary disk use. | Existing dump. | **Yes** — creating a database. |
| Add a pre-run manual or scripted `mysqldump` step to the run procedure, with retention and size checks. | Prevents loss of evidence/data and gives a rollback point. | Same. | **Yes** — configuration/process approval. |
| Review/retire the 175 MB `wp_arm_rule_executions` data (if unrelated to this site's needs). | Frees most of the 197 MB database and reduces disk pressure. | Database dump required first. | **Yes** — data deletion is destructive and outside this plugin's ownership. |
| Convert MyISAM tables to InnoDB (optional, long-term). | Removes mixed-engine deprecation warnings and crash-corruption exposure; rewrites tables and changes locking. | Full database dump required. | **Yes** — explicit schema/storage change; excluded from WP10-1. |
| Remove/rotate the ~191 MB `wp-content/debug.log`. | Frees disk and makes diagnostics readable. | Archive copy if log evidence is needed. | **Yes** — log is a historical artifact; do not delete without approval. |

No corrective operation was executed.

## 3. WordPress automatic-update interference

### 3.1 Findings

- Core auto-updates are enabled: `auto_update_core_dev`,
  `auto_update_core_minor` and `auto_update_core_major` all have value
  `enabled`.
- Plugin auto-updates: only an unrelated plugin (`RTL-CareUnit`) is enabled;
  theme auto-updates: none.
- The cron entry `wp_version_check` is scheduled for **2026-12-22 21:58:04
  UTC** (twicedaily), matching the historical failure window near 21:58 UTC.
- `auto_updater.lock` exists (value 1,797,944,445 = 2026-12-22 13:00:45 UTC).
- `auto_core_update_notified` records a failure for WordPress 7.2.
- Historical evidence: auto-update attempts left `.maintenance` (HTTP 503 for
  up to 600 s) and caused unrelated spec failures on 2026-12-16/17 and
  2026-12-22; the site was running WordPress 7.1.5 at inspection.
- `.maintenance` currently does **not** exist; `wp-content/upgrade/` is empty
  except `index.php`.

### 3.2 Interference risk

A full E2E run takes about 65–80 minutes. A run that overlaps 21:58 UTC can
hit the auto-update maintenance lock and fail unrelated specs with HTTP 503.
The previous Phase 9 attempt failed this way. This is an environment
failure, not an application failure.

### 3.3 Safe testing-window strategy (recommended, no config change)

1. **Schedule full-suite runs outside the update window.** Start a full run
   after the daily window has passed and finish at least 15 minutes before
   the next 21:58 UTC slot. Because the window recurs every 12 hours
   (`wp_version_check` is twicedaily; actual core update attempts occurred
   near 21:58 UTC), verify the next cron slot with a read-only check and
   keep a 10-minute buffer after it.
2. **Pre-flight check before starting a run** (read-only):
   - request `http://projects.test/wp-json/` and require HTTP 200;
   - confirm `D:/wamp64/www/wordpressProjects/.maintenance` does not exist
     or is older than 600 seconds;
   - confirm the server clock/cron slot does not overlap the planned run
     duration.
3. **If HTTP 503 appears during a run:** stop the run, check for
   `.maintenance` and the debug log for `Automatic updates starting...`,
   wait for the lock to expire (or for the approved operator to handle it),
   then rerun. Do not treat these failures as application defects.
4. **No configuration change is proposed here.** Disabling WP-Cron or
   auto-updates (`DISABLE_WP_CRON`, `AUTOMATIC_UPDATER_DISABLED`,
   `auto_update_core_*` options) requires explicit Product Owner
   authorization and would change the site's behavior. WP10-1 did not make
   any such change.

### 3.4 Test-runner maintenance detection

Current behavior: the Cypress runner has no explicit maintenance-mode check.
A `.maintenance` lock returns HTTP 503 for every request; specs fail on
normal assertions or timeouts. This can look like an application failure.

Adding a pre-test hook (for example checking `/wp-json/` and `.maintenance`
in a support file or wrapper script and aborting with a clear
"infrastructure: WordPress maintenance mode" message) would change test
code/test support. It is **not authorized** in WP10-1. Status:
**REQUIRES AUTHORIZATION**. Until then, the operator pre-flight check in
§3.3 is the mitigation.

## 4. Cypress and PHPUnit readiness

### 4.1 Cypress

| Item | Finding | Status |
| --- | --- | --- |
| Config | `cypress.config.js` present and unchanged; e2e + component projects defined. | READY |
| Full-suite command | `npm run test:cypress:e2e` (`cypress run --e2e --browser electron`). Phase 9 used `node node_modules/cypress/bin/cypress run --e2e --browser electron --spec "cypress/e2e/**/*.spec.cy.js" --config "video=false,screenshotsFolder=/tmp/sma-e2e-full,experimentalMemoryManagement=true,numTestsKeptInMemory=0"`. | READY WITH LIMITATIONS |
| Browser | Cypress 15.17.0 binary and bundled Electron 37.6.0 available in `CYPRESS_CACHE_FOLDER` = `E:\HermesData\tools\CypressCache`. No browser download is needed. | READY |
| Specs | 41 E2E spec files on disk; 41 component/unit spec files across `cypress/components` + `cypress/unit`. | READY |
| Required env | `SMA_E2E_BASE_URL`; login needs `SMA_E2E_USER` and `SMA_E2E_PASSWORD`; optional `SMA_E2E_ADMIN_SLUG`, `SMA_E2E_ADMIN_PATH`. Without base URL every test self-skips (never a pass). | READY WITH LIMITATIONS |
| Required WP state | Active site with WooCommerce + Dokan + plugin; fixture admin `sma_e2e_admin` exists. | READY WITH LIMITATIONS |
| Fixture reset/seed | `verification-fixture.php seed` before a full run; settlement/woo fixtures are enabled/reset by their specs/scripts. Current `verif_rep` state is stale (`personal=approved`, needs `submitted`). | READY WITH LIMITATIONS |
| Artifacts/logs | Defaults: `cypress/videos`, `cypress/screenshots`; Phase 9 logs in `docs/reports/evidence/readiness-2026-12-19/`. Existing historical logs must not be overwritten; new runs should write to a new dated folder. | READY WITH LIMITATIONS |
| Repeatability | Specs share one live site and fixture records; spec 37 resets docs at start; specs 39/40 use fixture scripts. Stale fixture users (`sma_e2e_cust_*`, `sma_e2e_ui_rep_*`, `sma_e2e_rep`, `sma_e2e_admin2`) remain from earlier runs. Cleanup is fixture-scoped but incomplete for those prefixes. | READY WITH LIMITATIONS |
| Parallel execution | Specs mutate shared site state, options and the shared database. Parallel browser runs are **not safe** and must stay disabled (single invocation/serial). | READY WITH LIMITATIONS |
| External services | No real payment provider or production credentials needed. | READY |

Note: the full suite was **not executed** in WP10-1 (mission rule). The
Phase 9 baseline remains the reference (41 specs, 181 tests, 177 passed,
0 failed, 4 pending, exit 0).

### 4.2 PHPUnit

| Item | Finding | Status |
| --- | --- | --- |
| PHPUnit binary | `vendor/bin/phpunit` 9.6.38; works on PHP 8.2.27. | READY |
| Unit track | 46 `tests/unit/run-*.php` runners; PHPUnit `unit` suite maps `tests/unit/*Test.php` with WP stubs. | READY |
| Static harness | `tests/security-phase1-static.php` via `npm run test:php:static`. | READY |
| Mode contract | `tests/verify-phpunit-modes.php` proves default mode skips 34 integration tests and integration mode fails closed (exit 2/3) when misconfigured. | READY |
| Integration suite | 6 PHP files in `tests/integration/`: RestSecurity, RestSecurityExtended, RepresentativeAjax, RepresentativeAjaxExtended, CapabilityGrant, stub base. All skip in default mode (34 skips). | BLOCKED |
| Isolated WP test environment | Absent: no separate WordPress copy, no dedicated test database, no WordPress `tests/phpunit` library, no `tests/integration/bootstrap-wp.php`, no Docker. | BLOCKED |
| Integration bootstrap/env | Requires `SMA_TESTS_WP=1` and `SMA_INTEGRATION_BOOTSTRAP=<path>` to a real WP test-suite bootstrap. The fail-closed behavior was reviewed in source; no integration run was started. | BLOCKED |
| Process isolation | Integration README documents `--process-isolation` for the integration suite. The default PHPUnit config does not enable it. | READY WITH LIMITATIONS |
| Repeatability | Integration tests need a dedicated test database; they must never use `wordpress_projects`. | BLOCKED |

## 5. WooCommerce and payment test safety

| Check | Result | Evidence |
| --- | --- | --- |
| Mock Gateway activation restricted | **Yes.** Both the gateway and the Checkout block integration are registered only when `sma_e2e_mock_gateway_enabled === '1'`. | `src/Plugin.php` lines 143–160; `TestCheckoutGateway.php`; `TestCheckoutGatewayIntegration.php` |
| Current mock gateway state | Option is **absent**; gateway is inert now. | `wp_options` query |
| Production payment settings | Not inspected/modified beyond confirming the test-only options are absent. No real provider code, credentials or endpoint exists in the shipped adapter. | `TestPaymentAdapter.php`; `wp_options` |
| Real credentials or external endpoints | **Not needed.** `TestPaymentAdapter` performs no network I/O; no endpoint exists. Test checkout gateway completes the order locally. | Source inspection |
| Settlement obligations seeding | `tests/live/settlement-fixture.php seed/new` creates fixture-owned affiliate, agreement, product, order and registered commission obligation via the real REST registration path; `reset` removes only fixture-owned records. | `tests/live/settlement-fixture.php` |
| Test configuration isolation | Settlement options are test-only: `sma_commercial_payment_test_script` (absent), `sma_e2e_mock_gateway_enabled` (absent), temporary `seller` role entry in `synergy_representative_setting` restored by reset. | Source inspection; `wp_options` |
| Cleanup safety | Settlement reset deletes only fixture orders/agreements/attributions/commissions/batches/payments and `sma_e2e_settle_*` users, and restores the seller-role snapshot. Woo checkout reset removes only fixture records/users and deletes the mock gateway option. Verification fixture delete removes only `sma_e2e_*` users/orders/products/agreements except leftovers noted in §4.1. | Source inspection |
| Residual risk | If a run is interrupted before reset, fixture records remain (as observed with leftover `sma_e2e_cust_*`/`sma_e2e_ui_rep_*` users). No real financial data is touched by the fixture scripts, but the site does hold historical fixture records. | Database observation |

Classification: **READY WITH LIMITATIONS**. No real payment operation, gateway
dispatch or payment configuration change occurred in WP10-1.

## 6. Dokan environment strategy

### 6.1 Dokan-present

- Dokan 4.2.4 is active on the active site; no Dokan setting was changed.
- The Dokan-present browser spec (spec 15) and other specs ran on this site in
  Phase 9.
- Classification: **READY WITH LIMITATIONS** (shared live site; depends on
  fixture state and update-window scheduling).

### 6.2 Dokan-absent

- Absent: there is no second WordPress installation, no isolated clone, no
  separate database, and no independent plugin configuration for this plugin.
- Spec 16 requires `SMA_DOKAN_STATE=absent`; on this site Dokan is active, so
  its 4 tests remain pending (never passing).
- Current blocker (R-01, acceptance record §3.1): **BLOCKED — requires an
  isolated without-Dokan environment**.
- Requirements for that environment are in
  [WP10-1-PROVISIONING-PLAN.md](./WP10-1-PROVISIONING-PLAN.md) §2:
  separate WordPress root, separate database, Dokan absent at filesystem and
  plugin-list level, same plugin and WooCommerce versions, independent
  configuration, a way to prove Dokan is genuinely absent (plugin list does
  not include `dokan-lite/dokan.php`; Dokan classes/functions/constants
  absent; probe via `tests/live/probe-dokan.php` adapted to the clone), ability
  to run spec 16 with `SMA_DOKAN_STATE=absent` and selected PHPUnit
  non-Dokan integration scenarios, plus backup and cleanup.
- No Dokan deactivation, uninstallation or configuration change was done on
  the active site.

## 7. Isolation and reproducibility

- Current E2E uses the shared local site `http://projects.test`, which also
  runs unrelated plugins (FakerPress, order rules, role manager, test plugins,
  Rule test page) and holds unrelated data (~175 MB in `wp_arm_*`).
- Cypress specs and live fixtures mutate site options and create/delete
  fixture records. That is acceptable only while fixture discipline holds and
  is not the same as full isolation.
- A separate isolated environment is **not available** and **requires
  authorization** to create. The plan is documented in
  [WP10-1-PROVISIONING-PLAN.md](./WP10-1-PROVISIONING-PLAN.md).
- WP10-2 (browser coverage completion) can still run in the current
  environment following the run procedure, because it does not need a
  Dokan-absent copy.

## 8. Blockers and authorization requirements (explicit)

| ID | Blocker / requirement | What is needed |
| --- | --- | --- |
| B-01 | PHPUnit integration suite cannot run | Isolated WP + WooCommerce + Dokan environment with dedicated DB and WordPress PHPUnit test library. See provisioning plan Env B. **Requires Product Owner authorization.** |
| B-02 | Dokan-absent spec 16 cannot run (4 pending) | Isolated without-Dokan environment. See provisioning plan Env A. **Requires Product Owner authorization.** |
| B-03 | Database backup and restore not verified; no DB dump exists | Authorization to create a dated `mysqldump` backup (and optionally a restore test into a separate disposable DB), plus approval of the backup location and retention. |
| B-04 | Maintenance-window interference | No config change authorized. Use the safe-window strategy (§3.3). Any change to auto-update/cron or a runner pre-check **requires authorization**. |
| B-05 | Shared active site / isolation | Full isolated E2E copy would be a third environment or part of Env A; **requires authorization**. Until then, runs use the active site with fixture discipline. |
| B-06 | Fixture cleanup gaps | Leftover `sma_e2e_cust_*`, `sma_e2e_ui_rep_*`, `sma_e2e_rep`, `sma_e2e_admin2` accounts exist. Extending cleanup scripts changes test code (not authorized in WP10-1); record for WP10-2 or operator cleanup decision. |
| B-07 | Real payment provider / multi-process MySQL | Out of scope / deferred; no authorization granted. Keep BLOCKED and report honestly. |

## 9. Boundary confirmation

No prerequisite is marked READY unless the evidence supports it. Blocked and
authorization-required items are not reported as ready. No application code,
test code, assertion, fixture, timeout, schema, database table, dependency,
WordPress/plugin configuration, payment setting, Dokan state or historical
Phase 9 evidence was changed in this mission.
