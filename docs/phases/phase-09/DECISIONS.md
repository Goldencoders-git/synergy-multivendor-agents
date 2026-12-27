# Phase 9 — Central Notification System — Decision Register

> **Status:** Decision register for Phase 9. **Implementation is NOT STARTED and
> is NOT AUTHORIZED.**
> **Date:** 2026-12-03 (final product-decision update).
> **Authority:** Product Owner Phase 9 documentation mission and the
> 2026-12-03 finalization of `PO-DEC-01…07`.
> **Rule:** §3 contains approved Product Owner decisions (`P9-PO-01…P9-PO-29`).
> §4 contains technical decisions; Group A items are resolved by approved
> Product Owner decisions and Group B items are resolved by engineering. §5
> records the now-closed product questions. Nothing here claims implementation
> authorization.

---

## 1. How to read this register

| Section | Meaning |
|---|---|
| §3 Approved Product Owner decisions | Authoritative product requirements for Phase 9 (`P9-PO-01…P9-PO-29`). |
| §4 Technical proposals and classification | Technical decisions classified as Group A (resolved by Product Owner decisions), Group B (resolved by engineering), or D (deferred operational). |
| §5 Resolved product questions | Former open questions and the approved decisions that closed them. |
| §6 Legacy decision reconciliation | Explicit status of P9-R1 / P9-D1…P9-D8 from the earlier scope-reconciliation record. |
| §7 Reused earlier decisions | Decisions from earlier phases that Phase 9 must preserve. |
| §8 Deferred features | Explicitly outside MVP. |
| §9 Change control | How decisions may change. |

---

## 2. Decision ID conventions

- **P9-PO-nn** — Product Owner-approved Phase 9 product decision.
- **P9-TD-nn** — Technical decision/proposal, classified Group A or Group B.
- **P9-PQ-nn** — Product clarification question; all are now resolved and retained for history.
- **P9-R1 / P9-Dn** — Historical IDs from the earlier scope-reconciliation
  record; preserved and reconciled, not deleted.
- Earlier IDs (`P8-D*`, `P-*`, `BIZ-D*`) keep their original meaning.

---

## 3. Approved Product Owner decisions

All entries in this section are approved product requirements. `P9-PO-01…22`
are derived from the Product Owner Phase 9 documentation mission §3.1–§3.22.
`P9-PO-23…29` are the Product Owner's final approvals of `PO-DEC-01…07` on
2026-12-03 and preserve the qualifications stated with those decisions.

