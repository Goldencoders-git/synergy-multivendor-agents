# Phase 8.3 — T3 ledger mapping (design record)

- **Status:** RECORDED DESIGN — implementation input for Phase 8.3.
- **Date:** 2026-11-29.
- **Authority:** P8-D3 (read-only own financial visibility) and the Product
  Owner authorization of 2026-11-29 to execute Phase 8.3. The owner
  prohibited asking it to repeat recorded decisions; this record therefore
  resolves the T3 technical question from the already-approved P6/P7
  records instead of inventing a new financial contract.
- **Question resolved (p8-scope-proposal §7-T3):** the exact mapping of
  "payable/paid amounts" and "settlement/payment history" to durable
  journal/settlement records, and which statuses count.
- **Non-goal:** this record does not change any Phase 6/7 financial
  contract, state vocabulary, journal entry, posting rule or settlement
  transition. It only defines read projections over records those phases
  already persist.

## 1. Audience

P8-D7 makes the Synergy My Account portal exclusive to **Representatives
and Marketers**. The vendor-facing half of P8-D3 is therefore void (Vendors
use the provider dashboard). Phase 8.3 implements the Representative /
Marketer half only.

## 2. Source-of-truth records (read-only)

| Projection | Authoritative record(s) | Read path |
|---|---|---|
| Own commissions + statuses | `sma_commission_type` posts, meta `sma_comm_party`, `sma_comm_status`, `sma_comm_amount`, `sma_comm_basis`, `sma_comm_attribution` | `CommercialGateway::listCommissionIds()` + `readCommission()` |
| Commission participation type | linked `sma_attribution_type` post `vendor` + `kind` (fallback: commission `type` / `payerVendor`) | `CommercialGateway::readAttribution()` |
| Own payable amount | `{prefix}sma_financial_journal_lines` on `beneficiary_payable`, posted `sma_financial_journal_entries` only | `SettlementService::beneficiaryBalanceMinor()` |
| Own paid amount | `sma_payment_type` posts in a confirmed-success terminal state | `CommercialGateway::listPaymentIds()` + `readPayment()` |
| Settlement history | `sma_batch_type` posts for the beneficiary | `CommercialGateway::listBatchIds()` + `readBatch()` |
| Payment history | `sma_payment_type` posts whose parent batch is visible | `CommercialGateway::listPaymentIds()` + `readPayment()` |

No other table, option, cache, provider API or computed estimate is a
source for a financial figure.

## 3. Exact mapping

### 3.1 Payable

```
payable(beneficiaryType, userId, currency)
  = Σ over POSTED journal entries of
      (credit amount − debit amount)
    where line.account_code  = 'beneficiary_payable'
      and line.subledger_type = beneficiaryType
      and line.beneficiary_ref = (string) userId
      and entry.currency = currency
```

- Read through the existing, approved
  `SettlementService::beneficiaryBalanceMinor()` (the same rollup P7.3 uses
  for availability); Phase 8.3 adds no second balance algorithm.
- Amounts are exact decimal strings rendered from signed minor units at the
  currency's ISO exponent. No float conversion, no rounding, no IRR↔IRT
  reinterpretation.
- `beneficiaryType` is the commission's attribution `kind` mapped by
  `AttributionModule::commissionSubledgerTypes()`
  (`representative` | `affiliate` | `marketer`).
- If the durable boundary cannot produce a readable balance, payable is
  `null` with status `durable_unavailable`. A zero is only reported when
  the durable rollup actually returns zero.

### 3.2 Paid

```
paid(currency)
  = Σ payment.amount
    where payment.beneficiaryType ∈ own types
      and payment.beneficiary      = userId
      and payment.state           ∈ { confirmed_success, reconciled_closed }
      and payment.batch is a visible own batch
```

- Only confirmed terminal success states count. `pending_unknown`,
  `dispatch_in_progress`, `confirmed_failure`, `retry_eligible` and
  `reconciliation_required` never contribute to "paid".
- Payment amounts are already exact decimal strings; they are summed with
  exact string arithmetic at the currency exponent.
- A batch `paid` status is displayed as history, but the amount is taken
  from the payment record (one logical payment per batch, P7.4), never
  double-counted from both batch totals and payments.

