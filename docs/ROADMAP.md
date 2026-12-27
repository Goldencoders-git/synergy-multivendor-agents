# Project Roadmap — Synergy Multivendor Agents

> Canonical phase roadmap, established 2026-11-16. The phase structure below
> is the approved structure and MUST NOT be renamed, merged, removed or
> reordered ([GOVERNANCE.md](./governance/GOVERNANCE.md) §1).
>
> **Evidence legend:**
> - **[repo]** — status backed by evidence in this repository (test
>   harnesses, docs/testing records, backup manifests).
> - **[owner]** — status stated explicitly by the owner (recorded where it
>   happened; conversation-instruction evidence is noted as such).
> - **[unverified]** — historical work with no owner-acceptance record
>   located in the repository; listed for historical recovery.
>
> Status vocabulary: `completed`, `owner-accepted` (completed + explicit
> owner acceptance), `authorized-not-started`, `in-progress`, `blocked`,
> `deferred` (inside a phase), `not-started`.

## Approved phase structure

| Phase | Title | Status |
|---|---|---|
| 1 | Backend Cleanup & Stabilization | completed [repo] |
| 2 | React Frontend Rebuild | completed [repo] |
| 3 | Frontend Testing Infrastructure | completed [repo] |
| 3.1 | Frontend Defect Remediation | completed [repo] |
| 3.2 | Testing & Build Standardization | completed [repo] |
| 4 | Core Architecture & Modular Foundation | completed [repo] |
| 5 | Commercial Roles & Agreement Management | completed [repo] |
| 6 | Attribution & Commission Engine | completed [repo] |
| 7 | Financial Engine & Settlement | **owner-accepted and closed 2026-11-17** [owner] |
| 8 | Vendor & Client Portals | **planning-in-progress** — owner decisions P8-D1..D6 approved 2026-11-17; consolidated scope pending final approval; implementation NOT started [repo] |
| 9 | Notification & Administration | **owner-accepted and closed 2026-12-22** [owner] — verification baseline in report §21.10; Dokan-absent remains BLOCKED; see [ACCEPTANCE_RECORD.md](./phases/phase-09/ACCEPTANCE_RECORD.md) |
| 10 | Integration, QA & Release Candidate | **not-started** — scope assessment and execution plan prepared 2026-12-22; scope **NOT authorized** [repo] |

## Phase dependency & boundaries

- Phases 1–3 (backend stabilization, React rebuild, frontend testing
  infrastructure + remediation + standardization) precede everything.
- Phase 4 (Core kernel: bootstrap, roles, identity/access, events,
  contracts, Module Manager, financial engine service, notifications)
  is the foundation all later phases register into.
- Phase 5 (commercial modules) depends on Phase 4 module/contract surfaces.
- Phase 6 (attribution & commission) depends on Phase 5 agreements and
  registers obligations ONLY through the Phase 4.6 financial engine.
- Phase 7 (financial engine & settlement) depends on Phase 6 obligations.
- Phase 8 (vendor & client portals) depends on Phase 7 closing.
- Phase 9 (notification & administration) and Phase 10 (integration/QA/RC)
  follow.

## Phase detail and status

### Phase 1 — Backend Cleanup & Stabilization — completed [repo]
Backend cleanup with a security-hardening track: REP-AUTH-1 (representative
AJAX gates), REP-AUTH-2 (verify-form self-service), REP-WD-1 (withdraw
handlers), R.EXT-1 (price overflow rejection), SEC-018-class removal,
credential-literal cleanup (partial, owner-side rotation still open). All
remediated items carry executable red/green regressions; the standing
regression harness is `tests/security-phase1-static.php`.
Evidence: `docs/testing/test-matrix.md`, `docs/testing/release-gates.md`.

### Phase 2 — React Frontend Rebuild — completed [repo]
`frontend-admin/` React application (MUI + Redux Toolkit + i18next fa/en,
RTL-aware, jalali dates) built with webpack; REST namespaces `sma-admin/v1`
(phase-2 app) and `synergy/v1` (legacy product endpoints).
Evidence: repo layout, `docs/testing/architecture.md` §5.

