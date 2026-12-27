# Phase 9 — Central Notification System — Architecture Specification

> **Status:** Architecture documented for review. **Implementation is NOT
> STARTED and is NOT AUTHORIZED.** Sections marked **APPROVED** restate Product
> Owner decisions. Sections marked **PROPOSED** are engineering designs resolved
> within the approved requirements; they are not new product decisions.
> **Date:** 2026-12-03
> **Authority:** Product Owner Phase 9 documentation mission §3.1–§3.22, the
> 2026-12-03 final decisions `P9-PO-23…29`, and §6 (technical analysis
> requirements).
> **Companions:** [PRODUCT_SPECIFICATION.md](PRODUCT_SPECIFICATION.md),
> [ACCEPTANCE_CRITERIA.md](ACCEPTANCE_CRITERIA.md),
> [DECISIONS.md](DECISIONS.md),
> [IMPLEMENTATION_READINESS.md](IMPLEMENTATION_READINESS.md),
> [TRACEABILITY_MATRIX.md](TRACEABILITY_MATRIX.md).

---

## 1. Status, authority and reading guide

| Label | Meaning |
|---|---|
| **APPROVED** | Product behaviour explicitly approved by the Product Owner in the Phase 9 mission. |
| **EXISTING** | Verified current repository behaviour; not necessarily compliant with this specification. |
| **PROPOSED** | Engineering design resolved within the approved requirements. It adds no product behaviour and may not widen scope; product questions are closed by approved `P9-PO` decisions. |
| **BLOCKED** | Cannot proceed without a decision, environment or prerequisite. |

The existing Phase 4.7 notification engine is **EXISTING infrastructure** and
is **not** a Phase 9 implementation. It does not persist recipient-aware
notifications, does not deliver content through any handler, and does not
provide read state, retention, retries, audit, analytics or administration.

---

## 2. Architectural principles

1. **One engine, many events.** Business modules publish events; they never
   create notification rows or deliver messages themselves. (APPROVED)
2. **Server-side truth.** Identity, Principal context, recipient ownership
   and action authorization are resolved server-side. (APPROVED)
3. **Principal isolation by construction.** Every notification, recipient,
   delivery, read state, action, audit record and analytics aggregate carries
   an explicit Principal reference where Principal-scoped. (APPROVED)
4. **Asynchronous by default.** Event intake records durable intent quickly;
   rendering, fan-out and channel delivery run in workers. (APPROVED)
5. **Channel-agnostic core.** Channels and providers are adapters behind
   contracts; the core does not import provider-specific code. (APPROVED)
6. **One retention policy.** The engine resolves one definitive policy and
   snapshots it on the notification. (APPROVED)
7. **Generation is not delivery.** Persistence, per-channel delivery, retry
   and terminal failure are separate states. (APPROVED)
8. **Audit is separate from retention.** Notification expiry never silently
   deletes audit evidence. (APPROVED)
9. **Extension without core rewrites.** Ordinary channels, providers, event
   definitions and processors register through controlled contracts.
   (APPROVED)
10. **Backward compatibility.** Accepted Phase 8 portal contracts and
    financial read-only behaviour are preserved. (APPROVED)

---

## 3. Existing baseline (EXISTING, not compliant)

### 3.1 Phase 4.7 inventory

| Component | Current contract | Phase 9 consequence |
|---|---|---|
| `NotificationEngine` | Claim-bound registry + inbound event funnel; lazy subscription; failure cages. | Reusable intake/registry concept; insufficient as the durable engine. |
| `NotificationTemplate` | id + renderer callable + description. | Content renderer exists, but no locale/config/placeholder policy. |
| `NotificationTrigger` | event name → template id. | Exact event matching; no category/importance/impact/retention/recipient model. |
| `NotificationDelivery` | id + `void` handler callable. | No structured delivery result, attempts, retries or status. |
| `NotificationEnvelope` | title/body/payload/owner/event identity. | Useful content carrier; no recipient, Principal, channel or policy. |
| `NotificationRecord` | Content-free, recipient-less operational record. | Cannot be projected as a user notification. |
| `NotificationRecordLedger` | In-process, per-request, append-only. | **Not durable**; cannot be the source of truth. |
| `NotificationRegistry` | Claim-scoped templates/triggers/deliveries. | Reusable ownership pattern; needs event/channel/provider extensions. |
| `NotificationResult` / `NotificationDenied` | Structured status/error surface. | Reusable vocabulary pattern; needs delivery/queue/retention states. |
| Plugin registration | One Attribution template + trigger pair; no delivery handler. | No production notification delivery path exists. |
| Portal surface (8.5) | `GET /portal/notifications` returns `unavailable`, `items: []`. | Must be replaced by an authorized durable projection in Phase 9. |

### 3.2 Verified limitations that must not be hidden

- No notification tables exist in the repository or live database.
- The ledger is content-free and recipient-less.
- Durable persistence is blocked by the Phase 4.7 owner decision.
- No delivery handler is registered.
- No queue, worker or retry mechanism exists for notifications.
- No read state, retention, audit trail or analytics exists.

**Do not claim the old infrastructure satisfies this specification.**

---

## 4. Target logical architecture (PROPOSED)

```
 Business / security / operational event
                 │
                 ▼
      ┌──────────────────────┐
      │  Event Intake API    │  validate event definition, origin, idempotency
      └──────────┬───────────┘
                 ▼
      ┌──────────────────────┐
      │ Notification Service │  classify, resolve recipients, assign policy
      │  (central engine)    │  persist notification + recipients + audit intent
      └──────┬───────┬───────┘
             │       │
             │       └──────────────► Audit Trail (append-only)
             │
             ▼
      ┌──────────────────────┐
      │   Durable Store      │  notifications, recipients, deliveries, config
      └──────────┬───────────┘
                 ▼
      ┌──────────────────────┐
      │  Queue / Dispatcher  │  one job per notification/channel (and bulk batch)
      └──────┬───────┬───────┘
             │       │
             ▼       ▼
      ┌─────────┐ ┌─────────┐
      │ In-App  │ │  Email  │   channel adapters
      │ Channel │ │ Channel │
      └────┬────┘ └────┬────┘
           │           │
           ▼           ▼
      Portal/Admin   Email provider
      read state     delivery state
           │           │
           └─────┬─────┘
                 ▼
      ┌──────────────────────┐
      │ Delivery / Retry /   │  attempts, errors, backoff, terminal failure
      │ Failure Handling     │
      └──────────┬───────────┘
                 ▼
      ┌──────────────────────┐
      │ Analytics / Audit    │  scoped queries, rollups, exports
      └──────────────────────┘
```

### 4.1 Logical components

| Component | Responsibility | Status |
|---|---|---|
| Event Intake API | Accept module events, validate definition/version/context, enforce idempotency. | PROPOSED |
| Notification Service | Orchestrate classification, recipient resolution, policy assignment, persistence and audit. | PROPOSED |
| Configuration Service | Categories, importance, impact, templates, retention matrix, channels, preferences. | PROPOSED |
| Recipient Resolver | Resolve authoritative recipients and Principal context. | PROPOSED |
| Authorization Adapter | Validate actor, Principal association and resource authorization. | PROPOSED |
| Template Renderer | Locale-aware rendering, placeholder validation/escaping, preview. | PROPOSED |
| Retention Resolver | Resolve exactly one policy and snapshot it. | PROPOSED |
| Durable Store | Notification, recipient, delivery, read, action, config, audit, analytics tables. | PROPOSED |
| Queue / Worker | Asynchronous processing, batch, retry, recovery, dead-letter. | PROPOSED |
| Channel Registry | Register/validate In-App, Email and future channels. | PROPOSED |
| Provider Registry | Register/validate providers per channel. | PROPOSED |
| In-App Channel | Portal/admin notification projection and read state. | PROPOSED |
| Email Channel | Provider-neutral email delivery; no assumed open tracking. | PROPOSED |
| Action Service | Authorized action execution and idempotency. | PROPOSED |
| Bulk Campaign Service | Target snapshot, preview, batch fan-out, results. | PROPOSED |
| Audit Service | Append-only lifecycle evidence with tamper evidence. | PROPOSED |
| Analytics Service | Scoped metrics, filters, exports, rollups. | PROPOSED |
| Admin API/UI | `wp-admin` notification management. | PROPOSED |
| Extension Registry | Claim-bound contracts for channels/providers/events/processors. | PROPOSED |

