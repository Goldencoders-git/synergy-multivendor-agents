/**
 * Cypress E2E — verification workflow (Playwright scenario 05 port).
 *
 * Status: STRUCTURE IMPLEMENTED, NOT EXECUTED. Requires the dedicated
 * test WordPress instance (SMA_E2E_BASE_URL + admin credentials env).
 * Titles preserved verbatim from e2e/tests/05-verification-workflow.spec.js.
 *
 * D-2 disposition: the Playwright scenarios were written against the
 * pre-remediation crash (documented [KNOWN DEFECT D-2]); after the
 * Phase-3.1 valueGetter fix the queue is reachable, so this port asserts
 * the REAL contracts behind the same titles — the read + the guarded
 * admin-ajax write. A D-2-class render crash makes these fail loudly
 * (uncaught error / missing dialog): never a silently-passing test.
 */

import { itE2e } from '../support/e2e-gate';

/*
 * AUD-03 root cause: the queue defaults to document kind `personal` with
 * status `submitted`. The old spec assumed a pending row existed; once no
 * representative carried that exact status, the row (and its confirmation
 * button) legitimately did not render, so the assertion failed for a data
 * reason, not a product regression. The suite now requires the deterministic
 * fixture `sma_e2e_verif_rep` (tests/live/verification-fixture.php) and
 * asserts the pending row explicitly before driving the dialog.
 *
 * PREREQUISITE: the workflow approves the fixture, so a suite run must be
 * preceded by `php tests/live/verification-fixture.php seed` (idempotent: it
 * sets the document statuses back to `submitted`). Without that step the
 * queue is legitimately empty and this spec fails loudly.
 */
const FIXTURE_NAME = 'SMA E2E Verification Rep';

describe('verification workflow (Cypress E2E port of scenario 05)', () => {
    beforeEach(() => {
        cy.session('admin', () => cy.wpAdminLogin());
    });

    itE2e('the queue opens and lists pending confirmations', () => {
        cy.intercept('GET', '**/wp-json/sma-admin/v1/representatives*').as('queueRead');
        cy.visitAdminApp('#/verifications');

        // the queue read fires against the representatives contract
        cy.wait('@queueRead').its('response.statusCode').should('eq', 200);

        // the queue grid mounts (the original counted MuiDataGrid rows;
        // the post-remediation contract is the grid reaching the DOM)
        cy.get('[role="grid"]').should('exist');

        // AUD-03 regression: the queue must render the real pending fixture
        // and its confirmation action (the failure mode was an empty queue).
        cy.contains('[role="grid"]', FIXTURE_NAME, { timeout: 15000 }).should('be.visible');
        cy.contains('[role="grid"] button', 'تأیید').should('be.visible');
    });

    itE2e('confirming a status change posts the hardened admin-ajax gate', () => {
        cy.intercept('POST', '**/wp-admin/admin-ajax.php').as('gate');
        cy.intercept('GET', '**/wp-json/sma-admin/v1/representatives*').as('queueRead');
        cy.visitAdminApp('#/verifications');

        // Wait for the queue read on this visit too. Without it the row check
        // can race the session restore / first fetch and fail on an empty grid
        // (observed once in a full-suite run; passes in isolation).
        cy.wait('@queueRead').its('response.statusCode').should('eq', 200);

        // the confirm row action opens the confirmation dialog (D-2 era:
        // unreachable; the original spec asserted crash evidence instead)
        cy.contains('[role="grid"]', FIXTURE_NAME, { timeout: 15000 }).should('be.visible');
        cy.contains('[role="grid"] button', 'تأیید').first().click();
        cy.get('[role="dialog"]').should('be.visible');
        // the confirm button inside the dialog carries the gate write
        cy.get('[role="dialog"]').contains('button', 'تأیید').click();

        cy.wait('@gate').then((interception) => {
            expect(interception.response.statusCode).to.be.at.most(399);
            expect(interception.request.url).to.include('admin-ajax.php');
        });
    });
});
