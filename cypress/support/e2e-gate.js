/**
 * E2E environment gate.
 *
 * SMA_E2E_BASE_URL absent → every E2E test self-skips (explicit reason,
 * reported as skipped — never counted as a pass), mirroring the
 * documented Playwright contract (gate F-2) so no silent false green is
 * possible in either runner.
 */

export const SKIP_REASON =
    'E2E NOT EXECUTED: SMA_E2E_BASE_URL is not set. The Cypress browser suite targets a dedicated ' +
    'test WordPress instance (SMA_E2E_BASE_URL [+ SMA_E2E_ADMIN_PATH, SMA_E2E_ADMIN_SLUG, ' +
    'SMA_E2E_USER, SMA_E2E_PASSWORD]) and never a production URL.';

export const IS_CONFIGURED = Boolean(Cypress.config('baseUrl'));

/**
 * Gated test declaration.
 *
 * @param {String} name
 * @param {Function} body
 */
export function itE2e(name, body) {
    if (IS_CONFIGURED) {
        it(name, body);
    } else {
        it.skip(name, SKIP_REASON);
    }
}
