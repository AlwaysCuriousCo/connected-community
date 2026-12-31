<?php

namespace App\Support;

use App\Enums\Feature;
use App\Enums\TaxonomySubject;
use App\Models\Event;
use App\Models\Page;
use App\Models\Post;
use App\Models\Setting;
use App\Models\Taxonomy;
use App\Models\Term;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Route;

/**
 * The public site's main menu, arranged by community managers under
 * Community > Site menu. Until they save one, it is the built-in sections
 * followed by the pages with show_in_nav. The desktop and mobile menus both
 * read items().
 *
 * @phpstan-type StoredLink array{type: string, label?: string|null, route?: string, page_id?: int|string, term_id?: int|string, taxonomy_id?: int|string, url?: string, guests_only?: bool}
 * @phpstan-type Link array{label: string, url: string, current: bool, section?: bool, navigate: bool}
 */
class Navigation
{
    private const SETTING = 'navigation';

    /** Built-in sections by route name. One without a route yet is left out. */
    private const SECTIONS = [
        'events.index' => 'Events',
        'events.past' => 'Past events',
        'news.index' => 'News',
        'resources.index' => 'Resources',
        'posts.index' => 'Posts',
        'exchange.index' => 'Exchange board',
        'groups.index' => 'Groups',
    ];

    /** Sections with a switch, and for members only: nobody else is sent to a closed door. */
    private const MEMBER_SECTIONS = ['posts.index' => Feature::Posts, 'exchange.index' => Feature::Exchange, 'groups.index' => Feature::Groups];

    /** The sections in the menu of a site that has not arranged its own. */
    private const DEFAULT_SECTIONS = ['events.index', 'news.index', 'resources.index', 'posts.index', 'exchange.index', 'groups.index'];

    /**
     * @return array<string, string>
     */
    public static function sections(): array
    {
        return array_filter(self::SECTIONS, fn (string $name): bool => Route::has($name), ARRAY_FILTER_USE_KEY);
    }

    /** Why somebody who picks this section may not see it in the menu. */
    public static function memberSectionNote(?string $route): ?string
    {
        $feature = self::MEMBER_SECTIONS[$route] ?? null;

        return $feature ? "Only members see it, while {$feature->getLabel()} is switched on in the Admin panel." : null;
    }

    public static function isCustomised(): bool
    {
        return filled(Setting::get(self::SETTING));
    }

    /**
     * The menu as it is edited: the saved one, or the default in the same shape.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function stored(): array
    {
        return self::isCustomised() ? Setting::get(self::SETTING) : self::defaults();
    }

    /**
     * An empty menu brings the default back.
     *
     * @param  array<int, array<string, mixed>>  $items
     */
    public static function save(array $items): void
    {
        Setting::set(self::SETTING, array_values(array_map(
            fn (array $item): array => [...$item, 'children' => array_values($item['children'] ?? [])],
            $items,
        )));
    }

    /** Whether the menu links to this page, published or not. */
    public static function includes(Page $page): bool
    {
        return self::isCustomised()
            ? in_array($page->getKey(), self::ids(self::stored(), 'page_id'), true)
            : $page->show_in_nav;
    }

    /**
     * What this visitor sees. Links to unpublished or deleted things are left
     * out. An item with children opens a dropdown, and its own link is the
     * first one in it. The dropdown stays when only that link is left out.
     *
     * @return Collection<int, array{label: string, url: string, current: bool, section: bool, navigate: bool, children: array<int, Link>}>
     */
    public static function items(): Collection
    {
        $stored = self::stored();

        $pages = Page::query()->published()->findMany(self::ids($stored, 'page_id'), ['id', 'title', 'slug'])->keyBy('id');
        $terms = Term::query()->with('taxonomy')->findMany(self::ids($stored, 'term_id'))->keyBy('id');
        $taxonomies = Taxonomy::query()->findMany(self::ids($stored, 'taxonomy_id'))->keyBy('id');

        $items = collect($stored)
            ->map(function (array $item) use ($pages, $terms, $taxonomies): ?array {
                if (self::isHidden($item)) {
                    return null;
                }

                $link = self::link($item, $pages, $terms, $taxonomies);

                $children = $item['type'] === 'taxonomy'
                    ? ($link ? self::termLinks($taxonomies->get($item['taxonomy_id'])) : collect())
                    : collect($item['children'] ?? [])->map(fn (array $child): ?array => self::link($child, $pages, $terms, $taxonomies))->filter();

                if ($link === null && $children->isEmpty()) {
                    return null;
                }

                if ($link && $children->isNotEmpty()) {
                    $children->prepend($link['url'] === route('events.index') ? [...$link, 'label' => 'All events'] : $link);
                }

                $children = self::markClosest($children);

                // The title of an unpublished page is not public.
                $link ??= ['label' => ($item['label'] ?? null) ?: 'More', 'url' => '', 'current' => false, 'navigate' => false];

                return [
                    ...$link,
                    'current' => $link['current'] || $children->contains('current', true),
                    'section' => ! self::isExactlyCurrent($link) && ! $children->contains(self::isExactlyCurrent(...)),
                    'children' => $children->values()->all(),
                ];
            })
            ->filter();

        return self::markClosest($items)->values();
    }

    /**
     * A section's link is current on everything in it. Where a neighbour
     * matches the address itself, such as Past events, only that one is.
     *
     * @param  Collection<int, Link>  $links
     * @return Collection<int, Link>
     */
    private static function markClosest(Collection $links): Collection
    {
        return $links->contains(self::isExactlyCurrent(...))
            ? $links->map(fn (array $link): array => [...$link, 'current' => self::isExactlyCurrent($link)])
            : $links;
    }

