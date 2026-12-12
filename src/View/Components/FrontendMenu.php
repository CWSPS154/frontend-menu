<?php

/*
 * Copyright CWSPS154. All rights reserved.
 * @auth CWSPS154
 * @link  https://github.com/CWSPS154
 */

declare(strict_types=1);

namespace CWSPS154\FrontendMenu\View\Components;

use CWSPS154\FrontendMenu\Models\Menu;
use CWSPS154\FrontendMenu\Support\MenuRepository;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\View\Component;

/**
 * Renders a location's menu as nested lists. The data tree is cached; the active item and its
 * trail are worked out on every render, so no HTML is ever cached.
 */
class FrontendMenu extends Component
{
    public Collection $items;

    /** @var array<int|string, string> menu id => href, read once per render */
    public array $hrefs = [];

    public int|string|null $activeId = null;

    /** @var array<int|string, true> ids of the ancestors of the active item */
    public array $trailIds = [];

    public function __construct(
        ?string $location = null,
        public ?string $class = null,
        public string $activeClass = 'active',
        public string $trailClass = 'active-trail',
    ) {
        $this->items = app(MenuRepository::class)->tree($location);

        $this->collectHrefs($this->items);
        $this->resolveActive();
    }

    public function render(): View
    {
        return view('frontend-menu::components.menu');
    }

    /**
     * Children of an item, only when they were loaded (items at the maximum depth have none, and
     * rendering must never lazy-load).
     */
    public static function childrenOf(Menu $menu): Collection
    {
        return $menu->relationLoaded('children') ? $menu->children : new Collection;
    }

    protected function collectHrefs(Collection $menus): void
    {
        foreach ($menus as $menu) {
            $this->hrefs[$menu->getKey()] = (string) $menu->href;
            $this->collectHrefs(self::childrenOf($menu));
        }
    }

    protected function resolveActive(): void
    {
        $current = $this->normalizePath(request()->getPathInfo());

        /** @var array<int|string, int|string|null> $parents */
        $parents = [];
        $exact = null;
        $best = null;
        $bestLength = -1;

        $walk = function (Collection $menus, int|string|null $parentId) use (&$walk, &$parents, &$exact, &$best, &$bestLength, $current): void {
            foreach ($menus as $menu) {
                $id = $menu->getKey();
                $parents[$id] = $parentId;
                $path = $this->linkPath($menu);

                if ($path !== null) {
                    if ($path === $current) {
                        $exact ??= $id;
                    } elseif ($path !== '/' && str_starts_with($current, $path.'/') && strlen($path) > $bestLength) {
                        $best = $id;
                        $bestLength = strlen($path);
                    }
                }

                $walk(self::childrenOf($menu), $id);
            }
        };
        $walk($this->items, null);

        $this->activeId = $exact ?? $best;

        for ($id = $this->activeId === null ? null : $parents[$this->activeId]; $id !== null; $id = $parents[$id]) {
            $this->trailIds[$id] = true;
        }
    }

    /**
     * Normalized path of a same-site http(s) link, or null when it can never be the current page
     * (external hosts, mailto:, tel:, fragments, empty links).
     */
    protected function linkPath(Menu $menu): ?string
    {
        $href = trim($this->hrefs[$menu->getKey()]);

        if ($href === '' || $href[0] === '#' || $href[0] === '?' || $menu->isExternal()) {
            return null;
        }

        $parts = parse_url($href);

        if ($parts === false) {
            return null;
        }

        if (isset($parts['scheme']) && ! in_array(strtolower($parts['scheme']), ['http', 'https'], true)) {
            return null;
        }

        $path = $parts['path'] ?? '';

        return $path === '' && ! isset($parts['host']) ? null : $this->normalizePath($path);
    }

    protected function normalizePath(string $path): string
    {
        return '/'.trim($path, '/');
    }
}
