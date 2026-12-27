# Phase 8.5 — Existing notifications display — Implementation, Verification and Acceptance-Candidate Report

**Status:** IMPLEMENTED — VERIFIED ON BOTH PHP RUNTIMES — **READY FOR OWNER ACCEPTANCE** (no owner acceptance is claimed)
**Date:** 2026-12-01
**Authority:** P8-D6 + the Product Owner authorization to execute Phase 8.5.
**Baselines:** Phases 8.1, 8.2, 8.3 and 8.4 are unchanged. No accepted
behaviour, test or route was reopened, renamed or repeated.
**Repository:** `wp-content/plugins/synergy-multivendor-agents` (no Git
command was executed; all changes are uncommitted by design).
**Scope:** [p8-scope-proposal.md](p8-scope-proposal.md) §4.6, §8.5 and §7-T5.
**T5 record:** [p85-t5-notification-source.md](p85-t5-notification-source.md).

---

## 1. Executive summary

P8-D6 authorizes Phase 8 to **display existing notifications** relevant to
the authenticated user. Phase 8.5 was executed as a display-only surface on
top of the unchanged 8.1–8.4 baselines.

The reconciliation established a factual answer to §7-T5: **there is no
durable per-user notification source in the repository or the live
database.** The only notification capability is the Phase 4.7
`NotificationEngine`, whose templates/triggers/deliveries are configuration
and whose record ledger is explicitly **content-free, recipient-less and
in-process**; durable persistence is a documented BLOCKED owner decision and
the repository registers no delivery handler. Therefore no existing record
can be truthfully projected as a participant's notification.

Rather than fabricate items, the milestone delivers an honest read-only
surface:

- one new READABLE route `GET /portal/notifications` in the existing
  `sma-commercial/v1` namespace, served by its own controller so the
  accepted six-route portal inventory stays byte-compatible;
- the accepted participant pipeline (authenticated transport →
  Representative/Marketer identity → server-side Principal resolution);
- a typed `unavailable` projection with `items: []` and closed reasons
  (`no_identity`, `no_notification_source`, `content_free_ledger`,
  `notification_contract_unavailable`, `source_unavailable`);
- a React section with loading / denied / error+retry / unavailable / empty
  states, en/fa localization and RTL/LTR, which **refuses to render any
  unexpected non-empty payload**;
- no creation, editing, deletion, mark-read, delivery, queue, worker or
  storage, and no new engine registration.

**§7-T5 remains owner-unresolved.** The exact source/contract, categories,
recipient ownership, read semantics and privacy rules are isolated in the T5
record and are not decided or invented here.

## 2. Approved scope traceability

| Scope item (§8.5 / P8-D6) | Status | Implementation | Evidence |
|---|---|---|---|
| Display existing notifications relevant to the authenticated user | **Honest boundary** — the only existing source is content-free/recipient-less, so the truthful display is typed `unavailable` | `PortalNotificationService` reads the real ledger read-only and returns `items: []` | unit 18/18; Cypress 12/12 |
| Authorization-gated, own-data only | **Done** | Accepted pipeline: auth → identity → Principal; guest 401; non-audience 403; no request scope | unit guest/non-audience cases; static pins; live route probe |
| Consume existing registrations only | **Done** — consumes the engine, registers nothing | guarded container lookup; service has no registration/mutation surface | unit `testServiceExposesNoMutationOrRegistrationSurface`; static absence pins |
| No new templates/triggers/deliveries | **Done** | no `addTemplate`/`addTrigger`/`addDelivery`/`closeRegistration` in new code or wiring | static pins; unit source scan |
| No management/configuration | **Done** — display-only | no mutation route or UI affordance | unit route/callback checks; Cypress no-mutation test |
| Persian/English + RTL/LTR | **Done** | en/fa keys with parity (180/180) and the existing shell direction | Cypress localization spec; static i18n pins |
| Unavailable/empty/malformed/unauthorized handled safely | **Done** | typed unavailable/empty; broken/missing contract fails closed; denied terminal | unit service states; Cypress states |
| No fabricated/seeded/simulated items | **Done** | `items` is always `[]`; non-empty payload refused | unit content-free assertions; Cypress refusal test |
| No administrative/provider-wide data | **Done** | no admin source read; no provider query; Principal never widens scope | unit non-audience denial; static pins |

### Acceptance criteria

