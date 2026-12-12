<?php

/*
 * Copyright CWSPS154. All rights reserved.
 * @auth CWSPS154
 * @link  https://github.com/CWSPS154
 */

namespace CWSPS154\FrontendMenu\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use SolutionForest\FilamentTree\Concern\ModelTree;
use SolutionForest\FilamentTree\Support\Utils;
use Spatie\Translatable\HasTranslations;

class Menu extends Model
{
    use HasTranslations;
    use ModelTree;

    public const MENU = 'menu';

    public const VIEW_MENU = 'view-menu';

    public const CREATE_MENU = 'create-menu';

    public const EDIT_MENU = 'edit-menu';

    public const DELETE_MENU = 'delete-menu';

    public const LINK_URL = 'url';

    public const LINK_ROUTE = 'route';

    /** @var array<int, string> */
    public array $translatable = ['title', 'url'];

    protected $fillable = [
        'parent_id', 'title', 'order', 'url', 'target', 'status',
        'menu_location_id', 'link_type', 'route_name', 'route_parameters', 'locales',
    ];

    protected $casts = [
        'parent_id' => 'int',
        'target' => 'boolean',
        'status' => 'boolean',
        'route_parameters' => 'array',
        'locales' => 'array',
    ];

    protected static function booted(): void
    {
        // Menus created without a location (1.x-style code, forms without a location field)
        // go to the default location.
        static::creating(function (Menu $menu): void {
            if (blank($menu->menu_location_id)) {
                $menu->menu_location_id = MenuLocation::query()
                    ->where('key', MenuLocation::defaultKey())
                    ->value('id');
            }
        });
    }

    /**
     * Language that untranslated text belongs to: the first configured locale, else the app fallback.
     */
    public static function defaultLocale(): string
    {
        $locales = (array) config('frontend-menu.locales', []);

        return (string) (reset($locales) ?: config('app.fallback_locale'));
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(MenuLocation::class, 'menu_location_id');
    }

    /**
     * Get the parent menu item.
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(Menu::class, 'parent_id')
            ->where('parent_id', '!=', $this->id);
    }

    /**
     * Get the child menu items.
     */
    public function children(): HasMany
    {
        return $this->hasMany(Menu::class, 'parent_id');
    }

    public static function defaultParentKey(): ?int
    {
        return null;
    }

    protected function parentId(): Attribute
    {
        return Attribute::make(
            get: fn ($value) => $value == Utils::defaultParentId() ? null : $value,
            set: fn ($value) => $value == null ? Utils::defaultParentId() : $value
        );
    }
}
