<?php

namespace App\Filament\Admin\Resources\PostTypes;

use App\Enums\Feature;
use App\Filament\Admin\Concerns\ForAdmins;
use App\Filament\Admin\Resources\PostTypes\Pages\ManagePostTypes;
use App\Models\PostType;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * The kinds of post members can pick from.
 */
class PostTypeResource extends Resource
{
    use ForAdmins {
        canAccess as private isForAdmins;
    }

    protected static ?string $model = PostType::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChatBubbleLeftRight;

    protected static ?string $recordTitleAttribute = 'name';

    public static function canAccess(): bool
    {
        return Feature::Posts->enabled() && static::isForAdmins();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            TextInput::make('name')->required()->maxLength(60)->placeholder('I made this'),
            TextInput::make('prompt')->maxLength(200)->helperText('A question above the text box that helps people start.'),
            Toggle::make('is_exchange')
                ->label('It is for the exchange board')
                // Its posts would be on the wrong page.
                ->visible(fn (?PostType $record): bool => $record === null)
                ->live()
                ->helperText('Things members offer or look for. Needs the exchange board under Features.'),
            TextInput::make('done_label')->label('What to call it when it is gone')->placeholder('Taken')->maxLength(30)
                ->visible(fn (Get $get, ?PostType $record): bool => $record->is_exchange ?? (bool) $get('is_exchange')),
            Toggle::make('is_question')->hidden(fn (Get $get, ?PostType $record): bool => $record ? $record->is_greeting || $record->is_exchange : (bool) $get('is_exchange'))->label('It asks for help')->helperText('It can be marked as solved, and community managers hear about it.'),
            Toggle::make('is_active')->label('Members can pick it')->default(true)->helperText(fn (?PostType $record): string => $record?->is_greeting ? 'New members introduce themselves with it in their first steps. Turn it off to leave that out.' : 'Turn it off to retire it. Posts that have it stay.'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->reorderable('sort_order')
            ->defaultSort(fn ($query) => $query->orderedByPreference())
            ->columns([
                TextColumn::make('name')->description(fn (PostType $record): ?string => $record->prompt)->wrap(),
                IconColumn::make('is_exchange')->label('Exchange board')->boolean(),
                IconColumn::make('is_question')->label('Asks for help')->boolean(),
                IconColumn::make('is_active')->label('Can be picked')->boolean(),
                TextColumn::make('posts_count')->label('Posts')->counts('posts'),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()->visible(fn (PostType $record): bool => ! $record->posts()->exists()),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManagePostTypes::route('/')];
    }
}
