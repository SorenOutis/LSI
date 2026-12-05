<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('lessons', function (Blueprint $table): void {
            $table->json('objectives')->nullable()->after('video_url');
            $table->unsignedSmallInteger('estimated_minutes')->nullable()->after('objectives');
            $table->json('key_takeaways')->nullable()->after('estimated_minutes');
        });
    }

    public function down(): void
    {
        Schema::table('lessons', function (Blueprint $table): void {
            $table->dropColumn(['objectives', 'estimated_minutes', 'key_takeaways']);
        });
    }
};
