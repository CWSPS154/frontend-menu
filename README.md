
# Filament Frontend Menu

A Filament plugin for creating, ordering and nesting your website's frontend menus.

## Requirements

| Package | PHP | Laravel | Filament |
| --- | --- | --- | --- |
| 2.x | 8.2+ | 11+ | 4 |
| 1.x | 8.2+ | 10+ | 3 |

Filament 3 projects should stay on `^1.0`.

## Upgrading from 1.x

Upgrade your application to Filament 4 first, then run `composer require cwsps154/frontend-menu:^2.0`. The plugin options, config and database are unchanged.

## Installation

Install Using Composer

```shell
composer require cwsps154/frontend-menu
```
Run

```shell
php artisan frontend-menu:install
```

## Usage/Examples

Add this into your Filament `PanelProvider` class `panel()`
```php
use CWSPS154\FrontendMenu\FrontendMenuPlugin;

$panel->plugins([FrontendMenuPlugin::make()]);
```

You can limit access to the resource. Closures run on every request, so they can use the signed-in user. `canEdit` and `canDelete` closures also receive the menu item as `$record`.
```php
use CWSPS154\FrontendMenu\FrontendMenuPlugin;
use CWSPS154\FrontendMenu\Models\Menu;

FrontendMenuPlugin::make()
    ->canViewAny(function () {
        return true;
    })
    ->canCreate(function () {
        return true;
    })
    ->canEdit(function (?Menu $record) {
        return true;
    })
    ->canDelete(function (?Menu $record) {
        return true;
    })
```

If you are using `cwsps154/users-roles-permissions` plugin you can use like this

```php
use CWSPS154\FrontendMenu\Models\Menu;
use CWSPS154\FrontendMenu\FrontendMenuPlugin;
use CWSPS154\UsersRolesPermissions\UsersRolesPermissionsServiceProvider;

FrontendMenuPlugin::make()
    ->canViewAny(UsersRolesPermissionsServiceProvider::HAVE_ACCESS_GATE, Menu::VIEW_MENU)
    ->canCreate(UsersRolesPermissionsServiceProvider::HAVE_ACCESS_GATE, Menu::CREATE_MENU)
    ->canEdit(UsersRolesPermissionsServiceProvider::HAVE_ACCESS_GATE, Menu::EDIT_MENU)
    ->canDelete(UsersRolesPermissionsServiceProvider::HAVE_ACCESS_GATE, Menu::DELETE_MENU),
```

You can publish the config file `frontend-menu.php`, by running this command

```shell
php artisan vendor:publish --tag=frontend-menu-config
```

which contains these settings

```php
return [
    'menu-resource' => CWSPS154\FrontendMenu\Filament\Resources\MenuResource::class,
    'max-depth' => 3,
];
```
For More details about the widget check this package `solution-forest/filament-tree`

`get_menus()` returns the active top-level menus in order, with their active children loaded (up to `max-depth` levels):

```blade
<ul>
    @foreach (get_menus() as $menu)
        <li>
            <a href="{{ $menu->url }}" @if ($menu->target) target="_blank" @endif>{{ $menu->title }}</a>
            @if ($menu->children->isNotEmpty())
                <ul>
                    @foreach ($menu->children as $child)
                        <li><a href="{{ $child->url }}">{{ $child->title }}</a></li>
                    @endforeach
                </ul>
            @endif
        </li>
    @endforeach
</ul>
```

## Screenshots

![Frontend Menu Screenshot Widget](screenshorts/frontend-menu.png)

![Frontend Menu Screenshot Widget](screenshorts/widget.png)

![Frontend Menu Screenshot Widget](screenshorts/list.png)

