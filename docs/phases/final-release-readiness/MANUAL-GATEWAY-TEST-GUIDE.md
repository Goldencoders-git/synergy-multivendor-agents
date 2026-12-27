# Manual Gateway Test Guide (Product Owner)

- **Workstream:** Final Release Readiness & Financial Remediation.
- **Date:** 2026-12-24.
- **Owner of this guide:** release engineering (agent deliverable).
- **Who executes the manual gateway test:** **the Product Owner personally.** The agent must not touch real gateway accounts, credentials, live payment settings, or real payments, refunds or transfers.
- **Current payment provider:** **none selected.** The plugin ships only the isolated, network-free `TestPaymentAdapter` (`test_adapter`). Real gateway connection is BLOCKED (risk R-10) until the Product Owner selects a provider and an approved adapter is added by code.

> **Important:** A pass with the Test adapter or with any mock is **not** proof of real gateway connectivity. Only a real provider sandbox or live test performed personally by the Product Owner can prove that.

---

## Topic 1 — Purpose and scope

This guide tells the Product Owner how to test the payment gateway personally after a real provider adapter exists. It covers:

- gateway adapter selection and settings;
- the callback URL and callback secret;
- checkout payment;
- refunds;
- settlement (payout batch) approval and payment dispatch;
- callbacks, failures, retries, inquiries;
- duplicate events and idempotency;
- reconciliation and audit trail;
- authorization and security checks;
- evidence and result recording.

Out of scope: real-money production transactions. Do not move real customer funds during this test unless a separate written authorization exists.

## Topic 2 — Roles and responsibilities

| Actor | Responsibility |
| --- | --- |
| Product Owner (you) | Selects the provider, gets the provider sandbox/test credentials yourself, enters the callback secret in the admin UI, runs every manual test, records the result. |
| Agent | Prepared this guide, the template, and the automated evidence. Never enters, reads or requests gateway credentials. Never connects the real gateway. Never runs a real payment, refund or transfer. |
| Provider | Gives you a test/sandbox account, test cards or test bank details, the callback signature method, and the callback IP allow-list if any. |

Never share gateway secrets, API keys, passwords or tokens in chat, tickets, screenshots or this repository. The plugin stores the callback secret write-only and never returns it.

## Topic 3 — Safety rules

1. Use the provider **sandbox/test** environment only, unless you hold a separate explicit authorization for live money.
2. Do not paste secrets in chat with the agent. Enter them directly in the admin UI.
3. Test on the local test site (`http://projects.test`) only. Do not deploy.
4. The Test adapter pass is not real connectivity proof. Say "test-adapter pass", not "gateway verified".
5. If a test moves real money by mistake, stop, record the event, and report it.
6. Keep this guide and the result template with the release evidence.

## Topic 4 — Current gateway architecture and limits

- Settings live in the admin app: **Settings → Payment gateway** (section inside the Settings screen).
- Stored adapter option: `sma_commercial_payment_adapter` (default `test_adapter`).
- Stored callback secret option: `sma_commercial_payment_callback_secret` (empty = every callback is refused, fail closed).
- The secret is write-only. All read views and API responses return only "configured" or "not configured".
- Adapters are listed by `PaymentGatewaySettings::availableAdapters()`. Built-in: `test_adapter` only.
- Extra adapters are added by approved code through the `sma_commercial_payment_adapters` filter (metadata) and the `sma_commercial_payment_adapter` filter (adapter factory returning `PaymentAdapterInterface` or null).
- Unknown or corrupt stored adapter fails closed: payments return `payment_adapter_unavailable`; it never falls back to the test adapter.
- Callback endpoint URL: `/wp-json/sma-commercial/v1/settlement/payment/callback` (full URL shown read-only in the UI).
- Approval and payment execution are separate steps. Dispatching calls the approved adapter only.

**Before a real test can run:** an approved code change must add the provider adapter through the two filters above. That adapter does not exist today. Do not test against a real provider until it exists and passes the automated checks.

## Topic 5 — Preconditions and environment checklist

Record the runtime baseline before you start (the agent records a read-only copy in the evidence folder):

