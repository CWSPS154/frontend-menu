<?php

/*
 * Copyright CWSPS154. All rights reserved.
 * @auth CWSPS154
 * @link  https://github.com/CWSPS154
 */

namespace CWSPS154\FrontendMenu\Filament\Resources\MenuResource\Pages;

use CWSPS154\FrontendMenu\Filament\Resources\MenuResource\Widgets\MenuWidget;
use CWSPS154\FrontendMenu\Models\MenuLocation;
use Filament\Actions;
use Filament\Resources\Pages\ManageRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use LaraZeus\SpatieTranslatable\Actions\LocaleSwitcher;
use LaraZeus\SpatieTranslatable\Resources\Pages\ManageRecords\Concerns\Translatable;

class ManageMenus extends ManageRecords
{
    // Always on (traits can't be conditional); with one language the switcher is hidden and
    // the active locale is the default one.
    use Translatable;

    protected $listeners = ['refreshTable' => '$refresh'];

    protected function getHeaderActions(): array
    {
        return [
            LocaleSwitcher::make()
                ->visible(fn (): bool => static::getResource()::isMultilingual()),
            Actions\CreateAction::make()
                ->visible(fn (): bool => MenuLocation::query()->exists()),
        ];
    }

    /**
     * One tab per location (active and inactive), ordered by name, keyed by location key.
     *
     * @return array<string, Tab>
     */
    public function getTabs(): array
    {
        return MenuLocation::query()
            ->orderBy('name')
            ->get()
            ->mapWithKeys(fn (MenuLocation $location): array => [
                $location->key => Tab::make($location->name)
                    ->badge($location->status ? null : __('frontend-menu::menu.inactive'))
                    ->badgeColor('gray')
                    ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('menu_location_id', $location->getKey())),
            ])
            ->all();
    }

    public function getDefaultActiveTab(): string|int|null
    {
        $tabs = $this->getCachedTabs();

        return array_key_exists(MenuLocation::defaultKey(), $tabs)
            ? MenuLocation::defaultKey()
            : array_key_first($tabs);
    }

    protected function getHeaderWidgets(): array
    {
        return [
            MenuWidget::class,
        ];
    }

    /**
     * Passed to the tree widget as reactive properties.
     *
     * @return array<string, mixed>
     */
    public function getWidgetData(): array
    {
        return [
            'location' => $this->activeTab,
            'locale' => $this->activeLocale,
        ];
    }

    public function updated($name)
    {
        $this->dispatch('updateMenuWidget');
    }

    public function getTitle(): string|Htmlable
    {
        return __('frontend-menu::menu.menu');
    }

    public static function getResource(): string
    {
        return static::$resource = config('frontend-menu.menu-resource');
    }
}
