<?php

/*
 * Copyright CWSPS154. All rights reserved.
 * @auth CWSPS154
 * @link  https://github.com/CWSPS154
 */

namespace CWSPS154\FrontendMenu\Models;

use CWSPS154\FrontendMenu\Support\MenuRepository;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MenuLocation extends Model
{
    protected $fillable = [
        'name', 'key', 'status',
    ];

    protected $casts = [
        'status' => 'boolean',
    ];

    protected static function booted(): void
    {
        // Clear the cached trees under both the old and the new key (a renamed key, a key that was
        // requested before this location existed, a status change).
        static::saved(function (MenuLocation $location): void {
            $repository = app(MenuRepository::class);

            foreach (array_filter(array_unique([$location->key, $location->getOriginal('key')])) as $key) {
                $repository->forget((string) $key);
            }
        });

        static::deleted(fn (MenuLocation $location) => app(MenuRepository::class)->forget((string) $location->key));
    }

    public function menus(): HasMany
    {
        return $this->hasMany(Menu::class);
    }

    /**
     * Key of the location used when none is given (config `default-location`).
     */
    public static function defaultKey(): string
    {
        return (string) config('frontend-menu.default-location', 'header');
    }

    public function isDefault(): bool
    {
        return $this->key === static::defaultKey();
    }
}
