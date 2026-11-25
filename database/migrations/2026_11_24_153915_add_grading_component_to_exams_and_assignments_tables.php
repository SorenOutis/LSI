<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('exams', function (Blueprint $table): void {
            $table->string('grading_component', 40)->nullable()->after('term');
        });

        Schema::table('assignments', function (Blueprint $table): void {
            $table->string('grading_component', 40)->nullable()->after('term');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('exams', function (Blueprint $table): void {
            $table->dropColumn('grading_component');
        });

        Schema::table('assignments', function (Blueprint $table): void {
            $table->dropColumn('grading_component');
        });
    }
};
