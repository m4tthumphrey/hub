<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RetirementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware(\Illuminate\Auth\Middleware\AuthenticateWithBasicAuth::class);
        $this->travelTo('2026-12-04 10:00:00');

        DB::table('wealth_source_values')->delete();
        DB::table('wealth_sources')->delete();
        DB::table('wealth_source_categories')->delete();
    }

    private function category(string $name, float $rate, bool $liquid = true): int
    {
        return DB::table('wealth_source_categories')->insertGetId([
            'name'       => $name, 'is_liquid' => $liquid,
            'growth_low' => $rate, 'growth_expected' => $rate, 'growth_high' => $rate,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function source(int $category, string $who, int $amount, int $monthly = 0, bool $forecast = true): int
    {
        return DB::table('wealth_sources')->insertGetId([
            'category_id'    => $category, 'description' => 'Account', 'who' => $who,
            'regular_amount' => $monthly, 'regular_day' => $monthly ? 10 : null, 'in_forecast' => $forecast,
            'current_amount' => $amount, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function retirement(): array
    {
        return $this->getJson('/wealth/forecast/retirement')->assertOk()->json();
    }

    public function test_each_person_gets_their_own_liquid_accounts_and_a_share_of_the_joint_ones(): void
    {
        $pensions = $this->category('Pensions', 0);
        $savings  = $this->category('Savings', 0);
        $property = $this->category('Property', 0, false);

        $this->source($pensions, 'Matt', 10000, 100);
        $this->source($pensions, 'Flo', 2000);
        $this->source($savings, 'Joint', 5000, 0, false);
        $this->source($savings, 'Matt', 300, 50, false);
        $this->source($property, 'Joint', 400000);

        $data          = $this->retirement();
        [$matt, $flo]  = $data['people'];

        $this->assertSame('2026-12-04', $data['dates'][0]);
        $this->assertSame('2027-12-04', $data['dates'][1]);
        $this->assertCount(46, $data['dates']);

        // Today: own accounts plus half the joint savings. The house is not liquid.
        $this->assertSame(['Matt', 12800], [$matt['name'], $matt['expected'][0]]);
        $this->assertSame(['Flo', 4500], [$flo['name'], $flo['expected'][0]]);

        // A year on: twelve pension deposits; accounts left out of the forecast are held flat.
        $this->assertSame(14000, $matt['expected'][1]);
        $this->assertSame(11200, $matt['pensions'][1]);
        $this->assertSame(4500, $flo['expected'][10]);
    }

    public function test_pots_grow_at_each_scenarios_rate(): void
    {
        $shares = DB::table('wealth_source_categories')->insertGetId([
            'name' => 'Stocks & Shares', 'is_liquid' => true, 'growth_low' => 0, 'growth_expected' => 5, 'growth_high' => 10,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->source($shares, 'Matt', 10000);

        $matt = $this->retirement()['people'][0];

        $this->assertSame(10000, $matt['low'][1]);
        $this->assertEqualsWithDelta(10500, $matt['expected'][1], 1);
        $this->assertEqualsWithDelta(11000, $matt['high'][1], 1);
        $this->assertSame(array_fill(0, 46, 0), $matt['pensions']);
    }

    public function test_settings_have_defaults_and_can_be_saved_and_cleared(): void
    {
        $savings = $this->category('Savings', 0);
        $this->source($savings, 'Matt', 100);
        $this->source($savings, 'Flo', 100);

        $data = $this->retirement();
        $this->assertSame([2046, 40000, 4], [$data['year'], $data['income'], $data['rate']]);
        $this->assertSame([null, 60, 20000], [$data['people'][0]['dob'], $data['people'][0]['age'], $data['people'][0]['income']]);

        $this->postJson('/wealth/forecast/retirement', [
            'year'   => 2044, 'income' => 45000, 'rate' => 3.5,
            'people' => [
                ['name' => 'Matt', 'dob' => '1984-05-01', 'age' => 58, 'income' => 30000],
                ['name' => 'Flo', 'dob' => '1986-02-10', 'age' => null, 'income' => null],
            ],
        ])->assertOk();

        $data = $this->retirement();
        $this->assertSame([2044, 45000, 3.5], [$data['year'], $data['income'], $data['rate']]);
        $this->assertSame(['1984-05-01', 58, 30000], [$data['people'][0]['dob'], $data['people'][0]['age'], $data['people'][0]['income']]);
        $this->assertSame(['1986-02-10', 60, 22500], [$data['people'][1]['dob'], $data['people'][1]['age'], $data['people'][1]['income']]);

        // Leaving something out puts it back to its default.
        $this->postJson('/wealth/forecast/retirement', ['year' => 2044, 'people' => [['name' => 'Matt']]])->assertOk();
        $data = $this->retirement();
        $this->assertSame([40000, null], [$data['income'], $data['people'][0]['dob']]);
        $this->assertSame('1986-02-10', $data['people'][1]['dob']);
    }

    public function test_settings_are_checked(): void
    {
        $this->source($this->category('Savings', 0), 'Matt', 100);

        $this->postJson('/wealth/forecast/retirement', ['people' => [['name' => 'Nobody', 'dob' => '1980-01-01']]])->assertJsonValidationErrors('people.0.name');
        $this->postJson('/wealth/forecast/retirement', ['people' => [['name' => 'Matt', 'dob' => '2030-01-01']]])->assertJsonValidationErrors('people.0.dob');
        $this->postJson('/wealth/forecast/retirement', ['year' => 2020])->assertJsonValidationErrors('year');
        $this->postJson('/wealth/forecast/retirement', ['rate' => 0])->assertJsonValidationErrors('rate');
    }
}
