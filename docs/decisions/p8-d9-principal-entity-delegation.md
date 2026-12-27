# P8-D9 — Standalone Principal Entity and Delegated Administration

> **STATUS: OWNER-APPROVED ARCHITECTURAL DIRECTION — NOTHING IMPLEMENTED**
>
> Recorded 2026-11-19 during the read-only architecture-review /
> documentation mission. This document records an **owner-approved
> decision** (P8-D9) and a **conceptual model**. It authorizes **no**
> implementation: no Principal entity, no delegation service, no
> capability, no database schema, no migration, no UI. Constructive
> Phase 8.2 work remains unauthorized and Phase 8.3 is not started.
>
> Related records: [DECISIONS.md](./DECISIONS.md) (decision index),
> [p82-scope-correction.md](p82-scope-correction.md) (Phase 8.2 correction
> and proposal), [p8-scope-proposal.md](p8-scope-proposal.md) (Phase 8
> consolidated scope), [ARCHITECTURE.md](../architecture/ARCHITECTURE.md),
> [GOVERNANCE.md](../governance/GOVERNANCE.md).

## 1. Requirement provenance

| Class | Content in this document | Authority |
|---|---|---|
| **Owner-approved decision** | §2 (P8-D9) — the separation of business ownership from the WordPress administrator account, and the delegation principles | Owner instruction of 2026-11-19 (recorded as an owner statement) |
| **Previously approved decisions, annotated** | §4 — P8-D7 single-vendor wording refined; P8-D8 unchanged | P8-D7/P8-D8 (2026-11-19) with this later annotation |
| **Verified codebase facts** | §6 — every claim file-cited from read-only inspection | Read-only source inspection, 2026-11-19 |
| **Agent proposals** | §3 (concept separation), §5 (conceptual model), §7 (audit event candidates), §8 (risk analysis) | Proposal only — not approved |
| **Unresolved** | §10 — open questions and owner decisions | Open; never silently converted into decisions |

## 2. The owner-approved decision (P8-D9)

### 2.1 Core statement

**The Principal — the business-ownership identity — must be a separate
entity from the WordPress System Administrator account.**

The Principal is a **business identity**, not a WordPress role and not a
WordPress capability. Ownership of the business relationship belongs to the
Principal and is independent of whichever WordPress account currently
administers it.

### 2.2 Single-vendor mode (normative)

| # | Approved rule |
|---|---|
| 1 | A **standalone Principal** represents the business owner/seller. |
| 2 | The **WordPress System Administrator is initially authorized to administer** that Principal. |
| 3 | Administrative responsibility **may be delegated** to another authorized person. |
| 4 | Delegating administration **does not transfer business ownership**. |
| 5 | Revoking delegated administration **does not affect** the Principal's ownership, commercial relationships, agreements, commissions or financial history. |
| 6 | A **change of WordPress administrator** must not automatically change the Principal identity or its business ownership. |

### 2.3 Multivendor mode (normative)

| # | Approved rule |
|---|---|
| 1 | **Each valid Vendor is an independent Principal.** |
| 2 | Vendor management remains inside the **multivendor provider's own dashboard**. |
| 3 | The **Synergy My Account portal remains exclusively** for Representatives and Marketers. |
| 4 | The **System Administrator continues to use `wp-admin`**. |
| 5 | Vendor-side administrators are **only** permitted "where supported and explicitly defined"; the single-vendor delegation mechanism must **not** be assumed to apply to Vendor administration. |
| 6 | **No new Vendor dashboard and no Synergy Vendor Portal** may be introduced. |

### 2.4 What this decision explicitly does NOT decide

It fixes the **separation principle** and the **delegation invariants**. It
does **not** decide:

- whether a Principal may have one or many authorized administrators;
- which Principal-level operations are delegable;
- whether delegation may be re-delegated;
- whether the System Administrator retains global emergency access;
- the Principal's storage shape (post type, user meta, dedicated table,
  option, or otherwise);
