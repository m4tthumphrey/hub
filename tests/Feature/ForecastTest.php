<?php

namespace Tests\Feature;

use App\Models\Wealth\Liability;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ForecastTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware(\Illuminate\Auth\Middleware\AuthenticateWithBasicAuth::class);
        $this->travelTo('2026-12-04 10:00:00');

        // These tests build their own accounts, so drop the ones seeded by migrations.
        DB::table('wealth_source_values')->delete();
        DB::table('wealth_sources')->delete();
        DB::table('wealth_source_categories')->delete();
    }

    private function category(string $name, array $rates, bool $liquid = true): int
    {
        return DB::table('wealth_source_categories')->insertGetId([
            'name'       => $name, 'is_liquid' => $liquid,
            'growth_low' => $rates[0], 'growth_expected' => $rates[1], 'growth_high' => $rates[2],
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function source(int $category, int $amount, int $monthly = 0, ?int $day = null): void
    {
        DB::table('wealth_sources')->insert([
            'category_id'    => $category, 'description' => 'Account', 'who' => 'Matt',
            'regular_amount' => $monthly, 'regular_day' => $day,
            'current_amount' => $amount, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function forecast(): array
    {
        return $this->getJson('/wealth/forecast')->assertOk()->json();
    }

    public function test_each_category_is_projected_from_the_sum_of_its_accounts_and_their_deposits(): void
    {
        $savings = $this->category('Savings', [0, 0, 0]);
        $this->source($savings, 1000, 100, 15);
        $this->source($savings, 500, 50, 20);
        $this->category('Empty', [1, 2, 3]);

        $forecast = $this->forecast();
        $year     = array_search('2027-12-04', $forecast['dates']);

        $this->assertSame('2026-12-04', $forecast['today']);
        $this->assertSame(2.5, (float) $forecast['inflation']);
        $this->assertCount(1, $forecast['categories']);

        $category = $forecast['categories'][0];

        $this->assertSame('Savings', $category['name']);
        $this->assertTrue($category['is_liquid']);
        $this->assertSame(150, $category['monthly']);
        $this->assertSame(1500, $category['expected'][0]);
        $this->assertSame(1500 + 12 * 150, $category['expected'][$year]);
        $this->assertSame(12 * 150, $category['paid_in'][$year]);
        $this->assertCount(count($forecast['dates']), $category['expected']);
    }

    public function test_the_three_scenarios_use_the_category_rates(): void
    {
        $this->source($this->category('Stocks', [2, 6, 9]), 10000);

        $category = $this->forecast()['categories'][0];
        $year     = array_search('2027-12-04', $this->forecast()['dates']);

        $this->assertEquals(['low' => 2, 'expected' => 6, 'high' => 9], $category['rates']);
        $this->assertSame([10200, 10600, 10900], [$category['low'][$year], $category['expected'][$year], $category['high'][$year]]);
    }

    public function test_a_monthly_amount_without_a_pay_in_day_is_assumed_to_land_on_the_first(): void
    {
        $this->source($this->category('Savings', [0, 0, 0]), 0, 100);

        $forecast = $this->forecast();
        $paidIn   = array_combine($forecast['dates'], $forecast['categories'][0]['paid_in']);

        $this->assertSame(0, $paidIn['2026-12-31']);
        $this->assertSame(100, $paidIn['2027-01-01']);
    }

    public function test_liabilities_follow_the_repayment_schedule_down_to_nothing(): void
    {
        $mortgage = Liability::where('type', 'mortgage')->firstOrFail();

        $this->postJson("/wealth/liabilities/{$mortgage->id}/records", [
            'effective_date' => '2026-12-04', 'balance' => 120000, 'interest_rate' => 4, 'term_months' => 120,
        ])->assertOk();

        $forecast = $this->forecast();
        $owed     = array_combine($forecast['dates'], $forecast['liabilities']);
        $schedule = collect($this->getJson('/wealth/liabilities')->json('liabilities.0.schedule'))->pluck(1, 0);

        $this->assertSame(120000, $owed['2026-12-04']);
        $this->assertSame(120000, $owed['2027-01-03']);
        $this->assertSame((int) round($schedule['2027-01-04']), $owed['2027-01-04']);
        $this->assertSame((int) round($schedule['2031-12-04']), $owed['2031-12-04']);
        $this->assertSame(0, $owed['2036-12-04']);
        $this->assertSame(0, end($forecast['liabilities']));
    }

    public function test_nothing_owed_without_saved_liability_details(): void
    {
        $this->assertSame([0], array_values(array_unique($this->forecast()['liabilities'])));
    }
}
