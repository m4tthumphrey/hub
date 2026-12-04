<?php

namespace App\Http\Controllers;

use App\Services\Wealth\ForecastService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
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
}