- whether a single-vendor Principal is created automatically or explicitly;
- whether any Synergy-side delegation exists for Vendor Principals.

Those are recorded as open questions in §10 and require explicit owner
decisions. Nothing in this document may be read as deciding them.

## 3. Three separate architectural concepts

The owner decision requires three concepts to be modelled separately. They
may share storage; they must never share meaning.

### 3.1 Ownership (WHO owns the business relationship)

Ownership identifies the **Principal** that owns the business relationship.
It is the anchor for agreements, attribution, commissions and financial
history.

Ownership must remain stable independently of:

- WordPress administrator account changes,
- delegation grants or revocations,
- Representative account changes,
- Marketer account changes,
- administrative personnel turnover.

**Invariant O1:** Ownership is a property of the Principal record, never of
a WordPress account.
**Invariant O2:** No operation may infer ownership from
`get_current_user_id()`, from `manage_options`, from `synergyAgent`, or from
"who is the site administrator right now".

### 3.2 Administration (WHO may manage Principal-level operations)

Administration is **permission to manage specified Principal-level business
operations**. It is a grant *about* a Principal, held *by* a WordPress
account. It is not ownership.

- In single-vendor mode the System Administrator **initially** receives this
  authority.
- **Approved constraint (P8-D9):** it must not be assumed that *every*
  WordPress administrator automatically holds *unrestricted* access to
  *every* Principal-level operation. Access derives from an explicit
  authorization policy, not from the `administrator` role alone.
- Administration is therefore:
  - **Principal-scoped** — a grant names the Principal it applies to;
  - **operation-scoped** — a grant names the operations it permits;
  - **revocable** — removing the grant ends future authority;
  - **attributable** — the acting account is always recorded.

### 3.3 Delegation (WHO may extend administration, and how)

Delegation is the mechanism by which an authorized person grants another
**account** a **defined subset** of administrative permissions for a
**specific Principal**.

The conceptual model must answer, for any future implementation:

| Requirement | Why it matters |
|---|---|
| **Who may delegate** | Re-delegation must be an explicit policy, never an accident of holding a capability. |
| **Which permissions may be delegated** | A closed, enumerable set; no implicit "everything". |
| **Principal scoping** | A delegation must name exactly one Principal; cross-Principal spill is a defect. |
| **Revocation** | Revocation must take effect for **new** requests immediately. |
| **Scope containment** | Delegated access can never exceed the delegator's own scope at the time of the grant. |
| **Attribution** | Every delegated action is recorded against the **actual authenticated actor**, not the delegator and not the Principal. |
| **History / audit** | Grants, changes and revocations are retained as evidence. |

### 3.4 The three concepts must not collapse

| Collapse (forbidden) | Why it is wrong |
|---|---|
| Ownership = current WordPress administrator | Breaks the approved "change of administrator must not change ownership" rule. |
| Administration = `manage_options` / `administrator` role | Grants unrestricted access to every Principal; contradicts §3.2. |
| Delegation = granting a WordPress role or capability | A role is global; delegation is Principal-scoped and revocable per grant. |
| Delegation = transfer of ownership | Explicitly forbidden by P8-D9 §2.2 rule 4. |

## 4. Reconciliation with previously approved decisions

### 4.1 P8-D7 — refined, not replaced

P8-D7 stated that in single-vendor mode "the System Administrator is the
sole Principal". Read with P8-D9, that phrasing is **refined**:

> The System Administrator is the **initially authorized administrator of**
> the standalone single-vendor Principal — **not** the Principal itself.

Every other P8-D7 clause stands unchanged: the portal audience is
Representatives and Marketers only; Vendors use the provider dashboard;
Administrators use `wp-admin`; identity is distinct from capabilities;
`synergyAgent` proves no identity; the legacy Representative dashboard
remains intact.

### 4.2 P8-D8 — unchanged and complemented

The provider-adapter boundary is unaffected. P8-D9 adds one rule to it:
a provider-resolved Vendor identity maps to a **Principal**, and the
adapter's `principalFor()` result is a Principal reference — not "the
Vendor's WordPress user id by definition".

