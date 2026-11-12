# 10 — Recommended Roadmap (proposal only — NO implementation performed)

Each phase lists: goal, concrete work items (with file/line anchors from this audit), acceptance criteria, and dependencies. Labels: [A]=action, [D]=decision needed from owner, [R]=recommendation. Ordering exists because later phases depend on earlier code being bootable and tested.

---

## Phase A — Backend repair (make the plugin bootable and honest again)

**Goal:** zero fatales, commission math correct, known security findings from this audit close out.
**Depends on:** nothing. **Blocks:** everything.

| # | Item | Anchor | Notes |
|---|---|---|---|
| A1 | Un-fatal `instances()` | `src\Plugin.php` L170-195 | Instantiate only the 5 surviving classes (`RepresentativeAdmin/Dashboard/List/Withdraw/*` + products + VerifyList + Ajax). Delete `use` of the 13 Management classes + Market\Rest\Manager + 2 Invoice classes (L6-21). [A] |
| A2 | Define or remove 5 undefined helpers | `functions.php` L171-177, L418, L490; `RepresentativeAdmin.php` L63; list tables ×3 + templates | `synergy_get_option` (implement against the settings stack actually used), `synergy_is_user_representative`, `synergy_user_roles`, `getTarikh` (tiny factory over `Tarikh`), withdraw-method callback (or register only method types that exist). Add requires for `Tarikh.php` in `includes()` or rely on autoload consistently. [A] |
| A3 | Fix commission math | `functions.php` L163-223 | L202 `$setting['amount']` → `'min'`; L186-187 regular/sale swap; null-category branch guard. Add unit cases for these 3 regressions to `tests\unit\ValidationUnitTests.php` successor. [A] |
| A4 | Port REP-WD-1 gating to `RepresentativeProducts` (B2) | `src\RepresentativeProducts.php` L503/513/597/668, L535-543, L554-564, L617-634, L687-697 | Replace `!isset() && !wp_verify_nonce()` with the verify-then-continue pattern from `RepresentativeWithdraw`; enforce post-type of the target record; insert-only for creates; ownership check for caller-supplied ids; add nonce to `represetative_delete` (L729-800). Mirrored by admin-web form changes in templates. [A] |
| A5 | Add nonce to `admin_representative_withdraw_delete` (B1) | `src\RepresentativeWithdraw.php` L326-350 + `RepresentativeWithdrawList.php` L135-138 | Same pattern as the admin_submit sibling handler. [A] |
| A6 | Escape stored-meta output (B3) | `RepresentativeVerifyList.php` L151-160, L225-228 + meta boxes in Withdraw/Products | `esc_html`/`esc_attr` on every meta echo; decide writer-side sanitization in Phase B (schema boundary). [A] |
| A7 | Role/ORDER BY hygiene (B4) | RepresentativeAdmin L485; List L286; VerifyList L330; WithdrawList L184-203, L191-203 | Replace hardcoded `wp_capabilities` with role-aware `WP_User_Query`; whitelist `orderby` keys instead of `esc_sql` injection-into-ORDER-BY. Null-check `get_user_by` in WithdrawList L110-114. [A] |
| A8 | Remove dead/duplicate files | `src\RepresentativeRestController.php`, `src\Represetative.php` | Archive externally if desired; both are dead and one is broken-if-ever-loaded. Also remove `<h1>Test Management</h1>` menu placeholders reaching `templates\admin\test.php` (`RepresentativeAdmin.php` L344, L404). [A][D] |
| A9 | Asset enqueue triage | `Plugin.php` L115-116, L153; RepresentativeAdmin L40-145 | Decide: (a) bundle minimal admin CSS/JS to restore legacy UI, or (b) strip enqueues and admin-bar node until Phase D React exists. Remove `wp_localize_script('representative-js')` dependency decision follows whatever is chosen. [D] |

**Exit criteria:** zero PHP fatales on `admin_init` and `wp_loaded` flows; helper set complete; `php -l` still 79/79 (or n-2 after A8); commission unit test green; B1/B2 fixed and re-verified by the security suites.

---

## Phase B — PHP service + REST API layer (architecture before React)

**Goal:** business logic out of list-tables/admin_post handlers; REST surface for the React admin; server-side authorization on every route.
**Depends on:** A1-A7 (a bootable, correct backend with helpers defined). 

