<?php

namespace App\Support;

use App\Models\Page;
use Illuminate\Support\Arr;

/**
 * The sample text new page blocks start with, so a page's layout shows
 * before its content is written. Only people who can edit the page see it:
 * text still equal to its sample is left out for visitors, and so is a block
 * or row that cannot stand without it. Blocks missing an upload or a video
 * address show a placeholder to editors in the same way (see
 * components/block-placeholder).
 *
 * Changing a sample here makes copies already saved on pages count as
 * written content.
 */
class SampleContent
{
    private const TEXT = '<p>This is sample text. Replace it with your own words.</p>';

    /** Distinct from a bare "#", which people may have typed on purpose. */
    private const BUTTONS = ['label' => 'Sample button', 'url' => '#sample-link'];

    /** Samples by block type and field. A nested list describes each row of a repeater. */
    public const FIELDS = [
        'hero' => [
            'eyebrow' => 'Sample label',
            'title' => 'Sample hero title',
            'subtitle' => 'This is a sample subtitle. Say in a sentence or two what this page is about.',
            'buttons' => self::BUTTONS,
        ],
        'heading' => ['eyebrow' => 'Sample label', 'text' => 'Sample heading'],
        'text' => ['content' => '<p>This is sample text. Replace it with your own words. It runs to a few sentences so you can see how a paragraph fills the width of the page.</p><p>A second sample paragraph shows the space between paragraphs.</p>'],
        'image' => ['caption' => 'Sample caption'],
        'gallery' => ['items' => ['caption' => 'Sample caption']],
        'buttons' => ['buttons' => self::BUTTONS],
        'cta' => [
            'eyebrow' => 'Sample label',
            'heading' => 'Sample call to action',
            'text' => 'This is sample text. Say why someone should press the button.',
            'buttons' => self::BUTTONS,
        ],
        'video' => ['caption' => 'Sample caption'],
        'quote' => [
            'quote' => 'This is a sample quote. Replace it with something worth repeating.',
            'cite_name' => 'Sample name',
            'cite_role' => 'Sample role',
        ],
        'callout' => ['title' => 'Sample callout', 'content' => self::TEXT],
        'accordion' => ['items' => ['question' => 'Sample question?', 'answer' => self::TEXT]],
        'tabs' => ['tabs' => ['label' => 'Sample tab', 'content' => self::TEXT]],
        'show_more' => ['content' => '<p>This is sample text. Text past the collapsed height stays hidden until someone presses the button below.</p>'
            .'<p>Second sample paragraph.</p><p>Third sample paragraph.</p><p>Fourth sample paragraph.</p><p>Fifth sample paragraph.</p><p>Sixth sample paragraph.</p>'
            .'<p>Seventh sample paragraph.</p><p>Eighth sample paragraph.</p><p>Ninth sample paragraph.</p><p>Tenth sample paragraph.</p>'],
        'testimonials' => [
            'heading' => 'Sample heading',
            'quotes' => ['quote' => 'This is a sample testimonial. Replace it with a real one.', 'name' => 'Sample name', 'role' => 'Sample role'],
        ],
        'stats' => ['heading' => 'Sample heading', 'items' => ['label' => 'Sample stat', 'value' => '00']],
        'modal' => ['trigger' => 'Sample button', 'title' => 'Sample popup title', 'content' => self::TEXT],
        'cards' => [
            'heading' => 'Sample heading',
            'cards' => [
                'chip' => 'Sample label',
                'heading' => 'Sample card',
                'description' => 'This is sample text. Describe the card in a sentence or two.',
                'cta_label' => 'Sample link',
                'cta_url' => '#sample-link',
            ],
        ],
    ];

