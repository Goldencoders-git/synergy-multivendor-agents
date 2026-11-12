# 00 — Executive Summary: Post-Cleanup Repository Audit

**Audit date:** 2026-10-30 · **Mode:** read-only (no file changes, no installs, no WP/DB activation, no external HTTP) · **Deliverables dir:** `post-cleanup-audit-tmp\` inside the plugin root (per owner decision; relocation pending approval)
**Baseline:** SHA-256 manifest diff vs `C:\Users\Synergy\Documents\sma-checkpoints\project-cleanup\post-cleanup-sha256.txt` → **1,298 files deleted (268.75 MB) / 5 added (audit artifacts) / 0 tracked files changed.**

---

## Headline

The repository is in a **structurally broken but partially recoverable state**. The manual cleanup deleted the entire `assets/`, `build/`, `cypress/` trees and 71 PHP files under `src\` (Market 55, Management 14, Invoice 2). What survived — the representative/wishlist core (`SMA\Plugin`, `functions.php`, 8 Representative* classes, 37 templates, vendor, tests) — is largely intact and **the security remediations from Phases 1–1.5 are 100% intact and still green**. But the plugin **cannot boot**: `Plugin::instances()` still instantiates 16 deleted classes and will fatally error on the first request after activation. A ZIP of this tree today is a **site-fatal plugin**, NOT a shippable product.

**One-sentence verdict: REPAIR, not rebuild** — for the representative/wishlist product scope. The representative backend (auth gates, withdraw flows, templates, test suites) is the healthiest part of the repo and is worth repairing; the deleted marketplace/product-API/consumer-frontend trees are already gone and should be re-architected (not restored) as a services + REST layer.

---

## Answers to the 8 audit questions

### 1. What is intact?

| Layer | State | Evidence |
|---|---|---|
| Root plugin file, constants, autoloader wiring | intact | `synergy-multivendor-agents.php` L28-37; composer PSR-4 `SMA\ → src/` |
| 13 remaining `src\` files | all present, all lint-clean | SHA-256 table in `01`; `php -l` 79/79 OK on **both PHP 8.2.27 and 7.4.33** |
| All 12 template include targets | **present (37/37 template files)** | `include-targets.txt` |
| REP-AUTH-1 admin AJAX gates | **VERIFIED intact** | source read + suite 10/10 both runtimes |
| REP-AUTH-2 front verify-form gates | **VERIFIED intact** | 12/12 both runtimes |
| REP-WD-1 withdraw gates (admin submit / front submit / front delete) | **VERIFIED intact** | 14/14 both runtimes; `RepresentativeWithdraw.php` sha256 unchanged since Phase 1.5 |
| Security findings ledger + SEC-018 note | **untouched** | `security-phase1-static.php` sha256 unchanged; OPEN[5-7] prints intact in STATIC run |
| Test infrastructure (runners, bootstraps, integration-http selftest apparatus) | intact | SELFTEST **15 pass / 0 fail / 3 expected skips**, identical to baseline |
| vendor/ + composer.lock | intact | 3,614 files / 13.54 MB, PHPUnit 9.6 present |
| package.json + package-lock.json + node_modules | consistent | **94/94 deps locked AND installed**; lockfileVersion 3; react 18.3.1 real (prior "no React" claim was wrong) |
| languages/, docs/testing/ | intact | 3 + 3 files |

### 2. What is broken by the cleanup?

**Fatal (CRITICAL):**
- `Plugin::instances()` (Plugin.php L170-195) `new`s **16 deleted classes** → `Error: Class "SMA\Management\ProductsApi" not found` on every page load once the plugin is active; first fatal point L178. Includes the 5 surviving classes earlier in the same loop, so no guard helps as-is.

**Fatal-per-path (HIGH):** 5 undefined helpers called from surviving code, each a "next fatal" after the bootstrap is fixed:
- `synergy_get_option` (functions.php L171-177 — commission math), `synergy_is_user_representative` (functions.php L418, Dashboard, template), `synergy_user_roles` (RepresentativeAdmin L63), `getTarikh` (3 list tables + 3 templates), `synergy_withdraw_method_bank` (functions.php L490 string callback, defined nowhere).

**Mechanical test failures (HIGH, cascade-only):** UNIT 0/18, STATIC 82 pass/72 fail (100% "file unreadable" on deleted paths), PHPUnit 18 failures, MODES 3/5 — **all 18 UNIT/PHPUnit failures are `Class "SMA\Management\UpdateProductApi" not found`**; the test catalogues themselves are unchanged from baseline.

**Non-fatal UI breakage (MEDIUM):** every admin CSS/JS handle points at emptied `assets\` (incl. `representative.js` which used to carry the admin nonce/`changeVerifyStatus` UI); `build\` empty → `synergy-react-app` shortcode renders nothing; admin approve/reject/status buttons are now clientless.

**Dead code (LOW):** `RepresentativeRestController.php` (broken if ever loaded: parent class/namespace/synergy() container never defined; body is foreign follow-store code) and `Represetative.php` (duplicate twin of RepresentativeProducts; would double-register CPT/hooks).

### 3. What capabilities are usable?

If the bootstrap fatal + the undefined helpers are repaired, the following work from surviving code (star = behaviorally verified at unit level only; WP-level NOT EXECUTED):

| Capability | State |
|---|---|
| ★ Withdraw request creation (front) | strongest survivor — nonce + insert-only + self user-binding |
| ★ Withdraw own-cancel (front) | nonce + ownership + pending-status |
| ★ Withdraw admin submit/approve | manage_options + nonce |
| ★ KYC document submission (front, personal/address) | nonce + self-only target |
| ★ Customer→representative conversion + rep status/verify-status AJAX (admin) | manage_options + nonce + whitelisted status |
| Representative settings screens (via parent-plugin filter hooks) | present; parent-plugin dependency UNVERIFIED |
| Withdraw/commission accounting helpers | defined (`remain`, `withdrawable_remain`, totals) — **but fed by broken commission math** |
| Withdrawal admin review math logic bugs (L202 `amount` vs `min`; L186-187 regular/sale swapped; undefined `$setting` branch) | BROKEN (fixed-price list in `08` §6) |
| Order attribution to representatives | NOT IMPLEMENTED in remaining code (design input needed) |
| Marketer/notifications/reporting/analytics | NOT IMPLEMENTED (dashboard AJAX returns ungated static mock) |

### 4. What are the open security findings?

Standing items (unchanged, ledger untouched): order-note family (parent reachability unverified); `save_representative_withdraw_meta_data` DEFENSE-IN-DEPTH pending; SEC-018 behavioral verification; owner-side credential rotation.

**New findings (recorded only in report 04):**

| ID | Finding | Classification | Status |
|---|---|---|---|
| **B2** | `RepresentativeProducts` admin_post ×3: broken nonce pattern `!isset && !wp_verify_nonce` (L503/513/597/668) + caller-supplied post id → arbitrary `wp_update_post`/meta writes, reachable by any logged-in user via `admin_post` | **CONFIRMED VULNERABILITY (source-level)** | OPEN — fix in Phase A |
| **B1** | `admin_representative_withdraw_delete`: cap check but no nonce (L326-350), corroborated by nonce-less list form | POTENTIAL RISK | OPEN |
| **B3** | unescaped stored-meta echoes (verify list, meta boxes) | POTENTIAL RISK | OPEN |
| **B4** | hardcoded `wp_capabilities` ×3 + `esc_sql`'d ORDER BY | DEFENSE-IN-DEPTH | OPEN |
| **B5** | foreign `cypress.config.js` carries `wpAdminUser/wpAdminPassword: admin` | POTENTIAL RISK (advisory) | remove with file |

Pre-existing remediations were NOT reopened — re-reading + green suites confirm them intact.

### 5. Which tests run (and what they say)?

Both PHP runtimes, logs in `post-cleanup-audit-tmp\suite-raw\`:

```
UNIT          FAIL   0/18 — 18× class-not-found (deleted Management classes)
REP-AUTH-1    PASS  10/10 both runtimes
REP-AUTH-2    PASS  12/12 both runtimes
REP-WD-1      PASS  14/14 both runtimes
STATIC        FAIL  82 pass / 72 fail — every failure "file unreadable" (deleted files)
MODES         FAIL   3/5 — A1/A3 cascade of unit failures; fail-closed D/E PASS
PHPUnit       FAIL  52 tests / 18 failures / 34 skips (unit catalogue only)
SELFTEST      PASS  15/0/3 (mock-based, unchanged)
php -l        PASS  79/79 both runtimes (PHP 8.2.27 + 7.4.33)
```
Interpretation: the security regression safety net is **fully green**; every red result is a mechanical cascade of the manual deletion, not test rot. NOT EXECUTED by rule: PHPUnit integration suite (needs `SMA_TESTS_WP=1` + WP test env), any HTTP, Cypress/JS layers, WP behavioral flows.

### 6. Which package/tooling config is worth keeping?

| Item | Verdict |
|---|---|
| `package-lock.json` (94/94 consistent) + node_modules | **KEEP** — reproducible lockfile for the React admin stack (React 18 + MUI 7 + RTK + i18next + Jalali dates + axios) |
| Core of package.json deps | **KEEP** (prune ~2/3 legacy runtime deps — table in report 06) |
| webpack/babel/postcss/tailwind toolchain | **KEEP chain, REWRITE config** (entries point at deleted `assets/src`; webpack-5-invalid `resolve.extensions: [''…]`; tailwind globs reference nonexistent `blocks/`) |
| `.babelrc`, `postcss.config.js`, `phpunit.xml.dist`, `composer.json` (minus version drift) | KEEP |
| `cypress.config.js` | **REMOVE/rebuild** — foreign project's config (`advanced-role-manager`) with embedded admin credentials |
| Scripts `test:php*` | valid but red; restore alongside Phase A/F |

### 7. Is the React frontend ready to start?

**Supply side: yes.** Applying-side: not yet.
- In its favor: consistent lockfile, React 18.3.1 + MUI 7 + RTK + react-router 7 + i18next (fa_IR) + `date-fns-jalali`/`react-multi-date-picker` + axios + notistack + formik/yup all installed and locked; server-side authz discipline has proven internal precedent (REP-AUTH/REP-WD gates) to generalize into REST `permission_callback` patterns.
- Against it: **zero REST routes exist** (the only route-registering file is dead code), no service layer (business logic embedded in `WP_List_Table`/`admin_post`/`functions.php`), and three contract inconsistencies must be settled BEFORE endpoint design: verify-status vocabulary (`approved/rejected/submitted` vs `verified` on different meta keys), withdraw status meta key drift (`withdraw_status` vs `representative_withdraw_status`), and commission setting key/price-field bugs.
- Verdict: React work starts **after** Phases A (bootstrap + helpers) and B (services + REST). Attempting it first would build against undefined contracts and mock data.

### 8. Rebuild or repair?

**Repair — with one re-architecture carve-out.**
1. **Repair:** representative/wishlist core — every test suite, auth gate, template and ledger confirms this codebase's core is healthy; a rebuild would discard working, verified code for no gain.
2. **Re-architect (not restore):** the deleted `Market`/`Management`/`Consumer` product-API trees should NOT be restored wholesale — the old REST controller code found here is foreign, broken and marketplace-coupled; instead build the thin service + REST layer designed in reports 07/10, using the surviving classes as the model of correct gating.
3. **Rebuild:** admin frontend (React) from a clean scaffold — nothing recoverable remains in `assets/`/`build/`.

---

## Top-5 immediate actions (pre-fix, in priority order)

1. **Un-fatal the bootstrap** — switch `instances()` to instantiate only the 5 surviving classes (or feature-guard the deleted ones). Unblocks everything else. *(Phase A1)*
2. **Fix the 5 undefined helpers** — define `synergy_get_option`, `synergy_is_user_representative`, `synergy_user_roles`, `getTarikh` (or inline a `Tarikh` factory), and the withdraw-method callback. *(Phase A2)*
3. **Fix commission math** — L202 `min`, L186-187 price swap, null-cat branch — this feeds money-out flows. *(Phase A3)*
4. **Port REP-WD-1 gating to `RepresentativeProducts` (B2) + add admin withdraw-delete nonce (B1).** *(Phase A4)*
5. **Restore green tests** — after fixing Management references, UNIT/STATIC/MODES/PHPUnit return to baseline (or re-target tests when the roadmap decision lands). *(Phase F)*

**No project files were modified during this audit.** All corrections land after your review of the full report set (00–10).
