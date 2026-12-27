# Root Markdown Documentation Cleanup

> Date: 2026-12-06. Scope: every `.md` file directly in the plugin root.
> Result: the only root Markdown file left is `README.md`; the other seven
> were moved into `docs/` with link integrity preserved. No content was
> deleted, rewritten or merged.

## Inventory and disposition

| Original file | Final location or disposition | Reason |
|---|---|---|
| `README.md` | **Retained** in root (links only updated) | Mandatory repository entry point. |
| `ARCHITECTURE.md` (509 lines) | Moved to `docs/architecture/ARCHITECTURE.md` | Verified product architecture and module contracts; new `docs/architecture/` group matches it. |
| `CHANGELOG.md` (804 lines) | Moved to `docs/CHANGELOG.md` | Historical documentation/governance record (audit value). |
| `DECISIONS.md` (394 lines) | Moved to `docs/decisions/DECISIONS.md` | Owner-approved decision index; belongs with the per-decision records already in `docs/decisions/`. |
| `GOVERNANCE.md` (135 lines) | Moved to `docs/governance/GOVERNANCE.md` | Governs phase work, decisions and evidence; new `docs/governance/` group. |
| `PROJECT_STATUS.md` (531 lines) | Moved to `docs/PROJECT_STATUS.md` | Living status/authorization record referenced throughout docs. |
| `QA_EVIDENCE.md` (614 lines) | Moved to `docs/testing/QA_EVIDENCE.md` | Test evidence; `docs/testing/` already holds `test-matrix.md`, `coverage-audit-2026-12-06.md`, `architecture.md`. |
| `ROADMAP.md` (451 lines) | Moved to `docs/ROADMAP.md` | Approved phases and status; navigation-level document like the status file. |

None was archived or deleted: every one carries approved decisions,
historical acceptance evidence, or current status that the project still
references.

## Totals

- Root Markdown files discovered: **8**
- Moved: **7**
- Renamed: **0** (all filenames preserved)
- Archived: **0**
- Deleted: **0**
- Retained in root: **1** (`README.md`)

## References updated

Every relative link that resolved to one of the moved files *from its old
root location* was rewritten, and nothing else:

- Files whose Markdown link targets changed: **30** (`README.md`, the seven
  moved documents, and 22 files under `docs/`).
- `README.md` changed only in link targets (20 diff lines); its content,
  structure and wording were not touched.
- Phase-09 documents keep their sibling links (`DECISIONS.md`,
  `ARCHITECTURE.md` inside `docs/phases/phase-09/`) because those links
  resolved to phase-local files and never to the root documents.

## Integrity verification

- All local Markdown links across the repository were resolved on disk:
  **855 checked**, **7 missing**.
- All 7 missing links are pre-existing and unrelated to this move (verified
  against the pre-move backup):
  - `src/Portal/VendorPortal.php` and `src/Portal/VendorPortalAssets.php`
    (2 references each in `CHANGELOG.md` and `ROADMAP.md`) never existed in
    the tree.
  - `docs/phases/phase-09/deliverables/IMPLEMENTATION_REPORT.phase9-20261206.md`
    links to three files that live in its parent directory
    (`PRODUCT_SPECIFICATION.md`, `ACCEPTANCE_CRITERIA.md`,
    `TRACEABILITY_MATRIX.md`).
- **0 broken links introduced** by this cleanup.

## Backup and safety

- Backup: `D:\wamp64\wordpressProjects\wp-content\_backups\p10-remediation-20261207-002146`
  (outside the source tree, original structure preserved).
- `SHA256SUMS`: **149 files**, `sha256sum -c` → **149 OK / 0 FAILED**,
  exit 0. The manifest excludes itself.
- The backup contains the pre-move root documents, `docs/`, `cypress/`,
  `tests/live/`, and the `frontend-admin` sources touched by the mission, so
  every moved or edited Markdown file has a verified pre-change copy.
- No Git commands were used.

## Final root verification

- `ls *.md` in the plugin root → `README.md` only.
- `docs/` now contains the seven documents in the locations above.
- No document content was altered beyond relative link targets.

## Unresolved documentation decisions

None. One pre-existing issue is recorded rather than fixed (out of scope for
this cleanup): the four dead `VendorPortal.php` links and the three
`deliverables/` links described above. They should be corrected by their
owning documents' maintainers, not by this relocation.
