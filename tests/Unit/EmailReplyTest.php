<?php

namespace Tests\Unit;

use App\Support\EmailReply;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class EmailReplyTest extends TestCase
{
    /**
     * @return array<string, array{0: ?string, 1: ?string}>
     */
    public static function replies(): array
    {
        return [
            'gmail, wrapped' => ["Yes, bring clamps.\n\nOn Tue, Jan 5, 2027 at 9:00 AM The Guild\n<hello@example.org> wrote:\n\n> Hi,\n> Do we need clamps?", null],
            'gmail, wrapped before the last word' => ["Yes, bring clamps.\n\nOn Tue, Jan 5, 2027 at 9:00 AM The Guild <hello@example.org>\nwrote:\n\nDo we need clamps?", null],
            'apple mail' => ["Yes, bring clamps.\n\nSent from my iPhone\n\n> On Jan 5, 2027, at 9:00 AM, The Guild <hello@example.org> wrote:\n> \n> Hi", null],
            'outlook' => ["Yes, bring clamps.\r\n\r\n________________________________\r\nFrom: The Guild <hello@example.org>\r\nSent: Tuesday", null],
            'another language' => ["Yes, bring clamps.\n\nAm Di., 5. Jan. 2027 schrieb Gilde <hello@example.org>:\n\n> Hallo", null],
            'signature' => ["Yes, bring clamps.\n\n-- \nPat\n555 0100", null],
            'only html' => [null, '<html><head><style>p{}</style></head><body><p>Yes, bring clamps.</p><div class="gmail_quote">On Tuesday they wrote<blockquote>Hi</blockquote></div></body></html>'],
            'quoted without any sign' => ["Yes, bring clamps.\n\nSam wrote: Do we?\nReply to this email to answer everyone in the conversation", null],
        ];
    }

    #[DataProvider('replies')]
    public function test_only_what_they_typed_is_kept(?string $text, ?string $html): void
    {
        $this->assertStringStartsWith('Yes, bring clamps.', EmailReply::text($text, $html));
        $this->assertLessThan(40, strlen(EmailReply::text($text, $html)));
    }

    public function test_ordinary_text_is_not_cut(): void
    {
        $text = "On Sunday I wrote a list:\n- clamps\n- glue\n\nOn Monday the 4th Sam wrote:\nBring 12 clamps.\n\n> Do we need glue?\nYes.\n\nFrom: the shop, to: the hall.";

        $this->assertSame($text, EmailReply::text($text, null));
    }
}
