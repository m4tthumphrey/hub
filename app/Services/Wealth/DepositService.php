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
        $last  = $source->deposits()->max('date');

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

    public function syncAll(): int
    {
        return Source::whereNotNull('regular_day')->get()->sum(fn (Source $source) => $this->syncLog($source));
    }
}
