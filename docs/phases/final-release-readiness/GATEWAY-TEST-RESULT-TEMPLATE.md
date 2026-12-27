# Gateway Test Result Recording Template

Copy this file to a new evidence folder for the gateway run, fill it, and keep it with the release evidence. Never write a secret, API key, password, full card number or bank account number in this file.

- **Run date (UTC):**
- **Tester:** Product Owner (name/initials):
- **Site:** local test site (`http://projects.test`) / other:
- **Adapter id selected:**
- **Provider (sandbox/live):**
- **WordPress / WooCommerce / PHP versions:**
- **Runtime baseline evidence file:**
- **Filled by (date):**

## Status values

Use exactly one of: **Automated-completed**, **PO-manual**, **Awaiting-results**, **Provider-sandbox-dependent**.

## A. Settings and callback (Topics 6–8)

| ID | Test | Status | Result (pass/fail/blocked) | Evidence / note |
| --- | --- | --- | --- | --- |
| GW-01 | Payment adapter list shows only registered adapters | PO-manual | | |
| GW-02 | Real gateway connected shows "no" before real test | PO-manual | | |
| GW-03 | Save chosen adapter; value persists after reload | PO-manual | | |
| GW-04 | Invalid adapter refused 400 `sma_payment_gateway_invalid_adapter` | Automated-completed | | Unit `run-payment-gateway-settings.php`; Spec 24 |
| GW-05 | Unknown stored adapter fails closed | Automated-completed | | |
| GW-06 | Callback URL shown read-only and registered at provider | PO-manual | | |
| GW-07 | Callback secret saved, shown as configured, never displayed | PO-manual | | |
| GW-08 | Secret shorter than 16 chars or with control chars refused | PO-manual | | |
| GW-09 | Empty secret field keeps the stored secret | PO-manual | | |
| GW-10 | Clear secret removes it; callbacks then refused | PO-manual | | |
| GW-11 | Real provider adapter exists and passed automated checks | Provider-sandbox-dependent | | Not present at handover (R-10) |

## B. Checkout and refund (Topics 9–10)

| ID | Test | Status | Result | Evidence / note |
| --- | --- | --- | --- | --- |
| GW-12 | Sandbox payment success: order paid, reference stored, Journal matches | Provider-sandbox-dependent | | |
| GW-13 | Declined payment: no false success, no obligation | Provider-sandbox-dependent | | |
| GW-14 | Abandoned payment stays pending | Provider-sandbox-dependent | | |
| GW-15 | Amount and currency exact match | Provider-sandbox-dependent | | |
| GW-16 | Reload after payment creates no duplicate | Provider-sandbox-dependent | | |
| GW-17 | Partial and full refund: one allocation, one refund Journal entry | Provider-sandbox-dependent | | |
| GW-18 | Duplicate refund event: no second allocation or Journal entry | Provider-sandbox-dependent | | |
| GW-19 | Refund failure fails closed | Provider-sandbox-dependent | | |
| GW-20 | Checkout/refund/cancel with test-only local gateway | Automated-completed | | Specs 40, 42 3/3 |

## C. Settlement approval and dispatch (Topic 11)

| ID | Test | Status | Result | Evidence / note |
| --- | --- | --- | --- | --- |
| GW-21 | Batch draft/calculate/reserve/finalize to ready | Automated-completed | | Specs 24, 41 |
| GW-22 | Amount/owner cannot change after submit | Automated-completed | | Unit + Specs 24, 41 |
| GW-23 | Ready batch offers Reject with mandatory reason, no Cancel | Automated-completed | | Spec 41 4/4 |
| GW-24 | Approve and dispatch are separate steps | Automated-completed (test adapter) | | Specs 24, 39 |
| GW-25 | Unauthorized role cannot approve/dispatch/retry/inquire/reconcile | Automated-completed | | Specs 24, 39 family |
| GW-26 | Real provider dispatch success: paid/dispatched, reference, Journal, audit | Provider-sandbox-dependent | | |
| GW-27 | Real provider dispatch failure fails closed | Provider-sandbox-dependent | | |
| GW-28 | Real provider timeout/pending, inquiry and reconcile | Provider-sandbox-dependent | | |
| GW-29 | Duplicate dispatch is idempotent | Automated-completed (test adapter) | | Specs 24, 39 |
| GW-30 | Duplicate dispatch against real provider | Provider-sandbox-dependent | | |

## D. Callbacks, failure modes and idempotency (Topics 12–14)

| ID | Test | Status | Result | Evidence / note |
| --- | --- | --- | --- | --- |
| GW-31 | Signed provider callback accepted | Provider-sandbox-dependent | | |
| GW-32 | Tampered/wrong signature refused, nothing changes | Provider-sandbox-dependent | | |
| GW-33 | Empty secret refuses every callback | Automated-completed | | Unit `run-payment-gateway-settings.php` |
| GW-34 | Unknown batch/payment callback refused with typed error | Provider-sandbox-dependent | | |
| GW-35 | Replayed callback creates no duplicate | Provider-sandbox-dependent | | |
| GW-36 | Callback for terminal state does not wrongly reopen it | Provider-sandbox-dependent | | |
| GW-37 | Duplicate checkout/refund hooks create no duplicate financial effect | Automated-completed | | Spec 42 |
| GW-38 | Repeated reject refused; repeated cancel is idempotent | Automated-completed | | Spec 41 |

## E. Reconciliation, audit and security (Topics 15–16)

| ID | Test | Status | Result | Evidence / note |
| --- | --- | --- | --- | --- |
| GW-39 | Journal debit = credit, zero defects after run | PO-manual | | Read-only probe |
| GW-40 | Payment total = batch total = Journal | PO-manual | | |
| GW-41 | Audit trail actor/time/outcome for every decision | PO-manual | | |
| GW-42 | Gateway change audit exists without the secret | PO-manual | | |
| GW-43 | No secret in responses, page source or logs | PO-manual | | |
| GW-44 | Non-Administrator refused (403); guest 401 | Automated-completed + PO-manual spot check | | |
| GW-45 | Cross-user/Principal request refused, no leak | Automated-completed | | Spec 44, isolation unit tests |
| GW-46 | Representative cannot read another Representative settings | Automated-completed | | Spec 44 |

## Summary and sign-off

- Total rows:
- Passed:
- Failed:
- Blocked / not started:
- Failed rows with written Product Owner acceptance (list):
- Secrets exposed anywhere? (must be "no"):
- Journal integrity result:
- **Gateway test classification:** COMPLETE / PARTIALLY COMPLETE / BLOCKED
- **Release readiness after test:** NOT READY / READY FOR PRODUCT OWNER MANUAL GATEWAY TESTING / AWAITING PRODUCT OWNER MANUAL GATEWAY RESULTS / READY FOR FINAL RELEASE REVIEW
- **Product Owner signature and date:**
- **Note:** This record never declares commercial release approval. Only the Product Owner can approve a release.
