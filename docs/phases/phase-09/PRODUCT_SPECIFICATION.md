# Phase 9 — Central Notification System — Product Specification

> **Status:** Product scope documented from Product Owner-approved decisions,
> including the 2026-12-03 finalization of `P9-PO-23…29`.
> **Implementation is NOT STARTED and is NOT AUTHORIZED.** Technical architecture
> choices are recorded as engineering resolutions in
> [DECISIONS.md](DECISIONS.md) and
> [IMPLEMENTATION_READINESS.md](IMPLEMENTATION_READINESS.md).
> **Date:** 2026-12-03
> **Authority:** Product Owner Phase 9 documentation mission, approved
> decisions §3.1–§3.22 and the 2026-12-03 final product decisions.
> **Companions:** [ARCHITECTURE.md](ARCHITECTURE.md),
> [ACCEPTANCE_CRITERIA.md](ACCEPTANCE_CRITERIA.md),
> [DECISIONS.md](DECISIONS.md),
> [IMPLEMENTATION_READINESS.md](IMPLEMENTATION_READINESS.md),
> [TRACEABILITY_MATRIX.md](TRACEABILITY_MATRIX.md).

---

## 1. Document control

| Item | Value |
|---|---|
| Phase | 9 — Central Notification System |
| Document type | Product specification (normative product requirements) |
| Product Owner decisions | Approved `P9-PO-01…29`; treated as authoritative for this document |
| Implementation status | **NOT STARTED; IMPLEMENTATION NOT AUTHORIZED** |
| Technical decisions | Engineering resolutions recorded (`ER-01…ER-15`); `TD-07b` deferred — see [DECISIONS.md](DECISIONS.md) §4 |
| Owner acceptance of this document | **NOT CLAIMED** |
| Supersedes | The scope-gate portion of [p9-scope-reconciliation.md](../../decisions/p9-scope-reconciliation.md); its decision history is preserved |
| Change control | A product change requires an explicit new owner decision. Engineering may not silently widen scope. |

### 1.1 Normative language

- **MUST** / **MUST NOT** are mandatory product requirements.
- **SHOULD** is a strong expectation that may be deviated from only with a
  recorded decision.
- Requirement IDs are stable. They are never renumbered to hide a change.
- Product requirements describe behaviour, not schema or library choices.
- Technical proposals in [ARCHITECTURE.md](ARCHITECTURE.md) are **not**
  approved product decisions.

---

## 2. Executive summary

Phase 9 introduces one central notification system for the Synergy
MultiVendor Agents platform. The system converts approved business,
operational and security events into notifications for Representatives,
Marketers, Principals and Vendors, with In-App and Email delivery, durable
persistence, per-recipient read state, configurable importance/category/
impact/retention, per-channel delivery tracking and retry, interactive
actions, bulk notifications, a protected audit trail, analytics, complete
English/Persian localization, asynchronous processing, a documented module
integration API and a controlled extension architecture.

The product decisions are approved. The implementation architecture is not.
The existing Phase 4.7 notification engine is **infrastructure only**: it is
content-free, recipient-less, in-process and has no delivery handler. It does
**not** satisfy this specification and must not be represented as doing so.

---

## 3. Product objectives

These objectives are directional. The normative requirements are in §6–§11.

| ID | Objective |
|---|---|
| P9-OBJ-01 | Provide one trustworthy notification system for all approved audiences instead of scattered module-specific mechanisms. |
| P9-OBJ-02 | Make notification generation event-driven, asynchronous and independent of critical business transaction success. |
| P9-OBJ-03 | Preserve strict Principal and user isolation in ownership, visibility, read state, actions, analytics and audit. |
| P9-OBJ-04 | Give administrators operational control over categories, importance, impact, templates, retention, channels and preferences without code changes for ordinary configuration. |
| P9-OBJ-05 | Make delivery observable and recoverable: per-channel state, errors, retries, duplicate prevention and terminal failure. |
| P9-OBJ-06 | Support English and Persian, LTR and RTL, in both administrative and notification content. |
| P9-OBJ-07 | Provide a documented extension surface so future channels, providers, event definitions and processors do not require rewriting the core engine. |

---

## 4. Scope

### 4.1 In scope (MVP)

1. One central notification engine used by all business modules.
2. Event-driven notification generation from approved business, operational
   and security events.
3. Audience: Representative, Marketer, Principal and Vendor.
4. In-App and Email delivery channels.
5. Channel-agnostic engine with future channel/provider extensibility.
6. Principal-aware recipient resolution and server-side authorization.
7. Per-recipient read/unread state, read timestamps and unread counts.
8. Per-channel delivery and read-state distinction.
9. Configurable importance levels with Normal/Important/Critical defaults.
10. Configurable categories.
11. Impact classification independent of importance.
12. Exactly one retention policy per notification, with configurable
    durations and permanent retention.
13. Comprehensive administrative notification panel.
14. Per-channel delivery tracking, automatic and manual retry, duplicate
    prevention and terminal failure handling.
15. Administrator and user preference layers, with administrator precedence.
16. Interactive notifications with server-side authorization and traceable
    execution.
17. Administrator-initiated bulk/broadcast notifications through the same
    engine.
18. System and security notifications through the same engine.
19. Protected, searchable audit trail covering the full lifecycle.
20. Administrative analytics dashboard with filtering and export.
21. Complete English/Persian and RTL/LTR support.
22. Asynchronous queue-based processing, batch processing, failure recovery
    and future capacity expansion.
23. Documented internal module integration API.
24. Controlled extension architecture for channels, providers, categories,
    event definitions and specialized processors.

