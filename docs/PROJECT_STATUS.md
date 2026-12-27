# Project Status — Synergy Multivendor Agents

> Canonical current-status record ([GOVERNANCE.md](./governance/GOVERNANCE.md) §3–4).
> Updated by every mission before it reports completion.
> Last updated: **2026-12-22** (Phase 9 **formally accepted and closed by the
> Product Owner on 2026-12-22**; final E2E regression 41 specs / 181 tests /
> 177 passed / 0 failed / 4 pending / 0 skipped, exit 0; evidence manifest
> 31/31 verified; Dokan-absent scenario remains BLOCKED. Phase 10 **not
> started**; initialization package prepared, scope NOT authorized.)
>
> ## Phase 9 — owner-accepted and closed (2026-12-22)
>
> - **Decision:** the Product Owner formally accepted Phase 9 on 2026-12-22.
>   Dated acceptance record:
>   [docs/phases/phase-09/ACCEPTANCE_RECORD.md](./phases/phase-09/ACCEPTANCE_RECORD.md).
> - **Verified basis:** full E2E regression 41 specs / 181 tests / 177 passed /
>   0 failed / 4 pending (spec 16 Dokan absent, BLOCKED) / 0 skipped; exit 0;
>   spec 28 passed 9/9 in the full suite; settlement specs 39 and WooCommerce
>   spec 40 passed; component suite 256/256; PHP unit suites 46/46; static
>   checks 745 assertions; PHP lint 16 files; build successful; final evidence
>   manifest 31/31 verified. Evidence: report §21.10 and matrix §10.
> - **Qualifications preserved:** Dokan-absent BLOCKED (pending never counts
>   as passing); WordPress daily auto-update maintenance window (~21:58 UTC);
>   verification fixture must be seeded before a full E2E run; MyISAM tables
>   and historical MySQL OOM risk.
> - **Corrective work policy:** later defects go to a separate authorized
>   corrective side phase; Phase 9 is not reopened for ordinary discoveries;
>   critical security, data-integrity or financial-safety defects are escalated
>   immediately.
> - **Phase 10:** not started. Initialization package (scope assessment,
>   recommended execution plan, risk register, transition report) is under
>   [docs/phases/phase-10/](./phases/phase-10/PHASE_TRANSITION_REPORT.md);
>   scope is NOT authorized and requires Product Owner approval.
>
> The Phase 9 entries below are retained as historical status records.

## Phase 9 — implemented; NOT owner-accepted (2026-12-04) — historical, superseded by acceptance 2026-12-22

- **Status:** the complete approved Phase 9 central notification system is
  **implemented** from [docs/phases/phase-09/](./phases/phase-09) (188
  requirements, 199 acceptance criteria, 29 approved product decisions). It is
  **NOT owner-accepted**; the next phase is not started.
- **Delivered:** durable notification subsystem under
  `src/Core/Notifications/Durable/` (19 tables, event intake, recipient
  resolution, authorization, category access, lifecycle, retention, channels,
  queue, audit hash chain, analytics, preferences, actions, bulk, templates);
  `NotificationAdminApi` + admin screens; durable portal and Dokan/independent
  vendor inboxes; en/fa localization with RTL-safe styling.
- **Dependencies preserved:** WooCommerce is the only mandatory dependency;
  Dokan is optional and both Vendor paths are implemented; email uses the
  `wp_mail` baseline (no commercial provider); no consent/opt-in added.
- **Security:** Principal isolation, explicit current-context re-authorization,
  server-side category restriction, historical snapshots and retention
  precedence are enforced and regression-pinned.
- **Verification:** P9 unit **127/127**; supporting suites `p85 10/10`,
  `p82 portal 37/37`, `p82 Dokan 5/5`, `run.php 18/18`; static **733/733**;
  PHP lint **61 files BAD=0**; frontend build **2/2**; ESLint **0 errors**;
  Cypress components **216/216**.
- **Blocked / not executed:** live WordPress/MySQL migration and integration;
  Cypress E2E **22 pending / 0 executed** (no `SMA_E2E_BASE_URL`); real
  Dokan-present browser runtime.
- **Backup:** verified `D:\wamp64\www\wordpressProjects\_backups\p9-implementation-20261203-182359`
  (18-file manifest + deleted service). A disclosed test-only backup deviation
  is recorded in the implementation report §3.1.
- **Verdict:** **IMPLEMENTED — NOT OWNER-ACCEPTED**.
- Full record:
  [docs/phases/phase-09/IMPLEMENTATION_REPORT.md](./phases/phase-09/IMPLEMENTATION_REPORT.md).

