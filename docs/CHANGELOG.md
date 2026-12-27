# Changelog — Synergy Multivendor Agents

> History record for documentation and governance milestones. Phase
> implementation history before 2026-11-16 is recorded in the phase docs
> ([ROADMAP.md](./ROADMAP.md)) and the detailed records
> ([docs/decisions/](./decisions), [docs/testing/](./testing));
> this changelog covers the canonical documentation system from its
> establishment onward.

## 2026-12-22 — Phase 9 Product Owner acceptance and Phase 10 initialization package (documentation only)

- **Mission type:** documentation, inspection and planning only. No
  application code, test code, assertion, schema, dependency, configuration,
  payment operation or Dokan setting changed; no Git command; Phase 10 not
  started.
- **Phase 9 acceptance:** the Product Owner formally accepted and closed
  Phase 9 on 2026-12-22. Record:
  [docs/phases/phase-09/ACCEPTANCE_RECORD.md](./phases/phase-09/ACCEPTANCE_RECORD.md).
  Verified basis: full E2E regression 41 specs / 181 tests / 177 passed /
  0 failed / 4 pending / 0 skipped, exit 0; spec 28 9/9; specs 39 and 40
  passed; component suite 256/256; PHP unit suites 46/46; static checks 745
  assertions; PHP lint 16 files; build successful; final evidence manifest
  31/31. Qualifications preserved: Dokan-absent BLOCKED; WordPress auto-update
  maintenance window; verification fixture seed prerequisite; MyISAM/MySQL OOM
  risk. Corrective work is handled only through a separate authorized
  corrective side phase.
- **Phase 10 initialization package:** no approved Phase 10 scope exists. New
  documents under `docs/phases/phase-10/`: SCOPE_ASSESSMENT.md,
  EXECUTION_PLAN.md, RISK_AND_TECHNICAL_DEBT_REGISTER.md and
  PHASE_TRANSITION_REPORT.md. Recommended scope (environment readiness,
  regression coverage completion, RC integration verification, RC evidence)
  requires Product Owner approval.
- **Status files:** ROADMAP.md, PROJECT_STATUS.md and DECISIONS.md updated
  with the acceptance and Phase 10 planning status. Phase 9 historical
  reports, evidence and manifests unchanged.

## 2026-12-04 — Phase 9 central notification system implementation (implemented; NOT owner-accepted)

- **Mission type:** implementation. PHP/JS/SCSS/tests/docs changed; no Git
  command; no dependency added; no next phase started; no acceptance declared.
- **Authorization:** complete approved Phase 9 scope from
  [docs/phases/phase-09/](./phases/phase-09) — 188 requirements, 199
  acceptance criteria, `P9-PO-01…P9-PO-29` (no open product question).
- **Delivered:**
  - Durable notification subsystem under `src/Core/Notifications/Durable/`:
    19-table schema, defaults/seed rows, in-memory + `$wpdb` stores, event
    intake, recipient resolution, authorization, category access, lifecycle,
    retention resolver, templates, channels (in-app + `wp_mail` email), queue,
    interactive actions, bulk campaigns, audit hash chain, analytics, vendor
    surface resolver.
  - `NotificationService`, `BulkCampaignService`, `NotificationRuntime`.
  - `src/AdminApp/NotificationAdminApi.php` (list/detail/retry/config/
    preferences/analytics/export/audit/verify/bulk) with
    `manage_options` transport gate and per-request Principal revalidation.
  - Durable `PortalNotificationController` and Dokan/independent
    `VendorNotificationController`; accepted `GET /portal/notifications`
    preserved.
  - Admin screens `Notifications`, `NotificationSettings`, `NotificationBulk`,
    `NotificationAnalytics`; routes/nav; RTK endpoints; en/fa i18n.
  - Portal durable inbox, mutations, preferences, RTL-safe styles, en/fa i18n.
  - Retired `src/Portal/PortalNotificationService.php` after a verified
    backup + SHA-256 record.
- **Verification:** P9 unit **127/127**; `p85 10/10`, `p82 portal 37/37`,
  `p82 Dokan 5/5`, `run.php 18/18`; static **733/733**; PHP lint **61 files
  BAD=0**; build **2/2**; ESLint **0 errors**; Cypress components **216/216**.
- **Blocked / not executed:** live WordPress/MySQL integration; Cypress E2E
  **22 pending / 0 executed** (no `SMA_E2E_BASE_URL`); real Dokan-present
  runtime.
- **Backup:** `D:\wamp64\www\wordpressProjects\_backups\p9-implementation-20261203-182359`
  (verified 18-file manifest + deleted service). Three test-only files edited
  after the manifest are disclosed in the report §3.1; the security harness
  pre-edit state was recovered and the router-shell spec was recovered and
  verified byte-identical to the `p71b-stage2` backup.
- **Verdict:** **IMPLEMENTED — NOT OWNER-ACCEPTED**.
- Full record:
  [docs/phases/phase-09/IMPLEMENTATION_REPORT.md](./phases/phase-09/IMPLEMENTATION_REPORT.md).

## 2026-12-03 — Phase 9 product-decision finalization (documentation only; no implementation)

- **Mission type:** documentation only. No PHP/JS/TS/CSS/migration/test/
  dependency/build/config change; no Git command; implementation not started.
- **Authorization:** Product Owner approved `PO-DEC-01…07`, recorded as
  `P9-PO-23…29`; no implementation authorization granted.
- **Decisions recorded:** Vendor In-App independence from Dokan (`P9-PO-23`);
  Administrator recipient mapping with provisional qualification (`P9-PO-24`);
  historical snapshots + current re-authorization (`P9-PO-25`); predefined
  categories + server-side category access (`P9-PO-26`); Impact Low/Medium/High/
  Severe (`P9-PO-27`); retention 30/90/180/365/permanent with delete/archive rules
  (`P9-PO-28`); per-category field allow-lists (`P9-PO-29`).
- **Questions closed:** `P9-PQ-01, -02, -03, -04a…04d` — no open Product Owner
  question remains.
- **Engineering resolved:** 4 former Group A sub-decisions by PO decisions; 17
  Group B sub-decisions as `ER-01…ER-15`; `TD-07b` (email provider) stays
  deferred on the `wp_mail` baseline.
- **Counts:** 181→**188** normative requirements; 191→**199** acceptance
  criteria; 22→**29** approved decisions. New requirements: `P9-AUD-05`,
  `P9-OWN-11/12`, `P9-CAT-06`, `P9-IMPT-05`, `P9-RET-11`, `P9-SEC-13`; amended
  `P9-CAT-04/05`. New criteria: `AC-OWN-13/14`, `AC-CAT-06`, `AC-IMPT-05`,
  `AC-RET-11/12/13`, `AC-SEC-13`; rewrote `AC-AUD-04`, `AC-OWN-09`, `AC-CAT-04`.
- **Readiness:** **DESIGN-READY — IMPLEMENTATION NOT AUTHORIZED.** Remaining
  blockers: Product Owner authorization; deferred `TD-07b`; environment/test
  prerequisites.
