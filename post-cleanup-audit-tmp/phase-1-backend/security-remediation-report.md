# Phase 1 — Security Remediation Report

- Date: 2026-10-31
- Scope: security defects B1–B5 fixed this phase + STATIC harness restack + documented-OPEN carry-overs.
- All results verified on PHP 7.4.33 AND 8.2.27. Every production fix carries a new regression suite (see test-results.md).
- Value-free reporting discipline: no credential values are quoted anywhere in this report; fingerprints/context only.

## 1. Defect-by-defect remediation

### B1 — Admin withdraw delete endpoint (CSRF + arbitrary-post deletion)

**Pre-fix state** (`RepresentativeWithdraw::admin_representative_withdraw_delete`): no nonce at all (any admin session could be trivially CSRF'd into deleting), `manage_options` only, `is_numeric()` target acceptance (decimals/negatives), and deletion of ANY post id of ANY post type by primary-key guess.

**Fix**: correct `synergy_representative_withdraw_nonce` gate (same action the admin delete form mints via `wp_nonce_field` in `RepresentativeWithdrawList::column_actions`), `manage_options` AND `manage_woocommerce`, strict `ctype_digit` target parsing, and `get_post()` + `post_type 'rep_withdraw_type'` verification before any meta wipe / `wp_delete_post`. The form now mints the nonce and casts the id hidden input.

**Regression**: `RepresentativeWithdrawAdminDeleteSecurityUnitTests` (6 cases, reuses the REP-WD-1 child harness): missing nonce rejected, garbage nonce rejected, no-commerce-capability refused with zero writes, real withdraw record delete succeeds (meta wipe + post delete + `result=deleted`), non-withdraw post type not deleted, forged ids (`402.5`, `-400`) rejected. **6/6 both runtimes.** Pre-fix behaviors each had a failing assertion shape (red characterized earlier; after each fix green).

### B2 — Representative products admin-post family (broken nonce gates + arbitrary-post overwrite)

**Pre-fix state** (3 handlers in `RepresentativeProducts`: `represetative_submit` edit + new branches, `represetative_submit_final`, `represetative_submit_feed`): gates of the form `!isset(...) && !wp_verify_nonce(...)` — a PRESENT-but-invalid nonce passed (the `&&` lets a true `isset` short-circuit the invalid verification), and each update branch forwarded a caller-supplied id straight into `wp_update_post` (arbitrary post overwrite of any type/author with caller-controlled content).

**Fix**: replicate the REP-WD-1-style either/or gate on all sites plus a new `resolve_represetative_owned_post()` helper: scalar strict `ctype_digit` id, `get_post()` type must be exactly `represetative_type`, `post_author === get_current_user_id()`. Fail-closed error redirect BEFORE any write; form URLs made notice-free; final/feed forms id params validated strictly.

**Regression**: `RepresentativeProductsB2SecurityUnitTests` (16 cases, own child-process harness `support\representative-products-case.php` with per-action nonce table): new-form valid/missing/garbage nonce, own-record edit success path, foreign/wrong-post-type/forged-id rejections (INT + decimal + negative + empty + nested array), edit-branch garbage nonce, wrong-action nonce (valid NEW token must not authorize the EDIT branch), final + feed ownership rejections and bad-nonce rejections, plus 3 unchanged-flow successes. **16/16 both runtimes.**

### B3 — Stored meta XSS (meta-box outputs + save hooks)

**Pre-fix state**: 20 meta-box renderers (16 product + 4 withdraw, withdraw incl. financial fields) echoed stored meta raw into `value="..."` attributes — a compromised/complicit later-visit could execute stored scripts in admin screens. Both `save_post` hooks gated on literal-string keys (`array_key_exists('synergy-represetative[breed]', $_POST)`) that PHP can NEVER satisfy (bracket field names are parsed into nested arrays), i.e. the sanitation-in-bracket branch desired was provably dead; the withdraw save hook kept writable-raw meta; a `parent_age`/`parent-age` read typo silently dropped one field.

**Fix**: all 20 outputs wrapped in `esc_attr()` (product feeds box uses a scalar-guard form because its stored value is array-shaped); save hooks now read the REAL nested `$_POST['synergy-represetative'][field]` / `$_POST['synergy-representative_withdraw'][field]` shape and store `sanitize_text_field()` values; `parent-age` key typo fixed. The dead-duplicate `src\Represetative.php` was NOT touched (owner decision pending) — see remaining-open-items.md.

**Regression**: `RepresentativeMetaBoxSecurityUnitTests` (7 in-process cases, output-buffer + notice-to-exception): every product box rejects raw `<script>`/`<img` and emits `&lt;`-escaped content; feeds box is notice-safe for array-shaped values; attribute-breakout vector (`"><svg onload=…>`) produces no raw double-quote sequence; every withdraw box escaped; product save hook stores sanitized values for all 16 keys incl. the repaired `represetative_parent_age`; withdraw save hook stores sanitized values; both hooks are inert (zero writes) with unrelated POST. **7/7 both runtimes.**

### B4 — List-table SQL injection surface + hardcoded table prefix

**Pre-fix state**: `RepresentativeList` + `RepresentativeWithdrawList` (raw `$wpdb` SQL) and `RepresentativeVerifyList` (WP_User_Query args) copied raw `$_GET['orderby']/['order']` values into SQL (only `esc_sql()`-sanitized — useless for identifiers). The usermeta capabilities meta key was hardcoded `wp_capabilities` in 4 places (raw SQL × 1, meta_query × 2, another raw SQL comment × 1) — wrong on any non-`wp_` prefix (a functional/security defect on multisite/non-standard prefixes).

**Fix**: shared whitelist helpers in `src\functions.php` (`synergy_safe_list_orderby(array_keys($this->get_sortable_columns()), raw, default)` + `synergy_safe_list_order(raw, 'DESC')`) wired into all three tables: only each table's own sortable columns are accepted (default `user_registered` for representative/verify, `post_date` for withdraw; direction strictly ASC/DESC). All four capability-key sites now `$wpdb->prefix . 'capabilities'`. The one literal `wp_capabilities` token remaining in `src\` is the explanatory comment above the RepresentativeAdmin fix (grep-verified). The `%%%s%%` LIKE prepare in RepresentativeList was verified FINE and left untouched.

**Regression**: `RepresentativeListSqlWhitelistSecurityUnitTests` (9 in-process cases via ReflectionMethod on the private query builders, through `support\listsql-case-stubs.php` — a `wp_sim_`-prefixed `$wpdb` capture + WP_User_Query args capture): safe defaults (`user_registered DESC` / `post_date DESC`), accepted sortable column + `ASC`, injection payloads (`sleep(5)`, `1;DROP TABLE users--`, `BINARY user_login--`) collapse to the default and NEVER appear in the emitted SQL, non-sortable real column (`ID`) rejected, VerifyList WP_User_Query args whitelisted + capabilities meta_query key = `wp_sim_capabilities`, WithdrawList default + injections rejected, `get_waiting_representatives()` capabilities key prefix-aware. **9/9 both runtimes.**

### B5 — Foreign cypress configuration (credentials discipline)

**Removed** (step 4, production tree): `cypress.config.js` + empty `cypress\` dir — proven foreign (config targets another plugin's REST namespace and credential env contract; spec dir empty). This closes the exposure of a foreign credential-loading convention from this plugin's tree. The `package.json` cypress scripts/devDependency were kept and documented (Phase 2 tooling scope).

**Discipline**: (a) no credential values were quoted in any step report; (b) the publish set was swept for key-shape literals: 0 hits; (c) the whole-tree credential tripwire (Step 3B, kept VERBATIM) passes 142 files after disposing of the session scratch `backup-src-extract\`; (d) the canonical pre-phase ZIP retains the historical leaked values by design — they are protected backups, kept but flagged in the OPEN ledger (rotation still owed by the owner).

## 2. Verified-FINE and left untouched

- `RepresentativeList` `%%%s%%` LIKE `prepare()` (L273-274 equivalent) — correct usage.
- `synergy_check_template` / `templates\page-app.php` — kept (wired at runtime); only the foreign `@package` comment changed.
- `RepresentativeAjax` order-note family — REMAINS OPEN (documented; see §3 + remaining-open-items.md).
- Commission Bug B (dead swapped locals in the legacy total loop) — mandated untouched.

## 3. Still OPEN (not closed by this phase; tracked in remaining-open-items.md)

1. **Credential rotation/revocation** (CRED-A, CRED-B; classification UNKNOWN) — owner-side action on the platform side; code-level confinement guarded.
2. **AJAX order-note family** (add/delete note, shipping tracking, download revoke) — nonce + capability gates exist but the ownership check depends on a helper and capability grants that do not exist in this repository (parent-suite dependency). Not reachable in standalone installs.
3. **`save_representative_withdraw_meta_data`** (save_post hook, admin meta-box context) — not closure-gated; remains a flagged residual for the owner step.
4. **SERIES: SEC-006..011/013..017/019..021, D6/D9/D10/D12/D13** — authoritative write-ups live outside this repository; UNVERIFIED here.
5. **Owner decisions** — dead-duplicate `Represetative.php`, `RepresentativeRestController.php`, 6 adanfarm-branded templates, cypress Phase-2 tooling, commission type vocabulary ('flat'/'percentage' UI vs 'percent'/'fixed' code).

## 4. Verdict

All in-repo security defects identified for this phase (B1, B2, B3, B4, B5, + commission severity probes folded into step 6) are **remediated with green regression coverage on both runtimes**; nothing was weakened; the STATIC harness reports 157/157 with the restacked dead-target stacks. The residual list is external-dependency/owner-decision territory, not in-repo production code defects.

## 5. STATIC harness restack — exact text of what changed (no assertion weakened)

| Stack | Old target | New target |
| --- | --- | --- |
| SEC-001 + D8 | UsersApi per-route/file regexes | `assert_file_absent` UsersApi + Plugin.php bootstrap decoupling (no `UsersApi` reference may return) |
| SEC-002 | CustomersApi 6 regexes | `assert_file_absent` CustomersApi + Plugin.php decoupling |
| SEC-012 + D7 | Invoice SecurityApi/DashboardApi fabrications | `assert_file_absent` both Invoice files + Plugin.php decoupling (`Invoice\(Security|Dashboard)Api`) |
| Phase 1.4 credential tripwire | fixed list of the 9 (all deleted) files | whole-src RecursiveDirectoryIterator scan of every current `src\` PHP file (comment-only confinement contract; 15 scanned, clean) |
| D3 charset | old hardcoded regex echoing an older text formatting of the class | exact canonical literal `\A[0-9\.,]+\z` pinned via `assert_contains_text` (stricter anchors, identical reject semantics) |
| New helpers | — | `assert_file_absent`, `assert_contains_text` |

Preserved and VERIFIED verbatim: SEC-003/SEC-004 route authorization, UpdateProductApi/ByBot contract regexes, R.EXT-1 two assertions, SEC-018 three assertions, REP-AUTH-1 (19 assertions), REP-AUTH-2 (11 assertions), REP-WD-1 (17 assertions), Step-3B whole-tree ban (142 files, value-free), tree-scan fingerprints.
