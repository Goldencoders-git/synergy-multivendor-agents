# Phase 9 — Central Notification System — Implementation Readiness & Dependency Register

> **Status:** **DESIGN-READY — IMPLEMENTATION NOT AUTHORIZED.**
> Product decisions, documentation, architecture and engineering design are
> complete; implementation authorization is the Product Owner's decision and
> has **not** been granted.
> **Date:** 2026-12-03
> **Authority:** [PRODUCT_SPECIFICATION.md](PRODUCT_SPECIFICATION.md),
> [ARCHITECTURE.md](ARCHITECTURE.md), [DECISIONS.md](DECISIONS.md).
> **Implementation:** **NOT STARTED and NOT AUTHORIZED.** No source, test,
> build or configuration file was modified by this documentation mission.

---

## 1. Readiness verdict

| Question | Answer |
|---|---|
| Is the product scope documented and approved? | **Yes** — 29 approved Product Owner decisions (`P9-PO-01…29`); no open Product Owner question. |
| Are acceptance criteria defined? | **Yes** — 199 planned criteria, not executed. |
| Is the architecture fully decided? | **Yes at design level** — 4 former Group A sub-decisions are resolved by Product Owner decisions; all 17 Group B sub-decisions are resolved by engineering (`ER-01…ER-15`); 1 sub-decision is deferred operational (`TD-07b`). |
| Are all product questions resolved? | **Yes** — `P9-PQ-01…04d` are closed by `P9-PO-23…29`. |
| Can implementation start safely? | **Not yet** — design is ready, but the Product Owner has not authorized implementation and environment/test prerequisites remain. |
| Is Phase 9 owner-accepted? | **No** — owner acceptance of this document is not claimed. |

**Verdict:** **READY FOR IMPLEMENTATION AUTHORIZATION — NOT AUTHORIZED.**
Every product and engineering decision is resolved or explicitly deferred. The
only remaining blockers are Product Owner authorization, the deferred `TD-07b`
provider choice (non-blocking, `wp_mail` baseline) and environment/test
prerequisites.

---

## 2. T5 and Phase 4.7 reconciliation

### 2.1 T5 status

T5 originally asked six questions. The Product Owner Phase 9 decisions answer
them at the product level, and the former product questions are now resolved.
Implementation choices are recorded as engineering resolutions; nothing is
silently closed.

| T5 question | Product-level status | Resolution |
|---|---|---|
| T5.1 Authoritative source and contract | **Answered:** central engine must persist notifications; the old in-process ledger is insufficient. | Schema/store **P9-TD-02 → ER-02**; engine **P9-TD-01 → ER-01**. |
| T5.2 Categories and types | **Answered:** predefined categories for system event domains; examples not exhaustive. | **P9-PO-26**; default Impact levels **P9-PO-27**. |
| T5.3 Recipient ownership rule | **Answered:** Representative/Marketer/Principal/Vendor ownership; explicit Administrator associations; no cross-Principal leakage. | Human mapping **P9-PO-24**; relationship change **P9-PO-25**; Vendor surface **P9-PO-23**; storage **ER-03a**. |
| T5.4 Read/unread semantics | **Answered:** per-recipient, per-channel independence, mark individual/all, no assumed email-open tracking. | Storage **ER-04a**; Email read-state UI **ER-04b** (approved model not reopened). |
| T5.5 Privacy, retention, localization | **Answered:** one retention policy, en/fa + RTL/LTR, privacy minimization, BIZ-D021. | Durations/expiry **P9-PO-28**; field allow-list **P9-PO-29**; localization **ER-15**. No consent requirement exists. |
| T5.6 Durable persistence | **Answered:** durable persistence required. | **ER-01 / ER-02**. |

### 2.2 Phase 4.7 obligations

