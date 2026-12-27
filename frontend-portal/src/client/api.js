/**
 * Read-only transport for the Synergy client portal (Phase 8.4).
 *
 * ONE call: GET /portal/client-orders in the EXISTING `sma-commercial/v1`
 * namespace, with cookie auth + the wp_rest nonce. The client performs NO
 * authorization of its own: the server scopes the response to the
 * authenticated buyer and re-verifies ownership of every order.
 *
 * Errors keep the accepted 8.2 shape so the shared state blocks render the
 * right guidance. Both portal denial codes are terminal "denied" states.
 */

import { ERROR_SHAPE } from '../api';

const DENIED_CODES = ['sma_client_portal_forbidden', 'sma_portal_forbidden'];

/**
 * Normalizes any failure into an Error carrying `errorShape`.
 *
 * @param {number} status HTTP status (0 for transport failures).
 * @param {Object} [body] Decoded error body when available.
 * @returns {Error}
 */
export function normalizeClientError(status, body) {
    let shape = ERROR_SHAPE.SERVER;

    if (status === 401) {
        shape = ERROR_SHAPE.SESSION;
    } else if (status === 403) {
        shape = body && DENIED_CODES.indexOf(body.code) !== -1
            ? ERROR_SHAPE.DENIED
            : ERROR_SHAPE.PERMISSION;
    } else if (status === 0) {
        shape = ERROR_SHAPE.NETWORK;
    }

    const mapped = new Error((body && body.message) || 'Request failed');
    mapped.errorShape = shape;
    mapped.httpStatus = status;
    mapped.errorCode = (body && body.code) || ('http_' + status);
    mapped.reason = (body && body.data && body.data.reason) || '';

    return mapped;
}

/**
 * Creates the API facade for a client runtime config.
 *
 * @param {Object} config Runtime configuration (see client/config.js).
 * @returns {{getOwnOrders: Function, getHelp: Function}}
 */
export function createClientApi(config) {
    const base = (config && config.restRoot ? config.restRoot : '').replace(/\/$/, '');

    /**
     * @param {string} path Route path starting with '/'.
     * @returns {Promise<Object>} Decoded JSON body.
     */
    async function request(path) {
        let response;
        try {
            response = await fetch(base + path, {
                method: 'GET',
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'X-WP-Nonce': (config && config.wpRestNonce) || '',
                },
            });
        } catch (transportError) {
            void transportError;
            throw normalizeClientError(0, null);
        }

        let body = null;
        try {
            body = await response.json();
        } catch (parseError) {
            void parseError;
            body = null;
        }

        if (!response.ok) {
            throw normalizeClientError(response.status, body);
        }

        return body || {};
    }

    /**
     * The authenticated customer's OWN orders (server-scoped).
     *
     * @returns {Promise<Array>} Allow-listed order rows.
     */
    async function getOwnOrders() {
        const body = await request('/portal/client-orders');
        return Array.isArray(body.items) ? body.items : [];
    }

    /**
     * The customer guide (server-scoped to the resolved client identity).
     *
     * @param {string} [language] `fa` or `en`.
     * @returns {Promise<Object>} Localized guide payload.
     */
    async function getHelp(language) {
        const lang = language === 'en' ? 'en' : 'fa';

        return request('/portal/client-help?lang=' + lang);
    }

    return { getOwnOrders, getHelp };
}
