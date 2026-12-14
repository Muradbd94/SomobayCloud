<?php

namespace App\Http\Controllers;

use App\Models\Society;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class InvestmentProjectController extends Controller
{
    public const PERMISSION = 'investment.projects.manage';

    public function index(): Response
    {
        return Inertia::render('projects/index', [
            'copy' => __('projects'),
            'projects' => DB::table('investment_projects')->where('society_id', $this->societyId())
                ->orderBy('name')->orderBy('id')->paginate(20, ['id', 'name']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:255']]);
        $societyId = $this->societyId();

        DB::transaction(function () use ($societyId, $request, $data): void {
            Society::query()->whereKey($societyId)->lockForUpdate()->firstOrFail();
            $projects = DB::table('investment_projects')->where('society_id', $societyId);

            if ((clone $projects)->where('name', $data['name'])->lockForUpdate()->first(['id']) !== null) {
                throw ValidationException::withMessages(['name' => __('projects.duplicate')]);
            }

            $projects->insert([
                'society_id' => $societyId,
                'name' => $data['name'],
                'registered_by' => $request->user()->id,
                'registered_at' => now(),
            ]);
        }, attempts: 3);

        return to_route('investment-projects.index');
    }

    private function societyId(): int
    {
        return Society::query()->where('code', 'kalinagar')->firstOrFail()->id;
    }
}