---

## 5. Event intake and module integration API (PROPOSED)

### 5.1 Contract shape

A module publishes an immutable notification event through a documented
interface. Illustrative shape:

```php
interface NotificationEventPublisherInterface
{
    /**
     * @param NotificationEvent $event
     * @return NotificationEventReceipt
     */
    public function publish(NotificationEvent $event);
}
```

An illustrative `NotificationEvent` carries:

| Field | Purpose |
|---|---|
| `eventId` | Stable event identity for idempotency. |
| `eventName` + `version` | Registered event definition key. |
| `occurredAt` | Event time. |
| `actor` | Acting identity, if any. |
| `principalRef` | Explicit Principal reference; never inferred from current admin. |
| `resourceRefs` | Order/payment/agreement/security resource references, if relevant. |
| `payload` | Validated, allow-listed event context for placeholders. |
| `idempotencyKey` | Producer-supplied stable key; engine also derives a canonical key. |
| `sourceModule` | Claim-bound module identity. |

### 5.2 Rules

1. Event names and versions must be registered by the owning module under its
   claim. (PROPOSED)
2. Payload keys must be declared and validated; unknown keys are rejected or
   ignored fail-closed. (PROPOSED)
3. Modules may declare default category/importance/impact policy keys, but the
   engine remains responsible for final classification. (PROPOSED)
4. Modules may not supply an arbitrary recipient list that bypasses
   authoritative resolution. (PROPOSED)
5. Intake must persist a durable notification intent or enqueue a durable job
   before returning; it must not call email/HTTP providers synchronously.
   (PROPOSED)
6. Duplicate `eventId`/idempotency key must not create duplicate
   notifications. (APPROVED via duplicate-prevention requirement; mechanism
   PROPOSED)

### 5.3 Compatibility with Phase 4.3 events

The existing `core.events` dispatcher can remain the publication transport.
The Phase 9 contract should be a typed notification event definition layered
on top, not an unstructured array convention. The engine may subscribe to
specific event names through the existing dispatcher or through a dedicated
publisher; the choice is **P9-TD-01**.

---

## 6. Recipient resolution and Principal-aware ownership (PROPOSED)

### 6.1 Ownership, recipient and authorized viewer are distinct

Three independent concepts must be modelled and checked separately. They are
**not** interchangeable.

| Concept | Question it answers | Where it lives | Not to be confused with |
|---|---|---|---|
| **Principal ownership** | Which Principal is the business owner of the notification context (the entity/event/record the notification is about)? | The notification's explicit Principal reference (`sma_notifications.principal_id`). | A user account, a recipient, or the current viewer. |
| **Notification recipient** | Which user/account is designated to receive the notification through a channel? | One row per recipient assignment (`sma_notification_recipients`: `principal_id`, `user_id`, delivery basis). | The owning Principal, or any user who may later view it. |
| **Authorized viewer** | Which authenticated actor is permitted to read this notification and its permitted content right now? | Evaluated at request time from the authenticated actor + selected Principal context + explicit association; the actor is recorded on the read/action audit event. | A recipient assignment, or notification possession. |

Relationship rules (all restate approved requirements; nothing new is granted):

1. **Ownership does not imply delivery.** The owning Principal is recorded on
   the notification; it does not automatically create a recipient for any user.
   Recipients are resolved explicitly and persisted; a notification with no
   resolved recipient is not delivered. (P9-OWN-03, P9-OWN-08, P9-LC-03)
2. **Delivery does not imply viewing authorization.** Receiving or being
   delivered a notification does not grant access to the owning Principal, the
   related entity, or any protected resource. The viewer is re-authorized on
   every read. (P9-ACT-05, P9-SEC-05, P9-NFR-01)
3. **Possession is never authorization.** A viewer must independently satisfy
   recipient/association checks; holding a notification id is insufficient.
   (P9-ACT-05, P9-SEC-01)
4. **Recipient is not viewer.** A recipient assignment is a delivery decision
   made at generation time; the viewer check is an authorization decision made
   at request time. They are separate records and separate checks.
5. **Multi-Principal users.** A user associated with several Principals acts
   under exactly one selected Principal context per request (P-05). The viewer
   check is scoped to that selected Principal; a notification owned by another
   Principal is not visible merely because the user has some association with
   it. No implicit cross-Principal access is created. (P9-OWN-05, P9-OWN-07,
   P9-SEC-04)
6. **Audit separation.** Ownership (`principal_id`), recipient resolution
   (recipient assignment + basis), and viewing/action (`actor_id`, timestamp,
   result) are recorded as distinct audit facts. (P9-AUDT-02, P9-AUDT-05)

The resolution pipeline in §6.2 produces recipients; the authorization checks
in §6.4 and §12 produce the viewer decision. Neither substitutes for the other.

### 6.2 Resolution pipeline

```
event principalRef
      │
      ▼
validate Principal exists / is active / is authorized for the event
      │
      ▼
resolve audience class (Representative | Marketer | Principal | Vendor | Administrator)
      │
      ▼
resolve authoritative relationship records
      │
      ▼
authorize recipient against event resource + Principal
      │
      ▼
deduplicate recipient assignments
      │
      ▼
persist recipient rows with reason + authorization basis
```

### 6.3 Audience-specific rules

| Audience | Authoritative source | Proposed recipient key |
|---|---|---|
| Representative | Representative profile/agreement scoped to Principal | `(user_id, principal_id)` |
| Marketer | Marketer profile + supervising Representative + Principal membership | `(user_id, principal_id)` |
| Principal | Principal entity + explicit Administrator associations | `(principal_id, admin_user_id)` for admin recipients |
| Vendor | Provider-validated Vendor Principal | Synergy in-app notification inbox; Dokan dashboard integration when Dokan is active, otherwise an independent Synergy Vendor panel; Dokan optional, WooCommerce mandatory (`P9-PO-23`) | `(principal_id, vendor_contact_or_user)`; Vendor inbox available |
| Administrator | Explicit Principal association/grant | `(principal_id, admin_user_id)` |

### 6.4 Principal rules

1. The Principal reference is explicit. It is never inferred from
   `get_current_user_id()`, `manage_options`, `synergyAgent` or provider
   presence. (APPROVED)
2. An Administrator receives Principal notifications only with an explicit,
   non-revoked association for the relevant Principal and operation.
   (APPROVED)
3. One Administrator may have multiple Principal associations; each is
   independent. (APPROVED)
4. Multiple Administrators may share one Principal. (APPROVED)
5. The selected Principal context (`X-SMA-Principal`) is revalidated on every
   protected request. (APPROVED; reuse P-05)
6. Cross-Principal aggregation is never implicit. (APPROVED)
7. A notification recipient row is always Principal-scoped when the
   notification is Principal-scoped. (PROPOSED)

### 6.5 Async recipient resolution

For asynchronous workers there is no current WordPress user. The proposed
model resolves and persists recipient assignments during intake, then the
worker processes those persisted assignments. Action execution always
re-authorizes the current actor; it never trusts the persisted assignment as
authorization. (PROPOSED)

### 6.6 Product decisions resolved (2026-12-03)

The former product gaps are resolved by approved decisions:

- **P9-PQ-01 → P9-PO-23:** Vendor In-App inbox with optional Dokan dashboard
  integration and an independent Synergy Vendor panel when Dokan is absent.
