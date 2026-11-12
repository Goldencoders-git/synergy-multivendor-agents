# Deleted PHP Classes Classification — Synergy MultiVendor Agents

**Audit date:** 2026-10-31 · **Mode:** STRICT READ-ONLY (no files restored, no source/tests/config/deps modified, no DB/WP operations, no fixes implemented)
**Scope:** 16 classes missing from `Plugin::instances()`, plus ancillary analysis of Management/Invoice contamination, bootstrap dependencies, missing helpers, test contracts, and commission logic.

---

## 0. Deliverable destination — ⚠ REPORTED, NOT CREATED

Per instruction, the report was to be stored at **`C:\Users\Synergy\Documents\sma-checkpoints\post-cleanup-audit\deleted-classes-classification.md`**.

**Result of the check: that directory DOES NOT EXIST.** Only these siblings exist under `C:\Users\Synergy\Documents\sma-checkpoints\`: `phase-1.2.2`, `phase-1.2.3`, `phase-1.3-reassessment`, `phase-1.3.1`, `phase-1.4`, `phase-1.5`, `project-cleanup`. Per the standing instruction — *"If the destination does not exist, report that rather than creating it"* — I did **not** create it.

**Where this file actually is:** `D:\wamp64\www\wordpressProjects\wp-content\plugins\synergy-multivendor-agents\post-cleanup-audit-tmp\deleted-classes-classification.md` (the owner-approved temp audit folder from the previous mission). Copying it to the external destination, and creating that destination, awaits your explicit approval.

---

## 1. Method and evidence sources

| Source | Used for | Notes |
|---|---|---|
| Current repository (src/, templates/, tests/, root configs) | live references, call sites, hooks | grep + full-file reads; nothing modified |
| `C:\Users\Synergy\Documents\sma-checkpoints\project-cleanup\post-cleanup-sha256.txt` | **original file paths + hashes** of every deleted file | 425 manifest entries matched `src\ (Management\|Market\|Invoice)\*` |
| Backup ZIP `C:\Users\Synergy\Documents\sma-checkpoints\project-cleanup\archive\synergy-multivendor-agents-all-before-npm-update-14041113.zip` (95,562 entries) | **original file CONTENTS** of all deleted classes | 84 `src/**.php` files extracted to `post-cleanup-audit-tmp\backup-src-extract\` **(read-only analysis artifact inside the approved audit folder — NOT restored into `src\`)** |
| Phase reports under `sma-checkpoints\phase-1.4` / `phase-1.5` and the STATIC test file | security-remediation history of the deleted files | SEC-001..004, SEC-012, R.EXT-1, Phase-1.4 tripwires |
| Existing suite raw logs (`post-cleanup-audit-tmp\suite-raw\`) | which tests touch which files | unchanged since 2026-10-30 audit |

**Content-vs-final caveat (confidence note):** the backup ZIP predates the deletion state. Sizes differ between ZIP and manifest for **8** of the 17 files (e.g., `UpdateProductApi.php` 4,424 B in ZIP vs 14,703 B in manifest; `UpdateProductByBotApi` 3,264 vs 6,019; `UsersApi` 3,244 vs 4,806; `CustomersApi` **5,166 vs 4,158**). The gaps are consistent with the documented Phase 1.1/1.4/R.EXT-1 hardening performed between snapshot and cleanup. The ZIP content is therefore *authentic for structural/ownership analysis* but **may not match the final remediated code** for those hardening targets. Where a final-vs-backup difference matters, it is flagged in the table below.

---

## 2. TASK 1 — The 16 missing classes

### 2.1 How they are instantiated

All 16 are created by **direct `new` in `Plugin::instances()`** (`src\Plugin.php` L178–194; identical in the backup's `Plugin.php` L172–196 — the file is hash-identical pre- and post-cleanup: `84c417d255ea…`). None are instantiated dynamically by hooks; their constructors self-register further hooks:

- 11 classes: constructor → `init()` → `add_action('rest_api_init', register_routes)` → REST routes under the `synergy/v1` namespace.
- `AddProductsApi`: constructor → `add_action('draft_to_publish', send_product, 100, 1)` — outbound webhook.
- `AddMetaProductApi`: constructor → `add_action('add_meta_boxes_product', add_book_meta_data)` — meta seeding.
- `Market\Rest\Manager`: constructor → `add_action('rest_api_init')` + 2 WooCommerce `woocommerce_rest_prepare_*` filters + 3 `synergy_*` filters, then **dynamically** instantiates 3 sub-controllers (`AdminReport/AdminDashboard/AdminMisc`) via a path-keyed class map at `rest_api_init` time (`new $controller()`, L95).

### 2.2 Classification table

FQCN = fully qualified class name. "Refs elsewhere" = grep of current repo excluding `Plugin.php` and the STATIC test file. Confidence: H/M/L.

| # | FQCN | Expected path (namespace rule) | Original path (manifest — hash recoverable) | Belongs to SMVA? | Instantiation | Refs elsewhere (current repo) | Required for product function? | **Classification** | Confidence |
|---|---|---|---|---|---|---|---|---|---|
| 1 | `SMA\Management\UpdateProductApi` | `src\Management\UpdateProductApi.php` | yes — `src\Management\UpdateProductApi.php` (14,703 B) | **YES** — genuine product: agent/bot price+stock updates on WooCommerce products (`synergy/v1/updateproduct`); carries the Phase-1.1 + SEC-003 + R.EXT-1 remediation history that `tests\unit\ValidationUnitTests.php` (18 tests) and `ValidationTest.php` (PHPUnit port) encode as hard contracts | direct `new`, implements own `rest_api_init` hooks | tests only (`ValidationUnitTests` L42-43/84/96, `ValidationTest.php`, STATIC) | **Yes — the flagship agent/bot product-update API; the only deletion-blocked test contract in the repo** | **REQUIRED** (required for the product's tested functionality; **not** required for bootstrap) | H |
| 2 | `SMA\Management\UpdateProductByBotApi` | `src\Management\UpdateProductByBotApi.php` | yes (6,019 B) | **YES** — same channel, bot variant (`synergy/v1/updateproductbybot`); SEC-004 + R.EXT-1 history; same test contract | direct `new` + `rest_api_init` | tests only | **Yes** (same as #1) | **REQUIRED** | H |
| 3 | `SMA\Management\ProductsApi` | `src\Management\ProductsApi.php` | yes (6,823 B; ZIP size identical → content == final) | YES, but only as a **data feed** — `synergy/v1/getproducts` full product lister w/ plugin-specific fields (`update_by_bot`, `guarantee`) | direct `new` + `rest_api_init` | none | Feed for the deleted Management React app and/or bot browsing channel — no code or test depends on it | **OPTIONAL** | M |
| 4 | `SMA\Management\BotApi` | `src\Management\BotApi.php` | yes (7,122 B; ZIP 7,043 → minor drift) | YES (same family) — `synergy/v1/getpagedproducts` paged product feed | direct `new` + `rest_api_init` | none | same | **OPTIONAL** | M |
| 5 | `SMA\Management\AddProductsApi` | `src\Management\AddProductsApi.php` | yes (3,106 B; identical) | YES (plugin-specific) — on `draft_to_publish` pushes the full product payload to an **external bot endpoint `https://bot.offl.ir/api/v1/products`** (L80-88) | direct `new`; `draft_to_publish` hook | none | Genuine bot-integration feature, but no remaining/test consumer; offl.ir endpoint ownership is an owner fact | **OPTIONAL** (candidate REQUIRED if the offl.ir bot is in current scope — owner decision) | M |
| 6 | `SMA\Management\AddMetaProductApi` | `src\Management\AddMetaProductApi.php` | yes (828 B; identical) | YES — seeds `update_by_bot=0` meta on every product via `add_meta_boxes_product`; plumbing for the bot-update flag | direct `new`; `add_meta_boxes_product` | none | Plumbing for #1/#2 feature | **OPTIONAL** | M |
| 7 | `SMA\Management\ProductGroupsApi` | `src\Management\ProductGroupsApi.php` | yes (10,038 B) | YES (plugin-specific group listing) — `synergy/v1/getproductgroups` | direct `new` | STATIC tripwire only (L761) | dashboard feed only | **OPTIONAL** | H |
| 8 | `SMA\Management\CategoriesApi` | `src\Management\CategoriesApi.php` | yes (3,688 B) | YES — `synergy/v1/gettotalcategories` | direct `new`; `UNAUTHENTICATED` in backup content (`__return_true`) | STATIC tripwire (L758) | dashboard feed only | **OPTIONAL** | H |
| 9 | `SMA\Management\CustomersApi` | `src\Management\CustomersApi.php` | yes (4,158 B; ZIP 5,166 — **hardening drift: final ≠ backup**) | YES (this repo historically) — `synergy/v1/gettotalcustomers`, full customer PII incl. `national_code`, billing/shipping; target of **SEC-002** remediation (explicit permission callback) per STATIC/phase ledger | direct `new` | `tests\security-phase1-static.php` (SEC-002 assertions) | management-app feed; security-sensitive | **OPTIONAL** (with unresolved security-remediation disposition if not restored) | M |
| 10 | `SMA\Management\UsersApi` | `src\Management\UsersApi.php` | yes (4,806 B; ZIP 3,244 — hardening drift) | YES — `synergy/v1/gettotalusers`, dumps all users incl. `allcaps`; target of **SEC-001** remediation | direct `new` | STATIC SEC-001 assertions | management-app feed; security-sensitive | **OPTIONAL** (same caveat as #9) | M |
| 11 | `SMA\Management\PostsApi` | `src\Management\PostsApi.php` | yes (6,637 B) | YES — `synergy/v1/getpagedposts` | direct `new` | STATIC tripwire (L760) | dashboard feed only | **OPTIONAL** | H |
| 12 | `SMA\Management\BrandsApi` | `src\Management\BrandsApi.php` | yes (3,585 B) | YES — `synergy/v1/gettotalbrands` | direct `new` | STATIC tripwire (L757) | dashboard feed only | **OPTIONAL** | H |
| 13 | `SMA\Market\Rest\Manager` | `src\Market\REST\Manager.php` | yes (`src\Market\REST\Manager.php`, 10,261 B; identical) | **NO — copy of the parent "Synergy Marketplace" core REST registrar.** Evidence from content: calls `synergy()->vendor->get()` (L117), `synergy_get_option('store_open_close','synergy_appearance','on')` (L141), `synergy_get_current_user_id()` (L147), filters `synergy_vendor_to_array`, `synergy_rest_api_class_map` — all parent-platform APIs that do not exist in this repo; store/commission/vendor semantics are marketplace-vendor domain, not representatives. Merely adapted to use `SYNERGY_REPRESENTATIVE_PATH` (L251-253) | direct `new`; registers 3 admin REST controllers **dynamically** via class map; other 15 entries commented out | none (`RepresentativeRestController.php` is a *separate* dead file that merely shares architecture) | No — none of its controllers have a consumer | **UNRELATED** | H |
| 14 | `SMA\Invoice\SecurityApi` | `src\Invoice\SecurityApi.php` | yes (6,084 B; ZIP 5,898 → drift) | **NO — dummy scaffold copy.** Content evidence (backup, read in full): routes `synergy/v1/invoice/get-code` + `/verify` with `'permission_callback' => '__return_true'`, callbacks return **hardcoded fake OTP/token data** (`'msg' => '4444'`, `'token' => 'dadasdas'`, `user:'admin'`), text domain `'ex'` (not `synergy-ma-trans`), commented dead code. Later SEC-012-remediated to a disabled 503 stub (per REST-security tests) — remediation of a foreign scaffold, not product logic | direct `new` + `rest_api_init` | tests\security-phase1-static.php (SEC-012 + tripwire), tests\integration\RestSecurityTest.php L168-200, tests\integration-http (contracts R3/R4, client canned 503s) | No — disabled/OTP stub by design; plugin's real auth is nonce/role based | **UNRELATED** | H |
| 15 | `SMA\Invoice\DashboardApi` | `src\Invoice\DashboardApi.php` | yes (5,802 B; ZIP 5,914 → drift) | **NO — dummy scaffold copy.** Identical evidence pattern: `synergy/v1/invoice/dashboard-reports` + `/get-active-city`, `__return_true`, hardcoded fake payload (`'step' => 4`, fake Tehran user data), text domain `'ex'`; SEC-012-remediated disabled stub | direct `new` + `rest_api_init` | same test set as #14 (SEC-012 + tripwire) | No | **UNRELATED** | H |

**Missing-class count check:** `instances()` L178-194 = 13 Management (`ProductsApi…BrandsApi`) + 1 `Manager` + 2 Invoice = **16** — matches the task statement. (A 17th file, `src\Management\SearchApi.php` (7,060 B, manifests in the deletion), existed but was **never instantiated** by `instances()` even pre-cleanup — dead before deletion; see §6.)

### 2.3 Premise check (Task 1 jurisdiction: "Do not infer ownership from filenames alone")

The working premise *"Management/Invoice belonged to unrelated projects and must NOT be restored"* is:

- **TRUE as stated for Invoice** (`SecurityApi`, `DashboardApi`) and for `Market\Rest\Manager` — dummy/mock scaffolds and parent-marketplace copies, respectively, with foreign text domains and parent-platform dependencies. **Confidence HIGH (content read in full).**
- **NOT uniformly true for Management\*.** Evidence: (a) the plugin's *own* unit-test catalogue (`tests\unit\ValidationUnitTests.php`, 18 tests + `ValidationTest.php` PHPUnit port) exercises `UpdateProductApi::parse_product_id()/normalize_price()` and `UpdateProductByBotApi` as "REAL production implementations" of *this* plugin's product-ID/price validation; (b) the product payloads carry this plugin's domain fields (`update_by_bot`, `guarantee`) and the Settings seed written by `Plugin::activate()` (representative product settings); (c) `AddMetaProductApi`/`AddProductsApi` implement the bot flag + offl.ir webhook that only makes sense inside this product. The *scaffold origin* is visible (text domain `'ex'`, "trip choices" comment noise, doc-block consumer keys) — copies were made from another project and **adapted into this product** — but the adapted logic genuinely belongs here.
- Therefore #1–#2 are classified **REQUIRED** product functionality (per the classification rubric — "genuine product functionality"), while being explicitly **NOT required for a valid bootstrap** (see Task 3).

### 2.4 Where originals are recoverable

- **Paths + SHA-256 of the exact deleted state:** `post-cleanup-sha256.txt` (all 16 + `SearchApi.php`; the pre-cleanup manifest cross-check confirms these rows).
- **Full content:** backup ZIP (§1). Manifest-listed file hashes should be verified against restored/examined content before any reuse — at least 8 files changed between ZIP and deletion.
- **No Git history exists** (repo is not a git repository).

---

## 3. TASK 2 — Management/Invoice residue analysis

### 3.1 Are Invoice classes part of Synergy MultiVendor Agents?

**No — as product content.** Evidence:

1. **Dummy data, no product logic:** both Invoice classes return hardcoded mocks (§2.2 rows 14–15) — there is no invoice domain logic anywhere in them.
2. **Foreign text domain:** `esc_html__('Page', 'ex')` — 'ex' is not this plugin's `synergy-ma-trans` (present in ~40 call sites across the deleted Management/Invoice/REST classes).
3. **They were nevertheless integrated** into this repo: they registered routes under *this plugin's* REST namespace (`synergy/v1/invoice/...`), were covered by *this repo's* Phase-1 security remediations (SEC-012 → 503 disabled stubs, confirmed by `RestSecurityTest.php` expectations `sma_rest_invoice_login_disabled` / `sma_rest_invoice_verify_disabled`), and the given text-domain localization for the Invoice *app shell* (`Synergy invoice Management System`) uses `synergy-ma-trans`. So: repository artifact of this plugin, yes; product function, no.

### 3.2 Countable Invoice/Management references remaining in the current repository

Discrete reference sites (counting file:line occurrences of the relevant imports/routes/menus):

| Cluster | File(s) | Lines | Nature | Disposition if Invoice/Management stays deleted |
|---|---|---|---|---|
| `use` imports (13 Mgmt + Mgr + 2 Invoice) + instantiations (16 `new`) | `src\Plugin.php` | L6–21 (15 `use`), L178–194 (16 `new`; + Manager 1 line = 16 call sites) | **FATAL** — the bootstrap breaker | Remove or feature-guard (decision D-1) |
| Invoice **front app shell** (enqueue + localize of the deleted React invoice app) | `src\Plugin.php` | L382–401 | dead UI wiring (build\ empty) | remove with the Invoice app shell decision (D-2) |
| Invoice **back app shell** (admin page enqueue+localize, page slug whitelist 'invoice') | `src\Plugin.php` | L486–508 | dead UI wiring; menu stays in RepresentativeAdmin | same (D-2) |
| Invoice page title/404 strings + settings path check | `src\Plugin.php` | L545–546, L564 | cosmetic/legacy | remove with D-2 |
| 'Invoice Admin' admin menu | `src\RepresentativeAdmin.php` | L400–413 | dead placeholder menu (renders `templates\admin\test.php`) | remove with D-2 |
| 'Invoice Management' marketing card | `templates\admin\dashboard-grid.php` | L109–111 | dead dashboard card | remove or repurpose (D-2) |
| STATIC security regression assertions on deleted files (SEC-001 UsersApi, SEC-002 CustomersApi, SEC-003 UpdateProductApi, SEC-004 ByBotApi, SEC-012 Invoice ×2, R.EXT-1, Phase-1.4 tripwire ×9) | `tests\security-phase1-static.php` | L541–606, L740–770 area | **red tests** (72 failing assertions, all `file unreadable`) | rewrite per-class only after the restore/delete decision per class (D-3); do NOT weaken assertions that map to restored classes |
| REST security tests expecting `synergy/v1/invoice/get-code` + `/verify` → **503 disabled** | `tests\integration\RestSecurityTest.php` | L166–200 | hard security contract (OTP surface must stay dead; no token material) | keep the *contract*, rewrite the mechanism: assert routes **absent (404)** if Invoice stays deleted; restore verbatim if SecurityApi is restored |
| integration-http contract entries R3/R4 + canned 503 mock responses | `tests\integration-http\contracts.php` L126–127, L196–214; `client.php` L372–376 | | mock-only (selftest passes today) | same as above row |
| **Total invoice-string references to decouple or re-point** | 4 source files + 4 test files | **44 occurrences** (18 Plugin.php, 4 RepresentativeAdmin, 3 dashboard-grid, 19 tests) | | see §7 |

### 3.3 Management-specific references remaining

- All in `Plugin.php` L6–21 + L178–190 (§3.2 row 1) plus the STATIC test stacks (row 8). **Zero templates, zero other src files, zero runtime hooks** reference the Management classes — decoupling is confined to `Plugin.php` + test decisions.

### 3.4 Related residue that is NOT Invoice (advisory — product contamination list)

- `templates\global\adanfarm-error.php / -help / -message / -success / -warning` — **5 templates from a different product ("Adanfarm", `@package adanfarm`)** retained among this plugin's templates. Prior audit missed this. Reading them is harmless (only reachable if a template include targets them — grep shows **no include references** from remaining src/templates → inert), but they are unrelated-project contamination in the *surviving* tree.
- 5 deleted React app shells are still enqueue-wired: `management` (L338–358), `freelance` (L360–380), `invoice` (L382–401), `support` (L443+), `payment` (commented) — all point at emptied `build\`.
- Foreign cypress config `cypress.config.js` (`advanced-role-manager` + embedded wpAdmin credentials) — documented in prior report 04/B5, still present.

---

## 4. TASK 3 — Bootstrap dependency analysis

### 4.1 Why each class is instantiated

| Missing class (group) | What it does at construction | Hooks/services it brings | Consumer of those hooks |
|---|---|---|---|
| Management product/product-list family (#1–4, 7–12) | registers `rest_api_init` routes `synergy/v1/getproducts|getpagedproducts|updateproduct|updateproductbybot|getpages|getproductgroups|gettotalcategories|gettotalcustomers|gettotalusers|getpagedposts|gettotalbrands` | REST only; each route's permission callback in the *backup* was `__return_true` (final state unknown for #1/#2/#9/#10 — re-hardened post-backup) | deleted Management React app and/or external bot |
| `AddProductsApi` | `draft_to_publish` (late, prio 100) → `wp_remote_post(bot.offl.ir/api/v1/products)` | one-time publish webhook | external bot system |
| `AddMetaProductApi` | `add_meta_boxes_product` → seeds `update_by_bot=0` | product-edit meta seeding | the bot-update feature family |
| `Market\Rest\Manager` | `rest_api_init` registrar; `woocommerce_rest_prepare_product_object` filter; 3× `synergy_*` filters; class-map loop | dynamically registers **AdminReport/AdminDashboard/AdminMisc** controllers; all other 15 entries commented out | Management React app (deleted) |
| `SecurityApi` / `DashboardApi` | `rest_api_init` → `synergy/v1/invoice/get-code|verify|dashboard-reports|get-active-city` | REST only (final state = 503 disabled stubs) | nothing real (disabled by design, SEC-012) |

### 4.2 Consequence of omission per group (proved by source, not executed)

- **No fatal anywhere**: no surviving class, template, or runtime hook references any of the 16 by name (grep §2.2 "refs elsewhere") — the *only* executable reference is `instances()` itself.
- Omitting the Management product family = the plugin has **no `synergy/v1` product REST surface** (this is already true today — the plugin registers **zero** REST routes; route loss is not a runtime regression because bootstrap currently dies before `rest_api_init`).
- Omitting `AddProductsApi`/`AddMetaProductApi` = bot publish-push disabled; products created later get no `update_by_bot` seed (recoverable later via one-off meta migration if the feature returns).
- Omitting `Manager` = nothing (its class-map loop is even self-protecting: `file_exists`/`class_exists` guards mean it degrades silently).
- Omitting Invoice stubs = the OTP surface moves from "503 corrected response" to "404 unknown route". The security *intent* (endpoints dead, no token material) remains satisfied — arguably more strongly — but the 503-shaped test contracts must be rewritten (§6).
- **What still breaks if only `instances()` is trimmed but the rest of Phase A is skipped:** 7 undefined-helper call sites become the next layer of fatals/partial pages (§5), and admin list pages crash on `getTarikh()` — the bootstrap fix is *necessary but not sufficient* for a working plugin.

### 4.3 Can each omission be safe / is there an existing replacement?

- **Safe to omit:** all 16 — verified no hidden references (Task 2 §3.3: references confined to `Plugin.php` + tests).
- **Existing replacement:** none — the plugin currently has **zero REST routes** (only candidate REST code is the dead `RepresentativeRestController.php`, itself a foreign copy). That's consistent with the prior audit; there is *no* duplication of the deleted classes' APIs in surviving code. The bot-update *semantics* survive purely as encoded test contracts.

### 4.4 Minimum genuine product set for a valid bootstrap

1. `includes()` (already present, 9 files).
2. `instances()` reduced to exactly the 5 representative-family instantiations:
   ```php
   new RepresentativeAdmin();        // L172 — menus, settings, list tables (instantiates RepresentativeList/VerifyList/WithdrawList on demand at L436/442/453)
   new RepresentativeDashboard();    // L173 — account endpoints + templates
   new RepresentativeProducts();     // L174 — calculator CPT + admin_post handlers
   new RepresentativeAjax();         // L175 — 5 wp_ajax handlers
   new RepresentativeWithdraw();     // L176 — withdraw CPT + admin_post handlers
   ```
   plus deletion of the 15 `use` imports (L6–21), since guarded instantiation alone would still leave dead imports (harmless) but removal makes the decouple auditable.
3. Result: zero deleted-class references at load time; plugin boots with only in-repo classes. **This is the entire required class-side repair.** Everything else (helpers, commission, security fixes) is separate (§5–§7).

---

## 5. TASK 4 — Missing helpers (revised inventory)

**Correction to the prior audit:** the "5 undefined helpers" list was incomplete. A full defined-vs-called diff over src+templates (footnote: definitions verified file:line) yields **7 active, 3 dead-code-only, 2 comment-only** undefined names. None are defined anywhere in the repo *or in the backup ZIP's entire plugin tree* (incl. templates and all 84 backup src PHP files) — i.e., **no helper was ever shipped inside this plugin**.

### 5.1 ACTIVE undefined helpers (reached on some execution path)

| # | Helper (sig observed) | Call sites | Intended behavior (from call-site evidence) | Belongs to product? | Replaceable / safety of independent implementation | Confidence |
|---|---|---|---|---|---|---|
| 1 | `synergy_get_option( $key, $group, $default )` | `functions.php` L171 (rep roles), L176 (commission type), L177 (commission value); **also 6 commented block sites** at `Plugin.php` L120/343/365/452/473/494/515 | Marketplace-parent options API — proven by the deleted `Market\REST\Manager` L141 using the same signature with its own groups (`'store_open_close','synergy_appearance','on'`); here used for groups `synergy_representative_setting` / `synergy_general`. **Storage schema of the setting framework is NOT in this repo (parent-owned)** | Shared/parent API — **plugin is a module of the "Synergy" parent platform** | WP replacement: plain `get_option()` + explicit storage contract, or a local thin wrapper replicating the group/key mapping. **Independent implementation is safe ONLY after the storage contract is decided** (which option names hold the settings when the parent framework is absent — currently the settings framework calls never even have their filters answered in-standalone) | H (need) / M (schema) |
| 2 | `synergy_is_user_representative( $user_id )` | `functions.php` L418 (policy check inside `synergy_user_update_to_representative`), `RepresentativeDashboard.php` L164 (nav dropdown render), L201 (become-a-rep guard), `templates\account\become-a-representative-section.php` L10 (section state) | Boolean "user has the `representative` role" — companion to in-repo `synergy_is_user_seller()` (L66) and twin of the role registered in `Plugin::user_roles()` (`add_role('representative', …)`) | **Yes, pure WP role logic** | YES — `user_has_role`-style check over `WP_User::roles`; safe to implement independently; **no parent dependency** | H |
| 3 | `synergy_is_user_representative_active( $user_id )` *(NEW vs prior audit)* | `RepresentativeDashboard.php` L201 (only) | Boolean "user is an approved/active representative" — distinct from #2 by lint (parallel in the same condition); "active" state likely derives from verify-status/approval meta (candidates in this plugin: `representative_docs_approve`, verify-status keys — exact key is a **design decision**) | Yes (product-local state) | YES — one user-meta read once the business rule for "active" is fixed | M (semantics) |
| 4 | `synergy_user_roles()` | `RepresentativeAdmin.php` L63 (feeds role multi-select for `representative_permitted_admin_roles`); commented twin L103 | Enumerate editable WP roles for the admin settings UI | Yes (generic WP) | YES — `wp_roles()->get_names()`; zero risk | H |
| 5 | `synergy_get_representative_base_url( $user_id )` *(NEW)* | `RepresentativeDashboard.php` L140 (my-account top nav "Dashboard" link inside the representative dropdown) | Absolute URL of the representative dashboard page — the in-repo analogues already exist (`wc_get_account_endpoint_url('representative-orders')` etc., L143-162) and the dashboard page is created/registered by `setup_pages()` + `RepresentativeDashboard::register_representative_endpoint` | Yes (product-local routing) | YES — implement from the same endpoints/option that `setup_pages()` already maintains (`synergy_representative_page_created`); must decide behavior when the page does not exist | H (need) / M (edge cases) |
| 6 | `getTarikh()` — no args | 3 list tables: `RepresentativeList` L147, `RepresentativeVerifyList` L141, `RepresentativeWithdrawList` L127-128; 3 templates: `representative-orders.php` L79, `representative-withdraw-archive.php` L52, `representative-withdraw-list.php` L52 | Factory returning the Jalali date helper **`Tarikh`** — whose class file (`src\Tarikh.php`) is *present in the repo* and works (autloadable) but is not `require`d in `includes()` and no factory exists | **Yes — 100% product-internal** | YES — one-liner factory `return new Tarikh();` (+ optional `require_once` of Tarikh.php in `includes()`); safest and most independent of all helpers | H |
| 7 | `synergy_withdraw_method_bank( … )` | `functions.php` L490 — **string callback** in the `synergy_withdraw_register_methods()` methods map ('bank' ⇒ `['title' => 'Bank Transfer', 'callback' => this]`) | Renders/validates the bank-transfer withdraw-method UI for the specified withdraw flow | Feature is **orphaned**: `synergy_withdraw_register_methods()` (L481) has **zero callers** in the whole repo — the methods map is never wired into any hook. **Downgraded from the prior audit's "fatal/critical": today this missing callback can NEVER execute** | Either delete the orphaned withdraw-methods scaffold, or implement it *and* wire the map. Independent implementation is safe either way once the feature decision is made | H (orphan fact) / M (intent) |

### 5.2 Undefined in DEAD code only (`src\RepresentativeRestController.php` — never loaded)

| Helper | Site | Note |
|---|---|---|
| `synergy_get_current_user_id()` | L131, 147, 151–152 | Same parent-marketplace API (paired with `synergy()` calls in that file) |
| `synergy_follow_store_is_following_store(…)` | L389 | "follow store" marketplace domain — copy-paste residue |
| `synergy_follow_store_toggle_status(…)` | L105 | same |

These do **not** need implementing; they die with the file (prior audit's A8 "delete `RepresentativeRestController.php`" still applies).

### 5.3 Undefined only inside comments

`synergy_calculator_get_list_icon()` (`representative-orders.php` L97) and `synergy_calculator_get_new_icon()` (16 commented occurrences across 7 templates) — calculator leftover; **no action needed** beyond comment-cleanup if desired. `synergy_is_seller_has_order` appears only in STATIC-test narrative text (L930), not as a call.

### 5.4 Ownership verdict on the helper family

The `synergy_*` naming layer (options API, current-user id, follow-store, seller-checks) is the **parent "Synergy Marketplace" platform API surface** — evidence: signatures/domains match the deleted集市 `Market` tree's usage, none of them are defined in this repo or in its full backup. The representative-specific ones (#2, #3, #5, #6) are **this plugin's own** helpers that were simply never implemented in-repo (the plugin presumably was only ever run inside the parent platform, which supplied some of them). **Implication:** helpers #1's correct implementation depends on an owner decision about parent-platform independence; #2–#6 can be implemented self-contained immediately; #7 is a bulk decision.

---

## 6. TASK 5 — Tests & regression contracts

All current failing tests and their classification (suite results unchanged since 2026-10-30 full battery):

| Test artifact | What it actually tests | Depends on deleted classes? | Classification | Confidence |
|---|---|---|---|---|
| `tests\unit\run.php` + `ValidationUnitTests.php` (18 cases) — UNIT suite | **Genuine product functionality**: real `UpdateProductApi::parse_product_id()/normalize_price()` and bot-variant semantics — Phase-1.1 + R.EXT-1 remediation contracts (no test-only copy exists by design) | **Yes** (fatal-free fail: class-not-found via reflection factory) | **KEEP VERBATIM — tests for genuine product functionality that depend on deleted classes.** Green requires restoring #1/#2 (with remediated semantics) or authoring replacement implementations that satisfy exactly these contracts. Do NOT weaken or retire | H |
| `ValidationTest.php` (PHPUnit port, 18 cases — part of the 18 PHPUnit failures) | same catalogue through PHPUnit | Yes | same as above | H |
| `tests\unit\run-representative-ajax-security.php` (**REP-AUTH-1**, 10/10) | authorization of the 3 admin AJAX handlers on *surviving* classes | No | **PRESERVE VERBATIM — must remain unchanged** (passing security regression) | H |
| `tests\unit\run-representative-verify-form-security.php` (**REP-AUTH-2**, 12/12) | front verify-form handler gates | No | **PRESERVE VERBATIM** | H |
| `tests\unit\run-representative-withdraw-security.php` (**REP-WD-1**, 14/14) | withdraw handler gates incl. ownership | No | **PRESERVE VERBATIM** | H |
| `tests\security-phase1-static.php` — passing ~82 assertions | markers/SEC-018/tripwires on surviving files | No | **KEEP VERBATIM** | H |
| `tests\security-phase1-static.php` — **failing 72 assertions** | strict permission-callback/404-rate/architecture assertions + Phase-1.4 comment-only credential tripwires against `Management/UsersApi.php`, `CustomersApi.php`, `UpdateProductApi.php`, `UpdateProductByBotApi.php`, `Invoice/SecurityApi.php`, `DashboardApi.php`, `BotApi/BrandsApi/CategoriesApi/PostsApi/ProductGroupsApi` | Yes (all failures are `file unreadable`) | **REWRITE, not blankly retire** — per-class, only after a per-class restore/delete decision (D-3): for permanently removed classes, replace each stack with an equivalently strict assertion at the new architecture level (e.g., "no unauthenticated synergy/v1/* read routes exist" / "no credential-like literals in any shipped PHP file"); for restored classes, keep verbatim. Retiring them without replacement is prohibited by the no-weakening rule, because SEC-001/002/003/004/SEC-012 were *this plugin's own* remediation contracts | H (facts) / M (target shape) |
| `RestSecurityTest.php` L166–200 — invoice `/get-code` & `/verify` must answer **503** with no OTP material | security contract *on the Invoice scaffold surface* this repo remediated | Yes (mechanism) | **REWRITE the mechanism, PRESERVE the contract:** if Invoice stays deleted, assert routes absent (404) and that no `synergy/v1/invoice/*` route can ever serve token material; if restored, keep verbatim | H |
| `tests\integration-http\contracts.php` R3/R4 + `client.php` canned 503s | mirror of the above at HTTP-contract level (mock-only; selftest currently green because the client mocks return the canned 503s) | Partial (mock echo) | KEEP the mock harness; update canned responses only if the real contract changes (mocks must keep mirroring reality) | M |
| `tests\integration\RestSecurityExtendedTest.php`, `CapabilityGrantTest.php`, `RepresentativeAjaxExtendedTest.php` (all in the 34 persistent skips — env-gated) | broader REST/capability layer incl. synergy/v1 expectations | Partially (some reference deleted-surface expectations) | unchanged; revisit during Phase E when WP harness comes up | M |
| `tests\verify-phpunit-modes.php` (MODES 3/5) — A1/A3 fail | mode-selection contract; failures are *cascades* of the unit catalogue, not independent regressions | indirect only (fail-closed cases D/E PASS) | keep; heals automatically when the unit catalogue heals | H |
| `tests\integration-http\run.php --selftest` (15/0/3) | harness self-test | No | keep; unchanged | H |

**Preservation directive satisfied:** REP-AUTH-1, REP-AUTH-2, REP-WD-1 are all named PRESERVE VERBATIM above. **No assertion weakening occurred or is proposed anywhere.**

---

## 7. TASK 6 — Commission logic (independent of the missing classes)

All three defects live in **`src\functions.php` → `get_customer_order_commission()` L163–223** — pure product logic, no Invoice/Management dependency.

### 7.0 Data flow (proven by call-site grep)

```
woocommerce order items + settings options
   └─ get_customer_order_commission( order_id )      functions.php L163-223  [core calculator]
        └─ get_customer_total_commission( user_id )  functions.php L140-161  [sums over wc-completed orders via _customer_user meta]
             ├─ get_representative_remain( user_id )            [L295-304] = commission − total_withdraws
             │    ├─ RepresentativeList.php:L167  (list-table cell)
             │    ├─ RepresentativeWithdraw.php:L205 (withdraw submit-path balance check)
             │    └─ dashboards: dashboard-grid.php:L81, dashboard.php:L85, representative-dashboard.php:L90
             └─ get_representative_withdrawable_remain( user_id )[L306-316] = commission − processing − total用水淀粉勾芡
                  ├─ representative-withdraw-new.php:L58-59 (the front submit-form MAX cap)
                  └─ dashboards: dashboard-grid.php:L73, dashboard.php:L77, representative-dashboard.php:L82
```
Settings source rows used by the calculator: per-category settings from option `representative-product-settings` (seeded by `Plugin::activate()` L204-222 with keys `group/type/amount/min`) — but **all four option reads at L171/176/177 go through the undefined `synergy_get_option`** (helper #1) → **the whole function currently fatals at first call**. The three logic bugs are beneath that fatal and will bite immediately after helper #1 is fixed, which is why they must be fixed together.

### 7.1 Bug A — `$min` reads the wrong setting key (financial, HIGH)

- **Source:** `functions.php` **L202**: `$min = $setting['amount'];` — should be `$setting['min']`.
- **Current behavior:** the category-level *minimum quantity threshold* used at **L209** (`if($item_quantity > $min)`) is seeded with the *commission value* instead of the `min` key (which `activate()` correctly writes, L218).
- **Expected business behavior:** a category setting applies its commission only when the ordered item quantity exceeds the configured `min`.
- **Financial impact:** commission per item is dropped/awarded by the wrong gate. With a `percent` category of `amount = 10` and intended `min = 0`, items with quantity ≤ 10 accrue **nothing** → commissions are systematically *understated* → representatives' `remain` is under-counted → withdrawals blocked (false "insufficient balance"). Conversely, a category with small `amount` and large `min` may *overstate*. Both directions corrupt `remain`, `withdrawable_remain`, and end-user money-out decisions. Confidence HIGH (settings writer at L218 is unambiguous).
- **Callers:** every consumer in §7.0 (withdraw validation at `RepresentativeWithdraw.php:L205` is the money-out path).
- **Required regression tests:** per-category `percent` with `min=0` boundary (qty 1), `min=3` (qty 2 vs 3 vs 4), `fixed` type with `min`; a two-item order mixing categories; plus a test asserting the gate uses the `min` key, not `amount`.

### 7.2 Bug B — regular/sale price locals are swapped (latent, currently NO financial impact)

- **Source:** `functions.php` **L186–187**:
  ```php
  $regular_price = $product->get_sale_price();      // L186 — comment says "raw sale price"
  $sale_price    = $product->get_regular_price();   // L187 — comment says "raw regular price"
  ```
- **Current behavior:** variables are assigned crosswise **and never used afterward** (verified: `$regular_price`, `$sale_price`, and `$active_price` (L185) appear nowhere else in the function body — the row total is computed from `$item_total`/`$amount` only, L209–217).
- **Expected business behavior (naming intent):** `$regular_price` ← `get_regular_price()`, `$sale_price` ← `get_sale_price()`; if the fields were ever intended to participate in the calculation (e.g., "commission on regular vs sale price" variants), that intent is currently silent.
- **Financial impact today: NONE** (dead assignments). It is maintenance debt + a trap: anyone "activating" these variables' obvious intent would silently compute from the wrong price.
- **Callers:** none (dead). **Required regression tests:** a static/architecture test (e.g., assert the commission path reads `get_price()`/line totals only) plus — if price-based commission variants are planned later — explicit unit tests before wiring. **Correction to the prior audit:** report 08 described this as "regular/sale price variables swapped" with financial weight; the corrected classification is **latent-only, zero current impact**.

### 7.3 Bug C — stale `$setting` carry-over across order items (financial, HIGH)

- **Source:** `functions.php` **L195–199**:
  ```php
  if(!is_null($product_cat_id)){
      $setting = isset($settings[$product_cat_id]) ? $settings[$product_cat_id] : null;
  }
  if(!is_null($setting)){          // L199 — $setting may be UNDEFINED (PHP notice) or STALE from the previous item
  ```
- **Current behavior — two failure modes:**
  1. **First item has no category:** `$setting` was never assigned → `is_null($undefined)` → true (with "Undefined variable `$setting`" PHP warning in PHP 8) → `!is_null()` false → falls to the `else` global-commission branch (L204-207). Correct *outcome*, wrong *mechanism* (warning + accidental reliance on undefined-var semantics).
  2. **A later item has no category while a previous one did:** the `if(!is_null($product_cat_id))` guard skips re-assignment, so `$setting` **retains the previous item's category setting** (stale carry-over) — the null-category item is then **commissioned with the previous item's category rate/mix**. This is a real money corruption: e.g., a 10%-category product followed by a no-category accessory prices the accessory at 10%.
- **Expected business behavior:** any item whose category is absent (or whose category has no setting) must use the **global commission branch** (L204-207), consistently.
- **Financial impact:** case 2 mis-prices items in both directions (over/under); case 1 raises PHP warnings per item (notice pile-up; in strict contexts could surface as errors). Affects the same downstream chain as Bug A.
- **Callers:** same chain (§7.0).
- **Required regression tests:** order `[cat-A item, null-cat item]` → null-cat item must use global settings; order `[null-cat only]` → global settings, and **no PHP warning** should be emitted (assert via error-collection in the test harness); order `[cat-A, cat-B]` → each uses its own category (guards against the inverse carry-over too).
- **Adjacent defect observed while reading the function (not one of the three):** **L183–184 + L194** — `$vendor = get_userdata( $vendor_id )`; if a product's author account was deleted, `get_userdata` returns `false` and **L194 `$vendor->roles` fatals**. Defensive check needed when Phase A runs. Also **L173** `foreach($vendor_permitted_roles as $v){ $vendor_permitted_role_array[] = $v['id']; }` silently assumes array-of-arrays shape of the option; if helper #1's default `[]` takes precedence and the option is a flat array, this fatals on `['id']` access — part of the same "settings storage contract" decision.

---

## 8. TASK 7 — Final dependency map

### 8.1 Diagram

```
TERMINATION-AT-LOAD (today)
synergy-multivendor-agents.php
  └─ SMA\Plugin::__construct
       ├─ define_constants()  [SYNERGY_REPRESENTATIVE_ASSETS→ emptied assets\ ; …VIEWS→ templates ✓]
       ├─ includes()           [9 files — REPRESENTS THE ONLY LOADED PRODUCT CODE ✓ all present]
       ├─ load_hooks()         [enqueues → emptied assets\|build\  (dead UI, non-fatal)]
       ├─ instances() ──────► ✋ FATAL: 16× new <deleted class>
       │      ├─ 5 survivors: RepresentativeAdmin/Dashboard/Products/Ajax/Withdraw  [genuine product ✓]
       │      ├─ 13× SMA\Management\…        [1 file = REQUIRED product API pair; 11 = OPTIONAL feeds;+]
       │      ├─ 1×  SMA\Market\Rest\Manager [UNRELATED parent-marketplace copy]
       │      └─ 2×  SMA\Invoice\…           [UNRELATED dummy scaffold stubs]
       └─ user_roles()         [add_role 'representative' + caps  ✓]

LOADED-BUT-INCOMPLETE LAYER (after instances() trim)
  functions.php ── needs 7 helpers (§5.1) ──► 4 fatal paths (commission L171/176/177,
      account L418, dashboards L140/164/201, admin settings L63, list pages getTarikh ×6)
  RepresentativeProducts ── SEC findings B2 (broken nonce) — Phase A4
  RepresentativeWithdraw ── REP-WD-1 gates intact ✓; B1 (admin delete no nonce) — Phase A5

TEST LAYER
  REP-AUTH-1/2, REP-WD-1, SELFTEST ──► PASS ✓ (guard: PRESERVE VERBATIM)
  UNIT(18) + ValidationTest ─────────► depend on SMA\Management\UpdateProductApi + UpdateProductByBotApi [REQUIRED pair]
  STATIC ── 82 pass / 72 fail (all "file unreadable" on deleted paths)
  RestSecurityTest invoice 503s + contracts R3/R4 ──► 503-contract on Invoice stubs [UNRELATED surface, security contract to preserve]
  MODES, PHPUnit ──► park on the catalogue above

FOREIGN RESIDUE (not load-bearing)
  cypress.config.js (foreign project + credentials) · templates\global\adanfarm-*.php ×5
  RepresentativeRestController.php, Represetative.php (dead twins) · 5 dead app-shell enqueues
```

### 8.2 Disposition table

| Dependency | Discipline | Action |
|---|---|---|
| `Plugin.php` L6-21 imports + L178-194 instantiations | decouple | **Remove / feature-guard** — single-file change; unblocks boot (Task 3 minimum) |
| Helpers #2, #3, #4, #5, #6 | repair | Implement in `functions.php` (self-contained; #6 trivially factory over `Tarikh`; store schema for #1 decided first) |
| Helper #1 `synergy_get_option` | decide | Implement a local storage contract OR keep parent dependency and *declare* it — currently the worst state: neither present nor declared |
| Helper #7 `synergy_withdraw_method_bank` | decide | Delete orphaned withdraw-methods scaffold or implement + wire it |
| `UpdateProductApi` / `UpdateProductByBotApi` (REQUIRED pair) | decide/repair | Restore from manifest-tracked state & re-apply SEC-003/004/R.EXT-1 semantics (content recoverable only via newer backups than the ZIP — else re-implement against the 18-test contract) |
| 11 OPTIONAL Management classes | decide | Return only if the agent product roadmap re-admits the feeds/webhook (`AddProductsApi` incl. offl.ir ownership); otherwise leave deleted and update STATIC stacks |
| Invoice ×2, `Market\Rest\Manager` | decouple | Do not restore (matches your directive). Rewrite the 503-contract tests to route-absence; remove the 44 invoice references clusters with the app shells; leave the dead file RepresentativeRestController for deletion (A8) |
| Commission functions L163–316 | repair | Fix Bugs A + C (+ optional B cleanup + L194 defensive check) with the §7 regression tests |
| REP-AUTH-1/2 + REP-WD-1 suites + passing STATIC corpus | preserve | No changes |
| SECURITY ledger | untouched | Stays as-is; new facts recorded only in this report |

---

## 9. Final summary

1. **REQUIRED classes: 2** — `SMA\Management\UpdateProductApi`, `SMA\Management\UpdateProductByBotApi` (genuine agent/bot product-update functionality; the only deletion-coupled test contracts). They are product-required, **not** bootstrap-required.
2. **UNRELATED classes: 3** — `SMA\Market\Rest\Manager` (parent-marketplace core copy, dependent on the absent `synergy()` platform) and `SMA\Invoice\SecurityApi`, `SMA\Invoice\DashboardApi` (dummy scaffold stubs, foreign text domain `'ex'`, fake token/pixel data; SEC-012-disabled). Restoring them contradicts the given directive and adds no product value.
3. **OPTIONAL classes: 11** — `ProductsApi`, `BotApi`, `AddProductsApi` (incl. the **bot.offl.ir webhook** — candidate REQUIRED if the bot is still an owned integration), `AddMetaProductApi`, `ProductGroupsApi`, `CategoriesApi`, `CustomersApi` (SEC-002 history), `UsersApi` (SEC-001 history), `PostsApi`, `BrandsApi`, plus the never-instantiated 17th deleted file `SearchApi.php`. All were data feeds for the deleted Management React app. **UNKNOWN: 0** (all 16 had content-level evidence; the only residual unknown is the final hardening state of 4 files whose ZIP↔manifest sizes differ — flagged in §2.2).
4. **Minimum bootstrap repair:** one file — `src\Plugin.php`: remove the 15 `use` imports (L6–21) and reduce `instances()` (L170–195) to the 5 surviving `Representative*` instantiations. Zero deleted classes are needed; nothing else references them at runtime. This alone lets the plugin boot with in-repo code only.
5. **Unrelated Invoice references remaining: 44 discrete references across 8 files** (Plugin.php 18, RepresentativeAdmin.php 4, dashboard-grid.php 3, tests 19) + the removed-with-them asset/app-shell wiring (build/css|js/invoice, assets\src\invoice) + separately **5 unrelated-project "adanfarm" template remnants (non-Invoice contamination)** and the foreign cypress config.
6. **Status of the helpers: 7 active undefined** (previous audit listed 5; new: `synergy_is_user_representative_active`, `synergy_get_representative_base_url`; and `synergy_withdraw_method_bank` is now proven **orphaned — no caller — zero runtime fatal today**), **3 defined only in dead code** (`RepresentativeRestController.php`), **2 comment-only**. None were ever defined anywhere in the repo or its backups: 4 of them (`synergy_get_option`, `synergy_get_current_user_id`, 2 follow-store) belong to the parent "Synergy Marketplace" platform API; 5 are implementable self-contained (#2中的作用 role check, #3 active-state, #4 roles list, #5 base URL, #6 Tarikh factory).
7. **Status of the 3 commission bugs:** (A) **L202 wrong setting key** — financially impactful once reachable (wrong min-quantity gate → corrupt `remain`/withdraw limits) — HIGH; (B) **L186–187 swapped variables** — *dead code, zero current financial impact* (correcting my earlier assessment), latent trap — LOW; (C) **L195–199 undefined/stale `$setting` cross-item carry-over** — financially corrupting for null-category items preceded by categorized items + PHP warnings — HIGH. Plus adjacent defects: L194 null-author fatal and L171-177 `synergy_get_option` fatal (helper #1). Independent of Invoice/Management in every line.
8. **Recommended next implementation phase:** **Phase A1 — the one-file bootstrap decouple** (§8.2 row 1 + Task 2 §3.2 D-1), immediately followed by **A2 helper implementations** (#2-#6 self-contained; #1 storage-contract decision first) and **A3 commission fixes** (Bugs A, C, L194) with the §7 regression tests — then the per-class restore/delete decision (D-3) that determines how the STATIC/REST security test stacks get rewritten. Full sequencing remains as the approved roadmap (reports 09/10), with this report's D-decision list appended: **(D-1)** instances() trim style, **(D-2)** app-shell/menu/card removal scope for management/freelance/invoice/support, **(D-3)** restore-or-delete per OPTIONAL/REQUIRED class, **(D-4)** `synergy_get_option` storage contract, **(D-5)** offl.ir bot integration ownership, **(D-6)** withdraw-methods scaffold fate, **(D-7)** Adanfarm template removal.

### Compliance statement

The audit touched **no PHP source, no tests, no configuration, no dependencies, and no data**. Files were extracted from the checkpoint ZIP into the audit-only folder `post-cleanup-audit-tmp\backup-src-extract\` for reading; the extraction is an analysis artifact, and no content was placed under `src\`. Every conclusion above is evidence-backed; confidence levels are stated inline. **No fix has been implemented.**
