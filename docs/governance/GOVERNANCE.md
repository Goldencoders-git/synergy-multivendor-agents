# Project Governance — Synergy Multivendor Agents

> Canonical rules governing how phase work, owner decisions, evidence and
> documentation are managed in this repository. Established 2026-11-16 as
> part of the documentation-governance mission (see [CHANGELOG.md](../CHANGELOG.md)).
> Every agent contributing to this repository MUST read this document and
> [ROADMAP.md](../ROADMAP.md) + [PROJECT_STATUS.md](../PROJECT_STATUS.md) before
> planning or changing code.

## 1. Phases

1. Every phase must have an explicit, written scope, deliverables and
   acceptance criteria **before** work on it begins.
2. No phase may begin without an authorized scope. Agent-authored scope
   documents do not authorize themselves; they are proposals until the
   owner authorizes them.
3. Approved phases are never renamed, merged, removed or reordered. The
   approved phase structure is pinned in [ROADMAP.md](../ROADMAP.md).
4. Financial boundary decisions (accounting mappings, rounding, currency,
   lifecycle vocabulary, balance policies, settlement eligibility, refund
   semantics) never change inside a hardening/QA phase; a required change
   is reported for owner authorization **before** implementation.
5. **Corrections are new scope.** Correcting a delivered-but-unaccepted
   milestone (e.g. the corrected Phase 8.2) requires explicit owner
   authorization. A correction proposal authorizes nothing, and an
   unaccepted delivery is never treated as implicitly approved by being
   "fixed" later.

## 2. Decisions

1. Every important owner decision is recorded with a stable decision ID
   (`P<phase>-D<n>` or the established form, e.g. `P74-D4`).
2. Agent proposals are never represented as owner approvals. A proposal
   may be recorded as a proposal only.
3. A decision is only "owner-approved" when the owner stated it explicitly
   (instruction, acceptance, or review). Implementation choices remain
   implementation choices until decided.
4. Decision records live in [docs/decisions/](../decisions) (detailed
   records) and are indexed in [DECISIONS.md](../decisions/DECISIONS.md). Where the
   detailed record predates the canonical system, it is linked, not
   duplicated.
5. Decisions that are superseded remain visible in their record (they are
   annotated, not deleted).
6. **Business-model and integration decisions are owner-only.** The
   Principal/Vendor/Representative/Marketer model (P8-D7), the
   provider-adapter architecture with Dokan as the only initially
   authorized provider (P8-D8), the separation of business ownership from
   the WordPress administrator account (P8-D9), and the single-vendor
   Principal cardinality (P8-D10) may only be changed by explicit owner
   instruction. Adding support for any other multivendor provider requires
   its own owner authorization.
7. **Ownership, delegation and permission policy are owner decisions.**
   Which entity owns a business relationship, who may administer it, who
   may delegate, which operations are delegable, and whether emergency
   access exists are **not** implementation choices. No Principal record,
   delegation grant, revocation path, permission catalogue or ownership
   migration may be designed into code before the owner decides it
   (P8-D9 DP-1–DP-8).

## 3. Evidence & status

1. Phase status is updated **only** based on verifiable evidence: a test
   run, a harness output, a verified build, or a recorded owner statement.
2. QA evidence must identify: the **runtime** (e.g. PHP 8.2.27), the
   **test type** (unit / static / integration / component / E2E), the
   **result** (counts, exit codes) and the **limitations** (simulator vs
   real infrastructure, missing environment, skipped scenarios).
3. Simulator/contract-simulator evidence is never presented as proof of
   real infrastructure behavior (e.g. the settlement DB simulator is
   SIMULATOR EVIDENCE ONLY — real multi-process MySQL verification is a
   separate, deferred tier).
4. A phase is "owner-accepted" only on explicit owner confirmation;
   agent-reported PASS is never equivalent to acceptance.
5. Deferred items, blockers and NOT EXECUTED / BLOCKED results remain
   visible in [PROJECT_STATUS.md](../PROJECT_STATUS.md) and
   [QA_EVIDENCE.md](../testing/QA_EVIDENCE.md) until explicitly resolved. They are
   never dropped from the status to make it look cleaner.

## 4. Missions & documentation upkeep

1. Every mission must update the relevant project records (at minimum
   [PROJECT_STATUS.md](../PROJECT_STATUS.md), phase status in
   [ROADMAP.md](../ROADMAP.md), [QA_EVIDENCE.md](../testing/QA_EVIDENCE.md) when tests
   run, and [DECISIONS.md](../decisions/DECISIONS.md) when decisions are made) **before**
   reporting completion.
2. Future agents must read the canonical project documents first and must
   not rely solely on conversation history. Conversation-derived facts are
   recorded into the documents or marked as unverified history.
3. Verified baselines and backups are created before any source-code
   change, with a SHA-256 manifest, recorded under
   `D:\wamp64\www\wordpressProjects\_backups\` (see
   [QA_EVIDENCE.md](../testing/QA_EVIDENCE.md) for the current verified baseline).
4. Git history operations are not authorized for agent missions; backup
   trees serve as the change baseline.

## 5. Reporting honesty

1. Missing prerequisites are reported as BLOCKED / NOT EXECUTED — never
   skipped silently, never counted as passing.
2. Tests are never deleted, weakened or bypassed to obtain a passing
   result. Intentional contract changes update pin assertions in the same
   change and are documented as such.
3. Historical gaps are reported explicitly (e.g. missing acceptance
   records for older phases) rather than reconstructed by guessing.

## 6. Architecture gates (Phase 8+)

1. **Identity is resolved, never inferred.** A shared capability
   (`synergyAgent`) never substitutes for Vendor, Representative or
   Marketer identity; all access is enforced server-side, and hiding a menu
   item is not an authorization boundary.
2. **Multivendor support is adapter-bound.** The core must not depend on a
   provider's classes, functions, tables or options outside its adapter;
   only owner-authorized providers may ship (initially Dokan only).
3. **Detection ≠ validation.** Provider presence/activation is not proof of
   a valid Vendor; invalid or deleted Vendor identities fail closed, with no
   capability fallback.
4. **Legacy interfaces remain** until behavioral parity is demonstrated and
   the owner separately approves removal or replacement (P8-D5), including
   the legacy Representative dashboard and its routes/templates.
5. **Ownership is never inferred from an account.** The Principal is a
   standalone business entity (P8-D9); the current WordPress administrator,
   `manage_options`, `synergyAgent` and any provider role are never proof of
   ownership.
6. **Administration and delegation are explicit grants.** A Principal-scoped
   operation requires a resolved Principal plus an explicit, in-scope,
   non-revoked grant; the `administrator` role alone never implies
   unrestricted Principal access; delegation cannot transfer ownership or
   escalate the delegator's scope.
7. **Cardinality is a policy, not a structural ceiling.** The single-vendor
   MVP has exactly one active Principal (P8-D10), but no Principal-scoped
   API, identifier or query may hard-code a singleton. Cardinality is
   enforced at the Principal lifecycle boundary and fails closed when the
   observed state is inconsistent. A future multi-Principal path must remain
   additive.
