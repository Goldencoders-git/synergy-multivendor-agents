# Independent Product Audit — Findings Register

Date: 2026-12-14
Plugin: `synergy-multivendor-agents`
Method: code reading of every application area, live browser checks through the
Cypress/Electron suites, and the REST contracts. Every finding states how it
was observed. Findings that need a product decision are marked **PO**.

Severity: **S1** blocks a stated product goal · **S2** important gap · **S3**
quality or maintenance risk.

---

## 1. Summary

| Severity | Count |
| --- | --- |
| S1 | 6 |
| S2 | 7 |
| S3 | 6 |

The application is coherent where it is implemented: reads are server-paged and
server-authorized, mutations are whitelisted, and the administration audit is
append-only. The main gap is **breadth of administrative control**: several
entities are read-only in the app while the backend can write them, and one
whole actor (the customer) has no administration surface.

---

## 2. Findings

### AUD-01 — Administrators cannot create or edit a representative — S1 — **PO**

* Module: Representatives. Role: Site Administrator.
* Location: `frontend-admin/src/features/Representatives.jsx`, `AdminRestApi`
  (no user-write route).
* Current: the list and the detail are read-only projections. There is no
  create, no edit of representative settings, no role change.
* Expected: PO-ADMIN-01 requires create/define/configure/edit.
* Evidence: the RTK slice has `listRepresentatives` and `fetchRepresentative`
  only; `AdminRestApi::register_routes()` has no user-write route.
* Resolution: add `POST /representatives` and `POST /representatives/{id}` with
  an approved account-creation contract (OD-M1).
* Authorization: needs PO approval for the account contract.

### AUD-02 — Marketers and affiliates are read-only — S1 — **PO**

* Location: `Marketers.jsx`, `Affiliates.jsx`, `EcosystemAdminApi::marketers()`,
  `affiliates()`.
* Current: two list projections, no write.
* Expected: PO-ADMIN-01 "view, create, define, configure, edit, manage".
* Evidence: neither feature imports an RTK mutation; the controller has no POST.
* Resolution: enrollment + agreement write routes with the existing services
  (OD-M2).

### AUD-03 — Agreements cannot be created or edited in the app — S1 — **PO**

* Location: `Agreements.jsx`, `EcosystemAdminApi::agreements()`.
* Current: read-only list across three categories.
* Expected: manage commercial relationships (PO-ADMIN-01).
* Backend exists: `sma-commercial/v1/{representatives,affiliates,marketers}/agreements`
  (participant-scoped). An admin surface needs an explicit decision (OD-M3).

### AUD-04 — Settlement batches cannot be created in the app — S2 — **PO**

* Location: `Settlement.jsx`.
* Current: the screen lists existing batches and runs the lifecycle actions
  (calculate, reserve, finalize, approve, reject, cancel, retry, reconcile,
  hold/release, payment steps). It has no "create batch from eligible
  obligations".
* Backend: `POST /sma-commercial/v1/settlement/batches` exists.
* Effect: the Settlement module is testable only if a batch already exists.
* Resolution: add the create step after a PO decision on how eligible
  obligations are selected (OD-M5).

### AUD-05 — No customer or general user administration — S1 — **PO**

* Location: none.
* Current: no screen lists customers or ordinary WordPress users; no route
  reads them.
* Expected: PO-ADMIN-01 lists "Customers and relevant user records".
* Resolution: a scoped customer read model first, then writes after a decision
  (OD-M4).

### AUD-06 — A representative's own settings are not editable by the
administrator — S1 — **PO**

* Location: `Representatives.jsx` detail.
* Current: the detail shows commission/product data; it cannot change the
  representative's own values. The new defaults model stores overrides, but no
  screen writes a representative layer (the Settings screen writes it by id).
* Expected: "User-specific settings and defaults" (PO-ADMIN-01, PO-ADMIN-02).
* Resolution: a settings panel on the representative detail that writes the
  representative override layer (API already exists).
