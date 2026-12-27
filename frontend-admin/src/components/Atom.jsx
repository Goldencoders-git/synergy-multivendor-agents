/**
 * Shared presentation atoms: chips, money/date cells, empty & error states.
 * View-only: these never transform, compute, or fetch financial values.
 */

import React from 'react';
import { useTranslation } from 'react-i18next';
import Chip from '@mui/material/Chip';
import Box from '@mui/material/Box';
import Typography from '@mui/material/Typography';
import Button from '@mui/material/Button';
import Skeleton from '@mui/material/Skeleton';
import WarningAmberRoundedIcon from '@mui/icons-material/WarningAmberRounded';
import {
    formatMoney,
    formatNumber,
    formatJalaliDate,
    withdrawStatusKey,
    verificationStatusKey,
    WITHDRAW_STATUS,
    VERIFICATION_STATUS,
} from '@utils/format';

const TONE_MAP = {
    success: 'success',
    error: 'error',
    warning: 'warning',
    info: 'info',
    neutral: 'default',
};

export function StatusChip({ tone = 'neutral', label }) {
    return <Chip size="small" label={label} color={TONE_MAP[tone] || 'default'} variant="outlined" />;
}

export function WithdrawStatusChip({ status }) {
    const { t } = useTranslation();
    const key = withdrawStatusKey(status);
    if (key === null) {
        return <StatusChip tone="neutral" label="—" />;
    }
    const entry = WITHDRAW_STATUS[key];
    return <StatusChip tone={entry.tone} label={t(entry.label)} />;
}

export function VerificationStatusChip({ status, verifiedAll }) {
    const { t } = useTranslation();
    if (typeof verifiedAll === 'boolean') {
        return <StatusChip tone={verifiedAll ? 'success' : 'error'} label={t(verifiedAll ? 'app.docsStatus.verified' : 'app.docsStatus.notVerified')} />;
    }
    const key = verificationStatusKey(status);
    if (key === null) {
        return <StatusChip tone="neutral" label={t('app.representatives.notVerifiedYet')} />;
    }
    const entry = VERIFICATION_STATUS[key];
    return <StatusChip tone={entry.tone} label={t(entry.label)} />;
}

export function SellingChip({ selling }) {
    const { t } = useTranslation();
    return <StatusChip tone={selling ? 'success' : 'error'} label={t(selling ? 'app.common.active' : 'app.common.inactive')} />;
}

export function Money({ value }) {
    return <span>{formatNumber(value)}</span>;
}

export function JalaliDate({ date }) {
    return <span>{formatJalaliDate(date)}</span>;
}

export function EmptyState({ message, hint }) {
    const { t } = useTranslation();
    return (
        <Box sx={{ py: 8, textAlign: 'center' }}>
            <Typography variant="subtitle1" color="text.secondary">
                {message || t('app.common.noItems')}
            </Typography>
            {hint ? (
                <Typography variant="body2" color="text.disabled" sx={{ mt: 1 }}>
                    {hint}
                </Typography>
            ) : null}
        </Box>
    );
}

export function ErrorState({ error, onRetry, retryLabel }) {
    const { t } = useTranslation();
    const isSession = error && error.status === 401;
    const isPermission = error && (error.status === 403 || error.shape === 'permission');
    /* A 401 is always the re-login guidance, even when WordPress supplies an
     * English server message ("You must be logged in."). The session state is
     * a security contract, not a transport detail. */
    /* The commercial controllers answer a disabled module with one English
     * server sentence ("Commercial module unavailable."). The state is a
     * product fact the operator can act on, so it is presented in the
     * interface language with the reason and the next step — it is not a
     * generic failure and it is not hidden. */
    const moduleUnavailable = error && /commercial module unavailable/i.test(String(error.message || ''));
    const message = isSession
        ? t('app.common.sessionExpired')
        : moduleUnavailable
          ? t('app.common.moduleUnavailable')
          : (error && error.message) ||
            (isPermission ? t('app.common.insufficientPermissions') :
                t('app.common.error'));

    return (
        <Box
            sx={{
                py: 6,
                px: 3,
                display: 'flex',
                flexDirection: 'column',
                alignItems: 'center',
                gap: 2,
                border: '1px dashed',
                borderColor: 'divider',
                borderRadius: 2,
            }}
        >
            <WarningAmberRoundedIcon color="warning" sx={{ fontSize: 40 }} />
            <Typography variant="subtitle1" color="text.secondary" align="center">
                {message}
            </Typography>
            {moduleUnavailable ? (
                <Typography variant="body2" color="text.secondary" align="center">
                    {t('app.common.moduleUnavailableHint')}
                </Typography>
            ) : null}
            {onRetry ? (
                <Button variant="outlined" size="small" onClick={onRetry}>
                    {retryLabel || t('app.common.retry')}
                </Button>
            ) : null}
        </Box>
    );
}

export function TableSkeleton({ rows = 8 }) {
    return (
        <Box sx={{ p: 2 }} role="status" aria-live="polite" aria-label="loading">
            {Array.from({ length: rows }).map((_, index) => (
                <Skeleton key={index} height={40} sx={{ my: 1 }} />
            ))}
        </Box>
    );
}

export function MoneyHeaderCell({ value, variant = 'subtitle2' }) {
    return <Typography variant={variant}>{formatMoney(value)}</Typography>;
}
