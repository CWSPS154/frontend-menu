
# Filament Frontend Menu

![Frontend Menu](screenshorts/code-with-sps-154-frontend-menu.jpg)

A Filament plugin for creating, ordering and nesting your website's frontend menus.

## Requirements

| Package | PHP | Laravel | Filament |
| --- | --- | --- | --- |
| 3.x | 8.2+ | 11.28+ | 5 |
| 2.x | 8.2+ | 11+ | 4 |
| 1.x | 8.2+ | 10+ | 3 |

Filament 4 projects should stay on `^2.0`, Filament 3 projects on `^1.0`.

## Upgrading

### From 2.x (Filament 4)

Upgrade your application to Filament 5 first (see the [Filament upgrade guide](https://filamentphp.com/docs/5.x/upgrade-guide)), then:

1. `composer require cwsps154/frontend-menu:^3.0`
2. `php artisan filament:assets` (the tree widget's assets come from `solution-forest/filament-tree` 4.x)
3. `php artisan frontend-menu:clear-cache`

There are no database, config or API changes: 3.x is 2.x on Filament 5 (`solution-forest/filament-tree` ^4.0, `lara-zeus/spatie-translatable` ^2.2). If your panel registers `SpatieTranslatablePlugin` itself, note that lara-zeus 2.x only shows fallback-language values in table columns when you enable `->useFallbackLocale()`; the Menus table shows untranslated titles in the default language either way.

### From 1.x (Filament 3) or an earlier 2.0 pre-release

Upgrade your application to Filament 4 first, then:

1. **Back up your database.** On MySQL the upgrade migration is not atomic (DDL cannot be rolled back), so a failure half-way needs a restore.
2. `composer require cwsps154/frontend-menu:^2.0`
3. Publish the new migration:

   ```shell
   php artisan vendor:publish --tag=frontend-menu-migrations
   ```

   Already published migrations are skipped (never overwritten, never duplicated), so only the new `add_locations_and_translations_to_menus` migration is added.
4. **Before migrating**, set `locales` and `default-location` in `config/frontend-menu.php` if you need them (see [Languages](#languages)). The first `locales` entry must be the language your existing menu text is written in: the migration stores every title and URL under it.
5. `php artisan migrate`. Your existing menus are moved to the `default-location` (a **Header** location with key `header` unless you changed it), and their title and URL are kept as the default-language translation. No menu is lost.
6. `php artisan frontend-menu:clear-cache`

`menus.title` and `menus.url` are now JSON columns holding one value per language (`{"en": "About"}`). Code that reads them through the `Menu` model keeps working (`$menu->title` is the text in the current language), but raw queries change: use `where('title->en', 'About')` instead of `where('title', 'About')`, and decode the JSON when reading `DB::table('menus')` rows. Use `$menu->href` rather than `$menu->url` for links (see [Route links](#route-links)).

Run `php artisan frontend-menu:clear-cache` again whenever you change the `locales` config, or edit the menus tables directly in the database (changes made through the admin clear it for you).

## Installation

Install Using Composer, picking the major for your Filament version:

```shell
# Filament 5
composer require cwsps154/frontend-menu:^3.0
# Filament 4
composer require cwsps154/frontend-menu:^2.0
# Filament 3
composer require cwsps154/frontend-menu:^1.0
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
```
For More details about the widget check this package `solution-forest/filament-tree`

You can also publish the views with `php artisan vendor:publish --tag=frontend-menu-views`, and the translations with `--tag=frontend-menu-translations`.

## Locations

Every menu item belongs to a **location**, such as a header or a footer. Manage them under **Menu Locations** in the admin (name, key, status). The location whose key matches `default-location` (`header` by default) is protected: its key cannot be changed and it cannot be deleted. A location that still has menu items cannot be deleted either; move or delete the items first. An inactive location renders nothing. A child item always lives in its parent's location.

The Menus page shows a tab and a tree for each location.

## Rendering a menu

Use the Blade component:

```blade
<x-frontend-menu location="header" class="nav" />
<x-frontend-menu location="footer" />
```

| Prop | Default | Description |
| --- | --- | --- |
| `location` | `default-location` config | Key of the location to render |
| `class` | none | CSS class of the top-level `<ul>` (only `class` is forwarded to it; nested lists get none) |
| `active-class` | `active` | Class on the `<li>` of the current page |
| `trail-class` | `active-trail` | Class on the `<li>` of every ancestor of the current page |

The current page is worked out on every request: the item whose link path equals the request path is active (the link also gets `aria-current="page"`); otherwise the item with the longest path that prefixes the request path. External, `#`, `mailto:` and `tel:` links are never active. The parents of the active item get the trail class. Only the menu data is cached, never the HTML, so active states are always correct.

To change the markup, publish the views (`--tag=frontend-menu-views`) and edit `resources/views/vendor/frontend-menu/components/menu.blade.php` and `menu-items.blade.php`.

### `get_menus($location)`

For full control over the HTML, `get_menus()` returns the active top-level menus of a location (`null` = the default location) that are visible in the current language, in order, with their visible children loaded (up to `max-depth` levels). The result is cached.

```blade
<ul>
    @foreach (get_menus('footer') as $menu)
        <li>
            <a href="{{ $menu->href }}" @if ($menu->target) target="_blank" @endif>{{ $menu->title }}</a>
            @if ($menu->children->isNotEmpty())
                <ul>
                    @foreach ($menu->children as $child)
                        <li><a href="{{ $child->href }}">{{ $child->title }}</a></li>
                    @endforeach
                </ul>
            @endif
        </li>
    @endforeach
</ul>
```

Use `$menu->href` for the final link: it is the URL, or the generated route URL.

URLs may be relative paths (`/about`, `about`), `#anchors`, `?queries`, or `http:`, `https:`, `mailto:` and `tel:` links. The admin form rejects any other scheme (such as `javascript:`), and `$menu->href` renders such a URL as `#` if one reaches the database another way, so `get_menus()` templates are protected too.

## Route links

An item's **Link type** is either **URL** (free text, translatable) or **Route**: pick a named GET route and fill in its parameters. The link is generated with `route()`, so it follows your domain and URL changes. If the route or its parameters no longer resolve, the link renders as `#` and a warning is written to the log instead of breaking the page. Use `route-exclude` to hide route names from the picker (framework and admin routes are already hidden).

## Languages

Set the languages in the config:

```php
'locales' => ['en', 'ar'],
```

The first one is the default language. **It must be the language your existing menu text is written in**: set it before running the upgrade migration (which stores existing text under it), and don't change it later without translating the menus into the new first language. If an item has no text in the requested or the default language, the first language that has text is shown instead, so a menu never renders blank, but it will be in the wrong language until translated.

Titles and URLs of URL links become translatable: the admin shows a language switcher, and a front-end request shows the title in the current app locale (`app()->getLocale()`), falling back to the default language when it is not translated yet. The package registers the `lara-zeus/spatie-translatable` plugin on the panel for you; its own locale list is not used, `frontend-menu.locales` is. If you register `SpatieTranslatablePlugin` yourself (to configure it for other resources), list it **before** `FrontendMenuPlugin`, which then sees it and does not add its own:

```php
$panel->plugins([
    SpatieTranslatablePlugin::make()->defaultLocales(['en', 'ar']),
    FrontendMenuPlugin::make(),
]);
```

Listed after it, your instance replaces the default one `FrontendMenuPlugin` added (both use the id `spatie-translatable`), so your settings still apply; listing it first just avoids creating the unused default. Leave its `useFallbackLocale()` off: with it on, an untranslated language tab opens pre-filled with text from another language, and saving stores that text as the translation.

With no `locales`, or only one, the package runs in single-language mode and shows no language switcher or "Show only in" field. Text is then always stored and read under the default language (the single `locales` entry, else `app.fallback_locale`), whatever the app locale, including items created in code (`Menu::create()`, seeders).

Run `php artisan frontend-menu:clear-cache` after changing `locales`.

### Show only in

With several languages, each item has a **Show only in** field. Leave it empty to show the item in every language, or pick the languages in which it should appear (for example a link that only makes sense in Arabic). Children of a hidden item are hidden with it.

## Cache

Menu trees are cached forever per location and language, and cleared automatically when a menu or location is saved, deleted or reordered. Disable it with `cache.enabled` or choose a store with `cache.store`. Clear it by hand with:

```shell
php artisan frontend-menu:clear-cache
```

## Screenshots

**Menu tree with location tabs**

![Menu tree with location tabs](screenshorts/menu-tree.png)

**Linking to a named route**

![Editing a menu item that links to a named route](screenshorts/menu-edit-route-link.png)

**Translating menus**

![The Menus page in Arabic, with untranslated items marked](screenshorts/menu-languages.png)

**Menu locations**

![The Menu Locations screen](screenshorts/menu-locations.png)

**Rendered with `<x-frontend-menu>`**

![A site header and footer rendered with the component](screenshorts/frontend-site.png)

![The same menus in Arabic, right to left](screenshorts/frontend-site-arabic.png)