### 4.2 Out of scope (MVP)

| Excluded item | Rule |
|---|---|
| Client notifications | Explicitly excluded. Do not introduce Client notification support unless separately approved. |
| Scheduled notifications / time-based reminders | Explicitly excluded. Notifications originate from events only. |
| Event-specific template management | Explicitly excluded. One default message template per importance level is sufficient. |
| Per-channel administrator-managed templates | Explicitly excluded. The same importance-level template is used initially. |
| Retroactive retention-policy migration | Documented only as a future design option; not an approved feature. |
| Guaranteed email-open tracking | Not assumed. Email read state must not be fabricated. |
| Absolute audit immutability claim | Not claimed unless the architecture can substantiate it. |
| Additional administrative operations | Not to be invented without an identified proposal and owner approval. |
| Client portal changes | Outside Phase 9. |
| Phase 10 integration/RC work | Not started. |

### 4.3 Explicit non-goals

- Replacing WooCommerce order, commission, settlement or financial records.
- Making notification possession an authorization mechanism.
- Granting Administrators implicit Principal ownership.
- Making the existing Phase 4.7 in-process ledger a durable per-user store
  without an approved architecture decision.
- Installing external queue services, browsers, dependencies or
  infrastructure as part of this documentation mission.

---

## 5. User groups and surfaces

| Audience | Business identity | Approved surface / context | Notification ownership rule |
|---|---|---|---|
| Representative | Representative user identity | Synergy My Account portal (P8-D7) | Own Representative notifications |
| Marketer | Marketer user identity | Synergy My Account portal (P8-D7) | Own Marketer notifications |
| Principal | Principal business entity, not a WordPress role | Principal/business context; authorized Administrators operate in `wp-admin` | Principal-scoped notification ownership |
| Vendor | Provider-validated Vendor Principal (multivendor) | Synergy in-app notification inbox; integrated into the Dokan vendor dashboard when Dokan is active, otherwise Synergy's independent Vendor panel; Dokan optional, WooCommerce mandatory (P9-PO-23) | Relevant Vendor Principal and business context |
| Administrator | WordPress administration identity, separate from Principal | `wp-admin`; explicit Principal associations only | Receives Principal notifications only when explicitly associated and authorized |
| Client | WooCommerce customer | Separate My Account audience (P8-D2) | **Excluded from Phase 9** |

### 5.1 Audience boundary rules

- Audience membership is resolved server-side from identity, relationship and
  Principal records — never from a generic capability, menu visibility or
  provider presence.
- `synergyAgent`, WordPress `administrator`, and provider detection are not
  proof of Representative, Marketer, Vendor or Principal identity.
- The currently selected Principal context must be respected for
  Administrator operations.
- No notification or notification data may leak across Principals or users.

#### 5.1.1 Ownership, recipient and authorized viewer are distinct (clarification)

The approved ownership decision (P9-PO-05) separates three concepts that must
not be conflated. This clarification restates approved requirements and adds no
new product rule; the architecture is in [ARCHITECTURE.md](ARCHITECTURE.md) §6.1.

