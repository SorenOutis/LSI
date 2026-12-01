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
        Schema::table('study_decks', function (Blueprint $table): void {
            $table->string('subject', 80)->nullable()->after('description');
            $table->index(['workspace_id', 'subject']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('study_decks', function (Blueprint $table): void {
            $table->dropIndex(['workspace_id', 'subject']);
            $table->dropColumn('subject');
        });
    }
};
