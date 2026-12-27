/**
 * Agreements screen (Phase 8.2).
 *
 * Read-only list of the agreements where the current identity is the
 * party. The server scopes every record to the caller AND the resolved
 * Principal; this screen performs no filtering of its own.
 *
 * Only identity, lifecycle status and validity dates are rendered. Contract
 * `terms` (which may carry commercial/financial values) are never
 * requested into the portal payload. No mutation affordance exists.
 */

import React from 'react';
import { useTranslation } from 'react-i18next';
import { useResource } from '../hooks/useResource';
import { LoadingState, ErrorState, EmptyState } from '../components/StateBlocks';
import { formatTimestamp } from '../utils/format';

/**
 * Translates a closed-vocabulary value with a raw fallback.
 *
 * @param {Function} t Translation function.
 * @param {string} prefix Key namespace ('category' | 'status').
 * @param {string} value Raw value from the server.
 * @returns {string} Localized label.
 */
function vocabularyLabel(t, prefix, value) {
    if (typeof value !== 'string' || value === '') {
        return t('common.notAvailable');
    }

    return t(prefix + '.' + value, { defaultValue: value });
}

/**
 * @param {{api: Object}} props
 * @returns {JSX.Element} Agreements section.
 */
export function AgreementsScreen({ api }) {
    const { t, i18n } = useTranslation();
    const resource = useResource(api.getAgreements);

    return (
        <section className="sma-portal-section" aria-labelledby="sma-portal-agreements-title" data-testid="portal-agreements">
            <header className="sma-portal-section__head">
                <h2 id="sma-portal-agreements-title">{t('agreements.title')}</h2>
                <p>{t('agreements.description')}</p>
            </header>

            {resource.status === 'loading' && <LoadingState />}
            {resource.status === 'error' && <ErrorState error={resource.error} onRetry={resource.retry} />}
            {resource.status === 'ready' && resource.data.length === 0 && (
                <EmptyState message={t('agreements.empty')} />
            )}
            {resource.status === 'ready' && resource.data.length > 0 && (
                <div className="sma-portal-table-wrap">
                    <table className="sma-portal-table" data-testid="portal-agreements-table">
                        <thead>
                            <tr>
                                <th scope="col">{t('agreements.column.id')}</th>
                                <th scope="col">{t('agreements.column.category')}</th>
                                <th scope="col">{t('agreements.column.status')}</th>
                                <th scope="col">{t('agreements.column.validFrom')}</th>
                                <th scope="col">{t('agreements.column.validTo')}</th>
                            </tr>
                        </thead>
                        <tbody>
                            {resource.data.map((item, index) => (
                                <tr key={item && item.id ? item.id : 'agreement-' + index}>
                                    <td>{item && item.id ? item.id : t('common.notAvailable')}</td>
                                    <td>{vocabularyLabel(t, 'category', item && item.category)}</td>
                                    <td>
                                        <span className="sma-portal-badge">
                                            {vocabularyLabel(t, 'status', item && item.status)}
                                        </span>
                                    </td>
                                    <td>
                                        {formatTimestamp(item && item.valid_from, i18n.language)
                                            || t('common.notAvailable')}
                                    </td>
                                    <td>
                                        {formatTimestamp(item && item.valid_to, i18n.language)
                                            || t('common.notAvailable')}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            )}
        </section>
    );
}

export default AgreementsScreen;
