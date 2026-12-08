<?php

use App\Models\Database;
use App\Models\DatabaseUser;
use App\Models\Server;
use App\Models\Service;
use App\Vito\Plugins\Francescomalatesta\MultiDatabasePlugin\Plugin;
use App\Vito\Plugins\Francescomalatesta\MultiDatabasePlugin\Support\BaseAction;
use Illuminate\Support\Facades\Cache;

if (! function_exists('multiDatabaseBoot')) {
    /**
     * Boots the plugin the way Vito does after the application has booted, and starts from a clean cache.
     */
    function multiDatabaseBoot(): void
    {
        (new Plugin)->boot();
        app('view')->addNamespace(Plugin::VIEWS, Plugin::viewsPath());
        Cache::flush();
        BaseAction::forgetMemo();
    }

    /**
     * @return array<string, int>
     */
    function multiDatabaseCoreCounts(Server $server): array
    {
        return [
            'services' => Service::query()->count(),
            'databases' => Database::query()->count(),
            'database_users' => DatabaseUser::query()->count(),
            'default' => (int) $server->services()->where('is_default', true)->count(),
        ];
    }
}
