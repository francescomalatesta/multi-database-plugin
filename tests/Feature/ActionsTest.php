<?php

use App\Enums\ServiceStatus;
use App\Models\Server;
use App\Models\User;
use App\Services\Database\Postgresql;
use App\Vito\Plugins\Francescomalatesta\MultiDatabasePlugin\Actions\CreateDatabase;
use App\Vito\Plugins\Francescomalatesta\MultiDatabasePlugin\Actions\DeleteDatabase;
use App\Vito\Plugins\Francescomalatesta\MultiDatabasePlugin\Actions\LinkUser;
use App\Vito\Plugins\Francescomalatesta\MultiDatabasePlugin\Actions\Overview;
use App\Vito\Plugins\Francescomalatesta\MultiDatabasePlugin\Engines\EngineRepository;
use App\Vito\Plugins\Francescomalatesta\MultiDatabasePlugin\Support\BaseAction;
use App\Vito\Plugins\Francescomalatesta\MultiDatabasePlugin\tests\Support\ScriptedSSH;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

require_once __DIR__.'/../Support/helpers.php';

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function (): void {
    multiDatabaseBoot();
});

/**
 * @param  array<string, mixed>  $data
 */
function multiDatabaseAction(string $action, array $data, ?Server $server = null, ?User $user = null): TestResponse
{
    $server ??= test()->server;

    return test()->actingAs($user ?? test()->user)
        ->from(route('server-features', ['server' => $server]))
        ->post(route('server-features.action', ['server' => $server, 'feature' => 'multi-database', 'action' => $action]), $data);
}

test('create database on the detected PostgreSQL', function (): void {
    $ssh = ScriptedSSH::install();
    app(EngineRepository::class)->all($this->server); // warm cache
    $before = multiDatabaseCoreCounts($this->server);

    multiDatabaseAction('create-database', ['engine' => 'postgresql', 'name' => 'mdb_test'])
        ->assertSessionHasNoErrors()
        ->assertSessionHas('success', 'Database "mdb_test" created on PostgreSQL 16.')
        ->assertRedirect(route('server-features', ['server' => $this->server]));

    $create = $ssh->commandContaining('CREATE DATABASE');
    expect($create)->toContain("'mdb_test'")->toContain('TEMPLATE template0')->toContain("'UTF8'")
        ->and($ssh->commandContaining('sudo mysql'))->toBeNull()
        ->and(multiDatabaseCoreCounts($this->server))->toBe($before)
        ->and(app(EngineRepository::class)->cached($this->server))->toBeNull();
});

test('create database with a new user grants admin on it', function (): void {
    $ssh = ScriptedSSH::install();

    multiDatabaseAction('create-database', [
        'engine' => 'postgresql', 'name' => 'mdb_test', 'user' => 'mdb_user', 'password' => 'secret-Pass1', 'permission' => 'admin',
    ])->assertSessionHasNoErrors()
        ->assertSessionHas('success', 'Database "mdb_test" created on PostgreSQL 16. User "mdb_user" created with admin permission.');

    $role = $ssh->commandContaining('base64 -d | sudo -u postgres psql');
    expect(base64_decode((string) preg_replace('/^.*echo (\S+) \| base64 -d.*$/s', '$1', (string) $role)))
        ->toContain('CREATE ROLE "mdb_user" WITH LOGIN PASSWORD')
        ->not->toContain('NOLOGIN');

    $link = $ssh->commandContaining('VITO_MULTI_DATABASE_LINK');
    expect($link)->toContain("-d 'mdb_test'")
        ->toContain('GRANT ALL PRIVILEGES ON DATABASE %I')
        ->toContain('GRANT ALL PRIVILEGES ON ALL TABLES IN SCHEMA public');
    expect($ssh->commands())->each->not->toContain('secret-Pass1');
});

test('an existing user is linked, not created again', function (): void {
    $ssh = ScriptedSSH::install();

    multiDatabaseAction('create-database', ['engine' => 'postgresql', 'name' => 'mdb_test', 'user' => 'alice'])
        ->assertSessionHasNoErrors()
        ->assertSessionHas('success', 'Database "mdb_test" created on PostgreSQL 16. Existing user "alice" linked with admin permission.');

    expect($ssh->commandContaining('base64 -d | sudo -u postgres psql'))->toBeNull()
        ->and($ssh->commandContaining('VITO_MULTI_DATABASE_LINK'))->not->toBeNull();
});

