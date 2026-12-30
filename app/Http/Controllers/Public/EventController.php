<?php

namespace App\Http\Controllers\Public;

use App\Enums\EventCategory;
use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Support\EventCalendar;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

class EventController extends Controller
{
    public function index(Request $request): View
    {
        $category = EventCategory::tryFrom((string) $request->query('category'));

        return view('public.events.index', [
            'events' => Event::published()->upcoming()
                ->when($category, fn ($query) => $query->where('category', $category))
                ->with(['location', 'media'])
                ->paginate(12)
                ->withQueryString(),
            'categories' => EventCategory::cases(),
            'category' => $category,
        ]);
    }

    public function show(Event $event): View
    {
        abort_unless($event->published_at?->isPast(), 404);

        return view('public.events.show', ['event' => $event->load('location')]);
    }

    /**
     * The event as a calendar file. "inline" lets phones offer to add it straight away.
     */
    public function calendar(Request $request, Event $event): Response
    {
        abort_unless($event->published_at?->isPast(), 404);

        return response(EventCalendar::for($event, $request->user()), 200, [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => 'inline; filename="'.EventCalendar::filename($event).'"',
        ]);
    }
}
