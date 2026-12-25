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
        Schema::table('course_certificates', function (Blueprint $table) {
            $table->timestamp('paid_at')->nullable()->after('issued_at');
            $table->string('payment_reference', 100)->nullable()->after('paid_at');
            $table->unsignedInteger('payment_amount_centavos')->nullable()->after('payment_reference');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('course_certificates', function (Blueprint $table) {
            $table->dropColumn(['paid_at', 'payment_reference', 'payment_amount_centavos']);
        });
    }
};