- **Backup:** `D:\wamp64\www\wordpressProjects\_backups\p9-podecisions-20261203-171752`
  (14 files, 504,618 bytes, `same=14 bad=0 missing=0`).
- **Evidence:** `docs/phases/phase-09/RECONCILIATION_REPORT.md`,
  `QA_EVIDENCE.md`.

## 2026-12-02 — Phase 9 Central Notification System documentation set (documentation only; no implementation)

- **Mission type:** documentation only. No PHP/JS/TS/CSS/migration/test/build
  change; no dependency, browser, service or infrastructure installed.
- **Authorization:** Product Owner Phase 9 documentation mission with approved
  product decisions §3.1–§3.22.
- **Delivered:** new `docs/phases/phase-09/` set — PRODUCT_SPECIFICATION.md (22
  approved product decisions P9-PO-01…P9-PO-22; 181 normative requirements),
  ARCHITECTURE.md (existing-engine inventory, target components, threat model,
  15 technical proposals P9-TD-01…P9-TD-15), ACCEPTANCE_CRITERIA.md (191 planned
  criteria), DECISIONS.md (approved decisions, classified technical proposals,
  open product questions P9-PQ-01, -02, -03, -04a…04d, -05, -06, legacy
  reconciliation), IMPLEMENTATION_READINESS.md, and TRACEABILITY_MATRIX.md (all
  181 requirements mapped to ≥1 criterion; all 191 criteria traced back).
- **Reconciled (2026-12-02):** targeted documentation reconciliation corrected
  the requirement count from 174 to 181 (the 7 omitted `P9-I18N-01…07`), split
  PQ-04 into PQ-04a…04d, reframed PQ-06 as UI-presentation-only, distinguished
  Principal ownership / recipient / authorized viewer, and classified all TDs
  into Group A (7 PO decisions) and Group B (15 engineering-resolvable). See
  `docs/phases/phase-09/RECONCILIATION_REPORT.md`.
- **Classified (2026-12-03):** final Product Owner decision-classification
  reconciliation retained `PO-DEC-01…07` as the seven required Product Owner
  decisions; reclassified `PO-DEC-08` (audit protection level) as
  engineering-resolvable (`P9-TD-11b`), `PO-DEC-09` (Email read-state UI) as an
  engineering/UI decision (`P9-TD-04b`), and `PO-DEC-10` (email provider
  selection) as deferred operational (`P9-TD-07b`). Result: 4 Group A + 17
  Group B + 1 deferred operational sub-decisions; seven open product questions
  (`P9-PQ-01, -02, -03, -04a…04d`). Requirements/acceptance counts unchanged
  (181/191). See `docs/phases/phase-09/RECONCILIATION_REPORT.md` §11.
- **Historical reconciliation:** the earlier `docs/decisions/p9-scope-reconciliation.md`
  is reconciled, not deleted; P9-R1 resolved at product-scope level; P9-D1…P9-D8
  remaining parts carried by P9-TD/P9-PQ.
- **Preserved open:** T5 and the Phase 4.7 durable-ledger obligation remain
  open. The Phase 4.7 engine (content-free, recipient-less, in-process ledger;
  one Attribution template/trigger pair; no delivery handler) is **not**
  claimed to satisfy the new specification.
- **Files:** documentation only (7 existing governance docs updated + 6 new
  Phase 9 docs); no source/test/build/config change.
- **Verdict:** **DOCUMENTATION COMPLETE — TECHNICAL DECISIONS REQUIRED**; not
  owner-accepted. Readiness:
  [docs/phases/phase-09/IMPLEMENTATION_READINESS.md](./phases/phase-09/IMPLEMENTATION_READINESS.md).

## 2026-12-02 — Phase 9 scope reconciliation (decision gate; no implementation)

- **Mission type:** scope reconciliation / decision request (documentation
  only). No notification capability implemented.
- **Authorization:** Product Owner authorized *starting* Phase 9.
- **Finding:** `ROADMAP.md` records **"No scope authorized"**; no Phase 9
  specification or acceptance criteria exist; `P8-D6` only defers
  notification-system development to Phase 9; `T5` remains owner-unresolved.
  The Phase 4.7 engine is infrastructure only (content-free, recipient-less,
  in-process ledger; one Attribution template/trigger pair; no delivery
  handler).
- **Decision:** per the mission's scope discipline, nothing was invented or
  implemented. The exact required decisions (P9-R1, P9-D1…P9-D8) are isolated
  with alternatives, consequences and affected acceptance criteria.
- **Files:** documentation only (`docs/decisions/p9-scope-reconciliation.md`
  + six governance docs); no source/test/build/config change.
- **Verdict:** **NOT READY FOR OWNER ACCEPTANCE** — blocked on owner decisions.
  Record:
  [docs/decisions/p9-scope-reconciliation.md](./decisions/p9-scope-reconciliation.md).

## 2026-12-02 — Phase 8.6 hardening & final QA (verification mission)

- **Mission type:** hardening / QA (focused test-infrastructure + localization
  fixes, tests, docs). No new business decision; no accepted business
  behaviour changed.
- **Authorization:** explicit Product Owner authorization to execute Phase 8.6
  after accepting Phase 8.5. Phases 8.1–8.5 remain unchanged baselines.
- **Defect 1 (test harness):** the Phase 2 `sma-admin/v1` harness now defines
  `ABSPATH` and loads `vendor/autoload.php`, matching production, so the Phase
  8.2 `PrincipalAdminApi` route-registration test executes. `run-admin-app-rest.php`
  is now **19/19** on both runtimes (was the only pre-existing full-battery
  failure at 18/19). Test infrastructure only; no production change.
- **Defect 2 (localization):** added `access.offline` to en (`Offline`) and fa
  (`آفلاین`) for the reachable Marketer `offline` access mode; catalogs remain
  **181/181** parity. Regression: Cypress `portal-screens.cy.jsx` (23/23) + 5
  static pins.
- **Verification:** 38/38 unit runners × 2 runtimes (2,158 assertions each);
  static **625/625** × 2; Cypress components **212/212**; PHPUnit unit 18/18 ×
  2; PHPUnit integration **BLOCKED** (34 skips, 0 assertions); Cypress E2E
  **NOT EXECUTED** (22 self-skips); ESLint 0 errors; production build PASS;
  live probe: 8 GET-only portal routes, guest 401, Administrator 403
  `no_identity`, HPOS enabled, Dokan inactive.
- **Preserved:** 8.2 AC-16, 8.2 A10/A11, missing live P7 durable journal,
  Dokan-present acceptance, Cypress E2E, 8.4 live positive client order, 8.5
  T5, Phase 4.7 durable ledger — all remain open/deferred, never claimed as
  passing.
- **Verdict:** **READY FOR OWNER ACCEPTANCE** — not owner-accepted. Full record:
  [docs/decisions/p86-implementation-report.md](./decisions/p86-implementation-report.md).

## 2026-12-01 — Phase 8.5 existing-notifications display (implementation mission)

- **Mission type:** implementation (PHP read-only service/controller/route +
  React section + i18n + tests + docs).
- **Authorization:** P8-D6 + the Product Owner authorization to execute
  Phase 8.5. Phases 8.1–8.4 are unchanged baselines.
