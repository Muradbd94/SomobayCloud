import { Form, Head, Link } from '@inertiajs/react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { store } from '@/routes/membership-applications';

const fields = [
    { name: 'name_bn', type: 'text', required: true },
    { name: 'name_en', type: 'text', required: false },
    { name: 'mobile', type: 'tel', required: true },
    { name: 'email', type: 'email', required: false },
    { name: 'date_of_birth', type: 'date', required: true },
    { name: 'national_id', type: 'text', required: true },
] as const;

type Props = {
    copy: Record<string, string>;
    applications: {
        data: {
            id: number;
            name_bn: string;
            name_en: string | null;
            status: string;
        }[];
        prev_page_url: string | null;
        next_page_url: string | null;
    };
};

export default function MembershipApplications({ copy, applications }: Props) {
    return (
        <main className="mx-auto w-full max-w-3xl space-y-6 p-4 sm:p-6">
            <Head title={copy.title} />
            <h1 className="text-2xl font-semibold">{copy.title}</h1>
            <Form
                {...store.form()}
                resetOnSuccess
                resetOnError={['national_id']}
                className="grid gap-3 rounded-lg border p-4"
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
                        <Button disabled={processing} className="min-h-12">
                            {copy.submit}
                        </Button>
                    </>
                )}
            </Form>
            <section className="space-y-3">
                <h2 className="text-lg font-medium">{copy.applications}</h2>
                {applications.data.length === 0 ? (
                    <p>{copy.empty}</p>
                ) : (
                    <ul className="divide-y rounded-lg border">
                        {applications.data.map((application) => (
                            <li key={application.id} className="p-4">
                                <p className="font-medium">
                                    {application.name_bn}
                                    {application.name_en &&
                                        ` · ${application.name_en}`}
                                </p>
                                <p className="text-sm text-muted-foreground">
                                    {copy[application.status]}
                                </p>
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
        </main>
    );
}
