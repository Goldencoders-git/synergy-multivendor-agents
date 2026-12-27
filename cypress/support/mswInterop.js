/**
 * Cypress support: cy.intercept network island — the FAITHFUL transcription
 * of frontend-admin/src/__tests__/msw-support.js (msw/node) into the
 * Cypress intercept model. The jest harness must stay jest-only, so the
 * fixtures/journal/overrides were transposed 1:1:
 *
 * - SAME fixture objects, byte-for-byte (never invented shapes).
 * - SAME journal contract (rest entries: method/path/pathname/search/
 *   headers/params/body; ajax entries: body/headers).
 * - SAME serverOverrides contract (failGet/failPost/legacyResponse/reset)
 *   evaluated at REQUEST time, exactly as the msw handlers did.
 * - Constants come from the existing cypress support mountApp (single
 *   truth for the contract URLs + nonces on the Cypress side).
 *
 * There is no msw here: every handler is a cy.intercept registration that
 * must be installed per-spec via installFlowNetworkIsland() (a queued
 * Cypress command, so it runs inside the command queue order).
 */

import {
    WP_HOST,
    REST_ROOT,
    REST_SYNERGY,
    ADMIN_AJAX_URL,
    REST_NONCE,
    REP_ADMIN_NONCE,
} from './mountApp';

export const REST_ROOT_PATH = '/wp-json/sma-admin/v1';
export const REST_SYNERGY_PATH = '/wp-json/synergy/v1';

/* ------------------------------------------------------------------ */
/* Fixture data (mirrors the real PHP-computed response shapes)        */
/* ------------------------------------------------------------------ */

export const dashboardFixture = {
    representatives: {
        total: 8,
        pending_verify: 3,
        commissions: 1250000,
    },
    withdraws: {
        processing: 315000,
        amounts: { '1': 150000, '2': 90000, '3': 315000, '4': 45000 },
        counts: { '1': 2, '2': 1, '3': 3, '4': 1 },
    },
};

export const representativesFixture = [
    {
        id: 101,
        display_name: 'علی رضایی',
        user_login: 'ali.rezaei',
        selling: 1,
        fully_verified: 1,
        personal_verify_status: 'approved',
        address_verify_status: 'submitted',
        metrics: { commissions_total: 620000, remain: 155000, withdraws_total: 465000, completed_orders: 24 },
    },
    {
        id: 102,
        display_name: 'مریم صادقی',
        user_login: 'maryam.s',
        selling: 0,
        fully_verified: 0,
        personal_verify_status: 'submitted',
        address_verify_status: 'rejected',
        metrics: { commissions_total: 180000, remain: 180000, withdraws_total: 0, completed_orders: 9 },
    },
    {
        id: 103,
        display_name: 'حسین کاظمی',
        user_login: 'hossein.k',
        selling: 1,
        fully_verified: 1,
        personal_verify_status: 'approved',
        address_verify_status: 'approved',
        metrics: { commissions_total: 450000, remain: 450000, withdraws_total: 0, completed_orders: 12 },
    },
];

export const representativeDetailFixture = {
    ...representativesFixture[0],
    user_email: 'ali.rezaei@example.test',
    registered: '2024-05-01 08:15:00',
    confirmations: {
        personal_verify_status: 'approved',
        address_verify_status: 'submitted',
        company_verify_status: 'verified',
    },
};

export const ecosystemSettingsFixture = {
    representative: { label: '', commission_type: '', commission: '', writable: true },
    defaults: {
        fields: ['label', 'commission_type', 'commission'],
        commissionTypes: ['fixed', 'percent', 'percentage', 'flat'],
        precedence: ['representatives', 'principals', 'system'],
        layers: {
            system: { label: '', commission_type: '', commission: '' },
            principals: {},
            representatives: {
                101: { label: 'پیش‌فرض نماینده', commission_type: 'fixed', commission: '5000' },
            },
        },
        appliesTo: 'new_records_only',
    },
    modules: { representatives: true, affiliates: false, marketers: false, attribution: false, settlements: true },
    settlement: { toggleable: true, note: 'settlements' },
    payment_gateway: {
        adapter: 'test_adapter',
        adapter_available: true,
        adapter_label: 'Test adapter (isolated, network-free, NOT a real gateway)',
        adapters: [
            {
                id: 'test_adapter',
                label: 'Test adapter (isolated, network-free, NOT a real gateway)',
                mode: 'test',
                production: false,
                description: 'Deterministic local test adapter. It performs no network I/O and cannot prove real gateway connectivity.',
            },
        ],
        callback_url: '/wp-json/sma-commercial/v1/settlement/payment/callback',
        callback_secret_configured: false,
        real_gateway_connected: false,
        note: 'No real payment provider is connected or verified.',
    },
};

