/**
 * Component tests — Synergy portal screens (Phase 8.2).
 *
 * The REAL portal components run against the REAL read-only API facade;
 * only the network boundary is stubbed with cy.intercept on the
 * `sma-commercial/v1/portal/*` routes.
 *
 * Coverage: context-driven navigation, overview counts, agreements list,
 * supervision (Representative and Marketer views), the narrow Online
 * Marketer order/commission columns, legacy links, empty / denied /
 * permission / server states, retry, RTL + language switching, and the
 * privacy guarantee that no customer contact or contract-term data is
 * rendered anywhere.
 */

import React from 'react';
import { mountPortal, portalConfig, PORTAL_REST_ROOT } from '../support/mountPortal';
import { PortalApp } from '../../frontend-portal/src/app/PortalApp';

const REP_CONTEXT = {
    role: 'representative',
    principal: { key: 'single_vendor:site:1', label: 'Store One', mode: 'single', provider: null },
    mode: 'single',
    sections: ['dashboard', 'agreements', 'supervision', 'financials', 'legacy'],
    counts: { agreements_total: 2, agreements_active: 1, supervision_total: 1, orders_total: null },
    marketer: null,
    legacy_links: [
        { key: 'representative', url: 'http://wp.test/my-account/representative/' },
        { key: 'unsafe', url: 'javascript:alert(1)' },
    ],
};

const MARKETER_CONTEXT = {
    role: 'marketer',
    principal: { key: 'provider:dokan:10', label: 'Store A', mode: 'multivendor', provider: 'dokan' },
    mode: 'multivendor',
    sections: ['dashboard', 'agreements', 'supervision', 'orders', 'financials'],
    counts: { agreements_total: 1, agreements_active: 1, supervision_total: null, orders_total: 2 },
    marketer: {
        supervisor: { id: 20, name: 'Rep Twenty' },
        access_mode: 'online',
        contact_access: false,
    },
    legacy_links: [],
};

const AGREEMENTS = [
    {
        id: 11,
        category: 'representatives',
        status: 'active',
        valid_from: 1735689600,
        valid_to: null,
        created_at: 1735689600,
        // Commercial terms MUST NOT be part of the portal payload (P8-D3).
        terms: { commission_type: 'percent', commission_value: 987654 },
    },
    {
        id: 12,
        category: 'affiliates',
        status: 'suspended',
        valid_from: null,
        valid_to: 1767225600,
        created_at: 1735689600,
        terms: { commission_type: 'fixed', commission_value: 987654 },
    },
];

const ORDERS = [
    {
        order_id: 5001,
        order_status: 'completed',
        commission_id: 901,
        commission_base: 100,
        commission_amount: 12.5,
        commission_status: 'calculated',
    },
    {
        order_id: 5002,
        order_status: 'processing',
        commission_id: 902,
        commission_base: 40,
        commission_amount: 5,
        commission_status: 'registered',
    },
];

const REP_SUPERVISION = {
    role: 'representative',
    marketers: [
        { id: 30, name: 'Marketer Thirty', status: 'active' },
        { id: 31, name: 'Marketer Thirty One', status: 'active' },
    ],
    contact_access: false,
};

const MARKETER_SUPERVISION = {
    role: 'marketer',
    supervisor: { id: 20, name: 'Rep Twenty' },
    access_mode: 'online',
    contact_access: false,
};

/**
 * Financial projection fixture (Phase 8.3). Mirrors
 * PortalFinancialService::financials() EXACTLY: canonical decimal
 * strings, no client-side derivation. Provider evidence, history,
 * contact data and internal terms are deliberately absent.
 */
const FINANCIALS = {
    read_only: true,
    status: 'available',
    reason: '',
    currency: null,
    payable: null,
    paid: null,
    multi_currency: true,
    balances: [
        { beneficiary_type: 'marketer', currency: 'IRR', payable: '1000.50' },
    ],
    totals: [
        { currency: 'IRR', payable: '1000.50', paid: '225.00' },
        { currency: 'USD', payable: '20.00', paid: '10.00' },
    ],
    commissions: [
        {
            commission_id: 901,
            order_id: 5001,
            order_status: 'completed',
            commission_base: 100,
            commission_amount: 12.5,
            commission_status: 'calculated',
            beneficiary_type: 'marketer',
            created_at: 1735689600,
        },
    ],
    settlements: [
        {
            batch_id: 701,
            status: 'paid',
            currency: 'IRR',
            period_from: 1735689600,
            period_to: 1735776000,
            allocated: '150.00',
            commission_count: 1,
            created_at: 1735776000,
        },
    ],
    payments: [
        {
            payment_id: 801,
            batch_id: 701,
            state: 'confirmed_success',
            amount: '150.00',
            currency: 'IRR',
            created_at: 1735776000,
        },
    ],
};

