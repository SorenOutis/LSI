<?php

namespace App\Filament\Pages;

use App\Models\AiBot;
use App\Models\Announcement;
use App\Models\Assignment;
use App\Models\ChatMessage;
use App\Models\ChatSession;
use App\Models\Exam;
use App\Models\PendingAiAction;
use App\Models\Section;
use App\Models\Setting;
use App\Models\StudyDeck;
use App\Models\User;
use App\Services\AiProviderConfigurator;
use App\Services\AiSdkProviderService;
use App\Services\Documents\PdfConverter;
use App\Services\GeminiAIService;
use App\Support\AiBotsGate;
use App\Support\PublicFileUrl;
use App\Support\WorkspaceContext;
use Filament\Facades\Filament;
use Filament\Navigation\NavigationItem;
use Filament\Pages\Page;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AdminAiChat extends Page
{
    protected static string $layout = 'filament-panels::components.layout.base';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-sparkles';

    protected static string|\UnitEnum|null $navigationGroup = 'AI Studio';

    protected static ?int $navigationSort = 1;

    protected static ?string $title = 'Echo AI';

    protected static ?string $navigationLabel = 'Echo AI';

    protected static ?string $slug = 'ai-chat';

    protected string $view = 'filament.pages.ai-chat';

    public static function canAccess(): bool
    {
        $user = Filament::auth()->user();

        if (! $user?->is_admin) {
            return false;
        }

        if ($user->isSuperAdmin()) {
            return true;
        }

        return (bool) Setting::get('admin_ai_chat_enabled', true);
    }

    /**
     * @return array<NavigationItem>
     */
    public static function getNavigationItems(): array
    {
        return [
            NavigationItem::make(static::getNavigationLabel())
                ->group(static::getNavigationGroup())
                ->icon(static::getNavigationIcon())
                ->activeIcon(static::getActiveNavigationIcon())
                ->sort(static::getNavigationSort())
                ->url(static::getNavigationUrl())
                ->openUrlInNewTab(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $user = Filament::auth()->user();
        $provider = (string) Setting::get('ai_provider', 'gemini');

        $providerLabel = AiSdkProviderService::textProviderLabels()[$provider]
            ?? (str_starts_with($provider, 'openai-compatible') ? 'OpenAI Compatible' : ucfirst($provider));

        $model = match (true) {
            $provider === 'gemini' => Setting::get('gemini_chat_model', GeminiAIService::DEFAULT_CHAT_MODEL),
            $provider === 'groq' => Setting::get('groq_model', 'llama-3.1-8b-instant'),
            $provider === 'cloudflare' => Setting::get('cloudflare_model', '@cf/zai-org/glm-4.7-flash'),
            AiSdkProviderService::isSdkRouted($provider) => AiSdkProviderService::for($provider)->model() ?: 'Standard model',
            default => 'Standard model',
        };

        $pdfDocumentsEnabled = app(PdfConverter::class)->available();

        $workspace = app(WorkspaceContext::class)->workspace();

        $workspaceStats = [
            'sections' => $workspace ? Section::query()->where('workspace_id', $workspace->id)->count() : 0,
            'students' => $workspace
                ? DB::table('workspace_user')->where('workspace_id', $workspace->id)->where('role', 'student')->count()
                : 0,
            'pendingApprovals' => $user
                ? PendingAiAction::query()
                    ->where('user_id', $user->id)
                    ->where('status', PendingAiAction::STATUS_PENDING)
                    ->where('expires_at', '>', now())
                    ->count()
                : 0,
        ];

        $requestedParam = request()->query('c') ?? request()->query('session');
        $initialActiveSession = null;

        $sessionsQuery = ChatSession::query()
            ->with('bot:id,name,slug')
            ->where('user_id', $user?->id)
            ->latest('updated_at')
            ->limit(30)
            ->get();

        if ($requestedParam && $user) {
            $hasUuidCol = ChatSession::hasUuidColumn();
            $isParamUuid = is_string($requestedParam) && Str::isUuid($requestedParam);
            $isParamNumeric = is_numeric($requestedParam);

            $matchedSession = $sessionsQuery->first(function (ChatSession $s) use ($requestedParam, $hasUuidCol): bool {
                return (string) $s->id === (string) $requestedParam
                    || ($hasUuidCol && $s->uuid && $s->uuid === $requestedParam);
            });

            if (! $matchedSession && ($isParamNumeric || ($hasUuidCol && $isParamUuid))) {
                $matchedSession = ChatSession::query()
                    ->where('user_id', $user->id)
                    ->where(function ($q) use ($requestedParam, $isParamNumeric, $hasUuidCol, $isParamUuid): void {
                        if ($isParamNumeric) {
                            $q->where('id', (int) $requestedParam);
                        } elseif ($hasUuidCol && $isParamUuid) {
                            $q->where('uuid', $requestedParam);
                        } else {
                            $q->whereRaw('1 = 0');
                        }
                    })
                    ->first();

                if ($matchedSession) {
                    $sessionsQuery->prepend($matchedSession);
                }
            }

            $initialActiveSession = $matchedSession;
        }

        $workspaceId = $workspace?->id;
        $activeBots = $workspaceId
            ? AiBot::query()->withoutGlobalScope('workspace')->where('workspace_id', $workspaceId)->where('is_active', true)->orderBy('name')->get()
            : collect();
        $specialists = $activeBots->where('kind', AiBot::KIND_SPECIALIST)->values();
        $coordinator = $activeBots->firstWhere('kind', AiBot::KIND_COORDINATOR);

        $initialSessions = $sessionsQuery
            ->map(fn (ChatSession $session) => [
                'id' => $session->id,
                'uuid' => $session->uuid ?? null,
                'title' => $session->title ?: 'New chat',
                'mode' => $session->mode,
                'bot' => $session->bot ? [
                    'id' => $session->bot->id,
                    'name' => $session->bot->name,
                    'slug' => $session->bot->slug,
                ] : null,
                'participantBotIds' => array_values(array_map('intval', (array) $session->participant_bot_ids)),
                'updated_at' => $session->updated_at?->toISOString(),
                'updated_at_human' => $session->updated_at?->diffForHumans(),
            ])
            ->values()
            ->all();

        $workspaceSections = $workspaceId
            ? Section::query()
                ->withoutGlobalScope('workspace')
                ->where('workspace_id', $workspaceId)
                ->orderBy('name')
                ->get(['id', 'name', 'school_level'])
                ->map(fn (Section $section): array => [
                    'id' => $section->id,
                    'name' => $section->name,
                    'schoolLevel' => $section->school_level,
                ])
                ->all()
            : [];

        $workspaceStudents = $workspaceId
            ? User::query()
                ->where('is_admin', false)
                ->where(function ($membership) use ($workspaceId): void {
                    $membership->whereHas('workspaces', fn ($q) => $q->whereKey($workspaceId))
                        ->orWhereHas('sections', fn ($q) => $q->where('sections.workspace_id', $workspaceId))
                        ->orWhere('current_workspace_id', $workspaceId);
                })
                ->with(['sections' => fn ($q) => $q->withoutGlobalScope('workspace')->where('sections.workspace_id', $workspaceId)->select('sections.id')])
                ->orderBy('name')
                ->limit(300)
                ->get(['id', 'name'])
                ->map(fn (User $student): array => [
                    'id' => $student->id,
                    'name' => $student->name,
                    'sectionIds' => $student->sections->pluck('id')->map(fn ($id): int => (int) $id)->values()->all(),
                ])
                ->all()
            : [];

        $initialMessages = $initialActiveSession
            ? $initialActiveSession->messages()
                ->with('bot:id,name,slug')
                ->select(['id', 'session_id', 'bot_id', 'role', 'content', 'thinking', 'activity_steps', 'thinking_ms', 'attachments', 'feedback', 'feedback_note', 'created_at'])
                ->reorder()
                ->latest('id')
                ->limit(50)
                ->get()
                ->reverse()
                ->values()
                ->map(fn (ChatMessage $message): array => [
                    'id' => $message->id,
                    'role' => $message->role,
                    'content' => $message->content,
                    'thinking' => $message->thinking,
                    'activitySteps' => $message->activity_steps ?? [],
                    'thinkingMs' => $message->thinking_ms ? max(1, (int) round($message->thinking_ms / 1000)) : null,
                    'attachments' => $message->attachments,
                    'feedback' => $message->feedback,
                    'feedbackNote' => $message->feedback_note,
                    'bot' => $message->bot ? [
                        'id' => $message->bot->id,
                        'name' => $message->bot->name,
                        'slug' => $message->bot->slug,
                    ] : null,
                    'createdAt' => $message->created_at?->toIso8601String(),
                ])
                ->all()
            : null;

        $availableModels = app(AiProviderConfigurator::class)->availableModels($provider, (string) $model);

        $workspaceEntities = [];
        if ($workspaceId) {
            foreach ($workspaceSections as $sec) {
                $workspaceEntities[] = [
                    'type' => 'section',
                    'label' => $sec['name'],
                    'url' => "/admin/sections/{$sec['id']}/edit",
                ];
            }

            $exams = Exam::query()
                ->withoutGlobalScope('workspace')
                ->where('workspace_id', $workspaceId)
                ->latest('id')
                ->limit(40)
                ->get(['id', 'title']);
            foreach ($exams as $exam) {
                $workspaceEntities[] = [
                    'type' => 'exam',
                    'label' => $exam->title,
                    'url' => "/admin/exams/{$exam->id}/edit",
                ];
            }

            $assignments = Assignment::query()
                ->withoutGlobalScope('workspace')
                ->where('workspace_id', $workspaceId)
                ->latest('id')
                ->limit(30)
                ->get(['id', 'title']);
            foreach ($assignments as $assignment) {
                $workspaceEntities[] = [
                    'type' => 'assignment',
                    'label' => $assignment->title,
                    'url' => "/admin/assignments/{$assignment->id}/edit",
                ];
            }

            $announcements = Announcement::query()
                ->withoutGlobalScope('workspace')
                ->where('workspace_id', $workspaceId)
                ->latest('id')
                ->limit(20)
                ->get(['id', 'title']);
            foreach ($announcements as $announcement) {
                $workspaceEntities[] = [
                    'type' => 'announcement',
                    'label' => $announcement->title,
                    'url' => "/admin/announcements/{$announcement->id}/edit",
                ];
            }

            $studyDecks = StudyDeck::query()
                ->withoutGlobalScope('workspace')
                ->where('workspace_id', $workspaceId)
                ->latest('id')
                ->limit(30)
                ->get(['id', 'title']);
            foreach ($studyDecks as $deck) {
                $workspaceEntities[] = [
                    'type' => 'study_deck',
                    'label' => $deck->title,
                    'url' => "/admin/study-decks/{$deck->id}/edit",
                ];
            }

            foreach (array_slice($workspaceStudents, 0, 120) as $stu) {
                $workspaceEntities[] = [
                    'type' => 'student',
                    'label' => $stu['name'],
                    'url' => "/admin/users/{$stu['id']}",
                ];
            }
        }

        return [
            'provider' => $provider,
            'providerLabel' => $providerLabel,
            'modelName' => $model,
            'availableModels' => $availableModels,
            'isSuperAdmin' => (bool) $user?->isSuperAdmin(),
            'userPreferences' => [
                'responseStyle' => $user?->ai_response_style ?: 'balanced',
                'customInstructions' => (string) ($user?->ai_custom_instructions ?? ''),
            ],
            'workspaceEntities' => $workspaceEntities,
            'assistantName' => 'Echo AI',
            'schoolName' => Setting::get('school_name', 'LSI Engine'),
            'assistantLogoUrl' => PublicFileUrl::resolve(Setting::get('school_logo_path')),
            'workspace' => [
                'id' => $workspace?->id,
                'name' => $workspace?->name ?? 'Default Workspace',
            ],
            'workspaceSections' => $workspaceSections,
            'workspaceStudents' => $workspaceStudents,
            'adminUser' => [
                'id' => $user?->id,
                'name' => $user?->name ?? 'Administrator',
                'first_name' => $user?->first_name ?? ($user?->name ? explode(' ', trim($user->name))[0] : 'Administrator'),
                'email' => $user?->email,
            ],
            'initialSessions' => $initialSessions,
            'initialActiveSession' => $initialActiveSession ? [
                'id' => $initialActiveSession->id,
                'uuid' => $initialActiveSession->uuid,
                'title' => $initialActiveSession->title ?: 'New chat',
                'mode' => $initialActiveSession->mode,
                'bot' => $initialActiveSession->bot ? [
                    'id' => $initialActiveSession->bot->id,
                    'name' => $initialActiveSession->bot->name,
                    'slug' => $initialActiveSession->bot->slug,
                ] : null,
                'participantBotIds' => array_values(array_map('intval', (array) $initialActiveSession->participant_bot_ids)),
            ] : null,
            'initialMessages' => $initialMessages,
            'workspaceStats' => $workspaceStats,
            'botsDisabled' => ! AiBotsGate::enabled(),
            'aiBotsSettingsUrl' => AiSettings::getUrl(),
            'botPicker' => [
                'coordinator' => $coordinator ? [
                    'id' => $coordinator->id,
                    'name' => $coordinator->name,
                    'slug' => $coordinator->slug,
                ] : null,
                'specialists' => $specialists->map(fn (AiBot $bot): array => [
                    'id' => $bot->id,
                    'name' => $bot->name,
                    'slug' => $bot->slug,
                ])->all(),
            ],
        ];
    }
}
