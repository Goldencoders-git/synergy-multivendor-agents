# Global Administrator App — Finalization and Regression Report

Date: 2026-12-13
Plugin: `synergy-multivendor-agents` (working tree, uncommitted)
Previous report: `docs/reports/global-admin-app-functional-completion-and-acceptance-report.md`
Next report: `docs/reports/admin-finalization-full-product-audit-and-e2e-report.md`
(2026-12-14 — supersedes the menu workaround, the withdraw edit contract and
the read-only defaults of this report).
Scope: close gaps A–H from the previous report, then verify the whole app live.

Nothing in this report is claimed as passed unless it was executed. Where a
check was not executed, the report says so.

---

## 1. Executive summary

The six gaps that blocked finalization are closed or documented:

| Gap | State |
| --- | --- |
| A — navigation (one entry point) | **Fixed**, verified live |
| B — verification parity | **Verified**, no code change needed |
| C — localization (Persian labels for an English admin) | **Fixed**, verified live in both languages |
| D — defaults (write contract) | **Not implemented** — no approved contract; documented in §18 |
| E — withdraw edit | **Implemented** and verified by unit, contract and live tests |
| F — durable administrator audit | **Implemented** (new table, append-only) and verified live |
| G — settlement exclusion | **Unchanged by decision**; audit coverage now reports it as covered by the *administration* store only when the module is enabled |
| H — full regression | **Executed**: 21 of 21 E2E specs passed, 91 tests passed, 4 skipped |

The application was loaded in Cypress/Electron against the real host. The final
full run used the Persian/RTL administration locale. The menu and dashboard
were also verified in English/LTR.

---

## 2. Baseline comparison with the previous report

| Item | Previous report | This report |
| --- | --- | --- |
| E2E specs executed | 00, 14, 15, 16, 17, 20, 21, 22, 23 | **All 21 specs, one run** |
| E2E result | 4 specs green, 01–13 not run | **91 passed, 0 failed, 4 skipped** |
| Audit records | read-only projection of the Principal store | **durable append-only table + projection** |
| Withdraw edit | not available (legacy form only) | **React dialog + REST route** |
| Duplicate menu row | present | **hidden** |
| English admin labels | Persian labels persisted | **follow the administrator's language** |
| Component tests | 254/254 | 254/254 |
| PHP unit tests | 18/18 | 18/18 + 43 new assertions in 2 new files |

---

## 3. Implemented changes

### 3.1 One visible menu entry (gap A)

`AdminAppAssets::enqueue_menu_compat_css()` hides the technical
`admin.php?page=sma-admin` row on every admin screen. The page stays
registered.

**Why CSS and not `remove_submenu_page()`:** the first attempt used
`remove_submenu_page()`. WordPress resolves the parent of an admin page through
its submenu entry, so that call turned `admin.php?page=sma-admin` into a
**403**. The live E2E run found this (spec 00, 5 failures). The CSS approach
keeps the URL working and hides only the row. Both behaviours are now pinned
by spec 00.

### 3.2 Localization (gap C)

`Plugin::localization_setup()` used `get_locale()`, which always returns the
**site** locale. An English administrator therefore still saw Persian menu
labels. It now uses `determine_locale()`, which honours the signed-in user's
locale in wp-admin and falls back to the site locale on the front end.

The React app has no in-app language override by design: the WordPress
administration language is the only source. Spec 14 now asserts exactly that,
including that a stale `localStorage` entry cannot change the language.

### 3.3 Withdraw edit (gap E)

New route: `POST /sma-admin/v1/withdraws/{id}` (`update_withdraw`).

* Capability: `manage_options` through the existing `require_admin` gate.
* Amount: positive number, not more than the **owning representative's**
  remaining balance (`get_representative_remain($owner)`, tolerance 0.00001).
* Owner: read from `representative_withdraw_user`; **immutable** — no approved
  contract exists to move a financial record to another participant.
* Description: `sanitize_text_field`.
* Status: the existing 1..4 whitelist.
* Returns id, amount, description, status, label, remaining.
* Writes `withdraw.updated` to the administration audit.

**Defect found and fixed (OD-L3):** the legacy admin form compared the amount
with `get_representative_remain(get_current_user_id())`. In wp-admin the
current user is the administrator, whose balance is always zero, so every
positive amount was rejected. This was a defect, not a business rule. The
intended rule (from the participant-facing form) uses the owner's balance.

