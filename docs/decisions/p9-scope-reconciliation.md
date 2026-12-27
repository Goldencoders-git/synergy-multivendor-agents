# Phase 9 — Scope Reconciliation and Owner Decision Request

> **STATUS UPDATE (2026-12-02): SUPERSEDED AS THE CURRENT SCOPE RECORD — HISTORY
> PRESERVED.** The Product Owner subsequently supplied the approved Phase 9
> product scope, and the current Phase 9 record now lives in
> [docs/phases/phase-09/](../phases/phase-09/) (PRODUCT_SPECIFICATION.md,
> ARCHITECTURE.md, ACCEPTANCE_CRITERIA.md, DECISIONS.md,
> IMPLEMENTATION_READINESS.md, TRACEABILITY_MATRIX.md). **P9-R1 is reconciled at
> the product-scope level; P9-D1…P9-D8 are answered at the product level, with
> their remaining technical/product parts carried by P9-TD-01…P9-TD-15 and
> P9-PQ-01…P9-PQ-06.** This document is retained unchanged below as the
> historical decision-gate record. Implementation remains **NOT STARTED**.

> **Original status:** **RECONCILIATION ONLY — NO PHASE 9 SCOPE IS AUTHORIZED — NO
> IMPLEMENTATION WAS PERFORMED.**
> **Date:** 2026-12-02
> **Authority:** the Product Owner's authorization to start Phase 9.
> **Outcome:** the exact Phase 9 scope cannot be executed because the
> authoritative roadmap records **"No scope authorized"**, no Phase 9
> specification exists, and the T5 notification questions that gate every
> capability are still **owner-unresolved**. The mission's own scope
> discipline forbids inventing them. This record reconciles what is known,
> maps T5 to approved decisions, and presents the exact decisions required.

---

## 1. Executive summary

The Product Owner authorized starting Phase 9 and required the exact
authoritative scope, dependencies, acceptance criteria and deliverables to be
identified before implementation, with an explicit instruction to **not
assume or invent** notification categories, recipient/ownership rules,
read/unread semantics, retention/privacy policies, delivery channels,
administrative management, or Principal-wide/cross-Principal visibility.

The authoritative records answer that instruction unambiguously:

- `ROADMAP.md` §"Phase 9 — Notification & Administration" says verbatim:
  **"No scope authorized. (The Phase 4.7 notification ENGINE is
  infrastructure, not this phase.)"**
- There is **no Phase 9 specification, proposal, decision record or
  acceptance-criteria document** anywhere in the repository (verified by a
  whole-repository search for `Phase 9`, `P9-`, `Milestone 9`, and for any
  `p9*` / `phase9*` file).
- **P8-D6** only defers "new notification generation/management/configuration
  and broader notification-system development" to Phase 9; it does not define
  what Phase 9 must build.
- **T5** (source/contract, categories, recipient ownership, read semantics,
  privacy/retention, durable persistence) remains **owner-unresolved**, and
  `docs/domain/customer-management.md` records that the exact notification
  channels, templates and consent rules are **OPEN**.

Therefore the set of functionality "explicitly assigned to Phase 9 in the
authoritative roadmap and approved specifications" is **empty**. Implementing
any notification capability now would require inventing prohibited business
decisions. Per the authorization, the correct outcome is to **stop before
implementation, present the exact indispensable questions with alternatives,
consequences and affected acceptance criteria, and carry every deferred
obligation forward**. That is what this record does.

**Verdict: NOT READY FOR OWNER ACCEPTANCE** — no Phase 9 implementation can be
delivered until the owner supplies the decisions in §5.

---

## 2. What was inspected (mandatory preparation)

| Source | Finding |
|---|---|
| `ROADMAP.md` | Phase 9 heading = **"No scope authorized"**; dependency note only ("Phase 9 follows Phase 8"); phase table row 9 = "not-started" |
| `DECISIONS.md` | P8-D6 (display-only; generation deferred to Phase 9); no Phase 9 decision |
| `docs/decisions/open-decisions.md` | T5 open (§I); P85-R4 durable ledger BLOCKED; no Phase 9 scope entry |
| `docs/decisions/p8-scope-proposal.md` | §4.6 / §8.5 defer all notification-system development to Phase 9; §7-T5 lists the open questions |
| `docs/decisions/p85-t5-notification-source.md` | Full T5 factual record; six owner questions; explicit non-decisions |
| `docs/domain/customer-management.md` | "exact notification channels, templates and consent rules are **OPEN**" |
| `PROJECT_STATUS.md` | Starting Phase 9 listed as a "must not" before authorization; now authorized to start, but scope undefined |
| `QA_EVIDENCE.md` | Phase 8.6 battery green; no Phase 9 evidence exists |
| Accepted 8.1–8.6 reports | Portal/Principal/authorization baselines; unchanged |
| Notification engine (`src/Core/Notifications/*`) | Infrastructure only — see §3 |