- **Principal ownership** — which Principal is the business owner of the
  notification context (recorded as the notification's Principal reference).
- **Notification recipient** — which user/account is designated to receive the
  notification through a channel (resolved and recorded server-side).
- **Authorized viewer** — which authenticated actor is permitted to read the
  notification and its permitted content at request time (re-checked
  server-side).

Owning a notification does not by itself deliver it to any user; delivery does
not grant access to the owning Principal, entity or protected resource; and
possession of a notification is never authorization (P9-OWN-08, P9-ACT-05,
P9-SEC-05).

### 5.2 Vendor In-App surface (resolved 2026-12-03)

The earlier product-surface conflict is resolved by approved decision
`P9-PO-23`. Vendors have an in-app Synergy notification inbox. When Dokan is
installed and active, the inbox is integrated into the Dokan vendor dashboard;
when Dokan is absent, Synergy provides its own independent Vendor panel and
notification inbox. WooCommerce remains the only mandatory dependency and Dokan
remains optional. Vendor notification access does not depend on Dokan or on
WooCommerce My Account alone. `P8-D7` continues to govern Representative/
Marketer portal scope; it no longer leaves the Vendor In-App surface undefined.

### 5.3 Approved finalization decisions (2026-12-03)

The Product Owner approved `PO-DEC-01…07` as `P9-PO-23…P9-PO-29`. They are
recorded in [DECISIONS.md](DECISIONS.md) §3 and expressed in §6–§11. The seven
decisions cover: Vendor In-App independence from Dokan (`P9-PO-23`); Principal/
Vendor recipient mapping and category access (`P9-PO-24`); relationship-change
snapshots and current re-authorization (`P9-PO-25`); predefined categories and
category-based access control (`P9-PO-26`); default Impact levels (`P9-PO-27`);
retention defaults and expiry/archive/delete (`P9-PO-28`); and per-category field
allow-lists (`P9-PO-29`). No previously approved decision was changed.

---

## 6. Functional requirements

All requirements in this section are **approved product requirements** derived
from the Product Owner decisions. Source references use the mission section
numbers.

### 6.1 Audience

| ID | Requirement | Source |
|---|---|---|
| P9-AUD-01 | The first release MUST support notifications for Representative, Marketer, Principal and Vendor. | §3.1 |
| P9-AUD-02 | Client notifications MUST NOT be included in Phase 9. | §3.1 |
| P9-AUD-03 | Audience eligibility MUST be enforced server-side; UI hiding is never a boundary. | §3.1, §3.5 |
| P9-AUD-04 | No audience may see another audience's, another user's or another Principal's notification data. | §3.5 |
| P9-AUD-05 | Vendors MUST have an in-app Synergy notification inbox. When Dokan is installed and active the inbox MUST be integrated into the Dokan vendor dashboard; when Dokan is absent Synergy MUST provide an independent Vendor panel and notification inbox. WooCommerce is the only mandatory dependency; Dokan remains optional. Vendor notification access MUST NOT depend on Dokan or WooCommerce My Account alone. | P9-PO-23 |

### 6.2 Central notification engine

| ID | Requirement | Source |
|---|---|---|
| P9-ENG-01 | One centralized notification generation and management engine MUST exist. | §3.2 |
| P9-ENG-02 | Business modules MUST NOT independently implement their own notification-generation systems. | §3.2 |
| P9-ENG-03 | The engine MUST handle the common lifecycle: event intake, classification, recipient resolution, authorization/ownership validation, importance/impact assignment, message generation, persistence, retention assignment, channel delivery, read-state management, interactive actions, delivery-failure handling and audit recording. | §3.2 |
| P9-ENG-04 | Modules MUST integrate through documented interfaces. | §3.2 |
| P9-ENG-05 | The engine MUST be channel-agnostic. | §3.4 |
| P9-ENG-06 | The engine MUST resolve the applicable retention policy into exactly one definitive policy before or during notification creation. | §3.10 |

### 6.3 Event-driven generation

| ID | Requirement | Source |
|---|---|---|
| P9-EVT-01 | Notifications MUST originate from actual business, operational or security events. | §3.3 |
| P9-EVT-02 | Business modules MUST be able to publish notification-worthy events through the central integration contract. | §3.3 |
| P9-EVT-03 | The first release MUST NOT include independently scheduled notifications or time-based reminders. | §3.3 |
| P9-EVT-04 | Event intake MUST validate event identity/context and record event origin for traceability. | §3.2, §3.17 |

### 6.4 Delivery channels

| ID | Requirement | Source |
|---|---|---|
| P9-CHN-01 | In-App delivery MUST be supported. | §3.4 |
| P9-CHN-02 | Email delivery MUST be supported. | §3.4 |
| P9-CHN-03 | The architecture MUST allow future Telegram, WhatsApp, SMS and other channel extensions without rewriting the core engine. | §3.4 |
| P9-CHN-04 | Different providers for the same channel MUST be supportable through standardized provider contracts. | §3.4 |
| P9-CHN-05 | Adding a channel or replacing a provider MUST NOT require rewriting the core notification engine. | §3.4 |

### 6.5 Ownership and recipient resolution

| ID | Requirement | Source |
|---|---|---|
| P9-OWN-01 | Representative notifications MUST belong to the corresponding Representative user identity. | §3.5 |
| P9-OWN-02 | Marketer notifications MUST belong to the corresponding Marketer user identity. | §3.5 |
| P9-OWN-03 | Principal/Vendor notifications MUST belong to the relevant Principal and its business context. | §3.5 |
| P9-OWN-04 | Administrators MUST receive Principal-related notifications only when explicitly associated and authorized. | §3.5 |
| P9-OWN-05 | An Administrator MAY manage multiple Principals only through explicit authorization. | §3.5 |
| P9-OWN-06 | Multiple Administrators MAY be associated with one Principal. | §3.5 |
| P9-OWN-07 | The currently selected Principal context MUST be respected. | §3.5 |
| P9-OWN-08 | No notification or notification data may leak across Principals; recipient resolution and authorization MUST be server-side. | §3.5 |
| P9-OWN-09 | The engine MUST NOT assume that a WordPress Administrator is automatically a Principal. | §3.5 |
| P9-OWN-10 | The existing Principal architecture and its approved decisions MUST be preserved. | §3.5 |
| P9-OWN-11 | All Administrators explicitly and validly associated with a Principal MUST be eligible recipients of notifications concerning that Principal. By default every explicitly associated Administrator has access to all notification categories; authorized administration MAY restrict access by category. These restrictions MUST be enforced server-side. Association with a Principal MUST NOT grant access beyond the Administrator's actual authorization. This is the current policy and may be revisited. | P9-PO-24 |
| P9-OWN-12 | The original recipient and Principal/relationship snapshot MUST be preserved at notification generation. Historical recipients MUST NOT be retroactively re-resolved, transferred or rewritten when relationships change. Access to historical notifications MUST always be re-authorized against the actor's current permissions and current Principal context. Historical ownership and current authorization are separate concepts. | P9-PO-25 |

### 6.6 Read and unread semantics

| ID | Requirement | Source |
|---|---|---|
| P9-RD-01 | Read state MUST be independent for each recipient and MUST support Read, Unread, read timestamp and unread count. | §3.6 |
| P9-RD-02 | Recipients MUST be able to mark individual notifications as read and mark all applicable notifications as read. | §3.6 |
| P9-RD-03 | One recipient reading a notification MUST NOT change another recipient's read state. | §3.6 |
| P9-RD-04 | Read state MUST be independent between delivery channels. | §3.6 |
| P9-RD-05 | The system MUST distinguish notification-level read state from channel-level delivery/read state. | §3.6 |
| P9-RD-06 | Email-open tracking MUST NOT be assumed or fabricated. | §3.6 |

### 6.7 Importance levels

| ID | Requirement | Source |
|---|---|---|
| P9-IMP-01 | Notification importance levels MUST be configurable. | §3.7 |
| P9-IMP-02 | Default levels MUST be Normal, Important and Critical; these are defaults, not a hard-coded limit. | §3.7 |
| P9-IMP-03 | Administrators MUST be able to add, remove/deactivate where safe, rename and reorder levels. | §3.7 |
| P9-IMP-04 | Administrators MUST be able to configure visual presentation and relevant channel-delivery behaviour per level. | §3.7 |
| P9-IMP-05 | Administrators MUST be able to customize the message associated with each importance level, with a default message template per level, safe dynamic placeholders, validation/escaping, Persian and English content, and preview where appropriate. | §3.7 |
| P9-IMP-06 | The engine MUST NOT be technically dependent on exactly three importance levels. | §3.7 |
| P9-IMP-07 | The first release MUST NOT require event-specific template management or separate administrator-managed templates for every channel. | §3.7 |

### 6.8 Categories

| ID | Requirement | Source |
|---|---|---|
| P9-CAT-01 | Notification categories MUST be configurable, including create, rename, configure properties and deactivate. | §3.8 |
| P9-CAT-02 | Administrators MUST be able to manage category availability for relevant user groups. | §3.8 |
| P9-CAT-03 | Notification preferences MUST be configurable based on categories. | §3.8 |
| P9-CAT-04 | Categories such as Orders, Payments, Commissions, Security, Account, Access management and System operations are examples only, not an exhaustive or immutable list. | §3.8, P9-PO-26 |
| P9-CAT-05 | The first release MUST provide predefined notification categories for the system's own event types and business domains. Additional business categories MUST NOT be invented as approved product decisions without documented approval. | §3.8, P9-PO-26 |
| P9-CAT-06 | Authorized administration MUST be able to configure which explicitly associated Administrators have access to which notification categories. All explicitly associated Administrators initially have access to all categories; access MAY subsequently be restricted by category. Category access is actual authorization enforced server-side, not merely a preference or UI filter. | P9-PO-26 |

### 6.9 Impact

| ID | Requirement | Source |
|---|---|---|
| P9-IMPT-01 | Importance and impact MUST be independent concepts. | §3.9 |
| P9-IMPT-02 | Impact MUST represent longer-term business, financial, legal or operational significance. | §3.9 |
| P9-IMPT-03 | An ordinary notification MAY still have significant long-term impact. | §3.9 |
| P9-IMPT-04 | The system MUST support an independently configurable impact classification or equivalent mechanism. | §3.9 |
| P9-IMPT-05 | The first release MUST provide configurable default Impact levels Low, Medium, High and Severe. Impact remains independent of Importance; the four levels are sufficient for now and may be revised in future. | P9-PO-27 |

### 6.10 Retention policy

| ID | Requirement | Source |
|---|---|---|
| P9-RET-01 | The central engine MUST determine the default retention policy from the notification's importance and impact. | §3.10 |
| P9-RET-02 | Administrators MUST be able to override the engine's default retention configuration through settings. | §3.10 |
| P9-RET-03 | Every generated notification MUST receive exactly ONE retention policy. | §3.10 |
| P9-RET-04 | No notification may simultaneously be subject to multiple retention policies. | §3.10 |
| P9-RET-05 | The selected retention policy MUST be recorded for that notification. | §3.10 |
| P9-RET-06 | Retention behaviour MUST remain unambiguous throughout the notification lifecycle. | §3.10 |
| P9-RET-07 | Retention settings MUST support configurable durations and permanent retention. | §3.10 |
| P9-RET-08 | Expired notifications MUST be eligible for the configured archival or deletion process. | §3.10 |
| P9-RET-09 | Important and impactful notifications MUST be retainable for extended periods or permanently. | §3.10 |
| P9-RET-10 | Changing default policy configuration MUST NOT retroactively change existing notifications; retroactive migration is a future design option only. | §3.10 |
| P9-RET-11 | Initial default retention MUST be: ordinary/low-impact 30 days; medium 90 days; important/high-impact 180 days; critical/very-high-impact 365 days; selected notifications permanent. On expiry, ordinary/low-impact and medium notifications MUST be automatically deleted; important or higher-impact notifications MUST move to the archive and remain available for authorized manual deletion; permanent-retention notifications MUST never expire and MUST NOT be automatically deleted or archived, and MAY be deleted only manually by an authorized Administrator within the applicable Principal scope. Authorized administrators MAY change durations within their authorized Principal/context for future notifications. | P9-PO-28 |

### 6.11 Notification administration panel

| ID | Requirement | Source |
|---|---|---|
| P9-ADM-01 | Administrators MUST be able to view generated notifications and search them. | §3.11 |
| P9-ADM-02 | Administrators MUST be able to filter by recipient, Principal, category, importance, impact and date. | §3.11 |
| P9-ADM-03 | Administrators MUST be able to inspect per-channel delivery status and delivery failures. | §3.11 |
| P9-ADM-04 | Authorized Administrators MUST be able to retry failed deliveries manually. | §3.11 |
| P9-ADM-05 | Administrators MUST be able to manage importance levels, categories, importance-level message templates, retention defaults/overrides, delivery-channel settings and user notification preferences/policies. | §3.11 |
| P9-ADM-06 | Administrators MUST be able to inspect notification lifecycle and audit records. | §3.11 |
| P9-ADM-07 | Additional administrative operations MUST NOT be invented without an identified proposal. | §3.11 |

### 6.12 Delivery reliability and retry

| ID | Requirement | Source |
|---|---|---|
| P9-DLV-01 | Each delivery channel MUST have independent delivery tracking. | §3.12 |
| P9-DLV-02 | Delivery records MUST expose error details. | §3.12 |
| P9-DLV-03 | Automatic retries MUST be supported. | §3.12 |
| P9-DLV-04 | Retry count and retry intervals MUST be configurable. | §3.12 |
| P9-DLV-05 | Authorized Administrators MUST be able to retry manually. | §3.12 |
| P9-DLV-06 | Duplicate-delivery prevention MUST exist. | §3.12 |
| P9-DLV-07 | Channels MUST execute independently; failure in one channel MUST NOT automatically stop other channels. | §3.12 |
| P9-DLV-08 | The design MUST distinguish notification generation success, persistence success, individual channel delivery status, retry state and terminal failure state. | §3.12 |
| P9-DLV-09 | Successful notification generation MUST NOT be represented as successful delivery. | §3.12 |

### 6.13 User notification preferences

| ID | Requirement | Source |
|---|---|---|
| P9-PREF-01 | Two configuration layers MUST exist: Administrator controls and User controls. | §3.13 |
| P9-PREF-02 | Administrators MUST be able to configure default preferences, available categories, allowed channels, settings for user groups, mandatory notifications and restrictions on user-level preferences. | §3.13 |
| P9-PREF-03 | Users MUST be able to configure preferences within administrator-established boundaries. | §3.13 |
| P9-PREF-04 | Administrators MUST be able to enforce mandatory notifications that users cannot disable. | §3.13 |
| P9-PREF-05 | Administrator restrictions and mandatory policies MUST take precedence over user preferences, and that precedence MUST be documented. | §3.13 |

### 6.14 Interactive notifications

| ID | Requirement | Source |
|---|---|---|
| P9-ACT-01 | Notifications MAY contain one or more contextual actions. | §3.14 |
| P9-ACT-02 | Each action MUST be associated with an appropriate destination or authorized operation. | §3.14 |
| P9-ACT-03 | Every operation MUST perform server-side authorization checks. | §3.14 |
| P9-ACT-04 | The current authenticated actor and Principal context MUST be validated. | §3.14 |
| P9-ACT-05 | Notification possession MUST NEVER grant authorization. | §3.14 |
| P9-ACT-06 | Action results and execution timestamps MUST be traceable. | §3.14 |
| P9-ACT-07 | Duplicate or repeated action execution MUST be handled safely where applicable. | §3.14 |
| P9-ACT-08 | The notification engine MUST NOT bypass existing business-module authorization rules. | §3.14 |

### 6.15 Bulk and broadcast notifications

| ID | Requirement | Source |
|---|---|---|
| P9-BULK-01 | Administrators MUST be able to target all eligible recipients, selected user groups, Representative, Marketer, Principal/Vendor, individual eligible users and specific Principals. | §3.15 |
| P9-BULK-02 | Bulk notifications MUST allow configuration of category, importance, impact and permitted delivery channels. | §3.15 |
| P9-BULK-03 | Bulk notifications MUST support preview before sending. | §3.15 |
| P9-BULK-04 | The system MUST record sender identity, target audience, creation/execution timestamps and delivery results. | §3.15 |
| P9-BULK-05 | Bulk notifications MUST use the same central engine and standard policies. | §3.15 |
| P9-BULK-06 | Bulk notifications MUST NOT create an independent notification subsystem. | §3.15 |

### 6.16 System and security notifications

| ID | Requirement | Source |
|---|---|---|
| P9-SYS-01 | Notifications originating from significant system, operational and security events MUST use the same central engine. | §3.16 |
| P9-SYS-02 | The system MUST support examples including suspicious login activity, security-related account changes, password/security information changes, role/capability changes, Administrator–Principal association changes, important operational failures, service interruptions, delivery-provider failures and significant data-integrity events. | §3.16 |
| P9-SYS-03 | Sensitive information MUST NOT be exposed unnecessarily in notification content. | §3.16 |
| P9-SYS-04 | Recipient selection for system/security notifications MUST be based on event relevance, authorization and ownership. | §3.16 |

### 6.17 Audit trail

| ID | Requirement | Source |
|---|---|---|
| P9-AUDT-01 | A protected, searchable notification Audit Trail is mandatory. | §3.17 |
| P9-AUDT-02 | The audit trail MUST cover event origin, generation, recipient resolution, persistence, channel delivery attempts, delivery results, errors, retries, read events, interactive actions and administrative changes affecting notification configuration or operation. | §3.17 |
| P9-AUDT-03 | Audit records MUST be protected against unauthorized modification and deletion. | §3.17 |
| P9-AUDT-04 | Authorized Administrators MUST have search and inspection capabilities. | §3.17 |
| P9-AUDT-05 | Actor identity and timestamps MUST be preserved where applicable. | §3.17 |
| P9-AUDT-06 | Audit access MUST respect Principal isolation and access controls. | §3.17 |
| P9-AUDT-07 | Ordinary notification retention and audit-record retention MUST be explicitly distinguished. | §3.17 |
| P9-AUDT-08 | Absolute immutability MUST NOT be claimed unless the proposed architecture substantiates it. | §3.17 |

### 6.18 Analytics and reporting

| ID | Requirement | Source |
|---|---|---|
| P9-AN-01 | An administrative analytics dashboard MUST report total generated notifications, counts over time, category distribution, importance distribution, delivery success rate, delivery failure rate, per-channel performance, read/unread counts, actionable-notification interaction and provider/channel errors. | §3.18 |
| P9-AN-02 | Analytics MUST support filtering by Principal, user type, category, importance, impact, date range and channel. | §3.18 |
| P9-AN-03 | Report export capabilities MUST be provided where appropriate. | §3.18 |
| P9-AN-04 | Analytics and exports MUST NOT expose cross-Principal information to unauthorized Administrators. | §3.18 |

### 6.19 Localization

| ID | Requirement | Source |
|---|---|---|
| P9-I18N-01 | Persian and English administrative interfaces MUST be supported. | §3.19 |
| P9-I18N-02 | Persian and English notification content MUST be supported. | §3.19 |
| P9-I18N-03 | Complete RTL and LTR support MUST be provided. | §3.19 |
| P9-I18N-04 | Dynamic placeholders MUST be compatible with both languages. | §3.19 |
| P9-I18N-05 | Appropriate date, time and number presentation MUST be provided. | §3.19 |
| P9-I18N-06 | The relevant user/site language configuration MUST be respected. | §3.19 |
| P9-I18N-07 | Localization MUST NOT be treated as a future enhancement. | §3.19 |

### 6.20 Scalability and processing architecture

| ID | Requirement | Source |
|---|---|---|
| P9-SCL-01 | The architecture MUST use asynchronous queue-based processing. | §3.20 |
| P9-SCL-02 | Notification generation MUST NOT block critical business operations. | §3.20 |
| P9-SCL-03 | Batch processing MUST be supported for bulk notifications. | §3.20 |
| P9-SCL-04 | Failed-queue handling MUST exist. | §3.20 |
| P9-SCL-05 | Recovery after service interruptions MUST be supported. | §3.20 |
| P9-SCL-06 | Duplicate prevention MUST exist. | §3.20 |
| P9-SCL-07 | Channel processing MUST be independent. | §3.20 |
| P9-SCL-08 | Future processing-capacity expansion MUST remain possible. | §3.20 |
| P9-SCL-09 | No specific external queue service or infrastructure is approved by this requirement. | §3.20 |

### 6.21 Internal module integration API

| ID | Requirement | Source |
|---|---|---|
| P9-API-01 | The central engine MUST expose a documented and extensible internal API/contract. | §3.21 |
| P9-API-02 | Business modules MUST be able to publish notification-worthy events with the necessary event context. | §3.21 |
| P9-API-03 | Modules MUST be able to integrate without depending on internal engine implementation details. | §3.21 |
| P9-API-04 | Standardized event definitions and contracts MUST be used. | §3.21 |
| P9-API-05 | The engine MUST be responsible for common processing, including recipient resolution and authorization. | §3.21 |
| P9-API-06 | Future modules MUST be able to integrate without requiring changes to the core notification engine. | §3.21 |

### 6.22 Extension and provider architecture

| ID | Requirement | Source |
|---|---|---|
| P9-EXT-01 | Future developers MUST be able to add delivery channels. | §3.22 |
| P9-EXT-02 | Future developers MUST be able to add delivery providers. | §3.22 |
| P9-EXT-03 | Future developers MUST be able to add event categories and event definitions. | §3.22 |
| P9-EXT-04 | Future developers MUST be able to add specialized processors. | §3.22 |
| P9-EXT-05 | Documented contracts, validation, controlled extension points and compatibility boundaries MUST exist. | §3.22 |
| P9-EXT-06 | Ordinary extensions MUST NOT require modifying core engine code. | §3.22 |
| P9-EXT-07 | Unrestricted access to internal engine operations MUST NOT be introduced. | §3.22 |

---

## 7. Non-functional requirements

| ID | Requirement | Source |
|---|---|---|
| P9-NFR-01 | All notification operations and data access MUST enforce server-side identity, authorization and Principal-context validation. | §3.5, §3.14, §3.17 |
| P9-NFR-02 | Notification data MUST be minimized to what the recipient is authorized to see; sensitive data must not be exposed unnecessarily. | §3.16 |
| P9-NFR-03 | Notification failures MUST be isolated from business outcomes and from other channels. | §3.2, §3.12 |
| P9-NFR-04 | The full lifecycle MUST be auditable. | §3.17 |
| P9-NFR-05 | The architecture MUST support significant notification volume through asynchronous, batch and recoverable processing. | §3.20 |
| P9-NFR-06 | The architecture MUST remain maintainable and extensible without core rewrites for ordinary extensions. | §3.21, §3.22 |
| P9-NFR-07 | Existing accepted portal contracts, financial read-only behaviour and Principal boundaries MUST remain backward compatible. | §4, §3.5 |
| P9-NFR-08 | Delivery, queue and provider failures MUST be observable through structured status/error records. | §3.12, §3.17, §3.18 |
| P9-NFR-09 | Duplicate generation, duplicate delivery and repeated action execution MUST be prevented or handled safely. | §3.12, §3.14, §3.20 |

---

## 8. Configuration requirements

| ID | Requirement | Source |
|---|---|---|
| P9-CFG-01 | Administrators MUST be able to configure importance levels, categories, importance-level message templates, retention defaults/overrides, delivery-channel settings and user notification policies. | §3.7–§3.13 |
| P9-CFG-02 | Administrative changes affecting notification configuration or operation MUST be audited. | §3.17 |
| P9-CFG-03 | Removing or deactivating a configuration item MUST be safe: existing notifications remain readable and retain their recorded policy/classification. | §3.7, §3.10 |
| P9-CFG-04 | Configuration input MUST be validated; unsafe or malformed configuration MUST fail closed without corrupting existing notifications. | §3.7, §3.10 |
| P9-CFG-05 | Administrator restrictions and mandatory policies MUST take precedence over user preferences. | §3.13 |
| P9-CFG-06 | Changing default retention/configuration MUST NOT retroactively rewrite existing notification policy snapshots. | §3.10 |

---

## 9. Security and privacy requirements

| ID | Requirement | Source |
|---|---|---|
| P9-SEC-01 | Strict cross-Principal and cross-user isolation MUST be enforced in every notification read, mutation, action, export and analytics query. | §3.5, §3.18 |
| P9-SEC-02 | A WordPress Administrator MUST NOT be treated as an implicit Principal. | §3.5 |
| P9-SEC-03 | Administrator–Principal access MUST be explicit, scoped and revocable. | §3.5 |
| P9-SEC-04 | The selected Principal context MUST be revalidated server-side on every protected operation. | §3.5 |
| P9-SEC-05 | Notification possession MUST NOT grant authorization to view or act on a resource. | §3.14 |
| P9-SEC-06 | State-changing notification operations MUST use appropriate CSRF/nonce protection. | §3.6, §3.14, §3.11 |
| P9-SEC-07 | Notification content and action labels MUST be escaped for their output context. | §3.7, §3.14 |
| P9-SEC-08 | Template placeholders and database queries MUST be validated/parameterized to prevent injection. | §3.7 |
| P9-SEC-09 | Personally identifiable information MUST be minimized and must respect BIZ-D021 Marketer privacy restrictions. | §3.16, BIZ-D021 |
| P9-SEC-10 | Audit records MUST be protected from unauthorized application-level modification/deletion. | §3.17 |
| P9-SEC-11 | Analytics and exports MUST enforce the same Principal isolation as notification reads. | §3.18 |
| P9-SEC-12 | Provider credentials and secrets MUST NOT be exposed in notification content, logs or audit records. | §3.16, §3.17 |
| P9-SEC-13 | Each notification category MUST have its own allow-list of fields/placeholders permitted in notification content. Start with the minimum necessary non-sensitive fields; expand only with system-approved and security-vetted fields. Passwords, tokens, credentials and prohibited secrets MUST NEVER be exposed. Inclusion of a field in notification content MUST NOT grant access to the underlying record; viewing details and executing actions require separate current authorization. | P9-PO-29 |

---

## 10. Notification lifecycle

The approved lifecycle is normative at the stage level. The exact state names
and storage representation are technical decisions.

| ID | Stage | Required outcome |
|---|---|---|
| P9-LC-01 | Event intake | A validated notification-worthy event enters the central engine with origin and idempotency context. |
| P9-LC-02 | Classification | Category, importance and impact are assigned from approved configuration/event definition. |
| P9-LC-03 | Recipient resolution and authorization | Authoritative recipients are resolved and authorized server-side with Principal context. |
| P9-LC-04 | Importance/impact assignment | Importance and impact remain independent; both are recorded. |
| P9-LC-05 | Message generation | The applicable importance-level template renders localized title/body and safe placeholders. |
| P9-LC-06 | Persistence | The notification, recipients, classification and one retention policy are durably recorded. |
| P9-LC-07 | Retention assignment | Exactly one definitive retention policy is recorded/snapshotted. |
| P9-LC-08 | Channel delivery | Each permitted channel is processed independently with status, attempts and errors. |
| P9-LC-09 | Read-state management | Per-recipient and per-channel read state is maintained without cross-recipient effects. |
| P9-LC-10 | Interactive actions | Actions are rendered and executed only through server-side authorization. |
| P9-LC-11 | Delivery failure handling | Automatic/manual retry, terminal failure and duplicate prevention are applied. |
| P9-LC-12 | Audit recording | Every stage, actor, timestamp, result and error is recorded in the protected audit trail. |
| P9-LC-13 | Terminal state | Notification and channel states resolve to explicit terminal outcomes; generation success is not delivery success. |

---

## 11. Data, privacy and retention principles

1. Notification content is recipient-facing data; it must be scoped to the
   owning Principal and authorized recipients.
2. The notification record must retain the classification snapshot used at
   creation (category, importance, impact, retention policy) so later
   configuration changes do not rewrite history.
3. Exactly one retention policy must be attached to each notification. The
   policy must be resolvable to a duration or permanent retention and an
   expiry/eligibility decision. Approved initial defaults are 30 days
   (ordinary/low-impact), 90 days (medium), 180 days (important/high-impact),
   365 days (critical/very-high-impact) and permanent for selected
   notifications (P9-PO-28). Overlapping importance/impact combinations
   resolve to one unambiguous policy through the documented engineering
   precedence resolution.
4. Ordinary notification retention is separate from audit-record retention.
5. Expired notifications may be archived or deleted only through the
   configured process; ordinary/low-impact and medium notifications are
   automatically deleted, important or higher-impact notifications are
   archived and remain available for authorized manual deletion, and
   permanent-retention notifications never expire automatically and may be
   deleted only manually by an authorized Administrator within the applicable
   Principal scope (P9-PO-28). Audit evidence follows its own policy.
6. Email read state must not be inferred from delivery. In-App read state is
   explicit; Email read state remains unknown unless an approved provider
   supplies a reliable receipt.
7. No cross-Principal aggregate, export or audit view may be exposed to an
   unauthorized Administrator.
8. Historical notifications retain the recipient and Principal/relationship
   snapshot taken at creation; relationship changes do not rewrite history,
   and access is re-authorized against current permissions and current
   Principal context (P9-PO-25).

---

## 12. Acceptance criteria

The testable criteria are defined in
[ACCEPTANCE_CRITERIA.md](ACCEPTANCE_CRITERIA.md). Every requirement in §6–§11
is mapped to at least one criterion in
[TRACEABILITY_MATRIX.md](TRACEABILITY_MATRIX.md).

The acceptance criteria explicitly cover:

- authorization and Principal isolation;
- per-recipient and per-channel read-state independence;
- exactly one retention policy;
- importance/impact independence;
- delivery failure, retry, duplicate prevention and recovery;
- interactive-action authorization;
- audit protection and search;
- English/Persian and RTL/LTR;
- asynchronous processing and module/provider extension.

---

## 13. Dependencies

| Dependency | Relationship |
|---|---|
| Phase 4.7 NotificationEngine | Existing registry/funnel infrastructure. It does **not** satisfy this specification and requires extension or replacement for durable, recipient-aware, channel-delivering behaviour. |
| Phase 4.2 identity/access | Server-side identity and capability decisions. |
| Phase 8.2 Principal layer (P-01…P-08) | Durable Principal identity, explicit Administrator associations, context selection and revalidation. |
| P8-D7 portal audience | Representative/Marketer portal boundary; Vendor/Administrator surfaces remain separate. |
| P8-D9/P8-D10 | Principal ownership/administration separation and cardinality rules. |
| P8-D8 provider adapter | Vendor identity validation; detection is never identity proof. |
| BIZ-D001/D003/D004/D005 | Representative–Principal and Marketer–Representative relationships. |
| BIZ-D021 | Marketer privacy and customer-data restrictions. |
| BIZ-D019 | Historical integrity: no silent rewrite of historical records. |
| Existing REST/namespace conventions | `sma-admin/v1` for administration; `sma-commercial/v1` for participant routes. |
| Existing schema-installer pattern | Idempotent `CREATE TABLE IF NOT EXISTS`, no destructive migrations. |
| Existing test infrastructure | PHP unit/static, PHPUnit integration, Cypress component/E2E, live probes. |

---

## 14. Resolved product questions and remaining limitations

All formerly open product questions were approved on 2026-12-03. They are
retained for history; none is an implementation choice that engineering may
silently reverse.

| Ref | Former question | Resolution | Decision |
|---|---|---|---|
| P9-PQ-01 | Vendor In-App surface | Vendor inbox exists; Dokan-integrated when active; independent Synergy Vendor panel when Dokan absent; Dokan optional, WooCommerce mandatory; no Dokan/My-Account dependency. | **P9-PO-23** |
| P9-PQ-02 | Principal/Vendor recipient mapping | All explicitly and validly associated Administrators are eligible; default all categories; category restrictions server-side; association does not exceed authorization; provisional. | **P9-PO-24** |
| P9-PQ-03 | Relationship-change behaviour | Preserve original recipient/Principal snapshot; no retroactive rewrite; re-authorize historical access against current permissions/context. | **P9-PO-25** |
| P9-PQ-04a | Default category seed list | Predefined categories for the system's event domains; manageable; no additional business categories without approval. | **P9-PO-26** |
| P9-PQ-04b | Default impact labels/levels | Configurable defaults Low, Medium, High, Severe; independent of Importance; future revision possible. | **P9-PO-27** |
| P9-PQ-04c | Default retention durations + archive/delete default | 30/90/180/365 days and permanent; ordinary/medium delete, important/higher archive; archived manual delete; permanent never auto-expires. | **P9-PO-28** |
| P9-PQ-04d | Per-category field allow-list | Per-category allow-list; minimal non-sensitive default; approved/vetted expansion only; secrets prohibited; field inclusion ≠ record access. | **P9-PO-29** |

**Reclassified (not Product Owner questions, by explicit Product Owner
classification):** audit protection level (`P9-PQ-05`) is an
engineering-resolvable decision (`P9-TD-11b`, resolved as ER-11b) that must
satisfy the approved protected Audit Trail (`P9-PO-17`) with documented residual
risk and no new external-compliance requirement; Email read-state UI presentation
(`P9-PQ-06`) is an engineering/UI decision (`P9-TD-04b`, resolved as ER-04b)
over the already-approved "unknown/not tracked" model. No tracking, receipts or
consent are introduced. The optional consent/opt-in proposal remains outside
approved requirements and acceptance criteria.

The existing Phase 4.7 engine limitations remain:

- content-free, recipient-less operational ledger;
- in-process/per-request only;
- durable persistence blocked;
- no delivery handler registered;
- one Attribution template/trigger pair only;
- portal notification projection is `unavailable` with `items: []`.

---

## 15. Deferred / future features

The following are explicitly deferred and must not enter MVP scope without a
new owner decision:

1. Client notifications.
2. Scheduled notifications and time-based reminders.
3. Event-specific template management.
4. Per-channel administrator-managed templates.
5. Retroactive retention-policy migration.
6. Additional delivery channels beyond In-App and Email (Telegram, WhatsApp,
   SMS, other messaging services).
7. Additional providers beyond the initially selected Email provider and
   In-App implementation.
8. General delegation/organization/tenant features not already approved by
   P-01…P-08.
9. Phase 10 integration, QA and release-candidate work.

---

## 16. Traceability and change control

- Requirement IDs in this document are mapped in
  [TRACEABILITY_MATRIX.md](TRACEABILITY_MATRIX.md).
- Approved product decisions are recorded in [DECISIONS.md](DECISIONS.md) §3.
- Classified technical proposals (Group A / Group B) are in
  [DECISIONS.md](DECISIONS.md) §4 and [ARCHITECTURE.md](ARCHITECTURE.md) §22.
- Implementation readiness is assessed in
  [IMPLEMENTATION_READINESS.md](IMPLEMENTATION_READINESS.md).

**No Product Owner acceptance of this specification is claimed.**
