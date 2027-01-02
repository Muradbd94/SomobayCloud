<?php

namespace Tests\Unit;

use App\Support\AmountInWords;
use PHPUnit\Framework\TestCase;

class AmountInWordsTest extends TestCase
{
    public function test_amounts_use_south_asian_grouping_in_both_languages(): void
    {
        $this->assertSame('এক হাজার টাকা মাত্র', AmountInWords::format(100_000, 'bn'));
        $this->assertSame('Taka One Thousand Only', AmountInWords::format(100_000, 'en'));
        $this->assertSame('এক হাজার এক শত দশ টাকা মাত্র', AmountInWords::format(111_000, 'bn'));
        $this->assertSame('বারো হাজার টাকা মাত্র', AmountInWords::format(1_200_000, 'bn'));
        $this->assertSame('Taka One Lakh Five Thousand Two Hundred Fifty and Fifty Poisha Only', AmountInWords::format(10_525_050, 'en'));
        $this->assertSame('এক লাখ পাঁচ হাজার দুই শত পঞ্চাশ টাকা পঞ্চাশ পয়সা মাত্র', AmountInWords::format(10_525_050, 'bn'));
        $this->assertSame('Taka Two Crore Thirty-Four Lakh Only', AmountInWords::format(2_340_000_000, 'en'));
        $this->assertSame('এক শত কোটি টাকা মাত্র', AmountInWords::format(100_000_000_000, 'bn'));
        $this->assertSame('শূন্য টাকা পাঁচ পয়সা মাত্র', AmountInWords::format(5, 'bn'));
        $this->assertSame('Taka Ninety-Nine Only', AmountInWords::format(9_900, 'en'));
    }
}
