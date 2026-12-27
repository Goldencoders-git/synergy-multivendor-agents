# Critical Defect Remediation, Admin Navigation & Coverage Completion

> Date: 2026-12-06 (second mission of the day). Extends the coverage audit
> `docs/testing/coverage-audit-2026-12-06.md`. No Phase 10 work was started and
> no acceptance is declared. Every number below is from an actual run in this
> mission; skipped/pending tests are never counted as passing.

## 1. Final executed state

| Suite | Before this mission | After this mission |
|---|---|---|
| Cypress component | 36 specs / 234 tests / 234 pass | **36 specs / 239 tests / 239 pass, exit 0** |
| Cypress E2E (live) | 14 specs / 40 tests — 35 pass, 1 fail, 4 pending | **17 specs / 58 tests — 52 pass, 0 fail, 6 pending** (details §7) |
| PHP runners | 42 / 3,046 assertions | **42 / 3,046 assertions, all exit 0** (re-run after changes; PHP untouched) |
| ESLint (`frontend-admin frontend-portal`) | 0 errors / 9 warnings | **0 errors / 9 pre-existing warnings, exit 0** |
| Production build | — | **`npx webpack --mode production` exit 0**, admin + portal bundles rebuilt |

New tests added in this mission:

- Component: 5 AUD-02 cases (loading, failure, retry-success, repeated
  failure, empty snapshot) in `notifications-settings.cy.jsx`; the analytics
  export test now asserts the corrected AUD-01 contract.
- E2E: `00-admin-menu-navigation` (8), `17-portals-representative-client` (7,
  2 pending by documented limitation), `18-notification-screens` (3).
- Live fixture tooling: `tests/live/verification-fixture.php`.

## 2. Authorized corrections

### AUD-01 — Analytics CSV fetched on mount

- **Root cause:** `frontend-admin/src/features/NotificationAnalytics.jsx` used
  the eager `useExportNotificationAnalyticsQuery`, so RTK Query fetched the CSV
  as soon as the screen mounted (twice: audit read + refetch), regardless of
  the “on demand” comment.
- **Fix:** switched to `useLazyExportNotificationAnalyticsQuery`; the request
  now only fires from the export button’s `triggerExport()` call. Added the
  generated lazy hook to the API’s export list.
- **Regression:** component test asserts 0 requests on mount and exactly 1 per
  click; new live E2E asserts the same against the real REST endpoint and a
  200 response. Both pass.

### AUD-02 — Notification settings endless spinner

- **Root cause:** `if (query.isLoading || !config)` rendered a spinner for
  every non-success state, including a failed read (no error branch at all).
- **Fix:** explicit states — loading spinner; `ErrorState` with the server
  message + retry on `query.error`; empty/malformed snapshot renders an empty
  state with a retry button.
- **Regression:** 4 component tests (failure, retry success, persistent
  failure, empty snapshot) + initial-loading test; live E2E renders the real
  configuration with no spinner. All pass.

### AUD-03 — Verification workflow `تأیید` never appears

- **Root cause: test-data dependency, not a product defect.** The queue
  defaults to document kind `personal` and status `submitted`. No
  representative carried that exact status, so the grid legitimately had no
  row and therefore no confirmation action. The label, dialog, i18n key and
  admin-ajax gate are intact.
- **Fix:** deterministic fixture `sma_e2e_verif_rep` (all doc statuses
  `submitted`) created by `tests/live/verification-fixture.php`; the spec now
  asserts the pending row and its `تأیید` action exist before driving the
  dialog and the hardened gate.
- **Result:** `05-verification-workflow` 2/2 pass in the full run (previously
  1 fail).

### Missing WordPress Admin main menu

- **Result: not reproducible; no product-code defect.** See
  `docs/reports/admin-menu-root-cause.md` for the full evidence chain:
  registration (top-level + 18 submenus, `manage_options`), served HTML, CSS
  audit, geometry at 1280/1366/1440/1920, three administrator accounts, and
  the new 8/8 E2E navigation suite.
- **Action taken:** permanent early-running E2E coverage (spec 00) plus the
  report. No code changed. The most likely user-side explanation is the
  collapsed (icon-only) admin menu or looking for the product name while the
  menu is labelled “Synergy Systems” (the app is its “Synergy Admin App”
  submenu). Renaming is a copy change that needs owner authorization.

## 3. Defect register (final disposition)