export const withdrawsFixture = [
    {
        id: 55,
        date: '2025-08-12 10:30:00',
        user: { display_name: 'علی رضایی' },
        amount: 150000,
        status: 1,
        description: 'درخواست اول',
        decision: { reason: '', decided_by: 0, decided_by_name: '', decided_at: '' },
        history: [],
    },
    {
        id: 56,
        date: '2025-08-14 12:00:00',
        user: { display_name: 'مریم صادقی' },
        amount: 90000,
        status: 2,
        description: '',
        decision: { reason: 'بررسی شد', decided_by: 1, decided_by_name: 'مدیر', decided_at: '2025-08-15 08:00:00' },
        history: [
            {
                status: 2,
                status_label: 'تأییدشده',
                previous_status: 1,
                previous_label: 'ارسال‌شده',
                actor_id: 1,
                actor_name: 'مدیر',
                has_reason: true,
                at: '2025-08-15 08:00:00',
            },
        ],
    },
    { id: 57, date: '2025-08-20 09:45:00', user: { display_name: 'حسین کاظمی' }, amount: 315000, status: 3, description: 'پرداخت بانکی', decision: { reason: '', decided_by: 0, decided_by_name: '', decided_at: '' }, history: [] },
    { id: 58, date: '2025-08-22 18:20:00', user: { display_name: 'سارا نوری' }, amount: 45000, status: 4, description: 'رد به دلیل مغایرت', decision: { reason: 'مغایرت مبلغ', decided_by: 1, decided_by_name: 'مدیر', decided_at: '2025-08-23 09:00:00' }, history: [] },
];

export const withdrawStatusLabels = {
    1: 'ارسال‌شده',
    2: 'تأییدشده',
    3: 'پرداخت‌شده',
    4: 'ردشده',
};

export const productsFixture = [
    { id: 9001, name: 'لپ‌تاپ مدل A', type: 'simple', price: 42000000, sale_price: 0, stock_status: 'instock', update_by_bot: '1' },
    { id: 9002, name: 'گوشی مدل B', type: 'simple', price: 18000000, sale_price: 17000000, stock_status: 'outofstock', update_by_bot: '0' },
];

export const commissionOrdersFixture = [
    {
        order_id: 8001,
        date: '2025-07-30 14:10:00',
        total: 245000,
        commission: 24500,
        items: [{ name: 'کالای نمونه', quantity: 2 }],
    },
    // Second PHP-computed row (same contract shape; added in phase 3.1 so
    // the D-6 regression proves MULTIPLE uniquely-keyed rows render).
    {
        order_id: 8002,
        date: '2025-08-02 11:05:00',
        total: 88000,
        commission: 4400,
        items: [{ name: 'کالای دوم', quantity: 1 }],
    },
];

export const commissionSettingsFixture = {
    settings: [
        { term_id: 12, name: 'لوازم جانبی', type: 'fixed', amount: 25000, min: 2 },
        { term_id: 14, name: 'پوشاک', type: 'percent', amount: 5, min: 1 },
    ],
};

/* ------------------------------------------------------------------ */
/* Request journal — exact msw-support.js contract                     */
/* ------------------------------------------------------------------ */

export const journal = {
    rest: [],
    ajax: [],
    unmatched: [],
    countRest(method, substring) {
        return journal.rest.filter((entry) => entry.method === method && entry.pathname.includes(substring)).length;
    },
    lastAjax() {
        return journal.ajax[journal.ajax.length - 1] || null;
    },
    ajaxCount() {
        return journal.ajax.length;
    },
    reset() {
        journal.rest = [];
        journal.ajax = [];
        journal.unmatched = [];
    },
};