### 4.3 P8-D4 — still superseded on the Vendor portion

Nothing in P8-D9 reintroduces a Vendor or Administrator portal inside
WooCommerce My Account.

### 4.4 P8-D10 — cardinality, added later (2026-11-20)

P8-D10 complements this record without changing it: the single-vendor MVP
has **exactly one active Principal per site**, while the architecture must
remain multi-Principal-capable. Ownership, administration and delegation are
unchanged; the one-Principal rule is a lifecycle/cardinality policy, not a
redefinition of the Principal. See
[p8-d10-principal-cardinality.md](p8-d10-principal-cardinality.md).

## 5. Conceptual Principal model (proposal — not implemented)

### 5.1 Identity and stable identifier

| Aspect | Proposal |
|---|---|
| **Nature** | A first-class business record ("Principal"), independent of `WP_User`. |
| **Identifier** | An immutable, opaque Principal id (stable across administrator changes, renames and delegation changes). Existing numeric ids are **not** reused as Principal ids if they are also WordPress user ids — the two id spaces must be distinguishable. |
| **Display** | A business display name, separate from any WordPress account's display name. |
| **Status** | A lifecycle status (`active` / `suspended` / `archived`) that is independent of any WordPress account's status. |

### 5.2 Type / origin

| Type | Origin | Notes |
|---|---|---|
| `single_vendor` | Created for the site's own business | The sole **active** Principal in single-vendor mode during the MVP (P8-D10); the model remains multi-Principal-capable. |
| `provider_vendor` | Derived from a validated provider Vendor identity through the adapter | One Principal per valid Vendor; never created from "plugin active". |

**Owner-approved (P8-D10, 2026-11-20):** exactly one active
`single_vendor` Principal per site in the MVP, enforced at the Principal
lifecycle boundary and never as a hard-coded singleton. See
[p8-d10-principal-cardinality.md](p8-d10-principal-cardinality.md). The
enforcement mechanism remains open (PC-Q1 / PC-D1).

### 5.3 Relationships

```
Principal (ownership)
├── Administrator grants        (0..n WordPress accounts, scoped, revocable)
├── Representative relationships (0..n)
│   └── Marketer supervision     (0..n, via their Representative)
└── Commercial records          (agreements, attribution, commissions, ledger)
```

| Relationship | Cardinality | Anchored on |
|---|---|---|
| Principal → authorized administrators | 0..n (open question Q1) | Principal id + account id + scope + grant status |
| Principal → Representatives | 0..n | Principal id (replacing "vendor = WP user id") |
| Representative → Marketers | 0..n | Representative's own participant identity, plus the Principal scope |
| Principal → agreements | 0..n | Principal id |
| Principal → attribution / commissions / ledger entries | 0..n | Principal reference in the record |
| Principal → provider Vendor id | 0..1 per provider | Adapter mapping, validated per request |
| Principal → provider Vendor **account** | 0..n | Provider-owned; Synergy does not manage it |

### 5.4 The five identities that must stay distinguishable

| # | Identity | Owned by | Question it answers |
|---|---|---|---|
| 1 | **Principal identity** | Synergy (business record) | *Whose business is this?* |
| 2 | **WordPress user identity** | WordPress | *Who is authenticated right now?* |
| 3 | **Provider Vendor identity** | The multivendor provider (via adapter) | *Is this a valid Vendor of that provider?* |
| 4 | **Administrative authorization** | Synergy policy (grants) | *May this account manage this Principal's operations?* |
| 5 | **Representative / Marketer relationship** | Synergy commercial records | *How does this person relate to the Principal commercially?* |

No single value may answer two of these questions. In particular a WP user
id may **reference** an actor, but must never **be** the Principal.

### 5.5 Lifecycle and ownership continuity

