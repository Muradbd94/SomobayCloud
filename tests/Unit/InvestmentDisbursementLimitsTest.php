<?php

namespace Tests\Unit;

use App\Actions\InvestmentDisbursementLimits;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class InvestmentDisbursementLimitsTest extends TestCase
{
    public function test_smallest_remaining_capacity_limits_disbursement(): void
    {
        $limits = new InvestmentDisbursementLimits;

        $this->assertSame([
            'budget_room' => 75_000,
            'liquid_room' => 110_000,
            'concentration_room' => 30_000,
            'maximum' => 30_000,
        ], $limits->calculate(100_000, 25_000, 200_000, 30_000, 20_000, 40_000, 200_000, 30_000, 3_000));

        $this->assertSame(0, $limits->calculate(100, 0, 100, 40, 40, 21, 100, 0, 10_000)['maximum']);
        $this->assertSame(0, $limits->calculate(100, 0, 100, 0, 0, 0, 100, 31, 3_000)['maximum']);
        $this->assertSame(0, $limits->calculate(100, 101, 100, 0, 0, 0, 100, 0, 10_000)['maximum']);
    }

    public function test_fractional_paisa_are_rounded_down_without_float_or_overflow(): void
    {
        $limits = new InvestmentDisbursementLimits;

        $this->assertSame(33, $limits->calculate(200, 0, 200, 0, 0, 0, 101, 0, 3_333)['maximum']);
        $this->assertSame(PHP_INT_MAX, $limits->calculate(PHP_INT_MAX, 0, PHP_INT_MAX, 0, 0, 0, PHP_INT_MAX, 0, 10_000)['maximum']);
        $this->assertSame(0, $limits->calculate(PHP_INT_MAX, 0, 0, PHP_INT_MAX, PHP_INT_MAX, PHP_INT_MAX, PHP_INT_MAX, 0, 10_000)['maximum']);
    }

    public function test_invalid_threshold_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new InvestmentDisbursementLimits)->calculate(100, 0, 100, 0, 0, 0, 100, 0, 10_001);
    }
}
