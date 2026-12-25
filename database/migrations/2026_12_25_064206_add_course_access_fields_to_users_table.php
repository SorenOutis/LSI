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
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('has_paid_course_access')->default(false)->after('is_banned');
            $table->timestamp('course_access_paid_at')->nullable()->after('has_paid_course_access');
            $table->string('course_access_payment_reference', 100)->nullable()->after('course_access_paid_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn([
                'has_paid_course_access',
                'course_access_paid_at',
                'course_access_payment_reference',
            ]);
        });
    }
};
