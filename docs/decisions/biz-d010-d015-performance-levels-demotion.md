# BIZ-D010…BIZ-D015 — Performance, levels, promotion and demotion

> **Status:** Accepted (owner-approved business decisions supplied with the
> 2026-11-21 consolidation mission).
> **Approval date:** not stated in the supplied register. Recorded
> 2026-11-21.
> **Implementation authorization:** NONE.
> **Important boundary:** this record fixes the **policy shape** only. The
> numerical criteria, weights, formulas and thresholds are **OPEN** and are
> not approved by these decisions.

---

## BIZ-D010 — Representative demotion may be Administrator-approved or automatic, according to the policy selected by the Administrator

- **Status:** Accepted.
- **Approval date:** not stated in the supplied register (recorded
  2026-11-21).

### Context

Representatives have levels (BIZ-D014). Demotion from a level needs a defined
policy mode. Earlier proposals assumed Administrator-only demotion.

### Decision

Representative demotion may be either:

- **Administrator-approved**, or
- **automatic**, according to the **policy selected by the Administrator**.

The Administrator selects the applicable mode; both modes are approved
possibilities.

### Consequences

- The demotion policy is configurable at the Administrator level.
- An automatic mode must be deterministic and auditable.
- An Administrator-approved mode requires an explicit approval record.
- The exact criteria that trigger demotion remain OPEN (see below).
- Demotion does not rewrite historical performance or financial claims
  (BIZ-D019).

### Security and authorization implications

- Policy configuration is an Administrator-authorized operation.
- Automatic demotion must not be triggered by an unauthenticated or
  unauthorized actor.
- Every demotion event is attributable (actor or policy rule).

### Related decisions and documents

- BIZ-D011, BIZ-D012, BIZ-D014.
- [docs/domain/representatives.md](../domain/representatives.md).

### Supersession history

- **Supersedes** the earlier proposal-level assumption that Representative
  demotion is Administrator-only. The current rule allows both modes.

---

## BIZ-D011 — Marketer demotion is automatic; the Administrator may suspend the process or grant a remediation period

- **Status:** Accepted.
- **Approval date:** not stated in the supplied register (recorded
  2026-11-21).

### Context

Marketer levels (BIZ-D015) need a demotion policy. Earlier proposals assumed a
manual Administrator decision per demotion.

### Decision

Marketer demotion is **automatic**. The Administrator may:

- **suspend** the demotion process, or
- **grant a remediation period**.

### Consequences

- Demotion is rule-driven, not a discretionary per-case Administrator decision.
- Administrator intervention is an exception mechanism (suspend / remediate),
  not the default path.
- The exact automatic criteria and the length of a remediation period remain
  OPEN.
- A suspended or remediated demotion must be recorded with actor, time and
  reason.
- Demotion does not terminate the Marketer agreement (BIZ-D013) and does not
  rewrite historical records (BIZ-D019).

### Security and authorization implications

- Only an authorized Administrator may suspend or grant remediation.
- The automatic rule must be deterministic and auditable.
- Intervention must not be silently reversible after the fact without a
  recorded decision.

### Related decisions and documents

- BIZ-D010, BIZ-D012, BIZ-D013, BIZ-D015.
- [docs/domain/marketers.md](../domain/marketers.md).

### Supersession history

- **Supersedes** the earlier proposal-level assumption that Marketer demotion
  is a manual Administrator decision. The current rule is automatic demotion
  with Administrator suspend/remediation.

---

## BIZ-D012 — Marketers do not have an independent appeal right against their performance calculation or automatic demotion

- **Status:** Accepted.
- **Approval date:** not stated in the supplied register (recorded
  2026-11-21).

### Context

Earlier proposals gave Marketers an independent appeal right. The owner has
decided otherwise.

### Decision

Marketers have **no independent appeal right** against:

- their performance calculation, or
- an automatic demotion.

### Consequences

- No Marketer-initiated appeal workflow is part of the approved model.
- The Administrator's suspend/remediation power (BIZ-D011) remains the
  exception mechanism.
- A Marketer may still raise a dispute through whatever general support channel
  exists, but that is not an approved appeal right against the calculation or
  demotion.
- This decision does not remove any statutory or platform-level right that
  exists outside this business model.

> **Clarification (2026-11-22, BIZ-D022):** this decision excludes an
> independent appeal only against **level calculation or automatic demotion**.
> It does **not** remove the separate **suspension appeal** recorded in
> BIZ-D022 (Representative responds; Administrator only for serious unresolved
> disputes). The two must not be conflated.

### Security and authorization implications

