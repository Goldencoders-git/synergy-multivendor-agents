/**
 * Principal context (Phase 8.2; P-04…P-07).
 *
 * The switcher is a convenience over a server-owned decision: it lists only
 * the Principals the signed-in Administrator is explicitly associated with
 * (`GET /principals`), and it VALIDATES every selection through
 * `POST /principals/context` before treating it as active. Selecting a
 * Principal never grants anything — a stale, revoked or forged key is
 * rejected by the server and cleared here.
 *
 * There is no implicit association: an Administrator with no association
 * sees no Principals. A Principal with zero Administrators (only the P0 can
 * be in that state) is offered through the explicit `claim` action, which
 * is audited and never automatic.
 */

import React from 'react';
import { useDispatch } from 'react-redux';

import { appConfig } from '@utils/config-runtime';
import { extractErrorMessage } from '@api/errorMessage';
import {
    smaAdminApi,
    useListPrincipalsQuery,
    useValidatePrincipalContextMutation,
    useClaimPrincipalMutation,
} from '@api/rtk/smaAdminApi';

const PrincipalContext = React.createContext(null);

/**
 * Provides the authorized Principal list + the validated selection.
 *
 * @param {{children: React.ReactNode}} props
 */
export function PrincipalProvider({ children }) {
    const dispatch = useDispatch();
    const query = useListPrincipalsQuery();
    const [validatePrincipal] = useValidatePrincipalContextMutation();
    const [claimPrincipal] = useClaimPrincipalMutation();

    const [selectedKey, setSelectedKey] = React.useState('');
    const [validatedPrincipal, setValidatedPrincipal] = React.useState(null);
    const [error, setError] = React.useState('');
    const [pending, setPending] = React.useState(false);
    const requestRef = React.useRef(0);

    const principals = React.useMemo(
        () => (query.data && Array.isArray(query.data.items) ? query.data.items : []),
        [query.data]
    );
    const claimable = React.useMemo(
        () => (query.data && Array.isArray(query.data.claimable) ? query.data.claimable : []),
        [query.data]
    );

    // Never leave a context in the module-level transport holder after the
    // app unmounts (keeps test/BFCache state from leaking across mounts).
    React.useEffect(
        () => () => {
            appConfig.setPrincipal('');
        },
        []
    );

    /**
     * Validate + activate one Principal on the SERVER before using it.
     *
     * @param {String} key Official Principal wire key; '' clears the context.
     * @returns {Promise<Boolean>} true only when the server accepted it.
     */
    const selectPrincipal = React.useCallback(
        async (key) => {
            const requestId = requestRef.current + 1;
            requestRef.current = requestId;

            if (!key) {
                appConfig.setPrincipal('');
                setSelectedKey('');
                setValidatedPrincipal(null);
                setError('');
                return false;
            }

            setPending(true);
            setError('');
            try {
                const response = await validatePrincipal({ principal: key }).unwrap();
                if (requestRef.current !== requestId) {
                    return false; // a newer selection superseded this one
                }
                const authoritative = response && response.principal;
                if (!authoritative || authoritative.key !== key) {
                    throw new Error('principal_mismatch');
                }
                appConfig.setPrincipal(authoritative.key);
                setSelectedKey(authoritative.key);
                setValidatedPrincipal(authoritative);
                dispatch(smaAdminApi.util.invalidateTags(['Principals']));
                return true;
            } catch (caught) {
                if (requestRef.current !== requestId) {
                    return false;
                }
                appConfig.setPrincipal('');
                setSelectedKey('');
                setValidatedPrincipal(null);
                setError(extractErrorMessage(caught, ''));
                return false;
            } finally {
                if (requestRef.current === requestId) {
                    setPending(false);
                }
            }
        },
        [validatePrincipal, dispatch]
    );

    // Keep the selection honest as the authorized list changes: a selection
    // that disappeared (revoked / deactivated) is dropped, and a sole
    // authorized Principal is selected automatically through the SAME
    // server validation.
    React.useEffect(() => {
        if (!query.data) {
            return;
        }
        if (selectedKey && !principals.some((item) => item.key === selectedKey)) {
            appConfig.setPrincipal('');
            setSelectedKey('');
            setValidatedPrincipal(null);
            return;
        }
        if (!selectedKey && !pending && principals.length === 1) {
            selectPrincipal(principals[0].key);
        }
    }, [query.data, principals, selectedKey, pending, selectPrincipal]);

    /**
     * Explicit first-Administrator bootstrap for an unassociated Principal.
     *
     * @param {String} key
     * @returns {Promise<Boolean>}
     */
    const claim = React.useCallback(
        async (key) => {
            setPending(true);
            setError('');
            try {
                await claimPrincipal({ principal: key }).unwrap();
                dispatch(smaAdminApi.util.invalidateTags(['Principals']));
                const activated = await selectPrincipal(key);
                return activated;
            } catch (caught) {
                setError(extractErrorMessage(caught, ''));
                return false;
            } finally {
                setPending(false);
            }
        },
        [claimPrincipal, dispatch, selectPrincipal]
    );

    const selectedPrincipal = React.useMemo(() => {
        if (!selectedKey) {
            return null;
        }
        if (validatedPrincipal && validatedPrincipal.key === selectedKey) {
            return validatedPrincipal;
        }
        return principals.find((item) => item.key === selectedKey) || null;
    }, [selectedKey, validatedPrincipal, principals]);

    const listError = query.isError ? extractErrorMessage(query.error, '') : '';

    const value = React.useMemo(
        () => ({
            principals,
            claimable,
            selectedKey,
            selectedPrincipal,
            loading: Boolean(query.isLoading || query.isFetching),
            pending,
            error: error || listError,
            selectPrincipal,
            claim,
            refresh: query.refetch,
            hasAuthorized: principals.length > 0,
            hasClaimable: claimable.length > 0,
        }),
        [
            principals,
            claimable,
            selectedKey,
            selectedPrincipal,
            query.isLoading,
            query.isFetching,
            pending,
            error,
            listError,
            selectPrincipal,
            claim,
            query.refetch,
        ]
    );

    return <PrincipalContext.Provider value={value}>{children}</PrincipalContext.Provider>;
}

/**
 * Optional read: returns null outside a PrincipalProvider so layout hosts
 * (and legacy tests mounting the shell alone) stay safe.
 *
 * @returns {Object|null}
 */
export function useOptionalPrincipalContext() {
    return React.useContext(PrincipalContext);
}

/**
 * Strict read for components that require the provider.
 *
 * @returns {Object}
 */
export function usePrincipalContext() {
    const value = useOptionalPrincipalContext();
    if (!value) {
        throw new Error('usePrincipalContext must be used inside a PrincipalProvider');
    }
    return value;
}

export { PrincipalContext };
