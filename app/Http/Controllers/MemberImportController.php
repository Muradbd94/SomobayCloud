<?php

namespace App\Http\Controllers;

use App\Actions\MemberImport;
use App\Models\Society;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;
use stdClass;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MemberImportController extends Controller
{
    public function index(Request $request): Response
    {
        $actor = $request->user();
        abort_unless($actor->hasPermission(MemberImport::SUBMIT) || $actor->hasPermission(MemberImport::REVIEW), 403);
        $selected = $request->integer('batch') ?: null;
        $society = $this->society();

        return Inertia::render('membership/import', [
            'copy' => __('member-import'),
            'canSubmit' => $actor->hasPermission(MemberImport::SUBMIT),
            'columns' => MemberImport::COLUMNS,
            'batches' => DB::table('member_import_batches')->where('society_id', $society->id)->latest('id')->limit(20)->get()
                ->map(fn (stdClass $b): array => [
                    'id' => (int) $b->id, 'file' => $b->file_name, 'rows' => (int) $b->row_count, 'valid' => (int) $b->valid_count,
                    'created' => (int) $b->created_count, 'approved' => $b->approved === null ? null : (bool) $b->approved,
                    'canReview' => $actor->hasPermission(MemberImport::REVIEW) && $b->reviewed_at === null && (int) $b->submitted_by !== $actor->id,
                ]),
            'selected' => $selected,
            'rows' => $selected === null ? [] : DB::table('member_import_rows as row')
                ->join('member_import_batches as batch', 'batch.id', '=', 'row.member_import_batch_id')
                ->where('batch.society_id', $society->id)->where('row.member_import_batch_id', $selected)->orderBy('row.row_number')->limit(500)
                ->get(['row.row_number', 'row.name_bn', 'row.mobile', 'row.errors', 'row.membership_application_id'])
                ->map(fn (stdClass $r): array => ['row' => (int) $r->row_number, 'name' => $r->name_bn, 'mobile' => $r->mobile,
                    'errors' => $r->errors === null ? [] : (array) json_decode((string) $r->errors, true), 'created' => $r->membership_application_id !== null]),
        ]);
    }

    public function template(): StreamedResponse
    {
        return response()->streamDownload(function (): void {
            echo "\xEF\xBB\xBF".implode(',', MemberImport::COLUMNS)."\n";
        }, 'member-import-template.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function store(Request $request, MemberImport $import): RedirectResponse
    {
        $request->validate(['file' => ['required', 'file', 'mimes:csv,txt', 'max:1024']]);
        $file = $request->file('file');
        try {
            $batch = $import->dryRun($this->society(), $request->user(), (string) $file->getClientOriginalName(), (string) file_get_contents($file->getRealPath()));
        } catch (InvalidArgumentException $error) {
            throw ValidationException::withMessages(['file' => __('member-import.errors.file')]);
        }

        return to_route('member-import.index', ['batch' => $batch]);
    }

    public function review(Request $request, int $batch, MemberImport $import): RedirectResponse
    {
        $data = $request->validate(['approved' => ['required', 'boolean'], 'decision' => ['required', 'string', 'max:255']]);
        try {
            $import->review($this->society(), $request->user(), $batch, (bool) $data['approved'], $data['decision']);
        } catch (DomainException) {
            throw ValidationException::withMessages(['approved' => __('member-import.errors.stale')]);
        }

        return to_route('member-import.index', ['batch' => $batch]);
    }

    private function society(): Society
    {
        return Society::query()->where('code', 'kalinagar')->firstOrFail();
    }
}
