/**
 * Component tests — Synergy portal notifications (Phase 9 durable inbox).
 *
 * The REAL PortalApp + REAL NotificationsScreen run against the REAL portal
 * API facade; only the network boundary is stubbed on
 * `sma-commercial/v1/portal/notifications*`.
 *
 * Phase 9 replaced the retired Phase 8.5 "unavailable" projection with the
 * authorized durable read model. This suite proves the approved participant
 * contract:
 *   - the authorized inbox renders server-owned content + read state;
 *   - mark-read / mark-all / interactive actions call the exact server
 *     routes (the client never decides access);
 *   - own-preference writes are POSTed and mandatory policy is displayed;
 *   - denied / permission / session / network states are still honest;
 *   - the read request carries the nonce and only approved filters;
 *   - Persian RTL default and English LTR switching.
 */

import React from 'react';
import {
    mountPortal,
    portalConfig,
    PORTAL_REST_ROOT,
    PORTAL_NONCE,
} from '../support/mountPortal';
import { PortalApp } from '../../frontend-portal/src/app/PortalApp';
import en from '../../frontend-portal/src/i18n/en.json';
import fa from '../../frontend-portal/src/i18n/fa.json';

const NOTIFICATIONS_PATH = PORTAL_REST_ROOT + '/portal/notifications';
const PREFERENCES_PATH = NOTIFICATIONS_PATH + '/preferences';

const REP_CONTEXT = {
    role: 'representative',
    principal: { key: 'single_vendor:site:1', label: 'Store One', mode: 'single', provider: null },
    mode: 'single',
    sections: ['dashboard', 'agreements', 'supervision', 'financials', 'notifications', 'legacy'],
    counts: { agreements_total: 0, agreements_active: 0, supervision_total: 0, orders_total: null },
    marketer: null,
    legacy_links: [],
};

/** Durable authorized projection (server-owned fields only). */
const ITEM_ONE = {
    notification: {
        id: 1,
        title_en: 'Order shipped',
        title_fa: 'سفارش ارسال شد',
        body_en: 'Your order is on the way.',
        body_fa: 'سفارش شما در راه است.',
        category_key: 'orders',
        importance_key: 'important',
        impact_key: 'medium',
        status: 'active',
        created_at: '2026-01-02 03:04:05',
    },
    recipient: { id: 11, audience: 'representative', read: false, read_at: null },
    actions: [
        {
            action_key: 'view_order',
            label_en: 'View order',
            label_fa: 'مشاهده سفارش',
            destination_type: 'internal',
            target: '/orders/55',
        },
    ],
};

const ITEM_TWO = {
    notification: {
        id: 2,
        title_en: 'Payment settled',
        title_fa: 'پرداخت تسویه شد',
        body_en: 'Your settlement completed.',
        body_fa: 'تسویه شما تکمیل شد.',
        category_key: 'payments',
        importance_key: 'normal',
        impact_key: 'low',
        status: 'active',
        created_at: '2026-01-01 10:00:00',
    },
    recipient: { id: 12, audience: 'representative', read: true, read_at: '2026-01-01 11:00:00' },
    actions: [],
};

const READY = {
    status: 'available',
    read_only: false,
    total: 2,
    unread: 1,
    page: 1,
    per_page: 50,
    items: [ITEM_ONE, ITEM_TWO],
};

const EMPTY = {
    status: 'available',
    read_only: false,
    total: 0,
    unread: 0,
    page: 1,
    per_page: 50,
    items: [],
};

const PREFS = {
    preferences: [
        { scope: 'user', category_key: '*', channel: '*', enabled: 1, mandatory: 0, group_key: '*' },
        { scope: 'user', category_key: 'security', channel: '*', enabled: 1, mandatory: 1, group_key: '*' },
    ],
    channels: { in_app: { enabled: true }, email: { enabled: true } },
};

/** Escapes a literal path and allows an optional query string. */
function pathRe(path) {
    const escaped = path.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
    return new RegExp('^' + escaped + '(\\?.*)?$');
}

function stubContext() {
    return cy
        .intercept('GET', pathRe(PORTAL_REST_ROOT + '/portal/context'), {
            statusCode: 200,
            body: REP_CONTEXT,
        })
        .as('context');
}

function stubNotifications(body) {
    return cy
        .intercept('GET', pathRe(NOTIFICATIONS_PATH), { statusCode: 200, body })
        .as('notifications');
}

function stubPreferences(body) {
    return cy
        .intercept('GET', pathRe(PREFERENCES_PATH), { statusCode: 200, body })
        .as('preferences');
}

function mountApp(language = 'en') {
    return mountPortal(
        <PortalApp config={portalConfig({ i18nLanguage: language })} />,
        { language }
    );
}

function openNotifications() {
    cy.get('[data-testid="portal-nav-notifications"]').click();
}