- [ ] Site health: home page and REST root return HTTP 200; no `.maintenance` file.
- [ ] WordPress, WooCommerce, Dokan Lite, PHP, MySQL versions recorded.
- [ ] HPOS state recorded (this build declares HPOS compatibility).
- [ ] Settlement module enabled in Modules (this is a normal admin switch, not a real payment).
- [ ] A test vendor, test product and a test order in the sandbox exist.
- [ ] A test settlement batch exists with a registerable obligation (or use the test fixture `tests/live/settlement-fixture.php` on the local test site only).
- [ ] Provider sandbox account ready, test cards or test bank details ready, callback secret ready.
- [ ] Provider callback URL registered with the provider as the URL shown in the UI.
- [ ] You can read the debug log for errors (never copy secrets from logs).
- [ ] Disk space free and a database backup exists.

## Topic 6 — Select and configure the adapter

Steps:

1. Sign in as Administrator and open the admin app **Settings** screen.
2. Open the **Payment gateway** card. Confirm the warning says no real provider is connected.
3. Check the **Payment adapter** list. It must show only the adapters that are really registered. If a provider adapter appears, select it.
4. Check **Real gateway connected: no** until you complete a real sandbox test.
5. Click **Save gateway settings**.
6. Reload the screen and confirm the chosen adapter is still shown.
7. Try an invalid adapter through the REST API only if you want a negative check: the response must be HTTP 400 `sma_payment_gateway_invalid_adapter`, and the stored adapter must not change.
8. If the stored adapter is unavailable, the screen shows an error alert and payments fail closed. Restore a valid adapter.

Status: **PO-manual** for a real adapter; **Automated-completed** for the `test_adapter` default, invalid-adapter refusal and fail-closed behavior (unit `run-payment-gateway-settings.php` 30/30, Spec 24 read-only contract test).

## Topic 7 — Callback URL and callback secret

Steps:

1. Copy the read-only **Callback URL** from the card and register it in the provider sandbox.
2. The URL is not a secret; it is safe to copy into the provider dashboard.
3. Create a strong secret (16 to 256 printable characters, no control characters) in the provider dashboard or with a password generator.
4. Paste it into **New callback secret (write-only)**. Do not save it in chat, files or screenshots.
5. Save. Confirm **Callback secret: Configured (the value is never shown)**.
6. Reload. The value must not appear anywhere in the page source, API response or audit log.
7. Leave the field empty and save again: the stored secret must stay configured.
8. Negative check: enter a secret shorter than 16 characters or with control characters. The save must fail with HTTP 400 `sma_payment_gateway_invalid_secret`, and the stored secret must not change.
9. To rotate: enter a new secret and save. To remove: tick **Remove the stored callback secret** and save. After removal, every callback is refused (fail closed).

Status: **PO-manual** for the real provider secret; **Automated-completed** for write-only storage, length/control validation, keep-on-empty, clear and fail-closed callback behavior.

## Topic 8 — Real provider adapter readiness (before you test)

The provider adapter must provide, by approved code:

- [ ] a `PaymentAdapterInterface` implementation registered through the two filters;
- [ ] `pay`, callback/signature verification, refund, payout/dispatch, inquiry and reconcile as the interface requires;
- [ ] fail-closed behavior on any provider error, timeout or unknown state;
- [ ] no secret in logs or responses;
- [ ] an automated test run that passes (PHP lint, unit runners, static harness, PHPUnit unit suite, focused browser specs).

If any box is empty, the real gateway test has status **Provider-sandbox-dependent** and cannot start.

## Topic 9 — Checkout payment flow (real provider sandbox)

Use a provider sandbox test card or test bank account. For each case record order ID, amount, currency, provider reference and result.

- [ ] Successful payment: order reaches the paid/completed state; the provider reference is stored; the Journal shows the matching entry.
- [ ] Declined payment: order is not marked paid; the customer sees an error; no Journal payment entry; no commission obligation is created from a failed payment.
- [ ] Abandoned payment: order stays pending; no false success.
- [ ] Amount and currency match the order exactly.
- [ ] Refresh/reload after payment does not duplicate the payment or the Journal entry.

Status: **Provider-sandbox-dependent** (no real adapter exists yet). Checkout behavior with the local test gateway is **Automated-completed** (Specs 40 and 42, test-only local gateway).

