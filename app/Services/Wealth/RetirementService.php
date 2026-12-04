<?php

namespace App\Services\Wealth;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * What each person's liquid accounts would be worth in each coming year if they carried on
 * paying in, at the cautious, expected and optimistic rates. The dashboard reads a pot off
 * these for whichever stopping date is chosen. Accounts held jointly are shared out equally.
 *
 * Values are in future pounds. There is no state pension and no drawdown: the income a pot
 * supports is a yearly share of it, worked out by the dashboard.
 */
class RetirementService
{
    public const YEARS = 45;

    /** The age private pensions can first be drawn from 2028. */
    public const PENSION_ACCESS_AGE = 57;

    public const JOINT = 'Joint';

    private const SCENARIOS = ['low', 'expected', 'high'];

    private const DEFAULTS = ['age' => 60, 'income' => 40000, 'rate' => 4.0];

    /** The people accounts belong to, in the order they were first added. */
    public static function people(): array
    {
        return DB::table('wealth_sources')->where('who', '!=', self::JOINT)->orderBy('id')->pluck('who')->unique()->values()->all();
    }

    public function data(): array
    {
        $today    = CarbonImmutable::today();
        $dates    = array_map(fn (int $year) => $today->addYearsNoOverflow($year)->toDateString(), range(0, self::YEARS));
        $settings = DB::table('wealth_settings')->where('key', 'like', 'retire.%')->pluck('value', 'key');
        $names    = self::people();
        $income   = (int) ($settings['retire.income'] ?? self::DEFAULTS['income']);

        $categories = DB::table('wealth_source_categories')->where('is_liquid', true)->get();
        $sources    = DB::table('wealth_sources')->whereIn('category_id', $categories->pluck('id'))->get();

        $people = [];

        foreach ($names as $name) {
            $person = [
                'name'     => $name,
                'dob'      => $settings["retire.dob.{$name}"] ?? null,
                'age'      => (int) ($settings["retire.age.{$name}"] ?? self::DEFAULTS['age']),
                'income'   => (int) ($settings["retire.income.{$name}"] ?? round($income / count($names))),
                'pensions' => array_fill(0, count($dates), 0),
            ] + array_fill_keys(self::SCENARIOS, array_fill(0, count($dates), 0));

            foreach ($categories as $category) {
                $balance  = 0.0;
                $held     = 0.0;
                $deposits = [];

                foreach ($sources->where('category_id', $category->id) as $account) {
                    $share = $account->who === $name ? 1 : ($account->who === self::JOINT ? 1 / count($names) : 0);

                    if (! $account->in_forecast) {
                        $held += $account->current_amount * $share;

                        continue;
                    }

                    $balance += $account->current_amount * $share;

                    if ($account->regular_amount > 0 && $share > 0) {
                        $day            = $account->regular_day ?: ForecastService::DEFAULT_DAY;
                        $deposits[$day] = ($deposits[$day] ?? 0) + $account->regular_amount * $share;
                    }
                }

                foreach (self::SCENARIOS as $scenario) {
                    $values = ForecastService::project($balance, $deposits, (float) $category->{'growth_'.$scenario}, $today->toDateString(), $dates)['values'];

                    foreach ($values as $i => $value) {
                        $person[$scenario][$i] += (int) round($value + $held);

                        if ($scenario === 'expected' && $category->name === 'Pensions') {
                            $person['pensions'][$i] += (int) round($value + $held);
                        }
                    }
                }
            }

            $people[] = $person;
        }

        return [
            'today'      => $today->toDateString(),
            'inflation'  => ForecastService::inflation(),
            'dates'      => $dates,
            'access_age' => self::PENSION_ACCESS_AGE,
            // Together: the year you both stop, the income wanted between you, and the share of a pot drawn each year.
            'year'       => (int) ($settings['retire.year'] ?? $today->year + 20),
            'income'     => $income,
            'rate'       => (float) ($settings['retire.rate'] ?? self::DEFAULTS['rate']),
            'people'     => $people,
        ];
    }

    /** Save the retirement settings; a null value goes back to its default. */
    public function save(array $data): void
    {
        $values = [
            'retire.year'   => $data['year'] ?? null,
            'retire.income' => $data['income'] ?? null,
            'retire.rate'   => $data['rate'] ?? null,
        ];

        foreach ($data['people'] ?? [] as $person) {
            foreach (['dob', 'age', 'income'] as $field) {
                $values["retire.{$field}.{$person['name']}"] = $person[$field] ?? null;
            }
        }

        foreach ($values as $key => $value) {
            if ($value === null || $value === '') {
                DB::table('wealth_settings')->where('key', $key)->delete();
            } else {
                DB::table('wealth_settings')->updateOrInsert(['key' => $key], ['value' => (string) $value, 'updated_at' => now()]);
            }
        }
    }
}
