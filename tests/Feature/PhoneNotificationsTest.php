<?php

namespace Tests\Feature;

use App\Enums\Delivery;
use App\Enums\Feature;
use App\Enums\NotificationTopic;
use App\Models\Event;
use App\Models\Group;
use App\Models\PushSubscription;
use App\Models\User;
use App\Notifications\GroupJoined;
use App\Support\WebPush;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class PhoneNotificationsTest extends TestCase
{
    use RefreshDatabase;

    /** From the example in RFC 8291, section 5 and appendix A. */
    private const BROWSER_KEY = 'BCVxsr7N_eNgVRqvHtD0zTZsEc6-VV-JvLexhqUzORcxaOzi6-AYWXvTBHm4bjyPjs7Vd8pZGH6SRpkNtoIAiw4';

    private const BROWSER_AUTH = 'BTBZMqHH6r4Tts7J_aSIgg';

    protected function setUp(): void
    {
        parent::setUp();

        config(['community.membership' => 'account']);
        array_map(fn (Feature $feature) => $feature->switch(true), [Feature::PhoneNotifications, Feature::Conversations, Feature::Groups]);
    }

    public function test_messages_are_encrypted_the_way_browsers_expect(): void
    {
        $private = 'yfWPiYE-n46HLnH0KqZOF1fJJU3MYrct3AELtAQ-oRw';
        $public = 'BP4z9KsN6nGRTbVYI_c7VJSPQTBtkgcy27mlmlMoZIIgDll6e3vCYLocInmYWAmS6TlzAC8wEqKK6PBru3jl7A8';
        $key = openssl_pkey_get_private(WebPush::pem('EC PRIVATE KEY', hex2bin('30770201010420').WebPush::decode($private).hex2bin('a00a06082a8648ce3d030107a144034200').WebPush::decode($public)));

        $encrypted = WebPush::encrypt(
            'When I grow up, I want to be a watermelon',
            new PushSubscription(['public_key' => self::BROWSER_KEY, 'auth_token' => self::BROWSER_AUTH]),
            $key,
            WebPush::decode('DGv6ra1nlYgDCS1FRnbzlw'),
        );

        $this->assertSame('DGv6ra1nlYgDCS1FRnbzlwAAEABBBP4z9KsN6nGRTbVYI_c7VJSPQTBtkgcy27mlmlMoZIIgDll6e3vCYLocInmYWAmS6TlzAC8wEqKK6PBru3jl7A_yl95bQpu6cVPTpK4Mqgkf1CXztLVBSt2Ks3oZwbuwXPXLWyouBWLVWGNWQexSgSxsj_Qulcy4a-fN', WebPush::encode($encrypted));
    }

    public function test_a_member_switches_it_on_and_hears_there(): void
    {
        Http::fake();
        $member = User::factory()->create();
        $this->subscribe($member)->assertNoContent();
        $group = Group::factory()->create();

        $member->chooseDelivery(NotificationTopic::Groups, Delivery::Phone);
        $group->welcomeIn($member);

        $this->assertCount(0, Mail::getSymfonyTransport()->messages());
        Http::assertSentCount(1);
        Http::assertSent(function (Request $request): bool {
            [, $token, $key] = preg_match('/\Avapid t=(\S+), k=(\S+)\z/', $request->header('Authorization')[0], $match) ? $match : [null, '', ''];
            [$head, $claims, $signature] = explode('.', $token);

            return $request->url() === 'https://fcm.googleapis.com/fcm/send/abc'
                && $key === WebPush::publicKey()
                && json_decode(WebPush::decode($claims))->aud === 'https://fcm.googleapis.com'
                && $this->isSignedBy($key, "{$head}.{$claims}", WebPush::decode($signature));
        });

        // Their only phone is gone, so the email comes back.
        Http::swap(new Factory);
        Http::fake(['*' => Http::response('', 410)]);
        $member->notify(new GroupJoined($group));
        $this->assertSame(0, $member->pushSubscriptions()->count());
        $member->notify(new GroupJoined($group));
        $this->assertCount(1, Mail::getSymfonyTransport()->messages());
    }

    public function test_event_changes_show_on_the_phone_and_signing_up_does_not(): void
    {
        Http::fake();
        $member = User::factory()->create();
        $this->subscribe($member);
        $event = Event::factory()->create(['starts_at' => now()->addWeek()]);
        $event->register($member);
        Http::assertNothingSent();

        $event->update(['starts_at' => now()->addDays(8)]);
        $event->cancel();
        Http::assertSentCount(2);
        $this->assertCount(3, Mail::getSymfonyTransport()->messages());
    }

    public function test_only_real_browser_services_and_one_owner_for_each_device(): void
    {
        [$first, $second] = User::factory()->count(2)->create();
        $this->subscribe($first, 'https://internal.example.com/hook')->assertUnprocessable();
        $this->subscribe($first, 'https://fcm.googleapis.com.example.com/x')->assertUnprocessable();
        $this->subscribe($first)->assertNoContent();
        $this->subscribe($second)->assertNoContent();
        $this->assertSame([$second->id], PushSubscription::query()->pluck('user_id')->all());

        // The next page after signing out tells the browser to stop.
        $this->actingAs($second)->post(route('filament.member.auth.logout'))->assertCookie('push_signed_out');
        $this->withCookie('push_signed_out', '1')->get(route('home'))->assertSee('unsubscribe()', false)->assertCookieExpired('push_signed_out');
        $this->deleteJson(route('push.destroy'), ['endpoint' => 'https://fcm.googleapis.com/fcm/send/abc'])->assertNoContent();
        $this->assertSame(0, PushSubscription::query()->count());
    }

    private function subscribe(User $user, string $endpoint = 'https://fcm.googleapis.com/fcm/send/abc')
    {
        // The page shows the key before a browser can subscribe with it.
        WebPush::publicKey();

        return $this->actingAs($user)->postJson(route('push.store'), ['endpoint' => $endpoint, 'keys' => ['p256dh' => self::BROWSER_KEY, 'auth' => self::BROWSER_AUTH]]);
    }

    private function isSignedBy(string $publicKey, string $text, string $signature): bool
    {
        $number = fn (string $bytes): string => ($bytes = ltrim($bytes, "\0")) !== '' && ord($bytes[0]) > 127 ? "\0{$bytes}" : $bytes;
        [$r, $s] = array_map($number, str_split($signature, 32));
        $der = "\x02".chr(strlen($r)).$r."\x02".chr(strlen($s)).$s;

        return openssl_verify($text, "\x30".chr(strlen($der)).$der, WebPush::pem('PUBLIC KEY', hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200').WebPush::decode($publicKey)), OPENSSL_ALGO_SHA256) === 1;
    }
}