| ID | Approved decision | Source |
|---|---|---|
| P9-PO-01 | **Audience.** First release supports Representative, Marketer, Principal and Vendor. Client notifications are explicitly excluded. | §3.1 |
| P9-PO-02 | **Central engine.** One centralized notification generation and management engine; business modules must not implement independent notification-generation systems; the engine handles the common lifecycle and modules integrate through documented interfaces. | §3.2 |
| P9-PO-03 | **Event-driven generation.** Notifications originate from actual business, operational or security events; modules publish through the central contract; scheduled/time-based reminders are excluded from MVP. | §3.3 |
| P9-PO-04 | **Channels.** First release supports In-App and Email; the engine is channel-agnostic; future Telegram/WhatsApp/SMS and other channels must be addable; multiple providers per channel are supportable through standardized contracts; adding/replacing a channel/provider must not require rewriting the core engine. | §3.4 |
| P9-PO-05 | **Ownership.** Representative notifications belong to the Representative user; Marketer notifications to the Marketer user; Principal/Vendor notifications to the relevant Principal/business context; Administrators receive Principal notifications only with explicit association/authorization; multiple Administrators per Principal and multiple Principals per Administrator only through explicit authorization; selected Principal context respected; no cross-Principal leakage; server-side resolution/authorization; Administrator is never automatically a Principal; preserve the existing Principal architecture. | §3.5 |
| P9-PO-06 | **Read/unread.** Per-recipient Read/Unread, read timestamp, unread count, mark individual/all; one recipient's read state does not affect another's; read state independent between channels; distinguish notification-level read state from channel delivery/read state; do not assume reliable email-open tracking. | §3.6 |
| P9-PO-07 | **Importance.** Configurable levels; defaults Normal/Important/Critical; administrators can add/remove/deactivate/rename/reorder, configure visual presentation and channel behaviour, and customize message templates per level with safe placeholders, en/fa, preview; engine must not depend on exactly three levels; no event-specific template management and no per-channel administrator-managed templates in MVP. | §3.7 |
| P9-PO-08 | **Categories.** Configurable create/rename/properties/deactivate; manage availability for user groups; preferences by category; examples (Orders, Payments, Commissions, Security, Account, Access management, System operations) are not exhaustive or immutable. | §3.8 |
| P9-PO-09 | **Impact.** Importance and impact are independent; impact represents longer-term business/financial/legal/operational significance; ordinary notification may have high impact; independently configurable impact classification or equivalent. | §3.9 |
| P9-PO-10 | **Retention.** Engine determines default policy from importance and impact; administrators can override defaults; every notification receives exactly ONE policy; no competing policies; selected policy recorded; behaviour unambiguous; configurable durations and permanent retention; expired notifications eligible for archive/delete; important/impactful retainable extended/permanent; resolve one definitive policy before/during creation; default changes are not retroactive; retroactive migration is a future option only. | §3.10 |
| P9-PO-11 | **Administration panel.** View/search notifications; filter by recipient, Principal, category, importance, impact and date; inspect per-channel status/failures; manual retry; manage importance, categories, importance-level templates, retention defaults/overrides, channel settings and user preferences/policies; inspect lifecycle/audit. Do not invent additional administrative operations. | §3.11 |
| P9-PO-12 | **Delivery reliability.** Independent per-channel tracking; error details; automatic retries; configurable retry count/intervals; manual retry by authorized Administrators; duplicate-delivery prevention; independent channel execution; one channel failure must not stop others; distinguish generation, persistence, channel status, retry and terminal failure; generation success is not delivery success. | §3.12 |
| P9-PO-13 | **Preferences.** Two layers: Administrator controls (defaults, available categories, allowed channels, group settings, mandatory notifications, restrictions) and User controls within boundaries; Administrator restrictions and mandatory policies take precedence; precedence must be documented. | §3.13 |
| P9-PO-14 | **Interactive actions.** Notifications may contain one or more contextual actions; each action has a destination/authorized operation; every operation checks server-side authorization; actor and Principal context validated; possession never grants authorization; results/timestamps traceable; duplicate/repeated execution safe where applicable; engine must not bypass business-module authorization. | §3.14 |
| P9-PO-15 | **Bulk/broadcast.** Administrators can send through the central engine to all eligible recipients, selected groups, Representative, Marketer, Principal/Vendor, individual eligible users and specific Principals; configure category, importance, impact and channels; preview; record sender, audience, timestamps and results; same engine/policies; no independent subsystem. | §3.15 |
| P9-PO-16 | **System/security notifications.** Significant system, operational and security events use the same engine; examples include suspicious login, security/account changes, password/security changes, role/capability changes, Administrator–Principal association changes, operational failures, service interruptions, delivery-provider failures and data-integrity events; sensitive information minimized; recipients selected by relevance/authorization/ownership. | §3.16 |
| P9-PO-17 | **Audit trail.** Protected, searchable audit trail covering event origin, generation, recipient resolution, persistence, delivery attempts/results/errors, retries, read events, actions and administrative configuration/operation changes; protect against unauthorized modification/deletion; search/inspection for authorized Administrators; actor/time preserved; Principal isolation; ordinary notification retention distinct from audit retention; do not claim absolute immutability unless substantiated. | §3.17 |
| P9-PO-18 | **Analytics.** Administrative dashboard with total generated, counts over time, category/importance distribution, delivery success/failure, per-channel performance, read/unread, actionable interaction and provider/channel errors; filters by Principal, user type, category, importance, impact, date range and channel; export where appropriate; no cross-Principal exposure to unauthorized Administrators. | §3.18 |
| P9-PO-19 | **Localization.** Complete Persian and English administrative interfaces and notification content; RTL/LTR; dynamic placeholders compatible with both languages; appropriate date/time/number presentation; respect user/site language; localization is not a future enhancement. | §3.19 |
| P9-PO-20 | **Scalability.** Asynchronous queue-based processing; generation must not block critical business operations; batch processing for bulk; failed-queue handling; recovery after interruption; duplicate prevention; independent channel processing; future capacity expansion; no specific infrastructure/external queue service is approved. | §3.20 |
| P9-PO-21 | **Module integration API.** Documented/extensible internal API; modules publish events with context; integrate without internal engine details; standardized event definitions/contracts; engine resolves recipients/authorization; future modules integrate without core changes. | §3.21 |
| P9-PO-22 | **Extension/provider architecture.** Controlled extension architecture for channels, providers, categories, event definitions and specialized processors; documented contracts, validation, extension points, compatibility boundaries; ordinary extensions require no core engine changes; no unrestricted access to internals. | §3.22 |
| P9-PO-23 | **Vendor In-App surface (finalization of PO-DEC-01).** Vendors MUST have an in-app Synergy notification inbox. If Dokan is installed and active, the inbox MUST be integrated into the Dokan vendor dashboard. If Dokan is absent, Synergy MUST provide its own independent Vendor panel and notification inbox. WooCommerce remains the only mandatory dependency; Dokan remains optional. Email remains an additional first-release channel. Vendor notification access MUST NOT depend on Dokan or WooCommerce My Account alone. | Finalization §2 (PO-DEC-01) |
| P9-PO-24 | **Principal/Vendor human recipient mapping (finalization of PO-DEC-02).** All Administrators explicitly and validly associated with a Principal are eligible recipients of notifications concerning that Principal. By default every explicitly associated Administrator has access to all notification categories; authorized administration may restrict access by category. Restrictions MUST be enforced server-side. Association with a Principal does not grant access beyond the Administrator's actual authorization. This is the current policy and may be revisited; the provisional qualification is preserved. | Finalization §2 (PO-DEC-02) |
| P9-PO-25 | **Relationship-change behaviour (finalization of PO-DEC-03).** The original recipient and Principal/relationship snapshot MUST be preserved when a notification is generated. Historical recipients MUST NOT be retroactively re-resolved, transferred or rewritten when relationships change. Access to historical notifications MUST always be re-authorized against the actor's current permissions and current Principal context. Historical ownership and current authorization are separate concepts. | Finalization §2 (PO-DEC-03) |
| P9-PO-26 | **Default categories and category-based access (finalization of PO-DEC-04).** The first release MUST provide predefined notification categories for the system's own event types and business domains. Administrators can manage categories as permitted by the approved specification. Authorized administration MUST be able to configure which associated Administrators have access to which notification categories: all explicitly associated Administrators initially have access to all categories, and administration may subsequently restrict by category. Category access is actual authorization enforced server-side, not merely a preference or UI filter. Additional business categories MUST NOT be invented without documented approval. | Finalization §2 (PO-DEC-04) |
| P9-PO-27 | **Default impact levels (finalization of PO-DEC-05).** Impact is independent of Importance. The first release MUST provide configurable default Impact levels Low, Medium, High and Severe. Administrators can manage these levels within their authorized scope. The Product Owner considers these four levels sufficient for now; future revision remains possible. Importance and Impact MUST NOT be merged into one dimension. | Finalization §2 (PO-DEC-05) |
| P9-PO-28 | **Retention, expiry, archive and deletion (finalization of PO-DEC-06).** The engine MUST resolve Importance and Impact into exactly one definitive retention policy at creation and record it; no competing policies; future configuration changes MUST NOT silently change existing notifications; permanent retention MUST be supported. Initial defaults: ordinary/low-impact 30 days; medium 90 days; important/high-impact 180 days; critical/very-high-impact 365 days; selected notifications permanent. Authorized administrators may change durations within their authorized Principal/context; changes affect future notifications. Expiry: ordinary/low-impact and medium notifications are automatically deleted; important or higher-impact notifications move to the archive; archived notifications remain available for authorized manual deletion; permanent-retention notifications never expire and are never automatically deleted or archived, and may be deleted only manually by an authorized Administrator within the applicable Principal scope. Overlapping Importance/Impact combinations MUST resolve into one unambiguous policy; the deterministic precedence resolution is documented as an engineering resolution and flagged if Product Owner input is required. | Finalization §2 (PO-DEC-06) |
| P9-PO-29 | **Per-category field allow-lists (finalization of PO-DEC-07).** Each category MUST have its own allow-list of fields/placeholders permitted in notification content. Start with the minimum necessary non-sensitive fields. Authorized administrators may expand the list only with system-approved and security-vetted fields. Passwords, tokens, credentials and other prohibited secrets MUST NEVER be exposed. Inclusion of a field in notification content does not grant access to the underlying record; viewing details and executing actions require separate current authorization. Existing safe-placeholder, escaping and validation requirements are preserved. | Finalization §2 (PO-DEC-07) |