| ID | Severity | Area | Status | Evidence |
|---|---|---|---|---|
| AUD-01 | low-medium | Analytics CSV auto-fetch | **FIXED** | component + live E2E |
| AUD-02 | medium | Settings endless spinner | **FIXED** | 5 component tests + live E2E |
| AUD-03 | medium | Verification confirm action | **RESOLVED (test data)** | spec 05 2/2 |
| MENU-01 | critical (reported) | Admin main menu absent | **NOT REPRODUCED / no product defect** | root-cause report, E2E 00 8/8 |
| PD-04 | **high (new)** | Portal bundles never enqueue on the canonical My Account endpoints | **OPEN — documented, not modified (outside authorized correction list)** | see §4 |
| PD-05 | medium (new) | Representative portal requires a Dokan vendor principal; no fixture model exists | **OPEN / coverage blocked** | rep E2E denial state asserted |
| PD-06 | low (new) | Unknown admin-app hash routes silently fall back to the dashboard | OPEN — cosmetic | observed while writing E2E 18 |
| PD-07 | low (new) | Representative verification menu label renders `تاییدات نمایندگان1` (count concatenated without spacing) | OPEN — cosmetic | menu dump for admin 1/181 |

## 4. PD-04 — portal assets on canonical URLs (important)

`add_rewrite_endpoint( ENDPOINT, EP_ROOT | EP_PAGES )` sets the query var to
`''` for the bare endpoint (`/my-account/synergy-portal/`,
`/my-account/synergy-client/`). Both `AgentPortalAssets::isPortalView()` and
`ClientPortalAssets::isClientView()` treat `''` as “not the portal view”:

```php
$value = get_query_var( AgentPortal::ENDPOINT );
if ( '' === $value || false === $value ) { return false; }
```

The endpoint content callback still runs, so the mount `<div>` renders but no
`build/portal-app` CSS/JS is enqueued and the page stays empty. With a trailing
segment (`/my-account/synergy-portal/detail/`) the query var is non-empty, the
bundle loads and the portal renders — verified in a live browser, including the
client portal showing order #716 for client A and not #717.

Recommended fix (one line per class): `false === get_query_var( ENDPOINT, false )`.
Not applied because the mission authorizes only the three named defects and the
menu; it is logged here with reproduction steps and is the reason the portal UI
tests are marked blocked/pending.

## 5. Portals

- **Client portal — COVERED.** Client A sees only order #716, client B only
  #717 (server-side ownership); anonymous gets the WooCommerce login form and
  no mount; administrator is not a portal actor. Screenshots:
  `cypress/screenshots/17-portals-representative-client.spec.cy.js/portals/`.
- **Representative portal — PARTIAL.** The bundle mounts, RTL/Persian render
  and the server fails closed with “دسترسی شما به این پورتال مجاز نیست”
  because the fixture representative has no Dokan vendor mapping. Asserting the
  denial state prevents a false “dashboard works” claim. Full dashboard data
  coverage is **BLOCKED** on an owner-approved mapped-representative fixture
  (PD-05). The two blocked cases are explicit `it.skip` with reasons.

## 6. Financial, multi-process, PHPUnit integration

- All 42 PHP runners pass (3,046 assertions), including the durable ledger
  suites (175/497/450/266/294).
- **Real multi-process MySQL guarantees remain BLOCKED.** The durable suite
  runs against a contract-faithful in-memory simulator; the file header states
  that true claim races, 1213/1205 injection and disconnect semantics require a
  dedicated WordPress/MySQL environment. No new evidence was produced, and no
  multi-process claim is made.
- **PHPUnit integration remains BLOCKED.** `tests/integration/README.md` and
  `tests/bootstrap.php` require `SMA_TESTS_WP=1` plus
  `SMA_INTEGRATION_BOOTSTRAP` pointing at a WordPress test-suite bootstrap; no
  test-lib exists in this environment (`WP_TESTS_DIR` unset) and the only
  WordPress here is the live project installation, which must not be used
  (separate database + Docker/wp-env required; none installed). The gated
  verifier `tests/verify-phpunit-modes.php` still passes, so the fail-closed
  contract is intact.
- Concurrency/idempotency/transaction boundaries are exercised at contract
  level by `run-core-financial-durable` and `run-core-financial-p72..p74`;
  single-process only, as documented.

## 7. E2E composition after this mission

