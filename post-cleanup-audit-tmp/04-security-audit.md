# 04 — Security & Authorization Audit (fresh review, post-cleanup)

**Method:** fresh read of all 13 remaining source files + templates; verification via the existing child-process suites; NO live HTTP/WP execution (read-only). Labels per instruction: CONFIRMED VULNERABILITY / DEFENSE-IN-DEPTH / POTENTIAL RISK / NOT REPRODUCIBLE / NOT VERIFIABLE, plus PASS/FAIL/OPEN/VERIFIED. The standing findings ledger was **not modified**.

## A. Re-evaluation of remEDIATED-phase findings (regression check = VERIFIED INTACT)

| Finding | Status | Evidence |
|---|---|---|
| **REP-AUTH-1** (admin AJAX gates: verify-status/state changes) | **VERIFIED — INTACT** | Source: shared gate logged-in + `manage_options` + `synergy_rep_admin_nonce_action` nonce before any mutation on all 3 admin handlers (RepresentativeAjax); suites `run-representative-ajax-security.php` **10/10 PASS on PHP 8.2.27 and 7.4.33** |
| **REP-AUTH-2** (front verify-form handlers) | **VERIFIED — INTACT** | valid `rep_verify_{personal,address}_form_nonce` + strict self-service target-id rejection of any foreign id before meta writes; suite **12/12 PASS** both runtimes |
| **REP-WD-1** (withdraw handlers) | **VERIFIED — INTACT** | admin submit: `manage_options` (L226) + either/or nonce (L240-251); front submit: nonce (L363-373) + rejects caller-supplied id (L383-392) + fixed `representative_withdraw_user` = current user (L419); front delete: nonce (L452-462) + full ownership check on `rep_withdraw_type` + author + pending status (L474-489); suite **14/14 PASS** both runtimes |
| SEC-018 (behavioral verification outstanding) | **Still OPEN** (unchanged basis) | SEC-018 note intact in functions.php L557-570; no new behavioral evidence (NOT EXECUTED) |
| REP-WD-1 residual: `save_representative_withdraw_meta_data` | **Still OPEN** (unchanged) | RepresentativeWithdraw L138-172: `save_post` hook writes 4 meta keys from raw `$_POST` with **no nonce, no capability check, no post-type check, no sanitization before storing** — identical pattern now also present in `RepresentativeProducts::save_represetative_meta_data` (L337-469). Context limits it to post-save requests, but the gate-free write remains a defense-in-grade item pending review. Classification per ledger: DEFENSE-IN-DEPTH pending / POTENTIAL RISK |
| Order-note family | **Still OPEN** (unchanged basis) | parent reachability remains UNVERIFIED in remaining code; no file removed/added that changes the assessment |
| Credential rotation (owner-side) | **Still OPEN** | deleted tree held the Phase-1.4 comment-only confinement tripwire (STATIC assertions for those files now fail as "file unreadable"); nothing in remaining repo indicates rotation happened — NOT VERIFIABLE from repo state alone |

> Per instructions, the above remediations were **not** reopened: gates verified intact by reading + passing suites.

## B. NEW findings (introduced by, or newly surfaced in, the current state)

