# Global Administrator Admin App — Product Architecture & UX Reconstruction Blueprint

> **Date:** 2026-12-12
> **Product:** Synergy Commerce Partners (plugin directory `synergy-multivendor-agents`, menu `synergy-systems`)
> **Mission type:** read-only investigation and blueprint. **No implementation.**
> **Status:** evidence for Product Owner review. This document is **not** Product Owner acceptance.
> **Scope of change:** one new file (this report). No application source, test, configuration, database record, decision record or existing document was modified.

---

## 0. How to read this document

Every claim carries one of these tags:

| Tag | Meaning |
|---|---|
| **[FACT]** | Verified in the repository by reading the named file/symbol, or by a read-only command whose output is quoted. |
| **[CONCLUSION]** | An evidence-based inference from one or more facts. It is not a measurement. |
| **[RECOMMENDATION]** | A proposal for the Product Owner. Not approved, not implemented. |
| **[ASSUMPTION]** | A working assumption made to keep the blueprint complete. It needs confirmation. |
| **[OPEN]** | A question that only the Product Owner can answer. |

**Investigation boundary.** The investigation was performed on the plugin at
`wp-content/plugins/synergy-multivendor-agents`. The live site (`http://projects.test`) was **not**
driven in a browser for this mission: no login, no click-through, no screenshot review. Every
statement about rendered appearance is therefore a statement about the code that produces it, and is
labelled as such. Where visual quality is judged, the judgement is explicitly marked
**[CONCLUSION]** and the Product Owner must confirm it visually.

**Workspace note.** The investigation ran inside the plugin itself,
`wp-content/plugins/synergy-multivendor-agents`. This report is written into its `docs/reports/`
directory, where the other administration reports already live.

---

## 1. Executive summary

**What exists today.** Synergy Commerce Partners has **two administration surfaces that do not share
a design, a language pipeline, or an information architecture**:

1. **Five classic WordPress admin pages** registered by `SMA\RepresentativeAdmin` and
   `SMA\AdminApp\AdminAppAssets`: the top-level landing page `synergy-systems`, plus
   `representatives`, `representative-verifications`, `representatives-withdraw` and `sma-admin`.
   The first four are PHP list tables and a PHP dashboard rendered with Bootstrap-RTL and inline
   CSS. **[FACT]**
2. **One React application** (MUI 7, MUI X 8, Redux Toolkit, i18next) mounted only on
   `page=sma-admin`, with
   14 hash routes across 12 feature modules: dashboard, representatives, verifications, withdraws,
   commission orders, commission settings, products, reports and four notification screens.
   **[FACT]**

**The central structural problem.** The React application is **Representative-centric**. The
approved ecosystem — Principals, Marketers, Affiliates, agreements, commission obligations,
settlement batches, payments, adjustments — has **server-side capability but no administration
screen**. `sma-commercial/v1` already exposes agreement, assignment, commission, adjustment and the
full settlement lifecycle (create → calculate → reserve → finalize → approve → dispatch → retry →
inquire → reconcile) behind `require_admin`. **Not one of those routes is called by the admin
application.** **[FACT]**

**The second structural problem.** Localization is **structurally broken, not merely incomplete**.
The React bundle is forced to Persian and RTL by three independent hard-coded values
(`i18nLanguage => 'fa'`, `dir="rtl"` on the mount node, `createAppTheme('rtl', …)`), and the only
language control in the codebase (`LanguageToggle`) is **never rendered**. Both locale files are
complete and in perfect key parity (268/268), so the translations exist and cannot be reached.
**[FACT]**

**The third structural problem.** The three "legacy" screens the Product Owner flagged are not
obsolete code: they are **live, functional, and still linked from the React sidebar**, while the
React app duplicates all three concepts — the Representative list and the withdraw list in full, the
verification workflow in part. The duplication is the defect, not the PHP itself. **[FACT]**

**Verdict.** The application is **not** a coherent Global Administrator product. It is a working
Representative operations console with a partially built commerce back end and no administration
surface for the rest of the approved ecosystem. The reconstruction is therefore an **information
architecture and capability-surfacing programme**, not a visual refresh. A visual refresh alone would
polish a product that still cannot manage Marketers, Principals, agreements or settlements.

**Scale of the work (estimate, not a commitment).** Seven workstreams (§15). The two that unblock
everything else are the **navigation/IA consolidation** (W1) and the **localization/direction
correction** (W2); both are small and independent of the larger capability screens.

---

## 2. Current application inventory

### 2.1 WordPress admin menu — as registered today

**[FACT]** Source: `src/RepresentativeAdmin.php::synergy_admin_page_menu()` (hooked at
`admin_menu`, priority 9998) and `src/AdminApp/AdminAppAssets.php::register_admin_page()` (priority
9999).

| # | Menu label (source string) | Slug | Callback | Capability | Surface |
|---|---|---|---|---|---|
| 1 | Synergy Commerce Partners | `synergy-systems` | `admin_represetative_dashboard_page()` → `templates/admin/dashboard-grid.php` | `manage_options` | PHP + Bootstrap |
| 2 | Representatives | `representatives` | `admin_represetative_list_page()` → `RepresentativeList` | `manage_options` | PHP list table |
| 3 | Representative verifications (+ count badge) | `representative-verifications` | `admin_represetative_verifications_list_page()` → `RepresentativeVerifyList` | `manage_options` | PHP list table |
| 4 | Representative withdraw | `representatives-withdraw` | `admin_represetative_withdraw_page()` (list, or edit view when `action=edit&wid=…`) | `manage_options` | PHP list table + form |
| 5 | Synergy Admin App | `sma-admin` | `render_app_page()` → `<div id="sma-admin-root" dir="rtl">` | `manage_options` | React (MUI) |

There is **no** `remove_menu_page` / `remove_submenu_page` call and no CSS/JS that hides a menu row.
**[FACT]**

A front-end admin-bar node "Synergy Admin" (`synergy_adminbar_child_menu_items()`) links to
`admin.php?page=synergy-systems`. **[FACT]**

An authenticated E2E run in the prior P09.5 remediation (2026-12-12) confirmed that these five rows
render in the live admin menu and that removed legacy slugs return the WordPress 403 screen. That run
was not repeated for this mission; the suite that pins the structure is
`cypress/e2e/00-admin-menu-navigation.spec.cy.js`. **[FACT]** (reported result).

### 2.2 React application — routes

**[FACT]** Source: `frontend-admin/src/app/router.jsx`, `frontend-admin/src/app/AppShell.jsx`.

| Hash route | Feature module | In sidebar | Purpose (from module docblock) |
|---|---|---|---|
| `#/` and `#/dashboard` | `features/Dashboard.jsx` | yes | KPI cards from `/stats/dashboard`, recent withdraws, representative strip |
| `#/representatives` | `features/Representatives.jsx` | yes | Representative list, financial metrics, sell toggle, docs approve |
| `#/representatives/:userId` | same, `detailMode` | no | Representative detail |
| `#/verifications` | `features/Verifications.jsx` | yes | Pending document queue, approve/reject |
| `#/withdraws` | `features/Withdraws.jsx` | yes | Withdraw list, status write (1..4) |
| `#/commissions/orders` | `features/CommissionOrders.jsx` | yes | Per-representative commission orders |
| `#/commissions/settings` | `features/CommissionSettings.jsx` | **hidden** | Commission settings (reached from the orders screen) |
| `#/products` | `features/ProductsPage.jsx` | yes | Product catalogue, price/stock/bot flag |
| `#/reports` | `features/Reports.jsx` | yes | Charts from dashboard aggregates + CSV export |
| `#/notifications` | `features/Notifications.jsx` | yes | Principal-scoped notification list + detail |
| `#/notifications/settings` | `features/NotificationSettings.jsx` | yes | Per-Principal notification configuration |
| `#/notifications/bulk` | `features/NotificationBulk.jsx` | yes | Bulk campaign preview/create/execute |
| `#/notifications/analytics` | `features/NotificationAnalytics.jsx` | yes | Analytics + CSV export + audit |
| `*` | `Navigate to /dashboard` | — | PD-06 catch-all |

**Not present anywhere in the admin app:** Principals, Marketers, Affiliates, agreements,
settlement, payments, adjustments, audit log, module configuration, general settings. **[FACT]**

### 2.3 Shared React components

**[FACT]** `frontend-admin/src/components/`: `Atom.jsx` (Money, JalaliDate, status chips, EmptyState,
ErrorState, TableSkeleton), `ConfirmDialog.jsx`, `DataTable.jsx`, `LanguageToggle.jsx`,
`PageHeader.jsx`, `PrincipalSwitcher.jsx`. Plus `app/AppShell.jsx` (shell), `app/theme.js`,
`app/PrincipalContext.jsx`, `app/store.js`.

