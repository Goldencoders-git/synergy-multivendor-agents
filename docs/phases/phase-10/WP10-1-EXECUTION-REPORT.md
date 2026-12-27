# WP10-1 — Execution Report

> **Mission:** WP10-1 — Test Environment & Prerequisite Readiness (Phase 10),
> under the Product Owner-approved Phase 10 scope.
> **Date:** 2026-12-22.
> **Mission type:** environment inspection and readiness documentation only.
> **Stop condition:** delivered for Product Owner review. WP10-2 has **not**
> started.

## 1. Completion status

**WP10-1 COMPLETE — with explicitly BLOCKED and REQUIRES AUTHORIZATION
items, no unauthorized changes.**

All safe inspections were performed and every prerequisite was classified.
The two isolated environments (Dokan-absent browser, PHPUnit integration) are
not available and require Product Owner authorization. No application code,
test code, assertion, fixture, timeout, database schema/table, dependency,
WordPress or plugin configuration, payment setting, Dokan state or historical
Phase 9 evidence was changed. No Git command was run. No PowerShell helper was
modified.

## 2. What was inspected (read-only)

- Project root, WordPress root, active site URL and host mapping.
- Versions: WordPress 7.1.5, PHP 8.2.27 and 7.4.33, MySQL 9.1.0,
  WooCommerce 10.4.5, Dokan 4.2.4, Node 26.13.1, npm 12.2.2, Cypress
  15.17.0 (Electron 37.6.0), PHPUnit 9.6.38, webpack 5.112.2, Apache
  2.4.62, plugin 1.0.1.
- Active plugins and relevant WordPress options (`sma_commercial_modules`,
  schema versions, HPOS, test-gateway and payment options, auto-update
  options, cron schedule).
- MySQL engine mix, table sizes, row counts, Action Scheduler state,
  `CHECK TABLE` on the four Action Scheduler tables (all OK), MySQL log
  warnings, PHP/WordPress logs, disk and memory.
- Cypress config, spec counts, e2e/component gates, artifacts and browser
  cache; PHPUnit config, mode contract, integration suite prerequisites,
  unit runner count.
- Test-only checkout gateway and settlement adapter guards; fixture scripts
  and current fixture state.
- Existing backups, manifests and evidence directories.
- Read-only HTTP probes: `http://projects.test/` returned HTTP 200 (4.29 s
  IPv4; 2.98 s over `[::1]`). No `.maintenance` file; `wp-content/upgrade/`
  has only `index.php`.

The full test suite was **not** run in this mission, per the mission rule.
No fixture seed, reset or cleanup script was executed.

## 3. Environment inventory summary

- **Active environment:** one shared local WAMP site at
  `http://projects.test`, WordPress 7.1.5, WooCommerce 10.4.5, Dokan 4.2.4
  active, this plugin active, plus unrelated plugins and data. Database
  `wordpress_projects` (197 MB, 144 tables: 77 MyISAM 190.8 MB, 67 InnoDB
  6.2 MB). The plugin's own tables are all InnoDB.
- **Host:** ~15.9 GB RAM (~4.9 GB free); D: 18 GB free of 175 GB (91% used);
  C: 16 GB free (91% used).
- **Test tools:** Cypress 15.17.0 binary present in
  `E:\HermesData\tools\CypressCache`; PHPUnit 9.6.38 present; 46 PHP unit
  runners; 41 E2E specs; 41 component/unit spec files; WordPress PHPUnit test
  library absent; Docker absent.
- **WP-CLI:** `D:\wp-cli\wp.bat` and `wp-cli.phar` exist; `wp` is not on the
  Git Bash PATH.

## 4. Database and backup assessment

- **Storage engines:** server default is MyISAM. Plugin tables are InnoDB;
  WordPress core, WooCommerce core tables and Action Scheduler are MyISAM.
  MySQL log shows mixed InnoDB/MyISAM deprecation warnings.
