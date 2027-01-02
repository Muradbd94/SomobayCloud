import WorkspacePage from '@/components/workspace-page';
import { Head, Link, usePage } from '@inertiajs/react';
import { DataTable, DataTableFilters } from '@/components/data-table';
import type { DataPage } from '@/components/data-table';
import { Button } from '@/components/ui/button';
import WorkspacePageHeader from '@/components/workspace-page-header';
import WorkspaceStatus from '@/components/workspace-status';
import { collectPayment } from '@/routes';
import { contributions, index, show } from '@/routes/member-register';
import { index as applications } from '@/routes/membership-applications';

type MemberRow = {
    id: number;
    number: string;
    status: string;
    nameBn: string | null;
    nameEn: string | null;
    mobile: string | null;
};

type Props = {
    copy: Record<string, string>;
    search: string;
    status: string;
    sort: string;
    collecting: boolean;
    members: DataPage<MemberRow>;
};

export default function MemberRegister({
    copy,
    search,
    status,
    sort,
    collecting,
    members,
}: Props) {
    const { ui } = usePage().props;
    const title = collecting ? ui.collect_payment : copy.title;

    return (
        <WorkspacePage>
            <Head title={title} />
            <WorkspacePageHeader
                title={title}
                action={
                    !collecting && (
                        <Button variant="outline" asChild>
                            <Link href={applications()}>
                                {copy.applications}
                            </Link>
                        </Button>
                    )
                }
            />
            <DataTableFilters
                action={collecting ? collectPayment().url : index().url}
                placeholder={copy.placeholder}
                search={search}
                status={status}
                sort={sort}
                statuses={(collecting ? [] : ['approved', 'active']).map(
                    (value) => ({
                        value,
                        label: copy[value],
                    }),
                )}
            />
            <DataTable
                label={title}
                page={members}
                rowKey={(member) => member.id}
                empty={copy.empty}
                columns={[
                    {
                        title: ui.table_name,
                        cell: (member) => (
                            <>
                                <bdi className="block font-semibold">
                                    {member.nameBn}
                                </bdi>
                                <bdi className="block text-muted-foreground">
                                    {member.nameEn}
                                </bdi>
                            </>
                        ),
                    },
                    {
                        title: ui.table_member_id,
                        cell: (member) => <bdi>{member.number}</bdi>,
                    },
                    {
                        title: ui.table_mobile,
                        cell: (member) => <bdi>{member.mobile}</bdi>,
                    },
                    {
                        title: ui.table_status,
                        cell: (member) => (
                            <WorkspaceStatus
                                label={copy[member.status] ?? member.status}
                                status={member.status}
                            />
                        ),
                    },
                    {
                        title: ui.table_actions,
                        cell: (member) => (
                            <Button
                                variant="outline"
                                asChild
                                className="min-h-12 whitespace-nowrap"
                            >
                                <Link
                                    href={
                                        collecting
                                            ? contributions(member.id)
                                            : show(member.id)
                                    }
                                >
                                    {collecting
                                        ? ui.collect_payment
                                        : ui.row_view}
                                </Link>
                            </Button>
                        ),
                    },
                ]}
            />
        </WorkspacePage>
    );
}