### 2.4 REST surface

**[FACT]** Three namespaces are registered by this plugin. The four portal controllers live in
`sma-commercial/v1` as well.

| Namespace | Controller | Audience | Routes (count) |
|---|---|---|---|
| `sma-admin/v1` | `AdminRestApi` | `manage_options` | 8 (Principal and Notification controllers are registered from the same `rest_api_init`) |
| `sma-admin/v1` | `PrincipalAdminApi` | `manage_options` | 9 |
| `sma-admin/v1` | `NotificationAdminApi` | `manage_options` | 12 |
| `sma-commercial/v1` | `CommercialRestController` | mixed `require_admin` / `require_participant` | 48 |
| `sma-commercial/v1` | `PortalRestController`, `ClientPortalRestController`, `PortalNotificationController`, `VendorNotificationController` | portal identities | 12 |
| `synergy/v1` | `RepresentativeRestController`, `UpdateProductApi`, `UpdateProductByBotApi` | mixed / admin | 4 (2 representative read/toggle, 2 GET product mutations) |

**Admin REST routes that no admin screen calls** (verified by searching the frontend for each path):

- `POST /principals/grant`, `POST /principals/revoke`, `GET /principals/admins`,
  `POST /principals/revalidate`, `GET /principals/legacy-mappings`,
  `POST /principals/legacy-scan`. **[FACT]**
- `POST /modules/status` (enable/disable a commercial module). **[FACT]**
- `GET /commissions`, `POST /commissions/register`, `POST /commissions/refund/process`. **[FACT]**
- `POST|GET /financial/adjustments`. **[FACT]**
- The entire `/settlement/*` lifecycle: batches, calculate, reserve, finalize, cancel, retry, holds,
  eligibility, approve, reject, payment dispatch/retry/inquire/reconcile. **[FACT]**
- `GET|POST /marketers/hierarchy`. **[FACT]**
- `GET /representatives/agreements`, `POST /representatives/agreements`, and the same pair for
  affiliates and marketers; `POST /marketers/assignments`, `GET /marketers/assignments`,
  `POST /assignments/{id}/end`, `POST /assignments/{id}/resolve`,
  `POST /agreements/{category}/{id}/status`. **[FACT]**

### 2.5 Domain modules that exist in code

**[FACT]** `src/Commercial/`: `Representatives/`, `Affiliates/`, `Marketers/`, `Attribution/`,
`Settlement/`, `Shared/`. `src/Core/`: `Access/`, `Contracts/`, `Events/`, `Financial/`,
`Identity/`, `Logging/`, `Modules/`, `Notifications/`, `Plugin/`, `Principal/`.
`src/Portal/`: representative/marketer portal, client portal, Dokan adapter, Principal resolver.

### 2.6 Tests that already pin this surface

**[FACT]** `cypress/e2e/`: `00-admin-menu-navigation`, `01-admin-auth-access`,
`02-manager-flows`, `03-navigation-rtl-errors`, `04-representatives-detail`,
`05-verification-workflow`, `06-withdraws-list-status`, `08-products-search-param`,
`11-lazy-chunks-assets`, `12-withdraw-status-write`, `13-principal-switcher`,
`14-notifications-admin`, `15-vendor-notifications-dokan`, `16-dokan-absent-fallback`,
`17-portals-representative-client`, `18-notification-screens`, `zz-debug-dialog`.
Component specs live in `cypress/components/` (36 specs / 240 tests per the P09.5 report).

**Important:** these tests pin **behaviour**, not visual quality. `00-admin-menu-navigation` asserts
that the five retained slugs exist and that the removed slugs are refused. It does **not** assert that
the five are the right five. **[FACT]**

The same spec asserts that the app root has `dir="rtl"`, that `documentElement.lang` is `fa-IR`, and
that the shell contains Persian text (`پیشخوان`). Those assertions encode the current forced-Persian
state, so the localization workstream (W2) must replace them with locale-driven checks — not delete
them. **[FACT]**

### 2.7 Documentation that constrains this work

**[FACT]** `docs/decisions/DECISIONS.md` (P74-D*, P8-D1…P8-D10, P-01…P-08, P83-*, P84-*, P85-*,
BIZ-D001…BIZ-D027), `docs/domain/` (7 domain specifications), `docs/phases/phase-09/`,
`docs/reports/` (5 prior reports), `docs/testing/`.

---

## 3. Verified Product Owner observations

| # | Observation | Verdict | Evidence |
|---|---|---|---|
| 1 | Three old-system links and their pages remain: Representative listing, verification, withdrawals | **CONFIRMED — but the pages are live, not dead** | `src/RepresentativeAdmin.php::synergy_admin_page_menu()` registers `representatives`, `representative-verifications`, `representatives-withdraw`; each has a working list table and actions. The React app duplicates the listing and the withdraw list in full, and duplicates the verification workflow in part (approve/reject only). The P09.5 report classified all three as "Required" and retained them. **[FACT]** |
| 2 | `page=synergy-systems` exists and its purpose is unclear | **CONFIRMED — and its current content is wrong** | It renders `templates/admin/dashboard-grid.php`: seven cards (completed orders, on-hold, processing, total commission, total withdraw, withdrawable remain, final remain) computed with `get_current_user_id()`, i.e. **the signed-in administrator's own customer metrics**, not the ecosystem's. It also carries inline CSS that overrides `#wpcontent` margin and background. **[FACT]** |
| 3 | The administration experience primarily manages Representatives | **CONFIRMED** | 5 of 5 PHP pages and 6 of 14 React routes are Representative-scoped; the remaining routes are products, reports and notifications. **[FACT]** |
| 4 | Global Administrators cannot manage Marketers, Principals/managers and the rest of the ecosystem | **CONFIRMED** | No admin screen for Marketers, Affiliates, Principals (beyond the context switcher), agreements, settlement, payments, adjustments, audit or modules. The REST capability exists (§2.4). **[FACT]** |
| 5 | Pages are visually primitive and inconsistent | **CONFIRMED as a code-level finding; visual confirmation is the owner's** | Two design systems coexist: Bootstrap-RTL + jQuery + inline `<style>` on the PHP pages, MUI 7 on the React page. The landing page hard-codes `#wpcontent { margin: 0 140px 0 0; background:#212529 }`, which assumes RTL and dark. **[FACT]** for the coexistence; **[CONCLUSION]** for "primitive". |
| 6 | Switching the interface to English does not reliably translate the pages; Persian remains | **CONFIRMED, with a precise root cause** | `AdminAppAssets::runtime_config()` returns `'i18nLanguage' => 'fa'` unconditionally; `render_app_page()` emits `dir="rtl"`; `index.js` calls `createAppTheme('rtl', 'light')`; `LanguageToggle` is imported and re-exported but **never rendered**. Result: the React app is always Persian and always RTL, whatever the WordPress admin language. The PHP pages do follow WordPress (English source strings, `fa_IR` catalog shipped). So an English admin sees **English PHP pages and a Persian React app**. **[FACT]** |

**Additional confirmation of observation 6's "unreliable" wording.** If an operator sets
`localStorage.smaAdminLanguage = 'en'` by hand, `detectLanguage()` honours it and the *text* becomes
English while the *layout* stays RTL (theme, mount `dir`, drawer anchor and the Dashboard grid are all
hard-coded). That is the worst state: English copy in a right-to-left shell. **[FACT]** for the code
path; **[CONCLUSION]** for the resulting mixed rendering.

---

## 4. Additional discovered defects and gaps

These were found during the inventory. None is fixed by this mission.

### 4.1 Functional defects

