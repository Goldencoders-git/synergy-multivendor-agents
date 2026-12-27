# WP10-3 Corrective Side Phase Evidence Manifest — 2026-12-23/24

Folder: `docs/reports/evidence/wp10-3-corrective-2026-12-23/`
Mission: Corrective side phase after WP10-3 (WP10-3-D01 fix, WP10-3-C01 test
coverage correction, WP10-3-E01 runtime drift investigation).
Report: `docs/phases/phase-10/CORRECTIVE-SIDE-PHASE-WP10-3-EXECUTION-REPORT.md`.

Verify the evidence from the plugin root:

```bash
(cd docs/reports/evidence/wp10-3-corrective-2026-12-23 && sha256sum -c SHA256SUMS)
```

`SHA256SUMS` covers the evidence files in this folder and excludes itself.

| File | Content | Result |
| --- | --- | --- |
| `prefix-reproduction.log` | Pre-fix reflection (PHP 8.2.27 and 7.4.33) and live curl reproduction on fixture product 1569 | TypeError both classes; measured HTTP 200 with fatal HTML body; writes persisted (`170000`/`160000`; bot `1`) |
| `postfix-verification.log` | Post-fix reflection, valid curl calls for both endpoints, invalid 400/404 cases, guest 401, subscriber 403, state inspection after each step | Both endpoints HTTP 200 JSON `{"success":true}` with persisted state; invalid 400/404; guest 401; subscriber 403; state unchanged on refusal |
| `postfix-attempt1-gets-return-type-error.log` | Intermediate post-fix attempt before the `get_items()` return-type fix | TypeError `get_items(): WP_REST_Response, WP_Error returned`; HTTP 200 fatal HTML |
| `php-lint-affected.log` | `php -l` for both endpoint files and fixture under PHP 8.2.27 and 7.4.33; `node --check` on Spec 02 | No syntax errors; JS syntax OK |
| `php-unit-runners-8.2.27.log`, `php-unit-runners-7.4.33.log` | `tests/unit/run.php` validation runner | 18 passed, 0 failed on each runtime |
| `php-unit-targeted-8.2.27.log`, `php-unit-targeted-7.4.33.log` | `run-admin-app-rest.php` and `run-p82-dokan-adapter.php` | 20/20 and 5/5 pass on each runtime |
| `static-harness-8.2.27.log`, `static-harness-7.4.33.log` | `tests/security-phase1-static.php` | 745 assertions passed on each runtime |
| `cypress-02-corrected.log` | Final Spec 02 run with temporary fixture admin | 9 tests, 9 passing, 0 failing, 0 pending, 0 skipped, exit 0, 6:39 |
| `cypress-03-08-dependent.log` | Dependent Spec 03 and Spec 08 run | Spec 03 4/4, Spec 08 1/1; 5 passing, exit 0, 0:43 |
| `cypress-02-corrected-attempt1.log` | Attempt 1: environment proxy blocked Cypress before tests | Superseded by final run |
| `cypress-02-corrected-attempt2-timeout.log` | Attempt 2: wrong intercept alias caused a wait timeout in product test 1 (test-locator issue; no assertion weakened) | Superseded by final run |
| `cypress-02-attempt2-failure.png` | Failure screenshot of attempt 2; also shows the Dokan Follow Store notice (O-03) | Historical attempt evidence |
| `e01-runtime-baseline.txt` | Read-only WP-CLI runtime probe: WP 7.2 / DB 64486, PHP 8.2.27 CLI, MySQL 9.1.0, WC 10.4.5, Dokan 5.3.11, HPOS enabled/created/sync no, Dokan function probes, seller users, active plugins, endpoint routes and callable permission callbacks | Recorded 2026-12-23T22:18:06Z |
| `e01-tooling-versions.txt` | Web headers (Apache/PHP 8.2.27), PHP 8.2.27, PHP 7.4.33, Node 26.13.1, npm 12.2.2, Cypress 15.17.0, PHPUnit 9.6.38, MySQL 9.1.0 | Recorded 2026-12-24T14:56:01Z |
| `e01-dokan-probe.txt` | Read-only `tests/live/probe-dokan.php` | Adapter `dokan`: available true, operational true, vendor_lookup true, store_lookup true |
| `e01-timeline-compatibility.txt` | File timestamps (mtime/ctime), WP10-1 inventory mtime, WP10-2 run start/end markers, core/Dokan files newer than run start count, upgrade directories, plugin/WC/Dokan headers, HPOS declaration inspection, Dokan integration references | Timeline supports WP10-2 applicability to current runtime; historical versions not logged (explicit uncertainty) |
| `wp-debug-log-corrective-extract.txt` | Read-only WordPress debug-log extract, final capture after all runs | Pre-fix 2 `build_response` fatals (21:53 UTC) + 8 `get_items` fatals (21:55 UTC); no product-endpoint fatal after fix; one unrelated WooCommerce admin-ajax timeout fatal at 24-Dec-2026 11:36:25 UTC (O-05) |
| `wp10-3-evidence-reverify.log` | SHA-256 verification of preserved WP10-3 evidence (`release-candidate-2026-12-23/SHA256SUMS`) | 17/17 OK |
| `cleanup-and-health.log` | Fixture reset, probe admin reset, read-only cleanup check, HTTP health check | Product, option, viewer and probe admin absent; home 200; REST 200; maintenance no |
| `corrective-changed-files.sha256` | SHA-256 of the changed endpoint files, changed Spec 02 and new fixture | Recorded |
| `EVIDENCE-MANIFEST.md` | This manifest | Present |

Notes:

- The WordPress debug log (`wp-content/debug.log`) is outside the plugin
  folder and was read only; only the bounded extract is copied here.
- `wp-content/plugins/dokan-lite` and WooCommerce plugin headers were read
  read-only for compatibility declarations; no file outside this plugin was
  modified.
- Temporary fixture records (`SMA E2E Product Write Fixture` product,
  `sma_e2e_product_viewer`, `sma_e2e_csp_admin`) and `/tmp` scripts/screenshots
  were removed; cleanup results are in `cleanup-and-health.log`.
- No WP10-4 work was performed. No accepted Phase 9, WP10-2 or WP10-3 record
  was modified.