- **P9-PQ-02 → P9-PO-24:** all explicitly and validly associated Administrators
  are eligible recipients, with default access to all categories and optional
  server-side category restrictions.
- **P9-PQ-03 → P9-PO-25:** historical recipient/Principal snapshots are
  preserved; access is re-authorized against current permissions and context.

These are authoritative product decisions, not architecture proposals. The
engineering resolutions that implement them are in §22.2.

---

## 7. Notification data model (PROPOSED, illustrative)

The physical schema is **not approved**. The following table families are a
recommended logical model for review.

| Table family | Purpose | Key isolation fields |
|---|---|---|
| `sma_notifications` | Notification identity, origin, classification snapshot, content, lifecycle state. | `principal_id`, `category_id`, `importance_id`, `impact_id`, `retention_policy_id` |
| `sma_notification_recipients` | One row per recipient assignment (delivery target), independent of ownership; read state. | `notification_id`, `principal_id`, `user_id`, `read_at`, `resolution_basis` |
| `sma_notification_deliveries` | One row per recipient/channel delivery. | `notification_id`, `recipient_id`, `channel`, `status`, `attempt_count` |
| `sma_notification_delivery_attempts` | Attempt history, errors, provider references. | `delivery_id`, `attempt_no`, `error_code` |
| `sma_notification_actions` | Action definitions attached to a notification. | `notification_id`, `action_key`, `handler_key` |
| `sma_notification_action_executions` | Authorized action execution evidence. | `notification_id`, `actor_id`, `principal_id`, `idempotency_key` |
| `sma_notification_categories` | Configurable categories and group availability. | — |
| `sma_notification_category_access` | Per-Administrator category access (default all, then restrict); enforced server-side. | `principal_id`, `admin_user_id`, `category_id`, `allowed` |
| `sma_notification_category_fields` | Per-category approved field/placeholder allow-list; minimal by default, vetted expansions only. | `category_id`, `field_key`, `approved` |
| `sma_notification_importance_levels` | Configurable importance levels, order, presentation, channel policy. | — |
| `sma_notification_impact_levels` | Configurable impact classifications. | — |
| `sma_notification_templates` | Importance-level templates per locale. | `importance_id`, `locale` |
| `sma_notification_retention_policies` | Duration/permanent policy definitions. | — |
| `sma_notification_retention_matrix` | Default importance × impact → policy mapping. | `importance_id`, `impact_id` |
| `sma_notification_preferences` | Administrator defaults and user preferences. | `scope`, `principal_id`, `user_id`, `category_id`, `channel` |
| `sma_notification_bulk_campaigns` | Bulk sender, target snapshot, preview, results. | `principal_id`, `sender_id` |
| `sma_notification_audit` | Append-only lifecycle evidence, including owner, recipient-resolution and viewer/action facts. | `notification_id`, `principal_id`, `actor_id`, `event_type` |
| `sma_notification_analytics_daily` | Rollup metrics for dashboard performance. | `principal_id`, `date`, dimensions |
| `sma_notification_queue` | Durable queue fallback if no external queue adapter is approved. | `job_type`, `notification_id`, `available_at` |

### 7.1 Design rules

- Use the existing idempotent schema-installer pattern
  (`CREATE TABLE IF NOT EXISTS`, no destructive migration). (PROPOSED)
- Add indexes for recipient/Principal/date/category/importance/impact/channel
  queries and queue polling. (PROPOSED)
- Store classification and retention snapshots on the notification; do not
  resolve them dynamically at read time. (PROPOSED)
- Store sanitized error codes/messages, never provider secrets or raw
  credentials. (PROPOSED)
- Use UTC timestamps in storage; render localized dates at the edge.
  (PROPOSED)
- Do not store unnecessary PII; respect BIZ-D021. (APPROVED privacy rule)
- Keep the three concepts distinct in storage: `sma_notifications.principal_id`
  is **ownership**; `sma_notification_recipients` rows are **delivery
  targets**; `actor_id` on read/action audit events is the **authorized
  viewer**. A recipient row is never treated as proof of viewing authorization.
  (PROPOSED; restates §6.1)
- Persist the recipient and Principal/relationship snapshot at generation
  (`P9-PO-25`); do not recompute historical recipients from current
  relationships. Current access is authorized separately at request time.
- Category access and per-category field allow-lists are authorization/content
  controls enforced server-side, never display filters. A permitted field never
  implies access to the underlying record (`P9-PO-26`, `P9-PO-29`).

---

## 8. Importance, impact and retention resolution (PROPOSED)

### 8.1 Importance

- Importance levels are configuration rows with stable keys, labels (en/fa),
  rank/order, visual presentation and channel behaviour. (APPROVED
  configurability)
- Defaults Normal/Important/Critical are seed data, not a hard-coded enum.
  (APPROVED)
- Deactivating a level must not make historical notifications unreadable; the
  notification stores the level snapshot. (PROPOSED)

### 8.2 Impact

- Impact is a separate configurable classification. (APPROVED)
- Importance and impact are assigned independently. (APPROVED)
- A notification may be Normal importance but High impact. (APPROVED)
- Default Impact levels are **Low, Medium, High, Severe**, seeded as
  configuration rows and manageable within authorized scope. (APPROVED
  `P9-PO-27`; the four levels are sufficient for now and may be revised.)
- Importance and Impact are never merged into a single dimension. (APPROVED)

### 8.3 Retention resolution algorithm

```
importance snapshot + impact snapshot
              │
              ▼
   retention matrix lookup
              │
              ▼
   administrator override (if configured)
              │
              ▼
   exactly one policy: duration or permanent
              │
              ▼
   snapshot policy id + duration/permanent + computed expires_at
              │
              ▼
   persist on notification
```

Rules:

1. Resolve before or during notification creation. (APPROVED)
2. Record exactly one policy. (APPROVED)
3. Never attach competing policies. (APPROVED)
4. Changing defaults affects future notifications only. (APPROVED)
5. Expiry makes the notification eligible for the configured archive/delete
   process. (APPROVED)
6. Audit retention is separate. (APPROVED)
7. If no policy can be resolved, creation fails closed with a diagnostic rather
   than inventing a policy. (PROPOSED; see `P9-TD-08a` / ER-08a)
8. Retroactive policy migration is a future option only. (APPROVED deferral)

**Approved initial defaults (`P9-PO-28`):**

| Resolved classification | Default retention | Expiry action |
|---|---:|---|
| Ordinary / low-impact | 30 days | automatic delete |
| Medium | 90 days | automatic delete |
| Important or high-impact | 180 days | move to archive |
| Critical or very-high-impact | 365 days | move to archive |
| Selected notifications | Permanent | never auto-expire/delete/archive |

Archived notifications remain available for authorized manual deletion.
Permanent-retention notifications may be deleted only manually by an authorized
Administrator within the applicable Principal scope. Authorized administrators
may change durations within their authorized Principal/context; changes affect
future notifications only.

**Precedence resolution (engineering detail under `P9-PO-28`):** the four default
Impact levels and the three default Importance levels can overlap (for example
Normal importance with Severe impact). The engine resolves them deterministically
by taking the **higher retention rank** of the two dimensions, then mapping that
rank to exactly one classification:

| Rank | Importance contribution | Impact contribution | Resolved band |
|---:|---|---|---|
| 0 | Normal | Low | Ordinary (30 days, delete) |
| 1 | — | Medium | Medium (90 days, delete) |
| 2 | Important | High | Important (180 days, archive) |
| 3 | Critical | Severe | Critical (365 days, archive) |

- An explicit "selected permanent" designation overrides the table and yields
  the permanent policy.
- The resolved band, policy id, duration/permanent flag and computed
  `expires_at` are snapshotted on the notification; the same snapshot reproduces
  the decision (`AC-RET-13`).
- The action follows the resolved band, so a notification resolved to
  Important/Critical is archived, never silently deleted.
