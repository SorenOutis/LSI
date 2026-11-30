<?php

namespace App\Filament\Resources\StudyDecks\Pages;

use App\Filament\Resources\StudyDecks\StudyDeckResource;
use App\Models\Exam;
use App\Models\ExamPart;
use App\Models\StudyDeck;
use App\Study\ExamDeckBuilder;
use App\Study\StudyCsvImporter;
use App\Study\StudyCsvImportException;
use DomainException;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Support\Facades\Storage;

class EditStudyDeck extends EditRecord
{
    protected static string $resource = StudyDeckResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('preview')
                ->label('Preview as student')
                ->icon('heroicon-o-eye')
                ->color('gray')
                ->url(fn (StudyDeck $record): string => StudyDeckResource::getUrl('preview', ['record' => $record]))
                ->openUrlInNewTab(),
            Action::make('importCsv')
                ->label('Import CSV')
                ->icon('heroicon-o-arrow-up-tray')
                ->color('gray')
                ->modalHeading('Import cards from CSV')
                ->modalDescription('Header row: front,back,type,options,answer,tags. Separate options with | and mark the correct one with * — e.g. *Manila|Cebu|Davao. The whole file is validated before anything is written.')
                ->modalSubmitActionLabel('Import cards')
                ->form([
                    FileUpload::make('file')
                        ->label('CSV file')
                        ->disk('local')
                        ->directory('study-imports')
                        ->acceptedFileTypes(['text/csv', 'text/plain', 'application/vnd.ms-excel'])
                        ->maxSize(5 * 1024)
                        ->required()
                        ->helperText('UTF-8 CSV, up to 1,000 rows and 5 MB.'),
                ])
                ->action(function (StudyDeck $record, array $data): void {
                    $file = $data['file'] ?? null;
                    $file = is_array($file) ? (string) (array_values($file)[0] ?? '') : (string) $file;

                    if ($file === '') {
                        Notification::make()->title('Choose a CSV file first.')->danger()->send();

                        return;
                    }

                    $path = Storage::disk('local')->path($file);

                    try {
                        $result = app(StudyCsvImporter::class)->import($record, $path);

                        Notification::make()
                            ->title("Imported {$result['created']} ".($result['created'] === 1 ? 'card' : 'cards'))
                            ->success()
                            ->send();
                    } catch (StudyCsvImportException $exception) {
                        Notification::make()
                            ->title('Import failed — nothing was written')
                            ->body(implode(' ', array_slice($exception->errors, 0, 6)))
                            ->danger()
                            ->persistent()
                            ->send();
                    } finally {
                        Storage::disk('local')->delete($file);
                    }
                }),
            Action::make('buildFromExam')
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
                        ->afterStateUpdated(fn (Set $set) => $set('exam_part_id', null)),
                    Select::make('exam_part_id')
                        ->label('Part (optional)')
                        ->options(fn (Get $get): array => ExamPart::query()
                            ->where('exam_id', $get('exam_id'))
                            ->orderBy('sort_order')
                            ->pluck('title', 'id')
                            ->all())
                        ->placeholder('All parts'),
                    TextInput::make('title')
                        ->label('Deck title (optional)')
                        ->maxLength(160)
                        ->placeholder('Defaults to "<exam title> — Study Deck"'),
                ])
                ->action(function (StudyDeck $record, array $data): mixed {
                    $exam = Exam::query()->find($data['exam_id']);

                    if ($exam === null) {
                        Notification::make()->title('That exam no longer exists.')->danger()->send();

                        return null;
                    }

                    try {
                        $result = app(ExamDeckBuilder::class)->build(
                            $exam,
                            isset($data['exam_part_id']) ? (int) $data['exam_part_id'] : null,
                            auth()->user(),
                            trim((string) ($data['title'] ?? '')) ?: null,
                        );
                    } catch (DomainException $exception) {
                        Notification::make()
                            ->title('Deck was not built')
                            ->body($exception->getMessage())
                            ->danger()
                            ->persistent()
                            ->send();

                        return null;
                    }

                    Notification::make()
                        ->title("Built {$result['created']} ".($result['created'] === 1 ? 'card' : 'cards'))
                        ->body($result['skipped'] > 0 ? "{$result['skipped']} questions were skipped because they are not auto-gradable." : null)
                        ->success()
                        ->send();

                    $this->redirect(StudyDeckResource::getUrl('edit', ['record' => $result['deck']]));

                    return null;
                }),
            DeleteAction::make(),
        ];
    }
}
