<?php

namespace App\Services\Wealth;

use App\Models\Wealth\Source;
use Carbon\CarbonImmutable;

class DepositService
{
    /** How far back the first run looks, so the dashboard's month view has its deposit straight away. */
    private const FIRST_RUN_DAYS = 31;

    /**
     * Log the regular deposits that have fallen due for a source: one a month, on its pay-in day
     * (or the last day of a shorter month), for the monthly amount as it stands today.
     * Returns the number of deposits added.
     */
    public function syncLog(Source $source): int
    {
        if ($source->regular_amount <= 0 || ! $source->regular_day) {
            return 0;
        }

        $today = CarbonImmutable::today();
        $last  = $source->deposits()->where('kind', 'regular')->max('date');

        // Carry on from the month after the last deposit, so changing the day never logs a month twice.
        $earliest = $last ? CarbonImmutable::parse($last)->addMonthNoOverflow()->startOfMonth() : $today->subDays(self::FIRST_RUN_DAYS);
        $added    = 0;

        for ($month = $earliest->startOfMonth(); $month->lte($today); $month = $month->addMonthNoOverflow()) {
            $date = $month->day(min($source->regular_day, $month->daysInMonth));

            if ($date->gte($earliest) && $date->lte($today)) {
                $source->deposits()->create(['amount' => $source->regular_amount, 'date' => $date->toDateString()]);
                $added++;
            }
        }

        return $added;
    }

    /**
     * Note a one-off deposit (or, as a negative amount, money taken out). Without a date it waits
     * for the account's next balance update, which is the first to include it. With one, it is
     * money a logged balance already includes, and is recorded on that day.
     */
    public function addOneOff(Source $source, int $amount, ?string $date = null): void
    {
        if ($date) {
            $this->addOn($source, $amount, $date);
        } else {
            $source->deposits()->create(['amount' => $amount, 'kind' => 'one_off', 'date' => null]);
        }
    }

    /**
     * A new balance has been logged: date any waiting one-off deposits to today, so the
     * change that balance shows is counted as money paid in rather than growth.
     */
    public function applyPending(Source $source): void
    {
        $pending = $source->deposits()->where('kind', 'one_off')->whereNull('date')->get();

        if ($pending->isEmpty()) {
            return;
        }

        $source->deposits()->whereIn('id', $pending->pluck('id'))->delete();

        $this->addOn($source, (int) $pending->sum('amount'), CarbonImmutable::today()->toDateString());
    }

    /** One-off deposits on the same day are kept as one; a pair that cancels out leaves nothing. */
    private function addOn(Source $source, int $amount, string $date): void
    {
        $existing = $source->deposits()->where('kind', 'one_off')->where('date', $date)->first();

        if (! $existing) {
            $source->deposits()->create(['amount' => $amount, 'kind' => 'one_off', 'date' => $date]);
        } elseif ($existing->amount + $amount === 0) {
            $existing->delete();
        } else {
            $existing->increment('amount', $amount);
        }
    }

    /** Forget one-off deposits that are still waiting for a balance update. */
    public function clearPending(Source $source): void
    {
        $source->deposits()->where('kind', 'one_off')->whereNull('date')->delete();
    }

    public function syncAll(): int
    {
        return Source::whereNotNull('regular_day')->get()->sum(fn (Source $source) => $this->syncLog($source));
    }
}
