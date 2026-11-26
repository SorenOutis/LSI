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
        if (Schema::hasColumn('chat_messages', 'activity_steps') && Schema::hasColumn('chat_messages', 'thinking_ms')) {
            return;
        }

        Schema::table('chat_messages', function (Blueprint $table): void {
            if (! Schema::hasColumn('chat_messages', 'activity_steps')) {
                $table->json('activity_steps')->nullable()->after('thinking');
            }

            if (! Schema::hasColumn('chat_messages', 'thinking_ms')) {
                $table->unsignedInteger('thinking_ms')->nullable()->after('activity_steps');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $columns = array_values(array_filter([
            Schema::hasColumn('chat_messages', 'activity_steps') ? 'activity_steps' : null,
            Schema::hasColumn('chat_messages', 'thinking_ms') ? 'thinking_ms' : null,
        ]));

        if ($columns === []) {
            return;
        }

        Schema::table('chat_messages', function (Blueprint $table) use ($columns): void {
            $table->dropColumn($columns);
        });
    }
};
