<?php

namespace App\Http\Controllers;

use App\Models\AiBot;
use App\Models\Setting;
use Laravel\Fortify\Features;

class WelcomeController extends Controller
{
    public function __invoke()
    {
        $botAvatars = AiBot::query()
            ->where('is_active', true)
            ->whereNotNull('avatar')
            ->orderByRaw('workspace_id IS NULL DESC')
            ->orderBy('id')
            ->get(['slug', 'avatar'])
            ->mapWithKeys(function (AiBot $bot): array {
                $url = $bot->avatarUrl();

                return $url ? [$bot->slug => $url] : [];
            })
            ->all();

        return inertia('Welcome', [
            'canRegister' => Features::enabled(Features::registration()) && (bool) Setting::get('registration_enabled', true),
            'botAvatars' => $botAvatars,
        ]);
    }
}