| ID | Defect | Evidence | Impact |
|---|---|---|---|
| D-01 | **Broken link on the landing page.** The "Verifications" button points at `admin.php?page=representatives-verifications`; the registered slug is `representative-verifications`. | `templates/admin/dashboard-grid.php` vs `src/RepresentativeAdmin.php` | The button opens WordPress' "not allowed" screen. **[FACT]** |
| D-02 | **Landing page shows the administrator's own customer metrics.** All seven cards use `get_current_user_id()`. | `templates/admin/dashboard-grid.php` | A Global Administrator sees zeros or their own purchases, never the ecosystem totals. **[FACT]** |
| D-03 | **Verification queue filters only the current page.** `Verifications.jsx` fetches one page of representatives and filters by document status in the browser. | `frontend-admin/src/features/Verifications.jsx` (`query.data.items.filter(...)`) | A pending representative on page 2 is invisible; the menu badge (server count) and the screen disagree. **[FACT]** |
| D-04 | **Two verification screens of unequal depth.** The React screen does approve/reject through the same hardened admin-ajax action, but it has no document image preview, no bank/national-code detail block, no search, no "not submitted" filter, and no "Change Status"/"Orders" actions. The PHP screen has all of these. | `Verifications.jsx` vs `RepresentativeVerifyList`, `templates/admin/representatitve-verify-list.php` | Operators lose evidence and follow-up actions on the React screen; the two screens are not interchangeable. **[FACT]** |
| D-05 | **Two withdraw screens.** React `#/withdraws` writes status 1..4; PHP `representatives-withdraw` renders the only editable withdraw form (`action=edit&wid=…`). | `Withdraws.jsx`, `RepresentativeAdmin::admin_represetative_withdraw_page()` | Duplicate list, split workflow. **[FACT]** |
| D-06 | **Dead settings integration.** `RepresentativeAdmin` adds `synergy_settings_sections` / `synergy_settings_fields` filters for representative defaults (label, commission type, commission, permitted admin roles). **No code in this plugin consumes those filters.** | `src/RepresentativeAdmin.php:19-20`; no `apply_filters` for either hook in `src/` | Representative defaults have no screen; they can only be changed by writing the option. **[FACT]** |
| D-07 | **Option read on every admin request; written when empty.** `add_default_representative_permitted_admin_roles()` runs from the constructor, calls `get_option()` unconditionally and calls `update_option()` whenever the permitted-roles key is empty. | `src/RepresentativeAdmin.php` | A write attempt on every admin request and a real write whenever the key is cleared. **[FACT]** |
| D-08 | **Product mutations are `GET` requests.** `updateProduct` and `updateProductByBot` call `GET /wp-json/synergy/v1/updateproduct…` with query parameters. | `frontend-admin/src/api/rtk/smaAdminApi.js` | State-changing GETs; cache/prefetch/replay risk. Pre-existing Phase 1 contract, not introduced here. **[FACT]** |
| D-09 | **Principal administration is half-surfaced.** The switcher lists, validates and claims. Grant, revoke, list administrators, revalidate and legacy mapping exist only as endpoints. | `PrincipalAdminApi.php` vs `smaAdminApi.js` | A Global Administrator cannot delegate Principal administration from the UI, although P-04/P-08 require explicit, audited grants. **[FACT]** |
| D-10 | **Commercial modules have no switch.** `POST /modules/status` exists; nothing calls it, and its allow-list covers `representatives`, `affiliates`, `marketers` and `attribution` only — `settlements` is not togglable through it. | `CommercialRestController::routeTable()`, `update_module_status()` | Enabling Marketers, Affiliates or Settlement requires a direct API call or option edit. **[FACT]** |
| D-11 | **Settlement lifecycle has no screen at all.** 17 administrator routes plus one public provider callback, zero UI. | §2.4 | The financial back end is unreachable for an operator. **[FACT]** |
| D-12 | **No audit/activity screen for administration actions.** Notification audit exists; role/agreement/settlement audit does not. | `NotificationAdminApi` only | No operational traceability surface. **[FACT]** |

### 4.2 Localization and direction defects

| ID | Defect | Evidence |
|---|---|---|
| L-01 | Server forces `i18nLanguage => 'fa'` regardless of `get_user_locale()`. | `AdminAppAssets::runtime_config()` |
| L-02 | Mount node hard-codes `dir="rtl"`. | `AdminAppAssets::render_app_page()` |
| L-03 | Theme is created with `'rtl'` unconditionally. | `frontend-admin/src/index.js` |
| L-04 | Drawer `anchor="right"` unconditionally. | `AppShell.jsx` |
| L-05 | Dashboard grid hard-codes `dir="rtl"`. | `Dashboard.jsx` |
| L-06 | `LanguageToggle` exists but is never rendered (only re-exported). | `index.js` lines 29 and 72 |
| L-07 | `DataTable` derives direction from `i18n.dir()`, so a forced-English text state flips tables while the shell stays RTL. | `DataTable.jsx` |
| L-08 | Persian province names are hard-coded data in `src/functions.php` (a data list, not UI copy) — acceptable, but it must not be treated as a translation source. | `src/functions.php` |
| L-09 | PHP catalog ships `fa_IR` only (`synergy-ma-trans-fa_IR.po/.mo`). English works because source strings are English; any future non-English locale needs its own catalog. | `languages/` |
| L-10 | Numbers and dates are formatted for Persian regardless of locale. `formatNumber()` defaults `persianDigits` to `true`, and `formatJalaliDate()` hard-codes the `fa-IR` Persian calendar and Persian time digits. | `frontend-admin/src/utils/format.js` |

**Positive finding.** `frontend-admin/src/i18n/en.json` and `fa.json` have **268 keys each, with zero
missing keys on either side** (verified by flattening both files and diffing). The translation work is
done; only the wiring is wrong. **[FACT]**

### 4.3 Structural / architectural gaps

| ID | Gap | Evidence |
|---|---|---|
| S-01 | Two shells: WordPress menu + PHP pages, and a React SPA with its own sidebar, breadcrumbs and header. The React sidebar also lists the three PHP screens as "legacy links". | `AppShell.jsx` (`legacyLinks`), `AdminAppAssets::legacy_links()` |
| S-02 | No single navigation model. The React sidebar has 11 visible entries; the WordPress menu has 5; the two overlap on 3 concepts. | §2.1, §2.2 |
| S-03 | No shared design tokens between the two surfaces (Bootstrap variables vs MUI theme). | `assets/css/representative-admin.css`, `app/theme.js` |
| S-04 | No route-level authorization. Every React route is reachable by anyone who can open `page=sma-admin`; the server is the only gate. That is correct for security, but the UI shows actions the user may not be allowed to complete. | `router.jsx`, `AdminRestApi::require_admin` |
| S-05 | No empty/loading/error standard across PHP pages (list tables use WordPress defaults; React uses `Atom.jsx` states). | both surfaces |

---

## 5. Current versus missing capability matrix

Legend: **UI** = administration screen exists; **API** = server capability exists; **Domain** = service
layer exists; **Gap** = what is missing.

| Capability | Domain | API | UI | Gap |
|---|---|---|---|---|
| Representatives — list, detail, financial metrics | yes | yes | yes (React + PHP) | Duplicate surfaces; no create/edit of the Representative profile |
| Representative verification | yes | yes (admin-ajax) | yes (PHP full, React partial) | React screen has no document preview, search, "not submitted" filter, status change or orders action; queue filters one page |
| Withdrawals — list, status | yes | yes | yes (React + PHP) | Edit form only in PHP; duplicate lists |
| Commission orders per representative | yes | yes | yes | No cross-representative commission ledger view |
| Commission settings | yes | yes | yes (hidden route) | Not discoverable; no navigation entry |
| Products — price, sale, stock, bot flag | yes | yes (GET mutations) | yes | No create/edit; GET writes |
| Reports | aggregates only | yes | yes | Only representative/withdraw aggregates; no commission/settlement reporting |
| Notifications — list, config, bulk, analytics, audit | yes | yes | yes | Complete for the Principal scope |
| **Principals — list, detail** | yes | yes (`GET /principals`) | switcher only | No management screen |
| **Principal administrators — grant, revoke, list** | yes | yes | **no** | Entire screen missing |
| **Principal legacy mapping / revalidation** | yes | yes | **no** | Entire screen missing |
| **Marketers — list, detail, enrollment, network** | yes | partial (`/marketers/*` are participant-scoped) | **no** | No admin read model, no screen |
| **Marketer assignments and parent change** | yes | yes (participant) | **no** | No admin screen |
| **Affiliates — list, enrollment** | yes | partial | **no** | No admin screen |
| **Agreements — list, detail, status transitions** | yes | yes | **no** | Entire screen missing |
| **Commission obligations — list, register, refund** | yes | yes | **no** | Entire screen missing |
| **Financial adjustments** | yes | yes | **no** | Entire screen missing |
| **Settlement batches — full lifecycle** | yes | yes | **no** | Entire screen missing |
| **Payments — dispatch, retry, inquire, reconcile** | yes | yes | **no** | Entire screen missing |
| **Settlement holds / eligibility** | yes | yes | **no** | Entire screen missing |
| **Commercial module enable/disable** | yes | yes (4 of 5 keys; not settlement) | **no** | Entire screen missing; settlement state needs an option edit |
| **Representative default settings** | option only | no | **no** | Filters target a framework that does not exist |
| **Administration audit / activity** | partial (notification audit) | partial | **no** | No general audit screen |
| **System health / diagnostics** | no | no | **no** | Genuinely missing capability, not a UI task |

