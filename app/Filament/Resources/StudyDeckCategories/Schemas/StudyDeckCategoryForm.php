<?php

namespace App\Filament\Resources\StudyDeckCategories\Schemas;

use App\Support\WorkspaceContext;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;
use Illuminate\Support\Str;

class StudyDeckCategoryForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                TextInput::make('name')
                    ->required()
                    ->maxLength(120)
                    ->live(onBlur: true)
                    ->afterStateUpdated(function ($state, $set) {
                        if (filled($state)) {
                            $set('slug', Str::slug($state));
                        }
                    }),
                TextInput::make('slug')
                    ->required()
                    ->maxLength(140)
                    ->unique(ignoreRecord: true, modifyRuleUsing: function ($rule, $get) {
                        $workspaceId = app(WorkspaceContext::class)->id();

                        return $rule->where('workspace_id', $workspaceId);
                    })
                    ->helperText('Unique per workspace. Auto-generated from name.'),
                Textarea::make('description')
                    ->maxLength(1000)
                    ->rows(3)
                    ->columnSpanFull(),
                TextInput::make('sort_order')
                    ->label('Sort order')
                    ->numeric()
                    ->integer()
                    ->minValue(0)
                    ->default(0)
                    ->helperText('Lower numbers appear first in the student category filter.'),
            ]);
    }
}
