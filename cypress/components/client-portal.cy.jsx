/**
 * Component tests — Synergy client portal (Phase 8.4).
 *
 * The REAL ClientPortalApp runs against the REAL client API facade; only
 * the network boundary is stubbed on `sma-commercial/v1/portal/client-orders`.
 *
 * Coverage: own-order rows, the allow-listed columns only, factual
 * attribution labels (including the explicit record-less state), empty /
 * denied / session / network states, retry, RTL + language switching, the
 * request contract (GET, nonce, no scope parameter) and the privacy
 * guarantee that no commission/payment/contact field is rendered.
 */

import React from 'react';
import {
    mountClient,
    clientConfig,
    CLIENT_ORDERS_PATH,
    CLIENT_NONCE,
} from '../support/mountClient';
import { ClientPortalApp } from '../../frontend-portal/src/client/ClientPortalApp';

const ORDERS = [
    { order_id: 1002, order_status: 'processing', attribution_status: null },
    { order_id: 1001, order_status: 'completed', attribution_status: 'attributed' },
    { order_id: 1000, order_status: 'completed', attribution_status: 'refund_observed' },
];

/**
 * @param {Array} items
 * @returns {Object} Portal list envelope.
 */
function envelope(items) {
    return {
        items,
        total: items.length,
        page: 1,
        per_page: items.length,
        total_pages: 1,
    };
}

describe('Client portal — own orders', () => {
    it('renders only the allow-listed columns for the caller’s orders', () => {
        cy.intercept('GET', CLIENT_ORDERS_PATH, { statusCode: 200, body: envelope(ORDERS) })
            .as('clientOrders');

        mountClient(<ClientPortalApp config={clientConfig()} />);

        cy.wait('@clientOrders');
        cy.get('[data-testid="client-order-row"]').should('have.length', 3);
        cy.get('[data-testid="client-order-id"]').then(($cells) => {
            expect($cells.get(0)).to.contain('1002');
            expect($cells.get(1)).to.contain('1001');
            expect($cells.get(2)).to.contain('1000');
        });

        // Factual order statuses (Persian is the default locale).
        cy.get('[data-testid="client-order-status"]').then(($cells) => {
            expect($cells.get(0)).to.contain('در حال انجام');
            expect($cells.get(1)).to.contain('تکمیل‌شده');
            expect($cells.get(2)).to.contain('تکمیل‌شده');
        });

        // Attribution statuses: explicit values + the honest null state.
        cy.get('[data-testid="client-order-attribution"]').then(($cells) => {
            expect($cells.get(0)).to.contain('رکورد تخصیصی وجود ندارد');
            expect($cells.get(1)).to.contain('تخصیص‌یافته');
            expect($cells.get(2)).to.contain('بازپرداخت مشاهده‌شده');
        });
    });

    it('sends a read-only request with the nonce and no scope parameter', () => {
        cy.intercept('GET', CLIENT_ORDERS_PATH, (req) => {
            expect(req.method).to.eq('GET');
            expect(req.headers['x-wp-nonce']).to.eq(CLIENT_NONCE);
            expect(req.query).to.deep.eq({});
            req.reply({ statusCode: 200, body: envelope(ORDERS) });
        }).as('clientOrders');

        mountClient(<ClientPortalApp config={clientConfig()} />);
        cy.wait('@clientOrders');
        cy.get('[data-testid="client-orders"]').should('exist');
    });

    it('renders RTL Persian by default and switches to English LTR', () => {
        cy.intercept('GET', CLIENT_ORDERS_PATH, { statusCode: 200, body: envelope(ORDERS) });

        mountClient(<ClientPortalApp config={clientConfig()} />);

        cy.get('[data-testid="client-shell"]')
            .should('have.attr', 'dir', 'rtl')
            .and('have.attr', 'lang', 'fa');
        cy.contains('سفارش‌های من').should('be.visible');

        cy.contains('button', 'English').click();

        cy.get('[data-testid="client-shell"]')
            .should('have.attr', 'dir', 'ltr')
            .and('have.attr', 'lang', 'en');
        cy.contains('My Orders').should('be.visible');
        cy.contains('No attribution record').should('exist');
    });

    it('shows an explicit empty state when the client has no orders', () => {
        cy.intercept('GET', CLIENT_ORDERS_PATH, { statusCode: 200, body: envelope([]) });

        mountClient(<ClientPortalApp config={clientConfig()} />);

        cy.get('[data-testid="portal-empty"]').should('contain', 'سفارشی برای نمایش وجود ندارد');
        cy.get('[data-testid="client-orders"]').should('not.exist');
    });

    it('treats a closed denial as terminal with no retry affordance', () => {
        cy.intercept('GET', CLIENT_ORDERS_PATH, {
            statusCode: 403,
            body: { code: 'sma_client_portal_forbidden', message: 'Forbidden', data: { reason: 'no_client_identity' } },
        }).as('denied');

        mountClient(<ClientPortalApp config={clientConfig()} />);

        cy.wait('@denied');
        cy.get('[data-testid="portal-denied"]').should('be.visible');
        cy.get('[data-testid="portal-retry"]').should('not.exist');
    });

    it('offers retry after a session error and recovers', () => {
        let calls = 0;
        cy.intercept('GET', CLIENT_ORDERS_PATH, (req) => {
            calls += 1;
            if (calls === 1) {
                req.reply({
                    statusCode: 401,
                    body: { code: 'sma_client_portal_forbidden', message: 'Unauthenticated', data: { reason: 'unauthenticated' } },
                });

                return;
            }
            req.reply({ statusCode: 200, body: envelope(ORDERS) });
        }).as('clientOrders');

        mountClient(<ClientPortalApp config={clientConfig()} />);

        cy.wait('@clientOrders');
        cy.get('[data-testid="portal-error"]').should('contain', 'نشست شما منقضی شده است');
        cy.get('[data-testid="portal-retry"]').click();
        cy.wait('@clientOrders');
        cy.get('[data-testid="client-order-row"]').should('have.length', 3);
    });

    it('surfaces an unreachable server without inventing data', () => {
        cy.intercept('GET', CLIENT_ORDERS_PATH, { forceNetworkError: true }).as('offline');

        mountClient(<ClientPortalApp config={clientConfig()} />);

        cy.wait('@offline');
        cy.get('[data-testid="portal-error"]').should('contain', 'ارتباط با سرور برقرار نشد');
        cy.get('[data-testid="client-orders"]').should('not.exist');
    });

    it('never renders commission, payment, vendor or contact data', () => {
        cy.intercept('GET', CLIENT_ORDERS_PATH, { statusCode: 200, body: envelope(ORDERS) });

        mountClient(<ClientPortalApp config={clientConfig({ i18nLanguage: 'en' })} />, { language: 'en' });

        cy.get('[data-testid="client-shell"]').then(($shell) => {
            const text = $shell.text();
            ['Commission', 'Payment', 'Payable', 'Vendor', 'Address', 'Phone', 'Email'].forEach((needle) => {
                expect(text).not.to.contain(needle);
            });
        });
        cy.get('[data-testid="client-orders"] th').should('have.length', 3);
    });
});
