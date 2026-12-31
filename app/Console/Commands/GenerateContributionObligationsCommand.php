<?php

namespace App\Console\Commands;

use App\Actions\GenerateContributionObligations;
use App\Models\Society;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Console\Command;

class GenerateContributionObligationsCommand extends Command
{
    protected $signature = 'contributions:generate {--month= : Month to generate in YYYY-MM format (defaults to the current month)}';

    protected $description = 'Create monthly contribution obligations for eligible members (idempotent)';

    public function handle(GenerateContributionObligations $generator): int
    {
        $option = $this->option('month');
        if ($option !== null && ! preg_match('/\A\d{4}-(0[1-9]|1[0-2])\z/', $option)) {
            $this->error('Use --month=YYYY-MM.');

            return self::INVALID;
        }
        $month = $option === null ? now()->toImmutable() : CarbonImmutable::parse($option.'-01');

        foreach (Society::query()->orderBy('id')->get() as $society) {
            try {
                $result = $generator->forMonth($society, $month);
                $this->info("{$society->code} {$month->format('Y-m')}: {$result['created']} created, {$result['existing']} already present.");
            } catch (DomainException $error) {
                $this->warn("{$society->code} {$month->format('Y-m')}: skipped. {$error->getMessage()}");
            }
        }

        return self::SUCCESS;
    }
}
