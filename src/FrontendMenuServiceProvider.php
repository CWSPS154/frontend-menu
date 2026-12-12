<?php

/*
 * Copyright CWSPS154. All rights reserved.
 * @auth CWSPS154
 * @link  https://github.com/CWSPS154
 */

declare(strict_types=1);

namespace CWSPS154\FrontendMenu;

use CWSPS154\FrontendMenu\Commands\ClearMenuCacheCommand;
use CWSPS154\FrontendMenu\Database\Seeders\DatabaseSeeder;
use CWSPS154\FrontendMenu\Support\MenuRepository;
use CWSPS154\FrontendMenu\View\Components\FrontendMenu;
use Illuminate\Support\Facades\Blade;
use Spatie\LaravelPackageTools\Commands\InstallCommand;
use Spatie\LaravelPackageTools\Package;
use Spatie\LaravelPackageTools\PackageServiceProvider;

class FrontendMenuServiceProvider extends PackageServiceProvider
{
    public static string $name = 'frontend-menu';

    public function configurePackage(Package $package): void
    {
        $package->name(self::$name)
            ->hasConfigFile()
            ->hasTranslations()
            ->hasViews()
            ->hasCommand(ClearMenuCacheCommand::class)
            ->hasMigrations(
                [
                    'create_menus',
                    'add_locations_and_translations_to_menus',
                ]
            )
            ->hasInstallCommand(function (InstallCommand $command) {
                $command
                    ->startWith(function (InstallCommand $command) {
                        $command->info('Hi Mate, Thank you for installing My Package!');
                    })
                    ->publishConfigFile()
                    ->publishMigrations()
                    ->askToRunMigrations()
                    ->endWith(function (InstallCommand $command) {
                        if ($command->confirm('Are you using cwsps154/users-roles-permissions in this project?')) {
                            $command->comment('Running seeder...');
                            $command->call('db:seed', [
                                'class' => DatabaseSeeder::class,
                            ]);
                        }
                        $command->info('I hope this package will help you to manage your frontend menus');
                        $command->askToStarRepoOnGitHub('CWSPS154/frontend-menu');
                    });
            });
    }

    public function packageRegistered(): void
    {
        $this->app->singleton(MenuRepository::class);

        $this->callAfterResolving('blade.compiler', function (): void {
            Blade::component('frontend-menu', FrontendMenu::class);
        });
    }

    public function boot(): FrontendMenuServiceProvider
    {
        require_once __DIR__.'/helper.php';

        return parent::boot();
    }
}
