<?php

namespace Tests\Feature;

use App\Models\Wealth\Source;
use App\Services\Wealth\ScreenshotTextParser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MonzoScreenshotTest extends TestCase
{
    use RefreshDatabase;

    // OCR text from a real Monzo Savings screen, with the home equity details replaced.
    private const TEXT = <<<'TEXT'
        10:52 N
        100
        £25,000.00
        £25,000 added in November
        Savings
        £0.00 earned in November
        + Add money
        Create Pot
        Savings
        Boosted Instant Access
        £25,000.00 ›
        See more
        Auto Grow
        Set it, forget it, build good habits
        Set up
        Invest for your child's future with Junior ISAs
        Eligibility criteria and terms apply
        Home equity • 1 Example Street
        10.0%
        £12,345
        + £10,000 since purchase
        Make your next step
        Home
        Grow
        ←
        Payments
        ?
        Help
        TEXT;

    private function monzoId(): int
    {
        return Source::where('description', 'Monzo Savings')->firstOrFail()->id;
    }

    public function test_migration_adds_monzo_savings_as_a_liquid_source(): void
    {
        $this->assertDatabaseHas('wealth_sources', [
            'description' => 'Monzo Savings', 'who' => 'Matt', 'current_amount' => 25000,
        ]);
        $this->assertDatabaseHas('wealth_source_values', ['source_id' => $this->monzoId(), 'value' => 25000]);
    }

    public function test_reads_the_headline_total(): void
    {
        $updates = (new ScreenshotTextParser)->parse(self::TEXT, 'Monzo');

        $this->assertSame([$this->monzoId() => 25000.0], $updates);
    }

    public function test_headline_total_wins_over_the_amounts_below_it(): void
    {
        // The total across pots, not a single pot, earnings or home equity.
        $text = "10:52\n£26,250.40\n£1,250 added in December\nSavings\n£41.12 earned in December\n"
            ."Boosted Instant Access\n£20,000.00 ›\nRainy day\n£6,250.40 ›\n£12,345";

        $this->assertSame([$this->monzoId() => 26250.4], (new ScreenshotTextParser)->parse($text, 'Monzo'));
    }

    public function test_screenshot_endpoint_logs_the_balance(): void
    {
        $this->withoutMiddleware(\Illuminate\Auth\Middleware\AuthenticateWithBasicAuth::class);

        $text = "10:52\n£25,104.17\n£0 added in December\nSavings\n£104.17 earned in December";

        $this->post('/wealth/screenshot', ['text' => $text, 'app' => 'Monzo'])->assertOk();

        $this->assertDatabaseHas('wealth_sources', ['description' => 'Monzo Savings', 'current_amount' => 25104]);
        $this->assertDatabaseHas('wealth_source_values', [
            'source_id' => $this->monzoId(), 'value' => 25104, 'origin' => 'screenshot',
        ]);
    }
}
