<?php

namespace App\Http\Controllers;

use App\Actions\ProjectResults;
use App\Models\Society;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ProjectResultsController extends Controller
{
    public function __invoke(Request $request, ProjectResults $results): Response
    {
        $request->mergeIfMissing(['through' => today()->toDateString()]);
        $data = $request->validate(['through' => ['required', 'date_format:Y-m-d']]);
        $society = Society::query()->where('code', 'kalinagar')->firstOrFail();

        return Inertia::render('reports/projects', [
            'copy' => __('project-results'),
            'through' => $data['through'],
            'projects' => array_map(fn (array $row): array => array_map(fn ($value) => is_int($value) ? (string) $value : $value, $row),
                $results->all($society, CarbonImmutable::parse($data['through']))),
        ]);
    }
}
