# 08 — Technical Debt & Architectural Risks

Labels inside entries: FACT (source-verified), HYPOTHESIS, RECOMMENDATION. Severity + confidence listed per entry where security-relevant.

## 1. Dead / incomplete PHP code

- **FACT** — `src\RepresentativeRestController.php` (26 KB): never required by `includes()` (Plugin.php L75-85); if loaded, fatals (extends undefined `synergy\Marketplace\Abstracts\synergyRESTController`, uses deleted `synergy\Marketplace\Cache`, calls non-existent `synergy()` container at L93, L379-391). Content is marketplace follow-store logic (foreign to representatives). **RECOMMENDATION:** delete or archive as reference-only.
- **FACT** — `src\Represetative.php` (25 KB): duplicate twin of `RepresentativeProducts.php` (identical hooks/CPT/meta-boxes; same `admin_post_represetative_submit/delete` registrations — double-registration hazard if ever included). Save handler commented out; debug leftovers incl. `var_dump`, `wp_die`, raw `wp_handle_upload` (L547-577). **RECOMMENDATION:** delete.
- **FACT** — Tarikh.php not included in `includes()`; reachable only via PSR-4 autoloader when someone `new Tarikh()` — while `getTarikh()` factory called by 3 list tables + 3 templates **is undefined** → admin renders fatal at call time (severity HIGH impact on admin usability once bootstrap fixed; confidence HIGH).
- **FACT** — 5 undefined helpers called from surviving code: `synergy_get_option` (functions.php L171-177), `synergy_is_user_representative` (functions.php L418, RepresentativeDashboard L164/201, template), `synergy_user_roles` (RepresentativeAdmin L63), `getTarikh` (3 files), `synergy_withdraw_method_bank` (functions.php L490 string callback). Each one is a "next fatal" per execution path (see report 02 §3).
- **FACT** — placeholder admin menus: `management`, `freelance`, `invoice` (+ their `#/` dashboards) all render `templates\admin\test.php` — product surfacing of deleted domains; should be removed from the menu tree with the deleted features.
- **FACT** — `check_synergy_represetative` (`wp_insert_post_empty_content` filter) is nonsense logic: blocks nothing except title `'test'` corner-cases (L719-727 Products; L464-472 Represetative).

## 2. Broken imports / missing dependencies

