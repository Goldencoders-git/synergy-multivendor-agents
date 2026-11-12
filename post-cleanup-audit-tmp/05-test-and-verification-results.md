# 05 — Test & Verification Results

**Run date:** 2026-10-30 · **Command log dir:** `post-cleanup-audit-tmp\suite-raw\` (re-run with raw byte-accurate capture) · First-pass runs with PowerShell logging: `suite-*.log` (encoding artifacts; raws authoritative).

## 1. Suite-by-suite results

| Suite | Command | PHP 8.2.27 result | PHP 7.4.33 result | Pre-cleanup baseline | Verdict |
|---|---|---|---|---|---|
| **UNIT** (`tests\unit\run.php`) | `php tests\unit\run.php` | **0/18 PASS, 18/18 FAIL** (exit 1) | **0/18 PASS, 18/18 FAIL** (exit 1) | 18/18 PASS | **FAIL** |
| **REP-AUTH-1** (`run-representative-ajax-security.php`) | `php tests\unit\run-representative-ajax-security.php` | **10/10 PASS** (exit 0) | **10/10 PASS** | 10/10 | **PASS** |
| **REP-AUTH-2** (`run-representative-verify-form-security.php`)* as written | `php tests\unit\run-representative-verify-form-security.php` | **12/12 PASS** (exit 0) | **12/12 PASS** | 12/12 | **PASS** |
| **REP-WD-1** (`run-representative-withdraw-security.php`) | `php tests\unit\run-representative-withdraw-security.php` | **14/14 PASS** (exit 0) | **14/14 PASS** | 14/14 | **PASS** |
| **STATIC** (`tests\security-phase1-static.php`) | `php tests\security-phase1-static.php` | **82 PASS / 72 FAIL** (exit 1) | same profile (exit 1) | 163/163 | **FAIL** (mechanically, due to deleted files) |
| **MODES** (`tests\verify-phpunit-modes.php`) | `php tests\verify-phpunit-modes.php` | **3 PASS / 2 FAIL of 5** (exit 1) | 3/5 (exit 1) | 5/5 | **FAIL** (cascade) |
| **PHPUnit** (`vendor\bin\phpunit`) | `php vendor\bin\phpunit` | Tests 52 · Assertions 18 · **Failures 18** · Skipped 34 (exit 1) | same (exit 1) | 52 tests / 18 / 34 with 0 failures | **FAIL** (unit catalogue) |
| **SELFTEST** (`tests\integration-http\run.php --selftest`) | `php tests\integration-http\run.php --selftest` | **15 pass / 0 fail / 3 expected-skip of 18** (exit 0) | same | 15/0/3 | **PASS** |
| **php -l sweep** (79 files: src 13, root main, templates 37, tests 28) | `php -l <file>` ×79 | **79/79 OK, 0 syntax errors** | **79/79 OK** | (149 files pre-cleanup incl. deleted) | **PASS** |

\* exact command strings and exit codes captured in `suite-raw\*.log`.

Runtime versions: `php` = D:\wamp64\bin\php\php8.2.27\php.exe (8.2.27), second runtime = D:\wamp64\bin\php\php7.4.33\php.exe (7.4.33). Node 24.11.0 / npm 11.17.0 available for read-only checks. Composer not invoked.

## 2. Failure diagnoses (evidence-based)

### UNIT — every one of the 18 declared cases fails for one reason only
```
[FAIL] testProductIdKeepsValidPositiveIntegers: Class "SMA\Management\UpdateProductApi" not found
[FAIL] testBotProductIdMatchesUpdateProductApiSemantics: Class "SMA\Management\UpdateProductByBotApi" not found
[FAIL] testNormalizePriceAcceptsValidDefaultLocale: Class "SMA\Management\UpdateProductApi" not found
… (all 18 failing cases exhibit class-not-found in tests\unit\ValidationUnitTests.php api() factory)
```
- The catalogue's case list is **identical to baseline** (same 18 method names) — nothing in the tests was weakened. The manual deletion removed `src\Management\UpdateProductApi.php` and `UpdateProductByBotApi.php`, which the catalogue exercises.
- **Do NOT count the deleted logic as "no longer relevant, test fixed":** the validation semantics being tested (product-id parsing, price normalization) lived in those classes; the code no longer exists anywhere (no references in remaining src outside Plugin.php instantiation).

### STATIC — failures are 100% "file unreadable" on deleted paths
- PASS remains for all assertions whose target files survive — including every REP-AUTH-1/-2, REP-WD-1 remediation marker set, SEC-018 note, SEC-001/002/003/004/012-adjacent assertions still executable, Phase-1.4 tripwire entries for remaining files.
- FAIL list (72) enumerates: SEC-001 (UsersApi ×10), SEC-002 (CustomersApi ×6), SEC-003 (UpdateProductApi ×17), SEC-004 (UpdateProductByBotApi ×9), SEC-012 (SecurityApi ×6, DashboardApi ×3), R.EXT-1 (UpdateProductApi ×2), Phase-1.4 credential tripwire (SecurityApi, DashboardApi, BotApi, BrandsApi, CategoriesApi, CustomersApi, PostsApi, ProductGroupsApi, UsersApi — 8 files). Ledger section `OPEN[5..7]` prints intact with full REP-AUTH/REP-WD remediation narratives — ledger **not modified**.
- Interpretation: these are *bedrock assertions against code that was deleted*, not heisenbugs. The suite needs a maintenance pass to either restore the files or migrate the affected assertions to whatever replacement exists after the roadmap decision.

### PHPUnit — unit catalogue fails identically; integration layer unchanged
- `unit` suite: **18 tests, 18 failures** (same 18 cases as UNIT, same cause).
- `integration` suite: **34 skipped** with the designed bring-up message (`requires SMA_TESTS_WP=1 and isolated WP test database`, RestSecurityTest.php:40) — exactly as designed, NOT EXECUTED by scope (requires operator WP env; read-only rules).
- Fail-closed safety (MODES cases D & E): still PASS — integration mode without proper bootstrap aborts with exit 2/3, never fakes a green 31-skip run.

### MODES — 3/5, both failures are cascades
- A1 (default full run) and A3 (unit catalogue) fail **because** PHPUnit's unit suite fails (18 class-not-found). A2 (integration 34 skips), D, E PASS. No independent MODES regression.

### SELFTEST — unchanged green
- 15 pass / 0 fail / 3 expected skips (Dokan product-edit suite needs WP fixtures), mock request log 51 entries. Identical to baseline. Confirms `tests\integration-http` + `client/contracts/http/fixtures` infrastructure fully functional after cleanup.

### Syntax sweep — clean
- 79/79 lint OK on **both** PHP 8.2.27 and 7.4.33. Logs: `php-lint-sweep-PHP82.log`, `php-lint-sweep-PHP74.log`.

## 3. Labels summary

```
UNIT        FAIL (18/18 class-not-found; not weakened; cause: manual deletion)
REP-AUTH-1  PASS (10/10 both runtimes)
REP-AUTH-2  PASS (12/12 both runtimes)
REP-WD-1    PASS (14/14 both runtimes)
STATIC      FAIL (82 pass / 72 fail — all `file unreadable` on deleted src\Management|Invoice)
MODES       FAIL (3/5; cascade of PHPUnit unit failures; fail-closed cases still PASS)
PHPUnit     FAIL (52 tests / 18 fail / 34 skip; integration unexecuted by design)
SELFTEST    PASS (15/0/3)
php -l      PASS (79/79 both runtimes)
```

## 4. What this means for the "test infrastructure" question

- The four security regression suites are **fully intact and fully green** — the strongest guarantee the repo still has.
- UNIT/PHPUnit's product-validation catalogue and STATIC's deleted-file assertions are **cascades of the manual deletion**, structurally un-fixable by test edits alone; they will turn green again only when (a) the deleted classes are restored, or (b) the tests are re-targeted at replacement implementations (roadmap A/F).
- Tests **referencing deleted source**: `tests\unit\ValidationUnitTests.php` (+ `ValidationTest.php` port), `tests\security-phase1-static.php` (deleted-file assertions only), and PHPUnit's `unit` suite. No test suite references deleted JS/CSS/Cypress assets (the JS test layer was `cypress\*` — deleted; `tests\js\check-fetch-babel.js` runs nothing external).

## 5. NOT EXECUTED in this audit (by rule + missing prerequisites)

- PHPUnit `integration` suite with a real WP environment (`SMA_TESTS_WP=1` + `SMA_INTEGRATION_BOOTSTRAP`).
- Any HTTP hits (selftest runs fully mock-based, base_url untouched).
- Cypress/mocha/karma or any JS test runner (cypress\ empty; no JS unit runner configured in package.json).
- WordPress/WooCommerce/Dokan behavioral flows.
