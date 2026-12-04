<?php

namespace Tests\Unit;

use App\Services\Wealth\ForecastService;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\TestCase;

class ForecastProjectionTest extends TestCase
{
    public function test_deposits_land_on_their_day_and_are_counted_as_paid_in(): void
    {
        $dates = ['2026-12-04', '2026-12-14', '2026-12-15', '2027-01-15'];

        $this->assertSame(
            ['values' => [1000, 1000, 1100, 1200], 'paid_in' => [0, 0, 100, 200]],
            ForecastService::project(1000, [15 => 100], 0, '2026-12-04', $dates),
        );
    }

    public function test_a_deposit_due_today_is_taken_as_already_in_the_balance(): void
    {
        $result = ForecastService::project(1000, [4 => 100], 0, '2026-12-04', ['2026-12-04', '2026-12-05', '2027-01-04']);

        $this->assertSame([1000, 1000, 1100], $result['values']);
    }

    public function test_a_year_of_growth_matches_the_yearly_rate(): void
    {
        $result = ForecastService::project(10000, [], 5, '2026-12-04', ['2026-12-04', '2027-12-04']);

        $this->assertSame([10000, 10500], $result['values']);
        $this->assertSame([0, 0], $result['paid_in']);
    }

    public function test_a_pay_in_day_past_the_end_of_the_month_is_paid_on_its_last_day(): void
    {
        $result = ForecastService::project(0, [31 => 50], 0, '2027-02-01', ['2027-02-27', '2027-02-28', '2027-03-30', '2027-03-31']);

        $this->assertSame([0, 50, 50, 100], $result['paid_in']);
    }

    public function test_deposits_earn_growth_from_the_day_they_land(): void
    {
        // £1,200 a year at 10%: more than the deposits alone, less than a full year's growth on all of them.
        $value = ForecastService::project(0, [1 => 100], 10, '2026-12-04', ['2027-12-04'])['values'][0];

        $this->assertGreaterThan(1200, $value);
        $this->assertLessThan(1320, $value);
    }

    public function test_dates_are_daily_at_first_and_then_monthly_for_25_years(): void
    {
        $dates = ForecastService::dates(CarbonImmutable::parse('2026-12-04'));

        $this->assertSame('2026-12-04', $dates[0]);
        $this->assertSame('2027-02-26', $dates[84]);
        $this->assertSame('2027-03-04', $dates[85]);
        $this->assertSame('2027-04-04', $dates[86]);
        $this->assertSame('2051-12-04', end($dates));
        $this->assertSame($dates, array_values(array_unique($dates)));
    }
}