| Event | Required ownership effect |
|---|---|
| WordPress administrator account deleted / demoted / replaced | **No change** to the Principal or its ownership. Access grants may become inert; a recovery path is an open question (§10-Q5). |
| Delegation granted | **No change** to ownership. |
| Delegation revoked | **No change** to ownership, agreements, commissions or ledger history. |
| Representative or Marketer account deleted | **No change** to Principal ownership; their commercial records remain historical evidence. |
| Provider Vendor becomes invalid | The `provider_vendor` Principal is **not** silently adopted by another Principal; vendor-scoped access is denied and the state is reported (§10-Q6). |
| Principal archived | Business records remain readable to authorised administration; nothing is deleted. |

### 5.6 Cardinality (P8-D10, added 2026-11-20)

- **Single-vendor MVP: exactly one active Principal per site.** The
  invariant is a lifecycle policy; it does not change what a Principal is or
  who owns it.
- **The model must remain multi-Principal-capable**: the Principal is
  referenced by an explicit identifier in every ownership, authorization and
  reporting path, and no global "current Principal" singleton is assumed.
- **No multi-Principal operation in the MVP**: no switcher, aggregation or
  multi-Principal administration.
- **Multivendor mode is exempt**: each validated Vendor is an independent
  Principal.
- Enforcement mechanism is undecided (PC-Q1…PC-Q3, PC-Q5, PC-Q6 / PC-D1, PC-D3
  in [p8-d10-principal-cardinality.md](p8-d10-principal-cardinality.md)).
  **Mode-transition semantics are decided** (PC-Q4 / PC-D2 resolved by
  BIZ-D020, 2026-11-22): P0 remains active after multivendor activation and
  history is not transferred.

## 6. Verified current-state findings (read-only, 2026-11-19)

### 6.1 The identity layer is WordPress-user-centric

| Fact | Evidence |
|---|---|
| The identity contract returns a **WordPress user id** as *the* identity: `id()` is documented as "WordPress user id of the current identity". | `src/Core/Identity/IdentityInterface.php:22-27` |
| `CurrentUser` is a read-only wrapper over `wp_get_current_user()`; it cannot represent a Principal. | `src/Core/Identity/CurrentUser.php` (class docblock + `id()`) |
| The Core kernel wires `core.identity` → `CurrentUser` and `core.access` → `AccessManager` with `core.access` depending on `core.identity`. | `src/Plugin.php:257-265` |
| `AccessManager` resolves the built-in `withdraw_record` ownership by comparing the record's `post_author` with `identity->id()`. | `src/Core/Access/AccessManager.php:283` |

**Consequence:** today "identity" means "WordPress account". A Principal-aware
model needs a resolution step **between** authentication and authorization.

### 6.2 Commercial records use WordPress user ids as the business owner

| Fact | Evidence |
|---|---|
| Agreements store the vendor as a numeric id in `sma_agree_vendor` and the counterparty as `sma_agree_party`; the agreement post's `post_author` is set to the vendor id. | `src/Commercial/Shared/CommercialGateway.php:842-848`, `:880-883`, `:916-923` |
| Attribution records store `sma_attr_vendor`, `sma_attr_party` and `sma_attr_sponsor_rep` as numeric ids. | `src/Commercial/Shared/CommercialGateway.php:1074-1084`, `:1115-1121` |
| Commission and allocation records store the participant ("party") as a numeric id. | `src/Commercial/Shared/CommercialGateway.php:1183`, `:1546` |
| "Vendor" authority in the agreement services is a capability check: `userCan( $actorId, 'synergyAgent' )`; admin is `manage_options`. | `src/Commercial/Representatives/RepresentativeAgreementService.php:273-287` |
| The product-ownership rule compares the product's `post_author` with the vendor id and the author's role against `representative_permitted_admin_roles`. | `src/Commercial/Shared/CommercialGateway.php:518-536` |
| The 8.1 `vendor_product` resolver mirrors that rule (post author only). | `src/Core/Access/VendorProductOwnershipResolver.php:44-61` |

**Consequence:** every existing commercial record answers "who is the
vendor?" with a **WordPress user id**. Under P8-D9 that value must be read
as a *legacy vendor-account reference*, not as the Principal id.