**Approval record:** `P9-PO-23…29` were approved by the Product Owner on
2026-12-03. They close `P9-PQ-01, -02, -03, -04a…04d` and the four former Group A
technical sub-decisions `TD-03b`, `TD-03c`, `TD-08b` and `TD-09b`. The 22
previously approved decisions are unchanged.

---

## 4. Technical proposals and classification

**None of these is a Product Owner-approved requirement.** They are technical
decisions classified as **Group A** (resolved by an approved Product Owner
decision), **Group B** (resolved by engineering within the approved
requirements), or **D** (deferred operational). See
[ARCHITECTURE.md](ARCHITECTURE.md) §22 for issue/why/options/risks and the
engineering resolutions.

| ID | Proposal | Recommendation | Class | Status |
|---|---|---|---|---|
| P9-TD-01 | Extend vs replace Phase 4.7 engine | Keep registry/intake concepts; add durable orchestration; replace in-process ledger as source of truth; adapt old delivery handlers. | **B** | Resolved — ER-01 (engineering) |
| P9-TD-02 | Durable notification/delivery persistence | Dedicated notification domain tables with a compatibility bridge; audit separate. | **B** | Resolved — ER-02 (engineering) |
| P9-TD-03a | Recipient/Principal ownership model — storage & isolation | Persisted `(user_id, principal_id)` recipient assignments; explicit Principal reference on every Principal-scoped notification. | **B** | Resolved — ER-03a (engineering) |
| P9-TD-03b | Principal/Vendor human recipient mapping | Which humans receive Principal/Vendor notifications and how they are mapped. | **A** | Resolved — P9-PO-24 |
| P9-TD-03c | Behaviour on relationship change | Historical notification visibility when a Marketer changes supervisor or a Representative changes Principal. | **A** | Resolved — P9-PO-25 |
| P9-TD-04a | Per-recipient read-state storage | Recipient `read_at`; channel read state only where reliable. | **B** | Resolved — ER-04a (engineering) |
| P9-TD-04b | Email read-state UI presentation | Display of the already-approved "unknown/not tracked" Email read model. | **B** | Resolved — ER-04b (engineering/UI) |
| P9-TD-05 | Per-channel delivery-state storage | One delivery row per recipient/channel + attempt history. | **B** | Resolved — ER-05 (engineering) |
| P9-TD-06 | Queue processing/recovery | Provider-neutral queue; Action Scheduler adapter when available; DB fallback; external queue future-only. | **B** | Resolved — ER-06 (engineering) |
| P9-TD-07a | Email provider contract — adapter | Provider-neutral Email adapter; baseline `wp_mail`; no open-tracking assumption. | **B** | Resolved — ER-07a (engineering) |
| P9-TD-07b | Email provider selection | Whether/when to adopt an approved transactional provider. | **D** | Deferred operational; no provider selected |
| P9-TD-08a | Retention snapshot/expiry mechanics | Snapshot policy id + duration/permanent + expiry; fail closed if unresolved; audit retention separate. | **B** | Resolved — ER-08a (engineering) |
| P9-TD-08b | Default retention durations & archive/delete default | The product default durations and whether expiry archives or deletes. | **A** | Resolved — P9-PO-28 |
| P9-TD-09a | Template rendering safety | Strict allow-list mechanism, context-aware escaping, preview, no eval. | **B** | Resolved — ER-09a (engineering) |
| P9-TD-09b | Per-category field allow-list content | Which event fields each category may expose. | **A** | Resolved — P9-PO-29 |
| P9-TD-10 | Interactive-action authorization | Module-owned handler + mandatory authorization callback + idempotency token. | **B** | Resolved — ER-10 (engineering) |
| P9-TD-11a | Audit integrity — mechanism | Append-only + hash chain + verification + restricted privileges; residual risk documented. | **B** | Resolved — ER-11a (engineering) |
| P9-TD-11b | Audit protection level | Required tamper-evidence/storage level beyond application controls. | **B** | Resolved — ER-11b (engineering); residual risk documented |
| P9-TD-12 | Bulk performance | Campaign record + chunked idempotent batches + checkpointing. | **B** | Resolved — ER-12 (engineering) |
| P9-TD-13 | Analytics performance | Daily rollups + indexed detail queries; scoped exports. | **B** | Resolved — ER-13 (engineering) |
| P9-TD-14 | Provider extension contracts | Explicit interfaces + claim-bound registry + version validation. | **B** | Resolved — ER-14 (engineering) |
| P9-TD-15 | Multilingual/RTL | Per-locale importance-level templates + shared placeholder schema + locale formatting. | **B** | Resolved — ER-15 (engineering) |