---

## 3. Existing notification infrastructure (factual inventory)

The Phase 4.7 engine is real **infrastructure**, explicitly not a Phase 9
feature and not a per-user store:

| Component | Contract |
|---|---|
| `NotificationEngine` (`core.notifications`) | Registry + inbound event funnel; never throws for notification-level problems; never alters business results |
| `NotificationTemplate` | id + renderer callable + description (configuration) |
| `NotificationTrigger` | id + event name + template id (configuration) |
| `NotificationDelivery` | id + handler callable + description (configuration) |
| `NotificationEnvelope` | per-attempt content carrier: triggerId, templateId, owner, eventName, payload, title, body — handed only to a registered handler |
| `NotificationRecord` | **content-free, recipient-less**: sequence, eventName, triggerId, templateId, owner, deliverability, handler tallies, recordedAt; **no title/body/payload/recipient/user/read field and no setters** |
| `NotificationRecordLedger` | in-process, per-request, append-only accounting; **durable persistence BLOCKED** (Phase 4.7 §2.8) |
| `NotificationRegistry` | claim-scoped registration, deterministic lookup, rollback |
| `NotificationResult` / `NotificationDenied` | structured status/error surface |
| Registered by the repository | **one Attribution template + trigger pair** (`src/Plugin.php` module registration); **no delivery handler registered** |
| Portal surface (8.5) | `GET /portal/notifications` returns a typed `unavailable` with `items: []`; refuses non-empty payloads |

**Consequence:** no existing record can be truthfully projected as a
participant's notification, and no delivery path carries content anywhere. A
Phase 9 implementation must first choose a source/ownership/read/persistence
model — which is exactly what T5 leaves undecided.

---

## 4. T5 reconciliation against approved decisions

| T5 question | Already answered by approved decisions | Still owner-unresolved |
|---|---|---|
| **T5.1 Authoritative source & contract** (new table, user meta, CPT, external provider, or persisted `NotificationRecord`s + recipient dimension; exact schema/allow-list) | Nothing. P8-D6 defers only. Phase 4.7 ledger is content-free/recipient-less/in-process; durable persistence BLOCKED. | **Fully open.** No source or schema approved. |
| **T5.2 Categories & types** (which kinds exist for Representatives/Marketers; user-facing labels) | Only the audience boundary (P8-D7: portal serves Representatives/Marketers, never Vendors/Administrators) and the single existing Attribution engine registration. | **Fully open.** No category list or labels approved. |
| **T5.3 Recipient ownership rule** (WP user vs Principal vs vendor vs supervising Representative vs combination; behaviour on supervisor/Principal change; Principal-wide/cross-Principal visibility) | P8-D7 (audience), P8-D9/D10 (Principal is an independent entity; Administrator ≠ Principal), BIZ-D003 (Marketer attached to Representative, not directly to Principal; no nested Marketer), BIZ-D021 (Marketer privacy). | **Open.** The ownership key, change-of-supervisor/Principal behaviour, and any Principal-wide/cross-Principal visibility are undecided. |
| **T5.4 Read/unread semantics** (does read state exist; per user or per Principal context; who may mark read; any create/edit/delete/mark-read) | P8-D6 is display-only; any mark-read/create/delete is explicitly a Phase 9 decision. | **Fully open.** No read model or mutation is approved. |
| **T5.5 Privacy, retention, localization** (which fields may be shown, for how long, localization rules) | BIZ-D021 (Online Marketer: no contact/address/phone; Offline Marketer: contact only for attributed/assigned customers); en/fa + RTL convention from the portal. | **Partially open.** Retention period, exact field allow-list per category, and consent rules are undecided. |
| **T5.6 Durable persistence** (make the Phase 4.7 ledger durable/recipient-aware, or use a separate domain store) | Phase 4.7 §2.8 explicitly BLOCKS durable persistence pending owner architectural authorization. | **Open/BLOCKED.** Architecture choice not approved. |

Additionally, the roadmap title "Notification **& Administration**" implies an
administration component, but **no administrative scope is specified** and the
authorization explicitly forbids inventing "administrative management
capabilities".

---

## 5. Indispensable owner decisions

