<?php

namespace App\Study;

use App\Enums\StudyCardType;
use App\Enums\StudyDeckStatus;
use App\Models\Exam;
use App\Models\StudyCard;
use App\Models\StudyDeck;
use App\Models\User;
use DomainException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Turns the auto-gradable questions of a closed exam into draft flashcards.
 *
 * This is the one place where an answer key is copied out of an exam, so the
 * live-exam guard lives here rather than only in the Filament action: any
 * future caller inherits it.
 */
final class ExamDeckBuilder
{
    /**
     * @return array{deck: StudyDeck, created: int, skipped: int}
     *
     * @throws DomainException when the exam is still open or has nothing usable
     */
    public function build(Exam $exam, ?int $examPartId, User $admin, ?string $title = null): array
    {
        if ($exam->status === 'published' && ! $exam->hasEnded()) {
            throw new DomainException('This exam is still open. Close it or wait for its window to end before building a deck from it.');
        }

        $parts = $exam->parts()
            ->when($examPartId !== null, fn ($query) => $query->whereKey($examPartId))
            ->get();

        if ($parts->isEmpty()) {
            throw new DomainException('This exam has no parts to build cards from.');
        }

        $cards = [];
        $skipped = 0;
        $position = 0;

        foreach ($parts as $part) {
            foreach (($part->questions ?? []) as $question) {
                if (! is_array($question)) {
                    $skipped++;

                    continue;
                }

                $card = $this->cardFromQuestion($question, (string) $part->type);

                if ($card === null) {
                    $skipped++;

                    continue;
                }

                $cards[] = $card + ['position' => $position++];
            }
        }

        if ($cards === []) {
            throw new DomainException('This exam has no multiple-choice, true / false or identification questions to convert.');
        }

        return DB::transaction(function () use ($exam, $admin, $title, $cards, $skipped): array {
            $deck = StudyDeck::create([
                'workspace_id' => $exam->workspace_id,
                'admin_id' => $admin->id,
                'title' => $title ?: Str::limit($exam->title.' — Study Deck', 160, ''),
                'description' => 'Built from the closed exam "'.$exam->title.'".',
                'status' => StudyDeckStatus::Draft,
                'source_type' => 'exam',
                'source_exam_id' => $exam->id,
            ]);

            if ($exam->section_id !== null) {
                $deck->sections()->sync([$exam->section_id]);
            }

            foreach ($cards as $card) {
                StudyCard::create($card + ['study_deck_id' => $deck->id]);
            }

            return ['deck' => $deck, 'created' => count($cards), 'skipped' => $skipped];
        });
    }

    /**
     * @param  array<string, mixed>  $question
     * @return array<string, mixed>|null
     */
    private function cardFromQuestion(array $question, string $partType): ?array
    {
        $type = StudyCardType::tryFrom((string) ($question['type'] ?? $partType));

        if ($type === null) {
            return null;
        }

        $front = trim((string) ($question['text'] ?? ''));

        if ($front === '') {
            return null;
        }

        return match ($type) {
            StudyCardType::MultipleChoice => $this->choiceCard($front, $question, false),
            StudyCardType::TrueFalse => $this->choiceCard($front, $question, true),
            StudyCardType::Identification => $this->identificationCard($front, $question),
            default => null,
        };
    }

    /**
     * @param  array<string, mixed>  $question
     * @return array<string, mixed>|null
     */
    private function choiceCard(string $front, array $question, bool $trueFalse): ?array
    {
        $raw = Arr::wrap($question['options'] ?? []);
        $options = [];
        $labels = range('A', 'Z');

        foreach ($raw as $option) {
            if (! is_array($option)) {
                continue;
            }

            $text = trim((string) ($option['text'] ?? ''));

            if ($text === '') {
                continue;
            }

            $options[] = [
                'label' => $labels[count($options)] ?? (string) (count($options) + 1),
                'text' => $text,
                'is_correct' => (bool) ($option['is_correct'] ?? false),
            ];
        }

        if ($options === []) {
            if (! $trueFalse) {
                return null;
            }

            $options = [
                ['label' => 'A', 'text' => 'True', 'is_correct' => true],
                ['label' => 'B', 'text' => 'False', 'is_correct' => false],
            ];
        }

        $correct = array_values(array_filter($options, fn (array $option): bool => $option['is_correct']));

        if (count($correct) !== 1) {
            return null;
        }

        $answer = $correct[0];

        return [
            'type' => $trueFalse ? StudyCardType::TrueFalse : StudyCardType::MultipleChoice,
            'front' => $front,
            'back' => (string) $answer['text'],
            'options' => $options,
            'answer_text' => $trueFalse ? $answer['text'] : $answer['label'],
        ];
    }

    /**
     * @param  array<string, mixed>  $question
     * @return array<string, mixed>|null
     */
    private function identificationCard(string $front, array $question): ?array
    {
        $answers = collect(Arr::wrap($question['correct_answer'] ?? $question['answer'] ?? []))
            ->merge(Arr::wrap($question['accepted_answers'] ?? []))
            ->map(function (mixed $answer): string {
                if (is_array($answer)) {
                    $answer = $answer['answer'] ?? $answer['text'] ?? $answer['value'] ?? '';
                }

                return trim((string) $answer);
            })
            ->filter()
            ->unique()
            ->values();

        if ($answers->isEmpty()) {
            return null;
        }

        return [
            'type' => StudyCardType::Identification,
            'front' => $front,
            'back' => $answers->first(),
            'options' => null,
            'answer_text' => $answers->implode('|'),
        ];
    }
}
