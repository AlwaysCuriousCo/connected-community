<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\Comment;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CommentPhotoController extends Controller
{
    /** Not found rather than forbidden or a sign-in page, so nobody learns that a conversation exists. */
    public function __invoke(Request $request, Comment $comment, int $photo): StreamedResponse
    {
        $user = $request->user();
        abort_unless($user !== null && $comment->conversation->isOpenTo($user) && $comment->isShownTo($user), 404);

        return $comment->photoResponse($photo, $request->boolean('small'));
    }
}
