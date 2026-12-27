# Dokan Compatibility Matrix — Executed Results

> Date: 2026-12-06. Site: `http://projects.test`, WordPress 7.1.5, PHP 8.2.27,
> WooCommerce 10.4.3, Dokan Lite 4.2.4. All results below are from actual runs
> in this mission, not carried over from the audit.

## Configuration B — Dokan active (normal state)

| Area | Check | Result |
|---|---|---|
| Plugin init | Home page, `/wp-admin/`, admin app | PASS — HTTP 200, no fatal |
| Admin menu | `00-admin-menu-navigation` | **8/8 PASS** incl. submenus, reload, fresh login, current-page highlight, anonymous denial |
| Vendor surface | `15-vendor-notifications-dokan` | **5/5 PASS**: anonymous 401; Dokan-resolved vendor inbox 200 with `surface=dokan`; vendor-only audiences; forged notification id 404; preferences scoped; stable after reload |
| Provider detection | Vendor route probe | `surface=dokan`, vendor id resolved from Dokan store meta |
| PHP Dokan-sensitive suites | `run-p82-dokan-adapter` 5, `run-p81-access` 22, `run-p85-notifications` 10, `run-p82-portal` 37, `run-p84-client` 12, `run-core-kernel` 12 | PASS |
| Full regression | 42 PHP runners / 3,046 assertions; 36 component specs / 239 tests; E2E 17 specs / 58 tests (52 pass, 6 pending) | 0 failures (E2E: 6 pending, see below) |
| Invalid/missing vendor data | forged id 404, non-vendor caller denied (`sma_portal_forbidden` / `no_identity`) | PASS |
| Dokan dashboard UI | **Not present in this repository** | NOT EXECUTED as UI — the integration contract (REST surface + identity resolution) is covered; Dokan owns the dashboard screen |

## Configuration A — Dokan installed but inactive

Mechanism: `C:/Users/Synergy/AppData/Local/Temp/sma-dokan-toggle.php off`
(snapshots `active_plugins`, deactivates only `dokan-lite/dokan.php`), then the
audited suites, then `on` + `verify`.

| Check | Result |
|---|---|
| Adapter capabilities | `available=false`, `operational=false`, vendor lookup unavailable |
| `vendorIdForUser(181)` | `0` |
| Admin menu | `00-admin-menu-navigation` **8/8 PASS** — the Dokan menu assertion is configuration-gated, everything else unchanged |
| Fallback spec | `16-dokan-absent-fallback` **4/4 PASS** — admin app boots and renders; `sma-admin/v1` + `sma-commercial/v1` stay registered; vendor inbox refuses with 403 `no_identity`; portal host renders no mount node |
| Auth/access | `01-admin-auth-access` 4/4 |
| Principal switcher | `13-principal-switcher` 2/2 |
| PHP subsets | `p82-dokan-adapter` 5/5, `p81-access` 22/22, `p85-notifications` 10/10, `p82-portal` 37/37, `p84-client` 12/12, `core-kernel` 12/12, static 738/738 |
| Fatal/missing-function | none observed |

Combined absent-window run after the configuration-aware fix: **12/12 PASS**.

## Configuration C — state transitions

| Step | Evidence |
|---|---|
| Before | `active_plugins` digest `c04d9f60f242ef6840dbfdb60cfca98550acfb21f1dc95fe69dbaccfc96ef8ec`, 8 plugins, Dokan active |
| During | snapshot file created; digest changed to the deactivated state; Dokan functions absent |
| After | `restored=exact`, digest back to `c04d9f60f242ef6840dbfdb60cfca98550acfb21f1dc95fe69dbaccfc96ef8ec`, `dokan_active=yes`, count 8 |
| Re-detection | Vendor route returns 200 with `surface=dokan` again; Principal rows unchanged |

This cycle was executed twice; both restores verified byte-identical.

## Configuration A′ — Dokan not installed (files removed)

**NOT EXECUTED.** Removing plugin files is destructive and explicitly out of
scope. The inactive state above exercises the same `function_exists` /
adapter-unavailable fallbacks; the only untested delta is a missing Dokan
directory (autoload/path assumptions), which is documented as a residual gap.

## Remaining limitations

1. Dokan’s own vendor dashboard is not part of this repository; its rendered UI
   cannot be asserted here. The integration contracts this plugin owns (vendor
   identity, principal mapping, notification REST surface) are covered.
2. Under Dokan, representative principal resolution requires a vendor mapping;
   the fixture representative has none and correctly fails closed. A mapped
   representative fixture needs an owner-approved model (see PD-05 in the
   defect register).
