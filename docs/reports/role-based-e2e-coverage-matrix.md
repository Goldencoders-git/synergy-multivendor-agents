# Role-Based E2E Coverage Matrix

Date: 2026-12-16 (product audit mission; supersedes the 2026-12-15 matrix)
Updated: 2026-12-25 (Final Release Readiness workstream; see §15; ADM-37 remediated, totals updated). Prior: 2026-12-24 (WP10-4 final RC review; see §14; totals unchanged, no new browser run). 2026-12-24 (WP10-3 corrective side phase; see §13; ADM-38 remediated); 2026-12-22 (WP10-2 regression-coverage completion; see §11). Phase 9
evidence and earlier records are preserved.
Plugin: `synergy-multivendor-agents`

Browser suites: `cypress/e2e/*.spec.cy.js` (Electron). Component suites:
`cypress/components/*.cy.jsx`. PHP suites: `tests/unit/run-*.php` and
`tests/security-phase1-static.php`. Evidence:
`docs/reports/evidence/product-audit-2026-12-16/`.

Coverage states used below:

* **PASS** — a browser test exists and passed in the final recorded run.
* **FAIL** — a browser test exists and failed in the final recorded run.
* **PARTIAL** — a browser test covers part of the workflow; the missing side
  is named in the gap column.
* **DEFECT** — the audit verified a product behaviour that does not meet the
  intended behaviour; no fix is in this mission's approved scope.
* **NOT COVERED** — no browser test (a unit or API test may exist; it is named
  in the gap column but does not make the row PASS).
* **BLOCKED** — the scenario needs a decision or a dependency that does not
  exist.
* **N/A** — does not apply, with the reason.

A passing API, component or PHP unit test does **not** make a row PASS.

---

## 1. Product-wide coverage summary

The final E2E run result is in section 9. The totals below count the rows of
this matrix (not tests):

| Status | Rows |
| --- | --- |
| PASS (browser) | 81 (after Final Release Readiness workstream 2026-12-25: ADM-37 remediated; see §15) |
| PASS (unit or static only, not E2E) | 2 |
| PARTIAL (browser covers part of the workflow) | 0 |
| DEFECT | 0 (ADM-37 remediated 2026-12-25; see §15) |
| NOT COVERED (browser) | 1 (SYS-06 component suite is not a browser row) |
| BLOCKED | 1 (DKN-02 Dokan absent) |
| N/A | 1 (SYS-09 runtime availability row) |
| **Total** | **86** |

No percentage is given. A percentage would hide the difference between a
positive flow, a refusal check and a unit-only check. Read the rows.

---

## 2. Actor coverage overview

| Actor | Browser coverage (final code state) | Main specs |
| --- | --- | --- |
| Site Administrator | Broad: navigation, auth, list/detail, withdrawals, products, principals, agreements, customers, marketing roles, settlement boundaries, defaults, notifications, audit, reports, help, RTL, 1280/390 px | 00–14, 18, 20–24, 26, 27, 29, 30 |
| Principal / Business Manager | Panel, escalation submit and resolved state, guide, refusals | 27, 29, 30 |
| Representative | Portal sections, portal withdrawals, legacy links and base legacy pages, guide, language toggle, API refusals; legacy withdraw pages retired (PASS, REP-06) | 17, 26, 28, 30, 31, 32, 33 |
| Marketer | Portal sections, orders, guide, language toggle, no legacy links, API refusals | 25, 28, 30, 31 |
| Affiliate | Portal sections, affiliations, guide, suspension cross-role, API refusals inc. client routes | 26, 28, 29, 30 |
| Customer | Client portal own orders + help, language toggle, admin customer management | 17, 26, 27, 28 |
| Dokan (optional) | Present and absent fallbacks only | 15, 16 |

---

## 3. Site Administrator — feature matrix

