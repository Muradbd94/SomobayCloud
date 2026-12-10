import { Form, Head, Link } from '@inertiajs/react';
import InputError from '@/components/input-error';
import WorkspacePageHeader from '@/components/workspace-page-header';
import WorkspaceStatus from '@/components/workspace-status';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { index as memberRegister } from '@/routes/member-register';
import {
    download,
    print as printApplication,
    review,
    store,
    upload,
} from '@/routes/membership-applications';

const fields = [
    { name: 'name_bn', type: 'text', required: true },
    { name: 'name_en', type: 'text', required: false },
    { name: 'mobile', type: 'tel', required: true },
    { name: 'email', type: 'email', required: false },
    { name: 'date_of_birth', type: 'date', required: true },
    { name: 'national_id', type: 'text', required: true },
] as const;

const additionalFields = [
    { name: 'father_name', maxLength: 255 },
    { name: 'mother_name', maxLength: 255 },
    { name: 'spouse_name', maxLength: 255 },
    { name: 'occupation', maxLength: 120 },
    { name: 'alternate_mobile', maxLength: 25 },
    { name: 'present_address', maxLength: 500 },
    { name: 'permanent_address', maxLength: 500 },
] as const;

type Props = {
    copy: Record<string, string>;
    canIntake: boolean;
    applications: {
        data: {
            id: number;
            name_bn: string;
            name_en: string | null;
            status: string;
            documentIds: number[];
            canUpload: boolean;
            canVerify: boolean;
            canDecide: boolean;
        }[];
        prev_page_url: string | null;
        next_page_url: string | null;
    };
};

export default function MembershipApplications({
    copy,
    applications,
    canIntake,
}: Props) {
    return (
        <div className="mx-auto w-full max-w-5xl space-y-6 p-4 sm:p-7">
            <Head title={copy.title} />
            <WorkspacePageHeader
                title={copy.title}
                action={
                    <Button variant="outline" asChild>
                        <Link href={memberRegister()}>{copy.register}</Link>
                    </Button>
                }
            />
            {canIntake && (
                <Form
                    {...store.form()}
                    resetOnSuccess
                    resetOnError={['national_id']}
                    className="grid gap-4 rounded-2xl border bg-card p-4 shadow-xs sm:grid-cols-2 sm:p-6"
                >
                    {({ errors, processing }) => (
                        <>
                            {fields.map(({ name, type, required }) => (
                                <label key={name} className="grid gap-1">
                                    {copy[name]}
                                    <Input
                                        name={name}
                                        type={type}
                                        required={required}
                                        autoComplete="off"
                                        inputMode={
                                            name === 'national_id'
                                                ? 'numeric'
                                                : undefined
                                        }
                                        className="min-h-12"
                                    />
                                    <InputError message={errors[name]} />
                                </label>
                            ))}
                            <details className="rounded-xl border px-3 sm:col-span-2">
                                <summary className="min-h-12 cursor-pointer py-3 font-medium">
                                    {copy.additional_details}
                                </summary>
                                <div className="grid gap-3 pb-4 sm:grid-cols-2">
                                    {additionalFields.map(
                                        ({ name, maxLength }) => (
                                            <label
                                                key={name}
                                                className="grid gap-1"
                                            >
                                                {copy[name]}
                                                <Input
                                                    name={name}
                                                    type={
                                                        name ===
                                                        'alternate_mobile'
                                                            ? 'tel'
                                                            : 'text'
                                                    }
                                                    maxLength={maxLength}
                                                />
                                                <InputError
                                                    message={errors[name]}
                                                />
                                            </label>
                                        ),
                                    )}
                                </div>
                            </details>
                            <Button disabled={processing} className="min-h-12">
                                {copy.submit}
                            </Button>
                        </>
                    )}
                </Form>
            )}
            <section className="space-y-3">
                <h2 className="text-lg font-medium">{copy.applications}</h2>
                {applications.data.length === 0 ? (
                    <p>{copy.empty}</p>
                ) : (
                    <ul className="grid gap-3">
                        {applications.data.map((application) => (
                            <li
                                key={application.id}
                                className="min-w-0 rounded-2xl border bg-card p-4 shadow-xs"
                            >
                                <p className="font-semibold break-words">
                                    {application.name_bn}
                                    {application.name_en &&
                                        ` · ${application.name_en}`}
                                </p>
                                <div className="mt-2">
                                    <WorkspaceStatus
                                        label={
                                            copy[application.status] ??
                                            application.status
                                        }
                                        status={application.status}
                                    />
                                </div>
                                <a
                                    href={printApplication(application.id).url}
                                    className="mr-4 inline-flex min-h-12 items-center font-medium text-primary underline"
                                >
                                    {copy.print}
                                </a>
                                {application.documentIds.map(
                                    (document, index) => (
                                        <a
                                            key={document}
                                            href={
                                                download({
                                                    application: application.id,
                                                    document,
                                                }).url
                                            }
                                            className="mr-4 inline-flex min-h-12 items-center underline"
                                        >
                                            {copy.download} {index + 1}
                                        </a>
                                    ),
                                )}
                                {application.canUpload && (
                                    <Form
                                        {...upload.form(application.id)}
                                        resetOnSuccess
                                        className="grid gap-2 py-2"
                                    >
                                        {({ processing, errors }) => (
                                            <>
                                                <label className="grid gap-1">
                                                    {copy.evidence}
                                                    <Input
                                                        type="file"
                                                        name="evidence"
                                                        accept="application/pdf"
                                                        required
                                                        className="min-h-12"
                                                    />
                                                </label>
                                                <InputError
                                                    message={errors.evidence}
                                                />
                                                <Button
                                                    disabled={processing}
                                                    className="min-h-12"
                                                >
                                                    {copy.upload}
                                                </Button>
                                            </>
                                        )}
                                    </Form>
                                )}
                                {(application.canVerify ||
                                    application.canDecide) && (
                                    <Form
                                        {...review.form(application.id)}
                                        className="py-2"
                                    >
                                        <input
                                            name="decision"
                                            type="hidden"
                                            value={
                                                application.canVerify
                                                    ? 'verified'
                                                    : 'approved'
                                            }
                                        />
                                        <Button className="min-h-12">
                                            {application.canVerify
                                                ? copy.verify
                                                : copy.approve}
                                        </Button>
                                    </Form>
                                )}
                                {application.canDecide && (
                                    <Form
                                        {...review.form(application.id)}
                                        className="grid gap-2 py-2"
                                    >
                                        {({ errors }) => (
                                            <>
                                                <input
                                                    name="decision"
                                                    type="hidden"
                                                    value="rejected"
                                                />
                                                <label className="grid gap-1">
                                                    {copy.reason}
                                                    <Input
                                                        name="reason"
                                                        required
                                                        maxLength={500}
                                                        className="min-h-12"
                                                    />
                                                </label>
                                                <InputError
                                                    message={errors.reason}
                                                />
                                                <Button
                                                    variant="outline"
                                                    className="min-h-12"
                                                >
                                                    {copy.reject}
                                                </Button>
                                            </>
                                        )}
                                    </Form>
                                )}
                            </li>
                        ))}
                    </ul>
                )}
                <div className="flex gap-4">
                    {applications.prev_page_url && (
                        <Link
                            href={applications.prev_page_url}
                            className="inline-flex min-h-12 items-center underline"
                        >
                            {copy.previous}
                        </Link>
                    )}
                    {applications.next_page_url && (
                        <Link
                            href={applications.next_page_url}
                            className="inline-flex min-h-12 items-center underline"
                        >
                            {copy.next}
                        </Link>
                    )}
                </div>
            </section>
        </div>
    );
}