## Topic 10 — Refund flow

- [ ] Partial refund: use `wc_create_refund` or the WooCommerce admin refund screen with `refund_payment` as the provider allows; the obligation stays registered, the attribution becomes `refund_observed`, one refund allocation and one refund Journal entry exist for that refund ID.
- [ ] Full refund: the same rules; totals balance.
- [ ] Duplicate refund event (provider redelivers the callback): no second allocation and no second refund Journal entry for the same refund ID; the history annotates the redelivery only.
- [ ] Refund with no provider call (manual refund record): the financial rules still hold.
- [ ] Refund failure: fail closed; no false posted allocation or Journal entry; the order total is unchanged.
- [ ] Do not use real cards or real money.

Status: **Provider-sandbox-dependent** for a real provider refund; **Automated-completed** for refund, cancel and duplicate handling with the test-only gateway (Spec 42 3/3).

## Topic 11 — Settlement (payout) approval and dispatch flow

- [ ] Create a batch as draft; add only eligible registered obligations.
- [ ] Check the amount is immutable after submit. A correction needs the auditable correction flow only.
- [ ] Calculate, reserve, finalize. The batch becomes `ready_for_approval`.
- [ ] A second Administrator (or the same Administrator through the UI) approves. The approve step does not dispatch payment.
- [ ] On a ready batch the UI offers Reject (with a mandatory reason) and no Cancel. Confirm the rejection reason is stored and the obligations become re-eligible.
- [ ] Dispatch payment as a separate step after approval. Record the batch ID, provider reference and result.
- [ ] Success: batch payment marked paid/dispatched; matching Journal entry; audit trail shows actor and time.
- [ ] Failure: fail closed; batch shows failed payment state; no false success; retry and inquiry actions are available as designed.
- [ ] Timeout / pending: batch shows pending; inquire and reconcile work and do not duplicate the payment.
- [ ] Unauthorized role cannot approve, dispatch, retry, inquire or reconcile (expect HTTP 403); guest gets 401.
- [ ] Duplicate dispatch request for the same batch/payment is idempotent: one provider transaction, one Journal entry.

Status: **PO-manual** for the real provider dispatch; **Automated-completed** for the batch state machine, approval/execution separation, reject/cancel UI, idempotency and Journal balance using the Test adapter (Specs 24, 39 family, 41 4/4, and financial unit runners). The Test adapter run proves the local workflow only; it does not prove provider connectivity.

## Topic 12 — Callback and webhook verification

- [ ] With a secret configured, a properly signed provider callback is accepted.
- [ ] Tampered body or wrong signature is refused; nothing changes.
- [ ] With no secret configured, every callback is refused (fail closed).
- [ ] Callback for an unknown batch/payment is refused with a typed error.
- [ ] Callback replay does not duplicate payment, allocation or Journal entries.
- [ ] Callback for a terminal state does not reopen or overwrite it wrongly.
- [ ] Callback response times and retry behavior match the provider's expectations.
- [ ] Check the callback URL reachability from the provider sandbox (HTTPS and public reachability may need a tunnel approved by the Product Owner; do not change site configuration without approval).

Status: **Provider-sandbox-dependent** for real signed callbacks; **Automated-completed** for the fail-closed empty-secret rule and Test adapter callback behavior.

## Topic 13 — Failure, timeout, retry and inquiry

For each scenario, record the batch/payment ID and the observed state:

- [ ] Provider returns failure.
- [ ] Provider times out or the network drops.
- [ ] Provider stays pending longer than the configured window.
- [ ] Retry after failure.
- [ ] Inquire after pending or timeout.
- [ ] Reconcile after a state change reported by the provider.

Expected: fail closed, typed state, no duplicate payment or Journal entry, audit trail complete, no amount/owner change.

Status: **Automated-completed** with scripted Test adapter outcomes (Spec 39 success/failure/timeout family); **Provider-sandbox-dependent** with the real provider.

## Topic 14 — Idempotency and duplicate events