- This is an engineering resolution of an approved product rule; it introduces
  no new product behaviour. If the Product Owner later prefers a different
  precedence, the table is revised for future notifications only.

---

## 9. Template and placeholder processing (PROPOSED)

### 9.1 Rendering pipeline

```
event definition + payload allow-list
              │
              ▼
validate placeholders (declared keys only)
              │
              ▼
select importance-level template for locale (en/fa)
              │
              ▼
render title/body with escaped substitutions
              │
              ▼
validate output length/shape
              │
              ▼
persist rendered content snapshot
              │
              ├── In-App projection
              └── Email rendering derived from the same content
```

### 9.2 Rules

- One default message template per importance level; no event-specific
  template management in MVP. (APPROVED)
- No separate administrator-managed template per channel in MVP. (APPROVED)
- Placeholders are declared, validated and escaped; unknown placeholders fail
  closed. (APPROVED safety requirement)
- Each category has its own allow-list of fields/placeholders permitted in
  notification content. (APPROVED `P9-PO-29`)
- Each category's allow-list starts with the minimum necessary non-sensitive
  fields and may be expanded only with system-approved, security-vetted fields.
  (APPROVED `P9-PO-29`)
- Passwords, tokens, credentials and other prohibited secrets are never
  permitted, even if a generated event payload happens to contain them.
  (APPROVED `P9-PO-29`, `P9-SEC-12`)
- Inclusion of a field in notification content does not grant access to the
  underlying record; viewing details and executing actions require separate
  current authorization. (APPROVED `P9-PO-29`, `P9-SEC-05`)
- Persian and English content is supported; RTL/LTR rendering is required.
  (APPROVED)
- Preview is provided where appropriate. (APPROVED)
- Email HTML/text may be derived from the same content; this is not a
  separately managed per-channel template. (PROPOSED interpretation)
- Template changes affect future notifications; existing notifications keep
  their rendered content snapshot. (PROPOSED)

### 9.3 Localization

- Locale resolution order: explicit recipient preference (if approved),
  user locale, site locale, English fallback. (PROPOSED)
- Dates/times/numbers use locale-aware formatting at render/display time.
  (PROPOSED)
- RTL is a layout concern; content direction is preserved per locale.
  (PROPOSED)

---

## 10. Persistence, queue, retry and recovery (PROPOSED)

### 10.1 Durable persistence

The notification record, recipient assignments, classification snapshot,
retention snapshot, delivery rows and audit intent must be durable before the
intake request returns. The existing in-process ledger is not sufficient.

### 10.2 Queue options

| Option | Description | Pros | Cons | Status |
|---|---|---|---|---|
| A. DB-backed queue + WP-Cron/CLI worker | Custom queue table; worker drains jobs. | No new infrastructure; uses WordPress DB; easy local testing. | WP-Cron reliability; concurrency/locking must be built; polling load. | Viable |
| B. Action Scheduler | Use WooCommerce's bundled scheduler as queue/retry substrate. | Mature retries/batching; already available with WooCommerce; admin visibility. | Coupling to WC/Action Scheduler version; data retention/config; not currently used by this plugin. | Recommended if available |
| C. External queue (Redis/SQS/etc.) | Dedicated queue service. | High scale; independent workers. | New infrastructure/service; not approved; operational cost. | Future only |

**Recommendation (P9-TD-06):** define a `NotificationQueueInterface`; provide
an Action Scheduler adapter as the default when available, plus a DB-backed
fallback for environments where it is not. Do not hard-code the core to either.
External queues remain a future adapter.

### 10.3 Job model

- Intake job: classify, resolve recipients, persist notification/recipients,
  enqueue delivery jobs.
- Delivery job: one per notification/recipient/channel.
- Retry job: scheduled with backoff; bounded attempts.
- Bulk job: batch fan-out with checkpointing.
- Retention job: archive/delete eligible notifications.
- Audit verification/rollup job: hash-chain check and analytics rollup.

### 10.4 Idempotency and duplicate prevention

Proposed keys:

- Event: `eventId` + source module + event version.
- Notification: canonical event key + principal + classification.
- Delivery: `notification_id` + `recipient_id` + `channel` + attempt scope.
- Action: `notification_id` + `action_key` + actor + idempotency token.

A unique constraint or atomic claim must prevent duplicate work. A retried job
must not create a second notification or a second successful delivery.

### 10.5 Retry and terminal failure

- Per-channel attempt count and next-attempt time.
- Configurable retry count and intervals. (APPROVED)
- Automatic retry for retryable errors. (APPROVED)
- Manual retry by authorized Administrators. (APPROVED)
- Terminal failure after configured attempts or non-retryable error.
  (PROPOSED)
- One channel's failure does not stop siblings. (APPROVED)
- Generation success is distinct from delivery success. (APPROVED)

### 10.6 Recovery

On worker restart:

1. Reclaim expired leases/claims.
2. Resume pending jobs idempotently.
3. Do not re-send already-successful deliveries.
4. Record recovery in audit.
5. Surface stuck/terminal jobs in the admin panel.

---

## 11. Read-state and channel-state model (PROPOSED)

### 11.1 Two distinct concepts

| Concept | Scope | Meaning |
|---|---|---|
| Notification read state | Recipient (and Principal context) | The recipient has opened/acknowledged the notification in an In-App surface. |
| Channel delivery/read state | Recipient + channel | Whether that channel delivered, failed, retried, or (where reliable) was read. |

### 11.2 Rules

- `notification_recipients.read_at` is per recipient. (APPROVED)
- `notification_deliveries` has independent status per channel. (APPROVED)
- In-App read sets the recipient's In-App read state. (PROPOSED)
- Email delivery success does **not** imply Email read. (APPROVED)
- Email read remains `unknown` unless the selected provider supplies a
  reliable receipt. (APPROVED no-assumption rule)
- Reading In-App must not mark Email as read. (APPROVED)
- Mark-all applies only to the authenticated recipient's applicable unread
  notifications in the selected Principal context. (PROPOSED)
- Unread counts are computed per recipient and Principal context. (PROPOSED)

### 11.3 Email read-state presentation (approved model fixed; ER-04b)

The approved model (P9-PO-06; P9-RD-04…RD-06; product specification §11.6) is
not reopened: Email delivery success is not read; Email read state remains
`unknown`/not tracked unless the selected provider supplies a reliable receipt.
The UI presentation of that already-decided state is an **engineering/UI
decision** (`P9-TD-04b`, resolved as **ER-04b**): the admin/participant surfaces
show "Unknown (Email delivery confirmed, not read)" or an equivalent localised
label, never a checkmark or "read" claim. No email-open tracking, pixel
tracking, read receipts or external tracking provider is introduced. Where no
reliable receipt exists the state is displayed as unknown, and In-App read state
is never conflated with Email state.

---

## 12. Interactive actions (PROPOSED)

### 12.1 Model

An action definition contains:

- stable action key;
- localized label;
- destination type (navigate vs server operation);
- target resource reference;
- required capability/relationship;
- handler key registered by the owning module;
- idempotency policy.

### 12.2 Execution flow

```
recipient clicks action
      │
      ▼
authenticate + nonce/CSRF
      │
      ▼
resolve selected Principal + revalidate association
      │
      ▼
load notification/action (recipient must be authorized)
      │
      ▼
call owning module's authorization + operation
      │
      ▼
record result/timestamp/actor in audit
      │
      ▼
return localized result
```

Rules:

- Possession of a notification is never authorization. (APPROVED)
- Every operation re-checks server-side authorization. (APPROVED)
- The engine never bypasses module authorization. (APPROVED)
- Repeated execution is idempotent where applicable. (APPROVED)
- Action results and timestamps are traceable. (APPROVED)

---

## 13. Bulk and broadcast processing (PROPOSED)

