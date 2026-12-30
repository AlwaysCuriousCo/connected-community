<?php

namespace App\Support;

use Illuminate\Support\HtmlString;

/**
 * Plain text a member typed, safe to print, with links and mentions marked.
 */
class MemberText
{
    /**
     * @param  array<int, array{id: int, name: string}>  $mentions
     */
    public static function html(string $text, array $mentions = []): HtmlString
    {
        $html = preg_replace(
            '~https?://[^\s<]+[^\s<.,;:!?)\'"]~',
            '<a href="$0" rel="nofollow ugc noopener" target="_blank" class="underline">$0</a>',
            e($text),
        );

        foreach ($mentions as $mention) {
            $html = str_replace('@'.e($mention['name']), '<strong>@'.e($mention['name']).'</strong>', $html);
        }

        return new HtmlString(nl2br($html, false));
    }
}
