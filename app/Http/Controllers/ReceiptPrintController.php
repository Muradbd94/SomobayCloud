<?php

namespace App\Http\Controllers;

use App\Models\Society;
use App\Support\AmountInWords;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

class ReceiptPrintController extends Controller
{
    public const PERMISSION = 'receipts.print';

    public const PAPERS = ['a5', '80mm', 'a4'];

    public function __invoke(Request $request, int $receipt): Response
    {
        return $this->render($request, $receipt, null);
    }

    /** Renders a receipt; with a member ID, only that member's receipt is found. */
    public function render(Request $request, int $receipt, ?int $memberId): Response
    {
        $society = Society::query()->where('code', 'kalinagar')->firstOrFail();
        $record = DB::table('receipts as receipt')
            ->join('members as member', 'member.id', '=', 'receipt.member_id')
            ->join('membership_applications as application', 'application.id', '=', 'member.membership_application_id')
            ->join('users as collector', 'collector.id', '=', 'receipt.issued_by')
            ->where('receipt.society_id', $society->id)->where('receipt.id', $receipt)
            ->when($memberId !== null, fn ($query) => $query->where('receipt.member_id', $memberId))
            ->first(['receipt.*', 'member.member_number', 'application.name_bn', 'application.name_en', 'collector.name as collector_name']);
        abort_if($record === null, 404);
        $paper = in_array($request->query('paper'), self::PAPERS, true) ? (string) $request->query('paper') : 'a5';

        $preview = $request->routeIs('receipts.show') || $request->attributes->has('view_as_actor');
        $copy = $preview ? 0 : DB::transaction(function () use ($record, $paper, $request): int {
            DB::table('receipts')->where('id', $record->id)->lockForUpdate()->first(['id']);
            $copy = (int) DB::table('receipt_prints')->where('receipt_id', $record->id)->max('copy_number') + 1;
            DB::table('receipt_prints')->insert([
                'receipt_id' => $record->id, 'copy_number' => $copy, 'paper' => $paper,
                'printed_by' => $request->user()->id, 'printed_at' => now(),
            ]);

            return $copy;
        });

        $locale = app()->getLocale();
        $english = $locale === 'en';
        $lines = [];
        $fee = (int) DB::table('journal_lines as line')->join('ledger_accounts as account', 'account.id', '=', 'line.ledger_account_id')
            ->where('line.journal_entry_id', $record->journal_entry_id)->where('line.side', 'credit')->where('account.type', 'income')->sum('line.amount_paisa');
        if ($fee > 0) {
            $lines[] = [__('receipt.lines.admission_fee'), $fee];
        }
        foreach (DB::table('contribution_allocations as allocation')
            ->join('contribution_obligations as obligation', 'obligation.id', '=', 'allocation.contribution_obligation_id')
            ->where('allocation.receipt_id', $record->id)->groupBy('obligation.period')->orderBy('obligation.period')
            ->get(['obligation.period', DB::raw('SUM(allocation.amount_paisa) as amount')]) as $month) {
            $label = $this->localDigits(CarbonImmutable::parse($month->period)->translatedFormat('F Y'), $locale);
            $lines[] = [__('receipt.lines.contribution', ['month' => $label]), (int) $month->amount];
        }
        $advance = (int) DB::table('member_advance_movements')->where('receipt_id', $record->id)->where('amount_paisa', '>', 0)->sum('amount_paisa');
        if ($advance > 0) {
            $lines[] = [__('receipt.lines.advance'), $advance];
        }
        foreach (DB::table('share_transactions')->where('receipt_id', $record->id)->where('kind', 'subscription')->get() as $share) {
            $lines[] = [__('receipt.lines.shares', ['units' => $this->digits((int) $share->units, $locale)]), (int) $share->amount_paisa];
        }

        return response()->view('receipts.print', [
            'paper' => $paper,
            'papers' => self::PAPERS,
            'copyNumber' => $copy,
            'preview' => $preview,
            'societyName' => $english ? ($society->name_en ?? $society->name_bn) : $society->name_bn,
            'registration' => $society->registration_number,
            'address' => $english ? ($society->address_en ?? $society->address_bn) : $society->address_bn,
            'logoUrl' => $society->logo_path === null ? null : route('society-logo.show'),
            'number' => $record->receipt_number,
            'date' => $this->localDigits(CarbonImmutable::parse($record->effective_on)->translatedFormat('j F Y'), $locale),
            'memberNumber' => $record->member_number,
            'memberName' => $english ? ($record->name_en ?? $record->name_bn) : $record->name_bn,
            'category' => __('receipt.categories.'.$record->category),
            'lines' => array_map(fn (array $line): array => [$line[0], $this->money($line[1], $locale)], $lines),
            'total' => $this->money((int) $record->amount_paisa, $locale),
            'words' => AmountInWords::format((int) $record->amount_paisa, $locale),
            'method' => __('member-admission.methods.'.$record->method),
            'reference' => $record->payment_reference,
            'collector' => $record->collector_name,
            'reversed' => $record->reversed_at !== null,
            'backUrl' => url()->previous() !== url()->current() ? url()->previous() : route('dashboard'),
        ], headers: ['Cache-Control' => 'private, no-store', 'X-Robots-Tag' => 'noindex']);
    }

    private function money(int $paisa, string $locale): string
    {
        // South Asian digit grouping, as in 1,05,000.
        $whole = (string) intdiv($paisa, 100);
        $grouped = strlen($whole) <= 3 ? $whole
            : ltrim(implode(',', str_split(str_pad(substr($whole, 0, -3), (int) ceil((strlen($whole) - 3) / 2) * 2, ' ', STR_PAD_LEFT), 2)), ' ').','.substr($whole, -3);
        $formatted = '৳ '.str_replace(' ', '', $grouped).'.'.str_pad((string) ($paisa % 100), 2, '0', STR_PAD_LEFT);

        return $locale === 'bn' ? $this->bengaliDigits($formatted) : $formatted;
    }

    private function digits(int $value, string $locale): string
    {
        return $this->localDigits((string) $value, $locale);
    }

    private function localDigits(string $value, string $locale): string
    {
        return $locale === 'bn' ? $this->bengaliDigits($value) : $value;
    }

    private function bengaliDigits(string $value): string
    {
        return strtr($value, ['0' => '০', '1' => '১', '2' => '২', '3' => '৩', '4' => '৪', '5' => '৫', '6' => '৬', '7' => '৭', '8' => '৮', '9' => '৯']);
    }
}