- A bulk campaign is a first-class record: sender, target snapshot, category,
  importance, impact, channels, preview, created/executed timestamps, results.
  (APPROVED fields)
- Targeting uses the same authoritative recipient resolution as event-driven
  notifications. (APPROVED same engine)
- Preview renders the actual template with representative context without
  sending. (APPROVED)
- Fan-out is batched; each batch is idempotent and checkpointed. (APPROVED
  batch requirement)
- Delivery uses the same per-channel retry/failure handling. (APPROVED)
- No independent bulk notification subsystem. (APPROVED)
- Authorization: only authorized Administrators; Principal scope enforced;
  no cross-Principal target expansion. (APPROVED isolation)

---

## 14. Audit trail (PROPOSED)

### 14.1 Recorded events

- event received/validated/rejected;
- notification generated/classified;
- recipient resolved/authorized/denied;
- notification persisted;
- retention policy resolved/snapshotted;
- channel delivery attempted/succeeded/failed/retried/terminal;
- read event;
- action executed/denied/duplicate;
- administrative configuration changes;
- retention archive/delete;
- audit verification result.

### 14.2 Integrity options

| Option | Description | Assessment |
|---|---|---|
| A. Append-only table + application controls | No update/delete API; restricted capability; database grants. | Necessary baseline; not tamper-proof against DB administrators. |
| B. Hash chain | Each record includes previous hash + record hash. | Detects modification/deletion; requires verification job. Recommended. |
| C. HMAC/signature with external secret | Stronger tamper evidence. | Key management/operational complexity; possible future hardening. |

**Recommendation (P9-TD-11):** append-only audit table with hash chain and
periodic verification, restricted application writes, no delete/update API,
and explicit residual-risk documentation. Do **not** claim absolute
immutability.

### 14.3 Access

- Authorized Administrators only.
- Principal isolation applies to audit views.
- Audit retention is separate from notification retention.
- Export must be scoped and audited.

---

## 15. Analytics (PROPOSED)

### 15.1 Metrics

Total generated; counts over time; category distribution; importance
distribution; delivery success/failure; per-channel performance; read/unread;
action interaction; provider/channel errors. (APPROVED)

### 15.2 Implementation options

| Option | Description | Assessment |
|---|---|---|
| A. Query live tables | Direct aggregate queries. | Simple; may not scale. |
| B. Daily rollup tables | Pre-aggregated by Principal/date/dimension. | Recommended; bounded dashboard cost. |
| C. Hybrid | Rollups + live drill-down. | Recommended for detail views. |

**Recommendation (P9-TD-13):** rollup tables plus indexed live queries for
detail, with Principal-scoped filters and export limits. No cross-Principal
aggregation without explicit authorization.

### 15.3 Export

- CSV (or equivalent) export where appropriate.
- Enforce same filters/authorization as dashboard.
- Audit the export action and actor.
- Never export secrets or unauthorized PII.

---

## 16. Extension and provider architecture (PROPOSED)

### 16.1 Contracts

Illustrative contracts:

```php
interface NotificationChannelInterface
{
    public function key();
    public function isAvailable(array $context = []);
    public function deliver(NotificationDeliveryRequest $request);
}

interface NotificationProviderInterface
{
    public function key();
    public function channel();
    public function isAvailable();
    public function send(NotificationDeliveryRequest $request);
}

interface NotificationEventDefinitionInterface
{
    public function name();
    public function version();
    public function payloadSchema();
    public function defaultClassification();
    public function recipientResolverKey();
}

interface NotificationProcessorInterface
{
    public function key();
    public function process(NotificationContext $context);
}

interface NotificationActionHandlerInterface
{
    public function key();
    public function authorize(NotificationActionRequest $request);
    public function execute(NotificationActionRequest $request);
}
```

### 16.2 Registration rules

- Claim-bound by module id, reusing the established registry pattern.
  (PROPOSED)
- `core.` namespace reserved to Core. (PROPOSED)
- Accepted definitions immutable; no silent replacement. (PROPOSED)
- Version compatibility declared and validated. (PROPOSED)
- Validation failures are typed and fail closed. (PROPOSED)
- No extension receives unrestricted engine internals. (APPROVED)
- Ordinary extensions require no core code change. (APPROVED)

### 16.3 Provider replacement

A provider adapter is selected by configuration. The core calls the channel
contract; it does not import provider classes. Replacing an Email provider must
not require changing notification generation, recipient resolution or
retention logic. (APPROVED channel-agnostic requirement)

---

## 17. Administration and participant surfaces (PROPOSED)

### 17.1 Administrative API/UI

- Namespace: `sma-admin/v1` (existing administration namespace).
- React admin app within `wp-admin`.
- Capability gate plus explicit Principal association.
- Screens: notifications list/search/filters, detail/delivery/audit,
  configuration (importance, categories, templates, impact, retention,
  channels, preferences), bulk composer/preview, analytics/export.
- No Vendor/Administrator portal in Synergy My Account. (APPROVED P8-D7)

### 17.2 Participant In-App surface

- Representative/Marketer: existing Synergy My Account portal, reusing the
  accepted identity/Principal pipeline. (APPROVED audience)
- Principal: authorized Administrator recipient view in `wp-admin`; this is not
  a Vendor portal. (PROPOSED)
- Vendor: approved Synergy in-app notification inbox (`P9-PO-23`). When Dokan is
  installed and active the inbox is integrated into the Dokan vendor dashboard;
  when Dokan is absent Synergy provides an independent Vendor panel and inbox.
  WooCommerce is the only mandatory dependency and Dokan is optional. Vendor
  access must not depend on Dokan or on WooCommerce My Account alone. (APPROVED
  `P9-PO-23`; integration shape below.)
- Client: excluded. (APPROVED)

**Vendor surface integration note:** a small `VendorSurfaceResolver` selects
the host surface at runtime — Dokan dashboard integration when the provider is
detected and active, otherwise the Synergy Vendor panel. Both surfaces call the
same Principal-scoped authorization service, so the Dokan dependency is a
presentation/integration concern only and never a security boundary. Dokan
absence degrades to the independent panel; it never disables Vendor
notifications. This is an implementation note under `P9-PO-23`, not a new
product decision or a separate ER.

### 17.3 Existing 8.5 route

The existing `GET /portal/notifications` currently returns `unavailable` with
`items: []`. Phase 9 must replace its projection with an authorized durable
read model while preserving the accepted route/authorization conventions.
(PROPOSED implementation path; product requirement is In-App support.)

---

## 18. Security and threat model (PROPOSED)

| Threat | Impact | Mitigation |
|---|---|---|
| Forged `X-SMA-Principal` | Cross-Principal data exposure | Revalidate context against explicit association on every request. |
| IDOR on notification id | Read another user's notification | Recipient/Principal scoping in query, not post-fetch check. |
| Notification possession as authorization | Unauthorized action | Re-authorize actor/resource in owning module. |
| CSRF on mark-read/action | Unauthorized mutation | Nonce + capability + server-side authorization. |
| Stored XSS in templates/content | Admin/participant compromise | Escape by context; sanitize placeholders; restrict HTML. |
| SQL injection | Data breach | Prepared statements; validated identifiers. |
| Email header injection | Spam/abuse | Validate addresses/subjects; provider adapter sanitization. |
| Queue replay/duplicate | Duplicate delivery/actions | Idempotency keys + unique constraints + atomic claims. |
| Audit tampering | Loss of evidence | Append-only API, hash chain, restricted DB privileges, verification. |
| Analytics cross-Principal leak | Business data exposure | Principal-scoped queries and exports; deny aggregate without scope. |
| Provider secret leakage | Credential compromise | Secrets outside notification content/audit; redact logs. |
| Admin overreach | Unauthorized Principal management | Explicit association; no implicit `manage_options` Principal access. |
| Vendor surface ambiguity | Unauthorized portal exposure | Vendor inbox is authorized (`P9-PO-23`); both Dokan-integrated and independent Synergy Vendor surfaces call the same Principal-scoped authorization service. |

