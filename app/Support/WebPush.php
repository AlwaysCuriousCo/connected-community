<?php

namespace App\Support;

use App\Enums\Feature;
use App\Models\PushSubscription;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use OpenSSLAsymmetricKey;
use RuntimeException;
use Throwable;

/**
 * Notifications on phones and computers through the browser's own service.
 * The message is encrypted for that one browser (RFC 8291), and signed so the
 * service knows it is from us (VAPID, RFC 8292). Nothing to set up: the keys
 * are made the first time they are needed.
 */
final class WebPush
{
    private const KEYS_SETTING = 'push.keys';

    /** The services browsers use. We post to nothing else, because the address comes from the visitor. */
    private const SERVICES = ['fcm.googleapis.com', '*.push.services.mozilla.com', '*.push.apple.com', '*.notify.windows.com'];

    /** What comes before the 65 bytes of a P-256 public key in its usual file format. */
    private const PUBLIC_KEY_PREFIX = '3059301306072a8648ce3d020106082a8648ce3d030107034200';

    public static function accepts(string $endpoint): bool
    {
        return parse_url($endpoint, PHP_URL_SCHEME) === 'https'
            && in_array(parse_url($endpoint, PHP_URL_PORT), [null, 443], true)
            && Str::is(self::SERVICES, (string) parse_url($endpoint, PHP_URL_HOST));
    }

    /** What a browser needs to subscribe. */
    public static function publicKey(): string
    {
        return self::keys()['public'];
    }

    /** Never throws: this is an extra beside the bell and the email. */
    public static function send(User $user, string $title, ?string $body, string $url): void
    {
        if (! Feature::PhoneNotifications->enabled()) {
            return;
        }

        // First, because new keys end the subscriptions made with the old ones.
        self::keys();

        $message = json_encode([
            'title' => Str::limit($title, 150),
            'body' => Str::limit((string) $body, 300),
            'url' => $url,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);

        foreach ($user->pushSubscriptions as $subscription) {
            try {
                $response = Http::timeout(10)->withOptions(['allow_redirects' => false])
                    ->withHeaders([
                        'Authorization' => self::authorization($subscription->endpoint),
                        'Content-Encoding' => 'aes128gcm',
                        // A day. After that it is old news.
                        'TTL' => '86400',
                    ])
                    ->withBody(self::encrypt($message, $subscription), 'application/octet-stream')
                    ->post($subscription->endpoint);

                // Switched off in the browser, or the app was removed.
                if (in_array($response->status(), [404, 410], true)) {
                    $subscription->delete();
                }
            } catch (Throwable $exception) {
                report($exception);
            }
        }
    }

    /** The two optional arguments are random, except in the test that follows the example in RFC 8291. */
    public static function encrypt(string $message, PushSubscription $subscription, ?OpenSSLAsymmetricKey $ownKey = null, ?string $salt = null): string
    {
        $ownKey ??= self::newKey();
        $salt ??= random_bytes(16);
        $ownPublic = self::point($ownKey);
        $theirPublic = self::decode($subscription->public_key);

        $theirKey = openssl_pkey_get_public(self::pem('PUBLIC KEY', hex2bin(self::PUBLIC_KEY_PREFIX).$theirPublic));
        $secret = $theirKey === false ? false : openssl_pkey_derive($theirKey, $ownKey, 32);

        if ($secret === false) {
            throw new RuntimeException('This browser gave a key we cannot use.');
        }

        $shared = hash_hkdf('sha256', $secret, 32, "WebPush: info\0".$theirPublic.$ownPublic, self::decode($subscription->auth_token));
        $key = hash_hkdf('sha256', $shared, 16, "Content-Encoding: aes128gcm\0", $salt);
        $nonce = hash_hkdf('sha256', $shared, 12, "Content-Encoding: nonce\0", $salt);
        $tag = '';
        // The byte 2 marks the last, and here only, part.
        $encrypted = openssl_encrypt($message."\x02", 'aes-128-gcm', $key, OPENSSL_RAW_DATA, $nonce, $tag);

        return $salt.pack('N', 4096).chr(strlen($ownPublic)).$ownPublic.$encrypted.$tag;
    }

    private static function authorization(string $endpoint): string
    {
        $keys = self::keys();
        $contact = config('mail.from.address');
        $token = self::encode(json_encode(['typ' => 'JWT', 'alg' => 'ES256'], JSON_THROW_ON_ERROR)).'.'.self::encode(json_encode([
            'aud' => 'https://'.parse_url($endpoint, PHP_URL_HOST),
            'exp' => now()->addHours(12)->getTimestamp(),
            'sub' => "mailto:{$contact}",
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));

        openssl_sign($token, $signature, $keys['private'], OPENSSL_ALGO_SHA256);

        return "vapid t={$token}.".self::encode(self::rawSignature($signature)).", k={$keys['public']}";
    }

    /** OpenSSL wraps the two numbers of a signature. The token wants them bare, 32 bytes each. */
    private static function rawSignature(string $der): string
    {
        $rLength = ord($der[3]);
        $numbers = [substr($der, 4, $rLength), substr($der, 6 + $rLength)];

        return implode('', array_map(fn (string $number): string => str_pad(ltrim($number, "\0"), 32, "\0", STR_PAD_LEFT), $numbers));
    }

    /**
     * @return array{public: string, private: string}
     */
    private static function keys(): array
    {
        return self::storedKeys() ?? Cache::lock('push-keys', 10)->block(5, fn (): array => self::storedKeys() ?? self::makeKeys());
    }

    /**
     * @return array{public: string, private: string}|null
     */
    private static function storedKeys(): ?array
    {
        $keys = Setting::get(self::KEYS_SETTING);

        try {
            return $keys ? ['public' => $keys['public'], 'private' => Crypt::decryptString($keys['private'])] : null;
        } catch (DecryptException) {
            // The app key was replaced, so these are lost.
            return null;
        }
    }

    /**
     * @return array{public: string, private: string}
     */
    private static function makeKeys(): array
    {
        // Subscriptions belong to the key they were made with.
        PushSubscription::query()->delete();

        $key = self::newKey();
        openssl_pkey_export($key, $private);
        $public = self::encode(self::point($key));
        Setting::set(self::KEYS_SETTING, ['public' => $public, 'private' => Crypt::encryptString($private)]);

        return ['public' => $public, 'private' => $private];
    }

    private static function newKey(): OpenSSLAsymmetricKey
    {
        return openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC])
            ?: throw new RuntimeException('OpenSSL could not make a key.');
    }

    /** The public half as the 65 bytes browsers use. */
    private static function point(OpenSSLAsymmetricKey $key): string
    {
        $numbers = openssl_pkey_get_details($key)['ec'];

        return "\x04".str_pad($numbers['x'], 32, "\0", STR_PAD_LEFT).str_pad($numbers['y'], 32, "\0", STR_PAD_LEFT);
    }

    public static function pem(string $label, string $der): string
    {
        return "-----BEGIN {$label}-----\n".chunk_split(base64_encode($der), 64, "\n")."-----END {$label}-----\n";
    }

    public static function encode(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }

    public static function decode(string $text): string
    {
        return (string) base64_decode(strtr($text, '-_', '+/'), true);
    }
}