1. **Visibility/authorization suite: only own notifications render; users
   with none render an empty state (no fabricated items).**
   - *Interpretation recorded:* today every participant has none because no
     per-user source exists. The surface therefore renders the honest
     `unavailable` state and supports a future explicit `available` + empty
     state. Non-empty payloads are refused. Covered by
     `tests/unit/run-p85-notifications.php` and
     `cypress/components/portal-notifications.cy.jsx`.
2. **No new NotificationEngine registrations (asserted by suite).**
   - Covered by the unit source-surface scan and the static absence pins.

## 3. Implemented functionality

### 3.1 Verified source and data contract

Reconciled from `docs/decisions/p8-scope-proposal.md`, `DECISIONS.md`
(P8-D1…P8-D6), `docs/decisions/open-decisions.md`, the accepted 8.1–8.4
reports, the Phase 4.7 engine sources and tests, and a read-only live probe.

| Fact | Evidence |
|---|---|
| No notification tables / post types / user meta / post meta | repository scan + live `wp eval-file` probe |
| Only Phase 4.7 engine exists | `src/Core/Notifications/*`; kernel service `core.notifications` |
| Engine ledger is content-free and recipient-less | `NotificationRecord` accessor inventory (no title/body/payload/recipient) |
| Ledger is in-process; durable persistence BLOCKED | `NotificationRecordLedger` header; Phase 4.7 §2.8 |
| One Attribution template/trigger; no delivery handlers | `src/Plugin.php` registration |
| WooCommerce/WordPress notice options are admin-only | live options probe (not participant data) |

Full analysis: [p85-t5-notification-source.md](p85-t5-notification-source.md).

### 3.2 Ownership and authorization model

`PortalNotificationController` re-implements the accepted participant
pipeline without modifying the accepted controller:

1. **Transport gate** — `AccessManager::isAuthenticated()`; a guest receives
   `401 unauthenticated`.
2. **Portal identity** — `PortalIdentityResolver::resolve($userId)` from
   plugin records only; Administrators (even with `manage_options` or the
   Representative role), vendors/sellers, plain users and non-active
   Marketers resolve to `null` and receive `403 no_identity`.
3. **Principal** — `PrincipalResolver::resolve($identity, $userId)`; an
   unresolved/ambiguous Principal fails closed with the accepted reason.
4. **Projection** — `PortalNotificationService::notifications()` derives the
   user from the identity only. It never reads `$_GET`, `$_POST`, route
   params, headers or any caller-supplied recipient/Principal.

There is no request-derived scope parameter and no mutation route. The
Principal is not used to widen or narrow data because no Principal-scoped
notification source exists (T5).

### 3.3 Closed response contract

```json
{
  "read_only": true,
  "status": "unavailable",
  "reason": "content_free_ledger",
  "items": [],
  "total": 0
}
```

Closed reasons:

| Reason | Meaning |
|---|---|
| `no_identity` | The resolved identity is not a portal participant (defensive; the controller normally denies first) |
| `no_notification_source` | No engine/source was supplied |
| `content_free_ledger` | The real engine ledger exists but is content-free and recipient-less |
| `notification_contract_unavailable` | The engine/ledger does not expose the expected read contract |
| `source_unavailable` | Reading the source threw; fail closed |

No title, body, payload, recipient, email, category, status or read field is
ever returned.

### 3.4 REST surface

| Method | Path | Namespace | Gate |
|---|---|---|---|
| GET | `/portal/notifications` | `sma-commercial/v1` | `require_participant` |

The route is registered by its own controller (`PortalNotificationController`)
inside the **existing** `rest_api_init` closure, after the accepted client
controller. `PortalRestController` still exposes exactly six routes; the
`notifications` section is added **additively** to both role section arrays.

Live route probe (WordPress 7.1.5, after `do_action('rest_api_init')`):

```
/sma-commercial/v1/portal/context [GET]
/sma-commercial/v1/portal/agreements [GET]
/sma-commercial/v1/portal/supervision [GET]
/sma-commercial/v1/portal/orders [GET]
/sma-commercial/v1/portal/customers [GET]
/sma-commercial/v1/portal/financials [GET]
/sma-commercial/v1/portal/client-orders [GET]
/sma-commercial/v1/portal/notifications [GET]
```

The accepted six routes and the 8.4 client route are unchanged; the 8.5
route is additive and GET-only.

### 3.5 Frontend