function financialsWith(overrides = {}) {
    return { ...FINANCIALS, ...overrides };
}

const CROSS_PRINCIPAL_FINANCIALS = financialsWith({
    status: 'cross_principal_financials',
    reason: 'cross_principal_financials',
    multi_currency: false,
    balances: [],
    totals: [],
});

const DURABLE_UNAVAILABLE_FINANCIALS = financialsWith({
    status: 'durable_unavailable',
    reason: 'durable_unavailable',
    multi_currency: false,
    balances: [],
    totals: [],
});

const IDLE_FINANCIALS = financialsWith({
    multi_currency: false,
    balances: [{ beneficiary_type: 'marketer', currency: 'IRR', payable: '0.00' }],
    totals: [{ currency: 'IRR', payable: '0.00', paid: '0.00' }],
    commissions: [],
    settlements: [],
    payments: [],
});

/**
 * Envelope shape returned by PortalRestController::envelope().
 *
 * @param {Array} items
 * @returns {Object}
 */
function envelope(items) {
    return { items, total: items.length, page: 1, per_page: items.length, total_pages: 1 };
}

function stubContext(context = REP_CONTEXT) {
    return cy
        .intercept('GET', PORTAL_REST_ROOT + '/portal/context', {
            statusCode: 200,
            body: context,
        })
        .as('context');
}

function stubAgreements(items = AGREEMENTS) {
    return cy
        .intercept('GET', PORTAL_REST_ROOT + '/portal/agreements', {
            statusCode: 200,
            body: envelope(items),
        })
        .as('agreements');
}

function stubSupervision(body = REP_SUPERVISION) {
    return cy
        .intercept('GET', PORTAL_REST_ROOT + '/portal/supervision', {
            statusCode: 200,
            body,
        })
        .as('supervision');
}

function stubOrders(items = ORDERS) {
    return cy
        .intercept('GET', PORTAL_REST_ROOT + '/portal/orders', {
            statusCode: 200,
            body: envelope(items),
        })
        .as('orders');
}

function stubFinancials(body = FINANCIALS) {
    return cy
        .intercept('GET', PORTAL_REST_ROOT + '/portal/financials', {
            statusCode: 200,
            body,
        })
        .as('financials');
}

function mountApp(language = 'en') {
    return mountPortal(<PortalApp config={portalConfig({ i18nLanguage: language })} />, { language });
}

describe('portal — overview', () => {
    it('shows the representative counts and the resolved Principal', () => {
        stubContext();
        stubAgreements();
        stubSupervision();
        mountApp();

        cy.get('[data-testid="portal-dashboard"]').should('be.visible');
        cy.get('[data-testid="portal-card-agreements"]').should('contain.text', '2');
        cy.get('[data-testid="portal-card-agreements"]').should('contain.text', 'Active: 1');
        cy.get('[data-testid="portal-card-supervision"]').should('contain.text', '1');
        cy.get('[data-testid="portal-card-orders"]').should('not.exist');
        cy.get('[data-testid="portal-principal-panel"]').should('contain.text', 'Store One');
        cy.get('[data-testid="portal-principal-panel"]').should('contain.text', 'Single vendor');
        cy.get('[data-testid="portal-role"]').should('have.text', 'Representative');
    });

    it('shows the Marketer order count instead of supervision', () => {
        stubContext(MARKETER_CONTEXT);
        stubAgreements([]);
        stubSupervision(MARKETER_SUPERVISION);
        stubOrders();
        mountApp();

        cy.get('[data-testid="portal-card-orders"]').should('contain.text', '2');
        cy.get('[data-testid="portal-card-supervision"]').should('not.exist');
        cy.get('[data-testid="portal-principal-panel"]').should('contain.text', 'Store A');
        cy.get('[data-testid="portal-principal-panel"]').should('contain.text', 'Multivendor');
    });
});

describe('portal — agreements', () => {
    it('lists own agreements with localized category/status and no terms', () => {
        stubContext();
        stubAgreements();
        stubSupervision();
        mountApp();

        cy.get('[data-testid="portal-nav-agreements"]').click();

        cy.get('[data-testid="portal-agreements-table"] tbody tr').should('have.length', 2);
        cy.get('[data-testid="portal-agreements-table"]').should('contain.text', 'Representation');
        cy.get('[data-testid="portal-agreements-table"]').should('contain.text', 'Active');
        cy.get('[data-testid="portal-agreements-table"]').should('contain.text', 'Suspended');
        cy.get('[data-testid="portal-agreements"]')
            .invoke('text')
            .should('not.contain', '987654')
            .and('not.contain', 'commission');
    });

    it('shows the empty state when no agreements exist', () => {
        stubContext();
        stubAgreements([]);
        stubSupervision();
        mountApp();

        cy.get('[data-testid="portal-nav-agreements"]').click();
        cy.get('[data-testid="portal-empty"]').should('contain.text', 'No agreements to display');
        cy.get('[data-testid="portal-agreements-table"]').should('not.exist');
    });
});

