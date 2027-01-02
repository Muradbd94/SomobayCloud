// Keep the zero value outside React-compiled components so it stays a BigInt
// in both the SSR and browser builds.
export const zeroPaisa = BigInt(0);

/**
 * Formats an integer paisa string as BDT without floating-point conversion.
 */
export function formatPaisa(raw: string, appLocale: string): string {
    const locale = appLocale === 'bn' ? 'bn-BD' : 'bn-BD-u-nu-latn';
    const integer = new Intl.NumberFormat(locale, {
        maximumFractionDigits: 0,
    });
    const digits = new Intl.NumberFormat(locale, {
        minimumIntegerDigits: 2,
        useGrouping: false,
    });
    const paisa = BigInt(raw);
    const negative = paisa < 0n;
    const magnitude = negative ? -paisa : paisa;
    const whole = integer.format(magnitude / 100n);
    const fraction = digits.format(magnitude % 100n);

    return `${negative ? '−' : ''}৳ ${whole}.${fraction}`;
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
