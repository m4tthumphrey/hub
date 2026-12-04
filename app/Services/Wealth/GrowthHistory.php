<?php

namespace App\Services\Wealth;

use Illuminate\Support\Facades\DB;

/**
 * How fast a category has really grown, from its accounts' logged values with the money
 * paid in taken out. Used to suggest a growth rate for the forecast.
 */
class GrowthHistory
{
    /** Less history than this says too little to suggest anything. */
    public const MIN_DAYS = 90;

    /** An account moving by more than this (% a year, or in total when it has under a year logged) had money moved that was not logged, so it is left out. */
    public const PLAUSIBLE = [-25, 40];

    /**
     * The yearly growth rate (%) across a set of accounts, each given as
     * ['values' => [[date, value], ...], 'deposits' => [[date, amount], ...]] with dates as 'Y-m-d'.
     *
     * Each account is measured from its first logged value to its last. The rate is the total gain,
     * less deposits, over the total money invested weighted by how long it was there (Modified Dietz),
     * so accounts with different amounts of history can be combined.
     *
     * Returns ['rate', 'days', 'accounts'], or null without enough steady history.
     */
    public static function annualRate(array $accounts): ?array
    {
        $gain       = 0.0;
        $poundYears = 0.0;
        $longest    = 0;
        $counted    = 0;

        foreach ($accounts as $account) {
            $values = $account['values'];
            sort($values);

            if (count($values) < 2) {
                continue;
            }

            [$start, $opening] = $values[0];
            [$end, $closing]   = end($values);
            $days              = self::days($start, $end);

            if ($days < 1) {
                continue;
            }

            $paidIn  = 0.0;
            $capital = (float) $opening;

            foreach ($account['deposits'] ?? [] as [$date, $amount]) {
                if ($date > $start && $date <= $end) {
                    $paidIn  += $amount;
                    $capital += $amount * self::days($date, $end) / $days;
                }
            }

            $accountGain  = $closing - $opening - $paidIn;
            $accountYears = $capital * $days / 365;

            if ($accountYears <= 0) {
                continue;
            }

            // Judged over a year at least: a good fortnight is not a sign of missing deposits.
            $accountRate = $accountGain / ($capital * max(1, $days / 365)) * 100;

            if ($accountRate < self::PLAUSIBLE[0] || $accountRate > self::PLAUSIBLE[1]) {
                continue;
            }

            $gain       += $accountGain;
            $poundYears += $accountYears;
            $longest     = max($longest, $days);
            $counted++;
        }

        if ($longest < self::MIN_DAYS || $poundYears <= 0) {
            return null;
        }

        return ['rate' => round($gain / $poundYears * 100, 1), 'days' => $longest, 'accounts' => $counted];
    }

    /**
     * Suggested rates keyed by category id, from the accounts that are forecast.
     * A category without enough history is left out.
     *
     * An account is only measured over the stretch where the money paid into it is known:
     * one with a monthly amount starts at its first logged deposit (and is skipped if none
     * has been logged); one without is measured over everything logged for it.
     */
    public function suggestions(): array
    {
        $values   = DB::table('wealth_source_values')->orderBy('created_at')->get()->groupBy('source_id');
        $deposits = DB::table('wealth_source_deposits')->whereNotNull('date')->orderBy('date')->get()->groupBy('source_id');

        $suggestions = [];

        foreach (DB::table('wealth_sources')->where('in_forecast', true)->get()->groupBy('category_id') as $categoryId => $sources) {
            $accounts = [];

            foreach ($sources as $source) {
                $paidIn = collect($deposits->get($source->id, []));
                $from   = '';

                if ($source->regular_amount > 0) {
                    $from = $paidIn->firstWhere('kind', 'regular')?->date;

                    if (! $from) {
                        continue;
                    }
                }

                // The last value logged each day.
                $byDay = [];
                foreach ($values->get($source->id, []) as $value) {
                    $day = substr($value->created_at, 0, 10);

                    if ($day >= $from) {
                        $byDay[$day] = (float) $value->value;
                    }
                }

                $accounts[] = [
                    'values'   => array_map(null, array_keys($byDay), array_values($byDay)),
                    'deposits' => $paidIn->map(fn ($d) => [substr($d->date, 0, 10), (float) $d->amount])->all(),
                ];
            }

            if ($suggestion = self::annualRate($accounts)) {
                $suggestions[$categoryId] = $suggestion;
            }
        }

        return $suggestions;
    }

    private static function days(string $from, string $to): int
    {
        return (int) round((strtotime($to.' UTC') - strtotime($from.' UTC')) / 86400);
    }
}