- `NotificationsScreen` is display-only. It renders:
  - loading (`portal-loading`),
  - terminal denial (`portal-denied`, no retry),
  - error with retry for permission/session/server/network shapes,
  - `unavailable` (`notifications-unavailable`) for the honest source state,
  - explicit empty (`portal-empty`) for an `available` + empty payload.
- Any payload that is not `status: "available"` with zero items falls back to
  `unavailable`; an unexpected non-empty `items` array is **never rendered**.
- en/fa keys (`nav.notifications`, `notifications.title/description/
  unavailable/unavailableDetail/empty/scopeNote`) were added; both catalogs
  have 180 keys with perfect parity.
- The existing shell owns RTL/LTR; the section participates in it.

## 4. Created, modified and deleted files

### Created

| Path | Purpose |
|---|---|
| `src/Portal/PortalNotificationService.php` | Typed read-only projection over the existing engine; no item, no mutation |
| `src/Portal/PortalNotificationController.php` | One READABLE route + accepted participant/Principal pipeline |
| `frontend-portal/src/screens/NotificationsScreen.jsx` | Display-only React section with honest states |
| `tests/unit/run-p85-notifications.php` | 18 framework-free cases (source, ownership, isolation, malformed, route, sections) |
| `cypress/components/portal-notifications.cy.jsx` | 12 component cases (states, refusal, retry, RTL/i18n, read-only) |
| `docs/decisions/p85-t5-notification-source.md` | T5 factual record + exact open owner questions |
| `docs/decisions/p85-implementation-report.md` | This report |

### Modified

| Path | Change |
|---|---|
| `src/Plugin.php` | Guarded engine lookup + registration of the notification controller inside the existing `rest_api_init` closure |
| `src/Portal/PortalRestController.php` | Added `notifications` to both context section arrays (additive only; the six-route table and every resource method are untouched) |
| `frontend-portal/src/api.js` | Added `getNotifications()` → `/portal/notifications` |
| `frontend-portal/src/app/PortalApp.jsx` | Imported and rendered the notifications section |
| `frontend-portal/src/i18n/en.json`, `fa.json` | Added 7 notification keys each (180 keys, parity verified) |
| `tests/security-phase1-static.php` | Added Phase 8.5 static pins (620 assertions total) |
| `DECISIONS.md`, `ROADMAP.md`, `PROJECT_STATUS.md`, `ARCHITECTURE.md`, `CHANGELOG.md`, `QA_EVIDENCE.md`, `docs/decisions/open-decisions.md` | Status/records updated; T5 remains OPEN |
| `build/portal-app/**` | Rebuilt production bundle (new hashed `sma-portal` JS + license; CSS regenerated) |

### Deleted

- **No source, test or documentation file was deleted.**
- The production rebuild replaced the prior hashed JS pair
  (`js/sma-portal.c9ef92195a58baf45dc7.js` and its `.LICENSE.txt`) with the
  new hashed pair (`js/sma-portal.088bb5be20e0f7bbe103.js` and its
  `.LICENSE.txt`). The build directory keeps 22 files before and after.

## 5. Backup and integrity verification

**Backup location:**
`D:\wamp64\www\wordpressProjects\_backups\p85-notifications-20261201-153517`
(created **before any modification**).

- **Files backed up:** 36 (every affected existing file, including every
  current `build/portal-app/**` artifact).
- **Manifest:** `SHA256-MANIFEST.csv` (path + SHA-256 per file).
- **Creation-time verification:** live and backup hashes matched the
  manifest; `BAD=0`.
- **Re-verification after the mission:** every backup file still matches its
  recorded SHA-256 (`badBackup=0`); no unexpected source/doc file is missing.
  - **20 of the 36 tracked files are byte-identical** to the backup.
  - **14 tracked files changed as intended:**
    - 7 source/test files: `src/Plugin.php`,
      `src/Portal/PortalRestController.php`, `frontend-portal/src/api.js`,
      `frontend-portal/src/app/PortalApp.jsx`,
      `frontend-portal/src/i18n/en.json`,
      `frontend-portal/src/i18n/fa.json`,
      `tests/security-phase1-static.php`;
    - 7 governance docs: `DECISIONS.md`, `ROADMAP.md`, `PROJECT_STATUS.md`,
      `ARCHITECTURE.md`, `CHANGELOG.md`, `QA_EVIDENCE.md`,
      `docs/decisions/open-decisions.md`.
  - 2 manifest rows are the superseded hashed portal JS pair, replaced by the
    rebuild (expected; see §4).
  - The build directory has 22 files before and after; 2 added / 2 removed
    (the hashed JS pair only).
  - All 5 newly created source/test/doc files
    (`PortalNotificationService.php`, `PortalNotificationController.php`,
    `NotificationsScreen.jsx`, `run-p85-notifications.php`,
    `portal-notifications.cy.jsx`, plus `p85-t5-notification-source.md` and
    this report) are additions with no prior file to back up.