### B1. `admin_representative_withdraw_delete` — CSRF (no nonce) on admin financial deletion — POTENTIAL RISK, severity MEDIUM-HIGH, confidence HIGH
- **Path:** `src\RepresentativeWithdraw.php` L326-350; hooked `admin_post_admin_representative_withdraw_delete` (L23).
- **Evidence:** capability check `current_user_can('manage_options')` (L327) exists, but no `wp_verify_nonce`; corroborated by the render side: `templates` build the delete form via `RepresentativeWithdrawList::column_actions` (L135-138) which sends **no nonce field** either — form and handler match, so the omission is systematic, not accidental single-side.
- **Impact:** a CSRF against a logged-in administrator can delete any `rep_withdraw_type` record and its meta silently (id constrained only by `is_numeric`, L330). Financial records destroyed without intent.
- **Recommended:** server-verify a dedicated nonce; add the field to the admin list form. (Distinguish from REP-WD-1: that finding's scope deliberately did not touch this handler.)

### B2. `RepresentativeProducts` admin_post family — broken nonce gates + arbitrary `wp_update_post` reachable by any logged-in user — **CONFIRMED VULNERABILITY (source-level)**, severity HIGH, confidence HIGH (static)
- **Path:** `src\RepresentativeProducts.php` — `admin_post_represetative_submit` (L488-585), `represetative_submit_final` (L587-654), `represetative_submit_feed` (L658-717); hooked L23-25 (reachable at `wp-admin/admin-post.php` by ANY logged-in user; `admin_post` does not require any capability and no capability check exists in any of the three).
- **Evidence — broken gate pattern (identical to the one REP-WD-1 replaced in RepresentativeWithdraw):**
  - L503: `if (!isset($_POST['synergy_edit_represetative_nonce']) && !wp_verify_nonce(...))` — logical flaw: when nonce **is present but INVALID**, `!isset` is false ⇒ whole `&&` false ⇒ **gate passes**. Same pattern L513, L597, L668.
- **Evidence — arbitrary post modification:** L535-543: caller-supplied `$data['id']` → `wp_update_post` with `post_type => 'represetative_type'` and overwritten title/content/status on **whatever post id the caller supplies** (no post-type verification of the existing record, no ownership check); plus 8 `update_post_meta` writes (L554-564). `represetative_submit_final` does the same restricted to status=2 writes (L617-634); `represetative_submit_feed` re-writes `represetative_feeds` on arbitrary ids (L687-697).
- **Impact:** any authenticated account (subscriber included, since these are `admin_post` — admin-context only, i.e. any logged-in with admin access to admin-post.php which is ALL logged-in users) can rewrite arbitrary posts of any type (assuming `wp_update_post` accepts id + type change — WP permits changing post_type when specified) or forge calculator records. This is the exact exploit class REP-WD-1 eliminated: broken CSRF gate ⇒ cross-user write; caller-id ⇒ IDOR/arbitrary write.
- **NOT EXECUTED:** no live exploit reproducing (read-only rules). The structural provability of the gate logic is what drives "CONFIRMED (source-level)".
- **Recommended:** port the REP-WD-1 remediation pattern (correct either/or nonce + insert-only/ownership enforcement) — appears in roadmap Phase A.
- Related minor: same class's `represetative_delete` (L729-800) has a cap check (`manage_options`) but **no nonce** (same CSRF class as B1) and runs `$wpdb->get_results($wp_query->request)` re-executed SQL (injective constraints: `is_numeric` on id; `esc_sql`-style meta_query — injection not demonstrated; classified NOT REPRODUCIBLE as injection, but the re-execution pattern itself is fragile).

### B3. Unescaped stored-meta output (XSS surface) — POTENTIAL RISK, severity MEDIUM, confidence MEDIUM
- `RepresentativeVerifyList.php` L151-160 (`representative_personal_info['firstname'|lastname|tel|mobile|nationalcode|email|bank|shaba|description]` echoed raw), L225-228 (`representative_address_info` echoed raw ×2 — duplicate `address` line); `RepresentativeList`/`RepresentativeWithdrawList`/meta-box renderers (`RepresentativeWithdraw.php` L112-133, `RepresentativeProducts.php` L225-332) echo `get_post/get_user_meta` values without `esc_html/esc_attr`.
- Exact exploitability depends on whether every writer sanitizes (front forms partially sanitize; the save_post handlers in B-addendum store `$_POST` raw). Until a complete writer audit is done, classify POTENTIAL RISK; the corrupted-flag "verified documents" are admin-facing only (self-XSS-ish) but name/shaba fields reach admin screens from customer input path.
- NOT REPRODUCIBLE at this audit stage (no browser/WP execution).

### B4. `same-class logic errors with security side-effects` — DEFENSE-IN-DEPTH
- `get_waiting_representatives()` and both list tables hardcode meta key `'wp_capabilities'` (RepresentativeAdmin L485, RepresentativeList L286, VerifyList L330) — on sites with a non-`wp_` prefix or multisite this breaks ROLES detection (incorrect counts/rows, no privilege escalation, but broken authorization-dependent UIs).
- Non-whitelisted `orderby`/`order` identifiers run through `esc_sql` then into `ORDER BY` (List L278-289, WithdrawList L191-203, VerifyList L322-335) — not an injection demonstrated, but ORDER BY clause is data-controlled; DEFENSE-IN-DEPTH item.
- `RepresentativeWithdrawList::column_user` calls `get_user_by('ID',$val)->display_name` without null-check (L110-114) — fatal on meta pointing to deleted user (availability, not security per se).

### B5. Foreign configuration carries embedded credentials — POTENTIAL RISK (advisory), confidence HIGH of presence
- `cypress.config.js` L20-22: `wpAdminUser: 'admin', wpAdminPassword: 'admin'` + foreign `pluginAdminSlug`/`restNamespace` (`advanced-role-manager/v1`). The file belongs to another project's test rig; regardless, a hardcoded admin password pair in a repo is to be removed with the file (roadmap C). Owner-side credential rotation remains OPEN as before.

## C. Current authorization posture of the *reachable* code (summary matrix)

| Executable endpoint (if bootstrap fixed) | Auth class | Nonce | Object-level check | Grep-level verdict |
|---|---|---|---|---|
| `wp_ajax_process_represetative_status(_request_status)` | manage_options | ✅ correct | target-user restrictions coded | PASS |
| `wp_ajax_change_customer_to_representative_request` | logged-in + D5/D11 | ✅ | `edit_user` / conversion target check, `ctype_digit` | PASS |
| `wp_ajax_change_representative_verify_status` | manage_options | ✅ | status whitelist (approved/rejected/submitted), user id validated | PASS |
| `wp_ajax_synergy_dashboard` | **none** | ❌ | n/a | KNOWN ungated mock — OPEN (pre-existing) |
| `admin_post_admin_representative_withdraw_submit` | manage_options | ✅ | — | PASS |
| `admin_post_admin_representative_withdraw_delete` | manage_options | ❌ **none** | numeric id only | **B1 — no nonce** |
| `admin_post_representative_withdraw_submit` | logged-in(implicit) | ✅ | insert-only, self user binding | PASS |
| `admin_post_representative_withdraw_delete` | logged-in(implicit) | ✅ | full ownership+type+status check | PASS |
| `admin_post_represetative_{submit,submit_final,submit_feed}` | **none** | ❌ **broken gate** | **arbitrary id accepted** | **B2 — CONFIRMED** |
| `admin_post_represetative_delete` | manage_options | ❌ **none** | id numeric only | B2-related — no nonce |
| `admin_post_representative_verify_{personal,address}` | logged-in | ✅ | self-only target | PASS |
| save_post handlers ×2 | none(wp-context) | ❌ | ❌ any post id any type | KNOWN family — OPEN |
| REST routes | — | — | — | **none registered at all** (dead controller) |

## D. Security-relevant status of the test safety net

- REP-AUTH-1/2 & REP-WD-1 regression suites: PASS (behavioral at child-process level; WP-level NOT EXECUTED).
- STATIC suite (security-phase1-static): assertions against surviving files (incl. REP-AUTH remediation markers, SEC-018 family, tripwires for remaining files) — PASS; assertions against deleted files — mechanically FAIL as "file unreadable" (report 05). These failures do **not** mask vulnerable code: they correspond to code that no longer exists in the repo; no alternative implementation of the deleted behavior remains (verified: no `Management|Market|Invoice` references outside `Plugin.php` `use`/`new` — grep evidence).
- **Caveat (explicit):** "vulnerable functionality removed" conclusions are limited to the five deleted trees; no per-class reachability trace of WordPress core can substitute for the WP-level checks that remain NOT EXECUTED.
