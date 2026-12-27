/**
 * Language toggle (Phase 8.2; P8-D4).
 *
 * Persists the choice under the portal's own storage key and flips the
 * document direction, exactly like the Phase 2 administration app.
 */

import React from 'react';
import { useTranslation } from 'react-i18next';
import { persistLanguage } from '../i18n';

/**
 * @param {{language: string, onLanguageChange: Function}} props
 * @returns {JSX.Element} Toggle button.
 */
export function LanguageToggle({ language, onLanguageChange }) {
    const { t } = useTranslation();
    const next = language === 'fa' ? 'en' : 'fa';

    function handleClick() {
        persistLanguage(next);
        if (typeof document !== 'undefined' && document.documentElement) {
            document.documentElement.setAttribute('dir', next === 'fa' ? 'rtl' : 'ltr');
            document.documentElement.setAttribute('lang', next);
        }
        onLanguageChange(next);
    }

    return (
        <button
            type="button"
            className="sma-portal-button sma-portal-button--ghost"
            onClick={handleClick}
            lang={next}
            data-testid="portal-language-toggle"
            aria-label={t('language.toggle')}
        >
            {t('language.toggle')}
        </button>
    );
}

export default LanguageToggle;
