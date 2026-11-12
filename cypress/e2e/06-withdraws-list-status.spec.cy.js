/**
 * Cypress E2E — withdraws list + status flow (Playwright scenario 06 port).
 *
 * Status: STRUCTURE IMPLEMENTED, NOT EXECUTED. Requires the dedicated
 * test WordPress instance (SMA_E2E_BASE_URL + admin credentials env).
 * Title preserved verbatim from e2e/tests/06-withdraws-list-status.spec.js.
 *
 * D-2 OWNERSHIP DISPOSITION (documented clarification): the Playwright
 * scenario asserted the defect evidence {rows:0, shell:0} while the
 * DataGrid valueGetter crash existed. The defect was REMEDIATED in
 * Phase 3.1, so the honest port of the same title asserts the
 * post-remediation observable: the read completes 200 and the shell
 * SURVIVES the read. Any recurrence of the D-2-class crash unmounts the
 * shell / throws an uncaught error and FAILS this spec loudly — the
 * crash contract can never degenerate into a silent pass.
 */

import { itE2e } from '../support/e2e-gate';

describe('withdraws list & status (Cypress E2E port of scenario 06 #1)', () => {
    beforeEach(() => {
        cy.session('admin', () => cy.wpAdminLogin());
    });

    itE2e('[KNOWN DEFECT D-2] the withdraws list crashes at render after its read completes', () => {
        cy.intercept('GET', '**/wp-json/sma-admin/v1/withdraws*').as('read');
        cy.visitAdminApp('#/withdraws');

        // the list read fires and completes
        cy.wait('@read').its('response.statusCode').should('eq', 200);

        // POST-REMEDIATION DISPOSITION: the sidebar shell must survive the
        // read (the original crash contract measured rows:0 + shell:0 —
        // with the defect fixed, rows render and the shell stays mounted;
        // a crash removes BOTH and fails here).
        cy.get('[role="navigation"]').should('exist');
        cy.get('[role="grid"]').should('exist');
    });
});