- **Factual T5 boundary:** no durable per-user notification store exists in
  the repository or live DB. The only capability is the Phase 4.7 engine,
  whose ledger is content-free, recipient-less and in-process (durable
  persistence BLOCKED; no delivery handler registered). The display
  therefore returns a typed `unavailable` projection with `items: []` and
  refuses unexpected non-empty payloads; no item, category, ownership rule,
  status or read semantic is invented.
- **Delivered:** `PortalNotificationService`, `PortalNotificationController`
  (`GET /portal/notifications`, READABLE only, own controller), guarded
  engine lookup + registration in the existing `rest_api_init` closure,
  additive `notifications` context section, `NotificationsScreen`,
  `getNotifications()` API facade, and en/fa keys (180/180 parity).
- **Security:** accepted participant pipeline (guest 401;
  Administrator/vendor/plain/non-active Marketer 403 `no_identity`;
  unresolved Principal fails closed); no request-derived scope; no
  cross-user/role/vendor/Principal disclosure; no mutation; no new engine
  registration.
- **§7-T5:** remains owner-unresolved; exact questions/impact recorded in
  [docs/decisions/p85-t5-notification-source.md](./decisions/p85-t5-notification-source.md).
- **Verification:** notifications suite 18/18 on PHP 8.2.27 + 7.4.33; static
  harness 620/620 on both runtimes; Cypress component battery 211/211 across
  32 specs (notifications spec 12/12); production build clean; portal ESLint
  clean; live probe confirms the new route alongside the six accepted routes
  and the 8.4 client route (all GET).
- **Verdict:** **READY FOR OWNER ACCEPTANCE** (not owner-accepted).
- Full record: [docs/decisions/p85-implementation-report.md](./decisions/p85-implementation-report.md).

## 2026-12-01 — Phase 8.4 client own-orders surface (implementation mission)

- **Mission type:** implementation (PHP identity/service/REST/host + React
  client surface + CTA integration + tests).
- **Authorization:** P8-D2 + the Product Owner authorization to execute
  Phase 8.4. Phase 8.2 and 8.3 are unchanged baselines.
- **Delivered:** `ClientIdentityResolver`, `ClientOrderService`,
  `ClientPortalRestController` (`GET /portal/client-orders`, READABLE only),
  `ClientPortal` (`synergy-client` My Account endpoint, menu item, mount
  node, CTA render/dedup), `ClientPortalAssets` (`smaClientApp`, scoped
  enqueue, RTL mirror), the client surface of the existing portal bundle
  (`client/config.js`, `client/api.js`, `client/ClientPortalApp.jsx`,
  `index.js` dispatch) and en/fa client keys.
- **Ownership:** buyer id from the session only; every order re-checked
  through the accepted 8.1 `client_order` contract; anonymous, foreign and
  link-only access fail closed; payload is exactly `order_id`,
  `order_status`, factual `attribution_status`.
- **§7-T4:** remains owner-unresolved; no record/conflicting records render
  as an explicit "no attribution record" state, and no business label or
  precedence is invented.
- **Verification:** client suite 12/12 on PHP 8.2.27 + 7.4.33; static
  harness 580/580 on both runtimes; Cypress component battery 199/199
  (client spec 8/8); production build clean; portal ESLint clean; live probe
  confirms the client route, guest 401, administrator 403 and the six
  accepted routes unchanged.
- **Verdict:** **READY FOR OWNER ACCEPTANCE** (not owner-accepted).
- Full record: [docs/decisions/p84-implementation-report.md](./decisions/p84-implementation-report.md).

## 2026-11-30 — Phase 8.3 read-only financial visibility (implementation mission)

- **Mission type:** implementation (PHP service + REST route + React screen +
  tests + build + documentation). No Git command was executed. No dependency,
  browser or infrastructure install was performed. No Phase 6/7 financial
  contract, status vocabulary or balance algorithm was changed.
- **Authorization:** P8-D3 + Product Owner authorization to execute Phase 8.3.
  Phase 8.2 remained the unchanged baseline (33 PASS / 0 FAIL / 0 BLOCKED /
  1 NOT EXECUTED, AC-16); it was not reopened or repeated.
- **Delivered:** `src/Portal/PortalFinancialService.php` (read-only own
  projection with exact signed-minor-unit arithmetic and typed fail-closed
  states); `GET /portal/financials` as the sixth READABLE route in the existing
  `sma-commercial/v1` namespace (`src/Portal/PortalRestController.php`,
  lazy durable provider wired in `src/Plugin.php`); portal
  `FinancialsScreen` + `getFinancials()` + `formatDecimalAmount()` with full
  fa/en key parity; T3 mapping recorded in
  [docs/decisions/p83-t3-ledger-mapping.md](./decisions/p83-t3-ledger-mapping.md).
- **Security:** beneficiary id always from the guarded identity (never
  request-derived); role allow-lists fixed by identity; commissions scoped via
  `attribution.vendor` (fallback `payerVendor`); batches visible only when every
  member resolves to the caller under the selected Principal. A cross-Principal
  financial span withholds every aggregate (`cross_principal_financials`)
  because the durable balance has no vendor dimension. No mutation route and no
  admin-wide branch.
- **Evidence:** new 15-case isolation suite 15/15 on both PHP runtimes; portal
  suite 37/37 both runtimes; Principal 17/17 and Dokan adapter 5/5 both
  runtimes; ALL commercial/financial suites green both runtimes; static harness
  539/539 both runtimes; Cypress component battery 191/191 (22/22 portal specs,
  +6 new financial cases); `npm run build` and portal ESLint clean. The only
  non-green runner is the pre-existing `run-admin-app-rest.php` harness gap
  (missing `PrincipalAdminApi` require, present identically on both runtimes
  and outside the 8.3 change set).
- **Environment limitation:** the live WAMP stack has no P7 durable journal
  schema, so the live payable rollup fails closed (`durable_unavailable`)
  instead of showing a fabricated zero; provisioning the P7 durable journal is
  an environment prerequisite. Dokan-present acceptance and Cypress E2E remain
  NOT EXECUTED (no authorized environment).
- **Verdict:** **READY FOR OWNER ACCEPTANCE** — no acceptance is claimed.
  Full record:
  [docs/decisions/p83-implementation-report.md](./decisions/p83-implementation-report.md).

## 2026-11-22 — Comprehensive business-documentation correction (documentation-only)

- **Mission type:** documentation and governance. **No source, test, frontend,
  build, dependency, configuration, database or Git content change.** No Git
  command was executed in this mission. **Phase 8.2 remains NOT AUTHORIZED /
  NOT STARTED.**