describe('portal — supervision', () => {
    it('lists the Representative’s supervised marketers', () => {
        stubContext();
        stubAgreements();
        stubSupervision();
        mountApp();

        cy.get('[data-testid="portal-nav-supervision"]').click();

        cy.get('[data-testid="portal-supervision-table"] tbody tr').should('have.length', 2);
        cy.get('[data-testid="portal-supervision-table"]').should('contain.text', 'Marketer Thirty');
        cy.get('[data-testid="portal-supervision-table"]').should('contain.text', 'Active');
        cy.get('[data-testid="portal-supervisor-panel"]').should('not.exist');
    });

    it('shows the Marketer supervisor, Online mode and the privacy statement', () => {
        stubContext(MARKETER_CONTEXT);
        stubAgreements([]);
        stubSupervision(MARKETER_SUPERVISION);
        stubOrders();
        mountApp();

        cy.get('[data-testid="portal-nav-supervision"]').click();

        cy.get('[data-testid="portal-supervisor-name"]').should('have.text', 'Rep Twenty');
        cy.get('[data-testid="portal-access-mode"]').should('have.text', 'Online');
        cy.get('[data-testid="portal-contact-access"]').should('have.text', 'Not allowed');
        cy.get('[data-testid="portal-supervision"]')
            .invoke('text')
            .should('contain', 'never shown');
    });

    it('localizes the Offline access mode instead of echoing the raw token', () => {
        // Phase 8.6 regression: MODE_OFFLINE = 'offline' is a real Marketer
        // state (BIZ-D021) and must render through the i18n catalog, not as
        // the raw `offline` fallback. Before the fix the access.offline key
        // did not exist, so this line rendered the bare token.
        stubContext(MARKETER_CONTEXT);
        stubAgreements([]);
        stubSupervision({ ...MARKETER_SUPERVISION, access_mode: 'offline' });
        stubOrders();
        mountApp();

        cy.get('[data-testid="portal-nav-supervision"]').click();

        cy.get('[data-testid="portal-access-mode"]').should('have.text', 'Offline');
    });
});

describe('portal — orders (Online Marketer only)', () => {
    it('renders only the approved order/commission columns', () => {
        stubContext(MARKETER_CONTEXT);
        stubAgreements([]);
        stubSupervision(MARKETER_SUPERVISION);
        stubOrders();
        mountApp();

        cy.get('[data-testid="portal-nav-orders"]').click();

        cy.get('[data-testid="portal-orders-table"] tbody tr').should('have.length', 2);
        cy.get('[data-testid="portal-orders-table"]').should('contain.text', '5001');
        cy.get('[data-testid="portal-orders-table"]').should('contain.text', 'Completed');
        cy.get('[data-testid="portal-orders-table"]').should('contain.text', '12.5');
        cy.get('[data-testid="portal-orders-table"]').should('contain.text', 'Calculated');
        cy.get('[data-testid="portal-orders"]')
            .invoke('text')
            .should('not.contain', 'billing')
            .and('not.contain', 'shipping')
            .and('not.contain', 'phone')
            .and('not.contain', '@');
    });

    it('shows the empty state when nothing is attributed', () => {
        stubContext(MARKETER_CONTEXT);
        stubAgreements([]);
        stubSupervision(MARKETER_SUPERVISION);
        stubOrders([]);
        mountApp();

        cy.get('[data-testid="portal-nav-orders"]').click();
        cy.get('[data-testid="portal-empty"]').should('contain.text', 'No orders have been attributed');
    });

    it('never offers the orders section to a Representative', () => {
        stubContext();
        stubAgreements();
        stubSupervision();
        mountApp();

        cy.get('[data-testid="portal-nav-orders"]').should('not.exist');
    });
});

