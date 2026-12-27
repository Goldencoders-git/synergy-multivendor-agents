/**
 * Minimal async resource hook for the portal screens (Phase 8.2; P8-D4).
 *
 * Loading / ready / error states only — no caching, no mutations. The
 * screens own the presentation; the server owns the data and the
 * authorization decisions.
 */

import { useCallback, useEffect, useRef, useState } from 'react';

/**
 * @param {Function} fetcher () => Promise<data>
 * @param {Array} deps Dependency list (re-run triggers a refetch).
 * @returns {{status: 'loading'|'ready'|'error', data: *, error: Error|null, retry: Function}}
 */
export function useResource(fetcher, deps = []) {
    const [state, setState] = useState({ status: 'loading', data: null, error: null });
    const [attempt, setAttempt] = useState(0);
    const mounted = useRef(true);

    useEffect(() => {
        mounted.current = true;

        return () => {
            mounted.current = false;
        };
    }, []);

    useEffect(() => {
        let cancelled = false;
        setState({ status: 'loading', data: null, error: null });

        Promise.resolve()
            .then(fetcher)
            .then((data) => {
                if (!cancelled) {
                    setState({ status: 'ready', data, error: null });
                }
            })
            .catch((error) => {
                if (!cancelled) {
                    setState({ status: 'error', data: null, error });
                }
            });

        return () => {
            cancelled = true;
        };
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [attempt, ...deps]);

    const retry = useCallback(() => setAttempt((value) => value + 1), []);

    return { ...state, retry };
}

export default useResource;
