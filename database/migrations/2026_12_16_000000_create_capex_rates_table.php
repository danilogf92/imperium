<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $legacy = config('capex.rates.2027');
        if (filled($legacy) && (! is_numeric($legacy) || $legacy <= 0 || $legacy > 99999999.99 || round($legacy, 2) != $legacy)) {
            throw new RuntimeException('Check CAPEX_RATE_2027 before migrating.');
        }

        Schema::create('capex_rates', function (Blueprint $table) {
            $table->unsignedSmallInteger('year')->primary();
            $table->decimal('rate', 10, 2);
        });

        if (filled($legacy)) {
            DB::table('capex_rates')->insert(['year' => 2027, 'rate' => $legacy]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('capex_rates');
    }
};
