# WP10-4 Evidence Manifest — 2026-12-24

Folder: `docs/reports/evidence/wp10-4-2026-12-24/`
Mission: WP10-4 — Release Candidate Evidence Package & Final Go/No-Go Review.
Report: `docs/phases/phase-10/WP10-4-FINAL-GO-NO-GO-REPORT.md`.

Verify from the plugin root:

```bash
(cd docs/reports/evidence/wp10-4-2026-12-24 && sha256sum -c SHA256SUMS)
```

`SHA256SUMS` covers all evidence files in this folder and excludes itself.

| File | Content | Result |
| --- | --- | --- |
| `runtime-baseline.txt` | Read-only runtime baseline captured 2026-12-24T15:32Z before new tests: WP 7.2 / DB 64486, WC 10.4.5, Dokan 5.3.11, MySQL 9.1.0, PHP 8.2.27 web+CLI and 7.4.33, HPOS enabled/created/sync no, tool versions, site health 200/200, no maintenance, disk 21 GB free | Recorded |
| `candidate-identity.txt` | WP10-3 402-file manifest check (400/402 OK; only two D01 endpoint files differ), corrective changed-file hashes (4/4 OK), build artifact/package hashes (12/12 OK), final manifest verification (402/402 OK), plugin/package versions | Verified |
| `candidate-source-manifest-final.sha256` | SHA-256 list of the 402 final candidate source files (same file set as WP10-3 manifest, current hashes) | 402/402 OK |
| `evidence-integrity.txt` | Checksum verification of preserved evidence: WP10-3 17/17 OK, corrective 24/24 OK, WP10-2 16/16 OK; Phase 9 final manifest 28 OK + 3 expected living-report mismatches; Phase 9 readiness folder untouched | Verified |
| `php-lint.txt` | PHP lint of the two changed endpoint files + product-write fixture under PHP 8.2.27 and 7.4.33; `node --check` on Spec 02 | No syntax errors; JS OK |
| `php-unit-all-runners.txt` | All `tests/unit/run-*.php` runners under PHP 8.2.27 with exit codes and summaries | 46 suites, 46 exit 0, 0 failed |
| `static-harness.txt` | `tests/security-phase1-static.php` under PHP 8.2.27 and 7.4.33 | 745 assertions passed on both runtimes, exit 0 |
| `phpunit-modes.txt` | PHPUnit unit mode and integration default mode with `--do-not-cache-result` | Unit OK (18 tests, 18 assertions); integration 34 skipped (BLOCKED), exit 0 |
| `db-route-probe.txt` | Read-only DB/journal/route/auth probe: journal 122 posted entries, 244 lines, debit = credit = 3050.000000, 0 defects, sequence 122; table CHECK OK; Principals/admin/audit counts; 59+83+3 namespace endpoints; both product-write routes GET with callable permission callbacks; 7 unauthenticated REST probes return typed 401 | Verified |
| `test-results-reconciliation.txt` | Reconciliation of final candidate delta, reused WP10-2/corrective evidence, WP10-4 gate results, and not-executed/blocked items | Recorded |
| `cleanup-and-health.txt` | WP-CLI cleanup verification: probe admin absent, product viewer absent, fixture product 0 / option NULL, lifecycle fixture users absent, mock gateway absent, maintenance absent; 42 pre-existing `sma_e2e*` accounts listed; home 200, REST 200; temporary artifacts none | Cleaned and healthy |
| `debug-log-recent-extract.txt` | Bounded read of `wp-content/debug.log` tail at 2026-12-24T15:37:47Z | No new fatal; unrelated `synergy-order-rules` warnings at 15:37:45 UTC (O-06) |
| `EVIDENCE-MANIFEST.md` | This manifest | Present |
| `SHA256SUMS` | SHA-256 checksums of the evidence files above (excluding itself) | Verified OK |

Notes:

- No application/test/build/configuration file was changed in WP10-4. The
  full 45-spec Cypress suite was not rerun; see report §12–§13 for the reuse
  rationale and limitations.
- The WordPress debug log, plugin headers and site are outside this evidence
  folder; only bounded read-only extracts are copied here. No credential
  value is recorded.
- Historical Phase 9, WP10-2, WP10-3 and corrective-phase evidence files were
  not modified; their checksums remain OK (Phase 9 living reports were
  already updated by design in earlier phases, and WP10-4 appends to the same
  living reports only).
