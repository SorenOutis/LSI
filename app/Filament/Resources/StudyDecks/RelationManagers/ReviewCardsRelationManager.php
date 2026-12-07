<?php

namespace App\Filament\Resources\StudyDecks\RelationManagers;

use App\Enums\StudyCardType;
use App\Models\StudyCard;
use App\Services\SvgDiagramService;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

/**
 * The single authoring surface for deck cards. Practice cards are not a second
 * copy: the practice tab reads the same rows, filtered to auto-graded types, so
 * a card created here shows up there immediately.
 */
class ReviewCardsRelationManager extends RelationManager
{
    protected static string $relationship = 'cards';

    protected static ?string $title = 'Review cards';

    protected static ?string $recordTitleAttribute = 'front';

    public static function getBadge(Model $ownerRecord, string $pageClass): ?string
    {
        $count = $ownerRecord->cards()->count();

        return $count === 0 ? null : (string) $count;
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                Select::make('type')
                    ->options(StudyCardType::class)
                    ->required()
                    ->default(StudyCardType::Basic->value)
                    ->helperText('Basic and cloze cards are review-only. Multiple choice, true / false and identification cards also create a practice card automatically.'),
                TextInput::make('position')
                    ->numeric()
                    ->default(0)
                    ->helperText('Manual ordering inside the deck.'),
                Textarea::make('front')
                    ->label('Front / prompt')
                    ->rows(2)
                    ->required()
                    ->helperText('Cloze cards use {{c1::answer}} or {{c1::answer::hint}}. The blank is hidden until reveal.')
                    ->columnSpanFull(),
                FileUpload::make('image_path')
                    ->label('Card image or SVG diagram (optional)')
                    ->disk('public')
                    ->directory('study-card-diagrams')
                    ->visibility('public')
                    ->acceptedFileTypes([
                        'image/svg+xml',
                        'image/png',
                        'image/jpeg',
                        'image/webp',
                        'image/gif',
                    ])
                    ->maxSize(2048)
                    ->helperText('Shown on the front of the card during review and practice.')
                    ->columnSpan(1),
                TextInput::make('image_alt')
                    ->label('Diagram alt text')
                    ->maxLength(300)
                    ->placeholder('Describe what the diagram shows')
                    ->columnSpan(1),
                Textarea::make('diagram_svg')
                    ->label('Or paste raw SVG markup')
                    ->rows(4)
                    ->placeholder('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 600 260">...</svg>')
                    ->helperText('Optional. Sanitized automatically and saved to public storage on save.')
                    ->columnSpanFull(),
                Textarea::make('back')
                    ->label('Back / answer')
                    ->rows(2)
                    ->columnSpanFull(),
                Textarea::make('explanation')
                    ->rows(2)
                    ->helperText('Shown after the card is answered.')
                    ->columnSpanFull(),
                Repeater::make('options')
                    ->label('Answer options')
                    ->helperText('Used by multiple-choice and true / false cards. True / false cards without options fall back to a True / False pair.')
                    ->defaultItems(0)
                    ->columns(2)
                    ->schema([
                        TextInput::make('text'),
                        Toggle::make('is_correct')
                            ->label('Correct'),
                    ])
                    ->columnSpanFull(),
                TextInput::make('answer_text')
                    ->label('Accepted answer')
                    ->maxLength(255)
                    ->helperText('Used for identification and true / false cards.'),
                TagsInput::make('tags')
                    ->helperText('Optional topics for filtering and analytics.'),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->description('Cards created here drive spaced review. Multiple-choice, true / false and identification cards also appear under Practice cards automatically.')
            ->defaultSort('position')
            ->reorderable('position')
            ->columns([
                TextColumn::make('front')
                    ->label('Prompt')
                    ->formatStateUsing(fn (StudyCard $record): string => $record->promptText())
                    ->limit(70)
                    ->searchable(),
                TextColumn::make('type')
                    ->badge(),
                TextColumn::make('practice_status')
                    ->label('Practice')
                    ->badge()
                    ->state(fn (StudyCard $record): string => $record->type->isAutoGraded() ? 'In practice' : 'Review only')
                    ->color(fn (string $state): string => $state === 'In practice' ? 'success' : 'gray'),
                TextColumn::make('updated_at')
                    ->since()
                    ->sortable(),
            ])
            ->headerActions([
                CreateAction::make()
                    ->mutateDataUsing(fn (array $data): array => self::processCardMedia($data)),
            ])
            ->recordActions([
                EditAction::make()
                    ->iconButton()
                    ->mutateDataUsing(fn (array $data): array => self::processCardMedia($data)),
                DeleteAction::make()->iconButton(),
            ]);
    }

    /**
     * Sanitize pasted or uploaded SVG diagrams before saving a StudyCard.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private static function processCardMedia(array $data): array
    {
        $service = app(SvgDiagramService::class);
        $rawSvg = trim((string) ($data['diagram_svg'] ?? ''));
        unset($data['diagram_svg']);

        if ($rawSvg !== '') {
            $stored = $service->store($rawSvg, (string) ($data['front'] ?? 'card'), 'study-card-diagrams');
            if ($stored !== null) {
                $data['image_path'] = $stored['path'];
            }
        } elseif (is_string($data['image_path'] ?? null) && str_ends_with(strtolower($data['image_path']), '.svg')) {
            $path = $data['image_path'];
            if (Storage::disk('public')->exists($path)) {
                $clean = $service->sanitize((string) Storage::disk('public')->get($path));
                if ($clean === null) {
                    Storage::disk('public')->delete($path);
                    $data['image_path'] = null;
                } else {
                    Storage::disk('public')->put($path, $clean, 'public');
                }
            }
        }

        return $data;
    }
}
