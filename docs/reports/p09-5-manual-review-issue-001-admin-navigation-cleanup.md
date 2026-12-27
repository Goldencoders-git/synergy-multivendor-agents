# P09.5 Manual Review — Issue 001 — Admin Navigation Cleanup

> **Date:** 2026-12-12
> **Scope:** the Product Owner's first P09.5 manual-review finding only:
> unnecessary WordPress admin links and additional plugin pages.
> **Status:** implementation and automated verification finished.
> **Not claimed:** Product Owner acceptance of P09.5.

## 1. Original finding

The Product Owner reported that unnecessary WordPress admin links and
additional plugin pages are still present. The review asked for an inventory,
a classification against the intended product, removal of the confirmed
redundant/obsolete/unnecessary entries, and verification that no required page,
permission or workflow is lost.

## 2. What was inspected

- Admin menu registration: `src/RepresentativeAdmin.php`
  (`admin_menu`, priority 9998) and `src/AdminApp/AdminAppAssets.php`
  (`admin_menu`, priority 9999).
- Menu entries and page callbacks, the `admin_enqueue_scripts` page list, the
  front-end admin-bar entry, and the React app's "classic screens" links
  (`AdminAppAssets::legacy_links()`).
- The React navigation (`frontend-admin/src/app/AppShell.jsx`,
  `router.jsx`) and the top-level landing template
  (`templates/admin/dashboard-grid.php`).
- Links emitted by list tables (`src/RepresentativeList.php`,
  `src/RepresentativeVerifyList.php`, `src/RepresentativeWithdrawList.php`).
- The withdraw admin workflow (`src/RepresentativeWithdraw.php`).
- Product records: `docs/phases/phase-09/PRODUCT_SPECIFICATION.md` (admin
  notification panel), `docs/reports/admin-menu-root-cause.md`,
  `docs/reports/remaining-defects-and-branding-2026-12-07.md`,
  `docs/decisions/p9-scope-reconciliation.md`, and the project audit notes
  under `post-cleanup-audit-tmp/` that already flagged the placeholder menus.
- Live WordPress admin sidebar and direct URLs through Cypress/Electron.

## 3. Before/after inventory

### 3.1 Before — 21 admin pages, 18 rows in the Synergy menu