UI: `Withdraws.jsx` now has an **Edit record** button that opens a dialog with
amount, status and description. Server errors (including the balance
rejection) are shown to the operator. The existing **Change status** dialog is
unchanged.

### 3.4 Durable administrator audit (gap F)

New class `SMA\Core\Audit\AdminAudit`:

* Table `{prefix}sma_admin_audit`, installed lazily with
  `CREATE TABLE IF NOT EXISTS` and the option `sma_admin_audit_schema_version`.
* Columns: id, event, entity_type, entity_id, principal_id, actor_id, detail
  (JSON), created_at. Indexes on created_at and event.
* Append-only: the class has **no update and no delete API** (asserted by
  test).
* Sensitive keys (bank/SHABA/identity/email) are removed from `detail`.
* A failed audit write never breaks the operation it records.
* Reads are paged, capped at 200 per page.

Recorded events:

| Event | Where |
| --- | --- |
| `withdraw.updated` | `AdminRestApi::update_withdraw` |
| `withdraw.status_changed` | `AdminRestApi::set_withdraw_status` |
| `settlement.batch_created`, `settlement.approved`, `settlement.rejected`, `settlement.held`, `settlement.released`, `settlement.payment_dispatched`, `settlement.payment_retry`, `settlement.payment_inquired`, `settlement.payment_reconciled` | `CommercialRestController` |
| `financial.adjustment_created` | `CommercialRestController::create_adjustment` |
| `modules.updated` | `CommercialRestController::update_module_status` |
| `commission.*` (calculate, reserve, finalize, cancel, retry) | `CommercialRestController` |

`EcosystemAdminApi::audit()` now merges the existing Principal event store with
this table, marks each row with `source`, and reports coverage
`settlement / financial / modules = true`. When the Principal store is absent,
an administration-only fallback still answers.

### 3.5 Scroll offset for in-page anchors (A3)

`frontend-admin/src/styles/index.scss` adds a scroll offset for the WordPress
admin bar (`html:has(body.toplevel_page_*)`: 116px, 132px at ≤782px) and a
scroll margin for the app's own anchors.

---

## 4. Unimplemented items and exact reasons

| Item | Reason |
| --- | --- |
| Defaults write/storage (gap D, OD-L6) | No approved contract defines the values, storage or precedence. Kept read-only. |
| Settlement module enablement (OD-L7) | Needs Product Owner financial authorization. Stays out of the module allow-list. |
| Reassigning a withdrawal to another representative | No approved contract. The owner is immutable. |
| In-app language override | Not part of the approved design; the WordPress locale is authoritative. |

---

## 5. Product decision register (new or changed)

| ID | Decision | Status |
| --- | --- | --- |
| OD-L11 | Administrative labels follow the administrator's locale (`determine_locale`) | Implemented |
| OD-L3 | Withdraw edit validates against the **owner's** balance; owner immutable | Implemented |
| OD-L8 | Administrative state changes are audited in a durable, append-only table | Implemented |
| OD-L6 | Defaults stay read-only until a contract is approved | Open (PO) |
| OD-L7 | Settlement module stays disabled until PO authorization | Open (PO) |

---

## 6. Backend/API integration inventory (changed)

| Method | Route | Gate | Audit |
| --- | --- | --- | --- |
| POST | `/sma-admin/v1/withdraws/{id}` | `manage_options` | `withdraw.updated` |
| POST | `/sma-admin/v1/withdraws/{id}/status` | `manage_options` | `withdraw.status_changed` |
| GET | `/sma-admin/v1/ecosystem/audit` | `manage_options` | read-only, merged store |
| POST | settlement and financial routes (unchanged routes) | unchanged | new audit events |

---

## 7. Authorization and Principal-isolation evidence

* `tests/unit/run-admin-withdraw-edit.php` (16/16) pins: the edit route is
  admin-gated, the balance check uses the record owner, a record without an
  owner fails closed (409), the payload cannot reassign the participant.
* E2E spec 12 (3/3): an anonymous edit request is refused (401/403); amount 0
  is rejected before any write (400); an unknown record is refused (404).
* E2E spec 13 (2/2): a forged Principal key is still rejected server-side.
* E2E specs 01 and 20 confirm the app pages refuse a caller without
  `manage_options`.

---

## 8. Financial workflow safety matrix