- **Owner-approved decisions recorded — BIZ-D020…BIZ-D027** in
  [docs/decisions/biz-d020-d027-business-operations.md](./decisions/biz-d020-d027-business-operations.md):
  P0 (the single-vendor Principal) remains active after multivendor activation,
  Vendor Principals are independent, and Dokan disable/re-enable and Vendor
  deactivate/reactivate preserve records and require revalidation (BIZ-D020);
  Online/Offline Marketer customer-access and privacy boundaries (BIZ-D021);
  Marketer contract formation, transfer execution, exit, termination and
  suspension appeal (BIZ-D022); Representative probation/promotion/remediation/
  evaluation/inactivity (BIZ-D023); Marketer promotion/automatic demotion/
  suspension authority/commission non-change (BIZ-D024); activity reporting,
  goals and assessments with the task workflow left OPEN (BIZ-D025); the bonus
  setter/funder matrix and earned-bonus protection (BIZ-D026); and Product
  Reference approval/Offer lifecycle/duplicate/merge/archive governance
  (BIZ-D027).
- **Resolved and newly retained open items:** **OPEN-13 / PC-Q4 is RESOLVED by
  BIZ-D020** (retained in the register as RESOLVED for history). New procedural
  details are recorded as **OPEN-21** (Marketer exit/termination),
  **OPEN-22** (Vendor revalidation mechanics), **OPEN-23** (activity-field
  vocabulary) and **OPEN-24** (Reference matching evidence); OPEN-06
  (bonus oversight/payment-stop) and OPEN-17 (severity policy) remain open.
  BIZ-D012 is narrowed to no appeal against level calculation/automatic
  demotion; the separate suspension appeal (BIZ-D022) stands.
- **Documents updated:** [DECISIONS.md](./decisions/DECISIONS.md),
  [ARCHITECTURE.md](./architecture/ARCHITECTURE.md), [ROADMAP.md](./ROADMAP.md),
  [PROJECT_STATUS.md](./PROJECT_STATUS.md), [README.md](../README.md),
  [docs/decisions/README.md](./decisions/README.md),
  [docs/decisions/open-decisions.md](./decisions/open-decisions.md),
  [docs/decisions/p8-d10-principal-cardinality.md](./decisions/p8-d10-principal-cardinality.md),
  [docs/decisions/p8-d9-principal-entity-delegation.md](./decisions/p8-d9-principal-entity-delegation.md),
  [docs/decisions/p82-scope-correction.md](./decisions/p82-scope-correction.md),
  and the domain specifications under [docs/domain/](./domain)
  (Representatives, Marketers, Customer management, Attribution & commissions,
  Goals & bonuses, Product catalogue, Portal & authorization).
- **Pre-change backup:** `_backups/biz-docs-correction-20261122-134622`
  (29 documentation files + SHA-256 manifest, backup self-verified 29/0) outside
  the source tree.

## 2026-11-21 — Consolidated business-model decisions (documentation-only)

- **Mission type:** documentation and governance. **No source, test, frontend,
  build, dependency, configuration, database or Git content change.** No Git
  command was executed in this mission.
- **Owner-approved decisions recorded — BIZ-D001…BIZ-D019.** The decisions
  cover: Representative multi-Principal participation (BIZ-D001); one active
  Representative per Marketer (BIZ-D002); direct Representative→Marketer
  hierarchy with nested parentage excluded from the MVP (BIZ-D003); Marketer
  attachment to the Representative, not directly to a Principal (BIZ-D004);
  scoped Marketer suspension when a Representative–Principal relationship ends
  (BIZ-D005); Marketer-transfer consent by Marketer + previous + new
  Representative (BIZ-D006), **no** Administrator approval (BIZ-D007), **no**
  full-settlement prerequisite (BIZ-D008), and previous-performance visibility
  without confidential financials (BIZ-D009); Representative demotion modes
  (BIZ-D010); automatic Marketer demotion with Administrator
  suspend/remediation (BIZ-D011); no Marketer appeal right (BIZ-D012);
  suspension ≠ termination (BIZ-D013); Representative levels Basic/Senior/Elite
  (BIZ-D014); Marketer levels Basic/Silver/Gold/Elite (BIZ-D015); WooCommerce
  as product-data source of truth (BIZ-D016); Product Reference as separate
  identity/matching (BIZ-D017); no per-Offer Administrator approval
  (BIZ-D018); and historical-integrity protection (BIZ-D019).
- **New records:** [docs/decisions/](./decisions)
  `biz-d001-d005-principal-representative-marketer-model.md`,
  `biz-d006-d009-marketer-transfer.md`,
  `biz-d010-d015-performance-levels-demotion.md`,
  `biz-d016-d018-product-catalog.md`,
  `biz-d019-historical-integrity.md`; navigation
  [docs/decisions/README.md](./decisions/README.md); open register
  [docs/decisions/open-decisions.md](./decisions/open-decisions.md).
- **New domain specifications:** [docs/domain/](./domain)
  Representatives, Marketers, Customer management, Attribution & commissions,
  Goals & bonuses, Product catalogue, Portal & authorization.
- **Index/architecture/status updated:** [DECISIONS.md](./decisions/DECISIONS.md) (BIZ
  section + open-register link), [ARCHITECTURE.md](./architecture/ARCHITECTURE.md) (approved
  business-model section), [ROADMAP.md](./ROADMAP.md) (Phase 8 paragraph),
  [PROJECT_STATUS.md](./PROJECT_STATUS.md) (current status, backup, next steps,
  not-authorized list), [README.md](../README.md) (docs table).
- **Corrections recorded, not silently rewritten:** Marketer transfer no longer
  requires Administrator approval (BIZ-D007) or full settlement (BIZ-D008);
  Marketer demotion is automatic (BIZ-D011); Representative demotion supports
  Administrator-approved and automatic modes (BIZ-D010); Marketers have no
  independent appeal right (BIZ-D012); a Marketer remains with the
  Representative when one Principal relationship ends (BIZ-D005); Product
  References are separate from WooCommerce data (BIZ-D016/BIZ-D017); no
  per-Offer Administrator approval (BIZ-D018). These replace earlier
  **proposal-level** assumptions; no formal phase decision is superseded.
- **Status:** the BIZ decisions are **Accepted as business rules — NOT
  implemented**. Numeric criteria, formulas, thresholds, Principal
  persistence/delegation/mapping, `synergyAgent` disposition, `C82-DEF-1`
  remediation, the Representative-to-Marketer task workflow and the corrected
  8.2 scope remain **OPEN**. **Phase 8.2 remains NOT AUTHORIZED / NOT
  STARTED.**
- **Backup:** `D:\wamp64\www\wordpressProjects\_backups\biz-decisions-docs-20261121-214028`
  — 18 documentation files / 404,353 bytes + SHA-256 manifest, verified
  `0 mismatches`.

## 2026-11-20 — P8-D10 single-vendor Principal cardinality & final Phase 8.2 proposal (documentation-only)

- **Mission type:** documentation and governance. **No source, test,
  frontend, build, dependency, configuration, database or Git content
  change.** No Git command was executed in this mission.
- **Owner-approved decision recorded — P8-D10:** in single-vendor mode
  exactly **one active Principal exists per site** for the MVP. The
  architecture must **not** be inherently limited to one Principal: a future
  multi-Principal path stays open, Principal-scoped APIs take an explicit
  Principal reference, and no global singleton is hard-coded. The MVP adds no
  multi-Principal operation (no switcher, no aggregation, no multi-Principal
  administration). The P8-D9 ownership/administration separation is
  unchanged; multivendor mode has one Principal per validated Vendor.