## Phase 9 — documentation and engineering design complete; implementation NOT authorized (2026-12-03)

- **Status:** Documentation and engineering design complete from the
  Product Owner-approved product scope. **No implementation performed.**
- **Documentation set:** [docs/phases/phase-09/](./phases/phase-09) —
  PRODUCT_SPECIFICATION.md (188 normative requirements; 29 approved product
  decisions P9-PO-01…P9-PO-29), ARCHITECTURE.md, ACCEPTANCE_CRITERIA.md (199
  planned criteria), DECISIONS.md, IMPLEMENTATION_READINESS.md and
  TRACEABILITY_MATRIX.md. All seven former product questions are closed.
- **Readiness:** **DESIGN-READY — IMPLEMENTATION NOT AUTHORIZED.** The 15
  technical proposals (P9-TD-01…P9-TD-15) are resolved: 4 Group A sub-decisions
  by Product Owner decisions (`P9-PO-24`, `-25`, `-28`, `-29`), 17 Group B
  sub-decisions by engineering (`ER-01…ER-15`), and 1 deferred operational
  (`TD-07b`, email provider on the `wp_mail` baseline). No open Product Owner
  question remains.
- **Existing engine:** Phase 4.7 remains infrastructure only (content-free,
  recipient-less, in-process ledger; one Attribution template/trigger pair; no
  delivery handler) and is **not** claimed to satisfy the Phase 9 spec.
- **Open obligations preserved:** T5 and the Phase 4.7 durable-ledger
  obligation remain visible/open; environment/test prerequisites remain.
- **Files:** documentation only; no source/test/build/config change.
- **Verdict:** **DESIGN-READY — IMPLEMENTATION NOT AUTHORIZED**; not
  owner-accepted.
- Full record:
  [docs/phases/phase-09/IMPLEMENTATION_READINESS.md](./phases/phase-09/IMPLEMENTATION_READINESS.md)
  and [docs/decisions/p9-scope-reconciliation.md](./decisions/p9-scope-reconciliation.md).

## Phase 8.6 — current status (2026-12-02)

- **Authorized and executed:** hardening & final QA of the whole Phase 8
  portal surface on top of the unchanged 8.1–8.5 baselines.
- **Defects found and fixed (in-scope):**
  1. Test-harness parity defect — the Phase 2 `sma-admin/v1` harness now
     defines `ABSPATH` and loads the Composer autoloader, so the Phase 8.2
     `PrincipalAdminApi` route-registration test runs; `run-admin-app-rest.php`
     is now **19/19** on both runtimes (test infrastructure only; no production
     change).
  2. Localization defect — the reachable Marketer `offline` access mode now
     has `access.offline` in en (`Offline`) and fa (`آفلاین`), with a Cypress
     regression and static pins.
- **Verification:** 38/38 unit runners × 2 runtimes (2,158 assertions each);
  static **625/625** × 2; Cypress components **212/212**; PHPUnit unit 18/18 ×
  2; PHPUnit integration **BLOCKED** (34 skips); Cypress E2E **NOT EXECUTED**
  (22 self-skips); ESLint 0 errors; production build PASS (en/fa 181/181).
- **Live probe:** 8 GET-only portal routes; guest 401; Administrator 403
  `no_identity`; HPOS enabled; Dokan inactive; 1 Principal / 0 admin
  associations. No data written.
- **Preserved obligations:** 8.2 AC-16, 8.2 A10/A11, missing live P7 durable
  journal, Dokan-present acceptance, Cypress E2E, 8.4 live positive client
  order, 8.5 T5, Phase 4.7 durable ledger — all remain open/deferred.
- **Verdict:** **READY FOR OWNER ACCEPTANCE** — not owner-accepted.
- Full record:
  [docs/decisions/p86-implementation-report.md](./decisions/p86-implementation-report.md).

## Phase 8.5 — current status (2026-12-01)

- **Authorized and executed:** display-only existing notifications (P8-D6)
  on top of the unchanged 8.1–8.4 baselines.
- **Factual source (T5):** no durable per-user notification store exists in
  the repository or live DB. The only capability is the Phase 4.7 engine,
  whose ledger is content-free, recipient-less and in-process; durable
  persistence is BLOCKED and no delivery handler is registered.
- **Delivered:** one READABLE route `GET /portal/notifications` in the
  existing `sma-commercial/v1` namespace (own controller; accepted
  six-route inventory untouched), `PortalNotificationService`,
  `PortalNotificationController`, the `NotificationsScreen` section,
  `getNotifications()` API, additive `notifications` context section, and
  en/fa keys. The projection is `read_only: true`,
  `status: unavailable`, a closed reason and `items: []`; unexpected
  non-empty payloads are refused. No creation, edit, delete, mark-read,
  delivery, storage, queue, worker or new engine registration exists.
