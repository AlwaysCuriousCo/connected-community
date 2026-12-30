<?php

namespace App\Models;

use App\Enums\LocationDetail;
use Database\Factories\LocationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * Where events happen. A public location has its own page listing its
 * upcoming events. A private one only appears on its events, to people who
 * pass Event::locationVisibleTo(). The notes never leave the panel.
 */
#[Fillable(['name', 'slug', 'address', 'description', 'links', 'contact_phone', 'contact_email', 'notes', 'is_public', 'public_details'])]
class Location extends Model
{
    /** @use HasFactory<LocationFactory> */
    use HasFactory;

    protected $attributes = ['is_public' => false];

    protected function casts(): array
    {
        return [
            'links' => 'array',
            'is_public' => 'boolean',
            'public_details' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $location): void {
            if (blank($location->slug)) {
                $location->slug = $location->uniqueSlug();
            }
        });
    }

    /** From the name, suffixed -2, -3… when another location already has it. */
    private function uniqueSlug(): string
    {
        $base = mb_substr(Str::slug($this->name), 0, 240) ?: 'location';
        $slug = $base;

        for ($i = 2; static::query()->whereKeyNot($this->getKey())->where('slug', $slug)->exists(); $i++) {
            $slug = "{$base}-{$i}";
        }

        return $slug;
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /**
     * Opens the address in the visitor's map app or browser.
     */
    public function mapUrl(): ?string
    {
        return filled($this->address)
            ? 'https://www.google.com/maps/search/?'.http_build_query(['api' => 1, 'query' => $this->address])
            : null;
    }

    /** Whether the public page shows this: it was filled in and chosen. */
    public function showsPublicly(LocationDetail $detail): bool
    {
        return filled($this->getAttribute($detail->value))
            && in_array($detail->value, $this->public_details ?? [], true);
    }

    /**
     * People who run this location and its events without being community
     * managers. See User::managesLocation().
     *
     * @return BelongsToMany<User, $this>
     */
    public function managers(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withTimestamps();
    }

    /**
     * @return HasMany<Event, $this>
     */
    public function events(): HasMany
    {
        return $this->hasMany(Event::class);
    }
}
