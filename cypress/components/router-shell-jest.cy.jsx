/**
 * Router + AppShell behavior: hash routing inside the single WP-admin
 * page, lazy chunks behind Suspense, sidebar navigation, selected state,
 * 404 → dashboard fallback. The HTTP layer rides the cy.intercept island
 * so the shell exercises the real features underneath.
 *
 * Exact-title 1:1 port of the Jest suite
 * frontend-admin/src/__tests__/router-shell.int.test.jsx
 * (jest 5 tests → cypress 5 tests, titles preserved verbatim).
 *
 * Charts are shimmed at the module boundary (same webpack exact-path
 * alias as the dashboard/reports flow ports — canvas irrelevant, contract
 * observable). The jest `location.hash = h; createAppRouter()` pair maps
 * to a queued window mutation followed by mounting RouterProvider, so
 * the router is created AFTER the hash is seeded (same ordering).
 */

import React from 'react';
import { RouterProvider } from 'react-router-dom';

import { createAppRouter } from '@app/router';
import { NAV_ITEMS } from '@app/AppShell';

import { mountWithProviders } from '../support/mountApp';
import {
    installFlowNetworkIsland,
    journal,
    resetFlowIslandState,
} from '../support/mswInterop';
import { assertCountText } from '../support/rtlDom';

beforeEach(() => {
    installFlowNetworkIsland();
});

afterEach(() => {
    resetFlowIslandState();
});

function shellRoutes(initialHash) {
    // the real WP host injects dir=rtl on <html>; the jest beforeEach set
    // it explicitly in jsdom — same assertion-relevant state here.
    cy.window().then((win) => {
        win.document.documentElement.setAttribute('dir', 'rtl');
        if (initialHash === '') {
            win.location.hash = '#';
        } else {
            win.location.hash = initialHash.replace('#', '#');
        }
        return win;
    }).then(() => {
        return mountWithProviders(<RouterProvider router={createAppRouter()} />, { router: false });
    });
}

describe('hash router (msw integration)', () => {
    it('empty hash → the dashboard renders through its lazy chunk', () => {
        shellRoutes('');
        // 'پیشخوان' matches the nav item and the page header (breadcrumb
        // shows the admin prefix here)
        assertCountText('پیشخوان', 2);
        cy.get('[data-testid="dashboard-echarts-mock"]').should('exist');
        cy.wrap(null, { log: false, timeout: 5000 }).should(() => {
            expect(journal.countRest('GET', '/stats/dashboard')).to.equal(1);
        });
    });

    it('an unknown hash resolves to the dashboard route (catch-all redirect)', () => {
        shellRoutes('#/no-such-screen');
        assertCountText('پیشخوان', 1);
        cy.get('[data-testid="dashboard-echarts-mock"]').should('exist');
        // PD-06: the fallback is a real navigation to the established
        // dashboard, so an invalid hash never stays in the addressable URL.
        cy.location('hash').should('eq', '#/dashboard');
    });

    it('a valid route with a path parameter is not swallowed by the fallback', () => {
        shellRoutes('#/representatives/7');
        // the parameterized detail route keeps its URL and does not redirect
        cy.location('hash').should('eq', '#/representatives/7');
        cy.get('[data-testid="dashboard-echarts-mock"]').should('not.exist');
    });
});

describe('AppShell navigation (msw integration)', () => {
    it('sidebar lists the visible nav labels, grouped by operator job', () => {
        shellRoutes('#/dashboard');
        // the sidebar is the labeled navigation (breadcrumb nav is separate)
        cy.get('[role="navigation"][aria-label="پیشخوان مدیریت"]').as('sidebar');
        cy.get('@sidebar').contains('a', /نمایندگان/).should('exist');
        cy.get('@sidebar').contains('a', /تأیید مدارک/).should('exist');
        cy.get('@sidebar').contains('a', /برداشت‌ها/).should('exist');
        cy.get('@sidebar').contains('a', /محصولات/).should('exist');
        // the previously hidden settings entry is discoverable now
        cy.get('@sidebar').contains('a', /تنظیمات پورسانت دسته‌ها/).should('exist');
        // the new ecosystem groups are present
        cy.get('@sidebar').contains('a', /کسب‌وکارها/).should('exist');
        cy.get('@sidebar').contains('a', /تسویه/).should('exist');
        cy.get('@sidebar').contains('a', /ماژول‌ها/).should('exist');
    });

    it('navigating updates the URL hash and mounts the destination chunk', () => {
        shellRoutes('#/dashboard');
        assertCountText('پیشخوان', 1);

        // the withdraws link lives in the sidebar AND the (withdraws)
        // breadcrumb once routed; scope to the sidebar nav
        cy.get('[role="navigation"][aria-label="پیشخوان مدیریت"]').as('sidebar');
        cy.get('@sidebar').contains('a', /برداشت‌ها/).click();
        // aria-current follows the active route
        cy.get('@sidebar').contains('a', /برداشت‌ها/).then(() => {
            cy.wrap(null, { log: false, timeout: 5000 }).should(() => {
                const doc = cy.state('document');
                const nav = [...doc.querySelectorAll('[role="navigation"]')].find(
                    (n) => n.getAttribute('aria-label') === 'پیشخوان مدیریت'
                );
                const active = [...nav.querySelectorAll('a')].find((a) => /برداشت‌ها/.test(a.textContent));
                expect(active.getAttribute('aria-current')).to.equal('page');
            });
        });
    });
});

describe('NAV_ITEMS contract', () => {
    it('matches the real route table (no fabricated entries)', () => {
        expect(NAV_ITEMS.map((item) => item.path)).to.deep.equal([
            '/dashboard',
            '/principals',
            '/representatives',
            '/marketers',
            '/affiliates',
            '/customers',
            '/agreements',
            '/commissions/orders',
            '/commissions/obligations',
            '/commissions/settings',
            '/settlement',
            '/adjustments',
            '/withdraws',
            '/products',
            '/verifications',
            '/notifications',
            '/notifications/settings',
            '/notifications/bulk',
            '/notifications/analytics',
            '/reports',
            '/modules',
            '/settings',
            '/audit',
            '/help',
        ]);
    });
});