Each decision below is required before any Phase 9 implementation. Options are
presented for decision only; **none is approved, recommended as final, or
implemented.**

### D-P9-1 — Authoritative notification source & contract (T5.1)
- **Options:** (a) new dedicated participant-notification table; (b) user meta;
  (c) custom post type; (d) persisted, recipient-aware `NotificationRecord`s
  extending the Phase 4.7 ledger; (e) external provider.
- **Consequences:** determines schema, migration, HPOS-style portability,
  privacy surface, and whether Phase 4.7 must be unblocked; (d) couples the
  engine to persistence, (a) keeps concerns separate but adds a store.
- **Affects:** every Phase 9 AC (source is the foundation).

### D-P9-2 — Categories, types & user-facing labels (T5.2)
- **Options:** a closed enumerated list per audience; or a data-driven
  category registry; specify en/fa labels.
- **Consequences:** determines the UI, localization keys, and test matrix; an
  open list risks unapproved business events.
- **Affects:** visibility, localization and component ACs.

### D-P9-3 — Recipient ownership & visibility scope (T5.3)
- **Options:** owner = WordPress user; owner = (user, Principal) pair; owner =
  supervising Representative for Marketers; combination. Decide Principal-wide
  and cross-Principal visibility, and behaviour on supervisor/Principal change.
- **Consequences:** determines the isolation query, the authorization gate, and
  whether any cross-user/cross-Principal leakage is possible.
- **Affects:** all security/isolation ACs; the accepted 8.x isolation contracts.

### D-P9-4 — Read/unread semantics and allowed operations (T5.4)
- **Options:** no read state (display-only, simplest); per-user read flag;
  per-(user,Principal) read flag. Decide whether mark-read/create/delete exist
  and who may perform them.
- **Consequences:** any mutation introduces CSRF/nonce, idempotency and audit
  requirements and changes the route surface from read-only.
- **Affects:** REST/mutation, security, and backward-compatibility ACs.

### D-P9-5 — Privacy, retention & localization (T5.5)
- **Options:** retention duration (or none), field allow-list per category,
  consent rules; must respect BIZ-D021 (no contact data for Online Marketers).
- **Consequences:** determines what may be stored/shown and for how long;
  affects privacy compliance and data lifecycle.
- **Affects:** privacy/security and retention ACs.

### D-P9-6 — Persistence architecture (T5.6)
- **Options:** unblock and make the Phase 4.7 ledger durable + recipient-aware;
  or a separate participant-notification domain store that the engine feeds.
- **Consequences:** (engine-durable) couples core infra to participant data;
  (separate store) keeps the engine content-free but needs a bridge.
- **Affects:** architecture, migration, and Phase 4.7 contract ACs.

### D-P9-7 — Delivery channels / providers
- **Options:** in-app portal only; email; neither (store-only). Dokan is the
  only authorized *provider*, and provider detection is never proof of
  identity (P8-D8); no delivery channel is approved.
- **Consequences:** email/queue/worker adds infrastructure and privacy scope;
  in-app-only reuses the accepted portal boundary.
- **Affects:** delivery ACs and environment/installation constraints.

### D-P9-8 — Administrative management capabilities
- **Options:** none (explicitly out of Phase 9); or a defined admin
  configuration/management scope (templates/triggers/categories).
- **Consequences:** any admin UI must not become a Vendor/Administrator portal
  (P8-D7) and must preserve Administrator ≠ Principal (P8-D9).
- **Affects:** scope boundary, authorization ACs.

### D-P9-9 — Phase 9 scope, deliverables & acceptance criteria
- **Requirement:** because `ROADMAP.md` says "No scope authorized", the owner
  must supply (or approve) the Phase 9 scope, deliverables and measurable
  acceptance criteria. The decisions above are its prerequisites.
- **Affects:** the entire Phase 9 acceptance gate.

**Recommended minimum decision set (recommendation only, not approved):**
D-P9-1, D-P9-3, D-P9-4, D-P9-6, and D-P9-9 must be decided before any code;
D-P9-2, D-P9-5, D-P9-7, D-P9-8 can follow as the surface is defined.

---

## 6. Architecture and security constraints preserved (no implementation)

No Phase 9 code was written, so no boundary was changed. Any future Phase 9
work must preserve:

- Principal as an independent durable entity (P8-D9 / P-01/P-02).
- Administrator identity separate from Principal identity; explicit,
  auditable Administrator→Principal associations (P-04/P-07/P-08).
- Server-side identity, authorization and Principal-context validation.
- Strict cross-Principal and cross-user isolation.
- Existing Representative, Marketer, Vendor and Client access boundaries
  (P8-D7 / 8.2–8.4).
