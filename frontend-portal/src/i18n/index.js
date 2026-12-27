/**
 * Localization bootstrap for the Synergy portal (Phase 8.2).
 *
 * Mirrors the Phase 2 administration app pattern with its OWN persistence
 * key, so the portal language choice never collides with the wp-admin app
 * choice:
 *   explicit runtime config → persisted choice → document direction →
 *   default Persian (the plugin's primary locale).
 *
 * Persian is RTL; the layout derives its direction from the active
 * language (the compiled .rtl.css mirror is enqueued by the WordPress host
 * when the site itself is RTL).
 */

import i18n from 'i18next';
import { initReactI18next } from 'react-i18next';
import en from './en.json';
import fa from './fa.json';

export const RTL_LANGUAGES = ['fa'];

const STORAGE_KEY = 'smaPortalLanguage';

/** Language persistence (best effort — storage may be unavailable). */
export function persistLanguage(language) {
    try {
        if (typeof window !== 'undefined' && window.localStorage) {
            window.localStorage.setItem(STORAGE_KEY, language);
        }
    } catch (storageUnavailable) {
        /* storage unavailable — non-critical */
        void storageUnavailable;
    }
}

/**
 * Detection order: explicit config override → persisted → HTML direction.
 *
 * @param {Object} [config] Runtime config (window.smaPortalApp).
 * @returns {'fa'|'en'}
 */
export function detectLanguage(config) {
    const forced = config && config.i18nLanguage;
    if (forced === 'fa' || forced === 'en') {
        return forced;
    }
    try {
        const stored = typeof window !== 'undefined' && window.localStorage
            ? window.localStorage.getItem(STORAGE_KEY)
            : null;
        if (stored === 'fa' || stored === 'en') {
            return stored;
        }
    } catch (storageUnavailable) {
        /* storage unavailable — fall through */
        void storageUnavailable;
    }
    const dir = (typeof document !== 'undefined' && document.documentElement
        ? document.documentElement.getAttribute('dir')
        : '') || '';
    return dir === 'ltr' ? 'en' : 'fa';
}

/** Whether a language renders right-to-left. */
export function isRtlLanguage(language) {
    return RTL_LANGUAGES.indexOf(language) !== -1;
}

/**
 * Initializes (once) and returns the i18n instance.
 *
 * @param {Object} [config] Runtime config.
 * @returns {Object} i18n instance.
 */
export function initI18n(config) {
    const language = detectLanguage(config);

    if (!i18n.isInitialized) {
        i18n.use(initReactI18next).init({
            resources: {
                en: { translation: en },
                fa: { translation: fa },
            },
            lng: language,
            fallbackLng: 'en',
            interpolation: { escapeValue: false },
            react: { useSuspense: false },
        });
    } else {
        i18n.changeLanguage(language);
    }

    return i18n;
}

export default i18n;
