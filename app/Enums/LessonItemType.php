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

    /** Quiz items are completed by passing the lesson quiz, never by hand. */
    public function isMarkCompleteable(): bool
    {
        return $this !== self::Quiz;
    }
}
