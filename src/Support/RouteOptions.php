<?php

/*
 * Copyright CWSPS154. All rights reserved.
 * @auth CWSPS154
 * @link  https://github.com/CWSPS154
 */

namespace CWSPS154\FrontendMenu\Support;

use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as RouteFacade;
use Illuminate\Support\Str;

/**
 * Named GET routes an editor may link a menu item to.
 */
class RouteOptions
{
    /** Route-name prefixes of framework and admin routes, never offered. */
    public const EXCLUDED_PREFIXES = [
        'filament.', 'livewire.', 'ignition.', 'sanctum.',
        'debugbar.', 'horizon.', 'telescope.', 'storage.',
    ];

    /**
     * Route name => label ("name (/uri)"), sorted by name.
     *
     * @return array<string, string>
     */
    public static function all(): array
    {
        return array_map(
            fn (Route $route): string => $route->getName().' (/'.ltrim($route->uri(), '/').')',
            static::routes(),
        );
    }

    /**
     * Parameter names of an offered route ([] when it has none or isn't offered).
     *
     * @return array<int, string>
     */
    public static function parameters(?string $routeName): array
    {
        if (blank($routeName)) {
            return [];
        }

        return (static::routes()[$routeName] ?? null)?->parameterNames() ?? [];
    }

    /**
     * @return array<string, Route>
     */
    protected static function routes(): array
    {
        return once(function (): array {
            $exclude = (array) config('frontend-menu.route-exclude', []);
            $routes = [];

            foreach (RouteFacade::getRoutes()->getRoutes() as $route) {
                $name = $route->getName();

                if (blank($name)
                    || ! in_array('GET', $route->methods(), true)
                    || Str::startsWith($name, static::EXCLUDED_PREFIXES)
                    || ($exclude !== [] && Str::is($exclude, $name))) {
                    continue;
                }

                $routes[$name] = $route;
            }

            ksort($routes);

            return $routes;
        });
    }
}
