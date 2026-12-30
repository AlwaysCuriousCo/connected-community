<?php

namespace App\Http\Controllers\Public;

use App\Enums\ResourceCategory;
use App\Http\Controllers\Controller;
use App\Models\LibraryItem;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ResourceController extends Controller
{
    /** Browsers show these themselves; everything else downloads. */
    private const INLINE_TYPES = ['application/pdf', 'image/jpeg', 'image/png', 'image/webp'];

    public function index(Request $request): View
    {
        $category = ResourceCategory::tryFrom((string) $request->query('category'));

        return view('public.resources.index', [
            'resources' => LibraryItem::visibleTo($request->user())
                ->when($category, fn ($query) => $query->where('category', $category))
                ->with(['media', 'event', 'group'])
                ->latest('approved_at')
                ->latest('id')
                ->paginate(24)
                ->withQueryString(),
            'categories' => ResourceCategory::cases(),
            'category' => $category,
            'hasHidden' => ! LibraryItem::seesMembersOnly($request->user())
                && LibraryItem::approved()->where('is_public', false)->exists(),
        ]);
    }

    /** The page to talk about one item. */
    public function show(Request $request, LibraryItem $resource): View
    {
        abort_unless($resource->isApproved() && $resource->isVisibleTo($request->user()), 404);

        return view('public.resources.show', ['resource' => $resource]);
    }

    /** Not found rather than forbidden, so a guest learns nothing about hidden files. */
    public function file(Request $request, LibraryItem $resource): StreamedResponse
    {
        abort_unless($resource->isVisibleTo($request->user()), 404);

        $file = $resource->file() ?? abort(404);
        $name = (Str::slug($resource->title) ?: 'resource').'.'.$file->extension;

        return Storage::disk($file->disk)->response(
            $file->getPathRelativeToRoot(),
            $name,
            [
                'Content-Type' => $file->mime_type,
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' => 'private, no-store',
            ],
            in_array($file->mime_type, self::INLINE_TYPES, true) ? 'inline' : 'attachment',
        );
    }
}