/* ------------------------------------------------------------------ */
/* Per-test error injection + legacy response override (same contract) */
/* ------------------------------------------------------------------ */

export const serverOverrides = {
    failGet: null,       // { path?: String|RegExp, status: Number, body?: Object } | { network: true }
    failPost: null,      // { path?: String|RegExp, status: Number, body?: Object } — applies to REST POST handlers
    legacyResponse: null, // custom admin-ajax payload ({status:'error'|'verify',...})
    reset() {
        serverOverrides.failGet = null;
        serverOverrides.failPost = null;
        serverOverrides.legacyResponse = null;
    },
};

/* ------------------------------------------------------------------ */
/* Recording helpers (msw `recordRest` semantics)                      */
/* ------------------------------------------------------------------ */

function pathnameOf(url) {
    const u = new URL(url);
    return u.pathname;
}

function searchOf(req) {
    return { ...(req.query || {}) };
}

function headerEntries(headers) {
    if (!headers) {
        return {};
    }
    if (typeof headers.entries === 'function') {
        return Object.fromEntries(headers.entries());
    }
    // msw Headers.entries() lowercases names; mirror that.
    const flat = {};
    Object.keys(headers).forEach((key) => {
        flat[String(key).toLowerCase()] = headers[key];
    });
    return flat;
}

/** Records a REST request; returns the pathname for scoped failure checks. */
function recordRest(req, params = undefined, body = undefined) {
    const pathname = pathnameOf(req.url);
    journal.rest.push({
        method: String(req.method),
        path: pathname + (req.url.includes('?') ? req.url.slice(req.url.indexOf('?')) : ''),
        pathname,
        search: searchOf(req),
        headers: headerEntries(req.headers),
        params,
        body,
    });
    return pathname;
}

/** Returns a reply spec when the per-test failure spec applies. */
function scopedFailure(spec, pathname) {
    if (!spec) {
        return null;
    }
    if (spec.path && !pathname.includes(spec.path)) {
        return null;
    }
    if (spec.network) {
        return { forceNetworkError: true };
    }
    return {
        statusCode: spec.status || 500,
        body: spec.body || { code: 'rest_cookie_invalid_nonce', message: 'Cookie nonce is invalid.' },
    };
}

/** admin-ajax bodies may arrive pre-parsed (object) or raw (string). */
function ajaxParamsOf(req) {
    if (req.body && typeof req.body === 'object') {
        return { ...req.body };
    }
    return Object.fromEntries(new URLSearchParams(req.body || ''));
}

/* ------------------------------------------------------------------ */
/* Route installation (1:1 handler semantics from msw-support.js)      */
/* ------------------------------------------------------------------ */

function applyOverride(req, override, pathname) {
    const fail = scopedFailure(override, pathname);
    if (fail) {
        req.reply(fail);
        return true;
    }
    return false;
}

/**
 * Anchors `path` at the start of the URL and allows any query string —
 * msw matched path-only (query invisible to handler matching); the
 * cy.intercept regex must express that same contract explicitly.
 */
function route(path) {
    return new RegExp(`^${path}(?:\\?.*)?$`);
}

/**
 * Installs the full fixture network island. Call inside each flow test
 * BEFORE mounting; matches-on-latest-wins is guaranteed because the
 * catch-all unmatched logger is registered FIRST (lowest priority).
 */