- No authorization path may be created that treats a Marketer appeal as a
  blocker to an automatic demotion.
- Administrator intervention remains explicitly authorized and auditable.

### Related decisions and documents

- BIZ-D011.
- [docs/domain/marketers.md](../domain/marketers.md).

### Supersession history

- **Supersedes** the earlier proposal-level Marketer appeal right. That
  proposal was not a formal decision record; the current rule is BIZ-D012.

---

## BIZ-D013 — Marketer suspension does not terminate the Marketer agreement automatically

- **Status:** Accepted.
- **Approval date:** not stated in the supplied register (recorded
  2026-11-21).

### Context

Suspension and termination are different lifecycle events. Conflating them
would silently end a contract.

### Decision

Marketer **suspension does not automatically terminate** the Marketer
agreement. Suspension is a distinct state; termination requires its own
decision/process.

### Consequences

- A suspended Marketer retains the agreement record; activity is restricted,
  not contractually ended.
- Reactivation is possible without recreating the agreement.
- Termination is a separate lifecycle action with its own authorization.
- Historical records remain intact (BIZ-D019).
- The exact suspension/reactivation procedure remains OPEN where not already
  specified.

### Security and authorization implications

- Suspension must not be implemented as a soft delete of the agreement.
- Access revocation on suspension is immediate for the suspended scope, but the
  agreement record persists.
- Only an authorized actor may terminate.

### Related decisions and documents

- BIZ-D011, BIZ-D019.
- [docs/domain/marketers.md](../domain/marketers.md),
  [docs/domain/portal-and-authorization.md](../domain/portal-and-authorization.md).

### Supersession history

- New decision; it separates suspension from termination.

---

## BIZ-D014 — Representative levels: Basic, Senior, Elite

- **Status:** Accepted (level structure). Numerical criteria **OPEN**.
- **Approval date:** not stated in the supplied register (recorded
  2026-11-21).

### Context

Representatives need a level structure for performance recognition and bonus
eligibility.

### Decision

The approved Representative levels are:

1. **Basic**
2. **Senior**
3. **Elite**

The **criteria, weights, evaluation periods and thresholds** that move a
Representative between levels are **not approved** by this decision. They
remain OPEN.

### Consequences

- The level vocabulary is fixed.
- The level is global to the Representative (not per Principal), while
  Principal-specific evaluations remain confidential to that relationship.
- Promotion/demotion policy modes are governed by BIZ-D010.
- No formula or threshold may be presented as approved until separately
  decided.

### Security and authorization implications

- Level changes are attributable.
- Principal-specific evaluation data is not exposed to other Principals or
  unrelated Representatives.

### Related decisions and documents

- BIZ-D010, BIZ-D015.
- [docs/domain/representatives.md](../domain/representatives.md).
- Open register: [docs/decisions/open-decisions.md](open-decisions.md).

### Supersession history

- New decision. It fixes the level names only; it does not approve any
  evaluation formula.

---

## BIZ-D015 — Marketer levels: Basic, Silver, Gold, Elite

- **Status:** Accepted (level structure). Numerical criteria **OPEN**.
- **Approval date:** not stated in the supplied register (recorded
  2026-11-21).

### Context

Marketers need a level structure for performance recognition and bonus
eligibility.

### Decision

The approved Marketer levels are:

1. **Basic**
2. **Silver**
3. **Gold**
4. **Elite**

The **criteria, weights, evaluation periods and thresholds** that move a
Marketer between levels are **not approved** by this decision. They remain
OPEN.

### Consequences

- The level vocabulary is fixed.
- Automatic demotion is governed by BIZ-D011; no appeal right exists
  (BIZ-D012).
- No formula or threshold may be presented as approved until separately
  decided.
- Historical level/evaluation records are preserved.

### Security and authorization implications

- Level changes are attributable.
- Marketer evaluation data is scoped to the Marketer and the supervising
  Representative; confidential financial detail is not exposed (BIZ-D009).

### Related decisions and documents

- BIZ-D010, BIZ-D011, BIZ-D012, BIZ-D014.
- [docs/domain/marketers.md](../domain/marketers.md).
- Open register: [docs/decisions/open-decisions.md](open-decisions.md).

### Supersession history

- New decision. It fixes the level names only; it does not approve any
  evaluation formula.

---

## Cross-references

- Decision index: [DECISIONS.md](./DECISIONS.md).
- Open decisions: [docs/decisions/open-decisions.md](open-decisions.md).
- Goals and bonuses: [docs/domain/bonuses-and-goals.md](../domain/bonuses-and-goals.md).
