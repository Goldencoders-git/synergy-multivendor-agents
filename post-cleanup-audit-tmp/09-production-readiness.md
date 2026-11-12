# 09 — Production Readiness Assessment

**Question answered:** can the current tree be shipped as a plugin to any WordPress site today?
**Verdict: NO (FAIL).** Each gating criterion and its label:

| # | Criterion | Label | Notes |
|---|---|---|---|
| 1 | Boots without fatal | **FAIL** | `Plugin::instances()` L170-195 instantiates 16 deleted classes; first fatal L178 (`new ProductsApi()`). Any activation → white-screen / `critical error` on next load. |
| 2 | All runtime symbols defined | **FAIL** | 5 undefined helpers (`synergy_get_option`, `synergy_is_user_representative`, `synergy_user_roles`, `getTarikh`, `synergy_withdraw_method_bank`) — every one is a per-path fatal once #1 is fixed. |
| 3 | Syntax validity | **PASS** | `php -l` 79/79 OK on PHP 8.2.27 AND 7.4.33. |
| 4 | Security regression net green | **PASS** | REP-AUTH-1 10/10, REP-AUTH-2 12/12, REP-WD-1 14/14, SELFTEST 15/0/3 — both runtimes. |
| 5 | Full test suite green | **FAIL** | UNIT 0/18, STATIC 82/72, PHPUnit 18 failures, MODES 3/5 — all deletion cascades. |
| 6 | Money-path correctness | **FAIL** | Commission math (functions.php L163-223): fatal dep + `$setting['amount']` vs `'min'` + regular/sale swap + undefined `$setting` branch — corrupts `remain` → withdraw max. |
| 7 | Templates resolve | **PASS** | 12/12 include targets exist (37 template files). |
| 8 | Frontend assets load | **FAIL** | assets/build emptied; every admin JS/CSS handle 404s; `synergy-react-app` shortcode inert; admin nonce delivery via `wp_localize_script('representative-js')` dead. |
| 9 | REST API surface | **FAIL (absent)** | zero routes registered; only REST controller on disk is dead + broken-if-loaded. |
| 10 | Packaging hygiene | **FAIL** | no `readme.txt`/`LICENSE` at root; composer version 1.0.0 vs header 1.0.1; node_modules (365 MB) inside plugin dir → blanked-out ZIP ≈ 380 MB junk. |
| 11 | Tool configs safe to keep | **FAIL** | webpack entries invalid (deleted paths + webpack-5-illegal `extensions:[''…]`); cypress.config.js foreign w/ embedded admin credentials; tailwind globs reference nonexistent `blocks/`. |
| 12 | Not a git repo; no CI | **FAIL (governance)** | no version control, no CI pipeline, no release automation — a ship gate in itself for a financial plugin. |

**Bottom line:** ZIP of this tree = **broken plugin** (fails at first boot). Distribution-ready requires Phases A (backend repair) + F (test restoration) at minimum, and Phases B–E if the REST/React product vision is in scope.

### What a MINIMAL shippable v1.0.2 needs (narrow scope)

If the goal is a working legacy UI plugin (not the React vision), the minimum list:

1. `Plugin::instances()` — drop/guard 16 deleted class instantiations.
2. Define or remove the 5 undefined helpers (incl. `getTarikh` factory and withdraw-method callback).
3. `functions.php` commission fixes (3 items).
4. Re-point or stub deleted asset enqueues (bootstrap/css/jgowl/representative.js) — decide: bundle minimal admin CSS/JS or remove handles.
5. Restore the admin approve/reject/status client (either re-add a minimal `representative.js` with nonce-aware fetch, or surface buttons server-side in list tables).
6. B1 + B2 security fixes (nonce + correct gate pattern + ownership on products admin_post family).
7. Restore/retarget the UNIT + STATIC catalogues so `test:php` is green (suite exit codes are release gates per `docs\testing\release-gates.md`).
8. Root hygiene: `readme.txt`, `LICENSE`, align composer version to 1.0.2, add `name` to package.json, `.gitattributes` excluding node_modules from export.

### Known risk maze to acknowledge when shipping even AFTER the minimal scope

- The `synergy_dashboard` AJAX mock data danger (ungated + fake numbers) — must be removed/replaced before any dashboard is trusted.
- `wp_capabilities` hardcoding (breaks on non-`wp_` prefixes / multisite) and `esc_sql`'d ORDER BY list tables (B4).
- Verification-status vocabulary split (`approved/rejected/submitted` vs `verified` readers) — semantics currently ambiguous.
- Parent-plugin dependency ("Synergy Systems" settings/menu filters) unverifiable in this repo — module may surface broken settings UI standalone.
- Dokan integration surface limited to registration-form hooks; `dokan_get_option('enable_tc_on_reg','synergy_general')` group value suspicious (L603). HPOS declaration absent (UNKNOWN under HPOS stores).
- Standing OPEN security items (ledger): order-note reachability, save_meta DEFENSE-IN-DEPTH, SEC-018 behavioral, credential rotation.

### Ready-if-X framing

- **Ready for internal dev testing now** (bootstrap fatal makes it inert, but nothing more breaks; nothing can be verified behaviorally without WP).
- **Ready for staging WP trial after Phase A only.**
- **Ready for production only after Phases A + F** (minimal scope above), with B1/B2 fixed and `test:php` green on both supported runtimes (7.4 & 8.2 as composer.json/README declare).
- **Ready for the React-product v1.1 vision only after Phases A–E.**