export function installFlowNetworkIsland() {
    /* ---- catch-all: msw onUnhandledRequest:'error' equivalent -------- */
    cy.intercept(new RegExp(`^${WP_HOST}`), (req) => {
        journal.unmatched.push({ method: String(req.method), url: req.url });
        req.reply({ statusCode: 500, body: { code: 'sma_cy_unhandled', message: 'no fixture handler matched' } });
    });

    /* ---- Phase 2 read contracts ------------------------------------ */
    cy.intercept('GET', route(`${REST_ROOT}/stats/dashboard`), (req) => {
        const pathname = recordRest(req);
        if (applyOverride(req, serverOverrides.failGet, pathname)) {
            return;
        }
        req.reply(dashboardFixture);
    });

    cy.intercept('GET', route(`${REST_ROOT}/representatives`), (req) => {
        const pathname = recordRest(req);
        if (applyOverride(req, serverOverrides.failGet, pathname)) {
            return;
        }
        const search = searchOf(req).search;
        const items = search
            ? representativesFixture.filter((row) => (row.display_name + row.user_login).includes(search))
            : representativesFixture;
        req.reply({ items, total: items.length });
    });

    cy.intercept('GET', route(`${REST_ROOT}/representatives/\\d+`), (req) => {
        const pathname = recordRest(req, { id: req.url.match(/representatives\/(\d+)/)[1] });
        if (applyOverride(req, serverOverrides.failGet, pathname)) {
            return;
        }
        const id = Number(req.url.match(/representatives\/(\d+)/)[1]);
        if (id === 101) {
            req.reply(representativeDetailFixture);
        } else {
            // Real contract: only existing representatives resolve; a foreign id
            // is a 404 WP_Error (never silently fabricated).
            req.reply({
                statusCode: 404,
                body: { code: 'sma_admin_rest_not_found', message: 'Representative not found.' },
            });
        }
    });

    cy.intercept('GET', route(`${REST_ROOT}/withdraws`), (req) => {
        const pathname = recordRest(req);
        if (applyOverride(req, serverOverrides.failGet, pathname)) {
            return;
        }
        const status = searchOf(req).status;
        const items = status
            ? withdrawsFixture.filter((row) => String(row.status) === String(status))
            : withdrawsFixture;
        req.reply({ items, total: items.length });
    });

    cy.intercept('POST', route(`${REST_ROOT}/withdraws/\\d+/status`), (req) => {
        const pathname = recordRest(req, { id: req.url.match(/withdraws\/(\d+)\/status/)[1] });
        if (applyOverride(req, serverOverrides.failPost, pathname)) {
            return;
        }
        // journal carries the parsed body for payload assertions
        journal.rest[journal.rest.length - 1].body = req.body;
        // Real contract: strict whitelist 1..4, otherwise 400, no write.
        const status = Number(req.body && req.body.status);
        if (![1, 2, 3, 4].includes(status)) {
            req.reply({
                statusCode: 400,
                body: { code: 'sma_admin_rest_invalid_status', message: 'Invalid withdraw status.' },
            });
        } else {
            req.reply({ success: true, id: Number(pathname.match(/withdraws\/(\d+)/)[1]), status });
        }
    });

    cy.intercept('GET', route(`${REST_ROOT}/ecosystem/settings`), (req) => {
        const pathname = recordRest(req);
        if (applyOverride(req, serverOverrides.failGet, pathname)) {
            return;
        }
        req.reply(ecosystemSettingsFixture);
    });

    cy.intercept('POST', route(`${REST_ROOT}/ecosystem/settings/payment-gateway`), (req) => {
        const pathname = pathnameOf(req.url);
        if (applyOverride(req, serverOverrides.failPost, pathname)) {
            return;
        }
        recordRest(req, undefined, req.body);
        const body = req.body || {};
        const known = (ecosystemSettingsFixture.payment_gateway.adapters || []).some((a) => a.id === body.adapter);
        if (!known) {
            req.reply({
                statusCode: 400,
                body: { code: 'sma_payment_gateway_invalid_adapter', message: 'Unknown payment adapter.' },
            });
            return;
        }
        const hasSecret = Boolean(body.clear_secret) ? false : Boolean(body.callback_secret) || ecosystemSettingsFixture.payment_gateway.callback_secret_configured;
        req.reply({
            saved: true,
            changed: body.adapter !== ecosystemSettingsFixture.payment_gateway.adapter,
            secret_changed: Boolean(body.callback_secret) || Boolean(body.clear_secret),
            secret_cleared: Boolean(body.clear_secret),
            ...ecosystemSettingsFixture.payment_gateway,
            adapter: body.adapter,
            callback_secret_configured: hasSecret,
        });
    });

    cy.intercept('POST', route(`${REST_ROOT}/ecosystem/settings/representative-defaults`), (req) => {
        const pathname = pathnameOf(req.url);
        if (applyOverride(req, serverOverrides.failPost, pathname)) {
            return;
        }
        recordRest(req, undefined, req.body);
        req.reply({ saved: true, scope: req.body && req.body.scope, layers: ecosystemSettingsFixture.defaults.layers });
    });

    cy.intercept('GET', route(`${REST_ROOT}/commissions/orders`), (req) => {
        const pathname = recordRest(req);
        if (applyOverride(req, serverOverrides.failGet, pathname)) {
            return;
        }
        req.reply({ items: commissionOrdersFixture, total: commissionOrdersFixture.length });
    });

    cy.intercept('GET', route(`${REST_ROOT}/commissions/settings`), (req) => {
        const pathname = recordRest(req);
        if (applyOverride(req, serverOverrides.failGet, pathname)) {
            return;
        }
        req.reply(commissionSettingsFixture);
    });

    cy.intercept('POST', route(`${REST_ROOT}/commissions/settings`), (req) => {
        const pathname = pathnameOf(req.url);
        if (applyOverride(req, serverOverrides.failPost, pathname)) {
            return;
        }
        const body = req.body;
        recordRest(req, undefined, body);
        const settings = body && body.settings;
        // Real contract: fixed|percent only, numbers >= 0, whole-payload write.
        const valid =
            settings &&
            typeof settings === 'object' &&
            Object.values(settings).every(
                (entry) =>
                    ['fixed', 'percent'].includes(entry.type) &&
                    Number.isFinite(Number(entry.amount)) &&
                    Number(entry.amount) >= 0 &&
                    Number.isFinite(Number(entry.min)) &&
                    Number(entry.min) >= 0
            );
        if (!valid) {
            req.reply({
                statusCode: 400,
                body: { code: 'sma_admin_rest_invalid_settings', message: 'Invalid commission settings payload.' },
            });
        } else {
            req.reply({ saved: true });
        }
    });

    cy.intercept('GET', route(`${REST_ROOT}/products`), (req) => {
        const pathname = recordRest(req);
        if (applyOverride(req, serverOverrides.failGet, pathname)) {
            return;
        }
        const search = searchOf(req).search;
        const items = search
            ? productsFixture.filter((row) => row.name.includes(search))
            : productsFixture;
        req.reply({ items, total: items.length });
    });

    /* ---- Product mutations: canonical POST JSON bodies (D-08) -------- */
    cy.intercept('POST', route(`${REST_SYNERGY}/updateproduct`), (req) => {
        const pathname = recordRest(req, undefined, req.body);
        if (applyOverride(req, serverOverrides.failGet, pathname)) {
            return;
        }
        req.reply({ status: 'success', message: 'updated' });
    });

    cy.intercept('POST', route(`${REST_SYNERGY}/updateproductbybot`), (req) => {
        const pathname = recordRest(req, undefined, req.body);
        if (applyOverride(req, serverOverrides.failGet, pathname)) {
            return;
        }
        req.reply({ status: 'success', message: 'bot updated' });
    });

    /* ---- Phase 1 hardened admin-ajax gates -------------------------- */
    cy.intercept('POST', route(`${ADMIN_AJAX_URL}`), (req) => {
        const params = ajaxParamsOf(req);
        journal.ajax.push({
            body: params,
            headers: headerEntries(req.headers),
        });
        if (serverOverrides.legacyResponse) {
            const custom = serverOverrides.legacyResponse;
            if (custom.body === 'html') {
                req.reply({
                    statusCode: 200,
                    headers: { 'Content-Type': 'text/html; charset=UTF-8' },
                    body: '<span class="badge">bootstrap html payload</span>',
                });
            } else {
                req.reply({ statusCode: 200, body: custom });
            }
            return;
        }
        req.reply({ status: 'success', message: 'انجام شد' });
    });
}

/** Same hygiene as the jest bindMswLifecycle afterEach hook. */
export function resetFlowIslandState() {
    serverOverrides.reset();
    journal.reset();
}