- **Authorization:** accepted pipeline — guest 401; Administrator, vendor,
  plain user and non-active Marketer 403 `no_identity`; unresolved Principal
  fails closed; no request-derived scope.
- **§7-T5:** remains owner-unresolved; the exact source/contract, categories,
  recipient ownership, read semantics and privacy questions are recorded.
- **Verdict:** **READY FOR OWNER ACCEPTANCE** — not owner-accepted.
- Full record:
  [docs/decisions/p85-implementation-report.md](./decisions/p85-implementation-report.md)
  and
  [docs/decisions/p85-t5-notification-source.md](./decisions/p85-t5-notification-source.md).

## Phase 8.4 — current status (2026-12-01)

- **Authorized and executed:** client identity/ownership (P8-D2) on top of
  the unchanged 8.2/8.3 baselines.
- **Delivered:** an independent `synergy-client` My Account endpoint and
  client menu item, `ClientIdentityResolver`, `ClientOrderService`,
  `ClientPortalRestController` (`GET /portal/client-orders`, the only new
  READABLE route), `ClientPortal`/`ClientPortalAssets`, the client surface
  of the existing portal bundle, and the existing "Become a Representative"
  CTA embedded once (legacy duplicate suppressed). Client payload is
  `order_id` + `order_status` + factual `attribution_status` only.
- **Ownership:** order buyer must equal the authenticated customer and every
  order is re-checked through the accepted 8.1 `client_order` contract.
  Anonymous, other-customer and order-link-only access fail closed; the
  client never receives commission, payment, vendor or contact data.
- **§7-T4:** remains owner-unresolved; this delivery reports only the
  factual single non-conflict attribution lifecycle status or `null`.
- **Verdict:** **READY FOR OWNER ACCEPTANCE** — not owner-accepted.
- Full record:
  [docs/decisions/p84-implementation-report.md](./decisions/p84-implementation-report.md)
  and
  [docs/decisions/p84-t4-client-attribution-status.md](./decisions/p84-t4-client-attribution-status.md).

## Phase 8.3 — status (2026-11-30)

- **Authorized and executed:** read-only own financial visibility (P8-D3)
  on top of the unchanged 8.2 baseline (33 PASS / 0 FAIL / 0 BLOCKED /
  1 NOT EXECUTED, AC-16). No 8.2 work was reopened or repeated.
- **Delivered:** `GET /portal/financials` (a sixth READABLE route in the
  existing `sma-commercial/v1` namespace), `PortalFinancialService`, the
  portal `FinancialsScreen`, and exact-string amount formatting with fa/en
  parity. Own commissions/statuses, own payable (the P7.3 durable rollup),
  paid (confirmed-terminal payments) and own settlement/payment history;
  no mutation path and no cross-user/cross-Principal reads.
- **Verdict:** **READY FOR OWNER ACCEPTANCE** — not owner-accepted.
- **Environment prerequisite:** the live WAMP stack has no P7 durable
  journal schema, so live payable reads fail closed (`durable_unavailable`)
  by design; no fabricated zero is shown. Dokan-present acceptance and
  Cypress E2E remain NOT EXECUTED (no authorized environment). AC-16
  remains NOT EXECUTED from 8.2.
- Full record:
  [docs/decisions/p83-implementation-report.md](./decisions/p83-implementation-report.md)
  and
  [docs/decisions/p83-t3-ledger-mapping.md](./decisions/p83-t3-ledger-mapping.md).

## Current verified status

