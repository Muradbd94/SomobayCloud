<?php

namespace App\Http\Controllers;

use App\Actions\SocietyProfitLoss;
use App\Models\Society;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SocietyProfitLossController extends Controller
{
    public function __invoke(Request $request, SocietyProfitLoss $report): Response
    {
        $request->mergeIfMissing([
            'from' => today()->startOfMonth()->toDateString(),
            'through' => today()->toDateString(),
        ]);
        $range = $request->validate([
            'from' => ['required', 'date_format:Y-m-d'],
            'through' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);

        return Inertia::render('reports/profit-loss', [
            'copy' => __('profit-loss'),
            'range' => $range,
            'totals' => $report->calculate(
                Society::query()->where('code', 'kalinagar')->firstOrFail(),
                CarbonImmutable::parse($range['from']),
                CarbonImmutable::parse($range['through']),
            ),
        ]);
    }
}
