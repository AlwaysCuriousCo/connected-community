<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\PushSubscription;
use App\Support\Impersonation;
use App\Support\WebPush;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * The site as an app on a phone, and the notifications it shows there.
 */
class PushController extends Controller
{
    private const DEVICES = 10;

    /** What a phone needs to put the site on its home screen. */
    public function manifest(): JsonResponse
    {
        return response()->json([
            'id' => '/',
            'name' => config('app.name'),
            'start_url' => '/',
            'scope' => '/',
            'display' => 'standalone',
            'background_color' => '#ffffff',
            'theme_color' => config('brand.colors.brand')[700],
            'icons' => collect(config('brand.app_icons'))->map(fn (string $path, string $size): array => [
                'src' => asset($path), 'sizes' => $size, 'type' => 'image/png', 'purpose' => 'any maskable',
            ])->values()->all(),
        ], headers: ['Content-Type' => 'application/manifest+json']);
    }

    public function store(Request $request): Response
    {
        // An admin's own phone must not get what is meant for the member.
        abort_if(Impersonation::isActive(), 403);

        $data = $request->validate([
            'endpoint' => ['required', 'string', 'max:2000', fn (string $attribute, string $value, Closure $fail) => WebPush::accepts($value) ?: $fail('We do not know this browser.')],
            'keys.p256dh' => ['required', 'string', fn (string $attribute, string $value, Closure $fail) => preg_match('/\A\x04.{64}\z/s', WebPush::decode($value)) ?: $fail('This key is not valid.')],
            'keys.auth' => ['required', 'string', fn (string $attribute, string $value, Closure $fail) => strlen(WebPush::decode($value)) === 16 ?: $fail('This key is not valid.')],
        ]);

        $user = $request->user();

        // One browser belongs to whoever switched it on last.
        PushSubscription::query()->updateOrCreate(['endpoint_hash' => hash('sha256', $data['endpoint'])], [
            'user_id' => $user->getKey(),
            'endpoint' => $data['endpoint'],
            'public_key' => $data['keys']['p256dh'],
            'auth_token' => $data['keys']['auth'],
        ]);

        $user->pushSubscriptions()->latest('updated_at')->latest('id')->get()->slice(self::DEVICES)->each->delete();

        return response()->noContent();
    }

    public function destroy(Request $request): Response
    {
        $request->user()->pushSubscriptions()->where('endpoint_hash', hash('sha256', $request->string('endpoint')->toString()))->delete();

        return response()->noContent();
    }
}
