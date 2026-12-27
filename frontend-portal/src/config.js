/**
 * Runtime configuration for the Synergy portal (Phase 8.2).
 *
 * Injected by WordPress through wp_localize_script as `window.smaPortalApp`
 * (see src\Portal\AgentPortalAssets.php). Nothing secret is embedded in
 * the bundle: the REST base, the wp_rest nonce, the currency symbol and
 * the My Account URL all arrive at runtime.
 *
 * The REST base is the EXISTING `sma-commercial/v1` namespace — Phase 8.2
 * adds no REST namespace.
 */

const CONFIG_VAR = 'smaPortalApp';

/**
 * Reads the effective runtime configuration.
 *
 * @param {Object} [override] Explicit config (tests / embedders).
 * @returns {{restRoot: string, wpRestNonce: string, currencySymbol: string,
 *            myAccountUrl: string, assetBaseUrl: string, i18nLanguage: string,
 *            endpoint: string}}
 */
export function getPortalConfig(override) {
    const injected = override
        || (typeof window !== 'undefined' ? window[CONFIG_VAR] : null)
        || {};

    return {
        restRoot: injected.restRoot || '',
        wpRestNonce: injected.wpRestNonce || '',
        currencySymbol: injected.currencySymbol || '',
        myAccountUrl: injected.myAccountUrl || '',
        assetBaseUrl: injected.assetBaseUrl || '',
        i18nLanguage: injected.i18nLanguage || '',
        endpoint: injected.endpoint || 'synergy-portal',
    };
}

export { CONFIG_VAR };
