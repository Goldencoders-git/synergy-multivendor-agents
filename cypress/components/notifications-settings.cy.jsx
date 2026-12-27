/**
 * Component tests — notification configuration (Phase 9; P9-CFG).
 *
 * The REAL NotificationSettings screen runs inside the REAL PrincipalProvider
 * with only the HTTP boundary stubbed. Proves: no associated Principal means
 * no invented context; server-owned classification/categories/retention are
 * rendered verbatim; channel and template writes post the exact guarded
 * contract (`type` + `payload`) for the selected Principal; the server error
 * message surfaces on a failed save.
 */

import React from 'react';

import { NotificationSettings } from '@features/NotificationSettings';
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
        {
            category_key: 'orders',
            label_en: 'Orders',
            label_fa: 'سفارش‌ها',
            group_availability: ['representative'],
            fields: [{ field: 'order_id', approved: true }, { field: 'customer_email', approved: false }],
        },
    ],
    templates: [
        {
            importance_key: 'normal',
            locale: 'en',
            title_template: 'Template title',
            body_template: 'Template body',
            active: true,
        },
    ],
    retention: [
        {
            policy_key: 'standard',
            label_en: 'Standard',
            label_fa: 'استاندارد',
            duration_days: 90,
            expiry_action: 'archive',
            permanent: 0,
        },
    ],
    matrix: [],
    preferences: {
        admin: [{ category_key: 'orders', channel: '*', enabled: 1, mandatory: 0 }],
        user: [],
    },
    channels: {
        in_app: { enabled: true, provider: 'core.in_app' },
        email: { enabled: false, provider: 'core.wp_mail', from_name: 'Store', from_address: 'store@example.test' },
        retry: { max_attempts: 3, interval_seconds: 300 },
    },
    access: { denied_categories: [] },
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

function mountScreen() {
    return mountWithProviders(
        <PrincipalProvider>
            <NotificationSettings />
        </PrincipalProvider>,
        { route: '/notifications/config' }
    );
}