- **New records:**
  [docs/decisions/p8-d10-principal-cardinality.md](./decisions/p8-d10-principal-cardinality.md)
  — decision, design implications, verified findings, integrity
  requirements, risks PC-R1…PC-R7, open questions PC-Q1…PC-Q6 and owner
  decisions PC-D1…PC-D3; and
  [docs/decisions/p82-final-proposal.md](./decisions/p82-final-proposal.md)
  — the consolidated, implementation-ready Phase 8.2 proposal (scope/users,
  MVP capabilities, authorization, API/UI, legacy coexistence, Dokan
  boundary, dependency classification, acceptance criteria AC-1…AC-34,
  exclusions).
- **Annotations, not deletions:** P8-D4's Vendor-portion supersession and
  P8-D5's legacy-coexistence reaffirmation are marked explicitly; P8-D7,
  P8-D8, P8-D9 and the corrected-8.2 correction record remain intact.
- **Proposal consolidation:** the final proposal replaces the proposal
  portion of [p82-scope-correction.md](./decisions/p82-scope-correction.md)
  §7–§9 as the implementation reference; the correction record remains the
  authoritative provenance/assessment record. **Corrected 8.2 remains
  PROPOSAL ONLY — NOT AUTHORIZED — NOT STARTED.**
- **Git metadata clarification recorded:** the `.git/index` change observed
  after the P8-D9 mission is attributable to the read-only `git status`
  invoked in that mission (index stat-cache refresh); no content or history
  change is claimed as verified. Evidence and unknowns are recorded in
  [QA_EVIDENCE.md](./testing/QA_EVIDENCE.md).
- **Canonical docs updated:** `DECISIONS.md`, `ARCHITECTURE.md`,
  `ROADMAP.md`, `PROJECT_STATUS.md`, `QA_EVIDENCE.md`, `GOVERNANCE.md`,
  `CHANGELOG.md`, `README.md`, `docs/decisions/p8-scope-proposal.md`,
  `docs/decisions/p82-scope-correction.md`,
  `docs/decisions/p8-d9-principal-entity-delegation.md`,
  `docs/testing/test-matrix.md`.
- **Evidence:** backup
  `D:\wamp64\www\wordpressProjects\_backups\p8d10-docs-20261120-095532`
  (88,617 files / 405,271,658 bytes, VERIFIED); post-mission
  documentation-only compare recorded in [QA_EVIDENCE.md](./testing/QA_EVIDENCE.md).

## 2026-11-19 — P8-D9 standalone Principal entity & delegated administration (documentation-only)

- **Mission type:** read-only architecture review + documentation. **No
  source, test, frontend, build, dependency, configuration, database or Git
  change.** No Principal entity, grant, delegation service, capability,
  schema or migration was implemented.
- **Owner-approved decision recorded — P8-D9:** the Principal
  (business-ownership identity) must be a **separate entity from the
  WordPress System Administrator account**. Single-vendor: a standalone
  Principal represents the business owner; the System Administrator is
  initially authorized to administer it; administration may be delegated
  without transferring ownership; revoking delegation does not affect
  ownership, agreements, commissions or financial history; changing the
  WordPress administrator does not change the Principal. Ownership,
  administration and delegation are three separate concepts.
- **Multivendor reconciliation:** each valid Vendor is an independent
  Principal whose administration stays inside the provider dashboard; the
  single-vendor delegation model is not assumed to apply; the Synergy My
  Account portal remains exclusive to Representatives and Marketers; no
  Vendor portal is introduced.
- **New record:** [docs/decisions/p8-d9-principal-entity-delegation.md](./decisions/p8-d9-principal-entity-delegation.md)
  — conceptual Principal model, five distinct identities, verified
  current-state findings (WP-user-id vendor bindings, capability-based
  admin gates, reference-based financial ledger), security properties,
  audit-event candidates, migration risks R1–R12, open questions Q1–Q8 and
  owner decisions DP-1–DP-8.
- **Annotations, not deletions:** P8-D7's single-vendor phrase is refined
  (the administrator **administers** a standalone Principal); every other
  P8-D7 clause stands; P8-D8 is unchanged; P8-D4 remains superseded on the
  Vendor portion.
- **Corrected Phase 8.2:** amended only where the Principal's meaning is
  used — still **PROPOSAL ONLY / NOT AUTHORIZED**, and explicitly **not**
  expanded into a Principal-administration or delegation UI.
- **Observed legacy inconsistency recorded (not fixed):**
  `src/RepresentativeRestController.php` references
  `synergy_get_current_user_id()`, `synergya_admin_menu_capability()` and
  `synergy()`, which are not defined in this plugin.
- **Canonical docs updated:** `DECISIONS.md`, `ARCHITECTURE.md`,
  `ROADMAP.md`, `PROJECT_STATUS.md`, `QA_EVIDENCE.md`, `GOVERNANCE.md`,
  `CHANGELOG.md`, `README.md`, `docs/decisions/p8-scope-proposal.md`,
  `docs/decisions/p82-scope-correction.md`,
  `docs/testing/test-matrix.md`.
- **Evidence:** backup
  `D:\wamp64\www\wordpressProjects\_backups\p8d9-docs-20261119-120624`
  (88,616 files / 405,218,376 bytes, VERIFIED); post-mission documentation-only
  compare recorded in [QA_EVIDENCE.md](./testing/QA_EVIDENCE.md).

## 2026-11-19 — Phase 8.2 architecture correction & documentation rebaseline (documentation-only)

- **Mission type:** documentation and read-only architecture review. **No
  source, test, frontend, build, dependency, configuration, database or Git
  change.** No implementation of the corrected scope; 8.3 not started.
- **Owner-approved decisions recorded:** **P8-D7** (clarified
  Principal/Vendor/Representative/Marketer model — single-vendor: System
  Administrator is sole Principal *(that single-vendor phrase was later
  refined the same day by **P8-D9** — see the entry above)*; multivendor:
  each valid Vendor is an
  independent Principal; Vendors use the provider dashboard, Administrators
  use `wp-admin`; the Synergy My Account portal is exclusively for
  Representatives and Marketers; `synergyAgent` proves no identity; legacy
  Representative dashboard stays) and **P8-D8** (provider-adapter
  architecture; core provider-neutral; Dokan the only initially authorized
  provider and optional; other providers not authorized).
- **8.2 delivered implementation: NOT ACCEPTED.** The `vendor-portal`
  endpoint, its Vendor Portal framing and the `synergyAgent` gate conflict
  with P8-D7. The gate is held by Representatives and Administrators and
  never by a Dokan `seller`; the vendor-of-record rule is additionally
  broken by the recorded `synergy_get_option()` defect.
- **New record:** [docs/decisions/p82-scope-correction.md](./decisions/p82-scope-correction.md)
  — model, identity/ownership analysis, provider contract and state matrix,
  8.2 assessment (invalid assumptions, reusable infrastructure, redesign,
  retirement recommendations), corrected scope, acceptance criteria,
  downstream impact, open questions and owner decisions.
