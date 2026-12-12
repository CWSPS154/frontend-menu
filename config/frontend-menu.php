<?php

/*
 * Copyright CWSPS154. All rights reserved.
 * @auth CWSPS154
 * @link  https://github.com/CWSPS154
 */

return [
    'menu-resource' => CWSPS154\FrontendMenu\Filament\Resources\MenuResource::class,
    'max-depth' => 3,

    // Location key used when none is given (get_menus(), the Blade component).
    // The upgrade migration creates this location for existing menus.
    'default-location' => 'header',

    'cache' => [
        'enabled' => true,
        'store' => null, // null = the default cache store
    ],

    // Extra route-name patterns hidden from the route picker, e.g. ['admin.*'].
    'route-exclude' => [],

    // Languages, e.g. ['en', 'ar']; the first is the default and must be the language
    // existing menu text is written in (set it before running the upgrade migration).
    // Empty or one entry = single-language mode.
    'locales' => [],
];
