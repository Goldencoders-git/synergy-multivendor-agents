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
};

export const appConfig = {
    set(config) {
        runtime = { ...getRuntimeConfig(config) };
        return runtime;
    },
    get() {
        return runtime;
    },
};

/** Boot-time hydrate from the WordPress localization layer (idempotent). */
export function hydrateRuntimeConfig() {
    return appConfig.set(null);
}
