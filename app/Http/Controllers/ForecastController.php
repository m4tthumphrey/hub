<?php

namespace App\Http\Controllers;

use App\Services\Wealth\ForecastService;
use App\Services\Wealth\RetirementService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ForecastController
{
    /** Projected balances for the Forecast tab, with the assumptions behind them. */
    public function index(ForecastService $forecast): array
    {
        return $forecast->forecast();
    }

    /** Save the yearly growth rates for each category and the inflation rate. */
    public function updateAssumptions(Request $request): array
    {
        $rate = ['required', 'numeric', 'min:-20', 'max:30'];

        $data = $request->validate([
            'inflation'             => ['required', 'numeric', 'min:0', 'max:20'],
            'categories'            => ['present', 'array'],
            'categories.*.id'       => ['required', 'integer', 'distinct', 'exists:wealth_source_categories,id'],
            'categories.*.low'      => $rate,
            'categories.*.expected' => $rate,
            'categories.*.high'     => $rate,
        ]);

        foreach ($data['categories'] as $category) {
            if ($category['low'] > $category['expected'] || $category['expected'] > $category['high']) {
                $name = DB::table('wealth_source_categories')->where('id', $category['id'])->value('name');

                throw ValidationException::withMessages([
                    'categories' => "{$name}: the cautious rate cannot be above the expected one, or the expected above the optimistic.",
                ]);
            }
        }

        DB::transaction(function () use ($data) {
            foreach ($data['categories'] as $category) {
                DB::table('wealth_source_categories')->where('id', $category['id'])->update([
                    'growth_low'      => $category['low'],
                    'growth_expected' => $category['expected'],
                    'growth_high'     => $category['high'],
                    'updated_at'      => now(),
                ]);
            }

            DB::table('wealth_settings')->updateOrInsert(
                ['key' => 'inflation'],
                ['value' => (string) (float) $data['inflation'], 'updated_at' => now()],
            );
        });

        return ['status' => 'ok'];
    }

    /** Each person's pots in the coming years, with the retirement settings. */
    public function retirement(RetirementService $retirement): array
    {
        return $retirement->data();
    }

    public function updateRetirement(Request $request, RetirementService $retirement): array
    {
        $retirement->save($request->validate([
            'year'            => ['nullable', 'integer', 'min:'.now()->year, 'max:'.(now()->year + RetirementService::YEARS)],
            'income'          => ['nullable', 'integer', 'min:0', 'max:9999999'],
            'rate'            => ['nullable', 'numeric', 'min:0.5', 'max:15'],
            'people'          => ['array'],
            'people.*.name'   => ['required', 'string', 'distinct', Rule::in(RetirementService::people())],
            'people.*.dob'    => ['nullable', 'date_format:Y-m-d', 'before:today', 'after:1900-01-01'],
            'people.*.age'    => ['nullable', 'integer', 'min:30', 'max:90'],
            'people.*.income' => ['nullable', 'integer', 'min:0', 'max:9999999'],
        ]));

        return ['status' => 'ok'];
    }

    /** Save today's forecast as the plan to be measured against. */
    public function storePlan(ForecastService $forecast): array
    {
        return ['status' => 'ok', 'id' => $forecast->savePlan()];
    }

    /** A saved plan: the forecast as it was returned on the day it was saved. */
    public function showPlan(int $plan): array
    {
        $data = DB::table('wealth_plans')->where('id', $plan)->value('data');

        abort_unless($data, 404);

        return json_decode($data, true);
    }

    public function destroyPlan(int $plan): array
    {
        DB::table('wealth_plans')->where('id', $plan)->delete();

        return ['status' => 'ok'];
    }

    /** Add a target: a view of the forecast (net, liquid, c{category id} or liabilities) and the amount to reach. */
    public function storeTarget(Request $request): array
    {
        $id = DB::table('wealth_targets')->insertGetId($this->target($request) + ['created_at' => now(), 'updated_at' => now()]);

        return ['status' => 'ok', 'id' => $id];
    }

    public function updateTarget(Request $request, int $target): array
    {
        abort_unless(DB::table('wealth_targets')->where('id', $target)->exists(), 404);

        DB::table('wealth_targets')->where('id', $target)->update($this->target($request) + ['updated_at' => now()]);

        return ['status' => 'ok'];
    }

    public function destroyTarget(int $target): array
    {
        DB::table('wealth_targets')->where('id', $target)->delete();

        return ['status' => 'ok'];
    }

    /** A target's columns from the request. Only a debt can aim for nothing. */
    private function target(Request $request): array
    {
        $data = $request->validate([
            'name'   => ['nullable', 'string', 'max:60'],
            'view'   => ['required', 'string', 'regex:/^(net|liquid|liabilities|c\d+)$/'],
            'amount' => ['required', 'integer', 'min:0', 'max:999999999'],
        ]);

        $category = str_starts_with($data['view'], 'c') ? (int) substr($data['view'], 1) : null;

        if ($category && ! DB::table('wealth_source_categories')->where('id', $category)->exists()) {
            throw ValidationException::withMessages(['view' => 'That category no longer exists.']);
        }

        if ($data['amount'] === 0 && $data['view'] !== 'liabilities') {
            throw ValidationException::withMessages(['amount' => 'Enter the amount to reach.']);
        }

        return [
            'name'        => trim($data['name'] ?? '') ?: null,
            'measure'     => $category ? 'category' : $data['view'],
            'category_id' => $category,
            'amount'      => $data['amount'],
        ];
    }
}
