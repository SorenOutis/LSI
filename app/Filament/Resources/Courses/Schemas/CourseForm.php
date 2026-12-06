<?php

namespace App\Filament\Resources\Courses\Schemas;

use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;
use Illuminate\Support\HtmlString;

class CourseForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                TextInput::make('name')
                    ->required()
                    ->maxLength(255)
                    ->columnSpanFull(),
                Textarea::make('description')
                    ->maxLength(65535)
                    ->columnSpanFull(),
                TextInput::make('total_lessons')
                    ->numeric()
                    ->default(0)
                    ->helperText('Optional legacy fallback. Students always progress against the live modules/lessons count.'),
                FileUpload::make('cover_photo')
                    ->image()
                    ->directory('course-covers')
                    ->columnSpan(1),
                Placeholder::make('structure')
                    ->label('Course structure')
                    ->content(new HtmlString('Build this course on the <strong>Modules</strong> tab — each module holds its lessons, and each lesson holds its items, content and quiz.'))
                    ->columnSpanFull(),
            ]);
    }
}
