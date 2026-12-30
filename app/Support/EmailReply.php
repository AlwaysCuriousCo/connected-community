<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * What somebody typed in a reply, without the email they answered and
 * without their signature. When unsure it keeps text: a stray line is
 * better than losing part of an answer.
 */
class EmailReply
{
    /** Printed in our emails. Everything from here down is ours. */
    public const MARKER = 'Reply to this email to answer everyone';

    private const CUT_AT = [
        '/^-{2,}\s*(original message|forwarded message)\s*-*$/i',
        '/^_{10,}$/',
        '/^-- ?$/',
        '/^(sent from my |sent from outlook|get outlook for )/i',
    ];

    public static function text(?string $text, ?string $html): string
    {
        $lines = preg_split('/\R/u', Str::of(filled($text) ? $text : self::fromHtml((string) $html))->replace("\u{00A0}", ' ')->toString()) ?: [];
        $kept = [];

        foreach ($lines as $index => $line) {
            $line = rtrim($line);

            if (Str::contains($line, self::MARKER) || self::startsOldEmail($lines, $index)) {
                break;
            }

            $kept[] = $line;
        }

        return trim(preg_replace("/\n{3,}/", "\n\n", implode("\n", $kept)));
    }

    /**
     * @param  array<int, string>  $lines
     */
    private static function startsOldEmail(array $lines, int $index): bool
    {
        $line = trim($lines[$index]);

        foreach (self::CUT_AT as $pattern) {
            if (preg_match($pattern, rtrim($lines[$index]))) {
                return true;
            }
        }

        // Outlook puts the old email's headers above it, in any language's own words but always with the address.
        if (preg_match('/^\*?(from|von|de|van|da)\s?:\*?\s.+/i', $line) && Str::contains($line, '@')) {
            return true;
        }

        // "On Tue, Jan 5, 2027 at 9:00 AM Name <address> wrote:", which can wrap. A person writing
        // "On Sunday Sam wrote:" gives no year, time or address.
        $introduction = implode("\n", array_map(trim(...), array_slice($lines, $index, 3)));

        if (preg_match('/\AOn (.{6,300}?)\s+wrote:$/ims', $introduction, $match) && preg_match('/\d{4}|\d:\d\d|@/', $match[1])) {
            return true;
        }

        $next = collect($lines)->slice($index + 1)->map(trim(...))->first(filled(...));

        return ($line !== '' && Str::endsWith($line, ':') && Str::contains($line, '@') && Str::startsWith((string) $next, '>'))
            || (Str::startsWith($line, '>') && collect($lines)->slice($index)->every(fn (string $rest): bool => trim($rest) === '' || Str::startsWith(trim($rest), '>')));
    }

    /** For the few mail apps that send no plain text. */
    private static function fromHtml(string $html): string
    {
        $html = preg_replace([
            '~<(style|script|head|title)\b.*?</\1>~is',
            '~<(div|blockquote)[^>]*(gmail_quote|yahoo_quoted|type="cite"|id="appendonsend").*$~is',
            '~<br\s*/?>|</(p|div|li|h\d|tr)>~i',
        ], ['', '', "\n"], $html);

        return html_entity_decode(strip_tags((string) $html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
}
