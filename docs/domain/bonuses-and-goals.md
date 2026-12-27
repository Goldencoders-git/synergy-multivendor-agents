# Goals, Activities, Bonuses and Rewards — Domain Specification

> **Status:** Current approved business specification for activity reporting,
> goals, performance-evaluation inputs, bonuses and rewards.
> **Implementation authorization:** NONE.
> **Critical open item:** the **Representative-to-Marketer task workflow is NOT
> decided**. It is recorded as OPEN-08 and must not be invented, implemented or
> presented as approved.
> **Related:** [DECISIONS.md](../decisions/DECISIONS.md),
> [open-decisions.md](../decisions/open-decisions.md),
> [representatives.md](representatives.md), [marketers.md](marketers.md).

## 1. Representative-defined Marketer goals

- A Representative may define goals for their Marketers.
- Goals are scoped to the Representative–Marketer relationship.
- Goal definition is a Representative responsibility; the exact authoring UI
  and limits are **OPEN** where not stated here.
- A Marketer can see progress but **cannot edit goals**.

## 2. Multiple simultaneous goals

- A Marketer may have **multiple simultaneous goals**.
- Each goal has its own target, period, type and status.
- Goals must not be silently merged or overwritten.
- The exact limit and conflict rules are **OPEN**.

## 3. Goal periods

Goals may be defined for **daily, weekly or monthly** periods.

- The period boundaries and timezone rules are **OPEN** where not already
  governed by the platform.
- A goal belongs to a specific period; it is not retroactively applied to a
  different period without an explicit, recorded change.

## 4. Goal types

The approved goal types include:

- sales;
- customers;
- orders;
- visits;
- follow-ups.

The exact target units and calculation method for each type are **OPEN**; they
must not be presented as approved formulas.

## 5. Goal modification during an active period

- A goal may be modified during an active period only through an explicit,
  recorded change.
- The history must preserve the **old value, new value, timestamp, actor and
  reason**.
- A modification must not erase the original goal from the historical record.
- The exact authorization for modifying a goal mid-period (Representative only,
  or Administrator too) is **OPEN** where not stated.

## 6. Impact of goal changes on Representative evaluation

- A goal change may affect the Representative's evaluation of the Marketer.
- The evaluation must use the goal version in force for the period, or an
  explicitly recorded policy for mid-period changes.
- Approved goal changes may affect Representative performance scoring as
  specified by the Administrator-configured criteria (BIZ-D025).
- The exact policy for mid-period changes is **OPEN**; do not assume one.

## 7. Activity reporting

- Online and Offline Marketers can record **approved activity outcomes**
  (BIZ-D025).
- A Marketer may edit their own reports **until Representative review**.
- After review, corrections must preserve history through a **new version or
  correction request**.
- Activity records are scoped to the Marketer/Representative relationship and
  must not leak across Representatives or Principals.
- The exact activity-field vocabulary and correction-version mechanics remain
  **OPEN-23**.

## 8. Marketer progress and assessments

- A Marketer sees their own progress against their goals.
- The supervising Representative sees the Marketer's progress within their
  relationship.
- Progress reporting must not expose another Representative's confidential
  data (BIZ-D009).
- Representative assessments are **managerial feedback**, not automatic
  commission or termination changes (BIZ-D025).
- A Marketer can see and **respond to their assessment**.
- Ordinary assessment disputes are handled by the **Representative**;
  Administrator intervention is reserved for the approved escalation path.
- The exact reporting cadence and assessment fields are **OPEN**.

## 9. Administrator-configurable evaluation weights

- Evaluation weights are **Administrator-configurable**.
- The exact weight set, defaults and change procedure are **OPEN** (OPEN-01,
  OPEN-02, OPEN-03).
- Changing weights must be attributable and must not silently rewrite past
  evaluations.
- Weights may reflect collaboration volume and duration for Representative
  evaluation (BIZ-D023).

