<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\Comment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CommentPhotoController extends Controller
{
    /** Not found rather than forbidden, so nobody learns that a conversation exists. */
    public function __invoke(Request $request, Comment $comment, int $photo): StreamedResponse
    {
        abort_unless($comment->conversation->isOpenTo($request->user()) && $comment->isShownTo($request->user()), 404);

        $file = $comment->getMedia('photos')->firstWhere('id', $photo) ?? abort(404);

        return Storage::disk($file->disk)->response($file->getPathRelativeToRoot(), $file->file_name, [
            'Content-Type' => $file->mime_type,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }
}
