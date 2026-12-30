<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\Comment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CommentPhotoController extends Controller
{
    /** Not found rather than forbidden or a sign-in page, so nobody learns that a conversation exists. */
    public function __invoke(Request $request, Comment $comment, int $photo): StreamedResponse
    {
        $user = $request->user();
        abort_unless($user !== null && $comment->conversation->isOpenTo($user) && $comment->isShownTo($user), 404);

        $file = $comment->getMedia('photos')->firstWhere('id', $photo) ?? abort(404);

        return Storage::disk($file->disk)->response($file->getPathRelativeToRoot(), $file->file_name, [
            'Content-Type' => $file->mime_type,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }
}