describe('admin — notification configuration', () => {
    it('refuses to render a context (and requests no config) without an association', () => {
        stubPrincipals([]);
        cy.intercept('GET', pathRe(REST_ROOT + '/notifications/config'), {
            statusCode: 200,
            body: CONFIG,
        }).as('config');

        mountScreen();

        cy.wait('@principals');
        cy.contains(fa.app.notifications.selectPrincipal).should('be.visible');
        cy.get('@config.all').should('have.length', 0);
    });

    it('renders the server-owned classification, categories, retention and channels', () => {
        stubPrincipals([PRINCIPAL]);
        cy.intercept('POST', REST_ROOT + '/principals/context', {
            statusCode: 200,
            body: { principal: PRINCIPAL },
        }).as('validate');
        cy.intercept('GET', pathRe(REST_ROOT + '/notifications/config'), (req) => {
            expect(req.query.principal).to.eq(PRINCIPAL.key);
            req.reply({ statusCode: 200, body: CONFIG });
        }).as('config');

        mountScreen();

        cy.wait('@principals');
        cy.wait('@validate');
        cy.wait('@config');

        cy.contains('h6', fa.app.notifications.classification).should('be.visible');
        cy.contains(fa.app.notifications.settingsSubtitle).should('exist');
        // category row: key + localized label + group + approved-field count (1 of 2)
        cy.contains('td', 'orders').should('be.visible');
        cy.contains('td', 'سفارش‌ها').should('be.visible');
        cy.contains('td', 'representative').should('be.visible');
        cy.contains('td', '1').should('exist');
        // retention row renders duration + expiry action
        cy.contains('td', 'standard').should('be.visible');
        cy.contains('td', '90').should('be.visible');
        cy.contains('td', 'archive').should('be.visible');
        // channel switches mirror the server snapshot (in-app on, email off)
        cy.contains('label', fa.app.notifications.inApp).find('input').should('be.checked');
        cy.contains('label', fa.app.notifications.email).find('input').should('not.be.checked');
        cy.contains('label', fa.app.notifications.fromName)
            .closest('.MuiFormControl-root')
            .find('input')
            .should('have.value', 'Store');
    });

    it('shows a loading state while the configuration read is in flight', () => {
        stubPrincipals([PRINCIPAL]);
        cy.intercept('POST', REST_ROOT + '/principals/context', {
            statusCode: 200,
            body: { principal: PRINCIPAL },
        }).as('validate');
        cy.intercept('GET', pathRe(REST_ROOT + '/notifications/config'), (req) => {
            req.reply({ delay: 500, statusCode: 200, body: CONFIG });
        }).as('config');

        mountScreen();
        cy.wait('@principals');
        cy.wait('@validate');
        cy.get('.MuiCircularProgress-root').should('be.visible');
        cy.wait('@config');
        cy.contains('h6', fa.app.notifications.classification).should('be.visible');
    });

    it('AUD-02: a failed read shows the server message and a retry, never an endless spinner', () => {
        stubPrincipals([PRINCIPAL]);
        cy.intercept('POST', REST_ROOT + '/principals/context', {
            statusCode: 200,
            body: { principal: PRINCIPAL },
        }).as('validate');
        cy.intercept('GET', pathRe(REST_ROOT + '/notifications/config'), {
            statusCode: 500,
            body: { code: 'sma_notification_store_error', message: 'Config store unavailable.' },
        }).as('config');

        mountScreen();
        cy.wait('@config');

        cy.contains('Config store unavailable.').should('be.visible');
        cy.contains('button', fa.app.common.retry).should('be.visible');
        cy.get('.MuiCircularProgress-root').should('not.exist');
        cy.contains('h6', fa.app.notifications.classification).should('not.exist');
    });

    it('AUD-02: retry after a failure re-reads and renders the configuration', () => {
        let attempt = 0;
        stubPrincipals([PRINCIPAL]);
        cy.intercept('POST', REST_ROOT + '/principals/context', {
            statusCode: 200,
            body: { principal: PRINCIPAL },
        }).as('validate');
        cy.intercept('GET', pathRe(REST_ROOT + '/notifications/config'), (req) => {
            attempt += 1;
            if (attempt === 1) {
                req.reply({ statusCode: 500, body: { message: 'Config store unavailable.' } });
                return;
            }
            req.reply({ statusCode: 200, body: CONFIG });
        }).as('config');

        mountScreen();
        cy.wait('@config');
        cy.contains('Config store unavailable.').should('be.visible');

        cy.contains('button', fa.app.common.retry).click();
        cy.wait('@config');

        cy.contains('h6', fa.app.notifications.classification).should('be.visible');
        cy.contains('Config store unavailable.').should('not.exist');
        cy.contains('td', 'orders').should('be.visible');
    });

    it('AUD-02: a persisting failure keeps the error state through repeated retries', () => {
        stubPrincipals([PRINCIPAL]);
        cy.intercept('POST', REST_ROOT + '/principals/context', {
            statusCode: 200,
            body: { principal: PRINCIPAL },
        }).as('validate');
        cy.intercept('GET', pathRe(REST_ROOT + '/notifications/config'), {
            statusCode: 503,
            body: { message: 'Config service degraded.' },
        }).as('config');

        mountScreen();
        cy.wait('@config');

        cy.contains('button', fa.app.common.retry).click();
        cy.wait('@config');
        cy.contains('button', fa.app.common.retry).click();
        cy.wait('@config');

        cy.contains('Config service degraded.').should('be.visible');
        cy.get('.MuiCircularProgress-root').should('not.exist');
    });

    it('AUD-02: an empty configuration snapshot renders an empty state with retry', () => {
        stubPrincipals([PRINCIPAL]);
        cy.intercept('POST', REST_ROOT + '/principals/context', {
            statusCode: 200,
            body: { principal: PRINCIPAL },
        }).as('validate');
        cy.intercept('GET', pathRe(REST_ROOT + '/notifications/config'), {
            statusCode: 200,
            body: null,
        }).as('config');

        mountScreen();
        cy.wait('@config');

        cy.contains(fa.app.notifications.selectPrincipal).should('be.visible');
        cy.contains('button', fa.app.common.retry).should('be.visible');
        cy.get('.MuiCircularProgress-root').should('not.exist');
    });

    it('saves channels through the guarded config endpoint for the selected Principal', () => {
        stubPrincipals([PRINCIPAL]);
        cy.intercept('POST', REST_ROOT + '/principals/context', {
            statusCode: 200,
            body: { principal: PRINCIPAL },
        }).as('validate');
        cy.intercept('GET', pathRe(REST_ROOT + '/notifications/config'), {
            statusCode: 200,
            body: CONFIG,
        }).as('config');
        cy.intercept('POST', pathRe(REST_ROOT + '/notifications/config'), (req) => {
            expect(req.query.principal).to.eq(PRINCIPAL.key);
            expect(req.body.type).to.eq('channels');
            expect(req.body.payload.in_app.enabled).to.eq(true);
            expect(req.body.payload.email.enabled).to.eq(true);
            expect(req.body.payload.email.from_address).to.eq('store@example.test');
            expect(req.body.payload.retry.max_attempts).to.eq(3);
            req.reply({ statusCode: 200, body: { saved: true } });
        }).as('saveConfig');

        mountScreen();
        cy.wait('@config');

        cy.contains('label', fa.app.notifications.email).find('input').check();
        cy.contains('h6', fa.app.notifications.channels)
            .closest('.MuiCard-root')
            .contains('button', fa.app.common.save)
            .click();

        cy.wait('@saveConfig');
        cy.contains(fa.app.common.savedSuccessfully).should('be.visible');
    });

    it('seeds the template editor from the server template and saves it by type', () => {
        stubPrincipals([PRINCIPAL]);
        cy.intercept('POST', REST_ROOT + '/principals/context', {
            statusCode: 200,
            body: { principal: PRINCIPAL },
        }).as('validate');
        cy.intercept('GET', pathRe(REST_ROOT + '/notifications/config'), {
            statusCode: 200,
            body: CONFIG,
        }).as('config');
        cy.intercept('POST', pathRe(REST_ROOT + '/notifications/config'), (req) => {
            expect(req.body.type).to.eq('template');
            expect(req.body.payload.importance_key).to.eq('normal');
            expect(req.body.payload.locale).to.eq('en');
            expect(req.body.payload.title_template).to.eq('Template title edited');
            expect(req.body.payload.body_template).to.eq('Template body');
            req.reply({ statusCode: 200, body: { saved: true } });
        }).as('saveTemplate');

        mountScreen();
        cy.wait('@config');

        cy.contains('label', fa.app.notifications.titleTemplate)
            .closest('.MuiFormControl-root')
            .find('input')
            .should('have.value', 'Template title')
            .clear()
            .type('Template title edited');

        cy.contains('h6', fa.app.notifications.templates)
            .closest('.MuiCard-root')
            .contains('button', fa.app.common.save)
            .click();

        cy.wait('@saveTemplate');
        cy.contains(fa.app.common.savedSuccessfully).should('be.visible');
    });

    it('surfaces the precise server message when a save is rejected (no false success)', () => {
        stubPrincipals([PRINCIPAL]);
        cy.intercept('POST', REST_ROOT + '/principals/context', {
            statusCode: 200,
            body: { principal: PRINCIPAL },
        }).as('validate');
        cy.intercept('GET', pathRe(REST_ROOT + '/notifications/config'), {
            statusCode: 200,
            body: CONFIG,
        }).as('config');
        cy.intercept('POST', pathRe(REST_ROOT + '/notifications/config'), {
            statusCode: 400,
            body: { code: 'sma_notification_invalid', message: 'Invalid retry configuration.' },
        }).as('saveConfig');

        mountScreen();
        cy.wait('@config');

        cy.contains('h6', fa.app.notifications.channels)
            .closest('.MuiCard-root')
            .contains('button', fa.app.common.save)
            .click();

        cy.wait('@saveConfig');
        cy.contains('Invalid retry configuration.').should('be.visible');
        cy.contains(fa.app.common.savedSuccessfully).should('not.exist');
    });
});
