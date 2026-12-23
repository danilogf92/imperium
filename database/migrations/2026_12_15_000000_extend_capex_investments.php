<?php

use App\Enums\InvestmentEnum;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'mysql') {
            $values = collect(InvestmentEnum::values())
                ->map(fn (string $value) => DB::getPdo()->quote($value))
                ->implode(', ');
            DB::statement("ALTER TABLE projects MODIFY investments ENUM($values) NOT NULL");
        }
    }

    public function down(): void
    {
        // Keep values that may already be in use by imported projects.
    }
};
