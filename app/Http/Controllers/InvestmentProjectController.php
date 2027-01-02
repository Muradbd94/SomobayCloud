<?php

namespace App\Http\Controllers;

use App\Models\Society;
use App\Support\TakaInput;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class InvestmentProjectController extends Controller
{
    public const PERMISSION = 'investment.projects.manage';

    public const REVIEW_PERMISSION = 'investment.projects.review';

    public function index(Request $request): Response
    {
        $canManage = $request->user()->hasPermission(self::PERMISSION);
        $canReview = $request->user()->hasPermission(self::REVIEW_PERMISSION);
        abort_unless($canManage || $canReview, 403);

        $latest = DB::table('investment_proposals')->selectRaw('MAX(id) AS id, investment_project_id')
            ->groupBy('investment_project_id');

        return Inertia::render('projects/index', [
            'copy' => __('projects'),
            'canManage' => $canManage,
            'projects' => DB::table('investment_projects as project')
                ->leftJoinSub($latest, 'latest', 'latest.investment_project_id', '=', 'project.id')
                ->leftJoin('investment_proposals as proposal', 'proposal.id', '=', 'latest.id')
                ->where('project.society_id', $this->societyId())->orderBy('project.name')->orderBy('project.id')
                ->paginate(20, ['project.id', 'project.name', 'proposal.id as proposal_id', 'proposal.status',
                    'proposal.budget_paisa', 'proposal.risk_summary', 'proposal.resolution_reference', 'proposal.submitted_by'])
                ->through(function ($project) use ($canReview, $request): array {
                    $data = (array) $project;
                    $data['budget_paisa'] = $project->budget_paisa === null ? null : (string) $project->budget_paisa;
                    $data['canReview'] = $canReview && $project->status === 'pending' && (int) $project->submitted_by !== $request->user()->id;
                    unset($data['submitted_by']);

                    return $data;
                }),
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

    public function propose(Request $request, int $project): RedirectResponse
    {
        TakaInput::normalize($request, ['budget_paisa']);

        $data = $request->validate([
            'budget_paisa' => ['required', 'integer', 'between:1,1000000000000'],
            'risk_summary' => ['required', 'string', 'max:4000'],
        ]);
        $societyId = $this->societyId();

        DB::transaction(function () use ($request, $project, $data, $societyId): void {
            DB::table('investment_projects')->where('society_id', $societyId)->where('id', $project)
                ->lockForUpdate()->firstOrFail();
            $latest = DB::table('investment_proposals')->where('investment_project_id', $project)
                ->latest('id')->lockForUpdate()->first();
            abort_if($latest !== null && $latest->status !== 'rejected', 409);
            DB::table('investment_proposals')->insert([
                ...$data,
                'investment_project_id' => $project,
                'submitted_by' => $request->user()->id,
                'submitted_at' => now(),
            ]);
        }, attempts: 3);

        return to_route('investment-projects.index');
    }

    public function review(Request $request, int $project, int $proposal): RedirectResponse
    {
        $data = $request->validate([
            'decision' => ['required', 'in:approved,rejected'],
            'resolution_reference' => ['required', 'string', 'max:255'],
        ]);
        $societyId = $this->societyId();

        DB::transaction(function () use ($request, $project, $proposal, $data, $societyId): void {
            DB::table('investment_projects')->where('society_id', $societyId)->where('id', $project)
                ->lockForUpdate()->firstOrFail();
            $query = DB::table('investment_proposals')->where('investment_project_id', $project)->where('id', $proposal);
            $record = (clone $query)->lockForUpdate()->firstOrFail();
            abort_if((int) $record->submitted_by === $request->user()->id, 403);
            abort_unless($record->status === 'pending', 409);

            $query->update([
                'status' => $data['decision'],
                'resolution_reference' => $data['resolution_reference'],
                'reviewed_by' => $request->user()->id,
                'reviewed_at' => now(),
            ]);
        }, attempts: 3);

        return to_route('investment-projects.index');
    }

    private function societyId(): int
    {
        return Society::query()->where('code', 'kalinagar')->firstOrFail()->id;
    }
}
