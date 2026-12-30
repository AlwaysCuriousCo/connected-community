<?php

namespace App\Filament\Member\Resources\Directory;

use App\Filament\Member\Resources\Directory\Actions\SendMessageAction;
use App\Filament\Member\Resources\Directory\Actions\ViewProfileAction;
use App\Filament\Member\Resources\Directory\Pages\ListDirectory;
use App\Filament\Member\Resources\Directory\Tables\DirectoryTable;
use App\Models\User;
use BackedEnum;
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

    protected static ?string $navigationLabel = 'Members';

    protected static ?string $modelLabel = 'member';

    protected static bool $shouldSkipAuthorization = true;

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->canSeeDirectory();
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
                ViewProfileAction::make(),
                SendMessageAction::make(),
            ])
            ->recordAction(ViewProfileAction::NAME);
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
