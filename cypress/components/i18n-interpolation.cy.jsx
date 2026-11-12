/**
 * Component c-test — i18n interpolation (the latent placeholder bug
 * surfaced in phase 3.1 when dialog content became visible): the app
 * dictionaries use the default i18next {{ }} interpolation, so the
 * confirm-dialog messages MUST render the real values, never the raw
 * placeholders.
 */

import React from 'react';
import { useTranslation } from 'react-i18next';
import { mountWithProviders } from '../support/mountApp';

function Probe({ docKey }) {
    const { t } = useTranslation();
    const text = docKey === 'docs'
        ? t('app.verifications.confirm', { id: 102, status: t('app.docsStatus.approved') })
        : t('app.withdraws.confirmStatus', { id: 55, status: t('app.withdraws.status3') });
    return <div data-testid="probe">{text}</div>;
}

describe('i18n interpolation (cypress component)', () => {
    it('interpolates the verification-dialog confirm message ({{id}}/{{status}})', () => {
        mountWithProviders(<Probe docKey="docs" />);
        cy.get('[data-testid="probe"]').should(
            'have.text',
            'وضعیت مدرک نماینده «102» به «تأییدشده» تغییر می‌کند.'
        );
    });

    it('interpolates the withdrawal-dialog confirm message', () => {
        mountWithProviders(<Probe docKey="withdraws" />);
        cy.get('[data-testid="probe"]').should(
            'have.text',
            'وضعیت درخواست برداشت «55» به «پرداخت‌شده» تغییر می‌کند.'
        );
    });
});
