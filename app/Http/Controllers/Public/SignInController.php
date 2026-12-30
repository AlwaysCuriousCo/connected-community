<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Notifications\SignInLink;
use App\Support\GoogleSignIn;
use App\Support\SignIn;
use Filament\Notifications\Notification;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\View\View;

class SignInController extends Controller
{
    /** Every "Sign in" and "Join" link, with ?next= saying where to return. */
    public function start(Request $request): RedirectResponse
    {
        SignIn::returnTo($request->string('next')->toString() ?: null);

        if ($request->user()) {
            return redirect()->intended(route('filament.member.pages.dashboard'));
        }

        return redirect()->route($request->routeIs('join') ? 'filament.member.auth.register' : 'filament.member.auth.login');
    }

    public function linkForm(): View
    {
        return view('public.sign-in.link');
    }

    /** Says the same whether or not there is an account, so it cannot be used to look people up. */
    public function sendLink(Request $request): RedirectResponse
    {
        $email = Str::lower($request->validate(['email' => ['required', 'email']])['email']);

        RateLimiter::attempt("sign-in-link:{$email}", 3, function () use ($email): void {
            $user = User::query()->whereRaw('lower(email) = ?', [$email])->whereNull('suspended_at')->first();

            $user?->notify(new SignInLink(SignIn::linkFor($user)));
        }, 600);

        return redirect()->route('sign-in.link')->with('sent', $email);
    }

    /** Asks for a click, because mail scanners open links and it works once. */
    public function confirmLink(string $token): View
    {
        return view('public.sign-in.confirm', ['token' => $token, 'works' => SignIn::linkWorks($token)]);
    }

    public function useLink(string $token): RedirectResponse
    {
        return SignIn::useLink($token) ?? redirect()->route('sign-in.link.use', $token);
    }

    public function google(): RedirectResponse
    {
        abort_unless(GoogleSignIn::isConfigured(), 404);

        session(['google_state' => $state = Str::random(40)]);

        return redirect()->away(GoogleSignIn::redirectUrl($state));
    }

    public function googleCallback(Request $request): RedirectResponse
    {
        abort_unless(GoogleSignIn::isConfigured(), 404);

        $state = session()->pull('google_state');

        if (! is_string($state) || ! hash_equals($state, $request->string('state')->toString()) || ! $request->filled('code')) {
            return $this->googleFailed('Sign-in with Google was not finished. Please try again.');
        }

        try {
            $user = GoogleSignIn::user($request->string('code')->toString());
        } catch (RequestException|ConnectionException $exception) {
            report($exception);

            return $this->googleFailed('Google could not be reached. Please try again, or sign in another way.');
        }

        return match (true) {
            $user === null => $this->googleFailed('Google has not verified your email address, so please sign in another way.'),
            $user->isSuspended() => $this->googleFailed('This account cannot sign in. Please contact us.'),
            default => SignIn::complete($user),
        };
    }

    private function googleFailed(string $message): RedirectResponse
    {
        Notification::make()->danger()->title($message)->persistent()->send();

        return redirect()->route('filament.member.auth.login');
    }
}
