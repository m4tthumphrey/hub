<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DepositsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware(\Illuminate\Auth\Middleware\AuthenticateWithBasicAuth::class);
        $this->travelTo('2026-11-20 10:00:00');
    }

    private function source(int $monthly, ?int $day): int
    {
        $category = DB::table('wealth_source_categories')->insertGetId(['name' => 'Pensions', 'created_at' => now(), 'updated_at' => now()]);

        return DB::table('wealth_sources')->insertGetId([
            'category_id'    => $category, 'description' => 'Pension', 'who' => 'Matt',
            'regular_amount' => $monthly, 'regular_day' => $day,
            'current_amount' => 10000, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function deposits(int $id): array
    {
        return collect($this->getJson('/wealth/history')->assertOk()->json('deposits'))
            ->where('id', $id)
            ->map(fn ($deposit) => [$deposit['date'], $deposit['amount']])
            ->values()
            ->all();
    }

    public function test_the_first_load_logs_the_deposit_from_the_past_month_and_later_loads_add_one_a_month(): void
    {
        $id = $this->source(500, 15);

        $this->assertSame([['2026-11-15', 500]], $this->deposits($id));
        $this->assertSame([['2026-11-15', 500]], $this->deposits($id));

        $this->travelTo('2027-01-14 10:00:00');
        $this->assertSame([['2026-11-15', 500], ['2026-12-15', 500]], $this->deposits($id));

        $this->travelTo('2027-01-15 10:00:00');
        $this->assertCount(3, $this->deposits($id));
    }

    public function test_a_pay_in_day_past_the_end_of_the_month_uses_its_last_day(): void
    {
        $this->travelTo('2027-03-05 10:00:00');
        $id = $this->source(200, 31);

        $this->assertSame([['2027-02-28', 200]], $this->deposits($id));
    }

    public function test_changing_the_day_never_logs_a_month_twice(): void
    {
        $id = $this->source(500, 15);
        $this->deposits($id);

        $this->postJson('/wealth/update', ['id' => $id, 'name' => 'day', 'value' => 19])->assertOk();

        $this->assertSame(19, DB::table('wealth_sources')->where('id', $id)->value('regular_day'));
        $this->assertSame([['2026-11-15', 500]], $this->deposits($id));
    }

    public function test_nothing_is_logged_without_a_day_or_a_monthly_amount(): void
    {
        $noDay    = $this->source(500, null);
        $noAmount = $this->source(0, 15);

        $this->assertSame([], $this->deposits($noDay));
        $this->assertSame([], $this->deposits($noAmount));

        $this->postJson('/wealth/update', ['id' => $noAmount, 'name' => 'day', 'value' => 0])->assertOk();
        $this->assertNull(DB::table('wealth_sources')->where('id', $noAmount)->value('regular_day'));
    }

    public function test_the_command_logs_due_deposits(): void
    {
        $id = $this->source(500, 15);

        $this->artisan('wealth:log-deposits')->expectsOutput('Logged 1 deposit(s).')->assertSuccessful();
        $this->assertSame(1, DB::table('wealth_source_deposits')->where('source_id', $id)->count());
    }

    private function pending(int $id): int
    {
        return collect($this->getJson('/wealth/data')->json('sources'))->firstWhere('id', $id)['pending_deposit'];
    }

    public function test_a_one_off_deposit_waits_for_the_next_balance_update_and_is_dated_to_it(): void
    {
        $id = $this->source(0, null);

        $this->postJson('/wealth/deposits', ['id' => $id, 'amount' => 5000])->assertOk();
        $this->postJson('/wealth/deposits', ['id' => $id, 'amount' => 1000])->assertOk();

        $this->assertSame(6000, $this->pending($id));
        $this->assertSame([], $this->deposits($id));

        $this->travelTo('2026-11-25 09:00:00');
        $this->postJson('/wealth/update', ['id' => $id, 'name' => 'current', 'value' => 16200])->assertOk();

        $this->assertSame(0, $this->pending($id));
        $this->assertSame([['2026-11-25', 6000]], $this->deposits($id));

        // Later balances have nothing left to take off.
        $this->travelTo('2026-11-28 09:00:00');
        $this->postJson('/wealth/update', ['id' => $id, 'name' => 'current', 'value' => 16300])->assertOk();
        $this->assertSame([['2026-11-25', 6000]], $this->deposits($id));
    }

    public function test_one_off_deposits_on_the_same_day_add_up_and_sit_beside_the_regular_one(): void
    {
        $id = $this->source(500, 20);

        $this->postJson('/wealth/deposits', ['id' => $id, 'amount' => 2000])->assertOk();
        $this->postJson('/wealth/update', ['id' => $id, 'name' => 'current', 'value' => 12500])->assertOk();
        $this->postJson('/wealth/deposits', ['id' => $id, 'amount' => -300])->assertOk();
        $this->postJson('/wealth/update', ['id' => $id, 'name' => 'current', 'value' => 12200])->assertOk();

        $this->assertEqualsCanonicalizing([['2026-10-20', 500], ['2026-11-20', 500], ['2026-11-20', 1700]], $this->deposits($id));

        // A one-off never stands in for a month's regular deposit.
        $this->travelTo('2026-12-21 09:00:00');
        $this->postJson('/wealth/deposits', ['id' => $id, 'amount' => 100])->assertOk();
        $this->postJson('/wealth/update', ['id' => $id, 'name' => 'current', 'value' => 12900])->assertOk();
        $this->assertContains(['2026-12-20', 500], $this->deposits($id));
        $this->assertCount(5, $this->deposits($id));
    }

    public function test_a_waiting_one_off_deposit_can_be_removed(): void
    {
        $id = $this->source(0, null);

        $this->postJson('/wealth/deposits', ['id' => $id, 'amount' => 5000])->assertOk();
        $this->deleteJson("/wealth/deposits/{$id}")->assertOk();

        $this->assertSame(0, $this->pending($id));

        $this->postJson('/wealth/update', ['id' => $id, 'name' => 'current', 'value' => 15000])->assertOk();
        $this->assertSame([], $this->deposits($id));
    }

    public function test_a_one_off_deposit_needs_an_account_and_an_amount(): void
    {
        $id = $this->source(0, null);

        $this->postJson('/wealth/deposits', ['id' => $id, 'amount' => 0])->assertStatus(422);
        $this->postJson('/wealth/deposits', ['id' => $id])->assertStatus(422);
        $this->postJson('/wealth/deposits', ['id' => 999999, 'amount' => 100])->assertStatus(422);
    }

    public function test_a_one_off_deposit_can_be_given_the_past_date_it_went_in_on(): void
    {
        $id = $this->source(0, null);

        $this->postJson('/wealth/deposits', ['id' => $id, 'amount' => 20000, 'date' => '2026-03-10'])->assertOk();
        $this->postJson('/wealth/deposits', ['id' => $id, 'amount' => 500, 'date' => '2026-03-10'])->assertOk();

        // Nothing waits: it is already in a logged balance.
        $this->assertSame(0, $this->pending($id));
        $this->assertSame([['2026-03-10', 20500]], $this->deposits($id));

        // The same amount with a minus undoes it.
        $this->postJson('/wealth/deposits', ['id' => $id, 'amount' => -20500, 'date' => '2026-03-10'])->assertOk();
        $this->assertSame([], $this->deposits($id));

        $this->postJson('/wealth/deposits', ['id' => $id, 'amount' => 100, 'date' => now()->addDay()->toDateString()])->assertStatus(422);
        $this->postJson('/wealth/deposits', ['id' => $id, 'amount' => 100, 'date' => 'last week'])->assertStatus(422);
    }
}