| ID | Area / feature | Rule or decision | Actor(s) | Scenario (positive / negative) | Cross-role dependency | Spec / test ref | Result | Status | Gap or reason |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| ADM-01 | Navigation | PO-ADMIN-NAV-01 | Admin | One entry point, other plugin menus kept, retired slug redirect, retired pages refused, unknown route redirect, reload keeps route | — | 00 | PASS | PASS | — |
| ADM-02 | Access | Admin app only for `manage_options` | Admin, anonymous, non-admin | Non-admin sees no app; anonymous gets login screen; direct API refused | — | 00, 01, 20 | PASS | PASS | — |
| ADM-03 | Dashboard | Real aggregate data | Admin | Counts match backend | — | 23 | PASS | PASS | — |
| ADM-04 | Representatives | List, search, paging, detail | Admin | Rows render, search narrows, detail drawer shows real data | — | 02, 04 | PASS | PASS | — |
| ADM-05 | Representatives | UI create and edit | Admin | Create through dialog; edit display name; duplicate login 409; non-representative id 404 | — | 27, 29 | PASS | PASS | — |
| ADM-06 | Verifications | Approve / reject | Admin | Approve personal and reject address through the real queue, kind switch and confirm dialog; stored status changes | Representative sees decisions and resubmits | 05, 37 | PASS | PASS | Resubmission after rejection covered in spec 37; rejected status is the existing correction-request status |
| ADM-07 | Withdraws | List, filter, decision dialog | Admin | Rows render, filter narrows, status write 1..4 | User submission not tested | 02, 06, 12 | PASS | PASS | — |
| ADM-08 | Withdraws | Invalid, immutable amount/owner, unknown id | Admin | 400 immutable / out-of-range, 404 unknown | — | 12 | PASS | PASS | — |
| ADM-09 | Withdraws | Repeated decision | PO-WITHDRAWAL-01 | Same status twice → 409 `sma_admin_rest_withdraw_no_change`, stored status unchanged | — | 29 | PASS | PASS | — |
| ADM-10 | Withdraws | Decision reason and history dialog | PO-WITHDRAWAL-01 | Reason column and stored history shown | — | 24 | PASS | PASS | — |
| ADM-11 | Products | List/search, category commission write | — | Rows render, commission saved | — | 08, 02 | PASS | PASS | Product price/stock edit and bot-flag writes were remediated under WP10-3-D01 (row ADM-38, corrective side phase 2026-12-23/24); list/search and commission write are not affected |
| ADM-12 | Principals | List, context switch, forged key | Admin | Context changes view; forged key refused server-side | — | 13 | PASS | PASS | — |
| ADM-13 | Principals | Business Manager bind / revoke, admin refused | PO-ADMIN-01/02 | Bind by API, admin account refused `manager_is_admin`, bound manager listed | Manager user needed | 27 | PASS | PASS | — |
| ADM-14 | Principals | Escalation list and resolve | PO-ADMIN-01/02 | Admin resolves through UI; resolved list shows the escalation | Manager submits; manager sees resolved | 29 | PASS | PASS | — |
| ADM-15 | Affiliates | Enrollment status change UI | OD-M2 | Status select writes `suspended`, API restores `active` | Suspended affiliate portal check | 29 | PASS | PASS | — |
| ADM-16 | Marketers | Enrollment status change | OD-M2 | Admin suspends a Marketer from the real UI status control, portal access is removed, Active restores it, persisted after reload; pending and terminated also change through the UI, portal access follows, profile/history preserved after reload and reauthentication (spec 43); invalid status 400; non-admin 403; guest 401 | Marketer portal, guest | 36, 43 | PASS | PASS | WP10-2-D02 observation: the admin route writes status directly for every OD-M2 status and does not use the enrollment service transition map or append profile history. Existing parent/level/history are preserved. PO decision requested; no semantics invented |
| ADM-17 | Agreements | Browse, templates, create, status | PO-AGREEMENT-01 | Rows render, template saved, agreement created, status changed | — | 22, 27 | PASS | PASS | — |
| ADM-18 | Customers | List, create, edit | PO-CUSTOMER-01 | Created and edited in UI; no password field | Customer portal not linked | 27 | PASS | PASS | — |
| ADM-19 | Commissions | Orders and obligations read model | — | Rows render with real sums | — | 02, 22 | PASS | PASS | — |
| ADM-20 | Commissions | Category settings write | — | Saved and re-read | — | 02 | PASS | PASS | — |
| ADM-21 | Settlement | Screen, module switch, batch list | PO-SETTLEMENT-01 | Empty state or list; enable → 200 → restore | — | 24 | PASS | PASS | — |
| ADM-22 | Settlement | Create draft batch via UI | PO-SETTLEMENT-01 | Dialog has no amount field; server creates batch | — | 27 | PASS | PASS | — |
| ADM-23 | Settlement | Creation idempotency and refusals | PO-BATCH-01 | Same key → `already_created` same batch; unknown beneficiary refused; non-ready approve/dispatch refused typed; stored batch stays draft/cancelled; unknown batch approve/dispatch refused; no amount on batch | — | 29 | PASS | PASS | — |
| ADM-24 | Settlement | Full batch lifecycle (calculate → ready → approve → dispatch → paid) | PO-SETTLEMENT-01 | Browser lifecycle with sandbox adapter: draft → calculated → reserved → ready → approved → paid; confirmed failure → retry → paid; timeout → pending → reconciliation required; idempotent create/dispatch replays; eligibility and non-action for terminal states; draft batch cancel through the UI (released, terminal, re-eligible, idempotent replay); ready batch reject through the documented API with a durable reason (422 empty reason, released, history `rejected:<reason>`, repeated reject refused); guest 401 / Representative 403 on reject and cancel | — | 39 (`39Success-only`, `39Failure-only`, `39Timeout-only`, `39-settlement-lifecycle`), 41; unit `run-core-financial-p74.php` | PASS (browser, 39 + 41) | PASS | Reject/cancel through the admin UI on a ready_for_approval batch is blocked by WP10-2-D01 (row ADM-37); no real provider used |
| ADM-25 | Adjustments | Post an adjustment | — | Engine validates and posts | — | 02 | PASS | PASS | — |
| ADM-26 | Defaults | Precedence, system write, invalid value, overrides | — | Three layers; persisted; 400 on bad value; rep override writes | — | 24 | PASS | PASS | — |
| ADM-27 | Notifications | List, detail, retry, settings, bulk, analytics | — | Rows/actions work; screens render | — | 14, 18 | PASS | PASS | — |
| ADM-28 | Audit | Merged trail with `source` | — | Rows with source | — | 22 | PASS | PASS | — |
| ADM-29 | Modules | Switch five commercial modules incl. settlement | — | Saved and re-read | — | 02, 24 | PASS | PASS | — |
| ADM-30 | Reports | Charts and CSV | — | Renders with real data | — | 20 | PASS | PASS | — |
| ADM-31 | Localization | Persian RTL / English LTR | — | Direction and labels follow locale | — | 14, 21 | PASS | PASS | — |
| ADM-32 | Visual | 18 screens at 1280 px, 3 at 390 px | — | No overflow, no console error | — | 20 | PASS | PASS | — |
| ADM-33 | Assets | Lazy chunks | — | Every chunk 200 | — | 11 | PASS | PASS | — |
| ADM-34 | Help Center | Admin guide 13 chapters / 36 topics, search, links | — | Guide opens, search narrows, empty state, links navigate | — | 26, 30 | PASS | PASS | — |
| ADM-35 | Help Center | Refusal of non-admin and anonymous help routes | — | 401/403, no chapters | — | 26 | PASS | PASS | — |
| ADM-36 | Representatives | Settings override scope | — | POST `scope=representatives` with user id | — | 24 | PASS | PASS | — |
| ADM-37 | Settlement reject/cancel UI (WP10-2-D01) — remediated 2026-12-25 | Ready-for-approval batch: UI offers no Cancel batch; Reject requires a reason, posts `{reason}`, records actor/reason/history, releases the obligation and refuses execution; draft cancel via UI releases the obligation and is terminal; batch items/amounts immutable | PO-SETTLEMENT-01, PO-BATCH-01 | Browser (spec 41, attempt 3): draft cancel through UI; ready batch: no cancel offered, empty reason refused, reject records reason/actor/history and releases obligation, execution refused | Admin, API | 41 | PASS (browser) | PASS | Fixed in Final Release Readiness workstream (D-01); Spec 41 4/4 pass on attempt 3 after fixing a test-call bug |
| ADM-38 | Products — write endpoints (WP10-3-D01, remediated) | Admin product price/sale/stock edit and bot-flag toggle call GET `/synergy/v1/updateproduct` and `/synergy/v1/updateproductbybot`; fixed in corrective side phase 2026-12-23/24 (`use stdClass;` plus `get_items()` return-type fix): both return HTTP 200 `{"success":true}` with persisted state; invalid 400/404; guest 401; subscriber 403; forced 500 shows error without false success or state change | WP10-3 observed TypeError at 22-Dec-2026 22:40:13/22:40:24 UTC (documented as HTTP 500; corrective pre-fix reproduction measured HTTP 200 fatal HTML body with write persisted). Corrective evidence: prefix/postfix verification logs, Spec 02 9/9, Specs 03/08 5/5, unit/static gates both runtimes | Admin (capability-gated) | 02 (6 product-write tests + 3 manager tests); corrective evidence `wp10-3-corrective-2026-12-23` | PASS (browser, corrective 2026-12-23/24) | PASS | Fixed in corrective side phase; report `CORRECTIVE-SIDE-PHASE-WP10-3-EXECUTION-REPORT.md`; R-27 closed, R-28 corrected |

---

## 4. Other actors — feature matrix

