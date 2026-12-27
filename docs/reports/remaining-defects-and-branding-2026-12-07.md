# Remaining Defects, Representative Portal & Product Branding

> Date: 2026-12-07. Mission scope: PD-04, PD-05, PD-06, PD-07 and the
> **Synergy Commerce Partners** display-name update. No Phase acceptance is
> declared; this report is evidence for Product Owner review. Every test number
> below is from an actual run in this mission. Skipped tests are never counted
> as passing.

## 1. Item status

| Item | Status | Evidence |
|---|---|---|
| PD-04 — Canonical portal asset loading | **FIXED** | Component + live E2E on both canonical URLs; unrelated endpoint loads no bundle |
| PD-05 — Dokan-mapped Representative coverage | **FIXED / COVERAGE UNBLOCKED** | Deterministic vendor + agreement fixture; mapped dashboard renders real principal-scoped data; denial path retained |
| PD-06 — Unknown Admin App hash routes | **FIXED** | Catch-all redirects to `/dashboard`; component + live E2E (redirect, reload, valid parameterized route) |
| PD-07 — Verification menu counter formatting | **FIXED** | Space + core `awaiting-mod`/`pending-count` markup; live E2E asserts badge is separate |
| Product display name | **DONE** | Top-level menu label + admin-app title = “Synergy Commerce Partners” |

## 2. PD-04 — Canonical portal asset loading

**Root cause (confirmed on the live WordPress before changing code).**
`add_rewrite_endpoint()` records the endpoint as *present with an empty value*
on the canonical URL:

| URL | `$wp->query_vars` | old guard result |
|---|---|---|
| `/my-account/synergy-portal/` | `["pagename":"my-account","synergy-portal":""]` | rejected `''` → no enqueue |
| `/my-account/synergy-portal/detail/` | `["…","synergy-portal":"detail"]` | loaded |
| `/my-account/orders/` | key absent | rejected |

Both asset classes treated `''` as “not the portal view”.

**Fix (one guard per class, as proposed and verified correct here):**

```php
// AgentPortalAssets::isPortalView() / ClientPortalAssets::isClientView()
if ( false === get_query_var( ENDPOINT, false ) ) {
    return false;
}
```

Empirically in this WordPress build, `get_query_var( ENDPOINT, false )` returns
`''` when the endpoint query var is present (canonical URL), `'detail'` for a
trailing segment, and `false` on every other My Account page — exactly the
distinction required. Authentication/authorization and the fail-closed REST
layer are unchanged; visibility only.

**Coverage:** portal E2E asserts canonical URLs for the representative and the
client, a trailing segment for both, and an unrelated endpoint
(`/my-account/orders/`) that must load neither bundle nor mount. The PHP portal
unit case that previously encoded the defect (`query var ''` ⇒ no assets) was
updated to the corrected contract: canonical `''` enqueues, trailing `detail`
enqueues, absent key does not.

## 3. PD-05 — Dokan-mapped Representative

**Fixture (supported contracts, no Dokan modification).**
`tests/live/verification-fixture.php` now also creates:

- `sma_e2e_portal_vendor` — WordPress `seller` role plus the standard Dokan 4.x
  seller user meta (`dokan_enable_selling = yes`,
  `dokan_profile_settings[store_name] = "SMA E2E Vendor Store"`). Verified with
  `dokan_get_vendor()` / `dokan_get_store_info()`.
- `sma_e2e_mapped_rep` — `representative` role, documents approved, and ONE
  **active** `representatives` agreement (vendor = the fixture vendor, party =
  the mapped representative). The agreement is written through
  `CommercialGateway::insertAgreement()` — the exact persistence path
  `RepresentativeAgreementService` uses — with a real
  `AgreementVocabulary::historyEntry`. The commercial module option
  (`sma_commercial_modules`) is deliberately **not** enabled by the fixture.

The first portal request runs the real lifecycle and idempotently creates the
`provider:dokan:<vendor id>` Principal — no bypass, no injected Principal.