**Group A** items were resolved by the approved Product Owner decisions
`P9-PO-24`, `P9-PO-25`, `P9-PO-28` and `P9-PO-29`. **Group B** items are
resolved by engineering within the approved requirements and recorded as
`ER-01…ER-15` in [ARCHITECTURE.md](ARCHITECTURE.md) §22.2. **D** items remain
deferred operational decisions that do not block the provider-neutral baseline.
Split sub-decisions keep the original TD identifier for traceability. Full
alternatives, consequences and verification methods are in
[RECONCILIATION_REPORT.md](RECONCILIATION_REPORT.md) §7 and
[ARCHITECTURE.md](ARCHITECTURE.md) §22.2.

### 4.1 Resolved decisions (Group A and Group B)

All four former Group A sub-decisions are now resolved by approved Product Owner
decisions: `TD-03b` → `P9-PO-24`; `TD-03c` → `P9-PO-25`; `TD-08b` → `P9-PO-28`;
`TD-09b` → `P9-PO-29`.

The Group B sub-decisions in the table above, plus the low-level choices below,
do **not** materially change product behaviour, security, cost or scope. They are
resolved by engineering within the approved requirements and recorded in the
implementation report; the documented engineering resolutions are `ER-01…ER-15`
in [ARCHITECTURE.md](ARCHITECTURE.md) §22.2.

