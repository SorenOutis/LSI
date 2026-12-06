<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** The typed building blocks of a lesson, in Coursera style. */
enum LessonItemType: string implements HasLabel
{
    case Video = 'video';
    case Reading = 'reading';
    case StudyDeck = 'study_deck';
    case Practice = 'practice';
    case Quiz = 'quiz';
    case Assignment = 'assignment';
    case Exam = 'exam';
    case Resource = 'resource';

    public function label(): string
    {
        return match ($this) {
            self::Video => 'Video',
            self::Reading => 'Reading',
            self::StudyDeck => 'Flashcards',
            self::Practice => 'Practice',
            self::Quiz => 'Quiz',
            self::Assignment => 'Assignment',
            self::Exam => 'Exam',
            self::Resource => 'Resource',
        };
    }

    public function getLabel(): string
    {
        return $this->label();
    }

    /**
     * Why the item cannot be ticked off by hand, or null when it can. Quiz
     * and practice items are completed by the activity itself, so a student
     * cannot skip the work and still show progress.
     */
    public function manualCompletionRequirement(): ?string
    {
        return match ($this) {
            self::Quiz => 'Pass the quiz to complete this part.',
            self::Practice => 'Finish a practice drill to complete this part.',
            default => null,
        };
    }

    public function isMarkCompleteable(): bool
    {
        return $this->manualCompletionRequirement() === null;
    }
}