| # | Item | Notes |
|---|---|---|
| B1 | Extract per-domain services | `RepresentativeService` (status/conversion/verify), `WithdrawService` (submit/cancel/approve/delete/remain), `CommissionsService` (calc + settings), `SettingsService`. List tables become thin renderers over service queries. Reuse `functions.php` helpers only inside services. [R] |
| B2 | Re-model `RepresentativeRestController` fresh | Namespace `sma/v1` (choose); per-resource base; `permission_callback` on EVERY route using REP-AUTH semantics (cap + nonce) — the codebase's own proven pattern. Register via `rest_api_init`. [R] |
| B3 | Fix contract inconsistencies BEFORE endpoint design | verify-status vocabulary unify (`approved/rejected/submitted` vs `verified` readers — pick one + migration of meta values); withdraw meta key canonical (`representative_withdraw_status`); commission setting key/amount schema typed; money typed consistently (string-decimal recommended); roles detection via `WP_User_Query` params. [A][D] |
| B4 | Pagination/filter/sort contract + WP_Error → REST error contract | Include in B2 design; document error codes. [R] |
| B5 | Dashboard stats implemented for real | Delete/replace `wp_ajax_synergy_dashboard` mock (`get_synergy_dashboard_data`) with service-backed, gated route. [A] |
| B6 | HPOS compatibility declaration | Add `woocommerce_declare_compatibility`/FeaturesUtil declaration or explicitly verify current queries are HPOS-safe. [A] |
| B7 | Merchant abstraction interface for marketplaces | Only Dokan remains as a hook-surface consumer; define `MarketConnectorInterface` so Dokan/WCFM/WCV can be re-added as implementers later. Validate/fix `dokan_get_option('enable_tc_on_reg','synergy_general')` group argument (Plugin L603). [R][D] |
| B8 | Death of save_meta gate-free writes | Refactor `save_representative_withdraw_meta_data` and `save_represetative_meta_data` to proper nonce+cap+post-type-gated writes (closes the standing OPEN DEFENSE-IN-DEPTH family). [A] |

**Exit criteria:** `register_rest_route` count > 0 and every route has a permission callback; UNIT/PHPUnit-style coverage for each service's pure functions; integration tests brought up (`SMA_TESTS_WP=1`) per `tests\integration\README.md`.

---

## Phase C — Dependency & tooling cleanup

**Goal:** lean, honest dependency set that serves the React admin only.
**Depends on:** B2 endpoints (to know the JS surface), but can start after A.

| # | Item | Notes |
|---|---|---|
| C1 | package.json prune per report 06 §2 | KEEP React 18 + MUI 7 + RTK + react-router + i18next stack + Jalali dates + axios + notistack + formik/yup + testing-library + axios-mock-adapter. REMOVE fullcalendar/d3/leaflet/three/kute/owl/gantt/masonry/select2/jquery-era/easy-peasy/react-on-rails/prerender/web-vitals/react-modal/react-syntax-highlighter/react-chartjs-2/@base-ui/react (verify last = UNKNOWN genuinely unused first). [D] |
| C2 | ADD missing tooling | Runner: Vitest (or Jest) + RTL; ESLint + Prettier configs; browserslist targeting WP-supported browsers. [A][D runner choice] |
| C3 | webpack.config.js rewrite for new frontend scaffold | Valid webpack-5 `resolve.extensions`; entries = new `assets-src/` (or chosen dir) React apps; asset modules replace url-loader/file-loader; remove HtmlWebpackPlugin unless truly needed; add manifest naming (JS/CSS emitted per admin screen). Fix `tailwind.config.js` content globs (drop `blocks/` + dead `assets/src`). [A] |
| C4 | Delete `cypress.config.js` (B5) | Foreign `advanced-role-manager` config with embedded credentials. Choose Playwright mentally now — but **implementation in Phase F**. [D] |
| C5 | Root hygiene | Add `readme.txt` (WP.org format) + `LICENSE` (GPL-2.0-or-later matches headers); add `name` to package.json; align composer `version` with header (both 1.0.1 or 1.0.2); `.gitattributes` with `export-ignore` for node_modules, build, tests, docs; `composer.json` scripts for phpcs (WPCS already in require-dev). [A] |

**Exit criteria:** `npm run build` produces at least one real JS/CSS bundle; `npm ls` (or `npm dedupe`) clean; no foreign config remnants; both placeholders for `name`/LICENSE resolved.

---

## Phase D — React admin frontend

**Goal:** replace the legacy admin UI for representatives, withdrawals, KYC review, commissions, settings with the React app under the target architecture.
**Depends on:** B (REST API) + C (toolchain).

| # | Item | Notes |
|---|---|---|
| D1 | Scaffold + shell | `assets-core/admin/` React app mounted on the representative admin screens (screen slug(s) registered in Phase A/B); RTL-first theme using Tailwind + MUI `theme.direction = rtl` for Jasmine display; Jalali date input layer via `react-multi-date-picker`/`date-fns-jalali`. [R] |
| D2 | API layer | Axios instance with `wpApiSettings` nonce envelope (`X-WP-Nonce`); RTK Query or sagas per endpoint; 401/403/4xx/5xx contract handling; axios-mock-adapter for dev + tests. [R] |
| D3 | Role/feature flags | Settings gating honored — routes/components refuse to render for users without the corresponding caps (server remains the authority; client mirror is UX only). [R] |
| D4 | Screens (React equivalents of the legacy admin) | Representatives list + detail + verify docs approve/reject; withdrawals list + detail + approve/reject; customer→representative conversion flow; commissions settings; representative settings. Inline-form interactivity parity with the previous `representative.js` behaviors (changeVerifyStatus, changeRepresentativeStatus). [A][D] |
| D5 | i18n | fa_IR catalogues from `.pot` (languages dir stays source-of-truth); RTL date/number formatting everywhere. [A] |

