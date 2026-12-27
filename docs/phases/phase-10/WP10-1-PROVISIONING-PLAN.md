# WP10-1 — Isolated Test Environment Provisioning Plan

> **Mission:** WP10-1 — Test Environment & Prerequisite Readiness (Phase 10).
> **Date:** 2026-12-22.
> **Status:** PLAN ONLY — no environment, database, vhost, service, plugin or
> configuration was created or changed.
> **Rule:** Creating a new isolated environment, database, VM, container stack
> or cloned site requires separate explicit Product Owner authorization
> (WP10-1 brief §8). This document defines what that authorization would
> cover. It authorizes nothing by itself.

## 1. Why isolated environments are needed

The only current environment is the shared active site
`http://projects.test` with Dokan **active**, unrelated plugins and data, and
the live project database `wordpress_projects`. Two Phase 10 prerequisites
cannot be met there without violating the "do not change the active site"
rule:

1. **Dokan-absent verification** (spec 16, 4 pending tests, risk R-01):
   requires a WordPress installation where Dokan is genuinely absent.
2. **PHPUnit integration suite** (34 integration tests, risk R-09 / release
   gate 8): requires an isolated WordPress + WooCommerce + Dokan test
   environment, a dedicated test database, and the WordPress PHPUnit test
   library, per `tests/integration/README.md`.

The active site must not be used for either. The existing
`tests/integration/README.md` documents a manual no-Docker path (Path B) and a
Docker `wp-env` path (Path A). Docker is **not installed** on this machine
(`docker` not found), so the manual WAMP clone path is the realistic option.

## 2. Environment A — Dokan-absent browser environment

### 2.1 Purpose

Run `cypress/e2e/16-dokan-absent-fallback.spec.cy.js` with
`SMA_DOKAN_STATE=absent` and reach 4/4 passed, 0 pending there. Also supports
targeted Dokan-absent PHPUnit additions if approved later.

### 2.2 Proposed architecture

- **New WordPress root:** `D:/wamp64/www/synergy-dokan-absent/` (copy of
  WordPress 7.1.5 core; new `wp-content`).
- **Plugins in the clone:**
  - `synergy-multivendor-agents` (same plugin version as the active site);
  - `woocommerce` 10.4.5 (copy of the active plugin, or matching official
    zip — copy is exact and offline);
  - **no** `dokan-lite` directory and **no** Dokan entry in
    `active_plugins`; no other unrelated plugins from the active site
    (no FakerPress, role manager, order rules, learn dash, etc.).
- **Theme:** a default WordPress theme already present in core (or a copied
  minimal theme). No production-like custom content.
- **Web server:** a new Apache vhost on a spare loopback port (for example
  `http://projects-dokan-absent.test:8899`) or a dedicated port-based vhost.
  Never reuse the `projects.test` vhost or port.
- **WordPress state:** fresh install with:
  - `WP_DEBUG = true`, `WP_DEBUG_LOG = true`;
  - `WP_ENVIRONMENT_TYPE = 'local'`;
  - no `WP_HOME`/`WP_SITEURL` pointing at `projects.test`;
  - test-only admin `sma_e2e_admin` created by an approved fixture process,
    or the fixture scripts adapted to the clone (see §5);
  - plugin active; commercial modules configured only as needed for spec 16
    (the fixture scripts assume the plugin is active).

### 2.3 Proof that Dokan is genuinely absent

Before accepting any spec 16 result in the clone:

1. `active_plugins` contains **no** `dokan-lite/dokan.php` and the plugin
   directory does not exist under the clone's `wp-content/plugins/`.
2. Dokan constants/classes/functions are undefined:
   `DOKAN_PLUGIN_VERSION` / `DOKAN_PLUGIN_FILE` undefined,
   `dokan_get_vendor_by_user_id()` and `dokan_get_store_info()` do not exist,
   `WeDevs\Dokan\Vendor\Vendor` class does not exist.
3. The plugin's detection surface reports unavailable: use a read-only probe
   equivalent to `tests/live/probe-dokan.php` pointed at the clone
   (`SMA_WP_ROOT` env) and confirm `dokan_plugins` is empty and the Dokan
   provider adapter reports not available.
