<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('workspaces', function (Blueprint $table): void {
            $table->unsignedInteger('paid_seats')->default(0)->after('slug');
            $table->string('billing_cycle', 20)->nullable()->after('paid_seats');
            $table->timestamp('plan_paid_at')->nullable()->after('billing_cycle');
            $table->timestamp('plan_expires_at')->nullable()->after('plan_paid_at');
            $table->string('last_payment_reference', 120)->nullable()->after('plan_expires_at');
        });
    }

    public function down(): void
    {
        Schema::table('workspaces', function (Blueprint $table): void {
            $table->dropColumn([
                'paid_seats',
                'billing_cycle',
                'plan_paid_at',
                'plan_expires_at',
                'last_payment_reference',
            ]);
        });
    }
};
