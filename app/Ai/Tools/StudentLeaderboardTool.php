<?php

declare(strict_types=1);

namespace App\Ai\Tools;

use App\Models\Season;
use App\Services\LeaderboardService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Collection;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class StudentLeaderboardTool implements Tool
{
    public function description(): Stringable|string
    {
        return 'Get the current student\'s leaderboard standings — rank, total players, top 5 leaders, and XP needed to pass the next rank across their sections or self-study board.';
    }

    public function handle(Request $request): Stringable|string
    {
        $user = auth()->user();

        if (! $user) {
            return 'No user is currently authenticated.';
        }

        $season = Season::current();
        if (! $season) {
            return 'There is no active season right now.';
        }

        $boards = app(LeaderboardService::class)->forViewer($user, $season);

        if ($boards === []) {
            return 'No leaderboard data is available for the student right now.';
        }

        $summary = collect($boards)->map(function (array $board): array {
            $users = $board['users'] instanceof Collection
                ? $board['users']
                : collect($board['users'] ?? []);

            $userRank = (int) ($board['userRank'] ?? 0);
            $totalPlayers = (int) ($board['totalPlayers'] ?? $users->count());

            $topLeaders = $users->take(5)->values()->map(function (array $entry, int $index): array {
                $isBlurred = (bool) ($entry['blurred'] ?? false);
                $isCurrent = (bool) ($entry['isCurrentUser'] ?? false);

                return [
                    'rank' => $index + 1,
                    'name' => ($isBlurred && ! $isCurrent) ? 'Hidden Learner' : (string) ($entry['name'] ?? 'Learner'),
                    'xp' => (float) ($entry['xp'] ?? 0),
                    'level' => (int) ($entry['level'] ?? 1),
                    'streak' => (int) ($entry['streak'] ?? 0),
                    'is_current_user' => $isCurrent,
                ];
            })->all();

            $xpToNextRank = null;
            $viewerIndex = $users->search(fn (array $entry): bool => (bool) ($entry['isCurrentUser'] ?? false));
            if ($viewerIndex !== false && $viewerIndex > 0) {
                $viewerXp = (float) ($users[$viewerIndex]['xp'] ?? 0);
                $aheadXp = (float) ($users[$viewerIndex - 1]['xp'] ?? 0);
                $xpToNextRank = max(0.0, round($aheadXp - $viewerXp, 2));
            }

            return [
                'board_name' => (string) ($board['sectionName'] ?? 'Leaderboard'),
                'user_rank' => $userRank,
                'total_players' => $totalPlayers,
                'xp_to_next_rank' => $xpToNextRank,
                'top_leaders' => $topLeaders,
            ];
        })->values()->all();

        return (string) json_encode([
            'season' => (string) $season->name,
            'boards' => $summary,
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
