<?php

namespace App\Models;

use App\Enums\CredentialType;
use App\Enums\MembershipMode;
use App\Enums\Role;
use App\Notifications\UserInvitation;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Models\Contracts\HasAvatar;
use Filament\Panel;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\URL;
use Spatie\Image\Enums\Fit;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Spatie\Permission\Traits\HasRoles;
use Throwable;

#[Fillable(['name', 'email', 'password', 'bio', 'location', 'skills', 'directory_visible'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements FilamentUser, HasAvatar, HasMedia, MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, InteractsWithMedia, Notifiable;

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
        ];
    }

    /**
     * Panels bypass the web middleware group, so this is the one place
     * panel access is decided. The member panel is open to any user, and
     * finance is closed to everyone while the community collects no dues.
     */
    public function canAccessPanel(Panel $panel): bool
    {
        if ($panel->getId() === 'finance' && ! MembershipMode::chargesDues()) {
            return false;
        }

        $roles = Role::panels()[$panel->getId()] ?? null;

        return $roles === null || $this->hasAnyRole($roles);
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('avatar')->singleFile();
    }

    public function registerMediaConversions(?Media $media = null): void
    {
        $this->addMediaConversion('thumb')->fit(Fit::Crop, 128, 128)->nonQueued();
    }

    public function getFilamentAvatarUrl(): ?string
    {
        return $this->getFirstMediaUrl('avatar', 'thumb') ?: null;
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
     * @return HasMany<Registration, $this>
     */
    public function registrations(): HasMany
    {
        return $this->hasMany(Registration::class);
    }

    /**
     * @return HasMany<ShopVisit, $this>
     */
    public function shopVisits(): HasMany
    {
        return $this->hasMany(ShopVisit::class);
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
        return match (MembershipMode::current()) {
            MembershipMode::Account => $this->hasVerifiedEmail(),
            MembershipMode::Paid => (bool) $this->currentMembership?->isActive(),
        };
    }

    public function hasValidCredential(CredentialType $type): bool
    {
        return $this->credentials()
            ->where('type', $type)
            ->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->exists();
    }
}
