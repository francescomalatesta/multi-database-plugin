<?php

use App\Enums\UserRole;
use App\Models\Project;
use App\Models\Server;
use App\Models\User;
use App\Vito\Plugins\Francescomalatesta\MultiDatabasePlugin\tests\Support\ScriptedSSH;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

require_once __DIR__.'/../Support/helpers.php';

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function (): void {
    multiDatabaseBoot();
});

/**
 * @param  array<string, mixed>  $parameters
 */
function multiDatabaseRoute(string $name, array $parameters = []): string
{
    return route('api.projects.servers.multi-database.'.$name, [
        'project' => test()->server->project_id,
        'server' => test()->server->id,
        ...$parameters,
    ]);
}

test('lists the engines', function (): void {
    ScriptedSSH::install();
    Sanctum::actingAs($this->user, ['read']);

    $this->getJson(multiDatabaseRoute('engines'))
        ->assertOk()
        ->assertJsonPath('data.0.key', 'mysql')
        ->assertJsonPath('data.0.is_vito_default', true)
        ->assertJsonPath('data.0.manageable', false)
        ->assertJsonPath('data.1', [
            'key' => 'postgresql', 'family' => 'postgresql', 'version' => '16', 'source' => 'detected',
            'is_vito_default' => false, 'service_id' => null, 'manageable' => true, 'running' => true,
            'label' => 'PostgreSQL 16 (detected)',
        ]);
});

test('read endpoints work with a read token, write endpoints need write', function (): void {
    ScriptedSSH::install();
    Sanctum::actingAs($this->user, ['read']);

    $this->getJson(multiDatabaseRoute('databases', ['engine' => 'postgresql']))
        ->assertOk()
        ->assertExactJson(['engine' => 'postgresql', 'data' => [['name' => 'app_db', 'charset' => 'UTF8', 'collation' => 'C.UTF-8']]]);
    $this->getJson(multiDatabaseRoute('users', ['engine' => 'postgresql', 'fresh' => '1']))
        ->assertOk()
        ->assertJsonPath('data.0', ['username' => 'alice', 'host' => '', 'databases' => ['app_db']]);

    $this->postJson(multiDatabaseRoute('databases.create', ['engine' => 'postgresql']), ['name' => 'x'])->assertForbidden();
    $this->deleteJson(multiDatabaseRoute('databases.delete', ['engine' => 'postgresql', 'database' => 'app_db']))->assertForbidden();
    $this->postJson(multiDatabaseRoute('refresh'))->assertForbidden();
});

test('a token limited to another project is refused', function (): void {
    ScriptedSSH::install();
    /** @var Project $other */
    $other = Project::factory()->create();
    $other->users()->create(['user_id' => $this->user->id, 'role' => UserRole::ADMIN]);
    $token = $this->user->createToken('scoped', ['read', 'write', 'project:'.$other->id]);

    $this->withToken($token->plainTextToken)->getJson(multiDatabaseRoute('engines'))->assertForbidden();
});

test('a server of another project answers 404', function (): void {
    ScriptedSSH::install();
    /** @var Project $other */
    $other = Project::factory()->create();
    $other->users()->create(['user_id' => $this->user->id, 'role' => UserRole::ADMIN]);
    Sanctum::actingAs($this->user, ['read', 'write']);

    $this->getJson(route('api.projects.servers.multi-database.engines', ['project' => $other->id, 'server' => $this->server->id]))
        ->assertNotFound();
});

test('the Vito default engine answers 422', function (): void {
    ScriptedSSH::install();
    Sanctum::actingAs($this->user, ['read', 'write']);

    $this->getJson(multiDatabaseRoute('databases', ['engine' => 'mysql']))
        ->assertStatus(422)
        ->assertJsonPath('errors.engine.0', fn (string $m): bool => str_contains($m, 'use the core databases API'));
    $this->postJson(multiDatabaseRoute('databases.create', ['engine' => 'mysql']), ['name' => 'x'])
        ->assertStatus(422)
        ->assertJsonValidationErrors('engine');
});

