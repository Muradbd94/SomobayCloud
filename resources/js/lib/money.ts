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

const bengaliDigits: Record<string, string> = {
    '০': '0',
    '১': '1',
    '২': '2',
    '৩': '3',
    '৪': '4',
    '৫': '5',
    '৬': '6',
    '৭': '7',
    '৮': '8',
    '৯': '9',
};

/**
 * Mirrors App\Support\Money::parseTaka for live totals; the server remains authoritative.
 */
export function parseTaka(value: string): bigint | null {
    const normalized = value
        .trim()
        .replace(/[০-৯]/g, (digit) => bengaliDigits[digit])
        .replace(/[,\s]/g, '');
    const match = /^(\d{1,11})(?:\.(\d{1,2}))?$/.exec(normalized);

    if (match === null) {
        return null;
    }

    return BigInt(match[1]) * 100n + BigInt((match[2] ?? '0').padEnd(2, '0'));
}
