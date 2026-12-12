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
    use HasTranslations {
        getLocale as protected translationLocaleOrAppLocale;
        normalizeLocale as protected spatieNormalizeLocale;
    }
    use ModelTree;

    public const MENU = 'menu';

    public const VIEW_MENU = 'view-menu';

    public const CREATE_MENU = 'create-menu';

    public const EDIT_MENU = 'edit-menu';

    public const DELETE_MENU = 'delete-menu';

    public const LINK_URL = 'url';

    public const LINK_ROUTE = 'route';

    /** URL schemes a URL link may use; anything else (javascript:, data:, ...) renders as '#'. */
    public const SAFE_URL_SCHEMES = ['http', 'https', 'mailto', 'tel'];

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
     * Translation language of this model. In single-language mode always the default language, so
     * text written by code (Menu::create(), seeders) lands where the admin edits it, whatever the
     * app locale is. With several languages: the pinned language (setLocale()), else the app's.
     */
    public function getLocale(): string
    {
        return static::isMultilingual() ? $this->translationLocaleOrAppLocale() : static::defaultLocale();
    }

    /**
     * Like spatie's, but when neither the requested nor the default language has text, fall back
     * to the first language that does (e.g. after the first `locales` entry was changed), instead
     * of an empty title and a '#' link.
     */
    protected function normalizeLocale(string $key, string $locale, bool $useFallbackLocale): string
    {
        $normalized = $this->spatieNormalizeLocale($key, $locale, $useFallbackLocale);

        if (! $useFallbackLocale) {
            return $normalized;
        }

        $translated = $this->getTranslatedLocales($key);

        return in_array($normalized, $translated, true) ? $normalized : ($translated[0] ?? $normalized);
    }

    /**
     * More than one language configured: translatable admin and "Show only in".
     */
    public static function isMultilingual(): bool
    {
        return count((array) config('frontend-menu.locales', [])) > 1;
    }

    /**
     * Whether a URL link is safe to print in an href: relative paths, '#...', '?...', and the
     * SAFE_URL_SCHEMES. Blocks javascript:, data:, vbscript: and any other scheme.
     */
    public static function isSafeUrl(string $url): bool
    {
        // Browsers ignore control characters and whitespace in a scheme ("java\tscript:").
        $normalized = (string) preg_replace('/[\x00-\x20\x7F]+/', '', $url);

        if (! preg_match('/^([a-z][a-z0-9+.\-]*):/i', $normalized, $matches)) {
            return true;
        }

        return in_array(strtolower($matches[1]), self::SAFE_URL_SCHEMES, true);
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
     * Where this item links to. A URL item uses its URL in the model's language (falling back to the
     * default language); a route item uses its named route. Never throws: a broken route or an
     * unsafe URL scheme gives '#'.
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

            // The model's language, so a tree pinned to a language gets its URLs too.
            $url = (string) $this->getTranslation('url', $this->getLocale());

            return filled($url) && static::isSafeUrl($url) ? $url : '#';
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
