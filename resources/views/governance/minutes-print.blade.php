<!doctype html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $meeting->title }} – {{ $societyName }}</title>
    @vite(['resources/css/app.css'])
    <style>
        @page { size: A4; margin: 16mm; }
        body { margin: 0; background: #f5f7f6; color: #17251c; font: 1rem/1.6 'Inter', system-ui, sans-serif; }
        html[lang="bn"] body { font-family: 'Hind Siliguri', 'Nirmala UI', 'Noto Sans Bengali', system-ui, sans-serif; }
        nav, main { box-sizing: border-box; width: min(100% - 2rem, 48rem); margin: 1rem auto; }
        nav { display: flex; gap: .5rem; }
        nav a, nav button { display: inline-flex; align-items: center; min-height: 48px; padding: 0 1rem; border: 1px solid #07583c; border-radius: .75rem; color: #07583c; background: white; font: inherit; font-weight: 600; text-decoration: none; cursor: pointer; }
        nav button { background: #07583c; color: white; }
        main { padding: 2rem; border: 1px solid #e2e8f0; border-radius: 1rem; background: white; }
        header { border-bottom: 2px solid #07583c; margin-bottom: 1rem; padding-bottom: .5rem; }
        h1 { margin: 0; font-size: 1.3rem; font-weight: 700; }
        h2 { font-size: 1.05rem; font-weight: 700; margin: 1.25rem 0 .5rem; }
        p { margin: 0 0 .5rem; white-space: pre-line; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border: 1px solid #cbd5e1; padding: .35rem .5rem; text-align: start; }
        td.sign { width: 9rem; }
        .signatures { display: grid; grid-template-columns: 1fr 1fr; gap: 2rem; margin-top: 3rem; }
        .signatures div { border-top: 1px solid #17251c; text-align: center; padding-top: .25rem; }
        @media print { body { background: white; } nav { display: none; } main { width: auto; margin: 0; border: 0; padding: 0; } }
    </style>
</head>
<body>
    <nav>
        <a href="{{ route('meetings.show', $meeting->id) }}">{{ __('governance.back') }}</a>
        <button type="button" onclick="window.print()">{{ __('governance.print') }}</button>
    </nav>
    <main>
        <header>
            <p><strong>{{ $societyName }}</strong></p>
            <h1>{{ $meeting->title }}</h1>
            <p>{{ __('governance.kinds.'.$meeting->kind) }} · {{ $meeting->scheduled_at }} · {{ $meeting->venue }} · {{ __('governance.statuses.'.$meeting->status) }}</p>
        </header>
        <h2>{{ __('governance.agenda') }}</h2>
        <p>{{ $meeting->agenda }}</p>
        <h2>{{ __('governance.attendance') }}</h2>
        <p>{{ __('governance.present', ['count' => count($attendees), 'total' => $activeMembers]) }}</p>
        <table>
            <thead><tr><th scope="col">{{ __('interface.table_serial') }}</th><th>{{ __('receipt.member_number') }}</th><th>{{ __('receipt.member_name') }}</th><th>{{ __('governance.signature') }}</th></tr></thead>
            <tbody>
                @foreach ($attendees as $index => $attendee)
                    <tr><td>{{ $index + 1 }}</td><td><bdi>{{ $attendee->member_number }}</bdi></td><td>{{ $attendee->name_bn }}</td><td class="sign"></td></tr>
                @endforeach
            </tbody>
        </table>
        <h2>{{ __('governance.minutes') }}</h2>
        <p>{{ $meeting->minutes ?? '—' }}</p>
        <h2>{{ __('governance.resolutions') }}</h2>
        @forelse ($resolutions as $resolution)
            <p><strong>{{ $resolution->number }} · {{ __('governance.outcomes.'.$resolution->outcome) }}</strong> ({{ __('governance.votes_for') }} {{ $resolution->votes_for }}, {{ __('governance.votes_against') }} {{ $resolution->votes_against }}, {{ __('governance.votes_abstain') }} {{ $resolution->votes_abstain }})</p>
            <p>{{ $resolution->text }}</p>
        @empty
            <p>{{ __('governance.no_resolutions') }}</p>
        @endforelse
        <div class="signatures"><div>{{ __('governance.secretary_signature') }}</div><div>{{ __('governance.president_signature') }}</div></div>
    </main>
</body>
</html>
