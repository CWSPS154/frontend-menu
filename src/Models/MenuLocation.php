<?php

/*
 * Copyright CWSPS154. All rights reserved.
 * @auth CWSPS154
 * @link  https://github.com/CWSPS154
 */

namespace CWSPS154\FrontendMenu\Models;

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
