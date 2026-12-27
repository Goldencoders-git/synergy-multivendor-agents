# Phase 8.5 — T5 notification source — factual record and open owner question

**Status:** Phase 8.5 implemented the display boundary only. **T5 remains
owner-unresolved and is NOT decided here.**
**Date:** 2026-12-01
**Authority:** P8-D6 + the Product Owner authorization to execute Phase 8.5.
**Scope reference:** [p8-scope-proposal.md](p8-scope-proposal.md) §4.6, §8.5
and §7-T5.

---

## 1. Question as recorded

> **T5** — What "existing notifications" exist per-user today (engine has
> one Attribution registration; no delivery handlers)?
> Why it matters: 8.5's content may be minimal; display-only scope honored.

The Product Owner's Phase 8.5 authorization adds the exact constraint: do
not invent notification categories, ownership rules, statuses, read
semantics or business behaviour. If a genuinely new owner decision is
required, isolate the question and its impact; do not silently decide it.

## 2. Verified notification source inventory (2026-12-01)

### 2.1 Repository

| Probe | Result |
|---|---|
| Notification tables (`%notif%`) | **None** |
| Notification custom post types | **None** |
| Notification user meta keys (`%notif%`) | **None** |
| Notification post meta keys (`%notif%`) | **None** |
| Phase 4.7 engine | Present: `SMA\Core\Notifications\NotificationEngine` (kernel service `core.notifications`) |
| Templates / triggers registered by the repository | **One Attribution template/trigger pair** (`src/Plugin.php`, Attribution module registration) |
| Delivery handlers registered by the repository | **None** |
| Per-user notification store | **None** |

### 2.2 Live database (WordPress 7.1.5 / WooCommerce 10.4.3 / PHP 8.2.27)

A read-only `wp eval-file` probe was executed against the live WAMP site.

| Probe | Result |
|---|---|
| Tables matching `%notif%` | **None** |
| Tables matching `%sma%` | Only `wp_sma_principals`, `wp_sma_principal_admins`, `wp_sma_principal_audit`, `wp_sma_principal_legacy_alias`, `wp_sma_principal_legacy_map` (Phase 8.2 Principal storage — no notification store) |
| Post types matching `%notif%` | **None** |
| User-meta keys matching `%notif%` | **None** |
| Post-meta keys matching `%notif%` | **None** |
| Options matching `%notif%` | Only WordPress/WooCommerce administrator-notice options (`comments_notify`, `moderation_notify`, `woocommerce_notify_*`, `wc_remote_inbox_notifications_*`, `wp_notes_notify`, `auto_core_update_notified`). These are **site-administrator** settings/inbox records, not participant notifications, and are never exposed by the portal. |
| Dokan state | Installed but **inactive** (no Dokan class loaded); not relevant to the source question |

### 2.3 The Phase 4.7 engine contract (the only notification capability)

The engine is real but its documented contract is deliberately **not** a
per-user notification store:

- **Templates + triggers + delivery handlers are configuration.** They
  describe *how* an event would be rendered/delivered; they are not user
  records.
- **The record ledger is content-free and recipient-less by construction.**
  `NotificationRecord` exposes only sequence, event name, trigger id,
  template id, owner, deliverability and handler tallies. It has no title,
  body, payload, recipient, user or read field, and no setters.
- **The ledger is in-process and per-request.** Durable persistence is
  explicitly **BLOCKED** pending owner architectural authorization
  (Phase 4.7 §2.8). Creating a schema now would be a speculative decision.
- **The delivery path carries content only inside a per-attempt envelope**
  handed to a registered handler. No handler is registered in the
  repository, so no content is ever delivered anywhere.

Therefore **no existing record can be truthfully projected as an
authenticated participant's notification**. Reading the ledger and showing
its operational rows would expose engine internals (not user content) and
would invent ownership/read semantics. Phase 8.5 does neither.

### 2.4 Non-sources explicitly excluded

- `RepresentativeAdmin`'s `notification_count` is a **wp-admin menu badge**
  for pending verifications. It is administrator-only, site-wide and not a
  participant notification.
- WooCommerce admin inbox notices are administrator data.
- No email/queue/worker/delivery system exists; none was created.

## 3. What Phase 8.5 can and does display

Because the factual answer to "which per-user notifications exist today?" is
**none**, the only truthful display is a typed, read-only **unavailable**
state with an empty allow-list:

```json
{
  "read_only": true,
  "status": "unavailable",
  "reason": "no_notification_source | content_free_ledger | notification_contract_unavailable | source_unavailable | no_identity",
  "items": [],
  "total": 0
}
```

The UI also supports a typed **available + empty** state (`items: []`) for a
future approved source. It **refuses** any unexpected non-empty payload: the
per-user item contract is exactly what T5 leaves undecided, so arbitrary
fields are never rendered.

## 4. Exact owner decisions still required (T5)

The following must be answered by the Product Owner before any per-user
notification content can be displayed. None is decided or implied by this
milestone.

1. **Authoritative source and contract.** Which existing store/API is the
   source of truth for per-user notifications (a new table, user meta, a
   custom post type, an external provider, or persisted
   `NotificationRecord`s plus a recipient dimension)? What is its exact
   schema/allow-list?
2. **Categories and types.** Which notification kinds exist for
   Representatives and Marketers, and what user-facing labels apply?
3. **Recipient ownership rule.** Is a notification owned by the WordPress
   user, the Principal, the vendor, the supervising Representative, or a
   combination? What happens to a Marketer who changes supervisor or a
   Representative who changes Principal?
4. **Read/unread semantics.** Does a read state exist? Is it per user or per
   Principal context? Who may mark it read? (Any mark-read/create/delete
   operation is a **Phase 9** decision; P8-D6 authorizes display only.)
5. **Privacy and retention.** Which fields may be shown (no contact data for
   Online Marketers — BIZ-D021), for how long, and under which localization
   rules?
6. **Durable engine persistence.** Should the Phase 4.7 ledger become a
   durable, recipient-aware store, or should participant notifications come
   from a separate domain store? (Durable persistence is currently BLOCKED.)

### Impact while T5 is open

- The portal notification screen is present, authorized and honest, but
  shows **unavailable** rather than items.
- No participant receives another participant's data because no participant
  data is read or rendered.
- No notification can be created, edited, deleted or marked read from the
  portal.
- Phase 9 notification-system development remains the correct place for
  any new source, delivery or read semantics.

## 5. Independent work completed (does not depend on T5)

- One READABLE route `GET /portal/notifications` in the existing
  `sma-commercial/v1` namespace, served by its own controller so the
  accepted six-route portal inventory is untouched.
- The accepted participant pipeline re-used: authenticated transport →
  Representative/Marketer identity → server-side Principal resolution.
- Typed closed states, en/fa localization, RTL/LTR, and a read-only React
  screen with loading/denied/error/retry/unavailable/empty handling.
- Focused unit, static and component tests for authorization, isolation,
  malformed/unavailable/empty behaviour and refusal of unexpected payloads.

## 6. Explicit non-decisions

This record does **not** define or approve:

- notification categories, types, statuses, priorities or read states;
- recipient ownership or Principal/vendor scoping rules;
- notification content fields or templates beyond the existing engine
  configuration;
- any persistence schema, delivery channel, queue or worker;
- any create/edit/delete/mark-read operation.

Those remain Phase 9 / owner decisions.
