<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('data', fn (Blueprint $table) => $table->json('currency_sources')->nullable());
    }

    public function down(): void
    {
        Schema::table('data', fn (Blueprint $table) => $table->dropColumn('currency_sources'));
    }
};
