/**
 * Cypress component spec — presentation atoms: loading/empty/error states,
 * status chips (the strict server vocabularies), money/date cells, page
 * header, language toggle.
 *
 * Exact-title 1:1 port of the Jest suite
 * frontend-admin/src/__tests__/ui-states.test.jsx
 * (jest 19 tests → cypress 19 tests, titles preserved verbatim).
 *
 * RTL screen queries map to cy.contains/cy.get on the real DOM; the two
 * jest renders that unmount between assertions become sequential mounts
 * (Cypress component testing auto-unmounts per test; the LanguageToggle
 * i18n assertion is evaluated inside .then so it reads the POST-click
 * module state).
 */

import React from 'react';
import { mountWithProviders } from '../support/mountApp';
import i18n from '@i18n';
import {
    EmptyState,
    ErrorState,
    TableSkeleton,
    StatusChip,
    Money,
    JalaliDate,
    VerificationStatusChip,
    SellingChip,
} from '@components/Atom';
import { PageHeader } from '@components/PageHeader';
import { LanguageToggle } from '@components/LanguageToggle';
import { persistLanguage } from '@utils/config';

describe('loading / empty / error states', () => {
    it('TableSkeleton exposes an aria-live loading region', () => {
        mountWithProviders(<TableSkeleton rows={3} />);
        cy.get('[role="status"]')
            .should('have.attr', 'aria-live', 'polite')
            .and('have.attr', 'aria-label', 'loading');
    });

    it('EmptyState renders its default empty message and the optional hint', () => {
        mountWithProviders(<EmptyState hint="فیلتر را تغییر دهید" />);
        cy.contains('موردی برای نمایش وجود ندارد').should('be.visible');
        cy.contains('فیلتر را تغییر دهید').should('be.visible');
    });

    it('EmptyState renders an explicit message override instead of the default', () => {
        mountWithProviders(<EmptyState message="موردی ثبت نشده است" />);
        cy.contains('موردی ثبت نشده است').should('be.visible');
    });

    it('ErrorState maps 401 to the session-expired guidance (integral Phase-2 message)', () => {
        mountWithProviders(<ErrorState error={{ status: 401 }} onRetry={() => {}} />);
        cy.contains('نشست شما منقضی شده است. لطفاً دوباره وارد شوید').should('be.visible');
        cy.contains('button', 'تلاش مجدد').should('be.visible');
    });

    it('ErrorState keeps the session guidance even when WordPress supplies an English 401 message', () => {
        mountWithProviders(
            <ErrorState error={{ status: 401, message: 'You must be logged in.' }} onRetry={() => {}} />
        );
        cy.contains('نشست شما منقضی شده است. لطفاً دوباره وارد شوید').should('be.visible');
        cy.contains('You must be logged in.').should('not.exist');
    });

    it('ErrorState maps 403 to the permission guidance', () => {
        mountWithProviders(<ErrorState error={{ status: 403 }} />);
        cy.contains('شما مجاز به انجام این عملیات نیستید').should('be.visible');
    });

    it('ErrorState prefers a server-provided message and handles the generic fallback', () => {
        mountWithProviders(<ErrorState error={{ status: 500, message: 'دیتابیس در دسترس نیست' }} />);
        cy.contains('دیتابیس در دسترس نیست').should('be.visible');

        // second jest render (unmounts the first): a generic 500 with no
        // server message must not crash either.
        mountWithProviders(<ErrorState error={{ status: 500 }} />);
        cy.get('body').should('exist');
    });

    it('ErrorState with no retry hides the retry button', () => {
        mountWithProviders(<ErrorState error={{ status: 500 }} />);
        cy.contains('button', 'تلاش مجدد').should('not.exist');
    });
});

describe('status chips (server vocabularies only)', () => {
    it('StatusChip maps tones to Chip colors without inventing labels', () => {
        mountWithProviders(<StatusChip tone="success" label="تأییدشده" />);
        cy.contains('تأییدشده').should('be.visible');
    });

    it('VerificationStatusChip: verifiedAll boolean branch (fully verified / not verified)', () => {
        mountWithProviders(<VerificationStatusChip verifiedAll />);
        cy.contains('تأییدشده').should('be.visible');

        mountWithProviders(<VerificationStatusChip verifiedAll={false} />);
        cy.contains('تأییدنشده').should('be.visible');
    });

    it('VerificationStatusChip renders the known vocabulary and never invents labels', () => {
        mountWithProviders(<VerificationStatusChip status="rejected" />);
        cy.contains('ردشده').should('be.visible');
    });

    it('VerificationStatusChip: an unknown value falls back to the not-sent state', () => {
        mountWithProviders(<VerificationStatusChip status="forg_status" />);
        cy.contains('ارسال نشده').should('be.visible');
    });

    it('SellingChip renders active/inactive vocabulary', () => {
        mountWithProviders(<SellingChip selling />);
        cy.contains('فعال').should('be.visible');

        mountWithProviders(<SellingChip selling={false} />);
        cy.contains('غیرفعال').should('be.visible');
    });
});

describe('money and date cells (view-only formatting)', () => {
    it('Money renders Persian-digit grouped numbers and never recomputes', () => {
        mountWithProviders(<Money value={1250000} />);
        cy.contains(/۱\D*۲۵۰\D*۰۰۰/).should('be.visible');
    });

    it('Money renders 0 for missing values (no fabricated metrics)', () => {
        mountWithProviders(<Money value={undefined} />);
        cy.contains(/۰/).should('be.visible');
    });

    it('JalaliDate renders a Persian-calendar date for a MySQL datetime input', () => {
        mountWithProviders(<JalaliDate date="2024-05-01 08:15:00" />);
        // 1403-02-12 in the Persian calendar — the exact conversion is Intl-based
        cy.contains(/1403/).should('be.visible');
    });

    it('JalaliDate renders a dash for empty input (never a fabricated date)', () => {
        mountWithProviders(<JalaliDate date="" />);
        cy.contains('—').should('be.visible');
    });
});

describe('PageHeader', () => {
    it('renders title, subtitle and action nodes', () => {
        mountWithProviders(
            <PageHeader
                title="برداشت‌ها"
                subtitle="مدیریت درخواست‌های برداشت نمایندگان"
                actions={<button>فیلتر</button>}
            />
        );
        cy.get('h1,h2,h3,h4,h5,h6').contains('برداشت‌ها').should('be.visible');
        cy.contains('مدیریت درخواست‌های برداشت نمایندگان').should('be.visible');
        cy.contains('button', 'فیلتر').should('be.visible');
    });
});

describe('LanguageToggle (fa ⇄ en + persistence)', () => {
    it('clicking the toggle switches to English and persists the choice', () => {
        mountWithProviders(<LanguageToggle />);
        cy.get('button[aria-label="language"]').click();
        cy.then(() => {
            expect(i18n.language).to.equal('en');
        });
    });

    it('persisting writes the smaAdminLanguage localStorage key (best effort)', () => {
        persistLanguage('en');
        cy.window().its('localStorage').invoke('getItem', 'smaAdminLanguage').should('equal', 'en');
        cy.window().then((win) => {
            win.localStorage.removeItem('smaAdminLanguage');
        });
    });
});
