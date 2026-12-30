<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * "Continue with Google": the OpenID Connect code flow, which is two
 * requests. Shown once GOOGLE_CLIENT_ID and GOOGLE_CLIENT_SECRET are set.
 */
class GoogleSignIn
{
    public static function isConfigured(): bool
    {
        return filled(config('services.google.client_id')) && filled(config('services.google.client_secret'));
    }

    public static function redirectUrl(string $state): string
    {
        return 'https://accounts.google.com/o/oauth2/v2/auth?'.http_build_query([
            'client_id' => config('services.google.client_id'),
            'redirect_uri' => route('sign-in.google.callback'),
            'response_type' => 'code',
            'scope' => 'openid email profile',
            'state' => $state,
            'prompt' => 'select_account',
        ]);
    }

    /**
     * The account for this Google sign-in, created on a first visit. Null
     * when Google has not verified the email address: otherwise anyone could
     * claim someone else's account.
     */
    public static function user(string $code): ?User
    {
        $token = Http::asForm()->timeout(10)->post('https://oauth2.googleapis.com/token', [
            'client_id' => config('services.google.client_id'),
            'client_secret' => config('services.google.client_secret'),
            'redirect_uri' => route('sign-in.google.callback'),
            'grant_type' => 'authorization_code',
            'code' => $code,
        ])->throw()->json('access_token');

        $profile = Http::withToken($token)->timeout(10)->get('https://openidconnect.googleapis.com/v1/userinfo')->throw()->json();

        if (($profile['email_verified'] ?? false) !== true || blank($profile['sub'] ?? null)) {
            return null;
        }

        $email = Str::lower($profile['email']);

        $user = User::query()->where('google_id', $profile['sub'])->first()
            ?? User::query()->whereRaw('lower(email) = ?', [$email])->first()
            ?? User::query()->create([
                'name' => $profile['name'] ?? Str::before($email, '@'),
                'email' => $email,
                'password' => Str::password(40),
            ]);

        // A different Google account already linked stays linked.
        $user->google_id ?? $user->forceFill(['google_id' => $profile['sub']])->save();

        return $user;
    }
}