- **Approved roadmap position:** Phases 1–7 completed — **Phase 7 formally
  owner-accepted and CLOSED 2026-11-17** (owner instruction; P7.5 was
  executed 2026-11-16/17 within its authorized scope). **Phase 8 scope is
  owner-approved** (decisions P8-D1..D10 + the consolidated scope in
  [docs/decisions/p8-scope-proposal.md](./decisions/p8-scope-proposal.md);
  P8-D7/P8-D8 added 2026-11-19 and recorded in
  [docs/decisions/p82-scope-correction.md](./decisions/p82-scope-correction.md);
  **P8-D9 added 2026-11-19** and recorded in
  [docs/decisions/p8-d9-principal-entity-delegation.md](./decisions/p8-d9-principal-entity-delegation.md);
  **P8-D10 added 2026-11-20** and recorded in
  [docs/decisions/p8-d10-principal-cardinality.md](./decisions/p8-d10-principal-cardinality.md));
  **Milestone 8.1 (Access / Identity Foundation + Dokan Optional
  Integration Guards) was executed 2026-11-17 within its authorized
  scope** — resolver-registry extension of the P4.2 AccessManager
  (fail-closed; `withdraw_record` contract unchanged), P8-D1 Dokan guards
  in both seller-registration callbacks, regression suites green on both
  runtimes (unit battery 33/33, static harness 429/429). **CV-8.1
  (owner-directed corrective verification) completed 2026-11-17:**
  resolver-wiring failures are now observable through the existing Core
  logger (boot-safe, caged, scrub-safe, success silent), and every Dokan
  function the registration-form callbacks invoke is individually
  guarded (partial-Dokan and unexpected-data cannot fatal).
  **Milestone 8.2 (Unified My Account & Vendor Portal MVP) was executed
  2026-11-18 within its authorized scope, but is NOT ACCEPTED:** one
  ADDITIVE WooCommerce My Account endpoint (`vendor-portal`, appended menu
  item, `synergyAgent` visibility), a lightweight React portal host
  (`build/portal-app`) serving three read-only screens (overview /
  agreements / products) over the EXISTING `sma-commercial/v1` participant
  routes, and one new READ-ONLY route `GET /me/products` (author-scoped
  server-side; catalog fields only). Regression at delivery: unit battery
  34/34, static harness 447/447, Cypress component 178/178 — all green on
  both PHP runtimes (8.2.27 + 7.4.33). **On 2026-11-19 the owner clarified
  the business model and the 8.2 direction was found to conflict with it**
  (P8-D7/P8-D8): Vendors are Principals who use the multivendor provider's
  dashboard, the Synergy My Account portal is exclusively for
  Representatives and Marketers, and `synergyAgent` is held by
  Representatives **and** Administrators — it can never identify a Vendor.
  The delivered Vendor Portal is therefore **not accepted**, its
  `synergyAgent` identity assumptions are superseded, and a corrected
  **Phase 8.2 — Unified My Account and Representative/Marketer Portal MVP**
  has been proposed. **The corrected 8.2 implementation is NOT
  authorized.** Full record:
  [docs/decisions/p82-scope-correction.md](./decisions/p82-scope-correction.md).
  **Milestone 8.6 is NOT started.** (8.3 was executed 2026-11-30, 8.4 on
  2026-12-01 and 8.5 on 2026-12-01; all await owner acceptance.) Phases
  9–10 not started.
  Full detail: [ROADMAP.md](./ROADMAP.md); evidence: [QA_EVIDENCE.md](./testing/QA_EVIDENCE.md).
- **P8-D9 (owner-approved 2026-11-19): the Principal is a standalone
  business entity, separate from the WordPress System Administrator
  account.** Single-vendor mode: a standalone Principal represents the
  business owner; the System Administrator is **initially authorized to
  administer** it; administration may be delegated without transferring
  ownership, revoking delegation does not affect ownership/agreements/
  commissions/financial history, and an administrator change does not change
  the Principal. Ownership, administration and delegation are three separate
  concepts; the `administrator` role alone never implies unrestricted
  Principal access. Multivendor Vendor administration stays inside the
  provider dashboard; no Vendor portal is introduced. **Documentation-only:
  no Principal entity, grant, delegation service, capability, schema or
  migration exists or is authorized.** Full record:
  [docs/decisions/p8-d9-principal-entity-delegation.md](./decisions/p8-d9-principal-entity-delegation.md).
- **P8-D10 (owner-approved 2026-11-20): single-vendor Principal
  cardinality is an MVP constraint.** Exactly **one active Principal exists
  per site** in single-vendor mode, while the architecture must **not** be
  inherently limited to one Principal: a future multi-Principal path stays
  open, Principal-scoped APIs take an explicit Principal reference, and no
  global singleton is hard-coded. No multi-Principal UX (switcher,
  aggregation, administration) exists in the MVP. Multivendor mode is not
  subject to the one-Principal limit: each validated Vendor is an independent
  Principal. **Mode transition resolved 2026-11-22 by BIZ-D020:** the
  single-vendor Principal (P0) remains active after multivendor activation and
  may continue business; Vendor Principals are independent and history is not
  transferred. **Documentation-only: no Principal entity, cardinality
  enforcement, schema or migration exists or is authorized.** Full record:
  [docs/decisions/p8-d10-principal-cardinality.md](./decisions/p8-d10-principal-cardinality.md).
- **Phase 8.2 final proposal prepared (2026-11-20):**
  [docs/decisions/p82-final-proposal.md](./decisions/p82-final-proposal.md)
  — implementation-ready consolidated proposal for owner review (scope and
  users, MVP capabilities, authorization/ownership, API/UI, legacy
  coexistence, Dokan boundary, dependency classification, acceptance
  criteria AC-1…AC-34, explicit exclusions). **PROPOSAL ONLY — NOT
  AUTHORIZED — NOT STARTED**; it replaces the proposal portion of the
  correction record as the implementation reference.
