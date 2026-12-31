<?php

namespace App\Http\Controllers\Public;

use App\Filament\Member\Pages\Messages;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Short links to the Messages page in the member panel, for emails and the
 * public site.
 */
class MessageController extends Controller
{
    public function index(): RedirectResponse
    {
        return redirect()->to(Messages::getUrl(panel: 'member'));
    }

    public function show(Request $request, int $conversation): RedirectResponse
    {
        return redirect()->to(Messages::getUrl(array_filter(['conversation' => $conversation, 'comment' => $request->integer('comment')]), panel: 'member'));
    }

    public function create(int $user): RedirectResponse
    {
        return redirect()->to(Messages::getUrl(['to' => $user], panel: 'member'));
    }
}