describe('portal — finances (read-only own visibility)', () => {
    it('renders exact server totals, history and the multi-currency hint', () => {
        stubContext(MARKETER_CONTEXT);
        stubAgreements([]);
        stubSupervision(MARKETER_SUPERVISION);
        stubOrders();
        stubFinancials();
        mountApp();

        cy.get('[data-testid="portal-nav-financials"]').click();

        cy.get('[data-testid="portal-financials-totals"] tbody tr').should('have.length', 2);
        cy.get('[data-testid="portal-financials-totals-payable-0"]').should('contain.text', '1,000.50');
        cy.get('[data-testid="portal-financials-totals-paid-0"]').should('contain.text', '225.00');
        cy.get('[data-testid="portal-financials-totals-payable-1"]').should('contain.text', '20.00');
        cy.get('[data-testid="portal-financials-multi-currency"]').should('contain.text', 'no conversion');

        cy.get('[data-testid="portal-financials-balances"]').should('contain.text', 'Marketer');
        cy.get('[data-testid="portal-financials-commissions"]').should('contain.text', '5001');
        cy.get('[data-testid="portal-financials-settlements"]').should('contain.text', '701');
        cy.get('[data-testid="portal-financials-settlements"]').should('contain.text', 'Paid');
        cy.get('[data-testid="portal-financials-payments"]').should('contain.text', '801');
        cy.get('[data-testid="portal-financials-payments"]').should('contain.text', '150.00');
        cy.get('[data-testid="portal-financials-payments"]').should('contain.text', 'Confirmed');
    });

    it('withholds every amount on a cross-Principal span but keeps own history', () => {
        stubContext(MARKETER_CONTEXT);
        stubAgreements([]);
        stubSupervision(MARKETER_SUPERVISION);
        stubOrders();
        stubFinancials(CROSS_PRINCIPAL_FINANCIALS);
        mountApp();

        cy.get('[data-testid="portal-nav-financials"]').click();

        cy.get('[data-testid="portal-financials-notice"]')
            .should('contain.text', 'span more than one business');
        cy.get('[data-testid="portal-financials-totals"]').should('not.exist');
        cy.get('[data-testid="portal-financials-balances"]').should('not.exist');
        // Read-only history remains visible and shows only own rows.
        cy.get('[data-testid="portal-financials-commissions"]').should('contain.text', '5001');
        cy.get('[data-testid="portal-financials-payments"]').should('contain.text', '801');
    });

    it('withholds amounts when the durable ledger is unavailable', () => {
        stubContext(REP_CONTEXT);
        stubAgreements();
        stubSupervision();
        stubFinancials(DURABLE_UNAVAILABLE_FINANCIALS);
        mountApp();

        cy.get('[data-testid="portal-nav-financials"]').click();

        cy.get('[data-testid="portal-financials-notice"]')
            .should('contain.text', 'ledger is currently unavailable');
        cy.get('[data-testid="portal-financials-totals"]').should('not.exist');
        cy.get('[data-testid="portal-financials-balances"]').should('not.exist');
    });

    it('shows the durable zero and the empty history message for an idle account', () => {
        stubContext(MARKETER_CONTEXT);
        stubAgreements([]);
        stubSupervision(MARKETER_SUPERVISION);
        stubOrders();
        stubFinancials(IDLE_FINANCIALS);
        mountApp();

        cy.get('[data-testid="portal-nav-financials"]').click();

        cy.get('[data-testid="portal-financials-totals-payable-0"]').should('contain.text', '0.00');
        cy.get('[data-testid="portal-financials-totals-paid-0"]').should('contain.text', '0.00');
        cy.get('[data-testid="portal-empty"]').should('contain.text', 'No financial records');
        cy.get('[data-testid="portal-financials-multi-currency"]').should('not.exist');
    });

    it('renders no provider evidence, contact data or contract terms, and never mutates', () => {
        stubContext(MARKETER_CONTEXT);
        stubAgreements([]);
        stubSupervision(MARKETER_SUPERVISION);
        stubOrders();
        stubFinancials();
        mountApp();

        cy.get('[data-testid="portal-nav-financials"]').click();

        cy.get('[data-testid="portal-financials"]')
            .invoke('text')
            .should('not.contain', 'SECRET-PROVIDER-REF')
            .and('not.contain', 'evidence')
            .and('not.contain', 'billing')
            .and('not.contain', 'shipping')
            .and('not.contain', '@');

        // Read-only: no button or form is offered anywhere in the section.
        cy.get('[data-testid="portal-financials"] button').should('not.exist');
        cy.get('[data-testid="portal-financials"] form').should('not.exist');
        cy.get('[data-testid="portal-financials"]').should('contain.text', 'Read-only');
    });

    it('localizes exact amounts in Persian with Persian digits, without float parsing', () => {
        stubContext(MARKETER_CONTEXT);
        stubAgreements([]);
        stubSupervision(MARKETER_SUPERVISION);
        stubOrders();
        stubFinancials();
        mountApp('fa');

        cy.get('[data-testid="portal-nav-financials"]').click();

        // 1000.50 → ۱٬۰۰۰٫۵۰ (grouped, Persian separators/digits).
        cy.get('[data-testid="portal-financials-totals-payable-0"]')
            .should('contain.text', '۱٬۰۰۰٫۵۰');
        cy.get('[data-testid="portal-financials-totals-paid-0"]')
            .should('contain.text', '۲۲۵٫۰۰');
    });
});

