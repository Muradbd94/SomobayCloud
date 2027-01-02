import WorkspacePage from '@/components/workspace-page';
import RowSerial from '@/components/row-serial';
import { Form, Head, Link, usePage } from '@inertiajs/react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import WorkspacePageHeader from '@/components/workspace-page-header';
import WorkspaceStatus from '@/components/workspace-status';
import UndertakingsPanel from '@/components/member-undertakings-panel';
import type { UndertakingsProps } from '@/components/member-undertakings-panel';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { formatPaisa } from '@/lib/money';
import {
    admission as admissionPage,
    contributions as contributionsPage,
    passbook as passbookPage,
    index,
    nomineesDecide,
    nomineesStore,
    print as printMember,
} from '@/routes/member-register';

type Nominee = { name: string; relationship: string; share: number };
type Copy = Record<string, string>;
type Props = UndertakingsProps & {
    admission: {
        submittedAt: string | null;
        statusLabel: string;
        documents: string[];
        events: {
            id: number;
            label: string;
            date: string;
            actor: string | null;
        }[];
    };
    details: { label: string; value: string }[];
    collectionSummary: {
        received: string;
        outstanding: string;
        advance: string;
        paidInstallments: number;
        latest: { date: string; amount: string } | null;
    } | null;
    copy: Copy;
    member: {
        id: number;
        number: string;
        status: string;
        nameBn: string;
        nameEn: string | null;
        mobile: string;
    };
    revision: number;
    canManage: boolean;
    admissionLabel: string | null;
    contributionsLabel: string | null;
    passbookLabel: string | null;
    nominees: Nominee[];
    proposals: {
        data: {
            id: number;
            nominees: Nominee[];
            approved: boolean | null;
            current: boolean;
            canReview: boolean;
        }[];
        prev_page_url: string | null;
        next_page_url: string | null;
    };
};

function NomineeList({ copy, nominees }: { copy: Copy; nominees: Nominee[] }) {
    return (
        <ul className="divide-y">
            {nominees.map((nominee, row) => (
                <li
                    key={row}
                    className="grid gap-1 py-2 text-sm sm:grid-cols-3"
                >
                    <span className="font-medium">{nominee.name}</span>
                    <span>{nominee.relationship}</span>
                    <span>
                        {copy.share} · {(nominee.share / 100).toFixed(2)}%
                    </span>
                </li>
            ))}
        </ul>
    );
}

function NomineeForm({
    copy,
    member,
    revision,
    nominees,
}: Pick<Props, 'copy' | 'member' | 'revision' | 'nominees'>) {
    const [count, setCount] = useState(Math.max(1, nominees.length));
    return (
        <Form
            {...nomineesStore.form(member.id)}
            className="grid gap-3 rounded-lg border p-4"
        >
            {({ errors, processing }) => (
                <>
                    <input type="hidden" name="revision" value={revision} />
                    <InputError message={errors.nominees} />
                    <InputError message={errors.revision} />
                    {Array.from({ length: count }, (_, row) => (
                        <fieldset
                            key={row}
                            className="grid gap-2 rounded-lg border p-3 sm:grid-cols-3"
                        >
                            {(['name', 'relationship', 'share'] as const).map(
                                (field) => (
                                    <label
                                        key={field}
                                        className="grid gap-1 text-sm"
                                    >
                                        {copy[field]}
                                        <Input
                                            name={`nominees[${row}][${field}]`}
                                            defaultValue={
                                                nominees[row]?.[field] ?? ''
                                            }
                                            required
                                            inputMode={
                                                field === 'share'
                                                    ? 'numeric'
                                                    : undefined
                                            }
                                            className="min-h-12"
                                        />
                                        <InputError
                                            message={
                                                errors[
                                                    `nominees.${row}.${field}`
                                                ]
                                            }
                                        />
                                    </label>
                                ),
                            )}
                        </fieldset>
                    ))}
                    <div className="flex flex-wrap gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            disabled={count >= 20}
                            onClick={() => setCount(count + 1)}
                            className="min-h-12"
                        >
                            {copy.add}
                        </Button>
                        {count > 1 && (
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => setCount(count - 1)}
                                className="min-h-12"
                            >
                                {copy.remove}
                            </Button>
                        )}
                    </div>
                    <Button disabled={processing} className="min-h-12">
                        {copy.submit}
                    </Button>
                </>
            )}
        </Form>
    );
}