- Accepted Phase 8 portal contracts and financial read-only behaviour
  (P8-D3, 8.3).
- No administrative, provider-wide or another participant's notification data
  exposed to an unauthorized user.

---

## 7. Files created, modified, deleted

**Created:** `docs/decisions/p9-scope-reconciliation.md` (this record).

**Modified (documentation only):** `ROADMAP.md`, `PROJECT_STATUS.md`,
`DECISIONS.md`, `CHANGELOG.md`, `QA_EVIDENCE.md`,
`docs/decisions/open-decisions.md` — to record the Phase 9 decision gate.

**Deleted:** none. **No source, test, build or configuration file was changed.**

---

## 8. Backup and SHA-256 verification

**Backup:** `D:\wamp64\www\wordpressProjects\_backups\p9-reconciliation-20261202-125818`
(created **before any modification**).

- **Files:** 6; **bytes:** 221,092.
- **Manifest:** `SHA256-MANIFEST.csv`.
- **Creation-time verification:** live and backup hashes matched the manifest;
  `same=6, bad=0, missing=0` — **BACKUP VERIFIED OK**.
- Post-mission re-verification is recorded in §12.

---

## 9. Exact test results

**None for Phase 9.** No Phase 9 implementation exists, so there is no Phase 9
code to test. The accepted Phase 8.6 baseline remains valid and unchanged:
38/38 unit runners × 2 runtimes (2,158 assertions each), static 625/625 × 2,
Cypress components 212/212, PHPUnit unit 18/18 × 2. No test was run for a
feature that does not exist, and no environment limitation is reported as a
pass.

---

## 10. Security and Principal-isolation evidence

Unchanged from the accepted Phase 8.6 baseline: Administrator is never an
implicit Principal; identity/Principal resolved server-side; client ownership
not spoofable; financials read-only/own-scope; notifications unavailable
without a recipient source; all portal routes fail closed. **No new surface
was added in Phase 9.**

---

## 11. Regression results

None required: no source, test, build or configuration file changed. The
accepted 8.x behaviour is untouched.

---

## 12. Environment limitations and unexecuted checks

| Check | Status | Reason |
|---|---|---|
| Phase 9 implementation tests | **NOT EXECUTED** | No authorized Phase 9 scope; no code exists |
| Phase 9 live verification | **NOT EXECUTED** | Same |
| Phase 9 Cypress / E2E | **NOT EXECUTED** | Same (and E2E has no `SMA_E2E_BASE_URL`) |
| T5 notification source positive read | **IMPOSSIBLE TODAY** | No per-user source exists |

---

## 13. Remaining decisions and deferred obligations (carried forward)

**Phase 9 decisions:** D-P9-1 … D-P9-9 (§5), all **OPEN**.

**Phase 8 and earlier deferred obligations (unchanged, not closed):**

- 8.2 AC-16 live legacy-link battery — NOT EXECUTED.
- 8.2 A10 correction workflow + delegation/emergency access — OPEN (owner).
- 8.2 A11 customer self-service — OPEN per authoritative records.
- Missing live P7 durable journal schema — BLOCKED (environment).
- Dokan-present acceptance (8.3/8.4/8.5) — NOT EXECUTED (Dokan inactive).
- Cypress E2E (8.3/8.4/8.5) — NOT EXECUTED (no authorized base URL).
- 8.4 live positive client-order read — NOT EXECUTED (0 customer accounts).
- 8.5 T5 notification source/categories/ownership/read/privacy — OPEN.
- Phase 4.7 durable notification-ledger persistence — BLOCKED.
- OPEN-14, OPEN-15, OPEN-16, OPEN-20, OPEN-21, OPEN-23, OPEN-24 — unchanged.
- No plugin-wide HPOS compatibility declaration (portal reads are HPOS-safe;
  legacy-wide audit not performed) — observation.

---

## 14. Verdict

**NOT READY FOR OWNER ACCEPTANCE**

Phase 9 cannot be implemented or accepted because **no Phase 9 scope is
authorized**, no Phase 9 specification or acceptance criteria exist, and the
T5 notification decisions that gate every capability remain owner-unresolved.
The mission's scope discipline forbids inventing those decisions. This record
reconciles the approved decisions, isolates the exact indispensable questions
with alternatives and consequences, and carries all deferred obligations
forward.

This record does **not** claim Product-Owner acceptance and does **not** start
Phase 10. Implementation resumes only after the owner supplies the decisions in
§5.
