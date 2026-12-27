/**
 * Withdrawals screen (PO decision 2026-12-17).
 *
 * The single withdrawal surface for a Representative. The three legacy
 * Representative withdraw pages are retired; this screen submits a new
 * request and lists only the caller's own requests, their statuses,
 * decision details and rejection reasons. The current requests and the
 * archive (paid / rejected) are shown separately.
 *
 * The screen performs no financial calculation and no authorization:
 *   - every amount and the withdrawable limit come from the server;
 *   - the owner and initial status are set by the server;
 *   - only amount and an optional description are sent;
 *   - the server refuses another owner, a modified amount or an
 *     unauthorized role.
 */

import React, { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { useResource } from '../hooks/useResource';
import { LoadingState, ErrorState, EmptyState } from '../components/StateBlocks';
import { formatAmount, formatTimestamp } from '../utils/format';

/**
 * @param {Function} t Translation function.
 * @param {number} status Status id.
 * @param {string} fallback Server label.
 * @returns {string}
 */
function statusLabel(t, status, fallback) {
    return t('withdrawals.status.' + status, { defaultValue: fallback || String(status) });
}

/**
 * @param {{row: Object, t: Function, locale: string, currencySymbol: string}} props
 * @returns {JSX.Element} One request card.
 */
function RequestRow({ row, t, locale, currencySymbol }) {
    const decision = row && row.decision ? row.decision : {};
    const history = row && Array.isArray(row.history) ? row.history : [];

    return (
        <li className="sma-portal-card" data-testid={'portal-withdrawals-row-' + row.id}>
            <div className="sma-portal-card__head">
                <strong>#{row.id}</strong>
                <span className="sma-portal-badge" data-testid={'portal-withdrawals-status-' + row.id}>
                    {statusLabel(t, row.status, row.status_label)}
                </span>
                <span data-testid={'portal-withdrawals-amount-' + row.id}>
                    {formatAmount(row.amount, currencySymbol, locale) || String(row.amount)}
                </span>
            </div>
            <p className="sma-portal-hint">
                {t('withdrawals.date')}: {formatTimestamp(row.date, locale) || row.date}
            </p>
            {row.description ? (
                <p data-testid={'portal-withdrawals-description-' + row.id}>{row.description}</p>
            ) : null}
            {decision.reason ? (
                <p data-testid={'portal-withdrawals-reason-' + row.id}>
                    {t('withdrawals.reason')}: {decision.reason}
                </p>
            ) : null}
            {decision.decided_by_name || decision.decided_at ? (
                <p className="sma-portal-hint" data-testid={'portal-withdrawals-decider-' + row.id}>
                    {decision.decided_by_name ? t('withdrawals.decidedBy') + ': ' + decision.decided_by_name : ''}
                    {decision.decided_by_name && decision.decided_at ? ' · ' : ''}
                    {decision.decided_at ? formatTimestamp(decision.decided_at, locale) || decision.decided_at : ''}
                </p>
            ) : null}
            {history.length > 0 ? (
                <ul className="sma-portal-hint" data-testid={'portal-withdrawals-history-' + row.id}>
                    {history.map((entry, index) => (
                        <li key={index}>
                            {statusLabel(t, entry.status, entry.status_label)}
                            {entry.actor_name ? ' · ' + entry.actor_name : ''}
                            {entry.created_at ? ' · ' + (formatTimestamp(entry.created_at, locale) || entry.created_at) : ''}
                        </li>
                    ))}
                </ul>
            ) : null}
        </li>
    );
}

/**
 * @param {{api: Object, currencySymbol?: string}} props
 * @returns {JSX.Element} Withdrawals section.
 */
export function WithdrawalsScreen({ api, currencySymbol }) {
    const { t, i18n } = useTranslation();
    const resource = useResource(api.getWithdrawals);
    const [amount, setAmount] = useState('');
    const [description, setDescription] = useState('');
    const [submitting, setSubmitting] = useState(false);
    const [notice, setNotice] = useState('');
    const [error, setError] = useState('');

    const data = resource.status === 'ready' && resource.data && typeof resource.data === 'object'
        ? resource.data
        : null;
    const items = data && Array.isArray(data.items) ? data.items : [];
    const enabled = Boolean(data && data.enabled);
    const symbol = (data && data.currency_symbol) || currencySymbol || '';
    const current = items.filter((row) => row.status === 1 || row.status === 2);
    const archive = items.filter((row) => row.status === 3 || row.status === 4);

    const submit = (event) => {
        event.preventDefault();
        setNotice('');
        setError('');
        const raw = String(amount).trim();
        if (raw === '' || isNaN(Number(raw)) || Number(raw) <= 0) {
            setError(t('withdrawals.errorAmount'));
            return;
        }
        setSubmitting(true);
        Promise.resolve()
            .then(() => api.submitWithdrawal({ amount: raw, description }))
            .then(() => {
                setAmount('');
                setDescription('');
                setNotice(t('withdrawals.submitted'));
                resource.retry();
            })
            .catch((caught) => {
                setError((caught && caught.message) || t('withdrawals.failed'));
            })
            .finally(() => setSubmitting(false));
    };

    return (
        <section
            className="sma-portal-section"
            aria-labelledby="sma-portal-withdrawals-title"
            data-testid="portal-withdrawals"
        >
            <header className="sma-portal-section__head">
                <h2 id="sma-portal-withdrawals-title">{t('withdrawals.title')}</h2>
                <p>{t('withdrawals.description')}</p>
            </header>

            {resource.status === 'loading' && <LoadingState />}
            {resource.status === 'error' && <ErrorState error={resource.error} onRetry={resource.retry} />}

            {resource.status === 'ready' && data && (
                <>
                    <p data-testid="portal-withdrawals-balance">
                        {t('withdrawals.balance')}:{' '}
                        {formatAmount(data.withdrawable, symbol, i18n.language) || String(data.withdrawable)}
                    </p>

                    {!enabled && (
                        <div className="sma-portal-state" role="status" data-testid="portal-withdrawals-disabled">
                            <p>{t('withdrawals.disabled')}</p>
                        </div>
                    )}

                    {enabled && (
                        <form className="sma-portal-form" onSubmit={submit} data-testid="portal-withdrawals-form">
                            <h3>{t('withdrawals.submitTitle')}</h3>
                            <p className="sma-portal-hint">{t('withdrawals.immutableNote')}</p>
                            <label htmlFor="sma-portal-withdrawal-amount">{t('withdrawals.amount')}</label>
                            <input
                                id="sma-portal-withdrawal-amount"
                                type="number"
                                min="0"
                                step="any"
                                value={amount}
                                onChange={(event) => setAmount(event.target.value)}
                                data-testid="portal-withdrawals-amount"
                                disabled={submitting}
                            />
                            <label htmlFor="sma-portal-withdrawal-description">
                                {t('withdrawals.descriptionField')}
                            </label>
                            <textarea
                                id="sma-portal-withdrawal-description"
                                value={description}
                                onChange={(event) => setDescription(event.target.value)}
                                data-testid="portal-withdrawals-description"
                                disabled={submitting}
                            />
                            <button type="submit" data-testid="portal-withdrawals-submit" disabled={submitting}>
                                {submitting ? t('withdrawals.submitting') : t('withdrawals.submit')}
                            </button>
                        </form>
                    )}

                    {notice ? (
                        <p role="status" data-testid="portal-withdrawals-notice">{notice}</p>
                    ) : null}
                    {error ? (
                        <p role="alert" data-testid="portal-withdrawals-error">{error}</p>
                    ) : null}

                    <h3>{t('withdrawals.listTitle')}</h3>
                    {current.length === 0
                        ? <EmptyState message={t('withdrawals.empty')} />
                        : (
                            <ul data-testid="portal-withdrawals-current">
                                {current.map((row) => (
                                    <RequestRow
                                        key={row.id}
                                        row={row}
                                        t={t}
                                        locale={i18n.language}
                                        currencySymbol={symbol}
                                    />
                                ))}
                            </ul>
                        )}

                    <h3>{t('withdrawals.archiveTitle')}</h3>
                    {archive.length === 0
                        ? <EmptyState message={t('withdrawals.archiveEmpty')} />
                        : (
                            <ul data-testid="portal-withdrawals-archive">
                                {archive.map((row) => (
                                    <RequestRow
                                        key={row.id}
                                        row={row}
                                        t={t}
                                        locale={i18n.language}
                                        currencySymbol={symbol}
                                    />
                                ))}
                            </ul>
                        )}
                </>
            )}
        </section>
    );
}

export default WithdrawalsScreen;