**Verified behavior (live, canonical URL):** bundle loads; portal shell RTL;
principal label = `SMA E2E Vendor Store`; role = نماینده; agreements card = 1
with “فعال: 1”; Agreements screen lists exactly one row (نمایندگی / فعال); no
denial panel. The unmapped representative still receives
“دسترسی شما به این پورتال مجاز نیست.” and no dashboard. Client isolation is
proven both ways from the DOM: each client sees its own order id and never the
other’s.

**Cleanup evidence.** `delete` removed users #189–#194 (all four fixture
accounts + both clients), agreement post #718, the fixture order(s) and hidden
product, and the Principal row created for vendor #191 plus its audit/admin
rows. Post-delete verification: `principal_key` table returned to its original
three rows (`single_vendor:site:1`, `provider_vendor:dokan:999001`,
`provider:dokan:181`), `rep_agreements_total=0`, all fixture logins `absent`.

## 4. PD-06 — Unknown Admin App routes

The wildcard child previously rendered `<Dashboard />` while leaving the
invalid hash addressable (content swap, not a resolved route). It now is:

```jsx
{ path: '*', element: <Navigate to="/dashboard" replace /> }
```

No new routing system; the existing hash router is unchanged otherwise.
Component coverage: unknown hash ends at `#/dashboard` with dashboard content;
`#/representatives/7` is not swallowed by the fallback. Live coverage: visiting
`admin.php?page=sma-admin#/no-such-screen` resolves to `#/dashboard`, renders
the real app, and survives a reload on the same hash.

## 5. PD-07 — Verification counter label

`RepresentativeAdmin::synergy_admin_page_menu()` previously appended
`<span class="awaiting-mod">%d</span>` with no separator, which read as
`تاییدات نمایندگان1`. The menu title is now:

```php
$verification_label = esc_html__( 'Representative verifications', 'synergy-ma-trans' );
if ( $notification_count ) {
    $verification_label .= ' ' . sprintf(
        '<span class="awaiting-mod"><span class="pending-count">%d</span></span>',
        (int) $notification_count
    );
}
```

The space plus the core wp-admin badge markup (the same nested pattern core
uses for pending comments) gives the Persian RTL menu a visually separate
counter. Menu slug `synergy-systems`, submenu slug, callback, position and the
count query are unchanged. Live E2E asserts the badge text is digits and the
link text ends with whitespace + count.

## 6. Product display name

- Top-level admin menu title and label: `Synergy Systems` →
  `Synergy Commerce Partners` (`src/RepresentativeAdmin.php`).
- Admin-app product title (sidebar/header, both locales):
  `Synergy Representatives` / `سیستم مدیریت نمایندگان سینرژی` →
  `Synergy Commerce Partners` / `شرکای تجاری سینرژی`
  (`frontend-admin/src/i18n/{en,fa}.json`).

Unchanged: plugin directory and filename, plugin header (`Synergy Multivendor
Agents`), slug `synergy-multivendor-agents`, menu ID `synergy-systems`, text
domain, REST namespaces, table/option names, PHP namespaces, asset handles and
the Principal/Vendor/Representative/Marketer vocabulary. Submenu labels were
not renamed.

## 7. Files changed

Product:

1. `src/Portal/AgentPortalAssets.php` — canonical guard.
2. `src/Portal/ClientPortalAssets.php` — canonical guard.
3. `src/RepresentativeAdmin.php` — product label, PD-07 markup.
4. `frontend-admin/src/app/router.jsx` — PD-06 redirect.
5. `frontend-admin/src/i18n/en.json`, `frontend-admin/src/i18n/fa.json` —
   product title.
6. Built artifacts in `build/admin-app`, `build/portal-app` (webpack output).

Tests / fixtures:

7. `tests/live/verification-fixture.php` — vendor, mapped rep, agreement,
   Principal cleanup.
8. `tests/unit/run-p82-portal.php` — corrected PD-04 contract.
9. `cypress/e2e/00-admin-menu-navigation.spec.cy.js` — new label, PD-07 badge,
   PD-06 live redirect/reload.
10. `cypress/e2e/17-portals-representative-client.spec.cy.js` — canonical
    URLs, mapped dashboard, retained denial/isolation, unrelated endpoint.
