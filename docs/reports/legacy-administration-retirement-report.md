# Legacy Administration Retirement Report

Date: 2026-12-14
Plugin: `synergy-multivendor-agents`
Decision: PO-LEGACY-01, PO-ADMIN-NAV-01

---

## 1. Inventory before retirement

| # | Menu row | Slug | Controller | Template | Capability |
| --- | --- | --- | --- | --- | --- |
| 1 | Synergy Commerce Partners | `synergy-systems` | `RepresentativeAdmin::admin_represetative_dashboard_page()` | React app (since the reconstruction) | `manage_options` |
| 2 | Representatives | `representatives` | `admin_represetative_list_page()` | `templates/admin/representatitve-list.php` | `manage_options` |
| 3 | Representative verifications (+ count badge) | `representative-verifications` | `admin_represetative_verifications_list_page()` | `templates/admin/representatitve-verify-list.php` | `manage_options` |
| 4 | Representative withdraw | `representatives-withdraw` | `admin_represetative_withdraw_page()` | `templates/admin/withdraw-list.php`, `withdraw-edit.php`, `withdraw-new.php` | `manage_options` |
| 5 | Synergy Admin App | `sma-admin` | `AdminAppAssets::register_admin_page()` | React app (second mount) | `manage_options` |

Assets loaded on rows 2–4 only: Bootstrap CSS/JS, `jquery.serializejson`,
`jquery.jgrowl`, `assets/js/representative.js`, and the localized `synergy`
object with the `synergy_rep_admin_nonce_action` nonce.

---

## 2. Dependency analysis

Before removing a screen, each of its capabilities was checked against the React
application:

| Capability | Legacy screen | React equivalent | Verdict |
| --- | --- | --- | --- |
| Browse and search representatives | row 2 | `#/representatives` | Covered |
| Representative detail, products, verification state | row 2 (list columns + meta boxes) | `#/representatives/:userId` | Covered |
| Approve / reject a verification | row 3 (AJAX) | `#/verifications` (approve/reject buttons) | Covered |
| List withdrawals, filter by status | row 4 | `#/withdraws` | Covered |
| Change withdrawal status | row 4 (form POST) | `#/withdraws` (decision dialog) | Covered |
| Edit withdrawal amount / description | row 4 | **Removed on purpose** | Forbidden by PO-WITHDRAWAL-01 |
| Create a withdrawal on behalf of a user | row 4 (`withdraw-new.php`) | none | **Removed**. The approved decision authority is approve/reject only; a different amount needs a new request from the user. |
| Product settings for a representative | row 2 / user product settings templates | `#/representatives` detail + `#/products` | Covered |

Backend behaviour used by the removed screens — AJAX handlers, nonce actions,
meta keys, status vocabulary, list-table query code — was **not** deleted. The
new application calls the same records through REST.

---

## 3. Removed

### 3.1 Menu registrations

* `add_submenu_page('synergy-systems', … 'representatives', …)`
* `add_submenu_page('synergy-systems', … 'representative-verifications', …)`
* `add_submenu_page('synergy-systems', … 'representatives-withdraw', …)`
* `add_submenu_page('synergy-systems', … 'sma-admin', …)` — replaced by a hidden,
  parentless compatibility page that redirects.
* The verification count badge computation on the menu.

### 3.2 Page controllers

* `RepresentativeAdmin::admin_represetative_list_page()`
* `RepresentativeAdmin::admin_represetative_verifications_list_page()`
* `RepresentativeAdmin::admin_represetative_withdraw_page()`
* `AdminAppAssets::register_admin_page()` (second mount) and
  `AdminAppAssets::enqueue_menu_compat_css()` (the CSS workaround).

### 3.3 Assets

* `RepresentativeAdmin::synergy_admin_custom_assets()` and its hook. Bootstrap,
  jgrowl, serializejson and `representative.js` are no longer loaded in
  wp-admin. No remaining admin screen uses them.

### 3.4 Templates deleted

* `templates/admin/representatitve-list.php`
* `templates/admin/representatitve-verify-list.php`
* `templates/admin/withdraw-list.php`
* `templates/admin/withdraw-edit.php`
* `templates/admin/withdraw-new.php`

### 3.5 Navigation links

* `AdminAppAssets::legacy_links()` and the `legacyLinks` runtime value. The shell
  no longer renders a "Classic Screens" section.

---

## 4. Preserved on purpose

| Component | Why it stays |
| --- | --- |
| `src/RepresentativeList.php`, `RepresentativeVerifyList.php`, `RepresentativeWithdrawList.php` | Query/prepare code. Still loaded by `Plugin::includes()`. They are not routed to any page any more. Deleting them also means editing the bootstrap include list and three security test suites; that is a separate, low-risk cleanup (AUD-09). |
| `src/RepresentativeWithdraw.php`, `RepresentativeVerify.php` AJAX handlers | The participant-facing portal and the verification workflow still use the same handlers and nonces. |
| Meta keys, status vocabulary, nonce actions | Storage contract of existing records. |
| `get_waiting_representatives()` | Backend count of submitted verifications. No longer used by the menu (AUD-10). |
| Remaining `templates/admin/*.php` | Used by the user-profile meta boxes and the product settings screens, not by the retired pages. |

---

## 5. Verification that nothing depends on the removed presentation

| Check | Result |
| --- | --- |
| PHP lint on every changed PHP file | Clean |
| Production build of both bundles | Success, no warnings |
| Search for the deleted template names | No remaining include |
| Search for `page=representatives-withdraw`, `page=representatives`, `page=representative-verifications` in the app bundle and PHP | No remaining link or registration |
| `page=sma-admin` behaviour | 301 redirect to `page=synergy-systems` (verified live, E2E 24 / spec 00) |
| Retired page URLs | WordPress 403 error page, no plugin content (verified live, spec 00) |
| Menu in the live admin sidebar | One row, no classic submenu rows (verified live, spec 00 test 1) |

The E2E suite was rewritten where it asserted the old menus; no assertion was
removed without a replacement that pins the new behaviour.

---

## 6. What is still legacy

* The three list-table classes (§4) — unreferenced by any page.
* `templates/admin/test.php` and other scaffolding files from earlier phases.
* The `sma-admin` REST namespace name. It is the API namespace, not a page, and
  renaming it would break every stored bookmark and the contract tests. It stays
  as a technical identifier.

These are listed in the audit register, not silently kept.
