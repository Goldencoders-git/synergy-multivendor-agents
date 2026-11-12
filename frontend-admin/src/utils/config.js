/**
 * Runtime configuration (injected by WordPress through wp_localize_script
 * as `window.smaAdminApp`; see src\AdminApp\AdminAppAssets.php).
 *
 * Nothing secret is embedded in the bundle: the REST routing base, the
 * wp_rest nonce and the admin-ajax URL all arrive at runtime from the
 * WordPress localization layer.
 */

const STORAGE_KEY = 'smaAdminLanguage';

/**
 * Reads the effective runtime configuration.
 *
 * @param {Object} [override] Explicit config used by tests / embedders.
 * @returns {Object} Normalized app configuration object.
 */
export function getRuntimeConfig(override) {
    const injected = override || (typeof window !== 'undefined' ? window.smaAdminApp : null) || {};
    return {
        restRoot: injected.restRoot || '',
        wpRestNonce: injected.wpRestNonce || '',
        adminAjax: injected.adminAjax || '',
        currencySymbol: injected.currencySymbol || '',
        i18nLanguage: injected.i18nLanguage || '',
        adminPageUrl: injected.adminPageUrl || '',
        legacyLinks: injected.legacyLinks || {},
        repAdminNonce: injected.repAdminNonce || '',
        becomeRepNonce: injected.becomeRepNonce || '',
        assetBaseUrl: injected.assetBaseUrl || '',
        version: injected.version || '0',
    };
}

/** Localized language persistence (best effort). */
export function persistLanguage(language) {
    try {
        if (typeof window !== 'undefined' && window.localStorage) {
            window.localStorage.setItem(STORAGE_KEY, language);
        }
    } catch (ignored) {
        /* storage unavailable — non-critical */
    }
}
