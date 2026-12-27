/**
 * Overview screen (Phase 8.2).
 *
 * Counts only, taken from the already-authorized `/portal/context`
 * payload: agreements (and how many are active) plus the role-specific
 * figure — supervised Marketers for a Representative, own attributed
 * orders for an Online Marketer.
 *
 * No balances, payouts or settlement data exist anywhere in this portal.
 * The narrow order/commission columns live on the Orders screen and are
 * limited to the fields the owner authorized for an Online Marketer.
 */

import React from 'react';
import { useTranslation } from 'react-i18next';

/**
 * @param {*} value Raw count from the server.
 * @returns {number} Safe non-negative integer.
 */
function count(value) {
    return typeof value === 'number' && Number.isFinite(value) && value >= 0 ? value : 0;
}

/**
 * @param {{context: Object}} props
 * @returns {JSX.Element} Overview section.
 */
export function DashboardScreen({ context }) {
    const { t } = useTranslation();
    const counts = context && context.counts ? context.counts : {};
    const role = context && typeof context.role === 'string' ? context.role : '';
    const principal = context && context.principal ? context.principal : null;

    const cards = [
        {
            key: 'agreements',
            label: t('dashboard.agreements'),
            value: count(counts.agreements_total),
            meta: t('dashboard.agreementsActive', { active: count(counts.agreements_active) }),
        },
    ];

    if (role === 'marketer') {
        cards.push({
            key: 'orders',
            label: t('dashboard.orders'),
            value: count(counts.orders_total),
            meta: t('dashboard.ordersNote'),
        });
    } else {
        cards.push({
            key: 'supervision',
            label: t('dashboard.supervision'),
            value: count(counts.supervision_total),
            meta: t('dashboard.supervisionNote'),
        });
    }

    return (
        <section className="sma-portal-section" aria-labelledby="sma-portal-dashboard-title" data-testid="portal-dashboard">
            <header className="sma-portal-section__head">
                <h2 id="sma-portal-dashboard-title">{t('dashboard.title')}</h2>
                <p>{t('dashboard.description')}</p>
            </header>

            <div className="sma-portal-cards">
                {cards.map((card) => (
                    <article className="sma-portal-card" key={card.key} data-testid={'portal-card-' + card.key}>
                        <h3>{card.label}</h3>
                        <p className="sma-portal-card__value">{card.value}</p>
                        <p className="sma-portal-card__meta">{card.meta}</p>
                    </article>
                ))}
            </div>

            {principal && (
                <div className="sma-portal-panel" data-testid="portal-principal-panel">
                    <h3>{t('dashboard.principalTitle')}</h3>
                    <dl className="sma-portal-defs">
                        <div>
                            <dt>{t('dashboard.principalName')}</dt>
                            <dd>{principal.label || t('common.notAvailable')}</dd>
                        </div>
                        <div>
                            <dt>{t('dashboard.principalMode')}</dt>
                            <dd>{t('principal.mode.' + principal.mode, { defaultValue: principal.mode })}</dd>
                        </div>
                    </dl>
                </div>
            )}

            <p className="sma-portal-hint">{t('dashboard.hint')}</p>
        </section>
    );
}

export default DashboardScreen;
