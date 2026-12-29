<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('td_player_progress');
        Schema::dropIfExists('td_runs');
        Schema::dropIfExists('td_wave_spawns');
        Schema::dropIfExists('td_waves');
        Schema::dropIfExists('td_levels');
        Schema::dropIfExists('td_difficulties');
        Schema::dropIfExists('td_towers');
        Schema::dropIfExists('td_enemies');
        Schema::dropIfExists('td_maps');
    }

    public function down(): void
    {
        // Games and Tower Defense have been permanently retired.
    }
};
