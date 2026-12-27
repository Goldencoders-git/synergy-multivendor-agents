/**
 * ConfirmDialog — the single confirmation surface for destructive /
 * financial actions. Always states the target + the action + the effect;
 * a busy flag prevents accidental duplicate submissions.
 */

import React from 'react';
import { useTranslation } from 'react-i18next';
import Dialog from '@mui/material/Dialog';
import DialogActions from '@mui/material/DialogActions';
import DialogContent from '@mui/material/DialogContent';
import DialogContentText from '@mui/material/DialogContentText';
import DialogTitle from '@mui/material/DialogTitle';
import Button from '@mui/material/Button';
import CircularProgress from '@mui/material/CircularProgress';

/**
 * @param {Boolean} open
 * @param {String}  title
 * @param {String}  message       Explains the exact target and effect.
 * @param {Function} onConfirm
 * @param {Function} onClose
 * @param {Boolean} [busy]        When true the confirm button locks.
 * @param {String}  [confirmLabel]
 * @param {Boolean} [confirmDisabled] Extra confirm lock (e.g. a required
 *                                     reason field is still empty).
 * @param {React.ReactNode} [children] Optional form content rendered under
 *                                     the message (e.g. the products edit
 *                                     fields — phase-3.1 D-3 fix; the dialog
 *                                     always remained message-only before).
 */
export function ConfirmDialog({ open, title, message, onConfirm, onClose, busy = false, confirmLabel, confirmTestId, confirmDisabled = false, children }) {
    const { t } = useTranslation();
    return (
        <Dialog
            open={Boolean(open)}
            onClose={busy ? undefined : onClose}
            aria-labelledby="confirm-dialog-title"
            maxWidth="sm"
            fullWidth
        >
            <DialogTitle id="confirm-dialog-title">{title}</DialogTitle>
            <DialogContent>
                <DialogContentText>{message}</DialogContentText>
                {children}
            </DialogContent>
            <DialogActions>
                <Button onClick={onClose} disabled={busy}>
                    {t('app.common.cancel')}
                </Button>
                <Button
                    onClick={onConfirm}
                    color="primary"
                    variant="contained"
                    disabled={busy || confirmDisabled}
                    data-testid={confirmTestId || undefined}
                    startIcon={busy ? <CircularProgress size={16} color="inherit" /> : null}
                >
                    {busy ? t('app.common.loading') : (confirmLabel || t('app.common.confirm'))}
                </Button>
            </DialogActions>
        </Dialog>
    );
}
