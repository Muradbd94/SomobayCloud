<!doctype html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('member-passbook.title') }} {{ $member['number'] }} – {{ $societyName }}</title>
    @vite(['resources/css/app.css'])
    <style>
        @page { size: A5 landscape; margin: 8mm; }
        :root { color-scheme: light; }
        body { margin: 0; background: #f5f7f6; color: #17251c; font: .85rem/1.4 'Inter', system-ui, sans-serif; }
        html[lang="bn"] body { font-family: 'Hind Siliguri', 'Nirmala UI', 'Noto Sans Bengali', system-ui, sans-serif; }
        nav, main { box-sizing: border-box; width: min(100% - 2rem, 60rem); margin: 1rem auto; }
        nav { display: flex; gap: .5rem; }
        nav a, nav button { display: inline-flex; align-items: center; min-height: 48px; padding: 0 1rem; border: 1px solid #07583c; border-radius: .75rem; color: #07583c; background: white; font: inherit; font-weight: 600; text-decoration: none; cursor: pointer; }
        nav button { background: #07583c; color: white; }
        main { padding: 1rem; border: 1px solid #e2e8f0; border-radius: 1rem; background: white; }
        header { border-bottom: 2px solid #07583c; padding-bottom: .5rem; margin-bottom: .5rem; }
        h1 { margin: 0; font-size: 1.1rem; font-weight: 700; }
        p { margin: 0; }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: .3rem .35rem; border: 1px solid #cbd5e1; vertical-align: top; }
        th { background: #f1f5f9; font-weight: 600; text-align: start; }
        td.num { text-align: end; white-space: nowrap; font-variant-numeric: tabular-nums; }
        td.sign { width: 5rem; }
        tr.total td { font-weight: 700; background: #f8fafc; }
        thead { display: table-header-group; }
        tr { break-inside: avoid; }
        .note { margin-top: .5rem; color: #475569; font-size: .75rem; }
        @media print {
            body { background: white; }
            nav { display: none; }
            main { width: auto; margin: 0; border: 0; padding: 0; }
        }
    </style>
</head>
<body>
    <nav>
        <a href="{{ $backUrl }}">{{ __('member-passbook.back') }}</a>
        <button type="button" onclick="window.print()">{{ __('member-passbook.print') }}</button>
    </nav>
    <main>
        <header>
            <h1>{{ $societyName }}</h1>
            @if ($registration)
                <p>{{ __('receipt.registration') }}: <bdi>{{ $registration }}</bdi></p>
            @endif
            <p><strong>{{ __('member-passbook.title') }}</strong> · {{ __('member-passbook.member_number') }}: <bdi>{{ $member['number'] }}</bdi> · <bdi>{{ $member['name'] }}</bdi>
                @if ($year) · {{ __('member-passbook.year') }}: {{ app()->isLocale('bn') ? strtr((string) $year, ['0' => '০', '1' => '১', '2' => '২', '3' => '৩', '4' => '৪', '5' => '৫', '6' => '৬', '7' => '৭', '8' => '৮', '9' => '৯']) : $year }} @endif
            </p>
        </header>
        <table>
            <thead>
                <tr>
                    <th scope="col">{{ __('interface.table_serial') }}</th>
                    <th>{{ __('member-passbook.date') }}</th>
                    <th>{{ __('member-passbook.receipt') }}</th>
                    <th>{{ __('member-passbook.details') }}</th>
                    <th>{{ __('member-passbook.deposit') }}</th>
                    <th>{{ __('member-passbook.share') }}</th>
                    <th>{{ __('member-passbook.savings') }}</th>
                    <th>{{ __('member-passbook.deposits_total') }}</th>
                    <th>{{ __('member-passbook.share_balance') }}</th>
                    <th>{{ __('member-passbook.savings_balance') }}</th>
                    <th>{{ __('member-passbook.signature') }}</th>
                </tr>
            </thead>
            <tbody>
                @if ($year)
                    <tr class="total">
                        <td colspan="7">{{ __('member-passbook.opening') }}</td>
                        <td class="num">{{ $money($opening['deposits']) }}</td>
                        <td class="num">{{ $money($opening['share']) }}</td>
                        <td class="num">{{ $money($opening['savings']) }}</td>
                        <td></td>
                    </tr>
                @endif
                @forelse ($rows as $row)
                    <tr>
                        <td class="num">{{ $loop->iteration }}</td>
                        <td>{{ $row['date'] }}</td>
                        <td><bdi>{{ $row['receipt'] }}</bdi></td>
                        <td>{{ __('member-passbook.kinds.'.$row['kind']) }}@if ($row['periods']) ({{ implode(', ', $row['periods']) }})@endif</td>
                        <td class="num">{{ $money($row['deposit']) }}</td>
                        <td class="num">{{ $money($row['share']) }}</td>
                        <td class="num">{{ $money($row['savings']) }}</td>
                        <td class="num">{{ $money($row['deposits_total']) }}</td>
                        <td class="num">{{ $money($row['share_balance']) }}</td>
                        <td class="num">{{ $money($row['savings_balance']) }}</td>
                        <td class="sign"></td>
                    </tr>
                @empty
                    <tr><td colspan="11">{{ __('member-passbook.empty') }}</td></tr>
                @endforelse
                <tr class="total">
                    <td colspan="7">{{ __('member-passbook.closing') }} · {{ __('member-passbook.advance_balance') }}: {{ $money($closing['advance']) }}</td>
                    <td class="num">{{ $money($closing['deposits']) }}</td>
                    <td class="num">{{ $money($closing['share']) }}</td>
                    <td class="num">{{ $money($closing['savings']) }}</td>
                    <td></td>
                </tr>
            </tbody>
        </table>
        <p class="note">{{ __('member-passbook.note') }}</p>
    </main>
</body>
</html>