**Reading of the matrix.** 11 of 24 rows have a server capability and no screen. That is the core of
the Product Owner's finding 4, and it is a **UI-surfacing programme**, not a back-end programme —
except for the rows marked "partial" or "no", which need design (and in some cases new read models)
before code.

**Dokan dependency by area.** Dokan is optional. The admin application never calls Dokan directly:
`src/Portal/DokanProviderAdapter.php` implements `ProviderAdapterInterface`, and
`src/Portal/PrincipalResolver.php` resolves a Principal from provider state. Only Principal identity
and provider state therefore depend on Dokan; Representatives, withdrawals, commissions, agreements,
settlement and notifications operate on WordPress/WooCommerce data.
`cypress/e2e/16-dokan-absent-fallback.spec.cy.js` pins the absent-provider path. **[FACT]** for the
files and the spec; **[CONCLUSION]** for the per-area impact.

---

## 6. Target Global Administrator information architecture

### 6.1 Principles

1. **One product, one shell.** One navigation model. The WordPress menu becomes a thin entry point;
   the React app owns the administration experience. **[RECOMMENDATION]**
2. **Principal context is always visible.** The switcher stays in the header and every
   Principal-scoped screen states its scope in the page header. **[RECOMMENDATION]**
3. **Group by the operator's job, not by the database.** "Who is in my network", "what did they earn",
   "what must I approve", "what is the system doing". **[RECOMMENDATION]**
4. **No screen without a workflow.** A screen that can only list is not a management screen.
   **[RECOMMENDATION]**
5. **Capability, not role, decides what is shown.** The UI hides what the server will refuse, and the
   server remains the only authority. **[RECOMMENDATION]**
6. **Legacy is retired by parity, not by deletion.** P8-D5 requires demonstrated parity and separate
   owner approval before a legacy page is removed. **[FACT]**

### 6.2 Proposed navigation groups

| Group | Entries | Rationale |
|---|---|---|
| **Overview** | Dashboard | Ecosystem state for the selected Principal |
| **Network** | Principals · Representatives · Marketers · Affiliates | The people and businesses of the ecosystem |
| **Commerce** | Agreements · Commissions · Settlement · Withdrawals · Products | The money and the catalogue |
| **Operations** | Verifications · Notifications · Reports | Daily queues and reporting |
| **Governance** | Audit · Settings · Modules | Configuration, traceability, feature switches |
| **Help** | User guide (optional) | Existing guide pattern from the sibling product; **[OPEN]** whether it is in scope |

**Deliberately not proposed:** a separate "Managers" group (managers are administrators of a
Principal, handled inside the Principal screen), a separate "Vendors" group (Vendors are Principals in
multivendor mode, P8-D7), and any multi-Principal aggregate view (P8-D10 forbids multi-Principal UX in
the MVP). **[FACT]** for the constraints; **[RECOMMENDATION]** for the grouping.

### 6.3 What happens to `page=synergy-systems`

**Recommendation: keep the slug, replace the content, and make it the single entry point.**

- Keep `synergy-systems` as the top-level menu slug (technical identity must not change without
  separate authorization). **[FACT]** for the constraint.
- Replace `templates/admin/dashboard-grid.php` with a redirect-free landing that either (a) mounts the
  React app's Dashboard route, or (b) presents a short "Open Synergy Commerce Partners" panel with the
  four real ecosystem totals. Option (a) removes a whole surface and one design system.
  **[RECOMMENDATION]**
- The current seven cards must not be carried over: they report the administrator's own customer
  metrics (D-02). **[FACT]**

**Why not delete it:** a top-level menu with no page of its own is not possible in WordPress; the
parent slug must resolve. **[FACT]**

---

## 7. Proposed navigation and page map

### 7.1 WordPress admin menu (target)

| Row | Slug | Target |
|---|---|---|
| Synergy Commerce Partners | `synergy-systems` | React app, Dashboard route (replaces the PHP landing) |
| Synergy Admin App | `sma-admin` | React app, Dashboard route — **duplicate of the row above**; **[OPEN]** whether to keep both or retire one |
| Representatives | `representatives` | Retained until React parity is accepted (P8-D5) |
| Representative verifications | `representative-verifications` | Retained until the React screen completes the workflow |
| Representative withdraw | `representatives-withdraw` | Retained until the edit form exists in React |

**Target end state (after parity):** two rows — the product entry and the app. The three legacy rows
are removed only with explicit owner approval. **[RECOMMENDATION]**

### 7.2 React route map (target)

| Route | Screen | Status |
|---|---|---|
| `#/dashboard` | Ecosystem dashboard for the selected Principal | exists, needs re-scoping |
| `#/principals` | Principal list | **new** |
| `#/principals/:key` | Principal detail: identity, mode, provider state, administrators, legacy mapping | **new** |
| `#/representatives` | Representative list | exists |
| `#/representatives/:userId` | Representative detail: profile, verification, agreements, commissions, lifecycle | exists, needs extension |
| `#/marketers` | Marketer list | **new** |
| `#/marketers/:userId` | Marketer detail: parent representative, level, assignments, agreements | **new** |
| `#/affiliates` | Affiliate list | **new** |
| `#/agreements` | Agreement list across categories | **new** |
| `#/agreements/:category/:id` | Agreement detail + status transitions | **new** |
| `#/commissions/orders` | Commission orders | exists |
| `#/commissions/obligations` | Commission obligations, register, refund | **new** |
| `#/commissions/settings` | Commission settings | exists (hidden) |
| `#/settlement` | Settlement batch list | **new** |
| `#/settlement/:id` | Batch detail: calculate, reserve, finalize, approve, reject, pay, reconcile | **new** |
| `#/adjustments` | Financial adjustments (`/financial/adjustments`) | **new** |
| `#/withdraws` | Withdraw list + edit | exists, needs edit |
| `#/products` | Product catalogue | exists |
| `#/verifications` | Verification queue (server-filtered) | exists, needs fix |
| `#/notifications` (+ settings, bulk, analytics) | Notifications | exists |
| `#/reports` | Reports | exists, needs extension |
| `#/audit` | Administration audit | **new** |
| `#/settings` | General settings | **new** |
| `#/modules` | Commercial module switches | **new** |

---

## 8. Detailed page and workflow specifications

Each specification states purpose, data source, actions, states and authorization. "Data source" names
only endpoints that exist today; where a read model is missing it is stated.

### 8.1 Dashboard (`#/dashboard`)

- **Purpose:** answer "what is the state of my Principal's business right now".
- **Data:** `GET /stats/dashboard` (exists), `GET /withdraws?per_page=5` (exists),
  `GET /representatives?per_page=12` (exists). **[FACT]**
- **Content:** KPI row (representatives, pending verifications, commission total, withdrawable
  remain), a pending-work strip (verifications, withdraw requests, settlement batches awaiting
  approval), a recent-activity list.
- **Missing data:** settlement and agreement counts have no aggregate endpoint. **[FACT]** Either add
  aggregates or omit the cards — do not compute them client-side from paginated lists.
  **[RECOMMENDATION]**
- **States:** loading skeleton, partial-failure banner (some sources failed), full error with retry,
  empty (no representatives yet), no-Principal-selected.
- **Authorization:** `manage_options`; all data Principal-scoped.

### 8.2 Principals (`#/principals`, `#/principals/:key`)

- **Purpose:** see which Principals exist, their mode, provider state, and who administers them.
- **Data:** `GET /principals` returns **only** the Principals the signed-in administrator is
  associated with. **[FACT]** There is no "all Principals" endpoint, by design (P-04/P-05).
- **List columns:** label, wire key, mode (single/multivendor), provider state, administrator count,
  active/inactive.
- **Detail actions:** grant administration (`POST /principals/grant`), revoke
  (`POST /principals/revoke`), list administrators (`GET /principals/admins`), revalidate
  (`POST /principals/revalidate`), view legacy mapping (`GET /principals/legacy-mappings`), run legacy
  scan (`POST /principals/legacy-scan`). All exist. **[FACT]**
- **Workflow rules:** grant/revoke require a reason (the endpoint accepts one); both are audited
  server-side; a revoke must warn that ownership and history are unaffected (P8-D9). **[FACT]**
- **States:** no association (explain that access is granted by an existing administrator), claimable
  Principal (explicit claim button, P-08), provider unavailable, error.
- **Authorization:** `manage_options` is a transport gate only; the server re-checks the association on
  every call. The UI must not cache an association as authority. **[FACT]**

### 8.3 Representatives (`#/representatives`, `#/representatives/:userId`)

- **Purpose:** manage the commercial relationship with each Representative.
- **Data:** `GET /representatives`, `GET /representatives/{id}`. **[FACT]**
- **List:** id, display name, login, selling state, verification chips, commission total, remain,
  actions (open detail, toggle selling, approve documents).
