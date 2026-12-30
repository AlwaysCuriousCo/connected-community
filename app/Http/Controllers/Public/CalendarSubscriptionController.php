<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\User;
use App\Support\EventCalendar;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

class CalendarSubscriptionController extends Controller
{
    public function show(Request $request): View
    {
        return view('public.events.subscribe', ['url' => $request->user()->calendarUrl()]);
    }

    /** For a link that ended up with someone else. The old one stops at once. */
    public function replace(Request $request): RedirectResponse
    {
        $request->user()->calendarUrl(fresh: true);

        return redirect()->route('events.subscribe')->with('replaced', true);
    }

    /** Fetched by calendar apps, which cannot sign in: the address itself is the key. */
    public function feed(string $token): Response
    {
        $user = User::query()->reachable()->where('calendar_token', $token)->firstOrFail();

        $events = Event::query()->published()
            ->where('starts_at', '>=', now()->subMonths(3))
            ->with('location')
            ->orderBy('starts_at')
            ->get();

        return response(EventCalendar::feed($events, $user), 200, [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
