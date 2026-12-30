<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\Comment;
use App\Models\PrivateConversation;
use App\Models\User;
use App\Support\Impersonation;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Members writing to each other.
 */
class MessageController extends Controller
{
    public function index(Request $request): View
    {
        abort_if(Impersonation::isActive(), 403, 'Private messages are only shown to the people in them.');
        $user = $request->user();

        return view('public.messages.index', [
            'conversations' => PrivateConversation::query()->including($user)
                ->whereHas('conversation.comments')
                ->with(['firstUser.media', 'secondUser.media', 'conversation.latestComment'])
                ->orderByDesc(Comment::query()->selectRaw('max(comments.id)')
                    ->join('conversations', 'conversations.id', '=', 'comments.conversation_id')
                    ->where('conversations.subject_type', (new PrivateConversation)->getMorphClass())
                    ->whereColumn('conversations.subject_id', 'private_conversations.id'))
                ->paginate(20),
            'blocked' => $user->blockedUsers()->orderBy('name')->get(),
        ]);
    }

    public function create(Request $request, User $user): View|RedirectResponse
    {
        abort_if(Impersonation::isActive(), 403);

        if ($existing = PrivateConversation::between($request->user(), $user)) {
            return redirect()->route('messages.show', $existing);
        }

        // The same page as for someone who does not exist, so nobody finds out who has an account.
        abort_unless($user->canBeFoundBy($request->user()) && $request->user()->canTakePart() && $user->isNot($request->user()), 404);

        return view('public.messages.create', ['person' => $user, 'takesMessages' => $user->takesMessagesFrom($request->user())]);
    }

    public function store(Request $request, User $user): RedirectResponse
    {
        abort_if(Impersonation::isActive(), 403);
        abort_unless($user->canBeFoundBy($request->user()), 404);
        $body = $request->validate(['body' => ['required', 'string', 'max:'.Comment::MAX_LENGTH]], [], ['body' => 'message'])['body'];

        try {
            return redirect()->route('messages.show', PrivateConversation::start($request->user(), $user, $body));
        } catch (DomainException $exception) {
            return back()->withInput()->withErrors(['body' => $exception->getMessage()]);
        }
    }

    public function show(Request $request, PrivateConversation $conversation): View
    {
        $user = $request->user();
        abort_unless($conversation->conversationOpenTo($user), 404);
        $other = $conversation->otherThan($user);

        return view('public.messages.show', [
            'conversation' => $conversation,
            'other' => $other,
            'isBlocked' => $other !== null && $user->blockedUsers()->whereKey($other)->exists(),
        ]);
    }

    public function block(Request $request, User $user): RedirectResponse
    {
        abort_unless(PrivateConversation::between($request->user(), $user) !== null && ! Impersonation::isActive(), 404);
        $request->user()->blockedUsers()->syncWithoutDetaching([$user->getKey()]);

        return back();
    }

    public function unblock(Request $request, User $user): RedirectResponse
    {
        abort_if(Impersonation::isActive(), 403);
        $request->user()->blockedUsers()->detach($user);

        return back();
    }
}
