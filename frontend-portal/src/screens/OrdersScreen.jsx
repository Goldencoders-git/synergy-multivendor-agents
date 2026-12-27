/**
 * Orders screen (Phase 8.2).
 *
 * Online Marketer visibility ONLY: the Marketer's own attributed orders and
 * the approved limited fields — order id, order status, commission base and
 * the related commission (id / amount / status).
 *
 * There is no customer name, contact, address or phone anywhere in the
 * payload or the markup, no balance/payout/settlement figure, and no
 * mutation affordance. A Representative receives a server-side 403 for this
 * resource, so the section is not even offered to them by the shell.
 */

import React from 'react';
import { useTranslation } from 'react-i18next';
import { useResource } from '../hooks/useResource';
import { LoadingState, ErrorState, EmptyState } from '../components/StateBlocks';
import { formatAmount } from '../utils/format';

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

    return t(prefix + '.' + value, { defaultValue: value });
}

/**
 * @param {{api: Object, currencySymbol?: string}} props
 * @returns {JSX.Element} Orders section.
 */
export function OrdersScreen({ api, currencySymbol }) {
    const { t, i18n } = useTranslation();
    const resource = useResource(api.getOrders);

    return (
        <section className="sma-portal-section" aria-labelledby="sma-portal-orders-title" data-testid="portal-orders">
            <header className="sma-portal-section__head">
                <h2 id="sma-portal-orders-title">{t('orders.title')}</h2>
                <p>{t('orders.description')}</p>
            </header>

            {resource.status === 'loading' && <LoadingState />}
            {resource.status === 'error' && <ErrorState error={resource.error} onRetry={resource.retry} />}
            {resource.status === 'ready' && resource.data.length === 0 && (
                <EmptyState message={t('orders.empty')} />
            )}
            {resource.status === 'ready' && resource.data.length > 0 && (
                <div className="sma-portal-table-wrap">
                    <table className="sma-portal-table" data-testid="portal-orders-table">
                        <thead>
                            <tr>
                                <th scope="col">{t('orders.column.order')}</th>
                                <th scope="col">{t('orders.column.status')}</th>
                                <th scope="col">{t('orders.column.base')}</th>
                                <th scope="col">{t('orders.column.amount')}</th>
                                <th scope="col">{t('orders.column.commissionStatus')}</th>
                            </tr>
                        </thead>
                        <tbody>
                            {resource.data.map((row, index) => (
                                <tr key={(row && row.commission_id ? row.commission_id : 'order-' + index)}>
                                    <td>{row && row.order_id ? row.order_id : t('common.notAvailable')}</td>
                                    <td>{label(t, 'orderStatus', row && row.order_status)}</td>
                                    <td>
                                        {formatAmount(row && row.commission_base, currencySymbol, i18n.language)
                                            || t('common.notAvailable')}
                                    </td>
                                    <td>
                                        {formatAmount(row && row.commission_amount, currencySymbol, i18n.language)
                                            || t('common.notAvailable')}
                                    </td>
                                    <td>
                                        <span className="sma-portal-badge">
                                            {label(t, 'commissionStatus', row && row.commission_status)}
                                        </span>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            )}

            <p className="sma-portal-hint">{t('orders.privacyNote')}</p>
        </section>
    );
}

export default OrdersScreen;
