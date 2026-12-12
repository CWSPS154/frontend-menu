<?php

/*
 * Copyright CWSPS154. All rights reserved.
 * @auth CWSPS154
 * @link  https://github.com/CWSPS154
 */

use CWSPS154\FrontendMenu\Support\MenuRepository;
use Illuminate\Database\Eloquent\Collection;

if (! function_exists('get_menus')) {
    /**
     * A location's active top-level menus visible in the current language, in order, with their
     * visible children loaded up to the configured depth. Null = the default location. Cached.
     */
    function get_menus(?string $location = null): Collection
    {
        return app(MenuRepository::class)->tree($location);
    }
}