- table/index naming and exact column types;
- queue job payload shape;
- internal DTO/interface names;
- hash algorithm choice for audit evidence;
- rollup aggregation SQL;
- cache/transient usage.

`TD-07b` (email provider selection) remains a deferred operational decision; no
provider is selected and the `wp_mail` baseline is preserved. No resolution may
alter an approved product behaviour or reopen a settled product decision.

---

## 5. Resolved product questions (seven — closed 2026-12-03)

All seven former product questions were approved by the Product Owner on
2026-12-03. They are retained here for decision history and traceability; none is
an open question.

| Former question | Approved resolution | Decision | Date |
|---|---|---|---|
| P9-PQ-01 — Vendor In-App surface | Vendor in-app inbox; Dokan integration when active; independent Synergy Vendor panel when Dokan absent; WooCommerce only mandatory dependency; no dependency on Dokan or WooCommerce My Account alone. | **P9-PO-23** | 2026-12-03 |
| P9-PQ-02 — Principal/Vendor human recipient mapping | All explicitly and validly associated Administrators are eligible; default access to all categories; category restrictions server-side; association does not exceed authorization; provisional policy subject to review. | **P9-PO-24** | 2026-12-03 |
| P9-PQ-03 — relationship-change behaviour | Preserve original recipient/Principal snapshot; no retroactive re-resolution or rewriting; historical access re-authorized against current permissions/context. | **P9-PO-25** | 2026-12-03 |
| P9-PQ-04a — default category seed list | Predefined categories for the system's event domains; manageable; no additional business categories invented without approval. | **P9-PO-26** | 2026-12-03 |
| P9-PQ-04b — default impact labels/levels | Configurable defaults Low, Medium, High, Severe; independent of Importance; future revision possible. | **P9-PO-27** | 2026-12-03 |
| P9-PQ-04c — default retention durations + archive/delete default | 30/90/180/365 days and permanent; expiry deletes ordinary/medium, archives important/higher; archived available for manual deletion; permanent never auto-expires. | **P9-PO-28** | 2026-12-03 |
| P9-PQ-04d — per-category field allow-list | Per-category allow-list; start minimal non-sensitive; expand only approved/vetted fields; secrets never exposed; field inclusion does not grant record access. | **P9-PO-29** | 2026-12-03 |

