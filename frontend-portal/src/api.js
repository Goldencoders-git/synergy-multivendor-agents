/**
 * Read transport for the Synergy portal (Phase 8.2) plus the Phase 9
 * participant notification mutations (read / read-all / interactive action /
 * own preferences).
 *
 * Every call targets the EXISTING `sma-commercial/v1` portal routes
 * (`/portal/*`) with cookie auth + the wp_rest nonce. Financial data remains
 * GET-only and the portal never computes a financial value.
 *
 * The client performs NO authorization of its own: the server is the only
 * authority. Errors are surfaced with a stable shape so screens can show
 * the right guidance (session / denied / permission / server / network).
 */

export const ERROR_SHAPE = {
    NETWORK: 'network',
    SESSION: 'session',
    PERMISSION: 'permission',
    DENIED: 'denied',
    SERVER: 'server',
};

/**
 * Normalizes any failure into an Error carrying `errorShape`.
 *
 * @param {number} status HTTP status (0 for transport failures).
 * @param {Object} [body] Decoded error body when available.
 * @returns {Error}
 */
export function normalizePortalError(status, body) {
    let shape = ERROR_SHAPE.SERVER;

    if (status === 401) {
        shape = ERROR_SHAPE.SESSION;
    } else if (status === 403) {
        shape = body && body.code === 'sma_portal_forbidden'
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
 * Creates the API facade for a runtime config.
 *
 * @param {Object} config Runtime configuration (see config.js).
 * @returns {{getContext: Function, getAgreements: Function,
 *            getSupervision: Function, getOrders: Function,
 *            getFinancials: Function}}
 */
export function createPortalApi(config) {
    const base = (config && config.restRoot ? config.restRoot : '').replace(/\/$/, '');

    /**
     * @param {string} path Route path starting with '/'.
     * @param {{method?: string, body?: Object}} [options]
     * @returns {Promise<Object>} Decoded JSON body.
     */
    async function request(path, options = {}) {
        const method = options.method || 'GET';
        const headers = {
            Accept: 'application/json',
            'X-WP-Nonce': (config && config.wpRestNonce) || '',
        };
        const init = {
            method,
            credentials: 'same-origin',
            headers,
        };
        if (options.body !== undefined) {
            headers['Content-Type'] = 'application/json';
            init.body = JSON.stringify(options.body);
        }

        let response;
        try {
            response = await fetch(base + path, init);
        } catch (transportError) {
            void transportError;
            throw normalizePortalError(0, null);
        }

        let body = null;
        try {
            body = await response.json();
        } catch (parseError) {
            void parseError;
            body = null;
        }

        if (!response.ok) {
            throw normalizePortalError(response.status, body);
        }

        return body || {};
    }

    /** @returns {Promise<Object>} Identity, Principal, sections and counts. */
    async function getContext() {
        return request('/portal/context');
    }

    /** @returns {Promise<Array>} The caller's own agreements. */
    async function getAgreements() {
        const body = await request('/portal/agreements');
        return Array.isArray(body.items) ? body.items : [];
    }

	/**
	 * Own withdrawal requests + readiness for the authenticated
	 * Representative. Withdrawals live only in the portal.
	 *
	 * @returns {Promise<Object>} Items, enabled flag, withdrawable amount.
	 */
	async function getWithdrawals() {
		return request('/portal/withdrawals');
	}

	/**
	 * Submit a new withdrawal request. The server sets the owner and
	 * status; only amount and an optional description are sent.
	 *
	 * @param {{amount: string|number, description?: string}} payload
	 * @returns {Promise<Object>} Created record summary.
	 */
	async function submitWithdrawal(payload) {
		return request('/portal/withdrawals', {
			method: 'POST',
			body: {
				amount: payload && payload.amount !== undefined ? payload.amount : '',
				description: payload && payload.description !== undefined ? payload.description : '',
			},
		});
	}

	/** @returns {Promise<Object>} Supervision summary. */
	async function getSupervision() {
        return request('/portal/supervision');
    }

	/**
	 * Marketer self-service Online/Offline status (PO decision 2026-12-18).
	 * Only the mode is sent; the server derives the Marketer from the session.
	 *
	 * @param {'online'|'offline'} mode
	 * @returns {Promise<Object>} Effective mode and contact access.
	 */
	async function setMarketerAccessMode(mode) {
		return request('/portal/marketer/access-mode', {
			method: 'POST',
			body: { mode: mode === 'offline' ? 'offline' : 'online' },
		});
	}

    /**
     * Authorized download URL for one own verification document. The
     * server checks the authenticated owner; no target id is sent.
     *
     * @param {'personal'|'address'} kind
     * @param {number} index
     * @returns {string}
     */
    function verificationFileUrl(kind, index) {
        const nonce = (config && config.wpRestNonce) || '';
        return base + '/portal/verification/file?kind=' + encodeURIComponent(kind === 'address' ? 'address' : 'personal')
            + '&index=' + Number(index)
            + (nonce ? '&_wpnonce=' + encodeURIComponent(nonce) : '');
    }

    /**
     * Own Representative verification documents (status, fields, files).
     * The server resolves the caller from the session.
     *
     * @returns {Promise<Object>} Per-kind status projection.
     */
    async function getVerification() {
        return request('/portal/verification');
    }

    /**
     * Submit own personal or address verification documents (multipart).
     * Only the document kind, its fields and one file are sent; the server
     * sets the owner and the submitted status.
     *
     * @param {'personal'|'address'} kind
     * @param {Object} fields
     * @param {File} file
     * @returns {Promise<Object>} Updated per-kind status projection.
     */
    async function submitVerification(kind, fields, file) {
        const form = new FormData();
        form.append('kind', kind === 'address' ? 'address' : 'personal');
        Object.keys(fields || {}).forEach((key) => {
            form.append(key, fields[key] === undefined || fields[key] === null ? '' : String(fields[key]));
        });
        if (file) {
            form.append('file', file);
        }

        let response;
        try {
            response = await fetch(base + '/portal/verification', {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'X-WP-Nonce': (config && config.wpRestNonce) || '',
                },
                body: form,
            });
        } catch (transportError) {
            void transportError;
            throw normalizePortalError(0, null);
        }

        let body = null;
        try {
            body = await response.json();
        } catch (parseError) {
            void parseError;
            body = null;
        }
        if (!response.ok) {
            throw normalizePortalError(response.status, body);
        }

        return body || {};
    }

    /** @returns {Promise<Array>} The Marketer's own attributed orders. */
    async function getOrders() {
        const body = await request('/portal/orders');
        return Array.isArray(body.items) ? body.items : [];
    }

    /**
     * Read-only own financial projection (Phase 8.3). Amounts are
     * rendered exactly as the server sends them; the client never sums,
     * rounds or derives a financial value.
     *
     * @returns {Promise<Object>} Server projection (status + allow-lists).
     */
    async function getFinancials() {
        return request('/portal/financials');
    }

    /**
     * Read the authorized durable participant inbox (Phase 9). Filters are
     * server-whitelisted; the server scopes everything to the authenticated
     * participant and their resolved Principal.
     *
     * @param {{page?: number, per_page?: number, unread_only?: boolean,
     *          category_key?: string, search?: string}} [params]
     * @returns {Promise<Object>} Typed server projection.
     */
    async function getNotifications(params = {}) {
        const query = [];
        Object.keys(params || {}).forEach((key) => {
            const value = params[key];
            if (value === undefined || value === null || value === '') {
                return;
            }
            query.push(encodeURIComponent(key) + '=' + encodeURIComponent(String(value)));
        });
        const suffix = query.length ? '?' + query.join('&') : '';

        return request('/portal/notifications' + suffix);
    }

    /**
     * @param {number} id Notification id.
     * @returns {Promise<Object>}
     */
    async function markNotificationRead(id) {
        return request('/portal/notifications/' + Number(id) + '/read', { method: 'POST' });
    }

    /** @returns {Promise<Object>} Number marked. */
    async function markAllNotificationsRead() {
        return request('/portal/notifications/read-all', { method: 'POST' });
    }

    /**
     * @param {number} id Notification id.
     * @param {string} action Action key from the server projection.
     * @param {string} [idempotencyKey]
     * @returns {Promise<Object>} Action outcome.
     */
    async function executeNotificationAction(id, action, idempotencyKey) {
        const suffix = idempotencyKey ? '?idempotency_key=' + encodeURIComponent(idempotencyKey) : '';

        return request(
            '/portal/notifications/' + Number(id) + '/actions/' + encodeURIComponent(action) + suffix,
            { method: 'POST' }
        );
    }

    /** @returns {Promise<Object>} Own preference layer + channels. */
    async function getNotificationPreferences() {
        return request('/portal/notifications/preferences');
    }

    /**
     * Writes only the caller's own preference layer; the server enforces
     * mandatory policy and re-resolves identity + Principal.
     *
     * @param {Object} preference
     * @returns {Promise<Object>}
     */
    async function updateNotificationPreferences(preference) {
        return request('/portal/notifications/preferences', {
            method: 'POST',
            body: { preference },
        });
    }

    /**
     * Role- and level-aware in-product guide. The server selects the guide
     * from the resolved identity; only the validated locale is sent.
     *
     * @param {string} [language] `fa` or `en`.
     * @returns {Promise<Object>} Localized guide payload.
     */
    async function getHelp(language) {
        const lang = language === 'en' ? 'en' : 'fa';

        return request('/portal/help?lang=' + lang);
    }

    /**
     * Principal / Business Manager panel (server-scoped by the binding).
     * No Principal key is ever sent: the server resolves it.
     *
     * @returns {Promise<Object>} Principal and overview counts.
     */
    async function getPrincipalOverview() {
        return request('/portal/principal/overview');
    }

    /** @returns {Promise<Array>} Authorized subordinates. */
    async function getPrincipalSubordinates() {
        const body = await request('/portal/principal/subordinates');
        return Array.isArray(body.items) ? body.items : [];
    }

    /** @returns {Promise<Array>} Agreements in Principal scope. */
    async function getPrincipalAgreements() {
        const body = await request('/portal/principal/agreements');
        return Array.isArray(body.items) ? body.items : [];
    }

    /** @returns {Promise<Array>} Customers in Principal scope. */
    async function getPrincipalCustomers() {
        const body = await request('/portal/principal/customers');
        return Array.isArray(body.items) ? body.items : [];
    }

    /** @returns {Promise<Object>} Commission rows and totals in Principal scope. */
    async function getPrincipalCommissions() {
        return request('/portal/principal/commissions');
    }

    /** @returns {Promise<Array>} Own escalation requests. */
    async function getPrincipalEscalations() {
        const body = await request('/portal/principal/escalations');
        return Array.isArray(body.items) ? body.items : [];
    }

    /**
     * @param {string} subject Subject.
     * @param {string} message Message.
     * @returns {Promise<Object>} Created escalation id.
     */
    async function submitPrincipalEscalation(subject, message) {
        return request('/portal/principal/escalations', {
            method: 'POST',
            body: { subject, message },
        });
    }

    return {
        getContext,
        getVerification,
        submitVerification,
        verificationFileUrl,
        getHelp,
        getPrincipalOverview,
        getPrincipalSubordinates,
        getPrincipalAgreements,
        getPrincipalCustomers,
        getPrincipalCommissions,
        getPrincipalEscalations,
        submitPrincipalEscalation,
		getAgreements,
		getWithdrawals,
		submitWithdrawal,
		getSupervision,
		setMarketerAccessMode,
        getOrders,
        getFinancials,
        getNotifications,
        markNotificationRead,
        markAllNotificationsRead,
        executeNotificationAction,
        getNotificationPreferences,
        updateNotificationPreferences,
    };
}