- **Detail:** profile, verification badges, financial card, commission orders link, agreements (needs
  `GET /representatives/agreements` — exists but is participant-scoped, so an admin read model is
  required). **[FACT]** for the endpoint; **[OPEN]** whether an admin-scoped variant is authorized.
- **States:** loading, empty, error+retry, permission denied, action-in-progress (buttons disabled,
  no double submit).
- **Authorization:** `manage_options`; actions go through the Phase 1 admin-ajax gates with the
  `synergy_rep_admin_nonce_action` nonce. **[FACT]**

### 8.4 Marketers (`#/marketers`, `#/marketers/:userId`) — **new**

- **Purpose:** manage Marketers, who are children of a Representative (BIZ-D002/BIZ-D003).
- **Data:** today only `/marketers/me`, `/marketers/network`, `/marketers/parent`,
  `/marketers/agreements`, `/marketers/assignments`, all `require_participant`. **[FACT]** An
  administrator read model does not exist. This is a **backend gap disguised as a UI task** and must
  be authorized as such.
- **Detail content:** parent Representative, level (Basic/Silver/Gold/Elite, BIZ-D015), access mode,
  assignments, agreements, transfer state (BIZ-D006: three-party approval, no administrator approval).
- **Actions:** view only in the first release; transfer and level changes are separate owner decisions
  (BIZ-D006…BIZ-D015). **[RECOMMENDATION]**

### 8.5 Affiliates (`#/affiliates`) — **new**

- **Purpose:** list affiliates and their agreements.
- **Data:** `/affiliates/agreements` (participant-scoped), `/affiliates/me`. **[FACT]** Same backend
  gap as Marketers.

### 8.6 Agreements (`#/agreements`, `#/agreements/:category/:id`) — **new**

- **Purpose:** see and transition every agreement (representative, affiliate, marketer).
- **Data:** `GET /representatives/agreements`, `GET /affiliates/agreements`,
  `GET /marketers/agreements`, `GET /agreements/{category}/{id}`,
  `POST /agreements/{category}/{id}/status`. **[FACT]**
- **Status vocabulary:** `active`, `suspended`, `expired`, `terminated` (server enum). **[FACT]**
- **Workflow:** every transition needs a confirmation that states the consequence; history must not be
  rewritten (BIZ-D019). **[FACT]**
- **States:** empty per category, invalid category, transition refused, error.

### 8.7 Commissions (`#/commissions/orders`, `#/commissions/obligations`) — one exists, one new

- **Orders (exists):** per-representative order list with commission amounts.
- **Obligations (new):** `GET /commissions`, `POST /commissions/register`,
  `POST /commissions/refund/process`. **[FACT]**
- **Workflow:** registering an obligation and processing a refund are financial writes; both need a
  confirmation dialog that names the order, the amount and the beneficiary. **[RECOMMENDATION]**

### 8.8 Settlement (`#/settlement`, `#/settlement/:id`) and adjustments (`#/adjustments`) — **new**

- **Purpose:** run the settlement lifecycle.
- **Data:** the full `/settlement/*` route set (§2.4). **[FACT]**
- **Batch detail must expose, in order:** create → calculate → reserve → finalize → approve → dispatch
  payment → inquire/retry → reconcile, plus cancel, reject, holds and eligibility. Each step is a
  separate confirmed action with its own result state.
- **Hard constraints:** `paid` and `cancelled` are terminal (P74-D2); payment retries are bounded
  (`MAX_PAYMENT_ATTEMPTS = 3`, P74-D1); the representative funding gate and lease rules apply
  (P74-D3/P74-D4). The UI must not offer an action the server will refuse. **[FACT]**
- **Risk:** this is the highest-risk screen in the programme. It must be built last and with the
  owner's explicit authorization. **[RECOMMENDATION]**

### 8.9 Withdrawals (`#/withdraws`) — exists, needs the edit view

- **Data:** `GET /withdraws`, `POST /withdraws/{id}/status`. **[FACT]**
- **Missing:** the edit form that exists only in PHP (`action=edit&wid=…`). Until it is ported, the
  React screen must link to the PHP edit view rather than pretend the workflow is complete.
  **[RECOMMENDATION]**

### 8.10 Verifications (`#/verifications`) — exists, needs a server filter and parity

- **Data:** `GET /representatives` (no status filter parameter exists). **[FACT]**
- **What exists:** approve/reject for personal and address documents through the hardened admin-ajax
  action, with a confirmation dialog. The action sends no reason text; the PHP screen does not send
  one either. **[FACT]**
- **Required change:** a server-side filter (or a dedicated queue endpoint) so the screen and the menu
  badge agree. Client-side filtering of one page is a defect (D-03). **[RECOMMENDATION]**
- **Parity gaps against the PHP screen:** no document image preview, no bank/national-code and
  address detail block, no search, no "not submitted" filter, no "Change Status" and no "Orders"
  action. These are the items the §9 parity checklist must close before the PHP screen retires.
  **[FACT]** for the gaps.

### 8.11 Notifications (4 routes) — exists

- **Data:** 12 routes, all Principal-scoped and re-authorized server-side. **[FACT]**
- **Gap:** none functional. The four screens are the most complete part of the app and should be the
  reference pattern for the new screens (Principal guard, empty state, error state, export).

### 8.12 Audit (`#/audit`) — **new**

- **Purpose:** trace administration actions (grants, revokes, agreement transitions, settlement
  actions, module toggles).
- **Data:** notification audit exists (`GET /notifications/audit`). A general administration audit
  read model does **not** exist. **[FACT]** This is a backend gap.

### 8.13 Settings and Modules (`#/settings`, `#/modules`) — **new**

- **Modules:** `GET /modules`, `POST /modules/status` (the write allow-list covers representatives,
  affiliates, marketers and attribution; settlement is not included). **[FACT]**
- **Settings:** representative defaults currently have no storage contract beyond the option and the
  dead filters (D-06). A settings screen requires a decision on where those settings live.
  **[OPEN]**

### 8.14 Cross-screen requirements

| Requirement | Rule |
|---|---|
| Search | Server-side, debounced, preserved in the URL hash where the route supports it |
| Filtering | Server-side for any list that can exceed one page |
| Sorting | Whitelisted columns only (the REST layer already enforces enums) |
| Pagination | Server-side, page size 10/25/50, total count shown |
| Empty state | Explains why it is empty and what to do next |
| Loading | Skeleton, never a blank page |
| Error | Message + retry, never a silent zero |
| Permission denied | Explicit message, no partial data |
| Destructive action | Confirmation naming the object and the consequence |
| Success | Snackbar + list refresh |
| Principal scope | Stated in the page header on every scoped screen |

---

## 9. Legacy page and menu disposition matrix

| Item | Current role | Disposition | Condition |
|---|---|---|---|
| `synergy-systems` (landing) | PHP dashboard with the administrator's own metrics and one broken link | **Replace** with the React Dashboard | Immediate; no parity needed because the current content is wrong (D-01, D-02) |
| `representatives` (PHP list) | Working list table with actions | **Retire after parity** | React list must reach action parity (selling toggle, docs approve, financial columns) and the owner must approve (P8-D5) |
| `representative-verifications` (PHP) | The deeper verification workflow (evidence preview, detail blocks, search, all status filters, status change, orders link) | **Retire after parity** | React screen must add the missing parity items in §8.10 and a server-side queue |
| `representatives-withdraw` (PHP) | List + the only editable withdraw form | **Retire after parity** | React must own the edit form |
| `sma-admin` (React) | The administration app | **Keep** | Becomes the primary surface |
| React sidebar "legacy links" (3) | Links from the app to the PHP screens | **Remove when the PHP rows are retired** | Must not outlive the pages |
| Front-end admin-bar "Synergy Admin" node | Entry point from the front end | **Keep**, repoint to the app | Points at `synergy-systems`, which will host the app |
| `templates/admin/dashboard-grid.php` | Landing template | **Replace**, then delete in a separately authorized cleanup | After the new landing is accepted |
| Unregistered legacy templates (`test.php`, `dashboard.php`, `product_settings.php`, `user_product_settings*.php`, `representative-data.php`, `withdraw-new.php`) | Not reachable | **Leave on disk** | Deleting files is not required to resolve the finding and carries avoidable risk (P09.5 §6) |
| `synergy_settings_sections` / `synergy_settings_fields` filters | Dead integration | **Decide ownership** | Either a settings framework is authorized, or the filters are removed and the settings get a real screen |
| `GET /wp-json/synergy/v1/updateproduct` and `/updateproductbybot` | Product writes | **Keep for now, flag** | Changing the verb is a contract change and needs its own authorization (D-08) |