| Obligation | Status | Readiness consequence |
|---|---|---|
| Durable notification-ledger persistence | **STILL OPEN/BLOCKED** (P85-R4) | Cannot claim the old ledger is a durable store. Phase 9 must implement a durable store or explicitly replace the ledger (`ER-02`). |
| Recipient-aware notification records | **Not implemented** | Requires recipient/Principal model (`ER-03a`) and approved mapping (`P9-PO-24`). |
| Delivery handlers | **None registered** | Requires channel/provider contracts and queue (`ER-05`, `ER-06`, `ER-07a`). |
| Read state | **Not implemented** | Requires `ER-04a`. |
| Retention | **Not implemented** | Requires `ER-08a` and approved defaults (`P9-PO-28`). |
| Audit/analytics/admin | **Not implemented** | Requires `ER-11…ER-13`. |
| Existing 8.5 portal projection | **`unavailable`, `items: []`** | Must be replaced by an authorized durable projection. |

**No claim is made that Phase 4.7 satisfies Phase 9.**

---

## 3. Existing infrastructure: reuse, extend, replace

| Area | Existing capability | Decision | Notes |
|---|---|---|---|
| Event system | P4.3 `core.events` synchronous dispatcher, bounded depth, failure isolation | **Reuse** | Notification event contract can layer on it; exact transport is P9-TD-01. |
| Identity/access | P4.2 `core.identity` / `core.access` | **Reuse** | Server-side identity/capability decisions. |
| Principal layer | P8.2 durable Principal, associations, context selection | **Reuse** | P-01…P-08; no implicit Administrator Principal. |
| Provider adapter | P8.2 provider-neutral adapter; Dokan optional | **Reuse** | Vendor identity validation; no provider-specific core code. |
| Portal REST | `sma-commercial/v1`, existing portal controllers | **Extend** | In-App projection for Rep/Marketer; preserve accepted routes. |
| Admin REST | `sma-admin/v1`, React admin app | **Extend** | Notification administration, analytics, bulk. |
| Schema installer | Idempotent `CREATE TABLE IF NOT EXISTS` pattern | **Reuse pattern** | New notification tables/migrations. |
| Logging | `CoreLogger` scrub-safe channels | **Reuse** | Add notification/queue/audit channels; no PII. |
| Notification registry | Claim-bound templates/triggers/deliveries | **Extend** | Add event definitions, channels, providers, processors, actions. |
| Notification engine | Inbound funnel, failure cages | **Extend/wrap** | Not sufficient as-is; P9-TD-01. |
| Notification ledger | In-process, content-free, recipient-less | **Replace as source of truth** | May remain diagnostic only. |
| Delivery contract | `void` handler | **Replace/extend** | Needs structured result/status/retry. |
| Portal 8.5 screen | Unavailable/empty projection | **Replace** | Phase 9 In-App requirement. |
| Queue/worker | **None for notifications** | **Add** | P9-TD-06. |
| Email provider | **None registered** | **Add** | P9-TD-07a. |
| Audit | **None** | **Add** | P9-TD-11. |
| Analytics | **None** | **Add** | P9-TD-13. |
| Notification admin UI | **None** | **Add** | P9-PO-11. |

---

## 4. Mandatory prerequisites

### 4.1 Persistence and database

- [ ] Schema/table ownership and migration strategy implemented per `ER-02`.
- [ ] Notification, recipient, delivery, attempt, action, config, preference,
      bulk, audit, analytics and queue tables (or approved equivalents).
- [ ] Idempotency/unique constraints for event, notification, delivery and
      action keys.
- [ ] Indexes for recipient/Principal/date/category/importance/impact/channel
      and queue polling.
- [ ] Retention/expiry indexing and archive/delete process.
- [ ] No destructive migration; idempotent installer pattern.
- [ ] Rollback/repair strategy for partial schema installation.

### 4.2 Queue and worker

- [ ] Queue substrate implemented per `ER-06`.
- [ ] Durable job enqueue before intake returns.
- [ ] Worker entry point (WP-Cron, WP-CLI, Action Scheduler, or approved
      equivalent).
