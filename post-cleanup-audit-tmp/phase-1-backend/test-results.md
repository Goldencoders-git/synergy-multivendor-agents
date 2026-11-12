# Phase 1 — Test Results (Final Battery)

- Date: 2026-10-31
- Runtimes: PHP 7.4.33 (`D:\wamp64\bin\php\php7.4.33\php.exe`) and PHP 8.2.27 (`D:\wamp64\bin\php\php8.2.27\php.exe`).
- Environment discipline: no plugin activation, no external DB changes, no external service contact; integration suites are env-gated and were NEVER executed this phase.
- PASS/FAIL/SKIP/NOT EXECUTED distinctions are explicit per row below.

## 1. Per-suite results (both runtimes)

| # | Suite | Command | 7.4.33 | 8.2.27 | Classification |
| --- | --- | --- | --- | --- | --- |
| 1 | Lint (all current src+tests PHP) | `php -l` sweep — 60 files | 60/60 PASS, 0 FAIL | 60/60 PASS, 0 FAIL | PASS (full sweep) |
| 2 | ValidationUnitTests (REQUIRED pair contracts) | `php tests\unit\run.php` | 18/18 PASS | 18/18 PASS | PASS |
| 3 | HelpersUnitTests (new, step 5) | `php tests\unit\run-representative-helpers.php` | 8/8 PASS | 8/8 PASS | PASS (8.2 emits the documented, non-fatal Tarikh dynamic-property deprecation noise) |
| 4 | CommissionRegressionTests (new, step 6) | `php tests\unit\run-commission-regression.php` | 16/16 PASS | 16/16 PASS | PASS |
| 5 | B1 withdraw admin-delete (new, 7b) | `php tests\unit\run-withdraw-admin-delete-security.php` | 6/6 PASS | 6/6 PASS | PASS |
| 6 | B2 products admin-post security (new, 7a) | `php tests\unit\run-representative-products-security.php` | 16/16 PASS | 16/16 PASS | PASS |
| 7 | B3 meta-box / save-hook XSS (new, 7c) | `php tests\unit\run-representative-metabox-security.php` | 7/7 PASS | 7/7 PASS | PASS |
| 8 | B4 list-table SQL whitelist (new, 7d) | `php tests\unit\run-list-tables-sql-security.php` | 9/9 PASS | 9/9 PASS | PASS |
| 9 | REP-AUTH-1 admin AJAX security (preserved) | `php tests\unit\run-representative-ajax-security.php` | 10/10 PASS | 10/10 PASS | PASS |
| 10 | REP-AUTH-2 verify-form security (preserved) | `php tests\unit\run-representative-verify-form-security.php` | 12/12 PASS | 12/12 PASS | PASS |
| 11 | REP-WD-1 withdraw handler security (preserved) | `php tests\unit\run-representative-withdraw-security.php` | 14/14 PASS | 14/14 PASS | PASS |
| 12 | security-phase1-static (restacked, step 8) | `php tests\security-phase1-static.php` | 157/157 PASS | 157/157 PASS | PASS (baseline was 82 pass / 72 fail; OPEN-findings ledger printed, not counted as assertions) |
| 13 | verify-phpunit-modes | `php tests\verify-phpunit-modes.php` | 5/5 PASS | 5/5 PASS | PASS (fail-closed contract cases incl. non-WP bootstrap refusal) |
| 14 | integration-http SELFTEST (mock mode) | `php tests\integration-http\run.php --selftest` | 15 PASS / 0 FAIL / 3 skip-expected | PASS (skip_expected = the 3 Dokan mock contracts the designer intends to skip in mock mode) |
| 15 | PHPUnit 9.6.38 | `php vendor\bin\phpunit` | Tests 52, Assertions 18, Skipped 34, exit 0 ("OK, but incomplete, skipped") | identical | PASS with SKIPs — the 34 roster entries are integration tests needing a live WordPress bootstrap (see §2) |
| 16 | PHPUnit integration suite | `--testsuite integration` | NOT EXECUTED | NOT EXECUTED | NOT EXECUTED — env-gated (requires a live WordPress install; approval-gated by design and never attempted) |

## 2. PASS/FAIL/SKIP/NOT EXECUTED accounting

- **PASS**: rows 1–15 on both runtimes (293 self-contained green assertion cases + PHPUnit's collected test run).
- **FAIL**: 0 anywhere in the tree on either runtime.
- **SKIP**: PHPUnit roster reports `Skipped: 34` — the env-gated live-WordPress integration suite reports green-skip shape; additionally verify-phpunit-modes contract-cases D + E prove the runner REFUSES to present that roster as a pass when the environment is absent (fail-closed exit 2/3). SELFTEST skip_expected = 3 mock-mode Dokan contracts by design.
- **NOT EXECUTED**: the real integration suite execution (live WordPress/browser/Dokan/WCFM contract verification) — never run in this phase, always approval-gated; no claims of live verification are made anywhere in the deliverables.

## 3. Baseline → final deltas

| Suite | Baseline (pre-phase) | Final |
| --- | --- | --- |
| Unit (ValidationUnitTests) | 0/18 (REQUIRED-pair files missing from disk reproducible fatal) | 18/18 |
| STATIC | 82 pass / 72 fail | 157/157 |
| PHPUnit | 52 tests / 18 assertions / 34 skipped | identical shape, exit 0 both runtimes |
| verify-phpunit-modes | 3/5 | 5/5 |
| SELFTEST | 15 pass / 0 fail / 3 skip | unchanged (regression-stable) |
| Lint | 79/79 (assets incl. since-deleted config) | 60/60 (current set) |

## 4. Notes on noise vs failure

- The 8.2 helpers suite emits documented, NON-FATAL deprecation notices from the bundled `Tarikh.php` (dynamic property creation); behavior is PASS on both runtimes (exit 0, 8/8).
- STATIC prints an informational OPEN-findings ledger (SEC-018-class, credential rotation, R.EXT-1 remediation note, REP-AUTH-1/2/WD-1 remediation notes, order-note-family residual). These are informational, NOT counted as assertions, and do not affect the 157/157 PASS.
- PHPUnit's roster pre-serves a green "OK, but incomplete, skipped, or risky" summary — the correct signal given a never-provided live-WP bootstrap; the modes harness confirms this cannot be misrepresented as green coverage.

## 5. Reproduction commands

Run per suite on both runtimes exactly as listed in the Command column (paths relative to the plugin root). A single pass must reproduce rows 1–15 with exit code 0 per command.
