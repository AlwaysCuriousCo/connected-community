<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

/**
 * A choice staff make in the admin panel, as opposed to config/community.php,
 * which is set per deployment. All settings are cached together, because
 * most pages read several.
 */
#[Fillable(['key', 'value'])]
class Setting extends Model
{
    private const CACHE_KEY = 'settings';

    protected $primaryKey = 'key';

    protected $keyType = 'string';

    public $incrementing = false;

    protected function casts(): array
    {
        return ['value' => 'json'];
    }

    protected static function booted(): void
    {
        static::saved(fn () => Cache::memo()->forget(self::CACHE_KEY));
        static::deleted(fn () => Cache::memo()->forget(self::CACHE_KEY));
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        return self::stored()[$key] ?? $default;
    }

    public static function set(string $key, mixed $value): void
    {
        static::query()->updateOrCreate(['key' => $key], ['value' => $value]);
    }

    /**
     * Plain values rather than models, so a cached copy survives a deployment.
     *
     * @return array<string, mixed>
     */
    private static function stored(): array
    {
        return Cache::memo()->rememberForever(
            self::CACHE_KEY,
            fn (): array => static::query()->get()->pluck('value', 'key')->all(),
        );
    }
}
