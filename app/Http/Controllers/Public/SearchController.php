<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Support\SiteSearch;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SearchController extends Controller
{
    public function __invoke(Request $request): View
    {
        $text = $request->string('q')->trim()->limit(200, '')->toString();
        $search = new SiteSearch($request->user(), $text);

        return view('public.search', ['text' => $text, 'isEmpty' => $search->isEmpty(), 'sections' => $search->sections()]);
    }
}
