/**
 * API transport layer.
 *
 * Two WordPress channels, one error shape:
 *   1. REST (RTK Query)  → the sma-admin/v1 JSON namespace; cookie auth +
 *      X-WP-Nonce (minted server-side at enqueue time).
 *   2. Admin-ajax (mutations owned by Phase 1 hardened handlers) —
 *      process_represetative_status / change_representative_verify_status /
 *      process_represetative_request_status, plus the
 *      synergy/v1/updateproduct family via REST.
 *
 * The client never stores credentials, never performs authorization and
 * never recomputes financial values.
 */

import axios from 'axios';

export const ERROR_SHAPE = {
    NETWORK: 'network',
    SESSION: 'session',       // 401 / invalid nonce → re-login guidance
    PERMISSION: 'permission', // 403
    VALIDATION: 'validation', // 400/404 (message shown)
    SERVER: 'server',
    LEGACY: 'legacy',         // admin-ajax {status:'error'} payloads
};

/**
 * Creates a fresh axios instance for the runtime configuration.
 *
 * @param {Object}   config Runtime config (see utils/config.js).
 * @param {Function} [onSessionExpired] Optional hook (session expiry toasts).
 * @returns {import('axios').AxiosInstance}
 */
export function createApiClient(config, onSessionExpired) {
    const headers = {
        'Content-Type': 'application/json',
        'X-WP-Nonce': config.wpRestNonce || '',
    };

    // Phase 8.2: ride the selected Principal context on every REST call.
    // The server revalidates it per protected operation; omitting it is
    // always safe (the request simply carries no context).
    if (config && typeof config.selectedPrincipal === 'string' && config.selectedPrincipal) {
        headers['X-SMA-Principal'] = config.selectedPrincipal;
    }

    const instance = axios.create({
        baseURL: (config.restRoot || '').replace(/\/$/, ''),
        headers,
        timeout: 60000,
        validateStatus: false, // deliver non-2xx to the interceptor for mapping
    });

    instance.interceptors.response.use(
        (response) => {
            if (response.status === 200 || response.status === 201) {
                return response;
            }
            if (response.status === 401) {
                if (typeof onSessionExpired === 'function') {
                    onSessionExpired();
                }
                throw normalizeRestError(response);
            }
            throw normalizeRestError(response);
        },
        (networkError) => {
            const mapped = new Error('Network request failed');
            mapped.errorShape = ERROR_SHAPE.NETWORK;
            mapped.cause = networkError;
            throw mapped;
        }
    );

    return instance;
}

/**
 * Normalizes a WP-Core / WP_Error style REST failure into a predictable
 * error object: {code:'rest_cookie_invalid_nonce'|…, message, status}.
 *
 * @param {Object} response axios response.
 * @returns {Error}
 */
export function normalizeRestError(response) {
    const status = response && response.status ? response.status : 500;
    let code = 'http_' + status;
    let message = 'Request failed';
    let serverMessage = '';

    if (response && response.data) {
        const body = typeof response.data === 'string' ? safeJson(response.data) : response.data;
        if (body && typeof body === 'object') {
            code = body.code || code;
            serverMessage = body.message || '';
        }
    }

    const mapped = new Error(serverMessage || message);
    mapped.errorShape =
        status === 401 ? ERROR_SHAPE.SESSION :
        status === 403 ? ERROR_SHAPE.PERMISSION :
        status === 400 || status === 404 ? ERROR_SHAPE.VALIDATION :
        ERROR_SHAPE.SERVER;
    mapped.httpStatus = status;
    mapped.errorCode = code;
    return mapped;
}

/**
 * Normalizes the legacy admin-ajax JSON contract ({status:'error'}). The
 * success path returns the raw payload; any failure state becomes an
 * explicit error (a success is never implied).
 *
 * @param {Object} payload decoded JSON or undefined.
 * @returns {Object} payload when status indicates success.
 */
export function unwrapLegacyResponse(payload) {
    if (payload && (payload.status === 'success' || payload.status === 'verify')) {
        return payload;
    }
    const mapped = new Error((payload && payload.message) || 'Operation failed');
    mapped.errorShape = ERROR_SHAPE.LEGACY;
    mapped.legacyPayload = payload;
    throw mapped;
}

/** POSTs to admin-ajax.php with form fields (legacy contract; keys are
 *  pre-flattened by the caller, values are always stringified). */
export function postAdminAjax(config, data) {
    const form = new URLSearchParams();
    Object.keys(data).forEach((key) => {
        form.append(key, String(data[key]));
    });
    const legacyClient = axios.create({
        baseURL: (config.adminAjax || '').replace(/\/$/, ''),
        timeout: 60000,
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        transformResponse: [(value) => safeJson(value)],
        validateStatus: false,
    });
    return legacyClient
        .post('', form.toString())
        .then((response) => unwrapLegacyResponse(response.data))
        .catch((error) => {
            if (error && (error.errorShape === ERROR_SHAPE.LEGACY)) {
                throw error;
            }
            const mapped = new Error('AJAX request failed');
            mapped.errorShape = ERROR_SHAPE.NETWORK;
            throw mapped;
        });
}

/** Minimal safe JSON decode for legacy string bodies. */
export function safeJson(raw) {
    if (typeof raw !== 'string') {
        return raw;
    }
    try {
        return JSON.parse(raw);
    } catch (parse_error) {
        return null;
    }
}