11. `cypress/components/router-shell-jest.cy.jsx` — redirect + parameterized
    route.

Docs: this report and `docs/testing/test-matrix.md` (Addendum 3).

## 8. Backup and governance

- Backup: `D:\wamp64\wordpressProjects\wp-content\_backups\p10-mission2-20261207-170736`
- SHA-256 manifest: 12 files, `sha256sum -c` → **12 OK / 0 FAILED**, exit 0.
- Note: `tests/unit/run-p82-portal.php` was identified as affected only after
  the first full PHP pass failed. Its pre-change content was captured into the
  backup afterwards by reversing the single known replacement (verified
  `reversed=1`); it is included in the manifest and verifies OK.
- No user-managed PowerShell helper was touched. No Dokan file or option was
  modified. The commercial module option was not enabled.

## 9. Tests executed

| Suite | Command shape | Result |
|---|---|---|
| Targeted component | `cypress run --component --spec router-shell-jest` | 6/6 pass, exit 0 |
| Full component | `cypress run --component` | **36 specs / 240 tests — 240 pass, 0 fail**, exit 0 |
| Targeted E2E | specs 00 + 17 + 05 | **17/17 pass**, exit 0 |
| Spec 00 after PD-06 live test | spec 00 | **9/9 pass**, exit 0 |
| Full E2E (final authoritative) | all specs, fixture seeded, `video=false` | **17 specs / 59 tests — 55 passing, 0 failing, 4 skipped**, exit 0 |
| PHP unit runners | 39 × `tests/unit/run-*.php` | 39 runners; first pass 38 OK + 1 stale PD-04 assertion → fixed; `run-p82-portal` re-run **37/37**, `run-p84-client` **12/12** |
| PHP static/contract | `tests/security-phase1-static.php`, `tests/verify-phpunit-modes.php` | exit 0; contract cases 5/5 |
| ESLint | `npx eslint frontend-admin frontend-portal` | **0 errors, 9 pre-existing warnings**, exit 0 |
| Production build | `npx webpack --mode production` | exit 0 (admin + portal bundles rebuilt) |

The 4 skips are the Dokan-absent gated cases in spec 16 (they passed 4/4 during
the audited absent window in the previous mission; Dokan is active in this one).

E2E screenshots were captured by the specs
(`cypress/screenshots/17-portals-representative-client.spec.cy.js/portals/`,
`…/00-admin-menu-navigation.spec.cy.js/…`). They were not opened for a manual
visual review in this mission; the assertions above are the reviewed evidence.

## 10. Environment restoration

- Fixtures deleted (see §3); all six fixture logins absent; agreement and
  product options cleared; Principal table back to its original three rows.
- Site `http://projects.test/` = **200**, canonical portal URL = **200**.
- Dokan: `dokan_active=yes`, 8 plugins, digest
  `c04d9f60f242ef6840dbfdb60cfca98550acfb21f1dc95fe69dbaccfc96ef8ec` —
  byte-identical to the audited baseline.
- Plugin root Markdown files: only `README.md`.

## 11. Limitations

1. The 4 Dokan-absent gated E2E cases remain skipped while Dokan is active.
2. Real multi-process MySQL/payment guarantees and PHPUnit integration remain
   outside this environment (unchanged from the previous report).
3. The fixture agreement is persisted while the commercial module option is
   OFF. This is test data created through the gateway’s supported persistence
   path (the service’s module gate would otherwise refuse it), and it is
   removed by `delete`. No product configuration was turned on.

## 12. Git

No Git command was intended or required. One **read-only `git status`** was
executed inadvertently as part of an environment check; it made no change. No
staging, commit, branch, checkout, reset, merge or push was performed.

## 13. Scope confirmation

Work is limited to the five authorized items and their regression coverage.
No unrelated product behavior, menu identifiers, routes, capabilities, database
structures, Dokan installation/configuration, plugin technical identity, or
PowerShell helper was changed. Implementation completion and these results are
evidence for Product Owner review, not Phase acceptance.