- **Growth risk:** `wp_arm_rule_executions` (unrelated plugin data) is
  MyISAM, 175.5 MB, ~1.13M rows and dominates the database. `wp_options`
  (MyISAM, 6.3 MB) and the plugin's InnoDB notification audit table (2.3 MB)
  are secondary.
- **Action Scheduler:** healthy at inspection. Actions 1,414 (995 complete,
  407 failed historical, 12 pending), claims 48, logs 452, groups 18;
  `CHECK TABLE` OK on all four. Phase 9's ~8 GB log-growth incident and
  2026-12-18 repair remain the historical basis for the risk.
- **Backup/recovery:** file-level backups exist (`sma-backup-*` and
  `_backups/*` with manifests), but **no database dump and no restore
  verification record were found**. `mysqldump.exe` exists. This is
  classified **BLOCKED** and a dated backup operation is recommended (not
  executed; needs authorization).
- **Disk concern:** 18 GB free and a 191 MB growing `debug.log`; the prior
  incident filled the disk to about 94%. Monitor before long runs.

## 5. Cypress/PHPUnit readiness

- **Cypress:** config intact; command `npm run test:cypress:e2e`; browser
  binary ready; env contract (`SMA_E2E_BASE_URL`, `SMA_E2E_USER`,
  `SMA_E2E_PASSWORD`, optional admin slug/path, `SMA_DOKAN_STATE`) and
  self-skip gates intact. Spec 16 stays pending without an isolated
  Dokan-absent environment. Parallel E2E runs are unsafe and must stay
  disabled. Fixture seed before a full run is required; current
  `sma_e2e_verif_rep` state is stale; leftover `sma_e2e_*` accounts exist.
  Status: **READY WITH LIMITATIONS**.
- **PHPUnit unit/static:** PHPUnit 9.6.38 and both PHP runtimes present;
  unit track and static harness ready. Status: **READY**.
- **PHPUnit integration:** 34 tests skip in default mode; no isolated
  environment, no dedicated test database, no WordPress PHPUnit test library
  and no bootstrap. Status: **BLOCKED** (Env B authorization needed).

## 6. WooCommerce and Settlement test safety

- `TestCheckoutGateway` and `TestCheckoutGatewayIntegration` are registered
  only when `sma_e2e_mock_gateway_enabled` is exactly `'1'`. The option is
  currently **absent**, so the gateway is inert. No production payment
  setting was changed.
- `TestPaymentAdapter` is the only shipped adapter: no network I/O, no
  endpoint, no credentials; callback secret and test-script options are
  absent (fail-closed default).
- Fixture scripts create/reset only `sma_e2e_*` fixture records, restore the
  temporary `seller` role setting, and remove the mock gateway option on
  reset. No real payment operation occurred.
- Residual limitation: interrupted runs leave fixture records (observed
  leftovers), and cleanup does not cover every legacy fixture prefix. Status:
  **READY WITH LIMITATIONS**.

## 7. Dokan environment readiness

- **Dokan-present:** Dokan 4.2.4 active on the active site; usable under the
  documented fixture/window procedure. Status: **READY WITH LIMITATIONS**.
- **Dokan-absent:** no isolated copy; spec 16 has 4 pending tests. Status:
  **BLOCKED**; requires an isolated without-Dokan environment (Env A in the
  provisioning plan). No Dokan setting was changed.

## 8. Automatic-update interference strategy

- Core auto-updates are enabled (`auto_update_core_dev/minor/major =
  enabled`); plugin updates limited to one unrelated plugin; themes none.
- Next `wp_version_check` slot: **2026-12-22 21:58:04 UTC**, matching the
  historical maintenance window near 21:58 UTC. `auto_updater.lock` exists;
  a previous update attempt for WordPress 7.2 is recorded as failed.
- Safe strategy: schedule full runs outside the window (finish ≥15 minutes
  before the next 21:58 UTC slot and start after the window), pre-flight
  `GET /wp-json/` for HTTP 200 and check `.maintenance` age, and treat a
  503/maintenance event as an infrastructure failure, not an application
  defect. No configuration change was proposed.
