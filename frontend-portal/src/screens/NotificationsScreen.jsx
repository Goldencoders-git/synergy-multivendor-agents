/**
 * Notifications screen (Phase 8.5 route; Phase 9 durable model).
 *
 * The participant sees only the server-authorized durable inbox for their
 * resolved Principal: read, mark-all-read, interactive actions and their own
 * preference layer. Every action is re-authorized server-side; the client
 * never decides visibility, and mandatory policy always wins.
 */

import React, { useCallback, useMemo, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { ERROR_SHAPE } from '../api';
import { useResource } from '../hooks/useResource';
import { LoadingState, ErrorState, EmptyState, DeniedState } from '../components/StateBlocks';

/**
 * @param {{api: Object}} props Portal API facade.
 * @returns {JSX.Element} Notifications section.
 */
export function NotificationsScreen({ api }) {
    const { t, i18n } = useTranslation();
    const [unreadOnly, setUnreadOnly] = useState(false);
    const [search, setSearch] = useState('');
    const [refreshKey, setRefreshKey] = useState(0);
    const [busyId, setBusyId] = useState(0);
    const [notice, setNotice] = useState('');
    const [prefBusy, setPrefBusy] = useState(false);

    const language = i18n.language === 'fa' ? 'fa' : 'en';

    const resource = useResource(
        () => api.getNotifications({ unread_only: unreadOnly, search }),
        [api, unreadOnly, search, refreshKey]
    );
    const preferences = useResource(() => api.getNotificationPreferences(), [api, refreshKey]);

    const refresh = useCallback(() => setRefreshKey((value) => value + 1), []);

    const payload = resource.data && typeof resource.data === 'object' ? resource.data : {};
    const items = Array.isArray(payload.items) ? payload.items : [];
    const unread = Number(payload.unread || 0);

    const prefRows = useMemo(() => {
        const data = preferences.data && typeof preferences.data === 'object' ? preferences.data : {};
        const rows = Array.isArray(data.preferences) ? data.preferences.slice() : [];
        if (!rows.some((row) => row.category_key === '*' && row.channel === '*')) {
            rows.unshift({ category_key: '*', channel: '*', enabled: 1, mandatory: 0, synthetic: true });
        }
        return rows.filter((row) => row.channel === '*' || row.channel === 'in_app' || row.channel === 'email');
    }, [preferences.data]);

    const runAction = useCallback(
        async (item, actionKey) => {
            setNotice('');
            setBusyId(Number(item.notification.id));
            try {
                const result = await api.executeNotificationAction(
                    item.notification.id,
                    actionKey,
                    item.notification.id + ':' + actionKey
                );
                if (result && result.status === 'navigated' && typeof result.target === 'string' && result.target) {
                    if (/^(https?:\/\/|\/)/.test(result.target)) {
                        window.location.assign(result.target);
                        return;
                    }
                    setNotice(result.target);
                } else if (result && result.status === 'denied') {
                    setNotice(t('notifications.actionDenied'));
                } else {
                    setNotice(t('notifications.actionDone'));
                    refresh();
                }
            } catch (actionError) {
                setNotice(actionError && actionError.errorShape === ERROR_SHAPE.DENIED
                    ? t('state.errorPermission')
                    : t('state.error'));
            } finally {
                setBusyId(0);
            }
        },
        [api, refresh, t]
    );

    const markRead = useCallback(
        async (item) => {
            setBusyId(Number(item.notification.id));
            try {
                await api.markNotificationRead(item.notification.id);
                refresh();
            } catch (error) {
                setNotice(error && error.message ? error.message : t('state.error'));
            } finally {
                setBusyId(0);
            }
        },
        [api, refresh, t]
    );

    const markAll = useCallback(async () => {
        setPrefBusy(true);
        try {
            await api.markAllNotificationsRead();
            refresh();
        } catch (error) {
            setNotice(error && error.message ? error.message : t('state.error'));
        } finally {
            setPrefBusy(false);
        }
    }, [api, refresh, t]);

    const togglePreference = useCallback(
        async (row, enabled) => {
            setPrefBusy(true);
            setNotice('');
            try {
                await api.updateNotificationPreferences({
                    category_key: row.category_key || '*',
                    channel: row.channel || '*',
                    enabled: enabled ? 1 : 0,
                });
                refresh();
            } catch {
                setNotice(t('notifications.preferenceRefused'));
            } finally {
                setPrefBusy(false);
            }
        },
        [api, refresh, t]
    );

    const localized = (notification, field) => {
        const en = notification[field + '_en'] || '';
        const fa = notification[field + '_fa'] || '';
        return language === 'fa' ? (fa || en) : (en || fa);
    };

    return (
        <section
            className="sma-portal__section"
            aria-labelledby="sma-notifications-title"
            data-testid="notifications-screen"
        >
            <div className="sma-portal-section__head">
                <h2 id="sma-notifications-title">{t('notifications.title')}</h2>
                <p>{t('notifications.description')}</p>
            </div>

            {resource.status === 'loading' && <LoadingState />}

            {resource.status === 'error'
                && resource.error
                && resource.error.errorShape === ERROR_SHAPE.DENIED && <DeniedState />}

            {resource.status === 'error'
                && resource.error
                && resource.error.errorShape !== ERROR_SHAPE.DENIED && (
                    <ErrorState error={resource.error} onRetry={resource.retry} />
                )}

            {resource.status === 'ready' && (
                <>
                    <div className="sma-notifications-toolbar">
                        <label className="sma-notifications-filter">
                            <input
                                type="checkbox"
                                checked={unreadOnly}
                                onChange={(event) => setUnreadOnly(event.target.checked)}
                            />
                            {t('notifications.unreadOnly')}
                        </label>
                        <input
                            type="search"
                            className="sma-notifications-search"
                            value={search}
                            placeholder={t('notifications.search')}
                            onChange={(event) => setSearch(event.target.value)}
                            aria-label={t('notifications.search')}
                        />
                        <span className="sma-notifications-count" data-testid="notifications-unread">
                            {t('notifications.unreadCount', { count: unread })}
                        </span>
                        <button
                            type="button"
                            className="sma-portal-button sma-portal-button--ghost"
                            onClick={markAll}
                            disabled={prefBusy || unread === 0}
                            data-testid="notifications-mark-all"
                        >
                            {t('notifications.markAllRead')}
                        </button>
                    </div>

                    {notice ? (
                        <p className="sma-portal__note" role="status" data-testid="notifications-notice">
                            {notice}
                        </p>
                    ) : null}

                    {items.length === 0 ? (
                        <EmptyState message={t('notifications.empty')} />
                    ) : (
                        <ul className="sma-notifications-list" data-testid="notifications-list">
                            {items.map((item) => {
                                const notification = item.notification || {};
                                const recipient = item.recipient || {};
                                const actions = Array.isArray(item.actions) ? item.actions : [];
                                const busy = busyId === Number(notification.id);
                                return (
                                    <li
                                        key={notification.id}
                                        className={'sma-notification' + (recipient.read ? '' : ' is-unread')}
                                        data-testid={'notification-' + notification.id}
                                    >
                                        <div className="sma-notification__head">
                                            <h3>{localized(notification, 'title')}</h3>
                                            {!recipient.read && (
                                                <span className="sma-notification__badge">{t('notifications.unread')}</span>
                                            )}
                                        </div>
                                        <p className="sma-notification__body">{localized(notification, 'body')}</p>
                                        <dl className="sma-notification__meta">
                                            <div>
                                                <dt>{t('notifications.category')}</dt>
                                                <dd>{t('category_notification.' + notification.category_key, { defaultValue: notification.category_key })}</dd>
                                            </div>
                                            <div>
                                                <dt>{t('notifications.importance')}</dt>
                                                <dd>{t('importance_notification.' + notification.importance_key, { defaultValue: notification.importance_key })}</dd>
                                            </div>
                                            <div>
                                                <dt>{t('notifications.created')}</dt>
                                                <dd>{notification.created_at}</dd>
                                            </div>
                                        </dl>
                                        <div className="sma-notification__actions">
                                            {!recipient.read && (
                                                <button
                                                    type="button"
                                                    className="sma-portal-button sma-portal-button--ghost"
                                                    onClick={() => markRead(item)}
                                                    disabled={busy}
                                                >
                                                    {t('notifications.markRead')}
                                                </button>
                                            )}
                                            {actions.map((action) => (
                                                <button
                                                    key={action.action_key}
                                                    type="button"
                                                    className="sma-portal-button"
                                                    onClick={() => runAction(item, action.action_key)}
                                                    disabled={busy}
                                                    data-testid={'notification-action-' + action.action_key}
                                                >
                                                    {language === 'fa'
                                                        ? (action.label_fa || action.label_en || action.action_key)
                                                        : (action.label_en || action.label_fa || action.action_key)}
                                                </button>
                                            ))}
                                        </div>
                                    </li>
                                );
                            })}
                        </ul>
                    )}

                    <div className="sma-portal-panel" data-testid="notifications-preferences">
                        <h3>{t('notifications.preferencesTitle')}</h3>
                        <p>{t('notifications.preferencesNote')}</p>
                        {preferences.status === 'loading' && <LoadingState />}
                        {preferences.status === 'ready' && (
                            <ul className="sma-notifications-preferences">
                                {prefRows.map((row) => {
                                    const key = (row.category_key || '*') + '|' + (row.channel || '*');
                                    return (
                                        <li key={key}>
                                            <label>
                                                <input
                                                    type="checkbox"
                                                    checked={Boolean(row.enabled)}
                                                    disabled={prefBusy}
                                                    onChange={(event) => togglePreference(row, event.target.checked)}
                                                />
                                                {t('notifications.preferenceLabel', {
                                                    category: row.category_key === '*'
                                                        ? t('notifications.allCategories')
                                                        : t('category_notification.' + row.category_key, { defaultValue: row.category_key }),
                                                    channel: row.channel === '*'
                                                        ? t('notifications.allChannels')
                                                        : t('notifications.channel_' + row.channel, { defaultValue: row.channel }),
                                                })}
                                                {row.mandatory ? ' — ' + t('notifications.mandatory') : ''}
                                            </label>
                                        </li>
                                    );
                                })}
                            </ul>
                        )}
                    </div>
                </>
            )}
        </section>
    );
}

export default NotificationsScreen;
