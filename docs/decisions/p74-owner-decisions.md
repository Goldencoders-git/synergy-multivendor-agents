# P7.4 Owner Decisions — Approved Decision Record & Phase-Report Section

Phase: P7.4 (Approval, Payment & Reconciliation)
Recorded: 2026-11-15
Authority: explicit owner instruction (2026-11-15), recorded verbatim below.
Governance: `docs/testing/test-matrix.md` — "Boundary edits … MUST NOT appear
without an explicit owner decision in the phase report" (settlement row) and
"… MUST NOT change without an explicit owner decision recorded in the phase
report" (attribution/commission row). This document IS that recorded owner
decision for the two approved items.

This record SUPERSEDES the earlier classification (P7.4 reconciliation
sub-mission report, §3) of these two items as "implementation choices /
unresolved owner decisions". The prior report honestly noted no decision
document existed; the owner has now supplied the decisions, and they are
recorded here as owner-approved — not as implementation assumptions.

---

## Decision P74-D1 (owner-approved): maximum payment attempts

`MAX_PAYMENT_ATTEMPTS = 3` is APPROVED, subject to these MANDATORY conditions:

1. Only safe, permitted re-issuance attempts count.
2. Pending or unknown payment outcomes must never trigger automatic
   re-initiation.
3. If a provider reference exists, inquire about the existing payment before
   attempting re-initiation.
4. Retries must reuse the same stable idempotency key.
5. Exhaustion must fail safely without duplicate payment or posting.

### Encoding (traceability)

- Vocabulary: `src/Commercial/Settlement/SettlementVocabulary.php` —
  `const MAX_PAYMENT_ATTEMPTS = 3` (line 360).
