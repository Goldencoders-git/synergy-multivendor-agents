# Phase 1 — Commission Regression Report

- Date: 2026-10-31
- Target: `get_customer_order_commission()` in `src\functions.php`.
- Verification: `tests\unit\run-commission-regression.php` (16 tests) → **16/16 PASS on PHP 7.4.33 AND 8.2.27** (final battery re-confirmed).
- Harness: `tests\unit\support\commission-case-stubs.php` simulates the option/term/user stores ($GLOBALS) and a WC order/item model; value-free (simulated stores, amounts, users).

## 1. Mandated bugs (fixed in this phase)

### Bug A — wrong `min` key read
- **Pre-fix**: the per-row gate read `$setting['amount']` where the settings shape actually stores the quantity threshold under `min`. With one settings level spread across keys `group/type/amount/min`, the threshold comparison compared quantity against the AMOUNT (commission percent) instead of the configured MIN quantity — items were gated by the wrong number, silently under- or over-commissioning.
- **Post-fix**: `$min = $setting['min'] ?? 0` — threshold now strictly `> $min` (quantity must EXCEED the configured minimum; quantity AT the minimum is NOT applied).
- Locked by: `testMinThresholdGatedByMinKey` (threshold row answers int 0; row above threshold applies).

### Bug C — stale `$setting` carried across items
- **Pre-fix**: `$setting` was only initialized inside the branch that was actually taken for the FIRST item's category selection; subsequent items with a DIFFERENT category path (typical: a categorized run followed by an uncategorized run) re-used the previous row's settings — inheritance across rows of a different non-sibling category (in the recorded case a categorized `999` fixed amount applied to the NEXT uncategorized item).
- **Post-fix**: `$setting = null` reset per item inside the vendor guard; categorized and uncategorized logic both live INSIDE the item loop, always re-derived.
- Locked by: `testStaleSettingNeverCarriedAcrossItems` (categorized-then-uncategorized order yields GLOBAL settings for item 2), `testMissingAuthorFailsClosedPerRow` + `testOwnershipAttributionAcrossVendors` + `testDeletedProductRowSkipped` for the sibling ordering invariants.

### Null-author fatal + equivalent-outcome guards
- **Pre-fix**: a null/false author on an order row crashed the handler (undefined method/property access) instead of failing that row.
- **Post-fix**: missing author row is skipped (fails closed), remaining valid rows unmolested; plus equivalent-outcome, notice-safe guards added (all numerically neutral): order-false → return 0; false `$product` row → skip; permitted-roles guard `is_array()` + `isset($v['id'])`; missing setting keys `?? ''`/`?? 0` (same result as the old loose comparisons).
- Locked by: `testMissingAuthorFailsClosedPerRow`, `testUnknownOrderAnswersZero`, `testDeletedProductRowSkipped`, `testUnconfiguredStoreFailsClosedToZero`, `testMalformedPermittedRoleEntriesSkipped`, `testNonPermittedRoleEarnsNothing`.

## 2. Explicitly NOT changed (mandated)

- **Bug B — dead swapped locals** (`$regular_price` / `$sale_price` local directions swapped in the legacy `get_*total*` order loop): **untouched as mandated**; registered in remaining-open-items.md as an owner decision (dead path, no caller in the commission fix scope).
- **Rates / policies**: zero numeric changes; the global-default and per-category amount formulas pass through unchanged where already correct.
- **Type vocabulary mismatch**: the admin UI writes `flat`/`percentage` while the code branches on `fixed`/`percent` — pre-existing owner-level decision; NOT widened here (documented open item; the patch is behavior-preserving for records already storing code-vocabulary values, and does not introduce new normalization on plan price paths).

## 3. Type-pinning contract (strict verification)

`CommissionRegressionTests` uses `assertSame` semantics (`$this->same()`):
- Fully-denied orders (all rows failing gates) answer the accumulator's **int 0**.
- Fixed-amount rows produce **int/string-arithmetic integers** (10, 1004, 5).
- Percent rows produce **floats** (exact `(total * amount / 100)` arithmetic, e.g. precision test holds exact float math).
- Mixed valid + denied rows answer the mixed type (int from denied accumulator + fixed int row).
- No `absint`-style normalization was introduced anywhere on plan price paths (locked by `D2 absint coercion removed` static contract on the Management API files, and the behavioral pins here).

## 4. Full 16-test list (green on both runtimes)

1. `testMultipleItemsEachRowAttributedAndSummed` — per-row attribution, exact summation.
2. `testDifferentSettingsPerItem` — per-item category settings resolution.
3. `testMissingSettingFallsBackToGlobal` — missing level answer = global settings.
4. `testNullSettingsOptionFallsBackToGlobal` — null option value answer = global settings.
5. `testZeroAmountYieldsZeroCommission` — 0 percent row earns 0 (type-stable).
6. `testMinThresholdGatedByMinKey` — Bug A; strict `>` threshold semantics.
7. `testStaleSettingNeverCarriedAcrossItems` — Bug C; per-item reset.
8. `testMissingAuthorFailsClosedPerRow` — null-author row skipped; valid rows pragmatic.
9. `testNonPermittedRoleEarnsNothing` — unauthorized author earns nothing.
10. `testOwnershipAttributionAcrossVendors` — multi-vendor order attribution stays per-author.
11. `testPrecisionRemainsExactFloatArithmetic` — percent math stays exact float (no normalization drift).
12. `testValidPercentAndFixedMathUnchanged` — BOTH vocab branches (existing math rigor preserved).
13. `testUnknownOrderAnswersZero` — order-false crash guard.
14. `testDeletedProductRowSkipped` — false `$product` row skip; remaining row intact.
15. `testUnconfiguredStoreFailsClosedToZero` — store with no config earns nothing, never crashes.
16. `testMalformedPermittedRoleEntriesSkipped` — is_array/isset guards skip garbage entries.

## 5. Files

- Production: `src\functions.php` (get_customer_order_commission).
- New regression assets: `tests\unit\run-commission-regression.php`, `tests\unit\CommissionRegressionTests.php`, `tests\unit\support\commission-case-stubs.php`.

## 6. Result line

```
== COMMISSION on PHP 7.4.33 == Passed: 16, Failed: 0, Total: 16 (exit 0)
== COMMISSION on PHP 8.2.27 == Passed: 16, Failed: 0, Total: 16 (exit 0)
```
