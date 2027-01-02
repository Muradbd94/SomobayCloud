import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import ConfirmSubmit from '@/components/confirm-submit';
import WorkspacePage from '@/components/workspace-page';
import { Form, Head, Link, usePage } from '@inertiajs/react';
import { Archive, Eye, Pencil, Trash2 } from 'lucide-react';
import { DataTable, DataTableFilters } from '@/components/data-table';
import type { DataPage } from '@/components/data-table';
import InputError from '@/components/input-error';
import WorkspacePageHeader from '@/components/workspace-page-header';
import WorkspaceStatus from '@/components/workspace-status';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { index as memberRegister } from '@/routes/member-register';
import {
    destroy,
    download,
    index,
    print as printApplication,
    review,
    store,
    update,
    upload,
    withdraw,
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
    search: string;
    status: string;
    sort: string;
    applications: DataPage<{
        id: number;
        name_bn: string;
        name_en: string | null;
        status: string;
        documentIds: number[];
        canUpload: boolean;
        canEdit: boolean;
        editMobile: string | null;
        canWithdraw: boolean;
        canVerify: boolean;
        canDecide: boolean;
    }>;
};

export default function MembershipApplications({
    copy,
    applications,
    canIntake,
    search,
    status,
    sort,
}: Props) {
    const { ui } = usePage().props;
    return (
        <WorkspacePage>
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
                    className="grid items-start gap-x-4 gap-y-3 rounded-2xl border bg-card p-4 shadow-xs sm:p-6 @lg:grid-cols-2 @4xl:grid-cols-3"
                >
                    {({ errors, processing }) => (
                        <>
                            {fields.map(({ name, type, required }) => (
                                <label
                                    key={name}
                                    className="grid min-w-0 content-start gap-1"
                                >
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
                            <details className="col-span-full rounded-xl border px-3">
                                <summary className="min-h-12 cursor-pointer py-3 font-medium">
                                    {copy.additional_details}
                                </summary>
                                <div className="grid gap-3 pb-4 sm:grid-cols-2">
                                    {additionalFields.map(
                                        ({ name, maxLength }) => (
                                            <label
                                                key={name}
                                                className="grid min-w-0 content-start gap-1"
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
                            <Button
                                disabled={processing}
                                className="col-span-full min-h-12 justify-self-start"
                            >
                                {copy.submit}
                            </Button>
                        </>
                    )}
                </Form>
            )}
            <section className="space-y-3">
                <h2 className="text-lg font-medium">{copy.applications}</h2>
                <DataTableFilters
                    action={index().url}
                    placeholder={ui.table_name}
                    search={search}
                    status={status}
                    sort={sort}
                    statuses={[
                        'pending',
                        'verified',
                        'approved',
                        'rejected',
                        'withdrawn',
                    ].map((value) => ({ value, label: copy[value] }))}
                />
                <DataTable
                    label={copy.applications}
                    page={applications}
                    rowKey={(application) => application.id}
                    empty={copy.empty}
                    columns={[
                        {
                            title: ui.table_name,
                            cell: (application) => (
                                <>
                                    <bdi className="block font-semibold">
                                        {application.name_bn}
                                    </bdi>
                                    <bdi className="block text-muted-foreground">
                                        {application.name_en}
                                    </bdi>
                                </>
                            ),
                        },
                        {
                            title: ui.table_status,
                            cell: (application) => (
                                <WorkspaceStatus
                                    label={
                                        copy[application.status] ??
                                        application.status
                                    }
                                    status={application.status}
                                />
                            ),
                        },
                        {
                            title: ui.table_actions,
                            cell: (application) => (
                                <div className="space-y-2">
                                    <Button
                                        asChild
                                        variant="outline"
                                        className="min-h-12"
                                    >
                                        <a
                                            href={
                                                printApplication(application.id)
                                                    .url
                                            }
                                        >
                                            <Eye aria-hidden />
                                            {ui.row_view}
                                        </a>
                                    </Button>
                                    {application.canEdit && (
                                        <Dialog>
                                            <DialogTrigger asChild>
                                                <Button variant="outline">
                                                    <Pencil aria-hidden />
                                                    {ui.row_edit}
                                                </Button>
                                            </DialogTrigger>
                                            <DialogContent className="max-h-[85dvh] overflow-y-auto">
                                                <DialogTitle>
                                                    {ui.row_edit}
                                                </DialogTitle>
                                                <DialogDescription>
                                                    <bdi>
                                                        {application.name_bn}
                                                    </bdi>
                                                </DialogDescription>
                                                <Form
                                                    {...update.form(
                                                        application.id,
                                                    )}
                                                    className="grid gap-2"
                                                >
                                                    {({
                                                        errors,
                                                        processing,
                                                    }) => (
                                                        <>
                                                            <label className="grid gap-1">
                                                                {copy.name_bn}
                                                                <Input
                                                                    name="name_bn"
                                                                    defaultValue={
                                                                        application.name_bn
                                                                    }
                                                                    required
                                                                    maxLength={
                                                                        255
                                                                    }
                                                                />
                                                                <InputError
                                                                    message={
                                                                        errors.name_bn
                                                                    }
                                                                />
                                                            </label>
                                                            <label className="grid gap-1">
                                                                {copy.name_en}
                                                                <Input
                                                                    name="name_en"
                                                                    defaultValue={
                                                                        application.name_en ??
                                                                        ''
                                                                    }
                                                                    maxLength={
                                                                        255
                                                                    }
                                                                />
                                                                <InputError
                                                                    message={
                                                                        errors.name_en
                                                                    }
                                                                />
                                                            </label>
                                                            <label className="grid gap-1">
                                                                {copy.mobile}
                                                                <Input
                                                                    name="mobile"
                                                                    type="tel"
                                                                    defaultValue={
                                                                        application.editMobile ??
                                                                        ''
                                                                    }
                                                                    required
                                                                />
                                                                <InputError
                                                                    message={
                                                                        errors.mobile
                                                                    }
                                                                />
                                                            </label>
                                                            <Button
                                                                className="min-h-12"
                                                                disabled={
                                                                    processing
                                                                }
                                                            >
                                                                {ui.row_save}
                                                            </Button>
                                                        </>
                                                    )}
                                                </Form>
                                            </DialogContent>
                                        </Dialog>
                                    )}
                                    {application.canEdit && (
                                        <Form {...destroy.form(application.id)}>
                                            {({ processing }) => (
                                                <ConfirmSubmit
                                                    label={copy.delete_draft}
                                                    description={
                                                        copy.confirm_delete_draft
                                                    }
                                                    icon={
                                                        <Trash2 aria-hidden />
                                                    }
                                                    disabled={processing}
                                                />
                                            )}
                                        </Form>
                                    )}
                                    {application.canWithdraw &&
                                        !application.canEdit && (
                                            <Form
                                                {...withdraw.form(
                                                    application.id,
                                                )}
                                            >
                                                {({ processing }) => (
                                                    <ConfirmSubmit
                                                        label={copy.withdraw}
                                                        description={
                                                            copy.confirm_withdraw
                                                        }
                                                        icon={
                                                            <Archive
                                                                aria-hidden
                                                            />
                                                        }
                                                        disabled={processing}
                                                    />
                                                )}
                                            </Form>
                                        )}
                                    {(application.canUpload ||
                                        application.canVerify ||
                                        application.canDecide ||
                                        application.documentIds.length > 0) && (
                                        <Dialog>
                                            <DialogTrigger asChild>
                                                <Button variant="outline">
                                                    {ui.table_actions}
                                                </Button>
                                            </DialogTrigger>
                                            <DialogContent className="max-h-[85dvh] overflow-y-auto">
                                                <DialogTitle>
                                                    {ui.table_actions}
                                                </DialogTitle>
                                                <DialogDescription>
                                                    <bdi>
                                                        {application.name_bn}
                                                    </bdi>
                                                </DialogDescription>
                                                {application.documentIds.map(
                                                    (document, index) => (
                                                        <a
                                                            key={document}
                                                            href={
                                                                download({
                                                                    application:
                                                                        application.id,
                                                                    document,
                                                                }).url
                                                            }
                                                            className="mr-4 inline-flex min-h-12 items-center underline"
                                                        >
                                                            {copy.download}{' '}
                                                            {index + 1}
                                                        </a>
                                                    ),
                                                )}
                                                {application.canUpload && (
                                                    <Form
                                                        {...upload.form(
                                                            application.id,
                                                        )}
                                                        resetOnSuccess
                                                        className="grid gap-2 py-2"
                                                    >
                                                        {({
                                                            processing,
                                                            errors,
                                                        }) => (
                                                            <>
                                                                <label className="grid gap-1">
                                                                    {
                                                                        copy.evidence
                                                                    }
                                                                    <Input
                                                                        type="file"
                                                                        name="evidence"
                                                                        accept="application/pdf"
                                                                        required
                                                                        className="min-h-12"
                                                                    />
                                                                </label>
                                                                <InputError
                                                                    message={
                                                                        errors.evidence
                                                                    }
                                                                />
                                                                <Button
                                                                    disabled={
                                                                        processing
                                                                    }
                                                                    className="min-h-12"
                                                                >
                                                                    {
                                                                        copy.upload
                                                                    }
                                                                </Button>
                                                            </>
                                                        )}
                                                    </Form>
                                                )}
                                                {(application.canVerify ||
                                                    application.canDecide) && (
                                                    <Form
                                                        {...review.form(
                                                            application.id,
                                                        )}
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
                                                        {...review.form(
                                                            application.id,
                                                        )}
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
                                                                    {
                                                                        copy.reason
                                                                    }
                                                                    <Input
                                                                        name="reason"
                                                                        required
                                                                        maxLength={
                                                                            500
                                                                        }
                                                                        className="min-h-12"
                                                                    />
                                                                </label>
                                                                <InputError
                                                                    message={
                                                                        errors.reason
                                                                    }
                                                                />
                                                                <Button
                                                                    variant="outline"
                                                                    className="min-h-12"
                                                                >
                                                                    {
                                                                        copy.reject
                                                                    }
                                                                </Button>
                                                            </>
                                                        )}
                                                    </Form>
                                                )}
                                            </DialogContent>
                                        </Dialog>
                                    )}
                                </div>
                            ),
                        },
                    ]}
                />
            </section>
        </WorkspacePage>
    );
}
