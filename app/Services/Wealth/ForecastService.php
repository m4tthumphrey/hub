<?php

namespace App\Services\Wealth;

use App\Models\Wealth\Liability;
use Carbon\CarbonImmutable;
use DateTime;
use Illuminate\Support\Facades\DB;

/**
 * Carries today's balances forward: each category grows at its yearly rate with its accounts'
 * regular deposits added on their pay-in days, and each debt follows its repayment schedule.
 * Only accounts marked as forecast grow; the rest are held at today's value.
 *
 * Every category is projected three times, at its cautious, expected and optimistic rate.
 * Values are in future pounds; the dashboard takes inflation off when asked to.
 */
class ForecastService
{
    /** The forecast is daily this far ahead, then monthly. */
    public const DAILY_DAYS = 84;

    public const YEARS = 25;

    /** Accounts with a monthly amount but no pay-in day are assumed to be paid on this day. */
    public const DEFAULT_DAY = 1;

    private const SCENARIOS = ['low', 'expected', 'high'];

    public function __construct(
        private MortgageCalculator $calculator,
        private LiabilityService $liabilities,
        private GrowthHistory $history,
    ) {}

    /** Yearly inflation (%): the saved setting, or the default from config. */
    public static function inflation(): float
    {
        return (float) (DB::table('wealth_settings')->where('key', 'inflation')->value('value') ?? config('wealth.inflation'));
    }

    public function forecast(): array
    {
        $today   = CarbonImmutable::today();
        $dates   = self::dates($today);
        $sources = DB::table('wealth_sources')->get()->groupBy('category_id');
        $suggest = $this->history->suggestions();

        $categories = [];

        foreach (DB::table('wealth_source_categories')->orderBy('id')->get() as $category) {
            $accounts = $sources->get($category->id);

            if (! $accounts) {
                continue;
            }

            $forecast = $accounts->where('in_forecast', true);
            $held     = (int) $accounts->where('in_forecast', false)->sum('current_amount');

            $deposits = [];
            foreach ($forecast as $account) {
                if ($account->regular_amount > 0) {
                    $day            = $account->regular_day ?: self::DEFAULT_DAY;
                    $deposits[$day] = ($deposits[$day] ?? 0) + $account->regular_amount;
                }
            }

            $row = [
                'id'        => $category->id,
                'name'      => $category->name,
                'is_liquid' => (bool) $category->is_liquid,
                // Whether any of its accounts are forecast, and how much sits in the ones that are not.
                'forecast'  => $forecast->isNotEmpty(),
                'held'      => $held,
                'monthly'   => array_sum($deposits),
                'rates'     => [],
                // The rate this category's own history points to, when there is enough of it.
                'suggestion' => $suggest[$category->id] ?? null,
            ];

            foreach (self::SCENARIOS as $scenario) {
                $rate      = (float) $category->{'growth_'.$scenario};
                $projected = self::project((float) $forecast->sum('current_amount'), $deposits, $rate, $today->toDateString(), $dates);

                $row['rates'][$scenario] = $rate;
                $row[$scenario]          = array_map(fn (int $value) => $value + $held, $projected['values']);
                $row['paid_in']          = $projected['paid_in'];
            }

            $categories[] = $row;
        }

        return [
            'today'       => $today->toDateString(),
            'inflation'   => self::inflation(),
            'dates'       => $dates,
            'categories'  => $categories,
            'liabilities' => $this->liabilitiesOn($today, $dates),
            'targets'     => $this->targets(),
            'plans'       => $this->plans(),
        ];
    }

    /**
     * Keep today's forecast as a plan to measure later balances against, replacing one already
     * saved today. Returns the plan's id.
     */
    public function savePlan(): int
    {
        $forecast = $this->forecast();
        unset($forecast['targets'], $forecast['plans']);

        foreach ($forecast['categories'] as &$category) {
            unset($category['suggestion']);
        }

        DB::table('wealth_plans')->updateOrInsert(
            ['saved_on' => $forecast['today']],
            ['data' => json_encode($forecast), 'created_at' => now(), 'updated_at' => now()],
        );

        return DB::table('wealth_plans')->where('saved_on', $forecast['today'])->value('id');
    }

