/**
 * Commission settings flow — load → edit → validated whole-payload save.
 *
 * Exact-title 1:1 port of the Jest suite
 * frontend-admin/src/__tests__/commission-settings.flow.int.test.jsx
 * (jest 6 tests → cypress 6 tests, titles preserved verbatim).
 */

import React from 'react';
import { MemoryRouter } from 'react-router-dom';

import { CommissionSettings } from '@features/CommissionSettings';

import { mountWithProviders } from '../support/mountApp';
import {
    installFlowNetworkIsland,
    journal,
    serverOverrides,
    resetFlowIslandState,
} from '../support/mswInterop';
import { assertCountText } from '../support/rtlDom';

const REST_ROOT_PATH = '/wp-json/sma-admin/v1';

beforeEach(() => {
    installFlowNetworkIsland();
});

afterEach(() => {
    resetFlowIslandState();
});

function render() {
    return mountWithProviders(<MemoryRouter><CommissionSettings /></MemoryRouter>, { router: false });
}

describe('CommissionSettings flow (msw integration)', () => {
    it('loads existing settings with the fixed|percent vocabulary (ثابت / درصدی)', () => {
        render();
        cy.contains('تنظیمات پورسانت دسته‌بندی‌ها').should('be.visible');
        cy.contains('لوازم جانبی').should('be.visible');
        cy.contains('پوشاک').should('be.visible');
        // type selects show the authoritative vocabulary labels
        assertCountText('ثابت', 1);
        assertCountText('درصدی', 1);
        // prefilled numerics
        cy.get('input[name="settings.12.amount"]').should('have.value', '25000');
        cy.get('input[name="settings.12.min"]').should('have.value', '2');
        cy.get('input[name="settings.14.amount"]').should('have.value', '5');
        cy.wrap(null, { log: false, timeout: 5000 }).should(() => {
            expect(journal.countRest('GET', '/commissions/settings')).to.equal(1);
        });
    });

    it('normal edit + confirmation dialog → POST {settings} to the exact path', () => {
        render();
        cy.contains('لوازم جانبی').should('be.visible');

        cy.get('input[name="settings.12.amount"]').clear().type('30000');

        cy.contains('button', 'ذخیره').click();

        cy.get('[role="dialog"]').within(() => {
            cy.contains(/تنظیمات پورسانت ذخیره شود؟/).should('be.visible');
            cy.contains('button', 'تأیید').click();
        });

        cy.wrap(null, { log: false, timeout: 5000 }).should(() => {
            const post = journal.rest.find(
                (entry) => entry.method === 'POST' && entry.pathname.includes('/commissions/settings')
            );
            expect(post).to.exist;
            expect(post.pathname).to.equal(REST_ROOT_PATH + '/commissions/settings');
        });
        cy.contains('با موفقیت ذخیره شد').should('be.visible');
    });

    it('a negative amount fails the client validation snack WITHOUT any POST', () => {
        render();
        cy.contains('لوازم جانبی').should('be.visible');

        cy.get('input[name="settings.12.amount"]').clear().type('-1');

        cy.contains('button', 'ذخیره').click();

        cy.contains('ذخیره ناموفق بود. مقادیر را بررسی کنید.').should('be.visible');
        // no POST was attempted (client-side whitelist is fail-closed)
        cy.wrap(null, { log: false }).should(() => {
            expect(journal.rest.filter((entry) => entry.method === 'POST').length).to.equal(0);
        });
    });

    it('D-5: a server-side validation failure surfaces the precise server message (extractErrorMessage)', () => {
        serverOverrides.failPost = {
            path: '/commissions/settings',
            status: 400,
            body: { code: 'sma_admin_rest_invalid_settings', message: 'Invalid commission settings payload.' },
        };
        render();
        cy.contains('لوازم جانبی').should('be.visible');

        cy.contains('button', 'ذخیره').click();
        cy.get('[role="dialog"]').contains('button', 'تأیید').click();

        // Phase-3.1 D-5 fix: the catch now reads error.message (the
        // normalized server message) before the i18n fallback, so the
        // precise server-side validation copy reaches the user.
        cy.contains('Invalid commission settings payload.').should('be.visible');
        // the generic fallback is NOT shown when a server message exists,
        // and success never shows
        cy.contains('ذخیره ناموفق بود. مقادیر را بررسی کنید.').should('not.exist');
        cy.contains('با موفقیت ذخیره شد').should('not.exist');
    });

    it('a successful save invalidates the read → the settings endpoint is refetched', () => {
        render();
        cy.contains('لوازم جانبی').should('be.visible');
        let before = 0;
        cy.wrap(null, { log: false, timeout: 5000 }).should(() => {
            before = journal.countRest('GET', '/commissions/settings');
            expect(before).to.be.at.least(1);
        });

        cy.contains('button', 'ذخیره').click();
        cy.get('[role="dialog"]').contains('button', 'تأیید').click();

        cy.wrap(null, { log: false, timeout: 5000 }).should(() => {
            expect(journal.countRest('GET', '/commissions/settings')).to.be.at.least(before + 1);
        });
    });

    it('401 on load surfaces the server error inside the load-error branch (no fabricated form)', () => {
        serverOverrides.failGet = {
            path: '/commissions/settings',
            status: 401,
            body: { code: 'rest_cookie_invalid_nonce', message: 'Cookie nonce is invalid.' },
        };
        render();
        cy.contains('Cookie nonce is invalid.').should('be.visible');
        cy.get('input[name="settings.12.amount"]').should('not.exist');
    });
});