The corresponding normative requirements and acceptance criteria are in
[PRODUCT_SPECIFICATION.md](PRODUCT_SPECIFICATION.md) and
[ACCEPTANCE_CRITERIA.md](ACCEPTANCE_CRITERIA.md). No question above remains
open, and no obsolete unresolved status remains in the register.

### 5.1 Consent scope (explicit finding — not an approved requirement)

Consent, opt-in, opt-out and consent-collection are **not** part of Phase 9.
No approved Product Owner decision (P9-PO-01…P9-PO-22) establishes a consent
requirement, consent workflow, consent store or mandatory user opt-in, and none
is introduced by this reconciliation. Existing approved controls remain intact:
Administrator-configured policies and mandatory notifications (P9-PO-13), the
In-App + Email channels (P9-PO-04), and user preference boundaries within
administrator restrictions. Using Email as a delivery channel does **not**
imply a consent requirement.

If the Product Owner later wants a consent/opt-in model, it is a **proposed new
product decision** requiring explicit approval before it may appear in
requirements or acceptance criteria. It is **not** added here. See
[RECONCILIATION_REPORT.md](RECONCILIATION_REPORT.md) §5 and §11.

### 5.2 Reclassified decisions (no longer Product Owner questions)

By explicit Product Owner classification, the following were **not** open product
questions. Their engineering/operational status is now final; none is an
approved product requirement.

| Former ID | Final status | Preserved constraint |
|---|---|---|
| P9-PQ-05 / TD-11b | **Engineering-resolved — ER-11b.** Engineering selected an application-level mechanism satisfying the already-approved protected Audit Trail (`P9-PO-17`) and documented residual risk. | No new Product Owner requirement for external compliance assurance is introduced; absolute immutability is not claimed. |
| P9-PQ-06 / TD-04b | **Engineering/UI-resolved — ER-04b.** The UI presents the already-decided state as unknown/not read; delivery is never shown as read. | Email delivery success does not mean Email was read; absent reliable provider evidence, Email read state remains unknown/not tracked (`P9-PO-06`, `P9-RD-05`, `P9-RD-06`). No tracking, receipts or consent are introduced. |
| TD-07b | **Deferred operational decision.** No provider is selected or integrated; non-blocking. | Provider-neutral adapter architecture and the `wp_mail` baseline are preserved (`P9-PO-04`, `P9-TD-07a`/ER-07a). |

The single optional consent proposal remains outside approved requirements and
acceptance criteria (see §5.1).

---

## 6. Legacy Phase 9 reconciliation

The earlier scope-reconciliation record
([p9-scope-reconciliation.md](../../decisions/p9-scope-reconciliation.md))
requested decisions because the roadmap said "No scope authorized." The
Product Owner has now supplied the approved product scope in the Phase 9
documentation mission. The historical IDs are reconciled explicitly; none is
silently deleted.

