<?php

namespace App\Support;

use Illuminate\Support\HtmlString;

/**
 * Text written by people, for a MailMessage line. Email lines are Markdown,
 * so raw text could turn into headings or disguised links. Inside an HTML
 * block without blank lines it is left as it is.
 */
class MailText
{
    /** Rich text from an editor, with anything unsafe removed. */
    public static function html(?string $html): HtmlString
    {
        return self::block(str((string) $html)->sanitizeHtml()->toString());
    }

    /** Plain text, keeping its line breaks. */
    public static function plain(?string $text): HtmlString
    {
        return self::block('<p>'.nl2br(e(trim((string) $text)), false).'</p>');
    }

    private static function block(string $html): HtmlString
    {
        return new HtmlString('<div>'.preg_replace('/\R\s*/', ' ', $html).'</div>');
    }
}
