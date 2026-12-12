<?php

/*
 * Copyright CWSPS154. All rights reserved.
 * @auth CWSPS154
 * @link  https://github.com/CWSPS154
 */

namespace CWSPS154\FrontendMenu\Filament\Resources;

use CWSPS154\FrontendMenu\Filament\Resources\MenuLocationResource\Pages\ManageMenuLocations;
use CWSPS154\FrontendMenu\Models\MenuLocation;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class MenuLocationResource extends Resource
{
    protected static ?string $model = MenuLocation::class;

    protected static ?string $slug = 'menu-locations';

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?string $cluster = null;

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Forms\Components\TextInput::make('name')
                    ->label(__('frontend-menu::menu.name'))
                    ->required()
                    ->maxLength(255)
                    ->live(onBlur: true)
                    ->afterStateUpdated(function (Get $get, Set $set, ?string $state, ?MenuLocation $record): void {
                        if (! $record && blank($get('key'))) {
                            $set('key', Str::slug((string) $state));
                        }
                    }),
                Forms\Components\TextInput::make('key')
                    ->label(__('frontend-menu::menu.key'))
                    ->required()
                    ->maxLength(255)
                    ->regex('/^[a-z0-9-]+$/')
                    ->unique(ignoreRecord: true)
                    ->disabled(fn (?MenuLocation $record): bool => (bool) $record?->isDefault())
                    ->dehydrated(fn (?MenuLocation $record): bool => ! $record?->isDefault())
                    ->helperText(fn (?MenuLocation $record): ?string => $record?->isDefault()
                        ? __('frontend-menu::menu.key.default.helper')
                        : null),
                Forms\Components\Toggle::make('status')
                    ->label(__('frontend-menu::menu.status'))
                    ->inline(false)
                    ->default(true),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->withCount('menus'))
            ->columns([
                Tables\Columns\TextColumn::make('name')
                    ->label(__('frontend-menu::menu.name'))
                    ->searchable(),
                Tables\Columns\TextColumn::make('key')
                    ->label(__('frontend-menu::menu.key'))
                    ->searchable(),
                Tables\Columns\IconColumn::make('status')
                    ->label(__('frontend-menu::menu.status'))
                    ->boolean(),
                Tables\Columns\TextColumn::make('menus_count')
                    ->label(__('frontend-menu::menu.menu.items'))
                    ->numeric(),
            ])
            ->recordActions([
                EditAction::make()->slideOver(),
                DeleteAction::make()
                    ->hidden(fn (MenuLocation $record): bool => $record->isDefault())
                    ->before(function (DeleteAction $action, MenuLocation $record): void {
                        $count = $record->menus()->count();
                        if ($record->isDefault() || $count > 0) {
                            Notification::make()
                                ->danger()
                                ->title(__('frontend-menu::menu.location.delete.blocked', ['count' => $count]))
                                ->send();
                            $action->halt();
                        }
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageMenuLocations::route('/'),
        ];
    }

    public static function getNavigationLabel(): string
    {
        return __('frontend-menu::menu.locations');
    }

    public static function getNavigationIcon(): string|Htmlable|null
    {
        return 'heroicon-o-map-pin';
    }

    public static function getNavigationGroup(): ?string
    {
        return __('frontend-menu::menu.content');
    }

    public static function getNavigationSort(): ?int
    {
        return 101;
    }

    public static function canViewAny(): bool
    {
        return MenuResource::checkAccess('getCanViewAny');
    }

    public static function canCreate(): bool
    {
        return MenuResource::checkAccess('getCanCreate');
    }

    public static function canEdit(Model $record): bool
    {
        return MenuResource::checkAccess('getCanEdit', $record);
    }

    public static function canDelete(Model $record): bool
    {
        return MenuResource::checkAccess('getCanDelete', $record);
    }
}
