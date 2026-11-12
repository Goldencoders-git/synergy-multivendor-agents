# Phase 1 — Changed Files Manifest

- Date: 2026-10-31
- Scope: production `src\` + `templates\` + plugin root config; regression/test assets under `tests\`.
- Evidence base: SHA-256 diff of `post-cleanup-audit-tmp\phase-1-backend\pre-state-sha256.txt` (87 pre-state files) against the working tree at phase end, cross-checked against `file-change-ledger.txt` (append-only).
- Backup of the untouched pre-phase state: `C:\Users\Synergy\Documents\sma-checkpoints\project-cleanup\archive\synergy-multivendor-agents-phase1-backend-before-20261031-134800.zip` — SHA-256 `3F17B65D030845ED7E4F7129A22747225B9A757451C619136C329626BDFEAF81` (excludes `node_modules\`, `vendor\`).

## 1. Before / after inventory

| Measure | Before (pre-state) | After (working tree) |
| --- | --- | --- |
| Pre-state manifest files | 87 tracked files | 70 unchanged, 11 modified, 6 deleted |
| `src\` PHP files | 13 tracked in manifest; REQUIRED pair MISSING from disk | 15 PHP files (incl. reconstructed 2) on a single `Management\` subdirectory |
| Templates | 5 foreign `adanfarm-*` globals + config present | removed; 32 template files total remain |
| Root test config | `cypress.config.js` present (+ empty `cypress\` dir) | removed |
| Unit test files | reconstructed-positive | +17 new files (test classes, runners, child/stub harnesses) |
| Lint | 79/79 clean per runtime (assets incl. since-deleted config) | 60/60 clean per runtime (current src+tests set) |

## 2. Modified files (11, all ledger-verified)

| File | Why | Verified by |
| --- | --- | --- |
| `src\Plugin.php` (step 3) | Bootstrap decoupling: 13 deleted-class imports removed, `includes()` + `instances()` reduced to Tarikh + REQUIRED pair + 5 Representative* classes, 4 dead Invoice blocks removed | lint both runtimes; `tests\unit\run.php` 18/18; STATIC bootstrap-decoupling assertions |
| `src\functions.php` (steps 4, 5, 6, 7d) | removed zero-caller withdraw-method scaffold; implemented 6 helpers; fixed commission bugs A + C + null-author (+ equivalent-outcome guards); added `synergy_safe_list_orderby` / `synergy_safe_list_order` | HelpersUnitTests 8/8; CommissionRegressionTests 16/16; STATIC (SEC-018 + whole-src tripwire) |
| `src\RepresentativeAdmin.php` (steps 4, 7d) | removed 2 dead Invoice submenus; `get_waiting_representatives()` meta_query `key` → `$wpdb->prefix . 'capabilities'` (+ `global $wpdb;`) | B4 suite case 7; lint |
| `src\RepresentativeList.php` (step 7d) | ORDER BY/order whitelisted (default `user_registered DESC`); raw SQL `wp_capabilities` → `{$wpdb->prefix}capabilities` | B4 suite cases 1–4 + prefix case; lint |
| `src\RepresentativeVerifyList.php` (step 7d) | WP_User_Query args whitelisted; meta_query capabilities key prefix-aware | B4 suite case 5; lint |
| `src\RepresentativeWithdrawList.php` (steps 7b, 7d) | admin delete form mints the B1 nonce (`wp_nonce_field` + cast id); ORDER BY/order whitelisted (default `post_date DESC`) | B1 suite (nonce+capability cases); B4 suite case 6; lint |
| `src\RepresentativeProducts.php` (steps 7a, 7c) | B2: 3 corrected nonce gates + `resolve_represetative_owned_post()` ownership check before each `wp_update_post`; B3: 16 meta-box values escaped (feeds scalar-guard), save hook sanitizes real nested POST shape, `parent-age` typo fixed | B2 suite 16/16; B3 suite cases 1–3, 5–7; lint |
| `src\RepresentativeWithdraw.php` (steps 7b, 7c) | B1: `admin_representative_withdraw_delete` gains nonce + `manage_options` AND `manage_woocommerce` + strict target validation; B3: 4 meta-box values escaped, save hook sanitized | B1 suite 6/6; B3 suite cases 4, 6, 7; REP-WD-1 14/14 unchanged; lint |
| `templates\admin\dashboard-grid.php` (step 4) | Invoice dashboard card removed | lint; static inventory |
| `templates\page-app.php` (step 4) | foreign `@package adanfarm-theme` comment → `@package synergy` (file kept — wired at runtime by `synergy_check_template`) | lint |
| `tests\security-phase1-static.php` (step 8) | STATIC restack (details in security-remediation-report.md §5) — dead stacks → absence/decoupling regressions; whole-src credential tripwire; D3 literal pin; no preserved assertion weakened | 157/157 both runtimes |

## 3. Deleted files (6, pre-state-manifest evidence)

| File | Reason |
| --- | --- |
| `templates\global\adanfarm-error.php` | classified foreign (other brand's global template, not in any documented flow) |
| `templates\global\adanfarm-help.php` | idem |
| `templates\global\adanfarm-message.php` | idem |
| `templates\global\adanfarm-success.php` | idem |
| `templates\global\adanfarm-warning.php` | idem |
| `cypress.config.js` + empty `cypress\` dir | proven foreign: config targets another plugin's REST namespace; specs dir empty |

## 4. Created files (19)

**Production (2)**
- `src\Management\UpdateProductApi.php` — REQUIRED pair reconstruction (missing from disk; 18/18 ValidationUnitTests).
- `src\Management\UpdateProductByBotApi.php` — idem.

**Regression suites (17)** — all new files; no preserved test was edited:

| Area | Files |
| --- | --- |
| Helpers (step 5) | `tests\unit\run-representative-helpers.php`, `HelpersUnitTests.php`, `support\helpers-case-stubs.php` |
| Commission (step 6) | `tests\unit\run-commission-regression.php`, `CommissionRegressionTests.php`, `support\commission-case-stubs.php` |
| B2 (step 7a) | `tests\unit\run-representative-products-security.php`, `RepresentativeProductsB2SecurityUnitTests.php`, `support\representative-products-case.php` |
| B1 (step 7b) | `tests\unit\run-withdraw-admin-delete-security.php`, `RepresentativeWithdrawAdminDeleteSecurityUnitTests.php` (reuses REP-WD-1 child harness) |
| B3 (step 7c) | `tests\unit\run-representative-metabox-security.php`, `RepresentativeMetaBoxSecurityUnitTests.php`, `support\metabox-case-stubs.php` |
| B4 (step 7d) | `tests\unit\run-list-tables-sql-security.php`, `RepresentativeListSqlWhitelistSecurityUnitTests.php`, `support\listsql-case-stubs.php` |

## 5. Untouched but notable (70 unchanged pre-state files)

- `src\Represetative.php` — dead duplicate class (same handler code, never instantiated, never test-covered) — left untouched per approval rule; documented open item.
- `src\RepresentativeRestController.php` — extends undefined `synergyRESTController`, zero references — owner decision pending.
- 6 further adanfarm-branded global templates (dashboard-nav, header-menu, no-permission, product-tab, seller-registration-form, seller-warning) — not in the classified 5; ownership decision pending.
- `package.json` cypress scripts/devDependency — Phase 2 tooling scope; documented only.

## 6. Scratch artifacts (never production; removed before this publication)

`post-cleanup-audit-tmp\backup-src-extract\` (84-file session extraction of the backup ZIP; credential-confinement Quarantine cleanup made the whole-tree tripwire green after removal of these copies), `probe-parent.php`, `b3-probe.php`, `b3-rewrite.php`, `tmp-b2-case.json`, `tmp-b2-log.txt`, `tmp-probe-log.txt`, `tmp-static-full.txt`. The canonical pre-phase ZIP was verified present in the approved archive directory before any scratch removal.

## 7. Publication hygiene

The published deliverable set was scanned for WooCommerce-key-shaped (`ck_`/`cs_`) or JWT-shaped literals: **0 hits** (value-free reporting; fingerprints only in the STATIC harness, per its documented contract).