- [ ] Atomic job claim/lease and stale-job recovery.
- [ ] Retry/backoff configuration and terminal failure handling.
- [ ] Failed queue/dead-letter visibility.
- [ ] Batch/checkpointing for bulk.
- [ ] Duplicate prevention at job and delivery level.
- [ ] Observability: queue depth, age, failures, stuck jobs.

### 4.3 Channels and providers

- [ ] Approved In-App delivery contract and portal/admin projection.
- [ ] Email provider adapter implemented per `ER-07a`.
- [ ] Provider-neutral channel/provider interfaces.
- [ ] Provider credential storage/redaction.
- [ ] Provider error classification (retryable vs terminal).
- [ ] No email-open tracking assumption.
- [ ] Vendor In-App inbox available through the Dokan dashboard when active and
      through the independent Synergy Vendor panel when Dokan is absent
      (P9-PO-23); both surfaces share the same authorization service.

### 4.4 Ownership and authorization

- [ ] Principal/Vendor human recipient mapping implemented per `P9-PO-24`.
- [ ] Relationship-change behaviour implemented per `P9-PO-25` (preserve
      snapshot, re-authorize current access).
- [ ] Category-based Administrator access enforcement per `P9-PO-26`
      (default all categories, restriction server-side).
- [ ] Recipient resolver using authoritative Representative/Marketer/
      Principal/Administrator records.
- [ ] Explicit Administrator–Principal association checks on every protected
      operation.
- [ ] Principal context revalidation (`X-SMA-Principal` or approved
      equivalent).
- [ ] No notification-possession authorization.
- [ ] No `manage_options`/`synergyAgent`/provider-detection shortcut.
- [ ] Action handlers re-authorize in the owning module.

### 4.5 Configuration

- [ ] Importance levels + default Normal/Important/Critical.
- [ ] Categories + group availability.
- [ ] Impact classifications.
- [ ] Importance-level templates per locale.
- [ ] Retention policy definitions + importance×impact matrix + overrides.
- [ ] Channel settings and provider selection.
- [ ] Admin defaults/user preferences/mandatory policies.
- [ ] Configuration audit and safe deactivation.
- [ ] Default seed values implemented per approved decisions: predefined
      categories `P9-PO-26`, Impact Low/Medium/High/Severe `P9-PO-27`,
      retention 30/90/180/365/permanent `P9-PO-28`, per-category field
      allow-lists `P9-PO-29`.

### 4.6 Localization

- [ ] English/Persian strings for admin UI, portal UI and notifications.
- [ ] RTL/LTR layout support.
- [ ] Placeholder compatibility in both languages.
- [ ] Locale-aware date/time/number formatting.
- [ ] Locale resolution policy (user/site/fallback).
- [ ] Translation completeness checks.

### 4.7 Security and privacy

- [ ] Threat model reviewed (see [ARCHITECTURE.md](ARCHITECTURE.md) §18).
- [ ] Cross-Principal/cross-user isolation tests for list/detail/count/read/
      action/audit/analytics/export.
- [ ] CSRF/nonce on mutations.
- [ ] Output escaping by context; safe template placeholders.
- [ ] Prepared SQL; validated identifiers.
- [ ] PII minimization and BIZ-D021 enforcement.
- [ ] Secret redaction in logs/audit/errors.
- [ ] Audit tamper evidence and residual-risk statement (`ER-11b`).
- [ ] Rate limiting/abuse controls where appropriate (proposal, not approved).

### 4.8 Environment and testing

Recorded baseline from prior evidence (not re-probed in this documentation
mission):

| Item | Recorded state |
|---|---|
| PHP | 8.2.27 and 7.4.33 |
| WordPress | 7.1.5 |
| WooCommerce | 10.4.3 |
| HPOS | enabled |
| Dokan | installed but inactive |
| Representative/customer actors | 0 representative/customer accounts observed |
| Principal rows | 1 Principal observed |
| Cypress | 15.17.0 |
| E2E base URL | **not authorized / absent** — E2E self-skips |
| Queue/Action Scheduler use | **none found for notifications** |

