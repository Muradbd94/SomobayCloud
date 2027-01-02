<!doctype html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('receipt.title') }} {{ $number }} – {{ $societyName }}</title>
    @vite(['resources/css/app.css'])
    <style>
        @page { size: {{ $paper === '80mm' ? '80mm auto' : strtoupper($paper) }}; margin: {{ $paper === '80mm' ? '3mm' : '10mm' }}; }
        :root { color-scheme: light; }
        body { margin: 0; background: #f5f7f6; color: #17251c; font: 1rem/1.5 'Inter', system-ui, sans-serif; }
        html[lang="bn"] body { font-family: 'Hind Siliguri', 'Nirmala UI', 'Noto Sans Bengali', system-ui, sans-serif; }
        nav, .receipt { box-sizing: border-box; width: min(100% - 2rem, {{ $paper === '80mm' ? '80mm' : '40rem' }}); margin: 1rem auto; }
        nav { display: flex; flex-wrap: wrap; gap: .5rem; }
        nav a, nav button { display: inline-flex; align-items: center; min-height: 48px; padding: 0 1rem; border: 1px solid #07583c; border-radius: .75rem; color: #07583c; background: white; font: inherit; font-weight: 600; text-decoration: none; cursor: pointer; }
        nav button { background: #07583c; color: white; }
        nav a[aria-current="true"] { background: #e7f2ec; }
        .receipt { padding: {{ $paper === '80mm' ? '.5rem' : '1.5rem' }}; border: 1px solid #e2e8f0; border-radius: 1rem; background: white; overflow-wrap: anywhere; font-size: {{ $paper === '80mm' ? '.85rem' : '1rem' }}; }
        header { display: flex; gap: .75rem; align-items: center; border-bottom: 2px solid #07583c; padding-bottom: .75rem; margin-bottom: .75rem; }
        header img { width: 3.5rem; height: 3.5rem; object-fit: contain; }
        h1, h2, p { margin: 0; }
        h1 { font-size: 1.15em; font-weight: 700; }
        h2 { font-size: 1.1em; font-weight: 700; margin: .5rem 0; text-align: center; }
        .copy { display: inline-block; margin-top: .25rem; padding: .1rem .6rem; border: 2px solid #17251c; border-radius: .5rem; font-weight: 700; }
        dl { display: grid; grid-template-columns: auto 1fr; gap: .25rem .75rem; margin: .5rem 0; }
        dt { color: #475569; }
        dd { margin: 0; font-weight: 600; }
        table { width: 100%; border-collapse: collapse; margin: .5rem 0; }
        td { padding: .35rem 0; border-bottom: 1px solid #e2e8f0; }
        td:last-child { text-align: end; white-space: nowrap; font-variant-numeric: tabular-nums; }
        tfoot td { border-bottom: 0; border-top: 2px solid #17251c; font-weight: 700; }
        .words { padding: .5rem; border: 1px dashed #64748b; border-radius: .5rem; }
        .signatures { display: grid; grid-template-columns: repeat({{ $paper === '80mm' ? 1 : 2 }}, 1fr); gap: 1.5rem; margin-top: 2.5rem; }
        .signatures div { border-top: 1px solid #17251c; padding-top: .25rem; text-align: center; font-size: .9em; }
        .note { margin-top: 1rem; color: #475569; font-size: .8em; }
        .reversed { margin: .5rem 0; padding: .5rem; border: 3px double #dc2626; border-radius: .5rem; color: #dc2626; font-weight: 700; text-align: center; font-size: 1.2em; }
        @media print {
            body { background: white; color: black; }
            nav { display: none; }
            .receipt { width: auto; margin: 0; border: 0; padding: 0; }
        }
    </style>
</head>
<body>
    <nav aria-label="{{ __('receipt.paper') }}">
        <a href="{{ $backUrl }}">{{ __('receipt.back') }}</a>
        @unless ($preview)
            @foreach ($papers as $option)
                <a href="?paper={{ $option }}" @if ($option === $paper) aria-current="true" @endif>{{ __('receipt.papers.'.$option) }}</a>
            @endforeach
            <button type="button" onclick="window.print()">{{ __('receipt.print') }}</button>
        @endunless
    </nav>
    <article class="receipt">
        <header>
            @if ($logoUrl)
                <img src="{{ $logoUrl }}" alt="">
            @endif
            <div>
                <h1>{{ $societyName }}</h1>
                @if ($registration)
                    <p>{{ __('receipt.registration') }}: <bdi>{{ $registration }}</bdi></p>
                @endif
                @if ($address)
                    <p>{{ $address }}</p>
                @endif
            </div>
        </header>
        <h2>{{ __('receipt.title') }}</h2>
        @if ($preview)
            <p class="reversed">{{ __('receipt.preview') }}</p>
        @endif
        @if ($reversed)
            <p class="reversed" role="status">{{ __('receipt.reversed') }}</p>
        @endif
        @if ($copyNumber > 1)
            <p style="text-align:center"><span class="copy">{{ __('receipt.duplicate', ['copy' => app()->isLocale('bn') ? strtr((string) $copyNumber, ['0' => '০', '1' => '১', '2' => '২', '3' => '৩', '4' => '৪', '5' => '৫', '6' => '৬', '7' => '৭', '8' => '৮', '9' => '৯']) : $copyNumber]) }}</span></p>
        @endif
        <dl>
            <dt>{{ __('receipt.number') }}</dt><dd><bdi>{{ $number }}</bdi></dd>
            <dt>{{ __('receipt.date') }}</dt><dd>{{ $date }}</dd>
            <dt>{{ __('receipt.member_number') }}</dt><dd><bdi>{{ $memberNumber }}</bdi></dd>
            <dt>{{ __('receipt.member_name') }}</dt><dd><bdi>{{ $memberName }}</bdi></dd>
            <dt>{{ __('receipt.category') }}</dt><dd>{{ $category }}</dd>
        </dl>
        <table>
            <thead><tr><th scope="col">{{ __('interface.table_serial') }}</th><th colspan="2"><span>{{ __('receipt.category') }}</span></th></tr></thead>
            <tbody>
                @foreach ($lines as [$label, $amount])
                    <tr><td>{{ $loop->iteration }}</td><td>{{ $label }}</td><td>{{ $amount }}</td></tr>
                @endforeach
            </tbody>
            <tfoot>
                <tr><td colspan="2">{{ __('receipt.total') }}</td><td>{{ $total }}</td></tr>
            </tfoot>
        </table>
        <p class="words"><strong>{{ __('receipt.in_words') }}:</strong> {{ $words }}</p>
        <dl>
            <dt>{{ __('receipt.method') }}</dt><dd>{{ $method }}</dd>
            @if ($reference)
                <dt>{{ __('receipt.reference') }}</dt><dd><bdi>{{ $reference }}</bdi></dd>
            @endif
            <dt>{{ __('receipt.collector') }}</dt><dd><bdi>{{ $collector }}</bdi></dd>
        </dl>
        <div class="signatures">
            <div>{{ __('receipt.collector_signature') }}</div>
            <div>{{ __('receipt.seal') }}</div>
        </div>
        <p class="note">{{ __('receipt.note') }}</p>
    </article>
</body>
</html>