    /** Fields a block or row cannot be shown without. */
    private const REQUIRED = [
        'hero' => ['title'],
        'heading' => ['text'],
        'text' => ['content'],
        'buttons' => ['buttons'],
        'cta' => ['heading'],
        'quote' => ['quote'],
        'callout' => ['content'],
        'accordion' => ['items'],
        'tabs' => ['tabs'],
        'show_more' => ['content'],
        'testimonials' => ['quotes'],
        'stats' => ['items'],
        'modal' => ['trigger', 'content'],
        'cards' => ['cards'],
        'hero.buttons' => ['label', 'url'],
        'cta.buttons' => ['label', 'url'],
        'buttons.buttons' => ['label', 'url'],
        'accordion.items' => ['question', 'answer'],
        'tabs.tabs' => ['label', 'content'],
        'testimonials.quotes' => ['quote', 'name'],
        'stats.items' => ['label', 'value'],
        'cards.cards' => ['heading'],
    ];

    /** The sample for a field, such as "hero.title" or "hero.buttons.label". */
    public static function for(string $field): string
    {
        return Arr::get(self::FIELDS, $field);
    }

    /**
     * Whether any of the block's own text is still sample text. Sections have
     * none of their own; ask about the blocks inside them.
     *
     * @param  array{type: string, data?: array<string, mixed>}  $block
     */
    public static function isIn(array $block): bool
    {
        $data = $block['data'] ?? [];

        return self::strip($data, $block['type'], self::FIELDS[$block['type']] ?? []) !== $data;
    }

    /**
     * The blocks as visitors get them. A section goes too when nothing inside
     * it is left to show.
     *
     * @param  array<int, array{type: string, data?: array<string, mixed>}>  $blocks
     * @return array<int, array{type: string, data?: array<string, mixed>}>
     */
    public static function without(array $blocks, Page $page): array
    {
        $kept = [];

        foreach ($blocks as $block) {
            $data = $block['data'] ?? [];

            if ($block['type'] === 'section') {
                $before = $after = 0;

                foreach ($data['columns'] ?? [] as $index => $column) {
                    $inside = $column['data']['blocks'] ?? [];
                    $shown = self::without($inside, $page);
                    $data['columns'][$index]['data']['blocks'] = $shown;
                    $before += count($inside);
                    $after += count($shown);
                }

                $data = $before > 0 && $after === 0 ? null : $data;
            } else {
                $data = self::isMissingMedia($block['type'], $data, $page) ? null : self::strip($data, $block['type'], self::FIELDS[$block['type']] ?? []);
            }

            if ($data !== null) {
                $kept[] = [...$block, 'data' => $data];
            }
        }

        return $kept;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private static function isMissingMedia(string $type, array $data, Page $page): bool
    {
        return match ($type) {
            'image' => $page->blockMedia((string) ($data['key'] ?? ''))->isEmpty(),
            'gallery' => collect($data['items'] ?? [])->every(fn (array $row): bool => $page->blockMedia((string) ($row['key'] ?? ''))->isEmpty()),
            'video', 'lottie' => blank($data['url'] ?? null),
            default => false,
        };
    }

    /**
     * Blanks the fields that still hold their sample. Null when a required one does.
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, string|array<string, string>>  $samples
     * @return array<string, mixed>|null
     */
    private static function strip(array $data, string $path, array $samples): ?array
    {
        foreach ($samples as $field => $sample) {
            $value = $data[$field] ?? null;

            if (is_array($sample)) {
                $rows = is_array($value) ? $value : [];
                $stripped = array_map(fn ($row) => is_array($row) ? self::strip($row, "{$path}.{$field}", $sample) : $row, $rows);
                $isSample = $rows !== [] && array_filter($stripped, fn ($row): bool => $row !== null) === [];
                $replacement = array_values(array_filter($stripped, fn ($row): bool => $row !== null));
                $changed = $stripped !== $rows;
            } else {
                $isSample = $changed = is_string($value) && self::normalize($value) === self::normalize($sample);
                $replacement = null;
            }

            if ($isSample && in_array($field, self::REQUIRED[$path] ?? [], true)) {
                return null;
            }

            if ($changed) {
                $data[$field] = $replacement;
            }
        }

        return $data;
    }

    /** The rich text editor may change markup and spacing without anyone editing the words. */
    private static function normalize(string $text): string
    {
        return (string) preg_replace('/\s+/u', '', strip_tags($text));
    }
}
