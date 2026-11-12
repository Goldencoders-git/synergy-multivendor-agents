# 02 — PHP Backend Architecture (post-cleanup)

**Scope:** the 13 remaining files under `src\` + plugin main file + vendor/composer. All claims below are source-level and were verified by reading the files in full; none were executed against WordPress (read-only rules).

## 1. Bootstrap and lifecycle (statically analyzed)

Chain: `synergy-multivendor-agents.php` → `require_once 'vendor/autoload.php'` (L28) → composer PSR-4 `SMA\ => src/`, `SMA\Tests\ => tests/` (composer.json L29-34; `require` is PHP-only, `>=7.4.0`) → `new SMA\Plugin()` (L33, guarded by `class_exists`).

- **Plugin::__construct (Plugin.php L42-47):** `define_constants()` → `includes()` → `load_hooks()` → `instances()` **and `user_roles()`**. Nothing is conditional.
- **`includes()` (L75-85)** loads exactly **9 of the 13** remaining src files: functions, RepresentativeAdmin, RepresentativeDashboard, RepresentativeList, RepresentativeVerifyList, RepresentativeProducts, RepresentativeAjax, RepresentativeWithdraw, RepresentativeWithdrawList.
- **Never loaded (dead at runtime):** `RepresentativeRestController.php`, `Represetative.php`. `Tarikh.php` is not in `includes()` either but is reachable **only** through composer autoloading when `new Tarikh()` executes (RepresentativeAjax.php:270).
- **`user_roles()`** (Plugin.php L277-319) runs from the constructor on **every request**: `add_role('representative', …)` + `$wp_roles->add_cap(...)` for `synergyAgent` and 6 `synergy_view_*` caps. Idempotent but runs unconditionally — loading cost, not correctness.

## 2. FATAL BOOTSTRAP BREAKAGE (statistically proven, severity CRITICAL, confidence HIGH)

`instances()` (Plugin.php L170-195) is called unconditionally (constructor L46) and executes `new` on **21 classes**. The 5 representative-family classes exist; the remaining 16 were **deleted by the manual cleanup**:

| Call | Class target | File that used to define it | Status |
|---|---|---|---|
| L178 `new ProductsApi()` | `SMA\Management\ProductsApi` | `src\Management\ProductsApi.php` (deleted **FIRST fatal point**) | FATAL |
| L179-190 | `ProductsPagesApi`, `BotApi`, `UpdateProductApi`, `AddProductsApi`, `AddMetaProductApi`, `UpdateProductByBotApi`, `ProductGroupsApi`, `CategoriesApi`, `CustomersApi`, `UsersApi`, `PostsApi`, `BrandsApi` (12 more) | `src\Management\*` (deleted) | FATAL |
| L192 `new Manager()` | `SMA\Market\Rest\Manager` | `src\Market\Rest\Manager.php` (deleted) | FATAL |
| L193-194 `new SecurityApi() / new DashboardApi()` | `SMA\Invoice\*` | `src\Invoice\*` (2 files deleted) | FATAL |

- Execution path: plugin load → `Plugin::__construct` → `instances()` → **`Error: Class 'SMA\Management\ProductsApi' not found`** on the first deleted class.
- No `class_exists` guard, no try/catch, no autoloader source for these namespaces (`src\Management`, `src\Market`, `src\Invoice` no longer exist). Composer autoloader maps `SMA\` → `src/` (flat; sub-namespace dirs are gone).
- Corroboration: UNIT suite fails 18/18 with `Class "SMA\Management\UpdateProductApi" not found` (see report 05); the **first** deleted class in `instances()` is `ProductsApi`, so the fatal occurs even earlier in the constructor chain.
- A plugin ZIP of the current tree would install a plugin that fatals the site on activation/next page load (white screen / `There has been a critical error`).
- Note: the bootstrap's `class_exists( 'SMA\Plugin' )` guard (main file L32) does **not** protect against this — `SMA\Plugin` itself exists and loads fine; the fatal is inside its constructor.
- Secondary latent issue (hypothesis, LOW): main file L36-37 registers activation hooks `[ $the_plugin, 'activate' ]` outside the `class_exists` block; if the guard ever failed, `$the_plugin` would be null and the callable invalid.

## 3. Deleted-class references from surviving code

| Referencing file:line | Reference | Impact |
|---|---|---|
| Plugin.php L6-21 | 15 `use` statements (13 Management, Market\Rest\Manager, 2 Invoice) | instantiations in `instances()` = fatal (§2) |
| functions.php L171-177 | `synergy_get_option(...)` — **defined nowhere** (grep over src+templates+tests) | commission calculation fatals at call time |
| functions.php L490 | string callback `'synergy_withdraw_method_bank'` — **defined nowhere** | WooCommerce withdraw-method registration registers an undefined callback (fatal/DOING_IT_WRONG when invoked) |
| functions.php L418 | `synergy_is_user_representative($user_id)` — **defined nowhere** | fatals when account-section reached; also called from RepresentativeDashboard.php:164,201 and `templates\account\become-a-representative-section.php:10` |
| RepresentativeAdmin.php L63 | `synergy_user_roles()` — **defined nowhere** | admin settings render would fatal (unreachable today only because plugin load fatals first) |
| RepresentativeList.php L147 / RepresentativeWithdrawList.php L127 / RepresentativeVerifyList.php L141 | `getTarikh()` — **defined nowhere** (`Tarikh` class exists but no factory function) | admin list pages fatal when rendered |
| RepresentativeAdmin.php L40,139-145; Plugin.php L115-116,153 | `SYNERGY_REPRESENTATIVE_ASSETS . '/css|js|images/…'` | all target files deleted (assets\ empty) → 404s, not fatal |
| Plugin.php L115-116 | `SYNERGY_REPRESENTATIVE_URL . '/../build/…'` | build\ dir empty → shortcode `synergy-react-app` loads nothing |
| RepresentativeAjax.php L270 | `new Tarikh()` | OK via autoload (composer classmap not optimized; PSR-4 fallback works) |

## 4. WordPress API surface (remaining code)

- **Hooks registered (loaded code):** init (localization, CPT registrations ×2, dashboard endpoint), save_post ×2, add_meta_boxes ×2, admin_post ×9 (`admin_representative_withdraw_submit/delete`, `representative_withdraw_submit/delete`, `represetative_submit/final/feed/delete`), wp_ajax ×5, admin_menu, admin_enqueue_scripts ×2, admin_bar_menu (front-only node), admin_notices ×4, wp_insert_post_empty_content ×2, woocommerce_account_* endpoints ×4-6, `woocommerce_account_menu_items`, `query_vars`, `template_include`, `document_title`, `wp_enqueue_scripts`, `woocommerce_flush_rewrite_rules`, parent-plugin module hooks `synergy_activated_module_representative`/`synergy_deactivated_module_representative`, Dokan hooks `dokan_registration_form_role`, `dokan_reg_form_field`; filter `synergy_settings_sections`/`synergy_settings_fields` (parent-plugin settings framework); shortcode `synergy-react-app`.
- **AJAX handlers (5):** `process_represetative_status`, `process_represetative_request_status`, `change_customer_to_representative_request`, `change_representative_verify_status`, `synergy_dashboard` (ungated static mock — KNOWN).
- **admin_post handlers:** 9 (authorization state per handler in report 04).
- **REST routes: ZERO.** `register_rest_route` exists only in `src\RepresentativeRestController.php` (L38, L56), which is never loaded. The currently-loading plugin registers no REST API at all.
- **Shortcode:** `synergy-react-app` (renders calculator bootstrap markup; JS/CSS assets deleted).
- **CPTs:** `rep_withdraw_type` (RepresentativeWithdraw.php L73, `public`, `show_ui=false`, rewrite slug `rep_withdraw`) and `represetative_type` (RepresentativeProducts.php L77, slug `represetative`). Both call `flush_rewrite_rules()` on **every `init`** (Withdraw L75, Products L79) — performance/rewrite churn risk (same pattern in `register_representative_endpoint`, RepresentativeDashboard L44+).
- **Taxonomies:** none custom (`post_tag` attached; `category` unregistered for both CPTs).
- **User roles/caps:** `representative` role + `synergyAgent` + 6 `synergy_view_*` caps (Plugin L284-317); role also granted ad-hoc in `synergy_user_update_to_representative` (functions.php L417-440).
- **Meta:** no `register_meta`; all post/user meta keys are unregistered raw keys (`representative_withdraw_*`, `represetative_*`, `representative_personal/address_verify_status`, `representative_personal_info`, `representative_address_info`, `synergy_enable_selling`, `representative_docs_approve`).
- **HPOS:** **no HPOS compatibility declaration anywhere** in remaining code (`woocommerce_declare_compatibility` absent; no `FeaturesUtil`). Order reading uses `wc_get_orders`-style helpers in functions.php — HPOS risk noted in report 08.
- **Direct Dokan calls:** Plugin.php L588, 603, 604, 632 (`dokan_get_seller_registration_form_data`, `dokan_get_option`, `dokan_get_terms_condition_url`) — these run only from methods wired to Dokan-fired hooks, so absence of Dokan does not fatal the general request path *provided those hooks never fire without Dokan* (hypothesis, standard behavior). L603 passes `'synergy_general'` as Dokan's option *group* — suspicious (Dokan group is typically `dokan_*`); flagged POTENTIAL, unverified.
- **Templates:** all 12 include targets used by loaded classes exist under `templates\` (37 files) — **no template is missing** (`include-targets.txt` → verified EXISTS for every raw target).

## 5. Dead / broken-only files

- **`RepresentativeRestController.php`** — dead (not in `includes()`), and broken if ever loaded: extends `synergy\Marketplace\Abstracts\synergyRESTController` (namespace lowercase `synergy`, class defined nowhere), uses `synergy\Marketplace\Cache` (L311, deleted namespace), calls the `synergy()` container (L93, L379-391) which never existed in this codebase. Its body is copy-pasted **marketplace follow-store** logic (`synergy_follow_store_*`, `{$wpdb->prefix}synergy_follow_store_followers` table) unrelated to representatives. Not salvageable as-is.
- **`Represetative.php`** — exact duplicate twin of `RepresentativeProducts.php` (same CPT `represetative_type`, same meta boxes, same hooks minus `submit_final/feed`); not loaded. If loaded it would **double-register** the CPT and re-register `admin_post_represetative_submit/delete`. Its `save_represetative_meta_data` is fully commented out; contains debug leftovers (`representative_verify_delete` with `var_dump`/`wp_die`/unfiltered `wp_handle_upload`, L547-577).
- **`Tarikh.php`** — Jalali (Persian) calendar class, works, but not included by `includes()` and reached only through autoload; no factory function `getTarikh()` exists (3 list tables + 3 templates call it).

## 6. Composer/autoload

- `require`: `php >= 7.4.0` only. `require-dev`: wpcs, phpcompatibility-wp, phpunit ^9.6 — all present in `vendor\` and `composer.lock`.
- PSR-4 covers `SMA\` (flat src) — sub-namespaces (`SMA\Management\`, `SMA\Market\`) previously resolved to directories that **no longer exist**; composer generated loader still holds rules they satisfied, but files are gone (root cause of §2).

## 7. Enqueue breakage map (non-fatal, UI degradation)

- Admin pages: `bootstrap.rtl.min.css`, `representative-admin.css`, `bootstrap.min.js`, `jquery.serializejson.min.js`, `jquery.jgrowl(.css|.js)`, `representative.js` — **all deleted from assets\** → every icon, notice, table JS, nonce-carrying `representative.js` is a 404. The `synergy` localized object (incl. REP-AUTH-1 admin nonce, RepresentativeAdmin L146-159) was minted by `wp_localize_script('representative-js', …)` — the script handle now points at a nonexistent file, so **the minted nonce never reaches any JS**.
- Frontend: `build/css/widgets/calculator/index.css`, `build/js/widgets/calculator/index.js` (Plugin L115-116), `assets/images/loader15.gif` (L153), `assets/css/representative.css` (per prior map) — all deleted.
- Consequence hypothesis: admin actions whose only trigger UI lived in `assets/js/representative.js` (`change_representative_status`, `changeVerifyStatus`) are now **invisible/no-op** in the admin — the backend handlers still exist and are gated, but the WordPress-integrated admin UI for status/verification decisions has no client.
