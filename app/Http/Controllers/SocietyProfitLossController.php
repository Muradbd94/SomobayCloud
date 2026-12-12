<?php

namespace App\Http\Controllers;

use App\Actions\SocietyProfitLoss;
use App\Models\Society;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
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
        $society = Society::query()->where('code', 'kalinagar')->firstOrFail();
        $canViewProjects = $request->user()->hasPermission(SocietyProfitLoss::PROJECT_PERMISSION);
        abort_if($request->filled('project') && ! $canViewProjects, 403);

        $range = $request->validate([
            'project' => ['nullable', 'integer', Rule::exists('investment_projects', 'id')->where('society_id', $society->id)],
            'from' => ['required', 'date_format:Y-m-d'],
            'through' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);

        return Inertia::render('reports/profit-loss', [
            'copy' => __('profit-loss'),
            'range' => $range,
            'projects' => $canViewProjects ? DB::table('investment_projects')
                ->where('society_id', $society->id)->orderBy('name')->orderBy('id')->get(['id', 'name']) : [],
            'totals' => isset($range['project'])
                ? $report->forProject($society, (int) $range['project'], CarbonImmutable::parse($range['from']), CarbonImmutable::parse($range['through']))
                : $report->calculate($society, CarbonImmutable::parse($range['from']), CarbonImmutable::parse($range['through'])),
        ]);
    }
}