4. Only after those checks: run spec 16 with `SMA_DOKAN_STATE=absent`,
   `SMA_E2E_BASE_URL=<clone URL>`, `SMA_E2E_USER`, `SMA_E2E_PASSWORD`.
   Expected: 4 tests, 4 passed, 0 pending, 0 failed.
5. Record the plugin list, probe output and spec log in a new dated evidence
   folder (never overwrite Phase 9 evidence).

### 2.4 Required resources and versions

| Item | Requirement |
| --- | --- |
| Software | Same as active site: WordPress 7.1.5, WooCommerce 10.4.5, plugin 1.0.1, PHP 8.2.27 (7.4.33 optionally), MySQL 9.1.0, Apache 2.4.62, Node 26.13.1, Cypress 15.17.0 (already cached). |
| Database | New database `sma_dokan_absent_test` on the local MySQL instance, dedicated DB user (least privilege on that database only). Never `wordpress_projects`. |
| Storage | WordPress core copy + plugins: about 0.5–1 GB; fresh database: under 100 MB initially; Cypress screenshots/logs: budget 1–2 GB. |
| Memory | About 1 GB available host RAM for Apache/PHP/MySQL work on the clone; current host has ~4.9 GB free, so this is feasible but must be monitored. |
| Network | Loopback only (`127.0.0.1` and/or `::1`), no public binding, no internet needed; fresh core/plugin copies from local files. No production payment endpoint. |
| Database isolation | Separate database and separate `wp_` prefix; no shared table with `wordpress_projects`; separate DB credentials. |
| Cleanup | Drop or snapshot the clone database and remove the clone document root after verification, or keep it for WP10-3 with a documented owner. |

### 2.5 Setup effort (estimate)

About 1.5–3 hours of safe local work: copy core and selected plugins, create
DB/user, run WP install, configure Apache vhost/port, create fixture admin,
adapt/seed fixtures if needed, run proof-of-absence checks and spec 16.
Contingency: 1 hour for vhost/hosts/loopback quirks (known IPv4/IPv6
behavior on this machine).

### 2.6 Authorization needed

Explicit Product Owner authorization to:

- create a new document root and Apache vhost/port under
  `D:/wamp64/www/` and WAMP Apache configuration;
- create a new database and DB user on the local MySQL server;
- install/configure WordPress in the clone (no effect on the active site);
- run the fixture setup and spec 16 against the clone;
- delete/dispose of the clone after verification (or keep it).

## 3. Environment B — PHPUnit integration environment

### 3.1 Purpose

Execute the PHPUnit integration suite (`RestSecurityTest`,
`RestSecurityExtendedTest`, `RepresentativeAjaxTest`,
`RepresentativeAjaxExtendedTest`, `CapabilityGrantTest`) with
`SMA_TESTS_WP=1` and a real WordPress test-suite bootstrap, reaching
0 skipped and all integration tests passing. Release gate 8.

### 3.2 Options

| Option | Description | Fit on this machine |
| --- | --- | --- |
| B1 — Manual isolated WAMP copy (recommended) | Follow `tests/integration/README.md` Path B: copy WP core + plugin tree (this plugin + WooCommerce + Dokan Lite) to `D:/wamp64/www/synergy-it-test/`, new DB `sma_it_test` on a spare port (e.g. 8899), place WordPress PHPUnit test library at `tests/phpunit` inside the copy, write a `tests/integration/bootstrap-wp.php` loading parent/plugin/WooCommerce/Dokan, then run PHPUnit with `SMA_TESTS_WP=1` and `SMA_INTEGRATION_BOOTSTRAP`. | **Best fit.** No Docker required; uses installed WAMP PHP/MySQL. |
| B2 — Docker `wp-env` | Official WordPress env with its own MySQL. | **Not available** — Docker is not installed; installing Docker Desktop is an infrastructure/service change and needs separate authorization. |
| B3 — Reuse active site | Point tests at the active WP + database. | **Rejected** — violates safety invariant 1 of `tests/integration/README.md` and the no-change rule. |

### 3.3 Proposed architecture (B1)

- **New WordPress root:** `D:/wamp64/www/synergy-it-test/` (WordPress 7.1.5
  core copy without `wp-content` of the active site; new `wp-content`).
