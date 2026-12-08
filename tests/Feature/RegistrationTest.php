<?php

use App\Mcp\Servers\VitoServer;
use App\Vito\Plugins\Francescomalatesta\MultiDatabasePlugin\Mcp\ExtendedVitoServer;
use App\Vito\Plugins\Francescomalatesta\MultiDatabasePlugin\Plugin;
use Illuminate\Support\Facades\Route;
use Laravel\Mcp\Server\Transport\FakeTransporter;
use Tests\TestCase;

require_once __DIR__.'/../Support/helpers.php';

uses(TestCase::class);

beforeEach(function (): void {
    multiDatabaseBoot();
});

test('boot registers the feature and its nine actions in order', function (): void {
    $feature = config('server.features.multi-database');

    expect($feature['label'])->toBe('Multi Database')
        ->and(array_keys($feature['actions']))->toBe([
            'overview', 'refresh', 'create-database', 'delete-database', 'create-user',
            'link-user', 'unlink-user', 'change-password', 'delete-user',
        ]);

    foreach ($feature['actions'] as $key => $action) {
        expect($action['handler'])->toBe(Plugin::ACTIONS[$key][1])
            ->and(class_exists($action['handler']))->toBeTrue()
            ->and($action['form'])->toBe([]); // the form comes from the handler
    }
});

test('booting twice does not throw nor duplicate routes', function (): void {
    (new Plugin)->boot();

    $names = collect(Route::getRoutes()->getRoutes())
        ->map(fn ($route) => $route->getName())
        ->filter(fn ($name) => str_starts_with((string) $name, 'api.projects.servers.multi-database.'));

    expect($names)->toHaveCount(11)
        ->and($names->unique())->toHaveCount(11);
});

test('the api routes exist with the expected names and middleware', function (): void {
    foreach (['engines', 'refresh', 'databases', 'databases.create', 'databases.delete', 'users', 'users.create',
        'users.link', 'users.unlink', 'users.password', 'users.delete'] as $name) {
        $route = Route::getRoutes()->getByName('api.projects.servers.multi-database.'.$name);
        expect($route)->not->toBeNull();
        expect($route->gatherMiddleware())->toContain('api', 'auth:sanctum', 'can-see-project');
    }
});

test('the MCP server is replaced by the extended one', function (): void {
    expect(app()->make(VitoServer::class, ['transport' => new FakeTransporter]))
        ->toBeInstanceOf(ExtendedVitoServer::class);
});

test('the plugin names itself', function (): void {
    $plugin = new Plugin;

    expect($plugin->getName())->toBe('Multi Database')
        ->and($plugin->getDescription())->toContain('MySQL, MariaDB, PostgreSQL');
});
