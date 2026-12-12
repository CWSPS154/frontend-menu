<?php

/*
 * Copyright CWSPS154. All rights reserved.
 * @auth CWSPS154
 * @link  https://github.com/CWSPS154
 */

namespace CWSPS154\FrontendMenu\Filament\Resources\MenuResource\Widgets;

use CWSPS154\FrontendMenu\Models\Menu;
use CWSPS154\FrontendMenu\Models\MenuLocation;
use CWSPS154\FrontendMenu\Support\MenuRepository;
use Filament\Forms\Components\TextInput;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use LaraZeus\SpatieTranslatable\SpatieTranslatableContentDriver;
use Livewire\Attributes\Reactive;
use SolutionForest\FilamentTree\Actions\EditAction;
use SolutionForest\FilamentTree\Components\Tree;
use SolutionForest\FilamentTree\Concern\TreeRecords\Translatable;
use SolutionForest\FilamentTree\Widgets\Tree as BaseWidget;

class MenuWidget extends BaseWidget
{
    // Always on (traits can't be conditional); with one language the locale is the default one.
    use Translatable;

    protected static string $model = Menu::class;

    protected bool $enableTreeTitle = true;

    protected $listeners = ['updateMenuWidget' => '$refresh'];

    /** Key of the location shown (the Menus page's active tab); null = default location. */
    #[Reactive]
    public ?string $location = null;

    /** Language shown and edited (the Menus page's language switcher); null = default language. */
    #[Reactive]
    public ?string $locale = null;

    protected function getTreeQuery(): Builder
    {
        $locationId = MenuLocation::query()
            ->where('key', $this->location ?? MenuLocation::defaultKey())
            ->value('id');

        return Menu::query()->where('menu_location_id', $locationId);
    }

    /**
     * Drag-and-drop save. filament-tree saves each changed item through its model (so the model
     * events clear the cache), but clear the location explicitly too in case that ever changes.
     */
    public function updateTree(?array $list = null): array
    {
        $result = parent::updateTree($list);

        app(MenuRepository::class)->forget($this->location ?? MenuLocation::defaultKey());

        return $result;
    }

    protected function getFormSchema(): array
    {
        return [
            TextInput::make('title')
                ->required()
                ->label(__('frontend-menu::menu.title')),
            ...static::getResource()::linkFields(),
        ];
    }

    public function getActiveLocale(): ?string
    {
        $locales = $this->getTranslatableLocales();

        return in_array($this->locale, $locales, true) ? $this->locale : ($locales[0] ?? Menu::defaultLocale());
    }

    public function getDefaultTranslatableLocale(): string
    {
        return $this->getActiveLocale();
    }

    public function getFilamentTranslatableContentDriver(): ?string
    {
        return SpatieTranslatableContentDriver::class;
    }

    public function getActiveSchemaLocale(): ?string
    {
        return $this->getActiveLocale();
    }

    protected function afterConfiguredEditAction(EditAction $action): EditAction
    {
        $action = parent::afterConfiguredEditAction($action);

        // The content driver already filled the form with the active language's values (no
        // fallback); keep them instead of filament-tree's fallback-filled ones.
        $action->mutateRecordDataUsing(fn (array $data): array => $data);

        return $action;
    }

    public function getTreeRecordDescription(?Model $record = null): ?string
    {
        if ($record instanceof Menu
            && static::getResource()::isMultilingual()
            && blank($record->getTranslation('title', $this->getActiveLocale(), useFallbackLocale: false))) {
            return __('frontend-menu::menu.untranslated');
        }

        return null;
    }

    public function getTreeTitle(): ?string
    {
        return __('frontend-menu::menu.widget.menu');
    }

    protected function hasDeleteAction(): bool
    {
        return $this->getResource()::checkAccess('getCanDelete');
    }

    public function hasEditAction(): bool
    {
        return $this->getResource()::checkAccess('getCanEdit');
    }

    public static function getMaxDepth(): int
    {
        return config('frontend-menu.max-depth', 2);
    }

    public static function getResource(): string
    {
        return config('frontend-menu.menu-resource');
    }

    public function getTree(): Tree
    {
        $this->dispatch('refreshTable');

        return parent::getTree();
    }
}
