<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\Comment;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CommentPhotoController extends Controller
{
    /** Not found rather than forbidden, so nobody learns that a conversation exists. */
    public function __invoke(Request $request, Comment $comment, int $photo): StreamedResponse
    {
        abort_unless($comment->conversation->isOpenTo($request->user()) && $comment->isShownTo($request->user()), 404);

        return $comment->photoResponse($photo, $request->boolean('small'));
    }
}