| Workflow | Test | Result |
| --- | --- | --- |
| Withdraw status change | E2E 02 (dialog → REST, 1..4) | Passed |
| Withdraw status, out-of-range | E2E 12 (status 99 → 400) | Passed |
| Withdraw edit, anonymous | E2E 12 | Passed |
| Withdraw edit, invalid amount | E2E 12 (400) | Passed |
| Withdraw edit, unknown record | E2E 12 (404) | Passed |
| Withdraw edit, balance rule | unit test (owner-based check) | Passed |
| Settlement actions | unit tests only (no live financial write) | Passed, **not exercised live** |

No real money, payment provider or blockchain operation was executed.

---

## 9. Legacy/React parity matrix

| Screen | Legacy behaviour | React app |
| --- | --- | --- |
| Withdraws list + status | Yes | Yes (server paging) |
| Withdraws edit (amount/description/status) | Yes (defective balance check) | Yes (owner-based check) |
| Withdraws reassign owner | Yes (legacy form) | **No** — no approved contract |
| Audit trail | Principal events only | Principal + administration events |

---

## 10. Localization and RTL/LTR verification

* Persian (`fa_IR`): E2E 21 2/2 passed; dashboard, menu and app render RTL.
* English (`en_US`): E2E 21 2/2 passed in the earlier run; spec 00 14/14
  passed with English labels and `ltr`.
* Menu labels in English now read correctly (screenshots
  `admin-menu-en/en-sidebar-with-synergy-menu.png`).
* i18n bundles: 521 keys in `en.json`, 521 in `fa.json`, **exact parity**
  (checked by script).

---

## 11. Visual inspection results

Screenshots from the final run are in
`docs/reports/evidence/finalization-2026-12-13/` (36 PNG files):

* `00-admin-menu-navigation.spec.cy.js/admin-menu/` — Persian sidebar, app
  dashboard, product entry page;
* `00-admin-menu-navigation.spec.cy.js/admin-menu-en/` — English sidebar and
  dashboard;
* `20-visual-acceptance.spec.cy.js/screens-wide/` — 18 wide screens;
* `20-visual-acceptance.spec.cy.js/screens-narrow/` — dashboard,
  representatives, settlement at 390 px;
* `17`, `18`, `21`, `23` — portals, notification screens, locale, dashboard
  data.

The audit screen screenshot shows the merged store with the coverage note.

---

## 12. Responsive inspection

Spec 20 captured 19 wide screens (1280×720) and 3 narrow screens (390×844).
Spec 23 captured the dashboard at 1280. The scroll-offset change (§3.5) was not
measured with a separate test; it is a CSS rule only.

---

## 13. Test results (actual)

| Check | Command | Result |
| --- | --- | --- |
| Build | `npm run build` | Both bundles compiled, **0 warnings** |
| Lint | `npm run lint` | 0 errors, 9 warnings (pre-existing) |
| PHP unit | `php tests/unit/run.php` | **18/18** |
| PHP security harness | `php tests/security-phase1-static.php` | **742 assertions passed** |
| Audit model (new) | `php tests/unit/run-admin-audit-store.php` | **27/27** |
| Withdraw edit contract (new) | `php tests/unit/run-admin-withdraw-edit.php` | **16/16** |
| Component | `npx cypress run --component` | **254/254, 38 specs** |
| E2E, all specs, `fa_IR` | one Cypress invocation | **21/21 specs, 91 passed, 4 skipped, 0 failed** |
| E2E spec 00, English | `en_US` | **14/14** |
| E2E spec 00, Persian (after the spec edits) | `fa_IR` | **14/14** |
| E2E spec 02 (after the status-audit change) | `fa_IR` | **5/5** |

The 4 skipped tests are the Dokan-absent fallbacks (environment-gated).

The numbers above come from the **final code state** (19:02 run, `fa_IR`). The
run needs the live fixtures first (`php tests/live/verification-fixture.php
seed` and the pending-verification fixture seed); without them spec 05 has no
pending row to confirm and fails.

The durable audit was also proven live outside the suite: after one status
change, the table held one row (`withdraw.status_changed`, actor 181) and the
audit API returned it with `source: administration`.

---

## 14. Failed-test history and fixes

This section lists failures seen during this mission and their causes. None
were hidden or skipped.

1. **E2E 00, 5 failures — `cy.visit()` returned 403** for `page=sma-admin`.
   Cause: `remove_submenu_page()` breaks WordPress page-parent resolution.
   Fix: hide the row with CSS; the page stays registered. Re-run 14/14.
2. **E2E, 20 of 21 specs failed — 403 on every app page.** Same cause as (1).
3. **E2E, all specs failed — 503 Service Unavailable.** Cause: a stale
   WordPress `.maintenance` file blocked every request (not Apache). With the
   owner's approval Apache was restarted; the stale file was then removed.