- **Consolidated business-model decisions recorded (2026-11-21,
  documentation-only):** owner-approved decisions **BIZ-D001…BIZ-D019** are
  recorded in [DECISIONS.md](./decisions/DECISIONS.md) and
  [docs/decisions/](./decisions), with domain specifications in
  [docs/domain/](./domain). They cover Representative multi-Principal
  participation; one active Representative per Marketer; direct
  Representative→Marketer hierarchy (nested parentage excluded from the MVP);
  Marketer attachment to the Representative, not the Principal; scoped
  suspension on Representative–Principal termination; Marketer-transfer
  consent (Marketer + previous + new Representative) with **no** Administrator
  approval and **no** full-settlement prerequisite; previous-performance
  visibility without confidential financials; Representative/Marketer level
  structures and demotion modes; automatic Marketer demotion with
  Administrator suspend/remediation and **no** Marketer appeal right;
  suspension ≠ termination; WooCommerce ownership of product data; Product
  Reference as separate identity/matching; no per-Offer Administrator
  approval; and historical-integrity protection. **Accepted as business
  rules — NOT implemented.** Open matters are consolidated in
  [docs/decisions/open-decisions.md](./decisions/open-decisions.md).
- **Comprehensive business-documentation correction (2026-11-22,
  documentation-only):** owner-approved decisions **BIZ-D020…BIZ-D027** were
  recorded in
  [docs/decisions/biz-d020-d027-business-operations.md](./decisions/biz-d020-d027-business-operations.md)
  and propagated through the domain specifications, [DECISIONS.md](./decisions/DECISIONS.md),
  [ARCHITECTURE.md](./architecture/ARCHITECTURE.md) and the provider/decision records. They
  cover: P0 remaining active after multivendor activation (resolving
  OPEN-13/PC-Q4) and the Dokan/Vendor lifecycle; Online/Offline Marketer
  customer-access and privacy; Marketer contract formation, transfer execution,
  exit/termination and suspension appeal; Representative probation/promotion/
  remediation/evaluation; Marketer promotion/automatic demotion/suspension
  authority; activity reporting, goals and assessments; the bonus setter/funder
  matrix and earned-bonus protection; and Product Reference/Offer/duplicate/
  merge/archive governance. Unresolved procedural details are recorded as
  **OPEN-21…OPEN-24**; OPEN-06 and OPEN-17 remain open; OPEN-13 is retained as
  RESOLVED for history. **Accepted as business rules — NOT implemented.**
- **Active mission:** 2026-11-22 comprehensive business-documentation
  correction — **COMPLETE, report delivered.** Documentation-only;
  **STOPPED** before any implementation; awaiting explicit owner review.

## Phase 7 closure (owner statement, 2026-11-17)

Phase 7 — Financial Engine & Settlement — is formally owner-accepted and
closed per the owner instruction of 2026-11-17. P7.5 execution details and
the full QA battery remain recorded in
[docs/decisions/p75-scope-acceptance.md](./decisions/p75-scope-acceptance.md)
(§6) and [QA_EVIDENCE.md](./testing/QA_EVIDENCE.md). The standing limitations stay
visible and unresolved by closure: real multi-process MySQL verification
(DEFERRED, simulator-tier evidence), real payment-provider execution
(BLOCKED — TestPaymentAdapter only), no isolated WP test environment.

## P7.5 execution summary (executed 2026-11-16/17; closed by owner 2026-11-17)

- **5 remediations applied** (all legacy Management withdraw-surface
  output-encoding/input-validation fixes; NO financial contract touched):
  reflected-XSS via `$_GET['results']`/`$_GET['wid']` echoes, stored-XSS
  chain via unescaped withdraw descriptions, raw `$wpdb->last_error`
  exposure, and the amount-numericity validation gap (PHP 7.4 silently
  accepted non-numeric amounts; behavioral RED proven against the verified
  pre-fix backup tree).
- **Verified sound, no change:** payment-callback chain (HMAC fail-closed +
  durable replay ledger), REST financial-route access boundaries
  (manage_options everywhere), financial-engine authorization, all
  configuration surfaces (fail-closed defaults), module gating.
