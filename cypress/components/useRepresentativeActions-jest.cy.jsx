/**
 * Cypress component spec — useRepresentativeActions integration: the
 * hardened Phase-1 admin-ajax gate contracts, sent through the REAL hook
 * code path via a React probe component (the authorized renderHook
 * replacement; no RTL act() is used — everything settles inside the
 * Cypress command queue).
 *
 * Exact-title 1:1 port of the Jest suite
 * frontend-admin/src/__tests__/useRepresentativeActions.int.test.js
 * (jest 7 tests → cypress 7 tests, titles preserved verbatim).
 */

import { createStore } from '@app/store';
import { smaAdminApi } from '@api/rtk/smaAdminApi';
import { useRepresentativeActions } from '@hooks/useRepresentativeActions';

import { installFlowNetworkIsland, journal, serverOverrides, resetFlowIslandState } from '../support/mswInterop';
import { mountHookProbe } from '../support/hookProbe';

const REP_ADMIN_NONCE = 'cy-rep-nonce-1';
describe('useRepresentativeActions @ admin-ajax gates', () => {
    beforeEach(() => {
        installFlowNetworkIsland();
    });

    afterEach(() => {
        resetFlowIslandState();
    });

    it('toggleSelling posts action+nonce+data (pre-flattened) and surfaces the legacy message', () => {
        mountHookProbe({
            hook: useRepresentativeActions,
            invoke: (actions) => actions.toggleSelling(101),
        }).then((probe) => {
            expect(probe.settled).to.equal(true);
            expect(probe.payload.status).to.equal('success');
            expect(probe.payload.message).to.equal('انجام شد');

            const ajax = journal.lastAjax();
            expect(ajax.body.action).to.equal('process_represetative_status');
            expect(ajax.body.nonce).to.equal(REP_ADMIN_NONCE);
            expect(ajax.body.data).to.equal('101');
        });
        // legacy snackbar message surfaces
        cy.contains('انجام شد').should('be.visible');
    });

    it('setVerificationStatus sends the nonce INSIDE data[] per the handler contract', () => {
        mountHookProbe({
            hook: useRepresentativeActions,
            invoke: (actions) => actions.setVerificationStatus(101, 'approved', 'personal'),
        }).then((probe) => {
            expect(probe.settled).to.equal(true);
            expect(probe.payload.status).to.equal('success');

            const ajax = journal.lastAjax();
            expect(ajax.body.action).to.equal('change_representative_verify_status');
            // contract: $_POST['data']['nonce'] — NOT a top-level nonce key
            expect(ajax.body['data[nonce]']).to.equal(REP_ADMIN_NONCE);
            expect(ajax.body['data[id]']).to.equal('101');
            expect(ajax.body['data[status]']).to.equal('approved');
            expect(ajax.body['data[type]']).to.equal('personal');
            expect(ajax.body.nonce).to.be.undefined;
        });
    });

    it('setVerificationStatus rejects a value outside the server whitelist without any request', () => {
        mountHookProbe({
            hook: useRepresentativeActions,
            invoke: (actions) => actions.setVerificationStatus(101, 'verifiedaccepted'),
        }).then((probe) => {
            expect(probe.settled).to.equal(true);
            expect(probe.payload).to.be.undefined;
            expect(journal.ajaxCount()).to.equal(0);
        });
    });

    it('toggleDocsApprove posts process_represetative_request_status', () => {
        mountHookProbe({
            hook: useRepresentativeActions,
            invoke: (actions) => actions.toggleDocsApprove(102),
        }).then((probe) => {
            expect(probe.settled).to.equal(true);
            expect(probe.payload.status).to.equal('success');
            const ajax = journal.lastAjax();
            expect(ajax.body.action).to.equal('process_represetative_request_status');
            expect(ajax.body.nonce).to.equal(REP_ADMIN_NONCE);
            expect(ajax.body.data).to.equal('102');
        });
    });

    it('a legacy {status:"error"} payload becomes an explicit failure (never a silent success)', () => {
        serverOverrides.legacyResponse = { status: 'error', message: 'خطای سمت سرور' };
        mountHookProbe({
            hook: useRepresentativeActions,
            invoke: (actions) => actions.toggleSelling(101),
        }).then((probe) => {
            expect(probe.settled).to.equal(true);
            expect(probe.payload).to.be.undefined;
        });
        cy.contains('خطای سمت سرور').should('be.visible');
    });

    it('a legacy {status:"verify"} payload surfaces success-path consumption (pending-review contract)', () => {
        serverOverrides.legacyResponse = { status: 'verify', message: 'در انتظار بررسی' };
        mountHookProbe({
            hook: useRepresentativeActions,
            invoke: (actions) => actions.toggleSelling(101),
        }).then((probe) => {
            expect(probe.settled).to.equal(true);
            expect(probe.payload.status).to.equal('verify');
        });
        cy.contains('در انتظار بررسی').should('be.visible');
    });

    it('invalidates read tags → an open Representatives query refetches after mutation', () => {
        // establish a live (subscribed) read connection first — the probe
        // and the read must share ONE store (the same provider stack the
        // jest wrapper composed).
        const store = createStore();
        store.dispatch(smaAdminApi.endpoints.listRepresentatives.initiate());
        cy.wrap(null, { log: false, timeout: 5000 }).should(() => {
            expect(journal.countRest('GET', '/representatives')).to.equal(1);
        });

        mountHookProbe({
            hook: useRepresentativeActions,
            invoke: (actions) => actions.toggleSelling(101),
            store,
        }).then((probe) => {
            expect(probe.settled).to.equal(true);
        });

        cy.wrap(null, { log: false, timeout: 5000 }).should(() => {
            expect(journal.countRest('GET', '/representatives')).to.be.at.least(2);
        });
    });
});
