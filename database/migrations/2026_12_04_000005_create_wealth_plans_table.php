<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A plan is the forecast as it stood on the day it was saved, kept whole so later
 * balances can be compared with what was expected of them. One a day at most.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wealth_plans', function (Blueprint $table) {
            $table->id();
            $table->date('saved_on')->unique();
            $table->longText('data');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wealth_plans');
    }
};
