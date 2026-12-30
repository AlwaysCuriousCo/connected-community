<?php

namespace App\Support;

use App\Models\Conversation;
use App\Models\User;
use Illuminate\Support\Str;

/**
 * The private address that posts what one person emails to one conversation.
 * It is signed, so nobody can make one up, and lower case throughout, because
 * mail systems may change the case.
 */
class ReplyAddress
{
    /** Off until mail to the reply domain reaches this app. */
    public static function isAvailable(): bool
    {
        return filled(config('services.resend.reply_domain')) && filled(config('services.resend.webhook_secret'));
    }

    public static function for(Conversation $conversation, User $user): string
    {
        $name = "reply-{$conversation->getKey()}-{$user->getKey()}";

        return $name.'-'.self::signature($name).'@'.self::domain();
    }

    /**
     * Who and where a message is for. Null when none of the addresses is ours.
     *
     * @param  array<int, string>  $addresses
     * @return array{conversation: Conversation, user: User}|null
     */
    public static function find(array $addresses): ?array
    {
        foreach ($addresses as $address) {
            $pattern = '/(reply-(\d+)-(\d+))-([0-9a-f]{24})@'.preg_quote(self::domain(), '/').'\b/';

            if (preg_match($pattern, Str::lower($address), $match) && hash_equals(self::signature($match[1]), $match[4])) {
                $conversation = Conversation::query()->find((int) $match[2]);
                $user = User::query()->find((int) $match[3]);

                return $conversation && $user ? ['conversation' => $conversation, 'user' => $user] : null;
            }
        }

        return null;
    }

    private static function domain(): string
    {
        return Str::lower((string) config('services.resend.reply_domain'));
    }

    private static function signature(string $name): string
    {
        return substr(hash_hmac('sha256', $name, (string) config('app.key')), 0, 24);
    }
}
