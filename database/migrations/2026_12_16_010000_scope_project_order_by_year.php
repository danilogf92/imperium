<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Postponed projects have no forecast. Read YY from SITE-YY-NN when available.
        $fallback = "CASE WHEN INSTR(pda_code, '-') > 0
            AND SUBSTR(pda_code, INSTR(pda_code, '-') + 1, 1) BETWEEN '0' AND '9'
            AND SUBSTR(pda_code, INSTR(pda_code, '-') + 2, 1) BETWEEN '0' AND '9'
            AND SUBSTR(pda_code, INSTR(pda_code, '-') + 3, 1) = '-'
            THEN 2000 + SUBSTR(pda_code, INSTR(pda_code, '-') + 1, 2) ELSE 0 END";

        Schema::table('projects', function (Blueprint $table) use ($fallback) {
            $table->unsignedSmallInteger('project_order_year')
                ->virtualAs("COALESCE(SUBSTR(forecast_start_date, 1, 4), $fallback)");
        });

        Schema::table('projects', function (Blueprint $table) {
            $table->unique(['company_id', 'project_order_year', 'order'], 'projects_company_year_order_unique');
            $table->dropUnique('projects_company_order_unique');
        });
    }

    public function down(): void
    {
        // Restore the original constraint first so a conflict leaves all orders intact.
        Schema::table('projects', function (Blueprint $table) {
            $table->unique(['company_id', 'order'], 'projects_company_order_unique');
            $table->dropUnique('projects_company_year_order_unique');
        });

        Schema::table('projects', function (Blueprint $table) {
            $table->dropColumn('project_order_year');
        });
    }
};