describe('portal — legacy representative pages', () => {
    it('links only safe legacy URLs and never an unsafe scheme', () => {
        stubContext();
        stubAgreements();
        stubSupervision();
        mountApp();

        cy.get('[data-testid="portal-nav-legacy"]').click();

        cy.get('[data-testid="portal-legacy-representative"]')
            .should('have.attr', 'href', 'http://wp.test/my-account/representative/');
        cy.get('[data-testid="portal-legacy-unsafe"]').should('not.exist');
    });
});

describe('portal — failure states', () => {
    it('shows a terminal denial (403) with no retry and no navigation', () => {
        cy.intercept('GET', PORTAL_REST_ROOT + '/portal/context', {
            statusCode: 403,
            body: { code: 'sma_portal_forbidden', message: 'Forbidden', data: { reason: 'no_identity' } },
        }).as('denied');
        mountApp();

        cy.get('[data-testid="portal-denied"]').should('contain.text', 'do not have access');
        cy.get('[data-testid="portal-retry"]').should('not.exist');
        cy.get('[data-testid="portal-nav"]').should('not.exist');
    });

    it('shows a permission error (403) for a resource the role may not read', () => {
        stubContext(MARKETER_CONTEXT);
        stubAgreements([]);
        stubSupervision(MARKETER_SUPERVISION);
        cy.intercept('GET', PORTAL_REST_ROOT + '/portal/orders', {
            statusCode: 403,
            body: { code: 'sma_commercial_forbidden', message: 'Forbidden' },
        }).as('ordersForbidden');
        mountApp();

        cy.get('[data-testid="portal-nav-orders"]').click();
        cy.get('[data-testid="portal-error"]').should('contain.text', 'not allowed');
    });

    it('surfaces a session error (401) inside the section', () => {
        stubContext();
        cy.intercept('GET', PORTAL_REST_ROOT + '/portal/agreements', {
            statusCode: 401,
            body: { code: 'sma_commercial_forbidden', message: 'Unauthorized' },
        }).as('agreementsUnauthorized');
        stubSupervision();
        mountApp();

        cy.get('[data-testid="portal-nav-agreements"]').click();
        cy.get('[data-testid="portal-error"]').should('contain.text', 'session has expired');
    });

    it('retries the failed context request on demand', () => {
        let calls = 0;
        cy.intercept('GET', PORTAL_REST_ROOT + '/portal/context', (req) => {
            calls += 1;
            if (calls === 1) {
                req.reply({ statusCode: 500, body: { code: 'server_error', message: 'boom' } });
                return;
            }
            req.reply({ statusCode: 200, body: REP_CONTEXT });
        }).as('contextFlaky');
        stubAgreements();
        stubSupervision();
        mountApp();

        cy.get('[data-testid="portal-error"]').should('be.visible');
        cy.get('[data-testid="portal-retry"]').click();
        cy.get('[data-testid="portal-card-agreements"]').should('contain.text', '2');
    });
});

describe('portal — navigation and localization', () => {
    it('switches sections without reloading the host', () => {
        stubContext();
        stubAgreements();
        stubSupervision();
        mountApp();

        cy.get('[data-testid="portal-dashboard"]').should('be.visible');
        cy.get('[data-testid="portal-nav-agreements"]').click();
        cy.get('[data-testid="portal-agreements"]').should('be.visible');
        cy.get('[data-testid="portal-dashboard"]').should('not.exist');
        cy.get('[data-testid="portal-nav-agreements"]').should('have.attr', 'aria-current', 'page');
    });

    it('defaults to Persian RTL and toggles to English LTR', () => {
        stubContext();
        stubAgreements();
        stubSupervision();
        mountApp('fa');

        cy.get('[data-testid="portal-shell"]').should('have.attr', 'dir', 'rtl');
        cy.get('[data-testid="portal-nav-agreements"]').should('contain.text', 'قراردادها');

        cy.get('[data-testid="portal-language-toggle"]').click();

        cy.get('[data-testid="portal-shell"]').should('have.attr', 'dir', 'ltr');
        cy.get('[data-testid="portal-nav-agreements"]').should('contain.text', 'Agreements');
    });
});
