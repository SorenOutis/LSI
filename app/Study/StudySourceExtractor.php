<?php

namespace App\Study;

use App\Models\LearningMaterial;
use App\Models\Lesson;
use App\Services\AiQuestionGeneratorService;
use App\Support\Utf8;
use DomainException;
use Illuminate\Support\Facades\Storage;

/**
 * Extracts clean plain text, default title, and target section IDs from a
 * course lesson or library material so AI deck generation has high-signal input.
 */
final class StudySourceExtractor
{
    /**
     * @return array{title: string, text: string, section_ids: array<int, int>}
     */
    public function fromLesson(Lesson $lesson): array
    {
        $lesson->loadMissing('quiz');

        $parts = [
            trim((string) $lesson->title),
            $this->stripHtml((string) ($lesson->content ?? '')),
        ];

        $quizQuestions = is_array($lesson->quiz?->questions) ? $lesson->quiz->questions : [];

        foreach ($quizQuestions as $question) {
            if (! is_array($question)) {
                continue;
            }

            $qText = trim((string) ($question['text'] ?? $question['question'] ?? ''));
            if ($qText !== '') {
                $parts[] = 'Quiz item: '.$qText;
            }
        }

        $text = trim(Utf8::clean(implode("\n\n", array_filter($parts))));

        if (mb_strlen($text) < 20) {
            throw new DomainException('This lesson does not have enough text content to generate flashcards.');
        }

        return [
            'title' => $lesson->title.' — Study Deck',
            'text' => $text,
            'section_ids' => [],
        ];
    }

    /**
     * @return array{title: string, text: string, section_ids: array<int, int>}
     */
    public function fromMaterial(LearningMaterial $material, AiQuestionGeneratorService $generator): array
    {
        $parts = [
            trim((string) $material->title),
            $this->stripHtml((string) ($material->description ?? '')),
        ];

        if (filled($material->file_path) && Storage::disk('public')->exists($material->file_path)) {
            $extracted = $generator->extractText(Storage::disk('public')->path($material->file_path));

            if ($extracted !== '') {
                $parts[] = $extracted;
            }
        }

        $text = trim(Utf8::clean(implode("\n\n", array_filter($parts))));

        if (mb_strlen($text) < 20) {
            throw new DomainException('Could not extract enough readable text from this library material.');
        }

        $sectionIds = $material->sections()
            ->pluck('sections.id')
            ->map(fn ($id): int => (int) $id)
            ->values()
            ->all();

        return [
            'title' => $material->title.' — Study Deck',
            'text' => $text,
            'section_ids' => $sectionIds,
        ];
    }

    private function stripHtml(string $value): string
    {
        if (trim($value) === '') {
            return '';
        }

        $decoded = html_entity_decode(strip_tags($value), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $collapsed = (string) preg_replace("/[ \t]+/", ' ', str_replace(["\r\n", "\r"], "\n", $decoded));
        $collapsed = (string) preg_replace("/\n{3,}/", "\n\n", $collapsed);

        return trim($collapsed);
    }
}
