<?php

namespace App\Filament\Resources\StudyDecks\Actions;

use App\Models\Exam;
use App\Models\ExamPart;
use App\Models\ExamSet;
use App\Study\ExamDeckBuilder;
use DomainException;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;

class BuildDeckFromExamAction extends Action
{
    protected function setUp(): void
    {
        parent::setUp();

        $this
            ->label('Build from exam')
            ->icon('heroicon-o-academic-cap')
            ->color('gray')
            ->modalHeading('Build a deck from a closed exam')
            ->modalDescription('Only closed exams are listed: a live exam must never have its answer key copied into a deck.')
            ->modalSubmitActionLabel('Build deck')
            ->form([
                Select::make('exam_id')
                    ->label('Exam')
                    ->options(fn (): array => Exam::query()
                        ->where(function ($query): void {
                            $query->where('status', '!=', 'published')
                                ->orWhere(fn ($closed) => $closed
                                    ->whereNotNull('ends_at')
                                    ->where('ends_at', '<=', now()));
                        })
                        ->orderBy('title')
                        ->limit(100)
                        ->pluck('title', 'id')
                        ->all())
                    ->searchable()
                    ->required()
                    ->live()
                    ->afterStateUpdated(function (Set $set): void {
                        $set('exam_set_id', null);
                        $set('exam_part_id', null);
                    }),
                Select::make('exam_set_id')
                    ->label('Set (optional)')
                    ->options(fn (Get $get): array => ExamSet::query()
                        ->where('exam_id', $get('exam_id'))
                        ->orderBy('sort_order')
                        ->orderBy('id')
                        ->pluck('title', 'id')
                        ->all())
                    ->visible(fn (Get $get): bool => filled($get('exam_id'))
                        && ExamSet::query()->where('exam_id', $get('exam_id'))->count() > 1)
                    ->placeholder('All sets')
                    ->helperText('Choose one set when sets contain parallel versions of the same questions.')
                    ->live()
                    ->afterStateUpdated(fn (Set $set) => $set('exam_part_id', null)),
                Select::make('exam_part_id')
                    ->label('Part (optional)')
                    ->options(function (Get $get): array {
                        $examId = $get('exam_id');

                        if (blank($examId)) {
                            return [];
                        }

                        $setId = $get('exam_set_id');
                        $multiSet = blank($setId)
                            && ExamSet::query()->where('exam_id', $examId)->count() > 1;

                        return ExamPart::query()
                            ->with('examSet:id,title')
                            ->where('exam_id', $examId)
                            ->when(filled($setId), fn ($query) => $query->where('exam_set_id', $setId))
                            ->orderBy('exam_set_id')
                            ->orderBy('sort_order')
                            ->get()
                            ->mapWithKeys(fn (ExamPart $part): array => [
                                $part->id => $multiSet && $part->examSet
                                    ? "{$part->examSet->title} — {$part->title}"
                                    : $part->title,
                            ])
                            ->all();
                    })
                    ->placeholder('All parts'),
                TextInput::make('title')
                    ->label('Deck title (optional)')
                    ->maxLength(160)
                    ->placeholder('Defaults to "<exam title> — Study Deck"'),
            ])
            ->action(function (array $data): void {
                $exam = Exam::query()->find($data['exam_id']);

                if ($exam === null) {
                    Notification::make()->title('That exam no longer exists.')->danger()->send();

                    return;
                }

                try {
                    $result = app(ExamDeckBuilder::class)->build(
                        $exam,
                        isset($data['exam_part_id']) && $data['exam_part_id'] !== '' ? (int) $data['exam_part_id'] : null,
                        auth()->user(),
                        trim((string) ($data['title'] ?? '')) ?: null,
                        isset($data['exam_set_id']) && $data['exam_set_id'] !== '' ? (int) $data['exam_set_id'] : null,
                    );
                } catch (DomainException $exception) {
                    Notification::make()
                        ->title('Deck was not built')
                        ->body($exception->getMessage())
                        ->danger()
                        ->persistent()
                        ->send();

                    return;
                }

                Notification::make()
                    ->title("Built {$result['created']} ".($result['created'] === 1 ? 'card' : 'cards'))
                    ->body($result['skipped'] > 0 ? "{$result['skipped']} questions were skipped because they are not auto-gradable." : null)
                    ->success()
                    ->send();
            });
    }
}
