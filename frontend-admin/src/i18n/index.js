import i18n from 'i18next';
import { initReactI18next } from 'react-i18next';
import en from './en.json';
import fa from './fa.json';

/* Language and direction come from ONE source: the WordPress
 * administration locale, injected at enqueue time
 * (AdminAppAssets::runtime_config()). There is no persisted in-app
 * override and no HTML-attribute guessing, because both produced a state
 * where the copy and the layout disagreed with WordPress. */
export const RTL_LANGUAGES = ['fa'];

/**
 * @param {Object} config Runtime config (see utils/config.js).
 * @returns {'fa'|'en'} Shipped bundle for this administrator.
 */
export function detectLanguage(config) {
    const configured = config && config.i18nLanguage;
    return configured === 'fa' ? 'fa' : 'en';
}

/**
 * @param {Object} config Runtime config.
 * @returns {'rtl'|'ltr'}
 */
export function detectDirection(config) {
    const configured = config && config.i18nDirection;
    return configured === 'rtl' ? 'rtl' : 'ltr';
}

/**
 * Localization bootstrap. `config` is the WordPress-localized runtime config
 * (window.smaAdminApp) — optional so tests can boot without a live host.
 */
export function initI18n(config) {
    const lng = detectLanguage(config);
    return i18n.use(initReactI18next).init({
        resources: {
            en: { translation: en },
            fa: { translation: fa },
        },
        lng,
        fallbackLng: 'en',
        interpolation: { escapeValue: false },
        returnObjects: false,
        react: { useSuspense: false },
    });
}

export default i18n;
