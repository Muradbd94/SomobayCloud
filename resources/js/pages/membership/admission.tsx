import WorkspacePage from '@/components/workspace-page';
import { Form, Head, Link, usePage } from '@inertiajs/react';
import { CircleAlert, CircleCheck } from 'lucide-react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import WorkspacePageHeader from '@/components/workspace-page-header';
import { formatPaisa } from '@/lib/money';
import { admissionStore, show } from '@/routes/member-register';

type Method = 'cash' | 'bank' | 'bkash' | 'nagad' | 'other';
type Copy = Record<string, string> & {
    methods: Record<Method, string>;
    blockers: Record<string, string>;
};
type Props = {
    copy: Copy;
    member: { id: number; number: string; name: string | null; status: string };
    policy: {
        fee: string;
        units: number;
        unit: string | null;
        shares: string;
        total: string;
    } | null;
    receipt: {
        number: string;
        amount: string;
        date: string;
        method: Method;
        printUrl: string | null;
    } | null;
    blockers: string[];
    accounts: { id: number; name: string }[];
    methods: Method[];
    today: string;
    requestKey: string;
};

const selectClass = 'min-h-12 rounded-xl border bg-background px-3';

export default function MemberAdmission({
    copy,
    member,
    policy,
    receipt,
    blockers,
    accounts,
    methods,
    today,
    requestKey,
}: Props) {
    const { appLocale } = usePage().props;
    const money = (paisa: string) => formatPaisa(paisa, appLocale);
    const [method, setMethod] = useState<Method>('cash');
    const [confirmed, setConfirmed] = useState(false);

    return (
        <WorkspacePage>
            <Head title={copy.title} />
            <WorkspacePageHeader title={copy.title} />
            <section className="rounded-2xl border bg-card p-4">
                <h2 className="text-lg font-semibold">
                    <bdi>{member.name}</bdi>
                </h2>
                <p className="text-muted-foreground">
                    {copy.member_number}: <bdi>{member.number}</bdi>
                </p>
            </section>

            {receipt !== null && (
                <section
                    className="space-y-2 rounded-2xl border-2 border-primary bg-card p-4"
                    role="status"
                >
                    <h2 className="flex items-center gap-2 text-lg font-semibold">
                        <CircleCheck className="size-6" aria-hidden />
                        {copy.admitted}
                    </h2>
                    <dl className="grid gap-2 sm:grid-cols-2">
                        {(
                            [
                                ['receipt_number', receipt.number],
                                ['amount', money(receipt.amount)],
                                ['date', receipt.date],
                                ['method', copy.methods[receipt.method]],
                            ] as const
                        ).map(([field, value]) => (
                            <div key={field}>
                                <dt className="text-sm text-muted-foreground">
                                    {copy[field]}
                                </dt>
                                <dd className="font-semibold tabular-nums">
                                    <bdi>{value}</bdi>
                                </dd>
                            </div>
                        ))}
                    </dl>
                    {receipt.printUrl !== null && (
                        <a
                            href={receipt.printUrl}
                            className="inline-flex min-h-12 items-center rounded-xl border px-4 font-medium text-primary"
                        >
                            {copy.print}
                        </a>
                    )}
                </section>
            )}

            {receipt === null && policy !== null && (
                <dl className="grid gap-3 rounded-2xl border bg-card p-4">
                    <div className="flex justify-between gap-3">
                        <dt>{copy.fee}</dt>
                        <dd className="tabular-nums">{money(policy.fee)}</dd>
                    </div>
                    <div className="flex justify-between gap-3">
                        <dt>
                            {copy.shares}
                            {policy.unit !== null && (
                                <span className="block text-sm text-muted-foreground">
                                    {copy.share_detail
                                        .replace(
                                            ':units',
                                            new Intl.NumberFormat(
                                                appLocale === 'bn'
                                                    ? 'bn-BD'
                                                    : 'en-BD',
                                            ).format(policy.units),
                                        )
                                        .replace(':unit', money(policy.unit))}
                                </span>
                            )}
                        </dt>
                        <dd className="tabular-nums">{money(policy.shares)}</dd>
                    </div>
                    <div className="flex justify-between gap-3 border-t pt-3 text-lg font-semibold">
                        <dt>{copy.total}</dt>
                        <dd className="tabular-nums">{money(policy.total)}</dd>
                    </div>
                </dl>
            )}

            {receipt === null && blockers.length > 0 && (
                <section
                    className="space-y-2 rounded-2xl border border-dashed p-4"
                    role="alert"
                >
                    <p className="flex items-center gap-2 font-medium">
                        <CircleAlert className="size-5" aria-hidden />
                        {copy.blocked}
                    </p>
                    <ul className="list-disc space-y-1 ps-6">
                        {blockers.map((blocker) => (
                            <li key={blocker}>{copy.blockers[blocker]}</li>
                        ))}
                    </ul>
                </section>
            )}

            {receipt === null && blockers.length === 0 && policy !== null && (
                <Form
                    {...admissionStore.form(member.id)}
                    className="grid items-start gap-x-4 gap-y-3 rounded-2xl border bg-card p-4 @lg:grid-cols-2 @4xl:grid-cols-3"
                >
                    {({ errors, processing }) => (
                        <>
                            <input
                                type="hidden"
                                name="request_key"
                                value={requestKey}
                            />
                            <label className="grid min-w-0 content-start gap-1">
                                {copy.date}
                                <Input
                                    name="date"
                                    type="date"
                                    max={today}
                                    defaultValue={today}
                                    required
                                    className="min-h-12"
                                />
                            </label>
                            <label className="grid min-w-0 content-start gap-1">
                                {copy.method}
                                <select
                                    name="method"
                                    value={method}
                                    onChange={(event) =>
                                        setMethod(event.target.value as Method)
                                    }
                                    className={selectClass}
                                >
                                    {methods.map((item) => (
                                        <option key={item} value={item}>
                                            {copy.methods[item]}
                                        </option>
                                    ))}
                                </select>
                            </label>
                            <label className="grid min-w-0 content-start gap-1">
                                {copy.account}
                                <select
                                    name="account"
                                    required
                                    defaultValue=""
                                    className={selectClass}
                                >
                                    <option value="" disabled>
                                        {copy.account}
                                    </option>
                                    {accounts.map((account) => (
                                        <option
                                            key={account.id}
                                            value={account.id}
                                        >
                                            {account.name}
                                        </option>
                                    ))}
                                </select>
                                <InputError message={errors.account} />
                            </label>
                            <label className="grid min-w-0 content-start gap-1">
                                {copy.reference}
                                <Input
                                    name="reference"
                                    required={method !== 'cash'}
                                    maxLength={255}
                                    className="min-h-12"
                                    aria-describedby="reference-hint"
                                />
                                <span
                                    id="reference-hint"
                                    className="text-sm text-muted-foreground"
                                >
                                    {copy.reference_hint}
                                </span>
                                <InputError message={errors.reference} />
                            </label>
                            <label className="col-span-full flex min-h-12 items-center gap-3">
                                <input
                                    type="checkbox"
                                    className="size-5"
                                    checked={confirmed}
                                    onChange={(event) =>
                                        setConfirmed(event.target.checked)
                                    }
                                />
                                {copy.confirm_check}
                            </label>
                            <InputError
                                className="col-span-full"
                                message={errors.admission}
                            />
                            <Button
                                className="col-span-full min-h-12 justify-self-start"
                                disabled={processing || !confirmed}
                            >
                                {copy.confirm} · {money(policy.total)}
                            </Button>
                            <p className="col-span-full text-sm text-muted-foreground">
                                {copy.retry_hint}
                            </p>
                        </>
                    )}
                </Form>
            )}

            <Button variant="outline" className="min-h-12" asChild>
                <Link href={show(member.id)}>{copy.back}</Link>
            </Button>
        </WorkspacePage>
    );
}