test('names are validated before any SQL is generated', function (array $data, string $field): void {
    $ssh = ScriptedSSH::install();

    multiDatabaseAction('create-database', ['engine' => 'postgresql', ...$data])->assertSessionHasErrors($field);

    expect($ssh->commandContaining('CREATE DATABASE'))->toBeNull();
})->with([
    'hyphen' => [['name' => 'my-db'], 'name'],
    'quote' => [['name' => "x'; DROP"], 'name'],
    'system database' => [['name' => 'postgres'], 'name'],
    'existing database' => [['name' => 'app_db'], 'name'],
    'system user' => [['name' => 'ok_db', 'user' => 'postgres', 'password' => 'secret-Pass1'], 'user'],
    'user without password' => [['name' => 'ok_db', 'user' => 'newbie'], 'password'],
    'bad charset' => [['name' => 'ok_db', 'charset' => "UTF8'"], 'charset'],
]);

test('the Vito default engine cannot be targeted', function (): void {
    $ssh = ScriptedSSH::install();

    multiDatabaseAction('create-database', ['engine' => 'mysql', 'name' => 'shop2'])
        ->assertSessionHasErrors(['engine' => "MySQL 8.4 is Vito's default database engine: manage it from Vito's Databases page (or the core databases API)."]);

    expect($ssh->commandContaining('CREATE DATABASE'))->toBeNull();
});

test('an unknown engine is refused', function (): void {
    ScriptedSSH::install(ScriptedSSH::PROBE_MYSQL_ONLY);

    multiDatabaseAction('create-database', ['engine' => 'postgresql', 'name' => 'x'])->assertSessionHasErrors('engine');
});

test('delete database asks to retype its name', function (): void {
    $ssh = ScriptedSSH::install();

    multiDatabaseAction('delete-database', ['engine' => 'postgresql', 'name' => 'app_db', 'confirm' => 'app'])
        ->assertSessionHasErrors('confirm');
    expect($ssh->commandContaining('DROP DATABASE'))->toBeNull();

    multiDatabaseAction('delete-database', ['engine' => 'postgresql', 'name' => 'app_db', 'confirm' => 'app_db', 'force' => false])
        ->assertSessionHasNoErrors()
        ->assertSessionHas('success', 'Database "app_db" deleted from PostgreSQL 16.');
    expect($ssh->commandContaining('DROP DATABASE IF EXISTS \"app_db\"'))->not->toBeNull()
        ->and($ssh->commandContaining('WITH (FORCE)'))->toBeNull();
});

test('delete database with force terminates connections', function (): void {
    $ssh = ScriptedSSH::install();

    multiDatabaseAction('delete-database', ['engine' => 'postgresql', 'name' => 'app_db', 'confirm' => 'app_db', 'force' => true])
        ->assertSessionHasNoErrors();

    expect($ssh->commandContaining('DROP DATABASE IF EXISTS \\"app_db\\" WITH (FORCE)'))->not->toBeNull();
});

test('system databases cannot be deleted', function (): void {
    ScriptedSSH::install();

    multiDatabaseAction('delete-database', ['engine' => 'postgresql', 'name' => 'template1', 'confirm' => 'template1'])
        ->assertSessionHasErrors('name');
});

test('an SSH failure becomes a validation error on engine, not a 500', function (): void {
    $ssh = ScriptedSSH::install();
    $ssh->execWillFail('CREATE DATABASE');

    multiDatabaseAction('create-database', ['engine' => 'postgresql', 'name' => 'mdb_test'])
        ->assertStatus(302)
        ->assertSessionHasErrors('engine');

    expect(session('errors')->first('engine'))->toContain('SSH command failed while creating the database')->toContain('see server logs');
});

test('a server that cannot be reached becomes a validation error on engine', function (): void {
    ScriptedSSH::install()->execWillFail();

    multiDatabaseAction('create-database', ['engine' => 'postgresql', 'name' => 'mdb_test'])
        ->assertStatus(302)
        ->assertSessionHasErrors('engine');
});

test('link with read permission grants SELECT only', function (): void {
    $ssh = ScriptedSSH::install();

    multiDatabaseAction('link-user', ['engine' => 'postgresql', 'username' => 'alice', 'databases' => 'app_db', 'permission' => 'read'])
        ->assertSessionHasNoErrors()
        ->assertSessionHas('success', 'User "alice" linked to app_db with read permission on PostgreSQL 16.');

    $link = (string) $ssh->commandContaining('VITO_MULTI_DATABASE_LINK');
    expect($link)->toContain('GRANT SELECT ON ALL TABLES IN SCHEMA public')
        ->toContain('GRANT CONNECT ON DATABASE')
        ->toContain('REVOKE ALL PRIVILEGES ON ALL TABLES IN SCHEMA public FROM %I CASCADE')
        ->not->toContain('GRANT ALL PRIVILEGES ON ALL TABLES')
        ->not->toContain('ON FUNCTIONS TO');
});

