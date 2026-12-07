<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('courses', function (Blueprint $table): void {
            $table->string('certificate_template_image')->nullable()->after('cover_photo');
            $table->json('certificate_config')->nullable()->after('certificate_template_image');
            $table->string('learner_badge_name')->nullable()->after('certificate_config');
            $table->text('learner_badge_description')->nullable()->after('learner_badge_name');
            $table->string('learner_badge_image')->nullable()->after('learner_badge_description');
        });
    }

    public function down(): void
    {
        Schema::table('courses', function (Blueprint $table): void {
            $table->dropColumn([
                'certificate_template_image',
                'certificate_config',
                'learner_badge_name',
                'learner_badge_description',
                'learner_badge_image',
            ]);
        });
    }
};