Prerequisites:

- [ ] Queue worker runtime (CLI/cron/scheduler) available in test and staging.
- [ ] Isolated test database for integration tests.
- [ ] Email test provider/sink (no real external sends without approval).
- [ ] Cypress component harness for notification screens.
- [ ] E2E environment if E2E is to be executed; otherwise record NOT EXECUTED.
- [ ] Live probe authorization for any read-only verification.
- [ ] No installation of browsers/dependencies/infrastructure without explicit
      approval.

---

## 5. Blockers

### 5.1 Technical decision status

All technical decisions are resolved except the one deferred operational item.

| ID | Decision | Class | Status |
|---|---|---|---|
| P9-TD-01 | Engine extension/replacement | B | **Resolved — ER-01** |
| P9-TD-02 | Durable schema/store | B | **Resolved — ER-02** |
| P9-TD-03a | Recipient/Principal ownership storage & isolation | B | **Resolved — ER-03a** |
| P9-TD-03b | Principal/Vendor human recipient mapping | A | **Resolved — P9-PO-24** |
| P9-TD-03c | Relationship-change behaviour | A | **Resolved — P9-PO-25** |
| P9-TD-04a | Read-state storage | B | **Resolved — ER-04a** |
| P9-TD-04b | Email read-state UI presentation | B (engineering/UI) | **Resolved — ER-04b** |
| P9-TD-05 | Delivery-state storage | B | **Resolved — ER-05** |
| P9-TD-06 | Queue/worker/recovery | B | **Resolved — ER-06** |
| P9-TD-07a | Email provider adapter contract | B | **Resolved — ER-07a** |
| P9-TD-07b | Email provider selection | D (deferred operational) | **Deferred — non-blocking** (`wp_mail` baseline; no provider selected) |
| P9-TD-08a | Retention snapshot/expiry mechanics | B | **Resolved — ER-08a** |
| P9-TD-08b | Default retention durations + archive/delete | A | **Resolved — P9-PO-28** |
| P9-TD-09a | Template/placeholder safety mechanism | B | **Resolved — ER-09a** |
| P9-TD-09b | Per-category field allow-list content | A | **Resolved — P9-PO-29** |
| P9-TD-10 | Action authorization/idempotency | B | **Resolved — ER-10** |
| P9-TD-11a | Audit tamper-evidence mechanism | B | **Resolved — ER-11a** |
| P9-TD-11b | Audit protection level | B | **Resolved — ER-11b** (residual risk documented) |
| P9-TD-12 | Bulk performance | B | **Resolved — ER-12** |
| P9-TD-13 | Analytics performance | B | **Resolved — ER-13** |
| P9-TD-14 | Provider extension contracts | B | **Resolved — ER-14** |
| P9-TD-15 | Multilingual/RTL implementation | B | **Resolved — ER-15** |

Group A items are resolved by approved Product Owner decisions. Group B items
are resolved by engineering within the approved requirements and recorded as
`ER-01…ER-15` in [ARCHITECTURE.md](ARCHITECTURE.md) §22.2. The single D item is
deferred operational and does not block the provider-neutral baseline.

### 5.2 Product decision status (all resolved)

All seven former product questions are closed by approved decisions; none is a
blocker.

| ID | Former question | Resolution | Status |
|---|---|---|---|
| P9-PQ-01 | Vendor In-App surface | **P9-PO-23** | **RESOLVED** |
| P9-PQ-02 | Principal/Vendor human recipient mapping | **P9-PO-24** | **RESOLVED** |
| P9-PQ-03 | Relationship-change behaviour | **P9-PO-25** | **RESOLVED** |
| P9-PQ-04a | Default category seed list | **P9-PO-26** | **RESOLVED** |
| P9-PQ-04b | Default impact labels/levels | **P9-PO-27** | **RESOLVED** |
| P9-PQ-04c | Default retention durations + archive/delete | **P9-PO-28** | **RESOLVED** |
| P9-PQ-04d | Per-category field allow-list | **P9-PO-29** | **RESOLVED** |