test('link refuses unknown users and databases', function (): void {
    ScriptedSSH::install();

    multiDatabaseAction('link-user', ['engine' => 'postgresql', 'username' => 'ghost', 'databases' => 'app_db', 'permission' => 'read'])
        ->assertSessionHasErrors('username');
    multiDatabaseAction('link-user', ['engine' => 'postgresql', 'username' => 'alice', 'databases' => 'app_db, nope', 'permission' => 'read'])
        ->assertSessionHasErrors('databases');
    multiDatabaseAction('link-user', ['engine' => 'postgresql', 'username' => 'alice', 'databases' => 'bad-name', 'permission' => 'read'])
        ->assertSessionHasErrors('databases');
});

test('unlink without databases revokes on every linked database', function (): void {
    $ssh = ScriptedSSH::install();

    multiDatabaseAction('unlink-user', ['engine' => 'postgresql', 'username' => 'alice', 'databases' => ''])
        ->assertSessionHasNoErrors()
        ->assertSessionHas('success', 'User "alice" unlinked from every database on PostgreSQL 16.');

    expect((string) $ssh->commandContaining('VITO_MULTI_DATABASE_UNLINK'))->toContain("-d 'app_db'")->not->toContain('GRANT ');
});

test('change password and delete user on PostgreSQL', function (): void {
    $ssh = ScriptedSSH::install();

    multiDatabaseAction('change-password', ['engine' => 'postgresql', 'username' => 'alice', 'password' => 'new-Password-9'])
        ->assertSessionHasNoErrors();
    expect($ssh->commandContaining('base64 -d | sudo -u postgres psql'))->not->toBeNull();

    multiDatabaseAction('delete-user', ['engine' => 'postgresql', 'username' => 'alice', 'confirm' => 'nope'])
        ->assertSessionHasErrors('confirm');
    multiDatabaseAction('delete-user', ['engine' => 'postgresql', 'username' => 'postgres', 'confirm' => 'postgres'])
        ->assertSessionHasErrors('username');
    multiDatabaseAction('delete-user', ['engine' => 'postgresql', 'username' => 'alice', 'confirm' => 'alice'])
        ->assertSessionHasNoErrors()
        ->assertSessionHas('success', 'User "alice" deleted from PostgreSQL 16.');

    expect((string) $ssh->commandContaining('DROP ROLE IF EXISTS'))->toContain('REASSIGN OWNED BY "alice" TO postgres')
        ->toContain('DROP OWNED BY "alice"');
});

test('MySQL detected next to a Vito-managed PostgreSQL goes through the core MySQL scripts', function (): void {
    $this->server->services()->where('type', 'database')->delete();
    $this->server->services()->create([
        'type' => 'database', 'name' => Postgresql::id(), 'version' => '16',
        'status' => ServiceStatus::READY, 'is_default' => true,
    ]);
    $ssh = ScriptedSSH::install();
    $before = multiDatabaseCoreCounts($this->server);

    multiDatabaseAction('create-database', ['engine' => 'mysql', 'name' => 'reports', 'user' => 'reporter', 'password' => 'secret-Pass1', 'host' => '%', 'permission' => 'read'])
        ->assertSessionHasNoErrors();
    expect($ssh->commandContaining('CREATE DATABASE IF NOT EXISTS \`reports\`'))->toContain("CHARACTER SET 'utf8mb4' COLLATE 'utf8mb4_0900_ai_ci'")
        ->and($ssh->commandContaining('GRANT SELECT, SHOW VIEW ON \`reports\`.*'))->toContain("'reporter'@'%'");

    multiDatabaseAction('unlink-user', ['engine' => 'mysql', 'username' => 'shop_user', 'databases' => 'shop'])
        ->assertSessionHasNoErrors();
    expect($ssh->commandContaining('REVOKE ALL PRIVILEGES ON \`shop\`.* FROM'))->toContain("'shop_user'@'localhost'");

    multiDatabaseAction('unlink-user', ['engine' => 'mysql', 'username' => 'shop_user'])->assertSessionHasNoErrors();
    expect($ssh->commandContaining('REVOKE ALL PRIVILEGES, GRANT OPTION FROM'))->not->toBeNull();

    multiDatabaseAction('delete-user', ['engine' => 'mysql', 'username' => 'root', 'confirm' => 'root'])->assertSessionHasErrors('username');

    expect(multiDatabaseCoreCounts($this->server))->toBe($before);
});

