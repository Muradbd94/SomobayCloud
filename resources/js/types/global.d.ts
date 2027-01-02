import type { Auth } from '@/types/auth';

declare module 'react' {
    interface InputHTMLAttributes<T> {
        passwordrules?: string;
    }
}

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: {
            name: string;
            localeCsrfToken: string;
            societyBrand: { name: string; logoUrl: string | null };
            ui: Record<string, string>;
            profitLossLabel: string | null;
            fundingPolicyLabel: string | null;
            investmentDisbursementLabel: string | null;
            investmentPrincipalLabel: string | null;
            investmentFundingControlsLabel: string | null;
            accountingPeriodsLabel: string | null;
            journalReversalsLabel: string | null;
            ledgerChartLabel: string | null;
            openingBalancesLabel: string | null;
            admissionPolicyLabel: string | null;
            contributionAccountsLabel: string | null;
            receiptReversalsLabel: string | null;
            collectorRegisterLabel: string | null;
            memberPortalLabel: string | null;
            viewAsLabel: string | null;
            noticesLabel: string | null;
            meetingsLabel: string | null;
            memberImportLabel: string | null;
            bankReconciliationLabel: string | null;
            viewAs: { banner: string; stop: string } | null;
            financeVouchersLabel: string | null;
            financialPositionLabel: string | null;
            projectResultsLabel: string | null;
            yearEndLabel: string | null;
            dividendsLabel: string | null;
            fundingReconciliationLabel: string | null;
            investmentProjectsLabel: string | null;
            auth: Auth;
            appLocale: 'bn' | 'en';
            accountPreferencesLabel: string;
            membershipApplicationsLabel: string | null;
            taskAccess: {
                collect: boolean;
                addMember: boolean;
                recordExpense: boolean;
                startProject: boolean;
                review: boolean;
            };
            societyProfileLabel: string | null;
            contributionPolicyLabel: string | null;
            registrationReviewLabel: string | null;
            sidebarOpen: boolean;
            [key: string]: unknown;
        };
    }
}
