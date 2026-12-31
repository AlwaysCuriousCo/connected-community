<?php

namespace App\Support;

use App\Enums\Feature;
use App\Enums\MembershipMode;
use App\Enums\Role;
use App\Models\Group;
use App\Models\MembershipPlan;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/**
 * The lists of people a message can go to: a staff role, a membership level,
 * a group, or someone picked by name. Each has a key such as "role:community_manager",
 * "plan:3" or "user:12". Lists are worked out when read, so someone who
 * joins or leaves one gains or loses its messages.
 *
 * To add a kind of list, add it to options(), keysFor() and whereOnAny().
 */
class MemberLists
{
    /**
     * Lists to offer. People picked by name are searched for instead.
     *
     * @param  iterable<string>  $inUse  lists to offer even if they are no longer in use, so
     *                                   that saving an older message does not change who it is for
     * @return array<string, string>
     */
    public static function options(iterable $inUse = []): array
    {
        $offered = self::offered();

        foreach ($inUse as $key) {
            if (! Str::startsWith($key, 'user:') && ! isset($offered[$key])) {
                $offered[$key] = self::label($key).' (no longer in use)';
            }
        }

        return $offered;
    }

    private static function label(string $key): string
    {
        return match (true) {
            $key === 'role:'.Role::Treasurer->value => 'Treasurers',
            Str::startsWith($key, 'plan:') => (MembershipPlan::query()->whereKey(Str::after($key, 'plan:'))->value('name') ?? 'Deleted level').' members',
            Str::startsWith($key, 'group:') => Group::query()->whereKey(Str::after($key, 'group:'))->value('name') ?? 'Deleted group',
            default => $key,
        };
    }

    /**
     * @return array<string, string>
     */
    private static function offered(): array
    {
        $roles = [
            'role:'.Role::CommunityManager->value => 'Community managers',
            ...(MembershipMode::chargesDues() ? ['role:'.Role::Treasurer->value => 'Treasurers'] : []),
            'role:'.Role::Admin->value => 'Admins',
        ];

        $groups = Feature::Groups->enabled()
            ? Group::query()->orderBy('name')->get()->mapWithKeys(fn (Group $group): array => ["group:{$group->getKey()}" => "{$group->name} (group)"])->all()
            : [];

        if (! MembershipMode::chargesDues()) {
            return $roles + $groups;
        }

        return MembershipPlan::query()->where('is_active', true)->orderBy('position')->get()
            ->mapWithKeys(fn (MembershipPlan $plan): array => ["plan:{$plan->getKey()}" => "{$plan->name} members"])
            ->all() + $roles + $groups;
    }

    /**
     * Every list this person is on now.
     *
     * @return list<string>
     */
    public static function keysFor(User $user): array
    {
        $membership = $user->currentMembership;

        return [
            "user:{$user->getKey()}",
            ...$user->roles->map(fn ($role): string => "role:{$role->name}")->all(),
            ...$user->groups()->pluck('groups.id')->map(fn (int $id): string => "group:{$id}")->all(),
            ...($membership?->isActive() ? ["plan:{$membership->membership_plan_id}"] : []),
        ];
    }

    /**
     * People on at least one of these lists.
     *
     * @param  Builder<User>  $query
     * @param  list<string>  $keys
     */
    public static function whereOnAny(Builder $query, array $keys): void
    {
        $ids = fn (string $kind): array => collect($keys)
            ->filter(fn (string $key): bool => Str::startsWith($key, "{$kind}:"))
            ->map(fn (string $key): string => Str::after($key, ':'))
            ->values()
            ->all();

        $query->where(fn (Builder $query) => $query
            ->whereKey($ids('user'))
            ->orWhereHas('roles', fn (Builder $query) => $query->whereIn('name', $ids('role')))
            ->orWhereHas('groups', fn (Builder $query) => $query->whereKey($ids('group')))
            ->orWhereHas('currentMembership', fn (Builder $query) => $query
                ->whereIn('membership_plan_id', $ids('plan'))
                ->whereDate('starts_at', '<=', today())
                ->whereDate('expires_at', '>=', today())));
    }
}
