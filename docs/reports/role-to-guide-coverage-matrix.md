# Role-to-guide coverage matrix

Date: 2026-12-15
Plugin: `synergy-multivendor-agents`
Mission: final product gap closure and release readiness

This matrix shows which role receives which guide, through which route, and
which server check decides the role. The server is the authority. A hidden
navigation item is never an authorization control.

## 1. Guide delivery per role

| Role | Resolved by | Guide | Route | Server gate | Flags that change content | Chapters | Topics | Guide file |
| --- | --- | --- | --- | --- | --- | --- | --- | --- |
| Site Administrator | WordPress capability `manage_options` | `admin` | `GET /wp-json/sma-admin/v1/help` | `AccessManager::CAP_MANAGE_OPTIONS` | none | 13 | 30 | `src/Help/content/admin.{en,fa}.json` |
| Principal / Business Manager | Durable binding in option `sma_principal_managers` (`PrincipalManagerService`), resolved by `PortalIdentityResolver` / `PrincipalResolver` | `principal` | `GET /wp-json/sma-commercial/v1/portal/help` | Participant identity + principal binding; admin accounts refused; multiple bindings fail closed | `principal_manager` | 6 | 7 | `src/Help/content/principal.{en,fa}.json` |
| Representative | WordPress role `representative` + active vendor mapping | `representative` | `GET /wp-json/sma-commercial/v1/portal/help` | `PortalIdentityResolver` | `supervises_marketers` | 6 | 7 | `src/Help/content/representative.{en,fa}.json` |
| Marketer | Active marketer enrollment profile | `marketer` | `GET /wp-json/sma-commercial/v1/portal/help` | `PortalIdentityResolver` | `contact_access` | 7 | 7 | `src/Help/content/marketer.{en,fa}.json` |
| Affiliate | Active affiliate enrollment profile | `affiliate` | `GET /wp-json/sma-commercial/v1/portal/help` | `PortalIdentityResolver` | none | 4 | 5 | `src/Help/content/affiliate.{en,fa}.json` |
| Customer | WooCommerce customer identity | `customer` | `GET /wp-json/sma-commercial/v1/portal/client-help` | Client identity resolver | none | 1 | 2 | `src/Help/content/customer.{en,fa}.json` |

## 2. Cross-role refusal matrix

| Caller | Admin help route | Participant help route | Customer help route | Principal routes |
| --- | --- | --- | --- | --- |
| Anonymous | 401/403 | 401/403 | 401/403 | 401/403 |
| Administrator | 200 (`admin`) | 403 (no participant identity) | 403 | 403 (no manager binding) |
| Principal / Business Manager | 403 | 200 (`principal`) | 403 | 200 (own scope only) |
| Representative | 403 | 200 (`representative`) | 403 | 403 |
| Marketer | 403 | 200 (`marketer`) | 403 | 403 |
| Affiliate | 403 | 200 (`affiliate`) | 403 | 403 |
| Customer | 403 | 403 | 200 (`customer`) | 403 |

Verified by `tests/unit/run-help-center.php` (88 assertions),
`tests/unit/run-principal-panel.php` (7 tests) and
`cypress/e2e/26-help-center.spec.cy.js` + `cypress/e2e/27-principal-panel-and-admin-workflows.spec.cy.js`.

## 3. Language and direction coverage

| Guide | English | Persian | Direction | Parity check |
| --- | --- | --- | --- | --- |
| admin | yes | yes | RTL in `fa_IR` | chapter/topic id parity in `run-help-center.php` |
| principal | yes | yes | RTL in `fa_IR` | parity in `run-help-center.php` and `run-principal-panel.php` |
| representative | yes | yes | RTL in `fa_IR` | parity in `run-help-center.php` |
| marketer | yes | yes | RTL in `fa_IR` | parity in `run-help-center.php` |
| affiliate | yes | yes | RTL in `fa_IR` | parity in `run-help-center.php` |
| customer | yes | yes | RTL in `fa_IR` | parity in `run-help-center.php` |

## 4. Screenshot evidence

| Guide | Screenshot | State |
| --- | --- | --- |
| admin | `docs/reports/evidence/help-center-2026-12-15/admin-guide.png` | captured (Persian) |
| representative | `docs/reports/evidence/help-center-2026-12-15/representative-guide.png` | captured (Persian) |
| marketer | `docs/reports/evidence/help-center-2026-12-15/marketer-guide.png` | captured (Persian) |
| affiliate | `docs/reports/evidence/help-center-2026-12-15/affiliate-guide.png` | captured (Persian) |
| customer | `docs/reports/evidence/help-center-2026-12-15/customer-guide.png` | captured (Persian) |
| principal | Cypress screenshot `principal-panel/overview` from spec 27 | captured in the spec 27 run (see the final report for the result) |

English screenshots were not captured. The English payload is verified by the
API assertions in specs 26 and 27, not by a screenshot.

## 5. Honest gaps

* The administrator guide is long (13 chapters, 36 topics). It is checked for id parity and
  for the new operations, but no automated test reads every sentence against
  the UI.
* The principal guide covers the read-only panel and escalation flow. It does
  not document administrator-only actions, by design.
* No screenshot exists for the English locale.
