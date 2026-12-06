<?php

namespace App\Study;

use App\Enums\StudyDeckStatus;
use App\Models\StudyCard;
use App\Models\StudyDeck;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Copies an authored deck into a fresh draft without carrying student history.
 *
 * Cards are cloned, not shared, so edits to the copy never change the original.
 * Review states, review logs and sessions stay with the original deck.
 */
final class StudyDeckDuplicator
{
    /**
     * @return array{deck: StudyDeck, created: int}
     */
    public function duplicate(StudyDeck $source, ?User $actor = null): array
    {
        return DB::transaction(function () use ($source, $actor): array {
            $copy = StudyDeck::create([
                'workspace_id' => $source->workspace_id,
                'admin_id' => $actor?->id ?? $source->admin_id,
                'title' => $this->copyTitle($source->title),
                'description' => $source->description,
                'subject' => $source->subject,
                'study_deck_category_id' => $source->study_deck_category_id,
                'estimated_minutes' => $source->estimated_minutes,
                'status' => StudyDeckStatus::Draft,
                'source_type' => 'duplicate',
                'source_exam_id' => null,
                'new_cards_per_day' => $source->new_cards_per_day,
                'reviews_per_day' => $source->reviews_per_day,
                'practice_xp' => $source->practice_xp,
                'practice_mode' => $source->practice_mode,
                'published_at' => null,
            ]);

            $copy->sections()->sync($source->sections()->pluck('sections.id')->all());

            $created = 0;

            $source->cards()
                ->orderBy('position')
                ->orderBy('id')
                ->each(function (StudyCard $card) use ($copy, &$created): void {
                    StudyCard::create([
                        'study_deck_id' => $copy->id,
                        'type' => $card->type,
                        'front' => $card->front,
                        'back' => $card->back,
                        'options' => $card->options,
                        'answer_text' => $card->answer_text,
                        'explanation' => $card->explanation,
                        'tags' => $card->tags,
                        'position' => $card->position,
                    ]);

                    $created++;
                });

            return ['deck' => $copy, 'created' => $created];
        });
    }

    private function copyTitle(string $title): string
    {
        $suffix = ' (copy)';

        return Str::limit($title, max(1, 160 - mb_strlen($suffix)), '').$suffix;
    }
}
