<?php

namespace App\Vito\Plugins\Francescomalatesta\MultiDatabasePlugin;

use App\Mcp\Servers\VitoServer;
use App\Mcp\Tools\ApiRouteTool;
use App\Plugins\AbstractPlugin;
use App\Plugins\RegisterServerFeature;
use App\Plugins\RegisterServerFeatureAction;
use App\Plugins\RegisterViews;
use App\Vito\Plugins\Francescomalatesta\MultiDatabasePlugin\Mcp\ExtendedVitoServer;
use App\Vito\Plugins\Francescomalatesta\MultiDatabasePlugin\Support\EngineCache;
use Illuminate\Support\Facades\Log;
use Laravel\Mcp\Server as McpServer;

class Plugin extends AbstractPlugin
{
    public const FEATURE = 'multi-database';

    public const VIEWS = 'multi-database';

    /**
     * Action key => [label, handler], in the order the buttons appear.
     */
    public const ACTIONS = [
        'overview' => ['Overview', Actions\Overview::class],
        'refresh' => ['Refresh', Actions\Refresh::class],
        'create-database' => ['Create database', Actions\CreateDatabase::class],
        'delete-database' => ['Delete database', Actions\DeleteDatabase::class],
        'create-user' => ['Create user', Actions\CreateUser::class],
        'link-user' => ['Link user', Actions\LinkUser::class],
        'unlink-user' => ['Unlink user', Actions\UnlinkUser::class],
        'change-password' => ['Change password', Actions\ChangePassword::class],
        'delete-user' => ['Delete user', Actions\DeleteUser::class],
    ];

    protected string $name = 'Multi Database';

    protected string $description = 'Manage multiple database engines (MySQL, MariaDB, PostgreSQL) on the same server';

    /**
     * Registers the feature, its actions, the SSH views, the API routes and the MCP schemas.
     * No I/O here: Vito disables a plugin whose boot() throws.
     */
    public function boot(): void
    {
        RegisterViews::make(self::VIEWS)->path(self::viewsPath())->register();

        if (! isset(config('server.features')[self::FEATURE])) {
            RegisterServerFeature::make(self::FEATURE)
                ->label('Multi Database')
                ->description('Manage databases and users on every database engine installed on this server, including engines Vito does not manage.')
                ->register();

            foreach (self::ACTIONS as $key => [$label, $handler]) {
                RegisterServerFeatureAction::make(self::FEATURE, $key)
                    ->label($label)
                    ->handler($handler)
                    ->register(); // no ->form(): each handler builds its form from the server
            }
        }

        require __DIR__.'/Http/routes.php';

        self::bindMcpServer();
    }

    public function uninstall(): void
    {
        app(EngineCache::class)->forgetAll();
    }

    public static function viewsPath(): string
    {
        return __DIR__.'/views';
    }

    /**
     * Swaps Vito's MCP server for a subclass that gives the plugin's tools their OpenAPI schemas.
     * Without it the API routes are still MCP tools, only without descriptions and body fields.
     */
    public static function bindMcpServer(): void
    {
        if (! class_exists(VitoServer::class)
            || ! class_exists(ApiRouteTool::class)
            // Always true on the Vito version the plugin is tested with; the check is for future versions.
            || ! is_subclass_of(VitoServer::class, McpServer::class)) { // @phpstan-ignore function.alreadyNarrowedType
            return;
        }

        $bindings = app()->getBindings();
        if (isset($bindings[VitoServer::class])) {
            $concrete = $bindings[VitoServer::class]['concrete'] ?? null;
            if (! self::isOurBinding($concrete)) {
                Log::warning('multi-database: another plugin already replaced Vito\'s MCP server; the multi-database MCP tools will have no input schemas.');
            }

            return;
        }

        app()->bind(VitoServer::class, ExtendedVitoServer::class);
    }

    private static function isOurBinding(mixed $concrete): bool
    {
        if (! $concrete instanceof \Closure) {
            return false;
        }

        $reflection = new \ReflectionFunction($concrete);
        $used = $reflection->getStaticVariables()['concrete'] ?? null;

        return $used === ExtendedVitoServer::class;
    }
}
