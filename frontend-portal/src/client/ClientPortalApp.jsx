/**
 * Client portal shell (Phase 8.4; P8-D2).
 *
 * A client's OWN orders, read-only. The server resolves the buyer from the
 * authenticated session and re-verifies ownership of every order; this
 * component only presents the allow-listed fields (order id, order status,
 * attribution status). There is no customer, vendor, commission, payment,
 * billing or shipping data and no mutation affordance.
 *
 * A null attribution status is presented as an explicit "no attribution
 * record" state — never as an invented label or a guessed status.
 */

import React, { useMemo, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { createClientApi } from './api';
import { getClientConfig } from './config';
import { isRtlLanguage } from '../i18n';
import { useResource } from '../hooks/useResource';
import { LanguageToggle } from '../components/LanguageToggle';
import { LoadingState, ErrorState, EmptyState, DeniedState } from '../components/StateBlocks';
import { ERROR_SHAPE } from '../api';
import { HelpScreen } from '../screens/HelpScreen';

/**
 * @param {Function} t Translation function.
 * @param {string} prefix Key namespace.
 * @param {string} value Raw value.
 * @returns {string} Localized label.
 */
function label(t, prefix, value) {
    if (typeof value !== 'string' || value === '') {
        return t('common.notAvailable');
    }

    return t(prefix + value, { defaultValue: value });
}

/**
 * @param {{config?: Object}} props
 * @returns {JSX.Element} Client orders section.
 */
export function ClientPortalApp({ config }) {
    const { t, i18n } = useTranslation();
    const runtime = useMemo(() => config || getClientConfig(), [config]);
    const api = useMemo(() => createClientApi(runtime), [runtime]);
    const language = i18n.language === 'en' ? 'en' : 'fa';
    const direction = isRtlLanguage(language) ? 'rtl' : 'ltr';
    const [helpOpen, setHelpOpen] = useState(false);

    const resource = useResource(() => api.getOwnOrders(), [api]);
    const orders = Array.isArray(resource.data) ? resource.data : [];

    return (
        <div className="sma-portal" dir={direction} lang={language} data-testid="client-shell">
            <header className="sma-portal__header">
                <div className="sma-portal__titles">
                    <h1>{t('client.title')}</h1>
                    <p>{t('client.subtitle')}</p>
                </div>
                <div className="sma-portal__header-actions">
                    <button
                        type="button"
                        className="sma-portal-button sma-portal-button--ghost"
                        aria-expanded={helpOpen}
                        onClick={() => setHelpOpen((open) => !open)}
                        data-testid="client-help-toggle"
                    >
                        {t('nav.help')}
                    </button>
                    <LanguageToggle language={language} onLanguageChange={(next) => i18n.changeLanguage(next)} />
                </div>
            </header>

            {helpOpen && <HelpScreen api={api} language={language} testId="client-help" />}

            {resource.status === 'loading' && <LoadingState />}

            {resource.status === 'error'
                && resource.error
                && resource.error.errorShape === ERROR_SHAPE.DENIED && <DeniedState />}

            {resource.status === 'error'
                && resource.error
                && resource.error.errorShape !== ERROR_SHAPE.DENIED && (
                    <ErrorState error={resource.error} onRetry={resource.retry} />
                )}

            {resource.status === 'ready' && orders.length === 0 && <EmptyState message={t('client.orders.empty')} />}

            {resource.status === 'ready' && orders.length > 0 && (
                <section className="sma-portal__section" aria-labelledby="sma-client-orders-title">
                    <h2 id="sma-client-orders-title">{t('client.orders.title')}</h2>
                    <p>{t('client.orders.description')}</p>
                    <table className="sma-portal__table" data-testid="client-orders">
                        <thead>
                            <tr>
                                <th scope="col">{t('client.orders.column.order')}</th>
                                <th scope="col">{t('client.orders.column.status')}</th>
                                <th scope="col">{t('client.orders.column.attribution')}</th>
                            </tr>
                        </thead>
                        <tbody>
                            {orders.map((order) => {
                                const attribution = order && order.attribution_status;

                                return (
                                    <tr key={order.order_id} data-testid="client-order-row">
                                        <td data-testid="client-order-id">{String(order.order_id)}</td>
                                        <td data-testid="client-order-status">
                                            {label(t, 'orderStatus.', order.order_status)}
                                        </td>
                                        <td data-testid="client-order-attribution">
                                            {typeof attribution === 'string' && attribution !== ''
                                                ? label(t, 'attributionStatus.', attribution)
                                                : t('client.orders.attributionNone')}
                                        </td>
                                    </tr>
                                );
                            })}
                        </tbody>
                    </table>
                    <p className="sma-portal__note">{t('client.orders.privacyNote')}</p>
                </section>
            )}
        </div>
    );
}

export default ClientPortalApp;
