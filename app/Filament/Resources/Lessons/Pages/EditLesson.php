<?php

namespace App\Filament\Resources\Lessons\Pages;

use App\Enums\LessonItemType;
use App\Filament\Resources\Lessons\LessonResource;
use App\Models\Lesson;
use App\Models\LessonItem;
use App\Services\SvgDiagramService;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Support\Facades\Storage;

class EditLesson extends EditRecord
{
    protected static string $resource = LessonResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('insertDiagram')
                ->label('Insert SVG / Diagram')
                ->icon('heroicon-o-photo')
                ->color('gray')
                ->modalHeading('Insert a visual diagram')
                ->modalDescription('Upload an SVG/PNG/JPG/WebP image or paste self-contained SVG markup. SVGs are sanitized automatically and embedded as a <figure> block.')
                ->schema([
                    FileUpload::make('diagram_file')
                        ->label('Upload image or SVG file')
                        ->disk('public')
                        ->directory('lesson-diagrams')
                        ->visibility('public')
                        ->acceptedFileTypes([
                            'image/svg+xml',
                            'image/png',
                            'image/jpeg',
                            'image/webp',
                            'image/gif',
                        ])
                        ->maxSize(2048)
                        ->helperText('Optional if you paste SVG markup below.'),
                    Textarea::make('svg_markup')
                        ->label('Or paste raw SVG markup')
                        ->rows(6)
                        ->placeholder('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 800 380">...</svg>')
                        ->helperText('Scripts, event handlers, foreignObject, and external links are stripped automatically.'),
                    TextInput::make('alt')
                        ->label('Alt text')
                        ->required()
                        ->maxLength(300)
                        ->placeholder('Describe what the diagram shows'),
                    TextInput::make('caption')
                        ->label('Caption (optional)')
                        ->maxLength(300)
                        ->placeholder('Shown below the diagram'),
                    TextInput::make('after_heading')
                        ->label('Place after heading (optional)')
                        ->maxLength(160)
                        ->placeholder('e.g. Why growth rate beats raw timing'),
                ])
                ->action(function (array $data): void {
                    /** @var Lesson $lesson */
                    $lesson = $this->getRecord();
                    $service = app(SvgDiagramService::class);
                    $src = null;

                    $svgMarkup = trim((string) ($data['svg_markup'] ?? ''));
                    $uploadedPath = is_string($data['diagram_file'] ?? null) ? trim($data['diagram_file']) : '';

                    if ($svgMarkup !== '') {
                        $stored = $service->store($svgMarkup, $lesson->title);
                        if ($stored === null) {
                            Notification::make()
                                ->title('Invalid SVG markup')
                                ->body('Could not parse a safe <svg> document (max 64 KB, no DOCTYPE/scripts).')
                                ->danger()
                                ->send();

                            return;
                        }
                        $src = $stored['url'];
                    } elseif ($uploadedPath !== '') {
                        if (str_ends_with(strtolower($uploadedPath), '.svg') && Storage::disk('public')->exists($uploadedPath)) {
                            $raw = (string) Storage::disk('public')->get($uploadedPath);
                            $clean = $service->sanitize($raw);
                            if ($clean === null) {
                                Storage::disk('public')->delete($uploadedPath);
                                Notification::make()
                                    ->title('Unsafe or invalid SVG file')
                                    ->body('The uploaded SVG could not be sanitized and was removed.')
                                    ->danger()
                                    ->send();

                                return;
                            }
                            Storage::disk('public')->put($uploadedPath, $clean, 'public');
                        }
                        $src = '/storage/'.ltrim($uploadedPath, '/');
                    } else {
                        Notification::make()
                            ->title('Provide a diagram')
                            ->body('Upload an image/SVG file or paste SVG markup first.')
                            ->warning()
                            ->send();

                        return;
                    }

                    $figureHtml = $service->buildFigureHtml(
                        $src,
                        (string) ($data['alt'] ?? 'Lesson diagram'),
                        isset($data['caption']) ? (string) $data['caption'] : null,
                    );

                    $afterHeading = isset($data['after_heading']) ? (string) $data['after_heading'] : null;

                    $readingItem = LessonItem::query()
                        ->where('lesson_id', $lesson->id)
                        ->where('type', LessonItemType::Reading)
                        ->orderBy('sort_order')
                        ->first();

                    $baseHtml = $readingItem?->body ?: (string) ($lesson->content ?? '');
                    $updatedHtml = $service->injectIntoHtml($baseHtml, [
                        ['figure_html' => $figureHtml, 'after_heading' => $afterHeading],
                    ]);

                    $lesson->forceFill(['content' => $updatedHtml])->save();
                    LessonItem::syncReadingItem($lesson);

                    $this->fillForm();

                    Notification::make()
                        ->title('Diagram inserted')
                        ->body('The diagram was embedded into this lesson.')
                        ->success()
                        ->send();
                }),
            DeleteAction::make(),
        ];
    }
}
