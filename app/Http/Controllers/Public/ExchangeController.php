<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\Post;
use App\Models\PostType;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * What members sell, give away, look for and lend. These are posts of the
 * kinds that belong here, and they leave the board after a while. The site
 * has no part in any payment.
 */
class ExchangeController extends Controller
{
    /** Filter: ?type= is a post type's id. */
    public function index(Request $request): View
    {
        $user = $request->user();
        abort_unless($user->canTakePart(), 403, 'This page is for members.');

        $types = PostType::query()->where('is_exchange', true)->orderedByPreference()
            ->where(fn ($query) => $query->where('is_active', true)->orWhereHas('posts', fn ($query) => $query->available()))
            ->get();
        $current = $types->firstWhere('id', $request->integer('type'));

        return view('public.exchange.index', [
            'types' => $types,
            'current' => $current,
            'posts' => Post::query()->shownTo($user)
                ->available()
                ->forCards($user)
                ->when($current, fn ($query) => $query->whereBelongsTo($current, 'type'))
                ->latest('id')
                ->paginate(12)
                ->withQueryString(),
            // Theirs that ended by itself, so they can put it up again.
            'ended' => Post::query()->whereBelongsTo($user, 'author')
                ->ended()
                ->with('type')
                ->latest('expires_at')
                ->limit(5)
                ->get(),
        ]);
    }
}