    /** The saved plans, newest first, without their figures. */
    private function plans(): array
    {
        return DB::table('wealth_plans')->orderByDesc('saved_on')->get(['id', 'saved_on'])
            ->map(fn ($plan) => ['id' => $plan->id, 'saved_on' => substr($plan->saved_on, 0, 10)])->all();
    }

    /** The saved targets, each naming the view it measures: net, liquid, c{category id} or liabilities. */
    private function targets(): array
    {
        return DB::table('wealth_targets')->orderBy('amount')->orderBy('id')->get()->map(fn ($target) => [
            'id'     => $target->id,
            'name'   => $target->name,
            'view'   => $target->measure === 'category' ? 'c'.$target->category_id : $target->measure,
            'amount' => (int) $target->amount,
        ])->all();
    }

    /** The dates the forecast reports on: today, each of the next DAILY_DAYS days, then monthly for YEARS years. */
    public static function dates(CarbonImmutable $today): array
    {
        $dates = [];

        for ($day = 0; $day <= self::DAILY_DAYS; $day++) {
            $dates[] = $today->addDays($day)->toDateString();
        }

        $lastDaily = end($dates);

        for ($month = 1; $month <= self::YEARS * 12; $month++) {
            $date = $today->addMonthsNoOverflow($month)->toDateString();

            if ($date > $lastDaily) {
                $dates[] = $date;
            }
        }

        return $dates;
    }

    /**
     * Grow a balance day by day from $today and report it on each of $dates (ascending, 'Y-m-d').
     * $deposits maps a day of the month to the amount paid in on it; a day past the end of a
     * shorter month is paid on that month's last day. Today's own deposit is taken as already in the balance.
     *
     * Returns ['values' => whole pounds per date, 'paid_in' => deposits made so far per date].
     */
    public static function project(float $balance, array $deposits, float $annualRate, string $today, array $dates): array
    {
        $growth = (1 + $annualRate / 100) ** (1 / 365);
        $wanted = array_flip($dates);
        $last   = end($dates);
        $paid   = 0.0;
        $values = [];
        $paidIn = [];

        $date = new DateTime($today);

        for ($current = $today; $current <= $last; $current = $date->modify('+1 day')->format('Y-m-d')) {
            if ($current !== $today) {
                $day         = (int) $date->format('j');
                $daysInMonth = (int) $date->format('t');
                $balance    *= $growth;

                foreach ($deposits as $payDay => $amount) {
                    if ($payDay === $day || ($day === $daysInMonth && $payDay > $day)) {
                        $balance += $amount;
                        $paid    += $amount;
                    }
                }
            }

            if (isset($wanted[$current])) {
                $values[] = (int) round($balance);
                $paidIn[] = (int) round($paid);
            }
        }

        return ['values' => $values, 'paid_in' => $paidIn];
    }

    /** What is owed in total on each date: today's balance, then each debt's schedule as it stands. */
    private function liabilitiesOn(CarbonImmutable $today, array $dates): array
    {
        $totals = array_fill(0, count($dates), 0.0);

        foreach (Liability::with('records')->get() as $liability) {
            $record = $liability->records->first();

            if (! $record) {
                continue;
            }

            $schedule = $this->calculator->forecast($this->liabilities->inputs($record))['schedule'];
            $row      = 0;
            $balance  = $this->liabilities->balanceOn($liability, $today) ?? 0.0;

            foreach ($dates as $index => $date) {
                // The balance steps down on each payment date after today.
                while (isset($schedule[$row]) && $schedule[$row][0] <= $date) {
                    if ($schedule[$row][0] > $dates[0]) {
                        $balance = $schedule[$row][1];
                    }
                    $row++;
                }

                $totals[$index] += $balance;
            }
        }

        return array_map(fn (float $total) => (int) round($total), $totals);
    }
}
