<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Yearly growth assumptions for the forecast: a cautious, expected and optimistic
 * rate (in %) for each category, starting from long-run defaults.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('wealth_source_categories', function (Blueprint $table) {
            $table->decimal('growth_low', 5, 2)->default(2)->after('is_liquid');
            $table->decimal('growth_expected', 5, 2)->default(4)->after('growth_low');
            $table->decimal('growth_high', 5, 2)->default(6)->after('growth_expected');
        });

        $defaults = [
            'Savings'         => [3, 4, 4.5],
            'Stocks & Shares' => [2, 6, 9],
            'Pensions'        => [2.5, 5.5, 8],
            'Property'        => [1, 3, 4.5],
        ];

        foreach ($defaults as $name => [$low, $expected, $high]) {
            DB::table('wealth_source_categories')->where('name', $name)->update([
                'growth_low'      => $low,
                'growth_expected' => $expected,
                'growth_high'     => $high,
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('wealth_source_categories', function (Blueprint $table) {
            $table->dropColumn(['growth_low', 'growth_expected', 'growth_high']);
        });
    }
};
