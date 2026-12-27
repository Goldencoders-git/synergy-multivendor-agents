/**
 * Component tests — notification analytics & audit chain (Phase 9; P9-ANL).
 *
 * The REAL NotificationAnalytics screen runs inside the REAL PrincipalProvider.
 * Proves: server totals break down verbatim (no client-side derivation), the
 * channel table and error bucket render the returned rows, the audit list is
 * server-owned, chain verification reflects the server verdict (valid → chip,
 * broken → red chip), CSV export is fetched on demand (never on mount) and
 * produces a real blob, and a rejected read surfaces the server message.
 */

import React from 'react';

import { NotificationAnalytics } from '@features/NotificationAnalytics';
import { PrincipalProvider } from '@app/PrincipalContext';
import { mountWithProviders, REST_ROOT } from '../support/mountApp';
import fa from '../../frontend-admin/src/i18n/fa.json';

const PRINCIPAL = {
    key: 'single_vendor:site:1',
    label: 'Store One',
    mode: 'single',
    provider: null,
    status: 'active',
};

const ANALYTICS = {
    generated: 12,
    delivered: 10,
    failed: 2,
    read: 7,
    unread: 5,
    actions: 3,
    by_category: { orders: 8, payments: 4 },
    by_importance: { normal: 9, important: 3 },
    by_impact: { low: 6, medium: 6 },
    by_channel: {},
    channels: {
        in_app: { delivered: 8, failed: 1, pending: 0 },
        email: { delivered: 2, failed: 1, pending: 1 },
    },
    errors: { 'smtp_timeout': 1, 'invalid_recipient': 1 },
};

const AUDIT = {
    items: [
        { id: 9, event_type: 'notification.created', actor_id: 181, notification_id: 31, created_at: '2026-01-02 03:04:05' },
        { id: 8, event_type: 'delivery.sent', actor_id: 0, notification_id: 31, created_at: '2026-01-02 03:05:00' },
    ],
    total: 2,
    page: 1,
    per_page: 25,
};

function pathRe(path) {
    return new RegExp('^' + path + '(?:[?].*)?$');
}

function stubPrincipals(items) {
    return cy
        .intercept('GET', pathRe(REST_ROOT + '/principals'), {
            statusCode: 200,
            body: { items, claimable: [] },
        })
        .as('principals');
}

function stubReads({ verify = { ok: true, broken_at: null }, analytics = ANALYTICS } = {}) {
    cy.intercept('GET', pathRe(REST_ROOT + '/notifications/analytics'), (req) => {
        expect(req.query.principal).to.eq(PRINCIPAL.key);
        req.reply({ statusCode: 200, body: analytics });
    }).as('analytics');
    cy.intercept('GET', pathRe(REST_ROOT + '/notifications/audit/verify'), {
        statusCode: 200,
        body: verify,
    }).as('verify');
    cy.intercept('GET', pathRe(REST_ROOT + '/notifications/audit'), {
        statusCode: 200,
        body: AUDIT,
    }).as('audit');
}

function mountScreen() {
    return mountWithProviders(
        <PrincipalProvider>
            <NotificationAnalytics />
        </PrincipalProvider>,
        { route: '/notifications/analytics' }
    );
}

