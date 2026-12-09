import { Form, Head, Link } from '@inertiajs/react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { decide, store } from '@/routes/society-profile';

const fields = [
    { name: 'name_bn', required: true },
    { name: 'name_en', required: true },
    { name: 'address_bn', required: false },
    { name: 'address_en', required: false },
    { name: 'contact_email', type: 'email', required: false },
    { name: 'contact_phone', type: 'tel', required: false },
    { name: 'fiscal_start_month', inputMode: 'numeric', required: true },
    { name: 'fiscal_start_day', inputMode: 'numeric', required: true },
] as const;

type Profile = Record<
    (typeof fields)[number]['name'],
    string | number | null
> & {
    default_locale?: 'bn' | 'en' | null;
    date_style?: 'short' | 'medium' | 'long';
};
type Review = {
    id: number;
    profile: Profile;
    approved: boolean | null;
    current: boolean;
    canDecide: boolean;
    logoUrl: string | null;
};
type Props = {
    copy: Record<string, string>;
    profile: Profile;
    revision: number;
    logoUrl: string | null;
    reviews: {
        data: Review[];
        prev_page_url: string | null;
        next_page_url: string | null;
    };
};

export default function SocietyProfile({
    copy,
    profile,
    revision,
    logoUrl,
    reviews,
}: Props) {
    return (
        <>
            <Head title={copy.title} />
            <h1 className="text-xl font-semibold">{copy.title}</h1>
            <Form key={revision} {...store.form()} className="grid gap-3">
                {({ errors, processing }) => (
                    <>
                        <input type="hidden" name="revision" value={revision} />
                        <InputError message={errors.revision} />
                        {fields.map((field) => (
                            <label key={field.name} className="grid gap-1">
                                {copy[field.name]}
                                <Input
                                    name={field.name}
                                    defaultValue={profile[field.name] ?? ''}
                                    required={field.required}
                                    type={'type' in field ? field.type : 'text'}
                                    inputMode={
                                        'inputMode' in field
                                            ? field.inputMode
                                            : undefined
                                    }
                                    className="min-h-12"
                                />
                                <InputError message={errors[field.name]} />
                            </label>
                        ))}
                        <label className="grid gap-1">
                            {copy.default_locale}
                            <select
                                name="default_locale"
                                defaultValue={profile.default_locale ?? 'bn'}
                                className="min-h-12 rounded-md border bg-background px-3"
                            >
                                <option value="bn" lang="bn">
                                    বাংলা
                                </option>
                                <option value="en" lang="en">
                                    English
                                </option>
                            </select>
                            <InputError message={errors.default_locale} />
                        </label>
                        <label className="grid gap-1">
                            {copy.date_style}
                            <select
                                name="date_style"
                                defaultValue={profile.date_style ?? 'medium'}
                                className="min-h-12 rounded-md border bg-background px-3"
                            >
                                <option value="short">{copy.date_short}</option>
                                <option value="medium">
                                    {copy.date_medium}
                                </option>
                                <option value="long">{copy.date_long}</option>
                            </select>
                            <InputError message={errors.date_style} />
                        </label>
                        <label className="grid gap-1">
                            {copy.logo}
                            {logoUrl && (
                                <img
                                    src={logoUrl}
                                    alt=""
                                    className="size-20 object-contain"
                                />
                            )}
                            <Input
                                name="logo"
                                type="file"
                                accept="image/png,image/jpeg,image/webp"
                                className="min-h-12"
                            />
                            <InputError message={errors.logo} />
                        </label>
                        <Button disabled={processing} className="min-h-12">
                            {copy.submit}
                        </Button>
                    </>
                )}
            </Form>
            <ul className="divide-y">
                {reviews.data.map((review) => (
                    <li key={review.id} className="space-y-3 py-3">
                        <p className="font-medium">
                            {review.approved === null
                                ? copy.pending
                                : review.approved
                                  ? copy.approved
                                  : copy.rejected}
                        </p>
                        <dl className="grid grid-cols-2 gap-2 text-sm">
                            {fields.map(({ name }) => (
                                <div key={name}>
                                    <dt>{copy[name]}</dt>
                                    <dd>{review.profile[name] ?? '—'}</dd>
                                </div>
                            ))}
                        </dl>
                        {review.profile.default_locale && (
                            <p className="text-sm">
                                {copy.default_locale} ·{' '}
                                {review.profile.default_locale === 'en'
                                    ? 'English'
                                    : 'বাংলা'}
                            </p>
                        )}
                        {review.profile.date_style && (
                            <p className="text-sm">
                                {copy.date_style} ·{' '}
                                {copy[`date_${review.profile.date_style}`]}
                            </p>
                        )}
                        {review.logoUrl && (
                            <img
                                src={review.logoUrl}
                                alt={copy.logo}
                                className="size-20 object-contain"
                            />
                        )}
                        {review.canDecide && (
                            <div className="flex flex-wrap gap-2">
                                {review.current ? (
                                    <Form {...decide.form(review.id)}>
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
                                    <p className="text-sm">{copy.stale}</p>
                                )}
                                <Form {...decide.form(review.id)}>
                                    <input
                                        type="hidden"
                                        name="approved"
                                        value="0"
                                    />
                                    <Button
                                        className="min-h-12"
                                        variant="outline"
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
