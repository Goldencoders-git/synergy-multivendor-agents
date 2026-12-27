# WP10-3 Evidence Manifest — 2026-12-23

Folder: `docs/reports/evidence/release-candidate-2026-12-23/`
Mission: WP10-3 — Release-candidate integration verification (read-only).
Report: `docs/phases/phase-10/WP10-3-EXECUTION-REPORT.md`.

This folder holds the WP10-3 evidence files. Verify them from the plugin root:

```bash
(cd docs/reports/evidence/release-candidate-2026-12-23 && sha256sum -c SHA256SUMS)
```

`SHA256SUMS` covers the WP10-3 evidence files in this folder and excludes
itself.

| File | Content | Result |
| --- | --- | --- |
| `candidate-source-manifest.sha256` | SHA-256 list of 402 candidate source files, captured 2026-12-23T04:16 UTC | 402/402 verified OK at 21:17 UTC |
| `candidate-artifact-hashes.txt` | SHA-256 of build artifacts and package/config files | All verified OK |
| `php-lint.log` | `php -l` on 211 PHP files under PHP 8.2.27 and 7.4.33 | 0 failures |
| `eslint.log` | ESLint output for frontend-admin and frontend-portal | 0 errors, 10 warnings |
| `php-unit-runners.log` | Validation unit runner (18 cases) | 18 passed, 0 failed |
| `php-unit-all-runners.log` | All PHP unit runner suites | 46 suites, 46 exit 0, 0 failed |
| `phpunit-unit.log` | PHPUnit unit mode | OK (18 tests, 18 assertions) |
| `phpunit-integration-default.log` | PHPUnit integration/default mode | 34 tests, 34 skipped — BLOCKED |
| `static-harness.log` | `tests/security-phase1-static.php` | 745 assertions passed; pre-existing harness warning at line 67 |
| `wp-cli-readonly-probe.txt` | Read-only WP-CLI options, plugins, tables, routes, permission callbacks | 59 `sma-admin/v1`, 83 `sma-commercial/v1`, 3 `synergy/v1` routes |
| `wp-cli-db-integrity-probe.txt` | Read-only schema/Principal/audit probe | 4 Principals; 2 admin associations; 0 journal defects |
| `wp-cli-journal-probe.txt` | Read-only Journal balance/sequence probe | 122 posted entries; debit = credit = 3050.000000; 0 defects |
| `wp-cli-versions-health.txt` | Runtime versions and table check | WP 7.2; WC 10.4.5; Dokan 5.3.11; plugin 1.0.1; tables OK |
| `rest-unauth-probe.txt` | Unauthenticated REST requests | All tested data and Help routes return 401; namespace index returns route metadata only |
| `defect-wp10-3-d01-reproduction.log` | Reflection reproduction of `build_response()` return-type failure | TypeError on both classes under PHP 8.2.27 and 7.4.33 |
| `wp-debug-log-fatal-extract.txt` | Extracted WordPress debug-log fatal entries for the two product-write endpoints | 2 fatals on 22-Dec-2026 at 22:40:13 and 22:40:24 UTC |

Note: the WordPress debug log itself (`wp-content/debug.log`) is outside the
plugin folder and was read only; only the relevant extracts are copied here.

No product code, test code, fixture, database record or configuration was
changed in WP10-3.
