<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Two things the forecast needs to be meaningful:
 *
 * - Each account says whether it is forecast. Pensions and stocks & shares start switched on;
 *   everything else (savings that come and go, the house) is held at today's value.
 * - One-off deposits. A deposit is entered without a date and waits for the account's next
 *   balance update, which it is then dated to, so that update's rise is not read as growth.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('wealth_sources', function (Blueprint $table) {
            $table->boolean('in_forecast')->default(false)->after('regular_day');
        });

        $forecast = DB::table('wealth_source_categories')->whereIn('name', ['Pensions', 'Stocks & Shares'])->pluck('id');
        DB::table('wealth_sources')->whereIn('category_id', $forecast)->update(['in_forecast' => true]);

        Schema::table('wealth_source_deposits', function (Blueprint $table) {
            $table->string('kind', 10)->default('regular')->after('amount');
            $table->date('date')->nullable()->change();
            $table->dropUnique(['source_id', 'date']);
            $table->unique(['source_id', 'date', 'kind']);
        });
    }

    public function down(): void
    {
        DB::table('wealth_source_deposits')->where('kind', '!=', 'regular')->delete();

        Schema::table('wealth_source_deposits', function (Blueprint $table) {
            $table->dropUnique(['source_id', 'date', 'kind']);
            $table->dropColumn('kind');
            $table->date('date')->nullable(false)->change();
            $table->unique(['source_id', 'date']);
        });

        Schema::table('wealth_sources', function (Blueprint $table) {
            $table->dropColumn('in_forecast');
        });
    }
};