### 6.3 The financial layer is already reference-based (positive finding)

| Fact | Evidence |
|---|---|
| Journal lines carry a typed subledger (`representative`, `affiliate`, `marketer`, `vendor`) plus a free beneficiary reference string. | `src/Core/Financial/Durable/FinancialJournalLine.php:52-55`, `:130-133` |
| The beneficiary reference is validated by a pattern allowing up to 64 characters (`[0-9A-Za-z._:-]`), not by "must be a WP user id". | `src/Core/Financial/Durable/FinancialJournalLine.php:66` |
| The financial schema is versioned (`sma_financial_schema_version`, schema v2) and uses `CREATE TABLE IF NOT EXISTS`. | `src/Core/Financial/Durable/FinancialSchemaInstaller.php:62-68`, `:140-236` |
| The commercial layer deliberately uses only WP-native storage (roles, user meta, options, hidden CPTs) and documents "no custom SQL tables / no migration execution authorized yet". | `src/Commercial/Shared/CommercialGateway.php:9-25` |

**Consequence:** the ledger can already carry a non-user reference, which
makes a Principal reference feasible **without** rewriting ledger math. The
commercial records cannot — they are numerically bound to WP user ids.

### 6.4 Administrator authorization is broad and role-based

| Fact | Evidence |
|---|---|
| `manage_options` is the prevailing administrative gate across the admin app, the admin AJAX handlers, and the commercial admin branches. | `src/AdminApp/AdminAppAssets.php:66,79`; `src/RepresentativeAdmin.php:198-280`; `src/RepresentativeAjax.php:39`; `src/Commercial/Marketers/NetworkAssignmentService.php:411`; `src/Commercial/Marketers/MarketerEnrollmentService.php:532`; `src/Commercial/Marketers/MarketerAgreementService.php:333` |
| The legacy Representative dashboard and its menu entries gate on `synergyAgent`, not on a Representative identity. | `src/RepresentativeDashboard.php:45,69` |
| `synergyAgent` is granted additively to exactly `representative` and `administrator`. | `src/Core/Identity/Roles.php:130-137`, `:180-182` |

**Consequence:** "every administrator can do everything" is the current
*de facto* policy. P8-D9 explicitly requires an **explicit authorization
policy** instead — so this is a genuine behavioural gap, not a cosmetic one.

### 6.5 Provider boundary

| Fact | Evidence |
|---|---|
| All Dokan interaction is in `src/Plugin.php` (10 guarded `dokan_*` calls); no adapter layer exists. | `src/Plugin.php` (guarded registration callbacks); `src/Portal/*` invoke no `dokan_*` |
| The planned adapter contract maps a Vendor user to a Synergy Principal via `principalFor( int $userId ): ?int`. | `docs/decisions/p82-scope-correction.md` §4.2 |

**Consequence:** the adapter contract already anticipates a separate
Principal reference. P8-D9 supplies the semantics that `principalFor()` must
return: a Principal, not the Vendor's account.

### 6.6 The strongest existing "WP user = business owner" assumption

| Fact | Evidence |
|---|---|
| A REST handler defaults `vendor_id` to `synergy_get_current_user_id()` and treats "`vendor_id` equals the current user id" as "this is your own vendor data", allowing an admin override. | `src/RepresentativeRestController.php:146-152` |
| The same handler obtains a vendor object by that id (`synergy()->vendor->get( $vendor_id )`). | `src/RepresentativeRestController.php:92-93, 378-379` |

This is exactly the assumption P8-D9 forbids: the authenticated WordPress
account is treated as the business owner.

### 6.7 Observed legacy inconsistency (recorded, not fixed)

`synergy_get_current_user_id()`, `synergya_admin_menu_capability()` and the
`synergy()` container accessor are **referenced** in
`src/RepresentativeRestController.php` but are **not defined anywhere in
this plugin** (verified by full-source search, excluding `vendor/` and
`node_modules/`).

