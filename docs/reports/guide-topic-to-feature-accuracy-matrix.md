# Guide-topic-to-feature accuracy matrix

Date: 2026-12-15
Plugin: `synergy-multivendor-agents`
Mission: final product gap closure and release readiness

Each row maps one guide topic to the feature it describes and to the check that
proves the described behaviour exists. "Verified by" names the test file. A
topic that describes an unavailable operation must say so; those rows are
marked **stated limitation**.

## 1. Administrator guide

| Topic | Feature / route | Verified by | Accuracy state |
| --- | --- | --- | --- |
| `admin-entry` | `page=synergy-systems` app shell | `00-admin-menu-navigation`, `01-admin-auth-access` | accurate |
| `navigation-context` | Principal switcher + `/principals` | `13-principal-switcher`, `run-p82-principal.php` | accurate |
| `roles-boundaries` | Six actor categories; manager binding separate from admin association | `run-principal-panel.php`, spec 27 | accurate (updated in this mission) |
| `principals-access` | Grant/revoke admin association | `run-p82-principal.php`, `13-principal-switcher` | accurate |
| `principals-claim-provider` | Claim, revalidate, legacy mapping | `run-p82-principal.php` | accurate |
| `principals-managers` | Business Manager bind/revoke card | `run-principal-panel.php`, spec 27 | accurate (new in this mission) |
| `principals-escalations` | Escalation list + resolve | `run-principal-panel.php`, spec 27 | accurate (new in this mission) |
| `representatives-browse` | List, create, detail, edit | `04-representatives-detail`, `run-admin-app-locale.php`, spec 27 | accurate (updated) |
| `representative-override` | Per-representative defaults | `24-admin-defaults-and-settlement` | accurate |
| `verifications` | Approve/reject documents | `05-verification-workflow` | accurate |
| `marketers-overview` | Marketer list + enrollment status change | `run-admin-app-locale.php`, spec 27 | accurate (updated) |
| `affiliates-overview` | Affiliate list + enrollment status change | `run-admin-app-locale.php`, spec 27 | accurate (updated) |
| `customers-scope` | Customers list/create/edit | `run-admin-app-locale.php`, spec 27 | accurate (updated) |
| `agreements-view` | List, create, templates, status change | `run-admin-app-locale.php`, spec 27 | accurate (updated) |
| `agreement-governance` | Party authority vs oversight | `run-p82-agreements.php` | accurate |
| `commissions-orders` | Order commission view | `22-read-model-endpoints`, `23-dashboard-data` | accurate |
| `commission-obligations` | Register obligation, process refund | `run-p7-*` unit suites | accurate |
| `commission-settings` | Category commission rules | `run-p7-*` unit suites | accurate |
| `financial-adjustments` | Adjustment posting | `run-p7-*` unit suites | accurate |
| `withdraw-list` | Withdrawal list, decision reason, history | `06-withdraws-list-status`, `12-withdraw-status-write` | accurate |
| `withdraw-decision` | Approve/reject with immutable amount | `12-withdraw-status-write`, `24-admin-defaults-and-settlement` | accurate |
| `settlement-module` | Module switch | `24-admin-defaults-and-settlement` | accurate |
| `settlement-batches` | Batch list, create draft, lifecycle | `24-admin-defaults-and-settlement`, spec 27 | accurate (updated) |
| `settlement-eligibility-holds` | Eligibility read, set/release hold | `run-p7-*` unit suites | accurate |
| `settlement-sandbox` | Test adapter only, no real transfer | `run-p7-*` unit suites, security harness | accurate |
| `products-catalogue` | Price/stock update | `08-products-search-param` | accurate |
| `orders-woocommerce` | Orders stay WooCommerce records | `22-read-model-endpoints` | accurate |
| `notifications` | Notification list + retry | `14-notifications-admin` | accurate |
| `notifications-bulk-analytics` | Settings, bulk, analytics | `18-notification-screens` | accurate |
| `reports` | Charts + CSV export | `20-visual-acceptance` | accurate |
| `audit` | Append-only audit trail | `run-admin-app-locale.php`, security harness | accurate |
| `defaults` | Three-layer defaults precedence | `24-admin-defaults-and-settlement` | accurate |
| `modules` | Module switches | `24-admin-defaults-and-settlement` | accurate |
| `security-boundaries` | Server-side authorization | `security-phase1-static.php` | accurate |
| `common-errors` | Error codes and fixes | `run-admin-app-locale.php` | accurate |
| `recovery-maintenance` | Maintenance and recovery | manual review | accurate, not automated |

