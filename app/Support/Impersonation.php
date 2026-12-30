<?php

namespace App\Support;

use App\Filament\Admin\Resources\Users\UserResource;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

/**
 * An admin using the site as someone else. The session is signed in as that
 * person and remembers which admin to give it back to. Who may impersonate
 * whom is decided by User::canImpersonate().
 */
class Impersonation
{
    private const SESSION_KEY = 'impersonator_id';

    private const USER_KEY = 'impersonated_id';

    public static function isActive(): bool
    {
        return session()->has(self::SESSION_KEY);
    }

    public static function impersonator(): ?User
    {
        return self::isActive() ? User::find(session(self::SESSION_KEY)) : null;
    }

    /**
     * Whether this session may go on: still the person it was started for (an
     * invitation link can sign someone else in), and both still qualify.
     */
    public static function isAllowed(): bool
    {
        $user = Auth::user();

        return $user instanceof User
            && $user->getKey() === session(self::USER_KEY)
            && (bool) self::impersonator()?->canImpersonate($user);
    }

    public static function start(User $user): void
    {
        $admin = Auth::user();

        abort_unless($admin instanceof User && ! self::isActive() && $admin->canImpersonate($user), 403);

        // Not "remembered", so closing the session never leaves a login as them behind.
        Auth::login($user);
        session([self::SESSION_KEY => $admin->getKey(), self::USER_KEY => $user->getKey()]);

        Log::info('Impersonation started', ['admin_id' => $admin->getKey(), 'user_id' => $user->getKey()]);
    }

    /**
     * Give the session back to the admin, or end it if they are no longer one.
     *
     * @return string where to go next
     */
    public static function stop(): string
    {
        $admin = self::impersonator();
        $user = User::find(session(self::USER_KEY));

        Log::info('Impersonation ended', ['admin_id' => session(self::SESSION_KEY), 'user_id' => session(self::USER_KEY)]);

        if (! $admin?->isActiveAdmin()) {
            // Not logout(): that would also end the member's own remembered logins.
            Auth::logoutCurrentDevice();
            session()->invalidate();
            session()->regenerateToken();

            return route('filament.member.auth.login');
        }

        session()->forget([self::SESSION_KEY, self::USER_KEY]);
        Auth::login($admin);

        return $user === null
            ? UserResource::getUrl(panel: 'admin')
            : UserResource::getUrl('edit', ['record' => $user], panel: 'admin');
    }
}
