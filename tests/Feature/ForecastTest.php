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

    private function source(int $category, int $amount, int $monthly = 0, ?int $day = null, bool $forecast = true): int
    {
        return DB::table('wealth_sources')->insertGetId([
            'category_id'    => $category, 'description' => 'Account', 'who' => 'Matt',
            'regular_amount' => $monthly, 'regular_day' => $day, 'in_forecast' => $forecast,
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

    public function test_a_category_with_enough_history_suggests_its_own_growth_rate(): void
    {
        $savings = $this->category('Savings', [3, 4, 4.5]);
        $account = $this->source($savings, 10410);
        $this->source($this->category('Stocks', [2, 6, 9]), 5000);

        DB::table('wealth_source_values')->insert([
            ['source_id' => $account, 'value' => 10000, 'created_at' => '2025-12-04 09:00:00'],
            ['source_id' => $account, 'value' => 10410, 'created_at' => '2026-12-04 09:00:00'],
        ]);

        $categories = collect($this->forecast()['categories'])->keyBy('name');

        $this->assertEquals(['rate' => 4.1, 'days' => 365, 'accounts' => 1], $categories['Savings']['suggestion']);
        $this->assertNull($categories['Stocks']['suggestion']);
    }

    public function test_an_account_with_a_monthly_amount_is_only_measured_from_its_first_logged_deposit(): void
    {
        $pensions = $this->category('Pensions', [2.5, 5.5, 8]);
        $steady   = $this->source($pensions, 11000);
        $paidInto = $this->source($pensions, 20000, 500, 15);
        $noLog    = $this->source($pensions, 9000, 300);

        DB::table('wealth_source_values')->insert([
            ['source_id' => $steady, 'value' => 10000, 'created_at' => '2025-12-04 09:00:00'],
            ['source_id' => $steady, 'value' => 11000, 'created_at' => '2026-12-04 09:00:00'],
            // A year of unlogged saving, then logged deposits from November.
            ['source_id' => $paidInto, 'value' => 5000, 'created_at' => '2025-12-04 09:00:00'],
            ['source_id' => $paidInto, 'value' => 19500, 'created_at' => '2026-11-20 09:00:00'],
            ['source_id' => $paidInto, 'value' => 20000, 'created_at' => '2026-12-04 09:00:00'],
            // Never given a pay-in day, so nothing is known about what went in.
            ['source_id' => $noLog, 'value' => 1000, 'created_at' => '2025-12-04 09:00:00'],
            ['source_id' => $noLog, 'value' => 9000, 'created_at' => '2026-12-04 09:00:00'],
        ]);
        DB::table('wealth_source_deposits')->insert(['source_id' => $paidInto, 'amount' => 500, 'kind' => 'regular', 'date' => '2026-11-15', 'created_at' => now()]);

        $suggestion = $this->forecast()['categories'][0]['suggestion'];

        // The steady account's 10% for a year, plus two weeks of the other from 20 November.
        $this->assertSame(365, $suggestion['days']);
        $this->assertSame(2, $suggestion['accounts']);
        $this->assertEqualsWithDelta(1500 / (10000 + 19500 * 14 / 365) * 100, $suggestion['rate'], 0.06);
    }

    public function test_accounts_left_out_of_the_forecast_are_held_at_todays_value(): void
    {
        $savings = $this->category('Savings', [5, 5, 5]);
        $this->source($savings, 4000, 100, 1, forecast: false);

        $stocks = $this->category('Stocks', [10, 10, 10]);
        $this->source($stocks, 1000);
        $this->source($stocks, 500, 50, 1, forecast: false);

        $forecast   = $this->forecast();
        $year       = array_search('2027-12-04', $forecast['dates']);
        $categories = collect($forecast['categories'])->keyBy('name');

        $this->assertFalse($categories['Savings']['forecast']);
        $this->assertSame(4000, $categories['Savings']['held']);
        $this->assertSame(0, $categories['Savings']['monthly']);
        $this->assertSame([4000], array_values(array_unique($categories['Savings']['expected'])));

        $this->assertTrue($categories['Stocks']['forecast']);
        $this->assertSame(500, $categories['Stocks']['held']);
        $this->assertSame(1500, $categories['Stocks']['expected'][0]);
        $this->assertSame(1100 + 500, $categories['Stocks']['expected'][$year]);
        $this->assertSame(0, $categories['Stocks']['paid_in'][$year]);
    }

    public function test_an_account_can_be_switched_in_and_out_of_the_forecast(): void
    {
        $id = $this->source($this->category('Savings', [5, 5, 5]), 4000, forecast: false);

        $this->postJson('/wealth/update', ['id' => $id, 'name' => 'forecast', 'value' => 1])->assertOk();
        $this->assertTrue($this->forecast()['categories'][0]['forecast']);
        $this->assertSame(1, collect($this->getJson('/wealth/data')->json('sources'))->firstWhere('id', $id)['in_forecast']);

        $this->postJson('/wealth/update', ['id' => $id, 'name' => 'forecast', 'value' => 0])->assertOk();
        $this->assertFalse($this->forecast()['categories'][0]['forecast']);
    }

    public function test_assumptions_can_be_changed(): void
    {
        $savings = $this->category('Savings', [3, 4, 4.5]);
        $this->source($savings, 10000);

        $this->postJson('/wealth/forecast/assumptions', [
            'inflation'  => 3,
            'categories' => [['id' => $savings, 'low' => 1, 'expected' => 2, 'high' => 5.25]],
        ])->assertOk();

        $forecast = $this->forecast();
        $year     = array_search('2027-12-04', $forecast['dates']);

        $this->assertEquals(3, $forecast['inflation']);
        $this->assertEquals(['low' => 1, 'expected' => 2, 'high' => 5.25], $forecast['categories'][0]['rates']);
        $this->assertSame(10200, $forecast['categories'][0]['expected'][$year]);
    }

    public function test_assumptions_must_run_from_cautious_to_optimistic(): void
    {
        $savings = $this->category('Savings', [3, 4, 4.5]);

        $this->postJson('/wealth/forecast/assumptions', [
            'inflation'  => 2.5,
            'categories' => [['id' => $savings, 'low' => 5, 'expected' => 4, 'high' => 6]],
        ])->assertStatus(422)->assertJsonValidationErrors('categories');

        $this->postJson('/wealth/forecast/assumptions', [
            'inflation'  => 2.5,
            'categories' => [['id' => $savings, 'low' => 1, 'expected' => 4, 'high' => 80]],
        ])->assertStatus(422);

        $this->postJson('/wealth/forecast/assumptions', ['inflation' => -1, 'categories' => []])->assertStatus(422);

        $this->assertEquals(4, DB::table('wealth_source_categories')->where('id', $savings)->value('growth_expected'));
    }

    public function test_nothing_owed_without_saved_liability_details(): void
    {
        $this->assertSame([0], array_values(array_unique($this->forecast()['liabilities'])));
    }

    public function test_targets_can_be_added_changed_and_removed(): void
    {
        $pensions = $this->category('Pensions', [2, 5, 8], false);
        $this->source($pensions, 1000);

        $this->postJson('/wealth/forecast/targets', ['view' => 'net', 'amount' => 1000000, 'name' => ' Millionaire '])->assertOk();
        $id = $this->postJson('/wealth/forecast/targets', ['view' => 'c'.$pensions, 'amount' => 500000])->assertOk()->json('id');
        $this->postJson('/wealth/forecast/targets', ['view' => 'liabilities', 'amount' => 0])->assertOk();

        // Smallest first.
        $this->assertSame([
            ['view' => 'liabilities', 'amount' => 0, 'name' => null],
            ['view' => 'c'.$pensions, 'amount' => 500000, 'name' => null],
            ['view' => 'net', 'amount' => 1000000, 'name' => 'Millionaire'],
        ], array_map(fn ($target) => ['view' => $target['view'], 'amount' => $target['amount'], 'name' => $target['name']], $this->forecast()['targets']));

        $this->putJson("/wealth/forecast/targets/{$id}", ['view' => 'liquid', 'amount' => 250000, 'name' => 'Bridge'])->assertOk();
        $this->assertDatabaseHas('wealth_targets', ['id' => $id, 'measure' => 'liquid', 'category_id' => null, 'amount' => 250000, 'name' => 'Bridge']);

        $this->deleteJson("/wealth/forecast/targets/{$id}")->assertOk();
        $this->assertCount(2, $this->forecast()['targets']);
        $this->putJson("/wealth/forecast/targets/{$id}", ['view' => 'net', 'amount' => 1])->assertNotFound();
    }

    public function test_a_target_needs_a_real_view_and_an_amount(): void
    {
        $this->postJson('/wealth/forecast/targets', ['view' => 'net', 'amount' => 0])->assertJsonValidationErrors('amount');
        $this->postJson('/wealth/forecast/targets', ['view' => 'net', 'amount' => -5])->assertJsonValidationErrors('amount');
        $this->postJson('/wealth/forecast/targets', ['view' => 'c999', 'amount' => 100])->assertJsonValidationErrors('view');
        $this->postJson('/wealth/forecast/targets', ['view' => 'house', 'amount' => 100])->assertJsonValidationErrors('view');

        $this->assertDatabaseCount('wealth_targets', 0);
    }

    public function test_a_categorys_targets_go_with_it(): void
    {
        $pensions = $this->category('Pensions', [2, 5, 8], false);
        $this->postJson('/wealth/forecast/targets', ['view' => 'c'.$pensions, 'amount' => 500000])->assertOk();

        DB::table('wealth_source_categories')->where('id', $pensions)->delete();

        $this->assertDatabaseCount('wealth_targets', 0);
    }

    public function test_a_plan_keeps_the_forecast_as_it_was_when_saved(): void
    {
        $shares = $this->category('Stocks & Shares', [2, 6, 9]);
        $source = $this->source($shares, 10000, 100, 15);
        $this->postJson('/wealth/forecast/targets', ['view' => 'liquid', 'amount' => 50000])->assertOk();

        $saved = $this->forecast();
        $id    = $this->postJson('/wealth/forecast/plans')->assertOk()->json('id');

        // The account moves on; the plan does not.
        $this->travelTo('2027-03-04 10:00:00');
        DB::table('wealth_sources')->where('id', $source)->update(['current_amount' => 12000]);

        $plan = $this->getJson("/wealth/forecast/plans/{$id}")->assertOk()->json();

        $this->assertSame('2026-12-04', $plan['today']);
        $this->assertSame($saved['dates'], $plan['dates']);
        $this->assertSame($saved['categories'][0]['expected'], $plan['categories'][0]['expected']);
        $this->assertSame($saved['liabilities'], $plan['liabilities']);
        $this->assertArrayNotHasKey('targets', $plan);
        $this->assertArrayNotHasKey('suggestion', $plan['categories'][0]);

        $this->assertSame([['id' => $id, 'saved_on' => '2026-12-04']], $this->forecast()['plans']);
    }

    public function test_plans_are_one_a_day_listed_newest_first_and_can_be_deleted(): void
    {
        $shares = $this->category('Stocks & Shares', [2, 6, 9]);
        $source = $this->source($shares, 10000);

        $first = $this->postJson('/wealth/forecast/plans')->assertOk()->json('id');

        // Saving again the same day replaces that day's plan.
        DB::table('wealth_sources')->where('id', $source)->update(['current_amount' => 11000]);
        $this->assertSame($first, $this->postJson('/wealth/forecast/plans')->assertOk()->json('id'));
        $this->assertSame(11000, $this->getJson("/wealth/forecast/plans/{$first}")->json('categories.0.expected.0'));

        $this->travelTo('2027-01-10 10:00:00');
        $second = $this->postJson('/wealth/forecast/plans')->assertOk()->json('id');

        $this->assertSame([$second, $first], array_column($this->forecast()['plans'], 'id'));

        $this->deleteJson("/wealth/forecast/plans/{$second}")->assertOk();
        $this->assertSame([$first], array_column($this->forecast()['plans'], 'id'));
        $this->getJson("/wealth/forecast/plans/{$second}")->assertNotFound();
    }
}
