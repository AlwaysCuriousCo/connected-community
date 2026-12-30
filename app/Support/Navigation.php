<?php

namespace App\Support;

use App\Enums\Feature;
use App\Models\Page;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Route;

/**
 * The public site's main menu: the built-in sections, then the pages an
 * editor has switched on. The desktop and mobile menus both read this list.
 */
class Navigation
{
    /** Built-in sections by route group. One without an index route yet is left out. */
    private const SECTIONS = ['events' => 'Events', 'news' => 'News', 'resources' => 'Resources'];

    /**
     * @return Collection<int, array{label: string, url: string, current: bool}>
     */
    public static function items(): Collection
    {
        $sections = collect(self::SECTIONS)
            ->filter(fn (string $label, string $name) => Route::has("{$name}.index"))
            ->map(fn (string $label, string $name) => [
                'label' => $label,
                'url' => route("{$name}.index"),
                'current' => request()->routeIs("{$name}.*"),
            ])
            ->values()
            // For members only, so nobody else is sent to a closed door.
            ->when(Feature::Posts->enabled() && auth()->user()?->canTakePart(), fn (Collection $items) => $items->push([
                'label' => 'Posts',
                'url' => route('posts.index'),
                'current' => request()->routeIs('posts.*'),
            ]));

        $current = request()->route('page');

        $pages = Page::query()
            ->inNavigation(guest: auth()->guest())
            ->get(['id', 'title', 'slug'])
            ->map(fn (Page $page) => [
                'label' => $page->title,
                'url' => $page->url(),
                'current' => $current instanceof Page && $page->is($current),
            ]);

        return $sections->concat($pages);
    }
}
