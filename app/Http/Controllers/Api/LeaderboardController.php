<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Season;
use App\Services\LeaderboardService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LeaderboardController extends Controller
{
    public function __construct(
        protected LeaderboardService $leaderboardService,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user();
        $seasonId = $request->integer('season_id');
        $season = $seasonId ? Season::find($seasonId) : Season::current();
        $effectiveSeason = $this->leaderboardService->resolveEffectiveSeasonForViewer($user, $season);

        $sectionLeaderboards = $this->leaderboardService->forViewer($user, $effectiveSeason);

        if ($effectiveSeason === null && $sectionLeaderboards === []) {
            return response()->json(['leaderboards' => [], 'selectedSeason' => null]);
        }

        return response()->json([
            'leaderboards' => $sectionLeaderboards,
            'selectedSeason' => $effectiveSeason
                ? [
                    'id' => $effectiveSeason->id,
                    'name' => $effectiveSeason->name,
                ]
                : null,
        ]);
    }
}
