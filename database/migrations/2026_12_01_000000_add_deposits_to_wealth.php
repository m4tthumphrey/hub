<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Regular deposits: the day of the month an account's monthly amount is paid in,
 * and a log of each deposit so growth can be told apart from money paid in.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('wealth_sources', function (Blueprint $table) {
            $table->unsignedTinyInteger('regular_day')->nullable()->after('regular_amount');
        });

        Schema::create('wealth_source_deposits', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('source_id');
            $table->integer('amount');
            $table->date('date');
            $table->timestamp('created_at');

            $table->unique(['source_id', 'date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wealth_source_deposits');

        Schema::table('wealth_sources', function (Blueprint $table) {
            $table->dropColumn('regular_day');
        });
    }
};
