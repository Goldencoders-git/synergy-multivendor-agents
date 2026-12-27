/**
 * Runtime configuration for the Synergy client portal (Phase 8.4).
 *
 * Injected by WordPress through wp_localize_script as `window.smaClientApp`
 * (see src\Portal\ClientPortalAssets.php). Only the REST base, the wp_rest
 * nonce, the My Account URL and the UI language arrive at runtime — nothing
 * secret is embedded in the bundle.
 *
 * The REST base is the EXISTING `sma-commercial/v1` namespace; Phase 8.4
 * adds no REST namespace.
 */

const CONFIG_VAR = 'smaClientApp';

/**
 * Reads the effective runtime configuration.
 *
 * @param {Object} [override] Explicit config (tests / embedders).
 * @returns {{restRoot: string, wpRestNonce: string, myAccountUrl: string,
 *            i18nLanguage: string, endpoint: string}}
 */
export function getClientConfig(override) {
    const injected = override
        || (typeof window !== 'undefined' ? window[CONFIG_VAR] : null)
        || {};

    return {
        restRoot: injected.restRoot || '',
        wpRestNonce: injected.wpRestNonce || '',
        myAccountUrl: injected.myAccountUrl || '',
        i18nLanguage: injected.i18nLanguage || '',
        endpoint: injected.endpoint || 'synergy-client',
    };
}

export { CONFIG_VAR };