- These code paths therefore cannot execute successfully in a clean install
  of this plugin alone.
- They are recorded here as an **observation for a future corrective
  scope**. Nothing was changed in this mission, and this observation is not
  a decision.

## 7. Security and audit requirements

### 7.1 Required security properties (normative for any future implementation)

| # | Property |
|---|---|
| S1 | Every Principal-scoped operation must **resolve and validate the Principal server-side**. |
| S2 | A user must **never** gain access merely by holding a generic capability such as `synergyAgent`. |
| S3 | Delegated access must be **scoped to the relevant Principal**. |
| S4 | A **revoked delegation must no longer authorize new requests** (no cached grants, no "valid until next login"). |
| S5 | Users must **not** be able to elevate their own permissions through delegation (no self-grant, no scope widening, no privilege escalation on onward grant). |
| S6 | **Cross-Principal access is denied by default.** |
| S7 | Administrative actions must be **attributable to the actual authenticated actor**. |
| S8 | **Ownership must never be inferred solely from the current WordPress administrator.** |
| S9 | Failure to resolve a Principal, a grant, or an ownership record **fails closed** — never "allow because authenticated". |
| S10 | A Principal whose provider identity becomes invalid must not be silently re-bound to a different Principal. |

### 7.2 Audit events a future implementation should consider

Candidates only — **no event schema, storage or delivery is approved**.

| Event | Minimum payload (proposal) |
|---|---|
| Principal created / archived | principal id, type, origin, actor, timestamp |
| Administrator grant created | principal id, account id, granted operations, delegator, timestamp |
| Administrator grant changed | principal id, account id, before/after scope, actor, timestamp |
| Administrator grant revoked | principal id, account id, actor, timestamp, reason |
| Delegation refused (scope/privilege/self-grant) | principal id, actor, attempted target, reason |
| Principal-scoped operation executed | principal id, operation, **acting account**, resource id, result |
| Provider Vendor ↔ Principal binding created / invalidated | principal id, provider id, vendor reference, actor/trigger, timestamp |
| Cross-Principal access denied | actor, requested principal, resource, endpoint, timestamp |

Retention, immutability and export requirements are **not** decided here.

## 8. Migration and backward-compatibility risks

| # | Risk | Why it is material | Mitigation direction (proposal only) |
|---|---|---|---|
| R1 | **Every agreement/attribution/commission record stores a WP user id as the vendor.** | Existing rows cannot be re-interpreted as Principal ids without a mapping. | Introduce an explicit Principal↔legacy-vendor-account mapping; keep legacy records readable as-is; never rewrite historical money. |
| R2 | **Agreement `post_author` = vendor WP id.** | `post_author` is also a WP user reference; changing its meaning silently would corrupt queries and permissions. | Treat `post_author` as a legacy technical field; add Principal reference as additive metadata, not a rewrite. |
| R3 | **Financial beneficiary references.** | Ledger entries already exist with user-id references. | Keep historical references immutable; map to Principal only for new postings, subject to an owner decision. |
| R4 | **Single-vendor Principal has no record today.** | No `owner`/`principal` option, meta or table exists (verified). | Define the record and its creation policy first (§10-Q7) before any code. |
| R5 | **`manage_options` is the current admin gate everywhere.** | P8-D9 forbids "administrator ⇒ unrestricted". | Introduce an authorization policy layer; do **not** replace `manage_options` opportunistically in unrelated code. |
| R6 | **`synergyAgent` is used as a vendor/rep proxy.** | It is held by Representatives **and** Administrators and never by Dokan `seller`. | Never migrate it into a Principal signal; resolve identity separately (P8-D7). |
| R7 | **Marketer hierarchy is not Principal-rooted.** | `sma_marketer_hierarchy` permits a Marketer as parent (depth 1..8), so supervision may not reach a Principal at all. | Make Principal scope explicit on the relationship, not inferred from hierarchy depth. |
| R8 | **`C82-DEF-1` removes the vendor-of-record signal.** | `permittedSellerRoles()` evaluates empty in production, so the legacy ownership rule is already broken. | Do not build Principal resolution on it; fix separately with its own authorization. |
| R9 | **WordPress admin account turnover.** | The single-vendor Principal must survive admin deletion/replacement. | Store ownership on the Principal record; grants reference accounts and may be re-issued. |
| R10 | **Storage decision.** | The commercial layer forbids new tables without authorization; the financial layer already has versioned tables. | Require an explicit owner decision on Principal storage before implementation. |
| R11 | **Provider Vendor deactivation.** | A `provider_vendor` Principal may lose its provider identity. | Deny vendor-scoped access and preserve records; never re-bind automatically. **Annotated 2026-11-22 (BIZ-D020):** Dokan disable/re-enable and Vendor deactivate/reactivate preserve the Vendor Principal, Offers and history and require identity revalidation before access is restored; no automatic re-binding. Revalidation mechanics: OPEN-22. |
| R12 | **No migration execution is authorized today.** | The commercial gateway states this explicitly. | Any schema/migration work needs its own authorized milestone. |

