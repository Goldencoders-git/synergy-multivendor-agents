/**
 * Component test — administration notification list (Phase 9; §17.1).
 *
 * Mounts the REAL Notifications screen inside the REAL PrincipalProvider and
 * the accepted provider stack, stubbing only the HTTP boundary. Proves:
 *   - no associated Principal → the screen refuses to invent a context;
 *   - a single authorized Principal is server-validated, then the list is
 *     requested with that explicit `principal` parameter;
 *   - the server-owned durable row renders with localized content.
 */

import React from 'react';

import { Notifications } from '@features/Notifications';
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

const CONFIG = {
    importance: [
        { level_key: 'normal', label_en: 'Normal', label_fa: 'عادی', rank: 0, active: 1 },
        { level_key: 'important', label_en: 'Important', label_fa: 'مهم', rank: 2, active: 1 },
    ],
    impact: [{ level_key: 'medium', label_en: 'Medium', label_fa: 'متوسط', rank: 1, active: 1 }],
    categories: [
        { category_key: 'orders', label_en: 'Orders', label_fa: 'سفارش‌ها', group_availability: ['representative'] },
    ],
    templates: [],
    retention: [],
    matrix: [],
    preferences: { admin: [], user: [] },
    channels: {
        in_app: { enabled: true, provider: 'core.in_app' },
        email: { enabled: true, provider: 'core.wp_mail', from_name: '', from_address: '' },
        retry: { max_attempts: 3, interval_seconds: 300 },
    },
    access: { denied_categories: [] },
};

const LIST = {
    items: [
        {
            id: 7,
            title_en: 'Order shipped',
            title_fa: 'سفارش ارسال شد',
            body_en: 'Your order is on the way.',
            body_fa: 'سفارش شما در راه است.',
            category_key: 'orders',
            importance_key: 'important',
            impact_key: 'medium',
            status: 'active',
            created_at: '2026-01-02 03:04:05',
            recipient_count: 1,
            delivery_count: 1,
        },
    ],
    total: 1,
    page: 1,
    per_page: 10,
    denied: false,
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

function stubContextValidation() {
    return cy
        .intercept('POST', REST_ROOT + '/principals/context', {
            statusCode: 200,
            body: { principal: PRINCIPAL },
        })
        .as('validate');
}

function mountScreen() {
    return mountWithProviders(
        <PrincipalProvider>
            <Notifications />
        </PrincipalProvider>,
        { route: '/notifications' }
    );
}

describe('admin — notification list (Principal scoped)', () => {
    it('refuses to render a context when the administrator has no association', () => {
        stubPrincipals([]);
        cy.intercept('GET', pathRe(REST_ROOT + '/notifications'), {
            statusCode: 200,
            body: LIST,
        }).as('notifications');

        mountScreen();

        cy.wait('@principals');
        cy.contains(fa.app.notifications.selectPrincipal).should('be.visible');
        cy.get('@notifications.all').should('have.length', 0);
    });

    it('validates the sole Principal and lists the durable notification', () => {
        stubPrincipals([PRINCIPAL]);
        stubContextValidation();
        cy.intercept('GET', pathRe(REST_ROOT + '/notifications/config'), {
            statusCode: 200,
            body: CONFIG,
        }).as('config');
        cy.intercept('GET', pathRe(REST_ROOT + '/notifications'), (req) => {
            // The selected context is passed explicitly on every request.
            expect(req.query.principal).to.eq(PRINCIPAL.key);
            req.reply({ statusCode: 200, body: LIST });
        }).as('notifications');

        mountScreen();

        cy.wait('@principals');
        cy.wait('@validate');
        cy.wait('@notifications');
        cy.wait('@config');

        cy.contains('h4', fa.app.notifications.title).should('be.visible');
        cy.contains(fa.app.notifications.subtitle).should('exist');
        cy.contains('سفارش ارسال شد').should('be.visible');
        cy.contains('سفارش‌ها').should('exist');
    });
});