export default function MemberProfile({
    copy,
    member,
    revision,
    canManage,
    admissionLabel,
    contributionsLabel,
    passbookLabel,
    nominees,
    proposals,
    details,
    admission,
    collectionSummary,
    ...undertakings
}: Props) {
    const { appLocale } = usePage().props;
    const locale = appLocale === 'bn' ? 'bn-BD' : 'en-BD';
    const formatTime = new Intl.DateTimeFormat(appLocale, {
        dateStyle: 'medium',
        timeStyle: 'short',
        timeZone: 'Asia/Dhaka',
    });

    return (
        <WorkspacePage>
            <Head title={copy.title} />
            <WorkspacePageHeader
                title={member.nameBn}
                action={
                    <Button variant="outline" asChild>
                        <Link href={index()}>{copy.register}</Link>
                    </Button>
                }
            />
            <div className="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                <div className="min-w-0 space-y-1">
                    {member.nameEn && <p>{member.nameEn}</p>}
                    <p className="text-sm">
                        <bdi>{member.number}</bdi> · <bdi>{member.mobile}</bdi>
                    </p>
                </div>
                <div className="flex flex-wrap items-center gap-2">
                    <a
                        href={printMember(member.id).url}
                        className="inline-flex min-h-12 items-center font-medium text-primary underline"
                    >
                        {copy.print}
                    </a>
                    {passbookLabel !== null && (
                        <Button variant="outline" className="min-h-12" asChild>
                            <Link href={passbookPage(member.id)}>
                                {passbookLabel}
                            </Link>
                        </Button>
                    )}
                    {contributionsLabel !== null && (
                        <Button className="min-h-12" asChild>
                            <Link href={contributionsPage(member.id)}>
                                {contributionsLabel}
                            </Link>
                        </Button>
                    )}
                    {admissionLabel !== null && (
                        <Button className="min-h-12" asChild>
                            <Link href={admissionPage(member.id)}>
                                {admissionLabel}
                            </Link>
                        </Button>
                    )}
                </div>
            </div>
            {collectionSummary && (
                <section
                    className="space-y-3"
                    aria-labelledby="member-collection-summary"
                >
                    <h2
                        id="member-collection-summary"
                        className="text-lg font-semibold"
                    >
                        {copy.collection_summary}
                    </h2>
                    <dl className="grid grid-cols-2 gap-3 lg:grid-cols-3 2xl:grid-cols-5">
                        {[
                            [
                                copy.contributions_received,
                                formatPaisa(
                                    collectionSummary.received,
                                    appLocale,
                                ),
                            ],
                            [
                                copy.contributions_outstanding,
                                formatPaisa(
                                    collectionSummary.outstanding,
                                    appLocale,
                                ),
                            ],
                            [
                                copy.contributions_advance,
                                formatPaisa(
                                    collectionSummary.advance,
                                    appLocale,
                                ),
                            ],
                            [
                                copy.installments_paid,
                                new Intl.NumberFormat(locale).format(
                                    collectionSummary.paidInstallments,
                                ),
                            ],
                        ].map(([label, value]) => (
                            <div
                                key={label}
                                className="min-w-0 rounded-2xl border bg-card p-4"
                            >
                                <dt className="text-sm text-muted-foreground">
                                    {label}
                                </dt>
                                <dd className="mt-1 text-lg font-semibold tabular-nums">
                                    {value}
                                </dd>
                            </div>
                        ))}
                        <div className="col-span-2 min-w-0 rounded-2xl border bg-card p-4 2xl:col-span-1">
                            <dt className="text-sm text-muted-foreground">
                                {copy.latest_payment}
                            </dt>
                            {collectionSummary.latest ? (
                                <dd className="mt-1">
                                    <span className="block text-lg font-semibold tabular-nums">
                                        {formatPaisa(
                                            collectionSummary.latest.amount,
                                            appLocale,
                                        )}
                                    </span>
                                    <time
                                        className="text-sm text-muted-foreground"
                                        dateTime={collectionSummary.latest.date}
                                    >
                                        {new Intl.DateTimeFormat(locale, {
                                            dateStyle: 'medium',
                                            timeZone: 'Asia/Dhaka',
                                        }).format(
                                            new Date(
                                                collectionSummary.latest.date +
                                                    'T00:00:00+06:00',
                                            ),
                                        )}
                                    </time>
                                </dd>
                            ) : (
                                <dd className="mt-1 text-sm text-muted-foreground">
                                    {copy.no_payments}
                                </dd>
                            )}
                        </div>
                    </dl>
                </section>
            )}
            {details.length > 0 && (
                <section
                    className="space-y-3 rounded-2xl border bg-card p-4 sm:p-6"
                    aria-labelledby="member-details"
                >
                    <h2 id="member-details" className="text-lg font-semibold">
                        {copy.details}
                    </h2>
                    <dl className="grid gap-3 sm:grid-cols-2">
                        {details.map(({ label, value }) => (
                            <div key={label} className="min-w-0 border-t pt-2">
                                <dt className="text-sm text-muted-foreground">
                                    {label}
                                </dt>
                                <dd className="break-words">
                                    <bdi>{value}</bdi>
                                </dd>
                            </div>
                        ))}
                    </dl>
                </section>
            )}
            <div className="grid min-w-0 items-start gap-5 xl:grid-cols-2">
                <section
                    aria-labelledby="member-admission"
                    className="space-y-3 rounded-2xl border bg-card p-4 sm:p-6"
                >
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <h2
                            className="text-lg font-semibold"
                            id="member-admission"
                        >
                            {copy.admission}
                        </h2>
                        <WorkspaceStatus
                            label={admission.statusLabel}
                            status={member.status}
                        />
                    </div>
                    <ol className="divide-y">
                        {admission.submittedAt && (
                            <li className="flex flex-wrap justify-between gap-2 py-2 text-sm">
                                <span className="font-medium">
                                    {copy.submitted}
                                </span>
                                <time
                                    dateTime={admission.submittedAt}
                                    className="text-muted-foreground"
                                >
                                    {formatTime.format(
                                        new Date(admission.submittedAt),
                                    )}
                                </time>
                            </li>
                        )}
                        {admission.events.map((event) => (
                            <li
                                key={event.id}
                                className="flex flex-wrap justify-between gap-2 py-2 text-sm"
                            >
                                <div className="min-w-0">
                                    <p className="font-medium">{event.label}</p>
                                    {event.actor && (
                                        <p className="break-words text-muted-foreground">
                                            {event.actor}
                                        </p>
                                    )}
                                </div>
                                <time
                                    dateTime={event.date}
                                    className="text-muted-foreground"
                                >
                                    {formatTime.format(new Date(event.date))}
                                </time>
                            </li>
                        ))}
                    </ol>
                    {admission.documents.length > 0 && (
                        <ul className="flex flex-wrap gap-x-4">
                            {admission.documents.map((href, index) => (
                                <li key={href}>
                                    <a
                                        href={href}
                                        className="inline-flex min-h-12 items-center font-medium text-primary underline"
                                    >
                                        {copy.admission_evidence}{' '}
                                        {new Intl.NumberFormat(
                                            appLocale,
                                        ).format(index + 1)}
                                    </a>
                                </li>
                            ))}
                        </ul>
                    )}
                </section>
                <UndertakingsPanel
                    {...undertakings}
                    memberId={member.id}
                    canManage={canManage}
                />
            </div>
            <section className="space-y-2">
                <h2 className="text-lg font-medium">{copy.current}</h2>
                {nominees.length ? (
                    <NomineeList copy={copy} nominees={nominees} />
                ) : (
                    <p>{copy.none}</p>
                )}
            </section>
            {canManage && (
                <section className="space-y-2">
                    <h2 className="text-lg font-medium">{copy.propose}</h2>
                    <NomineeForm
                        key={revision}
                        copy={copy}
                        member={member}
                        revision={revision}
                        nominees={nominees}
                    />
                </section>
            )}
            <section className="space-y-2">
                <h2 className="text-lg font-medium">{copy.history}</h2>
                {proposals.data.map((proposal, rowIndex) => (
                    <article
                        key={proposal.id}
                        className="space-y-2 rounded-lg border p-3"
                    >
                        <RowSerial number={rowIndex + 1} />
                        <p className="font-medium">
                            {proposal.approved === null
                                ? copy.pending
                                : proposal.approved
                                  ? copy.approved
                                  : copy.rejected}
                        </p>
                        <NomineeList copy={copy} nominees={proposal.nominees} />
                        {proposal.canReview && (
                            <div className="flex flex-wrap gap-2">
                                {proposal.current ? (
                                    <Form
                                        {...nomineesDecide.form({
                                            member: member.id,
                                            proposal: proposal.id,
                                        })}
                                    >
                                        <input
                                            type="hidden"
                                            name="approved"
                                            value="1"
                                        />
                                        <Button className="min-h-12">
                                            {copy.approve}
                                        </Button>
                                    </Form>
                                ) : (
                                    <p>{copy.stale}</p>
                                )}
                                <Form
                                    {...nomineesDecide.form({
                                        member: member.id,
                                        proposal: proposal.id,
                                    })}
                                >
                                    <input
                                        type="hidden"
                                        name="approved"
                                        value="0"
                                    />
                                    <Button
                                        variant="outline"
                                        className="min-h-12"
                                    >
                                        {copy.reject}
                                    </Button>
                                </Form>
                            </div>
                        )}
                    </article>
                ))}
                <div className="flex gap-4">
                    {proposals.prev_page_url && (
                        <Link
                            href={proposals.prev_page_url}
                            className="inline-flex min-h-12 items-center underline"
                        >
                            {copy.previous}
                        </Link>
                    )}
                    {proposals.next_page_url && (
                        <Link
                            href={proposals.next_page_url}
                            className="inline-flex min-h-12 items-center underline"
                        >
                            {copy.next}
                        </Link>
                    )}
                </div>
            </section>
        </WorkspacePage>
    );
}