## 9. Impact on the corrected Phase 8.2 and on participant relationships

### 9.1 Corrections to the 8.2 proposal

| 8.2 element | Required correction |
|---|---|
| "Principal = System Administrator" (single-vendor) | Amended: Principal = the standalone single-vendor Principal; the System Administrator **administers** it. |
| AC-5 | Amended: the Principal resolves to the standalone record, not to the administrator account. |
| AC-7 | Unchanged in spirit, clarified: the adapter maps a valid Vendor to a **Principal reference**. |
| Principal visibility for Representatives/Marketers | Clarified: they see the **Principal** (business identity), never "the current WordPress administrator". |
| Scope boundary | Explicit: corrected 8.2 is **read-only** and must **not** grow into a Principal-administration or delegation-management interface. |

### 9.2 Representative relationships

- A Representative belongs to a **Principal**, not to an administrator account.
- Changing the administrator does not change which Principal a
  Representative belongs to.
- A Representative's agreement status is derived from the Principal's
  records; a delegation revocation cannot alter or void it.

### 9.3 Marketer relationships

- A Marketer belongs to a **Principal** through their supervising
  Representative.
- The supervising-Representative link is the authority for Marketer
  visibility; the Principal is the authority for business ownership.
- Where hierarchy does not reach a Representative, the relationship must be
  denied (fail closed) rather than inferred (see R7).

### 9.4 What corrected 8.2 must show

A Representative/Marketer portal may display **Principal context** (business
identity) and their own agreements/supervision. It must **not** display
administrator grants, delegation controls, or any Principal-management
action. Those belong to a separate, explicitly authorized surface (not
planned here).

## 10. Open questions and owner decisions

### 10.1 Open questions (recorded, not decided)

| # | Question | Consequence if unresolved |
|---|---|---|
| Q1 | Can a Principal have **multiple** authorized administrators? | Determines grant cardinality and revocation semantics. |
| Q2 | **Which** Principal-level operations are delegable? | Determines the permission taxonomy and the delegation UI surface. |
| Q3 | Can an administrator **delegate onward**, or is delegation non-transferable? | Determines chain-of-trust and escalation controls. |
| Q4 | Does the System Administrator retain **global emergency access**? | Determines break-glass behaviour and audit requirements. |
| Q5 | What happens when the **initial administrator account** is missing or deleted? | Determines recovery/ownership-continuity policy. |
| Q6 | Exact relationship between the Principal record and existing **agreement/financial** records | Determines migration strategy and historical read semantics. |
| Q7 | Does a **Vendor Principal** use provider-native administrator management only, or is Synergy-side delegation required later? | Determines whether a second delegation model is ever built. |
| Q8 | Principal **storage** shape and creation policy (post type / meta / table / option; automatic vs explicit) | Blocks any implementation. |

### 10.2 Owner decisions required before implementation

