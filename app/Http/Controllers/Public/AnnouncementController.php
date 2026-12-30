<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\Announcement;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AnnouncementController extends Controller
{
    public function index(Request $request): View
    {
        return view('public.news.index', [
            'announcements' => Announcement::published()->visibleTo($request->user())->with(['media', 'lists'])->latest('published_at')->paginate(10),
        ]);
    }

    public function show(Request $request, Announcement $announcement): View
    {
        abort_unless(Announcement::published()->visibleTo($request->user())->whereKey($announcement)->exists(), 404);

        return view('public.news.show', ['announcement' => $announcement]);
    }
}
