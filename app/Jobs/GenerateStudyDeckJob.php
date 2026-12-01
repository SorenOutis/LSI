<?php

namespace App\Jobs;

use App\Enums\StudyDeckStatus;
use App\Filament\Resources\StudyDecks\StudyDeckResource;
use App\Models\StudyCard;
use App\Models\StudyDeck;
use App\Services\AdminNotificationService;
use App\Services\AiQuestionGeneratorService;
use App\Study\StudyDeckAnalytics;
use App\Support\WorkspaceContext;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Generates draft flashcards into an existing StudyDeck from extracted source
 * text. AI output is NEVER auto-published — decks always remain Draft for
 * teacher review.
 */
class GenerateStudyDeckJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $timeout = 300;

    public int $tries = 1;

    public function __construct(
        public int $deckId,
        public string $sourceText,
        public int $count = 12,
        public ?string $provider = null,
        public ?string $topic = null,
    ) {
        $this->onQueue('ai');
    }

    public function handle(AiQuestionGeneratorService $generator): void
    {
        $deck = StudyDeck::withoutGlobalScopes()->find($this->deckId);

        if ($deck === null) {
            return;
        }

        app(WorkspaceContext::class)->run($deck->workspace_id, function () use ($deck, $generator): void {
            $deck->forceFill([
                'generation_status' => 'running',
                'generation_error' => null,
            ])->save();

            try {
                $cards = $generator
                    ->forProvider($this->provider)
                    ->generateStudyCards($this->sourceText, $this->count, $this->topic ?? $deck->title);

                if ($cards === []) {
                    throw new RuntimeException('AI returned no usable flashcards from the provided source.');
                }

                DB::transaction(function () use ($deck, $cards): void {
                    $position = (int) (StudyCard::query()->where('study_deck_id', $deck->id)->max('position') ?? -1) + 1;

                    foreach ($cards as $card) {
                        StudyCard::create($card + [
                            'study_deck_id' => $deck->id,
                            'position' => $position++,
                        ]);
                    }

                    $deck->forceFill([
                        'status' => StudyDeckStatus::Draft,
                        'generation_status' => 'ready',
                        'generation_error' => null,
                    ])->save();
                });

                StudyDeckAnalytics::forget((int) $deck->id);

                AdminNotificationService::notifyAdmins(
                    title: 'AI Study Deck Ready',
                    body: count($cards).' draft '.(count($cards) === 1 ? 'card' : 'cards')." generated for \"{$deck->title}\". Review before publishing.",
                    workspace: $deck->workspace_id,
                    icon: 'heroicon-o-sparkles',
                    color: 'success',
                    url: StudyDeckResource::getUrl('edit', ['record' => $deck]),
                );
            } catch (Throwable $exception) {
                $deck->forceFill([
                    'status' => StudyDeckStatus::Draft,
                    'generation_status' => 'failed',
                    'generation_error' => Str::limit($exception->getMessage(), 500),
                ])->save();

                AdminNotificationService::notifyAdmins(
                    title: 'AI Study Deck Failed',
                    body: "Could not generate cards for \"{$deck->title}\": ".Str::limit($exception->getMessage(), 180),
                    workspace: $deck->workspace_id,
                    icon: 'heroicon-o-exclamation-triangle',
                    color: 'danger',
                    url: StudyDeckResource::getUrl('edit', ['record' => $deck]),
                );

                throw $exception;
            }
        });
    }
}
