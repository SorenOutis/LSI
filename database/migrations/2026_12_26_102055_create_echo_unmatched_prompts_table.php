<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('echo_unmatched_prompts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('workspace_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->text('prompt');
            $table->string('normalized_prompt', 255)->index();
            $table->unsignedInteger('hit_count')->default(1);
            $table->string('status', 32)->default('pending')->index();
            $table->text('custom_reply')->nullable();
            $table->text('match_keywords')->nullable();
            $table->timestamp('last_asked_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('echo_unmatched_prompts');
    }
};