**Reclassified (not Product Owner blockers):** `P9-PQ-05` audit protection level
is engineering-resolved (`ER-11b`); `P9-PQ-06` Email read-state UI is an
engineering/UI decision (`ER-04b`); `P9-TD-07b` provider selection is a deferred
operational decision. No open Product Owner question remains.

### 5.3 Environment-dependent blockers

| Blocker | Effect |
|---|---|
| No authorized `SMA_E2E_BASE_URL` | Cypress E2E remains NOT EXECUTED. |
| Dokan inactive | Dokan-present acceptance remains NOT EXECUTED; the independent Synergy Vendor panel path (Dokan absent) remains testable. |
| No representative/customer actors in live data | Live positive participant reads remain NOT EXECUTED unless data is authorized/created. |
| Missing live P7 durable journal schema | Financial live reads may fail closed; unrelated to notification docs but carried forward. |
| No approved email test provider/sink | Real email delivery cannot be verified; `wp_mail` baseline only. |

---

## 6. Proposed implementation sequence (NOT AUTHORIZED)

This sequence is a planning aid only. It does not authorize implementation.

1. **Decision gate (met):** `P9-PO-23…29` resolve the former product questions
   and Group A sub-decisions; `ER-01…ER-15` record the Group B engineering
   resolutions. Provider selection remains deferred on the `wp_mail` baseline.
   The Product Owner must still authorize implementation.
2. **Schema/contracts:** durable tables, interfaces, migrations, idempotency
   constraints.
3. **Event intake + recipient resolution:** module contract, Principal
   resolution, authorization, persistence.
4. **Configuration:** importance, categories, impact, templates, retention,
   channels, preferences.
5. **In-App channel + read state:** portal/admin projection, mark-read,
   counts.
6. **Email channel + queue/retry:** provider adapter, attempts, backoff,
   terminal failure, recovery.
7. **Admin panel:** list/search/filter/detail/retry/config/audit.
8. **Interactive actions:** definitions, authorization, idempotency, audit.
9. **Bulk:** campaign, preview, batch fan-out, results.
10. **System/security events:** event definitions, safe content, recipient
    selection.
11. **Audit + analytics:** append-only evidence, rollups, exports.
12. **Localization:** en/fa, RTL/LTR, date/number formatting.
13. **Hardening:** isolation, failure/recovery, performance, regression.
14. **Evidence:** unit/static/integration/component/E2E/live, with NOT
    EXECUTED items explicit.

---

## 7. Test strategy and evidence requirements

### 7.1 Required layers

| Layer | Use |
|---|---|
| PHP unit | Pure classification, retention resolution, recipient rules, read-state math, idempotency keys, template placeholder validation. |
| Static/architecture | No module-owned generation; no direct provider calls in core; no scheduled reminder path; no forbidden cross-Principal queries; no secrets. |
| PHPUnit integration | REST routes, DB persistence, Principal context, admin authorization, audit, retention expiry, queue adapter. |
| Queue/worker integration | Retry/backoff, duplicate prevention, recovery, batch checkpointing. |
| Cypress component | Admin screens, portal notifications, filters, read state, RTL/LTR, error/empty/loading states. |
| Cypress E2E | End-to-end recipient flows when `SMA_E2E_BASE_URL` exists; otherwise NOT EXECUTED. |
| Live probe | Read-only route/auth checks; no data mutation without authorization. |
| Manual/security review | Threat model, audit integrity, provider secrets, PII, Vendor surface. |

### 7.2 Evidence rules

- Report runtime (PHP version), test type, suite, counts, exit code and
  limitations.