| Legacy ID | Previous status | Reconciliation | Remaining open part |
|---|---|---|---|
| P9-R1 | Phase 9 scope/AC required | **RESOLVED at product-scope level** by the Product Owner Phase 9 mission §3.1–§3.22. The scope is documented in [PRODUCT_SPECIFICATION.md](PRODUCT_SPECIFICATION.md). | Implementation remains NOT STARTED; technical decisions open. |
| P9-D1 | Notification source/contract | **Product level answered:** central engine must persist notifications. | Schema/store architecture is **ER-02** (engineering). |
| P9-D2 | Categories/types/labels open | **Product level answered:** categories are configurable and predefined for system event domains; examples are not exhaustive. | Resolved — categories **P9-PO-26**; default impact levels **P9-PO-27**. |
| P9-D3 | Recipient ownership/visibility open | **Product level answered:** Representative/Marketer/Principal/Vendor ownership, explicit Administrator associations, no cross-Principal leakage. | Resolved — human mapping **P9-PO-24**; relationship-change behaviour **P9-PO-25**; Vendor In-App surface **P9-PO-23**; storage model **P9-TD-03a** (ER-03a). |
| P9-D4 | Read/unread open | **Product level answered:** per-recipient read state, per-channel independence, mark individual/all, no assumed email-open tracking. | Storage model **P9-TD-04a**; Email read display **P9-TD-04b** (engineering/UI; approved model fixed). |
| P9-D5 | Privacy/retention/localization open | **Product level answered:** retention model, one policy, en/fa + RTL/LTR, privacy minimization. | Resolved — durations/expiry **P9-PO-28**; field allow-list **P9-PO-29**; audit protection **P9-TD-11a/TD-11b** (ER-11a/ER-11b). No consent requirement exists. |
| P9-D6 | Persistence architecture | **Product level answered:** durable persistence required; the old in-process ledger is insufficient. | Architecture choice **ER-01/ER-02** (engineering). |
| P9-D7 | Delivery channels/providers open | **Product level answered:** In-App + Email, channel-agnostic, future channels. | Queue **P9-TD-06** (ER-06), Email adapter **P9-TD-07a** (ER-07a), provider selection **P9-TD-07b** (deferred operational), Vendor In-App **P9-PO-23**. |
| P9-D8 | Administrative management open | **Product level answered:** comprehensive admin panel scope. | Exact UI/API design is an engineering decision after approval; no extra operations may be invented. |

**T5 remains visible.** The approved product decisions answer T5 at the product
level, and the former seven product questions (P9-PQ-01, -02, -03, -04a…04d) are
now resolved by `P9-PO-23…29`. Implementation choices remain engineering
resolutions (`ER-01…ER-15`); T5 is not silently closed as implemented. See
[p85-t5-notification-source.md](../../decisions/p85-t5-notification-source.md)
and [IMPLEMENTATION_READINESS.md](IMPLEMENTATION_READINESS.md) §2.

**Phase 4.7 durable-ledger obligation remains open.** The old engine is not
declared compliant. Its in-process ledger must not be represented as durable
persistence. See P85-R4 and P9-TD-01/P9-TD-02.

---

## 7. Reused earlier decisions

