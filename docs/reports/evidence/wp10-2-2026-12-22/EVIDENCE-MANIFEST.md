# WP10-2 Evidence Manifest (2026-12-22)

Folder: `docs/reports/evidence/wp10-2-2026-12-22/`
Mission: WP10-2 — regression coverage completion, plus final documentation and
evidence reconciliation. No code, test, fixture, database or configuration
change in the reconciliation pass.

## Full 45-spec regression run (authoritative)

- `e2e-full-wp10-2.log` — single serial Electron/Cypress invocation, 45 specs.
  - Preflight: `2026-12-22T22:37:23Z HTTP=200 maintenance=no`.
  - End: `CYPRESS_EXIT=0 END_UTC=2026-12-22T23:46:33Z`.
  - Duration: 1:07:09.
  - Result: 193 tests, 189 passed, 0 failed, 4 pending, 0 skipped.
  - The 4 pending tests are all in `16-dokan-absent-fallback.spec.cy.js`
    (0 passing, 4 pending): BLOCKED (Dokan active; no isolated Dokan-absent
    environment). They are never counted as passing.
  - New specs in the full run: 41 4/4, 42 3/3, 43 3/3, 44 2/2.
- `e2e-full-postrun.log` — post-run cleanup and site check:
  `checkout_fixture_reset=1`, `settlement_fixture_reset=1`,
  `lifecycle_fixture_reset=1`; `POST 2026-12-22T23:46:45Z HTTP=200
  maintenance=no`.
- `fixtures-pre-full.log` — pre-full preflight/fixture setup at
  `2026-12-22T22:36:50Z`: HTTP 200, maintenance=no, 45 specs,
  settlement/woo/lifecycle resets all `=1`, verification fixture seeded,
  disk 16 GB free.

## Focused WP10-2 runs (passing evidence)

| File | Result |
| --- | --- |
| `41-settlement-reject-cancel.log` | 4/4 pass, exit 0, 04:28, end 2026-12-22T21:37:41Z |
| `42-woo-refund-cancel-duplicate.log` | 3/3 pass, exit 0, 03:44, end 2026-12-22T22:36:18Z |
| `43-marketer-affiliate-lifecycle-gaps.log` | 3/3 pass, exit 0, 05:55, end 2026-12-22T22:24:50Z |
| `44-representative-own-settings-isolation.log` | 2/2 pass, exit 0, 01:27, end 2026-12-22T22:26:52Z |

## Preserved development attempts (test/fixture iteration only)

- `42-woo-refund-cancel-duplicate.dev-attempt1.log` .. `.dev-attempt4.log`.
- No preserved 41 development log exists; the passing 41 run is
  `41-settlement-reject-cancel.log`.
- `43-marketer-affiliate-lifecycle-gaps.dev-attempt1.log` .. `.dev-attempt2.log`.
- `44-representative-own-settings-isolation.dev-attempt1.log` .. `.dev-attempt3.log`.

These are kept for audit honesty. They are not final acceptance evidence.

## Checksums

`SHA256SUMS` contains SHA-256 checksums for the 16 `*.log` files in this
folder. Verification command (from the plugin root):

```bash
(cd docs/reports/evidence/wp10-2-2026-12-22 && sha256sum -c SHA256SUMS)
```

Result at reconciliation: 16 files checked, 16 `OK`, exit 0. `SHA256SUMS` does
not include itself or this manifest file.

## Phase 9 baseline preservation

Phase 9 evidence `docs/reports/evidence/readiness-2026-12-19/` was not modified.
`docs/reports/final-evidence-manifest-2026-12-19.sha256` is unchanged; its
current check returns 28 `OK` and 3 expected mismatches only for the three
reports WP10-2 updated by design
(`comprehensive-product-audit-and-e2e-coverage-report.md` §22,
`role-based-e2e-coverage-matrix.md` §11 and
`feature-to-test-evidence-traceability.md`). Before the §22 edit the check was
29 `OK` and 2 expected mismatches (matrix and traceability). No Phase 9
evidence log or manifest entry was edited.

## Findings recorded in this evidence set

- WP10-2-D01: confirmed Medium defect, fail-closed, no money movement; not
  fixed (spec 41 probe; matrix ADM-37; traceability ADM-23; risk R-23).
- WP10-2-D02: product observation, PO decision (admin enrollment status write
  bypasses service transitions/history; risk R-24).
- WP10-2-A01: REP-10 definition ambiguity, PO decision (no Representative-facing
  own-settings endpoint; nearest isolation surface passed in spec 44; risk R-25).
- WP10-2-D03: observation, audit history only (duplicate refund event adds one
  append-only history annotation; no financial effect; risk R-26).
- DKN-02: Dokan-absent fallback BLOCKED (4 pending).
- PHPUnit integration: BLOCKED (34 skipped, not run).