describe('portal — durable notifications inbox', () => {
    it('renders the authorized durable items with localized content and read state', () => {
        stubContext();
        stubNotifications(READY);
        stubPreferences(PREFS);
        mountApp('en');

        cy.get('[data-testid="portal-nav-notifications"]')
            .should('contain.text', en['nav.notifications']);
        openNotifications();

        cy.wait('@notifications');
        cy.wait('@preferences');
        cy.get('[data-testid="notifications-screen"]').should('be.visible');
        cy.get('[data-testid="notifications-list"]').should('be.visible');

        cy.get('[data-testid="notification-1"]').within(() => {
            cy.contains('Order shipped');
            cy.contains('Your order is on the way.');
            cy.contains(en['category_notification.orders']);
            cy.contains(en['importance_notification.important']);
            cy.get('.sma-notification__badge').should('contain.text', en['notifications.unread']);
        });

        cy.get('[data-testid="notification-2"]').within(() => {
            cy.contains('Payment settled');
            cy.get('.sma-notification__badge').should('not.exist');
        });

        cy.get('[data-testid="notifications-unread"]').should('contain.text', '1');
    });

    it('renders the explicit empty state for an authorized empty inbox', () => {
        stubContext();
        stubNotifications(EMPTY);
        stubPreferences({ preferences: [], channels: {} });
        mountApp('en');

        openNotifications();
        cy.wait('@notifications');

        cy.get('[data-testid="portal-empty"]').should('contain.text', en['notifications.empty']);
        cy.get('[data-testid="notifications-list"]').should('not.exist');
    });

    it('sends the nonce and only approved filters on the read request', () => {
        stubContext();
        cy.intercept('GET', pathRe(NOTIFICATIONS_PATH), (req) => {
            expect(req.method).to.eq('GET');
            expect(req.headers['x-wp-nonce']).to.eq(PORTAL_NONCE);
            expect(req.query.unread_only).to.eq('false');
            req.reply({ statusCode: 200, body: READY });
        }).as('notifications');
        stubPreferences(PREFS);

        mountApp('en');
        openNotifications();
        cy.wait('@notifications');
        cy.get('[data-testid="notifications-screen"]').should('exist');
    });

    it('marks one notification read through the server route', () => {
        stubContext();
        stubNotifications(READY);
        stubPreferences(PREFS);
        cy.intercept('POST', pathRe(NOTIFICATIONS_PATH + '/1/read'), {
            statusCode: 200,
            body: { read: true, notification_id: 1 },
        }).as('markRead');

        mountApp('en');
        openNotifications();
        cy.wait('@notifications');

        cy.get('[data-testid="notification-1"]')
            .contains('button', en['notifications.markRead'])
            .click();

        cy.wait('@markRead').its('request.method').should('eq', 'POST');
        cy.get('[data-testid="notification-2"]')
            .contains('button', en['notifications.markRead'])
            .should('not.exist');
    });

    it('marks all as read through the server route', () => {
        stubContext();
        stubNotifications(READY);
        stubPreferences(PREFS);
        cy.intercept('POST', pathRe(NOTIFICATIONS_PATH + '/read-all'), {
            statusCode: 200,
            body: { marked: 1 },
        }).as('markAll');

        mountApp('en');
        openNotifications();
        cy.wait('@notifications');

        cy.get('[data-testid="notifications-mark-all"]').click();
        cy.wait('@markAll').its('request.method').should('eq', 'POST');
    });

    it('executes an allowed interactive action and reports completion', () => {
        stubContext();
        stubNotifications(READY);
        stubPreferences(PREFS);
        cy.intercept('POST', pathRe(NOTIFICATIONS_PATH + '/1/actions/view_order'), {
            statusCode: 200,
            body: { ok: true, status: 'completed' },
        }).as('action');

        mountApp('en');
        openNotifications();
        cy.wait('@notifications');

        cy.get('[data-testid="notification-action-view_order"]').click();
        cy.wait('@action').then((interception) => {
            expect(interception.request.method).to.eq('POST');
            expect(interception.request.url).to.contain('idempotency_key=');
        });
        cy.get('[data-testid="notifications-notice"]')
            .should('contain.text', en['notifications.actionDone']);
    });

    it('writes only the caller\'s own preference layer', () => {
        stubContext();
        stubNotifications(READY);
        stubPreferences(PREFS);
        cy.intercept('POST', pathRe(PREFERENCES_PATH), (req) => {
            expect(req.method).to.eq('POST');
            expect(req.body).to.have.property('preference');
            expect(req.body.preference.category_key).to.eq('*');
            expect(req.body.preference.channel).to.eq('*');
            expect(req.body.preference.enabled).to.eq(0);
            req.reply({ statusCode: 200, body: { saved: true } });
        }).as('savePreference');

        mountApp('en');
        openNotifications();
        cy.wait('@notifications');
        cy.wait('@preferences');

        cy.get('[data-testid="notifications-preferences"] input[type="checkbox"]')
            .first()
            .uncheck();

        cy.wait('@savePreference');
    });

    it('shows mandatory policy without letting the client hide it', () => {
        stubContext();
        stubNotifications(READY);
        stubPreferences(PREFS);
        mountApp('en');

        openNotifications();
        cy.wait('@preferences');
        cy.get('[data-testid="notifications-preferences"]')
            .should('contain.text', en['notifications.mandatory']);
    });
});

