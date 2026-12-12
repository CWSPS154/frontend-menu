<?php

/*
 * Copyright CWSPS154. All rights reserved.
 * @auth CWSPS154
 * @link  https://github.com/CWSPS154
 */

use CWSPS154\FrontendMenu\Models\Menu;
use Illuminate\Database\Eloquent\Collection;
use SolutionForest\FilamentTree\Support\Utils;

if (! function_exists('get_menus')) {
    /**
     * Active root menus in order, with their active children loaded up to the configured depth.
     */
    function get_menus(): Collection
    {
        $active = fn ($query) => $query->where('status', true)->orderBy('order');

        $relations = [];
        $path = 'children';
        for ($level = 2; $level <= max(2, (int) config('frontend-menu.max-depth', 3)); $level++) {
            $relations[$path] = $active;
            $path .= '.children';
        }

        return Menu::query()
            ->where(fn ($query) => $query->whereNull('parent_id')->orWhere('parent_id', Utils::defaultParentId()))
            ->where('status', true)
            ->orderBy('order')
            ->with($relations)
            ->get();
    }
}