Numbered **DP-1…DP-8** to avoid colliding with the corrected-8.2 decision
list D1–D10 in [p82-scope-correction.md](p82-scope-correction.md) §11.

| ID | Decision |
|---|---|
| DP-1 | Approve the Principal storage shape and creation policy (Q8). |
| DP-2 | Approve grant cardinality and re-delegation policy (Q1, Q3). |
| DP-3 | Approve the delegable operation catalogue (Q2). |
| DP-4 | Approve emergency-access policy for the System Administrator (Q4). |
| DP-5 | Approve the missing/deleted-administrator recovery policy (Q5). |
| DP-6 | Approve the Principal↔legacy-record migration strategy (Q6, R1–R3). |
| DP-7 | Approve whether Vendor Principals ever use Synergy-side delegation (Q7). |
| DP-8 | Authorize the implementation milestone itself (separate from this record). |

### 10.3 Resolution notes (2026-11-28, Phase 8.2 scope)

The owner approved the Phase 8.2 Principal decisions `P-01…P-08`
([p82-principal-decisions.md](p82-principal-decisions.md)). They resolve only the
following DP items, to the extent Phase 8.2 needs; nothing here authorizes a
general delegation or organization system.

| DP | Status | Resolution |
|---|---|---|
| DP-1 | **RESOLVED — P-01/P-02** | Durable Core-owned Principal table; P0 created by a controlled installation/migration pass; exactly one active P0 per site enforced by lifecycle + `active_scope` unique index. |
| DP-2 | **PARTIALLY RESOLVED — P-04/P-07/P-08** | Explicit Administrator association, audited first-association claim and revocation are implemented. Onward re-delegation and scope-widening policy remain **OPEN / NOT approved**. |
| DP-3 | **NOT RESOLVED (by design)** | No general delegable-operation catalogue. Phase 8.2 uses the fixed `grant`/`revoke`/`context`/`claim` operations only. |
| DP-4 | **NOT RESOLVED (by design)** | No emergency-access policy for the System Administrator. |
| DP-5 | **NOT RESOLVED (by design)** | No missing/deleted-administrator recovery policy. |
| DP-6 | **RESOLVED — P-06** | Deterministic, idempotent legacy mapping recorded as separate evidence; ambiguous records reported, never guessed; historical records never rewritten. |
| DP-7 | **RESOLVED for Phase 8.2 — P-03** | Vendor Principals use provider-native management; **no** Synergy-side Vendor delegation is built in 8.2. |
| DP-8 | **SATISFIED (scope-limited)** | The Phase 8.2 Principal implementation was authorized by the owner for this mission; no Phase 8.3+ work is authorized. |

## 11. Authorization boundary

This record does **not** authorize:

- creating a Principal entity, table, post type, meta key or option;
- implementing grants, delegation, revocation or audit storage;
- changing roles, capabilities, or `manage_options` usage;
- migrating or rewriting any commercial or financial record;
- changing the corrected 8.2 scope into administration/delegation work;
- starting Phase 8.3;
- implementing any provider adapter or additional provider.

## 12. References

- [DECISIONS.md](./DECISIONS.md) — P8-D7, P8-D8, P8-D9 and annotations.
- [p8-d10-principal-cardinality.md](p8-d10-principal-cardinality.md) — single-vendor Principal cardinality (P8-D10).
- [p82-final-proposal.md](p82-final-proposal.md) — consolidated Phase 8.2 proposal (proposal only).
- [ARCHITECTURE.md](../architecture/ARCHITECTURE.md) — ownership / administration / delegation separation.
- [p82-scope-correction.md](p82-scope-correction.md) — corrected 8.2 proposal and annotations.
- [p8-scope-proposal.md](p8-scope-proposal.md) — Phase 8 consolidated scope.
- [PROJECT_STATUS.md](../PROJECT_STATUS.md) — status and authorization boundaries.
- [QA_EVIDENCE.md](../testing/QA_EVIDENCE.md) — evidence boundaries.
- [GOVERNANCE.md](../governance/GOVERNANCE.md) — owner-approval gates.
