<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\Location;
use Illuminate\Http\Request;
use Illuminate\View\View;

class LocationController extends Controller
{
    /**
     * Being listed here tells visitors where an event is, so members-only
     * events are left out for anyone who may not see their details.
     */
    public function show(Request $request, Location $location): View
    {
        abort_unless($location->is_public, 404);

        return view('public.locations.show', [
            'location' => $location,
            'events' => $location->events()
                ->published()
                ->upcoming()
                ->withDetailsVisibleTo($request->user())
                ->with(['location', 'media', 'terms'])
                ->paginate(12),
        ]);
    }
}