- Runner-level maintenance detection does not exist now. Adding it is a
  test-support change, classified **REQUIRES AUTHORIZATION**.

## 9. Files created or updated

Created (new documentation only):

- `docs/phases/phase-10/WP10-1-ENVIRONMENT-INVENTORY.md`
- `docs/phases/phase-10/WP10-1-READINESS-ASSESSMENT.md`
- `docs/phases/phase-10/WP10-1-PROVISIONING-PLAN.md`
- `docs/phases/phase-10/WP10-1-EXECUTION-REPORT.md` (this file)

No existing file was modified. No application, test, configuration, database
or evidence file was touched.

## 10. Exact blockers and required authorizations

1. **B-01 / Env B** — PHPUnit integration environment: new WordPress copy,
   dedicated test databases/users, WooCommerce 10.4.5, Dokan 4.2.4, plugin,
   WordPress 7.1.5 PHPUnit test library, bootstrap file. **Needs explicit
   Product Owner authorization** (provisioning plan §3, §6).
2. **B-02 / Env A** — Dokan-absent environment: new WordPress copy without
   Dokan, dedicated database/user, vhost/port, fixture setup, proof of Dokan
   absence, spec 16 run. **Needs explicit authorization** (plan §2, §6).
3. **B-03** — Database backup/restore: dated `mysqldump` of
   `wordpress_projects` before risky runs and optional restore test into a
   separate database. **Needs authorization** for file creation/location and
   a restore database.
4. **B-04** — Maintenance window: safe scheduling is usable now; any change
   to auto-update/cron settings or a runner maintenance-mode pre-check
   **needs authorization**.
5. **B-05** — Full isolation of E2E (separate from Env A/B) **needs
   authorization**; until then E2E runs on the active site with fixture
   discipline.
6. **B-06** — Fixture cleanup gaps (`sma_e2e_cust_*`, `sma_e2e_ui_rep_*`,
   `sma_e2e_rep`, `sma_e2e_admin2` leftovers): test-code or operator decision
   needed; not changed in WP10-1.
7. **B-07** — Real payment provider and multi-process MySQL verification
   remain out of scope / BLOCKED / deferred; no authorization granted.

Recommended non-blocking corrective operations (document only, not executed):
database backup procedure; `debug.log` rotation; review of the 175.5 MB
unrelated `wp_arm_rule_executions` table and mixed MyISAM/InnoDB storage
(these need owner approval; details and impacts are in the readiness
assessment §2.5).

## 11. Recommended next action for WP10-2

**Proceed with WP10-2 (regression coverage completion) in the current
environment**, because it needs no isolated environment and no product change:

- Use the documented pre-run procedure: confirm site HTTP 200 and no fresh
  `.maintenance`, avoid the 21:58 UTC auto-update slot, run
  `php tests/live/verification-fixture.php seed` before the full E2E run, and
  keep runs serial.
- Add/extend browser coverage only for the approved WP10-2 gaps (settlement
  reject/cancel branches, WooCommerce refund/cancel and duplicate/idempotency
  branches using the test-only local gateway, Marketer/Affiliate pending and
  terminated transitions within the existing vocabulary, Representative
  own-settings cross-user isolation), keeping all existing negative
  assertions intact.
- Record any newly discovered product defect with evidence and route it to
  the separate corrective side phase; escalate critical security,
  data-integrity or financial-safety findings immediately.
- In parallel, ask the Product Owner to decide the authorization checklist in
  [WP10-1-PROVISIONING-PLAN.md](./WP10-1-PROVISIONING-PLAN.md) §6, so WP10-3
  can run the Dokan-absent and PHPUnit integration gates.
- Stop after WP10-1 delivery; do not start WP10-2 until the Product Owner
  reviews this report.

## 12. Boundary confirmation

No application code, test code, assertion, fixture, timeout, dependency,
database schema/table, WordPress or plugin configuration, payment setting,
Dokan state, PowerShell helper, Git state or historical Phase 9 evidence was
changed. Every blocked or authorization-requiring prerequisite is reported as
such; none is marked READY.
