<?php

use App\Enums\ProjectJustificationEnum;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        $values = collect(ProjectJustificationEnum::values())
            ->map(fn (string $value) => DB::getPdo()->quote($value))
            ->implode(', ');

        DB::statement("ALTER TABLE projects MODIFY justification ENUM($values) NOT NULL");
    }

    public function down(): void
    {
        // Keep existing projects that use Sustainability valid.
    }
};
