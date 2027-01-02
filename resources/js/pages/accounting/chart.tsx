import WorkspacePage from '@/components/workspace-page';
import RowSerial from '@/components/row-serial';
import { Form, Head, Link } from '@inertiajs/react';
import { CircleCheck, CircleX, Clock, ShieldCheck } from 'lucide-react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import WorkspacePageHeader from '@/components/workspace-page-header';
import { review, store } from '@/routes/ledger-chart';

type AccountType = 'asset' | 'liability' | 'equity' | 'income' | 'expense';
type ChangeAction = 'create' | 'rename' | 'deactivate' | 'reactivate';
type Copy = Record<string, string> & {
    types: Record<AccountType, string>;
    actions: Record<ChangeAction, string>;
};
type Account = {
    id: number;
    code: string;
    name: string;
    type: AccountType;
    active: boolean;
    nonnegative: boolean;
};
type Proposal = {
    id: number;
    evidence: string;
    submitter: string;
    reviewer: string | null;
    decision: string | null;
    approved: boolean | null;
    canReview: boolean;
    items: {
        action: ChangeAction;
        code: string | null;
        name: string;
        type: AccountType | null;
        nonnegative: boolean;
    }[];
};
type Props = {
    copy: Copy;
    canPropose: boolean;
    starterCount: number;
    accounts: Account[];
    proposals: {
        data: Proposal[];
        prev_page_url: string | null;
        next_page_url: string | null;
    };
};

const types: AccountType[] = [
    'asset',
    'liability',
    'equity',
    'income',
    'expense',
];
const changeActions: ChangeAction[] = [
    'create',
    'rename',
    'deactivate',
    'reactivate',
];
const selectClass = 'min-h-12 rounded-xl border bg-background px-3';

