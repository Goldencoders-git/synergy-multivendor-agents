# Product Owner Decision Record — Administration Finalization Mission

Date: 2026-12-14
Plugin: `synergy-multivendor-agents`
Scope: the six binding decisions in the mission brief, plus the earlier open
items they supersede.

The decisions below are approved and immutable in this mission. Each row states
where it is enforced (UI, API, storage) and its honest state.

---

## 1. Binding decisions

| ID | Decision | Enforced in | State |
| --- | --- | --- | --- |
| PO-ADMIN-01 | The site administrator has comprehensive administrative control through the unified WordPress administration application; a capability that exists only in the backend is not complete | UI + API + authorization + persistence | **Implemented for the approved scope** — customers, representatives, enrollment status, agreements, templates, settlement batch creation, Business Manager bindings and escalations are now in the app (see §3) |
| PO-ADMIN-02 | Representative defaults are manageable from the administration application, with an explicit persistence and precedence model | `RepresentativeDefaults`, `POST /sma-admin/v1/ecosystem/settings/representative-defaults`, Settings screen | **Implemented** |
| PO-SETTLEMENT-01 | Settlement is enabled and testable in development and test; mock/sandbox execution only; no real transfer | Module allow-list, Modules screen, `TestPaymentAdapter`, Settlement screen | **Implemented** (module switch and draft batch creation UI); approval and payment stay separate steps |
| PO-WITHDRAWAL-01 | Withdraw amount and ownership are immutable; the administrator decides approve/reject only; history is preserved | `AdminRestApi::update_withdraw`, `apply_withdraw_decision`, Withdraws screen | **Implemented** |
| PO-ADMIN-NAV-01 | One administration entry point, `page=synergy-systems`; the `page=sma-admin` route must not be a second application or menu entry; the CSS hiding workaround is removed | `AdminAppAssets`, `RepresentativeAdmin` | **Implemented** |
| PO-LEGACY-01 | The obsolete legacy administration UI is retired; required backend stays | `RepresentativeAdmin`, `templates/admin/`, `AdminAppAssets` | **Implemented for the menu and screens**; see the retirement report for the files kept and why |

---

## 2. Precedence model for representative defaults (PO-ADMIN-02)

Highest precedence first:

1. **Representative override** — keyed by user id.
2. **Business (Principal) default** — keyed by principal id.
3. **System default** — one layer for the whole site.

Rules:

* An empty field means "not set", so the next layer answers.
* The system layer is complete after a write: an omitted field becomes empty.
* A principal or representative layer with no value is **removed**, which means
  "inherit".
* A default is used only when a **new** record is created. No code path rewrites
  an existing representative. The class has no user-meta and no post-meta write,
  and a unit test pins that.
* Storage is one option, `sma_representative_defaults`, so a layer write is
  atomic. The legacy option `synergy_representative_setting` is read as the seed
  of the system layer and is never written by the new model.
* Every write is recorded as `defaults.updated` in the administration audit.

Accepted commission types: `fixed`, `percent`, `percentage`, `flat`. These are
the vocabularies the existing stores already use.

---

## 3. Approved and binding decisions (OD-M1 … OD-M6)

These six items were open questions in the 2026-12-14 record. The Product Owner
approved them for the gap-closure mission. They are now **binding** and are not
open questions. Each row states the approved decision and its honest state.

| ID | Approved decision | Implemented in | State |
| --- | --- | --- | --- |
| OD-M1 | An administrator may **create and edit a representative** (WP user + representative role + profile fields). No password is accepted or returned; WordPress sends the account notification. | `AdminUserApi::create_representative` / `update_representative`, Representatives screen (Add representative, Edit) | **Implemented** |
| OD-M2 | An administrator may **change an existing marketer or affiliate enrollment status** (pending, active, suspended, terminated). Enrollment creation, parent change and level change stay with the participant services. | `AdminUserApi::update_enrollment_status`, Marketers/Affiliates status control | **Implemented for status only** (approved scope) |
| OD-M3 | An administrator may **create an agreement record** and **change its status**, and may store **agreement templates**. Every change appends history and is audited. The participant panel keeps its own authority. | `AdminUserApi::create_agreement` / `change_agreement_status` / `save_template`, Agreements screen | **Implemented** |
| OD-M4 | The app may expose **customer administration** for customer accounts: list, create and edit profile fields and account status. No password is set or shown. | `AdminUserApi` customer routes, Customers screen | **Implemented** |
| OD-M5 | The app may expose **settlement batch creation** as a **draft** batch from eligible obligations. Approval, payment and dispatch stay separate later steps. | `CommercialRestController::create_batch` (existing), Settlement screen create dialog, `createSettlementBatch` | **Implemented** |
| OD-M6 | A settlement **payment may be dispatched only through the isolated test adapter** in test/development. No real transfer is authorized. | `TestPaymentAdapter`, Settlement screen, existing payment lifecycle | **Implemented as sandbox only**; no real provider is wired |

