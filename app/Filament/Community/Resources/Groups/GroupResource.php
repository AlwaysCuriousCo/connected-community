<?php

namespace App\Filament\Community\Resources\Groups;

use App\Enums\Feature;
use App\Filament\Community\Concerns\ForCommunityManagers;
use App\Filament\Community\Resources\Groups\Pages\CreateGroup;
use App\Filament\Community\Resources\Groups\Pages\EditGroup;
use App\Filament\Community\Resources\Groups\Pages\ListGroups;
use App\Models\Group;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\SpatieMediaLibraryFileUpload;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Community managers start groups and choose who leads them. Leaders do the
 * rest on the group's own page.
 */
class GroupResource extends Resource
{
    use ForCommunityManagers {
        canAccess as private isForThem;
    }

    protected static ?string $model = Group::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static string|UnitEnum|null $navigationGroup = 'Programs';

    protected static ?string $recordTitleAttribute = 'name';

    public static function canAccess(): bool
    {
        return Feature::Groups->enabled() && self::isForThem();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            TextInput::make('name')
                ->placeholder('River City Community Build')
                ->required()
                ->maxLength(120),
            Textarea::make('description')
                ->label('What is it for?')
                ->helperText('All members see this in the list of groups, also for a private one.')
                ->rows(4)
                ->maxLength(1000),
            Toggle::make('is_private')
                ->label('Private')
                ->helperText('On: people ask to join, and only those in it and community managers read what is there. Off: every member can read along and join. Switching this off shows everything written and shared so far to all members.'),
            Select::make('leaders')
                ->label('Who leads it?')
                ->helperText('They let people in and look after the conversation. Without a leader, community managers do.')
                ->multiple()
                ->searchable()
                ->options(fn (): array => User::query()->reachable()->orderBy('name')->pluck('name', 'id')->all())
                ->dehydrated(false)
                ->afterStateHydrated(fn (Select $component, ?Group $record) => $component->state($record?->people()->wherePivot('is_leader', true)->pluck('users.id')->all() ?? []))
                ->saveRelationshipsUsing(fn (Group $record, ?array $state) => $record->setLeaders($state ?? [])),
            SpatieMediaLibraryFileUpload::make('cover')
                ->collection('cover')
                ->helperText('Choose one that anyone may see. The picture itself is not hidden, also not for a private group.')
                ->image(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')->searchable(),
                TextColumn::make('members_count')->label('People')->counts('members'),
                TextColumn::make('requests_count')->label('Asked to join')->counts('requests'),
                IconColumn::make('is_private')->label('Private')->boolean(),
            ])
            ->recordActions([
                self::openAction(),
                EditAction::make(),
            ])
            ->emptyStateHeading('No groups yet')
            ->emptyStateDescription('Start with one project team. Too many groups make every one of them look empty.');
    }

    public static function openAction(): Action
    {
        return Action::make('open')
            ->label('View page')
            ->icon(Heroicon::OutlinedArrowTopRightOnSquare)
            ->url(fn (Group $record): string => route('groups.show', $record))
            ->openUrlInNewTab();
    }

    public static function getPages(): array
    {
        return [
            'index' => ListGroups::route('/'),
            'create' => CreateGroup::route('/create'),
            'edit' => EditGroup::route('/{record}/edit'),
        ];
    }
}
