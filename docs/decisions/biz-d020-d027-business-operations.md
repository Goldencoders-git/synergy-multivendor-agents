# BIZ-D020…BIZ-D027 — Principal transition, Marketer operations, levels, activity, bonuses and catalogue governance

> **Status:** Accepted (owner-approved business rules supplied with the
> 2026-11-22 documentation-correction mission).
> **Approval date:** not stated in the supplied correction scope. Recorded
> 2026-11-22; do not infer a different approval date.
> **Namespace:** `BIZ-D###` is the project-wide business-decision namespace
> introduced by the 2026-11-21 consolidation. These records extend
> BIZ-D001…BIZ-D019; they do not replace or renumber any phase decision.
> **Implementation authorization:** NONE. These decisions are recorded, not
> implemented. Phase 8.2 remains **NOT AUTHORIZED / NOT STARTED**.
> **Scope note:** this record fills operational gaps identified by the
> 2026-11-22 documentation audit. It does not create new business policy
> beyond the owner-approved correction scope. Genuinely unresolved details
> remain OPEN in [open-decisions.md](open-decisions.md).

This record groups eight decisions that complete the approved business model:
the single-vendor Principal's coexistence with Vendor Principals; Marketer
customer access and privacy; Marketer contracts, transfer, exit and
suspension; Representative probation, promotion and evaluation; Marketer
levels and suspension authority; activity, goals and assessments; bonuses and
funding responsibility; and Shared Product Reference / Offer governance.

---

## BIZ-D020 — The single-vendor Principal remains active after multivendor activation; Vendor Principals are independent and their lifecycle preserves history

- **Status:** Accepted.
- **Approval date:** not stated in the supplied correction scope (recorded
  2026-11-22).

### Context

P8-D10 left the mode-transition question open (PC-Q4): whether the
single-vendor Principal stays active alongside Vendor Principals. The owner
has now approved coexistence. The provider lifecycle also needs explicit rules
for Dokan disable/re-enable and for individual Vendor deactivation,
reactivation and removal.

### Decision

1. **P0** is the single-vendor Principal. After a multivendor provider becomes
   active, **P0 remains active and may continue conducting business**.
2. Each valid Vendor is an **independent Principal**. A Vendor Principal is
   never converted into P0, and P0 is never converted into a Vendor Principal.
3. P0's historical data, attribution, orders, commissions, settlements,
   ownership and financial claims are **preserved unchanged**. No history is
   transferred to a Vendor Principal.
4. When Dokan is **disabled**:
   - the site returns to single-vendor mode;
   - P0 remains active;
   - Vendor Principals and their Offers/history are preserved;
   - Vendor-scoped access is denied while the provider is unavailable;
   - there is no fallback to `synergyAgent` and no deletion or conversion of
     Vendor Principals.
5. When Dokan is **re-enabled**, a Vendor Principal's provider identity is
   **revalidated before access is restored**. An invalid or unverifiable
   identity is denied; no automatic re-binding occurs.
6. When an individual Vendor is **deactivated or removed**:
   - Vendor-scoped access is denied;
   - the Vendor Principal, Offers, orders, commissions, settlements,
     ownership and financial history are preserved;
   - the Vendor is not deleted and is not converted into P0;
   - reactivation requires revalidation of the provider identity.
7. New Vendor Principals are created only through the approved
   provider-adapter and Vendor-validation rules (P8-D8). Plugin presence alone
   never establishes a Vendor Principal.

### Consequences

- The mode transition is no longer an open business question.
- P0 and Vendor Principals can coexist as separate ownership identities.
- Provider disable/re-enable and Vendor deactivate/reactivate are lifecycle
  events, not historical rewrites.
- The exact revalidation mechanics, storage and audit schema remain technical
  design matters and are recorded as OPEN-22 where not already decided.

### Security and authorization implications

- Authorization remains server-side and Principal-scoped.
- A disabled/invalid provider must fail closed for Vendor-scoped access.
- No capability, role, plugin presence or `synergyAgent` grant may substitute
  for a validated Vendor identity.
- P0's continued activity must not create cross-Principal access to Vendor
  data.

### Related decisions and documents

