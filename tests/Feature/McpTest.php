<?php

use App\Mcp\Servers\VitoServer;
use App\Models\User;
use App\Vito\Plugins\Francescomalatesta\MultiDatabasePlugin\Mcp\ExtendedVitoServer;
use App\Vito\Plugins\Francescomalatesta\MultiDatabasePlugin\Plugin;
use App\Vito\Plugins\Francescomalatesta\MultiDatabasePlugin\tests\Support\ScriptedSSH;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Laravel\Mcp\Server\Transport\FakeTransporter;
use Tests\TestCase;

require_once __DIR__.'/../Support/helpers.php';

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function (): void {
    multiDatabaseBoot();
});

/**
 * @param  array<string, mixed>  $params
 * @param  list<string>  $abilities
 */
function multiDatabaseMcp(User $user, string $method, array $params = [], array $abilities = ['read', 'write']): TestResponse
{
    return test()
        ->withToken($user->createToken('mcp', $abilities)->plainTextToken)
        ->postJson(route('api.mcp'), ['jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => $params]);
}

const MULTI_DATABASE_READ_TOOLS = [
    'projects_servers_multi_database_engines',
    'projects_servers_multi_database_databases',
    'projects_servers_multi_database_users',
];

const MULTI_DATABASE_WRITE_TOOLS = [
    'projects_servers_multi_database_refresh',
    'projects_servers_multi_database_databases_create',
    'projects_servers_multi_database_databases_delete',
    'projects_servers_multi_database_users_create',
    'projects_servers_multi_database_users_link',
    'projects_servers_multi_database_users_unlink',
    'projects_servers_multi_database_users_password',
    'projects_servers_multi_database_users_delete',
];

test('a read token lists the read tools only', function (): void {
    $names = collect(multiDatabaseMcp($this->user, 'tools/list', abilities: ['read'])->assertOk()->json('result.tools'))->pluck('name');

    expect($names)->toContain(...MULTI_DATABASE_READ_TOOLS)
        ->and($names->intersect(MULTI_DATABASE_WRITE_TOOLS))->toBeEmpty()
        ->and($names)->toContain('projects_servers_databases');
});

test('a write token lists every tool, once', function (): void {
    $names = collect(multiDatabaseMcp($this->user, 'tools/list')->assertOk()->json('result.tools'))->pluck('name');

    expect($names)->toContain(...MULTI_DATABASE_READ_TOOLS, ...MULTI_DATABASE_WRITE_TOOLS)
        ->and($names->duplicates())->toBeEmpty();
});

test('the create database tool has the body schema and a description', function (): void {
    $tool = collect(multiDatabaseMcp($this->user, 'tools/list')->json('result.tools'))
        ->firstWhere('name', 'projects_servers_multi_database_databases_create');

    expect($tool['description'])->toContain('NOT Vito\'s default engine')
        ->and($tool['title'])->toBe('Create a database on a secondary engine')
        ->and(array_keys($tool['inputSchema']['properties']))->toContain('project', 'server', 'engine', 'name', 'charset', 'collation', 'user', 'password', 'permission')
        ->and($tool['inputSchema']['required'])->toBe(['project', 'server', 'engine', 'name'])
        ->and($tool['inputSchema']['properties']['permission']['enum'])->toBe(['read', 'write', 'admin']);
});

test('every plugin tool has a summary from openapi.yaml', function (): void {
    $tools = collect(multiDatabaseMcp($this->user, 'tools/list')->json('result.tools'))
        ->filter(fn (array $tool): bool => str_starts_with($tool['name'], 'projects_servers_multi_database_'));

    expect($tools)->toHaveCount(11);
    foreach ($tools as $tool) {
        expect($tool['description'])->not->toStartWith('GET /')->not->toStartWith('POST /')->not->toStartWith('DELETE /');
    }
});

test('calling the create tool has the same effect as the API', function (): void {
    $ssh = ScriptedSSH::install();
    $before = multiDatabaseCoreCounts($this->server);

    $result = multiDatabaseMcp($this->user, 'tools/call', [
        'name' => 'projects_servers_multi_database_databases_create',
        'arguments' => [
            'project' => $this->server->project_id, 'server' => $this->server->id, 'engine' => 'postgresql',
            'name' => 'invero_staging', 'user' => 'invero', 'password' => 'secret-Pass1', 'permission' => 'admin',
        ],
    ])->assertOk()->json('result');

    expect($result['isError'])->toBeFalse()
        ->and(json_decode($result['content'][0]['text'], true))->toMatchArray(['ok' => true, 'database' => 'invero_staging'])
        ->and($ssh->commandContaining('CREATE DATABASE'))->toContain('invero_staging')
        ->and(multiDatabaseCoreCounts($this->server))->toBe($before);
});

test('a validation error comes back as an HTTP 422 tool error', function (): void {
    ScriptedSSH::install();

    $result = multiDatabaseMcp($this->user, 'tools/call', [
        'name' => 'projects_servers_multi_database_databases_create',
        'arguments' => ['project' => $this->server->project_id, 'server' => $this->server->id, 'engine' => 'postgresql', 'name' => 'bad-name'],
    ])->assertOk()->json('result');

    expect($result['isError'])->toBeTrue()
        ->and($result['content'][0]['text'])->toStartWith('HTTP 422');
});

test('the MCP server keeps working when the extension fails', function (): void {
    app()->bind(VitoServer::class, BrokenSchemasVitoServer::class);

    $names = collect(multiDatabaseMcp($this->user, 'tools/list')->assertOk()->json('result.tools'))->pluck('name');

    expect($names)->toContain('projects_servers_databases', 'projects_servers_multi_database_engines');
});

test('the bind is not overwritten when another plugin replaced the MCP server', function (): void {
    app()->offsetUnset(VitoServer::class);
    app()->bind(VitoServer::class, OtherPluginVitoServer::class);

    Plugin::bindMcpServer();

    expect(app()->getBindings()[VitoServer::class]['concrete'])->not->toBeNull();
    $server = app()->make(VitoServer::class, ['transport' => new FakeTransporter]);
    expect($server)->toBeInstanceOf(OtherPluginVitoServer::class);
});

class BrokenSchemasVitoServer extends ExtendedVitoServer
{
    public static function operations(): array
    {
        throw new RuntimeException('broken yaml');
    }
}

class OtherPluginVitoServer extends VitoServer {}