- Never report a skipped/blocked test as PASS.
- Never claim live/Dokan/E2E evidence that was not executed.
- Include denied-case and state-integrity assertions for every authorization
  path.
- Include failure/recovery evidence for queue/retry.
- Record the exact commands and environment.

### 7.3 Regression obligations

- Existing Phase 8 portal routes/contracts must remain green.
- Financial read-only behaviour must remain unchanged.
- Core kernel service pin/hook pins must be updated intentionally, never
  weakened.
- Principal isolation tests must cover the new notification surfaces.
- No Client notification route or UI may appear.

---

## 8. Risks

| Risk | Likelihood | Impact | Mitigation |
|---|---|---|---|
| Schema choice becomes hard to migrate | Medium | High | Approve P9-TD-02; use idempotent migrations and versioning. |
| Queue substrate unavailable/unreliable | Medium | High | Provider-neutral queue; DB fallback; recovery tests. |
| Principal/Vendor recipient ambiguity causes leakage | Medium | Critical | Apply approved mapping (`P9-PO-24`) and relationship rule (`P9-PO-25`); isolation tests. |
| Email provider limitations | High | Medium | Provider-neutral adapter; no open-tracking assumption; error classification. |
| Audit tampering residual risk | Medium | High | Hash chain + restricted privileges + explicit residual-risk statement. |
| Retention misconfiguration deletes data | Low | High | One-policy snapshot; fail closed; dry-run/archive; audit. |
| Bulk campaign partial failure | Medium | Medium | Checkpointing; idempotency; per-batch results. |
| Analytics cross-Principal leak | Low | Critical | Principal-scoped queries; denied-case tests; export audit. |
| Localization incomplete | Medium | Medium | en/fa keys from day one; RTL/LTR tests; no English-only screens. |
| Scope creep into Client/scheduled/templates | Medium | High | Enforce §4 out-of-scope; reject unapproved features. |
| Old engine treated as compliant | Medium | High | Explicit readiness statement; no false claims. |

---

## 9. Exit criteria to become implementation-ready

Implementation may start only when:

1. Group B sub-decisions have recorded engineering resolutions — **met**:
   `ER-01…ER-15`.
2. Group A sub-decisions have Product Owner decisions — **met**:
   `P9-PO-24`, `P9-PO-25`, `P9-PO-28`, `P9-PO-29`.
3. The former product questions `P9-PQ-01…04d` are answered — **met**:
   `P9-PO-23…29`. `P9-TD-07b` remains deferred on the `wp_mail` baseline.
4. Schema, queue and audit-integrity approaches are resolved — **met at design
   level** (`ER-02`, `ER-06`, `ER-11a/ER-11b`); the email provider remains on the
   `wp_mail` baseline.
5. Security/Principal-isolation test plan is accepted — **required from
   engineering** (design documented in §7).
6. Environment/test prerequisites are available or explicitly deferred with
   NOT EXECUTED status — **open** (see §4.8 and §5.3).
7. **The Product Owner authorizes the implementation mission — NOT GRANTED.**
8. No unresolved decision is silently converted into an implementation
   assumption — **met** for product/engineering decisions.

Criteria 1–4 and 8 are satisfied. Criteria 5–6 are engineering/environment tasks.
Criterion 7 is the remaining governance blocker.

---

## 10. Explicit non-authorization

This document:

- does **not** authorize implementation;
- does **not** authorize installing dependencies, browsers, queue services or
  providers;
- does **not** start Phase 10;
- does **not** claim Product Owner acceptance;
- does **not** close T5 or the Phase 4.7 durable-ledger obligation;
- does **not** change any accepted Phase 8 contract or financial rule.

**Readiness verdict: DESIGN-READY — IMPLEMENTATION NOT AUTHORIZED.** Product
scope is approved; documentation, architecture and engineering design are ready;
implementation awaits the Product Owner's authorization (plus the deferred
`TD-07b` provider choice and environment/test prerequisites).
