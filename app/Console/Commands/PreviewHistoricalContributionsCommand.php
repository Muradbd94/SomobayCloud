<?php

namespace App\Console\Commands;

use App\Models\Society;
use App\Support\Money;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class PreviewHistoricalContributionsCommand extends Command
{
    protected $signature = 'contributions:preview-history {file : Local UTF-8 CSV file} {--cutover= : Proposed first live date in YYYY-MM-DD format}';

    protected $description = 'Validate historical contribution allocations without posting them';

    private const COLUMNS = ['source_reference', 'member_number', 'paid_on', 'period', 'share_taka', 'savings_taka'];

    public function handle(): int
    {
        $cutover = $this->option('cutover');
        $path = (string) $this->argument('file');
        $size = is_file($path) ? filesize($path) : false;
        if (! is_string($cutover) || ! $this->validDate($cutover) || $size === false || $size > 1_048_576 || ! is_readable($path)) {
            $this->error('Supply a readable CSV up to 1 MiB and a valid proposed --cutover=YYYY-MM-DD date.');

            return self::INVALID;
        }

        $stream = fopen($path, 'rb');
        if ($stream === false) {
            $this->error('The CSV could not be opened.');

            return self::INVALID;
        }

        try {
            $header = fgetcsv($stream, escape: '');
            if ($header !== false) {
                $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $header[0]);
            }
            if ($header !== self::COLUMNS) {
                $this->error('Expected CSV columns '.implode(',', self::COLUMNS));

                return self::INVALID;
            }

            $societyId = Society::query()->where('code', 'kalinagar')->firstOrFail()->id;
            $seen = [];
            $valid = $invalid = $shares = $savings = 0;
            $rowNumber = 1;
            while (($row = fgetcsv($stream, escape: '')) !== false) {
                $rowNumber++;
                if ($row === [null]) {
                    continue;
                }
                if ($valid + $invalid === 2000) {
                    $this->error('The preview accepts up to 2,000 allocations per file.');

                    return self::INVALID;
                }

                $issues = [];
                if (count($row) !== count(self::COLUMNS)) {
                    $issues[] = 'Wrong number of columns.';
                } else {
                    [$reference, $member, $paidOn, $period, $shareRaw, $savingsRaw] = array_map(
                        fn (?string $value): string => trim($value ?? ''), $row,
                    );
                    if (! mb_check_encoding(implode('', $row), 'UTF-8')) {
                        $invalid++;
                        $this->warn('Row '.$rowNumber.' Invalid UTF-8 encoding.');

                        continue;
                    }
                    $reference = strtolower($reference);
                    $share = Money::parseTaka($shareRaw);
                    $saving = Money::parseTaka($savingsRaw);
                    if (! preg_match('/\A[a-z0-9][a-z0-9:._-]{0,99}\z/', $reference)) {
                        $issues[] = 'Invalid source reference.';
                    } elseif (isset($seen[$reference])) {
                        $issues[] = 'Duplicate source reference from row '.$seen[$reference].'.';
                    } else {
                        $seen[$reference] = $rowNumber;
                        if (DB::table('journal_entries')->where('society_id', $societyId)->where('source_reference', $reference)->exists()) {
                            $issues[] = 'Source reference already exists in the ledger.';
                        }
                    }

                    if (! $this->validDate($paidOn) || $paidOn >= $cutover) {
                        $issues[] = 'Payment date must be valid and before the proposed cutover.';
                    }
                    $month = $period.'-01';
                    $validPeriod = (bool) preg_match('/\A\d{4}-\d{2}\z/', $period) && $this->validDate($month);
                    if (! $validPeriod || $month >= substr($cutover, 0, 7).'-01') {
                        $issues[] = 'Contribution month must precede the cutover month.';
                    }
                    if ($share === null || $saving === null || $share + $saving === 0) {
                        $issues[] = 'Enter nonnegative share and savings amounts with a positive combined total.';
                    }

                    $memberId = $member === '' || strlen($member) > 64 ? null
                        : DB::table('members')->where('society_id', $societyId)->where('member_number', $member)->value('id');
                    if ($memberId === null) {
                        $issues[] = 'Member number is missing from the society register.';
                    } elseif ($validPeriod && DB::table('contribution_allocations as allocation')
                        ->join('contribution_obligations as obligation', 'obligation.id', '=', 'allocation.contribution_obligation_id')
                        ->where('allocation.society_id', $societyId)->where('allocation.member_id', $memberId)
                        ->where('obligation.period', $month)->exists()) {
                        $issues[] = 'This member and period already have allocation history.';
                    }

                    if ($issues === []) {
                        $valid++;
                        $shares += $share ?? 0;
                        $savings += $saving ?? 0;

                        continue;
                    }
                }

                $invalid++;
                $this->warn('Row '.$rowNumber.' '.implode(' ', $issues));
            }

            if ($valid + $invalid === 0) {
                $this->error('The CSV contains no allocations.');

                return self::INVALID;
            }

            $this->info("Valid allocations {$valid}. Rows with errors {$invalid}. Valid share total {$shares} paisa and savings total {$savings} paisa.");

            return $invalid === 0 ? self::SUCCESS : self::FAILURE;
        } finally {
            fclose($stream);
        }
    }

    private function validDate(string $value): bool
    {
        return preg_match('/\A(\d{4})-(\d{2})-(\d{2})\z/', $value, $parts) === 1
            && (int) $parts[1] >= 1000
            && checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]);
    }
}
