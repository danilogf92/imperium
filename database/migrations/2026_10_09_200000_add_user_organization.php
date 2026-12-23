<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('job_titles', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->timestamps();
        });

        // Nullable to preserve existing accounts. Administrators complete their profiles.
        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('country_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('primary_company_id')->nullable()->constrained('companies')->restrictOnDelete();
            $table->foreignId('job_title_id')->nullable()->constrained()->restrictOnDelete();
        });
        // company_user already exists: reuse it for membership without granting permissions.
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('job_title_id');
            $table->dropConstrainedForeignId('primary_company_id');
            $table->dropConstrainedForeignId('country_id');
        });
        Schema::dropIfExists('job_titles');
    }
};
