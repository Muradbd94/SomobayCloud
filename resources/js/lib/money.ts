/**
 * Formats an integer paisa string as BDT without floating-point conversion.
 */
export function formatPaisa(raw: string, appLocale: string): string {
    const locale = appLocale === 'bn' ? 'bn-BD' : 'en-BD';
    const currency = new Intl.NumberFormat(locale, {
        style: 'currency',
        currency: 'BDT',
    });
    const digits = new Intl.NumberFormat(locale, {
        minimumIntegerDigits: 2,
        useGrouping: false,
    });
    const paisa = BigInt(raw);
    const whole = paisa / 100n;
    const fraction = paisa < 0n ? -(paisa % 100n) : paisa % 100n;
    const units = whole === 0n && paisa < 0n ? -0 : whole;

    return currency
        .formatToParts(units)
        .map(({ type, value }) =>
            type === 'fraction' ? digits.format(fraction) : value,
        )
        .join('');
}