**No capability is proposed for deletion.** Every retained page keeps its workflow until the
replacement is proven. **[RECOMMENDATION]**

---

## 10. Professional MUI-based design system specification

The project requirement to use **MUI** for the WordPress React administration interface is binding.
The existing theme (`frontend-admin/src/app/theme.js`) is the starting point, not a replacement target.
**[FACT]** for the requirement and the file.

### 10.1 Design principles

1. **Calm, dense, operational.** This is a control surface for money and people, not a marketing page.
2. **One accent, one warning, one danger.** Teal for primary/verified, amber for attention, red for
   destructive. No decorative colour.
3. **Numbers are right-aligned and tabular.** Money and counts must align in columns.
4. **Every screen answers three questions:** where am I, what is the scope, what can I do here.
5. **Direction is a property of the locale, never of a component.**

### 10.2 Tokens

| Token | Current value (`theme.js`) | Use |
|---|---|---|
| `primary.main` | `#25867c` (`BRAND[600]`) | Primary actions, selected navigation |
| `warning.main` | `#ffb300` (`amber[600]`) | Pending, needs review |
| `error.main` | `#e53935` (`red[600]`) | Destructive, refused |
| `background.default` | `#f8fafc` (`NEUTRAL[50]`) | Page |
| `background.paper` | `#ffffff` | Cards, tables |
| `text.primary` | `#334155` (`NEUTRAL[700]`) | Copy |
| `shape.borderRadius` | `10` | Cards, inputs, buttons |
| Spacing | 8 px base | All layout |
| Typography | Vazirmatn (bundled via `@fontsource/vazirmatn`), weights 400/500/600/700 | Both locales |

**[FACT]** for the values (they are in `theme.js` and the font is bundled). **[RECOMMENDATION]:** keep
these tokens as the single source and do not create a second design-token set. Before using
`warning.main` or `error.main` as text colour, audit their contrast on white; they currently appear on
outlined chips and icons, where contrast is less critical.

### 10.3 Application shell

```
┌──────────────────────────────────────────────────────────────────────┐
│ AppBar: [menu]  Breadcrumb / page title        [PrincipalSwitcher]   │
├──────────────┬───────────────────────────────────────────────────────┤
│ Sidebar      │ PageHeader: title · subtitle · scope chip · actions   │
│ (grouped)    │ ─────────────────────────────────────────────────────  │
│              │ KPI row / filters / table / detail panels             │
│              │                                                       │
└──────────────┴───────────────────────────────────────────────────────┘
```

- Sidebar: 268 px, grouped with section labels, collapsible to icons below 960 px, temporary drawer on
  narrow screens. Anchor follows the locale direction.
- AppBar: sticky, 64 px, breadcrumb left/start, Principal switcher right/end.
- Content: max width 1440 px, 24 px gutters, 16 px card gap.

### 10.4 Component standards

| Component | Standard |
|---|---|
| **PageHeader** | Title (h1), one-line purpose, scope chip (`Principal: …`), primary action on the end side, secondary actions in an overflow menu |
| **Card / KPI** | Icon tile, label, value (tabular numerals), one-line context, optional link. Fixed min height so a row never jumps |
| **DataTable** | Sticky header, zebra-free, row hover, 48 px rows, column min widths, horizontal scroll inside the table only, server pagination footer with total, empty row that explains the emptiness |
| **Filters** | A single toolbar row: search, one primary filter, "more filters" popover, reset. Applied filters shown as removable chips |
| **Forms** | One column, 560 px max, labels above fields, inline validation on blur, error text under the field, primary action at the end, cancel beside it |
| **Status chips** | One vocabulary per domain, colour-coded, text always present (never colour alone) |
| **Confirm dialog** | Names the object, states the consequence, destructive button uses the danger colour, focus starts on Cancel |
| **Notifications** | Snackbar bottom-start (RTL) / bottom-end (LTR), success green, warning amber, error red, never more than 3 |
| **Detail view** | Two columns on wide screens (main + side summary), stacked on narrow, section anchors |
| **Empty state** | Icon, one sentence of cause, one action |
| **Error state** | What failed, what to do, retry button, no stack trace |
| **Skeletons** | Table skeleton for lists, card skeleton for KPIs, never a spinner-only page |

### 10.5 Accessibility

- Every interactive element reachable by keyboard; visible focus ring (2 px, primary).
- Tables: `<caption>` or `aria-label`; sortable headers announce sort state.
- Dialogs: focus trap, Escape closes, focus returns to the trigger.
- Colour contrast ≥ 4.5:1 for text; status is never conveyed by colour alone.
- Direction: `dir` on the app root, `lang` matching the locale; no component sets its own `dir`.
- Live regions for snackbars and for async list updates.

### 10.6 Low-fidelity layouts

#### Dashboard (selected Principal)

```
PageHeader: Dashboard · Principal: Store A · [Refresh]
──────────────────────────────────────────────────────────────
KPI row (4): Representatives · Pending verifications · Commission total · Withdraws pending
Pending work strip: verifications · withdraw requests · settlement batches awaiting approval
Recent activity | Withdraw trend chart | Top representatives (table)
```

#### Representatives list

```
PageHeader: Representatives · Principal: Store A · [Export]
Toolbar: [Search] [Verification ▾] [Selling ▾] [Reset]
Table: ID · Name · Login · Selling · Verification · Commission · Remain · ⋯
Row actions: Open detail · Toggle selling · Approve documents
Footer: rows 1–20 of N · [10 | 20 | 50]
```

#### Settlement batch detail (highest-risk screen)

```
PageHeader: Batch #128 · Principal: Store A · [Approve] [⋯]
──────────────────────────────────────────────────────────────
Summary card        │ Status: ready_for_approval
Amount / currency   │ 12,400,000 IRR
Beneficiaries       │ 7
Created / by        │ 2026-12-10 · admin
──────────────────────────────────────────────────────────────
Lifecycle stepper:  created → calculated → reserved → finalized → approved → paid → reconciled
Each step: state chip · timestamp · actor · [action] (disabled when not permitted)
──────────────────────────────────────────────────────────────
Members table: beneficiary · type · amount · hold · eligibility
Side panel: holds, payment attempts (n/3), provider reference, audit trail
```

Every element maps to an existing endpoint or field. Nothing decorative. **[FACT]** for the endpoints;
**[RECOMMENDATION]** for the layout.

---

## 11. Persian/English localization remediation strategy

### 11.1 Root cause (single sentence)

The React application's language and direction are **hard-coded to Persian/RTL in five places**
(runtime config, mount `dir`, theme, drawer anchor, Dashboard grid), and
the control that would change them is **never mounted**; therefore the WordPress admin language cannot
reach the app. **[FACT]**

### 11.2 Target model

**WordPress owns the language. The app follows it. No plugin-side preference.**

This is the model WordPress itself uses: the admin language is a per-user setting
(`get_user_locale()`), and WordPress already exposes the direction (`is_rtl()`). The bundle should
receive both values and resolve language and direction from them, with no in-app switch.
**[RECOMMENDATION]**

Why not keep a switch: a switch creates a second source of truth that can disagree with the admin
chrome, the WordPress menu side, and the PHP screens — which is exactly the mixed state observed today
(L-01…L-07).

### 11.3 Required changes (specification, not implementation)

| # | Change | Replaces |
|---|---|---|
| 1 | `runtime_config()` publishes `locale` (`get_user_locale()`) and `isRtl` (`is_rtl()`) instead of `i18nLanguage => 'fa'` | L-01 |
| 2 | `render_app_page()` emits `dir` and `lang` from the same values | L-02 |
| 3 | `index.js` creates the theme with the resolved direction | L-03 |
| 4 | `AppShell` derives the drawer anchor from the resolved direction | L-04 |
| 5 | `Dashboard.jsx` removes `dir="rtl"` | L-05 |
| 6 | Delete `LanguageToggle` and the `localStorage.smaAdminLanguage` override in `detectLanguage()`; there is no in-app switch | L-06 |
| 7 | `DataTable` keeps using `i18n.dir()` — it becomes correct once the language is correct | L-07 |
| 8 | PHP: keep `synergy-ma-trans`; regenerate the POT against `src/`; ship `en_US` only if a non-English source string is ever introduced | L-09 |
| 9 | Format numbers and dates from the resolved locale (Persian digits + Jalali for `fa_IR`; Latin digits and the calendar chosen in OD-7 for `en_US`) | L-10, OD-7 |

### 11.4 Text sources to audit (complete list)