- **Corrected 8.2 proposed, NOT authorized:** *Unified My Account and
  Representative/Marketer Portal MVP* — identity-aware portal for
  Representatives/Marketers, server-side Principal/ownership enforcement,
  provider-neutral boundary, legacy coexistence; reuse the 8.2 host/asset/
  build infrastructure, replace the vendor-shaped endpoint/navigation/
  screens and retire `/me/products`.
- **Defect recorded (not fixed):** `C82-DEF-1` —
  `CommercialGateway::permittedSellerRoles()` passes an array as the option
  group to the 3-argument `synergy_get_option()`, so the vendor-of-record
  rule evaluates empty in production; the 2-argument test stub masks it.
- **Canonical docs updated:** `DECISIONS.md`, `ARCHITECTURE.md`,
  `ROADMAP.md`, `PROJECT_STATUS.md`, `QA_EVIDENCE.md`, `GOVERNANCE.md`,
  `CHANGELOG.md`, `docs/decisions/p8-scope-proposal.md`,
  `docs/testing/test-matrix.md`.
- **Evidence:** previous 8.2 test results preserved but their identity
  fixtures flagged as non-production; full assessment and the
  documentation-change compare are recorded in
  [QA_EVIDENCE.md](./testing/QA_EVIDENCE.md). Backup:
  `D:\wamp64\www\wordpressProjects\_backups\p82-correct-docs-20261119-105433`
  (88,615 files, 405,147,526 bytes, VERIFIED).

## 2026-11-18 — Milestone 8.2 executed (Unified My Account & Vendor Portal MVP)

- **Scope:** Milestone 8.2 of the owner-approved Phase 8 scope
  ([docs/decisions/p8-scope-proposal.md](./decisions/p8-scope-proposal.md)
  §8.2), binding on P8-D1..D6. Additive only: **no new REST namespace**,
  no separate admin panel, no wp-admin requirement for ordinary users, no
  financial visibility (8.3), no client portal (8.4), no notification work
  (8.5), no hardening work (8.6). Stopped before 8.3 pending owner review.
- **New My Account host:**
  [VendorPortal.php](src/Portal/VendorPortal.php) (new) registers the
  `vendor-portal` endpoint UNCONDITIONALLY on `init` via
  `add_rewrite_endpoint( self::ENDPOINT, EP_ROOT | EP_PAGES )` (URL parsing
  is not authorization), flushes rewrite rules exactly once per marker
  option `sma_portal_rewrite_version` (`'1'`), APPENDS the menu item only
  when `current_user_can( 'synergyAgent' )` (guests / customers /
  representatives / plain admins receive the array back unchanged, P8-D5
  ordering preserved), re-checks the same capability in the endpoint
  content callback before emitting markup, and renders the React mount node
  `#sma-portal-root`. It invokes **zero** `dokan_*` functions (P8-D1).
- **New asset layer:** [VendorPortalAssets.php](src/Portal/VendorPortalAssets.php)
  (new) enqueues only on the portal view of an account page for a seller —
  `build/portal-app` manifest glob `sma-portal*`, `filemtime` version, the
  generated `.rtl.css` mirror on RTL sites, and a `smaPortalApp`
  localization payload (REST root of the EXISTING `sma-commercial/v1`,
  `wp_rest` nonce, currency symbol, My Account URL, language). Every
  WooCommerce touchpoint is `function_exists`-guarded, so the portal is
  fail-safe with WC absent and never fatals.
- **Boot wiring:** [Plugin.php](../src/Plugin.php) gains the private
  `$vendorPortal` property and a `portal_boot` block executed AFTER
  `commercial_boot( $kernel )`. The portal is deliberately NOT a kernel
  service: the boot pin (16 services) and the `rest_api_init` pin (4x) are
  untouched, and no `rest_api_init` hook is added.
- **New read-only route `GET /me/products`** in the EXISTING
  [CommercialRestController.php](../src/Commercial/Shared/CommercialRestController.php)
  (`sma-commercial/v1`, `WP_REST_Server::READABLE`, transport gate
  `require_participant`, callback gate `userCan( actorId, 'synergyAgent' )`
  → `403 sma_commercial_forbidden`), backed by
  [CommercialGateway.php](../src/Commercial/Shared/CommercialGateway.php)
  `vendorProducts()` — a `get_posts` query scoped by `author => $vendorId`
  (200 rows max, `[]` for invalid actors). Payload is catalog-only
  (`id` / `title` / `status` / `date` / `permalink`): no price, commission,
  balance or settlement field, and no WooCommerce API dependency.
- **New React host `frontend-portal/`** — `src/index.js`, `config.js`,
  `api.js` (GET-only, nonce-carrying, 401/403/network/server error shapes),
  `hooks/useResource.js`, `utils/format.js` (formatting only; safe-link
  scheme filter), `i18n/{index.js,en.json,fa.json}` (30 keys, parity
  asserted), `components/{StateBlocks.jsx,LanguageToggle.jsx}`,
  `screens/{DashboardScreen,AgreementsScreen,ProductsScreen}.jsx`,
  `app/PortalApp.jsx`, `styles/index.scss` (logical properties, RTL-safe,
  `sma-portal`-namespaced). Screens: overview (counts + active count),
  agreements (identity/category/status/validity — contract `terms` never
  rendered), products (catalog + safe permalink). No mutation affordance
  anywhere; the UI performs no authorization (the server does).
- **Build/lint/test config:** [webpack.config.js](../webpack.config.js) now
  exports TWO independent compilers (`sma-admin` → `build/admin-app`,
  `sma-portal` → `build/portal-app`), each with its own `output.path` and
  `clean:true`, so neither build can delete the other's artifacts;
  [cypress.config.js](../cypress.config.js) reads the first compiler through
  an `Array.isArray` guard; [eslint.config.js](../eslint.config.js) and the
  `lint` script cover `frontend-admin` + `frontend-portal`. **Build
  verified:** `npm run build` → both compilers succeed, admin entry hashes
  byte-identical (`sma-admin.0876c5047346d0ed18bb.js` /
  `sma-admin.12f22d668183bd5c188d.css`), portal output
  `build/portal-app/js/sma-portal.494c2dffd17ddaf0aff2.js` + css + `.rtl.css`
  + Vazirmatn fonts. `npm run lint`: **0 errors** (9 pre-existing admin
  warnings, none in `frontend-portal`).
- **Tests:** new `tests/unit/run-p82-portal.php` — **22/22 on PHP 8.2.27
  and 7.4.33** (endpoint registration/flush marker, menu matrix, mount
  node, scoped assets + RTL mirror, WC-absent fail-safe, manifest
  fail-safe, route namespace/method/gate, guest 401 + direct-callback 403,
  non-seller incl. plain admin 403, author scoping for two vendors, admin
  capability ≠ ownership, catalog-only payload, legacy
  `RepresentativeDashboard` coexistence). Supporting stubs:
  `tests/unit/support/p82-portal-stubs.php` (new) plus additive
  `author` support and `WP_REST_Response::get_data()` in
  `tests/unit/support/commercial-wp-stubs.php`. Static harness
  `tests/security-phase1-static.php` +13 P8.2 call sites → **447/447 on
  both runtimes**. New Cypress component specs
  `cypress/components/portal-screens.cy.jsx` (12) +
  `portal-i18n.cy.jsx` (4) with `cypress/support/mountPortal.jsx` →
  component battery **29 specs / 178 tests passing**.