| ID | Area / feature | Rule or decision | Actor(s) | Scenario (positive / negative) | Cross-role dependency | Spec / test ref | Result | Status | Gap or reason |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| REP-01 | Representative portal | Portal sections and scoped data | Representative | Dashboard, agreements, supervision, financials, notifications, legacy, help; orders absent; principal store shown | Admin/fixture agreement | 28 | PASS | PASS | — |
| REP-02 | Representative portal | Refusal of other actors' routes | Representative | orders/customers/principal/client-help/client-orders 403; admin help/customers refused; no list envelope | — | 28 | PASS | PASS | — |
| REP-03 | Representative portal | Language toggle | Representative | RTL fa → LTR en → RTL fa; guide survives | — | 28 | PASS | PASS | — |
| REP-04 | Representative portal | Help guide and guide link | Representative | Guide loads; en/fa parity; link opens Agreements | — | 26, 28, 30 | PASS | PASS | — |
| REP-05 | Legacy links | PO-LEGACY-01, PO 2026-12-17 | Representative | Two server-built legacy URLs (dashboard, documents); base pages render legacy templates outside portal shell; no retired withdraw link | — | 31 | PASS | PASS | — |
| REP-06 | Legacy withdraw pages retired | PO 2026-12-17 | Representative, Marketer | Three legacy withdraw pages, templates, handlers and endpoints removed; old URLs 302 to portal withdrawals section; Marketer gets no section and 403 | — | 31, 32; static RETIRE-WD, unit retirement case | PASS | PASS | — |
| REP-07 | Representative portal | Principal panel refusal | Representative | Principal routes 403 | — | 27 | PASS | PASS | — |
| REP-08 | Representative withdrawals in portal | PO 2026-12-17 | Representative, Admin | Submit request in portal; list own requests, statuses, archive, decision reason and history; admin approve one and reject another with a reason through the REAL admin dialog (#/withdraws); dialog has no amount/owner control; immutable amount/owner; over-balance/owner injection refused; cross-Representative isolation; role refusal | — | 32 (portal + admin REST), 33 (real admin dialog), 06 (admin list) | PASS | PASS | — |
| REP-09 | Representative verification documents | Upload and view own documents, status and decisions | Representative, Admin | Submit personal and address documents through the real portal form; own file download only; invalid .txt refused 400 without changing stored state; unknown index 404; manipulated target id 400; other Representative 404/400; Marketer and Admin 403; guest 401; admin approves/rejects; Representative sees تأیید شده/رد شده and resubmits | Admin review queue | 37; unit `run-representative-verify-form-security.php` | PASS | PASS | Correction request is the existing rejected status; no new document kind or rule added |
| REP-10 | Representative own-settings isolation | Cannot read another representative | Representative, Guest | Signed-in Representative refused (403) on Representatives list/own/other and settings read; refused (403) on defaults writes (own, other, system); no layer payload leaked; stored layers/records unchanged by re-read; own portal context and financials return only the authenticated identity when foreign user ids are supplied; guest 401 | — | 44; unit `run-representative-defaults.php` | PASS (browser, 44) | PASS | WP10-2-A01 ambiguity: REP-10 has a one-line definition and no Representative-facing own-settings endpoint exists; the nearest authorised admin surface and portal self-scoping are covered. PO decision requested on the intended endpoint/behaviour |
| PRN-01 | Principal panel | Manager panel and scope | Principal manager | Principal role, 6 sections, counts, store shown | Manager binding fixture | 27 | PASS | PASS | — |
| PRN-02 | Principal escalation | Submit, list, see resolved | Principal manager | Submit via API; listed; after admin resolve shows resolved | Admin resolves | 27, 29 | PASS | PASS | — |
| PRN-03 | Principal help | Principal guide and guide link | Principal manager | Guide loads; en/fa parity; link opens Subordinates | — | 27, 30 | PASS | PASS | — |
| PRN-04 | Principal panel | Refusals | Principal manager, anonymous, representative | Anonymous and representative refused on principal routes | — | 27 | PASS | PASS | — |
| MKT-01 | Marketer portal | Portal sections and orders | Marketer | Role, principal, orders; no representative-only sections; guide en/fa; guide link opens Orders | Supervisor rep fixture | 25, 28, 30 | PASS | PASS | — |
| MKT-02 | Marketer portal | Refusals | Marketer, anonymous | Other-actor routes 403; anonymous no context; client-help 403 | — | 25, 28 | PASS | PASS | — |
| MKT-03 | Legacy links | No legacy links for non-representatives | Marketer | `legacy_links` empty, no legacy nav, no withdraw links in HTML | — | 31 | PASS | PASS | — |
| MKT-04 | Marketer Online/Offline self-service | Change own status, persistence, contact route effect, authorization | Marketer, Representative, Affiliate, Guest | Online and Offline through the real portal control; persists after reload and new login; Offline opens customer contact route (200, scoped to assigned/attributed customers only); Online refuses it (403, no contact access); invalid mode and manipulated user_id/marketer_id refused (400); other roles 401/403; supervisor sees status | Supervisor rep fixture | 34; unit `run-p82-portal.php` (`MarketerAccessMode::setOwnMode`); static route pin | PASS | PASS | Semantics established from BIZ-D021, MarketerAccessMode and help content: Offline = scoped contact access, Online = no contact access, default Online is privacy-safe; no change made. Representative setMode has no separate REST/UI control; help-topic filter remains unit-tested (`run-help-center.php`) |
| AFF-01 | Affiliate portal | Enabled sections and own data | Affiliate | Dashboard, agreements, supervision (affiliations table), financials, notifications, guide | Active affiliate fixture | 26, 28, 30 | PASS | PASS | — |
| AFF-02 | Affiliate portal | Client-route refusal | Affiliate | `/portal/client-help` and `/portal/client-orders` refused; no list envelope | — | 28; unit `run-p84-client.php` | PASS | PASS | Fixed defect: `ClientIdentityResolver::resolve()` excluded affiliate enrollments |
| AFF-03 | Affiliate lifecycle | Suspend removes access, restore returns it; pending and terminated in spec 43 | Admin → Affiliate | Suspended: no portal root, context 401/403; restored: portal returns; pending removes portal access; terminated removes it and persists through reload/reauthentication; profile preserved | Admin status write | 29, 43 | PASS | PASS | WP10-2-D02 observation recorded for the admin status route (same as ADM-16) |
| AFF-04 | Affiliate guide | en/fa parity and link | Affiliate | Guide loads; link opens Supervision (affiliations table) | — | 26, 30 | PASS | PASS | — |
| AFF-05 | Affiliate enrollment UI | Status change through UI | Admin | Select suspended, API restore; pending, active, suspended and terminated through the Affiliates screen in spec 43 | — | 29, 43 | PASS | PASS | — |
| CUS-01 | Customer portal | Client portal own orders and help | Customer | Own order rendered; help toggle and `own-orders`; client-help API 200 | Fixture order | 17, 26, 28 | PASS | PASS | — |
| CUS-02 | Customer portal | Language toggle | Customer | RTL fa ↔ LTR en | — | 28 | PASS | PASS | — |
| CUS-03 | Customers admin | List, create, edit | Admin | Created and edited in admin UI | — | 27 | PASS | PASS | — |
| CUS-04 | Customer order creation | Create an order, see commission state; refund, cancel and duplicate events | Customer, Admin | WooCommerce checkout → commission; admin registers the obligation; duplicate completion/update events add no attribution/obligation; real WooCommerce full refund under the Administrator keeps the obligation registered (`refund_observed`, one posted allocation of 25.00, one refund Journal entry); duplicate refund event adds nothing; cancelling an order with an obligation fails closed; cancelling before completion voids the attribution and adds no obligation | Admin commission | 40 (`40-woo-checkout-to-commission.spec.cy.js`), 42 (`42-woo-refund-cancel-duplicate.spec.cy.js`); unit `run-commercial-woo-lifecycle.php` | PASS (browser, 40 + 42) | PASS | Test-only local gateway; duplicate delivery re-fires the real WooCommerce hooks; refund uses real `wc_create_refund` with `refund_payment=false`; no real provider or money movement |
| DKN-01 | Dokan | Vendor notifications when Dokan is active | Admin | Screen renders when active | Vendor fixture | 15 | PASS (skipped when absent) | PASS | Conditional spec |
| DKN-02 | Dokan | Absent fallback | Admin | Graceful absence | — | 16 | 4 pending (Dokan absent) | BLOCKED | Dokan is active on the current site; no isolated without-Dokan copy exists; current Dokan configuration must not change |

---

## 5. Cross-role workflows

| ID | Workflow | Steps covered in the browser | Rule | State | Gap or reason |
| --- | --- | --- | --- | --- | --- |
| X-01 | Affiliate suspension and restore | Admin suspends → affiliate has no portal and context refused → admin restores → affiliate portal returns | OD-M2 | **PASS** (spec 29) | — |
| X-02 | Escalation lifecycle | Manager submits → admin resolves in UI → manager sees resolved status | PO-ADMIN-01/02 | **PASS** (spec 29) | — |
| X-03 | Business Manager binding | Admin binds subscriber through Managers card; bound user resolves as Principal; admin revokes through row button; server list and Principal access removed; unauthorized REST refused | PO-ADMIN-01 | **PASS** (spec 35; prior API checks in spec 27) | Admin UI lists only the site Principal; provider-principal binding remains fixture-seeded (specs 27/29) |
| X-04 | Representative lifecycle | Admin create/edit; standard WordPress invitation; account refused before activation; password-set link activates once; used/invalid link refused; admin creates active representatives agreement; activated Representative reaches portal only and is refused admin routes; legacy links; portal withdrawals | PO-ADMIN-01, PO-LEGACY-01 | **PASS** (specs 27, 28, 29, 31, 32, 33, 38) | No resend-invitation button is exposed in the UI (creation sends the standard WordPress new-user notification); no plaintext password is generated or returned |
| X-05 | Marketer/Affiliate lifecycle | Admin status change (pending, active, suspended, terminated); portal renders for active actors and is refused for inactive actors; access mode self-service permission unchanged; profile/history preserved; cross-kind/role/guest refusals | OD-M2, PO 2026-12-18 | **PASS** (specs 29, 34, 36, 43) | Isolated lifecycle fixture accounts; WP10-2-D02 observation: admin status route writes status directly and does not use the enrollment service transition map or append history (OD-M2 authority). PO decision requested |
| X-06 | Withdrawal lifecycle | Representative portal submission + status/history + real admin decision dialog (approve, reject with reason) + immutability refusals | PO-WITHDRAWAL-01, PO 2026-12-17 | PASS | Dialog and portal flow covered; legacy pages remain retired |
| X-07 | Settlement lifecycle | Create draft batch via UI; typed refusals; idempotent create; settlement screen loads; ready → approve → dispatch → paid; failure → retry → paid; timeout → pending → reconciliation required; draft cancel through UI; ready reject through the documented API with durable reason; idempotent cancel replay; unauthorized/invalid attempts refused; approval/execution separated | PO-SETTLEMENT-01/BATCH-01 | **PASS** (specs 24, 27, 29, 39, 41) | Sandbox outcomes are scripted by the fixture; no real provider used. Ready-batch reject/cancel through the UI was fixed in 2026-12-25 (ADM-37, D-01; Spec 41 4/4) |
| X-08 | Order and commission lifecycle | Customer checkout through the test-only local gateway (order completed, attribution, commission computed); Administrator registers the obligation through the UI (durable Journal posting); full refund, duplicate events, cancel with/without obligation | — | **PASS** (specs 40, 42) | Duplicate delivery re-fires the real Woo hooks; real `wc_create_refund` with `refund_payment=false`; no real payment provider used |
| X-09 | Verification lifecycle | Representative submits personal and address documents in the portal, downloads own file, Administrator approves one and rejects the other, Representative sees decisions and resubmits; cross-role and cross-Representative access refused | PO 2026-12-18 | **PASS** (spec 37; admin queue spec 05) | File validation and ownership enforced server-side; rejected status acts as the correction request (existing model) |
| X-10 | Help Center per role | Each role reads only its own guide; guide links navigate | — | **PASS** (specs 26, 30) | — |

---

## 6. System, security and non-functional matrix

| ID | Area | Scenario | Spec / check | Result | Status | Gap or reason |
| --- | --- | --- | --- | --- | --- | --- |
| SYS-01 | Help localization | All six guides exist in English and Persian with identical structure | 30 | PASS | PASS | — |
| SYS-02 | Help links | Representative, Principal, Marketer, Affiliate guide links open the matching section | 30 | PASS | PASS | — |
| SYS-03 | Responsive | Representative help, Principal escalations, Customer help, Admin help at 390 px | 30 | PASS | PASS | — |
| SYS-04 | Security static | Phase 1 + 1.1 + 1.4 harness | `tests/security-phase1-static.php` | 745 assertions pass (final 2026-12-21 run; route inventory 12 entries: 9 READABLE, 3 CREATABLE) | PASS (static) | Not a browser row |
| SYS-05 | PHP unit | All unit suites | `tests/unit/run-*.php` (46 suites) | 46/46 exit 0 | PASS (unit) | Not a browser row |
| SYS-06 | Component | Admin and portal component suites | `cypress/components/*.cy.jsx` | 38 specs, 256/256 pass, exit 0 (final 2026-12-21 run) | NOT COVERED (browser) | Component suite is not a browser row; see report §11.4 and §18 |
| SYS-07 | Sandbox payment | Test payment adapter, idempotency, failure states | unit `run-core-financial-p74.php`; browser 39 | Unit pass; browser PASS (39: paid, failure → retry, timeout → reconciliation, idempotent replays) | PASS (browser, 39) | Test-only adapter outcomes scripted by the fixture; no real provider |
| SYS-08 | WooCommerce | Order lifecycle to commission; refund, cancel, duplicate events | unit `run-commercial-woo-lifecycle.php`; browser 40, 42 | Unit pass; browser PASS (40 + 42: checkout → attribution → commission → admin registration; refund `refund_observed` with one allocation/Journal entry; duplicate events no-op; cancel fail-closed with obligation; cancel voids without obligation) | PASS (browser, 42) | Test-only local gateway; duplicate events re-fired; `refund_payment=false`; no real provider |
| SYS-09 | WordPress runtime | Site availability during runs | curl + logs | 200 after `.maintenance` natural expiry | N/A | Runtime lock investigated; see report §16 |

---

## 7. Tests added or changed in this mission

| Test file | Change | Scenarios |
| --- | --- | --- |
| `cypress/e2e/28-portal-roles-full-workflows.spec.cy.js` | New | 9 tests: Representative, Affiliate, Marketer and Customer full sections, API refusals, language toggle |
| `cypress/e2e/29-admin-workflows-and-boundaries.spec.cy.js` | New | 9 tests: representative UI create/edit, duplicate/non-rep refusals, affiliate status UI, suspend/restore cross-role, escalation resolve, withdraw 409, settlement idempotency/refusals/transitions, participant boundary |
| `cypress/e2e/30-help-localization-and-responsive.spec.cy.js` | New | 14 tests: six guides en/fa parity, four guide links, four 390 px screens, admin guide chapter/topic counts |
| `cypress/e2e/31-legacy-representative-pages.spec.cy.js` | New | 3 tests: four legacy links and base legacy templates, legacy withdraw endpoints shell-only, Marketer has no legacy links |
| `tests/unit/run-p84-client.php` | Changed | Affiliate identity excluded from the client resolver (12/12) |
| `tests/live/verification-fixture.php` | Changed | `sma_e2e_edit_rep`; withdraw enabled on `sma_e2e_mapped_rep`; `delete` removes `sma_e2e_ui_*`; `sma_e2e_docs_rep` fixture and `reset-docs` (readiness mission) |
| `cypress/e2e/36-marketer-lifecycle-admin.spec.cy.js` | New | 2 tests: admin Marketer suspend/restore, portal access removal, invalid/unauthorized refusals |
| `cypress/e2e/37-representative-documents-workflow.spec.cy.js` | New | 2 tests: portal upload, own-file download, invalid file, cross-user/cross-role refusals, admin approve/reject, resubmission |
| `cypress/e2e/38-representative-onboarding-invitation.spec.cy.js` | New | 2 tests: standard WordPress invitation, pre-activation refusal, one-use password-set link, invalid/used link refusal, portal-only access |
| `cypress/e2e/39Success-only.spec.cy.js` | New | 1 test: draft → calculated → reserved → ready → approved → paid with sandbox adapter; eligibility; idempotent create/dispatch replays |
| `cypress/e2e/39Failure-only.spec.cy.js` | New | 1 test: confirmed failure → payment_failed → bounded retry with the same key → paid; no Journal entry on failure |
| `cypress/e2e/39Timeout-only.spec.cy.js` | New | 1 test: timeout → payment_pending → reconcile refused 409 → reconciliation_required with preserved evidence |
| `cypress/e2e/39-settlement-lifecycle.spec.cy.js` | New | 3 tests: combined success, failure and timeout lifecycle in one spec (same scenarios) |
| `cypress/e2e/40-woo-checkout-to-commission.spec.cy.js` | New | 1 test: customer checkout with the test-only local gateway, completed order, attribution, commission 25 calculated, admin registers the obligation through the UI (Journal posting) |
| `tests/live/settlement-fixture.php` | New | Fixture-owned obligation/affiliate reset, batch verification, test adapter outcome scripting |
| `tests/live/woo-checkout-fixture.php` | New | Fixture product/customer/affiliate, enable/reset of the test-only local gateway, order status proof |
| `tests/live/onboarding-fixture.php` | New | Reset helper and WordPress password-reset link lookup |
| `cypress/e2e/28-portal-roles-full-workflows.spec.cy.js` | Changed | Wait budget 120 s for four sequential REST-refusal chains (no assertion changed) after a full-suite timing failure on the 25 s default |
| `cypress/e2e/41-settlement-reject-cancel.spec.cy.js` | New (WP10-2) | 4 tests: draft cancel through UI (terminal, released, re-eligible, idempotent replay, persistence, immutability, no payment/Journal); ready batch UI cancel/reject probe (WP10-2-D01, fail-closed); ready reject through documented API (422 empty reason, released, history, re-eligible, repeat refused); guest 401 / Representative 403 on reject/cancel |
| `cypress/e2e/42-woo-refund-cancel-duplicate.spec.cy.js` | New (WP10-2) | 3 tests: checkout → register → duplicate completion/update events → real Woo refund → duplicate refund event (one attribution/obligation/allocation/refund Journal; obligation stays registered); cancel with obligation fails closed; cancel without obligation voids attribution |
| `cypress/e2e/43-marketer-affiliate-lifecycle-gaps.spec.cy.js` | New (WP10-2) | 3 tests: isolated Marketer and Affiliate pending/active/suspended/terminated via admin UI, portal removal/restoration, persistence after reload/reauthentication, profile/history preserved, self-service access-mode unchanged; invalid status 400, unknown user 404, same status `changed:false`, non-admin 403, guest 401, identity self-scoped |
| `cypress/e2e/44-representative-own-settings-isolation.spec.cy.js` | New (WP10-2) | 2 tests (REP-10): Representative refused (403) on admin Representatives/settings/defaults reads and writes with no layer leak; stored layers/records unchanged; portal context/financials self-scoped under foreign-id queries; guest 401 |
| `tests/live/woo-checkout-fixture.php` | Changed (WP10-2) | Added `inspect`, `new-completed`, `new-pending`, `cancel`, `update-order`, `redeliver-completed`, `refund`, `redeliver-refund`; reset continues to delete only fixture-owned recorded orders |
| `tests/live/lifecycle-fixture.php` | New (WP10-2) | Isolated `sma_e2e_life_mkt` / `sma_e2e_life_aff` seed, `inspect`, `reset`; fixture-owned affiliate agreement with the existing fixture vendor for Principal resolution; shared fixture accounts untouched |
| `cypress/e2e/02-manager-flows.spec.cy.js` | Changed (corrective side phase 2026-12-23/24) | Replaced two request-URL-only product tests with 6 product-write tests asserting method/URL/params, HTTP status, JSON body, persisted state, forced-500 no false success, guest 401/subscriber 403, invalid 400/404 without persistence; 3 manager tests unchanged |
| `tests/live/product-write-fixture.php` | New (corrective side phase 2026-12-23/24) | Deterministic marker-owned product fixture (`seed`, `inspect`, `reset`) + fixture subscriber viewer + separate temporary probe admin (`probe-admin-seed`, `probe-admin-reset`); cleanup removes only fixture records |

## 8. Unit-only and unverified items (not E2E-covered)

| Item | Unit / API evidence | Missing browser coverage |
| --- | --- | --- |
| Settlement real payment-provider dispatch | `run-core-financial-p74.php`, specs 39 and 41 (test-only adapter: approve/dispatch/retry/reconcile/reject/cancel) | Real payment provider (safety boundary: no real provider or credentials used). Ready-batch reject/cancel through the admin UI is a recorded defect (WP10-2-D01, ADM-37) |
| Support-to-WooCommerce downgrade safety | `run-commercial-woo-lifecycle.php` | — (not a browser surface) |

Closed by WP10-2 (previously listed here): settlement reject/cancel missing
browser branches (spec 41; UI defect ADM-37); WooCommerce refund/cancel and
duplicate/idempotency (spec 42); Marketer/Affiliate pending and terminated
lifecycle (spec 43); REP-10 own-settings isolation (spec 44; ambiguity
WP10-2-A01). Older rows removed as covered: Representative withdraw
submission (spec 32), Representative document upload (spec 37), Marketer
Offline flag (spec 34).

## 9. Final E2E run record

See `docs/reports/comprehensive-product-audit-and-e2e-coverage-report.md` §11
for the exact command, invocation split, spec list and per-spec counts of the
final run on the final code state.

Final completion mission run (2026-12-18, current code state, after Marketer
Online/Offline self-service and spec 35 were added): 32 product specs,
167 tests, 163 passing, 0 failing, 4 pending (spec 16, Dokan absent
condition), 0 skipped, exit code 0. Executed as two invocations because the
Windows Cypress CLI did not include the last three spec files in one long
comma list: invocation 1 ran 29 specs (00-32) with 160 tests, 156 passing,
4 pending, exit 0, 47:12; invocation 2 ran specs 33, 34 and 35 with 7 tests,
7 passing, exit 0, 06:29. Component suite: 38 specs, 256/256 pass, exit 0;
unit suites 46/46 exit 0; static harness 739 assertions pass (see report
§19.2 and §20).

Per-spec passing/total: 00 12/12, 01 4/4, 02 5/5, 03 4/4, 04 1/1, 05 2/2,
06 1/1, 08 1/1, 11 1/1, 12 5/5, 13 2/2, 14 8/8, 15 5/5, 16 0/0 (4 pending),
17 7/7, 18 3/3, 20 22/22, 21 2/2, 22 4/4, 23 1/1, 24 8/8, 25 2/2, 26 8/8,
27 10/10, 28 9/9, 29 9/9, 30 14/14, 31 3/3, 32 3/3, 33 2/2, 34 3/3, 35 2/2.

Earlier 2026-12-17 closure run (superseded): 30 specs, 162 tests, 158
passing, 0 failing, 4 pending, exit code 0, duration 45:25.

Rows in this matrix marked PASS come from the final full-suite invocation,
together with the targeted reruns recorded in the report. Rows marked unit-only
are not PASS.

## 10. Acceptance readiness mission run record (2026-12-19)

Targeted browser runs on the current code state (all exit 0, 0 failing,
0 pending, 0 skipped):

- Spec 36 `36-marketer-lifecycle-admin.spec.cy.js`: 2 tests, 2 passed, 2m47s;
  admin Marketer suspend/restore, portal access removal, invalid/unauthorized refusals.
- Spec 37 `37-representative-documents-workflow.spec.cy.js`: 2 tests, 2 passed,
  4m54s; portal submission, own-file download, validation, cross-role/cross-user
  refusals, admin approve/reject, status visibility and resubmission.
- Spec 38 `38-representative-onboarding-invitation.spec.cy.js`: 2 tests, 2 passed,
  4m29s; standard WordPress invitation, pre-activation refusal, one-use
  password-set link, invalid/used link refusal, admin agreement, portal-only access.

Targeted PHP suites on the current code state: `run-p82-portal.php` 38/38 exit 0
(unit); `run-p83-financials.php` 15/15 exit 0; `security-phase1-static.php`
741 assertions pass, exit 0; PHP lint 8 files exit 0; `npm run build` exit 0.

2026-12-21 continuation (final code state):

- Browser E2E spec 39 `39Success-only`: 1/1, exit 0, 1m36s.
- Browser E2E spec 39 `39Failure-only`: 1/1, exit 0, 2m08s.
- Browser E2E spec 39 `39Timeout-only`: 1/1, exit 0, 2m00s.
- Browser E2E spec 39 `39-settlement-lifecycle` (combined): 3/3, exit 0, 5m33s.
- Browser E2E spec 40 `40-woo-checkout-to-commission`: 1/1, exit 0, 2m00s.
- Full E2E suite (41 specs, single invocation): 181 tests, 176 passed, 1 failed
  (spec 28 sequential REST-refusal chain hit the 25 s `cy.then` budget on the
  slow host; server returned the expected 403/401, no PHP fatal), 4 pending
  (spec 16 Dokan absent, BLOCKED), 0 skipped, exit 1, 1:05:10. All other 40
  specs passed, including 36, 37, 38, 39 (split + combined) and 40. Spec 28
  isolated rerun before any change: 9/9 exit 0 (test 23.08 s). Wait budget of
  the four sequential REST-refusal chains in spec 28 raised to 120 s (no
  assertion changed); final isolated rerun: 9/9 exit 0, 2m48s.
- PHP unit suites `php tests/unit/run-*.php`: 46/46 exit 0.
- Static `tests/security-phase1-static.php`: 745 assertions pass, exit 0.
- PHP lint 16 changed PHP files: exit 0.
- Component suite: 38 specs, 256/256 pass, exit 0, 1m32s.
- `npm run build`: exit 0; admin bundle `sma-admin.d2309fb7ebb0daf2072c.js`.

2026-12-22 final full-suite verification (no code or test change):

- Full E2E suite (41 specs, single invocation): 181 tests, 177 passed, 0 failed,
  0 skipped, 4 pending (spec 16 Dokan absent, BLOCKED), exit 0, 1:07:17;
  spec 28 passed 9/9 in the full suite with the 120 s wait budget. Log:
  `e2e-final-rerun-2026-12-22.log`.
- Earlier attempt (`e2e-final-attempt1-maintenance-2026-12-22.log`, exit 27):
  spec 05 failed 2/2 because the verification fixture was not reseeded (status
  was `approved`); specs 31–40 and zz-debug-dialog failed with HTTP 503
  Maintenance because WordPress automatic updates ran at 21:58 UTC and left
  `.maintenance` for 10 minutes. Both are environment/fixture-setup causes;
  both passed in the clean run after the lock expired and the fixture seed.
  Totals and classifications are unchanged.

Evidence logs: `docs/reports/evidence/readiness-2026-12-19/`.

Rows updated in this mission: ADM-06, ADM-16, ADM-24, REP-09, MKT-04, CUS-04,
SYS-04, SYS-06, SYS-07, SYS-08, X-04, X-05, X-07, X-08, X-09. Totals:
PASS (browser) 75; PASS (unit/static only) 2; PARTIAL 3; NOT COVERED (browser)
2; BLOCKED 1; N/A 1; Total 84.

## 11. WP10-2 regression coverage completion run record (2026-12-22)

Authoritative evidence: `docs/reports/evidence/wp10-2-2026-12-22/`
(`e2e-full-wp10-2.log`, `e2e-full-postrun.log`, `fixtures-pre-full.log`,
focused logs for specs 41–44, `SHA256SUMS`, `EVIDENCE-MANIFEST.md`). Full
13-section report: `docs/phases/phase-10/WP10-2-EXECUTION-REPORT.md`.

**Focused runs (serial, before the full suite):**

- 41-settlement-reject-cancel: 4/4 pass, exit 0, 04:28, end 21:37:41Z.
- 44-representative-own-settings-isolation: 2/2 pass, exit 0, 01:27, end 22:26:52Z.
- 42-woo-refund-cancel-duplicate: 3/3 pass, exit 0, 03:44, end 22:36:18Z.
- 43-marketer-affiliate-lifecycle-gaps: 3/3 pass, exit 0, 05:55, end 22:24:50Z.

**Full suite (single serial invocation, 45 specs):**

- Preflight `2026-12-22T22:37:23Z HTTP=200 maintenance=no`; Electron 138
  headless, Cypress 15.17.0; `cypress/e2e/**/*.spec.cy.js`; start 22:37:23Z;
  end `CYPRESS_EXIT=0 END_UTC=2026-12-22T23:46:33Z`; duration **1:07:09**.
- **Result: 45 specs, 193 tests, 189 passed, 0 failed, 4 pending, 0 skipped,
  exit code 0.** All four new specs passed in the full run: 41 4/4 (03:55),
  42 3/3 (04:02), 43 3/3 (05:31), 44 2/2 (01:28).
- The 4 pending tests are all in `16-dokan-absent-fallback.spec.cy.js`
  (0 passing, 4 pending): **BLOCKED** (DKN-02; Dokan active, no isolated
  Dokan-absent environment). Never counted as passing.
- Per-spec passing/total: 00 12/12, 01 4/4, 02 5/5, 03 4/4, 04 1/1, 05 2/2,
  06 1/1, 08 1/1, 11 1/1, 12 5/5, 13 2/2, 14 8/8, 15 5/5, 16 0/0 (4 pending),
  17 7/7, 18 3/3, 20 22/22, 21 2/2, 22 4/4, 23 1/1, 24 8/8, 25 2/2, 26 8/8,
  27 10/10, 28 9/9, 29 9/9, 30 14/14, 31 3/3, 32 3/3, 33 2/2, 34 3/3, 35 2/2,
  36 2/2, 37 2/2, 38 2/2, 39-settlement-lifecycle 3/3, 39Failure-only 1/1,
  39Success-only 1/1, 39Timeout-only 1/1, 40 1/1, 41 4/4, 42 3/3, 43 3/3,
  44 2/2, zz-debug-dialog 1/1.
- Pre-full setup (`fixtures-pre-full.log`, 22:36:50Z): HTTP 200,
  maintenance=no, 45 specs, settlement/woo/lifecycle fixtures reset (`=1`),
  verification fixture seeded, disk 16 GB free.
- Post-run (`e2e-full-postrun.log`): `checkout_fixture_reset=1`,
  `settlement_fixture_reset=1`, `lifecycle_fixture_reset=1`,
  `POST 2026-12-22T23:46:45Z HTTP=200 maintenance=no`.

**Findings recorded (not fixed or silently closed):**

- **WP10-2-D01 — confirmed Medium defect, fail-closed, no money movement:**
  settlement ready-batch admin UI reject posts `{}` → 422 `invalid_reason`
  (no reason input) and UI cancel → 400 `terminal_state` (row ADM-37,
  traceability ADM-23, risk R-23; corrective side phase).
- **WP10-2-D02 — product observation, PO decision:** admin enrollment status
  route writes any OD-M2 status directly, bypassing service transition
  map/history (risk R-24).
- **WP10-2-A01 — definition question, PO decision:** REP-10 has no
  Representative-facing own-settings endpoint; nearest authorised isolation
  surface passed (traceability REP-08, risk R-25).
- **WP10-2-D03 — observation, audit history only, not a financial defect:**
  duplicate `woocommerce_order_refunded` delivery appends one append-only
  history annotation (`registered` → `registered`, actor 0); allocation,
  amount, Journal counts, financial sequence, status and order total unchanged
  (risk R-26).

**Totals after WP10-2 (85 rows):** PASS (browser) 79; PASS (unit/static only)
2; PARTIAL 0; DEFECT 1 (ADM-37); NOT COVERED (browser) 1 (SYS-06); BLOCKED 1
(DKN-02); N/A 1. Rows updated: ADM-16, ADM-24, new ADM-37, REP-10, AFF-03,
AFF-05, CUS-04, X-05, X-07, X-08, SYS-08, plus §7, §8 and §11. Traceability
updated: ADM-17, new ADM-23, ADM-22, REP-08, AFF-01, CUS-02.

**Reconciliation pass:** documentation/evidence only; no code, test, fixture,
database, configuration or Git change; full suite not rerun. Status:
**WP10-2 COMPLETE — ALL FEASIBLE IN-SCOPE COVERAGE CLOSED**, delivered for
Product Owner review; WP10-3/WP10-4 not started.

---

## 12. WP10-3 integration verification record (2026-12-23)

- Read-only verification; candidate source and build unchanged since the WP10-2
  full run (402-file manifest and artifact hashes OK).
- **New finding WP10-3-D01 (row ADM-38):** both product-write endpoints
  `/synergy/v1/updateproduct` and `/synergy/v1/updateproductbybot` save the
  product and then fatal with TypeError (`build_response(): stdClass` resolves
  to `SMA\Management\stdClass`); HTTP 500 while the write persists; the admin
  product edit and bot-flag toggle report an error. Evidence: WordPress debug
  log at 22-Dec-2026 22:40:13 and 22:40:24 UTC; reflection reproduction on PHP
  8.2.27 and 7.4.33; `docs/phases/phase-10/WP10-3-EXECUTION-REPORT.md` §8;
  evidence folder `docs/reports/evidence/release-candidate-2026-12-23/`.
- **New observations:** the product-write browser tests assert only the request
  URL (WP10-3-C01; traceability ADM-03/ADM-08); runtime version drift WordPress
  7.2 / Dokan 5.3.11 vs WP10-1 inventory (WP10-3-E01); pre-existing static
  harness warning (O-01); plugin header vs package.json version mismatch (O-02).
- **Totals after WP10-3 (86 rows):** PASS (browser) 79; PASS (unit/static only)
  2; PARTIAL 0; DEFECT 2 (ADM-37, ADM-38); NOT COVERED (browser) 1 (SYS-06);
  BLOCKED 1 (DKN-02); N/A 1. Sections/rows updated: §1 totals, ADM-11
  limitation, new ADM-38, §12. No Phase 9 or WP10-2 record rewritten; no new
  browser run in WP10-3.
- **Status:** WP10-3 COMPLETE with limitations; RC candidate NOT READY for
  WP10-4 pending Product Owner decision; WP10-4 not started.

---

## 13. WP10-3 corrective side phase record (2026-12-23/24)

- Corrective scope: WP10-3-D01 fix, WP10-3-C01 test correction, WP10-3-E01 runtime baseline/compatibility investigation.
- **D01 fixed:** `UpdateProductApi` and `UpdateProductByBotApi` now import global `stdClass`; conflicting `get_items(): WP_REST_Response` return type removed (docblock already `WP_REST_Response|WP_Error`; PHP 7.4 compatible). Valid admin product edit and bot-flag toggle return HTTP 200 `{"success":true}` with persisted state; invalid 400/404; guest 401; subscriber 403; no state change on refusal. Measured pre-fix response was HTTP 200 fatal HTML body (WP10-3 wording said HTTP 500; corrected in corrective report). Evidence: `postfix-verification.log`, `prefix-reproduction.log`.
- **C01 corrected:** Spec 02 product-write block has 6 tests using fixture `tests/live/product-write-fixture.php`; method/URL/params, HTTP status, JSON body, persisted state, forced-500 error no-false-success, unauthorized refusal and invalid input without persistence asserted. Three manager tests unchanged. Spec 02 9/9 exit 0 6:39; Spec 03 4/4 and Spec 08 1/1 (5/5) exit 0 0:43. Fixture cleanup verified (`cleanup-and-health.log`).
- **E01 baseline:** WP 7.2 / DB 64486; PHP 8.2.27 CLI+web (7.4.33 available); WC 10.4.5; Dokan Lite 5.3.11; MySQL 9.1.0; HPOS enabled/created, sync off; Node 26.13.1, npm 12.2.2, Cypress 15.17.0, PHPUnit 9.6.38. Timeline: WP core ctime 2026-12-22 17:13 UTC, Dokan files 17:33 UTC, both before WP10-2 start 22:37:23 UTC; no WP core/Dokan file newer than run start. WP10-2 versions were not logged (explicit uncertainty). Dokan probe available/operational; Dokan adapter 5/5; admin REST 20/20; headers compatible. Observation O-03 Dokan Follow Store notice; O-04 fatal HTML with HTTP 200 in debug environment.
- **Totals after corrective side phase (86 rows):** PASS (browser) 80; PASS (unit/static only) 2; PARTIAL 0; DEFECT 1 (ADM-37); NOT COVERED (browser) 1 (SYS-06); BLOCKED 1 (DKN-02); N/A 1. Rows updated: ADM-11, ADM-38; §1 totals, §7 additions, §13. No accepted Phase 9/WP10-2/WP10-3 record rewritten.
- **Status:** corrective phase COMPLETE; RC READY WITH EXPLICIT LIMITATIONS for WP10-4 review; WP10-4 not started. WP10-2-D01 (ADM-37), WP10-2-D02, D03, A01 and blockers unchanged.

---

## 14. WP10-4 final RC review record (2026-12-24)

- **Mission:** final Release Candidate evidence package and Go/No-Go review;
  read-only verification and documentation only. No application/test/fixture,
  database, configuration, Dokan, payment or Git state change; no full
  45-spec rerun.
- **Final candidate verified:** 402/402 final source manifest OK; WP10-3
  402-file manifest 400/402 OK with only `UpdateProductApi.php` and
  `UpdateProductByBotApi.php` changed (hash-identical to corrective evidence);
  build artifact/package hashes 12/12 OK; corrective changed files 4/4 OK.
- **Evidence reused:** WP10-2 full run 45 specs / 193 tests / 189 passed /
  0 failed / 4 pending (spec 16, BLOCKED) / 0 skipped / exit 0; corrective
  Spec 02 9/9 and Specs 03/08 5/5 on the final candidate; WP10-3 evidence
  17/17 and corrective evidence 24/24 and WP10-2 evidence 16/16 checksums OK.
  No final-candidate full-suite rerun (delta two endpoint files; Spec 02 now
  9 tests; recorded fixture admin credential unavailable and temporary fixture
  admin lacks Dokan metadata for spec 15). WP10-2 evidence applicability rests
  on E01 timeline evidence; runtime versions were not logged in WP10-2.
- **WP10-4 current-candidate checks:** lint both runtimes clean; all 46 unit
  runners exit 0; static harness 745 both runtimes; PHPUnit unit 18/18;
  integration 34 skipped (BLOCKED); read-only journal 122 entries/244 lines
  balanced 3050.000000, 0 defects, sequence 122; 7 unauth REST probes 401;
  cleanup verified (no WP10-4 fixture records remain); site health 200/200;
  runtime baseline WP 7.2/64486, WC 10.4.5, Dokan 5.3.11, MySQL 9.1.0, PHP
  8.2.27/7.4.33, HPOS enabled/created/sync no.
- **Totals unchanged (86 rows):** PASS (browser) 80; PASS (unit/static only)
  2; PARTIAL 0; DEFECT 1 (ADM-37, WP10-2-D01 fail-closed); NOT COVERED
  (browser) 1 (SYS-06); BLOCKED 1 (DKN-02); N/A 1. Sections/rows updated:
  §1 header unchanged totals, §14; header updated. No Phase 9, WP10-2, WP10-3
  or corrective record rewritten.
- **Status:** WP10-4 COMPLETE — evidence package delivered; recommendation
  **GO WITH EXPLICIT LIMITATIONS** for a constrained release, subject to
  Product Owner decisions in `docs/phases/phase-10/WP10-4-FINAL-GO-NO-GO-REPORT.md`
  §15–§17. Phase 10 is not declared accepted; no release deployment; no
  further phase started. Open items unchanged: WP10-2-D01/D02/D03/A01, R-12,
  R-13, R-16, R-19, D-08, R-01/DKN-02, R-09, R-10, R-11, O-01–O-06.

---

## 15. Final Release Readiness workstream record (2026-12-25)

- **Mission:** Final Release Readiness & Financial Remediation; report
  `docs/phases/final-release-readiness/FINAL-RELEASE-READINESS-EXECUTION-REPORT.md`;
  evidence `docs/reports/evidence/final-release-readiness-2026-12-24/`.
- **Remediated:** ADM-37 / WP10-2-D01 (D-01) — ready-batch reject now requires
  a reason, records actor/reason/history, releases the obligation and refuses
  execution; the UI offers no cancel on a ready batch; draft cancel via UI is
  unchanged. Spec 41 passed 4/4 on attempt 3 after a test-call bug was fixed
  without changing assertions (attempts 1–2 failed as recorded).
- **Other rows affected:** ADM-17 limitation updated (ready reject through UI
  now verified); X-07 limitation updated; markup renewal for D-08 product
  POST contract in Spec 02 (10/10) and component API tests (21/21).
- **Totals after this workstream (86 rows):** PASS (browser) 81; PASS
  (unit/static only) 2; PARTIAL 0; DEFECT 0; NOT COVERED (browser) 1 (SYS-06);
  BLOCKED 1 (DKN-02); N/A 1. Rows updated: ADM-37, ADM-17 limitation, X-07
  limitation; §1 totals, header, §15. No earlier section rewritten.
- **Checks:** PHP lint both runtimes clean; static harness 745 both runtimes;
  47/47 unit runners; PHPUnit unit 18/18; PHPUnit integration 34 skipped
  (BLOCKED); component suite 38 specs 257/257 pass exit 0; focused E2E 02
  10/10, 24 9/9, 41 4/4, 42 3/3, 43 3/3; cleanup verified; evidence 24/24.
  Full 45-spec E2E rerun not executed. Payment gateway card not viewed in a
  browser.
- **Status:** workstream PARTIALLY COMPLETE; release readiness **READY FOR
  PRODUCT OWNER MANUAL GATEWAY TESTING**; not a release approval. Blocked:
  Dokan-absent Spec 16, PHPUnit integration, real gateway connection and
  manual testing (Product Owner personal action). Open PO questions: A01
  REP-10, D-02/D-03 intent confirmation.
