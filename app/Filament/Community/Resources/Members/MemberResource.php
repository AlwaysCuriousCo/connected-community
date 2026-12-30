<?php

namespace App\Filament\Community\Resources\Members;

use App\Filament\Community\Concerns\ForCommunityManagers;
use App\Filament\Community\Resources\Members\Pages\ListMembers;
use App\Filament\Community\Resources\Members\Pages\ViewMember;
use App\Filament\Community\Resources\Members\Schemas\MemberInfolist;
use App\Models\User;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;

/**
 * Current members for staff, including those who are not in the member
 * directory. Managers who may manage members also find everyone else here,
 * and can add, suspend and restore people. The rest is in the admin panel.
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

    protected static ?string $recordTitleAttribute = 'name';

    /** Name search belongs to the list, which shows only current members. */
    protected static bool $isGloballySearchable = false;

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->unless(self::managesMembers(), fn (Builder $query) => $query->members())
            ->with(['terms', 'media', 'roles']);
    }

    public static function managesMembers(): bool
    {
        return (bool) auth()->user()?->managesMembers();
    }

    /** The activity feed also names people who are not members any more, or not yet. */
    public static function getRecordRouteBindingEloquentQuery(): Builder
    {
        return User::query();
    }

    public static function infolist(Schema $schema): Schema
    {
        return MemberInfolist::configure($schema);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListMembers::route('/'),
            'view' => ViewMember::route('/{record}'),
        ];
    }
}