    /**
     * @param  Link  $link
     */
    private static function isExactlyCurrent(array $link): bool
    {
        return $link['current'] && ! ($link['section'] ?? false);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private static function defaults(): array
    {
        $sections = collect(self::sections())
            ->only(self::DEFAULT_SECTIONS)
            ->reject(fn (string $label, string $name): bool => ! (self::MEMBER_SECTIONS[$name] ?? null)?->enabled() && isset(self::MEMBER_SECTIONS[$name]))
            ->map(fn (string $label, string $name): array => ['type' => 'route', 'label' => $label, 'route' => $name, 'guests_only' => false, 'children' => []])
            ->values();

        $pages = Page::query()
            ->inNavigation()
            ->get(['id', 'nav_guests_only'])
            ->map(fn (Page $page): array => ['type' => 'page', 'label' => null, 'page_id' => $page->id, 'guests_only' => $page->nav_guests_only, 'children' => []]);

        return $sections->concat($pages)->all();
    }

    /**
     * @param  StoredLink  $item
     */
    private static function isHidden(array $item): bool
    {
        return ($item['guests_only'] ?? false) && auth()->check();
    }

    /**
     * @param  StoredLink  $item
     * @param  EloquentCollection<int, Page>  $pages
     * @param  EloquentCollection<int, Term>  $terms
     * @param  EloquentCollection<int, Taxonomy>  $taxonomies
     * @return Link|null
     */
    private static function link(array $item, EloquentCollection $pages, EloquentCollection $terms, EloquentCollection $taxonomies): ?array
    {
        if (self::isHidden($item)) {
            return null;
        }

        $link = match ($item['type']) {
            'route' => self::sectionLink($item['route']),
            'page' => self::pageLink($pages->get($item['page_id'])),
            'term' => self::termLink($terms->get($item['term_id'])),
            'taxonomy' => self::taxonomyLink($taxonomies->get($item['taxonomy_id'])),
            'url' => [
                'label' => $item['url'],
                'url' => $item['url'],
                'current' => url($item['url']) === (str_contains($item['url'], '?') ? request()->fullUrl() : request()->url()),
                // It can lead to another site or a panel, which need a full page load.
                'navigate' => false,
            ],
            default => null,
        };

        return $link && filled($item['label'] ?? null) ? [...$link, 'label' => $item['label']] : $link;
    }

    /**
     * @return Link|null
     */
    private static function sectionLink(string $name): ?array
    {
        $label = self::sections()[$name] ?? null;

        $feature = self::MEMBER_SECTIONS[$name] ?? null;

        if ($feature && ! ($feature->enabled() && auth()->user()?->canTakePart())) {
            return null;
        }

        return $label === null ? null : [
            'label' => $label,
            'url' => route($name),
            // An index stands for its whole section.
            'current' => self::currentSection() === str($name)->beforeLast('.index')->toString() || request()->routeIs($name),
            'section' => str_ends_with($name, '.index'),
            'navigate' => true,
        ];
    }

    /** The first part of the route's name, but something on the exchange board belongs there and not under Posts. */
    private static function currentSection(): string
    {
        $post = request()->route('post');

        return $post instanceof Post && $post->type->is_exchange ? 'exchange' : str((string) request()->route()?->getName())->before('.')->toString();
    }

    /**
     * @return Link|null
     */
    private static function pageLink(?Page $page): ?array
    {
        $current = request()->route('page');

        return $page ? [
            'label' => $page->title,
            'url' => $page->url(),
            'current' => $current instanceof Page && $page->is($current),
            'navigate' => true,
        ] : null;
    }

    /**
     * @return Link|null
     */
    private static function termLink(?Term $term): ?array
    {
        return $term && self::filtersEvents($term->taxonomy) ? [
            'label' => $term->name,
            'url' => route('events.index', [$term->taxonomy->slug => $term->slug]),
            'current' => request()->routeIs('events.index') && request()->query($term->taxonomy->slug) === $term->slug,
            'navigate' => true,
        ] : null;
    }

    /**
     * @return Link|null
     */
    private static function taxonomyLink(?Taxonomy $taxonomy): ?array
    {
        return $taxonomy && self::filtersEvents($taxonomy)
            ? [...self::sectionLink('events.index'), 'label' => $taxonomy->name]
            : null;
    }

    /**
     * @return Collection<int, Link>
     */
    private static function termLinks(Taxonomy $taxonomy): Collection
    {
        return $taxonomy->termsToFilter(Event::published()->upcoming())
            ->toBase()
            ->map(fn (Term $term): array => self::termLink($term->setRelation('taxonomy', $taxonomy)));
    }

    /** The events page ignores any other taxonomy in its address. */
    private static function filtersEvents(Taxonomy $taxonomy): bool
    {
        return $taxonomy->applies_to === TaxonomySubject::Events && $taxonomy->show_in_filters;
    }

    /**
     * @param  array<int, array<string, mixed>>  $stored
     * @return array<int, int>
     */
    private static function ids(array $stored, string $field): array
    {
        return collect($stored)
            ->flatMap(fn (array $item): array => [$item, ...($item['children'] ?? [])])
            ->pluck($field)
            ->filter()
            ->map(fn (int|string $id): int => (int) $id)
            ->all();
    }
}
