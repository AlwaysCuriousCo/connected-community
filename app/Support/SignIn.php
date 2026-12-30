<?php

namespace App\Support;

use App\Models\Event;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Signing in without losing your place. Where someone was, and the event
 * they were registering for, wait in the session. An emailed link carries
 * them along, because it may open in another browser.
 */
class SignIn
{
    public const LINK_MINUTES = 20;

    private const EVENT_KEY = 'registering_for';

    /** Come back to this page after signing in. Only paths on this site. */
    public static function returnTo(?string $path): void
    {
        if ($path !== null && preg_match('~^/(?![/\\\\])[^\\\\\s]*$~', $path)) {
            session(['url.intended' => url($path)]);
        }
    }

    /** Come back to this event and finish registering. */
    public static function returnToRegister(Event $event): void
    {
        self::returnTo(route('events.show', $event, absolute: false));
        session([self::EVENT_KEY => $event->getKey()]);
    }

    /** Whether this visitor was sent to sign in while registering for this event. Answers yes once. */
    public static function wasRegisteringFor(Event $event): bool
    {
        if (session(self::EVENT_KEY) !== $event->getKey()) {
            return false;
        }

        session()->forget(self::EVENT_KEY);

        return true;
    }

    /** A link that signs this person in once. */
    public static function linkFor(User $user): string
    {
        $token = Str::random(64);

        Cache::put(self::cacheKey($token), [
            'user' => $user->getKey(),
            'intended' => session('url.intended'),
            self::EVENT_KEY => session(self::EVENT_KEY),
        ], now()->addMinutes(self::LINK_MINUTES));

        return route('sign-in.link.use', $token);
    }

    public static function linkWorks(string $token): bool
    {
        return Cache::has(self::cacheKey($token));
    }

    /** Null when the link was used, is too old, or the account is suspended. */
    public static function useLink(string $token): ?RedirectResponse
    {
        $link = Cache::pull(self::cacheKey($token));
        $user = $link ? User::query()->whereNull('suspended_at')->find($link['user']) : null;

        if ($user === null) {
            return null;
        }

        session(array_filter(['url.intended' => $link['intended'], self::EVENT_KEY => $link[self::EVENT_KEY]]));

        return self::complete($user);
    }

    /**
     * Sign in someone who just proved they own the account's email address.
     * Staff are not remembered, so a shared computer does not stay open.
     */
    public static function complete(User $user): RedirectResponse
    {
        $user->confirmEmailOwnership();

        Auth::login($user, remember: ! $user->roles()->exists());
        session()->regenerate();

        return redirect()->intended(route('filament.member.pages.dashboard'));
    }

    private static function cacheKey(string $token): string
    {
        return 'sign-in-link:'.hash('sha256', $token);
    }
}
