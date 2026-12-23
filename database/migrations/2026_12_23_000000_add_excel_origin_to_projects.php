<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Null preserves unknown provenance for projects created before this migration.
        Schema::table('projects', fn (Blueprint $table) => $table->boolean('imported_from_excel')->nullable());
    }

    public function down(): void
    {
        Schema::table('projects', fn (Blueprint $table) => $table->dropColumn('imported_from_excel'));
    }
};