## 10. Bonus types

The domain recognises **cash** and **non-cash** rewards, and conditional
bonuses. The exact catalogue of bonus types is **OPEN**; do not treat this list
as an exhaustive approved taxonomy.

## 11. Bonus setter and funding responsibility

The approved setter/funding matrix is (BIZ-D026):

| Setter | May set bonuses for | Pays/delivers the bonus |
|---|---|---|
| Representative | Their own Marketers, within the approved scope | The Representative |
| Principal | A Marketer within its own collaboration | The Principal |
| Principal | A Representative within its collaboration | The Principal |
| Administrator | Representatives, **not directly Marketers** | The Administrator |

- The party that **sets** a bonus is responsible for **paying or delivering**
  it.
- A bonus must not create a financial claim that contradicts the existing
  financial contracts or rewrites history (BIZ-D019).
- Administrator oversight and payment-stop authority details remain **OPEN**
  (OPEN-06).

## 12. Cash and non-cash rewards

- Cash rewards follow the existing financial/settlement contracts; no new
  accounting mapping is approved here.
- Non-cash rewards are recognised as a concept; their delivery, tracking and
  confirmation details are **OPEN** (OPEN-07).

## 13. Conditional bonuses and evidence

- A bonus may be conditional on defined evidence or fulfilment.
- Conditions must be explicit, recorded and auditable.
- Conditions, evidence, eligibility confirmation, setter, delivery/payment
  status and audit history are recorded (BIZ-D026).
- Fulfillment evidence and **final setter confirmation** are required.
- The exact condition vocabulary and verification rules are **OPEN**.

## 14. Earned-bonus protection and future changes

- Once a condition is fulfilled, the setter **cannot unilaterally cancel or
  reduce** the earned bonus (BIZ-D026).
- Future bonus conditions can be changed with history preserved.
- A change must not erase an earned bonus or rewrite its financial record.
- Recipient visibility is limited to the recipient's **own** bonuses.

## 15. Payment and delivery status

- A bonus has a status covering award, fulfilment/verification, payment/
  delivery and closure.
- Status changes are recorded and auditable.
- The exact status vocabulary is **OPEN**; do not invent a closed vocabulary
  here.
- Cash payment status follows the financial contracts; non-cash delivery status
  is **OPEN** (OPEN-07).

## 16. Disputes and Administrator oversight

- Disputes and Administrator oversight are recognised.
- The exact dispute process, escalation path, evidence rules and Administrator
  intervention/payment-stop boundaries are **OPEN** (OPEN-06).
- Marketers have no independent appeal right against performance calculation or
  automatic demotion (BIZ-D012); that does not by itself define a bonus-dispute
  process, and it does not remove the separate Marketer suspension appeal
  (BIZ-D022).

## 17. Representative-to-Marketer task workflow — OPEN

**No task workflow is approved.** It is not decided:

- whether Representatives assign tasks to Marketers;
- how tasks are defined, accepted, tracked or completed;
- how task completion affects goals, evaluation or bonuses;
- what evidence is required.

This is recorded as **OPEN-08**. Do not implement or document a workflow as if
it were approved.

## 18. Boundaries and non-goals

- This document does not authorize code, schema, migration, endpoint or UI.
- It does not approve numerical criteria, weights, formulas or thresholds.
- It does not approve the task workflow.
- It does not authorize Phase 8.2 or any implementation phase.

## 19. Related documents

- [BIZ-D010…D015](../decisions/biz-d010-d015-performance-levels-demotion.md),
  [BIZ-D020…D027](../decisions/biz-d020-d027-business-operations.md),
  [BIZ-D019](../decisions/biz-d019-historical-integrity.md).
- [representatives.md](representatives.md), [marketers.md](marketers.md),
  [attribution-and-commissions.md](attribution-and-commissions.md).
- [open-decisions.md](../decisions/open-decisions.md).
