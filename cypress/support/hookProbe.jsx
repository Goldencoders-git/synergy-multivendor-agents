/**
 * Component-test probes for hook migration (jest renderHook equivalents)
 * and render-crash boundaries (the jest test-utils CrashBoundary family).
 *
 * hookProbe: mounts `useHook()` under mountWithProviders' provider stack
 * (WITHOUT router — the jest renderHook wrapper never had one). The probe
 * renders a run-button; clicking it invokes `invoke(hookApi)` and records
 * the settled result/error on the caller-owned `probe` object. Clicking
 * (instead of an effect-side invocation) keeps the invocation inside the
 * explicit Cypress command queue — fully deterministic, no RTL act().
 */

import React from 'react';
import { mountWithProviders } from './mountApp';

export function HookProbe({ hook, invoke, probe }) {
    const api = hook();
    const run = () => {
        probe.started = true;
        Promise.resolve(invoke(api)).then(
            (payload) => {
                probe.payload = payload;
                probe.settled = true;
            },
            (error) => {
                probe.error = error;
                probe.settled = true;
            }
        );
    };
    return (
        <button data-testid="probe-run" onClick={run}>
            run
        </button>
    );
}

export function mountHookProbe({ hook, invoke, store = null }) {
    const probe = { payload: undefined, error: undefined, started: false, settled: false };
    return mountWithProviders(<HookProbe hook={hook} invoke={invoke} probe={probe} />, {
        router: false,
        store,
    }).then(() => {
        return cy
            .get('[data-testid="probe-run"]')
            .click()
            .then(() =>
                // invoke() is a real async mutation (jest awaited the hook
                // promise); retry until it settles — never assert early.
                cy.wrap(probe, { log: false, timeout: 10000 }).its('settled').should('equal', true)
            )
            .then(() => probe);
    });
}
