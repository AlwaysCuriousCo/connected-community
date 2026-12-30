<?php

namespace App\Support;

use App\Enums\Feature;
use App\Enums\Role;
use App\Models\PostType;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\MemberToWelcome;
use Illuminate\Database\Eloquent\Collection;

/**
 * What happens around a new member: first steps for them, and one person
 * who says hello.
 */
final class Welcome
{
    private const GREETERS_SETTING = 'welcome.greeters';

    /** Whether to show someone the first steps on their own. Members from before are left alone. */
    public static function isDue(User $user): bool
    {
        return Feature::Welcome->enabled()
            && $user->welcomed_at === null
            && self::isNew($user)
            && ! Impersonation::isActive();
    }

    /** Joined in the last month. */
    public static function isNew(User $user): bool
    {
        return (bool) $user->email_verified_at?->isAfter(now()->subMonth());
    }

    /** @return array<int, int> */
    public static function greeterIds(): array
    {
        return Setting::get(self::GREETERS_SETTING, []);
    }

    /** @param  array<int, int|string>  $ids */
    public static function chooseGreeters(array $ids): void
    {
        Setting::set(self::GREETERS_SETTING, array_values(array_map(intval(...), $ids)));
    }

    /**
     * The chosen volunteers, or the community managers when nobody was chosen.
     *
     * @return Collection<int, User>
     */
    public static function greeters(): Collection
    {
        $chosen = User::query()->reachable()->findMany(self::greeterIds());

        return $chosen->isNotEmpty() ? $chosen : User::query()->reachable()->withRole(Role::panels()['community'])->orderBy('id')->get();
    }

    /** Ask one greeter to say hello. They take turns. */
    public static function assignGreeter(User $member): void
    {
        if (! Feature::Welcome->enabled() || $member->greeter_id !== null) {
            return;
        }

        $greeters = self::greeters()->except([$member->getKey()]);
        $lastTurn = User::query()->whereIn('greeter_id', $greeters->modelKeys())
            ->groupBy('greeter_id')->selectRaw('greeter_id, max(email_verified_at) as last_turn')
            ->pluck('last_turn', 'greeter_id');
        $greeter = $greeters->sortBy(fn (User $user): string => (string) ($lastTurn[$user->getKey()] ?? ''))->first();

        if ($greeter) {
            $member->forceFill(['greeter_id' => $greeter->getKey()])->save();
            $greeter->notify(new MemberToWelcome($member));
        }
    }

    /** The kind of post somebody introduces themselves with. Null when there is no such thing here. */
    public static function greetingType(): ?PostType
    {
        return Feature::Posts->enabled() ? PostType::query()->where(['is_greeting' => true, 'is_active' => true])->first() : null;
    }
}