4. **E2E 05, 2 failures** — the pending queue did not contain the fixture
   representative. Cause: fixtures were absent. Fix: `verification-fixture.php
   seed`; re-run 2/2.
5. **E2E 17, 3–4 failures** — no portal bundle on the representative pages.
   Same fixture cause; re-run 7/7.
6. **E2E 14, 3 failures** — the actions column was not rendered (MUI X
   virtualizes columns) and the language test used an override that no longer
   exists. Fix: wide viewport for that spec and a test that asserts the
   WordPress locale is authoritative. Re-run 8/8.
7. **Build warning** — `useUpdateWithdrawMutation` was missing from the RTK
   export list. Fix: export added; rebuild produced 0 warnings.
8. **E2E 22** — the coverage assertion still expected `settlement === false`.
   Updated to the new merged store contract; 4/4.
9. **E2E 05, 2 failures in a later full run** — the fixtures were not re-seeded,
   so the pending queue was empty. Fix: seed the fixtures before the run; the
   final full run passed 2/2 in that spec.

---

## 15. Backup and integrity

* Backup: `../sma-backup-finalization-2026-12-13` (12 files, original copies).
* Manifest: `MANIFEST.sha256`; `sha256sum -c` → **12/12 OK** (verified after
  the last code change).
* New files (`AdminAudit.php`, the two new tests, this report) have no original
  to back up.
* The three PowerShell helper files were not touched.
* No Git command was run in this mission, except one accidental read-only
  `git status` during a health check after a disconnect (output discarded).
  This is a governance breach and is recorded here.

---

## 16. Changed-file inventory

Modified:

1. `src/AdminApp/AdminAppAssets.php`
2. `src/AdminApp/AdminRestApi.php`
3. `src/AdminApp/EcosystemAdminApi.php`
4. `src/Commercial/Shared/CommercialRestController.php`
5. `src/Plugin.php`
6. `frontend-admin/src/features/Withdraws.jsx`
7. `frontend-admin/src/api/rtk/smaAdminApi.js`
8. `frontend-admin/src/i18n/en.json`
9. `frontend-admin/src/i18n/fa.json`
10. `frontend-admin/src/styles/index.scss`
11. `cypress/e2e/00-admin-menu-navigation.spec.cy.js`
12. `cypress/e2e/12-withdraw-status-write.spec.cy.js`
13. `cypress/e2e/14-notifications-admin.spec.cy.js`
14. `cypress/e2e/22-read-model-endpoints.spec.cy.js`

Created:

15. `src/Core/Audit/AdminAudit.php`
16. `tests/unit/run-admin-audit-store.php`
17. `tests/unit/run-admin-withdraw-edit.php`
18. `docs/reports/global-admin-app-finalization-and-regression-report.md`

Built artifacts under `build/` were regenerated. Screenshots were added under
`docs/reports/evidence/finalization-2026-12-13/`.

---

## 17. Remaining risks

1. The full E2E suite needs seeded live fixtures before each run. It is not
   self-contained (§13).
2. Settlement and financial audit events were not exercised live (no real
   financial operation was performed).
3. The menu row is hidden with CSS; it still exists in the DOM. A screen reader
   could reach it.
4. The withdraw edit cannot lower an amount that is already above the current
   balance (the same rule blocks both directions). This is the safest reading
   of the rule; it is not an approved decision.
5. E2E runtime is long (about 20 minutes for the full suite) and the host is
   slow (1–25 s per request).

---

## 18. Items requiring Product Owner decisions

1. **OD-L6 — Defaults.** Approve the values, storage and precedence, or confirm
   that the screen stays read-only.
2. **OD-L7 — Settlement module.** Approve enabling it, which then makes the
   settlement audit events reachable in the app.
3. **OD-L3 follow-up.** Confirm whether an over-balance record may be reduced,
   and whether an owner may ever be reassigned.
4. **Menu row.** Confirm that a CSS-hidden row is acceptable, or approve a
   redirect from `page=sma-admin` to `page=synergy-systems`.

---

## Final assessment

The Global Administrator App is **functionally complete for the approved
scope**, and the regression evidence is now broad: the full E2E suite passed
in one run, component and unit tests pass, and the new audit store is proven
live.

This report does **not** claim Phase 9 acceptance. Four decisions in §18
belong to the Product Owner. Phase 10 was not started.
