<?php

namespace App\Http\Controllers\Public;

use App\Enums\EventView;
use App\Enums\TaxonomySubject;
use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\Taxonomy;
use App\Models\Term;
use App\Support\EventCalendar;
use App\Support\EventMonth;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

class EventController extends Controller
{
    /**
     * Each taxonomy is a query parameter named by its slug, holding a term's
     * slug, such as ?category=class. ?view= is an EventView and ?month= the
     * calendar's month, such as 2027-01. Unknown values are ignored.
     */
    public function index(Request $request): View
    {
        $chosenView = is_string($request->query('view')) ? EventView::tryFrom($request->query('view')) : null;
        $showsPast = $request->routeIs('events.past');

        // Past events are a list or cards. The calendar already goes back.
        if ($showsPast && $chosenView === EventView::Calendar) {
            $chosenView = null;
        }

        $default = EventView::default();
        $view = $chosenView ?? ($showsPast && $default === EventView::Calendar ? EventView::Cards : $default);
        $month = $view === EventView::Calendar
            ? EventMonth::for(is_string($request->query('month')) ? $request->query('month') : null, $request->user())
            : null;

        // The calendar shows its month, past events included.
        $inView = fn ($query) => match (true) {
            $month !== null => $month->constrain($query),
            $showsPast => $query->past(),
            default => $query->upcoming(),
        };

        $taxonomies = Taxonomy::for(TaxonomySubject::Events)
            ->where('show_in_filters', true)
            ->load('terms');

        $selected = $taxonomies
            ->mapWithKeys(fn (Taxonomy $taxonomy): array => [
                $taxonomy->slug => $taxonomy->terms->firstWhere('slug', '===', $request->query($taxonomy->slug)),
            ])
            ->filter();

        $taxonomies = $taxonomies
            ->each(fn (Taxonomy $taxonomy) => $taxonomy->hide_empty && $taxonomy->setRelation('terms', $taxonomy->termsToFilter(
                Event::published()->tap($inView),
                $selected->has($taxonomy->slug) ? [$selected->get($taxonomy->slug)->id] : [],
            )))
            ->filter(fn (Taxonomy $taxonomy): bool => $taxonomy->terms->isNotEmpty());

        $events = Event::published()
            ->tap($inView)
            ->tap(fn ($query) => $selected->each(fn (Term $term) => $query->withAnyTerm($term->id)));

        return view('public.events.index', [
            'events' => $month
                ? $events->get()
                : $events->with(['location', 'media', 'terms'])->paginate(12)->withQueryString(),
            'view' => $view,
            'month' => $month,
            // What links on the page carry along, so a filter does not undo the view.
            'keep' => array_filter([
                'view' => $chosenView?->value ?? ($view === $default ? null : $view->value),
                'month' => $month && $request->filled('month') ? $month->start->format('Y-m') : null,
            ]),
            'taxonomies' => $taxonomies,
            'selected' => $selected,
            'showsPast' => $showsPast,
        ]);
    }

    public function show(Event $event): View
    {
        abort_unless($event->published_at?->isPast(), 404);

        return view('public.events.show', ['event' => $event->load(['location', 'terms'])]);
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