test('a user without permission on the server gets 403', function (): void {
    ScriptedSSH::install();
    $stranger = User::factory()->create();
    $stranger->ensureHasDefaultProject();

    multiDatabaseAction('create-database', ['engine' => 'postgresql', 'name' => 'x'], user: $stranger)->assertForbidden();
});

test('forms degrade to text fields and a warning when SSH fails', function (): void {
    ScriptedSSH::install()->execWillFail();

    $form = collect((new CreateDatabase($this->server))->form()->toArray())->keyBy('name');

    expect($form['probe_warning']['type'])->toBe('alert')
        ->and($form['no_engine']['type'])->toBe('alert')
        ->and($form['engine']['options'])->toBe([])
        ->and($form['name']['type'])->toBe('text');
});

test('forms list only manageable running engines and offer cached databases', function (): void {
    ScriptedSSH::install();
    $repository = app(EngineRepository::class);
    $repository->snapshot($this->server, $repository->find($this->server, 'postgresql'));

    $create = collect((new CreateDatabase($this->server))->form()->toArray())->keyBy('name');
    $delete = collect((new DeleteDatabase($this->server))->form()->toArray())->keyBy('name');
    $link = collect((new LinkUser($this->server))->form()->toArray())->keyBy('name');

    expect($create['engine']['options'])->toBe(['postgresql'])
        ->and($create['engine']['default'])->toBe('postgresql')
        ->and($create->has('host'))->toBeFalse()
        ->and($delete['name']['type'])->toBe('select')
        ->and($delete['name']['options'])->toBe(['app_db'])
        ->and($delete['force']['type'])->toBe('checkbox')
        ->and($link['username']['options'])->toBe(['alice', 'bob'])
        ->and($link['databases']['description'])->toContain('Available: app_db');
});

test('active() never uses SSH and disables actions when nothing is manageable', function (): void {
    $ssh = ScriptedSSH::install(ScriptedSSH::PROBE_MYSQL_ONLY);

    expect((new CreateDatabase($this->server))->active())->toBeTrue(); // cold cache
    expect($ssh->commands())->toBe([]);

    app(EngineRepository::class)->all($this->server);
    expect((new CreateDatabase($this->server))->active())->toBeFalse()
        ->and((new Overview($this->server))->active())->toBeTrue();

    $overview = collect((new Overview($this->server))->form()->toArray())->keyBy('name');
    expect($overview['no_usable']['description'])->toBe("Only the Vito-managed MySQL 8.4 (use Vito's Databases page for it) was found.")
        ->and($overview['engine_mysql']['description'])->toContain("Managed by Vito's Databases page.");
});

test('the overview lists the cached databases and users', function (): void {
    ScriptedSSH::install();
    multiDatabaseAction('refresh', [])->assertSessionHas('success', '2 engines (1 manageable), 1 database, 2 users.');

    $overview = collect((new Overview($this->server))->form()->toArray())->keyBy('name');

    expect($overview['engine_postgresql']['label'])->toBe('PostgreSQL 16 (detected)')
        ->and($overview['engine_postgresql']['description'])
        ->toContain('Databases: app_db · UTF8 · C.UTF-8.')
        ->toContain('Users: alice → app_db | bob → (no database).');
});

test('the Features page runs no SSH with a warm cache', function (): void {
    $ssh = ScriptedSSH::install();
    app(EngineRepository::class)->all($this->server);
    BaseAction::forgetMemo();
    $count = count($ssh->commands());

    $this->actingAs($this->user)->get(route('server-features', ['server' => $this->server]))->assertOk();

    expect(count($ssh->commands()))->toBe($count);
});

test('the Features page probes the server once with a cold cache', function (): void {
    $ssh = ScriptedSSH::install();

    $this->actingAs($this->user)->get(route('server-features', ['server' => $this->server]))->assertOk();

    expect(array_filter($ssh->commands(), fn (string $c): bool => str_contains($c, 'multi-database probe')))->toHaveCount(1);
});

test('refresh reports SSH failures as an error flash', function (): void {
    ScriptedSSH::install()->execWillFail();

    multiDatabaseAction('refresh', [])->assertSessionHas('error');
});
