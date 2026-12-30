<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\Post;
use App\Models\PostType;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * What members show, tell and ask. For members only, so every page is behind
 * a sign-in.
 */
class PostController extends Controller
{
    /** Filters: ?type= is a post type's id, and ?open=1 only unsolved questions. */
    public function index(Request $request): View
    {
        $user = $request->user();
        abort_unless($user->canTakePart(), 403, 'This page is for members.');

        $types = PostType::query()->orderedByPreference()->where(fn ($query) => $query->where('is_active', true)->orWhereHas('posts'))->get();
        $current = $types->firstWhere('id', $request->integer('type'));
        $manages = $user->managesCommunity();

        return view('public.posts.index', [
            'types' => $types,
            'current' => $current,
            'onlyOpen' => $request->boolean('open'),
            'posts' => Post::query()->shownTo($user, $manages)
                ->with([
                    'type', 'author.media', 'media', 'terms',
                    'conversation' => fn ($query) => $query->withCount(['comments' => fn ($query) => $query->shownTo($user, $manages)]),
                ])
                ->when($current, fn ($query) => $query->whereBelongsTo($current, 'type'))
                ->when($request->boolean('open'), fn ($query) => $query->whereNull('solved_at')->whereRelation('type', 'is_question', true))
                ->latest('id')
                ->paginate(12)
                ->withQueryString(),
        ]);
    }

    public function show(Request $request, Post $post): View
    {
        abort_unless($post->isOpenTo($request->user()), 404);

        return view('public.posts.show', [
            'post' => $post,
            'asked' => $post->isBy($request->user()) && ! $post->solved_at && ! $post->asked_again_at ? $post->invites()->count() : 0,
        ]);
    }

    public function photo(Request $request, Post $post, int $photo): StreamedResponse
    {
        abort_unless($post->isOpenTo($request->user()), 404);

        return $post->photoResponse($photo, $request->boolean('small'));
    }
}
