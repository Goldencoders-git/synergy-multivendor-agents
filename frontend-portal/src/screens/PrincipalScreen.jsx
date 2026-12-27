/**
 * Principal / Business Manager panel (gap-closure mission).
 *
 * The portal shell renders this screen only when the server resolved the
 * caller's role as `principal` (durable Business Manager binding). Each
 * section loads its own server-scoped collection; the screen renders the
 * payload as received and performs no authorization and no calculation.
 */

import React, { useEffect, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { useResource } from '../hooks/useResource';
import { LoadingState, ErrorState } from '../components/StateBlocks';

function valueOrDash(value) {
    return value === null || value === undefined || value === '' ? '—' : String(value);
}

function SectionHead({ id, title, description }) {
    return (
        <header className="sma-portal-section__head">
            <h2 id={id}>{title}</h2>
            <p>{description}</p>
        </header>
    );
}

function Table({ testId, columns, rows, emptyText }) {
    if (!rows || rows.length === 0) {
        return (
            <p className="sma-portal-state" data-testid={testId + '-empty'}>
                {emptyText}
            </p>
        );
    }

    return (
        <div className="sma-portal-table-wrap">
            <table className="sma-portal-table" data-testid={testId}>
                <thead>
                    <tr>
                        {columns.map((column) => (
                            <th scope="col" key={column.key}>
                                {column.label}
                            </th>
                        ))}
                    </tr>
                </thead>
                <tbody>
                    {rows.map((row, index) => (
                        <tr key={row.id !== undefined ? row.id : 'row-' + index}>
                            {columns.map((column) => (
                                <td key={column.key}>
                                    {column.render ? column.render(row) : valueOrDash(row[column.key])}
                                </td>
                            ))}
                        </tr>
                    ))}
                </tbody>
            </table>
        </div>
    );
}

function Overview({ api, context }) {
    const { t } = useTranslation();
    const resource = useResource(() => api.getPrincipalOverview(), [api]);
    const counts = (resource.status === 'ready' && resource.data && resource.data.counts) || {};

    const cards = [
        { key: 'representatives', label: t('principalPanel.representatives'), value: counts.representatives_total },
        { key: 'marketers', label: t('principalPanel.marketers'), value: counts.marketers_total },
        { key: 'affiliates', label: t('principalPanel.affiliates'), value: counts.affiliates_total },
        { key: 'agreements', label: t('principalPanel.agreements'), value: counts.agreements_total },
        { key: 'customers', label: t('principalPanel.customers'), value: counts.customers_total },
        { key: 'commissions', label: t('principalPanel.commissions'), value: counts.commissions_total },
    ];

    return (
        <section className="sma-portal-section" aria-labelledby="sma-principal-overview-title" data-testid="principal-panel">
            <SectionHead
                id="sma-principal-overview-title"
                title={t('principalPanel.title')}
                description={t('principalPanel.description')}
            />
            {resource.status === 'loading' && <LoadingState />}
            {resource.status === 'error' && <ErrorState error={resource.error} onRetry={resource.retry} />}
            {resource.status === 'ready' && (
                <>
                    <div className="sma-portal-cards" data-testid="principal-cards">
                        {cards.map((card) => (
                            <article className="sma-portal-card" key={card.key} data-testid={'principal-card-' + card.key}>
                                <h3>{card.label}</h3>
                                <p className="sma-portal-card__value">
                                    {typeof card.value === 'number' ? card.value : 0}
                                </p>
                            </article>
                        ))}
                    </div>
                    <div className="sma-portal-panel" data-testid="principal-binding-panel">
                        <h3>{t('dashboard.principalTitle')}</h3>
                        <dl className="sma-portal-defs">
                            <div>
                                <dt>{t('dashboard.principalName')}</dt>
                                <dd>{context && context.principal ? context.principal.label : '—'}</dd>
                            </div>
                            <div>
                                <dt>{t('dashboard.principalMode')}</dt>
                                <dd>
                                    {context && context.principal
                                        ? t('principal.mode.' + context.principal.mode, { defaultValue: context.principal.mode })
                                        : '—'}
                                </dd>
                            </div>
                        </dl>
                    </div>
                    <p className="sma-portal-hint">{t('principalPanel.scopeNote')}</p>
                </>
            )}
        </section>
    );
}

function Subordinates({ api }) {
    const { t } = useTranslation();
    const resource = useResource(() => api.getPrincipalSubordinates(), [api]);
    const columns = [
        { key: 'id', label: t('principalPanel.column.id') },
        { key: 'name', label: t('principalPanel.column.name') },
        { key: 'role', label: t('principalPanel.column.role'), render: (row) => t('role.' + row.role, { defaultValue: row.role }) },
        { key: 'status', label: t('principalPanel.column.status') },
        { key: 'parent_name', label: t('principalPanel.column.parent') },
    ];

    return (
        <section className="sma-portal-section" aria-labelledby="sma-principal-subordinates-title" data-testid="principal-subordinates">
            <SectionHead
                id="sma-principal-subordinates-title"
                title={t('principalPanel.subordinatesTitle')}
                description={t('principalPanel.subordinatesDescription')}
            />
            {resource.status === 'loading' && <LoadingState />}
            {resource.status === 'error' && <ErrorState error={resource.error} onRetry={resource.retry} />}
            {resource.status === 'ready' && (
                <Table
                    testId="principal-subordinates-table"
                    columns={columns}
                    rows={Array.isArray(resource.data) ? resource.data : []}
                    emptyText={t('principalPanel.subordinatesEmpty')}
                />
            )}
        </section>
    );
}

function Agreements({ api }) {
    const { t } = useTranslation();
    const resource = useResource(() => api.getPrincipalAgreements(), [api]);
    const columns = [
        { key: 'id', label: t('principalPanel.column.id') },
        { key: 'category', label: t('principalPanel.column.category') },
        { key: 'party_name', label: t('principalPanel.column.party') },
        { key: 'status', label: t('principalPanel.column.status') },
        { key: 'valid_from', label: t('principalPanel.column.validFrom') },
        { key: 'valid_to', label: t('principalPanel.column.validTo') },
        { key: 'history', label: t('principalPanel.column.history') },
    ];

    return (
        <section className="sma-portal-section" aria-labelledby="sma-principal-agreements-title" data-testid="principal-agreements">
            <SectionHead
                id="sma-principal-agreements-title"
                title={t('principalPanel.agreementsTitle')}
                description={t('principalPanel.agreementsDescription')}
            />
            {resource.status === 'loading' && <LoadingState />}
            {resource.status === 'error' && <ErrorState error={resource.error} onRetry={resource.retry} />}
            {resource.status === 'ready' && (
                <Table
                    testId="principal-agreements-table"
                    columns={columns}
                    rows={Array.isArray(resource.data) ? resource.data : []}
                    emptyText={t('principalPanel.agreementsEmpty')}
                />
            )}
        </section>
    );
}

function Customers({ api }) {
    const { t } = useTranslation();
    const resource = useResource(() => api.getPrincipalCustomers(), [api]);
    const columns = [
        { key: 'name', label: t('principalPanel.column.name') },
        { key: 'email', label: t('principalPanel.column.email') },
        { key: 'phone', label: t('principalPanel.column.phone') },
        { key: 'orders_count', label: t('principalPanel.column.orders') },
        { key: 'last_order_id', label: t('principalPanel.column.lastOrder') },
    ];

    return (
        <section className="sma-portal-section" aria-labelledby="sma-principal-customers-title" data-testid="principal-customers">
            <SectionHead
                id="sma-principal-customers-title"
                title={t('principalPanel.customersTitle')}
                description={t('principalPanel.customersDescription')}
            />
            {resource.status === 'loading' && <LoadingState />}
            {resource.status === 'error' && <ErrorState error={resource.error} onRetry={resource.retry} />}
            {resource.status === 'ready' && (
                <Table
                    testId="principal-customers-table"
                    columns={columns}
                    rows={Array.isArray(resource.data) ? resource.data : []}
                    emptyText={t('principalPanel.customersEmpty')}
                />
            )}
        </section>
    );
}

function Commissions({ api }) {
    const { t } = useTranslation();
    const resource = useResource(() => api.getPrincipalCommissions(), [api]);
    const data = resource.status === 'ready' && resource.data ? resource.data : null;
    const rows = data && Array.isArray(data.items) ? data.items : [];
    const totals = data && data.totals && data.totals.by_status ? Object.entries(data.totals.by_status) : [];
    const columns = [
        { key: 'commission_id', label: t('principalPanel.column.commissionId') },
        { key: 'order_id', label: t('principalPanel.column.orderId') },
        { key: 'order_status', label: t('principalPanel.column.orderStatus') },
        { key: 'party_name', label: t('principalPanel.column.party') },
        { key: 'type', label: t('principalPanel.column.type') },
        { key: 'amount', label: t('principalPanel.column.amount') },
        { key: 'status', label: t('principalPanel.column.status') },
    ];

    return (
        <section className="sma-portal-section" aria-labelledby="sma-principal-commissions-title" data-testid="principal-commissions">
            <SectionHead
                id="sma-principal-commissions-title"
                title={t('principalPanel.commissionsTitle')}
                description={t('principalPanel.commissionsDescription')}
            />
            {resource.status === 'loading' && <LoadingState />}
            {resource.status === 'error' && <ErrorState error={resource.error} onRetry={resource.retry} />}
            {resource.status === 'ready' && (
                <>
                    <div className="sma-portal-panel" data-testid="principal-commission-totals">
                        <h3>{t('principalPanel.totals')}</h3>
                        {totals.length === 0 ? (
                            <p className="sma-portal-hint">{t('principalPanel.totalsEmpty')}</p>
                        ) : (
                            <dl className="sma-portal-defs">
                                {totals.map(([status, total]) => (
                                    <div key={status}>
                                        <dt>{status}</dt>
                                        <dd>
                                            {total.count} · {total.amount}
                                        </dd>
                                    </div>
                                ))}
                            </dl>
                        )}
                    </div>
                    <Table
                        testId="principal-commissions-table"
                        columns={columns}
                        rows={rows}
                        emptyText={t('principalPanel.commissionsEmpty')}
                    />
                </>
            )}
        </section>
    );
}

function Escalations({ api }) {
    const { t } = useTranslation();
    const resource = useResource(() => api.getPrincipalEscalations(), [api]);
    const [subject, setSubject] = useState('');
    const [message, setMessage] = useState('');
    const [busy, setBusy] = useState(false);
    const [feedback, setFeedback] = useState('');
    const [failure, setFailure] = useState('');

    useEffect(() => {
        setFeedback('');
        setFailure('');
    }, []);

    async function submit(event) {
        event.preventDefault();
        setBusy(true);
        setFeedback('');
        setFailure('');
        try {
            await api.submitPrincipalEscalation(subject, message);
            setSubject('');
            setMessage('');
            setFeedback(t('principalPanel.escalationDone'));
            if (resource.retry) {
                resource.retry();
            }
        } catch {
            setFailure(t('principalPanel.escalationError'));
        } finally {
            setBusy(false);
        }
    }

    const columns = [
        { key: 'id', label: t('principalPanel.column.id') },
        { key: 'subject', label: t('principalPanel.column.subject') },
        { key: 'message', label: t('principalPanel.column.message') },
        { key: 'status', label: t('principalPanel.column.status') },
        { key: 'created_at', label: t('principalPanel.column.createdAt') },
        { key: 'resolution', label: t('principalPanel.column.resolution') },
    ];

    return (
        <section className="sma-portal-section" aria-labelledby="sma-principal-escalations-title" data-testid="principal-escalations">
            <SectionHead
                id="sma-principal-escalations-title"
                title={t('principalPanel.escalationsTitle')}
                description={t('principalPanel.escalationsDescription')}
            />
            <form className="sma-portal-panel" onSubmit={submit} data-testid="principal-escalation-form">
                <label htmlFor="principal-escalation-subject">{t('principalPanel.escalationSubject')}</label>
                <input
                    id="principal-escalation-subject"
                    type="text"
                    value={subject}
                    maxLength={191}
                    onChange={(event) => setSubject(event.target.value)}
                    data-testid="principal-escalation-subject"
                    required
                />
                <label htmlFor="principal-escalation-message">{t('principalPanel.escalationMessage')}</label>
                <textarea
                    id="principal-escalation-message"
                    rows={4}
                    value={message}
                    maxLength={2000}
                    onChange={(event) => setMessage(event.target.value)}
                    data-testid="principal-escalation-message"
                    required
                />
                <button type="submit" disabled={busy || !subject.trim() || !message.trim()} data-testid="principal-escalation-submit">
                    {t('principalPanel.escalationSubmit')}
                </button>
                {feedback ? (
                    <p className="sma-portal-hint" role="status" data-testid="principal-escalation-feedback">
                        {feedback}
                    </p>
                ) : null}
                {failure ? (
                    <p className="sma-portal-hint" role="alert" data-testid="principal-escalation-failure">
                        {failure}
                    </p>
                ) : null}
            </form>
            {resource.status === 'loading' && <LoadingState />}
            {resource.status === 'error' && <ErrorState error={resource.error} onRetry={resource.retry} />}
            {resource.status === 'ready' && (
                <Table
                    testId="principal-escalations-table"
                    columns={columns}
                    rows={Array.isArray(resource.data) ? resource.data : []}
                    emptyText={t('principalPanel.escalationsEmpty')}
                />
            )}
        </section>
    );
}

export function PrincipalScreen({ api, context, section }) {
    if (section === 'subordinates') {
        return <Subordinates api={api} />;
    }
    if (section === 'agreements') {
        return <Agreements api={api} />;
    }
    if (section === 'customers') {
        return <Customers api={api} />;
    }
    if (section === 'commissions') {
        return <Commissions api={api} />;
    }
    if (section === 'escalations') {
        return <Escalations api={api} />;
    }

    return <Overview api={api} context={context} />;
}

export default PrincipalScreen;
