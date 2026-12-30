<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MemberPhotoController extends Controller
{
    /** Not found rather than forbidden, so nobody learns who has an account. */
    public function __invoke(Request $request, int $user, int $photo): StreamedResponse
    {
        $member = User::query()->find($user);
        abort_unless($request->user() !== null && $member?->photosOpenTo($request->user()), 404);

        return $member->photoResponse($photo, $request->boolean('small'));
    }
}
