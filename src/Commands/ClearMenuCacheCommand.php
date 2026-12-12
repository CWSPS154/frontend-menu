<?php

/*
 * Copyright CWSPS154. All rights reserved.
 * @auth CWSPS154
 * @link  https://github.com/CWSPS154
 */

namespace CWSPS154\FrontendMenu\Commands;

use CWSPS154\FrontendMenu\Support\MenuRepository;
use Illuminate\Console\Command;

class ClearMenuCacheCommand extends Command
{
    protected $signature = 'frontend-menu:clear-cache';

    protected $description = 'Clear the cached frontend menus of every location';

    public function handle(MenuRepository $menus): int
    {
        $menus->flush();

        $this->components->info('Frontend menu cache cleared.');

        return self::SUCCESS;
    }
}
