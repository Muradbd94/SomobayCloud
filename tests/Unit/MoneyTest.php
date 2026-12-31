<?php

namespace Tests\Unit;

use App\Support\Money;
use PHPUnit\Framework\TestCase;

class MoneyTest extends TestCase
{
    public function test_taka_amounts_convert_to_exact_paisa(): void
    {
        $this->assertSame(125_050, Money::parseTaka('১,২৫০.৫'));
        $this->assertSame(125_050, Money::parseTaka(' 1250.50 '));
        $this->assertSame(100_000, Money::parseTaka('১০০০'));
        $this->assertSame(1, Money::parseTaka('0.01'));
        $this->assertSame(0, Money::parseTaka('0'));
        $this->assertSame(1_000, Money::parseTaka(10));
        $this->assertSame(Money::MAX_PAISA, Money::parseTaka('10000000000'));

        foreach (['', '-5', '1.234', '1e3', 'abc', '12..5', '.5', '10000000000.01', null, 1.5] as $invalid) {
            $this->assertNull(Money::parseTaka($invalid), var_export($invalid, true));
        }
    }
}
