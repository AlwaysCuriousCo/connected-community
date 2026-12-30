<?php

namespace App\Filament\Community\Resources\Members;

use App\Filament\Community\Concerns\ForCommunityManagers;
use App\Filament\Community\Resources\Members\Pages\ListMembers;
use App\Models\User;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;

/**
 * Read-only list of current members for staff, including those who are not
 * in the member directory. Accounts are managed in the admin panel.
 */
class MemberResource extends Resource
{
    use ForCommunityManagers;

    protected static ?string $model = User::class;

    protected static ?string $slug = 'members';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    /** Straight after the dashboard, which sorts at -2. */
    protected static ?int $navigationSort = -1;

    protected static ?string $modelLabel = 'member';

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->members()->with(['terms', 'media']);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListMembers::route('/'),
        ];
    }
}