| Decision | Reused rule in Phase 9 |
|---|---|
| P8-D6 | Phase 8 displayed existing notifications only; Phase 9 owns generation/management/configuration and broader notification-system development. |
| P8-D7 | Portal audience is Representative/Marketer; Vendors use the provider dashboard; Administrators use `wp-admin`; no Vendor/Administrator portal in Synergy My Account. |
| P8-D8 | Provider-adapter boundary; Dokan optional and the only initially authorized provider; detection is never identity proof. |
| P8-D9 | Principal is a separate business entity from the WordPress Administrator; ownership, administration and delegation are distinct; Administrator does not imply Principal access. |
| P8-D10 | Single-vendor MVP has exactly one active Principal; architecture must remain reference-based/multi-Principal-capable; no hard-coded singleton. |
| P-01…P-08 | Durable Principal identity, explicit/audited Administrator associations, context selection/revalidation, no automatic re-binding. |
| BIZ-D001 | Representative may serve multiple Principals; relationships independent. |
| BIZ-D003 | Marketer is a direct child of a Representative; no nested Marketer parentage in MVP. |
| BIZ-D004 | Marketer is organizationally/contractually attached to the Representative, not directly to a Principal. |
| BIZ-D005 | Ending a Representative–Principal relationship stops Marketer activity only within that Principal's scope. |
| BIZ-D019 | Historical integrity: transfers/terminations/suspensions/catalogue/delegation changes must not rewrite historical records. |
| BIZ-D021 | Marketer privacy: Online Marketer sees own attributed orders/limited fields, never contact/address/phone; Offline Marketer sees contact only for attributed/assigned customers; ownership stays with Principal. |
| P8-D2 | Client is an authenticated WooCommerce customer with own-order access; Client notifications are excluded from Phase 9. |
| P8-D3 | Representative/Marketer financial visibility is read-only and own-scope; no financial mutation through notification actions. |
| P8-D5 | Legacy interfaces coexist; no removal without parity + separate approval. |

---

## 8. Deferred features

| Deferred feature | Status |
|---|---|
| Client notifications | Excluded from MVP; requires separate approval. |
| Scheduled notifications/time-based reminders | Excluded from MVP. |
| Event-specific template management | Excluded from MVP. |
| Per-channel administrator-managed templates | Excluded from MVP. |
| Retroactive retention-policy migration | Future design option only. |
| Telegram/WhatsApp/SMS/other channels | Future extension; not MVP. |
| Additional providers beyond the approved In-App/Email baseline | Future/technical decision. |
| External queue infrastructure | Future option; not approved. |
| General delegation/organization/tenant system | Not authorized; P-01…P-08 scope only. |
| Phase 10 integration/QA/RC | Not started. |

---

## 9. Change control

1. An approved P9-PO decision may be changed only by an explicit new Product
   Owner decision. It is annotated, never deleted.
2. A **Group A** P9-TD proposal becomes an approved technical decision only when
   the Product Owner (or an explicitly authorized delegate) approves it. A
   **Group B** proposal is resolved by engineering within the approved
   requirements and recorded in the implementation report. A **deferred
   operational** item remains deferred until an explicit decision is taken. Any
   approval receives a record and date.
3. A P9-PQ question is closed once answered by an approved Product Owner
   decision. An implementation choice does not answer a product question. All
   seven former P9-PQ questions are now closed.
4. No acceptance criterion may be marked PASS from a proposal. It requires
   implemented, executed evidence.
5. No deferred feature may enter MVP because an implementation found it
   convenient.
6. T5 and the Phase 4.7 durable-ledger obligation remain visible until an
   explicit approved decision closes them.

---

## 10. Decision status summary

| Category | Count | Status |
|---|---:|---|
| Approved Product Owner decisions | **29** (22 original + 7 finalization) | Approved |
| Reused earlier decisions | 15 groups | Preserved |
| Technical decisions (original IDs) | 15 | Classified |
| — Group A sub-decisions (PO) | 4 | **Resolved** (`P9-PO-24`, `-25`, `-28`, `-29`) |
| — Group B sub-decisions (engineering) | 17 | **Resolved** (`ER-01…ER-15`) |
| — Deferred operational sub-decision | 1 | Deferred (no provider selected) |
| Product questions | 7 | **Resolved** (`P9-PO-23…29`) |
| Legacy reconciliation IDs | 9 | Reconciled; resolved parts recorded |
| Deferred features | 10 | Deferred |

**No implementation authorization is claimed.** The 15 original TDs are
preserved; six were split into independently classified sub-decisions (TD-03 into
a/b/c, the rest into a/b), giving 22 sub-decisions in total (4 Group A resolved
by Product Owner, 17 Group B resolved by engineering, 1 deferred operational).
All seven former product questions are resolved. `P9-PO-01…29` are approved; the
seven finalization decisions preserve the qualifications stated by the Product
Owner.
