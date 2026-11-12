/**
 * Cypress component-testing support file.
 *
 * Mirrors the WP host environment the jest/RTL suite creates
 * (RTL document direction, contract-faithful runtime config) so every
 * mounted component runs through its real code path.
 */

/* The WP host renders the admin app inside an rtl/fa document. */
document.documentElement.setAttribute('dir', 'rtl');
document.documentElement.setAttribute('lang', 'fa');
