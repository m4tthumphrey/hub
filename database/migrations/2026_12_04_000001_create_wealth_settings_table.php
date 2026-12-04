<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Single values the dashboard lets you change, starting with the inflation rate
 * the forecast uses. A missing key falls back to config/wealth.php.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wealth_settings', function (Blueprint $table) {
            $table->string('key', 50)->primary();
            $table->string('value', 100);
            $table->timestamp('updated_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wealth_settings');
    }
};
