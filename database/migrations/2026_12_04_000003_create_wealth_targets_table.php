<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Amounts to aim for on the Forecast tab: net worth, liquid wealth or one category
 * reaching a figure, or what is owed coming down to one.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wealth_targets', function (Blueprint $table) {
            $table->id();
            $table->string('name', 60)->nullable();
            // net, liquid, category or liabilities
            $table->string('measure', 16);
            $table->unsignedInteger('category_id')->nullable();
            $table->unsignedBigInteger('amount');
            $table->timestamps();

            $table->foreign('category_id')->references('id')->on('wealth_source_categories')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wealth_targets');
    }
};
