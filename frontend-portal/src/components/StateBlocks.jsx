/**
 * Shared state blocks (Phase 8.2).
 *
 * Pure presentational components: loading, error (with retry), denied and
 * empty. Accessibility: the loading block is an aria-busy status region,
 * the error/denied blocks are assertive alerts. No data, no authorization
 * logic.
 */

import React from 'react';
import { useTranslation } from 'react-i18next';
import { errorMessageKey } from '../utils/format';

/** @returns {JSX.Element} Loading indicator. */
export function LoadingState() {
    const { t } = useTranslation();

    return (
        <p className="sma-portal-state" role="status" aria-busy="true" data-testid="portal-loading">
            {t('state.loading')}
        </p>
    );
}

/**
 * @param {{error: Error|null, onRetry: Function}} props
 * @returns {JSX.Element} Error block with a retry action.
 */
export function ErrorState({ error, onRetry }) {
    const { t } = useTranslation();

    return (
        <div className="sma-portal-state sma-portal-state--error" role="alert" data-testid="portal-error">
            <p>{t(errorMessageKey(error))}</p>
            <button type="button" className="sma-portal-button" onClick={onRetry} data-testid="portal-retry">
                {t('state.retry')}
            </button>
        </div>
    );
}

/**
 * Terminal denial panel: retrying cannot help, so no retry action is
 * offered.
 *
 * @returns {JSX.Element} Denied block.
 */
export function DeniedState() {
    const { t } = useTranslation();

    return (
        <div className="sma-portal-state sma-portal-state--error" role="alert" data-testid="portal-denied">
            <p>{t('state.errorDenied')}</p>
        </div>
    );
}

/**
 * @param {{message: string}} props
 * @returns {JSX.Element} Empty block.
 */
export function EmptyState({ message }) {
    return (
        <p className="sma-portal-state" data-testid="portal-empty">
            {message}
        </p>
    );
}
