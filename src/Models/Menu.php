<?php

/*
 * Copyright CWSPS154. All rights reserved.
 * @auth CWSPS154
 * @link  https://github.com/CWSPS154
 */

namespace CWSPS154\FrontendMenu\Models;

use CWSPS154\FrontendMenu\Support\MenuRepository;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Routing\Exceptions\UrlGenerationException;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use RuntimeException;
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
        static::saving(function (Menu $menu): void {
            // A child always lives in its parent's location, so one tree never spans two locations.
            if (filled($menu->parent_id)) {
                $parentLocationId = static::query()->whereKey($menu->parent_id)->value('menu_location_id');

                if ($parentLocationId) {
                    $menu->menu_location_id = $parentLocationId;
                }
            }

            // Menus saved without a location (1.x-style code) go to the default location.
            if (blank($menu->menu_location_id)) {
                $menu->menu_location_id = MenuLocation::query()
                    ->where('key', MenuLocation::defaultKey())
                    ->value('id')
                    ?? throw new RuntimeException(sprintf(
                        'The default menu location [%s] does not exist. Create it under Menu Locations or change config frontend-menu.default-location.',
                        MenuLocation::defaultKey(),
                    ));
            }
        });

        // Moving an item to another location moves its whole subtree with it.
        static::updated(function (Menu $menu): void {
            if (! $menu->wasChanged('menu_location_id')) {
                return;
            }

            $descendantIds = $menu->descendantIds();

            if ($descendantIds !== []) {
                static::query()->whereKey($descendantIds)->update(['menu_location_id' => $menu->menu_location_id]);
            }
        });

        // Clear the cached trees of the item's location, and of its old location when it moved
        // (moved descendants are bulk-updated above without events, so this covers them too).
        static::saved(fn (Menu $menu) => $menu->forgetCachedTrees());
        static::deleted(fn (Menu $menu) => $menu->forgetCachedTrees());
    }

    protected function forgetCachedTrees(): void
    {
        $locationIds = array_filter(array_unique([
            $this->menu_location_id,
            $this->getOriginal('menu_location_id'),
        ]));

        $repository = app(MenuRepository::class);

        foreach (MenuLocation::query()->whereKey($locationIds)->pluck('key') as $key) {
            $repository->forget((string) $key);
        }
    }

    /**
     * Ids of every item below this one, at any depth.
     *
     * @return array<int, int>
     */
    public function descendantIds(): array
    {
        $ids = [];
        $parentIds = [$this->getKey()];

        while ($parentIds !== []) {
            $parentIds = static::query()
                ->whereIn('parent_id', $parentIds)
                ->whereKeyNot([$this->getKey(), ...$ids])
                ->pluck('id')
                ->all();
            $ids = [...$ids, ...$parentIds];
        }

        return $ids;
    }

    /**
     * Fallback language for missing translations (used by spatie/laravel-translatable).
     */
    public function getFallbackLocale(): string
    {
        return static::defaultLocale();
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

    /**
     * Where this item links to. A URL item uses its URL in the current language (falling back to the
     * default language); a route item uses its named route. Never throws: a broken route gives '#'.
     */
    protected function href(): Attribute
    {
        return Attribute::get(function (): string {
            if ($this->link_type === self::LINK_ROUTE) {
                try {
                    return route((string) $this->route_name, $this->route_parameters ?? []);
                } catch (UrlGenerationException|InvalidArgumentException $e) {
                    Log::warning(sprintf(
                        'Menu item [%s] has an unresolvable route [%s]: %s',
                        $this->getKey(),
                        $this->route_name,
                        $e->getMessage(),
                    ));

                    return '#';
                }
            }

            $url = $this->getTranslation('url', app()->getLocale());

            return filled($url) ? (string) $url : '#';
        });
    }

    /**
     * Whether the link is an absolute URL pointing at another host.
     */
    public function isExternal(): bool
    {
        if ($this->link_type === self::LINK_ROUTE) {
            return false;
        }

        $host = parse_url($this->href, PHP_URL_HOST);

        return is_string($host) && strcasecmp($host, (string) parse_url(url('/'), PHP_URL_HOST)) !== 0;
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