- **Full QA battery green:** static harness 403/403 (both runtimes, incl.
  21 new P7.5 assertions), unit 18/18, **all 32 unit runner scripts exit 0
  on BOTH PHP 8.2.27 and 7.4.33** (P7.1–P7.4 regression intact; REP-WD-1
  suite now 17/17), Cypress component battery see
  [QA_EVIDENCE.md](./testing/QA_EVIDENCE.md), E2E NOT EXECUTED (env absent),
  PHPUnit integration BLOCKED (env absent).
- **Proposals recorded (NOT implemented):** label typos requiring
  translation regeneration (msgfmt unavailable), settlement-lifecycle
  admin UI (owner prioritization). See the P7.5 execution record §6.3.

## Verified baseline & backups

- **Pre-change backup for THIS mission (2026-11-22 comprehensive
  business-documentation correction, documentation-only):**
  `D:\wamp64\www\wordpressProjects\_backups\biz-docs-correction-20261122-134622`
  — complete copy of every documentation file that could be affected (the 8
  root canonical `*.md` + the 14 `docs/decisions/*.md` + the 7 `docs/domain/*.md`
  = 29 files) + SHA-256 manifest taken **before** any documentation
  modification; backup hashes self-verified **29 files / 0 mismatches** →
  **VERIFIED**. Post-mission live-tree compare is recorded in the mission
  report. No source, test, configuration, build or Git content is in scope.
- **Pre-change backup for the 2026-11-21 consolidated
  business-model decisions (documentation-only):**
  `D:\wamp64\www\wordpressProjects\_backups\biz-decisions-docs-20261121-214028`
  — complete copy of every documentation file that could be affected (root
  canonical `*.md` + the full `docs/` tree) + SHA-256 manifest taken **before**
  any documentation modification, **18 files / 404,353 bytes**, self-compare
  `missing=0 mismatch=0 extra=0` → **VERIFIED**. Post-mission live-tree compare
  is recorded in the mission report. No source, test, configuration, build or
  Git content is in scope.
- **Pre-change backup for the P8-D10 mission (Principal cardinality +
  final Phase 8.2 proposal, documentation-only, 2026-11-20):**
  `D:\wamp64\www\wordpressProjects\_backups\p8d10-docs-20261120-095532`
  — full-tree copy + SHA-256 manifest taken **before** any documentation
  modification, **88,617 files / 405,271,658 bytes**, self-compare
  `missing=0 mismatch=0 extra=0` → **VERIFIED**. Post-mission live-tree
  compare: **changed=12, missing=0, added=2 — documentation only**; details
  in [QA_EVIDENCE.md](./testing/QA_EVIDENCE.md).
- **Pre-change backup (P8-D9 Principal entity & delegated administration,
  documentation-only, 2026-11-19):**
  `D:\wamp64\www\wordpressProjects\_backups\p8d9-docs-20261119-120624`
  — full-tree copy + SHA-256 manifest taken **before** any documentation
  modification, **88,616 files / 405,218,376 bytes**, self-compare
  `missing=0 mismatch=0 extra=0` → **VERIFIED**. Post-mission live-tree
  compare: **changed=11, missing=0, added=1 — documentation only**; details
  in [QA_EVIDENCE.md](./testing/QA_EVIDENCE.md).
- **Pre-change backup (Phase 8.2 architecture correction & documentation
  rebaseline, 2026-11-19):**
  `D:\wamp64\www\wordpressProjects\_backups\p82-correct-docs-20261119-105433`
  — full-tree copy + SHA-256 manifest taken **before** any documentation
  modification, **88,615 files / 405,147,526 bytes**, self-compare
  `missing=0 mismatch=0 extra=0` → **VERIFIED**. Post-mission live-tree
  compare: **changed=10, missing=0, added=1 — documentation only**; details
  in [QA_EVIDENCE.md](./testing/QA_EVIDENCE.md).
- **Pre-change backup (Milestone 8.2 implementation mission):**
  `D:\wamp64\www\wordpressProjects\_backups\p82-impl-20261117-231421`
  (full tree + SHA-256 manifest, 88,571 files; self-compare verification
  0/0/0 recorded in [QA_EVIDENCE.md](./testing/QA_EVIDENCE.md); post-mission
  live-tree compare **changed=14, missing=0, added=44**, every path
  reconciled to 8.2). Baseline chain:
  `p75-docs-20261116-165732` → `p8-docs-20261117-210324` →
  `p81-impl-20261117-214009` → `p81-cv-20261117-223220` →
  `p82-impl-20261117-231421` → `p82-correct-docs-20261119-105433` →
  `p8d9-docs-20261119-120624` → `p8d10-docs-20261120-095532` →
  `biz-decisions-docs-20261121-214028` →
  `biz-docs-correction-20261122-134622` (current).