## 6. Exact test results

All commands were executed in this mission. "Both runtimes" = PHP 8.2.27
(live WAMP runtime) and PHP 7.4.33
(`D:\wamp64\bin\php\php7.4.33\php.exe`).

### PHP

| Runtime | Suite | Command | Result |
|---|---|---|---|
| 8.2.27 | Phase 8.5 notifications | `php tests/unit/run-p85-notifications.php` | **18/18 PASS** |
| 7.4.33 | Phase 8.5 notifications | `php7.4.33 tests/unit/run-p85-notifications.php` | **18/18 PASS** |
| 8.2.27 | Static security harness | `php tests/security-phase1-static.php` | **620/620 PASS** (584 prior + 36 new) |
| 7.4.33 | Static security harness | `php7.4.33 tests/security-phase1-static.php` | **620/620 PASS** |
| 8.2.27 | Phase 8.1 access | `php tests/unit/run-p81-access.php` | **22/22 PASS** |
| 7.4.33 | Phase 8.1 access | `php7.4.33 tests/unit/run-p81-access.php` | **22/22 PASS** |
| 8.2.27 | Phase 8.2 portal | `php tests/unit/run-p82-portal.php` | **37/37 PASS** |
| 7.4.33 | Phase 8.2 portal | `php7.4.33 tests/unit/run-p82-portal.php` | **37/37 PASS** |
| 8.2.27 | Principal | `php tests/unit/run-p82-principal.php` | **17/17 PASS** |
| 7.4.33 | Principal | `php7.4.33 tests/unit/run-p82-principal.php` | **17/17 PASS** |
| 8.2.27 | Dokan adapter | `php tests/unit/run-p82-dokan-adapter.php` | **5/5 PASS** |
| 7.4.33 | Dokan adapter | `php7.4.33 tests/unit/run-p82-dokan-adapter.php` | **5/5 PASS** |
| 8.2.27 | Phase 8.3 financial | `php tests/unit/run-p83-financials.php` | **15/15 PASS** |
| 7.4.33 | Phase 8.3 financial | `php7.4.33 tests/unit/run-p83-financials.php` | **15/15 PASS** |
| 8.2.27 | Phase 8.4 client | `php tests/unit/run-p84-client.php` | **12/12 PASS** |
| 7.4.33 | Phase 8.4 client | `php7.4.33 tests/unit/run-p84-client.php` | **12/12 PASS** |
| 8.2.27 | Core notifications engine | `php tests/unit/run-core-notifications.php` | **15/15 PASS** |
| 7.4.33 | Core notifications engine | `php7.4.33 tests/unit/run-core-notifications.php` | **15/15 PASS** |
| 8.2.27 | Commercial financial (containment) | `php tests/unit/run-commercial-financial.php` | **9/9 PASS** |
| 7.4.33 | Commercial financial (containment) | `php7.4.33 tests/unit/run-commercial-financial.php` | **9/9 PASS** |

### Frontend

| Runtime | Suite | Command | Result |
|---|---|---|---|
| Node 26 / webpack 5.112.2 | Production build | `npm run build` | **PASS** — `sma-portal` emitted `js/sma-portal.088bb5be20e0f7bbe103.js`, `css/sma-portal.4c8b9564911e4e329719.css`, `css/sma-portal.rtl.css` |
| ESLint | changed/added portal sources | `npx eslint frontend-portal/src/screens/NotificationsScreen.jsx frontend-portal/src/api.js frontend-portal/src/app/PortalApp.jsx` | **PASS, exit 0** |
| Cypress 15.17 / Electron | New notifications component spec | `npx cypress run --component --browser electron --spec cypress/components/portal-notifications.cy.jsx` | **12/12 PASS** |
| Cypress 15.17 / Electron | Full component battery | `npx cypress run --component --browser electron` | **211/211 PASS across 32 specs** (199 prior + 12 new); `portal-screens.cy.jsx` 22/22, `client-portal.cy.jsx` 8/8 unchanged |

### Live environment probe (read-only; no writes)

