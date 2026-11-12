# Release Gates — Synergy Multivendor Agents

Minimum bar for every release, feature merge, and bug-fix batch. Exception
handling rules are at the bottom; exceptions must be explicit and recorded.

## Mandatory gates (must pass, no exceptions)

| # | Gate | Command | Applies when |
|---|---|---|---|
| 1 | PHP syntax (both supported runtimes) | `php -l` with PHP **7.4.33** **and** **8.2.27** on every changed PHP file | any PHP file change |
| 2 | Static security harness | `npm run test:php:static` (161 assertions, exit 0) | any PHP change |
| 3 | Unit validation tests | `npm run test:php:unit` (18/18, exit 0) | any PHP change; mandatory for `UpdateProductApi` / `UpdateProductByBotApi` / price-ID paths |
| 4 | Regression test for each bug fix | new/updated test that fails on pre-fix behavior (unit or integration per matrix) | every bug fix |
| 5 | Security regression set | full `test:php` pair + integration suite when operational + allowed-and-denied cases for the touched security surface | every security change |
| 6 | Honest reporting | results recorded with exact commands, versions, pass counts; skipped tests listed with reasons | always |

## Conditional gates (blocked ≠ skipped; the blocker is the deliverable)

| # | Gate | Command | Unblocks when |
|---|---|---|---|
| 7 | PHPUnit full suite | `npm run test:phpunit` | `composer update` on a networked machine vendored `phpunit/phpunit ^9.6` |
| 8 | Integration/REST/AJAX security suite | `npm run test:phpunit:integration` | dedicated isolated WP+WooCommerce+Dokan env per `tests/integration/README.md` |
| 9 | Cypress component tests (APPROVED STANDARD) | `npm run test:cypress:component` (9 specs / 25 tests, exit 0) | a change to `frontend-admin/src/**` shared components/features, webpack config, or dependencies; executes on the already-installed Cypress 15.17.0 Electron binary (no browser download required) |
| 10 | Cypress E2E (APPROVED STANDARD; admin React app) | `npm run test:cypress:e2e` | dedicated isolated WP test instance via `SMA_E2E_BASE_URL` (+ `SMA_E2E_USER`/`SMA_E2E_PASSWORD`). Without `SMA_E2E_BASE_URL` the suite SELF-SKIPS (13 tests in 3 specs via `cypress/support/e2e-gate.js`, explicit reason, exit 0) and is reported NOT EXECUTED — never passing. The legacy Playwright layer (`npm run test:e2e`, 21 tests, same self-skip contract) is retained only as a legacy mirror, not the standard |
| 11 | Change-scope verification | file-list/mtime diff against the recorded baseline showing only intended files changed | every change batch |

## Frontend gates (Phase 3, mandatory for `frontend-admin/` + `e2e/` changes)

| # | Gate | Command | Notes |
|---|---|---|---|
| F-1 | Frontend jest battery (green baseline pending Cypress migration) | `npm test` (18 suites; unit + msw integration) | Must be **ALL-GREEN (137 tests including the former `[KNOWN DEFECT D-1]` DataGrid-v8 tests, now stronger positive contracts)** — any red test remains a release blocker: fix the product or record it as a documented defect with owner approval. Retained until the documented jest→Cypress coverage-equivalence migration completes (see test-matrix.md) |
| F-2 | No false green for E2E | `npm run test:cypress:e2e` (standard) and/or `npm run test:e2e` (legacy) exit may be 0 only if every test is SKIPPED with the explicit SMA_E2E_BASE_URL reason, or all executed tests PASS | A run that reports failed E2E tests cannot be waived as "environment missing" silently — the missing variable/credentials must be named |
| F-3 | Lint | `npm run lint` (0 errors; pre-existing warnings tracked) | [KNOWN DEFECT] test warnings are allowed; new *product-side* warnings need a written rationale |
| F-4 | Production build | `npm run build` (webpack compiled successfully) | any change to `frontend-admin/src/**`, webpack config, or dependencies |

## Release closing checklist

1. Gates 1–6, the F-gates (for frontend changes), and all operational
   conditional gates pass; non-operational
   gates are listed with their exact blocker (as in the Phase 1.2 report):
   **a release may ship with a gate BLOCKED only if the blocker is
   environmental, documented, and not safety-related.**
2. Every regression test added since the last release is green.
3. No test was deleted or weakened without an explicit, written rationale.
4. Skipped tests, environment limitations, and known flaky tests are listed
   in the release notes.
5. Existing backup zips in the plugin root are intact.

## Exceptions

- Documentation-only changes are exempt from gates 3–5.
- Offline machines may omit gate 7 only while the PHPUnit suite contains no
  executable PHPUnit tests (current scaffold state); once PHPUnit tests
  exist, gate 7 becomes mandatory wherever the vendor directory is present,
  and `test:php` remains the offline floor.
- A gate may be temporarily waived only by written record (who, why, when,
  exact risk) in the change report. Silence is not an exception.

## Anti-fabrication rules

- Never report a suite as passing unless it was executed in the recorded
  environment.
- Never substitute a source scan for a test and imply equivalence.
- Never merge a fix whose regression test fails (or is not executable in a
  documented way).