| Layer | Source | Current state |
|---|---|---|
| PHP page labels | `__()` / `esc_html__()` with `synergy-ma-trans` | English source, `fa_IR` catalog shipped **[FACT]** |
| PHP menu labels | same | same **[FACT]** |
| PHP inline CSS | `dashboard-grid.php` `<style>` | no text, but direction-assuming **[FACT]** |
| React UI copy | `i18n/en.json`, `fa.json` | 268/268 parity **[FACT]** |
| React validation messages | `i18n` keys + server messages | server messages are English literals in `WP_Error` **[FACT]** |
| REST error messages | `AdminRestApi`, `PrincipalAdminApi`, `CommercialRestController` | English literals, not translated **[FACT]** |
| Dynamic data labels | status vocabularies, categories | mapped through i18n keys in React; PHP uses raw values in some places **[CONCLUSION]** |
| Dates | `JalaliDate` component, `date-fns-jalali` | Jalali in both locales — **[OPEN]** whether English should show Gregorian |
| Numbers | `formatNumber`, `FA_DIGITS` | Persian digits always (`persianDigits = true` default); no locale branch **[FACT]** |
| Currency | `get_woocommerce_currency_symbol()` | server-injected **[FACT]** |

**Gap to decide:** REST error strings are English only. Either the UI maps error codes to translated
messages (preferred) or the server returns translatable strings. **[OPEN]**

### 11.5 Verification matrix (both languages, both directions)

| Surface | fa_IR / RTL | en_US / LTR | Method |
|---|---|---|---|
| WordPress menu labels | Persian | English | Read the rendered menu |
| PHP list tables | Persian | English | Read the rendered table |
| React sidebar + header | Persian, sidebar right | English, sidebar left | DOM assertion on `dir` and drawer side |
| React page copy | all 268 keys resolve | all 268 keys resolve | Key-parity test + rendered text |
| Tables | scroll from the right | scroll from the left | `scrollLeft` behaviour |
| Dialogs | buttons mirrored | buttons in order | DOM order + geometry |
| Snackbars | bottom-start | bottom-end | Geometry |
| Dates / numbers / currency | Jalali, Persian digits, symbol | per decision | Rendered value |
| Error messages | translated | translated | Forced error response |

**Test rule:** assert structure and `data-testid`, never a translated string, so the suite survives a
copy change. **[RECOMMENDATION]**

---

## 12. RTL/LTR verification matrix (acceptance form)

| # | Check | RTL expectation | LTR expectation |
|---|---|---|---|
| R1 | App root `dir` | `rtl` | `ltr` |
| R2 | App root `lang` | `fa-IR` | `en-US` |
| R3 | Sidebar side | right | left |
| R4 | AppBar breadcrumb side | right | left |
| R5 | Principal switcher side | left | right |
| R6 | Table column order | first column at the right | first column at the left |
| R7 | Table horizontal scroll origin | right edge | left edge |
| R8 | Dialog action order | primary at the left | primary at the right |
| R9 | Snackbar anchor | bottom-left | bottom-right |
| R10 | Icons with direction (arrows, chevrons) | mirrored | not mirrored |
| R11 | Numbers and money | tabular, aligned to the column edge | same |
| R12 | No horizontal page overflow at 360/768/1280/1440 | pass | pass |
| R13 | Keyboard order follows visual order | pass | pass |
| R14 | No hard-coded `dir` inside a component | pass | pass |

**Current state:** R1–R5 fail in LTR because the direction is hard-coded; R14 fails (L-02, L-05).
**[FACT]**

---

## 13. Authorization and Principal-scoping considerations

### 13.1 Verified current behaviour

- Every admin REST route requires `manage_options` through `AccessManager::requireCapability()`.
  `manage_options` is explicitly a **transport gate**, not an authorization decision. **[FACT]**
- `GET /principals` returns only the Principals the caller is associated with; there is no global list.
  **[FACT]**
- The selected Principal is sent as a hint and **revalidated server-side on every protected call**;
  a stale, forged or revoked key is refused. **[FACT]**
- Notification routes re-resolve the Principal and check the association on every request. **[FACT]**
- `claim` bootstraps the first association, is administrator-only, is refused once an association
  exists, and is audited (P-08). **[FACT]**

### 13.2 Rules the reconstruction must preserve

| Rule | Consequence for the UI |
|---|---|
| Global Administrator does not bypass Principal isolation | No screen may aggregate across Principals; every list is scoped |
| One Administrator may manage several Principals only through explicit grants | The switcher is the only way to change scope; no implicit "all" option |
| Multiple Administrators may share one Principal | The Principal detail screen must list administrators and support grant/revoke |
| Access to a screen ≠ authorization for every action in it | Actions are hidden or disabled per server capability; the server still decides |
| Principal is never inferred from the WordPress user or Dokan state | No screen may derive a Principal from the current user |
| Dokan is optional | No screen may fail when Dokan is absent; provider state is shown, not assumed |
| History is never rewritten | No screen may offer to "correct" a settled record; adjustments are new records |

### 13.3 Gaps to close (design, not implementation)

1. **No capability discovery endpoint for the UI.** The app cannot know which actions the server will
   allow, so it shows everything. A read-only capability projection would let the UI hide what will be
   refused. **[RECOMMENDATION]**
2. **Grant/revoke have no screen** (D-09), so delegation required by P-04/P-08 is not operable.
3. **No audit screen** (D-12), so grants and revokes are audited but not reviewable.

---

## 14. Dependencies and implementation risks

| # | Dependency / risk | Type | Impact | Mitigation |
|---|---|---|---|---|
| 1 | WooCommerce is mandatory | Dependency | Product, order and commission data | Already required; no change |
| 2 | Dokan is optional and provider-abstracted | Dependency | Vendor Principals, provider state | Keep every call behind the adapter; test the absent path (spec 16 exists) |
| 3 | `sma_commercial_modules` gates Marketers/Affiliates/Settlement | Configuration | Screens are empty or refused when a module is off | Module state must be visible on every affected screen |
| 4 | Settlement UI is explicitly outside Phase 8 (P8-D5) | Governance | Building it without authorization reopens a closed decision | Separate owner authorization required |
| 5 | Financial writes are irreversible in practice | Product | A wrong action moves money | Confirmations, terminal states, bounded retries, no bulk actions |
| 6 | Two design systems coexist | Technical | Visual inconsistency persists until the PHP pages retire | Retire by parity, not by deletion |
| 7 | Legacy retirement requires demonstrated parity (P8-D5) | Governance | The three PHP pages cannot be removed on a schedule alone | Parity checklist per page + owner approval |
| 8 | No second WordPress install for clean-install testing | Environment | Install/upgrade/uninstall remains unverified | Record as a limitation; do not claim it |
| 9 | Live E2E depends on `SMA_E2E_BASE_URL` and a seeded fixture | Environment | Some specs self-skip | Keep the fixture documented; never count skips as passes |
| 10 | REST error strings are English only | Localization | English text in a Persian UI | Map error codes to translated messages |
| 11 | `GET` product mutations | Security/contract | Replay and caching risk | Separate authorization to change the verb |
| 12 | Bundle size and lazy chunks | Performance | Slow admin on weak links | Keep route-level lazy loading (already present) |
| 13 | E2E spec 00 asserts `dir="rtl"`, `lang="fa-IR"` and Persian shell text | Test coupling | The localization fix will fail the suite until the assertions change | Rewrite the assertions to compare against the injected locale/direction; do not remove them |

---

## 15. Proposed implementation workstreams and dependencies

| WS | Scope | Depends on | Risk | Suggested order |
|---|---|---|---|---|
| **W1** | Navigation and IA consolidation: one shell, grouped sidebar, retire the duplicate landing, remove the "legacy links" block when its pages retire | Owner decision OD-1, OD-2 | Low | 1 |
| **W2** | Localization and direction correction: WordPress locale as the single source, remove all hard-coded `fa`/`rtl`, resolve or delete `LanguageToggle`, RTL/LTR matrix | None | Low | 1 (parallel with W1) |
| **W3** | Principal administration screens: list, detail, administrators, grant/revoke, legacy mapping | W1, W2 | Medium | 2 |
| **W4** | Agreement and commission surfaces: agreements list/detail/transitions, commission obligations, adjustments | W1, W2, W3 (Principal scope) | Medium | 3 |
| **W5** | Marketer and Affiliate surfaces: requires an **admin read model** that does not exist today | W3, backend authorization | High (backend gap) | 3 |
| **W6** | Settlement and payments: full lifecycle UI | W4, explicit owner authorization (P8-D5) | Very high | 4 |
| **W7** | Governance: audit screen, settings, module switches, verification queue fix, withdraw edit port, legacy page retirement | W1–W5 | Medium | 4 |

