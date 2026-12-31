<?php

namespace App\Models;

use App\Enums\Feature;
use App\Enums\Role;
use App\Models\Concerns\HasConversation;
use App\Models\Concerns\HasCover;
use App\Notifications\GroupJoined;
use App\Notifications\GroupJoinRequested;
use Database\Factories\GroupFactory;
use Illuminate\Contracts\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\MediaLibrary\HasMedia;

/**
 * A project team or an interest within the community, with its own people,
 * conversation, files and events. Every member finds it in the list. What is
 * in a private one is only for the people in it and community managers.
 */
#[Fillable(['name', 'slug', 'description', 'is_private'])]
class Group extends Model implements HasMedia
{
    /** @use HasFactory<GroupFactory> */
    use HasConversation, HasCover, HasFactory;

    protected function casts(): array
    {
        return ['is_private' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::creating(function (self $group): void {
            $group->slug = $group->slug ?: self::uniqueSlug(Str::slug($group->name) ?: 'group');
        });

        static::updated(function (self $group): void {
            if ($group->wasChanged('is_private') && $group->is_private) {
                $group->files()->update(['is_public' => false]);
            }
        });

        // Its files would otherwise turn into ordinary ones that every member finds.
        static::deleting(function (self $group): void {
            if ($group->is_private) {
                $group->files()->update(['approved_at' => null]);
            }
        });
    }

    private static function uniqueSlug(string $base): string
    {
        $slug = $base;

        for ($i = 2; static::query()->where('slug', $slug)->exists(); $i++) {
            $slug = "{$base}-{$i}";
        }

        return $slug;
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /**
     * Everyone in it or waiting to be.
     *
     * @return BelongsToMany<User, $this>
     */
    public function people(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withPivot(['is_leader', 'approved_at'])->withTimestamps();
    }

    /**
     * @return BelongsToMany<User, $this>
     */
    public function members(): BelongsToMany
    {
        return $this->people()->wherePivotNotNull('approved_at')->whereNull('users.suspended_at');
    }

    /**
     * People who asked to be let in.
     *
     * @return BelongsToMany<User, $this>
     */
    public function requests(): BelongsToMany
    {
        return $this->people()->wherePivotNull('approved_at')->whereNull('users.suspended_at');
    }

    /**
     * @return HasMany<Event, $this>
     */
    public function events(): HasMany
    {
        return $this->hasMany(Event::class);
    }

    /**
     * @return HasMany<LibraryItem, $this>
     */
    public function files(): HasMany
    {
        return $this->hasMany(LibraryItem::class);
    }

    /**
     * Those whose contents are open to this person.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function openTo(Builder $query, ?User $user): void
    {
        if ($user?->managesCommunity()) {
            return;
        }

        $query->where(fn (Builder $query) => $query
            ->where('is_private', false)
            ->when($user, fn (Builder $query) => $query->orWhereHas('members', fn (Builder $query) => $query->whereKey($user))));
    }

    public function isOpenTo(User $user): bool
    {
        return $user->canTakePart() && (! $this->is_private || $user->managesCommunity() || $this->hasMember($user));
    }

    public function hasMember(User $user): bool
    {
        return $this->members()->whereKey($user)->exists();
    }

    /** Lets people in and out, and looks after the conversation. */
    public function isLedBy(User $user): bool
    {
        return $user->managesCommunity() || $this->members()->wherePivot('is_leader', true)->whereKey($user)->exists();
    }

    /** Come in, or for a private group, ask to. */
    public function join(User $user): void
    {
        if (! $this->is_private || $user->managesCommunity()) {
            $this->admit($user);

            return;
        }

        if (DB::table('group_user')->insertOrIgnore($this->row($user, approved: false)) === 0) {
            return;
        }

        $leaders = $this->members()->wherePivot('is_leader', true)->reachable()->get();
        $leaders = $leaders->isNotEmpty() ? $leaders : User::query()->reachable()->withRole(Role::panels()['community'])->get();
        $leaders->each(fn (User $leader) => $leader->notify(new GroupJoinRequested($this, $user)));
    }

    /** Let someone in, whether they asked or not. True when they were not in it yet. */
    public function admit(User $user): bool
    {
        return DB::table('group_user')->insertOrIgnore($this->row($user, approved: true)) === 1
            || DB::table('group_user')->where(['group_id' => $this->getKey(), 'user_id' => $user->getKey()])->whereNull('approved_at')
                ->update(['approved_at' => now(), 'updated_at' => now()]) === 1;
    }

    /** The same for somebody who did not do it themselves, so they are told. */
    public function welcomeIn(User $user): void
    {
        if ($this->admit($user)) {
            $user->notify(new GroupJoined($this));
        }
    }

    /** They leave, are taken out, or are not let in. */
    public function remove(User $user): void
    {
        $this->people()->detach($user);
        $this->conversation?->participants()->detach($user);
    }

    /** @param  array<int, int|string>  $userIds */
    public function setLeaders(array $userIds): void
    {
        $userIds = array_map(intval(...), $userIds);

        DB::transaction(function () use ($userIds): void {
            User::query()->findMany($userIds)->each(fn (User $user) => $this->welcomeIn($user));
            DB::table('group_user')->where('group_id', $this->getKey())->whereNotIn('user_id', $userIds)->update(['is_leader' => false]);
            DB::table('group_user')->where('group_id', $this->getKey())->whereIn('user_id', $userIds)->update(['is_leader' => true]);
        });
    }

    /** @return array<string, mixed> */
    private function row(User $user, bool $approved): array
    {
        return [
            'group_id' => $this->getKey(), 'user_id' => $user->getKey(),
            'approved_at' => $approved ? now() : null, 'created_at' => now(), 'updated_at' => now(),
        ];
    }

    public function conversationTitle(): string
    {
        return $this->name;
    }

    public function conversationUrl(): string
    {
        return route('groups.show', $this);
    }

    public function conversationOpenTo(User $user): bool
    {
        return Feature::Groups->enabled() && $this->isOpenTo($user);
    }

    /** Anyone can read along in an open group. Joining is what makes it a group. */
    public function conversationTakesWritingFrom(User $user): bool
    {
        return $user->managesCommunity() || $this->hasMember($user);
    }

    public function conversationManagedBy(User $user): bool
    {
        return $this->isLedBy($user);
    }

    public function conversationFollowerIds(): QueryBuilder
    {
        return DB::table('group_user')->where('group_id', $this->getKey())->whereNotNull('approved_at')->select('user_id');
    }
}