- Pre-change backup `p82-impl-20261117-231421` (88,571 files, SHA-256
  manifest, self-compare 0/0/0) — post-mission live-tree compare
  **changed=14, missing=0, added=44**, every path reconciled to 8.2 — see
  [QA_EVIDENCE.md](./testing/QA_EVIDENCE.md). No Git operation was performed. No
  financial contract, DB schema, notification, client-portal or hardening
  change. **Milestone 8.3 NOT started.**

## 2026-11-17 — CV-8.1 corrective verification (owner-directed; Phase 8.1 review concerns)

- **Objective A — resolver registration failure observability:** the
  silent `catch` around the portal-resolver wiring in
  [Plugin.php](../src/Plugin.php) was replaced by the extracted
  `wire_portal_ownership_resolvers()` method (same call site in
  `instances()`, same boot-safety semantics) which now records a wiring
  exception through the EXISTING Core logging infrastructure
  ([Logger.php](../src/Core/Logging/Logger.php), dedicated `core.access`
  channel, warning level, exception CLASS name only — scrub-safe, raw
  payloads never expanded per the P4.1 rule). Logging itself is caged in
  a nested try/catch so a logger failure can never break the boot;
  successful registration logs nothing. No new logging subsystem,
  dependency, UI, or notification mechanism.
- **Objective B — Dokan partial-availability safety:** audit found
  `synergy_represetative_form_field()` invokes THREE Dokan functions
  (`dokan_get_seller_registration_form_data`, `dokan_get_option`,
  `dokan_get_terms_condition_url`) but only the first was guarded;
  `add_representative_checkbox()` invokes only the guarded one. The two
  unguarded calls now carry per-call `function_exists` guards with `''`
  fallbacks — exactly the values the Dokan-present code treats as
  "terms disabled" — so partially-available Dokan can no longer fatal
  and valid Dokan-present behavior is unchanged.
- **Tests:** `tests/unit/run-p81-access.php` grew 17 → **22 cases**
  (wiring success-silent / exception-logged / logging-failure-swallowed;
  Dokan partial availability; unexpected/incomplete form-data shapes)
  + `sma81_enable_dokan_partial()` in
  `tests/unit/support/p81-case-stubs.php`; static harness +4 CV-8.1
  assertion call sites → **429/429 both runtimes**, RED proven against
  the pre-correction tree. Full unit battery **33/33 both runtimes**;
  `php -l` clean on all 4 changed files on both runtimes.
- Pre-change backup `p81-cv-20261117-223220` (SHA-256 manifest,
  self-compare 0/0/0) — see [QA_EVIDENCE.md](./testing/QA_EVIDENCE.md). No
  financial contract, DB schema, portal UI/route, legacy-interface, or
  Git change. Milestone 8.2 NOT started.

## 2026-11-17 — Milestone 8.1 executed (Phase 8 implementation mission, source + tests)

- **Milestone 8.1 — Access / Identity Foundation + Dokan Optional
  Integration Guards — implemented** within the owner-approved Phase 8
  scope (P8-D1..D6), stopped before 8.2 pending owner review of the 8.1
  report. Production changes:
  [OwnershipResolverInterface.php](../src/Core/Access/OwnershipResolverInterface.php),
  [ClientOrderOwnershipResolver.php](../src/Core/Access/ClientOrderOwnershipResolver.php),
  [VendorProductOwnershipResolver.php](../src/Core/Access/VendorProductOwnershipResolver.php)
  (new), [AccessManager.php](../src/Core/Access/AccessManager.php)
  (fail-closed resolver registry — built-in `withdraw_record` contract
  byte-identical, unregistered types still denied, duplicates/built-in
  overrides refused), [Plugin.php](../src/Plugin.php) (resolver wiring after
  kernel boot, never aborting boot; P8-D1 Dokan guards in both
  seller-registration callbacks — missing Dokan renders nothing instead of
  causing a fatal error). No financial contract, DB schema, legacy
  interface, or Git change.
- **Tests added:** `tests/unit/run-p81-access.php` (17 cases) +
  `tests/unit/support/p81-case-stubs.php` — 17/17 PASS on PHP 8.2.27 AND
  7.4.33, including the REAL `SMA\Plugin` boot with Dokan-absent/present
  callback rendering; static harness `tests/security-phase1-static.php`
  +16 P8 assertions → **425/425 both runtimes** (RED pre-change at 403,
  verified on the backup tree). Full unit battery **33/33 runner scripts
  exit 0 on BOTH runtimes**; `php -l` clean on all 8 changed/new files on
  both runtimes. Cypress E2E NOT EXECUTED (no `SMA_E2E_BASE_URL`);
  PHPUnit integration BLOCKED (no isolated WP env) — never fake-passed.
- Pre-change full-tree backup `p81-impl-20261117-214009` with SHA-256
  manifest (88,566 files, self-compare 0/0/0) — see
  [QA_EVIDENCE.md](./testing/QA_EVIDENCE.md).

## 2026-11-17 — P8 owner decisions approved; consolidated scope (Phase 8 alignment mission, documentation-only)

- **Owner decisions P8-D1..D6 recorded as APPROVED** (owner instruction,
  2026-11-17): Dokan optional+guarded (P8-D1); client = authenticated
  WooCommerce customer with own-order access only, no anonymous/link-only
  access (P8-D2); read-only own financial visibility for vendors/
  representatives — no cross-user data, no mutations (P8-D3); WooCommerce
  My Account as the unified portal entry, React where compatible, no
  separate user-facing admin panel, ordinary users never need wp-admin
  (P8-D4); legacy coexistence — additive My Account endpoints, no legacy
  removal until separately approved parity, settlement admin UI outside
  Phase 8 (P8-D5); notification display-only in Phase 8, generation/
  management deferred to Phase 9 (P8-D6). Indexed in
  [DECISIONS.md](./decisions/DECISIONS.md).
- **Consolidated Phase 8 scope** rewritten in
  [docs/decisions/p8-scope-proposal.md](./decisions/p8-scope-proposal.md):
  verified current-state inventory, consolidated scope (vendor/client/
  representative portal integration, My Account integration, identity &
  authorization boundaries, read-only financial visibility, existing
  notification display, legacy coexistence, Dokan safeguards,
  security/isolation/regression requirements), milestones 8.1–8.6 each
  with objective/in-scope/exclusions/dependencies/acceptance criteria/
  test evidence, 11-row QA matrix, and six explicit unresolved technical
  questions (T1–T6). Status: **PENDING OWNER FINAL APPROVAL —
  IMPLEMENTATION NOT AUTHORIZED**.
- Documentation-only mission: pre-change full-tree backup
  `p8-docs-20261117-210324` with SHA-256 manifest (see
  [QA_EVIDENCE.md](./testing/QA_EVIDENCE.md)); no source, DB, infrastructure, or
  Git changes.