**Exit criteria:** all legacy admin_post admin flows can be imported into the new UI replacing the list-table UI (or coexist for a screen); RTL rendering verified; nonce flow pass-through to REST routes; no admin-ajax dependency left except the deliberately retained conversion flow.

---

## Phase E — Integration (WP/WooCommerce/Dokan behavior)

**Goal:** prove the repaired/re-architected plugin against real WordPress + WooCommerce + Dokan.
**Depends on:** A, B, D (at least A; B for REST scope; D for UI flows).

| # | Item | Notes |
|---|---|---|
| E1 | Bring up PHPUnit integration suite | `SMA_TESTS_WP=1` + `SMA_INTEGRATION_BOOTSTRAP` per `tests\integration\README.md`; the 34 persistent skips (RestSecurityTest etc.) become real assertions. [A] |
| E2 | Behavior parity scripts | Walk the manual flows the deleted frontend supported, on a seeded WP instance: rep lifecycle (register → verify personal+address → approve → status change), customer→rep conversion, withdraw create/approve/delete, commission accrual, order attribution flows. [A] |
| E3 | Registry checks real-world failure modes | Non-`wp_` prefix site, multisite, HPOS store, RTL-only admin user, WP 5.2 floor vs current (what do core WP versions `Requires at least: 5.2` guarantee realistically?), Dokan present vs absent. [A] |
| E4 | SEC-018 behavioral verification + B1/B2 regression tests at WP level | The standing OPEN items get real behavioral evidence. Also verify the order-note family reachability question (parent reachability unverified). [A] |

**Exit criteria:** integration suite green in a real WP harness; each previously OPEN ledger item moved to CONFIRMED/RESOLVED with evidence, or explicitly re-scoped with owner sign-off.

---

## Phase F — Security & regression hardening (continuous + release gate)

**Goal:** release gates green and durable.
**Depends on:** every phase feeds it; formally required before any production ship.

| # | Item | Notes |
|---|---|---|
| F1 | Restore/retarget STATIC assertions | For deleted files: delete the assertion block AND migrate the intent — if B2 introduces fresh REST routes, their permission callbacks deserve the same STATIC-security assertion treatment as the old ones. [A] |
| F2 | Restore UNIT + PHPUnit green | After A2/A3, catalogues should pass; if the Management classes won't be restored, replace those 18 tests with equivalents testing the NEW commission/validation logic in `functions.php`/`CommissionsService` — do not just delete them. [D on replacement logic] |
| F3 | Bring MODES + SELFTEST to 5/5 + 18/18 | Once F2 passes, A1/A3 MODES failures self-heal. Verify integration-http contracts still pass (mock-based SELFTEST should be unchanged). [A] |
| F4 | Add REP-WD-1-style suites for new surfaces | Every new admin_post/REST handler introduced in A4/B2 gets a dedicated security-regression file following the `tests\unit\run-representative-*-security.php` pattern. [A] |
| F5 | Credential hygiene | Rotation of any credential that ever appeared in this repo (owner-side; remains OPEN). `cypress.config.js` removal already kills the current vector (B5). [D] |
| F6 | Release gate definition | Align with `docs\testing\release-gates.md`: gate = `test:php` green ×2 runtimes + integration suite green (when env available) + `php -l` 100% + npm build clean + CSS/RTL smoke pass. [R] |

**Exit criteria:** all suites green including restored catalogues; `release-gates.md` updated to match what's actually enforced; no OPEN security finding without a named owner and resolution status.

---

## Sequencing and effort shape

```
Phase A  backend repair            ★ blocking, small-medium, mostly file-scoped edits
Phase B  services + REST           medium,  design-heavy (B3 contract decisions FIRST)
Phase C  dependency/tooling        small,   parallelizable with B once A is done
Phase D  React frontend            large,   strictly after B2 contracts frozen
Phase E  integration               medium,  needs staging WP + env decisions
Phase F  security/regression       continuous tail through everyone; formal gate last
```

**Critical-path minimal ship (legacy UI):** A → F2/F3 → (A9 strip-enqueue option) → ship 1.0.2.  Everything else is the v1.1 product plan.
**Full product ship (React admin):** A → B → C → D → E → F, with B3 contract decisions validated by you before endpoint code exists.

## Decisions I need from you before starting any work

1. Approve/reject this phase plan (or re-order — e.g. C before B if tree cleanliness matters more to you than API design).
2. A8: delete vs archive the two dead files.
3. A9: minimal legacy-UI restoration (bundle admin assets) vs strip-enqueue-until-React.
4. B3: canonical verify-status vocabulary + withdraw status meta key.
5. C1/C4: confirm the REMOVE list (esp. `@base-ui/react` verification, and runner choice Vitest vs Jest).
6. Relocation of `post-cleanup-audit-tmp\` (deliverables + raw logs) out of the plugin root.
7. Whether F2's replacement validation tests should target `functions.php` logic directly or wait for the B1 service extraction.

**No code has been changed. This roadmap is a proposal awaiting your approval.**