- **Prior mission backup (CV-8.1 corrective verification):**
  `D:\wamp64\www\wordpressProjects\_backups\p81-cv-20261117-223220`
  (full tree + SHA-256 manifest, 88,566 files; self-compare verification
  0/0/0 recorded in [QA_EVIDENCE.md](./testing/QA_EVIDENCE.md)).
- **Prior mission backup (Phase 8 final-scope docs):**
  `D:\wamp64\www\wordpressProjects\_backups\p8-docs-20261117-210324`
  (full tree + SHA-256 manifest; self-compare verification recorded in
  [QA_EVIDENCE.md](./testing/QA_EVIDENCE.md)).
- **Current verified baseline (pre-P7.5, pre-docs):**
  `D:\wamp64\www\wordpressProjects\_backups\p75-docs-20261116-165732`
  — full-tree copy (385.53 MB) taken 2026-11-16 BEFORE any documentation or
  source change, with SHA-256 manifest (see [QA_EVIDENCE.md](./testing/QA_EVIDENCE.md)).
- Prior mission baseline: `p74d4-20261116-152606` (P74-D4 mission; 4 files
  changed vs that baseline — `RefundService.php`,
  `run-core-financial-p72.php`, `run-core-financial-p74.php`,
  `p74-owner-decisions.md`).

## Open issues, deferred limitations & blockers

### Deferred (must stay visible until resolved)

1. **Real multi-process MySQL concurrency verification** — DEFERRED. The
   lease/serialization tests (P7.2/P7.3/P74-D3/P74-D4) run against the
   contract simulator (`p73-settlement-db.php`): SIMULATOR EVIDENCE ONLY.
   Requires separately authorized, properly provisioned infrastructure.
2. **Real payment-provider execution** — BLOCKED / NOT EXECUTED. No
   approved provider, credentials or endpoints; the shipped adapter is the
   isolated `TestPaymentAdapter`. No real-money transactions authorized.
3. **Isolated WordPress test environment** (for the PHPUnit integration
   suites and Cypress E2E) — does not exist. Integration tests skip with a
   clear message; E2E self-skips without `SMA_E2E_BASE_URL` and is
   reported NOT EXECUTED, never passing.
4. **Multivendor provider-present verification (Dokan)** — BLOCKED / NOT
   EXECUTED. Dokan is inactive in this environment, there are 0 seller-role
   users and no isolated WordPress environment; provider-present,
   partial-provider and invalid-Vendor behavior can only be verified by the
   stub/simulation harness today. Any future adapter remains unproven
   against a real provider until an authorized environment exists.
5. **Owner-side credential rotation/revocation** (CRED-A / CRED-B
   WooCommerce REST key pairs; exposure partially remediated in Phase 1.5
   step 3B) — status UNKNOWN locally; outside machine scope. Preserved ZIP
   backups still contain the removed values; `payment` app sources still
   cannot compile in this tree.

### Open (out-of-repo authoritative write-ups; UNVERIFIED in-repo)

- SEC-006..011, SEC-013..017, SEC-019..021, D6, D9, D10, D12, D13 (see
  the OPEN findings ledger printed by `tests/security-phase1-static.php`).
- The Market/Ajax order-note family (SEC-classified,
  PARENT-DEPLOYMENT-DEPENDENT): `SMA\Market\Ajax` is not instantiated in
  this repository; remediation depends on out-of-repo parent-suite
  contracts.

### Historical gaps

- Per-phase owner-acceptance records for Phases 1–6 and P7.1–P7.3 are not
  located in the repository (see [ROADMAP.md](./ROADMAP.md) historical gaps
  and [DECISIONS.md](./decisions/DECISIONS.md) recovery queue).

## Next authorized steps

1. **Owner reviews the final Phase 8.2 proposal**
   ([docs/decisions/p82-final-proposal.md](./decisions/p82-final-proposal.md))
   together with the correction record
   ([docs/decisions/p82-scope-correction.md](./decisions/p82-scope-correction.md)),
   and answers the open questions U1–U9 / decisions D1–D10 recorded there,
   the P8-D9 open questions Q1–Q8 / decisions DP-1–DP-8
   ([docs/decisions/p8-d9-principal-entity-delegation.md](./decisions/p8-d9-principal-entity-delegation.md)),
   and the P8-D10 open questions PC-Q1…PC-Q6 / decisions PC-D1…PC-D3
   ([docs/decisions/p8-d10-principal-cardinality.md](./decisions/p8-d10-principal-cardinality.md)).
   Until then nothing further is executed.
2. The delivered 8.2 Vendor Portal remains **unaccepted and unchanged**; it
   must not be extended, renamed or "fixed" without an explicit
   authorization for the corrected scope.
