<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('study_cards', function (Blueprint $table): void {
            $table->string('image_path', 500)->nullable()->after('front');
            $table->string('image_alt', 300)->nullable()->after('image_path');
        });
    }

    public function down(): void
    {
        Schema::table('study_cards', function (Blueprint $table): void {
            $table->dropColumn(['image_path', 'image_alt']);
        });
    }
};
