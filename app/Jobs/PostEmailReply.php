<?php

namespace App\Jobs;

use App\Models\Comment;
use App\Models\LibraryItem;
use App\Models\User;
use App\Notifications\ReplyNotPosted;
use App\Support\EmailReply;
use App\Support\ReplyAddress;
use DomainException;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Http\Client\HttpClientException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * Turn an email somebody sent to their reply address into a comment. The
 * webhook only says that it arrived, so the text is fetched here.
 */
class PostEmailReply implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** @var array<int, int> */
    public array $backoff = [30, 120, 600, 3600];

    /** Smaller images are logos in signatures. */
    private const MIN_PHOTO_BYTES = 30_000;

    private const MAX_PHOTO_BYTES = 15_000_000;

    /**
     * @param  array<int, string>  $addresses
     */
    public function __construct(public string $emailId, public array $addresses)
    {
        $this->afterCommit();
    }

    public function uniqueId(): string
    {
        return $this->emailId;
    }

    public function handle(): void
    {
        $target = ReplyAddress::find($this->addresses);

        if ($target === null || Comment::query()->where('inbound_id', $this->emailId)->exists()) {
            return;
        }

        ['conversation' => $conversation, 'user' => $user] = $target;
        $email = $this->resend()->get("emails/receiving/{$this->emailId}")->throw()->json();

        // Out-of-office messages, and mail systems saying ours did not arrive.
        if ($this->isAutomatic($email)) {
            return;
        }

        if (! $this->isFrom($email, $user)) {
            $this->explain($user, 'It came from a different address than the one on your account.');

            return;
        }

        $text = EmailReply::text($email['text'] ?? null, $email['html'] ?? null);

        if (Str::length($text) > Comment::MAX_LENGTH) {
            $this->explain($user, 'It is longer than '.number_format(Comment::MAX_LENGTH).' characters.');

            return;
        }

        // What they wrote matters more than the photos, so do not hold it back for long.
        $photos = $this->photos(skipFailed: $text !== '' && $this->attempts() >= 3);

        if ($text === '' && $photos === []) {
            $this->explain($user, 'We found no text above the email you answered. Please write your answer at the top.');

            return;
        }

        try {
            $conversation->post($user, $text, photos: $photos, inboundId: $this->emailId);
        } catch (DomainException $exception) {
            $this->explain($user, $exception->getMessage());
        } finally {
            array_map(unlink(...), $photos);
        }
    }

    public function failed(): void
    {
        if ($target = ReplyAddress::find($this->addresses)) {
            $this->explain($target['user'], 'Something went wrong on our side. Please answer on the website instead.');
        }
    }

    /**
     * @param  array<string, mixed>  $email
     */
    private function isFrom(array $email, User $user): bool
    {
        preg_match('/<([^<>]+)>\s*$|^([^<>\s]+)$/', trim((string) ($email['from'] ?? '')), $match);

        return Str::lower(($match[1] ?? '') ?: ($match[2] ?? '')) === Str::lower($user->email);
    }

    /**
     * @param  array<string, mixed>  $email
     */
    private function isAutomatic(array $email): bool
    {
        $headers = array_change_key_case((array) ($email['headers'] ?? []));
        $value = fn (string $name): string => Str::lower(is_string($headers[$name] ?? null) ? $headers[$name] : '');

        return ! in_array($value('auto-submitted'), ['', 'no'], true)
            || in_array($value('precedence'), ['bulk', 'junk', 'list', 'auto_reply'], true)
            || $value('x-autoreply') !== ''
            || $value('x-auto-response-suppress') === 'all'
            || $value('return-path') === '<>';
    }

    /**
     * @return array<int, string> paths of downloaded files
     */
    private function photos(bool $skipFailed): array
    {
        if (! LibraryItem::acceptsFiles()) {
            return [];
        }

        $paths = [];

        try {
            $files = $this->resend()->get("emails/receiving/{$this->emailId}/attachments", ['limit' => 100])->throw()->json('data');

            foreach (array_filter($files, $this->mayBePhoto(...)) as $file) {
                if (count($paths) === Comment::MAX_PHOTOS) {
                    break;
                }

                if ($path = $this->download($file['download_url'], $skipFailed)) {
                    $paths[] = $path;
                }
            }
        } catch (HttpClientException $exception) {
            if (! $skipFailed) {
                array_map(unlink(...), $paths);

                throw $exception;
            }
        }

        return $paths;
    }

    /**
     * @param  array<string, mixed>  $file
     */
    private function mayBePhoto(array $file): bool
    {
        $size = (int) ($file['size'] ?? 0);

        return in_array($file['content_type'] ?? null, ['image/jpeg', 'image/png', 'image/webp'], true)
            && $size >= self::MIN_PHOTO_BYTES
            && $size <= self::MAX_PHOTO_BYTES;
    }

    /** Null when it is not a usable photo, or could not be fetched and may be skipped. */
    private function download(string $url, bool $skipFailed): ?string
    {
        try {
            $content = Http::timeout(30)->get($url)->throw()->body();
        } catch (HttpClientException $exception) {
            return $skipFailed ? null : throw $exception;
        }

        $size = @getimagesizefromstring($content);

        if (! $size || max($size[0], $size[1]) > Comment::MAX_PHOTO_PIXELS) {
            return null;
        }

        file_put_contents($path = tempnam(sys_get_temp_dir(), 'reply'), $content);

        return $path;
    }

    private function resend(): PendingRequest
    {
        return Http::baseUrl('https://api.resend.com')->withToken((string) config('services.resend.key'))->acceptJson()->timeout(15);
    }

    /** Silence would leave them thinking everyone read it. At most a few a day, in case two machines answer each other. */
    private function explain(User $user, string $reason): void
    {
        RateLimiter::attempt("reply-not-posted:{$user->getKey()}", 3, fn () => $user->notify(new ReplyNotPosted($reason)), 86400);
    }
}