3. Only after explicit owner authorization: corrected 8.2 implementation
   (with a verified backup before any source change), then 8.3 with owner
   clarification of its audience (the vendor half of its premise is void).
   8.3–8.6 remain gated sub-phase-by-sub-phase; the outstanding technical
   questions must be resolved by design, not silently.
4. The P8-D9 Principal entity / delegation model is **design input only**
   until DP-1–DP-8 are decided and a separate implementation milestone is
   authorized. No Principal-aware resolver may be built before the Principal
   record is defined.
5. The P8-D10 cardinality model is **design input only** until PC-D1…PC-D3
   are decided. No singleton Principal option, cardinality enforcement or
   multi-Principal structure may be created before that.
6. **Owner reviews the 2026-11-21 consolidated and 2026-11-22 correction
   business decisions** (BIZ-D001…BIZ-D027 in [DECISIONS.md](./decisions/DECISIONS.md)) and
   the consolidated open register
   ([docs/decisions/open-decisions.md](./decisions/open-decisions.md)).
   The decisions are **Accepted as business rules but NOT implemented**; the
   open items (including OPEN-21…OPEN-24) remain OPEN and must not be closed by
   assumption.

## Explicitly NOT authorized now

- **Implementing the corrected Phase 8.2 scope** — endpoint replacement
  (`vendor-portal` → identity-neutral), navigation/screen redesign,
  `/me/products` retirement, and the Representative/Marketer data services
  are **proposal only**.
- **Implementing the P8-D9 Principal entity or delegation model** — creating
  a Principal record, grants, delegation/revocation services, audit storage,
  or changing any authorization path is **not authorized**. The model is
  design input pending DP-1–DP-8.
- **Implementing P8-D10 cardinality** — no singleton Principal option,
  lifecycle service, uniqueness constraint, multi-Principal structure or
  Principal switcher may be created; the mechanism is pending PC-D1…PC-D3.
- **Implementing the final Phase 8.2 proposal** — every section of
  [docs/decisions/p82-final-proposal.md](./decisions/p82-final-proposal.md)
  (endpoint/naming replacement, screens, `/me/products` retirement,
  `/me/agreements` party scoping, tests) is **proposal only**.
- **Implementing any BIZ-D001…BIZ-D027 business decision** — no Representative
  multi-Principal data model, Marketer hierarchy/transfer/level engine,
  customer-assignment workflow, goals/bonus engine, catalogue entity, P0
  coexistence implementation, Vendor revalidation, or historical rewrite is
  authorized. The decisions are **recorded, not implemented**; numeric
  criteria, formulas, thresholds, Principal persistence/delegation/mapping,
  `synergyAgent` disposition, `C82-DEF-1` remediation, Marketer exit/termination
  procedure (OPEN-21), Vendor revalidation mechanics (OPEN-22), activity-field
  vocabulary (OPEN-23), Reference matching (OPEN-24), bonus oversight/payment-
  stop (OPEN-06), severity policy (OPEN-17) and the task workflow (OPEN-08)
  remain OPEN ([docs/decisions/open-decisions.md](./decisions/open-decisions.md)).
- **Fixing `C82-DEF-1`** (`synergy_get_option()` signature mismatch) — it is
  recorded and requires separate scope authorization.
- **Fixing the observed legacy undefined-helpers issue** in
  `src/RepresentativeRestController.php` (`synergy_get_current_user_id()`,
  `synergya_admin_menu_capability()`, `synergy()`) — recorded, not fixed,
  requires separate scope authorization.
- **Implementing any provider adapter, or any provider other than Dokan** —
  Dokan is the only initially authorized provider and even its adapter is
  documentation-only at this stage. WCFM, WC Vendors, MultiVendorX, YITH,
  MarketKing and Webkul are not authorized.
- **Starting Milestone 8.6 or any later Phase 8 work** — Phase 8.5 was
  authorized and executed on 2026-12-01 (8.3 on 2026-11-30, 8.4 on
  2026-12-01); all await owner review, and 8.6 is NOT started and remains
  unauthorized.
- Notification-system expansion beyond the existing authorized displays
  (generation/management belongs to Phase 9 per P8-D6).
- Starting Phase 9 or Phase 10 (notification-system development belongs
  to Phase 9 per P8-D6).
- Removing or replacing legacy interfaces (P8-D5: parity must be
  demonstrated and separately approved first).
- Changing any approved financial contract — required changes are reported
  for owner authorization BEFORE implementation.
- Database schema changes/migrations.
- Real payment-provider execution, real-money transactions, Chromium/
  browser-binary installs, unapproved dependencies or infrastructure.