describe('portal — notification failure states', () => {
    it('shows a terminal denial (403) with no rotating retry', () => {
        stubContext();
        stubPreferences({ preferences: [], channels: {} });
        cy.intercept('GET', pathRe(NOTIFICATIONS_PATH), {
            statusCode: 403,
            body: {
                code: 'sma_portal_forbidden',
                message: 'Forbidden',
                data: { reason: 'no_identity' },
            },
        }).as('denied');

        mountApp('en');
        openNotifications();

        cy.wait('@denied');
        cy.get('[data-testid="portal-denied"]').should('be.visible');
        cy.get('[data-testid="portal-retry"]').should('not.exist');
    });

    it('shows a permission error (403) for a resource the role may not read', () => {
        stubContext();
        stubPreferences({ preferences: [], channels: {} });
        cy.intercept('GET', pathRe(NOTIFICATIONS_PATH), {
            statusCode: 403,
            body: { code: 'sma_commercial_forbidden', message: 'Forbidden' },
        }).as('forbidden');

        mountApp('en');
        openNotifications();

        cy.wait('@forbidden');
        cy.get('[data-testid="portal-error"]').should('contain.text', en['state.errorPermission']);
        cy.get('[data-testid="portal-retry"]').should('be.visible');
    });

    it('surfaces a session error (401) with retry', () => {
        stubContext();
        stubPreferences({ preferences: [], channels: {} });
        cy.intercept('GET', pathRe(NOTIFICATIONS_PATH), {
            statusCode: 401,
            body: { code: 'sma_commercial_forbidden', message: 'Unauthorized' },
        }).as('unauthorized');

        mountApp('en');
        openNotifications();

        cy.wait('@unauthorized');
        cy.get('[data-testid="portal-error"]').should('contain.text', en['state.errorSession']);
        cy.get('[data-testid="portal-retry"]').should('be.visible');
    });

    it('surfaces an unreachable server without inventing data', () => {
        stubContext();
        stubPreferences({ preferences: [], channels: {} });
        cy.intercept('GET', pathRe(NOTIFICATIONS_PATH), { forceNetworkError: true }).as('offline');

        mountApp('en');
        openNotifications();

        cy.wait('@offline');
        cy.get('[data-testid="portal-error"]').should('contain.text', en['state.errorNetwork']);
        cy.get('[data-testid="notifications-list"]').should('not.exist');
        cy.get('[data-testid="portal-empty"]').should('not.exist');
    });

    it('retries a failed read and recovers to the authorized inbox', () => {
        stubContext();
        stubPreferences(PREFS);
        let calls = 0;
        cy.intercept('GET', pathRe(NOTIFICATIONS_PATH), (req) => {
            calls += 1;
            if (calls === 1) {
                req.reply({ statusCode: 500, body: { code: 'server_error', message: 'boom' } });
                return;
            }
            req.reply({ statusCode: 200, body: READY });
        }).as('flaky');

        mountApp('en');
        openNotifications();

        cy.wait('@flaky');
        cy.get('[data-testid="portal-error"]').should('be.visible');
        cy.get('[data-testid="portal-retry"]').click();
        cy.wait('@flaky');
        cy.get('[data-testid="notifications-list"]').should('be.visible');
    });
});

describe('portal — notification localization', () => {
    it('renders Persian RTL by default and switches to English LTR', () => {
        stubContext();
        stubNotifications(READY);
        stubPreferences(PREFS);
        mountApp('fa');

        cy.get('[data-testid="portal-shell"]')
            .should('have.attr', 'dir', 'rtl')
            .and('have.attr', 'lang', 'fa');
        cy.get('[data-testid="portal-nav-notifications"]')
            .should('contain.text', fa['nav.notifications']);

        openNotifications();
        cy.wait('@notifications');
        cy.get('[data-testid="notifications-screen"]')
            .should('contain.text', fa['notifications.title'])
            .and('contain.text', 'سفارش ارسال شد');

        cy.get('[data-testid="portal-language-toggle"]').click();

        cy.get('[data-testid="portal-shell"]')
            .should('have.attr', 'dir', 'ltr')
            .and('have.attr', 'lang', 'en');
        cy.get('[data-testid="portal-nav-notifications"]')
            .should('contain.text', en['nav.notifications']);
        cy.get('[data-testid="notifications-screen"]')
            .should('contain.text', en['notifications.title'])
            .and('contain.text', 'Order shipped');
    });
});