* **Status 2026-12-14 — fixed.** `RepresentativeDetail` now renders a
  `RepresentativeDefaultsPanel`: it reads the `representatives[<id>]` layer
  from `GET /ecosystem/settings`, saves it through
  `POST /ecosystem/settings/representative-defaults` with
  `scope=representatives`, and offers "Remove override". The note states the
  approved rule: a default applies to new records only. Evidence: component
  test `representatives-jest` ("the settings panel writes the representative
  override layer"), E2E 24.

### AUD-07 — Decide-reason and decision history are stored but not shown — S2

* Location: `Withdraws.jsx`.
* Current: the dialog writes a reason; the list does not show it, and no detail
  view shows the decision history.
* Expected: "Rejection reason, where applicable" and "Full status history"
  (PO-WITHDRAWAL-01) should be visible to the operator.
* Evidence: `representative_withdraw_decision_reason`, `_decided_by`,
  `_decided_at` are written by `apply_withdraw_decision`; the list columns are
  id, date, user, amount, status, description, actions.
* Resolution: add the fields to the list endpoint and a compact history panel.
* **Status 2026-12-14 — fixed.** `withdraw_row()` now returns `decision`
  (reason, deciding administrator, time) and `history` (status-change events
  read from the append-only `sma_admin_audit` through a new `entity_id` filter
  in `AdminAudit::query()`). The list shows a **Decision reason** column; a
  **History** action opens a dialog with the stored decision and the status
  history. `DataTable` now keeps far columns rendered (`columnBufferPx`), so
  the actions column of wide RTL tables is reachable. Evidence: component
  tests `withdraws-dialog` and `withdraws-jest`, E2E 24, unit
  `run-admin-withdraw-edit.php` (24/24).

### AUD-08 — Defaults override target is typed as a raw id — S2

* Location: `Settings.jsx`.
* Current: the operator types a business or user id. A wrong id writes a real
  override to the wrong layer.
* Expected: choose from a real list.
* Resolution: replace the field with a searchable select backed by the existing
  principals and representatives reads.

### AUD-09 — Retired list-table classes remain loaded — S3

* Location: `src/RepresentativeList.php`, `RepresentativeVerifyList.php`,
  `RepresentativeWithdrawList.php`, `Plugin::includes()`.
* Current: unreferenced by any page, still loaded on every request.
* Resolution: delete the classes and their includes, and retire the three
  security test suites that pin them, in one change.

### AUD-10 — `get_waiting_representatives()` is unused — S3

* Location: `RepresentativeAdmin::get_waiting_representatives()`.
* Current: the menu badge that used it is retired.
* Resolution: keep if the number is useful for a dashboard tile, else remove.

### AUD-11 — No E2E coverage for Principal manager, Marketer, Affiliate,
Customer — S1

* Location: `cypress/e2e/`.
* Current: the suite covers the administrator, the representative portal and the
  client portal. There is no browser test for a Principal manager, a marketer, an
  affiliate, or a customer order.
* Expected: the mission requires one coverage row per actor.
* Evidence: the coverage matrix lists these rows as **not covered**.
* Resolution: fixtures per role + one spec per actor, added incrementally. The
  existing portal specs (17) are the pattern.
* **Status 2026-12-14 — partly fixed.** Marketer: fixture `sma_e2e_marketer`
  (active marketer profile supervised by the mapped representative + one active
  marketers agreement) and spec 25 (portal renders the marketer role, principal
  and marketer sections; anonymous context refused). Principal manager,
  Affiliate and customer order creation stay open: the plugin has no
  manager panel, no affiliate panel, and no order-creation screen
  (see `role-based-e2e-coverage-matrix.md`).

### AUD-12 — Settlement and financial writes were never exercised live — S2

* Location: settlement and financial routes.
* Current: unit and contract tests only. No live batch lifecycle was run,
  because no batch exists and creating one is not authorized (AUD-04).
* Effect: the "testable" part of PO-SETTLEMENT-01 is proven for the module
  switch and the read screen, not for a full batch lifecycle.

### AUD-13 — The API namespace still says `sma-admin` — S3

* Location: all REST routes.
* Current: the page is `synergy-systems`; the API namespace is `sma-admin/v1`.
* Assessment: correct choice. Renaming would break stored clients and the
  contract suites. Documented, not a defect.

### AUD-14 — Direct URL to a retired page shows the WordPress 403 screen — S3

* Location: `admin.php?page=representatives` and the two siblings.
* Current: 403, as intended by PO-LEGACY-01 (no second screen).
* Assessment: acceptable. The menu is the only discoverable path and the app
  owns the workflows.

### AUD-15 — Notifications are delivered under the administrator's identity
without a preview of the audience — S3

* Location: `NotificationBulk.jsx`.
* Current: the bulk screen sends to a segment. The number of recipients is not
  shown before the confirmed send.
* Resolution: show the resolved recipient count in the confirmation.

### AUD-16 — No pagination on the ecosystem agreement projection beyond the
page cap — S3

* Location: `EcosystemAdminApi::agreements()`.
* Current: paged with a hard cap; the UI pages.
* Assessment: fine for current volume, watch at scale.

### AUD-17 — Product write route is narrow — S3

* Location: `ProductsPage.jsx`, `AdminRestApi::update_product`.
* Current: category commission fields only, not product CRUD.
* Expected by PO-ADMIN-01: "Products and commercial configurations". Partly met.

### AUD-18 — Verification document privacy is enforced by URL, not by token — S2

* Location: verification detail.
* Current: documents are served through the admin capability gate; no signed
  URL. A logged-in administrator can open any document (intended). A
  non-administrator is refused.
* Assessment: acceptable; record the rule in the security section.

### AUD-19 — Audit coverage statement is a static note — S3

* Location: `Audit.jsx`, `EcosystemAdminApi::audit()` coverage block.
* Current: the coverage flags are hard-coded booleans. They describe what the
  code records, but nothing verifies it at runtime.
* Resolution: derive the flags from the recorded event families.

---

## 3. What was checked and found sound

| Area | Evidence |
| --- | --- |
| Admin routes are capability-gated | `require_admin` on every route; E2E 01 and 20 refuse a non-admin |
| Withdraw decisions are admin-only and immutable | E2E 12 (anonymous, amount, owner, unknown id), unit 20/20 |
| Principal isolation | E2E 13 (forged Principal key rejected server-side) |
| Server-side paging | Every collection route has page/per_page caps |
| Status vocabularies are closed | 1..4 withdraw statuses, settlement status map |
| Audit is append-only | `AdminAudit` has no update/delete; unit test pins it |
| Locale drives direction | E2E 21, both directions |
| No horizontal overflow on the app pages | E2E 20 at 1280 and 390 px |
| Both bundles build without warnings | `npm run build` |
| i18n parity | 535 keys in `en.json` and 535 in `fa.json` |

---

## 4. Recommended order

1. AUD-01 + AUD-06 (create/edit representative, its settings) — the largest
   stated gap.
2. AUD-04 (settlement batch creation) — makes PO-SETTLEMENT-01 fully testable.
3. AUD-07 (decision history in the UI) — completes PO-WITHDRAWAL-01.
4. AUD-02, AUD-03, AUD-05 — breadth, each needs a PO decision first.
5. AUD-11 (role E2E) — grows with each of the above.
6. S3 items in one cleanup change.
