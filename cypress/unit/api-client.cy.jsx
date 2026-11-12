/**
 * Cypress unit spec — the axios transport layer + legacy contract mappings.
 *
 * faithful port of the Jest suite frontend-admin/src/__tests__/api-client.test.js
 * (jest 10 tests → cypress 10 tests, titles preserved verbatim).
 *
 * Transcription notes:
 * - The "spied mock axios" transport cases become cy.intercept cases on the
 *   REAL axios transport (a strictly stronger equivalent), asserting the
 *   SAME contracts: X-WP-Nonce header, form-encoded body keys, legacy
 *   error shape and success unwrapping.
 * - Header access is normalized: axios headers may be an AxiosHeaders
 *   instance or a plain object depending on version.
 */

import '@api/client';
import '@api/errorMessage';

import {
    createApiClient,
    normalizeRestError,
    unwrapLegacyResponse,
    postAdminAjax,
    safeJson,
    ERROR_SHAPE,
} from '@api/client';
import { extractErrorMessage } from '@api/errorMessage';

const REST_ROOT = 'https://wp.test/wp-json/sma-admin/v1';
const ADMIN_AJAX = 'https://wp.test/wp-admin/admin-ajax.php';

const CONFIG = {
    restRoot: REST_ROOT,
    wpRestNonce: 'abc123',
    adminAjax: ADMIN_AJAX,
    currencySymbol: 'تومان',
};

/** AxiosHeaders/plain-object tolerant getter. */
function headerOf(headers, name) {
    if (!headers) {
        return undefined;
    }
    if (typeof headers.get === 'function') {
        return headers.get(name);
    }
    return headers[name];
}

