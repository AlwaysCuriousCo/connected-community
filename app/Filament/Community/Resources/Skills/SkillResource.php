<?php

namespace App\Filament\Community\Resources\Skills;

use App\Filament\Community\Resources\Skills\Pages\ManageSkills;
use App\Filament\Forms\SkillsSelect;
use App\Models\Skill;
use BackedEnum;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Keeps the shared skills list tidy: rename, merge duplicates, delete.
 */
class SkillResource extends Resource
{
    protected static ?string $model = Skill::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTag;

    protected static string|UnitEnum|null $navigationGroup = 'Members';

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                SkillsSelect::nameInput()
                    // Skills converted from the old free-text field can be longer than new ones.
                    ->maxLength(255)
                    ->rule(fn (?Skill $record): Closure => function (string $attribute, mixed $value, Closure $fail) use ($record): void {
                        $existing = Skill::where('normalized_name', Skill::normalize((string) $value))
                            ->whereKeyNot($record?->getKey())
                            ->first();

                        if ($existing) {
                            $fail("This matches \"{$existing->name}\", which is already on the list.");
                        }
                    }),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('users_count')
                    ->label('Members')
                    ->counts('users')
                    ->sortable(),
                TextColumn::make('created_at')
                    ->label('Added')
                    ->date()
                    ->sortable(),
            ])
            ->recordActions([
                EditAction::make()
                    ->label('Rename'),
                Action::make('merge')
                    ->icon(Heroicon::OutlinedArrowsPointingIn)
                    ->modalHeading(fn (Skill $record): string => "Merge \"{$record->name}\" into another skill")
                    ->modalDescription('Members with this skill get the one you pick instead, and this one is removed from the list.')
                    ->modalSubmitActionLabel('Merge')
                    ->schema([
                        Select::make('target')
                            ->label('Keep')
                            ->options(fn (Skill $record): array => Skill::whereKeyNot($record->getKey())->orderBy('name')->pluck('name', 'id')->all())
                            ->searchable()
                            ->required(),
                    ])
                    ->action(fn (Skill $record, array $data) => $record->mergeInto(Skill::findOrFail($data['target'])))
                    ->successNotificationTitle('Skills merged'),
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageSkills::route('/'),
        ];
    }
}
