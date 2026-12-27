/**
 * Financial screen (Phase 8.3; P8-D3).
 *
 * Read-only own financial visibility: the caller's own commissions and
 * recorded statuses, the durable payable balance, paid amounts and the
 * settlement/payment history. Every figure is rendered EXACTLY as the
 * server sends it — no arithmetic, no rounding and no conversion.
 *
 * The screen never chooses a beneficiary: the server derives it from the
 * authenticated identity. It also has no mutation affordance. The three
 * fail-closed states (cross-Principal, durable unavailable, unavailable)
 * withhold amounts and say why; history remains read-only.
 */

import React from 'react';
import { useTranslation } from 'react-i18next';
import { useResource } from '../hooks/useResource';
import { LoadingState, ErrorState, EmptyState } from '../components/StateBlocks';
import { formatAmount, formatDecimalAmount, formatTimestamp } from '../utils/format';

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
 * @param {Function} t Translation function.
 * @param {Object} data Server projection.
 * @returns {string} Safe status message key suffix.
 */
function statusMessageKey(t, data) {
    const reason = data && typeof data.reason === 'string' ? data.reason : '';
    if (reason !== '' && t('financials.reason.' + reason, { defaultValue: '' }) !== '') {
        return 'financials.reason.' + reason;
    }

    const status = data && typeof data.status === 'string' ? data.status : 'unavailable';

    return 'financials.status.' + status;
}

/**
 * @param {{rows: Array, t: Function, locale: string, testid: string}} props
 * @returns {JSX.Element|null} Currency totals table.
 */
function TotalsTable({ rows, t, locale, testid }) {
    if (!Array.isArray(rows) || rows.length === 0) {
        return null;
    }

    return (
        <div className="sma-portal-table-wrap" data-testid={testid}>
            <table className="sma-portal-table">
                <thead>
                    <tr>
                        <th scope="col">{t('financials.currency')}</th>
                        <th scope="col">{t('financials.payable')}</th>
                        <th scope="col">{t('financials.paid')}</th>
                    </tr>
                </thead>
                <tbody>
                    {rows.map((row, index) => (
                        <tr key={(row && row.currency) || 'currency-' + index}>
                            <td>{row && row.currency ? row.currency : t('common.notAvailable')}</td>
                            <td data-testid={testid + '-payable-' + index}>
                                {formatDecimalAmount(row && row.payable, row && row.currency, locale)
                                    || t('common.notAvailable')}
                            </td>
                            <td data-testid={testid + '-paid-' + index}>
                                {formatDecimalAmount(row && row.paid, row && row.currency, locale)
                                    || t('common.notAvailable')}
                            </td>
                        </tr>
                    ))}
                </tbody>
            </table>
        </div>
    );
}

/**
 * @param {{api: Object, currencySymbol?: string}} props
 * @returns {JSX.Element} Financial section.
 */
