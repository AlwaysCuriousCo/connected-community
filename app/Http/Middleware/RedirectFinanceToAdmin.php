<?php

namespace App\Http\Middleware;

use App\Support\Finance;
use Closure;
use Filament\Facades\Filament;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Keeps finance bookmarks working while finance is part of the admin panel,
 * where every page has the same path after the panel's own. Runs once the
 * session is up, so people who may not enter either panel are still refused.
 */
class RedirectFinanceToAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        $admin = Filament::getPanel('admin');
        $user = $request->user();

        if (! $request->isMethodSafe() || Finance::panel() !== 'admin' || ($user && ! $user->canAccessPanel($admin))) {
            return $next($request);
        }

        $page = Str::after($request->path(), Filament::getPanel('finance')->getPath());
        $query = $request->getQueryString();

        return redirect($admin->getPath().$page.($query ? "?{$query}" : ''));
    }
}