---

## 19. Approved requirements vs technical decisions

### 19.1 Approved architecture requirements

The following are approved and must be preserved by any implementation:

- central engine and module integration contract;
- event-driven generation only;
- In-App + Email channels, channel-agnostic core;
- Principal-aware ownership and server-side authorization;
- per-recipient/per-channel read-state distinction;
- configurable importance/categories/impact;
- exactly one retention policy;
- full admin panel;
- per-channel delivery/retry/duplicate prevention;
- admin/user preference layers with admin precedence;
- interactive actions with server-side authorization;
- bulk through the same engine;
- system/security notifications through the same engine;
- protected audit trail distinct from notification retention;
- analytics dashboard;
- en/fa + RTL/LTR;
- asynchronous queue-based processing;
- documented module API;
- controlled extension architecture.

### 19.2 Technical decisions and classification

See §22 and [DECISIONS.md](DECISIONS.md) §4. Each technical decision is
classified as Group A (resolved by an approved Product Owner decision), Group B
(resolved by engineering), or D (deferred operational); see §22.1. The former
Group A sub-decisions are resolved by `P9-PO-24`, `-25`, `-28` and `-29`; the
Group B sub-decisions are recorded as `ER-01…ER-15` in §22.2. The following
remain engineering choices rather than approved product behaviour: schema,
table names, queue substrate, email provider selection (deferred), audit hash
algorithm, rollup design, exact retry defaults and internal seed values. The
approved product defaults for impact, categories and retention are fixed by
`P9-PO-26…28`.

---

## 20. Reuse, extension or replacement of Phase 4.7 (PROPOSED)

**Recommendation: extend, do not discard blindly; replace the ledger as the
source of truth.**

| Existing element | Recommendation | Reason |
|---|---|---|
| `NotificationEngine` | Keep as compatibility facade/intake coordinator; add durable orchestration services. | Preserves existing registration/event contract while adding durable behavior. |
| `NotificationRegistry` | Extend with event definitions, channels, providers, processors, action handlers. | Reuses proven claim-bound ownership. |
| `NotificationTemplate` | Reuse renderer concept; add locale/config/placeholder validation. | Avoids duplicate template subsystem. |
| `NotificationTrigger` | Reuse exact event matching; map to event definitions. | Backward compatibility. |
| `NotificationDelivery` | Do not use `void` handler as the Phase 9 delivery contract; add structured channel contract and compatibility adapter. | Per-channel status/retry requires structured results. |
| `NotificationRecordLedger` | Do not use as source of truth; retain only as diagnostic if useful. | In-process/per-request and content-free. |
| `NotificationEnvelope` | Reuse content carrier where compatible; extend with recipient/Principal/channel context or replace with a richer DTO. | Existing envelope lacks required fields. |
| `NotificationResult` | Extend vocabulary for delivery/queue/retention states. | Existing vocabulary is notification-pass-only. |
| Portal 8.5 projection | Replace `unavailable` with authorized durable projection. | Phase 9 requires In-App notifications. |

This recommendation is **P9-TD-01**, resolved as **ER-01** (engineering). It does not authorize
implementation.

---

## 21. Non-goals and constraints

- No Client notification support.
- No scheduled/time-based reminders.
- No event-specific template management.
- No per-channel administrator-managed templates.
- No retroactive retention migration.
- No assumption of email-open tracking.
- No claim of absolute audit immutability.
- No external queue/provider installation in this documentation mission.
- No Phase 10 work.
- No change to accepted Phase 8 contracts or financial read-only behaviour.
- No silent closure of T5 or Phase 4.7 durable-ledger obligations.

---

## 22. Technical decisions (classified and resolved)

Each item states the issue, why it matters, viable options, a recommendation,
risks/trade-offs and status. Group A items are resolved by approved Product
Owner decisions; Group B items are resolved by engineering; the deferred item
stays operational. Detailed item histories remain in §22.3 for traceability.

### 22.1 Classification of technical decisions

Each technical decision is classified as **Group A** (resolved by an approved
Product Owner decision), **Group B** (resolved by engineering within approved
requirements), or **D** (deferred operational). Mixed items are split into
independently classified sub-decisions while preserving the original TD
identifier and traceability. Full rationale, alternatives and verification
methods are in [DECISIONS.md](DECISIONS.md) §4 and
[RECONCILIATION_REPORT.md](RECONCILIATION_REPORT.md) §7. The engineering
resolutions themselves are in §22.2.

| TD | Title | Classification | Resolution |
|---|---|---|---|
| P9-TD-01 | Extend vs replace Phase 4.7 engine | Group B | **Resolved — ER-01** |
| P9-TD-02 | Durable persistence | Group B | **Resolved — ER-02** |
| P9-TD-03 | Recipient/Principal ownership | Split: B + A + A | TD-03a storage/isolation (**ER-03a**); TD-03b human mapping → **P9-PO-24**; TD-03c relationship change → **P9-PO-25** |
| P9-TD-04 | Read-state storage | Split: B + B | TD-04a storage (**ER-04a**); TD-04b Email read UI (**ER-04b**) |
| P9-TD-05 | Delivery-state storage | Group B | **Resolved — ER-05** |
| P9-TD-06 | Queue/recovery | Group B | **Resolved — ER-06** |
| P9-TD-07 | Email provider | Split: B + D | TD-07a adapter contract (**ER-07a**); TD-07b provider selection (**deferred operational**) |
| P9-TD-08 | Retention snapshot/expiry | Split: B + A | TD-08a mechanics (**ER-08a**); TD-08b defaults + archive/delete → **P9-PO-28**; precedence detail documented in §8.3 |
| P9-TD-09 | Template/placeholders | Split: B + A | TD-09a rendering safety (**ER-09a**); TD-09b field allow-list → **P9-PO-29** |
| P9-TD-10 | Action authorization | Group B | **Resolved — ER-10** |
| P9-TD-11 | Audit integrity | Split: B + B | TD-11a mechanism (**ER-11a**); TD-11b protection level (**ER-11b**) |
| P9-TD-12 | Bulk performance | Group B | **Resolved — ER-12** |
| P9-TD-13 | Analytics performance | Group B | **Resolved — ER-13** |
| P9-TD-14 | Provider extension contracts | Group B | **Resolved — ER-14** |
| P9-TD-15 | Multilingual/RTL | Group B | **Resolved — ER-15** |

### 22.2 Engineering resolutions (ER-01…ER-15)

These are the engineering resolutions of the 17 Group B sub-decisions. They
operate strictly within the approved product requirements, add no product
behaviour, and use the provider-neutral/extensible contracts already approved.
The four Group A sub-decisions are resolved by `P9-PO-24`, `-25`, `-28` and
`-29`; `TD-07b` remains deferred.

