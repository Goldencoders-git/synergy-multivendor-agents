/**
 * Component c-test — ConfirmDialog (phase-3.1 D-3 fix family).
 *
 * The dialog is the single confirmation surface for destructive /
 * financial actions: it must state target + effect, AND render supplied
 * children (the Products edit fields, the Withdraws status select live
 * inside it). Covers: fields render, busy lock, cancel path, confirm
 * callback, exactly-once semantics.
 */

import React, { useState } from 'react';
import TextField from '@mui/material/TextField';
import { mountWithProviders } from '../support/mountApp';
import { ConfirmDialog } from '@components/ConfirmDialog';

function Harness({ busy = false, children = null }) {
    const [confirmed, setConfirmed] = useState(0);
    const [closed, setClosed] = useState(0);
    return (
        <React.Fragment>
            <ConfirmDialog
                open
                title="تأیید به‌روزرسانی قیمت/موجودی"
                message="گوشی مدل B — قیمت و موجودی این محصول از طریق سرویس رسمی به‌روزرسانی محصول ذخیره می‌شود."
                busy={busy}
                onConfirm={() => setConfirmed((c) => c + 1)}
                onClose={() => setClosed((c) => c + 1)}
            >
                {children}
            </ConfirmDialog>
            <span data-testid="confirmed">{confirmed}</span>
            <span data-testid="closed">{closed}</span>
        </React.Fragment>
    );
}

describe('components/ConfirmDialog (cypress component)', () => {
    it('renders title, message AND the supplied children (the D-3 contract)', () => {
        mountWithProviders(
            <Harness>
                <TextField size="small" label="قیمت" value="18000000" />
                <TextField size="small" label="قیمت فروش ویژه" value="17000000" />
            </Harness>
        );
        cy.get('[role="dialog"]').within(() => {
            cy.contains('تأیید به‌روزرسانی قیمت/موجودی').should('be.visible');
            cy.contains(/گوشی مدل B/).should('be.visible');
            cy.contains(/قیمت و موجودی این محصول/).should('be.visible');
            cy.contains('قیمت').should('exist');
        });
        // children inputs are reachable and carry the stored draft values
        cy.contains('قیمت').parent().find('input').should('have.value', '18000000');
        cy.contains('قیمت فروش ویژه').parent().find('input').should('have.value', '17000000');
    });

    it('confirm fires exactly once per click; cancel fires onClose', () => {
        mountWithProviders(<Harness />);
        cy.get('[role="dialog"]').contains('button', 'تأیید').click();
        cy.get('[data-testid="confirmed"]').should('have.text', '1');
        cy.get('[role="dialog"]').contains('button', 'لغو').click();
        cy.get('[data-testid="closed"]').should('have.text', '1');
        cy.get('[data-testid="confirmed"]').should('have.text', '1');
    });

    it('locks the confirm button while busy (loading state, no duplicate financial writes)', () => {
        mountWithProviders(<Harness busy />);
        cy.get('[role="dialog"]').contains('button', 'در حال بارگذاری').should('be.disabled');
        cy.get('[data-testid="confirmed"]').should('have.text', '0');
    });
});