- Enforcement: `src/Commercial/Settlement/SettlementService.php` —
  `retryPayment()` (bounded re-arm of confirmed-failure payments only, same
  idempotency key, non-concurrent under the payment lease; attempts increment
  ONLY on true re-issues) and `dispatchPaymentInternal()` (existing-record
  guard: pending/unknown refused typed; provider-ref-present payments are
  status-inquired BEFORE any re-initiation; crash-recovery re-issue re-uses
  the payment's stable key).
- Engine guarantee: the P4.6 `FinancialEngine` consumes an idempotency key
  forever on commit — a retry can reference only the ORIGINAL posting
  (`STATUS_DUPLICATED`), never a second one.
- Tests: `tests/unit/run-core-financial-p74.php` — t08 (pending never
  re-paid/retried), t10 (bounded retry, same identity), t11 (budget
  exhaustion + safe cancel), t13 (same-identity re-issue), t14
  (ref-present → inquiry first), t06/t24 (exactly ONE posting after
  duplicate dispatch).

## Decision P74-D2 (owner-approved): lifecycle vocabulary and transition policy

The P7.4 lifecycle vocabulary and transition policy are APPROVED, with this
EXPLICIT owner correction:

- `ready_for_approval → cancelled` is allowed (rejection / cancellation path).
- `paid` and `cancelled` remain TERMINAL states.
- No transition may reopen or reverse either terminal state.

### Encoding (traceability)

- Vocabulary: `src/Commercial/Settlement/SettlementVocabulary.php` —
  `batchStatuses()` (the closed 12-status list) and `batchTransitions()`
  (lines 137–150): `BATCH_READY => [BATCH_APPROVED, BATCH_CANCELLED]`
  (the approved rejection path), `BATCH_PAID => []` and
  `BATCH_CANCELLED => []` (both terminal — no reopen, no reversal).
- State machines: `src/Commercial/Settlement/SettlementService.php` — every
  batch/allocation/payment mutation validates through
  `SettlementVocabulary::canTransition()` before writing; histories are
  append-only.
- Tests: `tests/unit/run-core-financial-p73.php` t01 pins (twelve batch
  statuses; paid terminal = []; ready→approved allowed; ready→cancelled
  allowed (P7.4 rejection path); ready→paid REFUSED; six allocation states;
  eight payment states; eleven reconciliation classes) and
  `tests/unit/run-core-financial-p74.php` t01/t03/t04 (approval, rejection,
  terminality).

---

## Decision P74-D3 (owner-approved 2026-11-15): Representative Funding & Payout Accounting Correction

The owner APPROVED the full Representative funding & payout accounting
correction on 2026-11-15. The binding policies, exactly as approved:

1. **Rep-funded registration posting shape.** A registration of a
   payer=representative commission obligation posts
   `debit beneficiary_payable` (representative subledger, ref
   payer_rep) / `credit beneficiary_payable` (receiving beneficiary
   subledger) — unchanged from the P7.2 corrective mapping.
2. **Registration funding gate.** The rep-funded registration is gated on
   the representative's authoritative POSTED balance
   (`rep_available_balance >= amount`, canonical integer minor units,
   exact equality PERMITTED). Insufficient funding is a typed,
   fail-closed refusal (`ERR_INSUFFICIENT_REP_FUNDING`): no posting, no
   status transition, the obligation stays `calculated` and recoverable.
   The authoritative balance is the posted rollup
   (Σ credit − debit over POSTED Journal lines of
   `beneficiary_payable` / representative subledger, per currency) —
   NEVER `availableForBeneficiary()` (its allocation subtraction would
   double-count the registration's own funding debit).
3. **Confirmed-success payout posting shape — SUPERSEDED prior
   assumption.** For BOTH payers (vendor and representative) a
   confirmed-success payout posts
   `debit beneficiary_payable` (beneficiary subledger) /
   `credit platform_cash`. The prior payable-to-payable credit back to
   the representative subledger is superseded. The payer identity stays
   MANDATORY (audit memo traceability + the mixed-payer dispatch
   refusal). An unsupported payer (both / unknown / malformed) is
   fail-closed refused — never a silent platform_cash charge.
4. **Funding debit stays committed after the payout.** No reimbursement
   operation and no new account exist: the representative's registration
   funding debit remains committed and the balance is restored IMPLICITLY
   through future representative earnings (the established refund/
   adjustment/increase paths). A payout to a representative-beneficiary
   is a normal platform_cash-funded payout, NOT a transfer that would
   re-credit the funder.
5. **Rep-payer refunds mirror the original funding.** The payer-aware
   refund reversal for a rep-funded obligation posts
   `debit` the receiving beneficiary payable / `credit` the ORIGINAL
   representative subledger, bounded by the remaining refundable share
   and processed at most ONCE per allocation. Vendor-payer refunds are
   unchanged (`credit platform_commission_expense`). The absent-payer
   legacy default maps to vendor; mixed/both/unknown payers are
   fail-closed refused.
6. **All rep-balance-decreasing operations share ONE lease.** The
   rep-funded registration, the representative DEBIT adjustment and the
   representative-beneficiary payout run under the SAME
   representative-scoped advisory lease
   (`sma_settle_ben_representative_<repId>`; ≤64 chars,
   `sma_settle_`+md5 fallback). Deterministic lock order: the shared
   representative lease is acquired LAST or standalone; never
   re-entrantly acquired (the dispatch path already holds it and passes
   `beneficiaryLeaseHeld = true`; inquiry/callback/reconciliation
   acquire-and-release it in try/finally). Busy/unavailable are typed,
   fail-closed refusals BEFORE any posting.
7. **Crash-recovery ordering.** The registration path detects a COMMITTED
   durable key (`sma_financial_records` records-only probe, committed
   status filtered in PHP) BEFORE the funding gate: a committed posting
   is anchored through the engine's DUPLICATED outcome (`already_registered`),
   never re-gated by its own prior commitment and never a double burn of
   funding. The adjustment path probes its content-derived key the same
   way (replay = `already_recorded`). An unanswerable probe is a typed
   `ERR_FINANCIAL_UNAVAILABLE` refusal ('funding_recovery_probe').
8. **P7.4 payment policy UNCHANGED.** `MAX_PAYMENT_ATTEMPTS = 3`;
   pending/unknown outcomes never re-initiated; provider-ref-present
   payments are status-inquired before re-initiation; terminal states
   stay terminal; `ready → cancelled` allowed (P74-D2). Nothing in this
   correction relaxes any P74-D1/D2 condition.

### Encoding (traceability)

- Vocabulary: `src/Commercial/Attribution/AttributionVocabulary.php` —
  `ERR_INSUFFICIENT_REP_FUNDING`, `ERR_REP_LEASE_BUSY`,
  `ERR_REP_LEASE_UNAVAILABLE` (typed, recoverable refusals).
- Registration gate: `src/Commercial/Attribution/CommissionService.php` —
  `registerRepFunded()` (lease → probe → gate → execute under try/finally),
  helpers `postingCurrency()` (DEFAULT currency 'IRR', exponent 2),
  `repLeaseName()`, `acquireLease()`, `releaseLease()`,
  `durableRegistrationCommitted()`, `repBalanceMinor()`,
  `compareMinor()`, `signedDecimalToMinor()`.
- Adjustment gate: `src/Commercial/Attribution/AdjustmentService.php` —
  representative DECREASE gated identically in `create()` (increase and
  every other subledger identity ungated).
- Refund mapping: `src/Commercial/Attribution/AttributionModule.php` —
  payer-aware `refundCompensationEntry()` (rep branch + absent-payer
  vendor default + both/unknown fail-closed) and `RefundService.php`
  payer context propagation into the refund engine request.
- Payout posting: `src/Commercial/Settlement/SettlementModule.php` —
  `payoutPostingEntry()` credits `platform_cash` for BOTH payers; the
  payer stays mandatory (memo traceability, fail-closed on unsupported).
- Payout lease: `src/Commercial/Settlement/SettlementService.php` —
  `finalizePaymentSuccess( $beneficiaryLeaseHeld = false )`: the dispatch
  call-sites pass `true` (they already hold the batch's beneficiary
  lease — the SAME shared representative lock); inquiry / callback /
  reconciliation paths pass `false` and acquire-release the lease inside
  the finalization (busy → typed `ERR_LEASE_BUSY`
  'representative_lease', no posting, payment stays pending_unknown).
- Engine guarantee: the P4.6 `FinancialEngine` consumes an idempotency
  key forever on commit — gate-ordering corrections never re-post.

### Tests (traceability)

- `tests/unit/run-core-financial-p72.php` — section J2:
  t87 (insufficient funding typed, no posting, balance unchanged),
  t88 (exact boundary commits; the NEXT registration reaches the GATE,
  not the lease — proves release-in-finally),
  t89 (contended shared lease typed refusal → recovery),
  t87b (unwired provider fail-closed),
  t87c (crash recovery: committed key skips the gate, anchors
  `already_registered`, never re-gated),
  t87d (rep refund restores the funding balance — read back through the
  same posted rollup),
  t51a–t51e (rep debit-adjustment gate: insufficient typed/no record,
  exact boundary, replay `already_recorded` skipping the gate, unwired
  provider fail-closed, increase never gated),
  t51/t71/t81/t85 (funding-seeded durable variants).
- `tests/unit/run-core-financial-p74.php` —
  t24 (rep-payer payout credits platform_cash — payer-unified),
  t26 (rep-beneficiary payout posting + every lease released),
  t27 (contended shared rep lease: dispatch refused typed before the
  provider, recovers after release),
  t28 (callback path finalizes with the lease acquired inside the
  finalization; busy → payment stays pending_unknown, pays after
  release),
  t25 (mixed-payer refusal retained with the rep obligation registered).

### Evidence boundary (honest scope)

- The lease/serialization tests run against the CONTRACT SIMULATOR
  (`p73-settlement-db.php`, loaded — never modified): they prove the
  gate/lease LOGIC deterministically. They are SIMULATOR EVIDENCE ONLY
  and are never presented as real multi-process MySQL proof (that tier
  remains BLOCKED by the standing environment limitation).
- Real payment provider execution remains BLOCKED / NOT EXECUTED (no
  approved provider, credentials or endpoints; the shipped adapter is
  the isolated, network-free `TestPaymentAdapter`).
- P7.5 is NOT started. Nothing in this record approves or describes
  P7.5 work.

### Description correction recorded

The pre-correction payout mapper docblock described the rep-payer payout
as a payable-to-payable transfer credited back to the representative
subledger ("the platform only funds obligations it actually owes"). That
description was superseded by P74-D3 (3)–(4) and has been corrected in
`SettlementModule::payoutOperation()` — the representative's registration
funding debit is NOT reimbursed by the payout, and no rep→platform
reimbursement debt is created or settled by it (the balance is restored
by future earnings).

---


## Decision P74-D4 (owner-approved 2026-11-16): Representative lease extends to Representative-debiting refunds

The owner approved extending the SHARED Representative-scoped advisory
lease (`sma_settle_ben_representative_<repId>`) to refund operations
whenever a refund posting debits a `beneficiary_payable` subledger of
type `representative`. This is a SERIALIZATION and balance-integrity
correction ONLY — it redefines NO financial semantics.

### Decision content (binding)

1. For a registered-obligation refund whose posting would debit the
   Representative subledger (the obligation's beneficiary identity),
   the operation runs under BOTH leases: the established
   per-obligation allocation lease FIRST, the shared Representative
   lease SECOND, acquired on the SAME durable session
   (`GET_LOCK(?, 0)`, non-blocking; one session holds both named
   locks). The attribution engine produces only affiliate/marketer
   beneficiary kinds today, so this surface is DEFENSIVE
   reachability (mirrors the representative-beneficiary payout).
2. Both leases are held across the relevant validation, the
   cumulative refundable guard, the durable financial execution and
   the allocation recording.
3. Release order is REVERSED (Representative lease FIRST,
   per-obligation lease SECOND), each in its own `finally` — every
   exception and early-return path releases all acquired leases.
4. A lease is never re-acquired while already held by the operation.
5. If either lease is busy or unavailable (including an unwired
   lease provider), the refund fails CLOSED with a typed recoverable
   refusal (`rep_lease_busy` / `rep_lease_unavailable`) recorded
   BEFORE any financial posting or allocation persistence.
6. NO new balance restriction is introduced: the refund posts even
   when the Representative's posted balance is insufficient. All
   existing refund financial semantics are preserved unchanged
   (payer-aware mapping, cumulative guard, exactly-once,
   absent-payer vendor default, fail-closed both/unknown,
   refund-after-payout).
7. Refunds that cannot debit the Representative subledger keep the
   established single-lease behavior; the `payer=both` split path
   (allocation-only, no posting) is untouched.

### Encoding (traceability)

- `src/Commercial/Attribution/RefundService.php` —
  `allocateRegisteredRefund()`: the beneficiary identity read is
  hoisted above the cumulative guard; the
  `FinancialJournalLine::SUBLEDGER_REPRESENTATIVE` check gates the
  shared lease acquisition (`acquireRepresentativeLease` /
  `releaseRepresentativeLease` / `repLeaseName`; constants
  `REP_LEASE_PREFIX = 'sma_settle_ben_representative_'`,
  `LEASE_RESULT_REP_BUSY = 'rep_lease_busy'`,
  `LEASE_RESULT_REP_UNAVAILABLE = 'rep_lease_unavailable'`); the
  guard → identity → engine → allocation-append span runs inside the
  body's `try` and the shared lease is released FIRST in its
  `finally`; the per-obligation lease stays released LAST by
  `processRegisteredObligation()`'s outer `finally` (the lease
  session handle is passed through as the 4th parameter).

### Tests (traceability)

- `tests/unit/run-core-financial-p72.php` — section J3:
  t90 (both leases held → success → both released),
  t91 (rep lease busy → typed refusal, no posting/allocation,
  obligation lease released, recovery after release),
  t92 (obligation lease busy precedence retained; rep lease never
  attempted — deterministic acquisition order; refund-vs-refund
  race),
  t93 (unwired provider fail-closed for rep-debiting refunds;
  non-rep refunds keep the unwired legacy behavior),
  t94 (same named lock serializes the refund against rep-funded
  registration),
  t95 (same named lock serializes the refund against the rep debit
  adjustment),
  t96 (rep lease unavailable → fail-closed, obligation lease
  released, retry proceeds),
  t97 (exception inside the lease-held execution region → both
  leases released, exactly-once retry),
  t98 (exception in the post-commit recording span → both leases
  released, replay is the idempotent `posted` read, no second
  posting),
  t99 (cumulative guard inside both leases: partial + multiple +
  exceeding refund),
  t100 (duplicate replay never double-posts),
  t101 (NO balance restriction: the refund posts beyond an
  insufficient Representative balance),
  t87e (SEEDED crash-recovery variant: sufficient nonnegative seed,
  committed funding debit before the status anchor, recovery anchors
  `already_registered`, no duplicate debit, final balance
  nonnegative).
- `tests/unit/run-core-financial-p74.php` — t29 (cross-service: a
  representative-debiting refund still posts after a
  representative-beneficiary payout commits; no balance restriction;
  every lease released).

### Evidence boundary (honest scope)

- The J3/t29 lease tests run against the CONTRACT SIMULATOR
  (`p73-settlement-db.php`, loaded — never modified): SIMULATOR
  EVIDENCE ONLY, never presented as real multi-process MySQL proof
  (that tier remains BLOCKED by the standing environment limitation).
- The refund financial semantics themselves are covered by the
  pre-existing P7.2 refund suites, which run UNCHANGED (see the P7.4
  closure gate results).


## Explicitly NOT approved at this stage

- **Representative payer-aware payout accounting** — remains UNAPPROVED and
  is under focused review (Part B of the owner's 2026-11-15 instruction).
  It must NOT be described as owner-approved.
- The payout accounting mapping (including the `payer=vendor`
  Dr `beneficiary_payable` / Cr `platform_cash` form) and the callback
  signature scheme remain implementation choices / unresolved owner
  decisions per the reconciliation sub-mission report (§3); only the two
  decisions above are owner-approved at this stage.

## P7.4 phase report — approved-decisions section

Per the phase-report governance rule, the P7.4 phase report's
owner-decision section consists of exactly this document: Decisions P74-D1
and P74-D2 above, each with its mandatory conditions, encoding references
and test evidence. No other P7.4 behavior carries owner-approved status.