### Phase 3 / 3.1 / 3.2 — Frontend Testing Infrastructure / Defect
Remediation / Testing & Build Standardization — completed [repo]
jest/RTL+msw layer (Phase 3), D-1..D-6 defect remediation (3.1), then the
owner-approved standardization: **npm + Webpack build; Cypress component
+ E2E as the sole frontend test standard**. Consolidation completed
2026-11-09/10: 137 jest tests ported 1:1 to Cypress, Playwright layer
mirrored into Cypress E2E and both legacy layers removed (Stage 2F).
Evidence: `docs/testing/test-matrix.md` ("Frontend standard migration
status"), `docs/testing/architecture.md`.

### Phase 4 — Core Architecture & Modular Foundation — completed [repo]
Sub-phases 4.1–4.7: core kernel + roles, identity & access, events,
contract foundations, Module Manager, financial engine service,
notification engine. Every sub-phase has a dedicated suite under
`tests/unit/` passing on PHP 7.4.33 and 8.2.27; the real-plugin boot
regression pins the service order (14 services after 4.5, `core.financial`
last, depends on `core.access` + `core.events`).
Evidence: `docs/testing/test-matrix.md` layer inventory.

### Phase 5 — Commercial Roles & Agreement Management — completed [repo]
Representatives / Affiliates / Marketers modules over the Module Manager,
with agreement lifecycles, vendor authorization gates and closed
vocabularies. Evidence: `run-commercial-representatives.php` (17),
`run-commercial-affiliates.php` (14), `run-commercial-marketers.php` (15),
`run-commercial-security.php` (16) — all green both runtimes.

### Phase 6 — Attribution & Commission Engine — completed [repo]
Attribution resolution, commission calculation (`percent`/`fixed`),
payer funding matrix, obligation registration through the financial
engine, WooCommerce lifecycle hooks. Evidence:
`run-commercial-attribution.php` (11), `run-commercial-commission.php`
(20), `run-commercial-woo-lifecycle.php` (8), `run-commercial-financial.php`
(9) — all green both runtimes.

### Phase 7 — Financial Engine & Settlement — **owner-accepted and closed 2026-11-17** [owner]

| Sub-phase | Title | Status |
|---|---|---|
| 7.1 | Durable Financial Journal / Engine | completed [repo] |
| 7.2 | Refund Accounting & Concurrency Corrections | completed [repo] |
| 7.3 | Settlement & Allocation Engine | completed [repo] |
| 7.4 | Approval, Payment & Reconciliation | **owner-accepted 2026-11-16** [owner] |
| 7.5 | Security, Configuration, UX & Final QA | **executed 2026-11-16/17 within the authorized scope — awaiting owner review** [repo] |

- P7.1–P7.3 are evidenced by the phase suites
  (`run-core-financial-p71*`/`p72`/`p73` under `tests/unit/`, green on both
  runtimes per the mission QA records). Owner-acceptance records for
  7.1–7.3 individually are **not located in the repository** — the owner
  acceptance recorded on 2026-11-16 covers P7.4 explicitly (see below);
  earlier per-sub-phase acceptance history is [unverified] pending owner
  confirmation. Status "completed" reflects the implementation + test
  evidence in the repository.
- **P7.4 — owner-accepted and closed on 2026-11-16** [owner]. The owner
  instruction of 2026-11-16 explicitly recorded P7.4 as accepted and
  closed. Approved P7.4 owner decisions: P74-D1 (max 3 payment attempts),
  P74-D2 (lifecycle vocabulary; paid/cancelled terminal), P74-D3
  (representative funding & payout accounting correction, 2026-11-15),
  P74-D4 (shared representative lease extends to representative-debiting
  refunds, 2026-11-16) — details in
  [docs/decisions/p74-owner-decisions.md](./decisions/p74-owner-decisions.md)
  and [DECISIONS.md](./decisions/DECISIONS.md).
- **P7.4 limitations that MUST remain visible** (per [GOVERNANCE.md](./governance/GOVERNANCE.md) §3):
  1. Real multi-process MySQL concurrency verification is DEFERRED — the
     lease/serialization tests are contract-simulator evidence only.
  2. Real payment-provider execution is BLOCKED — no approved provider,
     credentials or endpoints; the available adapter is the isolated
     `TestPaymentAdapter`.
- **P7.5 — executed 2026-11-16/17 within the authorized scope** (owner
  instruction of 2026-11-16 authorized it to begin); scope and acceptance
  criteria: [docs/decisions/p75-scope-acceptance.md](./decisions/p75-scope-acceptance.md).
  P7.5 is the final sub-phase of Phase 7. It was executed fully within its
  authorized boundaries (security/config/UX audit + remediations + full QA
  battery — execution record §6 in the scope doc); **the owner formally
  accepted P7.5 and closed Phase 7 by instruction of 2026-11-17** [owner]
  (conversation-instruction evidence, recorded here as an owner statement).

### Phase 8 — Vendor & Client Portals — **scope approved (P8-D1..D10); 8.1 executed; the unaccepted vendor-portal 8.2 direction was corrected (2026-11-19) and the corrected 8.2 was executed (status: 33 PASS / 1 NOT EXECUTED, AC-16); 8.3 executed 2026-11-30, 8.4 executed 2026-12-01 and 8.5 executed 2026-12-01 — all three READY FOR OWNER ACCEPTANCE; 8.6 hardening & final QA executed 2026-12-02 — READY FOR OWNER ACCEPTANCE (not owner-accepted; Phase 9 not started)**

**Owner decisions P8-D1..D6 approved 2026-11-17** [owner] (Dokan optional
+ guarded; client = authenticated customer with own-order access only;
read-only own financial visibility; My Account as unified portal entry;
legacy coexistence without removal; notification display-only — full text
in [DECISIONS.md](./decisions/DECISIONS.md) and
[docs/decisions/p8-scope-proposal.md](./decisions/p8-scope-proposal.md)).

**Owner decisions P8-D7 and P8-D8 approved 2026-11-19** [owner]: the
clarified Principal model (single-vendor → System Administrator is the sole
Principal *(**refined by P8-D9**: the administrator is the initially
authorized administrator **of** a standalone Principal, not the Principal
itself)*; multivendor → each valid Vendor is an independent Principal;
Representatives work under a Principal and may have their own Marketers;
Vendors use the provider dashboard and Administrators use `wp-admin`; the
Synergy My Account portal is exclusively for Representatives and Marketers;
identity is separate from capabilities and `synergyAgent` proves no
identity) and the provider-adapter architecture (core provider-neutral;
Dokan is the ONLY initially authorized provider and remains optional; other
providers are not authorized). Full records:
[docs/decisions/p82-scope-correction.md](./decisions/p82-scope-correction.md).

**Owner decision P8-D9 approved 2026-11-19** [owner]: the Principal
(business-ownership identity) is a **standalone entity, separate from the
WordPress System Administrator account**. Single-vendor mode: a standalone
Principal represents the business owner; the System Administrator is
initially authorized to administer it; administration may be delegated
without transferring ownership, revocation does not affect ownership,
agreements, commissions or financial history, and changing the WordPress
administrator does not change the Principal. Ownership, administration and
delegation are three separate concepts; the `administrator` role alone never
implies unrestricted Principal access. Multivendor Vendor administration
stays inside the provider dashboard; no Vendor portal is introduced.
**Documentation-only: no entity, grant, delegation service, schema or
migration exists or is authorized.** Full record:
[docs/decisions/p8-d9-principal-entity-delegation.md](./decisions/p8-d9-principal-entity-delegation.md).

**Owner decision P8-D10 approved 2026-11-20** [owner]: in single-vendor
mode exactly **one active Principal exists per site** for the MVP. This is a
cardinality policy, not an architectural ceiling: the architecture must not
be inherently limited to one Principal, a future path to multiple
independent Principals must remain open, and Principal-scoped APIs take an
explicit Principal reference rather than a hard-coded singleton. The MVP
introduces no multi-Principal operational complexity (no switcher, no
aggregation, no multi-Principal administration UI). The decision does not
change the separation between Principal ownership and WordPress
administration (P8-D9), and in multivendor mode each validated Vendor is an
independent Principal (P8-D8). **Documentation-only: no Principal entity,
cardinality enforcement, schema or migration exists or is authorized.**
Full record:
[docs/decisions/p8-d10-principal-cardinality.md](./decisions/p8-d10-principal-cardinality.md).

**2026-11-20 — final Phase 8.2 proposal prepared (documentation-only).**
[docs/decisions/p82-final-proposal.md](./decisions/p82-final-proposal.md)
consolidates the corrected 8.2 into an implementation-ready proposal for
owner review: scope and users, MVP capabilities for Representatives and
Marketers, server-side authorization/ownership, API/UI reuse and
`/me/products` / `/me/agreements` assessment, legacy coexistence and parity
criteria, the Dokan adapter boundary, dependency classification
(verified/unverified/blocker/deferred), acceptance criteria AC-1…AC-34 and
explicit exclusions. It replaces the proposal portion of the correction
record as the implementation reference. **PROPOSAL ONLY — NOT AUTHORIZED —
NOT STARTED.**

**2026-11-21 — consolidated business-model decisions recorded
(documentation-only).** The owner-approved business decisions
**BIZ-D001…BIZ-D019** were recorded in [DECISIONS.md](./decisions/DECISIONS.md) and
[docs/decisions/](./decisions), with domain specifications under
[docs/domain/](./domain): Representative multi-Principal participation;
one active Representative per Marketer; direct Representative→Marketer
hierarchy (nested Marketer parentage excluded from the MVP); Marketer attached
to the Representative, not directly to the Principal; scoped Marketer
suspension when a Representative–Principal relationship ends; Marketer-transfer
consent (Marketer + previous + new Representative), **no** Administrator
approval and **no** full-settlement prerequisite; previous-performance
visibility without confidential financials; Representative/Marketer level
structures and demotion modes; automatic Marketer demotion with Administrator
suspend/remediation and **no** Marketer appeal right; suspension ≠ termination;
WooCommerce ownership of product data; Product Reference as separate
identity/matching; no per-Offer Administrator approval; and historical-integrity
protection. **These are business decisions only — NOT implemented.** Numeric
criteria, formulas, thresholds, Principal persistence/delegation/mapping,
`synergyAgent` disposition, `C82-DEF-1` remediation, the Representative-to-
Marketer task workflow and the corrected-8.2 scope remain **OPEN**
([docs/decisions/open-decisions.md](./decisions/open-decisions.md)).
**Phase 8.2 remains NOT AUTHORIZED / NOT STARTED.**

**2026-11-22 — comprehensive business-documentation correction
(documentation-only).** A further owner-approved documentation correction
recorded **BIZ-D020…BIZ-D027** in
[docs/decisions/biz-d020-d027-business-operations.md](./decisions/biz-d020-d027-business-operations.md)
and propagated them into the domain specifications, the canonical index and the
architecture: the single-vendor Principal (**P0**) remains active after
multivendor activation (resolving OPEN-13/PC-Q4); Vendor lifecycle on Dokan
disable/re-enable and Vendor deactivate/reactivate preserves records and
requires revalidation; Online/Offline Marketer customer-access and privacy
boundaries; Marketer contract formation, transfer execution, exit, termination
and suspension appeal; Representative probation/promotion/remediation/
evaluation; Marketer promotion/automatic-demotion/suspension authority; activity
reporting, goals and assessments; the bonus setter/funder matrix and
earned-bonus protection; and Product Reference approval/Offer lifecycle/
duplicate/merge/archive governance. Genuinely unresolved details were recorded
as **OPEN-21…OPEN-24** (Marketer exit/termination procedure, Vendor
revalidation mechanics, activity-field vocabulary, Reference matching
evidence); OPEN-06/OPEN-17 remain open, and OPEN-13 is retained as RESOLVED for
history. **Business decisions only — NOT implemented. Phase 8.2 remains NOT
AUTHORIZED / NOT STARTED.**

**Milestone 8.1 (Access / Identity Foundation + Dokan Optional Integration
Guards) was executed 2026-11-17 within its authorized scope** — resolver-
registry extension of the P4.2 AccessManager
(`OwnershipResolverInterface` + `client_order` / `vendor_product`
resolvers wired after kernel boot, fail-closed; the built-in
`withdraw_record` contract unchanged), the P8-D1 Dokan guards in both
seller-registration callbacks, and the regression suites
(`tests/unit/run-p81-access.php` 22/22 both runtimes; static harness
429/429 both runtimes, RED pre-change at 403). Full evidence:
[QA_EVIDENCE.md](./testing/QA_EVIDENCE.md). **The owner has not yet reviewed and
accepted the 8.1 report.**

**CV-8.1 corrective verification (owner-directed, 2026-11-17):** the
resolver-wiring catch is no longer silent — failures are recorded through
the existing Core logger (`core.access` channel, exception class only,
logging itself caged, success silent), and every Dokan function the two
registration-form callbacks invoke is individually guarded (partial
Dokan and unexpected/incomplete data can no longer fatal). RED/GREEN
proven against the pre-correction backup tree.

**Milestone 8.2 (Unified My Account & Vendor Portal MVP) was executed
2026-11-18 within its authorized scope** — an ADDITIVE WooCommerce My
Account endpoint (`vendor-portal`, registered unconditionally on
`EP_ROOT|EP_PAGES`; URL parsing is not authorization) whose menu item is
APPENDED only for `synergyAgent` holders and whose content callback
re-checks the same capability server-side;
[VendorPortal.php](src/Portal/VendorPortal.php) +
[VendorPortalAssets.php](src/Portal/VendorPortalAssets.php) (scoped
enqueue, `.rtl.css` mirror, `filemtime` cache buster, WC-absent
fail-safe); a lightweight React host in
[frontend-portal/src](../frontend-portal/src) built by its OWN webpack
compiler into `build/portal-app` (admin build unchanged; `sma-admin`
entry hashes byte-identical) with three READ-ONLY screens — overview,
agreements, products — RTL/i18n (fa/en, 30-key parity) over the EXISTING
`sma-commercial/v1` participant routes (no new REST namespace); and one
new READ-ONLY route `GET /me/products` in the existing commercial
controller (`require_participant` + `synergyAgent` → 403
`sma_commercial_forbidden`, author-scoped `get_posts`, catalog fields
only — no financial data, P8-D3). Legacy coexistence untouched (P8-D5):
`RepresentativeDashboard` hooks and ordering preserved, portal appended
after them. Regression: `tests/unit/run-p82-portal.php` 22/22 on both
runtimes, unit battery **34/34**, static harness **447/447**, Cypress
component **29 specs / 178 tests** — all green on PHP 8.2.27 and 7.4.33.
**The owner has not accepted the 8.2 report; the 2026-11-19 correction
below supersedes its direction.** Full evidence:
[QA_EVIDENCE.md](./testing/QA_EVIDENCE.md).

**2026-11-19 — 8.2 architecture/scope correction (documentation/read-only
mission; P8-D7/P8-D8).** The delivered 8.2 is **NOT ACCEPTED**: its Vendor
Portal premise conflicts with the clarified model (Vendors do not use the
Synergy My Account portal) and its `synergyAgent` gate identifies
Representatives and Administrators, never a Vendor. The corrected target is
**Phase 8.2 — Unified My Account and Representative/Marketer Portal MVP**
(identity-aware My Account sections for Representatives and Marketers,
server-side Principal/ownership enforcement, provider-neutral multivendor
boundary, legacy Representative dashboard coexistence). That corrected
scope — including the endpoint renaming and the `/me/products` retirement
recommendation — is a **PROPOSAL ONLY: corrected 8.2 implementation is NOT
authorized**. The `synergy_get_option()` signature mismatch is recorded as
defect `C82-DEF-1` and is **not fixed**. Full record:
[docs/decisions/p82-scope-correction.md](./decisions/p82-scope-correction.md).
The consolidated, implementation-ready proposal for owner review is
[docs/decisions/p82-final-proposal.md](./decisions/p82-final-proposal.md)
(proposal only).
8.1 remains valid as the fail-closed access/identity foundation.

**2026-11-19 — P8-D9 Principal entity and delegated administration
(documentation/read-only mission).** The Principal is a **standalone
business entity, separate from the WordPress System Administrator account**;
ownership, administration and delegation are three separate concepts, and
the `administrator` role alone never implies unrestricted Principal access.
This **refines** the single-vendor wording of P8-D7 and adds a dependency to
the corrected 8.2 (the Principal it displays is a standalone record, never
the current administrator). It does **not** authorize a Principal record,
grants, delegation services, schema or migration, and it does not change the
corrected-8.2 scope. Full record:
[docs/decisions/p8-d9-principal-entity-delegation.md](./decisions/p8-d9-principal-entity-delegation.md).

**2026-11-30 — Phase 8.3 read-only financial visibility: executed,
READY FOR OWNER ACCEPTANCE.** On top of the unchanged 8.2 baseline, the
portal gained a sixth READABLE route, `GET /portal/financials`, in the
existing `sma-commercial/v1` namespace. `PortalFinancialService` projects
only the caller's own records — own commissions/statuses, the durable
`beneficiary_payable` balance via the existing P7.3 rollup, paid amounts from
confirmed-terminal payment records, and own settlement/payment history — as
exact decimal strings with no float conversion and no mutation path. The T3
mapping is recorded in
[docs/decisions/p83-t3-ledger-mapping.md](./decisions/p83-t3-ledger-mapping.md);
the screen covers available, cross-Principal, durable-unavailable and empty
states with fa/en parity. Cross-user/cross-role reads fail closed; a
cross-Principal financial span withholds every aggregate because the durable
balance has no vendor dimension. Exact results and evidence:
[docs/decisions/p83-implementation-report.md](./decisions/p83-implementation-report.md).
**Environment limitation:** the current live WAMP stack has no P7 durable
journal schema, so live payable reads fail closed (`durable_unavailable`)
rather than showing a fabricated zero; that provisioning is an environment
prerequisite, not 8.3 code. Dokan-present acceptance and Cypress E2E remain
**NOT EXECUTED** (no authorized environment).

**2026-12-01 — Phase 8.4 client own-orders surface: executed, READY FOR
OWNER ACCEPTANCE.** An independent `synergy-client` My Account endpoint and
one READABLE route, `GET /portal/client-orders`, expose the authenticated
buyer's own orders in the existing `sma-commercial/v1` namespace. Client
identity is data-driven (administrator, vendor, Representative and Marketer
are excluded) and every order is re-verified through the accepted 8.1
`client_order` ownership contract. The payload allow-list is `order_id`,
`order_status` and the factual `attribution_status` (single distinct
non-conflict lifecycle status, otherwise `null`); no commission, payment,
vendor or contact data exists on this surface. The existing "Become a
Representative" CTA is embedded once, with the legacy duplicate suppressed.
§7-T4 remains owner-unresolved and no business label/precedence was
invented. Record:
[docs/decisions/p84-implementation-report.md](./decisions/p84-implementation-report.md)
and
[docs/decisions/p84-t4-client-attribution-status.md](./decisions/p84-t4-client-attribution-status.md).

**2026-12-01 — Phase 8.5 existing-notifications display: executed, READY
FOR OWNER ACCEPTANCE.** One Readable route, `GET /portal/notifications`, in
the existing `sma-commercial/v1` namespace, served by its own controller so
the accepted six-route portal inventory is untouched. The milestone
establishes the factual T5 boundary: no durable per-user notification source
exists. The Phase 4.7 engine ledger is content-free, recipient-less and
in-process (durable persistence BLOCKED; no delivery handler registered), so
the surface returns a typed `unavailable` projection with `items: []` and
closed reasons, and refuses any unexpected non-empty payload. Authorization
re-uses the accepted pipeline (guest 401; Administrator/vendor/plain/
non-active Marketer 403 `no_identity`; unresolved Principal fails closed).
en/fa and RTL/LTR are supported. No new engine registration, storage,
delivery, queue, worker or mutation was added. **§7-T5 remains
owner-unresolved** with the exact questions isolated. Record:
[docs/decisions/p85-implementation-report.md](./decisions/p85-implementation-report.md)
and
[docs/decisions/p85-t5-notification-source.md](./decisions/p85-t5-notification-source.md).

**Milestone 8.6 is NOT started** — no hardening mission was authorized. The
8.3, 8.4 and 8.5 deliveries are ready for owner review; none is
**owner-accepted**.

### Phase 9 — Notification & Administration — **owner-accepted and closed 2026-12-22** [owner]

**Acceptance record (2026-12-22):** the Product Owner formally accepted Phase 9
and closed it. Verified basis: full E2E regression 41 specs / 181 tests / 177
passed / 0 failed / 4 pending (spec 16 Dokan absent, BLOCKED) / 0 skipped,
exit 0; component suite 256/256; PHP unit suites 46/46; static checks 745
assertions; PHP lint 16 files; build successful; final evidence manifest 31/31.
Acceptance qualifications preserved: Dokan-absent BLOCKED; WordPress auto-update
maintenance window; verification fixture seed prerequisite; MyISAM/MySQL OOM
risk. Corrective work is handled only through a separate authorized corrective
side phase. Full record:
[ACCEPTANCE_RECORD.md](./phases/phase-09/ACCEPTANCE_RECORD.md).

**Historical status before acceptance (2026-12-04): IMPLEMENTED — NOT OWNER-ACCEPTED.** The complete approved Phase 9
scope (188 requirements, 199 acceptance criteria, `P9-PO-01…P9-PO-29`) is
implemented. Durable subsystem, admin surface, portal and Dokan/independent
vendor inboxes, audit, analytics, bulk, localization and retention are in the
working tree. Executable verification is green: P9 unit 127/127, supporting
suites 10/10 + 37/37 + 5/5 + 18/18, static 733/733, PHP lint 61 files BAD=0,
build 2/2, ESLint 0 errors, Cypress components 216/216. Live
WordPress/MySQL integration, Cypress E2E (22 self-skips) and real
Dokan-present runtime remain **BLOCKED / NOT EXECUTED**. Full evidence:
[docs/phases/phase-09/IMPLEMENTATION_REPORT.md](./phases/phase-09/IMPLEMENTATION_REPORT.md).
Acceptance is not granted; Phase 10 remains not started.

The design record below is retained historically.

The Product Owner approved the complete Phase 9 product scope through 29 decisions
(`P9-PO-01…P9-PO-29`), including the 2026-12-03 finalization of `PO-DEC-01…07`.
The complete Phase 9 documentation set under
[docs/phases/phase-09/](./phases/phase-09) now records:
[PRODUCT_SPECIFICATION.md](./phases/phase-09/PRODUCT_SPECIFICATION.md) (**188**
normative requirements), [ARCHITECTURE.md](./phases/phase-09/ARCHITECTURE.md),
[ACCEPTANCE_CRITERIA.md](./phases/phase-09/ACCEPTANCE_CRITERIA.md) (**199**
planned criteria), [DECISIONS.md](./phases/phase-09/DECISIONS.md),
[IMPLEMENTATION_READINESS.md](./phases/phase-09/IMPLEMENTATION_READINESS.md)
and [TRACEABILITY_MATRIX.md](./phases/phase-09/TRACEABILITY_MATRIX.md).

**Implementation has NOT started and is NOT AUTHORIZED.** Readiness is
**DESIGN-READY — IMPLEMENTATION NOT AUTHORIZED.** The 15 technical proposals
(P9-TD-01…P9-TD-15) are fully classified and resolved: 4 Group A sub-decisions
are resolved by `P9-PO-24`, `-25`, `-28`, `-29`; 17 Group B sub-decisions are
resolved by engineering as `ER-01…ER-15`; the email-provider selection (`TD-07b`)
remains a deferred operational decision on the provider-neutral `wp_mail`
baseline. All seven former product questions (`P9-PQ-01…04d`) are closed by
`P9-PO-23…29`. The optional consent/opt-in proposal remains outside approved
requirements. The Phase 4.7 notification engine remains infrastructure only
(content-free, recipient-less, in-process ledger; one Attribution
template/trigger pair; no delivery handler) and is **not** represented as
satisfying the Phase 9 specification. T5 and the Phase 4.7 durable-ledger
obligation remain visible. The earlier scope-reconciliation record
([docs/decisions/p9-scope-reconciliation.md](./decisions/p9-scope-reconciliation.md))
is reconciled, not deleted. Phase 9 implementation begins only after the Product
Owner authorizes it; environment/test prerequisites are recorded in the readiness
document.

### Phase 10 — Integration, QA & Release Candidate — not-started
No scope authorized. Final-integration and release-candidate work happens
only here.

**2026-12-22 — Phase 10 initialization package prepared (documentation only;
NOT started).** Phase 9 was accepted and closed on 2026-12-22. No approved
Phase 10 scope exists; the initialization package records the scope assessment,
a recommended execution plan, the risk/technical-debt register and the phase
transition report under [docs/phases/phase-10/](./phases/phase-10/):
[SCOPE_ASSESSMENT.md](./phases/phase-10/SCOPE_ASSESSMENT.md),
[EXECUTION_PLAN.md](./phases/phase-10/EXECUTION_PLAN.md),
[RISK_AND_TECHNICAL_DEBT_REGISTER.md](./phases/phase-10/RISK_AND_TECHNICAL_DEBT_REGISTER.md),
[PHASE_TRANSITION_REPORT.md](./phases/phase-10/PHASE_TRANSITION_REPORT.md).
The package is a recommendation only; implementation requires explicit Product
Owner approval.

## Historical gaps (explicit, not hidden)

- Owner-acceptance records for Phases 1–6 and P7.1–P7.3 are not present in
  the repository as discrete acceptance documents. Their "completed"
  status rests on repository implementation + test evidence and the
  canonical phase structure supplied by the owner. If per-phase acceptance
  records exist outside the repository, they should be recovered and
  linked here.
- Several Phase-1-era security findings (SEC-006..011, SEC-013..021
  partially, D6/D9/D10/D12/D13) have authoritative write-ups outside this
  repository and are treated as UNVERIFIED here (see
  [QA_EVIDENCE.md](./testing/QA_EVIDENCE.md)).