**Sequencing rule:** W1 and W2 first because they are cheap and they stop the product from growing on
a broken foundation. W6 last because it is the only workstream that can move money.

---

## 16. Measurable acceptance criteria

Each criterion is written so it can be checked without judgement.

### Architecture and navigation

- **AC-01** Every approved management domain in §5 has exactly one navigation entry, and the entry
  resolves to a screen that performs at least one workflow.
- **AC-02** No menu row or route exists that is not listed in §7, and every row in §7 exists.
- **AC-03** No duplicate screen lists the same entity twice (representatives, verifications,
  withdraws) in the target state.
- **AC-04** `page=synergy-systems` renders ecosystem data for the selected Principal, not the
  administrator's own customer metrics.
- **AC-05** Every link in the application resolves to a registered page or route (no 403 from a
  mistyped slug).

### Capability coverage

- **AC-06** A Global Administrator can list, open and act on Principals, Representatives, Marketers,
  Affiliates, agreements, commissions, withdrawals and notifications from the app.
- **AC-07** Every action offered by the UI maps to an existing endpoint; no action is offered that the
  server will refuse for the current user.
- **AC-08** Every capability that exists only as an endpoint is either surfaced or explicitly recorded
  as deferred with an owner decision ID.

### Authorization

- **AC-09** No screen returns data from a Principal other than the selected one; verified by a
  cross-Principal probe.
- **AC-10** A forged, stale or revoked Principal key is refused by the server and cleared by the UI.
- **AC-11** Grant and revoke are explicit, reasoned and audited; a revoke does not change ownership or
  history.
- **AC-12** With Dokan inactive, every screen loads and states the provider state; no fatal, no blank.

### Localization and direction

- **AC-13** With the WordPress admin language set to `en_US`, every React screen renders English and
  LTR; with `fa_IR`, Persian and RTL. No mixed state.
- **AC-14** `en.json` and `fa.json` have identical key sets, and every key used in code exists in both.
- **AC-15** No component sets `dir`; the app root is the only place direction is declared.
- **AC-16** The RTL/LTR matrix in §12 passes at 360, 768, 1280 and 1440 px.
- **AC-17** No user-visible string is hard-coded in a component; REST errors are mapped to translated
  messages.

### States and quality

- **AC-18** Every list screen has loading, empty, error+retry and permission-denied states, each
  reachable in a test.
- **AC-19** Every destructive or financial action requires a confirmation that names the object and
  the consequence.
- **AC-20** Every list that can exceed one page filters and paginates on the server.
- **AC-21** Keyboard-only operation completes the primary workflow of every screen.
- **AC-22** No screen renders a zero or an empty table when the request failed.

### Governance

- **AC-23** No approved decision (P74-D*, P8-D*, P-0*, P83-*, BIZ-D*) is contradicted by the
  implementation; contradictions are recorded, not resolved silently.
- **AC-24** Legacy pages are removed only after a parity checklist per page and explicit owner
  approval.
- **AC-25** The technical identity (directory, slug, main file, namespaces, text domain, hooks, table
  names, REST namespaces, asset handles) is unchanged.

---

## 17. Items requiring explicit Product Owner decisions

| ID | Decision | Why it is needed | Default if unanswered |
|---|---|---|---|
| **OD-1** | Is the React app the single administration surface, with the WordPress menu reduced to an entry point? | Determines whether W1 removes or keeps the PHP pages | Keep both; the duplication persists |
| **OD-2** | Should `page=synergy-systems` host the React Dashboard, or keep a separate PHP landing? | The current landing is wrong (D-01, D-02) and must change either way | Replace with the React Dashboard |
| **OD-3** | Are the three legacy pages (representatives, verifications, withdraw) to be retired after parity, or kept permanently? | P8-D5 requires parity + approval; the owner's finding 1 suggests retirement | Retain; no removal |
| **OD-4** | Is the settlement/payment administration UI authorized? It is explicitly outside Phase 8 (P8-D5). | W6 is the highest-risk work and reopens a closed scope | Not authorized; W6 stays out |
| **OD-5** | Is an **admin read model** for Marketers and Affiliates authorized? Today only participant-scoped routes exist. | W5 is a backend task, not a UI task | Not authorized; Marketers/Affiliates stay unmanageable |
| **OD-6** | Should the app follow the WordPress admin language (no in-app switch), or keep a switch? | Determines the whole localization design | Follow WordPress |
| **OD-7** | In English, should dates be Gregorian and numbers Latin? | Jalali/Persian digits are currently applied in both locales | Keep Jalali + Persian digits |
| **OD-8** | Where do representative defaults (label, commission type, commission, permitted admin roles) live now that the settings filters are dead? | D-06: no screen, no consumer | Leave as an option; no screen |
| **OD-9** | Should the `GET` product-mutation endpoints be changed to `POST`? | D-08: contract change | Leave unchanged |
| **OD-10** | Is a general administration audit screen in scope, and does it need a new read model? | D-12: only notification audit exists | Out of scope |
| **OD-11** | Should the app keep both `synergy-systems` and `sma-admin` as menu rows? | Two rows open the same app | Keep both until W1 |
| **OD-12** | Is a user guide / help surface in scope for this product? | The sibling product has one; this one does not | Out of scope |

---

## 18. Evidence index

| Claim area | File / symbol |
|---|---|
| Menu registration | `src/RepresentativeAdmin.php::synergy_admin_page_menu()`, `::synergy_admin_custom_assets()`, `::synergy_adminbar_child_menu_items()` |
| React host | `src/AdminApp/AdminAppAssets.php::register_admin_page()`, `::render_app_page()`, `::enqueue_assets()`, `::runtime_config()`, `::legacy_links()` |
| Admin REST | `src/AdminApp/AdminRestApi.php` (`sma-admin/v1`, 8 routes), `PrincipalAdminApi.php` (9), `NotificationAdminApi.php` (12) |
| Commercial REST | `src/Commercial/Shared/CommercialRestController.php::routeTable()` |
| Product writes | `src/Management/UpdateProductApi.php`, `UpdateProductByBotApi.php` |
| React routes | `frontend-admin/src/app/router.jsx`, `AppShell.jsx` (`NAV_ITEMS`) |
| Principal context | `frontend-admin/src/app/PrincipalContext.jsx`, `components/PrincipalSwitcher.jsx`, `utils/config-runtime.js` |
| API client | `frontend-admin/src/api/rtk/smaAdminApi.js` |
| Localization | `frontend-admin/src/i18n/index.js`, `i18n/en.json`, `i18n/fa.json`, `components/LanguageToggle.jsx`, `index.js` |
| Direction | `index.js` (`createAppTheme('rtl', …)`), `app/theme.js`, `features/Dashboard.jsx` (`dir="rtl"`), `components/DataTable.jsx` |
| Landing page | `templates/admin/dashboard-grid.php` |
| Settings integration | `src/RepresentativeAdmin.php:19-20` (filters with no consumer) |
| Prior reports | `docs/reports/admin-menu-root-cause.md`, `p09-5-manual-review-issue-001-admin-navigation-cleanup.md`, `remaining-defects-and-branding-2026-12-07.md` |
| Decisions | `docs/decisions/DECISIONS.md` (P74-D1…D4, P8-D1…D10, P-01…P-08, P83-*, BIZ-D001…D027) |
| Tests | `cypress/e2e/00-admin-menu-navigation.spec.cy.js` and the 16 other specs |

---

## 19. Limitations of this investigation

1. **No browser session was opened.** No login, no click-through, no screenshot review. Visual
   quality, spacing and perceived polish are **not** verified. The Product Owner must confirm
   observation 5 visually.
2. **The live site was not queried for this mission.** The five menu rows and the 403 behaviour of
   removed slugs come from the prior authenticated P09.5 E2E run (§2.1). The REST responses, the
   rendered React screens and their current visual state were not re-probed; they are described from
   source.
3. **No database inspection.** Principal counts, module states and existing records are unknown.
4. **The Marketer/Affiliate admin read model was not designed**, because it does not exist; §8.4 states
   the gap rather than inventing a contract.
5. **Effort is not estimated.** No schedule, cost or team size is proposed; that is a separate owner
   decision.
6. **This report is not acceptance.** It is evidence for review.

---

## 20. Scope confirmation

- **No application source file was modified.**
- **No test file was modified.**
- **No configuration, option, database record or WordPress setting was changed.**
- **No existing document, decision record or requirement was modified.**
- **No file was deleted, moved or renamed.**
- **No Git command was run.**
- **No dependency, browser or tool was installed.**
- **No implementation was started.**
- **One file was created:** this report.

**Stop point.** Implementation requires a separate, explicit Product Owner authorization, and the
answers to the decisions in §17.
