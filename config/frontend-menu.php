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
    'default-location' => 'header',

    'cache' => [
        'enabled' => true,
        'store' => null, // null = the default cache store
    ],

    // Extra route-name patterns hidden from the route picker, e.g. ['admin.*'].
    'route-exclude' => [],

    // Languages, e.g. ['en', 'ar']; the first is the default.
    // Empty or one entry = single-language mode.
    'locales' => [],
];