No item above authorizes a real financial transfer. Approval is never treated as
execution. The sandbox adapter is the only wired payment path.

---

## 4. Decisions from earlier missions that this mission changes

| Old item | New state |
| --- | --- |
| OD-L6 "defaults stay read-only" | **Superseded** by PO-ADMIN-02. Defaults are writable per layer. |
| OD-L7 "settlement stays out of the module allow-list" | **Superseded** by PO-SETTLEMENT-01. `settlements` is a supported switch. |
| OD-L3 "withdraw edit validates the owner's balance" | **Superseded** by PO-WITHDRAWAL-01. There is no amount edit at all. |
| "Menu row hidden with CSS" | **Superseded** by PO-ADMIN-NAV-01. The row is gone; the old URL redirects. |
| OD-11 "keep both menu rows until W1" | **Closed**. One entry point. |

---

## 5. Governance rules held in this mission

* No Git command was run.
* The three PowerShell helper files were not touched.
* No new dependency, browser, framework or service was added.
* No real financial transfer, payment dispatch to a provider, or blockchain
  operation was performed.
* Every changed file was backed up before the change, with a SHA-256 manifest
  (see the final report §17).
* No test was skipped, weakened or made to pass by changing expected behaviour.

---

## 6. Addendum — 2026-12-15: In-product documentation and role-based Help Center

All earlier PO decisions remain binding. The documentation addendum adds no new
PO decision. It implements the Help Center described in the addendum brief and
keeps the earlier gaps open (see the final report §13 and §23).

* No new dependency, browser, framework or service was added.
* No real financial operation was performed; sandbox only.
* No Git command was run; the PowerShell helper files were not touched.
* Approval of a decision was never treated as execution.
* The Help Center documents only implemented behaviour. The administrator guide
  was updated in the gap-closure mission to describe the new operations
  (representative creation/edit, enrollment status, customer administration,
  agreement creation/templates/status, settlement batch creation, Business
  Manager binding and escalations).
* The Principal / Business Manager guide **is delivered** in the gap-closure
  mission, together with the durable manager binding and the read-only panel.
  This does not change any earlier decision.

## 7. Gap-closure mission decisions (2026-12-15)

These decisions were made inside the approved mission scope. They add no new
Product Owner question.

| ID | Decision | Reason |
| --- | --- | --- |
| GC-1 | A Principal / Business Manager identity is an **explicit durable binding** of a non-administrator user to one Principal, stored in option `sma_principal_managers`. It is never inferred from a WordPress role, a request parameter or a Representative record. | An inferred identity would be a privilege escalation. |
| GC-2 | An Administrator account is **refused** as a Business Manager binding. Administrator Principal access keeps its separate explicit association. | Keeps the two authority models distinct. |
| GC-3 | A user bound to more than one Principal **fails closed** as ambiguous. | One manager panel must have one scope. |
| GC-4 | The Principal panel is **read-only** and lives on separate routes under `sma-commercial/v1/portal/principal/*`. Changes outside its authority go through **escalation requests** stored in option `sma_principal_escalations`. | Keeps the accepted `PortalRestController` route contract intact and prevents hidden writes. |
| GC-5 | The Principal panel sections are `dashboard, subordinates, agreements, customers, commissions, escalations, help`. The server decides the list per request. | The client never decides scope. |
| GC-6 | The administrator agreement status vocabulary is `draft, active, suspended, expired, terminated`; template status is `draft, approved`. | Matches the existing agreement vocabulary; no new vocabulary was invented. |
| GC-7 | Settlement batch creation always produces a persisted batch: `draft` when members join, `cancelled` with reason `no_eligible_members` when none join. | Never an empty active batch, never a silent refusal. |

Evidence: `docs/reports/final-product-gap-closure-and-release-readiness-report.md`,
`docs/reports/role-based-e2e-coverage-matrix.md` §7, and
`docs/reports/evidence/help-center-2026-12-15/`.