`00` 8 · `01` 4 · `02` 5 · `03` 4 · `04` 1 · `05` 2 · `06` 1 · `08` 1 ·
`11` 1 · `12` 1 · `13` 2 · `14` 8 · `15` 5 · `16` 4 (pending outside the
Dokan-absent window) · `17` 7 (5 active + 2 blocked) · `18` 3 · `zz` 1.

Full-run result: **17 specs / 58 tests — 52 passing, 0 failing, 6 pending**
(4 Dokan-absent gated + 2 portal-blocked). The Dokan-absent spec passed 4/4
during the audited window (combined absent run 12/12), and the portal spec’s
active cases passed 5/5.

Final confirmation run (2026-12-07, after the mission paused and resumed):
`npx cypress run --e2e --browser electron` over the full suite returned
**17 specs / 58 tests — 52 passing, 0 failing, 6 pending, exit 0**. The one
transient failure seen in an earlier full run was spec `05`’s second visit
racing its queue fetch (`cy.contains` on the grid before the read settled);
it passed 2/2 in isolation, and the spec now waits for the
`representatives` queue response in both tests before looking for the row.
The fixture was re-seeded immediately before this run
(`php tests/live/verification-fixture.php seed`), because the approve case
flips `sma_e2e_verif_rep` to `approved` and removes it from the default queue.

## 8. Visual verification actually performed

Screenshots were opened and inspected (not only assertions):

| Screen | Finding |
|---|---|
| WP admin sidebar | Menu present, icon + label, expanded submenu, no clipping at a true 1280 viewport |
| Admin app dashboard | RTL, Persian, real KPI cards and recent withdrawals |
| Notification settings | Full configuration cards render; no spinner (AUD-02 verified in the built bundle) |
| Notification analytics | Real totals, channel table, audit chain “زنجیره تأیید شد”, CSV button; no CSV request before the click (AUD-01) |
| Client portal | Order #716 shown with “no assignment record”; RTL layout correct |
| Representative portal | Mount + denial state renders correctly (PD-05 limitation) |
| Bulk campaign | Skeleton loaders captured at screenshot time — assertion strengthened/diagnosed (see the final section of the run log); not claimed as fully visually verified |

## 9. Environment, backup, test data

- **Backup:** `D:\wamp64\wordpressProjects\wp-content\_backups\p10-remediation-20261207-002146`
  — 149 files, SHA-256 manifest verified **149 OK / 0 FAILED**, exit 0.
- **Changed files:** `NotificationAnalytics.jsx`, `NotificationSettings.jsx`,
  `smaAdminApi.js`; `notifications-settings.cy.jsx`,
  `notifications-analytics.cy.jsx`, `05-verification-workflow.spec.cy.js`,
  `00-admin-menu-navigation.spec.cy.js` (new),
  `17-portals-representative-client.spec.cy.js` (new),
  `18-notification-screens.spec.cy.js` (new),
  `tests/live/verification-fixture.php` (new); documentation moves and reports.
- **Build:** production webpack build succeeded; rebuilt bundles are what the
  live E2E ran against.
- **Temporary environment changes:** Dokan deactivated twice for the audited
  windows and restored **byte-identically** each time (digest
  `c04d9f60…ef8ec`, 8 plugins); verified with `verify` and `status`.
- **Fixtures:** `sma_e2e_verif_rep` (#184), `sma_e2e_portal_rep` (#185),
  `sma_e2e_client_a` (#186, order #716), `sma_e2e_client_b` (#187, order #717),
  one hidden product. Seeded by `php tests/live/verification-fixture.php seed`
  and removable with `… delete`. They exist only because the live database had
  no pending representative and no customer orders; no real customer data was
  used.
- **Residue:** the verification approval performed by spec 05 advances the
  fixture’s status and appends hash-linked audit rows; the audit chain is never
  rewritten. Pre-existing residue (`provider:dokan:181`, live bulk rows) is
  unchanged.
- **No Git commands were used.** The owner’s PowerShell helpers were not touched.

## 10. Remaining gaps (explicit)

1. PD-04 blocks the canonical portal URLs (product defect, not fixed).
2. PD-05 blocks full representative-portal data coverage.
3. Real multi-process MySQL and real payment-provider guarantees: BLOCKED
   (dedicated environment required).
4. PHPUnit integration: BLOCKED (separate WP test DB/bootstrap required).
5. Dokan “files removed”: NOT EXECUTED (destructive).
6. The bulk-campaign screen’s fully populated state still needs a visual check
   after its skeleton phase.
