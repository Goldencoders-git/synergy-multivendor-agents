/**
 * Module-level runtime configuration holder.
 *
 * WordPress injects the real values at enqueue time via wp_localize_script
 * (window.smaAdminApp — see src\AdminApp\AdminAppAssets.php). RTK Query's
 * base query reads the config here at request time, so tests and boot code
 * can set/replace the values without touching module state elsewhere.
 */

import { getRuntimeConfig } from '@utils/config';

let runtime = {
    restRoot: '',
    wpRestNonce: '',
    adminAjax: '',
    currencySymbol: '',
    i18nLanguage: '',
    adminPageUrl: '',
    legacyLinks: {},
    repAdminNonce: '',
    // Phase 8.2: the Principal context the operator selected. It is an
    // OPTIMISTIC hint only — every protected request is re-authorized on
    // the server against the durable association table (P-05/P-07), so a
    // stale or forged value can never grant access. Empty = no context.
    selectedPrincipal: '',
};

/** Official Principal wire keys (P-01); anything else is discarded. */
const PRINCIPAL_KEY_PATTERN = /^(?:single_vendor:site:\d+|provider:[a-z0-9_.-]+:\d+)$/;

/**
 * @param {*} key
 * @returns {String} a valid Principal key, or ''.
 */
function sanitizePrincipalKey(key) {
    return typeof key === 'string' && PRINCIPAL_KEY_PATTERN.test(key) ? key : '';
}

export const appConfig = {
    set(config) {
        runtime = { ...getRuntimeConfig(config) };
        runtime.selectedPrincipal = '';
        return runtime;
    },
    get() {
        return runtime;
    },
    /** Store the selected context (validated by the provider before use). */
    setPrincipal(key) {
        runtime = { ...runtime, selectedPrincipal: sanitizePrincipalKey(key) };
        return runtime.selectedPrincipal;
    },
    /** @returns {String} the currently selected Principal key, or ''. */
    selectedPrincipal() {
        return runtime.selectedPrincipal || '';
    },
};

/** Boot-time hydrate from the WordPress localization layer (idempotent). */
export function hydrateRuntimeConfig() {
    return appConfig.set(null);
}
