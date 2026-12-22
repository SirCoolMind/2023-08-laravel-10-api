<?php

namespace Tests\Unit;

use App\Support\Money;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class MoneyTest extends TestCase
{
    public static function amounts(): array
    {
        return [
            'formatted by the SPA' => ['1,234.50', 123450],
            'single decimal'       => ['12.5', 1250],
            'no decimals'          => ['12', 1200],
            'integer'              => [7, 700],
            'float rounding'       => [0.1 + 0.2, 30],
            'spaces'               => [' 99.99 ', 9999],
            'empty'                => ['', null],
            'not a number'         => ['abc', null],
            'null'                 => [null, null],
        ];
    }

    #[DataProvider('amounts')]
    public function test_to_cents(mixed $input, ?int $expected)
    {
        $this->assertSame($expected, Money::toCents($input));
    }

    public function test_from_cents()
    {
        $this->assertSame('1234.50', Money::fromCents(123450));
        $this->assertSame('-0.05', Money::fromCents(-5));
        $this->assertSame('0.00', Money::fromCents(null));
    }
}