export default function LedgerChart({
    copy,
    canPropose,
    starterCount,
    accounts,
    proposals,
}: Props) {
    const [action, setAction] = useState<ChangeAction>('create');
    const choices = accounts.filter((account) =>
        action === 'deactivate'
            ? account.active
            : action === 'reactivate'
              ? !account.active
              : true,
    );

    return (
        <WorkspacePage>
            <Head title={copy.title} />
            <WorkspacePageHeader title={copy.title} />
            <p className="text-muted-foreground">{copy.intro}</p>

            {accounts.length === 0 && <p>{copy.empty_chart}</p>}
            {types.map((type) => {
                const rows = accounts.filter(
                    (account) => account.type === type,
                );

                return (
                    rows.length > 0 && (
                        <section
                            key={type}
                            className="rounded-2xl border bg-card p-4"
                        >
                            <h2 className="mb-2 font-semibold">
                                {copy.types[type]}
                            </h2>
                            <ul className="divide-y">
                                {rows.map((account, rowIndex) => (
                                    <li
                                        key={account.id}
                                        className="flex flex-wrap items-center gap-x-3 gap-y-1 py-2"
                                    >
                                        <RowSerial number={rowIndex + 1} />
                                        <span className="font-mono text-sm tabular-nums">
                                            {account.code}
                                        </span>
                                        <bdi
                                            className={
                                                account.active
                                                    ? ''
                                                    : 'text-muted-foreground line-through'
                                            }
                                        >
                                            {account.name}
                                        </bdi>
                                        {account.nonnegative && (
                                            <span className="inline-flex items-center gap-1 text-sm text-muted-foreground">
                                                <ShieldCheck
                                                    className="size-4"
                                                    aria-hidden
                                                />
                                                {copy.nonnegative_short}
                                            </span>
                                        )}
                                        {!account.active && (
                                            <span className="rounded-full border px-2 text-sm">
                                                {copy.inactive}
                                            </span>
                                        )}
                                    </li>
                                ))}
                            </ul>
                        </section>
                    )
                );
            })}

            {canPropose && (
                <Form
                    {...store.form()}
                    resetOnSuccess
                    className="grid gap-3 rounded-2xl border bg-card p-4 sm:grid-cols-2"
                >
                    {({ errors, processing }) => (
                        <>
                            <label className="grid gap-1">
                                {copy.change}
                                <select
                                    name="action"
                                    value={action}
                                    onChange={(event) =>
                                        setAction(
                                            event.target.value as ChangeAction,
                                        )
                                    }
                                    className={selectClass}
                                >
                                    {changeActions.map((item) => (
                                        <option key={item} value={item}>
                                            {copy.actions[item]}
                                        </option>
                                    ))}
                                </select>
                                <InputError message={errors.action} />
                            </label>
                            {action === 'create' ? (
                                <>
                                    <label className="grid gap-1">
                                        {copy.code}
                                        <Input
                                            name="code"
                                            required
                                            maxLength={32}
                                            autoComplete="off"
                                            className="min-h-12"
                                        />
                                        <InputError message={errors.code} />
                                    </label>
                                    <label className="grid gap-1">
                                        {copy.type}
                                        <select
                                            name="type"
                                            required
                                            defaultValue=""
                                            className={selectClass}
                                        >
                                            <option value="" disabled>
                                                {copy.type}
                                            </option>
                                            {types.map((type) => (
                                                <option key={type} value={type}>
                                                    {copy.types[type]}
                                                </option>
                                            ))}
                                        </select>
                                        <InputError message={errors.type} />
                                    </label>
                                    <label className="flex min-h-12 items-center gap-3">
                                        <input
                                            type="checkbox"
                                            name="nonnegative"
                                            value="1"
                                            className="size-5"
                                        />
                                        {copy.nonnegative}
                                        <InputError
                                            message={errors.nonnegative}
                                        />
                                    </label>
                                </>
                            ) : (
                                <label className="grid gap-1">
                                    {copy.account}
                                    <select
                                        name="account"
                                        key={action}
                                        required
                                        defaultValue=""
                                        className={selectClass}
                                    >
                                        <option value="" disabled>
                                            {copy.account}
                                        </option>
                                        {choices.map((account) => (
                                            <option
                                                key={account.id}
                                                value={account.id}
                                            >
                                                {account.code} · {account.name}
                                            </option>
                                        ))}
                                    </select>
                                    <InputError message={errors.account} />
                                </label>
                            )}
                            {(action === 'create' || action === 'rename') && (
                                <>
                                    <label className="grid gap-1">
                                        {copy.name}
                                        <Input
                                            name="name"
                                            required
                                            maxLength={255}
                                            className="min-h-12"
                                        />
                                        <InputError message={errors.name} />
                                    </label>
                                    <label className="grid gap-1">
                                        {copy.name_en}
                                        <Input
                                            name="name_en"
                                            maxLength={255}
                                            className="min-h-12"
                                        />
                                        <InputError message={errors.name_en} />
                                    </label>
                                </>
                            )}
                            <label className="grid gap-1 sm:col-span-2">
                                {copy.evidence}
                                <Input
                                    name="evidence"
                                    required
                                    maxLength={255}
                                    className="min-h-12"
                                />
                                <InputError message={errors.evidence} />
                            </label>
                            <Button
                                className="min-h-12 w-fit"
                                disabled={processing}
                            >
                                {copy.submit}
                            </Button>
                        </>
                    )}
                </Form>
            )}

            {canPropose && starterCount > 0 && (
                <Form
                    {...store.form()}
                    className="grid gap-3 rounded-2xl border border-dashed bg-card p-4"
                >
                    {({ errors, processing }) => (
                        <>
                            <input
                                type="hidden"
                                name="action"
                                value="starter"
                            />
                            <p className="text-sm text-muted-foreground">
                                {copy.starter_help}
                            </p>
                            <label className="grid gap-1">
                                {copy.evidence}
                                <Input
                                    name="evidence"
                                    required
                                    maxLength={255}
                                    className="min-h-12"
                                />
                                <InputError
                                    message={errors.evidence ?? errors.action}
                                />
                            </label>
                            <Button
                                variant="outline"
                                className="min-h-12 w-fit"
                                disabled={processing}
                            >
                                {copy.starter_button} ({starterCount}{' '}
                                {copy.starter_count})
                            </Button>
                        </>
                    )}
                </Form>
            )}

            <h2 className="text-lg font-semibold">{copy.proposals}</h2>
            {proposals.data.length === 0 && <p>{copy.empty}</p>}
            {proposals.data.map((proposal, rowIndex) => {
                const [label, Icon] =
                    proposal.approved === null
                        ? [copy.pending, Clock]
                        : proposal.approved
                          ? [copy.approved, CircleCheck]
                          : [copy.rejected, CircleX];

                return (
                    <section
                        key={proposal.id}
                        className="space-y-3 rounded-2xl border bg-card p-4"
                    >
                        <RowSerial number={rowIndex + 1} />
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <h3 className="font-semibold break-words">
                                <bdi>{proposal.evidence}</bdi>
                            </h3>
                            <span className="inline-flex items-center gap-1.5 rounded-full border px-3 py-1 text-sm">
                                <Icon className="size-4" aria-hidden />
                                {label}
                            </span>
                        </div>
                        <p className="text-sm text-muted-foreground">
                            {copy.submitted_by}: <bdi>{proposal.submitter}</bdi>
                            {proposal.reviewer !== null && (
                                <>
                                    {' · '}
                                    {copy.reviewed_by}:{' '}
                                    <bdi>{proposal.reviewer}</bdi>
                                    {proposal.decision !== null && (
                                        <>
                                            {' · '}
                                            <bdi>{proposal.decision}</bdi>
                                        </>
                                    )}
                                </>
                            )}
                        </p>
                        <ul className="max-h-80 divide-y overflow-y-auto text-sm">
                            {proposal.items.map((item, index) => (
                                <li
                                    key={index}
                                    className="flex flex-wrap gap-x-3 py-2"
                                >
                                    <span className="font-medium">
                                        {copy.actions[item.action]}
                                    </span>
                                    <span className="font-mono tabular-nums">
                                        {item.code}
                                    </span>
                                    <bdi>{item.name}</bdi>
                                    {item.type !== null && (
                                        <span className="text-muted-foreground">
                                            {copy.types[item.type]}
                                        </span>
                                    )}
                                    {item.nonnegative && (
                                        <span className="text-muted-foreground">
                                            {copy.nonnegative_short}
                                        </span>
                                    )}
                                </li>
                            ))}
                        </ul>
                        {proposal.canReview && (
                            <Form
                                {...review.form(proposal.id)}
                                className="grid gap-2 sm:grid-cols-[auto_1fr_auto] sm:items-end"
                            >
                                {({ errors, processing }) => (
                                    <>
                                        <label className="grid gap-1">
                                            {copy.select}
                                            <select
                                                name="approved"
                                                required
                                                defaultValue=""
                                                className={selectClass}
                                            >
                                                <option value="" disabled>
                                                    {copy.select}
                                                </option>
                                                <option value="1">
                                                    {copy.approve}
                                                </option>
                                                <option value="0">
                                                    {copy.reject}
                                                </option>
                                            </select>
                                        </label>
                                        <label className="grid gap-1">
                                            {copy.decision}
                                            <Input
                                                name="decision"
                                                required
                                                maxLength={255}
                                                className="min-h-12"
                                            />
                                        </label>
                                        <Button
                                            className="min-h-12"
                                            disabled={processing}
                                        >
                                            {copy.record_decision}
                                        </Button>
                                        <InputError
                                            className="sm:col-span-3"
                                            message={
                                                errors.approved ??
                                                errors.decision
                                            }
                                        />
                                    </>
                                )}
                            </Form>
                        )}
                    </section>
                );
            })}
            <div className="flex gap-2">
                {proposals.prev_page_url && (
                    <Button variant="outline" asChild>
                        <Link href={proposals.prev_page_url}>
                            {copy.previous}
                        </Link>
                    </Button>
                )}
                {proposals.next_page_url && (
                    <Button variant="outline" asChild>
                        <Link href={proposals.next_page_url}>{copy.next}</Link>
                    </Button>
                )}
            </div>
        </WorkspacePage>
    );
}