- P8-D7, P8-D8, P8-D9, P8-D10; BIZ-D019.
- [open-decisions.md](open-decisions.md) — OPEN-13 resolved by this decision;
  OPEN-09, OPEN-10 and OPEN-22 remain open.
- [representatives.md](../domain/representatives.md),
  [portal-and-authorization.md](../domain/portal-and-authorization.md),
  [p82-scope-correction.md](p82-scope-correction.md).

### Supersession history

- Resolves PC-Q4 / OPEN-13: the single-vendor Principal remains active
  alongside Vendor Principals.
- Does not change P8-D10's single-vendor cardinality rule (one active
  single-vendor Principal per site) or P8-D9's ownership/administration
  separation.
- Annotates, but does not rewrite, the historical P8-D10 record.

---

## BIZ-D021 — Online and Offline Marketer customer access, privacy and assignment rules

- **Status:** Accepted.
- **Approval date:** not stated in the supplied correction scope (recorded
  2026-11-22).

### Context

The earlier consolidation recognised Online and Offline Marketers as business
concepts but left their access differences OPEN. Customer privacy and
cross-Principal leakage are security boundaries, so the approved rules must be
explicit.

### Decision

#### Online Marketer

- May see **only their own attributed orders** and the approved limited
  order/commission fields.
- **Must never see customer contact details, address or phone number.**
- May acquire customers through their own link/code **without receiving
  private customer details**.
- May be assigned customers but **must not receive contact/address access**.
- May request customer-data corrections **through the Representative**.

#### Offline Marketer

- May access contact information **only** for customers whose orders are
  attributed to them or who are explicitly assigned to them for operational
  follow-up.
- May perform approved operational order-taking and follow-up activities.
- May propose customer contact/address corrections, subject to
  **Representative approval** and audited history.

#### Shared rules

- Customer ownership remains with the **Principal**.
- **Assignment and order attribution are separate concepts.** Assignment
  controls operational responsibility; attribution controls historical
  commercial entitlement.
- One current **primary responsible Marketer** is maintained where applicable.
- Assignment, revocation, reassignment and access changes are **auditable**
  (who, when, why).
- Revocation **immediately** removes operational access.
- Reassignment does **not** rewrite historical attribution and does **not**
  grant unauthorized order-mutation rights.
- Customer self-service changes and privacy-safe notifications follow the
  approved rules; the exact notification channels/templates remain OPEN where
  not already governed by P8-D6/platform policy.

### Consequences

- Online Marketers can operate without seeing private customer data.
- Offline Marketers receive contact data only within an approved operational
  scope.
- Customer assignment and commercial attribution cannot be conflated.
- The exact field list for "approved limited order/commission fields" and the
  notification templates remain implementation/configuration details; they do
  not reopen the privacy boundary.

### Security and authorization implications

- Privacy boundaries are enforced server-side, not by hiding UI.
- No Online Marketer endpoint may return contact/address/phone fields.
- Offline contact access is scoped to the assigned/attributed customer and the
  relevant Principal.
- Cross-Principal and cross-Marketer reads are denied.
- Order mutation is never implied by assignment or attribution.

### Related decisions and documents

- P8-D2, P8-D3, P8-D7; BIZ-D004, BIZ-D005, BIZ-D019.
- [customer-management.md](../domain/customer-management.md),
  [marketers.md](../domain/marketers.md),
  [attribution-and-commissions.md](../domain/attribution-and-commissions.md),
  [portal-and-authorization.md](../domain/portal-and-authorization.md).

### Supersession history

- Replaces the earlier "type rules OPEN" treatment for the approved privacy
  and assignment boundaries. It does not invent a UI or field schema.

---

## BIZ-D022 — Marketer contracts, transfer execution, exit, termination and suspension

- **Status:** Accepted.
- **Approval date:** not stated in the supplied correction scope (recorded
  2026-11-22).

### Context

BIZ-D004, BIZ-D006…BIZ-D009 and BIZ-D013 established the contract party,
transfer consent and suspension/termination distinction. The execution rules,
exit/termination distinction and suspension appeal were missing.

### Decision

#### Contract formation and changes

