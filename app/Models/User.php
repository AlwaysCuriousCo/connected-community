<?php

namespace App\Models;

use App\Enums\CredentialType;
use App\Enums\MembershipMode;
use App\Enums\Permission;
use App\Enums\Role;
use App\Events\MemberJoined;
use App\Notifications\UserInvitation;
use App\States\Registration\Attended;
use App\Support\MemberFeed;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Models\Contracts\HasAvatar;
use Filament\Panel;
use Illuminate\Auth\Events\Verified;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Spatie\Image\Enums\Fit;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Spatie\Permission\Traits\HasRoles;
use Storyfeed\Concerns\InteractsWithFeed;
use Storyfeed\Contracts\Feedable;
use Storyfeed\FeedContext;
use Storyfeed\FeedMedia;
use Throwable;

#[Fillable(['name', 'email', 'password', 'bio', 'location', 'timezone', 'directory_visible', 'accepts_messages'])]
#[Hidden(['password', 'remember_token', 'google_id', 'calendar_token'])]
class User extends Authenticatable implements Feedable, FilamentUser, HasAvatar, HasMedia, MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use Concerns\ChoosesNotifications, Concerns\HasMemberProfile, Concerns\HasTerms, Concerns\TakesMessages, HasFactory, HasRoles, InteractsWithFeed, Notifiable;

    use Concerns\HasPhotos {
        registerMediaCollections as private registerPhotoCollection;
    }

    /** Password broker for invitation links (config/auth.php). */
    public const INVITATION_BROKER = 'invitations';

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'directory_visible' => 'boolean',
            'suspended_at' => 'datetime',
            'trusted_at' => 'datetime',
            'digested_at' => 'datetime',
            'welcomed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updated(function (self $user): void {
            if ($user->hasVerifiedEmail() && $user->getOriginal('email_verified_at') === null) {
                MemberJoined::dispatch($user);
            }
        });
    }

    /**
     * Panels bypass the web middleware group, so this is the one place
     * panel access is decided. The member panel is open to any user, and
     * finance is closed to everyone while the community collects no dues.
     * The community panel also lets in location managers; what they find there
     * is limited by the policies and ForCommunityManagers.
     * Filament also checks this at sign-in and password reset, so a
     * suspended user is refused there too.
     */
    public function canAccessPanel(Panel $panel): bool
    {
        if ($this->isSuspended()) {
            return false;
        }

        if ($panel->getId() === 'finance' && ! MembershipMode::chargesDues()) {
            return false;
        }

        if ($panel->getId() === 'community') {
            return $this->managesEvents();
        }

        $roles = Role::panels()[$panel->getId()] ?? null;

        return $roles === null || $this->hasAnyRole($roles);
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('avatar')->singleFile();
        $this->registerPhotoCollection();
    }

    public function registerMediaConversions(?Media $media = null): void
    {
        $this->addMediaConversion('thumb')->performOnCollections('avatar')->fit(Fit::Crop, 128, 128)->nonQueued();
    }

    public function getFilamentAvatarUrl(): ?string
    {
        return $this->getFirstMediaUrl('avatar', 'thumb') ?: null;
    }

    /**
     * Where the story feed links to, and their picture. Without one the feed
     * draws initials. In the member feed, people the viewer may not look up,
     * such as unlisted staff who published something, go unnamed.
     */
    public static function feedMedia(FeedContext $context): ?FeedMedia
    {
        $user = $context->model(with: ['media']);

        if ($context->feed() !== MemberFeed::name()) {
            return FeedMedia::make(
                route('filament.community.resources.members.view', ['record' => $context->routeKey()]),
                icon: $user?->getFilamentAvatarUrl(),
            );
        }

        $viewer = auth()->user();

        if ($user === null || ! MemberFeed::mayName($user, $viewer)) {
            return FeedMedia::make(label: 'An organizer', initials: 'O');
        }

        return FeedMedia::make(
            $user->profileUrl($viewer),
            icon: $user->getFilamentAvatarUrl(),
        );
    }

    /**
     * People other members may look up: opted in, verified, not suspended.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function inDirectory(Builder $query): void
    {
        $query->where('directory_visible', true)
            ->whereNotNull('email_verified_at')
            ->whereNull('suspended_at');
    }

    /** The single-person form of the inDirectory() query. */
    public function isInDirectory(): bool
    {
        return $this->directory_visible && $this->hasVerifiedEmail() && ! $this->isSuspended();
    }

    /**
     * The query form of isMember(): keep the two in step.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function members(Builder $query): void
    {
        $query->whereNull('suspended_at');

        match (MembershipMode::current()) {
            MembershipMode::Account => $query->whereNotNull('email_verified_at'),
            MembershipMode::Paid => $query->whereHas('currentMembership', fn (Builder $query) => $query
                ->whereDate('starts_at', '<=', today())
                ->whereDate('expires_at', '>=', today())),
        };
    }

    /**
     * People we may write to: verified and not suspended.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function reachable(Builder $query): void
    {
        $query->whereNotNull('email_verified_at')->whereNull('suspended_at');
    }

    /**
     * @param  Builder<self>  $query
     * @param  list<Role>  $roles
     */
    #[Scope]
    protected function withRole(Builder $query, array $roles): void
    {
        // Not Spatie's role() scope, which throws while a role does not exist yet.
        $query->whereHas('roles', fn (Builder $query) => $query->whereIn('name', array_map(fn (Role $role): string => $role->value, $roles)));
    }

    /**
     * The time zone to show this person times in. It never changes when
     * something happens: that is judged on the community's clock.
     */
    public function displayTimezone(): string
    {
        return $this->timezone ?? config('app.timezone');
    }

    /**
     * For ways in that prove the address is theirs. On an account that was
     * never verified, the password may be a stranger's who signed up with
     * this address first, so it stops working.
     */
    public function confirmEmailOwnership(): void
    {
        if ($this->hasVerifiedEmail()) {
            return;
        }

        $this->forceFill([
            'email_verified_at' => now(),
            'password' => Str::password(40),
            'remember_token' => Str::random(60),
            'calendar_token' => null,
        ])->save();

        event(new Verified($this));
    }

    /** Admins and community managers: everything in the community panel. */
    public function managesCommunity(): bool
    {
        return ! $this->isSuspended() && $this->hasAnyRole(Role::panels()['community']);
    }

    /** Whether there are any events they could manage: all, or those at their locations. */
    public function managesEvents(): bool
    {
        return $this->managesCommunity() || (! $this->isSuspended() && $this->managedLocations->isNotEmpty());
    }

    /** Whether they manage this location and its events. Null is an event without a location. */
    public function managesLocation(?int $locationId): bool
    {
        return $this->managesCommunity() || (! $this->isSuspended() && $this->managedLocations->contains($locationId));
    }

    public function isActiveAdmin(): bool
    {
        return ! $this->isSuspended() && $this->hasAnyRole([Role::Admin]);
    }

    /** Admins, and the community managers an admin chose, may add and suspend members. */
    public function managesMembers(): bool
    {
        return $this->isActiveAdmin()
            || ($this->managesCommunity() && $this->checkPermissionTo(Permission::ManageMembers));
    }

    /**
     * Only admins may shut out or let back in someone with a staff role.
     * Nobody can suspend themselves: it would lock them out of undoing it.
     */
    public function canSuspend(self $user): bool
    {
        return ! $user->is($this)
            && ($this->isActiveAdmin() || ($this->managesMembers() && $user->roles->isEmpty()));
    }

    /**
     * Admins may use the site as anyone who can sign in, except each other:
     * what one admin does must never look like another did it.
     */
    public function canImpersonate(self $user): bool
    {
        return $this->isActiveAdmin()
            && ! $user->isSuspended()
            && ! $user->isActiveAdmin();
    }

    /**
     * This person's private calendar address, made when first asked for.
     * Whoever has it sees the events they can, so it can be replaced.
     */
    public function calendarUrl(bool $fresh = false): string
    {
        if ($fresh || $this->calendar_token === null) {
            $this->forceFill(['calendar_token' => Str::random(40)])->save();
        }

        return route('events.feed', $this->calendar_token);
    }

    /** Whether what they write shows right away: somebody here has met them, or let them in. */
    public function isTrusted(): bool
    {
        return $this->trusted_at !== null
            || $this->managesEvents()
            || (MembershipMode::chargesDues() && $this->isMember())
            || $this->registrations()->whereState('state', Attended::class)->exists();
    }

    public function trust(): void
    {
        $this->forceFill(['trusted_at' => $this->trusted_at ?? now()])->save();
    }

    public function isSuspended(): bool
    {
        return $this->suspended_at !== null;
    }

    /**
     * Shut the account without touching its history, and end any session,
     * "remember me" login or unused invitation that is still open.
     */
    public function suspend(): void
    {
        $this->forceFill([
            'suspended_at' => now(),
            'remember_token' => Str::random(60),
        ])->save();

        // Accepting an invitation signs you in without a panel check.
        Password::broker(self::INVITATION_BROKER)->deleteToken($this);

        if (config('session.driver') === 'database') {
            DB::connection(config('session.connection'))
                ->table(config('session.table'))
                ->where('user_id', $this->getKey())
                ->delete();
        }
    }

    public function reinstate(): void
    {
        // Somebody else may have taken over what they were going to help with.
        HelpOffer::query()->whereBelongsTo($this)->with('slot.offers')->get()
            ->filter(fn (HelpOffer $offer): bool => $offer->slot->isFull())
            ->each->delete();

        $this->forceFill(['suspended_at' => null])->save();
    }

    /**
     * Groups they are in, not those they only asked to join.
     *
     * @return BelongsToMany<Group, $this>
     */
    public function groups(): BelongsToMany
    {
        return $this->belongsToMany(Group::class)->wherePivotNotNull('approved_at');
    }

    /**
     * @return HasMany<Membership, $this>
     */
    public function memberships(): HasMany
    {
        return $this->hasMany(Membership::class);
    }

    /**
     * @return HasOne<Membership, $this>
     */
    public function currentMembership(): HasOne
    {
        return $this->hasOne(Membership::class)->ofMany(
            ['expires_at' => 'max'],
            fn ($query) => $query->whereNull('cancelled_at'),
        );
    }

    /**
     * @return HasMany<Credential, $this>
     */
    public function credentials(): HasMany
    {
        return $this->hasMany(Credential::class);
    }

    /**
     * @return BelongsToMany<Location, $this>
     */
    public function managedLocations(): BelongsToMany
    {
        return $this->belongsToMany(Location::class)->withTimestamps();
    }

    /**
     * @return HasMany<Registration, $this>
     */
    public function registrations(): HasMany
    {
        return $this->hasMany(Registration::class);
    }

    /**
     * Email a link to choose a first password. Returns a Password status.
     *
     * @throws Throwable when the mail cannot be sent
     */
    public function sendInvitation(): string
    {
        $broker = Password::broker(self::INVITATION_BROKER);

        try {
            return $broker->sendResetLink(
                ['email' => $this->email],
                fn (self $user, string $token) => $user->notify(new UserInvitation(
                    URL::signedRoute('filament.member.invitation', ['email' => $user->email, 'token' => $token]),
                    intdiv(config('auth.passwords.'.self::INVITATION_BROKER.'.expire'), 60 * 24),
                )),
            );
        } catch (Throwable $exception) {
            // The token was stored before the mail failed. Remove it, or an
            // immediate retry is throttled as if this one had arrived.
            $broker->deleteToken($this);

            throw $exception;
        }
    }

    /**
     * The one definition of membership; see MembershipMode.
     */
    public function isMember(): bool
    {
        if ($this->isSuspended()) {
            return false;
        }

        return match (MembershipMode::current()) {
            MembershipMode::Account => $this->hasVerifiedEmail(),
            MembershipMode::Paid => (bool) $this->currentMembership?->isActive(),
        };
    }

    /** Whether they may talk with other members: a member, or staff, with an address we know is theirs. */
    public function canTakePart(): bool
    {
        return $this->hasVerifiedEmail() && ($this->isMember() || $this->managesCommunity());
    }

    public function hasValidCredential(CredentialType $type): bool
    {
        return $this->credentials()
            ->where('type', $type)
            ->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->exists();
    }
}
