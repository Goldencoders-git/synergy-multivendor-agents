/**
 * Cypress E2E — withdraw status write (Playwright scenario 12 #2 port).
 *
 * Status: STRUCTURE IMPLEMENTED, NOT EXECUTED. Requires the dedicated
 * test WordPress instance (SMA_E2E_BASE_URL + admin credentials env).
 * Title preserved verbatim from e2e/tests/12-withdraw-status-write.spec.js.
 *
 * The scenario-12 #1 probe (POST {status:2} → success echo) is already
 * mirrored by 02-manager-flows.spec.cy.js (dialog-driven write, 1..4
 * whitelist); this port adds the FAIL-CLOSED branch: status 99 must be
 * rejected with the documented REST error shape — never a silent
 * 200-noop.
 */

import { itE2e } from '../support/e2e-gate';

describe('withdraw status write — fail-closed (Cypress E2E port of scenario 12 #2)', () => {
    itE2e('an out-of-whitelist status is rejected by the endpoint (fail-closed write)', () => {
        cy.session('admin', () => cy.wpAdminLogin());
        // the runtime/nonce contract is injected by the WP host
        cy.visitAdminApp('#/dashboard');

        // injected fetch-driven POST (dialog-independent) — status 99 is
        // outside the 1..4 whitelist, the endpoint must fail closed
        cy.window().then((win) => {
            const settings = win.smaAdminSettings || {};
            const restRoot = String(settings.restRoot || '/wp-json/sma-admin/v1').replace(/\/$/, '');
            const nonce = String(settings.wpRestNonce || '');

            return win
                .fetch(restRoot + '/withdraws/55/status', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-WP-Nonce': nonce,
                    },
                    body: JSON.stringify({ status: 99 }),
                })
                .then(async (res) => {
                    let body = null;
                    try {
                        body = await res.json();
                    } catch (error) {
                        body = null;
                    }
                    return { status: res.status, body };
                })
                .then(({ status, body }) => {
                    // whitelist gate: not 200, and the REST error shape with
                    // a code the app can consume
                    expect(status, 'status 99 is rejected').to.eq(400);
                    expect(body && body.code, 'documented REST error shape carries a code').to.be.truthy;
                });
        });
    });
});