| # | Menu row / page slug | Callback | Classification |
|---|---|---|---|
| 1 | `synergy-systems` (top level) | `dashboard-grid.php` (stats) | Required |
| 2 | `representatives` | Representatives list table | Required (retained, see §6) |
| 3 | `representative-verifications` | Verification list table | Required (retained, see §6) |
| 4 | `representatives-withdraw` | Withdraw list table | Required (retained, see §6) |
| 5 | `representatives-product-settings` ("Commisions") | Legacy category-commission form | **Redundant** — rewrites the same `representative-product-settings` option that the React `#/commissions/settings` screen reads/writes through the validated REST route |
| 6 | `representative-data` | Stub template that prints "Data" | **Obsolete** — superseded by the React `#/representatives/:userId` detail screen; no live link (its links exist only inside PHP comments) |
| 7 | `management` | `test.php` (deleted-app loader) | **Obsolete** — leftover scaffolding for a removed domain |
| 8 | `management#/` ("Dashboard") | `admin_empty_page()` | **Obsolete** — no output |
| 9 | `management#/plans` | `admin_empty_page()` | **Obsolete** — no output |
| 10 | `management#/projects` | `admin_empty_page()` | **Obsolete** — no output |
| 11 | `management#/contracts` | `admin_empty_page()` | **Obsolete** — no output |
| 12 | `management#/contractors` | `admin_empty_page()` | **Obsolete** — no output |
| 13 | `freelance` | `test.php` (deleted-app loader) | **Obsolete** — leftover scaffolding |
| 14 | `freelance#/` ("Dashboard") | `admin_empty_page()` | **Obsolete** — no output |
| 15 | `freelance#/projects` ("Labs") | `admin_empty_page()` | **Obsolete** — no output |
| 16 | `freelance#/form` ("Form") | `admin_empty_page()` | **Obsolete** — no output |
| 17 | `freelance#/transitions` | `admin_empty_page()` | **Obsolete** — no output |
| 18 | `sma-admin` | React admin application | Required |
| — | `representatives-withdraw-edit` (registered under non-existent parent `synergy1`, not rendered) | Withdraw edit form | **Redundant page** — one workflow view, now reached inside `representatives-withdraw` |
| — | `representatives-withdraw-new` (under `synergy1`, not rendered) | New withdraw form | **Unnecessary** — no live link anywhere (the list's link is commented out); withdrawal requests originate from the portal |
| — | `freelance#/contractors` (under `synergy1`, not rendered) | `admin_empty_page()` | **Obsolete** — no output |
| — | Non-registered legacy templates `test.php`, `dashboard.php`, `product_settings.php`, `user_product_settings*.php`, `representative-data.php`, `withdraw-new.php` | — | Not reachable through any menu; left on disk (see §6) |

The top-level landing template also rendered three placeholder cards with dead
links (`/management`, `/freelance`, `/payment`) and an "App Ideas" list that
named unbuilt features.

### 3.2 After — 5 admin pages, 5 menu rows

| Menu row | Slug | Purpose |
|---|---|---|
| Synergy Commerce Partners | `synergy-systems` | Product landing page: order/commission/withdraw totals and links to the two list screens |
| Representatives | `representatives` | Representative list (status, financial metrics, actions) |
| Representative verifications | `representative-verifications` | Verification queue with the count badge (PD-07) |
| Representative withdraw | `representatives-withdraw` | Withdraw list; the same page renders the edit form when reached with `action=edit&wid=…` |
| Synergy Admin App | `sma-admin` | React administration application (dashboard, representatives, verifications, withdraws, commissions, products, reports, notifications) |

No other plugin admin page is registered.

## 4. Removed entries and reasons

| Removed registration | Reason |
|---|---|
| `representatives-product-settings` | Duplicate of the React commission-settings screen; same option, validated REST write. The duplicate `Commisions` classic-screen link was removed from the app sidebar. |
| `representative-data` | Stub "Data" page, superseded by the React representative detail screen; no live inbound link. |
| `representatives-withdraw-edit` | A page for a single workflow view. The view is now rendered by `representatives-withdraw` (`action=edit&wid=…`); the list "Edit" action and the two post-save redirects use the new URL. |
| `representatives-withdraw-new` | No inbound link; superseded by the portal-originated withdrawal flow. |
| `management`, `management#/`, `management#/plans`, `management#/projects`, `management#/contracts`, `management#/contractors` | Placeholder scaffolding for a removed domain; one loaded a deleted-app loader, the rest rendered nothing. |
| `freelance`, `freelance#/`, `freelance#/projects`, `freelance#/form`, `freelance#/transitions`, `freelance#/contractors` | Same: deleted-app loader and empty placeholder pages. |

Also removed: the dead `/management`, `/freelance` and `/payment` cards and the
"App Ideas" block from the landing template; the orphaned commented "New
Withdraw Request" link in the withdraw list; the two commented `Edit & Docs`
links to `representative-data`; and the `Commisions` entry in the app's
classic-screen links.

## 5. Files changed

| File | Change |
|---|---|
| `src/RepresentativeAdmin.php` | Menu now registers only the retained entries; removed 16 registrations and the now-unused `admin_empty_page()` / `admin_represetative_test_page()` / `admin_represetative_withdraw_new_page()` / `admin_represetative_data_page()` / `admin_represetative_product_settings_page()` / `admin_represetative_withdraw_edit_page()` callbacks; the withdraw page renders the edit view; asset page-list cleaned. |
| `src/RepresentativeWithdraw.php` | Post-save and validation-error redirects target `representatives-withdraw&action=edit&wid=…`. |
| `src/RepresentativeWithdrawList.php` | "Edit" action targets `representatives-withdraw&action=edit&wid=…`. |
| `src/RepresentativeList.php` | Removed the commented dead `representative-data` link. |
| `src/RepresentativeVerifyList.php` | Removed the commented dead `representative-data` link. |
| `src/AdminApp/AdminAppAssets.php` | Classic-screen links reduced to the three retained screens (`Commisions` removed). |
| `templates/admin/dashboard-grid.php` | Removed the three dead placeholder cards and the "App Ideas" block. |
| `templates/admin/withdraw-list.php` | Removed the orphaned commented "New Withdraw Request" link. |
| `cypress/e2e/00-admin-menu-navigation.spec.cy.js` | New menu/structure and removed-page assertions (§7). |
| `docs/testing/test-matrix.md` | Addendum 4. |

Pre-change backups of all nine changed source/test files plus a verified
SHA-256 manifest are stored outside the source tree at
`wp-content/_backups/p09-5-issue-001-20261212-170024` (9 files, manifest
verification `9 OK / 0 FAILED`).

## 6. Deliberately retained (uncertain or required)

| Entry | Why retained |
|---|---|
| `representatives` | Functional list table with actions and financial columns; part of the current product and linked from the app. |
| `representative-verifications` | The only screen where personal/address documents are approved or rejected; the React verification screen is read-oriented. |
| `representatives-withdraw` | Withdraw list and the only editable withdraw form (through the in-page edit view). |
| Top-level `synergy-systems` page | The landing page of the top-level menu (stats and links); removing it would leave the menu without its own page. |
| Front-end admin-bar "Synergy Admin" link | Entry point to the admin product from the front end; it points at the retained top-level page. |
| Unregistered legacy templates (`test.php`, `dashboard.php`, `product_settings.php`, `user_product_settings*.php`, `representative-data.php`, `withdraw-new.php`) | Not reachable and not part of any navigation. Deleting files was not needed to resolve the finding and carries avoidable risk; recorded here for a later cleanup decision. |
| REST routes, AJAX handlers, database tables, React routes | Business logic is untouched; only page registrations and links changed. |

## 7. Tests added or updated

`cypress/e2e/00-admin-menu-navigation.spec.cy.js`:

- the menu must contain exactly the retained slugs (`representatives`,
  `representative-verifications`, `representatives-withdraw`, `sma-admin`);
- no `management*`, `freelance*`, `representatives-product-settings`,
  `representative-data`, `representatives-withdraw-new` or
  `representatives-withdraw-edit` link may exist in the menu;
- every removed page slug must be refused on direct access (WordPress error
  screen, no app root, no withdraw form);
- the withdraw edit view must still load inside the retained withdraw page;
- the retained pages (`synergy-systems`, `representatives`,
  `representative-verifications`, `representatives-withdraw`, `sma-admin`)
  must each open without a permission error;
- the React app must render no classic-screen link to a retired page.

No existing test was removed or weakened.

## 8. Exact execution results

| Check | Command | Result |
|---|---|---|
| PHP syntax | `php -l` on the 8 changed PHP files | PASS — no syntax errors |
| PHP unit runners | `php tests/unit/run-*.php` (39 runners) | PASS — 39 runners, 0 failed |
| PHP static security | `php tests/security-phase1-static.php` | PASS — 738 assertions, exit 0 |
| PHPUnit-mode contract | `php tests/verify-phpunit-modes.php` | PASS — 5/5 |
| Cypress component | `npx cypress run --component --browser electron` | PASS — 36 specs / 240 tests, 240 passing, exit 0 |
| Production build | `npx webpack --mode production` | PASS — exit 0; `build/admin-app` hashes unchanged (`sma-admin.8302f4f14281bc81a866.js`, `sma-admin.e756a8661f6c54aceedf.css`) |
| E2E spec 00 | `npx cypress run --e2e --spec cypress/e2e/00-admin-menu-navigation.spec.cy.js` | PASS — 12/12, exit 0 |
| E2E full suite | `npx cypress run --e2e --browser electron` | **62 tests — 50 passing, 8 failing, 4 pending**, exit 8 (details below) |
| E2E failing specs re-run with fixture seeded | specs 01, 04, 05, 17 | **01: 4/4 PASS; 05: 2/2 PASS; 17: 7/7 PASS; 04: still 1 failing** |

Full-suite failure analysis (nothing in this task's changed files):

- Specs 01, 05 and 17 failed because the documented live fixture
  (`tests/live/verification-fixture.php`) was not seeded. After seeding the
  fixture, those specs pass completely (4/4, 2/2, 7/7). The fixture was
  deleted afterwards; `status` reports every fixture account `absent` and
  `agreement=0`.
- Spec 04 (`04-representatives-detail`) still fails: its direct
  `GET /wp-json/sma-admin/v1/representatives?per_page=1` request returns
  HTTP 200 with a **string** body that starts with an HTML Xdebug warning
  table. The warning is emitted by an unrelated plugin,
  `synergy-role-manager/src/Access/ContentAccessService.php:1081`
  ("Array to string conversion") while the representative row is built, and
  because PHP error display is on, the warning corrupts the JSON body, so
  `body.items` is absent. The same request through XML-RPC/REST forms is
  otherwise correct (a WP-free probe of the same route returns HTTP 200 with
  the expected `items`/`total` object). This task does not modify that plugin,
  the REST controller or the PHP error settings, so the defect is reported,
  not fixed.
- Spec 16 reports 4 pending tests because Dokan is active and those cases are
  gated to the Dokan-absent window (unchanged).

## 9. Remaining limitations

1. **Spec 04** is blocked by the external plugin's PHP warning being printed
   into the REST response (see §8). It is not caused by this cleanup and was
   not worked around.
2. The four Dokan-absent gated E2E cases stay pending while Dokan is active.
3. Unregistered legacy template files remain on disk (§6). They are not
   reachable and were not deleted.
4. Direct access to the removed page slugs now returns WordPress' standard
   403 "not allowed" screen. That is the plugin's existing authorization
   behaviour, verified for all eight removed slugs.
5. Manual visual review of the sidebar and remaining screens is left to the
   Product Owner; the screenshot from spec 00
   (`cypress/screenshots/00-admin-menu-navigation.spec.cy.js/admin-menu/`)
   was produced but not visually reviewed here.

## 10. Conclusion

The finding is addressed: the Synergy admin menu contains only the five
intended rows, the placeholder and duplicate pages are no longer registered or
linked, the withdraw edit workflow keeps working as a view of the withdraw
page, and all retained pages are reachable and pass their automated checks.
P09.5 remains open for Product Owner review and acceptance.