- **Plugins in the copy:** `synergy-multivendor-agents` (this plugin),
  `woocommerce` 10.4.5, `dokan-lite` 4.2.4. Parent synergy plugin only if the
  integration tests need it; the integration README's sample bootstrap loads
  it first, so include it only if present/required and approved.
- **Test library:** WordPress core `tests/phpunit` directory (the WordPress
  PHPUnit suite that matches WP 7.1.5, PHPUnit 9.6). This is not present on
  the machine and must be obtained from an approved source (the WordPress
  develop repository/zip). Installing/downloading it is part of the
  authorization.
- **Bootstrap:** `tests/integration/bootstrap-wp.php` in the clone/plugin tree
  following the README pattern, with `WP_TESTS_DIR` pointing at the clone's
  `tests/phpunit`; the bootstrap loads the real plugins on
  `muplugins_loaded` and lets WordPress test suite create its own test
  database tables (WordPress test suite normally uses a dedicated
  `wordpress_test`-style database; it must be configured to a dedicated
  database and never `wordpress_projects`).
- **Database:** dedicated `sma_it_test` (and a dedicated test DB used by the
  WP test library, e.g. `sma_wp_phpunit_test`), with dedicated users.
- **Web server:** optional for PHPUnit integration; needed only if a browser
  or HTTP check is added. Use a spare loopback port (e.g. 8899), never 80/443
  of `projects.test`.
- **Env contract:** `SMA_TESTS_WP=1`,
  `SMA_INTEGRATION_BOOTSTRAP=<absolute path to bootstrap-wp.php>`,
  `WP_TESTS_DIR` set inside the bootstrap; run from the plugin root:
  `php vendor/bin/phpunit --testsuite integration --process-isolation`
  (the README documents `--process-isolation`). The fail-closed checks
  (exit 2/3) must stay intact.
- **NEVER:** point `SMA_INTEGRATION_BOOTSTRAP` at the active site's
  `wp-load.php` or `wordpress_projects` database. The bootstrap must load the
  WordPress test suite, not the active site.

### 3.4 Required resources and versions

| Item | Requirement |
| --- | --- |
| Software | WordPress 7.1.5, WooCommerce 10.4.5, Dokan 4.2.4, plugin 1.0.1, PHP 8.2.27 (also verify PHP 7.4.33 if required), MySQL 9.1.0, PHPUnit 9.6.38 (already in plugin vendor), WordPress PHPUnit test library matching WP 7.1.5. |
| Database | Dedicated test databases (e.g. `sma_it_test` for the WP test suite and, if separate, `sma_it_wp_test`), dedicated users, InnoDB okay; no access to `wordpress_projects`. |
| Storage | Clone core + plugins + WP test library: about 1–1.5 GB; databases: under 200 MB; logs/evidence: 1 GB. |
| Memory | About 1 GB host RAM; PHPUnit `memory_limit = 512M`; MySQL buffers unchanged (256 MB each) — monitor alongside the active site. |
| Network | Local files and loopback only; downloading the WordPress test library requires a one-time network access decision (or an offline copy supplied by the owner). No external payment endpoint. |
| Cleanup | Drop test databases and remove the clone after verification, or keep them as an approved test fixture; never store credentials in the repo. |

### 3.5 Setup effort (estimate)

About 2–4 hours: copy core/plugins, create DB users, obtain/place WP test
library, write and validate `bootstrap-wp.php` in the clone, run the mode
fail-closed checks, then run the integration suite with
`--process-isolation`. Contingency: 1–2 hours for WP test-suite version
alignment and database environment variables.

### 3.6 Authorization needed

Explicit Product Owner authorization to:

- create the isolated WordPress root, vhost/port and plugin copies;
- create dedicated databases and DB users;
- obtain/place the WordPress PHPUnit test library (download or offline copy);
- write the bootstrap file and test configuration in the isolated environment
  (test code in the isolated env; not the active site);
- run the integration suite;
- delete/dispose of or keep the environment.

## 4. Shared infrastructure requirements

If both environments are approved:

- Prefer **two separate databases** (`sma_dokan_absent_test` and
  `sma_it_test`/`sma_it_wp_test`) and separate DB users; do not reuse
  `wordpress_test_env` or any other existing project database.
- Use two separate document roots and two spare loopback ports (or one
  environment reused sequentially only if both scenarios can be kept
  independent; separate is safer).
- Both environments must be backed by a **verified database backup** of the
  active site before any provisioning (see WP10-1 readiness B-03).
- Disk: budget 2–4 GB total; current D: free space is 18 GB (91% used), so
  monitor and reclaim if needed.
- Host RAM: budget about 2 GB for both environments; current free RAM is
  about 4.9 GB.
- Do not disable Dokan, auto-updates, WP-Cron or change the active site's
  `wp-config.php`, options, plugins, theme or database.
- Do not modify the user's PowerShell helper files, existing backups, logs,
  manifests or Phase 9 evidence.

## 5. Fixture and cleanup plan for the new environments

- The live fixture scripts (`tests/live/verification-fixture.php`,
  `settlement-fixture.php`, `woo-checkout-fixture.php`,
  `onboarding-fixture.php`) load WordPress from `dirname(__DIR__, 5)` (five
  levels up from `tests/live`). In a cloned document root they must resolve to
  the clone, not the active site.
- Do not run the active-site fixture scripts against the clone without
  verifying the resolved root path and that `WP_HOME`/`WP_SITEURL` point to
  the clone. A pre-check (printing the resolved WordPress path and DB name
  without credentials, or checking `ABSPATH`) is required before the first
  fixture run.
- In the clone, `sma_e2e_admin` and fixture users must be seeded from scratch
  or the fixture scripts adapted under an approved test-code change. No
  active-site fixture data is copied.
- For spec 16 on the Dokan-absent clone, the fixture needs only the admin
  login and plugin active state; settlement/checkout fixtures are not needed.
- After verification: capture logs/evidence in a new dated directory under
  `docs/reports/evidence/`; do not overwrite Phase 9 logs. Then drop the
  test databases and delete/archive the clone per the owner's decision.
- For Environment B, the WordPress test suite normally creates/drops its own
  test tables in the dedicated test database; confirm that database name is
  not `wordpress_projects` before running.

## 6. Exact authorization checklist

The Product Owner must explicitly approve each item (or decline it, leaving
the related prerequisite BLOCKED):

- [ ] A-01: Create isolated **Dokan-absent** WordPress environment
      (`D:/wamp64/www/synergy-dokan-absent/`, vhost/port, DB
      `sma_dokan_absent_test` + user, WP install + WooCommerce + plugin).
- [ ] A-02: Create isolated **PHPUnit integration** WordPress environment
      (`D:/wamp64/www/synergy-it-test/`, port, DBs `sma_it_test` /
      `sma_wp_phpunit_test` + users, WP core + WooCommerce + Dokan + plugin,
      WordPress PHPUnit test library, bootstrap file).
- [ ] A-03: Network/offline source for the WordPress 7.1.5 PHPUnit test
      library (download approval or owner-provided copy).
- [ ] A-04: Create a verified database backup of `wordpress_projects` before
      provisioning (dated `mysqldump`, location and retention approved).
- [ ] A-05: Run fixture setup and the specified Cypress/PHPUnit scenarios in
      the isolated environments (no active-site changes).
- [ ] A-06: Cleanup decision: delete or retain the isolated environments after
      verification.
- [ ] A-07 (separate from provisioning): any change to the active site's
      auto-update/cron/maintenance handling or to Cypress support code for
      maintenance-mode pre-checks.
- [ ] A-08 (optional, separate): any corrective database/config work from
      WP10-1 readiness §2.5 (backup procedure, log rotation, MyISAM cleanup
      or conversion).

Until these are approved, the corresponding prerequisites stay
**REQUIRES AUTHORIZATION / BLOCKED**, and WP10-2 proceeds only within the
current environment under the documented run procedure.

## 7. Boundary confirmation

This plan creates nothing. It does not run provisioning commands, does not
modify WAMP, Apache, MySQL, WordPress, Dokan or any plugin, and does not
authorize its own actions. Provisioning begins only after explicit Product
Owner approval of the items in §6.