- **FACT** — `instances()` instantiates 16 deleted classes → fatal on every page load (report 02 §2).
- **FACT** — enqueue references to emptied `assets\`/`build\` (8 distinct handles + loader gif + settings icon `representative.svg`) — all 404s; `wp_localize_script('representative-js')` no longer delivers the admin nonce to any client.
- **FACT** — `get_synergy_dashboard_data` (`wp_ajax_synergy_dashboard`) returns in-memory mock data, ungated (pre-existing KNOWN). Any real React dashboard would be fed fake numbers until replaced.

## 3. Duplicate business logic

- **FACT** — `Represetative.php` ≅ `RepresentativeProducts.php` (same domain, two implementations).
- **FACT** — same CPT registered twice unconditionally per request (Products + Withdraw any time both live); each with `flush_rewrite_rules()` on `init` (Product L79, Withdraw L75, Dashboard endpoint L44) — 3+ rewrite flushes per request (performance + potential rewrite races). **RECOMMENDATION:** flush only on activation/endpoint-version change (WordPress convention).
- **FACT** — `check_my_menu_item` duplicates WP's internal menu-existence logic; `global $CORE` referenced but never used (RepresentativeAdmin L191).

## 4. Tight coupling to parent-plugin internals

- **FACT** — settings config depend on filters (`synergy_settings_sections`, `synergy_settings_fields`) and menu `synergy-systems` from a parent "Synergy Systems" context — dependency UNVERIFIED in this repo (no parent plugin ships here). **HYPOTHESIS:** the module cannot surface settings/menus standalone; settings framework missing → **RECOMMENDATION:** define ownership (plugin = module of a parent, or standalone with own settings screen).
- **FACT** — module lifecycle relies on parent hooks `synergy_activated_module_representative` (Plugin L97-98) — no self-activation fallback.
- **FACT** — hardcoded `wp_capabilities` meta-key with `wp_` prefix assumptions in 3 places (RepresentativeAdmin L485, List L286, VerifyList L330) — breaks under prefix/multisite; use role-aware user queries.

## 5. Marketplace-specific assumptions

- **FACT** — Dokan direct function calls inside remaining code (Plugin L588/603/604/632) behind Dokan-fired hooks; `'synergy_general'` passed as Dokan option group (L603) — **HYPOTHESIS:** wrong group name (Dokan uses e.g. `dokan_general`); behavior UNVERIFIED.
- **FACT** — WCFM/WC Vendors integration code completely absent post-cleanup (zero references). Multi-market support is effectively Dokan-only.
- **FACT** — order attribution to representatives: no writer exists in remaining code (capability 6 = UNKNOWN); all `Market\Order*` code deleted.

## 6. Financial calculation risks (high-attention items)

- **FACT** — `get_customer_order_commission` (functions.php L163-223): (a) calls undefined `synergy_get_option` (fatal at call); (b) L202 `$min = $setting['amount']` should read `$setting['min']`; (c) L186-187 swaps regular price/sale price variables; (d) branch when `cat id` is null dereferences undefined `$setting`. Commission values feed `get_representative_remain` → withdraw max — **calculation corruption propagates to money-out flows.**
- **FACT** — withdraw balances rely on comparing commission vs withdraw sums (L225-311) — correct in shape, but filtering "completed" vs "cancelled" semantics is WC-status text-matching; HPOS-compat risk below.
- **FACT** — no HPOS compatibility declaration (`woocommerce_declare_compatibility`, `COTCompatibility` absent). If the store runs HPOS, order reads via legacy post query semantics (functions.php L94-130 `get_customer_total_*` family — reads via `wc_get_orders` so mostly safe) but any direct `$wpdb` posts queries on shop_order would need attention (none found in functions.php; **WithdrawList queries rep_withdraw_type posts only**). Risk = module declare/missing rather than broken queries: **UNKNOWN until HPOS env test (NOT EXECUTED).**

## 7. Unclear data ownership

- **FACT** — withdrawals represented as `rep_withdraw_type` posts with meta amount/status/user/description; commissions stored via options (`representative-product-settings`) — no ledger entity; no canonical status enum documented; both list-table defects reveal contract drift (wrong meta key `withdraw_status` L185; wrong column `user_nicename` used in posts-table search L184).
- **FACT** — verification documents stored inside usermeta arrays (`representative_personal_info.files[0].url`) — no attachment/policy layer; deleted admin UI previously enforced review; orphan-upload risk now invisible.

## 8. Inconsistent naming & architecture

- **FACT** — spelling inconsistencies: `Represetative` (sic) across class names, post types, hooks; `representatitve-verify-list.php` template name; `representative` vs `represetative` prefixes interleaved for meta keys and post types; `check_represenrarive_verification` (sic).
- **FACT** — `admin_notices` callbacks double as both success and error notifiers via `$_GET['result']` — lazy pattern that skips nonce/permission when evaluating notice conditions.
- **FACT** — `admin_empty_page()` menu placeholders produce dead menu items (management#/plans etc.).

## 9. Unused configuration & scripts

- **FACT** — `package.json` ~2/3 of runtime deps belong to deleted projects (report 06 §2).
- **FACT** — `cypress.config.js` = foreign project's config (`advanced-role-manager`), with stored admin credential pair; requires deleted `cypress/webpack.cypress.config.js`.
- **FACT** — `tailwind.config.js` includes content globs for `./blocks/**/*.php` (nonexistent) and deleted `assets/src`.
- **FACT** — `webpack.config.js` `resolve.extensions: [''…]` — invalid in webpack 5; would break any local run even if entries existed.
- **FACT** — `.phpunit.result.cache` committed at root (regenerated on every run — noise in diffs).

## 10. Missing hygiene

- **FACT** — no `readme.txt`/`README.md`/`LICENSE` file at plugin root (WP.org-format readme absent; GPL headers only).
- **FACT** — version mismatch: composer.json `1.0.0` vs main-plugin header `1.0.1`.
- **FACT** — 78 hypothesis-free debug leftovers remain: `var_dump`, `wp_die`, commented dumps in ~10 spots (RepresentativeProducts L488-529 passim, WithdrawList L235-242, VerifyList L356-365 comments, Plugin.php commented dumps).
- **FACT** — `node_modules/` (365 MB) inside the plugin directory (packaging hazard: any ZIP of this folder bundles node_modules + vendor = ~380 MB release). **RECOMMENDATION:** exclude-list or relocate dev environment.
- **FACT** — silent-latent: `class_exists('SMA\Plugin')` guard means if composer autoload ever fails, plugin silently degrades to no-op (no admin warning) — HYPOTHESIS, LOW.

## 11. Consolidated risk temperatures

| Area | Temperature |
|---|---|
| Plugin boots at all | 🔴 CRITICAL (fatal) |
| Money-path correctness | 🔴 HIGH (undefined dep + 3 logic bugs feeding balances) |
| Public admin UI surface | 🔴 missing act (JS asset deleted) — backend intact |
| Authorization discipline | 🟡 GOOD precedent (5 green suites) with 2 identified gaps (B1/B2 + known family OPEN) |
| Frontend supply chain | 🟢 healthy & ready (deps, lockfile) |
| Test infrastructure | 🟡 half-green; needs restoration or re-target |
| Multi-market architectures | 🔴 gone (only Dokan remnants) |