| ER | TD | Chosen engineering approach | Key implications / verification |
|---|---|---|---|
| ER-01 | TD-01 | Keep the claim-bound registry and event-intake concepts; add durable orchestration; adapt old delivery handlers through a compatibility facade; the in-process ledger stops being the source of truth. | Compatibility: Phase 4.3/4.7 callers keep their contract. Verify no duplicate registration surface; module API tests. |
| ER-02 | TD-02 | Dedicated notification domain tables (notification, recipients, deliveries, audit-intent) with a bridge to the engine; audit table separate. | Migration: new tables only, no destructive change; HPOS-compatible keys; privacy scoping. Schema/static tests. |
| ER-03a | TD-03a | Persisted recipient assignments keyed by `(user_id, principal_id)`; explicit `principal_id` on every Principal-scoped notification and recipient row. | Isolation is enforced in query scope, not post-fetch checks; every isolation query includes `principal_id`. Integration tests for cross-Principal denial. |
| ER-04a | TD-04a | `notification_recipients.read_at` per recipient; In-App read only; channel read state only where reliable. | Email never inherits In-App read. Independent-recipient read tests; idempotent mark-read. |
| ER-04b | TD-04b | UI shows Email state as "Unknown / not read" (or localised equivalent) after delivery; never a read claim without a reliable receipt. | No tracking/pixels/receipts introduced. UI/component checks; copy review. |
| ER-05 | TD-05 | One delivery row per recipient/channel plus attempt history; provider state is reference only, not source of truth. | Write amplification bounded by retention; error strings redacted. Queue/worker tests for terminal states. |
| ER-06 | TD-06 | Provider-neutral queue contract; Action Scheduler adapter when available; DB + WP-Cron/CLI fallback; external queue future-only. | Recovery after interruption; no duplicate work; no hard Action Scheduler dependency. Queue tests. |
| ER-07a | TD-07a | `EmailProviderInterface` with a `wp_mail` baseline adapter; provider replaceable by configuration; no open-tracking assumption. | No commercial provider selected/integrated; credentials handled outside content/logs. Adapter contract tests. |
| ER-08a | TD-08a | Snapshot policy id + duration/permanent + `expires_at` at creation; fail closed with a diagnostic if unresolvable; expiry worker applies archive/delete; audit retention separate. | Deterministic expiry; no competing policies; reproducible from snapshot. Retention/worker tests. |
| ER-09a | TD-09a | Strict declared placeholder allow-list; context-aware escaping; output length/shape validation; preview; no arbitrary PHP/eval; unknown placeholders fail closed. | XSS/email-injection resistance; per-category allow-list wiring for `P9-PO-29`. Unit/static/security tests. |
| ER-10 | TD-10 | Module-owned action handler + mandatory server-side authorization callback; engine records actor/result; idempotency token per execution. | Possession never authorizes; replay-safe; partial failure recorded. Action authorization tests. |
| ER-11a | TD-11a | Append-only audit table + hash chain + periodic verification job + restricted privileges; no claim of absolute immutability. | Tamper-evidence is application-level; residual DB-admin risk documented. Verification-job tests. |
| ER-11b | TD-11b | Select the application-level tamper-evidence level that satisfies the approved protected Audit Trail (`P9-PO-17`) without a new external-compliance requirement. | Residual risk: a privileged DB administrator could still alter storage and the chain if they also control verification. Documented, not treated as absolute. |
| ER-12 | TD-12 | Campaign record + chunked idempotent batches + checkpointing + per-batch audit. | Partial-campaign failure resumable; duplicate sends prevented. Bulk worker tests. |
| ER-13 | TD-13 | Daily rollup tables + indexed live detail queries; Principal-scoped filters; export limits. | Rollup lag/backfill handled; unauthorized cross-Principal aggregates impossible. Analytics scope tests. |
| ER-14 | TD-14 | Explicit channel/provider interfaces + claim-bound registry + version validation; no unrestricted access to internals. | Adding a channel/provider needs no core rewrite; ordinary extensions confined to public contracts. Contract/compatibility tests. |
| ER-15 | TD-15 | Per-locale importance-level template rows + shared placeholder schema + locale-aware formatting; RTL/LTR component coverage. | Translation copy is content work, not a scope decision; placeholder order stable. Localization/RTL tests. |

### 22.3 Detailed decision histories

### P9-TD-01 — Extend vs replace the Phase 4.7 engine

- **Issue:** The existing engine is a registry/funnel with a content-free,
  recipient-less, in-process ledger and a `void` delivery contract.
- **Why it matters:** It cannot persist recipient notifications, track channel
  results or support retries. A naive extension could create two competing
  notification systems.
- **Options:** (a) extend the existing engine and replace the ledger; (b)
  build a new durable engine and adapt the old registry; (c) wrap the old
  engine as a compatibility facade only.
- **Recommendation:** (a)/(c) hybrid — keep the claim-bound registry and
  event intake concepts, add durable orchestration and structured channel
  contracts, and retain old handlers through an adapter.
- **Risks:** Contract churn; backward-compatibility breakage; duplicated
  registration surfaces.
- **Status:** **RESOLVED — ER-01** (engineering; no PO decision required; must
  preserve approved requirements).

### P9-TD-02 — Durable notification and delivery-attempt persistence

- **Issue:** No notification tables exist; the ledger is in-process.
- **Why it matters:** Persistence is required for read state, retries, audit,
  analytics and recovery.
- **Options:** (a) dedicated notification tables; (b) extend the Phase 4.7
  ledger into a durable recipient-aware store; (c) external provider store.
- **Recommendation:** (a) dedicated domain tables with a compatibility bridge
  to the engine; keep audit separate. This avoids coupling Core infrastructure
  to participant content.
- **Risks:** Schema/migration ownership; HPOS-style portability; privacy
  surface; data lifecycle.
- **Status:** **RESOLVED — ER-02** (dedicated durable tables; no PO decision
  required).

### P9-TD-03 — Recipient and Principal ownership modelling

- **Issue:** Principal is not a WordPress user; Vendor has an approved in-app
  inbox (`P9-PO-23`); Administrator associations are explicit.
- **Why it matters:** The ownership key determines every isolation query and
  whether cross-Principal leakage is possible.
- **Options:** (a) `(user_id, principal_id)` recipient rows; (b)
  Principal-only ownership with view-time user mapping; (c) hybrid.
- **Recommendation:** (a) persisted recipient assignments, with Principal
  reference on every Principal-scoped notification; Principal/Vendor human
  mapping follows approved `P9-PO-24`; historical behaviour follows approved
  `P9-PO-25`.
- **Risks:** Historical ownership must not be rewritten while current access is
  re-authorized (`P9-PO-25`); Vendor surface is resolved by `P9-PO-23`.
- **Status:** **RESOLVED.** TD-03a (storage/isolation model) = **ER-03a**;
  TD-03b (Principal/Vendor human recipient mapping) = **P9-PO-24** (approved
  2026-12-03); TD-03c (behaviour on relationship change) = **P9-PO-25**
  (approved 2026-12-03). Original TD-03 traceability preserved.

### P9-TD-04 — Per-recipient read-state storage

- **Issue:** Read state must be per recipient and independent across channels.
- **Why it matters:** Incorrect modelling can leak read state or make
  mark-all unsafe.
- **Options:** (a) `recipient.read_at` + `delivery.read_at`; (b) separate
  read-event table; (c) per-(recipient, Principal) read table.
- **Recommendation:** (a) with recipient rows already Principal-scoped;
  channel read state only where reliable.
- **Risks:** Email open tracking unreliable; mark-all scope must be precise.
- **Status:** **RESOLVED.** TD-04a (read-state storage) = **ER-04a**; TD-04b
  (Email read-state UI presentation) = **ER-04b** (engineering/UI), limited to
  presenting the already-approved "unknown/not tracked" model. The approved
  model is unchanged.

### P9-TD-05 — Per-channel delivery-state storage

- **Issue:** Delivery status, attempts, errors and terminal state must be
  independently tracked.
- **Why it matters:** Retry, analytics and admin inspection depend on it.
- **Options:** (a) one delivery row per recipient/channel + attempt history;
  (b) event-sourced delivery log; (c) provider-side state only.
- **Recommendation:** (a) with attempt history; provider state is a reference,
  not the source of truth.
- **Risks:** Write amplification; retention of attempt history; PII in errors.
- **Status:** **RESOLVED — ER-05** (storage/attempt-history design; no PO
  decision required).

### P9-TD-06 — Queue processing and recovery

- **Issue:** No notification queue/worker exists; async processing is
  required.
- **Why it matters:** Synchronous delivery would block business operations and
  cannot recover after interruption.
- **Options:** DB queue + WP-Cron/CLI; Action Scheduler; external queue.
- **Recommendation:** provider-neutral queue contract; Action Scheduler
  adapter when available; DB fallback; external queue future-only.
