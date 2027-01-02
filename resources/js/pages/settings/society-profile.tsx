import RowSerial from '@/components/row-serial';
import { Form, Head, Link } from '@inertiajs/react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { decide, store } from '@/routes/society-profile';

const mediaSlots = [
    { name: 'logo', accept: 'image/png,image/jpeg,image/webp' },
    { name: 'favicon', accept: 'image/png,.ico' },
    { name: 'touch_icon', accept: 'image/png' },
    { name: 'landing_image', accept: 'image/png,image/jpeg,image/webp' },
    { name: 'loader', accept: 'image/gif' },
] as const;
type Media = Record<(typeof mediaSlots)[number]['name'], string | null>;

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
    media: Media;
};
type Props = {
    copy: Record<string, string>;
    profile: Profile;
    revision: number;
    media: Media;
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
    media,
    reviews,
}: Props) {
    return (
        <>
            <Head title={copy.title} />
            <h1 className="text-xl font-semibold">{copy.title}</h1>
            <Form
                key={revision}
                {...store.form()}
                className="grid items-start gap-x-4 gap-y-3 @lg:grid-cols-2 @4xl:grid-cols-3"
            >
                {({ errors, processing }) => (
                    <>
                        <input type="hidden" name="revision" value={revision} />
                        <InputError
                            className="col-span-full"
                            message={errors.revision}
                        />
                        {fields.map((field) => (
                            <label
                                key={field.name}
                                className="grid min-w-0 content-start gap-1"
                            >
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
                        <label className="grid min-w-0 content-start gap-1">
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
                        <label className="grid min-w-0 content-start gap-1">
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
                        <fieldset className="col-span-full grid min-w-0 gap-4 rounded-2xl border p-4">
                            <legend className="px-2 font-semibold">
                                {copy.brand_media}
                            </legend>
                            <p className="text-sm text-muted-foreground">
                                {copy.media_help}
                            </p>
                            {mediaSlots.map(({ name, accept }) => (
                                <div
                                    className="grid min-w-0 gap-2 border-b pb-3 last:border-0 last:pb-0"
                                    key={name}
                                >
                                    <label className="grid min-w-0 content-start gap-1">
                                        {copy[name]}
                                        {media[name] && (
                                            <img
                                                src={media[name]}
                                                alt=""
                                                loading="lazy"
                                                className="h-16 max-w-full rounded-lg object-contain object-left"
                                            />
                                        )}
                                        <Input
                                            name={name}
                                            type="file"
                                            accept={accept}
                                        />
                                        <InputError message={errors[name]} />
                                    </label>
                                    {media[name] && (
                                        <label className="flex min-h-12 items-center gap-2 text-sm">
                                            <input
                                                type="checkbox"
                                                name={`reset_media[${name}]`}
                                                value="1"
                                            />
                                            {copy.reset_media_slot}
                                        </label>
                                    )}
                                </div>
                            ))}
                        </fieldset>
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
                    <li key={review.id} className="space-y-3 py-3">
                        <RowSerial number={rowIndex + 1} />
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
                        <div className="flex flex-wrap gap-3">
                            {mediaSlots.map(
                                ({ name }) =>
                                    review.media[name] && (
                                        <figure
                                            key={name}
                                            className="space-y-1 rounded-lg border p-2"
                                        >
                                            <img
                                                src={
                                                    review.media[name] ??
                                                    undefined
                                                }
                                                alt=""
                                                loading="lazy"
                                                className="size-16 object-contain"
                                            />
                                            <figcaption className="text-xs">
                                                {copy[name]}
                                            </figcaption>
                                        </figure>
                                    ),
                            )}
                        </div>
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
