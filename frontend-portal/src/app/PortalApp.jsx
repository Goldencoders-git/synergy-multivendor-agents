/**
 * Portal shell (Phase 8.2).
 *
 * The shell is CONTEXT-DRIVEN: it first reads `/portal/context`
 * (identity, Principal reference, allowed sections and counts) and then
 * renders only the sections the server reports for this identity.
 * Navigation is PURELY presentational — the server re-authorizes every
 * request, so hiding or showing a section is never a security control.
 *
 * States: loading → ready | error. A closed denial (403) is shown as a
 * terminal "denied" panel without a misleading retry.
 */

import React, { useEffect, useMemo, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { ERROR_SHAPE, createPortalApi } from '../api';
import { getPortalConfig } from '../config';
import { isRtlLanguage } from '../i18n';
import { LanguageToggle } from '../components/LanguageToggle';
import { LoadingState, ErrorState, DeniedState } from '../components/StateBlocks';
import { DashboardScreen } from '../screens/DashboardScreen';
import { AgreementsScreen } from '../screens/AgreementsScreen';
import { SupervisionScreen } from '../screens/SupervisionScreen';
import { VerificationScreen } from '../screens/VerificationScreen';
import { OrdersScreen } from '../screens/OrdersScreen';
import { FinancialsScreen } from '../screens/FinancialsScreen';
import { WithdrawalsScreen } from '../screens/WithdrawalsScreen';
import { NotificationsScreen } from '../screens/NotificationsScreen';
import { LegacyScreen } from '../screens/LegacyScreen';
import { HelpScreen } from '../screens/HelpScreen';
import { PrincipalScreen } from '../screens/PrincipalScreen';

const DEFAULT_SECTIONS = ['dashboard'];

/**
 * @param {{config?: Object}} props
 * @returns {JSX.Element} Full portal shell.
 */
export function PortalApp({ config }) {
    const { t, i18n } = useTranslation();
    // Old retired withdrawal URLs redirect here with ?section=withdrawals.
    // The requested section is accepted only when the server lists it.
    const [section, setSection] = useState(() => {
        if (typeof window === 'undefined') {
            return '';
        }
        try {
            return new URLSearchParams(window.location.search).get('section') || '';
        } catch (error) {
            void error;
            return '';
        }
    });
    const [attempt, setAttempt] = useState(0);
    const [state, setState] = useState({ status: 'loading', context: null, error: null });

    const runtime = useMemo(() => config || getPortalConfig(), [config]);
    const api = useMemo(() => createPortalApi(runtime), [runtime]);
    const language = i18n.language === 'en' ? 'en' : 'fa';
    const direction = isRtlLanguage(language) ? 'rtl' : 'ltr';

    useEffect(() => {
        let cancelled = false;
        setState({ status: 'loading', context: null, error: null });

        Promise.resolve()
            .then(api.getContext)
            .then((context) => {
                if (!cancelled) {
                    setState({ status: 'ready', context, error: null });
                }
            })
            .catch((error) => {
                if (!cancelled) {
                    setState({ status: 'error', context: null, error });
                }
            });

        return () => {
            cancelled = true;
        };
    }, [api, attempt]);

    const context = state.context;
    const sections = useMemo(() => {
        const listed = context && Array.isArray(context.sections) ? context.sections : [];
        return listed.length > 0 ? listed : DEFAULT_SECTIONS;
    }, [context]);

    useEffect(() => {
        // Wait for the server context before correcting the section, so an
        // initial ?section=withdrawals (from a retired URL redirect) is kept
        // when the server lists it.
        if (state.status !== 'ready') {
            return;
        }
        if (sections.indexOf(section) === -1) {
            setSection(sections[0] || 'dashboard');
        }
    }, [state.status, sections, section]);

    function roleLabel(role) {
        if (typeof role !== 'string' || role === '') {
            return t('common.notAvailable');
        }

        return t('role.' + role, { defaultValue: role });
    }

    return (
        <div className="sma-portal" dir={direction} lang={language} data-testid="portal-shell">
            <header className="sma-portal__header">
                <div className="sma-portal__titles">
                    <h1>{t('app.title')}</h1>
                    {context && context.principal ? (
                        <p data-testid="portal-principal">
                            {t('app.principal')}:{' '}
                            <strong>{context.principal.label || t('common.notAvailable')}</strong>
                            {' · '}
                            <span data-testid="portal-role">{roleLabel(context.role)}</span>
                        </p>
                    ) : (
                        <p>{t('app.subtitle')}</p>
                    )}
                </div>
                <LanguageToggle language={language} onLanguageChange={(next) => i18n.changeLanguage(next)} />
            </header>

            {state.status === 'loading' && <LoadingState />}

            {state.status === 'error'
                && state.error
                && state.error.errorShape === ERROR_SHAPE.DENIED && <DeniedState />}

            {state.status === 'error'
                && state.error
                && state.error.errorShape !== ERROR_SHAPE.DENIED && (
                    <ErrorState error={state.error} onRetry={() => setAttempt((value) => value + 1)} />
                )}

            {state.status === 'ready' && context && (
                <>
                    <nav className="sma-portal__nav" aria-label={t('nav.label')} data-testid="portal-nav">
                        {sections.map((item) => (
                            <button
                                key={item}
                                type="button"
                                className={
                                    'sma-portal__nav-item' + (section === item ? ' is-active' : '')
                                }
                                aria-current={section === item ? 'page' : undefined}
                                onClick={() => setSection(item)}
                                data-testid={'portal-nav-' + item}
                            >
                                {t('nav.' + item)}
                            </button>
                        ))}
                    </nav>

                    <div className="sma-portal__body" aria-live="polite">
                        {context.role === 'principal' && section !== 'help' && (
                            <PrincipalScreen api={api} context={context} section={section} />
                        )}
                        {context.role !== 'principal' && section === 'dashboard' && <DashboardScreen context={context} />}
                        {context.role !== 'principal' && section === 'agreements' && <AgreementsScreen api={api} />}
                        {context.role !== 'principal' && section === 'supervision' && <SupervisionScreen api={api} />}
                        {context.role !== 'principal' && section === 'verification' && <VerificationScreen api={api} />}
                        {context.role !== 'principal' && section === 'orders' && (
                            <OrdersScreen api={api} currencySymbol={runtime.currencySymbol} />
                        )}
                        {context.role !== 'principal' && section === 'financials' && (
                            <FinancialsScreen api={api} currencySymbol={runtime.currencySymbol} />
                        )}
                        {context.role !== 'principal' && section === 'withdrawals' && (
                            <WithdrawalsScreen api={api} currencySymbol={runtime.currencySymbol} />
                        )}
                        {context.role !== 'principal' && section === 'notifications' && <NotificationsScreen api={api} />}
                        {context.role !== 'principal' && section === 'legacy' && <LegacyScreen context={context} />}
                        {section === 'help' && (
                            <HelpScreen api={api} language={language} onNavigate={setSection} />
                        )}
                    </div>
                </>
            )}
        </div>
    );
}

export default PortalApp;
