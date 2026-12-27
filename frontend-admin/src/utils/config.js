/**
 * Runtime configuration (injected by WordPress through wp_localize_script
 * as `window.smaAdminApp`; see src\AdminApp\AdminAppAssets.php).
 *
 * Nothing secret is embedded in the bundle: the REST routing base, the
 * wp_rest nonce and the admin-ajax URL all arrive at runtime from the
 * WordPress localization layer.
 */

/**
 * The WordPress administration language is the ONLY language source.
 * There is no in-app override and no localStorage entry: changing the
 * language means changing the WordPress user/site language.
 */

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
        // 'rtl' | 'ltr' — derived server-side from the same locale.
        i18nDirection: injected.i18nDirection || '',
        locale: injected.locale || '',
        adminPageUrl: injected.adminPageUrl || '',
        legacyLinks: injected.legacyLinks || {},
        repAdminNonce: injected.repAdminNonce || '',
        becomeRepNonce: injected.becomeRepNonce || '',
        assetBaseUrl: injected.assetBaseUrl || '',
        version: injected.version || '0',
    };
}

/**
 * Localized language persistence (best effort).
 *
 * NOT used by the application: the administration language comes from
 * WordPress only. Kept as an exported helper because existing component
 * tests still exercise it; removing it is a separate, owner-approved
 * cleanup of those tests.
 *
 * @param {String} language
 * @returns {void}
 */
export function persistLanguage(language) {
    try {
        if (typeof window !== 'undefined' && window.localStorage) {
            window.localStorage.setItem('smaAdminLanguage', language);
        }
    } catch (ignored) {
        /* storage unavailable — non-critical */
    }
}
