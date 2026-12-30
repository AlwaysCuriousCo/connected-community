<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\Group;
use Illuminate\Http\Request;
use Illuminate\View\View;

class GroupController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        abort_unless($user->canTakePart(), 403, 'This page is for members.');

        return view('public.groups.index', [
            'groups' => Group::query()
                ->with('media')
                ->withCount('members')
                ->withExists(['members as is_mine' => fn ($query) => $query->whereKey($user)])
                ->orderByDesc('is_mine')
                ->orderBy('name')
                ->get(),
        ]);
    }

    /** Of a private group, others only see what the list says about it. */
    public function show(Request $request, Group $group): View
    {
        $user = $request->user();
        abort_unless($user->canTakePart(), 403, 'This page is for members.');
        $isOpen = $group->isOpenTo($user);

        return view('public.groups.show', [
            'group' => $group,
            'isOpen' => $isOpen,
            'isMember' => $group->hasMember($user),
            'events' => $isOpen ? $group->events()->published()->upcoming()->whereNull('cancelled_at')->with(['location', 'media', 'terms'])->limit(6)->get() : collect(),
            'files' => $isOpen ? $group->files()->visibleTo($user)->with(['media', 'event', 'group'])->latest('approved_at')->get() : collect(),
        ]);
    }
}