### 3.3 Settlement history

Visible batch rows are the beneficiary's own batches
(`sma_batch_beneficiary_type` + `sma_batch_beneficiary`) whose recorded
members all resolve to the authenticated user and, in multivendor mode, to
the selected Principal's vendor. Exposed fields are a narrow allow-list:

`batch_id`, `status`, `currency`, `period_from`, `period_to`,
`allocated` (recorded `totals.allocated`), `commission_count` (recorded
`totals.members`, falling back to the recorded member count), `created_at`.

No allocation internals, contract terms, actor ids or cross-beneficiary
collections are exposed.

### 3.4 Payment history

Visible payment rows are the beneficiary's own payments whose parent batch
is visible under §3.3. Exposed fields:

`payment_id`, `batch_id`, `state`, `amount`, `currency`, `created_at`.

Provider references, redacted provider evidence, attempts, callbacks,
approval snapshots and reconciliation payloads are **not** exposed.

### 3.5 Commission history

Exposed fields:

`commission_id`, `order_id`, `order_status`, `commission_base`,
`commission_amount`, `commission_status`, `beneficiary_type`, `created_at`.

Commission amounts are the legacy recorded floats (the same values the
approved 8.2 Orders screen already shows for a Marketer); they are not
recomputed. No customer identity, contact data, contract terms or funding
internals are exposed.

## 4. Principal scoping (P8-D2 / P8-D8 / P8-D10)

1. The beneficiary id is always the authenticated WordPress user id; it is
   never read from a request parameter.
2. The role allow-list is fixed by identity:
   - Representative → `representative`, `affiliate`;
   - Marketer → `marketer`.
3. A commission is visible only when its resolved vendor belongs to the
   selected Principal:
   - single-vendor mode → the one site Principal (all own records);
   - multivendor mode → `attribution.vendor === principal.providerVendorId()`
     (fallback `commission.payerVendor`).
4. The durable payable balance has **no vendor dimension** — it is per
   `(subledger_type, beneficiary, currency)` across all vendors. Therefore,
   if any own commission (of an allowed type) resolves to a different
   vendor, or cannot be resolved at all in multivendor mode, the response
   exposes `payable: null`, `paid: null` and status
   `cross_principal_financials`. Aggregating money across Principals is
   never allowed.
5. A multivendor batch is visible only when it has recorded members and
   every member resolves to the authenticated user under the selected
   Principal. A batch with a foreign or unresolvable member is excluded and
   raises the cross-Principal state (its postings are inside the same
   durable balance).
6. No admin-wide branch exists: there is no route, parameter or service
   method that returns another user's, another vendor's or a site-wide
   collection.

## 5. Fail-closed rules

| Condition | Result |
|---|---|
| No authenticated identity / no Principal | transport/callback denial (401/403) |
| Durable boundary unavailable or balance unreadable | `status = durable_unavailable`, `payable = null`, `paid = null`; history remains visible |
| Cross-Principal financial span | `status = cross_principal_financials`, `payable = null`, `paid = null`, no aggregate |
| Currency not in the code-owned table | currency excluded; if none remains → `unavailable` / `currency_unavailable` |
| Unreadable payment amount in a success state | `status = unavailable`, `reason = amount_unreadable`; no partial "paid" total |
| No financial records | `available` with the durable zero balance and empty histories |

## 6. Read-only proof

- The only Phase 8.3 route is `GET /portal/financials` in the existing
  `sma-commercial/v1` namespace.
- The financial service performs no `wp_insert_post`, `wp_update_post`,
  `update_post_meta`, `update_user_meta`, `delete_post` or
  `wp_delete_post`.
- No payment, settlement, approval, retry, reconciliation or mutation
  operation is reachable from the portal.

## 7. Test evidence required

- New Phase 8.3 isolation suite (own-only reads, cross-user/cross-role
  denial, cross-Principal refusal, durable-unavailable fail-closed,
  payload allow-list, no mutation route).
- All existing commercial/financial suites unchanged-green.
- Static security harness (route inventory, read-only pins, namespace).
- Portal Cypress component suite, including the financial screen states.
- Runtime `wp eval-file` checks against the live stack where possible.
