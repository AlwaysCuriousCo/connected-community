<?php

namespace App\Http\Controllers\Public;

use App\Enums\Feature;
use App\Http\Controllers\Controller;
use App\Models\Announcement;
use App\Models\Event;
use App\Models\Post;
use App\Support\MemberHome;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\View\View;

class HomeController extends Controller
{
    public function __invoke(Request $request): View
    {
        $user = $request->user();

        if (Feature::LivingHome->enabled() && $user?->canTakePart()) {
            return view('public.home-member', ['home' => new MemberHome($user), 'user' => $user, 'events' => $this->events()]);
        }

        return view('public.home', [
            'events' => $this->events(),
            'posts' => Post::query()->openToEveryone()->forCards(null)->latest('id')->limit(3)->get(),
            'announcements' => Announcement::published()->where('is_public', true)->with('media')->latest('published_at')->limit(3)->get(),
        ]);
    }

    /** @return Collection<int, Event> */
    private function events(): Collection
    {
        return Event::published()->upcoming()->with(['location', 'media', 'terms'])->limit(4)->get();
    }
}