- [ ] Redelivered checkout/update hooks do not add a second commission obligation.
- [ ] Redelivered refund hook does not add a second allocation or refund Journal entry.
- [ ] Repeated approve or dispatch request does not add a second payment or Journal entry.
- [ ] Duplicate provider callback is handled safely (Topic 12).
- [ ] Repeated settlement reject is refused with an invalid transition; repeated cancel is an idempotent replay.

Status: **Automated-completed** (Spec 42, Spec 41, financial unit runners); **Provider-sandbox-dependent** for provider-side duplicates.

## Topic 15 — Reconciliation, Journal integrity and audit trail

- [ ] Journal entries debit equal credit, zero defects, after the whole run.
- [ ] Payment total equals the approved batch total equals the posted Journal amount.
- [ ] Every approve, reject, dispatch, retry, inquire, reconcile and callback has an actor, time and typed outcome in the audit trail.
- [ ] No history entry or financial record is rewritten or deleted.
- [ ] Go to **Settings** after the test: the payment gateway change is in the audit log without the secret value.
- [ ] Reconciliation report shows no unexplained difference.

Status: **PO-manual** read-only verification after the real test; **Automated-completed** for Journal integrity checks on the current data set (read-only probe recorded in the evidence folder).

## Topic 16 — Authorization, isolation and security checks

Run these with separate test accounts (Administrator, non-Administrator, guest):

- [ ] Non-Administrator cannot read or save payment gateway settings (403); guest gets 401.
- [ ] Non-Administrator cannot approve, reject, dispatch, retry, inquire or reconcile settlement batches (403).
- [ ] No secret value appears in any response, page source or log.
- [ ] A cross-user or cross-Principal request is refused and leaks no other-entity data.
- [ ] A Representative cannot read another Representative's settings (Spec 44 behavior).
- [ ] An unknown adapter fails closed.

Status: **Automated-completed** for the settings route authorization, secret non-disclosure and fail-closed behavior; **PO-manual** spot-check on the live sandbox with your own accounts.

## Topic 17 — Evidence capture and result recording

For each manual test, save in your own secure place:

- date and time (UTC);
- actor role and account label (never the password or secret);
- test case ID from the template;
- order, batch or payment ID;
- amount and currency;
- expected result and observed result;
- copy of the typed response (no secrets, no full card numbers);
- screenshot with secrets masked;
- provider sandbox reference;
- pass / fail / blocked, and a short note.

Do not paste secrets in chat with the agent. Give the agent only the result records without credentials. Use `GATEWAY-TEST-RESULT-TEMPLATE.md` in this folder to record results, and put the filled copy in a new evidence folder for the gateway test run.

## Topic 18 — Status classification, exit criteria and next step

Every test row must use one of these statuses:

| Status | Meaning |
| --- | --- |
| **Automated-completed** | An automated check already ran and passed (unit, static, PHPUnit unit, focused browser spec). This does not prove real gateway connectivity. |
| **PO-manual** | The Product Owner must perform this step personally and record the result. |
| **Awaiting-results** | The test was started or prepared and the result is not yet recorded. |
| **Provider-sandbox-dependent** | The test needs a real provider sandbox account, credentials or a real adapter that does not exist yet. Not started. |

Exit criteria for the gateway test to be COMPLETE:

- every **PO-manual** and **Provider-sandbox-dependent** row has a recorded pass or an explicitly accepted limitation;
- no failed row is open without a written Product Owner acceptance;
- Journal integrity and audit checks pass after the run;
- no secret was exposed in any record, chat or log;
- the Product Owner records the classification and recommendation.

Release readiness labels stay as defined by the workstream: **NOT READY**, **READY FOR PRODUCT OWNER MANUAL GATEWAY TESTING**, **AWAITING PRODUCT OWNER MANUAL GATEWAY RESULTS**, **READY FOR FINAL RELEASE REVIEW**. This guide never declares a commercial release approved, and no agent may declare real connectivity verified.

Current state at handover: the real provider is not selected (R-10) and no real provider adapter exists. Therefore the real gateway test is **NOT READY** to start for a real provider, and the local platform is **READY FOR PRODUCT OWNER MANUAL GATEWAY TESTING** once you choose a provider and an approved adapter is added. The automated sandbox evidence (Test adapter, test-only local gateway) is complete and must not be reported as real gateway connectivity.
