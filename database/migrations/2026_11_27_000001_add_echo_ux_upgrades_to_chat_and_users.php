<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('chat_messages')) {
            Schema::table('chat_messages', function (Blueprint $table): void {
                if (! Schema::hasColumn('chat_messages', 'feedback')) {
                    $table->string('feedback', 16)->nullable()->after('attachments');
                }
                if (! Schema::hasColumn('chat_messages', 'feedback_note')) {
                    $table->string('feedback_note', 255)->nullable()->after('feedback');
                }
            });
        }

        if (Schema::hasTable('users')) {
            Schema::table('users', function (Blueprint $table): void {
                if (! Schema::hasColumn('users', 'ai_response_style')) {
                    $table->string('ai_response_style', 24)->nullable()->after('onboarding_tours');
                }
                if (! Schema::hasColumn('users', 'ai_custom_instructions')) {
                    $table->text('ai_custom_instructions')->nullable()->after('ai_response_style');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('chat_messages')) {
            Schema::table('chat_messages', function (Blueprint $table): void {
                if (Schema::hasColumn('chat_messages', 'feedback_note')) {
                    $table->dropColumn('feedback_note');
                }
                if (Schema::hasColumn('chat_messages', 'feedback')) {
                    $table->dropColumn('feedback');
                }
            });
        }

        if (Schema::hasTable('users')) {
            Schema::table('users', function (Blueprint $table): void {
                if (Schema::hasColumn('users', 'ai_custom_instructions')) {
                    $table->dropColumn('ai_custom_instructions');
                }
                if (Schema::hasColumn('users', 'ai_response_style')) {
                    $table->dropColumn('ai_response_style');
                }
            });
        }
    }
};
