<?php

use App\Http\Middleware\EnsureFeatureEnabled;
use App\Http\Middleware\GuardImpersonation;
use App\Http\Middleware\RedirectFinanceToAdmin;
use App\Http\Middleware\SignOutSuspendedUsers;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // A new password signs out every other session, here as in the panels.
        $middleware->authenticateSessions();
        // Panels add these too, in AppServiceProvider. They must run before the access check, in this order.
        $middleware->web(append: [GuardImpersonation::class, SignOutSuspendedUsers::class]);
        $middleware->prependToPriorityList(before: AuthenticatesRequests::class, prepend: GuardImpersonation::class);
        $middleware->prependToPriorityList(before: AuthenticatesRequests::class, prepend: SignOutSuspendedUsers::class);
        $middleware->prependToPriorityList(before: AuthenticatesRequests::class, prepend: RedirectFinanceToAdmin::class);
        $middleware->alias(['feature' => EnsureFeatureEnabled::class]);
        // Mail apps post here without a session; the signed link is the proof.
        $middleware->validateCsrfTokens(except: ['unsubscribe/*', 'webhooks/*']);
        $middleware->redirectGuestsTo(fn () => route('filament.member.auth.login'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api', 'api/*') || $request->expectsJson(),
        );
    })->create();
