<?php

/*
 * Copyright CWSPS154. All rights reserved.
 * @auth CWSPS154
 * @link  https://github.com/CWSPS154
 */

namespace CWSPS154\FrontendMenu\Support;

use Closure;
use CWSPS154\FrontendMenu\Models\Menu;
use CWSPS154\FrontendMenu\Models\MenuLocation;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;
use SolutionForest\FilamentTree\Support\Utils;

/**
 * Reads a location's menu tree for one language, cached forever until a menu or location changes.
 * Caches the data tree as plain arrays (raw attributes plus nested children), never models or
 * rendered HTML, so it works with any cache store, including `serializable_classes => false`.
 */
class MenuRepository
{
    /** Bump when the cached payload shape changes; older entries are rebuilt. */
    protected const PAYLOAD_VERSION = 1;

    /**
     * Active top-level items of an active location that are visible in the language, in order,
     * with their visible children loaded up to the configured depth.
     *
     * @param  string|null  $locationKey  null = config `default-location`
     * @param  string|null  $locale  null = the current app language
     */
    public function tree(?string $locationKey = null, ?string $locale = null): Collection
    {
        $locationKey ??= MenuLocation::defaultKey();
        $locale ??= app()->getLocale();

        // Only cache languages that forget() is sure to clear, so no cache entry can go stale.
        if (! config('frontend-menu.cache.enabled', true) || ! in_array($locale, $this->cachedLocales(), true)) {
            return $this->build($locationKey, $locale);
        }

        $cache = $this->cache();
        $key = $this->cacheKey($locationKey, $locale);

        // Anything that isn't a payload we wrote (a 2.0 pre-release Collection, an
        // __PHP_Incomplete_Class, junk) is rebuilt and overwritten instead of crashing the page.
        $menus = $this->fromPayload($cache->get($key), $locale);

        if ($menus === null) {
            $menus = $this->build($locationKey, $locale);
            $cache->forever($key, $this->toPayload($menus));
        }

        return $menus;
    }

    /**
     * Clear a location's cached trees in every language.
     */
    public function forget(string $locationKey): void
    {
        $cache = $this->cache();

        foreach (array_unique([...$this->cachedLocales(), app()->getLocale()]) as $locale) {
            $cache->forget($this->cacheKey($locationKey, $locale));
        }
    }

    /**
     * Clear the cached trees of every location.
     */
    public function flush(): void
    {
        foreach (MenuLocation::query()->pluck('key') as $key) {
            $this->forget((string) $key);
        }
    }

    public function cacheKey(string $locationKey, string $locale): string
    {
        return "frontend-menu.location.{$locationKey}.{$locale}";
    }

    /**
     * Languages whose trees are cached: the configured ones, the default one and the app's own.
     *
     * @return array<int, string>
     */
    protected function cachedLocales(): array
    {
        return array_values(array_unique(array_filter(array_map('strval', [
            ...(array) config('frontend-menu.locales', []),
            Menu::defaultLocale(),
            (string) config('app.fallback_locale'),
            (string) config('app.locale'),
        ]))));
    }

    protected function cache(): CacheRepository
    {
        return Cache::store(config('frontend-menu.cache.store'));
    }

    protected function build(string $locationKey, string $locale): Collection
    {
        $locationId = MenuLocation::query()
            ->where('key', $locationKey)
            ->where('status', true)
            ->value('id');

        if ($locationId === null) {
            return new Collection;
        }

        $visible = $this->visibleIn($locale);

        $relations = [];
        $path = 'children';
        for ($level = 2; $level <= max(2, (int) config('frontend-menu.max-depth', 3)); $level++) {
            $relations[$path] = $visible;
            $path .= '.children';
        }

        $menus = Menu::query()
            ->where('menu_location_id', $locationId)
            ->where(fn (Builder $query) => $query->whereNull('parent_id')->orWhere('parent_id', Utils::defaultParentId()))
            ->tap($visible)
            ->with($relations)
            ->get();

        $this->setLocale($menus, $locale);

        return $menus;
    }

    /**
     * Active items shown in the language ("Show only in" empty or containing it), in order.
     */
    protected function visibleIn(string $locale): Closure
    {
        return fn ($query) => $query
            ->where('status', true)
            ->where(fn ($query) => $query
                ->whereNull('locales')
                ->orWhereJsonLength('locales', 0)
                ->orWhereJsonContains('locales', $locale))
            ->orderBy('order');
    }

    /**
     * @return array{version: int, items: array<int, array<string, mixed>>}
     */
    protected function toPayload(Collection $menus): array
    {
        return ['version' => self::PAYLOAD_VERSION, 'items' => $this->itemsToArray($menus)];
    }

    /**
     * @return array<int, array{attributes: array<string, mixed>, children: array<int, mixed>|null}>
     */
    protected function itemsToArray(Collection $menus): array
    {
        return $menus->map(fn (Menu $menu): array => [
            'attributes' => $menu->getAttributes(),
            // null = children not loaded (the deepest level), so rendering never lazy-loads them.
            'children' => $menu->relationLoaded('children') ? $this->itemsToArray($menu->children) : null,
        ])->values()->all();
    }

    /**
     * Models rebuilt from a cached payload without queries, or null when it isn't a valid payload.
     */
    protected function fromPayload(mixed $payload, string $locale): ?Collection
    {
        if (! is_array($payload) || ($payload['version'] ?? null) !== self::PAYLOAD_VERSION || ! is_array($payload['items'] ?? null)) {
            return null;
        }

        return $this->itemsFromArray($payload['items'], $locale);
    }

    /**
     * @param  array<mixed>  $items
     */
    protected function itemsFromArray(array $items, string $locale): ?Collection
    {
        $menus = new Collection;

        foreach ($items as $item) {
            if (! is_array($item) || ! is_array($item['attributes'] ?? null) || ! array_key_exists('children', $item)) {
                return null;
            }

            $menu = (new Menu)->newFromBuilder($item['attributes']);
            $menu->setLocale($locale);

            if ($item['children'] !== null) {
                $children = is_array($item['children']) ? $this->itemsFromArray($item['children'], $locale) : null;

                if ($children === null) {
                    return null;
                }

                $menu->setRelation('children', $children);
            }

            $menus->push($menu);
        }

        return $menus;
    }

    /**
     * Pin each model's translation language, so titles read back from the cache are in $locale
     * whatever the app language is at read time.
     */
    protected function setLocale(Collection $menus, string $locale): void
    {
        foreach ($menus as $menu) {
            $menu->setLocale($locale);

            if ($menu->relationLoaded('children')) {
                $this->setLocale($menu->children, $locale);
            }
        }
    }
}
