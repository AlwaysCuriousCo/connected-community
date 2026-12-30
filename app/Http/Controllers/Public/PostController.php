<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\Post;
use App\Models\PostType;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * What members show, tell and ask. For members only, except the posts whose
 * authors show them to everyone.
 */
class PostController extends Controller
{
    /** Filters: ?type= is a post type's id, and ?open=1 only unsolved questions. */
    public function index(Request $request): View
    {
        $user = $request->user();
        abort_unless($user->canTakePart(), 403, 'This page is for members.');

        $types = PostType::query()->where('is_exchange', false)->orderedByPreference()->where(fn ($query) => $query->where('is_active', true)->orWhereHas('posts'))->get();
        $current = $types->firstWhere('id', $request->integer('type'));
        $manages = $user->managesCommunity();

        return view('public.posts.index', [
            'types' => $types,
            'current' => $current,
            'onlyOpen' => $request->boolean('open'),
            'posts' => Post::query()->shownTo($user, $manages)
                ->ordinary()
                ->forCards($user, $manages)
                ->when($current, fn ($query) => $query->whereBelongsTo($current, 'type'))
                ->when($request->boolean('open'), fn ($query) => $query->whereNull('solved_at')->whereRelation('type', 'is_question', true))
                ->latest('id')
                ->paginate(12)
                ->withQueryString(),
        ]);
    }

    public function show(Request $request, Post $post): View
    {
        $isMember = $this->authorizeReader($request, $post);

        return view('public.posts.show', [
            'post' => $post,
            'isMember' => $isMember,
            'mayWriteTo' => $isMember && $post->isAvailable() && $post->author?->takesMessagesFrom($request->user()),
            'asked' => $isMember && $post->isBy($request->user()) && ! $post->solved_at && ! $post->asked_again_at ? $post->invites()->count() : 0,
        ]);
    }

    /**
     * Whether this is a member, who can also join in. Visitors are asked to
     * sign in for anything that is not public, whether it exists or not.
     */
    private function authorizeReader(Request $request, Post $post): bool
    {
        $user = $request->user();

        if ($user && $post->isOpenTo($user)) {
            return true;
        }

        if (! $post->isOpenToEveryone()) {
            throw_if($user === null, AuthenticationException::class);
            abort(404);
        }

        return false;
    }

    public function photo(Request $request, Post $post, int $photo): StreamedResponse
    {
        $this->authorizeReader($request, $post);

        return $post->photoResponse($photo, $request->boolean('small'));
    }
}
