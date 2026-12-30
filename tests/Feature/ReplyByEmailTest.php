<?php

namespace Tests\Feature;

use App\Enums\Feature;
use App\Jobs\PostEmailReply;
use App\Models\Comment;
use App\Models\Conversation;
use App\Models\Event;
use App\Models\User;
use App\Notifications\CommentPosted;
use App\Notifications\ReplyNotPosted;
use App\Support\ReplyAddress;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class ReplyByEmailTest extends TestCase
{
    use RefreshDatabase;

    private User $member;

    private Conversation $conversation;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'community.membership' => 'account',
            'services.resend.key' => 're_test',
            'services.resend.reply_domain' => 'Reply.Example.org',
            'services.resend.webhook_secret' => 'whsec_'.base64_encode('secret'),
        ]);
        Feature::Conversations->switch(true);
        Feature::HoldFirstPosts->switch(false);
        Notification::fake();
        Http::preventStrayRequests();

        $this->member = User::factory()->create(['email' => 'pat@example.com']);
        $this->conversation = Conversation::about(Event::factory()->create());
    }

    public function test_a_reply_becomes_one_comment_with_its_photo(): void
    {
        Storage::fake('local');
        config(['filesystems.resources' => 'local']);
        $photo = UploadedFile::fake()->image('bench.jpg', 800, 600)->getContent();
        $this->fakeEmail(['text' => "I will bring clamps.\n\nOn Tue, Jan 5, 2027 at 9:00 AM Guild <a@example.org> wrote:\n> Hi"], [
            ['content_type' => 'image/jpeg', 'size' => 200_000, 'download_url' => 'https://files.example.com/1'],
            ['content_type' => 'image/png', 'size' => 2_000, 'download_url' => 'https://files.example.com/logo'],
        ], $photo);

        $address = ReplyAddress::for($this->conversation, $this->member);
        $this->deliver(strtoupper($address))->assertNoContent();
        $this->deliver($address)->assertNoContent();

        $comment = Comment::query()->sole();
        $this->assertSame('I will bring clamps.', $comment->body);
        $this->assertTrue($comment->isBy($this->member));
        $this->assertCount(1, $comment->getMedia('photos'));
    }

    public function test_the_email_carries_an_address_that_only_works_for_its_reader(): void
    {
        $comment = $this->conversation->post(User::factory()->create(), 'Clamps?');
        $address = (new CommentPosted($comment))->toMail($this->member)->replyTo[0][0];
        $other = User::factory()->create();

        $this->assertTrue(ReplyAddress::find([$address])['user']->is($this->member));
        $this->assertNull(ReplyAddress::find([str_replace("-{$this->member->id}-", "-{$other->id}-", $address)]));
    }

    public function test_a_forwarded_address_does_not_let_someone_else_write(): void
    {
        $this->fakeEmail(['from' => 'Pat <mallory@example.net>', 'text' => 'Buy my watches']);

        $this->deliver(ReplyAddress::for($this->conversation, $this->member));

        $this->assertDatabaseEmpty('comments');
        Notification::assertSentTo($this->member, ReplyNotPosted::class);
    }

    public function test_a_photo_that_cannot_be_fetched_does_not_lose_the_rest(): void
    {
        config(['filesystems.resources' => 'local']);
        Storage::fake('local');
        $file = ['content_type' => 'image/jpeg', 'size' => 200_000];
        Http::fake([
            '*/attachments*' => Http::response(['data' => [[...$file, 'download_url' => 'https://files.example.com/1'], [...$file, 'download_url' => 'https://files.example.com/2']]]),
            'files.example.com/1' => Http::response(UploadedFile::fake()->image('bench.jpg', 800, 600)->getContent()),
            'files.example.com/2' => Http::response(status: 500),
            '*' => Http::response(['from' => 'pat@example.com', 'text' => 'I will bring clamps.']),
        ]);
        $job = (new PostEmailReply('in_1', [ReplyAddress::for($this->conversation, $this->member)]))->withFakeQueueInteractions();

        $this->assertThrows(fn () => $job->handle(), RequestException::class);
        $this->assertDatabaseEmpty('comments');

        $job->job->attempts = 3;
        $job->handle();
        $this->assertSame('I will bring clamps.', Comment::query()->sole()->body);
        $this->assertCount(1, Comment::query()->sole()->getMedia('photos'));
    }

    public function test_out_of_office_messages_are_ignored(): void
    {
        $this->fakeEmail(['text' => 'I am away', 'headers' => ['Auto-Submitted' => 'auto-replied']]);

        $this->deliver(ReplyAddress::for($this->conversation, $this->member));

        $this->assertDatabaseEmpty('comments');
        Notification::assertNothingSent();
    }

    public function test_someone_who_lost_access_is_told_and_unsigned_calls_are_refused(): void
    {
        $this->conversation->subject->update(['published_at' => null]);
        $this->fakeEmail(['text' => 'Hello']);

        $this->deliver(ReplyAddress::for($this->conversation, $this->member));
        $this->assertDatabaseEmpty('comments');
        Notification::assertSentTo($this->member, ReplyNotPosted::class);

        $this->postJson(route('webhooks.resend'), ['type' => 'email.received'])->assertForbidden();
    }

    /**
     * @param  array<string, mixed>  $email
     * @param  array<int, array<string, mixed>>  $attachments
     */
    private function fakeEmail(array $email, array $attachments = [], string $file = ''): void
    {
        Http::fake([
            'api.resend.com/emails/receiving/in_1/attachments?limit=100' => Http::response(['data' => $attachments]),
            'api.resend.com/emails/receiving/in_1' => Http::response(['from' => 'Pat <Pat@example.com>', 'headers' => [], ...$email]),
            'files.example.com/1' => Http::response($file),
        ]);
    }

    private function deliver(string $to): TestResponse
    {
        $body = json_encode(['type' => 'email.received', 'data' => ['email_id' => 'in_1', 'to' => [$to]]]);
        $time = time();
        $signature = base64_encode(hash_hmac('sha256', "msg_1.{$time}.{$body}", 'secret', true));

        return $this->call('POST', route('webhooks.resend'), content: $body, server: [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_SVIX_ID' => 'msg_1',
            'HTTP_SVIX_TIMESTAMP' => (string) $time,
            'HTTP_SVIX_SIGNATURE' => "v1,{$signature}",
        ]);
    }
}
