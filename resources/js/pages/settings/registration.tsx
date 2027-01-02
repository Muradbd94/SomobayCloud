import RowSerial from '@/components/row-serial';
import { Form, Head, Link } from '@inertiajs/react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { decide, download, store } from '@/routes/registration-review';

type Props = {
    copy: Record<string, string>;
    hasRegistration: boolean;
    reviews: {
        data: {
            id: number;
            number: string;
            activity: 'collection' | 'investment' | null;
            approved: boolean | null;
            canDecide: boolean;
        }[];
        prev_page_url: string | null;
        next_page_url: string | null;
    };
};

export default function Registration({
    copy,
    reviews,
    hasRegistration,
}: Props) {
    return (
        <>
            <Head title={copy.title} />
            <h1 className="text-xl font-semibold">{copy.title}</h1>
            <Form
                {...store.form()}
                resetOnSuccess
                className="grid items-start gap-x-4 gap-y-3 @lg:grid-cols-2 @4xl:grid-cols-3"
            >
                {({ errors, processing }) => (
                    <>
                        {hasRegistration && (
                            <label className="grid min-w-0 content-start gap-1">
                                {copy.kind}
                                <select
                                    name="activity"
                                    className="min-h-12 rounded-md border bg-background px-3"
                                >
                                    <option value="">
                                        {copy.registration}
                                    </option>
                                    <option value="collection">
                                        {copy.collection}
                                    </option>
                                    <option value="investment">
                                        {copy.investment}
                                    </option>
                                </select>
                                <InputError message={errors.activity} />
                            </label>
                        )}
                        <label className="grid min-w-0 content-start gap-1">
                            {copy.number}
                            <Input
                                name="registration_number"
                                maxLength={255}
                                className="min-h-12"
                            />
                            <InputError message={errors.registration_number} />
                        </label>
                        <label className="grid min-w-0 content-start gap-1">
                            {copy.evidence}
                            <Input
                                name="evidence"
                                type="file"
                                accept="application/pdf"
                                required
                                className="min-h-12"
                            />
                            <InputError message={errors.evidence} />
                        </label>
                        <Button
                            disabled={processing}
                            className="col-span-full min-h-12 justify-self-start"
                        >
                            {copy.submit}
                        </Button>
                    </>
                )}
            </Form>
            <ul className="divide-y">
                {reviews.data.map((review, rowIndex) => (
                    <li key={review.id} className="space-y-2 py-3">
                        <RowSerial number={rowIndex + 1} />
                        <p>
                            {review.activity
                                ? copy[review.activity]
                                : copy.registration}{' '}
                            · {review.number} ·{' '}
                            {review.approved === null
                                ? copy.pending
                                : review.approved
                                  ? copy.approved
                                  : copy.rejected}
                        </p>
                        <a
                            href={download(review.id).url}
                            className="inline-flex min-h-12 items-center underline"
                        >
                            {copy.download}
                        </a>
                        {review.canDecide && (
                            <div className="flex flex-wrap gap-2">
                                <Form {...decide.form(review.id)}>
                                    <input
                                        type="hidden"
                                        name="approved"
                                        value="1"
                                    />
                                    <Button className="min-h-12">
                                        {review.activity
                                            ? copy.verify_activity
                                            : copy.approve}
                                    </Button>
                                </Form>
                                <Form {...decide.form(review.id)}>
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
                    </li>
                ))}
            </ul>
            <div className="flex gap-4">
                {reviews.prev_page_url && (
                    <Link href={reviews.prev_page_url}>{copy.previous}</Link>
                )}
                {reviews.next_page_url && (
                    <Link href={reviews.next_page_url}>{copy.next}</Link>
                )}
            </div>
        </>
    );
}