## 2. Principal guide

| Topic | Feature / route | Verified by | Accuracy state |
| --- | --- | --- | --- |
| `principal-identity` | Binding, scope, read-only panel | `run-principal-panel.php`, spec 27 | accurate |
| `subordinates-review` | `/portal/principal/subordinates` | `run-principal-panel.php`, spec 27 | accurate |
| `agreements-review` | `/portal/principal/agreements` | `run-principal-panel.php`, spec 27 | accurate |
| `escalation-request` | Submit escalation (`show_if: principal_manager`) | `run-principal-panel.php`, spec 27 | accurate |
| `customers-review` | `/portal/principal/customers` | `run-principal-panel.php`, spec 27 | accurate |
| `commissions-review` | `/portal/principal/commissions` | `run-principal-panel.php`, spec 27 | accurate |
| `help-open` | Help screen navigation | `run-help-center.php`, spec 27 | accurate |

## 3. Representative guide

| Topic | Feature / route | Verified by | Accuracy state |
| --- | --- | --- | --- |
| `portal-sections` | Portal navigation | `17-portals-representative-client` | accurate |
| `agreements-view` | Own agreements | `17-portals-representative-client` | accurate |
| `supervision-supervise` | Supervised marketers (`show_if: supervises_marketers`) | `run-help-center.php`, spec 26 | accurate |
| `financials-view` | Own finances | `17-portals-representative-client` | accurate |
| `legacy-pages` | Legacy pages link | `17-portals-representative-client` | accurate |
| `notifications` | Own notifications | `17-portals-representative-client` | accurate |

## 4. Marketer guide

| Topic | Feature / route | Verified by | Accuracy state |
| --- | --- | --- | --- |
| `portal-sections` | Portal navigation | `25-marketer-portal` | accurate |
| `agreements-view` | Own agreements | `25-marketer-portal` | accurate |
| `supervision-view` | Own supervised network | `25-marketer-portal` | accurate |
| `orders-view` | Attributed orders | `25-marketer-portal` | accurate |
| `contact-access` | Customer contact (`show_if: contact_access`) | `run-help-center.php`, spec 26 | accurate |
| `financials-view` | Own finances | `25-marketer-portal` | accurate |
| `notifications` | Own notifications | `25-marketer-portal` | accurate |

## 5. Affiliate guide

| Topic | Feature / route | Verified by | Accuracy state |
| --- | --- | --- | --- |
| `portal-sections` | Portal navigation | `17-portals-representative-client`, spec 26 | accurate |
| `agreements-view` | Own agreements | spec 26 | accurate |
| `active-affiliations` | Active affiliations | spec 26 | accurate |
| `financials-view` | Own finances | spec 26 | accurate |
| `notifications` | Own notifications | spec 26 | accurate |

## 6. Customer guide

| Topic | Feature / route | Verified by | Accuracy state |
| --- | --- | --- | --- |
| `own-orders` | Client portal own orders | `17-portals-representative-client`, spec 26 | accurate |
| `become-representative` | Representative sign-up path | `17-portals-representative-client` | accurate |

## 7. Topics that state a limitation

No administrator topic now states that a delivered operation is unavailable.
The previous statements about representative creation, agreement creation,
settlement batch creation and customer administration were removed because the
operations now exist. The remaining limitations are stated where they are true:

* Marketer/affiliate enrollment creation, parent change and level change stay
  with the participant services (status change only in the app).
* The Principal panel is read-only; changes go through escalations.
* Payment dispatch uses only the isolated test adapter.

## 8. Honest gaps

* `recovery-maintenance` is checked by reading only; no automated test drives a
  maintenance window.
* The matrices name the covering test, not a per-sentence proof. A guide edit
  can still drift from the UI without a test failure.