describe('admin — notification analytics & audit', () => {
    it('refuses to render a context and reads nothing without an association', () => {
        stubPrincipals([]);
        cy.intercept('GET', pathRe(REST_ROOT + '/notifications/analytics'), {
            statusCode: 200,
            body: ANALYTICS,
        }).as('analytics');

        mountScreen();

        cy.wait('@principals');
        cy.contains(fa.app.notifications.selectPrincipal).should('be.visible');
        cy.get('@analytics.all').should('have.length', 0);
    });

    it('renders the server aggregates, breakdowns and channel table verbatim', () => {
        stubPrincipals([PRINCIPAL]);
        cy.intercept('POST', REST_ROOT + '/principals/context', {
            statusCode: 200,
            body: { principal: PRINCIPAL },
        }).as('validate');
        stubReads();

        mountScreen();
        cy.wait('@analytics');
        cy.wait('@audit');
        cy.wait('@verify');

        cy.contains('h4', fa.app.notifications.analyticsTitle).should('be.visible');

        // six summary cards, values exactly as returned by the server
        const cards = [
            [fa.app.notifications.generated, '12'],
            [fa.app.notifications.delivered, '10'],
            [fa.app.notifications.failed, '2'],
            [fa.app.notifications.read, '7'],
            [fa.app.notifications.unread, '5'],
            [fa.app.notifications.actionsCount, '3'],
        ];
        cards.forEach(([label, value]) => {
            cy.contains('.MuiCard-root', label).contains(value).should('be.visible');
        });

        // breakdown keys are the server's own keys (never localized away)
        cy.contains(fa.app.notifications.byCategory).should('be.visible');
        cy.contains('td', 'orders').should('be.visible');
        cy.contains('td', 'payments').should('be.visible');
        cy.contains(fa.app.notifications.byChannel).should('be.visible');
        cy.contains('td', 'in_app').should('be.visible');
        cy.contains('td', 'email').should('be.visible');
        cy.contains(fa.app.notifications.errors).should('be.visible');
        cy.contains('td', 'smtp_timeout').should('be.visible');
    });

    it('lists the server audit entries and shows the verified chain verdict', () => {
        stubPrincipals([PRINCIPAL]);
        cy.intercept('POST', REST_ROOT + '/principals/context', {
            statusCode: 200,
            body: { principal: PRINCIPAL },
        }).as('validate');
        stubReads();

        mountScreen();
        cy.wait('@audit');

        cy.contains(fa.app.notifications.auditTitle).should('be.visible');
        cy.contains('td', 'notification.created').should('be.visible');
        cy.contains('td', 'delivery.sent').should('be.visible');
        cy.contains('td', '181').should('be.visible');
        cy.contains(fa.app.notifications.auditVerified).should('be.visible');
        cy.contains(fa.app.notifications.auditBroken).should('not.exist');
    });

    it('shows the broken-chain verdict on demand without hiding the audit rows', () => {
        stubPrincipals([PRINCIPAL]);
        cy.intercept('POST', REST_ROOT + '/principals/context', {
            statusCode: 200,
            body: { principal: PRINCIPAL },
        }).as('validate');
        stubReads({ verify: { ok: false, valid: false, broken_at: 8 } });

        mountScreen();
        cy.wait('@verify');

        cy.contains(fa.app.notifications.auditBroken).should('be.visible');
        cy.contains(fa.app.notifications.auditVerified).should('not.exist');
        cy.contains('td', 'notification.created').should('be.visible');
    });

    it('exports CSV only on demand and produces a real blob download', () => {
        stubPrincipals([PRINCIPAL]);
        cy.intercept('POST', REST_ROOT + '/principals/context', {
            statusCode: 200,
            body: { principal: PRINCIPAL },
        }).as('validate');
        stubReads();
        cy.intercept('GET', pathRe(REST_ROOT + '/notifications/analytics/export'), (req) => {
            expect(req.query.principal).to.eq(PRINCIPAL.key);
            req.reply({ statusCode: 200, body: { filename: 'notifications.csv', content: 'id,status\n1,delivered\n' } });
        }).as('export');

        cy.stub(HTMLAnchorElement.prototype, 'click').as('anchorClick');
        cy.spy(URL, 'createObjectURL').as('createObjectURL');

        mountScreen();
        cy.wait('@analytics');
        cy.wait('@audit');
        cy.wait('@verify');

        // AUD-01 regression: opening the screen must request no CSV at all.
        cy.get('@export.all').should('have.length', 0);

        cy.contains('button', fa.app.notifications.exportCsv).click();
        cy.wait('@export');

        // exactly one request per explicit click (the old eager useQuery
        // issued two before the click and could duplicate on refetch)
        cy.get('@export.all').should('have.length', 1);

        cy.get('@createObjectURL').should('have.been.calledOnce');
        cy.get('@createObjectURL').then((spy) => {
            expect(spy.getCall(0).args[0].size).to.be.greaterThan(0);
        });
        cy.get('@anchorClick').should('have.been.calledOnce');
    });

    it('surfaces a rejected analytics read instead of fabricated totals', () => {
        stubPrincipals([PRINCIPAL]);
        cy.intercept('POST', REST_ROOT + '/principals/context', {
            statusCode: 200,
            body: { principal: PRINCIPAL },
        }).as('validate');
        cy.intercept('GET', pathRe(REST_ROOT + '/notifications/audit/verify'), {
            statusCode: 200,
            body: { ok: true },
        }).as('verify');
        cy.intercept('GET', pathRe(REST_ROOT + '/notifications/audit'), {
            statusCode: 200,
            body: AUDIT,
        }).as('audit');
        cy.intercept('GET', pathRe(REST_ROOT + '/notifications/analytics'), {
            statusCode: 500,
            body: { code: 'sma_notification_store_error', message: 'Analytics store unavailable.' },
        }).as('analytics');

        mountScreen();
        cy.wait('@analytics');

        cy.contains('Analytics store unavailable.').should('be.visible');
        cy.contains(fa.app.notifications.generated).should('not.exist');
    });
});
