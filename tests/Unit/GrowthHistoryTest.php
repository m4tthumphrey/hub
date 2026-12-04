<?php

namespace Tests\Unit;

use App\Services\Wealth\GrowthHistory;
use PHPUnit\Framework\TestCase;

class GrowthHistoryTest extends TestCase
{
    public function test_growth_over_a_year_is_the_yearly_rate(): void
    {
        $rate = GrowthHistory::annualRate([
            ['values' => [['2025-12-04', 10000], ['2026-06-01', 10200], ['2026-12-04', 10500]], 'deposits' => []],
        ]);

        $this->assertSame(['rate' => 5.0, 'days' => 365, 'accounts' => 1], $rate);
    }

    public function test_money_paid_in_is_not_counted_as_growth(): void
    {
        // £1,200 paid in half way through and £100 of real growth on an average of £10,600.
        $rate = GrowthHistory::annualRate([
            ['values' => [['2026-01-01', 10000], ['2027-01-01', 11300]], 'deposits' => [['2026-07-02', 1200]]],
        ]);

        $this->assertSame(0.9, $rate['rate']);
    }

    public function test_deposits_outside_the_logged_span_are_ignored(): void
    {
        $rate = GrowthHistory::annualRate([
            ['values' => [['2026-01-01', 10000], ['2027-01-01', 10400]], 'deposits' => [['2026-01-01', 500], ['2027-02-01', 500]]],
        ]);

        $this->assertSame(4.0, $rate['rate']);
    }

    public function test_accounts_are_weighted_by_size_and_time(): void
    {
        $rate = GrowthHistory::annualRate([
            // A year at 10% on £1,000, and half a year at a 2% yearly pace on £10,000.
            ['values' => [['2026-01-01', 1000], ['2027-01-01', 1100]], 'deposits' => []],
            ['values' => [['2026-07-02', 10000], ['2027-01-01', 10100]], 'deposits' => []],
        ]);

        // £200 gained on £1,000 for a year plus £10,000 for half of one.
        $this->assertEqualsWithDelta(200 / (1000 + 10000 * 183 / 365) * 100, $rate['rate'], 0.05);
        $this->assertSame(365, $rate['days']);
        $this->assertSame(2, $rate['accounts']);
    }

    public function test_nothing_is_suggested_from_too_little_history(): void
    {
        $this->assertNull(GrowthHistory::annualRate([]));
        $this->assertNull(GrowthHistory::annualRate([['values' => [['2026-12-04', 10000]], 'deposits' => []]]));
        $this->assertNull(GrowthHistory::annualRate([['values' => [['2026-10-01', 10000], ['2026-12-04', 10100]], 'deposits' => []]]));
    }

    public function test_nothing_is_suggested_when_the_rate_is_implausible(): void
    {
        // A transfer in that was never logged as a deposit looks like 150% growth.
        $this->assertNull(GrowthHistory::annualRate([['values' => [['2026-01-01', 10000], ['2027-01-01', 25000]], 'deposits' => []]]));
        $this->assertNull(GrowthHistory::annualRate([['values' => [['2026-01-01', 10000], ['2027-01-01', 5000]], 'deposits' => []]]));
    }
}
