import i18n from 'i18next';
import { initReactI18next } from 'react-i18next';
import en from './en.json';
import fa from './fa.json';

/* Language detection order: explicit config override → persisted choice →
 * the WP admin HTML direction (rtl = fa) → default Persian. */
export const RTL_LANGUAGES = ['fa'];

function detectLanguage(config) {
    const forced = config && config.i18nLanguage;
    if (forced === 'fa' || forced === 'en') {
        return forced;
    }
    try {
        const stored = window.localStorage && window.localStorage.getItem('smaAdminLanguage');
        if (stored === 'fa' || stored === 'en') {
            return stored;
        }
    } catch (storageUnavailable) {
        /* storage unavailable — fall through */
        void storageUnavailable;
    }
    const dir = (document.documentElement && document.documentElement.getAttribute('dir')) || '';
    return dir === 'ltr' ? 'en' : 'fa';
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
        fallbackLng: 'fa',
        interpolation: { escapeValue: false },
        returnObjects: false,
        react: { useSuspense: false },
    });
}

export default i18n;