- **Risks:** WP-Cron reliability; Action Scheduler coupling; concurrency and
  duplicate work; operational visibility.
- **Status:** **RESOLVED — ER-06** (queue substrate and recovery; no PO
  decision required).

### P9-TD-07 — Email provider contract

- **Issue:** Email is approved, but no provider is approved; `wp_mail` may be
  insufficient for deliverability/observability.
- **Why it matters:** Provider choice affects retries, error codes, secrets,
  read receipts and cost.
- **Options:** `wp_mail` adapter; SMTP plugin integration; transactional email
  API provider.
- **Recommendation:** provider-neutral `EmailProviderInterface`; ship a
  `wp_mail` adapter as baseline, allow configuration of an approved provider
  later; do not assume open tracking.
- **Risks:** Deliverability, rate limits, credential management, vendor lock-in.
- **Status:** **RESOLVED.** TD-07a (provider-neutral adapter contract,
  `wp_mail` baseline) = **ER-07a**; TD-07b (selection of an approved
  transactional provider, if any) = **DEFERRED OPERATIONAL** (no provider
  selected or integrated; no open-tracking assumption).

### P9-TD-08 — Retention policy snapshotting and expiry

- **Issue:** Exactly one policy must be recorded; defaults can change; expiry
  must be unambiguous.
- **Why it matters:** Competing or dynamic policies would violate the approved
  model and complicate audit.
- **Options:** snapshot policy id + duration + expires_at; dynamic lookup;
  hybrid.
- **Recommendation:** snapshot at creation; fail closed if no policy can be
  resolved; expiry worker archives/deletes; audit retention separate.
- **Risks:** No-policy configuration deadlock; archive storage; legal hold
  interactions (not approved).
- **Status:** **RESOLVED.** TD-08a (snapshot/expiry mechanics, fail-closed) =
  **ER-08a**; TD-08b (default retention durations and archive-versus-delete
  default) = **P9-PO-28** (approved 2026-12-03). The deterministic
  importance/impact precedence is documented in §8.3.

### P9-TD-09 — Dynamic template rendering and safe placeholders

- **Issue:** Importance-level templates need dynamic event data, en/fa,
  escaping and preview.
- **Why it matters:** Unsafe rendering enables XSS/email injection; unknown
  placeholders break content.
- **Options:** strict allow-list replacement; templating engine with sandbox;
  pre-rendered module content.
- **Recommendation:** strict declared placeholder allow-list, context-aware
  escaping, output length/shape validation, preview, no arbitrary PHP/eval.
- **Risks:** Limited formatting; module schema drift; RTL edge cases.
- **Status:** **RESOLVED.** TD-09a (rendering safety, escaping, allow-list
  mechanism) = **ER-09a**; TD-09b (per-category field allow-list product
  content) = **P9-PO-29** (approved 2026-12-03).

### P9-TD-10 — Interactive-action authorization and idempotency

- **Issue:** Actions may mutate business state; possession must not authorize.
- **Why it matters:** A leaked notification could otherwise trigger an
  unauthorized operation.
- **Options:** engine-owned handlers; module-owned handlers with mandatory
  authorization callback; signed action tokens.
- **Recommendation:** module-owned handler + mandatory server-side
  authorization callback; engine records actor/result; idempotency token per
  execution.
- **Risks:** Module contract drift; replay; partial failure.
- **Status:** **RESOLVED — ER-10** (authorization/idempotency mechanism; must
  enforce the approved server-side authorization rule).

### P9-TD-11 — Audit Trail integrity

- **Issue:** Audit must be protected against unauthorized modification and
  deletion; absolute immutability is not assumed.
- **Why it matters:** Audit is evidence; silent tampering destroys trust.
- **Options:** append-only + controls; hash chain; HMAC/signature; external
  append-only store.
- **Recommendation:** append-only table + hash chain + verification job +
  restricted privileges; document residual DB-admin risk.
- **Risks:** Hash-chain repair complexity; key management if HMAC; storage
  growth.
- **Status:** **RESOLVED.** TD-11a (tamper-evidence mechanism) = **ER-11a**;
  TD-11b (protection level beyond application controls) = **ER-11b**. Engineering
  selected an application-level mechanism satisfying the already-approved
  protected Audit Trail and documented residual risk; no external
  compliance-assurance requirement or claim of absolute immutability is
  introduced.

### P9-TD-12 — Bulk notification performance

- **Issue:** Large audiences require batch fan-out, preview and result
  tracking.
- **Why it matters:** A single request cannot safely render/deliver thousands
  of notifications.
- **Options:** chunked jobs; queue-per-recipient; streaming export-style
  processing.
- **Recommendation:** campaign record + chunked idempotent batches +
  checkpointing + per-batch audit.
- **Risks:** Partial campaign failure; duplicate sends; long-running jobs.
- **Status:** **RESOLVED — ER-12** (batching/checkpointing; no PO decision
  required).

### P9-TD-13 — Analytics query performance

- **Issue:** Dashboard metrics over large notification/delivery tables can be
  slow.
- **Why it matters:** Admin usability and database load.
- **Options:** live aggregate queries; daily rollups; hybrid.
- **Recommendation:** daily rollup tables + indexed live detail queries;
  Principal-scoped filters; export limits.
- **Risks:** Rollup lag; backfill; dimension cardinality.
- **Status:** **RESOLVED — ER-13** (rollup/query strategy; no PO decision
  required).

### P9-TD-14 — Provider extension contracts

- **Issue:** Channels/providers must be replaceable without core rewrites.
- **Why it matters:** Future Telegram/WhatsApp/SMS and provider changes are
  approved extensibility goals.
- **Options:** interface + registry; WordPress hooks; class discovery.
- **Recommendation:** explicit interfaces + claim-bound registry + versioned
  compatibility + validation; no unrestricted internals.
- **Risks:** Interface churn; third-party misuse; version skew.
- **Status:** **RESOLVED — ER-14** (interface/registry design; no PO decision
  required).

### P9-TD-15 — Multilingual content and RTL/LTR

- **Issue:** Templates, placeholders, dates/numbers and layouts must work in
  en/fa and both directions.
- **Why it matters:** Localization is a first-release requirement, not a later
  enhancement.
- **Options:** per-locale template rows; gettext-style keys; mixed approach.
- **Recommendation:** per-locale importance-level template rows with shared
  placeholder schema; locale-aware formatting; RTL/LTR component tests.
- **Risks:** Translation completeness; placeholder order; mixed-direction
  content.
- **Status:** **RESOLVED — ER-15** (implementation; translation copy is content
  work, not a PO scope decision).

---

## 23. Architecture exit criteria

The architecture is **ready for implementation authorization only when**:

1. All Group A sub-decisions are resolved by approved Product Owner decisions —
   **met**: `P9-PO-24`, `P9-PO-25`, `P9-PO-28`, `P9-PO-29`.
2. All Group B sub-decisions have recorded engineering resolutions — **met**:
   `ER-01…ER-15` in §22.2.
3. The former product questions `P9-PQ-01…04d` have owner answers — **met**:
   `P9-PO-23…29`.
4. The schema/migration, queue and audit-integrity approaches are resolved and
   the deferred email provider selection remains on the `wp_mail` baseline —
   **met at design level**; `TD-07b` stays deferred and non-blocking.
5. Test strategy and environment prerequisites are accepted — **required from
   engineering/environment**; this is not a Product Owner decision.
6. No unresolved item silently changes product behaviour — **met**; the only
   deferred item (`TD-07b`) is operational and does not change behaviour.

**Status:** documentation, architecture and engineering design are complete.
Phase 9 is **design-ready but NOT AUTHORIZED for implementation**; authorization
is the Product Owner's decision and environment/test prerequisites must be
satisfied. See [IMPLEMENTATION_READINESS.md](IMPLEMENTATION_READINESS.md) §10.
