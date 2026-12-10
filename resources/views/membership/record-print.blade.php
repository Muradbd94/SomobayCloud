<!doctype html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }} – {{ $societyName }}</title>
    <style>
        @page { size: A4; margin: 16mm; }
        :root { color-scheme: light; }
        body { margin: 0; background: #f4f7f5; color: #17251c; font: 1rem/1.6 system-ui, sans-serif; }
        html[lang="bn"] body { font-family: 'Nirmala UI', 'Noto Sans Bengali', system-ui, sans-serif; }
        main, nav { box-sizing: border-box; width: min(100% - 2rem, 48rem); margin: 1rem auto; }
        nav { display: flex; flex-wrap: wrap; gap: .75rem; }
        button, a { display: inline-flex; align-items: center; min-height: 48px; box-sizing: border-box; padding: 0 1rem; border: 1px solid #07583c; border-radius: .75rem; color: #07583c; font: inherit; font-weight: 600; }
        button { background: #07583c; color: white; cursor: pointer; }
        main { padding: clamp(1rem, 5vw, 2.5rem); border: 1px solid #d9e5dd; border-radius: 1rem; background: white; overflow-wrap: anywhere; }
        header { border-bottom: 2px solid #07583c; margin-bottom: 1.25rem; padding-bottom: 1rem; }
        header p, h1, dd { margin: 0; }
        h1 { font-size: clamp(1.25rem, 4vw, 2rem); }
        dl > div { padding: .7rem 0; border-bottom: 1px solid #d9e5dd; break-inside: avoid; }
        dt { font-weight: 600; }
        @media (min-width: 38rem), print {
            dl > div { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 2fr); gap: 1rem; }
        }
        @media print {
            body { background: white; color: black; }
            nav { display: none; }
            main { width: auto; margin: 0; padding: 0; border: 0; }
            header { break-after: avoid; }
        }
    </style>
</head>
<body>
    <nav>
        <a href="{{ $backUrl }}">{{ __('membership-print.back') }}</a>
        <button type="button" onclick="window.print()">{{ __('membership-print.print') }}</button>
    </nav>
    <main>
        <header>
            <p>{{ $societyName }}</p>
            <h1>{{ $title }}</h1>
        </header>
        <dl>
            @foreach ($fields as $label => $value)
                <div>
                    <dt>{{ $label }}</dt>
                    <dd><bdi>{{ $value }}</bdi></dd>
                </div>
            @endforeach
        </dl>
    </main>
</body>
</html>