## 2026-11-17 — Phase 7 closed; Phase 8 planning (Phase 8 planning mission)

- **Phase 7 formally owner-accepted and closed** per the owner instruction
  of 2026-11-17 (recorded in [ROADMAP.md](./ROADMAP.md) and
  [PROJECT_STATUS.md](./PROJECT_STATUS.md) as an owner statement; P7.5's
  execution record in
  [docs/decisions/p75-scope-acceptance.md](./decisions/p75-scope-acceptance.md)
  stands as delivered). Standing limitations remain visible.
- **Phase 8 scope PROPOSAL drafted** (READ-ONLY recon; no source changes):
  [docs/decisions/p8-scope-proposal.md](./decisions/p8-scope-proposal.md)
  — verified current-state inventory (vendor/seller gating, participant
  `/me/*` REST, client-side gap, frontend/API surface, reusable services),
  proposed Vendor/Client Portal scopes, access boundaries, workflows,
  API/frontend/integration requirements, security & data-isolation, UX/RTL,
  testing strategy, exclusions, deliverables, acceptance criteria, and
  sub-phase milestones 8.1–8.6. **Explicitly a PROPOSAL — Phase 8
  implementation NOT authorized and NOT started.** Six open owner
  decisions recorded in the proposal §9 (Dokan dependency, client
  identity, participant financial-read boundary, portal host, legacy
  template coexistence, notification phase boundary).
- Repository-wide search confirmed **no owner-approved Phase 8
  requirements exist in the repository** — the proposal derives from the
  pinned phase title + recon and awaits owner-supplied requirements.

## 2026-11-16/17 — P7.5 executed (documentation-governance mission, Part B)

P7.5 — Security, Configuration, UX & Final QA — executed within the
authorized scope ([docs/decisions/p75-scope-acceptance.md](./decisions/p75-scope-acceptance.md),
execution record §6). Owner review/acceptance pending; Phase 7 NOT closed.

- **Security remediations (5)** on the legacy withdraw surface only — no
  financial contract touched: reflected-XSS via unescaped
  `$_GET['results']` / `$_GET['wid']` echoes; stored-XSS chain via
  unescaped withdraw descriptions (list/archive/admin-edit); raw
  `$wpdb->last_error` exposure replaced with a generic message; amount
  numericity validation added (`check_synergy_representative_withdraw`
  scalar + `is_numeric` guard; `number_format()` display guards in three
  templates).
- **Verified sound (no change):** payment-callback chain (HMAC fail-closed,
  durable replay ledger, uniform 401s), REST financial-route capability
  boundaries (manage_options), financial-engine authorization ports, all
  configuration surfaces (fail-closed defaults verified across
  modules/currencies/callback-secret/pool/hierarchy/schema-installer).
- **Proposals recorded (NOT implemented, owner decisions):** label typos
  ('Submited'/'Commisions' — requires fa_IR translation regeneration;
  msgfmt unavailable); settlement-lifecycle admin UI (REST/JSON-only
  today).
- **Test regressions added (never weakened):** 21 static-harness assertions
  (P7.5-S1..S5) — RED proven pre-fix, GREEN post-fix on both runtimes; 3
  new child-process validation cases in the REP-WD-1 suite (14→17) with
  the behavioral RED demonstrated against the verified pre-fix backup tree
  (PHP 7.4.33 accepted a non-numeric amount; PHP 8.2 rejected it only
  accidentally).
- **Final QA battery (all [fresh]):** static 403/403 on PHP 8.2.27 AND
  7.4.33; unit 18/18 both; **all 32 unit runner scripts exit 0 on both
  runtimes** (P7.1–P7.4 regression intact); Cypress component battery
  **27 specs / 162 tests ALL PASS** (one environment-level Electron launch
  false start; clean retry 100%); Cypress E2E gate-run **20/20
  self-skipped, exit 0** (NOT EXECUTED, never a false pass); PHPUnit
  integration BLOCKED (no isolated WP env).
- Evidence counts reconciled against fresh runs:
  [QA_EVIDENCE.md](./testing/QA_EVIDENCE.md) and
  [docs/testing/test-matrix.md](./testing/test-matrix.md) +
  [docs/testing/release-gates.md](./testing/release-gates.md) updated
  (static-harness self-report convention; Cypress 27/162 verified).

## 2026-11-16 — Canonical documentation system established (documentation-governance mission, Part A)

- Created the canonical documentation set at the repository root:
  [README.md](../README.md), [ROADMAP.md](./ROADMAP.md),
  [PROJECT_STATUS.md](./PROJECT_STATUS.md), [DECISIONS.md](./decisions/DECISIONS.md),
  [ARCHITECTURE.md](./architecture/ARCHITECTURE.md), [QA_EVIDENCE.md](./testing/QA_EVIDENCE.md),
  [GOVERNANCE.md](./governance/GOVERNANCE.md), [CHANGELOG.md](./CHANGELOG.md), plus the
  P7.5 scope & acceptance record
  [docs/decisions/p75-scope-acceptance.md](./decisions/p75-scope-acceptance.md).
- Existing operational docs reused and linked, not duplicated:
  `docs/testing/release-gates.md`, `docs/testing/test-matrix.md`,
  `docs/testing/architecture.md`, `docs/decisions/p74-owner-decisions.md`.
- Verified baseline backup taken BEFORE any documentation change:
  `D:\wamp64\www\wordpressProjects\_backups\p75-docs-20261116-165732`
  (full tree, 385.53 MB) with SHA-256 manifest.
- Recorded P7.4 as **owner-accepted and closed 2026-11-16** (owner
  instruction) with its limitations (deferred real multi-process MySQL
  verification; blocked real payment-provider execution) kept visible.
- Recorded P7.5 as **authorized to begin** with its authorized scope.
- Reconciled evidence-count inconsistencies against fresh runs:
  static security harness live self-report **381/381 PASS** (PHP 8.2.27)
  supersedes the "161"/"173" figures; unit runner **18/18**; Cypress
  spec census **27 component-battery specs** (23 components + 4 unit;
  the 162-test count pending a fresh run in the P7.5 battery).
- Flagged historical gaps explicitly (per-phase acceptance records for
  Phases 1–6 and P7.1–P7.3 not located in the repository; P7-D05.3
  detailed record not located; out-of-repo SEC/D finding write-ups) — see
  [DECISIONS.md](./decisions/DECISIONS.md) recovery queue and
  [QA_EVIDENCE.md](./testing/QA_EVIDENCE.md).

## 2026-11-16 — P74-D4 implemented and P7.4 closed (prior mission) [history]

- P74-D4 (shared representative lease extends to representative-debiting
  refunds) implemented in `src/Commercial/Attribution/RefundService.php`
  with red/green suites (`run-core-financial-p72.php` section J3 t90–t101,
  t87e; `run-core-financial-p74.php` t29), full battery green on both PHP
  runtimes; record added to
  [docs/decisions/p74-owner-decisions.md](./decisions/p74-owner-decisions.md).
- P7.4 explicitly owner-accepted and closed on 2026-11-16 (owner
  instruction; recorded in [ROADMAP.md](./ROADMAP.md)).