- The Marketer contract is between the **Marketer and the Representative**.
- Contract formation requires **their agreement**. Administrator approval is
  **not required** for normal formation.
- Contract changes require **both parties' agreement** and preserve prior
  versions.
- The Principal is not a party to the Marketer contract.

#### Transfer

- Transfer requires consent from the **Marketer, previous Representative and
  new Representative** (BIZ-D006).
- The old contract closes and the new contract starts on an **explicit
  effective date**.
- The Marketer must **see and agree to the new contract and commission rate**.
- The new Representative may see the Marketer's prior **status, performance
  and level**, but not confidential detailed financial information from the
  previous relationship (BIZ-D009).
- The Marketer's **level is preserved** on transfer.
- Evaluation under the new Representative is **independent**.
- Historical records and valid claims remain retained (BIZ-D019).

#### Exit and termination

- A Marketer's **own exit** and a **Representative-initiated termination** are
  distinct procedures.
- Each has its own notification, response and **Administrator final-decision**
  procedure.
- The exact timelines, templates and evidence requirements remain OPEN-21.

#### Suspension

- Representative-initiated Marketer suspension is **separate from termination
  and from performance demotion**.
- Suspension records the **reason, duration and history**.
- The Representative may **lift the suspension early**.
- There is **no mandatory maximum suspension duration**.
- Operational access is revoked **immediately**.
- Customer responsibility returns to the Representative unless reassigned
  (BIZ-D021).
- Historical financial access and valid claims remain available as approved
  (BIZ-D019).
- A suspended Marketer may **appeal**; the **Representative responds**, and
  **Administrator involvement is reserved for serious unresolved disputes**.
- This suspension appeal is **not** the independent appeal right that
  BIZ-D012 excludes for level calculation or automatic demotion. The two must
  not be conflated.

### Consequences

- Transfer and suspension have explicit execution boundaries.
- A Marketer cannot be moved without seeing the new contract/rate.
- Suspension is reversible and does not terminate the agreement.
- Exit and termination are not silently merged.

### Security and authorization implications

- Transfer and suspension endpoints are server-side authorized and
  attributable.
- A party cannot approve on another party's behalf.
- Suspension immediately removes operational access but preserves the
  agreement and historical records.
- No financial-balance check may block a transfer (BIZ-D008).

### Related decisions and documents

- BIZ-D002, BIZ-D004, BIZ-D006…BIZ-D009, BIZ-D012, BIZ-D013, BIZ-D019.
- [marketers.md](../domain/marketers.md),
  [customer-management.md](../domain/customer-management.md),
  [attribution-and-commissions.md](../domain/attribution-and-commissions.md).
- [open-decisions.md](open-decisions.md) — OPEN-21 for exit/termination
  procedural details.

### Supersession history

- Extends BIZ-D006…BIZ-D009 and BIZ-D013 with execution, exit and suspension
  rules.
- Clarifies BIZ-D012: no independent appeal against level calculation or
  automatic demotion; the suspension appeal in this decision stands.

---

## BIZ-D023 — Representative probation, promotion, remediation, evaluation and inactivity

- **Status:** Accepted.
- **Approval date:** not stated in the supplied correction scope (recorded
  2026-11-22).

### Context

BIZ-D010 and BIZ-D014 fixed Representative demotion modes and level names but
left probation, promotion approval, warning/remediation, evaluation inputs and
inactivity rules incomplete.

### Decision

#### Levels and probation

- Representative levels are **Basic, Senior, Elite** (BIZ-D014).
- A new Representative starts in **probationary status**.
- The Administrator defines **probation duration and criteria**.
- Probation permits the approved limited commercial activity and Marketer
  recruitment.
- Entry into **Basic requires Administrator approval**.

#### Promotion

- The Administrator configures promotion criteria and weights.
- **All mandatory promotion criteria must be met.**
- Final promotion approval requires the **Administrator**.

#### Demotion, warning and remediation

- Representative demotion may be **Administrator-approved** or **automatic**
  according to the policy selected by the Administrator (BIZ-D010).
- A warning and remediation process applies before or alongside demotion as
  configured by the approved policy.
