<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('workspaces', function (Blueprint $table): void {
            $table->timestamp('trial_ends_at')->nullable()->after('plan_expires_at');
            $table->boolean('is_complimentary')->default(false)->after('trial_ends_at');
            $table->timestamp('locked_at')->nullable()->after('is_complimentary');
            $table->string('preferred_billing_cycle', 20)->nullable()->after('locked_at');
            $table->timestamp('trial_reminder_sent_at')->nullable()->after('preferred_billing_cycle');
            $table->timestamp('trial_expired_notified_at')->nullable()->after('trial_reminder_sent_at');
        });
    }

    public function down(): void
    {
        Schema::table('workspaces', function (Blueprint $table): void {
            $table->dropColumn([
                'trial_ends_at',
                'is_complimentary',
                'locked_at',
                'preferred_billing_cycle',
                'trial_reminder_sent_at',
                'trial_expired_notified_at',
            ]);
        });
    }
};
