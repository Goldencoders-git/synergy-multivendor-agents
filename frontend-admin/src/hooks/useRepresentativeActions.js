/**
 * Shared hook driving the Phase 1 hardened admin-ajax mutations.
 *
 * The React side never re-implements authorization or business rules: it
 * sends the user intent to the already-gated handlers
 * (process_represetative_status / change_representative_verify_status /
 * process_represetative_request_status), consumes only the `status` field
 * of the legacy JSON contract, and invalidates the read queries so the
 * next fetch re-renders from PHP-authoritative data.
 *
 * Nonce contract (REP-AUTH-1): `synergy_rep_admin_nonce_action`, minted
 * server-side and delivered through wp_localize_script — never hardcoded,
 * never fabricated client-side.
 */

import { useCallback, useState } from 'react';
import { useDispatch } from 'react-redux';
import { useSnackbar } from 'notistack';
import { useTranslation } from 'react-i18next';
import { postAdminAjax } from '@api/client';
import { appConfig } from '@utils/config-runtime';
import { smaAdminApi } from '@api/rtk/smaAdminApi';

const ALLOWED_STATUS_VALUES = ['approved', 'rejected', 'submitted'];

/**
 * @returns {{
 *  busy: boolean,
 *  toggleSelling: (userId:number)=>Promise<Object|undefined>,
 *  setVerificationStatus: (userId:number, status:string, kind:'personal'|'address')=>Promise<Object|undefined>,
 *  toggleDocsApprove: (userId:number)=>Promise<Object|undefined>,
 * }}
 */
export function useRepresentativeActions() {
    const dispatch = useDispatch();
    const { enqueueSnackbar } = useSnackbar();
    const { t } = useTranslation();
    const [busy, setBusy] = useState(false);

    const invalidateReads = useCallback(() => {
        dispatch(
            smaAdminApi.util.invalidateTags(['Representatives', 'Representative', 'Dashboard'])
        );
    }, [dispatch]);

    const toggleSelling = useCallback(
        async (userId) => {
            setBusy(true);
            try {
                const payload = await postAdminAjax(appConfig.get(), {
                    action: 'process_represetative_status',
                    nonce: nonceFor(), // repAdminNonce of the localize layer
                    data: Number(userId),
                });
                invalidateReads();
                if (payload.status === 'verify') {
                    enqueueSnackbar(payload.message || t('app.common.error'), { variant: 'warning' });
                } else {
                    enqueueSnackbar(payload.message || t('app.common.savedSuccessfully'), { variant: 'success' });
                }
                return payload;
            } catch (error) {
                enqueueSnackbar(error.message || t('app.common.error'), { variant: 'error' });
                return undefined;
            } finally {
                setBusy(false);
            }
        },
        [enqueueSnackbar, invalidateReads, t]
    );

    const setVerificationStatus = useCallback(
        async (userId, status, kind = 'address') => {
            if (!ALLOWED_STATUS_VALUES.includes(String(status))) {
                enqueueSnackbar(t('app.common.invalidSave') || t('app.common.error'), { variant: 'error' });
                return undefined;
            }
            setBusy(true);
            try {
                const payload = await postAdminAjax(appConfig.get(), {
                    action: 'change_representative_verify_status',
                    // Contract: this handler reads the gate nonce from within
                    // the data[] array ($_POST['data']['nonce']) plus the
                    // whitelisted id/status/type keys.
                    'data[nonce]': nonceFor(),
                    'data[id]': String(Number(userId)),
                    'data[status]': String(status),
                    'data[type]': String(kind),
                });
                invalidateReads();
                enqueueSnackbar(t('app.common.savedSuccessfully'), { variant: 'success' });
                return payload;
            } catch (error) {
                enqueueSnackbar(error.message || t('app.common.error'), { variant: 'error' });
                return undefined;
            } finally {
                setBusy(false);
            }
        },
        [enqueueSnackbar, invalidateReads, t]
    );

    const toggleDocsApprove = useCallback(
        async (userId) => {
            setBusy(true);
            try {
                const payload = await postAdminAjax(appConfig.get(), {
                    action: 'process_represetative_request_status',
                    nonce: nonceFor(),
                    data: Number(userId),
                });
                invalidateReads();
                enqueueSnackbar(t('app.common.savedSuccessfully'), { variant: 'success' });
                return payload;
            } catch (error) {
                enqueueSnackbar(error.message || t('app.common.error'), { variant: 'error' });
                return undefined;
            } finally {
                setBusy(false);
            }
        },
        [enqueueSnackbar, invalidateReads, t]
    );

    return { busy, toggleSelling, setVerificationStatus, toggleDocsApprove };
}

/** The rep-admin nonce is injected next to the base config at enqueue time. */
function nonceFor() {
    const config = appConfig.get();
    return config.repAdminNonce || config.wpRestNonce || '';
}