- The Representative may **object and provide evidence**.
- The Administrator may **extend remediation** or **pause demotion**.
- The Representative may **requalify later**.
- Low performance triggers **review**, not automatic demotion, unless an
  explicitly approved rule states otherwise.

#### Evaluation

- Representative performance is **global** to the Representative.
- Principal-specific evaluations contribute to the global result while
  remaining **confidential to that Principal relationship**.
- Evaluation criteria and weights are standardized and
  Administrator-configured.
- Weights may reflect **collaboration volume and duration**.
- A Representative sees their own result and the permitted evaluation
  breakdown.
- Other Principals cannot see another Principal's confidential evaluation.
- A Marketer may submit **confidential feedback about their own
  Representative**.

#### Commission and capacity

- A level change does **not** silently alter active commission agreements; a
  new agreement is required.
- A Representative's level does **not** limit Marketer recruitment or
  management capacity.

#### Inactivity and suspension

- Representative **inactivity** and **suspension** are distinct states with
  their own authority and effects.
- Exact inactivity thresholds remain OPEN-04.
- A suspended Representative does not automatically lose unrelated Principal
  relationships or historical records.

### Consequences

- Representative onboarding and promotion are no longer undefined.
- Demotion is reviewable and remediable.
- Principal-specific evaluation stays confidential while contributing to the
  global level.
- Commission changes require a new agreement.

### Security and authorization implications

- Probation, promotion and demotion decisions are attributable.
- Principal-specific evaluation data is not exposed across Principal
  relationships.
- Level changes cannot be used as a silent commission change.

### Related decisions and documents

- BIZ-D010, BIZ-D014, BIZ-D019; P8-D9/P8-D10 for Principal scope.
- [representatives.md](../domain/representatives.md),
  [bonuses-and-goals.md](../domain/bonuses-and-goals.md),
  [open-decisions.md](open-decisions.md) — OPEN-01/03 for numerical criteria.

### Supersession history

- Extends BIZ-D010/BIZ-D014 with probation, promotion, remediation and
  evaluation rules. It does not change the approved level names or demotion
  modes.

---

## BIZ-D024 — Marketer levels, promotion, automatic demotion, suspension authority and commission

- **Status:** Accepted.
- **Approval date:** not stated in the supplied correction scope (recorded
  2026-11-22).

### Context

BIZ-D011, BIZ-D012 and BIZ-D015 fixed automatic demotion, no independent
appeal against calculation/demotion, and Marketer level names. Promotion,
continuous criteria visibility, suspension authority and commission
non-change were incomplete.

### Decision

- Marketer levels are **Basic, Silver, Gold, Elite** (BIZ-D015).
- The Administrator defines upgrade criteria and **all mandatory upgrade
  conditions must be met**.
- Final promotion approval requires the **Administrator**.
- Demotion is **automatic** according to the approved policy; the
  Administrator may suspend the process or grant remediation (BIZ-D011).
- A Marketer can **continuously see their status and criteria**.
- A Marketer has **no independent appeal right against level calculation or
  automatic demotion** (BIZ-D012). This does not remove the separate
  suspension appeal in BIZ-D022.
- A level change does **not** silently alter active commission agreements; a
  new agreement is required.
- The **Representative may suspend their own Marketer** (BIZ-D022).
- There is **no mandatory maximum Marketer suspension duration**.
- The Representative may **lift a suspension early**.
- Marketer level, evaluation history and relationship-specific evaluation
  records are preserved; transfer preserves level (BIZ-D022).

### Consequences

- Marketer promotion and suspension authority are explicit.
- Criteria visibility is continuous.
- Automatic demotion remains distinct from suspension and termination.
- Commission changes require a new agreement.

### Security and authorization implications

- Only the Representative (or an authorized Administrator in a serious
  unresolved dispute) may exercise the approved suspension authority.
- Level changes are attributable and do not rewrite historical evaluation or
  financial records.

### Related decisions and documents

- BIZ-D011, BIZ-D012, BIZ-D015, BIZ-D022.
- [marketers.md](../domain/marketers.md),
  [open-decisions.md](open-decisions.md) — OPEN-02/03 for numerical criteria.

### Supersession history

