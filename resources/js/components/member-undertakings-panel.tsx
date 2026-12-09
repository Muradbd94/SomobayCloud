import { Form, Link } from '@inertiajs/react';
import { Download } from 'lucide-react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    undertakingsDecide,
    undertakingsDownload,
    undertakingsStore,
} from '@/routes/member-register';

export type UndertakingsProps = {
    undertakingCopy: Record<string, string>;
    undertakingRevision: number;
    currentUndertakingId: number | null;
    undertakings: {
        data: {
            id: number;
            templateReference: string;
            acceptedOn: string;
            revision: number | null;
            pending: boolean;
            rejectionReason: string | null;
            canReview: boolean;
            canApprove: boolean;
        }[];
        prev_page_url: string | null;
        next_page_url: string | null;
    };
};

export default function UndertakingsPanel({
    undertakingCopy: copy,
    undertakingRevision,
    currentUndertakingId,
    undertakings,
    memberId,
    canManage,
}: UndertakingsProps & { memberId: number; canManage: boolean }) {
    const download = (id: number) =>
        undertakingsDownload({ member: memberId, undertaking: id }).url;

    return (
        <section
            className="space-y-5 rounded-2xl border bg-card p-4 sm:p-6"
            aria-labelledby="undertakings-title"
        >
            <div className="space-y-2">
                <h2 id="undertakings-title" className="text-xl font-semibold">
                    {copy.title}
                </h2>
                {currentUndertakingId === null ? (
                    <p className="text-sm text-muted-foreground">{copy.none}</p>
                ) : (
                    <a
                        href={download(currentUndertakingId)}
                        className="inline-flex min-h-12 items-center gap-2 rounded-lg bg-accent px-3 text-sm font-semibold text-primary"
                    >
                        <Download className="size-4" aria-hidden />
                        {copy.current} · {copy.version} {undertakingRevision}
                    </a>
                )}
            </div>

            {canManage && (
                <details className="rounded-xl border px-4">
                    <summary className="min-h-12 cursor-pointer py-3 font-semibold">
                        {copy.new}
                    </summary>
                    <Form
                        {...undertakingsStore.form(memberId)}
                        resetOnSuccess
                        className="grid gap-3 pb-4"
                    >
                        {({ errors, processing }) => (
                            <>
                                <input
                                    type="hidden"
                                    name="revision"
                                    value={undertakingRevision}
                                />
                                <InputError message={errors.revision} />
                                <label className="grid gap-1 text-sm">
                                    {copy.reference}
                                    <Input
                                        name="template_reference"
                                        maxLength={100}
                                        required
                                        className="min-h-12"
                                    />
                                    <InputError
                                        message={errors.template_reference}
                                    />
                                </label>
                                <label className="grid gap-1 text-sm">
                                    {copy.accepted_on}
                                    <Input
                                        name="accepted_on"
                                        type="date"
                                        required
                                        className="min-h-12"
                                    />
                                    <InputError message={errors.accepted_on} />
                                </label>
                                <label className="grid gap-1 text-sm">
                                    {copy.file}
                                    <Input
                                        name="signed_evidence"
                                        type="file"
                                        accept="application/pdf,.pdf"
                                        required
                                        className="min-h-12 py-3"
                                    />
                                    <InputError
                                        message={errors.signed_evidence}
                                    />
                                </label>
                                <Button
                                    disabled={processing}
                                    className="min-h-12 justify-self-start"
                                >
                                    {copy.submit}
                                </Button>
                            </>
                        )}
                    </Form>
                </details>
            )}

            {undertakings.data.length > 0 && (
                <div className="space-y-3">
                    <h3 className="font-semibold">{copy.history}</h3>
                    {undertakings.data.map((record) => (
                        <article
                            key={record.id}
                            className="space-y-2 rounded-xl border p-4"
                        >
                            <p className="font-semibold break-words">
                                {record.templateReference}
                            </p>
                            <p className="text-sm text-muted-foreground">
                                <time dateTime={record.acceptedOn}>
                                    {record.acceptedOn}
                                </time>
                                {' · '}
                                {record.pending
                                    ? copy.pending
                                    : record.revision === null
                                      ? copy.rejected
                                      : `${copy.version} ${record.revision}`}
                            </p>
                            {record.rejectionReason && (
                                <p className="text-sm break-words">
                                    {record.rejectionReason}
                                </p>
                            )}
                            <a
                                href={download(record.id)}
                                className="inline-flex min-h-12 items-center gap-2 text-sm font-semibold text-primary underline"
                            >
                                <Download className="size-4" aria-hidden />
                                {copy.download}
                            </a>

                            {record.canReview && (
                                <Form
                                    {...undertakingsDecide.form({
                                        member: memberId,
                                        undertaking: record.id,
                                    })}
                                    className="grid gap-2 border-t pt-3"
                                >
                                    {({ errors, processing }) => (
                                        <>
                                            <InputError
                                                message={errors.decision}
                                            />
                                            <label className="grid gap-1 text-sm">
                                                {copy.reason}
                                                <Input
                                                    name="reason"
                                                    maxLength={500}
                                                    className="min-h-12"
                                                />
                                                <InputError
                                                    message={errors.reason}
                                                />
                                            </label>
                                            {!record.canApprove && (
                                                <p className="text-sm text-muted-foreground">
                                                    {copy.stale}
                                                </p>
                                            )}
                                            <div className="flex flex-wrap gap-2">
                                                {record.canApprove && (
                                                    <Button
                                                        name="decision"
                                                        value="approve"
                                                        disabled={processing}
                                                        className="min-h-12"
                                                    >
                                                        {copy.approve}
                                                    </Button>
                                                )}
                                                <Button
                                                    name="decision"
                                                    value="reject"
                                                    disabled={processing}
                                                    variant="outline"
                                                    className="min-h-12"
                                                >
                                                    {copy.reject}
                                                </Button>
                                            </div>
                                        </>
                                    )}
                                </Form>
                            )}
                        </article>
                    ))}
                </div>
            )}

            <div className="flex gap-4">
                {undertakings.prev_page_url && (
                    <Link
                        href={undertakings.prev_page_url}
                        className="inline-flex min-h-12 items-center underline"
                    >
                        {copy.previous}
                    </Link>
                )}
                {undertakings.next_page_url && (
                    <Link
                        href={undertakings.next_page_url}
                        className="inline-flex min-h-12 items-center underline"
                    >
                        {copy.next}
                    </Link>
                )}
            </div>
        </section>
    );
}
