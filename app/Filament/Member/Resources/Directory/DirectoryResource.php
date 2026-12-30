<?php

namespace App\Filament\Member\Resources\Directory;

use App\Enums\Feature;
use App\Enums\Role;
use App\Filament\Member\Resources\Directory\Pages\ListDirectory;
use App\Filament\Member\Resources\Directory\Tables\DirectoryTable;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Read-only list of members who opted in, for other members and staff.
 */
class DirectoryResource extends Resource
{
    protected static ?string $model = User::class;

    protected static ?string $slug = 'directory';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static ?string $navigationLabel = 'Member directory';

    protected static ?string $modelLabel = 'member';

    protected static bool $shouldSkipAuthorization = true;

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return Feature::Directory->enabled() && $user instanceof User && ($user->isMember() || $user->hasAnyRole(Role::cases()));
    }

    /**
     * Only load what the directory shows, so an email address can never
     * reach the page by accident.
     */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->select(['users.id', 'users.name', 'users.bio', 'users.location', 'users.accepts_messages'])
            ->inDirectory()
            ->with(['terms', 'media']);
    }

    public static function table(Table $table): Table
    {
        return DirectoryTable::configure($table)
            ->recordActions([
                Action::make('message')
                    ->label('Send a message')
                    ->icon(Heroicon::OutlinedChatBubbleLeftRight)
                    ->visible(fn (User $record): bool => Feature::Messages->enabled() && $record->accepts_messages && $record->isNot(auth()->user()) && auth()->user()->canTakePart())
                    ->url(fn (User $record): string => route('messages.create', $record)),
            ]);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListDirectory::route('/'),
        ];
    }
}
