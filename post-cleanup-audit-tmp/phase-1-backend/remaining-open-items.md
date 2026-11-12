# Phase 1 — Remaining Open Items

- Date: 2026-10-31
- All in-repo security defects identified for this phase are remediated (see security-remediation-report.md). Everything below is outside this phase's authorization: owner decisions, external dependencies, or parent-suite contracts. Every item is documented (not silently ignored).

## A. Owner-side actions (financial/external — cannot be done from this repo)

1. **Credential rotation / revocation (CRED-A, CRED-B — classified UNKNOWN locally).** The formerly leaked WooCommerce REST key pairs were removed from working code, doc comments, and regenerable build bundles in earlier phases; this phase kept that confinement guarded (whole-src comment-only tripwire + whole-tree literal ban, now passing 142 files). STILL OPEN on the owner side: rotate/revoke the pairs on the WooCommerce platform and audit for use during the exposal window. Preserved backup ZIPs still contain the removed values (protected, flagged) — cleanup cannot undo past exposure.
2. **No deployment.** This phase ends at the working tree. Activation/release/staging lift remain un-authorized action items for the owner.

## B. Integration verification (requires a live WordPress environment)

3. **Integration suites NOT EXECUTED.** The PHPUnit integration roster (34 skipped inside the 52-test run) and any real WP/Dokan/WCFM/browser-level verification were never executed (no live environment was authorized for this phase). The suite remains approval-gated by design; a live verified pass is a pre-deployment gate.
4. **AJAX order-note family (parent-suite dependency).** `add_order_note`/`delete_order_note`/`add_shipping_tracking_info`/`revoke_access_to_download` carry nonce+capability gates but no authority check on the touched order — the canonical ownership helper `synergy_is_seller_has_order` and the capability grants (`synergydar`, `synergy_manage_order_note`) do not exist in this repository. Standalone installs of this plugin do not register these handlers at all (SMA\Market\Ajax is never instantiated; its constructor requires the parent-suite `synergy()->dashboard` container). Remediation is out-of-repo (parent-suite method + capability population); flagged as PARENT-DEPLOYMENT-DEPENDENT.

## C. Owner decisions — code intentionally left untouched

5. **`src\Represetative.php` — dead duplicate class.** Same handler code as `RepresentativeProducts.php`, NOT instantiated anywhere, never covered by any test. Untouched in this phase (leave-was-authorized vs delete un-authorized). Option: delete (zero callers proven) or wire it deliberately; currently it is pure maintenance surface (it contains the pre-B2/B3 handler defects if ever resurrected).
6. **`src\RepresentativeRestController.php`** — extends an undefined parent (`synergyRESTController`), zero references; cannot live-load. Pending owner decision (delete, or supply the parent for real use).
7. **6 additional adanfarm-branded global templates** (dashboard-nav, header-menu, no-permission, product-tab, seller-registration-form, seller-warning) — NOT in the classified 5 (which were deleted); ownership provenance is unknown to this repo. Kept + documented; owner should confirm brand ownership or remove.
8. **`package.json` cypress scripts + devDependency** — Phase 2 tooling scope (the foreign config file was already removed in step 4). Owner decides whether to keep the scripts for the React migration or remove them.
9. **Commission type vocabulary mismatch** — the admin UI writes `flat`/`percentage` while `get_customer_order_commission()` branches on `fixed`/`percent`. Pre-existing; not widened in this phase because it is a policy/data contract decision, not a code bug (records storing the code vocabulary behave as pinned). Decision needed: normalize the storage vocabulary or teach the code to accept both.
   - Related: `representative_commission_type` default `'administrator'` never takes effect — with the representative/agent split now clearly configured the fixed-Commission-Rate decision path becomes relevant only when this vocabulary is addressed.
10. **Bug B — dead swapped locals** (`$regular_price`/`$sale_price` in the legacy `get_*total*` order loop inside the commission function family) — mandated-untouched; it is on a path with no current caller in this phase's contract set, but the owner should decide to either delete the dead block or fix the swap in a future authorized step.
11. **`save_representative_withdraw_meta_data` (save_post hook, admin meta-box context)** — not closure-gated for save-capability/nonce; deliberately left for the owner (a save_post hook that runs in admin context needs a policy decision on intended editor contracts before hardening, per the documented Phase 1.5 residual).

## D. Cleanup-adjacent documentation items (no code change required)

12. **6 adanfarm template provenance** note in the STATIC harness is text-only; the templates remain functional in the tree (referenced by name in settings contracts) — the owner can confirm them as legitimate brand assets or migrate them.
13. **pre-state-sha256.txt** manifests the 87-file pre-phase snapshot only; the git history does NOT exist in this working copy ("no" git repo), so the backup ZIP + manifest is the only before-state evidence — store both with the deliverables.
14. **`cypress\` directory** was removed as an empty dir; if Phase 2 introduces e2e coverage, its config and specs will be authored fresh (never restore the foreign one).

## E. All-clear items explicitly re-verified but worth remembering

- B4's one remaining `'wp_capabilities'` literal in `src\` is the explanatory comment above the fixed meta_query (grep-verified, not code).
- The `%%%s%%` LIKE prepare usage in RepresentativeList remains FINE and untouched.
- SEC-018 (global capability grant) stays REMEDIATED with executable regression; the harness assertion remains 3/3.
