<?php

/*
 * Copyright CWSPS154. All rights reserved.
 * @auth CWSPS154
 * @link  https://github.com/CWSPS154
 */

namespace CWSPS154\FrontendMenu\Filament\Resources;

use Closure;
use CWSPS154\FrontendMenu\Filament\Resources\MenuResource\Pages\ManageMenus;
use CWSPS154\FrontendMenu\FrontendMenuServiceProvider;
use CWSPS154\FrontendMenu\Models\Menu;
use CWSPS154\FrontendMenu\Models\MenuLocation;
use CWSPS154\FrontendMenu\Support\RouteOptions;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Facades\Filament;
use Filament\Forms;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use LaraZeus\SpatieTranslatable\Resources\Concerns\Translatable;

class MenuResource extends Resource
{
    use Translatable;

    protected static ?string $model = Menu::class;

    public const DEFAULT_DATETIME_FORMAT = 'M-d-Y h:i:s A';

    protected static ?string $recordTitleAttribute = 'title';

    protected static ?string $cluster = null;

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Forms\Components\TextInput::make('title')
                    ->label(__('frontend-menu::menu.title'))
                    ->required()
                    ->maxLength(255),
                Forms\Components\Select::make('menu_location_id')
                    ->label(__('frontend-menu::menu.location'))
                    ->options(fn (): array => MenuLocation::query()->orderBy('name')->pluck('name', 'id')->all())
                    ->default(fn ($livewire): ?int => static::activeLocationId($livewire))
                    ->required()
                    ->native(false)
                    ->live()
                    // Parents belong to one location, so a new location needs a new parent.
                    ->afterStateUpdated(fn (Set $set) => $set('parent_id', null)),
                Forms\Components\Select::make('parent_id')
                    ->label(__('frontend-menu::menu.parent'))
                    ->options(fn (Get $get, ?Menu $record): array => static::parentOptions($get('menu_location_id'), $record))
                    ->native(false),
                Forms\Components\TextInput::make('order')
                    ->label(__('frontend-menu::menu.order'))
                    ->required()
                    ->numeric()
                    ->default(0),
                ...static::linkFields(),
                Forms\Components\Select::make('locales')
                    ->label(__('frontend-menu::menu.locales'))
                    ->helperText(__('frontend-menu::menu.locales.helper'))
                    ->multiple()
                    ->options(fn (): array => static::localeOptions())
                    ->visible(fn (): bool => static::isMultilingual()),
                Forms\Components\Toggle::make('target')
                    ->label(__('frontend-menu::menu.target'))
                    ->inline(false),
                Forms\Components\Toggle::make('status')
                    ->label(__('frontend-menu::menu.status'))
                    ->required()
                    ->inline(false)
                    ->default(true),
            ]);
    }

    /**
     * Link type, URL and route fields, shared by the table form and the tree widget form.
     *
     * @return array<int, Forms\Components\Field>
     */
    public static function linkFields(): array
    {
        $isRoute = fn (Get $get): bool => $get('link_type') === Menu::LINK_ROUTE;

        return [
            Forms\Components\Radio::make('link_type')
                ->label(__('frontend-menu::menu.link.type'))
                ->options([
                    Menu::LINK_URL => __('frontend-menu::menu.link.type.url'),
                    Menu::LINK_ROUTE => __('frontend-menu::menu.link.type.route'),
                ])
                ->default(Menu::LINK_URL)
                ->required()
                ->inline()
                ->live(),
            Forms\Components\TextInput::make('url')
                ->label(__('frontend-menu::menu.url'))
                ->required(fn (Get $get): bool => ! $isRoute($get))
                ->visible(fn (Get $get): bool => ! $isRoute($get))
                ->maxLength(255)
                ->rules([
                    fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                        if (is_string($value) && ! Menu::isSafeUrl($value)) {
                            $fail(__('frontend-menu::menu.url.unsafe'));
                        }
                    },
                ]),
            Forms\Components\Select::make('route_name')
                ->label(__('frontend-menu::menu.route'))
                ->options(fn (): array => RouteOptions::all())
                ->searchable()
                ->required($isRoute)
                ->visible($isRoute)
                ->live()
                ->afterStateUpdated(function (Set $set, ?string $state): void {
                    $set('route_parameters', array_fill_keys(RouteOptions::parameters($state), ''));
                }),
            Forms\Components\KeyValue::make('route_parameters')
                ->label(__('frontend-menu::menu.route.parameters'))
                ->keyLabel(__('frontend-menu::menu.route.parameter'))
                ->valueLabel(__('frontend-menu::menu.route.value'))
                ->visible(fn (Get $get): bool => $isRoute($get) && RouteOptions::parameters($get('route_name')) !== []),
        ];
    }

    /**
     * Possible parents: items in the location, minus the record's own subtree and items
     * already at the deepest level that may have children.
     *
     * @return array<int, string>
     */
    public static function parentOptions(int|string|null $locationId, ?Menu $record = null): array
    {
        if (blank($locationId)) {
            return [];
        }

        $menus = Menu::query()->where('menu_location_id', $locationId)->orderBy('order')->get();
        $parentIds = $menus->pluck('parent_id', 'id');
        $excluded = $record?->exists ? [$record->getKey(), ...$record->descendantIds()] : [];
        $deepestParentLevel = (int) config('frontend-menu.max-depth', 2) - 2;

        return $menus
            ->reject(function (Menu $menu) use ($excluded, $parentIds, $deepestParentLevel): bool {
                $level = 0;
                for ($id = $parentIds[$menu->id]; $id !== null && $level <= $deepestParentLevel; $id = $parentIds[$id] ?? null) {
                    $level++;
                }

                return in_array($menu->id, $excluded, true) || $level > $deepestParentLevel;
            })
            ->mapWithKeys(fn (Menu $menu): array => [$menu->id => (string) $menu->title])
            ->all();
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('title')
                    ->label(__('frontend-menu::menu.title'))
                    // lara-zeus/spatie-translatable 2.x gives every column a state resolver that
                    // skips the fallback language unless the panel enables it; untranslated items
                    // must still show the default-language title (marked below).
                    ->state(fn (Menu $record, $livewire): ?string => $record->getTranslation('title', static::activeLocale($livewire)))
                    ->searchable()
                    ->color(fn (Menu $record, $livewire): ?string => static::isUntranslated($record, $livewire) ? 'gray' : null)
                    ->tooltip(fn (Menu $record, $livewire): ?string => static::isUntranslated($record, $livewire)
                        ? __('frontend-menu::menu.untranslated')
                        : null),
                Tables\Columns\TextColumn::make('parent.title')
                    ->label(__('frontend-menu::menu.parent'))
                    ->state(fn (Menu $record, $livewire): ?string => $record->parent?->getTranslation('title', static::activeLocale($livewire))),
                Tables\Columns\TextColumn::make('order')
                    ->label(__('frontend-menu::menu.order'))
                    ->numeric()
                    ->sortable(),
                Tables\Columns\TextColumn::make('url')
                    ->label(__('frontend-menu::menu.link'))
                    ->state(fn (Menu $record): ?string => $record->link_type === Menu::LINK_ROUTE
                        ? __('frontend-menu::menu.link.type.route').': '.$record->route_name
                        : $record->url)
                    ->searchable(),
                Tables\Columns\IconColumn::make('target')
                    ->label(__('frontend-menu::menu.target'))
                    ->boolean(),
                Tables\Columns\IconColumn::make('status')
                    ->label(__('frontend-menu::menu.status'))
                    ->boolean(),
                Tables\Columns\TextColumn::make('created_at')
                    ->label(__('frontend-menu::menu.created.at'))
                    ->dateTime(self::DEFAULT_DATETIME_FORMAT)
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('updated_at')
                    ->label(__('frontend-menu::menu.updated.at'))
                    ->dateTime(self::DEFAULT_DATETIME_FORMAT)
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                //
            ])
            ->emptyStateHeading(fn (): ?string => MenuLocation::query()->exists()
                ? null
                : __('frontend-menu::menu.no.locations'))
            ->emptyStateDescription(fn (): ?string => MenuLocation::query()->exists()
                ? null
                : __('frontend-menu::menu.no.locations.description'))
            ->emptyStateActions([
                Action::make('menuLocations')
                    ->label(__('frontend-menu::menu.locations'))
                    ->url(fn (): string => MenuLocationResource::getUrl())
                    ->visible(fn (): bool => ! MenuLocation::query()->exists()),
            ])
            ->recordActions([
                ActionGroup::make([
                    EditAction::make()->slideOver(),
                    DeleteAction::make(),
                ]),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()->visible(function () {
                        return self::checkAccess('getCanDelete');
                    }),
                ]),
            ]);
    }

    /**
     * More than one language configured: show the language switcher and "Show only in".
     */
    public static function isMultilingual(): bool
    {
        return Menu::isMultilingual();
    }

    /**
     * Languages editors switch between; in single-language mode just the default one,
     * so admin edits land under Menu::defaultLocale() whatever the app locale is.
     *
     * @return array<int, string>
     */
    public static function getTranslatableLocales(): array
    {
        return static::isMultilingual()
            ? array_values((array) config('frontend-menu.locales'))
            : [Menu::defaultLocale()];
    }

    /**
     * @return array<string, string>
     */
    public static function localeOptions(): array
    {
        $plugin = filament('spatie-translatable');

        return collect(static::getTranslatableLocales())
            ->mapWithKeys(fn (string $locale): array => [$locale => $plugin->getLocaleLabel($locale) ?? $locale])
            ->all();
    }

    protected static function activeLocale(mixed $livewire): string
    {
        return $livewire?->activeLocale ?? Menu::defaultLocale();
    }

    protected static function isUntranslated(Menu $record, mixed $livewire): bool
    {
        return static::isMultilingual()
            && blank($record->getTranslation('title', static::activeLocale($livewire), useFallbackLocale: false));
    }

    protected static function activeLocationId(mixed $livewire): ?int
    {
        $key = $livewire?->activeTab ?? null;

        $id = MenuLocation::query()->where('key', $key ?? MenuLocation::defaultKey())->value('id');

        return $id ?? MenuLocation::query()->orderBy('name')->value('id');
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageMenus::route('/'),
        ];
    }

    public static function getNavigationLabel(): string
    {
        return __('frontend-menu::menu.menu');
    }

    public static function getNavigationIcon(): string|Htmlable|null
    {
        return 'heroicon-o-queue-list';
    }

    public static function getNavigationGroup(): ?string
    {
        return __('frontend-menu::menu.content');
    }

    public static function getNavigationSort(): ?int
    {
        return 100;
    }

    public static function checkAccess(string $method, ?Model $record = null): bool
    {
        $panel = Filament::getCurrentPanel();

        if (! $panel?->hasPlugin(FrontendMenuServiceProvider::$name)) {
            return false;
        }

        $plugin = $panel->getPlugin(FrontendMenuServiceProvider::$name);
        $access = $plugin->$method();

        if ($access instanceof Closure) {
            return (bool) $plugin->evaluate(
                $access,
                ['record' => $record],
                $record ? [Model::class => $record, $record::class => $record] : [],
            );
        }

        if (is_array($access) && isset($access['ability'], $access['arguments'])) {
            return Gate::allows($access['ability'], $access['arguments']);
        }

        return (bool) $access;
    }

    public static function canViewAny(): bool
    {
        return self::checkAccess('getCanViewAny');
    }

    public static function canCreate(): bool
    {
        return self::checkAccess('getCanCreate');
    }

    public static function canEdit(Model $record): bool
    {
        return self::checkAccess('getCanEdit', $record);
    }

    public static function canDelete(Model $record): bool
    {
        return self::checkAccess('getCanDelete', $record);
    }
}
