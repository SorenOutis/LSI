<?php

namespace App\Filament\Resources\StudyDecks\Pages;

use App\Filament\Resources\StudyDecks\StudyDeckResource;
use App\Models\StudyDeck;
use App\Study\StudyCsvImporter;
use App\Study\StudyCsvImportException;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\FileUpload;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Support\Facades\Storage;

class EditStudyDeck extends EditRecord
{
    protected static string $resource = StudyDeckResource::class;

    public function getSubheading(): ?string
    {
        /** @var StudyDeck|null $deck */
        $deck = $this->getRecord();

        if ($deck?->generation_status === 'failed' && filled($deck->generation_error)) {
            return 'AI generation failed: '.$deck->generation_error;
        }

        if (in_array($deck?->generation_status, ['queued', 'running'], true)) {
            return 'AI is currently generating draft cards for this deck.';
        }

        return null;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('insights')
                ->label('Insights')
                ->icon('heroicon-o-chart-bar')
                ->color('gray')
                ->url(fn (StudyDeck $record): string => StudyDeckResource::getUrl('insights', ['record' => $record])),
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
            DeleteAction::make(),
        ];
    }
}
