# Evidence manifest — Final Release Readiness & Financial Remediation (2026-12-25)

Folder: `docs/reports/evidence/final-release-readiness-2026-12-24/`.
Report: `docs/phases/final-release-readiness/FINAL-RELEASE-READINESS-EXECUTION-REPORT.md`.
All timestamps are UTC. `SHA256SUMS` covers every file in this folder except
itself; verify with `sha256sum -c SHA256SUMS` from this folder.

## 1. Files

| File | What it records | Result |
| --- | --- | --- |
| `php-lint.txt` | `php -l` for 176 changed/new PHP files under PHP 8.2.27 and 7.4.33 | 352 "No syntax errors", 0 errors |
| `static-harness.txt` | `tests/security-phase1-static.php` under PHP 8.2.27 and 7.4.33 | 745 passed both runtimes, exit 0 |
| `php-unit-all-runners.txt` | All `tests/unit/run-*.php` runners under PHP 8.2.27 | 47 total, 47 PASS, 0 FAIL |
| `phpunit-unit.log` | `vendor/bin/phpunit --testsuite unit` | OK (18 tests, 18 assertions) |
| `phpunit-integration.log` | `vendor/bin/phpunit --testsuite integration` (default mode) | 34 skipped, exit 0 — BLOCKED (no isolated WP+WC+Dokan environment) |
| `cypress-02-manager-flows.log` | Cypress E2E spec 02 (temporary admin `sma_rr_temp_admin`) | 10/10 pass, exit 0 |
| `cypress-24-admin-defaults-and-settlement.log` | Cypress E2E spec 24, includes payment gateway settings read-only contract test | 9/9 pass, exit 0 |
| `cypress-41-settlement-reject-cancel.log` | Spec 41, attempt 1 | 3/4, exit 1 — test bug (top-level `verifyBatch(created)` ran with `undefined`) |
| `cypress-41-settlement-reject-cancel-attempt2.log` | Spec 41, attempt 2 (before fix) | 3/4, exit 1 — same test bug |
| `cypress-41-settlement-reject-cancel-attempt3.log` | Spec 41, attempt 3 after fixing the test call order (assertions unchanged) | 4/4 pass, exit 0 |
| `cypress-42-woo-refund-cancel-duplicate.log` | Cypress E2E spec 42 | 3/3 pass, exit 0 |
| `cypress-43-marketer-affiliate-lifecycle-gaps.log` | Cypress E2E spec 43 | 3/3 pass, exit 0 |
| `cypress-component-suite.log` | Component suite, run 1 (before test-contract update) | 38 specs, 256 tests, 253 pass, 3 fail in `smaAdminApi-jest` (old GET assertions) |
| `cypress-component-smaAdminApi-jest-rerun.log` | Focused rerun of `smaAdminApi-jest` after updating assertions to the D-08 POST JSON contract (+ one new disable-flag test) | 21/21 pass, exit 0 |
| `cypress-component-suite-rerun.log` | Component suite, run 2 | 38 specs, 257 tests, 256 pass, 1 fail in `commission-settings-jest` (timing: initial GET count was 2, not 1) |
| `cypress-component-suite-final.log` | Component suite, run 3 after making the refetch test compare before/after counts | 38 specs, 257/257 pass, exit 0 |
| `cypress-focused-run-meta.log` | Start/end markers for every Cypress run | — |
| `cleanup-and-health.txt` | Fixture resets, deletion of temporary admin ID 479, post-cleanup probe, curl health checks, bounded debug-log scan | resets exit 0; user removed; home/REST 200; maintenance absent; no fatal lines |
| `journal-sequence-and-users-probe.txt` | Read-only probe: financial tables, sequence rows, seller and `sma_e2e*` login prefix counts | entries/records sequence 133; `sma_e2e` users 37; no login values printed |
| `wp-cli-runtime-baseline.txt` | WP version, plugin and theme list with status/version | WP 7.2; plugin 1.0.1; WC 10.4.5; Dokan Lite 5.3.11 |
| `tooling-versions.txt` | PHP CLI 8.2.27, PHP 7.4.33, Node, npm, Cypress, PHPUnit, WP-CLI | recorded |
| `changed-files-sha256.txt` | Full `git status --porcelain`, SHA-256 of tracked modified non-build files, SHA-256 of the named new workstream source/test/spec files | listed |
| `debug-log-bounded-extract.txt` | Last 400 KB of `wp-content/debug.log`, filtered to fatal/warning lines that reference this plugin or any Fatal | no matching lines |

## 2. Notes and limits

- No real payment gateway is connected or configured. Probe shows the
  adapter option absent (default `test_adapter`), callback secret not
  configured, and `real_gateway_connected=false`.
- `test_adapter` is a network-free test adapter. A pass with it is not proof
  of real gateway connectivity.
- The financial journal grew from 122 entries (WP10-4 record) to 133 entries
  because the fixture-backed E2E runs posted entries. It stays balanced
  (debit 3325.000000 = credit 3325.000000), 0 defects, 0 non-posted entries.
  Journal entries are append-only; fixture resets do not delete them.
- `journal-sequence-and-users-probe.txt` also shows a sequence row with
  `scope_key = x`, `last_sequence = 0`. No journal entry uses that scope.
  Recorded only; no change was made.
- The first probe query for the sequence table failed because the script used
  the wrong table name (`sma_financial_sequences`). The correct table is
  `wp_sma_financial_sequence`; see `journal-sequence-and-users-probe.txt`.
- Only the focused E2E specs 02, 24, 41, 42 and 43 ran for this workstream.
  No full 45-spec rerun was done.
- The temporary admin `sma_rr_temp_admin` (ID 479) was deleted; pre-existing
  `sma_e2e*` fixture accounts remain.
- The new payment gateway card in the admin Settings page was not viewed in a
  browser in this workstream. Spec 24 checks the settings response contract
  through the fixture mock; that is not a visual check.

## 3. Reproduce key checks

Run from the plugin root. For Cypress E2E, unset all proxy variables and set
`NO_PROXY=projects.test,localhost,127.0.0.1`, `SMA_E2E_BASE_URL=http://projects.test`,
and a valid admin login in `SMA_E2E_USER` / `SMA_E2E_PASSWORD`.

```
php -l <file>                                   # both PHP runtimes
php tests/security-phase1-static.php
for f in tests/unit/run-*.php; do php "$f"; done
vendor/bin/phpunit --testsuite unit
vendor/bin/phpunit --testsuite integration --do-not-cache-result
npx cypress run --e2e --browser electron --spec "cypress/e2e/41-settlement-reject-cancel.spec.cy.js"
npx cypress run --component --browser electron
php tests/live/settlement-fixture.php reset    # same for lifecycle/product-write/probe-admin/woo-checkout
```
