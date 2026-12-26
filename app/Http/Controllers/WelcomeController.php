<?php

namespace App\Http\Controllers;

use App\Models\AiBot;
use App\Models\Setting;
use App\Support\PaymentPricing;
use Laravel\Fortify\Features;

class WelcomeController extends Controller
{
    public function __invoke()
    {
        $botProfiles = AiBot::withoutGlobalScopes()
            ->where('is_active', true)
            ->orderByRaw('workspace_id IS NULL DESC')
            ->orderByDesc('updated_at')
            ->orderBy('id')
            ->get(['slug', 'name', 'title', 'avatar', 'policy'])
            ->unique('slug')
            ->mapWithKeys(function (AiBot $bot): array {
                $avatarUrl = $bot->avatarUrl();
                $emoji = is_string($bot->avatar) && $avatarUrl === null && trim($bot->avatar) !== ''
                    ? trim($bot->avatar)
                    : null;
                $role = $bot->title ?: ($bot->policy['identity']['role'] ?? null);

                return [
                    $bot->slug => [
                        'name' => $bot->name,
                        'role' => is_string($role) && trim($role) !== '' ? trim($role) : null,
                        'avatarUrl' => $avatarUrl,
                        'avatar' => $emoji,
                    ],
                ];
            })
            ->all();

        $botAvatars = collect($botProfiles)
            ->map(fn (array $profile): ?string => $profile['avatarUrl'])
            ->filter()
            ->all();

        return inertia('Welcome', [
            'canRegister' => Features::enabled(Features::registration()) && (bool) Setting::get('registration_enabled', true),
            'botAvatars' => $botAvatars,
            'botProfiles' => $botProfiles,
            'pricing' => [
                'courseAccessPricePhp' => PaymentPricing::courseAccessPricePhp(),
                'courseAccessPriceLabel' => PaymentPricing::courseAccessPriceLabel(),
                'certificateReleasePricePhp' => PaymentPricing::certificateReleasePricePhp(),
                'certificateReleasePriceLabel' => PaymentPricing::certificateReleasePriceLabel(),
                'sectionCertificatePaymentRequired' => PaymentPricing::sectionCertificatePaymentRequired(),
                'workspaceSeatMonthlyPricePhp' => PaymentPricing::workspaceSeatMonthlyPricePhp(),
                'workspaceSeatMonthlyPriceLabel' => PaymentPricing::workspaceSeatMonthlyPriceLabel(),
                'workspaceSeatSemesterPricePhp' => PaymentPricing::workspaceSeatSemesterPricePhp(),
                'workspaceSeatSemesterPriceLabel' => PaymentPricing::workspaceSeatSemesterPriceLabel(),
                'workspaceSeatSemesterSavingsPercent' => PaymentPricing::workspaceSeatSemesterSavingsPercent(),
            ],
        ]);
    }
}
