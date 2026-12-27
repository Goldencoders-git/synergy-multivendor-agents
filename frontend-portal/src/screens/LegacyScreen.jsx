/**
 * Legacy screen (Phase 8.2).
 *
 * Representative-only links to the UNCHANGED legacy Representative My
 * Account endpoints. The portal does not reimplement, wrap or replace those
 * pages (P8-D5); it only points at them, so the legacy dashboard keeps
 * working exactly as before and coexistence is preserved.
 *
 * URLs come from the server (never constructed on the client) and only
 * http(s) links are rendered.
 */

import React from 'react';
import { useTranslation } from 'react-i18next';
import { safeLink } from '../utils/format';
import { EmptyState } from '../components/StateBlocks';

/**
 * @param {Function} t Translation function.
 * @param {string} key Server link key.
 * @returns {string} Localized link label.
 */
function linkLabel(t, key) {
    if (typeof key !== 'string' || key === '') {
        return t('legacy.title');
    }

    return t('legacy.link.' + key, { defaultValue: key });
}

/**
 * @param {{context: Object}} props
 * @returns {JSX.Element} Legacy links section.
 */
export function LegacyScreen({ context }) {
    const { t } = useTranslation();
    const links = context && Array.isArray(context.legacy_links) ? context.legacy_links : [];
    const usable = links.filter((link) => link && safeLink(link.url) !== '');

    return (
        <section className="sma-portal-section" aria-labelledby="sma-portal-legacy-title" data-testid="portal-legacy">
            <header className="sma-portal-section__head">
                <h2 id="sma-portal-legacy-title">{t('legacy.title')}</h2>
                <p>{t('legacy.description')}</p>
            </header>

            {usable.length === 0 && <EmptyState message={t('legacy.empty')} />}

            {usable.length > 0 && (
                <ul className="sma-portal-links" data-testid="portal-legacy-links">
                    {usable.map((link, index) => (
                        <li key={link.key || 'legacy-' + index}>
                            <a href={safeLink(link.url)} data-testid={'portal-legacy-' + (link.key || index)}>
                                {linkLabel(t, link.key)}
                            </a>
                        </li>
                    ))}
                </ul>
            )}
        </section>
    );
}

export default LegacyScreen;
