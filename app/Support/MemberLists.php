<?php

namespace App\Support;

use App\Enums\MembershipMode;
use App\Enums\Role;
use App\Models\MembershipPlan;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/**
 * The lists of people a message can go to: a staff role, a membership level,
 * or someone picked by name. Each has a key such as "role:community_manager",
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
     * @return array<string, string>
     */
    public static function options(): array
    {
        $roles = [
            'role:'.Role::CommunityManager->value => 'Community managers',
            ...(MembershipMode::chargesDues() ? ['role:'.Role::Treasurer->value => 'Treasurers'] : []),
            'role:'.Role::Admin->value => 'Admins',
        ];

        if (! MembershipMode::chargesDues()) {
            return $roles;
        }

        return MembershipPlan::query()->where('is_active', true)->orderBy('position')->get()
            ->mapWithKeys(fn (MembershipPlan $plan): array => ["plan:{$plan->getKey()}" => "{$plan->name} members"])
            ->all() + $roles;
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
            ...($membership?->isActive() ? ["plan:{$membership->membership_plan_id}"] : []),
        ];
    }

    /**
     * Whether this person gets something sent to $to and hidden from $hidden.
     *
     * @param  list<string>  $to  empty for every member
     * @param  list<string>  $hidden
     */
    public static function includes(User $user, array $to, array $hidden): bool
    {
        $keys = self::keysFor($user);

        return ($to === [] || array_intersect($to, $keys) !== []) && array_intersect($hidden, $keys) === [];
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
            ->orWhereHas('currentMembership', fn (Builder $query) => $query
                ->whereIn('membership_plan_id', $ids('plan'))
                ->whereDate('starts_at', '<=', today())
                ->whereDate('expires_at', '>=', today())));
    }
}
