<?php

namespace App\Http\Controllers;

use App\Actions\FinancialPosition;
use App\Models\Society;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class FinancialPositionController extends Controller
{
    public function __invoke(Request $request, FinancialPosition $report): Response
    {
        $request->mergeIfMissing(['as_of' => today()->toDateString()]);
        $data = $request->validate(['as_of' => ['required', 'date_format:Y-m-d']]);
        $society = Society::query()->where('code', 'kalinagar')->firstOrFail();
        $asOf = CarbonImmutable::parse($data['as_of']);
        $english = app()->isLocale('en');
        $present = fn (array $row): array => [
            'code' => $row['code'], 'name' => $english ? ($row['name_en'] ?? $row['name']) : $row['name'], 'type' => $row['type'],
            'debit' => (string) $row['debit'], 'credit' => (string) $row['credit'], 'amount' => (string) ($row['amount'] ?? $row['balance']),
        ];
        $sheet = $report->balanceSheet($society, $asOf);
        [$debits, $credits] = $report->postedTotals($society, $asOf);

        return Inertia::render('reports/financial-position', [
            'copy' => __('financial-position'),
            'asOf' => $asOf->toDateString(),
            'trial' => array_map($present, $report->trialBalance($society, $asOf)),
            'trialTotals' => ['debit' => (string) $debits, 'credit' => (string) $credits],
            'sheet' => [
                'assets' => array_map($present, $sheet['assets']),
                'liabilities' => array_map($present, $sheet['liabilities']),
                'equity' => array_map($present, $sheet['equity']),
                'totals' => array_map(fn (int $value): string => (string) $value, $sheet['totals']),
                'balanced' => $sheet['balanced'],
            ],
        ]);
    }
}