test('creates a PostgreSQL database without touching the core tables', function (): void {
    $ssh = ScriptedSSH::install();
    Sanctum::actingAs($this->user, ['read', 'write']);
    $before = multiDatabaseCoreCounts($this->server);

    $this->postJson(multiDatabaseRoute('databases.create', ['engine' => 'postgresql']), [
        'name' => 'invero_staging', 'user' => 'invero', 'password' => 'secret-Pass1', 'permission' => 'write',
    ])->assertOk()
        ->assertJson([
            'ok' => true,
            'engine' => 'postgresql',
            'database' => 'invero_staging',
            'user' => 'invero',
            'user_created' => true,
            'permission' => 'write',
            'message' => 'Database "invero_staging" created on PostgreSQL 16. User "invero" created with write permission.',
        ]);

    expect($ssh->commandContaining('CREATE DATABASE'))->toContain('invero_staging')
        ->and(multiDatabaseCoreCounts($this->server))->toBe($before);
});

test('destructive endpoints need no confirm field', function (): void {
    $ssh = ScriptedSSH::install();
    Sanctum::actingAs($this->user, ['read', 'write']);

    $this->deleteJson(multiDatabaseRoute('databases.delete', ['engine' => 'postgresql', 'database' => 'app_db']), ['force' => true])
        ->assertOk()
        ->assertJsonPath('force', true);
    $this->deleteJson(multiDatabaseRoute('users.delete', ['engine' => 'postgresql', 'username' => 'bob']))
        ->assertOk();
    $this->deleteJson(multiDatabaseRoute('databases.delete', ['engine' => 'postgresql', 'database' => 'postgres']))
        ->assertStatus(422)->assertJsonValidationErrors('name');

    expect($ssh->commandContaining('WITH (FORCE)'))->not->toBeNull();
});

test('user endpoints', function (): void {
    $ssh = ScriptedSSH::install();
    Sanctum::actingAs($this->user, ['read', 'write']);

    $this->postJson(multiDatabaseRoute('users.create', ['engine' => 'postgresql']), ['username' => 'carol', 'password' => 'secret-Pass1'])
        ->assertOk()->assertJsonPath('username', 'carol');
    $this->postJson(multiDatabaseRoute('users.link', ['engine' => 'postgresql', 'username' => 'alice']), ['databases' => ['app_db'], 'permission' => 'write'])
        ->assertOk()->assertJsonPath('databases', ['app_db']);
    $this->postJson(multiDatabaseRoute('users.unlink', ['engine' => 'postgresql', 'username' => 'alice']), ['databases' => ['app_db']])
        ->assertOk();
    $this->postJson(multiDatabaseRoute('users.password', ['engine' => 'postgresql', 'username' => 'alice']), ['password' => 'short'])
        ->assertStatus(422)->assertJsonValidationErrors('password');
    $this->postJson(multiDatabaseRoute('users.password', ['engine' => 'postgresql', 'username' => 'alice']), ['password' => 'long-enough-1'])
        ->assertOk();

    expect((string) $ssh->commandContaining('VITO_MULTI_DATABASE_LINK'))->toContain('GRANT SELECT, INSERT, UPDATE, DELETE, REFERENCES, TRIGGER ON ALL TABLES');
});

test('SSH errors answer 422 on engine', function (): void {
    ScriptedSSH::install()->execWillFail();
    Sanctum::actingAs($this->user, ['read', 'write']);

    $this->getJson(multiDatabaseRoute('engines'))->assertStatus(422)->assertJsonValidationErrors('engine');
    $this->postJson(multiDatabaseRoute('refresh'))->assertStatus(422)->assertJsonValidationErrors('engine');
});

test('routes.php registers nothing when the routes already exist', function (): void {
    $count = count(Route::getRoutes()->getRoutes());

    require base_path('app/Vito/Plugins/Francescomalatesta/MultiDatabasePlugin/Http/routes.php');

    expect(count(Route::getRoutes()->getRoutes()))->toBe($count);
});

test('the controller works when the plugin did not boot (cached routes)', function (): void {
    ScriptedSSH::install();
    app('view')->getFinder()->replaceNamespace('multi-database', []);
    Sanctum::actingAs($this->user, ['read', 'write']);

    $this->getJson(multiDatabaseRoute('engines'))->assertOk()->assertJsonPath('data.1.key', 'postgresql');
});

test('a server of another user and project cannot be reached through our project', function (): void {
    ScriptedSSH::install();
    $owner = User::factory()->create();
    $owner->ensureHasDefaultProject();
    $server = Server::factory()->create(['user_id' => $owner->id, 'project_id' => $owner->current_project_id]);
    Sanctum::actingAs($this->user, ['read', 'write']);

    $response = $this->getJson(route('api.projects.servers.multi-database.engines', ['project' => $this->server->project_id, 'server' => $server->id]));

    expect($response->status())->toBeIn([403, 404]);
});