export function FinancialsScreen({ api, currencySymbol }) {
    const { t, i18n } = useTranslation();
    const resource = useResource(api.getFinancials);

    const data = resource.status === 'ready' && resource.data && typeof resource.data === 'object'
        ? resource.data
        : null;
    const status = data && typeof data.status === 'string' ? data.status : 'unavailable';
    const hasAmounts = status === 'available';

    const commissions = data && Array.isArray(data.commissions) ? data.commissions : [];
    const settlements = data && Array.isArray(data.settlements) ? data.settlements : [];
    const payments = data && Array.isArray(data.payments) ? data.payments : [];
    const totals = data && Array.isArray(data.totals) ? data.totals : [];
    const balances = data && Array.isArray(data.balances) ? data.balances : [];
    const empty = commissions.length === 0 && settlements.length === 0 && payments.length === 0;

    return (
        <section
            className="sma-portal-section"
            aria-labelledby="sma-portal-financials-title"
            data-testid="portal-financials"
        >
            <header className="sma-portal-section__head">
                <h2 id="sma-portal-financials-title">{t('financials.title')}</h2>
                <p>{t('financials.description')}</p>
            </header>

            {resource.status === 'loading' && <LoadingState />}
            {resource.status === 'error' && <ErrorState error={resource.error} onRetry={resource.retry} />}

            {resource.status === 'ready' && !hasAmounts && (
                <div className="sma-portal-state" role="status" data-testid="portal-financials-notice">
                    <p>{t(statusMessageKey(t, data))}</p>
                </div>
            )}

            {resource.status === 'ready' && hasAmounts && (
                <>
                    <h3>{t('financials.summaryTitle')}</h3>
                    <TotalsTable
                        rows={totals}
                        t={t}
                        locale={i18n.language}
                        testid="portal-financials-totals"
                    />
                    {data && data.multi_currency && (
                        <p className="sma-portal-hint" data-testid="portal-financials-multi-currency">
                            {t('financials.multiCurrency')}
                        </p>
                    )}
                </>
            )}

            {resource.status === 'ready' && hasAmounts && balances.length > 0 && (
                <>
                    <h3>{t('financials.balancesTitle')}</h3>
                    <div className="sma-portal-table-wrap">
                        <table className="sma-portal-table" data-testid="portal-financials-balances">
                            <thead>
                                <tr>
                                    <th scope="col">{t('financials.beneficiaryType')}</th>
                                    <th scope="col">{t('financials.currency')}</th>
                                    <th scope="col">{t('financials.payable')}</th>
                                </tr>
                            </thead>
                            <tbody>
                                {balances.map((row, index) => (
                                    <tr key={(row && row.beneficiary_type) || 'balance-' + index}>
                                        <td>{label(t, 'beneficiaryType', row && row.beneficiary_type)}</td>
                                        <td>{row && row.currency ? row.currency : t('common.notAvailable')}</td>
                                        <td>
                                            {formatDecimalAmount(row && row.payable, row && row.currency, i18n.language)
                                                || t('common.notAvailable')}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </>
            )}

            {resource.status === 'ready' && empty && (
                <EmptyState message={t('financials.empty')} />
            )}

            {resource.status === 'ready' && commissions.length > 0 && (
                <>
                    <h3>{t('financials.commissionsTitle')}</h3>
                    <div className="sma-portal-table-wrap">
                        <table className="sma-portal-table" data-testid="portal-financials-commissions">
                            <thead>
                                <tr>
                                    <th scope="col">{t('financials.column.commission')}</th>
                                    <th scope="col">{t('financials.column.order')}</th>
                                    <th scope="col">{t('financials.column.orderStatus')}</th>
                                    <th scope="col">{t('financials.column.base')}</th>
                                    <th scope="col">{t('financials.column.amount')}</th>
                                    <th scope="col">{t('financials.column.commissionStatus')}</th>
                                    <th scope="col">{t('financials.column.beneficiaryType')}</th>
                                </tr>
                            </thead>
                            <tbody>
                                {commissions.map((row, index) => (
                                    <tr key={(row && row.commission_id) || 'commission-' + index}>
                                        <td>{row && row.commission_id ? row.commission_id : t('common.notAvailable')}</td>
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
                                        <td>{label(t, 'beneficiaryType', row && row.beneficiary_type)}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </>
            )}

            {resource.status === 'ready' && settlements.length > 0 && (
                <>
                    <h3>{t('financials.settlementsTitle')}</h3>
                    <div className="sma-portal-table-wrap">
                        <table className="sma-portal-table" data-testid="portal-financials-settlements">
                            <thead>
                                <tr>
                                    <th scope="col">{t('financials.column.batch')}</th>
                                    <th scope="col">{t('financials.column.status')}</th>
                                    <th scope="col">{t('financials.column.currency')}</th>
                                    <th scope="col">{t('financials.column.periodFrom')}</th>
                                    <th scope="col">{t('financials.column.periodTo')}</th>
                                    <th scope="col">{t('financials.column.allocated')}</th>
                                    <th scope="col">{t('financials.column.count')}</th>
                                    <th scope="col">{t('financials.column.created')}</th>
                                </tr>
                            </thead>
                            <tbody>
                                {settlements.map((row, index) => (
                                    <tr key={(row && row.batch_id) || 'batch-' + index}>
                                        <td>{row && row.batch_id ? row.batch_id : t('common.notAvailable')}</td>
                                        <td>
                                            <span className="sma-portal-badge">
                                                {label(t, 'batchStatus', row && row.status)}
                                            </span>
                                        </td>
                                        <td>{row && row.currency ? row.currency : t('common.notAvailable')}</td>
                                        <td>{formatTimestamp(row && row.period_from, i18n.language) || t('common.notAvailable')}</td>
                                        <td>{formatTimestamp(row && row.period_to, i18n.language) || t('common.notAvailable')}</td>
                                        <td>
                                            {formatDecimalAmount(row && row.allocated, row && row.currency, i18n.language)
                                                || t('common.notAvailable')}
                                        </td>
                                        <td>{row && typeof row.commission_count === 'number' ? row.commission_count : t('common.notAvailable')}</td>
                                        <td>{formatTimestamp(row && row.created_at, i18n.language) || t('common.notAvailable')}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </>
            )}

            {resource.status === 'ready' && payments.length > 0 && (
                <>
                    <h3>{t('financials.paymentsTitle')}</h3>
                    <div className="sma-portal-table-wrap">
                        <table className="sma-portal-table" data-testid="portal-financials-payments">
                            <thead>
                                <tr>
                                    <th scope="col">{t('financials.column.payment')}</th>
                                    <th scope="col">{t('financials.column.batch')}</th>
                                    <th scope="col">{t('financials.column.paymentState')}</th>
                                    <th scope="col">{t('financials.column.amount')}</th>
                                    <th scope="col">{t('financials.column.currency')}</th>
                                    <th scope="col">{t('financials.column.created')}</th>
                                </tr>
                            </thead>
                            <tbody>
                                {payments.map((row, index) => (
                                    <tr key={(row && row.payment_id) || 'payment-' + index}>
                                        <td>{row && row.payment_id ? row.payment_id : t('common.notAvailable')}</td>
                                        <td>{row && row.batch_id ? row.batch_id : t('common.notAvailable')}</td>
                                        <td>
                                            <span className="sma-portal-badge">
                                                {label(t, 'paymentState', row && row.state)}
                                            </span>
                                        </td>
                                        <td>
                                            {formatDecimalAmount(row && row.amount, row && row.currency, i18n.language)
                                                || t('common.notAvailable')}
                                        </td>
                                        <td>{row && row.currency ? row.currency : t('common.notAvailable')}</td>
                                        <td>{formatTimestamp(row && row.created_at, i18n.language) || t('common.notAvailable')}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </>
            )}

            <p className="sma-portal-hint">{t('financials.privacyNote')}</p>
        </section>
    );
}

export default FinancialsScreen;
