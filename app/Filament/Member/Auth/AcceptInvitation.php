<?php

namespace App\Filament\Member\Auth;

use App\Models\User;
use DanHarrin\LivewireRateLimiting\Exceptions\TooManyRequestsException;
use Filament\Actions\Action;
use Filament\Auth\Http\Responses\Contracts\PasswordResetResponse;
use Filament\Auth\Pages\PasswordReset\ResetPassword;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Support\Components\Attributes\Exposed;
use Filament\Support\Components\Attributes\Unexposed;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use SensitiveParameter;

/**
 * Where an invitation email leads: choose a password and you are signed in.
 * Opening the link proves the address is theirs, so it verifies the email.
 */
class AcceptInvitation extends ResetPassword
{
    #[Unexposed]
    public function mount(?string $email = null, #[SensitiveParameter] ?string $token = null): void
    {
        $this->email = $email ?? request()->query('email');
        $this->token = $token ?? request()->query('token');

        $user = User::query()->where('email', $this->email)->first();

        if ($user === null || ! Password::broker(User::INVITATION_BROKER)->tokenExists($user, (string) $this->token)) {
            $this->refuse();

            return;
        }

        $this->form->fill(['email' => $this->email]);
    }

    #[Exposed]
    public function resetPassword(): ?PasswordResetResponse
    {
        try {
            $this->rateLimit(5);
        } catch (TooManyRequestsException $exception) {
            $this->getRateLimitedNotification($exception)?->send();

            return null;
        }

        $status = Password::broker(User::INVITATION_BROKER)->reset(
            ['email' => $this->email, 'token' => $this->token, 'password' => $this->form->getState()['password']],
            function (User $user, #[SensitiveParameter] string $password): void {
                $user->forceFill([
                    'password' => $password,
                    'remember_token' => Str::random(60),
                    'email_verified_at' => $user->email_verified_at ?? now(),
                ])->save();

                Filament::auth()->login($user);
                session()->regenerate();
            },
        );

        if ($status !== Password::PASSWORD_RESET) {
            $this->refuse();

            return null;
        }

        Notification::make()->success()->title('Welcome! Your account is ready.')->send();
        $this->redirect(Filament::getUrl());

        return null;
    }

    #[Unexposed]
    public function getTitle(): string|Htmlable
    {
        return 'Choose your password';
    }

    #[Unexposed]
    public function getHeading(): string|Htmlable|null
    {
        return 'Welcome to '.config('app.name');
    }

    #[Unexposed]
    public function getSubheading(): string|Htmlable|null
    {
        return 'Choose a password to finish setting up your account.';
    }

    #[Unexposed]
    public function getResetPasswordFormAction(): Action
    {
        return parent::getResetPasswordFormAction()->label('Save and sign in');
    }

    private function refuse(): void
    {
        Notification::make()
            ->warning()
            ->title('This invitation has expired or was already used.')
            ->body('Sign in if you have a password. Otherwise use "Forgot password" or ask for a new invitation.')
            ->persistent()
            ->send();

        $this->redirect(Filament::getLoginUrl());
    }
}