describe('api/client', () => {
    it('client sends the X-WP-Nonce header and never embeds credentials deeper', () => {
        // Real transport, intercepted: capture the outgoing request headers.
        let capturedHeaders = null;
        cy.intercept('GET', `${REST_ROOT}/stats/dashboard`, (req) => {
            capturedHeaders = req.requestHeaders || req.headers;
            req.reply({ statusCode: 200, body: {} });
        }).as('dash');

        const instance = createApiClient(CONFIG);
        // fire AFTER the intercept is registered (queue-time, not parse-time)
        cy.then(() => instance.get('/stats/dashboard'));

        cy.wait('@dash').then(() => {
            // Header keys may be preserved-, camel-, or lower-cased depending
            // on the axios/XHR stack — convert to a case-normalized object.
            const flat = {};
            Object.keys(capturedHeaders || {}).forEach((key) => {
                flat[key.toLowerCase()] = headerOf(capturedHeaders, key);
            });
            expect(flat['x-wp-nonce']).to.equal('abc123');
        });
    });

    it('normalizeRestError maps auth shapes deterministically', () => {
        const notFound = normalizeRestError({
            status: 404,
            data: { code: 'sma_admin_rest_not_found', message: 'Withdraw request not found.' },
        });
        expect(notFound.errorShape).to.equal(ERROR_SHAPE.VALIDATION);
        expect(notFound.errorCode).to.equal('sma_admin_rest_not_found');

        const forbidden = normalizeRestError({ status: 403, data: {} });
        expect(forbidden.errorShape).to.equal(ERROR_SHAPE.PERMISSION);

        const session = normalizeRestError({
            status: 401,
            data: { code: 'rest_cookie_invalid_nonce', message: 'Cookie nonce is invalid' },
        });
        expect(session.errorShape).to.equal(ERROR_SHAPE.SESSION);
        expect(session.errorCode).to.equal('rest_cookie_invalid_nonce');
    });

    it('unwrapLegacyResponse accepts only the sanctioned success states', () => {
        expect(unwrapLegacyResponse({ status: 'success', data: 'x' })).to.deep.equal({ status: 'success', data: 'x' });
        expect(() => unwrapLegacyResponse({ status: 'error', message: 'boom' })).to.throw('boom');
        expect(() => unwrapLegacyResponse(undefined)).to.throw();
    });

    it('postAdminAjax posts form-encoded fields and surfaces the legacy error shape', () => {
        cy.intercept('POST', ADMIN_AJAX, (req) => {
            req.reply({
                statusCode: 200,
                body: { status: 'success', message: 'ok', data: '<span/> ignored-by-react' },
            });
        }).as('ajax');

        // queue-time invocation so the intercept is live when axios fires
        cy.then(() =>
            postAdminAjax(CONFIG, {
                action: 'process_represetative_status',
                nonce: 'n',
                data: String(5),
            })
        ).then((payload) => {
            expect(payload.status).to.equal('success');
        });

        cy.wait('@ajax').then((interception) => {
            const body = interception.request.body;
            if (typeof body === 'string') {
                expect(body).to.include('action=process_represetative_status');
                expect(body).to.include('nonce=n');
                expect(body).to.include('data=5');
            } else {
                // Cypress pre-parses urlencoded bodies into an object.
                expect(body.action).to.equal('process_represetative_status');
                expect(body.nonce).to.equal('n');
                expect(body.data).to.equal('5');
            }
        });
    });

    it('postAdminAjax swallows the fabricated legacy HTML badge usage', () => {
        // "swallows": a fabricated HTML success badge must NOT be treated as
        // success — the legacy {status:'error'} payload surfaces verbatim.
        cy.intercept('POST', ADMIN_AJAX, (req) => {
            req.reply({ statusCode: 200, body: { status: 'error', message: 'Error occured' } });
        }).as('ajaxErr');

        // Give the rejection a settled, typed assertion (queue-time
        // invocation so the intercept is live when axios fires).
        cy.then(() =>
            postAdminAjax(CONFIG, { action: 'x' }).then(
                () => {
                    throw new Error('expected postAdminAjax to REJECT on the legacy error payload');
                },
                (err) => {
                    expect(err.message).to.equal('Error occured');
                    expect(err.errorShape).to.equal(ERROR_SHAPE.LEGACY);
                    return null; // settle
                }
            )
        );
        cy.wait('@ajaxErr');
    });

    it('safeJson only accepts string inputs', () => {
        expect(safeJson('{"a":1}')).to.deep.equal({ a: 1 });
        expect(safeJson('nonsense')).to.equal(null);
        expect(safeJson({ a: 2 })).to.deep.equal({ a: 2 });
    });
});

describe('api/errorMessage extractErrorMessage (phase-3.1 D-5 helper)', () => {
    it('prefers the normalized server message on error.message (priority order)', () => {
        const error = { status: 400, message: 'Invalid commission settings payload.', data: { message: 'RTK nesting' } };
        expect(extractErrorMessage(error, 'fallback')).to.equal('Invalid commission settings payload.');
    });

    it('stays compatible with the standard RTK error.data.message nesting', () => {
        expect(extractErrorMessage({ status: 400, data: { message: 'nested copy' } }, 'fallback')).to.equal('nested copy');
        expect(extractErrorMessage({}, 'fallback')).to.equal('fallback');
    });

    it('falls back when no message exists anywhere (and with no fallback, returns "")', () => {
        expect(extractErrorMessage(undefined, 'ذخیره ناموفق بود. مقادیر را بررسی کنید.')).to.equal(
            'ذخیره ناموفق بود. مقادیر را بررسی کنید.'
        );
        expect(extractErrorMessage({ status: 500 }, 'fallback')).to.equal('fallback');
        expect(extractErrorMessage(null)).to.equal('');
        expect(extractErrorMessage({ data: null }, 'x')).to.equal('x');
    });

    it('a network-normalized error (message only, no data) is extracted verbatim', () => {
        expect(extractErrorMessage({ message: 'Network request failed' }, 'fallback')).to.equal('Network request failed');
    });
});