- Extends BIZ-D011/BIZ-D012/BIZ-D015 with promotion, visibility, suspension
  authority and commission rules.

---

## BIZ-D025 — Activity reporting, goals, assessments and the OPEN task workflow

- **Status:** Accepted, except the task workflow which remains **OPEN**.
- **Approval date:** not stated in the supplied correction scope (recorded
  2026-11-22).

### Context

The earlier consolidation recorded goals and progress but not activity
reporting, goal types, assessment response or the post-review correction rule.
The Representative-to-Marketer task workflow was and remains OPEN-08.

### Decision

#### Activity reporting

- Online and Offline Marketers can record **approved activity outcomes**.
- A Marketer may edit their own reports **until Representative review**.
- After review, corrections must preserve history through a **new version or
  correction request**.
- The exact activity-field vocabulary remains OPEN-23.

#### Goals

- A Representative may define **multiple concurrent goals**.
- Supported periods are **daily, weekly and monthly**.
- Supported goal types include **sales, customers, orders, visits and
  follow-ups**.
- A Marketer can see progress but **cannot edit goals**.
- Goal changes preserve **old/new values, time and reason**.
- Approved goal changes may affect Representative performance scoring as
  specified by the Administrator-configured criteria.

#### Assessments

- Representative assessments are **managerial feedback**, not automatic
  commission or termination changes.
- A Marketer can see and **respond to their assessment**.
- Ordinary assessment disputes are handled by the **Representative**.
- Administrator intervention is reserved for the approved escalation path.

#### Task workflow

- The Representative-to-Marketer task workflow remains **OPEN-08**.
- No task creation, completion, approval or rejection rule is approved by this
  decision. Do not invent one.

### Consequences

- Activity reporting has a review/correction history.
- Goal types and periods are explicit.
- Assessments are feedback, not automatic financial events.
- The task workflow remains deliberately undecided.

### Security and authorization implications

- Activity reports are scoped to the Marketer/Representative relationship.
- Goal editing is Representative-only.
- Post-review corrections are auditable.
- No task workflow may be inferred from this record.

### Related decisions and documents

- BIZ-D012, BIZ-D019, BIZ-D023, BIZ-D024.
- [bonuses-and-goals.md](../domain/bonuses-and-goals.md),
  [representatives.md](../domain/representatives.md),
  [marketers.md](../domain/marketers.md).
- [open-decisions.md](open-decisions.md) — OPEN-08 and OPEN-23.

### Supersession history

- Extends the goals/performance model. It does not close OPEN-08.

---

## BIZ-D026 — Bonus setter, funding responsibility, earned-bonus protection and disputes

- **Status:** Accepted, with Administrator oversight/payment-stop details
  remaining OPEN.
- **Approval date:** not stated in the supplied correction scope (recorded
  2026-11-22).

### Context

The earlier consolidation left the entire setter/funding allocation OPEN. The
owner has approved who may set and who must pay bonuses, plus earned-bonus
protection.

### Decision

- A **Representative** may set bonuses for their own Marketers within the
  approved scope.
- A **Principal** may set bonuses for a Marketer within its own collaboration.
- An **Administrator** may set bonuses for Representatives, **not directly for
  Marketers**.
- A **Principal** may set bonuses for a Representative.
- The party that **sets** a bonus is responsible for **paying or delivering**
  that bonus.
- Bonuses may be **cash or non-cash**.
- Conditions, evidence, eligibility confirmation, setter, delivery/payment
  status and audit history are recorded.
- The recipient sees their **own** bonuses only.
- Once a condition is fulfilled, the setter **cannot unilaterally cancel or
  reduce** the earned bonus.
- Future bonus conditions can be changed with history preserved.
- Fulfillment evidence and **final setter confirmation** are required.
- Disputes follow the approved review path.
- Administrator oversight and payment-stop authority details remain **OPEN**
  where the approved decisions do not settle them (OPEN-06).

### Consequences

- Bonus financial responsibility is explicit.
- Earned bonuses are protected from unilateral reduction.
- Non-cash delivery and oversight details remain open rather than invented.

### Security and authorization implications

- Bonus setting/funding is scoped to the setter's approved relationship.
- Recipients cannot see another recipient's bonuses.
- Financial records and earned-bonus history are not rewritten.

