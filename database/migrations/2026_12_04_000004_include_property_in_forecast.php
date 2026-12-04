<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The house joins the forecast, growing at the Property rate. Held flat it loses
 * value to inflation every year, which understates net worth.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('wealth_sources')
            ->whereIn('category_id', DB::table('wealth_source_categories')->where('name', 'Property')->pluck('id'))
            ->update(['in_forecast' => true]);
    }

    public function down(): void
    {
        DB::table('wealth_sources')
            ->whereIn('category_id', DB::table('wealth_source_categories')->where('name', 'Property')->pluck('id'))
            ->update(['in_forecast' => false]);
    }
};
