/**
 * Supervision screen (Phase 8.2).
 *
 * Representative: the direct Marketers they supervise (id, display name,
 * enrollment status only). Marketer: the supervising Representative and the
 * access mode.
 *
 * Privacy is enforced SERVER-SIDE and reflected here as a statement, not a
 * toggle: the Online access mode never exposes customer contact, address
 * or phone data, and the portal has no contact endpoint at all. Customer
 * assignment visibility is out of scope (no approved assignment model), so
 * nothing here implies an assignment surface.
 */

import React, { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { useResource } from '../hooks/useResource';
import { LoadingState, ErrorState, EmptyState } from '../components/StateBlocks';

/**
 * @param {*} value Raw vocabulary value.
 * @returns {string} Localized enrollment status.
 */
function statusLabel(t, value) {
    if (typeof value !== 'string' || value === '') {
        return t('common.notAvailable');
    }

    return t('status.' + value, { defaultValue: value });
}

/**
 * @param {{api: Object}} props
 * @returns {JSX.Element} Supervision section.
 */
export function SupervisionScreen({ api }) {
    const { t } = useTranslation();
    const resource = useResource(api.getSupervision);
    const [savingMode, setSavingMode] = useState('');
    const [modeNotice, setModeNotice] = useState('');
    const [modeError, setModeError] = useState('');

    async function changeMode(nextMode) {
        setSavingMode(nextMode);
        setModeNotice('');
        setModeError('');
        try {
            await api.setMarketerAccessMode(nextMode);
            setModeNotice(t('supervision.accessModeSaved'));
            resource.retry();
        } catch (error) {
            const reason = error && error.reason ? error.reason : '';
            setModeError(
                reason === 'sma_portal_access_mode_invalid_mode'
                    ? t('supervision.accessModeInvalid')
                    : t('supervision.accessModeFailed')
            );
        } finally {
            setSavingMode('');
        }
    }

    const data = resource.status === 'ready' && resource.data ? resource.data : null;
    const isMarketer = data && data.role === 'marketer';
    const isAffiliate = data && data.role === 'affiliate';
    const marketers = data && Array.isArray(data.marketers) ? data.marketers : [];
    const affiliations = data && Array.isArray(data.affiliations) ? data.affiliations : [];

    return (
        <section className="sma-portal-section" aria-labelledby="sma-portal-supervision-title" data-testid="portal-supervision">
            <header className="sma-portal-section__head">
                <h2 id="sma-portal-supervision-title">{t('supervision.title')}</h2>
                <p>{t('supervision.description')}</p>
            </header>

            {resource.status === 'loading' && <LoadingState />}
            {resource.status === 'error' && <ErrorState error={resource.error} onRetry={resource.retry} />}

            {data && isMarketer && (
                <div className="sma-portal-panel" data-testid="portal-supervisor-panel">
                    <h3>{t('supervision.marketerTitle')}</h3>
                    <dl className="sma-portal-defs">
                        <div>
                            <dt>{t('supervision.supervisor')}</dt>
                            <dd data-testid="portal-supervisor-name">
                                {data.supervisor && data.supervisor.name
                                    ? data.supervisor.name
                                    : t('supervision.supervisorNone')}
                            </dd>
                        </div>
                        <div>
                            <dt>{t('supervision.accessMode')}</dt>
                            <dd data-testid="portal-access-mode">
                                {typeof data.access_mode === 'string' && data.access_mode !== ''
                                    ? t('access.' + data.access_mode, { defaultValue: data.access_mode })
                                    : t('supervision.accessModeUnset')}
                            </dd>
                        </div>
                        <div>
                            <dt>{t('supervision.contactAccess')}</dt>
                            <dd data-testid="portal-contact-access">
                                {data.contact_access
                                    ? t('supervision.contactAccessGranted')
                                    : t('supervision.contactAccessDenied')}
                            </dd>
                        </div>
                    </dl>
                    <p className="sma-portal-hint">{t('supervision.privacyNote')}</p>
                    <div className="sma-portal-panel" data-testid="portal-access-mode-controls">
                        <h4>{t('supervision.accessModeSelfTitle')}</h4>
                        <p>{t('supervision.accessModeSelfHint')}</p>
                        <div className="sma-portal-actions">
                            <button
                                type="button"
                                data-testid="portal-access-mode-online"
                                aria-pressed={data.access_mode === 'online'}
                                disabled={savingMode !== '' || data.access_mode === 'online'}
                                onClick={() => changeMode('online')}
                            >
                                {t('access.online')}
                            </button>
                            <button
                                type="button"
                                data-testid="portal-access-mode-offline"
                                aria-pressed={data.access_mode === 'offline'}
                                disabled={savingMode !== '' || data.access_mode === 'offline'}
                                onClick={() => changeMode('offline')}
                            >
                                {t('access.offline')}
                            </button>
                        </div>
                        {modeNotice !== '' && (
                            <p className="sma-portal-notice" role="status" data-testid="portal-access-mode-notice">{modeNotice}</p>
                        )}
                        {modeError !== '' && (
                            <p className="sma-portal-error" role="alert" data-testid="portal-access-mode-error">{modeError}</p>
                        )}
                    </div>
                </div>
            )}

            {data && isAffiliate && (
                <div className="sma-portal-panel" data-testid="portal-affiliations-panel">
                    <h3>{t('supervision.affiliationTitle')}</h3>
                    <p className="sma-portal-hint">{t('supervision.affiliationDescription')}</p>
                    {affiliations.length === 0 ? (
                        <EmptyState message={t('supervision.affiliationsEmpty')} />
                    ) : (
                        <div className="sma-portal-table-wrap">
                            <table className="sma-portal-table" data-testid="portal-affiliations-table">
                                <thead>
                                    <tr>
                                        <th scope="col">{t('supervision.affiliationColumn.vendor')}</th>
                                        <th scope="col">{t('supervision.affiliationColumn.status')}</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {affiliations.map((affiliation, index) => (
                                        <tr key={affiliation && affiliation.id ? affiliation.id : 'affiliation-' + index}>
                                            <td>
                                                {affiliation && affiliation.name
                                                    ? affiliation.name
                                                    : t('common.notAvailable')}
                                            </td>
                                            <td>
                                                <span className="sma-portal-badge">
                                                    {statusLabel(t, affiliation && affiliation.status)}
                                                </span>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                </div>
            )}

            {data && !isMarketer && !isAffiliate && marketers.length === 0 && (
                <EmptyState message={t('supervision.marketersEmpty')} />
            )}

            {data && !isMarketer && !isAffiliate && marketers.length > 0 && (
                <div className="sma-portal-table-wrap">
                    <table className="sma-portal-table" data-testid="portal-supervision-table">
                        <thead>
                            <tr>
                                <th scope="col">{t('supervision.column.name')}</th>
                                <th scope="col">{t('supervision.column.status')}</th>
                            </tr>
                        </thead>
                        <tbody>
                            {marketers.map((marketer, index) => (
                                <tr key={marketer && marketer.id ? marketer.id : 'marketer-' + index}>
                                    <td>
                                        {marketer && marketer.name
                                            ? marketer.name
                                            : t('common.notAvailable')}
                                    </td>
                                    <td>
                                        <span className="sma-portal-badge">
                                            {statusLabel(t, marketer && marketer.status)}
                                        </span>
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

export default SupervisionScreen;
