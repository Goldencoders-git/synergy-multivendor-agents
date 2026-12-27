# WordPress Admin Main Menu — Root-Cause Report

> Date: 2026-12-06. Reported symptom: “the main Synergy MultiVendor Agents
> menu is completely absent from the WordPress Admin sidebar.”
> **Result: not reproducible as a product-code defect on this installation.**
> The menu is registered, rendered, laid out, visible and functional for all
> three administrator accounts. No product code was changed. The report below
> is the evidence chain and the remaining plausible explanations.

## 1. Registration path (inspected end to end)

| Item | Finding |
|---|---|
| Registration hooks | `RepresentativeAdmin::__construct()` → `add_action('admin_menu', …, 9998)`; `AdminAppAssets::__construct()` → `add_action('admin_menu', …, 9999)` |
| Top-level menu | `add_menu_page('Synergy Systems', 'Synergy Systems', 'manage_options', 'synergy-systems', …, 'dashicons-palmtree', 28)` |
| Parent guard | `check_my_menu_item('synergy-systems', false)` skips a duplicate top-level registration only; submenus still attach to the existing parent |
| Submenus (18 registered) | `synergy-systems` (parent), `representatives`, `representative-verifications`, `representatives-withdraw`, `representatives-product-settings`, `representative-data`, `management`, `management#`, `management#/plans`, `management#/projects`, `management#/contracts`, `management#/contractors`, `freelance`, `freelance#`, `freelance#/projects`, `freelance#/form`, `freelance#/transitions`, `sma-admin` |
| Requirement | `manage_options` for the parent and every rendered submenu |
| React host | `AdminAppAssets::register_admin_page()` adds `sma-admin` under `synergy-systems`; `render_app_page()` outputs `#sma-admin-root` |
| Removal logic | none (`remove_menu_page` / `remove_submenu_page` absent from the plugin) |
| Hiding CSS/JS | none: no `#adminmenu`, `toplevel_page_*`, `display:none` rule touches it in `assets/css/representative-admin.css` or `assets/js/representative.js` |

## 2. Live verification

**2.1 Menu registry (real `admin_menu` action, three administrator accounts).**
A read-only PHP probe booted WordPress in admin context, fired the real
`admin_menu` action and dumped `$menu`/`$submenu`:

```
user 181: synergy-systems => manage_options      (18 submenus, incl. sma-admin)
user 182: synergy-systems => manage_options      (18 submenus)
user 1  : synergy-systems => manage_options      (18 submenus)
```

All three hold `manage_options` and their roles are `administrator`.

**2.2 Served admin HTML.** An authenticated request to `/wp-admin/index.php`
contains:

```html
<li class="wp-has-submenu wp-not-current-submenu menu-top toplevel_page_synergy-systems"
    id="toplevel_page_synergy-systems">
  <a href='admin.php?page=synergy-systems' …>
    <div class='wp-menu-image dashicons-before dashicons-palmtree'></div>
    <div class='wp-menu-name'>Synergy Systems</div>
```

No `hide-if-js` class, no inline rule targeting it. The horizontal position is
the normal RTL right edge.

**2.3 Layout geometry (live browser, Cypress/Electron).**

| Viewport | `#adminmenu` | Horizontal page overflow |
|---|---|---|
| 1280×800 | x=1120, w=160, visible | none |
| 1366×800 | x=1206, w=160, visible | none |
| 1440×900 | x=1280, w=160, visible | none |
| 1920×1080 | x=1760, w=160, visible | none |

The apparent “missing menu” in the first screenshots was a capture artifact:
the Electron window screenshots at 1280 px while `cy.viewport()` had laid the
page out at 1440 px, cropping the right 160 px — exactly the menu column. A
true 1280 px viewport capture shows the menu, its icon and its expanded
submenu (screenshot: `cypress/screenshots/zz-diag-menu-layout.spec.cy.js/admin-menu-viewport/app-1280.png`).

**2.4 Navigation behaviour (new E2E suite `00-admin-menu-navigation`).**
Passing checks: top-level menu visible with all expected submenus; core,
WooCommerce and Dokan menus untouched; reload persistence; logout +
fresh login; app page mounts the real bundle (RTL, `fa-IR`, no uncaught JS
errors); every destination opens its own page; current-page highlighting;
anonymous direct access lands on `wp-login.php`.

## 3. Why the owner may still see it as absent

Ranked, with what to check:

1. **Collapsed menu (auto-fold) at a narrow window.** Below ~960 px WordPress
   shows icon-only mode; the palmtree icon is the only clue. Hovering reveals
   the submenus. Press the “Collapse menu” control at the sidebar bottom.
2. **Looking for the plugin name.** The top-level label is **“Synergy
   Systems”**; the product application itself is the last submenu **“Synergy
   Admin App”** (`admin.php?page=sma-admin`). A user scanning for “Synergy
   MultiVendor Agents” will not find that string anywhere in the sidebar.
3. **Stale admin CSS/cache or an outdated browser tab** after an
   update/deactivation cycle. Hard refresh (`Ctrl+F5`) and confirm the plugin
   is active.
4. **A different site/account than this test installation** (three
   administrators here all see it).
5. **A browser extension or user stylesheet** hiding admin menu items.

## 4. Conclusion and recommendation

- No product-code defect was found in registration, capability gating,
  rendering or hiding. Nothing was changed.
- Recommendation (needs Product Owner authorization because it changes UI
  copy): rename the top-level menu to the product name, keeping the
  `synergy-systems` slug and `sma-admin` submenu, or add the product name as a
  second label. This is a discoverability fix, not an access fix — label and
  icon changes only.
- The new `00-admin-menu-navigation` suite runs first in the E2E order, so any
  future regression that really removes the entry point fails immediately.