| Environment | Check | Result |
|---|---|---|
| WordPress 7.1.5 / WooCommerce 10.4.3 / PHP 8.2.27 | Notification store inventory | No `%notif%` tables, post types, user meta or post meta; only admin notice options |
| WordPress 7.1.5 | Route registration after `rest_api_init` | Six accepted routes + 8.4 client route + `GET /portal/notifications`, all GET-only |
| WordPress 7.1.5 | Dokan | Installed but **inactive** (no Dokan class loaded) |

## 7. Security and Principal-isolation evidence

| Property | Evidence |
|---|---|
| Principal remains independent of the WordPress Administrator | Non-audience test: an Administrator holding `manage_options` (and even the Representative role) receives `403 no_identity`; the notification surface never derives a Principal from an admin id |
| Administrator accounts never become Principals automatically | Same denial; Principal resolution consumes the persisted Principal record, not `manage_options` |
| Participant identity and Principal validated server-side | Controller guard test + static pin (`currentUserId`, identity resolve, Principal resolve, 403) |
| No cross-Principal data mixing | No Principal-scoped notification source is read; the service explicitly does not use the Principal to widen data |
| Cross-user/role/vendor isolation | Requests ignore caller-supplied `user_id`, `recipient`, `principal`, `role` and injected `items`; rep 20, rep 21 and marketer 30 all receive the same honest empty projection |
| Client ownership independence preserved | Client resolver/route untouched; full 8.4 suite 12/12 and its 41 static assertions still pass |
| Financial screens remain read-only and unchanged | 8.3 suite 15/15; financial service untouched |
| No disclosure of engine internals | Response keys are exactly `read_only/status/reason/items/total`; secret title/body/email never appear |
| No mutation | No create/edit/delete/mark-read route or UI; ledger count unchanged after reads |
| No new engine registration | Static and unit source pins; plugin wiring contains no `NotificationTemplate/Trigger/Delivery` instantiation |

## 8. Regression results

- **Phase 8.1–8.4 suites:** all unchanged and green on both runtimes (22/22,
  33/33 on the 8.2 portal baseline plus the 4 added 8.5 section assertions
  making 37/37, 17/17, 5/5, 15/15, 12/12).
- **Core notifications engine:** 15/15 unchanged; commercial financial
  containment: 9/9 unchanged.
- **Static harness:** 620/620 (36 new Phase 8.5 pins, all prior pins intact).
- **Cypress:** 211/211 across 32 specs; the prior portal and client specs are
  unchanged and green.
- The `notifications` section is additive: the accepted 8.2 tests use
  `assertContainsAll`/`assertContainsNone`, and the accepted six-route static
  pin still counts exactly six routes.

## 9. Remaining blockers and deferred obligations

| Item | Status |
|---|---|
| §7-T5 per-user notification source, categories, ownership, read semantics, privacy | **OPEN — owner decision required** ([p85-t5-notification-source.md](p85-t5-notification-source.md)) |
| Durable Phase 4.7 ledger persistence | **BLOCKED** by the Phase 4.7 owner decision; not started |
| Live positive notification read | **NOT EXECUTED / IMPOSSIBLE TODAY** — no source exists; the honest unavailable state is the verified outcome |
| Cypress E2E for notifications | **NOT EXECUTED** — no authorized `SMA_E2E_BASE_URL`; E2E self-skips and is never counted as passing |
| Dokan-present acceptance | **NOT EXECUTED** — Dokan is installed but inactive; no activation was performed; the notification surface references no provider function |
| Phase 8.2 AC-16 live legacy-link battery | **REMAINS NOT EXECUTED** from 8.2; unchanged |
| Android/iOS/other browsers, accessibility audit beyond aria roles | **NOT EXECUTED** — no authorized environment |
| Phase 8.6 hardening / Phase 9 notification system | **NOT STARTED** — no authorization |

No claim is made that unexecuted live E2E, Dokan-present or
environment-dependent checks passed.

## 10. Verdict

**READY FOR OWNER ACCEPTANCE**

Phase 8.5 delivers the authorized existing-notifications display boundary
honestly: authorization, Principal resolution, read-only projection, typed
unavailable/empty states, localization, RTL/LTR, refusal of unapproved
payloads, and focused security/isolation tests. It creates no notification
system, no storage, no delivery, no mutation and no new engine registration.
T5 is explicitly recorded as owner-unresolved with its exact questions and
impact; the milestone does not claim Product Owner acceptance.