### Related decisions and documents

- BIZ-D010, BIZ-D019; OPEN-06/OPEN-07.
- [bonuses-and-goals.md](../domain/bonuses-and-goals.md),
  [representatives.md](../domain/representatives.md),
  [marketers.md](../domain/marketers.md).

### Supersession history

- Replaces the earlier "setter/funding OPEN" treatment with the approved
  matrix; retains the unresolved oversight/payment-stop details.

---

## BIZ-D027 — Shared Product Reference approval, Offer lifecycle, merge and archive governance

- **Status:** Accepted, with schema, severity policy and matching details
  remaining OPEN.
- **Approval date:** not stated in the supplied correction scope (recorded
  2026-11-22).

### Context

BIZ-D016…BIZ-D018 fixed WooCommerce ownership, Product Reference separation
and no per-Offer Administrator approval. The approval, rejection,
resubmission, duplicate, merge, archive and revision rules were incomplete.

### Decision

- **WooCommerce remains the source of truth** for actual product structures
  and data (BIZ-D016).
- A **Product Reference** represents shared identity; each Principal owns
  independent **Offers** (BIZ-D017).
- Offers retain independent **price, stock, SKU, orders and financial data**.
- The parent-product Reference and WooCommerce Variation relationships follow
  the approved model; **no duplicate Synergy Variation records** are created.
- Existing approved References should be **reused** when suitable.
- New Reference proposals require **Administrator approval** before becoming
  official.
- An Offer depending on a **rejected Reference cannot be published**.
- Rejected proposals may be corrected and **resubmitted with retained
  history**.
- Duplicate detection considers **approved and pending References** and uses
  the approved matching evidence.
- There is **no automatic merge**; only the **Administrator may approve a
  merge**.
- A merge preserves the old Reference identity/history and must not rewrite
  Offer ownership, price, stock, orders or financial history.
- Archive/deprecation must not physically delete historical identity or
  rewrite records.
- Approved Reference corrections, reassignment requests, revisions, affected
  Offers, compatibility review and purchase-pause decisions follow the
  approved rules.
- The final **schema** remains OPEN-18; the **severity policy** remains
  OPEN-17, while the approved dependency of purchase availability on severity
  and Administrator decision is recorded here.
- Exact matching keys/similarity thresholds remain OPEN-24.

### Consequences

- Reference approval and Offer publication are governed.
- Rejected and duplicate proposals cannot silently enter the catalogue.
- Merge and archive preserve historical identity and financial records.
- Schema/severity details remain open.

### Security and authorization implications

- Reference approval is Administrator-controlled.
- Offer publication is server-side authorized for the owning
  Principal/Representative.
- A shared Reference never becomes a cross-Principal data-sharing channel.
- Merge/archive cannot move another Principal's Offer without authorization.

### Related decisions and documents

- BIZ-D016, BIZ-D017, BIZ-D018, BIZ-D019; OPEN-17, OPEN-18, OPEN-24.
- [product-catalog.md](../domain/product-catalog.md),
  [attribution-and-commissions.md](../domain/attribution-and-commissions.md).

### Supersession history

- Extends BIZ-D016…BIZ-D018 with approval, rejection, duplicate, merge,
  archive and revision governance. It does not approve the final schema or
  severity policy.

---

## Cross-references

- Canonical index: [DECISIONS.md](./DECISIONS.md).
- Open register: [docs/decisions/open-decisions.md](open-decisions.md).
- Domain specifications: [Representatives](../domain/representatives.md),
  [Marketers](../domain/marketers.md),
  [Customer management](../domain/customer-management.md),
  [Attribution & commissions](../domain/attribution-and-commissions.md),
  [Goals & bonuses](../domain/bonuses-and-goals.md),
  [Product catalogue](../domain/product-catalog.md),
  [Portal & authorization](../domain/portal-and-authorization.md).
- Principal/provider records: [P8-D9](p8-d9-principal-entity-delegation.md),
  [P8-D10](p8-d10-principal-cardinality.md),
  [P8-D7/P8-D8 correction](p82-scope-correction.md).
