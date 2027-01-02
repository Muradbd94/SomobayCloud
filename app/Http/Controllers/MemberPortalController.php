<?php

namespace App\Http\Controllers;

use App\Actions\CollectContribution;
use App\Actions\GenerateContributionObligations;
use App\Actions\MemberPassbook;
use App\Models\Member;
use App\Models\Society;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use stdClass;

/**
 * The member's own portal. The member is always derived from the signed-in account, never from the URL,
 * so one member cannot reach another member's records.
 */
class MemberPortalController extends Controller
{
    public function home(Request $request, MemberPassbook $passbook, CollectContribution $collector, string $section = 'home'): Response
    {
        $member = $this->ownMember($request);
        $today = now()->toImmutable();
        $showDues = in_array($section, ['home', 'dues'], true);
        $showDeposits = in_array($section, ['home', 'deposits'], true);
        $showUpdates = in_array($section, ['home', 'notices'], true);
        $dues = array_map(fn (array $row): array => [
            'period' => substr($row['period'], 0, 7), 'dueOn' => $row['due_on'], 'amount' => (string) $row['amount'], 'paid' => (string) $row['paid'],
            'status' => GenerateContributionObligations::status($row['period'], $row['due_on'], $row['amount'], $row['paid'], $today),
        ], $showDues ? CollectContribution::obligations((int) $member->getKey()) : []);
        $book = $showDeposits ? $passbook->build($member) : null;
        $application = $member->application;
        $policy = $showDeposits ? Society::query()->whereKey($member->society_id)->firstOrFail()->effectiveContributionPolicy($today) : null;
        $lastReceipt = $showDeposits ? DB::table('receipts')->where('member_id', $member->getKey())
            ->whereNull('reversal_journal_entry_id')->orderByDesc('effective_on')->orderByDesc('id')->first() : null;

        return Inertia::render('portal/home', [
            'section' => $section,
            'copy' => [...__('member-portal'), 'status' => __('member-contributions.status'), 'notices' => __('notices.title'), 'upcoming_meetings' => __('governance.upcoming')],
            'member' => [
                'number' => $member->member_number,
                'name' => app()->isLocale('en') ? ($application->name_en ?? $application->name_bn) : $application->name_bn,
                'status' => $member->status,
            ],
            'balances' => $book === null ? null : array_map(fn (int $value): string => (string) $value, $book['closing']),
            'monthly' => $policy === null ? null : (string) $policy->monthly_amount_paisa,
            'dues' => $dues,
            'outstanding' => (string) array_sum(array_map(fn (array $row): int => (int) $row['amount'] - (int) $row['paid'], $dues)),
            'nextDue' => collect($dues)->first(fn (array $row): bool => $row['status'] !== 'paid')['dueOn'] ?? null,
            'lastPayment' => $lastReceipt === null ? null : ['date' => $lastReceipt->effective_on, 'amount' => (string) $lastReceipt->amount_paisa],
            'receipts' => in_array($section, ['home', 'receipts'], true)
                ? DB::table('receipts')->where('member_id', $member->getKey())->orderByDesc('id')->limit(20)->get()
                    ->map(fn (stdClass $receipt): array => [
                        'id' => (int) $receipt->id, 'number' => $receipt->receipt_number, 'date' => $receipt->effective_on,
                        'amount' => (string) $receipt->amount_paisa, 'category' => $receipt->category, 'reversed' => $receipt->reversed_at !== null,
                        'printUrl' => route('portal.receipt', $receipt->id),
                    ]) : [],
            'passbookUrl' => route('portal.passbook'),
            'notices' => $showUpdates ? NoticeController::forMember($member) : [],
            'meetings' => $showUpdates ? MeetingController::upcomingFor((int) $member->society_id) : [],
            'meetingKinds' => __('governance.kinds'),
            'noticeCategories' => __('notices.categories'),
        ]);
    }

    public function passbook(Request $request, MemberPassbookController $controller, MemberPassbook $passbook): HttpResponse
    {
        return $controller->print($request, $this->ownMember($request), $passbook, route('portal.home'));
    }

    public function receipt(Request $request, int $receipt, ReceiptPrintController $controller): HttpResponse
    {
        return $controller->render($request, $receipt, (int) $this->ownMember($request)->getKey());
    }

    private function ownMember(Request $request): Member
    {
        $number = $request->user()?->member_number;
        $member = $number === null ? null : Member::query()->where('member_number', $number)
            ->whereIn('society_id', Society::query()->where('code', 'kalinagar')->select('id'))->first();
        abort_if($member === null, 403);

        return $member;
    }
}
