# BIZ-D006…BIZ-D009 — Marketer transfer between Representatives

> **Status:** Accepted (owner-approved business decisions supplied with the
> 2026-11-21 consolidation mission).
> **Approval date:** not stated in the supplied register. Recorded
> 2026-11-21.
> **Implementation authorization:** NONE.
> **Correction notice:** these decisions replace earlier **proposal-level**
> requirements. They do not rewrite any formal decision record; they state the
> current effective rule.

A Marketer has one active Representative (BIZ-D002). Transfer is the
controlled move of that active relationship from a previous Representative to
a new Representative. These four decisions define the approval, settlement and
information boundaries of a transfer.

---

## BIZ-D006 — Transfer requires approval from the Marketer, the previous Representative and the new Representative

- **Status:** Accepted.
- **Approval date:** not stated in the supplied register (recorded
  2026-11-21).

### Context

A transfer changes the Marketer's organisational and contractual attachment
(BIZ-D004). All three affected parties must consent.

### Decision

A Marketer transfer requires approval from **all three** of:

1. the Marketer;
2. the previous Representative;
3. the new Representative.

### Consequences

- A transfer cannot be imposed unilaterally by any one party.
- The approval state must be recorded per party (who approved, when).
- A transfer is not effective until all three approvals exist.
- The exact approval UI/workflow is a technical design matter, not a business
  approval (see open register for execution details).

### Security and authorization implications

- Each approval is attributable to the acting account.
- A party cannot approve on behalf of another party.
- The transfer operation is server-side authorized; hiding a control is not an
  authorization boundary.

### Related decisions and documents

- BIZ-D002, BIZ-D004, BIZ-D007, BIZ-D008, BIZ-D009.
- [docs/domain/marketers.md](../domain/marketers.md).

### Supersession history

- New decision. It makes explicit the three-party consent rule that earlier
  proposals left implicit.

---

## BIZ-D007 — Administrator approval is NOT required for a Marketer transfer

- **Status:** Accepted.
- **Approval date:** not stated in the supplied register (recorded
  2026-11-21).

### Context

Earlier proposals required an Administrator to approve a Marketer transfer.
The owner has changed that rule.

### Decision

**Administrator approval is not required** for a Marketer transfer. The
three-party consent in BIZ-D006 is sufficient.

### Consequences

- Transfers can complete without an Administrator gate.
- The Administrator retains whatever oversight is separately approved for
  performance, suspension or remediation; transfer itself is not an
  Administrator-approval step.
- An Administrator must not be inserted as a hidden fourth approver.

### Security and authorization implications

- The transfer endpoint must not require `manage_options`.
- Administrator access, if used for oversight, is a separate, explicitly
  authorized operation — not part of the transfer approval chain.

### Related decisions and documents

- BIZ-D006, BIZ-D008.
- [docs/domain/marketers.md](../domain/marketers.md).

### Supersession history

- **Supersedes** the earlier proposal-level requirement that a Marketer
  transfer needs Administrator approval. That proposal was not a formal
  decision record; the current rule is BIZ-D007.

---

## BIZ-D008 — Full financial settlement with the previous Representative is NOT a prerequisite for transfer

- **Status:** Accepted.
- **Approval date:** not stated in the supplied register (recorded
  2026-11-21).

### Context

Earlier proposals blocked a transfer until all financial claims with the
previous Representative were settled. That would couple an organisational move
to a settlement lifecycle the MVP does not otherwise require.

### Decision

**Full financial settlement with the previous Representative is not a
prerequisite** for a Marketer transfer. Previous claims remain **independent
and preserved**.

### Consequences

- A transfer may proceed while prior claims are still open.
- The previous Representative's claims are not extinguished, assigned or
  rewritten by the transfer.
- The new Representative does not inherit the previous Representative's
  financial claims.
- Settlement remains a separate process; it is not a transfer gate.

### Security and authorization implications

- No financial-balance check may be used to block a transfer.
- Financial records are immutable with respect to the transfer (BIZ-D019).
- The new Representative must not gain access to the previous Representative's
  confidential financial details (BIZ-D009).

### Related decisions and documents

- BIZ-D006, BIZ-D007, BIZ-D009, BIZ-D019.
- [docs/domain/marketers.md](../domain/marketers.md),
  [docs/domain/attribution-and-commissions.md](../domain/attribution-and-commissions.md).

### Supersession history

- **Supersedes** the earlier proposal-level requirement that full settlement
  precede a transfer. That proposal was not a formal decision record; the
  current rule is BIZ-D008.

---

## BIZ-D009 — The new Representative may view the Marketer's previous performance summary and level, but not confidential financial details

- **Status:** Accepted.
- **Approval date:** not stated in the supplied register (recorded
  2026-11-21).

### Context

A new Representative needs enough context to manage the Marketer, without
receiving the previous Representative's confidential commercial data.

### Decision

The new Representative may view:

- the Marketer's **previous performance summary**;
- the Marketer's **level**.

The new Representative may **not** view confidential financial details from
the previous Representative relationship (for example amounts, balances,
settlement history or other Principal/Representative-confidential figures).

### Consequences

- The transfer payload must be a **scoped summary**, not the raw previous
  relationship records.
- The previous Representative's financial confidentiality survives the
  transfer.
- The Marketer's own level and performance history remain available to the
  parties entitled to them.
- The exact summary fields are a technical design matter constrained by this
  decision; they must exclude confidential financial detail.

### Security and authorization implications

- The summary is server-side filtered; a UI that hides fields is not
  sufficient.
- Cross-Representative financial access is denied.
- The previous Representative's data is not transferred as ownership.

### Related decisions and documents

- BIZ-D006, BIZ-D008, BIZ-D019.
- P8-D3 (read-only financial visibility) and the corrected-8.2 financial
  boundary.
- [docs/domain/marketers.md](../domain/marketers.md),
  [docs/domain/attribution-and-commissions.md](../domain/attribution-and-commissions.md).

### Supersession history

- New decision. It resolves the information boundary that earlier proposals
  left unspecified.

---

## Cross-references

- Decision index: [DECISIONS.md](./DECISIONS.md).
- Open decisions: [docs/decisions/open-decisions.md](open-decisions.md).
- Marketer model: [biz-d001-d005-principal-representative-marketer-model.md](biz-d001-d005-principal-representative-marketer-model.md).
